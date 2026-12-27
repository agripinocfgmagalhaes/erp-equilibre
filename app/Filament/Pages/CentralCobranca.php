<?php

namespace App\Filament\Pages;

use App\Filament\Actions\VerDossieClienteAction;
use App\Filament\Pages\Widgets\CobrancaStatsWidget;
use App\Models\Cliente;
use App\Models\CobrancaInteracao;
use App\Models\ContaReceber;
use App\Models\Projeto;
use App\Services\InterBoletoService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Illuminate\Support\Str;

class CentralCobranca extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    protected static ?string $navigationLabel = 'Cobrança';
    protected static ?string $title = 'Central de Cobrança';
    protected static string|\UnitEnum|null $navigationGroup = 'Financeiro';
    protected static ?int $navigationSort = 3;
    protected static ?string $slug = 'cobranca';

    protected string $view = 'filament.pages.central-cobranca';
    protected \Filament\Support\Enums\Width|string|null $maxContentWidth = 'full';

    public string $aba = 'cobrar_hoje';

    private static function subqueryCobranca(string $hoje): QueryBuilder
    {
        return DB::table('contas_receber')
            ->selectRaw('
                cliente_id,
                COUNT(*) as qtd_parcelas_atraso,
                SUM(CASE WHEN DATEDIFF(?, data_vencimento) >= 30 THEN 1 ELSE 0 END) as qtd_parcelas_d30,
                MAX(DATEDIFF(?, data_vencimento)) as max_dias_atraso,
                MIN(data_vencimento) as vencimento_mais_antigo,
                ROUND(SUM(GREATEST(0, valor - COALESCE(valor_recebido, 0))), 2) as total_vencido_original,
                ROUND(SUM(
                    GREATEST(0, valor - COALESCE(valor_recebido, 0))
                    + (GREATEST(0, valor - COALESCE(valor_recebido, 0)) * 0.02)
                    + (GREATEST(0, valor - COALESCE(valor_recebido, 0)) * (0.01 / 30) * GREATEST(0, DATEDIFF(?, data_vencimento)))
                ), 2) as total_vencido_atualizado
            ', [$hoje, $hoje, $hoje])
            ->whereIn('status', ['aberto', 'vencido', 'parcial'])
            ->whereNotNull('cliente_id')
            ->whereDate('data_vencimento', '<', $hoje)
            ->groupBy('cliente_id');
    }

    private static function subqueryInteracoes(): QueryBuilder
    {
        $exprDataContato = config('app.timezone') === 'UTC'
            ? 'DATE(DATE_SUB(MAX(ci.created_at), INTERVAL 3 HOUR))'
            : 'DATE(MAX(ci.created_at))';

        return DB::table('cobranca_interacoes as ci')
            ->selectRaw("
                ci.cliente_id,
                COUNT(*) as qtd_interacoes,
                MAX(ci.created_at) as ultimo_contato_em,
                {$exprDataContato} as ultimo_contato_data,
                (
                    SELECT ci2.resultado
                    FROM cobranca_interacoes ci2
                    WHERE ci2.cliente_id = ci.cliente_id
                    ORDER BY ci2.id DESC
                    LIMIT 1
                ) as ultimo_resultado,
                (
                    SELECT ci3.data_promessa
                    FROM cobranca_interacoes ci3
                    WHERE ci3.cliente_id = ci.cliente_id
                      AND ci3.data_promessa IS NOT NULL
                    ORDER BY ci3.id DESC
                    LIMIT 1
                ) as ultima_promessa_data
            ")
            ->groupBy('ci.cliente_id');
    }

    /** @return array{sql: string, bindings: array<int, string>} */
    private static function sqlCobrarHoje(string $hoje): array
    {
        $sql = "CASE
            WHEN cob.max_dias_atraso < 3 THEN 0
            WHEN ci_agg.ultima_promessa_data IS NOT NULL AND ci_agg.ultima_promessa_data >= ? THEN 0
            WHEN ci_agg.ultima_promessa_data IS NOT NULL AND ci_agg.ultima_promessa_data < ?
                 AND (ci_agg.ultimo_contato_data IS NULL OR ci_agg.ultimo_contato_data <= ci_agg.ultima_promessa_data) THEN 1
            WHEN ci_agg.ultimo_contato_data IS NULL THEN 1
            WHEN cob.max_dias_atraso BETWEEN 26 AND 29 AND DATEDIFF(?, ci_agg.ultimo_contato_data) >= 3 THEN 1
            WHEN cob.max_dias_atraso BETWEEN 30 AND 35
                 AND ci_agg.ultimo_contato_data < DATE_ADD(cob.vencimento_mais_antigo, INTERVAL 30 DAY) THEN 1
            WHEN ci_agg.ultimo_resultado = 'enviado_protesto' THEN IF(DATEDIFF(?, ci_agg.ultimo_contato_data) >= 30, 1, 0)
            WHEN cob.max_dias_atraso >= 60 THEN IF(DATEDIFF(?, ci_agg.ultimo_contato_data) >= 30, 1, 0)
            WHEN cob.max_dias_atraso >= 30 THEN IF(DATEDIFF(?, ci_agg.ultimo_contato_data) >= 15, 1, 0)
            WHEN cob.max_dias_atraso >= 16 THEN IF(DATEDIFF(?, ci_agg.ultimo_contato_data) >= 7, 1, 0)
            ELSE IF(DATEDIFF(?, ci_agg.ultimo_contato_data) >= 5, 1, 0)
        END";

        return [
            'sql' => $sql,
            'bindings' => array_fill(0, 8, $hoje),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $hoje = Carbon::today('America/Fortaleza')->toDateString();
        $regra = self::sqlCobrarHoje($hoje);

        $qtd = (int) DB::query()
            ->fromSub(self::subqueryCobranca($hoje), 'cob')
            ->leftJoinSub(self::subqueryInteracoes(), 'ci_agg', 'ci_agg.cliente_id', '=', 'cob.cliente_id')
            ->whereRaw("({$regra['sql']}) = 1", $regra['bindings'])
            ->count();

        return $qtd > 0 ? (string) $qtd : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'danger';
    }

    protected function getHeaderWidgets(): array
    {
        return [
            CobrancaStatsWidget::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('atualizarBoletosInter')
                ->label('Atualizar Boletos Inter')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(function (): void {
                    $hoje = Carbon::today('America/Fortaleza')->toDateString();
                    $service = app(InterBoletoService::class);
                    $pendentes = ContaReceber::whereIn('status', ['aberto', 'vencido', 'parcial'])
                        ->whereDate('data_vencimento', '<', $hoje)
                        ->whereNotNull('inter_codigo_solicitacao')
                        ->whereNotIn('inter_situacao', ['RECEBIDO', 'CANCELADO'])
                        ->get();

                    $baixados = 0;
                    foreach ($pendentes as $conta) {
                        try {
                            $service->consultar($conta);
                            if ($conta->fresh()->status === 'recebido') {
                                $baixados++;
                            }
                        } catch (\Throwable) {
                        }
                    }

                    $this->dispatch('cobranca-atualizada');

                    Notification::make()
                        ->title($pendentes->count() . ' boleto(s) consultado(s) no Inter')
                        ->body($baixados > 0 ? "{$baixados} título(s) confirmado(s) e baixado(s)." : null)
                        ->success()
                        ->send();
                }),
        ];
    }

    public function setAba(string $aba): void
    {
        $this->aba = $aba;
        $this->resetTable();
    }

    public function getContadoresAbasProperty(): array
    {
        $hoje = Carbon::today('America/Fortaleza')->toDateString();
        $regra = self::sqlCobrarHoje($hoje);

        $res = DB::query()
            ->fromSub(self::subqueryCobranca($hoje), 'cob')
            ->leftJoinSub(self::subqueryInteracoes(), 'ci_agg', 'ci_agg.cliente_id', '=', 'cob.cliente_id')
            ->selectRaw("
                COUNT(*) as todos,
                SUM({$regra['sql']}) as cobrar_hoje,
                SUM(CASE WHEN cob.max_dias_atraso >= 3 THEN 1 ELSE 0 END) as cobrar_agora,
                SUM(CASE WHEN cob.max_dias_atraso BETWEEN 3 AND 29 THEN 1 ELSE 0 END) as d3_d29,
                SUM(CASE WHEN cob.max_dias_atraso >= 30 THEN 1 ELSE 0 END) as protesto,
                SUM(CASE WHEN ci_agg.ultima_promessa_data IS NOT NULL THEN 1 ELSE 0 END) as promessas,
                SUM(CASE WHEN cob.max_dias_atraso < 3 THEN 1 ELSE 0 END) as compensacao
            ", $regra['bindings'])
            ->first();

        return [
            'cobrar_hoje' => (int) ($res->cobrar_hoje ?? 0),
            'cobrar_agora' => (int) ($res->cobrar_agora ?? 0),
            'd3_d29' => (int) ($res->d3_d29 ?? 0),
            'protesto' => (int) ($res->protesto ?? 0),
            'promessas' => (int) ($res->promessas ?? 0),
            'compensacao' => (int) ($res->compensacao ?? 0),
            'todos' => (int) ($res->todos ?? 0),
        ];
    }

    public static function queryCobrarHoje(): Builder
    {
        $hoje = Carbon::today('America/Fortaleza')->toDateString();
        $regra = self::sqlCobrarHoje($hoje);

        return Cliente::query()
            ->joinSub(self::subqueryCobranca($hoje), 'cob', 'cob.cliente_id', '=', 'clientes.id')
            ->leftJoinSub(self::subqueryInteracoes(), 'ci_agg', 'ci_agg.cliente_id', '=', 'clientes.id')
            ->select([
                'clientes.*',
                'cob.qtd_parcelas_atraso',
                'cob.qtd_parcelas_d30',
                'cob.max_dias_atraso',
                'cob.vencimento_mais_antigo',
                'cob.total_vencido_original',
                'cob.total_vencido_atualizado',
                DB::raw('COALESCE(ci_agg.qtd_interacoes, 0) as qtd_interacoes'),
                'ci_agg.ultimo_contato_em',
                'ci_agg.ultimo_contato_data',
                'ci_agg.ultimo_resultado',
                'ci_agg.ultima_promessa_data',
            ])
            ->whereRaw("({$regra['sql']}) = 1", $regra['bindings']);
    }

    protected function queryTabela(): Builder
    {
        $hoje = Carbon::today('America/Fortaleza')->toDateString();
        $regra = self::sqlCobrarHoje($hoje);

        $query = Cliente::query()
            ->joinSub(self::subqueryCobranca($hoje), 'cob', 'cob.cliente_id', '=', 'clientes.id')
            ->leftJoinSub(self::subqueryInteracoes(), 'ci_agg', 'ci_agg.cliente_id', '=', 'clientes.id')
            ->select([
                'clientes.*',
                'cob.qtd_parcelas_atraso',
                'cob.qtd_parcelas_d30',
                'cob.max_dias_atraso',
                'cob.vencimento_mais_antigo',
                'cob.total_vencido_original',
                'cob.total_vencido_atualizado',
                DB::raw('COALESCE(ci_agg.qtd_interacoes, 0) as qtd_interacoes'),
                'ci_agg.ultimo_contato_em',
                'ci_agg.ultimo_contato_data',
                'ci_agg.ultimo_resultado',
                'ci_agg.ultima_promessa_data',
            ])
            ->selectRaw("({$regra['sql']}) as cobrar_hoje", $regra['bindings'])
            ->with([
                'contasReceber' => fn ($q) => $q
                    ->with(['projeto', 'contratoVenda.unidade.projeto'])
                    ->whereIn('status', ['aberto', 'vencido', 'parcial'])
                    ->whereDate('data_vencimento', '<', $hoje)
                    ->orderBy('data_vencimento')
                    ->orderBy('id'),
                'cobrancaInteracoes' => fn ($q) => $q->with('user')->latest('id'),
            ]);

        match ($this->aba) {
            'cobrar_hoje' => $query->whereRaw("({$regra['sql']}) = 1", $regra['bindings']),
            'cobrar_agora' => $query->where('cob.max_dias_atraso', '>=', 3),
            'd3_d29' => $query->whereBetween('cob.max_dias_atraso', [3, 29]),
            'protesto' => $query->where('cob.max_dias_atraso', '>=', 30),
            'promessas' => $query->whereNotNull('ci_agg.ultima_promessa_data'),
            'compensacao' => $query->where('cob.max_dias_atraso', '<', 3),
            default => null,
        };

        return $query;
    }

    /** @return array{cobrar_hoje: bool, badge: string, cor: string, descricao: string} */
    private function calcularProximaAcao(Cliente $r, Carbon $hoje): array
    {
        $maxDias = (int) ($r->max_dias_atraso ?? 0);
        $vencAntigo = $r->vencimento_mais_antigo
            ? Carbon::parse($r->vencimento_mais_antigo)->startOfDay()
            : $hoje->copy()->subDays($maxDias);

        if ($maxDias < 3) {
            $dataD3 = $vencAntigo->copy()->addDays(3);

            return [
                'cobrar_hoje' => false,
                'badge' => 'Aguardar D+3',
                'cor' => 'gray',
                'descricao' => 'Libera em ' . $dataD3->format('d/m'),
            ];
        }

        $promessaData = $r->ultima_promessa_data
            ? Carbon::parse($r->ultima_promessa_data)->startOfDay()
            : null;

        $ultimoContatoData = $r->ultimo_contato_data
            ? Carbon::parse($r->ultimo_contato_data)->startOfDay()
            : null;

        $ultimoResultado = (string) ($r->ultimo_resultado ?? '');

        if ($promessaData && $promessaData->gt($hoje)) {
            return [
                'cobrar_hoje' => false,
                'badge' => 'Aguardar promessa',
                'cor' => 'success',
                'descricao' => 'Prometido p/ ' . $promessaData->format('d/m/Y'),
            ];
        }

        if ($promessaData && $promessaData->equalTo($hoje)) {
            return [
                'cobrar_hoje' => false,
                'badge' => 'Promessa hoje',
                'cor' => 'warning',
                'descricao' => 'Conferir conciliação amanhã',
            ];
        }

        if ($promessaData && $promessaData->lt($hoje) && (! $ultimoContatoData || $ultimoContatoData->lte($promessaData))) {
            return [
                'cobrar_hoje' => true,
                'badge' => 'Cobrar hoje',
                'cor' => 'danger',
                'descricao' => 'Promessa vencida em ' . $promessaData->format('d/m'),
            ];
        }

        if (! $ultimoContatoData) {
            $desc = match (true) {
                $maxDias >= 60 => 'Acordo, protesto ou distrato',
                $maxDias >= 30 => 'Expirou — oferecer Pix atualizado',
                $maxDias >= 26 => 'Urgente: boleto expira em ' . max(1, 30 - $maxDias) . 'd',
                $maxDias >= 16 => 'WhatsApp + Ligação (1º contato)',
                default => '1º contato via WhatsApp',
            };

            return [
                'cobrar_hoje' => true,
                'badge' => 'Cobrar hoje',
                'cor' => $maxDias >= 26 ? 'danger' : 'warning',
                'descricao' => $desc,
            ];
        }

        $diasSemContato = $ultimoContatoData->gte($hoje)
            ? 0
            : (int) $ultimoContatoData->diffInDays($hoje);

        if ($maxDias >= 26 && $maxDias <= 29) {
            if ($diasSemContato >= 3) {
                return [
                    'cobrar_hoje' => true,
                    'badge' => 'Cobrar hoje',
                    'cor' => 'danger',
                    'descricao' => 'Aviso: boleto expira em ' . max(1, 30 - $maxDias) . 'd',
                ];
            }

            $prox = $ultimoContatoData->copy()->addDays(3);
            $faltam = max(1, (int) $hoje->diffInDays($prox));

            return [
                'cobrar_hoje' => false,
                'badge' => "Em {$faltam}d",
                'cor' => 'gray',
                'descricao' => 'Aviso expiração em ' . $prox->format('d/m'),
            ];
        }

        $dataExpiracao = $vencAntigo->copy()->addDays(30);
        if ($maxDias >= 30 && $maxDias <= 35 && $ultimoContatoData->lt($dataExpiracao)) {
            return [
                'cobrar_hoje' => true,
                'badge' => 'Cobrar hoje',
                'cor' => 'danger',
                'descricao' => 'Expirou — oferecer Pix atualizado',
            ];
        }

        if ($ultimoResultado === 'enviado_protesto') {
            $intervalo = 30;
            $acao = 'Revisar protesto';
        } elseif ($maxDias >= 60) {
            $intervalo = 30;
            $acao = 'Acordo formal / protesto / distrato';
        } elseif ($maxDias >= 30) {
            $intervalo = 15;
            $acao = 'Acordo ou Pix atualizado';
        } elseif ($maxDias >= 16) {
            $intervalo = 7;
            $acao = 'WhatsApp + Ligação';
        } else {
            $intervalo = 5;
            $acao = 'Follow-up via WhatsApp';
        }

        if ($diasSemContato >= $intervalo) {
            return [
                'cobrar_hoje' => true,
                'badge' => 'Cobrar hoje',
                'cor' => $maxDias >= 30 ? 'danger' : 'warning',
                'descricao' => $acao,
            ];
        }

        $prox = $ultimoContatoData->copy()->addDays($intervalo);
        $faltam = max(1, (int) $hoje->diffInDays($prox));

        return [
            'cobrar_hoje' => false,
            'badge' => "Em {$faltam}d",
            'cor' => 'gray',
            'descricao' => 'Próx. ' . $prox->format('d/m') . " • {$acao}",
        ];
    }

    public function table(Table $table): Table
    {
        $hoje = Carbon::today('America/Fortaleza');
        $hojeStr = $hoje->toDateString();

        return $table
            ->query(fn (): Builder => $this->queryTabela())
            ->defaultSort('max_dias_atraso', 'asc')
            ->striped()
            ->paginated([25, 50, 100])
            ->emptyStateHeading('Nenhum cliente pendente nesta fila')
            ->emptyStateDescription('Troque a aba acima ou limpe os filtros para visualizar outros títulos em atraso.')
            ->columns([
                TextColumn::make('nome')
                    ->label('Cliente')
                    ->weight('bold')
                    ->searchable(['clientes.nome', 'clientes.cpf', 'clientes.whatsapp', 'clientes.telefone'])
                    ->sortable()
                    ->description(function (Cliente $r): string {
                        $tels = $this->extrairTelefonesCliente($r);
                        $tel = $tels[0]['display'] ?? 'Sem WhatsApp';
                        return $r->cpf ? "{$tel} • {$r->cpf}" : $tel;
                    }),

                TextColumn::make('projetos_resumo')
                    ->label('Projeto / Unidade')
                    ->state(function (Cliente $r): string {
                        $projs = $r->contasReceber
                            ->map(fn (ContaReceber $c) => $c->projeto?->nome ?: $c->contratoVenda?->unidade?->projeto?->nome)
                            ->filter()
                            ->unique()
                            ->values();

                        return $projs->isNotEmpty() ? $projs->implode(', ') : '—';
                    })
                    ->description(function (Cliente $r): ?string {
                        $unids = $r->contasReceber
                            ->map(fn (ContaReceber $c) => $c->contratoVenda?->unidade?->identificacao ?: $c->numero_documento)
                            ->filter()
                            ->unique()
                            ->take(3)
                            ->values();

                        return $unids->isNotEmpty() ? 'Un./Doc: ' . $unids->implode(', ') : null;
                    })
                    ->wrap(),

                TextColumn::make('max_dias_atraso')
                    ->label('Atraso / Régua')
                    ->badge()
                    ->sortable()
                    ->formatStateUsing(function ($state): string {
                        $d = (int) $state;
                        $rotulo = match (true) {
                            $d >= 30 => 'Protesto',
                            $d >= 16 => 'Atenção',
                            $d >= 3 => 'Cobrar',
                            default => 'Compensação',
                        };
                        return "D+{$d} • {$rotulo}";
                    })
                    ->color(function ($state): string {
                        $d = (int) $state;
                        return match (true) {
                            $d >= 30 => 'danger',
                            $d >= 16 => 'warning',
                            $d >= 3 => 'info',
                            default => 'gray',
                        };
                    })
                    ->description(function (Cliente $r): string {
                        $qtd = (int) ($r->qtd_parcelas_atraso ?? 0);
                        $d30 = (int) ($r->qtd_parcelas_d30 ?? 0);
                        $txt = $qtd === 1 ? '1 parcela' : "{$qtd} parcelas";
                        return $d30 > 0 ? "{$txt} ({$d30} c/ 30+d)" : $txt;
                    }),

                TextColumn::make('cobrar_hoje')
                    ->label('Próxima Ação')
                    ->badge()
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $dir = $direction === 'desc' ? 'desc' : 'asc';
                        return $query->orderByRaw("cobrar_hoje {$dir}, cob.max_dias_atraso asc");
                    })
                    ->state(fn (Cliente $r): string => $this->calcularProximaAcao($r, $hoje)['badge'])
                    ->color(fn (Cliente $r): string => $this->calcularProximaAcao($r, $hoje)['cor'])
                    ->description(fn (Cliente $r): string => $this->calcularProximaAcao($r, $hoje)['descricao'])
                    ->wrap(),

                TextColumn::make('total_vencido_original')
                    ->label('Vencido')
                    ->money('BRL')
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('total_vencido_atualizado')
                    ->label('Atualizado Hoje')
                    ->money('BRL')
                    ->alignEnd()
                    ->weight('bold')
                    ->sortable()
                    ->color(fn (Cliente $r): ?string => ((int) ($r->max_dias_atraso ?? 0)) >= 30 ? 'danger' : null)
                    ->description(function (Cliente $r): ?string {
                        $enc = round((float) $r->total_vencido_atualizado - (float) $r->total_vencido_original, 2);
                        return $enc > 0 ? '+ R$ ' . number_format($enc, 2, ',', '.') : null;
                    }),

                TextColumn::make('ultima_promessa_data')
                    ->label('Promessa')
                    ->badge()
                    ->sortable()
                    ->placeholder('—')
                    ->formatStateUsing(fn ($state): string => $state ? Carbon::parse($state)->format('d/m/Y') : '—')
                    ->color(function ($state) use ($hojeStr): string {
                        if (! $state) {
                            return 'gray';
                        }
                        $data = substr((string) $state, 0, 10);
                        if ($data < $hojeStr) {
                            return 'danger';
                        }
                        if ($data === $hojeStr) {
                            return 'warning';
                        }
                        return 'success';
                    }),

                TextColumn::make('ultimo_contato_em')
                    ->label('Último Contato')
                    ->sortable()
                    ->placeholder('Nunca cobrado')
                    ->state(function (Cliente $r): ?string {
                        /** @var CobrancaInteracao|null $ultima */
                        $ultima = $r->cobrancaInteracoes->first();
                        if (! $ultima) {
                            return null;
                        }
                        $dt = $ultima->created_at?->timezone('America/Fortaleza')->format('d/m H:i') ?? '';
                        return trim("{$dt} — {$ultima->resultadoLabel()}");
                    })
                    ->description(function (Cliente $r): ?string {
                        /** @var CobrancaInteracao|null $ultima */
                        $ultima = $r->cobrancaInteracoes->first();
                        return $ultima?->observacao ? Str::limit($ultima->observacao, 46) : null;
                    })
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('projeto_id')
                    ->label('Empreendimento')
                    ->options(fn () => Projeto::orderBy('nome')->pluck('nome', 'id')->all())
                    ->searchable()
                    ->query(function (Builder $query, array $data) use ($hojeStr): Builder {
                        if (blank($data['value'] ?? null)) {
                            return $query;
                        }
                        return $query->whereExists(function ($q) use ($data, $hojeStr) {
                            $q->selectRaw('1')
                                ->from('contas_receber as cr_p')
                                ->whereColumn('cr_p.cliente_id', 'clientes.id')
                                ->where('cr_p.projeto_id', $data['value'])
                                ->whereIn('cr_p.status', ['aberto', 'vencido', 'parcial'])
                                ->whereDate('cr_p.data_vencimento', '<', $hojeStr);
                        });
                    }),

                SelectFilter::make('situacao_contato')
                    ->label('Situação do Contato')
                    ->options([
                        'cobrar_hoje' => 'Cobrar hoje (na régua)',
                        'nunca_cobrado' => 'Nunca cobrado',
                        'sem_contato_3d' => 'Sem contato há +3 dias',
                        'sem_whatsapp' => 'Sem WhatsApp cadastrado',
                    ])
                    ->query(function (Builder $query, array $data) use ($hojeStr): Builder {
                        $val = $data['value'] ?? null;
                        if (blank($val)) {
                            return $query;
                        }
                        if ($val === 'cobrar_hoje') {
                            $regra = self::sqlCobrarHoje($hojeStr);
                            return $query->whereRaw("({$regra['sql']}) = 1", $regra['bindings']);
                        }
                        return match ($val) {
                            'nunca_cobrado' => $query->whereNull('ci_agg.ultimo_contato_em'),
                            'sem_contato_3d' => $query->where(function (Builder $q) {
                                $q->whereNull('ci_agg.ultimo_contato_em')
                                    ->orWhere('ci_agg.ultimo_contato_em', '<', now('America/Fortaleza')->subDays(3));
                            }),
                            'sem_whatsapp' => $query->where(function (Builder $q) {
                                $q->whereNull('clientes.whatsapp')->orWhere('clientes.whatsapp', '');
                            })->where(function (Builder $q) {
                                $q->whereNull('clientes.telefone')->orWhere('clientes.telefone', '');
                            }),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                Action::make('whatsapp')
                    ->label('WhatsApp')
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->color('success')
                    ->modalWidth('2xl')
                    ->modalHeading(fn (Cliente $record): string => 'Cobrar via WhatsApp — ' . $record->nome)
                    ->modalDescription(function (Cliente $record): string {
                        $d = (int) ($record->max_dias_atraso ?? 0);
                        return match (true) {
                            $d >= 30 => "D+{$d} — Sujeito a protesto / Pix atualizado",
                            $d >= 16 => "D+{$d} — Cobrança firme (boleto perto de expirar)",
                            $d >= 3 => "D+{$d} — Lembrete de atraso",
                            default => "D+{$d} — Em compensação bancária",
                        };
                    })
                    ->modalSubmitActionLabel('Abrir no WhatsApp')
                    ->fillForm(function (Cliente $record): array {
                        $hoje = Carbon::today('America/Fortaleza');
                        $parcelas = $this->parcelasAtrasoCliente($record->id);
                        $maxDias = (int) $parcelas->max(fn (ContaReceber $c) => $c->data_vencimento ? $c->data_vencimento->copy()->startOfDay()->diffInDays($hoje) : 0);
                        $opcoes = $this->extrairTelefonesCliente($record);

                        return [
                            'telefone_opcao' => $opcoes[0]['digits'] ?? null,
                            'telefone' => $opcoes[0]['digits'] ?? '',
                            'mensagem' => $this->montarMensagemWhatsApp($record, $parcelas, $hoje, $maxDias),
                            'registrar_interacao' => true,
                            'salvar_whatsapp' => blank($record->whatsapp) && empty($opcoes),
                        ];
                    })
                    ->schema(function (Cliente $record): array {
                        $opcoes = $this->extrairTelefonesCliente($record);
                        $campos = [];

                        if (count($opcoes) > 1) {
                            $campos[] = Select::make('telefone_opcao')
                                ->label('Telefones cadastrados')
                                ->options(collect($opcoes)->mapWithKeys(fn ($o) => [$o['digits'] => "{$o['label']}: {$o['display']}"])->all())
                                ->live()
                                ->afterStateUpdated(fn ($state, $set) => $state ? $set('telefone', $state) : null);
                        }

                        $campos[] = TextInput::make('telefone')
                            ->label('Número de WhatsApp (com DDD)')
                            ->placeholder('Ex.: 85999999999')
                            ->required();

                        if (blank($record->whatsapp)) {
                            $campos[] = Toggle::make('salvar_whatsapp')
                                ->label('Salvar este número no campo WhatsApp do cliente')
                                ->default(empty($opcoes));
                        }

                        $campos[] = Textarea::make('mensagem')
                            ->label('Mensagem (editável)')
                            ->rows(11)
                            ->required();

                        $campos[] = Toggle::make('registrar_interacao')
                            ->label('Registrar cobrança automaticamente no histórico')
                            ->default(true);

                        return $campos;
                    })
                    ->action(function (Cliente $record, array $data): void {
                        $digits = $this->normalizarTelefoneBr((string) ($data['telefone'] ?? ''));
                        if (! $digits) {
                            Notification::make()
                                ->title('Número de WhatsApp inválido')
                                ->body('Informe um telefone com DDD (10 ou 11 dígitos).')
                                ->danger()
                                ->send();
                            return;
                        }

                        if (! empty($data['salvar_whatsapp']) && blank($record->whatsapp)) {
                            $record->update(['whatsapp' => trim((string) $data['telefone'])]);
                        }

                        if (! empty($data['registrar_interacao'])) {
                            $d = (int) ($record->max_dias_atraso ?? 0);
                            CobrancaInteracao::create([
                                'cliente_id' => $record->id,
                                'user_id' => auth()->id(),
                                'canal' => 'whatsapp',
                                'resultado' => 'enviado_cobranca',
                                'observacao' => "Cobrança enviada via WhatsApp (D+{$d}).",
                            ]);
                            $this->dispatch('cobranca-atualizada');
                        }

                        $url = 'https://wa.me/' . $digits . '?text=' . rawurlencode(trim((string) $data['mensagem']));
                        $this->js('window.open(' . Js::from($url) . ', "_blank", "noopener,noreferrer");');

                        Notification::make()
                            ->title('WhatsApp aberto')
                            ->body(! empty($data['registrar_interacao']) ? 'Interação registrada no histórico.' : null)
                            ->success()
                            ->send();
                    }),

                Action::make('parcelas')
                    ->label('Parcelas')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->slideOver()
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar')
                    ->modalHeading(fn (Cliente $record): string => 'Parcelas em Atraso — ' . $record->nome)
                    ->modalDescription(fn (Cliente $record): string => ($record->qtd_parcelas_atraso ?? 0) . ' parcela(s) vencida(s) • Multa 2% + Juros 1% a.m.')
                    ->modalContent(function (Cliente $record): View {
                        $hoje = Carbon::today('America/Fortaleza');
                        $parcelas = $this->parcelasAtrasoCliente($record->id)->map(function (ContaReceber $c) use ($hoje) {
                            $venc = $c->data_vencimento ? $c->data_vencimento->copy()->startOfDay() : $hoje;
                            $dias = (int) $venc->diffInDays($hoje);
                            $saldo = round(max(0.0, (float) $c->valor - (float) $c->valor_recebido), 2);
                            $atualizado = $c->valorAtualizadoParaData($hoje->toDateString(), 2.0, 1.0);
                            $sit = strtoupper((string) ($c->inter_situacao ?? ''));
                            $emitidoRecente = $c->inter_emitido_em && Carbon::parse($c->inter_emitido_em)->gte($hoje->copy()->subDays(5));
                            $temCod = filled($c->inter_codigo_solicitacao);
                            $temPixOuLinha = filled($c->inter_pix_copia_cola) || filled($c->inter_linha_digitavel);
                            $pagavel = $temCod && $temPixOuLinha && ! in_array($sit, ['EXPIRADO', 'CANCELADO', 'RECEBIDO'], true) && ($dias < 30 || $emitidoRecente);

                            return [
                                'id' => $c->id,
                                'descricao' => (string) ($c->descricao ?: 'Parcela #' . $c->id),
                                'projeto' => (string) ($c->projeto?->nome ?: $c->contratoVenda?->unidade?->projeto?->nome ?: '—'),
                                'documento' => (string) ($c->contratoVenda?->unidade?->identificacao ?: $c->numero_documento ?: '—'),
                                'vencimento' => $venc->format('d/m/Y'),
                                'dias_atraso' => $dias,
                                'valor_original' => $saldo,
                                'valor_atualizado' => $atualizado,
                                'inter_codigo' => (string) ($c->inter_codigo_solicitacao ?? ''),
                                'inter_situacao' => $sit !== '' ? $sit : 'SEM_BOLETO',
                                'inter_linha' => (string) ($c->inter_linha_digitavel ?? ''),
                                'inter_pix' => (string) ($c->inter_pix_copia_cola ?? ''),
                                'inter_emitido_em' => $c->inter_emitido_em ? Carbon::parse($c->inter_emitido_em)->format('d/m/Y H:i') : null,
                                'boleto_pagavel' => $pagavel,
                                'precisa_atualizado' => ! $pagavel || $dias >= 30,
                                'boleto_url' => $temCod ? route('boleto.pdf', $c->id) : null,
                            ];
                        });

                        return view('filament.modals.cobranca-parcelas', [
                            'cliente' => $record,
                            'parcelas' => $parcelas,
                        ]);
                    }),

                Action::make('registrar')
                    ->label('Registrar')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('gray')
                    ->slideOver()
                    ->modalWidth('2xl')
                    ->modalHeading(fn (Cliente $record): string => 'Histórico e Registro — ' . $record->nome)
                    ->modalSubmitActionLabel('Salvar Registro')
                    ->modalContent(function (Cliente $record): View {
                        $historico = CobrancaInteracao::with('user')
                            ->where('cliente_id', $record->id)
                            ->latest('id')
                            ->limit(20)
                            ->get();

                        return view('filament.modals.cobranca-historico', [
                            'historico' => $historico,
                        ]);
                    })
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('canal')
                                ->label('Canal')
                                ->options(CobrancaInteracao::CANAIS)
                                ->default('whatsapp')
                                ->required()
                                ->native(false),

                            Select::make('resultado')
                                ->label('Resultado')
                                ->options(CobrancaInteracao::RESULTADOS)
                                ->default('prometeu_pagar')
                                ->required()
                                ->live()
                                ->native(false),

                            DatePicker::make('data_promessa')
                                ->label('Data da Promessa')
                                ->displayFormat('d/m/Y')
                                ->required(fn ($get): bool => $get('resultado') === 'prometeu_pagar'),

                            TextInput::make('valor_prometido')
                                ->label('Valor Prometido (opcional)')
                                ->prefix('R$')
                                ->placeholder('1.250,00'),

                            Textarea::make('observacao')
                                ->label('Observação')
                                ->rows(3)
                                ->placeholder('Ex.: Cliente informou que quita na sexta após o pagamento...')
                                ->columnSpanFull(),
                        ]),
                    ])
                    ->action(function (Cliente $record, array $data): void {
                        $valorNum = null;
                        if (filled($data['valor_prometido'] ?? null)) {
                            $limpo = str_replace(['R$', ' ', '.'], '', (string) $data['valor_prometido']);
                            $limpo = str_replace(',', '.', $limpo);
                            if (is_numeric($limpo)) {
                                $valorNum = round((float) $limpo, 2);
                            }
                        }

                        CobrancaInteracao::create([
                            'cliente_id' => $record->id,
                            'user_id' => auth()->id(),
                            'canal' => $data['canal'],
                            'resultado' => $data['resultado'],
                            'data_promessa' => $data['data_promessa'] ?? null,
                            'valor_prometido' => $valorNum,
                            'observacao' => filled($data['observacao'] ?? null) ? trim((string) $data['observacao']) : null,
                        ]);

                        $this->dispatch('cobranca-atualizada');

                        Notification::make()
                            ->title('Registro de cobrança salvo')
                            ->success()
                            ->send();
                    }),

                VerDossieClienteAction::make(),
            ]);
    }

    public function gerarPixAtualizadoAction(): Action
    {
        return Action::make('gerarPixAtualizado')
            ->label('Gerar Pix / Boleto Atualizado')
            ->modalHeading('Gerar Pix / Boleto Atualizado no Banco Inter')
            ->modalWidth('xl')
            ->modalSubmitActionLabel('Gerar no Banco Inter')
            ->modalDescription(function (array $arguments): string {
                $conta = ContaReceber::with('cliente')->find($arguments['contaId'] ?? null);
                if (! $conta) {
                    return '';
                }
                $hoje = Carbon::today('America/Fortaleza');
                $venc = $conta->data_vencimento ? $conta->data_vencimento->copy()->startOfDay() : $hoje;
                $dias = (int) $venc->diffInDays($hoje);
                $saldo = round(max(0.0, (float) $conta->valor - (float) $conta->valor_recebido), 2);

                return sprintf(
                    '%s — %s • Venc. original: %s (%dd) • Principal: R$ %s (multa 2%% + juros 1%% a.m.)',
                    $conta->cliente?->nome ?? 'Cliente',
                    $conta->descricao ?: 'Parcela #' . $conta->id,
                    $venc->format('d/m/Y'),
                    $dias,
                    number_format($saldo, 2, ',', '.')
                );
            })
            ->fillForm(function (array $arguments): array {
                $conta = ContaReceber::findOrFail($arguments['contaId']);
                $novaData = Carbon::today('America/Fortaleza')->addDays(2)->toDateString();

                return [
                    'nova_data_vencimento' => $novaData,
                    'valor_atualizado' => number_format($conta->valorAtualizadoParaData($novaData, 2.0, 1.0), 2, ',', '.'),
                    'dias_agenda' => 3,
                ];
            })
            ->schema(function (array $arguments): array {
                $conta = ContaReceber::findOrFail($arguments['contaId']);
                $hojeStr = Carbon::today('America/Fortaleza')->toDateString();

                return [
                    Grid::make(2)->schema([
                        DatePicker::make('nova_data_vencimento')
                            ->label('Nova data de vencimento')
                            ->displayFormat('d/m/Y')
                            ->minDate($hojeStr)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, $set) use ($conta): void {
                                if (blank($state)) {
                                    return;
                                }
                                try {
                                    $val = $conta->valorAtualizadoParaData($state, 2.0, 1.0);
                                    $set('valor_atualizado', number_format($val, 2, ',', '.'));
                                } catch (\Throwable) {
                                }
                            }),

                        TextInput::make('valor_atualizado')
                            ->label('Valor atualizado (R$)')
                            ->prefix('R$')
                            ->required(),

                        TextInput::make('dias_agenda')
                            ->label('Dias válidos após novo vencimento')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(30)
                            ->default(3)
                            ->helperText('O valor e o vencimento originais da parcela permanecem preservados no ERP.')
                            ->columnSpanFull(),
                    ]),
                ];
            })
            ->action(function (array $arguments, array $data): void {
                $conta = ContaReceber::with('cliente')->findOrFail($arguments['contaId']);
                $valorLimpo = str_replace(['R$', ' ', '.'], '', (string) ($data['valor_atualizado'] ?? ''));
                $valorLimpo = str_replace(',', '.', $valorLimpo);

                if (! is_numeric($valorLimpo) || (float) $valorLimpo <= 0) {
                    Notification::make()->title('Informe um valor atualizado válido.')->danger()->send();
                    return;
                }

                $valorFloat = round((float) $valorLimpo, 2);
                $novaData = Carbon::parse($data['nova_data_vencimento'])->toDateString();
                $diasAgenda = (int) ($data['dias_agenda'] ?? 3);

                try {
                    app(InterBoletoService::class)->gerarCobrancaAtualizada($conta, $novaData, $valorFloat, $diasAgenda);
                    $conta->refresh();

                    if ($conta->cliente_id) {
                        CobrancaInteracao::create([
                            'cliente_id' => $conta->cliente_id,
                            'conta_receber_id' => $conta->id,
                            'user_id' => auth()->id(),
                            'canal' => 'sistema',
                            'resultado' => 'pix_atualizado_gerado',
                            'data_promessa' => $novaData,
                            'valor_prometido' => $valorFloat,
                            'observacao' => sprintf(
                                'Pix/Boleto atualizado gerado para %s: R$ %s (venc. %s).',
                                $conta->descricao,
                                number_format($valorFloat, 2, ',', '.'),
                                Carbon::parse($novaData)->format('d/m/Y')
                            ),
                        ]);
                    }

                    $this->dispatch('cobranca-atualizada');

                    Notification::make()
                        ->title('Pix/Boleto atualizado gerado no Inter')
                        ->body('O código já está disponível na lista de parcelas e pronto para envio pelo WhatsApp.')
                        ->success()
                        ->send();
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Erro ao gerar cobrança no Inter')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();
                }
            });
    }

    public function consultarInterParcela(int $contaId): void
    {
        $conta = ContaReceber::findOrFail($contaId);
        if (! $conta->inter_codigo_solicitacao) {
            Notification::make()->title('Parcela sem boleto/Pix emitido no Inter.')->warning()->send();
            return;
        }

        try {
            app(InterBoletoService::class)->consultar($conta);
            $conta->refresh();
            $this->dispatch('cobranca-atualizada');

            Notification::make()
                ->title('Situação atualizada: ' . ($conta->inter_situacao ?: $conta->status))
                ->body($conta->status === 'recebido' ? 'Pagamento confirmado e parcela baixada automaticamente.' : null)
                ->success()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Falha ao consultar Inter')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    private function parcelasAtrasoCliente(int $clienteId): Collection
    {
        $hojeStr = Carbon::today('America/Fortaleza')->toDateString();

        return ContaReceber::with(['projeto', 'contratoVenda.unidade.projeto'])
            ->where('cliente_id', $clienteId)
            ->whereIn('status', ['aberto', 'vencido', 'parcial'])
            ->whereDate('data_vencimento', '<', $hojeStr)
            ->orderBy('data_vencimento')
            ->orderBy('id')
            ->get();
    }

    /** @return array<int, array{label: string, display: string, digits: string}> */
    private function extrairTelefonesCliente(Cliente $cliente): array
    {
        $candidatos = [
            'WhatsApp Titular' => $cliente->whatsapp,
            'Telefone Titular' => $cliente->telefone,
            'Telefone Cônjuge' => $cliente->conjuge_telefone,
        ];

        $lista = [];
        $vistos = [];

        foreach ($candidatos as $label => $bruto) {
            $digits = $this->normalizarTelefoneBr((string) $bruto);
            if ($digits && ! isset($vistos[$digits])) {
                $vistos[$digits] = true;
                $lista[] = [
                    'label' => $label,
                    'display' => trim((string) $bruto),
                    'digits' => $digits,
                ];
            }
        }

        return $lista;
    }

    private function normalizarTelefoneBr(string $bruto): ?string
    {
        $d = preg_replace('/\D+/', '', $bruto);
        if ($d === '') {
            return null;
        }
        $d = ltrim($d, '0');
        if (in_array(strlen($d), [10, 11], true)) {
            $d = '55' . $d;
        }
        if (strlen($d) < 12 || strlen($d) > 13) {
            return null;
        }
        return $d;
    }

    private function montarMensagemWhatsApp(Cliente $cliente, Collection $parcelas, Carbon $hoje, int $maxDias): string
    {
        $primeiroNome = explode(' ', trim((string) $cliente->nome))[0] ?: 'cliente';
        $hojeStr = $hoje->toDateString();

        $linhasParcelas = [];
        $totalOrig = 0.0;
        $totalAtual = 0.0;
        $pixDisponivel = null;
        $linhaDisponivel = null;
        $menorPrazoRestante = null;

        foreach ($parcelas as $c) {
            $venc = $c->data_vencimento ? $c->data_vencimento->copy()->startOfDay() : $hoje;
            $dias = (int) $venc->diffInDays($hoje);
            $saldo = round(max(0.0, (float) $c->valor - (float) $c->valor_recebido), 2);
            $atualizado = $c->valorAtualizadoParaData($hojeStr, 2.0, 1.0);
            $totalOrig += $saldo;
            $totalAtual += $atualizado;

            $proj = $c->projeto?->nome ? " ({$c->projeto->nome})" : '';
            $linhasParcelas[] = sprintf(
                '• %s%s — venc. %s (%d dias) — R$ %s%s',
                $c->descricao ?: 'Parcela',
                $proj,
                $venc->format('d/m/Y'),
                $dias,
                number_format($saldo, 2, ',', '.'),
                $dias >= 30 ? ' | atualizado: R$ ' . number_format($atualizado, 2, ',', '.') : ''
            );

            $sit = strtoupper((string) ($c->inter_situacao ?? ''));
            $emitidoRecente = $c->inter_emitido_em && Carbon::parse($c->inter_emitido_em)->gte($hoje->copy()->subDays(5));
            $pagavel = filled($c->inter_codigo_solicitacao)
                && ! in_array($sit, ['EXPIRADO', 'CANCELADO', 'RECEBIDO'], true)
                && ($dias < 30 || $emitidoRecente);

            if ($pagavel) {
                if (! $pixDisponivel && filled($c->inter_pix_copia_cola)) {
                    $pixDisponivel = $c->inter_pix_copia_cola;
                }
                if (! $linhaDisponivel && filled($c->inter_linha_digitavel)) {
                    $linhaDisponivel = $c->inter_linha_digitavel;
                }
                if ($dias < 30) {
                    $restante = 30 - $dias;
                    $menorPrazoRestante = $menorPrazoRestante === null ? $restante : min($menorPrazoRestante, $restante);
                }
            }
        }

        $blocoLista = implode("\n", $linhasParcelas);
        $fmtOrig = 'R$ ' . number_format($totalOrig, 2, ',', '.');
        $fmtAtual = 'R$ ' . number_format($totalAtual, 2, ',', '.');

        if ($maxDias >= 30) {
            $msg = "Olá, {$primeiroNome}. Aqui é do setor financeiro da Equilibre Construções.\n\n"
                . "Consta(m) em aberto parcela(s) com mais de 30 dias de atraso, já expirada(s) para pagamento no boleto original e sujeita(s) a protesto/negativação:\n\n"
                . "{$blocoLista}\n\n"
                . "Total atualizado para quitação hoje (com multa e juros contratuais): {$fmtAtual}.";

            if ($pixDisponivel) {
                $msg .= "\n\nSegue o Pix Copia e Cola atualizado para regularização:\n{$pixDisponivel}";
            } else {
                $msg .= "\n\nPodemos gerar agora o Pix atualizado para regularização e evitar o encaminhamento a protesto. Qual a melhor data para pagamento?";
            }
        } elseif ($maxDias >= 16) {
            $avisoPrazo = $menorPrazoRestante !== null
                ? " O boleto ainda pode ser pago nos próximos {$menorPrazoRestante} dia(s) antes de expirar e ficar sujeito a protesto."
                : '';

            $msg = "Olá, {$primeiroNome}. Aqui é do setor financeiro da Equilibre Construções.\n\n"
                . "Identificamos pendência em aberto em seu contrato:{$avisoPrazo}\n\n"
                . "{$blocoLista}\n\n"
                . "Total principal: {$fmtOrig} (atualizado hoje: {$fmtAtual}).";

            if ($pixDisponivel) {
                $msg .= "\n\nPix Copia e Cola do boleto:\n{$pixDisponivel}";
            } elseif ($linhaDisponivel) {
                $msg .= "\n\nLinha digitável:\n{$linhaDisponivel}";
            }

            $msg .= "\n\nCaso já tenha efetuado o pagamento, por favor nos envie o comprovante.";
        } else {
            $msg = "Olá, {$primeiroNome}, tudo bem? Aqui é do financeiro da Equilibre Construções.\n\n"
                . "Passando para lembrar que a(s) parcela(s) abaixo consta(m) em aberto:\n\n"
                . "{$blocoLista}";

            if ($pixDisponivel) {
                $msg .= "\n\nSegue o Pix Copia e Cola para facilitar o pagamento:\n{$pixDisponivel}";
            } elseif ($linhaDisponivel) {
                $msg .= "\n\nLinha digitável:\n{$linhaDisponivel}";
            }

            $msg .= "\n\nSe já realizou o pagamento nos últimos dias, pode desconsiderar ou nos encaminhar o comprovante.";
        }

        return $msg;
    }
}