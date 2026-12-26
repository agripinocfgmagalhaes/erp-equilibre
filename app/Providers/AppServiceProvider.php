<?php
namespace App\Providers;

use Livewire\Livewire;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Observers\ContaPagarObserver;
use App\Observers\ContaReceberObserver;
class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}
    public function boot(): void
    {

        Livewire::listen('render', function ($component) {
            if (! auth()->check() || ! property_exists($component, 'tableColumns') || empty($component->tableColumns)) {
                return;
            }

            $user = auth()->user();
            $key = get_class($component);
            $sessionFlag = 'erp_table_cols_loaded_' . md5($key);
            $prefs = is_array($user->table_column_preferences) ? $user->table_column_preferences : [];

            $extractState = function (array $items) use (&$extractState): array {
                $map = [];
                foreach ($items as $item) {
                    if (isset($item['name']) && array_key_exists('isToggled', $item)) {
                        $map[$item['name']] = (bool) $item['isToggled'];
                    }
                    if (! empty($item['columns']) && is_array($item['columns'])) {
                        $map = array_merge($map, $extractState($item['columns']));
                    }
                }
                return $map;
            };

            $applyState = function (array $items, array $saved) use (&$applyState): array {
                foreach ($items as &$item) {
                    if (isset($item['name']) && array_key_exists($item['name'], $saved) && ! empty($item['isToggleable'])) {
                        $item['isToggled'] = (bool) $saved[$item['name']];
                    }
                    if (! empty($item['columns']) && is_array($item['columns'])) {
                        $item['columns'] = $applyState($item['columns'], $saved);
                    }
                }
                return $items;
            };

            if (! session()->has($sessionFlag)) {
                session()->put($sessionFlag, true);
                if (! empty($prefs[$key]) && is_array($prefs[$key])) {
                    $component->tableColumns = $applyState($component->tableColumns, $prefs[$key]);
                }
                return;
            }

            $currentState = $extractState($component->tableColumns);
            if (($prefs[$key] ?? null) !== $currentState) {
                $prefs[$key] = $currentState;
                $user->forceFill(['table_column_preferences' => $prefs])->saveQuietly();
            }
        });

        \Filament\Tables\Columns\Column::configureUsing(
            fn (\Filament\Tables\Columns\Column $column) => $column->toggleable()
        );
        ContaPagar::observe(ContaPagarObserver::class);
        ContaReceber::observe(ContaReceberObserver::class);

        RateLimiter::for('portal', fn () => Limit::perMinute(10));
        RateLimiter::for('template', fn () => Limit::perMinute(30));
    }
}
