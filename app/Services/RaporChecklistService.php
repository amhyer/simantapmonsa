<?php

namespace App\Services;

use App\Models\CatatanWali;
use App\Models\JadwalPelajaran;
use App\Models\Kehadiran;
use App\Models\MataPelajaran;
use App\Models\NilaiErapot;
use App\Models\P5NilaiSubelemen;
use App\Models\P5Penilaian;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\SikapSiswa;
use App\Models\Siswa;
use App\Models\TanggalRapor;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Checklist kesiapan rapor 21 butir (parity e-Rapor SD 2025.1).
 *
 * Nilai yang di-cache hanya skalar/array (bukan model Eloquent), sesuai
 * aturan AGENTS.md. Cache pendek 60 detik agar perubahan admin cepat terlihat.
 */
class RaporChecklistService
{
    /**
     * @return array<int, array{label: string, done: bool, detail: string, url: string|null}>
     */
    public function build(): array
    {
        $tenantId = TenantContext::id();
        $key = 'rapor-checklist:v1:'.($tenantId ?? 'single');

        return Cache::remember($key, 60, fn (): array => $this->items());
    }

    /**
     * @return array<int, array{label: string, done: bool, detail: string, url: string|null}>
     */
    private function items(): array
    {
        $sekolah = SekolahSettings::first();
        $pengaturan = is_array($sekolah?->pengaturan) ? $sekolah->pengaturan : [];

        $hasil = [];

        $hasil[] = $this->item(
            'Identitas sekolah lengkap',
            filled($sekolah?->nama_sekolah) && filled($sekolah?->npsn) && filled($sekolah?->kepala_sekolah),
            filled($sekolah?->nama_sekolah) ? 'NPSN '.($sekolah?->npsn ?: '-').' • Kepsek '.($sekolah?->kepala_sekolah ?: '-') : 'Belum diisi',
            'admin.sekolah.index'
        );

        $hasil[] = $this->item(
            'Data guru / PTK',
            User::where('peran', 'guru')->exists() || Ptk::exists(),
            (string) (User::where('peran', 'guru')->count() ?: Ptk::count()).' guru terdaftar',
            'admin.referensi.guru'
        );

        $hasil[] = $this->item(
            'Data siswa aktif',
            Siswa::where('aktif', true)->exists(),
            Siswa::where('aktif', true)->count().' siswa aktif',
            'admin.users.siswa'
        );

        $hasil[] = $this->item(
            'Rombel / kelas',
            Rombel::exists(),
            Rombel::count().' rombel',
            'admin.peta-kelas.index'
        );

        $hasil[] = $this->item(
            'Wali kelas ditetapkan',
            Rombel::whereNotNull('guru_id')->exists(),
            Rombel::whereNotNull('guru_id')->count().' rombel memiliki wali',
            'admin.peta-kelas.index'
        );

        $hasil[] = $this->item(
            'Pembelajaran / jadwal',
            JadwalPelajaran::exists(),
            JadwalPelajaran::count().' pembelajaran',
            'admin.referensi.pembelajaran'
        );

        $hasil[] = $this->item(
            'Mata pelajaran aktif',
            MataPelajaran::where('aktif', true)->exists(),
            MataPelajaran::where('aktif', true)->count().' mapel aktif',
            'admin.mapel.index'
        );

        $hasil[] = $this->item(
            'Mapping / urutan mapel rapor',
            MataPelajaran::where('urutan', '>', 0)->orWhereNotNull('kelompok')->exists(),
            'Atur urutan & kelompok mapel',
            'admin.referensi.mapping-rapor'
        );

        $hasil[] = $this->item(
            'Logo sekolah',
            filled($pengaturan['logo_sekolah'] ?? null),
            filled($pengaturan['logo_sekolah'] ?? null) ? 'Sudah diunggah' : 'Belum diunggah',
            'admin.referensi.logo-ttd'
        );

        $hasil[] = $this->item(
            'Tanda tangan kepala sekolah',
            filled($pengaturan['ttd_kepsek'] ?? null),
            filled($pengaturan['ttd_kepsek'] ?? null) ? 'Sudah diunggah' : 'Belum diunggah',
            'admin.referensi.logo-ttd'
        );

        $hasil[] = $this->item(
            'Tanda tangan wali kelas',
            Schema::hasColumn('users', 'ttd_wali') && User::whereNotNull('ttd_wali')->exists(),
            Schema::hasColumn('users', 'ttd_wali')
                ? User::whereNotNull('ttd_wali')->count().' wali kelas'
                : 'Kolom belum tersedia',
            'admin.referensi.logo-ttd'
        );

        $hasil[] = $this->item(
            'Tanggal rapor',
            TanggalRapor::exists(),
            TanggalRapor::exists() ? 'Sudah diatur' : 'Belum diatur',
            'admin.referensi.tanggal-rapor'
        );

        $hasil[] = $this->item(
            'Foto siswa',
            Siswa::whereNotNull('foto')->exists(),
            Siswa::whereNotNull('foto')->count().' siswa memiliki foto',
            'admin.referensi.foto-siswa'
        );

        $adaTp = Schema::hasTable('pm_tujuan_pembelajaran')
            && \App\Models\PembelajaranMendalam\TujuanPembelajaranPm::exists();
        $hasil[] = $this->item(
            'Tujuan pembelajaran (TP)',
            $adaTp,
            $adaTp ? 'TP sudah tersedia' : 'Belum ada TP',
            'admin.verifikasi-tp-cp.index'
        );

        $hasil[] = $this->item(
            'Nilai rapor terisi',
            NilaiErapot::whereNotNull('nilai_akhir')->exists(),
            NilaiErapot::whereNotNull('nilai_akhir')->count().' baris nilai',
            'admin.penilaian.status'
        );

        $hasil[] = $this->item(
            'Deskripsi capaian mapel',
            NilaiErapot::whereNotNull('deskripsi_capaian')->exists(),
            NilaiErapot::whereNotNull('deskripsi_capaian')->count().' deskripsi',
            'admin.penilaian.status'
        );

        $hasil[] = $this->item(
            'Kehadiran siswa',
            Kehadiran::exists(),
            Kehadiran::count().' catatan kehadiran',
            'admin.penilaian.status'
        );

        $hasil[] = $this->item(
            'Catatan wali kelas',
            Schema::hasTable('catatan_wali') && CatatanWali::exists(),
            Schema::hasTable('catatan_wali')
                ? CatatanWali::count().' catatan'
                : 'Tabel belum tersedia',
            'admin.rapor.catatan-sikap'
        );

        $hasil[] = $this->item(
            'Sikap spiritual & sosial (P3)',
            Schema::hasTable('sikap_siswa') && SikapSiswa::exists(),
            Schema::hasTable('sikap_siswa')
                ? SikapSiswa::count().' siswa terisi'
                : 'Tabel belum tersedia',
            'admin.rapor.catatan-sikap'
        );

        $adaP5 = (Schema::hasTable('p5_nilai_subelemen') && P5NilaiSubelemen::exists())
            || (Schema::hasTable('p5_penilaian') && P5Penilaian::exists());
        $hasil[] = $this->item(
            'Nilai projek P5',
            $adaP5,
            $adaP5 ? 'Nilai P5 sudah diisi' : 'Belum ada nilai P5',
            'admin.rapor.p5.index'
        );

        $terkunci = Rombel::where('kunci_input_rapor', true)->exists();
        $hasil[] = $this->item(
            'Kunci input nilai (opsional)',
            true,
            $terkunci ? 'Sedang ditutup' : 'Sedang dibuka',
            'admin.dashboard'
        );

        return $hasil;
    }

    /**
     * @return array{label: string, done: bool, detail: string, url: string|null}
     */
    private function item(string $label, bool $done, string $detail, ?string $routeName = null): array
    {
        $url = null;
        if ($routeName !== null) {
            try {
                $url = route($routeName);
            } catch (\Throwable) {
                $url = null;
            }
        }

        return [
            'label' => $label,
            'done' => $done,
            'detail' => $detail,
            'url' => $url,
        ];
    }
}
