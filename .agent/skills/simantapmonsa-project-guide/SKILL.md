---
name: simantapmonsa-project-guide
description: Panduan kerja wajib untuk project SaaS simantapmonsa (github.com/amhyer/simantapmonsa). Gunakan SETIAP KALI menulis, mengubah, me-review, men-debug, atau merencanakan fitur di repo ini, termasuk saat user hanya berkata "tambah fitur", "perbaiki bug", "refactor", atau "lanjutkan". Berisi peta proyek, konvensi, alur kerja, dan aturan anti-kesalahan agar tidak perlu membaca ulang seluruh repo.
---

# simantapmonsa — Project Guide untuk Antigravity

> Status peta proyek: **TERISI (2026-12-01)** — sumber kebenaran lengkap di `docs/PROJECT_MAP.md`.
> Jika status masih BELUM TERISI, jalankan Bagian 0 sebelum mengerjakan tugas apa pun.

---

## 0. Bootstrap (jalankan SEKALI, lalu simpan hasilnya)

Tujuan: mengganti semua `<ISI>` di Bagian 2–6 dengan fakta dari kode asli, lalu mengubah status di atas menjadi `TERISI (tanggal)`.

Langkah:

1. Baca hanya berkas penentu ini, sesuai yang ada: `README*`, `package.json` / `pyproject.toml` / `composer.json` / `go.mod`, `docker-compose*`, `.env.example`, config framework (`next.config.*`, `vite.config.*`, `nest-cli.json`, dsb.), skema database (`prisma/schema.prisma`, folder `migrations/`), berkas routing utama, dan CI (`.github/workflows/`).
2. Tampilkan struktur folder 2–3 level saja (abaikan `node_modules`, `.git`, `dist`, `build`, `.next`, `vendor`).
3. Tulis hasil ke `docs/PROJECT_MAP.md` (satu sumber kebenaran). Skill ini cukup merujuk berkas itu.
4. Tandai apa pun yang tidak bisa dipastikan sebagai `UNKNOWN`. **Jangan menebak.**
5. Laporkan ke user: ringkasan temuan + daftar `UNKNOWN` yang perlu dikonfirmasi.

---

## 1. Aturan Emas (selalu berlaku)

0. **Prioritas aturan jika bertentangan:** `AGENTS.md` > `.agent/rules/simantap-rules.md` > skill ini (`simantapmonsa-project-guide`). Catat pertentangan yang ditemukan, jangan diam-diam memilih satu.
0b. **Aturan proses berhenti:** Jika prompt menyebut `"BERHENTI dan tunggu persetujuan"`, **berhenti benar-benar dan kirim laporan**; melanjutkan tanpa persetujuan adalah pelanggaran aturan.
1. **Peta dulu, kode kemudian.** Baca `docs/PROJECT_MAP.md` sebelum membuka berkas lain. Buka hanya berkas yang relevan dengan tugas.
2. **Jangan membaca ulang.** Jika berkas sudah dibaca di sesi ini, pakai ringkasannya. Baca lagi hanya jika berkas itu sudah Anda ubah atau user menyatakan berubah.
3. **Tidak menebak.** Nama tabel, endpoint, env var, dan fungsi harus diverifikasi lewat pencarian (`grep`/search) sebelum dipakai. Jika tidak ketemu, tanyakan.
4. **Perubahan minimal.** Ubah sesedikit mungkin berkas. Tidak ada refactor, rename, atau upgrade dependency di luar permintaan.
5. **Ikuti pola yang sudah ada.** Cari contoh fitur sejenis di repo dan tiru strukturnya (penamaan, folder, validasi, error handling). *(Pengecualian UI: larangan Bootstrap & shim `padanan-bootstrap.css` pada halaman baru **mengalahkan** aturan ini.)*
6. **Satu tugas, satu rencana.** Untuk tugas yang menyentuh lebih dari 3 berkas (selaras dengan `.agent/rules/simantap-rules.md`), tulis rencana singkat dulu dan tunggu persetujuan jika berisiko (lihat Bagian 5).
7. **Perbarui peta** jika Anda menambah modul, route, tabel, atau env var baru (lihat Bagian 7).

---

## 2. Identitas Proyek

> Sumber kebenaran lengkap: `docs/PROJECT_MAP.md`.

