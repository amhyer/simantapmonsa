<?php

namespace App\Http\Requests\Tryout;

use App\Models\Tryout\Subject;
use App\Models\Tryout\TryoutQuestion;
use App\Rules\ExistsInTenant;
use Illuminate\Foundation\Http\FormRequest;

class StoreTryoutAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $result = $this->route('result');

        return $result !== null && (bool) $this->user()?->can('answer', $result);
    }

    public function rules(): array
    {
        return [
            'subject_id' => ['required', ExistsInTenant::viaRelation(Subject::class, 'package')],
            'question_id' => ['required', ExistsInTenant::viaRelation(TryoutQuestion::class, 'subject.package')],
            'jawaban' => ['required', 'string'],
        ];
    }
}
