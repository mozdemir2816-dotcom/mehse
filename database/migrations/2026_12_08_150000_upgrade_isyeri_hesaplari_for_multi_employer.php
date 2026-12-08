<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seçenek B — Kurumsal Çoklu Yetkili İşveren Hesabı Altyapısı:
 *  - firma_id üzerindeki unique kısıtı kaldırır (aynı firmaya birden fazla İşveren / İşveren Vekili eklenebilir).
 *  - ad_soyad, gorev, telefon, ana_hesap alanlarını ekler.
 *  - İlk girişte kendi şifresini belirleme zorunluluğu (sifre_degistirmeli) ve hukuki ispat
 *    (sifre_degistirildi_at, sifre_degistirme_ip) ile 48 saatlik tek kullanımlık davet/sıfırlama token'ı ekler.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('isyeri_hesaplari')) {
            return;
        }

        // firma_id unique kısıtını güvenli biçimde kaldırıp normal index'e çevir
        Schema::table('isyeri_hesaplari', function (Blueprint $table): void {
            try {
                $table->dropUnique('isyeri_hesaplari_firma_id_unique');
            } catch (\Throwable) {
                // Zaten kaldırılmış olabilir
            }
        });

        Schema::table('isyeri_hesaplari', function (Blueprint $table): void {
            $table->index('firma_id', 'isyeri_hesaplari_firma_id_index');

            if (! Schema::hasColumn('isyeri_hesaplari', 'ad_soyad')) {
                $table->string('ad_soyad', 140)->nullable()->after('firma_id');
            }
            if (! Schema::hasColumn('isyeri_hesaplari', 'gorev')) {
                $table->string('gorev', 120)->nullable()->after('ad_soyad');
            }
            if (! Schema::hasColumn('isyeri_hesaplari', 'telefon')) {
                $table->string('telefon', 40)->nullable()->after('eposta');
            }
            if (! Schema::hasColumn('isyeri_hesaplari', 'ana_hesap')) {
                $table->boolean('ana_hesap')->default(false)->after('aktif');
            }
            if (! Schema::hasColumn('isyeri_hesaplari', 'sifre_degistirmeli')) {
                $table->boolean('sifre_degistirmeli')->default(false)->after('ana_hesap');
            }
            if (! Schema::hasColumn('isyeri_hesaplari', 'sifre_degistirildi_at')) {
                $table->timestamp('sifre_degistirildi_at')->nullable()->after('sifre_degistirmeli');
            }
            if (! Schema::hasColumn('isyeri_hesaplari', 'sifre_degistirme_ip')) {
                $table->string('sifre_degistirme_ip', 45)->nullable()->after('sifre_degistirildi_at');
            }
            if (! Schema::hasColumn('isyeri_hesaplari', 'davet_token_hash')) {
                $table->string('davet_token_hash', 64)->nullable()->index()->after('sifre_degistirme_ip');
            }
            if (! Schema::hasColumn('isyeri_hesaplari', 'davet_son_gecerlilik_at')) {
                $table->timestamp('davet_son_gecerlilik_at')->nullable()->after('davet_token_hash');
            }
            if (! Schema::hasColumn('isyeri_hesaplari', 'davet_gonderildi_at')) {
                $table->timestamp('davet_gonderildi_at')->nullable()->after('davet_son_gecerlilik_at');
            }
        });

        // Mevcut tekil firma hesaplarını ana_hesap = true olarak işaretle
        DB::table('isyeri_hesaplari')->where('ana_hesap', false)->update(['ana_hesap' => true]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('isyeri_hesaplari')) {
            return;
        }

        Schema::table('isyeri_hesaplari', function (Blueprint $table): void {
            $sutunlar = array_values(array_filter([
                'ad_soyad', 'gorev', 'telefon', 'ana_hesap', 'sifre_degistirmeli',
                'sifre_degistirildi_at', 'sifre_degistirme_ip',
                'davet_token_hash', 'davet_son_gecerlilik_at', 'davet_gonderildi_at',
            ], fn (string $c) => Schema::hasColumn('isyeri_hesaplari', $c)));

            if ($sutunlar !== []) {
                $table->dropColumn($sutunlar);
            }
        });
    }
};
