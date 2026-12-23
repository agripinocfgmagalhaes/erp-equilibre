<script>
(function () {
    var clamp = function (val) {
        var n = parseFloat(String(val).replace(',', '.'));
        if (isNaN(n)) return 100;
        return Math.min(150, Math.max(40, Math.round(n)));
    };
    var apply = function (val) {
        var scale = clamp(val);
        document.documentElement.setAttribute('data-erp-scale', String(scale));
        document.documentElement.style.fontSize = ((scale / 100) * 16).toFixed(2) + 'px';
        return scale;
    };
    window.erpSetScale = function (val) {
        var scale = apply(val);
        try { localStorage.setItem('erp_ui_scale', String(scale)); } catch (e) {}
        window.dispatchEvent(new CustomEvent('erp-scale-changed', { detail: scale }));
        return scale;
    };
    try { apply(localStorage.getItem('erp_ui_scale') || 100); } catch (e) { apply(100); }
    document.addEventListener('livewire:navigated', function () {
        try { apply(localStorage.getItem('erp_ui_scale') || 100); } catch (e) {}
    });
})();
</script>
<style>
    @media (max-width: 640px) {
        html[data-erp-scale] { font-size: 16px !important; }
        .erp-scale-box { display: none !important; }
    }

    .erp-scale-box {
        display: inline-flex;
        align-items: center;
        height: 32px;
        padding: 0 8px;
        margin-inline: 6px;
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #0f172a;
        gap: 2px;
    }
    .erp-scale-box:focus-within {
        border-color: #3b82f6;
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
    }
    .dark .erp-scale-box {
        background: #18181b;
        border-color: #3f3f46;
        color: #f4f4f5;
    }
    .erp-scale-input {
        width: 34px;
        border: none !important;
        outline: none !important;
        box-shadow: none !important;
        background: transparent !important;
        color: inherit;
        font-size: 12px !important;
        line-height: 1 !important;
        font-weight: 600;
        text-align: right;
        padding: 0 !important;
        -moz-appearance: textfield;
    }
    .erp-scale-input::-webkit-outer-spin-button,
    .erp-scale-input::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    .erp-scale-pct {
        font-size: 12px !important;
        line-height: 1 !important;
        font-weight: 600;
        opacity: 0.65;
        user-select: none;
    }

    /* Alinha abas de listagem na linha do cabecalho */
    @media (min-width: 1280px) {
        .fi-resource-list-records-page .fi-tabs:not(.fi-modal .fi-tabs):not(form .fi-tabs) {
            margin-top: -3.35rem;
            margin-bottom: 0.25rem;
            position: relative;
            z-index: 10;
            width: fit-content;
            margin-inline: auto;
        }
    }
</style>
