<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\P5Kelompok;
use App\Models\P5NilaiSubelemen;
use App\Models\P5Projek;
use App\Models\P5TargetCapaian;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\SemesterAktifService;
use App\Services\SemesterGuard;
use App\Support\SchoolLevel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Referensi & penilaian Projek Penguatan Profil Pelajar Pancasila (P5)
 * sesuai e-Rapor SD 2025.1: target capaian, data projek + capaian profil,
 * kelompok projek, dan nilai per sub-elemen.
 */
class P5ParityController extends Controller
{
    private function faseLabels(): array
    {
        return SchoolLevel::faseLabelsForJenjang(SchoolLevel::current(TenantContext::id()));
    }

    private function periode(Request $request): array
    {
        $periode = app(SemesterAktifService::class)->currentPeriode() ?? [];
        $tahunAjaran = trim((string) $request->query('tahun_ajaran', $periode['tahun_ajaran'] ?? date('Y').'/'.(date('Y') + 1)));
        $semester = (string) $request->query('semester', $periode['semester'] ?? 'Ganjil');
        if (! in_array($semester, ['Ganjil', 'Genap'], true)) {
            $semester = 'Ganjil';
        }

        return [$tahunAjaran, $semester];
    }

    // ---------- Target Capaian ----------

    public function target(Request $request)
    {
        $dimensiFilter = trim((string) $request->query('dimensi', ''));
        $faseFilter = trim((string) $request->query('fase', ''));
        $cari = trim((string) $request->query('q', ''));

        $query = P5TargetCapaian::query()
            ->orderBy('dimensi')
            ->orderBy('fase')
            ->orderBy('elemen');

        if ($dimensiFilter !== '') {
            $query->where('dimensi', $dimensiFilter);
        }
        if ($faseFilter !== '') {
            $query->where('fase', $faseFilter);
        }
        if ($cari !== '') {
            $query->where(function ($q) use ($cari): void {
                $q->where('elemen', 'like', "%{$cari}%")
                    ->orWhere('sub_elemen', 'like', "%{$cari}%")
                    ->orWhere('capaian', 'like', "%{$cari}%");
            });
        }

        return view('admin.rapor.p5-target', [
            'targetList' => $query->paginate(50)->withQueryString(),
            'dimensiList' => P5TargetCapaian::dimensiList(),
            'faseLabels' => $this->faseLabels(),
            'dimensiFilter' => $dimensiFilter,
            'faseFilter' => $faseFilter,
            'cari' => $cari,
        ]);
    }

