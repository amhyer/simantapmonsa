# Laporan Audit Mendalam — SIMANTAP

**Tanggal:** 22 Desember 2026
**Basis:** branch `feat/erapor-parity-p5` @ `71b0544` (working tree bersih di awal audit; commit multi-sekolah `8ce20c3^..1ddb636` + `2f148bc` termasuk dalam basis)
**Metode:** eksekusi perintah verifikasi lokal (Composer/PHPUnit/PHPStan/Pint/verifikasi statis/audit dependensi/gitleaks/migrasi terisolasi), telaah manual kode multi-sekolah, dan verifikasi ulang temuan laporan 10 Desember 2026.
**Batas verifikasi:** PHP dijalankan lewat `C:\Users\USER\.config\herd\bin\php84\php.exe` (PHP 8.4.25). `psql`/`createdb` dan `k6` tidak tersedia. Aturan `.agent/rules/simantap-rules.md` melarang `migrate:fresh`/`db:wipe`/seeder pada database non-test, sehingga uji migrasi memakai **database SQLite file terisolasi** di folder temp dan tidak menyentuh `simantap_db`. Tidak ada perubahan kode yang dilakukan oleh audit ini; satu-satunya berkas yang dibuat adalah laporan ini. Tidak ada commit/push. Tidak ada nilai rahasia yang dicetak.
**Catatan lingkungan:** pada 22 Desember 2026 pukul 11.18–11.21 (di tengah sesi audit, setelah rangkaian perintah audit utama dijalankan), beberapa berkas di `app/Models/` dan `app/Services/` berubah di working tree oleh proses lain (bukan oleh sesi audit ini): `app/Models/Exam/Attempt.php`, `app/Models/Exam/Session.php`, `app/Models/Siswa.php`, `app/Models/Tryout/Result.php`, `app/Models/Tryout/Session.php`, `app/Models/User.php`, `app/Services/Exam/TryoutResultProvider.php`, `app/Services/Presensi/IdentityCardService.php`. Perubahan tersebut tidak disentuh/dikembalikan dan dicatat di Lampiran.

---

## 1. Kesimpulan eksekutif

**Suite tes penuh lulus (1.108 tes, 7.284 assertion) dan PHPStan lulus 0 error, tetapi audit menemukan dua masalah kritis pada fitur multi-sekolah/SaaS (potensi kehilangan data massal dan verifikasi domain kustom yang tidak ditegakkan), serta dua gerbang CI yang saat ini merah pada HEAD.**

Temuan P0 (kritis / memblokir rilis):

1. **`TenantController::destroyExpiredTenants()` menghapus permanen semua tenant `aktif=false` dan semua tenant kedaluwarsa tanpa memandang status approval** — termasuk pendaftaran sekolah baru yang masih `pending`, `rejected`, atau sekolah yang dinonaktifkan manual meski masa aktifnya belum habis. Data dihapus lewat `TenantDataDeletionService` (tidak dapat dibatalkan).
2. **Verifikasi DNS domain kustom tidak pernah ditegakkan** — `domain_kustom_verified_at` hanya ditulis oleh aksi manual `verifyCustomDomainDns()`, tetapi resolusi tenant (`IdentifyTenant`), `TrustHosts`, dan `Tenant::portalUrl()` tetap menerima domain kustom tenant aktif yang belum terverifikasi. Domain kustom juga bisa diganti tanpa menghapus status verifikasi lama; validasi `unique` case-sensitive sedangkan service menulis lowercase; verifier DNS mengembalikan `ok=true` untuk sembarang record bila `APP_URL` kosong/localhost.
3. **Gerbang rilis CI saat ini merah pada HEAD** — `tools/verifikasi-perbaikan.php` gagal (62 lulus, 1 gagal) karena tautan `file:///e:/Project/simantap/...` yang salah di `reports/PERF.md:32`, dan `composer audit` gagal (exit 1) karena advisory medium `league/commonmark` (`PKSA-pfdn-kcbw-n4m7`, locked `2.10.14`). Keduanya adalah step blocking di workflow CI (`test.yml` dan `ci.yml`).

Kondisi sehat yang terukur (bukan asumsi):

| Aspek | Status | Bukti |
|---|---|---|
| Suite tes penuh | 🟢 Lulus | `php artisan test` exit 0, 1.665,51 dtk: `tests: 1108, passed: 1107, assertions: 7284, skipped: 1` |
| PHPStan | 🟢 Lulus | exit 0, 243,71 dtk, `{"tool":"phpstan","result":"passed","errors":0}`; baseline menyusut 692→552 entri |
| Audit npm | 🟢 Nol | `npm audit --json` → semua kategori 0; 198 dependensi |
| Migrasi + seeder (SQLite terisolasi) | 🟢 Lulus | 132 migrasi `DONE`, seeding selesai tanpa error, tidak menyentuh `simantap_db` |
| Isolasi tenant pada jalur yang ditelaah | 🟡 Sebagian besar benar | Header `X-Tenant-*` terkunci di produksi; guard lintas tenant pada controller yang ditelaah; storage per-tenant; ada celah di P0-2/P1-2/P1-4 |
| Riwayat rahasia | 🟠 Perlu tindak lanjut | gitleaks full history exit 1: 21 temuan `generic-api-key` di 689 commit; **0 temuan masih ada di HEAD** (semua historis) |
| Uji beban | 🔴 Belum pernah dijalankan | Checklist `docs/LOAD-TEST.md` §6 semua `- [ ]` belum dicentang; `k6` tidak terpasang |

---

## 2. Pemetaan proyek (fakta terukur)

| Dimensi | Nilai |
|---|---|
| Stack | Laravel Framework 13.48.0 · PHP 8.4.25 · PostgreSQL (produksi) · Blade + Tailwind + Alpine.js · Vite 8 |
| Kode aplikasi (`app/`) | 482 berkas PHP · 83.771 baris |
| Controller | 143 berkas PHP · 140 class controller |
| Model Eloquent | 107 berkas |
| Migrasi | 132 |
| Seeder | 8 berkas (`ApiKeySeeder`, `CbtDummySeeder`, `DatabaseSeeder`, `DemoDataSeeder`, `E2eFixtureSeeder`, `E2eSeeder`, `LoadTestSeeder`, `Support/SeedGuard`) |
| View Blade | 364 berkas |
| Job queue | 9 job (`app/Jobs`) |
| Route | `route:list --json` 777 route (769 non-`api/`, 8 berprefiks `api/`); 786 panggilan `Route::` statis (777 di berkas web + 9 di `routes/api.php`): 720 definisi verb + 10 resource/controller |
| Test | 205 berkas `*Test.php` · 1.082 metode tes statis (PHPUnit melaporkan 1.108 tes dengan data provider) |
| CI | `test.yml` 4 job (`phpunit`, `phpunit-postgres`, `browser-smoke`, `e2e`); `ci.yml` 2 job (`no-dev-smoke`, `secret-scan`) + audit Composer/npm blocking |
| Uji beban | hanya `tests/load/k6-smoke.js`; tidak ada hasil eksekusi di `docs/`/`reports/` |

