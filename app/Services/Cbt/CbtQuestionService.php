<?php

namespace App\Services\Cbt;

use App\Models\CbtQuestion;
use App\Models\CbtQuestionBank;
use App\Services\Exam\LegacyExamMapper;
use Illuminate\Support\Facades\DB;

/**
 * Layanan terpusat untuk mutasi butir soal CBT (dipakai guru & admin).
 */
class CbtQuestionService
{
    public const MAX_QUESTIONS_PER_BANK = 200;

    /**
     * Tambah butir soal baru ke bank soal dengan penguncian baris & sinkron engine.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(CbtQuestionBank $bank, array $data): CbtQuestion
    {
        $question = DB::transaction(function () use ($bank, $data): CbtQuestion {
            $locked = CbtQuestionBank::whereKey($bank->id)->lockForUpdate()->firstOrFail();
            abort_if(
                $locked->questions()->count() >= self::MAX_QUESTIONS_PER_BANK,
                422,
                'Maksimal 200 soal per bank.'
            );

            return $locked->questions()->create($data);
        }, 3);

        $this->sinkronEngine($bank->fresh() ?? $bank);

        return $question;
    }

    /**
     * Perbarui butir soal CBT dengan penguncian bank soal & sinkron engine.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(CbtQuestion $question, array $data): CbtQuestion
    {
        $bank = $question->bank;

        DB::transaction(function () use ($bank, $question, $data): void {
            CbtQuestionBank::whereKey($bank->id)->lockForUpdate()->firstOrFail();
            $question->update($data);
        }, 3);

        $this->sinkronEngine($bank->fresh() ?? $bank);

        return $question;
    }

    /**
     * Hapus butir soal CBT dan bersihkan pemetaan di engine terpadu.
     */
    public function delete(CbtQuestion $question): CbtQuestionBank
    {
        $bank = $question->bank;
        $questionId = $question->id;

        DB::transaction(function () use ($bank, $question): void {
            CbtQuestionBank::whereKey($bank->id)->lockForUpdate()->firstOrFail();
            $question->delete();
        }, 3);

        if (config('simantap.exam_engine_cbt', true)) {
            app(LegacyExamMapper::class)->lupakanSoalCbt($questionId);
        }

        return $bank;
    }

    private function sinkronEngine(CbtQuestionBank $bank): void
    {
        if (config('simantap.exam_engine_cbt', true)) {
            app(LegacyExamMapper::class)->bankCbt($bank);
        }
    }
}
