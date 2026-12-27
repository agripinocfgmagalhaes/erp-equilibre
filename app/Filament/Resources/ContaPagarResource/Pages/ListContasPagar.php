<?php

namespace App\Filament\Resources\ContaPagarResource\Pages;

use App\Filament\Resources\ContaPagarResource;
use App\Models\ContaBancaria;
use App\Models\ContaPagar;
use App\Models\Contato;
use App\Models\FasePadrao;
use App\Models\PlanoConta;
use App\Models\Projeto;
use App\Services\InterPixPagamentoService;
use Asmit\ResizedColumn\HasResizableColumn;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Hydrat\TableLayoutToggle\Concerns\HasToggleableTable;
use Illuminate\Support\Facades\DB;

class ListContasPagar extends ListRecords
{
    use HasToggleableTable, HasResizableColumn;

    protected static string $resource = ContaPagarResource::class;
    protected Width|string|null $maxContentWidth = 'full';

    public function getTabs(): array
    {
        $pendentes = ['aberto', 'vencido'];

        return [
            'todos' => Tab::make('Todos'),
            'em_aberto' => Tab::make('Em aberto')->icon('heroicon-o-clock')
                ->modifyQueryUsing(fn ($query) => $query->whereIn('status', $pendentes))
                ->badge(fn () => ContaPagar::whereIn('status', $pendentes)->count()),
            'vencidos' => Tab::make('Vencidos')->icon('heroicon-o-exclamation-triangle')
                ->modifyQueryUsing(fn ($query) => $query->whereIn('status', $pendentes)->whereDate('data_vencimento', '<', today()))
                ->badge(fn () => ContaPagar::whereIn('status', $pendentes)->whereDate('data_vencimento', '<', today())->count())
                ->badgeColor('danger'),
            'pagos' => Tab::make('Pagos')->icon('heroicon-o-check-circle')
                ->modifyQueryUsing(fn ($query) => $query->where('status', 'pago')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->slideOver()
                ->modalWidth('4xl')
                ->label('+ Novo Título')
                ->using(function (array $data, string $model): ContaPagar {
                    $qtd = max(1, (int) ($data['qtd_parcelas'] ?? 1));
                    $intervalo = max(1, (int) ($data['intervalo_dias'] ?? 30));
                    unset($data['qtd_parcelas'], $data['intervalo_dias']);

                    if ($qtd === 1) {
                        return $model::create($data);
                    }

                    return DB::transaction(function () use ($data, $model, $qtd, $intervalo) {
                        $valorTotal = (float) $data['valor'];
                        $valorParcela = round($valorTotal / $qtd, 2);
                        $vencBase = Carbon::parse($data['data_vencimento']);
                        $docBase = trim((string) ($data['numero_documento'] ?? ''));
                        $descBase = trim((string) ($data['descricao'] ?? ''));
                        $primeiro = null;

                        for ($i = 1; $i <= $qtd; $i++) {
                            $valor = ($i === $qtd)
                                ? round($valorTotal - ($valorParcela * ($qtd - 1)), 2)
                                : $valorParcela;

                            $registro = $model::create(array_merge($data, [
                                'descricao' => "{$descBase} ({$i}/{$qtd})",
                                'numero_documento' => $docBase ? "{$docBase} - {$i}/{$qtd}" : null,
                                'valor' => $valor,
                                'data_vencimento' => $vencBase->copy()->addDays($intervalo * ($i - 1))->toDateString(),
                            ]));

                            $primeiro ??= $registro;
                        }

                        return $primeiro;
                    });
                }),

            Action::make('lancarParcelado')->label('Lançar Parcelado')->icon('heroicon-o-rectangle-stack')->color('success')
                ->modalWidth('3xl')
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('descricao')->label('Descrição')->required()->maxLength(180)->columnSpanFull(),
                        TextInput::make('numero_documento')->label('Nº Documento')->maxLength(40),
                        Select::make('contato_key')->label('Contato')->options(fn () => Contato::optionsParaSelect())->searchable()->native(false)->nullable(),
                        Select::make('plano_conta_id')->label('Plano de Conta')->options(fn () => PlanoConta::where('tipo', 'despesa')->where('ativo', true)->pluck('nome', 'id'))->searchable()->native(false)->nullable(),
                        Select::make('conta_bancaria_id')->label('Conta Bancária')->options(fn () => ContaBancaria::where('ativo', true)->pluck('nome', 'id'))->searchable()->native(false)->nullable(),
                        Select::make('projeto_id')->label('Empreendimento')->options(fn () => Projeto::pluck('nome', 'id'))->searchable()->native(false)->nullable(),
                        Select::make('fase_padrao_id')->label('Tipo')->options(fn () => FasePadrao::orderBy('ordem')->pluck('nome', 'id'))->searchable()->native(false)->nullable(),
                        TextInput::make('valor')->label('Valor da parcela')->numeric()->prefix('R$')->step(0.01)->minValue(0.01)->required(),
                        TextInput::make('parcelas')->label('Qtd. de parcelas')->numeric()->minValue(1)->maxValue(360)->default(12)->required(),
                        DatePicker::make('primeiro_vencimento')->label('1º vencimento')->displayFormat('d/m/Y')->required()->columnSpanFull(),
                    ]),
                ])
                ->action(function (array $d) {
                    $n = (int) $d['parcelas'];
                    $base = Carbon::parse($d['primeiro_vencimento']);
                    $contatoTipo = null;
                    $contatoId = null;

                    if (! empty($d['contato_key']) && str_contains($d['contato_key'], '|')) {
                        [$contatoTipo, $id] = explode('|', $d['contato_key'], 2);
                        $contatoId = (int) $id;
                    }

                    DB::transaction(function () use ($d, $n, $base, $contatoTipo, $contatoId) {
                        for ($i = 0; $i < $n; $i++) {
                            $seq = ($i + 1) . '/' . $n;
                            ContaPagar::create([
                                'descricao' => $d['descricao'] . ' (' . $seq . ')',
                                'numero_documento' => ! empty($d['numero_documento']) ? $d['numero_documento'] . '-' . $seq : null,
                                'contato_tipo' => $contatoTipo,
                                'contato_id' => $contatoId,
                                'plano_conta_id' => $d['plano_conta_id'] ?? null,
                                'conta_bancaria_id' => $d['conta_bancaria_id'] ?? null,
                                'projeto_id' => $d['projeto_id'] ?? null,
                                'fase_padrao_id' => $d['fase_padrao_id'] ?? null,
                                'valor' => $d['valor'],
                                'valor_pago' => 0,
                                'juros_multa' => 0,
                                'data_vencimento' => $base->copy()->addMonthsNoOverflow($i)->toDateString(),
                                'status' => 'aberto',
                            ]);
                        }
                    });

                    Notification::make()->title($n . ' parcela(s) lançada(s)')->success()->send();
                }),

            Action::make('atualizarPix')
                ->label('Atualizar Pix')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(function () {
                    $pendentes = ContaPagar::whereNotNull('inter_pix_e2e_id')
                        ->whereNotIn('status', ['pago', 'cancelado'])
                        ->where(function ($q) {
                            $q->whereNull('inter_pix_status')
                              ->orWhereNotIn('inter_pix_status', InterPixPagamentoService::STATUS_TERMINAIS);
                        })
                        ->get();

                    if ($pendentes->isEmpty()) {
                        Notification::make()
                            ->title('Nenhum Pix pendente para verificar')
                            ->info()
                            ->send();
                        return;
                    }

                    try {
                        $service = app(InterPixPagamentoService::class);
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()
                            ->title('Falha ao conectar com o Inter')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                        return;
                    }

                    $ok = 0;
                    $baixados = 0;
                    $erros = [];

                    foreach ($pendentes as $conta) {
                        try {
                            $statusAntes = $conta->status;
                            $service->consultar($conta);
                            $ok++;
                            if ($statusAntes !== 'pago' && $conta->fresh()?->status === 'pago') {
                                $baixados++;
                            }
                        } catch (\Throwable $e) {
                            report($e);
                            $erros[] = '#' . $conta->id . ': ' . mb_substr($e->getMessage(), 0, 120);
                        }
                    }

                    $titulo = "Pix: {$ok} verificado(s), {$baixados} baixado(s)" . ($erros ? ', ' . count($erros) . ' erro(s)' : '');
                    $n = Notification::make()->title($titulo);

                    if ($erros) {
                        $n->body(implode("\n", array_slice($erros, 0, 5)));
                        $ok === 0 ? $n->danger() : $n->warning();
                    } else {
                        $n->success();
                    }

                    $n->send();
                }),
        ];
    }
}