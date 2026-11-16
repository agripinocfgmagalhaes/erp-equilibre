<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContaInterResource\Pages\ManageContasInter;
use App\Models\ConfiguracaoInter;
use App\Models\ContaBancaria;
use App\Services\InterBoletoService;
use App\Services\InterExtratoService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ContaInterResource extends Resource
{
    protected static ?string $model = ConfiguracaoInter::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-library';
    protected static string|\UnitEnum|null $navigationGroup = 'Configurações';
    protected static ?string $navigationLabel = 'Contas Inter';
    protected static ?string $modelLabel = 'Conta Inter';
    protected static ?string $pluralModelLabel = 'Contas Inter';
    protected static ?string $slug = 'contas-inter';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('apelido')->label('Apelido (empresa)')->required()->maxLength(60),
            Select::make('ambiente')->label('Ambiente')
                ->options(['sandbox' => 'Sandbox (testes)', 'producao' => 'Producao'])
                ->default('producao')->required()->native(false),
            TextInput::make('cedente_cnpj')->label('CNPJ Cedente')->required()->mask('99.999.999/9999-99'),
            TextInput::make('conta_corrente')->label('Conta corrente')->maxLength(20),
            Select::make('conta_bancaria_id')->label('Conta bancária (sistema)')
                ->options(fn () => ContaBancaria::where('ativo', true)->pluck('nome', 'id'))
                ->required()->searchable()->native(false)->unique(ignoreRecord: true)
                ->helperText('Títulos desta conta bancária usam esta conta Inter'),
            TextInput::make('client_id')->label('Client ID')->required(),
            TextInput::make('client_secret')->label('Client Secret')->password()->revealable()
                ->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn ($state) => filled($state))
                ->formatStateUsing(fn () => null)
                ->placeholder(fn (string $operation) => $operation === 'edit' ? 'Em branco = manter atual' : null),
            FileUpload::make('cert_path')->label('Certificado (.crt)')
                ->disk('local')->directory('inter')->visibility('private')
                ->required(fn (string $operation) => $operation === 'create'),
            FileUpload::make('key_path')->label('Chave privada (.key)')
                ->disk('local')->directory('inter')->visibility('private')
                ->required(fn (string $operation) => $operation === 'create'),
            Toggle::make('padrao')->label('Conta padrão'),
            Toggle::make('ativo')->label('Ativa')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('apelido')->searchable(),
                TextColumn::make('cedente_cnpj')->label('CNPJ'),
                TextColumn::make('conta_corrente')->label('Conta'),
                TextColumn::make('contaBancaria.nome')->label('Conta bancária'),
                TextColumn::make('ambiente')->badge(),
                IconColumn::make('padrao')->label('Padrão')->boolean(),
                IconColumn::make('ativo')->label('Ativa')->boolean(),
            ])
            ->recordActions([
                Action::make('testar')->label('Testar conexão')->icon('heroicon-o-bolt')
                    ->action(function (ConfiguracaoInter $record) {
                        try {
                            Cache::forget('inter_token_extrato_' . $record->id);
                            $saldo = app(InterExtratoService::class)->usar($record)->buscarSaldo();
                            Notification::make()->title('Conexão OK')
                                ->body('Saldo disponível: R$ ' . number_format((float) ($saldo['disponivel'] ?? 0), 2, ',', '.'))
                                ->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Falha na conexão')->body(Str::limit($e->getMessage(), 300))->danger()->send();
                        }
                    }),
                Action::make('webhook')->label('Registrar webhook')->icon('heroicon-o-link')
                    ->requiresConfirmation()
                    ->modalDescription('Registra a URL de notificação de cobranças nesta conta Inter.')
                    ->action(function (ConfiguracaoInter $record) {
                        try {
                            Cache::forget('inter_token_' . $record->id);
                            app(InterBoletoService::class)->usar($record)->registrarWebhook(route('webhook.inter.cobranca'));
                            Notification::make()->title('Webhook registrado')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Falha ao registrar')->body(Str::limit($e->getMessage(), 300))->danger()->send();
                        }
                    }),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageContasInter::route('/')];
    }
}
