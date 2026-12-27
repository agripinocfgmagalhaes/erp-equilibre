<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssinafyEnvio extends Model
{
    protected $table = 'assinafy_envios';

    protected $fillable = [
        'contrato_venda_id',
        'empreendimento',
        'unidade',
        'cliente_nome',
        'cliente_cpf',
        'cliente_email',
        'cliente_whatsapp',
        'conjuge_nome',
        'conjuge_email',
        'modo_envio',
        'assinafy_envelope_id',
        'status',
        'signatarios_json',
        'linha_planilha',
        'enviado_em',
        'ultimo_evento_em',
        'ultimo_evento_tipo',
        'assinado_em',
        'observacoes',
    ];

    protected $casts = [
        'signatarios_json' => 'array',
        'enviado_em' => 'datetime',
        'ultimo_evento_em' => 'datetime',
        'assinado_em' => 'datetime',
    ];

    public function contratoVenda(): BelongsTo
    {
        return $this->belongsTo(ContratoVenda::class, 'contrato_venda_id');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(AssinafyDocumento::class, 'assinafy_envio_id');
    }

    public function documentoPorTipo(string $tipo): ?AssinafyDocumento
    {
        if ($this->relationLoaded('documentos')) {
            return $this->documentos->firstWhere('tipo',$tipo);
        }

        return $this->documentos()->where('tipo',$tipo)->first();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'rascunho' => 'Rascunho',
            'enviado' => 'Aguard. Cliente',
            'visualizado' => 'Visualizado',
            'parcial' => 'Parcial',
            'aguardando_construtora' => 'Aguard. Construtora',
            'assinado' => 'Assinado (Completo)',
            'recusado' => 'Recusado',
            'cancelado' => 'Cancelado',
            'erro' => 'Erro no Envio',
            default => ucfirst((string) $this->status),
        };
    }

    public function diasParado(): ?int
    {
        if (in_array($this->status, ['assinado', 'cancelado', 'rascunho'], true)) {
            return null;
        }

        $base = $this->enviado_em ?? $this->created_at;

        return $base ? (int) $base->diffInDays(now()) : null;
    }

    public function linksAssinaturaPendentesPorSignatario(): array
    {
        $docs = $this->relationLoaded('documentos') ? $this->documentos : $this->documentos()->get();
        $emailConstrutora = mb_strtolower(trim((string) config('assinafy.representante.email', '')));

        $signatariosBase = [];
        foreach (($this->signatarios_json ?? []) as $sig) {
            $email = mb_strtolower(trim((string) ($sig['email'] ?? '')));
            if ($email === '') {
                continue;
            }
            $papel = mb_strtolower(trim((string) ($sig['papel'] ?? '')));
            $ehConstrutora = ($papel === 'construtora') || ($emailConstrutora !== '' && $email === $emailConstrutora);

            $signatariosBase[$email] = [
                'nome' => trim((string) ($sig['nome'] ?? '')) ?: $email,
                'email' => $email,
                'eh_construtora' => $ehConstrutora,
                'assinado_geral' => ! empty($sig['assinado_em']),
            ];
        }

        if (empty($signatariosBase)) {
            $emailCli = mb_strtolower(trim((string) $this->cliente_email));
            if ($emailCli !== '') {
                $signatariosBase[$emailCli] = [
                    'nome' => trim((string) $this->cliente_nome) ?: 'Cliente',
                    'email' => $emailCli,
                    'eh_construtora' => false,
                    'assinado_geral' => false,
                ];
            }
            $emailConj = mb_strtolower(trim((string) $this->conjuge_email));
            if ($emailConj !== '' && ! isset($signatariosBase[$emailConj])) {
                $signatariosBase[$emailConj] = [
                    'nome' => trim((string) $this->conjuge_nome) ?: 'Cônjuge',
                    'email' => $emailConj,
                    'eh_construtora' => false,
                    'assinado_geral' => false,
                ];
            }
        }

        $pendentesPorEmail = [];

        foreach ($docs as $doc) {
            if (! $doc->assinafy_document_id) {
                continue;
            }
            if (in_array($doc->status, ['assinado', 'cancelado', 'recusado'], true)) {
                continue;
            }

            $payload = is_array($doc->ultimo_payload_json) ? $doc->ultimo_payload_json : [];
            $apiSigners = is_array($doc->signatarios_status_json) && count($doc->signatarios_status_json) > 0
                ? $doc->signatarios_status_json
                : ($payload['assignment']['signers'] ?? $payload['signers'] ?? []);

            $assinadosNoDoc = [];
            if (is_array($apiSigners)) {
                foreach ($apiSigners as $as) {
                    if (! is_array($as)) {
                        continue;
                    }
                    $emailAs = mb_strtolower(trim((string) ($as['email'] ?? $as['signer']['email'] ?? '')));
                    if ($emailAs === '') {
                        continue;
                    }
                    $stSig = mb_strtolower((string) ($as['status'] ?? $as['assignment_status'] ?? ''));
                    $jaAssinou = ! empty($as['completed'])
                        || ! empty($as['signed_at'])
                        || in_array($stSig, ['signed', 'completed', 'done'], true);

                    if ($jaAssinou) {
                        $assinadosNoDoc[$emailAs] = true;
                    }
                }
            }

            $signingUrls = $payload['assignment']['signing_urls'] ?? [];

            foreach ($signatariosBase as $email => $info) {
                if (isset($assinadosNoDoc[$email])) {
                    continue;
                }
                if (empty($assinadosNoDoc) && $info['assinado_geral']) {
                    continue;
                }
                if (! $info['eh_construtora'] && $doc->status === 'assinado_cliente') {
                    continue;
                }

                $url = null;
                foreach ($signingUrls as $su) {
                    $u = (string) ($su['url'] ?? '');
                    if ($u !== '' && str_contains(mb_strtolower(urldecode($u)), $email)) {
                        $url = $u;
                        break;
                    }
                }

                if (! $url) {
                    $url = "https://app.assinafy.com.br/sign/{$doc->assinafy_document_id}?email=" . rawurlencode($email);
                }

                if (! isset($pendentesPorEmail[$email])) {
                    $pendentesPorEmail[$email] = [
                        'nome' => $info['nome'],
                        'email' => $email,
                        'eh_construtora' => $info['eh_construtora'],
                        'links' => [],
                    ];
                }

                $pendentesPorEmail[$email]['links'][] = [
                    'label' => $doc->tipoLabel(),
                    'url' => $url,
                ];
            }
        }

        return array_values($pendentesPorEmail);
    }

    public function linksAssinaturaPendentes(): array
    {
        $todos = $this->linksAssinaturaPendentesPorSignatario();
        $compradores = array_values(array_filter($todos, fn (array $s) => ! $s['eh_construtora']));
        $alvo = count($compradores) > 0 ? $compradores : $todos;

        $links = [];
        foreach ($alvo as $sig) {
            foreach ($sig['links'] as $l) {
                $links[] = $l;
            }
        }

        return $links;
    }

    public function mensagemWhatsappCobranca(): string
    {
        $todos = $this->linksAssinaturaPendentesPorSignatario();
        $compradores = array_values(array_filter($todos, fn (array $s) => ! $s['eh_construtora']));
        $construtora = array_values(array_filter($todos, fn (array $s) => $s['eh_construtora']));

        // Caso 1: apenas 1 comprador pendente
        if (count($compradores) === 1) {
            $sig = $compradores[0];
            $primeiroNome = explode(' ', trim($sig['nome']))[0] ?: 'Cliente';
            $listaLinks = collect($sig['links'])
                ->map(fn (array $l) => "• {$l['label']}: {$l['url']}")
                ->implode("\n");

            return "Olá {$primeiroNome}! Segue o link para assinatura eletrônica da unidade {$this->unidade} ({$this->empreendimento}):\n\n{$listaLinks}\n\nAo abrir, basta informar o código de validação enviado para o seu e-mail ({$sig['email']}). Qualquer dúvida, pode falar por aqui!";
        }

        // Caso 2: 2 ou mais compradores pendentes (ex: titular + cônjuge)
        if (count($compradores) > 1) {
            $blocos = collect($compradores)->map(function (array $sig) {
                $listaLinks = collect($sig['links'])
                    ->map(fn (array $l) => "• {$l['label']}: {$l['url']}")
                    ->implode("\n");

                return "*{$sig['nome']}* (código no e-mail {$sig['email']}):\n{$listaLinks}";
            })->implode("\n\n");

            return "Olá! Seguem os links individuais para assinatura eletrônica da unidade {$this->unidade} ({$this->empreendimento}):\n\n{$blocos}\n\nCada signatário deve abrir o seu próprio link e informar o código de validação enviado para o respectivo e-mail. Qualquer dúvida, pode falar por aqui!";
        }

        // Caso 3: compradores já assinaram, falta apenas a construtora
        if (count($construtora) > 0) {
            $sig = $construtora[0];
            $primeiroNome = explode(' ', trim($sig['nome']))[0] ?: 'Representante';
            $listaLinks = collect($sig['links'])
                ->map(fn (array $l) => "• {$l['label']}: {$l['url']}")
                ->implode("\n");

            return "Olá {$primeiroNome}! O cliente já assinou os documentos da unidade {$this->unidade} ({$this->empreendimento}). Seguem os links para assinatura da construtora:\n\n{$listaLinks}\n\nCódigo de validação no e-mail {$sig['email']}.";
        }

        // Fallback sem links pendentes
        $primeiroNome = explode(' ', trim((string) $this->cliente_nome))[0] ?: 'Cliente';

        return "Olá {$primeiroNome}! Passando para confirmar se você recebeu o link para assinatura eletrônica da unidade {$this->unidade} ({$this->empreendimento}). Qualquer dúvida na assinatura ou no código de validação, pode falar por aqui!";
    }

    public function telefoneSignatario(string $email, string $papel = ''): ?string
    {
        $emailNorm = mb_strtolower(trim($email));
        $papelNorm = mb_strtolower(trim($papel));
        $emailConstrutora = mb_strtolower(trim((string) config('assinafy.representante.email', '')));
        $emailConjuge = mb_strtolower(trim((string) $this->conjuge_email));

        $raw = null;

        if ($papelNorm === 'construtora' || ($emailConstrutora !== '' && $emailNorm === $emailConstrutora)) {
            $raw = (string) config('assinafy.representante.whatsapp', '');
        } else {
            $cliente = null;
            if ($this->contrato_venda_id) {
                $contrato = $this->relationLoaded('contratoVenda') ? $this->contratoVenda : $this->contratoVenda()->with('cliente')->first();
                $cliente = $contrato?->cliente;
            }
            if (! $cliente && filled($this->cliente_cpf)) {
                $cpfLimpo = preg_replace('/\D/', '', (string) $this->cliente_cpf);
                $cliente = \App\Models\Cliente::where('cpf', $this->cliente_cpf)
                    ->orWhereRaw("REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), '/', '') = ?", [$cpfLimpo])
                    ->first();
            }

            $ehConjuge = in_array($papelNorm, ['conjuge', 'cônjuge'], true)
                || ($emailConjuge !== '' && $emailNorm === $emailConjuge)
                || ($cliente && filled($cliente->conjuge_email) && mb_strtolower(trim((string) $cliente->conjuge_email)) === $emailNorm);

            if ($ehConjuge) {
                $raw = (string) ($cliente?->conjuge_telefone ?? '');
            } else {
                $raw = (string) ($this->cliente_whatsapp ?: ($cliente?->whatsapp ?: ($cliente?->telefone ?? '')));
            }
        }

        $fone = preg_replace('/\D/', '', (string) $raw);
        if ($fone === '') {
            return null;
        }
        if (strlen($fone) === 10 || strlen($fone) === 11) {
            $fone = '55' . $fone;
        }

        return $fone;
    }

    public function mensagemWhatsappParaSignatario(string $email): ?string
    {
        $emailNorm = mb_strtolower(trim($email));
        $pendentes = $this->linksAssinaturaPendentesPorSignatario();

        $alvo = null;
        foreach ($pendentes as $sig) {
            if (mb_strtolower(trim((string) ($sig['email'] ?? ''))) === $emailNorm) {
                $alvo = $sig;
                break;
            }
        }

        if (! $alvo || empty($alvo['links'])) {
            return null;
        }

        $primeiroNome = explode(' ', trim((string) $alvo['nome']))[0] ?: 'Olá';
        $listaLinks = collect($alvo['links'])
            ->map(fn (array $l) => "• {$l['label']}: {$l['url']}")
            ->implode("\n");

        if (! empty($alvo['eh_construtora'])) {
            return "Olá {$primeiroNome}! Seguem os links para assinatura da construtora referentes à unidade {$this->unidade} ({$this->empreendimento}):\n\n{$listaLinks}\n\nCódigo de validação no e-mail {$alvo['email']}.";
        }

        return "Olá {$primeiroNome}! Segue o link para assinatura eletrônica da unidade {$this->unidade} ({$this->empreendimento}):\n\n{$listaLinks}\n\nAo abrir, basta informar o código de validação enviado para o seu e-mail ({$alvo['email']}). Qualquer dúvida, pode falar por aqui!";
    }

    public function linkWhatsappParaSignatario(string $email, string $papel = ''): ?string
    {
        $fone = $this->telefoneSignatario($email, $papel);
        $msg = $this->mensagemWhatsappParaSignatario($email);

        if (! $fone || ! $msg) {
            return null;
        }

        return 'https://wa.me/' . $fone . '?text=' . rawurlencode($msg);
    }

    public function mensagemBoasVindas(): string
    {
        $nomeCompleto = trim((string) ($this->cliente_nome ?? ''));
        if ($nomeCompleto === '' && is_array($this->signatarios_json)) {
            foreach ($this->signatarios_json as $sig) {
                $papel = mb_strtolower((string) ($sig['papel'] ?? ''));
                if ($papel === 'cliente' && ! empty($sig['nome'])) {
                    $nomeCompleto = trim((string) $sig['nome']);
                    break;
                }
            }
        }

        $primeiroNome = $nomeCompleto !== '' ? explode(' ', $nomeCompleto)[0] : '';
        $saudacao = $primeiroNome !== '' ? "Olá, {$primeiroNome}!" : 'Olá!';
        $unidadeTxt = trim((string) ($this->unidade ?? ''));
        $empTxt = trim((string) ($this->empreendimento ?? ''));

        if ($unidadeTxt !== '' && $empTxt !== '') {
            $imovelTxt = "da unidade {$unidadeTxt} no {$empTxt}";
        } elseif ($unidadeTxt !== '') {
            $imovelTxt = "da unidade {$unidadeTxt}";
        } elseif ($empTxt !== '') {
            $imovelTxt = "do seu imóvel no {$empTxt}";
        } else {
            $imovelTxt = 'do seu imóvel';
        }

        return implode("\n", [
            $saudacao,
            '',
            "Parabéns pela aquisição {$imovelTxt} com a Equilibre Construções. Seu contrato foi assinado e concluído com sucesso.",
            '',
            'Sempre que precisar, você pode consultar e baixar seus boletos pelo nosso Portal do Cliente:',
            'https://equilibreconstrucoes.com.br/boletos',
            '',
            'Para acessar, basta informar seu CPF e o número da unidade (somente números).',
            '',
            'Salve este contato no seu celular — é por este canal que enviaremos atualizações do seu processo, lembretes de vencimento e comunicados importantes.',
            '',
            'Qualquer dúvida, estamos à disposição!',
            '',
            'Equilibre Construções',
        ]);
    }

    public function linkWhatsappBoasVindas(): ?string
    {
        $emailCliente = trim((string) ($this->cliente_email ?? ''));
        if ($emailCliente === '' && is_array($this->signatarios_json)) {
            foreach ($this->signatarios_json as $sig) {
                $papel = mb_strtolower((string) ($sig['papel'] ?? ''));
                if ($papel === 'cliente' && ! empty($sig['email'])) {
                    $emailCliente = trim((string) $sig['email']);
                    break;
                }
            }
        }

        $fone = $this->telefoneSignatario($emailCliente, 'cliente');
        if (! $fone) {
            return null;
        }

        return 'https://wa.me/' . $fone . '?text=' . rawurlencode($this->mensagemBoasVindas());
    }

    public function linkWhatsappCobranca(): ?string
    {
        $fone = preg_replace('/\D/', '', (string) $this->cliente_whatsapp);
        if ($fone === '') {
            return null;
        }
        if (strlen($fone) === 10 || strlen($fone) === 11) {
            $fone = '55' . $fone;
        }

        return 'https://wa.me/' . $fone . '?text=' . rawurlencode($this->mensagemWhatsappCobranca());
    }

    public function recalcularStatus(): void
    {
        $docs =$this->documentos()->get();
        if ($docs->isEmpty()) {
            return;
        }

        $statuses =$docs->pluck('status')->all();

        if (in_array('recusado', $statuses, true)) {$novo = 'recusado';
        } elseif ($docs->every(fn ($d) => $d->status === 'cancelado')) {$novo = 'cancelado';
        } elseif ($docs->every(fn ($d) => $d->status === 'assinado')) {$novo = 'assinado';
        } elseif ($docs->every(fn ($d) => in_array($d->status, ['assinado_cliente', 'assinado'], true))) {$novo = 'aguardando_construtora';
        } elseif (in_array('assinado', $statuses, true) || in_array('assinado_cliente', $statuses, true)) {$novo = 'parcial';
        } elseif (in_array('visualizado', $statuses, true)) {$novo = 'visualizado';
        } elseif (in_array('enviado', $statuses, true)) {$novo = 'enviado';
        } elseif (in_array('erro', $statuses, true)) {$novo = 'erro';
        } else {
            $novo = 'rascunho';
        }

        $updates = ['status' =>$novo];
        if ($novo === 'assinado' && $this->assinado_em === null) {$updates['assinado_em'] = now();
        }

        $this->update($updates);
    }
}