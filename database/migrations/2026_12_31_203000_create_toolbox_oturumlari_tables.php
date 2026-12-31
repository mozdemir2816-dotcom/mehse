<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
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
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('toolbox_katilimcilari');
        Schema::dropIfExists('toolbox_oturumlari');
    }
};
