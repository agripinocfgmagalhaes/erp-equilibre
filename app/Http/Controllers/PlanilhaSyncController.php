<?php

namespace App\Http\Controllers;

use App\Models\ContaReceber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PlanilhaSyncController extends Controller
{
    public function entradas(Request $request): JsonResponse
    {
        $expected = (string) env('PLANILHA_SYNC_TOKEN', '');
        $provided = (string) ($request->header('X-Sync-Token') ?? $request->query('token', ''));

        if ($expected === '' || ! hash_equals($expected, $provided)) {
            return response()->json(['erro' => 'unauthorized'], 401);
        }

        $desde = $request->query('desde'); // opcional: YYYY-MM-DD (filtra por updated_at)

        $query = ContaReceber::with(['projeto', 'planoConta', 'cliente', 'contaBancaria'])
            ->when($desde, fn ($q) => $q->whereDate('updated_at', '>=', $desde))
            ->orderBy('data_vencimento')
            ->orderBy('id');

        $itens = $query->get()
            ->filter(function ($c) {
                $proj  = Str::ascii(mb_strtolower((string) ($c->projeto?->nome ?? '')));
                $conta = Str::ascii(mb_strtolower((string) ($c->contaBancaria?->nome ?? '')));

                return ! str_contains($proj, 'mivicon')
                    && ! str_contains($proj, 'solar do atlantico')
                    && ! str_contains($conta, 'mivicon');
            })
            ->map(function ($c) {
                $pago = $c->status === 'recebido';
                $dataRef = ($pago && $c->data_recebimento) ? $c->data_recebimento : $c->data_vencimento;
                $valorRef = ($pago && (float) $c->valor_recebido > 0) ? (float) $c->valor_recebido : (float) $c->valor;

                return [
                    'id_erp'          => 'CR-' . $c->id,
                    'status'          => (string) $c->status,
                    'cancelado'       => $c->status === 'cancelado',
                    'data'            => $dataRef ? $dataRef->format('d/m/Y') : now()->format('d/m/Y'),
                    'data_vencimento' => $c->data_vencimento ? $c->data_vencimento->format('d/m/Y') : '',
                    'nota'            => (string) ($c->numero_documento ?? ''),
                    'projeto'         => (string) ($c->projeto?->nome ?? ''),
                    'plano_contas'    => (string) ($c->planoConta?->nome ?? ''),
                    'cliente'         => (string) ($c->cliente?->nome ?? ''),
                    'descricao'       => (string) ($c->descricao ?? ''),
                    'valor_original'  => round((float) $c->valor, 2),
                    'entrada'         => round($valorRef, 2),
                    'pago'            => $pago,
                    'conta'           => (string) ($c->contaBancaria?->nome ?? ''),
                    'boletos'         => (string) ($c->inter_nosso_numero ?? ''),
                ];
            })
            ->values();

        return response()->json([
            'gerado_em' => now()->toIso8601String(),
            'total'     => $itens->count(),
            'itens'     => $itens,
        ]);
    }
}
