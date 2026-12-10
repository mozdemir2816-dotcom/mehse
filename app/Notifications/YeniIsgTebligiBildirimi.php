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
 * İşverene 3 Kanallı (Sistem içi + E-posta + WhatsApp Cloud API) Resmi İSG Tebliği Bildirimi.
 *
 * ShouldQueue + afterCommit() ile yalnızca veritabanı işlemi (DB::transaction)
 * başarıyla kesinleştikten (COMMIT) sonra tetiklenir; rollback hâlinde hiç gönderilmez.
 */
class YeniIsgTebligiBildirimi extends Notification implements ShouldQueue
{
    use Queueable;
    use \App\Notifications\Concerns\KuyrukDayanikli;
    use SerializesModels;

    public function __construct(
        public readonly Teblig $teblig,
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

        $eposta = $this->hedefEposta($notifiable);
        if (filled($eposta)) {
            $kanallar[] = 'mail';
        }

        $telefon = $this->hedefTelefon($notifiable);
        if (filled($telefon)) {
            $kanallar[] = WhatsAppCloudChannel::class;
        }

        return $kanallar;
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $teblig = $this->teblig->loadMissing('firma');

        return [
            'tip' => 'yeni_isg_tebligi',
            'baslik' => 'Onayınızı Bekleyen Yeni İSG Tebliği',
            'teblig_id' => $teblig->id,
            'teblig_no' => $teblig->teblig_no,
            'source_dof_id' => $teblig->source_dof_id,
            'company_id' => $teblig->company_id,
            'firma_unvan' => $teblig->firma?->unvan,
            'category' => $teblig->category,
            'kategori_etiketi' => $teblig->kategoriEtiketi(),
            'title' => $teblig->title,
            'due_date' => $teblig->due_date?->toDateString(),
            'content_hash' => $teblig->content_hash,
            'approval_url' => $this->onayLinki(),
            'created_at' => now()->toIso8601String(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $teblig = $this->teblig->loadMissing('firma');
        $firmaAd = $teblig->firma?->unvan ?: 'İşyeri';
        $termin = $teblig->due_date ? $teblig->due_date->format('d.m.Y') : 'Belirtilmedi';
        $onayLink = $this->onayLinki();

        return (new MailMessage)
            ->subject("Onayınızı Bekleyen Yeni İSG Tebliği ({$teblig->teblig_no}) — {$teblig->title}")
            ->greeting('Sayın İşveren / İşveren Vekili,')
            ->line('**Onayınızı Bekleyen Yeni İSG Tebliği** oluşturulmuş ve hukuki ispat kaydı olarak kilitlenmiştir.')
            ->line("**Tebliğ No:** {$teblig->teblig_no}")
            ->line("**İşyeri:** {$firmaAd}")
            ->line("**Kategori:** {$teblig->kategoriEtiketi()}")
            ->line("**Başlık:** {$teblig->title}")
            ->line("**Termin Tarihi:** {$termin}")
            ->line('**Gönderim Zamanı:** '.Teblig::trTarihSaat($teblig->sent_at))
            ->line("**Bütünlük Kodu (SHA-256):** `{$teblig->content_hash}`")
            ->action('Tebliği Görüntüle ve Tebellüğ Et', $onayLink)
            ->line('Doğrudan onay bağlantısı: '.$onayLink)
            ->salutation('MEHSE İSG Takip Sistemi');
    }

    /** @return array{to: ?string, message: string, template_name: string, template_params: array<int, string>} */
    public function toWhatsApp(object $notifiable): array
    {
        $teblig = $this->teblig->loadMissing('firma');
        $aliciAd = trim((string) ($teblig->receiver_name ?: ($teblig->firma?->isveren_ad ?: $teblig->firma?->isveren_vekili))) ?: 'Yetkili';
        $firmaAd = $teblig->firma?->unvan ?: 'İşyeri';
        $termin = $teblig->due_date ? $teblig->due_date->format('d.m.Y') : 'Belirtilmedi';
        $onayLink = $this->onayLinki();

        $mesaj = "MEHSE İSG — Onayınızı Bekleyen Yeni İSG Tebliği\n"
            ."Sayın {$aliciAd}, {$firmaAd} firması için onayınızı bekleyen yeni bir İSG tebliği bulunmaktadır.\n"
            ."Tebliğ No: {$teblig->teblig_no}\n"
            ."Kategori: {$teblig->kategoriEtiketi()}\n"
            .'Konu: '.Str::limit((string) $teblig->title, 180)."\n"
            ."Termin: {$termin}\n"
            ."İncelemek ve onaylamak için: {$onayLink}";

        // Meta onaylı şablon (isg_teblig_bildirimi):
        // "Sayın {{1}}, {{2}} firması için onayınızı bekleyen yeni bir İSG tebliği bulunmaktadır. İncelemek için: {{3}}"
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
