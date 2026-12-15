<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NilaiErapot;
use App\Models\PengaturanGuru;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Navigation\SchoolDataAvailabilityService;
use App\Services\SemesterAktifService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PetaKelasController extends Controller
{
    private function tenantScope(): \Closure
    {
        $tenantId = TenantContext::id() ?? auth()->user()?->tenant_id;

        return fn ($q) => $tenantId !== null ? $q->where('tenant_id', $tenantId) : $q->whereNull('tenant_id');
    }

    public function daftar(Request $request)
    {
        $jenis = $request->get('jenis');
        $jenisList = ['Reguler', 'Pilihan', 'Ekskul', 'Lainnya'];

        $semesterService = app(SemesterAktifService::class);
        $activeSemesterId = $semesterService->currentId();

        $query = $semesterService->scope(
            Rombel::with(['guru', 'semester'])->withCount('siswa'),
            null,
            $activeSemesterId
        )->orderBy('nama_rombel');
        if ($jenis) {
            $kodeJenis = match ($jenis) {
                'Reguler' => ['Reguler', 'reguler', '1', '01'],
                'Pilihan' => ['Pilihan', 'pilihan', '10'],
                'Ekskul' => ['Ekskul', 'ekskul', 'Ekstrakurikuler', '9', '51'],
                'Lainnya' => ['Lainnya', 'lainnya', '16'],
                default => [$jenis],
            };
            $query->whereIn('jenis_rombel', $kodeJenis);
        }
        $rombel = $query->get();

        if ($rombel->isNotEmpty()) {
            $rombelIds = $rombel->pluck('id')->all();
            $rombelNames = $rombel->pluck('nama_rombel')->filter()->unique()->values()->all();

            $directIdsByRombel = Siswa::whereIn('rombel_id', $rombelIds)
                ->get(['id', 'rombel_id'])
                ->groupBy('rombel_id')
                ->map(fn ($items) => $items->pluck('id')->all());

            $nilaiIdsByKelas = NilaiErapot::query()
                ->when($activeSemesterId !== null, fn ($q) => $q->where(fn ($sub) => $sub->where('semester_id', $activeSemesterId)->orWhereNull('semester_id')))
                ->whereIn('kelas', $rombelNames)
                ->select(['kelas', 'siswa_id'])
                ->distinct()
                ->get()
                ->groupBy('kelas')
                ->map(fn ($items) => $items->pluck('siswa_id')->all());

            foreach ($rombel as $r) {
                $direct = $directIdsByRombel->get($r->id, []);
                $fromNilai = $nilaiIdsByKelas->get($r->nama_rombel, []);
                $r->siswa_count = count(array_unique(array_merge($direct, $fromNilai)));
            }
        }

        return view('admin.peta-kelas.daftar', compact('rombel', 'jenis', 'jenisList'));
    }

    public function detail(Rombel $rombel)
    {
        $rombel->load(['guru', 'semester']);

        $anggota = Siswa::with('guru')
            ->where(function ($q) use ($rombel): void {
                $q->where('rombel_id', $rombel->id)
                    ->orWhereExists(function ($sub) use ($rombel): void {
                        $sub->selectRaw('1')
                            ->from('nilai_erapor')
                            ->whereColumn('nilai_erapor.siswa_id', 'siswa.id')
                            ->where('nilai_erapor.kelas', $rombel->nama_rombel)
                            ->when($rombel->semester_id !== null, fn ($s) => $s->where('nilai_erapor.semester_id', $rombel->semester_id));
                    });
            })
            ->orderBy('nama_peserta_didik')
            ->get();

        $rombel->setRelation('siswa', $anggota);

        return view('admin.peta-kelas.detail', compact('rombel'));
    }

    public function hapusAnggota(Rombel $rombel, Siswa $siswa): RedirectResponse
    {
        if ((int) $siswa->rombel_id === (int) $rombel->id || $siswa->kelas === $rombel->nama_rombel) {
            $siswa->update([
                'rombel_id' => (int) $siswa->rombel_id === (int) $rombel->id ? null : $siswa->rombel_id,
                'kelas' => $siswa->kelas === $rombel->nama_rombel ? null : $siswa->kelas,
            ]);
            SchoolDataAvailabilityService::forget();
        }

        return redirect()->route('admin.peta-kelas.detail', $rombel)
            ->with('success', "Anggota {$siswa->nama_peserta_didik} berhasil dihapus dari {$rombel->nama_rombel}.");
    }

    public function hapusSemuaAnggota(Rombel $rombel): RedirectResponse
    {
        Siswa::where('rombel_id', $rombel->id)
            ->update(['rombel_id' => null, 'kelas' => null]);

        if ($rombel->semester_id !== null) {
            Siswa::where('semester_id', $rombel->semester_id)
                ->where('kelas', $rombel->nama_rombel)
                ->update(['rombel_id' => null, 'kelas' => null]);
        }

        SchoolDataAvailabilityService::forget();

        return redirect()->route('admin.peta-kelas.detail', $rombel)
            ->with('success', "Semua anggota rombel {$rombel->nama_rombel} berhasil dihapus.");
    }

    public function index()
    {
        $guru = User::forSchool()->where('peran', 'guru')->orderBy('nama_lengkap')->get();
        $siswa = app(SemesterAktifService::class)->scopeSiswa(Siswa::with('guru'))->orderBy('nama_peserta_didik')->get();
        $pengaturanGuru = PengaturanGuru::forSchool()->get();

        $siswaPerGuru = $siswa->groupBy('guru_id');
        $tidakDitugaskan = $siswa->filter(fn ($s) => empty($s->guru_id));

        $guruStats = $guru->map(function ($g) use ($siswaPerGuru, $pengaturanGuru) {
            $count = $siswaPerGuru->get($g->id, collect())->count();
            $kelasList = $pengaturanGuru->where('guru_id', $g->id)->pluck('kelas')->unique()->values();

            return [
                'guru' => $g,
                'jumlah_siswa' => $count,
                'kelas_list' => $kelasList,
            ];
        });

        return view('admin.peta-kelas.index', compact('guru', 'siswa', 'pengaturanGuru', 'guruStats', 'siswaPerGuru', 'tidakDitugaskan'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'guru_id' => 'required|exists:users,id',
            'kelas' => 'required|string|max:255',
            'mata_pelajaran' => 'nullable|string|max:255',
        ]);

        $guru = User::forSchool()->where('peran', 'guru')->findOrFail($validated['guru_id']);

        $pengaturan = PengaturanGuru::updateOrCreate(
            ['guru_id' => $guru->id],
            [
                'nama_guru' => $guru->nama_lengkap,
                'kelas' => $validated['kelas'],
                'mata_pelajaran' => $validated['mata_pelajaran'] ?? null,
                'kkm' => getKKM(),
                'semester' => 'Ganjil',
                'tahun_pelajaran' => date('Y').'/'.(date('Y') + 1),
                'pembaruan' => now(),
            ]
        );
        forgetKKMCache($guru->id, $guru->tenant_id !== null ? (int) $guru->tenant_id : null);

        $message = $pengaturan->wasRecentlyCreated
            ? 'Kelas berhasil ditambahkan ke guru.'
            : 'Pengaturan guru berhasil diperbarui.';

        return redirect()->route('admin.peta-kelas.index')
            ->with('success', $message);
    }

    public function destroy($id)
    {
        $pengaturan = PengaturanGuru::forSchool()->findOrFail($id);

        // PengaturanGuru tidak punya relasi `siswa`; hitung langsung dari guru_id.
        if (Siswa::where('guru_id', $pengaturan->guru_id)->exists()) {
            return redirect()->route('admin.peta-kelas.index')
                ->with('error', 'Tidak bisa menghapus pengaturan kelas yang masih memiliki siswa terkait.');
        }

        $guruId = (int) $pengaturan->guru_id;
        $pengaturan->delete();
        forgetKKMCache($guruId, TenantContext::id() ?? auth()->user()?->tenant_id);

        return redirect()->route('admin.peta-kelas.index')
            ->with('success', 'Pengaturan kelas berhasil dihapus.');
    }

    public function pindahSiswa(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'siswa_id' => 'required|exists:siswa,id',
            'guru_id' => 'required|exists:users,id',
            'kelas' => 'required|string',
        ]);

        $siswa = Siswa::findOrFail($validated['siswa_id']);
        $guru = User::forSchool()->where('peran', 'guru')->findOrFail($validated['guru_id']);

        $siswa->update([
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'kelas' => $validated['kelas'],
        ]);

        PengaturanGuru::firstOrCreate(
            ['guru_id' => $guru->id],
            [
                'nama_guru' => $guru->nama_lengkap,
                'kelas' => $validated['kelas'],
                'kkm' => getKKM(),
                'semester' => 'Ganjil',
                'tahun_pelajaran' => date('Y').'/'.(date('Y') + 1),
                'pembaruan' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'message' => "{$siswa->nama_peserta_didik} dipindahkan ke {$guru->nama_lengkap} ({$validated['kelas']})",
        ]);
    }

    public function keluarkanSiswa(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'siswa_id' => 'required|exists:siswa,id',
        ]);

        $siswa = Siswa::findOrFail($validated['siswa_id']);
        $nama = $siswa->nama_peserta_didik;

        $siswa->update([
            'guru_id' => null,
            'nama_guru' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => "{$nama} dikeluarkan dari kelas",
        ]);
    }

    public function getKelasOptions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'guru_id' => 'required|exists:users,id',
        ]);

        $kelasList = PengaturanGuru::forSchool()
            ->where('guru_id', $validated['guru_id'])
            ->pluck('kelas')
            ->unique()
            ->values();

        return response()->json(['kelas' => $kelasList]);
    }

    public function toggleKunciRapor(Rombel $rombel): RedirectResponse
    {
        $rombel->update(['kunci_input_rapor' => ! $rombel->kunci_input_rapor]);
        $status = $rombel->kunci_input_rapor ? 'dikunci' : 'dibuka kembali';

        return back()->with('success', "Input rapor untuk rombel {$rombel->nama_rombel} berhasil {$status}.");
    }

    public function toggleKunciSemua(): RedirectResponse
    {
        $terkunciSekarang = Rombel::apakahTerkunciGlobal();
        $targetKunci = ! $terkunciSekarang;
        $tenantId = TenantContext::id() ?? auth()->user()?->tenant_id;
        $defaultNama = ($tenantId !== null ? Tenant::whereKey($tenantId)->value('nama_sekolah') : null)
            ?: config('app.name', 'SIMANTAP');

        $sekolah = SekolahSettings::firstOrCreate(
            ['tenant_id' => $tenantId],
            [
                'guru_id' => auth()->id(),
                'nama_sekolah' => $defaultNama,
            ]
        );
        $pengaturan = is_array($sekolah->pengaturan) ? $sekolah->pengaturan : [];
        $pengaturan['kunci_input_rapor_global'] = $targetKunci;
        $sekolah->update(['pengaturan' => $pengaturan]);

        Rombel::query()->update(['kunci_input_rapor' => $targetKunci]);
        // Hapus semua versi key dashboard (v3 legacy, v4, v5) agar kartu
        // "Progres Input Data" & banner kunci tidak menyajikan cache basi.
        if ($tenantId !== null) {
            foreach (['v3', 'v4', 'v5'] as $dashVer) {
                Cache::forget('admin-dashboard:tenant:'.$dashVer.':'.$tenantId);
            }
        } else {
            foreach (['v3', 'v4'] as $dashVer) {
                Cache::forget('admin-dashboard:single:'.$dashVer);
            }
        }

        $status = $targetKunci ? 'dikunci (ditutup)' : 'dibuka kembali';

        return back()->with('success', "Akses input nilai rapor seluruh kelas berhasil {$status}.");
    }
}
