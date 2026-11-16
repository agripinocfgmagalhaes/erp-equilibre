<?php
namespace App\Filament\Resources;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\FileUpload;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\ContaBancariaResource\Pages\ListContasBancarias;
use App\Filament\Resources\ContaBancariaResource\Pages\CreateContaBancaria;
use App\Filament\Resources\ContaBancariaResource\Pages\EditContaBancaria;
use App\Filament\Resources\ContaBancariaResource\Pages;
use App\Models\ContaBancaria;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
class ContaBancariaResource extends Resource
{
    protected static ?string $model = ContaBancaria::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-building-library';
    protected static ?string $navigationLabel = 'Contas Bancárias';
    protected static string | \UnitEnum | null $navigationGroup = 'Configurações';
    protected static bool $shouldRegisterNavigation = false;
    protected static ?int $navigationSort = 2;
    protected static ?string $slug = 'contas-bancarias';
    public static function form(Schema $schema): Schema
    {
        $vis = fn (Get $get): bool => (bool) $get('inter_ativo');
        $novo = fn (string $campo) => fn (?\Illuminate\Database\Eloquent\Model $record): bool => ! filled($record?->integracaoInter?->{$campo});
        return $schema->components([
            TextInput::make('nome')->label('Identificação')->required()->maxLength(100)->columnSpanFull()->placeholder('Ex: Conta Principal'),
            Select::make('tipo')->label('Tipo')->native(false)->default('corrente')->required()->options(['corrente' => 'Conta Corrente', 'poupanca' => 'Poupança', 'caixa' => 'Caixa']),
            TextInput::make('banco')->label('Banco')->maxLength(100),
            TextInput::make('agencia')->label('Agência')->maxLength(20),
            TextInput::make('conta')->label('Conta')->maxLength(30),
            TextInput::make('saldo_inicial')->label('Saldo Inicial')->numeric()->prefix('R$')->step(0.01)->default(0),
            Toggle::make('ativo')->label('Ativo')->default(true),
            Section::make('Integração Banco Inter')
                ->description('Boletos, Pix e extrato desta conta')
                ->icon('heroicon-o-bolt')
                ->collapsible()->collapsed()->columnSpanFull()->columns(2)
                ->schema([
                    Toggle::make('inter_ativo')->label('Ativar integração Banco Inter')->live()->columnSpanFull(),
                    Select::make('inter_ambiente')->label('Ambiente')
                        ->options(['producao' => 'Produção', 'sandbox' => 'Sandbox (testes)'])
                        ->default('producao')->native(false)->required()->visible($vis),
                    TextInput::make('inter_cedente_cnpj')->label('CNPJ do titular (cedente)')
                        ->mask('99.999.999/9999-99')->required()->visible($vis),
                    TextInput::make('inter_conta_corrente')->label('Conta corrente Inter')->maxLength(20)->visible($vis),
                    TextInput::make('inter_client_id')->label('Client ID')->required()->visible($vis),
                    TextInput::make('inter_client_secret')->label('Client Secret')->password()->revealable()
                        ->required($novo('client_secret'))
                        ->placeholder(fn (?\Illuminate\Database\Eloquent\Model $record) => filled($record?->integracaoInter?->client_secret) ? 'Em branco = manter atual' : null)
                        ->visible($vis),
                    FileUpload::make('inter_cert_path')->label('Certificado (.crt)')
                        ->disk('local')->directory('inter')->visibility('private')
                        ->required($novo('cert_path'))->visible($vis),
                    FileUpload::make('inter_key_path')->label('Chave privada (.key)')
                        ->disk('local')->directory('inter')->visibility('private')
                        ->required($novo('key_path'))->visible($vis),
                ]),
        ])->columns(2);
    }
    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->with('integracaoInter'))->columns([
            TextColumn::make('nome')->sortable()->label('Identificação')->searchable()->weight('medium'),
            TextColumn::make('banco')->sortable()->label('Banco')->placeholder('—'),
            TextColumn::make('tipo')->sortable()->label('Tipo')->badge()->formatStateUsing(fn ($state) => match($state) { 'corrente' => 'Conta Corrente', 'poupanca' => 'Poupança', 'caixa' => 'Caixa', default => $state }),
            TextColumn::make('saldo_inicial')->sortable()->label('Saldo Inicial')->money('BRL')->alignEnd(),
            IconColumn::make('ativo')->sortable()->label('Ativo')->boolean(),
            IconColumn::make('inter')->label('Inter')->boolean()
                ->state(fn (ContaBancaria $record) => (bool) $record->integracaoInter?->ativo),
        ])
        ->recordActions([
            Action::make('testar')->label('Testar conexão')->icon('heroicon-o-bolt')
                ->visible(fn (ContaBancaria $record) => (bool) $record->integracaoInter?->ativo)
                ->action(function (ContaBancaria $record) {
                    try {
                        $cfg = $record->integracaoInter;
                        Cache::forget('inter_token_extrato_' . $cfg->id);
                        $saldo = app(\App\Services\InterExtratoService::class)->usar($cfg)->buscarSaldo();
                        Notification::make()->title('Conexão OK')
                            ->body('Saldo disponível: R$ ' . number_format((float) ($saldo['disponivel'] ?? 0), 2, ',', '.'))
                            ->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Falha na conexão')->body(Str::limit($e->getMessage(), 300))->danger()->send();
                    }
                }),
            Action::make('webhook')->label('Registrar webhook')->icon('heroicon-o-link')
                ->visible(fn (ContaBancaria $record) => (bool) $record->integracaoInter?->ativo)
                ->requiresConfirmation()
                ->modalDescription('Registra a URL de notificação de cobranças nesta conta Inter.')
                ->action(function (ContaBancaria $record) {
                    try {
                        $cfg = $record->integracaoInter;
                        Cache::forget('inter_token_' . $cfg->id);
                        app(\App\Services\InterBoletoService::class)->usar($cfg)->registrarWebhook(route('webhook.inter.cobranca'));
                        Notification::make()->title('Webhook registrado')->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Falha ao registrar')->body(Str::limit($e->getMessage(), 300))->danger()->send();
                    }
                }),
            EditAction::make()->slideOver()
                ->mutateRecordDataUsing(fn (array $data, ContaBancaria $record): array => $data + ContaBancaria::dadosInter($record))
                ->using(fn (ContaBancaria $record, array $data) => ContaBancaria::salvarComInter($record, $data)),
            DeleteAction::make(),
        ])
        ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
        ->defaultSort('nome')->dragReorderableColumns()->stickableColumns();
    }
    public static function getPages(): array
    {
        return ['index' => ListContasBancarias::route('/')];
    }
}
