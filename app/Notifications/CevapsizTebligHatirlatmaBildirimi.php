<?php

namespace App\Notifications;

use App\Models\Teblig;
use App\Notifications\Channels\WhatsAppCloudChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * Cevapsız (SENT / VIEWED) İşveren Tebliği Acil Onay Hatırlatması — 3 Kanallı Kuyruklu Bildirim:
 *  - HAYATI_TEHLIKE: 24 saatte bir
 *  - Diğer kategoriler: 72 saatte bir
 */
class CevapsizTebligHatirlatmaBildirimi extends Notification implements ShouldQueue
{
    use Queueable;
    use \App\Notifications\Concerns\KuyrukDayanikli;
    use SerializesModels;

    public function __construct(
        public readonly Teblig $teblig,
        public readonly string $esikEtiketi = '72 saat',
    ) {
        $this->afterCommit();
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        $kanallar = [];

        if (! $notifiable instanceof AnonymousNotifiable) {
            $kanallar[] = 'database';
        }

        if (filled($this->hedefEposta($notifiable))) {
            $kanallar[] = 'mail';
        }

        if (filled($this->hedefTelefon($notifiable))) {
            $kanallar[] = WhatsAppCloudChannel::class;
        }

        return $kanallar;
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $teblig = $this->teblig->loadMissing('firma');

        return [
            'tip' => 'cevapsiz_teblig_hatirlatma',
            'baslik' => ($teblig->hayatiTehlikeMi() ? 'ACİL HAYATİ TEHLİKE — ' : '').'Onay Bekleyen İSG Tebliği Hatırlatması',
            'teblig_id' => $teblig->id,
            'teblig_no' => $teblig->teblig_no,
            'company_id' => $teblig->company_id,
            'firma_unvan' => $teblig->firma?->unvan,
            'category' => $teblig->category,
            'kategori_etiketi' => $teblig->kategoriEtiketi(),
            'title' => $teblig->title,
            'threshold' => $this->esikEtiketi,
            'approval_url' => $this->onayLinki(),
            'created_at' => now()->toIso8601String(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $teblig = $this->teblig->loadMissing('firma');
        $firmaAd = $teblig->firma?->unvan ?: 'İşyeri';
        $onayLink = $this->onayLinki();
        $onEk = $teblig->hayatiTehlikeMi() ? 'ACİL HAYATİ TEHLİKE HATIRLATMASI' : 'HATIRLATMA';

        return (new MailMessage)
            ->subject("{$onEk} — Onayınızı Bekleyen İSG Tebliği ({$teblig->teblig_no})")
            ->greeting('Sayın İşveren / İşveren Vekili,')
            ->line("**{$firmaAd}** işyeri için gönderilen aşağıdaki resmî İSG tebliği **{$this->esikEtiketi}** süresini aşmasına rağmen henüz tebellüğ edilmemiştir.")
            ->line("**Tebliğ No:** {$teblig->teblig_no}")
            ->line("**Kategori:** {$teblig->kategoriEtiketi()}")
            ->line("**Başlık:** {$teblig->title}")
            ->line('**İlk Gönderim Zamanı:** '.Teblig::trTarihSaat($teblig->sent_at))
            ->line("**Bütünlük Kodu (SHA-256):** `{$teblig->content_hash}`")
            ->action('Tebliği İncele ve Tebellüğ Et', $onayLink)
            ->line('Bu hatırlatma 6331 sayılı İSG Kanunu kapsamında ispat günlüğüne (`REMINDER_SENT`) işlenmiştir.')
            ->salutation('MEHSE İSG Otomatik Hatırlatma Sistemi');
    }

    /** @return array{to: ?string, message: string, template_name: string, template_params: array<int, string>} */
    public function toWhatsApp(object $notifiable): array
    {
        $teblig = $this->teblig->loadMissing('firma');
        $aliciAd = trim((string) ($teblig->receiver_name ?: ($teblig->firma?->isveren_ad ?: $teblig->firma?->isveren_vekili))) ?: 'Yetkili';
        $firmaAd = $teblig->firma?->unvan ?: 'İşyeri';
        $onayLink = $this->onayLinki();

        $mesaj = "MEHSE İSG — ACİL ONAY HATIRLATMASI ({$this->esikEtiketi})\n"
            ."Sayın {$aliciAd}, {$firmaAd} firması için onayınızı bekleyen İSG tebliği henüz tebellüğ edilmemiştir.\n"
            ."Tebliğ No: {$teblig->teblig_no}\n"
            ."Kategori: {$teblig->kategoriEtiketi()}\n"
            .'Konu: '.Str::limit((string) $teblig->title, 180)."\n"
            ."Onaylamak için: {$onayLink}";

        return [
            'to' => $this->hedefTelefon($notifiable),
            'message' => $mesaj,
            'template_name' => (string) config('services.whatsapp.template_name', ''),
            'template_params' => [
                $aliciAd,
                $firmaAd,
                $onayLink,
            ],
        ];
    }

    public function onayLinki(): string
    {
        return url('/isyeri/tebligler?teblig='.$this->teblig->id);
    }

    private function hedefEposta(object $notifiable): ?string
    {
        $eposta = method_exists($notifiable, 'routeNotificationFor')
            ? $notifiable->routeNotificationFor('mail', $this)
            : ($notifiable->email ?? null);

        return is_string($eposta) && trim($eposta) !== ''
            ? trim($eposta)
            : ($this->teblig->receiver_email ?: null);
    }

    private function hedefTelefon(object $notifiable): ?string
    {
        $telefon = method_exists($notifiable, 'routeNotificationFor')
            ? $notifiable->routeNotificationFor('whatsApp', $this)
            : null;

        return is_string($telefon) && trim($telefon) !== ''
            ? trim($telefon)
            : ($this->teblig->receiver_phone ?: null);
    }
}
