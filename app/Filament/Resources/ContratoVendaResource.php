<?php
namespace App\Filament\Resources;

use Filament\Tables\Columns\Summarizers\Count;
use Filament\Tables\Columns\Summarizers\Sum;

use Filament\Tables\Grouping\Group;

use App\Filament\Actions\VerDossieClienteAction;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Filters\SelectFilter;
use Filament\Actions\Action;
use Carbon\Carbon;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\ContratoVendaResource\Pages\ListContratosVenda;
use App\Filament\Resources\ContratoVendaResource\Pages\CreateContratoVenda;
use App\Filament\Resources\ContratoVendaResource\Pages\EditContratoVenda;
use App\Filament\Resources\ContratoVendaResource\Pages;
use App\Models\ContratoVenda;
use App\Models\ContaReceber;
use App\Models\Balao;
use App\Models\Unidade;
use App\Models\Cliente;
use App\Models\Corretor;
use App\Models\PlanoConta;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
class ContratoVendaResource extends Resource
{
    protected static ?string $model = ContratoVenda::class;
    protected static ?string $modelLabel = 'Contrato de Venda';
    protected static ?string $pluralModelLabel = 'Contratos de Venda';
    protected static bool $hasTitleCaseModelLabel = false;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $navigationLabel = 'Contratos de Venda';
    protected static string | \UnitEnum | null $navigationGroup = 'Vendas';
    protected static ?int $navigationSort = 3;
    protected static ?string $slug = 'contratos-venda';
    protected static function calcularPMT(float $pv, float $taxa, int $n): float
    {
        if ($pv <= 0 || $n <= 0) return 0;
        if ($taxa <= 0) return round($pv / $n, 2);
        $i = $taxa / 100;
        return round($pv * $i / (1 - pow(1 + $i, -$n)), 2);
    }
    protected static function recalcParcelamento(callable $set, callable $get): void
    {
        $baloes = array_sum(array_map(fn ($b) => (float) ($b['valor'] ?? 0), is_array($get('baloes')) ? $get('baloes') : []));
        $parc = round((float)$get('valor_venda') - (float)$get('valor_sinal') - (float)$get('valor_fgts') - (float)$get('valor_subsidio') - (float)$get('valor_financiamento') - $baloes, 2);
        $set('valor_parcelamento', max(0, $parc));
        $set('valor_parcela', static::calcularPMT(max(0, $parc), (float)$get('taxa_juros') ?: 1.2, (int)$get('qtd_parcelas')));
    }
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dados do Contrato')->schema([
                TextInput::make('numero')->label('Número')->disabled()->dehydrated(false)->maxLength(20),
                Select::make('status')->label('Status')->native(false)->default('ativo')->disabled(fn (string $operation) => $operation === 'edit' && ! auth()->user()?->can('Distratar:ContratoVenda'))->options(['ativo' => 'Ativo', 'distratado' => 'Distratado', 'cancelado' => 'Cancelado']),
                DatePicker::make('data_contrato')->label('Data do Contrato')->displayFormat('d/m/Y')->default(now())->required(),
                DatePicker::make('data_entrega_prevista')->label('Previsão de Entrega')->displayFormat('d/m/Y'),
            ])->columns(2)->columnSpanFull(),
            Section::make('Partes')->schema([
                Select::make('unidade_id')->label('Unidade')
                    ->options(function ($record) {
                        return Unidade::where(function ($q) use ($record) { $q->where('status', 'disponivel'); if ($record) $q->orWhere('id', $record->unidade_id); })->with('projeto')->get()
                            ->mapWithKeys(fn ($u) => [$u->id => ($u->projeto->nome ?? '?').' - '.$u->identificacao.' (R$ '.number_format($u->valor_tabela, 2, ',', '.').')']);
                    })->searchable()->native(false)->required()->live()
                    ->afterStateUpdated(function (callable $set, callable $get, $state) {
                        if ($state) { $u = Unidade::find($state); if ($u) { $set('valor_venda', $u->valor_tabela); $set('valor_comissao', round($u->valor_tabela * 4.5 / 100, 2)); static::recalcParcelamento($set, $get); } }
                    }),
                Hidden::make('projeto_id'),
                Select::make('cliente_id')->label('Cliente')->options(Cliente::where('ativo', true)->pluck('nome', 'id'))->searchable()->native(false)->required()->preload()
                    ->createOptionForm([
                        TextInput::make('nome')->label('Nome')->required()->maxLength(150)->columnSpanFull(),
                        TextInput::make('cpf')->label('CPF')->maxLength(14),
                        TextInput::make('email')->label('E-mail')->email()->maxLength(100),
                        TextInput::make('telefone')->label('Telefone')->maxLength(20),
                    ])->columns(2)
                    ->createOptionUsing(fn (array $data) => Cliente::create($data + ['ativo' => true])->id),
                Select::make('corretor_id')->label('Corretor')->options(Corretor::where('ativo', true)->pluck('nome', 'id'))->searchable()->native(false)->nullable()->preload()
                    ->createOptionForm([
                        TextInput::make('nome')->label('Nome')->required()->maxLength(150)->columnSpanFull(),
                        TextInput::make('cpf_cnpj')->label('CPF/CNPJ')->maxLength(18),
                        TextInput::make('creci')->label('CRECI')->maxLength(20),
                        TextInput::make('telefone')->label('Telefone')->maxLength(20),
                    ])->columns(2)
                    ->createOptionUsing(fn (array $data) => Corretor::create($data + ['ativo' => true])->id),
            ])->columns(2)->columnSpanFull(),
            Section::make('Composição do Valor')->schema([
                TextInput::make('valor_venda')->label('Valor Total de Venda')->numeric()->prefix('R$')->step(0.01)->required()->live(onBlur: true)
                    ->afterStateUpdated(function (callable $set, callable $get, $state) { $set('valor_comissao', round((float)$state * 4.5 / 100, 2)); static::recalcParcelamento($set, $get); }),
                TextInput::make('valor_comissao')->label('Comissão (4,5%)')->numeric()->prefix('R$')->step(0.01)->readOnly(),
                TextInput::make('valor_sinal')->label('Sinal')->numeric()->prefix('R$')->step(0.01)->default(0)->live(onBlur: true)->afterStateUpdated(fn (callable $set, callable $get) => static::recalcParcelamento($set, $get)),
                TextInput::make('valor_fgts')->label('FGTS')->numeric()->prefix('R$')->step(0.01)->default(0)->live(onBlur: true)->afterStateUpdated(fn (callable $set, callable $get) => static::recalcParcelamento($set, $get)),
                TextInput::make('valor_subsidio')->label('Subsídio')->numeric()->prefix('R$')->step(0.01)->default(0)->live(onBlur: true)->afterStateUpdated(fn (callable $set, callable $get) => static::recalcParcelamento($set, $get)),
                TextInput::make('valor_financiamento')->label('Financiamento Bancário')->numeric()->prefix('R$')->step(0.01)->default(0)->live(onBlur: true)->afterStateUpdated(fn (callable $set, callable $get) => static::recalcParcelamento($set, $get)),
            ])->columns(3)->columnSpanFull(),
            Section::make('Parcelamento Direto')->schema([
                Repeater::make('baloes')->label('Balões (Reforços)')
                    ->relationship('baloes')
                    ->schema([
                        TextInput::make('ordem')->label('Nº')->numeric()->default(1)->columnSpan(1)->required(),
                        TextInput::make('descricao')->label('Descrição')->maxLength(100)->default('Balão')->columnSpan(1)->required(),
                        TextInput::make('valor')->label('Valor')->numeric()->prefix('R$')->step(0.01)->columnSpan(1)->required(),
                        DatePicker::make('data_vencimento')->label('Vencimento')->displayFormat('d/m/Y')->columnSpan(1)->required(),
                    ])->columns(4)->collapsible()->defaultItems(0)->orderColumn('ordem')->live()->afterStateUpdated(fn (callable $set, callable $get) => static::recalcParcelamento($set, $get))->columnSpanFull(),

                DatePicker::make('data_primeira_parcela')->label('Vencimento da 1ª Parcela')->displayFormat('d/m/Y')->default(now()->addMonth()),
                TextInput::make('valor_parcelamento')->label('Valor Total do Parcelamento')->numeric()->prefix('R$')->step(0.01)->default(0)->readOnly(),
                TextInput::make('qtd_parcelas')->label('Nº de Parcelas')->numeric()->default(0)->minValue(0)->live(onBlur: true)->afterStateUpdated(fn (callable $set, callable $get) => static::recalcParcelamento($set, $get)),
                TextInput::make('taxa_juros')->label('Taxa de Juros (% a.m.)')->numeric()->suffix('% a.m.')->step(0.001)->default(1.200)->live(onBlur: true)->afterStateUpdated(fn (callable $set, callable $get) => static::recalcParcelamento($set, $get)),
                TextInput::make('valor_parcela')->label('Valor da Parcela (PMT)')->numeric()->prefix('R$')->step(0.01)->readOnly(),
                Textarea::make('observacoes')->label('Observações')->rows(2)->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
        ]);
    }
    public static function table(Table $table): Table
    {
        /** @var \Hydrat\TableLayoutToggle\Concerns\HasToggleableTable $livewire */
        $livewire = $table->getLivewire();
        return $table
        ->columns($livewire->isGridLayout() ? static::getGridTableColumns() : static::getListTableColumns())
        ->contentGrid(fn () => $livewire->isListLayout() ? null : ['md' => 2, 'lg' => 3])
        ->groups([
            Group::make('unidade.projeto.nome')
                ->label('Projeto')
                ->titlePrefixedWithLabel(false)
                ->getTitleFromRecordUsing(function ($record, $livewire) {
                    static $totais = null;
                    if ($totais === null) {
                        $totais = (clone $livewire->getFilteredTableQuery())
                            ->reorder()
                            ->with('unidade:id,projeto_id')
                            ->get(['id', 'unidade_id', 'valor_venda'])
                            ->groupBy(fn ($c) => $c->unidade?->projeto_id ?? 0)
                            ->map(fn ($items) => [
                                'qtd' => $items->count(),
                                'total' => $items->sum('valor_venda'),
                            ]);
                    }

                    $projeto = $record->unidade?->projeto;
                    $nome = $projeto?->nome ?? 'Sem Projeto';
                    $info = $totais[$projeto?->id ?? 0] ?? null;

                    if (! $info) {
                        return $nome;
                    }

                    $qtd = $info['qtd'];
                    $total = 'R$ ' . number_format((float) $info['total'], 2, ',', '.');

                    return "{$nome} — {$qtd} " . ($qtd === 1 ? 'unidade' : 'unidades') . " • {$total}";
                })
                ->collapsible(),
        ])
        ->filters([SelectFilter::make('status')->options(['ativo' => 'Ativo', 'distratado' => 'Distratado', 'cancelado' => 'Cancelado'])])
        ->recordActions([
            \Filament\Actions\ActionGroup::make([
                VerDossieClienteAction::make(),

                Action::make('baixar_contrato')
                    ->label(fn (ContratoVenda $record) => filled($record->documentoAssinafy('contrato')?->pdf_assinado_path)
                        ? 'Contrato Assinado (PDF)'
                        : 'Contrato Original (PDF)')
                    ->icon('heroicon-o-document-text')
                    ->color(fn (ContratoVenda $record) => filled($record->documentoAssinafy('contrato')?->pdf_assinado_path) ? 'success' : 'gray')
                    ->visible(fn (ContratoVenda $record) => $record->linkDocumentoAssinafy('contrato') !== null)
                    ->url(fn (ContratoVenda $record) => $record->linkDocumentoAssinafy('contrato'), shouldOpenInNewTab: true),

                Action::make('baixar_confissao')
                    ->label(fn (ContratoVenda $record) => filled($record->documentoAssinafy('confissao_divida')?->pdf_assinado_path)
                        ? 'Confissão Assinada (PDF)'
                        : 'Confissão Original (PDF)')
                    ->icon('heroicon-o-document-check')
                    ->color(fn (ContratoVenda $record) => filled($record->documentoAssinafy('confissao_divida')?->pdf_assinado_path) ? 'success' : 'gray')
                    ->visible(fn (ContratoVenda $record) => $record->linkDocumentoAssinafy('confissao_divida') !== null)
                    ->url(fn (ContratoVenda $record) => $record->linkDocumentoAssinafy('confissao_divida'), shouldOpenInNewTab: true),
                Action::make('alterarVencimentos')->label('Alterar Vencimentos')->icon('heroicon-o-calendar')->color('gray')
                ->visible(fn (ContratoVenda $record) => \App\Models\ContaReceber::where('contrato_venda_id', $record->id)->where('status', 'aberto')->exists())
                ->schema(function (ContratoVenda $record) {
                    return [
                        Select::make('referencia_id')->label('Parcela de referência')->required()->live()->native(false)
                            ->options(fn () => \App\Models\ContaReceber::where('contrato_venda_id', $record->id)->where('status', 'aberto')
                                ->orderBy('data_vencimento')->get()
                                ->mapWithKeys(fn ($c) => [$c->id => $c->descricao . ' - Venc atual: ' . $c->data_vencimento->format('d/m/Y')])),
                        DatePicker::make('nova_data')->label('Nova data de vencimento dessa parcela')->required()->native(false)->displayFormat('d/m/Y'),
                    ];
                })
                ->action(function (ContratoVenda $record, array $data) {
                    $referencia = \App\Models\ContaReceber::find($data['referencia_id']);
                    if (!$referencia) return;
                    $delta = $referencia->data_vencimento->diffInDays(\Carbon\Carbon::parse($data['nova_data']), false);
                    $abertas = \App\Models\ContaReceber::where('contrato_venda_id', $record->id)->where('status', 'aberto')->get();
                    foreach ($abertas as $conta) {
                        $conta->update(['data_vencimento' => $conta->data_vencimento->copy()->addDays($delta)]);
                    }
                    \Filament\Notifications\Notification::make()->title($abertas->count() . ' parcela(s) atualizada(s)')->success()->send();
                }),
            Action::make('gerarCR')->label('Gerar CR')->icon('heroicon-o-banknotes')->color('warning')
                ->visible(fn (ContratoVenda $record) => $record->status === 'ativo' && ! ContaReceber::where('contrato_venda_id', $record->id)->where('status', '!=', 'cancelado')->exists())
                ->fillForm(fn (ContratoVenda $record) => ['sinal_valor' => $record->valor_sinal, 'parcelas_valor_total' => $record->valor_parcelamento, 'parcelas_quantidade' => $record->qtd_parcelas ?: 1, 'parcelas_primeiro_venc' => $record->data_primeira_parcela ?? now()->addMonth(), 'repasse_valor' => $record->valor_repasse])
                ->schema([
                    Section::make('Sinal')->schema([
                        TextInput::make('sinal_valor')->label('Valor do Sinal')->numeric()->prefix('R$')->step(0.01)->default(0),
                        DatePicker::make('sinal_vencimento')->label('Data')->displayFormat('d/m/Y')->default(now()),
                    ])->columns(2),
                    Section::make('Parcelas Diretas')->schema([
                        TextInput::make('parcelas_valor_total')->label('Valor Total')->numeric()->prefix('R$')->step(0.01)->default(0),
                        TextInput::make('parcelas_quantidade')->label('Nº de Parcelas')->numeric()->default(1)->minValue(1)->maxValue(360),
                        DatePicker::make('parcelas_primeiro_venc')->label('1º Vencimento')->displayFormat('d/m/Y')->default(now()->addMonth()),
                    ])->columns(3),
                    Section::make('Balões (Reforços)')->schema([
                        \Filament\Forms\Components\Placeholder::make('baloes_info')->label('Serão gerados')->content(function ($record) {
                            $baloes = $record?->baloes()->orderBy('ordem')->get() ?? collect();
                            if ($baloes->isEmpty()) return 'Sem balões cadastrados neste contrato.';
                            return $baloes->map(fn ($b) => $b->descricao.' '.$b->ordem.' — R$ '.number_format($b->valor, 2, ',', '.').' em '.$b->data_vencimento->format('d/m/Y'))->implode('  |  ');
                        }),
                    ])->columns(1),
                    Section::make('Financiamento Bancário (FGTS + Subsídio + Financiamento)')->schema([
                        TextInput::make('repasse_valor')->label('Valor do Repasse')->numeric()->prefix('R$')->step(0.01)->default(0),
                        DatePicker::make('repasse_vencimento')->label('Previsão do Repasse')->displayFormat('d/m/Y')->default(now()->addMonths(6)),
                    ])->columns(2),
                    Select::make('plano_conta_id')->label('Plano de Conta (Receita)')->options(PlanoConta::where('tipo', 'receita')->where('ativo', true)->pluck('nome', 'id'))->searchable()->native(false)->nullable(),
                ])
                ->action(function (ContratoVenda $record, array $data) {
                    app(\App\Services\Financeiro\ContratoFinanceiroService::class)->gerarRecebiveis($record, $data);
                })->successNotificationTitle('Recebimentos gerados com sucesso'),
                        Action::make('reparcelar')->label('Reparcelar')->icon('heroicon-o-arrow-path-rounded-square')->color('info')
                ->visible(fn (ContratoVenda $record) => $record->status === 'ativo' && ContaReceber::where('contrato_venda_id', $record->id)->whereIn('status', ['aberto', 'vencido', 'parcial'])->exists())
                ->modalHeading(fn (ContratoVenda $record) => "Reparcelar / Renegociar — {$record->numero}")
                ->modalDescription('Os títulos selecionados (e seus boletos no Inter) serão cancelados e substituídos pelo novo plano abaixo.')
                ->modalWidth('3xl')
                ->fillForm(function (ContratoVenda $record) {
                    $abertos = ContaReceber::where('contrato_venda_id', $record->id)
                        ->whereIn('status', ['aberto', 'vencido', 'parcial'])
                        ->orderBy('data_vencimento')
                        ->pluck('id')
                        ->all();
                    return [
                        'titulos_ids' => $abertos,
                        'incluir_encargos' => true,
                        'valor_entrada' => 0,
                        'data_entrada' => now()->toDateString(),
                        'qtd_parcelas' => max(1, count($abertos)),
                        'taxa_juros' => (float) ($record->taxa_juros ?: 1.200),
                        'primeiro_vencimento' => now()->addMonth()->toDateString(),
                    ];
                })
                ->schema(function (ContratoVenda $record) {
                    $opcoes = ContaReceber::where('contrato_venda_id', $record->id)
                        ->whereIn('status', ['aberto', 'vencido', 'parcial'])
                        ->orderBy('data_vencimento')
                        ->get()
                        ->mapWithKeys(function ($c) {
                            $saldo = round((float) $c->valor - (float) $c->valor_recebido, 2);
                            $atual = $c->valorAtualizadoParaData(now());
                            $extra = $atual > $saldo ? ' (c/ encargos: R$ ' . number_format($atual, 2, ',', '.') . ')' : '';
                            return [$c->id => "{$c->descricao} | Venc: {$c->data_vencimento->format('d/m/Y')} | Saldo: R$ " . number_format($saldo, 2, ',', '.') . $extra];
                        })->all();

                    return [
                        \Filament\Forms\Components\CheckboxList::make('titulos_ids')
                            ->label('Títulos a renegociar')
                            ->options($opcoes)
                            ->required()
                            ->live()
                            ->columns(1),
                        \Filament\Forms\Components\Toggle::make('incluir_encargos')
                            ->label('Incluir multa (2%) e juros (1% a.m.) das parcelas vencidas no saldo renegociado')
                            ->default(true)
                            ->live(),
                        \Filament\Forms\Components\Placeholder::make('resumo_reparcelamento')
                            ->label('Simulação do Acordo')
                            ->content(function (\Filament\Schemas\Components\Utilities\Get $get) use ($record) {
                                $ids = $get('titulos_ids') ?? [];
                                if (empty($ids)) return 'Selecione ao menos um título acima.';
                                $titulos = ContaReceber::where('contrato_venda_id', $record->id)->whereIn('id', $ids)->get();
                                $base = 0.0; $atual = 0.0;
                                foreach ($titulos as $t) {
                                    $base += round((float) $t->valor - (float) $t->valor_recebido, 2);
                                    $atual += $t->valorAtualizadoParaData(now());
                                }
                                $negociado = ($get('incluir_encargos') ?? true) ? $atual : $base;
                                $entrada = (float) ($get('valor_entrada') ?? 0);
                                $parcelar = max(0, round($negociado - $entrada, 2));
                                $qtd = max(1, (int) ($get('qtd_parcelas') ?? 1));
                                $taxa = (float) ($get('taxa_juros') ?? 0);
                                $pmt = app(\App\Services\Financeiro\ContratoFinanceiroService::class)->calcularPMT($parcelar, $taxa, $qtd);
                                $f = fn ($v) => 'R$ ' . number_format($v, 2, ',', '.');
                                return "Saldo original: {$f($base)} | C/ encargos: {$f($atual)} | Total do acordo: {$f($negociado)} → Entrada {$f($entrada)} + {$qtd}x de {$f($pmt)}";
                            }),
                        Section::make('Condições do Novo Parcelamento')->schema([
                            TextInput::make('valor_entrada')->label('Entrada / Ato do Acordo')->numeric()->prefix('R$')->step(0.01)->default(0)->live(onBlur: true),
                            DatePicker::make('data_entrada')->label('Vencimento da Entrada')->displayFormat('d/m/Y')->default(now()),
                            TextInput::make('qtd_parcelas')->label('Nº de Novas Parcelas')->numeric()->minValue(1)->maxValue(360)->default(1)->required()->live(onBlur: true),
                            TextInput::make('taxa_juros')->label('Taxa de Juros (% a.m.)')->numeric()->suffix('% a.m.')->step(0.001)->default(1.200)->live(onBlur: true),
                            DatePicker::make('primeiro_vencimento')->label('1º Vencimento')->displayFormat('d/m/Y')->default(now()->addMonth())->required(),
                            Select::make('plano_conta_id')->label('Plano de Conta (Receita)')->options(PlanoConta::where('tipo', 'receita')->where('ativo', true)->pluck('nome', 'id'))->searchable()->native(false)->nullable(),
                        ])->columns(2),
                    ];
                })
                ->action(function (ContratoVenda $record, array $data) {
                    try {
                        $res = app(\App\Services\Financeiro\ContratoFinanceiroService::class)->reparcelar(
                            $record,
                            $data['titulos_ids'] ?? [],
                            (bool) ($data['incluir_encargos'] ?? true),
                            (float) ($data['valor_entrada'] ?? 0),
                            $data['data_entrada'] ?? null,
                            (int) ($data['qtd_parcelas'] ?? 1),
                            (float) ($data['taxa_juros'] ?? 0),
                            $data['primeiro_vencimento'],
                            $data['plano_conta_id'] ?? null
                        );
                        \Filament\Notifications\Notification::make()
                            ->title('Contrato reparcelado com sucesso')
                            ->body("{$res['cancelados']} título(s) cancelado(s) e {$res['gerados']} novo(s) título(s) gerado(s).")
                            ->success()->send();
                    } catch (\Throwable $e) {
                        \Filament\Notifications\Notification::make()->title('Falha ao reparcelar')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('distratar')->label('Distratar')->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn (ContratoVenda $record) => $record->status === 'ativo' && (auth()->user()?->can('Distratar:ContratoVenda') ?? true))
                ->modalHeading(fn (ContratoVenda $record) => "Distrato Guiado — {$record->numero}")
                ->modalDescription('Cancela parcelas/boletos em aberto, reclassifica parcelas já pagas para Outras Receitas não Operacionais (sem documento), libera a unidade e gera a Conta a Pagar de restituição (se houver saldo a devolver).')
                ->modalWidth('2xl')
                ->fillForm(function (ContratoVenda $record) {
                    $pago = round((float) ContaReceber::where('contrato_venda_id', $record->id)->sum('valor_recebido'), 2);
                    return [
                        'percentual_retencao' => 10,
                        'valor_retencao' => round($pago * 0.10, 2),
                        'outras_deducoes' => 0,
                        'parcelas_restituicao' => 1,
                        'primeiro_vencimento' => now()->addDays(15)->toDateString(),
                    ];
                })
                ->schema(function (ContratoVenda $record) {
                    $totalPago = round((float) ContaReceber::where('contrato_venda_id', $record->id)->sum('valor_recebido'), 2);
                    $qtdAbertos = ContaReceber::where('contrato_venda_id', $record->id)->whereIn('status', ['aberto', 'vencido', 'parcial'])->count();

                    return [
                        \Filament\Forms\Components\Placeholder::make('info_distrato')
                            ->label('Situação Atual do Contrato')
                            ->content('Total efetivamente pago pelo cliente: R$ ' . number_format($totalPago, 2, ',', '.') . " | Títulos em aberto a cancelar: {$qtdAbertos} | Unidade: " . ($record->unidade?->identificacao ?? '-')),
                        TextInput::make('percentual_retencao')
                            ->label('% de Retenção Contratual')
                            ->numeric()->suffix('%')->step(0.1)->default(10)->live(onBlur: true)
                            ->afterStateUpdated(function (callable $set, $state) use ($totalPago) {
                                $set('valor_retencao', round($totalPago * ((float) $state / 100), 2));
                            }),
                        TextInput::make('valor_retencao')
                            ->label('Valor da Retenção (R$)')
                            ->numeric()->prefix('R$')->step(0.01)->default(0)->required()->live(onBlur: true),
                        TextInput::make('outras_deducoes')
                            ->label('Outras Deduções (Comissão / Taxas / IPTU)')
                            ->numeric()->prefix('R$')->step(0.01)->default(0)->live(onBlur: true),
                        \Filament\Forms\Components\Placeholder::make('liquido_restituir')
                            ->label('Valor Líquido a Restituir ao Cliente')
                            ->content(function (\Filament\Schemas\Components\Utilities\Get $get) use ($totalPago) {
                                $ret = (float) ($get('valor_retencao') ?? 0) + (float) ($get('outras_deducoes') ?? 0);
                                $liq = max(0, round($totalPago - $ret, 2));
                                return 'R$ ' . number_format($liq, 2, ',', '.') . ($liq > 0 ? ' (será gerado em Contas a Pagar)' : ' (nada a devolver)');
                            }),
                        TextInput::make('parcelas_restituicao')->label('Parcelas da Restituição')->numeric()->minValue(1)->maxValue(60)->default(1)->required(),
                        DatePicker::make('primeiro_vencimento')->label('Vencimento da 1ª Restituição')->displayFormat('d/m/Y')->default(now()->addDays(15))->required(),
                        Select::make('plano_conta_id')->label('Plano de Conta (Despesa)')->options(PlanoConta::where('tipo', 'despesa')->where('ativo', true)->pluck('nome', 'id'))->searchable()->native(false)->nullable(),
                        Textarea::make('motivo')->label('Motivo / Observações do Distrato')->rows(2)->columnSpanFull(),
                    ];
                })
                ->action(function (ContratoVenda $record, array $data) {
                    try {
                        $res = app(\App\Services\Financeiro\ContratoFinanceiroService::class)->distratar(
                            $record,
                            (float) ($data['valor_retencao'] ?? 0),
                            (float) ($data['outras_deducoes'] ?? 0),
                            (int) ($data['parcelas_restituicao'] ?? 1),
                            $data['primeiro_vencimento'],
                            $data['plano_conta_id'] ?? null,
                            $data['motivo'] ?? null
                        );
                        $msg = "Unidade liberada, {$res['cancelados']} título(s) cancelado(s)" . (! empty($res['reclassificados']) ? ", {$res['reclassificados']} pago(s) reclassificado(s) para Outras Receitas" : '') . ".";
                        if ($res['cp_geradas'] > 0) {
                            $msg .= " Gerada(s) {$res['cp_geradas']} parcela(s) de restituição totalizando R$ " . number_format($res['valor_restituir'], 2, ',', '.') . ".";
                        }
                        \Filament\Notifications\Notification::make()->title('Contrato distratado')->body($msg)->success()->send();
                    } catch (\Throwable $e) {
                        \Filament\Notifications\Notification::make()->title('Falha ao distratar')->body($e->getMessage())->danger()->send();
                    }
                }),
            EditAction::make()->slideOver()->modalWidth('4xl'),
            DeleteAction::make(),
            ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Ações'),
        ])
        ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
        ->defaultSort('created_at', 'desc')->dragReorderableColumns()->stickableColumns();
    }
    protected static function getListTableColumns(): array
    {
        return [
            TextColumn::make('numero')->label('Número')->searchable()->sortable()->weight('medium'),
            TextColumn::make('unidade.identificacao')->sortable()->label('Unidade')->searchable(),
            TextColumn::make('unidade.projeto.nome')->sortable()->label('Projeto')->searchable()->badge()->color(fn ($record) => $record->projeto->cor ?? $record->unidade->projeto->cor ?? 'gray'),
            TextColumn::make('cliente.nome')->label('Cliente')->searchable()->sortable(),
            TextColumn::make('valor_venda')->label('Valor')->money('BRL')->alignEnd()->sortable(),
            TextColumn::make('data_contrato')->label('Data')->date('d/m/Y')->sortable(),
            TextColumn::make('status')->sortable()->label('Status')->badge()
                ->colors(['success' => 'ativo', 'warning' => 'distratado', 'danger' => 'cancelado'])
                ->formatStateUsing(fn ($state) => match($state) { 'ativo' => 'Ativo', 'distratado' => 'Distratado', 'cancelado' => 'Cancelado', default => $state }),
        ];
    }
    protected static function getGridTableColumns(): array
    {
        return [
            Stack::make([
                Split::make([
                    TextColumn::make('numero')->label('Número')->searchable()->sortable()->weight('medium'),
                    TextColumn::make('status')->sortable()->label('Status')->badge()
                        ->colors(['success' => 'ativo', 'warning' => 'distratado', 'danger' => 'cancelado'])
                        ->formatStateUsing(fn ($state) => match($state) { 'ativo' => 'Ativo', 'distratado' => 'Distratado', 'cancelado' => 'Cancelado', default => $state })
                        ->grow(false),
                ]),
                Split::make([
                    TextColumn::make('unidade.identificacao')->sortable()->label('Unidade')->description('Unidade', position: 'above')->searchable(),
                    TextColumn::make('unidade.projeto.nome')->sortable()->label('Projeto')->description('Empreendimento', position: 'above')->searchable()->badge()->color(fn ($record) => $record->projeto->cor ?? $record->unidade->projeto->cor ?? 'gray'),
                ]),
                TextColumn::make('cliente.nome')->sortable()->label('Cliente')->description('Cliente', position: 'above')->searchable(),
                Split::make([
                    TextColumn::make('valor_venda')->sortable()->label('Valor')->description('Valor', position: 'above')->money('BRL')->alignEnd(),
                    TextColumn::make('data_contrato')->sortable()->label('Data')->description('Data', position: 'above')->date('d/m/Y'),
                ]),
            ])->space(3)->extraAttributes(['class' => 'pb-2']),
        ];
    }
    public static function getPages(): array
    {
        return ['index' => ListContratosVenda::route('/')];
    }
}
