<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('yasal_evraklar')) {
            return;
        }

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
    }

    public function down(): void
    {
        Schema::dropIfExists('yasal_evraklar');
    }
};
