<div
    class="ds-root"
    x-data="{
        aba: @js($abaInicial ?? 'financeiro'),
        filtro: 'todos',
        copiado: null,
        copiar(texto, chave) {
            if (!texto) return;
            const finalizar = () => {
                this.copiado = chave;
                setTimeout(() => { if (this.copiado === chave) this.copiado = null; }, 1800);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(texto).then(finalizar);
            } else {
                const el = document.createElement('textarea');
                el.value = texto;
                el.style.position = 'fixed';
                el.style.opacity = '0';
                document.body.appendChild(el);
                el.select();
                document.execCommand('copy');
                document.body.removeChild(el);
                finalizar();
            }
        }
    }"
>
    <style>
        .ds-root {
            display: flex;
            flex-direction: column;
            gap: 14px;
            color: var(--gem-text, #1f1f1f);
            font-size: 0.84rem;
            line-height: 1.4;
        }
        .ds-root [x-cloak] { display: none !important; }

        .ds-header {
            padding: 16px 18px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }
        .ds-title {
            font-size: 1.05rem;
            font-weight: 600;
            letter-spacing: -0.015em;
            color: var(--gem-text, #1f1f1f);
            margin: 0 0 6px 0;
        }
        .ds-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px 12px;
            font-size: 0.78rem;
            color: var(--gem-muted, #444746);
        }
        .ds-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .ds-kpis {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
        }
        @media (max-width: 768px) {
            .ds-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .ds-kpi {
            padding: 14px 16px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .ds-kpi-label {
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--gem-muted, #444746);
        }
        .ds-kpi-val {
            font-size: 1.25rem;
            font-weight: 600;
            letter-spacing: -0.02em;
            font-variant-numeric: tabular-nums;
            color: var(--gem-text, #1f1f1f);
            line-height: 1.25;
        }
        .ds-kpi-sub {
            font-size: 0.75rem;
            color: var(--gem-muted, #444746);
        }
        .ds-val-ok { color: #15803d !important; }
        .ds-val-danger { color: #dc2626 !important; }
        .dark .ds-val-ok { color: #4ade80 !important; }
        .dark .ds-val-danger { color: #f87171 !important; }

        .ds-progress-bar {
            height: 6px;
            border-radius: 9999px;
            background: var(--gem-surface-alt, #f4f4f5);
            border: 1px solid var(--gem-border, #e1e3e1);
            overflow: hidden;
        }
        .ds-progress-fill {
            height: 100%;
            background: #16a34a;
            border-radius: 9999px;
            transition: width .25s ease;
        }

        .ds-tabs-wrap {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .ds-tabs-bar {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 4px;
        }
        .ds-tabs-bar .fi-tabs-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            font-size: 0.8125rem;
            font-weight: 500;
            color: var(--gem-muted, #444746);
            background: transparent;
            border: 0;
            cursor: pointer;
            transition: background-color 140ms ease, color 140ms ease;
        }
        .ds-tabs-bar .fi-tabs-item:hover:not(.fi-active) {
            background-color: var(--gem-hover, #efefef);
        }
        .ds-tabs-bar--sm .fi-tabs-item {
            padding: 4px 11px;
            font-size: 0.76rem;
        }
        .ds-tab-cnt {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.25rem;
            padding: 0 6px;
            height: 1.15rem;
            border-radius: 9999px;
            font-size: 0.7rem;
            font-weight: 600;
            background: var(--gem-surface-alt, #f4f4f5);
            color: var(--gem-muted, #444746);
        }
        .fi-tabs-item.fi-active .ds-tab-cnt {
            background: rgba(255, 255, 255, 0.22);
            color: #ffffff;
        }

        .ds-edit-box {
            padding: 16px 18px;
            margin-bottom: 12px;
        }
        .ds-edit-head {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
            padding-bottom: 12px;
            margin-bottom: 12px;
            border-bottom: 1px solid var(--gem-border, #e1e3e1);
        }
        .ds-edit-title {
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--gem-text, #1f1f1f);
        }
        .ds-edit-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px 12px;
        }
        @media (max-width: 768px) {
            .ds-edit-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .ds-field {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        .ds-field.span-2 { grid-column: span 2; }
        .ds-field.span-3 { grid-column: span 3; }
        .ds-field label {
            font-size: 0.76rem;
            font-weight: 500;
            color: var(--gem-muted, #444746);
        }
        .ds-input {
            width: 100%;
            padding: 7px 11px;
            border-radius: 12px;
            font-size: 0.82rem;
            background-color: #f8f8f8;
            border: 1px solid #d4d4d8;
            color: var(--gem-text, #1f1f1f);
            outline: none;
            transition: border-color 150ms ease, box-shadow 150ms ease, background-color 150ms ease;
        }
        .ds-input:focus {
            background-color: #ffffff;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
        }
        .dark .ds-input {
            background-color: #1e1f20;
            border-color: #3f4144;
            color: #f4f4f5;
        }
        .dark .ds-input:focus {
            background-color: #242628;
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.18);
        }
        .ds-err { font-size: 0.72rem; color: #dc2626; }
        .dark .ds-err { color: #f87171; }

        .ds-table-wrap {
            overflow-x: auto;
            max-height: 440px;
            overflow-y: auto;
        }
        .ds-table {
            width: 100%;
            border-collapse: collapse;
        }
        .ds-table thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            text-align: left;
            padding: 10px 14px;
            white-space: nowrap;
            background-color: var(--gem-surface-alt, #f4f4f5) !important;
        }
        .ds-table tbody td {
            padding: 10px 14px;
            vertical-align: middle;
        }
        .ds-row-click { cursor: pointer; }
        .ds-row-editing td {
            background-color: var(--gem-active-bg, #d3e3fd) !important;
        }
        .ds-num {
            text-align: right;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .ds-sub {
            font-size: 0.74rem;
            color: var(--gem-muted, #444746);
            margin-top: 2px;
        }
        .ds-row-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: flex-end;
            gap: 6px;
        }

        .ds-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }
        @media (max-width: 768px) {
            .ds-grid-2 { grid-template-columns: 1fr; }
        }
        .ds-section-card {
            padding: 16px 18px;
        }
        .ds-section-hd {
            margin: 0 0 12px 0;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--gem-border, #e1e3e1);
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--gem-text, #1f1f1f);
        }
        .ds-dl {
            display: grid;
            grid-template-columns: 140px 1fr;
            gap: 8px 12px;
            margin: 0;
            font-size: 0.8125rem;
        }
        .ds-dl dt {
            color: var(--gem-muted, #444746);
            font-weight: 500;
        }
        .ds-dl dd {
            margin: 0;
            color: var(--gem-text, #1f1f1f);
            font-weight: 500;
            word-break: break-word;
            font-variant-numeric: tabular-nums;
        }
        .ds-note {
            margin-top: 12px;
            padding: 10px 14px;
            border-radius: 12px;
            background: var(--gem-surface-alt, #f4f4f5);
            border: 1px solid var(--gem-border, #e1e3e1);
            font-size: 0.78rem;
            color: var(--gem-muted, #444746);
            white-space: pre-line;
        }
        .ds-empty {
            padding: 28px 16px;
            text-align: center;
            color: var(--gem-muted, #444746);
            font-size: 0.84rem;
        }
    </style>

    {{-- CABEÇALHO FIXO --}}
    <div class="fi-section ds-header">
        <div>
            <div class="ds-title" style="display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
                <span>{{ $cliente?->nome ?? 'Unidade sem comprador vinculado' }}</span>
                @if(filled($unidadeCabecalho ?? null))
                    <x-filament::badge color="gray" size="sm">
                        {{ $unidadeCabecalho }}
                    </x-filament::badge>
                @endif
            </div>
            <div class="ds-meta">
                @if(filled($cliente?->conjuge_nome))
                    <span>Cônjuge: <strong>{{ $cliente->conjuge_nome }}</strong></span>
                @endif
                @if($contrato?->numero)
                    <span>Contrato <strong>#{{ $contrato->numero }}</strong></span>
                @endif
                @if($contrato?->status)
                    <x-filament::badge
                        :color="in_array($contrato->status, ['cancelado', 'distratado']) ? 'danger' : 'success'"
                        size="sm"
                    >
                        {{ ucfirst($contrato->status) }}
                    </x-filament::badge>
                @elseif($unidade?->status)
                    <x-filament::badge color="gray" size="sm">
                        {{ ucfirst($unidade->status) }}
                    </x-filament::badge>
                @endif
                @if($cliente?->cpf)
                    <span>CPF: {{ $cliente->cpf }}</span>
                @endif
            </div>
        </div>

        <div class="ds-actions">
            @if($cliente?->cpf)
                <x-filament::button
                    size="sm"
                    color="gray"
                    outlined
                    icon="heroicon-o-clipboard-document"
                    @click="copiar(@js($cliente->cpf), 'cpf')"
                >
                    <span x-text="copiado === 'cpf' ? 'CPF Copiado!' : 'Copiar CPF'"></span>
                </x-filament::button>
            @endif

            @if($urlContasReceber)
                <x-filament::button
                    size="sm"
                    color="gray"
                    outlined
                    icon="heroicon-o-arrow-top-right-on-square"
                    tag="a"
                    :href="$urlContasReceber"
                    target="_blank"
                    rel="noopener"
                >
                    Contas a Receber
                </x-filament::button>
            @endif

            @if($whatsappUrl)
                <x-filament::button
                    size="sm"
                    color="success"
                    icon="heroicon-o-chat-bubble-left-ellipsis"
                    tag="a"
                    :href="$whatsappUrl"
                    target="_blank"
                    rel="noopener"
                >
                    WhatsApp
                </x-filament::button>
            @endif
        </div>
    </div>

    {{-- CARDS FINANCEIROS (PADRÃO STATS OVERVIEW) --}}
    <div class="ds-kpis">
        <div class="fi-wi-stats-overview-stat ds-kpi">
            <div class="ds-kpi-label">{{ $contrato ? 'Valor da Venda' : 'Total em Títulos' }}</div>
            <div class="ds-kpi-val">{{ $fmtMoeda($resumo['valor_venda']) }}</div>
            <div class="ds-kpi-sub">{{ $resumo['contadores']['todos'] }} título(s) vinculado(s)</div>
        </div>

        <div class="fi-wi-stats-overview-stat ds-kpi">
            <div class="ds-kpi-label">Total Recebido</div>
            <div class="ds-kpi-val ds-val-ok">{{ $fmtMoeda($resumo['total_recebido']) }}</div>
            <div class="ds-kpi-sub">{{ number_format($resumo['percentual'], 1, ',', '.') }}% quitado</div>
        </div>

        <div class="fi-wi-stats-overview-stat ds-kpi">
            <div class="ds-kpi-label">Saldo a Receber</div>
            <div class="ds-kpi-val">{{ $fmtMoeda($resumo['total_aberto']) }}</div>
            <div class="ds-kpi-sub">{{ $resumo['contadores']['aberto'] + $resumo['contadores']['atrasado'] }} parcela(s) em aberto</div>
        </div>

        <div class="fi-wi-stats-overview-stat ds-kpi">
            <div class="ds-kpi-label">Em Atraso</div>
            <div class="ds-kpi-val {{ $resumo['total_atraso'] > 0 ? 'ds-val-danger' : 'ds-val-ok' }}">
                {{ $fmtMoeda($resumo['total_atraso']) }}
            </div>
            <div class="ds-kpi-sub {{ $resumo['total_atraso'] > 0 ? 'ds-val-danger' : '' }}">
                {{ $resumo['contadores']['atrasado'] > 0 ? $resumo['contadores']['atrasado'] . ' parcela(s) vencida(s)' : 'Em dia' }}
            </div>
        </div>
    </div>

    <div class="ds-progress-bar" title="{{ number_format($resumo['percentual'], 1, ',', '.') }}% quitado">
        <div class="ds-progress-fill" style="width: {{ $resumo['percentual'] }}%"></div>
    </div>

    {{-- ABAS PRINCIPAIS (PADRÃO FI-TABS PILL) --}}
    <div class="ds-tabs-wrap">
        <div class="fi-tabs ds-tabs-bar" role="tablist">
            <button
                type="button"
                role="tab"
                class="fi-tabs-item"
                :class="{ 'fi-active': aba === 'financeiro' }"
                :aria-selected="aba === 'financeiro' ? 'true' : 'false'"
                @click="aba = 'financeiro'"
            >
                <span>Financeiro</span>
                <span class="ds-tab-cnt">{{ $resumo['contadores']['todos'] }}</span>
            </button>

            <button
                type="button"
                role="tab"
                class="fi-tabs-item"
                :class="{ 'fi-active': aba === 'contrato' }"
                :aria-selected="aba === 'contrato' ? 'true' : 'false'"
                @click="aba = 'contrato'"
            >
                <span>Contrato &amp; Unidade</span>
            </button>

            <button
                type="button"
                role="tab"
                class="fi-tabs-item"
                :class="{ 'fi-active': aba === 'cliente' }"
                :aria-selected="aba === 'cliente' ? 'true' : 'false'"
                @click="aba = 'cliente'"
            >
                <span>Cliente{{ $cliente && ($cliente->conjuge_nome || $cliente->conjuge_cpf) ? ' & Cônjuge' : '' }}</span>
            </button>
        </div>
    </div>

    {{-- ABA 1: FINANCEIRO --}}
    <div x-show="aba === 'financeiro'" x-cloak>
        @if($contas->isEmpty())
            <div class="fi-section ds-empty">Nenhum título de Contas a Receber encontrado para este registro.</div>
        @else
            <div class="ds-tabs-wrap" style="margin-bottom: 12px;">
                <div class="fi-tabs ds-tabs-bar ds-tabs-bar--sm" role="tablist">
                    <button type="button" role="tab" class="fi-tabs-item" :class="{ 'fi-active': filtro === 'todos' }" :aria-selected="filtro === 'todos' ? 'true' : 'false'" @click="filtro = 'todos'">
                        <span>Todos</span>
                        <span class="ds-tab-cnt">{{ $resumo['contadores']['todos'] }}</span>
                    </button>
                    <button type="button" role="tab" class="fi-tabs-item" :class="{ 'fi-active': filtro === 'atrasado' }" :aria-selected="filtro === 'atrasado' ? 'true' : 'false'" @click="filtro = 'atrasado'">
                        <span>Em Atraso</span>
                        <span class="ds-tab-cnt">{{ $resumo['contadores']['atrasado'] }}</span>
                    </button>
                    <button type="button" role="tab" class="fi-tabs-item" :class="{ 'fi-active': filtro === 'aberto' }" :aria-selected="filtro === 'aberto' ? 'true' : 'false'" @click="filtro = 'aberto'">
                        <span>Em Aberto</span>
                        <span class="ds-tab-cnt">{{ $resumo['contadores']['aberto'] }}</span>
                    </button>
                    <button type="button" role="tab" class="fi-tabs-item" :class="{ 'fi-active': filtro === 'recebido' }" :aria-selected="filtro === 'recebido' ? 'true' : 'false'" @click="filtro = 'recebido'">
                        <span>Recebidos</span>
                        <span class="ds-tab-cnt">{{ $resumo['contadores']['recebido'] }}</span>
                    </button>
                    @if($resumo['contadores']['cancelado'] > 0)
                        <button type="button" role="tab" class="fi-tabs-item" :class="{ 'fi-active': filtro === 'cancelado' }" :aria-selected="filtro === 'cancelado' ? 'true' : 'false'" @click="filtro = 'cancelado'">
                            <span>Cancelados</span>
                            <span class="ds-tab-cnt">{{ $resumo['contadores']['cancelado'] }}</span>
                        </button>
                    @endif
                </div>

                <span class="ds-sub">Duplo clique em uma parcela para editar manualmente</span>
            </div>

            {{-- EDITOR RÁPIDO INLINE --}}
            @if($editandoId)
                <div class="fi-section ds-edit-box">
                    <div class="ds-edit-head">
                        <span class="ds-edit-title">Editando Parcela CR-{{ $editandoId }}</span>
                        <div class="ds-actions">
                            @if($urlContasReceber)
                                <x-filament::button size="xs" color="gray" outlined tag="a" :href="$urlContasReceber" target="_blank" rel="noopener">
                                    Abrir no Contas a Receber
                                </x-filament::button>
                            @endif
                            <x-filament::button size="xs" color="gray" outlined wire:click="cancelarEdicao">
                                Cancelar
                            </x-filament::button>
                            <x-filament::button size="xs" color="primary" wire:click="salvarParcela" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="salvarParcela">Salvar Parcela</span>
                                <span wire:loading wire:target="salvarParcela">Salvando...</span>
                            </x-filament::button>
                        </div>
                    </div>

                    <div class="ds-edit-grid">
                        <div class="ds-field span-2">
                            <label>Descrição</label>
                            <input type="text" class="ds-input" wire:model="editDescricao">
                            @error('editDescricao') <span class="ds-err">{{ $message }}</span> @enderror
                        </div>
                        <div class="ds-field">
                            <label>Vencimento</label>
                            <input type="date" class="ds-input" wire:model="editDataVencimento">
                            @error('editDataVencimento') <span class="ds-err">{{ $message }}</span> @enderror
                        </div>
                        <div class="ds-field">
                            <label>Valor (R$)</label>
                            <input type="number" step="0.01" min="0" class="ds-input" wire:model="editValor">
                            @error('editValor') <span class="ds-err">{{ $message }}</span> @enderror
                        </div>

                        <div class="ds-field">
                            <label>Status</label>
                            <select class="ds-input" wire:model.live="editStatus">
                                <option value="aberto">Aberto</option>
                                <option value="recebido">Recebido</option>
                                <option value="vencido">Vencido</option>
                                <option value="cancelado">Cancelado</option>
                            </select>
                        </div>
                        <div class="ds-field">
                            <label>Data Recebimento</label>
                            <input type="date" class="ds-input" wire:model="editDataRecebimento">
                            @error('editDataRecebimento') <span class="ds-err">{{ $message }}</span> @enderror
                        </div>
                        <div class="ds-field">
                            <label>Valor Recebido (R$)</label>
                            <input type="number" step="0.01" min="0" class="ds-input" wire:model="editValorRecebido">
                            @error('editValorRecebido') <span class="ds-err">{{ $message }}</span> @enderror
                        </div>
                        <div class="ds-field">
                            <label>Conta Bancária</label>
                            <select class="ds-input" wire:model="editContaBancariaId">
                                <option value="">— Selecione —</option>
                                @foreach($contasBancarias as $cbId => $cbNome)
                                    <option value="{{ $cbId }}">{{ $cbNome }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="ds-field">
                            <label>Nº Documento</label>
                            <input type="text" class="ds-input" wire:model="editNumeroDocumento">
                        </div>
                        <div class="ds-field span-3">
                            <label>Observações da Parcela</label>
                            <input type="text" class="ds-input" wire:model="editObservacoes" placeholder="Observação interna da parcela...">
                        </div>
                    </div>
                </div>
            @endif

            <div class="fi-ta-ctn ds-table-wrap">
                <table class="fi-ta-table ds-table">
                    <thead>
                        <tr>
                            <th>Vencimento</th>
                            <th>Descrição / Doc</th>
                            <th class="ds-num">Valor</th>
                            <th>Status</th>
                            <th style="text-align: right;">Ações / Boleto</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($contas as $cr)
                            <tr
                                wire:key="cr-row-{{ $cr['id'] }}"
                                x-show="filtro === 'todos' || filtro === @js($cr['categoria'])"
                                class="ds-row-click {{ $editandoId === $cr['id'] ? 'ds-row-editing' : '' }}"
                                title="Duplo clique para editar manualmente esta parcela"
                                @dblclick="$wire.iniciarEdicao({{ $cr['id'] }})"
                            >
                                <td style="white-space: nowrap;">
                                    <div style="font-weight: 500; font-variant-numeric: tabular-nums;">{{ $cr['vencimento'] }}</div>
                                    @if($cr['recebimento'])
                                        <div class="ds-sub ds-val-ok">Pago: {{ $cr['recebimento'] }}</div>
                                    @elseif($cr['dias_atraso'] > 0)
                                        <div class="ds-sub ds-val-danger">{{ $cr['dias_atraso'] }} dia(s) atraso</div>
                                    @endif
                                </td>
                                <td>
                                    <div style="font-weight: 500;">{{ $cr['descricao'] }}</div>
                                    <div class="ds-sub">
                                        CR-{{ $cr['id'] }}
                                        @if($cr['numero_documento']) • {{ $cr['numero_documento'] }} @endif
                                        @if($cr['conta_bancaria']) • {{ $cr['conta_bancaria'] }} @endif
                                        @if($cr['legado']) • <em>legado</em> @endif
                                    </div>
                                </td>
                                <td class="ds-num">
                                    <div style="font-weight: 500;">{{ $fmtMoeda($cr['valor']) }}</div>
                                    @if($cr['valor_recebido'] > 0 && abs($cr['valor_recebido'] - $cr['valor']) > 0.01)
                                        <div class="ds-sub ds-val-ok">Rec: {{ $fmtMoeda($cr['valor_recebido']) }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if($cr['categoria'] === 'recebido')
                                        <x-filament::badge color="success" size="sm">Recebido</x-filament::badge>
                                    @elseif($cr['categoria'] === 'atrasado')
                                        <x-filament::badge color="danger" size="sm">Vencido</x-filament::badge>
                                    @elseif($cr['categoria'] === 'cancelado')
                                        <x-filament::badge color="gray" size="sm">Cancelado</x-filament::badge>
                                    @else
                                        <x-filament::badge color="warning" size="sm">Em aberto</x-filament::badge>
                                    @endif
                                    @if($cr['conciliado'])
                                        <div class="ds-sub">Conciliado</div>
                                    @endif
                                </td>
                                <td @dblclick.stop>
                                    <div class="ds-row-actions">
                                        @if($cr['inter_situacao'])
                                            <x-filament::badge color="gray" size="sm">{{ $cr['inter_situacao'] }}</x-filament::badge>
                                        @endif
                                        @if($cr['inter_pix'] && $cr['categoria'] !== 'recebido' && $cr['categoria'] !== 'cancelado')
                                            <x-filament::button size="xs" color="success" outlined @click="copiar(@js($cr['inter_pix']), 'pix-{{ $cr['id'] }}')">
                                                <span x-text="copiado === 'pix-{{ $cr['id'] }}' ? 'Copiado!' : 'Pix'"></span>
                                            </x-filament::button>
                                        @endif
                                        @if($cr['inter_linha'] && $cr['categoria'] !== 'recebido' && $cr['categoria'] !== 'cancelado')
                                            <x-filament::button size="xs" color="gray" outlined @click="copiar(@js($cr['inter_linha']), 'lin-{{ $cr['id'] }}')">
                                                <span x-text="copiado === 'lin-{{ $cr['id'] }}' ? 'Copiado!' : 'Linha'"></span>
                                            </x-filament::button>
                                        @endif
                                        @if($cr['boleto_url'])
                                            <x-filament::button size="xs" color="gray" outlined tag="a" :href="$cr['boleto_url']" target="_blank" rel="noopener">
                                                PDF
                                            </x-filament::button>
                                        @endif
                                        <x-filament::button
                                            size="xs"
                                            color="gray"
                                            outlined
                                            icon="heroicon-o-pencil-square"
                                            title="Editar esta parcela manualmente"
                                            wire:click="iniciarEdicao({{ $cr['id'] }})"
                                        >
                                            Editar
                                        </x-filament::button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($temTitulosLegados)
                <div class="ds-note">
                    Inclui títulos legados do cliente sem vínculo direto ao contrato (identificados como <em>legado</em>).
                </div>
            @endif
        @endif
    </div>

    {{-- ABA 2: CONTRATO E UNIDADE --}}
    <div x-show="aba === 'contrato'" x-cloak>
        <div class="ds-grid-2">
            <div class="fi-section ds-section-card">
                <h4 class="ds-section-hd">Contrato de Venda</h4>
                @if($contrato)
                    <dl class="ds-dl">
                        <dt>Número</dt><dd>{{ $contrato->numero ?? ('#' . $contrato->id) }}</dd>
                        <dt>Status</dt><dd>{{ ucfirst((string) ($contrato->status ?? '—')) }}</dd>
                        <dt>Data do Contrato</dt><dd>{{ $fmtData($contrato->data_contrato) }}</dd>
                        <dt>1ª Parcela</dt><dd>{{ $fmtData($contrato->data_primeira_parcela) }}</dd>
                        <dt>Entrega Prevista</dt><dd>{{ $fmtData($contrato->data_entrega_prevista) }}</dd>
                        <dt>Corretor</dt><dd>{{ $contrato->corretor?->nome ?? '—' }}</dd>
                        <dt>Comissão</dt>
                        <dd>
                            {{ $fmtMoeda($contrato->valor_comissao) }}
                            @if($contrato->percentual_comissao) ({{ number_format((float) $contrato->percentual_comissao, 2, ',', '.') }}%) @endif
                        </dd>
                        <dt>Valor da Venda</dt><dd>{{ $fmtMoeda($contrato->valor_venda) }}</dd>
                        <dt>Sinal / Entrada</dt><dd>{{ $fmtMoeda($contrato->valor_sinal) }} / {{ $fmtMoeda($contrato->valor_entrada) }}</dd>
                        <dt>Parcelamento</dt>
                        <dd>
                            {{ $fmtMoeda($contrato->valor_parcelamento) }}
                            @if($contrato->qtd_parcelas)
                                ({{ $contrato->qtd_parcelas }}x de {{ $fmtMoeda($contrato->valor_parcela) }})
                            @endif
                        </dd>
                        <dt>FGTS / Subsídio</dt><dd>{{ $fmtMoeda($contrato->valor_fgts) }} / {{ $fmtMoeda($contrato->valor_subsidio) }}</dd>
                        <dt>Financiamento</dt><dd>{{ $fmtMoeda($contrato->valor_financiamento) }}</dd>
                    </dl>

                    @if($contrato->baloes && $contrato->baloes->isNotEmpty())
                        <div class="ds-note">
                            <strong>Balões ({{ $contrato->baloes->count() }}):</strong>
                            @foreach($contrato->baloes as $b)
                                <div>
                                    • {{ $fmtData($b->data_vencimento ?? $b->vencimento ?? null) }}
                                    — <strong>{{ $fmtMoeda($b->valor ?? 0) }}</strong>
                                    @if(!empty($b->descricao)) ({{ $b->descricao }}) @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if($contrato->observacoes)
                        <div class="ds-note"><strong>Obs.:</strong> {{ $contrato->observacoes }}</div>
                    @endif
                @else
                    <div class="ds-empty" style="padding:14px;">Nenhum contrato vinculado.</div>
                @endif
            </div>

            <div class="fi-section ds-section-card">
                <h4 class="ds-section-hd">Dados da Unidade</h4>
                @if($unidade)
                    <dl class="ds-dl">
                        <dt>Empreendimento</dt><dd>{{ $unidade->projeto?->nome ?? '—' }}</dd>
                        <dt>Identificação</dt><dd>{{ $unidade->identificacao ?? '—' }}</dd>
                        <dt>Status</dt><dd>{{ ucfirst((string) ($unidade->status ?? '—')) }}</dd>
                        <dt>Tipo / Tipologia</dt><dd>{{ trim(($unidade->tipo ?? '') . ' ' . ($unidade->tipologia ?? '')) ?: '—' }}</dd>
                        <dt>Andar</dt><dd>{{ $unidade->andar ?? '—' }}</dd>
                        <dt>Quartos / Vagas</dt><dd>{{ $unidade->quartos ?? '—' }} qto(s) / {{ $unidade->vagas ?? $unidade->vaga_garagem ?? '—' }} vaga(s)</dd>
                        <dt>Área Privativa</dt><dd>{{ $unidade->area_privativa ? number_format((float) $unidade->area_privativa, 2, ',', '.') . ' m²' : ($unidade->area ? number_format((float) $unidade->area, 2, ',', '.') . ' m²' : '—') }}</dd>
                        <dt>Valor Tabela</dt><dd>{{ $fmtMoeda($unidade->valor_tabela) }}</dd>
                        <dt>Valor Avaliado</dt><dd>{{ $fmtMoeda($unidade->valor_avaliado) }}</dd>
                    </dl>
                    @if($unidade->observacoes)
                        <div class="ds-note"><strong>Obs.:</strong> {{ $unidade->observacoes }}</div>
                    @endif
                @else
                    <div class="ds-empty" style="padding:14px;">Nenhuma unidade vinculada.</div>
                @endif
            </div>
        </div>

        @if($contratos->count() > 1)
            <div class="ds-note" style="margin-top:12px;">
                <strong>Outros contratos vinculados ({{ $contratos->count() - 1 }}):</strong>
                @foreach($contratos as $outro)
                    @continue($contrato && $outro->id === $contrato->id)
                    <div>
                        • Contrato #{{ $outro->numero ?? $outro->id }}
                        — {{ $outro->unidade?->projeto?->nome ?? '' }} {{ $outro->unidade?->identificacao ?? '' }}
                        ({{ ucfirst((string) $outro->status) }} • {{ $fmtMoeda($outro->valor_venda) }})
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- ABA 3: CLIENTE E CÔNJUGE --}}
    <div x-show="aba === 'cliente'" x-cloak>
        @if(!$cliente)
            <div class="fi-section ds-empty">Nenhum cliente vinculado a este registro.</div>
        @else
            <div class="ds-grid-2">
                <div class="fi-section ds-section-card">
                    <h4 class="ds-section-hd">Comprador Principal</h4>
                    <dl class="ds-dl">
                        <dt>Nome</dt><dd>{{ $cliente->nome ?? '—' }}</dd>
                        <dt>CPF</dt><dd>{{ $cliente->cpf ?? '—' }}</dd>
                        <dt>Telefone</dt><dd>{{ $cliente->telefone ?? '—' }}</dd>
                        <dt>WhatsApp</dt><dd>{{ $cliente->whatsapp ?? '—' }}</dd>
                        <dt>E-mail</dt><dd>{{ $cliente->email ?? '—' }}</dd>
                        <dt>Estado Civil</dt><dd>{{ $cliente->estado_civil ?? '—' }}</dd>
                        <dt>Profissão</dt><dd>{{ $cliente->profissao ?? '—' }}</dd>
                        <dt>Renda Familiar</dt><dd>{{ $cliente->renda_familiar ? $fmtMoeda($cliente->renda_familiar) : '—' }}</dd>
                        <dt>Endereço</dt>
                        <dd>
                            @php
                                $end = collect([
                                    trim(($cliente->logradouro ?? '') . ($cliente->numero ? ', ' . $cliente->numero : '')),
                                    $cliente->complemento,
                                    $cliente->bairro,
                                    trim(($cliente->cidade ?? '') . ($cliente->estado ? ' - ' . $cliente->estado : '')),
                                    $cliente->cep ? 'CEP ' . $cliente->cep : null,
                                ])->filter()->implode(' • ');
                            @endphp
                            {{ $end ?: '—' }}
                        </dd>
                    </dl>
                    @if($cliente->observacoes)
                        <div class="ds-note"><strong>Obs.:</strong> {{ $cliente->observacoes }}</div>
                    @endif
                </div>

                <div class="fi-section ds-section-card">
                    <h4 class="ds-section-hd">Cônjuge / 2º Comprador</h4>
                    @if($cliente->conjuge_nome || $cliente->conjuge_cpf)
                        <dl class="ds-dl">
                            <dt>Nome</dt><dd>{{ $cliente->conjuge_nome ?? '—' }}</dd>
                            <dt>CPF</dt><dd>{{ $cliente->conjuge_cpf ?? '—' }}</dd>
                            <dt>Telefone</dt><dd>{{ $cliente->conjuge_telefone ?? '—' }}</dd>
                            <dt>E-mail</dt><dd>{{ $cliente->conjuge_email ?? '—' }}</dd>
                            <dt>Profissão</dt><dd>{{ $cliente->conjuge_profissao ?? '—' }}</dd>
                            <dt>Renda</dt><dd>{{ $cliente->conjuge_renda ? $fmtMoeda($cliente->conjuge_renda) : '—' }}</dd>
                        </dl>
                    @else
                        <div class="ds-empty" style="padding:14px;">Sem cônjuge ou 2º comprador cadastrado.</div>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>