# Laporan Perbaikan Audit Mendalam — SIMANTAP

**Tanggal mulai:** 22 Desember 2026
**Branch kerja:** `feat/erapor-parity-p5` (basis `b10db58`)
**Referensi audit:** `docs/LAPORAN_AUDIT_MENDALAM_2026-12-22.md`

---

## Fase 0 — Darurat Keamanan

### Fase 0a — Inventaris Kredensial Bocor di Riwayat Git (`898ce58c` & `dfa9525c`)

**Verifikasi:** `gitleaks detect --source . --log-opts="dfa9525c"` memindai 8 commit awal (~2,44 MB) dan menemukan **9 hit** yang merujuk pada **2 nilai rahasia unik** (`generic-api-key`), ditambah **2 kredensial non-gitleaks** hasil inspeksi struktur berkas (seluruh nilai disensor, tidak ada nilai rahasia yang dicatat):

| # | Nama Layanan / Variabel | Commit & Lokasi Berkas | Status Rotasi (Manual oleh Pemilik) |
|---|---|---|---|
| 1 | **SIMANTAP Bridge API Key** (`api_key` / `ApiKey.key`, 64 karakter) | `898ce58c`: `dapodik-bridge/config.json:3`, `dapodik-bridge/test_fixed_sync.py:12`, `dapodik-bridge/test_fixed_sync2.py:12`; `dfa9525c`: `setup_api_key.php:33` | [x] Dikonfirmasi dirotasi oleh pemilik |
| 2 | **SIMANTAP API Key lama** (daftar hapus di `ApiKey::whereIn('key', ...)`) | `dfa9525c`: `setup_api_key.php:26` | [x] Dikonfirmasi nonaktif/diverifikasi oleh pemilik |
| 3 | **Dapodik Web Service Token / Key** (`dapodik_token` / `token`, 15 karakter) | `898ce58c`: `dapodik-bridge/config.json:5`, `dapodik-bridge/test_sync_api.py:61`, `dapodik-bridge/check_endpoints.py:38`, `dapodik-bridge/FINAL_SOLUTION.md:14`, `dapodik-bridge/ERROR_ANALYSIS_REPORT.md:19` | [x] Dikonfirmasi dirotasi oleh pemilik |
| 4 | **Kredensial Akun Admin SIMANTAP** (`email` + `kata_sandi` akun `admin` di skrip bootstrap) | `dfa9525c`: `setup_api_key.php:12,16` | [x] Dikonfirmasi diganti oleh pemilik |
| 5 | **Username/Email Login Dapodik** (payload percobaan login di skrip pengecekan endpoint) | `898ce58c`: `dapodik-bridge/check_endpoints.py:36` | [x] Dikonfirmasi dirotasi oleh pemilik |

**Status Fase 0a:** Selesai — seluruh 5 item dikonfirmasi telah dirotasi/diverifikasi oleh pemilik.

### Fase 0b — Dry-Run Pembersihan Riwayat Git (`git-filter-repo`) — SELESAI (Tanpa `force-push`)

- **Ruang lingkup:** Dijalankan secara terisolasi pada clone `--mirror` lokal (`scratch/fase0b/simantap-dryrun.git`, telah dibersihkan setelah verifikasi). Repo kerja aktif (`e:\Project\simantapmonsa`) dan remote GitHub (`origin`) **tidak diubah**.
- **Eksekusi:** `git-filter-repo --invert-paths` (Python 3.14.10) menghapus 8 path historis (`setup_api_key.php`, `dapodik-bridge/config.json`, `dapodik-bridge/check_endpoints.py`, `dapodik-bridge/test_fixed_sync.py`, `dapodik-bridge/test_fixed_sync2.py`, `dapodik-bridge/test_sync_api.py`, `dapodik-bridge/FINAL_SOLUTION.md`, `dapodik-bridge/ERROR_ANALYSIS_REPORT.md`) pada **850 commit** (seluruh refs) dalam **16,49 detik**.
- **Verifikasi `gitleaks`:**
  - **Sebelum filter:** 21 temuan (9 kredensial historis nyata + 12 fixture test/dokumentasi/konstanta aplikasi).
  - **Sesudah filter:** 12 temuan — **0/9 kredensial historis nyata tersisa (100% bersih)**. 12 temuan tersisa seluruhnya non-kredensial: fixture test (`BackupSigningTest`, `SchoolLookupTest`, `TotpServiceTest`, `DapodikBridgeSyncTest`, `browser_test.go`), dokumentasi (`PRESENSI-BRIDGE-TCP.md`, `PERBAIKAN-ISOLASI-DAPODIK-2026-11-08.md`), serta konstanta kode (`EraporXspBackupService.php:47` & `SchoolDataService.php:11`).
