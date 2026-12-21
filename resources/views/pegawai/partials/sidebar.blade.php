<x-sidebar-label>MENU PEGAWAI</x-sidebar-label>
<x-sidebar-link :href="route('presensi.pegawai.index')" icon="lucide-calendar-check" label="Presensi Saya" :active="request()->routeIs('presensi.pegawai.index')" />
<x-sidebar-link :href="route('presensi.pegawai.kartu')" icon="lucide-id-card" label="Kartu Identitas Saya" :active="request()->routeIs('presensi.pegawai.kartu')" />

<x-sidebar-label>AKUN &amp; KEAMANAN</x-sidebar-label>
<x-sidebar-link :href="route('account.profile.show')" icon="lucide-user-cog" label="Profil &amp; Ubah Sandi" :active="request()->routeIs('account.profile.*', 'force-password-change.*')" />
