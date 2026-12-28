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

    /* Destaque aba ativa nas barras de abas */
    .fi-tabs .fi-tabs-item.fi-active,
    .fi-tabs .fi-tabs-item[aria-selected="true"],
    .fi-tabs .fi-tabs-item[data-active] {
        background-color: #475569 !important;
        color: #ffffff !important;
        border-radius: 9999px !important;
    }

    .fi-tabs .fi-tabs-item.fi-active *,
    .fi-tabs .fi-tabs-item[aria-selected="true"] *,
    .fi-tabs .fi-tabs-item[data-active] * {
        color: #ffffff !important;
    }

    .fi-tabs .fi-tabs-item.fi-active .fi-badge,
    .fi-tabs .fi-tabs-item[aria-selected="true"] .fi-badge,
    .fi-tabs .fi-tabs-item[data-active] .fi-badge {
        background-color: rgba(255, 255, 255, 0.2) !important;
        color: #ffffff !important;
    }

    /* Acoes em lote a direita na toolbar da tabela */
    .fi-ta-header-toolbar {
        justify-content: flex-end !important;
    }

    .fi-ta-header-toolbar > .fi-ta-actions {
        order: 99 !important;
        margin-inline-start: 0.5rem !important;
        position: relative !important;
        z-index: 30 !important;
    }
</style>


<script>
    /* Sidebar hover nativo Filament */
    (function () {
        let closeTimer = null;

        function bindSidebarHover() {
            const sidebar = document.querySelector('.fi-sidebar');
            if (!sidebar || sidebar.dataset.hoverBound === '1') return;
            sidebar.dataset.hoverBound = '1';

            sidebar.addEventListener('mouseenter', () => {
                if (window.innerWidth < 1024 || !window.Alpine?.store('sidebar')) return;
                clearTimeout(closeTimer);
                window.Alpine.store('sidebar').open();
            });

            sidebar.addEventListener('mouseleave', () => {
                if (window.innerWidth < 1024 || !window.Alpine?.store('sidebar')) return;
                closeTimer = setTimeout(() => {
                    window.Alpine.store('sidebar').close();
                }, 150);
            });
        }

        document.addEventListener('DOMContentLoaded', bindSidebarHover);
        document.addEventListener('livewire:navigated', bindSidebarHover);
    })();
</script>

<style>
    /* Favoritos na sidebar estilo Notion */
    .fi-sidebar-item {
        position: relative !important;
    }

    .fi-sidebar-item .erp-fav-star {
        position: absolute;
        right: 0.45rem;
        top: 50%;
        transform: translateY(-50%);
        z-index: 10;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.5rem;
        height: 1.5rem;
        border: 0;
        background: transparent;
        border-radius: 0.375rem;
        color: #94a3b8;
        cursor: pointer;
        opacity: 0;
        transition: opacity 0.15s ease, color 0.15s ease, background-color 0.15s ease;
        padding: 0;
        line-height: 1;
        font-size: 0.9rem;
    }

    .fi-sidebar-item:hover .erp-fav-star,
    .fi-sidebar-item .erp-fav-star.is-fav {
        opacity: 1;
    }

    .fi-sidebar-item .erp-fav-star:hover {
        background-color: rgba(148, 163, 184, 0.18);
        color: #f59e0b;
    }

    .fi-sidebar-item .erp-fav-star.is-fav {
        color: #f59e0b;
    }

    .fi-sidebar-open .fi-sidebar-item-btn {
        padding-right: 2rem !important;
    }

    .erp-fav-group {
        padding-bottom: 0.5rem;
        margin-bottom: 0.5rem;
        border-bottom: 1px solid rgba(148, 163, 184, 0.22);
    }

    .erp-fav-group-label {
        display: flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.25rem 0.75rem 0.35rem;
        font-size: 0.72rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
    }

    @media (min-width: 1024px) {
        .fi-sidebar:not(.fi-sidebar-open) .erp-fav-star,
        .fi-sidebar:not(.fi-sidebar-open) .erp-fav-group-label {
            display: none !important;
        }
    }
</style>

