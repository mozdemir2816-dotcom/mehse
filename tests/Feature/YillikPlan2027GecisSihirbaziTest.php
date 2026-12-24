<?php

namespace Tests\Feature;

use App\Filament\Pages\YillikPlan\YillikCalismaPlani;
use App\Models\Firma;
use App\Models\TatbikatTutanagi;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\YillikPlanGecisServisi;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class YillikPlan2027GecisSihirbaziTest extends TestCase
{
    use RefreshDatabase;

    public function test_durum_tablosu_hazir_ve_eksik_firmalari_dogru_ayirir(): void
    {
        $uzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $uzman->sayfaYetkileri()->create(['sayfa_anahtari' => 'yillik-planlar']);

        $firmaHazir = Firma::factory()->for($uzman)->create(['unvan' => 'A Hazır Sanayi A.Ş.', 'aktif' => true]);
        $firma2026Var = Firma::factory()->for($uzman)->create(['unvan' => 'B Devir Bekleyen Ltd.', 'aktif' => true]);
        $firmaYeni = Firma::factory()->for($uzman)->create(['unvan' => 'C Yeni Kurulan A.Ş.', 'aktif' => true]);

        // A firması 2027 için tamamen hazır (YÇP + YEP + Tatbikat)
        YillikPlan::firmaYilIcin($firmaHazir, 2027);
        TatbikatTutanagi::create([
            'firma_id' => $firmaHazir->id,
            'tatbikat_tarihi' => '2027-05-10',
            'durum' => 'planlandi',
        ]);

        // B firması yalnız 2026 kayıtlarına sahip (2027 eksik)
        YillikPlan::firmaYilIcin($firma2026Var, 2026);
        TatbikatTutanagi::create([
            'firma_id' => $firma2026Var->id,
            'tatbikat_tarihi' => '2026-04-15',
            'durum' => 'yapildi',
        ]);

        $firmalar = collect([$firmaHazir, $firma2026Var, $firmaYeni]);
        $durum = YillikPlanGecisServisi::durumTablosu($firmalar, 2027);

        $this->assertSame(2026, $durum['kaynak_yil']);
        $this->assertSame(2027, $durum['hedef_yil']);
        $this->assertSame(3, $durum['toplam_firma']);
        $this->assertSame(1, $durum['hazir_sayisi']);
        $this->assertSame(2, $durum['eksik_sayisi']);

        $byId = collect($durum['satirlar'])->keyBy('firma_id');
        $this->assertSame('hazir', $byId[$firmaHazir->id]['durum']);
        $this->assertTrue($byId[$firmaHazir->id]['tam_hazir']);

        $this->assertSame('eksik', $byId[$firma2026Var->id]['durum']);
        $this->assertStringContainsString("2026'dan devir bekliyor", $byId[$firma2026Var->id]['durum_etiketi']);

        $this->assertSame('eksik', $byId[$firmaYeni->id]['durum']);
        $this->assertStringContainsString('Şablondan oluşturulabilir', $byId[$firmaYeni->id]['durum_etiketi']);
    }

    public function test_toplu_2027_gecis_sihirbazi_kilitleri_temizler_mevcut_2027_planini_ezmez_ve_idempotenttir(): void
    {
        $uzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $uzman->sayfaYetkileri()->create(['sayfa_anahtari' => 'yillik-planlar']);
        $digerUzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);

        // 1) Mevcut 2027 planı olan firma (ASLA ezilmemeli!)
        $firmaHazir = Firma::factory()->for($uzman)->create(['unvan' => 'Alpha Hazır A.Ş.', 'aktif' => true]);
        $mevcut2027 = YillikPlan::create([
            'firma_id' => $firmaHazir->id,
            'yil' => 2027,
            'faaliyetler' => [[
                'ana_konu' => 'ÖZEL',
                'faaliyet' => 'ÖZEL 2027 MEVCUT FAALİYET',
                'aylar' => array_fill(0, 12, 'planlandi'),
            ]],
            'egitimler' => [[
                'kategori' => 'genel',
                'konu' => 'ÖZEL 2027 MEVCUT EĞİTİM',
                'hafta' => 2,
                'aylar' => array_fill(0, 12, 'planlandi'),
            ]],
            'degerlendirmeler' => [],
        ]);
        TatbikatTutanagi::create([
            'firma_id' => $firmaHazir->id,
            'senaryo_anahtari' => 'kimyasal_dokulme',
            'tatbikat_tarihi' => '2027-09-10',
            'durum' => 'planlandi',
        ]);

        // 2) 2026'da elle kilitli (elle_aylar + g_kaldirildi) ve G işaretli satırları olan firma
        $firmaDevir = Firma::factory()->for($uzman)->create(['unvan' => 'Beta Devir Ltd.', 'aktif' => true, 'tehlike_sinifi' => 'tehlikeli']);
        $plan2026 = YillikPlan::firmaYilIcin($firmaDevir, 2026);
        $faaliyetler2026 = $plan2026->faaliyetler;
        $faaliyetler2026[0]['aylar'][1] = 'tamamlandi';
        YillikPlan::elleDurumYaz($faaliyetler2026[0], 1, 'planlandi'); // elle_aylar[1]=true, g_kaldirildi[1]=true
        $faaliyetler2026[0]['aylar'][5] = 'tamamlandi'; // G -> 2027'de taze P olmalı

        $egitimler2026 = $plan2026->egitimler;
        $egitimler2026[0]['aylar'][2] = 'tamamlandi';
        YillikPlan::elleDurumYaz($egitimler2026[0], 2, 'planlandi'); // elle_aylar[2]=true, g_kaldirildi[2]=true
        $plan2026->update(['faaliyetler' => $faaliyetler2026, 'egitimler' => $egitimler2026]);

        TatbikatTutanagi::create([
            'firma_id' => $firmaDevir->id,
            'senaryo_anahtari' => 'deprem',
            'tatbikat_tarihi' => '2026-04-12',
            'tatbikat_yeri' => 'Ana Fabrika',
            'toplanma_alani' => 'Kuzey Otopark',
            'durum' => 'yapildi',
        ]);

        // 3) Pasif firma ve başka kiracının firması — kesinlikle işlenmemeli!
        $firmaPasif = Firma::factory()->for($uzman)->create(['unvan' => 'Pasif Firma', 'aktif' => false]);
        $firmaBaskaKiraci = Firma::factory()->for($digerUzman)->create(['unvan' => 'Başka Kiracı A.Ş.', 'aktif' => true]);

        $this->actingAs($uzman, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Livewire üzerinden 2027 Toplu Geçiş Sihirbazı aksiyonunu çalıştır
        Livewire::test(YillikCalismaPlani::class)
            ->set('firmaId', $firmaDevir->id)
            ->set('yil', 2026)
            ->assertActionVisible('topluYilGecisiSihirbazi')
            ->callAction('topluYilGecisiSihirbazi', data: [
                'hedef_yil' => 2027,
                'kapsam' => 'eksikler',
                'bolumler' => ['calisma', 'egitim', 'tatbikat'],
            ])
            ->assertHasNoActionErrors()
            ->assertNotified();

        // A) Mevcut 2027 planı (Alpha Hazır) KESİNLİKLE ezilmemiş olmalı
        $mevcut2027->refresh();
        $this->assertSame('ÖZEL 2027 MEVCUT FAALİYET', $mevcut2027->faaliyetler[0]['faaliyet']);
        $this->assertSame('ÖZEL 2027 MEVCUT EĞİTİM', $mevcut2027->egitimler[0]['konu']);
        $this->assertSame(1, TatbikatTutanagi::where('firma_id', $firmaHazir->id)->whereYear('tatbikat_tarihi', 2027)->count());
        $this->assertSame('2027-09-10', TatbikatTutanagi::where('firma_id', $firmaHazir->id)->whereYear('tatbikat_tarihi', 2027)->first()->tatbikat_tarihi->toDateString());

        // B) Beta Devir 2027 planı 2026'dan devredilmiş, kilitler (elle_aylar / g_kaldirildi) TEMİZLENMİŞ ve G -> P dönmüş olmalı
        $beta2027 = YillikPlan::where('firma_id', $firmaDevir->id)->where('yil', 2027)->firstOrFail();
        $this->assertArrayNotHasKey('elle_aylar', $beta2027->faaliyetler[0]);
        $this->assertArrayNotHasKey('g_kaldirildi', $beta2027->faaliyetler[0]);
        $this->assertSame('planlandi', $beta2027->faaliyetler[0]['aylar'][1]);
        $this->assertSame('planlandi', $beta2027->faaliyetler[0]['aylar'][5]);

        $this->assertArrayNotHasKey('elle_aylar', $beta2027->egitimler[0]);
        $this->assertArrayNotHasKey('g_kaldirildi', $beta2027->egitimler[0]);
        $this->assertSame('planlandi', $beta2027->egitimler[0]['aylar'][2]);

        $betaTatbikat2027 = TatbikatTutanagi::where('firma_id', $firmaDevir->id)->whereYear('tatbikat_tarihi', 2027)->firstOrFail();
        $this->assertSame('planlandi', $betaTatbikat2027->durum);
        $this->assertSame('deprem', $betaTatbikat2027->senaryo_anahtari);
        $this->assertSame('2027-04-12', $betaTatbikat2027->tatbikat_tarihi->toDateString());
        $this->assertSame('Kuzey Otopark', $betaTatbikat2027->toplanma_alani);

        // C) Pasif firma ve başka kiracının firması için 2027 kaydı oluşmamalı (izolasyon)
        $this->assertNull(YillikPlan::where('firma_id', $firmaPasif->id)->where('yil', 2027)->first());
        $this->assertNull(YillikPlan::where('firma_id', $firmaBaskaKiraci->id)->where('yil', 2027)->first());

        // D) İkinci kez çalıştırıldığında (idempotent) hiçbir kayıt ezilmemeli veya çoğalmamalı
        $ikinciOzet = YillikPlanGecisServisi::topluDevret(collect([$firmaHazir, $firmaDevir]), 2027);
        $this->assertSame(0, $ikinciOzet['devredilen_firma']);
        $this->assertSame(2, $ikinciOzet['korunan_firma']);
        $this->assertSame(6, $ikinciOzet['korunan_bolum']);
        $this->assertSame(1, TatbikatTutanagi::where('firma_id', $firmaDevir->id)->whereYear('tatbikat_tarihi', 2027)->count());
    }

    public function test_secmeli_devir_yalniz_secilen_firmayi_islar_ve_hekim_sihirbazi_goremez(): void
    {
        $uzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $uzman->sayfaYetkileri()->create(['sayfa_anahtari' => 'yillik-planlar']);
        $hekim = User::factory()->create(['rol' => 'isyeri_hekimi', 'aktif' => true]);

        $firma1 = Firma::factory()->for($uzman)->create(['unvan' => 'Seçilen Firma A.Ş.', 'aktif' => true]);
        $firma2 = Firma::factory()->for($uzman)->create(['unvan' => 'Bekleyen Firma Ltd.', 'aktif' => true]);

        $this->actingAs($uzman, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(YillikCalismaPlani::class)
            ->set('firmaId', $firma1->id)
            ->set('yil', 2026)
            ->callAction('topluYilGecisiSihirbazi', data: [
                'hedef_yil' => 2027,
                'kapsam' => 'secili',
                'secili_firmalar' => [$firma1->id],
                'bolumler' => ['calisma', 'egitim'],
            ])
            ->assertHasNoActionErrors();

        $this->assertNotNull(YillikPlan::where('firma_id', $firma1->id)->where('yil', 2027)->first());
        $this->assertNull(YillikPlan::where('firma_id', $firma2->id)->where('yil', 2027)->first());

        // İşyeri hekimi (salt-okunur) toplu geçiş sihirbazını göremez
        $this->actingAs($hekim, 'web');
        Livewire::test(YillikCalismaPlani::class)
            ->assertActionHidden('topluYilGecisiSihirbazi');
    }

    public function test_gunluk_log_rotasyonu_varsayilani_daily_ve_14_gun_ayarli(): void
    {
        $loggingConfig = require base_path('config/logging.php');

        $this->assertSame('daily', $loggingConfig['channels']['daily']['driver']);
        $this->assertSame(14, (int) $loggingConfig['channels']['daily']['days']);

        $envExample = file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString('LOG_CHANNEL=daily', (string) $envExample);
        $this->assertStringContainsString('LOG_DAILY_DAYS=14', (string) $envExample);
    }
}
