<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    /* === GEMINI / MATERIAL 3 DESIGN SYSTEM PARA FILAMENT V4 === */
    :root {
        --gem-bg: #f0f4f9;
        --gem-sidebar: #ffffff;
        --gem-surface: #ffffff;
        --gem-table-bg: #f9f9f9;
        --gem-surface-alt: #f8fafd;
        --gem-hover: #e8eef6;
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
        font-weight: 400 !important;
    }

    .fi-ta-table td .font-semibold,
    .fi-ta-table td .font-bold {
        font-weight: 600 !important;
    }
</style>
