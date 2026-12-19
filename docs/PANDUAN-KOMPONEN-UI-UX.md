# Panduan Komponen & Kelas CSS Standar — SIMANTAP MONSA

Acuan pemetaan kelas utilitas dari [layout.css](../resources/css/layout.css) dan [padanan-bootstrap.css](../resources/css/padanan-bootstrap.css) untuk 4 pola halaman standar.

---

## 1. Pola Halaman & Kelas Standar

| Pola Halaman | Struktur & Kelas Utama | Catatan Responsif & Guardrail |
|---|---|---|
| **1. Dasbor KPI & Status** | `.page-title`, `.grid.grid-4` / `.grid.grid-3` / `.grid.grid-2`, `.stat-card` (`.primary`, `.gold`, `.ok`, `.warn`, `.bad`, `.violet`), `.stat`, `.chart-container` (`.small`, `.large`), `.bar > .fill` | `.grid-4` otomatis turun ke 3 → 2 → 1 kolom di layar kecil. Hindari menaruh tabel panjang di dasbor. |
| **2. Tabel CRUD & Manajemen Data** | `.filter-bar` + `.filter-group`, `.card > .card-header` + `.card-body.tight`, `.table-wrapper > table`, `.tag` / `.badge`, `.empty-state` | Wajib membungkus `<table>` dengan `.table-wrapper`. Tombol hapus wajib memakai `.btn-danger` / `.btn-bad` / `var(--bad)`. |
| **3. Form, Pengaturan & Input** | `.card > .card-body`, `.form-label` (wajib `for="..."`), `.form-control` / `.form-select` / `.form-control-sm`, `.is-invalid`, `.field-error`, `.note` / `.alert` | Setiap `<label>` wajib memiliki `for` yang cocok dengan `id` field atau membungkus kontrol secara langsung. |
| **4. Preview & Cetak / PDF** | Kontrol filter web memakai pola Form/Kartu di atas; template cetak (`-pdf.blade.php` / `pdf/`) memakai CSS inline/hex eksplisit | **Jangan** memakai `var(--...)` di template DomPDF karena tidak didukung. |

---

## 2. Token Warna & Varian Tombol/Status

- **Tombol:** `.btn`, `.btn-primary`, `.btn-secondary`, `.btn-ghost`, `.btn-danger` / `.btn-bad`, `.btn-warn`, `.btn-success`, `.btn-outline-*`, ukuran `.btn-sm`, `.btn-xs`, `.btn-block`.
- **Status / Tag / Alert:** `.tag-ok`, `.tag-warn`, `.tag-bad`, `.tag-info`, `.tag-gold`, `.tag-violet`; `.alert-success`, `.alert-info`, `.alert-warning`, `.alert-danger`; `.note-ok`, `.note-warn`, `.note-bad`, `.note-gold`.
- **Aturan Keras (`KualitasAntarmukaBladeTest`):**
  - Dilarang memakai warna merah hardcoded (`#DC2626`, `#EF4444`, `#B42318`, dll.) di view Blade non-PDF — gunakan `var(--bad)` atau kelas `.btn-danger` / `.tag-bad`.

---

## 3. Hasil Audit 29 Rute GET Tanpa Pintu Masuk Menu (`menu-inventory.md`)

Seluruh 29 rute dari hasil audit `MenuInventoryTest` terverifikasi **sah** (tidak ada halaman yatim yang perlu ditautkan ulang):

- **API / JSON / AJAX / Docs (11 rute):** `/admin/cbt/banks/api/statistics`, `/admin/dapodik/api/config`, `/admin/dapodik/api/semesters`, `/admin/dapodik/push/status`, `/admin/peta-kelas/kelas-options`, `/admin/presensi/mesin/tarik-semua`, `/api/tka-statistik`, `/docs/api`, `/docs/api.json`, `/guru/input-nilai/data`, `/guru/siswa/pungut/kelas`.
- **Ekspor / Cetak PDF / CSV (9 rute):** `/admin/pembelajaran-mendalam/alokasi/cetak-pdf`, `/admin/tka-kesiapan/ekspor`, `/admin/tka/daya-serap/ekspor`, `/admin/tka/laporan-kelas/export-csv`, `/guru/tka-kesiapan/ekspor`, `/guru/tka/daya-serap/ekspor`, `/kepsek/tka-daya-serap/ekspor`, `/kepsek/tka-kesiapan/ekspor`, `/kepsek/tka-laporan/export-csv`.
- **Alias Kompatibilitas e-Rapor SD (5 rute):** `/admin/data_guru`, `/admin/data_pengguna`, `/admin/data_siswa`, `/admin/edit_guru`, `/admin/foto_siswa`.
- **Khusus / Auth / Sidebar Peran Lain (4 rute):** `/demo` (publik), `/mfa/challenge` (2FA login), `/superadmin/referensi/mapel` (redirect ke index), `/pengawas/tanda-tangan` (sudah tertaut di `pengawas/partials/sidebar.blade.php`).
