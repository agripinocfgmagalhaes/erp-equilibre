<?php

namespace App\Jobs;

use App\Models\ContaReceber;
use App\Services\InterBoletoService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class CancelarBoletoInterJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300, 900];

    public function __construct(
        public int $contaReceberId,
        public string $motivo = 'PAGODIRETOAOCREDOR',
    ) {}

    public function handle(InterBoletoService $interService): void
    {
        $conta = ContaReceber::find($this->contaReceberId);

        if (! $conta
            || ! $conta->inter_codigo_solicitacao
            || in_array($conta->inter_situacao, ['RECEBIDO', 'CANCELADO', 'EXPIRADO'], true)) {
            return;
        }

        try {
            $interService->cancelar($conta, $this->motivo);
            $conta->update(['inter_situacao' => 'CANCELADO']);
            Log::info("Boleto {$conta->inter_codigo_solicitacao} cancelado automaticamente via fila após quitação do título #{$conta->id}.");
        } catch (\Throwable $e) {
            $msg = $e->getMessage();

            if (str_contains($msg, 'RECEBIDO')) {
                $conta->update(['inter_situacao' => 'RECEBIDO']);
                return;
            }

            if (str_contains($msg, 'CANCELADO')) {
                $conta->update(['inter_situacao' => 'CANCELADO']);
                return;
            }

            if (str_contains($msg, 'EXPIRADO')) {
                $conta->update(['inter_situacao' => 'EXPIRADO']);
                return;
            }

            Log::warning("Falha ao cancelar boleto {$conta->inter_codigo_solicitacao} do título #{$conta->id} na fila: {$msg}");
            throw $e;
        }
    }
}
