@php
    // Nilai badge disediakan oleh View::composer di AppServiceProvider (cache skalar 60 detik).
    $totalSekolah = (int) ($totalSekolah ?? 0);
    $jumlahBalasanSekolah = (int) ($jumlahBalasanSekolah ?? 0);
    $jumlahTiketMenunggu = (int) ($jumlahTiketMenunggu ?? 0);
    $jumlahTagihanVerifikasi = (int) ($jumlahTagihanVerifikasi ?? 0);
    $totalBadgeKomunikasi = $jumlahTiketMenunggu > 0 ? $jumlahTiketMenunggu : $jumlahBalasanSekolah;

    $menuSuperAdmin = [
        ['label' => 'PUSAT KONTROL', 'items' => [
            ['route' => 'superadmin.dashboard', 'icon' => 'lucide-layout-dashboard', 'label' => 'Dasbor Platform'],
            ['route' => 'superadmin.notifications.index', 'icon' => 'lucide-megaphone', 'label' => 'Pemberitahuan & Tiket', 'badge' => $totalBadgeKomunikasi > 0 ? (string) $totalBadgeKomunikasi : null, 'badgeType' => $jumlahTiketMenunggu > 0 ? 'bad' : 'warn'],
        ]],
        ['label' => 'MULTI-TENANT & SEKOLAH', 'items' => [
            ['route' => 'superadmin.tenants.index', 'icon' => 'lucide-building-2', 'label' => 'Katalog Sekolah', 'badge' => $totalSekolah > 0 ? (string)$totalSekolah : null, 'badgeType' => 'ok'],
            ['route' => 'superadmin.billing.index', 'icon' => 'lucide-receipt', 'label' => 'Tagihan & SPJ BOS', 'badge' => $jumlahTagihanVerifikasi > 0 ? (string) $jumlahTagihanVerifikasi : null, 'badgeType' => 'warn'],
            ['route' => 'superadmin.monitoring.index', 'icon' => 'lucide-activity', 'label' => 'Monitoring & Backup'],
            ['route' => 'superadmin.references.index', 'icon' => 'lucide-layers', 'label' => 'Distribusi Referensi Pusat'],
            ['href' => route('superadmin.tenants.index', ['tambah' => 1]) . '#tambah', 'icon' => 'lucide-plus-circle', 'label' => 'Daftarkan Sekolah Baru'],
        ]],
        ['label' => 'KEAMANAN & SISTEM', 'items' => [
            ['route' => 'superadmin.users.index', 'icon' => 'lucide-users', 'label' => 'Semua Akun Pengguna'],
            ['route' => 'superadmin.system.index', 'icon' => 'lucide-shield-check', 'label' => 'Audit & Kesehatan Sistem'],
            ['route' => 'superadmin.settings.index', 'icon' => 'lucide-sliders-horizontal', 'label' => 'Pengaturan Platform'],
        ]],
    ];

    $isActive = function ($item) {
        if (isset($item['route'])) {
            return sidebarRouteActive($item['route']);
        }
        return false;
    };
@endphp

@foreach($menuSuperAdmin as $group)
    <x-sidebar-label>{{ $group['label'] }}</x-sidebar-label>
    @foreach($group['items'] as $item)
        @php
            $href = isset($item['route']) ? route($item['route']) : ($item['href'] ?? '#');
        @endphp
        <x-sidebar-link 
            :href="$href" 
            :icon="$item['icon']" 
            :label="$item['label']" 
            :active="$isActive($item)" 
            :badge="$item['badge'] ?? null" 
            :badgeType="$item['badgeType'] ?? null" 
        />
    @endforeach
@endforeach