    public function storeTarget(Request $request)
    {
        $validated = $request->validate([
            'dimensi' => ['required', 'string', 'max:150'],
            'elemen' => ['nullable', 'string', 'max:150'],
            'sub_elemen' => ['nullable', 'string', 'max:200'],
            'fase' => ['required', 'string', 'max:4'],
            'capaian' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! in_array($validated['dimensi'], P5TargetCapaian::dimensiList(), true)) {
            return back()->withErrors(['dimensi' => 'Dimensi tidak dikenali.'])->withInput();
        }

        P5TargetCapaian::create(array_merge($validated, [
            'updated_by' => auth()->id(),
        ]));

        return redirect()->route('admin.rapor.p5.target')
            ->with('success', 'Target capaian berhasil ditambahkan.');
    }

    public function destroyTarget(P5TargetCapaian $target)
    {
        $target->delete();

        return back()->with('success', 'Target capaian berhasil dihapus.');
    }

    // ---------- Data Projek ----------

    public function projek()
    {
        $projek = P5Projek::query()
            ->with('koordinator:id,nama_lengkap')
            ->withCount('targetCapaian')
            ->orderBy('nomor')
            ->orderBy('tanggal_mulai')
            ->get();
        $targetList = P5TargetCapaian::query()
            ->orderBy('dimensi')
            ->orderBy('fase')
            ->orderBy('elemen')
            ->get();
        $guruList = User::forSchool()
            ->whereIn('peran', ['guru', 'kepsek'])
            ->where('aktif', true)
            ->orderBy('nama_lengkap')
            ->get();

        return view('admin.rapor.p5-projek', compact('projek', 'targetList', 'guruList'));
    }

    public function storeProjek(Request $request)
    {
        $validated = $request->validate([
            'nomor' => ['nullable', 'integer', 'min:1', 'max:99'],
            'nama' => ['required', 'string', 'max:255'],
            'tema' => ['required', 'string', 'max:100'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'fase' => ['nullable', 'string', 'max:4'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'kelas' => ['required', 'string', 'max:50'],
            'koordinator_id' => ['nullable', 'integer', 'exists:users,id'],
            'target_capaian_ids' => ['nullable', 'array'],
            'target_capaian_ids.*' => ['integer', 'exists:p5_target_capaian,id'],
        ]);

        $targetIds = $validated['target_capaian_ids'] ?? [];
        unset($validated['target_capaian_ids']);

        $projek = DB::transaction(function () use ($validated, $targetIds) {
            $projek = P5Projek::create($validated);
            $projek->targetCapaian()->sync($targetIds);

            return $projek;
        });

        return redirect()->route('admin.rapor.p5.projek.show', $projek)
            ->with('success', 'Data projek P5 berhasil disimpan.');
    }

    public function destroyProjek(P5Projek $projek)
    {
        $projek->delete();

        return redirect()->route('admin.rapor.p5.projek')
            ->with('success', 'Data projek P5 beserta nilainya berhasil dihapus.');
    }

    public function showProjek(Request $request, P5Projek $projek)
    {
        [$tahunAjaran, $semester] = $this->periode($request);
        $projek->load(['targetCapaian' => fn ($q) => $q->orderBy('dimensi')->orderBy('elemen'), 'koordinator:id,nama_lengkap']);

        $siswa = Siswa::query()
            ->where('aktif', true)
            ->when($projek->kelas, fn ($q) => $q->where('kelas', $projek->kelas))
            ->orderBy('nama_peserta_didik')
            ->get(['id', 'nama_peserta_didik', 'nis', 'nisn', 'kelas']);

        $nilai = P5NilaiSubelemen::query()
            ->where('projek_id', $projek->id)
            ->where('semester', $semester)
            ->where('tahun_ajaran', $tahunAjaran)
            ->get()
            ->groupBy('target_capaian_id')
            ->map(fn ($items) => $items->keyBy('siswa_id'));

        $semuaTarget = P5TargetCapaian::query()
            ->orderBy('dimensi')
            ->orderBy('fase')
            ->orderBy('elemen')
            ->get();

        return view('admin.rapor.p5-projek-show', compact(
            'projek', 'siswa', 'nilai', 'semuaTarget', 'tahunAjaran', 'semester'
        ));
    }

    public function simpanNilai(Request $request, P5Projek $projek)
    {
        $validated = $request->validate([
            'semester' => ['required', 'in:Ganjil,Genap'],
            'tahun_ajaran' => ['required', 'string', 'max:9'],
            'target_capaian_ids' => ['nullable', 'array'],
            'target_capaian_ids.*' => ['integer', 'exists:p5_target_capaian,id'],
            'nilai' => ['nullable', 'array'],
            'nilai.*' => ['array'],
            'nilai.*.*.predikat' => ['nullable', 'in:BB,MB,BSH,SB'],
            'nilai.*.*.deskripsi' => ['nullable', 'string', 'max:500'],
        ]);

        app(SemesterGuard::class)->assertTerbuka($validated['tahun_ajaran'], $validated['semester']);

        if (array_key_exists('target_capaian_ids', $validated)) {
            $projek->targetCapaian()->sync($validated['target_capaian_ids'] ?? []);
        }

        $targetIds = $projek->targetCapaian()->pluck('p5_target_capaian.id')->map(fn ($id) => (int) $id)->flip();
        $siswaIds = Siswa::query()
            ->where('aktif', true)
            ->when($projek->kelas, fn ($q) => $q->where('kelas', $projek->kelas))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        DB::transaction(function () use ($validated, $projek, $targetIds, $siswaIds): void {
            foreach ($validated['nilai'] ?? [] as $targetId => $rows) {
                $targetId = (int) $targetId;
                if (! isset($targetIds[$targetId]) || ! is_array($rows)) {
                    continue;
                }

                foreach ($rows as $siswaId => $row) {
                    $siswaId = (int) $siswaId;
                    if (! isset($siswaIds[$siswaId])) {
                        continue;
                    }

                    $predikat = $row['predikat'] ?? null;
                    $deskripsi = trim((string) ($row['deskripsi'] ?? ''));

                    if ($predikat === null && $deskripsi === '') {
                        continue;
                    }

                    P5NilaiSubelemen::updateOrCreate(
                        [
                            'projek_id' => $projek->id,
                            'siswa_id' => $siswaId,
                            'target_capaian_id' => $targetId,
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
            }
        });

        return redirect()->route('admin.rapor.p5.projek.show', [
            'projek' => $projek,
            'semester' => $validated['semester'],
            'tahun_ajaran' => $validated['tahun_ajaran'],
        ])->with('success', 'Nilai P5 per sub-elemen berhasil disimpan.');
    }

    // ---------- Import Nilai P5 ----------

    public function templateNilai(Request $request, P5Projek $projek)
    {
        [$tahunAjaran, $semester] = $this->periode($request);
        $projek->load('targetCapaian');

        $siswa = Siswa::query()
            ->where('aktif', true)
            ->when($projek->kelas, fn ($q) => $q->where('kelas', $projek->kelas))
            ->orderBy('nama_peserta_didik')
            ->get(['id', 'nama_peserta_didik', 'nisn', 'nis']);
        $nilai = P5NilaiSubelemen::query()
            ->where('projek_id', $projek->id)
            ->where('semester', $semester)
            ->where('tahun_ajaran', $tahunAjaran)
            ->get()
            ->keyBy(fn ($n) => $n->target_capaian_id.'|'.$n->siswa_id);

        return response()->streamDownload(function () use ($projek, $siswa, $nilai): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['nisn', 'nama', 'dimensi', 'elemen', 'sub_elemen', 'predikat', 'deskripsi'], ',', '"', '\\');
            foreach ($projek->targetCapaian as $target) {
                foreach ($siswa as $s) {
                    $rec = $nilai->get($target->id.'|'.$s->id);
                    fputcsv($out, [
                        $s->nisn,
                        $s->nama_peserta_didik,
                        $target->dimensi,
                        $target->elemen,
                        $target->sub_elemen,
                        $rec->predikat ?? 'BSH',
                        $rec->deskripsi ?? '',
                    ], ',', '"', '\\');
                }
            }
            fclose($out);
        }, 'template-nilai-p5-'.($projek->nomor ?? $projek->id).'.csv', ['Content-Type' => 'text/csv']);
    }

    public function importNilai(Request $request, P5Projek $projek)
    {
        $validated = $request->validate([
            'semester' => ['required', 'in:Ganjil,Genap'],
            'tahun_ajaran' => ['required', 'string', 'max:9'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        app(SemesterGuard::class)->assertTerbuka($validated['tahun_ajaran'], $validated['semester']);

        $parsed = $this->parseCsv($request->file('file'), ['nisn', 'dimensi', 'elemen', 'predikat']);
        if ($parsed === null) {
            return back()->withErrors(['file' => 'Header CSV harus: nisn,dimensi,elemen,sub_elemen,predikat,deskripsi']);
        }

        [$rows, $skipped] = $parsed;

        $projek->load('targetCapaian');
        $targetMap = [];
        $targetMapLong = [];
        foreach ($projek->targetCapaian as $target) {
            $kunciPendek = $this->kunciDimensi($target->dimensi, $target->elemen);
            $kunciPanjang = $this->kunciDimensi($target->dimensi, $target->elemen, $target->sub_elemen);
            $targetMap[$kunciPendek] ??= $target;
            $targetMapLong[$kunciPanjang] = $target;
        }

        $nisnList = collect($rows)->pluck('nisn')->map(fn ($v) => trim((string) $v))->filter()->unique()->values();
        $siswaByNisn = Siswa::query()
            ->whereIn('nisn', $nisnList)
            ->when($projek->kelas, fn ($q) => $q->where('kelas', $projek->kelas))
            ->get()
            ->keyBy(fn ($s) => trim((string) $s->nisn));

        $disimpan = 0;
        $dilewati = $skipped;

        DB::transaction(function () use ($rows, $targetMap, $targetMapLong, $siswaByNisn, $projek, $validated, &$disimpan, &$dilewati): void {
            foreach ($rows as $row) {
                $nisn = trim((string) ($row['nisn'] ?? ''));
                $dimensi = trim((string) ($row['dimensi'] ?? ''));
                $elemen = trim((string) ($row['elemen'] ?? ''));
                $subElemen = trim((string) ($row['sub_elemen'] ?? ''));
                $predikat = strtoupper(trim((string) ($row['predikat'] ?? '')));
                $deskripsi = trim((string) ($row['deskripsi'] ?? ''));

                $siswa = $siswaByNisn->get($nisn);
                $target = $subElemen !== ''
                    ? ($targetMapLong[$this->kunciDimensi($dimensi, $elemen, $subElemen)] ?? null)
                    : ($targetMap[$this->kunciDimensi($dimensi, $elemen)] ?? null);

                if ($siswa === null || $target === null || ! in_array($predikat, ['BB', 'MB', 'BSH', 'SB'], true)) {
                    $dilewati++;
                    continue;
                }

                P5NilaiSubelemen::updateOrCreate(
                    [
                        'projek_id' => $projek->id,
                        'siswa_id' => $siswa->id,
                        'target_capaian_id' => $target->id,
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

        return redirect()->route('admin.rapor.p5.projek.show', [
            'projek' => $projek,
            'semester' => $validated['semester'],
            'tahun_ajaran' => $validated['tahun_ajaran'],
        ])->with('success', "Import nilai P5 selesai: {$disimpan} disimpan, {$dilewati} baris dilewati.");
    }

    private function kunciDimensi(string $dimensi, ?string $elemen, ?string $subElemen = null): string
    {
        return mb_strtolower(trim($dimensi).'|'.trim((string) $elemen).'|'.trim((string) $subElemen));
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

    // ---------- Kelompok Projek ----------

    public function kelompok()
    {
        $kelompok = P5Kelompok::query()
            ->with('koordinator:id,nama_lengkap')
            ->withCount('anggota')
            ->orderBy('nama')
            ->get();
        $guruList = User::forSchool()
            ->whereIn('peran', ['guru', 'kepsek'])
            ->where('aktif', true)
            ->orderBy('nama_lengkap')
            ->get();

        return view('admin.rapor.p5-kelompok', [
            'kelompok' => $kelompok,
            'guruList' => $guruList,
            'faseLabels' => $this->faseLabels(),
        ]);
    }

    public function storeKelompok(Request $request)
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'tingkat' => ['nullable', 'string', 'max:10'],
            'fase' => ['nullable', 'string', 'max:4'],
            'koordinator_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $kelompok = P5Kelompok::create($validated);

        return redirect()->route('admin.rapor.p5.kelompok.show', $kelompok)
            ->with('success', 'Kelompok projek P5 berhasil ditambahkan.');
    }

    public function showKelompok(P5Kelompok $kelompok)
    {
        $kelompok->load(['anggota', 'koordinator:id,nama_lengkap']);
        $siswa = Siswa::query()
            ->where('aktif', true)
            ->orderBy('kelas')
            ->orderBy('nama_peserta_didik')
            ->get(['id', 'nama_peserta_didik', 'nis', 'nisn', 'kelas']);
        $anggotaIds = $kelompok->anggota->pluck('id')->all();

        return view('admin.rapor.p5-kelompok-show', compact('kelompok', 'siswa', 'anggotaIds'));
    }

    public function updateAnggotaKelompok(Request $request, P5Kelompok $kelompok)
    {
        $validated = $request->validate([
            'anggota' => ['nullable', 'array'],
            'anggota.*' => ['integer'],
        ]);

        $allowedIds = Siswa::query()
            ->whereIn('id', $validated['anggota'] ?? [])
            ->pluck('id')
            ->all();
        $kelompok->anggota()->sync($allowedIds);

        return back()->with('success', 'Anggota kelompok projek berhasil diperbarui.');
    }

    public function destroyKelompok(P5Kelompok $kelompok)
    {
        $kelompok->delete();

        return redirect()->route('admin.rapor.p5.kelompok')
            ->with('success', 'Kelompok projek P5 berhasil dihapus.');
    }
}
