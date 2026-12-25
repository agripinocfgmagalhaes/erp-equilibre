<?php

namespace App\Console\Commands;

use App\Services\AssinafyService;
use Illuminate\Console\Command;

class TestarAssinafyCommand extends Command
{
    protected $signature = 'assinafy:testar';
    protected $description = 'Testa a conexão e credenciais da API Assinafy sem consumir documentos';

    public function handle(AssinafyService $assinafy): int
    {
        $this->info('Testando conexão com ' . config('assinafy.base_url') . '...');

        try {
            $res = $assinafy->testarConexao();
            $this->line("Signers HTTP:   {$res['signers_status']} (" . ($res['signers_ok'] ? 'OK' : 'ERRO') . ')');
            $this->line("Documents HTTP: {$res['documents_status']} (" . ($res['documents_ok'] ? 'OK' : 'ERRO') . ')');

            if ($res['signers_ok'] && $res['documents_ok']) {
                $this->info('Conexão Assinafy validada com sucesso!');
                return self::SUCCESS;
            }

            $this->error('Resposta: ' . json_encode($res['body'], JSON_UNESCAPED_UNICODE));
            return self::FAILURE;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}