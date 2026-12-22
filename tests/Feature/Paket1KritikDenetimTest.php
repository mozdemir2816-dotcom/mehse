<?php

namespace Tests\Feature;

use App\Filament\Pages\IseDonusBelgesi as IseDonusSayfasi;
use App\Filament\Pages\IsIzinFormu as IsIzinSayfasi;
use App\Filament\Pages\MeslekHastaligiBildirimi as MeslekHastaligiSayfasi;
use App\Filament\Pages\SertifikaOlustur as SertifikaSayfasi;
use App\Models\Calisan;
use App\Models\EgitimAtamasi;
use App\Models\EgitimPaketi;
use App\Models\Firma;
use App\Models\IseDonusBelgesi;
use App\Models\IsEkipmani;
use App\Models\IsgProfesyoneli;
use App\Models\IsIzinFormu;
use App\Models\IsKazasiRaporu;
use App\Models\PeriyodikKontrol;
use App\Models\SaglikGozetimi;
use App\Models\Sertifika;
use App\Models\Taseron;
use App\Models\User;
use App\Support\EgitimTakibi;
use App\Support\SgkBildirimSayaci;
use App\Support\TaseronKoordinasyonUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class Paket1KritikDenetimTest extends TestCase
{
    use RefreshDatabase;

    private User $sahip;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sahip = User::factory()->create();
        $this->firma = Firma::factory()->for($this->sahip)->create([
            'unvan' => 'Paket1 Test Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 40,
        ]);
        $this->actingAs($this->sahip);
    }

    public function test_ui1_ui5_ui7_tema_ve_font_duzeltmeleri_mevcut(): void
    {
        $panoCss = file_get_contents(resource_path('css/filament/admin/tema-pano.css'));
        $this->assertStringContainsString('.fi-modal-header', $panoCss);
        $this->assertStringContainsString('#0F172A', $panoCss);

        $headBlade = file_get_contents(resource_path('views/filament/components/head-ayarlar.blade.php'));
        $this->assertStringContainsString('family=Inter', $headBlade);
        $this->assertStringContainsString('family=JetBrains+Mono', $headBlade);
        $this->assertStringNotContainsString('Playfair+Display', $headBlade);
        $this->assertStringNotContainsString('IBM+Plex+Sans', $headBlade);

        $temaSecici = file_get_contents(resource_path('views/filament/components/tema-secici.blade.php'));
        $this->assertStringContainsString('color:currentColor', $temaSecici);
    }

    public function test_isg4_ptw_gaz_olcum_loto_ve_24_saat_kilitleri(): void
    {
        // LEL boş geçilemez (sıcak iş / kapalı alan)
        $bosLel = new IsIzinFormu([
            'izin_turleri' => ['sicak_is'],
            'gaz_o2' => '20.9',
            'gaz_lel' => '',
        ]);
        $this->assertNotNull($bosLel->gazOlcumEngeli());

        // Sıcak işte LEL > 0 engellenir
        $sicakLel = new IsIzinFormu([
            'izin_turleri' => ['sicak_is'],
            'gaz_o2' => '20.9',
            'gaz_lel' => '1',
        ]);
        $this->assertNotNull($sicakLel->gazOlcumEngeli());

        // Kapalı alanda CO > 20 ppm ve H2S > 5 ppm engellenir
        $yuksekCo = new IsIzinFormu([
            'izin_turleri' => ['kapali_alan'],
            'gaz_o2' => '20.9',
            'gaz_lel' => '0',
            'gaz_co' => '25',
            'gaz_h2s' => '0',
        ]);
        $this->assertNotNull($yuksekCo->gazOlcumEngeli());

        $yuksekH2s = new IsIzinFormu([
            'izin_turleri' => ['kapali_alan'],
            'gaz_o2' => '20.9',
            'gaz_lel' => '0',
            'gaz_co' => '5',
            'gaz_h2s' => '8',
        ]);
        $this->assertNotNull($yuksekH2s->gazOlcumEngeli());

        // LOTO gereken elektrik/kapalı alan izninde kilit numarası yoksa nihai onay engellenir
        $lotoEksik = IsIzinFormu::create([
            'firma_id' => $this->firma->id,
            'izin_turleri' => ['elektrik'],
            'is_tanimi' => 'Pano bakımı',
            'baslangic_tarihi' => now()->toDateString(),
            'bitis_tarihi' => now()->toDateString(),
            'onay1_ad' => 'Ali Onaycı',
            'onay1_durum' => 'onayladi',
            'onay2_ad' => 'Veli Onaycı',
            'onay2_durum' => 'bekliyor',
            'loto_kilit_no' => null,
            'durum' => 'onay_bekliyor',
        ]);
        $this->assertNotNull($lotoEksik->lotoEngeli());

        Livewire::test(IsIzinSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->call('onayla', $lotoEksik->id, 2);
        $this->assertSame('onay_bekliyor', $lotoEksik->fresh()->durum);

        // Sıcak işte > 24 saatlik vardiya süresi engellenir
        Livewire::test(IsIzinSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('izinTurleri', ['sicak_is'])
            ->set('calismaAlani', 'Kaynak Atölyesi')
            ->set('isDetayi', 'Kaynak çalışması')
            ->set('baslangic', '2026-12-01T08:00')
            ->set('bitis', '2026-12-03T18:00')
            ->callAction('kaydet');

        $this->assertSame(0, IsIzinFormu::where('is_detayi', 'Kaynak çalışması')->count());
    }

    public function test_isg5_ekipman_agir_kusur_vize_ve_ekipnet_pdf(): void
    {
        $ozelNotlar = implode("\n", [
            'EKİPNET: EKP-998877',
            'TÜRKAK Akreditasyon: AB-0123-M',
            'Kusur: Ağır',
            'Exproof: Evet (Ex d IIB T4)',
            'YSC Dolum (4y): 2026-01-15',
        ]);

        $ekipman = IsEkipmani::create([
            'firma_id' => $this->firma->id,
            'kategori' => 'kaldirma_iletme',
            'ekipman_adi' => 'Gezer Köprü Vinç',
            'son_muayene_tarihi' => now()->subMonth()->toDateString(),
            'sonraki_vize_tarihi' => now()->addMonths(11)->toDateString(),
            'sonuc' => 'uygun',
            'ozel_notlar' => $ozelNotlar,
        ]);

        // Ağır kusur giderilmediyse sonuç 'uygun' yazılsa dahi vizeDurumu 'uygun_degil' döner
        $this->assertSame('uygun_degil', $ekipman->vizeDurumu());

        // Periyodik kontrol PDF şablonunda EKİPNET / TÜRKAK / Ağır kusur görünür
        $html = view('pdf.periyodik-kontrol', [
            'firma' => $this->firma,
            'kontrol' => new PeriyodikKontrol(['belge_no' => 'PK-2026-001']),
            'ekipmanlar' => collect([$ekipman]),
            'durumSayilari' => ['gecikti' => 0, 'yaklasan' => 0, 'uygun' => 0, 'uygun_degil' => 1, 'planlanmadi' => 0],
            'sadeceGeciken' => false,
            'imzali' => false,
        ])->render();

        $this->assertStringContainsString('EKP-998877', $html);
        $this->assertStringContainsString('AB-0123-M', $html);
        $this->assertStringContainsString('Ağır', $html);
    }

    public function test_isg2_ozel_grup_6_ay_gece_2_yil_ve_ise_donus_rbac(): void
    {
        // <18 yaş çalışan -> 6 ay periyot
        $genc = Calisan::factory()->for($this->firma)->create([
            'ad_soyad' => 'Genç Çırak',
            'dogum_tarihi' => now()->subYears(17)->toDateString(),
        ]);
        $this->assertSame(6, SaglikGozetimi::ozelGrupPeriyotAyi($genc, 'az_tehlikeli', false)['ay']);

        // Gebe / emziren -> 6 ay periyot
        $gebe = Calisan::factory()->for($this->firma)->create([
            'ad_soyad' => 'Gebe Çalışan',
            'ozel_durum' => 'Gebe çalışan',
        ]);
        $this->assertSame(6, SaglikGozetimi::ozelGrupPeriyotAyi($gebe, 'az_tehlikeli', false)['ay']);

        // Gece çalışması (az tehlikeli 60 ay yerine en fazla 24 ay)
        $normal = Calisan::factory()->for($this->firma)->create([
            'ad_soyad' => 'Gece Operatörü',
            'dogum_tarihi' => now()->subYears(30)->toDateString(),
            'ozel_durum' => null,
        ]);
        $this->assertSame(24, SaglikGozetimi::ozelGrupPeriyotAyi($normal, 'az_tehlikeli', true)['ay']);

        // İşe dönüş belgesi: kısıtlı İGU kullanıcısı tıbbi hekim görüşü ve kaşesi göremez/yazamaz
        $kisitliIgu = User::factory()->kisitli()->create(['unvan' => 'igu_a']);
        $kisitliIgu->sayfaYetkileri()->create(['sayfa_anahtari' => 'ise-donus-belgesi']);
        $this->assertFalse($kisitliIgu->tibbiVeriGorebilirMi());
        $this->firma->update(['user_id' => $kisitliIgu->id]);
        $this->actingAs($kisitliIgu);

        // 10.12.2026: İşe Dönüş Belgesi yalnız İşyeri Hekimi + sahip hesabına açık; kısıtlı İGU sayfayı hiç açamaz.
        $this->assertFalse(IseDonusSayfasi::canAccess());

        // Mülga portör / ağır işler etiketleri güncellenmiş olmalı
        $this->assertStringNotContainsString('Portör Muayenesi', (string) config('isg.saglik.tetkikler.portor.ad'));
        $this->assertStringNotContainsString('Ağır ve Tehlikeli', (string) config('isg.saglik.tetkikler.agir_tehlikeli.ad'));
    }

    public function test_isg3_meslek_hastaligi_sgk_tatil_ve_2028_2030_takvimi(): void
    {
        $tatiller = config('isg.resmi_tatiller', []);
        $this->assertContains('2028-02-26', $tatiller);
        $this->assertContains('2029-02-14', $tatiller);
        $this->assertContains('2030-02-04', $tatiller);

        // 23 Nisan tatilini atlayarak 3 iş günü hesaplanmalı
        $sayfa = Livewire::test(MeslekHastaligiSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('ogrenmeTarihi', '2026-04-21'); // 22 (1), 23 tatil, 24 (2), 27 (3)

        $beklenen = SgkBildirimSayaci::isGunuEkle(Carbon::parse('2026-04-21'), 3)->format('d.m.Y');
        $this->assertSame($beklenen, $sayfa->instance()->bildirimSonTarihiOnizleme());
        $this->assertSame('27.04.2026', $beklenen);
    }

    public function test_isg8_taseron_faaliyet_ve_ortak_kurul_kontrolu(): void
    {
        $taseron = Taseron::create([
            'firma_id' => $this->firma->id,
            'unvan' => 'Alt Yüklenici Ltd.',
            'faaliyet' => 'Çelik konstrüksiyon montajı',
            'sozlesme_baslangic' => now()->subMonths(2)->toDateString(),
            'sozlesme_bitis' => now()->addMonths(8)->toDateString(),
            'aktif' => true,
        ]);
        for ($i = 1; $i <= 15; $i++) {
            $taseron->calisanlar()->create(['ad_soyad' => "Taşeron İşçi $i", 'aktif' => true]);
        }

        // Asıl işveren 40 + taşeron 15 = 55 ≥ 50 ve süre > 6 ay → 6331 m.22/2 ortak kurul zorunlu
        $this->assertTrue($taseron->ortakKurulGerekliMi());

        $html = view('pdf.taseron-koordinasyon', [
            'firma' => $this->firma,
            'taseronlar' => collect([$taseron]),
            'taseron' => $taseron,
            'tarih' => now()->format('d.m.Y'),
            'imzali' => false,
        ])->render();
        $this->assertStringContainsString('Çelik konstrüksiyon montajı', $html);

        $yanit = TaseronKoordinasyonUretici::pdf($this->firma, $taseron, false);
        ob_start();
        $yanit->sendContent();
        $this->assertStringStartsWith('%PDF', ob_get_clean());
    }

    public function test_isg1_uygulamali_sertifika_uzaktan_engeli_ve_egitim_tekrar_tetigi(): void
    {
        $igu = IsgProfesyoneli::factory()->for($this->sahip)->create([
            'tip' => 'igu',
            'ad_soyad' => 'Ahmet Uzman',
            'unvan' => 'A Sınıfı İş Güvenliği Uzmanı',
            'sertifika_no' => 'IGU-A-1234',
        ]);
        $this->firma->update(['igu_id' => $igu->id]);
        $calisan = Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Mehmet Demir']);

        // Yüksekte çalışma gibi uygulamalı eğitim uzaktan sertifikalandırılamaz (Yön. m.12)
        Livewire::test(SertifikaSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('tip', 'yukseklik')
            ->set('sekil', 'uzaktan')
            ->callAction('pdf');
        $this->assertDatabaseCount('sertifikalar', 0);

        // Sertifika PDF: özel eğitici adı yazıldığında firma İGU belge no yanlışlıkla basılmaz; firma İGU'su ile eşleşince sınıf ünvanı + belge no basılır
        $sEslesen = Sertifika::create([
            'firma_id' => $this->firma->id,
            'tip' => 'isg',
            'egitici_igu_dahil' => true,
            'egitici_igu_adi' => 'Ahmet Uzman',
            'katilimcilar' => [['ad_soyad' => 'Mehmet Demir', 'tc' => null, 'gorev' => 'Teknisyen']],
            'konu_icerigi' => ['tip' => 'genel', 'genel_konular' => [], 'saglik_konulari' => [], 'teknik_konular' => []],
        ]);
        $htmlEslesen = view('pdf.sertifika', ['sertifika' => $sEslesen, 'firma' => $this->firma->fresh('igu')])->render();
        $this->assertStringContainsString('A Sınıfı İş Güvenliği Uzmanı', $htmlEslesen);
        $this->assertStringContainsString('IGU-A-1234', $htmlEslesen);
        $this->assertStringContainsString('Ölçme ve Değerlendirme: Uygulandı', $htmlEslesen);

        $sFarkli = Sertifika::create([
            'firma_id' => $this->firma->id,
            'tip' => 'isg',
            'egitici_igu_dahil' => true,
            'egitici_igu_adi' => 'Dış Eğitmen Kemal',
            'katilimcilar' => [['ad_soyad' => 'Mehmet Demir', 'tc' => null, 'gorev' => 'Teknisyen']],
            'konu_icerigi' => ['tip' => 'genel', 'genel_konular' => [], 'saglik_konulari' => [], 'teknik_konular' => []],
        ]);
        $htmlFarkli = view('pdf.sertifika', ['sertifika' => $sFarkli, 'firma' => $this->firma->fresh('igu')])->render();
        $this->assertStringContainsString('Dış Eğitmen Kemal', $htmlFarkli);
        $this->assertStringNotContainsString('IGU-A-1234', $htmlFarkli);

        // Yetkisiz (kısıtlı İGU) kullanıcı ihOnayla() ile işyeri hekimi onayı veremez
        $paket = EgitimPaketi::create(['user_id' => $this->sahip->id, 'ad' => 'Test Paket', 'sinav_soru_sayisi' => 5]);
        $paket->dersler()->create(['sira' => 1, 'baslik' => 'D1', 'video_url' => 'https://youtu.be/abc1DEFG', 'sure_sn' => 120]);
        $atama = EgitimAtamasi::create([
            'egitim_paketi_id' => $paket->id,
            'calisan_id' => $calisan->id,
            'egitim_turu' => 'yenileme',
            'atayan_user_id' => $this->sahip->id,
            'atandi_at' => now(),
            'durum' => 'atandi',
        ]);
        $atama->sinavSonuclari()->create(['deneme_no' => 1, 'puan' => 90, 'gecti' => true, 'cevaplar' => [], 'tamamlandi_at' => now()]);
        $atama->durumuTazele();
        $atama->iguOnayla($this->sahip->id);
        $this->assertSame('ih_onay_bekliyor', $atama->refresh()->durum);

        $kisitliIgu = User::factory()->kisitli()->create(['unvan' => 'igu_a']);
        $atama->ihOnayla($kisitliIgu->id);
        $this->assertSame('ih_onay_bekliyor', $atama->refresh()->durum);
        $this->assertNull($atama->ih_onay_at);

        // EgitimTakibi: iş kazası sonrası (Yön. m.6/4) ve 6 ay+ çalışma arası sonrası (Yön. m.6/5) tekrar eğitimi bayrağı
        // Yukarıdaki sertifikalar da yenileme takibine yansır; eğitim tarihlerini kazadan önceye çek.
        $sEslesen->update(['egitim_tarihleri' => [now()->subMonths(6)->toDateString()]]);
        $sFarkli->update(['egitim_tarihleri' => [now()->subMonths(6)->toDateString()]]);
        $calisan->egitimKayitlari()->create(['tur' => EgitimTakibi::TEMEL_TUR, 'tarih' => now()->subMonths(6)]);
        IsKazasiRaporu::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $calisan->id,
            'kazazede_ad_soyad' => $calisan->ad_soyad,
            'kaza_tarihi' => now()->subDays(10)->toDateString(),
            'kaza_tanimi' => 'El kesisi',
        ]);
        IseDonusBelgesi::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $calisan->id,
            'calisan_ad_soyad' => $calisan->ad_soyad,
            'neden' => 'is_kazasi',
            'uygunluk' => 'uygun',
            'devamsizlik_baslangic' => now()->subDays(200)->toDateString(),
            'devamsizlik_bitis' => now()->subDays(5)->toDateString(),
            'ise_donus_tarihi' => now()->subDays(4)->toDateString(),
        ]);

        $satir = EgitimTakibi::satirlar($this->firma)->firstWhere('calisan.id', $calisan->id);
        $this->assertTrue($satir['tekrar_gerekli']);
        $this->assertStringContainsString('m.6/4', $satir['tekrar_nedeni']);
        $this->assertStringContainsString('m.6/5', $satir['tekrar_nedeni']);
    }

    public function test_ux2_kalici_silme_butonlarinda_wire_confirm_mevcut(): void
    {
        $dosyalar = [
            'ceza-teblig.blade.php',
            'egitim-katilim.blade.php',
            'egitim-sorulari.blade.php',
            'is-kazasi-raporu.blade.php',
            'isbasi-egitim.blade.php',
            'ise-donus-belgesi.blade.php',
            'meslek-hastaligi-bildirimi.blade.php',
            'muayene-formu.blade.php',
            'saglik-gozetimi.blade.php',
            'sertifika-olustur.blade.php',
            'talimat-olustur.blade.php',
            'taseron-yonetimi.blade.php',
            'partials/kurul-uye-yonet.blade.php',
        ];

        foreach ($dosyalar as $dosya) {
            $icerik = file_get_contents(resource_path('views/filament/pages/'.$dosya));
            $this->assertStringContainsString('wire:confirm=', $icerik, "$dosya içinde wire:confirm eksik");
        }
    }
}
