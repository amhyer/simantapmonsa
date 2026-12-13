# Inventaris e-Rapor SD 2025.1 & Analisis Gap terhadap SIMANTAP

> Dokumen ini memetakan **seluruh fitur e-Rapor SD 2025.1** (aplikasi resmi Direktorat SD,
> Kemendikdasmen) lalu membandingkannya dengan SIMANTAP. Tujuannya menjadi dasar keputusan
> fitur mana yang perlu diadopsi, disesuaikan, atau sengaja tidak diambil.
>
> Status: hasil audit, **belum ada perubahan kode**.
> Sumber: sesi login `administrator` di `http://localhost:8535`, `spark routes`,
> nama view/controller, dan Panduan Aplikasi e-Rapor SD 2025.1 (228 halaman).

---

## 1. Metode & Keterbatasan

| Aspek | Keterangan |
|---|---|
| Sumber kode | PHP e-Rapor ter-encode **ionCube**, sehingga controller/model tidak bisa dibaca langsung. |
| Verifikasi | DOM halaman setelah login, daftar route (`spark routes`), nama view, dan teks panduan resmi. |
| Route | 111 GET + ±150 POST, tersimpan di `%TEMP%\opencode\erapor\routes.txt`. |
| Panduan | `%TEMP%\opencode\erapor\panduan.txt` (228 halaman, hasil ekstraksi PDF resmi). |
| Keterbatasan | Halaman guru/wali kelas/siswa tidak bisa dibuka live karena hanya tersedia akun `administrator`; detailnya disusun dari route + panduan + nama view. |
| Database | PostgreSQL e-Rapor berjalan di port `55577`, kredensial di dalam `Config/Database.php` yang ter-encode; skema tidak dibaca. |

---

## 2. Profil Aplikasi e-Rapor SD 2025.1

- **Stack**: CodeIgniter 4.6, PHP 8.2 + ionCube Loader, PostgreSQL, Bootstrap + jQuery + DataTables.
- **Versi**: 2025.1 (rilis untuk Kurikulum Merdeka, rapor P5 & kokurikuler).
- **Data contoh pada instalasi uji**: 417 pengguna, 24 guru & kepala sekolah, 370 siswa, 13 rombel, 125 pembelajaran, semester 2026/2027 Ganjil.
- **Peran**: Admin, Guru, Siswa. Guru dapat merangkap: guru mapel, wali kelas, koordinator P5, koordinator/pembina kokurikuler, pembina ekstrakurikuler.
- **Pola khas**: semua data referensi ditarik dari Dapodik; aplikasi hanya menambah **data pelengkap rapor**.
- **Kunci periode**: admin dapat **menutup input nilai** satu sekolah sekaligus.
- **Tema tampilan**: Terang / Gelap / Semi / Default / Minim + warna header & menu (disimpan per pengguna).

---

## 3. Inventaris Menu per Peran

### 3.1 Admin

