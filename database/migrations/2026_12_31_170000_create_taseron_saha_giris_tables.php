<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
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
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('taseron_saha_girisleri');

        if (Schema::hasTable('taseron_calisanlari')) {
            Schema::table('taseron_calisanlari', function (Blueprint $table) {
                foreach (['egitim_bitis_tarihi', 'muayene_bitis_tarihi', 'myk_belge_bitis_tarihi'] as $col) {
                    if (Schema::hasColumn('taseron_calisanlari', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
