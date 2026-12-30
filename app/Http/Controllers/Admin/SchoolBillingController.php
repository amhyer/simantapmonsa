<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SekolahSettings;
use App\Models\TenantInvoice;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Platform\PlatformSettingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SchoolBillingController extends Controller
{
    private const HARGA_PER_BULAN = [
        'standar' => 150000,
        'pro' => 300000,
        'enterprise' => 600000,
    ];

    public function index()
    {
        $tenantId = TenantContext::id() ?? auth()->user()?->tenant_id;
        $tenant = $tenantId ? Tenant::find((int) $tenantId) : null;
        $sekolah = SekolahSettings::query()
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->first();

        $invoices = $tenant
            ? TenantInvoice::query()->where('tenant_id', $tenant->id)->latest()->paginate(12)
            : collect();

        $billingInfo = PlatformSettingService::billingInfo();

        return view('admin.billing.index', [
            'tenant' => $tenant,
            'sekolah' => $sekolah,
            'invoices' => $invoices,
            'billingInfo' => $billingInfo,
            'hargaPaket' => self::HARGA_PER_BULAN,
        ]);
    }

    public function requestInvoice(Request $request)
    {
        $tenantId = TenantContext::id() ?? auth()->user()?->tenant_id;
        $tenant = $tenantId ? Tenant::findOrFail((int) $tenantId) : abort(403, 'Sekolah belum terhubung ke profil tenant SaaS.');

        $validated = $request->validate([
            'paket' => 'required|string|in:standar,pro,enterprise',
            'durasi_bulan' => 'required|integer|in:1,6,12',
            'catatan_sekolah' => 'nullable|string|max:500',
        ]);

        $paket = $validated['paket'];
        $durasi = (int) $validated['durasi_bulan'];
        $tarifBulanan = self::HARGA_PER_BULAN[$paket] ?? 150000;
        $nominal = $tarifBulanan * $durasi;

        $invoice = new TenantInvoice([
            'nomor_invoice' => TenantInvoice::generateNomorInvoice($tenant->id),
            'judul' => 'Perpanjangan Layanan Aplikasi SIMANTAP Paket '.strtoupper($paket)." ({$durasi} Bulan)",
            'paket' => $paket,
            'durasi_bulan' => $durasi,
            'nominal' => $nominal,
            'tgl_terbit' => now()->toDateString(),
            'tgl_jatuh_tempo' => now()->addDays(14)->toDateString(),
            'catatan_sekolah' => $validated['catatan_sekolah'] ?? null,
        ]);
        $invoice->tenant_id = $tenant->id;
        $invoice->status = 'unpaid';
        $invoice->created_by = auth()->id();
        $invoice->save();

        return back()->with('success', "Invoice resmi {$invoice->nomor_invoice} berhasil diterbitkan. Silakan unduh PDF untuk pengajuan SPJ BOS atau unggah bukti transfer.");
    }

    public function uploadProof(Request $request, TenantInvoice $invoice)
    {
        $tenantId = TenantContext::id() ?? auth()->user()?->tenant_id;
        if ($tenantId === null || (int) $invoice->tenant_id !== (int) $tenantId) {
            abort(403);
        }

        if ($invoice->status === 'paid') {
            return back()->with('info', 'Tagihan ini sudah terverifikasi lunas.');
        }

        if ($invoice->status === 'cancelled') {
            return back()->with('error', 'Tagihan ini sudah dibatalkan dan tidak dapat diunggah bukti pembayarannya.');
        }

        $validated = $request->validate([
            'metode_bayar' => 'required|string|max:100',
            'pengirim_nama' => 'required|string|max:150',
            'bukti_bayar' => 'required|file|mimes:jpg,jpeg,png,pdf|max:4096',
            'catatan_sekolah' => 'nullable|string|max:500',
        ]);

        $oldPath = $invoice->bukti_bayar_path;
        $path = $request->file('bukti_bayar')->store("private/bukti-bayar-tenant/{$tenantId}", 'local');

        $invoice->fill([
            'tgl_bayar' => now(),
            'metode_bayar' => $validated['metode_bayar'],
            'pengirim_nama' => $validated['pengirim_nama'],
            'bukti_bayar_path' => $path,
            'catatan_sekolah' => $validated['catatan_sekolah'] ?? $invoice->catatan_sekolah,
        ]);
        $invoice->status = 'waiting_verification';
        $invoice->save();

        if (
            $oldPath
            && $oldPath !== $path
            && str_starts_with($oldPath, 'private/bukti-bayar-tenant/')
            && ! str_contains($oldPath, '..')
            && Storage::disk('local')->exists($oldPath)
        ) {
            Storage::disk('local')->delete($oldPath);
        }

        return back()->with('success', "Bukti pembayaran untuk {$invoice->nomor_invoice} berhasil dikirim dan sedang menunggu verifikasi Pengelola Platform.");
    }

    public function cetakPdf(Request $request, TenantInvoice $invoice)
    {
        $tenantId = TenantContext::id() ?? auth()->user()?->tenant_id;
        if ($tenantId === null || (int) $invoice->tenant_id !== (int) $tenantId) {
            abort(403);
        }

        $invoice->load('tenant');
        $sekolah = SekolahSettings::query()->where('tenant_id', $tenantId)->first();
        $billingInfo = PlatformSettingService::billingInfo();

        if ($request->boolean('print')) {
            return view('shared.invoices.spj-pdf', [
                'invoice' => $invoice,
                'tenant' => $invoice->tenant,
                'sekolah' => $sekolah,
                'billingInfo' => $billingInfo,
                'printMode' => true,
            ]);
        }

        $pdf = Pdf::loadView('shared.invoices.spj-pdf', [
            'invoice' => $invoice,
            'tenant' => $invoice->tenant,
            'sekolah' => $sekolah,
            'billingInfo' => $billingInfo,
            'printMode' => false,
        ])->setPaper('a4', 'portrait');

        $safeNo = preg_replace('/[^A-Za-z0-9\-]/', '-', $invoice->nomor_invoice);
        $prefix = $invoice->status === 'paid' ? 'Kuitansi-SPJ-BOS-' : 'Invoice-Tagihan-';

        return $pdf->download($prefix.$safeNo.'.pdf');
    }
}
