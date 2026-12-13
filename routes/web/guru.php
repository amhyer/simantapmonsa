<?php

use App\Http\Controllers\Guru\AnalisisController;
use App\Http\Controllers\Guru\CatatanController;
use App\Http\Controllers\Guru\DashboardController as GuruDashboard;
use App\Http\Controllers\Guru\DimensiController;
use App\Http\Controllers\Guru\ErapotGeneratorController;
use App\Http\Controllers\Guru\GuruKebiasaanController;
use App\Http\Controllers\Guru\ImportErapotController;
use App\Http\Controllers\Guru\InputNilaiController;
use App\Http\Controllers\Guru\IntegrasiController;
use App\Http\Controllers\Guru\IzinPresensiController;
use App\Http\Controllers\Guru\KehadiranController;
use App\Http\Controllers\Guru\KelasDigitalController;
use App\Http\Controllers\Guru\KuisController;
use App\Http\Controllers\Guru\LaporanController;
use App\Http\Controllers\Guru\MateriController;
use App\Http\Controllers\Guru\NilaiController;
use App\Http\Controllers\Guru\NilaiErapotController;
use App\Http\Controllers\Guru\PembelajaranMendalam\AlokasiWaktuController;
use App\Http\Controllers\Guru\PembelajaranMendalam\AtpController;
use App\Http\Controllers\Guru\PembelajaranMendalam\BukuPaketController;
use App\Http\Controllers\Guru\PembelajaranMendalam\CpController;
use App\Http\Controllers\Guru\PembelajaranMendalam\GeneratorBatchController;
use App\Http\Controllers\Guru\PembelajaranMendalam\KalenderController;
use App\Http\Controllers\Guru\PembelajaranMendalam\KktpController;
use App\Http\Controllers\Guru\PembelajaranMendalam\KokurikulerPmController;
use App\Http\Controllers\Guru\PembelajaranMendalam\ProsemController;
use App\Http\Controllers\Guru\PembelajaranMendalam\ProtaController;
use App\Http\Controllers\Guru\PembelajaranMendalam\TandaTanganController;
use App\Http\Controllers\Guru\PembelajaranMendalam\TpController as PmTpController;
use App\Http\Controllers\Guru\PengaturanController;
use App\Http\Controllers\Guru\PerangkatController;
use App\Http\Controllers\Guru\SiswaController;
use App\Http\Controllers\Guru\StatusNilaiController;
use App\Http\Controllers\Guru\TKAController;
use App\Http\Controllers\Guru\TkaInovasiController;
use App\Http\Controllers\Guru\WaliKelasController;
use App\Http\Controllers\Guru\WaliKelasParityController;
use App\Http\Controllers\Tka\KesiapanController;
use App\Http\Controllers\Tka\TkaDayaSerapController;
use Illuminate\Support\Facades\Route;

