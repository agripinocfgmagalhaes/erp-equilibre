<?php
namespace App\Filament\Resources;
use Filament\Schemas\Schema;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use App\Filament\Resources\LancamentoBancarioResource\Pages\ListLancamentosBancarios;
use App\Filament\Resources\LancamentoBancarioResource\Pages\CreateLancamentoBancario;
use App\Filament\Resources\LancamentoBancarioResource\Pages\EditLancamentoBancario;
use App\Filament\Resources\LancamentoBancarioResource\Pages;
use App\Models\LancamentoBancario;
use App\Models\ContaBancaria;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
class LancamentoBancarioResource extends Resource
{
    protected static ?string $model = LancamentoBancario::class;
    protected static ?string $modelLabel = 'Lançamento Bancário';
    protected static ?string $pluralModelLabel = 'Conciliação Bancária';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationLabel = 'Conciliação Bancária';
    protected static string | \UnitEnum | null $navigationGroup = 'Financeiro';
    protected static ?int $navigationSort = 3;
    protected static ?string $slug = 'extrato-bancario';
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('conta_bancaria_id')->label('Conta Bancária')->options(ContaBancaria::where('ativo', true)->pluck('nome', 'id'))->searchable()->native(false)->required(),
            Select::make('tipo')->label('Tipo')->native(false)->required()->options(['entrada' => 'Entrada', 'saida' => 'Saída']),
            TextInput::make('descricao')->label('Descrição')->required()->maxLength(200)->columnSpanFull(),
            TextInput::make('valor')->label('Valor')->numeric()->prefix('R$')->step(0.01)->required(),
            DatePicker::make('data')->label('Data')->displayFormat('d/m/Y')->default(now())->required(),
            Textarea::make('observacoes')->label('Observações')->rows(2)->columnSpanFull(),
        ])->columns(2);
    }
    public static function table(Table $table): Table
    {
        $saldosPorContaEData = [];
        $saldosPorLancamento = [];
        LancamentoBancario::query()
            ->whereIn('origem', ['extrato_inter', 'manual', 'transferencia'])
            ->orderBy('conta_bancaria_id')->orderBy('data')->orderBy('id')
            ->get()
            ->groupBy('conta_bancaria_id')
            ->each(function ($lancamentos, $contaId) use (&$saldosPorContaEData, &$saldosPorLancamento) {
                $acumulado = (float) (ContaBancaria::find($contaId)?->saldo_inicial ?? 0);
                foreach ($lancamentos as $l) {
                    $acumulado += $l->tipo === 'entrada' ? (float) $l->valor : -(float) $l->valor;
                    $saldosPorContaEData[$contaId.'|'.$l->data->toDateString()] = $acumulado;
                    $saldosPorLancamento[$l->id] = $acumulado;
                }
            });
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with('contaBancaria')->whereIn('origem', ['extrato_inter', 'manual', 'transferencia']))
            ->columns([
                TextColumn::make('data')->label('Data')->date('d/m/Y')->sortable(),
                TextColumn::make('contaBancaria.nome')->label('Conta')->sortable(),
                TextColumn::make('descricao')->sortable()->label('Descrição')->limit(65)
                    ->searchable(query: function (\Illuminate\Database\Eloquent\Builder $query, string $search): \Illuminate\Database\Eloquent\Builder {
                        $termo = trim($search);
                        $valorNum = str_replace(['.', ','], ['', '.'], preg_replace('/[^\d.,]/', '', $termo));

                        return $query->where(function (\Illuminate\Database\Eloquent\Builder $q) use ($termo, $valorNum) {
                            $q->where('lancamentos_bancarios.descricao', 'like', "%{$termo}%")
                              ->orWhereExists(function ($sub) use ($termo) {
                                  $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                                      ->from('contas_receber')
                                      ->leftJoin('clientes', 'clientes.id', '=', 'contas_receber.cliente_id')
                                      ->whereColumn('contas_receber.id', 'lancamentos_bancarios.origem_id')
                                      ->where('lancamentos_bancarios.tipo', 'entrada')
                                      ->where(function ($w) use ($termo) {
                                          $w->where('clientes.nome', 'like', "%{$termo}%")
                                            ->orWhere('clientes.cpf', 'like', "%{$termo}%")
                                            ->orWhere('clientes.conjuge_nome', 'like', "%{$termo}%")
                                            ->orWhere('contas_receber.descricao', 'like', "%{$termo}%")
                                            ->orWhere('contas_receber.inter_nosso_numero', 'like', "%{$termo}%");
                                      });
                              });

                            if ($valorNum !== '' && is_numeric($valorNum)) {
                                $q->orWhere('lancamentos_bancarios.valor', (float) $valorNum);
                            }
                        });
                    })
                    ->formatStateUsing(function ($state, $record) {
                        if ($record->tipo === 'entrada' && str_starts_with(trim((string) $state), 'RECEBIMENTO TITULO')) {
                            $nome = null;
                            if ($record->conciliado && $record->origem_id) {
                                $nome = \App\Models\ContaReceber::find($record->origem_id)?->cliente?->nome;
                            }
                            if (! $nome) {
                                $nome = $record->identificarContaReceberPorBoleto()?->cliente?->nome;
                            }
                            if ($nome) {
                                return "{$nome} - {$state}";
                            }
                        }
                        return $state;
                    }),
                TextColumn::make('contato')->label('Cliente/Fornecedor')->state(fn ($record) => $record->contato)->limit(30),
                TextColumn::make('titulo_descricao')->label('Descrição do título')->state(fn ($record) => $record->titulo_descricao)->limit(40),
                TextColumn::make('tipo')->sortable()->label('Tipo')->badge()
                    ->colors(['success' => 'entrada', 'danger' => 'saida'])
                    ->formatStateUsing(fn ($state) => $state === 'entrada' ? '▲ Entrada' : '▼ Saída'),
                TextColumn::make('valor')->label('Valor')->alignEnd()->sortable()->color(fn ($record) => $record->tipo === 'entrada' ? 'success' : 'danger')
                    ->formatStateUsing(fn ($state, $record) => $record->tipo === 'saida' ? '(R$ '.number_format(abs((float) $state), 2, ',', '.').')' : 'R$ '.number_format((float) $state, 2, ',', '.'))
                    ->summarize(
                        Summarizer::make()->label('Saldo do dia')
                            ->using(function ($query) use ($saldosPorContaEData) {
                                $first = (clone $query)->first();
                                if (! $first) return null;
                                $dataStr = \Illuminate\Support\Carbon::parse($first->data)->toDateString();
                                $key = $first->conta_bancaria_id.'|'.$dataStr;
                                return $saldosPorContaEData[$key] ?? 0;
                            })
                            ->formatStateUsing(fn ($state) => (float) $state < 0 ? '(R$ '.number_format(abs((float) $state), 2, ',', '.').')' : 'R$ '.number_format((float) $state, 2, ',', '.'))
                    ),
                TextColumn::make('saldo_do_dia')
                    ->label('Saldo')
                    ->alignEnd()
                    ->state(fn ($record) => $saldosPorLancamento[$record->id] ?? 0)
                    ->formatStateUsing(fn ($state) => (float) $state < 0 ? '(R$ '.number_format(abs((float) $state), 2, ',', '.').')' : 'R$ '.number_format((float) $state, 2, ',', '.'))
                    ->color(fn ($state) => (float) $state < 0 ? 'danger' : 'gray')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->groups([
                Group::make('data')->label('Data')
                    ->getTitleFromRecordUsing(fn ($record) => $record->data->format('d/m/Y'))
                    ->orderQueryUsing(fn ($query) => $query->orderBy('data', 'desc')),
            ])
            
            ->defaultGroup('data')
            ->groupingDirectionSettingHidden()
            ->filters([
                Filter::make('pendentes')->label('Somente pendentes de conciliação')
                    ->query(fn ($query) => $query->where('origem', 'extrato_inter')->where('conciliado', false)),
                SelectFilter::make('tipo')->options(['entrada' => 'Entrada', 'saida' => 'Saída']),
                Filter::make('periodo')->schema([
                    DatePicker::make('data_de')->label('De')->displayFormat('d/m/Y'),
                    DatePicker::make('data_ate')->label('Até')->displayFormat('d/m/Y'),
                ])->query(fn ($query, array $data) => $query->when($data['data_de'], fn ($q, $v) => $q->whereDate('data', '>=', $v))->when($data['data_ate'], fn ($q, $v) => $q->whereDate('data', '<=', $v)))->columns(2),
            ])
            ->recordActions([
                Action::make('conciliar')->hidden(fn () => ! auth()->user()?->can('Conciliar:LancamentoBancario'))->label('Conciliar')->icon('heroicon-o-link')->color('warning')
                    ->visible(fn (LancamentoBancario $record) => $record->origem === 'extrato_inter' && ! $record->conciliado)
                    ->fillForm(function (LancamentoBancario $record) {
                        $candidato = null;
                        $destino = null;
                        if ($record->tipo === 'saida') {
                            $candidato = \App\Models\ContaPagar::where('status', '!=', 'cancelado')->whereNotIn('id', \App\Models\LancamentoBancario::idsCobertos('saida'))->where(\App\Filament\Resources\LancamentoBancarioResource::escopoConta($record))
                                ->where('valor', $record->valor)
                                ->whereBetween('data_vencimento', [$record->data->copy()->subDays(5), $record->data->copy()->addDays(5)])
                                ->orderByRaw("status = 'pago' ASC")
                                ->orderByRaw('ABS(DATEDIFF(data_vencimento, ?))', [$record->data])
                                ->first();
                            if ($candidato) $destino = 'vincular_cp';
                        } elseif ($record->tipo === 'entrada') {
                            $candidato = \App\Models\ContaReceber::where('status', '!=', 'cancelado')->whereNotIn('id', \App\Models\LancamentoBancario::idsCobertos('entrada'))->where(\App\Filament\Resources\LancamentoBancarioResource::escopoConta($record))
                                ->where('valor', $record->valor)
                                ->whereBetween('data_vencimento', [$record->data->copy()->subDays(5), $record->data->copy()->addDays(5)])
                                ->orderByRaw("status = 'recebido' ASC")
                                ->orderByRaw('ABS(DATEDIFF(data_vencimento, ?))', [$record->data])
                                ->first();
                            if ($candidato) $destino = 'vincular_cr';
                        }
                        if (! $candidato && $record->tipo === 'entrada') {
                            $porBoleto = $record->identificarContaReceberPorBoleto();
                            if ($porBoleto && ! in_array($porBoleto->status, ['recebido', 'cancelado'], true) && ! \App\Models\LancamentoBancario::tituloCoberto('entrada', $porBoleto, $record->id)) {
                                $candidato = $porBoleto;
                                $destino = 'vincular_cr';
                            } elseif ($cliId = $record->sugerirClienteId()) {
                                $abertosCli = \App\Models\ContaReceber::where('cliente_id', $cliId)
                                    ->whereNotIn('status', ['recebido', 'cancelado'])
                                    ->orderBy('data_vencimento')->get();
                                $porCliente = $abertosCli->first(fn ($c) => abs(round((float) $c->valor - (float) $c->valor_recebido, 2) - round((float) $record->valor, 2)) <= 0.05)
                                    ?? $abertosCli->first(fn ($c) => abs($c->valorAtualizadoParaData($record->data) - round((float) $record->valor, 2)) <= 0.05);
                                if ($porCliente && ! \App\Models\LancamentoBancario::tituloCoberto('entrada', $porCliente, $record->id)) {
                                    $candidato = $porCliente;
                                    $destino = 'vincular_cr';
                                }
                            }
                        }
                        $contatoKey = $record->tipo === 'saida' ? $record->sugerirContatoKey() : null;
                        $ultimoCp = null;
                        if ($contatoKey && str_contains($contatoKey, '|')) {
                            [$cTipo, $cId] = explode('|', $contatoKey, 2);
                            $ultimoCp = \App\Models\ContaPagar::where('contato_tipo', $cTipo)
                                ->where('contato_id', $cId)
                                ->latest('id')
                                ->first();
                        }

                        return [
                            'destino' => $destino,
                            'titulo_id' => $candidato?->id,
                            'cliente_id' => $record->tipo === 'entrada' ? $record->sugerirClienteId() : null,
                            'contato_key' => $contatoKey,
                            'descricao_cp' => $record->descricao,
                            
                            'plano_conta_id' => $ultimoCp?->plano_conta_id,
                            'projeto_id' => $ultimoCp?->projeto_id ?? ($record->contaBancaria?->projeto_id ?? null),
                            'fase_padrao_id' => $ultimoCp?->fase_padrao_id,
                        ];
                    })
                    ->modalWidth('3xl')
                    ->schema(function (LancamentoBancario $record) {
                        $opcoes = ['sem_titulo' => 'Conciliar sem título (avulso / terceiros)'];
                        if ($record->tipo === 'saida') $opcoes = ['vincular_cp' => 'Vincular a Conta a Pagar', 'gerar_cp' => 'Gerar nova Conta a Pagar'] + $opcoes;
                        if ($record->tipo === 'entrada') $opcoes = ['vincular_cr' => 'Vincular a Conta a Receber', 'gerar_cr' => 'Gerar nova Conta a Receber'] + $opcoes;
                        $opcoes = $opcoes + ['transferencia' => 'Transferência entre contas'];
                        return [
                            \Filament\Forms\Components\Placeholder::make('resumo_lancamento')
                                ->label('Lançamento do extrato')
                                ->content(fn () => ($record->data?->format('d/m/Y') ?? '—')
                                    . ' • ' . ($record->contaBancaria?->nome ?? 'Conta')
                                    . ' • R$ ' . number_format((float) $record->valor, 2, ',', '.')
                                    . ' — ' . $record->descricao),
                            \Filament\Forms\Components\Radio::make('destino')->label('O que fazer com esse lançamento?')->options($opcoes)->required()->live()->columns(2),
                            \Filament\Forms\Components\Textarea::make('motivo')->label('Motivo (obrigatório)')->required()
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('destino') === 'sem_titulo'),
                            Select::make('conta_contraparte_id')->label('Conta da outra ponta')->native(false)->live()
                                ->options(fn () => \App\Models\ContaBancaria::where('ativo', true)->where('id', '!=', $record->conta_bancaria_id)->pluck('nome', 'id'))
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('destino') === 'transferencia'),
                            Select::make('lancamento_contraparte_id')->label('Lançamento correspondente no extrato da outra conta (se houver)')->native(false)->searchable()
                                ->options(function (\Filament\Schemas\Components\Utilities\Get $get) use ($record) {
                                    if (! $get('conta_contraparte_id')) return [];
                                    return \App\Models\LancamentoBancario::where('origem', 'extrato_inter')->where('conciliado', false)
                                        ->where('conta_bancaria_id', $get('conta_contraparte_id'))
                                        ->where('tipo', $record->tipo === 'saida' ? 'entrada' : 'saida')
                                        ->where('valor', $record->valor)
                                        ->whereBetween('data', [$record->data->copy()->subDays(5), $record->data->copy()->addDays(5)])
                                        ->orderBy('data')->get()
                                        ->mapWithKeys(fn ($l) => [$l->id => "#{$l->id} - " . $l->data->format('d/m/Y') . ' - R$ ' . number_format((float) $l->valor, 2, ',', '.') . " - {$l->descricao}"]);
                                })
                                ->helperText('Se a outra conta também é importada do Inter, selecione aqui o lançamento dela. Deixe vazio só para contas sem extrato (aplicação, caixa).')
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('destino') === 'transferencia' && (bool) $get('conta_contraparte_id')),
                            \Filament\Forms\Components\Placeholder::make('aviso_baixa_manual')->label('')
                                ->content('Títulos já com baixa manual aparecem marcados com "(já baixado)" — selecionar um deles apenas confirma a baixa com o extrato, sem alterar valores.')
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => in_array($get('destino'), ['vincular_cp', 'vincular_cr'])),
                            Select::make('titulo_id')->label('Título')->searchable()->native(false)
                                ->options(function (\Filament\Schemas\Components\Utilities\Get $get) use ($record) {
                                    if ($get('destino') === 'vincular_cp') {
                                        return \App\Models\ContaPagar::where('status', '!=', 'cancelado')->whereNotIn('id', \App\Models\LancamentoBancario::idsCobertos('saida'))->where(\App\Filament\Resources\LancamentoBancarioResource::escopoConta($record))->get()->mapWithKeys(fn ($c) => [$c->id => "#{$c->id} - {$c->descricao} - {$c->nome_contato} - Venc: " . $c->data_vencimento?->format('d/m/Y') . " - R$ " . number_format($c->valor, 2, ',', '.') . ($c->status === 'pago' ? ' (já baixado)' : '')]);
                                    }
                                    if ($get('destino') === 'vincular_cr') {
                                        return \App\Models\ContaReceber::where('status', '!=', 'cancelado')->whereNotIn('id', \App\Models\LancamentoBancario::idsCobertos('entrada'))->where(\App\Filament\Resources\LancamentoBancarioResource::escopoConta($record))->with('cliente')->get()->mapWithKeys(fn ($c) => [$c->id => "#{$c->id} - {$c->descricao} - " . ($c->cliente->nome ?? 'sem cliente') . " - Venc: " . $c->data_vencimento?->format('d/m/Y') . " - R$ " . number_format($c->valor, 2, ',', '.') . ($c->status === 'recebido' ? ' (já baixado)' : '')]);
                                    }
                                    return [];
                                })
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => in_array($get('destino'), ['vincular_cp', 'vincular_cr'])),
                            \Filament\Forms\Components\Toggle::make('quitar_outros')->label('Este lançamento também quita outros títulos')->live()
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('destino') === 'vincular_cr'),
                            Select::make('titulos_extra')->label('Outros títulos a quitar')->multiple()->searchable()->native(false)
                                ->options(fn () => \App\Models\ContaReceber::whereNotIn('status', ['recebido', 'cancelado'])->where(\App\Filament\Resources\LancamentoBancarioResource::escopoConta($record))->with('cliente')->get()->mapWithKeys(fn ($c) => [$c->id => "#{$c->id} - {$c->descricao} - " . ($c->cliente->nome ?? 'sem cliente') . ' - Venc: ' . $c->data_vencimento?->format('d/m/Y') . ' - Saldo R$ ' . number_format((float) $c->valor - (float) $c->valor_recebido, 2, ',', '.')]))
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('destino') === 'vincular_cr' && (bool) $get('quitar_outros')),
                            Select::make('cliente_id')->label('Cliente')->options(fn () => \App\Models\Cliente::orderBy('nome')->pluck('nome', 'id'))->searchable()->native(false)
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('destino') === 'gerar_cr'),
                            \Filament\Schemas\Components\Grid::make(12)
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('destino') === 'gerar_cp')
                                ->schema([
                                    \Filament\Forms\Components\TextInput::make('descricao_cp')
                                        ->label('Descrição da Conta a Pagar')
                                        ->required(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('destino') === 'gerar_cp')
                                        ->maxLength(255)
                                        ->columnSpan(8),
                                    \Filament\Forms\Components\TextInput::make('numero_documento')
                                        ->label('Nº Documento / NF')
                                        ->maxLength(100)
                                        ->columnSpan(4),
                            Select::make('contato_key')
                                ->label('Contato')
                                ->options(fn () => \App\Models\Contato::optionsParaSelect())
                                ->searchable()
                                ->native(false)
                                ->live()
                                ->getSearchResultsUsing(function (string $search): array {
                                    $termo = trim($search);
                                    $resultados = \App\Models\Contato::query()
                                        ->where(function ($q) use ($termo) {
                                            $q->where('nome', 'like', "%{$termo}%")
                                              ->orWhere('cpf_cnpj', 'like', "%{$termo}%");
                                        })
                                        ->orderBy('nome')
                                        ->limit(30)
                                        ->get()
                                        ->mapWithKeys(function ($c) {
                                            $label = ucfirst($c->contato_tipo) . ' - ' . $c->nome;
                                            if ($c->cpf_cnpj) {
                                                $label .= ' (' . $c->cpf_cnpj . ')';
                                            }
                                            return [$c->contato_tipo . '|' . $c->contato_id => $label];
                                        })
                                        ->toArray();

                                    if (mb_strlen($termo) >= 2) {
                                        $existeExato = collect($resultados)->contains(
                                            fn ($label) => mb_strtolower(trim(preg_replace('/^[^-]+-\s*|\s*\([^)]*\)$/', '', $label))) === mb_strtolower($termo)
                                        );
                                        if (! $existeExato) {
                                            $resultados['novo|' . $termo] = '+ Criar novo contato: "' . $termo . '"';
                                        }
                                    }

                                    return $resultados;
                                })
                                ->getOptionLabelUsing(function ($value): ?string {
                                    $val = (string) $value;
                                    if (str_starts_with($val, 'novo|')) {
                                        return '+ Novo contato: ' . substr($val, 5);
                                    }
                                    return \App\Models\Contato::optionsParaSelect()[$val] ?? $val;
                                })
                                ->afterStateUpdated(function ($state, \Filament\Schemas\Components\Utilities\Set $set, \Filament\Schemas\Components\Utilities\Get $get) {
                                    if (! $state || str_starts_with((string) $state, 'novo|') || ! str_contains((string) $state, '|')) return;
                                    [$cTipo, $cId] = explode('|', (string) $state, 2);
                                    $ultimo = \App\Models\ContaPagar::where('contato_tipo', $cTipo)->where('contato_id', $cId)->latest('id')->first();
                                    if (! $ultimo) return;
                                    if (! $get('plano_conta_id') && $ultimo->plano_conta_id) $set('plano_conta_id', $ultimo->plano_conta_id);
                                    if (! $get('projeto_id') && $ultimo->projeto_id) $set('projeto_id', $ultimo->projeto_id);
                                    if (! $get('fase_padrao_id') && $ultimo->fase_padrao_id) $set('fase_padrao_id', $ultimo->fase_padrao_id);
                                })
                                ->columnSpan(6),
                            \Filament\Forms\Components\Radio::make('novo_contato_tipo')
                                ->label('Novo contato — cadastrar como:')
                                ->options([
                                    'fornecedor' => 'Fornecedor',
                                    'prestador' => 'Prestador',
                                    'funcionario' => 'Funcionário',
                                    'corretor' => 'Corretor',
                                    'imobiliaria' => 'Imobiliária',
                                    'cliente' => 'Cliente',
                                ])
                                ->default('fornecedor')
                                ->inline()
                                ->inlineLabel(false)
                                ->required(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('destino') === 'gerar_cp' && str_starts_with((string) $get('contato_key'), 'novo|'))
                                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('destino') === 'gerar_cp' && str_starts_with((string) $get('contato_key'), 'novo|'))
                                ->columnSpan(12),
                            Select::make('plano_conta_id')->label('Plano de Conta')->options(fn () => \App\Models\PlanoConta::where('tipo', 'despesa')->where('ativo', true)->pluck('nome', 'id'))->searchable()->native(false)
                                ->required(fn (\Filament\Schemas\Components\Utilities\Get $get) => $get('destino') === 'gerar_cp')
                                ->columnSpan(6),
                            Select::make('projeto_id')->label('Empreendimento')->options(fn () => \App\Models\Projeto::pluck('nome', 'id'))->searchable()->native(false)
                                ->columnSpan(6),
                            Select::make('fase_padrao_id')->label('Tipo')->options(fn () => \App\Models\FasePadrao::orderBy('ordem')->pluck('nome', 'id'))->searchable()->native(false)
                                ->columnSpan(6),
                            \Filament\Forms\Components\Textarea::make('observacoes_cp')
                                ->label('Observações (opcional)')
                                ->rows(1)
                                ->columnSpan(12),
                                ]),
                        ];
                    })
                    ->action(function (LancamentoBancario $record, array $data) {
                        if (($data['destino'] ?? null) === 'transferencia') {
                            try {
                                \Illuminate\Support\Facades\DB::transaction(function () use ($record, $data) {
                                    $contraId = (int) ($data['conta_contraparte_id'] ?? 0);
                                    if (! $contraId) throw new \InvalidArgumentException('Selecione a conta da outra ponta da transferência.');
                                    $grupo = (string) \Illuminate\Support\Str::uuid();
                                    $nomeContra = \App\Models\ContaBancaria::find($contraId)?->nome;
                                    $obs = trim(($record->observacoes ? $record->observacoes . ' | ' : '') . 'Transferência ' . ($record->tipo === 'saida' ? 'para ' : 'de ') . $nomeContra);
                                    $marca = ['conciliado' => true, 'conciliado_em' => now(), 'conciliado_por' => auth()->id(), 'origem_id' => null, 'transferencia_grupo' => $grupo];
                                    if (! empty($data['lancamento_contraparte_id'])) {
                                        $par = \App\Models\LancamentoBancario::lockForUpdate()->find($data['lancamento_contraparte_id']);
                                        if (! $par || $par->conciliado || (int) $par->conta_bancaria_id !== $contraId || $par->tipo === $record->tipo || round((float) $par->valor, 2) !== round((float) $record->valor, 2)) {
                                            throw new \InvalidArgumentException('O lançamento escolhido não corresponde a esta transferência (conta, tipo ou valor) ou já está conciliado.');
                                        }
                                        $par->update($marca + ['observacoes' => trim(($par->observacoes ? $par->observacoes . ' | ' : '') . 'Transferência ' . ($par->tipo === 'saida' ? 'para ' : 'de ') . ($record->contaBancaria->nome ?? ''))]);
                                    } else {
                                        if (\App\Models\ConfiguracaoInter::where('conta_bancaria_id', $contraId)->exists()) {
                                            throw new \InvalidArgumentException('A outra conta também é importada do Inter. Aguarde o lançamento aparecer no extrato dela e selecione-o, para não contar a transferência duas vezes no saldo.');
                                        }
                                        \App\Models\LancamentoBancario::create([
                                            'conta_bancaria_id' => $contraId, 'tipo' => $record->tipo === 'saida' ? 'entrada' : 'saida',
                                            'descricao' => 'Transferência ' . ($record->tipo === 'saida' ? 'de ' : 'para ') . ($record->contaBancaria->nome ?? ''),
                                            'valor' => $record->valor, 'data' => $record->data, 'origem' => 'transferencia', 'transferencia_grupo' => $grupo,
                                            'conciliado' => true, 'conciliado_em' => now(),
                                        ]);
                                    }
                                    $record->update($marca + ['observacoes' => $obs]);
                                });
                                \Filament\Notifications\Notification::make()->title('Transferência conciliada')->success()->send();
                            } catch (\Throwable $e) {
                                \Filament\Notifications\Notification::make()->title('Falha ao conciliar transferência')->body($e->getMessage())->danger()->send();
                            }
                            return;
                        }

                      try {
                        if ($data['destino'] === 'sem_titulo') {
                            $record->update(['conciliado' => true, 'conciliado_em' => now(), 'conciliado_por' => auth()->id(), 'origem_id' => null,
                                'observacoes' => trim(($record->observacoes ? $record->observacoes . ' | ' : '') . 'Conciliado sem título: ' . ($data['motivo'] ?? ''))]);
                        } elseif ($data['destino'] === 'vincular_cp') {
                            if (! $record->conta_bancaria_id) throw new \InvalidArgumentException('Lançamento bancário sem conta bancária vinculada.');
                            $conta = \App\Models\ContaPagar::find($data['titulo_id']);
                            if (! $conta) throw new \InvalidArgumentException('Selecione um título para vincular.');
                            if (\App\Models\LancamentoBancario::tituloCoberto('saida', $conta, $record->id)) throw new \InvalidArgumentException('Este título já está totalmente coberto por outro lançamento do extrato. Se o banco recebeu em duplicidade, trate como pagamento em duplicidade (devolução/crédito) em vez de conciliar de novo.');
                            if ($conta && ! in_array($conta->status, ['pago', 'cancelado'], true)) {
                                $conta->darBaixa($record->valor, $record->data->toDateString(), $record->conta_bancaria_id);
                            }
                            $conta?->refresh();
                            $updatesCr = ['conciliado_bancariamente' => true, 'conta_bancaria_id' => $record->conta_bancaria_id];
                            if ($conta && empty($conta->inter_nosso_numero) && preg_match('/RECEBIMENTO\\s+TITULO.*?(\\d+)\\s*$/i', (string) $record->descricao, $mNosso)) {
                                $updatesCr['inter_nosso_numero'] = ltrim($mNosso[1], '0');
                            }
                            $conta?->update($updatesCr);
                            $record->update(['conciliado' => true, 'conciliado_em' => now(), 'conciliado_por' => auth()->id(), 'origem_id' => $conta?->id]);
                        } elseif ($data['destino'] === 'vincular_cr') {
                            if (! $record->conta_bancaria_id) throw new \InvalidArgumentException('Lançamento bancário sem conta bancária vinculada.');
                            $conta = \App\Models\ContaReceber::find($data['titulo_id']);
                            if (! $conta) throw new \InvalidArgumentException('Selecione um título para vincular.');
                            if (\App\Models\LancamentoBancario::tituloCoberto('entrada', $conta, $record->id)) throw new \InvalidArgumentException('Este título já está totalmente coberto por outro lançamento do extrato. Se o banco recebeu em duplicidade, trate como pagamento em duplicidade (devolução/crédito) em vez de conciliar de novo.');
                            $saldoAtualConta = round((float) $conta->valor - (float) $conta->valor_recebido, 2);
                            if ($conta->status === 'recebido' && $saldoAtualConta > 0.01) {
                                $conta->update(['status' => 'parcial', 'conta_bancaria_id' => $conta->conta_bancaria_id ?: $record->conta_bancaria_id]);
                            }
                            if ($conta && ! in_array($conta->status, ['recebido', 'cancelado'], true)) {
                                $ids = ! empty($data['quitar_outros'])
                                    ? array_values(array_unique(array_merge([$conta->id], array_map('intval', $data['titulos_extra'] ?? []))))
                                    : [$conta->id];
                                $titulos = \App\Models\ContaReceber::whereIn('id', $ids)->whereNotIn('status', ['recebido', 'cancelado'])->orderBy('data_vencimento')->get();
                                $restante = round((float) $record->valor, 2);
                                \Illuminate\Support\Facades\DB::transaction(function () use ($titulos, $record, &$restante) {
                                    if ($titulos->isEmpty()) {
                                        throw new \InvalidArgumentException('Nenhum título em aberto para receber este lançamento.');
                                    }
                                    $svc = app(\App\Services\Financeiro\ContaReceberService::class);
                                    $ultimoId = $titulos->last()->id;
                                    foreach ($titulos as $t) {
                                        if ($restante <= 0) break;
                                        $saldo = round((float) $t->valor - (float) $t->valor_recebido, 2);
                                        // o último título recebe também a diferença (juros/multa = valor_recebido - valor)
                                        $pagar = $t->id === $ultimoId ? $restante : min($saldo, $restante);
                                        if ($pagar <= 0) continue;
                                        $svc->darBaixa($t, $pagar, $record->data->toDateString(), $record->conta_bancaria_id, true);
                                        $restante = round($restante - $pagar, 2);
                                    }
                                });
                            }
                            $conta?->refresh();
                            $updatesCr = ['conciliado_bancariamente' => true, 'conta_bancaria_id' => $record->conta_bancaria_id];
                            if ($conta && empty($conta->inter_nosso_numero) && preg_match('/RECEBIMENTO\\s+TITULO.*?(\\d+)\\s*$/i', (string) $record->descricao, $mNosso)) {
                                $updatesCr['inter_nosso_numero'] = ltrim($mNosso[1], '0');
                            }
                            $conta?->update($updatesCr);
                            $record->update(['conciliado' => true, 'conciliado_em' => now(), 'conciliado_por' => auth()->id(), 'origem_id' => $conta?->id]);
                        } elseif ($data['destino'] === 'gerar_cp') {
                            if (! $record->conta_bancaria_id) throw new \InvalidArgumentException('Lançamento bancário sem conta bancária vinculada.');
                            $rawContato = (string) ($data['contato_key'] ?? '');
                            if (str_starts_with($rawContato, 'novo|')) {
                                $nomeNovo = trim(substr($rawContato, 5));
                                $docNovo = null;
                                if (preg_match('/(\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}|\d{3}\.?\d{3}\.?\d{3}-?\d{2})/', (string) $record->descricao, $mDoc)) {
                                    $docNovo = $mDoc[1];
                                }
                                $tipoNovo = $data['novo_contato_tipo'] ?? 'fornecedor';
                                $obsRapida = 'Cadastro rápido via conciliação';

                                [$contatoTipo, $contatoId] = match ($tipoNovo) {
                                    'prestador' => [
                                        'prestador',
                                        \App\Models\Prestador::firstOrCreate(
                                            ['nome' => $nomeNovo],
                                            ['cpf_cnpj' => $docNovo, 'observacoes' => $obsRapida, 'ativo' => true]
                                        )->id,
                                    ],
                                    'funcionario' => [
                                        'funcionario',
                                        \App\Models\Funcionario::firstOrCreate(
                                            ['nome' => $nomeNovo],
                                            ['cpf' => $docNovo, 'status' => 'ativo', 'projeto_id' => $data['projeto_id'] ?? null, 'comentarios' => $obsRapida]
                                        )->id,
                                    ],
                                    'corretor' => [
                                        'corretor',
                                        \App\Models\Corretor::firstOrCreate(
                                            ['nome' => $nomeNovo],
                                            ['cpf_cnpj' => $docNovo, 'observacoes' => $obsRapida, 'ativo' => true]
                                        )->id,
                                    ],
                                    'imobiliaria' => [
                                        'imobiliaria',
                                        \App\Models\Imobiliaria::firstOrCreate(
                                            ['nome' => $nomeNovo]
                                        )->id,
                                    ],
                                    'cliente' => [
                                        'cliente',
                                        \App\Models\Cliente::firstOrCreate(
                                            ['nome' => $nomeNovo],
                                            ['cpf' => $docNovo, 'observacoes' => $obsRapida, 'ativo' => true]
                                        )->id,
                                    ],
                                    default => [
                                        'fornecedor',
                                        \App\Models\Fornecedor::firstOrCreate(
                                            ['nome' => $nomeNovo],
                                            ['cnpj' => $docNovo, 'observacoes' => $obsRapida, 'ativo' => true]
                                        )->id,
                                    ],
                                };
                            } else {
                                [$contatoTipo, $contatoId] = str_contains($rawContato, '|') ? explode('|', $rawContato, 2) : [null, null];
                            }
                            $novaConta = \App\Models\ContaPagar::create([
                                'descricao' => trim((string) ($data['descricao_cp'] ?? '')) ?: $record->descricao,
                                'numero_documento' => trim((string) ($data['numero_documento'] ?? '')) ?: null,
                                'contato_tipo' => $contatoTipo,
                                'contato_id' => $contatoId,
                                'plano_conta_id' => $data['plano_conta_id'] ?? null,
                                'projeto_id' => $data['projeto_id'] ?? null,
                                'fase_padrao_id' => $data['fase_padrao_id'] ?? null,
                                'observacoes' => trim((string) ($data['observacoes_cp'] ?? '')) ?: null,
                                'valor' => $record->valor,
                                'valor_pago' => $record->valor,
                                'data_vencimento' => $record->data,
                                'data_pagamento' => $record->data,
                                'conta_bancaria_id' => $record->conta_bancaria_id,
                                'status' => 'pago',
                                'conciliado_bancariamente' => true,
                            ]);
                            $record->update(['conciliado' => true, 'conciliado_em' => now(), 'conciliado_por' => auth()->id(), 'origem_id' => $novaConta->id]);
                        } elseif ($data['destino'] === 'gerar_cr') {
                            if (! $record->conta_bancaria_id) throw new \InvalidArgumentException('Lançamento bancário sem conta bancária vinculada.');
                            $novaConta = \App\Models\ContaReceber::create([
                                'descricao' => $record->descricao,
                                'cliente_id' => $data['cliente_id'] ?? null,
                                'conta_bancaria_id' => $record->conta_bancaria_id,
                                'valor' => $record->valor,
                                'valor_recebido' => $record->valor,
                                'data_vencimento' => $record->data,
                                'data_recebimento' => $record->data,
                                'status' => 'recebido',
                                'conciliado_bancariamente' => true,
                            ]);
                            $record->update(['conciliado' => true, 'conciliado_em' => now(), 'conciliado_por' => auth()->id(), 'origem_id' => $novaConta->id]);
                        }
                        Notification::make()->title('Lançamento conciliado')->success()->send();
                      } catch (\Throwable $e) {
                        report($e);
                        Notification::make()->title('Falha ao conciliar')->body($e->getMessage())->danger()->send();
                      }
                    }),
                Action::make('desfazerConciliacao')->hidden(fn () => ! auth()->user()?->can('Desfazer:LancamentoBancario'))->label('Desfazer')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                    ->visible(fn (LancamentoBancario $record) => $record->origem === 'extrato_inter' && $record->conciliado)
                    ->requiresConfirmation()
                    ->modalHeading('Desfazer conciliação')
                    ->modalDescription('O lançamento volta pra pendente. Se o título vinculado tiver sido baixado por essa conciliação, você pode reverter a baixa também.')
                    ->schema([
                        \Filament\Forms\Components\Checkbox::make('reverter_titulo')
                            ->label('Também reverter a baixa do título vinculado (volta para aberto/vencido, zera valor recebido/pago)')
                            ->default(false)
                            ->helperText('Cuidado: se o título tiver recebido outros pagamentos parciais além deste, eles também serão zerados — não há como reverter só este pagamento isoladamente.'),
                    ])
                    ->action(function (LancamentoBancario $record, array $data) {
                        if (! empty($data['reverter_titulo']) && $record->origem_id) {
                            if ($record->tipo === 'entrada') {
                                $conta = \App\Models\ContaReceber::find($record->origem_id);
                                if ($conta) {
                                    $novoStatus = $conta->data_vencimento && $conta->data_vencimento->isPast() ? 'vencido' : 'aberto';
                                    $conta->update(['status' => $novoStatus, 'valor_recebido' => 0, 'data_recebimento' => null, 'conciliado_bancariamente' => false]);
                                }
                            } elseif ($record->tipo === 'saida') {
                                $conta = \App\Models\ContaPagar::find($record->origem_id);
                                if ($conta) {
                                    $novoStatus = $conta->data_vencimento && $conta->data_vencimento->isPast() ? 'vencido' : 'aberto';
                                    $conta->update(['status' => $novoStatus, 'valor_pago' => 0, 'data_pagamento' => null, 'conciliado_bancariamente' => false]);
                                }
                            }
                        } elseif ($record->origem_id) {
                            if ($record->tipo === 'entrada') {
                                \App\Models\ContaReceber::whereKey($record->origem_id)->update(['conciliado_bancariamente' => false]);
                            } elseif ($record->tipo === 'saida') {
                                \App\Models\ContaPagar::whereKey($record->origem_id)->update(['conciliado_bancariamente' => false]);
                            }
                        }

                        if ($record->transferencia_grupo) {
                            \App\Models\LancamentoBancario::where('transferencia_grupo', $record->transferencia_grupo)->where('origem', 'transferencia')->where('id', '!=', $record->id)->delete();
                            \App\Models\LancamentoBancario::where('transferencia_grupo', $record->transferencia_grupo)->where('origem', 'extrato_inter')->where('id', '!=', $record->id)
                                ->update(['conciliado' => false, 'conciliado_em' => null, 'conciliado_por' => null, 'transferencia_grupo' => null]);
                        }
                        $record->update(['conciliado' => false, 'conciliado_em' => null, 'conciliado_por' => null, 'origem_id' => null, 'transferencia_grupo' => null]);
                        Notification::make()->title('Conciliação desfeita')->success()->send();
                    }),
                EditAction::make()->slideOver()->iconButton()->visible(fn (LancamentoBancario $record) => $record->origem === 'manual'),
                DeleteAction::make()->iconButton()->visible(fn (LancamentoBancario $record) => $record->origem === 'manual'),
            ])
            ->toolbarActions([])->defaultSort('data', 'desc')->dragReorderableColumns()->stickableColumns();
    }


    /** Candidatos so da empresa do lancamento: ignora titulos de OUTRA conta Inter; titulos sem conta valem so para a conta padrao. */
    public static function escopoConta(LancamentoBancario $r): \Closure
    {
        $outras = \App\Models\ConfiguracaoInter::where('ativo', true)
            ->where('conta_bancaria_id', '!=', (int) $r->conta_bancaria_id)
            ->pluck('conta_bancaria_id')->filter()->values()->all();
        $ehPadrao = (int) $r->conta_bancaria_id === (int) \App\Models\ConfiguracaoInter::atual()->conta_bancaria_id;

        return function ($w) use ($outras, $ehPadrao, $r) {
            if (! $ehPadrao) {
                $w->where('conta_bancaria_id', $r->conta_bancaria_id);
                return;
            }
            $w->where(function ($x) use ($outras) {
                $x->whereNotNull('conta_bancaria_id');
                if ($outras) {
                    $x->whereNotIn('conta_bancaria_id', $outras);
                }
            });
            if ($ehPadrao) {
                $w->orWhereNull('conta_bancaria_id');
            }
        };
    }

    public static function getPages(): array
    {
        return ['index' => ListLancamentosBancarios::route('/')];
    }
}
