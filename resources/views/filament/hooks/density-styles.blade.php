<script>
(function () {
    var valid = ['100', '75', '67', '60', '57'];
    var apply = function (val) {
        var scale = valid.indexOf(String(val)) !== -1 ? String(val) : '75';
        document.documentElement.setAttribute('data-erp-scale', scale);
        return scale;
    };
    window.erpSetScale = function (val) {
        var scale = apply(val);
        try { localStorage.setItem('erp_ui_scale', scale); } catch (e) {}
        window.dispatchEvent(new CustomEvent('erp-scale-changed', { detail: scale }));
    };
    try {
        apply(localStorage.getItem('erp_ui_scale') || '75');
    } catch (e) {
        apply('75');
    }
    document.addEventListener('livewire:navigated', function () {
        try { apply(localStorage.getItem('erp_ui_scale') || '75'); } catch (e) {}
    });
})();
</script>
<style>
    html[data-erp-scale="100"] { font-size: 16px; }
    html[data-erp-scale="75"]  { font-size: 12px; }
    html[data-erp-scale="67"]  { font-size: 10.75px; }
    html[data-erp-scale="60"]  { font-size: 9.6px; }
    html[data-erp-scale="57"]  { font-size: 9.12px; }

    /* Mantem leitura confortavel no celular */
    @media (max-width: 640px) {
        html[data-erp-scale] { font-size: 15px !important; }
        .erp-scale-dd { display: none !important; }
    }

    /* Tela cheia e menos desperdicio lateral */
    .fi-main {
        max-width: 100% !important;
    }
    @media (min-width: 1024px) {
        .fi-main {
            padding-inline: 1rem !important;
        }
        .fi-page-content {
            gap: 1rem !important;
        }
    }

    /* Tabelas compactas estilo ERP */
    .fi-ta-header-cell {
        padding: 0.45rem 0.55rem !important;
        white-space: nowrap;
    }
    .fi-ta-cell:not(.fi-ta-selection-cell) {
        padding-inline: 0.35rem !important;
    }
    .fi-ta-text,
    .fi-ta-col-wrp > div {
        padding-block: 0.32rem !important;
        padding-inline: 0.35rem !important;
    }
    .fi-ta-actions-cell {
        padding-inline: 0.45rem !important;
        white-space: nowrap;
    }
    .fi-ta-header-toolbar,
    .fi-ta-filters-above-content-ctn {
        padding-block: 0.5rem !important;
        padding-inline: 0.75rem !important;
    }

    /* Dropdown no topo com medidas fixas em px */
    .erp-scale-dd {
        position: relative;
        display: inline-flex;
        align-items: center;
        margin-inline: 6px;
    }
    .erp-scale-trigger {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 32px;
        padding: 0 10px;
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #0f172a;
        font-size: 12px !important;
        line-height: 1 !important;
        font-weight: 600;
        cursor: pointer;
        white-space: nowrap;
        transition: background 0.12s ease, border-color 0.12s ease;
    }
    .erp-scale-trigger:hover {
        background: #f8fafc;
        border-color: #94a3b8;
    }
    .dark .erp-scale-trigger {
        background: #18181b;
        border-color: #3f3f46;
        color: #f4f4f5;
    }
    .dark .erp-scale-trigger:hover {
        background: #27272a;
        border-color: #52525b;
    }
    .erp-scale-menu {
        position: absolute;
        top: calc(100% + 6px);
        right: 0;
        min-width: 158px;
        padding: 4px;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        box-shadow: 0 10px 25px rgba(15, 23, 42, 0.14);
        z-index: 60;
    }
    .dark .erp-scale-menu {
        background: #18181b;
        border-color: #3f3f46;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.45);
    }
    .erp-scale-item {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 7px 10px;
        border: none;
        border-radius: 6px;
        background: transparent;
        color: #0f172a;
        font-size: 12px !important;
        line-height: 1.2 !important;
        font-weight: 500;
        cursor: pointer;
        text-align: left;
    }
    .erp-scale-item:hover {
        background: #f1f5f9;
    }
    .dark .erp-scale-item {
        color: #f4f4f5;
    }
    .dark .erp-scale-item:hover {
        background: #27272a;
    }
    .erp-scale-item.is-active {
        background: rgba(37, 99, 235, 0.12);
        color: #2563eb;
        font-weight: 700;
    }
    .dark .erp-scale-item.is-active {
        background: rgba(96, 165, 250, 0.16);
        color: #60a5fa;
    }
    .erp-scale-hint {
        font-size: 11px !important;
        opacity: 0.65;
        font-weight: 400;
    }
</style>
