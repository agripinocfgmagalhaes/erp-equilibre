<?php
namespace App\Filament\Resources;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Actions\ImportAction;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\ProjetoResource\Pages\ListProjetos;
use App\Filament\Resources\ProjetoResource\Pages\CreateProjeto;
use App\Filament\Resources\ProjetoResource\Pages\EditProjeto;
use Filament\Support\RawJs;
use App\Filament\Imports\ProjetoImporter;
use App\Models\Projeto;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Filament\Resources\ProjetoResource\RelationManagers\UnidadesRelationManager;
use App\Filament\Resources\ProjetoResource\RelationManagers\FasesObraRelationManager;
use App\Filament\Resources\ProjetoResource\RelationManagers\OrcamentoItensRelationManager;

class ProjetoResource extends Resource
{
    protected static ?string $model = Projeto::class;
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-building-office-2';
    protected static ?string $navigationLabel = 'Empreendimentos';
    protected static string | \UnitEnum | null $navigationGroup = 'Configurações';
    protected static bool $shouldRegisterNavigation = false;
    protected static ?int $navigationSort = 1;
    protected static ?string $slug = 'projetos';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dados do Empreendimento')->schema([
                TextInput::make('nome')->label('Nome')->required()->maxLength(150)->columnSpan(3),
                Select::make('status')->label('Status')->native(false)->default('planejamento')
                    ->options(['planejamento' => 'Planejamento', 'em_andamento' => 'Em Andamento', 'concluido' => 'Concluído', 'cancelado' => 'Cancelado']),
                Select::make('cor')->label('Cor')->native(false)->default('gray')
                    ->options(['gray' => 'Cinza', 'primary' => 'Slate', 'success' => 'Verde', 'danger' => 'Vermelho', 'warning' => 'Amarelo', 'info' => 'Azul Claro', 'blue' => 'Azul', 'purple' => 'Roxo', 'pink' => 'Rosa', 'orange' => 'Laranja']),
                DatePicker::make('data_inicio')->label('Início')->displayFormat('d/m/Y'),
                DatePicker::make('data_previsao_fim')->label('Previsão de Fim')->displayFormat('d/m/Y'),
                TextInput::make('valor_orcamento')->label('Orçamento Total da Obra')->numeric()->prefix('R$')
                    ->mask(RawJs::make('$money($input, \',\', \'.\')'))->extraInputAttributes(['type' => 'text'])
                    ->stripCharacters('.')
                    ->extraInputAttributes(['type' => 'text'])
                    ->dehydrateStateUsing(fn ($state) => $state !== null && $state !== '' ? (float) str_replace(['.', ','], ['', '.'], $state) : null)
                    ->formatStateUsing(fn ($state) => $state !== null ? number_format((float) $state, 2, ',', '.') : null)
                    ->helperText('Base para o % de avanço financeiro'),
                Select::make('conta_bancaria_id')->label('Empresa / Conta bancária')->native(false)->searchable()
                    ->options(fn () => \App\Models\ContaBancaria::where('ativo', true)->with('integracaoInter')->orderBy('nome')->get()
                        ->mapWithKeys(fn ($c) => [$c->id => $c->nome . ($c->integracaoInter?->ativo ? ' (Inter)' : '')]))
                    ->helperText('Títulos novos deste empreendimento usam esta conta (boleto, Pix e extrato)')
                    ->columnSpan(2),
                Textarea::make('descricao')->label('Descrição')->rows(2)->columnSpanFull(),
            ])->columns(4)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->with('contaBancaria'))->columns([
            TextColumn::make('nome')->label('Nome')->searchable()->sortable()->weight('medium'),
            TextColumn::make('status')->sortable()->label('Status')->badge()
                ->colors(['gray' => 'planejamento', 'info' => 'em_andamento', 'success' => 'concluido', 'danger' => 'cancelado'])
                ->formatStateUsing(fn ($state) => match($state) { 'planejamento' => 'Planejamento', 'em_andamento' => 'Em Andamento', 'concluido' => 'Concluído', 'cancelado' => 'Cancelado', default => $state }),
            TextColumn::make('contaBancaria.nome')->label('Empresa / Conta')->placeholder('—')->badge()->color('gray'),
            TextColumn::make('data_inicio')->sortable()->label('Início')->date('d/m/Y')->placeholder('—'),
            TextColumn::make('data_previsao_fim')->sortable()->label('Previsão Fim')->date('d/m/Y')->placeholder('—'),
            TextColumn::make('avanco_fisico')->label('Avanço Físico')->state(fn ($record) => $record->avancoFisico().'%')->badge()
                ->color(fn ($record) => match (true) { $record->avancoFisico() >= 100 => 'success', $record->avancoFisico() >= 50 => 'info', $record->avancoFisico() > 0 => 'warning', default => 'gray' }),
        ])
        ->headerActions([ImportAction::make()->importer(ProjetoImporter::class)->label('Importar Planilha')])
        ->recordActions([
                Action::make("painel")->label("Painel")->icon("heroicon-o-presentation-chart-bar")->color("info")
                    ->modalHeading(fn ($record) => $record->nome." — Painel da Obra")
                    ->modalContent(fn ($record) => view("filament.painel-fases", ["data" => $record->painelCustoPorFase()]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel("Fechar")
                    ->slideOver()->modalWidth("6xl"),
                Action::make('aplicarConta')->label('Aplicar conta aos títulos')->icon('heroicon-o-arrows-right-left')->color('gray')
                    ->visible(fn ($record) => (bool) $record->conta_bancaria_id)
                    ->requiresConfirmation()
                    ->modalHeading('Aplicar conta aos títulos existentes')
                    ->modalDescription(function ($record) {
                        $cr = \App\Models\ContaReceber::where('projeto_id', $record->id)->whereNull('conta_bancaria_id')->count();
                        $cp = \App\Models\ContaPagar::where('projeto_id', $record->id)->whereNull('conta_bancaria_id')->count();
                        return "Vincula à conta \"{$record->contaBancaria?->nome}\" os títulos deste empreendimento que estão sem conta: {$cr} a receber e {$cp} a pagar. Títulos que já têm conta não são alterados.";
                    })
                    ->action(function ($record) {
                        $cr = \Illuminate\Support\Facades\DB::table('contas_receber')->where('projeto_id', $record->id)->whereNull('conta_bancaria_id')->update(['conta_bancaria_id' => $record->conta_bancaria_id]);
                        $cp = \Illuminate\Support\Facades\DB::table('contas_pagar')->where('projeto_id', $record->id)->whereNull('conta_bancaria_id')->update(['conta_bancaria_id' => $record->conta_bancaria_id]);
                        \Filament\Notifications\Notification::make()->title("Conta aplicada: {$cr} a receber, {$cp} a pagar")->success()->send();
                    }),
                EditAction::make(), DeleteAction::make()
            ])
        ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
        ->defaultSort('nome')->dragReorderableColumns()->stickableColumns();
    }

    public static function getRelations(): array
    {
        return [UnidadesRelationManager::class, FasesObraRelationManager::class, OrcamentoItensRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjetos::route('/'),
            'create' => CreateProjeto::route('/create'),
            'edit' => EditProjeto::route('/{record}/edit'),        ];
    }
}