| No | Menu | Route utama | Isi / fungsi |
|---|---|---|---|
| 1 | Dashboard | `/dashboard/admin` | Ringkasan jumlah pengguna/guru/siswa/rombel/pembelajaran, checklist kesiapan rapor 21 butir, tombol **Tutup/Buka Input Nilai**. |
| 2 | Profile | `/profile_admin` | Ubah data akun & password. |
| 3 | Web Service Dapodik | `/koneksi` | URL web service, token, tes koneksi. |
| 4 | Ambil Data Dapodik | `/ambildapo`, `/ambil_dapo2` | Tarik referensi (sekolah, guru, siswa, rombel, mapel, pembelajaran, ekskul). |
| 5 | Data Pengguna | `/data_pengguna` | Tambah pengguna, **Generate Semua Pengguna**, reset password, nonaktifkan, hapus; kolom online & terakhir login. |
| 6 | Data Sekolah | `/data_sekolah` | Identitas sekolah (read-only dari Dapodik) + **Edit Kepala Sekolah**. |
| 7 | Data Guru | `/data_guru`, `/edit_guru` | 24 PTK, detail, **Edit Gelar Guru**. |
| 8 | Data Siswa | `/data_siswa` | 370 siswa, detail & edit data pelengkap. |
| 9 | Data Kelas | `/data_kelas`, `/data_edit_walas` | 13 rombel, anggota, wali kelas. |
| 10 | Data Mata Pelajaran | `/data_mapel`, `/edit_mapel`, `/gabung_mapel` | Mapel Dapodik + mapel lokal + **gabung mapel**. |
| 11 | Data Pembelajaran | `/data_pembelajaran` | 125 pembelajaran; dukungan **sub-pembelajaran / mapel gabungan**. |
| 12 | Data Ekstrakurikuler | `/data_ekskul` | Daftar ekskul + pembina. |
| 13 | Data Kelompok Mapel | `/data_kelompok` | Kelompok A–F, aktif/nonaktif. |
| 14 | Mapping Rapor | `/map_mapel` | Mapel mana yang tampil di rapor & kelompoknya. |
| 15 | Data Logo dan TTD | `/data_logottd` | Logo pemda, logo sekolah, TTD kepala sekolah, **TTD tiap wali kelas**. |
| 16 | Tanggal Rapor | `/tanggal_rapor` | Tanggal & tempat rapor per semester. |
| 17 | Foto Siswa | `/foto_siswa` | Upload foto + **Reset dan Upload Masal Foto Siswa**. |
| 18 | Import Nomor Ijazah | `/importdata_nomorijazah` | Impor nomor ijazah massal. |
| 19 | Data Kokurikuler → Daftar Tema | `/tema_kokurikuler`, `/ubahtema_kokurikuler` | Tema kegiatan kokurikuler. |
| 20 | Data Kokurikuler → Kegiatan | `/data_kokurikuler` | Kegiatan per tema + **profil lulusan/dimensi** yang dikembangkan. |
| 21 | Data Kokurikuler → Kelompok | `/kelompok_kukurikuler` | Kelompok + anggota + koordinator. |
| 22 | Referensi P5 → Target Capaian | `/target_capaian` | Dimensi, elemen, sub-elemen, **target capaian akhir fase** (SK BSKAP 009/H/KR/2022). |
| 23 | Referensi P5 → Data Projek | `/data_projek` | Nomor, nama, deskripsi projek; **Cek Capaian Profil** (dimensi/elemen/subelemen projek). |
| 24 | Referensi P5 → Kelompok Projek | `/kelompok_siswa` | Kelompok projek per tingkat/fase + **koordinator projek**. |
| 25 | Status Penilaian | `/status_penilaian`, `/ketuntasan_rapor`, `/riwayat_nilaisiswa` | Status pengisian per guru/kelas, ketuntasan, riwayat nilai siswa. |
| 26 | Data TP Lengkap | `/data_tp_lengkap` | Rekap seluruh tujuan pembelajaran. |
| 27 | Data CP Lengkap | `/data_cp_lengkap` | Rekap seluruh capaian pembelajaran. |
| 28 | Statistik Nilai | `/statistik_nilai`, `/statistik_p3` | Sebaran nilai & statistik Profil Pelajar Pancasila per kelas. |
| 29 | Perkembangan Nilai | `/perkembangan_nilai` | Tren nilai antar semester + grafik. |
| 30 | Cetak Nilai → Leger | `/leger_kelas` | Leger seluruh mapel per kelas. |
| 31 | Cetak Nilai → Pelengkap | `/plk_rapor` | Kehadiran, catatan, data fisik. |
| 32 | Cetak Nilai → Nilai Rapor | `/nilai_rapor` | Rapor per siswa / per kelas. |
| 33 | Cetak Nilai → Rapor Projek P5 | `/nilai_rapor_projek` | Rapor projek P5 per kelas. |
| 34 | Cetak Transkrip Ijazah | `/transkrip_nilai`, `/cetak_transkrip_nilijazah`, `/cetak_skilpass` | Transkrip & SKL pass. |
| 35 | Buku Induk | `/buku_induk` | Buku induk per kelas + pengaturan kertas (A4/F4), margin, TTD. |
| 36 | Kirim Nilai ke Dapodik | `/kirim_datadapo` | Push nilai rapor ke Dapodik. |
| 37 | Backup & Restore | `/backup_restore`, `/hapus_database` | Backup/restore database & hapus data. |
| 38 | Update Aplikasi | `/admin/update` | Self-update aplikasi dari server pusat. |

### 3.2 Guru (mapel)

