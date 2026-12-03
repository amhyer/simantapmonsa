# Deploy SIMANTAP ke PaaS (Deteksi "Node app" → Laravel/PHP)

Panduan ini untuk platform yang mendeteksi repo secara otomatis (Railway, Sevalla,
Coolify, Render, dsb.) dan punya field **Folder / Install / Build / Before start / Start**
seperti pada tangkapan layar panel.

---

## 1. Kenapa panel menulis "Node app"

Repo ini **memang** berisi `package.json` (Vite + Tailwind + Playwright), tetapi itu hanya
untuk **membangun aset** `public/build/`. Aplikasinya sendiri adalah:

| Fakta | Nilai |
|---|---|
| Framework | Laravel 13 (`composer.json`) |
| Bahasa | **PHP 8.4** (bukan Node) |
| Database | **PostgreSQL 16** — `DB_CONNECTION=pgsql` (SQLite hanya untuk test) |
| Entry point | `public/index.php` → **bukan** root repo |
| Aset | `npm run build` (Vite) — `public/build/` di-gitignore, wajib di-build |
| Node | 22 (untuk build saja; Vite 8 butuh Node ≥ 22.12 / ≥ 20.19) |

Jadi "Supported: Node app" itu **deteksi yang salah sasaran**: menjalankan
`npm start`/`vite` sebagai server akan gagal. Yang harus disetel adalah PHP.

---

## 2. Isian setiap field

Ikuti urutan pada tangkapan layar:

| Field | Isi |
|---|---|
| **Folder** | `/` (repository root) — biarkan seperti sekarang |
| **Install** | `composer install --no-dev --optimize-autoloader --no-interaction --no-progress && npm ci --ignore-scripts --no-audit --no-fund` |
| **Build** | `npm run build` |
| **Before start** | *(kosong)* — migrasi sudah dijalankan otomatis oleh start command |
| **Start** | `bash deploy/paas/start.sh` |
| **Add a PostgreSQL database** | **Aktifkan** (wajib, jangan biarkan mati) |

> Kalau panel menolak perintah gabungan pada field **Install**, pisahkan:
> **Install** = `composer install --no-dev --optimize-autoloader --no-interaction --no-progress`,
> lalu tambahkan `npm ci --ignore-scripts --no-audit --no-fund && npm run build` di awal **Build**
> — diikuti `npm run build`.

### Mengapa "Start" bukan `php artisan serve` polos?

`deploy/paas/start.sh` melakukan hal yang kalau dilewatkan akan membuat situs rusak total:

1. `php artisan storage:link` — `public/storage` tidak ada di repo (gitignored); tanpa ini foto siswa/berkas unduhan 404.
2. `php artisan migrate --force` — **tanpa `--seed`** (seeder membuat akun `admin/admin123`).
3. `config:cache` / `route:cache` / `view:cache` / `event:cache` — dibuat **saat runtime** setelah env platform ada, supaya `APP_KEY`, `DB_*`, `APP_URL` tidak ter-bake dengan nilai salah.
4. `php artisan serve --host=0.0.0.0 --port=$PORT` — bind ke `0.0.0.0`, bukan `127.0.0.1`.

---

## 3. Environment variables (wajib)

Ambil daftar lengkap dari `.env.production.example`. Minimal yang **harus** diisi:

```env
APP_NAME=SIMANTAP_MONSA
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...            # WAJIB: generate sekali, lihat di bawah
APP_TIMEZONE=Asia/Makassar
APP_URL=https://<domain-preview-anda>   # HARUS sama dengan URL publik, tanpa garis miring di akhir
APP_LOCALE=id

DB_CONNECTION=pgsql
DB_URL=${{Postgres.DATABASE_URL}}       # atau isi DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME/DB_PASSWORD
DB_SSLMODE=require                       # Postgres cloud biasanya wajib require

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
LOG_CHANNEL=stderr                       # log masuk ke panel platform
SESSION_SECURE_COOKIE=true

SIMANTAP_TRUST_HOSTS_ENABLED=true
SIMANTAP_TRUSTED_HOSTS=<domain-preview>  # domain non-APP_URL (mis. subdomain platform)
SIMANTAP_TRUSTED_PROXIES=*               # platform PaaS = di belakang proxy
```

Membuat `APP_KEY` (jalankan sekali, tempel hasilnya ke env panel):

```bash
php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
```

Contoh yang sudah jadi untuk **pengembangan/preview saja** (jangan untuk produksi
berisi data siswa): `base64:vAt597GZ69k5rlOJXqbrWaxW7qYhL1R+c/v4uQd4a6M=`
— kalau dipakai, tetap generate ulang untuk domain sekolah sungguhan.

### ⚠️ Dua jebakan yang paling sering bikin "400 Host tidak izinkan" / "cookie hilang"

1. **`TrustHosts`** (`app/Http/Middleware/TrustHosts.php`) menolak Host header yang
   bukan `APP_URL`. Domain preview platform **tidak sama** dengan `APP_URL`, jadi
   daftarkan domain itu di `SIMANTAP_TRUSTED_HOSTS` (pisahkan koma untuk beberapa domain).
