<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LancamentoCompraResource\Pages\CreateLancamentoCompra;
use App\Filament\Resources\LancamentoCompraResource\Pages\EditLancamentoCompra;
use App\Filament\Resources\LancamentoCompraResource\Pages\ListLancamentosCompra;
use App\Models\ContaBancaria;
use App\Models\FasePadrao;
use App\Models\Fornecedor;
use App\Models\LancamentoCompra;
use App\Models\PedidoCompra;
use App\Models\PlanoConta;
use App\Models\Produto;
use App\Models\Projeto;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Actions as FormActions;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class LancamentoCompraResource extends Resource
{
    protected static ?string $model = LancamentoCompra::class;
    protected static ?string $modelLabel = 'Lançamento de Compra';
    protected static ?string $pluralModelLabel = 'Lançamentos de Compra';
    protected static bool $hasTitleCaseModelLabel = false;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $navigationLabel = 'Lançamentos de Compra';
    protected static string | \UnitEnum | null $navigationGroup = 'Compras';
    protected static ?int $navigationSort = 5;
    protected static ?string $slug = 'lancamentos-compra';

    public const FORMAS_PAGAMENTO = [
        'avista' => 'À vista',
        '30' => '30 dias',
        '30_60' => '30 / 60 dias',
        '30_60_90' => '30 / 60 / 90 dias',
        'parcelado' => 'Parcelado (personalizado)',
    ];

    public static function parseMoney(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return round((float) $value, 2);
        }

        $str = trim((string) $value);
        if ($str === '') {
            return 0.0;
        }

        if (str_contains($str, ',')) {
            $str = str_replace('.', '', $str);
            $str = str_replace(',', '.', $str);
        }

        $str = preg_replace('/[^\d.\-]/', '', $str);

        return round((float) $str, 2);
    }

    public static function formatMoney(mixed $value, bool $comMilhar = false): string
    {
        return number_format(static::parseMoney($value), 2, ',', $comMilhar ? '.' : '');
    }

    protected static function moneyInputAttributes(): array
    {
        return [
            'inputmode' => 'decimal',
            'x-on:input' => "let v = \$el.value.replace(/[^\\d,]/g, ''); let p = v.split(','); let i = p[0].replace(/^0+(?=\\d)/, ''); if (p.length > 1) { let d = p.slice(1).join('').slice(0, 2); \$el.value = (i === '' ? '0' : i) + ',' + d; } else { \$el.value = i; }",
            'x-on:blur' => "let v = \$el.value.replace(/[^\\d,]/g, ''); if (v === '') return; let n = parseFloat(v.replace(',', '.')); if (!isNaN(n)) { \$el.value = n.toFixed(2).replace('.', ','); \$el.dispatchEvent(new Event('input')); }",
        ];
    }

    public static function calcularParcelas(
        string $forma,
        float $valorTotal,
        ?string $dataBase,
        int $qtd = 2,
        int $intervalo = 30
    ): array {
        $base = $dataBase ? Carbon::parse($dataBase) : now();
        $valorTotal = round($valorTotal, 2);

        $diasList = match ($forma) {
            'avista' => [0],
            '30' => [30],
            '30_60' => [30, 60],
            '30_60_90' => [30, 60, 90],
            'parcelado' => array_map(fn ($i) => $intervalo * $i, range(1, max(1, $qtd))),
            default => [0],
        };

        $totalParcelas = count($diasList);
        $valorBase = $totalParcelas > 0 ? round($valorTotal / $totalParcelas, 2) : $valorTotal;
        $parcelas = [];

        foreach ($diasList as $idx => $dias) {
            $valor = ($idx === $totalParcelas - 1)
                ? round($valorTotal - ($valorBase * ($totalParcelas - 1)), 2)
                : $valorBase;

            $parcelas[] = [
                'vencimento' => $base->copy()->addDays($dias)->toDateString(),
                'valor' => static::formatMoney($valor),
            ];
        }

        return $parcelas;
    }

    protected static function somarItens(array $itens): float
    {
        $soma = 0.0;
        foreach ($itens as $item) {
            $qtd = static::parseMoney($item['quantidade'] ?? 0);
            $vUnit = static::parseMoney($item['valor_unitario'] ?? 0);
            $soma += round($qtd * $vUnit, 2);
        }
        return round($soma, 2);
    }

    protected static function atualizarParcelasFormulario(callable $set, callable $get): void
    {
        $forma = (string) ($get('forma_pagamento') ?? 'avista');
        $soma = static::somarItens($get('itens') ?? []);
        $dataBase = $get('data_emissao') ?: now()->toDateString();
        $qtd = max(1, (int) ($get('qtd_parcelas') ?? 2));
        $intervalo = max(1, (int) ($get('intervalo_dias') ?? 30));

        $set('valor_total', static::formatMoney($soma, true));
        $set('parcelas_financeiro', static::calcularParcelas($forma, $soma, $dataBase, $qtd, $intervalo));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dados da Compra')
                ->compact()
                ->schema([
                    Hidden::make('plano_conta_id')
                        ->default(fn () => PlanoConta::where('tipo', 'despesa')->where('nome', 'like', '%Material%')->value('id')),
                    Select::make('tipo_documento')
                        ->label('Tipo Doc.')
                        ->options(LancamentoCompra::TIPOS_DOCUMENTO)
                        ->default('nfe')
                        ->native(false)
                        ->required()
                        ->columnSpan(1),
                    TextInput::make('numero_documento')
                        ->label('Nº Nota / Doc.')
                        ->maxLength(50)
                        ->columnSpan(1),
                    DatePicker::make('data_emissao')
                        ->label('Emissão')
                        ->displayFormat('d/m/Y')
                        ->default(now())
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (callable $set, callable $get) => static::atualizarParcelasFormulario($set, $get))
                        ->columnSpan(1),
                    Select::make('fornecedor_id')
                        ->label('Fornecedor')
                        ->options(fn () => Fornecedor::where('ativo', true)->pluck('nome', 'id'))
                        ->searchable()
                        ->native(false)
                        ->required()
                        ->createOptionForm([
                            TextInput::make('nome')->label('Nome')->required()->maxLength(200),
                            TextInput::make('cnpj')->label('CNPJ/CPF')->maxLength(20),
                            TextInput::make('telefone')->label('Telefone')->maxLength(30),
                        ])
                        ->createOptionUsing(fn (array $data) => Fornecedor::create(array_merge($data, ['ativo' => true]))->getKey())
                        ->columnSpan(3),
                    Select::make('projeto_id')
                        ->label('Projeto')
                        ->options(fn () => Projeto::pluck('nome', 'id'))
                        ->searchable()
                        ->native(false)
                        ->nullable()
                        ->columnSpan(2),
                    Select::make('fase_padrao_id')
                        ->label('Tipo (Padrão)')
                        ->options(fn () => FasePadrao::orderBy('ordem')->pluck('nome', 'id'))
                        ->searchable()
                        ->native(false)
                        ->nullable()
                        ->columnSpan(2),
                    Select::make('conta_bancaria_id')
                        ->label('Conta Bancária')
                        ->options(fn () => ContaBancaria::where('ativo', true)->pluck('nome', 'id'))
                        ->searchable()
                        ->native(false)
                        ->nullable()
                        ->columnSpan(2),
                ])
                ->columns(6)
                ->columnSpanFull(),

            Section::make('Itens')
                ->compact()
                ->schema([
                    Repeater::make('itens')->relationship()->label('')
                        ->table([
                            TableColumn::make('Produto')->width('300px'),
                            TableColumn::make('Tipo')->width('210px'),
                            TableColumn::make('Qde')->width('85px'),
                            TableColumn::make('Unid')->width('70px'),
                            TableColumn::make('Valor Unit. (R$)')->width('130px'),
                            TableColumn::make('Valor Total (R$)')->width('130px'),
                        ])
                        ->schema([
                            Hidden::make('produto_id'),
                            TextInput::make('descricao')
                                ->label('Produto')
                                ->placeholder('Digite para buscar ou cadastrar...')
                                ->datalist(fn () => Produto::where('ativo', true)->orderBy('nome')->pluck('nome')->all())
                                ->required()
                                ->maxLength(200)
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (callable $set, callable $get, $state) {
                                    $nome = trim((string) $state);
                                    if ($nome === '') {
                                        $set('produto_id', null);
                                        return;
                                    }
                                    $p = Produto::where('nome', $nome)->first();
                                    if ($p) {
                                        $set('produto_id', $p->id);
                                        if ($p->unidade) {
                                            $set('unidade', $p->unidade);
                                        }
                                        if ($p->preco_referencia && static::parseMoney($get('valor_unitario')) <= 0) {
                                            $set('valor_unitario', static::formatMoney($p->preco_referencia));
                                        }
                                    } else {
                                        $set('produto_id', null);
                                    }
                                })
                                ->suffixAction(
                                    Action::make('cadastrarProduto')
                                        ->label('Cadastrar')
                                        ->icon('heroicon-o-plus-circle')
                                        ->color('success')
                                        ->tooltip('Cadastrar este produto agora')
                                        ->visible(fn (callable $get) => filled($get('descricao')) && ! $get('produto_id'))
                                        ->action(function (callable $set, callable $get) {
                                            $nome = mb_substr(trim((string) $get('descricao')), 0, 150);
                                            if ($nome === '') {
                                                return;
                                            }
                                            $unid = mb_substr(trim((string) ($get('unidade') ?: 'VB')), 0, 10);
                                            $produto = Produto::firstOrCreate(
                                                ['nome' => $nome],
                                                ['unidade' => $unid, 'ativo' => true]
                                            );
                                            $set('produto_id', $produto->id);
                                            Notification::make()
                                                ->title("Produto \"{$produto->nome}\" cadastrado")
                                                ->success()
                                                ->send();
                                        })
                                ),
                            Select::make('fase_padrao_id')->label('Tipo')->options(fn () => FasePadrao::orderBy('ordem')->pluck('nome', 'id'))->searchable()->native(false)->nullable(),
                            TextInput::make('quantidade')->label('Qde')->numeric()->step(0.001)->default(1)->required()->live(onBlur: true),
                            TextInput::make('unidade')->label('Unid')->default('VB')->maxLength(15),
                            TextInput::make('valor_unitario')
                                ->label('Valor Unit.')
                                ->prefix('R$')
                                ->placeholder('0,00')
                                ->required()
                                ->live(onBlur: true)
                                ->extraInputAttributes(static::moneyInputAttributes())
                                ->formatStateUsing(fn ($state) => $state !== null && $state !== '' ? static::formatMoney($state) : null)
                                ->dehydrateStateUsing(fn ($state) => static::parseMoney($state)),
                            TextInput::make('valor_total')
                                ->label('Valor Total')
                                ->prefix('R$')
                                ->disabled()
                                ->dehydrated()
                                ->default('0,00')
                                ->formatStateUsing(fn ($state) => static::formatMoney($state, true))
                                ->dehydrateStateUsing(fn ($state) => static::parseMoney($state)),
                        ])
                        ->addActionLabel('+ Adicionar Item')
                        ->columnSpanFull()
                        ->defaultItems(1)
                        ->live()
                        ->afterStateUpdated(function (callable $set, callable $get) {
                            $itens = $get('itens') ?? [];
                            foreach ($itens as $key => $item) {
                                $tot = round(static::parseMoney($item['quantidade'] ?? 0) * static::parseMoney($item['valor_unitario'] ?? 0), 2);
                                $itens[$key]['valor_total'] = static::formatMoney($tot, true);
                            }
                            $set('itens', $itens);
                            static::atualizarParcelasFormulario($set, $get);
                        }),
                    TextInput::make('valor_total')
                        ->label(new HtmlString('<strong>Valor Total da Compra (R$)</strong>'))
                        ->prefix('R$')
                        ->disabled()
                        ->dehydrated(false)
                        ->default('0,00')
                        ->formatStateUsing(fn ($state) => static::formatMoney($state, true))
                        ->columnSpan(1)
                        ->columnStart(4),
                ])
                ->columns(4)
                ->columnSpanFull(),

            Section::make('Financeiro (Contas a Pagar)')
                ->compact()
                ->schema([
                    Group::make([
                        Select::make('forma_pagamento')
                            ->label('Forma de Pagamento')
                            ->options(self::FORMAS_PAGAMENTO)
                            ->default('avista')
                            ->native(false)
                            ->dehydrated(false)
                            ->live()
                            ->afterStateUpdated(fn (callable $set, callable $get) => static::atualizarParcelasFormulario($set, $get))
                            ->columnSpan(2),
                        TextInput::make('qtd_parcelas')
                            ->label('Parcelas')
                            ->numeric()
                            ->minValue(2)
                            ->maxValue(60)
                            ->default(2)
                            ->dehydrated(false)
                            ->live()
                            ->visible(fn (callable $get) => $get('forma_pagamento') === 'parcelado')
                            ->afterStateUpdated(fn (callable $set, callable $get) => static::atualizarParcelasFormulario($set, $get))
                            ->columnSpan(1),
                        TextInput::make('intervalo_dias')
                            ->label('Intervalo (dias)')
                            ->numeric()
                            ->minValue(1)
                            ->default(30)
                            ->dehydrated(false)
                            ->live()
                            ->visible(fn (callable $get) => $get('forma_pagamento') === 'parcelado')
                            ->afterStateUpdated(fn (callable $set, callable $get) => static::atualizarParcelasFormulario($set, $get))
                            ->columnSpan(1),
                    ])->columns(2)->columnSpan(4),

                    Repeater::make('parcelas_financeiro')
                        ->label('')
                        ->table([
                            TableColumn::make('Vencimento')->width('180px'),
                            TableColumn::make('Valor (R$)')->width('180px'),
                        ])
                        ->schema([
                            DatePicker::make('vencimento')->label('Vencimento')->displayFormat('d/m/Y')->required(),
                            TextInput::make('valor')
                                ->label('Valor')
                                ->prefix('R$')
                                ->placeholder('0,00')
                                ->required()
                                ->extraInputAttributes(static::moneyInputAttributes())
                                ->formatStateUsing(fn ($state) => $state !== null && $state !== '' ? static::formatMoney($state) : null)
                                ->dehydrateStateUsing(fn ($state) => static::parseMoney($state)),
                        ])
                        ->default([[
                            'vencimento' => now()->toDateString(),
                            'valor' => '0,00',
                        ]])
                        ->addable(false)
                        ->deletable(false)
                        ->reorderable(false)
                        ->minItems(1)
                        ->columnSpan(8),
                ])
                ->columns(12)
                ->visible(fn (?LancamentoCompra $record) => $record === null)
                ->columnSpanFull(),

            FormActions::make([
                Action::make('create')
                    ->label('Criar')
                    ->submit('create')
                    ->visible(fn (string $operation) => $operation === 'create'),
                Action::make('createAnother')
                    ->label('Criar e criar outro')
                    ->color('gray')
                    ->action(fn ($livewire) => $livewire->create(another: true))
                    ->visible(fn (string $operation) => $operation === 'create'),
                Action::make('save')
                    ->label('Salvar alterações')
                    ->submit('save')
                    ->visible(fn (string $operation) => $operation === 'edit'),
            ])
                ->alignEnd()
                ->columnSpanFull(),

            Section::make('Anexo e Dados Complementares (Opcional)')
                ->compact()
                ->collapsible()
                ->collapsed()
                ->schema([
                    FileUpload::make('anexo_path')->label('Anexo (PDF / Foto / XML)')->directory('lancamentos-compra')->nullable(),
                    Select::make('pedido_compra_id')->label('Pedido de Compra')->options(fn () => PedidoCompra::orderByDesc('id')->pluck('numero', 'id'))->searchable()->native(false)->nullable(),
                    TextInput::make('serie')->label('Série')->maxLength(10),
                    TextInput::make('chave_acesso')->label('Chave de Acesso')->maxLength(60)->columnSpan(2),
                    Textarea::make('observacoes')->label('Observações Gerais')->rows(2)->columnSpanFull(),
                ])
                ->columns(3)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['fornecedor', 'projeto', 'planoConta']))
            ->columns([
                TextColumn::make('data_emissao')->label('Emissão')->date('d/m/Y')->sortable(),
                TextColumn::make('tipo_documento')->label('Tipo Doc.')->badge()->color('gray')
                    ->formatStateUsing(fn ($state) => LancamentoCompra::TIPOS_DOCUMENTO[$state] ?? $state),
                TextColumn::make('numero_documento')->label('Nº Nota')->searchable()->sortable()->placeholder('—'),
                TextColumn::make('fornecedor.nome')->label('Fornecedor')->searchable()->sortable()->weight('medium'),
                TextColumn::make('projeto.nome')->label('Projeto')->placeholder('—')->badge()->color(fn ($record) => $record->projeto?->cor ?? 'gray'),
                TextColumn::make('valor_total')->label('Valor Total')->money('BRL')->alignEnd()->sortable()
                    ->summarize(Sum::make()->money('BRL')->label('Total')),
                TextColumn::make('status')->label('Status')->badge()
                    ->colors(['gray' => 'rascunho', 'success' => 'lancado', 'danger' => 'cancelado'])
                    ->formatStateUsing(fn ($state) => LancamentoCompra::STATUS_LABELS[$state] ?? $state),
            ])
            ->filters([
                SelectFilter::make('status')->options(LancamentoCompra::STATUS_LABELS),
                SelectFilter::make('tipo_documento')->label('Tipo Doc.')->options(LancamentoCompra::TIPOS_DOCUMENTO),
                SelectFilter::make('projeto_id')->label('Projeto')->options(fn (): array => \Illuminate\Support\Facades\Cache::remember('filtro_projetos_opcoes', now()->addMinutes(30), fn (): array => \App\Models\Projeto::query()->orderBy('nome')->pluck('nome', 'id')->all()))->multiple(),
                SelectFilter::make('fornecedor_id')->label('Fornecedor')->relationship('fornecedor', 'nome')->searchable(),
            ])
            ->recordActions([
                Action::make('gerarContasPagar')
                    ->label('Gerar Contas a Pagar')
                    ->icon('heroicon-o-banknotes')
                    ->color('warning')
                    ->visible(fn (LancamentoCompra $record) => $record->status === 'rascunho' && ! $record->contasPagar()->exists())
                    ->schema(fn (LancamentoCompra $record) => [
                        Select::make('forma_pagamento')
                            ->label('Forma de Pagamento')
                            ->options(self::FORMAS_PAGAMENTO)
                            ->default('avista')
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(function ($state, callable $set, callable $get) use ($record) {
                                $set('parcelas', static::calcularParcelas(
                                    (string) $state,
                                    (float) $record->valor_total,
                                    $record->data_emissao?->toDateString(),
                                    max(1, (int) ($get('qtd_parcelas') ?? 2)),
                                    max(1, (int) ($get('intervalo_dias') ?? 30))
                                ));
                            }),
                        TextInput::make('qtd_parcelas')
                            ->label('Nº de Parcelas')
                            ->numeric()
                            ->minValue(2)
                            ->maxValue(60)
                            ->default(2)
                            ->live()
                            ->visible(fn (callable $get) => $get('forma_pagamento') === 'parcelado')
                            ->afterStateUpdated(function ($state, callable $set, callable $get) use ($record) {
                                $set('parcelas', static::calcularParcelas(
                                    'parcelado',
                                    (float) $record->valor_total,
                                    $record->data_emissao?->toDateString(),
                                    max(1, (int) $state),
                                    max(1, (int) ($get('intervalo_dias') ?? 30))
                                ));
                            }),
                        TextInput::make('intervalo_dias')
                            ->label('Intervalo (dias)')
                            ->numeric()
                            ->minValue(1)
                            ->default(30)
                            ->live()
                            ->visible(fn (callable $get) => $get('forma_pagamento') === 'parcelado')
                            ->afterStateUpdated(function ($state, callable $set, callable $get) use ($record) {
                                $set('parcelas', static::calcularParcelas(
                                    'parcelado',
                                    (float) $record->valor_total,
                                    $record->data_emissao?->toDateString(),
                                    max(1, (int) ($get('qtd_parcelas') ?? 2)),
                                    max(1, (int) $state)
                                ));
                            }),
                        Repeater::make('parcelas')
                            ->label('')
                            ->table([
                                TableColumn::make('Vencimento')->width('180px'),
                                TableColumn::make('Valor (R$)')->width('180px'),
                            ])
                            ->schema([
                                DatePicker::make('vencimento')->label('Vencimento')->displayFormat('d/m/Y')->required(),
                                TextInput::make('valor')
                                    ->label('Valor')
                                    ->prefix('R$')
                                    ->placeholder('0,00')
                                    ->required()
                                    ->extraInputAttributes(static::moneyInputAttributes())
                                    ->formatStateUsing(fn ($state) => $state !== null && $state !== '' ? static::formatMoney($state) : null)
                                    ->dehydrateStateUsing(fn ($state) => static::parseMoney($state)),
                            ])
                            ->default(static::calcularParcelas('avista', (float) $record->valor_total, $record->data_emissao?->toDateString()))
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->minItems(1)
                            ->columnSpanFull(),
                    ])
                    ->action(function (LancamentoCompra $record, array $data) {
                        $qtd = $record->gerarContasPagar($data['parcelas'] ?? []);
                        Notification::make()
                            ->title($qtd > 1 ? "{$qtd} parcelas geradas no Contas a Pagar" : 'Título gerado no Contas a Pagar')
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
                DeleteAction::make()->visible(fn (LancamentoCompra $record) => ! $record->contasPagar()->exists()),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->defaultSort('data_emissao', 'desc')
            ->dragReorderableColumns()
            ->stickableColumns();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLancamentosCompra::route('/'),
            'create' => CreateLancamentoCompra::route('/create'),
            'edit' => EditLancamentoCompra::route('/{record}/edit'),
        ];
    }
}