@php
    $tabs = [
        'setup' => ['label' => 'Pengaturan', 'route' => 'admin.dashboard', 'asesmen' => false, 'icon' => 'fas fa-sliders-h'],
        'erapor' => ['label' => 'E-Rapor', 'route' => 'admin.erapor.dashboard', 'asesmen' => false, 'icon' => 'fas fa-graduation-cap'],
        'cbt' => [
            'label' => modulAsesmenAktif() ? 'CBT/Ujian' : 'Bank Soal CBT (Persiapan)',
            'route' => modulAsesmenAktif() ? 'admin.cbt.dashboard' : 'admin.cbt.banks.index',
            'asesmen' => false,
            'icon' => 'fas fa-laptop-code',
        ],
        'tka' => [
            'label' => 'TKA',
            'route' => modulAsesmenAktif() ? 'admin.tka.dashboard' : 'admin.tka-kesiapan.index',
            'asesmen' => !kesiapanTkaAktif(),
            'icon' => 'fas fa-chart-pie',
        ],
    ];

    $activeTab = activeAdminTab();
    $dataAvail = \App\Services\Navigation\SchoolDataAvailabilityService::status();

    // Tab modul asesmen disembunyikan selama `simantap.cbt_enabled` mati:
    // seluruh route di baliknya dijawab 404 oleh middleware `module.asesmen`,
    // sehingga tab yang tetap tampil hanya akan menipu pengguna.
    if (!modulAsesmenAktif()) {
        $tabs = array_filter($tabs, fn (array $tab) => empty($tab['asesmen']));
    }

    // Sembunyikan tab bila modul dimatikan pada Feature Flags sekolah oleh Super Admin.
    if (!tenantFeatureEnabled('erapor')) {
        unset($tabs['erapor']);
    }
    if (!tenantFeatureEnabled('cbt')) {
        unset($tabs['cbt'], $tabs['tka']);
    }

    // Tab modul TIDAK disembunyikan karena datanya kosong: sekolah baru tetap butuh
    // akses ke E-Rapor/CBT/TKA. Penentu visibilitas hanya feature flag di atas.
    $tabs = array_filter(
        $tabs,
        fn (array $tab, string $tabKey) => $activeTab === $tabKey
            || \App\Services\Navigation\SchoolDataAvailabilityService::canShowAdminTab($tabKey, $dataAvail),
        ARRAY_FILTER_USE_BOTH
    );
@endphp

@if(count($tabs) > 1)
<div class="admin-tabs" role="navigation" aria-label="Tab Modul Admin">
    @foreach($tabs as $tabKey => $tabData)
        <a href="{{ route($tabData['route']) }}"
           class="admin-tab-button {{ $activeTab === $tabKey ? 'active' : '' }}"
           @if($activeTab === $tabKey) aria-current="page" @endif>
            <i class="{{ $tabData['icon'] }} tab-icon" aria-hidden="true"></i>
            <span>{{ $tabData['label'] }}</span>
        </a>
    @endforeach
</div>
@endif
