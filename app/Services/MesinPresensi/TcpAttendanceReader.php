<?php

namespace App\Services\MesinPresensi;

use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * Pembaca log presensi langsung dari mesin ZKTeco via protokol TCP (port default 4370).
 */
class TcpAttendanceReader
{
    private const COMMAND_CONNECT = 1000;

    private const COMMAND_EXIT = 1001;

    private const COMMAND_ENABLE_DEVICE = 1002;

    private const COMMAND_DISABLE_DEVICE = 1003;

    private const COMMAND_AUTH = 1102;

    private const COMMAND_ATTLOG_RRQ = 13;

    private const COMMAND_PREPARE_DATA = 1500;

    private const COMMAND_DATA = 1501;

    private const COMMAND_FREE_DATA = 1502;

    private const COMMAND_DATA_WRRQ = 1503;

    private const COMMAND_DATA_RDY = 1504;

    private const COMMAND_ACK_OK = 2000;

    private const COMMAND_ACK_ERROR = 2001;

    private const COMMAND_ACK_DATA = 2002;

    private const COMMAND_ACK_UNAUTH = 2005;

    private const COMMAND_ACK_ERROR_DATA = 65531;

    private const COMMAND_ACK_ERROR_CMD = 65533;

    private const COMMAND_ACK_UNKNOWN = 65535;

    /**
     * Lakukan handshake singkat pada socket TCP terbuka lalu tutup sesi dengan sopan.
     *
     * @param  resource  $socket
     */
    public function ujiHandshake($socket): void
    {
        $sesi = $this->bukaSesiTcp($socket);

        // Tutup sesi dengan sopan; balasannya tidak penting.
        stream_set_timeout($socket, 2);
        $this->kirimPaketTcp($socket, self::COMMAND_EXIT, $sesi['sessionId'], $sesi['replyId'], '');
        $this->abaikanBalasanTcp($socket);
    }

    /**
     * Baca log presensi langsung dari mesin ZKTeco via TCP (port default: 4370).
     *
     * @param  callable(string, int, float, int&, string&): (resource|false)  $socketOpener
     * @return array{ok: bool, pesan: string, scans?: list<array<string, mixed>>}
     */
    public function baca(string $host, int $port, callable $socketOpener, ?int $connectTimeout = null): array
    {
        $host = trim($host);
        if ($host === '') {
            throw new RuntimeException('Mesin tidak dikonfigurasi; gunakan jalur Bridge.');
        }

        $batas = max(5, (int) config('presensi.mesin_db_timeout', 120));
        $timeoutKoneksi = $connectTimeout !== null
            ? (float) max(1, min($connectTimeout, $batas))
            : (float) min(10, $batas);
        $errno = 0;
        $errstr = '';
        $socket = $socketOpener($host, $port, $timeoutKoneksi, $errno, $errstr);
        if ($socket === false) {
            throw new RuntimeException(
                'Gagal koneksi ke mesin via TCP ('.$host.':'.$port.') : '
                .($errstr !== '' ? $errstr : 'timeout / tidak ada route ke mesin')
            );
        }

        stream_set_timeout($socket, max(5, min(60, $batas)));

        try {
            // 1. Buka sesi (CMD_CONNECT) dan autentikasi bila diminta mesin.
            $sesi = $this->bukaSesiTcp($socket);
            $replyId = $sesi['replyId'];
            $sessionId = $sesi['sessionId'];

            // 2. Hentikan sementara pembacaan sidik jari (best effort).
            $this->kirimPaketTcp($socket, self::COMMAND_DISABLE_DEVICE, $sessionId, $replyId, '');
            $replyId++;
            $this->abaikanBalasanTcp($socket);

            // 3. Minta seluruh log presensi.
            $mentah = $this->mintaLogPresensiTcp($socket, $sessionId, $replyId);

            // 4. Bersihkan buffer, aktifkan kembali mesin, lalu tutup sesi.
            //    Balasan tiga perintah terakhir bersifat opsional.
            stream_set_timeout($socket, 3);
            $this->kirimPaketTcp($socket, self::COMMAND_FREE_DATA, $sessionId, $replyId, '');
            $replyId++;
            $this->abaikanBalasanTcp($socket);

            $this->kirimPaketTcp($socket, self::COMMAND_ENABLE_DEVICE, $sessionId, $replyId, '');
            $replyId++;
            $this->abaikanBalasanTcp($socket);

            $this->kirimPaketTcp($socket, self::COMMAND_EXIT, $sessionId, $replyId, '');
            $this->abaikanBalasanTcp($socket);

            return ['ok' => true, 'pesan' => 'OK', 'scans' => $this->uraiLogPresensiTcp($mentah)];
        } finally {
            @fclose($socket);
        }
    }

