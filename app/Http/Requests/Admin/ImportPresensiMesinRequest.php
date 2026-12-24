<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ImportPresensiMesinRequest extends FormRequest
{
    private const EKSTENSI_DIIZINKAN = ['xls', 'xlsx', 'csv', 'txt'];

    /**
     * Daftar MIME server-side (hasil inspeksi finfo) yang diizinkan per ekstensi.
     *
     * @var array<string, list<string>>
     */
    private const MIME_PER_EKSTENSI = [
        'xlsx' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/x-zip-compressed',
        ],
        'xls' => [
            'application/vnd.ms-excel',
            'application/msexcel',
            'application/x-msexcel',
            'application/x-ms-excel',
            'application/x-excel',
            'application/x-dos_ms_excel',
            'application/xls',
            'application/x-xls',
            'application/cdfv2',
            'application/x-ole-storage',
        ],
        'csv' => [
            'text/plain',
            'text/csv',
            'application/csv',
            'text/x-csv',
            'text/tab-separated-values',
            'application/vnd.ms-excel',
        ],
        'txt' => [
            'text/plain',
            'text/csv',
            'text/tab-separated-values',
        ],
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:10240',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        $fail('File unggahan tidak valid.');

                        return;
                    }

                    $ext = strtolower((string) $value->getClientOriginalExtension());
                    if (! in_array($ext, self::EKSTENSI_DIIZINKAN, true)) {
                        $fail('Format file harus XLS, XLSX, CSV, atau TXT.');

                        return;
                    }

                    $realPath = $value->getRealPath();
                    if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
                        $fail('Isi file unggahan tidak dapat diverifikasi.');

                        return;
                    }

                    $finfo = new \finfo(FILEINFO_MIME_TYPE);
                    $detectedMime = strtolower((string) $finfo->file($realPath));
                    $allowedMimes = self::MIME_PER_EKSTENSI[$ext] ?? [];

                    if ($detectedMime === '' || ! in_array($detectedMime, $allowedMimes, true)) {
                        $fail('Tipe konten file (MIME) tidak sesuai dengan format XLS, XLSX, CSV, atau TXT yang diizinkan.');
                    }
                },
            ],
        ];
    }
}
