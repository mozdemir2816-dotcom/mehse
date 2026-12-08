<?php

namespace App\Notifications;

use App\Models\QrBildirimNoktasi;
use App\Models\SahaBulgusu;
use App\Notifications\Channels\WhatsAppCloudChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * QR Ramak Kala / Tehlikeli Durum Bildirimi — 3 Kanallı Modüler Bildirim:
 *  (a) Sistem içi bildirim (database)
 *  (b) E-posta bildirimi (mail)
 *  (c) WhatsApp Cloud API otomatik mesaj (WhatsAppCloudChannel)
 */
class RamakKalaTehlikeBildirimi extends Notification
{
    use Queueable;

    public function __construct(
        public readonly SahaBulgusu $bulgu,
        public readonly QrBildirimNoktasi $nokta,
        public readonly string $bildirimTuru,
        public readonly bool $anonim = true,
        public readonly ?string $bildirenAd = null,
        public readonly ?string $hedefUrl = null,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $kanallar = [];

        if (! $notifiable instanceof AnonymousNotifiable) {
            $kanallar[] = 'database';
        }

        $eposta = method_exists($notifiable, 'routeNotificationFor')
            ? $notifiable->routeNotificationFor('mail', $this)
            : ($notifiable->email ?? null);
        if (filled($eposta)) {
            $kanallar[] = 'mail';
        }

        $telefon = method_exists($notifiable, 'routeNotificationFor')
            ? $notifiable->routeNotificationFor('whatsApp', $this)
            : null;
        if (filled($telefon)) {
            $kanallar[] = WhatsAppCloudChannel::class;
        }

        return $kanallar;
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'tip' => 'qr_ramak_kala_tehlike',
            'bildirim_turu' => $this->bildirimTuru,
            'tur_etiketi' => $this->turEtiketi(),
            'bulgu_id' => $this->bulgu->id,
            'bulgu_no' => $this->bulgu->bulgu_no,
            'firma_id' => $this->bulgu->firma_id,
            'firma_unvan' => $this->nokta->firma?->unvan,
            'bolum' => $this->nokta->bolum,
            'aciklama' => Str::limit((string) $this->bulgu->uygunsuzluk, 300),
            'anonim' => $this->anonim,
            'bildiren' => $this->anonim ? 'Anonim Bildirim' : ($this->bildirenAd ?: 'Belirtilmedi'),
            'url' => $this->hedefLink(),
            'created_at' => now()->toIso8601String(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $firmaAd = $this->nokta->firma?->unvan ?: 'İşyeri';
        $bildiren = $this->anonim ? 'Anonim (Kimlik gizli)' : ($this->bildirenAd ?: 'Belirtilmedi');

        return (new MailMessage)
            ->subject("[MEHSE İSG] Yeni {$this->turEtiketi()} — {$firmaAd} ({$this->nokta->bolum})")
            ->greeting('Merhaba,')
            ->line("QR bildirim noktası üzerinden yeni bir **{$this->turEtiketi()}** kaydı oluşturuldu.")
            ->line("**Takip No:** {$this->bulgu->bulgu_no}")
            ->line("**İşyeri:** {$firmaAd}")
            ->line("**Bölüm / Alan:** {$this->nokta->bolum}")
            ->line("**Bildiren:** {$bildiren}")
            ->line('**Açıklama:** '.Str::limit((string) $this->bulgu->uygunsuzluk, 600))
            ->action('Kaydı Panelde İncele', $this->hedefLink())
            ->salutation('MEHSE İSG Takip Sistemi');
    }

    /** @return array{to: ?string, message: string, template_params: array<int, string>} */
    public function toWhatsApp(object $notifiable): array
    {
        $firmaAd = $this->nokta->firma?->unvan ?: 'İşyeri';
        $bildiren = $this->anonim ? 'Anonim' : ($this->bildirenAd ?: 'Belirtilmedi');
        $ozet = Str::limit((string) $this->bulgu->uygunsuzluk, 350);
        $link = $this->hedefLink();

        $telefon = method_exists($notifiable, 'routeNotificationFor')
            ? $notifiable->routeNotificationFor('whatsApp', $this)
            : null;

        $mesaj = "MEHSE İSG — Yeni {$this->turEtiketi()}\n"
            ."Takip No: {$this->bulgu->bulgu_no}\n"
            ."İşyeri: {$firmaAd}\n"
            ."Bölüm: {$this->nokta->bolum}\n"
            ."Bildiren: {$bildiren}\n"
            ."Açıklama: {$ozet}\n"
            ."Detay: {$link}";

        return [
            'to' => is_string($telefon) ? $telefon : null,
            'message' => $mesaj,
            'template_name' => (string) config('services.whatsapp.ramak_kala_template_name', ''),
            'template_params' => [
                $this->turEtiketi(),
                $firmaAd,
                $this->nokta->bolum,
                $this->bulgu->bulgu_no,
                $ozet,
            ],
        ];
    }

    public function turEtiketi(): string
    {
        return $this->bildirimTuru === 'ramak_kala'
            ? 'Ramak Kala Bildirimi'
            : 'Tehlikeli Durum Bildirimi';
    }

    private function hedefLink(): string
    {
        return $this->hedefUrl ?: url('/admin/hizli-saha-bulgusu?firma='.$this->bulgu->firma_id);
    }
}
