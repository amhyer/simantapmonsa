<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SekolahSettings;
use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SheetController extends Controller
{
    public function index()
    {
        $sekolahSettings = SekolahSettings::first();
        $pengaturan = $sekolahSettings?->pengaturan ?? [];
        $sheet = $pengaturan['google_sheet'] ?? [
            'terhubung' => false,
            'spreadsheet_id' => null,
            'spreadsheet_url' => null,
        ];

        return view('admin.sheet.index', compact('sheet', 'sekolahSettings'));
    }

    public function connect(Request $request)
    {
        $validated = $request->validate([
            'spreadsheet_id' => 'required|string|max:255',
            'spreadsheet_url' => 'required|url|max:500',
        ]);

        $normalizedId = $this->normalizeSpreadsheetId((string) $validated['spreadsheet_id']);
        if ($normalizedId === '') {
            throw ValidationException::withMessages([
                'spreadsheet_id' => 'ID spreadsheet tidak dapat digunakan.',
            ]);
        }

        $currentTenantId = TenantContext::id() ?? auth()->user()?->tenant_id;

        // Sengaja memakai withoutGlobalScopes() untuk mencegah dua tenant berbeda
        // menghubungkan spreadsheet_id Google Sheets yang sama (service account bersama).
        // Query memakai sintaks JSON bawaan Laravel agar kompatibel di SQLite dan PostgreSQL.
        // Keterbatasan: tanpa unique constraint tabel khusus, race condition saat dua tenant
        // menyimpan serentak tetap mungkin terjadi secara teoretis.
        $usedByOtherTenant = SekolahSettings::withoutGlobalScopes()
            ->where('pengaturan->google_sheet->spreadsheet_id', $normalizedId)
            ->when(
                $currentTenantId !== null,
                fn ($q) => $q->where(fn ($sub) => $sub->whereNull('tenant_id')->orWhere('tenant_id', '!=', (int) $currentTenantId)),
                fn ($q) => $q->whereNotNull('tenant_id'),
            )
            ->exists();

        if ($usedByOtherTenant) {
            throw ValidationException::withMessages([
                'spreadsheet_id' => 'ID spreadsheet tidak dapat digunakan.',
            ]);
        }

        $sekolahSettings = SekolahSettings::firstOrCreate(
            [],
            ['nama_sekolah' => config('app.name', 'SIMANTAP'), 'pengaturan' => []]
        );

        $currentSettings = is_array($sekolahSettings->pengaturan) ? $sekolahSettings->pengaturan : [];
        $currentSettings['google_sheet'] = [
            'terhubung' => true,
            'spreadsheet_id' => $normalizedId,
            'spreadsheet_url' => $validated['spreadsheet_url'],
        ];
        $sekolahSettings->update(['pengaturan' => $currentSettings]);

        return redirect()->route('admin.sheet.index')
            ->with('success', 'Google Sheet berhasil terhubung.');
    }

    /**
     * Normalisasi spreadsheet_id (trim; jika berupa URL penuh Google Sheets, ekstrak segmen ID).
     * Huruf besar/kecil dipertahankan karena ID Google Sheets bersifat case-sensitive.
     */
    private function normalizeSpreadsheetId(string $raw): string
    {
        $trimmed = trim($raw);
        if (preg_match('/\/spreadsheets\/d\/([a-zA-Z0-9-_]+)/', $trimmed, $matches) === 1) {
            return $matches[1];
        }

        return $trimmed;
    }

    public function disconnect()
    {
        $sekolahSettings = SekolahSettings::first();

        if ($sekolahSettings) {
            $currentSettings = $sekolahSettings->pengaturan ?? [];
            $currentSettings['google_sheet'] = [
                'terhubung' => false,
                'spreadsheet_id' => null,
                'spreadsheet_url' => null,
            ];
            $sekolahSettings->update(['pengaturan' => $currentSettings]);
        }

        return redirect()->route('admin.sheet.index')
            ->with('success', 'Google Sheet berhasil diputuskan.');
    }
}
