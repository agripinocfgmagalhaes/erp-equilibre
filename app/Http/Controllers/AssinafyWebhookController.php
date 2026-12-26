<?php

namespace App\Http\Controllers;

use App\Models\AssinafyDocumento;
use App\Models\AssinafyEnvio;
use App\Services\AssinafyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AssinafyWebhookController extends Controller
{
    public function receber(Request $request, ?string $token = null): JsonResponse
    {
        $expectedToken = (string) config('assinafy.webhook_token', '');
        $providedToken = (string) ($token ?? $request->query('token') ?? $request->header('X-Webhook-Token', ''));

        if ($expectedToken !== '' && ! hash_equals($expectedToken, $providedToken)) {
            Log::warning('Webhook Assinafy bloqueado: token inválido', ['ip' => $request->ip()]);
            return response()->json(['status' => 'unauthorized'], 401);
        }

        $payload = $request->all();
        $evento = mb_strtolower((string) ($payload['event'] ?? $payload['type'] ?? $payload['event_type'] ?? 'desconhecido'));

        Log::info('Webhook Assinafy recebido', [
            'evento' => $evento,
            'payload' => $payload,
        ]);

        $documentId = $payload['object']['id']
            ?? $payload['document']['id']
            ?? $payload['data']['document_id']
            ?? $payload['data']['id']
            ?? $payload['document_id']
            ?? null;

        $envelopeId = $payload['envelope']['id']
            ?? $payload['data']['envelope_id']
            ?? $payload['envelope_id']
            ?? null;

        $doc = $documentId
            ? AssinafyDocumento::where('assinafy_document_id', (string) $documentId)->first()
            : null;

        $envio = $doc?->envio;
        if (! $envio && $envelopeId) {
            $envio = AssinafyEnvio::where('assinafy_envelope_id', (string) $envelopeId)->first();
        }

        if (! $envio) {
            return response()->json(['status' => 'ignorado - documento nao encontrado']);
        }

        $signerEmail = mb_strtolower(trim((string) (
            $payload['subject']['email']
            ?? $payload['signer']['email']
            ?? $payload['data']['signer']['email']
            ?? $payload['object']['signer']['email']
            ?? ''
        )));

        $signatarios = $envio->signatarios_json ?? [];
        if ($signerEmail !== '') {
            foreach ($signatarios as $idx => $sig) {
                if (mb_strtolower((string) ($sig['email'] ?? '')) === $signerEmail) {
                    if (str_contains($evento, 'viewed')) {
                        $signatarios[$idx]['visualizado_em'] = $signatarios[$idx]['visualizado_em'] ?? now()->toIso8601String();
                    } elseif (str_contains($evento, 'signed')) {
                        $signatarios[$idx]['assinado_em'] = now()->toIso8601String();
                    } elseif (str_contains($evento, 'reject') || str_contains($evento, 'declin')) {
                        $signatarios[$idx]['recusado_em'] = now()->toIso8601String();
                    }
                }
            }
        }

        $envio->update([
            'signatarios_json' => $signatarios,
            'ultimo_evento_em' => now(),
            'ultimo_evento_tipo' => $evento,
        ]);

        if ($doc) {
            $novoStatusDoc = $doc->status;
            if (str_contains($evento, 'viewed') && in_array($doc->status, ['pendente', 'enviado'], true)) {
                $novoStatusDoc = 'visualizado';
            } elseif (str_contains($evento, 'reject') || str_contains($evento, 'declin')) {
                $novoStatusDoc = 'recusado';
            } elseif (str_contains($evento, 'cancel')) {
                $novoStatusDoc = 'cancelado';
            } elseif (str_contains($evento, 'ready') || str_contains($evento, 'certificat') || str_contains($evento, 'completed')) {
                $novoStatusDoc = 'assinado';
            }

            $doc->update([
                'status' => $novoStatusDoc,
                'ultimo_payload_json' => $payload,
            ]);
        }

        // Em eventos de assinatura ou conclusão, sincroniza com a API e baixa o PDF certificado
        if (str_contains($evento, 'signed') || str_contains($evento, 'ready') || str_contains($evento, 'completed') || str_contains($evento, 'certificat')) {
            try {
                app(AssinafyService::class)->sincronizarEnvio($envio);
            } catch (\Throwable $e) {
                Log::error("Assinafy webhook: erro ao sincronizar envio #{$envio->id}: " . $e->getMessage());
                $envio->recalcularStatus();
            }
        } else {
            $envio->recalcularStatus();
        }

        return response()->json(['status' => 'ok', 'envio_id' => $envio->id]);
    }
}