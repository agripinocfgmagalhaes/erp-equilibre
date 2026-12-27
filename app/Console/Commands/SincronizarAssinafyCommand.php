<?php

namespace App\Console\Commands;

use App\Models\AssinafyEnvio;
use App\Services\AssinafyService;
use Illuminate\Console\Command;

class SincronizarAssinafyCommand extends Command
{
    protected $signature = 'assinafy:sincronizar';

    protected $description = 'Sincroniza status dos envios em andamento na Assinafy e baixa PDFs certificados';

    public function handle(AssinafyService $service): int
    {
        $envios = AssinafyEnvio::with('documentos')
            ->whereIn('status', ['enviado', 'visualizado', 'parcial', 'aguardando_construtora'])
            ->get();

        if ($envios->isEmpty()) {
            $this->info('Nenhum envio em andamento para sincronizar.');
            return self::SUCCESS;
        }

        $ok = 0;
        $erros = 0;

        foreach ($envios as $envio) {
            try {
                $antes = $envio->status;
                $atualizado = $service->sincronizarEnvio($envio);
                $ok++;
                $this->line("Envio #{$envio->id} ({$envio->unidade}): {$antes} -> {$atualizado->status}");
            } catch (\Throwable $e) {
                $erros++;
                $this->error("Envio #{$envio->id}: {$e->getMessage()}");
            }
        }

        $this->info("Finalizado: {$ok} sincronizado(s), {$erros} erro(s).");

        return $erros > 0 ? self::FAILURE : self::SUCCESS;
    }
}