<?php

namespace App\Exceptions;

use App\Models\Semester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class SemesterTerkunciException extends RuntimeException
{
    public function __construct(
        public readonly Semester $semester,
        ?string $message = null,
    ) {
        parent::__construct(
            $message ?? "Semester {$semester->label} ({$semester->semester_id}) sudah ditutup/dikunci. Data tidak dapat diubah sampai dibuka kembali oleh Admin Sekolah."
        );
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'locked' => true,
                'message' => $this->getMessage(),
                'semester_id' => $this->semester->semester_id,
            ], 423);
        }

        return back()->with('error', $this->getMessage());
    }
}
