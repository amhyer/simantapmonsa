@php
    $tabs = [
        'setup' => ['label' => 'Pengaturan', 'route' => 'admin.dashboard', 'asesmen' => false, 'icon' => 'fas fa-sliders-h'],
        'erapor' => ['label' => 'E-Rapor', 'route' => 'admin.penilaian.status', 'asesmen' => false, 'icon' => 'fas fa-graduation-cap'],
        'cbt' => [
            'label' => modulAsesmenAktif() ? 'CBT/Ujian' : 'Bank Soal CBT (Persiapan)',
            'route' => modulAsesmenAktif() ? 'admin.cbt.sessions.index' : 'admin.cbt.banks.index',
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
<nav class="admin-tabs" aria-label="Tab Modul Admin">
    @foreach($tabs as $tabKey => $tabData)
        <a href="{{ route($tabData['route']) }}" 
           class="admin-tab-button {{ $activeTab === $tabKey ? 'active' : '' }}"
           @if($activeTab === $tabKey) aria-current="page" @endif>
            <i class="{{ $tabData['icon'] }} tab-icon" aria-hidden="true"></i>
            <span>{{ $tabData['label'] }}</span>
        </a>
    @endforeach
</nav>
@endif

<style>
.admin-tabs {
    display: flex;
    gap: 8px;
    padding: 6px 24px;
    background: #FFFFFF;
    overflow-x: auto;
    white-space: nowrap;
    border-bottom: 1px solid var(--line, #E2E8F0);
    min-height: 48px;
    align-items: center;
    box-sizing: border-box;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
}

.admin-tab-button {
    padding: 6px 14px;
    font-size: 13px;
    font-weight: 500;
    color: var(--muted, #64748B);
    text-decoration: none;
    border: 1px solid transparent;
    border-radius: 99px;
    background: transparent;
    cursor: pointer;
    transition: all 0.15s ease;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    white-space: nowrap;
    flex-shrink: 0;
}

.admin-tab-button .tab-icon {
    font-size: 13px;
    opacity: 0.75;
}

.admin-tab-button:hover {
    color: var(--navy, #1F3864);
    background: #F1F5F9;
}

.admin-tab-button.active {
    color: #065F46;
    background: #ECFDF5;
    border-color: #A7F3D0;
    font-weight: 700;
}

.admin-tab-button.active .tab-icon {
    color: #059669;
    opacity: 1;
}

@media (max-width: 768px) {
    .admin-tabs {
        padding: 6px 12px;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }
    
    .admin-tab-button {
        padding: 6px 12px;
        font-size: 12px;
        gap: 6px;
    }
}
</style>
