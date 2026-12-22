<?php

namespace Tests\Feature;

use App\Filament\Pages\IsIzinFormu as IzinSayfasi;
use App\Filament\Pages\KkdFormu;
use App\Filament\Pages\KkdSecimMatrisi;
use App\Filament\Pages\KkdTakip;
use App\Filament\Pages\ZiyaretModu;
use App\Filament\Pages\ZiyaretProgrami;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsIzinFormu;
use App\Models\KkdMatrisi;
use App\Models\KkdZimmet;
use App\Models\KkdZimmetFormu;
use App\Models\User;
use App\Models\YillikPlan;
use App\Models\ZiyaretProgrami as ProgramModel;
use App\Support\IsIzinFormuUretici;
use App\Support\KkdMatrisiUretici;
use App\Support\KkdZimmetFormuUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Smalot\PdfParser\Parser;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/** 22.12.2026: Faz 3 — KKD zimmet/matris, PTW, ziyaret planlama revizyonları. */
class Faz3KkdPtwZiyaretTest extends TestCase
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

    /** @return array<int, string> sayfa başına metin */
    private function sayfalar(StreamedResponse $yanit, string $ad): array
    {
        ob_start();
        $yanit->sendContent();
        $pdf = ob_get_clean();
        if ($dizin = getenv('PDF_DIR')) {
            file_put_contents($dizin.'/'.$ad.'.pdf', $pdf);
        }

        return array_map(fn ($s) => $s->getText(), (new Parser)->parseContent($pdf)->getPages());
    }

    private function zimmetFormu(int $satir = 34): KkdZimmetFormu
    {
        $maddeler = collect(config('isg.kkd.kategoriler'))->flatMap(fn ($k) => $k['maddeler'])->take($satir)
            ->map(fn ($m) => ['ad' => $m['ad'], 'standart' => $m['standart'], 'kategori' => 'K'])->values()->all();

        return KkdZimmetFormu::create(['firma_id' => $this->firma->id, 'teslim_tarihi' => now(), 'teslim_eden' => 'Depo',
            'calisanlar' => [['ad_soyad' => 'Ali Veli', 'tc' => null, 'departman' => 'Usta']], 'kkdler' => $maddeler]);
    }

    public function test_zimmet_formu_iki_sayfada_dogru_numara_ve_baslik_tekrari(): void
    {
        $sayfalar = $this->sayfalar(KkdZimmetFormuUretici::pdf($this->zimmetFormu()), 'zimmet');

        $this->assertCount(2, $sayfalar);
        $this->assertStringContainsString('Sayfa 1 / 2', $sayfalar[0]);
        $this->assertStringContainsString('Sayfa 2 / 2', $sayfalar[1]);
        $this->assertStringNotContainsString('1 / 1', $sayfalar[0]);
        $this->assertStringContainsString('MALZEMENİN', $sayfalar[1], '2. sayfada tablo başlığı tekrarlanır');
        $this->assertStringContainsString('TESLİM EDEN', $sayfalar[1]);
    }

    public function test_matris_lejanti_ve_duruma_gore_sembolu(): void
    {
        $matris = KkdMatrisi::firmaIcin($this->firma);
        $html = view('pdf.kkd-matris', ['matris' => $matris, 'firma' => $this->firma,
            'sutunlar' => config('isg.kkd_matris.sutunlar'), 'durumlar' => config('isg.kkd_matris.durumlar')])->render();

        $this->assertMatchesRegularExpression('/class="sim sim-zorunlu">✓<\/span>\s*= Zorunlu/u', $html);
        $this->assertMatchesRegularExpression('/class="sim sim-duruma_gore">▲<\/span>\s*= Duruma göre/u', $html);
        $this->assertStringNotContainsString('>!<', $html);
        $this->assertCount(1, $this->sayfalar(KkdMatrisiUretici::pdf($matris), 'matris'));
    }

    public function test_pasif_calisana_yeni_zimmet_verilemez_eski_kayit_durur(): void
    {
        $pasif = Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Pasif Kişi']);
        KkdZimmet::create(['firma_id' => $this->firma->id, 'calisan_id' => $pasif->id, 'personel_ad_soyad' => 'Pasif Kişi',
            'tur' => 'Baret', 'adet' => 1, 'teslim_tarihi' => now(), 'durum' => 'teslim_edildi']);
        $pasif->update(['aktif' => false]);
        $aktif = Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Aktif Kişi']);
        $kkd = config('isg.kkd.kategoriler.bas_yuz.maddeler.0.ad');

        $sayfa = Livewire::test(KkdFormu::class)->set('firmaId', $this->firma->id)
            ->assertSee('üzerinde aktif zimmet')
            ->assertSee('Pasif Kişi')
            ->call('tumCalisanlariSec')
            ->assertSet('secilenCalisanIdler', [$aktif->id])
            ->call('calisanToggle', $pasif->id)
            ->assertSet('secilenCalisanIdler', [$aktif->id]);

        // Seçim dışarıdan zorlanırsa kayıt da reddedilir.
        $sayfa->set('secilenCalisanIdler', [$pasif->id])->call('kkdToggle', 'bas_yuz', $kkd)->callAction('pdf');
        $this->assertSame(0, KkdZimmetFormu::count());
        $this->assertSame(1, KkdZimmet::count());

        $takip = Livewire::test(KkdTakip::class)->set('firmaId', $this->firma->id)->assertSee('üzerinde aktif zimmet');
        $takip->callAction('yeniZimmet', ['calisan_id' => $pasif->id, 'personel_ad_soyad' => 'Pasif Kişi', 'tur' => 'Eldiven',
            'adet' => 1, 'teslim_tarihi' => now()->toDateString(), 'durum' => 'teslim_edildi']);
        $this->assertSame(1, KkdZimmet::count());
    }

    private function agirIzin(array $ek = []): IsIzinFormu
    {
        $turler = array_keys(config('isg.is_izin.turler'));

        return IsIzinFormu::create($ek + [
            'firma_id' => $this->firma->id, 'izin_turleri' => array_slice($turler, 0, 3),
            'calisma_alani' => 'B Blok çatı', 'is_detayi' => 'Çatıda kaynaklı onarım ve kablo çekimi',
            'baslangic' => now(), 'bitis' => now()->addHours(8),
            'guvenlik_onlemleri' => collect(config('isg.is_izin.guvenlik_onlemleri'))->pluck('madde')->take(14)->all(),
            'gerekli_kkdler' => config('isg.is_izin.kkd_secenekleri'),
            'calisanlar' => array_map(fn ($i) => ['id' => $i, 'ad_soyad' => "Çalışan {$i}", 'gorev' => 'Usta'], range(1, 5)),
            'kontroller' => IsIzinFormu::varsayilanKontroller(array_slice($turler, 0, 3)),
            'uyarilar' => ['Yangın söndürücü hazır tutulacak.', 'Rüzgârda çalışma durdurulacak.'],
            'onay1_ad' => 'Bir Kişi', 'onay2_ad' => 'İki Kişi',
        ]);
    }

    public function test_izin_formu_tek_sayfa_ve_taslak_uyarisi(): void
    {
        $sayfalar = $this->sayfalar(IsIzinFormuUretici::pdf($this->agirIzin()), 'izin');

        $this->assertCount(1, $sayfalar);
        $this->assertStringContainsString('ÇALIŞMAYA BAŞLANAMAZ', $sayfalar[0]);
        $this->assertStringContainsString('Kapanış İmzası', $sayfalar[0]);
    }

    public function test_onayli_ve_kontrolleri_tamam_izinde_uyari_yok_uygunsuzda_var(): void
    {
        $tamam = array_map(fn () => 'uygun', config('isg.is_izin.operasyon_kontrolleri'));
        $form = $this->agirIzin(['durum' => 'onaylandi', 'kontroller' => $tamam]);
        $render = fn () => view('pdf.is-izin-formu', ['form' => $form, 'firma' => $this->firma])->render();

        $this->assertStringNotContainsString('ÇALIŞMAYA BAŞLANAMAZ', $render());
        $form->kontroller = ['gaz' => 'uygun_degil'] + $tamam;
        $this->assertStringContainsString('ÇALIŞMAYA BAŞLANAMAZ', $render());
    }

    public function test_uygun_degil_kontrolle_son_onay_verilemez(): void
    {
        $form = $this->agirIzin(['durum' => 'onay_bekliyor', 'izin_turleri' => ['yukseklik'], 'onay1_durum' => 'onayladi', 'onay2_durum' => 'bekliyor',
            'kontroller' => ['gaz' => 'uygun_degil'] + array_map(fn () => 'uygun', config('isg.is_izin.operasyon_kontrolleri'))]);

        Livewire::test(IzinSayfasi::class)->set('firmaId', $this->firma->id)->call('onayla', $form->id, 2);

        $this->assertSame('onay_bekliyor', $form->fresh()->durum);
    }

    private function saha(YillikPlan $plan): array
    {
        return collect($plan->fresh()->faaliyetler)->first(fn ($f) => str_contains($f['faaliyet'], 'Saha gözetimi'));
    }

    public function test_elle_kaldirilan_g_sonraki_ziyarette_geri_konmaz(): void
    {
        $plan = YillikPlan::firmaYilIcin($this->firma, now()->year);
        $plan->save();
        $ay = now()->month - 1;
        $index = collect($plan->faaliyetler)->search(fn ($f) => str_contains($f['faaliyet'], 'Saha gözetimi'));

        $plan->sahaGozetimiGerceklesti($ay);
        $plan->gerceklestiDegistir('faaliyetler', $index, $ay); // elle G kaldırıldı
        $plan->fresh()->sahaGozetimiGerceklesti($ay);
        $this->assertNotSame('tamamlandi', $this->saha($plan)['aylar'][$ay]);

        // Elle yeniden işaretlenince koruma kalkar.
        $plan->fresh()->gerceklestiDegistir('faaliyetler', $index, $ay);
        $this->assertSame('tamamlandi', $this->saha($plan)['aylar'][$ay]);
        $this->assertEmpty($this->saha($plan)['g_kaldirildi'][$ay] ?? null);
    }

    public function test_elle_planlanan_ayda_ziyaret_yine_g_isler(): void
    {
        $plan = YillikPlan::firmaYilIcin($this->firma, now()->year);
        $ay = now()->month - 1;
        $satirlar = $plan->faaliyetler;
        $index = collect($satirlar)->search(fn ($f) => str_contains($f['faaliyet'], 'Saha gözetimi'));
        $satirlar[$index]['aylar'][$ay] = 'planlandi';
        $satirlar[$index]['elle_aylar'][$ay] = true;
        $plan->faaliyetler = $satirlar;
        $plan->save();

        $plan->sahaGozetimiGerceklesti($ay);

        $this->assertSame('tamamlandi', $this->saha($plan)['aylar'][$ay]);
    }

    public function test_kkd_takip_zimmet_formunda_sayfa_numarasi_basilir(): void
    {
        $zimmet = KkdZimmet::create(['firma_id' => $this->firma->id, 'personel_ad_soyad' => 'Ali Veli',
            'tur' => 'Baret', 'adet' => 1, 'teslim_tarihi' => now()]);

        $sayfalar = $this->sayfalar(\App\Support\KkdTakipUretici::personelZimmetFormu($zimmet), 'takip-zimmet');

        $this->assertStringContainsString('Sayfa 1 / '.count($sayfalar), $sayfalar[0]);
    }

    public function test_tamamlanan_ziyaret_yillik_plana_g_isler(): void
    {
        $plan = YillikPlan::firmaYilIcin($this->firma, now()->year);
        $plan->save();
        $ay = now()->month - 1;
        $this->assertNotSame('tamamlandi', $this->saha($plan)['aylar'][$ay]);

        Livewire::test(ZiyaretModu::class)->call('firmaSec', $this->firma->id)->call('ziyaretiBitir');

        $this->assertSame('tamamlandi', $this->saha($plan)['aylar'][$ay]);
        // İkinci kayıt G'yi geri almaz (aç/kapa değil, yalnız işaretler).
        Livewire::test(ZiyaretModu::class)->call('firmaSec', $this->firma->id)->call('ziyaretiBitir');
        $this->assertSame('tamamlandi', $this->saha($plan)['aylar'][$ay]);
    }

    public function test_ziyaretler_firmalar_arasinda_karismaz(): void
    {
        $diger = Firma::factory()->for($this->uzman)->create();
        $plan = YillikPlan::firmaYilIcin($diger, now()->year);
        $plan->save();
        $once = $this->saha($plan)['aylar'];

        Livewire::test(ZiyaretModu::class)->call('firmaSec', $this->firma->id)->call('ziyaretiBitir');

        $this->assertSame(0, ProgramModel::where('firma_id', $diger->id)->count());
        $this->assertSame($once, $this->saha($plan)['aylar']);
        $yabanci = Firma::factory()->for(User::factory())->create();
        $this->assertNull(Livewire::test(ZiyaretProgrami::class)->set('firmaId', $yabanci->id)->instance()->program());
    }

    public function test_24_saati_asan_konum_paylasimi_uyarilir_ve_kapatilir(): void
    {
        $uye = User::factory()->create(['name' => 'Saha Üyesi', 'ayarlar' => ['canli_konum' => [
            'aktif' => true, 'enlem' => 40.1, 'boylam' => 29.0, 'guncelleme' => '23.11.2026 19:37', 'guncelleme_ts' => now()->subDays(29)->timestamp,
        ]]]);

        Livewire::test(ZiyaretProgrami::class)
            ->assertSee('24 saatten uzun')
            ->call('konumOturumunuKapat', $uye->id)
            ->assertDontSee('24 saatten uzun');

        $this->assertFalse($uye->fresh()->ayarlar['canli_konum']['aktif']);
        $this->assertSame('23.11.2026 19:37', $uye->fresh()->ayarlar['canli_konum']['guncelleme']);
    }

    public function test_isyeri_hekimi_ziyaret_kkd_ve_ptw_ekranlarina_giremez(): void
    {
        $this->actingAs(User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI]));

        foreach ([ZiyaretProgrami::class, ZiyaretModu::class, KkdTakip::class, KkdFormu::class, KkdSecimMatrisi::class, IzinSayfasi::class] as $sayfa) {
            $this->assertFalse($sayfa::canAccess(), $sayfa);
            $this->get($sayfa::getUrl())->assertForbidden();
        }
    }
}
