# Audit UI/UX SIMANTAP — Layout, Menu, dan Kesiapan Produk

- **Tanggal audit:** 14 Desember 2026
- **Branch:** `feat/erapor-parity-p5` (HEAD `8f6bf7c`)
- **Sifat:** audit baca-saja. Tidak ada kode aplikasi yang diubah.
- **Cakupan:** `resources/views` (383 berkas Blade), 5 berkas CSS, komponen sidebar/topbar/palet perintah, seluruh sidebar per peran, `storage/logs/menu-inventory.md` (194 entri menu), serta controller yang memasok data ke tabel.

---

## 1. Ringkasan eksekutif

SIMANTAP sudah kuat pada **kelengkapan fitur** dan beberapa fondasi aksesibilitas (skip link, `:focus-visible`, `prefers-reduced-motion`, komponen modal konfirmasi dengan manajemen fokus). Masalah utamanya bukan kekurangan fitur, melainkan **cara fitur disajikan**:

1. **Menu admin terlalu besar dan tumpang tindih.** 89 entri dalam 4 tab; tab "Pengaturan" saja berisi 40 entri dalam 8 grup. Domain P5 muncul **4 kali** dengan dua generasi menu yang berbeda.
2. **Struktur informasi menyesatkan.** Tab berlabel "Pengaturan" justru aktif saat admin membuka dasbor. Tab "E-Rapor" bukan tab pertama, padahal itu inti produk.
3. **Mobile tidak mendukung alur utama.** Bottom navigation admin hanya memuat Dasbor/Dapodik/Presensi/Siswa/CBT — **tidak ada e-Rapor** — dan `array_slice(..., 0, 4)` memotong tab secara membabi buta.
4. **Tema gelap tidak benar-benar gelap.** Hanya `:root` dan 9 selector yang di-override, sementara ada **4.278 warna hex hardcoded** di view. Kartu berlatar `#F8FAFC` tetap terang sementara teks menjadi `#F1F5F9` — teks nyaris tak terbaca.
5. **Umpan balik error salah warna dan tidak aksesibel.** Flash `error` memakai gaya peringatan (`note-warn`), dan dari 151 `@error()` tidak ada satu pun `aria-invalid`/`aria-describedby`.
6. **Skala data berisiko.** 341 pemanggilan `->get()` vs 36 `paginate()`; halaman pengguna memuat seluruh user + siswa + PTK lalu memfilter di browser.
7. **Biaya perawatan tinggi.** 9.585 atribut `style=` inline, 76 blok `<style>` di view, 510 handler `on*=` inline, dan layout utama 32 KB dengan 8 blok `<style>`.

**Skor kasar kesiapan UI:** 4,6/10. Fondasi komponen ada, tetapi adopsi dan konsistensinya rendah.

| Dimensi | Skor | Catatan |
|---|---:|---|
| Navigasi & arsitektur informasi | 4/10 | 89 entri admin, P5 ganda, tab menyesatkan |
| Mobile | 4/10 | e-Rapor tidak ada di bottom nav, sidebar tidak bisa ditutup Esc |
| Tema & konsistensi visual | 4/10 | 4.278 hex, 76 blok style, 2 sistem ikon |
| Form & umpan balik | 5/10 | Error tidak terasosiasi, konfirmasi tidak konsisten |
| Tabel & data | 5/10 | `min-width:600px`, tanpa sort, tanpa paginasi |
| Aksesibilitas | 5/10 | Fondasi baik, tetapi ARIA menu/palet/tabel belum benar |
| Performa front-end | 5/10 | Semua data di memori, Font Awesome penuh, gambar tanpa dimensi |
| Cetak/PDF | 7/10 | Sudah terpisah, tetapi 17 blok print tersebar |

---

## 2. Metode dan angka inventaris

Penghitungan dilakukan langsung terhadap working tree (bukan perkiraan):

| Metrik | Jumlah | Bukti |
|---|---:|---|
| Berkas Blade | 383 | `resources/views/**/*.blade.php` |
| Berkas dengan `style="..."` | 346 | 90% view |
| Atribut `style=` inline | 9.585 | seluruh view |
| Warna hex 6 digit di view | 4.278 | seluruh view |
| Blok `<style>` di dalam view | 76 | termasuk `components/admin-tabs.blade.php` |
| Handler inline `on*=` | 510 | `onclick`, `onchange`, dll. |
| Baris/ukuran layout utama | 528 baris / 32.288 byte | `layouts/app.blade.php` |
| Blok `<style>` di layout utama | 8 | `layouts/app.blade.php` |
| Entri menu total | 194 | `storage/logs/menu-inventory.md` |
| Entri menu admin | 89 | 40 di tab `setup`, 49 di `erapor`+`cbt`+`tka` |
| Entri menu guru | 55 | 10 grup |
| Rute GET tanpa pintu masuk menu | 29 | sebagian sah (cetak/ekspor/AJAX) |
| `->get()` di controller | 341 (subfolder) | vs 36 `paginate()` |
| `@error()` di view | 151 | 0 `aria-invalid`, 0 `aria-describedby` |
| `confirm()` native | ±122 | vs 16 `simantapConfirm` |
| `<img>` | 61 | 2 `loading="lazy"`, 0 `width`/`height` |
| Blok `@media print` | 17 di view + 1 di CSS | tersebar |

