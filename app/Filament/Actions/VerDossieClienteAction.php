<?php

namespace App\Filament\Actions;

use App\Models\Cliente;
use App\Models\ContaReceber;
use App\Models\ContratoVenda;
use App\Models\LancamentoBancario;
use App\Models\Unidade;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class VerDossieClienteAction
{
    /** @var array<int, array{conta: ?ContaReceber, cliente: ?Cliente}> */
    protected static array $lancamentoCache = [];

    protected static ?Collection $clientesBuscaCache = null;

    public static function make(string $name = 'verDossie'): Action
    {
        return Action::make($name)
            ->label('Dossiê')
            ->tooltip('Ver Dossiê Completo (Cliente, Contrato, Unidade e Financeiro)')
            ->icon('heroicon-o-identification')
            ->color('primary')
            ->slideOver()
            ->modalWidth('5xl')
            ->modalSubmitActionLabel('Salvar Anotações')
            ->modalCancelActionLabel('Fechar')
            ->visible(function (Model $record): bool {
                if ($record instanceof ContaReceber) {
                    return (bool) ($record->cliente_id || $record->contrato_venda_id);
                }

                if ($record instanceof LancamentoBancario) {
                    $res = self::resolverDeLancamento($record);

                    return (bool) ($res['conta'] || $res['cliente']);
                }

                return true;
            })
            ->modalHeading('Dossiê do Cliente')
            ->modalDescription(null)
            ->modalContent(fn (Model $record): View => view(
                'filament.modals.dossie-cliente',
                ['record' => $record]
            ))
            ->fillForm(function (Model $record): array {
                $ent = self::resolverEntidades($record);

                return [
                    'nova_anotacao'        => '',
                    'observacoes_contrato' => (string) ($ent['contrato']?->observacoes ?? ''),
                    'observacoes_cliente'  => (string) ($ent['cliente']?->observacoes ?? ''),
                    'observacoes_unidade'  => (string) ($ent['unidade']?->observacoes ?? ''),
                ];
            })
            ->schema(function (Model $record): array {
                $ent = self::resolverEntidades($record);
                $temContrato = (bool) $ent['contrato'];
                $temCliente  = (bool) $ent['cliente'];
                $temUnidade  = (bool) $ent['unidade'];

                $destinoLabel = $temContrato
                    ? 'Contrato #' . ($ent['contrato']->numero ?? $ent['contrato']->id)
                    : ($temCliente ? 'Cliente' : 'Unidade');

                $campos = [
                    Textarea::make('nova_anotacao')
                        ->label("Nova anotação rápida (salva com data/hora em: {$destinoLabel})")
                        ->placeholder('Ex.: Cliente informou que fará o pagamento na sexta via Pix...')
                        ->rows(2)
                        ->columnSpanFull(),
                ];

                if ($temContrato) {
                    $campos[] = Textarea::make('observacoes_contrato')
                        ->label('Anotações do Contrato')
                        ->rows(4)
                        ->columnSpan($temCliente ? 1 : 2);
                }

                if ($temCliente) {
                    $campos[] = Textarea::make('observacoes_cliente')
                        ->label('Anotações do Cliente')
                        ->rows(4)
                        ->columnSpan($temContrato ? 1 : 2);
                }

                if (! $temContrato && ! $temCliente && $temUnidade) {
                    $campos[] = Textarea::make('observacoes_unidade')
                        ->label('Anotações da Unidade')
                        ->rows(4)
                        ->columnSpanFull();
                }

                return [
                    Section::make('Espaço de Anotações')
                        ->icon('heroicon-o-pencil-square')
                        ->compact()
                        ->columns(2)
                        ->schema($campos),
                ];
            })
            ->action(function (Model $record, array $data): void {
                $ent      = self::resolverEntidades($record);
                $contrato = $ent['contrato'];
                $cliente  = $ent['cliente'];
                $unidade  = $ent['unidade'];

                $novaNota = trim((string) ($data['nova_anotacao'] ?? ''));
                $carimbo  = '[' . now()->format('d/m/Y H:i') . ' • ' . (auth()->user()?->name ?? 'Sistema') . '] ';

                $obsContrato = array_key_exists('observacoes_contrato', $data)
                    ? trim((string) $data['observacoes_contrato'])
                    : null;
                $obsCliente = array_key_exists('observacoes_cliente', $data)
                    ? trim((string) $data['observacoes_cliente'])
                    : null;
                $obsUnidade = array_key_exists('observacoes_unidade', $data)
                    ? trim((string) $data['observacoes_unidade'])
                    : null;

                if ($novaNota !== '') {
                    $linhaNova = $carimbo . $novaNota;
                    if ($contrato) {
                        $obsContrato = $obsContrato !== '' && $obsContrato !== null
                            ? $linhaNova . "\n" . $obsContrato
                            : $linhaNova;
                    } elseif ($cliente) {
                        $obsCliente = $obsCliente !== '' && $obsCliente !== null
                            ? $linhaNova . "\n" . $obsCliente
                            : $linhaNova;
                    } elseif ($unidade) {
                        $obsUnidade = $obsUnidade !== '' && $obsUnidade !== null
                            ? $linhaNova . "\n" . $obsUnidade
                            : $linhaNova;
                    }
                }

                $salvou = false;

                if ($contrato && $obsContrato !== null && $obsContrato !== trim((string) ($contrato->observacoes ?? ''))) {
                    $contrato->update(['observacoes' => $obsContrato === '' ? null : $obsContrato]);
                    $salvou = true;
                }

                if ($cliente && $obsCliente !== null && $obsCliente !== trim((string) ($cliente->observacoes ?? ''))) {
                    $cliente->update(['observacoes' => $obsCliente === '' ? null : $obsCliente]);
                    $salvou = true;
                }

                if (! $contrato && ! $cliente && $unidade && $obsUnidade !== null && $obsUnidade !== trim((string) ($unidade->observacoes ?? ''))) {
                    $unidade->update(['observacoes' => $obsUnidade === '' ? null : $obsUnidade]);
                    $salvou = true;
                }

                if ($salvou) {
                    Notification::make()
                        ->title('Anotações salvas com sucesso')
                        ->success()
                        ->send();
                } else {
                    Notification::make()
                        ->title('Nenhuma alteração para salvar')
                        ->info()
                        ->send();
                }
            });
    }

    /** @return array{conta: ?ContaReceber, cliente: ?Cliente} */
    protected static function resolverDeLancamento(LancamentoBancario $lanc): array
    {
        $id = (int) $lanc->getKey();
        if (array_key_exists($id, self::$lancamentoCache)) {
            return self::$lancamentoCache[$id];
        }

        $conta   = null;
        $cliente = null;

        if ($lanc->origem === 'conta_receber' && $lanc->origem_id) {
            $conta   = ContaReceber::find($lanc->origem_id);
            $cliente = $conta?->cliente ?? $conta?->contratoVenda?->cliente;
        } elseif ($lanc->tipo === 'entrada' && empty($lanc->transferencia_grupo)) {
            if ($lanc->conciliado && $lanc->origem_id) {
                $conta   = ContaReceber::find($lanc->origem_id);
                $cliente = $conta?->cliente ?? $conta?->contratoVenda?->cliente;
            }

            if (! $conta && method_exists($lanc, 'identificarContaReceberPorBoleto')) {
                $conta   = $lanc->identificarContaReceberPorBoleto();
                $cliente = $conta?->cliente ?? $conta?->contratoVenda?->cliente;
            }

            if (! $cliente && method_exists($lanc, 'extrairNomeContraparte')) {
                $nome = $lanc->extrairNomeContraparte();
                if ($nome && mb_strlen($nome) >= 5) {
                    $alvo = Str::ascii(mb_strtolower($nome));
                    self::$clientesBuscaCache ??= Cliente::select('id', 'nome', 'conjuge_nome')->get();

                    $matches = self::$clientesBuscaCache->filter(function ($c) use ($alvo) {
                        $titular = Str::ascii(mb_strtolower(trim((string) $c->nome)));
                        if ($titular !== '' && ($titular === $alvo || str_starts_with($titular, $alvo) || str_starts_with($alvo, $titular))) {
                            return true;
                        }
                        $conjuge = Str::ascii(mb_strtolower(trim((string) $c->conjuge_nome)));

                        return $conjuge !== '' && ($conjuge === $alvo || str_starts_with($conjuge, $alvo) || str_starts_with($alvo, $conjuge));
                    });

                    if ($matches->count() === 1) {
                        $cliente = Cliente::find($matches->first()->id);
                    }
                }
            }
        }

        return self::$lancamentoCache[$id] = [
            'conta'   => $conta,
            'cliente' => $cliente,
        ];
    }

    protected static function montarTitulo(Model $record): string
    {
        if ($record instanceof LancamentoBancario) {
            $res = self::resolverDeLancamento($record);
            if ($res['conta']) {
                return self::montarTitulo($res['conta']);
            }
            if ($res['cliente']) {
                return self::montarTitulo($res['cliente']);
            }
        }

        if ($record instanceof Cliente) {
            return 'Dossiê — ' . ($record->nome ?: 'Cliente #' . $record->id);
        }

        if ($record instanceof ContratoVenda) {
            $nome = $record->cliente?->nome ?? 'Sem cliente';
            $num  = $record->numero ? " ({$record->numero})" : '';

            return "Dossiê — {$nome}{$num}";
        }

        if ($record instanceof ContaReceber) {
            $nome = $record->cliente?->nome ?? $record->contratoVenda?->cliente?->nome ?? 'Cliente';

            return "Dossiê — {$nome}";
        }

        if ($record instanceof Unidade) {
            $proj = $record->projeto?->nome ? $record->projeto->nome . ' • ' : '';

            return 'Dossiê — ' . $proj . 'Unidade ' . ($record->identificacao ?: '#' . $record->id);
        }

        return 'Dossiê Completo';
    }

    protected static function montarSubtitulo(Model $record): ?string
    {
        if ($record instanceof LancamentoBancario) {
            $res = self::resolverDeLancamento($record);
            if ($res['conta']) {
                return self::montarSubtitulo($res['conta']);
            }
            if ($res['cliente']) {
                return self::montarSubtitulo($res['cliente']);
            }
        }

        $partes = [];

        if ($record instanceof ContratoVenda) {
            if ($record->unidade?->projeto?->nome) {
                $partes[] = $record->unidade->projeto->nome;
            }
            if ($record->unidade?->identificacao) {
                $partes[] = 'Unidade ' . $record->unidade->identificacao;
            }
        } elseif ($record instanceof ContaReceber) {
            if ($record->projeto?->nome) {
                $partes[] = $record->projeto->nome;
            }
            if ($record->numero_documento) {
                $partes[] = 'Doc/Unidade ' . $record->numero_documento;
            }
        } elseif ($record instanceof Unidade) {
            $partes[] = 'Status: ' . ucfirst((string) ($record->status ?? 'indefinido'));
        } elseif ($record instanceof Cliente && $record->cpf) {
            $partes[] = 'CPF: ' . $record->cpf;
        }

        return $partes ? implode(' • ', $partes) : null;
    }

    protected static function resolverEntidades(Model $record): array
    {
        if ($record instanceof LancamentoBancario) {
            $res = self::resolverDeLancamento($record);
            if ($res['conta']) {
                return self::resolverEntidades($res['conta']);
            }
            if ($res['cliente']) {
                return self::resolverEntidades($res['cliente']);
            }

            return [
                'cliente'   => null,
                'contrato'  => null,
                'unidade'   => null,
                'contratos' => collect(),
            ];
        }

        $cliente   = null;
        $contrato  = null;
        $unidade   = null;
        $contratos = collect();

        if ($record instanceof ContratoVenda) {
            $contrato = $record->loadMissing(['cliente', 'unidade.projeto', 'corretor', 'baloes']);
            $cliente  = $contrato->cliente;
            $unidade  = $contrato->unidade;

            $contratos = $cliente
                ? self::buscarContratosDoCliente($cliente->id)
                : collect([$contrato]);
        } elseif ($record instanceof ContaReceber) {
            $record->loadMissing(['cliente', 'contratoVenda.unidade.projeto', 'contratoVenda.corretor', 'contratoVenda.baloes', 'projeto']);
            $cliente  = $record->cliente ?? $record->contratoVenda?->cliente;
            $contrato = $record->contratoVenda;

            if ($cliente) {
                $contratos = self::buscarContratosDoCliente($cliente->id);
            }

            if (! $contrato && $contratos->isNotEmpty()) {
                $docNorm  = mb_strtolower(trim((string) ($record->numero_documento ?? '')));
                $contrato = $contratos->first(function (ContratoVenda $c) use ($docNorm, $record) {
                    $ident     = mb_strtolower(trim((string) ($c->unidade?->identificacao ?? '')));
                    $mesmoProj = ! $record->projeto_id || ($c->unidade?->projeto_id === $record->projeto_id);

                    return $docNorm !== '' && $ident !== '' && $mesmoProj
                        && ($ident === $docNorm || str_contains($docNorm, $ident));
                }) ?? $contratos->first();
            }

            $unidade = $contrato?->unidade;

            if (! $unidade && $record->projeto_id && $record->numero_documento) {
                $unidade = Unidade::with('projeto')
                    ->where('projeto_id', $record->projeto_id)
                    ->where('identificacao', trim((string) $record->numero_documento))
                    ->first();
            }
        } elseif ($record instanceof Cliente) {
            $cliente   = $record;
            $contratos = self::buscarContratosDoCliente($cliente->id);
            $contrato  = $contratos->first();
            $unidade   = $contrato?->unidade;
        } elseif ($record instanceof Unidade) {
            $unidade   = $record->loadMissing('projeto');
            $contratos = ContratoVenda::with(['cliente', 'unidade.projeto', 'corretor', 'baloes'])
                ->where('unidade_id', $unidade->id)
                ->orderByRaw("CASE WHEN status IN ('cancelado', 'distratado') THEN 1 ELSE 0 END")
                ->orderByDesc('data_contrato')
                ->orderByDesc('id')
                ->get();
            $contrato = $contratos->first();
            $cliente  = $contrato?->cliente;
        }

        return [
            'cliente'   => $cliente,
            'contrato'  => $contrato,
            'unidade'   => $unidade,
            'contratos' => $contratos,
        ];
    }

    public static function resolverDados(Model $record): array
    {
        $ent       = self::resolverEntidades($record);
        $cliente   = $ent['cliente'];
        $contrato  = $ent['contrato'];
        $unidade   = $ent['unidade'];
        $contratos = $ent['contratos'];

        $contasQuery = ContaReceber::with(['planoConta', 'contaBancaria', 'projeto'])
            ->orderBy('data_vencimento')
            ->orderBy('id');

        if ($contrato) {
            $temVariosContratos = $contratos->count() > 1;
            $identUnidade       = trim((string) ($unidade?->identificacao ?? ''));
            $projId             = $unidade?->projeto_id;

            $contasQuery->where(function ($q) use ($contrato, $cliente, $temVariosContratos, $identUnidade, $projId) {
                $q->where('contrato_venda_id', $contrato->id);

                if ($cliente) {
                    $q->orWhere(function ($q2) use ($cliente, $temVariosContratos, $identUnidade, $projId) {
                        $q2->whereNull('contrato_venda_id')
                            ->where('cliente_id', $cliente->id);

                        if ($temVariosContratos) {
                            if ($projId) {
                                $q2->where('projeto_id', $projId);
                            }
                            if ($identUnidade !== '') {
                                $q2->where('numero_documento', 'like', '%' . $identUnidade . '%');
                            }
                        }
                    });
                }
            });
        } elseif ($cliente) {
            $contasQuery->where('cliente_id', $cliente->id);
        } else {
            $contasQuery->whereRaw('1 = 0');
        }

        /** @var Collection<int, ContaReceber> $contas */
        $contas = $contasQuery->get();

        $hoje = now()->startOfDay();
        $temTitulosLegados = $contrato
            ? $contas->contains(fn (ContaReceber $c) => $c->contrato_venda_id === null)
            : false;

        $contasFormatadas = $contas->map(function (ContaReceber $c) use ($hoje) {
            $venc     = self::parseData($c->data_vencimento);
            $rec      = self::parseData($c->data_recebimento);
            $valor    = (float) ($c->valor ?? 0);
            $recebido = (float) ($c->valor_recebido ?? 0);
            $status   = (string) ($c->status ?? 'aberto');

            $estaAtrasado = $status !== 'recebido'
                && $status !== 'cancelado'
                && ($status === 'vencido' || ($venc && $venc->lt($hoje)));

            $categoria = match (true) {
                $status === 'cancelado' => 'cancelado',
                $status === 'recebido'  => 'recebido',
                $estaAtrasado           => 'atrasado',
                default                 => 'aberto',
            };

            $saldo = $status === 'recebido' || $status === 'cancelado'
                ? 0.0
                : max(0.0, $valor - $recebido);

            return [
                'id'               => $c->id,
                'descricao'        => (string) ($c->descricao ?: 'Parcela #' . $c->id),
                'numero_documento' => (string) ($c->numero_documento ?? ''),
                'legado'           => $c->contrato_venda_id === null,
                'vencimento'       => $venc?->format('d/m/Y') ?? '—',
                'recebimento'      => $rec?->format('d/m/Y'),
                'dias_atraso'      => ($estaAtrasado && $venc) ? (int) $venc->diffInDays($hoje) : 0,
                'valor'            => $valor,
                'valor_recebido'   => $recebido,
                'saldo'            => $saldo,
                'status'           => $status,
                'categoria'        => $categoria,
                'plano_conta'      => (string) ($c->planoConta?->nome ?? ''),
                'conta_bancaria'   => (string) ($c->contaBancaria?->nome ?? ''),
                'conciliado'       => (bool) $c->conciliado_bancariamente,
                'inter_situacao'   => (string) ($c->inter_situacao ?? ''),
                'inter_codigo'     => (string) ($c->inter_codigo_solicitacao ?? ''),
                'inter_linha'      => (string) ($c->inter_linha_digitavel ?? ''),
                'inter_pix'        => (string) ($c->inter_pix_copia_cola ?? ''),
                'boleto_url'       => $c->inter_codigo_solicitacao ? route('boleto.pdf', $c) : null,
            ];
        })->values();

        $ativos = $contasFormatadas->where('categoria', '!=', 'cancelado');

        $totalCr       = (float) $ativos->sum('valor');
        $totalRecebido = (float) $ativos->sum(function (array $c) {
            if ($c['categoria'] === 'recebido') {
                return $c['valor_recebido'] > 0 ? $c['valor_recebido'] : $c['valor'];
            }

            return $c['valor_recebido'];
        });
        $totalAberto   = (float) $ativos->whereIn('categoria', ['aberto', 'atrasado'])->sum('saldo');
        $totalAtraso   = (float) $ativos->where('categoria', 'atrasado')->sum('saldo');
        $valorBase     = (float) ($contrato?->valor_venda > 0 ? $contrato->valor_venda : $totalCr);
        $percentual    = $valorBase > 0 ? min(100, round(($totalRecebido / $valorBase) * 100, 1)) : 0;

        $contadores = [
            'todos'     => $contasFormatadas->count(),
            'atrasado'  => $contasFormatadas->where('categoria', 'atrasado')->count(),
            'aberto'    => $contasFormatadas->where('categoria', 'aberto')->count(),
            'recebido'  => $contasFormatadas->where('categoria', 'recebido')->count(),
            'cancelado' => $contasFormatadas->where('categoria', 'cancelado')->count(),
        ];

        $whatsBruto  = $cliente?->whatsapp ?: $cliente?->telefone;
        $whatsDigito = preg_replace('/\D+/', '', (string) $whatsBruto);
        if (in_array(strlen($whatsDigito), [10, 11], true)) {
            $whatsDigito = '55' . $whatsDigito;
        }
        $whatsappUrl = strlen($whatsDigito) >= 12 ? 'https://wa.me/' . $whatsDigito : null;

        $unidadeCabecalho = null;
        if ($unidade) {
            $unidadeCabecalho = ($unidade->projeto?->nome ?? 'Projeto') . ' • Unid. ' . $unidade->identificacao;
        } else {
            $contaRef = $contas->first(fn (ContaReceber $c) => filled($c->numero_documento) || filled($c->projeto_id));
            $projNome = $contaRef?->projeto?->nome;
            $docNum   = trim((string) ($contaRef?->numero_documento ?? ''));

            if ($projNome && $docNum !== '') {
                $unidadeCabecalho = "{$projNome} • Unid. {$docNum}";
            } elseif ($docNum !== '') {
                $unidadeCabecalho = "Unid. {$docNum}";
            } elseif ($projNome) {
                $unidadeCabecalho = $projNome;
            }
        }

        return [
            'cliente'           => $cliente,
            'contrato'          => $contrato,
            'contratos'         => $contratos,
            'unidade'           => $unidade,
            'unidadeCabecalho'  => $unidadeCabecalho,
            'contas'            => $contasFormatadas,
            'temTitulosLegados' => $temTitulosLegados,
            'whatsappUrl'       => $whatsappUrl,
            'abaInicial'        => $contasFormatadas->isEmpty() ? 'contrato' : 'financeiro',
            'resumo'            => [
                'valor_venda'    => $valorBase,
                'total_cr'       => $totalCr,
                'total_recebido' => $totalRecebido,
                'total_aberto'   => $totalAberto,
                'total_atraso'   => $totalAtraso,
                'percentual'     => $percentual,
                'contadores'     => $contadores,
            ],
            'fmtData'           => fn ($d) => self::parseData($d)?->format('d/m/Y') ?? '—',
            'fmtMoeda'          => fn ($v) => 'R$ ' . number_format((float) ($v ?? 0), 2, ',', '.'),
        ];
    }

    protected static function buscarContratosDoCliente(int $clienteId): Collection
    {
        return ContratoVenda::with(['unidade.projeto', 'corretor', 'baloes'])
            ->where('cliente_id', $clienteId)
            ->orderByRaw("CASE WHEN status IN ('cancelado', 'distratado') THEN 1 ELSE 0 END")
            ->orderByDesc('data_contrato')
            ->orderByDesc('id')
            ->get();
    }

    protected static function parseData(mixed $valor): ?Carbon
    {
        if (empty($valor)) {
            return null;
        }

        if ($valor instanceof Carbon) {
            return $valor;
        }

        try {
            return Carbon::parse($valor);
        } catch (\Throwable) {
            return null;
        }
    }
}
