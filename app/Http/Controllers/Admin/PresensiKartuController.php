<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateKartuMassalPdfJob;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\AktivitasService;
use App\Services\Presensi\CetakKartuMassalBatchStore;
use App\Services\Presensi\IdentityCardService;
use App\Services\Presensi\StudentQrHasher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class PresensiKartuController extends Controller
{
    public function index(Request $request, CetakKartuMassalBatchStore $batchStore)
    {
        $jenis = in_array($request->query('jenis'), ['siswa', 'pegawai'], true)
            ? (string) $request->query('jenis')
            : 'siswa';

        $studentQuery = Siswa::query()->with('rombel')->where('aktif', true);
        if ($request->filled('rombel_id')) {
            $studentQuery->where('rombel_id', (int) $request->query('rombel_id'));
        }
        if ($jenis === 'siswa' && $request->filled('q')) {
            $term = trim((string) $request->query('q'));
            $studentQuery->where(function ($builder) use ($term) {
                $pattern = '%'.mb_strtolower($term).'%';
                $builder->whereRaw('LOWER(nama_peserta_didik) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(nis) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(nisn, \'\')) LIKE ?', [$pattern]);
            });
        }

        $students = $studentQuery->orderBy('kelas')->orderBy('nama_peserta_didik')->paginate(40)->withQueryString();
        $rombels = Rombel::query()->orderBy('tingkat')->orderBy('nama_rombel')->get(['id', 'nama_rombel', 'tingkat']);

        $pegawaiQuery = User::forSchool()
            ->whereIn('peran', IdentityCardService::PERAN_PEGAWAI)
            ->where('aktif', true);
        if ($request->filled('peran') && in_array($request->query('peran'), IdentityCardService::PERAN_PEGAWAI, true)) {
            $pegawaiQuery->where('peran', (string) $request->query('peran'));
        }
        if ($jenis === 'pegawai' && $request->filled('q')) {
            $term = trim((string) $request->query('q'));
            $pegawaiQuery->where(function ($builder) use ($term) {
                $pattern = '%'.mb_strtolower($term).'%';
                $builder->whereRaw('LOWER(nama_lengkap) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(nama_pengguna) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(nip, \'\')) LIKE ?', [$pattern]);
            });
        }

        $pegawai = $pegawaiQuery->orderBy('peran')->orderBy('nama_lengkap')->get();

        $ringkasan = [
            'siswa_total' => Siswa::query()->where('aktif', true)->count(),
            'siswa_berkartu' => Siswa::query()->where('aktif', true)->whereNotNull('qr_token_hash')->count(),
            'pegawai_total' => User::forSchool()->whereIn('peran', IdentityCardService::PERAN_PEGAWAI)->where('aktif', true)->count(),
            'pegawai_berkartu' => User::forSchool()->whereIn('peran', IdentityCardService::PERAN_PEGAWAI)->where('aktif', true)->whereNotNull('qr_token_hash')->count(),
        ];

        $activeBatch = null;
        $tenantId = TenantContext::id();
        $userId = (int) ($request->user()?->id ?? 0);
        if ($userId > 0) {
            $latestBatchId = $batchStore->latestBatchId($tenantId, $userId, $jenis);
            if ($latestBatchId !== null) {
                $candidate = $batchStore->get($latestBatchId, $tenantId);
                if ($candidate !== null && (int) ($candidate['user_id'] ?? 0) === $userId) {
                    $activeBatch = $this->formatBatchPayload($candidate);
                }
            }
        }

        return view('admin.presensi.kartu', compact('students', 'rombels', 'pegawai', 'jenis', 'ringkasan', 'activeBatch'));
    }

    public function bind(Request $request, Siswa $siswa, StudentQrHasher $hasher)
    {
        abort_unless($siswa->aktif, 422, 'Siswa tidak aktif.');
        $validated = $request->validate([
            'qr_payload' => 'required|string|max:2048',
        ]);
        $digest = $hasher->hash($validated['qr_payload']);

        // Cek semua pemilik tanpa mengungkap identitas, termasuk token transisi.
        $otherStudent = Siswa::withoutGlobalScopes()->where('id', '!=', $siswa->id)
            ->where(fn ($q) => $q->where('qr_token_hash', $digest)->orWhere('qr_previous_token_hash', $digest))->exists();
        $otherStaff = User::withTrashed()->where(fn ($q) => $q->where('qr_token_hash', $digest)->orWhere('qr_previous_token_hash', $digest))->exists();
        if ($otherStudent || $otherStaff) {
            return response()->json([
                'success' => false,
                'message' => 'QR ini sudah terhubung ke pengguna lain. Lepaskan kartu lama terlebih dahulu.',
            ], Response::HTTP_CONFLICT);
        }

        $hadCard = filled($siswa->qr_token_hash);
        $siswa->forceFill([
            'qr_token_hash' => $digest,
            'qr_revoked' => false,
            'qr_card_version' => 0,
            'qr_previous_token_hash' => null,
            'printed_version' => 0,
            'printed_at' => null,
        ])->save();

        AktivitasService::log(
            'kehadiran',
            $hadCard ? 'Ganti QR kartu siswa' : 'Hubungkan QR kartu siswa',
            'QR kartu untuk siswa '.$siswa->nama_peserta_didik.' '.($hadCard ? 'diperbarui.' : 'dihubungkan.'),
            'siswa',
            $siswa->id,
            ['qr_terhubung' => $hadCard],
            ['qr_terhubung' => true],
        );

        return response()->json([
            'success' => true,
            'message' => 'Kartu QR berhasil dihubungkan ke '.$siswa->nama_peserta_didik.'.',
            'student' => ['id' => $siswa->id, 'nama' => $siswa->nama_peserta_didik],
        ]);
    }

    public function reset(Siswa $siswa)
    {
        abort_unless(filled($siswa->qr_token_hash), 404);
        $siswa->forceFill([
            'qr_token_hash' => null,
            'qr_revoked' => true,
            'qr_card_version' => 0,
            'qr_previous_token_hash' => null,
            'printed_version' => 0,
            'printed_at' => null,
        ])->save();

        AktivitasService::log(
            'kehadiran',
            'Lepas QR kartu siswa',
            'QR kartu siswa '.$siswa->nama_peserta_didik.' dinonaktifkan oleh admin.',
            'siswa',
            $siswa->id,
            ['qr_terhubung' => true],
            ['qr_terhubung' => false],
        );

        return redirect()->route('admin.presensi.kartu.index', ['jenis' => 'siswa'])
            ->with('success', 'QR kartu siswa berhasil dilepas.');
    }

    public function issueSiswa(Siswa $siswa, IdentityCardService $cards)
    {
        abort_unless($siswa->aktif, 422, 'Siswa tidak aktif.');
        $hadCard = filled($siswa->qr_token_hash);
        $cards->issueSiswaCard($siswa, true);

        AktivitasService::log(
            'kehadiran',
            $hadCard ? 'Putar ulang kartu identitas siswa' : 'Terbitkan kartu identitas siswa',
            'Kartu identitas QR sistem untuk siswa '.$siswa->nama_peserta_didik.' diterbitkan (v'.$siswa->qr_card_version.').',
            'siswa',
            $siswa->id,
            ['qr_terhubung' => $hadCard],
            ['qr_terhubung' => true, 'versi' => $siswa->qr_card_version],
        );

        return redirect()->back()->with('success', 'Kartu identitas QR untuk '.$siswa->nama_peserta_didik.' berhasil diterbitkan.');
    }

    public function issueSiswaMassal(Request $request, IdentityCardService $cards)
    {
        $query = Siswa::query()->where('aktif', true);
        if ($request->filled('rombel_id')) {
            $query->where('rombel_id', (int) $request->input('rombel_id'));
        }
        $putarUlang = $request->boolean('putar_ulang');
        if (! $putarUlang) {
            $query->whereNull('qr_token_hash');
        }

        $jumlah = 0;
        foreach ($query->cursor() as $siswa) {
            if ($cards->issueSiswaCard($siswa, $putarUlang) !== null) {
                $jumlah++;
            }
        }

        AktivitasService::log(
            'kehadiran',
            'Terbitkan massal kartu identitas siswa',
            "Menerbitkan {$jumlah} kartu identitas QR siswa.",
            'siswa',
            null,
            null,
            ['jumlah' => $jumlah, 'putar_ulang' => $putarUlang],
        );

        return redirect()->route('admin.presensi.kartu.index', array_filter([
            'jenis' => 'siswa',
            'rombel_id' => $request->input('rombel_id'),
        ]))->with('success', "{$jumlah} kartu identitas siswa siap dicetak dan dipindai.");
    }

    public function cetakSiswa(Siswa $siswa, IdentityCardService $cards)
    {
        abort_unless($siswa->aktif, 404);
        $siswa->loadMissing('rombel');
        $sekolah = SekolahSettings::query()->first() ?? new SekolahSettings;
        $card = $cards->buildSiswaCardViewModel($siswa, $sekolah, true);
        if ($card['qr_svg']) {
            $cards->markSiswaAsPrinted($siswa);
        }

        return view('presensi.kartu-cetak', [
            'judul' => 'Kartu Identitas Siswa — '.$siswa->nama_peserta_didik,
            'subjudul' => ($siswa->rombel?->nama_rombel ?? $siswa->kelas ?? 'Siswa Aktif'),
            'cards' => [$card],
            'kembaliUrl' => route('admin.presensi.kartu.index', ['jenis' => 'siswa']),
        ]);
    }

    public function cetakSiswaMassal(Request $request, IdentityCardService $cards)
    {
        $query = Siswa::query()->with('rombel')->where('aktif', true);
        $subjudul = 'Semua Kelas';
        $currentRombel = null;

        if ($request->filled('rombel_id')) {
            $currentRombel = Rombel::findOrFail((int) $request->query('rombel_id'));
            $query->where('rombel_id', $currentRombel->id);
            $subjudul = 'Kelas '.$currentRombel->nama_rombel;
        }

        $sekolah = SekolahSettings::query()->first() ?? new SekolahSettings;
        $totalSiswa = (clone $query)->count();

        // Pratinjau GET bersifat read-only (tanpa efek samping mutasi QR atau printed_at).
        $perPage = 80;
        $page = max(1, (int) $request->query('page', 1));
        $totalPages = (int) max(1, ceil($totalSiswa / $perPage));

        if (! $request->filled('rombel_id') && $totalSiswa > $perPage) {
            $list = $query->orderBy('kelas')->orderBy('nama_peserta_didik')
                ->forPage($page, $perPage)
                ->get();
            $subjudul = "Semua Kelas · Batch {$page} dari {$totalPages} (".count($list)." dari {$totalSiswa} siswa)";
        } else {
            $list = $query->orderBy('kelas')->orderBy('nama_peserta_didik')->get();
        }

        $cardItems = $list->map(
            fn (Siswa $s) => $cards->buildSiswaCardViewModel($s, $sekolah, false)
        )->all();
        $rombels = Rombel::query()->orderBy('tingkat')->orderBy('nama_rombel')->get(['id', 'nama_rombel']);

        return view('presensi.kartu-cetak', [
            'judul' => 'Cetak Kartu Identitas Siswa',
            'subjudul' => $subjudul,
            'cards' => $cardItems,
            'kembaliUrl' => route('admin.presensi.kartu.index', array_filter([
                'jenis' => 'siswa',
                'rombel_id' => $request->query('rombel_id'),
            ])),
            'pagination' => [
                'current' => $page,
                'total_pages' => $totalPages,
                'total_items' => $totalSiswa,
                'per_page' => $perPage,
                'rombel_id' => $request->query('rombel_id'),
            ],
            'rombels' => $rombels,
            'current_rombel_id' => $request->query('rombel_id'),
            'jenis_kartu' => 'siswa',
        ]);
    }

    public function rollbackSiswa(Siswa $siswa, IdentityCardService $cards)
    {
        abort_unless($siswa->aktif, 422, 'Siswa tidak aktif.');
        abort_unless((int) $siswa->printed_version > 0, 422, 'Siswa belum memiliki versi kartu fisik yang tercetak.');

        $oldVer = $siswa->qr_card_version;
        $success = $cards->rollbackSiswaToPrintedVersion($siswa);

        if ($success) {
            AktivitasService::log(
                'kehadiran',
                'Pulihkan versi QR kartu siswa',
                "Mengembalikan QR kartu {$siswa->nama_peserta_didik} dari v{$oldVer} ke versi cetak v{$siswa->printed_version}.",
                'siswa',
                $siswa->id,
                ['versi_sebelum' => $oldVer],
                ['versi_dipulihkan' => $siswa->printed_version],
            );

            return redirect()->back()->with('success', "QR kartu {$siswa->nama_peserta_didik} berhasil dikembalikan ke versi tercetak (v{$siswa->printed_version}). Kartu fisik lama dapat digunakan kembali!");
        }

        return redirect()->back()->with('error', 'Gagal memulihkan ke versi cetak.');
    }

    public function bindPegawai(Request $request, User $pegawai, StudentQrHasher $hasher)
    {
        $pegawai = User::forSchool()->findOrFail($pegawai->id);
        abort_unless(
            $pegawai->aktif && in_array($pegawai->peran, IdentityCardService::PERAN_PEGAWAI, true),
            422,
            'Akun bukan pegawai aktif.'
        );

        $validated = $request->validate([
            'qr_payload' => 'required|string|max:2048',
        ]);
        $digest = $hasher->hash($validated['qr_payload']);

        $otherStaff = User::withTrashed()->where('id', '!=', $pegawai->id)
            ->where(fn ($q) => $q->where('qr_token_hash', $digest)->orWhere('qr_previous_token_hash', $digest))->exists();
        $otherStudent = Siswa::withoutGlobalScopes()
            ->where(fn ($q) => $q->where('qr_token_hash', $digest)->orWhere('qr_previous_token_hash', $digest))->exists();
        if ($otherStaff || $otherStudent) {
            return response()->json([
                'success' => false,
                'message' => 'QR ini sudah terhubung ke pengguna lain. Lepaskan kartu lama terlebih dahulu.',
            ], Response::HTTP_CONFLICT);
        }

        $hadCard = filled($pegawai->qr_token_hash);
        $pegawai->forceFill([
            'qr_token_hash' => $digest,
            'qr_revoked' => false,
            'qr_card_version' => 0,
            'qr_previous_token_hash' => null,
            'printed_version' => 0,
            'printed_at' => null,
        ])->save();

        AktivitasService::log(
            'kehadiran',
            $hadCard ? 'Ganti QR kartu pegawai' : 'Hubungkan QR kartu pegawai',
            'QR kartu untuk pegawai '.$pegawai->nama_lengkap.' dihubungkan.',
            'users',
            $pegawai->id,
            ['qr_terhubung' => $hadCard],
            ['qr_terhubung' => true],
        );

        return response()->json([
            'success' => true,
            'message' => 'Kartu QR berhasil dihubungkan ke '.$pegawai->nama_lengkap.'.',
            'staff' => ['id' => $pegawai->id, 'nama' => $pegawai->nama_lengkap],
        ]);
    }

    public function issuePegawai(User $pegawai, IdentityCardService $cards)
    {
        $pegawai = User::forSchool()->findOrFail($pegawai->id);
        abort_unless(
            $pegawai->aktif && in_array($pegawai->peran, IdentityCardService::PERAN_PEGAWAI, true),
            422,
            'Akun bukan pegawai aktif.'
        );

        $hadCard = filled($pegawai->qr_token_hash);
        $cards->issuePegawaiCard($pegawai, true);

        AktivitasService::log(
            'kehadiran',
            $hadCard ? 'Putar ulang kartu identitas pegawai' : 'Terbitkan kartu identitas pegawai',
            'Kartu identitas QR sistem untuk '.$pegawai->nama_lengkap.' diterbitkan (v'.$pegawai->qr_card_version.').',
            'users',
            $pegawai->id,
            ['qr_terhubung' => $hadCard],
            ['qr_terhubung' => true, 'versi' => $pegawai->qr_card_version],
        );

        return redirect()->back()->with('success', 'Kartu identitas QR untuk '.$pegawai->nama_lengkap.' berhasil diterbitkan.');
    }

    public function issuePegawaiMassal(Request $request, IdentityCardService $cards)
    {
        $query = User::forSchool()
            ->whereIn('peran', IdentityCardService::PERAN_PEGAWAI)
            ->where('aktif', true);

        $putarUlang = $request->boolean('putar_ulang');
        if (! $putarUlang) {
            $query->whereNull('qr_token_hash');
        }

        $jumlah = 0;
        foreach ($query->cursor() as $person) {
            if ($cards->issuePegawaiCard($person, $putarUlang) !== null) {
                $jumlah++;
            }
        }

        AktivitasService::log(
            'kehadiran',
            'Terbitkan massal kartu identitas pegawai',
            "Menerbitkan {$jumlah} kartu identitas QR guru & pegawai.",
            'users',
            null,
            null,
            ['jumlah' => $jumlah, 'putar_ulang' => $putarUlang],
        );

        return redirect()->route('admin.presensi.kartu.index', ['jenis' => 'pegawai'])
            ->with('success', "{$jumlah} kartu identitas guru & pegawai siap dicetak dan dipindai.");
    }

    public function resetPegawai(User $pegawai)
    {
        $pegawai = User::forSchool()->findOrFail($pegawai->id);
        abort_unless(filled($pegawai->qr_token_hash), 404);
        $pegawai->forceFill([
            'qr_token_hash' => null,
            'qr_revoked' => true,
            'qr_card_version' => 0,
            'qr_previous_token_hash' => null,
            'printed_version' => 0,
            'printed_at' => null,
        ])->save();

        AktivitasService::log(
            'kehadiran',
            'Lepas QR kartu pegawai',
            'QR kartu pegawai '.$pegawai->nama_lengkap.' dinonaktifkan oleh admin.',
            'users',
            $pegawai->id,
            ['qr_terhubung' => true],
            ['qr_terhubung' => false],
        );

        return redirect()->route('admin.presensi.kartu.index', ['jenis' => 'pegawai'])
            ->with('success', 'QR kartu pegawai berhasil dilepas.');
    }

    public function cetakPegawai(User $pegawai, IdentityCardService $cards)
    {
        $pegawai = User::forSchool()->findOrFail($pegawai->id);
        abort_unless(
            $pegawai->aktif && in_array($pegawai->peran, IdentityCardService::PERAN_PEGAWAI, true),
            404
        );
        $sekolah = SekolahSettings::query()->first() ?? new SekolahSettings;
        $card = $cards->buildPegawaiCardViewModel($pegawai, $sekolah, null, true);
        if ($card['qr_svg']) {
            $cards->markPegawaiAsPrinted($pegawai);
        }

        return view('presensi.kartu-cetak', [
            'judul' => 'Kartu Identitas Pegawai — '.$pegawai->nama_lengkap,
            'subjudul' => ucfirst((string) $pegawai->peran),
            'cards' => [$card],
            'kembaliUrl' => route('admin.presensi.kartu.index', ['jenis' => 'pegawai']),
        ]);
    }

    public function cetakPegawaiMassal(Request $request, IdentityCardService $cards)
    {
        $query = User::forSchool()
            ->whereIn('peran', IdentityCardService::PERAN_PEGAWAI)
            ->where('aktif', true);

        if ($request->filled('peran') && in_array($request->query('peran'), IdentityCardService::PERAN_PEGAWAI, true)) {
            $query->where('peran', (string) $request->query('peran'));
        }

        $sekolah = SekolahSettings::query()->first() ?? new SekolahSettings;
        $ptkByDapodik = Ptk::query()->whereNotNull('dapodik_id')->get()->keyBy('dapodik_id');
        $list = $query->orderBy('peran')->orderBy('nama_lengkap')->get();

        // Pratinjau GET bersifat read-only (tanpa efek samping mutasi QR atau printed_at).
        $cardItems = $list->map(function (User $person) use ($cards, $sekolah, $ptkByDapodik) {
            $ptk = $person->dapodik_id ? $ptkByDapodik->get($person->dapodik_id) : null;

            return $cards->buildPegawaiCardViewModel($person, $sekolah, $ptk, false);
        })->all();

        return view('presensi.kartu-cetak', [
            'judul' => 'Cetak Kartu Identitas Guru & Pegawai',
            'subjudul' => count($cardItems).' kartu aktif',
            'cards' => $cardItems,
            'kembaliUrl' => route('admin.presensi.kartu.index', ['jenis' => 'pegawai']),
            'jenis_kartu' => 'pegawai',
            'current_peran' => $request->query('peran'),
        ]);
    }

    public function antreCetakMassal(Request $request, CetakKartuMassalBatchStore $batchStore)
    {
        $validated = $request->validate([
            'jenis' => ['required', Rule::in(['siswa', 'pegawai'])],
            'rombel_id' => ['nullable', 'integer'],
            'peran' => ['nullable', Rule::in(IdentityCardService::PERAN_PEGAWAI)],
            'sisi' => ['nullable', Rule::in(['depan', 'belakang', 'bolak-balik'])],
            'terbitkan_otomatis' => ['nullable', 'boolean'],
        ]);

        $jenis = (string) $validated['jenis'];
        $sisi = (string) ($validated['sisi'] ?? 'depan');
        $rombelId = isset($validated['rombel_id']) ? (int) $validated['rombel_id'] : null;
        $peran = isset($validated['peran']) ? (string) $validated['peran'] : null;
        $terbitkanOtomatis = $request->has('terbitkan_otomatis')
            ? $request->boolean('terbitkan_otomatis')
            : true;

        if ($jenis === 'siswa') {
            $query = Siswa::query()->where('aktif', true);
            if ($rombelId !== null) {
                $rombel = Rombel::findOrFail($rombelId);
                $query->where('rombel_id', $rombel->id);
            }
            $total = $query->count();
        } else {
            $query = User::forSchool()
                ->whereIn('peran', IdentityCardService::PERAN_PEGAWAI)
                ->where('aktif', true);
            if ($peran !== null) {
                $query->where('peran', $peran);
            }
            $total = $query->count();
        }

        if ($total === 0) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada data aktif yang dapat dicetak pada filter terpilih.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return redirect()->back()->with('error', 'Tidak ada data aktif yang dapat dicetak pada filter terpilih.');
        }

        $tenantId = TenantContext::id();
        $adminId = (int) $request->user()->id;
        $batchId = (string) Str::uuid();

        $state = $batchStore->init(
            $batchId,
            $tenantId,
            $adminId,
            $jenis,
            ['rombel_id' => $rombelId, 'peran' => $peran, 'sisi' => $sisi],
            $total,
        );

        GenerateKartuMassalPdfJob::dispatch(
            $batchId,
            $tenantId,
            $adminId,
            $jenis,
            $rombelId,
            $peran,
            $sisi,
            $terbitkanOtomatis,
        );

        $latest = $batchStore->get($batchId, $tenantId) ?? $state;
        $payload = $this->formatBatchPayload($latest);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Cetak massal PDF dimasukkan ke antrean.',
                'batch' => $payload,
            ], Response::HTTP_ACCEPTED);
        }

        return redirect()->route('admin.presensi.kartu.index', array_filter([
            'jenis' => $jenis,
            'rombel_id' => $rombelId,
            'peran' => $peran,
        ]))->with('success', "Antrean cetak PDF ({$total} kartu) telah dimulai. Pantau progresnya pada panel di bawah.");
    }

    public function statusCetakMassal(Request $request, string $batchId, CetakKartuMassalBatchStore $batchStore)
    {
        $batch = $this->resolveOwnedBatch($request, $batchId, $batchStore);

        return response()->json([
            'success' => true,
            'batch' => $this->formatBatchPayload($batch),
        ]);
    }

    public function batalCetakMassal(Request $request, string $batchId, CetakKartuMassalBatchStore $batchStore)
    {
        $this->resolveOwnedBatch($request, $batchId, $batchStore);
        $updated = $batchStore->requestCancel($batchId, TenantContext::id());

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Permintaan pembatalan cetak massal telah dicatat.',
                'batch' => $updated ? $this->formatBatchPayload($updated) : null,
            ]);
        }

        return redirect()->back()->with('success', 'Proses cetak kartu massal dibatalkan.');
    }

    public function unduhCetakMassal(Request $request, string $batchId, CetakKartuMassalBatchStore $batchStore)
    {
        $batch = $this->resolveOwnedBatch($request, $batchId, $batchStore);
        abort_unless(($batch['status'] ?? null) === 'selesai', Response::HTTP_CONFLICT, 'File PDF kartu belum siap diunduh.');

        $filePath = (string) ($batch['file_path'] ?? '');
        abort_unless($filePath !== '' && Storage::disk('local')->exists($filePath), Response::HTTP_NOT_FOUND, 'File PDF kartu sudah kedaluwarsa atau tidak ditemukan.');

        $filename = (string) ($batch['filename'] ?: 'kartu-identitas.pdf');

        return Storage::disk('local')->download($filePath, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveOwnedBatch(Request $request, string $batchId, CetakKartuMassalBatchStore $batchStore): array
    {
        $tenantId = TenantContext::id();
        $batch = $batchStore->get($batchId, $tenantId);
        abort_if($batch === null, Response::HTTP_NOT_FOUND, 'Batch cetak kartu tidak ditemukan atau sudah kedaluwarsa.');
        abort_unless(
            (int) ($batch['user_id'] ?? 0) === (int) $request->user()->id
            && ($batch['tenant_id'] ?? null) === $tenantId,
            Response::HTTP_FORBIDDEN,
            'Anda tidak berhak mengakses batch cetak kartu ini.'
        );

        return $batch;
    }

    /**
     * @param  array<string, mixed>  $batch
     * @return array<string, mixed>
     */
    private function formatBatchPayload(array $batch): array
    {
        $total = max(0, (int) ($batch['total'] ?? 0));
        $diproses = max(0, (int) ($batch['diproses'] ?? 0));
        $persen = $total > 0 ? min(100, (int) round(($diproses / $total) * 100)) : 0;
        $batchId = (string) ($batch['batch_id'] ?? '');
        $status = (string) ($batch['status'] ?? 'antre');

        return [
            'batch_id' => $batchId,
            'jenis' => (string) ($batch['jenis'] ?? 'siswa'),
            'sisi' => (string) ($batch['sisi'] ?? 'depan'),
            'status' => $status,
            'diproses' => $diproses,
            'total' => $total,
            'persen' => $status === 'selesai' ? 100 : $persen,
            'filename' => $batch['filename'] ?? null,
            'error' => $batch['error'] ?? null,
            'status_url' => $batchId !== '' ? route('admin.presensi.kartu.cetak-massal.status', ['batchId' => $batchId]) : null,
            'cancel_url' => $batchId !== '' ? route('admin.presensi.kartu.cetak-massal.batal', ['batchId' => $batchId]) : null,
            'download_url' => ($batchId !== '' && $status === 'selesai')
                ? route('admin.presensi.kartu.cetak-massal.unduh', ['batchId' => $batchId])
                : null,
        ];
    }

    public function rollbackPegawai(User $pegawai, IdentityCardService $cards)
    {
        $pegawai = User::forSchool()->findOrFail($pegawai->id);
        abort_unless(
            $pegawai->aktif && in_array($pegawai->peran, IdentityCardService::PERAN_PEGAWAI, true),
            422,
            'Akun bukan pegawai aktif.'
        );
        abort_unless((int) $pegawai->printed_version > 0, 422, 'Pegawai belum memiliki versi kartu fisik yang tercetak.');

        $oldVer = $pegawai->qr_card_version;
        $success = $cards->rollbackPegawaiToPrintedVersion($pegawai);

        if ($success) {
            AktivitasService::log(
                'kehadiran',
                'Pulihkan versi QR kartu pegawai',
                "Mengembalikan QR kartu {$pegawai->nama_lengkap} dari v{$oldVer} ke versi cetak v{$pegawai->printed_version}.",
                'users',
                $pegawai->id,
                ['versi_sebelum' => $oldVer],
                ['versi_dipulihkan' => $pegawai->printed_version],
            );

            return redirect()->back()->with('success', "QR kartu {$pegawai->nama_lengkap} berhasil dikembalikan ke versi tercetak (v{$pegawai->printed_version}). Kartu fisik lama dapat digunakan kembali!");
        }

        return redirect()->back()->with('error', 'Gagal memulihkan ke versi cetak.');
    }
}
