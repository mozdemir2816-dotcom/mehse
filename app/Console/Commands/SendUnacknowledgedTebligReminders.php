<?php

namespace App\Console\Commands;

use App\Support\TebligServisi;
use Illuminate\Console\Command;

/**
 * Komut 2 — Cevapsız Tebliğ Hatırlatması (her saat başı Europe/Istanbul).
 *
 * SENT / VIEWED durumundaki tebliğlerde:
 *  - HAYATI_TEHLIKE: gönderimden veya son hatırlatmadan 24 saat geçtiyse,
 *  - Diğer kategoriler: 72 saat geçtiyse
 * işverene 3 kanallı (Sistem içi + E-posta + WhatsApp) acil onay hatırlatması
 * gönderir ve teblig_loglari tablosuna REMINDER_SENT olayı kaydeder.
 */
class SendUnacknowledgedTebligReminders extends Command
{
    protected $signature = 'isg:send-unacknowledged-teblig-reminders';

    protected $description = 'Onaylanmamis (SENT/VIEWED) isveren tebligleri icin 24s/72s acil hatirlatma gonderir ve REMINDER_SENT loglar.';

    public function handle(): int
    {
        $adet = TebligServisi::hatirlatmalariCalistir();

        $this->info("{$adet} cevapsız tebliğ için 3 kanallı acil onay hatırlatması gönderildi ve REMINDER_SENT olarak loglandı.");

        return self::SUCCESS;
    }
}
