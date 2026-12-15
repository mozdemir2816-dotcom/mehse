<?php

namespace Tests\Feature;

use App\Filament\Pages\UzaktanEgitimTakip;
use App\Models\Calisan;
use App\Models\EgitimAtamasi;
use App\Models\EgitimIsverenHatirlatmasi;
use App\Models\EgitimPaketi;
use App\Models\Firma;
use App\Models\User;
use App\Models\UzaktanEgitimFirmaAyari;
use App\Notifications\OnlineEgitimIsverenHatirlatmaBildirimi;
use App\Support\OnlineEgitimIsverenHatirlatma;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Online eğitim işveren hatırlatması (14.12.2026): eğitimi bitirmeyenler işverene e-postayla + WhatsApp metni. */
class OnlineEgitimIsverenHatirlatmaTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    private EgitimPaketi $paket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['name' => 'Uzman Ali']);
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Deneme Yapı Ltd. Şti.', 'eposta' => 'isveren@ornek.com', 'telefon' => '0532 111 22 33', 'isveren_ad' => 'Veli Bey',
        ]);
        $this->paket = EgitimPaketi::create(['user_id' => $this->uzman->id, 'ad' => 'Temel İSG', 'gecme_puani' => 70]);
    }

    private function ata(string $ad, string $durum = 'atandi', bool $aktif = true, int $gunOnce = 5): EgitimAtamasi
    {
        $calisan = Calisan::factory()->for($this->firma)->create(['ad_soyad' => $ad, 'aktif' => $aktif]);

        return EgitimAtamasi::create([
            'egitim_paketi_id' => $this->paket->id, 'calisan_id' => $calisan->id, 'atayan_user_id' => $this->uzman->id,
            'atandi_at' => now()->subDays($gunOnce), 'durum' => $durum,
        ]);
    }

    public function test_bekleyenler_yalniz_bitirmeyen_aktif_personel(): void
    {
        $this->ata('Ahmet Başlamadı');
        $this->ata('Burak Kaldı', 'basarisiz');
        $this->ata('Cem Bitti', 'tamamlandi');
        $this->ata('Deniz Onayda', 'onay_bekliyor');
        $this->ata('Emre Pasif', 'atandi', false);

        $adlar = OnlineEgitimIsverenHatirlatma::bekleyenler($this->firma)->map(fn ($a) => $a->calisan->ad_soyad)->all();

        $this->assertSame(['Ahmet Başlamadı', 'Burak Kaldı'], $adlar);
    }

    public function test_takip_ekranindan_eposta_gider_ve_kaydedilir(): void
    {
        Notification::fake();
        $this->ata('Ahmet Başlamadı');

        Livewire::test(UzaktanEgitimTakip::class)
            ->set('firmaId', $this->firma->id)
            ->assertSee('İşverene hatırlat')
            ->assertSee('isveren@ornek.com')
            ->call('isverenHatirlat');

        Notification::assertSentOnDemand(OnlineEgitimIsverenHatirlatmaBildirimi::class, function ($bildirim, $kanallar, AnonymousNotifiable $alici) {
            $mail = $bildirim->toMail($alici);

            return $alici->routes['mail'] === 'isveren@ornek.com'
                && str_contains(implode("\n", $mail->introLines), 'Ahmet Başlamadı')
                && str_contains(implode("\n", $mail->introLines), 'Hiç başlamadı');
        });

        $kayit = EgitimIsverenHatirlatmasi::sole();
        $this->assertFalse($kayit->otomatik);
        $this->assertSame(1, $kayit->kisi_sayisi);
    }

    public function test_whatsapp_linki_isveren_numarasina_listeyle_acilir(): void
    {
        $this->ata('Ahmet Başlamadı');

        $link = OnlineEgitimIsverenHatirlatma::whatsappLinki($this->firma, OnlineEgitimIsverenHatirlatma::bekleyenler($this->firma));

        $this->assertStringStartsWith('https://wa.me/905321112233?text=', $link);
        $this->assertStringContainsString('Ahmet Başlamadı', rawurldecode($link));
    }

    public function test_epostasiz_firmaya_gonderilmez(): void
    {
        Notification::fake();
        $this->firma->update(['eposta' => null]);
        $this->ata('Ahmet Başlamadı');

        $sonuc = OnlineEgitimIsverenHatirlatma::gonder($this->firma);

        $this->assertFalse($sonuc['gonderildi']);
        Notification::assertNothingSent();
        $this->assertSame(0, EgitimIsverenHatirlatmasi::count());
    }

    public function test_otomatik_uc_gunde_bir_ve_yeni_atamayi_beklemez(): void
    {
        Notification::fake();
        $this->ata('Yeni Atanan', 'atandi', true, 1);

        $this->assertSame(0, OnlineEgitimIsverenHatirlatma::otomatikCalistir(), 'atamadan 3 gün geçmeden gitmez');

        $this->ata('Eski Atanan', 'devam', true, 5);
        $this->assertSame(1, OnlineEgitimIsverenHatirlatma::otomatikCalistir());
        $this->assertSame(0, OnlineEgitimIsverenHatirlatma::otomatikCalistir(), 'aynı gün ikinci kez gitmez');
        $this->assertSame(1, OnlineEgitimIsverenHatirlatma::otomatikCalistir(now()->addDays(3)));
        $this->assertTrue(EgitimIsverenHatirlatmasi::query()->first()->otomatik);
    }

    public function test_firma_ayarinda_kapatilinca_otomatik_gitmez(): void
    {
        Notification::fake();
        $this->ata('Eski Atanan', 'devam', true, 5);
        UzaktanEgitimFirmaAyari::create(['firma_id' => $this->firma->id, 'isveren_hatirlatma' => false]);

        $this->assertSame(0, OnlineEgitimIsverenHatirlatma::otomatikCalistir());
        $this->assertTrue(OnlineEgitimIsverenHatirlatma::gonder($this->firma)['gonderildi'], 'elle gönderim yine çalışır');
    }
}