| No | Menu | Route | Isi |
|---|---|---|---|
| 1 | Dashboard Guru | `/dashboard/guru` | Ringkasan kelas & status input. |
| 2 | Tujuan Pembelajaran | `/tujuan_pembelajaran` | TP per mapel/kelas/fase; dipakai saat input nilai. |
| 3 | Input Nilai Rapor | `/input_nil_rapor` | Nilai formatif/sumatif → nilai akhir + deskripsi. |
| 4 | Import Nilai Rapor | `/import_nil_rapor` | Impor Excel + template. |
| 5 | Input DPL | `/input_dpl`, `/import_dpl` | Dimensi Profil Lulusan per siswa. |
| 6 | Input Nilai P3 | `/input_gurup3`, `/import_gurup3` | Sikap spiritual/sosial (P3). |
| 7 | Input Nilai Ekstrakurikuler | `/input_nilai_ekskul` | Nilai ekskul untuk siswa yang dibina. |
| 8 | Status Nilai | `/status_nilaiguru` | Status terisi/belum per kelas. |
| 9 | Perkembangan Nilai | `/guruperkembangan_nilai`, `/guru_grafriwayatnilai` | Tren & grafik. |
| 10 | Nilai P5 | `/input_nilai_p5`, `/import_nilaip5`, `/proses_catatanp5`, `/cek_nilai_p5` | Capaian projek per sub-elemen (koordinator projek). |
| 11 | Nilai Kokurikuler | `/input_nilkokurikuler`, `/import_nilkokurikuler` | Nilai kegiatan kokurikuler. |
| 12 | Deskripsi Kokurikuler | `/input_deskripsikokurikuler` | Deskripsi capaian kokurikuler. |
| 13 | Nilai Rapor Terkirim | `/nilai_raporterkirim`, `/deskripsi_raporterkirim` | Rekap nilai/deskripsi yang sudah dikirim ke wali kelas. |
| 14 | Nilai PTS | `/input_nilai_pts`, `/import_nilai_pts`, `/nilai_ptsterkirim`, `/deskripsi_ptsterkirim` | Khusus jenjang yang memakai PTS. |

### 3.3 Wali Kelas

| No | Menu | Route | Isi |
|---|---|---|---|
| 1 | Data Siswa | `/data_siswa_walas` | Daftar siswa + edit data pelengkap. |
| 2 | Input Absensi | `/input_absensi` | Hadir/sakit/izin/alpa per semester. |
| 3 | Nilai Ekstrakurikuler | `/input_nilai_ekskulwalas` | Nilai ekskul seluruh siswa kelas. |
| 4 | Catatan Wali | `/input_catatan_wali` | Catatan rapor per siswa. |
| 5 | Kenaikan Kelas | `/input_kenaikan` | Naik / tinggal kelas. |
| 6 | Kelulusan | `/input_kelulusan` | Status lulus (route ada, **halaman 404 di build 2025.1 ini**). |
| 7 | Deskripsi P3 | `/input_deskripsip3`, `/input_deskripsisikap` | Deskripsi sikap spiritual & sosial. |
| 8 | Leger Kelas | `/leger_kelas` | Leger kelas. |
| 9 | Pelengkap Rapor | `/plk_rapor` | Kehadiran & catatan. |
| 10 | Nilai Rapor | `/nilai_rapor` | Rapor seluruh siswa kelas. |
| 11 | Rapor Projek P5 | `/nilai_rapor_projek` | Rapor projek P5 kelas. |
| 12 | Buku Induk | `/buku_induk` | Buku induk kelas. |
| 13 | Transkrip Ijazah | `/input_nilaiijazah`, `/import_nilaiijazah`, `/cetak_transkrip_nilijazah` | Input/import/cetak transkrip. |
| 14 | Statistik P3 | `/statistik_p3` | Statistik Profil Pelajar Pancasila kelas. |

### 3.4 Siswa

| No | Menu | Route | Isi |
|---|---|---|---|
| 1 | Dashboard | `/dashboard/siswa` | Ringkasan rapor & nilai. |
| 2 | Rapor | `/file_rapor_siswa` | Unduh file rapor PDF. |
| 3 | Perkembangan Nilai | `/perkembangan_nilai` | Riwayat nilai antar semester. |
| 4 | Perkembangan Deskripsi | `/perkembangan_deskripsi` | Riwayat deskripsi capaian. |

---

## 4. Detail Fitur Tersembunyi / Khusus

