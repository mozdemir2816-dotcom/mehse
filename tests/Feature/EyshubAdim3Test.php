<?php

namespace Tests\Feature;

use App\Filament\Pages\TaseronYonetimi;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsEkipmaniBakimi;
use App\Models\Taseron;
use App\Models\TaseronCalisani;
use App\Models\TaseronSahaGiris;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class EyshubAdim3Test extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $this->actingAs($this->uzman);
    }

    public function test_taseron_calisani_belge_kapisi_eksik_ve_uygun_durumu_dogru_belirler(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'cok_tehlikeli', 'aktif' => true]);
        $taseron = Taseron::create([
            'firma_id' => $firma->id,
            'unvan' => 'Atlas Montaj Ltd.',
            'sozlesme_bitis' => now()->addMonths(6)->toDateString(),
            'aktif' => true,
        ]);

        $uygun = TaseronCalisani::create([
            'taseron_id' => $taseron->id,
            'ad_soyad' => 'Ahmet Uygun',
            'gorev' => 'Montaj Ustası',
            'egitim_bitis_tarihi' => now()->addMonths(5)->toDateString(),
            'muayene_bitis_tarihi' => now()->addMonths(5)->toDateString(),
            'myk_belge_bitis_tarihi' => now()->addYear()->toDateString(),
        ]);

        $eksik = TaseronCalisani::create([
            'taseron_id' => $taseron->id,
            'ad_soyad' => 'Mehmet Eksik',
            'gorev' => 'Kaynakçı',
            'egitim_bitis_tarihi' => now()->subDays(10)->toDateString(),
            'muayene_bitis_tarihi' => null,
            'myk_belge_bitis_tarihi' => now()->subDays(2)->toDateString(),
        ]);

        $dUygun = $uygun->sahaGirisDurumu();
        $this->assertTrue($dUygun['giris_yapabilir']);
        $this->assertSame('Giriş Yapabilir', $dUygun['etiket']);
        $this->assertSame([], $dUygun['eksikler']);

        $dEksik = $eksik->sahaGirisDurumu();
        $this->assertFalse($dEksik['giris_yapabilir']);
        $this->assertSame('Belgesi Eksik / Giriş Engelli', $dEksik['etiket']);
        $this->assertCount(3, $dEksik['eksikler']);
    }

    public function test_taseron_saha_giris_kapisi_onaysiz_eksik_girisi_engeller_ve_cikis_calisir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli', 'aktif' => true]);
        $taseron = Taseron::create([
            'firma_id' => $firma->id,
            'unvan' => 'Kaya Elektrik Taahhüt',
            'sozlesme_bitis' => now()->addMonths(6)->toDateString(),
            'aktif' => true,
        ]);

        $uygun = TaseronCalisani::create([
            'taseron_id' => $taseron->id,
            'ad_soyad' => 'Caner Tam',
            'gorev' => 'Elektrikçi',
            'isg_egitim_tarihi' => now()->subMonths(2)->toDateString(),
            'saglik_raporu_tarihi' => now()->subMonths(2)->toDateString(),
        ]);

        $eksik = TaseronCalisani::create([
            'taseron_id' => $taseron->id,
            'ad_soyad' => 'Murat Eksik',
            'gorev' => 'Yardımcı',
            'isg_egitim_tarihi' => null,
            'saglik_raporu_tarihi' => null,
        ]);

        // Model seviyesinde onay kutusu olmadan eksik çalışan girişi engellenir
        $engellendi = false;
        try {
            TaseronSahaGiris::create([
                'taseron_calisani_id' => $eksik->id,
                'eksik_onayi_verildi' => false,
            ]);
        } catch (ValidationException) {
            $engellendi = true;
        }
        $this->assertTrue($engellendi);
        $this->assertSame(0, TaseronSahaGiris::count());

        // Livewire sayfasında onay kutusu olmadan engellenir
        $lw = Livewire::test(TaseronYonetimi::class)
            ->set('firmaId', $firma->id)
            ->set('girisCalisanId', $eksik->id)
            ->assertSee('Belge Kapısı Uyarısı')
            ->call('sahaGirisiAc')
            ->assertHasErrors(['giris']);

        $this->assertSame(0, TaseronSahaGiris::count());

        // Onay kutusu işaretlenince istisnai giriş kaydedilir
        $lw->set('girisEksikOnayi', true)
            ->set('girisEksikNotu', 'Refakatçi eşliğinde keşif')
            ->call('sahaGirisiAc')
            ->assertHasNoErrors();

        $eksikKayit = TaseronSahaGiris::where('taseron_calisani_id', $eksik->id)->firstOrFail();
        $this->assertSame('belgesi_eksik', $eksikKayit->belge_durumu);
        $this->assertTrue($eksikKayit->eksik_onayi_verildi);

        // Uygun çalışan doğrudan giriş yapar ve "Şu An Sahada Kim Var?" listesinde görünür
        $lw->set('girisCalisanId', $uygun->id)
            ->call('sahaGirisiAc')
            ->assertHasNoErrors()
            ->assertSee('Caner Tam')
            ->assertSee('Kaya Elektrik Taahhüt');

        $uygunKayit = TaseronSahaGiris::where('taseron_calisani_id', $uygun->id)->firstOrFail();
        $this->assertSame('uygun', $uygunKayit->belge_durumu);
        $this->assertTrue($uygunKayit->icerideMi());

        // Tek tıkla Çıkış Yap
        $lw->call('sahaCikisiYap', $uygunKayit->id);
        $this->assertFalse($uygunKayit->fresh()->icerideMi());
        $this->assertNotNull($uygunKayit->fresh()->cikis_zamani);
    }

    public function test_ekipman_qr_karti_uyeliksiz_acilir_ve_kisisel_veri_sizdirmaz(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Demir Çelik Fabrika A.Ş.', 'aktif' => true]);
        $ekipman = IsEkipmani::create([
            'firma_id' => $firma->id,
            'ekipman_adi' => '10 Ton Köprülü Gezer Vinç',
            'kategori' => 'kaldirma_iletme',
            'seri_no' => 'VNC-2026-042',
            'konum' => 'A Blok Montaj Holü',
            'son_muayene_tarihi' => now()->subMonths(2)->toDateString(),
            'sonraki_vize_tarihi' => now()->addMonths(10)->toDateString(),
            'sonuc' => 'uygun',
            'bakim_sorumlusu' => 'GIZLI_SORUMLU_AD_SOYAD',
            'bakim_sorumlusu_eposta' => 'gizli.eposta@ornek.test',
            'aktif' => true,
        ]);

        IsEkipmaniBakimi::create([
            'is_ekipmani_id' => $ekipman->id,
            'tur' => 'bakim',
            'durum' => 'kapali',
            'baslik' => 'Halat yağlama bakımı',
            'kapanis_notu' => 'Çelik halat ve fren balatası kontrol edildi.',
            'bildiren' => 'GIZLI_BILDIREN_KISI',
            'sorumlu' => 'GIZLI_TEKNISYEN_TEL_05559998877',
            'acilis_zamani' => now()->subDays(10),
            'kapanis_zamani' => now()->subDays(9),
        ]);

        // Oturum kapalı (misafir telefon taraması)
        auth()->logout();

        $this->get('/ekipman-qr/'.$ekipman->qrAnahtari())
            ->assertOk()
            ->assertSee('10 Ton Köprülü Gezer Vinç')
            ->assertSee('VNC-2026-042')
            ->assertSee('Demir Çelik Fabrika A.Ş.')
            ->assertSee('A Blok Montaj Holü')
            ->assertSee('Uygun')
            ->assertSee('Çelik halat ve fren balatası kontrol edildi.')
            ->assertDontSee('GIZLI_SORUMLU_AD_SOYAD')
            ->assertDontSee('gizli.eposta@ornek.test')
            ->assertDontSee('GIZLI_BILDIREN_KISI')
            ->assertDontSee('GIZLI_TEKNISYEN_TEL_05559998877');

        // Geçersiz token -> 404
        $this->get('/ekipman-qr/'.str_repeat('X', 32))->assertNotFound();
    }

    public function test_ekipman_a7_qr_etiket_yetkili_kullaniciya_acilir_yetkisize_403(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['aktif' => true]);
        $ekipman = IsEkipmani::create([
            'firma_id' => $firma->id,
            'ekipman_adi' => 'Vidalı Hava Kompresörü',
            'kategori' => 'basincli_kap',
            'seri_no' => 'KMP-99',
            'son_muayene_tarihi' => now()->subMonth()->toDateString(),
            'sonraki_vize_tarihi' => now()->addMonths(11)->toDateString(),
            'sonuc' => 'uygun',
            'aktif' => true,
        ]);

        $this->get(route('mehse.ekipman.qr-etiket', $ekipman->id))
            ->assertOk()
            ->assertSee('Vidalı Hava Kompresörü')
            ->assertSee('KMP-99')
            ->assertSee('data:image/svg+xml;base64,', false);

        // Başka normal uzman -> 403
        $baskaUzman = User::factory()->create(['rol' => 'kullanici', 'aktif' => true]);
        $this->actingAs($baskaUzman)
            ->get(route('mehse.ekipman.qr-etiket', $ekipman->id))
            ->assertForbidden();
    }

    public function test_uyeliksiz_isg_sure_ve_tarih_hesaplayici_acilir_ve_sitemapte_yer_alir(): void
    {
        auth()->logout();

        $this->get('/isg-sure-hesaplayici')
            ->assertOk()
            ->assertSee('isgSureTarihHesaplayici', false)
            ->assertSee('Temel İSG Eğitimi')
            ->assertSee('Periyodik Sağlık Muayenesi')
            ->assertSee('Risk Değerlendirmesi')
            ->assertSee('Acil Durum Eylem Planı (ADEP)')
            ->assertSee('Yangın Tatbikatı');

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('https://mehse.com/isg-sure-hesaplayici', false);
    }

    public function test_kurulum_taseron_saha_girisi_komutu_idempotent_calisir(): void
    {
        $this->artisan('kurulum:taseron-saha-girisi')
            ->expectsOutputToContain('KURULUM_TAMAM')
            ->assertSuccessful();
    }
}
