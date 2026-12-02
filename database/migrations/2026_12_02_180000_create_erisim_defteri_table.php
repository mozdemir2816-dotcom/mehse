<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('erisim_defteri')) {
            return;
        }

        Schema::create('erisim_defteri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('firma_id')->nullable()->constrained('firmalar')->cascadeOnDelete();
            $table->string('kullanici_adi')->nullable();
            $table->string('islem', 64)->index();
            $table->string('hedef', 120)->nullable();
            $table->text('detay')->nullable();
            $table->string('ip_adresi', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erisim_defteri');
    }
};