Beberapa fitur tidak tampil di sidebar admin tetapi route-nya aktif dan penting untuk parity:

1. **Setting Tampilan Transkrip Ijazah** (`/setting_transkrip`)
   - Pilihan nama siswa: KAPITAL SEMUA / Kapital Depan / Sesuai tulisan asli.
   - Jumlah desimal nilai (bulat / 1 / 2 desimal), baris rata-rata, desimal rata-rata, TTD kepala sekolah.
2. **Mapping Mapel Ijazah** (`/map_mapel_ijazah`) — mapel mana yang masuk transkrip ijazah.
3. **Input & Import Nilai Ijazah** (`/input_nilaiijazah`, `/import_nilaiijazah`).
4. **Cetak Transkrip & Generate per Siswa** (`/cetak_transkrip_nilijazah`) + tombol tampil/sembunyikan file transkrip.
5. **SKL / Cetak SKL Pass** (`/cetak_skilpass`) — di build ini halaman kelulusan 404, kemungkinan dinonaktifkan untuk SD.
6. **UKK** (`/cetak_ukk`) — relevan SMK, tidak untuk SD.
7. **PTS / Sumatif** (`input_nilai_pts`, `leger_pts`, `nilai_rapor_pts`, `lapnilai_sumatif`) — hanya untuk jenjang yang memakai PTS.
8. **Theme switcher** (`/pilihtema`, `/pilihwarnaheader`, `/pilihwarnaside`) — tema per pengguna.
9. **Self-update** (`/admin/update`, `start`, `progress`, `check`).
10. **Cek target capaian DPL kokurikuler** (`/cek_targetdpl`, `/list_targetcapaiandpl`) — menghubungkan kegiatan kokurikuler dengan dimensi profil lulusan.

---

## 5. Matriks Gap: e-Rapor vs SIMANTAP

Legenda status: **Ada** = setara/lebih; **Sebagian** = ada fondasi, fitur belum lengkap;
**Belum** = tidak ada; **N/A** = tidak relevan untuk SIMANTAP.

### 5.1 Administrasi & Data Referensi

| No | Fitur e-Rapor | SIMANTAP | Status | Catatan |
|---|---|---|---|---|
| 1 | Dashboard checklist kesiapan 21 butir | `RaporChecklistService` + partial `checklist-rapor` | Ada | Checklist eksplisit 21 butir di dasbor admin single & multi-tenant. |
| 2 | Profil pengguna | `admin.profile` | Ada | — |
| 3 | Ganti tema (Terang/Gelap/Semi/Minim, warna header/menu) | Preferensi `users.tema/warna_header/warna_menu` + `layouts/app` | Ada | Switcher di dropdown profil; warna header/menu opsional. |
| 4 | Data pengguna + generate massal + reset + nonaktif | `UserController` + `akunMassal` + `MassPasswordResetService` | Ada | Perlu cek indikator online/terakhir login (kolom `terakhir_masuk` sudah ada). |
| 5 | Backup & restore + hapus database | `EraporXspBackupService`, menu backup | Ada | — |
| 6 | Self-update aplikasi | Deploy manual | N/A | SIMANTAP dikelola sebagai aplikasi web sendiri. |
| 7 | Multi-sekolah / tenant | `TenantMode`, tenant switcher | Lebih | e-Rapor single-school. |
| 8 | Peran kepsek, tendik, pengawas, ortu | Ada | Lebih | e-Rapor hanya admin/guru/siswa. |

### 5.2 Dapodik

| No | Fitur e-Rapor | SIMANTAP | Status |
|---|---|---|---|
| 9 | Koneksi web service + token + tes | `admin.dapodik.*` | Ada |
| 10 | Ambil data referensi | `DapodikImportService` | Ada |
| 11 | Kirim nilai ke Dapodik | `admin.dapodik.push.index` | Ada |
| 12 | Import nomor ijazah massal | `transkrip.nomor.import` | Ada |

### 5.3 Data Referensi Akademik

