<?php

namespace App\Filament\Resources\AssinafyEnvioResource\Pages;

use App\Filament\Resources\AssinafyEnvioResource;
use App\Models\AssinafyEnvio;
use App\Services\AssinafyService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;

class ListAssinafyEnvios extends ListRecords
{
    protected static string $resource = AssinafyEnvioResource::class;

    protected Width|string|null $maxContentWidth = 'full';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('atualizar_assinafy')
                ->label('Atualizar Assinafy')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(function (): void {
                    $service = app(AssinafyService::class);

                    $envios = AssinafyEnvio::query()
                        ->whereNotIn('status', ['assinado', 'cancelado', 'recusado', 'rascunho'])
                        ->whereHas('documentos', fn (Builder $q) => $q->whereNotNull('assinafy_document_id'))
                        ->with('documentos')
                        ->get();

                    if ($envios->isEmpty()) {
                        Notification::make()
                            ->title('Nenhum envio pendente para atualizar.')
                            ->info()
                            ->send();

                        return;
                    }

                    $ok = 0;
                    $erros = [];

                    foreach ($envios as $envio) {
                        try {
                            $service->sincronizarEnvio($envio);
                            $ok++;
                        } catch (\Throwable $e) {
                            $erros[] = ($envio->unidade ?: "#{$envio->id}") . ': ' . $e->getMessage();
                        }
                    }

                    if (count($erros) === 0) {
                        Notification::make()
                            ->title('Assinafy atualizada')
                            ->body("{$ok} envio(s) sincronizado(s).")
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title("Atualizado com avisos ({$ok} ok, " . count($erros) . ' erro(s))')
                            ->body(implode(' | ', array_slice($erros, 0, 3)))
                            ->warning()
                            ->send();
                    }
                }),
        ];
    }

    public function getTabs(): array
    {
        return [
            'em_andamento' => Tab::make('Em Andamento')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', ['enviado', 'visualizado', 'parcial', 'aguardando_construtora']))
                ->badge(fn (): ?int => AssinafyEnvio::whereIn('status', ['enviado', 'visualizado', 'parcial', 'aguardando_construtora'])->count() ?: null)
                ->badgeColor('danger'),

            'aguardando_construtora' => Tab::make('Aguardando Construtora')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'aguardando_construtora'))
                ->badge(fn (): ?int => AssinafyEnvio::where('status', 'aguardando_construtora')->count() ?: null)
                ->badgeColor('danger'),

            'visualizou' => Tab::make('Visualizou s/ Assinar')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'visualizado'))
                ->badge(fn (): ?int => AssinafyEnvio::where('status', 'visualizado')->count() ?: null)
                ->badgeColor('info'),

            'pronto_importar' => Tab::make('Pronto p/ Importar')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'assinado')->whereNull('contrato_venda_id'))
                ->badge(fn (): ?int => AssinafyEnvio::where('status', 'assinado')->whereNull('contrato_venda_id')->count() ?: null)
                ->badgeColor('info'),

            'importados' => Tab::make('Importados')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('contrato_venda_id')),

            'todos' => Tab::make('Todos'),
        ];
    }
}