| Item | Isi |
|---|---|
| Nama | simantapmonsa (SIMANTAP — Situs Mandiri Terintegrasi Aplikasi Pembelajaran) |
| Jenis | Website SaaS / Aplikasi Sekolah (mode multi-tenant & satu sekolah) |
| Tujuan produk | Ekosistem terintegrasi untuk tiga agenda sekolah lintas jenjang (SD/MI/SMP/MTs/SMA/MA/SMK/SLB): TKA, Pembelajaran Mendalam, dan Manajemen Kelas (e-Rapor, Presensi geofence/QR/fingerprint, 7 Kebiasaan, Kokurikuler, E-Learning, Perangkat Ajar, Tryout, CBT). |
| Pengguna utama | SuperAdmin, Admin Sekolah, Guru, Siswa, Orang Tua, Kepala Sekolah, Tenaga Kependidikan/Pegawai, Pengawas |
| Model multi-tenant | Shared DB + `tenant_id` (Global Scope `TenantScope` via trait `BelongsToTenant`) |
| Mode operasi produksi | `MULTI_TENANT=true, CBT=true` (keputusan pemilik 2026-12-01). Jalur utama untuk fitur baru; mode `false` tidak boleh rusak dan kodenya jangan dihapus. |
| Auth | Laravel Breeze `^2.4` (session `database`), bcrypt (`BCRYPT_ROUNDS=12`), `ForcePasswordChange`, MFA TOTP RFC 6238 (`EnsureMfaSetup`), API Key SHA-256 (`ApiKeyMiddleware`) |
| Billing/langganan | Manual + verifikasi admin + SPJ BOS PDF (keputusan pemilik). Dilarang menambah integrasi payment gateway (Midtrans/Xendit/Stripe) kecuali diminta eksplisit. |
| Hosting & domain | Belum ditentukan. Panduan deploy hanya merujuk `DEPLOYMENT.md` yang generik; jangan berasumsi penyedia/domain/Cloudflare. |

---

## 3. Tech Stack

| Lapisan | Teknologi & versi |
|---|---|
| Frontend | Laravel Blade + Alpine.js `^3.4.2` + Vite `^8.0.0` (`laravel-vite-plugin ^3.1`) |
| Backend/API | Laravel Framework `^13.17` · PHP `^8.4` |
| Database & ORM | PostgreSQL 16 (produksi/dev & CI), SQLite (test suite & E2E), Eloquent ORM |
| Cache/Queue | Default `.env.example`: `database` (cache, queue, session) |
| Styling/UI | Tailwind CSS `^3.1.0` + `resources/css/layout.css` & `app.css` + shim legacy `padanan-bootstrap.css` (Bootstrap CSS penuh hanya di `tka-statistik.css`; JS Bootstrap tidak dimuat) + Lucide + Font Awesome + Chart.js + KaTeX |
| Bridge (terpisah) | `dapodik-bridge/` (Python) & `presensi-bridge/` (PowerShell Windows + `.cmd` + JSON config untuk ZKTeco `att2000.mdb` — **jangan dijalankan di Linux/CI, hanya review statis**) |
| Testing | PHPUnit `^12.5.12` (SQLite & PG16) + Playwright `^1.64.1` (Chromium) |
| Lint/Format | Laravel Pint `^1.27` |
| Package manager | Composer 2 & npm |

**Perintah standar** *(khusus mesin lokal Windows: gunakan `C:\Users\USER\.config\herd\bin\php84\php.exe`)*:

```
install : composer install && npm install --ignore-scripts
dev     : composer dev (atau php artisan serve --host=127.0.0.1 --port=8000) & npm run dev
build   : npm run build
test    : composer test | composer test:full | npm run test:e2e
lint    : vendor/bin/pint --test <path>  (atau: vendor/bin/pint <path> — JANGAN jalankan pint tanpa path!)
migrate : php artisan migrate (produksi: php artisan migrate --force)
```

---

## 4. Peta Struktur

Lihat pohon folder lengkap 2–3 level di `docs/PROJECT_MAP.md` Bagian 3 *(snapshot 2026-12-01: 141 controller, 107 model, 126 migrasi, 19 berkas config)*. Ringkasan titik masuk penting:

