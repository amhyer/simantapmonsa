<?php

use App\Http\Controllers\Admin\ApiKeyController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BobotController;
use App\Http\Controllers\Admin\CetakController;
use App\Http\Controllers\Admin\DapodikImportController;
use App\Http\Controllers\Admin\DapodikPushController;
use App\Http\Controllers\Admin\DataReferensiController;
use App\Http\Controllers\Admin\EraporDashboardController;
use App\Http\Controllers\Admin\KodeAksesController;
use App\Http\Controllers\Admin\KokurikulerController;
use App\Http\Controllers\Admin\KelulusanController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\MapelController;
use App\Http\Controllers\Admin\ModulController;
use App\Http\Controllers\Admin\PenilaianController;
use App\Http\Controllers\Admin\PerkembanganController;
use App\Http\Controllers\Admin\PetaKelasController;
use App\Http\Controllers\Admin\P5ParityController;
use App\Http\Controllers\Admin\PmRekapController;
use App\Http\Controllers\Admin\PresensiController as AdminPresensiController;
use App\Http\Controllers\Admin\PresensiKartuController;
use App\Http\Controllers\Admin\PresensiLaporanController;
use App\Http\Controllers\Admin\PresensiMesinImportController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\RaporMerdekaController;
use App\Http\Controllers\Admin\RaporParityController;
use App\Http\Controllers\Admin\SchoolBillingController;
use App\Http\Controllers\Admin\SchoolNotificationController;
use App\Http\Controllers\Admin\SekolahController;
use App\Http\Controllers\Admin\SemesterController;
use App\Http\Controllers\Admin\SheetController;
use App\Http\Controllers\Admin\TranskripController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\ValidasiDataController;
use App\Http\Controllers\Api\DapodikController;
use App\Http\Controllers\Api\DapodikPushController as ApiDapodikPushController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Guru\PembelajaranMendalam\AlokasiWaktuController;
use App\Http\Controllers\Guru\PembelajaranMendalam\KalenderController;
use App\Http\Controllers\Tka\KesiapanController;
use Illuminate\Support\Facades\Route;

