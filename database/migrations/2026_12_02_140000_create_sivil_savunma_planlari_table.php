<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sivil_savunma_planlari')) {
            return;
        }

        Schema::create('sivil_savunma_planlari', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('belge_no', 64)->nullable()->index();
            $table->string('revizyon_no', 16)->default('00');
            $table->string('durum', 24)->default('taslak');
            $table->date('hazirlama_tarihi')->nullable();
            $table->date('gecerlilik_tarihi')->nullable();
            $table->date('onay_tarihi')->nullable();
            $table->string('tesis_adi')->nullable();
            $table->string('faaliyet_konusu')->nullable();
            $table->unsignedInteger('calisan_sayisi')->nullable();
            $table->unsignedTinyInteger('vardiya_sayisi')->default(1);
            $table->string('sivil_savunma_amiri')->nullable();
            $table->string('sivil_savunma_uzmani')->nullable();
            $table->string('igu_adi')->nullable();
            $table->string('isyeri_hekimi_adi')->nullable();
            $table->string('isveren_adi')->nullable();
            $table->string('siginak_durumu')->nullable();
            $table->string('toplanma_alani')->nullable();
            $table->text('bolum_1_tesis_bilgileri')->nullable();
            $table->text('bolum_2_ikaz_alarm')->nullable();
            $table->text('bolum_3_tahliye_siginak')->nullable();
            $table->text('bolum_4_koruma_guvenlik')->nullable();
            $table->text('bolum_5_yangin_kurtarma')->nullable();
            $table->text('bolum_6_egitim_tatbikat')->nullable();
            $table->json('servisler')->nullable();
            $table->json('onemli_evraklar')->nullable();
            $table->json('acil_telefonlar')->nullable();
            $table->text('notlar')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sivil_savunma_planlari');
    }
};
