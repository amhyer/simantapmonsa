<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KegiatanKokurikuler;
use App\Models\KelompokKokurikuler;
use App\Models\Siswa;
use App\Models\TemaKokurikuler;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\SemesterAktifService;
use Illuminate\Http\Request;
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

    public function updateTema(Request $request, TemaKokurikuler $tema)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'deskripsi' => 'nullable|string|max:500',
            'aktif' => 'nullable|boolean',
        ]);

        $tema->update([
            'nama' => $validated['nama'],
            'deskripsi' => $validated['deskripsi'] ?? $tema->deskripsi,
            'aktif' => $request->has('aktif') ? $request->boolean('aktif') : $tema->aktif,
        ]);

        return redirect()->route('admin.kokurikuler.tema')
            ->with('success', 'Tema kokurikuler berhasil diperbarui.');
    }

    public function destroyTema(TemaKokurikuler $tema)
    {
        $tema->delete();

        return redirect()->route('admin.kokurikuler.tema')
            ->with('success', 'Tema beserta kegiatan di dalamnya berhasil dihapus.');
    }

    public function kegiatan(Request $request)
    {
        $temaFilter = $request->integer('tema_id') ?: null;
        $faseFilter = trim((string) $request->query('fase', ''));

        $kegiatan = KegiatanKokurikuler::with(['tema', 'kelompok'])
            ->when($temaFilter, fn ($q) => $q->where('tema_id', $temaFilter))
            ->when($faseFilter !== '', fn ($q) => $q->where('kelas', 'like', "%{$faseFilter}%"))
            ->orderBy('nama')
            ->get();
        $tema = TemaKokurikuler::where('aktif', true)->orderBy('nama')->get();

        return view('admin.kokurikuler.kegiatan', compact('kegiatan', 'tema', 'temaFilter', 'faseFilter'));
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
            'deskripsi' => 'nullable|string|max:2000',
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
        ]);

        TemaKokurikuler::findOrFail($validated['tema_id']);
        KegiatanKokurikuler::create(array_merge($validated, ['aktif' => true]));

        return redirect()->route('admin.kokurikuler.kegiatan')
            ->with('success', 'Kegiatan berhasil ditambahkan.');
    }

    public function updateKegiatan(Request $request, KegiatanKokurikuler $kegiatan)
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
            'deskripsi' => 'nullable|string|max:2000',
        ]);

        $kegiatan->update($validated);

        return redirect()->route('admin.kokurikuler.kegiatan')
            ->with('success', 'Kegiatan kokurikuler berhasil diperbarui.');
    }

    public function destroyKegiatan(KegiatanKokurikuler $kegiatan)
    {
        $kegiatan->delete();

        return redirect()->route('admin.kokurikuler.kegiatan')
            ->with('success', 'Kegiatan beserta kelompok di dalamnya berhasil dihapus.');
    }

    public function kelompok()
    {
        $kelompok = KelompokKokurikuler::with(['kegiatan.tema'])->withCount('anggota')->orderBy('nama')->get();
        $kegiatan = KegiatanKokurikuler::where('aktif', true)->orderBy('nama')->get();
        $guruList = User::forSchool()->where('peran', 'guru')->where('aktif', true)
            ->orderBy('id')
            ->get(['id', 'nama_lengkap', 'dapodik_id'])
            ->unique(fn (User $u) => ! empty($u->dapodik_id) ? 'dapodik:'.$u->dapodik_id : 'id:'.$u->id)
            ->sortBy(fn (User $u) => mb_strtolower((string) $u->nama_lengkap))
            ->values();

        return view('admin.kokurikuler.kelompok', compact('kelompok', 'kegiatan', 'guruList'));
    }

    public function showKelompok(KelompokKokurikuler $kelompok)
    {
        $kelompok->load(['kegiatan.tema', 'anggota']);
        $siswa = app(SemesterAktifService::class)
            ->scopeSiswa(Siswa::where('aktif', true))
            ->orderBy('kelas')
            ->orderBy('nama_peserta_didik')
            ->get(['id', 'nama_peserta_didik', 'nis', 'nisn', 'kelas']);
        $kelasList = $siswa->pluck('kelas')->filter()->unique()->sort()->values();
        $anggotaIds = $kelompok->anggota->pluck('id')->toArray();

        return view('admin.kokurikuler.kelompok-show', compact('kelompok', 'siswa', 'kelasList', 'anggotaIds'));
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
            'koordinator' => 'nullable|string|max:255',
            'keterangan' => 'nullable|string|max:500',
        ]);

        $kegiatan = KegiatanKokurikuler::findOrFail($validated['kegiatan_id']);
        if (! empty($validated['koordinator'])) {
            $kegiatan->update(['koordinator' => $validated['koordinator']]);
        }
        KelompokKokurikuler::create([
            'kegiatan_id' => $validated['kegiatan_id'],
            'nama' => $validated['nama'],
            'keterangan' => $validated['keterangan'] ?? null,
        ]);

        return redirect()->route('admin.kokurikuler.kelompok')
            ->with('success', 'Kelompok berhasil ditambahkan.');
    }

    public function updateKelompok(Request $request, KelompokKokurikuler $kelompok)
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
            'koordinator' => 'nullable|string|max:255',
            'keterangan' => 'nullable|string|max:500',
        ]);

        $kelompok->update([
            'kegiatan_id' => $validated['kegiatan_id'],
            'nama' => $validated['nama'],
            'keterangan' => $validated['keterangan'] ?? null,
        ]);
        if (array_key_exists('koordinator', $validated)) {
            KegiatanKokurikuler::where('id', $validated['kegiatan_id'])
                ->update(['koordinator' => $validated['koordinator'] ?: null]);
        }

        return redirect()->route('admin.kokurikuler.kelompok')
            ->with('success', 'Kelompok kokurikuler berhasil diperbarui.');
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
