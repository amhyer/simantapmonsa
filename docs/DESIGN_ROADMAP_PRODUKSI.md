# Desain Arsitektur & Roadmap Produksi SIMANTAP (Skala Provinsi / Nasional)

Tanggal: 2026-12-14  
Status: Disetujui (Validated Design)

---

## 1. Understanding Summary

- **Apa yang dirancang:** Rencana arsitektur dan roadmap terpadu SIMANTAP mencakup 4 pilar:
  1. Kesiapan rilis produksi & keamanan multi-tenant.
  2. Stabilitas & performa teknis (`tryout.spec.js`, strategi E2E, kompatibilitas query).
  3. Desain UX & alur kerja lintas 8 peran (`super_admin`, `admin`, `kepsek`, `guru`, `tendik`, `pengawas`, `siswa`, `ortu`).
  4. Pengembangan fitur lanjutan (CBT, Tryout, e-Rapor, TKA, Pembelajaran Mendalam).
- **Tujuan:** Menjadikan SIMANTAP siap produksi untuk skala **provinsi/nasional (100+ sekolah, puluhan ribu peserta CBT bersamaan)** dengan isolasi tenant ketat, paritas penuh e-Rapor SD, dan pengujian otomatis yang andal.
- **Target Pengguna:** Seluruh 8 peran aktif (`super_admin`, `admin`, `kepsek`, `guru`, `tendik`, `pengawas`, `siswa`, `ortu`).
- **Batasan Utama:** Laravel 13 + Blade + Alpine.js + Tailwind CSS 4; PostgreSQL (single-database multi-tenant dengan `BelongsToTenant` & `IdentifyTenant`); Redis-first autosave & sharded counters untuk CBT/ujian; PHP 8.4; zero cross-tenant leak dan zero hardcoded dummy data.
- **Explicit Non-Goals:** Tidak mengganti stack frontend ke SPA React/Vue penuh, dan tidak memigrasikan arsitektur ke database-per-tenant.

---

## 2. Non-Functional Requirements & Assumptions

- **Skala & Performa:** Mendukung 100+ tenant dan >= 10.000 peserta CBT/Tryout serentak melalui Redis-first autosave sebelum flush batch asinkron ke PostgreSQL, serta `DistributedConsistencyGuard` (Redis atomic lock) pada submit ujian.
- **Keamanan & Privasi:** Isolasi ketat `tenant_id` di seluruh model transaksional, UUID pada seluruh URL publik, pembatasan rate-limit login, serta kepatuhan `composer audit`, `npm audit`, dan PHPStan level 5.
- **Reliabilitas & E2E:** Seluruh suite PHPUnit (`sqlite` & `pgsql`) serta 12 skenario Playwright E2E wajib hijau stabil sebelum rilis.
- **Pemeliharaan:** Perubahan menghormati pembagian area kerja repositori (`Cbt/` vs `Transkrip/Cetak/Sidebar/Security`) dan file bersama (`routes/web.php`, `sidebar.blade.php`, `layouts/app.blade.php`).

---

## 3. Decision Log

| ID | Keputusan | Alternatif yang Dipertimbangkan | Alasan Pemilihan |
| :--- | :--- | :--- | :--- |
| **D1** | Memilih *Production-First Modular Roadmap* (3 gelombang) | *Big-Bang Parallel Expansion*, *Lean Release Gate Only* | Risiko regresi paling rendah pada jalur kritis CBT/e-Rapor dan cepat mencapai status siap rilis tanpa over-engineering. |
| **D2** | Redis-first autosave + Queue batch flush (`Horizon`) + PgBouncer | Direct DB write tiap detik per peserta | Menghindari bottleneck koneksi dan `INSERT/UPDATE` ribuan baris/detik di PostgreSQL saat ujian serentak. |
| **D3** | Menetapkan Playwright Node.js (`tests/e2e/*.spec.js`) sebagai runner E2E resmi | Menulis ulang E2E ke `go-playwright` | Go SDK belum terpasang dan suite Playwright JS sudah matang di CI (`.github/workflows/test.yml`); menghindari duplikasi suite dua bahasa. |
| **D4** | Memberi kelonggaran rate-limit `/login` khusus `APP_ENV=e2e` | Menonaktifkan rate-limit global atau membiarkan `globalSetup` gagal saat run berulang | Menjaga keamanan produksi tetap ketat sambil membuat run ulang E2E lokal/CI stabil. |
| **D5** | Mempertahankan Blade + Alpine.js dan memprioritaskan *Mobile UX Hardening* ujian siswa serta konsistensi 8 peran | Migrasi frontend ke SPA penuh | Konsisten dengan stack aplikasi saat ini dan langsung menyelesaikan kebutuhan UX paling kritis. |
| **D6** | Menempatkan ekspansi fitur lanjutan di Gelombang 3 setelah Gelombang 1 & 2 hijau | Mengembangkan fitur baru bersamaan dengan perbaikan release gate | Menjaga stabilitas jalur produksi terlebih dahulu sebelum menambah kompleksitas baru. |

