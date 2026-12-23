<style>
    /* === NOTION DESIGN SYSTEM PARA FILAMENT V4 === */
    :root {
        --notion-bg: #ffffff;
        --notion-sidebar: #fbfbfa;
        --notion-surface: #ffffff;
        --notion-hover: rgba(55, 53, 47, 0.045);
        --notion-border: rgba(55, 53, 47, 0.09);
        --notion-text: #37352f;
        --notion-muted: #787774;
    }

    .dark {
        --notion-bg: #191919;
        --notion-sidebar: #202020;
        --notion-surface: #202020;
        --notion-hover: rgba(255, 255, 255, 0.045);
        --notion-border: rgba(255, 255, 255, 0.08);
        --notion-text: #d4d4d4;
        --notion-muted: #9b9a97;
    }

    /* 1. Tipografia limpa e editorial */
    body.fi-body {
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
        color: var(--notion-text);
        background-color: var(--notion-bg) !important;
        -webkit-font-smoothing: antialiased;
    }

    .fi-header-heading {
        letter-spacing: -0.025em;
        font-weight: 700 !important;
        color: var(--notion-text);
    }

    .fi-ta-cell,
    .fi-wi-stats-overview-stat-value {
        font-variant-numeric: tabular-nums;
    }

    /* 2. Sidebar e Topbar com baixo ruído */
    .fi-sidebar {
        background-color: var(--notion-sidebar) !important;
        border-inline-end: 1px solid var(--notion-border) !important;
        box-shadow: none !important;
    }

    .fi-topbar > nav {
        background-color: var(--notion-bg) !important;
        border-bottom: 1px solid var(--notion-border) !important;
        box-shadow: none !important;
    }

    .fi-sidebar-item-button {
        border-radius: 6px !important;
        transition: background-color 120ms ease;
    }

    .fi-sidebar-item-button:hover {
        background-color: var(--notion-hover) !important;
    }

    .fi-sidebar-item-active > .fi-sidebar-item-button {
        background-color: var(--notion-hover) !important;
        font-weight: 600;
    }

    /* 3. Cards, Sections, Tabs e Container da Tabela (flat + borda sutil) */
    .fi-section,
    .fi-ta-ctn,
    .fi-wi-stats-overview-stat,
    .fi-tabs {
        background-color: var(--notion-surface) !important;
        border: 1px solid var(--notion-border) !important;
        box-shadow: none !important;
        border-radius: 8px !important;
    }

    /* 4. Tabelas: divisórias sutis e hover discreto (sem mexer em larguras/scroll) */
    .fi-ta-header-ctn,
    .fi-ta-table thead tr {
        background-color: var(--notion-sidebar) !important;
    }

    .fi-ta-table th {
        color: var(--notion-muted) !important;
        font-weight: 500 !important;
        border-bottom: 1px solid var(--notion-border) !important;
    }

    .fi-ta-table tbody tr {
        border-bottom: 1px solid var(--notion-border) !important;
        transition: background-color 100ms ease;
    }

    .fi-ta-table tbody tr:hover {
        background-color: var(--notion-hover) !important;
    }

    /* 5. Badges com estética pastel/suave estilo Notion */
    .fi-badge {
        border-radius: 4px !important;
        font-weight: 500 !important;
        box-shadow: none !important;
        border: 1px solid transparent;
    }

    /* 6. Inputs e botões mais discretos */
    .fi-input-wrp {
        box-shadow: none !important;
        border-radius: 6px !important;
    }

    .fi-btn {
        box-shadow: none !important;
        border-radius: 6px !important;
    }
</style>
