<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Dimensi;
use App\Models\Kebiasaan;
use App\Models\Kehadiran;
use App\Models\Nilai;
use App\Models\PengaturanGuru;
use App\Models\SekolahSettings;
use App\Services\GoogleSheetsService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class IntegrasiController extends Controller
{
    public function index()
    {
        $pengaturan = PengaturanGuru::where('guru_id', auth()->id())->first();
        $sistem = optional($pengaturan)->sistem ?? [];
        $terhubung = ! empty($sistem['google_sheet_url']);
        $terakhirSinkron = isset($sistem['terhubung_pada']) ? Carbon::parse($sistem['terhubung_pada']) : null;
        $spreadsheetName = $sistem['spreadsheet_name'] ?? null;
        $spreadsheetUrl = $sistem['google_sheet_url'] ?? null;
        // Extract spreadsheet ID from Google Sheets URL
        $spreadsheetId = null;
        if ($spreadsheetUrl && preg_match('#/d/([a-zA-Z0-9-_]+)#', $spreadsheetUrl, $matches)) {
            $spreadsheetId = $matches[1];
        }
        $sinkronNilai = $sistem['sinkron_nilai'] ?? true;
        $sinkronKehadiran = $sistem['sinkron_kehadiran'] ?? true;
        $sinkronKebiasaan = $sistem['sinkron_kebiasaan'] ?? false;
        $sinkronDimensi = $sistem['sinkron_dimensi'] ?? false;
        $riwayatSinkron = $sistem['riwayat_sinkron'] ?? [];

        return view('guru.integrasi.index', compact(
            'pengaturan', 'terhubung', 'terakhirSinkron', 'spreadsheetName',
            'spreadsheetId', 'spreadsheetUrl', 'sinkronNilai', 'sinkronKehadiran',
            'sinkronKebiasaan', 'sinkronDimensi', 'riwayatSinkron'
        ));
    }

    public function connect(Request $request)
    {
        $rawInput = trim((string) ($request->input('spreadsheet_url') ?? $request->input('google_sheet_url') ?? ''));
        $request->merge(['spreadsheet_url' => $rawInput]);

        $validated = $request->validate([
            'spreadsheet_url' => [
                'required',
                'string',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $str = trim((string) $value);
                    $isId = (bool) preg_match('/^[a-zA-Z0-9_-]{10,128}$/', $str);
                    $scheme = strtolower((string) parse_url($str, PHP_URL_SCHEME));
                    $isHttpUrl = filter_var($str, FILTER_VALIDATE_URL) !== false
                        && in_array($scheme, ['http', 'https'], true);

                    if (! $isId && ! $isHttpUrl) {
                        $fail('Masukkan URL Google Spreadsheet (https://...) atau Spreadsheet ID yang valid.');
                    }
                },
            ],
            'sheet_name' => 'nullable|string|max:100',
        ]);

        $normalizedUrl = preg_match('/^[a-zA-Z0-9_-]{10,128}$/', $validated['spreadsheet_url'])
            ? 'https://docs.google.com/spreadsheets/d/'.$validated['spreadsheet_url'].'/edit'
            : $validated['spreadsheet_url'];
        $sheetName = trim((string) ($validated['sheet_name'] ?? ''));

        $guruId = auth()->id();
        $pengaturan = PengaturanGuru::firstOrCreate(
            ['guru_id' => $guruId],
            ['nama_guru' => auth()->user()->nama_lengkap]
        );

        $sistem = $pengaturan->sistem ?? [];
        $sistem['google_sheet_url'] = $normalizedUrl;
        $sistem['spreadsheet_name'] = $sheetName !== '' ? $sheetName : 'Sheet1';
        $sistem['terhubung_pada'] = now()->toDateTimeString();

        $pengaturan->update([
            'sistem' => $sistem,
            'pembaruan' => now(),
        ]);

        return back()->with('success', 'Google Sheet berhasil terhubung.');
    }

    public function disconnect()
    {
        $guruId = auth()->id();
        $pengaturan = PengaturanGuru::where('guru_id', $guruId)->first();

        if ($pengaturan) {
            $sistem = $pengaturan->sistem ?? [];
            unset($sistem['google_sheet_url']);
            unset($sistem['spreadsheet_name']);
            unset($sistem['terhubung_pada']);

            $pengaturan->update([
                'sistem' => $sistem,
                'pembaruan' => now(),
            ]);
        }

        return back()->with('success', 'Google Sheet sudah diputuskan.');
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'sinkron_nilai' => 'nullable|boolean',
            'sinkron_kehadiran' => 'nullable|boolean',
            'sinkron_kebiasaan' => 'nullable|boolean',
            'sinkron_dimensi' => 'nullable|boolean',
        ]);

        $guruId = auth()->id();
        $pengaturan = PengaturanGuru::firstOrCreate(
            ['guru_id' => $guruId],
            ['nama_guru' => auth()->user()->nama_lengkap]
        );

        $sistem = $pengaturan->sistem ?? [];
        $sistem['sinkron_nilai'] = $request->boolean('sinkron_nilai');
        $sistem['sinkron_kehadiran'] = $request->boolean('sinkron_kehadiran');
        $sistem['sinkron_kebiasaan'] = $request->boolean('sinkron_kebiasaan');
        $sistem['sinkron_dimensi'] = $request->boolean('sinkron_dimensi');

        $pengaturan->update([
            'sistem' => $sistem,
            'pembaruan' => now(),
        ]);

        return back()->with('success', 'Pengaturan sinkronisasi berhasil disimpan.');
    }

    public function fullSync()
    {
        $settings = SekolahSettings::first();
        $googleSheet = $settings->pengaturan['google_sheet'] ?? null;

        if (! $googleSheet || empty($googleSheet['terhubung']) || empty($googleSheet['spreadsheet_id'])) {
            return back()->with('error', 'Google Sheets belum terhubung. Hubungkan melalui Admin > Sheet.');
        }

        $spreadsheetId = $googleSheet['spreadsheet_id'];
        $service = app(GoogleSheetsService::class);

        // Batasi ke data milik guru yang login: full sync tidak boleh
        // mengirim data guru lain ke spreadsheet pribadi.
        $guruId = auth()->id();

        try {
            $types = ['nilai', 'kehadiran', 'kebiasaan', 'dimensi'];
            $models = [
                'nilai' => Nilai::where('guru_id', $guruId)->with('siswa')->get(),
                'kehadiran' => Kehadiran::where('guru_id', $guruId)->with('siswa', 'guru')->get(),
                // Kebiasaan tidak punya kolom guru_id → filter lewat relasi siswa.
                'kebiasaan' => Kebiasaan::whereHas('siswa', fn ($q) => $q->where('guru_id', $guruId))
                    ->with('siswa')->get(),
                'dimensi' => Dimensi::where('guru_id', $guruId)->with('siswa')->get(),
            ];

            foreach ($types as $type) {
                $tabName = config("google.sheet_tabs.{$type}");
                $headers = config("google.headers.{$type}");
                $data = $models[$type];

                $service->getOrCreateTab($spreadsheetId, $tabName);
                $service->clearSheet($spreadsheetId, $tabName);
                $service->ensureHeaders($spreadsheetId, $tabName, $headers);

                $rows = $data->map(fn ($model) => $service->buildRow($type, $model))->toArray();

                if (! empty($rows)) {
                    $chunks = array_chunk($rows, 100);
                    foreach ($chunks as $chunk) {
                        $service->syncBatch($spreadsheetId, $tabName, $chunk);
                    }
                }
            }

            // Log sync history
            $pengaturan = PengaturanGuru::where('guru_id', auth()->id())->first();
            if ($pengaturan) {
                $sistem = $pengaturan->sistem ?? [];
                $riwayat = $sistem['riwayat_sinkron'] ?? [];
                $totalBaris = collect($models)->sum(fn ($koleksi) => $koleksi->count());
                array_unshift($riwayat, [
                    'waktu' => now()->toDateTimeString(),
                    'jenis' => 'Full Sync',
                    'tipe' => 'full_sync',
                    'status' => 'berhasil',
                    // $models adalah array koleksi → hitung via collect(), bukan $models->sum->count().
                    'jumlah_baris' => $totalBaris,
                    'jumlah' => $totalBaris,
                ]);
                $sistem['riwayat_sinkron'] = array_slice($riwayat, 0, 20);
                $pengaturan->update(['sistem' => $sistem, 'pembaruan' => now()]);
            }

            return back()->with('success', 'Full sync berhasil! Semua data telah terkirim ke Google Sheets.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal melakukan sync: '.$e->getMessage());
        }
    }
}
