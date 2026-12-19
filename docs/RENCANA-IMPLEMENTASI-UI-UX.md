# Rencana Implementasi Penyelarasan UI/UX & Layout

**Acuan Desain:** [DESAIN-PENYELARASAN-UI-UX-DAN-LAYOUT.md](./DESAIN-PENYELARASAN-UI-UX-DAN-LAYOUT.md)  
**Aturan Wajib:**
- Jalankan test dengan PHP Herd: `C:\Users\USER\.config\herd\bin\php84\php.exe artisan test --exclude-group=slow`
- Wajib `phpunit` hijau sebelum setiap commit.
- Hormati pembagian area di `AGENTS.md` saat mengedit file bersama (`routes/web.php`, `sidebar.blade.php`, `MenuAuditTest.php`, `layouts/app.blade.php`).

---

## Gelombang A — Standarisasi Pola Halaman & Komponen Dasar

- [x] **A.1 Audit & dokumentasi komponen standar**
  - Petakan kelas utilitas di `resources/css/layout.css` dan `resources/css/padanan-bootstrap.css` untuk 4 pola halaman (Dasbor KPI, Tabel CRUD, Form/Pengaturan, Preview/Cetak). → Lihat [PANDUAN-KOMPONEN-UI-UX.md](./PANDUAN-KOMPONEN-UI-UX.md).
  - Pastikan seluruh view non-PDF memakai token semantik (`var(--bad)`, `.table-wrapper`, `<label for="...">`).
- [x] **A.2 Audit halaman GET tanpa pintu masuk menu**
  - Tinjau daftar 29 rute di `storage/logs/menu-inventory.md` bagian *Rute halaman GET tanpa pintu masuk menu* — seluruh 29 rute terverifikasi sah (11 API/JSON/Docs, 9 Ekspor/Cetak, 5 Alias e-Rapor SD, 4 Khusus/Auth/Sidebar `pengawas`).
- [x] **Verifikasi Gelombang A:**
  - `KualitasAntarmukaBladeTest` dan `MenuAuditTest` hijau.

---

## Gelombang B — Penyelarasan Peran Harian (*Mobile-First*)

- [x] **B.1 Peran `siswa` (14 entri) & `ortu` (10 entri)**
  - Audit seluruh view `siswa` (23 file) & `ortu` (11 file): 100% tabel web sudah memakai `.table-wrapper`/`.table-responsive` (1 file tanpa wrapper adalah `pelengkap-show.blade.php` yang merupakan dokumen cetak A4).
  - Menambahkan aturan *touch target* mobile (`min-height: 44px` pada `@media (max-width: 768px)`) untuk `.btn`, `.form-control`, dan `.form-select` di [layout.css](../resources/css/layout.css).
- [x] **B.2 Peran `guru` (53 entri) & `pegawai` (3 entri)**
  - Audit seluruh view `guru` (86 file) & `pegawai` (2 file): 100% tabel sudah memakai `.table-wrapper` dan struktur menu `guru` sudah terkelompok sesuai alur kerja (*Pembelajaran* → *Asesmen* → *Wali Kelas* → *CBT/Tryout/TKA* → *Pemantauan* → *Laporan*).
- [x] **Verifikasi Gelombang B:**
  - `AllRolesPagesAndFormsAuditTest`, `KualitasAntarmukaBladeTest`, dan `npm run build` hijau.

---

## Gelombang C — Konsolidasi Admin (78 entri), `kepsek` (14), & `super_admin` (9)

- [x] **C.1 Konsolidasi halaman pengaturan `admin` yang satu konteks**
  - Menambahkan komponen navigasi sub-tab kontekstual ([subtabs.blade.php](../resources/views/admin/partials/subtabs.blade.php) + `.subtabs-bar` di `layout.css`) untuk kelompok **Pengaturan Rapor & Cetak** (`Tanggal Rapor` ↔ `Logo & TTD` ↔ `Pengaturan Cetak Rapor` ↔ `Modifikasi Tampilan Rapor`) dan **Pengaturan Transkrip Ijazah** (`Setting Transkrip` ↔ `Nomor Ijazah` ↔ `Mapping Mapel Ijazah`) tanpa memutus rute lama.
- [x] **C.2 Audit konsistensi `kepsek` & `super_admin`**
  - Audit seluruh view `kepsek` (16 file) & `superadmin` (11 file): 100% tabel sudah memakai `.table-wrapper`.
- [x] **Verifikasi Gelombang C & Final:**
  - `MenuAuditTest`, `MenuInventoryTest`, `DapodikResetTest`, `KualitasAntarmukaBladeTest`, serta full suite `php84 artisan test --exclude-group=slow`.
