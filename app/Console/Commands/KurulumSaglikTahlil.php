<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı MySQL veritabanına KVKK gizli tahlil/tetkik dosyaları tablosunu (saglik_tahlil_dosyalari)
 * idempotent olarak ekler.
 */
class KurulumSaglikTahlil extends Command
{
    protected $signature = 'kurulum:saglik-tahlil';

    protected $description = 'KVKK gizli saglik_tahlil_dosyalari tablosunu idempotent olusturur.';

    public function handle(): int
    {
        if (! Schema::hasTable('saglik_tahlil_dosyalari')) {
            Schema::create('saglik_tahlil_dosyalari', function (Blueprint $table) {
                $table->id();
                $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
                $table->foreignId('calisan_id')->constrained('calisanlar')->cascadeOnDelete();
                $table->foreignId('muayene_formu_id')->nullable()->constrained('muayene_formlari')->nullOnDelete();
                $table->foreignId('yukleyen_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('baslik', 180);
                $table->string('tetkik_turu', 60)->default('diger');
                $table->string('dosya_yolu', 500);
                $table->string('orijinal_ad', 255);
                $table->string('mime_type', 120)->nullable();
                $table->unsignedBigInteger('boyut')->default(0);
                $table->char('sha256', 64)->nullable();
                $table->timestamps();

                $table->index(['firma_id', 'calisan_id']);
            });
            $this->info('saglik_tahlil_dosyalari tablosu olusturuldu.');
        } else {
            $this->info('saglik_tahlil_dosyalari tablosu zaten mevcut.');
        }

        return self::SUCCESS;
    }
}
