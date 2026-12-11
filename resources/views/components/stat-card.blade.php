@props([
    'label' => '',
    'value' => '',
    'change' => null,
    'icon' => null,
    'color' => 'primary', // primary | gold | ok | bad | violet | warn | info
    'href' => null,
])

@php
$tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }}
    {{ $attributes->merge(['class' => "stat-card {$color}"]) }}
    @if($href) href="{{ $href }}" style="text-decoration:none;color:inherit;display:block" @endif
>
    @if($icon)
        <i class="{{ $icon }} stat-icon" aria-hidden="true"></i>
    @endif
    <div class="stat-label">{{ $label }}</div>
    <div class="stat-value">{{ $value }}</div>
    @if($change !== null)
        <div class="stat-change">{{ $change }}</div>
    @endif
</{{ $tag }}>