// ==================== GURU ROUTES ====================
Route::middleware(['auth', 'role:guru', 'force.password.change', 'mfa.setup', 'school.context', 'menu.telemetry'])->prefix('guru')->name('guru.')->group(function () {
    // Dasbor
    Route::get('/dashboard', [GuruDashboard::class, 'index'])->name('dashboard');

    // Data Siswa
    Route::resource('siswa', SiswaController::class)->except(['show']);
    Route::get('/siswa/unduh/csv', [SiswaController::class, 'unduh'])->name('siswa.unduh');
    Route::post('/siswa/impor', [SiswaController::class, 'impor'])->name('siswa.impor');
    Route::get('/siswa/pungut', [SiswaController::class, 'pungut'])->name('siswa.pungut');
    Route::get('/siswa/pungut/kelas', [SiswaController::class, 'getKelasSiswa'])->name('siswa.pungut.kelas');
    Route::post('/siswa/pungut/simpan', [SiswaController::class, 'simpanPungut'])->name('siswa.pungut.simpan');

    // Materi Ajar
    Route::resource('materi', MateriController::class);

    // E-Learning / Kelas Digital
    Route::prefix('kelas-digital')->name('kelas-digital.')->group(function () {
        Route::get('/', [KelasDigitalController::class, 'index'])->name('index');
        Route::get('/create', [KelasDigitalController::class, 'create'])->name('create');
        Route::post('/', [KelasDigitalController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::get('/{kelasDigital}', [KelasDigitalController::class, 'show'])->name('show');
        Route::get('/{kelasDigital}/edit', [KelasDigitalController::class, 'edit'])->name('edit');
        Route::put('/{kelasDigital}', [KelasDigitalController::class, 'update'])->middleware('throttle:30,1')->name('update');
        Route::delete('/{kelasDigital}', [KelasDigitalController::class, 'destroy'])->middleware('throttle:30,1')->name('destroy');

        Route::post('/{kelasDigital}/modul', [KelasDigitalController::class, 'storeModul'])->middleware('throttle:30,1')->name('modul.store');
        Route::delete('/{kelasDigital}/modul/{modul}', [KelasDigitalController::class, 'destroyModul'])->middleware('throttle:30,1')->name('modul.destroy');

        Route::post('/{kelasDigital}/modul/{modul}/pertemuan', [KelasDigitalController::class, 'storePertemuan'])->middleware('throttle:30,1')->name('pertemuan.store');
        Route::delete('/{kelasDigital}/pertemuan/{pertemuan}', [KelasDigitalController::class, 'destroyPertemuan'])->middleware('throttle:30,1')->name('pertemuan.destroy');

        Route::post('/{kelasDigital}/pertemuan/{pertemuan}/item', [KelasDigitalController::class, 'storeItem'])->middleware('throttle:30,1')->name('item.store');
        Route::delete('/{kelasDigital}/item/{item}', [KelasDigitalController::class, 'destroyItem'])->middleware('throttle:30,1')->name('item.destroy');
        Route::get('/{kelasDigital}/item/{item}/unduh', [KelasDigitalController::class, 'downloadItem'])->name('item.download');

        Route::post('/{kelasDigital}/pertemuan/{pertemuan}/tugas', [KelasDigitalController::class, 'storeTugas'])->middleware('throttle:30,1')->name('tugas.store');
        Route::delete('/{kelasDigital}/tugas/{tugas}', [KelasDigitalController::class, 'destroyTugas'])->middleware('throttle:30,1')->name('tugas.destroy');
        Route::get('/{kelasDigital}/tugas/{tugas}/lampiran', [KelasDigitalController::class, 'downloadLampiranTugas'])->name('tugas.download');
        Route::get('/{kelasDigital}/tugas/{tugas}/pengumpulan', [KelasDigitalController::class, 'daftarPengumpulan'])->name('tugas.pengumpulan');
        Route::post('/{kelasDigital}/tugas/{tugas}/pengumpulan/{pengumpulan}/nilai', [KelasDigitalController::class, 'nilaiPengumpulan'])->middleware('throttle:60,1')->name('tugas.nilai');
        Route::get('/{kelasDigital}/pengumpulan/{pengumpulan}/unduh', [KelasDigitalController::class, 'downloadPengumpulan'])->name('pengumpulan.download');
    });

    // Pembelajaran Mendalam (Fase 1: Alokasi Waktu, CP, TP, ATP, Buku Paket SIBI, KKTP)
    Route::prefix('pembelajaran-mendalam')->name('pm.')->group(function () {
        // Konteks Aktif Persisten (Tahun Ajaran · Semester · Kelas) — tetap terbuka agar guru dapat meninjau arsip.
        Route::post('/konteks', [AlokasiWaktuController::class, 'simpanKonteks'])->middleware('throttle:60,1')->name('konteks.simpan');

        // Tanda Tangan Digital Guru (untuk cetakan PDF perangkat ajar)
        Route::get('/tanda-tangan', [TandaTanganController::class, 'index'])->name('ttd.index');
        Route::post('/tanda-tangan', [TandaTanganController::class, 'store'])->middleware('throttle:20,1')->name('ttd.store');
        Route::delete('/tanda-tangan', [TandaTanganController::class, 'hapus'])->middleware('throttle:20,1')->name('ttd.hapus');

        Route::middleware('semester.open')->group(function () {
            // Alokasi Waktu
        Route::get('/alokasi', [AlokasiWaktuController::class, 'index'])->name('alokasi.index');
        Route::post('/alokasi', [AlokasiWaktuController::class, 'store'])->middleware('throttle:30,1')->name('alokasi.store');
        Route::post('/alokasi/standar', [AlokasiWaktuController::class, 'isiStandar'])->middleware('throttle:15,1')->name('alokasi.standar');
        Route::get('/alokasi/cetak-pdf', [AlokasiWaktuController::class, 'cetakPdf'])->name('alokasi.pdf');

        // Capaian Pembelajaran (CP)
        Route::get('/cp', [CpController::class, 'index'])->name('cp.index');
        Route::post('/cp', [CpController::class, 'store'])->middleware('throttle:30,1')->name('cp.store');
        Route::put('/cp/{cp}', [CpController::class, 'update'])->middleware('throttle:30,1')->name('cp.update');
        Route::delete('/cp/{cp}', [CpController::class, 'destroy'])->middleware('throttle:30,1')->name('cp.destroy');
        Route::post('/cp/ai', [CpController::class, 'aiGenerate'])->middleware('throttle:15,1')->name('cp.ai');
        Route::post('/cp/standar-bskap', [CpController::class, 'muatStandarBskap'])->middleware('throttle:15,1')->name('cp.standar');
        Route::post('/cp/import-excel', [CpController::class, 'importExcel'])->middleware('throttle:15,1')->name('cp.import');
        Route::get('/cp/export-excel', [CpController::class, 'exportExcel'])->name('cp.excel');
        Route::get('/cp/cetak-pdf', [CpController::class, 'cetakPdf'])->name('cp.pdf');

        // Tujuan Pembelajaran (TP)
        Route::get('/tp', [PmTpController::class, 'index'])->name('tp.index');
        Route::post('/tp', [PmTpController::class, 'store'])->middleware('throttle:30,1')->name('tp.store');
        Route::put('/tp/{tp}', [PmTpController::class, 'update'])->middleware('throttle:30,1')->name('tp.update');
        Route::delete('/tp/{tp}', [PmTpController::class, 'destroy'])->middleware('throttle:30,1')->name('tp.destroy');
        Route::post('/tp/ai', [PmTpController::class, 'aiGenerate'])->middleware('throttle:15,1')->name('tp.ai');
        Route::post('/tp/import-excel', [PmTpController::class, 'importExcel'])->middleware('throttle:15,1')->name('tp.import');
        Route::post('/tp/sinkron-erapor', [PmTpController::class, 'sinkronErapor'])->middleware('throttle:15,1')->name('tp.sinkron-erapor');
        Route::get('/tp/export-excel', [PmTpController::class, 'exportExcel'])->name('tp.excel');
        Route::get('/tp/cetak-pdf', [PmTpController::class, 'cetakPdf'])->name('tp.pdf');

        // Alur Tujuan Pembelajaran (ATP)
        Route::get('/atp', [AtpController::class, 'index'])->name('atp.index');
        Route::post('/atp', [AtpController::class, 'simpanAlur'])->middleware('throttle:30,1')->name('atp.simpan');
        Route::post('/atp/ai', [AtpController::class, 'aiGenerate'])->middleware('throttle:15,1')->name('atp.ai');
        Route::get('/atp/cetak-pdf', [AtpController::class, 'cetakPdf'])->name('atp.pdf');

        // Buku Paket (SIBI)
        Route::get('/buku-paket', [BukuPaketController::class, 'index'])->name('buku-paket.index');
        Route::post('/buku-paket', [BukuPaketController::class, 'store'])->middleware('throttle:30,1')->name('buku-paket.store');
        Route::post('/buku-paket/ai', [BukuPaketController::class, 'aiGenerate'])->middleware('throttle:15,1')->name('buku-paket.ai');

        // KKTP
        Route::get('/kktp', [KktpController::class, 'index'])->name('kktp.index');
        Route::post('/kktp/interval', [KktpController::class, 'simpanInterval'])->middleware('throttle:30,1')->name('kktp.interval');
        Route::post('/kktp/item', [KktpController::class, 'simpanItem'])->middleware('throttle:30,1')->name('kktp.item');
        Route::get('/kktp/export-excel', [KktpController::class, 'exportExcel'])->name('kktp.excel');
        Route::get('/kktp/cetak-pdf', [KktpController::class, 'cetakPdf'])->name('kktp.pdf');

        // Fase 2: Kalender Pendidikan & Hari Libur
        Route::get('/kalender', [KalenderController::class, 'index'])->name('kalender.index');
        Route::post('/kalender', [KalenderController::class, 'simpanKalender'])->middleware('throttle:30,1')->name('kalender.simpan');
        Route::post('/kalender/default', [KalenderController::class, 'isiDefault'])->middleware('throttle:15,1')->name('kalender.default');
        Route::post('/kalender/libur', [KalenderController::class, 'storeLibur'])->middleware('throttle:30,1')->name('kalender.libur.store');
        Route::delete('/kalender/libur/{libur}', [KalenderController::class, 'destroyLibur'])->middleware('throttle:30,1')->name('kalender.libur.destroy');

        // Fase 2: Program Tahunan (Prota)
        Route::get('/prota', [ProtaController::class, 'index'])->name('prota.index');
        Route::post('/prota', [ProtaController::class, 'store'])->middleware('throttle:30,1')->name('prota.store');
        Route::post('/prota/ambil-atp', [ProtaController::class, 'ambilDariAtp'])->middleware('throttle:15,1')->name('prota.ambil-atp');
        Route::post('/prota/ai', [ProtaController::class, 'aiGenerate'])->middleware('throttle:15,1')->name('prota.ai');
        Route::get('/prota/cetak-pdf', [ProtaController::class, 'cetakPdf'])->name('prota.pdf');

        // Fase 2: Program Semester (Prosem Matriks)
        Route::get('/prosem', [ProsemController::class, 'index'])->name('prosem.index');
        Route::post('/prosem/susun', [ProsemController::class, 'susunOtomatis'])->middleware('throttle:15,1')->name('prosem.susun');
        Route::post('/prosem', [ProsemController::class, 'storeBaris'])->middleware('throttle:30,1')->name('prosem.store');
        Route::delete('/prosem/{prosem}', [ProsemController::class, 'destroyBaris'])->middleware('throttle:30,1')->name('prosem.destroy');
        Route::get('/prosem/cetak-pdf', [ProsemController::class, 'cetakPdf'])->name('prosem.pdf');

        // Fase 3 & Sprint 3: Generator Batch (Jadwal + Pratinjau + Bundel 1 Semester) + Bantuan AI RPM & Jurnal
        Route::get('/generate', [GeneratorBatchController::class, 'index'])->name('generate.index');
        Route::post('/generate/pratinjau', [GeneratorBatchController::class, 'pratinjau'])->middleware('throttle:30,1')->name('generate.pratinjau');
        Route::post('/generate/batch', [GeneratorBatchController::class, 'generateBatch'])->middleware('throttle:15,1')->name('generate.batch');
        Route::post('/generate/rpm-ai', [GeneratorBatchController::class, 'generateRpmAi'])->middleware('throttle:15,1')->name('generate.rpm-ai');
        Route::post('/generate/jurnal-ai', [GeneratorBatchController::class, 'generateJurnalAi'])->middleware('throttle:15,1')->name('generate.jurnal-ai');
        Route::get('/bundel-pdf', [GeneratorBatchController::class, 'cetakBundelSemesterPdf'])->name('bundel.pdf');

        // Fase 3: Kokurikuler Pembelajaran Mendalam
        Route::get('/kokurikuler', [KokurikulerPmController::class, 'index'])->name('kokurikuler.index');
        Route::post('/kokurikuler', [KokurikulerPmController::class, 'store'])->middleware('throttle:30,1')->name('kokurikuler.store');
        Route::put('/kokurikuler/{kokurikuler}', [KokurikulerPmController::class, 'update'])->middleware('throttle:30,1')->name('kokurikuler.update');
        Route::delete('/kokurikuler/{kokurikuler}', [KokurikulerPmController::class, 'destroy'])->middleware('throttle:30,1')->name('kokurikuler.destroy');
        Route::post('/kokurikuler/ai', [KokurikulerPmController::class, 'aiGenerate'])->middleware('throttle:15,1')->name('kokurikuler.ai');
        Route::get('/kokurikuler/export-excel', [KokurikulerPmController::class, 'exportExcel'])->name('kokurikuler.excel');
        Route::get('/kokurikuler/cetak-pdf', [KokurikulerPmController::class, 'cetakPdf'])->name('kokurikuler.pdf');
        });
    });

    // Perangkat Ajar (CP, TP, ATP, Prota, Promes, Modul Ajar/RPP, KKM/KKTP) & Jurnal Mengajar — Gelombang 6
    Route::prefix('perangkat')->name('perangkat.')->middleware('semester.open')->group(function () {
        Route::get('/jurnal', [PerangkatController::class, 'jurnalIndex'])->name('jurnal.index');
        Route::post('/jurnal', [PerangkatController::class, 'jurnalStore'])->middleware('throttle:30,1')->name('jurnal.store');
        Route::delete('/jurnal/{jurnal}', [PerangkatController::class, 'jurnalDestroy'])->middleware('throttle:30,1')->name('jurnal.destroy');
        Route::get('/jurnal/cetak-pdf', [PerangkatController::class, 'jurnalCetakPdf'])->name('jurnal.pdf');

        Route::get('/', [PerangkatController::class, 'index'])->name('index');
        Route::get('/buat', [PerangkatController::class, 'create'])->name('create');
        Route::post('/', [PerangkatController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::get('/{perangkat}', [PerangkatController::class, 'show'])->name('show');
        Route::get('/{perangkat}/ubah', [PerangkatController::class, 'edit'])->name('edit');
        Route::put('/{perangkat}', [PerangkatController::class, 'update'])->middleware('throttle:30,1')->name('update');
        Route::delete('/{perangkat}', [PerangkatController::class, 'destroy'])->middleware('throttle:30,1')->name('destroy');
        Route::get('/{perangkat}/cetak-pdf', [PerangkatController::class, 'cetakPdf'])->name('pdf');
        Route::get('/{perangkat}/lampiran', [PerangkatController::class, 'downloadLampiran'])->name('lampiran');
    });

    // Kuis & Soal
    Route::resource('kuis', KuisController::class)->except(['show']);
    Route::post('/kuis/{kuis}/toggle', [KuisController::class, 'toggle'])->name('kuis.toggle');
    Route::get('/kuis/{kuis}/hasil', [KuisController::class, 'hasil'])->name('kuis.hasil');

    // Input Nilai Cepat
    Route::get('/input-nilai', [InputNilaiController::class, 'index'])->name('input-nilai.index');
    Route::get('/input-nilai/data', [InputNilaiController::class, 'getNilai'])->name('input-nilai.data');
    Route::post('/input-nilai/simpan', [InputNilaiController::class, 'simpanNilai'])->middleware('throttle:60,1')->name('input-nilai.simpan');
    Route::post('/input-nilai/paste', [InputNilaiController::class, 'pasteFromExcel'])->middleware('throttle:30,1')->name('input-nilai.paste');

    // Input Nilai e-Rapor
    Route::get('/nilai-erapor', [NilaiErapotController::class, 'index'])->name('nilai-erapor.index');
    Route::post('/nilai-erapor/simpan', [NilaiErapotController::class, 'simpan'])->middleware('throttle:60,1')->name('nilai-erapor.simpan');
    Route::post('/nilai-erapor/auto-save', [NilaiErapotController::class, 'autoSave'])->middleware('throttle:120,1')->name('nilai-erapor.auto-save');
    Route::get('/nilai-erapor/deskripsi/{siswaId}', [NilaiErapotController::class, 'deskripsi'])->name('nilai-erapor.deskripsi');
    Route::get('/nilai-erapor/template', [ImportErapotController::class, 'downloadTemplate'])->name('nilai-erapor.template');
    Route::post('/nilai-erapor/import', [ImportErapotController::class, 'import'])->middleware('throttle:15,1')->name('nilai-erapor.import');
    Route::get('/nilai-erapor/export', [ImportErapotController::class, 'export'])->name('nilai-erapor.export');

    // Generate e-Rapor (PDF & Excel)
    Route::prefix('erapor')->name('erapor.')->middleware('tenant.feature:erapor')->group(function () {
        Route::get('/', [ErapotGeneratorController::class, 'index'])->name('index');
        Route::get('/pdf/{siswa}', [ErapotGeneratorController::class, 'generatePdf'])->name('pdf');
        Route::post('/pdf-bulk', [ErapotGeneratorController::class, 'generateBulkPdf'])->middleware('throttle:15,1')->name('pdf-bulk');
        Route::get('/excel', [ErapotGeneratorController::class, 'exportExcel'])->name('excel');
    });

    // Profil Lulusan
    Route::resource('dimensi', DimensiController::class)->only(['index', 'store', 'destroy'])->middleware('semester.open');

    // Daftar Nilai
    Route::resource('nilai', NilaiController::class)->except(['show']);

    // Pengajuan orang tua diverifikasi wali kelas, tidak otomatis mengubah presensi.
    Route::get('/kehadiran/izin', [IzinPresensiController::class, 'index'])->name('kehadiran.izin.index');
    Route::post('/kehadiran/izin/{izin}/review', [IzinPresensiController::class, 'review'])->middleware(['semester.open', 'throttle:30,1'])->name('kehadiran.izin.review');

    // Kehadiran harian dan catatan tambahan mapel melalui QR.
    Route::get('/kehadiran/jadwal/{jadwal}', [KehadiranController::class, 'jadwal'])->name('kehadiran.jadwal');
    Route::get('/kehadiran/jadwal/{jadwal}/kartu-kelas', [KehadiranController::class, 'cetakKartuKelas'])->name('kehadiran.kartu-kelas');
    Route::post('/kehadiran/jadwal/{jadwal}/scan', [KehadiranController::class, 'scan'])->middleware(['semester.open', 'throttle:120,1'])->name('kehadiran.scan');
    Route::post('/kehadiran/jadwal/{jadwal}/tandai-semua', [KehadiranController::class, 'tandaiSemuaHadir'])->middleware('semester.open')->name('kehadiran.tandai-semua');
    Route::post('/kehadiran/jadwal/{jadwal}/siswa/{siswa}/status', [KehadiranController::class, 'setStatus'])->middleware(['semester.open', 'throttle:120,1'])->name('kehadiran.status');
    Route::resource('kehadiran', KehadiranController::class)->only(['index', 'store', 'destroy'])->middleware('semester.open');

    // Catatan Siswa
    Route::resource('catatan', CatatanController::class)->only(['index', 'store', 'destroy']);

    // Laporan & Rapor
    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    Route::get('/laporan/pdf', [LaporanController::class, 'pdf'])->name('laporan.pdf');

    // Pengaturan
    Route::get('/pengaturan', [PengaturanController::class, 'index'])->name('pengaturan.index');
    Route::post('/pengaturan', [PengaturanController::class, 'update'])->name('pengaturan.update');

    // Kesiapan TKA & Inovasi Kognitif
    Route::get('/tka', [TKAController::class, 'index'])->name('tka.index');
    Route::get('/tka/analisis', [TKAController::class, 'analysis'])->name('tka.analysis');
    Route::get('/tka/kognitif', [TkaInovasiController::class, 'kognitifIndex'])->name('tka.kognitif.index');
    Route::get('/tka/kognitif/{siswaUuid}', [TkaInovasiController::class, 'kognitifShow'])->name('tka.kognitif.show');
    Route::post('/tka/rekomendasi/generate', [TkaInovasiController::class, 'generateRekomendasi'])->name('tka.rekomendasi.generate');
    Route::post('/tka/rekomendasi/{recommendation}', [TkaInovasiController::class, 'updateRekomendasi'])->name('tka.rekomendasi.update');
    Route::get('/tka/integrasi-erapor', [TkaInovasiController::class, 'integrasiErapor'])->name('tka.integrasi-erapor.index');
    Route::post('/tka/integrasi-erapor/sync', [TkaInovasiController::class, 'syncErapor'])->middleware('throttle:30,1')->name('tka.integrasi-erapor.sync');
    Route::get('/tka/laporan-kelas', [TkaInovasiController::class, 'laporanKelas'])->name('tka.laporan-kelas.index');
    Route::get('/tka/daya-serap', [TkaDayaSerapController::class, 'index'])->name('tka.daya-serap.index');
    Route::get('/tka/daya-serap/ekspor', [TkaDayaSerapController::class, 'exportCsv'])->name('tka.daya-serap.export');
    Route::get('/tka/{id}', [TKAController::class, 'show'])->name('tka.show');
    Route::post('/tka', [TKAController::class, 'store'])->name('tka.store');

    // Pemantauan Kesiapan Siswa Menghadapi TKA Kementerian (kelas 4 → 5 → 6)
    Route::prefix('tka-kesiapan')->name('tka-kesiapan.')->middleware('tenant.feature:cbt')->group(function () {
        Route::get('/', [KesiapanController::class, 'index'])->name('index');
        Route::get('/ekspor', [KesiapanController::class, 'ekspor'])->name('ekspor');
        Route::get('/siswa/{uuid}', [KesiapanController::class, 'siswa'])->name('siswa');
        Route::post('/siswa/{uuid}/susun', [KesiapanController::class, 'susun'])->middleware('throttle:30,1')->name('susun');
        Route::patch('/tindak-lanjut/{tindakLanjut}', [KesiapanController::class, 'perbarui'])->middleware('throttle:60,1')->name('perbarui');
    });

    // Analisis Belajar
    Route::get('/analisis', [AnalisisController::class, 'index'])->name('analisis.index');
    Route::get('/analisis/{siswaId}', [AnalisisController::class, 'detail'])->name('analisis.detail');

    // 7 Kebiasaan dari Orang Tua
    Route::get('/kebiasaan', [GuruKebiasaanController::class, 'index'])->name('kebiasaan.index');
    Route::get('/kebiasaan/{id}', [GuruKebiasaanController::class, 'show'])->name('kebiasaan.show');

    // Google Sheet Integration
    Route::get('/integrasi', [IntegrasiController::class, 'index'])->name('integrasi.index');
    Route::post('/integrasi/connect', [IntegrasiController::class, 'connect'])->name('integrasi.connect');
    Route::post('/integrasi/disconnect', [IntegrasiController::class, 'disconnect'])->name('integrasi.disconnect');
    Route::post('/integrasi/update-settings', [IntegrasiController::class, 'updateSettings'])->name('integrasi.update-settings');
    Route::post('/integrasi/full-sync', [IntegrasiController::class, 'fullSync'])->middleware('throttle:5,1')->name('integrasi.full-sync');

    // Tujuan Pembelajaran (TP), Projek P5, Cek Penilaian & Menu Wali Kelas (e-Rapor SD 2025.1)
    Route::get('/tujuan-pembelajaran', [WaliKelasController::class, 'tujuanPembelajaran'])->name('tp.index');
    Route::post('/tujuan-pembelajaran', [WaliKelasController::class, 'simpanTujuanPembelajaran'])->middleware(['semester.open', 'throttle:30,1'])->name('tp.store');
    Route::delete('/tujuan-pembelajaran/{id}', [WaliKelasController::class, 'hapusTujuanPembelajaran'])->middleware(['semester.open', 'throttle:30,1'])->name('tp.destroy');

    Route::get('/p5', [WaliKelasController::class, 'p5Index'])->name('p5.index');
    Route::post('/p5', [WaliKelasController::class, 'p5Simpan'])->middleware(['semester.open', 'throttle:30,1'])->name('p5.simpan');

    Route::get('/cek-penilaian', [WaliKelasController::class, 'cekPenilaian'])->name('cek-penilaian.index');

    // Parity e-Rapor SD 2025.1: kirim nilai guru mapel ke wali kelas
    Route::middleware('tenant.feature:erapor')->group(function () {
        Route::get('/status-nilai', [StatusNilaiController::class, 'index'])->name('status-nilai.index');
        Route::post('/status-nilai/kirim', [StatusNilaiController::class, 'kirim'])->middleware(['semester.open', 'throttle:30,1'])->name('status-nilai.kirim');
        Route::post('/status-nilai/batal', [StatusNilaiController::class, 'batal'])->middleware(['semester.open', 'throttle:30,1'])->name('status-nilai.batal');

        Route::get('/walas/catatan-sikap', [WaliKelasParityController::class, 'catatanSikap'])->name('walas.catatan-sikap');
        Route::post('/walas/catatan-sikap', [WaliKelasParityController::class, 'simpanCatatanSikap'])->middleware(['semester.open', 'throttle:30,1'])->name('walas.catatan-sikap.simpan');
    });

    Route::prefix('walas')->name('walas.')->middleware(['tenant.feature:erapor', 'semester.open'])->group(function () {
        Route::get('/ekskul', [WaliKelasController::class, 'ekskul'])->name('ekskul');
        Route::post('/ekskul', [WaliKelasController::class, 'simpanEkskul'])->middleware('throttle:30,1')->name('ekskul.simpan');
        Route::get('/naik-kelas', [WaliKelasController::class, 'naikKelas'])->name('naik-kelas');
        Route::post('/naik-kelas', [WaliKelasController::class, 'simpanNaikKelas'])->middleware('throttle:30,1')->name('naik-kelas.simpan');
        Route::get('/status-penilaian', [WaliKelasController::class, 'statusPenilaianKelas'])->name('status-penilaian');
        Route::get('/leger', [WaliKelasController::class, 'legerKelas'])->name('leger');
        Route::get('/rapor-p5/{siswa}', [WaliKelasController::class, 'raporP5'])->name('rapor-p5');
        Route::get('/transkrip', [WaliKelasController::class, 'transkripIndex'])->name('transkrip');
        Route::post('/transkrip/{siswa}', [WaliKelasController::class, 'transkripSimpan'])->middleware('throttle:30,1')->name('transkrip.simpan');
        Route::get('/transkrip/{siswa}/cetak', [WaliKelasController::class, 'transkripCetak'])->name('transkrip.cetak');
    });
});