> **Drift dokumentasi:** `README.md` tetap belum akurat untuk angka route: klaim “721 definisi route web + 7 di `routes/api.php`” dan “784 panggilan `Route::`” vs aktual 777 route di `route:list` dan 786 panggilan `Route::`. `README.md:82` juga menyebut audit Composer/npm “advisory”, padahal `ci.yml:96-117` menjadikannya **blocking**. Angka controller/model/migrasi yang diperbarui di `1ffd474` sudah cocok.

---

## 3. Temuan prioritas & rekomendasi perbaikan

### 🔴 P0 — Kritis / memblokir rilis

**P0-1. Penghapusan massal tenant dapat menghapus sekolah `pending`, `rejected`, dan yang dinonaktifkan manual (kehilangan data permanen)**

- **Lokasi:** `app/Http/Controllers/SuperAdmin/TenantController.php:377-396` (`destroyExpiredTenants`), dipanggil route `POST /superadmin/tenants/bulk-destroy-expired` (`routes/web/superadmin.php:19`, throttle 10/menit) dengan tombol di `resources/views/superadmin/tenants/index.blade.php:215`.
- **Fakta:** query memilih `Tenant::where(fn ($q) => $q->whereNotNull('tgl_kedaluwarsa')->where('tgl_kedaluwarsa', '<', $today))->orWhere('aktif', false)->get()`, lalu memanggil `deleteTenantData($tenant)` untuk setiap baris. Kondisi `orWhere('aktif', false)` menangkap:
  - pendaftaran mandiri yang menunggu approval (`aktif=false`, `meta.approval_status='pending'`);
  - pendaftaran yang ditolak (`approval_status='rejected'`);
  - sekolah yang dinonaktifkan manual oleh superadmin meskipun `tgl_kedaluwarsa` masih di masa depan;
  - sekolah `aktif=true` yang sudah lewat tanggal kedaluwarsa, **tanpa masa tenggang** (grace period tidak dihitung di jalur ini).
- **Kontras dengan `destroy()`:** `TenantController.php:358-375` melindungi sekolah `aktif` yang belum kedaluwarsa kecuali `force`/`confirm=1`, tetapi tetap mengizinkan penghapusan permanen tenant `aktif=false` (pending/rejected/nonaktif) tanpa `force`.
- **Dampak:** kehilangan data permanen (siswa, nilai, e-rapor, pengguna, berkas storage) hanya dengan satu klik konfirmasi; teks konfirmasi hanya menyebut “melewati masa aktif atau nonaktif” tanpa membedakan status. Tidak ada audit log per-tenant di jalur ini.
- **Bukti cakupan tes:** `tests/Feature/SuperAdminAccessTest.php:65-110` hanya menyiapkan satu tenant aktif belum kedaluwarsa dan satu tenant aktif kedaluwarsa; **tidak menguji** tenant `pending`, `rejected`, atau `aktif=false` belum kedaluwarsa.
- **Rekomendasi:**
  1. Batasi pembersihan massal hanya pada tenant yang benar-benar memenuhi kriteria retensi (mis. `aktif=true`, `approval_status='approved'`, `tgl_kedaluwarsa` + grace + masa retensi < hari ini), atau ubah menjadi pilihan eksplisit per tenant (checkbox/ID).
  2. Jangan pernah memakai `orWhere('aktif', false)` untuk penghapusan data. Status `pending`/`rejected`/`nonaktif` harus ditangani proses terpisah yang dapat dipulihkan.
  3. Wajibkan konfirmasi berlapis (`force` + ketik nama/frasa) untuk bulk destroy, catat audit log, dan cron pembersihan harus memakai kriteria yang sama.
  4. Tambahkan tes regresi untuk `pending`, `rejected`, `aktif=false` belum kedaluwarsa, `aktif=true` dalam grace, dan `aktif=true` lewat retensi.

**P0-2. Verifikasi DNS domain kustom bersifat kosmetik dan tidak ditegakkan di jalur akses**

- **Lokasi:** `app/Http/Controllers/SuperAdmin/TenantController.php:212-234` (`verifyCustomDomainDns`), `app/Http/Middleware/IdentifyTenant.php:274-293` (`resolveByCustomDomain`), `app/Http/Middleware/TrustHosts.php:110-133` (`activeCustomDomains`), `app/Modules/Tenant/Models/Tenant.php:151-176` (`portalUrl`), `app/Services/SuperAdmin/TenantSubscriptionService.php:15-52`, `app/Services/Tenant/CustomDomainDnsVerifier.php:84-92`.
- **Fakta:**
  - `verifyCustomDomainDns()` menulis `meta.domain_kustom_verified_at` (atau menghapusnya bila gagal), tetapi **tidak ada satu pun pembaca** `domain_kustom_verified_at` di middleware/resolusi/URL portal. `resolveByCustomDomain()` mencari tenant aktif hanya berdasarkan `domain_kustom`, `TrustHosts::activeCustomDomains()` memasukkan semua `domain_kustom` tenant aktif tanpa cek verifikasi, dan `portalUrl()` memakai `domain_kustom` bila terisi.
  - `TenantSubscriptionService::updateSubscription()` mengganti `domain_kustom` (di-lowercase) tetapi tidak menghapus `domain_kustom_verified_at`/`domain_kustom_dns_*` di `meta`, sehingga status verifikasi domain lama dapat terbawa ke domain baru.
  - Validasi di `TenantController::update()` (`:196`) memakai `unique:tenants,domain_kustom` yang case-sensitive, sedangkan service menormalkan input ke lowercase; input `SEKOLAH.sch.id` bisa lolos validasi terhadap baris `sekolah.sch.id` lalu menabrak unique index (500) atau menyisakan metadata verifikasi basi.
  - `CustomDomainDnsVerifier::verify()` mengembalikan `ok=true` (`status=resolved`) untuk **sembarang** domain yang punya record CNAME/A/AAAA bila `expected_host` kosong atau `localhost`/`127.0.0.1`/`::1` (`:84-92`); bila `APP_URL` salah konfigurasi, semua domain lolos verifikasi.
  - Domain kustom diperiksa lebih dulu daripada subdomain (`IdentifyTenant.php:32-35`).
- **Dampak:** domain yang belum/tidak pernah diarahkan ke platform dapat dipakai untuk mengakses portal tenant (domain squatting/hijack arah login, cookie/URL redirect ke domain tidak terverifikasi), status verifikasi lama menyesatkan operator, dan kesalahan konfigurasi `APP_URL` lolos diam-diam.
- **Rekomendasi:**
  1. Buat satu sumber kebenaran (mis. `Tenant::hasVerifiedCustomDomain()`): domain harus sama persis (lowercase, trim) dengan `meta.domain_kustom_verified_at` yang valid dan belum dicabut; tegakkan di `IdentifyTenant`, `TrustHosts`, dan `portalUrl` (tolak/fallback ke subdomain bila belum terverifikasi).
  2. Hapus seluruh `meta.domain_kustom_dns_*` + `domain_kustom_verified_at` saat `domain_kustom` berubah; normalisasi lowercase sebelum validasi dan gunakan aturan unique case-insensitive (mis. `Rule::unique` pada nilai lowercase / functional index).
  3. `CustomDomainDnsVerifier` harus fail-closed bila host pusat tidak bisa ditentukan (kecuali di unit test dengan resolver mock), jangan `ok=true` untuk localhost/IP.
  4. Tambahkan tes: host belum terverifikasi ditolak, domain berubah wajib verifikasi ulang, variasi kapitalisasi domain, dan kasus `APP_URL` localhost.

