<?php

namespace App\Services\Financeiro;

use App\Models\Fornecedor;
use App\Models\Produto;
use Carbon\Carbon;
use RuntimeException;

class NfeXmlImporterService
{
    public function parse(string $xmlContent): array
    {
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlContent);
        if (! $xml) {
            throw new RuntimeException('Arquivo XML inválido ou corrompido.');
        }

        $xml->registerXPathNamespace('nfe', 'http://www.portalfiscal.inf.br/nfe');
        $infNFe = $xml->xpath('//nfe:infNFe')[0] ?? $xml->xpath('//infNFe')[0] ?? null;
        if (! $infNFe) {
            throw new RuntimeException('Tag infNFe não encontrada. Verifique se o arquivo é uma NF-e ou NFC-e válida.');
        }

        $attrs = $infNFe->attributes();
        $chaveAcesso = preg_replace('/^NFe/i', '', trim((string) ($attrs['Id'] ?? '')));

        $ide = $infNFe->ide ?? null;
        $emit = $infNFe->emit ?? null;
        $total = $infNFe->total->ICMSTot ?? null;

        $modelo = trim((string) ($ide->mod ?? '55'));
        $tipoDocumento = $modelo === '65' ? 'nfce' : 'nfe';
        $numeroNf = trim((string) ($ide->nNF ?? ''));
        $serie = trim((string) ($ide->serie ?? ''));
        $dhEmi = trim((string) ($ide->dhEmi ?? $ide->dEmi ?? ''));
        $dataEmissao = $dhEmi ? Carbon::parse($dhEmi)->toDateString() : now()->toDateString();

        $cnpj = preg_replace('/\D/', '', (string) ($emit->CNPJ ?? $emit->CPF ?? ''));
        $nomeFornecedor = trim((string) ($emit->xNome ?? $emit->xFant ?? 'Fornecedor NF-e'));
        $telefone = trim((string) ($emit->enderEmit->fone ?? ''));
        $valorTotal = (float) ($total->vNF ?? 0);

        $fornecedor = $this->resolverOuCriarFornecedor($cnpj, $nomeFornecedor, $telefone);

        $itens = [];
        if (isset($infNFe->det)) {
            foreach ($infNFe->det as $det) {
                $prod = $det->prod ?? null;
                if (! $prod) {
                    continue;
                }
                $qtd = (float) ($prod->qCom ?? 1);
                $vUnit = (float) ($prod->vUnCom ?? 0);
                $vProd = (float) ($prod->vProd ?? round($qtd * $vUnit, 2));

                $nomeProd = mb_substr(trim((string) ($prod->xProd ?? 'Item')), 0, 150);
                $unidProd = mb_substr(trim((string) ($prod->uCom ?? 'UN')), 0, 10) ?: 'UN';
                $produto = Produto::firstOrCreate(
                    ['nome' => $nomeProd],
                    ['unidade' => $unidProd, 'ativo' => true]
                );

                $itens[] = [
                    'produto_id' => $produto->id,
                    'descricao' => $nomeProd,
                    'fase_padrao_id' => null,
                    'unidade' => $unidProd,
                    'quantidade' => round($qtd, 3),
                    'valor_unitario' => round($vUnit, 2),
                    'valor_total' => round($vProd, 2),
                    'observacoes' => null,
                ];
            }
        }

        $parcelas = [];
        if (isset($infNFe->cobr->dup)) {
            foreach ($infNFe->cobr->dup as $dup) {
                $vDup = (float) ($dup->vDup ?? 0);
                $dVenc = trim((string) ($dup->dVenc ?? $dataEmissao));
                if ($vDup > 0) {
                    $parcelas[] = [
                        'vencimento' => Carbon::parse($dVenc)->toDateString(),
                        'valor' => round($vDup, 2),
                    ];
                }
            }
        }

        if (empty($parcelas)) {
            $parcelas[] = [
                'vencimento' => $dataEmissao,
                'valor' => round($valorTotal, 2),
            ];
        }

        return [
            'tipo_documento' => $tipoDocumento,
            'numero_documento' => $numeroNf,
            'serie' => $serie,
            'chave_acesso' => $chaveAcesso ?: null,
            'data_emissao' => $dataEmissao,
            'valor_total' => round($valorTotal, 2),
            'fornecedor_id' => $fornecedor->id,
            'fornecedor_nome' => $fornecedor->nome,
            'itens' => $itens,
            'parcelas' => $parcelas,
        ];
    }

    public function buscarFornecedorPorDocumento(string $documento): ?Fornecedor
    {
        $limpo = preg_replace('/\D/', '', $documento);
        if (! $limpo) {
            return null;
        }

        return Fornecedor::query()
            ->whereRaw("REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '') = ?", [$limpo])
            ->first();
    }

    public function resolverOuCriarFornecedor(string $cnpj, string $nome, ?string $telefone = null): Fornecedor
    {
        $existente = $this->buscarFornecedorPorDocumento($cnpj);
        if ($existente) {
            return $existente;
        }

        return Fornecedor::create([
            'nome' => $nome,
            'cnpj' => $cnpj ?: null,
            'telefone' => $telefone ?: null,
            'ativo' => true,
        ]);
    }
}