<?php

namespace App\Notifications;

use App\Models\Firma;
use App\Notifications\Concerns\KuyrukDayanikli;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * İşverene online eğitim hatırlatması (14.12.2026, App\Support\OnlineEgitimIsverenHatirlatma):
 * eğitimini bitirmeyen aktif personelin adı ve durumu. Yalnız e-posta; WhatsApp metni uzman
 * tarafından elle gönderilir.
 */
class OnlineEgitimIsverenHatirlatmaBildirimi extends Notification implements ShouldQueue
{
    use KuyrukDayanikli;
    use Queueable;
    use SerializesModels;

    /** @param  array<int, array{ad: string, durum: string}>  $satirlar */
    public function __construct(
        public readonly Firma $firma,
        public readonly string $aliciAd,
        public readonly array $satirlar,
        public readonly ?string $panelLinki = null,
        public readonly ?string $uzmanAd = null,
    ) {
        $this->afterCommit();
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $sayi = count($this->satirlar);
        $mesaj = (new MailMessage)
            ->subject("İSG Online Eğitim Hatırlatması — {$this->firma->unvan} ({$sayi} çalışan)")
            ->greeting("Sayın {$this->aliciAd},")
            ->line("**{$this->firma->unvan}** bünyesinde yasal İSG online eğitimini henüz tamamlamayan **{$sayi} çalışan** bulunmaktadır:");

        foreach ($this->satirlar as $i => $s) {
            $mesaj->line(($i + 1).'. **'.$s['ad'].'** — '.$s['durum']);
        }

        $mesaj->line('Eğitimini tamamlamayan çalışanlar 6331 sayılı İSG Kanunu md.17 ve Çalışanların İSG Eğitimleri Yönetmeliği gereği eğitimsiz sayılır. Çalışanlarınızın eğitimi en kısa sürede tamamlamasını rica ederiz.');

        if ($this->panelLinki) {
            $mesaj->action('Güncel durumu görüntüle', $this->panelLinki);
        }

        return $mesaj->salutation($this->uzmanAd ? "Saygılarımızla,\n{$this->uzmanAd} — İş Güvenliği Uzmanı" : 'Saygılarımızla, MEHSE İSG');
    }
}
