<?php

namespace App\Console\Commands;

use App\Models\ContaReceber;
use App\Models\User;
use App\Services\InterBoletoService;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class EmitirBoletosProximos extends Command
{
    protected $signature = 'boletos:emitir-proximos
        {--dias=20 : Janela em dias a partir de hoje}
        {--dry-run : Apenas simula e lista os títulos sem emitir no Inter}';

    protected $description = 'Emite boletos no Banco Inter para contas a receber em aberto com vencimento nos próximos N dias';

    public function handle(InterBoletoService $inter): int
    {
        $dias = max(1, (int) $this->option('dias'));
        $dryRun = (bool) $this->option('dry-run');

        $hoje = Carbon::today('America/Fortaleza');
        $limite = $hoje->copy()->addDays($dias);

        $contas = ContaReceber::query()
            ->with(['cliente', 'contratoVenda'])
            ->where('status', 'aberto')
            ->where('emitir_boleto_automatico', true)
            ->whereNull('inter_codigo_solicitacao')
            ->where('valor', '>', 0)
            ->whereBetween('data_vencimento', [$hoje->toDateString(), $limite->toDateString()])
            ->orderBy('data_vencimento')
            ->orderBy('id')
            ->get();

        $this->info(sprintf(
            'Janela: %s até %s (%d dias) | Encontrados: %d%s',
            $hoje->format('d/m/Y'),
            $limite->format('d/m/Y'),
            $dias,
            $contas->count(),
            $dryRun ? ' [DRY-RUN]' : ''
        ));

        if ($contas->isEmpty()) {
            return self::SUCCESS;
        }

        $emitidos = 0;
        $ignorados = 0;
        $erros = 0;
        $linhas = [];
        $alertas = [];

        foreach ($contas as $conta) {
            $clienteNome = (string) ($conta->cliente?->nome ?? 'Sem cliente');
            $vencFmt = $conta->data_vencimento?->format('d/m/Y') ?? '-';
            $valorFmt = 'R$ ' . number_format((float) $conta->valor, 2, ',', '.');
            $motivoIgnorar = null;

            if (empty($conta->cliente?->cpf)) {
                $motivoIgnorar = 'Cliente sem CPF/CNPJ';
                $alertas[] = "#{$conta->id} ({$clienteNome}, venc. {$vencFmt}): Cliente sem CPF/CNPJ.";
            } elseif (
                $conta->contratoVenda
                && in_array(strtolower((string) $conta->contratoVenda->status), ['cancelado', 'distratado', 'rescindido'], true)
            ) {
                $motivoIgnorar = 'Contrato ' . $conta->contratoVenda->status;
            }

            if ($motivoIgnorar !== null) {
                $ignorados++;
                $linhas[] = [
                    $conta->id,
                    $vencFmt,
                    mb_substr($clienteNome, 0, 28),
                    $valorFmt,
                    "IGNORADO ({$motivoIgnorar})",
                ];
                continue;
            }

            if ($dryRun) {
                $emitidos++;
                $linhas[] = [
                    $conta->id,
                    $vencFmt,
                    mb_substr($clienteNome, 0, 28),
                    $valorFmt,
                    'PRONTO PARA EMITIR',
                ];
                continue;
            }

            try {
                $inter->emitir($conta);
                $emitidos++;
                $linhas[] = [
                    $conta->id,
                    $vencFmt,
                    mb_substr($clienteNome, 0, 28),
                    $valorFmt,
                    'EMITIDO',
                ];
                usleep(300000);
            } catch (\Throwable $e) {
                $erros++;
                $msgErro = mb_substr($e->getMessage(), 0, 140);
                $alertas[] = "#{$conta->id} ({$clienteNome}, venc. {$vencFmt}): {$msgErro}";
                $linhas[] = [
                    $conta->id,
                    $vencFmt,
                    mb_substr($clienteNome, 0, 28),
                    $valorFmt,
                    'ERRO: ' . mb_substr($e->getMessage(), 0, 80),
                ];
            }
        }

        $this->table(['ID', 'Vencimento', 'Cliente', 'Valor', 'Status'], $linhas);
        $this->info("Resumo: {$emitidos} " . ($dryRun ? 'pronto(s)' : 'emitido(s)') . ", {$ignorados} ignorado(s), {$erros} erro(s).");

        if (! $dryRun && ! empty($alertas)) {
            Log::warning('Emissão automática de boletos com pendências/erros', $alertas);
            $admins = User::role(['admin', 'super_admin'])->get();
            if ($admins->isNotEmpty()) {
                $resumo = array_slice($alertas, 0, 8);
                if (count($alertas) > 8) {
                    $resumo[] = '... e mais ' . (count($alertas) - 8) . ' ocorrência(s). Veja boletos-emissao-cron.log.';
                }
                Notification::make()
                    ->title('Emissão automática de boletos: atenção (' . count($alertas) . ')')
                    ->body(implode("\n", $resumo))
                    ->danger()
                    ->sendToDatabase($admins);
            }
        }

        return $erros > 0 ? self::FAILURE : self::SUCCESS;
    }
}
