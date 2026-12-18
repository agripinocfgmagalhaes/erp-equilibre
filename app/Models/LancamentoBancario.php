<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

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
        // 1. Outra ponta da transferencia conciliada
        if ($this->transferencia_grupo) {
            $par = static::with('contaBancaria')->where('transferencia_grupo', $this->transferencia_grupo)->where('id', '!=', $this->id)->first();
            if ($par) return ($this->tipo === 'saida' ? '→ ' : '← ') . trim($par->contaBancaria->nome ?? '?');
        }

        // 2. Conciliado com titulo: exibe exclusivamente o titular/fornecedor do ERP
        if ($this->origem === 'conta_receber' || ($this->origem === 'extrato_inter' && $this->conciliado && $this->tipo === 'entrada' && $this->origem_id)) {
            return ContaReceber::find($this->origem_id)?->cliente?->nome ?? '—';
        }

        if ($this->origem === 'conta_pagar' || ($this->origem === 'extrato_inter' && $this->conciliado && $this->tipo === 'saida' && $this->origem_id)) {
            return ContaPagar::find($this->origem_id)?->nome_contato ?? '—';
        }

        // 3. Nao conciliado: deixa em branco (—)
        return '—';
    }

    public function identificarContaReceberPorBoleto(): ?ContaReceber
    {
        if ($this->tipo !== 'entrada') return null;
        if (! preg_match('/RECEBIMENTO\s+TITULO.*?(\d+)\s*$/i', trim((string) $this->descricao), $m)) {
            return null;
        }
        $doc = ltrim($m[1], '0');
        if ($doc === '') return null;

        return ContaReceber::with('cliente')
            ->where('status', '!=', 'cancelado')
            ->whereRaw("TRIM(LEADING '0' FROM inter_nosso_numero) = ?", [$doc])
            ->first();
    }

    public function extrairNomeContraparte(): ?string
    {
        $desc = trim((string) $this->descricao);
        if ($desc === '') return null;

        if (preg_match('/^PIX\s+(?:RECEBIDO|ENVIADO)\s*-\s*Cp\s*:\s*\d+\s*-\s*(.+)$/iu', $desc, $m)) {
            return trim(preg_replace('/\s+/', ' ', $m[1]));
        }
        if (preg_match('/^PIX\s+(?:RECEBIDO|ENVIADO)\s+INTERNO\s*-\s*[\d\s]+([A-Za-zÀ-ÿ].+)$/iu', $desc, $m)) {
            return trim(preg_replace('/\s+/', ' ', $m[1]));
        }
        if (preg_match('/^(?:PAGAMENTO\s+DE\s+(?:TITULO|CONVENIO|BOLETO)|TED\s+(?:RECEBIDA|ENVIADA)|DOC\s+(?:RECEBIDO|ENVIADO)|TRANSFERENCIA)\s*-\s*(.+)$/iu', $desc, $m)) {
            $nome = trim(preg_replace('/\s+/', ' ', $m[1]));
            if (preg_match('/[A-Za-zÀ-ÿ]{3,}/u', $nome)) {
                return $nome;
            }
        }

        return null;
    }

    public function sugerirCliente(): ?Cliente
    {
        $boleto = $this->identificarContaReceberPorBoleto();
        if ($boleto?->cliente) return $boleto->cliente;

        $nome = $this->extrairNomeContraparte();
        if (! $nome || mb_strlen($nome) < 5) return null;

        $alvo = Str::ascii(mb_strtolower($nome));
        $matches = Cliente::select('id', 'nome', 'conjuge_nome')->get()->filter(function ($c) use ($alvo) {
            $titular = Str::ascii(mb_strtolower(trim((string) $c->nome)));
            if ($titular !== '' && ($titular === $alvo || str_starts_with($titular, $alvo) || str_starts_with($alvo, $titular))) {
                return true;
            }
            $conjuge = Str::ascii(mb_strtolower(trim((string) $c->conjuge_nome)));
            return $conjuge !== '' && ($conjuge === $alvo || str_starts_with($conjuge, $alvo) || str_starts_with($alvo, $conjuge));
        });

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function sugerirClienteId(): ?int
    {
        return $this->sugerirCliente()?->id;
    }

    public function sugerirContatoKey(): ?string
    {
        $nome = $this->extrairNomeContraparte();
        if (! $nome || mb_strlen($nome) < 4) return null;

        $alvo = Str::ascii(mb_strtolower($nome));
        $opcoes = Contato::optionsParaSelect();
        $matches = [];
        foreach ($opcoes as $key => $label) {
            $limpo = Str::ascii(mb_strtolower(trim(preg_replace('/\s*\([^)]+\)\s*$/', '', $label))));
            if ($limpo === $alvo || str_starts_with($limpo, $alvo) || str_starts_with($alvo, $limpo)) {
                $matches[] = $key;
            }
        }

        return count($matches) === 1 ? $matches[0] : null;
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
        $jaConciliadoNoExtrato = static::where('origem', 'extrato_inter')
            ->where('conciliado', true)
            ->where('tipo', $tipo)
            ->where('origem_id', $origemId)
            ->exists();

        static::where('origem', $origem)->where('origem_id', $origemId)->delete();

        if (! $jaConciliadoNoExtrato) {
            static::create(['conta_bancaria_id' => $contaBancariaId, 'tipo' => $tipo, 'descricao' => $descricao, 'valor' => $valor, 'data' => $data, 'origem' => $origem, 'origem_id' => $origemId]);
        }
    }

    public function resolverBoletoViaApiInter(): ?ContaReceber
    {
        if ($this->tipo !== 'entrada' || ! $this->inter_conta_id) return null;
        if (! preg_match('/RECEBIMENTO\s+TITULO.*?(\d+)\s*$/i', trim((string) $this->descricao), $m)) {
            return null;
        }
        $nossoNumero = ltrim($m[1], '0');
        if ($nossoNumero === '') return null;

        try {
            $svc = app(\App\Services\InterBoletoService::class)->usar((int) $this->inter_conta_id);
            $de = $this->data->copy()->subDays(90)->format('Y-m-d');
            $ate = $this->data->copy()->addDays(60)->format('Y-m-d');
            $lista = $svc->listar($de, $ate, 'RECEBIDO');

            foreach ($lista as $item) {
                $nnApi = ltrim((string) ($item['boleto']['nossoNumero'] ?? ''), '0');
                if ($nnApi !== $nossoNumero) continue;

                $seuNumero = trim((string) ($item['cobranca']['seuNumero'] ?? ''));
                $cpfPagador = preg_replace('/\D/', '', (string) ($item['cobranca']['pagador']['cpfCnpj'] ?? ''));
                $valorNominal = (float) ($item['cobranca']['valorNominal'] ?? 0);
                $vencimento = $item['cobranca']['dataVencimento'] ?? null;

                $conta = null;
                if ($seuNumero !== '' && ctype_digit($seuNumero)) {
                    $candidata = ContaReceber::with('cliente')->find((int) $seuNumero);
                    if ($candidata && $candidata->status !== 'cancelado' && abs((float) $candidata->valor - $valorNominal) <= 0.10) {
                        $conta = $candidata;
                    }
                }

                if (! $conta && $cpfPagador !== '' && $vencimento) {
                    $conta = ContaReceber::with('cliente')
                        ->where('status', '!=', 'cancelado')
                        ->whereBetween('valor', [$valorNominal - 0.10, $valorNominal + 0.10])
                        ->whereBetween('data_vencimento', [
                            \Carbon\Carbon::parse($vencimento)->subDays(5),
                            \Carbon\Carbon::parse($vencimento)->addDays(5),
                        ])
                        ->whereHas('cliente', function ($q) use ($cpfPagador) {
                            $q->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(cpf,\x27.\x27,\x27\x27),\x27-\x27,\x27\x27),\x27/\x27,\x27\x27),\x27 \x27,\x27\x27) = ?", [$cpfPagador])
                              ->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(conjuge_cpf,\x27.\x27,\x27\x27),\x27-\x27,\x27\x27),\x27/\x27,\x27\x27),\x27 \x27,\x27\x27) = ?", [$cpfPagador]);
                        })
                        ->first();
                }

                if ($conta) {
                    $conta->update([
                        'inter_conta_id' => $this->inter_conta_id,
                        'inter_codigo_solicitacao' => $item['cobranca']['codigoSolicitacao'] ?? $conta->inter_codigo_solicitacao,
                        'inter_nosso_numero' => $item['boleto']['nossoNumero'] ?? $conta->inter_nosso_numero,
                        'inter_situacao' => $item['cobranca']['situacao'] ?? 'RECEBIDO',
                    ]);
                    return $conta->fresh(['cliente']);
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Falha ao consultar boleto {$nossoNumero} na API Inter: " . $e->getMessage());
        }

        return null;
    }
}
