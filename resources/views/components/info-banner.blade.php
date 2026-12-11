@props([
    'type' => 'info',   // info | success | warning | danger
    'icon' => null,
    'title' => null,
    'dismissible' => false,
])

@php
$colors = [
    'info'    => ['bg' => 'linear-gradient(135deg,#EEF2FF,#F8FAFF)', 'border' => '#C7D2FE', 'text' => '#3730A3', 'icon' => 'fas fa-circle-info'],
    'success' => ['bg' => 'linear-gradient(135deg,#E6F5F0,#F0FAF6)', 'border' => '#A7F3D0', 'text' => '#065F46', 'icon' => 'fas fa-circle-check'],
    'warning' => ['bg' => 'linear-gradient(135deg,#FEF3E2,#FFF8F0)', 'border' => '#FDE68A', 'text' => '#92400E', 'icon' => 'fas fa-triangle-exclamation'],
    'danger'  => ['bg' => 'linear-gradient(135deg,#FEE9E7,#FFF5F5)', 'border' => '#FDA29B', 'text' => '#912018', 'icon' => 'fas fa-circle-exclamation'],
];
$c = $colors[$type] ?? $colors['info'];
$iconClass = $icon ?: $c['icon'];
@endphp

<div {{ $attributes->merge(['style' => "display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 20px;border-radius:12px;margin-bottom:20px;flex-wrap:wrap;background:{$c['bg']};border:1.5px solid {$c['border']};color:{$c['text']}"]) }}>
    <div style="display:flex;align-items:center;gap:12px;flex:1;min-width:200px">
        <span style="font-size:20px;flex-shrink:0"><i class="{{ $iconClass }}"></i></span>
        <div>
            @if($title)
                <div style="font-weight:800;font-size:15px;margin-bottom:2px">{{ $title }}</div>
            @endif
            <div style="font-size:13px;line-height:1.5">{{ $slot }}</div>
        </div>
    </div>
    @if($dismissible)
        <button type="button" onclick="this.closest('.info-banner').remove()" style="background:none;border:none;font-size:18px;cursor:pointer;color:inherit;opacity:0.6;padding:4px 8px">&times;</button>
    @endif
</div>
