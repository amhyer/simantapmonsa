<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Siswa;
use App\Services\Media\SiswaFotoStorage;
use App\Services\Referensi\FotoSiswaReferensiService;
use App\Services\SemesterAktifService;
use Illuminate\Http\Request;

/**
 * Pengelolaan foto peserta didik (daftar, unggah satuan, unggah massal/ZIP, hapus, reset).
 */
class FotoSiswaController extends Controller
{
    public function fotoSiswa(Request $request)
    {
        $validated = $request->validate([
            'kelas' => ['nullable', 'string', 'max:50'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $kelasDipilih = trim((string) ($validated['kelas'] ?? ''));
        $cari = trim((string) ($validated['q'] ?? ''));
        $perPage = max(1, (int) config('simantap.foto_siswa_per_page', 50));

        $semesterService = app(SemesterAktifService::class);
        $total = $semesterService->scopeSiswa(Siswa::query())->count();
        $denganFoto = $semesterService->scopeSiswa(Siswa::whereNotNull('foto'))->count();
        $daftarKelas = $semesterService->scopeSiswa(Siswa::query())
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->distinct()
            ->orderBy('kelas')
            ->pluck('kelas');

        $daftar = $semesterService->scopeSiswa(Siswa::query())
            ->select(['id', 'uuid', 'nama_peserta_didik', 'nis', 'nisn', 'kelas', 'foto'])
            ->when($kelasDipilih !== '', fn ($q) => $q->where('kelas', $kelasDipilih))
            ->when($cari !== '', function ($q) use ($cari): void {
                $like = '%'.mb_strtolower($cari).'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->whereRaw('LOWER(nama_peserta_didik) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(COALESCE(nis, '')) LIKE ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(nisn, '')) LIKE ?", [$like]);
                });
            })
            ->orderBy('nama_peserta_didik')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.referensi.foto-siswa', compact(
            'total',
            'denganFoto',
            'daftar',
            'daftarKelas',
            'kelasDipilih',
            'cari'
        ));
    }

    public function storeFotoSiswaSatuan(Request $request, Siswa $siswa, SiswaFotoStorage $fotoStorage)
    {
        $this->authorize('manage', $siswa);
        $request->validate([
            'foto' => 'required|image|mimes:jpeg,jpg,png,webp|max:2048',
        ], [
            'foto.image' => 'File harus berupa gambar.',
            'foto.mimes' => 'Format gambar harus jpeg, jpg, png, atau webp.',
            'foto.max' => 'Ukuran gambar maksimal 2MB.',
        ]);

        $newPath = $fotoStorage->storeUploadedFile($request->file('foto'));
        if ($newPath === null) {
            return back()->withErrors(['foto' => 'File gambar tidak valid.']);
        }

        $fotoStorage->deleteFromAllDisks($siswa->foto);
        $siswa->update(['foto' => $newPath]);

        return back()->with('success', "Foto {$siswa->nama_peserta_didik} berhasil diperbarui.");
    }

    public function storeFotoSiswa(Request $request, FotoSiswaReferensiService $fotoService)
    {
        $request->validate([
            'foto' => 'nullable|array|max:100',
            'foto.*' => 'image|mimes:jpeg,jpg,png,webp|max:2048',
            'file_zip' => 'nullable|file|mimes:zip|max:51200',
            'reset_semua' => 'nullable|boolean',
        ], [
            'foto.*.image' => 'Semua file harus berupa gambar.',
            'foto.*.mimes' => 'Format gambar harus jpeg, jpg, png, atau webp.',
            'foto.*.max' => 'Ukuran tiap gambar maksimal 2MB.',
            'file_zip.mimes' => 'File arsip harus berformat .zip.',
            'file_zip.max' => 'Ukuran file .zip maksimal 50MB.',
        ]);

        if (! $request->hasFile('foto') && ! $request->hasFile('file_zip')) {
            return back()->with('error', 'Pilih file foto (.jpg/.png/.webp) atau arsip .zip terlebih dahulu.');
        }

        $hasil = $fotoService->importMassal(
            $request->file('file_zip'),
            $request->hasFile('foto') ? $request->file('foto') : [],
            $request->boolean('reset_semua'),
        );

        return redirect()->route('admin.referensi.foto-siswa')->with([
            'success' => "{$hasil['cocok']} foto berhasil dipasangkan, ".count($hasil['tidak_cocok']).' tidak cocok.',
            'foto_tidak_cocok' => array_slice($hasil['tidak_cocok'], 0, 20),
        ]);
    }

    public function destroyFotoSiswa(Siswa $siswa, SiswaFotoStorage $fotoStorage)
    {
        $this->authorize('manage', $siswa);
        $fotoStorage->deleteFromAllDisks($siswa->foto);
        $siswa->update(['foto' => null]);

        return back()->with('success', "Foto {$siswa->nama_peserta_didik} berhasil dihapus.");
    }

    public function resetSemuaFotoSiswa(FotoSiswaReferensiService $fotoService)
    {
        $jumlah = $fotoService->resetSemua();

        return back()->with('success', "Berhasil mereset {$jumlah} foto siswa.");
    }
}
