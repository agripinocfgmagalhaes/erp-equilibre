<div
    class="dossie-wrap"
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
        .dossie-wrap {
            --ds-bg: #ffffff;
            --ds-bg-soft: #f8fafc;
            --ds-border: #e2e8f0;
            --ds-text: #0f172a;
            --ds-muted: #64748b;
            --ds-accent: #2563eb;
            --ds-green: #15803d;
            --ds-green-bg: #dcfce7;
            --ds-red: #b91c1c;
            --ds-red-bg: #fee2e2;
            --ds-amber: #b45309;
            --ds-amber-bg: #fef3c7;
            --ds-gray-bg: #f1f5f9;
            color: var(--ds-text);
            font-size: 13px;
            line-height: 1.45;
        }
        .dark .dossie-wrap {
            --ds-bg: #18181b;
            --ds-bg-soft: #27272a;
            --ds-border: #3f3f46;
            --ds-text: #f4f4f5;
            --ds-muted: #a1a1aa;
            --ds-accent: #60a5fa;
            --ds-green: #4ade80;
            --ds-green-bg: rgba(22, 163, 74, 0.2);
            --ds-red: #f87171;
            --ds-red-bg: rgba(220, 38, 38, 0.22);
            --ds-amber: #fbbf24;
            --ds-amber-bg: rgba(217, 119, 6, 0.22);
            --ds-gray-bg: #27272a;
        }
        .ds-header {
            background: var(--ds-bg-soft);
            border: 1px solid var(--ds-border);
            border-radius: 10px;
            padding: 14px 16px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
        }
        .ds-title { font-size: 16px; font-weight: 700; margin: 0 0 4px 0; }
        .ds-meta { display: flex; flex-wrap: wrap; gap: 10px; color: var(--ds-muted); font-size: 12px; align-items: center; }
        .ds-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .ds-btn {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 5px 10px; border-radius: 7px; font-size: 12px; font-weight: 600;
            border: 1px solid var(--ds-border); background: var(--ds-bg); color: var(--ds-text);
            text-decoration: none; cursor: pointer; transition: opacity .15s;
        }
        .ds-btn:hover { opacity: .82; }
        .ds-btn-whats { background: #16a34a; border-color: #16a34a; color: #ffffff; }
        .ds-btn-primary { background: var(--ds-accent); border-color: var(--ds-accent); color: #ffffff; }
        .ds-btn-xs { padding: 3px 7px; font-size: 11px; border-radius: 5px; }
        .ds-kpis {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 10px;
        }
        @media (max-width: 768px) {
            .ds-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .ds-kpi {
            background: var(--ds-bg);
            border: 1px solid var(--ds-border);
            border-radius: 9px;
            padding: 10px 12px;
        }
        .ds-kpi-label { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: var(--ds-muted); font-weight: 600; }
        .ds-kpi-val { font-size: 17px; font-weight: 700; margin-top: 3px; }
        .ds-kpi-sub { font-size: 11px; color: var(--ds-muted); margin-top: 2px; }
        .ds-kpi-danger { border-color: var(--ds-red); background: var(--ds-red-bg); }
        .ds-kpi-danger .ds-kpi-val { color: var(--ds-red); }
        .ds-kpi-ok .ds-kpi-val { color: var(--ds-green); }
        .ds-progress-wrap { margin-bottom: 14px; }
        .ds-progress-bar { height: 7px; border-radius: 999px; background: var(--ds-gray-bg); overflow: hidden; }
        .ds-progress-fill { height: 100%; background: #16a34a; border-radius: 999px; transition: width .25s; }
        .ds-tabs {
            display: flex; gap: 6px; border-bottom: 1px solid var(--ds-border);
            margin-bottom: 14px; flex-wrap: wrap;
        }
        .ds-tab {
            padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer;
            background: transparent; border: none; border-bottom: 2px solid transparent;
            color: var(--ds-muted); margin-bottom: -1px;
        }
        .ds-tab.active { color: var(--ds-accent); border-bottom-color: var(--ds-accent); }
        .ds-toolbar {
            display: flex; flex-wrap: wrap; justify-content: space-between;
            align-items: center; gap: 8px; margin-bottom: 10px;
        }
        .ds-pills { display: flex; flex-wrap: wrap; gap: 6px; }
        .ds-pill {
            padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600;
            border: 1px solid var(--ds-border); background: var(--ds-bg); color: var(--ds-muted);
            cursor: pointer;
        }
        .ds-pill.active { background: var(--ds-accent); border-color: var(--ds-accent); color: #ffffff; }
        .ds-edit-box {
            background: var(--ds-bg-soft);
            border: 1px solid var(--ds-accent);
            border-radius: 10px;
            padding: 12px 14px;
            margin-bottom: 12px;
        }
        .ds-edit-head {
            display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center;
            gap: 8px; margin-bottom: 10px; padding-bottom: 8px; border-bottom: 1px solid var(--ds-border);
        }
        .ds-edit-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 8px;
        }
        @media (max-width: 768px) {
            .ds-edit-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .ds-field { display: flex; flex-direction: column; gap: 3px; }
        .ds-field.span-2 { grid-column: span 2; }
        .ds-field.span-4 { grid-column: 1 / -1; }
        .ds-field label { font-size: 11px; font-weight: 600; color: var(--ds-muted); }
        .ds-input {
            width: 100%; padding: 6px 8px; border-radius: 6px; font-size: 12px;
            border: 1px solid var(--ds-border); background: var(--ds-bg); color: var(--ds-text);
        }
        .ds-err { font-size: 11px; color: var(--ds-red); }
        .ds-table-box {
            border: 1px solid var(--ds-border); border-radius: 9px; overflow-x: auto;
            max-height: 440px; overflow-y: auto;
        }
        .ds-table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .ds-table th {
            position: sticky; top: 0; background: var(--ds-bg-soft); z-index: 1;
            text-align: left; padding: 8px 10px; font-weight: 600; color: var(--ds-muted);
            border-bottom: 1px solid var(--ds-border); white-space: nowrap;
        }
        .ds-table td {
            padding: 8px 10px; border-bottom: 1px solid var(--ds-border); vertical-align: middle;
        }
        .ds-table tr:last-child td { border-bottom: none; }
        .ds-row-click { cursor: pointer; transition: background .12s; }
        .ds-row-click:hover { background: var(--ds-bg-soft); }
        .ds-row-editing { background: rgba(37, 99, 235, 0.08); }
        .ds-badge {
            display: inline-block; padding: 2px 8px; border-radius: 999px;
            font-size: 11px; font-weight: 600; white-space: nowrap;
        }
        .ds-b-green { background: var(--ds-green-bg); color: var(--ds-green); }
        .ds-b-red   { background: var(--ds-red-bg); color: var(--ds-red); }
        .ds-b-amber { background: var(--ds-amber-bg); color: var(--ds-amber); }
        .ds-b-gray  { background: var(--ds-gray-bg); color: var(--ds-muted); }
        .ds-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        @media (max-width: 768px) {
            .ds-grid-2 { grid-template-columns: 1fr; }
        }
        .ds-card {
            background: var(--ds-bg); border: 1px solid var(--ds-border);
            border-radius: 10px; padding: 14px;
        }
        .ds-card h4 {
            margin: 0 0 10px 0; font-size: 13px; font-weight: 700;
            padding-bottom: 6px; border-bottom: 1px solid var(--ds-border);
        }
        .ds-dl { display: grid; grid-template-columns: 135px 1fr; gap: 6px 10px; margin: 0; font-size: 12px; }
        .ds-dl dt { color: var(--ds-muted); font-weight: 500; }
        .ds-dl dd { margin: 0; font-weight: 600; word-break: break-word; }
        .ds-note {
            margin-top: 10px; padding: 8px 10px; border-radius: 7px;
            background: var(--ds-bg-soft); border: 1px solid var(--ds-border);
            font-size: 12px; color: var(--ds-muted); white-space: pre-line;
        }
        .ds-empty { padding: 26px; text-align: center; color: var(--ds-muted); }
    </style>

    {{-- CABEÇALHO FIXO --}}
    <div class="ds-header">
        <div>
            <div class="ds-title">
                {{ $cliente?->nome ?? 'Unidade sem comprador vinculado' }}
            </div>
            <div class="ds-meta">
                @if($unidade)
                    <span><strong>{{ $unidade->projeto?->nome ?? 'Projeto' }}</strong> • Unid. <strong>{{ $unidade->identificacao }}</strong></span>
                @endif
                @if($contrato?->numero)
                    <span>Contrato <strong>#{{ $contrato->numero }}</strong></span>
                @endif
                @if($contrato?->status)
                    <span class="ds-badge {{ in_array($contrato->status, ['cancelado', 'distratado']) ? 'ds-b-red' : 'ds-b-green' }}">
                        {{ ucfirst($contrato->status) }}
                    </span>
                @elseif($unidade?->status)
                    <span class="ds-badge ds-b-gray">{{ ucfirst($unidade->status) }}</span>
                @endif
                @if($cliente?->cpf)
                    <span>CPF: {{ $cliente->cpf }}</span>
                @endif
            </div>
        </div>
        <div class="ds-actions">
            @if($cliente?->cpf)
                <button type="button" class="ds-btn" @click="copiar(@js($cliente->cpf), 'cpf')">
                    <span x-text="copiado === 'cpf' ? 'CPF Copiado!' : 'Copiar CPF'"></span>
                </button>
            @endif
            @if($urlContasReceber)
                <a href="{{ $urlContasReceber }}" target="_blank" rel="noopener" class="ds-btn">
                    Contas a Receber ↗
                </a>
            @endif
            @if($whatsappUrl)
                <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="ds-btn ds-btn-whats">
                    WhatsApp
                </a>
            @endif
        </div>
    </div>

    {{-- CARDS FINANCEIROS --}}
    <div class="ds-kpis">
        <div class="ds-kpi">
            <div class="ds-kpi-label">{{ $contrato ? 'Valor da Venda' : 'Total em Títulos' }}</div>
            <div class="ds-kpi-val">{{ $fmtMoeda($resumo['valor_venda']) }}</div>
            <div class="ds-kpi-sub">{{ $resumo['contadores']['todos'] }} título(s) vinculado(s)</div>
        </div>
        <div class="ds-kpi ds-kpi-ok">
            <div class="ds-kpi-label">Total Recebido</div>
            <div class="ds-kpi-val">{{ $fmtMoeda($resumo['total_recebido']) }}</div>
            <div class="ds-kpi-sub">{{ number_format($resumo['percentual'], 1, ',', '.') }}% quitado</div>
        </div>
        <div class="ds-kpi">
            <div class="ds-kpi-label">Saldo a Receber</div>
            <div class="ds-kpi-val">{{ $fmtMoeda($resumo['total_aberto']) }}</div>
            <div class="ds-kpi-sub">{{ $resumo['contadores']['aberto'] + $resumo['contadores']['atrasado'] }} parcela(s) em aberto</div>
        </div>
        <div class="ds-kpi {{ $resumo['total_atraso'] > 0 ? 'ds-kpi-danger' : '' }}">
            <div class="ds-kpi-label">Em Atraso</div>
            <div class="ds-kpi-val">{{ $fmtMoeda($resumo['total_atraso']) }}</div>
            <div class="ds-kpi-sub">
                {{ $resumo['contadores']['atrasado'] > 0 ? $resumo['contadores']['atrasado'] . ' parcela(s) vencida(s)' : 'Em dia' }}
            </div>
        </div>
    </div>

    <div class="ds-progress-wrap">
        <div class="ds-progress-bar">
            <div class="ds-progress-fill" style="width: {{ $resumo['percentual'] }}%"></div>
        </div>
    </div>

    {{-- NAVEGAÇÃO DE ABAS --}}
    <div class="ds-tabs">
        <button type="button" class="ds-tab" :class="aba === 'financeiro' && 'active'" @click="aba = 'financeiro'">
            Financeiro ({{ $resumo['contadores']['todos'] }})
        </button>
        <button type="button" class="ds-tab" :class="aba === 'contrato' && 'active'" @click="aba = 'contrato'">
            Contrato &amp; Unidade
        </button>
        <button type="button" class="ds-tab" :class="aba === 'cliente' && 'active'" @click="aba = 'cliente'">
            Cliente{{ $cliente && ($cliente->conjuge_nome || $cliente->conjuge_cpf) ? ' & Cônjuge' : '' }}
        </button>
    </div>

    {{-- ABA 1: FINANCEIRO --}}
    <div x-show="aba === 'financeiro'" x-cloak>
        @if($contas->isEmpty())
            <div class="ds-card ds-empty">Nenhum título de Contas a Receber encontrado para este registro.</div>
        @else
            <div class="ds-toolbar">
                <div class="ds-pills">
                    <button type="button" class="ds-pill" :class="filtro === 'todos' && 'active'" @click="filtro = 'todos'">
                        Todos ({{ $resumo['contadores']['todos'] }})
                    </button>
                    <button type="button" class="ds-pill" :class="filtro === 'atrasado' && 'active'" @click="filtro = 'atrasado'">
                        Em Atraso ({{ $resumo['contadores']['atrasado'] }})
                    </button>
                    <button type="button" class="ds-pill" :class="filtro === 'aberto' && 'active'" @click="filtro = 'aberto'">
                        Em Aberto ({{ $resumo['contadores']['aberto'] }})
                    </button>
                    <button type="button" class="ds-pill" :class="filtro === 'recebido' && 'active'" @click="filtro = 'recebido'">
                        Recebidos ({{ $resumo['contadores']['recebido'] }})
                    </button>
                    @if($resumo['contadores']['cancelado'] > 0)
                        <button type="button" class="ds-pill" :class="filtro === 'cancelado' && 'active'" @click="filtro = 'cancelado'">
                            Cancelados ({{ $resumo['contadores']['cancelado'] }})
                        </button>
                    @endif
                </div>
                <span style="font-size:11px; color:var(--ds-muted);">
                    Duplo clique em uma parcela para editar manualmente
                </span>
            </div>

            {{-- EDITOR RÁPIDO INLINE --}}
            @if($editandoId)
                <div class="ds-edit-box">
                    <div class="ds-edit-head">
                        <strong>Editando Parcela CR-{{ $editandoId }}</strong>
                        <div style="display:flex; gap:6px; align-items:center;">
                            @if($urlContasReceber)
                                <a href="{{ $urlContasReceber }}" target="_blank" rel="noopener" class="ds-btn ds-btn-xs">
                                    Abrir no Contas a Receber ↗
                                </a>
                            @endif
                            <button type="button" class="ds-btn ds-btn-xs" wire:click="cancelarEdicao">
                                Cancelar
                            </button>
                            <button type="button" class="ds-btn ds-btn-xs ds-btn-primary" wire:click="salvarParcela" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="salvarParcela">Salvar Parcela</span>
                                <span wire:loading wire:target="salvarParcela">Salvando...</span>
                            </button>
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
                        <div class="ds-field span-2" style="grid-column: span 3;">
                            <label>Observações da Parcela</label>
                            <input type="text" class="ds-input" wire:model="editObservacoes" placeholder="Observação interna da parcela...">
                        </div>
                    </div>
                </div>
            @endif

            <div class="ds-table-box">
                <table class="ds-table">
                    <thead>
                        <tr>
                            <th>Vencimento</th>
                            <th>Descrição / Doc</th>
                            <th>Valor</th>
                            <th>Status</th>
                            <th>Ações / Boleto</th>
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
                                    <strong>{{ $cr['vencimento'] }}</strong>
                                    @if($cr['recebimento'])
                                        <div style="font-size:11px; color:var(--ds-green);">Pago: {{ $cr['recebimento'] }}</div>
                                    @elseif($cr['dias_atraso'] > 0)
                                        <div style="font-size:11px; color:var(--ds-red);">{{ $cr['dias_atraso'] }} dia(s) atraso</div>
                                    @endif
                                </td>
                                <td>
                                    <div style="font-weight:600;">{{ $cr['descricao'] }}</div>
                                    <div style="font-size:11px; color:var(--ds-muted);">
                                        CR-{{ $cr['id'] }}
                                        @if($cr['numero_documento']) • {{ $cr['numero_documento'] }} @endif
                                        @if($cr['conta_bancaria']) • {{ $cr['conta_bancaria'] }} @endif
                                        @if($cr['legado']) • <em>legado</em> @endif
                                    </div>
                                </td>
                                <td style="white-space: nowrap;">
                                    <strong>{{ $fmtMoeda($cr['valor']) }}</strong>
                                    @if($cr['valor_recebido'] > 0 && abs($cr['valor_recebido'] - $cr['valor']) > 0.01)
                                        <div style="font-size:11px; color:var(--ds-green);">Rec: {{ $fmtMoeda($cr['valor_recebido']) }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if($cr['categoria'] === 'recebido')
                                        <span class="ds-badge ds-b-green">Recebido</span>
                                    @elseif($cr['categoria'] === 'atrasado')
                                        <span class="ds-badge ds-b-red">Vencido</span>
                                    @elseif($cr['categoria'] === 'cancelado')
                                        <span class="ds-badge ds-b-gray">Cancelado</span>
                                    @else
                                        <span class="ds-badge ds-b-amber">Em aberto</span>
                                    @endif
                                    @if($cr['conciliado'])
                                        <div style="font-size:10px; color:var(--ds-muted); margin-top:2px;">Conciliado</div>
                                    @endif
                                </td>
                                <td @dblclick.stop>
                                    <div style="display:flex; flex-wrap:wrap; gap:4px; align-items:center;">
                                        <button
                                            type="button"
                                            class="ds-btn ds-btn-xs"
                                            title="Editar esta parcela manualmente"
                                            wire:click="iniciarEdicao({{ $cr['id'] }})"
                                        >
                                            ✎
                                        </button>
                                        @if($cr['boleto_url'])
                                            <a href="{{ $cr['boleto_url'] }}" target="_blank" rel="noopener" class="ds-btn ds-btn-xs">
                                                PDF
                                            </a>
                                        @endif
                                        @if($cr['inter_pix'] && $cr['categoria'] !== 'recebido' && $cr['categoria'] !== 'cancelado')
                                            <button type="button" class="ds-btn ds-btn-xs" @click="copiar(@js($cr['inter_pix']), 'pix-{{ $cr['id'] }}')">
                                                <span x-text="copiado === 'pix-{{ $cr['id'] }}' ? 'Copiado!' : 'Pix'"></span>
                                            </button>
                                        @endif
                                        @if($cr['inter_linha'] && $cr['categoria'] !== 'recebido' && $cr['categoria'] !== 'cancelado')
                                            <button type="button" class="ds-btn ds-btn-xs" @click="copiar(@js($cr['inter_linha']), 'lin-{{ $cr['id'] }}')">
                                                <span x-text="copiado === 'lin-{{ $cr['id'] }}' ? 'Copiado!' : 'Linha'"></span>
                                            </button>
                                        @endif
                                        @if($cr['inter_situacao'])
                                            <span style="color:var(--ds-muted); font-size:10px;">{{ $cr['inter_situacao'] }}</span>
                                        @endif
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
            <div class="ds-card">
                <h4>Contrato de Venda</h4>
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

            <div class="ds-card">
                <h4>Dados da Unidade</h4>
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
            <div class="ds-card ds-empty">Nenhum cliente vinculado a este registro.</div>
        @else
            <div class="ds-grid-2">
                <div class="ds-card">
                    <h4>Comprador Principal</h4>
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

                <div class="ds-card">
                    <h4>Cônjuge / 2º Comprador</h4>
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
