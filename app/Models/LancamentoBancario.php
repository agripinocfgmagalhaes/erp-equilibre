<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class LancamentoBancario extends Model
{
    use \Spatie\Activitylog\Traits\LogsActivity;
    protected static $recordEvents = ['updated'];

    public function getActivitylogOptions(): \Spatie\Activitylog\LogOptions
    {
        return \Spatie\Activitylog\LogOptions::defaults()->logOnly(['conta_bancaria_id', 'tipo', 'valor', 'data', 'conciliado', 'conciliado_em', 'conciliado_por', 'origem_id', 'transferencia_grupo', 'observacoes'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    protected $table = 'lancamentos_bancarios';
    protected $fillable = [
        'inter_conta_id','conta_bancaria_id','tipo','descricao','valor','data','origem','origem_id','transferencia_grupo','observacoes','conciliado','conciliado_em','conciliado_por','inter_transacao_id'];
    protected $casts = ['valor' => 'decimal:2', 'data' => 'date'];
    public function contaBancaria(): BelongsTo { return $this->belongsTo(ContaBancaria::class); }
    public function getTituloDescricaoAttribute(): string
    {
        if (! $this->conciliado || ! $this->origem_id) return '—';
        $t = $this->tipo === 'entrada' ? ContaReceber::find($this->origem_id) : ContaPagar::find($this->origem_id);
        return $t?->descricao ?? '—';
    }
    public function getContatoAttribute(): string
    {
        // outra ponta da transferencia
        if ($this->transferencia_grupo) {
            $par = static::with('contaBancaria')->where('transferencia_grupo', $this->transferencia_grupo)->where('id', '!=', $this->id)->first();
            if ($par) return ($this->tipo === 'saida' ? '→ ' : '← ') . trim($par->contaBancaria->nome ?? '?');
        }
        if ($this->origem === 'conta_receber' || ($this->origem === 'extrato_inter' && $this->conciliado && $this->tipo === 'entrada' && $this->origem_id)) {
            return ContaReceber::find($this->origem_id)?->cliente?->nome ?? '—';
        }
        if ($this->origem === 'conta_pagar' || ($this->origem === 'extrato_inter' && $this->conciliado && $this->tipo === 'saida' && $this->origem_id)) {
            return ContaPagar::find($this->origem_id)?->nome_contato ?? '—';
        }
        return '—';
    }
    public static function idsCobertos(string $tipo): array
    {
        $tabela = $tipo === 'entrada' ? 'contas_receber' : 'contas_pagar';
        $campo = $tipo === 'entrada' ? 'valor_recebido' : 'valor_pago';
        return \Illuminate\Support\Facades\DB::table('lancamentos_bancarios as l')
            ->join("{$tabela} as t", 't.id', '=', 'l.origem_id')
            ->where('l.origem', 'extrato_inter')->where('l.conciliado', true)->where('l.tipo', $tipo)
            ->groupBy('t.id', 't.valor', "t.{$campo}")
            ->havingRaw("SUM(l.valor) >= GREATEST(t.valor, COALESCE(t.{$campo}, 0)) - 0.01")
            ->pluck('t.id')->all();
    }

    public static function parearTransferenciasInternas(bool $gravar = false): array
    {
        $pend = static::with('contaBancaria')->where('origem', 'extrato_inter')->where('conciliado', false)
            ->where('descricao', 'like', '%INTERNO%')->whereNull('transferencia_grupo')->get();
        $saidas = $pend->where('tipo', 'saida');
        $entradas = $pend->where('tipo', 'entrada');
        $perto = fn ($x, $y) => (int) $x->conta_bancaria_id !== (int) $y->conta_bancaria_id
            && round((float) $x->valor, 2) === round((float) $y->valor, 2)
            && abs($x->data->diffInDays($y->data)) <= 1;
        $pares = []; $ambiguos = [];
        foreach ($saidas as $s) {
            $c = $entradas->filter(fn ($e) => $perto($s, $e));
            if ($c->count() !== 1) { if ($c->count() > 1) $ambiguos[] = $s->id; continue; }
            $e = $c->first();
            if ($saidas->filter(fn ($x) => $perto($x, $e))->count() !== 1) { $ambiguos[] = $s->id; continue; }
            $pares[] = [$s, $e];
        }
        if ($gravar) {
            foreach ($pares as [$s, $e]) {
                \Illuminate\Support\Facades\DB::transaction(function () use ($s, $e) {
                    $grupo = (string) \Illuminate\Support\Str::uuid();
                    foreach ([[$s, $e], [$e, $s]] as [$x, $y]) {
                        $x->update(['conciliado' => true, 'conciliado_em' => now(), 'conciliado_por' => null, 'origem_id' => null, 'transferencia_grupo' => $grupo,
                            'observacoes' => trim(($x->observacoes ? $x->observacoes . ' | ' : '') . 'Transferência ' . ($x->tipo === 'saida' ? 'para ' : 'de ') . ($y->contaBancaria->nome ?? '') . ' (automático)')]);
                    }
                });
            }
        }
        return ['pares' => $pares, 'ambiguos' => array_values(array_unique($ambiguos))];
    }

    public static function tituloCoberto(string $tipo, $titulo, ?int $ignorarId = null): bool
    {
        $soma = (float) static::where('origem', 'extrato_inter')->where('conciliado', true)->where('tipo', $tipo)
            ->where('origem_id', $titulo->id)
            ->when($ignorarId, fn ($q) => $q->where('id', '!=', $ignorarId))->sum('valor');
        $limite = max((float) $titulo->valor, (float) ($tipo === 'entrada' ? $titulo->valor_recebido : $titulo->valor_pago));
        return $soma > 0 && round($soma, 2) >= round($limite, 2) - 0.01;
    }

    public static function registrarTransferencia(int $contaOrigemId, int $contaDestinoId, float $valor, string $data, string $descricao = ''): void
    {
        $grupo = (string) \Illuminate\Support\Str::uuid();
        $desc = $descricao !== '' ? $descricao : 'Transferência entre contas';
        static::create(['conta_bancaria_id' => $contaOrigemId, 'tipo' => 'saida', 'descricao' => $desc, 'valor' => $valor, 'data' => $data, 'origem' => 'transferencia', 'transferencia_grupo' => $grupo]);
        static::create(['conta_bancaria_id' => $contaDestinoId, 'tipo' => 'entrada', 'descricao' => $desc, 'valor' => $valor, 'data' => $data, 'origem' => 'transferencia', 'transferencia_grupo' => $grupo]);
    }

    public static function registrarBaixa(string $origem, int $origemId, int $contaBancariaId, string $tipo, string $descricao, float $valor, string $data): void
    {
        static::where('origem', $origem)->where('origem_id', $origemId)->delete();
        static::create(['conta_bancaria_id' => $contaBancariaId, 'tipo' => $tipo, 'descricao' => $descricao, 'valor' => $valor, 'data' => $data, 'origem' => $origem, 'origem_id' => $origemId]);
    }
}
