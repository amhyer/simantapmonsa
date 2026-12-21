<?php

use App\Services\CbtExamService;
use App\Services\Tryout\TryoutFinalizeService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('simantap:backup --per-tenant')
    ->dailyAt('02:00')
    ->withoutOverlapping(60)
    ->when(fn () => (bool) config('simantap.multi_tenant_enabled', false));

Schedule::command('simantap:backup')
    ->dailyAt('02:00')
    ->withoutOverlapping(60)
    ->when(fn () => ! (bool) config('simantap.multi_tenant_enabled', false));
Schedule::command('dapodik:auto-sync')->hourly()->withoutOverlapping();
Schedule::command('exam:preflight')->dailyAt('05:00')->withoutOverlapping();
Schedule::command('tka:refresh')->everySixHours()->withoutOverlapping(15);
Schedule::command('menu:usage-prune')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('tenants:send-expiry-reminders')->dailyAt('07:30')->withoutOverlapping();

// Menilai jawaban tersimpan walau browser siswa ditutup/terputus.
Artisan::command('cbt:finalize-expired', function () {
    $count = app(CbtExamService::class)->finalizeExpired();
    $this->info("CBT: {$count} percobaan kedaluwarsa difinalisasi.");
})->purpose('Finalisasi CBT yang melewati deadline server');

Schedule::command('cbt:finalize-expired')
    ->everyMinute()->withoutOverlapping()
    ->when(fn () => config('simantap.cbt_enabled', false));

Artisan::command('tryout:finalize-expired', function () {
    $count = app(TryoutFinalizeService::class)->finalizeExpired();
    $this->info("Tryout: {$count} percobaan kedaluwarsa difinalisasi.");
})->purpose('Finalisasi Tryout yang melewati batas waktu server');

Schedule::command('tryout:finalize-expired')
    ->everyMinute()->withoutOverlapping();

// Pembersihan rutin tabel sistem antrean & token reset sandi kedaluwarsa.
Schedule::command('queue:prune-failed --hours=168')->daily()->withoutOverlapping();
Schedule::command('queue:prune-batches --hours=48')->daily()->withoutOverlapping();
Schedule::command('auth:clear-resets')->hourly()->withoutOverlapping();
