<?php

namespace App\Http\Controllers\Tka;

use App\Exceptions\SemesterTerkunciException;
use App\Http\Controllers\Controller;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Tka\AssessmentItem;
use App\Models\Tka\AssessmentResponse;
use App\Models\Tka\Dimension;
use App\Models\Tka\EarlyWarning;
use App\Models\Tka\HistoricalTracking;
use App\Models\Tka\StudentAssessment;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\SemesterGuard;
use App\Services\Tka\TkaCognitiveAnalyticsService;
use App\Support\SchemaTableCache;
use App\Support\ThrottledFailureLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TkaAssessmentController extends Controller
{
    public function index()
    {
        $assessments = StudentAssessment::with(['siswa', 'semester', 'guru'])
            ->where('guru_id', auth()->id())
            ->latest('tanggal_penilaian')
            ->paginate(20);

        return view('tka.assessments.index', compact('assessments'));
    }

    public function create()
    {
        $siswas = Siswa::where('guru_id', auth()->id())
            ->where('aktif', true)
            ->orderBy('kelas')
            ->orderBy('nama_peserta_didik')
            ->get();

        $semesters = Semester::orderBy('tahun_ajaran', 'desc')->get();

        $dimensions = Dimension::with(['assessmentItems'])
            ->where('aktif', true)
            ->orderBy('kategori')
            ->get();

        return view('tka.assessments.create', compact('siswas', 'semesters', 'dimensions'));
    }

    public function store(Request $request)
    {
        $tenantId = TenantContext::id() ?? $request->user()?->tenant_id;
        $tenantScope = function ($query) use ($tenantId): void {
            $tenantId !== null
                ? $query->where('tenant_id', $tenantId)
                : $query->whereNull('tenant_id');
        };

        $validated = $request->validate([
            'siswa_id' => ['required', Rule::exists('siswa', 'id')->where($tenantScope)],
            'semester_id' => ['required', Rule::exists('semesters', 'id')->where($tenantScope)],
            'tanggal_penilaian' => 'required|date',
            'responses' => 'required|array|min:1',
            'responses.*.assessment_item_id' => ['required', Rule::exists('tka_assessment_items', 'id')->where($tenantScope)],
            'responses.*.skor' => 'required|numeric|min:1|max:4',
            'responses.*.catatan_guru' => 'nullable|string',
        ]);

        $siswa = Siswa::findOrFail($validated['siswa_id']);
        $semester = Semester::findOrFail($validated['semester_id']);
        $this->authorize('createForStudent', [new StudentAssessment, $siswa]);
        app(SemesterGuard::class)->assertTerbuka(semesterId: (int) $semester->id);

        $itemIds = collect($validated['responses'])->pluck('assessment_item_id')->unique()->values()->all();
        $items = AssessmentItem::with('dimension')->whereIn('id', $itemIds)->get()->keyBy('id');
        foreach ($itemIds as $itemId) {
            $item = $items->get($itemId);
            if (! $item || ! $item->dimension) {
                throw ValidationException::withMessages([
                    'responses' => 'Butir penilaian TKA tidak valid atau tidak terdaftar pada sekolah ini.',
                ]);
            }
        }

        // Check if assessment already exists
        $existing = StudentAssessment::where('siswa_id', $siswa->id)
            ->where('semester_id', $semester->id)
            ->first();

        if ($existing) {
            return back()->with('error', 'Penilaian TKA untuk siswa ini pada semester tersebut sudah ada');
        }

        DB::beginTransaction();
        try {
            app(SemesterGuard::class)->lockTerbuka(semesterId: (int) $semester->id);

            // Calculate total score
            $totalScore = 0;
            $maxScore = 0;
            $totalWeight = 0;
            $skorPerDimensi = [];

            foreach ($validated['responses'] as $response) {
                $item = $items->get($response['assessment_item_id']);
                $bobotItem = (float) $item->bobot_item;
                $weightedScore = $response['skor'] * $bobotItem;
                $totalScore += $weightedScore;
                $maxScore += 4 * $bobotItem;
                $totalWeight += $bobotItem;

                // Group by dimension
                $dimId = $item->dimension_id;
                if (! isset($skorPerDimensi[$dimId])) {
                    $skorPerDimensi[$dimId] = [
                        'dimension_id' => $dimId,
                        'nama_dimensi' => $item->dimension->nama_dimensi,
                        'kategori' => $item->dimension->kategori,
                        'total_skor' => 0,
                        'maksimal' => 0,
                    ];
                }
                $skorPerDimensi[$dimId]['total_skor'] += $weightedScore;
                $skorPerDimensi[$dimId]['maksimal'] += 4 * $bobotItem;
            }

            $persentase = $maxScore > 0 ? ($totalScore / $maxScore * 100) : 0;
            $avgScore = $totalWeight > 0 ? ($totalScore / $totalWeight) : 0;

            // Determine status
            $statusKesiapan = 'belum_siap';
            if ($avgScore >= 3.5) {
                $statusKesiapan = 'sangat_siap';
            } elseif ($avgScore >= 3.0) {
                $statusKesiapan = 'siap';
            } elseif ($avgScore >= 2.0) {
                $statusKesiapan = 'perlu_bimbingan';
            }

            // Create assessment
            $assessment = StudentAssessment::create([
                'uuid' => Str::uuid(),
                'siswa_id' => $validated['siswa_id'],
                'semester_id' => $validated['semester_id'],
                'guru_id' => auth()->id(),
                'tanggal_penilaian' => $validated['tanggal_penilaian'],
                'total_score' => $totalScore,
                'max_score' => $maxScore,
                'persentase' => $persentase,
                'status_kesiapan' => $statusKesiapan,
                'skor_per_dimensi' => array_values($skorPerDimensi),
            ]);

            // Create responses (batch insert 1 query)
            $now = now();
            $responseRows = [];
            foreach ($validated['responses'] as $response) {
                $responseRows[] = [
                    'uuid' => (string) Str::uuid(),
                    'assessment_id' => $assessment->id,
                    'assessment_item_id' => $response['assessment_item_id'],
                    'skor' => $response['skor'],
                    'catatan_guru' => $response['catatan_guru'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            if ($responseRows !== []) {
                AssessmentResponse::insert($responseRows);
            }

            // Pre-fetch previous tracking & dimensions in 2 batch queries (eliminasi N+1)
            $dimIds = array_keys($skorPerDimensi);
            $previousTrackingByDim = $dimIds === []
                ? collect()
                : HistoricalTracking::where('siswa_id', $validated['siswa_id'])
                    ->whereIn('dimension_id', $dimIds)
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get()
                    ->unique('dimension_id')
                    ->keyBy('dimension_id');
            $dimensionsById = $dimIds === []
                ? collect()
                : Dimension::whereIn('id', $dimIds)->get()->keyBy('id');

            // Track historical data
            foreach ($skorPerDimensi as $dimId => $data) {
                $avgDimScore = $data['maksimal'] > 0 ? ($data['total_skor'] / $data['maksimal'] * 4) : 0;

                // Get previous score for comparison
                $previousTracking = $previousTrackingByDim->get($dimId);

                $perubahan = null;
                $trend = null;

                if ($previousTracking) {
                    $perubahan = $avgDimScore - $previousTracking->skor;
                    $trend = $perubahan > 0.1 ? 'meningkat' : ($perubahan < -0.1 ? 'menurun' : 'stabil');
                }

                HistoricalTracking::create([
                    'uuid' => Str::uuid(),
                    'siswa_id' => $validated['siswa_id'],
                    'dimension_id' => $dimId,
                    'semester_id' => $validated['semester_id'],
                    'skor' => $avgDimScore,
                    'perubahan_skor' => $perubahan,
                    'trend' => $trend,
                ]);

                // Create early warning if score below threshold
                $dimension = $dimensionsById->get($dimId);
                if ($dimension !== null && $avgDimScore < $dimension->threshold_siap && $statusKesiapan !== 'sangat_siap') {
                    $tingkat = 'rendah';
                    if ($avgDimScore < 2.0) {
                        $tingkat = 'kritis';
                    } elseif ($avgDimScore < 2.5) {
                        $tingkat = 'tinggi';
                    } elseif ($avgDimScore < 3.0) {
                        $tingkat = 'sedang';
                    }

                    $warning = new EarlyWarning([
                        'uuid' => Str::uuid(),
                        'siswa_id' => $validated['siswa_id'],
                        'semester_id' => $validated['semester_id'],
                        'dimension_id' => $dimId,
                        'tingkat_peringatan' => $tingkat,
                        'alasan_peringatan' => "Skor dimensi {$dimension->nama_dimensi} di bawah threshold ({$avgDimScore} < {$dimension->threshold_siap})",
                        'rekomendasi_tindakan' => "Perlu bimbingan intensif untuk dimensi {$dimension->nama_dimensi}",
                    ]);
                    $warning->status = 'pending';
                    $warning->save();
                }
            }

            DB::commit();
        } catch (SemesterTerkunciException $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            throw $e;
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            return back()->with('error', 'Terjadi kesalahan: '.$e->getMessage());
        }

        if (SchemaTableCache::has('tka_learning_recommendations')) {
            try {
                $analytics = app(TkaCognitiveAnalyticsService::class);
                $analytics->generateRecommendation($siswa, (int) $validated['semester_id'], (int) auth()->id());

                if ($request->filled('sync_mata_pelajaran')) {
                    $analytics->syncStudentToErapor($siswa, auth()->user(), [
                        'mata_pelajaran' => (string) $request->input('sync_mata_pelajaran'),
                        'komponen_target' => (string) $request->input('sync_komponen_target', 'sumatif'),
                        'semester_id' => (int) $validated['semester_id'],
                    ]);
                }
            } catch (\Throwable $e) {
                // Jangan gagalkan simpan asesmen bila analitik/sinkronisasi opsional belum siap.
                ThrottledFailureLogger::report(
                    'Analitik/sinkronisasi opsional pasca simpan asesmen TKA gagal.',
                    'tka_assessment_post_save_fail:',
                    'post_save_sync',
                    $e,
                    TenantContext::id(),
                );
            }
        }

        return redirect()->route('tka.assessments.show', $assessment)
            ->with('success', 'Penilaian TKA berhasil disimpan');
    }

    public function show(StudentAssessment $assessment)
    {
        $this->authorize('view', $assessment);
        $assessment->load(['siswa', 'semester', 'guru', 'responses.assessmentItem.dimension']);

        return view('tka.assessments.show', compact('assessment'));
    }

    public function bySiswa($siswaId)
    {
        $siswa = Siswa::findOrFail($siswaId);
        $this->authorize('viewStudentHistory', [new StudentAssessment, $siswa]);
        $assessments = StudentAssessment::where('siswa_id', $siswaId)
            ->where('guru_id', auth()->id())
            ->with(['semester', 'guru'])
            ->latest('tanggal_penilaian')
            ->get();

        return view('tka.assessments.by-siswa', compact('siswa', 'assessments'));
    }
}