---

## 3. Temuan

### A. Struktur menu dan arsitektur informasi

#### A1. Menu admin 89 entri, tab "Pengaturan" 40 entri — **P0**
**Bukti:** `resources/views/admin/partials/sidebar.blade.php` (251 baris, 18.109 byte) berisi `$menuAdmin` dengan 4 tab. Tab `setup` dimulai baris 112 dan memuat 40 rute dalam 8 grup: Integrasi & Impor Data, Data Sekolah & Periode, Pendidik & Peserta Didik, Kelas & Pembelajaran, Akun & Kode Akses, Presensi, Kokurikuler, Sistem & Keamanan.

**Dampak:** pengguna tidak memindai 40 item; fitur penting (mis. presensi, akun) terkubur. Beban kognitif tinggi, terutama bagi operator sekolah baru.

**Rekomendasi:** pecah tab `setup` menjadi **hub page** (kartu kategori) + sub-halaman. Sidebar hanya memuat 6–8 pintu masuk kategori, bukan 40 tautan. Pertahankan pencarian menu dan tambahkan "menu terakhir dibuka".

#### A2. Domain P5 muncul 4 kali dengan dua generasi — **P0**
**Bukti:** `resources/views/admin/partials/sidebar.blade.php:56-59`:
- `Penilaian P5BK` → `admin.rapor.p5.index` (generasi lama)
- `Target Capaian P5`, `Data Projek P5`, `Kelompok Projek P5` → parity baru

**Dampak:** admin tidak tahu menu mana yang menjadi sumber data resmi; risiko input ke tabel lama yang tidak terbaca rapor baru.

**Rekomendasi:** satukan menjadi satu grup "P5 & Kokurikuler" dengan satu halaman indeks, atau tandai menu lama sebagai "Arsip" dan arahkan ke parity. Tambahkan tes yang memastikan tidak ada dua menu untuk domain yang sama.

#### A3. Tab "Pengaturan" aktif di dasbor — **P1**
**Bukti:** `app/helpers.php:270-272` memetakan `admin.dashboard` ke tab `setup`; `components/admin-tabs.blade.php` mendefinisikan tab `setup` dengan rute `admin.dashboard` dan ikon slider. Urutan tab: **Pengaturan, E-Rapor, CBT, TKA**.

**Dampak:** saat mendarat di dasbor, pengguna melihat tab "Pengaturan" menyala; inti produk (E-Rapor) berada di posisi kedua. Label tidak sesuai isi.

**Rekomendasi:** jadikan "Beranda" tab pertama (rute `admin.dashboard`), lalu "E-Rapor", "Asesmen", "Data & Pengaturan". Pisahkan dasbor dari pengaturan.

#### A4. Sidebar memakai 3 mekanisme visibilitas berbeda — **P1**
**Bukti:** visibilitas ditentukan oleh `@if` di Blade, `SchoolDataAvailabilityService`, `activeAdminTab()`, `modulAsesmenAktif()`, `kesiapanTkaAktif()`, `TenantMode::isMultiSchool()`, middleware `tenant.feature:*`, dan feature flag. Contoh: `components/admin-tabs.blade.php` memfilter tab dengan `canShowAdminTab()`; `mobile-bottom-nav.blade.php` memakai `SchoolDataAvailabilityService::status()` sendiri.

**Dampak:** satu menu bisa tampil di sidebar tetapi 404 saat diklik (atau sebaliknya); sulit diuji; rawan regresi saat menambah peran.

**Rekomendasi:** satu sumber konfigurasi menu (`config/navigation.php` atau repository) dengan atribut `route`, `label`, `icon`, `group`, `roles`, `feature`, `capability`, `badge`, `children`. Semua renderer (sidebar, tab, bottom nav, command palette) membaca sumber yang sama.

#### A5. Label grup dirusak `ucwords(strtolower())` — **P2**
**Bukti:** `resources/views/components/admin-menu.blade.php:22`. Grup "MANAJEMEN UJIAN CBT" tampil sebagai "Manajemen Ujian Cbt"; "TES KEMAMPUAN AKADEMIK (TKA)" menjadi "Tes Kemampuan Akademik (Tka)".

**Dampak:** akronim produk salah eja; terlihat tidak profesional.

**Rekomendasi:** simpan label dalam bentuk *display* (bukan ALL CAPS), atau gunakan `Str::headline()` yang mempertahankan token kapital. Jangan mengubah kapitalisasi saat render.

#### A6. 29 rute GET tanpa pintu masuk menu — **P2**
**Bukti:** `storage/logs/menu-inventory.md`, antara lain `/admin/data_guru`, `/admin/data_pengguna`, `/admin/edit_guru`, `/admin/foto_siswa`, `/superadmin/referensi/mapel`, `/pengawas/tanda-tangan`. Sebagian sah (cetak/ekspor/AJAX), sebagian rute duplikat/legacy.

**Dampak:** permukaan serangan dan beban perawatan bertambah; membingungkan saat menyusun menu baru.

**Rekomendasi:** klasifikasikan setiap rute: `menu`, `aksi`, `cetak`, `legacy`. Hapus/redirect yang legacy; daftarkan yang sah di tes.

#### A7. Tidak ada breadcrumb — **P2**
**Bukti:** 0 kemunculan `breadcrumb` di 383 view.

