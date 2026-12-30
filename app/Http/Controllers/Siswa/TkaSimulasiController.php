<?php

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Controller;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\Tka\AdaptiveSimulation;
use App\Services\Tka\TkaAdaptiveBankService;
use App\Services\Tka\TkaCognitiveAnalyticsService;
use App\Services\Tka\TkaSimulasiPaketRepository;
use App\Support\SchemaTableCache;
use Carbon\Carbon;
use Illuminate\Http\Request;

class TkaSimulasiController extends Controller
{
    use HasSiswaLookup;

    /**
     * Paket Soal Simulasi TKA Mandiri (Asesmenpedia Pusmendik)
     *
     * @return array<string, array<string, mixed>>
     */
    protected function getPaketList(): array
    {
        return TkaSimulasiPaketRepository::all();
    }

    /**
     * Halaman Utama: Daftar Subtes Simulasi TKA
     */
    public function index(TkaAdaptiveBankService $adaptiveBank, TkaCognitiveAnalyticsService $analytics)
    {
        $siswa = $this->getSiswa();
        $paketList = $this->getPaketList();
        $riwayat = session('tka_simulasi_riwayat', []);
        $paketAdaptifList = $adaptiveBank->paketList();
        $riwayatAdaptif = collect();
        $profilKognitif = null;

        if ($siswa && SchemaTableCache::has('tka_adaptive_simulations')) {
            $riwayatAdaptif = AdaptiveSimulation::query()
                ->where('siswa_id', $siswa->id)
                ->where('status', 'selesai')
                ->latest('submitted_at')
                ->latest('id')
                ->limit(6)
                ->get();
            $profilKognitif = $analytics->buildStudentCognitiveProfile($siswa);
        }

        return view('siswa.tka.index', compact(
            'siswa',
            'paketList',
            'riwayat',
            'paketAdaptifList',
            'riwayatAdaptif',
            'profilKognitif'
        ));
    }

    /**
     * Konfirmasi Data Peserta & Token Ujian (Pusmendik Pre-Test Screen)
     */
    public function confirm(string $id)
    {
        $siswa = $this->getSiswa();
        $paketList = $this->getPaketList();
        abort_unless(isset($paketList[$id]), 404, 'Paket simulasi TKA tidak ditemukan.');

        $paket = $paketList[$id];
        $proctorToken = $this->proctorConfiguredToken();
        $tokenSessionKey = 'tka_simulasi_token_'.$id;

        if ($proctorToken !== '') {
            session([$tokenSessionKey => $proctorToken]);
            $token = null; // Jangan tampilkan token pengawas di layar siswa
        } else {
            $token = session($tokenSessionKey);
            if (! is_string($token) || $token === '') {
                $token = 'TKA-'.strtoupper(bin2hex(random_bytes(4)));
                session([$tokenSessionKey => $token]);
            }
        }

        return view('siswa.tka.confirm', compact('siswa', 'paket', 'token'));
    }

    /**
     * Mulai Sesi Simulasi Mandiri (Verifikasi Token)
     */
    public function start(Request $request, string $id)
    {
        $paketList = $this->getPaketList();
        abort_unless(isset($paketList[$id]), 404);

        $tokenSessionKey = 'tka_simulasi_token_'.$id;
        $proctorToken = $this->proctorConfiguredToken();
        $tokenExpected = $proctorToken !== '' ? $proctorToken : (string) session($tokenSessionKey, '');
        $tokenInput = strtoupper(trim((string) $request->input('token')));

        if ($tokenExpected === '' || ! hash_equals($tokenExpected, $tokenInput)) {
            return back()->with('error', 'Token ujian tidak valid. Pastikan Anda memasukkan kode token yang tertera.');
        }

        session()->forget($tokenSessionKey);

        // Inisialisasi sesi di memori pengerjaan
        $sessionKey = 'tka_simulasi_'.$id;
        $now = now();
        $deadline = $now->copy()->addMinutes($paketList[$id]['durasi']);

        session([
            $sessionKey => [
                'id' => $id,
                'started_at' => $now->toIso8601String(),
                'deadline_at' => $deadline->toIso8601String(),
                'answers' => [],
            ],
        ]);

        return redirect()->route('siswa.tka-simulasi.exam', $id);
    }

