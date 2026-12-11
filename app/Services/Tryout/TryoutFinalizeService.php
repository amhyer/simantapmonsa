<?php

namespace App\Services\Tryout;

use App\Models\Tryout\Result;
use App\Models\Tryout\StudentAnswer;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Services\Exam\DistributedConsistencyGuard;
use App\Services\TryoutEngineBridge;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Finalisasi otomatis percobaan Tryout yang telah melewati batas waktu server
 * (baik durasi pengerjaan maupun tanggal_selesai sesi) agar percobaan tidak
 * menggantung tanpa penilaian saat browser siswa tertutup atau terputus.
 */
class TryoutFinalizeService
{
    public function __construct(
        private readonly TryoutEngineBridge $bridge,
        private readonly DistributedConsistencyGuard $guard,
    ) {}

    public function isExpired(Result $result, ?Carbon $now = null): bool
    {
        if ($result->getAttribute('waktu_selesai') !== null) {
            return false;
        }

        $now ??= now();
        $session = $result->session;
        if (! $session) {
            return false;
        }

        $tanggalSelesai = $session->getAttribute('tanggal_selesai');
        if ($tanggalSelesai instanceof \DateTimeInterface && $now->greaterThanOrEqualTo($tanggalSelesai)) {
            return true;
        }

        $package = $session->package;
        $durasiMenit = (int) ($session->durasi_menit ?: ($package ? $package->durasi_total_menit : 0));
        $waktuMulai = $result->getAttribute('waktu_mulai');
        if ($waktuMulai instanceof \DateTimeInterface && $durasiMenit > 0) {
            $deadline = Carbon::instance($waktuMulai)->addMinutes($durasiMenit);
            if ($now->greaterThanOrEqualTo($deadline)) {
                return true;
            }
        }

        return false;
    }

    public function finalizeExpired(): int
    {
        $count = 0;
        $now = now();

        Result::withoutGlobalScope(TenantScope::class)
            ->whereNull('waktu_selesai')
            ->with(['session' => fn ($q) => $q->withoutGlobalScope(TenantScope::class)->with('package')])
            ->chunkById(100, function ($results) use (&$count, $now): void {
                foreach ($results as $result) {
                    if (! $this->isExpired($result, $now)) {
                        continue;
                    }

                    try {
                        if ($this->finalizeResult($result)) {
                            $count++;
                        }
                    } catch (\Throwable $e) {
                        Log::warning('TryoutFinalizeService: gagal memfinalisasi percobaan kedaluwarsa.', [
                            'result_id' => $result->id,
                            'tenant_id' => $result->getAttribute('tenant_id'),
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        return $count;
    }

    public function finalizeResult(Result $result): bool
    {
        $rawTenantId = $result->getAttribute('tenant_id');
        $tenantId = $rawTenantId !== null ? (int) $rawTenantId : null;

        return (bool) TenantContext::run($tenantId, function () use ($result): bool {
            return (bool) $this->guard->run('tryout-submit', $result->id, function () use ($result): bool {
                $fresh = Result::withoutGlobalScope(TenantScope::class)
                    ->with(['session' => fn ($q) => $q->withoutGlobalScope(TenantScope::class)->with('package.subjects.questions', 'package.subjects.mataPelajaran')])
                    ->find($result->id);

                if (! $fresh || $fresh->getAttribute('waktu_selesai') !== null || ! $fresh->session || ! $fresh->session->package) {
                    return false;
                }

                if ((bool) config('simantap.exam_engine_tryout', false)) {
                    $this->bridge->selesaikan($fresh, (float) ($fresh->session->package->passing_grade ?? 60));

                    return true;
                }

                $subjects = $fresh->session->package->subjects;
                /** @var array<int, array{mata_pelajaran_id: int|null, nama_mapel: string, skor: float, maksimal: float, persentase: float, lulus: bool}> $detailNilaiMapel */
                $detailNilaiMapel = [];
                $totalScore = 0.0;
                $maxScore = 0.0;

                foreach ($subjects as $subject) {
                    $answers = StudentAnswer::where('tryout_session_id', $fresh->tryout_session_id)
                        ->where('siswa_id', $fresh->siswa_id)
                        ->where('attempt_number', $fresh->attempt_number)
                        ->where('tryout_subject_id', $subject->id)
                        ->get();

                    $subjectScore = (float) $answers->sum('poin_diperoleh');
                    $subjectMax = (float) $subject->questions->sum('poin');
                    $subjectPercentage = $subjectMax > 0 ? ($subjectScore / $subjectMax * 100) : 0.0;

                    $mapelModel = $subject->mataPelajaran;
                    $namaMapel = $mapelModel !== null
                        ? (string) ($mapelModel->getAttribute('nama') ?? 'Unknown')
                        : 'Unknown';

                    $detailNilaiMapel[] = [
                        'mata_pelajaran_id' => (int) $subject->mata_pelajaran_id,
                        'nama_mapel' => $namaMapel,
                        'skor' => $subjectScore,
                        'maksimal' => $subjectMax,
                        'persentase' => round($subjectPercentage, 2),
                        'lulus' => $subjectPercentage >= (float) ($subject->passing_grade_mapel ?? 0),
                    ];

                    $bobot = (float) ($subject->bobot ?: 1);
                    $totalScore += $subjectScore * $bobot;
                    $maxScore += $subjectMax * $bobot;
                }

                $persentase = $maxScore > 0 ? ($totalScore / $maxScore * 100) : 0.0;
                $lulus = $persentase >= (float) ($fresh->session->package->passing_grade ?? 60);

                $ranking = Result::where('tryout_session_id', $fresh->tryout_session_id)
                    ->whereNotNull('waktu_selesai')
                    ->where('nilai_total', '>', $totalScore)
                    ->count() + 1;

                $weakSubjects = array_values(array_filter(
                    $detailNilaiMapel,
                    static fn (array $item): bool => $item['persentase'] < 60
                ));
                usort($weakSubjects, static fn (array $a, array $b): int => $a['persentase'] <=> $b['persentase']);
                $weakSubjects = array_slice($weakSubjects, 0, 3);

                $waktuMulai = $fresh->getAttribute('waktu_mulai');
                $durasiDetik = $waktuMulai instanceof \DateTimeInterface
                    ? (int) abs(now()->diffInSeconds(Carbon::instance($waktuMulai)))
                    : 0;

                $fresh->update([
                    'nilai_total' => $totalScore,
                    'nilai_maksimal' => $maxScore,
                    'persentase' => $persentase,
                    'lulus' => $lulus,
                    'peringkat' => $ranking,
                    'detail_nilai_mapel' => $detailNilaiMapel,
                    'analisis_kelemahan' => $weakSubjects,
                    'waktu_selesai' => now(),
                    'durasi_total_detik' => $durasiDetik,
                ]);

                return true;
            });
        });
    }
}
