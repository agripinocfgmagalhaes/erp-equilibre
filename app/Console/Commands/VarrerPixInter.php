<?php

namespace App\Console\Commands;

use App\Models\ContaPagar;
use App\Services\InterPixPagamentoService;
use Illuminate\Console\Command;

class VarrerPixInter extends Command
{
    protected $signature = 'pix:varrer-inter';
    protected $description = 'Reconsulta na API do Inter os pagamentos Pix enviados ainda aguardando aprovação ou liquidação';

    public function handle(): int
    {
        $pendentes = ContaPagar::whereNotNull('inter_pix_e2e_id')
            ->whereNotIn('status', ['pago', 'cancelado'])
            ->where(function ($q) {
                $q->whereNull('inter_pix_status')
                  ->orWhereNotIn('inter_pix_status', InterPixPagamentoService::STATUS_TERMINAIS);
            })
            ->orderBy('id')
            ->get();

        if ($pendentes->isEmpty()) {
            $this->info('Nenhum Pix pendente para verificar.');
            return self::SUCCESS;
        }

        $service = app(InterPixPagamentoService::class);
        $ok = 0;
        $erros = 0;

        foreach ($pendentes as $conta) {
            try {
                $service->consultar($conta);
                $conta->refresh();
                $this->line("#{$conta->id} -> {$conta->inter_pix_status} (título: {$conta->status})");
                $ok++;
            } catch (\Throwable $e) {
                report($e);
                $this->error("#{$conta->id} falhou: " . $e->getMessage());
                $erros++;
            }
        }

        $this->info("Concluído: {$ok} verificado(s), {$erros} erro(s).");

        return $erros > 0 && $ok === 0 ? self::FAILURE : self::SUCCESS;
    }
}