| No | Fitur e-Rapor | SIMANTAP | Status | Catatan |
|---|---|---|---|---|
| 13 | Data sekolah + edit kepala sekolah | `admin.sekolah.*` | Ada | — |
| 14 | Data guru + edit gelar | Data guru + edit | Ada | Pastikan field gelar depan/belakang tersedia. |
| 15 | Data siswa + edit pelengkap | Data siswa + edit | Ada | — |
| 16 | Data kelas + anggota + wali kelas | Rombel + anggota | Ada | — |
| 17 | Data mapel + mapel lokal + gabung mapel | Mapel + `updateMapelMeta` | Sebagian | **Gabung mapel / sub-pembelajaran** belum. |
| 18 | Data pembelajaran + sub-pembelajaran | `referensi.pembelajaran` + `jadwal_pelajaran.parent_id` | Ada | Induk wajib satu kelas; sub-pembelajaran tampil dengan badge SUB. |
| 19 | Data ekskul + pembina | `Ekstrakurikuler` | Ada | — |
| 20 | Kelompok mapel A–F | `kelompokMapel` | Sebagian | Perlu pemetaan kelompok A–F eksplisit. |
| 21 | Mapping rapor | `mapping-rapor` | Ada | — |
| 22 | Logo & TTD (pemda, sekolah, kepsek, **per wali kelas**) | `logoTtd` + `users.ttd_wali` | Ada | TTD wali kelas diunggah admin lewat halaman Logo & TTD. |
| 23 | Tanggal rapor | `tanggal-rapor` | Ada | — |
| 24 | Foto siswa + reset/upload massal | `foto-siswa` + `FotoSiswaReferensiService` | Ada | Upload massal via ZIP/banyak file dan reset massal tersedia. |
| 25 | Data TP/CP lengkap (admin) | `admin.pm.cp-lengkap`, `admin.pm.tp-lengkap` | Ada | Rekap baca-saja dari CP/TP milik guru. |

### 5.4 Kokurikuler

| No | Fitur e-Rapor | SIMANTAP | Status | Catatan |
|---|---|---|---|---|
| 26 | Daftar tema kokurikuler | `KokurikulerController::tema` | Ada | — |
| 27 | Kegiatan per tema + **profil lulusan/dimensi** | `kegiatan` + `kegiatan_kokurikuler_dimensi` | Ada | Dimensi/elemen/sub-elemen dipilih saat tambah kegiatan. |
| 28 | Kelompok + anggota + koordinator | `kelompok`, `updateAnggota` | Ada | Koordinator tersimpan sebagai relasi user (`koordinator_id`). |
| 29 | Input nilai kokurikuler (guru/koordinator) | `admin.kokurikuler.nilai` + `nilai_kokurikuler` | Ada | Predikat + deskripsi per siswa/kegiatan/semester. |
| 30 | Import nilai kokurikuler | `admin.kokurikuler.nilai.import/template` | Ada | CSV `nisn,predikat,deskripsi`. |
| 31 | Deskripsi capaian kokurikuler | Kolom `nilai_kokurikuler.deskripsi` | Ada | Tampil di halaman nilai dan siap dipakai cetak. |

### 5.5 Projek P5

| No | Fitur e-Rapor | SIMANTAP | Status | Catatan |
|---|---|---|---|---|
| 32 | Target capaian: dimensi → elemen → sub-elemen → target akhir fase | `admin.rapor.p5.target` + `p5_target_capaian` | Ada | CRUD + filter dimensi/fase. |
| 33 | Data projek (nomor, nama, deskripsi, cek capaian profil) | `admin.rapor.p5.projek` + `p5_projek_capaian` | Ada | Nomor, tema, fase, tanggal, kelas, koordinator, capaian profil. |
| 34 | Kelompok projek + koordinator + anggota | `admin.rapor.p5.kelompok` + `p5_kelompok_anggota` | Ada | Anggota dipilih dari siswa aktif. |
| 35 | Input nilai P5 per sub-elemen (koordinator) | `admin.rapor.p5.projek.show` + `p5_nilai_subelemen` | Ada | Predikat BB/MB/BSH/SB + deskripsi. |
| 36 | Import nilai P5 | `admin.rapor.p5.projek.import/template` | Ada | CSV `nisn,dimensi,elemen,sub_elemen,predikat,deskripsi`. |
| 37 | Catatan proses P5 | Kolom `deskripsi` per sub-elemen | Sebagian | Catatan per sub-elemen tersedia; catatan proses global belum. |
| 38 | Cek nilai P5 / status P5 | `cek-penilaian` | Sebagian | Belum khusus P5. |
| 39 | Cetak rapor projek P5 | `cetak.p5bk.show`, `walas.rapor-p5` | Ada | Format perlu disesuaikan dengan rapor projek e-Rapor. |

