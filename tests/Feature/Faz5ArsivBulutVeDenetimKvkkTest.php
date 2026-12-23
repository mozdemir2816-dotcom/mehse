<?php

namespace Tests\Feature;

use App\Filament\Pages\DokumanYonetimi;
use App\Models\ArsivDosya;
use App\Models\Firma;
use App\Models\RiskDegerlendirmesi;
use App\Models\SayfaYetkisi;
use App\Models\TeftisPaylasimi;
use App\Models\User;
use App\Support\ArsivBulutYedegi;
use App\Support\FirmaIsgDosyasi;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class Faz5ArsivBulutVeDenetimKvkkTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulut_arsiv_yedegi_zip_yetkisiz_uzmana_saglik_dosyalarini_ve_manifestini_vermez(): void
    {
        Storage::fake('public');

        $uzman = User::factory()->create([
            'rol' => 'uzman',
            'unvan' => 'b_sinifi',
            'aktif' => true,
        ]);
        $hekim = User::factory()->create([
            'rol' => User::ROL_ISYERI_HEKIMI,
            'unvan' => 'isyeri_hekimi',
            'aktif' => true,
        ]);

        $firma = Firma::factory()->for($uzman)->create(['aktif' => true]);
        $hekim->paylasilanFirmalar()->attach($firma->id);

        Storage::disk('public')->put('arsiv/risk-raporu.pdf', '%PDF-1.4 risk');
        Storage::disk('public')->put('arsiv/ek2-saglik.pdf', '%PDF-1.4 gizli-saglik');
        Storage::disk('public')->put('arsiv/kan-tahlili.pdf', '%PDF-1.4 gizli-tahlil');

        ArsivDosya::create([
            'firma_id' => $firma->id,
            'kategori' => 'risk_degerlendirmesi',
            'baslik' => 'Yürürlükteki Risk Raporu',
            'dosya_yolu' => 'arsiv/risk-raporu.pdf',
            'dosya_adi' => 'risk-raporu.pdf',
            'aktif' => true,
        ]);

        ArsivDosya::create([
            'firma_id' => $firma->id,
            'kategori' => 'saglik_raporlari',
            'baslik' => 'Gizli EK-2 Muayene',
            'dosya_yolu' => 'arsiv/ek2-saglik.pdf',
            'dosya_adi' => 'ek2-saglik.pdf',
            'aktif' => true,
        ]);

        ArsivDosya::create([
            'firma_id' => $firma->id,
            'kategori' => 'Periyodik Tahlil Sonuçları',
            'baslik' => 'Gizli Hemogram Tahlili',
            'dosya_yolu' => 'arsiv/kan-tahlili.pdf',
            'dosya_adi' => 'kan-tahlili.pdf',
            'aktif' => true,
        ]);

        // 1) Normal İSG Uzmanı: Bulut Arşiv ZIP'inde yalnız risk dosyası olmalı; sağlık dosyaları ve manifest kayıtları dışlanmalı.
        $uzmanYanit = ArsivBulutYedegi::indir($uzman, $firma->id);
        $this->assertNotNull($uzmanYanit);

        $uzmanZipYolu = $uzmanYanit->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($uzmanZipYolu));

        $uzmanDosyalar = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $uzmanDosyalar[] = $zip->getNameIndex($i);
        }
        $uzmanManifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        $zip->close();
        @unlink($uzmanZipYolu);

        $this->assertSame(1, $uzmanManifest['dosya_sayisi']);
        $this->assertCount(1, $uzmanManifest['kayitlar']);
        $this->assertSame('risk_degerlendirmesi', $uzmanManifest['kayitlar'][0]['kategori']);
        $this->assertStringNotContainsString('ek2-saglik', implode('|', $uzmanDosyalar));
        $this->assertStringNotContainsString('kan-tahlili', implode('|', $uzmanDosyalar));
        $this->assertStringContainsString('risk-raporu.pdf', implode('|', $uzmanDosyalar));

        // 2) Atanmış İşyeri Hekimi: tüm 3 dosyayı (sağlık dahil) alabilir.
        $hekimYanit = ArsivBulutYedegi::indir($hekim, $firma->id);
        $this->assertNotNull($hekimYanit);

        $hekimZipYolu = $hekimYanit->getFile()->getPathname();
        $zip2 = new ZipArchive;
        $this->assertTrue($zip2->open($hekimZipYolu));
        $hekimManifest = json_decode((string) $zip2->getFromName('manifest.json'), true);
        $zip2->close();
        @unlink($hekimZipYolu);

        $this->assertSame(3, $hekimManifest['dosya_sayisi']);
        $this->assertCount(3, $hekimManifest['kayitlar']);
    }

    public function test_arsiv_ekraninda_saglik_raporlari_karti_ve_kategorisi_yetkisiz_uzmana_kapali(): void
    {
        $uzman = User::factory()->create([
            'rol' => 'uzman',
            'unvan' => 'b_sinifi',
            'aktif' => true,
        ]);
        SayfaYetkisi::create(['user_id' => $uzman->id, 'sayfa_anahtari' => 'dokuman-yonetimi']);
        $firma = Firma::factory()->for($uzman)->create(['aktif' => true]);

        $this->actingAs($uzman);
        Filament::setCurrentPanel('admin');

        $komponent = Livewire::test(DokumanYonetimi::class, [
            'firmaId' => $firma->id,
            'kategoriAnahtari' => 'saglik_raporlari',
        ]);

        // ?kategori=saglik_raporlari ile girildiğinde yetkisiz uzmanda sıfırlanmalı
        $komponent->assertSet('kategoriAnahtari', null);
        $komponent->assertDontSee('Sağlık Raporları');

        $sayfa = $komponent->instance();
        $this->assertArrayNotHasKey('saglik_raporlari', $sayfa->kartlar);
        $this->assertArrayNotHasKey('saglik_raporlari', $sayfa->gorunurKategoriler);

        $duzSecenekler = collect($sayfa->kategoriSecenekleri())->flatMap(fn ($grup) => array_keys($grup))->all();
        $this->assertNotContains('saglik_raporlari', $duzSecenekler);

        // Doğrudan Livewire çağrısıyla kategoriAc('saglik_raporlari') → 403 Forbidden
        $komponent->call('kategoriAc', 'saglik_raporlari')->assertForbidden();

        // Tıbbi veri yetkili kullanıcı (sahip) için 'saglik_raporlari' görünür kalır
        $sahip = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $this->actingAs($sahip);

        $sahipSayfa = Livewire::test(DokumanYonetimi::class, ['firmaId' => $firma->id])->instance();
        $this->assertArrayHasKey('saglik_raporlari', $sahipSayfa->kartlar);
        $this->assertArrayHasKey('saglik_raporlari', $sahipSayfa->gorunurKategoriler);
    }

    public function test_firma_isg_dosyasi_ve_mufettis_ozeti_taslak_ve_arsiv_riski_gostermez(): void
    {
        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->for($uzman)->create([
            'aktif' => true,
            'tehlike_sinifi' => 'tehlikeli',
        ]);

        $this->actingAs($uzman);
        Filament::setCurrentPanel('admin');

        // 1) Yalnız taslak risk varken FirmaIsgDosyasi özeti bunu yürürlükteki rapor gibi göstermemeli
        $taslak = RiskDegerlendirmesi::create([
            'firma_id' => $firma->id,
            'belge_no' => 'RD-TASLAK-001',
            'yontem' => 'fine_kinney',
            'durum' => 'taslak',
            'rapor_tarihi' => now(),
            'gecerlilik_tarihi' => now()->addYears(4),
        ]);

        $arsiv = RiskDegerlendirmesi::create([
            'firma_id' => $firma->id,
            'belge_no' => 'RD-ARSIV-002',
            'yontem' => 'fine_kinney',
            'durum' => 'arsiv',
            'rapor_tarihi' => now()->subDay(),
            'gecerlilik_tarihi' => now()->addYears(4),
        ]);

        $gruplarSadeceTaslak = FirmaIsgDosyasi::gruplar($firma);
        $this->assertSame('Eksik', $gruplarSadeceTaslak['risk']['satirlar'][0]['etiket']);
        $this->assertNull($gruplarSadeceTaslak['risk']['satirlar'][0]['pdf']);

        // 2) Yürürlükteki (yayinlandi) risk eklendiğinde hem FirmaIsgDosyasi hem Müfettiş özeti yalnız onu göstermeli
        $yayinlandi = RiskDegerlendirmesi::create([
            'firma_id' => $firma->id,
            'belge_no' => 'RD-YURURLUK-003',
            'yontem' => 'fine_kinney',
            'durum' => 'yayinlandi',
            'rapor_tarihi' => now()->subDays(5),
            'gecerlilik_tarihi' => now()->addYears(4),
        ]);

        $gruplar = FirmaIsgDosyasi::gruplar($firma);
        $this->assertSame('risk:'.$yayinlandi->id, $gruplar['risk']['satirlar'][0]['pdf']);
        $this->assertStringContainsString('RD-YURURLUK-003', $gruplar['risk']['satirlar'][0]['bilgi']);

        // Müfettiş teftiş paylaşım sayfası da taslak/arşiv riskleri gizleyip yürürlüktekini göstermeli
        $paylasim = TeftisPaylasimi::create([
            'firma_id' => $firma->id,
            'user_id' => $uzman->id,
            'token' => Str::random(32),
            'baslik' => 'Faz 5 Teftiş Doğrulaması',
            'bitis_tarihi' => now()->addDays(7),
            'aktif' => true,
        ]);

        $this->get('/teftis/'.$paylasim->token)
            ->assertOk()
            ->assertSee('RD-YURURLUK-003')
            ->assertDontSee($taslak->belge_no)
            ->assertDontSee($arsiv->belge_no);
    }
}
