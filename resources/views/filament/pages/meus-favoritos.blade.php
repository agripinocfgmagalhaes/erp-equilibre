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
        .erp-fav-empty {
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

    @if (count($atalhos) > 0)
        <div class="erp-fav-grid">
            @foreach ($atalhos as $item)
                <a href="{{ $item['url'] }}" class="erp-fav-card">
                    <div class="erp-fav-card-icon">
                        @if (! empty($item['icon']))
                            <x-filament::icon :icon="$item['icon']" class="h-5 w-5" />
                        @elseif (! $this->temAlgumFavorito())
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
    @elseif (! $this->temAlgumFavorito())
        <div class="erp-fav-empty">
            Nenhum favorito selecionado ainda. Passe o mouse sobre qualquer tela no menu lateral e clique na estrela <strong>★</strong> para fixar aqui.
        </div>
    @endif
</x-filament-panels::page>
