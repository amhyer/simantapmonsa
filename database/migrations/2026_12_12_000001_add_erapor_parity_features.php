<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fondasi parity e-Rapor SD 2025.1 untuk SIMANTAP.
 *
 * P0: catatan wali per semester, sikap P3, status kirim nilai, TTD wali kelas.
 * P1: referensi P5 (target capaian, projek, kelompok, nilai sub-elemen),
 *     dimensi kegiatan kokurikuler + nilai kokurikuler, sub-pembelajaran.
 * P2: kelulusan/SKL, preferensi tema tampilan.
 *
 * Semua tabel baru membawa tenant_id agar konsisten dengan modul Tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------- P0 ----------
        if (! Schema::hasTable('catatan_wali')) {
            Schema::create('catatan_wali', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
                $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
                $table->string('semester', 10)->default('Ganjil');
                $table->string('tahun_ajaran', 9);
                $table->text('catatan')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['siswa_id', 'semester', 'tahun_ajaran'], 'catatan_wali_periode_unique');
            });
        }

        if (! Schema::hasTable('sikap_siswa')) {
            Schema::create('sikap_siswa', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
                $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
                $table->string('semester', 10)->default('Ganjil');
                $table->string('tahun_ajaran', 9);
                $table->string('spiritual_predikat', 30)->nullable();
                $table->text('spiritual_deskripsi')->nullable();
                $table->string('sosial_predikat', 30)->nullable();
                $table->text('sosial_deskripsi')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['siswa_id', 'semester', 'tahun_ajaran'], 'sikap_siswa_periode_unique');
            });
        }

        if (! Schema::hasTable('status_nilai')) {
            Schema::create('status_nilai', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
                $table->unsignedBigInteger('guru_id')->index();
                $table->string('mata_pelajaran', 120);
                $table->string('kelas', 50);
                $table->string('semester', 10)->default('Ganjil');
                $table->string('tahun_ajaran', 9);
                $table->string('status', 20)->default('draft'); // draft | terkirim
                $table->timestamp('terkirim_at')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(
                    ['guru_id', 'mata_pelajaran', 'kelas', 'semester', 'tahun_ajaran'],
                    'status_nilai_guru_mapel_kelas_unique'
                );
            });
        }

        if (! Schema::hasColumn('users', 'ttd_wali')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('ttd_wali')->nullable();
            });
        }

        // ---------- P1: P5 ----------
        if (! Schema::hasTable('p5_target_capaian')) {
            Schema::create('p5_target_capaian', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
                $table->string('dimensi', 150);
                $table->string('elemen', 150)->nullable();
                $table->string('sub_elemen', 200)->nullable();
                $table->string('fase', 4);
                $table->text('capaian')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index(['dimensi', 'fase'], 'p5_target_dimensi_fase_index');
            });
        }

        if (Schema::hasTable('p5_projek')) {
            Schema::table('p5_projek', function (Blueprint $table) {
                if (! Schema::hasColumn('p5_projek', 'nomor')) {
                    $table->unsignedSmallInteger('nomor')->nullable();
                }
                if (! Schema::hasColumn('p5_projek', 'fase')) {
                    $table->string('fase', 4)->nullable();
                }
                if (! Schema::hasColumn('p5_projek', 'tenant_id')) {
                    $table->unsignedBigInteger('tenant_id')->nullable()->index();
                }
            });
        }

        if (! Schema::hasTable('p5_projek_capaian')) {
            Schema::create('p5_projek_capaian', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
                $table->foreignId('projek_id')->constrained('p5_projek')->cascadeOnDelete();
                $table->foreignId('target_capaian_id')->constrained('p5_target_capaian')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['projek_id', 'target_capaian_id'], 'p5_projek_capaian_unique');
            });
        }

        if (! Schema::hasTable('p5_kelompok')) {
            Schema::create('p5_kelompok', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
                $table->string('nama', 150);
                $table->string('tingkat', 10)->nullable();
                $table->string('fase', 4)->nullable();
                $table->unsignedBigInteger('koordinator_id')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('p5_kelompok_anggota')) {
            Schema::create('p5_kelompok_anggota', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kelompok_id')->constrained('p5_kelompok')->cascadeOnDelete();
                $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['kelompok_id', 'siswa_id'], 'p5_kelompok_anggota_unique');
            });
        }

        if (! Schema::hasTable('p5_nilai_subelemen')) {
            Schema::create('p5_nilai_subelemen', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
                $table->foreignId('projek_id')->constrained('p5_projek')->cascadeOnDelete();
                $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
                $table->foreignId('target_capaian_id')->constrained('p5_target_capaian')->cascadeOnDelete();
                $table->string('predikat', 10)->default('BSH'); // BB | MB | BSH | SB
                $table->text('deskripsi')->nullable();
                $table->string('semester', 10)->default('Ganjil');
                $table->string('tahun_ajaran', 9);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(
                    ['projek_id', 'siswa_id', 'target_capaian_id', 'semester', 'tahun_ajaran'],
                    'p5_nilai_subelemen_unique'
                );
            });
        }

        // ---------- P1: Kokurikuler ----------
        if (Schema::hasTable('kegiatan_kokurikuler') && ! Schema::hasColumn('kegiatan_kokurikuler', 'koordinator_id')) {
            Schema::table('kegiatan_kokurikuler', function (Blueprint $table) {
                $table->unsignedBigInteger('koordinator_id')->nullable()->index();
            });
        }

        if (! Schema::hasTable('kegiatan_kokurikuler_dimensi')) {
            Schema::create('kegiatan_kokurikuler_dimensi', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kegiatan_id')->constrained('kegiatan_kokurikuler')->cascadeOnDelete();
                $table->string('dimensi', 150);
                $table->string('elemen', 150)->nullable();
                $table->string('sub_elemen', 200)->nullable();
                $table->timestamps();

                $table->unique(['kegiatan_id', 'dimensi', 'elemen'], 'kegiatan_dimensi_unique');
            });
        }

        if (! Schema::hasTable('nilai_kokurikuler')) {
            Schema::create('nilai_kokurikuler', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
                $table->foreignId('kegiatan_id')->constrained('kegiatan_kokurikuler')->cascadeOnDelete();
                $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
                $table->string('predikat', 10)->default('BSH');
                $table->text('deskripsi')->nullable();
                $table->string('semester', 10)->default('Ganjil');
                $table->string('tahun_ajaran', 9);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['kegiatan_id', 'siswa_id', 'semester', 'tahun_ajaran'], 'nilai_kokurikuler_unique');
            });
        }

        // ---------- P1: Sub-pembelajaran ----------
        if (Schema::hasTable('jadwal_pelajaran') && ! Schema::hasColumn('jadwal_pelajaran', 'parent_id')) {
            Schema::table('jadwal_pelajaran', function (Blueprint $table) {
                $table->unsignedBigInteger('parent_id')->nullable()->index();
            });
        }

        // ---------- P2: Kelulusan & SKL ----------
        if (! Schema::hasTable('kelulusan')) {
            Schema::create('kelulusan', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
                $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
                $table->string('tahun_ajaran', 9);
                $table->boolean('lulus')->default(true);
                $table->string('nomor_skl', 100)->nullable();
                $table->date('tanggal_skl')->nullable();
                $table->string('catatan', 500)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['siswa_id', 'tahun_ajaran'], 'kelulusan_siswa_tahun_unique');
            });
        }

        // ---------- P2: Tema tampilan ----------
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'tema')) {
                    $table->string('tema', 20)->default('terang');
                }
                if (! Schema::hasColumn('users', 'warna_header')) {
                    $table->string('warna_header', 7)->nullable();
                }
                if (! Schema::hasColumn('users', 'warna_menu')) {
                    $table->string('warna_menu', 7)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                foreach (['tema', 'warna_header', 'warna_menu', 'ttd_wali'] as $kolom) {
                    if (Schema::hasColumn('users', $kolom)) {
                        $table->dropColumn($kolom);
                    }
                }
            });
        }

        Schema::dropIfExists('kelulusan');
        Schema::dropIfExists('nilai_kokurikuler');
        Schema::dropIfExists('kegiatan_kokurikuler_dimensi');
        Schema::dropIfExists('p5_nilai_subelemen');
        Schema::dropIfExists('p5_kelompok_anggota');
        Schema::dropIfExists('p5_kelompok');
        Schema::dropIfExists('p5_projek_capaian');
        Schema::dropIfExists('p5_target_capaian');
        Schema::dropIfExists('status_nilai');
        Schema::dropIfExists('sikap_siswa');
        Schema::dropIfExists('catatan_wali');
    }
};