| Kebutuhan | Lokasi |
|---|---|
| Routing/halaman | `routes/web.php`, `routes/roles_and_assessments.php` |
| Endpoint API | `routes/api.php` |
| Logika bisnis/service | `app/Services/` |
| Akses data/model | `app/Models/`, `app/Modules/Tenant/Models/Tenant.php` |
| Middleware/guard auth | `bootstrap/app.php`, `app/Http/Middleware/` (`RoleMiddleware`, `IdentifyTenant`, `EnsureCbtEnabled`, `EnsureTenantFeature`, `EnforceTenantQuota`, `EnsureMfaSetup`, `ApiKeyMiddleware`) |
| Sidebar per peran (8 file) | `resources/views/{superadmin,admin,kepsek,guru,pegawai,siswa,ortu,pengawas}/partials/sidebar.blade.php` + `resources/views/components/sidebar-*.blade.php` |
| Tes menu | `tests/Feature/MenuAuditTest.php` (uji runtime/HTTP) & `tests/Feature/MenuInventoryTest.php` (inventaris statis; dua tes berbeda) |
| Komponen UI bersama | `resources/views/layouts/app.blade.php`, `resources/views/components/`, `resources/views/partials/` |
| Konfigurasi & env | `config/`, `.env.example`, `.env.production.example` |
| Migrasi database | `database/migrations/` |

---

## 5. Zona Berisiko (WAJIB konfirmasi user sebelum mengubah)

Untuk SaaS, area berikut paling mahal jika salah:

- **Isolasi tenant (risiko tertinggi)**:
  - Setiap model data sekolah **wajib memakai trait `BelongsToTenant`** (`App\Modules\Tenant\Traits\BelongsToTenant` / `TenantScope`); **jangan buat mekanisme baru**.
  - **Dilarang** memakai `withoutGlobalScopes()` atau query mentah (`DB::table`, `whereRaw` lintas tabel) pada data sekolah tanpa filter `tenant_id` eksplisit dan persetujuan pemilik.
  - **Validasi `exists:`/`unique:` data sekolah:** wajib memakai `ExistsInTenant::make()` / `ExistsInTenant::viaRelation()`.
  - **Command Artisan data sekolah:** wajib memiliki opsi `--tenant` dan memakai trait `RunsPerTenant` + `TenantContext::run()` (referensi: `DapodikReconcileRombel`, `FullSyncSheet`, `ExamBackfill`).
  - **Cache key & path penyimpanan data sekolah:** wajib memuat tenant id (referensi: `ExamAnswerBuffer`, `SiswaFotoStorage`).
  - **Pemeriksaan integritas (read-only):** `php artisan tenant:audit-integrity`.
  - **Tes kebocoran antar-tenant:** setiap fitur/endpoint baru yang menyentuh data sekolah wajib disertai minimal satu tes kebocoran memakai trait `InteractsWithTwoTenants` (login tenant A -> data tenant B tidak terbaca, tidak bisa diubah, tidak muncul di daftar).
- **Keputusan pemilik 2026-12-01 (aturan tetap):**
  - `unique:users,email` tetap **UNIK GLOBAL** (keputusan sadar; jangan diubah tanpa persetujuan).
  - `Guru\TKAController`: guru hanya boleh siswa dengan `guru_id` sendiri (aturan ketat).
- **Backup (`simantap:backup`):** mekanisme backup tidak diubah tanpa izin. Berkas backup JSON memakai tanda tangan HMAC (`BACKUP_SIGNING_KEY` acak 32 byte, terpisah dari `APP_KEY`, disimpan terpisah dengan salinan cadangan dan tidak pernah di-commit, mendukung `BACKUP_SIGNING_PREVIOUS_KEYS` untuk rotasi); restore berkas tanpa tanda tangan ditolak pada mode multi-tenant; pastikan `APP_DEBUG=false` di produksi.
- **Dua mode operasi & feature flags (`SIMANTAP_MULTI_TENANT` & `SIMANTAP_CBT_ENABLED`)**:
  - Jalur utama: `SIMANTAP_MULTI_TENANT=true` & `SIMANTAP_CBT_ENABLED=true`. Mode `false` (satu sekolah) tetap **tidak boleh rusak** dan kodenya jangan dihapus.
  - Fitur CBT **wajib terbungkus** pengecekan `SIMANTAP_CBT_ENABLED` (`EnsureCbtEnabled`) serta `EnsureTenantFeature` / `EnforceTenantQuota` sesuai pola yang ada.
