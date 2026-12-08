<?php

namespace App\Services\MesinPresensi;

use App\Models\SekolahSettings;
use App\Services\PresensiMesinService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use RuntimeException;
use Throwable;

/**
 * Membaca log fingerprint langsung dari mesin ZKTeco via TCP, atau dari
 * database Attendance Management (att2000.mdb / .accdb) bila TCP tidak
 * tersedia. Database dibaca memakai dua mesin pembaca:
 *
 * 1. ekstensi PDO ODBC bila aktif di PHP;
 * 2. jembatan PowerShell 32-bit (ADODB/Jet) bila ekstensi tidak tersedia.
 *
 * Hasilnya selalu berupa daftar scan siap diimpor oleh PresensiMesinService.
 */
class AttendanceDatabaseReader
{
    private const EKSTENSI = ['mdb', 'accdb'];

    private PresensiMesinService $presensi;

    private TcpAttendanceReader $tcpReader;

    private PowerShellAttendanceReader $powerShellReader;

    private OdbcAttendanceReader $odbcReader;

    public function __construct(
        PresensiMesinService $presensi,
        ?TcpAttendanceReader $tcpReader = null,
        ?PowerShellAttendanceReader $powerShellReader = null,
        ?OdbcAttendanceReader $odbcReader = null,
    ) {
        $this->presensi = $presensi;
        $this->tcpReader = $tcpReader ?? new TcpAttendanceReader;
        $this->powerShellReader = $powerShellReader ?? new PowerShellAttendanceReader;
        $this->odbcReader = $odbcReader ?? new OdbcAttendanceReader;
    }

    /**
     * Lokasi database mesin yang akan dibaca. Bila belum diatur lewat .env,
     * cari di lokasi pemasangan Attendance Management yang umum.
     */
    public function path(): ?string
    {
        $dariEnv = trim((string) config('presensi.mesin_db_path', ''));
        if ($dariEnv !== '') {
            return $dariEnv;
        }

        foreach ((array) config('presensi.mesin_db_kandidat', []) as $kandidat) {
            $kandidat = trim((string) $kandidat);
            if ($kandidat !== '' && is_file($kandidat)) {
                return $kandidat;
            }
        }

        return null;
    }

    public function engine(): string
    {
        // Prioritas: pengaturan disimpan di database sekolah (bisa diubah via website),
        // lalu fallback ke nilai dari file konfigurasi (.env / PRESENSI_MESIN_DB_ENGINE).
        $pilihan = strtolower((string) ($this->pengaturanMesin()['presensi_mesin_engine'] ?? config('presensi.mesin_db_engine', 'auto')));

        if ($pilihan === 'tcp') {
            $host = trim((string) config('presensi.mesin_db_tcp_host', ''));
            $port = (int) config('presensi.mesin_db_tcp_port', 4370);

            if ($host === '' || $port <= 0) {
                return 'tidak-tersedia';
            }

            return 'tcp';
        }

        if ($pilihan === 'odbc') {
            return in_array('odbc', \PDO::getAvailableDrivers(), true) ? 'odbc' : 'tidak-tersedia';
        }

        if ($pilihan === 'powershell') {
            return $this->powershell() !== null ? 'powershell' : 'tidak-tersedia';
        }

        if (in_array('odbc', \PDO::getAvailableDrivers(), true)) {
            return 'odbc';
        }

        return $this->powershell() !== null ? 'powershell' : 'tidak-tersedia';
    }

    /**
     * Nama engine pembacaan mesin yang sedang dipakai (dari pengaturan website atau .env).
     */
    public function engineTerpilih(): string
    {
        $pilihan = strtolower((string) ($this->pengaturanMesin()['presensi_mesin_engine'] ?? config('presensi.mesin_db_engine', 'auto')));

        return in_array($pilihan, ['auto', 'tcp', 'powershell', 'odbc'], true) ? $pilihan : 'auto';
    }

