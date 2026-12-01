{{-- Banner Pemberitahuan Resmi dari Super Admin (Hanya untuk Admin Sekolah) --}}
@php
    $bannerPlatformNotifs = collect();
    if (\Illuminate\Support\Facades\Schema::hasTable('platform_notifications')) {
        $currTenantId = \App\Modules\Tenant\Contexts\TenantContext::check()
            ? (int) \App\Modules\Tenant\Contexts\TenantContext::id()
            : (auth()->user()?->tenant_id !== null ? (int) auth()->user()->tenant_id : null);

        $bannerPlatformNotifs = \App\Models\PlatformNotification::query()
            ->forSchool($currTenantId)
            ->with(['receipts' => fn ($q) => $q->where('tenant_id', $currTenantId)])
            ->latest()
            ->limit(5)
            ->get()
            ->filter(function ($n) {
                $rc = $n->receipts->first();
                if (! $rc || ! $rc->acknowledged_at) {
                    return true;
                }
                if ($n->wajib_tindak_lanjut && empty($rc->tanggapan_sekolah)) {
                    return true;
                }

                return false;
            });
    }
@endphp

@foreach($bannerPlatformNotifs as $pNotif)
    @php
        $isCrit = $pNotif->tingkat === 'critical';
        $isWarn = $pNotif->tingkat === 'warning';
        $bg = $isCrit ? '#FEF2F2' : ($isWarn ? '#FFFBEB' : '#EFF6FF');
        $border = $isCrit ? 'var(--bad)' : ($isWarn ? '#F59E0B' : '#3B82F6');
        $textCol = $isCrit ? 'var(--bad)' : ($isWarn ? '#92400E' : '#1E40AF');
    @endphp
    <div style="background:{{ $bg }};border:1.5px solid {{ $border }};border-left:5px solid {{ $border }};border-radius:12px;padding:14px 18px;margin-bottom:16px;color:{{ $textCol }}">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap">
            <div style="flex:1;min-width:250px">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px">
                    <span style="font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:0.5px;padding:2px 8px;border-radius:999px;background:{{ $border }};color:#fff">
                        {{ $pNotif->labelTingkat() }}
                    </span>
                    <span style="font-size:12px;opacity:0.85">Dari Super Administrator &bull; {{ $pNotif->created_at?->diffForHumans() }}</span>
                    @if($pNotif->batas_waktu)
                        <span style="font-size:12px;font-weight:700">&bull; Batas: {{ $pNotif->batas_waktu->format('d M Y') }}</span>
                    @endif
                </div>
                <div style="font-size:14.5px;font-weight:800;margin-bottom:4px">{{ $pNotif->judul }}</div>
                <div style="font-size:13px;line-height:1.55;white-space:pre-line">{{ $pNotif->pesan }}</div>
            </div>

            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                @if($pNotif->tautan_aksi)
                    <a href="{{ url($pNotif->tautan_aksi) }}" class="btn btn-sm btn-primary">
                        <i class="fas fa-arrow-right"></i> {{ $pNotif->label_aksi ?: 'Tindak Lanjuti' }}
                    </a>
                @endif

                @if($pNotif->wajib_tindak_lanjut)
                    <a href="{{ route('admin.pemberitahuan.index') }}" class="btn btn-sm" style="background:{{ $border }};color:#fff;font-weight:700">
                        <i class="fas fa-reply"></i> Isi Konfirmasi Wajib
                    </a>
                @else
                    <form method="POST" action="{{ route('admin.pemberitahuan.acknowledge', $pNotif->uuid) }}" style="margin:0">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-ghost" style="border:1px solid {{ $border }};color:{{ $textCol }};font-weight:700">
                            <i class="fas fa-check"></i> Saya Mengerti
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>
@endforeach
