<x-filament-panels::page>
    <style>
        .erp-fav-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
            gap: 0.75rem;
        }
        .erp-fav-card {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.875rem 1rem;
            border-radius: 0.75rem;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            text-decoration: none;
            color: #0f172a;
            text-align: left;
            cursor: pointer;
            width: 100%;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
        }
        .erp-fav-card:hover {
            border-color: #475569;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
            transform: translateY(-1px);
        }
        .dark .erp-fav-card {
            background: #18181b;
            border-color: #27272a;
            color: #f8fafc;
        }
        .dark .erp-fav-card:hover {
            border-color: #64748b;
        }
        .erp-fav-card-alert {
            border-color: #fca5a5;
            background: #fef2f2;
        }
        .erp-fav-card-alert:hover {
            border-color: #dc2626;
        }
        .dark .erp-fav-card-alert {
            background: rgba(127, 29, 29, 0.25);
            border-color: #991b1b;
        }
        .erp-fav-card-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 2.25rem;
            height: 2.25rem;
            border-radius: 0.5rem;
            background: #f1f5f9;
            color: #475569;
            flex-shrink: 0;
        }
        .dark .erp-fav-card-icon {
            background: #27272a;
            color: #cbd5e1;
        }
        .erp-fav-card-alert .erp-fav-card-icon {
            background: #fee2e2;
            color: #dc2626;
        }
        .dark .erp-fav-card-alert .erp-fav-card-icon {
            background: rgba(220, 38, 38, 0.25);
            color: #fca5a5;
        }
        .erp-fav-card-title {
            font-size: 0.875rem;
            font-weight: 600;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .erp-fav-card-group {
            font-size: 0.75rem;
            color: #64748b;
            margin-top: 0.125rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .erp-fav-card-alert .erp-fav-card-group {
            color: #b91c1c;
            font-weight: 500;
        }
        .dark .erp-fav-card-alert .erp-fav-card-group {
            color: #fca5a5;
        }
        .erp-fav-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.5rem;
            height: 1.5rem;
            padding: 0 0.4rem;
            border-radius: 9999px;
            background: #dc2626;
            color: #ffffff;
            font-size: 0.75rem;
            font-weight: 700;
            flex-shrink: 0;
        }
        .erp-fav-empty {
            margin-top: 0.75rem;
            padding: 1.5rem;
            border-radius: 0.75rem;
            border: 1px dashed #cbd5e1;
            background: #f8fafc;
            color: #475569;
            font-size: 0.875rem;
            text-align: center;
        }
        .dark .erp-fav-empty {
            background: #18181b;
            border-color: #3f3f46;
            color: #a1a1aa;
        }
    </style>

    @php($atalhos = $this->getAtalhosFavoritos())
    @php($naoLidas = $this->getNotificacoesNaoLidasCount())

    <div class="erp-fav-grid">
        <button
            type="button"
            x-data
            x-on:click="$dispatch('open-modal', { id: 'database-notifications' })"
            class="erp-fav-card {{ $naoLidas > 0 ? 'erp-fav-card-alert' : '' }}"
        >
            <div class="erp-fav-card-icon">
                <x-filament::icon
                    :icon="$naoLidas > 0 ? 'heroicon-o-bell-alert' : 'heroicon-o-bell'"
                    class="h-5 w-5"
                />
            </div>
            <div style="min-width:0;flex:1;">
                <div class="erp-fav-card-title">Notificações</div>
                <div class="erp-fav-card-group">
                    {{ $naoLidas > 0 ? ($naoLidas === 1 ? '1 alerta pendente' : "{$naoLidas} alertas pendentes") : 'Nenhuma pendente' }}
                </div>
            </div>
            @if ($naoLidas > 0)
                <span class="erp-fav-badge">{{ $naoLidas }}</span>
            @endif
        </button>

        @foreach ($atalhos as $item)
            <a href="{{ $item['url'] }}" class="erp-fav-card">
                <div class="erp-fav-card-icon">
                    @if (! empty($item['icon']))
                        <x-filament::icon :icon="$item['icon']" class="h-5 w-5" />
                    @else
                        <span style="color:#f59e0b;font-size:1.1rem;">★</span>
                    @endif
                </div>
                <div style="min-width:0;flex:1;">
                    <div class="erp-fav-card-title">{{ $item['label'] }}</div>
                    @if (! empty($item['group']))
                        <div class="erp-fav-card-group">{{ $item['group'] }}</div>
                    @endif
                </div>
            </a>
        @endforeach
    </div>

    @if (! $this->temAlgumFavorito())
        <div class="erp-fav-empty">
            Nenhum favorito selecionado ainda. Passe o mouse sobre qualquer tela no menu lateral e clique na estrela <strong>★</strong> para fixar aqui.
        </div>
    @endif
</x-filament-panels::page>
