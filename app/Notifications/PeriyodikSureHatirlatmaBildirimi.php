<?php

namespace App\Notifications;

use App\Notifications\Channels\WhatsAppCloudChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * Periyodik İSG Süre Uyarısı (30 / 15 / 7 / 0 gün) — 3 Kanallı Kuyruklu Bildirim:
 *  - Sistem içi bildirim (database)
 *  - E-posta (mail)
 *  - WhatsApp Cloud API (WhatsAppCloudChannel)
 *
 * KVKK m.6: Sağlık muayenelerinde hiçbir tıbbi tanı/not içermez; yalnız ad, tür ve geçerlilik tarihi taşır.
 */
class PeriyodikSureHatirlatmaBildirimi extends Notification implements ShouldQueue
{
    use Queueable;
    use \App\Notifications\Concerns\KuyrukDayanikli;
    use SerializesModels;

    public function __construct(
        public readonly int $firmaId,
        public readonly string $firmaUnvan,
        public readonly string $modulEtiketi,
        public readonly string $kayitBasligi,
        public readonly string $bitisTarihi,
        public readonly int $kalanGun,
        public readonly string $hedefUrl,
        public readonly string $remindableType,
        public readonly int $remindableId,
        public readonly ?string $yedekEposta = null,
        public readonly ?string $yedekTelefon = null,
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
        return [
            'tip' => 'periyodik_sure_hatirlatma',
            'baslik' => $this->esikBasligi(),
            'firma_id' => $this->firmaId,
            'firma_unvan' => $this->firmaUnvan,
            'modul' => $this->modulEtiketi,
            'kayit_basligi' => $this->kayitBasligi,
            'bitis_tarihi' => $this->bitisTarihi,
            'kalan_gun' => $this->kalanGun,
            'remindable_type' => $this->remindableType,
            'remindable_id' => $this->remindableId,
            'url' => $this->hedefUrl,
            'created_at' => now()->toIso8601String(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $esik = $this->esikMetni();

        return (new MailMessage)
            ->subject("[MEHSE İSG] {$this->modulEtiketi} Hatırlatması ({$esik}) — {$this->firmaUnvan}")
            ->greeting('Merhaba,')
            ->line("**{$this->firmaUnvan}** işyerine ait aşağıdaki 6331 sayılı İSG kaydının geçerlilik süresi için hatırlatma:")
            ->line("**Modül:** {$this->modulEtiketi}")
            ->line("**Kayıt:** {$this->kayitBasligi}")
            ->line("**Geçerlilik / Bitiş Tarihi:** {$this->bitisTarihi}")
            ->line("**Durum:** {$esik}")
            ->action('Kaydı Panelde Görüntüle', $this->hedefUrl)
            ->line('Yasal süre aksamaması için yenileme/kontrol planlamasını zamanında tamamlamanızı rica ederiz.')
            ->salutation('MEHSE İSG Otomatik Hatırlatma Sistemi');
    }

    /** @return array{to: ?string, message: string, template_name: string, template_params: array<int, string>} */
    public function toWhatsApp(object $notifiable): array
    {
        $esik = $this->esikMetni();
        $mesaj = "MEHSE İSG — Periyodik Süre Hatırlatması\n"
            ."İşyeri: {$this->firmaUnvan}\n"
            ."Modül: {$this->modulEtiketi}\n"
            ."Kayıt: {$this->kayitBasligi}\n"
            ."Bitiş Tarihi: {$this->bitisTarihi} ({$esik})\n"
            ."Detay: {$this->hedefUrl}";

        return [
            'to' => $this->hedefTelefon($notifiable),
            'message' => $mesaj,
            'template_name' => (string) config('services.whatsapp.expiry_template_name', ''),
            'template_params' => [
                $this->firmaUnvan,
                $this->modulEtiketi.' — '.$this->kayitBasligi,
                $this->bitisTarihi.' ('.$esik.')',
                $this->hedefUrl,
            ],
        ];
    }

    public function esikMetni(): string
    {
        return $this->kalanGun === 0
            ? 'Süresi bugün doluyor'
            : "{$this->kalanGun} gün kaldı";
    }

    public function esikBasligi(): string
    {
        return "{$this->modulEtiketi}: {$this->esikMetni()}";
    }

    private function hedefEposta(object $notifiable): ?string
    {
        $eposta = method_exists($notifiable, 'routeNotificationFor')
            ? $notifiable->routeNotificationFor('mail', $this)
            : ($notifiable->email ?? null);

        if (is_string($eposta) && trim($eposta) !== '') {
            return trim($eposta);
        }

        // Firma iletişim yedeği yalnızca kayıtlı hesabı olmayan anonim işveren yönlendirmesinde kullanılır.
        return $notifiable instanceof AnonymousNotifiable ? $this->yedekEposta : null;
    }

    private function hedefTelefon(object $notifiable): ?string
    {
        $telefon = method_exists($notifiable, 'routeNotificationFor')
            ? $notifiable->routeNotificationFor('whatsApp', $this)
            : null;

        if (is_string($telefon) && trim($telefon) !== '') {
            return trim($telefon);
        }

        // Telefonu boş uzman/hekim için işverenin telefonuna mükerrer WhatsApp atılmasını önle.
        return $notifiable instanceof AnonymousNotifiable ? $this->yedekTelefon : null;
    }
}
