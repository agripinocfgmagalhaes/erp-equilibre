<?php

namespace App\Console\Commands;

use App\Models\ContaReceber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SincronizarEntradasPlanilha extends Command
{
    protected $signature = 'planilha:sync-entradas';
    protected $description = 'Sincroniza contas a receber em lote para a planilha CONTROLE GERAL';

    private const WEBHOOK_URL = 'https://script.google.com/macros/s/AKfycbx2SuTvNArSBUkkwCrvppO99M7bjkmwLSw8GufKzKq6fhnfuQB2jIWhMwwnMaQdNaMiZA/exec';
    private const TOKEN_ERP   = 'Equilibre2026!';

    public function handle(): int
    {
        $contas = ContaReceber::with(['projeto', 'planoConta', 'cliente', 'contaBancaria'])
            ->where('status', '!=', 'cancelado')
            ->where(function ($q) {
                $q->whereIn('status', ['aberto', 'vencido', 'parcial'])
                  ->orWhere(function ($q2) {
                      $q2->where('status', 'recebido')
                         ->whereDate('updated_at', '>=', now()->subDays(2)->toDateString());
                  });
            })
            ->orderBy('data_vencimento')
            ->get()
            ->filter(function ($c) {
                $proj  = Str::ascii(mb_strtolower((string) ($c->projeto?->nome ?? '')));
                $conta = Str::ascii(mb_strtolower((string) ($c->contaBancaria?->nome ?? '')));
                return ! str_contains($proj, 'mivicon')
                    && ! str_contains($proj, 'solar do atlantico')
                    && ! str_contains($conta, 'mivicon');
            })
            ->values();

        $this->info("Sincronizando {$contas->count()} títulos em pacotes de 100...");

        foreach ($contas->chunk(100) as $idx => $lote) {
            $itens = $lote->map(function ($c) {
                $pago = $c->status === 'recebido';
                $dataRef = ($pago && $c->data_recebimento) ? $c->data_recebimento : $c->data_vencimento;
                $valorRef = ($pago && (float) $c->valor_recebido > 0) ? (float) $c->valor_recebido : (float) $c->valor;

                return [
                    'id_erp'          => 'CR-' . $c->id,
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
            })->values()->all();

            $resp = Http::timeout(45)->post(self::WEBHOOK_URL, [
                'token' => self::TOKEN_ERP,
                'itens' => $itens,
            ]);

            $this->line('Pacote ' . ($idx + 1) . ': ' . $resp->body());
        }

        return self::SUCCESS;
    }
}
