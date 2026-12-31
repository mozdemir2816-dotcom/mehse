<?php

namespace Tests\Feature;

use App\Filament\Pages\AcilDurumPlani as AcilDurumSayfasi;
use App\Models\AcilDurumKrokisi;
use App\Models\AcilDurumPlani;
use App\Models\Firma;
use App\Models\User;
use App\Support\AcilDurumBelgeWord;
use App\Support\AcilDurumDogrulama;
use App\Support\AcilDurumHazirlik;
use App\Support\TatbikatPeriyodu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AcilDurumAdhy2026Test extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['rol' => 'sahip']);
        $this->actingAs($this->uzman);
    }

    public function test_31_12_2026_tatbikat_periyotlari_ayrisir_ve_oed_kapsami_otomatik_basilir(): void
    {
        $buyuk = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 120,
            'nace_kodu' => '25.11',
        ]);
        $kucuk = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'az_tehlikeli',
            'calisan_sayisi' => 45,
            'nace_kodu' => '47.11',
        ]);
        $orta = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'tehlikeli',
            'calisan_sayisi' => 80,
            'nace_kodu' => '10.71',
        ]);

        $this->assertSame(2, TatbikatPeriyodu::digerPeriyotYil($buyuk));
        $this->assertSame(4, TatbikatPeriyodu::digerPeriyotYil($orta));
        $this->assertSame(6, TatbikatPeriyodu::digerPeriyotYil($kucuk));
        $this->assertTrue(TatbikatPeriyodu::oedZorunluMu($buyuk));
        $this->assertFalse(TatbikatPeriyodu::oedZorunluMu($kucuk));

        $planBuyuk = AcilDurumPlani::firmaIcin($buyuk);
        $planBuyuk->forceFill([
            'oed_konum' => 'Ana giriş güvenlik yanı (ATEX dışı)',
            'uygulama' => ['oed_konum' => 'Ana giriş güvenlik yanı (ATEX dışı)', 'oed_bakim_notu' => 'Aylık ped/batarya kontrolü'],
        ])->save();

        $htmlBuyuk = view('pdf.acil-durum-plani', ['plan' => $planBuyuk->fresh('firma'), 'firma' => $buyuk])->render();
        $this->assertStringNotContainsString('Yılda En Az Bir (Md.13/1)', $htmlBuyuk);
        $this->assertStringContainsString('YANGIN TATBİKATI PERİYODU', $htmlBuyuk);
        $this->assertStringContainsString('Her Yıl (En Geç 12 Ayda Bir)', $htmlBuyuk);
        $this->assertStringContainsString('DİĞER ACİL DURUM TATBİKATLARI', $htmlBuyuk);
        $this->assertStringContainsString('2 Yılda Bir', $htmlBuyuk);
        $this->assertStringContainsString('Ana giriş güvenlik yanı (ATEX dışı)', $htmlBuyuk);
        $this->assertStringContainsString('patlayıcı/parlayıcı (ATEX)', $htmlBuyuk);
        // Bölüm 5.1 & 4.1 standart hükümleri
        $this->assertStringContainsString('her zaman kullanıma hazır, görünür, kolay ulaşılabilir, önü engellenmemiş', $htmlBuyuk);
        $this->assertStringContainsString('Sağlık ve Güvenlik İşaretleri Yönetmeliği', $htmlBuyuk);

        // < 100 çalışan: OED kapsam dışı bilgi notu + 6 yılda bir
        $planKucuk = AcilDurumPlani::firmaIcin($kucuk);
        $htmlKucuk = view('pdf.acil-durum-plani', ['plan' => $planKucuk->fresh('firma'), 'firma' => $kucuk])->render();
        $this->assertStringContainsString('6 Yılda Bir', $htmlKucuk);
        $this->assertStringContainsString('100 çalışan altı olduğu için zorunlu kapsam dışındadır', $htmlKucuk);

        // Word (.docx) çıktısı da yeni ADHY metinlerini içerir
        $docx = (new AcilDurumBelgeWord)->uret($planBuyuk->fresh(), resource_path('belge/acil-durum-plani-fom.docx'));
        $tmp = tempnam(sys_get_temp_dir(), 'adep26');
        file_put_contents($tmp, $docx);
        $zip = new \ZipArchive;
        $zip->open($tmp);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($tmp);
        $this->assertStringContainsString('31.12.2026', $xml);
        $this->assertStringContainsString('Ana giriş güvenlik yanı (ATEX dışı)', $xml);
    }

    public function test_insaat_santiye_dinamik_alanlari_celiski_giderir_ve_uygulanmaz_senaryo_basar(): void
    {
        $santiye = Firma::factory()->for($this->uzman)->create([
            'nace_kodu' => '41.20.02',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 35,
        ]);

        Livewire::test(AcilDurumSayfasi::class)
            ->set('firmaId', $santiye->id)
            ->set('uygulama.dogalgaz_durumu', 'insaat_ilk_asama_yok')
            ->set('uygulama.gaz_vanasi', 'Kazan dairesi girişi') // kasıtlı çelişki: PDF'te bastırılmalı
            ->call('santiyeSablonuUygula', 'enerji_tipi_notu')
            ->call('santiyeSablonuUygula', 'ziyaretci_politikasi')
            ->call('santiyeSablonuUygula', 'toplanma_faz_notu')
            ->set('uygulama.ortak_alan_koordinasyonu', true)
            ->set('uygulama.ortak_alan_notu', 'Bitişik parsel şantiye şefliği ile ortak telsiz kanalı.')
            ->set('uygulama.ek5_hekim_ad', 'Dr. Selin Demir')
            ->call('senaryoUygulanabilirToggle', 'radyasyon')
            ->call('senaryoUygulanabilirToggle', 'asansor')
            ->call('kaydet');

        $plan = AcilDurumPlani::where('firma_id', $santiye->id)->firstOrFail();
        $this->assertSame('insaat_ilk_asama_yok', $plan->dogalgaz_durumu);
        $this->assertTrue($plan->ortak_alan_koordinasyonu);
        $this->assertContains('radyasyon', $plan->uygulanmayan_senaryolar);
        $this->assertContains('asansor', $plan->uygulanmayan_senaryolar);

        $html = view('pdf.acil-durum-plani', ['plan' => $plan->fresh('firma'), 'firma' => $santiye])->render();
        $this->assertStringContainsString('inşaatın bu aşamasında (ilk aşama) bulunmamaktadır', $html);
        $this->assertStringNotContainsString('Doğalgaz / LPG ana kesme vanası: Kazan dairesi girişi', $html);
        $this->assertStringContainsString(AcilDurumHazirlik::ENERJI_SANTIYE_SABLONU, $html);
        $this->assertStringContainsString('yalnızca refakatçi eşliğinde, temel KKD', $html);
        $this->assertStringContainsString('kazı / kaba / ince işler', $html);
        $this->assertStringContainsString('Ortak Alan ve Komşu İşletmeler Koordinasyon Protokolü', $html);
        $this->assertStringContainsString('Dr. Selin Demir', $html);
        $this->assertStringContainsString('— Bu işyerinde uygulanmamaktadır', $html);
    }

    public function test_telefon_dogrulama_hatali_ornek_veriyi_engeller_ve_uyari_badgeleri_uretilir(): void
    {
        $this->assertTrue(AcilDurumDogrulama::telefonGecerliMi('0532 486 29 14'));
        $this->assertTrue(AcilDurumDogrulama::telefonGecerliMi('0224 234 56 78'));
        $this->assertTrue(AcilDurumDogrulama::telefonGecerliMi('+90 533 987 65 43'));
        $this->assertTrue(AcilDurumDogrulama::telefonGecerliMi('112'));
        $this->assertFalse(AcilDurumDogrulama::telefonGecerliMi('0532 123 45 67'));
        $this->assertFalse(AcilDurumDogrulama::telefonGecerliMi('05xx xxx xx xx'));
        $this->assertFalse(AcilDurumDogrulama::telefonGecerliMi('0555 555 55 55'));
        $this->assertFalse(AcilDurumDogrulama::telefonGecerliMi('12345'));

        $santiye = Firma::factory()->for($this->uzman)->create([
            'nace_kodu' => '41.00.01',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 110,
        ]);

        // Hatalı telefon girilirse kaydetme engellenir
        Livewire::test(AcilDurumSayfasi::class)
            ->set('firmaId', $santiye->id)
            ->set('toplanmaYeri', 'Kaydedilmemeli')
            ->set('uygulama.koordinator_tel', '0555 555 55 55')
            ->call('kaydet');

        $plan = AcilDurumPlani::where('firma_id', $santiye->id)->firstOrFail();
        $this->assertNotSame('Kaydedilmemeli', $plan->toplanma_yeri);

        // Kronoloji çelişkisi (tatbikat > yayın ve revizyon boş) + EK-4 + EK-5 + EK-7 + İnşaat 41.xx + OED uyarıları
        $plan->forceFill([
            'rapor_tarihi' => '2026-01-10',
            'revizyon_no' => null,
            'konular' => ['yangin', 'is_kazasi', 'elektrik'],
            'uygulama' => ['son_tatbikat' => '2026-06-15'],
        ])->save();

        $uyarilar = collect(AcilDurumDogrulama::uyarilar($plan->fresh('firma')))->pluck('kod')->all();
        $this->assertContains('ek4_eksik', $uyarilar);
        $this->assertContains('ek5_hekim_eksik', $uyarilar);
        $this->assertContains('ek7_kroki_eksik', $uyarilar);
        $this->assertContains('insaat_risk_zorunlu', $uyarilar);
        $this->assertContains('kronoloji_celiskisi', $uyarilar);
        $this->assertContains('oed_eksik', $uyarilar);

        // ISO 7010 SVG kroki çizilince ek7_kroki_eksik uyarısı kalkar
        AcilDurumKrokisi::create([
            'firma_id' => $santiye->id,
            'semboller' => [['tip' => 'cikis', 'x' => 10, 'y' => 10]],
        ]);
        $uyarilarSonra = collect(AcilDurumDogrulama::uyarilar($plan->fresh('firma')))->pluck('kod')->all();
        $this->assertNotContains('ek7_kroki_eksik', $uyarilarSonra);
    }
}
