<?php

namespace Tests\Feature;

use App\Models\CbtQuestionBank;
use App\Models\CbtTestSession;
use App\Models\DapodikImportLog;
use App\Models\HasilKuis;
use App\Models\Kebiasaan;
use App\Models\KehadiranMapel;
use App\Models\MenuUsageDaily;
use App\Models\P5Penilaian;
use App\Models\SiswaBelajar;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TenantMassAssignmentTest extends TestCase
{
    use RefreshDatabase;

    /** @return iterable<string, array{class-string<Model>}> */
    public static function schoolModels(): iterable
    {
        foreach ([
            CbtQuestionBank::class, CbtTestSession::class, DapodikImportLog::class,
            HasilKuis::class, Kebiasaan::class, KehadiranMapel::class,
            MenuUsageDaily::class, P5Penilaian::class, SiswaBelajar::class,
        ] as $class) {
            yield class_basename($class) => [$class];
        }
    }

    /** @param class-string<Model> $class */
    #[DataProvider('schoolModels')]
    public function test_mass_assignment_cannot_set_or_replace_the_school(string $class): void
    {
        $model = new $class(['tenant_id' => 222]);
        $this->assertNull($model->getAttribute('tenant_id'));

        $model->setAttribute('tenant_id', 111);
        $model->fill(['tenant_id' => 222]);
        $this->assertSame(111, $model->getAttribute('tenant_id'));
    }

    public function test_import_log_keeps_ownership_from_context_on_create_and_update(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(), 'npsn' => '40392003',
            'nama_sekolah' => 'Sekolah A', 'subdomain' => 'import-a', 'aktif' => true,
        ]);
        $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
        TenantContext::run($tenant->id, function () use ($tenant, $admin): void {
            $log = DapodikImportLog::create([
                'tenant_id' => 999, 'tenant_owned' => false, 'user_id' => $admin->id,
                'nama_sekolah' => 'Sekolah A', 'total_siswa' => 10, 'berhasil' => 10, 'gagal' => 0,
            ]);
            $log->update(['tenant_id' => null, 'tenant_owned' => false, 'total_siswa' => 11]);
            $log->refresh();

            $this->assertEquals($tenant->id, $log->tenant_id);
            $this->assertTrue($log->tenant_owned);
            $this->assertEquals(11, $log->total_siswa);
        });
    }

    public function test_guests_are_redirected_before_assessment_feature_checks(): void
    {
        config(['simantap.cbt_enabled' => false]);
        foreach ([
            'admin.cbt.banks.index', 'admin.tryout.statistics', 'admin.tka.dashboard',
            'tryout.packages.index', 'tryout.student.index', 'tka.assessments.index', 'tka.parent.index',
        ] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
    }
}
