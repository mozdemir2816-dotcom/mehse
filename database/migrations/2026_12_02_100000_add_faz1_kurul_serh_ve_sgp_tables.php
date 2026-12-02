<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kurul_toplantilari')) {
            Schema::table('kurul_toplantilari', function (Blueprint $table): void {
                if (! Schema::hasColumn('kurul_toplantilari', 'serhler')) {
                    $table->json('serhler')->nullable()->after('kararlar');
                }
                if (! Schema::hasColumn('kurul_toplantilari', 'surum_gecmisi')) {
                    $table->json('surum_gecmisi')->nullable()->after('serhler');
                }
            });
        }

        if (! Schema::hasTable('saglik_guvenlik_planlari')) {
            Schema::create('saglik_guvenlik_planlari', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
                $table->string('dokuman_no', 50)->nullable();
                $table->string('revizyon_no', 20)->default('00');
                $table->date('hazirlama_tarihi')->nullable();
                $table->string('proje_adi')->nullable();
                $table->text('proje_tanimi')->nullable();
                $table->string('isin_sahibi')->nullable();
                $table->string('yapi_denetim_firmasi')->nullable();
                $table->text('yapi_acik_adresi')->nullable();
                $table->text('tebligat_adresi')->nullable();
                $table->string('tel_fax', 100)->nullable();
                $table->string('web_adresi', 150)->nullable();
                $table->date('proje_baslama_tarihi')->nullable();
                $table->date('proje_bitis_tarihi')->nullable();
                $table->unsignedInteger('tahmini_sure_gun')->default(90);
                $table->unsignedInteger('azami_calisan')->default(25);
                $table->unsignedInteger('toplam_yevmiye')->default(2250);
                $table->boolean('ek3_zorunlu')->default(true);
                // Proje sorumlusu & koordinatörler & temsilci
                $table->string('proje_sorumlusu_adi')->nullable();
                $table->string('proje_sorumlusu_tc', 20)->nullable();
                $table->string('proje_sorumlusu_meslek', 120)->nullable();
                $table->string('proje_sorumlusu_gsm', 40)->nullable();
                $table->string('hazirlik_koordinatoru_adi')->nullable();
                $table->string('hazirlik_koordinatoru_tc', 20)->nullable();
                $table->string('hazirlik_koordinatoru_meslek', 120)->nullable();
                $table->string('hazirlik_koordinatoru_gsm', 40)->nullable();
                $table->string('uygulama_koordinatoru_adi')->nullable();
                $table->string('uygulama_koordinatoru_tc', 20)->nullable();
                $table->string('uygulama_koordinatoru_meslek', 120)->nullable();
                $table->string('uygulama_koordinatoru_gsm', 40)->nullable();
                $table->string('calisan_temsilcisi_adi')->nullable();
                $table->string('calisan_temsilcisi_tc', 20)->nullable();
                $table->string('calisan_temsilcisi_gorevi', 120)->nullable();
                $table->string('calisan_temsilcisi_gsm', 40)->nullable();
                // Ana yüklenici
                $table->string('ana_yuklenici_unvani')->nullable();
                $table->string('ana_yuklenici_isveren')->nullable();
                $table->string('ana_yuklenici_sgk_no', 60)->nullable();
                $table->text('ana_yuklenici_adres')->nullable();
                $table->string('ana_yuklenici_gsm', 40)->nullable();
                // JSON listeler
                $table->json('alt_isverenler')->nullable();
                $table->json('kendi_namina_calisanlar')->nullable();
                $table->json('fazlar')->nullable();
                $table->text('ozel_kurallar')->nullable();
                $table->string('durum', 30)->default('aktif');
                $table->timestamps();

                $table->index(['firma_id', 'hazirlama_tarihi']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('saglik_guvenlik_planlari');

        if (Schema::hasTable('kurul_toplantilari')) {
            Schema::table('kurul_toplantilari', function (Blueprint $table): void {
                if (Schema::hasColumn('kurul_toplantilari', 'surum_gecmisi')) {
                    $table->dropColumn('surum_gecmisi');
                }
                if (Schema::hasColumn('kurul_toplantilari', 'serhler')) {
                    $table->dropColumn('serhler');
                }
            });
        }
    }
};
