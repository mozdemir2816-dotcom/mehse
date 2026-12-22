<?php

namespace Tests\Feature;

use App\Filament\Resources\Firmas\Pages\EditFirma;
use App\Filament\Resources\Firmas\Pages\ListFirmas;
use App\Models\AtamaYazisi;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\RiskDegerlendirmesi;
use App\Models\User;
use App\Support\FirmaEvrakPaketi;
use App\Support\FirmaEvrakZipUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;
use ZipArchive;

class FirmaEvrakZipUreticiTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_secenekler_yalniz_o_firmanin_evraklarini_listeler(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $baskaFirma = Firma::factory()->for($this->uzman)->create();

        RiskDegerlendirmesi::create(['firma_id' => $firma->id, 'yontem' => 'matris_5x5', 'rapor_tarihi' => now()]);
        DofRaporu::create(['firma_id' => $firma->id, 'maddeler' => [['tespit' => 'X', 'oncelik' => 'orta', 'durum' => 'acik']]]);
        RiskDegerlendirmesi::create(['firma_id' => $baskaFirma->id, 'yontem' => 'matris_5x5', 'rapor_tarihi' => now()]);

        $secenekler = FirmaEvrakZipUretici::secenekler($firma);

        $this->assertCount(2, $secenekler);
        $this->assertTrue(collect($secenekler)->contains(fn ($v) => str_contains($v, 'Risk Değerlendirmesi')));
        $this->assertTrue(collect($secenekler)->contains(fn ($v) => str_contains($v, 'DÖF Raporu')));
    }

    public function test_taslak_risk_yalniz_elle_indirme_listesinde_gorunur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $taslak = RiskDegerlendirmesi::create(['firma_id' => $firma->id, 'yontem' => 'matris_5x5', 'rapor_tarihi' => now()]);
        $arsiv = RiskDegerlendirmesi::create(['firma_id' => $firma->id, 'yontem' => 'matris_5x5', 'rapor_tarihi' => now(), 'durum' => 'arsiv']);

        $secenekler = FirmaEvrakZipUretici::secenekler($firma);
        $anahtar = RiskDegerlendirmesi::class.':'.$taslak->id;

        $this->assertSame([$anahtar], array_keys($secenekler));
        $this->assertStringContainsString('TASLAK', $secenekler[$anahtar]);
        $this->assertCount(1, FirmaEvrakZipUretici::icerikler($firma, [$anahtar, RiskDegerlendirmesi::class.':'.$arsiv->id]));

        // İşveren listesi, tek PDF indirme ve teftiş yolu taslağı vermez.
        $this->assertSame([], FirmaEvrakZipUretici::liste($firma));
        $this->assertNull(FirmaEvrakZipUretici::pdf($firma, $anahtar));
    }

    public function test_secenek_yoksa_bos_dizi_doner(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $this->assertSame([], FirmaEvrakZipUretici::secenekler($firma));
    }

    public function test_zip_secilen_evraklari_iceren_gecerli_bir_arsiv_uretir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $rd = RiskDegerlendirmesi::create(['firma_id' => $firma->id, 'yontem' => 'matris_5x5', 'rapor_tarihi' => now()]);
        $rd->maddeler()->create(['tehlike' => 'Test', 'olasilik' => 1, 'siddet' => 1]);
        DofRaporu::create(['firma_id' => $firma->id, 'maddeler' => [['tespit' => 'X', 'oncelik' => 'orta', 'durum' => 'acik']]]);

        $secenekler = array_keys(FirmaEvrakZipUretici::secenekler($firma));
        $yanit = FirmaEvrakZipUretici::zip($firma, $secenekler);

        $this->assertInstanceOf(StreamedResponse::class, $yanit);

        ob_start();
        $yanit->sendContent();
        $zipIcerik = ob_get_clean();

        $geciciDosya = tempnam(sys_get_temp_dir(), 'test-zip').'.zip';
        file_put_contents($geciciDosya, $zipIcerik);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($geciciDosya) === true);
        $this->assertSame(2, $zip->numFiles);
        $zip->close();
        unlink($geciciDosya);
    }

    public function test_zip_yalniz_secilenleri_dahil_eder(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        RiskDegerlendirmesi::create(['firma_id' => $firma->id, 'yontem' => 'matris_5x5', 'rapor_tarihi' => now()]);
        DofRaporu::create(['firma_id' => $firma->id, 'maddeler' => [['tespit' => 'X', 'oncelik' => 'orta', 'durum' => 'acik']]]);

        $secenekler = array_keys(FirmaEvrakZipUretici::secenekler($firma));
        $yanit = FirmaEvrakZipUretici::zip($firma, [$secenekler[0]]); // yalnız 1 tanesi seçili

        ob_start();
        $yanit->sendContent();
        $zipIcerik = ob_get_clean();

        $geciciDosya = tempnam(sys_get_temp_dir(), 'test-zip').'.zip';
        file_put_contents($geciciDosya, $zipIcerik);

        $zip = new ZipArchive;
        $zip->open($geciciDosya);
        $this->assertSame(1, $zip->numFiles);
        $zip->close();
        unlink($geciciDosya);
    }

    public function test_firmalar_listesindeki_evrak_indir_aksiyonu_calisir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        RiskDegerlendirmesi::create(['firma_id' => $firma->id, 'yontem' => 'matris_5x5', 'rapor_tarihi' => now()]);

        Livewire::test(ListFirmas::class)
            ->callTableAction('evrakIndir', $firma, data: ['kayitli' => array_keys(FirmaEvrakZipUretici::secenekler($firma))])
            ->assertSuccessful()
            ->assertFileDownloaded();
    }

    public function test_kayitli_evrak_yoksa_da_bos_formlar_icin_aksiyon_gorunur_secimsiz_indirmez(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(ListFirmas::class)
            ->assertTableActionVisible('evrakIndir', $firma)
            ->callTableAction('evrakIndir', $firma, data: ['kayitli' => [], 'atama' => [], 'egitim' => [], 'diger' => []])
            ->assertNotified('En az bir evrak seçin')
            ->assertNoFileDownloaded();
    }

    public function test_evrak_paketi_kayitli_ve_bos_formlari_firma_adiyla_tek_zipte_toplar(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Bert Plastik', 'tehlike_sinifi' => 'tehlikeli']);
        RiskDegerlendirmesi::create(['firma_id' => $firma->id, 'yontem' => 'matris_5x5', 'rapor_tarihi' => now()]);

        $yanit = FirmaEvrakPaketi::zip($firma, [
            'kayitli' => array_keys(FirmaEvrakZipUretici::secenekler($firma)),
            'atama' => ['calisan_temsilcisi', 'sondurme_ekibi', 'risk_degerlendirme_ekibi'],
            'egitim' => ['genel', 'isg_kurulu'],
            'diger' => ['calisan_temsilcisi_secim', 'isbasi_katilim'],
        ]);

        ob_start();
        $yanit->sendContent();
        $gecici = tempnam(sys_get_temp_dir(), 'pkt');
        file_put_contents($gecici, ob_get_clean());

        $zip = new ZipArchive;
        $zip->open($gecici);
        $adlar = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i));
        $zip->close();
        unlink($gecici);

        // 1 kayıtlı + 3 atama + 2 eğitim + 5 seçim belgesi + 1 işbaşı
        $this->assertCount(12, $adlar);
        $this->assertTrue($adlar->contains('bos-formlar/atama-calisan-temsilcisi.pdf'));
        $this->assertTrue($adlar->contains('bos-formlar/calisan-temsilcisi/oy-pusulasi-bos.pdf'));
        $this->assertSame(0, AtamaYazisi::count()); // boş formlar kayıt oluşturmaz
    }

    public function test_firma_duzenleme_sayfasinda_tek_tikla_tum_evrak_indirilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        RiskDegerlendirmesi::create(['firma_id' => $firma->id, 'yontem' => 'matris_5x5', 'rapor_tarihi' => now()]);
        DofRaporu::create(['firma_id' => $firma->id, 'maddeler' => [['tespit' => 'X', 'oncelik' => 'orta', 'durum' => 'acik']]]);

        Livewire::test(EditFirma::class, ['record' => $firma->getRouteKey()])
            ->callAction('tumEvrakIndir')
            ->assertSuccessful();
    }

    public function test_firma_duzenleme_sayfasinda_bos_formlar_secilip_indirilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(EditFirma::class, ['record' => $firma->getRouteKey()])
            ->assertActionVisible('tumEvrakIndir')
            ->callAction('tumEvrakIndir', data: ['atama' => ['koruma_ekibi'], 'egitim' => ['calisan_temsilcisi']])
            ->assertFileDownloaded();
    }
}
