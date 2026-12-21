<?php

namespace Tests\Feature;

use App\Filament\Pages\HapYonetimi;
use App\Models\User;
use App\Support\HapWordTabloServisi;
use App\Support\HapYeniYilSihirbaziServisi;
use App\Support\HapYonetimServisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/** Yeni Yıl Sihirbazı: yalnız yıllık değişen yerler güncellenir, şablon ve prosedürler değişmez. */
class HapYeniYilSihirbaziTest extends TestCase
{
    use RefreshDatabase;

    private const ISTATISTIK = 'Birimimizde 2026 yılı ilk 11 ayında toplam 1021 hasta tedavi edilmiş olup hizmet sürmektedir.';

    private function geciciSablon(): string
    {
        $kok = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_sihirbaz_test_'.uniqid();
        $this->app->useStoragePath($kok);
        File::ensureDirectoryExists(HapYonetimServisi::sablonKlasoru());
        $this->assertStringStartsWith($kok, HapYonetimServisi::anaKlasor());

        $p = fn (string $m) => '<w:p><w:r><w:t xml:space="preserve">'.htmlspecialchars($m, ENT_XML1).'</w:t></w:r></w:p>';
        $xml = '<?xml version="1.0"?><w:document><w:body>'
            .$p('Hastane içi iletişim 50 adet telsiz ile sağlanacaktır.')
            .$p('Hastanemizde 92 adet asansör bulunmaktadır.')
            .$p('Hastanenin toplam yatak sayısı:1435')
            .$p(self::ISTATISTIK)
            .$p('HAP Uygulama Yönetmeliği’nin 14’üncü maddesinde belirtilen değişiklik ve güncelleme çalışmaları yürütülür.')
            .$p('Olay Yonetim Ekibi tarafından tarafından doldurulur; ihtiyac ve talepler yazılır.')
            .$p('SOP 21 Hastane İçi Yangın prosedür metni aynen kalır.')
            .'</w:body></w:document>';
        $yol = HapYonetimServisi::sablonKlasoru().DIRECTORY_SEPARATOR.'HAP_2027_Tam_Plan_Test.docx';
        $zip = new ZipArchive;
        $zip->open($yol, ZipArchive::CREATE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types/>');
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();

        return $yol;
    }

    private function ciktiMetni(array $veri): string
    {
        $sonuc = HapYonetimServisi::wordUret('HAP_2027_Tam_Plan_Test.docx', $veri);
        $zip = new ZipArchive;
        $zip->open($sonuc['yol']);
        $metin = HapWordTabloServisi::metinCikar((string) $zip->getFromName('word/document.xml'));
        $zip->close();
        @unlink($sonuc['yol']);

        return $metin;
    }

    public function test_gosterge_degisince_yalniz_ilgili_ifade_degisir_baz_degerde_metne_dokunulmaz(): void
    {
        $sablon = $this->geciciSablon();
        $ozet = md5_file($sablon);
        $veri = ['yillik_ayarlar' => ['plan_yili' => '2027']];

        $this->assertSame([], HapYeniYilSihirbaziServisi::gostergeDegisiklikleri($veri), 'Girilmemiş gösterge baz değerde kalır');
        $this->assertStringContainsString('50 adet telsiz', $this->ciktiMetni($veri));

        $veri['yillik_gostergeler'] = ['telsiz' => 60, 'asansor' => 92];
        $veri['yatak_ve_fiziki'] = ['tescilli_toplam_yatak' => 1500];
        $metin = $this->ciktiMetni($veri);

        $this->assertStringContainsString('60 adet telsiz', $metin);
        $this->assertStringContainsString('92 adet asansör', $metin);
        $this->assertStringContainsString('yatak sayısı:1500', $metin);
        $this->assertStringContainsString('SOP 21 Hastane İçi Yangın prosedür metni aynen kalır.', $metin);
        $this->assertSame($ozet, md5_file($sablon), 'Şablon dosyası değişmemeli');

        $liste = collect(HapYeniYilSihirbaziServisi::gostergeListesi($veri, HapWordTabloServisi::sablonMetni($sablon)))->keyBy('kod');
        $this->assertTrue($liste['telsiz']['degisti']);
        $this->assertSame(1, $liste['telsiz']['adet']);
        $this->assertFalse($liste['asansor']['degisti']);
    }

    public function test_yazim_paketi_ve_madde_atfi_ciktida_duzelir(): void
    {
        $this->geciciSablon();
        $metin = $this->ciktiMetni(['yillik_ayarlar' => ['plan_yili' => '2027']]);

        $this->assertStringContainsString('Yönetmeliği’nin 15’inci maddesinde', $metin);
        $this->assertStringContainsString('Olay Yönetim Ekibi tarafından doldurulur; ihtiyaç ve talepler', $metin);
        $this->assertStringNotContainsString('tarafından tarafından', $metin);
    }

    public function test_istatistik_paragrafi_bulunur_ve_yeni_metin_ciktiya_yazilir(): void
    {
        $sablon = $this->geciciSablon();
        $metin = HapWordTabloServisi::sablonMetni($sablon);

        $paragraflar = HapYeniYilSihirbaziServisi::istatistikParagraflari($metin, '2027');
        $this->assertSame([self::ISTATISTIK], array_column($paragraflar, 'metin'));

        $yeni = 'Birimimizde 2027 yılı ilk 11 ayında toplam 1200 hasta tedavi edilmiş olup hizmet sürmektedir.';
        $this->assertSame('eklendi', HapYeniYilSihirbaziServisi::istatistikKaydet(self::ISTATISTIK, $yeni, 'Test', $metin)['durum']);
        $this->assertStringContainsString('1200 hasta', $this->ciktiMetni(['yillik_ayarlar' => ['plan_yili' => '2027']]));

        $this->assertSame('silindi', HapYeniYilSihirbaziServisi::istatistikKaydet(self::ISTATISTIK, '', 'Test', $metin)['durum']);
        $this->assertStringContainsString('1021 hasta', $this->ciktiMetni(['yillik_ayarlar' => ['plan_yili' => '2027']]));
    }

    public function test_adim_isaretleme_tablo2_satiri_ekler_tekrarlamaz(): void
    {
        $veri = ['yillik_ayarlar' => ['plan_yili' => '2028'], 'degisiklik_kayitlari' => []];
        $this->assertCount(6, HapYeniYilSihirbaziServisi::eksikAdimlar($veri));

        $veri = HapYeniYilSihirbaziServisi::adimIsaretle($veri, 'gosterge', 'guncellendi', 'Uzman', 'telsiz 60');
        $veri = HapYeniYilSihirbaziServisi::adimIsaretle($veri, 'gosterge', 'guncellendi', 'Uzman', 'telsiz 62');
        $veri = HapYeniYilSihirbaziServisi::adimIsaretle($veri, 'tablo', 'degismedi', 'Uzman');

        $this->assertCount(1, $veri['degisiklik_kayitlari']);
        $this->assertSame('HAP 2028 yıllık güncelleme: Sayısal göstergeler — telsiz 62', $veri['degisiklik_kayitlari'][0]['konu']);
        $this->assertCount(4, HapYeniYilSihirbaziServisi::eksikAdimlar($veri));

        $veri = HapYeniYilSihirbaziServisi::adimIsaretle($veri, 'tablo', '', 'Uzman');
        $this->assertCount(5, HapYeniYilSihirbaziServisi::eksikAdimlar($veri));
        $this->assertSame($veri, HapYeniYilSihirbaziServisi::adimIsaretle($veri, 'yok_boyle', 'guncellendi', 'Uzman'));
    }

    public function test_onizleme_yillik_ve_yazim_degisikliklerini_ayirir(): void
    {
        $sablon = $this->geciciSablon();
        $veri = ['yillik_ayarlar' => ['plan_yili' => '2027'], 'yillik_gostergeler' => ['telsiz' => 60]];
        $oz = collect(HapYeniYilSihirbaziServisi::onizleme($veri, HapWordTabloServisi::sablonMetni($sablon)));

        $this->assertTrue($oz->contains(fn ($o) => $o['eski'] === '50 adet telsiz' && $o['yeni'] === '60 adet telsiz' && $o['tur'] === 'Yıllık güncelleme'));
        $this->assertTrue($oz->contains(fn ($o) => $o['eski'] === 'Olay Yonetim' && $o['tur'] === 'Yazım düzeltmesi'));
        $this->assertFalse($oz->contains(fn ($o) => $o['adet'] === 0));
    }

    public function test_sihirbaz_sekmesi_acilir_ve_isaretleme_kaydedilir(): void
    {
        $this->geciciSablon();
        $this->actingAs(User::factory()->create(['rol' => 'sahip', 'aktif' => true]));

        Livewire::test(HapYonetimi::class)
            ->call('sekmeSec', 'sihirbaz')
            ->assertOk()
            ->assertSee('Yeni Yıl Sihirbazı')
            ->assertSee('Gösterge Kartı')
            ->set('veri.yillik_gostergeler.telsiz', '60')
            ->call('sihirbazGostergeKaydet')
            ->set('sihirbazNotlar.gosterge', 'telsiz 60')
            ->call('sihirbazIsaretle', 'gosterge', 'guncellendi')
            ->call('sihirbazOnizlemeDegistir')
            ->assertSee('60 adet telsiz');

        $veri = HapYonetimServisi::veriOku();
        $this->assertSame(60, $veri['yillik_gostergeler']['telsiz']);
        $this->assertSame('guncellendi', $veri['yeni_yil_sihirbazi']['2027']['gosterge']['durum']);
        $this->assertStringContainsString('Sayısal göstergeler — telsiz 60', end($veri['degisiklik_kayitlari'])['konu']);
    }
}
