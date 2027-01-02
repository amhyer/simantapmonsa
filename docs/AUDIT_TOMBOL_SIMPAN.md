# Audit Tombol Simpan — Semua Peran

Tanggal: 2 Januari 2027
Cakupan: Super Admin, Admin, Pengawas, Kepala Sekolah, Guru, Siswa, Orang Tua
(plus area bersama: auth, account/profil, CBT/TKA/Tryout, landing, layouts, presensi)

## Kesimpulan

**Semua tombol simpan terhubung dan berfungsi.** Tidak ditemukan tombol mati,
rute hilang, method mismatch, CSRF hilang, parameter rute kurang, handler
controller hilang, atau handler JS yang tidak terdefinisi. Tidak diperlukan
perbaikan kode.

## Metode

Audit statis menyeluruh (lingkungan sandbox tidak memiliki PHP runtime):

1. Parse seluruh definisi rute di `routes/web.php`, `routes/web/*.php`,
   `routes/roles_and_assessments.php`, `routes/api.php` — termasuk grup
   `prefix`/`name` bertingkat dan `Route::resource` (dengan `->only()`/`->except()`)
   → **772 rute bernama, semua handler controller+method-nya ada**.
2. Parse semua `<form>` di 420 view Blade → cocokan nama rute, method efektif
   (termasuk spoofing `@method`), `@csrf`, dan jumlah parameter `route()`.
3. Parse panggilan AJAX mutasi (`fetch`, `$.ajax`, `axios`) → endpoint, method, CSRF.
4. Parse tombol `onclick` → pastikan fungsi JS terdefinisi (termasuk pola
   `window.<nama> = function` dan `resources/js/app.js`).
5. Setiap temuan awal ditelusuri manual ke view/controller/rute terkait
   sebelum disimpulkan.

## Angka

| Objek audit | Jumlah | Masalah |
|---|---:|---:|
| Form `<form>` di view | 420 | 0 |
| Form mutasi (POST/PUT/PATCH/DELETE) | 344 | 0 |
| Form spoofing `@method` | 99 | 0 (semua memakai `method="POST"`) |
| Panggilan AJAX mutasi | 31 | 0 |
| Tombol `onclick` | 268 | 0 fungsi tak terdefinisi |
| Referensi `route()` unik di view | 629 | 0 hilang |
| Rute bernama terdaftar | 772 | 0 handler rusak |

## Hasil per peran

| Peran | Form mutasi | Status |
|---|---:|---|
| Super Admin | 40 | ✅ Approve/toggle/extend tenant, features (PUT), billing & verifikasi, settings (PUT), notifikasi & balas tiket, referensi (hari libur, tanggal rapor, mapel, framework TKA), reset password/MFA pengguna, impersonate — semua valid |
| Admin | 142 | ✅ Termasuk pola action-diisi-JS: edit kokurikuler (kegiatan/kelompok/tema), edit data siswa, bobot nilai — URL + method cocok rute; sinkron Dapodik via AJAX; generator massal pengguna; backup/restore; sekolah/lookup API |
| Pengawas | 6 | ✅ Ganti sekolah aktif, tanda tangan elektronik, verifikasi supervisi, visitasi (simpan & hapus) |
| Kepala Sekolah | 3 (+4 filter GET) | ✅ Keputusan supervisi Pembelajaran Mendalam, TTD sekolah |
| Guru | 92 | ✅ Kelas digital (modul, pertemuan, tugas, penilaian pengumpulan), kehadiran per jadwal, nilai e-Rapor (autosave + import AJAX), catatan & dimensi (AJAX), input nilai (AJAX), materi & siswa (AJAX DELETE), perangkat ajar, PM (CP/TP/kokurikuler — edit via `d.url`), monitoring CBT |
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
- **41 form tanpa atribut `action`** adalah form filter GET (kirim ke URL yang
  sama) atau form edit yang action-nya ditetapkan JS sebelum submit
  (`formEditKegiatan`, `formEditCp`, `bobotForm`, `form_edit_siswa`, dst.) —
  URL & method hasilannya cocok dengan rute tujuan.
- **Form login** mengirim POST ke `route('login')` padahal rute POST `/login`
  tidak bernama; tetap berfungsi karena URL-nya identik dengan rute GET `login`.

## Catatan minor (opsional, bukan kerusakan)

- Beri nama pada rute `POST /login` agar tidak bergantung pada kesamaan URL
  dengan rute GET `login`. Kosmetik, tidak mendesak.

## Keterbatasan & rekomendasi

Audit ini bersifat statis: yang diverifikasi adalah kelengkapan "kabelnya" —
rute, method, CSRF, kelengkapan parameter, eksistensi handler controller dan
JS. Yang belum terverifikasi runtime: aturan validasi di controller terhadap
nama field form, error basis data, dan perilaku JS saat aplikasi berjalan.

Rekomendasi konfirmasi akhir:

1. Jalankan rangkaian test Feature yang sudah ada di repo
   (`php artisan test`) di lingkungan ber-PHP — banyak endpoint simpan sudah
   tercakup test.
2. Smoke test manual: klik simpan satu per peran (terutama autosave ujian
   siswa dan sinkron Dapodik).