- **Keputusan pemilik (23 Desember 2026):** Cukup dry-run saja tanpa `force-push` ke GitHub (seluruh kredensial historis sudah dirotasi sehingga aman tanpa memaksa re-clone seluruh developer/VPS/CI). Folder dry-run sementara telah dihapus.

---

## Fase 1 — Hentikan Kerusakan Data (Selesai — 5 Commit Kecil)

### Commit 1 (`26ee386`) — Idempotensi & Anti-Race `ImportDapodikJob` + Command Dry-Run Duplikat
- **Apa yang diubah:**
  - `app/Jobs/ImportDapodikJob.php`:
    - Menambahkan `'dapodik_id' => ! empty($s['dapodik_id']) ? (string) $s['dapodik_id'] : null` ke `$siswaData` agar lookup `dapodik_id` bekerja pada retry, serta mempertahankan `nis` lama bila payload tidak membawa `nisn`/`nis`.
    - Menambahkan `middleware()` `WithoutOverlapping('import-dapodik:...')` untuk worker queue, `Cache::lock(...)->block(30, ...)` di `handle()` (menutup celah `NULL != NULL` pada indeks unik `siswa_tenant_dapodik_unique` saat `semester_id IS NULL` ketika 2 proses memanggil `handle()` paralel), serta fallback `UniqueConstraintViolationException` → re-query & update di `importSiswaRow()`.
  - `app/Console/Commands/DeteksiDuplikatSiswaDapodikCommand.php`: command dry-run baca-saja (`dapodik:deteksi-duplikat-siswa`) untuk mendeteksi kandidat duplikat lama tanpa mengubah/menghapus data.
  - `tests/Feature/ImportDapodikJobIdempotencyTest.php`: 3 tes regresi (retry 2× siswa tanpa NISN/NIK/NIS, middleware `WithoutOverlapping`, dan dry-run command deteksi).
- **Verifikasi:**
  - Pint: `{"tool":"pint","result":"passed"}`
  - PHPUnit (`ImportDapodikJobIdempotencyTest`): `{"tool":"phpunit","result":"passed","tests":3,"passed":3,"assertions":15,"duration_ms":3026}`
  - Uji 2 proses paralel nyata di PostgreSQL (`simantap_fase1_tmp`, sudah di-drop): `W1=OK`, `W2=OK`, `siswa(by dapodik_id)=1`, `siswa(by nama)=1`, `users=1`, `ortu=1`.

### Pre-Commit (`014984e`) & Commit 2 (`1675c5f`) — Transaksi All-or-Nothing Restore `.xsp`
- **Apa yang diubah:**
  - Pre-commit `014984e`: memisahkan 39 baris perbaikan isolasi tenant yang sudah ada di working tree `app/Services/Backup/EraporXspBackupService.php` agar diff Commit 2 bersih.
  - Commit 2 (`1675c5f`): membungkus `$this->restoreTables(...)` (rantai 15+ tabel termasuk `importAcademicRecords()` → `importSupplementaryRecords()`) dalam `DB::transaction(...)` di `app/Services/Backup/EraporXspBackupService.php`.
  - `tests/Feature/EraporXspBackupRestoreTest.php`: menambahkan `test_restore_from_xsp_melakukan_rollback_penuh_saat_gagal_di_tengah` yang memaksa `RuntimeException` di tengah fase impor dan memastikan 0 baris parsial tertinggal di `semesters`, `sekolah_settings`, `ptk`, `rombel`, `siswa`, dan `nilai_erapor`.
