<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_siswa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
            $table->string('peran_hubungan', 20)->default('ortu');
            $table->timestamps();

            $table->unique(['user_id', 'siswa_id']);
            $table->index(['siswa_id', 'peran_hubungan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_siswa');
    }
};
