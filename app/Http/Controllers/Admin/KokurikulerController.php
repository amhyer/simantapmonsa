<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KegiatanKokurikuler;
use App\Models\KegiatanKokurikulerDimensi;
use App\Models\KelompokKokurikuler;
use App\Models\NilaiKokurikuler;
use App\Models\P5TargetCapaian;
use App\Models\Siswa;
use App\Models\TemaKokurikuler;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\SemesterAktifService;
use App\Services\SemesterGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class KokurikulerController extends Controller
{
    public function tema()
    {
        $tema = TemaKokurikuler::withCount('kegiatan')->orderBy('nama')->get();

        return view('admin.kokurikuler.tema', compact('tema'));
    }

    public function storeTema(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'deskripsi' => 'nullable|string|max:500',
        ]);

        TemaKokurikuler::create(array_merge($validated, ['aktif' => true]));

        return redirect()->route('admin.kokurikuler.tema')
            ->with('success', 'Tema berhasil ditambahkan.');
    }

    public function destroyTema(TemaKokurikuler $tema)
    {
        $tema->delete();

        return redirect()->route('admin.kokurikuler.tema')
            ->with('success', 'Tema beserta kegiatan di dalamnya berhasil dihapus.');
    }

    public function kegiatan()
    {
        $kegiatan = KegiatanKokurikuler::with(['tema', 'kelompok', 'dimensi', 'koordinatorUser'])
            ->withCount('nilai')
            ->orderBy('nama')
            ->get();
        $tema = TemaKokurikuler::where('aktif', true)->orderBy('nama')->get();
        $guruList = User::forSchool()->whereIn('peran', ['guru', 'kepsek'])->where('aktif', true)->orderBy('nama_lengkap')->get();
        $dimensiList = P5TargetCapaian::dimensiList();

        return view('admin.kokurikuler.kegiatan', compact('kegiatan', 'tema', 'guruList', 'dimensiList'));
    }

    public function storeKegiatan(Request $request)
    {
        $tenantId = TenantContext::id() ?? $request->user()?->tenant_id;
        $validated = $request->validate([
            'tema_id' => [
                'required',
                Rule::exists('tema_kokurikuler', 'id')->where(function ($query) use ($tenantId): void {
                    $tenantId !== null
                        ? $query->where('tenant_id', $tenantId)
                        : $query->whereNull('tenant_id');
                }),
            ],
            'nama' => 'required|string|max:255',
            'kelas' => 'nullable|string|max:50',
            'koordinator' => 'nullable|string|max:255',
            'koordinator_id' => ['nullable', 'integer', 'exists:users,id'],
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
            'dimensi' => 'nullable|array',
            'dimensi.*' => 'nullable|string|max:450',
        ]);

        $dimensi = $validated['dimensi'] ?? [];
        unset($validated['dimensi']);

        TemaKokurikuler::findOrFail($validated['tema_id']);

        DB::transaction(function () use ($validated, $dimensi): void {
            $kegiatan = KegiatanKokurikuler::create(array_merge($validated, ['aktif' => true]));
            $this->simpanDimensi($kegiatan, $dimensi);
        });

        return redirect()->route('admin.kokurikuler.kegiatan')
            ->with('success', 'Kegiatan berhasil ditambahkan.');
    }

    /**
     * @param  array<int, string>  $dimensi
     */
    private function simpanDimensi(KegiatanKokurikuler $kegiatan, array $dimensi): void
    {
        $kegiatan->dimensi()->delete();
        $unik = [];
        foreach ($dimensi as $baris) {
            $baris = trim((string) $baris);
            if ($baris === '') {
                continue;
            }
            [$namaDimensi, $elemen, $subElemen] = array_pad(array_map('trim', explode('|', $baris, 3)), 3, null);
            if ($namaDimensi === '') {
                continue;
            }
            $kunci = mb_strtolower($namaDimensi.'|'.($elemen ?? ''));
            if (isset($unik[$kunci])) {
                continue;
            }
            $unik[$kunci] = true;
            KegiatanKokurikulerDimensi::create([
                'kegiatan_id' => $kegiatan->id,
                'dimensi' => $namaDimensi,
                'elemen' => $elemen !== '' ? $elemen : null,
                'sub_elemen' => $subElemen !== '' ? $subElemen : null,
            ]);
        }
    }

    public function destroyKegiatan(KegiatanKokurikuler $kegiatan)
    {
        $kegiatan->delete();

        return redirect()->route('admin.kokurikuler.kegiatan')
            ->with('success', 'Kegiatan beserta kelompok di dalamnya berhasil dihapus.');
    }

    public function nilai(Request $request)
    {
        $periode = app(SemesterAktifService::class)->currentPeriode() ?? [];
        $tahunAjaran = trim((string) $request->query('tahun_ajaran', $periode['tahun_ajaran'] ?? date('Y').'/'.(date('Y') + 1)));
        $semester = (string) $request->query('semester', $periode['semester'] ?? 'Ganjil');
        if (! in_array($semester, ['Ganjil', 'Genap'], true)) {
            $semester = 'Ganjil';
        }

        $daftarKegiatan = KegiatanKokurikuler::with('tema')
            ->where('aktif', true)
            ->orderBy('nama')
            ->get();
        $kegiatanId = (int) $request->query('kegiatan_id', 0);
        $kegiatan = $kegiatanId > 0
            ? $daftarKegiatan->firstWhere('id', $kegiatanId)
            : $daftarKegiatan->first();

        $kelasList = Siswa::query()
            ->where('aktif', true)
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->distinct()
            ->orderBy('kelas')
            ->pluck('kelas');

        $kelas = trim((string) $request->query('kelas', ''));
        if ($kelas === '') {
            $kelas = (string) ($kegiatan?->kelas ?? $kelasList->first() ?? '');
        }

        $siswa = $kegiatan
            ? Siswa::query()
                ->where('aktif', true)
                ->when($kelas !== '', fn ($q) => $q->where('kelas', $kelas))
                ->orderBy('nama_peserta_didik')
                ->get(['id', 'nama_peserta_didik', 'nis', 'nisn', 'kelas'])
            : collect();

        $nilai = $kegiatan && $siswa->isNotEmpty()
            ? NilaiKokurikuler::query()
                ->where('kegiatan_id', $kegiatan->id)
                ->where('semester', $semester)
                ->where('tahun_ajaran', $tahunAjaran)
                ->get()
                ->keyBy('siswa_id')
            : collect();

        return view('admin.kokurikuler.nilai', compact(
            'daftarKegiatan', 'kegiatan', 'kelasList', 'kelas', 'siswa', 'nilai',
            'semester', 'tahunAjaran'
        ));
    }

    public function simpanNilai(Request $request)
    {
        $validated = $request->validate([
            'kegiatan_id' => ['required', 'integer', 'exists:kegiatan_kokurikuler,id'],
            'kelas' => ['nullable', 'string', 'max:50'],
            'semester' => ['required', 'in:Ganjil,Genap'],
            'tahun_ajaran' => ['required', 'string', 'max:9'],
            'nilai' => ['required', 'array'],
            'nilai.*.predikat' => ['nullable', 'in:BB,MB,BSH,SB'],
            'nilai.*.deskripsi' => ['nullable', 'string', 'max:500'],
        ]);

        app(SemesterGuard::class)->assertTerbuka($validated['tahun_ajaran'], $validated['semester']);

        $kegiatan = KegiatanKokurikuler::findOrFail($validated['kegiatan_id']);
        $siswaIds = Siswa::query()
            ->whereIn('id', array_keys($validated['nilai']))
            ->where('aktif', true)
            ->when(trim((string) ($validated['kelas'] ?? '')) !== '', fn ($q) => $q->where('kelas', $validated['kelas']))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        DB::transaction(function () use ($validated, $kegiatan, $siswaIds): void {
            foreach ($validated['nilai'] as $siswaId => $row) {
                $siswaId = (int) $siswaId;
                if (! isset($siswaIds[$siswaId])) {
                    continue;
                }
                $predikat = $row['predikat'] ?? null;
                $deskripsi = trim((string) ($row['deskripsi'] ?? ''));
                if ($predikat === null && $deskripsi === '') {
                    continue;
                }
                NilaiKokurikuler::updateOrCreate(
                    [
                        'kegiatan_id' => $kegiatan->id,
                        'siswa_id' => $siswaId,
                        'semester' => $validated['semester'],
                        'tahun_ajaran' => $validated['tahun_ajaran'],
                    ],
                    [
                        'predikat' => $predikat ?? 'BSH',
                        'deskripsi' => $deskripsi !== '' ? $deskripsi : null,
                        'updated_by' => auth()->id(),
                    ]
                );
            }
        });

        return redirect()->route('admin.kokurikuler.nilai', [
            'kegiatan_id' => $kegiatan->id,
            'kelas' => $validated['kelas'] ?? null,
            'semester' => $validated['semester'],
            'tahun_ajaran' => $validated['tahun_ajaran'],
        ])->with('success', 'Nilai kokurikuler berhasil disimpan.');
    }

    public function templateNilai(Request $request)
    {
        $validated = $request->validate([
            'kegiatan_id' => ['required', 'integer', 'exists:kegiatan_kokurikuler,id'],
            'kelas' => ['nullable', 'string', 'max:50'],
            'semester' => ['required', 'in:Ganjil,Genap'],
            'tahun_ajaran' => ['required', 'string', 'max:9'],
        ]);

        $kegiatan = KegiatanKokurikuler::findOrFail($validated['kegiatan_id']);
        $siswa = Siswa::query()
            ->where('aktif', true)
            ->when(trim((string) ($validated['kelas'] ?? '')) !== '', fn ($q) => $q->where('kelas', $validated['kelas']))
            ->orderBy('nama_peserta_didik')
            ->get(['id', 'nama_peserta_didik', 'nisn', 'nis']);
        $nilai = NilaiKokurikuler::query()
            ->where('kegiatan_id', $kegiatan->id)
            ->where('semester', $validated['semester'])
            ->where('tahun_ajaran', $validated['tahun_ajaran'])
            ->get()
            ->keyBy('siswa_id');

        return response()->streamDownload(function () use ($siswa, $nilai): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['nisn', 'nama', 'predikat', 'deskripsi'], ',', '"', '\\');
            foreach ($siswa as $s) {
                $rec = $nilai->get($s->id);
                fputcsv($out, [
                    $s->nisn,
                    $s->nama_peserta_didik,
                    $rec->predikat ?? 'BSH',
                    $rec->deskripsi ?? '',
                ], ',', '"', '\\');
            }
            fclose($out);
        }, 'template-nilai-kokurikuler-'.$kegiatan->id.'.csv', ['Content-Type' => 'text/csv']);
    }

    public function importNilai(Request $request)
    {
        $validated = $request->validate([
            'kegiatan_id' => ['required', 'integer', 'exists:kegiatan_kokurikuler,id'],
            'kelas' => ['nullable', 'string', 'max:50'],
            'semester' => ['required', 'in:Ganjil,Genap'],
            'tahun_ajaran' => ['required', 'string', 'max:9'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        app(SemesterGuard::class)->assertTerbuka($validated['tahun_ajaran'], $validated['semester']);

        $parsed = $this->parseCsv($request->file('file'), ['nisn', 'predikat']);
        if ($parsed === null) {
            return back()->withErrors(['file' => 'Header CSV harus: nisn,predikat,deskripsi']);
        }

        [$rows, $skipped] = $parsed;
        $kegiatan = KegiatanKokurikuler::findOrFail($validated['kegiatan_id']);

        $nisnList = collect($rows)->pluck('nisn')->map(fn ($v) => trim((string) $v))->filter()->unique()->values();
        $siswaByNisn = Siswa::query()
            ->whereIn('nisn', $nisnList)
            ->where('aktif', true)
            ->when(trim((string) ($validated['kelas'] ?? '')) !== '', fn ($q) => $q->where('kelas', $validated['kelas']))
            ->get()
            ->keyBy(fn ($s) => trim((string) $s->nisn));

        $disimpan = 0;
        $dilewati = $skipped;

        DB::transaction(function () use ($rows, $siswaByNisn, $kegiatan, $validated, &$disimpan, &$dilewati): void {
            foreach ($rows as $row) {
                $nisn = trim((string) ($row['nisn'] ?? ''));
                $predikat = strtoupper(trim((string) ($row['predikat'] ?? '')));
                $deskripsi = trim((string) ($row['deskripsi'] ?? ''));
                $siswa = $siswaByNisn->get($nisn);

                if ($siswa === null || ! in_array($predikat, ['BB', 'MB', 'BSH', 'SB'], true)) {
                    $dilewati++;
                    continue;
                }

                NilaiKokurikuler::updateOrCreate(
                    [
                        'kegiatan_id' => $kegiatan->id,
                        'siswa_id' => $siswa->id,
                        'semester' => $validated['semester'],
                        'tahun_ajaran' => $validated['tahun_ajaran'],
                    ],
                    [
                        'predikat' => $predikat,
                        'deskripsi' => $deskripsi !== '' ? $deskripsi : null,
                        'updated_by' => auth()->id(),
                    ]
                );
                $disimpan++;
            }
        });

        return redirect()->route('admin.kokurikuler.nilai', [
            'kegiatan_id' => $kegiatan->id,
            'kelas' => $validated['kelas'] ?? null,
            'semester' => $validated['semester'],
            'tahun_ajaran' => $validated['tahun_ajaran'],
        ])->with('success', "Import nilai kokurikuler selesai: {$disimpan} disimpan, {$dilewati} baris dilewati.");
    }

    /**
     * @return array{0: array<int, array<string, string>>, 1: int}|null
     */
    private function parseCsv($file, array $headerWajib): ?array
    {
        $handle = fopen($file->getRealPath(), 'r');
        if (! $handle) {
            return null;
        }
        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if (! $header) {
            fclose($handle);

            return null;
        }
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);
        foreach ($headerWajib as $kolom) {
            if (! in_array($kolom, $header, true)) {
                fclose($handle);

                return null;
            }
        }
        $rows = [];
        $skipped = 0;
        while (($baris = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            if (count($baris) === 1 && trim((string) $baris[0]) === '') {
                continue;
            }
            if (count($baris) !== count($header)) {
                $skipped++;

                continue;
            }
            $rows[] = array_combine($header, $baris);
        }
        fclose($handle);

        return [$rows, $skipped];
    }

    public function kelompok()
    {
        $kelompok = KelompokKokurikuler::with(['kegiatan.tema'])->withCount('anggota')->orderBy('nama')->get();
        $kegiatan = KegiatanKokurikuler::where('aktif', true)->orderBy('nama')->get();

        return view('admin.kokurikuler.kelompok', compact('kelompok', 'kegiatan'));
    }

    public function showKelompok(KelompokKokurikuler $kelompok)
    {
        $kelompok->load(['kegiatan.tema', 'anggota']);
        $siswa = Siswa::where('aktif', true)->orderBy('nama_peserta_didik')->get(['id', 'nama_peserta_didik', 'nis', 'kelas']);
        $anggotaIds = $kelompok->anggota->pluck('id')->toArray();

        return view('admin.kokurikuler.kelompok-show', compact('kelompok', 'siswa', 'anggotaIds'));
    }

    public function storeKelompok(Request $request)
    {
        $tenantId = TenantContext::id() ?? $request->user()?->tenant_id;
        $validated = $request->validate([
            'kegiatan_id' => [
                'required',
                Rule::exists('kegiatan_kokurikuler', 'id')->where(function ($query) use ($tenantId): void {
                    $tenantId !== null
                        ? $query->where('tenant_id', $tenantId)
                        : $query->whereNull('tenant_id');
                }),
            ],
            'nama' => 'required|string|max:255',
            'keterangan' => 'nullable|string|max:500',
        ]);

        KegiatanKokurikuler::findOrFail($validated['kegiatan_id']);
        KelompokKokurikuler::create($validated);

        return redirect()->route('admin.kokurikuler.kelompok')
            ->with('success', 'Kelompok berhasil ditambahkan.');
    }

    public function destroyKelompok(KelompokKokurikuler $kelompok)
    {
        $kelompok->delete();

        return redirect()->route('admin.kokurikuler.kelompok')
            ->with('success', 'Kelompok berhasil dihapus.');
    }

    public function updateAnggota(Request $request, KelompokKokurikuler $kelompok)
    {
        $validated = $request->validate([
            'anggota' => 'nullable|array',
            'anggota.*' => 'integer',
        ]);

        // Batasi sinkronisasi hanya pada siswa milik sekolah aktif agar tidak
        // menautkan atau mencabut anggota sekolah lain.
        $allowedSiswaIds = Siswa::whereIn('id', $validated['anggota'] ?? [])->pluck('id')->all();
        $currentSchoolMemberIds = $kelompok->anggota()->pluck('siswa.id')->all();
        if (! empty($currentSchoolMemberIds)) {
            $kelompok->anggota()->detach($currentSchoolMemberIds);
        }
        if (! empty($allowedSiswaIds)) {
            $kelompok->anggota()->syncWithoutDetaching($allowedSiswaIds);
        }

        return redirect()->route('admin.kokurikuler.kelompok.show', $kelompok)
            ->with('success', 'Anggota kelompok berhasil diperbarui.');
    }
}
