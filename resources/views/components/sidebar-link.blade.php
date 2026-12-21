@props(['href', 'icon', 'label', 'active' => false, 'sub' => false, 'badge' => null, 'badgeType' => null])
@php
    $badgeBg = match ($badgeType) {
        'ok' => 'var(--ok)',
        'bad', 'danger' => 'var(--bad)',
        'info', 'primary' => 'var(--navy-light)',
        default => '#F59E0B',
    };
@endphp
<a href="{{ $href }}"
   class="nav-item{{ $sub ? ' nav-subitem' : '' }}{{ $active ? ' active' : '' }}"
   @if($active) aria-current="page" @endif>
    <span class="icon"><x-dynamic-component :component="$icon" class="w-5 h-5" /></span>
    {{ $label }}
    @if($badge)
        <span class="badge" style="background:{{ $badgeBg }};color:#fff;font-size:9px;padding:1px 6px;border-radius:8px;margin-left:auto;white-space:nowrap">{{ $badge }}</span>
    @endif
</a>
