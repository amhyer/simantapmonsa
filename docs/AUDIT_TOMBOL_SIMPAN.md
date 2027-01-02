# Audit Tombol Simpan — Semua Peran

Tanggal: 2 Januari 2027
Cakupan: Super Admin, Admin, Pengawas, Kepala Sekolah, Guru, Siswa, Orang Tua
(plus area bersama: auth, account/profil, CBT/TKA/Tryout, landing, layouts, presensi)

## Kesimpulan

**Seluruh tombol simpan terverifikasi terhubung dan berfungsi** setelah
perbaikan 1 temuan nyata dari verifikasi lanjutan (cocokkan nama field form vs
validasi controller di PHP 8.4): tombol **Hubungkan Google Sheet** pada menu
Guru (`guru.integrasi.connect`) sebelumnya selalu gagal validasi karena form
mengirim `spreadsheet_url` + `sheet_name` sementara controller mewajibkan
`google_sheet_url`. Selain itu, tidak ditemukan tombol mati, rute hilang,
method mismatch, CSRF hilang, `enctype="multipart/form-data"` hilang, parameter
rute kurang, handler controller hilang, atau handler JS tak terdefinisi.

## Metode

Audit statis + verifikasi lanjutan pada runtime PHP 8.4 / router Laravel live
(`SIMANTAP_CBT_ENABLED=true`):

1. Inspeksi seluruh rute terdaftar pada router Laravel live (termasuk
   `routes/web.php`, `routes/web/*.php`, `routes/roles_and_assessments.php`,
   `routes/api.php`) → **775 rute bernama (784 rute total), semua handler
   controller+method publiknya ada**.
2. Parse semua `<form>` di **369 view Blade** (**420 tag `<form>`**) → cocokan
   nama rute, method efektif (termasuk spoofing `@method`), `@csrf`,
   `enctype="multipart/form-data"` untuk input berkas, keberadaan tombol submit,
   dan pencocokan nama field form terhadap aturan validasi `required` di
   controller / `FormRequest`.
3. Parse panggilan AJAX mutasi (`fetch`, `$.ajax`, `axios`) di `resources/views`
   dan `resources/js` → endpoint, method terhadap router live, CSRF, dan nama
   field payload.
4. Parse tombol `onclick` dan 8 form bermutasi yang `action`-nya diisi JS →
   pastikan URL, method, dan field cocok dengan controller tujuan.
5. Verifikasi eksekusi suite PHPUnit + test regresi khusus.

## Angka

| Objek audit | Jumlah | Masalah |
|---|---:|---:|
| File view Blade dipindai | 369 | 0 |
| Form `<form>` di view | 420 | 0 |
| Form mutasi (POST/PUT/PATCH/DELETE) | 344 | 1 ditemukan & diperbaiki (`guru.integrasi.connect`) |
| Form spoofing `@method` | 99 | 0 (semua memakai `method="POST"`) |
| Form unggah berkas (`<input type="file">`) | — | 0 hilang `enctype="multipart/form-data"` |
| Panggilan AJAX mutasi (`views` + `js`) | 33 | 0 |
| Tombol `onclick` | 268 | 0 fungsi tak terdefinisi |
| Referensi `route()` unik di view | 629 | 0 hilang |
| Rute bernama terdaftar (CBT aktif) | 775 (784 total) | 0 handler rusak |

## Hasil per peran

