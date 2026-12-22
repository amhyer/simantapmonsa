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
| 1 | **SIMANTAP Bridge API Key** (`api_key` / `ApiKey.key`, 64 karakter) | `898ce58c`: `dapodik-bridge/config.json:3`, `dapodik-bridge/test_fixed_sync.py:12`, `dapodik-bridge/test_fixed_sync2.py:12`; `dfa9525c`: `setup_api_key.php:33` | [ ] Belum dikonfirmasi |
| 2 | **SIMANTAP API Key lama** (daftar hapus di `ApiKey::whereIn('key', ...)`) | `dfa9525c`: `setup_api_key.php:26` | [ ] Belum dikonfirmasi (pastikan tidak aktif di DB produksi) |
| 3 | **Dapodik Web Service Token / Key** (`dapodik_token` / `token`, 15 karakter) | `898ce58c`: `dapodik-bridge/config.json:5`, `dapodik-bridge/test_sync_api.py:61`, `dapodik-bridge/check_endpoints.py:38`, `dapodik-bridge/FINAL_SOLUTION.md:14`, `dapodik-bridge/ERROR_ANALYSIS_REPORT.md:19` | [ ] Belum dikonfirmasi |
| 4 | **Kredensial Akun Admin SIMANTAP** (`email` + `kata_sandi` akun `admin` di skrip bootstrap) | `dfa9525c`: `setup_api_key.php:12,16` | [ ] Belum dikonfirmasi (pastikan sandi admin produksi berbeda / sudah diganti) |
| 5 | **Username/Email Login Dapodik** (payload percobaan login di skrip pengecekan endpoint) | `898ce58c`: `dapodik-bridge/check_endpoints.py:36` | [ ] Belum dikonfirmasi (verifikasi sandi akun Dapodik terkait sudah dirotasi) |

**Status Fase 0a:** Selesai — menunggu konfirmasi eksplisit dari pemilik bahwa seluruh kredensial di atas telah dirotasi sebelum menyusun rencana `git-filter-repo` (Fase 0b).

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
