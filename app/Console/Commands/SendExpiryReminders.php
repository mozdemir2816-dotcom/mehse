<?php

namespace App\Console\Commands;

use App\Support\PeriyodikHatirlatmaServisi;
use Illuminate\Console\Command;

/**
 * Komut 1 — Periyodik İSG Süre Uyarıları (her gün 09:00 Europe/Istanbul).
 *
 * Risk Değerlendirmesi, ADEP, Ekipman Periyodik Kontrolü, İSG Eğitimleri ve
 * Sağlık Muayeneleri için 30, 15, 7 ve 0 gün eşiklerinde mükerrer korumalı
 * 3 kanallı (Sistem içi + E-posta + WhatsApp Cloud API) bildirim gönderir.
 */
class SendExpiryReminders extends Command
{
    protected $signature = 'isg:send-expiry-reminders';

    protected $description = 'Suresine 30, 15, 7 gun kalan veya bugun dolan ISG kayitlari icin 3 kanalli hatirlatma gonderir.';

    public function handle(): int
    {
        $sonuc = PeriyodikHatirlatmaServisi::calistir();

        $this->info(sprintf(
            'Periyodik süre hatırlatmaları tamamlandı: %d gönderildi, %d mükerrer/atlandı (Risk:%d, ADEP:%d, Ekipman:%d, Eğitim:%d, Muayene:%d).',
            $sonuc['gonderilen'],
            $sonuc['atlanan'],
            $sonuc['detay']['risk'] ?? 0,
            $sonuc['detay']['adep'] ?? 0,
            $sonuc['detay']['ekipman'] ?? 0,
            $sonuc['detay']['egitim'] ?? 0,
            $sonuc['detay']['muayene'] ?? 0,
        ));

        return self::SUCCESS;
    }
}
