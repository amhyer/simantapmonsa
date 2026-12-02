# PROJECT MAP — SIMANTAP MONSA (`simantapmonsa`)

> Terakhir diperbarui: **2026-12-01** (verifikasi dari kode asli + keputusan pemilik).
> Satu sumber kebenaran peta proyek untuk agen AI dan kontributor. Perbarui berkas ini bila menambah modul, route, tabel, atau env var baru.
> **Batas ukuran:** Jaga berkas ini tetap ringkas (<300 baris; cukup folder, modul, dan titik masuk — bukan daftar seluruh file). Jika melebihi ~300 baris, pecah per modul di `docs/map/` dan baca hanya modul yang relevan.
> **Keamanan dokumentasi:** Jangan pernah menulis IP server, kredensial, API key, atau detail infrastruktur sensitif di berkas ini.

---

## 1. Identitas Proyek

| Item | Nilai |
|---|---|
| Nama | `simantapmonsa` (SIMANTAP — Situs Mandiri Terintegrasi Aplikasi Pembelajaran) |
| Jenis | Website SaaS / Aplikasi Sekolah (mode multi-tenant & mode satu sekolah) |
| Tujuan produk | Ekosistem terintegrasi untuk tiga agenda sekolah lintas jenjang (`SD`, `MI`, `SMP`, `MTs`, `SMA`, `MA`, `SMK`, `SLB`): **TKA**, **Pembelajaran Mendalam**, dan **Manajemen Kelas** (penilaian/e-Rapor, presensi geofence/QR/mesin fingerprint, 7 Kebiasaan, kokurikuler, e-learning, perangkat ajar, kuis, tryout, CBT). |
| Pengguna utama | **SuperAdmin** (lintas tenant), **Admin Sekolah**, **Guru**, **Siswa**, **Orang Tua**, **Kepala Sekolah**, **Tenaga Kependidikan/Pegawai**, **Pengawas**. |
| Model multi-tenant | **Shared Database + kolom `tenant_id`** dengan Global Scope (`App\Modules\Tenant\Scopes\TenantScope` via trait `BelongsToTenant`). |
| Mode operasi produksi | **`MULTI_TENANT=true, CBT=true` (keputusan pemilik 2026-12-01)**. Jalur utama: fitur baru dirancang & diuji untuk mode ini terlebih dahulu. Mode `false` (satu sekolah) tetap tidak boleh rusak dan kodenya tidak boleh dihapus kecuali diinstruksikan pemilik. |
| Auth | **Laravel Breeze (`^2.4`) + session cookie** (driver `database`), bcrypt (`BCRYPT_ROUNDS=12`), `ForcePasswordChange`, **MFA TOTP RFC 6238** (`EnsureMfaSetup`), **API Key SHA-256** (`ApiKeyMiddleware`) untuk bridge Dapodik & presensi mesin. |
| Billing/langganan | **Manual + verifikasi admin + SPJ BOS PDF (keputusan pemilik)** via `PlatformBillingController`, `SchoolBillingController`, `TenantSubscriptionService`, `TenantInvoice`. **Dilarang menambah integrasi payment gateway (Midtrans/Xendit/Stripe)** kecuali diminta eksplisit. |
| Hosting & domain | **Belum ditentukan**. Jangan berasumsi penyedia, domain, atau Cloudflare, dan jangan menulis konfigurasi deploy spesifik penyedia. Panduan deploy hanya merujuk `DEPLOYMENT.md` yang generik. |
| Zona waktu default | `APP_TIMEZONE=Asia/Makassar` — disengaja sebagai default di `config/app.php`, `.env.example`, `.env.production.example`, `docs/DEPLOY.md` ("Sesuaikan zona waktu sekolah"), dan `docs/PRESENSI-BRIDGE-TCP.md` (sinkronisasi jam mesin/PC bridge WITA). |

---

## 2. Tech Stack & Perintah Standar

