<?php

namespace Tests\Feature;

use App\Filament\Pages\CalisanTemsilcisiSecimi as SecimSayfasi;
use App\Filament\Pages\ErisimDefteri;
use App\Filament\Pages\FirmaAnasayfasi;
use App\Models\CalisanTemsilcisiSecimi;
use App\Models\ErisimKaydi;
use App\Models\Firma;
use App\Models\MuayeneFormu;
use App\Models\SivilSavunmaPlani;
use App\Models\User;
use App\Support\CalisanTemsilcisiSecimiUretici;
use App\Support\FirmaEvrakZipUretici;
use App\Support\MevzuatYukumlulukMotoru;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;
use ZipArchive;

class FirmaAnasayfasiAtolyeTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    private function streamIcerigi(StreamedResponse $yanit): string
    {
        ob_start();
        $yanit->sendContent();

        return (string) ob_get_clean();
    }

    public function test_14_kalem_mevzuat_yukumlulukleri_motoru_9_calisan_cok_tehlikeli_icin_dogru_hesaplar(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Ahmet Bulut İnşaat',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '41.00.01',
            'calisan_sayisi' => 9,
        ]);

        $veri = MevzuatYukumlulukMotoru::hesapla($firma);

        $this->assertCount(14, $veri['yukumlulukler']);
        $this->assertCount(6, $veri['ilk_adimlar']);
        $this->assertCount(18, $veri['calismalar']);
        $this->assertSame(360, $veri['sureler']['igu_dk']);       // 9 * 40 dk = 6 sa
        $this->assertSame('6 sa', $veri['sureler']['igu_metin']);
        $this->assertSame(135, $veri['sureler']['hekim_dk']);     // 9 * 15 dk = 2 sa 15 dk
        $this->assertSame('2 sa 15 dk', $veri['sureler']['hekim_metin']);
        $this->assertFalse($veri['sureler']['dsp_zorunlu']);      // < 10 çalışan => aranmaz

        // 10 altı işyeri destek elemanı kuralı (Acil Durumlar Yön. m.11/4)
        $destek = collect($veri['yukumlulukler'])->firstWhere('no', 4);
        $this->assertStringContainsString('1 kişi', $destek['gereklilik']);

        // İSG Kurulu <50 çalışan => muaf
        $kurul = collect($veri['yukumlulukler'])->firstWhere('no', 10);
        $this->assertSame('muaf', $kurul['durum']);
    }

    public function test_firma_anasayfasi_acilir_ve_erisim_defterine_kayit_duser(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Anadolu İnşaat Ltd.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 15,
        ]);

        Livewire::test(FirmaAnasayfasi::class, ['firmaId' => $firma->id])
            ->assertOk()
            ->assertSee('Anadolu İnşaat Ltd.')
            ->assertSee('Mevzuat Yükümlülükleri (14 kalem)')
            ->assertSee('Denetim dosyası indir (ZIP)');

        $this->assertDatabaseHas('erisim_defteri', [
            'firma_id' => $firma->id,
            'islem' => 'firma_anasayfa',
        ]);
    }

    public function test_denetim_dosyasi_zip_saglik_kayitlarini_haric_tutar_ve_sha256_manifest_icerir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Kuzey Sanayi A.Ş.']);

        // Sağlık kaydı (KVKK gereği denetim ZIP'ine GİRMEMELİ)
        MuayeneFormu::create([
            'firma_id' => $firma->id,
            'calisan_ad_soyad' => 'Gizli Hasta',
            'muayene_tarihi' => now()->toDateString(),
            'muayene_turu' => 'periyodik',
        ]);

        // Sivil Savunma Planı (denetim ZIP'ine GİRMELİ)
        SivilSavunmaPlani::create([
            'firma_id' => $firma->id,
            'tesis_adi' => 'Kuzey Sanayi A.Ş.',
            'hazirlama_tarihi' => now()->toDateString(),
        ]);

        $zipIcerik = $this->streamIcerigi(FirmaEvrakZipUretici::denetimDosyasiZip($firma));
        $tmp = tempnam(sys_get_temp_dir(), 'mehse-denetim-test').'.zip';
        file_put_contents($tmp, $zipIcerik);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmp) === true);

        $manifest = $zip->getFromName('00_ICINDEKILER_SHA256.txt');
        $this->assertNotFalse($manifest);
        $this->assertStringContainsString('SAĞLIK KAYITLARI HARİÇ', $manifest);
        $this->assertStringContainsString('SHA256:', $manifest);
        $this->assertNotFalse($zip->locateName('sivil-savunma-plani-rev00.pdf'));

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $ad = (string) $zip->getNameIndex($i);
            $this->assertStringNotContainsString('muayene', mb_strtolower($ad));
        }

        $zip->close();
        @unlink($tmp);

        $this->assertDatabaseHas('erisim_defteri', [
            'firma_id' => $firma->id,
            'islem' => 'denetim_zip',
        ]);
    }

    public function test_kvkk_erisim_defteri_sayfasi_csv_uretir_ve_kurulum_komutu_calisir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Marmara Makine A.Ş.']);
        ErisimKaydi::kaydet('firma_anasayfa', $firma, $firma->unvan, 'Test giriş');

        $sayfa = Livewire::test(ErisimDefteri::class)
            ->assertOk()
            ->set('firmaId', $firma->id)
            ->assertSee('Marmara Makine A.Ş.');

        $csv = $this->streamIcerigi($sayfa->instance()->csvIndir());
        $this->assertStringContainsString('Marmara Makine A.Ş.', $csv);
        $this->assertStringContainsString('Tarih;Kullanıcı;İşlem', $csv);

        $this->artisan('kurulum:firma-atolyesi')->assertExitCode(0);
    }

    public function test_b4_calisan_temsilcisi_sonuc_duyurusu_pdf_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Ege Lojistik Ltd.']);
        $secim = CalisanTemsilcisiSecimi::firmaIcin($firma);
        $secim->update([
            'adaylar' => [['ad_soyad' => 'Ali Kaya', 'unvan' => 'Operatör', 'secildi' => true, 'bas_temsilci' => true]],
            'secilen_aday_index' => 0,
        ]);

        $pdf = $this->streamIcerigi(CalisanTemsilcisiSecimiUretici::secimSonucDuyurusuPdf($secim));
        $this->assertStringStartsWith('%PDF', $pdf);

        Livewire::test(SecimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->callAction('sonucDuyurusu');
    }
}
