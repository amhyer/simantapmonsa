<?php

namespace App\Services\Presensi\Laporan;

use App\Support\InitialPassword;
use Illuminate\Support\Carbon;

class PresensiLaporanExporter
{
    /**
     * @param  resource  $handle
     */
    public function writeCsv($handle, array $params, array $data): void
    {
        // Write UTF-8 BOM for Microsoft Excel compatibility
        fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));

        if ($params['kategori'] === 'siswa') {
            $this->exportSiswaCsv($handle, $params, $data);
        } else {
            $this->exportPegawaiCsv($handle, $params, $data);
        }
    }

    /**
     * @param  resource  $handle
     */
    public function exportPegawaiCsv($handle, array $params, array $data): void
    {
        $periode = $params['periode'];

        if ($periode === 'harian') {
            fputcsv($handle, [
                'No', 'Nama Pegawai', 'NIP', 'Peran', 'Tanggal', 'Status',
                'Jam Masuk', 'Jam Pulang', 'Jam Kerja Hari Ini', 'Akumulasi Jam Minggu Ini',
                'Akumulasi Jam Tahun Ini', 'Metode Presensi',
            ]);

            foreach ($data['rows'] as $i => $row) {
                fputcsv($handle, [
                    $i + 1,
                    $this->sanitizeCell($row['user']->nama_lengkap),
                    $this->sanitizeCell($row['user']->nip ?: '-'),
                    $this->sanitizeCell($row['peran_label']),
                    $params['tanggal'],
                    $this->sanitizeCell(ucfirst(str_replace('_', ' ', (string) $row['status']))),
                    $row['jam_masuk'],
                    $row['jam_pulang'],
                    $row['durasi_hari'],
                    $row['durasi_minggu'],
                    $row['durasi_tahun'],
                    $this->sanitizeCell($row['metode']),
                ]);
            }
        } elseif ($periode === 'bulanan') {
            fputcsv($handle, [
                'No', 'Nama Pegawai', 'NIP', 'Peran', 'Bulan/Tahun',
                'Hadir', 'Terlambat', 'Izin', 'Sakit', 'Alpa',
                'Total Jam Bulan Ini', 'Rata-rata Jam/Hari',
                'Jam Minggu Ini', 'Akumulasi Jam Tahun Ini',
            ]);

            $bulanTahun = Carbon::create($params['tahun'], $params['bulan'], 1)->locale('id')->translatedFormat('F Y');
            foreach ($data['rows'] as $i => $row) {
                fputcsv($handle, [
                    $i + 1,
                    $this->sanitizeCell($row['user']->nama_lengkap),
                    $this->sanitizeCell($row['user']->nip ?: '-'),
                    $this->sanitizeCell($row['peran_label']),
                    $bulanTahun,
                    $row['hadir_bulan'],
                    $row['terlambat_bulan'],
                    $row['izin_bulan'],
                    $row['sakit_bulan'],
                    $row['alpa_bulan'],
                    $row['durasi_bulan'],
                    $row['rata_rata_hari_bulan'],
                    $row['durasi_minggu'],
                    $row['durasi_tahun'],
                ]);
            }
        } else {
            fputcsv($handle, [
                'No', 'Nama Pegawai', 'NIP', 'Peran', 'Tahun',
                'Hadir', 'Terlambat', 'Izin', 'Sakit', 'Alpa',
                'Total Jam Tahun Ini', 'Rata-rata Jam/Minggu', 'Rata-rata Jam/Hari',
            ]);

            foreach ($data['rows'] as $i => $row) {
                fputcsv($handle, [
                    $i + 1,
                    $this->sanitizeCell($row['user']->nama_lengkap),
                    $this->sanitizeCell($row['user']->nip ?: '-'),
                    $this->sanitizeCell($row['peran_label']),
                    $params['tahun'],
                    $row['hadir_tahun'],
                    $row['terlambat_tahun'],
                    $row['izin_tahun'],
                    $row['sakit_tahun'],
                    $row['alpa_tahun'],
                    $row['durasi_tahun'],
                    $row['rata_rata_minggu_tahun'],
                    $row['rata_rata_hari_tahun'],
                ]);
            }
        }
    }

    /**
     * @param  resource  $handle
     */
    public function exportSiswaCsv($handle, array $params, array $data): void
    {
        $periode = $params['periode'];

        if ($periode === 'harian') {
            fputcsv($handle, [
                'No', 'NISN', 'NIS', 'Nama Siswa', 'Kelas', 'Tanggal', 'Status Kehadiran',
                'Jam Masuk', 'Metode', 'Keterangan',
            ]);

            foreach ($data['rows'] as $i => $row) {
                fputcsv($handle, [
                    $i + 1,
                    $this->sanitizeCell($row['siswa']->nisn ?: '-'),
                    $this->sanitizeCell($row['siswa']->nis ?: '-'),
                    $this->sanitizeCell($row['siswa']->nama_peserta_didik),
                    $this->sanitizeCell($row['kelas']),
                    $params['tanggal'],
                    $this->sanitizeCell($row['status']),
                    $row['jam_masuk'],
                    $this->sanitizeCell($row['metode']),
                    $this->sanitizeCell($row['keterangan']),
                ]);
            }
        } elseif ($periode === 'bulanan') {
            fputcsv($handle, [
                'No', 'NISN', 'NIS', 'Nama Siswa', 'Kelas', 'Bulan/Tahun',
                'Hadir (H)', 'Sakit (S)', 'Izin (I)', 'Alpa (A)', '% Kehadiran',
            ]);

            $bulanTahun = Carbon::create($params['tahun'], $params['bulan'], 1)->locale('id')->translatedFormat('F Y');
            foreach ($data['rows'] as $i => $row) {
                fputcsv($handle, [
                    $i + 1,
                    $this->sanitizeCell($row['siswa']->nisn ?: '-'),
                    $this->sanitizeCell($row['siswa']->nis ?: '-'),
                    $this->sanitizeCell($row['siswa']->nama_peserta_didik),
                    $this->sanitizeCell($row['kelas']),
                    $bulanTahun,
                    $row['hadir_bulan'],
                    $row['sakit_bulan'],
                    $row['izin_bulan'],
                    $row['alpa_bulan'],
                    $row['persen_bulan'].'%',
                ]);
            }
        } else {
            fputcsv($handle, [
                'No', 'NISN', 'NIS', 'Nama Siswa', 'Kelas', 'Tahun',
                'Hadir (H)', 'Sakit (S)', 'Izin (I)', 'Alpa (A)', '% Kehadiran Tahunan',
            ]);

            foreach ($data['rows'] as $i => $row) {
                fputcsv($handle, [
                    $i + 1,
                    $this->sanitizeCell($row['siswa']->nisn ?: '-'),
                    $this->sanitizeCell($row['siswa']->nis ?: '-'),
                    $this->sanitizeCell($row['siswa']->nama_peserta_didik),
                    $this->sanitizeCell($row['kelas']),
                    $params['tahun'],
                    $row['hadir_tahun'],
                    $row['sakit_tahun'],
                    $row['izin_tahun'],
                    $row['alpa_tahun'],
                    $row['persen_tahun'].'%',
                ]);
            }
        }
    }

    private function sanitizeCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '' || $str === '-') {
            return $str;
        }

        return InitialPassword::sanitizeCsvCell($str);
    }
}