    /**
     * Buka sesi TCP: CMD_CONNECT, lalu CMD_AUTH memakai communication key
     * bila mesin membalas CMD_ACK_UNAUTH. Dipakai bersama oleh pembacaan log
     * penuh dan tombol "Tes Koneksi".
     *
     * @param  resource  $socket
     * @return array{replyId: int, sessionId: int}
     */
    private function bukaSesiTcp($socket): array
    {
        $replyId = 0;
        $this->kirimPaketTcp($socket, self::COMMAND_CONNECT, 0, $replyId, '');
        $replyId++;
        $resp = $this->terimaPaketTcp($socket);
        $kode = (int) $resp['command'];
        $sessionId = (int) $resp['sessionId'];

        if ($kode === self::COMMAND_ACK_UNAUTH) {
            $this->kirimPaketTcp(
                $socket,
                self::COMMAND_AUTH,
                $sessionId,
                $replyId,
                ZkTcpProtocol::commKey($this->commKeyMesin(), $sessionId),
            );
            $replyId++;
            $resp = $this->terimaPaketTcp($socket);
            $kode = (int) $resp['command'];

            $sessionBaru = (int) $resp['sessionId'];
            if ($sessionBaru !== 0) {
                $sessionId = $sessionBaru;
            }

            if ($kode === self::COMMAND_ACK_UNAUTH) {
                throw new RuntimeException(
                    'Communication key mesin salah. Periksa menu Komunikasi pada mesin '
                    .'atau isi PRESENSI_MESIN_COMM_KEY sesuai kunci perangkat.'
                );
            }
        }

        if ($kode !== self::COMMAND_ACK_OK) {
            throw new RuntimeException('Mesin menolak sesi koneksi (kode: '.$kode.').');
        }

        return ['replyId' => $replyId, 'sessionId' => $sessionId];
    }

    /**
     * Communication key dari konfigurasi. Kunci kosong dianggap 0 karena
     * mesin dengan kunci bawaan tetap meminta autentikasi (CMD_AUTH).
     */
    private function commKeyMesin(): int
    {
        $kunci = trim((string) config('presensi.mesin_comm_key', ''));

        if ($kunci === '') {
            return 0;
        }

        if (! preg_match('/^\d{1,10}$/', $kunci)) {
            throw new RuntimeException('PRESENSI_MESIN_COMM_KEY harus berupa angka.');
        }

        return (int) $kunci;
    }

    /**
     * @param  resource  $socket
     * @return array{command: int, sessionId: int, replyId: int, data: string}
     */
    private function terimaPaketTcp($socket): array
    {
        $header = $this->bacaTepatTcp($socket, ZkTcpProtocol::UKURAN_HEADER);
        if (strlen($header) < ZkTcpProtocol::UKURAN_HEADER) {
            throw new RuntimeException('Respons dari mesin via TCP terlalu pendek (koneksi ditutup mesin).');
        }

        if (substr($header, 0, 4) !== ZkTcpProtocol::MAGIC) {
            throw new RuntimeException(
                'Header balasan mesin tidak dikenali ('.bin2hex(substr($header, 0, 4)).'). '
                .'Pastikan port 4370 memakai protokol ZKTeco standar.'
            );
        }

        $panjang = (int) unpack('V', substr($header, 4, 4))[1];
        if ($panjang < 8 || $panjang > 64 * 1024 * 1024) {
            throw new RuntimeException('Ukuran payload balasan mesin tidak wajar ('.$panjang.' byte).');
        }

        $payload = $this->bacaTepatTcp($socket, $panjang);
        if (strlen($payload) < $panjang) {
            throw new RuntimeException('Balasan mesin terpotong ('.$panjang.' byte diminta, '.strlen($payload).' byte diterima).');
        }

        return ZkTcpProtocol::urai($payload);
    }

    /**
     * @param  resource  $socket
     */
    private function kirimPaketTcp($socket, int $command, int $sessionId, int $replyId, string $data): void
    {
        if (@fwrite($socket, ZkTcpProtocol::paket($command, $sessionId, $replyId, $data)) === false) {
            throw new RuntimeException('Gagal mengirim paket ke mesin via TCP.');
        }
    }