**Dampak:** pada halaman dalam (transkrip input, modifikasi tampilan rapor, P5 kelompok) pengguna kehilangan konteks dan bergantung pada tombol back browser.

**Rekomendasi:** komponen `x-page-header` dengan breadcrumb otomatis dari segmen rute + label menu; sertakan aksi halaman di dalamnya.

#### A8. Bottom navigation tidak konsisten dengan sidebar — **P1**
**Bukti:** `components/mobile-bottom-nav.blade.php`. Admin: Dasbor, Dapodik (kondisional), Presensi, Siswa, CBT, lalu `array_slice($tabs, 0, 4)` (baris 64) + Menu. E-Rapor tidak pernah masuk daftar. Kepsek memakai label "Dashboard" (baris 33), admin "Dasbor" (baris 50), ortu "Ringkasan" (baris 41).

**Dampak:** alur utama admin (e-Rapor) hanya bisa dicapai lewat drawer; pemotongan `array_slice` membuang tab tanpa mempertimbangkan prioritas.

**Rekomendasi:** definisikan 4 aksi utama per peran di konfigurasi navigasi; untuk admin: Dasbor, e-Rapor, Presensi, Data, Lainnya (bottom sheet). Hapus `array_slice`; validasi jumlah item ≤ 5 di tes. Samakan istilah "Dasbor".

---

### B. Mobile dan app shell

#### B1. Off-canvas sidebar tidak lengkap secara perilaku — **P1**
**Bukti:** `layouts/app.blade.php:396` `toggleSidebar()` hanya men-toggle class. Overlay adalah `<div onclick="toggleSidebar()">` tanpa `role`, `tabindex`, atau label. Handler `Escape` (baris ~452) hanya menutup panel notifikasi/user, **bukan sidebar**. Tidak ada `overflow:hidden` pada body, tidak ada focus trap, dan tautan sidebar yang tersembunyi (`transform: translateX(-100%)`) tetap dapat dijangkau Tab.

**Dampak:** pengguna keyboard/screen reader dapat "masuk" ke menu tak terlihat; pengguna sentuh tidak punya cara cepat menutup selain menekan overlay; latar belakang tetap bisa di-scroll.

**Rekomendasi:** jadikan sidebar dialog/`<dialog>` atau tambahkan `inert` pada konten utama saat terbuka, kunci scroll, tutup dengan Esc, kembalikan fokus ke tombol pemicu, dan beri overlay `role="button"` + `aria-label="Tutup menu"` (atau jadikan `<button>`).

#### B2. Bottom nav tidak mengikuti tema — **P1**
**Bukti:** `resources/css/app.css:436` `background: #FFFFFF`, `color: #64748B`; aktif `var(--navy, #1F3864)`. Tidak ada override `[data-tema="gelap"]`.

**Dampak:** di tema gelap, bottom nav tetap putih menyilaukan; kontras dengan konten gelap.

**Rekomendasi:** gunakan `var(--card)`, `var(--line)`, `var(--text)`, dan `var(--navy)`; tambahkan `env(safe-area-inset-bottom)` (sudah ada) dan state `aria-current="page"`.

#### B3. Jarak bawah ganda — **P2**
**Bukti:** `app.css` memberi `.main-content { padding-bottom: 70px !important; }`; `layouts/app.blade.php:100` memberi `.page-content { padding-bottom: 88px !important; }`.

**Dampak:** ruang kosong berlebih di ponsel; sulit diprediksi saat menambah elemen fixed.

**Rekomendasi:** satu variabel `--bottom-nav-height` dan satu aturan padding.

#### B4. Tabel dipaksa lebar 600 px — **P1**
**Bukti:** `resources/css/layout.css:649` `.table-wrapper table { min-width: 600px; }`.

**Dampak:** tabel 3 kolom (mis. daftar tema P5) tetap menghasilkan scroll horizontal di ponsel; informasi penting di kolom kanan tersembunyi.

**Rekomendasi:** terapkan `min-width` hanya pada tabel dengan banyak kolom (class `table-wide`), atau ubah tabel menjadi kartu bertumpuk di bawah 640 px. Tambahkan indikator scroll dan kolom sticky untuk nama.

#### B5. Header aksi penuh di layar kecil — **P2**
**Bukti:** `header_actions` dirender di topbar bersama pencarian, notifikasi, dan profil; CSS hanya mengecilkan padding (`.topbar-right .header-actions .btn`, baris 469).

**Dampak:** pada 360 px, tombol aksi halaman berdesakan dengan ikon global; judul terpotong.

**Rekomendasi:** pindahkan aksi halaman ke `page-header` di dalam konten pada mobile; sisakan ikon global di topbar.

---

### C. Tema, warna, dan konsistensi visual

#### C1. Tema gelap hanya menutup sebagian kecil permukaan — **P0**
**Bukti:** `layouts/app.blade.php:50-58` hanya meng-override `:root` (`--bg`, `--card`, `--line`, `--muted`, `--text`, `--surface-*`, `--*-soft`, `--shadow`) dan 9 selector (`.topbar`, `.stat`, `.btn-ghost`, `.btn-secondary`, `.btn-ghost-violet`, `.dropdown-menu`, `.table-wrapper table`, `.table-wrapper th`, `.form-control`). Sementara itu ada 4.278 hex di view, termasuk `#F8FAFC`, `#FAFBFD`, `#EEF2F6`, `#EEF4FF`, `#FEE9E7`, `#FFFFFF`, dan gradient. Contoh: `admin/dashboard-tenant.blade.php:123` memakai `background:#F8FAFC` pada card header, dan `admin/dashboard.blade.php:139` memakai `background:#FAFBFD` pada baris tabel; teks mewarisi `var(--text)` yang di tema gelap = `#F1F5F9`.

