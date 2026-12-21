<?php

namespace App\Jobs;

use App\Models\Bildirim;
use App\Models\Firma;
use App\Models\User;
use App\Support\FirmaEvrakZipUretici;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * [M3] Çok belgeli firma evrak / denetim ZIP paketlerini HTTP isteğini kilitlemeden
 * arka planda üretir, 24 saat geçerli imzalı indirme bağlantısı hazırlar ve
 * kullanıcıya Bildirim Merkezi üzerinden teslim eder.
 */
class FirmaEvrakPaketiHazirlaJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 300;

    public int $tries = 2;

    /**
     * @param  array<int, string>  $secilenAnahtarlar
     */
    public function __construct(
        public readonly int $firmaId,
        public readonly int $userId,
        public readonly array $secilenAnahtarlar = [],
        public readonly bool $denetimDosyasi = false,
    ) {}

    public function handle(): ?string
    {
        $firma = Firma::query()->where('id', $this->firmaId)->first();
        if (! $firma) {
            return null;
        }

        $dizin = storage_path('app/private/paketler');
        if (! is_dir($dizin)) {
            @mkdir($dizin, 0775, true);
        }

        $this->eskiPaketleriTemizle($dizin);

        $prefix = $this->denetimDosyasi ? 'denetim' : 'evrak';
        $dosyaAdi = sprintf(
            '%s-%d-%s-%s.zip',
            $prefix,
            $firma->id,
            now()->format('Ymd-His'),
            Str::lower(Str::random(10))
        );
        $tamYol = $dizin.DIRECTORY_SEPARATOR.$dosyaAdi;

        $isteyen = User::query()->find($this->userId);

        $belgeSayisi = FirmaEvrakZipUretici::dosyayaYaz(
            $firma,
            $this->secilenAnahtarlar,
            $tamYol,
            $this->denetimDosyasi,
            $isteyen,
        );

        $indirmeUrl = URL::temporarySignedRoute(
            'mehse.paket.indir',
            now()->addHours(24),
            ['dosya' => $dosyaAdi, 'uid' => $this->userId],
        );

        Bildirim::updateOrCreate(
            [
                'user_id' => $this->userId,
                'anahtar' => "paket_hazir:{$prefix}:{$firma->id}",
            ],
            [
                'firma_id' => $firma->id,
                'seviye' => 'bilgi',
                'baslik' => ($this->denetimDosyasi ? 'Denetim Dosyası (ZIP)' : 'Firma Evrak Paketi (ZIP)').' hazır',
                'aciklama' => "{$firma->unvan} için {$belgeSayisi} belge paketlendi. İndirme bağlantısı 24 saat geçerlidir.",
                'tarih' => now()->toDateString(),
                'url' => $indirmeUrl,
                'okundu_at' => null,
                'cozuldu_at' => null,
            ]
        );

        Cache::forget("mehse_zil_sayi:{$this->userId}");

        return $tamYol;
    }

    private function eskiPaketleriTemizle(string $dizin): void
    {
        $sinir = now()->subHours(48)->timestamp;
        foreach (glob($dizin.DIRECTORY_SEPARATOR.'*.zip') ?: [] as $dosya) {
            if (@filemtime($dosya) < $sinir) {
                @unlink($dosya);
            }
        }
    }
}
