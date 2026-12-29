<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class LandingController extends Controller
{
    public function index()
    {
        return view('landing');
    }

    public function demo()
    {
        if (! app()->environment('local')) {
            return redirect()->route('login');
        }

        return redirect()->route('login')->with('info', 'Demo: admin/admin123, guru/guru123');
    }

    public function kebijakanPrivasi()
    {
        return view('legal.kebijakan-privasi');
    }

    public function syaratKetentuan()
    {
        return view('legal.syarat-ketentuan');
    }

    public function offline()
    {
        return view('offline');
    }

    public function sitemap(): Response
    {
        $urls = [
            ['loc' => route('landing'), 'priority' => '1.0', 'changefreq' => 'weekly'],
            ['loc' => route('tka.statistik'), 'priority' => '0.8', 'changefreq' => 'daily'],
            ['loc' => route('login'), 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['loc' => route('legal.privasi'), 'priority' => '0.4', 'changefreq' => 'yearly'],
            ['loc' => route('legal.syarat'), 'priority' => '0.4', 'changefreq' => 'yearly'],
        ];

        if (config('simantap.school_registration_enabled', true)) {
            $urls[] = ['loc' => route('sekolah.register'), 'priority' => '0.8', 'changefreq' => 'monthly'];
        }

        return response()
            ->view('sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
