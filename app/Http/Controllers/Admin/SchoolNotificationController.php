<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformNotification;
use App\Models\PlatformNotificationReceipt;
use App\Models\SchoolSupportTicket;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\Navigation\RoleTaskSummaryService;
use App\Support\SchemaTableCache;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class SchoolNotificationController extends Controller
{
    private function currentTenantId(): ?int
    {
        return TenantContext::check()
            ? (int) TenantContext::id()
            : (auth()->user()?->tenant_id !== null ? (int) auth()->user()->tenant_id : null);
    }

    public function index(): View
    {
        $tenantId = $this->currentTenantId();

        $notifications = PlatformNotification::query()
            ->forSchool($tenantId)
            ->with([
                'sender:id,nama_lengkap',
                'receipts' => fn ($q) => $q->where('tenant_id', $tenantId)->with('reader:id,nama_lengkap'),
            ])
            ->latest()
            ->paginate(15);

        $tickets = SchemaTableCache::has('school_support_tickets')
            ? SchoolSupportTicket::query()
                ->where('tenant_id', $tenantId)
                ->with(['sender:id,nama_lengkap', 'replier:id,nama_lengkap'])
                ->latest()
                ->limit(15)
                ->get()
            : collect();

        return view('admin.pemberitahuan.index', compact('notifications', 'tenantId', 'tickets'));
    }

    public function storeTicket(Request $request): RedirectResponse
    {
        $tenantId = $this->currentTenantId();

        $validated = $request->validate([
            'kategori' => ['required', 'in:kuota,langganan,sinkronisasi,keamanan,umum'],
            'subjek' => ['required', 'string', 'max:180'],
            'pesan' => ['required', 'string', 'max:2500'],
        ], [
            'subjek.required' => 'Subjek permohonan wajib diisi.',
            'pesan.required' => 'Rincian kendala atau permohonan wajib diisi.',
        ]);

        $ticket = new SchoolSupportTicket([
            'user_id' => auth()->id(),
            'kategori' => $validated['kategori'],
            'subjek' => trim($validated['subjek']),
            'pesan' => trim($validated['pesan']),
        ]);
        $ticket->tenant_id = $tenantId;
        $ticket->status = 'menunggu';
        $ticket->save();

        return back()->with('success', 'Permohonan bantuan berhasil dikirim ke Super Admin. Balasan akan tampil di halaman ini.');
    }

    public function acknowledge(Request $request, PlatformNotification $notification): RedirectResponse
    {
        $tenantId = $this->currentTenantId();
        abort_unless(
            $notification->aktif && ($notification->tenant_id === null || (int) $notification->tenant_id === $tenantId),
            403
        );

        $validated = $request->validate([
            'tanggapan_sekolah' => ['nullable', 'string', 'max:1500'],
        ]);

        $tanggapan = trim((string) ($validated['tanggapan_sekolah'] ?? ''));

        $receipt = PlatformNotificationReceipt::query()
            ->where('notification_id', $notification->id)
            ->where('tenant_id', $tenantId)
            ->first();

        if ($notification->wajib_tindak_lanjut && $tanggapan === '') {
            if (! $receipt || empty($receipt->tanggapan_sekolah)) {
                return back()->withErrors([
                    'tanggapan_sekolah' => 'Pemberitahuan ini berstatus Wajib Tindak Lanjut. Mohon isi keterangan tindak lanjut / konfirmasi sekolah terlebih dahulu.',
                ]);
            }
        }

        $now = now();
        $applyAcknowledge = static function (PlatformNotificationReceipt $target) use ($now, $tanggapan): void {
            $target->read_by_user_id = auth()->id();
            $target->read_at = $now;
            $target->acknowledged_at = $now;

            if ($tanggapan !== '') {
                $target->tanggapan_sekolah = $tanggapan;
                $target->replied_at = $now;
            }
        };

        if (! $receipt) {
            $receipt = new PlatformNotificationReceipt;
            $receipt->notification_id = $notification->id;
            $receipt->tenant_id = $tenantId;
            $applyAcknowledge($receipt);

            try {
                $receipt->save();
            } catch (UniqueConstraintViolationException $e) {
                $existing = PlatformNotificationReceipt::query()
                    ->where('notification_id', $notification->id)
                    ->where('tenant_id', $tenantId)
                    ->first();

                if (! $existing) {
                    throw $e;
                }

                $applyAcknowledge($existing);
                $existing->save();
            }
        } else {
            $applyAcknowledge($receipt);
            $receipt->save();
        }

        // Bust cache banner & badge pemberitahuan (composer AppServiceProvider,
        // key sidebar-admin-platform-notifs-v1) agar pengakuan langsung terlihat.
        Cache::forget('sidebar-admin-platform-notifs-v1:'.($tenantId ?? 'single'));

        // Daftar notifikasi topbar ter-cache singkat di RoleTaskSummaryService;
        // invalidate agar pemberitahuan yang baru diakui langsung hilang.
        app(RoleTaskSummaryService::class)->forgetFor(auth()->user());

        return back()->with('success', $tanggapan !== ''
            ? 'Konfirmasi & laporan tindak lanjut sekolah berhasil dikirim ke Super Admin.'
            : 'Pemberitahuan ditandai sudah dibaca dan dipahami.');
    }
}
