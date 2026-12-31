<?php

namespace Tests\Feature;

use App\Filament\Pages\IsIzinFormu as IzinSayfasi;
use App\Filament\Resources\Calisans\Pages\ListCalisans;
use App\Filament\Resources\Calisans\Pages\ViewCalisan;
use App\Models\Calisan;
use App\Models\CezaTebligTutanagi;
use App\Models\EgitimKaydi;
use App\Models\Firma;
use App\Models\IsIzinFormu;
use App\Models\KkdZimmet;
use App\Models\MuayeneFormu;
use App\Models\User;
use App\Support\IsIzinUygunlukKontrol;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class IsIzinUygunlukVeCalisan360Test extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_egitim_ve_muayene_gecerliyken_is_izni_onaylanir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'cok_tehlikeli']);
        $c1 = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Ali Yılmaz']);
        $c2 = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Veli Kaya']);

        foreach ([$c1, $c2] as $c) {
            EgitimKaydi::create([
                'calisan_id' => $c->id,
                'tur' => 'temel_isg',
                'tarih' => now()->subMonths(3)->toDateString(),
            ]);
            MuayeneFormu::create([
                'firma_id' => $firma->id,
                'calisan_id' => $c->id,
                'muayene_tarihi' => now()->subMonths(4)->toDateString(),
                'muayene_turu' => 'Periyodik',
            ]);
        }

        $tumUygunKontroller = array_map(fn () => 'uygun', config('isg.is_izin.operasyon_kontrolleri'));

        $lw = Livewire::test(IzinSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('calismaAlani', 'Çatı Katı')
            ->call('izinTuruToggle', 'yukseklik')
            ->set('kontroller', $tumUygunKontroller)
            ->call('calisanToggle', $c1->id)
            ->call('calisanToggle', $c2->id)
            ->assertSee('Eğitimler geçerli')
            ->assertSee('Muayeneler geçerli')
            ->callAction('kaydet');

        $form = IsIzinFormu::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('taslak', $form->durum);

        $lw->call('onayaGonder', $form->id)
            ->assertHasNoErrors();

        $this->assertSame('onay_bekliyor', $form->fresh()->durum);

        $lw->call('onayla', $form->id, 1)
            ->call('onayla', $form->id, 2)
            ->assertHasNoErrors();

        $this->assertSame('onaylandi', $form->fresh()->durum);
    }

    public function test_egitimi_gecmis_calisan_varsa_is_izni_engellenir_ve_isim_gosterilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'cok_tehlikeli']);
        $gecerli = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Mehmet Demir']);
        $gecmis = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Ali Yılmaz']);

        // Mehmet her şeyi geçerli
        EgitimKaydi::create(['calisan_id' => $gecerli->id, 'tur' => 'temel_isg', 'tarih' => now()->subMonths(2)->toDateString()]);
        MuayeneFormu::create(['firma_id' => $firma->id, 'calisan_id' => $gecerli->id, 'muayene_tarihi' => now()->subMonths(2)->toDateString()]);

        // Ali'nin eğitimi çok tehlikelide (1 yıl) süresi dolmuş, muayenesi geçerli
        $eskiEgitimTarihi = Carbon::today()->subYear()->subDays(10);
        $beklenenBitis = $eskiEgitimTarihi->copy()->addYear()->format('d.m.Y');
        EgitimKaydi::create(['calisan_id' => $gecmis->id, 'tur' => 'temel_isg', 'tarih' => $eskiEgitimTarihi->toDateString()]);
        MuayeneFormu::create(['firma_id' => $firma->id, 'calisan_id' => $gecmis->id, 'muayene_tarihi' => now()->subMonths(2)->toDateString()]);

        $lw = Livewire::test(IzinSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('calismaAlani', 'B Blok İskele')
            ->call('izinTuruToggle', 'yukseklik')
            ->call('calisanToggle', $gecerli->id)
            ->call('calisanToggle', $gecmis->id)
            ->assertSee('Eğitim süresi doldu / eksik')
            ->assertSee('Ali Yılmaz')
            ->callAction('kaydet');

        $form = IsIzinFormu::where('firma_id', $firma->id)->firstOrFail();

        $lw->call('onayaGonder', $form->id)
            ->assertHasErrors(['uygunluk']);

        $this->assertSame('taslak', $form->fresh()->durum);

        // Kontrol çıktısında çalışanın tam adı ve bitiş tarihi yer almalı
        $kontrol = IsIzinUygunlukKontrol::formuKontrolEt($form);
        $this->assertFalse($kontrol['uygun']);
        $this->assertStringContainsString('Ali Yılmaz', $kontrol['engeller'][0]);
        $this->assertStringContainsString($beklenenBitis, $kontrol['engeller'][0]);

        // Model seviyesinde de doğrudan onaylandi yapılamamalı
        $this->expectException(ValidationException::class);
        $form->update(['durum' => 'onaylandi']);
    }

    public function test_saglik_muayenesi_eksik_veya_gecmis_calisan_varsa_is_izni_engellenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $eksikMuayene = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Ayşe Çelik']);
        $gecmisMuayene = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Hasan Arslan']);

        EgitimKaydi::create(['calisan_id' => $eksikMuayene->id, 'tur' => 'temel_isg', 'tarih' => now()->subMonths(6)->toDateString()]);
        EgitimKaydi::create(['calisan_id' => $gecmisMuayene->id, 'tur' => 'temel_isg', 'tarih' => now()->subMonths(6)->toDateString()]);
        // Tehlikeli sınıfta muayene 3 yıl; 3 yıl + 5 gün önce yapılmış => süresi dolmuş
        MuayeneFormu::create([
            'firma_id' => $firma->id,
            'calisan_id' => $gecmisMuayene->id,
            'muayene_tarihi' => Carbon::today()->subYears(3)->subDays(5)->toDateString(),
        ]);

        $form = IsIzinFormu::create([
            'firma_id' => $firma->id,
            'calisma_alani' => 'Depo',
            'izin_turleri' => ['elektrik'],
            'calisanlar' => [
                ['id' => $eksikMuayene->id, 'ad_soyad' => $eksikMuayene->ad_soyad, 'gorev' => $eksikMuayene->gorev],
                ['id' => $gecmisMuayene->id, 'ad_soyad' => $gecmisMuayene->ad_soyad, 'gorev' => $gecmisMuayene->gorev],
            ],
            'durum' => 'onay_bekliyor',
        ]);

        Livewire::test(IzinSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('onayla', $form->id, 1)
            ->assertHasErrors(['uygunluk']);

        $this->assertSame('onay_bekliyor', $form->fresh()->durum);

        $kontrol = IsIzinUygunlukKontrol::formuKontrolEt($form);
        $birlesik = implode(' | ', $kontrol['muayene_engelleri']);
        $this->assertStringContainsString('Ayşe Çelik — Periyodik Sağlık Muayenesi kaydı eksik', $birlesik);
        $this->assertStringContainsString('Hasan Arslan — Periyodik Sağlık Muayenesi süresi doldu', $birlesik);
    }

    public function test_eksik_kayitli_izin_taslak_olarak_kaydedilir_ama_onaylanamaz(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'az_tehlikeli']);
        $calisan = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Kemal Öztürk']);
        // Hiç eğitim ve muayene yok

        $lw = Livewire::test(IzinSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('calismaAlani', 'Ofis Klima Bakımı')
            ->call('izinTuruToggle', 'elektrik')
            ->call('calisanToggle', $calisan->id)
            ->callAction('kaydet');

        $form = IsIzinFormu::where('firma_id', $firma->id)->first();
        $this->assertNotNull($form);
        $this->assertSame('taslak', $form->durum);

        // Onaya gönderilemez
        $lw->call('onayaGonder', $form->id)->assertHasErrors(['uygunluk']);
        $this->assertSame('taslak', $form->fresh()->durum);

        // Direkt onaylandi kaydedilemez
        $this->expectException(ValidationException::class);
        $form->update(['durum' => 'onaylandi']);
    }

    public function test_sicak_is_izninde_yangin_gozcusu_ve_sondurucu_onaylari_zorunludur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $calisan = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Murat Şahin']);
        EgitimKaydi::create(['calisan_id' => $calisan->id, 'tur' => 'temel_isg', 'tarih' => now()->subMonths(1)->toDateString()]);
        MuayeneFormu::create(['firma_id' => $firma->id, 'calisan_id' => $calisan->id, 'muayene_tarihi' => now()->subMonths(1)->toDateString()]);

        $tumUygunKontroller = array_map(fn () => 'uygun', config('isg.is_izin.operasyon_kontrolleri'));

        // Onay kutuları işaretlenmeden taslak kaydedilir, onaya gönderilemez
        $lw = Livewire::test(IzinSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('calismaAlani', 'Kaynak Atölyesi')
            ->call('izinTuruToggle', 'sicak_is')
            ->set('kontroller', $tumUygunKontroller)
            ->set('gazO2', '20.9')
            ->set('gazLel', '0')
            ->call('calisanToggle', $calisan->id)
            ->assertSee('Sıcak İş İzni Zorunlu Onayları')
            ->callAction('kaydet');

        $form = IsIzinFormu::where('firma_id', $firma->id)->firstOrFail();
        $lw->call('onayaGonder', $form->id)->assertHasErrors(['uygunluk']);
        $this->assertSame('taslak', $form->fresh()->durum);

        // İki onay kutusu işaretlenip kaydedilince onaylanır
        $lw->set('sicakIsYanginGozcusu', true)
            ->set('sicakIsYanginSondurucu', true)
            ->callAction('kaydet');

        $form2 = IsIzinFormu::where('firma_id', $firma->id)->latest('id')->firstOrFail();
        $lw->call('onayaGonder', $form2->id)
            ->assertHasNoErrors()
            ->call('onayla', $form2->id, 1)
            ->call('onayla', $form2->id, 2)
            ->assertHasNoErrors();

        $this->assertSame('onaylandi', $form2->fresh()->durum);
    }

    public function test_tehlike_sinifina_gore_egitim_ve_muayene_gecerlilik_sureleri_dogru_hesaplanir(): void
    {
        $bugun = Carbon::create(2026, 12, 31);

        $this->assertSame(1, IsIzinUygunlukKontrol::egitimGecerlilikYili('cok_tehlikeli'));
        $this->assertSame(2, IsIzinUygunlukKontrol::egitimGecerlilikYili('tehlikeli'));
        $this->assertSame(3, IsIzinUygunlukKontrol::egitimGecerlilikYili('az_tehlikeli'));

        $this->assertSame(1, IsIzinUygunlukKontrol::muayeneGecerlilikYili('cok_tehlikeli'));
        $this->assertSame(3, IsIzinUygunlukKontrol::muayeneGecerlilikYili('tehlikeli'));
        $this->assertSame(5, IsIzinUygunlukKontrol::muayeneGecerlilikYili('az_tehlikeli'));

        // Çok tehlikeli: 1 yıl 1 gün önce => dolmuş; Tehlikeli: aynı tarih => geçerli
        $firmaCok = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'cok_tehlikeli']);
        $cCok = Calisan::factory()->for($firmaCok)->create();
        EgitimKaydi::create(['calisan_id' => $cCok->id, 'tur' => 'temel_isg', 'tarih' => $bugun->copy()->subYear()->subDay()->toDateString()]);
        MuayeneFormu::create(['firma_id' => $firmaCok->id, 'calisan_id' => $cCok->id, 'muayene_tarihi' => $bugun->copy()->subYear()->addDays(15)->toDateString()]);

        $dCok = IsIzinUygunlukKontrol::calisanDurumu($cCok->fresh(), 'cok_tehlikeli', $bugun);
        $this->assertSame('dolmus', $dCok['egitim']['durum']);
        $this->assertSame('yaklasan', $dCok['muayene']['durum']); // 15 gün kaldı <= 30 gün

        // Az tehlikeli: 2.5 yıl önceki eğitim (3 yıl geçerli) ve 4.5 yıl önceki muayene (5 yıl geçerli) => ikisi de geçerli
        $firmaAz = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'az_tehlikeli']);
        $cAz = Calisan::factory()->for($firmaAz)->create();
        EgitimKaydi::create(['calisan_id' => $cAz->id, 'tur' => 'temel_isg', 'tarih' => $bugun->copy()->subMonths(30)->toDateString()]);
        MuayeneFormu::create(['firma_id' => $firmaAz->id, 'calisan_id' => $cAz->id, 'muayene_tarihi' => $bugun->copy()->subMonths(54)->toDateString()]);

        $dAz = IsIzinUygunlukKontrol::calisanDurumu($cAz->fresh(), 'az_tehlikeli', $bugun);
        $this->assertTrue($dAz['uygun']);
        $this->assertSame('gecerli', $dAz['egitim']['durum']);
        $this->assertSame('gecerli', $dAz['muayene']['durum']);
    }

    public function test_calisan_360_ozluk_karti_tum_bilgileri_tek_ekranda_gosterir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $calisan = Calisan::factory()->for($firma)->create([
            'ad_soyad' => 'Zeynep Yıldız',
            'tc' => '12345678901',
            'gorev' => 'Kaynak Ustası',
        ]);

        EgitimKaydi::create([
            'calisan_id' => $calisan->id,
            'tur' => 'temel_isg',
            'tarih' => now()->subMonths(3)->toDateString(),
        ]);

        MuayeneFormu::create([
            'firma_id' => $firma->id,
            'calisan_id' => $calisan->id,
            'muayene_tarihi' => now()->subMonths(4)->toDateString(),
            'muayene_turu' => 'Periyodik Muayene',
            'ozgecmis' => 'GIZLI_KLINIK_DETAY_ASLA_GORUNMEMELI',
        ]);

        KkdZimmet::create([
            'firma_id' => $firma->id,
            'calisan_id' => $calisan->id,
            'kategori' => 'bas',
            'tur' => 'EN 397 Baret',
            'durum' => 'teslim_edildi',
            'teslim_tarihi' => now()->subYear()->toDateString(),
            'yenileme_tarihi' => now()->subDays(5)->toDateString(),
        ]);

        CezaTebligTutanagi::create([
            'firma_id' => $firma->id,
            'tutanak_no' => 'CT-2026-009',
            'tutanak_tarihi' => now()->subDays(10)->toDateString(),
            'olay_tarihi' => now()->subDays(10)->toDateString(),
            'calisan_ad_soyad' => 'Zeynep Yıldız',
            'calisan_tc' => '12345678901',
            'yaptirim' => 'yazili_uyari',
        ]);

        Livewire::test(ViewCalisan::class, ['record' => $calisan->getRouteKey()])
            ->assertOk()
            ->assertSee('Zeynep Yıldız')
            ->assertSee('İş İznine (PTW) Uygun')
            ->assertSee('Temel İSG Eğitimi')
            ->assertSee('Periyodik Muayene')
            ->assertSee('EN 397 Baret')
            ->assertSee('CT-2026-009')
            ->assertDontSee('GIZLI_KLINIK_DETAY_ASLA_GORUNMEMELI');
    }

    public function test_kimin_neyi_eksik_hizli_filtreleri_dogru_calisanlari_listeler(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'cok_tehlikeli']);

        // Tam uyumlu çalışan
        $tam = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Tam Uyumlu', 'aktif' => true]);
        EgitimKaydi::create(['calisan_id' => $tam->id, 'tur' => 'temel_isg', 'tarih' => now()->subMonths(2)->toDateString()]);
        MuayeneFormu::create(['firma_id' => $firma->id, 'calisan_id' => $tam->id, 'muayene_tarihi' => now()->subMonths(2)->toDateString()]);
        KkdZimmet::create([
            'firma_id' => $firma->id,
            'calisan_id' => $tam->id,
            'tur' => 'Çelik Burunlu Ayakkabı',
            'durum' => 'teslim_edildi',
            'teslim_tarihi' => now()->subMonth()->toDateString(),
            'yenileme_tarihi' => now()->addMonths(6)->toDateString(),
        ]);

        // Eğitimi süresi geçmiş çalışan (muayene tam)
        $egitimGecmis = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Eğitim Geçmiş', 'aktif' => true]);
        EgitimKaydi::create(['calisan_id' => $egitimGecmis->id, 'tur' => 'temel_isg', 'tarih' => now()->subYears(2)->toDateString()]);
        MuayeneFormu::create(['firma_id' => $firma->id, 'calisan_id' => $egitimGecmis->id, 'muayene_tarihi' => now()->subMonths(2)->toDateString()]);

        // Muayenesi eksik + KKD yenilemesi gelen çalışan (eğitim tam)
        $muayeneVeKkd = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Muayene KKD Eksik', 'aktif' => true]);
        EgitimKaydi::create(['calisan_id' => $muayeneVeKkd->id, 'tur' => 'temel_isg', 'tarih' => now()->subMonths(2)->toDateString()]);
        KkdZimmet::create([
            'firma_id' => $firma->id,
            'calisan_id' => $muayeneVeKkd->id,
            'tur' => 'Emniyet Kemeri',
            'durum' => 'teslim_edildi',
            'teslim_tarihi' => now()->subYear()->toDateString(),
            'yenileme_tarihi' => now()->addDays(10)->toDateString(),
        ]);

        // SelectFilter: Eğitimi Eksik / Süresi Geçmiş
        Livewire::test(ListCalisans::class)
            ->filterTable('kimin_neyi_eksik', 'egitim_eksik_gecmis')
            ->assertCanSeeTableRecords([$egitimGecmis])
            ->assertCanNotSeeTableRecords([$tam, $muayeneVeKkd]);

        // SelectFilter: Muayenesi Eksik / Süresi Geçmiş
        Livewire::test(ListCalisans::class)
            ->filterTable('kimin_neyi_eksik', 'muayene_eksik_gecmis')
            ->assertCanSeeTableRecords([$muayeneVeKkd])
            ->assertCanNotSeeTableRecords([$tam, $egitimGecmis]);

        // SelectFilter: KKD Yenilemesi Gelenler
        Livewire::test(ListCalisans::class)
            ->filterTable('kimin_neyi_eksik', 'kkd_yenileme_gelen')
            ->assertCanSeeTableRecords([$muayeneVeKkd])
            ->assertCanNotSeeTableRecords([$tam, $egitimGecmis]);

        // Hızlı Sekme (Tab): kkd_yenileme
        Livewire::test(ListCalisans::class)
            ->set('activeTab', 'kkd_yenileme')
            ->assertCanSeeTableRecords([$muayeneVeKkd])
            ->assertCanNotSeeTableRecords([$tam, $egitimGecmis]);
    }
}
