# Rencana Implementasi Penyelarasan UI/UX & Layout

**Acuan Desain:** [DESAIN-PENYELARASAN-UI-UX-DAN-LAYOUT.md](./DESAIN-PENYELARASAN-UI-UX-DAN-LAYOUT.md)  
**Aturan Wajib:**
- Jalankan test dengan PHP Herd: `C:\Users\USER\.config\herd\bin\php84\php.exe artisan test --exclude-group=slow`
- Wajib `phpunit` hijau sebelum setiap commit.
- Hormati pembagian area di `AGENTS.md` saat mengedit file bersama (`routes/web.php`, `sidebar.blade.php`, `MenuAuditTest.php`, `layouts/app.blade.php`).

---

## Gelombang A — Standarisasi Pola Halaman & Komponen Dasar

- [ ] **A.1 Audit & dokumentasi komponen standar**
  - Petakan kelas utilitas di `resources/css/layout.css` dan `resources/css/padanan-bootstrap.css` untuk 4 pola halaman (Dasbor KPI, Tabel CRUD, Form/Pengaturan, Preview/Cetak).
  - Pastikan seluruh view non-PDF memakai token semantik (`var(--bad)`, `.table-wrapper`, `<label for="...">`).
- [ ] **A.2 Audit halaman GET tanpa pintu masuk menu**
  - Tinjau daftar 29 rute di `storage/logs/menu-inventory.md` bagian *Rute halaman GET tanpa pintu masuk menu* — pisahkan mana yang sah (AJAX/ekspor/cetak/API) dan mana yang seharusnya punya tautan dari halaman induk.
- [ ] **Verifikasi Gelombang A:**
  - `KualitasAntarmukaBladeTest` dan `MenuAuditTest` hijau.

---

## Gelombang B — Penyelarasan Peran Harian (*Mobile-First*)

- [ ] **B.1 Peran `siswa` (14 entri) & `ortu` (10 entri)**
  - Audit tampilan mobile (`< 768px`) pada halaman nilai, presensi/QR, dan ringkasan rapor; ubah tabel lebar menjadi kartu responsif bila perlu tanpa mengganggu `cbt-exam.css`.
  - Pastikan target sentuh tombol/aksi utama >= `44px`.
- [ ] **B.2 Peran `guru` (53 entri) & `pegawai` (3 entri)**
  - Rapikan urutan & pengelompokan menu sidebar `guru` sesuai alur kerja (*Mengajar* → *Input Nilai* → *Wali Kelas* → *CBT* → *Presensi*).
  - Audit halaman input nilai, capaian pembelajaran, dan absensi kelas untuk kenyamanan desktop & HP.
- [ ] **Verifikasi Gelombang B:**
  - `AllRolesPagesAndFormsAuditTest`, `KualitasAntarmukaBladeTest`, dan Playwright smoke test (`playwright.smoke.config.js`) pada viewport desktop & mobile.

---

## Gelombang C — Konsolidasi Admin (78 entri), `kepsek` (14), & `super_admin` (9)

- [ ] **C.1 Konsolidasi halaman pengaturan `admin` yang satu konteks**
  - Kelompokkan pengaturan cetak rapor (`Tanggal Rapor`, `Logo dan TTD`, `Pengaturan Cetak Rapor`) dan rangkaian pengaturan transkrip (`Setting Transkrip`, `Nomor Ijazah`, `Mapping Mapel Ijazah`) menggunakan sub-tab internal.
  - Pertahankan rute lama sebagai *redirect*/alias sementara agar bookmark dan test tidak putus.
- [ ] **C.2 Audit konsistensi `kepsek` & `super_admin`**
  - Pastikan halaman pemantauan menggunakan Pola Dasbor KPI + `.table-wrapper` dan tombol ekspor yang konsisten.
- [ ] **Verifikasi Gelombang C & Final:**
  - `MenuAuditTest`, `MenuInventoryTest`, `DapodikResetTest`, `KualitasAntarmukaBladeTest`, serta full suite `php84 artisan test --exclude-group=slow`.
