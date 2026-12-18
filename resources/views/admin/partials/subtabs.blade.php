@props(['items' => [], 'label' => 'Sub-menu'])
@php
    $visible = array_values(array_filter($items, fn (array $item) => \Illuminate\Support\Facades\Route::has($item['route'] ?? '')));
@endphp
@if($visible !== [])
    <nav class="subtabs-bar no-print" aria-label="{{ $label }}">
        @foreach($visible as $item)
            @php $active = request()->routeIs($item['route']); @endphp
            <a href="{{ route($item['route']) }}"
               class="subtab-link {{ $active ? 'active' : '' }}"
               @if($active) aria-current="page" @endif>
                @if(!empty($item['icon']))
                    <i class="{{ $item['icon'] }}" aria-hidden="true"></i>
                @endif
                <span>{{ $item['label'] }}</span>
            </a>
        @endforeach
    </nav>
@endif