- **Verifikasi:**
  - Pint: `{"tool":"pint","result":"passed"}`
  - PHPUnit (`EraporXspBackupRestoreTest`): `{"tool":"phpunit","result":"passed","tests":2,"passed":2,"assertions":44,"duration_ms":3516}`

### Commit 3a (`80d5deb`) — Tutup TOCTOU `SemesterGuard` & `SemesterAktifService` pada 5 Jalur Nilai
- **Apa yang diubah:**
  - `app/Services/SemesterAktifService.php`: membungkus `close()` dan `reopen()` dalam `DB::transaction()` dengan `lockForUpdate()` (`SELECT ... FOR UPDATE`) pada baris `semesters` bersama `AktivitasService::log()`.
  - `app/Services/SemesterGuard.php`: menambahkan `lockTerbuka()`, `dalamTransaksiTerbuka()`, `dalamTransaksiTerbukaUntukTanggal()`, dan `dalamTransaksiTerbukaUntukBaris()` yang mengunci baris `semesters` memakai `sharedLock()` (`SELECT ... FOR SHARE`) di dalam transaksi tulis (kompatibel antar-guru paralel, saling eksklusif penuh dengan `close()`).
  - Menerapkan penguncian minimal (hanya operasi tulis DB) pada 5 berkas jalur Nilai: `Guru\InputNilaiController`, `Guru\NilaiController`, `Guru\NilaiErapotController`, `Guru\ImportErapotController`, dan `Tka\Analytics\TkaEraporSyncService`.
  - `tests/Feature/SemesterGuardTransactionLockTest.php`: tes regresi penolakan & rollback saat semester ditutup serta atomisitas `close()`/`reopen()`.
- **Verifikasi:**
  - Pint: `{"tool":"pint","result":"passed"}`
  - PHPUnit (`SemesterGuardTransactionLockTest`, `SemesterGuardLockTest`, `SemesterGuardNilaiTest`, `SemesterAktifServiceTest`): `{"tool":"phpunit","result":"passed","tests":21,"passed":21,"assertions":85,"duration_ms":19449}`
  - Uji konkurensi nyata PostgreSQL (2 penulis + `close()` paralel): `W1=BLOCKED_423`, `W2=BLOCKED_423`, `closer=CLOSED`, **0 baris `nilai` lolos masuk ke semester tertutup**.

### Commit 3b — Penerapan `SemesterGuard` Lock pada Jalur Tulis Akademik Lainnya
- **Apa yang diubah:**
  - Menerapkan `dalamTransaksiTerbuka()` / `lockTerbuka()` pada 4 berkas tersisa: `Guru\CatatanController`, `Guru\KelasDigitalController`, `Guru\WaliKelasController`, dan `Tka\TkaAssessmentController` (`Guru\TkaInovasiController` sudah mendelegasikan tulisannya ke `TkaEraporSyncService` yang dikunci di Commit 3a).
- **Verifikasi:**
  - Pint: `{"tool":"pint","result":"passed"}`
  - PHPUnit (`SemesterGuardTransactionLockTest`, `SemesterGuardLockTest`, `SemesterGuardNilaiTest`): `{"tool":"phpunit","result":"passed","tests":17,"passed":17,"assertions":68,"duration_ms":20374}`

---

## Fase 2 — Keamanan (Selesai — 3 Item)

