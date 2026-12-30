<?php

namespace App\Services\Tka\Kesiapan;

use App\Models\Siswa;
use App\Models\Tka\Kesiapan\TindakLanjut;
use App\Models\Tka\Kesiapan\TindakLanjutRevisi;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Rekomendasi tindak lanjut: disusun dari kesenjangan atau tren menurun yang teramati,
 * SELALU mencantumkan alasan & referensi bukti asal, dapat ditinjau/disunting guru,
 * serta tidak pernah mengubah nilai sumber.
 */
class RekomendasiService
{
    /**
     * @param  array<string, mixed>  $profil  keluaran KesiapanService::profil()
     * @return int jumlah rekomendasi baru
     */
    public function susun(Siswa $siswa, array $profil, User $guru, string $tahunAjaran, string $semester): int
    {
        $baru = 0;
        $bukti = collect($profil['bukti']);

        foreach ($profil['indikator'] as $kode => $i) {
            $perluSaran = $i['bukti_status'] === 'cukup' && (
                in_array($i['kecenderungan'], ['perlu_dukungan', 'berkembang'], true)
                || ($i['tren']['arah'] ?? null) === 'menurun'
            );
            if (! $perluSaran) {
                continue;
            }

            $acuan = $bukti->whereIn('id', $i['bukti_ids'])->sortBy('skor')->take(5)->map(fn ($b) => [
                'id' => $b['id'],
                'sumber' => $b['sumber_label'],
                'judul' => $b['judul'],
                'tanggal' => $b['tanggal'],
                'nilai_asli' => $b['nilai_asli'],
                'skala' => $b['skala'],
                'skor' => $b['skor'],
            ])->values()->all();

            $teks = $this->teks($kode, $i, $acuan);

            $tl = TindakLanjut::query()
                ->where('siswa_id', $siswa->id)
                ->where('tahun_ajaran', $tahunAjaran)
                ->where('semester', $semester)
                ->where('indikator_kode', $kode)
                ->first();

            if (! $tl) {
                $tl = new TindakLanjut([
                    'tahun_ajaran' => $tahunAjaran,
                    'semester' => $semester,
                    'indikator_kode' => $kode,
                    'rekomendasi' => $teks,
                    'bukti_ref' => $acuan,
                ]);
                $tl->tenant_id = $siswa->tenant_id;
                $tl->siswa_id = $siswa->id;
                $tl->status = 'disarankan';
                $tl->disunting_guru = false;
                $tl->dibuat_oleh = $guru->id;
                $tl->diubah_oleh = $guru->id;

                try {
                    $tl->save();
                    $baru++;
                } catch (UniqueConstraintViolationException $e) {
                    $existing = TindakLanjut::query()
                        ->where('siswa_id', $siswa->id)
                        ->where('tahun_ajaran', $tahunAjaran)
                        ->where('semester', $semester)
                        ->where('indikator_kode', $kode)
                        ->first();

                    if (! $existing) {
                        throw $e;
                    }

                    if (! $existing->disunting_guru && $existing->status === 'disarankan') {
                        $existing->rekomendasi = $teks;
                        $existing->bukti_ref = $acuan;
                        $existing->save();
                    }
                }
            } elseif (! $tl->disunting_guru && $tl->status === 'disarankan') {
                $tl->rekomendasi = $teks;
                $tl->bukti_ref = $acuan;
                $tl->save();
            }
        }

        return $baru;
    }

    /**
     * @param  array<string, mixed>  $i
     * @param  array<int, array<string, mixed>>  $acuan
     */
    private function teks(string $kode, array $i, array $acuan): string
    {
        $katalog = (array) config("tka_kesiapan.rekomendasi.$kode", []);
        $dasar = $katalog[0] ?? 'Tinjau kembali capaian pada indikator ini bersama siswa dan rencanakan latihan terarah; evaluasi setelah asesmen berikutnya.';
        $nama = (string) config("tka_kesiapan.indikator.$kode.nama", $kode);

        $pemicu = match (true) {
            $i['kecenderungan'] === 'perlu_dukungan' => 'kecenderungan berada di kategori perlu dukungan',
            ($i['tren']['arah'] ?? null) === 'menurun' => 'terlihat penurunan skor tervalidasi antar-periode',
            default => 'indikator masih berada pada tahap berkembang',
        };

        $contohBukti = isset($acuan[0])
            ? sprintf(' (contoh bukti: %s — %s, %s)', $acuan[0]['judul'], $acuan[0]['nilai_asli'], $acuan[0]['tanggal'])
            : '';

        return sprintf(
            'Alasan: %s (%s; estimasi internal %.1f dari %d bukti%s). Saran tindak lanjut: %s',
            $nama,
            $pemicu,
            (float) ($i['estimasi_indeks_internal'] ?? $i['skor_rata']),
            (int) $i['jumlah_bukti'],
            $contohBukti,
            $dasar
        );
    }

    /**
     * @param  array{status?: string, rekomendasi?: string|null, catatan_guru?: string|null, alasan?: string|null}  $data
     */
    public function perbarui(TindakLanjut $tl, User $guru, array $data): TindakLanjut
    {
        return DB::transaction(function () use ($tl, $guru, $data) {
            $statusBaru = $data['status'] ?? $tl->status;
            $teksBaru = array_key_exists('rekomendasi', $data) && $data['rekomendasi'] !== null && trim($data['rekomendasi']) !== ''
                ? trim($data['rekomendasi']) : $tl->rekomendasi;
            $catatan = array_key_exists('catatan_guru', $data) ? $data['catatan_guru'] : $tl->catatan_guru;
            $alasan = isset($data['alasan']) && trim((string) $data['alasan']) !== '' ? trim((string) $data['alasan']) : null;

            $revisi = new TindakLanjutRevisi([
                'catatan' => $catatan,
                'alasan' => $alasan,
            ]);
            $revisi->tenant_id = $tl->tenant_id;
            $revisi->tindak_lanjut_id = $tl->id;
            $revisi->user_id = $guru->id;
            $revisi->status_sebelum = $tl->status;
            $revisi->status_sesudah = $statusBaru;
            $revisi->rekomendasi_sebelum = $tl->rekomendasi;
            $revisi->rekomendasi_sesudah = $teksBaru;
            $revisi->save();

            $teksBerubah = $teksBaru !== $tl->rekomendasi;
            $tl->status = $statusBaru;
            $tl->rekomendasi = $teksBaru;
            $tl->catatan_guru = $catatan;
            $tl->disunting_guru = $tl->disunting_guru || $teksBerubah;
            $tl->diubah_oleh = $guru->id;
            $tl->save();

            return $tl->refresh();
        });
    }
}
