<?php

namespace App\Http\Requests\SuperAdmin;

use App\Http\Controllers\Auth\RegisterSekolahController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->peran === 'super_admin';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'subdomain' => strtolower(trim((string) $this->input('subdomain', ''))),
            'admin_email' => $this->filled('admin_email')
                ? strtolower(trim((string) $this->input('admin_email')))
                : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'npsn' => 'required|string|max:16|unique:tenants,npsn',
            'nama_sekolah' => 'required|string|max:255',
            // Identitas tambahan yang diisi otomatis dari pencarian NPSN
            // (hidden field pada form). Tanpa rule di sini nilai-nilai ini
            // tidak pernah masuk `$validated` dan selalu jatuh ke default.
            'jenjang' => 'nullable|string|in:SD,MI,SMP,MTs,SMA,MA,SMK,SLB',
            'kepala_sekolah' => 'nullable|string|max:255',
            'alamat' => 'nullable|string|max:500',
            'kota' => 'nullable|string|max:100',
            'telepon' => 'nullable|string|max:20',
            'wilayah' => 'nullable|string|max:100',
            'subdomain' => [
                'required',
                'string',
                'min:3',
                'max:64',
                'regex:/^[a-z0-9](?:[a-z0-9\-]{1,62}[a-z0-9])?$/',
                Rule::notIn(RegisterSekolahController::RESERVED_SUBDOMAINS),
                'unique:tenants,subdomain',
            ],
            'domain_kustom' => 'nullable|string|max:191|unique:tenants,domain_kustom',
            'paket' => 'nullable|string|in:standar,pro,enterprise',
            'kuota_siswa' => 'nullable|integer|min:10|max:100000',
            'kuota_storage_mb' => 'nullable|integer|min:100|max:1048576',
            'tgl_kedaluwarsa' => 'nullable|date',
            'catatan_langganan' => 'nullable|string|max:1000',
            'admin_nama' => 'required|string|max:255',
            'admin_user' => ['required', 'string', 'max:64', Rule::unique('users', 'nama_pengguna')->whereNull('tenant_id')],
            'admin_email' => 'nullable|email|max:255|unique:users,email',
            'admin_password' => ['required', 'string', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'npsn.unique' => 'NPSN ini sudah terdaftar.',
            'subdomain.unique' => 'Subdomain ini sudah digunakan.',
            'domain_kustom.unique' => 'Domain kustom ini sudah terdaftar pada sekolah lain.',
            'admin_user.unique' => 'Nama pengguna admin sudah dipakai.',
        ];
    }
}
