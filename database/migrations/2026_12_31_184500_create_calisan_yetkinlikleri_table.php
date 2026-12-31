<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('calisan_yetkinlikleri')) {
            return;
        }

        Schema::create('calisan_yetkinlikleri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
            $table->foreignId('calisan_id')->constrained('calisanlar')->cascadeOnDelete();
            $table->string('yetkinlik_kodu', 60);
            $table->boolean('zorunlu_mu')->default(true);
            $table->date('tamamlanma_tarihi')->nullable();
            $table->date('gecerlilik_bitis')->nullable();
            $table->string('belge_no', 100)->nullable();
            $table->string('kurum', 150)->nullable();
            $table->string('not', 255)->nullable();
            $table->timestamps();

            $table->unique(['calisan_id', 'yetkinlik_kodu']);
            $table->index(['firma_id', 'yetkinlik_kodu']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calisan_yetkinlikleri');
    }
};