@auth
<script>
    (function () {
        if (!Array.isArray(window.__erpMenuFavorites)) {
            window.__erpMenuFavorites = @json(auth()->user()->menu_favorites ?? []);
        }

        const SAVE_URL = @json(route('erp.menu-favorites.save'));
        const CSRF_TOKEN = @json(csrf_token());

        function normalizePath(href) {
            try {
                const u = new URL(href, window.location.origin);
                return u.pathname.replace(/\/+$/, '') || '/';
            } catch (e) {
                return '';
            }
        }

        function saveFavorites(list) {
            fetch(SAVE_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                },
                body: JSON.stringify({ favorites: list }),
            }).catch(() => {});
        }

        function toggleFavorite(path) {
            const idx = window.__erpMenuFavorites.indexOf(path);
            if (idx >= 0) {
                window.__erpMenuFavorites.splice(idx, 1);
            } else {
                window.__erpMenuFavorites.push(path);
            }
            saveFavorites(window.__erpMenuFavorites);
            renderSidebarFavorites();
        }

        function createStarButton(path, isFav) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'erp-fav-star' + (isFav ? ' is-fav' : '');
            btn.title = isFav ? 'Remover dos favoritos' : 'Fixar nos favoritos';
            btn.setAttribute('aria-label', btn.title);
            btn.textContent = isFav ? '★' : '☆';
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                toggleFavorite(path);
            });
            return btn;
        }

        function renderSidebarFavorites() {
            const navGroups = document.querySelector('.fi-sidebar-nav-groups');
            if (!navGroups) return;

            // Remove grupo antigo de favoritos para reconstruir limpo
            const oldGroup = navGroups.querySelector('[data-erp-fav-group="1"]');
            if (oldGroup) oldGroup.remove();

            const itemMap = new Map();
            const originalItems = navGroups.querySelectorAll('.fi-sidebar-item');

            originalItems.forEach((item) => {
                const link = item.querySelector('a.fi-sidebar-item-btn');
                if (!link) return;

                const path = normalizePath(link.getAttribute('href') || link.href);
                if (!path) return;

                if (!itemMap.has(path)) {
                    itemMap.set(path, item);
                }

                const isFav = window.__erpMenuFavorites.includes(path);
                const existingStar = item.querySelector(':scope > .erp-fav-star');
                if (existingStar) existingStar.remove();

                item.appendChild(createStarButton(path, isFav));
            });

            // Monta o grupo Favoritos no topo se houver itens validos
            const validFavs = window.__erpMenuFavorites.filter((p) => itemMap.has(p));
            if (validFavs.length === 0) return;

            const groupLi = document.createElement('li');
            groupLi.className = 'fi-sidebar-group erp-fav-group';
            groupLi.dataset.erpFavGroup = '1';

            const labelDiv = document.createElement('div');
            labelDiv.className = 'erp-fav-group-label';
            labelDiv.innerHTML = '<span style="color:#f59e0b;">★</span><span>Favoritos</span>';
            groupLi.appendChild(labelDiv);

            const ul = document.createElement('ul');
            ul.className = 'fi-sidebar-group-items';

            validFavs.forEach((path) => {
                const origItem = itemMap.get(path);
                const origLink = origItem.querySelector('a.fi-sidebar-item-btn');
                if (!origLink) return;

                const li = document.createElement('li');
                li.className = origItem.className;

                const clonedLink = origLink.cloneNode(true);
                clonedLink.removeAttribute('id');
                li.appendChild(clonedLink);
                li.appendChild(createStarButton(path, true));

                ul.appendChild(li);
            });

            groupLi.appendChild(ul);
            const firstGroup = navGroups.querySelector(':scope > li.fi-sidebar-group:not([data-erp-fav-group])');
            if (firstGroup && firstGroup.querySelector('a[href*="meus-favoritos"]')) {
                firstGroup.insertAdjacentElement('afterend', groupLi);
            } else {
                navGroups.prepend(groupLi);
            }
        }

        document.addEventListener('DOMContentLoaded', renderSidebarFavorites);
        document.addEventListener('livewire:navigated', () => setTimeout(renderSidebarFavorites, 30));
    })();
</script>
@endauth

<style>
    .erp-group-col-td {
        position: relative !important;
    }

    .erp-group-col-val {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        pointer-events: none;
        font-size: 0.8125rem;
        font-weight: 600;
        color: #334155;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        padding-inline: 0.75rem;
        box-sizing: border-box;
    }

    .dark .erp-group-col-val {
        color: #e2e8f0;
    }
</style>

