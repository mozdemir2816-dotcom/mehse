<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı sunucuda (SSH olmadan) isyeri_hesaplari tablosunu Seçenek B (Çoklu Yetkili İşveren +
 * İlk Girişte Şifre Belirleme + 48 Saatlik Davet Token'ı) yapısına idempotent olarak yükseltir.
 */
class KurulumIsyeriCokluYetkili extends Command
{
    protected $signature = 'kurulum:isyeri-coklu-yetkili';

    protected $description = 'isyeri_hesaplari tablosunu coklu isveren/vekil yetkili ve davet/sifre-belirleme yapisina yukseltir.';

    public function handle(): int
    {
        if (! Schema::hasTable('isyeri_hesaplari')) {
            $this->error('isyeri_hesaplari tablosu bulunamadı.');

            return self::FAILURE;
        }

        // MySQL'de firma_id unique index'i varsa kaldırıp normal index ekle
        $uniqueVar = DB::select("SHOW INDEX FROM isyeri_hesaplari WHERE Key_name = 'isyeri_hesaplari_firma_id_unique'");
        if ($uniqueVar !== []) {
            DB::statement('ALTER TABLE isyeri_hesaplari DROP INDEX isyeri_hesaplari_firma_id_unique');
            $this->info('isyeri_hesaplari_firma_id_unique kaldırıldı (çoklu yetkili aktif).');
        }

        $normalIndexVar = DB::select("SHOW INDEX FROM isyeri_hesaplari WHERE Key_name = 'isyeri_hesaplari_firma_id_index'");
        if ($normalIndexVar === []) {
            DB::statement('ALTER TABLE isyeri_hesaplari ADD INDEX isyeri_hesaplari_firma_id_index (firma_id)');
            $this->info('isyeri_hesaplari_firma_id_index eklendi.');
        }

        Schema::table('isyeri_hesaplari', function (Blueprint $table): void {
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

        // Mevcut hesaplarda ana_hesap boş/false olan ilk firma hesabını ana_hesap yap
        $firmaIdleri = DB::table('isyeri_hesaplari')->distinct()->pluck('firma_id');
        foreach ($firmaIdleri as $fid) {
            $anaVar = DB::table('isyeri_hesaplari')->where('firma_id', $fid)->where('ana_hesap', true)->exists();
            if (! $anaVar) {
                $ilkId = DB::table('isyeri_hesaplari')->where('firma_id', $fid)->orderBy('id')->value('id');
                if ($ilkId) {
                    DB::table('isyeri_hesaplari')->where('id', $ilkId)->update(['ana_hesap' => true]);
                }
            }
        }

        $this->info('isyeri_hesaplari çoklu yetkili sütunları güncellendi.');

        return self::SUCCESS;
    }
}