// ==================== ADMIN ROUTES ====================
Route::middleware(['auth', 'role:admin', 'force.password.change', 'mfa.setup', 'school.context', 'menu.telemetry'])->prefix('admin')->name('admin.')->group(function () {
    // Dasbor & Pemberitahuan Pusat dari Super Admin
    Route::get('/dashboard', [DashboardController::class, 'admin'])->name('dashboard');
    Route::get('/pemberitahuan', [SchoolNotificationController::class, 'index'])->name('pemberitahuan.index');
    Route::post('/pemberitahuan/tiket', [SchoolNotificationController::class, 'storeTicket'])->middleware('throttle:15,1')->name('pemberitahuan.ticket.store');
    Route::post('/pemberitahuan/{notification}/konfirmasi', [SchoolNotificationController::class, 'acknowledge'])->middleware('throttle:30,1')->name('pemberitahuan.acknowledge');

    // Tagihan, Langganan & Dokumen SPJ BOS Sekolah
    Route::get('/tagihan', [SchoolBillingController::class, 'index'])->name('tagihan.index');
    Route::post('/tagihan/minta-invoice', [SchoolBillingController::class, 'requestInvoice'])->middleware('throttle:15,1')->name('tagihan.request');
    Route::post('/tagihan/{invoice}/bukti', [SchoolBillingController::class, 'uploadProof'])->middleware('throttle:15,1')->name('tagihan.upload-proof');
    Route::get('/tagihan/{invoice}/pdf', [SchoolBillingController::class, 'cetakPdf'])->name('tagihan.pdf');

    // Presensi pegawai, area geofence, dan pemetaan QR kartu siswa.
    Route::prefix('presensi')->name('presensi.')->middleware('tenant.feature:presensi')->group(function () {
        Route::get('/', [AdminPresensiController::class, 'index'])->name('index');
        Route::get('/dashboard-mesin', [AdminPresensiController::class, 'dashboardMesin'])->name('dashboard.mesin');
        Route::get('/laporan', [PresensiLaporanController::class, 'index'])->name('laporan');
        Route::get('/laporan/export', [PresensiLaporanController::class, 'export'])->name('laporan.export');
        Route::get('/laporan/cetak', [PresensiLaporanController::class, 'cetak'])->name('laporan.cetak');
        Route::post('/lokasi', [AdminPresensiController::class, 'storeLocation'])->name('lokasi.store');
        Route::put('/lokasi/{lokasi}', [AdminPresensiController::class, 'updateLocation'])->name('lokasi.update');
        Route::delete('/lokasi/{lokasi}', [AdminPresensiController::class, 'destroyLocation'])->name('lokasi.destroy');
        Route::post('/pegawai/koreksi', [AdminPresensiController::class, 'koreksi'])->middleware('throttle:30,1')->name('pegawai.koreksi');
        Route::post('/mesin/ringkasan', [AdminPresensiController::class, 'ringkasanMesin'])->name('mesin.ringkasan');
        Route::post('/mesin/ringkasan/flush', [AdminPresensiController::class, 'flushRingkasan'])->name('mesin.ringkasan.flush');
        Route::post('/mesin/ringkasan/pull', [AdminPresensiController::class, 'pullRingkasan'])->name('mesin.ringkasan.pull');

        Route::get('/mesin', [PresensiMesinImportController::class, 'index'])->name('mesin.index');
        Route::get('/mesin/sinkron', [PresensiMesinImportController::class, 'sinkron'])->middleware(['throttle:30,1'])->name('mesin.sinkron');
        Route::get('/mesin/template-karyawan', [PresensiMesinImportController::class, 'templateKaryawan'])->name('mesin.template.karyawan');
        Route::post('/mesin/import-karyawan', [PresensiMesinImportController::class, 'importKaryawan'])->middleware('throttle:10,1')->name('mesin.karyawan.import');
        Route::post('/mesin/tarik-karyawan', [PresensiMesinImportController::class, 'tarikKaryawan'])->middleware(['throttle:10,1', 'data.single-school:presensi-mesin'])->name('mesin.karyawan.tarik');
        Route::get('/mesin/template-log', [PresensiMesinImportController::class, 'templateLog'])->name('mesin.template.log');
        Route::post('/mesin/import-log', [PresensiMesinImportController::class, 'importLog'])->middleware('throttle:10,1')->name('mesin.log.import');
        Route::post('/mesin/tarik', [PresensiMesinImportController::class, 'tarik'])->middleware(['throttle:10,1', 'data.single-school:presensi-mesin'])->name('mesin.tarik');
        Route::post('/mesin/tarik-semua', [PresensiMesinImportController::class, 'tarikSemua'])->middleware(['throttle:5,1', 'data.single-school:presensi-mesin'])->name('mesin.tarik.semua');
        Route::get('/mesin/tarik-semua', [PresensiMesinImportController::class, 'formTarikSemua'])->name('mesin.tarik.semua.form');
        Route::post('/mesin/tes-koneksi', [PresensiMesinImportController::class, 'tesKoneksi'])->middleware(['throttle:30,1', 'data.single-school:presensi-mesin'])->name('mesin.tes');
        Route::get('/mesin/live', [PresensiMesinImportController::class, 'live'])->middleware(['throttle:30,1', 'data.single-school:presensi-mesin'])->name('mesin.live');
        Route::post('/mesin/pengaturan', [PresensiMesinImportController::class, 'updatePengaturan'])->middleware(['throttle:10,1', 'data.single-school:presensi-mesin'])->name('mesin.pengaturan');
        Route::post('/mesin/pengaturan-akun', [PresensiMesinImportController::class, 'updatePengaturanAkun'])->middleware('throttle:20,1')->name('mesin.pengaturan-akun');
        Route::post('/mesin/pemetaan/pasangkan', [PresensiMesinImportController::class, 'pasangkanPin'])->middleware('throttle:30,1')->name('mesin.pemetaan.pasangkan');
        Route::post('/mesin/pemetaan/buat-akun', [PresensiMesinImportController::class, 'buatAkunDariPin'])->middleware('throttle:30,1')->name('mesin.pemetaan.buat-akun');
        Route::post('/mesin/pemetaan/buat-semua', [PresensiMesinImportController::class, 'buatSemuaAkunPin'])->middleware('throttle:10,1')->name('mesin.pemetaan.buat-semua');
        Route::delete('/mesin/pemetaan', [PresensiMesinImportController::class, 'hapusPinBelumTerpetakan'])->middleware('throttle:30,1')->name('mesin.pemetaan.hapus');

        Route::get('/kartu-siswa', [PresensiKartuController::class, 'index'])->name('kartu.index');
        Route::post('/kartu-siswa/terbitkan-massal', [PresensiKartuController::class, 'issueSiswaMassal'])->middleware('throttle:10,1')->name('kartu.siswa.issue-massal');
        Route::get('/kartu-siswa/cetak-massal', [PresensiKartuController::class, 'cetakSiswaMassal'])->name('kartu.siswa.cetak-massal');
        Route::post('/kartu-siswa/{siswa:uuid}/terbitkan', [PresensiKartuController::class, 'issueSiswa'])->middleware('throttle:60,1')->name('kartu.siswa.issue');
        Route::post('/kartu-siswa/{siswa:uuid}/kembalikan', [PresensiKartuController::class, 'rollbackSiswa'])->middleware('throttle:60,1')->name('kartu.siswa.rollback');
        Route::get('/kartu-siswa/{siswa:uuid}/cetak', [PresensiKartuController::class, 'cetakSiswa'])->name('kartu.siswa.cetak');
        Route::post('/kartu-siswa/{siswa}/hubungkan', [PresensiKartuController::class, 'bind'])->middleware('throttle:60,1')->name('kartu.bind');
        Route::delete('/kartu-siswa/{siswa}', [PresensiKartuController::class, 'reset'])->name('kartu.reset');

        Route::post('/kartu-pegawai/terbitkan-massal', [PresensiKartuController::class, 'issuePegawaiMassal'])->middleware('throttle:10,1')->name('kartu.pegawai.issue-massal');
        Route::get('/kartu-pegawai/cetak-massal', [PresensiKartuController::class, 'cetakPegawaiMassal'])->name('kartu.pegawai.cetak-massal');
        Route::post('/kartu-pegawai/{pegawai:uuid}/terbitkan', [PresensiKartuController::class, 'issuePegawai'])->middleware('throttle:60,1')->name('kartu.pegawai.issue');
        Route::post('/kartu-pegawai/{pegawai:uuid}/kembalikan', [PresensiKartuController::class, 'rollbackPegawai'])->middleware('throttle:60,1')->name('kartu.pegawai.rollback');
        Route::get('/kartu-pegawai/{pegawai:uuid}/cetak', [PresensiKartuController::class, 'cetakPegawai'])->name('kartu.pegawai.cetak');
        Route::post('/kartu-pegawai/{pegawai:uuid}/hubungkan', [PresensiKartuController::class, 'bindPegawai'])->middleware('throttle:60,1')->name('kartu.pegawai.bind');
        Route::delete('/kartu-pegawai/{pegawai:uuid}', [PresensiKartuController::class, 'resetPegawai'])->name('kartu.pegawai.reset');
    });

    // Profile (cermin menu Profile e-Rapor)
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:10,1')->name('profile.password');

    // Kelola Pengguna (Data Pengguna e-Rapor)
    Route::get('/data_pengguna', [UserController::class, 'index'])->name('data-pengguna.index');
    Route::get('/data_siswa', [UserController::class, 'siswaIndex'])->name('data-siswa.index');
    Route::get('/users/akun-massal', [UserController::class, 'akunMassal'])->name('users.akun-massal');
    Route::get('/users/siswa', [UserController::class, 'siswaIndex'])->name('users.siswa');
    Route::put('/users/siswa/{siswa}', [UserController::class, 'updateDataSiswa'])->middleware('throttle:30,1')->name('users.siswa.update');
    Route::post('/users/proses-massal', [UserController::class, 'prosesAkunMassal'])->middleware('throttle:5,1')->name('users.proses-massal');
    Route::post('/users/generate-semua', [UserController::class, 'generateSemuaPengguna'])->middleware('throttle:10,1')->name('users.generate-semua');
    Route::get('/users/generate-semua/ekspor/{token}', [UserController::class, 'eksporSandiAwal'])->middleware('throttle:admin-ekspor-sandi-awal')->name('users.ekspor-sandi-awal');
    Route::post('/users/reset-massal/pratinjau', [UserController::class, 'pratinjauResetMassal'])->middleware('throttle:admin-reset-massal-pratinjau')->name('users.reset-massal.pratinjau');
    Route::post('/users/reset-massal', [UserController::class, 'resetMassalPassword'])->middleware('throttle:admin-reset-massal')->name('users.reset-massal');
    Route::delete('/users/hapus-semua/{peran}', [UserController::class, 'destroyAll'])->middleware('throttle:5,1')->name('users.destroy-all');
    Route::post('/users/{user}/impersonate', [UserController::class, 'impersonateGuru'])->name('users.impersonate');
    Route::post('/users/{user}/reset-password', [UserController::class, 'resetPasswordInstan'])->middleware('throttle:30,1')->name('users.reset-password');
    Route::post('/users/{user}/toggle-aktif', [UserController::class, 'toggleAktif'])->middleware('throttle:30,1')->name('users.toggle-aktif');
    Route::resource('users', UserController::class)->except(['show']);

    // Peta Kelas
    Route::get('/peta-kelas', [PetaKelasController::class, 'index'])->name('peta-kelas.index');
    Route::get('/peta-kelas/daftar', [PetaKelasController::class, 'daftar'])->name('peta-kelas.daftar');
    Route::get('/peta-kelas/kelas-options', [PetaKelasController::class, 'getKelasOptions'])->name('peta-kelas.kelas-options');
    Route::get('/peta-kelas/{rombel}', [PetaKelasController::class, 'detail'])->whereNumber('rombel')->name('peta-kelas.detail');
    Route::delete('/peta-kelas/{rombel}/anggota/{siswa}', [PetaKelasController::class, 'hapusAnggota'])->whereNumber(['rombel', 'siswa'])->name('peta-kelas.anggota.hapus');
    Route::delete('/peta-kelas/{rombel}/anggota', [PetaKelasController::class, 'hapusSemuaAnggota'])->whereNumber('rombel')->name('peta-kelas.anggota.hapus-semua');
    Route::post('/peta-kelas/{rombel}/toggle-kunci', [PetaKelasController::class, 'toggleKunciRapor'])->whereNumber('rombel')->name('peta-kelas.toggle-kunci');
    Route::post('/peta-kelas/toggle-kunci-semua', [PetaKelasController::class, 'toggleKunciSemua'])->name('peta-kelas.toggle-kunci-semua');
    Route::post('/peta-kelas', [PetaKelasController::class, 'store'])->name('peta-kelas.store');
    Route::delete('/peta-kelas/{id}', [PetaKelasController::class, 'destroy'])->name('peta-kelas.destroy');
    Route::post('/peta-kelas/pindah', [PetaKelasController::class, 'pindahSiswa'])->name('peta-kelas.pindah');
    Route::post('/peta-kelas/keluarkan', [PetaKelasController::class, 'keluarkanSiswa'])->name('peta-kelas.keluarkan');

    // Mata Pelajaran
    Route::get('/mapel', [MapelController::class, 'index'])->name('mapel.index');
    Route::get('/mapel/create', [MapelController::class, 'create'])->name('mapel.create');
    Route::post('/mapel', [MapelController::class, 'store'])->name('mapel.store');
    Route::delete('/mapel/hapus-semua', [MapelController::class, 'destroyAll'])->name('mapel.destroy-all');
    Route::delete('/mapel/hapus-terpilih', [MapelController::class, 'destroySelected'])->name('mapel.destroy-selected');
    Route::post('/mapel/import-dapodik', [MapelController::class, 'importDapodik'])->middleware('throttle:10,1')->name('mapel.import-dapodik');
    Route::post('/mapel/import-lokal', [MapelController::class, 'importLokal'])->middleware('throttle:10,1')->name('mapel.import-lokal');
    Route::post('/mapel/seed', [MapelController::class, 'seedDefault'])->name('mapel.seed');
    Route::get('/mapel/{mapel}/edit', [MapelController::class, 'edit'])->name('mapel.edit');
    Route::put('/mapel/{mapel}', [MapelController::class, 'update'])->name('mapel.update');
    Route::delete('/mapel/{mapel}', [MapelController::class, 'destroy'])->name('mapel.destroy');

    // Data Referensi (guru & pembelajaran dari Dapodik, read-only)
    Route::get('/data_guru', [DataReferensiController::class, 'guru'])->name('data-guru.index');
    Route::get('/edit_guru', [DataReferensiController::class, 'guru'])->name('edit-guru.index');
    Route::get('/referensi/guru', [DataReferensiController::class, 'guru'])->name('referensi.guru');
    Route::post('/referensi/guru', [DataReferensiController::class, 'storeGuru'])->middleware('throttle:30,1')->name('referensi.guru.store');
    Route::delete('/referensi/guru/{ptk}', [DataReferensiController::class, 'destroyGuru'])->middleware('throttle:30,1')->name('referensi.guru.destroy');
    Route::put('/referensi/gelar-ptk', [DataReferensiController::class, 'updateGelarPtk'])->middleware('throttle:30,1')->name('referensi.gelar-ptk.update');
    Route::get('/referensi/pembelajaran', [DataReferensiController::class, 'pembelajaran'])->name('referensi.pembelajaran');
    Route::post('/referensi/pembelajaran', [DataReferensiController::class, 'storePembelajaran'])->middleware('throttle:30,1')->name('referensi.pembelajaran.store');
    Route::delete('/referensi/pembelajaran/{pembelajaran}', [DataReferensiController::class, 'destroyPembelajaran'])->middleware('throttle:30,1')->name('referensi.pembelajaran.destroy');
    Route::get('/referensi/tanggal-rapor', [DataReferensiController::class, 'tanggalRapor'])->name('referensi.tanggal-rapor');
    Route::post('/referensi/tanggal-rapor', [DataReferensiController::class, 'storeTanggalRapor'])->middleware('throttle:30,1')->name('referensi.tanggal-rapor.store');
    Route::delete('/referensi/tanggal-rapor/{tanggalRapor}', [DataReferensiController::class, 'destroyTanggalRapor'])->middleware('throttle:30,1')->name('referensi.tanggal-rapor.destroy');
    Route::get('/referensi/kelompok-mapel', [DataReferensiController::class, 'kelompokMapel'])->name('referensi.kelompok-mapel');
    Route::get('/referensi/alignment', [DataReferensiController::class, 'alignmentCheck'])->name('referensi.alignment');
    Route::post('/referensi/alignment/refresh', [DataReferensiController::class, 'refreshAlignment'])->middleware('throttle:5,1')->name('referensi.alignment.refresh');
    Route::get('/referensi/alignment/export', [DataReferensiController::class, 'exportUnmatchedAlignment'])->name('referensi.alignment.export');
    Route::get('/referensi/mapping-rapor', [DataReferensiController::class, 'mappingRapor'])->name('referensi.mapping-rapor');
    Route::put('/referensi/mapel-meta', [DataReferensiController::class, 'updateMapelMeta'])->middleware('throttle:30,1')->name('referensi.mapel-meta.update');
    Route::get('/referensi/logo-ttd', [DataReferensiController::class, 'logoTtd'])->name('referensi.logo-ttd');
    Route::post('/referensi/logo-ttd', [DataReferensiController::class, 'storeLogoTtd'])->middleware('throttle:30,1')->name('referensi.logo-ttd.store');
    Route::post('/referensi/ttd-wali', [DataReferensiController::class, 'storeTtdWali'])->middleware('throttle:30,1')->name('referensi.ttd-wali.store');
    Route::delete('/referensi/ttd-wali/{guru}', [DataReferensiController::class, 'destroyTtdWali'])->middleware('throttle:30,1')->name('referensi.ttd-wali.destroy');
    Route::get('/foto_siswa', [DataReferensiController::class, 'fotoSiswa'])->name('foto-siswa.index');
    Route::get('/referensi/foto-siswa', [DataReferensiController::class, 'fotoSiswa'])->name('referensi.foto-siswa');
    Route::post('/referensi/foto-siswa', [DataReferensiController::class, 'storeFotoSiswa'])->middleware('throttle:10,1')->name('referensi.foto-siswa.store');
    Route::delete('/referensi/foto-siswa/reset-semua', [DataReferensiController::class, 'resetSemuaFotoSiswa'])->middleware('throttle:10,1')->name('referensi.foto-siswa.reset-semua');
    Route::post('/referensi/foto-siswa/{siswa}', [DataReferensiController::class, 'storeFotoSiswaSatuan'])->middleware('throttle:30,1')->name('referensi.foto-siswa.satuan');
    Route::delete('/referensi/foto-siswa/{siswa}', [DataReferensiController::class, 'destroyFotoSiswa'])->middleware('throttle:30,1')->name('referensi.foto-siswa.destroy');

    // Kokurikuler
    Route::get('/kokurikuler/tema', [KokurikulerController::class, 'tema'])->name('kokurikuler.tema');
    Route::post('/kokurikuler/tema', [KokurikulerController::class, 'storeTema'])->middleware('throttle:30,1')->name('kokurikuler.tema.store');
    Route::put('/kokurikuler/tema/{tema}', [KokurikulerController::class, 'updateTema'])->middleware('throttle:30,1')->name('kokurikuler.tema.update');
    Route::delete('/kokurikuler/tema/{tema}', [KokurikulerController::class, 'destroyTema'])->middleware('throttle:30,1')->name('kokurikuler.tema.destroy');
    Route::get('/kokurikuler/kegiatan', [KokurikulerController::class, 'kegiatan'])->name('kokurikuler.kegiatan');
    Route::post('/kokurikuler/kegiatan', [KokurikulerController::class, 'storeKegiatan'])->middleware('throttle:30,1')->name('kokurikuler.kegiatan.store');
    Route::put('/kokurikuler/kegiatan/{kegiatan}', [KokurikulerController::class, 'updateKegiatan'])->middleware('throttle:30,1')->name('kokurikuler.kegiatan.update');
    Route::delete('/kokurikuler/kegiatan/{kegiatan}', [KokurikulerController::class, 'destroyKegiatan'])->middleware('throttle:30,1')->name('kokurikuler.kegiatan.destroy');
    Route::get('/kokurikuler/nilai', [KokurikulerController::class, 'nilai'])->name('kokurikuler.nilai');
    Route::post('/kokurikuler/nilai', [KokurikulerController::class, 'simpanNilai'])->middleware(['semester.open', 'throttle:30,1'])->name('kokurikuler.nilai.simpan');
    Route::get('/kokurikuler/nilai/template', [KokurikulerController::class, 'templateNilai'])->name('kokurikuler.nilai.template');
    Route::post('/kokurikuler/nilai/import', [KokurikulerController::class, 'importNilai'])->middleware(['semester.open', 'throttle:30,1'])->name('kokurikuler.nilai.import');
    Route::get('/kokurikuler/kelompok', [KokurikulerController::class, 'kelompok'])->name('kokurikuler.kelompok');
    Route::post('/kokurikuler/kelompok', [KokurikulerController::class, 'storeKelompok'])->middleware('throttle:30,1')->name('kokurikuler.kelompok.store');
    Route::put('/kokurikuler/kelompok/{kelompok}', [KokurikulerController::class, 'updateKelompok'])->middleware('throttle:30,1')->name('kokurikuler.kelompok.update');
    Route::get('/kokurikuler/kelompok/{kelompok}', [KokurikulerController::class, 'showKelompok'])->name('kokurikuler.kelompok.show');
    Route::put('/kokurikuler/kelompok/{kelompok}/anggota', [KokurikulerController::class, 'updateAnggota'])->middleware('throttle:30,1')->name('kokurikuler.anggota.update');
    Route::delete('/kokurikuler/kelompok/{kelompok}', [KokurikulerController::class, 'destroyKelompok'])->middleware('throttle:30,1')->name('kokurikuler.kelompok.destroy');

    // Penilaian, Perkembangan, Transkrip & Cetak Rapor (dikawal Feature Flag erapor)
    Route::middleware('tenant.feature:erapor')->group(function () {
        Route::get('/erapor/dashboard', [EraporDashboardController::class, 'index'])->name('erapor.dashboard');
        Route::get('/penilaian/status', [PenilaianController::class, 'status'])->name('penilaian.status');
        Route::get('/penilaian/statistik', [PenilaianController::class, 'statistik'])->name('penilaian.statistik');
        Route::get('/penilaian/statistik-p3', [PenilaianController::class, 'sikap'])->name('penilaian.sikap');

        // Parity e-Rapor SD 2025.1: catatan wali + sikap (P3) & status kirim nilai
        Route::get('/rapor/catatan-sikap', [RaporParityController::class, 'catatanSikap'])->name('rapor.catatan-sikap');
        Route::post('/rapor/catatan-sikap', [RaporParityController::class, 'simpanCatatanSikap'])->middleware('throttle:30,1')->name('rapor.catatan-sikap.simpan');
        Route::get('/penilaian/status-nilai', [RaporParityController::class, 'statusNilai'])->name('penilaian.status-nilai');
        Route::post('/penilaian/status-nilai/{status}/batal', [RaporParityController::class, 'batalStatusNilai'])->middleware('throttle:30,1')->name('penilaian.status-nilai.batal');
        Route::get('/rapor/riwayat-deskripsi', [RaporParityController::class, 'riwayatDeskripsi'])->name('rapor.riwayat-deskripsi');
        Route::get('/rapor/riwayat-deskripsi/{siswa}', [RaporParityController::class, 'riwayatDeskripsiSiswa'])->name('rapor.riwayat-deskripsi.show');

        // Parity P5: target capaian, data projek + nilai sub-elemen, kelompok projek
        Route::get('/rapor/p5/target', [P5ParityController::class, 'target'])->name('rapor.p5.target');
        Route::post('/rapor/p5/target', [P5ParityController::class, 'storeTarget'])->middleware('throttle:30,1')->name('rapor.p5.target.store');
        Route::delete('/rapor/p5/target/{target}', [P5ParityController::class, 'destroyTarget'])->middleware('throttle:30,1')->name('rapor.p5.target.destroy');
        Route::get('/rapor/p5/projek', [P5ParityController::class, 'projek'])->name('rapor.p5.projek');
        Route::post('/rapor/p5/projek', [P5ParityController::class, 'storeProjek'])->middleware('throttle:30,1')->name('rapor.p5.projek.store');
        Route::get('/rapor/p5/projek/{projek}', [P5ParityController::class, 'showProjek'])->name('rapor.p5.projek.show');
        Route::post('/rapor/p5/projek/{projek}/nilai', [P5ParityController::class, 'simpanNilai'])->middleware(['semester.open', 'throttle:30,1'])->name('rapor.p5.projek.nilai');
        Route::get('/rapor/p5/projek/{projek}/nilai/template', [P5ParityController::class, 'templateNilai'])->name('rapor.p5.projek.template');
        Route::post('/rapor/p5/projek/{projek}/nilai/import', [P5ParityController::class, 'importNilai'])->middleware(['semester.open', 'throttle:30,1'])->name('rapor.p5.projek.import');
        Route::delete('/rapor/p5/projek/{projek}', [P5ParityController::class, 'destroyProjek'])->middleware('throttle:30,1')->name('rapor.p5.projek.destroy');
        Route::get('/rapor/p5/kelompok', [P5ParityController::class, 'kelompok'])->name('rapor.p5.kelompok');
        Route::post('/rapor/p5/kelompok', [P5ParityController::class, 'storeKelompok'])->middleware('throttle:30,1')->name('rapor.p5.kelompok.store');
        Route::get('/rapor/p5/kelompok/{kelompok}', [P5ParityController::class, 'showKelompok'])->name('rapor.p5.kelompok.show');
        Route::put('/rapor/p5/kelompok/{kelompok}/anggota', [P5ParityController::class, 'updateAnggotaKelompok'])->middleware('throttle:30,1')->name('rapor.p5.kelompok.anggota');
        Route::delete('/rapor/p5/kelompok/{kelompok}', [P5ParityController::class, 'destroyKelompok'])->middleware('throttle:30,1')->name('rapor.p5.kelompok.destroy');

        Route::get('/perkembangan', [PerkembanganController::class, 'index'])->name('perkembangan.index');
        Route::get('/perkembangan/grafik', [PerkembanganController::class, 'grafik'])->name('perkembangan.grafik');

        Route::get('/transkrip/setting', [TranskripController::class, 'setting'])->name('transkrip.setting');
        Route::put('/transkrip/setting', [TranskripController::class, 'updateSetting'])->middleware('throttle:30,1')->name('transkrip.setting.update');
        Route::get('/transkrip/mapping-mapel', [TranskripController::class, 'mappingMapel'])->name('transkrip.mapping-mapel');
        Route::put('/transkrip/mapping-mapel', [TranskripController::class, 'updateMappingMapel'])->middleware('throttle:30,1')->name('transkrip.mapping-mapel.update');
        Route::get('/transkrip/nomor', [TranskripController::class, 'nomor'])->name('transkrip.nomor');
        Route::put('/transkrip/nomor/{siswa}', [TranskripController::class, 'updateNomor'])->middleware('throttle:30,1')->name('transkrip.nomor.update');
        Route::post('/transkrip/nomor/import', [TranskripController::class, 'importNomor'])->middleware('throttle:10,1')->name('transkrip.nomor.import');
        Route::get('/transkrip/input', [TranskripController::class, 'input'])->name('transkrip.input');
        Route::get('/transkrip/input/{siswa}', [TranskripController::class, 'formInput'])->name('transkrip.input.form');
        Route::put('/transkrip/input/{siswa}', [TranskripController::class, 'storeInput'])->middleware('throttle:30,1')->name('transkrip.input.store');
        Route::get('/transkrip/import', [TranskripController::class, 'importNilai'])->name('transkrip.import');
        Route::get('/transkrip/import/template', [TranskripController::class, 'templateNilai'])->name('transkrip.import.template');
        Route::post('/transkrip/import', [TranskripController::class, 'storeImportNilai'])->middleware('throttle:10,1')->name('transkrip.import.store');
        Route::get('/transkrip/cetak', [TranskripController::class, 'cetak'])->name('transkrip.cetak');
        Route::get('/transkrip/cetak/{siswa}', [TranskripController::class, 'showCetak'])->name('transkrip.cetak.show');

        Route::get('/cetak/leger', [CetakController::class, 'leger'])->name('cetak.leger');
        Route::get('/cetak/pelengkap', [CetakController::class, 'pelengkap'])->name('cetak.pelengkap');
        Route::get('/cetak/nilai', [CetakController::class, 'nilai'])->name('cetak.nilai');
        Route::get('/cetak/nilai-kelas', [CetakController::class, 'showNilaiKelas'])->name('cetak.nilai.kelas');
        Route::get('/cetak/nilai/{siswa}', [CetakController::class, 'showNilai'])->name('cetak.nilai.show');
        Route::get('/cetak/kelengkapan', [CetakController::class, 'kelengkapan'])->name('cetak.kelengkapan');
        Route::get('/cetak/pengaturan-rapor', [CetakController::class, 'pengaturanRapor'])->name('cetak.pengaturan-rapor');
        Route::post('/cetak/pengaturan-rapor', [CetakController::class, 'simpanPengaturanRapor'])->name('cetak.pengaturan-rapor.simpan');
        Route::get('/cetak/modifikasi-tampilan', [CetakController::class, 'modifikasiTampilan'])->name('cetak.modifikasi-tampilan');
        Route::post('/cetak/modifikasi-tampilan', [CetakController::class, 'simpanModifikasiTampilan'])->name('cetak.modifikasi-tampilan.simpan');
        Route::get('/cetak/modifikasi-tampilan/preview', [CetakController::class, 'previewModifikasiTampilan'])->name('cetak.modifikasi-tampilan.preview');
        Route::get('/cetak/pts/{siswa}', [CetakController::class, 'showPts'])->name('cetak.pts.show');
        Route::get('/cetak/buku-induk', [CetakController::class, 'bukuInduk'])->name('cetak.buku-induk');
        Route::get('/cetak/buku-induk-kelas', [CetakController::class, 'bukuIndukKelas'])->name('cetak.buku-induk.kelas');
        Route::get('/cetak/buku-induk/{siswa}', [CetakController::class, 'showBukuInduk'])->name('cetak.buku-induk.show');
        Route::get('/cetak/p5bk/{siswa}', [CetakController::class, 'showP5bk'])->name('cetak.p5bk.show');

        // Parity P2: kelulusan & SKL
        Route::get('/rapor/kelulusan', [KelulusanController::class, 'index'])->name('rapor.kelulusan');
        Route::post('/rapor/kelulusan', [KelulusanController::class, 'simpan'])->middleware('throttle:30,1')->name('rapor.kelulusan.simpan');
        Route::get('/rapor/kelulusan/skl-kelas', [KelulusanController::class, 'sklKelas'])->name('rapor.kelulusan.skl-kelas');
        Route::get('/rapor/kelulusan/skl/{siswa}', [KelulusanController::class, 'skl'])->name('rapor.kelulusan.skl');
    });

    // Fitur Rapor Merdeka: Naik Kelas, Teknik Penilaian, Siswa Belajar, P5BK, Forum
    Route::get('/rapor/naik-kelas', [RaporMerdekaController::class, 'naikKelas'])->name('rapor.naik-kelas');
    Route::post('/rapor/naik-kelas', [RaporMerdekaController::class, 'simpanNaikKelas'])->name('rapor.naik-kelas.simpan');
    Route::get('/rapor/teknik-penilaian', [RaporMerdekaController::class, 'teknikPenilaian'])->name('rapor.teknik-penilaian');
    Route::post('/rapor/teknik-penilaian', [RaporMerdekaController::class, 'simpanTeknikPenilaian'])->name('rapor.teknik-penilaian.simpan');
    Route::get('/rapor/siswa-belajar', [RaporMerdekaController::class, 'siswaBelajar'])->name('rapor.siswa-belajar');
    Route::post('/rapor/siswa-belajar', [RaporMerdekaController::class, 'simpanSiswaBelajar'])->name('rapor.siswa-belajar.simpan');
    Route::get('/rapor/p5', [RaporMerdekaController::class, 'p5Index'])->name('rapor.p5.index');
    Route::post('/rapor/p5', [RaporMerdekaController::class, 'p5Simpan'])->name('rapor.p5.simpan');
    Route::post('/forum', [RaporMerdekaController::class, 'simpanForum'])->name('forum.simpan');
    Route::delete('/forum/{postId}', [RaporMerdekaController::class, 'hapusForum'])->name('forum.hapus');
    Route::get('/referensi/ekstrakurikuler', [DataReferensiController::class, 'ekstrakurikuler'])->name('referensi.ekstrakurikuler');
    Route::post('/referensi/ekstrakurikuler', [DataReferensiController::class, 'storeEkstrakurikuler'])->middleware('throttle:30,1')->name('referensi.ekstrakurikuler.store');
    Route::delete('/referensi/ekstrakurikuler/{ekstrakurikuler}', [DataReferensiController::class, 'destroyEkstrakurikuler'])->middleware('throttle:30,1')->name('referensi.ekstrakurikuler.destroy');

    // Kode & Akses
    Route::get('/kode-akses', [KodeAksesController::class, 'index'])->name('kode-akses.index');
    Route::post('/kode-akses/{id}', [KodeAksesController::class, 'update'])->name('kode-akses.update');

    // Modul & Tampilan
    Route::get('/modul', [ModulController::class, 'index'])->name('modul.index');
    Route::post('/modul', [ModulController::class, 'update'])->name('modul.update');

    // Bobot & Ketuntasan
    Route::get('/bobot', [BobotController::class, 'index'])->name('bobot.index');
    Route::post('/bobot/{id}', [BobotController::class, 'update'])->name('bobot.update');

    // Identitas Sekolah
    Route::get('/sekolah', [SekolahController::class, 'index'])->name('sekolah.index');
    Route::get('/validasi-data', [ValidasiDataController::class, 'index'])->name('validasi-data.index');
    Route::post('/sekolah/search', [SekolahController::class, 'search'])->name('sekolah.search');
    Route::post('/sekolah/reset', [SekolahController::class, 'reset'])->name('sekolah.reset');
    Route::post('/sekolah', [SekolahController::class, 'update'])->name('sekolah.update');

    // Penyimpanan Data
    Route::get('/sheet', [SheetController::class, 'index'])->name('sheet.index');
    Route::post('/sheet/connect', [SheetController::class, 'connect'])->name('sheet.connect');
    Route::post('/sheet/disconnect', [SheetController::class, 'disconnect'])->name('sheet.disconnect');

    // Data & Pemulihan (terisolasi per sekolah / tenant)
    Route::get('/backup', [BackupController::class, 'index'])->name('backup.index');
    Route::post('/backup/export', [BackupController::class, 'export'])->name('backup.export');
    Route::post('/backup/export-erapor-xsp', [BackupController::class, 'exportEraporXsp'])->name('backup.export-erapor-xsp');
    Route::get('/backup/download/{filename}', [BackupController::class, 'download'])->name('backup.download');
    Route::post('/backup/import', [BackupController::class, 'import'])->middleware('throttle:5,1')->name('backup.import');
    Route::post('/backup/wipe', [BackupController::class, 'wipeAll'])->middleware('throttle:10,5')->name('backup.wipe');

    // Log Aktivitas (terisolasi per sekolah via HasSchoolOwnership)
    Route::get('/log', [LogController::class, 'index'])->name('log.index');

    // API Keys & Dapodik
    Route::prefix('api-keys')->name('api-keys.')->group(function () {
        Route::get('/', [ApiKeyController::class, 'index'])->name('index');
        Route::post('/', [ApiKeyController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::delete('/{apiKey}', [ApiKeyController::class, 'destroy'])->middleware('throttle:20,1')->name('destroy');
        Route::post('/{apiKey}/toggle', [ApiKeyController::class, 'toggle'])->middleware('throttle:20,1')->name('toggle');
    });

    // Semester Management
    Route::prefix('semester')->name('semester.')->group(function () {
        Route::get('/', [SemesterController::class, 'index'])->name('index');
        Route::post('/', [SemesterController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::delete('/{semester}', [SemesterController::class, 'destroy'])->middleware('throttle:20,1')->name('destroy');
        Route::post('/{semester}/activate', [SemesterController::class, 'activate'])->middleware('throttle:20,1')->name('activate');
        Route::post('/{semester}/tutup', [SemesterController::class, 'close'])->middleware('throttle:20,1')->name('close');
        Route::post('/{semester}/buka', [SemesterController::class, 'reopen'])->middleware('throttle:20,1')->name('reopen');
    });

    // Dapodik Import
    Route::prefix('dapodik')->name('dapodik.')->group(function () {
        Route::get('/', [DapodikImportController::class, 'index'])->name('index');
        Route::post('/import', [DapodikImportController::class, 'import'])->middleware('throttle:15,1')->name('import');
        Route::post('/preview', [DapodikImportController::class, 'preview'])->middleware('throttle:20,1')->name('preview');
        Route::get('/log/{id}', [DapodikImportController::class, 'logDetail'])->name('log-detail');
        Route::delete('/log/{id}', [DapodikImportController::class, 'logDestroy'])->middleware('throttle:20,1')->name('log-destroy');
        Route::post('/reset', [DapodikImportController::class, 'resetData'])->middleware('throttle:10,5')->name('reset');
        Route::get('/download-bridge', [DapodikImportController::class, 'downloadBridge'])->name('download-bridge');
    });

    // Dapodik WebService API (moved from api.php to get session auth)
    Route::prefix('dapodik/api')->name('dapodik.api.')->group(function () {
        Route::get('/config', [DapodikController::class, 'config'])->name('config');
        Route::post('/config', [DapodikController::class, 'saveConfig'])->middleware('throttle:20,1')->name('config.save');
        Route::post('/test-connection', [DapodikController::class, 'testConnection'])->middleware('throttle:15,1')->name('test-connection');
        Route::post('/preview-data', [DapodikController::class, 'preview'])->middleware('throttle:15,1')->name('preview');
        Route::post('/pull', [DapodikController::class, 'pull'])->middleware('throttle:15,1')->name('pull');
        Route::get('/semesters', [DapodikController::class, 'semesters'])->name('semesters');
        Route::post('/sync', [DapodikController::class, 'sync'])->middleware('throttle:15,1')->name('sync');
    });

    // Dapodik Push (Sync ke Dapodik Server)
    Route::prefix('dapodik/push')->name('dapodik.push.')->middleware(['dapodik.push', 'throttle:10,1'])->group(function () {
        Route::get('/', [DapodikPushController::class, 'index'])->name('index');
        Route::post('/sekolah', [ApiDapodikPushController::class, 'pushSekolah'])->name('sekolah');
        Route::post('/peserta-didik', [ApiDapodikPushController::class, 'pushPesertaDidik'])->name('peserta-didik');
        Route::post('/gtk', [ApiDapodikPushController::class, 'pushGtk'])->name('gtk');
        Route::post('/rombel', [ApiDapodikPushController::class, 'pushRombel'])->name('rombel');
        Route::post('/jadwal', [ApiDapodikPushController::class, 'pushJadwal'])->name('jadwal');
        Route::post('/nilai-rapor', [ApiDapodikPushController::class, 'pushNilaiRapor'])->name('nilai-rapor');
        Route::post('/kehadiran', [ApiDapodikPushController::class, 'pushKehadiran'])->name('kehadiran');
        Route::get('/status', [ApiDapodikPushController::class, 'status'])->name('status');
    });

    // Pemantauan Kesiapan TKA (agregat sekolah + konfigurasi aturan & pemetaan)
    Route::prefix('tka-kesiapan')->name('tka-kesiapan.')->middleware('tenant.feature:cbt')->group(function () {
        Route::get('/', [KesiapanController::class, 'index'])->name('index');
        Route::get('/ekspor', [KesiapanController::class, 'ekspor'])->name('ekspor');
        Route::get('/pengaturan', [KesiapanController::class, 'pengaturan'])->name('pengaturan');
        Route::post('/aturan', [KesiapanController::class, 'simpanAturan'])->middleware('throttle:30,1')->name('aturan.simpan');
        Route::post('/pemetaan', [KesiapanController::class, 'simpanPemetaan'])->middleware('throttle:30,1')->name('pemetaan.simpan');
        Route::delete('/pemetaan/{id}', [KesiapanController::class, 'hapusPemetaan'])->whereNumber('id')->middleware('throttle:30,1')->name('pemetaan.hapus');
    });

    // Master Pembelajaran Mendalam Sekolah (dikelola Admin/Operator, Read-Only untuk Guru)
    Route::prefix('pembelajaran-mendalam')->name('pm.')->group(function () {
        Route::get('/cp-lengkap', [PmRekapController::class, 'cp'])->name('cp-lengkap');
        Route::get('/tp-lengkap', [PmRekapController::class, 'tp'])->name('tp-lengkap');
        Route::get('/alokasi', [AlokasiWaktuController::class, 'index'])->name('alokasi.index');
        Route::post('/alokasi', [AlokasiWaktuController::class, 'store'])->middleware('throttle:30,1')->name('alokasi.store');
        Route::post('/alokasi/standar', [AlokasiWaktuController::class, 'isiStandar'])->middleware('throttle:15,1')->name('alokasi.standar');
        Route::get('/alokasi/cetak-pdf', [AlokasiWaktuController::class, 'cetakPdf'])->name('alokasi.pdf');

        Route::get('/kalender', [KalenderController::class, 'index'])->name('kalender.index');
        Route::post('/kalender', [KalenderController::class, 'simpanKalender'])->middleware('throttle:30,1')->name('kalender.simpan');
        Route::post('/kalender/default', [KalenderController::class, 'isiDefault'])->middleware('throttle:15,1')->name('kalender.default');
        Route::post('/kalender/libur', [KalenderController::class, 'storeLibur'])->middleware('throttle:30,1')->name('kalender.libur.store');
        Route::delete('/kalender/libur/{libur}', [KalenderController::class, 'destroyLibur'])->middleware('throttle:30,1')->name('kalender.libur.destroy');
    });
});
