<?php

namespace App\Http\Requests\Admin;

use App\Services\Admin\UserAccountService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'peran' => ['nullable', Rule::in(['all', 'admin', 'tanpa-akun', ...array_keys(UserAccountService::ROLE_LABELS)])],
            'q' => ['nullable', 'string', 'max:150'],
            'kelas' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', Rule::in([10, 20, 50, 100])],
        ];
    }
}