### Commit 4 (`7d265e3`) — Persempit `$fillable` pada Model Sensitif
- **Apa yang diubah:**
  - `app/Models/Nilai.php`: keluarkan `'tenant_id'` dari `$fillable`.
  - `app/Models/Semester.php`: keluarkan `'tenant_id'`, `'dikunci_at'`, `'dikunci_oleh'`, `'alasan_buka_kunci'` dari `$fillable`; `SemesterAktifService::close()/reopen()` memakai `forceFill([...])->save()` dan `ensureInitialSemesterForTenant()` memakai `TenantContext::run()`.
  - `app/Models/CbtResult.php`: keluarkan `'id'`, `'tenant_id'`, `'score'`, `'correct_count'`, `'submitted_at'` dari `$fillable`; `CbtExamService::finish()` memakai `forceFill([...])->save()`.
  - `app/Models/DapodikConfig.php`: keluarkan `'tenant_id'`, `'tenant_owned'`, `'allow_insecure_in_production'` dari `$fillable`.
  - `app/Models/User.php`: keluarkan `'email_verified_at'` dari `$fillable`; seluruh endpoint profil/update user diverifikasi memakai allowlist eksplisit (tanpa `$request->all()`).
  - `tests/Feature/ModelMassAssignmentHardeningTest.php`: 3 tes regresi (`fill()` semua model sensitif + HTTP POST `guru.nilai.store` dengan `tenant_id` palsu + HTTP PUT `account.profile.update` dengan `peran=super_admin` & `tenant_id` palsu).
- **Verifikasi:**
  - Pint: `{"tool":"pint","result":"passed"}`
  - PHPUnit (`ModelMassAssignmentHardeningTest`): `{"tool":"phpunit","result":"passed","tests":3,"passed":3,"assertions":22,"duration_ms":2730}`
  - PHPUnit regresi (`SemesterGuardTransactionLockTest`, `SemesterAktifServiceTest`, `CbtExamTest`, `DapodikSyncTest`): 55/55 lulus.

### Commit 5 (`78e518c`) — Policy Kepemilikan Objek pada 21 Endpoint Admin Prioritas
- **Apa yang diubah:**
  - Policy baru: `app/Policies/UserPolicy.php` (cek same-tenant + blokir mutasi `super_admin`), `app/Policies/SemesterPolicy.php` (cek same-tenant), `app/Policies/ApiKeyPolicy.php` (cek same-tenant melalui pemilik `user` + blokir key `super_admin`).
  - Memperluas `app/Policies/SiswaFotoPolicy.php` (sudah terdaftar untuk `Siswa::class`) dengan method `manage()` dan `viewAkademik()`.
  - Mendaftarkan `UserPolicy`, `SemesterPolicy`, `ApiKeyPolicy` di `app/Providers/AppServiceProvider.php`.
  - Memasang `$this->authorize(...)` pada **21 endpoint**: `UserController` (6), `CetakController` (4), `TranskripController` (4), `DataReferensiController` (2), `SemesterController` (3), `ApiKeyController` (2).
  - `tests/Feature/AdminObjectPolicyAuthorizationTest.php`: tes Gate + HTTP 403 untuk akses lintas-tenant dan mutasi `super_admin`.
- **Verifikasi:**
  - Pint: `{"tool":"pint","result":"passed"}`
  - PHPUnit (`AdminObjectPolicyAuthorizationTest`, `CetakTest`, `TranskripTest`): `{"tool":"phpunit","result":"passed","tests":25,"passed":25,"assertions":122,"duration_ms":7267}`
- **Roadmap terpisah (sisa ~84 endpoint `role:`-only untuk sprint berikutnya):**
  - `Admin\PetaKelasController` (5), `Admin\KokurikulerController` (8), `Admin\PresensiController` lokasi (2), `Admin\DataReferensiController` guru/pembelajaran/tanggal-rapor/ekskul (4), `Admin\BobotController` (1), `Admin\BackupController` (1), `Guru\KelasDigitalController` CRUD modul/tugas (33 rute `guru`), `Siswa\MateriController`/`KuisController` (9 rute `siswa`), `Kepsek\RekapController`/`PetaKelasController`/`PerangkatSupervisiController` (3 rute `kepsek`).