**Dampak:** teks putih di atas latar hampir putih (kontras ±1,1:1) — tidak terbaca. Ini bukan sekadar "kurang cantik", tetapi kehilangan informasi.

**Rekomendasi:** pindahkan seluruh warna ke token (`--surface`, `--surface-subtle`, `--border`, `--text`, `--muted`, `--brand`, `--brand-contrast`, `--ok/warn/bad/info-soft`), lalu override **token**, bukan selector. Larang hex di view secara bertahap dengan baseline tes. Audit kontras WCAG AA untuk semua pasangan.

#### C2. `meta theme-color` tidak mengikuti tema — **P2**
**Bukti:** `layouts/app.blade.php:27` selalu `#1F3864`.

**Dampak:** address bar browser mobile tetap biru tua saat tema gelap/putih.

**Rekomendasi:** hitung dari `warna_header`/tema dan kirim sebagai meta dinamis; sediakan dua meta dengan `media="(prefers-color-scheme: dark)"` bila memakai mode otomatis.

#### C3. Kustomisasi warna header/menu tanpa validasi kontras — **P1**
**Bukti:** `AccountProfileController.php:90-95` hanya memvalidasi regex `^#[0-9A-Fa-f]{6}$`. Tidak ada perhitungan luminans/kontras. Sidebar memakai teks `#fff` dan `rgba(255,255,255,...)` (layout.css baris 67, 88, 100, 133, dst.). `layouts/app.blade.php:78-83` menyuntik `background: ... !important`.

**Dampak:** pengguna dapat memilih menu kuning/putih sehingga seluruh teks sidebar tak terbaca; tidak ada peringatan.

**Rekomendasi:** hitung kontras saat validasi; tolak < 4,5:1 atau tampilkan peringatan + saran warna; simpan `warna_menu_teks` turunan otomatis (hitam/putih) dan gunakan `color-mix()`/token.

#### C4. Tidak ada opsi "Ikuti sistem" — **P2**
**Bukti:** pilihan tema `terang|gelap|semi|minim` di `layouts/app.blade.php:333-338`; tidak ada `auto`/`system`, tidak ada `prefers-color-scheme`.

**Dampak:** pengguna harus memilih manual; tema gelap tidak aktif otomatis di malam hari.

**Rekomendasi:** tambah opsi "Ikuti sistem" (default), deteksi `matchMedia`, dan simpan preferensi.

#### C5. Tiga sistem warna/ikon berjalan bersamaan — **P2**
**Bukti:** token `layout.css` + override inline per peran (`--navy` merah/biru/ungu di `layouts/app.blade.php:31-46`), `landing.blade.php` punya token sendiri (`[data-theme="dark"]`), `auth-screens.css` dan `auth/status-sekolah.blade.php` punya `--bg` sendiri. Ikon: Font Awesome (seluruh bundle) + Lucide Blade (`mallardduck/blade-lucide-icons`) + emoji di toast (`layouts/app.blade.php:468`).

**Dampak:** tampilan antar-halaman tidak seragam; dua ikon dengan ketebalan/ukuran berbeda berdampingan; emoji tidak mengikuti warna teks.

**Rekomendasi:** satu design token global; Lucide untuk ikon UI, Font Awesome hanya bila perlu (subset); ganti emoji toast dengan ikon yang sama.

#### C6. Komponen bersama tidak dipakai — **P2**
**Bukti:** `components/stat-card.blade.php`, `components/info-banner.blade.php`, dan `components/data-table.blade.php` masing-masing **0 pemakaian** (`<x-stat-card`, `<x-info-banner`, `<x-data-table`), sementara markup yang sama ditulis ulang inline di dasbor dan 113 view memakai `empty-state` manual.

**Dampak:** duplikasi, perbaikan harus dilakukan di banyak tempat, kualitas antar-halaman berbeda.

**Rekomendasi:** adopsi bertahap; jadikan komponen ini satu-satunya cara render stat/tabel/banner; tambahkan tes yang mendorong penggunaannya untuk halaman baru.

---

### D. Form, validasi, dan umpan balik

#### D1. Flash `error` memakai gaya peringatan — **P0**
**Bukti:** `layouts/app.blade.php:360-363` memakai `note note-warn` + ikon segitiga untuk `session('error')`. `note-bad` hanya dipakai untuk `$errors` (baris 366).

**Dampak:** kegagalan operasi (gagal simpan, gagal kirim) tampak seperti peringatan biasa; pengguna mengabaikan.

**Rekomendasi:** gunakan `note-bad` + `role="alert"`; pertahankan `note-warn` hanya untuk peringatan.

#### D2. Error validasi tidak terhubung ke input — **P0 (aksesibilitas)**
**Bukti:** 151 `@error()` di view, tetapi 0 `aria-invalid` dan 0 `aria-describedby`. Ringkasan error global (baris 365-374) tidak memiliki `role="alert"`, dan sukses (baris 355-358) tidak memiliki `role="status"`.

