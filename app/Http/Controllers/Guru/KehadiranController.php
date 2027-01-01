<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\JadwalPelajaran;
use App\Models\Kehadiran;
use App\Models\KehadiranMapel;
use App\Models\PengajuanIzinPresensi;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\AktivitasService;
use App\Services\Presensi\IdentityCardService;
use App\Services\Presensi\MapelAttendancePolicy;
use App\Services\Presensi\StudentQrHasher;
use App\Support\ThrottledFailureLogger;
use App\Traits\SyncableToSheet;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KehadiranController extends Controller
{
    use SyncableToSheet;

    public function index(MapelAttendancePolicy $policy)
    {
        $hariIni = now()->locale('id')->translatedFormat('l');
        $today = now()->toDateString();
        $jadwalHariIni = JadwalPelajaran::with('rombel')
            ->where('guru_id', auth()->id())
            ->where('hari', $hariIni)
            ->orderBy('jam_mulai')
            ->get();

        // Pre-load semua jadwal ID untuk batch query (hindari N+1)
        $jadwalIds = $jadwalHariIni->pluck('id')->all();
        $kehadiranMapelCounts = KehadiranMapel::whereIn('jadwal_pelajaran_id', $jadwalIds)
            ->whereDate('tanggal', $today)
            ->selectRaw('jadwal_pelajaran_id, count(*) as total, count(DISTINCT siswa_id) as tercatat')
            ->groupBy('jadwal_pelajaran_id')
            ->get()
            ->keyBy('jadwal_pelajaran_id');

        foreach ($jadwalHariIni as $jadwal) {
            $eligibleIds = ($jadwal->rombel_id || filled($jadwal->kelas))
                ? $this->siswaUntukJadwal($jadwal, $policy)->pluck('id') : collect();
            $jadwal->presensi_mapel_terpisah = $policy->requiresSeparateAttendance($jadwal->mata_pelajaran, $jadwal);
            $jadwal->sedang_dibuka = $this->waktuJadwalTerbuka($jadwal);

            if ($jadwal->presensi_mapel_terpisah) {
                $counts = $kehadiranMapelCounts->get($jadwal->id);
                $jadwal->jumlah_hadir_hari_ini = $counts ? $counts->total : 0;
                $tercatat = $counts ? $counts->tercatat : 0;
            } else {
                // Batch: satu query untuk semua jadwal non-mapel
                $jadwal->jumlah_hadir_hari_ini = 0;
                $tercatat = 0;
            }
            $jadwal->jumlah_belum_dicatat = max(0, $eligibleIds->count() - $tercatat);
        }

        // Batch query untuk jadwal non-mapel (kehadiran reguler)
        $nonMapelJadwalIds = $jadwalHariIni->filter(fn ($j) => ! $j->presensi_mapel_terpisah)->pluck('id')->all();
        if (! empty($nonMapelJadwalIds)) {
            $allEligibleIds = collect();
            foreach ($jadwalHariIni as $jadwal) {
                if (! $jadwal->presensi_mapel_terpisah) {
                    $ids = ($jadwal->rombel_id || filled($jadwal->kelas))
                        ? $this->siswaUntukJadwal($jadwal, $policy)->pluck('id') : collect();
                    $allEligibleIds = $allEligibleIds->merge($ids);
                    $jadwal->_eligibleCount = $ids->count();
                    $jadwal->_eligibleIds = $ids;
                }
            }
            $allEligibleIds = $allEligibleIds->unique()->values();

            if ($allEligibleIds->isNotEmpty()) {
                $hadirCounts = Kehadiran::whereIn('siswa_id', $allEligibleIds)
                    ->whereDate('tanggal', $today)
                    ->where('status', 'H')
                    ->selectRaw('siswa_id, count(*) as total')
                    ->groupBy('siswa_id')
                    ->get()
                    ->keyBy('siswa_id');

                $tercatatCounts = Kehadiran::whereIn('siswa_id', $allEligibleIds)
                    ->whereDate('tanggal', $today)
                    ->distinct()
                    ->pluck('siswa_id')
                    ->flip();

                foreach ($jadwalHariIni as $jadwal) {
                    if (! $jadwal->presensi_mapel_terpisah && isset($jadwal->_eligibleIds)) {
                        $jadwal->jumlah_hadir_hari_ini = $jadwal->_eligibleIds
                            ->sum(fn ($id) => $hadirCounts->get($id)->total ?? 0);
                        $tercatat = $jadwal->_eligibleIds
                            ->filter(fn ($id) => $tercatatCounts->has($id))
                            ->count();
                        $jadwal->jumlah_belum_dicatat = max(0, $jadwal->_eligibleCount - $tercatat);
                        unset($jadwal->_eligibleIds, $jadwal->_eligibleCount);
                    }
                }
            }
        }

        $kehadiran = Kehadiran::with('siswa')
            ->where('guru_id', auth()->id())
            ->latest('tanggal')
            ->limit(100)
            ->get();

        $kehadiranMapel = KehadiranMapel::with('siswa')
            ->where('guru_id', auth()->id())
            ->latest('tanggal')
            ->limit(50)
            ->get();

        $guruId = auth()->id();
        $menungguIzin = PengajuanIzinPresensi::where('status', 'menunggu')->whereHas('siswa', function ($q) use ($guruId) {
            $q->where('aktif', true)->where(function ($nested) use ($guruId) {
                $nested->whereHas('rombel', fn ($r) => $r->where('guru_id', $guruId))
                    ->orWhere(fn ($fallback) => $fallback->whereNull('rombel_id')->where('guru_id', $guruId));
            });
        })->count();

        return view('guru.kehadiran.index', compact('kehadiran', 'kehadiranMapel', 'jadwalHariIni', 'menungguIzin'));
    }

    public function cetakKartuKelas(
        JadwalPelajaran $jadwal,
        MapelAttendancePolicy $policy,
        IdentityCardService $cards,
    ) {
        abort_unless((int) $jadwal->guru_id === (int) auth()->id(), 403, 'Jadwal ini bukan tanggung jawab Anda.');
        $jadwal->loadMissing('rombel');
        $students = $this->siswaUntukJadwal($jadwal, $policy);
        $sekolah = SekolahSettings::query()->first();

        $cardItems = $students->map(function (Siswa $siswa) use ($cards, $sekolah) {
            $siswa->loadMissing('rombel');

            return $cards->buildSiswaCardViewModel($siswa, $sekolah, true);
        })->all();

        return view('presensi.kartu-cetak', [
            'judul' => 'Kartu Identitas Siswa — '.($jadwal->rombel->nama_rombel ?? $jadwal->kelas),
            'subjudul' => $jadwal->mata_pelajaran.' ('.count($cardItems).' siswa)',
            'cards' => $cardItems,
            'kembaliUrl' => route('guru.kehadiran.index'),
        ]);
    }

    public function jadwal(JadwalPelajaran $jadwal, MapelAttendancePolicy $policy)
    {
        $this->pastikanJadwalMilikGuru($jadwal);
        $jadwal->loadMissing('rombel');

        $students = $this->siswaUntukJadwal($jadwal, $policy);
        $ids = $students->pluck('id');
        $today = now()->toDateString();
        $kehadiranHarian = Kehadiran::whereDate('tanggal', $today)
            ->whereIn('siswa_id', $ids)
            ->get()
            ->keyBy('siswa_id');

        $presensiMapel = collect();
        $presensiMapelTerpisah = $policy->requiresSeparateAttendance($jadwal->mata_pelajaran, $jadwal);
        if ($presensiMapelTerpisah) {
            $presensiMapel = KehadiranMapel::where('jadwal_pelajaran_id', $jadwal->id)
                ->whereDate('tanggal', $today)
                ->whereIn('siswa_id', $ids)
                ->get()
                ->keyBy('siswa_id');
        }

        return view('guru.kehadiran.jadwal', [
            'jadwal' => $jadwal,
            'students' => $students,
            'kehadiranHarian' => $kehadiranHarian,
            'presensiMapel' => $presensiMapel,
            'presensiMapelTerpisah' => $presensiMapelTerpisah,
            'tanggal' => $today,
            'canRecordAttendance' => $this->waktuJadwalTerbuka($jadwal),
        ]);
    }

    public function scan(
        Request $request,
        JadwalPelajaran $jadwal,
        StudentQrHasher $hasher,
        MapelAttendancePolicy $policy,
        IdentityCardService $cardService,
    ) {
        $this->pastikanJadwalMilikGuru($jadwal);
        $this->pastikanWaktuJadwalTerbuka($jadwal);
        $jadwal->loadMissing('rombel');
        $validated = $request->validate([
            'qr_payload' => 'required|string|max:2048',
        ]);

        $student = $cardService->resolveSiswaFromPayload($validated['qr_payload']);

        if (! $student) {
            $staff = $cardService->resolvePegawaiFromPayload($validated['qr_payload']);
            if ($staff) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ini adalah kartu identitas guru/pegawai. Gunakan menu Presensi Saya untuk scan mandiri pegawai.',
                ], 422);
            }

            return response()->json([
                'success' => false,
                'message' => 'QR belum terhubung ke data siswa atau versi kartu tidak dikenali. Minta admin menghubungkan atau menerbitkan kartu.',
            ], 404);
        }

        if (! $this->siswaTerdaftarPadaJadwal($student, $jadwal, $policy)) {
            return response()->json([
                'success' => false,
                'message' => 'Kartu ini bukan siswa yang mengikuti kelas atau mata pelajaran pada jadwal ini.',
            ], 403);
        }

        $now = now();
        $today = $now->toDateString();
        $mapelTerpisah = $policy->requiresSeparateAttendance($jadwal->mata_pelajaran, $jadwal);

        $result = DB::transaction(function () use ($student, $jadwal, $now, $today, $mapelTerpisah): array {
            $daily = Kehadiran::withTrashed()->where('siswa_id', $student->id)
                ->whereDate('tanggal', $today)
                ->lockForUpdate()
                ->first();
            if ($daily && ! $daily->trashed() && in_array($daily->status, ['S', 'I'], true)) {
                abort(409, 'Status sakit/izin sudah tercatat. Verifikasi dan ubah secara manual sebelum melakukan scan.');
            }
            if ($daily?->trashed()) {
                $daily->restore();
            }
            $dailyAlreadyPresent = $daily?->status === 'H'
                && $daily->waktu_masuk !== null
                && $daily->metode === 'qr';

            if (! $daily) {
                $daily = new Kehadiran([
                    'uuid' => (string) Str::uuid(),
                    'guru_id' => auth()->id(),
                    'siswa_id' => $student->id,
                    'tanggal' => $today,
                    'status' => 'H',
                    'waktu_masuk' => $now,
                    'jadwal_pelajaran_id' => $jadwal->id,
                    'metode' => 'qr',
                ]);
                $daily->dicatat_oleh = auth()->id();
                $daily->save();
            } elseif (! $dailyAlreadyPresent) {
                $daily->fill([
                    'guru_id' => auth()->id(),
                    'status' => 'H',
                    'waktu_masuk' => $now,
                    'jadwal_pelajaran_id' => $daily->jadwal_pelajaran_id ?: $jadwal->id,
                    'metode' => 'qr',
                    'keterangan' => $daily->status === 'A'
                        ? 'Siswa hadir setelah sebelumnya ditandai belum hadir.'
                        : $daily->keterangan,
                ]);
                $daily->dicatat_oleh = auth()->id();
                $daily->save();
            }

            $mapelAlreadyPresent = false;
            $mapelAttendance = null;
            if ($mapelTerpisah) {
                $mapelAttendance = KehadiranMapel::where('jadwal_pelajaran_id', $jadwal->id)
                    ->whereDate('tanggal', $today)
                    ->where('siswa_id', $student->id)
                    ->lockForUpdate()
                    ->first();
                $mapelAlreadyPresent = $mapelAttendance?->status === 'H'
                    && $mapelAttendance->waktu_hadir !== null
                    && $mapelAttendance->metode === 'qr';

                if ($mapelAttendance && in_array($mapelAttendance->status, ['S', 'I'], true)) {
                    abort(409, 'Status sakit/izin mapel sudah tercatat. Verifikasi sebelum melakukan scan.');
                }
                if (! $mapelAttendance) {
                    $mapelAttendance = KehadiranMapel::create([
                        'jadwal_pelajaran_id' => $jadwal->id,
                        'siswa_id' => $student->id,
                        'guru_id' => auth()->id(),
                        'tanggal' => $today,
                        'mata_pelajaran' => $jadwal->mata_pelajaran,
                        'kelas' => $jadwal->kelas,
                        'status' => 'H',
                        'waktu_hadir' => $now,
                        'metode' => 'qr',
                    ]);
                } elseif (! $mapelAlreadyPresent) {
                    $mapelAttendance->update([
                        'guru_id' => auth()->id(),
                        'status' => 'H',
                        'waktu_hadir' => $now,
                        'metode' => 'qr',
                        'keterangan' => $mapelAttendance->status === 'A'
                            ? 'Siswa hadir setelah sebelumnya ditandai belum hadir.'
                            : $mapelAttendance->keterangan,
                    ]);
                }
            }

            return [
                'daily' => $daily->fresh(),
                'mapel' => $mapelAttendance?->fresh(),
                'daily_already_present' => $dailyAlreadyPresent,
                'mapel_already_present' => $mapelAlreadyPresent,
            ];
        });

        AktivitasService::log('kehadiran', 'Scan kehadiran siswa', 'Kehadiran dicatat melalui QR.', 'kehadiran', $result['daily']->id, null, ['siswa_id' => $student->id, 'jadwal_id' => $jadwal->id]);

        // Sinkronkan hanya ringkasan harian yang lama; catatan mapel tetap tersimpan
        // di tabel terpisah agar tidak menabrak batas satu absensi harian per siswa.
        try {
            $this->syncToGoogleSheet('kehadiran', $result['daily']->fresh('siswa', 'guru'));
        } catch (\Throwable $e) {
            // Kegagalan Google Sheets tidak boleh membatalkan scan yang sudah tercatat.
            $rawTenantId = $jadwal->tenant_id ?? auth()->user()?->tenant_id;
            $tenantId = TenantContext::check()
                ? (int) TenantContext::id()
                : (is_numeric($rawTenantId) ? (int) $rawTenantId : null);
            ThrottledFailureLogger::report(
                'Gagal menyinkronkan scan kehadiran ke Google Sheets.',
                'kehadiran-sync:log:',
                'scan_google_sheet',
                $e,
                $tenantId,
            );
        }

        $message = $result['mapel']
            ? ($result['mapel_already_present'] ? 'Siswa sudah tercatat hadir pada mapel ini.' : 'Kehadiran harian dan mapel berhasil dicatat.')
            : ($result['daily_already_present'] ? 'Kehadiran harian siswa sudah tercatat.' : 'Kehadiran harian berhasil dicatat.');

        return response()->json([
            'success' => true,
            'message' => $message,
            'student' => [
                'id' => $student->id,
                'nama' => $student->nama_peserta_didik,
                'nis' => $student->nis,
                'kelas' => $student->kelas,
                'foto' => $student->fotoUrl(),
            ],
            'daily' => [
                'status' => $result['daily']->status,
                'waktu_masuk' => $result['daily']->waktu_masuk?->format('H:i:s'),
                'already_present' => $result['daily_already_present'],
            ],
            'mapel' => $result['mapel'] ? [
                'status' => $result['mapel']->status,
                'waktu_hadir' => $result['mapel']->waktu_hadir?->format('H:i:s'),
                'already_present' => $result['mapel_already_present'],
            ] : null,
        ]);
    }

    public function setStatus(Request $request, JadwalPelajaran $jadwal, Siswa $siswa, MapelAttendancePolicy $policy)
    {
        $this->pastikanJadwalMilikGuru($jadwal);
        $this->pastikanWaktuJadwalTerbuka($jadwal);
        abort_unless($this->siswaTerdaftarPadaJadwal($siswa, $jadwal, $policy), 403);

        $validated = $request->validate([
            'cakupan' => 'required|in:harian,mapel',
            'status' => 'required|in:H,S,I,A',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $jadwal->loadMissing('rombel');
        if ($validated['cakupan'] === 'mapel' && ! $policy->requiresSeparateAttendance($jadwal->mata_pelajaran, $jadwal)) {
            return response()->json([
                'success' => false,
                'message' => 'Absensi terpisah belum diaktifkan untuk mata pelajaran ini.',
            ], 422);
        }

        $today = now()->toDateString();
        $status = $validated['status'];
        $time = $status === 'H' ? now() : null;

        $before = null;
        if ($validated['cakupan'] === 'harian') {
            // whereDate: cast 'date' menyimpan 'Y-m-d H:i:s' di SQLite, sehingga
            // kecocokan string persis ('Y-m-d') meleset (pola konsisten dgn scan()).
            $record = Kehadiran::withTrashed()
                ->where('siswa_id', $siswa->id)
                ->whereDate('tanggal', $today)
                ->first()
                ?? new Kehadiran(['siswa_id' => $siswa->id, 'tanggal' => $today]);
            $before = $record->exists ? $record->only(['status', 'waktu_masuk', 'keterangan']) : null;
            if ($record->trashed()) {
                $record->restore();
            }
            $record->fill([
                'guru_id' => auth()->id(),
                'status' => $status,
                'waktu_masuk' => $status === 'H' ? ($record->waktu_masuk ?? $time) : null,
                'jadwal_pelajaran_id' => $record->jadwal_pelajaran_id ?: $jadwal->id,
                'metode' => $status === 'H' && $record->metode === 'qr' && $record->waktu_masuk ? 'qr' : 'manual',
                'keterangan' => $validated['keterangan'] ?? null,
            ]);
            $record->dicatat_oleh = auth()->id();
            if (! $record->exists) {
                $record->uuid ??= (string) Str::uuid();
            }
            $record->save();
        } else {
            $record = KehadiranMapel::where('jadwal_pelajaran_id', $jadwal->id)
                ->where('siswa_id', $siswa->id)
                ->whereDate('tanggal', $today)
                ->first()
                ?? new KehadiranMapel([
                    'jadwal_pelajaran_id' => $jadwal->id,
                    'tanggal' => $today,
                    'siswa_id' => $siswa->id,
                ]);
            $before = $record->exists ? $record->only(['status', 'waktu_hadir', 'keterangan']) : null;
            $record->fill([
                'guru_id' => auth()->id(),
                'mata_pelajaran' => $jadwal->mata_pelajaran,
                'kelas' => $jadwal->kelas,
                'status' => $status,
                'waktu_hadir' => $status === 'H' ? ($record->waktu_hadir ?? $time) : null,
                'metode' => $status === 'H' && $record->metode === 'qr' && $record->waktu_hadir ? 'qr' : 'manual',
                'keterangan' => $validated['keterangan'] ?? null,
            ]);
            if (! $record->exists) {
                $record->uuid ??= (string) Str::uuid();
            }
            $record->save();
        }

        AktivitasService::log('kehadiran', 'Ubah status kehadiran siswa', $validated['keterangan'] ?? null, $validated['cakupan'] === 'harian' ? 'kehadiran' : 'kehadiran_mapel', $record->id, $before, ['status' => $status, 'siswa_id' => $siswa->id]);
        if ($validated['cakupan'] === 'harian') {
            $this->syncToGoogleSheet('kehadiran', $record->fresh('siswa', 'guru'));
        }

        $recordedTime = $validated['cakupan'] === 'harian'
            ? $record->waktu_masuk
            : $record->waktu_hadir;

        return response()->json([
            'success' => true,
            'message' => 'Status kehadiran '.$siswa->nama_peserta_didik.' berhasil diperbarui.',
            'siswa_id' => $siswa->id,
            'cakupan' => $validated['cakupan'],
            'status' => $status,
            'waktu' => $recordedTime?->format('H:i:s'),
        ]);
    }

    public function store(Request $request, MapelAttendancePolicy $policy)
    {
        $validated = $request->validate([
            'jadwal_pelajaran_id' => 'required|integer|exists:jadwal_pelajaran,id',
            'siswa_id' => 'required|integer|exists:siswa,id',
            'status' => 'required|in:H,S,I,A',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $jadwal = JadwalPelajaran::findOrFail($validated['jadwal_pelajaran_id']);
        $this->pastikanJadwalMilikGuru($jadwal);
        $this->pastikanWaktuJadwalTerbuka($jadwal);
        $siswa = Siswa::findOrFail($validated['siswa_id']);
        abort_unless($this->siswaTerdaftarPadaJadwal($siswa, $jadwal, $policy), 403);

        // whereDate: lihat catatan pada setStatus() — pencocokan tanggal harus
        // kebal terhadap serialisasi 'Y-m-d H:i:s' dari cast 'date' di SQLite.
        $record = Kehadiran::withTrashed()
            ->where('siswa_id', $siswa->id)
            ->whereDate('tanggal', now()->toDateString())
            ->first()
            ?? new Kehadiran([
                'siswa_id' => $siswa->id,
                'tanggal' => now()->toDateString(),
            ]);
        $before = $record->exists ? $record->only(['status', 'waktu_masuk', 'keterangan']) : null;
        if ($record->trashed()) {
            $record->restore();
        }
        $record->fill([
            'guru_id' => auth()->id(),
            'status' => $validated['status'],
            'waktu_masuk' => $validated['status'] === 'H' ? ($record->waktu_masuk ?? now()) : null,
            'jadwal_pelajaran_id' => $record->jadwal_pelajaran_id ?: $jadwal->id,
            'metode' => $validated['status'] === 'H' && $record->metode === 'qr' && $record->waktu_masuk ? 'qr' : 'manual',
            'keterangan' => $validated['keterangan'] ?? null,
        ]);
        $record->dicatat_oleh = auth()->id();
        $record->save();
        AktivitasService::log('kehadiran', 'Ubah status kehadiran siswa', null, 'kehadiran', $record->id, $before, ['status' => $record->status, 'siswa_id' => $siswa->id]);

        try {
            $this->syncToGoogleSheet('kehadiran', $record->fresh('siswa', 'guru'));
        } catch (\Throwable $e) {
            // Sinkronisasi eksternal tidak boleh menggagalkan pencatatan lokal.
            ThrottledFailureLogger::report(
                'Sinkronisasi kehadiran ke Google Sheet gagal.',
                'kehadiran_gsheet_fail:',
                'sync_kehadiran',
                $e,
                $record->tenant_id !== null ? (int) $record->tenant_id : null,
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Kehadiran berhasil disimpan.',
                'status' => $record->status,
                'waktu_masuk' => $record->waktu_masuk?->format('H:i:s'),
            ]);
        }

        return back()->with('success', 'Kehadiran berhasil disimpan.');
    }

    public function tandaiSemuaHadir(Request $request, JadwalPelajaran $jadwal, MapelAttendancePolicy $policy)
    {
        $this->pastikanJadwalMilikGuru($jadwal);
        $this->pastikanWaktuJadwalTerbuka($jadwal);
        $jadwal->loadMissing('rombel');
        $students = $this->siswaUntukJadwal($jadwal, $policy);
        $presensiMapelTerpisah = $policy->requiresSeparateAttendance($jadwal->mata_pelajaran, $jadwal);

        $today = now()->toDateString();
        $now = now();
        $updatedCount = 0;
        $changedDaily = [];
        $studentIds = $students->pluck('id')->all();

        $dailyBySiswa = $studentIds === [] ? collect() : Kehadiran::withTrashed()
            ->whereIn('siswa_id', $studentIds)
            ->whereDate('tanggal', $today)
            ->get()
            ->keyBy('siswa_id');

        $mapelBySiswa = (! $presensiMapelTerpisah || $studentIds === []) ? collect() : KehadiranMapel::where('jadwal_pelajaran_id', $jadwal->id)
            ->whereIn('siswa_id', $studentIds)
            ->whereDate('tanggal', $today)
            ->get()
            ->keyBy('siswa_id');

        DB::transaction(function () use ($students, $dailyBySiswa, $mapelBySiswa, $presensiMapelTerpisah, $jadwal, $today, $now, &$updatedCount, &$changedDaily): void {
            foreach ($students as $siswa) {
                $record = $dailyBySiswa->get($siswa->id);

                if (! $record || $record->trashed() || empty($record->status)) {
                    if ($record && $record->trashed()) {
                        $record->restore();
                    }
                    $record = $record ?? new Kehadiran([
                        'siswa_id' => $siswa->id,
                        'tanggal' => $today,
                    ]);

                    $record->fill([
                        'guru_id' => auth()->id(),
                        'status' => 'H',
                        'waktu_masuk' => $record->waktu_masuk ?? $now,
                        'jadwal_pelajaran_id' => $record->jadwal_pelajaran_id ?: $jadwal->id,
                        'metode' => 'manual',
                        'keterangan' => 'Tandai hadir serentak',
                    ]);
                    $record->dicatat_oleh = auth()->id();
                    $record->save();
                    $updatedCount++;
                    $changedDaily[] = $record;
                }

                if ($presensiMapelTerpisah) {
                    $recordMapel = $mapelBySiswa->get($siswa->id);

                    if (! $recordMapel || empty($recordMapel->status)) {
                        $recordMapel = $recordMapel ?? new KehadiranMapel([
                            'jadwal_pelajaran_id' => $jadwal->id,
                            'siswa_id' => $siswa->id,
                            'tanggal' => $today,
                        ]);

                        $recordMapel->fill([
                            'guru_id' => auth()->id(),
                            'mata_pelajaran' => $jadwal->mata_pelajaran,
                            'status' => 'H',
                            'waktu_hadir' => $recordMapel->waktu_hadir ?? $now,
                            'kelas' => $jadwal->kelas,
                            'metode' => 'manual',
                            'keterangan' => 'Tandai hadir serentak',
                        ]);
                        $recordMapel->save();
                    }
                }
            }
        });

        AktivitasService::log('kehadiran', 'Tandai hadir serentak', null, 'jadwal_pelajaran', $jadwal->id, null, ['jumlah' => $updatedCount, 'tanggal' => $today]);
        if ($changedDaily !== []) {
            $this->syncBatchToGoogleSheet(
                'kehadiran',
                Kehadiran::class,
                array_map(static fn (Kehadiran $daily): int => (int) $daily->getKey(), $changedDaily)
            );
        }

        return back()->with('success', "Berhasil menandai {$updatedCount} siswa sebagai Hadir.");
    }

    public function destroy(Kehadiran $kehadiran)
    {
        if ($kehadiran->guru_id !== auth()->id()) {
            abort(403);
        }
        $kehadiran->delete();

        return back()->with('success', 'Kehadiran berhasil dihapus.');
    }

    private function pastikanJadwalMilikGuru(JadwalPelajaran $jadwal): void
    {
        abort_unless((int) $jadwal->guru_id === (int) auth()->id(), 403, 'Jadwal ini bukan tanggung jawab Anda.');
        $hariIni = now()->locale('id')->translatedFormat('l');
        abort_unless($jadwal->hari === $hariIni, 403, 'Absensi hanya dapat dicatat pada hari jadwal tersebut.');
    }

    private function pastikanWaktuJadwalTerbuka(JadwalPelajaran $jadwal): void
    {
        abort_unless(
            $this->waktuJadwalTerbuka($jadwal),
            403,
            'Pencatatan absensi hanya dibuka di sekitar waktu jadwal pelajaran.'
        );
    }

    private function waktuJadwalTerbuka(JadwalPelajaran $jadwal): bool
    {
        $now = now();
        try {
            $start = $now->copy()->startOfDay()->setTimeFromTimeString((string) $jadwal->jam_mulai);
            $end = $now->copy()->startOfDay()->setTimeFromTimeString((string) $jadwal->jam_selesai);
        } catch (\Throwable) {
            return false;
        }

        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        $start->subMinutes(max(0, (int) config('presensi.menit_sebelum_jadwal', 15)));
        $end->addMinutes(max(0, (int) config('presensi.menit_setelah_jadwal', 60)));

        return $now->betweenIncluded($start, $end);
    }

    /** @return EloquentCollection<int, Siswa> */
    private function siswaUntukJadwal(JadwalPelajaran $jadwal, MapelAttendancePolicy $policy): EloquentCollection
    {
        $query = Siswa::query()->where('aktif', true)->orderBy('nama_peserta_didik');

        if ($jadwal->rombel_id) {
            $query->where('rombel_id', $jadwal->rombel_id);
        } elseif (filled($jadwal->kelas)) {
            $query->where('kelas', $jadwal->kelas);
        } else {
            abort(422, 'Jadwal belum terhubung ke rombel atau nama kelas. Admin perlu melengkapi data jadwal.');
        }

        $students = $query->get();
        $eligible = $policy->siswaSesuaiMapel($students, $jadwal);

        return new EloquentCollection($eligible);
    }

    private function siswaTerdaftarPadaJadwal(Siswa $siswa, JadwalPelajaran $jadwal, MapelAttendancePolicy $policy): bool
    {
        if (! $siswa->aktif) {
            return false;
        }

        if ($jadwal->rombel_id) {
            $belongsToClass = (int) $siswa->rombel_id === (int) $jadwal->rombel_id;
        } else {
            $normalizeKelas = static function (?string $value): string {
                $trimmed = trim((string) $value);
                if (preg_match('/^kelas\s+(.+)$/i', $trimmed, $m)) {
                    $trimmed = trim($m[1]);
                }

                return Str::lower($trimmed);
            };
            $belongsToClass = filled($jadwal->kelas)
                && $normalizeKelas($siswa->kelas) === $normalizeKelas($jadwal->kelas);
        }

        if (! $belongsToClass) {
            return false;
        }

        return count($policy->siswaSesuaiMapel([$siswa], $jadwal)) === 1;
    }
}
