<?php

namespace App\Services\Tryout;

use App\Models\Tryout\Result;
use App\Models\Tryout\Session;
use App\Models\Tryout\StudentAnswer;
use Illuminate\Support\Collection;

class TryoutItemAnalysisService
{
    /**
     * Hitung analisis butir soal (tingkat kesukaran, daya pembeda, dan distribusi opsi)
     * untuk peserta yang telah menyelesaikan sesi tryout.
     *
     * @return array{
     *     summary: array{
     *         total_participants: int,
     *         total_questions: int,
     *         mudah_count: int,
     *         sedang_count: int,
     *         sukar_count: int,
     *         perlu_revisi_count: int
     *     },
     *     subjects: array<int, array<string, mixed>>
     * }
     */
    public function analyzeSession(Session $session): array
    {
        $session->loadMissing([
            'package.subjects.mataPelajaran',
            'package.subjects.questions.options',
        ]);

        /** @var Collection<int, Result> $completedResults */
        $completedResults = Result::query()
            ->where('tryout_session_id', $session->id)
            ->whereNotNull('waktu_selesai')
            ->orderByDesc('nilai_total')
            ->get(['id', 'siswa_id', 'attempt_number', 'nilai_total']);

        $totalParticipants = $completedResults->count();

        $upperGroupKeys = [];
        $lowerGroupKeys = [];
        if ($totalParticipants >= 4) {
            $groupSize = max(1, (int) round($totalParticipants * 0.27));
            foreach ($completedResults->take($groupSize) as $res) {
                $upperGroupKeys[$this->participantKey($res->siswa_id, $res->attempt_number)] = true;
            }
            foreach ($completedResults->slice(-$groupSize) as $res) {
                $lowerGroupKeys[$this->participantKey($res->siswa_id, $res->attempt_number)] = true;
            }
        }

        $completedKeys = [];
        foreach ($completedResults as $res) {
            $completedKeys[$this->participantKey($res->siswa_id, $res->attempt_number)] = true;
        }

        /** @var Collection<int, Collection<int, StudentAnswer>> $answersByQuestion */
        $answersByQuestion = collect();
        if ($totalParticipants > 0) {
            $answersByQuestion = StudentAnswer::query()
                ->where('tryout_session_id', $session->id)
                ->whereIn('siswa_id', $completedResults->pluck('siswa_id')->unique()->values())
                ->get(['question_id', 'siswa_id', 'attempt_number', 'jawaban', 'adalah_benar'])
                ->filter(fn (StudentAnswer $ans): bool => isset($completedKeys[$this->participantKey($ans->siswa_id, $ans->attempt_number)]))
                ->groupBy('question_id');
        }

        $summary = [
            'total_participants' => $totalParticipants,
            'total_questions' => 0,
            'mudah_count' => 0,
            'sedang_count' => 0,
            'sukar_count' => 0,
            'perlu_revisi_count' => 0,
        ];

        $subjectsData = [];
        foreach ($session->package?->subjects ?? [] as $subject) {
            $questionsData = [];
            foreach ($subject->questions as $question) {
                $summary['total_questions']++;

                /** @var Collection<int, StudentAnswer> $qAnswers */
                $qAnswers = $answersByQuestion->get($question->id, collect());
                $answeredCount = $qAnswers->count();
                $correctCount = $qAnswers->where('adalah_benar', true)->count();

                $difficulty = $totalParticipants > 0
                    ? round($correctCount / $totalParticipants, 2)
                    : null;

                $difficultyLabel = $this->classifyDifficulty($difficulty);
                if ($difficultyLabel === 'Mudah') {
                    $summary['mudah_count']++;
                } elseif ($difficultyLabel === 'Sedang') {
                    $summary['sedang_count']++;
                } elseif ($difficultyLabel === 'Sukar') {
                    $summary['sukar_count']++;
                }

                $discrimination = null;
                if ($totalParticipants >= 4 && count($upperGroupKeys) > 0 && count($lowerGroupKeys) > 0) {
                    $upperCorrect = $qAnswers->filter(
                        fn (StudentAnswer $ans): bool => $ans->adalah_benar && isset($upperGroupKeys[$this->participantKey($ans->siswa_id, $ans->attempt_number)])
                    )->count();
                    $lowerCorrect = $qAnswers->filter(
                        fn (StudentAnswer $ans): bool => $ans->adalah_benar && isset($lowerGroupKeys[$this->participantKey($ans->siswa_id, $ans->attempt_number)])
                    )->count();

                    $discrimination = round(
                        ($upperCorrect / count($upperGroupKeys)) - ($lowerCorrect / count($lowerGroupKeys)),
                        2
                    );
                }

                $discriminationLabel = $this->classifyDiscrimination($discrimination);
                if ($discriminationLabel === 'Perlu Revisi') {
                    $summary['perlu_revisi_count']++;
                }

                $distribution = [];
                foreach ($question->options as $opt) {
                    $distribution[(string) $opt->huruf] = 0;
                }
                foreach ($qAnswers as $ans) {
                    $val = trim((string) ($ans->jawaban ?? ''));
                    if ($val !== '') {
                        $distribution[$val] = ($distribution[$val] ?? 0) + 1;
                    }
                }

                $questionsData[] = [
                    'id' => $question->id,
                    'urutan' => $question->urutan,
                    'tipe_soal' => $question->tipe_soal,
                    'pertanyaan' => $question->pertanyaan,
                    'answered_count' => $answeredCount,
                    'correct_count' => $correctCount,
                    'difficulty_index' => $difficulty,
                    'difficulty_label' => $difficultyLabel,
                    'discrimination_index' => $discrimination,
                    'discrimination_label' => $discriminationLabel,
                    'option_distribution' => $distribution,
                ];
            }

            $subjectsData[] = [
                'id' => $subject->id,
                'nama_mapel' => $subject->mataPelajaran?->nama ?? ('Mapel '.$subject->id),
                'questions' => $questionsData,
            ];
        }

        return [
            'summary' => $summary,
            'subjects' => $subjectsData,
        ];
    }

    private function participantKey(int $siswaId, ?int $attemptNumber): string
    {
        return $siswaId.':'.($attemptNumber ?? 1);
    }

    private function classifyDifficulty(?float $p): string
    {
        if ($p === null) {
            return 'Belum Ada Data';
        }
        if ($p > 0.70) {
            return 'Mudah';
        }
        if ($p >= 0.30) {
            return 'Sedang';
        }

        return 'Sukar';
    }

    private function classifyDiscrimination(?float $d): string
    {
        if ($d === null) {
            return 'Sampel < 4';
        }
        if ($d >= 0.40) {
            return 'Sangat Baik';
        }
        if ($d >= 0.30) {
            return 'Baik';
        }
        if ($d >= 0.20) {
            return 'Cukup';
        }

        return 'Perlu Revisi';
    }
}
