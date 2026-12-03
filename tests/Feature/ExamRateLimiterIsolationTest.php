<?php

namespace Tests\Feature;

use App\Models\CbtQuestionBank;
use App\Models\CbtResult;
use App\Models\CbtTestSession;
use App\Models\MataPelajaran;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Tryout\Category;
use App\Models\Tryout\Package;
use App\Models\Tryout\Result;
use App\Models\Tryout\Session;
use App\Models\Tryout\Subject;
use App\Models\Tryout\TryoutQuestion;
use App\Models\User;
use App\Services\CbtExamService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ExamRateLimiterIsolationTest extends TestCase
{
    use RefreshDatabase;

    private array $previousCbtFlag = [];

    protected function setUp(): void
    {
        $this->previousCbtFlag = [
            getenv('SIMANTAP_CBT_ENABLED'),
            $_ENV['SIMANTAP_CBT_ENABLED'] ?? null,
            $_SERVER['SIMANTAP_CBT_ENABLED'] ?? null,
        ];
        putenv('SIMANTAP_CBT_ENABLED=true');
        $_ENV['SIMANTAP_CBT_ENABLED'] = $_SERVER['SIMANTAP_CBT_ENABLED'] = 'true';
        Env::enablePutenv();

        parent::setUp();
        $this->withoutVite();
        config(['simantap.cbt_enabled' => true]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        [$env, $arrayEnv, $server] = $this->previousCbtFlag;
        $env === false ? putenv('SIMANTAP_CBT_ENABLED') : putenv('SIMANTAP_CBT_ENABLED='.$env);
        if ($arrayEnv === null) {
            unset($_ENV['SIMANTAP_CBT_ENABLED']);
        } else {
            $_ENV['SIMANTAP_CBT_ENABLED'] = $arrayEnv;
        }
        if ($server === null) {
            unset($_SERVER['SIMANTAP_CBT_ENABLED']);
        } else {
            $_SERVER['SIMANTAP_CBT_ENABLED'] = $server;
        }
        Env::enablePutenv();
    }

    /**
     * @return array{guru: User, siswa: Siswa, akun: User, sesi: Session, mapel: Subject, soal: TryoutQuestion}
     */
    private function buatFixtureTryout(string $nis = 'TRL001'): array
    {
        $guru = User::factory()->guru()->create();
        $siswa = Siswa::create([
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => $nis,
            'nama_peserta_didik' => 'Siswa '.$nis,
            'kelas' => '6A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);
        $akun = User::factory()->siswa()->create(['nama_pengguna' => $siswa->nis]);

        $semester = Semester::firstOrCreate(
            ['semester_id' => '20261'],
            ['tahun_ajaran' => '2026/2027', 'nama_semester' => 'ganjil']
        );
        $mapelModel = MataPelajaran::create(['nama' => 'Matematika '.$nis, 'jenjang' => 'SD']);
        $kategori = Category::create(['nama_kategori' => 'Akademik '.$nis]);
        $paket = Package::create([
            'category_id' => $kategori->id,
            'kode_paket' => 'PKT-'.$nis,
            'nama_paket' => 'Paket '.$nis,
            'jenjang' => 'SD',
            'tahun_paket' => 2026,
            'durasi_total_menit' => 60,
        ]);
        $mapel = Subject::create([
            'package_id' => $paket->id,
            'mata_pelajaran_id' => $mapelModel->id,
            'durasi_menit' => 30,
        ]);
        $soal = TryoutQuestion::create([
            'tryout_subject_id' => $mapel->id,
            'tipe_soal' => 'pilihan_ganda',
            'pertanyaan' => 'Dua tambah dua?',
            'poin' => 1,
        ]);
        $soal->options()->createMany([
            ['huruf' => 'A', 'isi_opsi' => 'Empat', 'adalah_benar' => true],
            ['huruf' => 'B', 'isi_opsi' => 'Lima', 'adalah_benar' => false],
        ]);
        $sesi = Session::create([
            'kode_sesi' => 'SESI-'.$nis,
            'nama_sesi' => 'Tryout '.$nis,
            'package_id' => $paket->id,
            'semester_id' => $semester->id,
            'guru_id' => $guru->id,
            'kelas' => '6A',
            'tanggal_mulai' => now()->subMinute(),
            'tanggal_selesai' => now()->addHour(),
            'durasi_menit' => 30,
            'status' => 'ongoing',
        ]);

        return compact('guru', 'siswa', 'akun', 'sesi', 'mapel', 'soal');
    }

    public function test_pengiriman_25_jawaban_tryout_tidak_memblokir_submit_dengan_429(): void
    {
        $fx = $this->buatFixtureTryout('TRL001');

        $this->actingAs($fx['akun'])->get(route('tryout.student.start', $fx['sesi']))->assertOk();
        $result = Result::where('tryout_session_id', $fx['sesi']->id)->firstOrFail();

        for ($i = 0; $i < 25; $i++) {
            $this->actingAs($fx['akun'])->postJson(route('tryout.student.answer', $result), [
                'subject_id' => $fx['mapel']->id,
                'question_id' => $fx['soal']->id,
                'jawaban' => $i % 2 === 0 ? 'A' : 'B',
            ])->assertOk();
        }

        $response = $this->actingAs($fx['akun'])->post(route('tryout.student.complete', $result));
        $this->assertNotSame(429, $response->getStatusCode(), 'Submit Tryout tidak boleh terkena 429 setelah 25 autosave jawaban.');
        $response->assertRedirect(route('tryout.student.result', $result));
    }

    public function test_pengiriman_25_jawaban_cbt_tidak_memblokir_submit_dengan_429(): void
    {
        $guru = User::factory()->guru()->create();
        $siswa = Siswa::create([
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'CBTL01',
            'nama_peserta_didik' => 'Siswa CBT Limiter',
            'kelas' => '6A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);
        $akun = User::factory()->siswa()->create(['nama_pengguna' => $siswa->nis]);
        $bank = CbtQuestionBank::create(['guru_id' => $guru->id, 'title' => 'Bank Limiter', 'subject' => 'Matematika']);
        $question = $bank->questions()->create([
            'prompt' => 'Berapa 2 + 2?',
            'options' => ['A' => '4', 'B' => '5', 'C' => '6', 'D' => '7'],
            'correct_answer' => 'A',
        ]);
        $session = CbtTestSession::create([
            'guru_id' => $guru->id,
            'bank_id' => $bank->id,
            'title' => 'Sesi CBT Limiter',
            'kelas' => '6A',
            'opens_at' => now()->subMinute(),
            'closes_at' => now()->addHours(2),
            'duration_minutes' => 60,
        ]);
        app(CbtExamService::class)->publish($session);
        app(CbtExamService::class)->open($session);

        $this->actingAs($akun)->post(route('cbt.student.begin', $session))->assertRedirect();
        $result = CbtResult::where('session_id', $session->id)->firstOrFail();

        for ($i = 0; $i < 25; $i++) {
            $this->actingAs($akun)->postJson(route('cbt.student.answer', $result), [
                'question_id' => $question->id,
                'answer' => $i % 2 === 0 ? 'A' : 'B',
            ])->assertOk();
        }

        $response = $this->actingAs($akun)->post(route('cbt.student.submit', $result), [
            'answers' => [$question->id => 'A'],
        ]);
        $this->assertNotSame(429, $response->getStatusCode(), 'Submit CBT tidak boleh terkena 429 setelah 25 autosave jawaban.');
        $response->assertRedirect(route('cbt.student.result', $result));
    }

    public function test_siswa_yang_melampaui_batas_jawaban_tidak_memblokir_siswa_lain_maupun_submitnya_sendiri(): void
    {
        $fx = $this->buatFixtureTryout('TRL002');
        $siswaLain = Siswa::create([
            'guru_id' => $fx['guru']->id,
            'nama_guru' => $fx['guru']->nama_lengkap,
            'nis' => 'TRL003',
            'nama_peserta_didik' => 'Siswa Kedua',
            'kelas' => '6A',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);
        $akunLain = User::factory()->siswa()->create(['nama_pengguna' => $siswaLain->nis]);

        $this->actingAs($fx['akun'])->get(route('tryout.student.start', $fx['sesi']))->assertOk();
        $this->actingAs($akunLain)->get(route('tryout.student.start', $fx['sesi']))->assertOk();

        $resultA = Result::where('tryout_session_id', $fx['sesi']->id)->where('siswa_id', $fx['siswa']->id)->firstOrFail();
        $resultB = Result::where('tryout_session_id', $fx['sesi']->id)->where('siswa_id', $siswaLain->id)->firstOrFail();

        $terkena429 = false;
        for ($i = 0; $i < 160; $i++) {
            $res = $this->actingAs($fx['akun'])->postJson(route('tryout.student.answer', $resultA), [
                'subject_id' => $fx['mapel']->id,
                'question_id' => $fx['soal']->id,
                'jawaban' => 'A',
            ]);
            if ($res->getStatusCode() === 429) {
                $terkena429 = true;
                break;
            }
            $res->assertOk();
        }
        $this->assertTrue($terkena429, 'Siswa A harus terkena batas 429 saat melampaui kuota jawaban per menit.');

        // Siswa B (berbeda akun, IP sama) tetap dapat mengirim jawaban tanpa terblokir.
        $this->actingAs($akunLain)->postJson(route('tryout.student.answer', $resultB), [
            'subject_id' => $fx['mapel']->id,
            'question_id' => $fx['soal']->id,
            'jawaban' => 'A',
        ])->assertOk();

        // Siswa A tetap dapat menyelesaikan (submit) ujiannya sendiri walau bucket jawabannya penuh.
        $submitA = $this->actingAs($fx['akun'])->post(route('tryout.student.complete', $resultA));
        $this->assertNotSame(429, $submitA->getStatusCode());
        $submitA->assertRedirect(route('tryout.student.result', $resultA));

        // Pastikan named limiter terdaftar untuk rute jawaban & submit TKA Simulasi juga.
        $this->assertNotNull(RateLimiter::limiter('exam-answer'));
        $this->assertNotNull(RateLimiter::limiter('exam-submit'));
    }
}
