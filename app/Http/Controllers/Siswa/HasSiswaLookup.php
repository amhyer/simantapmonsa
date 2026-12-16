<?php

namespace App\Http\Controllers\Siswa;

use App\Models\Siswa;
use App\Services\UserSiswaLinkService;

trait HasSiswaLookup
{
    /**
     * Tentukan data siswa milik akun yang sedang login.
     *
     * Sumber utama adalah pivot `user_siswa`; kolom JSON lama
     * `terhubung_dengan` dan konvensi `nama_pengguna` = NIS tetap dibaca
     * sebagai fallback selama masa transisi.
     */
    protected function getSiswa(): ?Siswa
    {
        $user = auth()->user();

        if (! $user) {
            return null;
        }

        return app(UserSiswaLinkService::class)->resolve($user);
    }
}
