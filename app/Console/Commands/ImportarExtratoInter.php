<?php
namespace App\Console\Commands;

use App\Models\ConfiguracaoInter;
use App\Models\ContaBancaria;
use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\LancamentoBancario;
use App\Services\Financeiro\ContaReceberService;
use App\Services\InterExtratoService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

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

            $espelho = LancamentoBancario::whereIn('origem', ['conta_receber', 'conta_pagar'])
                ->where('conta_bancaria_id', $contaBancaria->id)
                ->where('tipo', $tipo)
                ->where('valor', $valor)
                ->whereBetween('data', [now()->parse($data)->subDays(5), now()->parse($data)->addDays(5)])
                ->first();

            // espelho orfao (titulo sem baixa): descarta e segue o casamento normal
            if ($espelho && $espelho->origem === 'conta_receber' && (float) (ContaReceber::find($espelho->origem_id)?->valor_recebido ?? 0) <= 0) {
                $espelho->delete();
                $espelho = null;
            }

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
                    $conta->refresh();
                    $conta->update(['conciliado_bancariamente' => true]);
                    $conciliadosAuto++;
                }
            }

            if (($t['tipoOperacao'] ?? '') === 'C') {
                $porBoleto = $lancamento->identificarContaReceberPorBoleto() ?? $lancamento->resolverBoletoViaApiInter();
                if ($porBoleto && LancamentoBancario::tituloCoberto('entrada', $porBoleto, $lancamento->id)) {
                    $porBoleto = null;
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
                    if (! in_array($conta->status, ['recebido', 'cancelado'], true)) {
                        $saldo = round((float) $conta->valor - (float) $conta->valor_recebido, 2);
                        $pagar = $saldo > 0 ? min((float) $lancamento->valor, (float) $lancamento->valor) : (float) $lancamento->valor;
                        app(ContaReceberService::class)->darBaixa($conta, $pagar, $lancamento->data->toDateString(), $contaBancaria->id, true);
                    }
                    $conta->refresh();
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
        if (mb_strlen($nome) < 6) return null;

        $alvo = Str::ascii(mb_strtolower($nome));
        $clientes = \App\Models\Cliente::select('id', 'nome', 'conjuge_nome')->get()->filter(function ($c) use ($alvo) {
            $tit = Str::ascii(mb_strtolower(trim((string) $c->nome)));
            if ($tit !== '' && ($tit === $alvo || str_starts_with($tit, $alvo) || str_starts_with($alvo, $tit))) return true;
            $conj = Str::ascii(mb_strtolower(trim((string) $c->conjuge_nome)));
            return $conj !== '' && ($conj === $alvo || str_starts_with($conj, $alvo) || str_starts_with($alvo, $conj));
        })->pluck('id');

        if ($clientes->count() !== 1) return null;

        $limiteVencimento = $data ? Carbon::parse($data)->addDays(20)->endOfDay() : null;

        $abertos = ContaReceber::where('cliente_id', $clientes->first())
            ->whereNotIn('status', ['recebido', 'cancelado'])
            ->when($limiteVencimento, fn ($q) => $q->whereDate('data_vencimento', '<=', $limiteVencimento))
            ->orderBy('data_vencimento')->get()
            ->reject(fn ($c) => LancamentoBancario::tituloCoberto('entrada', $c, $lancamentoId));

        // 1. Tenta valor exato (sem atraso ou sem encargos)
        $exato = $abertos->first(fn ($c) => abs(round((float) $c->valor - (float) $c->valor_recebido, 2) - round($valor, 2)) <= 0.05);
        if ($exato) return $exato;

        // 2. Tenta valor atualizado com multa 2% + juros 1% a.m. pro-rata para a data do pagamento
        if ($data) {
            return $abertos->first(fn ($c) => abs($c->valorAtualizadoParaData($data) - round($valor, 2)) <= 0.05);
        }
        return null;
    }
}
