<?php

namespace App\Notifications\Concerns;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * [O7 · 10.12.2026] Kuyruklu bildirimler için ortak dayanıklılık: SMTP / WhatsApp Cloud API
 * anlık kesildiğinde bildirim kaybolmasın diye 3 deneme (1 dk, 5 dk arayla); hepsi
 * başarısız olursa failed_jobs tablosuna düşer ve laravel.log'a ayrıntı yazılır.
 */
trait KuyrukDayanikli
{
    public int $tries = 3;

    /** @return array<int, int> saniye */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function failed(Throwable $e): void
    {
        Log::error('Kuyruklu bildirim gönderilemedi', [
            'bildirim' => static::class,
            'hata' => $e->getMessage(),
        ]);
    }
}
