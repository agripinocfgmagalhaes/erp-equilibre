<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\AssinaturasPendentesWidget;
use App\Filament\Widgets\CobrancasDoDiaWidget;
use App\Filament\Widgets\ConciliacaoRecebimentosPendentesWidget;
use Filament\Pages\Page;

class MeusFavoritos extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-star';
    protected static ?string $navigationLabel = 'Meus Favoritos';
    protected static ?string $title = 'Meus Favoritos';
    protected static ?int $navigationSort = 1;
    protected static ?string $slug = 'meus-favoritos';

    protected string $view = 'filament.pages.blank';
    protected \Filament\Support\Enums\Width|string|null $maxContentWidth = 'full';

    protected function getHeaderWidgets(): array
    {
        return [
            AssinaturasPendentesWidget::class,
            CobrancasDoDiaWidget::class,
            ConciliacaoRecebimentosPendentesWidget::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return [
            'default' => 1,
            'xl' => 3,
        ];
    }
}
