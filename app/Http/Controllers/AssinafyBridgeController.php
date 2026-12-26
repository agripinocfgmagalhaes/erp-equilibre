<?php

namespace App\Http\Controllers;

use App\Models\AssinafyDocumento;
use App\Models\AssinafyEnvio;
use App\Services\AssinafyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssinafyBridgeController extends Controller
{
    public function receberDoGas(Request $request, AssinafyService $assinafy): JsonResponse
    {
        $expected = (string) config('assinafy.bridge_token', '');
        $provided = (string) ($request->header('X-Bridge-Token') ?? $request->input('token', ''));

        if ($expected === '' || ! hash_equals($expected, $provided)) {
            Log::warning('Bridge Assinafy bloqueado: token ausente ou inválido', ['ip' => $request->ip()]);
            return response()->json(['status' => 'unauthorized'], 401);
        }

        $dados = $request->validate([
            'empreendimento' => ['required', 'string', 'max:150'],
            'unidade' => ['required', 'string', 'max:60'],
            'cliente_nome' => ['required', 'string', 'max:150'],
            'cliente_cpf' => ['nullable', 'string', 'max:20'],
            'cliente_email' => ['required', 'email', 'max:150'],
            'cliente_whatsapp' => ['nullable', 'string', 'max:30'],
            'conjuge_nome' => ['nullable', 'string', 'max:150'],
            'conjuge_email' => ['nullable', 'email', 'max:150'],
            'modo_envio' => ['nullable', 'in:envelope,separado'],
            'linha_planilha' => ['nullable', 'string'],
            'observacoes' => ['nullable', 'string'],
            'enviar_agora' => ['nullable', 'boolean'],
            'documentos' => ['required', 'array', 'min:1'],
            'documentos.*.tipo' => ['required', 'string', 'max:30'],
            'documentos.*.nome_arquivo' => ['required', 'string', 'max:200'],
            'documentos.*.pdf_base64' => ['required', 'string'],
        ]);

        $documentosDecodificados = [];
        foreach ($dados['documentos'] as $idx => $docData) {
            $binario = base64_decode($docData['pdf_base64'], true);
            if ($binario === false || strlen($binario) < 100) {
                return response()->json(['status' => 'erro', 'mensagem' => "PDF inválido em documentos.{$idx}."], 422);
            }
            $documentosDecodificados[] = [
                'tipo' => $docData['tipo'],
                'nome_arquivo' => $docData['nome_arquivo'],
                'binario' => $binario,
            ];
        }

        $emailNorm = mb_strtolower(trim($dados['cliente_email']));
        $existente = AssinafyEnvio::with('documentos')
            ->where('empreendimento', $dados['empreendimento'])
            ->where('unidade', $dados['unidade'])
            ->whereRaw('LOWER(cliente_email) = ?', [$emailNorm])
            ->whereNotIn('status', ['cancelado', 'recusado'])
            ->latest('id')
            ->first();

        if ($existente && ! in_array($existente->status, ['rascunho', 'pendente', 'erro'], true)) {
            return response()->json([
                'status' => 'duplicado',
                'envio_id' => $existente->id,
                'status_envio' => $existente->status,
                'mensagem' => "Já existe um envio ativo (#{$existente->id}, status: {$existente->status}) para {$dados['empreendimento']} - Unidade {$dados['unidade']}.",
            ], 409);
        }

        if ($existente) {
            $conjugeAtual = mb_strtolower(trim((string) ($existente->conjuge_email ?? '')));
            $conjugeNovo = mb_strtolower(trim((string) ($dados['conjuge_email'] ?? '')));

            $updatesEnvio = [
                'cliente_nome' => $dados['cliente_nome'],
                'cliente_cpf' => $dados['cliente_cpf'] ?? $existente->cliente_cpf,
                'cliente_email' => $dados['cliente_email'],
                'cliente_whatsapp' => $dados['cliente_whatsapp'] ?? $existente->cliente_whatsapp,
                'conjuge_nome' => $dados['conjuge_nome'] ?? null,
                'conjuge_email' => $dados['conjuge_email'] ?? null,
                'modo_envio' => $dados['modo_envio'] ?? $existente->modo_envio ?? config('assinafy.modo_padrao', 'separado'),
                'linha_planilha' => $dados['linha_planilha'] ?? $existente->linha_planilha,
                'observacoes' => $dados['observacoes'] ?? null,
            ];

            if ($conjugeAtual !== $conjugeNovo) {
                $updatesEnvio['signatarios_json'] = null;
            }

            $existente->update($updatesEnvio);
            $envio = $existente;
        } else {
            $envio = AssinafyEnvio::create([
                'empreendimento' => $dados['empreendimento'],
                'unidade' => $dados['unidade'],
                'cliente_nome' => $dados['cliente_nome'],
                'cliente_cpf' => $dados['cliente_cpf'] ?? null,
                'cliente_email' => $dados['cliente_email'],
                'cliente_whatsapp' => $dados['cliente_whatsapp'] ?? null,
                'conjuge_nome' => $dados['conjuge_nome'] ?? null,
                'conjuge_email' => $dados['conjuge_email'] ?? null,
                'modo_envio' => $dados['modo_envio'] ?? config('assinafy.modo_padrao', 'separado'),
                'status' => 'rascunho',
                'linha_planilha' => $dados['linha_planilha'] ?? null,
                'observacoes' => $dados['observacoes'] ?? null,
            ]);
        }

        foreach ($documentosDecodificados as $idx => $docData) {
            $docExistente = $envio->documentos()->where('tipo', $docData['tipo'])->first();

            if ($docExistente && in_array($docExistente->status, ['enviado', 'visualizado', 'assinado_cliente', 'assinado'], true)) {
                continue;
            }

            $slugTipo = Str::slug($docData['tipo'], '_');
            $path = ($docExistente && $docExistente->pdf_original_path)
                ? $docExistente->pdf_original_path
                : "assinafy/{$envio->id}/{$slugTipo}_original_" . ($idx + 1) . '.pdf';

            $mesmoConteudo = $docExistente
                && $docExistente->pdf_original_path
                && Storage::disk('local')->exists($docExistente->pdf_original_path)
                && sha1(Storage::disk('local')->get($docExistente->pdf_original_path)) === sha1($docData['binario']);

            Storage::disk('local')->put($path, $docData['binario']);

            if ($docExistente) {
                $docExistente->update([
                    'nome_arquivo' => $docData['nome_arquivo'],
                    'status' => 'pendente',
                    'pdf_original_path' => $path,
                    'assinafy_document_id' => $mesmoConteudo ? $docExistente->assinafy_document_id : null,
                ]);
            } else {
                AssinafyDocumento::create([
                    'assinafy_envio_id' => $envio->id,
                    'tipo' => $docData['tipo'],
                    'nome_arquivo' => $docData['nome_arquivo'],
                    'status' => 'pendente',
                    'pdf_original_path' => $path,
                ]);
            }
        }

        $enviarAgora = array_key_exists('enviar_agora', $dados) ? (bool) $dados['enviar_agora'] : true;
        if ($enviarAgora) {
            try {
                $envio = $assinafy->enviarPacote($envio);
            } catch (\Throwable $e) {
                return response()->json([
                    'status' => 'salvo_com_erro_envio',
                    'envio_id' => $envio->id,
                    'mensagem' => $e->getMessage(),
                ], 502);
            }
        }

        return response()->json([
            'status' => 'ok',
            'envio_id' => $envio->id,
            'status_envio' => $envio->status,
            'documentos' => $envio->documentos()->get(['id', 'tipo', 'assinafy_document_id', 'status']),
        ], 201);
    }

    public function download(AssinafyDocumento $documento, string $versao = 'assinado'): StreamedResponse
    {
        $path = $versao === 'original'
            ? $documento->pdf_original_path
            : ($documento->pdf_assinado_path ?: $documento->pdf_original_path);

        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404, 'Arquivo PDF não encontrado no servidor.');
        }

        $sufixo = ($versao !== 'original' && $documento->pdf_assinado_path) ? '_assinado.pdf' : '.pdf';
        $nomeLimpo = pathinfo($documento->nome_arquivo, PATHINFO_FILENAME) . $sufixo;

        return Storage::disk('local')->download($path, $nomeLimpo);
    }
}