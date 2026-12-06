<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/**
 * Pengalihan /register (legacy) ke pendaftaran akun sekolah.
 *
 * Dipisah dari closure route agar `php artisan route:cache` dapat
 * mengompilasi seluruh tabel rute (closure tidak dapat diserialisasi).
 */
class RegisterRedirectController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        return config('simantap.school_registration_enabled', true)
            ? redirect()->route('sekolah.register')
            : redirect()->route('login')->with('status', 'Pendaftaran mandiri ditutup.');
    }
}