    /**
     * fread() pada socket bisa mengembalikan sebagian data; baca sampai utuh
     * atau timeout agar header/payload tidak terpotong.
     *
     * @param  resource  $socket
     */
    private function bacaTepatTcp($socket, int $jumlah): string
    {
        $buffer = '';
        $batas = microtime(true) + max(5, (float) config('presensi.mesin_db_timeout', 120));

        while (strlen($buffer) < $jumlah) {
            if (microtime(true) > $batas) {
                break;
            }

            $potongan = fread($socket, $jumlah - strlen($buffer));
            if ($potongan === false || $potongan === '') {
                $meta = stream_get_meta_data($socket);
                if (! empty($meta['timed_out']) || feof($socket)) {
                    break;
                }
                usleep(5000);

                continue;
            }

            $buffer .= $potongan;
        }

        return $buffer;
    }

    /**
     * @param  resource  $socket
     */
    private function abaikanBalasanTcp($socket): void
    {
        try {
            $this->terimaPaketTcp($socket);
        } catch (Throwable) {
            // Balasan untuk perintah best effort tidak wajib ada.
        }
    }

    /**
     * Minta log presensi. Firmware baru memakai CMD_DATA_WRRQ dengan payload
     * tetap 11 byte; firmware lama hanya mengenal CMD_ATTLOG_RRQ sehingga
     * dipakai sebagai cadangan bila permintaan pertama ditolak.
     *
     * @param  resource  $socket
     */
    private function mintaLogPresensiTcp($socket, int $sessionId, int &$replyId): string
    {
        $payload = hex2bin('010d000000000000000000') ?: '';

        $resp = $this->kirimDanTerimaTcp($socket, self::COMMAND_DATA_WRRQ, $sessionId, $replyId, $payload);

        if ($this->balasanGagalTcp((int) $resp['command'])) {
            $resp = $this->kirimDanTerimaTcp($socket, self::COMMAND_ATTLOG_RRQ, $sessionId, $replyId, '');
        }

        return $this->bacaBalasanLogTcp($socket, $sessionId, $replyId, $resp);
    }

    /**
     * @param  resource  $socket
     * @return array{command: int, sessionId: int, replyId: int, data: string}
     */
    private function kirimDanTerimaTcp($socket, int $command, int $sessionId, int &$replyId, string $data): array
    {
        $this->kirimPaketTcp($socket, $command, $sessionId, $replyId, $data);
        $replyId++;

        return $this->terimaPaketTcp($socket);
    }

    private function balasanGagalTcp(int $command): bool
    {
        return in_array($command, [
            self::COMMAND_ACK_ERROR,
            self::COMMAND_ACK_ERROR_DATA,
            self::COMMAND_ACK_ERROR_CMD,
            self::COMMAND_ACK_UNKNOWN,
        ], true);
    }

    /**
     * @param  resource  $socket
     * @param  array{command: int, sessionId: int, replyId: int, data: string}  $resp
     */
    private function bacaBalasanLogTcp($socket, int $sessionId, int &$replyId, array $resp): string
    {
        $perintah = (int) $resp['command'];
        $data = (string) $resp['data'];

        if ($perintah === self::COMMAND_ACK_UNAUTH) {
            throw new RuntimeException('Mesin meminta communication key.');
        }

        if ($perintah === self::COMMAND_DATA || $perintah === self::COMMAND_ACK_DATA) {
            return $data;
        }

        if ($perintah === self::COMMAND_PREPARE_DATA) {
            $ukuran = strlen($data) >= 4 ? (int) unpack('V', substr($data, 0, 4))[1] : 0;
            if ($ukuran <= 0) {
                throw new RuntimeException('Mesin menyiapkan data tetapi ukurannya tidak valid.');
            }

            return $this->kumpulkanDataTcp($socket, $ukuran);
        }

        if ($perintah === self::COMMAND_ACK_OK) {
            // Sebagian firmware membalas ACK_OK tanpa data saat tidak ada log.
            if ($data === '') {
                return '';
            }

            $ukuran = $this->ukuranDariBalasanTcp($data);
            if ($ukuran <= 0) {
                throw new RuntimeException('Mesin tidak menyertakan ukuran log presensi.');
            }

            // CMD_DATA_RDY: 4 byte nol + ukuran dataset (little endian).
            $this->kirimPaketTcp($socket, self::COMMAND_DATA_RDY, $sessionId, $replyId, pack('V', 0).pack('V', $ukuran));
            $replyId++;

            return $this->kumpulkanDataTcp($socket, $ukuran);
        }

        throw new RuntimeException('Mesin menolak permintaan log presensi (kode: '.$perintah.').');
    }

