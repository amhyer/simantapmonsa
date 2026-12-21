@php
    $menuOrtu = [
        ['label' => 'MENU ORANG TUA', 'items' => [
            ['route' => 'ortu.dashboard', 'icon' => 'lucide-home', 'label' => 'Ringkasan'],
        ]],
        ['label' => 'KEMITRAAN', 'items' => [
            ['route' => 'ortu.kebiasaan.index', 'icon' => 'lucide-home', 'label' => 'Isi 7 Kebiasaan'],
            ['route' => 'ortu.rekap.index', 'icon' => 'lucide-bar-chart-2', 'label' => 'Rekap Kebiasaan'],
        ]],
        ['label' => 'PEMANTAUAN', 'items' => [
            ['label' => 'Pemantauan Anak', 'icon' => 'lucide-eye', 'open' => true, 'children' => [
                ['route' => 'ortu.nilai.index', 'icon' => 'lucide-trending-up', 'label' => 'Perkembangan Nilai'],
                ['route' => 'ortu.kehadiran.index', 'icon' => 'lucide-calendar-check', 'label' => 'Kehadiran Anak'],
                ['route' => 'ortu.catatan.index', 'icon' => 'lucide-sticky-note', 'label' => 'Catatan Guru'],
                ['route' => 'ortu.laporan.index', 'icon' => 'lucide-file-text', 'label' => 'Laporan / Rapor'],
                ['route' => 'ortu.tka-kesiapan.index', 'kesiapan_tka' => true, 'icon' => 'lucide-compass', 'label' => 'Kesiapan Belajar TKA'],
                ['route' => 'ortu.tka-riwayat.index', 'icon' => 'lucide-brain', 'label' => 'Simulasi & Kognitif TKA'],
                ['route' => 'tka.parent.index', 'icon' => 'lucide-gauge', 'label' => 'Laporan TKA', 'asesmen' => true],
            ]],
        ]],
    ];
    $isActive = function ($route) {
        return sidebarRouteActive($route);
    };
@endphp

@foreach($menuOrtu as $group)
    <x-sidebar-label>{{ $group['label'] }}</x-sidebar-label>
    @foreach($group['items'] as $item)
        @if(isset($item['children']))
            @php $childActive = collect($item['children'])->contains(fn($c) => $isActive($c['route'])); @endphp
            <x-sidebar-submenu :icon="$item['icon']" :label="$item['label']" :open="$childActive || ($item['open'] ?? false)" :active="$childActive">
                @foreach($item['children'] as $child)
                    {{-- Menu modul asesmen disembunyikan saat modul dimatikan
                         (route-nya dijawab 404 oleh middleware module.asesmen). --}}
                    @continue(($child['asesmen'] ?? false) && !modulAsesmenAktif())
                    @continue(($child['kesiapan_tka'] ?? false) && !kesiapanTkaAktif())
                    @continue(!tenantFeatureEnabled('cbt') && str_contains((string) $child['route'], 'tka'))
                    @continue(!tenantFeatureEnabled('erapor') && ($child['route'] ?? '') === 'ortu.laporan.index')
                    <x-sidebar-link :href="route($child['route'])" :icon="$child['icon']" :label="$child['label']" :active="$isActive($child['route'])" :sub="true" />
                @endforeach
            </x-sidebar-submenu>
        @else
            <x-sidebar-link :href="route($item['route'])" :icon="$item['icon']" :label="$item['label']" :active="$isActive($item['route'])" />
        @endif
    @endforeach
@endforeach