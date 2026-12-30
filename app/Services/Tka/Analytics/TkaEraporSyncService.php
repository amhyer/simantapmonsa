<?php

namespace App\Services\Tka\Analytics;

use App\Models\Nilai;
use App\Models\NilaiErapot;
use App\Models\PengaturanGuru;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Tka\EraporSyncLog;
use App\Models\Tka\StudentAssessment;
use App\Models\User;
use App\Services\AktivitasService;
use App\Services\JadwalPelajaranResolver;
use App\Services\SemesterAktifService;
use App\Services\SemesterGuard;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TkaEraporSyncService
{
    /**
     * Sinkronkan capaian kognitif TKA siswa ke tabel `nilai` (penilaian harian/kognitif)
     * sekaligus `nilai_erapor` (alur e-Rapor resmi beserta audit rantai hash).
     *
     * @param  array<string, mixed>  $profile
     * @param  array{mata_pelajaran: string, komponen_target?: string, semester?: string, tahun_ajaran?: string, semester_id?: int|null}  $options
     */
    public function sync(Siswa $siswa, User $guru, array $profile, array $options): EraporSyncLog
    {
        if (($profile['jumlah_pengujian'] ?? 0) === 0) {
            throw new RuntimeException("Siswa {$siswa->nama_peserta_didik} belum memiliki data penilaian atau simulasi TKA untuk disinkronkan.");
        }

        $mapel = trim((string) ($options['mata_pelajaran'] ?? 'Matematika'));
        $komponen = in_array($options['komponen_target'] ?? 'sumatif', ['formatif', 'sumatif', 'sumatif_akhir'], true)
            ? (string) $options['komponen_target']
            : 'sumatif';

        $pengaturan = PengaturanGuru::query()->where('guru_id', $guru->id)->first();
        $semesterModel = ! empty($options['semester_id'])
            ? Semester::find($options['semester_id'])
            : app(SemesterAktifService::class)->current();

        $semesterLabel = $options['semester']
            ?? ($semesterModel ? ucfirst(strtolower((string) $semesterModel->nama_semester)) : null)
            ?? ($pengaturan->semester ?? 'Ganjil');
        if (! in_array($semesterLabel, ['Ganjil', 'Genap'], true)) {
            $semesterLabel = str_contains(strtolower($semesterLabel), 'genap') ? 'Genap' : 'Ganjil';
        }

        $tahunAjaran = $options['tahun_ajaran']
            ?? ($semesterModel->tahun_ajaran ?? null)
            ?? ($pengaturan->tahun_pelajaran ?? (date('Y').'/'.(date('Y') + 1)));

        app(SemesterGuard::class)->assertTerbuka(
            (string) $tahunAjaran,
            (string) $semesterLabel,
            $semesterModel?->id !== null ? (int) $semesterModel->id : null,
        );

        $kkm = (int) ($pengaturan->kkm ?? getKKM());
        $bobot = ($pengaturan->pengaturan ?? [])['bobot_erapor']
            ?? ['formatif' => 0.30, 'sumatif' => 0.40, 'sumatif_akhir' => 0.30];

        $skorKonversi = round(max(0.0, min(100.0, (float) $profile['skor_kognitif'])), 2);
        $latestAssessment = StudentAssessment::query()
            ->where('siswa_id', $siswa->id)
            ->latest('tanggal_penilaian')
            ->latest('id')
            ->first();

        $measured = array_filter($profile['indikator_scores'], fn (array $d) => $d['terukur']);
        uasort($measured, fn (array $a, array $b) => $b['skor'] <=> $a['skor']);
        $indikatorTertinggi = array_key_first($measured) ?? 'penalaran kognitif TKA';
        $indikatorTerendah = count($measured) > 1 ? array_key_last($measured) : null;

        $jadwalId = app(JadwalPelajaranResolver::class)->resolve(
            $guru->id,
            $mapel,
            (string) $siswa->kelas,
            $semesterLabel,
            $tahunAjaran
        );

        return DB::transaction(function () use (
            $siswa,
            $guru,
            $mapel,
            $komponen,
            $semesterLabel,
            $tahunAjaran,
            $semesterModel,
            $kkm,
            $bobot,
            $skorKonversi,
            $latestAssessment,
            $indikatorTertinggi,
            $indikatorTerendah,
            $jadwalId,
            $profile
        ) {
            app(SemesterGuard::class)->lockTerbuka(
                (string) $tahunAjaran,
                (string) $semesterLabel,
                $semesterModel?->id !== null ? (int) $semesterModel->id : null,
            );

            $judulPenilaian = "Integrasi Kognitif TKA ({$semesterLabel} {$tahunAjaran})";

            $jenisNilai = match ($komponen) {
                'formatif' => 'Tugas',
                'sumatif_akhir' => 'PAS',
                default => 'Ulangan Harian',
            };

            $semesterTargetId = $semesterModel?->id !== null ? (int) $semesterModel->id : null;
            $kunciNilai = [
                'siswa_id' => $siswa->id,
                'guru_id' => $guru->id,
                'mata_pelajaran' => $mapel,
                // `nilai.jenis` adalah enum (Tugas/Ulangan Harian/Praktik/PTS/PAS):
                // nilai di luar daftar itu melanggar check constraint PostgreSQL
                // (nilai_jenis_check) dan membuat sinkronisasi gagal diam-diam.
                'jenis' => $jenisNilai,
                'judul_penilaian' => $judulPenilaian,
            ];
            $payloadNilai = [
                'tenant_id' => $siswa->tenant_id,
                'semester_id' => $semesterTargetId,
                'nama_guru' => $guru->nama_lengkap,
                'nama_siswa' => $siswa->nama_peserta_didik,
                'tanggal' => now()->toDateString(),
                'nilai' => $skorKonversi,
                'rekaman' => [
                    'sumber' => 'tka_kognitif',
                    'komponen_target' => $komponen,
                    'zona_kemampuan' => $profile['zona_kemampuan'],
                    'jumlah_pengujian' => $profile['jumlah_pengujian'],
                ],
            ];

            $existingNilai = ($semesterTargetId !== null
                ? Nilai::query()->where($kunciNilai)->where('semester_id', $semesterTargetId)->first()
                : null)
                ?? Nilai::query()->where($kunciNilai)->whereNull('semester_id')->first();

            if ($existingNilai !== null) {
                $existingNilai->update($payloadNilai);
                $nilaiRow = $existingNilai;
            } else {
                $nilaiRow = Nilai::query()->create($kunciNilai + $payloadNilai);
            }

            $erapor = NilaiErapot::query()
                ->where('siswa_id', $siswa->id)
                ->where('mata_pelajaran', $mapel)
                ->where('semester', $semesterLabel)
                ->where('tahun_ajaran', $tahunAjaran)
                ->first();

            $kolomTarget = 'nilai_'.$komponen;
            if (! $erapor) {
                $erapor = new NilaiErapot([
                    'tenant_id' => $siswa->tenant_id,
                    'siswa_id' => $siswa->id,
                    'guru_id' => $guru->id,
                    'jadwal_pelajaran_id' => $jadwalId,
                    'mata_pelajaran' => $mapel,
                    'kelas' => (string) $siswa->kelas,
                    'semester' => $semesterLabel,
                    'tahun_ajaran' => $tahunAjaran,
                    'fase' => TkaClassHeatmapBuilder::inferFaseFromKelas((string) $siswa->kelas),
                    'nilai_formatif' => $skorKonversi,
                    'nilai_sumatif' => $skorKonversi,
                    'nilai_sumatif_akhir' => $skorKonversi,
                ]);
            } else {
                $erapor->guru_id = $guru->id;
                $erapor->kelas = (string) $siswa->kelas;
                if ($jadwalId !== null && $erapor->jadwal_pelajaran_id === null) {
                    $erapor->jadwal_pelajaran_id = $jadwalId;
                }
                $erapor->{$kolomTarget} = $skorKonversi;
            }

            $erapor->capaian_tertinggi = 'indikator TKA '.strtolower($indikatorTertinggi);
            if ($indikatorTerendah !== null && ($profile['indikator_scores'][$indikatorTerendah]['skor'] ?? 100) < 75) {
                $erapor->capaian_terendah = 'indikator TKA '.strtolower($indikatorTerendah);
            }

            $erapor->nilai_akhir = $erapor->hitungNilaiAkhir(
                (float) ($bobot['formatif'] ?? 0.30),
                (float) ($bobot['sumatif'] ?? 0.40),
                (float) ($bobot['sumatif_akhir'] ?? 0.30)
            );
            $erapor->predikat = $erapor->generatePredikat($kkm);
            $erapor->deskripsi_capaian = $erapor->generateDeskripsi();
            $erapor->save();

            $syncLog = EraporSyncLog::create([
                'tenant_id' => $siswa->tenant_id,
                'siswa_id' => $siswa->id,
                'guru_id' => $guru->id,
                'semester_id' => $semesterModel?->id,
                'assessment_id' => $latestAssessment?->id,
                'nilai_id' => $nilaiRow->id,
                'nilai_erapor_id' => $erapor->id,
                'mata_pelajaran' => $mapel,
                'komponen_target' => $komponen,
                'skor_tka_konversi' => $skorKonversi,
                'nilai_akhir_erapor' => $erapor->nilai_akhir,
                'ringkasan_sumber' => [
                    'skor_kognitif' => $profile['skor_kognitif'],
                    'zona_kemampuan' => $profile['zona_kemampuan'],
                    'jumlah_pengujian' => $profile['jumlah_pengujian'],
                    'indikator_tertinggi' => $indikatorTertinggi,
                    'indikator_terendah' => $indikatorTerendah,
                ],
                'synced_at' => now(),
            ]);

            AktivitasService::log(
                'ubah',
                'Sinkronisasi TKA ke Penilaian & e-Rapor',
                "Skor kognitif TKA {$siswa->nama_peserta_didik} ({$skorKonversi}) disinkronkan ke {$mapel} ({$komponen}).",
                'nilai_erapor',
                $erapor->id,
                null,
                [
                    'siswa_id' => $siswa->id,
                    'mata_pelajaran' => $mapel,
                    'komponen' => $komponen,
                    'skor_tka' => $skorKonversi,
                    'nilai_akhir_erapor' => $erapor->nilai_akhir,
                ]
            );

            return $syncLog;
        });
    }
}
