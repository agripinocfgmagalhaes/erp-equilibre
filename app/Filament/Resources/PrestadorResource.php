<?php

namespace App\Filament\Resources;

use App\Filament\Imports\PrestadorImporter;
use App\Filament\Resources\PrestadorResource\Pages\ListPrestadores;
use App\Models\Prestador;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ImportAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PrestadorResource extends Resource
{
    protected static ?string $model = Prestador::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-wrench-screwdriver';
    protected static ?string $navigationLabel = 'Prestadores';
    protected static string | \UnitEnum | null $navigationGroup = 'Operacional';
    protected static ?int $navigationSort = 2;
    protected static ?string $slug = 'prestadores';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('eh_prestador', true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nome')->label('Nome')->required()->maxLength(150)->columnSpanFull(),
            TextInput::make('cpf_cnpj')->label('CPF/CNPJ')->maxLength(18)->unique(ignoreRecord: true),
            TextInput::make('especialidade')->label('Especialidade')->maxLength(100),
            TextInput::make('email')->label('E-mail')->email()->maxLength(100),
            TextInput::make('telefone')->label('Telefone')->maxLength(20),
            Select::make('tipo_chave_pix')->label('Tipo Chave Pix')->options(['cpf' => 'CPF', 'cnpj' => 'CNPJ', 'telefone' => 'Telefone', 'email' => 'E-mail', 'aleatoria' => 'Aleatória']),
            TextInput::make('chave_pix')->label('Chave Pix')->maxLength(150),
            Textarea::make('observacoes')->label('Observações')->rows(2)->columnSpanFull(),
            Toggle::make('eh_prestador')->label('Atua como Prestador')->default(true),
            Toggle::make('eh_funcionario')->label('Também atua como Funcionário')->default(false),
            Toggle::make('ativo')->label('Ativo')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('nome')->label('Nome')->searchable()->sortable()->weight('medium'),
            TextColumn::make('especialidade')->sortable()->label('Especialidade')->placeholder('—'),
            TextColumn::make('telefone')->sortable()->label('Telefone')->placeholder('—'),
            IconColumn::make('eh_funcionario')->sortable()->label('Também Func.')->boolean(),
            IconColumn::make('ativo')->sortable()->label('Ativo')->boolean(),
        ])
        ->filters([
            TernaryFilter::make('ativo')->trueLabel('Ativos')->falseLabel('Inativos'),
            TernaryFilter::make('eh_funcionario')->label('Também Funcionário'),
        ])
        ->headerActions([ImportAction::make()->importer(PrestadorImporter::class)->label('Importar Planilha')])
        ->recordActions([EditAction::make()->slideOver(), DeleteAction::make()])
        ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
        ->defaultSort('nome')->dragReorderableColumns()->stickableColumns();
    }

    public static function getPages(): array
    {
        return ['index' => ListPrestadores::route('/')];
    }
}
