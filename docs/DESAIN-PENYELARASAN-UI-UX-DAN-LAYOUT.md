# Desain Penyelarasan UI/UX, Layout, dan Fitur — SIMANTAP MONSA

**Tanggal:** 2026-12-18  
**Status:** Tervalidasi (Hasil Brainstorming)  
**Cakupan:** 181 entri menu lintas 7 peran (`super_admin`, `admin`, `kepsek`, `guru`, `pegawai`, `siswa`, `ortu`)

---

## 1. Ringkasan Pemahaman (Understanding Summary)

- **Tujuan:** Menyelaraskan UI/UX, layout, navigasi, dan konsistensi komponen di seluruh 181 entri menu lintas 7 peran agar tampilan setiap halaman selaras dengan fungsinya.
- **Latar Belakang:** Mengurangi kepadatan menu Admin (78 entri lintas 4 tab: `e-Rapor`, `CBT`, `TKA`, `Setup`), menghilangkan tumpang tindih alur antar-halaman, dan memastikan pengalaman *mobile-first* untuk pengguna harian.
- **Target Perangkat per Peran:**
  - *Mobile-first:* `siswa`, `ortu`, `guru`, `pegawai` (ujian CBT, presensi/QR, input nilai, lihat rapor di HP).
  - *Desktop-first (tetap responsif):* `admin`, `kepsek`, `super_admin` (tabel padat, filter multi-kolom, pengaturan sistem, cetak PDF).
- **Batasan Teknis:**
  - Tetap memakai **Laravel Blade + Alpine.js + CSS token** (`layout.css`, `padanan-bootstrap.css`, `.table-wrapper`, `var(--bad)`) tanpa menambah library JS berat.
  - Konsolidasi halaman/rute yang tumpang tindih diperbolehkan selama logika bisnis inti, isolasi `tenant_id`, dan *feature flag* tetap terjaga.
  - Seluruh test suite (`1015+` test PHPUnit, `MenuAuditTest`, `KualitasAntarmukaBladeTest`) wajib tetap hijau di setiap tahap.
- **Non-Goals:**
  - Tidak menulis ulang logika bisnis backend dari nol.
  - Tidak memigrasikan frontend ke SPA (React/Vue).

---

## 2. Asumsi & Kebutuhan Non-Fungsional

1. **Performa:** Tetap ringan dengan bundle Vite saat ini; interaktivitas memakai Alpine.js dan *partial rendering* Blade.
2. **Skala:** Mendukung multi-tenant dengan ribuan siswa/guru per sekolah; tabel data besar wajib memakai paginasi/pencarian dan dibungkus `.table-wrapper`.
3. **Keamanan & Privasi:** Penyatuan atau pemindahan rute tetap menghormati middleware `tenant_id`, `role`, `tenant.feature`, dan lolos `MenuAuditTest`.
4. **Reliabilitas:** Halaman kritis (ujian CBT siswa, cetak rapor/transkrip PDF, sinkronisasi Dapodik) diprioritaskan stabilitasnya.
5. **Pemeliharaan:** Perubahan mengikuti pembagian area kerja pada `AGENTS.md` dan dipecah per gelombang kecil.

---

## 3. Decision Log

| # | Keputusan | Alternatif yang Dipertimbangkan | Alasan Pemilihan |
|---|---|---|---|
| 1 | **Penyelarasan Bertahap (3 Gelombang)** berbasis 2 layout existing (`app.blade.php` & `admin-with-tabs.blade.php`) | (a) Perombakan total *unified shell* & rute serentak; (b) Poles visual lokal tanpa ubah struktur | Risiko regresi rendah, mudah diuji per gelombang, dan selaras dengan koordinasi `AGENTS.md`. |
| 2 | **Konsolidasi Admin via sub-tab internal** + mempertahankan *redirect*/alias rute lama | Menghapus rute lama secara langsung | Mengurangi kepadatan 78 menu Admin tanpa memutus bookmark, link, maupun test yang ada. |
| 3 | **Pemisahan tegas view web (CSS token `var(--...)`) vs view PDF DomPDF (hex eksplisit)** + *guardrail* `KualitasAntarmukaBladeTest` | Menyamakan CSS token ke template PDF | DomPDF tidak mendukung CSS custom properties (`var(--bad)`); *guardrail* test menjaga konsistensi otomatis. |

