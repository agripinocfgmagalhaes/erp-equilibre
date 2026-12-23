<div
    class="erp-scale-dd"
    x-data="{
        open: false,
        scale: document.documentElement.getAttribute('data-erp-scale') || '75',
        escolher(v) {
            this.scale = v;
            this.open = false;
            if (window.erpSetScale) window.erpSetScale(v);
        }
    }"
    x-on:erp-scale-changed.window="scale = $event.detail"
    @click.outside="open = false"
    @keydown.escape.window="open = false"
>
    <button
        type="button"
        class="erp-scale-trigger"
        title="Escala da interface (salva neste navegador)"
        @click="open = !open"
        :aria-expanded="open.toString()"
    >
        <span x-text="scale + '%'"></span>
        <svg width="12" height="12" viewBox="0 0 20 20" fill="currentColor" style="opacity:.7">
            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/>
        </svg>
    </button>

    <div class="erp-scale-menu" x-show="open" x-cloak>
        @foreach([
            '100' => 'Padrão',
            '75'  => 'Compacto',
            '67'  => 'Mais compacto',
            '60'  => 'Tela cheia',
            '57'  => 'Ultra compacto',
        ] as $pct => $rotulo)
            <button
                type="button"
                class="erp-scale-item"
                :class="scale === '{{ $pct }}' && 'is-active'"
                @click="escolher('{{ $pct }}')"
            >
                <span>{{ $pct }}%</span>
                <span class="erp-scale-hint">{{ $rotulo }}</span>
            </button>
        @endforeach
    </div>
</div>
