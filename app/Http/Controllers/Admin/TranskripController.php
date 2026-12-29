<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MataPelajaran;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\TranskripNilai;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\SemesterAktifService;
use App\Support\InitialPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TranskripController extends Controller
{
    private function mapelTranskrip()
    {
        return MataPelajaran::where('aktif', true)
            ->where('masuk_transkrip', true)
            ->orderBy('kelompok')
            ->orderBy('urutan')
            ->orderBy('nama')
            ->get();
    }

    private function getSetting(): array
    {
        $row = SekolahSettings::first();

        return ($row && is_array($row->pengaturan) && isset($row->pengaturan['transkrip']) && is_array($row->pengaturan['transkrip']))
            ? $row->pengaturan['transkrip']
            : [];
    }

    // ---------- Setting ----------

    public function setting()
    {
        $setting = $this->getSetting();

        return view('admin.transkrip.setting', compact('setting'));
    }

    public function updateSetting(Request $request)
    {
        $validated = $request->validate([
            'tempat' => 'nullable|string|max:100',
            'tahun_lulus' => 'nullable|string|max:9',
            'nip_kepala_sekolah' => 'nullable|string|max:50',
            'keterangan' => 'nullable|string|max:500',
        ]);

        $row = SekolahSettings::first();
        if (! $row) {
            return redirect()->route('admin.sekolah.index')
                ->with('error', 'Lengkapi Identitas Sekolah terlebih dahulu sebelum mengatur transkrip.');
        }
        $pengaturan = is_array($row->pengaturan) ? $row->pengaturan : [];
        $pengaturan['transkrip'] = $validated;
        $row->pengaturan = $pengaturan;
        $row->save();

        return redirect()->route('admin.transkrip.setting')
            ->with('success', 'Setting transkrip berhasil disimpan.');
    }

    public function mappingMapel(Request $request)
    {
        $kurikulum = trim((string) $request->query('kurikulum', 'Kurikulum SD Merdeka'));
        $tingkat = trim((string) $request->query('tingkat', '6'));
        $mapel = MataPelajaran::where('aktif', true)
            ->orderBy('urutan')
            ->orderBy('nama')
            ->get();

        return view('admin.transkrip.mapping-mapel', compact('mapel', 'kurikulum', 'tingkat'));
    }

    public function updateMappingMapel(Request $request)
    {
        $validated = $request->validate([
            'mapel' => 'required|array',
            'mapel.*.kelompok' => 'nullable|string|max:50',
            'mapel.*.urutan' => 'nullable|integer|min:0|max:999',
            'mapel.*.masuk_transkrip' => 'nullable|boolean',
        ]);

        DB::transaction(function () use ($validated): void {
            $ids = array_map('intval', array_keys($validated['mapel']));
            $existingById = $ids === []
                ? collect()
                : MataPelajaran::whereIn('id', $ids)->get()->keyBy('id');

            foreach ($validated['mapel'] as $id => $row) {
                $mapel = $existingById->get((int) $id);
                if (! $mapel) {
                    continue;
                }
                $kelompok = $row['kelompok'] ?? null;
                $urutan = (int) ($row['urutan'] ?? 0);
                $masukTranskrip = (bool) ($row['masuk_transkrip'] ?? false);

                if (
                    $mapel->kelompok !== $kelompok
                    || (int) $mapel->urutan !== $urutan
                    || (bool) $mapel->masuk_transkrip !== $masukTranskrip
                ) {
                    $mapel->update([
                        'kelompok' => $kelompok,
                        'urutan' => $urutan,
                        'masuk_transkrip' => $masukTranskrip,
                    ]);
                }
            }
        });

        return back()->with('success', 'Mapping mapel transkrip ijazah berhasil disimpan.');
    }

    // ---------- Nomor ijazah ----------

    public function nomor(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $siswa = Siswa::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($sub) => $sub
                ->where('nama_peserta_didik', 'like', "%{$q}%")
                ->orWhere('nisn', 'like', "%{$q}%")
                ->orWhere('nis', 'like', "%{$q}%")))
            ->orderBy('nama_peserta_didik')
            ->paginate(25)
            ->withQueryString();

        return view('admin.transkrip.nomor', compact('siswa', 'q'));
    }

    public function updateNomor(Request $request, Siswa $siswa)
    {
        $ijazahRule = Rule::unique('siswa', 'nomor_ijazah')
            ->ignore($siswa->id)
            ->where(fn ($q) => TenantContext::check()
                ? $q->where('tenant_id', TenantContext::id())
                : $q->whereNull('tenant_id'));

        $validated = $request->validate([
            'nomor_ijazah' => ['nullable', 'string', 'max:100', $ijazahRule],
        ]);

        $siswa->nomor_ijazah = ($validated['nomor_ijazah'] ?? null) ?: null;
        $siswa->save();

        return back()->with('success', 'Nomor ijazah berhasil disimpan.');
    }

    public function importNomor(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:2048',
        ]);

        $parsed = $this->parseCsv($request->file('file'), ['nisn', 'nomor_ijazah']);
        if ($parsed === null) {
            return back()->withErrors(['file' => 'Header CSV harus: nisn,nomor_ijazah']);
        }

        [$rows, $skipped] = $parsed;
        $updated = 0;

        DB::transaction(function () use ($rows, &$updated) {
            $nisnList = [];
            $nomorList = [];
            foreach ($rows as $row) {
                $nisn = trim((string) ($row['nisn'] ?? ''));
                $nomor = trim((string) ($row['nomor_ijazah'] ?? ''));
                if ($nisn !== '' && $nomor !== '') {
                    $nisnList[$nisn] = $nisn;
                    $nomorList[$nomor] = $nomor;
                }
            }

            if ($nisnList === []) {
                return;
            }

            $siswaByNisn = Siswa::whereIn('nisn', array_values($nisnList))
                ->get()
                ->keyBy(fn (Siswa $s): string => trim((string) $s->nisn));

            $nomorTerpakai = Siswa::whereIn('nomor_ijazah', array_values($nomorList))
                ->pluck('id', 'nomor_ijazah')
                ->all();

            foreach ($rows as $row) {
                $nisn = trim((string) ($row['nisn'] ?? ''));
                $nomor = trim((string) ($row['nomor_ijazah'] ?? ''));
                if ($nisn === '' || $nomor === '') {
                    continue;
                }
                /** @var Siswa|null $siswa */
                $siswa = $siswaByNisn->get($nisn);
                if (! $siswa) {
                    continue;
                }
                if (isset($nomorTerpakai[$nomor]) && (int) $nomorTerpakai[$nomor] !== (int) $siswa->id) {
                    continue;
                }
                $nomorLama = $siswa->nomor_ijazah;
                if ($nomorLama !== null && ($nomorTerpakai[$nomorLama] ?? null) == $siswa->id) {
                    unset($nomorTerpakai[$nomorLama]);
                }
                $siswa->nomor_ijazah = $nomor;
                $siswa->save();
                $nomorTerpakai[$nomor] = $siswa->id;
                $updated++;
            }
        });

        return back()->with('success', "Import nomor ijazah selesai: {$updated} diperbarui, {$skipped} baris dilewati.");
    }

    // ---------- Input nilai ----------

    public function input(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $siswa = Siswa::query()
            ->withCount('transkripNilai')
            ->when($q !== '', fn ($query) => $query->where(fn ($sub) => $sub
                ->where('nama_peserta_didik', 'like', "%{$q}%")
                ->orWhere('nisn', 'like', "%{$q}%")))
            ->orderBy('nama_peserta_didik')
            ->paginate(25)
            ->withQueryString();
        $jumlahMapel = $this->mapelTranskrip()->count();

        return view('admin.transkrip.input', compact('siswa', 'q', 'jumlahMapel'));
    }

    public function formInput(Siswa $siswa)
    {
        $mapel = $this->mapelTranskrip();
        $nilai = TranskripNilai::where('siswa_id', $siswa->id)
            ->get()
            ->keyBy('mata_pelajaran_id');

        return view('admin.transkrip.input-form', compact('siswa', 'mapel', 'nilai'));
    }

    public function storeInput(Request $request, Siswa $siswa)
    {
        $validated = $request->validate([
            'nilai' => 'required|array',
            'nilai.*' => 'nullable|numeric|min:0|max:100',
        ]);

        $mapelById = $this->mapelTranskrip()->keyBy('id');
        $disimpan = 0;

        DB::transaction(function () use ($validated, $mapelById, $siswa, &$disimpan) {
            $existingByMapel = TranskripNilai::where('siswa_id', $siswa->id)
                ->whereIn('mata_pelajaran_id', $mapelById->keys()->all())
                ->get()
                ->keyBy('mata_pelajaran_id');

            foreach ($mapelById as $mapelId => $mapel) {
                $mentah = $validated['nilai'][$mapelId] ?? null;
                if ($mentah === null || $mentah === '') {
                    continue;
                }
                $angka = round((float) $mentah, 2);
                $payload = [
                    'nama_mapel' => $mapel->nama,
                    'nilai_akhir' => $angka,
                    'predikat' => TranskripNilai::tentukanPredikat($angka),
                ];

                $existing = $existingByMapel->get($mapelId);
                if ($existing !== null) {
                    $existing->update($payload);
                } else {
                    $existingByMapel->put($mapelId, TranskripNilai::create([
                        'siswa_id' => $siswa->id,
                        'mata_pelajaran_id' => $mapelId,
                    ] + $payload));
                }
                $disimpan++;
            }
        });

        return redirect()->route('admin.transkrip.input')
            ->with('success', "Nilai transkrip {$siswa->nama_peserta_didik} disimpan ({$disimpan} mapel).");
    }

    // ---------- Import nilai ----------

    public function importNilai()
    {
        return view('admin.transkrip.import');
    }

    public function templateNilai()
    {
        $mapel = $this->mapelTranskrip();

        return response()->streamDownload(function () use ($mapel) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['nisn', 'kode_mapel', 'nilai_akhir']);
            foreach ($mapel as $m) {
                fputcsv($out, ['', InitialPassword::sanitizeCsvCell((string) ($m->kode ?? $m->nama)), '']);
            }
            fclose($out);
        }, 'template-transkrip.csv', ['Content-Type' => 'text/csv']);
    }

    public function storeImportNilai(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:2048',
        ]);

        $parsed = $this->parseCsv($request->file('file'), ['nisn', 'kode_mapel', 'nilai_akhir']);
        if ($parsed === null) {
            return back()->withErrors(['file' => 'Header CSV harus: nisn,kode_mapel,nilai_akhir']);
        }

        [$rows, $skipped] = $parsed;
        $mapelByKode = $this->mapelTranskrip()->keyBy(fn ($m) => strtolower(trim((string) ($m->kode ?: $m->nama))));
        $disimpan = 0;

        DB::transaction(function () use ($rows, $mapelByKode, &$disimpan) {
            $nisnList = [];
            foreach ($rows as $row) {
                $nisn = trim((string) ($row['nisn'] ?? ''));
                if ($nisn !== '') {
                    $nisnList[$nisn] = $nisn;
                }
            }

            if ($nisnList === []) {
                return;
            }

            $siswaByNisn = Siswa::whereIn('nisn', array_values($nisnList))
                ->get()
                ->keyBy(fn (Siswa $s): string => trim((string) $s->nisn));

            $siswaIds = $siswaByNisn->pluck('id')->all();
            $existingMap = [];
            if ($siswaIds !== []) {
                foreach (TranskripNilai::whereIn('siswa_id', $siswaIds)->get() as $existingRow) {
                    $existingMap[(int) $existingRow->siswa_id][(int) $existingRow->mata_pelajaran_id] = $existingRow;
                }
            }

            foreach ($rows as $row) {
                $nisn = trim((string) ($row['nisn'] ?? ''));
                $kode = strtolower(trim((string) ($row['kode_mapel'] ?? '')));
                $nilaiMentah = trim((string) ($row['nilai_akhir'] ?? ''));
                if ($nisn === '' || $kode === '' || $nilaiMentah === '' || ! is_numeric($nilaiMentah)) {
                    continue;
                }
                $angka = round((float) $nilaiMentah, 2);
                if ($angka < 0 || $angka > 100) {
                    continue;
                }
                $siswa = $siswaByNisn->get($nisn);
                $mapel = $mapelByKode->get($kode);
                if (! $siswa || ! $mapel) {
                    continue;
                }

                $payload = [
                    'nama_mapel' => $mapel->nama,
                    'nilai_akhir' => $angka,
                    'predikat' => TranskripNilai::tentukanPredikat($angka),
                ];

                $existing = $existingMap[(int) $siswa->id][(int) $mapel->id] ?? null;
                if ($existing !== null) {
                    $existing->update($payload);
                } else {
                    $existingMap[(int) $siswa->id][(int) $mapel->id] = TranskripNilai::create([
                        'siswa_id' => $siswa->id,
                        'mata_pelajaran_id' => $mapel->id,
                    ] + $payload);
                }
                $disimpan++;
            }
        });

        return back()->with('success', "Import nilai transkrip selesai: {$disimpan} disimpan, {$skipped} baris dilewati.");
    }

    // ---------- Cetak ----------

    public function cetak(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $kelasFilter = trim((string) $request->query('kelas', ''));

        $semesterService = app(SemesterAktifService::class);
        $activeSemesterId = $semesterService->currentId();

        $rombelKelas6 = $semesterService->scope(
            Rombel::where('tingkat', '6'),
            null,
            $activeSemesterId
        )
            ->orderBy('nama_rombel')
            ->get(['id', 'nama_rombel']);

        $rombelIds = $rombelKelas6->pluck('id')->all();
        $kelasList = $rombelKelas6->pluck('nama_rombel')->unique()->values();

        $siswaQuery = $semesterService->scope(Siswa::query(), null, $activeSemesterId)
            ->where('aktif', true)
            ->withCount('transkripNilai');

        if (! empty($rombelIds)) {
            $siswaQuery->whereIn('rombel_id', $rombelIds);
        } else {
            // Fallback bila belum ada tabel/baris rombel tingkat 6: cocokkan nama kelas 6 / VI.
            $siswaQuery->where(function ($sub): void {
                $sub->where('kelas', 'like', '6%')
                    ->orWhere('kelas', 'like', 'Kelas 6%')
                    ->orWhere('kelas', 'like', 'VI%')
                    ->orWhere('kelas', 'like', 'Kelas VI%');
            });
        }

        if ($kelasFilter !== '') {
            $matchingIds = $rombelKelas6->where('nama_rombel', $kelasFilter)->pluck('id')->all();
            if (! empty($matchingIds)) {
                $siswaQuery->whereIn('rombel_id', $matchingIds);
            } else {
                $siswaQuery->where('kelas', $kelasFilter);
            }
        }

        $siswa = $siswaQuery
            ->when($q !== '', fn ($query) => $query->where(fn ($sub) => $sub
                ->where('nama_peserta_didik', 'like', "%{$q}%")
                ->orWhere('nisn', 'like', "%{$q}%")))
            ->orderBy('kelas')
            ->orderBy('nama_peserta_didik')
            ->paginate(25)
            ->withQueryString();

        return view('admin.transkrip.cetak', compact('siswa', 'q', 'kelasList', 'kelasFilter'));
    }

    public function showCetak(Siswa $siswa)
    {
        $nilai = TranskripNilai::where('siswa_id', $siswa->id)
            ->with('mapel')
            ->get()
            ->sortBy(fn ($n) => sprintf('%s-%05d-%s', $n->mapel->kelompok ?? 'ZZ', (int) ($n->mapel->urutan ?? 99999), $n->nama_mapel))
            ->values();
        $sekolah = SekolahSettings::first();
        $setting = $this->getSetting();
        $rata = $nilai->count() ? round($nilai->avg('nilai_akhir'), 2) : null;

        return view('admin.transkrip.cetak-show', compact('siswa', 'nilai', 'sekolah', 'setting', 'rata'));
    }

    // ---------- Util ----------

    /**
     * @return array{0: array<int, array<string, string>>, 1: int}|null
     */
    private function parseCsv($file, array $headerWajib): ?array
    {
        $handle = fopen($file->getRealPath(), 'r');
        if (! $handle) {
            return null;
        }
        $header = fgetcsv($handle);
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
        while (($baris = fgetcsv($handle)) !== false) {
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
}
