<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * İSG Kurtarma Planı modülü (kurtarma-plani):
 * - kurtarma_planlari: senaryo bazlı kurtarma planları, bloklayıcı hazırlık kapısı ve İş İzni (PTW) bağı
 * - kurtarma_ekip_uyeleri: 10 dinamik rol + firma çalışanları entegrasyonu
 * - kurtarma_ekipman_kontrolleri: 28 ekipmanlık Var / Eksik / Gerekmiyor kontrol listesi
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kurtarma_planlari', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
            $table->foreignId('is_izin_formu_id')->nullable()->constrained('is_izin_formlari')->nullOnDelete();
            $table->foreignId('olusturan_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('plan_kodu')->unique();
            $table->string('baslik');
            $table->string('senaryo_kodu')->index();
            $table->string('calisma_alani');
            $table->string('risk_seviyesi')->default('kritik');
            $table->unsignedInteger('hedef_mudahale_dakika')->default(15);
            $table->text('fizyolojik_esik_notu')->nullable();
            $table->string('hazirlik_durumu')->default('taslak')->index();
            $table->unsignedInteger('eksik_ekipman_sayisi')->default(0);

            $table->json('dis_yardim_kurumlari')->nullable();
            $table->json('yapilmayacaklar')->nullable();
            $table->date('tatbikat_tarihi')->nullable();
            $table->text('tatbikat_notlari')->nullable();
            $table->json('imza_durumu')->nullable();
            $table->boolean('aktif_mi')->default(true);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['firma_id', 'aktif_mi']);
        });

        Schema::create('kurtarma_ekip_uyeleri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kurtarma_plani_id')->constrained('kurtarma_planlari')->cascadeOnDelete();
            $table->foreignId('calisan_id')->nullable()->constrained('calisanlar')->nullOnDelete();

            $table->string('rol_kodu');
            $table->string('rol_adi');
            $table->string('ad_soyad');
            $table->string('telefon')->nullable();
            $table->string('yetkinlik_notu')->nullable();
            $table->boolean('yedek_mi')->default(false);

            $table->timestamps();

            $table->index(['kurtarma_plani_id', 'rol_kodu']);
        });

        Schema::create('kurtarma_ekipman_kontrolleri', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kurtarma_plani_id')->constrained('kurtarma_planlari')->cascadeOnDelete();

            $table->string('ekipman_kodu');
            $table->string('ekipman_adi');
            $table->string('kategori');
            $table->boolean('zorunlu_mu')->default(true);
            $table->string('durum')->default('eksik');
            $table->unsignedInteger('adet')->default(1);
            $table->date('son_kontrol_tarihi')->nullable();
            $table->string('not')->nullable();

            $table->timestamps();

            $table->index(['kurtarma_plani_id', 'durum']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kurtarma_ekipman_kontrolleri');
        Schema::dropIfExists('kurtarma_ekip_uyeleri');
        Schema::dropIfExists('kurtarma_planlari');
    }
};