---

## 4. Desain Akhir

### 4.1. Arsitektur Layout & 4 Pola Halaman Standar

Setiap halaman non-PDF dipetakan ke salah satu dari 4 pola halaman standar:

1. **Pola Dasbor KPI & Status** (`dashboard`, `statistik`, `kesiapan`)
   - Header ringkas → grid kartu metrik (maks. 4 kolom desktop, 2 kolom mobile) → grafik/progres utama → daftar pintasan/peringatan.
   - Tidak menaruh tabel panjang di dasbor.
2. **Pola Manajemen Data / Tabel CRUD** (`siswa`, `guru`, `rombel`, `bank soal`, `kokurikuler`)
   - Toolbar aksi & filter → `.table-wrapper` dengan paginasi/pencarian → modal/drawer edit cepat (wajib `<label for="...">` dan token `var(--bad)` untuk aksi hapus).
   - Pada peran harian (`siswa`/`guru`/`ortu`), tabel lebar dilengkapi tampilan kartu responsif di layar `< 768px`.
3. **Pola Form, Pengaturan & Input Nilai** (`pengaturan`, `input nilai`, `bobot`, `mapping`)
   - Grup field terstruktur per kartu/section → tombol simpan jelas → umpan balik validasi inline (`.field-error`).
4. **Pola Preview & Cetak / PDF** (`cetak rapor`, `transkrip`, `kartu QR`, `leger`)
   - Halaman kontrol filter & preview memakai CSS token standar; template cetak (`-pdf.blade.php` / folder `pdf/`) terisolasi tanpa `var(--...)`.

### 4.2. Rencana Gelombang Penyelarasan

- **Gelombang A — Standarisasi Pola & Komponen:** Menetapkan acuan kelas/komponen Blade dan CSS token untuk 4 pola halaman di atas.
- **Gelombang B — Peran Harian (*Mobile-First*):**
  - `siswa` (14 entri) & `ortu` (10 entri): fokus ujian CBT (bebas distraksi via `cbt-exam.css`), presensi/QR, dan nilai/rapor dengan target sentuh >= `44px`.
  - `guru` (53 entri) & `pegawai` (3 entri): penataan menu sesuai alur kerja (*Mengajar* → *Input Nilai* → *Wali Kelas* → *CBT* → *Presensi*) dan optimalisasi input nilai di HP/laptop.
- **Gelombang C — Konsolidasi Admin (78 entri), `kepsek` (14), & `super_admin` (9):**
  - Pengelompokan sub-halaman pengaturan Admin yang satu konteks ke dalam sub-tab internal (mis. pengaturan cetak/tanggal/logo rapor, serta rangkaian pengaturan transkrip) dengan *redirect* rute lama bila diperlukan.
  - Penyelarasan tampilan *read-mostly* pada `kepsek` & `super_admin`.

### 4.3. Penanganan Error, Edge Cases, & Strategi Pengujian

- **Empty State:** Menu tetap tampil saat data sekolah kosong (sesuai kontrak `DapodikResetTest`); halaman wajib menyediakan *empty state* informatif dan CTA utama.
- **Feature Flag & Multi-Tenant:** Seluruh item menu dan sub-tab menghormati `tenantFeatureEnabled(...)`, `TenantMode::isMultiSchool()`, dan isolasi `tenant_id`.
- **Verifikasi Wajib Sebelum Commit:**
  - `KualitasAntarmukaBladeTest` (kepatuhan `label[for]`, `var(--bad)`, `.table-wrapper`)
  - `MenuAuditTest`, `MenuInventoryTest`, `AllRolesPagesAndFormsAuditTest`, `DapodikResetTest`
  - Full suite `C:\Users\USER\.config\herd\bin\php84\php.exe artisan test --exclude-group=slow`
  - (Opsional untuk gelombang mobile) Playwright smoke test (`playwright.smoke.config.js`) pada viewport desktop dan mobile.
