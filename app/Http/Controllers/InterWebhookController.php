<?php

namespace App\Http\Controllers;

use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Services\InterBoletoService;
use App\Services\InterPixPagamentoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class InterWebhookController extends Controller
{
    public function receber(Request $request, ?string $token = null): JsonResponse
    {
        $expected = (string) config('inter.webhook_token', env('INTER_WEBHOOK_TOKEN', ''));
        $provided = (string) ($token ?? $request->query('token') ?? $request->header('X-Webhook-Token', ''));

        if ($expected === '' || ! hash_equals($expected, $provided)) {
            Log::warning('Webhook Inter bloqueado: token ausente ou invalido', ['ip' => $request->ip()]);
            return response()->json(['status' => 'unauthorized'], 401);
        }

        $payload = $request->all();
        Log::info('Webhook Inter recebido', ['payload' => $payload]);

        // API v3 do Inter pode enviar uma lista de eventos ou um objeto unico
        $eventos = array_is_list($payload) ? $payload : [$payload];
        $processados = 0;

        foreach ($eventos as $evento) {
            if (! is_array($evento)) {
                continue;
            }

            $codigoSolicitacao = $evento['codigoSolicitacao'] ?? null;
            $e2eId = $evento['endToEndId'] ?? $evento['e2eId'] ?? null;

            if ($codigoSolicitacao) {
                $conta = ContaReceber::where('inter_codigo_solicitacao', $codigoSolicitacao)->first();
                if ($conta) {
                    try {
                        if (! empty($evento['txid']) && $conta->inter_txid !== (string) $evento['txid']) {
                            $conta->update(['inter_txid' => (string) $evento['txid']]);
                        }
                        app(InterBoletoService::class)->consultar($conta);
                        $processados++;
                    } catch (\Throwable $e) {
                        Log::error("Erro ao processar webhook cobranca ({$codigoSolicitacao}): " . $e->getMessage());
                    }
                    continue;
                }
            }

            $idPix = $e2eId ?? $codigoSolicitacao;
            if ($idPix) {
                $conta = ContaPagar::where('inter_pix_e2e_id', $idPix)->first();
                if ($conta) {
                    try {
                        app(InterPixPagamentoService::class)->consultar($conta);
                        $processados++;
                    } catch (\Throwable $e) {
                        Log::error("Erro ao processar webhook pix pagamento ({$idPix}): " . $e->getMessage());
                    }
                }
            }
        }

        return response()->json([
            'status' => $processados > 0 ? 'ok' : 'ignorado - conta nao encontrada',
            'processados' => $processados,
        ]);
    }
}