- **Auth, sesi, role/permission**: `bootstrap/app.php`, `app/Http/Middleware/` (`RoleMiddleware`, `EnsureMfaSetup`, `ForcePasswordChange`, `ApiKeyMiddleware`), `app/Http/Controllers/Auth/`, `app/Http/Controllers/Security/`.
- **Bridge (zona terpisah)**: `dapodik-bridge/` (Python) dan `presensi-bridge/` (**PowerShell Windows — jangan dijalankan di Linux/CI, hanya review statis**) **tidak boleh diubah** kecuali tugas menyebutnya secara eksplisit, dan **kontrak API ke Laravel (`routes/api.php`, `ApiKeyMiddleware`) tidak boleh berubah tanpa persetujuan**.
- **Billing/langganan**: manual + verifikasi admin + SPJ BOS PDF (`PlatformBillingController`, `SchoolBillingController`, `TenantSubscriptionService`, `EnforceTenantQuota`, `TenantInvoice`). **Jangan menambah integrasi payment gateway (Midtrans/Xendit/Stripe)** kecuali diminta eksplisit.
- **Migrasi database & kompatibilitas DB**: jangan edit migrasi lama (`database/migrations/`); buat migrasi baru; hindari perintah destruktif (`DROP`, hapus kolom) tanpa persetujuan. Semua migrasi dan query **wajib jalan di SQLite dan PostgreSQL 16** (CI menjalankan keduanya).
- **Secret & env**: jangan menulis nilai rahasia ke kode, log, dokumentasi (`docs/PROJECT_MAP.md`), atau commit. Tambahkan variabel baru ke `.env.example` saja (tanpa nilai rahasia).
- **Dependency**: jangan menambah/upgrade paket di `composer.json` / `package.json` tanpa alasan dan persetujuan.

---

## 6. Konvensi Kode

Detail lengkap di `docs/PROJECT_MAP.md` Bagian 5 (jaga ukuran `docs/PROJECT_MAP.md` tetap <300 baris; jika melebihi, pecah per modul ke `docs/map/` dan baca hanya modul yang relevan):

| Aspek | Aturan |
|---|---|
| Penamaan berkas/folder | PHP `PascalCase` (PSR-4), Blade `kebab-case`, migrasi standar Laravel |
| Penamaan variabel/fungsi/komponen | **Class/method/variabel logika baru: Bahasa Inggris.** Kolom DB, field form, rute, & istilah domain mengikuti konvensi eksisting (**Bahasa Indonesia**). PHP `camelCase` method/var, `PascalCase` class, `snake_case` kolom/rute |
| Validasi input | Laravel FormRequest (`app/Http/Requests/`) sesuai `.agent/rules/simantap-rules.md` |
| Format error & response API | JSON `{"success": bool, "message": string, "data"?: ...}` dengan HTTP status 4xx/5xx; web memakai flash session `error`/`success` |
| Styling UI (Tailwind vs Bootstrap) | **Halaman/komponen baru:** kelas kerangka `resources/css/layout.css` (tabel wajib `.table-wrapper`) + utilitas **Tailwind CSS**. **Dilarang menambah Bootstrap baru, termasuk kelas shim `padanan-bootstrap.css` (`.mb-3`, `.d-flex`, `.col-md-`, `.btn-primary`, dll.)** — untuk UI, larangan ini **mengalahkan "tiru pola yang ada"**. *(Catatan jujur: baru 1/355 view memakai Tailwind khas; Tailwind adalah arah, bukan pola dominan saat ini.)* Halaman lama tidak diubah gayanya; jangan mencampur Tailwind & Bootstrap dalam satu komponen. |
| Penanganan state di frontend | Server-rendered Blade + Alpine.js |
| Pola query data | Eloquent + `BelongsToTenant`, `with()`/`load()`, `paginate()`, kompatibel SQLite & PostgreSQL 16 (hindari `ilike`, `to_char`), jangan cache model Eloquent |
| Bahasa teks UI | Bahasa Indonesia (`APP_LOCALE=id`, `APP_TIMEZONE=Asia/Makassar`) |
| Format commit | Conventional Commits (`feat:`, `fix:`, `perf:`, `refactor:`, `docs:`, `chore:`) |

---

## 7. Alur Kerja per Tugas

