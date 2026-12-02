# Backlog Pengembangan SIMANTAP MONSA

Dokumen ini mengelompokkan seluruh item backlog dan tugas lanjutan ke dalam tiga prioritas agar peluncuran tetap fokus, aman, dan terukur.

## 1. Wajib Sebelum Rilis Publik
- **Rotasi kredensial manual (pemilik)**: cabut/ganti token Dapodik yang pernah ada di `app/Services/SchoolDataService.php` & riwayat Git, ganti password akun yang pernah ter-hardcode di `dapodik_auto_pull.py`, serta audit & reset akun ber-password bawaan via `php artisan akun:audit-password-bawaan` (dry-run dulu, lalu `--apply --export=/tmp/reset-sandi-awal.csv` setelah backup DB).
- **Verifikasi prasyarat mode satu sekolah (`SIMANTAP_MULTI_TENANT=false`)**: pastikan pada database target `SELECT count(*) FROM tenants` = `0` dan `SELECT count(*) FROM users WHERE tenant_id IS NOT NULL` = `0` (jika tidak, akun `tenant_id = null` terkena `403` global oleh `app/Http/Middleware/EnsureSchoolContext.php`).
- **Cutover privasi foto siswa (`docs/CUTOVER-FOTO.md`)**: migrasi foto lama dari disk `public` ke `local` (`php artisan siswa:migrasi-foto-private`), pastikan `hanya_public = 0`, set `SIMANTAP_FOTO_FALLBACK_PUBLIC=false`, dan blokir `/storage/foto-siswa/` (`404`) di Nginx/CDN.
- **Bangun ulang Bridge & validasi URL HTTPS**: bangun ulang `SIMANTAP-Bridge.exe`, isi `DAPODIK_BRIDGE_SHA256`, dan validasi `dapodik.bridge_download_url` wajib diawali `https://` (`config/dapodik.php`).
- **Pemindaian rahasia & pembersihan riwayat Git**: jalankan `gitleaks` sebelum membuka repositori publik, dan pertimbangkan `git filter-repo` **hanya** jika repositori bersifat publik serta **setelah** seluruh kredensial dirotasi.
- **[SELESAI] Keselarasan versi PHP 8.3 vs 8.4 (`composer.lock`)**: proyek, CI (`.github/workflows/ci.yml`), dan `docs/DEPLOY.md` distandarkan ke **PHP 8.4** (`composer.json`: `^8.4`) selaras dengan `symfony/* v8.1.x` (`>=8.4.1`) di `composer.lock`.

## 2. Segera Setelah Rilis
- **[SELESAI] Privasi foto pegawai (`User.foto`)**: `User::fotoUrl()` sudah mengarah ke route terotorisasi `media.pegawai.foto` (`App\Http\Controllers\Media\PegawaiFotoController`) yang membaca disk privat `local` dengan otorisasi Gate `view-pegawai-foto` dan validasi MIME (`finfo`).
- **Pemindai rahasia di CI**: integrasikan `gitleaks` ke `.github/workflows/ci.yml` setelah rotasi kredensial selesai.
- **[SELESAI] S6 — Uji TTL nyata `IdentityCardService::svgQr` & `setting()` multi-tenant**: uji TTL nyata via `Carbon::setTestNow` telah ditambahkan di `tests/Feature/TenantCacheIsolationTest.php`, dan `setting()` kini memakai tabel `tenant_settings` + `php artisan settings:migrasi-ke-db`.
- **[SELESAI] Evaluasi `set_time_limit(120)` Dapodik**: `DapodikClient` kini memakai `Http::connectTimeout(10)->timeout(30)` eksplisit agar host LAN tak terjangkau gagal cepat, dan `set_time_limit(120)` pada `DapodikController::semesters()` dilewati saat unit test.
- **[SELESAI] Pindahkan mutasi & render berat cetak kartu massal ke POST/Queue**: `GET /admin/presensi/kartu-siswa/cetak-massal` dan `GET /admin/presensi/kartu-pegawai/cetak-massal` kini bersifat pratinjau *read-only* tanpa efek samping (`autoIssue=false`, tanpa `set_time_limit(180)`, tanpa update `printed_at`); cetak PDF massal berjalan via `POST /admin/presensi/kartu/cetak-massal/antre` → `App\Jobs\GenerateKartuMassalPdfJob` dengan progres (`CetakKartuMassalBatchStore`), pembatalan, unduhan privat (`local` disk), dan penandaan `printed_at` hanya setelah PDF selesai disimpan.
- **[SELESAI] Hashing di luar transaksi `MassPasswordResetService`**: komputasi `Hash::make()` (bcrypt ±270 ms/akun) di `app/Services/Admin/MassPasswordResetService.php` sudah berjalan di luar `DB::transaction` agar kunci baris tabel `users` tetap singkat.
- **Opsi Queue Job untuk reset & generate massal >500 akun**: jika batas `SIMANTAP_RESET_MASSAL_MAX=100` terasa menyulitkan untuk sekolah besar, pindahkan eksekusi hash ke queue job dengan hasil terenkripsi ber-TTL pendek di cache.

## 3. Nanti
- **Fase 2 — Modul CBT (`SIMANTAP_CBT_ENABLED=true`) — Ekstraksi `CbtQuestionService` untuk Admin**: ekstrak logika mutasi soal (`lockForUpdate`, batas 200 soal/bank, sinkronisasi `LegacyExamMapper`) dari `app/Http/Controllers/Cbt/CbtQuestionController.php` ke `App\Services\Cbt\CbtQuestionService` dan tambahkan endpoint `/admin/cbt/banks/{bank}/questions/*` + audit `AktivitasService`.
- **Fase 2 — Modul CBT — Impor soal massal Word/Excel**: tambahkan fitur impor butir soal pilihan ganda dari Word/Excel pada Bank Soal CBT.
- **Fase 2 — Modul CBT — Uji beban & Redis**: aktifkan Redis untuk `SIMANTAP_CBT_BUFFER_ASYNC=true` dan lakukan uji beban (k6) sebelum menyalakan `SIMANTAP_CBT_ENABLED=true`.
- **Pengerasan CSP menuju Enforce tanpa `unsafe-inline`/`unsafe-eval`**: `SIMANTAP_CSP_REPORT_ONLY=true` + `/csp-report` sudah tersedia dan `javascript:` di `resources/views/errors/layout.blade.php` telah dihapus; tersisa refactor bertahap `resources/views/` (inline `<script>`, `<style>`, atribut `style="..."`, handler event inline, serta migrasi Alpine ke `@alpinejs/csp` atau vanilla JS).
- **Penjagaan pembuatan tenant saat mode satu sekolah**: tambahkan penjagaan serupa `/daftar-sekolah` pada `/superadmin/tenants` (`app/Http/Controllers/SuperAdmin/TenantController.php`) serta opsi `--force`/konfirmasi pada CLI `tenant:create` dan `tenant:backfill`.
- **Optimasi kecepatan suite tes**: evaluasi `php artisan test --parallel` untuk mempercepat `composer test`.
