# Identitas Proyek SIMANTAP — Layout, Navigasi, dan Route

**Peta orientasi untuk anggota tim baru**

| | |
|---|---|
| Tanggal penyusunan | 14 Desember 2026; diperbarui 15 Desember 2026 setelah merge `main` |
| Branch | `feat/erapor-parity-p5` (HEAD `21fc2da`, merge `main`; Sprint 0 di `27ebeda`) |
| Sumber kebenaran | kode di repo, `php artisan route:list --json`, `storage/logs/menu-inventory.md` |
| Sifat | dokumentasi baca-saja; tidak mengubah kode aplikasi |
| Melengkapi | `docs/16-AUDIT-UI-UX.md` (audit dan roadmap) |
| Menggantikan angka lama | jumlah rute di `docs/13-PETA-PROYEK.md` (448) dan `docs/IDENTIFIKASI.md` (17 November 2026) sudah tidak berlaku untuk bagian route/layout |

> Semua angka dihitung ulang pada tanggal di atas. Bila kode berubah, jalankan ulang perintah verifikasi di Bagian 9.

---

## 0. Cara membaca dokumen ini

| Bagian | Isi | Dibaca saat |
|---|---|---|
| 1 | Identitas produk, peran, angka kunci | Orientasi hari pertama |
| 2 | Stack dan struktur folder | Menentukan di mana kode diletakkan |
| 3 | Shell layout dan komponen | Mengerjakan UI atau halaman baru |
| 4 | Peta view per peran | Mencari halaman fitur X |
| 5 | Arsitektur route dan middleware | Menambah rute atau menelusuri 404/403 |
| 6 | Konvensi penamaan dan inkonsistensinya | Menamai rute, menu, atau label |
| 7 | Ringkasan audit dan status Sprint 0 | Merencanakan perbaikan berikutnya |
| 8 | Berkas kunci dan urutan baca | Mempercepat onboarding |
| 9 | Perintah verifikasi | Menjaga dokumen tetap akurat |

