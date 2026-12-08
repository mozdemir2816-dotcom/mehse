<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı sunucuda (SSH olmadan) on_bilgilendirmeler tablosuna [H1] hukuki ispat sütunlarını ekler.
 */
class KurulumHukukiIspat extends Command
{
    protected $signature = 'kurulum:hukuki-ispat';

    protected $description = 'Ön Bilgilendirme tebellüğ ispat sütunlarını (IP, UA, isyeri_hesabi_id, dosya_sha256) idempotent kurar.';

    public function handle(): int
    {
        if (! Schema::hasTable('on_bilgilendirmeler')) {
            $this->error('on_bilgilendirmeler tablosu bulunamadı.');

            return self::FAILURE;
        }

        $eklenen = [];
        Schema::table('on_bilgilendirmeler', function (Blueprint $table) use (&$eklenen): void {
            if (! Schema::hasColumn('on_bilgilendirmeler', 'isyeri_onay_ip')) {
                $table->string('isyeri_onay_ip', 45)->nullable()->after('isyeri_onaylayan');
                $eklenen[] = 'isyeri_onay_ip';
            }
            if (! Schema::hasColumn('on_bilgilendirmeler', 'isyeri_onay_ua')) {
                $table->string('isyeri_onay_ua', 500)->nullable()->after('isyeri_onay_ip');
                $eklenen[] = 'isyeri_onay_ua';
            }
            if (! Schema::hasColumn('on_bilgilendirmeler', 'isyeri_hesabi_id')) {
                $table->unsignedBigInteger('isyeri_hesabi_id')->nullable()->after('isyeri_onay_ua');
                $eklenen[] = 'isyeri_hesabi_id';
            }
            if (! Schema::hasColumn('on_bilgilendirmeler', 'dosya_sha256')) {
                $table->char('dosya_sha256', 64)->nullable()->after('dosya_yolu');
                $eklenen[] = 'dosya_sha256';
            }
        });

        $this->info($eklenen ? 'Eklenen sütunlar: '.implode(', ', $eklenen) : 'Tüm hukuki ispat sütunları zaten mevcut.');

        return self::SUCCESS;
    }
}