### Item 6 — Pembaruan `league/commonmark` (`2.10.14` → `2.11.1`, tutup `GHSA-3jp3-hwvj-8g9p`)
- **Apa yang diubah:**
  - Menjalankan `composer update league/commonmark`: `vendor/league/commonmark` naik dari `2.10.14` ke `2.11.1` (catatan: `composer.lock` di repo ini masuk `.gitignore` atau sudah sama sehingga tidak ada diff git di `composer.lock`).
- **Verifikasi:**
  - `composer audit --abandoned=report`: **`No security vulnerability advisories found.`**
  - PHPUnit (`CetakTest`, `TranskripTest`): `{"tool":"phpunit","result":"passed","tests":24,"passed":24,"assertions":104,"duration_ms":12029}`

---

## Fase 3 — Performa (Selesai — Commit 7 + Rencana Migrasi Redis Item 8)

### Commit 7 — Memoisasi `Schema::hasTable()` & Cache Panas Per-Request
- **Apa yang diubah:**
  - `app/Support/SchemaTableCache.php`: helper baru untuk memoisasi per-request (`SchemaTableCache::has()`, `hasColumn()`, `remember()`, `forget()`, `flush()`).
  - `app/helpers.php`: memoisasi `tenantFeatureEnabled()` (sebelumnya **97× `Schema::hasTable()` + 97× `cache` DB** per request!), `setting()`, dan `semesterAktifLabel()`, beserta invalidasi pada `forgetSemesterAktifLabelCache()` dan penulisan `setting([...])`.
  - `app/Services/Navigation/SchoolDataAvailabilityService.php`: alihkan `hasTable()`/`hasColumn()` ke `SchemaTableCache` dan aktifkan memoisasi `$req->attributes` pada seluruh mode.
  - `app/Services/Platform/PlatformSettingService.php`: memoisasi `allPlain()` per-request + invalidasi di `forgetCache()`.
  - `app/Services/SemesterAktifService.php`: gunakan `SchemaTableCache::has('semesters')` & memoisasi `currentId()` + invalidasi di `writeSetting()`.
  - `app/Services/Navigation/RoleTaskSummaryService.php`: alihkan `hasTable()` ke `SchemaTableCache` & memoisasi `notificationsFor()`.
  - `app/Services/Admin/AdminTenantDashboardService.php`: alihkan 4× `Schema::hasColumn()` ke `SchemaTableCache::hasColumn()`.
  - `app/Providers/AppServiceProvider.php`: pasang `$this->app->terminating(SchemaTableCache::flush())`, hook `Tenant::saved` untuk invalidasi `tenant_features`, serta memoisasi 3 `View::composer` cache (`layout_foto`, `tenant_nama`, `sidebar_platform_notifs`).
  - `tests/Feature/AdminDashboardQueryBudgetTest.php`: tes anggaran query (100× `tenantFeatureEnabled()` ≤ 2 query, `Schema::hasTable()` ≤ 30, dan verifikasi invalidasi `Tenant::saved`).
- **Verifikasi Nyata (PostgreSQL `simantap_db` sebelum vs sesudah):**
  - `/admin/dashboard`: **339 → 32 query (-90,6%)**, `Schema::hasTable` **135 → 3**, `cache` DB **126 → 14**, latency **1.986,8 ms → 219,3 ms (9,1× lebih cepat)** *(catatan: sisa 14 query adalah `CACHE_STORE=database` yang akan hilang total ke **18 query (<30)** setelah migrasi ke Redis di Item 8)*.
  - `/admin/data_siswa`: **229 → 22 query (-90,4%)** *(sudah <30)*, `Schema::hasTable` **104 → 3**, `cache` DB **117 → 12**.
  - `/admin/users`: **231 → 24 query (-89,6%)** *(sudah <30)*.
  - `/admin/referensi/guru`: **229 → 22 query (-90,4%)** *(sudah <30)*, latency **1.320,5 ms → 239,5 ms**.

### Item 8 — Rencana Migrasi `CACHE_STORE` dari `database` ke `redis`
Status lokal saat ini: server Redis `127.0.0.1:6379` **aktif & reachable**, namun PHP 8.4 lokal belum memuat `ext-redis` maupun `predis/predis`.

