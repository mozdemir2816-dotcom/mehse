<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('saha_bulgulari')) {
            return;
        }

        Schema::table('saha_bulgulari', function (Blueprint $table): void {
            if (! Schema::hasColumn('saha_bulgulari', 'closed_at')) {
                $table->timestamp('closed_at')->nullable()->after('kapanis_tarihi');
            }
            if (! Schema::hasColumn('saha_bulgulari', 'closed_by')) {
                $table->unsignedBigInteger('closed_by')->nullable()->after('closed_at');
                $table->index('closed_by');
            }
            if (! Schema::hasColumn('saha_bulgulari', 'closed_by_name')) {
                $table->string('closed_by_name', 190)->nullable()->after('closed_by');
            }
        });

        // Mevcut kapatılmış kayıtların closed_at değerini geriye dönük doldur (veri kaybı olmasın).
        DB::table('saha_bulgulari')
            ->where('durum', 'kapandi')
            ->whereNull('closed_at')
            ->update([
                'closed_at' => DB::raw('COALESCE(kapanis_tarihi, updated_at, created_at)'),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('saha_bulgulari')) {
            return;
        }

        Schema::table('saha_bulgulari', function (Blueprint $table): void {
            $cols = array_values(array_filter(
                ['closed_at', 'closed_by', 'closed_by_name'],
                fn (string $c) => Schema::hasColumn('saha_bulgulari', $c),
            ));

            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
