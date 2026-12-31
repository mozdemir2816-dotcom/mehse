<?php

use App\Models\Basvuru;
use App\Models\Firma;
use App\Models\TeklifTalebi;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Canlı sunucuda proc_open kapalı (14.10.2026): Schedule::command() görevi ayrı süreç olarak
// başlatamıyor, bu yüzden görevler Schedule::call() + Artisan::call() ile aynı süreçte çalışır.
// cPanel cron her dakika "/usr/local/bin/php artisan schedule:run" çalıştırır.

// [K3 · 10.12.2026] Kuyruk işleyicisi: QUEUE_CONNECTION=database iken bildirimler (DÖF, tebliğ, WhatsApp,
// süre uyarıları) ve evrak paketi işleri jobs tablosunda bekler. Paylaşımlı sunucuda sürekli çalışan
// worker olmadığından her dakika en fazla 45 sn kuyruğu boşaltır; boşsa hemen çıkar. İLK sırada durur
// ki uzun süren Gemini görevleri bildirimleri geciktirmesin.
Schedule::call(fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--tries' => 3, '--timeout' => 180]))
    ->name('queue:work')->everyMinute()->withoutOverlapping(5);

// Firmalar Çöp Kutusu: süresi (Firma::COP_SURESI_AY) dolanları kalıcı sil.
// KVKK saklama süreleri: teklif talepleri 1 yıl, reddedilen başvurular 1 yıl (yasal/kvkk.blade.php).
// Sunucuda cron yoksa Firmalar listesi açılırken de temizlenir (ListFirmas::mount).
Schedule::call(fn () => Artisan::call('model:prune', ['--model' => [Firma::class, TeklifTalebi::class, Basvuru::class]]))
    ->name('model:prune')->daily()->withoutOverlapping(60);

// Telefon bildirimi: her sabah yeni kritik/uyarıların özeti (App\Support\TelefonBildirimi).
Schedule::call(fn () => Artisan::call('mehse:telefon-bildirimi'))
    ->name('mehse:telefon-bildirimi')->dailyAt('08:30')->timezone('Europe/Istanbul')->withoutOverlapping(30);

// Büyük risk değerlendirmesi PDF'leri (RiskDegerlendirmesi::PDF_ARKA_PLAN_ESIGI üstü) arka planda.
Schedule::call(fn () => Artisan::call('risk:pdf-uret'))
    ->name('risk:pdf-uret')->everyMinute()->withoutOverlapping(30);

// Öneri (düzeltici faaliyet) metni boş risk maddeleri Gemini ile doldurulur; boş kalmayınca anında biter.
Schedule::call(fn () => Artisan::call('risk:oneri-tamamla'))
    ->name('risk:oneri-tamamla')->everyMinute()->withoutOverlapping(10);

// "Eksik Puan/Önlemleri AI ile Tamamla" kuyruğu: dakikada bir istekte 25 madde (02.11.2026).
Schedule::call(fn () => Artisan::call('risk:puan-tamamla'))
    ->name('risk:puan-tamamla')->everyMinute()->withoutOverlapping(10);

// Kütüphane onarımı: eksik alanlı kütüphane maddeleri 15 dakikada bir parti (40 madde; günlük sınırlı, kota dolunca
// ertesi güne kadar durur), analiz kuyrukları boşken (02.11.2026).
Schedule::call(fn () => Artisan::call('risk:repair-library-all-fields', ['--zamanlanmis' => true, '--limit' => 40]))
    // Paylaşımlı sunucuda gündüz panel yavaşlamasın / zaman aşımı olmasın diye yalnız gece çalışır (03.11.2026: gündüz 14–40 sn sürüyordu).
    ->name('risk:repair-library-all-fields')->everyFifteenMinutes()->between('00:00', '06:00')->timezone('Europe/Istanbul')->withoutOverlapping(30);

// Günlük veritabanı yedeği (Hizmet Sözleşmesi md.5): storage/app/private/yedekler, 30 gün saklanır.
Schedule::call(fn () => Artisan::call('mehse:yedekle'))
    ->name('mehse:yedekle')->dailyAt('03:00')->timezone('Europe/Istanbul')->withoutOverlapping(120);

// Komut 1 — Periyodik İSG Süre Uyarıları (30, 15, 7, 0 gün): her gün 09:00 Europe/Istanbul.
Schedule::call(fn () => Artisan::call('isg:send-expiry-reminders'))
    ->name('isg:send-expiry-reminders')
    ->dailyAt('09:00')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30);

// WhatsApp Business Cloud API Günlük İSG Hatırlatmaları (Tebliğ, DÖF, Periyodik, Eğitim, Genel Muayene): her gün 09:00 Europe/Istanbul.
Schedule::call(fn () => Artisan::call('isg:whatsapp-hatirlatma-gonder'))
    ->name('isg:whatsapp-hatirlatma-gonder')
    ->dailyAt('09:00')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30);

// Komut 2 — Cevapsız İşveren Tebliğleri Hatırlatması (Hayati tehlike 24 sa, diğerleri 72 sa → REMINDER_SENT).
Schedule::call(fn () => Artisan::call('isg:send-unacknowledged-teblig-reminders'))
    ->name('isg:send-unacknowledged-teblig-reminders')
    ->hourly()
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(15);

// Online eğitim işveren hatırlatması (14.12.2026): eğitimi bitirmeyen personel listesi, 3 günde bir, 10:00.
Schedule::call(fn () => Artisan::call('egitim:isveren-hatirlat'))
    ->name('egitim:isveren-hatirlat')
    ->dailyAt('10:00')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30);

// Haftalık Yapılacak İşler özeti (EYSHUB Adım 2): her Pazartesi 08:45 Europe/Istanbul.
Schedule::call(fn () => Artisan::call('mehse:yapilacak-isler-ozet', ['--send' => true]))
    ->name('mehse:yapilacak-isler-ozet')
    ->weeklyOn(1, '08:45')
    ->timezone('Europe/Istanbul')
    ->withoutOverlapping(30);

// Paylaşımlı sunucuda cron.log'un sınırsız büyümesini önle: > 2 MB olunca son 200 KB'yi koruyup kırp.
Schedule::call(function (): void {
    $yol = storage_path('logs/cron.log');
    if (! is_file($yol)) {
        return;
    }
    $boyut = @filesize($yol);
    if ($boyut !== false && $boyut > 2 * 1024 * 1024) {
        $tut = 200 * 1024;
        $fh = @fopen($yol, 'rb');
        if ($fh) {
            fseek($fh, max(0, $boyut - $tut));
            $kuyruk = (string) stream_get_contents($fh);
            fclose($fh);
            @file_put_contents($yol, "[cron.log otomatik kırpıldı: ".now('Europe/Istanbul')->format('d.m.Y H:i')."]\n".$kuyruk, LOCK_EX);
        }
    }
})->name('mehse:cron-log-temizle')->dailyAt('04:00')->timezone('Europe/Istanbul')->withoutOverlapping(15);
