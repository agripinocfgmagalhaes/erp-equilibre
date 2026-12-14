<?php

namespace App\Console\Commands;

use App\Models\ConfiguracaoInter;
use App\Models\ContaBancaria;
use App\Models\LancamentoBancario;
use App\Models\User;
use App\Services\InterExtratoService;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ConferirSaldosInter extends Command
{
    protected $signature = 'financeiro:conferir-saldos {--sem-alerta : apenas mostra o resultado, sem notificar}';
    protected $description = 'Compara o saldo do sistema com o saldo real no Inter (por conta) e avisa os administradores se divergir';

    public function handle(): int
    {
        $problemas = [];

        foreach (ConfiguracaoInter::where('ativo', true)->orderBy('id')->get() as $config) {
            $conta = $config->conta_bancaria_id ? ContaBancaria::find($config->conta_bancaria_id) : null;
            $nome = $conta ? trim($conta->nome) : '#' . $config->id;
            if (! $conta) {
                $problemas[] = "{$nome}: sem conta bancária vinculada";
                continue;
            }

            try {
                $svc = (new InterExtratoService())->usar($config);
                $estavel = false;
                $inter = 0.0;
                for ($t = 1; $t <= 2 && ! $estavel; $t++) {
                    $antes = round((float) $svc->buscarSaldo()['disponivel'], 2);
                    $rc = Artisan::call('financeiro:importar-extrato', ['--dias' => 2, '--conta' => $config->id]);
                    if ($rc !== 0) {
                        throw new \RuntimeException('a importação falhou: ' . trim(substr(Artisan::output(), -200)));
                    }
                    $inter = round((float) $svc->buscarSaldo()['disponivel'], 2);
                    $estavel = abs($antes - $inter) < 0.005;
                    if (! $estavel && $t < 2) {
                        sleep(20);
                    }
                }
                if (! $estavel) {
                    $this->warn("{$nome}: saldo do Inter em movimento, conferência adiada");
                    continue;
                }

                $sistema = $this->saldoSistema($conta);
                $dif = round($sistema - $inter, 2);
                $this->line(sprintf('%s: sistema %s | Inter %s | diferença %s', $nome, $this->fmt($sistema), $this->fmt($inter), $this->fmt($dif)));
                if (abs($dif) >= 0.01) {
                    $problemas[] = sprintf('%s: sistema R$ %s x Inter R$ %s (diferença R$ %s)', $nome, $this->fmt($sistema), $this->fmt($inter), $this->fmt($dif));
                }
            } catch (\Throwable $e) {
                $problemas[] = "{$nome}: não foi possível conferir (" . mb_substr($e->getMessage(), 0, 160) . ')';
            }
        }

        if (! $this->option('sem-alerta')) {
            $admins = User::role(['admin', 'super_admin'])->get();
            if ($problemas) {
                Cache::forever('conferencia_saldo_alerta', true);
                Log::warning('Conferência de saldo com problema', $problemas);
                Notification::make()->title('Conferência de saldo: atenção')->body(implode("\n", $problemas))->danger()->sendToDatabase($admins);
            } elseif (Cache::pull('conferencia_saldo_alerta')) {
                Notification::make()->title('Conferência de saldo normalizada')->body('Os saldos do sistema voltaram a bater com o Inter.')->success()->sendToDatabase($admins);
            }
        }

        foreach ($problemas as $p) {
            $this->error($p);
        }

        return $problemas ? self::FAILURE : self::SUCCESS;
    }

    private function saldoSistema(ContaBancaria $conta): float
    {
        $q = LancamentoBancario::where('conta_bancaria_id', $conta->id)->whereIn('origem', ['extrato_inter', 'manual', 'transferencia']);

        return round((float) $conta->saldo_inicial + (float) (clone $q)->where('tipo', 'entrada')->sum('valor') - (float) (clone $q)->where('tipo', 'saida')->sum('valor'), 2);
    }

    private function fmt(float $v): string
    {
        return number_format($v, 2, ',', '.');
    }
}
