<?php

namespace App\Services\MesinPresensi;

use Illuminate\Support\Carbon;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Pembaca database Attendance Management (att2000.mdb / .accdb) melalui
 * jembatan PowerShell 32-bit (ADODB/Jet).
 */
class PowerShellAttendanceReader
{
    public function binary(): ?string
    {
        $dariConfig = trim((string) config('presensi.mesin_db_powershell', ''));
        if ($dariConfig !== '' && is_file($dariConfig)) {
            return $dariConfig;
        }

        $kandidat = [
            'C:\\Windows\\SysWOW64\\WindowsPowerShell\\v1.0\\powershell.exe',
            'C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe',
        ];

        foreach ($kandidat as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @return array{jumlah_pegawai?: int, jumlah_scan?: int, scans?: list<array<string, mixed>>}
     */
    public function baca(string $path, ?Carbon $dari, ?Carbon $sampai, string $mode = 'lengkap'): array
    {
        $powershell = $this->binary();
        if ($powershell === null) {
            throw new RuntimeException('PowerShell tidak ditemukan pada server ini.');
        }

        $script = (string) config('presensi.mesin_db_script', base_path('tools/attendance-mdb-export.ps1'));
        if (! is_file($script)) {
            throw new RuntimeException('Skrip pembaca database mesin tidak ditemukan di '.$script.'.');
        }

        $out = tempnam(sys_get_temp_dir(), 'mesin-presensi-');
        if ($out === false) {
            throw new RuntimeException('Tidak dapat membuat berkas sementara untuk membaca database mesin.');
        }

        try {
            $perintah = [
                $powershell,
                '-NoProfile',
                '-NonInteractive',
                '-ExecutionPolicy', 'Bypass',
                '-File', $script,
                '-DbPath', $path,
                '-OutFile', $out,
            ];

            if ($mode !== 'lengkap') {
                $perintah[] = '-Mode';
                $perintah[] = $mode;
            }

            if ($dari !== null && $sampai !== null) {
                $perintah[] = '-From';
                $perintah[] = $dari->format('Y-m-d');
                $perintah[] = '-To';
                $perintah[] = $sampai->format('Y-m-d');
            }

            $process = new Process($perintah, null, null, null, (float) config('presensi.mesin_db_timeout', 120));
            $process->run();

            $mentah = trim((string) @file_get_contents($out));
            $mentah = preg_replace('/^\xEF\xBB\xBF/', '', $mentah) ?? $mentah;

            if ($mentah === '') {
                $pesan = trim($process->getErrorOutput()) ?: trim($process->getOutput());

                throw new RuntimeException('Pembaca database mesin tidak mengembalikan data.'.($pesan !== '' ? ' '.$pesan : ''));
            }

            $data = json_decode($mentah, true);
            if (! is_array($data)) {
                throw new RuntimeException('Hasil pembacaan database mesin tidak valid.');
            }
            if (($data['ok'] ?? false) !== true) {
                $detailProses = trim((string) $process->getErrorOutput());
                if ($detailProses === '') {
                    $detailProses = trim((string) $process->getOutput());
                }

                $pesanAkhir = (string) ($data['pesan'] ?? 'Gagal membaca database mesin.');
                if ($detailProses !== '') {
                    $pesanAkhir .= ' ['.$detailProses.']';
                }

                throw new RuntimeException('Pembaca database mesin gagal: '.$pesanAkhir);
            }

            return $data;
        } finally {
            @unlink($out);
        }
    }
}
