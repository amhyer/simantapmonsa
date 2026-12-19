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

    protected function setUp(): void
    {
        parent::setUp();
        RoleTaskSummaryService::flushSchemaMemo();
    }

    protected function tearDown(): void
    {
        RoleTaskSummaryService::flushSchemaMemo();
        parent::tearDown();
    }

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

        $this->assertSame([], $service->notificationsFor($guru));
        $service->forgetFor($guru);
        RoleTaskSummaryService::flushSchemaMemo();
        $this->assertSame([], $service->notificationsFor($guru));

        Log::shouldHaveReceived('warning')->once();

        $this->travel(301)->seconds();
        $service->forgetFor($guru);
        RoleTaskSummaryService::flushSchemaMemo();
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

        Cache::shouldReceive('remember')
            ->once()
            ->andReturnUsing(static fn (string $k, mixed $ttl, \Closure $cb) => $cb());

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

    /**
     * Hanya 5 probe Kelas C (percobaan format tanggal berurutan / operasi best-effort protokol)
     * yang diizinkan memiliki blok catch kosong di seluruh app/.
     *
     * @var array<string, string>
     */
    private const ALLOWLIST_CATCH_KOSONG = [
        'app/Console/Commands/PresensiMesinBridgeCommand.php:mulaiDefault' => 'Kelas B (menunggu 2b-B): Carbon\Exceptions\InvalidFormatException saat state tanggal bridge rusak.',
        'app/Console/Commands/PresensiMesinSyncCommand.php:mulaiDefault' => 'Kelas B (menunggu 2b-B): Carbon\Exceptions\InvalidFormatException saat nilai cache sinkron terakhir rusak.',
        'app/Http/Controllers/Admin/PresensiMesinImportController.php:tesKoneksi' => 'Kelas B (menunggu 2b-B): RuntimeException atau Throwable saat pembacaan rentang waktu mesin gagal.',
        'app/Http/Controllers/Guru/KehadiranController.php:store' => 'Kelas B (menunggu 2b-B): Google\Service\Exception atau RuntimeException saat sinkronisasi Google Sheets gagal.',
        'app/Http/Controllers/SuperAdmin/PlatformMonitoringController.php:index' => 'Kelas B (menunggu 2b-B): League\Flysystem\FilesystemException atau RuntimeException saat membaca disk backup tenant.',
        'app/Http/Controllers/SuperAdmin/PlatformSystemController.php:resolveDatabaseSizeLabel' => 'Kelas B (menunggu 2b-B): Illuminate\Database\QueryException atau ErrorException saat mengukur ukuran database.',
        'app/Http/Controllers/Tka/TkaAssessmentController.php:store' => 'Kelas B (menunggu 2b-B): Illuminate\Database\QueryException atau RuntimeException pada analitik opsional TKA.',
        'app/Models/Siswa.php:booted' => 'Kelas C: RuntimeException dari Grammar::compileJsonContains atau Illuminate\Database\QueryException saat JSON tidak didukung.',
        'app/Services/Backup/EraporXspBackupService.php:restoreFromXsp' => 'Kelas B (menunggu 2b-B): Illuminate\Database\QueryException saat pencatatan log aktivitas pasca-restore gagal.',
        'app/Services/Elearning/ElearningFileService.php:deleteQuietly' => 'Kelas B (menunggu 2b-B): League\Flysystem\FilesystemException atau RuntimeException saat menghapus berkas lama.',
        'app/Services/GoogleSheetsService.php:clearSheet' => 'Kelas C: Google\Service\Exception atau Exception saat batchUpdate dipanggil pada sheet kosong.',
        'app/Services/MesinPresensi/AttendanceDatabaseReader.php:parseWaktu' => 'Kelas C: Carbon\Exceptions\InvalidFormatException saat mencoba daftar format tanggal mesin secara berurutan.',
        'app/Services/MesinPresensi/PresensiMesinFileParser.php:parseDateTimeCell' => 'Kelas C: Carbon\Exceptions\InvalidFormatException saat mencoba daftar format tanggal sel berkas secara berurutan.',
        'app/Services/MesinPresensi/TcpAttendanceReader.php:abaikanBalasanTcp' => 'Kelas C: RuntimeException saat balasan paket TCP best-effort tidak tersedia atau timeout.',
    ];

    /**
     * @return array<string, list<string>>
     */
    private function pindaiCatchKosongPerMetode(): array
    {
        $temuanPerKunci = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path()));

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $tokens = token_get_all((string) file_get_contents($file->getPathname()));
            $jumlah = count($tokens);
            $metodeAktif = '__file__';
            $kedalamanKurung = 0;
            $tumpukanMetode = [];

            for ($i = 0; $i < $jumlah; $i++) {
                $tok = $tokens[$i];

                if (is_array($tok) && $tok[0] === T_FUNCTION) {
                    $k = $i + 1;
                    while ($k < $jumlah && is_array($tokens[$k]) && $tokens[$k][0] === T_WHITESPACE) {
                        $k++;
                    }
                    if ($k < $jumlah && $tokens[$k] === '&') {
                        $k++;
                        while ($k < $jumlah && is_array($tokens[$k]) && $tokens[$k][0] === T_WHITESPACE) {
                            $k++;
                        }
                    }
                    if ($k < $jumlah && is_array($tokens[$k]) && $tokens[$k][0] === T_STRING) {
                        $namaFungsi = $tokens[$k][1];
                        $m = $k + 1;
                        $kurungParam = 0;
                        while ($m < $jumlah) {
                            if ($tokens[$m] === '(') {
                                $kurungParam++;
                            } elseif ($tokens[$m] === ')') {
                                $kurungParam--;
                            } elseif ($kurungParam === 0 && ($tokens[$m] === '{' || $tokens[$m] === ';')) {
                                break;
                            }
                            $m++;
                        }
                        if ($m < $jumlah && $tokens[$m] === '{') {
                            $tumpukanMetode[] = ['nama' => $namaFungsi, 'kedalamanMasuk' => $kedalamanKurung + 1];
                        }
                    }
                }

                if ($tok === '{' || (is_array($tok) && in_array($tok[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                    $kedalamanKurung++;
                    $puncak = end($tumpukanMetode);
                    if ($puncak !== false && $puncak['kedalamanMasuk'] === $kedalamanKurung) {
                        $metodeAktif = $puncak['nama'];
                    }
                } elseif ($tok === '}') {
                    $puncak = end($tumpukanMetode);
                    if ($puncak !== false && $puncak['kedalamanMasuk'] === $kedalamanKurung) {
                        array_pop($tumpukanMetode);
                        $puncakBaru = end($tumpukanMetode);
                        $metodeAktif = $puncakBaru !== false ? $puncakBaru['nama'] : '__class__';
                    }
                    $kedalamanKurung--;
                }

                if (! is_array($tok) || $tok[0] !== T_CATCH) {
                    continue;
                }

                $barisCatch = $tok[2];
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
                    $kunci = "{$relatif}:{$metodeAktif}";
                    $temuanPerKunci[$kunci][] = "L{$barisCatch} (".trim($tipeCatch).')';
                }
            }
        }

        ksort($temuanPerKunci);

        return $temuanPerKunci;
    }

    /**
     * @param  array<string, string>  $allowlist
     * @param  array<string, list<string>>  $temuanPerKunci
     * @return list<string>
     */
    private static function validasiAllowlistCatchKosong(array $allowlist, array $temuanPerKunci): array
    {
        $masalah = [];

        foreach ($allowlist as $kunci => $alasan) {
            if (preg_match('/^app\/[A-Za-z0-9_\/]+\.php:[A-Za-z0-9_]+$/', $kunci) !== 1) {
                $masalah[] = "Format kunci allowlist tidak valid (wajib file:metode): {$kunci}";
            }
            if (trim($alasan) === '' || preg_match('/\b[A-Za-z0-9_\\\\]*(Exception|Error|Throwable)\b/', $alasan) !== 1) {
                $masalah[] = "Alasan allowlist wajib menyebut jenis eksepsi yang diharapkan: {$kunci}";
            }
        }

        foreach ($temuanPerKunci as $kunci => $daftarLokasi) {
            if (! array_key_exists($kunci, $allowlist)) {
                $masalah[] = "Catch kosong di luar allowlist: {$kunci} [".implode(', ', $daftarLokasi).']';
            } elseif (count($daftarLokasi) > 1) {
                $masalah[] = "Metode memiliki lebih dari satu catch kosong tanpa pemisahan eksplisit: {$kunci} [".implode(', ', $daftarLokasi).']';
            }
        }

        foreach (array_keys($allowlist) as $kunci) {
            if (! array_key_exists($kunci, $temuanPerKunci)) {
                $masalah[] = "Entri allowlist basi (catch kosong sudah tidak ada, hapus dari allowlist): {$kunci}";
            }
        }

        return $masalah;
    }

    public function test_tidak_ada_catch_kosong_di_luar_allowlist_dan_tidak_ada_entri_allowlist_basi(): void
    {
        $temuanPerKunci = $this->pindaiCatchKosongPerMetode();
        $masalah = self::validasiAllowlistCatchKosong(self::ALLOWLIST_CATCH_KOSONG, $temuanPerKunci);

        $this->assertSame([], $masalah, implode("\n", $masalah));
        $this->assertCount(14, $temuanPerKunci);
    }

    public function test_validator_allowlist_menolak_entri_basi_dan_alasan_tanpa_jenis_eksepsi(): void
    {
        $masalahBasi = self::validasiAllowlistCatchKosong(
            ['app/Services/ContohLama.php:metodeSudahDiperbaiki' => 'RuntimeException pada jalur lama.'],
            [],
        );
        $this->assertNotEmpty($masalahBasi);
        $this->assertStringContainsString('Entri allowlist basi', $masalahBasi[0]);

        $masalahTanpaEksepsi = self::validasiAllowlistCatchKosong(
            ['app/Services/Contoh.php:metode' => 'Abaikan saja bila gagal.'],
            ['app/Services/Contoh.php:metode' => ['L10 (\Throwable)']],
        );
        $this->assertNotEmpty($masalahTanpaEksepsi);
        $this->assertStringContainsString('wajib menyebut jenis eksepsi', $masalahTanpaEksepsi[0]);
    }
}
