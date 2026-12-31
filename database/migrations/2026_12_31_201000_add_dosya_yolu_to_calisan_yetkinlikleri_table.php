<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('calisan_yetkinlikleri') && ! Schema::hasColumn('calisan_yetkinlikleri', 'dosya_yolu')) {
            Schema::table('calisan_yetkinlikleri', function (Blueprint $table) {
                $table->string('dosya_yolu', 255)->nullable()->after('kurum');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('calisan_yetkinlikleri') && Schema::hasColumn('calisan_yetkinlikleri', 'dosya_yolu')) {
            Schema::table('calisan_yetkinlikleri', function (Blueprint $table) {
                $table->dropColumn('dosya_yolu');
            });
        }
    }
};
