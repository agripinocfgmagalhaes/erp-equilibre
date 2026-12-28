<?php
namespace App\Console\Commands;

use App\Models\ConfiguracaoInter;
use App\Models\ContaBancaria;
use App\Models\ContaPagar;
use App\Models\ContaReceber;
use App\Models\LancamentoBancario;
use App\Services\Financeiro\ContaReceberService;
use App\Services\InterExtratoService;
use App\Services\InterPixPagamentoService;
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

        $detalhesPixSaida = [];
        $detalhesPixEntrada = [];
        try {
            foreach ($service->buscarTodasTransacoesCompletas($dataInicio, $dataFim) as $tc) {
                if (($tc['tipoOperacao'] ?? '') === 'D' && ($tc['tipoTransacao'] ?? '') === 'PIX') {
                    $detalhesPixSaida[] = $tc;
                } elseif (($tc['tipoOperacao'] ?? '') === 'C' && ($tc['tipoTransacao'] ?? '') === 'PIX') {
                    $detalhesPixEntrada[] = $tc;
                }
            }
        } catch (\Throwable $e) {
            $this->warn("[{$config->apelido}] aviso ao buscar extrato completo (seguindo com extrato simples): " . $e->getMessage());
        }

        $sal = $ehPadrao ? '' : $config->id . '|';
        $novos = 0; $conciliadosAuto = 0; $duplicados = 0;

        $ocorr = [];
        foreach ($transacoes as $t) {
            $base = md5($sal . ($t['dataEntrada'] ?? '') . '|' . ($t['tipoTransacao'] ?? '') . '|' . ($t['tipoOperacao'] ?? '') . '|' . ($t['valor'] ?? '') . '|' . ($t['descricao'] ?? ''));
            $chave = ($t['dataEntrada'] ?? '') . '|' . ($t['tipoOperacao'] ?? '') . '|' . ($t['valor'] ?? '') . '|' . ($t['descricao'] ?? '');
            $ocorr[$chave] = ($ocorr[$chave] ?? 0) + 1;
            $n = $ocorr[$chave];
            $hash = $n === 1 ? $base : md5($base . '#' . $n);
            $tipo = ($t['tipoOperacao'] ?? '') === 'C' ? 'entrada' : 'saida';
            $valor = (float) ($t['valor'] ?? 0);
            $data = $t['dataEntrada'] ?? now()->toDateString();
            $descricaoRaw = (string) ($t['descricao'] ?? ($t['titulo'] ?? 'Lancamento Inter'));
            $ehPixEntrada = ($t['tipoOperacao'] ?? '') === 'C' && ($t['tipoTransacao'] ?? '') === 'PIX';
            $detalhePixEntrada = $ehPixEntrada
                ? $this->consumirDetalhePixEntrada($detalhesPixEntrada, $data, $valor, $descricaoRaw)
                : null;

            $existentePorHash = LancamentoBancario::where('inter_transacao_id', $hash)
                ->where('origem', 'extrato_inter')
                ->where('tipo', $tipo)
                ->first();

            if ($existentePorHash
                || LancamentoBancario::where('origem', 'extrato_inter')
                    ->where('conta_bancaria_id', $contaBancaria->id)
                    ->where('tipo', $tipo)
                    ->whereDate('data', $data)
                    ->where('valor', number_format($valor, 2, '.', ''))
                    ->where('descricao', $descricaoRaw)
                    ->count() >= $n) {
                if ($ehPixEntrada && $detalhePixEntrada && $existentePorHash && ! $existentePorHash->conciliado && ! $existentePorHash->transferencia_grupo) {
                    $contaTx = $this->localizarContaReceberPorTxId($config, $contaBancaria, $existentePorHash, $detalhePixEntrada, $ehPadrao);
                    if ($contaTx) {
                        $this->vincularEntradaAoTitulo($existentePorHash, $contaTx, $contaBancaria->id, true);
                        $conciliadosAuto++;
                    }
                }
                $duplicados++;
                continue;
            }

            if ($tipo === 'entrada') {
                $espelho = LancamentoBancario::where('origem', 'conta_receber')
                    ->where('conta_bancaria_id', $contaBancaria->id)
                    ->where('tipo', 'entrada')
                    ->where('valor', $valor)
                    ->whereBetween('data', [now()->parse($data)->subDays(5), now()->parse($data)->addDays(5)])
                    ->first();

                // espelho orfao (titulo sem baixa): descarta e segue o casamento normal
                if ($espelho && (float) (ContaReceber::find($espelho->origem_id)?->valor_recebido ?? 0) <= 0) {
                    $espelho->delete();
                    $espelho = null;
                }
            } else {
                $candidatosEspelho = LancamentoBancario::where('origem', 'conta_pagar')
                    ->where('conta_bancaria_id', $contaBancaria->id)
                    ->where('tipo', 'saida')
                    ->where('valor', $valor)
                    ->whereBetween('data', [now()->parse($data)->subDays(5), now()->parse($data)->addDays(5)])
                    ->get();

                $validosEspelho = collect();
                foreach ($candidatosEspelho as $ce) {
                    $cpEspelho = $ce->origem_id ? ContaPagar::find($ce->origem_id) : null;
                    if (! $cpEspelho || $cpEspelho->status !== 'pago') {
                        $ce->delete();
                        continue;
                    }
                    $validosEspelho->push($ce);
                }

                $espelho = $validosEspelho->count() === 1 ? $validosEspelho->first() : null;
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

            $detalhePix = null;
            if (($t['tipoOperacao'] ?? '') === 'D' && ($t['tipoTransacao'] ?? '') === 'PIX') {
                $detalhePix = $this->consumirDetalhePix($detalhesPixSaida, $data, $valor, (string) ($t['descricao'] ?? ''));
            }

            if ($espelho) {
                $origemTipoEspelho = $espelho->origem;
                $origemIdEspelho = $espelho->origem_id;
                $espelho->delete();

                if ($origemTipoEspelho === 'conta_receber' && $origemIdEspelho) {
                    $crConc = ContaReceber::find($origemIdEspelho);
                    if ($crConc) {
                        $crConc->update([
                            'conciliado_bancariamente' => true,
                            'conta_bancaria_id' => $contaBancaria->id,
                        ]);
                    }
                }

                if ($origemTipoEspelho === 'conta_pagar' && $origemIdEspelho) {
                    $cpConc = ContaPagar::find($origemIdEspelho);
                    if ($cpConc) {
                        $upd = [
                            'conciliado_bancariamente' => true,
                            'conta_bancaria_id' => $contaBancaria->id,
                        ];
                        $idDet = [
                            (string) ($detalhePix['detalhes']['codigoSolicitacao'] ?? ''),
                            (string) ($detalhePix['detalhes']['endToEndId'] ?? ''),
                        ];
                        if ($cpConc->inter_pix_e2e_id && in_array($cpConc->inter_pix_e2e_id, array_filter($idDet), true)) {
                            $upd['inter_pix_status'] = 'REALIZADO';
                        }
                        $cpConc->update($upd);
                    }
                }

                $conciliadosAuto++;
                continue;
            }

            if (($t['tipoOperacao'] ?? '') === 'D' && ($t['tipoTransacao'] ?? '') === 'PIX') {
                $conta = $this->localizarContaPagarPorPix($config, $contaBancaria, $lancamento, $detalhePix);

                if ($conta) {
                    $obsNota = ! empty($detalhePix['detalhes']['endToEndId'])
                        ? 'Conciliado via Pix Inter (E2E ' . $detalhePix['detalhes']['endToEndId'] . ')'
                        : 'Conciliado automaticamente via Pix Inter';
                    $obsAtual = trim((string) ($lancamento->observacoes ?? ''));
                    $lancamento->update([
                        'conciliado' => true,
                        'conciliado_em' => now(),
                        'origem_id' => $conta->id,
                        'observacoes' => $obsAtual === '' ? $obsNota : $obsAtual . ' | ' . $obsNota,
                    ]);
                    if ($conta->status !== 'pago') {
                        $conta->darBaixa((float) $lancamento->valor, $lancamento->data->toDateString(), $contaBancaria->id);
                    }
                    $conta->refresh();
                    $upd = [
                        'conciliado_bancariamente' => true,
                        'conta_bancaria_id' => $contaBancaria->id,
                    ];
                    if ($conta->inter_pix_e2e_id && ! in_array(strtoupper((string) $conta->inter_pix_status), InterPixPagamentoService::STATUS_REENVIO_LIBERADO, true)) {
                        $upd['inter_pix_status'] = 'REALIZADO';
                    }
                    $conta->update($upd);
                    $conciliadosAuto++;
                }
            }

            if (($t['tipoOperacao'] ?? '') === 'C') {
                $porTxId = $ehPixEntrada
                    ? $this->localizarContaReceberPorTxId($config, $contaBancaria, $lancamento, $detalhePixEntrada, $ehPadrao)
                    : null;
                $porBoleto = $porTxId ? null : ($lancamento->identificarContaReceberPorBoleto() ?? $lancamento->resolverBoletoViaApiInter());
                if ($porBoleto && LancamentoBancario::tituloCoberto('entrada', $porBoleto, $lancamento->id)) {
                    $porBoleto = null;
                }

                $matchExato = $porTxId ?? $porBoleto;
                $candidatos = $matchExato ? collect([$matchExato]) : (ContaReceber::where('status', '!=', 'cancelado')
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
                    $this->vincularEntradaAoTitulo($lancamento, $candidatos->first(), $contaBancaria->id, (bool) $matchExato);
                    $conciliadosAuto++;
                }
            }
        }

        $this->info("   Importados: {$novos} | Conciliados automaticamente: {$conciliadosAuto} | Ja existiam: {$duplicados}");
        \App\Models\LancamentoBancario::parearTransferenciasInternas(true);
    }

    public static function contaPorPagador(string $descricao, float $valor, int $lancamentoId, $data = null): ?ContaReceber
    {
        if (! preg_match('/^PIX RECEBIDO - Cp :\d+-(.+)$/iu', trim($descricao), $m)) return null;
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

    private function consumirDetalhePix(array &$detalhesPixSaida, string $data, float $valor, string $descricao): ?array
    {
        $valorStr = number_format($valor, 2, '.', '');
        $descNorm = Str::ascii(mb_strtolower($descricao));
        $melhorIdx = null;
        $melhorScore = -1;

        foreach ($detalhesPixSaida as $idx => $tc) {
            $dataTc = $tc['dataEfetivacao'] ?? $tc['dataTransacao'] ?? '';
            $valorTc = number_format((float) ($tc['valor'] ?? 0), 2, '.', '');
            if ($dataTc !== $data || $valorTc !== $valorStr) {
                continue;
            }

            $score = 1;
            $nomeRec = Str::ascii(mb_strtolower(trim((string) ($tc['detalhes']['nomeRecebedor'] ?? $tc['detalhes']['nomeEmpresaRecebedor'] ?? ''))));
            if ($nomeRec !== '' && mb_strlen($nomeRec) >= 4) {
                $prefixo = mb_substr($nomeRec, 0, 12);
                if (str_contains($descNorm, $nomeRec) || str_contains($descNorm, $prefixo)) {
                    $score = 10;
                }
            }

            if ($score > $melhorScore) {
                $melhorScore = $score;
                $melhorIdx = $idx;
            }
        }

        if ($melhorIdx === null) {
            return null;
        }

        $escolhido = $detalhesPixSaida[$melhorIdx];
        unset($detalhesPixSaida[$melhorIdx]);

        return $escolhido;
    }

    private function cpfCnpjDoContato(ContaPagar $conta): ?string
    {
        if (! $conta->contato_tipo || ! $conta->contato_id) {
            return null;
        }

        $doc = match ($conta->contato_tipo) {
            'fornecedor' => \App\Models\Fornecedor::whereKey($conta->contato_id)->value('cnpj'),
            'prestador' => \App\Models\Prestador::whereKey($conta->contato_id)->value('cpf_cnpj'),
            'funcionario' => \App\Models\Funcionario::whereKey($conta->contato_id)->value('cpf'),
            default => null,
        };

        $limpo = preg_replace('/\D/', '', (string) $doc);

        return $limpo !== '' ? $limpo : null;
    }

    private function localizarContaPagarPorPix(ConfiguracaoInter $config, ContaBancaria $contaBancaria, LancamentoBancario $lancamento, ?array $detalhePix): ?ContaPagar
    {
        $valor = (float) $lancamento->valor;
        $dataStr = $lancamento->data->toDateString();

        // Nível 1: match exato por codigoSolicitacao ou endToEndId vindo de /extrato/completo
        $ids = array_values(array_filter([
            trim((string) ($detalhePix['detalhes']['codigoSolicitacao'] ?? '')),
            trim((string) ($detalhePix['detalhes']['endToEndId'] ?? '')),
        ]));

        if (! empty($ids)) {
            $exatos = ContaPagar::whereIn('inter_pix_e2e_id', $ids)
                ->where('status', '!=', 'cancelado')
                ->where('conciliado_bancariamente', false)
                ->where(function ($q) use ($config, $contaBancaria) {
                    $q->where('inter_conta_id', $config->id)
                      ->orWhere(fn ($w) => $w->whereNull('inter_conta_id')->where('conta_bancaria_id', $contaBancaria->id));
                })
                ->get()
                ->reject(fn ($c) => LancamentoBancario::tituloCoberto('saida', $c, $lancamento->id))
                ->values();

            if ($exatos->count() === 1) {
                return $exatos->first();
            }
        }

        // Nível 2: fallback para Pix enviado via API dentro de janela de até 7 dias (America/Fortaleza -> UTC)
        $inicioUtc = Carbon::parse($dataStr, 'America/Fortaleza')->subDays(7)->startOfDay()->utc();
        $fimUtc = Carbon::parse($dataStr, 'America/Fortaleza')->endOfDay()->utc();

        $candidatos = ContaPagar::whereNotNull('inter_pix_e2e_id')
            ->where('inter_conta_id', $config->id)
            ->where('status', '!=', 'cancelado')
            ->where('conciliado_bancariamente', false)
            ->whereBetween('inter_pix_enviado_em', [$inicioUtc, $fimUtc])
            ->whereBetween('valor', [$valor - 0.01, $valor + 0.01])
            ->get()
            ->reject(function ($c) use ($lancamento) {
                if (InterPixPagamentoService::statusPermiteReenvio($c->inter_pix_status)) {
                    return true;
                }
                return LancamentoBancario::tituloCoberto('saida', $c, $lancamento->id);
            })
            ->values();

        $docExtrato = preg_replace('/\D/', '', (string) ($detalhePix['detalhes']['cpfCnpjRecebedor'] ?? ''));

        if ($candidatos->count() > 1 && $docExtrato !== '') {
            $filtrados = $candidatos->filter(fn ($c) => $this->cpfCnpjDoContato($c) === $docExtrato)->values();
            if ($filtrados->count() === 1) {
                $candidatos = $filtrados;
            }
        }

        if ($candidatos->count() === 1) {
            $unica = $candidatos->first();
            if ($docExtrato !== '') {
                $docContato = $this->cpfCnpjDoContato($unica);
                if ($docContato !== null && $docContato !== $docExtrato) {
                    return null;
                }
            }
            return $unica;
        }

        return null;
    }

    private function vincularEntradaAoTitulo(LancamentoBancario $lancamento, ContaReceber $conta, int $contaBancariaId, bool $pagoViaBoletoInter = false): void
    {
        if (! $contaBancariaId) {
            throw new \InvalidArgumentException('Conta bancária obrigatória para conciliar entrada.');
        }

        $lancamento->update([
            'conciliado' => true,
            'conciliado_em' => now(),
            'origem_id' => $conta->id,
        ]);

        if ($pagoViaBoletoInter && $conta->inter_codigo_solicitacao && $conta->inter_situacao !== 'RECEBIDO') {
            $conta->update(['inter_situacao' => 'RECEBIDO']);
        }

        if (! in_array($conta->status, ['recebido', 'cancelado'], true)) {
            app(ContaReceberService::class)->darBaixa($conta, (float) $lancamento->valor, $lancamento->data->toDateString(), $contaBancariaId, true);
        }

        $conta->refresh();
        $conta->update([
            'conciliado_bancariamente' => true,
            'conta_bancaria_id' => $contaBancariaId,
        ]);
    }

    private function consumirDetalhePixEntrada(array &$detalhesPixEntrada, string $data, float $valor, string $descricao): ?array
    {
        $valorStr = number_format($valor, 2, '.', '');
        $descNorm = Str::ascii(mb_strtolower($descricao));
        $melhorIdx = null;
        $melhorScore = -1;
        $candidatosMesmoValorData = 0;

        foreach ($detalhesPixEntrada as $idx => $tc) {
            $dataTc = $tc['dataEfetivacao'] ?? $tc['dataTransacao'] ?? '';
            $valorTc = number_format((float) ($tc['valor'] ?? 0), 2, '.', '');
            if ($dataTc !== $data || $valorTc !== $valorStr) {
                continue;
            }
            $candidatosMesmoValorData++;

            $score = 1;
            $nomePag = Str::ascii(mb_strtolower(trim((string) ($tc['detalhes']['nomePagador'] ?? $tc['descricao'] ?? ''))));
            if ($nomePag !== '' && mb_strlen($nomePag) >= 4) {
                $prefixo = mb_substr($nomePag, 0, 12);
                if (str_contains($descNorm, $nomePag) || str_contains($descNorm, $prefixo)) {
                    $score = 10;
                }
            }

            if ($score > $melhorScore) {
                $melhorScore = $score;
                $melhorIdx = $idx;
            }
        }

        if ($melhorIdx === null) {
            return null;
        }

        if ($candidatosMesmoValorData > 1 && $melhorScore < 10) {
            return null;
        }

        $escolhido = $detalhesPixEntrada[$melhorIdx];
        unset($detalhesPixEntrada[$melhorIdx]);

        return $escolhido;
    }

    private function localizarContaReceberPorTxId(ConfiguracaoInter $config, ContaBancaria $contaBancaria, LancamentoBancario $lancamento, ?array $detalhePix, bool $ehPadrao): ?ContaReceber
    {
        $txId = trim((string) ($detalhePix['detalhes']['txId'] ?? $detalhePix['detalhes']['txid'] ?? ''));
        if ($txId === '') {
            return null;
        }

        $escopo = function ($q) use ($config, $contaBancaria, $ehPadrao) {
            $q->where('inter_conta_id', $config->id)
              ->orWhere('conta_bancaria_id', $contaBancaria->id);
            if ($ehPadrao) {
                $q->orWhere(fn ($w) => $w->whereNull('inter_conta_id')->whereNull('conta_bancaria_id'));
            }
        };

        $exatas = ContaReceber::where('inter_txid', $txId)
            ->where('status', '!=', 'cancelado')
            ->where($escopo)
            ->get()
            ->reject(fn ($c) => LancamentoBancario::tituloCoberto('entrada', $c, $lancamento->id))
            ->values();

        if ($exatas->count() === 1) {
            return $exatas->first();
        }

        $valor = (float) $lancamento->valor;
        $data = Carbon::parse($lancamento->data);

        $candidatas = ContaReceber::whereNotNull('inter_codigo_solicitacao')
            ->where(fn ($q) => $q->whereNull('inter_txid')->orWhere('inter_txid', ''))
            ->where('status', '!=', 'cancelado')
            ->where('conciliado_bancariamente', false)
            ->where($escopo)
            ->where(function ($q) use ($valor, $data) {
                $q->whereBetween('valor', [$valor - 0.05, $valor + 0.05])
                  ->orWhereBetween('valor_recebido', [$valor - 0.05, $valor + 0.05])
                  ->orWhere('inter_situacao', 'RECEBIDO');
            })
            ->orderByRaw("inter_situacao = 'RECEBIDO' DESC")
            ->orderByRaw('ABS(DATEDIFF(COALESCE(data_recebimento, data_vencimento), ?))', [$data->toDateString()])
            ->limit(10)
            ->get()
            ->reject(fn ($c) => LancamentoBancario::tituloCoberto('entrada', $c, $lancamento->id))
            ->values();

        if ($candidatas->isEmpty()) {
            return null;
        }

        $boletoSvc = app(\App\Services\InterBoletoService::class);
        foreach ($candidatas as $cand) {
            try {
                $resp = $boletoSvc->consultar($cand);
                $txApi = trim((string) ($resp['pix']['txid'] ?? $resp['cobranca']['txid'] ?? $resp['txid'] ?? ''));
                if ($txApi !== '' && $cand->inter_txid !== $txApi) {
                    $cand->update(['inter_txid' => $txApi]);
                }
                if ($txApi !== '' && hash_equals($txApi, $txId)) {
                    return $cand->fresh();
                }
            } catch (\Throwable $e) {
                $this->warn("[{$config->apelido}] falha ao consultar txid CR#{$cand->id}: " . $e->getMessage());
            }
        }

        return null;
    }
}
