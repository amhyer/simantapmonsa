<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\PlatformNotification;
use App\Models\TenantInvoice;
use App\Modules\Tenant\Models\Tenant;
use App\Services\AktivitasService;
use App\Services\Platform\PlatformSettingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PlatformBillingController extends Controller
{
    public function index(Request $request)
    {
        $status = (string) $request->input('status', '');
        $tenantId = $request->filled('tenant_id') ? (int) $request->input('tenant_id') : null;
        $q = trim((string) $request->input('q', ''));

        $query = TenantInvoice::query()->with('tenant')->latest();

        if ($status !== '' && in_array($status, ['unpaid', 'waiting_verification', 'paid', 'cancelled'], true)) {
            $query->where('status', $status);
        }
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }
        if ($q !== '') {
            $needle = '%'.mb_strtolower($q, 'UTF-8').'%';
            $query->where(function ($sub) use ($needle) {
                $sub->whereRaw('LOWER(nomor_invoice) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(judul) LIKE ?', [$needle])
                    ->orWhereHas('tenant', function ($tq) use ($needle) {
                        $tq->whereRaw('LOWER(nama_sekolah) LIKE ?', [$needle])
                            ->orWhereRaw('LOWER(npsn) LIKE ?', [$needle]);
                    });
            });
        }

        $invoices = $query->paginate(15)->withQueryString();
        $tenants = Tenant::query()->orderBy('nama_sekolah')->get(['id', 'uuid', 'nama_sekolah', 'npsn', 'paket', 'tgl_kedaluwarsa']);

        $summary = [
            'unpaid' => TenantInvoice::where('status', 'unpaid')->count(),
            'waiting' => TenantInvoice::where('status', 'waiting_verification')->count(),
            'paid' => TenantInvoice::where('status', 'paid')->count(),
            'total_revenue' => (int) TenantInvoice::where('status', 'paid')->sum('nominal'),
        ];

        $billingInfo = PlatformSettingService::billingInfo();

        return view('superadmin.billing.index', compact('invoices', 'tenants', 'summary', 'billingInfo'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'tenant_id' => 'required|integer|exists:tenants,id',
            'judul' => 'required|string|max:255',
            'paket' => 'required|string|in:standar,pro,enterprise',
            'durasi_bulan' => 'required|integer|min:1|max:36',
            'nominal' => 'required|integer|min:0|max:1000000000',
            'tgl_jatuh_tempo' => 'nullable|date',
            'catatan_superadmin' => 'nullable|string|max:1000',
            'kirim_notifikasi' => 'nullable|boolean',
        ]);

        $tenant = Tenant::findOrFail((int) $validated['tenant_id']);

        $invoice = new TenantInvoice([
            'nomor_invoice' => TenantInvoice::generateNomorInvoice($tenant->id),
            'judul' => $validated['judul'],
            'paket' => $validated['paket'],
            'durasi_bulan' => (int) $validated['durasi_bulan'],
            'nominal' => (int) $validated['nominal'],
            'tgl_terbit' => now()->toDateString(),
            'tgl_jatuh_tempo' => $validated['tgl_jatuh_tempo'] ?? now()->addDays(14)->toDateString(),
        ]);
        $invoice->tenant_id = $tenant->id;
        $invoice->status = 'unpaid';
        $invoice->catatan_superadmin = $validated['catatan_superadmin'] ?? null;
        $invoice->created_by = auth()->id();
        $invoice->save();

        if ($request->boolean('kirim_notifikasi', true)) {
            PlatformNotification::create([
                'tenant_id' => $tenant->id,
                'sender_id' => auth()->id(),
                'judul' => 'Tagihan Layanan Baru: '.$invoice->nomor_invoice,
                'pesan' => "Tagihan resmi '{$invoice->judul}' sebesar {$invoice->nominalFormatted()} telah diterbitkan. Anda dapat mengunduh dokumen Invoice SPJ BOS dan mengunggah bukti pembayaran melalui menu Tagihan & Langganan.",
                'tingkat' => 'info',
                'tautan_aksi' => route('admin.tagihan.index'),
                'label_aksi' => 'Lihat Tagihan & SPJ',
                'wajib_tindak_lanjut' => false,
                'aktif' => true,
            ]);
        }

        AktivitasService::auditPlatform(
            'Terbitkan Invoice Sekolah',
            "Menerbitkan invoice {$invoice->nomor_invoice} ({$invoice->nominalFormatted()}) untuk {$tenant->nama_sekolah}",
            $tenant->id
        );

        return back()->with('success', "Invoice {$invoice->nomor_invoice} untuk {$tenant->nama_sekolah} berhasil diterbitkan.");
    }

    public function verify(Request $request, TenantInvoice $invoice)
    {
        $validated = $request->validate([
            'keputusan' => 'required|string|in:approve,reject,cancel',
            'catatan_superadmin' => 'nullable|string|max:1000',
        ]);

        $tenant = $invoice->tenant;

        if ($validated['keputusan'] === 'approve') {
            $wasAlreadyPaid = $invoice->status === 'paid';
            $invoice->status = 'paid';
            $invoice->tgl_bayar = $invoice->tgl_bayar ?? now();
            $invoice->verified_by = auth()->id();
            $invoice->catatan_superadmin = $validated['catatan_superadmin'] ?: 'Pembayaran telah diverifikasi lunas oleh Pengelola Platform.';
            $invoice->save();

            if ($tenant && ! $wasAlreadyPaid) {
                $baseDate = ($tenant->tgl_kedaluwarsa && $tenant->tgl_kedaluwarsa->isFuture())
                    ? $tenant->tgl_kedaluwarsa->copy()
                    : now()->startOfDay();

                $newExpiry = $baseDate->addMonths((int) $invoice->durasi_bulan)->toDateString();
                $catatanBaru = trim(($tenant->catatan_langganan ? $tenant->catatan_langganan."\n" : '')."[LUNAS {$invoice->nomor_invoice}] +{$invoice->durasi_bulan} bln s.d. {$newExpiry}");

                $tenant->update([
                    'paket' => $invoice->paket,
                    'tgl_kedaluwarsa' => $newExpiry,
                    'aktif' => true,
                    'catatan_langganan' => mb_substr($catatanBaru, -950),
                ]);
            }

            AktivitasService::auditPlatform(
                'Verifikasi Lunas Tagihan Sekolah',
                "Menyetujui pelunasan {$invoice->nomor_invoice} dan memperpanjang langganan {$tenant?->nama_sekolah} (+{$invoice->durasi_bulan} bulan)",
                $invoice->tenant_id
            );

            return back()->with('success', "Pembayaran {$invoice->nomor_invoice} disetujui LUNAS dan masa aktif sekolah otomatis diperpanjang +{$invoice->durasi_bulan} bulan.");
        }

        if ($validated['keputusan'] === 'cancel') {
            $invoice->status = 'cancelled';
            $invoice->catatan_superadmin = $validated['catatan_superadmin'] ?: 'Dibatalkan oleh Super Admin.';
            $invoice->save();

            return back()->with('success', "Invoice {$invoice->nomor_invoice} telah dibatalkan.");
        }

        $invoice->status = 'unpaid';
        $invoice->catatan_superadmin = $validated['catatan_superadmin'] ?: 'Bukti pembayaran belum sesuai, silakan unggah ulang bukti transfer yang jelas.';
        $invoice->save();

        return back()->with('success', "Bukti bayar {$invoice->nomor_invoice} dikembalikan ke sekolah untuk diperbaiki.");
    }

    public function downloadProof(TenantInvoice $invoice)
    {
        if (! $invoice->bukti_bayar_path || ! Storage::disk('local')->exists($invoice->bukti_bayar_path)) {
            abort(404, 'Berkas bukti pembayaran tidak ditemukan.');
        }

        return Storage::disk('local')->response($invoice->bukti_bayar_path);
    }

    public function cetakPdf(Request $request, TenantInvoice $invoice)
    {
        $invoice->load('tenant');
        $billingInfo = PlatformSettingService::billingInfo();

        if ($request->boolean('print')) {
            return view('shared.invoices.spj-pdf', [
                'invoice' => $invoice,
                'tenant' => $invoice->tenant,
                'billingInfo' => $billingInfo,
                'printMode' => true,
            ]);
        }

        $pdf = Pdf::loadView('shared.invoices.spj-pdf', [
            'invoice' => $invoice,
            'tenant' => $invoice->tenant,
            'billingInfo' => $billingInfo,
            'printMode' => false,
        ])->setPaper('a4', 'portrait');

        $safeNo = preg_replace('/[^A-Za-z0-9\-]/', '-', $invoice->nomor_invoice);
        $prefix = $invoice->status === 'paid' ? 'Kuitansi-SPJ-BOS-' : 'Invoice-Tagihan-';

        return $pdf->download($prefix.$safeNo.'.pdf');
    }
}
