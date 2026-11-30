<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tenant_invoices')) {
            Schema::create('tenant_invoices', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('nomor_invoice', 64)->unique();
                $table->string('judul', 255);
                $table->string('paket', 32)->default('standar');
                $table->unsignedSmallInteger('durasi_bulan')->default(12);
                $table->unsignedBigInteger('nominal')->default(0);
                $table->string('status', 32)->default('unpaid')->index();
                $table->date('tgl_terbit');
                $table->date('tgl_jatuh_tempo')->nullable();
                $table->timestamp('tgl_bayar')->nullable();
                $table->string('metode_bayar', 100)->nullable();
                $table->string('pengirim_nama', 150)->nullable();
                $table->string('bukti_bayar_path', 255)->nullable();
                $table->text('catatan_sekolah')->nullable();
                $table->text('catatan_superadmin')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('verified_by')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'status']);
            });
        }

        if (! Schema::hasTable('platform_settings')) {
            Schema::create('platform_settings', function (Blueprint $table) {
                $table->id();
                $table->string('kunci', 100)->unique();
                $table->text('nilai')->nullable();
                $table->boolean('is_encrypted')->default(false);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('tenant_invoices');
    }
};