**P0-3. Dua gerbang CI/release saat ini gagal pada HEAD**

- **`tools/verifikasi-perbaikan.php`:** exit 1, `=== Ringkasan: 62 lulus, 1 gagal ===`; kegagalan: `Tautan Markdown relatif menunjuk berkas yang ada: reports/PERF.md -> file:///e:/Project/simantap/resources/css/tka-statistik.css`. Penyebab: `reports/PERF.md:32` memakai URL `file:///e:/Project/simantap/resources/css/tka-statistik.css` (path root proyek lama, tanpa `monsa`); berkas aktual `resources/css/tka-statistik.css` ada. Step “Verifikasi statis perbaikan” di `.github/workflows/test.yml` menjalankan skrip ini sebelum PHPUnit.
- **`composer audit --no-interaction`:** exit 1; 1 advisory medium `league/commonmark` `PKSA-pfdn-kcbw-n4m7` / `GHSA-3jp3-hwvj-8g9p`, judul “max_autocompleted_cells and max_placeholder_entries can be sidestepped: ~32 KB of Markdown exhausts a 128M memory_limit”, rentang terdampak `>=2.6.0,<2.11.1`, versi terkunci `2.10.14`, dilaporkan `2026-12-22T01:50:11Z`. Step “Composer security audit (blocking)” di `.github/workflows/ci.yml:96-114` menjadikan ini blocking (berbeda dengan klaim README “advisory”).
- **Rekomendasi:** perbaiki tautan di `reports/PERF.md` (relatif atau path yang benar) dan jalankan ulang skrip verifikasi; perbarui `league/commonmark` ke versi ditambal (`>=2.11.1`) melalui `composer update league/commonmark` lalu jalankan audit ulang; perbaiki dokumentasi README tentang audit blocking. Setelah itu, pastikan kembali seluruh job CI hijau. (Catatan tooling: `composer test` juga gagal karena Composer memutus proses di 300 dtk — lihat P1-7.)

---

### 🟠 P1 — Segera (1–2 minggu)

**P1-1. Pendaftaran sekolah mandiri default langsung aktif tanpa approval dan tanpa verifikasi email/NPSN**

- **Fakta:** `config/simantap.php:50-56` default `school_registration_enabled=true`, `school_registration_require_approval=false`, trial 30 hari. `RegisterSekolahController.php:117` menghitung `$autoAktif = ! config(...require_approval, false)`, lalu `:152-180` membuat tenant `aktif=true` dengan `approval_status='approved'`, `:183-194` membuat admin `aktif=true`, dan `:236-251` **auto-login** admin sebelum email diverifikasi. `meta.email_verification_token_hash` disimpan, tetapi akun sudah aktif. `meta.npsn_verified=false` dan `Tenant::isNpsnVerified()` (`Tenant.php:130-135`) hanya mengecek format 8 digit (bukan kepemilikan NPSN). Validasi `nama_pengguna` (`:97`) hanya unik untuk `whereNull('tenant_id')`, sehingga nama pengguna sama boleh ada di banyak tenant. `GET /sekolah/status/{uuid}` tidak di-throttle. `.env.production.example:117` menyetel `SIMANTAP_SCHOOL_REGISTRATION_REQUIRE_APPROVAL=true`, tetapi default kode tetap tidak aman bila env tidak diisi; `README.md:123` justru mengklaim pendaftaran publik membuat akun **nonaktif**.
- **Dampak:** siapa pun dapat mendaftarkan “sekolah” palsu, langsung mendapat akun admin aktif dan sesi login (30 hari trial), memakai nama sekolah/NPSN format valid secara bebas, dan memicu abuse kuota/storage/email.
- **Rekomendasi:** default `require_approval=true` untuk semua lingkungan kecuali test/local eksplisit; jangan aktifkan/auto-login sebelum verifikasi email (dan approval superadmin); validasi NPSN terhadap sumber resmi sebelum aktivasi; throttle endpoint status; putuskan kebijakan uniqueness `nama_pengguna` lintas tenant (termasuk alur login) dan selaraskan README.

**P1-2. `EraporXspBackupService::restoreFromXsp()` dapat memilih tenant salah dan meninggalkan `TenantContext`**

- **Fakta:** `app/Services/Backup/EraporXspBackupService.php:89-107`: `$tenantId = $tenantId ?? auth()->user()?->tenant_id ?? TenantContext::id();` lalu bila masih null memilih `Tenant::where('npsn', $npsn)->first() ?? Tenant::first()`, dan selanjutnya `TenantContext::set($tenantId)` tanpa `try/finally` untuk mengembalikan context sebelumnya. Satu-satunya pemanggil saat ini (`Admin\BackupController.php:208`) memberikan `tenantId` dari `resolveTenantScope()`, tetapi CLI/queue/pemanggil baru tanpa `tenantId` dapat memulihkan data ke tenant pertama secara acak, dan context bocor ke sisa proses.
- **Rekomendasi:** wajibkan `tenantId` eksplisit atau cocokkan NPSN secara unik dan gagal jika tidak cocok (hapus fallback `Tenant::first()`); bungkus eksekusi dengan `try/finally` yang mengembalikan `TenantContext` sebelumnya; tambahkan tes CLI tanpa tenant.

**P1-3. Backup dari dashboard superadmin memblokir request HTTP (`dispatch_sync`)**

- **Fakta:** `app/Http/Controllers/SuperAdmin/PlatformMonitoringController.php:163-176` memanggil `dispatch_sync(new ExportBackupJob((int) $tenant->id))` di dalam request. `ExportBackupJob` (`app/Jobs/ExportBackupJob.php:20-27`) memiliki `$timeout=300` dan menulis seluruh arsip backup secara streaming di proses yang sama; request dapat menggantung sampai pekerjaan selesai/timeout, menahan worker PHP dan koneksi.
- **Rekomendasi:** dispatch asynchronous ke queue (`dispatch()`), tampilkan status/progress melalui polling atau flash + audit; sediakan fallback/lock yang sudah ada (`ShouldBeUnique`) dan batasi ukuran/tenan.

**P1-4. `NilaiErapotAuditService::verifikasi()` tanpa `$tenantId` memindai audit lintas tenant**

