<?php

namespace Tests\Feature;

use App\Filament\Pages\IsIzinFormu as IsIzinFormuSayfasi;
use App\Filament\Pages\KurtarmaPlani as KurtarmaPlaniSayfasi;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsIzinFormu;
use App\Models\KurtarmaEkipmanKontrolu;
use App\Models\KurtarmaPlani;
use App\Models\User;
use App\Services\KurtarmaPlaniServisi;
use App\Support\KurtarmaPlaniUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class KurtarmaPlaniTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['rol' => 'sahip']);
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create();
    }

    public function test_katalog_8_senaryo_10_rol_ve_28_ekipman_tutarliligi(): void
    {
        $servis = app(KurtarmaPlaniServisi::class);
        $senaryolar = $servis->senaryolar();
        $roller = $servis->roller();
        $ekipmanlar = $servis->ekipmanKatalogu();
        $kategoriler = $servis->ekipmanKategorileri();

        $this->assertCount(8, $senaryolar);
        $this->assertCount(10, $roller);
        $this->assertCount(28, $ekipmanlar);
        $this->assertCount(6, $kategoriler);

        foreach ($senaryolar as $kod => $s) {
            $this->assertGreaterThan(0, $s['hedef_dakika'], "$kod hedef_dakika");
            $this->assertNotEmpty($s['yapilmayacaklar'], "$kod yapilmayacaklar");
            foreach ($s['zorunlu_roller'] as $rk) {
                $this->assertArrayHasKey($rk, $roller, "$kod rol eksik: $rk");
            }
            foreach ($s['zorunlu_ekipmanlar'] as $ek) {
                $this->assertArrayHasKey($ek, $ekipmanlar, "$kod ekipman eksik: $ek");
            }
        }
    }

    public function test_bloklayici_hazirlik_kapisi_ve_observer_otomatik_guncelleme(): void
    {
        $calisan = Calisan::create([
            'firma_id' => $this->firma->id,
            'ad_soyad' => 'Mehmet Kaya',
            'telefon' => '05321112233',
            'gorev' => 'Bakım Teknisyeni',
            'aktif' => true,
        ]);

        // Varsayılan yüksekte askıda kalma senaryosu: 8 zorunlu ekipman eksik → bloklu!
        $sayfa = Livewire::test(KurtarmaPlaniSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('calismaAlani', 'Çatı +12m Kotu')
            ->set('ekipSatirlari.0.calisan_id', $calisan->id)
            ->assertSet('ekipSatirlari.0.ad_soyad', 'Mehmet Kaya')
            ->assertSet('ekipSatirlari.0.telefon', '05321112233')
            ->assertSee('BLOKLAYICI HAZIRLIK KAPISI')
            ->call('kaydet');

        $plan = KurtarmaPlani::where('firma_id', $this->firma->id)->sole();
        $this->assertMatchesRegularExpression('/^KP-\d{4}-0001$/', $plan->plan_kodu);
        $this->assertSame('yuksekte_askida_kalma', $plan->senaryo_kodu);
        $this->assertSame(15, $plan->hedef_mudahale_dakika);
        $this->assertSame('eksik_ekipman', $plan->hazirlik_durumu);
        $this->assertSame(8, $plan->eksik_ekipman_sayisi);
        $this->assertTrue($plan->blokluMu());
        $this->assertCount(1, $plan->ekipUyeleri);

        // Tüm ekipmanları Var işaretle → blok kalkar, hazirlik_durumu = 'hazir'
        $sayfa->call('tumEkipmanlariVarIsaretle')
            ->assertSee('HAZIRLIK KAPISI GEÇİLDİ')
            ->call('kaydet');

        $plan->refresh();
        $this->assertSame('hazir', $plan->hazirlik_durumu);
        $this->assertSame(0, $plan->eksik_ekipman_sayisi);
        $this->assertFalse($plan->blokluMu());

        // Eloquent observer: tek bir zorunlu ekipman tekrar 'eksik' yapılınca plan otomatik tekrar bloklanır
        $ilkKontrol = $plan->ekipmanKontrolleri()->first();
        $this->assertInstanceOf(KurtarmaEkipmanKontrolu::class, $ilkKontrol);
        $ilkKontrol->update(['durum' => 'eksik']);

        $plan->refresh();
        $this->assertSame('eksik_ekipman', $plan->hazirlik_durumu);
        $this->assertSame(1, $plan->eksik_ekipman_sayisi);
        $this->assertTrue($plan->blokluMu());
    }

    public function test_is_izin_formu_entegrasyonu_senaryo_otomatik_secer_ve_baglar(): void
    {
        $izin = IsIzinFormu::create([
            'firma_id' => $this->firma->id,
            'calisma_alani' => 'Silo-3 Menhol İçi',
            'izin_turleri' => ['Kapalı Alan Çalışması'],
            'is_detayi' => 'Tank içi temizlik ve kaynak kontrolü',
            'durum' => 'taslak',
        ]);

        Livewire::withQueryParams(['izin' => $izin->id])
            ->test(KurtarmaPlaniSayfasi::class)
            ->assertSet('firmaId', $this->firma->id)
            ->assertSet('isIzinFormuId', $izin->id)
            ->assertSet('senaryoKodu', 'kapali_alan')
            ->assertSet('hedefMudahaleDakika', 10)
            ->assertSet('calismaAlani', 'Silo-3 Menhol İçi')
            ->call('kaydet');

        $plan = KurtarmaPlani::where('is_izin_formu_id', $izin->id)->sole();
        $this->assertSame('kapali_alan', $plan->senaryo_kodu);
        $this->assertCount(1, $izin->fresh()->kurtarmaPlanlari);
    }

    public function test_soft_delete_sonrasi_benzersiz_plan_kodu_ve_coklu_firma_izolasyonu(): void
    {
        $servis = app(KurtarmaPlaniServisi::class);
        $p1 = $servis->planOlusturVeyaGuncelle($this->firma, ['senaryo_kodu' => 'elektrik_carpmasi', 'calisma_alani' => 'Trafo'], [], []);
        $p1->delete();

        $p2 = $servis->planOlusturVeyaGuncelle($this->firma, ['senaryo_kodu' => 'kazi_gocugu', 'calisma_alani' => 'Kanal-1'], [], []);
        $this->assertNotSame($p1->plan_kodu, $p2->plan_kodu);
        $this->assertStringEndsWith('-0002', $p2->plan_kodu);

        // Başka uzmanın firması seçilemez
        $baskaUzman = User::factory()->create();
        $baskaFirma = Firma::factory()->for($baskaUzman)->create();
        $this->actingAs($baskaUzman);
        $firmalar = Livewire::test(KurtarmaPlaniSayfasi::class)->instance()->firmalar();
        $this->assertArrayHasKey($baskaFirma->id, $firmalar);
        $this->assertArrayNotHasKey($this->firma->id, $firmalar);
    }

    public function test_pdf_word_ve_uc_sekmeli_excel_ciktilari_uretilir(): void
    {
        $servis = app(KurtarmaPlaniServisi::class);
        $plan = $servis->planOlusturVeyaGuncelle(
            firma: $this->firma,
            planVerisi: [
                'senaryo_kodu' => 'yuksekte_askida_kalma',
                'baslik' => 'Çatı Bakım Kurtarma Planı',
                'calisma_alani' => 'A Blok Çatı +14m',
                'tatbikat_tarihi' => '2026-11-15',
                'tatbikat_notlari' => 'İndirme 7 dk sürdü.',
            ],
            ekipSatirlari: [
                ['rol_kodu' => 'kurtarma_lideri', 'rol_adi' => 'Kurtarma Lideri', 'ad_soyad' => 'Ahmet Yılmaz', 'telefon' => '05551112233'],
            ],
            ekipmanSatirlari: $servis->senaryoIcinVarsayilanEkipmanlar('yuksekte_askida_kalma'),
        );

        // PDF
        ob_start();
        KurtarmaPlaniUretici::pdf($plan)->sendContent();
        $pdf = ob_get_clean();
        $this->assertStringStartsWith('%PDF', $pdf);

        // Word (.docx)
        ob_start();
        KurtarmaPlaniUretici::word($plan)->sendContent();
        $docx = ob_get_clean();
        $this->assertStringStartsWith('PK', $docx);
        $this->assertGreaterThan(3000, strlen($docx));

        // 3 Sekmeli Excel (.xlsx)
        $tmp = tempnam(sys_get_temp_dir(), 'kp').'.xlsx';
        ob_start();
        KurtarmaPlaniUretici::excel($plan)->sendContent();
        file_put_contents($tmp, ob_get_clean());
        $kitap = IOFactory::load($tmp);
        @unlink($tmp);

        $this->assertSame(['Kurtarma Planı', 'Ekip ve Roller', 'Ekipman Kontrolü'], $kitap->getSheetNames());
        $this->assertSame($plan->plan_kodu, $kitap->getSheet(0)->getCell('B2')->getValue());
        $this->assertSame('Ahmet Yılmaz', $kitap->getSheet(1)->getCell('C2')->getValue());
    }

    public function test_eksik_ekipman_veya_lidersiz_plan_onayi_bloklanir_tamamlaninca_onaylanir(): void
    {
        // 1) Zorunlu ekipman eksik iken planiOnayla bloklanır, ancak Taslak/eksik_ekipman olarak kaydedilir
        $sayfa = Livewire::test(KurtarmaPlaniSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('calismaAlani', 'B Blok Çatı')
            ->call('planiOnayla')
            ->assertHasErrors('hazirlik_durumu');

        $plan = KurtarmaPlani::where('firma_id', $this->firma->id)->sole();
        $this->assertSame('eksik_ekipman', $plan->hazirlik_durumu);
        $this->assertSame(0, $plan->hazirlikSkoru());

        // 2) Tüm ekipmanlar Var işaretlense bile Kurtarma Ekip Lideri yoksa onay yine bloklanır
        $sayfa->call('tumEkipmanlariVarIsaretle')
            ->call('planiOnayla')
            ->assertHasErrors('hazirlik_durumu');

        $this->assertNotSame('onaylandi', $plan->fresh()->hazirlik_durumu);

        // 3) Kurtarma Ekip Lideri atanıp onaylandığında durum 'onaylandi' olur
        $sayfa->set('ekipSatirlari.0.ad_soyad', 'Serkan Lider')
            ->set('ekipSatirlari.0.telefon', '05321234567')
            ->call('planiOnayla')
            ->assertHasNoErrors('hazirlik_durumu');

        $plan->refresh();
        $this->assertSame('onaylandi', $plan->hazirlik_durumu);
        $this->assertSame(100, $plan->hazirlikSkoru());
        $this->assertTrue($plan->liderAtanmisMi());
    }

    public function test_ornek_veri_doldurma_ve_is_izin_formu_cift_yonlu_baglanti_izolasyonu(): void
    {
        // Örnek veri doldur → tüm zorunlu ekipmanlar hazır + lider atanmış → doğrudan onaylanabilir
        Livewire::test(KurtarmaPlaniSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->call('ornekVeriDoldur')
            ->call('planiOnayla')
            ->assertHasNoErrors('hazirlik_durumu');

        $plan = KurtarmaPlani::where('firma_id', $this->firma->id)->sole();
        $this->assertSame('onaylandi', $plan->hazirlik_durumu);

        // Başka firmanın kurtarma planı İş İzin Formu seçicisinde kesinlikle görünmemeli
        $baskaFirma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Başka Firma A.Ş.']);
        $baskaPlan = app(KurtarmaPlaniServisi::class)->planOlusturVeyaGuncelle(
            $baskaFirma,
            ['senaryo_kodu' => 'kapali_alan', 'calisma_alani' => 'Silo-9'],
            [],
            [],
        );

        $izinSayfa = Livewire::test(IsIzinFormuSayfasi::class)
            ->set('firmaId', $this->firma->id);

        $secenekler = $izinSayfa->instance()->firmaKurtarmaPlanlari();
        $this->assertArrayHasKey($plan->id, $secenekler);
        $this->assertArrayNotHasKey($baskaPlan->id, $secenekler);

        // İş izni kaydederken aynı firmanın kurtarma planını bağla
        $izinSayfa
            ->set('calismaAlani', 'A Blok Çatı')
            ->set('izinTurleri', ['yuksekte'])
            ->set('bagliKurtarmaPlaniId', $plan->id)
            ->callAction('kaydet');

        $izin = IsIzinFormu::where('firma_id', $this->firma->id)->sole();
        $this->assertSame($izin->id, $plan->fresh()->is_izin_formu_id);
    }

    public function test_kurulum_kurtarma_plani_komutu_idempotent_calisir(): void
    {
        $this->artisan('kurulum:kurtarma-plani')
            ->expectsOutputToContain('KURULUM_TAMAM')
            ->assertSuccessful();
    }
}
