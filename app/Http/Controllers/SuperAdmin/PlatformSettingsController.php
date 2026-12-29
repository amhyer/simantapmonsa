<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\AktivitasService;
use App\Services\Platform\PlatformSettingService;
use Illuminate\Http\Request;

class PlatformSettingsController extends Controller
{
    public function index()
    {
        $plain = PlatformSettingService::allPlain();
        $billing = PlatformSettingService::billingInfo();
        $defaults = PlatformSettingService::defaultRegistrationConfig();
        $banner = PlatformSettingService::maintenanceBanner();
        $hasSharedGeminiKey = PlatformSettingService::geminiSharedApiKey() !== '';

        return view('superadmin.settings.index', [
            'plain' => $plain,
            'billing' => $billing,
            'defaults' => $defaults,
            'banner' => $banner,
            'platformName' => $plain['platform_name'] ?? '',
            'supportEmail' => $plain['support_email'] ?? '',
            'graceDays' => PlatformSettingService::subscriptionGraceDays(),
            'hasSharedGeminiKey' => $hasSharedGeminiKey,
            'envGeminiConfigured' => trim((string) config('services.gemini.api_key', '')) !== '',
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'platform_name' => 'nullable|string|max:80',
            'maintenance_banner_active' => 'nullable|boolean',
            'maintenance_banner_level' => 'required|string|in:info,warning,critical',
            'maintenance_banner_message' => 'nullable|string|max:500',
            'billing_instansi' => 'required|string|max:200',
            'billing_npwp' => 'nullable|string|max:60',
            'billing_bank_nama' => 'required|string|max:120',
            'billing_bank_rekening' => 'required|string|max:80',
            'billing_bank_atas_nama' => 'required|string|max:150',
            'billing_kontak_wa' => 'nullable|string|max:50',
            'support_email' => 'nullable|email|max:150',
            'default_kuota_siswa' => 'required|integer|min:10|max:100000',
            'default_kuota_storage_mb' => 'required|integer|min:100|max:1048576',
            'default_kuota_ai_harian' => 'required|integer|min:10|max:50000',
            'default_trial_days' => 'required|integer|min:0|max:365',
            'subscription_grace_days' => 'nullable|integer|min:0|max:60',
            'gemini_shared_api_key' => 'nullable|string|max:255',
            'hapus_gemini_key' => 'nullable|boolean',
        ]);

        $pairs = [
            'maintenance_banner_active' => $request->boolean('maintenance_banner_active') ? '1' : '0',
            'maintenance_banner_level' => $validated['maintenance_banner_level'],
            'maintenance_banner_message' => trim((string) ($validated['maintenance_banner_message'] ?? '')),
            'billing_instansi' => $validated['billing_instansi'],
            'billing_npwp' => $validated['billing_npwp'] ?? '-',
            'billing_bank_nama' => $validated['billing_bank_nama'],
            'billing_bank_rekening' => $validated['billing_bank_rekening'],
            'billing_bank_atas_nama' => $validated['billing_bank_atas_nama'],
            'billing_kontak_wa' => $validated['billing_kontak_wa'] ?? '',
            'default_kuota_siswa' => (string) $validated['default_kuota_siswa'],
            'default_kuota_storage_mb' => (string) $validated['default_kuota_storage_mb'],
            'default_kuota_ai_harian' => (string) $validated['default_kuota_ai_harian'],
            'default_trial_days' => (string) $validated['default_trial_days'],
        ];

        if ($request->exists('platform_name')) {
            $pairs['platform_name'] = trim((string) ($validated['platform_name'] ?? ''));
        }
        if ($request->exists('support_email')) {
            $pairs['support_email'] = trim((string) ($validated['support_email'] ?? ''));
        }
        if ($request->filled('subscription_grace_days')) {
            $pairs['subscription_grace_days'] = (string) ((int) $validated['subscription_grace_days']);
        }

        PlatformSettingService::savePlainMany($pairs, auth()->id());

        if ($request->boolean('hapus_gemini_key')) {
            PlatformSettingService::saveEncrypted('gemini_shared_api_key', '', auth()->id());
        } elseif ($request->filled('gemini_shared_api_key')) {
            PlatformSettingService::saveEncrypted(
                'gemini_shared_api_key',
                (string) $validated['gemini_shared_api_key'],
                auth()->id()
            );
        }

        AktivitasService::auditPlatform(
            'Perbarui Pengaturan Global Platform',
            'Super Admin memperbarui konfigurasi banner sistem, rekening SPJ BOS, kuota default, atau kunci AI terpusat'
        );

        return back()->with('success', 'Pengaturan global platform berhasil disimpan dan langsung aktif.');
    }
}
