<?php
namespace App\Filament\Resources;

use App\Filament\Resources\ActivityResource\Pages\ListActivities;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;

class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';
    protected static ?string $navigationLabel = 'Histórico de alterações';
    protected static string|\UnitEnum|null $navigationGroup = 'Configurações';
    protected static ?string $modelLabel = 'registro';
    protected static ?string $pluralModelLabel = 'histórico de alterações';

    public static function canViewAny(): bool { return auth()->user()?->can('ViewAny:Activity') ?? false; }
    public static function canCreate(): bool { return false; }
    public static function getEloquentQuery(): Builder { return parent::getEloquentQuery()->with('causer'); }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->deferLoading()
            ->columns([
                TextColumn::make('created_at')->label('Quando')->dateTime('d/m/Y H:i:s')->sortable(),
                TextColumn::make('causer.name')->label('Usuário')->placeholder('Sistema'),
                TextColumn::make('event')->label('Evento')->badge()->placeholder('—'),
                TextColumn::make('subject_type')->label('Registro')->formatStateUsing(fn ($state) => $state ? class_basename($state) : '—'),
                TextColumn::make('subject_id')->label('ID')->searchable(),
                TextColumn::make('mudancas')->label('Mudanças')->wrap()->limit(180)->tooltip(fn ($state) => $state)
                    ->state(function ($record) {
                        $novo = $record->properties->get('attributes', []);
                        $velho = $record->properties->get('old', []);
                        return collect($novo)->map(fn ($v, $k) => $k . ': ' . json_encode($velho[$k] ?? null, JSON_UNESCAPED_UNICODE) . ' → ' . json_encode($v, JSON_UNESCAPED_UNICODE))->implode(' | ') ?: $record->description;
                    }),
            ])
            ->filters([
                SelectFilter::make('subject_type')->label('Registro')->options([
                    \App\Models\ContratoVenda::class => 'Contrato de venda',
                    \App\Models\ContaReceber::class => 'Conta a receber',
                    \App\Models\ContaPagar::class => 'Conta a pagar',
                    \App\Models\LancamentoBancario::class => 'Lançamento bancário',
                    \App\Models\Unidade::class => 'Unidade',
                ]),
                SelectFilter::make('event')->label('Evento')->options(['created' => 'Criado', 'updated' => 'Alterado', 'deleted' => 'Excluído']),
            ]);
    }

    public static function getPages(): array { return ['index' => ListActivities::route('/')]; }
}