    /**
     * Ambil pengaturan mesin dari tabel settings sekolah (JSON).
     *
     * @return array<string, mixed>
     */
    private function pengaturanMesin(): array
    {
        try {
            $sekolah = SekolahSettings::query()->first();
            $data = $sekolah?->pengaturan;

            return is_array($data) ? $data : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Status singkat untuk tombol "Tes Koneksi".
     *
     * @return array{ok: bool, pesan: string, path: ?string, engine: string, jumlah_pegawai?: int, jumlah_scan?: int, terakhir_scan?: ?string}
     */
    public function status(): array
    {
        $engine = $this->engine();

        if ($engine === 'tcp') {
            $tcpHost = trim((string) config('presensi.mesin_db_tcp_host', ''));
            $tcpPort = (int) config('presensi.mesin_db_tcp_port', 4370);

            if ($tcpHost === '') {
                return [
                    'ok' => false,
                    'pesan' => 'Lokasi mesin belum diatur. Isi PRESENSI_MESIN_DB_TCP_HOST di .env.',
                    'path' => null,
                    'engine' => $engine,
                ];
            }

            // Jangan tunggu 120 detik hanya untuk tes koneksi; mesin yang mati
            // harus cepat dilaporkan di halaman admin.
            $timeoutTcp = min(5.0, (float) config('presensi.mesin_db_timeout', 120));
            $errnoTcp = 0;
            $errstrTcp = '';
            $socketTcp = $this->openTcpSocket($tcpHost, $tcpPort, $timeoutTcp, $errnoTcp, $errstrTcp);
            if ($socketTcp === false) {
                return [
                    'ok' => false,
                    'pesan' => 'Tidak dapat terhubung ke mesin via TCP ('.$tcpHost.':'.$tcpPort.') : '
                        .($errstrTcp !== '' ? $errstrTcp : 'timeout / tidak ada route ke mesin'),
                    'path' => $tcpHost.':'.$tcpPort,
                    'engine' => $engine,
                ];
            }

            // Port terbuka belum tentu sesi diterima. Lakukan handshake
            // singkat agar communication key yang salah ikut terdeteksi di
            // tombol "Tes Koneksi", bukan baru muncul saat tarik data.
            try {
                stream_set_timeout($socketTcp, (int) max(1, ceil($timeoutTcp)));
                $this->tcpReader->ujiHandshake($socketTcp);
            } catch (Throwable $e) {
                fclose($socketTcp);

                return [
                    'ok' => false,
                    'pesan' => 'Port TCP terbuka, tetapi sesi mesin gagal: '.$e->getMessage(),
                    'path' => $tcpHost.':'.$tcpPort,
                    'engine' => $engine,
                ];
            }

            fclose($socketTcp);

            return [
                'ok' => true,
                'pesan' => 'Terhubung ke mesin via TCP dan communication key diterima.',
                'path' => $tcpHost.':'.$tcpPort,
                'engine' => $engine,
                'jumlah_pegawai' => 0,
                'jumlah_scan' => null,
            ];
        }

        $path = $this->path();

        if ($path === null) {
            return [
                'ok' => false,
                'pesan' => 'Lokasi database Attendance Management belum diatur. Isi PRESENSI_MESIN_DB_PATH di .env.',
                'path' => null,
                'engine' => $engine,
            ];
        }

        if (! is_file($path)) {
            return [
                'ok' => false,
                'pesan' => 'Database tidak ditemukan di '.$path.'.',
                'path' => $path,
                'engine' => $engine,
            ];
        }

        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EKSTENSI, true)) {
            return [
                'ok' => false,
                'pesan' => 'File database harus berekstensi .mdb atau .accdb.',
                'path' => $path,
                'engine' => $engine,
            ];
        }

        if ($engine === 'tidak-tersedia') {
            return [
                'ok' => false,
                'pesan' => 'Tidak ada pembaca database yang tersedia. Aktifkan ekstensi pdo_odbc atau jalankan di Windows.',
                'path' => $path,
                'engine' => $engine,
            ];
        }

        try {
            // Mode statistik hanya menjalankan COUNT/MIN/MAX di Access, sehingga
            // halaman admin tidak perlu mengekspor seluruh tabel CHECKINOUT.
            $data = $this->bacaMentahMode($path, $engine, 'statistik');
            $terakhirScan = $this->parseWaktu($data['maks'] ?? null);

            return [
                'ok' => true,
                'pesan' => 'Database berhasil dibaca.',
                'path' => $path,
                'engine' => $engine,
                'jumlah_pegawai' => (int) ($data['jumlah_pegawai'] ?? 0),
                'jumlah_scan' => (int) ($data['jumlah_scan'] ?? 0),
                'terakhir_scan' => $terakhirScan?->toDateTimeString(),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'pesan' => $e->getMessage(),
                'path' => $path,
                'engine' => $engine,
            ];
        }
    }

