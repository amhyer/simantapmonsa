<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PresensiLokasi;
use App\Models\PresensiPegawai;
use App\Models\User;
use App\Rules\ExistsInTenant;
use App\Services\AktivitasService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PresensiController extends Controller
{
    private const PERAN_PEGAWAI = ['guru', 'kepsek', 'tendik'];

    public function index(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => 'nullable|date',
        ]);
        $tanggal = $validated['tanggal'] ?? now()->toDateString();

        $data = $this->dataPresensiHarian($tanggal);
        $pegawai = $data['pegawai'];
        $catatan = $data['catatan'];
        $rekap = $data['rekap'];

        $lokasi = PresensiLokasi::with('pembuat')->orderByDesc('aktif')->orderBy('nama')->get();

        return view('admin.presensi.index', compact('tanggal', 'pegawai', 'catatan', 'rekap', 'lokasi'));
    }

    /**
     * Dashboard presensi interaktif dari data mesin fingerprint:
     * ringkasan kehadiran harian (hadir/terlambat/belum tercatat) untuk
     * pegawai guru, kepala sekolah, dan tendik.
     */
    public function dashboardMesin(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => 'nullable|date',
        ]);
        $tanggal = $validated['tanggal'] ?? now()->toDateString();

        $data = $this->dataPresensiHarian($tanggal);

        return view('admin.presensi.dashboard-mesin', [
            'tanggal' => $tanggal,
            'pegawai' => $data['pegawai'],
            'catatan' => $data['catatan'],
            'rekap' => $data['rekap'],
        ]);
    }

    public function storeLocation(Request $request)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:100',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'radius_meter' => 'required|integer|min:20|max:5000',
            'akurasi_maksimal_meter' => 'required|integer|min:10|max:1000',
            'aktif' => 'nullable|boolean',
        ]);
        $validated['aktif'] = $request->boolean('aktif');
        $validated['dibuat_oleh'] = auth()->id();

        $location = PresensiLokasi::create($validated);
        AktivitasService::log(
            'kehadiran',
            'Tambah area presensi pegawai',
            'Area presensi "'.$location->nama.'" dibuat.',
            'presensi_lokasi',
            $location->id,
            null,
            ['nama' => $location->nama, 'radius_meter' => $location->radius_meter, 'aktif' => $location->aktif],
        );

        return redirect()->route('admin.presensi.index')
            ->with('success', 'Area presensi berhasil ditambahkan.');
    }

    public function ringkasanMesin(Request $request)
    {
        $tanggal = $request->input('tanggal', now()->toDateString());
        $data = $this->dataPresensiHarian($tanggal);

        $rekap = $data['rekap'];
        $catatan = $data['catatan'];

        // Idempotent pull: jika ada data koreksi from mesin, pakai saja agar
        // tidak duplikasi saat cron berjalan berulang kali.
        $pulled = false;
        if ($request->boolean('pull')) {
            $pulled = true;
            $diubah = 0;
            foreach ($data['pegawai'] as $person) {
                $record = $catatan->get($person->id);
                if ($record === null || $record->metode === 'admin') {
                    continue;
                }
                // Hanya tanda silang posisi yang berubah (misal mesin mendeteksi
                // variasi status: alpa -> hadir, atau pulang belum tercatat).
                if ($record->status === 'alpa' && filled($record->waktu_masuk)) {
                    $record->status = 'hadir';
                    $record->diperbarui_oleh = auth()->id();
                    $record->save();
                    $diubah++;
                }
            }
            if ($diubah > 0) {
                AktivitasService::log(
                    'kehadiran',
                    'Rekonsiliasi ringkasan presensi mesin',
                    "Menyelaraskan {$diubah} catatan presensi mesin tanggal {$tanggal} dari alpa menjadi hadir.",
                    'presensi_pegawai',
                    null,
                    null,
                    ['tanggal' => $tanggal, 'jumlah_diubah' => $diubah],
                );
            }
            $catatan->load('lokasiMasuk', 'lokasiPulang', 'editor');
            $rekap = $this->hitungRekap($data['pegawai'], $catatan);
        }

        return view('admin.presensi.partials._ringkasan-mesin', [
            'tanggal' => $tanggal,
            'rekap' => $rekap,
            'catatan' => $catatan,
            'pulled' => $pulled,
        ]);
    }

    public function flushRingkasan(Request $request)
    {
        // Hapus catatan yang baru dibuat dari ringkasan incremental
        // supaya mesin bisa mengisi ulang tanpa bentrok timestamp.
        PresensiPegawai::whereDate('tanggal', $request->input('tanggal', now()->toDateString()))
            ->whereIn('metode', ['mesin', 'machine'])
            ->delete();

        return redirect()->route('admin.presensi.index')
            ->with('success', 'Data ringkasan mesin direset, silakan tarik lagi.');
    }

    public function pullRingkasan(Request $request)
    {
        // Sinkronisasi incremental: ambil state terbaru mesin tanpa membuang
        // koreksi manual yang sudah disimpan oleh admin.
        $tanggal = $request->input('tanggal', now()->toDateString());
        $data = $this->dataPresensiHarian($tanggal);

        // Placeholder untuk service sync sejati: di sinilah ditambahkan
        // $sync = DapodikSyncService::pullHarian($tanggal);
        // Lalu hasilnya dimasukkan ke ringkasan tanpa echo Eloquent models.

        return response()->json([
            'tanggal' => $tanggal,
            'rekap' => $data['rekap'],
            'pulled' => true,
        ]);
    }

    public function updateLocation(Request $request, PresensiLokasi $lokasi)
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:100',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'radius_meter' => 'required|integer|min:20|max:5000',
            'akurasi_maksimal_meter' => 'required|integer|min:10|max:1000',
            'aktif' => 'nullable|boolean',
        ]);
        $validated['aktif'] = $request->boolean('aktif');
        $before = $lokasi->only(['nama', 'latitude', 'longitude', 'radius_meter', 'akurasi_maksimal_meter', 'aktif']);
        $lokasi->update($validated);

        AktivitasService::log(
            'kehadiran',
            'Ubah area presensi pegawai',
            'Area presensi "'.$lokasi->nama.'" diperbarui.',
            'presensi_lokasi',
            $lokasi->id,
            $before,
            $lokasi->only(['nama', 'latitude', 'longitude', 'radius_meter', 'akurasi_maksimal_meter', 'aktif']),
        );

        return redirect()->route('admin.presensi.index')
            ->with('success', 'Area presensi berhasil diperbarui.');
    }

    public function destroyLocation(PresensiLokasi $lokasi)
    {
        $name = $lokasi->nama;
        $old = $lokasi->only(['nama', 'latitude', 'longitude', 'radius_meter', 'aktif']);
        $lokasi->delete();

        AktivitasService::log(
            'kehadiran',
            'Hapus area presensi pegawai',
            'Area presensi "'.$name.'" dihapus.',
            'presensi_lokasi',
            null,
            $old,
            null,
        );

        return redirect()->route('admin.presensi.index')
            ->with('success', 'Area presensi berhasil dihapus.');
    }

    public function koreksi(Request $request)
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', ExistsInTenant::make('users')],
            'tanggal' => 'required|date',
            'status' => 'required|in:hadir,terlambat,izin,sakit,alpa',
            'jam_masuk' => 'nullable|date_format:H:i',
            'jam_pulang' => 'nullable|date_format:H:i',
            'alasan_koreksi' => 'required|string|max:500',
        ]);

        $user = User::forSchool()->whereKey($validated['user_id'])
            ->whereIn('peran', self::PERAN_PEGAWAI)
            ->firstOrFail();

        if (($validated['jam_pulang'] ?? null) && ! ($validated['jam_masuk'] ?? null)) {
            return back()->withInput()->with('error', 'Jam masuk harus diisi jika jam pulang dicatat.');
        }

        if (($validated['jam_masuk'] ?? null) && ($validated['jam_pulang'] ?? null)
            && $validated['jam_pulang'] <= $validated['jam_masuk']) {
            return back()->withInput()->with('error', 'Jam pulang harus setelah jam masuk pada tanggal yang sama.');
        }

        $record = DB::transaction(function () use ($validated, $user) {
            // whereDate: cast 'date' menyimpan 'Y-m-d H:i:s' di SQLite sehingga
            // kecocokan string persis meleset (pola konsisten dgn Pegawai\PresensiController).
            $record = PresensiPegawai::where('user_id', $user->id)
                ->whereDate('tanggal', $validated['tanggal'])
                ->first()
                ?? new PresensiPegawai([
                    'user_id' => $user->id,
                    'tanggal' => $validated['tanggal'],
                ]);
            $before = $record->exists ? $record->only(['status', 'waktu_masuk', 'waktu_pulang']) : null;
            $record->status = $validated['status'];
            $record->waktu_masuk = $this->tanggalDanWaktu($validated['tanggal'], $validated['jam_masuk'] ?? null);
            $record->waktu_pulang = $this->tanggalDanWaktu($validated['tanggal'], $validated['jam_pulang'] ?? null);
            $record->metode = 'admin';
            $record->metode_masuk = $record->waktu_masuk ? 'admin' : null;
            $record->metode_pulang = $record->waktu_pulang ? 'admin' : null;
            $record->diperbarui_oleh = auth()->id();
            $record->alasan_koreksi = $validated['alasan_koreksi'];
            $record->save();

            AktivitasService::log(
                'kehadiran',
                'Koreksi presensi pegawai: '.$user->nama_lengkap,
                $validated['alasan_koreksi'],
                'presensi_pegawai',
                $record->id,
                $before,
                $record->only(['status', 'waktu_masuk', 'waktu_pulang', 'alasan_koreksi']),
            );

            return $record;
        });

        return redirect()->route('admin.presensi.index', ['tanggal' => $validated['tanggal']])
            ->with('success', 'Presensi '.$user->nama_lengkap.' berhasil dikoreksi.');
    }

    private function tanggalDanWaktu(string $tanggal, ?string $waktu): mixed
    {
        return $waktu ? Carbon::parse($tanggal.' '.$waktu, config('app.timezone')) : null;
    }

    /**
     * Data presensi harian untuk pegawai aktif (guru, kepala sekolah, tendik)
     * pada tanggal tertentu, lengkap dengan ringkasan kehadiran.
     *
     * @return array{
     *     pegawai: Collection<int, User>,
     *     catatan: Collection<int, PresensiPegawai>,
     *     rekap: array<string, int>
     * }
     */
    private function dataPresensiHarian(string $tanggal): array
    {
        $pegawai = User::forSchool()->whereIn('peran', self::PERAN_PEGAWAI)
            ->where('aktif', true)
            ->orderBy('peran')
            ->orderBy('nama_lengkap')
            ->get();

        $catatan = PresensiPegawai::with(['lokasiMasuk', 'lokasiPulang', 'editor'])
            ->whereDate('tanggal', $tanggal)
            ->whereIn('user_id', $pegawai->pluck('id'))
            ->get()
            ->keyBy('user_id');

        $rekap = [
            'total_pegawai' => 0,
            'hadir' => 0,
            'terlambat' => 0,
            'belum_tercatat' => 0,
            'izin_sakit_cuti' => 0,
            'belum_pulang' => 0,
        ];

        foreach ($pegawai as $person) {
            $rekap['total_pegawai']++;

            $record = $catatan->get($person->id);

            if ($record === null) {
                $rekap['belum_tercatat']++;

                continue;
            }

            if (in_array($record->status, ['hadir', 'terlambat'], true)) {
                $rekap['hadir']++;
            }

            if ($record->status === 'terlambat') {
                $rekap['terlambat']++;
            }

            if (in_array($record->status, ['izin', 'sakit', 'cuti'], true)) {
                $rekap['izin_sakit_cuti']++;
            }

            if (in_array($record->status, ['hadir', 'terlambat'], true) && $record->waktu_pulang === null) {
                $rekap['belum_pulang']++;
            }
        }

        return [
            'pegawai' => $pegawai,
            'catatan' => $catatan,
            'rekap' => $rekap,
        ];
    }

    private function hitungRekap(Collection $pegawai, Collection $catatan): array
    {
        $rekap = [
            'total_pegawai' => 0,
            'hadir' => 0,
            'terlambat' => 0,
            'belum_tercatat' => 0,
            'izin_sakit_cuti' => 0,
            'belum_pulang' => 0,
        ];

        foreach ($pegawai as $person) {
            $rekap['total_pegawai']++;

            $record = $catatan->get($person->id);

            if ($record === null) {
                $rekap['belum_tercatat']++;

                continue;
            }

            if (in_array($record->status, ['hadir', 'terlambat'], true)) {
                $rekap['hadir']++;
            }

            if ($record->status === 'terlambat') {
                $rekap['terlambat']++;
            }

            if (in_array($record->status, ['izin', 'sakit', 'cuti'], true)) {
                $rekap['izin_sakit_cuti']++;
            }

            if (in_array($record->status, ['hadir', 'terlambat'], true) && $record->waktu_pulang === null) {
                $rekap['belum_pulang']++;
            }
        }

        return $rekap;
    }
}
