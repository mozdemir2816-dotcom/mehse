<?php

namespace App\Console\Commands;

use App\Support\TebligServisi;
use Illuminate\Console\Command;

/**
 * Cevapsız kalan (onaylanmamış) işveren tebliğlerine otomatik hatırlatma gönderir
 * ve teblig_loglari tablosuna REMINDER_SENT olarak işler:
 *  - HAYATI_TEHLIKE: 24 saat
 *  - Diğer kategoriler: 3 gün
 */
class TebligHatirlat extends Command
{
    protected $signature = 'teblig:hatirlat';

    protected $description = 'Süresi içinde tebellüğ edilmeyen işveren tebliğlerine otomatik hatırlatma gönderir ve loglar.';

    public function handle(): int
    {
        $adet = TebligServisi::hatirlatmalariCalistir();
        $this->info("{$adet} cevapsız tebliğ için otomatik hatırlatma gönderildi ve REMINDER_SENT olarak loglandı.");

        return self::SUCCESS;
    }
}