2. **`TrustProxies`** default kosong = tidak percaya proxy mana pun. Tanpa
   `SIMANTAP_TRUSTED_PROXIES=*`, Laravel mengira request datang via HTTP, lalu
   `URL::forceScheme('https')` di produksi menghasilkan URL campuran → login gagal/loop.

---

## 4. Setelah deploy: buat akun admin pertama

Seeder **dilarang** di produksi. Jalankan dari terminal/console platform
(bukan lewat browser):

```bash
# Mode multi-tenant (default .env.production.example)
php artisan superadmin:create --user=superadmin --name="Super Administrator" \
  --email=pusat@domain-anda.id --pass="SANDI-KUAT-ANDA"

php artisan tenant:create --npsn=40301234 --nama="SDN Contoh 01" \
  --subdomain=sdncontoh01 --jenjang=SD \
  --admin-user=admin_sdncontoh01 --admin-nama="Administrator Sekolah" \
  --admin-email=admin@sdncontoh01.sch.id --admin-pass="SANDI-KUAT-ANDA"
```

Mode single-school (`SIMANTAP_MULTI_TENANT=false`): buat admin lewat
`php artisan tinker`/`db:seed` sesuai bagian 6.2 `DEPLOYMENT.md`.

Cek kesehatan: `GET /up` harus `200`.

---

## 5. Scheduler & queue

Tanpa dua ini, fitur berikut **tidak jalan**: backup harian, finalisasi CBT
kedaluwarsa (tiap menit), pengingat masa aktif sekolah, pembersihan telemetri menu.

- **Scheduler** (cron tiap menit — paling mudah via Cron Job layanan):
  ```bash
  php artisan schedule:work
  ```
  (atau entri cron `* * * * * cd /app && php artisan schedule:run >> /dev/null 2>&1`)
- **Queue worker** (job database: email, ekspor, sinkronisasi):
  ```bash
  php artisan queue:work --tries=3 --timeout=120
  ```
- **PENTING — `APP_KEY`:** `config:cache` **tidak** mengunci `APP_KEY` (Laravel membacanya
  langsung dari env), jadi worker/cron aman memakai `APP_KEY` yang sama dengan web.
  Pastikan **satu nilai `APP_KEY` untuk semua service**.

---

## 6. Batasan filesystem PaaS (baca sebelum go-live)

Container PaaS **ephemeral**: setiap deploy/perubahan env, isi disk di-reset.

| Yang hilang saat redeploy | Dampak | Solusi |
|---|---|---|
| `storage/app/public` (foto siswa, tanda tangan, lampiran) | foto/berkas 404 | mount **volume persisten** ke `/app/storage`, atau pindah ke S3/MinIO (`config/filesystems.php` sudah menyediakan disk `s3`) |
| `storage/app/private` (berkas privat, backup) | backup & dokumen hilang | idem |

Aman (karena pakai database): session, cache, queue, migrasi.

Untuk sekolah sungguhan, `DEPLOYMENT.md` (VPS + Nginx + PostgreSQL) tetap acuan utama;
PaaS ini cocok untuk staging/preview/uji coba.

---

## 7. Alternatif paling andal: Dockerfile

Kalau platform mendukung "Dockerfile" sebagai build strategy (Railway, Render,
Coolify, dsb.), pakai itu dan **abaikan** deteksi Node. Sketsanya:

```dockerfile
FROM serversideup/php:8.4-fpm-nginx
USER root
RUN install-php-extensions pdo_pgsql gd zip bcmath intl exif sodium
USER www-data
COPY --chown=www-data:www-data . /var/www/html
RUN composer install --no-dev --optimize-autoloader --no-interaction \
 && npm ci --ignore-scripts && npm run build
ENV PHP_OPCACHE_ENABLE=1 APP_ENV=production
```

Cek dokumentasi image `serversideup/php` untuk nama env yang tepat
(`AUTORUN_ENABLED`, `PHP_OPCACHE_ENABLED`, dsb.) — di platform tertentu
"Autorun" otomatis menjalankan migrasi saat container start.

---

## 8. Checklist cepat sebelum mengklaim "sudah live"

- [ ] `GET /` → halaman landing tampil **dengan CSS** (artinya `npm run build` jalan)
- [ ] `GET /up` → `200`
- [ ] Login admin berhasil dan **tetap** login setelah pindah halaman (cookie/session benar)
- [ ] Unggah 1 foto siswa → tampil (artinya `storage:link` + volume/objek storage benar)
- [ ] `php artisan migrate:status` → semua migrasi `Ran` (126 migrasi)
- [ ] Log bersih di panel (tidak ada `Host tidak diizinkan`, `SQLSTATE`, `APP_KEY` kosong)
- [ ] Cron `schedule:work` dan queue worker hidup (lihat log masing-masing service)
