<?php

namespace Tests\Feature;

use App\Filament\Pages\YillikPlan\YillikCalismaPlani;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsyeriHesabi;
use App\Models\MuayeneFormu;
use App\Models\SahaBulgusu;
use App\Models\TatbikatTutanagi;
use App\Models\Teblig;
use App\Models\User;
use App\Models\WhatsAppLogu;
use App\Models\YillikPlan;
use App\Support\EgitimKonulari;
use App\Support\YillikPlanGerceklesme;
use App\Support\YillikPlanTopluIndirme;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class YillikPlan2027DevirVeWhatsAppSablonTest extends TestCase
{
    use RefreshDatabase;

    public function test_2026_elle_g_korumasi_ayni_yilda_calisir_ancak_2027_devrinde_temizlenir(): void
    {
        $uzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create(['aktif' => true, 'tehlike_sinifi' => 'tehlikeli']);

        // 1) 2026 planında tatbikat kaydı Mart (ay=2) ayında G işaretler, ardından kullanıcı elle G'yi kaldırır.
        TatbikatTutanagi::create([
            'firma_id' => $firma->id,
            'tatbikat_tarihi' => '2026-03-15',
            'durum' => 'yapildi',
        ]);

        $plan2026 = YillikPlan::firmaYilIcin($firma, 2026);
        YillikPlanGerceklesme::isle($plan2026);
        $plan2026->refresh();

        $faaliyetler = $plan2026->faaliyetler;
        $tatbikatIdx = collect($faaliyetler)->search(fn (array $f) => str_contains(mb_strtolower((string) ($f['faaliyet'] ?? '')), 'tatbikat'));
        $this->assertNotFalse($tatbikatIdx);
        $this->assertSame('tamamlandi', $faaliyetler[$tatbikatIdx]['aylar'][2]);

        // Kullanıcı 2026 Mart'taki G'yi elle kaldırır -> elle_aylar & g_kaldirildi yazılır ve 2026'da geri ezilmez!
        YillikPlan::elleDurumYaz($faaliyetler[$tatbikatIdx], 2, 'planlandi');
        $plan2026->update(['faaliyetler' => $faaliyetler]);

        $this->assertTrue((bool) ($plan2026->fresh()->faaliyetler[$tatbikatIdx]['g_kaldirildi'][2] ?? false));
        $this->assertTrue((bool) ($plan2026->fresh()->faaliyetler[$tatbikatIdx]['elle_aylar'][2] ?? false));

        YillikPlanGerceklesme::isle($plan2026->fresh());
        $this->assertSame('planlandi', $plan2026->fresh()->faaliyetler[$tatbikatIdx]['aylar'][2]);

        // 2) 2027'ye "Önceki Yıldan Kopyala" yapıldığında 2026'nın elle_aylar & g_kaldirildi kilitleri SIFIRLANMALI!
        TatbikatTutanagi::create([
            'firma_id' => $firma->id,
            'tatbikat_tarihi' => '2027-03-20',
            'durum' => 'yapildi',
        ]);

        $this->actingAs($uzman, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(YillikCalismaPlani::class)
            ->set('firmaId', $firma->id)
            ->set('yil', 2027)
            ->callAction('oncekiYildanKopyala');

        $plan2027 = YillikPlan::where('firma_id', $firma->id)->where('yil', 2027)->firstOrFail();
        $satir2027 = $plan2027->faaliyetler[$tatbikatIdx];

        $this->assertArrayNotHasKey('elle_aylar', $satir2027);
        $this->assertArrayNotHasKey('g_kaldirildi', $satir2027);
        // Kilit taşınmadığı için 2027 Mart tatbikatı otomatik G olarak işlenmiş olmalı!
        $this->assertSame('tamamlandi', $satir2027['aylar'][2]);
    }

    public function test_toplu_egitim_plani_2027_devrinde_elle_kilitleri_temizler(): void
    {
        $uzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create(['aktif' => true, 'tehlike_sinifi' => 'tehlikeli']);

        $plan2026 = YillikPlan::firmaYilIcin($firma, 2026);
        $egitimler = $plan2026->egitimler;
        $this->assertNotEmpty($egitimler);

        // 2026'nın ilk satırında Nisan (ay=3) için elle G kaldırılmış gibi kilitle
        $egitimler[0]['aylar'][3] = 'tamamlandi';
        YillikPlan::elleDurumYaz($egitimler[0], 3, 'planlandi');
        $plan2026->update(['egitimler' => $egitimler]);

        $plan2027 = YillikPlanTopluIndirme::egitimPlaniniYilIcinHazirla($firma, 2027, oncekiYildanAktar: true);
        $satir2027 = $plan2027->egitimler[0];

        $this->assertArrayNotHasKey('elle_aylar', $satir2027);
        $this->assertArrayNotHasKey('g_kaldirildi', $satir2027);
        $this->assertSame('planlandi', $satir2027['aylar'][3]);

        // 2027 Nisan'da eğitim kaydı girildiğinde kilit olmadığı için G işlenebilir
        EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'belge_tarihi' => '2027-04-10',
            'konu_secimleri' => [
                'genel_konular' => [[
                    'kod' => $satir2027['kod'] ?? 'G1',
                    'madde' => $satir2027['konu'],
                    'dahil' => true,
                ]],
            ],
        ]);
        EgitimKonulari::kayitlariPlanaIsle($plan2027->fresh());
        $this->assertSame('tamamlandi', $plan2027->fresh()->egitimler[0]['aylar'][3]);
    }

    public function test_whatsapp_hatirlatma_sablonlari_varsayilan_genel_sablona_duser_ve_ozel_tanimla_ayrisabilir(): void
    {
        $yakalanan = [];
        Http::fake([
            'https://graph.facebook.com/v21.0/*' => function (HttpClientRequest $req) use (&$yakalanan) {
                $yakalanan[] = $req->data();

                return Http::response([
                    'messaging_product' => 'whatsapp',
                    'messages' => [['id' => 'wamid.TPL_'.count($yakalanan)]],
                ], 200);
            },
        ]);

        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.token' => 'EAA_TEST_FALLBACK',
            'services.whatsapp.phone_number_id' => '1597704563420406',
            'services.whatsapp.api_version' => 'v21.0',
            'services.whatsapp.template_name' => 'isg_teblig_bildirimi',
            'services.whatsapp.template_lang' => 'tr',
            'services.whatsapp.templates' => [
                'teblig' => null,
                'dof' => null,
                'periyodik' => null,
                'egitim' => null,
                'muayene' => null,
            ],
        ]);

        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->for($uzman)->create([
            'unvan' => 'Şablon Test A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'telefon' => '0532 111 22 33',
            'aktif' => true,
        ]);
        IsyeriHesabi::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Yetkili',
            'eposta' => 'yetkili@sablontest.local',
            'telefon' => '0532 111 22 33',
            'sifre' => Hash::make('Sifre123!'),
            'aktif' => true,
        ]);

        Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Tebliğ',
            'content' => 'İçerik',
            'status' => 'SENT',
            'sent_at' => '2026-12-19 10:00:00',
            'receiver_phone' => '0532 111 22 33',
        ]);
        SahaBulgusu::create([
            'firma_id' => $firma->id,
            'uygunsuzluk' => 'Geciken bulgu',
            'durum' => 'acik',
            'termin' => '2026-12-20',
        ]);
        IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'kaldirma',
            'ekipman_adi' => 'Vinç',
            'aktif' => true,
            'son_muayene_tarihi' => '2026-01-22',
            'sonraki_vize_tarihi' => '2027-01-22',
        ]);
        EgitimKatilim::create([
            'firma_id' => $firma->id,
            'belge_tarihi' => '2025-12-30',
        ]);
        MuayeneFormu::create([
            'firma_id' => $firma->id,
            'calisan_ad_soyad' => 'Ali Test',
            'onerilen_kontrol_tarihi' => '2026-12-30',
        ]);

        // 1) Tür bazlı şablonlar boşken TÜM 5 tür `isg_teblig_bildirimi` şablonuna ve 3 parametreye düşmeli!
        $this->artisan('isg:whatsapp-hatirlatma-gonder', ['--tarih' => '2026-12-23'])
            ->assertSuccessful();

        $this->assertCount(5, $yakalanan);
        foreach ($yakalanan as $payload) {
            $this->assertSame('isg_teblig_bildirimi', data_get($payload, 'template.name'));
            $this->assertCount(3, (array) data_get($payload, 'template.components.0.parameters', []));
        }

        // 2) Türe özel şablon tanımlandığında (ör. dof & teblig) kendi adını, diğerleri fallback'i kullanmalı!
        WhatsAppLogu::query()->delete();
        $yakalanan = [];

        config([
            'services.whatsapp.templates.dof' => 'isg_dof_termin_hatirlatma',
            'services.whatsapp.templates.teblig' => 'isg_teblig_hatirlatma',
        ]);

        $this->artisan('isg:whatsapp-hatirlatma-gonder', ['--tarih' => '2026-12-23'])
            ->assertSuccessful();

        $this->assertDatabaseHas('whatsapp_loglari', ['tur' => 'dof', 'sablon_adi' => 'isg_dof_termin_hatirlatma']);
        $this->assertDatabaseHas('whatsapp_loglari', ['tur' => 'teblig', 'sablon_adi' => 'isg_teblig_hatirlatma']);
        $this->assertDatabaseHas('whatsapp_loglari', ['tur' => 'periyodik', 'sablon_adi' => 'isg_teblig_bildirimi']);
        $this->assertDatabaseHas('whatsapp_loglari', ['tur' => 'egitim', 'sablon_adi' => 'isg_teblig_bildirimi']);
        $this->assertDatabaseHas('whatsapp_loglari', ['tur' => 'muayene', 'sablon_adi' => 'isg_teblig_bildirimi']);
    }
}
