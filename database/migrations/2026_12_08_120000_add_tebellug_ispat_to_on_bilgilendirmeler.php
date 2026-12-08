<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('on_bilgilendirmeler')) {
            return;
        }

        Schema::table('on_bilgilendirmeler', function (Blueprint $table): void {
            if (! Schema::hasColumn('on_bilgilendirmeler', 'isyeri_onay_ip')) {
                $table->string('isyeri_onay_ip', 45)->nullable()->after('isyeri_onaylayan');
            }
            if (! Schema::hasColumn('on_bilgilendirmeler', 'isyeri_onay_ua')) {
                $table->string('isyeri_onay_ua', 500)->nullable()->after('isyeri_onay_ip');
            }
            if (! Schema::hasColumn('on_bilgilendirmeler', 'isyeri_hesabi_id')) {
                $table->unsignedBigInteger('isyeri_hesabi_id')->nullable()->after('isyeri_onay_ua');
            }
            if (! Schema::hasColumn('on_bilgilendirmeler', 'dosya_sha256')) {
                $table->char('dosya_sha256', 64)->nullable()->after('dosya_yolu');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('on_bilgilendirmeler')) {
            return;
        }

        Schema::table('on_bilgilendirmeler', function (Blueprint $table): void {
            $cols = array_values(array_filter(
                ['isyeri_onay_ip', 'isyeri_onay_ua', 'isyeri_hesabi_id', 'dosya_sha256'],
                fn (string $c) => Schema::hasColumn('on_bilgilendirmeler', $c),
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
