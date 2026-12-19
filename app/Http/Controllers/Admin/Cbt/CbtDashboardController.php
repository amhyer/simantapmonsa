<?php

namespace App\Http\Controllers\Admin\Cbt;

use App\Http\Controllers\Controller;
use App\Models\CbtQuestion;
use App\Models\CbtQuestionBank;
use App\Models\CbtResult;
use App\Models\CbtTestSession;
use Illuminate\Contracts\View\View;

class CbtDashboardController extends Controller
{
    public function index(): View
    {
        $statusCounts = CbtTestSession::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total);

        $totalSessions = (int) $statusCounts->sum();
        $submittedResults = CbtResult::query()->whereNotNull('submitted_at');
        $gradedResults = (clone $submittedResults)->whereNotNull('score');
        $totalGraded = (clone $gradedResults)->count();
        $passed = (clone $gradedResults)->where('score', '>=', 70)->count();

        $stats = [
            'question_banks' => CbtQuestionBank::count(),
            'questions' => CbtQuestion::whereHas('bank')->count(),
            'sessions' => $totalSessions,
            'active_sessions' => (int) $statusCounts->get('published', 0) + (int) $statusCounts->get('running', 0),
            'draft_sessions' => (int) $statusCounts->get('draft', 0),
            'completed_sessions' => (int) $statusCounts->get('completed', 0),
            'students' => CbtResult::query()->distinct()->count('siswa_id'),
            'completed_attempts' => (clone $submittedResults)->count(),
            'average_score' => round((float) ((clone $gradedResults)->avg('score') ?? 0), 1),
            'pass_rate' => $totalGraded > 0 ? round($passed / $totalGraded * 100, 1) : 0,
            'status_counts' => [
                'draft' => (int) $statusCounts->get('draft', 0),
                'published' => (int) $statusCounts->get('published', 0),
                'running' => (int) $statusCounts->get('running', 0),
                'completed' => (int) $statusCounts->get('completed', 0),
            ],
        ];

        $recentSessions = CbtTestSession::with(['guru', 'bank'])
            ->withCount('results')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $recentBanks = CbtQuestionBank::with('guru')
            ->withCount(['questions', 'sessions'])
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return view('admin.cbt.dashboard', compact('stats', 'recentSessions', 'recentBanks'));
    }
}
