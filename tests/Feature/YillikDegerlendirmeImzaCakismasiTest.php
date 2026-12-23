<?php

namespace Tests\Feature;

use App\Models\Firma;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\YillikDegerlendirmeVerisi;
use App\Support\YillikPlanUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

/** 23.12.2026: Yıllık Değerlendirme Raporu PDF'inde tablo yazısı sayfa altındaki imza alanına girmez. */
class YillikDegerlendirmeImzaCakismasiTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{int, int, int}> çalışma eki, genel sonuç eki (harf), beklenen sayfa */
    public static function uzunluklar(): array
    {
        return [
            'şablon' => [0, 0, 2],
            'genel sonuç uzun (bildirilen hata)' => [40, 600, 2],
            'tüm satırlar uzun' => [200, 250, 2],
            'iki sayfaya sığmayan metin' => [350, 400, 3],
        ];
    }

    #[DataProvider('uzunluklar')]
    public function test_tablo_yazisi_imza_alanina_girmez(int $calismaEki, int $genelEki, int $sayfaAdedi): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $firma = Firma::factory()->for($user)->create(['tehlike_sinifi' => 'cok_tehlikeli']);
        $dolgu = str_repeat('Tespit edilen uygunsuzluklar işverene bildirilmiş ve takip edilmiştir. ', 12);
        $satirlar = array_map(function (array $d) use ($dolgu, $calismaEki, $genelEki): array {
            $d['sonuc'] = ($d['sonuc'] ?? '').' '.mb_substr($dolgu, 0, ($d['tur'] ?? '') === 'genel' ? $genelEki : $calismaEki);

            return $d;
        }, YillikDegerlendirmeVerisi::sablonSatirlari());
        $plan = YillikPlan::create(['firma_id' => $firma->id, 'yil' => now()->year, 'degerlendirmeler' => $satirlar]);

        $sayfalar = (new Parser)->parseContent(YillikPlanUretici::pdfIcerik($plan, false))->getPages();
        $this->assertCount($sayfaAdedi, $sayfalar);

        foreach ($sayfalar as $no => $sayfa) {
            $satirlarY = collect($sayfa->getDataTm())->map(fn (array $t) => ['y' => (float) $t[0][5], 'x' => (float) $t[0][4], 'metin' => trim($t[1])])->filter(fn ($t) => $t['metin'] !== '');
            $altBolge = $satirlarY->sortBy('y')->values();
            $rolY = $altBolge->first(fn ($t) => str_starts_with($t['metin'], 'İşyeri Hekimi'))['y'] ?? null;
            $this->assertNotNull($rolY, 'imza bloğu her sayfada olmalı');

            // İmza kutusu 28–42 px (en az 21 pt): rol yazısı ile kutunun üstü arasında tablo yazısı bulunamaz.
            $giren = $altBolge->filter(fn ($t) => $t['y'] < $rolY + 21 && $t['y'] > $rolY + 0.5)->pluck('metin')->all();
            $this->assertSame([], $giren, 'sayfa '.($no + 1).': imza alanına giren yazı');
        }
    }
}
