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
        'inter_conta_id','descricao','numero_documento','contrato_venda_id','cliente_id','plano_conta_id','conta_bancaria_id','projeto_id','valor','valor_recebido','data_vencimento','data_recebimento','status','conciliado_bancariamente','observacoes','inter_codigo_solicitacao','inter_situacao','inter_emitido_em','inter_nosso_numero','inter_linha_digitavel','inter_pix_copia_cola'];
    protected $casts = ['valor' => 'decimal:2', 'valor_recebido' => 'decimal:2', 'data_vencimento' => 'date', 'data_recebimento' => 'date', 'conciliado_bancariamente' => 'boolean'];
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
        static::saving(function (ContaReceber $conta) {
            if ($conta->status === 'aberto' && $conta->data_vencimento && $conta->data_vencimento->isPast()) $conta->status = 'vencido';
            if ($conta->status === 'vencido' && $conta->data_vencimento && ! $conta->data_vencimento->isPast()) $conta->status = 'aberto';
        });
    }
}