**Dampak:** pengguna screen reader tidak tahu field mana yang salah dan mengapa; WCAG 3.3.1 (Error Identification) dan 1.3.1 (Info and Relationships) tidak terpenuhi.

**Rekomendasi:** komponen `x-form-field` yang otomatis menghasilkan `id`, `aria-describedby` (hint + error), `aria-invalid`, dan `@error`. Tambahkan `role="alert"` pada ringkasan error. Targetkan 100% field wajib memakainya.

#### D3. Toast tidak diumumkan dan terlalu cepat hilang — **P1**
**Bukti:** `layouts/app.blade.php:393` `<div class="toast-container" id="toastContainer"></div>` tanpa `aria-live`/`role`; toast dihapus otomatis setelah 3 detik (baris 470), tanpa pause on hover/focus dan tanpa tombol tutup.

**Dampak:** pengguna yang membaca lambat atau memakai screen reader melewatkan konfirmasi; tidak ada cara mengulang.

**Rekomendasi:** `role="status" aria-live="polite"` (error: `assertive`), durasi 5–8 detik, pause saat hover/focus, tombol tutup, maksimal 3 toast, dan tautan aksi bila relevan.

#### D4. Dua pola konfirmasi — **P1**
**Bukti:** 122 kemunculan `confirm(` (kebanyakan di `onclick`) vs 16 `simantapConfirm`. `simantapConfirm` sudah punya fokus awal, Esc, dan pengembalian fokus (baris 472-515).

**Dampak:** dialog native tidak bisa diberi konteks (nama data, dampak), tidak konsisten, dan memblokir; di beberapa browser mobile tampilannya buruk.

**Rekomendasi:** ganti seluruh `confirm()` dengan `simantapConfirm` + judul/teks spesifik ("Hapus nilai P5 Budi?"), tombol destruktif memakai `btn-danger`.

#### D5. Tidak ada pelindung perubahan belum tersimpan — **P1**
**Bukti:** `beforeunload` hanya ada di `cbt/student/exam.blade.php` dan `tryout/student/take.blade.php`; formulir panjang (perangkat ajar, input nilai, transkrip, P5) tidak memilikinya.

**Dampak:** satu klik back/refresh menghapus input panjang.

**Rekomendasi:** hook global untuk form ber-`data-dirty-guard`, simpan draf berkala (localStorage/endpoint), dan tampilkan indikator "Tersimpan otomatis".

#### D6. Aksi panjang tanpa bar aksi lengket — **P2**
**Bukti:** tombol simpan berada di akhir form; tidak ada `position: sticky` untuk footer form.

**Dampak:** pada form 20+ field pengguna harus menggulir jauh untuk menyimpan.

**Rekomendasi:** komponen `form-actions` sticky di bawah, berisi Simpan/Batal + status validasi.

#### D7. Ringkasan error dirender ad hoc di 21 view — **P2**
**Bukti:** 21 view merender `$errors->any()` dengan gaya inline sendiri (`admin/dapodik/index.blade.php`, `admin/backup/index.blade.php`, dll.), meskipun layout sudah punya ringkasan global.

**Dampak:** duplikasi, gaya berbeda, dan ringkasan bisa muncul dua kali.

**Rekomendasi:** hapus duplikat; percayakan pada layout, atau sediakan slot `form_errors`.

---

### E. Tabel, data, dan navigasi data

#### E1. Tabel tanpa semantik dan tanpa sort — **P1/P2**
**Bukti:** 0 `<th scope="col">`, 0 `<caption>`; 0 penanda `sortable`/`data-sort` di view. `x-data-table` tidak pernah dipakai.

**Dampak:** screen reader tidak mengasosiasikan header dengan sel; pengguna tidak bisa mengurutkan nilai/nama pada tabel besar.

**Rekomendasi:** tambahkan `scope="col"`, `<caption class="sr-only">`, dan sort server-side dengan indikator `aria-sort`.

#### E2. Banyak halaman memuat seluruh data — **P1**
**Bukti:** 341 `->get()` vs 36 `paginate()`. Contoh: `Admin/UserController.php:36-43` memuat semua user, semua siswa, dan semua PTK; `DataReferensiController.php:45` memuat semua PTK. Tabel lalu "dipaginasi"/difilter di klien.

**Dampak:** waktu muat dan memori membengkak seiring jumlah siswa/PTK; halaman bisa timeout pada sekolah besar.

**Rekomendasi:** paginasi server-side + filter + pencarian untuk semua daftar > 100 baris; sertakan `withQueryString()`; tampilkan "Menampilkan 1–25 dari 1.240".

#### E3. Pencarian tabel tidak terlihat dan tanpa empty state — **P2**
**Bukti:** `resources/js/app.js` punya `initTableSearch` yang menyisipkan input, tetapi tidak ada indikator jumlah hasil; tabel mentah tanpa `<x-data-table>` tidak punya baris "tidak ada hasil".

**Dampak:** pengguna mengira data hilang saat filter tidak menemukan apa pun.

**Rekomendasi:** komponen tabel dengan toolbar (cari, filter, ekspor), hasil count, dan empty state yang menjelaskan filter aktif.

