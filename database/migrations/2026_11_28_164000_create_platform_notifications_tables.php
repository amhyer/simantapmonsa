<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('platform_notifications')) {
            Schema::create('platform_notifications', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                // null = Broadcast ke semua sekolah aktif; diisi = khusus 1 sekolah
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('judul', 180);
                $table->text('pesan');
                // info | warning | critical
                $table->string('tingkat', 20)->default('info');
                // Rute atau path tujuan opsional (misal: /akun/keamanan/mfa atau /admin/backup)
                $table->string('tautan_aksi', 255)->nullable();
                $table->string('label_aksi', 80)->nullable();
                $table->boolean('wajib_tindak_lanjut')->default(false);
                $table->date('batas_waktu')->nullable();
                $table->boolean('aktif')->default(true);
                $table->timestamps();

                $table->index(['tenant_id', 'aktif', 'created_at']);
            });
        }

        if (! Schema::hasTable('platform_notification_receipts')) {
            Schema::create('platform_notification_receipts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('notification_id')->constrained('platform_notifications')->cascadeOnDelete();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('read_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('read_at')->nullable();
                $table->timestamp('acknowledged_at')->nullable();
                $table->text('tanggapan_sekolah')->nullable();
                $table->timestamp('replied_at')->nullable();
                $table->timestamps();

                $table->unique(['notification_id', 'tenant_id'], 'plat_notif_receipt_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_notification_receipts');
        Schema::dropIfExists('platform_notifications');
    }
};
