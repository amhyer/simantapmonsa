<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Navigation\RoleTaskSummaryService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

class RoleTaskSummaryLoggingTest extends TestCase
{
    use RefreshDatabase;

    private function buatTenant(): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'UPT SPF SDN Uji Logging Navigasi',
            'npsn' => '40399001',
            'subdomain' => 'sdn-uji-log-nav',
            'paket' => 'standar',
            'aktif' => true,
            'status_pendaftaran' => 'disetujui',
            'email_verified_at' => now(),
        ]);
    }

    private function buatQueryExceptionDenganPii(): QueryException
    {
        $pdoException = new \PDOException('SQLSTATE[42P01]: Undefined table untuk Budi Rahasia NIS 99887766');
        $pdoException->errorInfo = ['42P01', 7, 'ERROR: relation does not exist'];

        return new QueryException(
            'pgsql',
            'select * from siswa where nama_peserta_didik = ? and nis = ? and email = ?',
            ['Budi Rahasia', '99887766', 'budi.rahasia@sekolah.test'],
            $pdoException,
        );
    }

    /**
     * @return array<string, array{peran: string, bagian: string, tabelGagal: string, tabelDiabaikan: ?string}>
     */
    public static function jalurKegagalanProvider(): array
    {
        return [
            'super_admin' => [
                'peran' => 'super_admin',
                'bagian' => 'super_admin',
                'tabelGagal' => 'school_support_tickets',
                'tabelDiabaikan' => null,
            ],
            'admin_platform_notifications' => [
                'peran' => 'admin',
                'bagian' => 'admin_platform_notifications',
                'tabelGagal' => 'platform_notifications',
                'tabelDiabaikan' => 'siswa',
            ],
            'admin_validasi_data' => [
                'peran' => 'admin',
                'bagian' => 'admin_validasi_data',
                'tabelGagal' => 'siswa',
                'tabelDiabaikan' => 'platform_notifications',
            ],
            'guru' => [
                'peran' => 'guru',
                'bagian' => 'guru',
                'tabelGagal' => 'kelas_digital_pengumpulan',
                'tabelDiabaikan' => null,
            ],
            'siswa' => [
                'peran' => 'siswa',
                'bagian' => 'siswa',
                'tabelGagal' => 'siswa',
                'tabelDiabaikan' => null,
            ],
            'kepsek' => [
                'peran' => 'kepsek',
                'bagian' => 'kepsek',
                'tabelGagal' => 'perangkat_pembelajaran',
                'tabelDiabaikan' => null,
            ],
        ];
    }

    #[DataProvider('jalurKegagalanProvider')]
    public function test_kegagalan_tiap_jalur_mencatat_log_peringatan_tanpa_pii_dan_tetap_mengembalikan_array_kosong(
        string $peran,
        string $bagian,
        string $tabelGagal,
        ?string $tabelDiabaikan,
    ): void {
        $tenant = $this->buatTenant();
        $expectedTenantId = $peran === 'super_admin' ? null : $tenant->id;

        $atributUser = [
            'nama_lengkap' => 'Siti Rahasia PII',
            'nama_pengguna' => 'pii_user_19876543',
            'email' => 'siti.rahasia@sekolah.test',
            'nip' => '198701012010012001',
            'tenant_id' => $expectedTenantId,
        ];

        $user = match ($peran) {
            'super_admin' => User::factory()->superAdmin()->create($atributUser),
            'admin' => User::factory()->admin()->create($atributUser),
            'guru' => User::factory()->guru()->create($atributUser),
            'siswa' => User::factory()->siswa()->create($atributUser),
            'kepsek' => User::factory()->kepsek()->create($atributUser),
        };

        $exception = $this->buatQueryExceptionDenganPii();

        Log::spy();

        if ($tabelDiabaikan !== null) {
            Schema::shouldReceive('hasTable')->with($tabelDiabaikan)->andReturn(false);
        }
        Schema::shouldReceive('hasTable')->with($tabelGagal)->once()->andThrow($exception);

        $hasil = app(RoleTaskSummaryService::class)->notificationsFor($user);

        $this->assertSame([], $hasil);

        $sampelPii = [
            'Budi Rahasia',
            '99887766',
            'budi.rahasia@sekolah.test',
            'Siti Rahasia PII',
            'pii_user_19876543',
            'siti.rahasia@sekolah.test',
            '198701012010012001',
        ];

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(function (string $message, array $context) use ($bagian, $expectedTenantId, $sampelPii): bool {
                if ($message !== 'Gagal memuat ringkasan tugas navigasi.') {
                    return false;
                }

                if (($context['bagian'] ?? null) !== $bagian) {
                    return false;
                }

                if (($context['exception'] ?? null) !== QueryException::class) {
                    return false;
                }

                if (! is_string($context['file'] ?? null) || $context['file'] === '' || str_contains($context['file'], '/') || str_contains($context['file'], '\\')) {
                    return false;
                }

                if (! is_int($context['line'] ?? null) || $context['line'] <= 0) {
                    return false;
                }

                if (($context['sqlstate'] ?? null) !== '42P01') {
                    return false;
                }

                if (($context['tenant_id'] ?? null) !== $expectedTenantId) {
                    return false;
                }

                $terserialisasi = (string) json_encode([$message, $context]);
                foreach ($sampelPii as $pii) {
                    if (str_contains($terserialisasi, $pii)) {
                        return false;
                    }
                }

                return true;
            });
    }

    public function test_log_kegagalan_dibatasi_throttle_pada_jalur_panas_dan_kembali_mencatat_setelah_ttl(): void
    {
        $tenant = $this->buatTenant();
        $guru = User::factory()->guru()->create(['tenant_id' => $tenant->id]);
        $exception = $this->buatQueryExceptionDenganPii();

        Log::spy();
        Schema::shouldReceive('hasTable')
            ->with('kelas_digital_pengumpulan')
            ->times(3)
            ->andThrow($exception);

        $service = app(RoleTaskSummaryService::class);

        // Dua panggilan beruntun pada jendela throttle hanya menulis satu log.
        $this->assertSame([], $service->notificationsFor($guru));
        $this->assertSame([], $service->notificationsFor($guru));

        Log::shouldHaveReceived('warning')->once();

        // Setelah melewati TTL throttle (300 detik), kegagalan berikutnya kembali dicatat.
        $this->travel(301)->seconds();
        $this->assertSame([], $service->notificationsFor($guru));

        Log::shouldHaveReceived('warning')->twice();
    }

    public function test_kegagalan_cache_saat_throttle_tetap_mencatat_log_dan_tidak_memicu_eksepsi(): void
    {
        $tenant = $this->buatTenant();
        $guru = User::factory()->guru()->create([
            'tenant_id' => $tenant->id,
            'nama_lengkap' => 'Siti Rahasia Cache',
            'email' => 'cache.rahasia@sekolah.test',
        ]);
        $exception = $this->buatQueryExceptionDenganPii();

        Log::spy();
        Schema::shouldReceive('hasTable')
            ->with('kelas_digital_pengumpulan')
            ->once()
            ->andThrow($exception);

        Cache::shouldReceive('add')
            ->once()
            ->andThrow(new \RuntimeException('Koneksi database cache terputus untuk Siti Rahasia Cache'));

        $hasil = app(RoleTaskSummaryService::class)->notificationsFor($guru);

        $this->assertSame([], $hasil);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(function (string $message, array $context) use ($tenant): bool {
                if ($message !== 'Gagal memuat ringkasan tugas navigasi.') {
                    return false;
                }

                if (($context['bagian'] ?? null) !== 'guru') {
                    return false;
                }

                if (($context['exception'] ?? null) !== QueryException::class) {
                    return false;
                }

                if (($context['cache_exception'] ?? null) !== \RuntimeException::class) {
                    return false;
                }

                if (($context['tenant_id'] ?? null) !== $tenant->id) {
                    return false;
                }

                $terserialisasi = (string) json_encode([$message, $context]);
                foreach (['Budi Rahasia', '99887766', 'Siti Rahasia Cache', 'cache.rahasia@sekolah.test', 'Koneksi database cache terputus'] as $terlarang) {
                    if (str_contains($terserialisasi, $terlarang)) {
                        return false;
                    }
                }

                return true;
            });
    }

    public function test_tidak_ada_catch_kosong_di_role_task_summary_dan_batas_total_app_tidak_bertambah(): void
    {
        $temuanSemua = [];
        $temuanThrowable = [];
        $temuanRoleSummary = [];

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path()));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $tokens = token_get_all((string) file_get_contents($file->getPathname()));
            $jumlah = count($tokens);

            for ($i = 0; $i < $jumlah; $i++) {
                if (! is_array($tokens[$i]) || $tokens[$i][0] !== T_CATCH) {
                    continue;
                }

                $barisCatch = $tokens[$i][2];
                $j = $i + 1;
                $kurung = 0;
                $tipeCatch = '';

                while ($j < $jumlah) {
                    $token = $tokens[$j];
                    if ($token === '(') {
                        $kurung++;
                    } elseif ($token === ')') {
                        $kurung--;
                        if ($kurung === 0) {
                            $j++;
                            break;
                        }
                    } elseif ($kurung > 0) {
                        $tipeCatch .= is_array($token) ? $token[1] : $token;
                    }
                    $j++;
                }

                while ($j < $jumlah && is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $j++;
                }

                if ($j >= $jumlah || $tokens[$j] !== '{') {
                    continue;
                }

                $j++;
                $adaKode = false;
                $kedalaman = 1;

                while ($j < $jumlah && $kedalaman > 0) {
                    $token = $tokens[$j];
                    if ($token === '{') {
                        $kedalaman++;
                        $adaKode = true;
                    } elseif ($token === '}') {
                        $kedalaman--;
                    } elseif (! is_array($token) || ! in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                        $adaKode = true;
                    }
                    $j++;
                }

                if (! $adaKode) {
                    $relatif = str_replace('\\', '/', ltrim(substr($file->getPathname(), strlen(base_path())), '/\\'));
                    $entri = "{$relatif}:{$barisCatch} (".trim($tipeCatch).')';
                    $temuanSemua[] = $entri;

                    if (str_contains($tipeCatch, 'Throwable')) {
                        $temuanThrowable[] = $entri;
                    }

                    if ($relatif === 'app/Services/Navigation/RoleTaskSummaryService.php') {
                        $temuanRoleSummary[] = $entri;
                    }
                }
            }
        }

        $this->assertSame(
            [],
            $temuanRoleSummary,
            'RoleTaskSummaryService tidak boleh memiliki blok catch kosong: '.implode(', ', $temuanRoleSummary)
        );

        $this->assertLessThanOrEqual(
            19,
            count($temuanThrowable),
            'Jumlah catch (Throwable) kosong di app/ tidak boleh melebihi batas 19 (turun dari 24): '.implode(', ', $temuanThrowable)
        );

        $this->assertLessThanOrEqual(
            20,
            count($temuanSemua),
            'Jumlah total catch kosong di app/ tidak boleh melebihi batas 20 (turun dari 25): '.implode(', ', $temuanSemua)
        );
    }
}
