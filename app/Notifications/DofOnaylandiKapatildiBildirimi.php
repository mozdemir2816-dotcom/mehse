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
 * İSG Uzmanı işveren kanıtını onaylayıp DÖF'ü kalıcı olarak kapattığında (CLOSED)
 * işverene giden kuyruklu sistem içi + e-posta bildirimi.
 */
class DofOnaylandiKapatildiBildirimi extends Notification implements ShouldQueue
{
    use Queueable;
    use \App\Notifications\Concerns\KuyrukDayanikli;
    use SerializesModels;

    public function __construct(
        public readonly SahaBulgusu $bulgu,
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
            'tip' => 'dof_onaylandi_kapatildi',
            'baslik' => 'DÖF Onaylandı ve Arşive Kapatıldı',
            'bulgu_id' => $b->id,
            'bulgu_no' => $b->bulgu_no,
            'firma_id' => $b->firma_id,
            'firma_unvan' => $b->firma?->unvan,
            'closed_by_name' => $b->closed_by_name,
            'closed_at' => $b->closed_at?->toIso8601String(),
            'url' => url('/isyeri/dofler?sekme=kapali'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->bulgu->loadMissing('firma');
        $firmaAd = $b->firma?->unvan ?: 'İşyeri';
        $link = url('/isyeri/dofler?sekme=kapali');
        $kapatan = $b->closed_by_name ?: 'İSG Uzmanı';

        return (new MailMessage)
            ->subject("DÖF Onaylandı ve Kapatıldı ({$b->bulgu_no}) — {$firmaAd}")
            ->greeting('Sayın İşveren / İşveren Vekili,')
            ->line("**{$b->bulgu_no}** numaralı DÖF kaydı için gönderdiğiniz düzeltme kanıtı **{$kapatan}** tarafından onaylanmış ve kayıt kalıcı arşive kapatılmıştır.")
            ->line('**Tespit:** '.Str::limit((string) $b->uygunsuzluk, 220))
            ->action('Arşivden Öncesi/Sonrası PDF İndir', $link)
            ->salutation('MEHSE İSG Takip Sistemi');
    }
}
