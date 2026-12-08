<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriSifreDegistir;
use App\Livewire\FirmaIsyeriYetkilileri;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\Teblig;
use App\Models\User;
use App\Support\TebligServisi;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class IsyeriCokluYetkiliTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->uzman = User::factory()->create([
            'rol' => 'sahip',
            'name' => 'Mehmet Özdemir',
        ]);

        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Kuzey Makina A.Ş.',
            'isveren_ad' => 'Ali Yılmaz',
            'eposta' => 'ali@kuzeymakina.test',
            'telefon' => '0532 100 20 30',
            'aktif' => true,
        ]);
    }

    public function test_ayni_firmaya_birden_fazla_isveren_ve_vekil_hesabi_tanimlanir(): void
    {
        $this->actingAs($this->uzman, 'web');

        // 1. Ana İşveren + 2. İşveren Vekili (Fabrika Müdürü)
        Livewire::test(FirmaIsyeriYetkilileri::class, ['firmaId' => $this->firma->id])
            ->set('adSoyad', 'Ali Yılmaz')
            ->set('gorev', 'İşveren')
            ->set('eposta', 'ali@kuzeymakina.test')
            ->set('telefon', '0532 100 20 30')
            ->set('sifreDegistirmeli', true)
            ->set('davetEpostasiGonder', true)
            ->call('yetkiliEkle')
            ->assertHasNoErrors()
            ->set('adSoyad', 'Hakan Kaya')
            ->set('gorev', 'Fabrika / İşletme Müdürü')
            ->set('eposta', 'hakan@kuzeymakina.test')
            ->set('telefon', '0544 200 30 40')
            ->set('geciciSifre', 'Gecici2026!')
            ->set('sifreDegistirmeli', true)
            ->call('yetkiliEkle')
            ->assertHasNoErrors();

        $hesaplar = $this->firma->isyeriHesaplari()->get();
        $this->assertCount(2, $hesaplar);
        $this->assertTrue($hesaplar[0]->ana_hesap);
        $this->assertSame('ali@kuzeymakina.test', $hesaplar[0]->eposta);
        $this->assertFalse($hesaplar[1]->ana_hesap);
        $this->assertSame('hakan@kuzeymakina.test', $hesaplar[1]->eposta);
        $this->assertSame('Gecici2026!', $hesaplar[1]->sifre_acik);
        $this->assertTrue($hesaplar[1]->sifre_degistirmeli);

        // Aynı e-posta ile mükerrer hesap açılamaz
        Livewire::test(FirmaIsyeriYetkilileri::class, ['firmaId' => $this->firma->id])
            ->set('adSoyad', 'Mükerrer Deneme')
            ->set('eposta', 'hakan@kuzeymakina.test')
            ->call('yetkiliEkle')
            ->assertHasErrors(['eposta']);

        // Yetkisiz başka uzman bu firmanın yetkililerini yönetemez (403)
        $yetkisiz = User::factory()->kisitli()->create();
        $this->actingAs($yetkisiz, 'web');

        Livewire::test(FirmaIsyeriYetkilileri::class, ['firmaId' => $this->firma->id])
            ->assertForbidden();
    }

    public function test_ilk_giriste_sifre_belirleme_zorunludur_ve_sifre_acik_kalici_silinir(): void
    {
        $vekil = IsyeriHesabi::yetkiliOlustur($this->firma, [
            'ad_soyad' => 'Hakan Kaya',
            'gorev' => 'Fabrika Müdürü',
            'eposta' => 'hakan@kuzeymakina.test',
            'sifre' => 'Gecici1234',
            'sifre_degistirmeli' => true,
        ]);

        $this->actingAs($vekil, 'isyeri');
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));

        // İlk girişte /isyeri yerine doğrudan şifre belirleme sayfasına yönlenir
        $this->get('/isyeri')->assertRedirect('/isyeri/sifre-degistir');
        $this->get('/isyeri/dofler')->assertRedirect('/isyeri/sifre-degistir');

        // Yetkili kendi kişisel şifresini belirler
        $this->withServerVariables(['HTTP_CF_CONNECTING_IP' => '185.90.10.55']);
        Livewire::test(IsyeriSifreDegistir::class)
            ->set('yeniSifre', 'BenimOzelSifrem2026!')
            ->set('yeniSifreTekrar', 'BenimOzelSifrem2026!')
            ->call('kaydet')
            ->assertHasNoErrors()
            ->assertRedirect(url('/isyeri'));

        $vekil->refresh();
        $this->assertFalse($vekil->sifre_degistirmeli);
        $this->assertNull($vekil->sifre_acik);
        $this->assertNotNull($vekil->sifre_degistirildi_at);
        $this->assertTrue(Hash::check('BenimOzelSifrem2026!', (string) $vekil->sifre));

        // Artık /isyeri paneline sorunsuz erişir
        $this->get('/isyeri')->assertOk();

        // Tebellüğ logunda tam olarak bu vekilin adı (Hakan Kaya) görünür
        $teblig = Teblig::create([
            'company_id' => $this->firma->id,
            'sender_user_id' => $this->uzman->id,
            'receiver_user_id' => $vekil->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'DÖF Tebliği',
            'content' => 'İçerik',
            'status' => 'SENT',
            'sent_at' => now(),
            'content_hash' => str_repeat('a', 64),
        ]);
        TebligServisi::tebellugEt($teblig, $vekil, 'Hakan Kaya', true);
        $sonLog = $teblig->loglar()->where('event_type', 'ACKNOWLEDGED')->first();
        $this->assertSame('Hakan Kaya', $sonLog?->actor_name);
    }

    public function test_48_saatlik_tek_kullanimlik_davet_ve_sifremi_unuttum_akisi(): void
    {
        $hesap = IsyeriHesabi::yetkiliOlustur($this->firma, [
            'ad_soyad' => 'Ali Yılmaz',
            'gorev' => 'İşveren',
            'eposta' => 'ali@kuzeymakina.test',
            'sifre_degistirmeli' => true,
        ]);

        // Şifremi unuttum ekranı açılır ve genel mesaj döner
        $this->get(route('isyeri.sifre.unuttum'))->assertOk();
        $this->post(route('isyeri.sifre.unuttum.gonder'), ['eposta' => 'ali@kuzeymakina.test'])
            ->assertRedirect()
            ->assertSessionHas('basarili');

        // Tek kullanımlık 48 saatlik token üretip şifre belirle
        $hamToken = $hesap->davetTokeniUret(48);
        $this->get(route('isyeri.sifre.belirle', ['token' => $hamToken]))
            ->assertOk()
            ->assertSee('Kuzey Makina A.Ş.')
            ->assertSee('ali@kuzeymakina.test');

        $this->withServerVariables(['HTTP_CF_CONNECTING_IP' => '203.0.113.99'])
            ->post(route('isyeri.sifre.belirle.kaydet', ['token' => $hamToken]), [
                'sifre' => 'YeniGucluSifre99!',
                'sifre_confirmation' => 'YeniGucluSifre99!',
            ])
            ->assertRedirect('/isyeri/login');

        $hesap->refresh();
        $this->assertNull($hesap->sifre_acik);
        $this->assertNull($hesap->davet_token_hash);
        $this->assertFalse($hesap->sifre_degistirmeli);
        $this->assertSame('203.0.113.99', $hesap->sifre_degistirme_ip);
        $this->assertTrue(Hash::check('YeniGucluSifre99!', (string) $hesap->sifre));

        // Aynı token ikinci kez kullanılamaz (tek kullanımlık)
        $this->get(route('isyeri.sifre.belirle', ['token' => $hamToken]))
            ->assertOk()
            ->assertSee('geçersiz veya 48 saatlik süresi dolmuş');
    }
}
