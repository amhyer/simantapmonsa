<?php

namespace App\Services\MesinPresensi;

use Illuminate\Support\Carbon;

/**
 * Pembaca database Attendance Management (att2000.mdb / .accdb) melalui PDO ODBC.
 */
class OdbcAttendanceReader
{
    /**
     * @return array{jumlah_pegawai?: int, jumlah_scan?: int, pegawai?: list<array<string, mixed>>, scans?: list<array<string, mixed>>}
     */
    public function baca(string $path, ?Carbon $dari, ?Carbon $sampai, string $mode = 'lengkap'): array
    {
        $dsn = 'odbc:Driver={Microsoft Access Driver (*.mdb, *.accdb)};Dbq='.$path.';';
        $pdo = new \PDO($dsn, '', '', [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->setAttribute(\PDO::ATTR_TIMEOUT, (int) config('presensi.mesin_db_timeout', 30));

        $jumlahPegawai = (int) $pdo->query('SELECT COUNT(*) FROM USERINFO')->fetchColumn();
        $jumlahScan = (int) $pdo->query('SELECT COUNT(*) FROM CHECKINOUT')->fetchColumn();

        $hasil = [
            'jumlah_pegawai' => $jumlahPegawai,
            'jumlah_scan' => $jumlahScan,
            'pegawai' => [],
            'scans' => [],
        ];

        if ($mode === 'statistik') {
            $ringkasan = $pdo->query('SELECT MIN(CHECKTIME) AS MINWAKTU, MAX(CHECKTIME) AS MAKSWAKTU FROM CHECKINOUT')->fetch();
            $hasil['min'] = $ringkasan['MINWAKTU'] ?? null;
            $hasil['maks'] = $ringkasan['MAKSWAKTU'] ?? null;

            return $hasil;
        }

        foreach ($pdo->query('SELECT BADGENUMBER AS NIK, NAME AS NAMA FROM USERINFO ORDER BY NAME') as $row) {
            $hasil['pegawai'][] = [
                'nik' => $row['NIK'] ?? null,
                'nama' => $row['NAMA'] ?? null,
            ];
        }

        if ($mode === 'pegawai') {
            return $hasil;
        }

        $awal = ($dari ?? Carbon::parse('1900-01-01'))->copy()->startOfDay();
        $akhir = ($sampai ?? Carbon::parse('2100-01-01'))->copy()->addDay()->startOfDay();

        $sql = sprintf(
            'SELECT U.BADGENUMBER AS NIK, U.NAME AS NAMA, C.CHECKTIME AS WAKTU, C.CHECKTYPE AS TIPE
             FROM CHECKINOUT C INNER JOIN USERINFO U ON U.USERID = C.USERID
             WHERE C.CHECKTIME >= #%s# AND C.CHECKTIME < #%s#
             ORDER BY C.CHECKTIME',
            $awal->format('Y-m-d H:i:s'),
            $akhir->format('Y-m-d H:i:s'),
        );

        foreach ($pdo->query($sql) as $row) {
            $hasil['scans'][] = [
                'nik' => $row['NIK'] ?? null,
                'nama' => $row['NAMA'] ?? null,
                'waktu' => $row['WAKTU'] ?? null,
                'tipe' => $row['TIPE'] ?? null,
            ];
        }

        return $hasil;
    }
}
