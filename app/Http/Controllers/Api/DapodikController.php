<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DapodikConfig;
use App\Modules\Tenant\Support\TenantMode;
use App\Services\Dapodik\DapodikClient;
use App\Services\Dapodik\DapodikSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class DapodikController extends Controller
{
    public function config(): JsonResponse
    {
        $config = DapodikConfig::getInstance();

        return response()->json([
            'success' => true,
            'data' => [
                'npsn' => $config->npsn,
                'host' => $config->host,
                'port' => $config->port,
                'protocol' => $config->protocol,
                'token' => $config->masked_token,
                'allow_insecure_in_production' => $config->allow_insecure_in_production,
                'archive_unlisted' => $config->archive_unlisted,
                'auto_sync_enabled' => $config->auto_sync_enabled,
                'auto_sync_interval_hours' => $config->auto_sync_interval_hours,
                'auto_sync_last_run_at' => $config->auto_sync_last_run_at,
                'auto_sync_run_status' => $config->auto_sync_run_status,
                'auto_sync_run_error' => $config->auto_sync_run_error,
                'last_sync_at' => $config->last_sync_at,
                'last_sync_by' => $config->last_sync_by,
                // Nilai cf_access adalah secret (CF Access client secret) —
                // jangan pernah dikembalikan mentah ke browser/log.
                'cf_access' => self::maskCfAccess($config->cf_access),
            ],
        ]);
    }

    /** @param  array<string, string>|null  $cfAccess */
    private static function maskCfAccess(?array $cfAccess): array
    {
        $masked = [];
        foreach ((array) ($cfAccess ?? []) as $key => $value) {
            $value = (string) $value;
            $masked[$key] = mb_strlen($value) <= 8
                ? '****'
                : mb_substr($value, 0, 4).'****'.mb_substr($value, -4);
        }

        return $masked;
    }

    public function saveConfig(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'npsn' => 'required|string|size:8',
            // Host harus hostname/IP polos tanpa skema, path, port, atau '@',
            // serta tidak menunjuk ke alamat metadata cloud / loopback multi-tenant.
            'host' => [
                'nullable',
                'string',
                'max:255',
                'regex:/^[A-Za-z0-9.-]+$/',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || trim((string) $value) === '') {
                        return;
                    }
                    $error = DapodikClient::validateHostSafety((string) $value, TenantMode::isMultiSchool());
                    if ($error !== null) {
                        $fail($error);
                    }
                },
            ],
            'port' => 'nullable|integer|min:1|max:65535',
            'protocol' => 'nullable|in:http,https',
            'token' => 'nullable|string',
            'allow_insecure_in_production' => 'nullable|boolean',
            'archive_unlisted' => 'nullable|boolean',
            'auto_sync_enabled' => 'nullable|boolean',
            'auto_sync_interval_hours' => 'nullable|integer|min:1|max:168',
            'cf_access' => [
                'nullable',
                'array',
                // Nama header CF Access divalidasi ketat: hanya token HTTP
                // valid dan tidak boleh menimpa header inti (Authorization,
                // Host, Content-*). Kunci array tidak ter-cover rule .*.
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_array($value)) {
                        return;
                    }
                    $clean = DapodikClient::sanitizeCfAccess($value);
                    if (count($clean) !== count($value)) {
                        $fail('Nama header CF Access tidak valid atau termasuk header terlarang (Authorization/Host/Content-*).');
                    }
                },
            ],
            'cf_access.*' => 'string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors()->all(),
            ], 422);
        }

        $config = DapodikConfig::getInstance();
        $data = $validator->validated();

        if (empty($data['token']) || $data['token'] === $config->masked_token) {
            unset($data['token']);
        }

        // Nilai cf_access yang dikirim balik dalam bentuk masked tidak boleh
        // menimpa secret asli — kembalikan nilai lama untuk kunci tersebut.
        if (! empty($data['cf_access']) && is_array($config->cf_access)) {
            foreach ($data['cf_access'] as $key => $value) {
                $old = (string) ($config->cf_access[$key] ?? '');
                $maskedOld = mb_strlen($old) <= 8 ? '****' : mb_substr($old, 0, 4).'****'.mb_substr($old, -4);
                if ($old !== '' && (string) $value === $maskedOld) {
                    $data['cf_access'][$key] = $old;
                }
            }
        }

        $config->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Konfigurasi Dapodik berhasil disimpan.',
            'data' => [
                'npsn' => $config->npsn,
                'host' => $config->host,
                'port' => $config->port,
                'protocol' => $config->protocol,
                'token' => $config->masked_token,
            ],
        ]);
    }

    public function testConnection(): JsonResponse
    {
        $config = DapodikConfig::getInstance();

        if (empty($config->npsn) || empty($config->token)) {
            return response()->json([
                'success' => false,
                'message' => 'Konfigurasi belum lengkap. NPSN dan token harus diisi.',
            ], 422);
        }

        try {
            $client = new DapodikClient(
                npsn: $config->npsn,
                token: $config->token,
                host: $config->host,
                port: (int) $config->port,
                protocol: $config->protocol,
                cfAccess: $config->cf_access ?? [],
            );

            $sekolah = $client->getSekolah();

            $namaSekolah = $sekolah[0]['nama'] ?? $sekolah[0]['nama_sekolah'] ?? 'Tidak diketahui';
            $npsn = $sekolah[0]['npsn'] ?? $config->npsn;

            return response()->json([
                'success' => true,
                'message' => 'Koneksi ke Dapodik berhasil.',
                'data' => [
                    'nama_sekolah' => $namaSekolah,
                    'npsn' => $npsn,
                ],
            ]);
        } catch (\Exception $e) {
            $msg = $e->getMessage();
            // Jika masih ada sisa pesan teknis lama, ganti dengan pesan ramah
            if (str_contains($msg, 'Non-JSON') || str_contains($msg, 'getSekolah') || str_contains($msg, 'after 3 attempts')) {
                $msg = 'Sekolah Anda tidak ditemukan. Data tidak ditemukan di Dapodik. Periksa NPSN, token, dan pastikan WebService Dapodik aktif.';
            }

            return response()->json([
                'success' => false,
                'message' => $msg,
            ], 502);
        }
    }

    public function preview(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors()->all(),
            ], 422);
        }

        $config = DapodikConfig::getInstance();

        if (empty($config->npsn) || empty($config->token)) {
            return response()->json([
                'success' => false,
                'message' => 'Konfigurasi belum lengkap. NPSN dan token harus diisi.',
            ], 422);
        }

        try {
            $service = new DapodikSyncService;
            $semesterId = $request->input('semester_id');
            $result = $service->preview($semesterId);

            return response()->json([
                'success' => true,
                'message' => 'Preview data dari Dapodik.',
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data dari Dapodik: '.$e->getMessage(),
            ], 502);
        }
    }

    public function pull(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'semester_id' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors()->all(),
            ], 422);
        }

        $config = DapodikConfig::getInstance();

        if (empty($config->npsn) || empty($config->token)) {
            return response()->json([
                'success' => false,
                'message' => 'Konfigurasi belum lengkap. NPSN dan token harus diisi.',
            ], 422);
        }

        try {
            $service = new DapodikSyncService;
            $semesterId = $request->input('semester_id');
            $result = $service->dryRun($semesterId);

            return response()->json([
                'success' => true,
                'message' => 'Pull data dari Dapodik (tanpa menyimpan ke database).',
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data dari Dapodik: '.$e->getMessage(),
            ], 502);
        }
    }

    public function semesters(): JsonResponse
    {
        $config = DapodikConfig::getInstance();

        if (empty($config->npsn) || empty($config->token)) {
            return response()->json([
                'success' => false,
                'message' => 'Konfigurasi belum lengkap. NPSN dan token harus diisi.',
            ], 422);
        }

        try {
            $client = new DapodikClient(
                npsn: $config->npsn,
                token: $config->token,
                host: $config->host,
                port: (int) $config->port,
                protocol: $config->protocol,
                cfAccess: $config->cf_access ?? [],
            );

            $semesters = $client->getSemestersWithCounts();

            return response()->json([
                'success' => true,
                'message' => 'Daftar semester dari Dapodik.',
                'data' => $semesters,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data semester dari Dapodik: '.$e->getMessage(),
            ], 502);
        }
    }

    public function sync(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'mode' => 'nullable|in:dry-run,commit',
            'semester_id' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors()->all(),
            ], 422);
        }

        $config = DapodikConfig::getInstance();

        if (empty($config->npsn) || empty($config->token)) {
            return response()->json([
                'success' => false,
                'message' => 'Konfigurasi belum lengkap. NPSN dan token harus diisi.',
            ], 422);
        }

        $mode = $request->input('mode', 'dry-run');
        $semesterId = $request->input('semester_id');

        try {
            $service = new DapodikSyncService;

            if ($mode === 'commit') {
                $result = $service->commit($semesterId);

                $config->update([
                    'last_sync_at' => now(),
                    'last_sync_by' => $request->user()->nama_lengkap ?? 'System',
                ]);

                $message = 'Sinkronisasi data ke database berhasil.';
                if (! empty($result['semester_activated']['activated']) && ! empty($result['semester_activated']['message'])) {
                    $message .= ' '.$result['semester_activated']['message'];
                }

                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'data' => $result,
                ]);
            } else {
                $result = $service->dryRun($semesterId);

                return response()->json([
                    'success' => true,
                    'message' => 'Dry-run sinkronisasi (tanpa menyimpan ke database).',
                    'data' => $result,
                ]);
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal melakukan sinkronisasi: '.$e->getMessage(),
            ], 502);
        }
    }

    public function ping(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'SIMANTAP API siap menerima data.',
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
