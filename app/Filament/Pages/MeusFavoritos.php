<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AssinaturasPendentesWidget;
use App\Filament\Widgets\CobrancasDoDiaWidget;
use App\Filament\Widgets\ConciliacaoRecebimentosPendentesWidget;
use App\Filament\Widgets\ContasPagarSemanaWidget;
use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Notifications\DatabaseNotification;

class MeusFavoritos extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-star';
    protected static ?string $navigationLabel = 'Meus Favoritos';
    protected static ?string $title = 'Meus Favoritos';
    protected static ?int $navigationSort = 1;
    protected static ?string $slug = 'meus-favoritos';

    protected string $view = 'filament.pages.meus-favoritos';
    protected \Filament\Support\Enums\Width|string|null $maxContentWidth = 'full';

    public function getNotificacoesNaoLidasCount(): int
    {
        return DatabaseNotification::query()
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', auth()->id())
            ->whereNull('read_at')
            ->count();
    }

    /**
     * @return array<int, string>
     */
    protected function getFavoritePaths(): array
    {
        $raw = auth()->user()?->menu_favorites ?? [];
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($p) => $this->normalizePath((string) $p),
            $raw
        ))));
    }

    protected function normalizePath(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        $path = '/' . trim($path, '/');

        return $path === '/' ? '' : $path;
    }

    /**
     * @return array<int, array{label: string, url: string, icon: mixed, group: ?string}>
     */
    protected function getTodosFavoritos(): array
    {
        $favorites = $this->getFavoritePaths();
        if (empty($favorites)) {
            return [];
        }

        $catalog = [];
        foreach (filament()->getNavigation() as $group) {
            $groupLabel = $group->getLabel();
            foreach ($group->getItems() as $item) {
                $url = $item->getUrl();
                if (! $url) {
                    continue;
                }
                $path = $this->normalizePath($url);
                if ($path === '' || str_ends_with($path, '/meus-favoritos')) {
                    continue;
                }
                $catalog[$path] = [
                    'label' => (string) $item->getLabel(),
                    'url' => $url,
                    'icon' => $item->getIcon(),
                    'group' => $groupLabel,
                ];
            }
        }

        $result = [];
        foreach ($favorites as $favPath) {
            if (isset($catalog[$favPath])) {
                $result[] = $catalog[$favPath];
            }
        }

        return $result;
    }

    protected function possuiWidgetProprio(array $item): bool
    {
        $texto = mb_strtolower(($item['label'] ?? '') . ' ' . ($item['url'] ?? ''), 'UTF-8');

        return str_contains($texto, 'assinatura')
            || str_contains($texto, 'cobran')
            || str_contains($texto, 'concilia')
            || str_contains($texto, 'lancamento')
            || str_contains($texto, 'extrato')
            || str_contains($texto, 'pagar');
    }

    /**
     * Retorna apenas os favoritos que não possuem widget próprio na tela.
     *
     * @return array<int, array{label: string, url: string, icon: mixed, group: ?string}>
     */
    public function getAtalhosFavoritos(): array
    {
        return array_values(array_filter(
            $this->getTodosFavoritos(),
            fn (array $item) => ! $this->possuiWidgetProprio($item)
        ));
    }

    public function temAlgumFavorito(): bool
    {
        return ! empty($this->getTodosFavoritos());
    }

    protected function getFooterWidgets(): array
    {
        $todos = $this->getTodosFavoritos();
        if (empty($todos)) {
            return [];
        }

        $widgets = [];
        foreach ($todos as $item) {
            $texto = mb_strtolower(($item['label'] ?? '') . ' ' . ($item['url'] ?? ''), 'UTF-8');

            if (str_contains($texto, 'assinatura') || str_contains($texto, 'contrato')) {
                $widgets[] = AssinaturasPendentesWidget::class;
            }
            if (
                str_contains($texto, 'cobran')
                || str_contains($texto, 'conta-receber')
                || str_contains($texto, 'contas-receber')
                || str_contains($texto, 'contas a receber')
            ) {
                $widgets[] = CobrancasDoDiaWidget::class;
            }
            if (
                str_contains($texto, 'concilia')
                || str_contains($texto, 'lancamento')
                || str_contains($texto, 'extrato')
            ) {
                $widgets[] = ConciliacaoRecebimentosPendentesWidget::class;
            }
            if (
                str_contains($texto, 'conta-pagar')
                || str_contains($texto, 'contas-pagar')
                || str_contains($texto, 'contas a pagar')
            ) {
                $widgets[] = ContasPagarSemanaWidget::class;
            }
        }

        return array_values(array_unique($widgets));
    }

    public function getFooterWidgetsColumns(): int|array
    {
        $count = count($this->getFooterWidgets());

        return [
            'default' => 1,
            'xl' => max(1, min(3, $count)),
        ];
    }
}
