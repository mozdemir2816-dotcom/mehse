<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('whatsapp_loglari')) {
            return;
        }

        Schema::create('whatsapp_loglari', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('firma_id')
                ->nullable()
                ->constrained('firmalar')
                ->nullOnDelete();
            $table->string('hedef_telefon', 32)->index();
            $table->string('tur', 32)->index();
            $table->string('sablon_adi', 120);
            $table->string('durum', 20)->index();
            $table->string('meta_message_id', 160)->nullable();
            $table->text('hata_mesaji')->nullable();
            $table->string('dedup_anahtari', 160)->nullable()->index();
            $table->timestamps();

            $table->index(['firma_id', 'tur', 'created_at'], 'wa_log_firma_tur_tarih_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_loglari');
    }
};
