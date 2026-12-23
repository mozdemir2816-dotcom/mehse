<?php

namespace App\Jobs;

use App\Models\WhatsAppLogu;
use App\Services\WhatsAppServisi;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * WhatsApp Business Cloud API şablon gönderim kuyruğu.
 *
 * Başarısız geçici ağ / 5xx yanıtlarında 3 kez (60s, 300s, 900s) yeniden dener;
 * her deneme sonucunu `whatsapp_loglari` tablosuna işler.
 */
class WhatsAppBildirimGonderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900];

    /**
     * @param  array<int, scalar>  $parametreler
     */
    public function __construct(
        public string $telefon,
        public string $sablonAdi,
        public array $parametreler,
        public string $tur,
        public ?int $firmaId = null,
        public ?string $dedupAnahtari = null,
    ) {}

    public function handle(WhatsAppServisi $servis): void
    {
        $sonuc = $servis->sablonGonder(
            telefon: $this->telefon,
            sablonAdi: $this->sablonAdi,
            parametreler: $this->parametreler,
            firmaId: $this->firmaId,
        );

        if (Schema::hasTable('whatsapp_loglari')) {
            WhatsAppLogu::create([
                'firma_id' => $this->firmaId,
                'hedef_telefon' => $sonuc['hedef_telefon'] ?: mb_substr(trim($this->telefon), 0, 32),
                'tur' => $this->tur,
                'sablon_adi' => $this->sablonAdi,
                'durum' => $sonuc['durum'],
                'meta_message_id' => $sonuc['meta_message_id'],
                'hata_mesaji' => $sonuc['hata_mesaji'],
                'dedup_anahtari' => $this->dedupAnahtari,
            ]);
        }

        if (($sonuc['retryable'] ?? false) === true && $this->attempts() < $this->tries) {
            throw new RuntimeException((string) ($sonuc['hata_mesaji'] ?? 'Geçici WhatsApp API hatası.'));
        }
    }
}
