<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Aktivitas;

class LogController extends Controller
{
    public function index()
    {
        $logs = Aktivitas::with('guru')
            ->orderBy('created_at', 'desc')
            ->paginate(50);

        return view('admin.log.index', compact('logs'));
    }
}
