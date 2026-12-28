<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\AssinafyEnvioResource;
use App\Models\AssinafyEnvio;
use App\Services\AssinafyService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class AssinaturasPendentesWidget extends BaseWidget
{
    protected static bool $isDiscovered = false;
    protected static ?string $heading = 'Assinaturas Pendentes';
    protected static ?int $sort = 2;
    protected int|string|array $columnSpan = 1;

    public function table(Table $table): Table
    {
        return $table
            ->heading(new \Illuminate\Support\HtmlString('<span class="fav-h-azul">Assinaturas Pendentes</span>'))
            ->query(
                AssinafyEnvio::query()
                    ->with('documentos')
                    ->whereNotIn('status', ['assinado', 'cancelado', 'recusado'])
                    ->latest('updated_at')
            )
            ->columns([
                TextColumn::make('cliente_nome')
                    ->toggleable(false)
                    ->label('Cliente')
                    ->limit(22)
                    ->description(fn (AssinafyEnvio $r) => trim("{$r->empreendimento} — {$r->unidade}", ' —')),
                TextColumn::make('status')
                    ->toggleable(false)
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (AssinafyEnvio $r) => $r->statusLabel())
                    ->color(fn (string $state) => match ($state) {
                        'aguardando_construtora' => 'warning',
                        'parcial', 'visualizado' => 'info',
                        'erro' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('dias_parado')
                    ->toggleable(false)
                    ->label('Parado')
                    ->alignEnd()
                    ->state(function (AssinafyEnvio $r): string {
                        $dias = $r->diasParado();
                        if ($dias === null) {
                            return '—';
                        }

                        return $dias === 0 ? 'Hoje' : "{$dias}d";
                    })
                    ->badge()
                    ->color(function (AssinafyEnvio $r): string {
                        $dias = $r->diasParado();
                        if ($dias === null) {
                            return 'gray';
                        }

                        return $dias >= 4 ? 'danger' : ($dias >= 2 ? 'warning' : 'gray');
                    }),
            ])
            ->headerActions([
                Action::make('abrir_assinaturas')
                    ->label('Todas')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->size('xs')
                    ->url(fn () => AssinafyEnvioResource::getUrl()),
            ])
            ->recordActions([
                Action::make('sincronizar')
                    ->icon('heroicon-o-arrow-path')
                    ->tooltip('Sincronizar Assinafy')
                    ->iconButton()
                    ->color('gray')
                    ->visible(fn (AssinafyEnvio $r) => $r->documentos->whereNotNull('assinafy_document_id')->isNotEmpty())
                    ->action(function (AssinafyEnvio $record): void {
                        try {
                            app(AssinafyService::class)->sincronizarEnvio($record);
                            Notification::make()->title('Assinafy sincronizada')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Erro ao sincronizar')->body($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('cobrar_whatsapp')
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->tooltip('Cobrar no WhatsApp')
                    ->iconButton()
                    ->color('success')
                    ->visible(fn (AssinafyEnvio $r) => $r->linkWhatsappCobranca() !== null)
                    ->url(fn (AssinafyEnvio $r) => $r->linkWhatsappCobranca(), shouldOpenInNewTab: true),
            ])
            ->defaultPaginationPageOption(5)
            ->paginationPageOptions([5, 10]);
    }
}