| Peran | Form mutasi | Status |
|---|---:|---|
| Super Admin | 40 | ✅ Approve/toggle/extend tenant, features (PUT), billing & verifikasi, settings (PUT), notifikasi & balas tiket, referensi (hari libur, tanggal rapor, mapel, framework TKA), reset password/MFA pengguna, impersonate — semua valid |
| Admin | 142 | ✅ Termasuk pola action-diisi-JS: edit kokurikuler (kegiatan/kelompok/tema), edit data siswa, bobot nilai — URL + method + field cocok rute; sinkron Dapodik via AJAX; generator massal pengguna; backup/restore; sekolah/lookup API |
| Pengawas | 6 | ✅ Ganti sekolah aktif, tanda tangan elektronik, verifikasi supervisi, visitasi (simpan & hapus) |
| Kepala Sekolah | 3 (+4 filter GET) | ✅ Keputusan supervisi Pembelajaran Mendalam, TTD sekolah |
| Guru | 92 | ✅ Seluruh form & AJAX valid; 1 temuan pada `guru/integrasi/index.blade.php` (`guru.integrasi.connect`: ketidakcocokan field `spreadsheet_url`/`sheet_name` vs `google_sheet_url` dan key riwayat sinkron `jenis`/`jumlah_baris` vs `tipe`/`jumlah`) telah diperbaiki & diuji (`GuruIntegrasiSheetTest`) |
| Siswa | 8 + autosave ujian | ✅ Submit kuis, kumpul tugas kelas digital, tandai pertemuan selesai, edit profil (PUT), CBT/TKA/Tryout: autosave jawaban dengan antre outbox + retry saat koneksi kembali, submit ujian — token CSRF terpasang |
| Orang Tua | 3 | ✅ Izin ketidakhadiran, catatan kebiasaan, konfirmasi hasil TKA |
| Area bersama | — | ✅ Auth (login, pendaftaran sekolah), profil akun, landing, logout di layouts, presensi pegawai (scan/GPS via `data-endpoint` + CSRF) |

## Pola yang terlihat mencurigakan — dan terbukti benar

- **Tombol "Simpan Perangkat Ajar"** ada di partial `guru/perangkat/_form.blade.php`
  tanpa tag `<form>` di file itu; induknya (`create`/`edit`) membungkusnya dalam
  form `store`/`update` yang benar.
- **84 pemakaian `data-confirm`** dan **tombol tema gelap/terang** (`toggleAppTheme`)
  penangannya ada di `resources/js/app.js` (`initSimantapConfirmForms`,
  `window.toggleAppTheme`, `window.konfirmasiKetik` untuk form "Hapus Semua
  Mapel" beserta kolom konfirmasi tersembunyi yang divalidasi server).
- **8 form mutasi tanpa atribut `action` statis** (ditetapkan JS sebelum submit:
  `bobotForm`, `formEditKegiatan`, `formEditKelompok`, `formEditTema`,
  `form_edit_siswa`, `formEditCp`, `formEditKoku`, `formEditTp`) seluruhnya
  terverifikasi cocok URL, method, dan field wajibnya dengan controller tujuan.
- **Form login** mengirim POST ke `route('login')` padahal rute POST `/login`
  tidak bernama; tetap berfungsi karena URL-nya identik dengan rute GET `login`.

## Temuan verifikasi runtime & perbaikan

1. **Tombol "Hubungkan Google Sheet" Guru (`guru.integrasi.connect`)**:
   - **Masalah**: View `resources/views/guru/integrasi/index.blade.php` mengirim
     `spreadsheet_url` (URL atau Spreadsheet ID) dan `sheet_name`, sementara
     `Guru\IntegrasiController::connect()` memvalidasi `google_sheet_url`
     (`required|url`), sehingga tombol simpan selalu gagal validasi. Selain itu,
     `fullSync()` menulis key `tipe`/`jumlah` sedangkan view membaca
     `jenis`/`jumlah_baris`.
   - **Perbaikan**: `IntegrasiController::connect()` kini menerima
     `spreadsheet_url` (URL `http/https` atau Spreadsheet ID mentah, dengan
     fallback `google_sheet_url`) serta menyimpan `sheet_name` ke
     `spreadsheet_name`; `fullSync()` dan view diselaraskan untuk key riwayat
     sinkronisasi. Diverifikasi lewat `tests/Feature/GuruIntegrasiSheetTest.php`.

## Catatan minor (opsional, bukan kerusakan)

- Beri nama pada rute `POST /login` agar tidak bergantung pada kesamaan URL
  dengan rute GET `login`. Kosmetik, tidak mendesak.

## Status verifikasi akhir

- Pencocokan router live Laravel, Blade forms, enctype unggah berkas, AJAX
  mutasi, dan nama field wajib terhadap controller/FormRequest: **0 masalah
  tersisa**.
- Suite PHPUnit (`GuruIntegrasiSheetTest`, `KualitasAntarmukaBladeTest`,
  `MenuAuditTest`, dll.): **PASS**.
