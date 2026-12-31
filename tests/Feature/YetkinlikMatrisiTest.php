<?php

namespace Tests\Feature;

use App\Filament\Pages\YetkinlikMatrisi;
use App\Filament\Resources\Calisans\Pages\ViewCalisan;
use App\Models\AcilEkip;
use App\Models\AcilEkipUyesi;
use App\Models\Calisan;
use App\Models\CalisanYetkinlik;
use App\Models\EgitimKaydi;
use App\Models\Firma;
use App\Models\MuayeneFormu;
use App\Models\User;
use App\Support\YapilacakIslerServisi;
use App\Support\YetkinlikMatrisiMotoru;
use App\Support\YetkinlikMatrisiUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class YetkinlikMatrisiTest extends TestCase
{
    use RefreshDatabase;

    private User $sahip;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sahip = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $this->actingAs($this->sahip);
        $this->firma = Firma::factory()->for($this->sahip)->create([
            'unvan' => 'Anadolu Metal A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 35,
            'aktif' => true,
        ]);
    }

    public function test_katalogda_18_yetkinlik_ve_16_rol_sablonu_tanimlidir(): void
    {
        $this->assertCount(18, YetkinlikMatrisiMotoru::YETKINLIKLER);
        $this->assertCount(16, YetkinlikMatrisiMotoru::ROL_SABLONLARI);

        foreach (YetkinlikMatrisiMotoru::ROL_SABLONLARI as $rolKod => $rol) {
            foreach ($rol['yetkinlikler'] as $yKod) {
                $this->assertArrayHasKey($yKod, YetkinlikMatrisiMotoru::YETKINLIKLER, "{$rolKod} -> {$yKod} geçersiz");
            }
        }
    }

    public function test_matris_mevcut_egitim_muayene_myk_ve_acil_ekip_kayitlarini_otomatik_ceker(): void
    {
        $calisan = Calisan::factory()->for($this->firma)->create([
            'ad_soyad' => 'Selim Kaya',
            'gorev' => 'Kaynak Ustası',
            'ise_giris' => now()->subYears(2)->toDateString(),
            'myk_gecerlilik' => now()->addMonths(8)->toDateString(),
            'aktif' => true,
        ]);

        EgitimKaydi::create([
            'calisan_id' => $calisan->id,
            'tur' => 'temel_isg',
            'tarih' => now()->subMonths(3)->toDateString(),
        ]);

        MuayeneFormu::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $calisan->id,
            'muayene_tarihi' => now()->subMonths(2)->toDateString(),
            'ozgecmis' => 'GIZLI_KLINIK_DETAY',
        ]);

        $ekip = AcilEkip::create([
            'firma_id' => $this->firma->id,
            'tur' => 'sondurme',
            'ad' => 'Söndürme Ekibi',
        ]);
        AcilEkipUyesi::create([
            'acil_ekip_id' => $ekip->id,
            'calisan_id' => $calisan->id,
            'ad_soyad' => $calisan->ad_soyad,
            'belge_tarihi' => now()->subMonths(1)->toDateString(),
            'belge_bitis' => now()->addMonths(11)->toDateString(),
        ]);

        $matris = YetkinlikMatrisiMotoru::matris($this->firma);
        $this->assertCount(1, $matris['satirlar']);
        $hucreler = $matris['satirlar'][0]['hucreler'];

        $this->assertSame('gecerli', $hucreler['ise_baslama']['durum']);
        $this->assertSame('gecerli', $hucreler['temel_isg']['durum']);
        $this->assertSame('gecerli', $hucreler['saglik_muayene']['durum']);
        $this->assertSame('gecerli', $hucreler['myk_mesleki']['durum']);
        $this->assertSame('gecerli', $hucreler['sondurme_ekibi']['durum']);
        $this->assertStringNotContainsString('GIZLI_KLINIK_DETAY', json_encode($matris));
    }

    public function test_canli_acil_durum_ekip_yeterlilik_dogrulayicisi_dogru_hesaplar(): void
    {
        // 35 çalışanlı Çok Tehlikeli firma: Söndürme/Kurtarma/Koruma her biri ceil(35/30) = 2, İlkyardımcı ceil(35/10) = 4
        $c1 = Calisan::factory()->for($this->firma)->create(['aktif' => true]);
        $c2 = Calisan::factory()->for($this->firma)->create(['aktif' => true]);

        CalisanYetkinlik::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $c1->id,
            'yetkinlik_kodu' => 'sondurme_ekibi',
            'tamamlanma_tarihi' => now()->subMonth()->toDateString(),
            'gecerlilik_bitis' => now()->addMonths(11)->toDateString(),
        ]);
        CalisanYetkinlik::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $c2->id,
            'yetkinlik_kodu' => 'sondurme_ekibi',
            'tamamlanma_tarihi' => now()->subMonth()->toDateString(),
            'gecerlilik_bitis' => now()->addMonths(11)->toDateString(),
        ]);

        $matris = YetkinlikMatrisiMotoru::matris($this->firma);
        $ekip = $matris['ekip_yeterlilik'];

        $this->assertSame(2, $ekip['sondurme_ekibi']['gereken']);
        $this->assertSame(2, $ekip['sondurme_ekibi']['mevcut']);
        $this->assertTrue($ekip['sondurme_ekibi']['yeterli']);

        $this->assertSame(4, $ekip['ilkyardim']['gereken']);
        $this->assertSame(0, $ekip['ilkyardim']['mevcut']);
        $this->assertSame(4, $ekip['ilkyardim']['eksik']);
        $this->assertFalse($ekip['ilkyardim']['yeterli']);
    }

    public function test_rol_sablonu_uygulama_hucre_guncelleme_ve_yenileme_takvimi_calisir(): void
    {
        $calisan = Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Emre Elektrik', 'gorev' => 'Elektrikçi', 'aktif' => true]);

        $lw = Livewire::test(YetkinlikMatrisi::class)
            ->set('firmaId', $this->firma->id)
            ->set('rolCalisanId', $calisan->id)
            ->set('rolKodu', 'elektrikci')
            ->call('rolSablonuUygula')
            ->assertSee('Emre Elektrik');

        // Elektrikçi rol şablonunda 8 zorunlu yetkinlik vardır
        $this->assertSame(8, CalisanYetkinlik::where('calisan_id', $calisan->id)->where('zorunlu_mu', true)->count());

        // Hücre aç ve LOTO kaydını 15 gün kala bitecek şekilde kaydet
        $lw->call('hucreAc', $calisan->id, 'loto_eked')
            ->set('duzenleTamamlanma', now()->subYears(2)->addDays(15)->toDateString())
            ->set('duzenleBitis', now()->addDays(15)->toDateString())
            ->set('duzenleBelgeNo', 'LOTO-2026-88')
            ->call('hucreKaydet');

        $matris = YetkinlikMatrisiMotoru::matris($this->firma);
        $takvimKodlari = array_column($matris['yenileme_takvimi'], 'yetkinlik_kodu');
        $this->assertContains('loto_eked', $takvimKodlari);
    }

    public function test_pdf_word_ve_excel_yetkinlik_matrisi_ciktilari_uretilir(): void
    {
        Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Test Personel', 'aktif' => true]);
        $matris = YetkinlikMatrisiMotoru::matris($this->firma);

        foreach ([
            [YetkinlikMatrisiUretici::pdf($this->firma, $matris), '%PDF'],
            [YetkinlikMatrisiUretici::word($this->firma, $matris), 'PK'],
            [YetkinlikMatrisiUretici::excel($this->firma, $matris), 'PK'],
        ] as [$yanit, $imza]) {
            $this->assertInstanceOf(StreamedResponse::class, $yanit);
            ob_start();
            $yanit->sendContent();
            $icerik = ob_get_clean();
            $this->assertStringStartsWith($imza, $icerik);
        }
    }

    public function test_kurulum_yetkinlik_matrisi_komutu_idempotent_calisir(): void
    {
        $this->artisan('kurulum:yetkinlik-matrisi')
            ->expectsOutputToContain('KURULUM_TAMAM')
            ->assertSuccessful();
    }

    public function test_trafik_isigi_durumlari_hizli_guncelleme_dosya_yukleme_ve_filtreler(): void
    {
        Storage::fake('public');

        $c1 = Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Ahmet Kaynak', 'gorev' => 'Kaynakçı', 'aktif' => true]);
        $c2 = Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Mehmet Ofis', 'gorev' => 'Muhasebe', 'aktif' => true]);

        // 4 farklı durum: dolmus, yaklasan, eksik, gecerli
        CalisanYetkinlik::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $c1->id,
            'yetkinlik_kodu' => 'yuksekte_calisma',
            'zorunlu_mu' => true,
            'tamamlanma_tarihi' => now()->subYears(2)->toDateString(),
            'gecerlilik_bitis' => now()->subDays(10)->toDateString(),
        ]);
        CalisanYetkinlik::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $c1->id,
            'yetkinlik_kodu' => 'kapali_alan',
            'zorunlu_mu' => true,
            'tamamlanma_tarihi' => now()->subMonths(11)->toDateString(),
            'gecerlilik_bitis' => now()->addDays(12)->toDateString(),
        ]);
        CalisanYetkinlik::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $c1->id,
            'yetkinlik_kodu' => 'loto_eked',
            'zorunlu_mu' => true,
        ]);

        $matris = YetkinlikMatrisiMotoru::matris($this->firma);
        $satir1 = collect($matris['satirlar'])->firstWhere('calisan_id', $c1->id);
        $this->assertSame('dolmus', $satir1['hucreler']['yuksekte_calisma']['durum']);
        $this->assertSame('yaklasan', $satir1['hucreler']['kapali_alan']['durum']);
        $this->assertSame('eksik', $satir1['hucreler']['loto_eked']['durum']);

        // Görev ve yetkinlik filtresi + hızlı hücre güncellemesi (süresi dolmuşu yeşile çevir + PDF ekle)
        $dosya = UploadedFile::fake()->create('yuksekte-sertifika.pdf', 120, 'application/pdf');
        $lw = Livewire::test(YetkinlikMatrisi::class)
            ->set('firmaId', $this->firma->id)
            ->set('gorevFiltre', 'Kaynakçı');

        $this->assertCount(1, $lw->instance()->filtrelenmisSatirlar);
        $this->assertSame('Ahmet Kaynak', $lw->instance()->filtrelenmisSatirlar[0]['ad_soyad']);

        $lw->set('yetkinlikFiltre', 'yuksekte_calisma');
        $this->assertSame(['yuksekte_calisma'], array_keys($lw->instance()->gorunenYetkinlikler));

        $lw->call('hucreAc', $c1->id, 'yuksekte_calisma')
            ->set('duzenleTamamlanma', now()->toDateString())
            ->set('duzenleBitis', now()->addYear()->toDateString())
            ->set('duzenleBelgeNo', 'YUK-2026-99')
            ->set('duzenleDosya', $dosya)
            ->call('hucreKaydet');

        $guncel = YetkinlikMatrisiMotoru::matris($this->firma);
        $satir1Guncel = collect($guncel['satirlar'])->firstWhere('calisan_id', $c1->id);
        $this->assertSame('gecerli', $satir1Guncel['hucreler']['yuksekte_calisma']['durum']);
        $this->assertSame('YUK-2026-99', $satir1Guncel['hucreler']['yuksekte_calisma']['belge_no']);
        $this->assertNotEmpty($satir1Guncel['hucreler']['yuksekte_calisma']['dosya_yolu']);
        Storage::disk('public')->assertExists($satir1Guncel['hucreler']['yuksekte_calisma']['dosya_yolu']);
    }

    public function test_calisan_360_karti_yapilacak_isler_entegrasyonu_ve_rol_izolasyonu(): void
    {
        $calisan = Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Kemal Bakımcı', 'gorev' => 'Bakım Teknisyeni', 'aktif' => true]);

        CalisanYetkinlik::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $calisan->id,
            'yetkinlik_kodu' => 'loto_eked',
            'zorunlu_mu' => true,
            'tamamlanma_tarihi' => now()->subYears(2)->toDateString(),
            'gecerlilik_bitis' => now()->addDays(10)->toDateString(),
            'belge_no' => 'LOTO-360-01',
        ]);

        // 1) Çalışan 360° Kartında özel yetkinlik ve belge no görünmeli
        Livewire::test(ViewCalisan::class, ['record' => $calisan->getRouteKey()])
            ->assertOk()
            ->assertSee('Yetkinlik Matrisi')
            ->assertSee('Enerji İzolasyonu (LOTO / EKED)')
            ->assertSee('LOTO-360-01');

        // 2) Yapılacak İşler kuyruğunda 'yetkinlik' kategorisinde yer almalı
        $kuyruk = YapilacakIslerServisi::kuyruk($this->sahip);
        $yetkKalem = $kuyruk->firstWhere('kategori', 'yetkinlik');
        $this->assertNotNull($yetkKalem);
        $this->assertStringContainsString('Kemal Bakımcı', $yetkKalem['baslik']);
        $this->assertStringContainsString('LOTO', $yetkKalem['baslik']);

        // 3) Başka uzmanın firması matriste görünmez
        $baskaUzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $baskaFirma = Firma::factory()->for($baskaUzman)->create(['unvan' => 'Başka Firma Ltd.', 'aktif' => true]);
        $matrisTest = Livewire::test(YetkinlikMatrisi::class);
        $this->assertArrayNotHasKey($baskaFirma->id, $matrisTest->instance()->firmalar);
    }
}
