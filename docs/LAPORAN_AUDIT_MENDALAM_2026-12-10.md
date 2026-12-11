# Laporan Audit Mendalam — SIMANTAP

**Tanggal:** 10 Desember 2026
**Basis:** branch `arena/ee93afe7-simantapmonsa` (identik dengan `origin/main` @ `33029da`, working tree bersih)
**Metode:** analisis statis penuh atas seluruh repo, verifikasi build frontend (dijalankan), pembacaan CI GitHub Actions via `gh`, tinjauan seluruh PR terbuka, plus silang-acu dengan dokumen audit yang sudah ada (`LAPORAN_KESIAPAN_LAUNCH_2026-10-25.md`, `docs/BACKLOG.md`, `docs/RENCANA_PERBAIKAN_VERIFIED.md`, `docs/AUDIT-UI-UX-2026-11-23.md`).
**Batas verifikasi:** PHP & Composer tidak tersedia di lingkungan audit ini, sehingga PHPUnit/Pint/PHPStan tidak dijalankan ulang secara lokal. Status lulus/tidaknya diambil dari run CI terbaru di GitHub (akurat untuk commit basis).

---

## 1. Kesimpulan eksekutif

**Kode aplikasi dalam kondisi sehat dan terjaga CI-nya, tetapi ada pekerjaan berharga senilai ±1 minggu yang menggantung di lima PR Draft yang belum pernah di-merge, dan teknis debt terbesar kini ada di mutu kode statis (PHPStan baseline) serta konsistensi UI — bukan lagi di keamanan inti.**

Tiga temuan paling penting:

