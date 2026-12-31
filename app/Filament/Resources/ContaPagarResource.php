<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContaPagarResource\Pages\ListContasPagar;
use App\Models\ConfiguracaoInter;
use App\Models\ContaBancaria;
use App\Models\ContaPagar;
use App\Models\Contato;
use App\Models\FasePadrao;
use App\Models\PlanoConta;
use App\Models\Projeto;
use App\Services\Financeiro\ContaPagarService;
use App\Services\InterPixPagamentoService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ContaPagarResource extends Resource
{
    protected static ?string $model = ContaPagar::class;
    protected static ?string $modelLabel = 'Conta a Pagar';
    protected static ?string $pluralModelLabel = 'Contas a Pagar';
    protected static bool $hasTitleCaseModelLabel = false;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-arrow-up-circle';
    protected static ?string $navigationLabel = 'Contas a Pagar';
    protected static string | \UnitEnum | null $navigationGroup = 'Financeiro';
    protected static ?int $navigationSort = 1;
    protected static ?string $slug = 'contas-pagar';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dados do Título')->schema([
                TextInput::make('descricao')->label('Descrição')->required()->maxLength(200)->columnSpanFull(),
                TextInput::make('numero_documento')->label('Nº Documento')->maxLength(50),
                Select::make('contato_key')->label('Contato')->options(fn () => Contato::optionsParaSelect())->searchable()->native(false)->nullable()->columnSpanFull()
                    ->afterStateHydrated(function (Select $component, $record) {
                        if ($record?->contato_tipo && $record?->contato_id) {
                            $component->state($record->contato_tipo . '|' . $record->contato_id);
                        }
                    })
                    ->dehydrated(false)->live()
                    ->afterStateUpdated(function (callable $set, $state) {
                        if ($state && str_contains($state, '|')) {
                            [$tipo, $id] = explode('|', $state, 2);
                            $set('contato_tipo', $tipo);
                            $set('contato_id', (int) $id);
                        } else {
                            $set('contato_tipo', null);
                            $set('contato_id', null);
                        }
                    }),
                Hidden::make('contato_tipo'),
                Hidden::make('contato_id'),
                Select::make('plano_conta_id')->label('Plano de Conta')->options(PlanoConta::where('tipo', 'despesa')->where('ativo', true)->pluck('nome', 'id'))->searchable()->native(false)->nullable(),
                Select::make('projeto_id')->label('Empreendimento')->options(Projeto::pluck('nome', 'id'))->searchable()->native(false)->nullable()->live()
                    ->afterStateUpdated(function (callable $set, $state) {
                        if ($state) {
                            $cb = Projeto::whereKey($state)->value('conta_bancaria_id');
                            if ($cb) {
                                $set('conta_bancaria_id', $cb);
                            }
                        }
                    }),
                Select::make('conta_bancaria_id')->label('Conta Bancária')->options(ContaBancaria::where('ativo', true)->pluck('nome', 'id'))->searchable()->native(false)->nullable()->required(fn (?ContaPagar $record) => $record !== null && in_array($record->status, ['pago', 'parcial'], true))->live()
                    ->helperText(function (Get $get) {
                        $projId = $get('projeto_id');
                        $cbId = $get('conta_bancaria_id');
                        if ($projId && $cbId) {
                            $proj = Projeto::find($projId);
                            if ($proj?->conta_bancaria_id && (int) $proj->conta_bancaria_id !== (int) $cbId) {
                                $nomeCb = ContaBancaria::whereKey($proj->conta_bancaria_id)->value('nome');
                                return "Atenção: o projeto está vinculado à conta \"{$nomeCb}\".";
                            }
                        }
                        if ($cbId && ! ConfiguracaoInter::where('ativo', true)->where('conta_bancaria_id', $cbId)->exists()) {
                            return 'Esta conta não possui integração Inter ativa (Pix pela API bloqueado).';
                        }
                        return null;
                    }),
                Select::make('fase_padrao_id')->label('Tipo')->options(fn () => FasePadrao::orderBy('ordem')->pluck('nome', 'id'))->searchable()->native(false)->nullable(),
                Toggle::make('cancelado')->label('Cancelado')->default(false)
                    ->afterStateHydrated(fn ($component, $record) => $component->state($record?->status === 'cancelado'))
                    ->dehydrated(false)->live()->afterStateUpdated(fn (callable $set, $state) => $set('status', $state ? 'cancelado' : 'aberto')),
                Hidden::make('status')->default('aberto'),
            ])->columns(2)->columnSpanFull(),
            Section::make('Valores e Datas')->schema([
                TextInput::make('valor')->label('Valor')->numeric()->prefix('R$')->step(0.01)->required(),
                TextInput::make('valor_pago')->label('Valor Pago')->numeric()->prefix('R$')->step(0.01)->default(0)->readOnly(),
                DatePicker::make('data_vencimento')->label('Vencimento')->displayFormat('d/m/Y')->required(),
                TextInput::make('qtd_parcelas')->label('Parcelas')->numeric()->minValue(1)->maxValue(60)->default(1)->live()->dehydrated(true)->visible(fn (?ContaPagar $record) => $record === null),
                TextInput::make('intervalo_dias')->label('Intervalo (dias)')->numeric()->minValue(1)->default(30)->dehydrated(true)->visible(fn (?ContaPagar $record, callable $get) => $record === null && (int) $get('qtd_parcelas') > 1),
                DatePicker::make('data_pagamento')->label('Data de Pagamento')->displayFormat('d/m/Y')->readOnly(),
                Textarea::make('observacoes')->label('Observações')->rows(2)->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        /** @var \Hydrat\TableLayoutToggle\Concerns\HasToggleableTable $livewire */
        $livewire = $table->getLivewire();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['projeto', 'planoConta', 'contaBancaria', 'fasePadrao']))
            ->columns($livewire->isGridLayout() ? static::getGridTableColumns() : static::getListTableColumns())
            ->contentGrid(fn () => $livewire->isListLayout() ? null : ['md' => 2, 'lg' => 3])
            ->filters([
                SelectFilter::make('status')->options(['aberto' => 'Aberto', 'pago' => 'Pago', 'vencido' => 'Vencido', 'cancelado' => 'Cancelado']),
                SelectFilter::make('projeto_id')->label('Empreendimento')->options(fn (): array => \Illuminate\Support\Facades\Cache::remember('filtro_projetos_opcoes', now()->addMinutes(30), fn (): array => \App\Models\Projeto::query()->orderBy('nome')->pluck('nome', 'id')->all()))->multiple(),
                SelectFilter::make('plano_conta_id')->label('Plano de Conta')->options(fn (): array => \Illuminate\Support\Facades\Cache::remember('filtro_planos_conta_opcoes', now()->addMinutes(30), fn (): array => \App\Models\PlanoConta::query()->orderBy('nome')->pluck('nome', 'id')->all())),
                SelectFilter::make('fase_padrao_id')->label('Tipo')->options(fn (): array => \Illuminate\Support\Facades\Cache::remember('filtro_fases_padrao_opcoes', now()->addMinutes(30), fn (): array => \App\Models\FasePadrao::query()->orderBy('nome')->pluck('nome', 'id')->all())),
                SelectFilter::make('conta_bancaria_id')->label('Conta Bancária')->options(fn (): array => \Illuminate\Support\Facades\Cache::remember('filtro_contas_bancarias_opcoes', now()->addMinutes(30), fn (): array => \App\Models\ContaBancaria::query()->orderBy('nome')->pluck('nome', 'id')->all())),
                Filter::make('data_vencimento')
                    ->form([
                        DatePicker::make('de')->label('Vencimento de'),
                        DatePicker::make('ate')->label('Vencimento até'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['de'] ?? null, fn ($q, $date) => $q->whereDate('data_vencimento', '>=', $date))
                        ->when($data['ate'] ?? null, fn ($q, $date) => $q->whereDate('data_vencimento', '<=', $date))
                    ),
            ])
            ->filtersFormColumns(2)
            ->recordActions([
                ActionGroup::make([
                    Action::make('darBaixa')->label('Dar Baixa')->icon('heroicon-o-check-circle')->color('success')
                        ->visible(fn (ContaPagar $record) => ! in_array($record->status, ['pago', 'cancelado']))
                        ->schema(fn (ContaPagar $record) => [
                            TextInput::make('valor_pago')->label('Valor Pago')->numeric()->prefix('R$')->step(0.01)->minValue(0.01)->required()->live(onBlur: true)
                                ->helperText('Acima do valor original, a diferença é registrada como juros/multa pagos.'),
                            Placeholder::make('info_baixa')->label('')
                                ->content(function (Get $get) use ($record) {
                                    $total = round((float) $record->valor, 2);
                                    $dif = round((float) $get('valor_pago') - $total, 2);
                                    $f = fn ($n) => 'R$ ' . number_format($n, 2, ',', '.');
                                    if ($dif > 0.01) return 'Valor ' . $f($total) . ' + ' . $f($dif) . ' de juros/multa';
                                    if ($dif < -0.01) return 'Baixa parcial: restará ' . $f(-$dif) . ' em aberto';
                                    return 'Quitação exata de ' . $f($total);
                                }),
                            DatePicker::make('data_pagamento')->label('Data do Pagamento')->displayFormat('d/m/Y')->default(now())->required(),
                            Select::make('conta_bancaria_id')->label('Conta Bancária')->options(ContaBancaria::where('ativo', true)->pluck('nome', 'id'))->searchable()->native(false)->required(),
                        ])
                        ->fillForm(fn (ContaPagar $record) => [
                            'valor_pago' => (float) $record->valor,
                            'conta_bancaria_id' => $record->conta_bancaria_id,
                        ])
                        ->action(function (ContaPagar $record, array $data) {
                            try {
                                $r = app(ContaPagarService::class)->darBaixa(
                                    $record,
                                    (float) $data['valor_pago'],
                                    $data['data_pagamento'],
                                    $data['conta_bancaria_id'] ?? null
                                );
                                $j = max(0, round((float) $r->valor_pago - (float) $r->valor, 2));
                                Notification::make()
                                    ->title('Baixa realizada')
                                    ->body($j > 0 ? 'Juros/multa: R$ ' . number_format($j, 2, ',', '.') : null)
                                    ->success()
                                    ->send();
                            } catch (\Throwable $e) {
                                report($e);
                                Notification::make()
                                    ->title('Falha ao dar baixa')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    Action::make('pagarPix')->label('Pagar via Pix')->icon('heroicon-o-bolt')->color('warning')
                        ->visible(fn (ContaPagar $record) => $record->podeEnviarPix())
                        ->modalHeading('Enviar Pix (requer aprovação no app do Inter)')
                        ->schema(fn (ContaPagar $record) => [
                            Placeholder::make('origem_pix')->label('Conta de Origem (Inter)')
                                ->content(function () use ($record) {
                                    try {
                                        $cfg = app(InterPixPagamentoService::class)->resolverContaOrigem($record);
                                        $txt = trim($cfg->apelido ?: '#' . $cfg->id) . ' — CNPJ ' . ($cfg->cedente_cnpj ?: 'não informado') . ' — CC ' . ($cfg->conta_corrente ?: '—');
                                        if ($record->inter_pix_status && InterPixPagamentoService::statusPermiteReenvio($record->inter_pix_status)) {
                                            $txt .= ' | Tentativa anterior: ' . InterPixPagamentoService::labelStatus($record->inter_pix_status);
                                        }
                                        return $txt;
                                    } catch (\Throwable $e) {
                                        return 'BLOQUEADO: ' . $e->getMessage();
                                    }
                                }),
                            TextInput::make('chave_pix_destino')->label('Chave Pix')->required(),
                            Select::make('tipo_chave_pix_destino')->label('Tipo')->options(['cpf' => 'CPF', 'cnpj' => 'CNPJ', 'telefone' => 'Telefone', 'email' => 'E-mail', 'aleatoria' => 'Aleatória'])->native(false)->required(),
                            TextInput::make('valor')->label('Valor')->numeric()->prefix('R$')->step(0.01)->minValue(0.01)->required(),
                        ])
                        ->fillForm(function (ContaPagar $record) {
                            $resolvido = app(InterPixPagamentoService::class)->resolverChaveContato($record);
                            return ['chave_pix_destino' => $resolvido['chave'], 'tipo_chave_pix_destino' => $resolvido['tipo'], 'valor' => $record->valor];
                        })
                        ->action(function (ContaPagar $record, array $data) {
                            try {
                                app(InterPixPagamentoService::class)->enviar($record, $data['chave_pix_destino'], $data['tipo_chave_pix_destino'], (float) $data['valor']);
                                $record->refresh();
                                Notification::make()
                                    ->title('Solicitação Pix enviada')
                                    ->body('Status atual: ' . InterPixPagamentoService::labelStatus($record->inter_pix_status) . '. Aprove no aplicativo do Inter para efetivar.')
                                    ->success()
                                    ->send();
                            } catch (\Throwable $e) {
                                report($e);
                                Notification::make()->title('Falha ao enviar Pix')->body($e->getMessage())->danger()->send();
                            }
                        }),
                    Action::make('consultarPix')->label('Consultar Pix')->icon('heroicon-o-arrow-path')->color('info')
                        ->visible(fn (ContaPagar $record) => filled($record->inter_pix_e2e_id) && ! in_array(strtoupper((string) $record->inter_pix_status), InterPixPagamentoService::STATUS_TERMINAIS, true))
                        ->action(function (ContaPagar $record) {
                            try {
                                $statusAntes = $record->status;
                                app(InterPixPagamentoService::class)->consultar($record);
                                $record->refresh();
                                $msg = 'Status no Inter: ' . InterPixPagamentoService::labelStatus($record->inter_pix_status);
                                if ($statusAntes !== 'pago' && $record->status === 'pago') {
                                    $msg .= ' — título baixado automaticamente.';
                                }
                                Notification::make()->title('Pix consultado')->body($msg)->success()->send();
                            } catch (\Throwable $e) {
                                report($e);
                                Notification::make()->title('Falha ao consultar Pix')->body($e->getMessage())->danger()->send();
                            }
                        }),
                    EditAction::make()->slideOver()->modalWidth('4xl'),
                    DeleteAction::make(),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Ações'),
            ])
            ->toolbarActions([BulkActionGroup::make([
                BulkAction::make('pagarPixLote')
                    ->label('Pagar via Pix (lote)')
                    ->icon('heroicon-o-bolt')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Enviar Pix em lote')
                    ->modalDescription('Cada solicitação precisará ser aprovada no aplicativo do Inter. Títulos pagos, cancelados, com Pix em andamento, sem conta Inter válida ou sem chave Pix são ignorados.')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records) {
                        $service = app(InterPixPagamentoService::class);
                        $ok = 0; $falha = 0; $semChave = 0; $emAndamento = 0; $semConta = 0;
                        $erros = [];
                        foreach ($records as $conta) {
                            if (in_array($conta->status, ['pago', 'cancelado'], true)) {
                                continue;
                            }
                            if (! $conta->podeEnviarPix()) {
                                $emAndamento++;
                                continue;
                            }
                            try {
                                $service->resolverContaOrigem($conta);
                            } catch (\Throwable $e) {
                                $semConta++;
                                $erros[] = "#{$conta->id}: " . mb_substr($e->getMessage(), 0, 100);
                                continue;
                            }
                            $r = $service->resolverChaveContato($conta);
                            if (! $r['chave'] || ! $r['tipo']) {
                                $semChave++;
                                continue;
                            }
                            try {
                                $service->enviar($conta, $r['chave'], $r['tipo']);
                                $ok++;
                            } catch (\Throwable $e) {
                                report($e);
                                $falha++;
                                $erros[] = "#{$conta->id}: " . mb_substr($e->getMessage(), 0, 100);
                            }
                        }
                        $n = Notification::make()->title("Pix: {$ok} enviado(s), {$emAndamento} já em andamento, {$semConta} conta inválida, {$semChave} sem chave, {$falha} erro(s)");
                        if ($erros) {
                            $n->body(implode("\n", array_slice($erros, 0, 5)))->warning();
                        } else {
                            $n->success();
                        }
                        $n->send();
                    }),
                DeleteBulkAction::make(),
            ])])
            ->defaultSort('data_vencimento')->dragReorderableColumns()->stickableColumns();
    }

    protected static function getListTableColumns(): array
    {
        return [
            TextColumn::make('data_vencimento')->label('Vencimento')->date('d/m/Y')->sortable(),
            TextColumn::make('numero_documento')->sortable()->label('Nº Doc.')->searchable()->placeholder('—'),
            TextColumn::make('projeto.nome')->sortable()->label('Projeto')->searchable()->placeholder('—')->badge()->color(fn ($record) => $record->projeto?->cor ?? 'gray'),
            TextColumn::make('planoConta.nome')->sortable()->label('Plano de Conta')->searchable()->placeholder('—'),
            TextColumn::make('nome_contato')->label('Contato')->placeholder('—'),
            TextColumn::make('descricao')->label('Descrição')->searchable()->sortable()->weight('medium')->limit(40)->tooltip(fn ($state) => $state),
            TextColumn::make('fasePadrao.nome')->sortable()->label('Tipo')->searchable()->placeholder('—'),
            TextColumn::make('valor')->label('Valor')->money('BRL')->alignEnd()->weight('semibold')->sortable()->summarize(Sum::make()->money('BRL')->label('Total')),
            TextColumn::make('valor_pago')->label('Pago')->alignEnd()->sortable()->toggleable()->placeholder('—')
                ->formatStateUsing(fn ($state): string => (float) $state > 0
                    ? 'R$ ' . number_format((float) $state, 2, ',', '.')
                    : '—'
                )
                ->color(fn ($state): ?string => (float) $state > 0 ? null : 'gray')
                ->description(fn (ContaPagar $record): ?string => (float) $record->juros_multa > 0
                    ? '+ R$ ' . number_format((float) $record->juros_multa, 2, ',', '.') . ' j/m'
                    : null
                )
                ->summarize(Sum::make()->money('BRL')->label('Total')),
            TextColumn::make('juros_multa')->label('Juros/Multa')->money('BRL')->alignEnd()->sortable()->toggleable(isToggledHiddenByDefault: true)->color(fn ($state) => (float) $state > 0 ? 'danger' : 'gray')->summarize(Sum::make()->money('BRL')->label('Total')),
            TextColumn::make('contaBancaria.nome')->sortable()->label('Conta Bancária')->searchable()->placeholder('—'),
            TextColumn::make('status')->sortable()->label('Status')->badge()
                ->colors(['gray' => 'aberto', 'success' => 'pago', 'danger' => 'vencido', 'warning' => 'cancelado'])
                ->formatStateUsing(fn ($state) => ['aberto' => 'Aberto', 'pago' => 'Pago', 'vencido' => 'Vencido', 'cancelado' => 'Cancelado'][$state] ?? $state),
            TextColumn::make('inter_pix_status')->label('Pix')->badge()->placeholder('—')->toggleable()
                ->formatStateUsing(fn (?string $state) => InterPixPagamentoService::labelStatus($state))
                ->color(fn (?string $state) => InterPixPagamentoService::corStatus($state))
                ->tooltip(fn (ContaPagar $record) => $record->inter_pix_enviado_em ? 'Enviado em ' . $record->inter_pix_enviado_em->copy()->setTimezone('America/Fortaleza')->format('d/m/Y H:i') : null),
            IconColumn::make('conciliado_bancariamente')->label('Conciliado')->boolean()
                ->trueIcon('heroicon-o-check-badge')->falseIcon('heroicon-o-minus')
                ->trueColor('success')->falseColor('gray')
                ->tooltip(fn ($state) => $state ? 'Confirmado no extrato bancário' : 'Ainda não confirmado no extrato'),
        ];
    }

    protected static function getGridTableColumns(): array
    {
        return [
            Stack::make([
                Split::make([
                    TextColumn::make('descricao')->label('Descrição')->searchable()->sortable()->weight('medium')->limit(40),
                    TextColumn::make('status')->sortable()->label('Status')->badge()
                        ->colors(['gray' => 'aberto', 'success' => 'pago', 'danger' => 'vencido', 'warning' => 'cancelado'])
                        ->formatStateUsing(fn ($state) => ['aberto' => 'Aberto', 'pago' => 'Pago', 'vencido' => 'Vencido', 'cancelado' => 'Cancelado'][$state] ?? $state)
                        ->grow(false),
                ]),
                TextColumn::make('nome_contato')->label('Contato')->description('Contato', position: 'above')->placeholder('—'),
                Split::make([
                    TextColumn::make('valor')->sortable()->label('Valor')->description('Valor', position: 'above')->money('BRL')->alignEnd(),
                    TextColumn::make('valor_pago')->sortable()->label('Pago')->description('Pago', position: 'above')->money('BRL')->alignEnd(),
                    TextColumn::make('data_vencimento')->sortable()->label('Vencimento')->description('Vencimento', position: 'above')->date('d/m/Y'),
                ]),
            ])->space(3)->extraAttributes(['class' => 'pb-2']),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListContasPagar::route('/')];
    }
}