<div
    class="erp-scale-box"
    title="Zoom da interface (40% a 150% — digite e aperte Enter)"
    x-data="{
        scale: Number(document.documentElement.getAttribute('data-erp-scale')) || 100,
        aplicar() {
            if (window.erpSetScale) {
                this.scale = window.erpSetScale(this.scale);
            }
        }
    }"
    x-on:erp-scale-changed.window="scale = $event.detail"
>
    <input
        type="number"
        min="40"
        max="150"
        step="1"
        class="erp-scale-input"
        x-model="scale"
        @focus="$el.select()"
        @keydown.enter.prevent="aplicar(); $el.blur()"
        @blur="aplicar()"
        aria-label="Zoom da interface em porcentagem"
    >
    <span class="erp-scale-pct">%</span>
</div>