- **Fakta:** `app/Services/NilaiErapotAuditService.php:108-171` hanya memfilter tenant bila `$tenantId !== null` (`whereHas('nilaiErapot', ... tenant_id)`). Bila dipanggil dengan null saat `TenantContext` aktif, query memeriksa seluruh `NilaiErapotAudit` dari semua tenant; model `NilaiErapotAudit` tidak memiliki scope tenant/`tenant_id`. Pemanggil saat ini hanya console (`ExamPreflightCommand.php:72` sengaja global; `VerifikasiAuditNilai` mendukung `--tenant`), belum ditemukan eksposur web, tetapi pola ini mudah menjadi kebocoran logika jika dipanggil dari job/tenant context.
- **Rekomendasi:** bila `$tenantId === null`, gunakan `TenantContext::id()` sebagai default; sediakan opsi eksplisit `--all-tenants` untuk console global; tambahkan indeks/filter tenant dan tes dengan dua tenant.

**P1-5. Riwayat git masih menyimpan 21 temuan gitleaks (semua sudah tidak ada di HEAD) dan kredensial lama perlu dipastikan dirotasi**

- **Fakta:** `gitleaks detect --source=. --no-banner` (full history) exit 1 dalam 12,45 dtk: “689 commits scanned”, 21 `generic-api-key`; **0 dari 21 temuan masih ada di HEAD** (verifikasi pencocokan secret ke file saat ini = `False` untuk semua). Sebaran: 10 test, 4 docs, 2 config, 5 app/script. Contoh lokasi/commit: `app/Services/Backup/EraporXspBackupService.php:47` (`2eb2d9e`), `app/Services/SchoolDataService.php:11` (`0a54efd`), `setup_api_key.php:33` (`dfa9525`), `dapodik-bridge/config.json:3,5` (`898ce58`), `docs/PRESENSI-BRIDGE-TCP.md:102` (`897ada8`), `docs/PERBAIKAN-ISOLASI-DAPODIK-2026-11-08.md:29` (`b73ed95`), plus fixture test (`BackupSigningTest.php:162-163`, `SchoolLookupTest.php:69`, `DapodikBridgeSyncTest.php:68`, `TotpServiceTest.php:29`, `tools/e2e-go/internal/runner/browser_test.go:10`). CI `ci.yml` sudah punya job `secret-scan` (gitleaks-action) tetapi tidak ada `.gitleaks.toml`/`.gitleaksignore` di repo. Nilai rahasia tidak dicetak dalam laporan ini.
- **Rekomendasi:** putuskan setiap temuan: rotasi kredensial yang mungkin nyata (prioritas token/password Dapodik lama), klasifikasikan fixture uji sebagai false-positive dengan allowlist yang sempit, dan pertimbangkan rewrite riwayat (`git filter-repo`) bila ada kredensial nyata; dokumentasikan keputusan.

**P1-6. Uji beban go-live belum pernah dijalankan; default cache/queue masih database**

- **Fakta:** `docs/LOAD-TEST.md` §6 berisi 7 checklist yang semuanya masih `- [ ]`; hanya ada `tests/load/k6-smoke.js`; `k6` tidak tersedia di mesin ini dan tidak ada laporan hasil uji beban di `docs/`/`reports/`. `reports/PERF.md` adalah sweep statis SQLite 19 November 2026, bukan hasil uji beban. Default `.env.example`/`.env.production.example`/`config/cache.php`/`config/queue.php` memakai `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`; Redis hanya opsional di `docs/DEPLOY.md`. `.env` lokal saat ini: `SESSION_DRIVER=file`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`.
- **Dampak:** kesiapan produksi multi-sekolah belum terbukti pada trafik realistis; keputusan “database dulu” belum diuji terhadap beban dan tidak ada ambang lulus yang tercatat.
- **Rekomendasi:** jalankan skenario `docs/LOAD-TEST.md` di staging dengan data realistis, catat RPS/VU/error/queue; putuskan migrasi Redis untuk session/cache/queue berdasarkan hasil; pertahankan `SIMANTAP_CBT_ENABLED=false` sampai lulus.

**P1-7. Mutu statis/UI dan tooling tes: baseline besar, Pint global gagal, utang inline/CSP meningkat, `composer test` timeout**

- **Fakta terukur:**
  - PHPStan: exit 0, 0 error, 243,71 dtk; baseline `phpstan-baseline.neon` sekarang **552 entri / 3.313 baris** (turun dari 692 entri / 4.153 baris di `33029da`), tetapi masih besar.
  - Pint `--test` atas seluruh repo: exit 1, 492,82 dtk, **8 berkas tidak patuh**: `app/Http/Controllers/Admin/CetakController.php`, `app/Http/Controllers/Admin/SchoolNotificationController.php`, `app/Models/MenuUsageDaily.php`, `app/Services/Cetak/RaporCetakService.php`, `app/Services/Dapodik/DapodikClient.php`, `routes/web/guru.php`, `tests/Feature/CetakTest.php`, `tests/Feature/TranskripTest.php`. CI hanya memeriksa subset direktori (`app/Http/Requests/Cbt`, `Tryout`, `Admin`, `app/Services/Backup`), sehingga 8 berkas ini lolos dari gerbang CI.
  - Inline view: **9.480** atribut `style="..."` di 320 dari 364 berkas Blade (laporan 10 Des sebelumnya menyebut 7.093 di P1-4 dan 8.356 di P2-2 — sudah tidak konsisten); **100** blok `<script>` inline tanpa `src` (sebelumnya 89); **444** atribut handler inline (`onclick` 289, `onchange` 118, `onsubmit` 4, `oninput` 9, `onload` 6, `onmouseover` 8, `onmouseout` 8, `onkeyup`/`onkeydown` 1+1; sebelumnya 381).
  - CSP: `config/security.php:118` default `content_security_policy` = `env('SECURITY_CSP', '')` kosong, sehingga header CSP tidak terpasang default; mode Report-Only (`SIMANTAP_CSP_REPORT_ONLY`) tersedia dan `.env.production.example:147` menyetel true, tetapi tetap bergantung konfigurasi.
  - `composer test --no-interaction`: exit 1 dalam 304,88 dtk — `artisan test --exclude-group=slow` melebihi timeout proses Composer 300 dtk dan tidak menghasilkan ringkasan tes. Full `php artisan test` langsung lulus dalam 1.665,51 dtk (27m45,51s), mendekati batas timeout CI 35 menit (di Windows; CI Linux bisa berbeda) dan `test:parallel` sudah tersedia.
- **Rekomendasi:** pertahankan aturan baseline hanya menyusut; jadikan Pint seluruh repo bertahap (minimal perbaiki 8 berkas); siapkan CSP Report-Only → enforce; kurangi inline style/script/handler; naikkan `process-timeout` Composer atau ubah skrip `composer test` ke `test:parallel`/timeout memadai dan samakan dengan CI.

---

### 🟡 P2 — Rutin (sprint berikutnya)

**P2-1. Branding tenant basi hingga 5 menit setelah rename oleh superadmin**

- `AppServiceProvider.php:194-293` meng-cache `tenant-nama-{id}` dan `root-sekolah-nama` selama 300 detik. `Tenant::booted()` (`Tenant.php:204-240`) menghapus cache `tenant:subdomain`, `tenant:domain`, `tenant:id`, `tenant:features`, TrustHosts, dan existence, tetapi **tidak** menghapus key branding. Hanya `Admin\SekolahController` dan `SchoolDataAvailabilityService` yang menghapus key branding; perubahan via `SuperAdmin\TenantController`/`TenantSubscriptionService` (rename) tidak. Dampak: nama sekolah lama tampil s.d. 5 menit.
- Rekomendasi: pusatkan invalidasi branding di observer/model event `Tenant` (key tenant + `root-sekolah-nama`).

**P2-2. God class >700 baris bertambah dari 6 menjadi 11**

| Berkas | Baris (22 Des) | Catatan vs laporan 10 Des |
|---|---:|---|
| `app/Http/Controllers/SuperAdmin/TenantController.php` | 798 | 769 → +29 |
| `app/Services/SuperAdmin/BuktiCollector.php` | 787 | 789 → −2 |
| `app/Services/Tka/TkaAdaptiveBankService.php` | 748 | 748 → tetap |
| `app/Services/Cetak/RaporCetakService.php` | 737 | 727 → +10 |
| `app/Services/Exam/ExamReconciliationService.php` | 733 | 727 → +6 |
| `app/Services/Backup/EraporXspRecordsImporter.php` | 726 | baru >700 |
| `app/Services/Backup/EraporXspBackupService.php` | 718 | baru >700 |
| `app/Http/Controllers/Admin/DataReferensiController.php` | 717 | baru >700 |
| `app/Http/Controllers/Guru/PerangkatController.php` | 712 | 712 → tetap |
| `app/Http/Controllers/Guru/KehadiranController.php` | 706 | baru >700 |
| `app/Http/Controllers/Admin/CetakController.php` | 703 | baru >700 |

- Rekomendasi: pecah bertahap (ekstrak service/action) dan tetapkan batas wajar ±400 baris untuk berkas baru.

**P2-3. Drift dokumentasi & README pasca-`1ffd474`**

- `1ffd474` memperbaiki angka controller (143 berkas/140 controller), model (107), dan migrasi (132) — ketiganya kini sesuai aktual. Namun angka route masih salah (klaim 721 definisi web + 7 api dan 784 panggilan `Route::`; aktual 777 route `route:list`, 786 panggilan `Route::`), deskripsi CI “advisory” bertentangan dengan `ci.yml` yang blocking, dan klaim “pendaftaran publik membuat akun nonaktif” bertentangan dengan default auto-aktif (P1-1).
- `reports/PERF.md:32` menautkan URL `file:///e:/Project/simantap/...` yang salah (penyebab P0-3).
- Rekomendasi: perbarui README + tautan laporan; jadikan `tools/verifikasi-perbaikan.php` wajib hijau.