#### E4. Lebar kolom dan angka tidak konsisten — **P2**
**Bukti:** `layout.css` hanya mengatur padding; tidak ada aturan `.text-end`/`tabular-nums`; angka nilai ditampilkan dengan `formatAngka` di sebagian tempat dan `number_format` di tempat lain.

**Dampak:** kolom nilai sulit dibandingkan; desimal tidak sejajar.

**Rekomendasi:** kelas `num` (`font-variant-numeric: tabular-nums; text-align:right`), satu helper format angka Indonesia, dan uji format.

---

### F. Aksesibilitas

| ID | Temuan | Bukti | Prioritas |
|---|---|---|---|
| F1 | Tidak ada `aria-current` pada menu aktif | 0 kemunculan di 383 view; `sidebar-link`, bottom nav, tab admin | P1 |
| F2 | `role="menu"` tanpa navigasi panah | `layouts/app.blade.php:304`; item hanya `<a>` | P1 |
| F3 | Palet perintah tanpa pola listbox | `components/command-palette.blade.php`: tidak ada `aria-activedescendant`, `role="option"`, focus trap, atau pengembalian fokus | P1 |
| F4 | Panel notifikasi salah pola | `aria-haspopup="true"` (baris 258) + panel `role="region"` (baris 264); fokus tidak dipindahkan | P2 |
| F5 | Overlay sidebar bukan kontrol | `<div onclick>` tanpa peran/label | P2 |
| F6 | Heading melompat | 24 `<h1>`, 61 `<h2>`, 591 `<h3>`; 8 view punya `.page-header` + `<h1>` duplikat dengan topbar | P2 |
| F7 | Tabel tanpa header scope | 0 `<th scope>` | P2 |
| F8 | Gambar tanpa dimensi | 61 `<img>`, 0 `width`/`height` | P2 |

**Yang sudah baik:** skip link (`layouts/app.blade.php`), `:focus-visible` di `app.css`, `prefers-reduced-motion`, modal konfirmasi dengan fokus awal/Esc/pengembalian fokus, label form terhubung (dijaga `KualitasAntarmukaBladeTest`), tombol ikon punya nama aksesibel, error pages 402/403/404/405/419/429/500/503 tersedia.

---

### G. Performa front-end

| ID | Temuan | Bukti | Dampak |
|---|---|---|---|
| G1 | Font Awesome penuh | `resources/js/app.js` mengimpor `@fortawesome/fontawesome-free/css/all.min.css` | ±100 KB CSS + webfont; hanya sebagian ikon dipakai |
| G2 | Gambar tanpa `lazy`/dimensi | 61 `<img>`, 2 lazy, 0 width/height | CLS dan unduhan awal berlebih |
| G3 | CSS inline per request | 76 blok `<style>` + 8 di layout | Tidak bisa di-cache; CSP harus `unsafe-inline` |
| G4 | 510 handler inline | `onclick` dll. | CSP sulit; logika tidak teruji; duplikasi |
| G5 | Data dimuat penuh | 341 `get()` | Muat lambat pada data besar (lihat E2) |
| G6 | Sidebar menghitung status saat render | `SidebarSyncStatus::latest()` di partial; `Tenant::find` di layout | Query tambahan di setiap request |

**Catatan:** `@vite` sudah memisahkan CSS per halaman (charts, KaTeX, CBT, auth), dan `prefers-reduced-motion` dihormati. Ini fondasi yang baik untuk *code splitting* lanjutan.

---

### H. Cetak dan PDF

- **H1 (P2):** 17 blok `@media print` tersebar di view + 1 di CSS; tidak ada stylesheet cetak bersama. Ukuran kertas, margin, page-break, dan kop sekolah diulang.
- **H2 (P2):** `print-color-adjust` hanya 4 kemunculan; sebagian kop/logo berwarna akan hilang saat dicetak.
- **H3 (P2):** `table { min-width:600px }` juga berlaku di konteks cetak bila tabel dibungkus `.table-wrapper`, berpotensi meluber dari A4.
- **Rekomendasi:** `resources/css/print.css` + komponen `x-print-header` (kop, logo, NPSN, alamat) dan `x-print-signature`; aturan `@page`, `break-inside: avoid`, `print-color-adjust: exact`.

---

### I. Konsistensi bahasa dan label

| Istilah | Variasi ditemukan | Rekomendasi |
|---|---|---|
| Dasbor | "Dasbor" (22), "Dashboard" (26) | "Dasbor" |
| e-Rapor | "e-Rapor" (77), "E-Rapor" (7) | "e-Rapor" di tengah kalimat, "E-Rapor" di awal label |
| Pemetaan | "Mapping Rapor", "Cek Alignment" | "Pemetaan Rapor", "Penyelarasan" |
| Transkrip | "Setting Transkrip" | "Pengaturan Transkrip" |
| P5 | "P5BK", "P5", "Projek P5" | "P5" + "Projek" (sesuai e-Rapor 2025.1) |
| Ujian | "CBT/Ujian", "Asesmen", "Tryout" | "Asesmen" sebagai payung; "CBT" dan "Tryout" sebagai jenis |
| Kapitalisasi grup | `UTAMA`, `MENU KEPSEK`, `PM: Perencanaan` | Sentence case untuk item; ALL CAPS hanya label grup, konsisten di semua peran |