    private function ukuranDariBalasanTcp(string $data): int
    {
        $kandidat = [];

        // Struktur "data stat" CMD_DATA_WRRQ: 1 byte nol + ukuran 4 byte.
        if (strlen($data) >= 5) {
            $kandidat[] = (int) unpack('V', substr($data, 1, 4))[1];
        }

        // Sebagian firmware mengirim ukuran langsung di awal data.
        if (strlen($data) >= 4) {
            $kandidat[] = (int) unpack('V', substr($data, 0, 4))[1];
        }

        foreach ($kandidat as $ukuran) {
            if ($ukuran > 0 && $ukuran <= 64 * 1024 * 1024) {
                return $ukuran;
            }
        }

        return 0;
    }

    /**
     * @param  resource  $socket
     */
    private function kumpulkanDataTcp($socket, int $ukuran): string
    {
        $ukuran = max(1, $ukuran);
        $buffer = '';
        $batas = microtime(true) + max(10, (float) config('presensi.mesin_db_timeout', 120));

        while (strlen($buffer) < $ukuran) {
            if (microtime(true) > $batas) {
                throw new RuntimeException(
                    'Timeout menunggu data log presensi dari mesin ('.strlen($buffer).' dari '.$ukuran.' byte).'
                );
            }

            $paket = $this->terimaPaketTcp($socket);
            $perintah = (int) $paket['command'];

            if ($perintah === self::COMMAND_DATA) {
                $buffer .= (string) $paket['data'];

                continue;
            }

            if ($perintah === self::COMMAND_PREPARE_DATA) {
                continue;
            }

            if ($perintah === self::COMMAND_ACK_OK) {
                break;
            }

            if ($this->balasanGagalTcp($perintah)) {
                throw new RuntimeException('Mesin menolak pengiriman data log (kode: '.$perintah.').');
            }

            // Paket lain (mis. event realtime) diabaikan.
        }

        if ($buffer === '') {
            throw new RuntimeException('Mesin tidak mengirim data log presensi.');
        }

        return $buffer;
    }

    /**
     * Dataset log diawali 4 byte ukuran total. Coba dengan dan tanpa prefix
     * tersebut agar tetap kompatibel dengan beberapa versi firmware.
     *
     * @return list<array{nik: string, nama: string, waktu: Carbon, tipe: string}>
     */
    private function uraiLogPresensiTcp(string $mentah): array
    {
        $kandidat = strlen($mentah) > 4 ? [substr($mentah, 4), $mentah] : [$mentah];

        $data = null;
        $ukuranRecord = 0;

        foreach ($kandidat as $isi) {
            if ($isi === '') {
                continue;
            }

            $ukuran = ZkTcpProtocol::ukuranRecord($isi);
            if ($ukuran > 0) {
                $data = $isi;
                $ukuranRecord = $ukuran;

                break;
            }
        }

        if ($data === null) {
            return [];
        }

        $scans = [];
        $panjang = strlen($data);
        for ($i = 0; $i + $ukuranRecord <= $panjang; $i += $ukuranRecord) {
            $log = ZkTcpProtocol::record(substr($data, $i, $ukuranRecord), $ukuranRecord);
            if ($log === null) {
                continue;
            }

            $nik = $this->formatUserIdMesin((string) $log['userId']);

            $scans[] = [
                'nik' => $nik,
                'nama' => 'Pegawai Mesin #'.$nik,
                'waktu' => $log['waktu'],
                'tipe' => (string) $log['state'],
            ];
        }

        return $scans;
    }

    /**
     * ZKTime menyimpan No. PIN sebagai 10 digit berawalan nol, sedangkan
     * mesin mengirim user id tanpa nol di depan ("2"). Samakan formatnya
     * agar hasil tarik TCP cocok dengan users.nik hasil "Tarik NIK".
     */
    private function formatUserIdMesin(string $userId): string
    {
        $userId = trim($userId);
        $pad = (int) config('presensi.mesin_user_id_pad', 10);

        if ($pad > 0 && $userId !== '' && ctype_digit($userId) && strlen($userId) < $pad) {
            return str_pad($userId, $pad, '0', STR_PAD_LEFT);
        }

        return $userId;
    }
}
