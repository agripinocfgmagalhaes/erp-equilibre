<?php

namespace App\Console\Commands;

use App\Models\ContaReceber;
use App\Services\InterBoletoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class VarrerBoletosInter extends Command
{
    protected $signature = 'boletos:varrer-inter {--limite=150 : Maximo de titulos por execucao}';
    protected $description = 'Reconsulta no Banco Inter boletos em aberto para atualizar situacao, nosso numero e txid (sem dar baixa financeira)';

    public function handle(InterBoletoService $service): int
    {
        $titulos = ContaReceber::whereNotNull('inter_codigo_solicitacao')
            ->whereNotIn('status', ['recebido', 'cancelado'])
            ->where(function ($q) {
                $q->whereNull('inter_situacao')
                  ->orWhereNotIn('inter_situacao', ['RECEBIDO', 'CANCELADO', 'EXPIRADO'])
                  ->orWhereNull('inter_txid');
            })
            ->orderBy('data_vencimento')
            ->limit((int) $this->option('limite'))
            ->get();

        if ($titulos->isEmpty()) {
            $this->info('Nenhum boleto pendente de verificacao.');
            return self::SUCCESS;
        }

        $this->info("Verificando {$titulos->count()} boleto(s) no Inter...");
        $recebidosInter = 0;
        $atualizados = 0;
        $erros = 0;

        foreach ($titulos as $titulo) {
            try {
                $situacaoAntes = (string) ($titulo->inter_situacao ?? '');
                $service->consultar($titulo);
                $titulo->refresh();

                if ($situacaoAntes !== 'RECEBIDO' && $titulo->inter_situacao === 'RECEBIDO') {
                    $recebidosInter++;
                    $this->info("RECEBIDO NO INTER (aguardando extrato): #{$titulo->id} ({$titulo->descricao})");
                } else {
                    $atualizados++;
                }
                usleep(250000); // 250ms entre chamadas para respeitar rate-limit da API Inter
            } catch (\Throwable $e) {
                $erros++;
                Log::warning("boletos:varrer-inter erro no titulo #{$titulo->id}: " . $e->getMessage());
            }
        }

        $this->info("Concluido: {$recebidosInter} marcado(s) RECEBIDO no Inter, {$atualizados} consultado(s), {$erros} erro(s).");
        return self::SUCCESS;
    }
}
