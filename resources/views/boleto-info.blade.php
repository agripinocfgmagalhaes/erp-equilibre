<div class="space-y-4 p-2">
    <div>
        <span class="font-semibold">Situação:</span> {{ $conta->inter_situacao }}
    </div>
    <div>
        <span class="font-semibold">Linha digitável:</span>
        <div style="font-family: monospace; font-size: 13px; word-break: break-all; overflow-wrap: anywhere; background: #f1f5f9; padding: 8px 10px; border-radius: 6px; margin-top: 4px; user-select: all;">{{ $conta->inter_linha_digitavel }}</div>
    </div>
    @if($conta->inter_pix_copia_cola)
    <div>
        <span class="font-semibold">PIX Copia e Cola:</span>
        <div style="font-family: monospace; font-size: 12px; word-break: break-all; overflow-wrap: anywhere; background: #f1f5f9; padding: 8px 10px; border-radius: 6px; margin-top: 4px; user-select: all;">{{ $conta->inter_pix_copia_cola }}</div>
    </div>
    @endif
</div>