**Dampak:** pengguna mencari "Dashboard" tetapi menu bernama "Dasbor"; istilah Inggris di tengah UI Indonesia menurunkan rasa produk lokal.

**Rekomendasi:** glosarium UI di `docs/` + tes label (larang istilah terlarang) + review copy sekali untuk seluruh menu.

---

## 4. Yang perlu ditambahkan (belum ada / belum memadai)

### 4.1 Komponen UI wajib
1. **`x-page-header`** — breadcrumb, judul (h1 tunggal), subjudul, aksi, metadata ("Diperbarui 12 Des 2026").
2. **`x-form-field`** — label, hint, error, `aria-describedby`, `aria-invalid`, required, input group.
3. **`x-flash`** — satu tempat untuk success/warning/error, `role` yang benar, tombol tutup.
4. **`x-toast`** — `aria-live`, pause on hover, dismiss, durasi adaptif.
5. **`x-table`** — toolbar (cari/filter/ekspor), sort, paginasi server, sticky header, mode kartu mobile, empty state.
6. **`x-empty-state`** — ikon, penjelasan, CTA (sekarang 113 pemakaian ad hoc).
7. **`x-skeleton`** — loading state untuk dasbor dan tabel.
8. **`x-confirm`** — pengganti `confirm()` native (pakai `simantapConfirm`).
9. **`x-bottom-sheet`** — menu mobile > 5 item.
10. **`x-print-header` / `x-print-signature`** — kop dan TTD cetak.

### 4.2 Fitur UX
- **Pencarian global** (siswa, guru, kelas, dokumen) di samping pencarian menu.
- **Menu favorit/pin** dan **"terakhir dibuka"** di sidebar.
- **Pusat tugas** per peran ("Nilai belum lengkap", "Rapor siap cetak", "P5 belum dinilai") — perluas checklist rapor yang sudah ada.
- **Mode "fokus"** untuk input nilai (sembunyikan sidebar/topbar).
- **Autosave + draf** untuk form panjang.
- **Indikator koneksi/offline** untuk input nilai di lab yang jaringan fluktuatif.
- **Pemilih tahun ajaran/semester** yang konsisten di topbar (sekarang hanya label).
- **Unduh template & impor** yang seragam (sudah ada untuk P5; jadikan pola umum).
- **Halaman "Apa yang baru"** untuk menandai fitur parity e-Rapor.

### 4.3 Infrastruktur UI
- **Design token** (`tokens.css`) dan dokumentasi singkat komponen.
- **Konfigurasi navigasi terpusat** + `NavigationRepository`.
- **CSP** (report-only → enforce) setelah handler inline dihapus.
- **Audit kontras otomatis** (mis. axe pada halaman utama) di CI.
- **Baseline tes** untuk inline style/hex agar tidak bertambah.

---

## 5. Rencana perbaikan bertahap

### Sprint 0 — Quick wins (1–2 hari)
| # | Aksi | Dampak |
|---|---|---|
| 1 | Flash error → `note-bad` + `role="alert"` | Kesalahan terlihat sebagai kesalahan |
| 2 | `role="status"`/`aria-live` pada flash sukses & toast | Screen reader tidak melewatkan konfirmasi |
| 3 | Hapus `array_slice` bottom nav; masukkan e-Rapor untuk admin | Alur utama terjangkau di ponsel |
| 4 | Ganti label "Dashboard" → "Dasbor" (kepsek, bottom nav) | Konsistensi |
| 5 | Perbaiki `ucwords(strtolower())` untuk akronim | Label benar |
| 6 | `aria-current="page"` pada sidebar/tab/bottom nav | Orientasi |
| 7 | Hapus `.page-header` duplikat di 8 view kelas-digital | Satu h1 per halaman |
| 8 | Esc menutup sidebar + kunci scroll + kembalikan fokus | Mobile/keyboard |
| 9 | `meta theme-color` mengikuti tema | Chrome mobile selaras |
| 10 | `min-width` tabel hanya untuk `table-wide` | Tidak ada scroll sia-sia |

**Status implementasi (14 Des 2026): 10/10 selesai.**
- Bottom nav admin kini: Dasbor, e-Rapor, Presensi, Siswa, Menu (maksimal 5; CBT/Dapodik lewat drawer).
- Delapan `.page-header` Kelas Digital diganti `.page-toolbar`; judul hanya dirender sekali oleh topbar dan aksi/deskripsi tetap tersedia.
- Sidebar mobile: Esc menutup, scroll halaman terkunci, fokus kembali ke tombol pemicu, dan Tab berputar di dalam drawer.
- `theme-color` mengikuti `warna_header` pengguna, tema gelap, atau warna peran.
- `min-width: 600px` diterapkan otomatis hanya pada tabel dengan ≥ 5 kolom (`:has(tr > :nth-child(5))`).
- Regression: `KelasDigitalTest`, `KualitasAntarmukaBladeTest`, `AdminMenuTest`, `MenuAuditTest`, `MenuInventoryTest`, `MenuNavigationRegressionTest`, `Gelombang7MenuAndValidationTest`, `AllRolesPagesAndFormsAuditTest`, `LandingPageFlagsTest` — 66 tes hijau; cek mobile Playwright 19/19 lolos.

