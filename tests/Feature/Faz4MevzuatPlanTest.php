<?php

namespace Tests\Feature;

use App\Filament\Pages\EgitimKatilim as KatilimSayfasi;
use App\Filament\Pages\IsbasiEgitim;
use App\Filament\Pages\MuayeneFormu;
use App\Models\Calisan;
use App\Models\CanliEgitimOturumu;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\CanliEgitimYonetici;
use App\Support\EgitimIcerikOlusturucu;
use App\Support\EgitimTakibi;
use App\Support\YillikPlanGerceklesme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** 23.12.2026 Faz 4 denetimi — adım 2: mevzuat, sınav ve plan senkronu. */
class Faz4MevzuatPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create(['aktif' => true, 'tehlike_sinifi' => 'cok_tehlikeli']);
    }

    private function plan(array $faaliyetler): YillikPlan
    {
        return YillikPlan::create([
            'firma_id' => $this->firma->id, 'yil' => 2026,
            'faaliyetler' => array_map(fn (string $f) => ['ana_konu' => '', 'faaliyet' => $f, 'aylar' => array_fill(0, 12, 'bos')], $faaliyetler),
        ]);
    }

    public function test_y1_ise_giris_muayenesi_periyodik_satirini_isaretlemez_ve_kayitta_senkron_olur(): void
    {
        $plan = $this->plan(['İşe giriş sağlık muayeneleri', 'Periyodik sağlık muayeneleri']);

        Livewire::test(MuayeneFormu::class)
            ->set('firmaId', $this->firma->id)
            ->set('calisanAdSoyad', 'Ali Veli')
            ->set('muayeneTarihi', '2026-03-10')
            ->set('muayeneTuru', 'ise_giris')
            ->set('sonucKanaati', 'uygun')
            ->callAction('sadeceKaydet');

        $f = $plan->fresh()->faaliyetler;
        $this->assertSame('tamamlandi', $f[0]['aylar'][2]);
        $this->assertSame('bos', $f[1]['aylar'][2]);
    }

    private function form(array $ek = []): EgitimKatilim
    {
        return EgitimKatilim::create([
            'firma_id' => $this->firma->id, 'baslik_anahtari' => 'genel', 'egitim_turu' => 'ilk', 'egitim_sekli' => 'yuz_yuze',
            'belge_tarihi' => now()->subDays(10), 'konu_secimleri' => ['saat' => 1],
            'katilimcilar' => [['ad_soyad' => 'Ali Veli', 'tc' => '11111111111']],
            ...$ek,
        ]);
    }

    private function durum(): string
    {
        return EgitimTakibi::satirlar($this->firma)->first()['durum'];
    }

    public function test_y2_yetersiz_saatli_form_gecerli_saymaz_oturumlar_toplanir(): void
    {
        Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Ali Veli', 'tc' => '11111111111', 'aktif' => true]);

        $this->form();
        $this->assertSame('kayit_yok', $this->durum());

        $this->form(['belge_tarihi' => now()->subDays(5), 'konu_secimleri' => ['saat' => 15]]);
        $this->assertSame('gecerli', $this->durum());
    }

    public function test_y2_tekrar_8_saat_ve_saati_bos_form_sayilir(): void
    {
        Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Ali Veli', 'tc' => '11111111111', 'aktif' => true]);

        $f = $this->form(['egitim_turu' => 'tekrar', 'konu_secimleri' => ['saat' => 8]]);
        $this->assertSame('gecerli', $this->durum());

        $f->update(['egitim_turu' => 'ilk', 'konu_secimleri' => ['saat' => null]]);
        $this->assertSame('gecerli', $this->durum());
    }

    public function test_temel_egitim_satiri_yalniz_temel_egitimle_isaretlenir(): void
    {
        $plan = $this->plan(['Temel İSG eğitimlerinin verilmesi']);
        $this->form(['baslik_anahtari' => 'yuksekte_calisma', 'belge_tarihi' => '2026-02-01']);
        YillikPlanGerceklesme::isle($plan);
        $this->assertSame('bos', $plan->fresh()->faaliyetler[0]['aylar'][1]);

        $this->form(['belge_tarihi' => '2026-02-01']);
        YillikPlanGerceklesme::isle($plan->fresh());
        $this->assertSame('tamamlandi', $plan->fresh()->faaliyetler[0]['aylar'][1]);
    }

    private function oturum(): CanliEgitimOturumu
    {
        return CanliEgitimYonetici::oturumOlustur($this->uzman, $this->firma, 'temel_isg', 'Deneme', '2026-03-10');
    }

    private function gonder(CanliEgitimOturumu $o, ?string $tc)
    {
        return $this->post('/canli-egitim/'.$o->katilim_token, ['ad_soyad' => 'Ali Veli', 'tc' => $tc, 'cevaplar' => [99, 99, 99, 99, 99]]);
    }

    public function test_y3_sinavda_uc_deneme_siniri_tc_atlayarak_asilamaz(): void
    {
        $o = $this->oturum();

        foreach (range(1, 3) as $i) {
            $this->gonder($o, '11111111111');
        }
        $this->gonder($o, '11111111111')->assertSessionHasErrors('ad_soyad');
        $this->gonder($o, null)->assertSessionHasErrors('ad_soyad');

        $this->assertCount(3, $o->fresh()->sonuclar);
    }

    public function test_y3_dogrulama_linki_katilim_anahtari_tasimaz(): void
    {
        $o = $this->oturum();
        $o->update(['sonuclar' => [['ad_soyad' => 'Ali Veli', 'kod' => 'ABCDEFGH123456', 'gecti' => true, 'puan' => 80, 'tarih' => '10.03.2026 10:00']]]);

        $url = CanliEgitimYonetici::dogrulamaUrl('ABCDEFGH123456');
        $this->assertStringNotContainsString($o->katilim_token, $url);

        $this->get($url)->assertOk()->assertSee('Al*')->assertDontSee('Ali Veli')->assertDontSee($o->katilim_token);
        $this->get(CanliEgitimYonetici::dogrulamaUrl('YOKYOKYOK12345'))->assertNotFound();
    }

    public function test_y3_eski_qrli_oturumda_sinav_kapali_sertifika_acik(): void
    {
        $eski = $this->oturum();
        $eski->forceFill(['created_at' => '2026-12-01 10:00:00', 'sonuclar' => [['ad_soyad' => 'Ali Veli', 'kod' => 'ABCDEFGH123456', 'gecti' => true, 'puan' => 80, 'tarih' => '01.12.2026 10:00']]])->save();

        $this->get('/canli-egitim/'.$eski->katilim_token)->assertStatus(410);
        $this->gonder($eski, '22222222222')->assertStatus(410);
        $this->get('/canli-egitim/'.$eski->katilim_token.'/sertifika/ABCDEFGH123456')->assertOk();

        $sertifikasiz = $this->oturum();
        $sertifikasiz->forceFill(['created_at' => '2026-12-01 10:00:00'])->save();
        $this->get('/canli-egitim/'.$sertifikasiz->katilim_token)->assertOk();
    }

    public function test_tekrar_egitiminde_tehlikeli_siniflarda_1_1_2_4_dagilimi(): void
    {
        $icerik = EgitimIcerikOlusturucu::olustur('genel', 'ozel', 'tehlikeli', 'tekrar');
        $dk = fn (string $blok) => collect($icerik[$blok])->sum('dakika');

        $this->assertEqualsWithDelta(45, $dk('genel_konular'), 6);
        $this->assertEqualsWithDelta(45, $dk('saglik_konulari'), 6);
        $this->assertEqualsWithDelta(90, $dk('teknik_konular'), 8);

        $az = EgitimIcerikOlusturucu::olustur('genel', 'ozel', 'az_tehlikeli', 'tekrar');
        $this->assertEqualsWithDelta(90, collect($az['genel_konular'])->sum('dakika'), 8);
    }

    public function test_isbasi_bos_sure_kaydedilmez(): void
    {
        // Tarayıcıda alan boşaltılıp "Kaydet"e basılınca değer aynı istekte null gelir;
        // Livewire test istemcisi bunu iki istekte taklit edemediği için kaydet() doğrudan çağrılır.
        $sayfa = Livewire::test(IsbasiEgitim::class)->set('firmaId', $this->firma->id)->instance();
        $sayfa->calisanAdSoyad = 'Ali Veli';
        $sayfa->sureSaat = null;
        (new \ReflectionMethod($sayfa, 'kaydet'))->invoke($sayfa);

        $this->assertDatabaseCount('isbasi_egitim_tutanaklari', 0);
    }

    public function test_uzaktan_oturumda_dorduncu_bolum_elle_isaretlenemez(): void
    {
        $sayfa = Livewire::test(KatilimSayfasi::class)->set('firmaId', $this->firma->id)->instance();
        $sayfa->egitimSekli = 'uzaktan';
        $sayfa->icerik = ['tip' => 'genel', 'isyerine_ozgu' => ['maddeler' => [['madde' => 'X', 'dakika' => 45, 'dahil' => true]]]];
        $sayfa->updatedIcerik(true, 'isyerine_ozgu.maddeler.0.dahil');

        $this->assertFalse($sayfa->icerik['isyerine_ozgu']['maddeler'][0]['dahil']);
    }
}
