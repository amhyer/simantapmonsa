<?php

namespace Tests\Feature;

use App\Jobs\TarikSemuaPresensiJob;
use App\Models\PresensiPegawai;
use App\Models\SekolahSettings;
use App\Models\User;
use App\Services\MesinPresensi\AttendanceDatabaseReader;
use App\Services\MesinPresensi\PresensiMesinPullService;
use App\Services\PresensiMesinService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class PresensiMesinTarikTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<array{nik: string, waktu: Carbon, jenis: string}>  $scans
     */
    private function readerDenganScan(array $scans): void
    {
        $this->mock(AttendanceDatabaseReader::class, function ($mock) use ($scans) {
            $mock->shouldReceive('baca')->once()->andReturn($scans);
            $mock->shouldReceive('status')->andReturn([
                'ok' => true,
                'pesan' => 'Database berhasil dibaca.',
                'path' => 'D:\\ZKTime\\bin\\att2000.mdb',
                'engine' => 'powershell',
                'jumlah_pegawai' => 10,
                'jumlah_scan' => 100,
            ]);
        });
    }

    public function test_tarik_langsung_membuat_presensi_mesin(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create([
            'nama_lengkap' => 'Amirullah',
            'nik' => '7309082109930003',
        ]);

        $this->readerDenganScan([
            ['nik' => '7309082109930003', 'waktu' => Carbon::parse('2026-06-01 06:55:00'), 'jenis' => 'masuk'],
            ['nik' => '7309082109930003', 'waktu' => Carbon::parse('2026-06-01 14:10:00'), 'jenis' => 'pulang'],
            ['nik' => '7309082109930003', 'waktu' => Carbon::parse('2026-06-02 07:25:00'), 'jenis' => 'masuk'],
            ['nik' => '7309082109930003', 'waktu' => Carbon::parse('2026-06-02 14:05:00'), 'jenis' => 'pulang'],
        ]);

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.tarik'), [
                'dari' => '2026-06-01',
                'sampai' => '2026-06-02',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $pertama = PresensiPegawai::where('user_id', $guru->id)->whereDate('tanggal', '2026-06-01')->firstOrFail();
        $this->assertSame('mesin', $pertama->metode);
        $this->assertSame('hadir', $pertama->status);
        $this->assertSame('06:55:00', $pertama->waktu_masuk->format('H:i:s'));
        $this->assertSame('14:10:00', $pertama->waktu_pulang->format('H:i:s'));

        $kedua = PresensiPegawai::where('user_id', $guru->id)->whereDate('tanggal', '2026-06-02')->firstOrFail();
        $this->assertSame('terlambat', $kedua->status);
        $this->assertSame('07:25:00', $kedua->waktu_masuk->format('H:i:s'));
    }

    public function test_tarik_terlambat_mencatat_perubahan_kehadiran(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create([
            'nama_lengkap' => 'Guru Terlambat',
            'nik' => '7309082109930003',
        ]);

        $this->readerDenganScan([
            ['nik' => '7309082109930003', 'waktu' => Carbon::parse('2026-06-01 07:25:00'), 'jenis' => 'masuk'],
            ['nik' => '7309082109930003', 'waktu' => Carbon::parse('2026-06-01 14:05:00'), 'jenis' => 'pulang'],
        ]);

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.tarik'), [
                'dari' => '2026-06-01',
                'sampai' => '2026-06-02',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('presensi_pegawai', [
            'user_id' => $guru->id,
            'status' => 'terlambat',
            'metode' => 'mesin',
        ]);

        $this->assertDatabaseHas('aktivitas', [
            'guru_id' => $admin->id,
            'jenis' => 'kehadiran',
        ]);
    }

    public function test_tarik_menghormati_koreksi_manual_dan_status_izin(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create([
            'nama_lengkap' => 'Guru Manual',
            'nik' => '7309082109930003',
        ]);

        PresensiPegawai::forceCreate([
            'user_id' => $guru->id,
            'tanggal' => '2026-06-01',
            'status' => 'hadir',
            'waktu_masuk' => '2026-06-01 08:00:00',
            'waktu_pulang' => '2026-06-01 14:00:00',
            'metode' => 'admin',
            'alasan_koreksi' => 'Koreksi manual.',
        ]);

        PresensiPegawai::create([
            'user_id' => $guru->id,
            'tanggal' => '2026-06-02',
            'status' => 'izin',
            'metode' => 'admin',
        ]);

        $this->readerDenganScan([
            ['nik' => '7309082109930003', 'waktu' => Carbon::parse('2026-06-01 06:00:00'), 'jenis' => 'masuk'],
            ['nik' => '7309082109930003', 'waktu' => Carbon::parse('2026-06-02 06:00:00'), 'jenis' => 'masuk'],
        ]);

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.tarik'), [
                'dari' => '2026-06-01',
                'sampai' => '2026-06-02',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $manual = PresensiPegawai::where('user_id', $guru->id)->whereDate('tanggal', '2026-06-01')->firstOrFail();
        $this->assertSame('admin', $manual->metode);
        $this->assertSame('08:00:00', $manual->waktu_masuk->format('H:i:s'));

        $izin = PresensiPegawai::where('user_id', $guru->id)->whereDate('tanggal', '2026-06-02')->firstOrFail();
        $this->assertSame('izin', $izin->status);
        $this->assertNull($izin->waktu_masuk);
    }

    public function test_tarik_menolak_rentang_lebih_dari_31_hari(): void
    {
        $admin = User::factory()->admin()->create();

        $this->mock(AttendanceDatabaseReader::class, function ($mock) {
            $mock->shouldReceive('baca')->never();
        });

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.tarik'), [
                'dari' => '2026-05-01',
                'sampai' => '2026-06-30',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('dari');
    }

    public function test_tarik_gagal_baca_database_dicatat_di_log_background(): void
    {
        $admin = User::factory()->admin()->create();

        $this->mock(AttendanceDatabaseReader::class, function ($mock) {
            $mock->shouldReceive('baca')->once()->andThrow(new RuntimeException('Database terkunci.'));
        });

        Log::spy();

        // Driver queue sync: job berjalan inline; kegagalan baca kini
        // dicatat di log background, bukan flash error sinkron.
        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.tarik'), [
                'dari' => '2026-06-01',
                'sampai' => '2026-06-02',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseCount('presensi_pegawai', 0);
        Log::shouldHaveReceived('error');
    }

    public function test_tarik_tanpa_scan_tetap_berhasil(): void
    {
        $admin = User::factory()->admin()->create();

        $this->readerDenganScan([]);

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.tarik'), [
                'dari' => '2026-06-01',
                'sampai' => '2026-06-02',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseCount('presensi_pegawai', 0);
    }

    public function test_tes_koneksi_mengembalikan_status_json(): void
    {
        $admin = User::factory()->admin()->create();

        $this->mock(AttendanceDatabaseReader::class, function ($mock) {
            $mock->shouldReceive('status')->once()->andReturn([
                'ok' => true,
                'pesan' => 'Database berhasil dibaca.',
                'path' => 'D:\\ZKTime\\bin\\att2000.mdb',
                'engine' => 'powershell',
                'jumlah_pegawai' => 10,
                'jumlah_scan' => 100,
            ]);
            $mock->shouldReceive('rentang')->once()->andReturn([
                'min' => Carbon::parse('2026-06-01'),
                'maks' => Carbon::parse('2026-06-02'),
            ]);
        });

        $this->actingAs($admin)
            ->postJson(route('admin.presensi.mesin.tes'))
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'engine' => 'powershell',
                'jumlah_pegawai' => 10,
            ]);
    }

    public function test_tarik_semua_dijadwalkan_lewat_queue_bukan_sinkron(): void
    {
        Bus::fake();

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.tarik.semua'))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        Bus::assertDispatched(TarikSemuaPresensiJob::class);
        $this->assertDatabaseCount('presensi_pegawai', 0);

        // Job di-fake tidak melepas lock; bersihkan untuk test berikutnya.
        Cache::flush();
    }

    public function test_tarik_semua_menolak_permintaan_ganda_saat_lock_aktif(): void
    {
        Bus::fake();

        $admin = User::factory()->admin()->create();
        $lock = Cache::lock(TarikSemuaPresensiJob::KUNCI_LOCK, TarikSemuaPresensiJob::TTL_LOCK);
        $this->assertTrue($lock->acquire());

        try {
            $this->actingAs($admin)
                ->post(route('admin.presensi.mesin.tarik.semua'))
                ->assertRedirect()
                ->assertSessionHasErrors('mesin');

            Bus::assertNotDispatched(TarikSemuaPresensiJob::class);
        } finally {
            $lock->forceRelease();
        }
    }

    public function test_job_tarik_semua_memproses_seluruh_rentang_scan(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->guru()->create(['nama_lengkap' => 'Amirullah', 'nik' => '0000000002']);

        $this->mock(AttendanceDatabaseReader::class, function ($mock) {
            $mock->shouldReceive('rentang')->once()->andReturn([
                'min' => Carbon::parse('2026-06-01'),
                'maks' => Carbon::parse('2026-07-31'),
            ]);
            $mock->shouldReceive('engine')->andReturn('powershell');
            $mock->shouldReceive('baca')->twice()->andReturn([
                ['nik' => '0000000002', 'waktu' => Carbon::parse('2026-06-01 06:55:00'), 'jenis' => 'masuk'],
                ['nik' => '0000000002', 'waktu' => Carbon::parse('2026-06-01 14:10:00'), 'jenis' => 'pulang'],
            ]);
        });

        (new TarikSemuaPresensiJob($admin->id, $admin->tenant_id))->handle(
            app(AttendanceDatabaseReader::class),
            app(PresensiMesinService::class),
            app(PresensiMesinPullService::class),
        );

        $this->assertDatabaseCount('presensi_pegawai', 1);
    }

    public function test_job_tarik_semua_menangani_kegagalan_membaca_tanpa_melempar(): void
    {
        $admin = User::factory()->admin()->create();

        $this->mock(AttendanceDatabaseReader::class, function ($mock) {
            $mock->shouldReceive('rentang')->once()->andThrow(new RuntimeException('Database terkunci.'));
        });

        (new TarikSemuaPresensiJob($admin->id, $admin->tenant_id))->handle(
            app(AttendanceDatabaseReader::class),
            app(PresensiMesinService::class),
            app(PresensiMesinPullService::class),
        );

        $this->assertDatabaseCount('presensi_pegawai', 0);
    }

    public function test_job_tarik_semua_tanpa_scan_tidak_membuat_data(): void
    {
        $admin = User::factory()->admin()->create();

        $this->mock(AttendanceDatabaseReader::class, function ($mock) {
            $mock->shouldReceive('rentang')->once()->andReturn([
                'min' => null,
                'maks' => null,
            ]);
        });

        (new TarikSemuaPresensiJob($admin->id, $admin->tenant_id))->handle(
            app(AttendanceDatabaseReader::class),
            app(PresensiMesinService::class),
            app(PresensiMesinPullService::class),
        );

        $this->assertDatabaseCount('presensi_pegawai', 0);
    }

    public function test_halaman_tarik_semua_lewat_get_diarahkan_ke_import(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.presensi.mesin.tarik.semua.form'))
            ->assertRedirect(route('admin.presensi.mesin.index'))
            ->assertSessionHas('warning');
    }

    public function test_baca_menggunakan_engine_tcp_mengembalikan_data_via_fallback(): void
    {
        $tmpMdb = sys_get_temp_dir().DIRECTORY_SEPARATOR.'att2000-test-'.uniqid('', true).'.mdb';
        file_put_contents($tmpMdb, 'stub-mdb');

        try {
            config([
                'presensi.mesin_db_path' => $tmpMdb,
                'presensi.mesin_db_engine' => 'tcp',
                'presensi.mesin_db_tcp_host' => '127.0.0.1',
                'presensi.mesin_db_tcp_port' => 59999,
                'presensi.mesin_db_timeout' => 1,
            ]);

            $reader = new class(app(PresensiMesinService::class)) extends AttendanceDatabaseReader
            {
                protected function bacaMentah(string $path, string $engine, ?Carbon $dari = null, ?Carbon $sampai = null): array
                {
                    return [
                        'scans' => [
                            ['nik' => '7309082109930003', 'waktu' => '2026-11-02 06:58:00', 'tipe' => 'I'],
                            ['nik' => '7309082109930003', 'waktu' => '2026-11-02 14:12:00', 'tipe' => 'O'],
                        ],
                    ];
                }
            };

            // TCP gagal -> fallback ke database -> tetap mengembalikan daftar scan (bukan exception).
            $scans = $reader->baca(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-04'));

            $this->assertIsArray($scans);
            $this->assertCount(2, $scans);
            $this->assertSame('7309082109930003', $scans[0]['nik']);
            $this->assertSame('masuk', $scans[0]['jenis']);
            $this->assertSame('pulang', $scans[1]['jenis']);
        } finally {
            @unlink($tmpMdb);
        }
    }

    public function test_baca_engine_tcp_tanpa_db_cadangan_melempar_runtime_exception(): void
    {
        config([
            'presensi.mesin_db_path' => '',
            'presensi.mesin_db_kandidat' => [],
            'presensi.mesin_db_engine' => 'tcp',
            'presensi.mesin_db_tcp_host' => '127.0.0.1',
            'presensi.mesin_db_tcp_port' => 59999,
            'presensi.mesin_db_timeout' => 1,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('database cadangan Attendance Management tidak ditemukan');

        app(AttendanceDatabaseReader::class)->baca(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-04'));
    }

    public function test_status_dengan_engine_tcp_mengembalikan_gagal_koneksi(): void
    {
        config([
            'presensi.mesin_db_path' => '',
            'presensi.mesin_db_kandidat' => [],
            'presensi.mesin_db_engine' => 'tcp',
            'presensi.mesin_db_tcp_host' => '127.0.0.1',
            'presensi.mesin_db_tcp_port' => 59999,
            'presensi.mesin_db_timeout' => 1,
        ]);

        $status = app(AttendanceDatabaseReader::class)->status();

        $this->assertFalse($status['ok']);
        $this->assertSame('tcp', $status['engine']);
        $this->assertStringContainsString('TCP', $status['pesan']);
    }

    public function test_engine_mengembalikan_tcp(): void
    {
        config([
            'presensi.mesin_db_engine' => 'tcp',
            'presensi.mesin_db_tcp_host' => '192.168.1.7',
            'presensi.mesin_db_tcp_port' => 4370,
        ]);

        $this->assertSame('tcp', app(AttendanceDatabaseReader::class)->engine());
    }

    public function test_non_admin_tidak_boleh_menarik_data_mesin(): void
    {
        $guru = User::factory()->guru()->create();

        $this->actingAs($guru)
            ->post(route('admin.presensi.mesin.tarik'), [
                'dari' => '2026-06-01',
                'sampai' => '2026-06-02',
            ])
            ->assertForbidden();
    }

    public function test_tarik_karyawan_mengisi_nik_berdasarkan_nama(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create(['nama_lengkap' => 'Amirullah']);

        $this->mock(AttendanceDatabaseReader::class, function ($mock) {
            $mock->shouldReceive('pegawai')->once()->andReturn([
                ['nik' => '0000000002', 'nama' => 'Amirullah, S.Pd'],
                ['nik' => '0000000003', 'nama' => 'Bukan Pegawai Sekolah Ini'],
            ]);
        });

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.karyawan.tarik'))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('0000000002', $guru->fresh()->nik);
    }

    public function test_tarik_karyawan_tidak_menimpa_nik_berbeda(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create([
            'nama_lengkap' => 'Amirullah',
            'nik' => '7309082109930003',
        ]);

        $this->mock(AttendanceDatabaseReader::class, function ($mock) {
            $mock->shouldReceive('pegawai')->once()->andReturn([
                ['nik' => '0000000002', 'nama' => 'Amirullah, S.Pd'],
            ]);
        });

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.karyawan.tarik'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('7309082109930003', $guru->fresh()->nik);
    }

    public function test_tarik_karyawan_tanpa_data_pegawai_tetap_berhasil(): void
    {
        $admin = User::factory()->admin()->create();

        $this->mock(AttendanceDatabaseReader::class, function ($mock) {
            $mock->shouldReceive('pegawai')->once()->andReturn([]);
        });

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.karyawan.tarik'))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
    }

    public function test_tarik_karyawan_gagal_baca_database_dicatat_di_log_background(): void
    {
        $admin = User::factory()->admin()->create();

        $this->mock(AttendanceDatabaseReader::class, function ($mock) {
            $mock->shouldReceive('pegawai')->once()->andThrow(new RuntimeException('Database terkunci.'));
        });

        Log::spy();

        // Driver queue sync: job inline; kegagalan baca dicatat di log
        // background oleh TarikKaryawanMesinJob, bukan flash error sinkron.
        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.karyawan.tarik'))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        Log::shouldHaveReceived('error');
    }

    public function test_non_admin_tidak_boleh_menarik_karyawan(): void
    {
        $guru = User::factory()->guru()->create();

        $this->actingAs($guru)
            ->post(route('admin.presensi.mesin.karyawan.tarik'))
            ->assertForbidden();
    }

    public function test_simpan_pengaturan_mesin_mengubah_engine(): void
    {
        $admin = User::factory()->admin()->create();
        SekolahSettings::create([
            'nama_sekolah' => 'Sekolah Uji Mesin',
            'pengaturan' => ['presensi_mesin_engine' => 'powershell'],
        ]);

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.pengaturan'), ['mesin_engine' => 'tcp'])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $sekolah = SekolahSettings::query()->first();
        $this->assertSame('tcp', $sekolah?->pengaturan['presensi_mesin_engine'] ?? null);
    }

    public function test_simpan_pengaturan_mesin_menolak_engine_tidak_valid(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.pengaturan'), ['mesin_engine' => 'engine-ngawur'])
            ->assertRedirect()
            ->assertSessionHasErrors('mesin_engine');
    }

    public function test_reader_menggunakan_engine_dari_pengaturan_website(): void
    {
        config(['presensi.mesin_db_engine' => 'powershell']);
        SekolahSettings::query()->firstOrCreate([], [
            'nama_sekolah' => 'Sekolah Uji Mesin',
            'pengaturan' => ['presensi_mesin_engine' => 'tcp'],
        ]);

        $this->assertSame('tcp', app(AttendanceDatabaseReader::class)->engineTerpilih());
    }

    public function test_dashboard_mesin_menampilkan_ringkasan_kehadiran(): void
    {
        $admin = User::factory()->admin()->create();
        $guruHadir = User::factory()->guru()->create(['nama_lengkap' => 'Guru Dashboard', 'nik' => '1234567890123456']);
        $guruTerlambat = User::factory()->guru()->create(['nama_lengkap' => 'Guru Dashboard Terlambat', 'nik' => '1234567890123457']);
        $guruBelumTercatat = User::factory()->guru()->create(['nama_lengkap' => 'Guru Dashboard Belum Tercatat', 'nik' => '1234567890123458']);

        PresensiPegawai::create([
            'user_id' => $guruHadir->id,
            'tanggal' => '2026-11-08',
            'status' => 'hadir',
            'waktu_masuk' => '2026-11-08 07:00:00',
            'waktu_pulang' => '2026-11-08 14:00:00',
            'metode' => 'mesin',
        ]);

        PresensiPegawai::create([
            'user_id' => $guruTerlambat->id,
            'tanggal' => '2026-11-08',
            'status' => 'terlambat',
            'waktu_masuk' => '2026-11-08 07:25:00',
            'waktu_pulang' => '2026-11-08 14:05:00',
            'metode' => 'mesin',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.presensi.dashboard.mesin', ['tanggal' => '2026-11-08']));

        $response->assertOk();
        $response->assertSee('Guru Dashboard');
        $response->assertSee('Guru Dashboard Terlambat');

        $rekap = $response->viewData('rekap');
        // 'hadir' = status hadir ATAU terlambat (gabungan kehadiran, konsisten dengan halaman Presensi).
        $this->assertSame(3, $rekap['total_pegawai']);
        $this->assertSame(2, $rekap['hadir']);
        $this->assertSame(1, $rekap['terlambat']);
        $this->assertSame(1, $rekap['belum_tercatat']);
    }

    public function test_dashboard_mesin_ditolak_untuk_non_admin(): void
    {
        $guru = User::factory()->guru()->create();

        $this->actingAs($guru)
            ->get(route('admin.presensi.dashboard.mesin'))
            ->assertForbidden();
    }

    public function test_live_monitor_membaca_scan_terbaru_via_tcp(): void
    {
        $admin = User::factory()->admin()->create();

        $this->mock(AttendanceDatabaseReader::class, function ($mock) {
            $mock->shouldReceive('bacaLive')->once()->andReturn([
                'ok' => true,
                'pesan' => 'OK',
                'scans' => [
                    ['nik' => '7309082109930003', 'waktu' => Carbon::parse('2026-11-08 06:55:00'), 'jenis' => 'masuk'],
                ],
            ]);
        });

        $this->actingAs($admin)
            ->getJson(route('admin.presensi.mesin.live'))
            ->assertOk()
            ->assertJsonStructure(['ok', 'pesan', 'scans'])
            ->assertJsonPath('ok', true)
            ->assertJsonCount(1, 'scans');
    }

    public function test_live_monitor_mengembalikan_gagal_jika_engine_bukan_tcp(): void
    {
        config(['presensi.mesin_db_engine' => 'powershell']);

        $result = app(AttendanceDatabaseReader::class)->bacaLive();

        $this->assertFalse($result['ok']);
        $this->assertSame([], $result['scans']);
    }
}