<script>
    /* Alinha Qtd (Unidade) e Total (Valor) nas colunas do cabecalho de grupo */
    (function () {
        const PATTERN = /^(.*?)\s+—\s+(\d+\s+unidades?)\s+•\s+(R\$\s*[\d.,]+)$/;

        function alignGroupSummaries() {
            document.querySelectorAll('.fi-ta-table').forEach((table) => {
                const headers = Array.from(table.querySelectorAll('thead th'));
                if (!headers.length) return;

                let thUnidade = null;
                let thValor = null;

                headers.forEach((th) => {
                    const txt = (th.textContent || '').trim().toLowerCase();
                    if (!thUnidade && txt.startsWith('unidade')) thUnidade = th;
                    if (!thValor && txt.startsWith('valor')) thValor = th;
                });

                if (!thUnidade && !thValor) return;

                table.querySelectorAll('tbody tr td[colspan]').forEach((td) => {
                    if (!td.dataset.erpGroupQtd) {
                        const walker = document.createTreeWalker(td, NodeFilter.SHOW_TEXT);
                        let node;
                        while ((node = walker.nextNode())) {
                            const match = node.nodeValue.trim().match(PATTERN);
                            if (match) {
                                node.nodeValue = match[1];
                                td.dataset.erpGroupQtd = match[2];
                                td.dataset.erpGroupTotal = match[3];
                                break;
                            }
                        }
                    }

                    if (!td.dataset.erpGroupQtd) return;

                    td.classList.add('erp-group-col-td');
                    const tdRect = td.getBoundingClientRect();

                    const upsertSpan = (key, text, th, align) => {
                        let span = td.querySelector(`.erp-group-col-val[data-col="${key}"]`);
                        if (!th || th.offsetParent === null) {
                            if (span) span.remove();
                            return;
                        }
                        if (!span) {
                            span = document.createElement('span');
                            span.className = 'erp-group-col-val';
                            span.dataset.col = key;
                            td.appendChild(span);
                        }
                        const thRect = th.getBoundingClientRect();
                        span.textContent = text;
                        span.style.left = (thRect.left - tdRect.left) + 'px';
                        span.style.width = thRect.width + 'px';
                        span.style.textAlign = align;
                    };

                    upsertSpan('unidade', td.dataset.erpGroupQtd, thUnidade, 'left');
                    upsertSpan('valor', td.dataset.erpGroupTotal, thValor, 'right');
                });
            });
        }

        let timerId = null;
        let isAligning = false;

        function runAlign() {
            if (isAligning) return;
            isAligning = true;
            observer.disconnect();
            try {
                alignGroupSummaries();
            } finally {
                isAligning = false;
                observeTables();
            }
        }

        function scheduleAlign() {
            if (isAligning) return;
            if (timerId) clearTimeout(timerId);
            timerId = setTimeout(() => requestAnimationFrame(runAlign), 120);
        }

        const observer = new MutationObserver(scheduleAlign);

        function observeTables() {
            observer.disconnect();
            const tables = document.querySelectorAll('.fi-ta-content table');
            if (!tables.length) return;
            tables.forEach((table) => {
                if (table.querySelector('tbody tr td[colspan]')) {
                    observer.observe(table, { childList: true, subtree: true });
                }
            });
        }

        function init() {
            scheduleAlign();
        }

        document.addEventListener('DOMContentLoaded', init);
        document.addEventListener('livewire:navigated', () => setTimeout(init, 60));
        window.addEventListener('resize', scheduleAlign);
    })();
</script>

<style>
    /* meus-favoritos-widget-headers */
    .fi-ta-ctn:has(.fav-h-azul) { border-top: 3px solid #3b82f6 !important; }
    .fi-ta-header:has(.fav-h-azul) { background-color: rgba(59, 130, 246, 0.08) !important; }
    .fav-h-azul { color: #1d4ed8 !important; }

    .fi-ta-ctn:has(.fav-h-vermelho) { border-top: 3px solid #e11d48 !important; }
    .fi-ta-header:has(.fav-h-vermelho) { background-color: rgba(225, 29, 72, 0.08) !important; }
    .fav-h-vermelho { color: #be123c !important; }

    .fi-ta-ctn:has(.fav-h-verde) { border-top: 3px solid #10b981 !important; }
    .fi-ta-header:has(.fav-h-verde) { background-color: rgba(16, 185, 129, 0.08) !important; }
    .fav-h-verde { color: #047857 !important; }

    html.dark .fi-ta-header:has(.fav-h-azul) { background-color: rgba(59, 130, 246, 0.14) !important; }
    html.dark .fav-h-azul { color: #93c5fd !important; }

    html.dark .fi-ta-header:has(.fav-h-vermelho) { background-color: rgba(225, 29, 72, 0.14) !important; }
    html.dark .fav-h-vermelho { color: #fda4af !important; }

    html.dark .fi-ta-header:has(.fav-h-verde) { background-color: rgba(16, 185, 129, 0.14) !important; }
    html.dark .fav-h-verde { color: #6ee7b7 !important; }

    .fi-ta-ctn:has(.fav-h-ambar) { border-top: 3px solid #f59e0b !important; }
    .fi-ta-header:has(.fav-h-ambar) { background-color: rgba(245, 158, 11, 0.08) !important; }
    .fav-h-ambar { color: #b45309 !important; }
    html.dark .fi-ta-header:has(.fav-h-ambar) { background-color: rgba(245, 158, 11, 0.14) !important; }
    html.dark .fav-h-ambar { color: #fcd34d !important; }
</style>
