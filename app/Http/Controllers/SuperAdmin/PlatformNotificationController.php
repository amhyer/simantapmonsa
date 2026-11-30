<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\PlatformNotification;
use App\Models\SchoolSupportTicket;
use App\Modules\Tenant\Models\Tenant;
use App\Services\AktivitasService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PlatformNotificationController extends Controller
{
    public function index(Request $request): View
    {
        $tenants = Tenant::query()->orderBy('nama_sekolah')->get(['id', 'uuid', 'nama_sekolah', 'npsn', 'aktif']);
        $totalActiveTenants = $tenants->where('aktif', true)->count();

        $notifications = PlatformNotification::query()
            ->with(['tenant:id,uuid,nama_sekolah,npsn', 'sender:id,nama_lengkap', 'receipts.tenant:id,nama_sekolah', 'receipts.reader:id,nama_lengkap'])
            ->latest()
            ->paginate(15);

        $supportTickets = Schema::hasTable('school_support_tickets')
            ? SchoolSupportTicket::query()
                ->with(['tenant:id,uuid,nama_sekolah,npsn', 'sender:id,nama_lengkap', 'replier:id,nama_lengkap'])
                ->orderByRaw("case when status = 'menunggu' then 0 when status = 'diproses' then 1 else 2 end")
                ->latest()
                ->limit(25)
                ->get()
            : collect();

        $preselectedTenantId = $request->filled('tenant_id') ? (int) $request->query('tenant_id') : null;

        return view('superadmin.notifications.index', compact(
            'tenants',
            'totalActiveTenants',
            'notifications',
            'supportTickets',
            'preselectedTenantId'
        ));
    }

    public function replyTicket(Request $request, SchoolSupportTicket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:menunggu,diproses,selesai'],
            'balasan_pusat' => ['required', 'string', 'max:2500'],
        ], [
            'balasan_pusat.required' => 'Isi balasan ke Admin Sekolah wajib diisi.',
        ]);

        $ticket->update([
            'status' => $validated['status'],
            'balasan_pusat' => trim($validated['balasan_pusat']),
            'replied_by_id' => auth()->id(),
            'replied_at' => now(),
        ]);

        return back()->with('success', 'Balasan tiket bantuan berhasil dikirim ke Admin Sekolah.');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'target_mode' => ['required', 'in:broadcast,single'],
            'tenant_id' => ['nullable', 'integer', 'exists:tenants,id'],
            'judul' => ['required', 'string', 'max:180'],
            'pesan' => ['required', 'string', 'max:3000'],
            'tingkat' => ['required', 'in:info,warning,critical'],
            'tautan_aksi' => ['nullable', 'string', 'max:255'],
            'label_aksi' => ['nullable', 'string', 'max:80'],
            'batas_waktu' => ['nullable', 'date'],
            'wajib_tindak_lanjut' => ['nullable', 'boolean'],
        ], [
            'judul.required' => 'Judul pemberitahuan wajib diisi.',
            'pesan.required' => 'Isi pesan wajib diisi.',
        ]);

        $tenantId = $validated['target_mode'] === 'single' ? ($validated['tenant_id'] ?? null) : null;
        if ($validated['target_mode'] === 'single' && ! $tenantId) {
            return back()->withInput()->withErrors(['tenant_id' => 'Pilih sekolah tujuan terlebih dahulu.']);
        }

        // Validasi keamanan tautan aksi: hanya path relatif internal (dimulai '/') agar tidak jadi open-redirect
        $tautan = trim((string) ($validated['tautan_aksi'] ?? ''));
        if ($tautan !== '' && (! str_starts_with($tautan, '/') || str_starts_with($tautan, '//'))) {
            return back()->withInput()->withErrors(['tautan_aksi' => 'Tautan aksi harus berupa path relatif internal (contoh: /akun/keamanan/mfa atau /admin/backup).']);
        }

        $wajibTindakLanjut = $validated['tingkat'] === 'critical' || $request->boolean('wajib_tindak_lanjut');

        $notif = PlatformNotification::create([
            'tenant_id' => $tenantId,
            'sender_id' => auth()->id(),
            'judul' => trim($validated['judul']),
            'pesan' => trim($validated['pesan']),
            'tingkat' => $validated['tingkat'],
            'tautan_aksi' => $tautan !== '' ? $tautan : null,
            'label_aksi' => trim((string) ($validated['label_aksi'] ?? '')) ?: null,
            'wajib_tindak_lanjut' => $wajibTindakLanjut,
            'batas_waktu' => $validated['batas_waktu'] ?? null,
            'aktif' => true,
        ]);

        $targetLabel = $tenantId
            ? (Tenant::find($tenantId)?->nama_sekolah ?? "Tenant #{$tenantId}")
            : 'Seluruh Sekolah (Broadcast)';

        AktivitasService::auditPlatform(
            'Kirim Pemberitahuan Platform',
            "Super Admin mengirim pemberitahuan [{$notif->tingkat}] '{$notif->judul}' ke {$targetLabel}",
            $tenantId !== null ? (int) $tenantId : null,
            'platform_notifications',
            $notif->id
        );

        return back()->with('success', "Pemberitahuan berhasil dikirim ke {$targetLabel}.");
    }

    public function toggle(PlatformNotification $notification): RedirectResponse
    {
        $notification->update(['aktif' => ! $notification->aktif]);

        return back()->with('success', $notification->aktif
            ? 'Pemberitahuan diaktifkan kembali.'
            : 'Pemberitahuan ditarik / dinonaktifkan.');
    }

    public function destroy(PlatformNotification $notification): RedirectResponse
    {
        $judul = $notification->judul;
        $notification->delete();

        return back()->with('success', "Pemberitahuan '{$judul}' berhasil dihapus.");
    }
}
