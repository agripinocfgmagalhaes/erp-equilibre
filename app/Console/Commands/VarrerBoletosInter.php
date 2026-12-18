<?php

namespace App\Console\Commands;

use App\Models\ContaReceber;
use App\Services\InterBoletoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class VarrerBoletosInter extends Command
{
    protected $signature = 'boletos:varrer-inter {--limite=150 : Maximo de titulos por execucao}';
    protected $description = 'Reconsulta no Banco Inter todos os boletos emitidos ainda em aberto/vencido/parcial para capturar baixas perdidas pelo webhook';

    public function handle(InterBoletoService $service): int
    {
        $titulos = ContaReceber::whereNotNull('inter_codigo_solicitacao')
            ->whereNotIn('status', ['recebido', 'cancelado'])
            ->whereNotIn('inter_situacao', ['RECEBIDO', 'CANCELADO', 'EXPIRADO'])
            ->orderBy('data_vencimento')
            ->limit((int) $this->option('limite'))
            ->get();

        if ($titulos->isEmpty()) {
            $this->info('Nenhum boleto pendente de verificacao.');
            return self::SUCCESS;
        }

        $this->info("Verificando {$titulos->count()} boleto(s) no Inter...");
        $baixados = 0;
        $atualizados = 0;
        $erros = 0;

        foreach ($titulos as $titulo) {
            try {
                $statusAntes = $titulo->status;
                $service->consultar($titulo);
                $titulo->refresh();

                if ($statusAntes !== 'recebido' && $titulo->status === 'recebido') {
                    $baixados++;
                    $this->info("BAIXADO: #{$titulo->id} ({$titulo->descricao})");
                } else {
                    $atualizados++;
                }
                usleep(250000); // 250ms entre chamadas para respeitar rate-limit da API Inter
            } catch (\Throwable $e) {
                $erros++;
                Log::warning("boletos:varrer-inter erro no titulo #{$titulo->id}: " . $e->getMessage());
            }
        }

        $this->info("Concluido: {$baixados} baixado(s), {$atualizados} consultado(s), {$erros} erro(s).");
        return self::SUCCESS;
    }
}
