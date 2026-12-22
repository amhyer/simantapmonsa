<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Nilai;
use App\Models\PengaturanGuru;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\SemesterAktifService;
use App\Services\SemesterGuard;
use App\Traits\SyncableToSheet;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class NilaiController extends Controller
{
    use SyncableToSheet;

    public function index(Request $request)
    {
        $guruId = auth()->id();
        $semesterService = app(SemesterAktifService::class);
        $requestedSemesterId = $request->input('semester_id');
        $filterSemesterId = is_numeric($requestedSemesterId) && (int) $requestedSemesterId > 0
            ? $semesterService->findForTenant((int) $requestedSemesterId)?->id
            : $semesterService->currentId();
        $nilai = $semesterService->scope(Nilai::where('guru_id', $guruId), 'nilai', $filterSemesterId)
            ->latest('tanggal')
            ->get();

        $kelasList = Siswa::where('aktif', true)->whereNull('archived_at')
            ->distinct()->orderBy('kelas')->pluck('kelas')->filter()->values();
        $selectedKelas = $request->input('kelas')
            ?? Rombel::where('guru_id', $guruId)->value('nama_rombel')
            ?? PengaturanGuru::where('guru_id', $guruId)->value('kelas')
            ?? $kelasList->first();

        $query = Siswa::where('aktif', true)->whereNull('archived_at');
        if ($selectedKelas) {
            $query->where('kelas', $selectedKelas);
        } else {
            $query->where('guru_id', $guruId);
        }
        $siswa = $query->orderBy('nama_peserta_didik')->get();
        if ($siswa->isEmpty()) {
            $siswa = Siswa::where('guru_id', $guruId)->where('aktif', true)->get();
        }

        return view('guru.nilai.index', compact('nilai', 'siswa', 'kelasList', 'selectedKelas'));
    }

    public function create(Request $request)
    {
        $guruId = auth()->id();
        $kelasList = Siswa::where('aktif', true)->whereNull('archived_at')
            ->distinct()->orderBy('kelas')->pluck('kelas')->filter()->values();
        $selectedKelas = $request->input('kelas')
            ?? Rombel::where('guru_id', $guruId)->value('nama_rombel')
            ?? PengaturanGuru::where('guru_id', $guruId)->value('kelas')
            ?? $kelasList->first();

        $query = Siswa::where('aktif', true)->whereNull('archived_at');
        if ($selectedKelas) {
            $query->where('kelas', $selectedKelas);
        } else {
            $query->where('guru_id', $guruId);
        }
        $siswa = $query->orderBy('nama_peserta_didik')->get();
        if ($siswa->isEmpty()) {
            $siswa = Siswa::where('guru_id', $guruId)->where('aktif', true)->get();
        }

        return view('guru.nilai.create', compact('siswa', 'kelasList', 'selectedKelas'));
    }

    public function store(Request $request)
    {
        $guru = auth()->user();
        $tenantId = TenantContext::id() ?? $guru?->tenant_id;
        $tenantScope = fn ($q) => $tenantId !== null ? $q->where('tenant_id', $tenantId) : $q->whereNull('tenant_id');

        $validated = $request->validate([
            'siswa_id' => ['required', Rule::exists('siswa', 'id')->where($tenantScope)],
            'tanggal' => 'required|date',
            'jenis' => 'required|in:Tugas,Ulangan Harian,Praktik,PTS,PAS',
            'judul_penilaian' => 'required|string|max:255',
            'mata_pelajaran' => 'required|string|max:100',
            'nilai' => 'required|numeric|min:0|max:100',
        ]);

        $siswa = Siswa::where('aktif', true)->whereNull('archived_at')->find($validated['siswa_id']);
        if (! $siswa) {
            return back()->withErrors(['siswa_id' => 'Siswa aktif tidak ditemukan.'])->withInput();
        }
        if (empty($siswa->dapodik_id) && $siswa->guru_id !== null && $siswa->guru_id !== $guru->id) {
            return back()->withErrors(['siswa_id' => 'Siswa tidak ditemukan atau bukan milik Anda.'])->withInput();
        }
        if ($siswa->kelas && Rombel::apakahTerkunciUntukKelas($siswa->kelas)) {
            return back()->with('error', "Input nilai untuk kelas {$siswa->kelas} sedang dikunci oleh Admin Sekolah.")->withInput();
        }

        // Semester ditentukan dari TANGGAL nilai & dikunci (`FOR SHARE`) di dalam
        // transaksi tulis agar tidak tembus saat admin memanggil close() bersamaan.
        $nilai = app(SemesterGuard::class)->dalamTransaksiTerbukaUntukTanggal(
            $validated['tanggal'],
            fn (?Semester $semester): Nilai => Nilai::create([
                'uuid' => Str::uuid(),
                'semester_id' => $semester?->id,
                'guru_id' => $guru->id,
                'siswa_id' => $validated['siswa_id'],
                'nama_guru' => $guru->nama_lengkap,
                'nama_siswa' => $siswa->nama_peserta_didik,
                'tanggal' => $validated['tanggal'],
                'jenis' => $validated['jenis'],
                'judul_penilaian' => $validated['judul_penilaian'],
                'mata_pelajaran' => $validated['mata_pelajaran'],
                'nilai' => $validated['nilai'],
            ])
        );

        $this->syncToGoogleSheet('nilai', $nilai);

        return redirect()->route('guru.nilai.index')->with('success', 'Nilai berhasil ditambahkan.');
    }

    public function edit(Nilai $nilai)
    {
        if ($nilai->guru_id !== auth()->id()) {
            abort(403);
        }
        $siswa = Siswa::where(function ($q) use ($nilai) {
            $q->where('guru_id', auth()->id())
                ->orWhere('id', $nilai->siswa_id);
        })->where('aktif', true)->orderBy('nama_peserta_didik')->get();

        return view('guru.nilai.edit', compact('nilai', 'siswa'));
    }

    public function update(Request $request, Nilai $nilai)
    {
        if ($nilai->guru_id !== auth()->id()) {
            abort(403);
        }

        // Baris yang sudah ada tidak boleh diubah bila semester asalnya terkunci.
        app(SemesterGuard::class)->assertTerbukaUntukBaris($nilai->semester_id, $nilai->tanggal);

        $guru = auth()->user();
        $tenantId = TenantContext::id() ?? $guru?->tenant_id;
        $tenantScope = fn ($q) => $tenantId !== null ? $q->where('tenant_id', $tenantId) : $q->whereNull('tenant_id');

        $validated = $request->validate([
            'siswa_id' => ['required', Rule::exists('siswa', 'id')->where($tenantScope)],
            'tanggal' => 'required|date',
            'jenis' => 'required|in:Tugas,Ulangan Harian,Praktik,PTS,PAS',
            'judul_penilaian' => 'required|string|max:255',
            'mata_pelajaran' => 'required|string|max:100',
            'nilai' => 'required|numeric|min:0|max:100',
        ]);

        $siswa = Siswa::find($validated['siswa_id']);
        if (! $siswa) {
            return back()->withErrors(['siswa_id' => 'Siswa tidak ditemukan.'])->withInput();
        }
        // Samakan dengan store(): siswa tujuan wajib milik guru ini, agar record
        // nilai tidak bisa dipindahkan ke siswa kelas/sekolah lain (IDOR).
        if (empty($siswa->dapodik_id) && $siswa->guru_id !== null && $siswa->guru_id !== auth()->id()) {
            return back()->withErrors(['siswa_id' => 'Siswa tidak ditemukan atau bukan milik Anda.'])->withInput();
        }
        if ($siswa->kelas && Rombel::apakahTerkunciUntukKelas($siswa->kelas)) {
            return back()->with('error', "Input nilai untuk kelas {$siswa->kelas} sedang dikunci oleh Admin Sekolah.")->withInput();
        }

        // Kunci semester asal & semester tanggal baru (`FOR SHARE`) di dalam transaksi tulis.
        app(SemesterGuard::class)->dalamTransaksiTerbukaUntukBaris(
            $nilai->semester_id,
            $nilai->tanggal,
            function () use ($nilai, $validated, $siswa): void {
                app(SemesterGuard::class)->dalamTransaksiTerbukaUntukTanggal(
                    $validated['tanggal'],
                    function (?Semester $semester) use ($nilai, $validated, $siswa): void {
                        $nilai->update([
                            'semester_id' => $semester?->id,
                            'siswa_id' => $validated['siswa_id'],
                            'nama_siswa' => $siswa->nama_peserta_didik,
                            'tanggal' => $validated['tanggal'],
                            'jenis' => $validated['jenis'],
                            'judul_penilaian' => $validated['judul_penilaian'],
                            'mata_pelajaran' => $validated['mata_pelajaran'],
                            'nilai' => $validated['nilai'],
                        ]);
                    }
                );
            }
        );

        return redirect()->route('guru.nilai.index')->with('success', 'Nilai berhasil diperbarui.');
    }

    public function destroy(Nilai $nilai)
    {
        if ($nilai->guru_id !== auth()->id()) {
            abort(403);
        }
        $siswa = Siswa::find($nilai->siswa_id);
        if ($siswa && $siswa->kelas && Rombel::apakahTerkunciUntukKelas($siswa->kelas)) {
            return back()->with('error', "Penghapusan nilai untuk kelas {$siswa->kelas} sedang dikunci oleh Admin Sekolah.");
        }
        app(SemesterGuard::class)->dalamTransaksiTerbukaUntukBaris(
            $nilai->semester_id,
            $nilai->tanggal,
            fn () => $nilai->delete()
        );

        return redirect()->route('guru.nilai.index')->with('success', 'Nilai berhasil dihapus.');
    }
}
