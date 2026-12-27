<x-filament-panels::page>
    @php $cnt = $this->contadoresAbas; @endphp

    <x-filament::tabs label="Régua de cobrança">
        <x-filament::tabs.item
            :active="$aba === 'cobrar_hoje'"
            wire:click="setAba('cobrar_hoje')"
            icon="heroicon-o-fire"
            badge-color="danger"
        >
            Cobrar Hoje
            @if($cnt['cobrar_hoje'] > 0)
                <x-slot name="badge">{{ $cnt['cobrar_hoje'] }}</x-slot>
            @endif
        </x-filament::tabs.item>

        <x-filament::tabs.item
            :active="$aba === 'cobrar_agora'"
            wire:click="setAba('cobrar_agora')"
            icon="heroicon-o-bell-alert"
            badge-color="warning"
        >
            Todos D+3+
            @if($cnt['cobrar_agora'] > 0)
                <x-slot name="badge">{{ $cnt['cobrar_agora'] }}</x-slot>
            @endif
        </x-filament::tabs.item>

        <x-filament::tabs.item
            :active="$aba === 'd3_d29'"
            wire:click="setAba('d3_d29')"
            icon="heroicon-o-clock"
            badge-color="info"
        >
            D+3 a D+29
            @if($cnt['d3_d29'] > 0)
                <x-slot name="badge">{{ $cnt['d3_d29'] }}</x-slot>
            @endif
        </x-filament::tabs.item>

        <x-filament::tabs.item
            :active="$aba === 'protesto'"
            wire:click="setAba('protesto')"
            icon="heroicon-o-shield-exclamation"
            badge-color="danger"
        >
            D+30+ (Protesto / Pix)
            @if($cnt['protesto'] > 0)
                <x-slot name="badge">{{ $cnt['protesto'] }}</x-slot>
            @endif
        </x-filament::tabs.item>

        <x-filament::tabs.item
            :active="$aba === 'promessas'"
            wire:click="setAba('promessas')"
            icon="heroicon-o-calendar-days"
            badge-color="success"
        >
            Promessas
            @if($cnt['promessas'] > 0)
                <x-slot name="badge">{{ $cnt['promessas'] }}</x-slot>
            @endif
        </x-filament::tabs.item>

        <x-filament::tabs.item
            :active="$aba === 'compensacao'"
            wire:click="setAba('compensacao')"
            icon="heroicon-o-arrow-path"
            badge-color="gray"
        >
            Compensação (D+1–2)
            @if($cnt['compensacao'] > 0)
                <x-slot name="badge">{{ $cnt['compensacao'] }}</x-slot>
            @endif
        </x-filament::tabs.item>
    </x-filament::tabs>

    {{ $this->table }}
</x-filament-panels::page>