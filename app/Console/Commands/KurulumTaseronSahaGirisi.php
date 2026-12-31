<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı paylaşımlı sunucuda (SSH olmadan deploy/onbellek.mjs üzerinden)
 * taşeron saha giriş & belge kapısı sütun ve tablosunu idempotent kurar.
 */
class KurulumTaseronSahaGirisi extends Command
{
    protected $signature = 'kurulum:taseron-saha-girisi';

    protected $description = 'Taşeron çalışan bitiş tarihi sütunları ve taseron_saha_girisleri tablosunu idempotent kurar.';

    public function handle(): int
    {
        if (Schema::hasTable('taseron_calisanlari')) {
            Schema::table('taseron_calisanlari', function (Blueprint $table) {
                if (! Schema::hasColumn('taseron_calisanlari', 'egitim_bitis_tarihi')) {
                    $table->date('egitim_bitis_tarihi')->nullable()->after('isg_egitim_tarihi');
                }
                if (! Schema::hasColumn('taseron_calisanlari', 'muayene_bitis_tarihi')) {
                    $table->date('muayene_bitis_tarihi')->nullable()->after('saglik_raporu_tarihi');
                }
                if (! Schema::hasColumn('taseron_calisanlari', 'myk_belge_bitis_tarihi')) {
                    $table->date('myk_belge_bitis_tarihi')->nullable()->after('muayene_bitis_tarihi');
                }
            });
            $this->info('taseron_calisanlari sütunları doğrulandı.');
        }

        if (! Schema::hasTable('taseron_saha_girisleri')) {
            Schema::create('taseron_saha_girisleri', function (Blueprint $table) {
                $table->id();
                $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
                $table->foreignId('taseron_id')->constrained('taseronlar')->cascadeOnDelete();
                $table->foreignId('taseron_calisani_id')->constrained('taseron_calisanlari')->cascadeOnDelete();
                $table->dateTime('giris_zamani');
                $table->dateTime('cikis_zamani')->nullable();
                $table->string('belge_durumu', 30)->default('uygun');
                $table->boolean('eksik_onayi_verildi')->default(false);
                $table->string('eksik_onay_notu', 255)->nullable();
                $table->foreignId('kaydeden_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['firma_id', 'cikis_zamani']);
                $table->index(['taseron_calisani_id', 'cikis_zamani']);
            });
            $this->info('taseron_saha_girisleri tablosu oluşturuldu.');
        } else {
            $this->info('taseron_saha_girisleri tablosu zaten mevcut.');
        }

        $this->line('KURULUM_TAMAM');

        return self::SUCCESS;
    }
}
