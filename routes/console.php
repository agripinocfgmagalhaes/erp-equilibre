<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

$prepararLog = function (string $arquivo): void {
    $log = storage_path("logs/{$arquivo}");
    if (file_exists($log) && filesize($log) > 512 * 1024) {
        $lines = file($log);
        file_put_contents($log, implode('', array_slice($lines, -500)));
    }
    file_put_contents(
        $log,
        "\n=== " . now('America/Fortaleza')->format('Y-m-d H:i:s') . " ===\n",
        FILE_APPEND
    );
};

Schedule::command('financeiro:importar-extrato')
    ->hourly()
    ->withoutOverlapping()
    ->before(fn () => $prepararLog('extrato-cron.log'))
    ->appendOutputTo(storage_path('logs/extrato-cron.log'));

Schedule::command('financeiro:atualizar-vencidos')
    ->hourly()
    ->withoutOverlapping()
    ->before(fn () => $prepararLog('vencidos-cron.log'))
    ->appendOutputTo(storage_path('logs/vencidos-cron.log'));

Schedule::command('boletos:varrer-inter')
    ->everyTwoHours()
    ->withoutOverlapping()
    ->before(fn () => $prepararLog('boletos-cron.log'))
    ->appendOutputTo(storage_path('logs/boletos-cron.log'));

Schedule::command('pix:varrer-inter')
    ->hourlyAt(15)
    ->withoutOverlapping()
    ->before(fn () => $prepararLog('pix-cron.log'))
    ->appendOutputTo(storage_path('logs/pix-cron.log'));

Schedule::command('financeiro:conferir-saldos')
    ->twiceDailyAt(8, 19, 25)
    ->withoutOverlapping()
    ->before(fn () => $prepararLog('saldos-cron.log'))
    ->appendOutputTo(storage_path('logs/saldos-cron.log'));

Schedule::command('queue:work --stop-when-empty --max-time=50')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('assinafy:sincronizar')
    ->hourlyAt(25)
    ->withoutOverlapping()
    ->before(fn () => $prepararLog('assinafy-cron.log'))
    ->appendOutputTo(storage_path('logs/assinafy-cron.log'));

Schedule::command('boletos:emitir-proximos --dias=20')
    ->dailyAt('07:00')
    ->timezone('America/Fortaleza')
    ->withoutOverlapping()
    ->before(fn () => $prepararLog('boletos-emissao-cron.log'))
    ->appendOutputTo(storage_path('logs/boletos-emissao-cron.log'));

Schedule::command('backup:clean')
    ->dailyAt('02:30')
    ->timezone('America/Fortaleza')
    ->withoutOverlapping()
    ->before(fn () => $prepararLog('backup-cron.log'))
    ->appendOutputTo(storage_path('logs/backup-cron.log'));

Schedule::command('backup:run')
    ->dailyAt('03:00')
    ->timezone('America/Fortaleza')
    ->withoutOverlapping()
    ->before(fn () => $prepararLog('backup-cron.log'))
    ->appendOutputTo(storage_path('logs/backup-cron.log'));

Schedule::command('backup:monitor')
    ->dailyAt('03:30')
    ->timezone('America/Fortaleza')
    ->withoutOverlapping()
    ->before(fn () => $prepararLog('backup-cron.log'))
    ->appendOutputTo(storage_path('logs/backup-cron.log'));

Schedule::command('activitylog:clean --days=180 --force')
    ->weeklyOn(0, '04:00')
    ->timezone('America/Fortaleza')
    ->withoutOverlapping()
    ->before(fn () => $prepararLog('activitylog-cron.log'))
    ->appendOutputTo(storage_path('logs/activitylog-cron.log'));
