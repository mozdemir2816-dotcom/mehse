<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('maden_sg_dokumanlari')) {
            return;
        }

        Schema::create('maden_sg_dokumanlari', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('belge_no', 64)->nullable()->index();
            $table->string('revizyon_no', 16)->default('00');
            $table->string('durum', 24)->default('taslak');
            $table->string('ocak_turu', 32)->default('acik_ocak');
            $table->string('ocak_adi')->nullable();
            $table->string('ruhsat_no', 100)->nullable();
            $table->string('daimi_nezaretci')->nullable();
            $table->string('teknik_nezaretci')->nullable();
            $table->string('igu_adi')->nullable();
            $table->string('isyeri_hekimi_adi')->nullable();
            $table->string('isveren_adi')->nullable();
            $table->unsignedInteger('calisan_sayisi')->nullable();
            $table->date('hazirlama_tarihi')->nullable();
            $table->date('gecerlilik_tarihi')->nullable();
            $table->text('havalandirma_plani')->nullable();
            $table->text('gaz_olcum_plani')->nullable();
            $table->text('tahkimat_plani')->nullable();
            $table->text('patlayici_plani')->nullable();
            $table->text('siginma_odasi_bilgisi')->nullable();
            $table->text('hayat_hatti_bilgisi')->nullable();
            $table->json('yonergeler')->nullable();
            $table->json('ofk_envanter')->nullable();
            $table->text('notlar')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maden_sg_dokumanlari');
    }
};
