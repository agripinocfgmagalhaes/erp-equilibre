@php
    $fmt = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
@endphp

<div
    class="fi-ta-ctn overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
    x-data="{
        copiar(texto, msg) {
            if (!texto) return;
            navigator.clipboard.writeText(texto).then(() => {
                new FilamentNotification().title(msg || 'Copiado!').success().send();
            }).catch(() => {
                prompt('Copie o código abaixo:', texto);
            });
        }
    }"
>
    <table class="fi-ta-table w-full table-auto divide-y divide-gray-200 text-start dark:divide-white/5">
        <thead class="bg-gray-50 dark:bg-white/5">
            <tr>
                <th class="px-3 py-2.5 text-start text-xs font-semibold text-gray-600 dark:text-gray-300">Parcela</th>
                <th class="px-3 py-2.5 text-start text-xs font-semibold text-gray-600 dark:text-gray-300">Projeto / Doc</th>
                <th class="px-3 py-2.5 text-start text-xs font-semibold text-gray-600 dark:text-gray-300">Vencimento</th>
                <th class="px-3 py-2.5 text-end text-xs font-semibold text-gray-600 dark:text-gray-300">Original</th>
                <th class="px-3 py-2.5 text-end text-xs font-semibold text-gray-600 dark:text-gray-300">Atualizado</th>
                <th class="px-3 py-2.5 text-start text-xs font-semibold text-gray-600 dark:text-gray-300">Inter</th>
                <th class="px-3 py-2.5 text-end text-xs font-semibold text-gray-600 dark:text-gray-300">Ações</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-white/5">
            @forelse($parcelas as $p)
                <tr class="hover:bg-gray-50/70 dark:hover:bg-white/5">
                    <td class="px-3 py-2.5 text-sm font-medium text-gray-950 dark:text-white">
                        {{ $p['descricao'] }}
                    </td>
                    <td class="px-3 py-2.5 text-xs text-gray-600 dark:text-gray-300">
                        <div class="font-medium text-gray-900 dark:text-gray-100">{{ $p['projeto'] }}</div>
                        <div class="text-gray-500">{{ $p['documento'] }}</div>
                    </td>
                    <td class="px-3 py-2.5 text-xs whitespace-nowrap">
                        <div class="font-medium text-gray-900 dark:text-gray-100">{{ $p['vencimento'] }}</div>
                        <x-filament::badge :color="$p['dias_atraso'] >= 30 ? 'danger' : ($p['dias_atraso'] >= 3 ? 'warning' : 'gray')" size="sm">
                            D+{{ $p['dias_atraso'] }}
                        </x-filament::badge>
                    </td>
                    <td class="px-3 py-2.5 text-end text-sm tabular-nums whitespace-nowrap text-gray-700 dark:text-gray-200">
                        {{ $fmt($p['valor_original']) }}
                    </td>
                    <td class="px-3 py-2.5 text-end text-sm font-semibold tabular-nums whitespace-nowrap text-gray-950 dark:text-white">
                        {{ $fmt($p['valor_atualizado']) }}
                    </td>
                    <td class="px-3 py-2.5 text-xs">
                        @if($p['boleto_pagavel'])
                            <x-filament::badge color="success" size="sm">{{ $p['inter_situacao'] }}</x-filament::badge>
                        @elseif($p['inter_situacao'] === 'EXPIRADO')
                            <x-filament::badge color="danger" size="sm">EXPIRADO</x-filament::badge>
                        @else
                            <x-filament::badge color="gray" size="sm">{{ $p['inter_situacao'] }}</x-filament::badge>
                        @endif
                        @if($p['inter_emitido_em'])
                            <div class="mt-0.5 text-[11px] text-gray-500">Emit. {{ $p['inter_emitido_em'] }}</div>
                        @endif
                    </td>
                    <td class="px-3 py-2.5 text-end">
                        <div class="flex flex-wrap items-center justify-end gap-1.5">
                            @if($p['boleto_pagavel'] && $p['inter_pix'])
                                <x-filament::button size="xs" color="success" outlined @click="copiar(@js($p['inter_pix']), 'Pix Copia e Cola copiado!')">
                                    Copiar Pix
                                </x-filament::button>
                            @endif

                            @if($p['boleto_pagavel'] && $p['inter_linha'])
                                <x-filament::button size="xs" color="gray" outlined @click="copiar(@js($p['inter_linha']), 'Linha digitável copiada!')">
                                    Linha
                                </x-filament::button>
                            @endif

                            @if($p['boleto_url'] && $p['boleto_pagavel'])
                                <x-filament::button size="xs" color="gray" outlined tag="a" :href="$p['boleto_url']" target="_blank">
                                    PDF
                                </x-filament::button>
                            @endif

                            @if($p['inter_codigo'])
                                <x-filament::button size="xs" color="gray" wire:click="consultarInterParcela({{ $p['id'] }})">
                                    Consultar
                                </x-filament::button>
                            @endif

                            @if($p['precisa_atualizado'])
                                <x-filament::button size="xs" color="primary" wire:click="mountAction('gerarPixAtualizado', { contaId: {{ $p['id'] }} })">
                                    Pix/Boleto Atualizado
                                </x-filament::button>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-4 py-6 text-center text-sm text-gray-500">
                        Nenhuma parcela em atraso para este cliente.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>