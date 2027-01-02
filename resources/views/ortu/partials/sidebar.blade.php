@php
    $ortuTkaPrimaryRoute = kesiapanTkaAktif() ? 'ortu.tka-kesiapan.index' : 'ortu.tka-riwayat.index';
    $menuOrtu = [
        ['label' => 'MENU ORANG TUA', 'items' => [
            ['route' => 'ortu.dashboard', 'icon' => 'lucide-home', 'label' => 'Ringkasan'],
        ]],
        ['label' => 'KEMITRAAN', 'items' => [
            ['route' => 'ortu.kebiasaan.index', 'icon' => 'lucide-home', 'label' => 'Isi 7 Kebiasaan'],
            ['route' => 'ortu.rekap.index', 'icon' => 'lucide-bar-chart-2', 'label' => 'Rekap Kebiasaan'],
        ]],
        ['label' => 'PEMANTAUAN', 'items' => [
            ['label' => 'Pemantauan Anak', 'icon' => 'lucide-eye', 'open' => request()->routeIs('ortu.nilai.*', 'ortu.kehadiran.*', 'ortu.catatan.*', 'ortu.laporan.*', 'ortu.tka-kesiapan.*', 'ortu.tka-riwayat.*', 'tka.parent.*'), 'children' => [
                ['route' => 'ortu.nilai.index', 'icon' => 'lucide-trending-up', 'label' => 'Perkembangan Nilai'],
                ['route' => 'ortu.kehadiran.index', 'icon' => 'lucide-calendar-check', 'label' => 'Kehadiran Anak'],
                ['route' => 'ortu.catatan.index', 'icon' => 'lucide-sticky-note', 'label' => 'Catatan Guru'],
                ['route' => 'ortu.laporan.index', 'icon' => 'lucide-file-text', 'label' => 'Laporan / Rapor'],
                ['route' => $ortuTkaPrimaryRoute, 'active_routes' => ['ortu.tka-kesiapan.*', 'ortu.tka-riwayat.*'], 'icon' => 'lucide-compass', 'label' => 'Kesiapan & Simulasi TKA'],
                ['route' => 'tka.parent.index', 'icon' => 'lucide-gauge', 'label' => 'Laporan TKA', 'asesmen' => true],
            ]],
        ]],
    ];
    $isItemActive = function (array $item): bool {
        if (!empty($item['active_routes']) && request()->routeIs(...$item['active_routes'])) {
            return true;
        }
        return isset($item['route']) && sidebarRouteActive($item['route']);
    };
@endphp

@foreach($menuOrtu as $group)
    <x-sidebar-label>{{ $group['label'] }}</x-sidebar-label>
    @foreach($group['items'] as $item)
        @if(isset($item['children']))
            @php $childActive = collect($item['children'])->contains(fn($c) => $isItemActive($c)); @endphp
            <x-sidebar-submenu :icon="$item['icon']" :label="$item['label']" :open="$childActive || ($item['open'] ?? false)" :active="$childActive">
                @foreach($item['children'] as $child)
                    {{-- Menu modul asesmen disembunyikan saat modul dimatikan
                         (route-nya dijawab 404 oleh middleware module.asesmen). --}}
                    @continue(($child['asesmen'] ?? false) && !modulAsesmenAktif())
                    @continue(($child['kesiapan_tka'] ?? false) && !kesiapanTkaAktif())
                    @continue(!tenantFeatureEnabled('cbt') && str_contains((string) $child['route'], 'tka'))
                    @continue(!tenantFeatureEnabled('erapor') && ($child['route'] ?? '') === 'ortu.laporan.index')
                    <x-sidebar-link :href="route($child['route'])" :icon="$child['icon']" :label="$child['label']" :active="$isItemActive($child)" :sub="true" />
                @endforeach
            </x-sidebar-submenu>
        @else
            <x-sidebar-link :href="route($item['route'])" :icon="$item['icon']" :label="$item['label']" :active="$isItemActive($item)" />
        @endif
    @endforeach
@endforeach