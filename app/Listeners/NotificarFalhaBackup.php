<?php

namespace App\Listeners;

use App\Models\User;
use Filament\Notifications\Notification;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Events\UnhealthyBackupWasFound;

class NotificarFalhaBackup
{
    public function handle(BackupHasFailed|CleanupHasFailed|UnhealthyBackupWasFound $event): void
    {
        $titulo = match (true) {
            $event instanceof BackupHasFailed => 'Falha no backup automático',
            $event instanceof CleanupHasFailed => 'Falha na limpeza de backups antigos',
            $event instanceof UnhealthyBackupWasFound => 'Backup fora do padrão de saúde',
        };

        $detalhe = match (true) {
            $event instanceof BackupHasFailed, $event instanceof CleanupHasFailed => $event->exception->getMessage(),
            $event instanceof UnhealthyBackupWasFound => 'Verifique storage/logs/backup-cron.log e o bucket no Cloudflare R2.',
        };

        $usuarios = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['super_admin', 'admin', 'Admin', 'Administrador']))
            ->get();

        if ($usuarios->isEmpty()) {
            $usuarios = User::all();
        }

        Notification::make()
            ->danger()
            ->title($titulo)
            ->body($detalhe)
            ->sendToDatabase($usuarios);
    }
}
