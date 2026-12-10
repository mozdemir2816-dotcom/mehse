<?php

namespace App\Notifications;

use App\Models\SahaBulgusu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * İSG Uzmanı işverenin yüklediği DÖF düzeltme kanıtını reddettiğinde (REJECTED)
 * işverene ret gerekçesiyle giden kuyruklu (Queue) sistem içi + e-posta bildirimi.
 */
class DofKanitReddedildiBildirimi extends Notification implements ShouldQueue
{
    use Queueable;
    use \App\Notifications\Concerns\KuyrukDayanikli;
    use SerializesModels;

    public function __construct(
        public readonly SahaBulgusu $bulgu,
        public readonly string $gerekce,
        public readonly string $reddedenAd = 'İSG Uzmanı',
    ) {
        $this->afterCommit();
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $kanallar = ['database'];

        $eposta = method_exists($notifiable, 'routeNotificationForMail')
            ? $notifiable->routeNotificationForMail()
            : ($notifiable->eposta ?? $notifiable->email ?? null);

        if (filled($eposta) && filter_var($eposta, FILTER_VALIDATE_EMAIL)) {
            $kanallar[] = 'mail';
        }

        return $kanallar;
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $b = $this->bulgu->loadMissing('firma');

        return [
            'tip' => 'dof_kanit_reddedildi',
            'baslik' => 'DÖF Düzeltme Kanıtı Reddedildi — Tekrar Düzeltme Gerekli',
            'bulgu_id' => $b->id,
            'bulgu_no' => $b->bulgu_no,
            'firma_id' => $b->firma_id,
            'firma_unvan' => $b->firma?->unvan,
            'rejection_reason' => $this->gerekce,
            'reddeden' => $this->reddedenAd,
            'url' => url('/isyeri/dofler?sekme=acik'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->bulgu->loadMissing('firma');
        $firmaAd = $b->firma?->unvan ?: 'İşyeri';
        $link = url('/isyeri/dofler?sekme=acik');

        return (new MailMessage)
            ->subject("DÖF Kanıtı Reddedildi ({$b->bulgu_no}) — Tekrar Düzeltme Gerekli")
            ->greeting('Sayın İşveren / İşveren Vekili,')
            ->line("**{$firmaAd}** firmasına ait **{$b->bulgu_no}** numaralı DÖF için yüklediğiniz düzeltme kanıtı **{$this->reddedenAd}** tarafından yetersiz bulunarak reddedilmiştir.")
            ->line('**Tespit:** '.Str::limit((string) $b->uygunsuzluk, 220))
            ->line("**Ret Gerekçesi:** {$this->gerekce}")
            ->action('Yeni Düzeltme Kanıtı Yükle', $link)
            ->line('Lütfen eksikleri giderdikten sonra güncel fotoğraf ve açıklama ile tekrar onaya gönderiniz.')
            ->salutation('MEHSE İSG Takip Sistemi');
    }
}
