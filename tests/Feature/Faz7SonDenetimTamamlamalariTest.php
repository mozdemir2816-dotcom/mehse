<?php

namespace Tests\Feature;

use App\Filament\Pages\AcilDurumKrokisi;
use App\Filament\Pages\IsKazasiRaporu;
use App\Filament\Pages\OlayKomuta360;
use App\Filament\Pages\OnayliDefterNushalari;
use App\Filament\Pages\SaglikGozetimi;
use App\Filament\Pages\TespitOneriDefteri;
use App\Filament\Pages\ZiyaretciYonetimi;
use App\Models\AcilDurumPlani;
use App\Models\ArsivDosya;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\KimyasalUrun;
use App\Models\KurulToplantisi;
use App\Models\MuayeneFormu;
use App\Models\OnayliDefterNushasi;
use App\Models\RamakKalaBildirimi;
use App\Models\SaglikGozetimi as SaglikGozetimiModel;
use App\Models\Teblig;
use App\Models\TespitOneriDefteri as TespitOneriDefteriModel;
use App\Models\User;
use App\Models\Ziyaretci;
use App\Support\AcilDurumPlaniUretici;
use App\Support\EgitimSinavKagidiUretici;
use App\Support\KimyasalKatalogVerisi;
use App\Support\KurulUyeleri;
use App\Support\YillikEgitimPlanlayici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class Faz7SonDenetimTamamlamalariTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Faz 7 Final Mevzuat Sanayi A.Ş.',
            'tehlike_sinifi' => 'tehlikeli',
            'calisan_sayisi' => 60,
        ]);
    }

    public function test_kurul_karari_periyodu_yep_bolum4_saat_ve_ydr_imza_belge_no(): void
    {
        // 1) Kurul kararı yokken m.9/1-a uyarısı görünür, kurul kararı girilince 'Kurul kararlı' olur
        $this->assertStringContainsString('m.9/1-a', KurulUyeleri::periyotEtiketi($this->firma));

        KurulToplantisi::create([
            'firma_id' => $this->firma->id,
            'toplanti_no' => 'KRL-2026-01',
            'tarih' => now()->subMonth(),
            'durum' => 'tamamlandi',
            'notlar' => 'Kurul toplantı periyodu oybirliği ile 2 ayda bir olarak kararlaştırıldı.',
        ]);
        $this->assertStringContainsString('Kurul kararlı', KurulUyeleri::periyotEtiketi($this->firma->fresh()));

        // 2) YEP Bölüm 4 asgari saat (Tehlikeli: ≥3 saat) eksikse uyarı üretir
        $ozet = YillikEgitimPlanlayici::ozet([
            ['kategori' => 'genel', 'konu' => 'Genel', 'yontem' => 'yuz_yuze', 'online_saat' => 0, 'yuz_yuze_saat' => 4],
            ['kategori' => 'saglik', 'konu' => 'Sağlık', 'yontem' => 'yuz_yuze', 'online_saat' => 0, 'yuz_yuze_saat' => 4],
            ['kategori' => 'teknik', 'konu' => 'Teknik', 'yontem' => 'yuz_yuze', 'online_saat' => 0, 'yuz_yuze_saat' => 4],
            ['kategori' => 'ise_ozgu', 'konu' => 'İşyerine Özgü', 'yontem' => 'yuz_yuze', 'online_saat' => 0, 'yuz_yuze_saat' => 1],
        ], $this->firma);
        $this->assertTrue(collect($ozet['uyarilar'])->contains(fn ($u) => str_contains($u, '4. Bölüm')));

        // 3) Yıllık plan imza şablonu işveren kaşesi / belge no alanlarını destekler
        $html = view('pdf.partials.yillik-plan-imza', [
            'firma' => $this->firma,
            'imzali' => true,
        ])->render();
        $this->assertStringContainsString('İşveren / İşveren Vekili', $html);
    }

    public function test_adep_revizyon_arsivi_coklu_kroki_defter_teblig_ve_seri_kopukluk(): void
    {
        Storage::fake('public');
        Mail::fake();

        // 1) ADEP PDF üretilince 'adep_revizyon' olarak kalıcı arşivlenir
        $adep = AcilDurumPlani::create([
            'firma_id' => $this->firma->id,
            'dokuman_no' => 'ADEP-2026-07',
            'rapor_tarihi' => now(),
            'gecerlilik_tarihi' => now()->addYears(4),
        ]);
        $pdf = AcilDurumPlaniUretici::pdf($adep);
        ob_start();
        $pdf->sendContent();
        $this->assertStringStartsWith('%PDF', ob_get_clean());
        $this->assertDatabaseHas('arsiv_dosyalari', [
            'firma_id' => $this->firma->id,
            'kategori' => 'adep_revizyon',
        ]);

        // 2) Ek kat/bina tahliye krokisi arşivlenebilir (ADHY m.12/3)
        Livewire::test(AcilDurumKrokisi::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('ekKatKrokisi', [
                'kat_bina' => '2. Kat İdari Bina',
                'dosya' => UploadedFile::fake()->createWithContent('kat2.pdf', '%PDF-1.4 test'),
            ])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('arsiv_dosyalari', [
            'firma_id' => $this->firma->id,
            'kategori' => 'tahliye_krokisi',
        ]);

        // 3) Tespit ve Öneri Defterinden doğrudan SHA-256 Resmi Tebliğ gönderilir
        TespitOneriDefteriModel::create([
            'firma_id' => $this->firma->id,
            'maddeler' => [[
                'tespit' => 'Yüksekte çalışmada korkuluk eksik',
                'oneri' => 'Korkuluk takılmadan çalışma durdurulmalıdır',
                'hayati_tehlike' => true,
            ]],
        ]);
        Livewire::test(TespitOneriDefteri::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('resmiTebligGonder')
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('tebligler', [
            'company_id' => $this->firma->id,
            'category' => 'HAYATI_TEHLIKE',
            'status' => 'SENT',
        ]);

        // 4) Onaylı Defter ardışık nüsha seri kopukluğu (1, 2, 4 → 3 eksik) yakalanır
        foreach ([1, 2, 4] as $no) {
            OnayliDefterNushasi::create([
                'firma_id' => $this->firma->id,
                'defter_turu' => 'tespit_oneri',
                'nusha_no' => $no,
                'onay_tarihi' => now(),
                'dosya_adi' => "nusha-{$no}.pdf",
                'dosya_yolu' => "onayli-defter/nusha-{$no}.pdf",
            ]);
        }
        $sayfa = Livewire::test(OnayliDefterNushalari::class)->set('firmaId', $this->firma->id);
        $kopukluk = $sayfa->instance()->seriKopukluklari;
        $this->assertNotEmpty($kopukluk);
        $this->assertContains(3, array_values($kopukluk)[0]);
    }

    public function test_qr_ramak_kala_public_takip_ekrani_ve_olay_komuta_360(): void
    {
        $rk = RamakKalaBildirimi::create([
            'company_id' => $this->firma->id,
            'bolum' => 'Üretim Hattı 1',
            'bildirim_turu' => 'ramak_kala',
            'aciklama' => 'Zeminde yağ sızıntısı fark edildi',
            'anonim' => true,
            'bildiren_ad' => 'Gizli İsim',
            'status' => RamakKalaBildirimi::STATUS_IN_REVIEW,
        ]);

        // Public takip ekranı HTTP 200 döner, durumu gösterir, kimliği sızdırmaz
        $this->get(route('qr.bildir.takip', ['takipNo' => $rk->takip_no]))
            ->assertOk()
            ->assertSee($rk->takip_no)
            ->assertSee('Üretim Hattı 1')
            ->assertDontSee('Gizli İsim');

        // Olay Komuta 360° QR Ramak Kala kaydını olay listesine dahil eder
        $komuta = Livewire::test(OlayKomuta360::class)->set('firmaId', $this->firma->id);
        $this->assertTrue($komuta->instance()->firmaOlaylari->contains(fn ($o) => $o->belge_no === $rk->takip_no));
    }

    public function test_kimyasal_ayni_depo_kkdik_ptw_kazi_ruzgar_ve_ziyaretci_cikis_iade(): void
    {
        // 1) Aynı depodaki uyumsuz kimyasallar [AYNI DEPO] önekiyle işaretlenir
        $asit = KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Tuz Ruhu',
            'ghs' => ['ghs05'],
            'depolama' => 'Ana Kimyasal Dolabı',
            'aktif' => true,
        ]);
        $baz = KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Sodyum Hidroksit',
            'ghs' => ['ghs05'],
            'depolama' => 'Ana Kimyasal Dolabı',
            'aktif' => true,
        ]);
        $uyumsuzluk = KimyasalKatalogVerisi::depolamaUyumsuzluklari(collect([$asit, $baz]));
        $this->assertTrue(collect($uyumsuzluk)->contains(fn ($u) => str_contains($u['baslik'], '[AYNI DEPO]')));

        // 2) KKDİK Ek-2 16 bölüm + KDU kontrolü
        $tamMetin = implode("\n", array_map(fn ($i) => "BÖLÜM {$i}: Detay", range(1, 16)))."\nKDU Sertifika No: KDU-01-2026";
        $kkdik = KimyasalKatalogVerisi::kkdikEk2Kontrol($tamMetin);
        $this->assertTrue($kkdik['tam_mi']);
        $this->assertSame(16, $kkdik['mevcut_bolum']);

        // 3) PTW yüksekte rüzgâr/ankraj ve kazı ≥1,5 m iksa maddeleri katalogda mevcut
        $ptwOnlemler = collect(config('isg.is_izin.guvenlik_onlemleri', []))->pluck('madde');
        $this->assertTrue($ptwOnlemler->contains(fn ($m) => str_contains($m, '≤38 km/sa')));
        $this->assertTrue($ptwOnlemler->contains(fn ($m) => str_contains($m, '≥1,5 m')));

        // 4) Ziyaretçi maskeli TC & çıkışta KKD/Kart iade kaydı
        $maskeli = ZiyaretciYonetimi::maskeliKimlikEkle(null, '10000000146 / 34 ABC 123');
        $this->assertStringContainsString('100*****146', (string) $maskeli);
        $this->assertStringNotContainsString('10000000146', (string) $maskeli);

        $z = Ziyaretci::create([
            'firma_id' => $this->firma->id,
            'ad_soyad' => 'Ziyaretçi Test',
            'giris_zamani' => now()->subHour(),
            'gecerlilik_baslangic' => now()->subHour(),
            'gecerlilik_bitis' => now()->addHours(2),
            'verilen_kkd' => 'Baret + Yelek',
        ]);
        Livewire::test(ZiyaretciYonetimi::class)
            ->set('firmaId', $this->firma->id)
            ->call('cikis', $z->id);
        $this->assertStringContainsString('Çıkış KKD/Kart İadesi: Alındı', (string) $z->fresh()->notlar);
    }

    public function test_sinav_cesitlendirme_katman1_tekillestirme_ve_kaza_sgk_donus_egitimi(): void
    {
        Storage::fake('public');

        // 1) Sınav kâğıdı 20 soruluk havuzdan 10 çeşitlendirilmiş soru seçer
        $this->assertGreaterThanOrEqual(20, count(EgitimSinavKagidiUretici::sorular()));
        $s1 = EgitimSinavKagidiUretici::soruSec($this->firma, '2026-01-10', 'Ön Test', 10);
        $s2 = EgitimSinavKagidiUretici::soruSec($this->firma, '2026-06-15', 'Son Test', 10);
        $this->assertCount(10, $s1);
        $this->assertNotSame(array_column($s1, 'soru'), array_column($s2, 'soru'));

        // 2) Katman 1 sağlık listesi aynı kişi + tarih kaydını çiftlemez
        $tarih = now()->subDays(5)->toDateString();
        MuayeneFormu::create([
            'firma_id' => $this->firma->id,
            'calisan_ad_soyad' => 'Ayşe Tekil',
            'muayene_tarihi' => $tarih,
            'onerilen_kontrol_tarihi' => now()->addYear()->toDateString(),
            'sonuc_kanaati' => 'uygun',
        ]);
        SaglikGozetimiModel::create([
            'firma_id' => $this->firma->id,
            'satirlar' => [[
                'calisan_adi' => 'Ayşe Tekil',
                'tarih' => $tarih,
                'sonraki_tarih' => now()->addYear()->toDateString(),
                'sonuc' => 'uygun',
                'tetkik_turu' => 'periyodik',
            ]],
        ]);
        $saglikSayfa = Livewire::test(SaglikGozetimi::class)->set('firmaId', $this->firma->id);
        $ayseSatirSayisi = $saglikSayfa->instance()->genelTakipSatirlari->where('ad_soyad', 'Ayşe Tekil')->count();
        $this->assertSame(1, $ayseSatirSayisi);

        // 3) İş kazası e-SGK protokol no + alındı PDF arşivi ve İşe Dönüş Eğitimi → EgitimKatilim kaydı
        Livewire::test(IsKazasiRaporu::class)
            ->set('firmaId', $this->firma->id)
            ->set('kazazedeAdSoyad', 'Hasan Kazazede')
            ->set('kazaTanimi', 'El kesilmesi')
            ->callAction('sgkAlindiYukle', [
                'protokol_no' => '2026-SGK-998877',
                'bildirim_tarihi' => now()->toDateString(),
                'alindi_pdf' => UploadedFile::fake()->createWithContent('sgk-alindi.pdf', '%PDF-1.4 ok'),
            ])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('arsiv_dosyalari', [
            'firma_id' => $this->firma->id,
            'kategori' => 'sgk_bildirim',
        ]);

        Livewire::test(IsKazasiRaporu::class)
            ->set('firmaId', $this->firma->id)
            ->set('kazazedeAdSoyad', 'Hasan Kazazede')
            ->set('kazaTanimi', 'El kesilmesi')
            ->callAction('donusEgitimiPdf', [
                'egitim_tarihi' => now()->toDateString(),
                'ise_donus_tarihi' => now()->toDateString(),
            ])
            ->assertFileDownloaded();

        $this->assertSame(1, EgitimKatilim::where('firma_id', $this->firma->id)->count());
    }
}
