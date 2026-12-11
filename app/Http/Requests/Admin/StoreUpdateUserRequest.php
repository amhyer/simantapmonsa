<?php

namespace App\Http\Requests\Admin;

use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && in_array(auth()->user()->peran, ['admin', 'super_admin'], true);
    }

    public function rules(): array
    {
        $userId = $this->route('user')?->id;
        $isUpdate = $userId !== null;

        $usernameRule = Rule::unique('users', 'nama_pengguna')
            ->where(fn($q) => TenantContext::check()
                ? $q->where('tenant_id', TenantContext::id())
                : $q->whereNull('tenant_id'));

        if ($isUpdate) {
            $usernameRule->ignore($userId);
        }

        return [
            'nama_lengkap' => 'required|string|max:255',
            'nama_pengguna' => ['required', 'string', 'max:100', $usernameRule],
            'email' => 'nullable|email|max:255|unique:users,email' . ($isUpdate ? ',' . $userId : ''),
            'kata_sandi' => [$isUpdate ? 'nullable' : 'required', 'string', Password::defaults()],
            'peran' => 'required|in:admin,guru,siswa,ortu,kepsek,tendik,pengawas',
            'terhubung_dengan' => 'nullable|array',
            'terhubung_dengan.*' => 'integer|distinct',
            'kelas_mata_pelajaran' => 'nullable|string|max:255',
            'is_wali_kelas' => 'nullable|in:0,1',
            'aktif' => 'boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'nama_lengkap.required' => 'Nama lengkap wajib diisi.',
            'nama_pengguna.required' => 'Nama pengguna wajib diisi.',
            'nama_pengguna.unique' => 'Nama pengguna sudah dipakai akun lain.',
            'kata_sandi.required' => 'Kata sandi wajib diisi untuk akun baru.',
            'peran.in' => 'Peran yang dipilih tidak valid.',
        ];
    }
}
