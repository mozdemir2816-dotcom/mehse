<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı paylaşımlı sunucuda (SSH olmadan deploy/onbellek.mjs üzerinden)
 * Toolbox Saha Oturumları (`toolbox_oturumlari` ve `toolbox_katilimcilari`)
 * tablolarını idempotent biçimde kurar / doğrular.
 */
class KurulumToolbox extends Command
{
    protected $signature = 'kurulum:toolbox';

    protected $description = 'Toolbox Saha Oturumları ve Katılımcı Yoklama tablolarını idempotent kurar.';

    public function handle(): int
    {
        if (! Schema::hasTable('toolbox_oturumlari')) {
            Schema::create('toolbox_oturumlari', function (Blueprint $table) {
                $table->id();
                $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
                $table->foreignId('olusturan_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('sablon_anahtari', 80)->nullable()->index();
                $table->string('baslik');
                $table->string('kategori', 80)->default('genel');
                $table->date('tarih');
                $table->string('saat', 10)->nullable();
                $table->string('calisma_alani', 150)->nullable();
                $table->string('egitimi_veren_ad_soyad', 150);
                $table->unsignedSmallInteger('sure_dk')->default(5);
                $table->json('konusma_maddeleri')->nullable();
                $table->json('sorulacak_sorular')->nullable();
                $table->text('ozet_notlar')->nullable();
                $table->string('durum', 20)->default('tamamlandi')->index();
                $table->string('foto_yolu', 255)->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['firma_id', 'tarih']);
            });
            $this->info('toolbox_oturumlari tablosu oluşturuldu.');
        } else {
            $this->line('toolbox_oturumlari tablosu zaten mevcut.');
        }

        if (! Schema::hasTable('toolbox_katilimcilari')) {
            Schema::create('toolbox_katilimcilari', function (Blueprint $table) {
                $table->id();
                $table->foreignId('toolbox_oturumu_id')->constrained('toolbox_oturumlari')->cascadeOnDelete();
                $table->foreignId('calisan_id')->nullable()->constrained('calisanlar')->nullOnDelete();
                $table->string('ad_soyad', 150);
                $table->string('gorev', 120)->nullable();
                $table->text('imza_data')->nullable();
                $table->boolean('katildi')->default(true);
                $table->timestamps();

                $table->index(['toolbox_oturumu_id', 'calisan_id']);
            });
            $this->info('toolbox_katilimcilari tablosu oluşturuldu.');
        } else {
            $this->line('toolbox_katilimcilari tablosu zaten mevcut.');
        }

        $this->line('KURULUM_TAMAM');

        return self::SUCCESS;
    }
}