**P2-4. `User` tidak memiliki scope tenant global — perlindungan bergantung disiplin query**

- `app/Models/User.php:112-122` hanya menyediakan `scopeForSchool()` (fail-closed di multi-sekolah bila tanpa konteks), tanpa `TenantScope`/`BelongsToTenant`; `User::query()` tanpa filter mengembalikan pengguna semua tenant. Telaah `8ce20c3..1ddb636` menemukan controller yang diubah sudah memakai guard (`UserAccountService::ensureAccountAccessible`, `accountsQuery()`, `authorizeGuruSameTenant`, `authorizeGuruInBinaan`, `User::forSchool()`), dan `DashboardController::admin` meng-global-count hanya saat single-school (`abort_if(multi_tenant_enabled || Tenant::hasAnyTenant(), 403)`), jadi **tidak ditemukan kebocoran aktif** di jalur yang ditelaah. Namun satu query `User::query()` baru di luar scope berisiko langsung bocor lintas sekolah.
- Rekomendasi: pertimbangkan global scope/guard konteks untuk `User` (dengan bypass eksplisit untuk superadmin/console) atau minimal tes statis/lint yang menolak `User::query()` tanpa scope di area sekolah.

---

### 🟢 P3 — Higienis / kapan pun

- `composer.json` sudah memakai nama `simantap/simantapmonsa` (temuan P3 lama selesai), dan `policy.advisories.block=true` sudah ada — namun tetap perlu update lock mengikuti P0-3.
- `.env` lokal tidak memiliki `SIMANTAP_MULTI_TENANT`, `SIMANTAP_ALLOW_TENANT_HEADERS`, `SIMANTAP_SCHOOL_REGISTRATION*`, `SIMANTAP_SUBSCRIPTION_GRACE_DAYS` (default berlaku); `.env.production.example` tidak memuat blok Redis. Pastikan konfigurasi produksi ditinjau saat memutuskan Redis/grace.
- Grace period `IdentifyTenant::isSubscriptionBlocked()` (`:322-337`) mengembalikan `false` (fail-open) saat `PlatformSettingService` melempar exception; pertimbangkan fail-closed/logging untuk produksi.
- `GET /sekolah/status/{uuid}` tanpa throttle dan `/csp-report` dikecualikan dari session/CSRF/tenant secara sengaja — dokumentasikan/tambah throttle.
- `PHPStan baseline` masih 552 entri; lanjutkan pembakaran bertahap; evaluasi `php artisan test --parallel` (sudah ada `test:parallel`) mengingat suite penuh 27m45s di mesin ini.

---

### Bagian A — Ringkasan eksekusi perintah (detail di §5)

| # | Perintah | Hasil aktual | Durasi / catatan |
|---|---|---|---|
| 1 | `composer install` | “Nothing to install, update or remove”; pembuatan autoload optimized macet >10 menit (dihentikan) pada 38.092 berkas `vendor/google/apiclient-services`; autoload non-optimized berhasil dibuat | `composer.json`/`composer.lock` tidak berubah; vendor siap untuk tes |
| 1b | `composer test --no-interaction` | exit 1; timeout proses 300 dtk; tidak ada ringkasan tes | 304,88 dtk |
| 1c | `php artisan test` (langsung, memory_limit 1536M) | exit 0; `{"tool":"phpunit","result":"passed","tests":1108,"passed":1107,"assertions":7284,"duration_ms":1661371,"skipped":1}` | 1.665,51 dtk (27m45,51s) |
| 2 | `vendor/bin/phpstan analyse --memory-limit=1G --no-progress` | exit 0; `{"tool":"phpstan","result":"passed","errors":0}`; 0 error di luar baseline | 243,71 dtk; baseline 552 entri (turun dari 692) |
| 3 | `vendor/bin/pint --test` | exit 1; 8 berkas tidak patuh (daftar di P1-7) | 492,82 dtk |
| 4 | `php tools/verifikasi-perbaikan.php` | exit 1; `=== Ringkasan: 62 lulus, 1 gagal ===`; tautan rusak di `reports/PERF.md` | step CI blocking |
| 5 | `composer audit --no-interaction` | exit 1; 1 medium `league/commonmark` (`PKSA-pfdn-kcbw-n4m7`, locked 2.10.14) | laporan advisory 2026-12-22T01:50:11Z |
| 5b | `npm audit --json` | exit 0; 0 kerentanan; 198 dependensi (prod 20, dev 139, optional 69) | — |
| 6 | `gitleaks detect --source=. --no-banner` | exit 1; 689 commit, 17,13 MB, 21 temuan `generic-api-key`; **0 masih ada di HEAD** | 12,45 dtk; laporan JSON di temp |
| 7 | `php artisan migrate:fresh --seed --force` (SQLite file terisolasi) | exit 0; 132 migrasi selesai; seeding selesai (`Seed berhasil!`) | database `simantap_db` tidak disentuh; `psql`/PostgreSQL tidak tersedia |

