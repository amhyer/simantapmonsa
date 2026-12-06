# Panduan Operasional — SIMANTAP MONSA

Dokumen ini adalah **satu-satunya panduan operasional kanonis**. Panduan lama
(`PANDUAN_DEPLOY.md`, `CICD.md`) tidak lagi berada di repositori; seluruh
prosedur deploy, CI/CD, backup, dan pemulihan kini dirangkum di sini agar
tidak ada lagi dua sumber yang bertentangan.

## 1. Versi terpin

| Komponen | Versi | Sumber pin |
|---|---|---|
| PHP | 8.4 | `.php-version`, `composer.json` (`^8.4`), CI |
| Node.js | 22 | `.nvmrc`, CI |
| PostgreSQL (produksi) | 16 | `docs/05-ARCHITECTURE.md` |
| Python bridge | 3.10+ | `dapodik-bridge/requirements.txt` |

`composer.lock` dan `package-lock.json` adalah sumber kebenaran dependensi;
jangan mengedit versi di `composer.json`/`package.json` tanpa memperbarui lock.

## 2. Deploy

1. Pastikan `.env` produksi mengikuti `.env.production.example`
   (nilai rahasia dari pengelola secret, bukan contoh).
2. `composer install --no-dev --optimize-autoloader`
3. `php artisan migrate --force`
4. `npm ci && npm run build`
5. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
   — lolos sejak Fase 0 (closure `/register` dipindah ke controller).
6. Aktifkan scheduler OS: `php artisan schedule:run` setiap menit
   (atau `schedule:work` di bawah systemd/supervisor).
7. Worker antrean: `php artisan queue:work` (database/redis sesuai `.env`).
8. Mode SaaS multi-sekolah: `SIMANTAP_MULTI_TENANT=true` pada satu instalasi;
   mode single-school: `false` (default).

## 3. Jadwal (routes/console.php)

| Perintah | Jadwal | Catatan |
|---|---|---|
| `dapodik:auto-sync` | tiap jam | hanya bila auto-sync aktif pada config tenant |
| `exam:preflight` | harian 05:00 | pemeriksaan kesiapan mesin ujian |
| `simantap:backup` | harian 02:00 | + rotasi, checksum SHA-256 (`.json.sha256`), salin offsite bila dikonfigurasi |
| `menu:usage-prune` | harian 03:30 | perapihan telemetri menu |
| `tenants:send-expiry-reminders` | harian 07:30 | pengingat masa aktif tenant |
| `cbt:finalize-expired` | tiap menit | finalisasi sesi ujian kedaluwarsa |
| `tka:refresh` | tiap 6 jam | penyegaran data TKA |

Semua tugas memakai `withoutOverlapping()`.

## 4. Backup & pemulihan

- Perintah: `php artisan simantap:backup`
- Setiap berkas `.json` ditemani sidecar `.json.sha256` (SHA-256 isi).
  Verifikasi sebelum restore:

  ```bash
  cd storage/app/backups && sha256sum -c <berkas>.json.sha256
  ```

- Rotasi menjangkau subdirektori `tenant-{id}/` (perbaikan Fase 1.3).
- Restore hanya melalui panel admin (allowlist tabel + batas baris),
  bukan menyalin berkas mentah ke database produksi.

## 5. CI/CD

- `.github/workflows/test.yml` — PHPUnit pada PHP 8.4 untuk `push` dan
  `pull_request` ke `main` (timeout job PHPUnit 35 menit).
- `.github/workflows/ci.yml` — smoke: `route:list`, `route:cache`,
  `schedule:list`.
- Suite test tidak bergantung pada `npm run build` (`withoutVite()` di
  `tests/TestCase.php`) dan berkas `settings.json` diisolasi per proses
  (`TEST_TOKEN`/PID) sehingga aman untuk paratest:

  ```bash
  vendor/bin/paratest --processes=4   # setelah composer require --dev brianium/paratest
  ```

- Secret scanning: aktifkan GitHub secret scanning + push protection pada
  pengaturan repositori (tidak dapat diotomatiskan dari kode).

## 6. Kredensial bridge

- `dapodik-bridge`: kata sandi Dapodik dari env `DAPODIK_PASSWORD`
  (fallback argumen CLI lalu prompt `getpass`). Jangan commit kata sandi.
- `presensi-bridge`: kunci API dari env `SIMANTAP_PRESENSI_API_KEY`
  (fallback nilai config). Log otomatis berotasi pada 5 MB.

## 7. Keamanan berlapis yang diketahui

- **CSP**: produksi berjalan *report-only* (`SIMANTAP_CSP_REPORT_ONLY=true`
  pada `.env.production.example`) sampai pelanggaran nol tercapai; baru
  kemudian enforcement diaktifkan bertahap per directive.
- **Checksum backup** bersifat integritas (SHA-256), bukan HMAC —
  berkas `.sha256` harus disimpan bersama berkas utama.
- **Arsip `.xsp`** dibatasi 100 MB per entri terurai dan 1000 entri
  (anti zip-bomb); enkripsi arsip memakai kunci publik sehingga
  bersifat obfuskasi, bukan kerahasiaan.

## 8. Troubleshooting cepat

| Gejala | Periksa |
|---|---|
| `route:cache` gagal | closure di `routes/*.php` — pindahkan ke controller |
| Auto-sync Dapodik diam | `dapodik:auto-sync` terjadwal? status config `success`/`gagal` |
| Sheets tidak sinkron | antrean jalan? `SyncGoogleSheetJob` gagal berulang (backoff) |
| Restore backup ditolak | checksum `.sha256` tidak cocok / allowlist tabel |
| Login sekolah salah tenant | subdomain cocok dengan `tenants.subdomain` |
