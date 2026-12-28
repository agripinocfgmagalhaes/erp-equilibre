<?php

namespace App\Services;

use App\Models\AssinafyDocumento;
use App\Models\AssinafyEnvio;
use App\Models\ContratoVenda;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AssinafyService
{
    private string $baseUrl;
    private string $apiKey;
    private string $accountId;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('assinafy.base_url', 'https://api.assinafy.com.br/v1'), '/');
        $this->apiKey = (string) config('assinafy.api_key', '');
        $this->accountId = (string) config('assinafy.account_id', '');
    }

    private function http(): PendingRequest
    {
        if ($this->apiKey === '' || $this->accountId === '') {
            throw new RuntimeException('Credenciais ASSINAFY_API_KEY e ASSINAFY_ACCOUNT_ID não configuradas no .env.');
        }

        return Http::withHeaders([
            'X-Api-Key' => $this->apiKey,
            'Accept' => 'application/json',
        ])->timeout(60);
    }

    public function testarConexao(): array
    {
        $respSigners = $this->http()->get("{$this->baseUrl}/accounts/{$this->accountId}/signers", ['per-page' => 1]);
        $respDocs = $this->http()->get("{$this->baseUrl}/accounts/{$this->accountId}/documents", ['per-page' => 1]);

        return [
            'signers_ok' => $respSigners->successful(),
            'signers_status' => $respSigners->status(),
            'documents_ok' => $respDocs->successful(),
            'documents_status' => $respDocs->status(),
            'body' => $respSigners->json() ?? $respSigners->body(),
        ];
    }

    /**
     * Monta a lista padrão de signatários: cliente (+ cônjuge) e representante fixo da construtora.
     */
    public function montarSignatarios(AssinafyEnvio $envio): array
    {
        if (is_array($envio->signatarios_json) && count($envio->signatarios_json) > 0) {
            return $envio->signatarios_json;
        }

        $lista = [];

        if (filled($envio->cliente_nome) && filled($envio->cliente_email)) {
            $lista[] = [
                'nome' => trim($envio->cliente_nome),
                'email' => mb_strtolower(trim($envio->cliente_email)),
                'papel' => 'cliente',
                'etapa' => 1,
                'signer_id' => null,
                'visualizado_em' => null,
                'assinado_em' => null,
                'recusado_em' => null,
            ];
        }

        if (filled($envio->conjuge_nome) && filled($envio->conjuge_email)) {
            $emailConjuge = mb_strtolower(trim($envio->conjuge_email));
            $jaTem = collect($lista)->contains(fn ($s) => $s['email'] === $emailConjuge);
            if (! $jaTem) {
                $lista[] = [
                    'nome' => trim($envio->conjuge_nome),
                    'email' => $emailConjuge,
                    'papel' => 'conjuge',
                    'etapa' => 1,
                    'signer_id' => null,
                    'visualizado_em' => null,
                    'assinado_em' => null,
                    'recusado_em' => null,
                ];
            }
        }

        $repNome = trim((string) config('assinafy.representante.nome', ''));
        $repEmail = mb_strtolower(trim((string) config('assinafy.representante.email', '')));
        if ($repNome !== '' && $repEmail !== '') {
            $jaTem = collect($lista)->contains(fn ($s) => $s['email'] === $repEmail);
            if (! $jaTem) {
                $lista[] = [
                    'nome' => $repNome,
                    'email' => $repEmail,
                    'papel' => 'construtora',
                    'etapa' => 2,
                    'signer_id' => null,
                    'visualizado_em' => null,
                    'assinado_em' => null,
                    'recusado_em' => null,
                ];
            }
        }

        return $lista;
    }

    public function garantirSignatario(string $nome, string $email): string
    {
        $emailNorm = mb_strtolower(trim($email));

        $resp = $this->http()->post("{$this->baseUrl}/accounts/{$this->accountId}/signers", [
            'full_name' => trim($nome),
            'email' => $emailNorm,
        ]);

        if ($resp->successful()) {
            $id = $resp->json('data.id') ?? $resp->json('id');
            if ($id) {
                return (string) $id;
            }
        }

        // Se já existir, busca pelo e-mail no workspace
        $busca = $this->http()->get("{$this->baseUrl}/accounts/{$this->accountId}/signers", [
            'search' => $emailNorm,
        ]);

        if ($busca->successful()) {
            $itens = $busca->json('data') ?? $busca->json() ?? [];
            if (is_array($itens)) {
                foreach ($itens as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    if (mb_strtolower((string) ($item['email'] ?? '')) === $emailNorm && ! empty($item['id'])) {
                        return (string) $item['id'];
                    }
                }
            }
        }

        Log::error('Assinafy: falha ao criar/localizar signatário', [
            'email' => $emailNorm,
            'create_status' => $resp->status(),
            'create_body' => $resp->body(),
            'search_status' => $busca->status(),
            'search_body' => $busca->body(),
        ]);

        throw new RuntimeException("Falha ao cadastrar signatário {$emailNorm} na Assinafy (HTTP {$resp->status()}).");
    }

    public function uploadDocumento(string $conteudoPdf, string $nomeArquivo): string
    {
        $resp = $this->http()
            ->attach('file', $conteudoPdf, $nomeArquivo)
            ->post("{$this->baseUrl}/accounts/{$this->accountId}/documents");

        if (! $resp->successful()) {
            Log::error('Assinafy: erro no upload de documento', [
                'arquivo' => $nomeArquivo,
                'status' => $resp->status(),
                'body' => $resp->body(),
            ]);
            throw new RuntimeException("Erro ao enviar PDF {$nomeArquivo} para Assinafy (HTTP {$resp->status()}): " . $resp->body());
        }

        $docId = $resp->json('data.id') ?? $resp->json('id');
        if (! $docId) {
            throw new RuntimeException('Assinafy não retornou o ID do documento enviado.');
        }

        return (string) $docId;
    }

    public function aguardarProcessamento(string $documentId, int $tentativas = 8): array
    {
        $ultimo = [];
        for ($i = 0; $i < $tentativas; $i++) {
            $resp = $this->http()->get("{$this->baseUrl}/documents/{$documentId}");
            if ($resp->successful()) {
                $ultimo = $resp->json('data') ?? $resp->json() ?? [];
                $status = (string) ($ultimo['status'] ?? '');
                if ($status !== '' && ! in_array($status, ['uploading', 'uploaded', 'processing'], true)) {
                    return $ultimo;
                }
            }
            usleep(1200000); // 1.2s
        }

        return $ultimo;
    }

    public function solicitarAssinaturas(string $documentId, array $signersOuIds, ?string $mensagem = null): array
    {
        $usaEtapas = false;
        $itensNormalizados = [];

        foreach ($signersOuIds as $item) {
            if (is_array($item) && ! empty($item['id'])) {
                $usaEtapas = true;
                $itensNormalizados[] = [
                    'id' => (string) $item['id'],
                    'step' => max(1, (int) ($item['step'] ?? $item['etapa'] ?? 1)),
                ];
            } elseif (is_string($item) && $item !== '') {
                $itensNormalizados[] = [
                    'id' => $item,
                    'step' => 1,
                ];
            }
        }

        $payload = ['method' => 'virtual'];

        if ($usaEtapas) {
            $etapasUnicas = array_values(array_unique(array_column($itensNormalizados, 'step')));
            sort($etapasUnicas);
            $mapaEtapas = array_flip($etapasUnicas);

            $signersPayload = array_map(
                fn (array $s) => [
                    'id' => $s['id'],
                    'step' => $mapaEtapas[$s['step']] + 1,
                ],
                $itensNormalizados
            );

            if (count($etapasUnicas) > 1) {
                $payload['signers'] = $signersPayload;
            } else {
                $payload['signer_ids'] = array_column($signersPayload, 'id');
            }
        } else {
            $payload['signer_ids'] = array_column($itensNormalizados, 'id');
        }

        if (filled($mensagem)) {
            $payload['message'] = $mensagem;
        }

        $resp = $this->http()->post("{$this->baseUrl}/documents/{$documentId}/assignments", $payload);

        if (! $resp->successful()) {
            Log::error('Assinafy: erro ao solicitar assinaturas', [
                'document_id' => $documentId,
                'status' => $resp->status(),
                'body' => $resp->body(),
            ]);
            throw new RuntimeException("Erro ao solicitar assinaturas na Assinafy (HTTP {$resp->status()}): " . $resp->body());
        }

        return $resp->json('data') ?? $resp->json() ?? [];
    }

    /**
     * Envia os documentos do pacote para a Assinafy e solicita as assinaturas.
     */
    public function enviarPacote(AssinafyEnvio $envio): AssinafyEnvio
    {
        $signatarios = $this->montarSignatarios($envio);
        if (count($signatarios) === 0) {
            throw new RuntimeException('Nenhum signatário com nome e e-mail configurado para este envio.');
        }

        $signersParaAssinatura = [];
        foreach ($signatarios as $idx => $sig) {
            $id = $sig['signer_id'] ?? null;
            if (! $id) {
                $id = $this->garantirSignatario($sig['nome'], $sig['email']);
                $signatarios[$idx]['signer_id'] = $id;
            }
            $etapaPadrao = (($sig['papel'] ?? '') === 'construtora') ? 2 : 1;
            $etapa = max(1, (int) ($sig['etapa'] ?? $etapaPadrao));
            $signatarios[$idx]['etapa'] = $etapa;
            $signersParaAssinatura[] = [
                'id' => $id,
                'step' => $etapa,
            ];
        }

        $envio->update(['signatarios_json' => $signatarios]);

        $mensagem = "Assinatura eletrônica — {$envio->empreendimento} (Unidade {$envio->unidade}) — {$envio->cliente_nome}.";

        foreach ($envio->documentos()->get() as $doc) {
            if ($doc->assinafy_document_id && in_array($doc->status, ['enviado', 'visualizado', 'assinado_cliente', 'assinado'], true)) {
                continue;
            }

            if (! $doc->pdf_original_path || ! Storage::disk('local')->exists($doc->pdf_original_path)) {
                $doc->update(['status' => 'erro']);
                throw new RuntimeException("PDF original não encontrado para {$doc->tipoLabel()}.");
            }

            try {
                $docId = null;
                $assignment = null;

                if ($doc->assinafy_document_id) {
                    $check = $this->http()->get("{$this->baseUrl}/documents/{$doc->assinafy_document_id}");
                    if ($check->successful()) {
                        $checkData = $check->json('data') ?? $check->json() ?? [];
                        $checkStatus = mb_strtolower((string) ($checkData['status'] ?? ''));
                        if (! in_array($checkStatus, ['canceled', 'cancelled', 'expired', 'rejected', 'declined'], true)) {
                            $docId = (string) $doc->assinafy_document_id;
                            if (in_array($checkStatus, ['pending_signature', 'certificated', 'ready', 'completed', 'signed', 'finished'], true)) {
                                $assignment = $checkData;
                            }
                        }
                    }
                }

                if (! $docId) {
                    $conteudo = Storage::disk('local')->get($doc->pdf_original_path);
                    $docId = $this->uploadDocumento($conteudo, $doc->nome_arquivo);
                    $doc->update(['assinafy_document_id' => $docId]);
                }

                if ($assignment === null) {
                    $this->aguardarProcessamento($docId);
                    $assignment = $this->solicitarAssinaturas($docId, $signersParaAssinatura, $mensagem);
                }

                $doc->update([
                    'status' => 'enviado',
                    'enviado_em' => now(),
                    'ultimo_payload_json' => $assignment,
                ]);
            } catch (\Throwable $e) {
                $doc->update(['status' => 'erro']);
                $envio->update([
                    'status' => 'erro',
                    'observacoes' => trim(($envio->observacoes ? $envio->observacoes . "\n" : '') . '[Erro Assinafy] ' . $e->getMessage()),
                ]);
                throw $e;
            }
        }

        $envio->update([
            'enviado_em' => $envio->enviado_em ?? now(),
            'ultimo_evento_em' => now(),
            'ultimo_evento_tipo' => 'enviado_api',
        ]);
        $envio->recalcularStatus();

        return $envio->fresh(['documentos']);
    }

    /**
     * Consulta o status atual de cada documento na Assinafy e baixa o PDF certificado quando pronto.
     */
    public function sincronizarEnvio(AssinafyEnvio $envio): AssinafyEnvio
    {
        $signatariosEnvio = $envio->signatarios_json ?? [];
        $emailConstrutora = mb_strtolower(trim((string) config('assinafy.representante.email', '')));

        foreach ($envio->documentos()->get() as $doc) {
            if (! $doc->assinafy_document_id) {
                continue;
            }

            $resp = $this->http()->get("{$this->baseUrl}/documents/{$doc->assinafy_document_id}");
            if (! $resp->successful()) {
                Log::warning('Assinafy: falha ao consultar documento', [
                    'document_id' => $doc->assinafy_document_id,
                    'status' => $resp->status(),
                ]);
                continue;
            }

            $data = $resp->json('data') ?? $resp->json() ?? [];
            $statusApi = mb_strtolower((string) ($data['status'] ?? ''));

            // Extrai signatários retornados pela API (em assignments ou signers)
            $apiSigners = $data['assignment']['signers'] ?? $data['signers'] ?? [];
            $clientesAssinaram = 0;
            $clientesTotal = 0;
            $algumVisualizou = false;
            $algumRecusou = false;

            if (is_array($apiSigners) && count($apiSigners) > 0) {
                foreach ($apiSigners as $as) {
                    if (! is_array($as)) {
                        continue;
                    }
                    $email = mb_strtolower(trim((string) ($as['email'] ?? $as['signer']['email'] ?? '')));
                    $stSig = mb_strtolower((string) ($as['status'] ?? $as['assignment_status'] ?? ''));
                    $completed = ! empty($as['completed']);
                    $openedNotif = collect($as['notification_history'] ?? [])
                        ->contains(fn ($n) => mb_strtolower((string) ($n['status'] ?? '')) === 'opened');
                    $signedAt = $as['signed_at'] ?? ($completed ? now()->toIso8601String() : null);
                    $viewedAt = $as['viewed_at'] ?? (($completed || ! empty($as['has_accepted_terms']) || $openedNotif) ? now()->toIso8601String() : null);
                    $rejectedAt = $as['rejected_at'] ?? $as['declined_at'] ?? null;

                    $ehConstrutora = ($email !== '' && $email === $emailConstrutora);
                    if (! $ehConstrutora) {
                        $clientesTotal++;
                        if ($signedAt || in_array($stSig, ['signed', 'completed', 'done'], true)) {
                            $clientesAssinaram++;
                        }
                    }
                    if ($viewedAt || str_contains($stSig, 'view')) {
                        $algumVisualizou = true;
                    }
                    if ($rejectedAt || str_contains($stSig, 'reject') || str_contains($stSig, 'declin')) {
                        $algumRecusou = true;
                    }

                    // Atualiza array consolidado de signatários no envio
                    foreach ($signatariosEnvio as $i => $sig) {
                        if (mb_strtolower((string) ($sig['email'] ?? '')) === $email) {
                            if ($viewedAt && empty($signatariosEnvio[$i]['visualizado_em'])) {
                                $signatariosEnvio[$i]['visualizado_em'] = $viewedAt;
                            }
                            if ($signedAt && empty($signatariosEnvio[$i]['assinado_em'])) {
                                $signatariosEnvio[$i]['assinado_em'] = $signedAt;
                            }
                            if ($rejectedAt && empty($signatariosEnvio[$i]['recusado_em'])) {
                                $signatariosEnvio[$i]['recusado_em'] = $rejectedAt;
                            }
                        }
                    }
                }
            }

            $novoStatusDoc = $doc->status;
            if ($algumRecusou || in_array($statusApi, ['rejected', 'declined', 'rejected_by_signer'], true)) {
                $novoStatusDoc = 'recusado';
            } elseif (in_array($statusApi, ['canceled', 'cancelled', 'expired', 'rejected_by_user'], true)) {
                $novoStatusDoc = 'cancelado';
            } elseif (in_array($statusApi, ['certificated', 'ready', 'completed', 'signed', 'finished'], true)) {
                $novoStatusDoc = 'assinado';
            } elseif ($clientesTotal > 0 && $clientesAssinaram >= $clientesTotal) {
                $novoStatusDoc = 'assinado_cliente';
            } elseif ($algumVisualizou && $doc->status === 'enviado') {
                $novoStatusDoc = 'visualizado';
            }

            $updates = [
                'status' => $novoStatusDoc,
                'signatarios_status_json' => is_array($apiSigners) ? $apiSigners : $doc->signatarios_status_json,
                'ultimo_payload_json' => $data,
            ];

            if ($novoStatusDoc === 'assinado' && ! $doc->assinado_em) {
                $updates['assinado_em'] = now();
            }

            $doc->update($updates);

            if ($novoStatusDoc === 'assinado' && ! $doc->pdf_assinado_path) {
                $this->baixarPdfCertificado($doc);
            }
        }

        $envio->update([
            'signatarios_json' => $signatariosEnvio,
            'ultimo_evento_em' => now(),
        ]);
        $envio->recalcularStatus();

        return $envio->fresh(['documentos']);
    }

    public function reenviarConvites(AssinafyEnvio $envio, ?string $emailFiltro = null): array
    {
        $emailFiltroNorm = $emailFiltro ? mb_strtolower(trim($emailFiltro)) : null;
        $enviados = 0;
        $detalhes = [];
        $erros = [];

        foreach ($envio->documentos()->whereNotNull('assinafy_document_id')->get() as $doc) {
            if (in_array($doc->status, ['assinado', 'cancelado', 'recusado'], true)) {
                continue;
            }

            $data = is_array($doc->ultimo_payload_json) ? $doc->ultimo_payload_json : [];
            $assignmentId = $data['assignment']['id'] ?? null;
            $apiSigners = $data['assignment']['signers'] ?? $data['signers'] ?? [];

            if (! $assignmentId || empty($apiSigners)) {
                $respDoc = $this->http()->get("{$this->baseUrl}/documents/{$doc->assinafy_document_id}");
                if (! $respDoc->successful()) {
                    $erros[] = "{$doc->tipoLabel()}: falha ao consultar documento na Assinafy (HTTP {$respDoc->status()}).";
                    continue;
                }
                $data = $respDoc->json('data') ?? $respDoc->json() ?? [];
                $doc->update(['ultimo_payload_json' => $data]);
                $assignmentId = $data['assignment']['id'] ?? null;
                $apiSigners = $data['assignment']['signers'] ?? $data['signers'] ?? [];
            }

            if (! $assignmentId || ! is_array($apiSigners) || count($apiSigners) === 0) {
                $erros[] = "{$doc->tipoLabel()}: assignment ou signatários não encontrados na Assinafy.";
                continue;
            }

            foreach ($apiSigners as $as) {
                if (! is_array($as)) {
                    continue;
                }

                $signerId = $as['id'] ?? $as['signer_id'] ?? $as['signer']['id'] ?? null;
                $email = mb_strtolower(trim((string) ($as['email'] ?? $as['signer']['email'] ?? '')));
                $nome = (string) ($as['name'] ?? $as['full_name'] ?? $as['signer']['name'] ?? $as['signer']['full_name'] ?? $email);
                $stSig = mb_strtolower((string) ($as['status'] ?? $as['assignment_status'] ?? ''));

                $jaAssinou = ! empty($as['completed'])
                    || ! empty($as['signed_at'])
                    || in_array($stSig, ['signed', 'completed', 'done'], true);

                if ($jaAssinou || ! $signerId) {
                    continue;
                }

                if ($emailFiltroNorm && $email !== $emailFiltroNorm) {
                    continue;
                }

                $resp = $this->http()->put(
                    "{$this->baseUrl}/documents/{$doc->assinafy_document_id}/assignments/{$assignmentId}/signers/{$signerId}/resend"
                );

                if ($resp->successful()) {
                    $enviados++;
                    $detalhes[] = "{$doc->tipoLabel()} → {$nome}";
                } else {
                    $msgApi = (string) ($resp->json('message') ?? $resp->body());
                    $erros[] = "{$doc->tipoLabel()} → {$nome}: {$msgApi}";
                }
            }
        }

        if ($enviados > 0) {
            $envio->update([
                'ultimo_evento_em' => now(),
                'ultimo_evento_tipo' => 'reenvio_convite',
            ]);
        }

        return [
            'enviados' => $enviados,
            'detalhes' => $detalhes,
            'erros' => $erros,
        ];
    }

    public function cancelarEnvio(AssinafyEnvio $envio): array
    {
        $cancelados = 0;
        $erros = [];

        foreach ($envio->documentos()->get() as $doc) {
            if ($doc->status === 'cancelado') {
                continue;
            }

            if ($doc->status === 'assinado') {
                $erros[] = "{$doc->tipoLabel()}: documento já está assinado e não pode ser cancelado.";
                continue;
            }

            if ($doc->assinafy_document_id) {
                $resp = $this->http()->put("{$this->baseUrl}/documents/{$doc->assinafy_document_id}/cancel");

                if (! $resp->successful() && $resp->status() !== 404) {
                    $msg = $resp->json('message') ?? $resp->body();
                    Log::warning('Assinafy: falha ao cancelar documento', [
                        'document_id' => $doc->assinafy_document_id,
                        'status' => $resp->status(),
                        'body' => $resp->body(),
                    ]);
                    $erros[] = "{$doc->tipoLabel()}: HTTP {$resp->status()} — {$msg}";
                    continue;
                }
            }

            $doc->update(['status' => 'cancelado']);
            $cancelados++;
        }

        $envio->recalcularStatus();

        return [
            'cancelados' => $cancelados,
            'erros' => $erros,
        ];
    }

    public function baixarPdfCertificado(AssinafyDocumento $doc): ?string
    {
        if (! $doc->assinafy_document_id) {
            return null;
        }

        $resp = $this->http()->get("{$this->baseUrl}/documents/{$doc->assinafy_document_id}/download/certificated");
        if (! $resp->successful() || strlen($resp->body()) < 500) {
            Log::warning('Assinafy: PDF certificado ainda indisponível', [
                'document_id' => $doc->assinafy_document_id,
                'status' => $resp->status(),
            ]);
            return null;
        }

        $path = "assinafy/{$doc->assinafy_envio_id}/{$doc->tipo}_assinado_{$doc->id}.pdf";
        Storage::disk('local')->put($path, $resp->body());
        $doc->update(['pdf_assinado_path' => $path]);

        return $path;
    }

    /**
     * Importação manual para o ERP reaproveitando o ImportarContratoPlanilhaService.
     */
    public function importarContratoNoErp(AssinafyEnvio $envio): ContratoVenda
    {
        if ($envio->contrato_venda_id !== null) {
            throw new RuntimeException("Este envio já está vinculado ao contrato #{$envio->contrato_venda_id}.");
        }

        if (blank($envio->linha_planilha)) {
            throw new RuntimeException('Este envio não possui a linha da planilha salva. Use "Vincular Contrato" ou importe pela tela Importar Contrato.');
        }

        $contrato = app(ImportarContratoPlanilhaService::class)->importar($envio->linha_planilha);
        $envio->update(['contrato_venda_id' => $contrato->id]);

        return $contrato;
    }
}