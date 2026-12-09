<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('saglik_tahlil_dosyalari')) {
            return;
        }

        Schema::create('saglik_tahlil_dosyalari', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
            $table->foreignId('calisan_id')->constrained('calisanlar')->cascadeOnDelete();
            $table->foreignId('muayene_formu_id')->nullable()->constrained('muayene_formlari')->nullOnDelete();
            $table->foreignId('yukleyen_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('baslik', 180);
            $table->string('tetkik_turu', 60)->default('diger');
            $table->string('dosya_yolu', 500);
            $table->string('orijinal_ad', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('boyut')->default(0);
            $table->char('sha256', 64)->nullable();
            $table->timestamps();

            $table->index(['firma_id', 'calisan_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saglik_tahlil_dosyalari');
    }
};
