<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Log;
use App\Services\InterBoletoService;
class ContratoVenda extends Model
{
    use \Spatie\Activitylog\Traits\LogsActivity;
    protected static $recordEvents = ['created', 'updated', 'deleted'];

    public function getActivitylogOptions(): \Spatie\Activitylog\LogOptions
    {
        return \Spatie\Activitylog\LogOptions::defaults()->logAll()->logExcept(['updated_at', 'created_at'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    protected $table = 'contratos_venda';
    protected $fillable = ['numero','unidade_id','cliente_id','corretor_id','status','valor_venda','valor_entrada','valor_sinal','valor_parcelamento','valor_fgts','valor_financiamento','valor_subsidio','qtd_parcelas','taxa_juros','valor_parcela','percentual_comissao','valor_comissao','data_contrato','data_primeira_parcela','data_entrega_prevista','observacoes'];
    protected $casts = ['valor_venda' => 'decimal:2', 'valor_entrada' => 'decimal:2', 'valor_sinal' => 'decimal:2', 'valor_parcelamento' => 'decimal:2', 'valor_fgts' => 'decimal:2', 'valor_financiamento' => 'decimal:2', 'valor_subsidio' => 'decimal:2', 'taxa_juros' => 'decimal:3', 'valor_parcela' => 'decimal:2', 'percentual_comissao' => 'decimal:2', 'valor_comissao' => 'decimal:2', 'data_contrato' => 'date', 'data_primeira_parcela' => 'date', 'data_entrega_prevista' => 'date'];
    public function unidade(): BelongsTo { return $this->belongsTo(Unidade::class); }
    public function cliente(): BelongsTo { return $this->belongsTo(Cliente::class); }
    public function corretor(): BelongsTo { return $this->belongsTo(Corretor::class); }
    public function contasReceber(): HasMany { return $this->hasMany(ContaReceber::class); }

    public function assinafyEnvios(): HasMany
    {
        return $this->hasMany(AssinafyEnvio::class, 'contrato_venda_id');
    }

    public function documentoAssinafy(string $tipo): ?AssinafyDocumento
    {
        $envio = $this->assinafyEnvios()->with('documentos')->latest('id')->first();
        if (! $envio) {
            return null;
        }

        return $envio->documentos
            ->where('tipo', $tipo)
            ->first(fn (AssinafyDocumento $d) => filled($d->pdf_assinado_path) || filled($d->pdf_original_path));
    }

    public function linkDocumentoAssinafy(string $tipo): ?string
    {
        $doc = $this->documentoAssinafy($tipo);
        if (! $doc) {
            return null;
        }

        $versao = filled($doc->pdf_assinado_path) ? 'assinado' : 'original';

        return url("/assinafy/documentos/{$doc->id}/download/{$versao}");
    }
    public function getValorRepasseAttribute(): float { return (float) $this->valor_fgts + (float) $this->valor_financiamento + (float) $this->valor_subsidio; }
    public static function gerarNumero(?string $identificacaoUnidade = null): string
    {
        $ano = now()->year;
        $apto = $identificacaoUnidade ? preg_replace('/[^A-Za-z0-9]/', '', $identificacaoUnidade) : 'SN';
        return sprintf('CV-%s-%d-%04d', $apto, $ano, Sequencia::proximo('CV', $ano));
    }
    protected static function booted(): void
    {
        static::creating(function (ContratoVenda $c) {
            if (($c->status ?? 'ativo') === 'ativo'
                && static::where('unidade_id', $c->unidade_id)->where('status', 'ativo')->exists()) {
                $ident = Unidade::find($c->unidade_id)?->identificacao;
                throw new \InvalidArgumentException("A unidade {$ident} já possui contrato ativo. Distrate/cancele o anterior antes de criar outro.");
            }
            if (empty($c->numero)) {
                $identificacao = $c->unidade_id ? Unidade::find($c->unidade_id)?->identificacao : null;
                $c->numero = static::gerarNumero($identificacao);
            }
            $c->percentual_comissao = 4.5; $c->valor_comissao = round((float) $c->valor_venda * 4.5 / 100, 2);
        });
        static::updating(function (ContratoVenda $c) { if ($c->isDirty('valor_venda')) { $c->percentual_comissao = 4.5; $c->valor_comissao = round((float) $c->valor_venda * 4.5 / 100, 2); } });
        static::created(function (ContratoVenda $c) { $c->unidade->update(['status' => 'vendido']); });
        static::updated(function (ContratoVenda $c) {
            if ($c->wasChanged('status') && in_array($c->status, ['distratado', 'cancelado'], true)) {
                if ($c->unidade && ! static::where('unidade_id', $c->unidade_id)->where('status', 'ativo')->where('id', '!=', $c->id)->exists()) {
                    $c->unidade->update(['status' => 'disponivel']);
                }
                $c->cancelarTitulosAbertos();
                $c->reclassificarTitulosPagosDistrato();
            }
        });
    }

    public function baloes(): HasMany
    {
        return $this->hasMany(Balao::class)->orderBy('ordem');
    }

    public function cancelarTitulosAbertos(): int
    {
        $cancelados = 0;

        foreach ($this->contasReceber()->whereIn('status', ['aberto', 'vencido', 'parcial'])->get() as $conta) {
            if ($conta->inter_codigo_solicitacao && ! in_array($conta->inter_situacao, ['RECEBIDO', 'CANCELADO', 'EXPIRADO'], true)) {
                try {
                    app(InterBoletoService::class)->cancelar($conta);
                } catch (\Throwable $e) {
                    Log::warning("Falha ao cancelar boleto no Inter (CR {$conta->id}): {$e->getMessage()}");
                }
            }

            if ((float) $conta->valor_recebido > 0) {
                $valorOriginal = number_format((float) $conta->valor, 2, ',', '.');
                $obs = trim(($conta->observacoes ? $conta->observacoes . ' | ' : '') . "Saldo em aberto cancelado por distrato em " . now()->format('d/m/Y') . " (valor original R$ {$valorOriginal})");
                $conta->update([
                    'valor' => round((float) $conta->valor_recebido, 2),
                    'status' => 'recebido',
                    'observacoes' => $obs,
                ]);
                continue;
            }

            $conta->update(['status' => 'cancelado']);
            $cancelados++;
        }

        return $cancelados;
    }

    public function reclassificarTitulosPagosDistrato(): int
    {
        $planoOutrasReceitasId = PlanoConta::where('tipo', 'receita')
            ->where('ativo', true)
            ->where(function ($q) {
                $q->where('codigo', '1.03')
                  ->orWhere('nome', 'like', '%Outras Receitas%');
            })
            ->orderByRaw("CASE WHEN codigo = '1.03' THEN 0 ELSE 1 END")
            ->value('id');

        $reclassificados = 0;

        foreach ($this->contasReceber()->with('planoConta')->where('status', 'recebido')->get() as $conta) {
            $precisaPlano = $planoOutrasReceitasId && (int) $conta->plano_conta_id !== (int) $planoOutrasReceitasId;
            $precisaDoc = $conta->numero_documento !== null && trim((string) $conta->numero_documento) !== '';

            if (! $precisaPlano && ! $precisaDoc) {
                continue;
            }

            $docAnt = $conta->numero_documento ?: '-';
            $planoAnt = $conta->planoConta?->nome ?: '-';
            $obsAtual = (string) ($conta->observacoes ?? '');
            $nota = sprintf('[%s] Reclassificado por distrato (%s | Doc anterior: %s | Plano anterior: %s)', now()->format('d/m/Y'), $this->numero, $docAnt, $planoAnt);

            $updates = [
                'numero_documento' => null,
            ];
            if ($planoOutrasReceitasId) {
                $updates['plano_conta_id'] = $planoOutrasReceitasId;
            }
            if (! str_contains($obsAtual, 'Reclassificado por distrato')) {
                $updates['observacoes'] = trim(($obsAtual !== '' ? $obsAtual . ' | ' : '') . $nota);
            }

            $conta->update($updates);
            $reclassificados++;
        }

        return $reclassificados;
    }
}
