<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    /* === GEMINI / MATERIAL 3 DESIGN SYSTEM PARA FILAMENT V4 === */
    :root {
        --gem-bg: #ffffff;
        --gem-sidebar: #ffffff;
        --gem-surface: #ffffff;
        --gem-table-bg: #fcfcfc;
        --gem-surface-alt: #f4f4f5;
        --gem-hover: #efefef;
        --gem-active-bg: #d3e3fd;
        --gem-active-text: #041e49;
        --gem-border: #e1e3e1;
        --gem-text: #1f1f1f;
        --gem-muted: #444746;
    }

    .dark {
        --gem-bg: #131314;
        --gem-sidebar: #1e1f20;
        --gem-surface: #1e1f20;
        --gem-table-bg: #1e1f20;
        --gem-surface-alt: #282a2c;
        --gem-hover: #2d2f31;
        --gem-active-bg: #004a77;
        --gem-active-text: #c2e7ff;
        --gem-border: #333537;
        --gem-text: #e3e3e3;
        --gem-muted: #c4c7c5;
    }

    /* 1. Tipografia limpa e números tabulares */
    body.fi-body {
        font-family: 'Plus Jakarta Sans', 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
        color: var(--gem-text);
        background-color: var(--gem-bg) !important;
        -webkit-font-smoothing: antialiased;
    }

    .fi-header-heading {
        letter-spacing: -0.02em;
        font-weight: 600 !important;
        color: var(--gem-text);
    }

    .fi-ta-cell,
    .fi-wi-stats-overview-stat-value {
        font-variant-numeric: tabular-nums;
    }

    /* 2. Sidebar e Topbar estilo Gemini */
    .fi-sidebar {
        background-color: var(--gem-sidebar) !important;
        border-inline-end: 1px solid var(--gem-border) !important;
        box-shadow: none !important;
    }

    .fi-topbar > nav {
        background-color: var(--gem-bg) !important;
        border-bottom: 1px solid var(--gem-border) !important;
        box-shadow: none !important;
    }

    .fi-sidebar-item-button {
        border-radius: 9999px !important;
        padding-inline: 14px !important;
        transition: background-color 140ms ease;
    }

    .fi-sidebar-item-button:hover {
        background-color: var(--gem-hover) !important;
    }

    .fi-sidebar-item-active > .fi-sidebar-item-button {
        background-color: var(--gem-active-bg) !important;
        color: var(--gem-active-text) !important;
        font-weight: 600;
    }

    .fi-sidebar-item-active > .fi-sidebar-item-button svg,
    .fi-sidebar-item-active > .fi-sidebar-item-button span {
        color: var(--gem-active-text) !important;
    }

    /* 3. Cards, Sections, Stats e Containers com cantos suaves */
    .fi-section,
    .fi-ta-ctn,
    .fi-wi-stats-overview-stat {
        background-color: var(--gem-surface) !important;
        border: 1px solid var(--gem-border) !important;
        box-shadow: none !important;
        border-radius: 16px !important;
    }

    .fi-tabs {
        background-color: var(--gem-sidebar) !important;
        border: 1px solid var(--gem-border) !important;
        box-shadow: none !important;
        border-radius: 9999px !important;
        padding: 4px !important;
    }

    .fi-tabs-item {
        border-radius: 9999px !important;
    }

    /* 4. Tabelas limpas (sem mexer em larguras/scroll) */
    .fi-ta-header-ctn,
    .fi-ta-table thead tr {
        background-color: var(--gem-surface-alt) !important;
    }

    .fi-ta-table th {
        color: var(--gem-muted) !important;
        font-weight: 500 !important;
        border-bottom: 1px solid var(--gem-border) !important;
    }

    .fi-ta-table tbody tr {
        border-bottom: 1px solid var(--gem-border) !important;
        transition: background-color 120ms ease;
    }

    .fi-ta-table tbody tr:hover {
        background-color: var(--gem-hover) !important;
    }

    /* 5. Botões, Badges e Inputs arredondados */
    .fi-btn {
        border-radius: 9999px !important;
        box-shadow: none !important;
    }

    .fi-badge {
        border-radius: 9999px !important;
        font-weight: 500 !important;
        box-shadow: none !important;
    }

    .fi-input-wrp {
        border-radius: 12px !important;
        box-shadow: none !important;
    }

    /* Fundo da tabela customizado */
    .fi-ta-ctn,
    .fi-ta-table,
    .fi-ta-table tbody,
    .fi-ta-table tbody tr {
        background-color: var(--gem-table-bg) !important;
    }

    /* Padronizacao de pesos de fonte */
    body.fi-body {
        font-weight: 400;
    }

    .fi-header-heading {
        font-weight: 600 !important;
        letter-spacing: -0.02em;
    }

    .fi-section-header-heading,
    .fi-wi-stats-overview-stat-value {
        font-weight: 600 !important;
    }

    .fi-sidebar-item-label,
    .fi-tabs-item-label,
    .fi-ta-table th,
    .fi-fo-field-wrp-label {
        font-weight: 500 !important;
    }

    .fi-sidebar-item-active .fi-sidebar-item-label,
    .fi-btn-label {
        font-weight: 600 !important;
    }

    .fi-ta-table td {
        font-weight: 400;
    }

    .fi-ta-table td .font-medium {
        font-weight: 500 !important;
    }

    .fi-ta-table td .font-semibold,
    .fi-ta-table td .font-bold {
        font-weight: 600 !important;
    }

    /* Ajuste fino de tamanhos e alinhamento da tabela */
    .fi-ta-table th,
    .fi-ta-table th button,
    .fi-ta-table th span {
        font-size: 0.8125rem !important;
        line-height: 1.25rem !important;
        vertical-align: middle !important;
    }

    .fi-ta-table td {
        font-size: 0.84rem !important;
        line-height: 1.3 !important;
        vertical-align: middle !important;
    }

    .fi-ta-table td .fi-badge,
    .fi-ta-table td .fi-badge span {
        font-size: 0.84rem !important;
        line-height: 1.2 !important;
    }

    .fi-ta-table td .fi-badge {
        padding: 0.25rem 0.65rem !important;
    }

    .fi-ta-text-item-description {
        font-size: 0.75rem !important;
        line-height: 1.2 !important;
    }

    /* Bloco completo da tabela no cinza Gemini */
    .fi-ta-ctn,
    .fi-ta-header-toolbar,
    .fi-ta-content,
    .fi-ta-table,
    .fi-ta-table tbody,
    .fi-ta-table tbody tr,
    .fi-ta-footer {
        background-color: var(--gem-table-bg) !important;
    }

    /* Barra de rolagem discreta */
    * {
        scrollbar-width: thin;
        scrollbar-color: #d4d4d4 transparent;
    }

    .dark * {
        scrollbar-color: #3f4144 transparent;
    }

    ::-webkit-scrollbar {
        width: 8px;
        height: 8px;
    }

    ::-webkit-scrollbar-track {
        background: transparent;
    }

    ::-webkit-scrollbar-thumb {
        background-color: #d4d4d4;
        border-radius: 9999px;
        border: 2px solid transparent;
        background-clip: content-box;
    }

    ::-webkit-scrollbar-thumb:hover {
        background-color: #a3a3a3;
    }

    .dark ::-webkit-scrollbar-thumb {
        background-color: #3f4144;
    }

    .dark ::-webkit-scrollbar-thumb:hover {
        background-color: #5a5d61;
    }

    /* Barra de rolagem da tabela oculta ate hover */
    .fi-ta-content,
    .fi-ta-ctn {
        scrollbar-color: transparent transparent !important;
    }

    .fi-ta-content:hover,
    .fi-ta-ctn:hover {
        scrollbar-color: #c4c4c4 transparent !important;
    }

    .dark .fi-ta-content:hover,
    .dark .fi-ta-ctn:hover {
        scrollbar-color: #3f4144 transparent !important;
    }

    .fi-ta-content::-webkit-scrollbar-thumb,
    .fi-ta-ctn::-webkit-scrollbar-thumb {
        background-color: transparent !important;
    }

    .fi-ta-content:hover::-webkit-scrollbar-thumb,
    .fi-ta-ctn:hover::-webkit-scrollbar-thumb {
        background-color: #c4c4c4 !important;
    }

    .fi-ta-content:hover::-webkit-scrollbar-thumb:hover,
    .fi-ta-ctn:hover::-webkit-scrollbar-thumb:hover {
        background-color: #9e9e9e !important;
    }

    .dark .fi-ta-content:hover::-webkit-scrollbar-thumb,
    .dark .fi-ta-ctn:hover::-webkit-scrollbar-thumb {
        background-color: #3f4144 !important;
    }

    .dark .fi-ta-content:hover::-webkit-scrollbar-thumb:hover,
    .dark .fi-ta-ctn:hover::-webkit-scrollbar-thumb:hover {
        background-color: #5a5d61 !important;
    }

    /* Destaque para caixas de texto (textarea) */
    .fi-input-wrp:has(textarea),
    textarea.fi-fo-textarea,
    .fi-fo-textarea {
        background-color: #f7f7f7 !important;
        border: 1.5px solid #cbd5e1 !important;
        border-radius: 0.75rem !important;
        box-shadow: inset 0 1px 2px rgba(0, 0, 0, 0.04) !important;
        transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
    }

    .fi-input-wrp:has(textarea) textarea {
        background-color: transparent !important;
        border: none !important;
        box-shadow: none !important;
        padding: 0.75rem 1rem !important;
    }

    .fi-input-wrp:has(textarea):focus-within,
    textarea.fi-fo-textarea:focus {
        background-color: #ffffff !important;
        border-color: #3b82f6 !important;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15) !important;
    }

    .dark .fi-input-wrp:has(textarea),
    .dark textarea.fi-fo-textarea,
    .dark .fi-fo-textarea {
        background-color: #1e1f20 !important;
        border-color: #3f4144 !important;
    }

    .dark .fi-input-wrp:has(textarea):focus-within,
    .dark textarea.fi-fo-textarea:focus {
        background-color: #242628 !important;
        border-color: #60a5fa !important;
        box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2) !important;
    }

    /* Contraste nos campos de formulario */
    .fi-input-wrp {
        background-color: #f8f8f8 !important;
        border: 1px solid #d4d4d8 !important;
        box-shadow: none !important;
    }

    .fi-input-wrp:focus-within {
        background-color: #ffffff !important;
        border-color: #3b82f6 !important;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12) !important;
    }

    .dark .fi-input-wrp {
        background-color: #1e1f20 !important;
        border-color: #3f4144 !important;
    }

    .dark .fi-input-wrp:focus-within {
        background-color: #242628 !important;
        border-color: #60a5fa !important;
        box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.18) !important;
    }

    /* Linhas horizontais discretas nas tabelas */
    .fi-ta-table thead th {
        border-bottom: 1px solid #e4e4e7 !important;
    }

    .fi-ta-table tbody td {
        border-bottom: 1px solid #ededed !important;
    }

    .fi-ta-table tbody tr:last-child td {
        border-bottom: none !important;
    }

    .dark .fi-ta-table thead th {
        border-bottom: 1px solid #323437 !important;
    }

    .dark .fi-ta-table tbody td {
        border-bottom: 1px solid #262729 !important;
    }

    /* Fonte mais escura nas tabelas */
    .fi-ta-table tbody td,
    .fi-ta-table .fi-ta-text-item-label {
        color: #18181b !important;
    }

    .fi-ta-table thead th,
    .fi-ta-table .fi-ta-header-cell-label {
        color: #3f3f46 !important;
    }

    .dark .fi-ta-table tbody td,
    .dark .fi-ta-table .fi-ta-text-item-label {
        color: #f4f4f5 !important;
    }

    .dark .fi-ta-table thead th,
    .dark .fi-ta-table .fi-ta-header-cell-label {
        color: #d4d4d8 !important;
    }

    /* Remove negrito das celulas de texto da tabela */
    .fi-ta-table tbody .fi-ta-text-item,
    .fi-ta-table tbody .fi-ta-text-item-label {
        font-weight: 500 !important;
    }

    /* Destaque nas badges das tabelas */
    .fi-ta-table .fi-badge {
        font-weight: 600 !important;
        padding-inline: 0.55rem !important;
        padding-block: 0.18rem !important;
        background-color: color-mix(in srgb, currentColor 12%, transparent) !important;
        border: none !important;
        box-shadow: none !important;
    }

    .dark .fi-ta-table .fi-badge {
        background-color: color-mix(in srgb, currentColor 18%, transparent) !important;
    }

    /* Valores negativos em vermelho nas tabelas */
    .fi-ta-table .valor-negativo,
    .fi-ta-table .valor-negativo .fi-ta-text-item-label {
        color: #dc2626 !important;
    }

    .dark .fi-ta-table .valor-negativo,
    .dark .fi-ta-table .valor-negativo .fi-ta-text-item-label {
        color: #f87171 !important;
    }

    /* Destaque na aba/item ativo das barras de filtro/contas */
    .fi-ta-tabs .fi-tabs-item[aria-selected="true"],
    .fi-ta-tabs .fi-ta-tab-active,
    .fi-tabs .fi-tabs-item[aria-selected="true"],
    [role="tablist"] [role="tab"][aria-selected="true"] {
        background-color: #1e293b !important;
        color: #ffffff !important;
        font-weight: 600 !important;
        border-radius: 0.5rem !important;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.14) !important;
    }

    .fi-ta-tabs .fi-tabs-item[aria-selected="true"] span,
    .fi-ta-tabs .fi-ta-tabs-item-badge,
    [role="tablist"] [role="tab"][aria-selected="true"] span {
        color: inherit !important;
    }

    .fi-ta-tabs .fi-tabs-item[aria-selected="true"] .fi-badge {
        background-color: rgba(255, 255, 255, 0.16) !important;
        color: #ffffff !important;
    }

    .dark .fi-ta-tabs .fi-tabs-item[aria-selected="true"],
    .dark [role="tablist"] [role="tab"][aria-selected="true"] {
        background-color: #f8fafc !important;
        color: #0f172a !important;
    }

    .dark .fi-ta-tabs .fi-tabs-item[aria-selected="true"] .fi-badge {
        background-color: rgba(15, 23, 42, 0.12) !important;
        color: #0f172a !important;
    }

    /* Destaque forte no item ativo de .fi-tabs */
    .fi-tabs .fi-tabs-item.fi-active,
    .fi-tabs .fi-tabs-item[aria-selected="true"],
    .fi-tabs .fi-tabs-item[data-active],
    .fi-tabs .fi-tabs-item.fi-active > button,
    .fi-tabs .fi-tabs-item.fi-active > a {
        background-color: #0f172a !important;
        color: #ffffff !important;
        font-weight: 600 !important;
        border-radius: 0.5rem !important;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.2) !important;
    }

    .fi-tabs .fi-tabs-item.fi-active *,
    .fi-tabs .fi-tabs-item[aria-selected="true"] *,
    .fi-tabs .fi-tabs-item[data-active] * {
        color: #ffffff !important;
    }

    .fi-tabs .fi-tabs-item.fi-active .fi-badge,
    .fi-tabs .fi-tabs-item[aria-selected="true"] .fi-badge,
    .fi-tabs .fi-tabs-item[data-active] .fi-badge {
        background-color: rgba(255, 255, 255, 0.18) !important;
        color: #ffffff !important;
    }

    .dark .fi-tabs .fi-tabs-item.fi-active,
    .dark .fi-tabs .fi-tabs-item[aria-selected="true"],
    .dark .fi-tabs .fi-tabs-item[data-active] {
        background-color: #f8fafc !important;
        color: #0f172a !important;
    }

    .dark .fi-tabs .fi-tabs-item.fi-active *,
    .dark .fi-tabs .fi-tabs-item[aria-selected="true"] *,
    .dark .fi-tabs .fi-tabs-item[data-active] * {
        color: #0f172a !important;
    }

    /* Sidebar abre ao passar o mouse no desktop */
    @media (min-width: 1024px) {
        .fi-sidebar:not(:hover) {
            width: 3.75rem !important;
            min-width: 3.75rem !important;
            max-width: 3.75rem !important;
            overflow: hidden !important;
            transition: width 0.18s ease, min-width 0.18s ease !important;
        }

        .fi-sidebar:hover {
            width: 17rem !important;
            min-width: 17rem !important;
            max-width: 17rem !important;
            z-index: 40 !important;
            transition: width 0.18s ease, min-width 0.18s ease !important;
        }

        .fi-sidebar:not(:hover) .fi-sidebar-item-label,
        .fi-sidebar:not(:hover) .fi-sidebar-group-label,
        .fi-sidebar:not(:hover) .fi-brand span {
            opacity: 0 !important;
            width: 0 !important;
            overflow: hidden !important;
            white-space: nowrap !important;
            transition: opacity 0.12s ease !important;
        }

        .fi-sidebar:hover .fi-sidebar-item-label,
        .fi-sidebar:hover .fi-sidebar-group-label,
        .fi-sidebar:hover .fi-brand span {
            opacity: 1 !important;
            width: auto !important;
            transition: opacity 0.16s ease 0.04s !important;
        }
    }

    /* Oculta badge/numero na sidebar recolhida e exibe ao passar o mouse */
    @media (min-width: 1024px) {
        .fi-sidebar:not(:hover) .fi-sidebar-item-badge,
        .fi-sidebar:not(:hover) .fi-sidebar-item-button .fi-badge {
            display: none !important;
        }

        .fi-sidebar:hover .fi-sidebar-item-badge,
        .fi-sidebar:hover .fi-sidebar-item-button .fi-badge {
            display: inline-flex !important;
        }
    }

    /* Remove/oculta badge na sidebar recolhida no desktop */
    @media (min-width: 1024px) {
        .fi-sidebar:not(:hover) .fi-sidebar-item-badge,
        .fi-sidebar:not(:hover) .fi-sidebar-item-button .fi-badge,
        .fi-sidebar:not(:hover) a .fi-badge,
        .fi-sidebar:not(:hover) button .fi-badge {
            display: none !important;
            visibility: hidden !important;
            width: 0 !important;
            height: 0 !important;
            overflow: hidden !important;
        }
    }

    /* Oculta cabecalho/seta dos grupos e scrollbar na sidebar recolhida */
    @media (min-width: 1024px) {
        .fi-sidebar:not(:hover) .fi-sidebar-nav {
            scrollbar-width: none !important;
            -ms-overflow-style: none !important;
        }

        .fi-sidebar:not(:hover) .fi-sidebar-nav::-webkit-scrollbar {
            display: none !important;
            width: 0 !important;
            height: 0 !important;
        }

        .fi-sidebar:not(:hover) .fi-sidebar-group-button,
        .fi-sidebar:not(:hover) .fi-sidebar-group-btn,
        .fi-sidebar:not(:hover) .fi-sidebar-group > div:first-child,
        .fi-sidebar:not(:hover) .fi-sidebar-group > button:first-child {
            display: none !important;
        }

        .fi-sidebar:not(:hover) .fi-sidebar-group {
            row-gap: 0 !important;
        }

        .fi-sidebar:hover .fi-sidebar-group-button,
        .fi-sidebar:hover .fi-sidebar-group-btn,
        .fi-sidebar:hover .fi-sidebar-group > div:first-child,
        .fi-sidebar:hover .fi-sidebar-group > button:first-child {
            display: flex !important;
            justify-content: flex-start !important;
        }
    }
</style>
