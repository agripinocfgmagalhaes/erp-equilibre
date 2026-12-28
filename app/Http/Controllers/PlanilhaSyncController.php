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
        $expected = (string) config('services.planilha_sync.token', '');
        $provided = (string) ($request->header('X-Sync-Token') ?? $request->query('token', ''));

        if ($expected === '' || ! hash_equals($expected, $provided)) {
            return response()->json(['erro' => 'unauthorized'], 401);
        }

        $desde   = $request->query('desde'); // opcional: YYYY-MM-DD (filtra por updated_at)
        $empresa = Str::ascii(mb_strtolower((string) $request->query('empresa', 'equilibre')));
        $apenasMivicon = in_array($empresa, ['mivicon', 'sr_mivicon', 'srmivicon'], true);

        $query = ContaReceber::with(['projeto', 'planoConta', 'cliente', 'contaBancaria', 'contratoVenda:id,status'])
            ->when($desde, fn ($q) => $q->whereDate('updated_at', '>=', $desde))
            ->orderBy('data_vencimento')
            ->orderBy('id');

        $itens = $query->get()
            ->filter(function ($c) use ($apenasMivicon) {
                $proj  = Str::ascii(mb_strtolower((string) ($c->projeto?->nome ?? '')));
                $conta = Str::ascii(mb_strtolower((string) ($c->contaBancaria?->nome ?? '')));

                $isMivicon = str_contains($proj, 'mivicon')
                    || str_contains($proj, 'solar do atlantico')
                    || str_contains($conta, 'mivicon');

                return $apenasMivicon ? $isMivicon : ! $isMivicon;
            })
            ->flatMap(function ($c) {
                $base = [
                    'data_vencimento' => $c->data_vencimento ? $c->data_vencimento->format('d/m/Y') : '',
                    'nota'            => (string) ($c->numero_documento ?? ''),
                    'projeto'         => (string) ($c->projeto?->nome ?? ''),
                    'plano_contas'    => (string) ($c->planoConta?->nome ?? ''),
                    'cliente'         => (string) ($c->cliente?->nome ?? ''),
                    'conta'           => trim((string) ($c->contaBancaria?->nome ?? '')),
                    'boletos'         => (string) ($c->inter_nosso_numero ?? ''),
                ];

                $valorTotal    = round((float) $c->valor, 2);
                $valorRecebido = round((float) $c->valor_recebido, 2);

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
                        'entrada'                 => $valorRef,
                        'pago'                    => $pago,
                        'reclassificado_distrato' => $pago && $c->contratoVenda !== null && in_array($c->contratoVenda->status, ['distratado', 'cancelado'], true) && trim((string) ($c->numero_documento ?? '')) === '',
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
