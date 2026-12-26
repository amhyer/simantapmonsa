<?php

namespace App\Http\Controllers\Cbt;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cbt\StoreCbtQuestionRequest;
use App\Models\CbtQuestion;
use App\Models\CbtQuestionBank;
use App\Services\Cbt\CbtQuestionService;

class CbtQuestionController extends Controller
{
    public function __construct(
        private readonly CbtQuestionService $questions,
    ) {}

    public function store(StoreCbtQuestionRequest $request, CbtQuestionBank $bank)
    {
        $this->authorize('update', $bank);
        $this->questions->create($bank, $request->validated());

        return redirect()->route('cbt.question-banks.show', $bank)->with('success', 'Soal ditambahkan.');
    }

    public function update(StoreCbtQuestionRequest $request, CbtQuestion $question)
    {
        $this->authorize('update', $question);
        $bank = $question->bank;
        $this->questions->update($question, $request->validated());

        return redirect()->route('cbt.question-banks.show', $bank)->with('success', 'Soal diperbarui.');
    }

    public function destroy(CbtQuestion $question)
    {
        $this->authorize('delete', $question);
        $bank = $this->questions->delete($question);

        return redirect()->route('cbt.question-banks.show', $bank)->with('success', 'Soal dihapus.');
    }
}