### Bagian B — Telaah mendalam commit multi-sekolah (`8ce20c3^..1ddb636` + `2f148bc`)

| Area | Status | Bukti / temuan |
|---|---|---|
| Isolasi query `User` lintas sekolah | 🟡 Sebagian besar aman, ada risiko desain | `8ce20c3` menambah guard di controller yang diubah: `UserAccountService::ensureAccountAccessible` (edit/update/destroy/reset/toggle), `accountsQuery()` (403 bila tanpa tenant di multi-sekolah), `Kepsek\SupervisiPmController::authorizeGuruSameTenant`, `Pengawas` `authorizeGuruInBinaan`, `impersonateGuru` memakai `User::forSchool()`, validasi username create/update tenant-scoped. `PresensiKartuController` sengaja global (keunikan QR). `DashboardController::admin` global-count hanya single-school (`:44`). `User` tetap tanpa `TenantScope` (P2-4). Tidak ditemukan kebocoran aktif. |
| Kunci header `X-Tenant-*` | 🟢 Aman | `IdentifyTenant::allowsExplicitTenantHeaders()` (`:152-160`) hanya mengizinkan header bila `simantap.allow_tenant_headers` true; default `null` = hanya `runningUnitTests()`; `.env.production.example:110` false. Subdomain/domain kustom butuh `multi_tenant_enabled=true`; user login beda tenant → 403 (`:79-86`), pengawas dibatasi `terhubung_dengan`/session; superadmin bypass hanya `/superadmin*` atau tanpa subdomain/domain; `TenantContext` dikembalikan di `finally` (`:103-109`). |
| Alur subdomain | 🟢 Aman | `IdentifyTenant::resolveBySubdomain()` exact lowercase, cache array skalar 60 dtk; tidak dikenal/nonaktif → 404; kedaluwarsa lewat grace → 402; user tenant mismatch → 403; logout dikecualikan dari blokir. |
| Cache `resolveById` | 🟢 Benar (dengan celah branding) | `IdentifyTenant::resolveById()` (`:298-316`) menyimpan array skalar 60 dtk; `Tenant::booted()` menghapus `tenant:id`, `tenant:subdomain`, `tenant:domain`, `tenant:features`, TrustHosts, existence pada saved/deleted. Branding (`tenant-nama-*`, `root-sekolah-nama`) tidak dihapus saat rename superadmin (P2-1). |
| Isolasi storage per tenant | 🟢 Benar | Path terverifikasi: `private/identitas/tenant-{id}` & `identitas/tenant-{id}` (`DataReferensiController:572-575`, `Kepsek:198`), `ttd-guru/tenant-{id}` (`TandaTanganController:76`), `ttd_pengawas/tenant-{id}` (`Pengawas:414`), `private/bukti-bayar-tenant/{id}` + cek tenant invoice (`SchoolBillingController:78-96`), `backups/tenant-{id}` (`BackupDirectory:30-39`), `elearning/tenant-{id}` + `tenants/{id}` (`TenantQuotaService:242`), `settings-t{id}.json`. `TenantDataDeletionService` membersihkan path tersebut (validasi tanpa `..`), urutan child→parent di PostgreSQL + cleanup setelah commit. (Catatan: tabel FK baru wajib ditambahkan ke daftar/urutan agar tidak yatim.) |
| Branding dinamis | 🟡 Benar untuk isolasi, basi saat rename | `AppServiceProvider.php:194-293` & `setting()` helpers memakai `platform_name`/`SIMANTAP_MONSA`, cache per tenant id (`tenant-nama-{id}`) dan root (`root-sekolah-nama`) 300 dtk; superadmin tanpa konteks = “Administrator Sistem”; tidak ada kebocoran lintas tenant. Cache tidak diinvalidasi saat rename superadmin (P2-1). |
| SaaS grace period | 🟢 Benar (catatan fail-open) | `PlatformSettingService::subscriptionGraceDays()` clamp 0..60; `IdentifyTenant::isSubscriptionBlocked()` memblokir bila `expiry + grace < today` (batas hari ini masih boleh); exception → `false` fail-open (P3). `.env.production.example` `GRACE_DAYS=7`, `.env.example` 0. |
| Verifier DNS & domain kustom | 🔴 Tidak ditegakkan | Temuan P0-2 lengkap: `domain_kustom_verified_at` tidak dibaca `IdentifyTenant`/`TrustHosts`/`portalUrl`; update domain tidak clear meta; unique case-sensitive vs lowercase; verifier lolos untuk localhost/APP_URL kosong. |
| Auto-semester | 🟢 Benar | Migrasi `2026_11_23_170001_add_tenant_id_to_mata_pelajaran_and_semesters` memberi composite unique `semesters_tenant_semester_id_unique`; fresh migrate 132 migrasi sukses di SQLite terisolasi; penamaan file settings per tenant cocok dengan cleanup. |
| API key & endpoint publik | 🟢 Aman (catatan desain) | `ApiKey` tidak tenant-scoped, tetapi `ApiKeyMiddleware` memvalidasi hash SHA-256, aktif/kedaluwarsa, ability, user aktif/arsip, dan menolak user tanpa tenant di multi-sekolah; `IdentifyTenant` berjalan setelahnya di API; `/dapodik/ping` hanya throttle 60/menit & respons sederhana; `/sekolah/lookup` throttle `sekolah-lookup` 10/menit per IP (tanpa auth, mengembalikan data Dapodik berdasarkan NPSN 8 digit). |
| Backup & restore | 🟠 Ada risiko | `EraporXspBackupService::restoreFromXsp` (P1-2) dan `PlatformMonitoringController::triggerBackup` sync (P1-3); `ExportBackupJob` menolak job global di multi-tenant (`:53-55`), seluruh 9 job menyentuh `TenantContext`; scheduler backup per-tenant 02:00, preflight ujian 05:00, refresh TKA 6 jam, pruning menu 03:30, reminder 07:30, finalize CBT/Tryout tiap menit — terdaftar di `routes/console.php`. |
| Audit e-Rapor | 🟠 Celah scope | `NilaiErapotAuditService::verifikasi()` tanpa argumen tenant memindai semua tenant (P1-4); `2f148bc` mengganti `withoutGlobalScopes()` dengan `withoutGlobalScope(TenantScope::class)` (sudah benar); hanya pemanggil console. |
| Registrasi mandiri | 🟠 Default tidak aman | P1-1: auto-aktif & auto-login default, sebelum verifikasi email; NPSN hanya format; username unik hanya untuk `tenant_id NULL`; status unthrottled. |

