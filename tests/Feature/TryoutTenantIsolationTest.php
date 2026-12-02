<?php

namespace Tests\Feature;

use App\Models\Tryout\Category;
use App\Models\Tryout\Package;
use App\Models\Tryout\Result;
use App\Models\Tryout\Session;
use App\Models\Tryout\StudentAnswer;
use App\Models\Tryout\Subject;
use App\Models\Tryout\TryoutQuestion;
use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;

class TryoutTenantIsolationTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;

    private Category $category;

    /** @var array<string, mixed> */
    private array $tryoutA = [];

    /** @var array<string, mixed> */
    private array $tryoutB = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoTenants();

        $this->category = Category::create([
            'uuid' => (string) Str::uuid(),
            'nama_kategori' => 'TKA Umum',
            'jenis' => 'akademik',
            'aktif' => true,
        ]);

        $this->tryoutA = $this->createTryoutForTenant($this->tenantA, 'A');
        $this->tryoutB = $this->createTryoutForTenant($this->tenantB, 'B');
        TenantContext::clear();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoTenants();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $fixture
     * @return array<string, mixed>
     */
    private function createTryoutForTenant(array $fixture, string $label): array
    {
        TenantContext::set($fixture['tenant']->id);

        $package = Package::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $fixture['tenant']->id,
            'category_id' => $this->category->id,
            'kode_paket' => "PKT-ISO-{$label}",
            'nama_paket' => "Paket Tryout Rahasia {$label}",
            'jenjang' => 'SD',
            'tahun_paket' => 2026,
            'jumlah_mapel' => 1,
            'durasi_total_menit' => 60,
            'passing_grade' => 70,
            'aktif' => true,
        ]);

        $subject = Subject::create([
            'uuid' => (string) Str::uuid(),
            'package_id' => $package->id,
            'mata_pelajaran_id' => $fixture['mapel']->id,
            'urutan' => 1,
            'bobot' => 100,
            'jumlah_soal' => 1,
            'durasi_menit' => 60,
            'passing_grade_mapel' => 70,
        ]);

        $question = TryoutQuestion::create([
            'uuid' => (string) Str::uuid(),
            'tryout_subject_id' => $subject->id,
            'urutan' => 1,
            'tipe_soal' => 'pilihan_ganda',
            'pertanyaan' => "Pertanyaan Tryout {$label}",
            'poin' => 10,
            'aktif' => true,
        ]);

        $session = Session::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $fixture['tenant']->id,
            'kode_sesi' => "SESI-ISO-{$label}",
            'nama_sesi' => "Sesi Tryout Rahasia {$label}",
            'package_id' => $package->id,
            'semester_id' => $fixture['semester']->id,
            'guru_id' => $fixture['guru']->id,
            'kelas' => '6A',
            'rombel_id' => $fixture['rombel']->id,
            'tanggal_mulai' => now()->subHour(),
            'tanggal_selesai' => now()->addHours(2),
            'durasi_menit' => 60,
            'status' => 'ongoing',
        ]);

        $result = Result::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $fixture['tenant']->id,
            'tryout_session_id' => $session->id,
            'siswa_id' => $fixture['siswa']->id,
            'attempt_number' => 1,
            'nilai_total' => 0,
            'nilai_maksimal' => 10,
            'persentase' => 0,
            'lulus' => false,
            'detail_nilai_mapel' => [],
            'durasi_total_detik' => 0,
            'waktu_mulai' => now(),
        ]);

        return compact('package', 'subject', 'question', 'session', 'result');
    }

    public function test_guru_tenant_a_tidak_melihat_atau_mengakses_paket_dan_sesi_tryout_tenant_b(): void
    {
        $guruA = $this->tenantA['guru'];

        $this->actingAs($guruA)
            ->get(route('tryout.packages.index'))
            ->assertOk()
            ->assertSee('Paket Tryout Rahasia A')
            ->assertDontSee('Paket Tryout Rahasia B');

        $this->actingAs($guruA)
            ->get(route('tryout.sessions.index'))
            ->assertOk()
            ->assertSee('Sesi Tryout Rahasia A')
            ->assertDontSee('Sesi Tryout Rahasia B');

        $this->actingAs($guruA)
            ->get(route('tryout.packages.show', $this->tryoutB['package']->id))
            ->assertNotFound();

        $this->actingAs($guruA)
            ->get(route('tryout.sessions.show', $this->tryoutB['session']->id))
            ->assertNotFound();

        $this->actingAs($guruA)
            ->post(route('tryout.sessions.complete', $this->tryoutB['session']->id))
            ->assertNotFound();

        $sessionBFresh = Session::withoutGlobalScopes()->find($this->tryoutB['session']->id);
        $this->assertSame('ongoing', $sessionBFresh->status);
    }

    public function test_siswa_tenant_a_ditolak_saat_mengakses_sesi_dan_hasil_tryout_tenant_b(): void
    {
        $siswaA = $this->tenantA['siswaAccount'];

        $this->actingAs($siswaA)
            ->get(route('tryout.student.index'))
            ->assertOk()
            ->assertSee('Sesi Tryout Rahasia A')
            ->assertDontSee('Sesi Tryout Rahasia B');

        $this->actingAs($siswaA)
            ->get(route('tryout.student.start', $this->tryoutB['session']->id))
            ->assertNotFound();

        $this->actingAs($siswaA)
            ->get(route('tryout.student.result', $this->tryoutB['result']->id))
            ->assertNotFound();

        $this->actingAs($siswaA)
            ->post(route('tryout.student.complete', $this->tryoutB['result']->id))
            ->assertNotFound();

        $resultBFresh = Result::withoutGlobalScopes()->find($this->tryoutB['result']->id);
        $this->assertNull($resultBFresh->waktu_selesai);
    }

    public function test_store_tryout_answer_request_menolak_subject_dan_question_id_milik_tenant_b(): void
    {
        $siswaA = $this->tenantA['siswaAccount'];
        $resultA = $this->tryoutA['result'];

        $response = $this->actingAs($siswaA)
            ->postJson(route('tryout.student.answer', $resultA->id), [
                'subject_id' => $this->tryoutB['subject']->id,
                'question_id' => $this->tryoutB['question']->id,
                'jawaban' => 'A',
            ]);

        $response->assertStatus(422);

        $this->assertSame(
            0,
            StudentAnswer::where('tryout_session_id', $this->tryoutB['session']->id)->count()
        );
        $this->assertSame(
            0,
            StudentAnswer::where('tryout_session_id', $this->tryoutA['session']->id)
                ->where('question_id', $this->tryoutB['question']->id)
                ->count()
        );
    }
}
