<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Semester;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Services\SemesterAktifService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SemesterController extends Controller
{
    public function __construct(
        private readonly SemesterAktifService $semesterAktif,
    ) {}

    public function index()
    {
        $semesters = Semester::orderByDesc('semester_id')->get();
        $activeId = $this->semesterAktif->currentId();

        return view('admin.semester.index', compact('semesters', 'activeId'));
    }

    public function store(Request $request)
    {
        $semesterRule = Rule::unique('semesters', 'semester_id')->where(fn ($q) => TenantContext::check()
            ? $q->where('tenant_id', TenantContext::id())
            : $q->whereNull('tenant_id'));

        $request->validate([
            'semester_id' => ['required', 'string', $semesterRule],
            'tahun_ajaran' => 'required|string|max:20',
            'nama_semester' => 'required|in:ganjil,genap',
        ]);

        Semester::create($request->only('semester_id', 'tahun_ajaran', 'nama_semester'));

        return redirect()->route('admin.semester.index')->with('success', 'Semester berhasil ditambahkan.');
    }

    public function destroy(Semester $semester)
    {
        $inUse = $semester->siswa()->withoutGlobalScope(TenantScope::class)->withTrashed()->exists()
            || $semester->ptk()->withoutGlobalScope('schoolOwnership')->exists()
            || $semester->rombel()->withoutGlobalScope(TenantScope::class)->exists();

        if ($inUse) {
            return redirect()->route('admin.semester.index')
                ->with('error', 'Tidak bisa menghapus semester yang memiliki data siswa, ptk, atau rombel terkait.');
        }
        $semester->delete();

        // Bersihkan pointer semester aktif agar tidak menggantung ke
        // semester yang sudah dihapus (setting() per-tenant).
        $this->semesterAktif->clearIfActive($semester);

        return redirect()->route('admin.semester.index')->with('success', 'Semester berhasil dihapus.');
    }

    public function activate(Semester $semester)
    {
        $this->semesterAktif->activate($semester, SemesterAktifService::SUMBER_MANUAL);

        return redirect()->route('admin.semester.index')->with('success', "Semester {$semester->label} diaktifkan.");
    }
}
