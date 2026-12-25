<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('financeiro:importar-extrato')
    ->hourly()
    ->withoutOverlapping()
    ->before(function () {
        $log = storage_path('logs/extrato-cron.log');
        if (file_exists($log) && filesize($log) > 512 * 1024) {
            $lines = file($log);
            file_put_contents($log, implode('', array_slice($lines, -500)));
        }
        file_put_contents(
            $log,
            "\n=== " . now('America/Fortaleza')->format('Y-m-d H:i:s') . " ===\n",
            FILE_APPEND
        );
    })
    ->appendOutputTo(storage_path('logs/extrato-cron.log'));
Schedule::command('financeiro:atualizar-vencidos')->hourly()->withoutOverlapping();
Schedule::command('boletos:varrer-inter')->everyTwoHours()->withoutOverlapping();
Schedule::command('financeiro:conferir-saldos')->twiceDailyAt(8, 19, 25)->withoutOverlapping();

\Illuminate\Support\Facades\Schedule::command('queue:work --stop-when-empty --max-time=50')
    ->everyMinute()
    ->withoutOverlapping();
