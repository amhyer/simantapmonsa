<?php

namespace Tests\Feature;

use App\Models\MataPelajaran;
use App\Models\Siswa;
use App\Models\Tryout\Category;
use App\Models\Tryout\Package;
use App\Models\Tryout\Result;
use App\Models\Tryout\Session as TryoutSession;
use App\Models\Tryout\StudentAnswer;
use App\Models\Tryout\Subject;
use App\Models\Tryout\TryoutQuestion;
use App\Models\Tryout\TryoutQuestionOption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TryoutItemAnalysisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['simantap.cbt_enabled' => true]);
    }

    public function test_guru_can_view_item_analysis_with_difficulty_discrimination_and_distribution(): void
    {
        $guru = User::factory()->create(['peran' => 'guru', 'aktif' => true]);
        $mapel = MataPelajaran::create([
            'kode' => 'MTK-AN',
            'nama' => 'Matematika Analisis',
            'aktif' => true,
        ]);
        $category = Category::create([
            'nama_kategori' => 'Kategori Analisis',
            'aktif' => true,
        ]);
        $package = Package::create([
            'category_id' => $category->id,
            'kode_paket' => 'PKT-AN-1',
            'nama_paket' => 'Paket Analisis 1',
            'jenjang' => 'SD',
            'tahun_paket' => 2026,
            'jumlah_mapel' => 1,
            'durasi_total_menit' => 60,
            'passing_grade' => 70,
            'guru_id' => $guru->id,
            'aktif' => true,
        ]);
        $subject = Subject::create([
            'package_id' => $package->id,
            'mata_pelajaran_id' => $mapel->id,
            'urutan' => 1,
            'durasi_menit' => 60,
            'jumlah_soal' => 1,
        ]);
        $question = TryoutQuestion::create([
            'tryout_subject_id' => $subject->id,
            'urutan' => 1,
            'tipe_soal' => 'pilihan_ganda',
            'pertanyaan' => 'Berapakah hasil 2 + 3?',
            'poin' => 10,
            'aktif' => true,
        ]);
        TryoutQuestionOption::create(['question_id' => $question->id, 'huruf' => 'A', 'isi_opsi' => '5', 'adalah_benar' => true]);
        TryoutQuestionOption::create(['question_id' => $question->id, 'huruf' => 'B', 'isi_opsi' => '4', 'adalah_benar' => false]);

        $session = TryoutSession::create([
            'package_id' => $package->id,
            'guru_id' => $guru->id,
            'kode_sesi' => 'SES-AN-1',
            'nama_sesi' => 'Sesi Analisis 1',
            'tanggal_mulai' => now()->subHour(),
            'tanggal_selesai' => now()->addHour(),
            'durasi_menit' => 60,
            'status' => 'completed',
        ]);

        // 4 peserta selesai: 2 atas benar (nilai 90, 80), 2 bawah salah (nilai 40, 30)
        $scores = [90, 80, 40, 30];
        foreach ($scores as $idx => $score) {
            $siswa = Siswa::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guru->id,
                'nama_guru' => $guru->nama_lengkap,
                'nis' => 'AN-'.($idx + 1),
                'nama_peserta_didik' => 'Siswa Analisis '.($idx + 1),
                'kelas' => '6A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);
            Result::create([
                'tryout_session_id' => $session->id,
                'siswa_id' => $siswa->id,
                'attempt_number' => 1,
                'nilai_total' => $score,
                'nilai_maksimal' => 100,
                'persentase' => $score,
                'lulus' => $score >= 70,
                'detail_nilai_mapel' => [],
                'waktu_mulai' => now()->subMinutes(30),
                'waktu_selesai' => now()->subMinutes(5),
                'durasi_total_detik' => 1500,
            ]);
            $isCorrect = $idx < 2;
            StudentAnswer::create([
                'tryout_session_id' => $session->id,
                'tryout_subject_id' => $subject->id,
                'siswa_id' => $siswa->id,
                'question_id' => $question->id,
                'jawaban' => $isCorrect ? 'A' : 'B',
                'adalah_benar' => $isCorrect,
                'poin_diperoleh' => $isCorrect ? 10 : 0,
                'attempt_number' => 1,
            ]);
        }

        $response = $this->actingAs($guru)
            ->get(route('tryout.sessions.analisis-butir', $session));

        $response->assertOk()
            ->assertSee('Analisis Butir Soal Tryout')
            ->assertSee('Matematika Analisis')
            ->assertSee('0.50')
            ->assertSee('Sedang')
            ->assertSee('1.00')
            ->assertSee('Sangat Baik')
            ->assertSee('A: 2')
            ->assertSee('B: 2');
    }

    public function test_siswa_cannot_access_tryout_item_analysis(): void
    {
        $guru = User::factory()->create(['peran' => 'guru', 'aktif' => true]);
        $siswaUser = User::factory()->create(['peran' => 'siswa', 'aktif' => true]);
        $category = Category::create(['nama_kategori' => 'Cat', 'aktif' => true]);
        $package = Package::create([
            'category_id' => $category->id,
            'kode_paket' => 'PKT-SEC',
            'nama_paket' => 'Paket Sec',
            'jenjang' => 'SD',
            'tahun_paket' => 2026,
            'jumlah_mapel' => 1,
            'durasi_total_menit' => 60,
            'passing_grade' => 70,
            'guru_id' => $guru->id,
            'aktif' => true,
        ]);
        $session = TryoutSession::create([
            'package_id' => $package->id,
            'guru_id' => $guru->id,
            'kode_sesi' => 'SES-SEC',
            'nama_sesi' => 'Sesi Sec',
            'tanggal_mulai' => now()->subHour(),
            'tanggal_selesai' => now()->addHour(),
            'durasi_menit' => 60,
            'status' => 'completed',
        ]);

        $this->actingAs($siswaUser)
            ->get(route('tryout.sessions.analisis-butir', $session))
            ->assertForbidden();
    }
}