| Lapisan | Teknologi & Versi (dari `composer.json` & `package.json`) |
|---|---|
| Backend / Framework | **Laravel Framework `^13.17`** · **PHP `^8.4`** |
| Frontend | **Laravel Blade** + **Alpine.js `^3.4.2`** + **Vite `^8.0.0`** (`laravel-vite-plugin ^3.1`) |
| Styling / UI | **Tailwind CSS `^3.1.0`** (`@tailwindcss/forms ^0.5.2`) + desain sistem lokal `resources/css/layout.css` & `app.css` + shim legacy `padanan-bootstrap.css` (Bootstrap CSS penuh hanya dimuat terpisah di `resources/css/tka-statistik.css`; Bootstrap JS tidak dimuat) + Lucide Icons + Font Awesome + Chart.js + KaTeX |
| Database & ORM | **PostgreSQL 16** (produksi/dev & CI) · **SQLite** (test suite in-memory & E2E) · **Eloquent ORM** |
| Cache / Queue / Session | Default `.env.example`: `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `SESSION_DRIVER=database` |
| Dokumen & Integrasi | `barryvdh/laravel-dompdf ^3.1`, `phpoffice/phpspreadsheet ^5.9`, `bacon/bacon-qr-code ^3.1`, `google/apiclient ^2.19`, `dedoc/scramble ^0.13.45`, Gemini API |
| Bridge (aplikasi terpisah) | `dapodik-bridge/` (**Python**, operator sekolah) · `presensi-bridge/` (**PowerShell Windows** `presensi-bridge.ps1` + `.cmd` + JSON config untuk ZKTeco `att2000.mdb` — **jangan dijalankan di Linux/CI, hanya review statis**) |
| Testing | **PHPUnit `^12.5.12`** (SQLite & PostgreSQL 16 di CI) + **Playwright `^1.64.1`** (Chromium smoke & E2E) |
| Lint / Format | **Laravel Pint `^1.27`** |
| Package Manager | **Composer 2** (PHP) & **npm** (JS) |

### Perintah Standar

> **Khusus mesin lokal Windows (`AGENTS.md`):** gunakan `C:\Users\USER\.config\herd\bin\php84\php.exe` alih-alih `php` polos.

```bash
# Install
composer install
npm install --ignore-scripts

# Development
composer dev                              # atau: php artisan serve --host=127.0.0.1 --port=8000
npm run dev                               # Vite HMR

# Build produksi
npm run build                             # vite build -> public/build/

# Testing
composer test                             # php artisan test --exclude-group=slow (SQLite)
composer test:full                        # seluruh PHPUnit termasuk grup slow / RouteSweepTest
npm run test:e2e                          # playwright test (Chromium)

# Lint / Format (WAJIB sertakan path — JANGAN jalankan pint tanpa path)
vendor/bin/pint --test <path>             # cek format hanya berkas yang diubah
vendor/bin/pint <path>                    # format hanya berkas yang diubah

# Migrasi database
php artisan migrate                       # dev
php artisan migrate --force               # produksi (JANGAN pakai --seed di produksi)

