<?php

namespace Tests\Feature;

use App\Models\Exam\Answer;
use App\Models\Exam\Attempt;
use App\Models\Exam\Bank;
use App\Models\Exam\Engine;
use App\Models\Exam\Question;
use App\Models\Exam\Result;
use App\Models\Exam\Session as ExamSession;
use App\Models\Exam\Violation;
use App\Models\MataPelajaran;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Tryout\Category;
use App\Models\Tryout\Package;
use App\Models\Tryout\Session as TryoutSession;
use App\Models\Tryout\StudentAnswer;
use App\Models\Tryout\Subject;
use App\Models\Tryout\TryoutQuestion;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ExamTryoutTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    private function createTenant(string $code): Tenant
    {
        return Tenant::query()->create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '4000'.$code,
            'nama_sekolah' => 'Sekolah Exam '.$code,
            'subdomain' => 'exam-iso-'.$code,
            'aktif' => true,
        ]);
    }

    /**
     * @return array{attempt: Attempt, question: Question, result: Result, answer: Answer, violation: Violation}
     */
    private function seedExamChain(?int $tenantId, string $suffix): array
    {
        $engine = Engine::firstOrCreate(
            ['kode' => 'cbt'],
            ['nama' => 'CBT Test', 'aktif' => true]
        );

        $guru = User::factory()->guru()->create(['tenant_id' => $tenantId]);
        $siswa = Siswa::create([
            'tenant_id' => $tenantId,
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'EX'.$suffix,
            'nama_peserta_didik' => 'Siswa '.$suffix,
            'kelas' => '6A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);
        $bank = Bank::create([
            'tenant_id' => $tenantId,
            'engine_id' => $engine->id,
            'guru_id' => $guru->id,
            'nama' => 'Bank '.$suffix,
            'mata_pelajaran' => 'Matematika',
        ]);
        $question = Question::create([
            'bank_id' => $bank->id,
            'urutan' => 1,
            'pertanyaan' => '1 + 1 = ?',
            'kunci_jawaban' => 'A',
            'poin' => 1,
        ]);
        $session = ExamSession::create([
            'tenant_id' => $tenantId,
            'bank_id' => $bank->id,
            'guru_id' => $guru->id,
            'nama' => 'Sesi '.$suffix,
            'kelas' => '6A',
            'durasi_menit' => 60,
            'status' => 'aktif',
        ]);
        $attempt = Attempt::create([
            'tenant_id' => $tenantId,
            'session_id' => $session->id,
            'siswa_id' => $siswa->id,
            'user_id' => $guru->id,
            'attempt_number' => 1,
            'mulai_at' => now(),
            'status' => Attempt::STATUS_BERJALAN,
        ]);
        $result = Result::create([
            'attempt_id' => $attempt->id,
            'nilai_total' => 90,
            'nilai_maksimal' => 100,
            'persentase' => 90,
            'lulus' => true,
        ]);
        $answer = Answer::create([
            'attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'jawaban' => 'A',
            'adalah_benar' => true,
            'poin_diperoleh' => 1,
        ]);
        $violation = Violation::create([
            'attempt_id' => $attempt->id,
            'tipe' => 'tab_switch',
        ]);

        return compact('attempt', 'question', 'result', 'answer', 'violation');
    }

    /**
     * @return array{session: TryoutSession, siswa: Siswa, subject: Subject, question: TryoutQuestion, answer: StudentAnswer}
     */
    private function seedTryoutChain(?int $tenantId, string $suffix): array
    {
        $guru = User::factory()->guru()->create(['tenant_id' => $tenantId]);
        $siswa = Siswa::create([
            'tenant_id' => $tenantId,
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'TR'.$suffix,
            'nama_peserta_didik' => 'Siswa Tryout '.$suffix,
            'kelas' => '6A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);
        $semester = Semester::create([
            'tenant_id' => $tenantId,
            'semester_id' => '2026-'.$suffix,
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]);
        $mapel = MataPelajaran::create([
            'tenant_id' => $tenantId,
            'nama' => 'Matematika '.$suffix,
            'jenjang' => 'SD',
        ]);
        $category = Category::firstOrCreate(['nama_kategori' => 'Akademik']);
        $package = Package::create([
            'tenant_id' => $tenantId,
            'category_id' => $category->id,
            'kode_paket' => 'PKT-'.$suffix,
            'nama_paket' => 'Paket '.$suffix,
            'jenjang' => 'SD',
            'tahun_paket' => 2026,
            'durasi_total_menit' => 60,
        ]);
        $subject = Subject::create([
            'package_id' => $package->id,
            'mata_pelajaran_id' => $mapel->id,
            'nama_mapel' => 'Matematika',
            'durasi_menit' => 60,
            'jumlah_soal' => 1,
            'urutan' => 1,
        ]);
        $question = TryoutQuestion::create([
            'tryout_subject_id' => $subject->id,
            'urutan' => 1,
            'pertanyaan' => '2 + 2 = ?',
            'kunci_jawaban' => 'B',
            'bobot' => 1,
        ]);
        $session = TryoutSession::create([
            'tenant_id' => $tenantId,
            'package_id' => $package->id,
            'guru_id' => $guru->id,
            'semester_id' => $semester->id,
            'nama_sesi' => 'Tryout '.$suffix,
            'kelas' => '6A',
            'tanggal_mulai' => now()->subMinutes(10),
            'tanggal_selesai' => now()->addHour(),
            'status' => 'berlangsung',
        ]);
        $answer = StudentAnswer::create([
            'tryout_session_id' => $session->id,
            'tryout_subject_id' => $subject->id,
            'siswa_id' => $siswa->id,
            'question_id' => $question->id,
            'jawaban' => 'B',
            'adalah_benar' => true,
            'poin_diperoleh' => 1,
            'attempt_number' => 1,
        ]);

        return compact('session', 'siswa', 'subject', 'question', 'answer');
    }

    public function test_exam_child_models_terisolasi_lintas_tenant(): void
    {
        $tenantA = $this->createTenant('0001');
        $tenantB = $this->createTenant('0002');

        $a = TenantContext::run($tenantA->id, fn (): array => $this->seedExamChain($tenantA->id, 'A1'));
        $b = TenantContext::run($tenantB->id, fn (): array => $this->seedExamChain($tenantB->id, 'B1'));

        TenantContext::run($tenantA->id, function () use ($a, $b): void {
            $this->assertSame([$a['result']->id], Result::query()->pluck('id')->all());
            $this->assertSame([$a['answer']->id], Answer::query()->pluck('id')->all());
            $this->assertSame([$a['violation']->id], Violation::query()->pluck('id')->all());

            $this->expectException(NotFoundHttpException::class);
            Violation::create([
                'attempt_id' => $b['attempt']->id,
                'tipe' => 'cross_tenant_probe',
            ]);
        });
    }

    public function test_tryout_student_answer_terisolasi_lintas_tenant_dan_aman_saat_parent_soft_deleted(): void
    {
        $tenantA = $this->createTenant('0003');
        $tenantB = $this->createTenant('0004');

        $a = TenantContext::run($tenantA->id, fn (): array => $this->seedTryoutChain($tenantA->id, 'A2'));
        $b = TenantContext::run($tenantB->id, fn (): array => $this->seedTryoutChain($tenantB->id, 'B2'));

        // Soft-delete parent session milik tenant A: riwayat jawaban tetap terbaca untuk tenant A, tetapi tersembunyi dari tenant B.
        TenantContext::run($tenantA->id, fn () => $a['session']->delete());

        TenantContext::run($tenantA->id, function () use ($a): void {
            $this->assertSame([$a['answer']->id], StudentAnswer::query()->pluck('id')->all());
        });

        TenantContext::run($tenantB->id, function () use ($a, $b): void {
            $this->assertSame([$b['answer']->id], StudentAnswer::query()->pluck('id')->all());

            $this->expectException(NotFoundHttpException::class);
            StudentAnswer::create([
                'tryout_session_id' => $b['session']->id,
                'tryout_subject_id' => $b['subject']->id,
                'siswa_id' => $a['siswa']->id,
                'question_id' => $b['question']->id,
                'jawaban' => 'A',
                'attempt_number' => 2,
            ]);
        });
    }

    public function test_mode_single_school_tanpa_tenant_context_tetap_lolos(): void
    {
        TenantContext::clear();

        $exam = $this->seedExamChain(null, 'SINGLE1');
        $tryout = $this->seedTryoutChain(null, 'SINGLE2');

        $this->assertSame([$exam['result']->id], Result::query()->pluck('id')->all());
        $this->assertSame([$exam['answer']->id], Answer::query()->pluck('id')->all());
        $this->assertSame([$exam['violation']->id], Violation::query()->pluck('id')->all());
        $this->assertSame([$tryout['answer']->id], StudentAnswer::query()->pluck('id')->all());
    }
}
