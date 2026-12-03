<?php

namespace Tests\Unit;

use App\Jobs\ExportBackupJob;
use App\Jobs\ImportDapodikJob;
use App\Jobs\ProsesAkunMassalJob;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use ReflectionClass;
use Tests\TestCase;

class QueueDanSchedulerConfigTest extends TestCase
{
    /**
     * @return list<class-string>
     */
    private function semuaKelasJob(): array
    {
        $hasil = [];

        foreach (glob(app_path('Jobs/*.php')) ?: [] as $berkas) {
            $kelas = 'App\\Jobs\\'.pathinfo($berkas, PATHINFO_FILENAME);
            if (class_exists($kelas) && is_subclass_of($kelas, ShouldQueue::class)) {
                $hasil[] = $kelas;
            }
        }

        sort($hasil);

        return $hasil;
    }

    public function test_retry_after_antrean_database_lebih_besar_dari_timeout_job_terbesar(): void
    {
        $jobClasses = $this->semuaKelasJob();
        $this->assertNotEmpty($jobClasses);

        $maxTimeout = 0;
        foreach ($jobClasses as $kelas) {
            $rc = new ReflectionClass($kelas);
            $defaults = $rc->getDefaultProperties();
            $timeout = (int) ($defaults['timeout'] ?? 0);
            if ($timeout > $maxTimeout) {
                $maxTimeout = $timeout;
            }
        }

        $retryAfter = (int) config('queue.connections.database.retry_after');

        $this->assertGreaterThan(
            $maxTimeout,
            $retryAfter,
            "config('queue.connections.database.retry_after') ({$retryAfter}s) wajib lebih besar dari \$timeout job terbesar ({$maxTimeout}s)."
        );
    }

    public function test_seluruh_job_mendefinisikan_tries_dan_kebijakan_retry_eksplisit(): void
    {
        $nonIdempoten = [
            ExportBackupJob::class,
            ImportDapodikJob::class,
            ProsesAkunMassalJob::class,
        ];

        foreach ($this->semuaKelasJob() as $kelas) {
            $rc = new ReflectionClass($kelas);
            $defaults = $rc->getDefaultProperties();

            $this->assertTrue(
                $rc->hasProperty('tries') && $rc->getProperty('tries')->getDeclaringClass()->getName() === $kelas,
                "{$kelas} wajib mendefinisikan properti \$tries secara eksplisit."
            );

            $tries = (int) ($defaults['tries'] ?? 0);
            $this->assertGreaterThanOrEqual(1, $tries, "{$kelas}::\$tries minimal 1.");

            if ($tries > 1) {
                $this->assertTrue(
                    $rc->hasProperty('backoff') && $rc->getProperty('backoff')->getDeclaringClass()->getName() === $kelas,
                    "{$kelas} (tries={$tries}) wajib mendefinisikan \$backoff."
                );
                $backoff = $defaults['backoff'] ?? null;
                $validBackoff = (is_int($backoff) && $backoff > 0)
                    || (is_array($backoff) && $backoff !== [] && min($backoff) > 0);
                $this->assertTrue($validBackoff, "{$kelas}::\$backoff harus bernilai positif.");
            }

            if (in_array($kelas, $nonIdempoten, true)) {
                $this->assertSame(1, $tries, "{$kelas} tidak idempoten sehingga \$tries harus 1.");
                $this->assertTrue(
                    $rc->hasMethod('failed') && $rc->getMethod('failed')->isPublic(),
                    "{$kelas} tidak idempoten sehingga wajib memiliki metode public failed()."
                );
            }
        }
    }

    public function test_jadwal_backup_dan_tka_refresh_memakai_without_overlapping_dengan_batas_eksplisit(): void
    {
        $schedule = app(Schedule::class);
        $events = collect($schedule->events());

        foreach (['simantap:backup', 'tka:refresh'] as $perintah) {
            /** @var Event|null $event */
            $event = $events->first(fn (Event $e): bool => str_contains((string) $e->command, $perintah));
            $this->assertNotNull($event, "Perintah terjadwal {$perintah} tidak ditemukan di routes/console.php.");
            $this->assertTrue($event->withoutOverlapping, "{$perintah} wajib memakai withoutOverlapping().");
            $this->assertGreaterThan(0, (int) $event->expiresAt, "{$perintah} wajib punya masa kedaluwarsa positif.");
            $this->assertLessThan(
                1440,
                (int) $event->expiresAt,
                "{$perintah} tidak boleh memakai masa kedaluwarsa bawaan 24 jam (1440 menit)."
            );
        }
    }
}
