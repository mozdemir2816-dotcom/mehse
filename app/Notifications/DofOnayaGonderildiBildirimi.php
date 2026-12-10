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
 * İşveren DÖF düzeltme kanıtı yükleyip onaya gönderdiğinde (PENDING_APPROVAL)
 * atanan İSG Uzmanına giden kuyruklu (Queue) sistem içi + e-posta bildirimi.
 */
class DofOnayaGonderildiBildirimi extends Notification implements ShouldQueue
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

        $eposta = $notifiable->email ?? null;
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
            'tip' => 'dof_onay_bekliyor',
            'baslik' => 'Onayınızı Bekleyen DÖF Düzeltme Kanıtı',
            'bulgu_id' => $b->id,
            'bulgu_no' => $b->bulgu_no,
            'firma_id' => $b->firma_id,
            'firma_unvan' => $b->firma?->unvan,
            'bolum' => $b->bolum,
            'uygunsuzluk' => Str::limit((string) $b->uygunsuzluk, 160),
            'employer_note' => Str::limit((string) $b->employer_note, 200),
            'submitted_for_approval_at' => $b->submitted_for_approval_at?->toIso8601String(),
            'url' => $this->incelemeLinki(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->bulgu->loadMissing('firma');
        $firmaAd = $b->firma?->unvan ?: 'İşyeri';
        $link = $this->incelemeLinki();

        return (new MailMessage)
            ->subject("DÖF Onay Bekliyor ({$b->bulgu_no}) — {$firmaAd}")
            ->greeting('Sayın İSG Uzmanı,')
            ->line("**{$firmaAd}** işvereni, **{$b->bulgu_no}** numaralı DÖF kaydı için düzeltme kanıtı yükleyip onayınıza sundu.")
            ->line('**Tespit / Uygunsuzluk:** '.Str::limit((string) $b->uygunsuzluk, 240))
            ->line('**İşveren Açıklaması:** '.Str::limit((string) $b->employer_note, 300))
            ->action('Öncesi / Sonrası Kanıtı İncele ve Onayla', $link)
            ->line('İnceleme bağlantısı: '.$link)
            ->salutation('MEHSE İSG Takip Sistemi');
    }

    private function incelemeLinki(): string
    {
        return url('/admin/hizli-saha-bulgusu?firma='.$this->bulgu->firma_id.'&sekme='.SahaBulgusu::STATUS_PENDING_APPROVAL);
    }
}
