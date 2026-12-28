<?php
namespace App\Models;
use App\Services\Financeiro\ContaReceberService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ContaReceber extends Model
{
    use \Spatie\Activitylog\Traits\LogsActivity;
    protected static $recordEvents = ['updated', 'deleted'];

    public function getActivitylogOptions(): \Spatie\Activitylog\LogOptions
    {
        return \Spatie\Activitylog\LogOptions::defaults()->logAll()->logExcept(['updated_at', 'created_at'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    use \App\Models\Concerns\HerdaContaDoProjeto;

    protected $table = 'contas_receber';
    protected $fillable = [
        'inter_conta_id','descricao','numero_documento','contrato_venda_id','cliente_id','plano_conta_id','conta_bancaria_id','projeto_id','valor','valor_recebido','data_vencimento','data_recebimento','status','conciliado_bancariamente','emitir_boleto_automatico','observacoes','inter_codigo_solicitacao','inter_situacao','inter_emitido_em','inter_nosso_numero','inter_linha_digitavel','inter_pix_copia_cola','inter_txid'];
    protected $casts = ['valor' => 'decimal:2', 'valor_recebido' => 'decimal:2', 'data_vencimento' => 'date', 'data_recebimento' => 'date', 'conciliado_bancariamente' => 'boolean', 'emitir_boleto_automatico' => 'boolean'];
    public function contratoVenda(): BelongsTo { return $this->belongsTo(ContratoVenda::class); }
    public function cliente(): BelongsTo { return $this->belongsTo(Cliente::class); }
    public function planoConta(): BelongsTo { return $this->belongsTo(PlanoConta::class); }
    public function contaBancaria(): BelongsTo { return $this->belongsTo(ContaBancaria::class); }
    public function projeto(): BelongsTo { return $this->belongsTo(Projeto::class); }
    public function darBaixa(float $valorRecebido, ?string $dataRecebimento = null, ?int $contaBancariaId = null): void
    {
        app(ContaReceberService::class)->darBaixa($this, $valorRecebido, $dataRecebimento, $contaBancariaId);
    }
    protected static function booted(): void
    {
        if (\Illuminate\Support\Facades\Cache::add('sync_contas_receber_vencidas_' . now()->toDateString(), true, now()->endOfDay())) {
            \Illuminate\Support\Facades\DB::table('contas_receber')
                ->where('status', 'aberto')
                ->whereDate('data_vencimento', '<', now()->toDateString())
                ->update(['status' => 'vencido', 'updated_at' => now()]);
        }

        static::saving(function (ContaReceber $conta) {
            if ($conta->status === 'cancelado') {
                return;
            }

            $quitado = (float) $conta->valor > 0 && (float) $conta->valor_recebido >= ((float) $conta->valor - 1.00);
            if ($quitado) {
                $conta->status = 'recebido';
            } elseif ((float) $conta->valor_recebido > 0 && $conta->status !== 'parcial') {
                $conta->status = 'parcial';
            } elseif ($conta->status === 'aberto' && $conta->data_vencimento && $conta->data_vencimento->isPast()) {
                $conta->status = 'vencido';
            } elseif ($conta->status === 'vencido' && $conta->data_vencimento && ! $conta->data_vencimento->isPast()) {
                $conta->status = 'aberto';
            }

            if (in_array($conta->status, ['recebido', 'parcial'], true) && empty($conta->conta_bancaria_id)) {
                throw new \InvalidArgumentException('Conta bancária é obrigatória para títulos recebidos ou parciais.');
            }
        });
    }

    public function valorAtualizadoParaData($dataPagamento, float $multaPct = 2.0, float $jurosMensalPct = 1.0): float
    {
        $saldo = round((float) $this->valor - (float) $this->valor_recebido, 2);
        if ($saldo <= 0 || ! $this->data_vencimento) {
            return max(0.0, $saldo);
        }
        $dtPag = \Carbon\Carbon::parse($dataPagamento)->startOfDay();
        $dtVenc = $this->data_vencimento->copy()->startOfDay();
        if ($dtPag->lte($dtVenc)) {
            return $saldo;
        }
        $dias = $dtVenc->diffInDays($dtPag);
        $multa = $saldo * ($multaPct / 100);
        $juros = $saldo * (($jurosMensalPct / 100) / 30) * $dias;
        return round($saldo + $multa + $juros, 2);
    }
}
