<?php
namespace App\Console\Commands;

use App\Models\ConfiguracaoInter;
use App\Models\ContaBancaria;
use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\LancamentoBancario;
use App\Services\InterExtratoService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ImportarExtratoInter extends Command
{
    protected $signature = 'financeiro:importar-extrato {--dias=7} {--conta= : ID da conta Inter (padrao: todas as ativas)}';
    protected $description = 'Importa o extrato das contas Inter ativas para lancamentos_bancarios e tenta conciliar automaticamente';

    public function handle(InterExtratoService $service): int
    {
        $dataInicio = now()->subDays((int) $this->option('dias'))->format('Y-m-d');
        $dataFim = now()->format('Y-m-d');
        $padraoId = (int) ConfiguracaoInter::atual()->id;

        $contas = ConfiguracaoInter::where('ativo', true)
            ->when($this->option('conta'), fn ($q, $id) => $q->where('id', $id))
            ->orderBy('id')->get();

        if ($contas->isEmpty()) {
            $this->error('Nenhuma conta Inter ativa encontrada.');
            return self::FAILURE;
        }

        $falhas = 0;
        foreach ($contas as $config) {
            $nome = $config->apelido ?: '#' . $config->id;
            $contaBancaria = $config->conta_bancaria_id ? ContaBancaria::find($config->conta_bancaria_id) : null;

            if (!$contaBancaria) {
                $this->error("[{$nome}] sem ContaBancaria vinculada. Configure em Configuracoes > Contas Inter.");
                $falhas++;
                continue;
            }
            if (!$config->configurado()) {
                $this->error("[{$nome}] credenciais incompletas.");
                $falhas++;
                continue;
            }

            try {
                $this->info("[{$nome}] importando {$dataInicio} a {$dataFim}");
                $this->importar($service->usar($config), $config, $contaBancaria, $dataInicio, $dataFim, (int) $config->id === $padraoId);
            } catch (\Throwable $e) {
                $this->error("[{$nome}] falhou: " . $e->getMessage());
                $falhas++;
            }
        }

        return $falhas ? self::FAILURE : self::SUCCESS;
    }

    private function importar(InterExtratoService $service, ConfiguracaoInter $config, ContaBancaria $contaBancaria, string $dataInicio, string $dataFim, bool $ehPadrao): void
    {
        $resposta = $service->buscarExtrato($dataInicio, $dataFim);
        $transacoes = $resposta['transacoes'] ?? $resposta;

        // contas que nao sao a padrao entram no hash: evita colisao entre transacoes identicas de contas diferentes
        $sal = $ehPadrao ? '' : $config->id . '|';
        $novos = 0; $conciliadosAuto = 0; $duplicados = 0;

        $ocorr = [];
        foreach ($transacoes as $t) {
            $base = md5($sal . ($t['dataEntrada'] ?? '') . '|' . ($t['tipoTransacao'] ?? '') . '|' . ($t['tipoOperacao'] ?? '') . '|' . ($t['valor'] ?? '') . '|' . ($t['descricao'] ?? ''));
            $chave = ($t['dataEntrada'] ?? '') . '|' . ($t['tipoOperacao'] ?? '') . '|' . ($t['valor'] ?? '') . '|' . ($t['descricao'] ?? '');
            $ocorr[$chave] = ($ocorr[$chave] ?? 0) + 1;
            $n = $ocorr[$chave];
            $hash = $n === 1 ? $base : md5($base . '#' . $n);

            if (LancamentoBancario::where('inter_transacao_id', $hash)->exists()
                || LancamentoBancario::where('origem', 'extrato_inter')
                    ->where('conta_bancaria_id', $contaBancaria->id)
                    ->where('tipo', ($t['tipoOperacao'] ?? '') === 'C' ? 'entrada' : 'saida')
                    ->whereDate('data', $t['dataEntrada'] ?? now()->toDateString())
                    ->where('valor', number_format((float) ($t['valor'] ?? 0), 2, '.', ''))
                    ->where('descricao', $t['descricao'] ?? ($t['titulo'] ?? 'Lancamento Inter'))
                    ->count() >= $n) {
                $duplicados++;
                continue;
            }

            $tipo = ($t['tipoOperacao'] ?? '') === 'C' ? 'entrada' : 'saida';
            $valor = (float) ($t['valor'] ?? 0);
            $data = $t['dataEntrada'] ?? now()->toDateString();

            // Ja foi dado baixa manual (sem extrato) para esse valor/data? Nao cria pendente duplicado: vincula na linha real do extrato.
            $espelho = LancamentoBancario::whereIn('origem', ['conta_receber', 'conta_pagar'])
                ->where('conta_bancaria_id', $contaBancaria->id)
                ->where('tipo', $tipo)
                ->where('valor', $valor)
                ->whereBetween('data', [now()->parse($data)->subDays(5), now()->parse($data)->addDays(5)])
                ->first();

            $lancamento = new LancamentoBancario([
                'conta_bancaria_id' => $contaBancaria->id,
                'tipo' => $tipo,
                'descricao' => $t['descricao'] ?? ($t['titulo'] ?? 'Lancamento Inter'),
                'valor' => $valor,
                'data' => $data,
                'origem' => 'extrato_inter',
                'inter_transacao_id' => $hash,
                'conciliado' => (bool) $espelho,
                'conciliado_em' => $espelho ? now() : null,
                'origem_id' => $espelho?->origem_id,
            ]);
            $lancamento->inter_conta_id = $config->id;
            $lancamento->save();
            $novos++;

            if ($espelho) {
                $espelho->delete();
                $conciliadosAuto++;
                continue;
            }

            if (($t['tipoOperacao'] ?? '') === 'D' && ($t['tipoTransacao'] ?? '') === 'PIX') {
                $candidatos = ContaPagar::whereNotNull('inter_pix_e2e_id')
                    ->where('inter_conta_id', $config->id)
                    ->whereDate('inter_pix_enviado_em', $lancamento->data)
                    ->where('valor', $lancamento->valor)
                    ->get()->reject(fn ($c) => LancamentoBancario::tituloCoberto('saida', $c, $lancamento->id))->values();

                if ($candidatos->count() === 1) {
                    $conta = $candidatos->first();
                    $lancamento->update(['conciliado' => true, 'conciliado_em' => now(), 'origem_id' => $conta->id]);
                    if ($conta->status !== 'pago') {
                        $conta->darBaixa($lancamento->valor, $lancamento->data);
                    }
                    $conta->update(['conciliado_bancariamente' => true]);
                    $conciliadosAuto++;
                }
            }

            if (($t['tipoOperacao'] ?? '') === 'C') {
                $porBoleto = null;
                if (preg_match('/^RECEBIMENTO TITULO.*?(\d+)\s*$/', (string) $lancamento->descricao, $mb)) {
                    $doc = ltrim($mb[1], '0');
                    if ($doc !== '') {
                        $porBoleto = ContaReceber::where('status', '!=', 'cancelado')
                            ->whereRaw("TRIM(LEADING '0' FROM inter_nosso_numero) = ?", [$doc])->first();
                        if ($porBoleto && LancamentoBancario::tituloCoberto('entrada', $porBoleto, $lancamento->id)) $porBoleto = null;
                    }
                }
                $candidatos = $porBoleto ? collect([$porBoleto]) : (ContaReceber::where('status', '!=', 'cancelado')
                    ->where('valor', $lancamento->valor)
                    ->whereBetween('data_vencimento', [
                        Carbon::parse($lancamento->data)->subDays(5),
                        Carbon::parse($lancamento->data)->addDays(5),
                    ])
                    ->where(function ($q) use ($config, $contaBancaria, $ehPadrao) {
                        $q->where('inter_conta_id', $config->id)
                          ->orWhere('conta_bancaria_id', $contaBancaria->id);
                        if ($ehPadrao) {
                            $q->orWhere(fn ($w) => $w->whereNull('inter_conta_id')->whereNull('conta_bancaria_id'));
                        }
                    })
                    ->get()->reject(fn ($c) => LancamentoBancario::tituloCoberto('entrada', $c, $lancamento->id))->values());

                if ($candidatos->count() !== 1 && ($t['tipoTransacao'] ?? '') === 'PIX') {
                    $porCliente = self::contaPorPagador((string) $lancamento->descricao, (float) $lancamento->valor, (int) $lancamento->id, $lancamento->data);
                    if ($porCliente) $candidatos = collect([$porCliente]);
                }

                if ($candidatos->count() === 1) {
                    $conta = $candidatos->first();
                    $lancamento->update(['conciliado' => true, 'conciliado_em' => now(), 'origem_id' => $conta->id]);
                    if ($conta->status !== 'recebido') {
                        $conta->update(['status' => 'recebido', 'valor_recebido' => $lancamento->valor, 'data_recebimento' => $lancamento->data]);
                    }
                    $conta->update(['conciliado_bancariamente' => true]);
                    $conciliadosAuto++;
                }
            }
        }

        $this->info("   Importados: {$novos} | Conciliados automaticamente: {$conciliadosAuto} | Ja existiam: {$duplicados}");
        \App\Models\LancamentoBancario::parearTransferenciasInternas(true);
    }

    public static function contaPorPagador(string $descricao, float $valor, int $lancamentoId, $data = null): ?ContaReceber
    {
        if (! preg_match('/^PIX RECEBIDO - Cp :\d+-(.+)$/u', trim($descricao), $m)) return null;
        $nome = trim(preg_replace('/\s+/', ' ', $m[1]));
        if (mb_strlen($nome) < 8) return null;
        $q = \App\Models\Cliente::query();
        $q = mb_strlen($nome) >= 28 ? $q->where('nome', 'like', $nome . '%') : $q->where('nome', $nome);
        $clientes = $q->limit(2)->pluck('id');
        if ($clientes->count() !== 1) return null;
        return ContaReceber::where('cliente_id', $clientes->first())
            ->whereNotIn('status', ['recebido', 'cancelado'])
            ->where('valor', $valor)
            ->when($data, fn ($q) => $q->whereDate('data_vencimento', '<=', \Carbon\Carbon::parse($data)->addDays(35)))
            ->orderBy('data_vencimento')->get()
            ->first(fn ($c) => ! LancamentoBancario::tituloCoberto('entrada', $c, $lancamentoId));
    }
}
