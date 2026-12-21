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
- **[SELESAI] Privasi foto pegawai (`User.foto`)**: foto pegawai di `app/Services/Presensi/IdentityCardService.php` sudah dipindahkan dari `asset('storage/...')` ke disk `local` + route terotorisasi `/media/pegawai/{uuid}/foto` (teruji oleh `PegawaiFotoPrivacyTest`).
- **[SELESAI] Pemindai rahasia di CI**: job `secret-scan` (`gitleaks/gitleaks-action@v2`) ditambahkan ke `.github/workflows/ci.yml` untuk memindai commit baru/PR.
- **[SELESAI] S6 — Uji TTL nyata & `settings.json` multi-tenant**: uji TTL nyata `IdentityCardService::svgQr` terpasang di `PendingBacklogRemediationTest`, dan `setting()` (`app/helpers.php`) sudah diisolasi per `tenant_id` (`settings-t{id}.json` + `SekolahSettings`).
- **[SELESAI] Evaluasi `set_time_limit(120)` Dapodik**: `set_time_limit` sudah dihapus dari `DapodikController.php` dan `DapodikClient.php` memakai `Http::timeout(30)` eksplisit.
- **[SELESAI sebagian] Pindahkan mutasi & render berat cetak kartu massal ke POST/Queue**: mutasi `printed_at` & penerbitan QR di `PresensiKartuController` sudah dipisah dari `GET` ke `POST /admin/presensi/kartu-siswa/cetak-massal/terbitkan` (`a9649a8`); tersisa opsi unduhan PDF asinkron berbasis queue bila diperlukan.
- **[SELESAI] Hashing di luar transaksi `MassPasswordResetService`**: `Hash::make()` di `app/Services/Admin/MassPasswordResetService.php` sudah dipindahkan ke luar `DB::transaction`.
- **Opsi Queue Job untuk reset & generate massal >500 akun**: jika batas `SIMANTAP_RESET_MASSAL_MAX=100` terasa menyulitkan untuk sekolah besar, pindahkan eksekusi hash ke queue job dengan hasil terenkripsi ber-TTL pendek di cache.

## 3. Nanti
- **Fase 2 — Modul CBT (`SIMANTAP_CBT_ENABLED=true`) — Ekstraksi `CbtQuestionService` untuk Admin**: ekstrak logika mutasi soal (`lockForUpdate`, batas 200 soal/bank, sinkronisasi `LegacyExamMapper`) dari `app/Http/Controllers/Cbt/CbtQuestionController.php` ke `App\Services\Cbt\CbtQuestionService` dan tambahkan endpoint `/admin/cbt/banks/{bank}/questions/*` + audit `AktivitasService`.
- **Fase 2 — Modul CBT — Impor soal massal Word/Excel**: tambahkan fitur impor butir soal pilihan ganda dari Word/Excel pada Bank Soal CBT.
- **Fase 2 — Modul CBT — Uji beban & Redis**: aktifkan Redis untuk `SIMANTAP_CBT_BUFFER_ASYNC=true` dan lakukan uji beban (k6) sebelum menyalakan `SIMANTAP_CBT_ENABLED=true`.
- **Pengerasan CSP menuju Enforce tanpa `unsafe-inline`/`unsafe-eval`**: `javascript:` terakhir di `resources/views/errors/layout.blade.php` sudah dihapus (`bea6efa`) dan 84 form `onsubmit="return confirm"` sudah dimigrasi ke `data-confirm` (2 ruang ujian siswa sengaja tetap native sesuai E2E). Sisa refactor bertahap `resources/views/` (blok `<script>`/`<style>` inline, atribut `style="..."`, handler event inline lain, serta migrasi 3 view `x-data` ke `@alpinejs/csp` atau vanilla JS).
- **[SELESAI] Penjagaan pembuatan tenant saat mode satu sekolah**: sudah terpasang pada `/superadmin/tenants` (`TenantController::store()`), `tenant:create --force`, dan `tenant:backfill-existing --force`.
- **[SELESAI] Optimasi kecepatan suite tes**: `brianium/paratest` (`^7.20`) dipasang di `require-dev` dan skrip `composer test:parallel` (`php artisan test --parallel --exclude-group=slow`) ditambahkan di `composer.json`.
