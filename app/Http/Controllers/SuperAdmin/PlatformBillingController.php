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
use Illuminate\Support\Facades\DB;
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

        /** @var array{flash: string, message: string, audit: bool, tenant_name: ?string, invoice_no: string, durasi: int, tenant_id: int} $outcome */
        $outcome = DB::transaction(function () use ($invoice, $validated): array {
            $lockedInvoice = TenantInvoice::query()
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            $tenant = Tenant::query()
                ->whereKey($lockedInvoice->tenant_id)
                ->lockForUpdate()
                ->first();

            if ($validated['keputusan'] === 'approve') {
                if ($lockedInvoice->status === 'cancelled') {
                    return [
                        'flash' => 'error',
                        'message' => "Invoice {$lockedInvoice->nomor_invoice} sudah dibatalkan dan tidak dapat disetujui.",
                        'audit' => false,
                        'tenant_name' => $tenant?->nama_sekolah,
                        'invoice_no' => $lockedInvoice->nomor_invoice,
                        'durasi' => (int) $lockedInvoice->durasi_bulan,
                        'tenant_id' => (int) $lockedInvoice->tenant_id,
                    ];
                }

                if ($lockedInvoice->status === 'paid') {
                    return [
                        'flash' => 'info',
                        'message' => "Pembayaran {$lockedInvoice->nomor_invoice} sudah terverifikasi LUNAS sebelumnya.",
                        'audit' => false,
                        'tenant_name' => $tenant?->nama_sekolah,
                        'invoice_no' => $lockedInvoice->nomor_invoice,
                        'durasi' => (int) $lockedInvoice->durasi_bulan,
                        'tenant_id' => (int) $lockedInvoice->tenant_id,
                    ];
                }

                $lockedInvoice->status = 'paid';
                $lockedInvoice->tgl_bayar = $lockedInvoice->tgl_bayar ?? now();
                $lockedInvoice->verified_by = auth()->id();
                $lockedInvoice->catatan_superadmin = ($validated['catatan_superadmin'] ?? null) ?: 'Pembayaran telah diverifikasi lunas oleh Pengelola Platform.';
                $lockedInvoice->save();

                if ($tenant) {
                    $baseDate = ($tenant->tgl_kedaluwarsa && $tenant->tgl_kedaluwarsa->isFuture())
                        ? $tenant->tgl_kedaluwarsa->copy()
                        : now()->startOfDay();

                    $newExpiry = $baseDate->addMonths((int) $lockedInvoice->durasi_bulan)->toDateString();
                    $catatanBaru = trim(($tenant->catatan_langganan ? $tenant->catatan_langganan."\n" : '')."[LUNAS {$lockedInvoice->nomor_invoice}] +{$lockedInvoice->durasi_bulan} bln s.d. {$newExpiry}");

                    $tenant->update([
                        'paket' => $lockedInvoice->paket,
                        'tgl_kedaluwarsa' => $newExpiry,
                        'aktif' => true,
                        'catatan_langganan' => mb_substr($catatanBaru, -950),
                    ]);
                }

                return [
                    'flash' => 'success',
                    'message' => "Pembayaran {$lockedInvoice->nomor_invoice} disetujui LUNAS dan masa aktif sekolah otomatis diperpanjang +{$lockedInvoice->durasi_bulan} bulan.",
                    'audit' => true,
                    'tenant_name' => $tenant?->nama_sekolah,
                    'invoice_no' => $lockedInvoice->nomor_invoice,
                    'durasi' => (int) $lockedInvoice->durasi_bulan,
                    'tenant_id' => (int) $lockedInvoice->tenant_id,
                ];
            }

            if ($lockedInvoice->status === 'paid') {
                return [
                    'flash' => 'error',
                    'message' => "Invoice {$lockedInvoice->nomor_invoice} yang sudah LUNAS tidak dapat diubah statusnya.",
                    'audit' => false,
                    'tenant_name' => $tenant?->nama_sekolah,
                    'invoice_no' => $lockedInvoice->nomor_invoice,
                    'durasi' => (int) $lockedInvoice->durasi_bulan,
                    'tenant_id' => (int) $lockedInvoice->tenant_id,
                ];
            }

            if ($validated['keputusan'] === 'cancel') {
                $lockedInvoice->status = 'cancelled';
                $lockedInvoice->catatan_superadmin = ($validated['catatan_superadmin'] ?? null) ?: 'Dibatalkan oleh Super Admin.';
                $lockedInvoice->save();

                return [
                    'flash' => 'success',
                    'message' => "Invoice {$lockedInvoice->nomor_invoice} telah dibatalkan.",
                    'audit' => false,
                    'tenant_name' => $tenant?->nama_sekolah,
                    'invoice_no' => $lockedInvoice->nomor_invoice,
                    'durasi' => (int) $lockedInvoice->durasi_bulan,
                    'tenant_id' => (int) $lockedInvoice->tenant_id,
                ];
            }

            if ($lockedInvoice->status === 'cancelled') {
                return [
                    'flash' => 'error',
                    'message' => "Invoice {$lockedInvoice->nomor_invoice} sudah dibatalkan.",
                    'audit' => false,
                    'tenant_name' => $tenant?->nama_sekolah,
                    'invoice_no' => $lockedInvoice->nomor_invoice,
                    'durasi' => (int) $lockedInvoice->durasi_bulan,
                    'tenant_id' => (int) $lockedInvoice->tenant_id,
                ];
            }

            $lockedInvoice->status = 'unpaid';
            $lockedInvoice->catatan_superadmin = ($validated['catatan_superadmin'] ?? null) ?: 'Bukti pembayaran belum sesuai, silakan unggah ulang bukti transfer yang jelas.';
            $lockedInvoice->save();

            return [
                'flash' => 'success',
                'message' => "Bukti bayar {$lockedInvoice->nomor_invoice} dikembalikan ke sekolah untuk diperbaiki.",
                'audit' => false,
                'tenant_name' => $tenant?->nama_sekolah,
                'invoice_no' => $lockedInvoice->nomor_invoice,
                'durasi' => (int) $lockedInvoice->durasi_bulan,
                'tenant_id' => (int) $lockedInvoice->tenant_id,
            ];
        });

        if ($outcome['audit']) {
            AktivitasService::auditPlatform(
                'Verifikasi Lunas Tagihan Sekolah',
                "Menyetujui pelunasan {$outcome['invoice_no']} dan memperpanjang langganan {$outcome['tenant_name']} (+{$outcome['durasi']} bulan)",
                $outcome['tenant_id']
            );
        }

        return back()->with($outcome['flash'], $outcome['message']);
    }

    public function downloadProof(TenantInvoice $invoice)
    {
        $path = $invoice->bukti_bayar_path;
        if (
            ! $path
            || ! str_starts_with($path, 'private/bukti-bayar-tenant/')
            || str_contains($path, '..')
            || ! Storage::disk('local')->exists($path)
        ) {
            abort(404, 'Berkas bukti pembayaran tidak ditemukan.');
        }

        return Storage::disk('local')->download($path, basename($path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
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
