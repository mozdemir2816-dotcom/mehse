<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kullanıcıların panel içinden gönderdiği görüş / hata / soru bildirimleri (11.12.2026). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('geri_bildirimler')) {
            return;
        }

        Schema::create('geri_bildirimler', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tur', 20); // hata, oneri, soru
            $table->text('mesaj');
            $table->string('sayfa_adresi', 500)->nullable();
            $table->string('tarayici', 250)->nullable();
            $table->string('ekran_goruntusu')->nullable(); // local (özel) disk yolu
            $table->string('durum', 20)->default('yeni'); // yeni, inceleniyor, cozuldu
            $table->text('yonetici_notu')->nullable();
            $table->timestamps();

            $table->index(['durum', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geri_bildirimler');
    }
};
