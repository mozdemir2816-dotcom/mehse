<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('soru_bankasi_sorulari', function (Blueprint $table): void {
            $table->foreignId('firma_id')
                ->nullable()
                ->after('user_id')
                ->constrained('firmalar')
                ->nullOnDelete();

            $table->index(['firma_id', 'durum']);
        });
    }

    public function down(): void
    {
        Schema::table('soru_bankasi_sorulari', function (Blueprint $table): void {
            $table->dropIndex(['firma_id', 'durum']);
            $table->dropConstrainedForeignId('firma_id');
        });
    }
};