### Bagian C — Verifikasi temuan laporan 10 Desember 2026

| Temuan lama | Status 22 Desember 2026 | Bukti |
|---|---|---|
| PHPStan baseline 692 error / 4.153 baris | 🟡 Membaik, masih besar | Sekarang 552 entri / 3.313 baris; PHPStan exit 0, 0 error di luar baseline |
| Catch kosong `RoleTaskSummaryService` dkk. | ⚪ Tidak diverifikasi ulang di sesi ini | Di luar cakupan perintah audit; tidak ada klaim perubahan |
| Rotasi kredensial Dapodik lama | 🔴 Belum terbukti / riwayat masih ada | gitleaks full history menemukan 21 temuan historis (0 di HEAD), termasuk `dapodik-bridge/config.json`, `setup_api_key.php`, `SchoolDataService`; tidak ada nilai dicetak |
| gitleaks di CI | 🟢 Ada, tetapi riwayat belum bersih | `.github/workflows/ci.yml` job `secret-scan` (gitleaks-action v2), tanpa `.gitleaks.toml`/`.gitleaksignore`; full-history scan exit 1 (21 temuan) |
| CSP belum dipasang | 🔴 Masih | `config/security.php:118` `SECURITY_CSP` default kosong; inline style 9.480 (naik dari 7.093/8.356), script inline 100 (dari 89), handler inline 444 (dari 381) |
| Angka README | 🟡 Sebagian diperbaiki `1ffd474` | Controller 143 file/140 class, model 107, migrasi 132 cocok; route masih drift (721+7 vs 777 route:list; 784 vs 786 panggilan `Route::`); deskripsi audit CI & pendaftaran nonaktif tidak cocok dengan kode |
| God class 650–790 baris (6 berkas) | 🔴 Bertambah | 11 berkas >700 baris; TenantController 798, RaporCetakService 737, ExamReconciliationService 733 (+), 5 berkas baru >700 |
| `composer.json` name `laravel/laravel` | 🟢 Selesai | `simantap/simantapmonsa` |
| Uji beban k6 belum dijalankan | 🔴 Masih | 7 checklist `docs/LOAD-TEST.md` kosong, tidak ada `k6`, hanya `k6-smoke.js`; `reports/PERF.md` statis SQLite 19-11-2026 |
| Cache/queue Redis vs database | 🔴 Masih database default | `.env.example`, `.env.production.example`, `config/cache.php`, `config/queue.php` default database; `.env` lokal session=file, cache/queue=database |

---

## 4. Urutan pengerjaan yang saya rekomendasikan

| # | Tindakan | Estimasi | Dampak |
|---|---|---|---|
| 1 | **P0-1**: perketat `destroyExpiredTenants` (hapus `orWhere('aktif', false)`, hanya tenant approved+expired+retensi; konfirmasi berlapis; audit log) + tes pending/rejected/disabled/grace | 0,5 hari | Menutup risiko kehilangan data permanen |
| 2 | **P0-2**: tegakkan `domain_kustom_verified_at` di `IdentifyTenant`/`TrustHosts`/`portalUrl`; clear meta saat domain berubah; unique case-insensitive; verifier fail-closed + tes | 1 hari | Menutup domain hijack/verifikasi palsu |
| 3 | **P0-3**: perbaiki tautan `reports/PERF.md`, update `league/commonmark` ≥2.11.1, perbaiki 8 berkas Pint, jalankan ulang verifikasi/audit/CI | 0,5 hari | Mengembalikan gerbang rilis hijau |
| 4 | **P1-1**: default require approval, verifikasi email sebelum aktif, validasi NPSN, throttle status, kebijakan username + selaraskan README | 1–2 hari | Menutup pendaftaran sekolah palsu/abuse |
| 5 | **P1-2/P1-3/P1-4**: wajibkan tenant eksplisit + `try/finally` restore XSP; jadikan backup superadmin async; default tenant pada verifikasi audit e-Rapor | 1–2 hari | Menutup salah-tenant/blocking/scan lintas tenant |
| 6 | **P1-5**: rotasi/verifikasi kredensial historis, allowlist fixture ketat, putuskan rewrite riwayat | 0,5–1 hari (operasional) | Kebersihan rahasia |
| 7 | **P1-6**: jalankan skenario k6 di staging dengan data realistis, catat hasil, putuskan Redis vs database | 1–2 hari (staging) | Bukti kesiapan go-live |
| 8 | **P1-7/P2-1/P2-2/P2-3/P2-4**: baseline menyusut, CSP Report-Only→enforce, invalidasi cache branding di model, pecah god class, perbarui README/LOAD-TEST, scope `User`/tes statis | sprint terpisah | Mutu & konsistensi jangka panjang |

---

## 5. Lampiran — bukti verifikasi sesi ini