### 5.6 Guru Mapel

| No | Fitur e-Rapor | SIMANTAP | Status | Catatan |
|---|---|---|---|---|
| 40 | Tujuan Pembelajaran + sinkron ke nilai | `guru.pm.tp`, `guru.tp`, `tp.sinkron-erapor` | Ada | SIMANTAP lebih kaya (CP/ATP/KKTP/prota/prosem). |
| 41 | Input nilai rapor + auto-save | `nilai-erapor.*` | Ada | — |
| 42 | Import nilai rapor + template | `nilai-erapor.import/template` | Ada | — |
| 43 | Input/import DPL (dimensi profil lulusan) | `guru.dimensi.index`; rapor mengambil `Dimensi::where('siswa_id')` | Sebagian | Belum difilter per semester/mapel; perlu keputusan desain. |
| 44 | Input/import **P3 (sikap spiritual & sosial)** | `admin.rapor.catatan-sikap`, `Guru\WaliKelasParityController`, `sikap_siswa` | Ada | Predikat + deskripsi spiritual/sosial per siswa/semester; tampil di rapor. |
| 45 | Nilai ekstrakurikuler oleh pembina | Baru ada di sisi walas | Sebagian | Perlu akses guru pembina ekskul. |
| 46 | Workflow **nilai tersimpan → terkirim** (rapor & PTS) | `Guru\StatusNilaiController`, `status_nilai`, rekap `admin.penilaian.status-nilai` | Ada | Guru mengirim per mapel/kelas; admin dapat membuka kembali ke draft. |
| 47 | Status penilaian guru | `guru.cek-penilaian`, `admin.penilaian.status` | Ada | — |
| 48 | Perkembangan nilai + grafik | `admin.perkembangan.*` | Ada | — |
| 49 | Nilai PTS + import + rekap terkirim | Sebagian (cetak PTS ada) | Sebagian | Input PTS terpisah belum jelas; SD umumnya tidak wajib. |
| 50 | Nilai kokurikuler + deskripsi | `admin.kokurikuler.nilai` | Ada | Lihat 5.4. |
| 51 | UKK / SMK | Tidak ada | N/A | Tidak relevan SD. |

### 5.7 Wali Kelas

| No | Fitur e-Rapor | SIMANTAP | Status | Catatan |
|---|---|---|---|---|
| 52 | Data siswa kelas | `guru.siswa`, `walas` | Ada | — |
| 53 | Absensi | `guru.kehadiran` | Ada | — |
| 54 | Nilai ekskul kelas | `walas.ekskul` | Ada | — |
| 55 | Catatan wali | `catatan_wali` + `admin.rapor.catatan-sikap` | Ada | Satu catatan wali per siswa/semester/tahun ajaran, tercetak di rapor. |
| 56 | Kenaikan kelas | `admin.rapor.naik-kelas`, `walas.naik-kelas` | Ada | — |
| 57 | Kelulusan / SKL | `admin.rapor.kelulusan`, `admin.rapor.kelulusan.skl`, `skl-kelas` | Ada | Status lulus + nomor/tanggal SKL; cetak per siswa dan massal per kelas. |
| 58 | Deskripsi P3 (sikap) | `sikap_siswa` + rapor | Ada | Lihat #44. |
| 59 | Leger kelas | `walas.leger`, `cetak.leger` | Ada | — |
| 60 | Pelengkap rapor | `cetak.pelengkap` | Ada | — |
| 61 | Nilai rapor + rapor P5 | `walas.leger`, `cetak.nilai`, `rapor-p5` | Ada | — |
| 62 | Buku induk | `admin.cetak.buku-induk` + `buku-induk-kelas` | Ada | Massal per kelas + opsi A4/F4 dan margin. |
| 63 | Transkrip ijazah input/import/cetak | `transkrip.*` | Ada | — |
| 64 | Statistik P3 kelas | `admin.penilaian.sikap` | Ada | Filter kelas/semester/tahun ajaran + rekap predikat spiritual/sosial. |

### 5.8 Siswa