# Cache produksi & verifikasi
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
./verify.sh                               # gerbang pra-deploy (Linux/macOS/Git Bash)
```

---

## 3. Peta Struktur Direktori (2–3 Level, snapshot 2026-12-01)

```text
simantap/
├── .agent/                      # Aturan & skill agen AI (rules/simantap-rules.md, skills/, workflows/)
├── .github/workflows/           # CI: test.yml (kanonis: PHPUnit SQLite/PG16 + Playwright), ci.yml (--no-dev boot & audit)
├── app/
│   ├── Console/                 # Artisan commands (backup, tenant:create/backfill, evaluasi AI, audit nilai, dll.)
│   ├── Exceptions/              # Custom exceptions
│   ├── Http/
│   │   ├── Controllers/         # 141 controller (snapshot 2026-12-01): Admin, Api, Auth, Cbt, Guru, Kepsek, Media, Ortu, Pegawai, Pengawas, Security, Siswa, SuperAdmin, Tka, Tryout
│   │   ├── Middleware/          # IdentifyTenant, EnforceTenantQuota, EnsureTenantFeature, EnsureCbtEnabled, RoleMiddleware, ApiKeyMiddleware, EnsureMfaSetup, SecurityHeaders, TrustHosts, TrustProxies
│   │   └── Requests/            # FormRequest terstruktur: Admin/, Cbt/, Tryout/
│   ├── Jobs/ & Mail/            # Background jobs & Mailables
│   ├── Models/                  # 107 model Eloquent (snapshot 2026-12-01)
│   ├── Modules/Tenant/          # Inti multi-tenant: Contexts/, Models/Tenant.php, Scopes/TenantScope.php, Support/, Traits/BelongsToTenant.php
│   ├── Observers/, Policies/, Providers/, Support/, Traits/, View/
│   └── Services/                # Logika bisnis: Admin, Auth, Backup, Cetak, Dapodik, Elearning, Exam, Media, MesinPresensi, Navigation, PembelajaranMendalam, Perangkat, Platform, Presensi, SuperAdmin, Tenant, Tka
├── bootstrap/app.php            # Registrasi routing, middleware web/global/alias, dan exception rendering
├── config/                      # 19 berkas konfigurasi (snapshot 2026-12-01)
├── dapodik-bridge/              # Zona terpisah: aplikasi Python operator sekolah
├── database/                    # factories/, migrations/ (126 berkas, snapshot 2026-12-01), seeders/
├── docs/                        # Dokumentasi arsitektur, keamanan, peran, CBT, TKA, AI Gemini, runbook, arsip/
├── presensi-bridge/             # Zona terpisah: aplikasi PowerShell Windows untuk mesin fingerprint ZKTeco
├── resources/
│   ├── css/                     # app.css, layout.css, padanan-bootstrap.css, halaman-publik.css, tka-statistik.css, katex.css
│   ├── js/                      # app.js, charts.js, halaman-publik.js, katex.js
│   └── views/                   # Blade per peran/modul + layouts/app.blade.php + components/sidebar-*.blade.php
├── routes/                      # web.php, api.php, console.php, roles_and_assessments.php
├── tests/                       # Unit/, Feature/ (termasuk MenuAuditTest, MenuInventoryTest, RouteSweepTest), e2e/, load/
└── tools/                       # Skrip verifikasi statis & helper (verifikasi-perbaikan.php, e2e-go/)
```

### Titik Masuk Penting

| Kebutuhan | Lokasi |
|---|---|
| Bootstrap & middleware | `bootstrap/app.php` |
| Routing web utama | `routes/web.php`, `routes/roles_and_assessments.php` |
| Endpoint API | `routes/api.php` (kontrak bridge & lookup; docs lokal `/docs/api`) |
| Scheduler / Console | `routes/console.php`, `app/Console/Commands/` |
| Isolasi tenant | `app/Modules/Tenant/` (`BelongsToTenant`, `TenantScope`, `TenantContext`, `TenantMode`) + `IdentifyTenant` |
| Sidebar per peran (8 file) | `resources/views/{superadmin,admin,kepsek,guru,pegawai,siswa,ortu,pengawas}/partials/sidebar.blade.php` + `resources/views/components/sidebar-*.blade.php` |
| Tes audit & inventaris menu | `tests/Feature/MenuAuditTest.php` (uji runtime/HTTP menu lintas peran) & `tests/Feature/MenuInventoryTest.php` (inventaris statis entri sidebar -> rute terdaftar; dua tes berbeda) |
| Billing & langganan | `app/Http/Controllers/SuperAdmin/PlatformBillingController.php`, `app/Http/Controllers/Admin/SchoolBillingController.php`, `app/Services/SuperAdmin/TenantSubscriptionService.php` |
| Konfigurasi & env | `config/`, `.env.example`, `.env.production.example` |

---

## 4. Zona Berisiko (WAJIB Konfirmasi User Sebelum Mengubah)

- **Prioritas aturan jika bertentangan:** `AGENTS.md` > `.agent/rules/simantap-rules.md` > skill `simantapmonsa-project-guide`. Catat pertentangan yang ditemukan, jangan diam-diam memilih satu.
- **Aturan proses:** Jika prompt menyebut `"BERHENTI dan tunggu persetujuan"`, **berhenti dan kirim laporan**; melanjutkan tanpa persetujuan adalah pelanggaran aturan.
- **Isolasi tenant (risiko tertinggi)**:
  - Setiap model data sekolah **wajib memakai trait `BelongsToTenant`** (`App\Modules\Tenant\Traits\BelongsToTenant` / `TenantScope`); jangan membuat mekanisme isolasi baru.
  - **Dilarang** memakai `withoutGlobalScopes()` atau query mentah (`DB::table`, `whereRaw` lintas tabel) pada data sekolah tanpa filter `tenant_id` eksplisit dan persetujuan pemilik.
  - **Validasi `exists:`/`unique:` data sekolah:** wajib memakai `App\Rules\ExistsInTenant::make()` (tabel berkolom `tenant_id`) atau `ExistsInTenant::viaRelation()` (tabel anak tanpa `tenant_id`).
  - **Command Artisan data sekolah:** wajib memiliki opsi `--tenant` dan memakai trait `App\Console\Commands\Concerns\RunsPerTenant` + `TenantContext::run()`. Referensi: `DapodikReconcileRombel`, `FullSyncSheet`, `ExamBackfill`.
  - **Cache key & path penyimpanan data sekolah:** wajib memuat tenant id (via `tenantCacheScope()` / segmen `tenant-{id}`). Referensi: `ExamAnswerBuffer`, `SiswaFotoStorage`.
  - **Pemeriksaan integritas (read-only):** `php artisan tenant:audit-integrity` (hanya `SELECT`, tanpa `UPDATE`/`DELETE`).
  - **Tes kebocoran antar-tenant:** setiap fitur/endpoint baru yang menyentuh data sekolah wajib disertai minimal satu tes kebocoran antar-tenant memakai trait `Tests\Concerns\InteractsWithTwoTenants` (login tenant A → data tenant B tidak terbaca, tidak bisa diubah, tidak muncul di daftar).
- **Keputusan pemilik 2026-12-01 (aturan tetap):**
  - `unique:users,email` tetap **UNIK GLOBAL** (keputusan sadar; jangan diubah tanpa persetujuan).
  - `Guru\TKAController`: guru hanya boleh menyimpan untuk siswa dengan `guru_id` sendiri (aturan ketat).
- **Backup (`simantap:backup`):** mekanisme backup tidak diubah tanpa izin. Berkas backup JSON memakai tanda tangan HMAC (`BACKUP_SIGNING_KEY`, terpisah dari `APP_KEY`, mendukung `BACKUP_SIGNING_PREVIOUS_KEYS` untuk rotasi); restore berkas tanpa tanda tangan ditolak pada mode multi-tenant.
- **Dua mode operasi & CBT**:
  - Jalur utama: `SIMANTAP_MULTI_TENANT=true` & `SIMANTAP_CBT_ENABLED=true`. Mode `false` (satu sekolah) tetap **tidak boleh rusak** dan kodenya tidak boleh dihapus.
  - Fitur CBT **wajib terbungkus** pengecekan flag `SIMANTAP_CBT_ENABLED` (`EnsureCbtEnabled`) dan `EnsureTenantFeature` / `EnforceTenantQuota` sesuai pola yang ada.
- **Bridge (zona terpisah)**: `dapodik-bridge/` (Python) dan `presensi-bridge/` (**PowerShell Windows — jangan dijalankan di Linux/CI, hanya review statis**) **tidak boleh diubah** kecuali tugas menyebutnya. Kontrak endpoint di `routes/api.php` dan `ApiKeyMiddleware` tidak boleh berubah tanpa persetujuan.
- **Auth, sesi, role/permission**: `RoleMiddleware`, `EnsureMfaSetup`, `ForcePasswordChange`, `ApiKeyMiddleware`, `app/Http/Controllers/Auth/`, `app/Http/Controllers/Security/`.
- **Billing & langganan**: manual + verifikasi admin + SPJ BOS PDF (`PlatformBillingController`, `SchoolBillingController`, `TenantSubscriptionService`, `TenantInvoice`). Dilarang menambah payment gateway tanpa permintaan eksplisit.
- **Migrasi database & kompatibilitas DB**: jangan edit migrasi lama (`database/migrations/`); buat migrasi baru; hindari perintah destruktif tanpa izin. Semua migrasi dan query **wajib jalan di SQLite dan PostgreSQL 16** (CI menjalankan keduanya).
- **File bersama multi-agen (`AGENTS.md`)**: `routes/web.php`, `resources/views/*/partials/sidebar.blade.php`, `tests/Feature/MenuAuditTest.php`, `tests/Feature/MenuInventoryTest.php`, `resources/views/layouts/app.blade.php` — baca dulu, edit seperlunya, wajib PHPUnit hijau sebelum commit.
- **Secret & dependency**: jangan menulis rahasia ke kode/log/docs/commit; variabel baru hanya ke `.env.example`; jangan tambah/upgrade paket tanpa persetujuan.

---

## 5. Konvensi Kode & UI

| Aspek | Aturan |
|---|---|
| Penamaan berkas/folder | PHP `PascalCase` (PSR-4), Blade `kebab-case`, migrasi standar Laravel. |
| Penamaan variabel/fungsi | **Class, method, dan variabel logika baru: Bahasa Inggris.** Kolom DB, field form, rute, dan istilah domain mengikuti konvensi eksisting (**Bahasa Indonesia**, mis. `nama_sekolah`, `kata_sandi`). PHP: `camelCase` method/var, `PascalCase` class, `snake_case` kolom DB/form/rute. |
| Validasi input | Laravel FormRequest (`app/Http/Requests/`) sesuai `.agent/rules/simantap-rules.md`. |
| Format error & response API | JSON `{"success": bool, "message": string, "data"?: ...}` dengan HTTP status 4xx/5xx; web memakai flash session `error`/`success`. |
| Styling UI (Tailwind vs Bootstrap) | **Halaman/komponen baru:** memakai kelas kerangka `resources/css/layout.css` (tabel wajib `.table-wrapper`) + utilitas **Tailwind CSS**. **Dilarang menambah Bootstrap baru, termasuk kelas shim `padanan-bootstrap.css` (`.mb-3`, `.d-flex`, `.col-md-`, `.btn-primary`, dll.) di halaman baru.** Untuk UI, larangan ini **mengalahkan aturan "tiru pola yang ada"**. *(Catatan jujur: baru 1/355 view memakai Tailwind khas; 269/355 memakai `layout.css` & 276/355 memakai kelas gaya Bootstrap — Tailwind adalah arah, bukan pola dominan saat ini.)* Halaman lama tidak diubah gayanya; jangan mencampur Tailwind & Bootstrap dalam satu komponen. |
| State frontend | Server-rendered **Blade** + **Alpine.js** (tanpa SPA/React/Vue). |
| Pola query & cache | Eloquent + `BelongsToTenant`, `with()`/`load()` (anti N+1), `paginate()` untuk daftar besar, kompatibel SQLite & PostgreSQL 16 (hindari `ilike`/`to_char`). Jangan cache model Eloquent (cache skalar/array saja). |
| Bahasa teks UI & commit | UI: Bahasa Indonesia (`APP_LOCALE=id`, `APP_TIMEZONE=Asia/Makassar`). Commit: Conventional Commits (`feat:`, `fix:`, `perf:`, `refactor:`, `docs:`, `chore:`). |

---

## 6. CI/CD & Quality Gates

- **`.github/workflows/test.yml`** (kanonis, push/PR ke `main`): (1) `phpunit` PHP 8.4 SQLite + Pint check + `npm run build` + `view:cache` + `MenuInventoryTest` + seluruh `php artisan test`; (2) `phpunit-postgres` PHP 8.4 PostgreSQL 16; (3) `browser-smoke` Chromium; (4) `e2e` Playwright terautentikasi (CBT/Tryout/TKA).
- **`.github/workflows/ci.yml`**: `--no-dev` boot check + `config/route/view/event:cache` + `route:list` + `composer/npm audit` (advisory).

---

## 7. Prasyarat Go-Live CBT (dari `docs/CBT.md`, snapshot 2026-12-01)

| Syarat | Status | Bukti Berkas |
|---|---|---|
| Migrasi 5 tabel CBT (`cbt_*`) | **Terpenuhi di repo** / **Belum di produksi** | `database/migrations/2026_10_18_000001_create_cbt_tables.php` |
| PHPUnit CBT lulus di SQLite & PostgreSQL | **Terpenuhi (CI & lokal)** | `tests/Feature/Cbt*.php`, `tests/Unit/CbtScoringTest.php`, `.github/workflows/test.yml`, `docs/CBT-VERIFIKASI-2026-10-18.md` |
| E2E Chromium Playwright CBT | **Terpenuhi (CI)** | `tests/e2e/cbt.spec.js`, `.github/workflows/test.yml` (job `e2e`) |
| Scheduler `cbt:finalize-expired` tiap menit | **Terpenuhi di kode** / **Belum di cron host produksi** | `routes/console.php` (baris 18–25) |
| Uji penerimaan manual & backup/restore CBT di target staging/produksi | **Terpenuhi di staging lokal** / **Belum di server target** | `docs/CBT-VERIFIKASI-2026-10-18.md` |
| Aktivasi `SIMANTAP_CBT_ENABLED=true` + `optimize:clear` di produksi | **Belum** (hosting belum ditentukan; `.env.production.example:96` masih `false`) | `.env.production.example` (baris 96) |

---

## 8. Checklist Go-Live

- [ ] CI job `phpunit-postgres` hijau penuh.
- [ ] `php artisan tenant:audit-integrity` bersih (0 anomali relasi lintas-tenant).
- [ ] Seluruh prasyarat go-live CBT di Bagian 7 terpenuhi pada server target.
- [ ] Cron `php artisan schedule:run` (tiap menit) dan queue worker (`php artisan queue:work`) aktif.
- [ ] Enkripsi / pemindahan berkas backup (`simantap:backup`) diterapkan sesuai kebijakan operasional.
- [ ] `BACKUP_SIGNING_KEY` dibuat acak 32 byte (terpisah dari `APP_KEY`), terisi pada konfigurasi lingkungan, disimpan terpisah dari server dengan salinan cadangan, dan tidak pernah di-commit.
- [ ] `APP_DEBUG=false` di produksi.
- [ ] Keputusan konfigurasi `SIMANTAP_SCHOOL_REGISTRATION_REQUIRE_APPROVAL` ditetapkan (rekomendasi `true` untuk produksi).
- [ ] Rotasi kredensial dan pemindaian riwayat repositori selesai dilaksanakan.
- [ ] Hosting dan domain produksi ditentukan *(saat ini: belum ditentukan)*.

---

## 9. Daftar `UNKNOWN` (Tersisa)

1. **Sinkronisasi `.env.production.example` baris 96 (`SIMANTAP_CBT_ENABLED=false`)**: belum dikonfirmasi kapan diselaraskan ke `true` setelah prasyarat server target terpenuhi.
2. **Hosting, domain, dan reverse proxy produksi**: masih berstatus *belum ditentukan*.
