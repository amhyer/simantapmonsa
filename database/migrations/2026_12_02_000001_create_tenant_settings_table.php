<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('scope', 32);
            $table->string('key', 120);
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(['scope', 'key'], 'tenant_settings_scope_key_unique');
            $table->index(['tenant_id', 'key'], 'tenant_settings_tenant_key_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_settings');
    }
};