    /**
     * @return list<array{nik: string, waktu: Carbon, jenis: string}>
     */
    public function baca(Carbon $dari, Carbon $sampai): array
    {
        $path = $this->path();
        $engine = $this->engine();
        if ($engine === 'tidak-tersedia') {
            if ($this->engineTerpilih() === 'tcp' && trim((string) config('presensi.mesin_db_tcp_host', '')) === '') {
                throw new RuntimeException('Mesin tidak dikonfigurasi; gunakan jalur Bridge.');
            }

            throw new RuntimeException('Tidak ada pembaca database yang tersedia. Aktifkan ekstensi pdo_odbc atau jalankan di Windows.');
        }

        if ($engine === 'tcp') {
            $host = trim((string) config('presensi.mesin_db_tcp_host', ''));
            $port = (int) config('presensi.mesin_db_tcp_port', 4370);
            if ($host === '') {
                throw new RuntimeException('Mesin tidak dikonfigurasi; gunakan jalur Bridge.');
            }

            try {
                $hasilTcp = $this->bacaLewatTcp($host, $port);
                $scans = [];
                $batasAkhir = $sampai->copy()->addDay()->startOfDay();

                foreach ((array) ($hasilTcp['scans'] ?? []) as $row) {
                    $nik = $this->presensi->normalizeNik($row['nik'] ?? null);
                    $waktu = $this->parseWaktu($row['waktu'] ?? null);
                    if ($nik === null || $waktu === null) {
                        continue;
                    }
                    if ($waktu->lt($dari) || $waktu->gte($batasAkhir)) {
                        continue;
                    }

                    $scans[] = [
                        'nik' => $nik,
                        'waktu' => $waktu,
                        'jenis' => $this->presensi->jenisScan((string) ($row['tipe'] ?? ''), $waktu),
                    ];
                }

                return $scans;
            } catch (Throwable $e) {
                // TCP gagal (misal mesin sedang tidak aktif/reachable) -> fallback ke database.
                Log::warning('Tarik presensi via TCP gagal, memakai database Attendance Management: '.$e->getMessage());

                if ($path === null || ! is_file($path)) {
                    throw new RuntimeException(
                        'Gagal koneksi ke mesin via TCP ('.$e->getMessage().') dan database cadangan Attendance Management tidak ditemukan.',
                        0,
                        $e
                    );
                }
                if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EKSTENSI, true)) {
                    throw new RuntimeException('File database mesin harus berekstensi .mdb atau .accdb.', 0, $e);
                }

                $fallbackEngine = in_array('odbc', \PDO::getAvailableDrivers(), true) ? 'odbc' : 'powershell';
                $data = $this->bacaMentah($path, $fallbackEngine, $dari, $sampai);

                $scans = [];
                foreach ((array) ($data['scans'] ?? []) as $row) {
                    $nik = $this->presensi->normalizeNik($row['nik'] ?? null);
                    $waktu = $this->parseWaktu($row['waktu'] ?? null);
                    if ($nik === null || $waktu === null) {
                        continue;
                    }

                    $scans[] = [
                        'nik' => $nik,
                        'waktu' => $waktu,
                        'jenis' => $this->presensi->jenisScan($row['tipe'] ?? null, $waktu),
                    ];
                }

                return $scans;
            }
        }

        if ($path === null) {
            throw new RuntimeException('Lokasi database Attendance Management belum diatur. Isi PRESENSI_MESIN_DB_PATH di .env.');
        }
        if (! is_file($path)) {
            throw new RuntimeException('Database Attendance Management tidak ditemukan di '.$path.'.');
        }
        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EKSTENSI, true)) {
            throw new RuntimeException('File database mesin harus berekstensi .mdb atau .accdb.');
        }

        $data = $this->bacaMentah($path, $engine, $dari, $sampai);

        $scans = [];
        foreach ((array) ($data['scans'] ?? []) as $row) {
            $nik = $this->presensi->normalizeNik($row['nik'] ?? null);
            $waktu = $this->parseWaktu($row['waktu'] ?? null);
            if ($nik === null || $waktu === null) {
                continue;
            }

            $scans[] = [
                'nik' => $nik,
                'waktu' => $waktu,
                'jenis' => $this->presensi->jenisScan($row['tipe'] ?? null, $waktu),
            ];
        }

        return $scans;
    }

    /**
     * Daftar pegawai (NIK/No.PIN dan nama) dari database mesin, untuk
     * mengisi kolom users.nik sebelum log presensi ditarik.
     *
     * @return list<array{nik: string, nama: string}>
     */
    public function pegawai(): array
    {
        $path = $this->path();
        if ($path === null) {
            throw new RuntimeException('Lokasi database Attendance Management belum diatur. Isi PRESENSI_MESIN_DB_PATH di .env.');
        }
        if (! is_file($path)) {
            throw new RuntimeException('Database Attendance Management tidak ditemukan di '.$path.'.');
        }
        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EKSTENSI, true)) {
            throw new RuntimeException('File database mesin harus berekstensi .mdb atau .accdb.');
        }

        $engine = $this->engine();
        if ($engine === 'tidak-tersedia') {
            throw new RuntimeException('Tidak ada pembaca database yang tersedia. Aktifkan ekstensi pdo_odbc atau jalankan di Windows.');
        }

        $data = $this->bacaMentahMode($path, $engine, 'pegawai');

        $hasil = [];
        foreach ((array) ($data['pegawai'] ?? []) as $row) {
            $nik = $this->presensi->normalizeNik($row['nik'] ?? null);
            $nama = trim((string) ($row['nama'] ?? ''));
            if ($nik === null || $nama === '') {
                continue;
            }

            $hasil[$nik] = ['nik' => $nik, 'nama' => $nama];
        }

        return array_values($hasil);
    }

    /**
     * Ambil rentang waktu scan yang tersedia di database mesin, dipakai tombol
     * "Tarik Semua Data" supaya admin tidak perlu mengetik rentang tanggal.
     *
     * @return array{min: ?Carbon, maks: ?Carbon}
     */
    public function rentang(): array
    {
        $engine = $this->engine();
        if ($engine === 'tidak-tersedia') {
            if ($this->engineTerpilih() === 'tcp' && trim((string) config('presensi.mesin_db_tcp_host', '')) === '') {
                throw new RuntimeException('Mesin tidak dikonfigurasi; gunakan jalur Bridge.');
            }

            throw new RuntimeException('Tidak ada pembaca database yang tersedia. Aktifkan ekstensi pdo_odbc atau jalankan di Windows.');
        }

        // Mesin ZKTeco via TCP tidak punya tabel SQL, jadi rentang dihitung
        // dari log yang dibaca langsung dari perangkat.
        if ($engine === 'tcp') {
            $host = trim((string) config('presensi.mesin_db_tcp_host', ''));
            if ($host === '') {
                throw new RuntimeException('Mesin tidak dikonfigurasi; gunakan jalur Bridge.');
            }
            $hasilTcp = $this->bacaLewatTcp(
                $host,
                (int) config('presensi.mesin_db_tcp_port', 4370),
            );

            $min = null;
            $maks = null;
            foreach ((array) ($hasilTcp['scans'] ?? []) as $row) {
                $waktu = $this->parseWaktu($row['waktu'] ?? null);
                if ($waktu === null) {
                    continue;
                }

                if ($min === null || $waktu->lt($min)) {
                    $min = $waktu;
                }
                if ($maks === null || $waktu->gt($maks)) {
                    $maks = $waktu;
                }
            }

            return ['min' => $min, 'maks' => $maks];
        }

        $path = $this->path();
        if ($path === null) {
            throw new RuntimeException('Lokasi database Attendance Management belum diatur. Isi PRESENSI_MESIN_DB_PATH di .env.');
        }
        if (! is_file($path)) {
            throw new RuntimeException('Database Attendance Management tidak ditemukan di '.$path.'.');
        }
        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EKSTENSI, true)) {
            throw new RuntimeException('File database mesin harus berekstensi .mdb atau .accdb.');
        }

        // Statistik MIN/MAX jauh lebih cepat daripada mengekspor seluruh log scan.
        $data = $this->bacaMentahMode($path, $engine, 'statistik');

        return [
            'min' => $this->parseWaktu($data['min'] ?? null),
            'maks' => $this->parseWaktu($data['maks'] ?? null),
        ];
    }

    /**
     * @return array{jumlah_pegawai?: int, jumlah_scan?: int, pegawai?: list<array<string, mixed>>, scans?: list<array<string, mixed>>}
     */
    /**
     * Mode live monitor: baca scan terbaru dari mesin ZKTeco via TCP.
     *
     * @return array{ok: bool, pesan: string, scans: list<array{nik: string, waktu: Carbon, jenis: string}>}
     */
    public function bacaLive(): array
    {
        $host = trim((string) config('presensi.mesin_db_tcp_host', ''));
        if ($host === '') {
            return [
                'ok' => false,
                'pesan' => 'Mesin tidak dikonfigurasi; gunakan jalur Bridge.',
                'scans' => [],
            ];
        }

        $engine = $this->engine();
        if ($engine === 'tidak-tersedia') {
            return [
                'ok' => false,
                'pesan' => 'Tidak ada pembaca database yang tersedia. Aktifkan ekstensi pdo_odbc atau jalankan di Windows.',
                'scans' => [],
            ];
        }

        if ($engine !== 'tcp') {
            return [
                'ok' => false,
                'pesan' => 'Mode live memakai mesin ZKTeco via TCP. Aktifkan pembaca TCP (SIMANTAP_MESIN_HOST).',
                'scans' => [],
            ];
        }

        try {
            $liveTimeout = min(3, max(1, (int) config('presensi.mesin_db_live_timeout', 3)));
            $hasilTcp = $this->bacaLewatTcp(
                $host,
                (int) config('presensi.mesin_db_tcp_port', 4370),
                $liveTimeout,
            );

            $scans = [];
            foreach ((array) ($hasilTcp['scans'] ?? []) as $row) {
                $nik = $this->presensi->normalizeNik($row['nik'] ?? null);
                $waktu = $this->parseWaktu($row['waktu'] ?? null);
                if ($nik === null || $waktu === null) {
                    continue;
                }

                $scans[] = [
                    'nik' => $nik,
                    'waktu' => $waktu,
                    'jenis' => $this->presensi->jenisScan((string) ($row['tipe'] ?? ''), $waktu),
                ];
            }

            return ['ok' => true, 'pesan' => 'OK', 'scans' => $scans];
        } catch (Throwable $e) {
            return ['ok' => false, 'pesan' => 'Gagal membaca data live dari mesin via TCP: '.$e->getMessage(), 'scans' => []];
        }
    }

    protected function bacaMentah(string $path, string $engine, ?Carbon $dari = null, ?Carbon $sampai = null): array
    {
        // Tanpa rentang waktu (null), kedua mesin pembaca membaca seluruh isi CHECKINOUT.
        return $engine === 'odbc'
            ? $this->bacaLewatOdbc($path, $dari, $sampai)
            : $this->bacaLewatPowerShell($path, $dari, $sampai);
    }

    /**
     * Pembacaan ringkas tanpa mengekspor seluruh tabel CHECKINOUT:
     * mode "statistik" (COUNT/MIN/MAX) atau "pegawai" (daftar USERINFO).
     *
     * @return array<string, mixed>
     */
    protected function bacaMentahMode(string $path, string $engine, string $mode): array
    {
        return $engine === 'odbc'
            ? $this->bacaLewatOdbc($path, null, null, $mode)
            : $this->bacaLewatPowerShell($path, null, null, $mode);
    }

    /**
     * @return array{jumlah_pegawai?: int, jumlah_scan?: int, pegawai?: list<array<string, mixed>>, scans?: list<array<string, mixed>>}
     */
    private function bacaLewatOdbc(string $path, ?Carbon $dari, ?Carbon $sampai, string $mode = 'lengkap'): array
    {
        return $this->odbcReader->baca($path, $dari, $sampai, $mode);
    }

    /**
     * @return array{jumlah_pegawai?: int, jumlah_scan?: int, scans?: list<array<string, mixed>>}
     */
    private function bacaLewatPowerShell(string $path, ?Carbon $dari, ?Carbon $sampai, string $mode = 'lengkap'): array
    {
        return $this->powerShellReader->baca($path, $dari, $sampai, $mode);
    }

    /**
     * Pembungkus koneksi socket TCP agar dapat di-mock di pengujian tanpa membuka jaringan nyata.
     *
     * @return resource|false
     */
    protected function openTcpSocket(string $host, int $port, float $timeout, int &$errno, string &$errstr)
    {
        return @fsockopen($host, $port, $errno, $errstr, $timeout);
    }

    /**
     * Baca log presensi langsung dari mesin ZKTeco via TCP (port default: 4370).
     *
     * @return array{ok: bool, pesan: string, scans?: list<array<string, mixed>>}
     */
    private function bacaLewatTcp(string $host, int $port, ?int $connectTimeout = null): array
    {
        return $this->tcpReader->baca(
            $host,
            $port,
            fn (string $h, int $p, float $t, int &$e, string &$es) => $this->openTcpSocket($h, $p, $t, $e, $es),
            $connectTimeout,
        );
    }

    private function powershell(): ?string
    {
        return $this->powerShellReader->binary();
    }

    private function parseWaktu($value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }

        // Access kadang mengembalikan pemisah "." alih/kultur (mis. "07.15.00").
        $value = (string) preg_replace('/(\d{1,2})\.(\d{2})\.(\d{2})/', '$1:$2:$3', $value);

        // Access kadang mengembalikan tanggal dalam format Amerika atau serial.
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'm/d/Y H:i:s', 'm/d/Y H:i', 'd/m/Y H:i:s', 'd/m/Y H:i', 'Y-m-d H.i.s', 'Y-m-d H.i'] as $format) {
            try {
                $waktu = Carbon::createFromFormat($format, $value, config('app.timezone'));
                if ($waktu !== false) {
                    return $waktu;
                }
            } catch (Throwable) {
                // Coba format berikutnya.
            }
        }

        if (is_numeric($value) && (float) $value > 20000) {
            try {
                return Carbon::instance(Date::excelToDateTimeObject((float) $value));
            } catch (Throwable) {
                return null;
            }
        }

        try {
            return Carbon::parse($value, config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
