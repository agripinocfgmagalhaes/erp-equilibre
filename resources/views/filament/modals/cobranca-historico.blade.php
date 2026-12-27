<div class="mb-4">
    <div class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
        Últimas interações registradas ({{ $historico->count() }})
    </div>

    <div class="max-h-56 overflow-y-auto divide-y divide-gray-200 rounded-xl border border-gray-200 bg-gray-50/50 dark:divide-white/10 dark:border-white/10 dark:bg-white/5">
        @forelse($historico as $h)
            <div class="px-3 py-2 text-xs">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="font-semibold text-gray-900 dark:text-white">
                        {{ $h->created_at?->timezone('America/Fortaleza')->format('d/m/Y H:i') }}
                    </span>
                    <span class="text-gray-500">• {{ $h->user?->name ?? 'Sistema' }} • {{ $h->canalLabel() }}</span>
                    <x-filament::badge color="gray" size="sm">{{ $h->resultadoLabel() }}</x-filament::badge>
                    @if($h->data_promessa)
                        <x-filament::badge color="success" size="sm">
                            Promessa: {{ $h->data_promessa->format('d/m/Y') }}
                            @if($h->valor_prometido)
                                (R$ {{ number_format((float) $h->valor_prometido, 2, ',', '.') }})
                            @endif
                        </x-filament::badge>
                    @endif
                </div>
                @if($h->observacao)
                    <div class="mt-1 text-gray-600 dark:text-gray-300">{{ $h->observacao }}</div>
                @endif
            </div>
        @empty
            <div class="px-3 py-4 text-center text-xs text-gray-500">
                Nenhuma interação registrada ainda para este cliente.
            </div>
        @endforelse
    </div>
</div>