1. **5 PR Draft berisi perbaikan nyata (termasuk satu bug penggantian method yang tidak ada) sudah menggantung sejak 3–4 Desember, dan salah satu dependensinya (PR #63) sudah ditutup tanpa merge** — sehingga PR #64 kehilangan acuan targetnya.
2. **GitHub Actions sempat gagal total sekitar 4–5 Desember karena masalah billing/pembayaran akun** — semua job PR saat itu berhenti di 2–3 detik dengan annotasi *"recent account payments have failed"*. Run `main` kembali hijau, tetapi run pada 5 PR Draft tidak pernah dijalankan ulang.
3. **PHPStan baseline memuat 692 error yang diabaikan (4.153 baris)** — ini "asuransi yang menutupi retakannya"; setiap perbaikan baru bisa menambah error tanpa ketahuan selama masuk kategori baseline.

Kondisi sehat yang perlu dicatat (sudah diverifikasi, bukan asumsi):

| Aspek | Status | Bukti |
|---|---|---|
| CI `main` | 🟢 Hijau | Job *Tests* & *CI (production boot)* sukses pada run terakhir (±16 jam sebelum audit) |
| Build frontend | 🟢 Lulus | `npm ci` + `npm run build` dijalankan di sesi ini → `✓ built in 2.24s`, exit 0 |
| Kerentanan npm | 🟢 Nol | `npm audit --package-lock-only` → `total: 0` |
| Kerentanan Composer | 🟢 Terkunci | `composer.json` memakai `policy.advisories.block: true` |
| Kebersihan rahasia | 🟢 Bersih | Tidak ada `.env`/kunci/kredensial ter-track; kredensial bridge kini berbasis environment |
| Mass assignment | 🟢 Aman | 0 model dengan `$guarded = []`; 107 model memakai `$fillable` |
| Gerbang route | 🟢 Konsisten | Grup route memakai rantai `auth → role → force.password.change → mfa.setup → school.context → tenant → throttle` |
| Suite tes | 🟢 Besar | ±986 metode tes (189 file) + 7 spec Playwright + smoke k6; lintas-tenant & IDOR teruji |

---

## 2. Pemetaan proyek (fakta terukur)

| Dimensi | Nilai |
|---|---|
| Stack | Laravel 13 · PHP 8.4 · PostgreSQL 16 · Blade + Tailwind + Alpine.js · Vite 8 |
| Kode aplikasi (`app/`) | 469 file PHP · ±79.700 baris |
| Controller | 142 file (`app/Http/Controllers/`) |
| Model Eloquent | 107 file |
| Migrasi | 131 |
| View Blade | 357 file |
| Endpoint route | 710 definisi endpoint (`Route::get/post/...`) di 7 berkas route |
| Job queue / Command | 8 job · 26 command artisan |
| Policy otorisasi | 11 (4 CBT, 2 Tryout, 2 TKA, 3 foto/learning) |
| Test | ±986 metode · 189 file (Feature/Unit) + 7 Playwright spec + k6 smoke |
| CI | `test.yml` (PHPUnit SQLite, PHPUnit PostgreSQL 16, browser smoke, E2E autentikasi) + `ci.yml` (boot `--no-dev` + cache) |
| Dokumen | ±50 file di `docs/` + 4 dokumen root aktif |

> **Catatan drift dokumentasi:** angka di `README.md` sudah ketinggalan — "128 controller" (aktual 142), "102 model" (107), "119 migrasi" (131), "649 definisi route" (710 endpoint). Tidak salah fatal, tapi melemahkan kepercayaan pembaca baru.

---

## 3. Temuan prioritas & rekomendasi perbaikan

### 🔴 P0 — Harus ditangani minggu ini

**P0-1. Lima PR Draft berisi perbaikan penting menggantung (sejak 3–4 Des 2026)**

| PR | Isi | Nilai | Hambatan |
|---|---|---|---|
| **#64** `fix/batch-0` (24 file, +875/−20) | Selaraskan `DB_QUEUE_RETRY_AFTER` (600s), `$tries`/`$backoff` semua job, `withoutOverlapping` scheduler, **rate limiter bernama untuk endpoint ujian** (`exam-answer` 150/m, `exam-submit` 20/m), **fix `$record->saveNoLog()` yang tidak terdefinisi** di `Admin\PresensiController::ringkasanMesin()` (potensi 500), fix `forSiswa()` tenant-isolation, fallback semester Pengawas | **Tinggi** — memuat bug fix nyata + pengerasan anti-spam ujian | Body PR menyebut target `fix/xsp-limits`/PR #63, tetapi **PR #63 sudah CLOSED tanpa merge** → acuan target hilang, harus dialihkan ke `main` |
| **#68** `hotfix/dapodik-push-flag` (16 file) | `DAPODIK_PUSH_ENABLED` default **false** + middleware `EnsureDapodikPushEnabled` — menonaktifkan tulis-balik ke Dapodik secara bawaan | **Tinggi** — menutup risiko modifikasi data Dapodik tanpa sadar | Tinggal rebase + rerun CI |
| **#67, #69, #70** `ThrottledFailureLogger` | Mengganti catch kosong dengan logging ter-throttle (RoleTaskSummaryService, kelas A, guard allowlist) | **Sedang** — menghilangkan "kegagalan senyap" | PR #69 adalah commit bersama; #70 saling menumpuk dengan #69 → urutkan merge-nya |

**Bukti kegagalan CI mereka:** run PR berhenti dalam 2–3 detik dengan anotasi *"The job was not started because recent account payments have failed or your spending limit needs to be increased"* (contoh: run `47278058117` untuk PR #70). Run `main` kembali hijau, jadi penyebabnya sudah lewat — **perlu `gh run rerun` / push ulang setelah billing dipastikan sehat.**

**Tindakan:**
1. Pastikan billing/pengaturan spending limit GitHub Actions sehat.
2. Alihkan #64 ke `main`, rebase #68, #69→#67→#70 sesuai urutan dependensi, rerun CI, review, merge.

**P0-2. Verifikasi ulang status billing GitHub Actions**
Run yang gagal karena billing terlihat "completed/failure", bukan "cancelled" — mudah terlewat. Jadwalkan pemeriksaan berkala (atau notifikasi) agar kegagalan CI karena billing tidak berhari-hari tak terdeteksi.

---

### 🟠 P1 — Segera (1–2 minggu)

**P1-1. Bakar mundur PHPStan baseline (692 error, 4.153 baris)**
Level 5 sudah benar sebagai target, tetapi baseline setebal ini menetralkan nilainya. Konsentrasi error terbesar (bisa langsung diserang):

| Berkas | Error dibaseline |
|---|---|
| `app/Services/Exam/TryoutResultProvider.php` | 28 |
| `app/Http/Controllers/Admin/Tka/TkaAdminController.php` | 20 |
| `app/Http/Controllers/Admin/Tryout/TryoutPackageAdminController.php` | 19 |
| `app/Console/Commands/FullSyncSheet.php` | 18 |
| `app/Services/Backup/EraporXspBackupService.php` | 17 |
| `app/Services/Exam/ExamReportService.php` | 16 |

Rekomendasi: aturan "baseline hanya boleh menyusut" (CI check `--no-progress` + diff jumlah baris baseline), serang 10 file teratas bertahap. PR #94 kemarin sudah memangkas 226 baris — pola itu bagus, lanjutkan.

**P1-2. 26 catch kosong / hanya-komentar masih ada di `main`**
Deteksi penuh (termasuk body berisi komentar saja):

- `RoleTaskSummaryService` ×6 (baris 143, 188, 225, 317, 368, 398) → ditangani PR #67/#70
- `TenantQuotaService` ×2, `PresensiMesin*`/`AttendanceDatabaseReader`/`TcpAttendanceReader` ×4, `DashboardController`, `Guru\KehadiranController` ×2, `GoogleSheetsService`, `ElearningFileService`, `Siswa` model, dst.

Ini sumber "fitur yang tiba-tiba tidak jalan tanpa jejak log". Selesaikan lewat PR #67/#69/#70 + sisanya.

**P1-3. Putuskan nasib item `docs/BACKLOG.md` §1 "Wajib Sebelum Rilis Publik"**
Secara kode sebagian sudah beres, tetapi butuh keputusan/operasi Anda — belum terlihat selesai:

- [ ] **Rotasi kredensial Dapodik lama** (token & password pernah ter-commit — komentar di `dapodik-bridge/check_endpoints.py:37` mengakui ini dan menyatakan "wajib dianggap bocor & dirotasi").
- [ ] **gitleaks di CI** — belum ada di `.github/workflows/` (grep ditemukan nol).
- [ ] **Cutover foto siswa privat** (`siswa:migrasi-foto-private`, `SIMANTAP_FOTO_FALLBACK_PUBLIC=false`, blokir `/storage/foto-siswa/` di Nginx).
- [ ] **Bangun ulang `SIMANTAP-Bridge.exe` + isi `DAPODIK_BRIDGE_SHA256`**.
- [ ] **Verifikasi mode single-school** (cek `tenants` & `tenant_id` di DB target).

**P1-4. CSP masih tidak dipasang**
`SecurityHeaders` memasang CSP hanya bila `config('security.content_security_policy')` terisi — default kosong (sengaja; lihat `config/security.php`). Backlog sudah terhitung: 89 blok `<script>` inline, 7.093 atribut `style`, 381 handler inline. Selama ini XSS ditahan oleh escaping Blade + `nosniff`/`X-Frame-Options`. Rencanakan mode **Report-Only dulu** (konfigurasi sudah tersedia) sebelum enforce.

---

### 🟡 P2 — Rutin (sprint berikutnya)

**P2-1. 15 PR Dependabot menggantung sejak 22 Nov 2026 (18 hari)**
CI mereka hijau. Perlu keputusan merge: minor/patch aman (pint, tinker, pail, postcss, playwright, actions/*) sedangkan ada **dua major** yang perlu tinjauan: `actions/checkout v4→v7`, `actions/upload-artifact v4→v7`, `@fortawesome/fontawesome-free 6→7`. Aturan main: merge otomatis untuk patch, review manual untuk major.

**P2-2. Konsistensi UI (lanjutan `docs/AUDIT-UI-UX-2026-11-23.md` §5)**
Backlog P2/P3 masih terbuka dan terukur:

- 8.356 atribut `style` inline → utilitas `.form-control`/`.card`/`.table-wrapper` (adopsi `.form-control` masih 34%)
- 3.579 warna hex hardcoded di luar token `layout.css`
- 76 `onsubmit="return confirm(...)"` → modal konfirmasi aplikasi
- 2 sistem tabel (`.table-wrapper` 264 vs `.table-responsive` 4) dan **2 bahasa ikon** (FontAwesome 1.333 vs Lucide 5) — pilih salah satu
- 77 `!important`

**P2-3. Otorisasi per-objek masih tipis**
11 policy hampir semuanya untuk domain CBT/Tryout/TKA/foto. Mayoritas controller admin (CRUD penilaian, presensi, cetak, dsb.) hanya mengandalkan `role:` middleware di grup route — cukup untuk isolasi peran, tetapi **tidak ada pemeriksaan kepemilikan objek** (model binding polos + ID mentah = kelas IDOR yang sama yang pernah ditemukan di CBT/TKA). Terapkan pola policy yang sudah ada ke route admin bertingkat (minimal untuk endpoint yang menerima `?id=` siswa/guru lain).

**P2-4. Dokumen status basi → satu "state of the repo" baru**
`LAPORAN_KESIAPAN_LAUNCH_2026-10-25.md` (80% siap, bloker B1–B5) sudah berumur 6+ minggu; sejak itu masuk UI-audit P1/P5, refactor rute & 5 god class (#80), phpstan (#94), dst. Angka README juga drift (§2). Buat satu laporan status segar (format seperti ini) tiap bulan, dan perbarui angka README.

**P2-5. File raksasa yang tersisa**
Setelah refactor #80, masih ada controller/service 650–790 baris (`BuktiCollector` 789, `TenantController` 769, `TkaAdaptiveBankService` 748, `ExamReconciliationService` 727, `RaporCetakService` 727, `PerangkatController` 712…). Tidak mendesak, tapi jadikan bagian dari aturan "baseline hanya menyusut" — ukuran maksimal wajar ±400 baris untuk file baru.

---

### 🟢 P3 — Higienis / kapan pun

- `composer.json` masih `"name": "laravel/laravel"` — ganti jadi `amhyer/simantap` agar jelas identitas proyek.
- Pint baru ditegakkan pada 4 direktori (keputusan sadar agar historik tidak berisik) — pertahankan, lalu perluas bertahap ke `app/Services`.
- Evaluasi `php artisan test --parallel` (sudah ada di backlog) — suite ±4 menit di CI masih wajar.
- Bundle JS: `esm-*.js` 368 kB + `katex` 261 kB + `charts` 202 kB — pantau, pisahkan lazily bila mulai terasa di jaringan sekolah lambat.
- `SIMANTAP_MFA_ENFORCED_ROLES` default hanya `super_admin` — pertimbangkan menambah `admin` sekolah.
- Keputusan lama yang masih menunggu: **B5 (menyalakan CBT)**, Redis untuk buffer CBT, uji beban k6 sebelum `SIMANTAP_CBT_ENABLED=true` (default saat ini `false` — sudah tepat selama belum ada uji beban).

---

## 4. Urutan pengerjaan yang saya rekomendasikan

| # | Tindakan | Estimasi | Dampak |
|---|---|---|---|
| 1 | Cek billing GitHub Actions → rebase 5 PR Draft ke `main` → rerun CI → review → merge berurutan (#64, #68, lalu #69→#67/#70) | 0,5 hari | Menutup bug `saveNoLog()`, rate-limit ujian, flag Dapodik push, catch kosong |
| 2 | Tutup item BACKLOG §1: rotasi token Dapodik, gitleaks di CI, cutover foto siswa, build ulang bridge | 0,5–1 hari (operasional) | Syarat rilis publik |
| 3 | Aturan "PHPStan baseline hanya menyusut" + serang 10 file teratas | 1–2 hari | Mutu kode jangka panjang |
| 4 | Merge/tinjau 15 PR Dependabot (patch otomatis, major direview) | 0,5 hari | Keamanan dependensi |
| 5 | Laporan status segar + perbarui angka README | 0,5 hari | Kepercayaan dokumentasi |
| 6 | Lanjut backlog UI P2 (inline style → utilitas, modal konfirmasi, pilih 1 ikon) | sprint terpisah | Konsistensi & responsif |
| 7 | CSP Report-Only → pengukuran → enforce bertahap | sprint terpisah | Hardening XSS |

---

## 5. Lampiran — bukti verifikasi sesi ini

```text
npm ci                     → 0 vulnerabilities, exit 0
npm run build              → ✓ built in 2.24s (vite 8)
npm audit --package-lock-only → critical:0 high:0 moderate:0 low:0
git ls-files (secret scan) → hanya .env.example (tanpa kredensial)
gh run list (main)         → Tests: success 3m26s; CI production boot: success 37s
gh pr list                 → 5 Draft (batch fixes, 3–4 Des) + 15 Dependabot (22 Nov)
gh run view 47278058117    → "payments have failed / spending limit" (billing, ~5 Des)
phpstan-baseline.neon      → 4.153 baris, 692 entri error
scan catch kosong          → 26 lokasi (app/**)
scan $guarded=[]           → 0 model
route endpoint             → 710 definisi (7 file route)
```

*Laporan ini murni identifikasi & rekomendasi — tidak ada perubahan kode yang dilakukan di luar berkas laporan ini.*