| No | Fitur e-Rapor | SIMANTAP | Status |
|---|---|---|---|
| 65 | Dashboard siswa | `siswa.dashboard` | Ada |
| 66 | Unduh rapor | `siswa.rapor` / generate e-Rapor | Ada |
| 67 | Riwayat perkembangan nilai | Rekap nilai siswa | Sebagian |
| 68 | Riwayat deskripsi capaian | `admin.rapor.riwayat-deskripsi` | Ada | Timeline deskripsi mapel + catatan wali per periode. |

### 5.9 Cetak & Output

| No | Fitur e-Rapor | SIMANTAP | Status | Catatan |
|---|---|---|---|---|
| 69 | Leger | `cetak.leger` | Ada | — |
| 70 | Pelengkap | `cetak.pelengkap` | Ada | — |
| 71 | Nilai rapor per siswa/kelas | `cetak.nilai`, `nilai-kelas-show` | Ada | — |
| 72 | Rapor projek P5 | `cetak.p5bk.show` | Ada | — |
| 73 | Transkrip ijazah | `transkrip.cetak` | Ada | — |
| 74 | Buku induk | `buku-induk-show`, `buku-induk-kelas` | Ada | Lihat #62. |
| 75 | SKL pass | `admin.rapor.kelulusan.skl` | Ada | Lihat #57. |
| 76 | Pengaturan cetak (A4/F4, margin, TTD) | `pengaturan-rapor`, `modifikasi-tampilan` | Ada | — |
| 77 | Statistik nilai & P3 | `penilaian.statistik`, `penilaian.sikap` | Ada | Statistik P3 per predikat spiritual/sosial; dimensi profil tetap di dasbor. |
| 78 | Kirim nilai ke Dapodik | `dapodik.push` | Ada | — |

---

## 6. Ringkasan Gap per Prioritas

### P0 — Wajib untuk kelengkapan rapor (dampak langsung ke cetak)

1. **Catatan wali per siswa per semester** dan pastikan tercetak di rapor.
2. **Deskripsi sikap (P3 spiritual & sosial)** + input/import guru.
3. **Workflow status nilai**: tersimpan → terkirim per guru/mapel, dengan rekap admin.
4. **TTD wali kelas** pada pengaturan Logo & TTD (dipakai di rapor).
5. **Checklist kesiapan rapor 21 butir** di dashboard admin (gabungan status mapping, tanggal, TTD, foto, nilai, kunci input).

### P1 — Parity fitur khas e-Rapor 2025

6. **P5 lengkap**: target capaian (dimensi/elemen/sub-elemen/target fase), data projek + capaian profil, kelompok projek + koordinator, penilaian per sub-elemen, import, cetak rapor projek.
7. **Kokurikuler lengkap**: relasi kegiatan → dimensi profil lulusan, koordinator sebagai user, penilaian + deskripsi + import.
8. **Sub-pembelajaran / mapel gabungan** pada data pembelajaran.
9. **Foto siswa: reset & upload massal**.
10. **Halaman admin Data TP/CP lengkap** untuk verifikasi.
11. **Statistik P3 per dimensi** (admin & walas).

### P2 — Pelengkap / opsional

12. **Kelulusan & SKL** (status lulus + cetak SKL per siswa/kelas).
13. **Buku induk massal per kelas** + opsi kertas/margin.
14. **Theme switcher** (Terang/Gelap/Semi/Minim, warna header/menu).
15. **Rekap riwayat deskripsi** untuk siswa.

### Tidak perlu diadopsi

- **UKK / SMK** — tidak relevan untuk SD.
- **PTS/sumatif terpisah** — opsional; SIMANTAP sudah punya cetak PTS, input terpisah bisa menyusul.
- **Self-update aplikasi** — deployment SIMANTAP dikelola sendiri.
- **Generate semua pengguna** — sudah setara lewat akun massal.
- **Multi-sekolah** — SIMANTAP justru lebih unggul.

---

## 7. Catatan Teknis untuk Implementasi