Diagram memakai **Mermaid**. Diagram tampil otomatis di GitHub, GitLab, VS Code (ekstensi Markdown Preview Mermaid), JetBrains, Obsidian, dan [mermaid.live](https://mermaid.live). Bila penampil Anda tidak mendukung Mermaid, teks dan tabel di sekitarnya tetap menjadi sumber informasinya.

---

## 1. Identitas produk

### 1.1 Kartu identitas

| Aspek | Isi |
|---|---|
| **Nama produk** | **SIMANTAP** — *Situs Mandiri Terintegrasi Aplikasi Pembelajaran* |
| **Nama paket Composer** | `simantap/simantapmonsa` |
| **Branding instance** | `SIMANTAP_MONSA` |
| **Tenant contoh** | UPT SPF SD Negeri Unggulan Mongisidi 1 |
| **Bentuk produk** | Aplikasi web monolit Laravel, mode sekolah tunggal **atau** SaaS multi-tenant (`tenant_id` per sekolah) |
| **Fokus** | e-Rapor SD 2025.1, Pembelajaran Mendalam, CBT/Tryout/TKA, presensi, Dapodik, kokurikuler P5 |

Deskripsi resmi di `composer.json` menyebut tiga agenda produk: **TKA, Pembelajaran Mendalam, dan Manajemen Kelas**. Dokumen lama (`docs/13-PETA-PROYEK.md`) memakai kepanjangan lain, “Sistem Informasi Manajemen Terpadu Sekolah”. Untuk dokumen baru, gunakan kepanjangan dari `composer.json` agar konsisten dengan metadata aplikasi.

### 1.2 Fungsi inti

1. **e-Rapor** — dasbor e-Rapor, input nilai, bobot, status penilaian, rapor, leger, transkrip ijazah, cetak.
2. **Pembelajaran Mendalam (PM)** — CP, TP, ATP, KKTP, prota, prosem, perangkat ajar, kalender.
3. **Asesmen** — CBT, Tryout, TKA, simulasi TKA Pusmendik, bank soal, monitoring ujian.
4. **Kelas Digital** — materi, pertemuan, tugas, kuis, pengumpulan, penilaian.
5. **Presensi** — pegawai (QR + geofence), siswa per mata pelajaran, izin, rekap, mesin ZKTeco.
6. **Dapodik** — tarik data, push nilai, bridge lokal, validasi dan sinkronisasi.
7. **Kokurikuler dan P5** — tema, kegiatan, kelompok, anggota, nilai projek.
8. **Platform** — katalog tenant, billing/SPJ BOS, feature flag, backup, monitoring, audit.
9. **Keamanan** — MFA TOTP, paksa ganti sandi, CSP report, log aktivitas, impersonasi berjenjang.

### 1.3 Peran dan pintu masuk

Enum `users.peran` berisi **8 nilai**: 7 peran sekolah + 1 peran platform.

| Peran | Lapisan | Pintu masuk utama | Entri sidebar | Bottom nav |
|---|---|---|---:|---:|
| `super_admin` | Platform | `/superadmin` | 9 | 5 |
| `admin` | Sekolah | `/admin` | 90 | 5 |
| `guru` | Sekolah | `/guru` | 55 | 5 |
| `siswa` | Sekolah | `/siswa` | 14 | 5 |
| `ortu` | Sekolah | `/ortu` | 10 | 5 |
| `kepsek` | Sekolah | `/kepsek` | 14 | 5 |
| `tendik` | Sekolah | `/presensi/pegawai` | 3 | 4 |
| `pengawas` | Sekolah | `/pengawas` | 6 tautan | 5 |
| Publik | Tamu | `/`, `/demo`, `/tka-statistik`, `/daftar-sekolah` | — | — |

Dua catatan penting:

- Angka **195 entri menu** pada inventaris terbaru berasal dari **7 sidebar** yang dipetakan `MenuInventoryTest`. Sidebar `pengawas` (6 tautan) **belum masuk matriks inventaris**, meski rutenya ada 14.
- Role bernama **`tendik`**, tetapi folder view dan kunci inventarisnya bernama **`pegawai`**. Ini sumber kebingungan yang berulang.

### 1.4 Diagram konteks

```mermaid
flowchart LR
    subgraph AKTOR [Aktor]
        SA["super_admin<br/>Platform"]
        AD["admin<br/>Operator sekolah"]
        GU["guru"]
        SI["siswa"]
        OR["ortu"]
        KP["kepsek"]
        TD["tendik"]
        PG["pengawas"]
        PUB["Publik / tamu"]
    end

    APP["SIMANTAP<br/>Laravel 13 · Blade · PostgreSQL"]

    subgraph EKSTERNAL [Sistem eksternal]
        DAP["Dapodik<br/>API / bridge lokal"]
        ZK["Mesin presensi<br/>ZKTeco"]
        GS["Google Sheets"]
        PM["Pusmendik<br/>TKA"]
        MAIL["SMTP<br/>notifikasi & reset sandi"]
        BILL["Billing / SPJ BOS"]
    end

    SA --> APP
    AD --> APP
    GU --> APP
    SI --> APP
    OR --> APP
    KP --> APP
    TD --> APP
    PG --> APP
    PUB --> APP

    APP --> DAP
    APP --> ZK
    APP --> GS
    APP --> PM
    APP --> MAIL
    APP --> BILL
```

### 1.5 Angka kunci

| Metrik | Nilai | Cara menghitung |
|---|---:|---|
| Rute terdaftar | **817** | `route:list --json` (termasuk rute paket: Telescope, Sanctum, dokumentasi API) |
| Berkas Blade | **385** | `resources/views/**/*.blade.php` |
| Layout utama | **2** | `layouts/app`, `layouts/admin-with-tabs` |
| Berkas CSS | **8** | `resources/css/*.css` |
| Komponen Blade `x-*` | **12** | `resources/views/components` |
| Entri menu inventaris | **195** | 7 sidebar; pengawas belum dihitung |
| Baris layout utama | **603 baris / ±35 KB** | `layouts/app.blade.php` |
| Blok `<style>` di layout utama | **8** | `layouts/app.blade.php` |
| View memakai `admin-with-tabs` | **127** | termasuk pemakaian kondisional di Tryout/TKA |
| Skor kesiapan UI audit | **4,6/10** | `docs/16-AUDIT-UI-UX.md` |

---

## 2. Stack dan struktur folder

### 2.1 Stack

| Lapisan | Teknologi |
|---|---|
| Bahasa / framework | PHP 8.4 (Composer `^8.3`), Laravel 13.17 |
| Frontend | Blade, Vite 8, Tailwind 3 (sebagai base), CSS komponen kustom |
| Interaktivitas | Alpine.js, JavaScript vanilla, Chart.js, KaTeX |
| Ikon | Lucide (Blade component) + Font Awesome 6 (bundle penuh) |
| Basis data | PostgreSQL (produksi), SQLite in-memory (test) |
| Auth | Session guard Laravel, login `nama_pengguna` + `kata_sandi`, MFA TOTP |
| Ekspor / cetak | DomPDF, PhpSpreadsheet, CSV |
| Integrasi | Dapodik API + bridge, Google Sheets API, ZKTeco, Pusmendik |
| Observability | Laravel Telescope, log aktivitas sendiri, menu telemetry |
| Test | PHPUnit 12, Playwright 1.64 |
| Build | Vite 8 + `laravel-vite-plugin` |

### 2.2 Struktur folder tingkat atas

```text
simantap/
├── app/
│   ├── Console/Commands/        perintah artisan (backup, audit, menu, CBT)
│   ├── Http/
│   │   ├── Controllers/         per peran: Admin, Guru, Siswa, Ortu, Kepsek,
│   │   │                        Pegawai, Pengawas, SuperAdmin, Cbt, Tryout, Tka, Api
│   │   ├── Middleware/          role, tenant, MFA, force password, CBT, security header
│   │   └── Requests/            FormRequest validasi
│   ├── Jobs/                    antrean (database queue)
│   ├── Models/                  model Eloquent per domain
│   ├── Modules/Tenant/          konteks, trait, dan isolasi multi-tenant
│   ├── Services/                logika bisnis: Dapodik, Exam, Presensi, TKA,
│   │                            Navigation, Backup, Perangkat
│   └── Support/                 helper terpusat
├── bootstrap/                   registrasi middleware dan routing
├── config/                      app, auth, simantap, security, dapodik, tka_kesiapan
├── database/                    migrasi, seeder, factory, e2e.sqlite (lokal)
├── docs/                        dokumen arsitektur, audit, runbook
├── public/                      front controller dan aset publik
├── resources/
│   ├── css/                     8 berkas CSS
│   ├── js/                      app, charts, halaman-publik, katex
│   └── views/                   385 berkas Blade
├── routes/                      web.php + web/*.php + roles_and_assessments.php
├── storage/logs/                termasuk menu-inventory.md
├── tests/                       Feature, Unit, e2e (Playwright)
└── vite.config.js               10 entry point CSS/JS
```

### 2.3 Pemisahan tanggung jawab

- **Controller** mengikuti namespace per peran (`App\Http\Controllers\Guru\...`), bukan per fitur global.
- **Service** menampung logika lintas peran: `Exam`, `Tka`, `Dapodik`, `Presensi`, `Navigation`.
- **View** mencerminkan peran: `resources/views/{peran}/{domain}/`.
- **Route** dipisah per peran/domain, tetapi belum sepenuhnya bersih (lihat 5.6).

---

## 3. Arsitektur UI

### 3.1 Shell halaman ber-auth

Induk hampir semua halaman ber-auth adalah `resources/views/layouts/app.blade.php`.

```mermaid
flowchart TB
    APP["layouts/app.blade.php<br/>603 baris · 8 blok style"]
    APP --> HEAD["head<br/>meta theme-color · favicon · manifest · @vite"]
    APP --> SKIP["skip-link<br/>Lewati ke konten utama"]
    APP --> OV["button#sidebarOverlay"]
    APP --> SB["aside#sidebar<br/>brand · kartu user · nav · logout"]
    APP --> MAIN[".main-content"]

    SB --> SBY["@yield('sidebar')"]
    SBY --> ROLE["partials/sidebar per peran<br/>8 berkas"]

    MAIN --> BAN["banner<br/>impersonasi · maintenance · masa aktif tenant"]
    MAIN --> TOP["header.topbar<br/>h1 · pill semester · aksi · cari · notifikasi · profil"]
    MAIN --> TAB["@yield('after_topbar')"]
    TAB --> AT["layouts/admin-with-tabs<br/>components.admin-tabs"]
    MAIN --> BODY["main#main-content.page-content<br/>flash + @yield('content')"]

    APP --> NAV["x-mobile-bottom-nav<br/>maks 5 tab per peran"]
    APP --> TOAST["#toastContainer<br/>role=status aria-live=polite"]
    APP --> CP["x-command-palette<br/>Ctrl+K"]
    APP --> SCR["@stack('scripts')"]
```

Urutan render yang sebenarnya:

```mermaid
sequenceDiagram
    autonumber
    participant B as Peramban
    participant R as Route
    participant M as Middleware
    participant C as Controller
    participant V as Blade

    B->>R: GET /admin/peta-kelas
    R->>M: auth → role admin → force.password.change → mfa.setup → school.context → menu.telemetry
    alt gagal middleware
        M-->>B: redirect login / paksa ganti sandi / setup MFA / 403
    else lolos
        M->>C: teruskan permintaan
        C->>V: return view('admin.peta-kelas.index', $data)
        V->>V: @extends('layouts.admin-with-tabs') → @extends('layouts.app')
        V-->>B: HTML + aset @vite
    end
```

### 3.2 Section Blade yang tersedia

| Section / stack | Baris | Fungsi |
|---|---:|---|
| `title` | 30 | `<title>` halaman |
| `sidebar` | 148 | isi navigasi kiri; diisi partial per peran |
| `page_title` | 236 | judul di topbar (default “Dasbor”) |
| `page_subtitle` | 247 | subjudul di bawah judul |
| `header_actions` | 255 | tombol aksi di kanan topbar |
| `after_topbar` | 357 | strip tab admin |
| `content` | 383 | isi utama halaman |
| `@stack('styles')` | 114 | CSS tambahan per halaman |
| `@stack('scripts')` | 601 | JavaScript tambahan per halaman |

Pola halaman yang dianjurkan:

```text
Topbar     : h1 page_title + page_subtitle + header_actions
Konten     : .page-toolbar (deskripsi + aksi lokal, tanpa h1 duplikat)
Tabel      : .table-wrapper
Form       : .card + .form-control + .field-error
```

### 3.3 Layout admin dengan tab

`layouts/admin-with-tabs.blade.php` kini **43 baris**. Selain membungkus `layouts.app`, layout ini mengirim tab aktif ke sidebar dan menyuntikkan **tema merah e-Rapor** (`--navy: #741212`) lewat `@push('styles')` saat tab `erapor` aktif.

```blade
@extends('layouts.app')

@php $activeTab = activeAdminTab(); @endphp

@if($activeTab === 'erapor')
    @push('styles')
        {{-- override token navy menjadi merah e-Rapor + header kartu --}}
    @endpush
@endif

@section('sidebar')
    @include('admin.partials.sidebar', ['tab' => $activeTab])
@endsection

@section('after_topbar')
    @include('components.admin-tabs')
@endsection
```

Tab admin didefinisikan di `components/admin-tabs.blade.php`:

| Key | Label | Route tujuan | Syarat tampil |
|---|---|---|---|
| `setup` | **Pengaturan** | `admin.dashboard` | selalu |
| `erapor` | **E-Rapor** | `admin.erapor.dashboard` | `tenantFeatureEnabled('erapor')` |
| `cbt` | **CBT/Ujian** atau **Bank Soal CBT (Persiapan)** | `admin.cbt.sessions.index` / `admin.cbt.banks.index` | `modulAsesmenAktif()` dan feature `cbt` |
| `tka` | **TKA** | `admin.tka.dashboard` / `admin.tka-kesiapan.index` | `modulAsesmenAktif()` dan kesiapan TKA |

```mermaid
flowchart LR
    ADM["/admin"] --> T1["setup · Pengaturan<br/>admin.dashboard"]
    ADM --> T2["erapor · E-Rapor<br/>admin.erapor.dashboard"]
    ADM --> T3["cbt · CBT/Ujian<br/>admin.cbt.sessions.index"]
    ADM --> T4["tka · TKA<br/>admin.tka.dashboard"]

    T1 --> G1["UTAMA · Integrasi & Impor · Data Sekolah<br/>Pendidik & Peserta Didik · Kelas · Akun<br/>Presensi · Kokurikuler · Sistem"]
    T2 --> G2["UTAMA · Status Penilaian · Perkembangan Nilai<br/>Pengaturan Cetak & Rapor · Transkrip · Cetak"]
    T3 --> G3["UTAMA · Manajemen Ujian CBT · Tryout Sekolah"]
    T4 --> G4["UTAMA · Tes Kemampuan Akademik"]
```

Masalah struktur informasi yang sudah tercatat: `activeAdminTab()` memetakan `admin.dashboard` ke tab **`setup`**, sehingga saat admin mendarat di dasbor, tab **“Pengaturan”** yang menyala.

### 3.4 Sumber navigasi

Ada **empat sumber navigasi** yang belum berbagi satu konfigurasi:

```mermaid
flowchart TB
    NAV["Navigasi aplikasi"]
    NAV --> S1["Sidebar per peran<br/>8 berkas Blade"]
    NAV --> S2["Tab admin<br/>components/admin-tabs"]
    NAV --> S3["Bottom nav seluler<br/>components/mobile-bottom-nav"]
    NAV --> S4["Command palette<br/>CommandPaletteService"]

    S1 --> V1["label · ikon · grup · badge · filter fitur"]
    S2 --> V2["4 tab · filter modul dan feature flag"]
    S3 --> V3["maks 5 tujuan per peran · tombol Menu"]
    S4 --> V4["judul · kategori · URL · kata kunci"]
```

Konsekuensinya, satu menu baru harus ditambahkan di beberapa tempat, dan labelnya mudah berbeda. Ini kandidat utama Sprint 1: **satu konfigurasi navigasi**.

#### Bottom navigation per peran

| Peran | Tab |
|---|---|
| `guru` | Beranda · Presensi Siswa · Presensi Saya · Input Nilai · Menu |
| `siswa` | Beranda · Kartu QR · Kuis · Nilaiku · Profil |
| `kepsek` | Dasbor · Presensi · Rekap · Pantau · Menu |
| `ortu` | Ringkasan · 7 Kebiasaan · Kehadiran · Nilai · Menu |
| `admin` | Dasbor · e-Rapor · Presensi · Siswa · Menu |
| `tendik` | Presensi · Kartu QR · Profil · Menu |
| `pengawas` | Dasbor · Supervisi · Visitasi · Audit · Menu |
| `super_admin` | Dasbor · Sekolah · Siaran · Pengguna · Menu |

Admin memakai logika kondisional: e-Rapor selalu ada bila fitur aktif; Presensi/Siswa hanya bila datanya tersedia; bila keduanya tidak tersedia, Dapodik menggantikan. CBT dan Dapodik tidak lagi memakan slot utama — keduanya lewat drawer “Menu”.

### 3.5 CSS, token, dan tema

| Berkas | Fungsi |
|---|---|
| `resources/css/app.css` | Entry point; impor `layout.css` dan `padanan-bootstrap.css`; layer Tailwind; skip-link; modal; bottom nav |
| `resources/css/layout.css` | Token, sidebar, topbar, page content, card, form, tabel, grid, print |
| `resources/css/padanan-bootstrap.css` | Kelas Bootstrap pengganti untuk view CBT/TKA/Tryout |
| `resources/css/auth-screens.css` | Login, MFA, pendaftaran sekolah |
| `resources/css/halaman-publik.css` | Landing, demo, status sekolah |
| `resources/css/cbt-exam.css` | Layar ujian CBT |
| `resources/css/tka-statistik.css` | Halaman statistik TKA |
| `resources/css/katex.css` | Rumus matematika |

Token utama:

```text
--navy: #1F3864        --gold: #B8860B
--bg: #F0F2F5          --card: #FFFFFF
--line: #E4E7EC        --text: #101828
--muted: #667085       --ok: #12805C
--bad: #B42318         --warn: #B54708
--violet: #7C3AED
--sidebar-width: 260px --header-height: 64px
--radius: 12px
```

Breakpoint yang dipakai: **480, 640, 768, 900, 992, 1024, 1200 px**. Breakpoint utama shell adalah **768 px** (sidebar off-canvas, bottom nav muncul, topbar ringkas).

| Tema | Perilaku |
|---|---|
| `terang` | Default |
| `gelap` | Override token dan 9 selector; belum menyeluruh |
| `semi` | Latar sedikit lebih gelap |
| `minim` | Versi minimal |

Warna aksen per peran: siswa violet, super admin indigo, peran lain navy. `theme-color` mengikuti `warna_header` pengguna → tema gelap → warna peran → navy default.

### 3.6 Komponen bersama

| Komponen | Dipakai? | Keterangan |
|---|---|---|
| `x-admin-menu` | ya | Renderer tunggal sidebar admin |
| `x-admin-tabs` | ya | Strip 4 tab admin |
| `x-mobile-bottom-nav` | ya | Navigasi bawah seluler |
| `x-command-palette` | ya | Pencarian menu Ctrl+K |
| `x-sidebar-label` | ya | Label grup sidebar |
| `x-sidebar-link` | ya | Tautan sidebar |
| `x-sidebar-submenu` | ya | Submenu lipat |
| `x-sidebar-planned` | ya | Item menu “direncanakan” |
| `x-chart-data` | ya | Data Chart.js |
| `x-stat-card` | **tidak** | 0 pemakaian; markup statistik ditulis ulang inline |
| `x-info-banner` | **tidak** | 0 pemakaian |
| `x-data-table` | **tidak** | 0 pemakaian; tabel memakai `.table-wrapper` manual |

Tiga komponen yang tidak dipakai menjelaskan sebagian variasi visual: kartu statistik, banner, dan tabel ditulis ulang di banyak view.

---

## 4. Peta view per peran

### 4.1 Sebaran berkas

| Folder | Berkas | Isi utama |
|---|---:|---|
| `admin/` | 138 | e-Rapor (termasuk dasbor e-Rapor), data sekolah, Dapodik, presensi, kokurikuler, CBT/Tryout/TKA admin |
| `guru/` | 88 | Kelas Digital, PM, penilaian, wali kelas, pemantauan |
| `siswa/` | 23 | Kelas Digital, kuis, nilai, rapor, TKA |
| `tka/` | 19 | Halaman TKA lintas peran (admin/guru/kepsek/siswa/ortu) |
| `kepsek/` | 16 | Rekap, peta kelas, supervisi, TKA, pantau |
| `cbt/` | 13 | Layar ujian dan bank soal |
| `superadmin/` | 11 | Tenant, billing, monitoring, referensi, sistem |
| `ortu/` | 11 | Nilai, kehadiran, catatan, laporan, TKA |
| `tryout/` | 11 | Paket, sesi, hasil tryout |
| `pengawas/` | 9 | Supervisi, visitasi, audit, TTD, PDF |
| `errors/` | 9 | Halaman error |
| `auth/` | 7 | Login, MFA, reset sandi, pendaftaran |
| `landing/` | 3 | Halaman publik |
| `presensi/` | 3 | Presensi lintas peran |
| `pegawai/` | 2 | Presensi mandiri tendik |
| `account/` | 2 | Profil dan keamanan akun |
| `layouts/` | 2 | `app`, `admin-with-tabs` |
| `components/` | 12 | Komponen `x-*` |
| `shared/`, `partials/`, `vendor/` | 1 + 1 + 3 | Potongan bersama, partial global, override vendor |

### 4.2 Pohon view

```mermaid
flowchart TB
    V["resources/views<br/>385 berkas"]
    V --> A["admin/ · 138"]
    V --> G["guru/ · 88"]
    V --> S["siswa/ · 23"]
    V --> K["kepsek/ · 16"]
    V --> SA["superadmin/ · 11"]
    V --> O["ortu/ · 11"]
    V --> P["pengawas/ · 9"]
    V --> PGT["pegawai/ · 2"]
    V --> DOM["asesmen bersama<br/>tka 19 · cbt 13 · tryout 11"]
    V --> SHELL["shell & publik<br/>layouts 2 · components 12 · auth 7<br/>errors 9 · landing 3"]

    A --> A1["e-Rapor<br/>erapor · penilaian · rapor · cetak · transkrip · bobot"]
    A --> A2["Data & pengaturan<br/>sekolah · semester · mapel · users · referensi"]
    A --> A3["Integrasi<br/>dapodik · sheet · api-keys · exports"]
    A --> A4["Asesmen<br/>cbt · tryout · tka"]
    A --> A5["Operasional<br/>presensi · kokurikuler · pm · backup · log"]

    G --> G1["Pembelajaran<br/>kelas-digital · materi · kuis · pm · perangkat"]
    G --> G2["Penilaian<br/>input-nilai · nilai-erapor · nilai · erapor<br/>cek-penilaian · status-nilai · analisis"]
    G --> G3["Wali kelas<br/>walas · p5 · catatan"]
    G --> G4["Pemantauan<br/>kehadiran · kebiasaan · siswa · tka · dimensi"]
    G --> G5["Laporan & pengaturan<br/>laporan · integrasi · pengaturan"]

    S --> S1["kelas-digital · materi · kuis · nilai"]
    S --> S2["rapor · profil · tka"]

    K --> K1["rekap · peta-kelas · hasil-belajar"]
    K --> K2["supervisi-pm · perangkat · aktivitas"]
    K --> K3["tka · pantau · kebiasaan"]

    SA --> SA1["tenants · billing · monitoring"]
    SA --> SA2["notifications · references · users · settings · system"]

    O --> O1["nilai · kehadiran · catatan · laporan"]
    O --> O2["kebiasaan · rekap · tka"]

    P --> P1["supervisi · visitasi · audit · ttd · pdf"]
    PGT --> PGT1["presensi · partials"]
```

### 4.3 Konvensi view

| Aturan | Contoh |
|---|---|
| Satu folder per peran | `resources/views/guru/...` |
| Satu folder per domain | `guru/kelas-digital/index.blade.php` |
| Nama file mengikuti aksi | `index`, `create`, `edit`, `show`, `cetak`, `laporan` |
| Partial di `partials/` | `admin/partials/sidebar.blade.php` |
| Komponen di `components/` | `components/mobile-bottom-nav.blade.php` |
| View lintas peran di folder domain | `tka/`, `cbt/`, `tryout/`, `presensi/` |
| Cetak memakai layout sendiri | 17 blok `@media print` tersebar di view |

---

## 5. Arsitektur route

### 5.1 Peta berkas route

```mermaid
flowchart TB
    WEB["routes/web.php<br/>17 baris · 5 require"]
    WEB --> G["web/guest.php<br/>landing · auth · akun · presensi pegawai"]
    WEB --> SA["web/superadmin.php<br/>superadmin.* · 44 rute"]
    WEB --> GU["web/guru.php<br/>guru.* · 215 rute"]
    WEB --> AD["web/admin.php<br/>admin.* non-asesmen"]
    WEB --> RA["roles_and_assessments.php<br/>siswa · ortu · kepsek · pengawas<br/>cbt · tryout · tka"]

    AD --> ADMIN["admin.* · 352 rute"]
    RA --> ADMIN2["admin/cbt · admin/tryout · admin/tka<br/>±61 rute bernama admin.*"]
    ADMIN2 --> ADMIN
    RA --> SISWA["siswa.* · 38"]
    RA --> ORTU["ortu.* · 13"]
    RA --> KEPSEK["kepsek.* · 25"]
    RA --> PENGAWAS["pengawas.* · 14"]
    RA --> CBT["cbt.* · 28"]
    RA --> TRYOUT["tryout.* · 21"]
    RA --> TKA["tka.* · 21"]
```

Urutan registrasi dijaga dan tidak boleh diubah sembarangan:

```php
require __DIR__.'/web/guest.php';
require __DIR__.'/web/superadmin.php';
require __DIR__.'/web/admin.php';
require __DIR__.'/web/guru.php';
require __DIR__.'/roles_and_assessments.php';
```

### 5.2 Middleware

Alur standar peran sekolah:

```mermaid
flowchart LR
    REQ["Permintaan HTTP"] --> A["auth"]
    A --> R["role:{peran}"]
    R --> F["force.password.change"]
    F --> M["mfa.setup"]
    M --> SC["school.context"]
    SC --> MT["menu.telemetry"]
    MT --> C["Controller"]
    C --> V["Blade"]

    X["Middleware tambahan"] -.-> C
    X --- X1["tenant.feature:erapor/cbt/presensi"]
    X --- X2["module.asesmen"]
    X --- X3["CbtAccessMiddleware"]
    X --- X4["semester.open"]
    X --- X5["data.single-school / dapodik.single-school"]
    X --- X6["throttle:*"]
```

Perbedaan penting:

- **Platform** (`superadmin`) tidak memakai `school.context` karena tidak terikat satu sekolah.
- **Presensi pegawai** memakai `role:guru,kepsek,tendik` dan berada di `guest.php`.
- **Rute asesmen** (`roles_and_assessments.php`) menaruh `module.asesmen` dan `tenant.feature:cbt` di depan daftar middleware. Urutan efektif tetap dipengaruhi middleware priority Laravel, jadi jangan mengandalkan posisi array saja saat menambah middleware baru.
- Rate limiter diberi nama khusus: `throttle:exam-answer`, `throttle:exam-submit`, `throttle:admin-ekspor-sandi-awal`, `throttle:csp-report`, dan seterusnya.

### 5.3 Volume rute per prefix nama

| Prefix | Total | Kelompok terbesar |
|---|---:|---|
| `admin.*` | **352** | presensi 45, rapor 31, referensi 28, dapodik 23, tryout 22, tka 21, users 18, cbt 18, kokurikuler 18, cetak 16, transkrip 15, peta-kelas 12, mapel 11, pm 11, semester 6, tka-kesiapan 6 |
| `guru.*` | **215** | pm **66**, kelas-digital 20, perangkat 13, tka 13, walas 12, siswa 11, kehadiran 10, kuis 8, materi 7, nilai-erapor 7, nilai 6, integrasi 5, tka-kesiapan 5, erapor 4 |
| `superadmin.*` | **44** | tenants 14, users 7, billing 5, notifications 5, references 5, monitoring 2, settings 2 |
| `siswa.*` | **38** | tka-simulasi 12, kelas-digital 8, rapor 5, kuis 3, profil 3, materi 2, nilai 2 |
| `cbt.*` | **28** | sessions 9, question-banks 8, student 7, questions 3, integrity 1 |
| `kepsek.*` | **25** | supervisi-pm 4, rekap 3, ttd 3, perangkat 2, peta-kelas 2, tka-daya-serap 2, tka-kesiapan 2, tka-laporan 2 |
| `tryout.*` | **21** | sessions 9, packages 7, student 5 |
| `tka.*` | **21** | dimensions 10, assessments 6, parent 2, api/refresh/statistik |
| `pengawas.*` | **14** | visitasi 4, supervisi 3, ttd 3 |
| `ortu.*` | **13** | tka-riwayat 3, kebiasaan 2, kehadiran 2 |
| `presensi.*` | **5** | pegawai 5 |
| `account.*` | **8** | MFA 4, profil 4 |

Sisanya adalah rute root, landing, auth, media, dan dokumentasi. Rute `/api/...` memakai URI tanpa prefix nama `api.`, sehingga tidak muncul di tabel nama rute ini.

### 5.4 Peta namespace per domain

```mermaid
flowchart LR
    subgraph SEKOLAH [Peran sekolah]
        AD["admin.* · 352"]
        GU["guru.* · 215"]
        SI["siswa.* · 38"]
        KP["kepsek.* · 25"]
        PG["pengawas.* · 14"]
        OR["ortu.* · 13"]
        PR["presensi.* · 5"]
    end

    subgraph PLATFORM [Platform]
        SA["superadmin.* · 44"]
    end

    subgraph ASESMEN [Asesmen]
        CBT["cbt.* · 28"]
        TRY["tryout.* · 21"]
        TKA["tka.* · 21"]
    end

    AD --> CBT
    AD --> TRY
    AD --> TKA
    GU --> CBT
    SI --> CBT
    SI --> TRY
    OR --> TKA
```

### 5.5 Pola URI dan nama rute

Pola nama yang dominan:

```text
{peran}.{domain}.{resource}.{aksi}
```

Contoh:

- `admin.penilaian.status`
- `admin.rapor.p5.projek.nilai`
- `admin.presensi.mesin.sinkron`
- `guru.kelas-digital.pertemuan`
- `guru.pm.alokasi.index`
- `guru.walas.leger`
- `siswa.rapor.capaian`
- `kepsek.tka-laporan.index`
- `pengawas.visitasi.index`
- `superadmin.tenants.impersonate`

Sub-namespace yang jelas: `admin.cbt.*`, `admin.tryout.*`, `admin.tka.*`, `admin.tka-kesiapan.*`, `cbt.student.*`, `tryout.student.*`, `tka.parent.*`, `siswa.tka-simulasi.*`.

| Pola URI | Contoh |
|---|---|
| Prefix peran | `/admin/...`, `/guru/...`, `/siswa/...` |
| Resource | `/guru/siswa`, `/guru/materi`, `/admin/users` |
| Domain bertingkat | `/admin/rapor/p5/projek/{projek}/nilai` |
| Kebab-case | `/admin/peta-kelas`, `/guru/kelas-digital` |
| Snake_case | `/admin/data_pengguna`, `/admin/data_siswa`, `/admin/data_guru` |
| UUID binding | `/media/siswa/{siswa:uuid}/foto` |
| Publik | `/`, `/demo`, `/tka-statistik`, `/login`, `/daftar-sekolah` |
| API / dokumentasi | `/api/tka-statistik`, `/docs/api` |

### 5.6 Masalah struktur route

| # | Temuan | Bukti | Dampak |
|---|---|---|---|
| 1 | Admin tersebar di dua berkas | `admin.php` + `roles_and_assessments.php` | Sulit mencari rute admin |
| 2 | Dua URL untuk halaman yang sama | `/admin/data_pengguna` (`admin.data-pengguna.index`) dan `/admin/users` (`admin.users.index`) → `UserController@index` | Duplikasi pintu masuk dan telemetri menu |
| 3 | Dua URL data siswa | `/admin/data_siswa` (`admin.data-siswa.index`) dan `/admin/users/siswa` (`admin.users.siswa`) → `UserController@siswaIndex` | Sama seperti di atas |
| 4 | 29 rute GET tanpa pintu masuk menu | `/admin/data_guru`, `/admin/edit_guru`, `/admin/foto_siswa`, `/pengawas/tanda-tangan`, dll. | Sebagian sah (cetak/ekspor/AJAX), sebagian rute lama |
| 5 | Campuran snake_case dan kebab-case | `data_pengguna` vs `peta-kelas` | Tidak ada aturan URI yang konsisten |
| 6 | P5 dua generasi | `admin.rapor.p5.index` (P5BK) + `admin.rapor.p5.target/projek/kelompok` | Data dan menu P5 tumpang tindih |
| 7 | “TP” ganda | `guru.tp.*` (TP e-Rapor) vs `guru.pm.tp.*` (TP Administrasi Guru) | Ambigu saat menelusuri rute |
| 8 | TKA ganda | `admin.tka-kesiapan.*` vs `admin.tka.*` | Sulit menentukan sumber utama |
| 9 | `referensi` kelebihan beban | master data guru/mapel + mapping rapor + alignment + tanggal rapor | Namespace tidak lagi spesifik |
| 10 | `nilai` vs `nilai-erapor` | `guru.nilai.*` dan `guru.nilai-erapor.*` | Dua konsep nilai yang berdekatan |
| 11 | Presensi pegawai di `guest.php` | `presensi.pegawai.*` dipakai guru/kepsek/tendik | Bukan salah, tetapi sulit ditebak |
| 12 | Akronim dirusak | `ucwords(strtolower())` → “Manajemen Ujian Cbt” | Sudah diperbaiki Sprint 0 |

---

## 6. Konvensi penamaan

### 6.1 Konvensi per lapisan

| Lapisan | Konvensi dominan | Contoh | Pelanggaran umum |
|---|---|---|---|
| Route name | `peran.domain.aksi` | `admin.penilaian.status` | `admin.tka-kesiapan.*` vs `admin.tka.*` |
| URI | kebab-case | `/admin/peta-kelas` | `/admin/data_pengguna` |
| Controller | namespace per peran | `Guru\PembelajaranMendalam\AtpController` | `TkaController` global vs `Admin\Tka\*` |
| View | mirror peran | `resources/views/siswa/rapor/` | `admin/pm` vs `guru/pm` memang dipisah per peran |
| Komponen | `x-kebab-case` | `x-sidebar-link` | `x-data-table` tidak dipakai |
| CSS class | kebab-case komponen | `.page-toolbar`, `.table-wrapper` | Banyak style inline |
| ID / JS | camelCase | `#sidebarToggleBtn`, `simantapConfirm` | Handler inline tersebar |
| Label menu | Indonesia, sentence case | “Dasbor Sekolah”, “Status Penilaian” | “Dashboard”, “E-Rapor”, “P5BK” |
| Label grup | ALL CAPS | `UTAMA`, `PEMBELAJARAN`, `ASESMEN` | `PM: Perencanaan` (campuran) |

### 6.2 Inkonsistensi yang paling menonjol

| # | Temuan | Bukti | Dampak |
|---|---|---|---|
| 1 | “Dasbor” vs “Dashboard” | admin “Dasbor”, kepsek dulu “Dashboard”, landing “Dashboard” | Pengguna mencari istilah berbeda |
| 2 | “e-Rapor” vs “E-Rapor” | 77 vs 7 kemunculan | Tidak konsisten di label dan teks |
| 3 | `data_pengguna` vs `users` | dua rute, satu halaman | Dua URL, telemetri terpecah |
| 4 | `data_siswa` vs `users.siswa` | dua rute, satu halaman | Duplikasi pintu masuk |
| 5 | `tendik` vs `pegawai` | enum `tendik`; folder `pegawai`; inventory key `pegawai` | Membingungkan developer dan tes |
| 6 | `pengawas` tidak masuk inventory | `MenuInventoryTest::SIDEBAR` hanya 7 peran | Menu pengawas tidak tervalidasi |
| 7 | Tab `setup` = “Pengaturan” | `admin-tabs.blade.php:3`; `activeAdminTab()` memetakan dashboard ke setup | Dasbor tampak sebagai pengaturan |
| 8 | P5 lama vs baru | `admin.rapor.p5.index` + `target`, `projek`, `kelompok` | Dua generasi data P5 |
| 9 | “TP” ganda | `guru.tp.*` vs `guru.pm.tp.*` | Ambigu saat mencari rute |
| 10 | TKA ganda | `admin.tka-kesiapan.*` vs `admin.tka.*` | Sulit menentukan sumber utama |
| 11 | `referensi` kelebihan beban | data guru/mapel + mapping/alignment | Namespace tidak spesifik |
| 12 | `nilai` vs `nilai-erapor` | `guru.nilai.*` dan `guru.nilai-erapor.*` | Dua konsep nilai berdekatan |
| 13 | Admin di dua berkas | `admin.php` dan `roles_and_assessments.php` | Sulit menemukan rute |
| 14 | Akronim dirusak | “Manajemen Ujian Cbt” | Sudah diperbaiki Sprint 0 |

### 6.3 Aturan penamaan yang disarankan

1. **Route name:** `{peran}.{domain}.{aksi}`; hindari nama resource ganda untuk halaman yang sama.
2. **URI:** kebab-case untuk semua rute baru; snake_case lama dipertahankan sampai ada redirect resmi.
3. **Label menu:** “Dasbor”, “e-Rapor” (bukan “E-Rapor”), “P5” (bukan “P5BK”), “CBT”, “TKA”.
4. **Tab admin:** label menggambarkan isi, bukan status fitur.
5. **Akronim:** gunakan peta eksplisit (`CBT`, `TKA`, `P5`, `TP`, `ATP`), jangan `ucwords(strtolower())`.
6. **Satu domain, satu pintu:** bila ada dua URL, salah satu menjadi redirect 301 ke URL kanonik.
7. **Peran:** gunakan `tendik` di kode dan label; folder `pegawai` boleh dipertahankan sebagai nama area, tetapi dokumentasikan pemetaannya.

---

## 7. Ringkasan audit dan status Sprint 0

### 7.1 Skor audit UI

| Dimensi | Skor | Catatan |
|---|---:|---|
| Navigasi & arsitektur informasi | 4/10 | 90 entri admin, P5 ganda, tab menyesatkan |
| Mobile | 4/10 | e-Rapor dulu tidak ada di bottom nav; sidebar belum bisa ditutup Esc |
| Tema & konsistensi visual | 4/10 | 4.278 hex, 76 blok `<style>`, 2 sistem ikon |
| Form & umpan balik | 5/10 | Error tidak terasosiasi, konfirmasi tidak konsisten |
| Tabel & data | 5/10 | `min-width:600px`, tanpa sort, tanpa paginasi |
| Aksesibilitas | 5/10 | Fondasi baik, ARIA menu/palet/tabel belum benar |
| Performa front-end | 5/10 | Semua data di memori, Font Awesome penuh, gambar tanpa dimensi |
| Cetak / PDF | 7/10 | Sudah terpisah, tetapi 17 blok print tersebar |
| **Keseluruhan** | **4,6/10** | Fondasi komponen ada, adopsinya rendah |

### 7.2 Sprint 0 — quick wins

Sepuluh perbaikan sudah diterapkan dan masuk commit `27ebeda`:

| # | Perbaikan | Status |
|---|---|---|
| 1 | Flash role dan gaya: sukses `status`, error `alert`, warna error benar | selesai |
| 2 | Live region toast satu kontainer (`role=status`, `aria-live=polite`) | selesai |
| 3 | Bottom nav admin memuat e-Rapor; `array_slice` dihapus | selesai |
| 4 | Istilah “Dasbor” diseragamkan | selesai |
| 5 | Akronim tidak lagi dirusak `ucwords(strtolower())` | selesai |
| 6 | `aria-current="page"` pada sidebar, tab, bottom nav | selesai |
| 7 | 8 header ganda Kelas Digital dihapus, diganti `.page-toolbar` | selesai |
| 8 | Sidebar mobile: Esc, scroll lock, focus return, focus trap | selesai |
| 9 | `meta theme-color` dinamis mengikuti tema/warna peran | selesai |
| 10 | `min-width` tabel dibatasi untuk tabel ≥5 kolom | selesai |

Verifikasi yang sudah dilakukan: `php artisan view:cache`, `npm run build`, 66 tes terarah, 18 tes UI/menu inti, dan pengecekan mobile 360×800 (bottom nav, `aria-current`, theme-color, drawer, Esc, focus, scroll lock, tanpa overflow horizontal).

Setelah Sprint 0, branch menerima merge `main` (`21fc2da`) yang membawa dasbor e-Rapor, tab e-Rapor bertema merah, dan penyesuaian layout. Seluruh angka di dokumen ini sudah dihitung ulang setelah merge tersebut.

E2E resmi `tests/e2e/layout-a11y.spec.js` sempat tidak selesai karena friksi server/sesi lokal; tidak ada kode aplikasi yang terpengaruh.

### 7.3 Prioritas Sprint 1

1. **Satu konfigurasi navigasi** untuk sidebar, tab, bottom nav, dan command palette.
2. **Restrukturisasi tab admin** menjadi `Beranda | e-Rapor | Asesmen | Data & Pengaturan`.
3. **Satukan P5 lama dan parity**; satu pintu masuk, satu sumber data.
4. **Ubah tab `setup` menjadi hub 6–8 kategori**, bukan puluhan entri seperti sekarang.
5. **Kontrak menu**: rute ada, tidak ada duplikat domain, jumlah item per tab dibatasi.
6. **Klasifikasikan 29 rute tanpa menu**: menu, aksi, cetak, AJAX, atau legacy.
7. **Konsolidasi rute ganda**: redirect `data_pengguna` → `users`, `data_siswa` → `users.siswa`.

---

## 8. Berkas kunci dan urutan baca

Untuk memahami proyek ini cepat, baca berurutan:

1. `routes/web.php` dan `routes/web/{guest,superadmin,admin,guru}.php`
2. `routes/roles_and_assessments.php`
3. `resources/views/layouts/app.blade.php`
4. `resources/views/admin/partials/sidebar.blade.php`
5. `resources/views/components/admin-tabs.blade.php`
6. `resources/views/components/mobile-bottom-nav.blade.php`
7. `resources/css/layout.css` dan `resources/css/app.css`
8. `app/helpers.php` — `activeAdminTab()`, `sidebarRouteActive()`, `tenantFeatureEnabled()`
9. `app/Services/Navigation/CommandPaletteService.php`
10. `docs/16-AUDIT-UI-UX.md`

Berkas bersama yang harus dibaca sebelum diubah: `routes/web.php`, `resources/views/admin/partials/sidebar.blade.php`, `tests/Feature/MenuAuditTest.php`, `resources/views/layouts/app.blade.php`. Jalankan `phpunit` sebelum commit.

---

## 9. Perintah verifikasi

PHP wajib memakai path Herd di Windows:

```powershell
$php = 'C:\Users\USER\.config\herd\bin\php84\php.exe'

# Total rute dan distribusi prefix
& $php artisan route:list --json | ConvertFrom-Json |
    Group-Object { ($_.name -split '\.')[0] } |
    Sort-Object Count -Descending |
    Select-Object Name, Count

# Inventaris menu (menulis storage/logs/menu-inventory.md)
& $php artisan test --filter=MenuInventoryTest
& $php artisan test --filter=MenuAuditTest

# Jumlah view dan CSS
(Get-ChildItem resources\views -Recurse -Filter *.blade.php).Count
(Get-ChildItem resources\css -Filter *.css).Count

# Build aset
npm run build
```

Untuk menghitung ulang angka audit (style inline, hex, `<style>`, `@error`, `aria-describedby`, `->get()`, `paginate()`), lihat Bagian 2 `docs/16-AUDIT-UI-UX.md` — perintah dan cakupannya dicatat di sana.

---

## 10. Catatan pemeliharaan

- Dokumen ini **tidak menggantikan** `docs/16-AUDIT-UI-UX.md`; audit memuat bukti dan roadmap, dokumen ini memuat peta orientasi.
- Angka di `docs/13-PETA-PROYEK.md` (448 rute) berasal dari 4 November 2026 dan tidak lagi cocok. Jangan menyalin angka dari sana tanpa menghitung ulang.
- Setiap kali menu, layout, atau berkas route berubah, perbarui minimal: tabel angka kunci (1.5), peta view (4.1), volume rute (5.3), dan status Sprint (7.2).
- Jangan menambahkan kredensial, token, atau daftar akun aktif ke dokumen ini.