    private function proctorConfiguredToken(): string
    {
        try {
            $sekolah = SekolahSettings::query()->first();
            $pengaturan = is_array($sekolah?->pengaturan) ? $sekolah->pengaturan : [];

            return strtoupper(trim((string) ($pengaturan['tka_simulasi_token'] ?? '')));
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Antarmuka Lembar Ujian (Pusmendik Dual-Pane CBT Engine)
     */
    public function exam(string $id)
    {
        $siswa = $this->getSiswa();
        $paketList = $this->getPaketList();
        abort_unless(isset($paketList[$id]), 404);

        $sessionKey = 'tka_simulasi_'.$id;
        $activeSession = session($sessionKey);

        if (! $activeSession) {
            return redirect()->route('siswa.tka-simulasi.confirm', $id);
        }

        $paket = $paketList[$id];
        $questions = $paket['soal'];
        $answers = $activeSession['answers'] ?? [];
        $deadlineTs = strtotime($activeSession['deadline_at']) * 1000;

        return view('siswa.tka.exam', compact('siswa', 'paket', 'questions', 'answers', 'deadlineTs'));
    }

    /**
     * Autosave Jawaban Siswa secara Realtime (AJAX)
     */
    public function answer(Request $request, string $id)
    {
        $sessionKey = 'tka_simulasi_'.$id;
        $activeSession = session($sessionKey, []);

        $qId = (int) $request->input('question_id');
        $ans = strtoupper(trim((string) $request->input('answer')));

        $answers = $activeSession['answers'] ?? [];
        $answers[$qId] = $ans;
        $activeSession['answers'] = $answers;

        session([$sessionKey => $activeSession]);

        return response()->json([
            'saved' => true,
            'server_time' => now()->toIso8601String(),
            'message' => 'Jawaban tersimpan di server simulasi.',
        ]);
    }

    /**
     * Kumpulkan & Finalisasi Jawaban Simulasi
     */
    public function submit(Request $request, string $id)
    {
        $paketList = $this->getPaketList();
        abort_unless(isset($paketList[$id]), 404);

        $sessionKey = 'tka_simulasi_'.$id;
        $activeSession = session($sessionKey, []);
        $answers = $request->input('answers', $activeSession['answers'] ?? []);

        $paket = $paketList[$id];
        $total = count($paket['soal']);
        $benar = 0;
        $detail = [];

        foreach ($paket['soal'] as $q) {
            $userAns = $answers[$q['id']] ?? null;
            $isBenar = ($userAns === $q['kunci']);
            if ($isBenar) {
                $benar++;
            }

            $detail[] = [
                'soal' => $q,
                'user_answer' => $userAns,
                'is_correct' => $isBenar,
            ];
        }

        $skor = $total > 0 ? round(($benar / $total) * 100, 1) : 0;

        // Level Kemampuan Akademik Asesmenpedia Pusmendik
        if ($skor >= 85) {
            $level = 'Mahir';
            $levelDesc = 'Mampu bernalar kritis, mengevaluasi konteks kompleks, serta memecahkan masalah baru berbasis data secara mandiri.';
            $levelColor = 'ok';
        } elseif ($skor >= 70) {
            $level = 'Cakap';
            $levelDesc = 'Mampu mengaplikasikan pengetahuan dan konsep dalam konteks yang beragam serta menarik kesimpulan logis.';
            $levelColor = 'primary';
        } elseif ($skor >= 50) {
            $level = 'Dasar';
            $levelDesc = 'Memiliki keterampilan dan pemahaman dasar, mampu menyelesaikan permasalahan kontekstual sederhana.';
            $levelColor = 'gold';
        } else {
            $level = 'Perlu Intervensi Khusus';
            $levelDesc = 'Memerlukan penguatan konsep materi dasar dan bimbingan terfokus untuk menganalisis wacana soal.';
            $levelColor = 'bad';
        }

        $resultPayload = [
            'paket_id' => $id,
            'paket_judul' => $paket['judul'],
            'skor' => $skor,
            'benar' => $benar,
            'total' => $total,
            'level' => $level,
            'level_desc' => $levelDesc,
            'level_color' => $levelColor,
            'detail' => $detail,
            'submitted_at' => now()->format('d M Y, H:i:s'),
        ];

        // Simpan hasil ke session riwayat
        $riwayat = session('tka_simulasi_riwayat', []);
        $riwayat[$id] = [
            'skor' => $skor,
            'level' => $level,
            'submitted_at' => $resultPayload['submitted_at'],
        ];
        session(['tka_simulasi_riwayat' => $riwayat]);

        // Simpan result payload untuk ditampilkan di result view
        session(['tka_simulasi_last_result_'.$id => $resultPayload]);
        session()->forget($sessionKey);

        // Rekam juga ke basis data agar masuk ke rekap kognitif siswa & laporan orang tua
        $siswa = $this->getSiswa();
        if ($siswa && SchemaTableCache::has('tka_adaptive_simulations')) {
            $durasiDetik = 60;
            if (! empty($activeSession['started_at'])) {
                try {
                    $durasiDetik = max(1, (int) Carbon::parse($activeSession['started_at'])->diffInSeconds(now()));
                } catch (\Throwable) {
                    $durasiDetik = 60;
                }
            }

            app(TkaAdaptiveBankService::class)->recordStandaloneSubmission(
                $siswa,
                $id,
                $paket['judul'],
                $detail,
                (float) $skor,
                $level,
                $durasiDetik
            );

            if (SchemaTableCache::has('tka_learning_recommendations')) {
                app(TkaCognitiveAnalyticsService::class)->generateRecommendation($siswa);
            }
        }

        return redirect()->route('siswa.tka-simulasi.result', $id);
    }

    /**
     * Laporan Diagnostik Capaian Akademik Siswa
     */
    public function result(string $id)
    {
        $siswa = $this->getSiswa();
        $paketList = $this->getPaketList();
        abort_unless(isset($paketList[$id]), 404);

        $result = session('tka_simulasi_last_result_'.$id);

        if (! $result) {
            return redirect()->route('siswa.tka-simulasi.index')
                ->with('error', 'Belum ada hasil simulasi yang tercatat untuk subtes ini.');
        }

        return view('siswa.tka.result', compact('siswa', 'result'));
    }

    /**
     * Mulai sesi Simulasi Adaptif (CAT) bertingkat kesulitan dinamis.
     */
    public function startAdaptif(string $paket, TkaAdaptiveBankService $bank)
    {
        $paketAdaptif = $bank->paketList();
        abort_unless(isset($paketAdaptif[$paket]), 404, 'Paket simulasi adaptif tidak ditemukan.');

        $siswa = $this->getSiswa();
        if (! $siswa) {
            return redirect()->route('siswa.tka-simulasi.index')
                ->with('error', 'Akun Anda belum terhubung ke profil peserta didik untuk memulai simulasi adaptif.');
        }

        $simulation = $bank->startSimulation($siswa, $paket);

        return redirect()->route('siswa.tka-simulasi.adaptif.play', $simulation);
    }

    /**
     * Halaman pengerjaan per butir pada Simulasi Adaptif (CAT).
     */
    public function playAdaptif(AdaptiveSimulation $simulation, TkaAdaptiveBankService $bank)
    {
        $siswa = $this->getSiswa();
        abort_unless($siswa && (int) $simulation->siswa_id === (int) $siswa->id, 403, 'Sesi simulasi ini bukan milik Anda.');

        if ($simulation->status === 'selesai') {
            return redirect()->route('siswa.tka-simulasi.adaptif.result', $simulation);
        }

        $question = $bank->nextQuestionFor($simulation);
        if (! $question) {
            $bank->finalizeSimulation($simulation);

            return redirect()->route('siswa.tka-simulasi.adaptif.result', $simulation);
        }

        $paket = $bank->getPaket($simulation->paket_kode);
        $nomorUrut = (int) $simulation->total_soal + 1;

        return view('siswa.tka.adaptif-play', compact('siswa', 'simulation', 'paket', 'question', 'nomorUrut'));
    }

    /**
     * Simpan jawaban 1 langkah adaptif & sesuaikan tingkat kesulitan butir berikutnya.
     */
    public function answerAdaptif(
        Request $request,
        AdaptiveSimulation $simulation,
        TkaAdaptiveBankService $bank,
        TkaCognitiveAnalyticsService $analytics
    ) {
        $siswa = $this->getSiswa();
        abort_unless($siswa && (int) $simulation->siswa_id === (int) $siswa->id, 403, 'Sesi simulasi ini bukan milik Anda.');

        $validated = $request->validate([
            'question_id' => 'required|string|max:30',
            'answer' => 'required|string|in:A,B,C,D,a,b,c,d',
            'durasi_detik' => 'nullable|integer|min:1|max:1800',
        ]);

        $simulation = $bank->recordStep(
            $simulation,
            $validated['question_id'],
            $validated['answer'],
            (int) ($validated['durasi_detik'] ?? 15)
        );

        if ($simulation->status === 'selesai') {
            $analytics->generateRecommendation($siswa);

            return redirect()->route('siswa.tka-simulasi.adaptif.result', $simulation)
                ->with('success', 'Simulasi adaptif selesai! Hasil dan waktu pengerjaan telah dilaporkan juga ke akun Orang Tua/Wali.');
        }

        return redirect()->route('siswa.tka-simulasi.adaptif.play', $simulation);
    }

    /**
     * Ringkasan hasil Simulasi Adaptif (skor berbobot, jejak kesulitan, waktu pengerjaan).
     */
    public function resultAdaptif(AdaptiveSimulation $simulation, TkaCognitiveAnalyticsService $analytics)
    {
        $siswa = $this->getSiswa();
        abort_unless($siswa && (int) $simulation->siswa_id === (int) $siswa->id, 403, 'Sesi simulasi ini bukan milik Anda.');

        if ($simulation->status !== 'selesai') {
            return redirect()->route('siswa.tka-simulasi.adaptif.play', $simulation);
        }

        $profile = $analytics->buildStudentCognitiveProfile($siswa);
        $rekomendasi = $profile['rekomendasi'];

        return view('siswa.tka.adaptif-result', compact('siswa', 'simulation', 'profile', 'rekomendasi'));
    }

    /**
     * Dashboard Profil Kognitif & Rekomendasi Belajar Personal untuk Siswa.
     */
    public function profilKognitif(TkaCognitiveAnalyticsService $analytics, TkaAdaptiveBankService $bank)
    {
        $siswa = $this->getSiswa();
        $paketAdaptifList = $bank->paketList();

        if (! $siswa) {
            return view('siswa.tka.kognitif', [
                'siswa' => null,
                'profile' => null,
                'rekomendasi' => null,
                'riwayatSimulasi' => collect(),
                'paketAdaptifList' => $paketAdaptifList,
            ]);
        }

        $profile = $analytics->buildStudentCognitiveProfile($siswa);
        $rekomendasi = $profile['rekomendasi'];
        $riwayatSimulasi = AdaptiveSimulation::query()
            ->where('siswa_id', $siswa->id)
            ->where('status', 'selesai')
            ->latest('submitted_at')
            ->latest('id')
            ->limit(15)
            ->get();

        return view('siswa.tka.kognitif', compact(
            'siswa',
            'profile',
            'rekomendasi',
            'riwayatSimulasi',
            'paketAdaptifList'
        ));
    }
}