```text
Lingkungan
  branch/HEAD        : feat/erapor-parity-p5 @ 71b0544
  working tree awal  : bersih (sebelum laporan ini; perubahan eksternal 11.18-11.19 dicatat di bawah)
  PHP                : 8.4.25 (C:\Users\USER\.config\herd\bin\php84\php.exe)
  Laravel            : 13.48.0
  Composer           : 2.11.4 (2026-12-09 16:36:26)
  Node/npm audit     : 198 dependensi (prod 20, dev 139, optional 69)

A1. Composer/test
  composer install   : "Nothing to install, update or remove"
                       pembuatan autoload optimized macet >10 menit (dihentikan);
                       38.092 berkas di vendor/google/apiclient-services;
                       autoload non-optimized: "Generating autoload files" -> "Generated autoload files" (3,9 dtk)
                       composer.json & composer.lock tidak berubah
  composer test      : exit 1, 304,88 dtk
                       The process "C:\Users\USER\.config\herd\bin\php84\php.exe -d allow_url_fopen=1
                       -d disable_functions="" -d memory_limit=1536M artisan test --exclude-group=slow"
                       exceeded the timeout of 300 seconds.
  php artisan test   : exit 0, 1665,51 dtk
                       {"tool":"phpunit","result":"passed","tests":1108,"passed":1107,"assertions":7284,"duration_ms":1661371,"skipped":1}
                       (keluaran tambahan: 0 endpoint 5xx dari 4704 kombinasi route GET x akun fixture)

A2. PHPStan
  vendor/bin/phpstan analyse --memory-limit=1G --no-progress
                       exit 0, 243,71 dtk
                       {"tool":"phpstan","result":"passed","errors":0}
  phpstan-baseline.neon: 552 entri / 3.313 baris
                       (33029da: 692 entri / 4.153 baris) -> 0 error baru di luar baseline

A3. Pint
  vendor/bin/pint --test --no-interaction
                       exit 1, 492,82 dtk, 8 berkas:
                       - app\Http\Controllers\Admin\CetakController.php
                       - app\Http\Controllers\Admin\SchoolNotificationController.php
                       - app\Models\MenuUsageDaily.php
                       - app\Services\Cetak\RaporCetakService.php
                       - app\Services\Dapodik\DapodikClient.php
                       - routes\web\guru.php
                       - tests\Feature\CetakTest.php
                       - tests\Feature\TranskripTest.php

A4. Verifikasi statis
  php tools/verifikasi-perbaikan.php
                       exit 1
                       === Ringkasan: 62 lulus, 1 gagal ===
                       Rincian kegagalan:
                       - Tautan Markdown relatif menunjuk berkas yang ada:
                         reports/PERF.md -> file:///e:/Project/simantap/resources/css/tka-statistik.css
                       (resources/css/tka-statistik.css ada; yang salah adalah URL absolut di reports/PERF.md:32)

A5. Audit dependensi
  composer audit --no-interaction
                       exit 1
                       league/commonmark:
                         advisoryId       : PKSA-pfdn-kcbw-n4m7
                         affectedVersions : >=2.6.0,<2.11.1
                         title            : max_autocompleted_cells and max_placeholder_entries can be
                                            sidestepped: ~32 KB of Markdown exhausts a 128M memory_limit
                         link             : https://github.com/thephpleague/commonmark/security/advisories/GHSA-3jp3-hwvj-8g9p
                         reportedAt       : 2026-12-22T01:50:11+00:00
                         severity         : medium
                       locked version      : 2.10.14
  npm audit --json    : exit 0
                       info:0 low:0 moderate:0 high:0 critical:0 total:0
                       dependencies: total 198 (prod 20, dev 139, optional 69)

A6. Gitleaks (riwayat penuh)
  gitleaks detect --source=. --no-banner
                       exit 1, 12,45 dtk
                       689 commits scanned
                       scanned ~17129630 bytes (17.13 MB) in 10.8s
                       leaks found: 21 (semua RuleID generic-api-key)
                       Semua 21 temuan tidak lagi ada di HEAD (pencocokan secret ke file saat ini: False).
                       Sebaran berkas: 10 test, 4 docs, 2 config, 5 app/script.
                       Berkas/commit (tanpa nilai rahasia):
                         tests/Feature/BackupSigningTest.php:162-163 (5d20279, 876eef9)
                         tests/Feature/SchoolLookupTest.php:69 (5208051)
                         tests/Feature/DapodikBridgeSyncTest.php:68 (bfb2f0a)
                         tests/Unit/TotpServiceTest.php:29 (0a4595e)
                         tools/e2e-go/internal/runner/browser_test.go:10 (20d8850)
                         app/Services/Backup/EraporXspBackupService.php:47 (2eb2d9e)
                         app/Services/SchoolDataService.php:11 (0a54efd)
                         setup_api_key.php:33 (dfa9525)
                         docs/PRESENSI-BRIDGE-TCP.md:102 (897ada8)
                         docs/PERBAIKAN-ISOLASI-DAPODIK-2026-11-08.md:29 (b73ed95)
                         dapodik-bridge/config.json:3,5 (898ce58)
                         dapodik-bridge/check_endpoints.py:38 (898ce58)
                         dapodik-bridge/test_fixed_sync.py:12 (898ce58)
                         dapodik-bridge/test_fixed_sync2.py:12 (898ce58)
                         dapodik-bridge/test_sync_api.py:61 (898ce58)
                         dapodik-bridge/FINAL_SOLUTION.md:14 (898ce58)
                         dapodik-bridge/ERROR_ANALYSIS_REPORT.md:19 (898ce58)

A7. Migrasi + seeder (database SQLite terisolasi)
  DB_CONNECTION=sqlite, DB_DATABASE=<temp>\opencode\audit-migrate-2026-12-22.sqlite,
  DB_URL='', CACHE_STORE=array, SESSION_DRIVER=array, QUEUE_CONNECTION=sync, MAIL_MAILER=array
  php artisan migrate:fresh --seed --force --no-interaction -> exit 0
    132 migrasi berjalan, termasuk:
      2026_11_23_170001_add_tenant_id_to_mata_pelajaran_and_semesters (424,27ms DONE)
      2026_11_23_180001...
      2026_12_19_080000_add_semester_id_to_nilai_table (241,91ms DONE)
    Seeding database selesai; CbtDummySeeder 2.227 ms DONE; "Seed berhasil!"
  Tidak ada error. Database simantap_db/PostgreSQL tidak disentuh.
  Catatan: psql/createdb tidak terpasang di mesin ini; PostgreSQL-specific migration hanya terverifikasi CI.

A8. Konfigurasi .env (hanya key non-rahasia)
  .env                : APP_ENV=local, APP_DEBUG=false, DB_CONNECTION=pgsql,
                        SESSION_DRIVER=file, QUEUE_CONNECTION=database, CACHE_STORE=database,
                        REDIS_CLIENT=phpredis
                        (SIMANTAP_MULTI_TENANT, SIMANTAP_ALLOW_TENANT_HEADERS,
                         SIMANTAP_SCHOOL_REGISTRATION, *_REQUIRE_APPROVAL,
                         SIMANTAP_SUBSCRIPTION_GRACE_DAYS = tidak ada, memakai default)
  .env.example        : SESSION/QUEUE/CACHE=database,
                        SIMANTAP_MULTI_TENANT=false, SIMANTAP_ALLOW_TENANT_HEADERS=false,
                        SIMANTAP_SCHOOL_REGISTRATION=true,
                        SIMANTAP_SCHOOL_REGISTRATION_REQUIRE_APPROVAL=false,
                        SIMANTAP_SUBSCRIPTION_GRACE_DAYS=0
  .env.production.example: SESSION/QUEUE/CACHE=database,
                        SIMANTAP_MULTI_TENANT=true, SIMANTAP_ALLOW_TENANT_HEADERS=false,
                        SIMANTAP_SCHOOL_REGISTRATION=true,
                        SIMANTAP_SCHOOL_REGISTRATION_REQUIRE_APPROVAL=true,
                        SIMANTAP_SUBSCRIPTION_GRACE_DAYS=7
```

**Catatan perubahan working tree eksternal (bukan oleh audit ini):** saat laporan disusun (pukul 11.21), `git status --short` menunjukkan 8 berkas termodifikasi oleh proses lain pada 22 Desember 2026 11.18–11.21: `app/Models/Exam/Attempt.php`, `app/Models/Exam/Session.php`, `app/Models/Siswa.php`, `app/Models/Tryout/Result.php`, `app/Models/Tryout/Session.php`, `app/Models/User.php`, `app/Services/Exam/TryoutResultProvider.php`, dan `app/Services/Presensi/IdentityCardService.php` (antara lain penambahan PHPDoc properti dan penghapusan operator nullsafe). Perubahan itu tidak diubah atau dikembalikan oleh audit ini. Satu-satunya berkas baru yang dibuat oleh sesi audit adalah laporan ini (`?? docs/LAPORAN_AUDIT_MENDALAM_2026-12-22.md`); tidak ada commit/push.

*Laporan ini murni identifikasi & rekomendasi — tidak ada perubahan kode yang dilakukan di luar berkas laporan ini dan tidak ada commit/push.*
