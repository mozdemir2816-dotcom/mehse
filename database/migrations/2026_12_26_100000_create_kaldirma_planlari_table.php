<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kaldirma_planlari', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('firma_id')->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('is_ekipmani_id')->nullable()->index();
            $table->string('belge_no', 40)->nullable();
            $table->string('plan_adi', 160);
            $table->string('calisma_alani', 160)->nullable();
            $table->date('plan_tarihi');
            $table->string('durum', 24)->default('taslak'); // taslak|onay_bekliyor|onaylandi|tamamlandi|iptal
            $table->string('kaldirma_sinifi', 24)->default('standart'); // standart|kritik

            // Vinç künyesi (seçilen ekipmanın anlık fotoğrafı — geçmiş belge bozulmaz)
            $table->string('vinc_tipi', 32)->default('mobil'); // mobil|kule|koprulu_tavan|hiyap|teleskopik
            $table->string('vinc_adi', 160)->nullable();
            $table->string('vinc_seri_no', 80)->nullable();
            $table->date('vinc_vize_tarihi')->nullable();
            $table->string('vinc_vize_durumu', 24)->nullable();

            // Yük & geometri hesap alanları
            $table->string('yuk_tanimi', 200)->nullable();
            $table->decimal('yuk_agirligi_kg', 10, 2)->default(0);
            $table->decimal('dara_agirligi_kg', 10, 2)->default(0);
            $table->decimal('toplam_yuk_kg', 10, 2)->default(0);
            $table->decimal('vinc_kapasitesi_kg', 10, 2)->default(0);
            $table->decimal('calisma_yaricapi_m', 6, 2)->default(0);
            $table->decimal('bom_uzunlugu_m', 6, 2)->default(0);
            $table->decimal('kaldirma_yuksekligi_m', 6, 2)->default(0);
            $table->decimal('bom_acisi_derece', 5, 1)->nullable();
            $table->decimal('doluluk_orani', 6, 1)->default(0);
            $table->string('risk_seviyesi', 16)->default('yesil'); // yesil|sari|kirmizi

            // Sapan/aksesuar, saha kontrol listesi ve imzalar
            $table->json('sapan_bilgisi')->nullable();
            $table->json('kontrol_listesi')->nullable();
            $table->json('imzalar')->nullable();
            $table->text('ozel_notlar')->nullable();
            $table->timestamps();

            $table->index(['firma_id', 'plan_tarihi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kaldirma_planlari');
    }
};
