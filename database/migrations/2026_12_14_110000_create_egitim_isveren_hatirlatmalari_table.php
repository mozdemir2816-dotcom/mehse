<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online eğitim işveren hatırlatması (14.12.2026): eğitimi bitirmeyen personel listesi işverene
 * e-postayla gider; her gönderim kaydedilir (otomatik gönderim aralığı buradan hesaplanır).
 * Firma ayarına otomatik hatırlatmayı kapatma seçeneği eklenir.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('egitim_isveren_hatirlatmalari')) {
            Schema::create('egitim_isveren_hatirlatmalari', function (Blueprint $table) {
                $table->id();
                $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('otomatik')->default(false);
                $table->unsignedInteger('kisi_sayisi')->default(0);
                $table->string('eposta')->nullable();
                $table->timestamps();

                $table->index(['firma_id', 'created_at']);
            });
        }

        if (Schema::hasTable('uzaktan_egitim_firma_ayarlari') && ! Schema::hasColumn('uzaktan_egitim_firma_ayarlari', 'isveren_hatirlatma')) {
            Schema::table('uzaktan_egitim_firma_ayarlari', function (Blueprint $table) {
                $table->boolean('isveren_hatirlatma')->default(true)->after('calisan_imza_alani');
            });
        }
    }

    public function down(): void
    {
        Schema::table('uzaktan_egitim_firma_ayarlari', fn (Blueprint $t) => $t->dropColumn('isveren_hatirlatma'));
        Schema::dropIfExists('egitim_isveren_hatirlatmalari');
    }
};
