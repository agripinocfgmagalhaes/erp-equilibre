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
            ->flatMap(function ($c) {
                $base = [
                    'data_vencimento' => $c->data_vencimento ? $c->data_vencimento->format('d/m/Y') : '',
                    'nota'            => (string) ($c->numero_documento ?? ''),
                    'projeto'         => (string) ($c->projeto?->nome ?? ''),
                    'plano_contas'    => (string) ($c->planoConta?->nome ?? ''),
                    'cliente'         => (string) ($c->cliente?->nome ?? ''),
                    'conta'           => (string) ($c->contaBancaria?->nome ?? ''),
                    'boletos'         => (string) ($c->inter_nosso_numero ?? ''),
                ];

                $valorTotal    = round((float) $c->valor, 2);
                $valorRecebido = round((float) $c->valor_recebido, 2);
                $saldo         = round($valorTotal - $valorRecebido, 2);

                // Recebimento parcial: divide em P1 (recebido) + P2 (saldo em aberto)
                if ($c->status === 'parcial' && $valorRecebido > 0 && $saldo > 0.01) {
                    $dataRec  = $c->data_recebimento
                        ? $c->data_recebimento->format('d/m/Y')
                        : ($c->data_vencimento ? $c->data_vencimento->format('d/m/Y') : now()->format('d/m/Y'));
                    $dataVenc = $c->data_vencimento ? $c->data_vencimento->format('d/m/Y') : now()->format('d/m/Y');
                    $desc     = (string) ($c->descricao ?? '');

                    return [
                        // Remove eventual linha antiga inteira em aberto para não duplicar
                        array_merge($base, [
                            'id_erp'         => 'CR-' . $c->id,
                            'status'         => 'parcial',
                            'cancelado'      => true,
                            'data'           => $dataVenc,
                            'descricao'      => $desc,
                            'valor_original' => $valorTotal,
                            'entrada'        => $valorTotal,
                            'pago'           => false,
                        ]),
                        // Parte 1: valor já recebido
                        array_merge($base, [
                            'id_erp'         => 'CR-' . $c->id . '-P1',
                            'status'         => 'recebido',
                            'cancelado'      => false,
                            'data'           => $dataRec,
                            'descricao'      => $desc . ' (Parcial - Recebido)',
                            'valor_original' => $valorRecebido,
                            'entrada'        => $valorRecebido,
                            'pago'           => true,
                        ]),
                        // Parte 2: saldo restante em aberto
                        array_merge($base, [
                            'id_erp'         => 'CR-' . $c->id . '-P2',
                            'status'         => 'aberto',
                            'cancelado'      => false,
                            'data'           => $dataVenc,
                            'descricao'      => $desc . ' (Parcial - Saldo)',
                            'valor_original' => $saldo,
                            'entrada'        => $saldo,
                            'pago'           => false,
                        ]),
                    ];
                }

                $pago     = $c->status === 'recebido';
                $dataRef  = ($pago && $c->data_recebimento) ? $c->data_recebimento : $c->data_vencimento;
                $valorRef = ($pago && $valorRecebido > 0) ? $valorRecebido : $valorTotal;

                return [
                    array_merge($base, [
                        'id_erp'         => 'CR-' . $c->id,
                        'status'         => (string) $c->status,
                        'cancelado'      => $c->status === 'cancelado',
                        'data'           => $dataRef ? $dataRef->format('d/m/Y') : now()->format('d/m/Y'),
                        'descricao'      => (string) ($c->descricao ?? ''),
                        'valor_original' => $valorTotal,
                        'entrada'        => $valorRef,
                        'pago'           => $pago,
                    ]),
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
