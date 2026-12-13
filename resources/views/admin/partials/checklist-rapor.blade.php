{{-- Checklist kesiapan rapor 21 butir (parity e-Rapor SD 2025.1) --}}
@php $checklistRapor = $checklistRapor ?? app(\App\Services\RaporChecklistService::class)->build(); @endphp
<div class="card" style="margin-bottom:20px">
    <div class="card-header" style="justify-content:space-between;flex-wrap:wrap;gap:10px">
        <h3 style="margin:0"><i class="fas fa-list-check" style="color:var(--navy);margin-right:8px"></i>Checklist Kesiapan Rapor</h3>
        @php $selesai = collect($checklistRapor)->where('done', true)->count(); @endphp
        <span class="tag {{ $selesai === count($checklistRapor) ? 'tag-ok' : 'tag-gold' }}">
            {{ $selesai }} / {{ count($checklistRapor) }} selesai
        </span>
    </div>
    <div class="card-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:10px">
            @foreach($checklistRapor as $i => $butir)
                <div style="display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border:1px solid {{ $butir['done'] ? '#D1FAE5' : '#E4E7EC' }};border-radius:10px;background:{{ $butir['done'] ? '#F0FDF4' : '#fff' }}">
                    <span style="width:22px;height:22px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;background:{{ $butir['done'] ? '#059669' : '#E4E7EC' }};color:{{ $butir['done'] ? '#fff' : '#667085' }}">{{ $i + 1 }}</span>
                    <div style="min-width:0;flex:1">
                        <div style="font-size:12.5px;font-weight:700;color:#1F2937;line-height:1.35">{{ $butir['label'] }}</div>
                        <div style="font-size:11px;color:#667085;margin-top:2px">{{ $butir['detail'] }}</div>
                    </div>
                    @if(!empty($butir['url']))
                        <a href="{{ $butir['url'] }}" style="font-size:11px;font-weight:700;color:var(--navy);text-decoration:none;white-space:nowrap;align-self:center">Buka</a>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
