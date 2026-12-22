<?php

namespace Tests\Feature;

use App\Filament\Pages\AcilDurumEkipleri;
use App\Filament\Pages\AcilDurumKrokisi;
use App\Filament\Pages\AcilDurumPlani;
use App\Filament\Pages\TatbikatTutanagi;
use App\Models\AcilDurumPlani as AcilDurumPlaniModel;
use App\Models\AcilEkip;
use App\Models\AcilEkipUyesi;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\Teblig;
use App\Models\User;
use App\Models\YanginGuvenligiDegerlendirmesi;
use App\Models\YillikPlan;
use App\Support\AcilDurumBelgeVerisi;
use App\Support\AcilDurumHazirlik;
use App\Support\AcilEkipDurumu;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class Faz2AcilDurumVeYanginTest extends TestCase
{
    use RefreshDatabase;

    private function sahipVeFirma(): array
    {
        $admin = User::factory()->create(['rol' => 'sahip', 'unvan' => 'a_sinifi', 'aktif' => true]);
        $firma = Firma::factory()->create([
            'user_id' => $admin->id,
            'unvan' => 'Test Acil Durum A.Ş.',
            'tehlike_sinifi' => 'tehlikeli',
            'calisan_sayisi' => 30,
            'aktif' => true,
        ]);

        return [$admin, $firma];
    }

    public function test_acil_durum_krokisi_ham_js_sizintisi_yok(): void
    {
        [$admin, $firma] = $this->sahipVeFirma();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $response = $this->get(AcilDurumKrokisi::getUrl(['firma' => $firma->id]));
        $response->assertOk();

        $html = $response->getContent();
        $this->assertStringContainsString('window.kroki3bKopru', $html);

        // <script> etiketleri temizlendikten sonra ekranda ham JS sızıntısı olmamalı
        $scriptHaric = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html);
        $this->assertStringNotContainsString('{ this.degisti = false', $scriptHaric);
        $this->assertStringNotContainsString('return m.pdf ?', $scriptHaric);
    }

    public function test_yangin_guvenligi_pdf_matematik_ve_karakterler_temiz(): void
    {
        [$admin, $firma] = $this->sahipVeFirma();

        $kayit = YanginGuvenligiDegerlendirmesi::firmaIcin($firma);
        $kayit->update([
            'kullanim_turu' => 'depolama',
            'belirlenen_tehlike_sinifi' => 'orta',
            'sinif_elle' => true,
            'taban_alani_m2' => 2000,
            'kat_sayisi' => 1,
            'ysc_uzman_m2' => 200,
            'rapor_tarihi' => '2026-05-01',
        ]);
        $kayit = $kayit->fresh();

        $html = view('pdf.yangin-guvenligi', [
            'kayit' => $kayit,
            'firma' => $firma,
        ])->render();

        $this->assertStringContainsString('2.000 m² &divide; 30 m²/kişi', $html);
        $this->assertStringContainsString('2.000 m² &divide; 250 m²', $html);
        $this->assertStringContainsString('BYKHY Md. 99/2', $html);
        $this->assertStringContainsString("<b>Uzman önerisi:</b> her 200 m²'ye 1 adet &mdash;", $html);
        $this->assertStringNotContainsString('2.000 m² + 30', $html);
        $this->assertStringNotContainsString('2.000 m² + 250', $html);
        $this->assertStringNotContainsString('$', $html);
    }

    public function test_adep_pdf_temiz_mevzuat_dokuman_no_tiklanabilir_hazirlik_ve_resmi_teblig(): void
    {
        [$admin, $firma] = $this->sahipVeFirma();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $plan = AcilDurumPlaniModel::create([
            'firma_id' => $firma->id,
            'dokuman_no' => 'AD-2026-45',
            'rapor_tarihi' => '2026-05-01',
            'revizyon_no' => '01',
        ]);

        // 1. ADEP PDF HTML temizlik ve tutarlılık kontrolleri
        $veri = AcilDurumBelgeVerisi::hazirla($plan->fresh('firma'));
        $html = view('pdf.acil-durum-plani', [
            'plan' => $plan->fresh('firma'),
            'firma' => $firma,
            'd' => $veri,
        ])->render();

        $this->assertStringContainsString('ADHY md.12/1-f-5', $html);
        $this->assertStringContainsString('md.12/1-f, md.12/3', $html);
        $this->assertStringContainsString('md.12/2, md.14', $html);
        $this->assertStringContainsString('1-5: 1 düşük, 5 yüksek', $html);
        $this->assertStringContainsString('Doküman No: AD-2026-45', $html);
        $this->assertStringNotContainsString('121/-f-5', $html);
        $this->assertStringNotContainsString('$.12/', $html);
        $this->assertStringNotContainsString('MAD-2026-45', $html);

        // 2. Hazırlık kontrolü 15 maddenin tamamında tıklanabilir hedef (hedef_adim veya hedef_url) bulunmalı
        $hazirlik = AcilDurumHazirlik::kontrol($plan->fresh('firma'));
        $this->assertCount(15, $hazirlik['kontroller']);
        foreach ($hazirlik['kontroller'] as $k) {
            $this->assertTrue(
                ($k['hedef_adim'] ?? null) !== null || filled($k['hedef_url'] ?? null),
                "Hazırlık maddesi tıklanabilir hedef içermeli: {$k['baslik']}"
            );
        }

        // 3. ADEP 4. adımından resmi İşveren Tebliğ Kutusu'na gönderim (SHA-256 + IP loglu)
        Livewire::test(AcilDurumPlani::class)
            ->set('firmaId', $firma->id)
            ->set('adim', 4)
            ->assertSee('İşveren Tebliğ Kutusu')
            ->call('tebligGonder')
            ->assertHasNoErrors();

        $teblig = Teblig::query()->where('company_id', $firma->id)->latest('id')->first();
        $this->assertNotNull($teblig);
        $this->assertSame('SENT', $teblig->status);
        $this->assertStringContainsString('AD-2026-45', $teblig->title);
        $this->assertNotEmpty($teblig->content_hash);
        $this->assertSame(64, strlen($teblig->content_hash));

        $this->assertTrue(
            DB::table('teblig_loglari')->where('teblig_id', $teblig->id)->where('event_type', 'SENT')->exists()
        );
    }

    public function test_acil_ekip_pasif_calisan_dusulur_ve_uyari_gosterilir(): void
    {
        [$admin, $firma] = $this->sahipVeFirma();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // >= 10 çalışanlı işyeri (küçük işyeri istisnası devreye girmesin)
        $aktifCalisan = Calisan::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Aktif Personel',
            'aktif' => true,
        ]);
        for ($i = 1; $i <= 10; $i++) {
            Calisan::create([
                'firma_id' => $firma->id,
                'ad_soyad' => "Aktif Çalışan {$i}",
                'aktif' => true,
            ]);
        }
        $pasifCalisan = Calisan::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Ayrılan Personel',
            'aktif' => false,
        ]);

        $ekip = AcilEkip::create([
            'firma_id' => $firma->id,
            'tur' => 'sondurme',
            'ad' => 'Söndürme Ekibi',
            'min_uye' => 2,
        ]);

        AcilEkipUyesi::create([
            'acil_ekip_id' => $ekip->id,
            'calisan_id' => $aktifCalisan->id,
            'ad_soyad' => $aktifCalisan->ad_soyad,
            'uyelik' => 'asil',
            'lider' => true,
        ]);
        AcilEkipUyesi::create([
            'acil_ekip_id' => $ekip->id,
            'calisan_id' => $pasifCalisan->id,
            'ad_soyad' => $pasifCalisan->ad_soyad,
            'uyelik' => 'asil',
            'lider' => false,
        ]);

        $ozet = AcilEkipDurumu::ozet($firma);
        $ekipDurumu = $ozet['durumlar'][$ekip->id];

        // Pasif çalışan asıl sayıdan düşülmeli (2 değil 1 olmalı) ve ekip "eksik" durumuna geçmeli
        $this->assertSame(1, $ekipDurumu['asil']);
        $this->assertSame(1, $ekipDurumu['pasif_sayisi']);
        $this->assertSame('eksik', $ekipDurumu['durum']);
        $this->assertSame(1, $ozet['pasif_sayisi']);
        $this->assertSame(1, $ozet['uye']);

        // planListesi yalnızca aktif üyeleri içermeli
        $planListesi = AcilEkipDurumu::planListesi($firma);
        $this->assertSame(['Aktif Personel'], $planListesi['sondurme'] ?? []);

        // Ekranda pasif uyarı kutusu görünmeli
        Livewire::test(AcilDurumEkipleri::class, ['firma' => $firma->id])
            ->assertSee('Pasif / İşten Ayrılmış Ekip Üyesi Uyarısı')
            ->assertSee('Ayrılan Personel');
    }

    public function test_tatbikat_sure_otomatik_hesaplama_ekip_getirme_ve_adep_yillik_plan_senkron(): void
    {
        [$admin, $firma] = $this->sahipVeFirma();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $aktif = Calisan::create(['firma_id' => $firma->id, 'ad_soyad' => 'Ali Yılmaz', 'aktif' => true]);
        $pasif = Calisan::create(['firma_id' => $firma->id, 'ad_soyad' => 'Eski Çalışan', 'aktif' => false]);

        $ekip = AcilEkip::create(['firma_id' => $firma->id, 'tur' => 'sondurme', 'ad' => 'Söndürme Ekibi']);
        AcilEkipUyesi::create(['acil_ekip_id' => $ekip->id, 'calisan_id' => $aktif->id, 'ad_soyad' => 'Ali Yılmaz', 'uyelik' => 'asil', 'lider' => true]);
        AcilEkipUyesi::create(['acil_ekip_id' => $ekip->id, 'calisan_id' => $pasif->id, 'ad_soyad' => 'Eski Çalışan', 'uyelik' => 'asil', 'lider' => false]);

        // Başlama & bitiş saati otomatik süre + Ekipleri Otomatik Getir + Kaydet -> ADEP & Yıllık Plan senkron
        Livewire::test(TatbikatTutanagi::class)
            ->set('firmaId', $firma->id)
            ->set('tatbikatTarihi', '2026-04-15')
            ->set('durum', 'yapildi')
            ->set('baslamaSaati', '10:00')
            ->set('bitisSaati', '10:12')
            ->assertSet('tahliyeDk', 12)
            ->call('ekipleriOtomatikGetir')
            ->assertSet('ekipler', [
                ['ad_soyad' => 'Ali Yılmaz', 'ekip' => 'Söndürme Ekibi'],
            ])
            ->callAction('kaydet');

        // ADEP otomatik oluşup son_tatbikat güncellenmiş olmalı
        $adep = AcilDurumPlaniModel::query()->where('firma_id', $firma->id)->first();
        $this->assertNotNull($adep);
        $this->assertSame('2026-04-15', $adep->uygulama['son_tatbikat'] ?? null);
        $this->assertNotEmpty($adep->uygulama['tutanak_ref'] ?? null);

        // Yıllık Çalışma Planı 2026 otomatik oluşup Nisan (index 3) ayı tatbikat satırında tamamlandi işaretlenmeli
        $yillikPlan = YillikPlan::query()->where('firma_id', $firma->id)->where('yil', 2026)->first();
        $this->assertNotNull($yillikPlan);
        $tatbikatSatiri = collect($yillikPlan->faaliyetler ?? [])
            ->first(fn ($f) => str_contains(mb_strtolower((string) (($f['ana_konu'] ?? '').' '.($f['faaliyet'] ?? ''))), 'tatbikat'));
        $this->assertNotNull($tatbikatSatiri);
        $this->assertSame('tamamlandi', $tatbikatSatiri['aylar'][3] ?? null);
    }

    public function test_config_isg_adep_gecerlilik_yili_tek_anahtara_indi(): void
    {
        $this->assertNull(config('isg.acil_durum_gecerlilik_yili'));
        $this->assertSame([
            'az_tehlikeli' => 6,
            'tehlikeli' => 4,
            'cok_tehlikeli' => 2,
        ], config('isg.acil_durum.gecerlilik_yili'));
    }

    public function test_isyeri_hekimi_adep_ve_acil_ekiplere_yalniz_salt_okunur_erisir(): void
    {
        [$admin, $firma] = $this->sahipVeFirma();
        $hekim = User::factory()->create([
            'rol' => User::ROL_ISYERI_HEKIMI,
            'unvan' => 'isyeri_hekimi',
            'email' => 'hekim-adep@test.com',
            'aktif' => true,
        ]);
        DB::table('kullanici_firmalar')->insert([
            'user_id' => $hekim->id,
            'firma_id' => $firma->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ekip = AcilEkip::create(['firma_id' => $firma->id, 'tur' => 'sondurme', 'ad' => 'Söndürme Ekibi']);
        $uye = AcilEkipUyesi::create(['acil_ekip_id' => $ekip->id, 'ad_soyad' => 'Test Üye', 'uyelik' => 'asil']);

        $this->actingAs($hekim);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Okuma açık (200 OK) ve salt-okunur uyarısı görünür
        Livewire::test(AcilDurumPlani::class)
            ->set('firmaId', $firma->id)
            ->assertOk()
            ->assertSee('İşyeri Hekimi (Salt-Okunur Erişim)')
            ->assertDontSee('İşveren Tebliğ Kutusu');

        Livewire::test(AcilDurumEkipleri::class)
            ->set('firmaId', $firma->id)
            ->assertOk()
            ->assertSee('Salt Okunur Görünüm (İşyeri Hekimi)')
            ->assertDontSee('Otomatik Dağıt & Lider Ata');

        // ADEP yazma / tebliğ aksiyonları 403 Forbidden
        Livewire::test(AcilDurumPlani::class)
            ->set('firmaId', $firma->id)
            ->call('kaydet')
            ->assertForbidden();

        Livewire::test(AcilDurumPlani::class)
            ->set('firmaId', $firma->id)
            ->call('tebligGonder')
            ->assertForbidden();

        Livewire::test(AcilDurumPlani::class)
            ->set('firmaId', $firma->id)
            ->call('konuToggle', 'deprem')
            ->assertForbidden();

        // Acil Durum Ekipleri yazma aksiyonları 403 Forbidden
        Livewire::test(AcilDurumEkipleri::class)
            ->set('firmaId', $firma->id)
            ->call('temelEkipler')
            ->assertForbidden();

        Livewire::test(AcilDurumEkipleri::class)
            ->set('firmaId', $firma->id)
            ->call('otomatikDagit')
            ->assertForbidden();

        Livewire::test(AcilDurumEkipleri::class)
            ->set('firmaId', $firma->id)
            ->call('ekipSil', $ekip->id)
            ->assertForbidden();

        Livewire::test(AcilDurumEkipleri::class)
            ->set('firmaId', $firma->id)
            ->call('uyeSil', $uye->id)
            ->assertForbidden();

        Livewire::test(AcilDurumEkipleri::class)
            ->set('firmaId', $firma->id)
            ->call('liderYap', $uye->id)
            ->assertForbidden();
    }
}