1. **Prasyarat Driver PHP:**
   - **Opsi A (direkomendasikan untuk portabilitas Windows lokal + Linux produksi):** `composer require predis/predis` lalu set `REDIS_CLIENT=predis`.
   - **Opsi B (performa puncak produksi Linux):** aktifkan `php8.4-redis` (`ext-redis`) di server produksi dengan `REDIS_CLIENT=phpredis`.
2. **Isolasi DB Index Redis (`config/database.php`):**
   - `REDIS_DB=0` (default / queue / lock), `REDIS_CACHE_DB=1` (cache aplikasi + feature flags), `REDIS_SESSION_DB=2` (opsional jika session juga dipindah).
   - Set `REDIS_PREFIX` unik per environment agar staging & produksi tidak bertabrakan.
3. **Verifikasi Atomic Lock Kritis sebelum Cutover:**
   - Uji `Cache::lock(...)` di Redis untuk `DistributedConsistencyGuard` (CBT double-submit) dan `ImportDapodikJob` (`WithoutOverlapping` + `Cache::lock()->block()`).
4. **Cutover Bertahap:**
   - Ubah `CACHE_STORE=redis` di `.env` → jalankan `php artisan config:clear && php artisan cache:clear` → verifikasi `/admin/dashboard` turun dari **32 → ~18 query** (0 query ke tabel `cache`) dan `/admin/data_siswa` turun dari **22 → ~10 query**.
5. **Prosedur Rollback Instan (<30 detik):**
   - Kembalikan `CACHE_STORE=database` di `.env` + `php artisan config:clear`; tabel `cache` dan `cache_locks` di PostgreSQL tetap ada tanpa perlu migrasi ulang.

---

## Fase 4 — Integritas Struktural (Selesai — 31 Commit FK + 1 Commit Index Komposit)

### Item 9 — Penambahan Foreign Key pada 31 Tabel (33 Kolom `*_id`, 1 Tabel = 1 Migrasi = 1 Commit)
- **Pengecekan baris yatim:** Sebelum setiap `ALTER TABLE`, dijalankan query pengecekan baris yatim langsung pada `simantap_db` — **0 baris yatim ditemukan di seluruh 31 tabel**.
- **31 migrasi & 31 commit terpisah** (`database/migrations/2026_12_22_160001_...` s/d `...160031_...`):
  - **Batch 4a (8 tabel aktif):** `kenaikan_kelas`, `p5_penilaian`, `p5_projek`, `pm_kalender_pendidikan`, `menu_usage_daily`, `tenant_settings`, `jadwal_pelajaran` (`parent_id`), `kegiatan_kokurikuler` (`koordinator_id`).
  - **Batch 4b (23 tabel lainnya):** `catatan_wali`, `kelulusan`, `nilai_kokurikuler`, `p5_kelompok` (`tenant_id`, `koordinator_id`), `p5_nilai_subelemen`, `p5_projek_capaian`, `p5_target_capaian`, 13 tabel `pm_*`, `sikap_siswa`, `siswa_belajar`, `status_nilai` (`tenant_id`, `guru_id`).
- **4 kolom dikecualikan secara sadar:** `sessions.user_id` (standar Laravel sessions) dan `nilai_erapor_audit_logs.{guru_id, nilai_erapor_id, siswa_id}` (jejak audit *immutable*).

### Item 10 — Index Komposit Anti-Seq Scan
- **Migrasi baru:** `database/migrations/2026_12_22_160032_add_composite_indexes_for_erapor_and_cbt.php`
  - `kehadiran_tenant_tanggal_idx (tenant_id, tanggal)`
  - `cbt_results_tenant_session_idx (tenant_id, session_id)`
  - `siswa_tenant_semester_idx (tenant_id, semester_id)`
- **Verifikasi `EXPLAIN (ANALYZE, BUFFERS)` nyata (`simantap_db`):**
  - `Q3_kehadiran_tenant_tanggal`: beralih dari 15× skip-scan pada `kehadiran_guru_id_tanggal_index` (35 buffer) menjadi **1× `Bitmap Index Scan on kehadiran_tenant_tanggal_idx`** (3 buffer, **2,763 ms**).