### Sprint 1 — Navigasi & IA (1 minggu)
1. Konfigurasi menu terpusat untuk 7 peran; satu renderer untuk sidebar/tab/bottom nav/palet.
2. Restrukturisasi tab admin: **Beranda | e-Rapor | Asesmen | Data & Pengaturan**.
3. Satukan P5 (lama + parity) dan pindahkan dari "Pengaturan Cetak".
4. Ubah tab `setup` menjadi hub 6–8 kategori.
5. Tes kontrak menu: rute ada, tidak ada duplikat domain, jumlah item per tab ≤ 20, bottom nav ≤ 5.
6. Hapus/redirect 29 rute tanpa pintu masuk yang legacy.

### Sprint 2 — Design system & tema (2 minggu)
1. `tokens.css` lengkap; hapus hex dari 20 view terpanas (dashboard admin, Dapodik, presensi, users, TKA).
2. Override tema gelap berbasis token + audit kontras halaman utama.
3. Validasi kontras warna kustom header/menu.
4. Adopsi `x-page-header`, `x-flash`, `x-form-field`, `x-table`, `x-empty-state`.
5. Baseline tes: jumlah `style=`/hex tidak boleh bertambah.

### Sprint 3 — Mobile, form, dan aksesibilitas (2 minggu)
1. Bottom sheet "Lainnya"; sidebar inert/focus trap/scroll lock.
2. Mode kartu tabel < 640 px; sticky form actions; dirty guard; autosave.
3. Ganti seluruh `confirm()` native; toast dengan kontrol.
4. Perbaiki `role="menu"`, palet perintah (listbox + `aria-activedescendant`), panel notifikasi.
5. Audit keyboard & screen reader pada 10 alur utama (login, dasbor, input nilai, cetak rapor, P5, presensi, users, transkrip, kelulusan, pengaturan).

---

## 6. Guardrail dan tes yang disarankan

1. **`MenuContractTest`** — setiap `route` di konfigurasi navigasi ada; tidak ada duplikat dalam satu peran; item per tab ≤ batas; semua tautan mengembalikan 200 untuk peran terkait.
2. **`BladeStyleBaselineTest`** — catat jumlah `style=` dan hex per berkas; gagal bila bertambah.
3. **`A11yStaticTest`** — `@error` wajib berpasangan `aria-describedby`; `role="menu"` wajib punya item `menuitem`; setiap `<table>` punya `scope`; setiap halaman punya tepat satu `<h1>`.
4. **`UiSmokeTest`** — render 20 halaman utama untuk 7 peran, pastikan tidak ada error dan tidak ada teks "Undefined"/"Route not defined".
5. **Audit kontras** — jalankan axe/Pa11y pada halaman dasbor, tabel, form, dan cetak; simpan laporan di CI.
6. **Telemetri menu** — `menu.telemetry` sudah ada; gunakan untuk menghapus menu yang tidak pernah diklik setelah 30 hari.

---

## 7. Lampiran — peta bukti

| Berkas | Baris penting |
|---|---|
| `resources/views/layouts/app.blade.php` | 27 `theme-color`; 31-46 brand per peran; 50-58 tema gelap; 100 padding 88px; 258 aria-haspopup; 264 role region; 304 role menu; 335 pilihan tema; 352-374 flash; 393 toast container; 396 `toggleSidebar`; 452 Esc; 468 emoji toast; 472 `simantapConfirm` |
| `resources/views/admin/partials/sidebar.blade.php` | 47 grup cetak; 56-59 P5 ganda; 62 transkrip; 84 CBT; 99 TKA; 112 tab setup (40 rute) |
| `resources/views/components/mobile-bottom-nav.blade.php` | 33 "Dashboard"; 50 "Dasbor"; 64 `array_slice` |
| `resources/views/components/admin-tabs.blade.php` | 48 `role="navigation"`; 60-115 CSS inline; 64 `#FFFFFF` |
| `resources/views/components/admin-menu.blade.php` | 22 `ucwords(strtolower())` |
| `resources/views/components/command-palette.blade.php` | dialog tanpa listbox/activedescendant; item `<a>`; `onclick` overlay |
| `resources/views/components/data-table.blade.php` | komponen ada, 0 pemakaian |
| `resources/css/layout.css` | 649 `min-width:600px`; 450-451 off-canvas |
| `resources/css/app.css` | 425-470 bottom nav; 436 `#FFFFFF` |
| `app/helpers.php` | 258-270 `activeAdminTab()` memetakan dasbor → `setup` |
| `app/Http/Controllers/Admin/UserController.php` | 36-43 `get()` massal |
| `storage/logs/menu-inventory.md` | 194 entri; 29 rute tanpa pintu masuk; matriks per peran |

---

## 8. Kesimpulan

Kelengkapan fungsi e-Rapor sudah tinggi, tetapi **pengalaman pengguna belum mengimbangi kelengkapan itu**. Tiga perbaikan dengan rasio dampak/biaya terbaik adalah:

1. **Rapikan menu** (satu konfigurasi, hub untuk 40 item setup, satukan P5).
2. **Perbaiki sinyal error dan aksesibilitas form** (satu komponen field + flash).
3. **Benahi mobile** (bottom nav yang relevan + sidebar yang benar-benar modal).

Ketiganya bisa dimulai tanpa menunggu refactor besar dan akan langsung menurunkan kebingungan serta kesalahan input.
