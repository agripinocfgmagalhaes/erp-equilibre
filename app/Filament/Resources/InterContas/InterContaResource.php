<?php

namespace App\Filament\Resources\InterContas;

use App\Filament\Resources\InterContas\Pages\ManageInterContas;
use App\Models\InterConta;
use App\Services\Inter\InterClient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class InterContaResource extends Resource
{
    protected static ?string $model = InterConta::class;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-library';
    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';
    protected static ?string $navigationLabel = 'Contas Inter';
    protected static ?string $modelLabel = 'Conta Inter';
    protected static ?string $pluralModelLabel = 'Contas Inter';

    public static function form(Schema $schema): Schema
    {
        $segredo = fn (TextInput $c) => $c->password()->revealable()
            ->required(fn (string $operation) => $operation === 'create')
            ->dehydrated(fn ($state) => filled($state))
            ->formatStateUsing(fn () => null)
            ->placeholder(fn (string $operation) => $operation === 'edit' ? 'Em branco = manter atual' : null);

        $arquivo = fn (FileUpload $c) => $c->disk('local')->directory('inter')->visibility('private')
            ->required(fn (string $operation) => $operation === 'create')
            ->dehydrated(fn ($state) => filled($state))
            ->maxSize(64);

        return $schema->components([
            TextInput::make('apelido')->label('Apelido')->required()->maxLength(60),
            TextInput::make('razao_social')->label('Razão social')->maxLength(150),
            TextInput::make('cnpj')->label('CNPJ')->mask('99.999.999/9999-99')->maxLength(18),
            TextInput::make('conta_corrente')->label('Conta corrente (sem dígito/traço)')->required()->maxLength(20),
            $segredo(TextInput::make('client_id')->label('Client ID')),
            $segredo(TextInput::make('client_secret')->label('Client Secret')),
            $arquivo(FileUpload::make('cert_path')->label('Certificado (.crt)')),
            $arquivo(FileUpload::make('key_path')->label('Chave (.key)')),
            Toggle::make('padrao')->label('Conta padrão'),
            Toggle::make('ativo')->label('Ativa')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('apelido')->searchable(),
                TextColumn::make('razao_social')->label('Empresa'),
                TextColumn::make('cnpj')->label('CNPJ'),
                TextColumn::make('conta_corrente')->label('Conta'),
                IconColumn::make('padrao')->label('Padrão')->boolean(),
                IconColumn::make('ativo')->label('Ativa')->boolean(),
            ])
            ->recordActions([
                Action::make('testar')->label('Testar conexão')->icon('heroicon-o-bolt')
                    ->action(function (InterConta $record) {
                        try {
                            InterClient::para($record)->token('extrato.read', true);
                            Notification::make()->title('Conexão OK')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Falha na conexão')
                                ->body(Str::limit($e->getMessage(), 250))->danger()->send();
                        }
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageInterContas::route('/')];
    }
}
