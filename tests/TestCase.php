<?php

namespace Tests;

use App\Support\SchemaTableCache;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        SchemaTableCache::flush();
        parent::setUp();

        // Suite tidak boleh bergantung pada hasil `npm run build`.
        // Tanpa ini, clone segar gagal karena public/build/manifest.json tidak ada.
        $this->withoutVite();

        // Isolasi berkas settings.json per proses: token paratest
        // (TEST_TOKEN) bila tersedia, selain itu PID proses. Direktori
        // dibersihkan dari berkas settings sisa run sebelumnya agar
        // test yang berjalan paralel tidak saling menimpa pointer
        // seperti active_semester_id.
        $token = getenv('TEST_TOKEN') ?: (string) getmypid();
        $settingsDir = storage_path('app/testing-settings-'.$token);
        config(['simantap.settings_storage_path' => $settingsDir]);

        foreach (glob($settingsDir.'/settings*.json') ?: [] as $staleFile) {
            @unlink($staleFile);
        }
    }
}