- **Jangan menambah tabel tanpa tenant_id** pada tabel baru (P5 projek, target capaian, penilaian kokurikuler) agar konsisten dengan modul Tenant.
- **Semester guard**: semua simpan nilai baru wajib memakai middleware `semester.open` seperti route nilai yang sudah ada.
- **Kunci input nilai** (`kunciGlobal`) harus dihormati juga oleh fitur P5/kokurikuler baru.
- **Jangan cache model Eloquent** (korup saat unserialize); cache skalar/array saja.
- **Uji dengan SQLite in-memory**; hindari SQL khusus PostgreSQL (`ilike`, `to_char`) pada query yang terkena test.
- **Tabel di Blade** memakai `.table-wrapper` sesuai `resources/css/layout.css`.
- **File bersama** (`routes/web.php`, `sidebar.blade.php`, `MenuAuditTest.php`, `layouts/app.blade.php`) harus dibaca dulu, diedit seperlunya, dan `phpunit` wajib hijau.
- PHP yang dipakai: `C:\Users\USER\.config\herd\bin\php84\php.exe` (bukan `php` polos).

---

## 8. Rekomendasi Urutan Kerja

| Tahap | Pekerjaan | Perkiraan dampak |
|---|---|---|
| 1 | P0 #1–#5 (catatan wali, P3, status kirim, TTD walas, checklist) | Rapor langsung lengkap & siap cetak |
| 2 | P1 #6–#7 (P5 & kokurikuler penuh) | Parity fitur Kurikulum Merdeka 2025 |
| 3 | P1 #8–#11 (sub-pembelajaran, foto massal, TP/CP admin, statistik P3) | Kelengkapan operasional |
| 4 | P2 #12–#15 | Penyempurnaan |

Setiap tahap sebaiknya ditutup dengan test (`TranskripTest`, `CetakTest`, `MenuAuditTest`) dan commit kecil terpisah.

---

## 9. Status Implementasi Parity (Desember 2026)

Seluruh butir P0, P1, dan P2 pada Bagian 6 sudah diimplementasikan di SIMANTAP:

| Prioritas | Butir | Implementasi utama |
|---|---|---|
| P0 | Catatan wali per semester | Tabel `catatan_wali`, `Admin\RaporParityController`, `Guru\WaliKelasParityController`, tampil di `pdf.blade.php` & `pdf-bulk.blade.php` |
| P0 | Sikap P3 spiritual & sosial | Tabel `sikap_siswa`, form admin/wali kelas, cetak rapor |
| P0 | Status nilai tersimpan → terkirim | Tabel `status_nilai`, `Guru\StatusNilaiController`, rekap & pembukaan kembali oleh admin |
| P0 | TTD wali kelas | Kolom `users.ttd_wali`, unggah di `admin.referensi.logo-ttd`, dipakai cetak rapor |
| P0 | Checklist 21 butir | `RaporChecklistService`, partial `checklist-rapor` di dasbor admin single & multi-tenant |
| P1 | P5 lengkap | Target capaian, projek + capaian profil, kelompok + anggota, nilai sub-elemen, import CSV, cetak P5BK |
| P1 | Kokurikuler lengkap | Dimensi profil lulusan, koordinator user, nilai + deskripsi, import CSV |
| P1 | Sub-pembelajaran | `jadwal_pelajaran.parent_id`, validasi induk satu kelas, badge SUB |
| P1 | Foto massal | `FotoSiswaReferensiService` + form ZIP/banyak file (sudah ada) |
| P1 | Admin TP/CP lengkap | `Admin\PmRekapController` (`cp-lengkap`, `tp-lengkap`) |
| P1 | Statistik P3 | `PenilaianController::sikap` + rekap predikat spiritual/sosial |
| P2 | Kelulusan & SKL | Tabel `kelulusan`, `Admin\KelulusanController`, SKL per siswa & massal per kelas |
| P2 | Buku induk massal | `CetakController::bukuInduk`/`bukuIndukKelas`, opsi A4/F4 & margin |
| P2 | Theme switcher | Preferensi `users.tema/warna_header/warna_menu`, dropdown profil, override CSS di `layouts/app` |
| P2 | Riwayat deskripsi siswa | `RaporParityController::riwayatDeskripsi` + detail timeline per periode |

Catatan: import P5 dan kokurikuler memakai CSV (`nisn,...`) agar tidak menambah dependensi; template CSV dapat diunduh langsung dari halaman terkait. Pengujian parity ada di `tests/Feature/RaporParityTest.php`.

Seluruh tabel baru terdaftar di `App\Support\BackupTables` sehingga ikut backup/restore dan wipe per tenant. Baris lama `p5_projek` yang belum memiliki `tenant_id` tetap ter-scope lewat koordinator atau siswa pemiliknya, tanpa membocorkan data tenant lain.