---

## 4. Final Design

### 4.1 Arsitektur Skala Provinsi & Kesiapan Rilis Produksi
- **Multi-Tenant Isolation:** Single-database PostgreSQL dengan `PgBouncer`, trait `BelongsToTenant`, middleware `IdentifyTenant`, dan UUID pada seluruh ID publik.
- **High-Concurrency Exam Engine:**
  - Autosave jawaban siswa ke Redis (key per `attempt_uuid`), di-flush secara batch/asinkron ke tabel `attempt_answers` melalui Queue Worker (`Horizon`).
  - Monitoring proktor real-time memakai sharded Redis counters + Laravel Reverb (`CheatDetected`, `AnswerUpdated`), tanpa query `COUNT(*)` berulang ke PostgreSQL.
  - Submit ujian dilindungi `DistributedConsistencyGuard` (Redis lock).
- **Runtime & Keamanan:** Nginx + PHP-FPM multi-worker atau Laravel Octane, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, cache hanya untuk data skalar/array (dilarang cache model Eloquent), `APP_DEBUG=false`, `composer audit` & `npm audit` 0 advisory, PHPStan level 5 bersih.

### 4.2 Stabilitas Teknis, Pengujian E2E & Optimasi Query
- **Perbaikan `tests/e2e/tryout.spec.js`:** Memisahkan penutupan konteks di `saveTraceAndClose` agar teardown `context.close()` tidak terkena timeout 90s saat dijalankan di server single-process, serta kelonggaran rate-limit `/login` khusus `APP_ENV=e2e`.
- **Cakupan E2E Lintas Peran:** Melengkapi suite Playwright (`aplikasi`, `cbt`, `landing`, `layout-a11y`, `tka`, `tryout`) dengan smoke check untuk `kepsek`, `pengawas`, `tendik`, dan `super_admin` melengkapi `MenuAuditTest.php`.
- **Kompatibilitas Driver & UI:** Query di jalur yang diuji PHPUnit kompatibel dengan SQLite in-memory dan PostgreSQL; seluruh tabel Blade dibungkus `.table-wrapper`.

### 4.3 Desain UX & Alur Kerja Lintas 8 Peran
- **Admin (`Emerald`):** Paritas penuh e-Rapor SD dengan isolasi semester aktif.
- **Guru (`Amber` / `Blue`):** Alur input nilai/CP e-Rapor, bank soal & proctoring CBT/Tryout, dan perangkat Pembelajaran Mendalam.
- **Siswa (`Violet`):** *Mobile UX Hardening* di layar ujian (navigasi soal ramah sentuh, status tersimpan real-time, umpan balik sensor `visibilitychange`).
- **Kepsek & Pengawas:** Supervisi mutu internal (Kepsek) serta switcher *Sekolah Binaan* (`terhubung_dengan`), Radar Mutu, supervisi berjenjang, dan laporan visitasi PDF (Pengawas).
- **Tendik:** Alur cepat presensi pegawai (`/presensi/pegawai`) dan pengajuan izin.
- **Ortu:** Pantauan nilai, kehadiran, dan laporan kesiapan TKA anak yang tertaut (`terhubung_dengan`).
- **Super Admin (`Indigo`):** Manajemen kuota tenant, langganan/invoice, tiket dukungan, dan pemantauan platform.

### 4.4 Urutan Gelombang Eksekusi
1. **Gelombang 1 (Release Gate & Stabilitas):** Perbaiki `tryout.spec.js` + throttle `APP_ENV=e2e`, jalankan `release-check`, uji beban Redis autosave CBT, audit `tenant_id`, pastikan `PHPUnit` + 12 Playwright E2E 100% hijau.
2. **Gelombang 2 (UX & Kelengkapan Peran):** *Mobile UX Hardening* ujian siswa + E2E smoke check untuk `kepsek`, `pengawas`, `tendik`, dan `super_admin`.
3. **Gelombang 3 (Ekspansi Fitur):** Analisis butir soal CBT (`attempt_answers`), penjadwalan ujian bergelombang, audit log pengiriman Dapodik, dan *early warning* TKA / tindak lanjut supervisi PM.
