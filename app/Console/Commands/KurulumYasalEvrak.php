<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı paylaşımlı sunucuda (SSH olmadan deploy/onbellek.mjs üzerinden)
 * `yasal_evraklar` tablosunu idempotent biçimde oluşturur.
 */
class KurulumYasalEvrak extends Command
{
    protected $signature = 'kurulum:yasal-evrak';

    protected $description = 'Yasal Evrak & Sözleşme Geri Sayım tablosunu (yasal_evraklar) idempotent kurar.';

    public function handle(): int
    {
        if (! Schema::hasTable('yasal_evraklar')) {
            Schema::create('yasal_evraklar', function (Blueprint $table) {
                $table->id();
                $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
                $table->foreignId('olusturan_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('kategori', 60)->default('diger');
                $table->string('baslik');
                $table->string('belge_no', 100)->nullable();
                $table->date('baslangic_tarihi')->nullable();
                $table->date('bitis_tarihi');
                $table->unsignedInteger('hatirlatma_gun')->default(30);
                $table->string('durum', 20)->default('aktif');
                $table->string('dosya_yolu')->nullable();
                $table->text('aciklama')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['firma_id', 'durum', 'bitis_tarihi']);
            });
            $this->info('yasal_evraklar tablosu oluşturuldu.');
        } else {
            $this->info('yasal_evraklar tablosu zaten mevcut.');
        }

        $this->line('KURULUM_TAMAM');

        return self::SUCCESS;
    }
}