### A. Fitur baru
1. Baca `docs/PROJECT_MAP.md`.
2. Cari fitur serupa yang sudah ada; catat polanya.
3. Tulis rencana: berkas yang diubah/dibuat, perubahan skema, dampak ke tenant/auth/billing.
4. Jika menyentuh Zona Berisiko, minta persetujuan.
5. Implementasi bertahap: skema → backend → frontend → test.
6. Jalankan lint + test + build.
7. Perbarui `docs/PROJECT_MAP.md` bila ada modul/route/tabel/env baru.
8. Laporkan: apa yang diubah, cara menguji, risiko tersisa.

### B. Perbaikan bug
1. Reproduksi atau pahami gejala; minta log/langkah jika kurang.
2. Telusuri akar masalah (jangan menambal gejala).
3. Perbaiki dengan perubahan sekecil mungkin.
4. Tambah/ubah test yang membuktikan bug sudah hilang.
5. Laporkan akar masalah dan berkas yang disentuh.

### C. Refactor
Hanya jika diminta eksplisit. Jaga perilaku identik, ubah dalam langkah kecil, jalankan test di setiap langkah.

### D. Review kode
Periksa berurutan: isolasi tenant → auth/permission → validasi input → error handling → performa query (N+1, index) → konsistensi pola → test.

### E. Tambah halaman/menu baru (Resep standar)
Ikuti urutan terverifikasi berikut agar tidak memicu kegagalan CI (`MenuInventoryTest` / `MenuAuditTest` / `RouteSweepTest`):
1. **Route**: daftarkan di `routes/web.php` atau `routes/roles_and_assessments.php` (tanpa Closure agar `route:cache` aman).
2. **Middleware**: pasang middleware peran (`role:...`), tenant (`tenant` / `school.context`), dan feature/quota (`cbt.enabled`, `tenant.feature`, `tenant.quota`) sesuai modul.
3. **Controller + FormRequest**: buat/perbarui controller di `app/Http/Controllers/<Peran>/` + validasi di `app/Http/Requests/` (logika bisnis berat taruh di `app/Services/`).
4. **View Blade**: buat di `resources/views/<peran>/<modul>/` memakai Tailwind CSS + `layout.css` (tabel **wajib** dibungkus `.table-wrapper`, jangan tambah kelas Bootstrap baru).
5. **Entri sidebar**: tambahkan tautan di `resources/views/<peran>/partials/sidebar.blade.php` (pakai komponen `resources/views/components/sidebar-*.blade.php`).
6. **Audit & inventaris menu**: perbarui/cek `tests/Feature/MenuAuditTest.php` dan `tests/Feature/MenuInventoryTest.php`.
7. **Tes kebocoran antar-tenant**: tambahkan minimal 1 tes (login tenant A → pastikan data tenant B tidak terbaca, tidak bisa diubah, dan tidak muncul di daftar).
8. **Verifikasi**: jalankan `vendor/bin/pint --test <path>`, `composer test` (dan `npm run build` jika menyentuh CSS/JS) hingga hijau.
9. **Peta proyek**: perbarui `docs/PROJECT_MAP.md` bila ada modul/route/tabel/env baru.

---

## 8. Checklist Sebelum Menyatakan "Selesai"

- [ ] Hanya berkas yang perlu yang diubah
- [ ] Mengikuti pola yang sudah ada
- [ ] Query ter-scope tenant (jika menyentuh data)
- [ ] Input divalidasi, error ditangani
- [ ] Tidak ada secret/hardcode baru
- [ ] Lint, test, dan build lulus (atau dinyatakan jelas jika tidak bisa dijalankan)
- [ ] `docs/PROJECT_MAP.md` diperbarui jika struktur berubah
- [ ] Laporan akhir menyebut asumsi dan hal `UNKNOWN`

---

## 9. Format Laporan ke User

Gunakan struktur tetap, singkat:

```
Ringkasan   : <1–2 kalimat>
Perubahan   : <daftar berkas + inti perubahan>
Cara uji    : <perintah/langkah>
Risiko/Asumsi: <jika ada>
Perlu keputusan Anda: <jika ada>
```

---

## 10. Hal yang Dilarang

- Menebak nama field, tabel, endpoint, atau env var.
- Menulis ulang berkas besar bila cukup mengubah beberapa baris.
- Menghapus kode/test yang gagal agar "lulus".
- Mengubah migrasi yang sudah pernah dijalankan.
- Menjalankan perintah destruktif (reset DB, `rm -rf`, force push) tanpa izin.
- Membaca ulang seluruh repo di tiap tugas.
