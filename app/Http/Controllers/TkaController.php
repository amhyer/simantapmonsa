<?php

namespace App\Http\Controllers;

use App\Services\TkaStatistikService;
use Illuminate\Http\JsonResponse;

class TkaController extends Controller
{
    public function __construct(
        protected TkaStatistikService $tkaService
    ) {}

    /**
     * Get cached TKA statistics for public statistics page without triggering
     * synchronous external HTTP fetches on cache miss.
     */
    public function index()
    {
        $data = $this->tkaService->getCached();

        return view('landing.tka-statistik', [
            'tka' => $data,
        ]);
    }

    /**
     * Get cached TKA statistics as JSON (for AJAX).
     */
    public function api(): JsonResponse
    {
        $data = $this->tkaService->getCached();

        return response()->json($data);
    }

    /**
     * Force refresh TKA statistics cache.
     */
    public function refresh(): JsonResponse
    {
        $data = $this->tkaService->refresh();

        return response()->json([
            'success' => ! isset($data['error']),
            'last_update' => $data['last_update'] ?? null,
        ]);
    }
}