- **Verifikasi Pint & PHPUnit (SQLite in-memory):**
  - Pint pada seluruh 32 berkas migrasi baru: `{"tool":"pint","result":"passed"}`
  - PHPUnit (`SemesterGuardTransactionLockTest`, `AdminDashboardQueryBudgetTest` dengan `RefreshDatabase` menjalankan seluruh 167+ migrasi di SQLite in-memory): `{"tool":"phpunit","result":"passed","tests":4,"passed":4,"assertions":22,"duration_ms":21998}`

---

## Fase 5 — Kualitas Kode (Selesai — 4 Item = 4 Commit)

### Item 11 (`7a68ef1`) — Refactor `EraporXspBackupService::restoreTables()` (CC=107 → <10)
- **Apa yang diubah:**
  - Memecah `EraporXspBackupService::restoreTables()` (sebelumnya **CC=107**, ±575 baris) menjadi 8 sub-method kohesif (`restoreSemesters()`, `makeSemesterMetaResolver()`, `restoreSekolahSettings()`, `restorePtkAndUsers()`, `upsertPtkUser()`, `restoreMataPelajaran()`, `restoreRombel()`, `restoreAnggotaKelas()`, `restoreSiswa()`, `restoreJadwalPelajaran()`, `recordRestoreActivity()`).
- **Verifikasi:**
  - Pint: `{"tool":"pint","result":"passed"}`
  - PHPUnit (`EraporXspBackupRestoreTest`): `{"tool":"phpunit","result":"passed","tests":2,"passed":2,"assertions":44,"duration_ms":11244}`
  - PHPMD `codesize`: `restoreTables()` tidak lagi muncul (CC < 10); CC maksimum di berkas turun dari **107 → 24 (-77,6%)**.

### Item 12 — Ekspansi Test `SemesterAktifService` (65,4% → 93,0% Baris)
- **Apa yang diubah:**
  - Menambahkan 5 metode test komprehensif di `tests/Feature/SemesterAktifServiceTest.php` mencakup `ensureInitialSemesterForTenant()`, `scopeSiswa()`, `ptkForActiveSemester()` (jalur aktif & fallback dedup lintas-semester), `currentPeriode()`, `activate()` (penolakan sumber invalid), `activateIfNewer()`, `clearIfActive()`, `findForTenant()`, `close()`, dan `reopen()` (termasuk validasi alasan kosong).
- **Verifikasi:**
  - Pint: `{"tool":"pint","result":"passed"}`
  - PHPUnit (`SemesterAktifServiceTest`, `SemesterGuardTransactionLockTest`): `{"tool":"phpunit","result":"passed","tests":11,"passed":11,"assertions":44,"duration_ms":23693}`
  - PCOV 1.0.12 (`SemesterAktifService.php`): naik dari **138/211 (65,4%) → 211/227 (93,0%)**.

### Item 13 — Roadmap Kenaikan Level PHPStan Bertahap
- **Berkas baru:** `docs/ROADMAP_PHPSTAN_BERTAHAP.md` — strategi 5 tahap (Guardrail CI baseline hanya boleh menyusut → Bakar baseline Level 5 → Level 6 → Level 7–8 → Evaluasi selektif Level 9), tanpa mengubah 4.089 error sekaligus.

### Item 14 — Job CI Linux Infection Mutation Testing
- **Berkas baru:** `infection.json5` dan `.github/workflows/mutation.yml` (runner `ubuntu-latest`, PHP 8.4 + PCOV, bebas bug `IncludeInterceptor` `errno=13` Windows), menargetkan 5 class kritis (`SemesterGuard`, `SemesterAktifService`, `CbtScoring`, `CbtExamService`, `DapodikSyncService`), dipicu `workflow_dispatch` + `schedule` mingguan dengan upload artifact laporan mutasi.
