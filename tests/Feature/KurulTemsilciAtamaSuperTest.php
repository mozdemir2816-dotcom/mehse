<?php

namespace Tests\Feature;

use App\Filament\Pages\AtamaYazilari as AtamaSayfasi;
use App\Filament\Pages\CalisanTemsilcisiSecimi as SecimSayfasi;
use App\Filament\Pages\KurulToplantisi as KurulSayfasi;
use App\Models\AcilDurumPlani;
use App\Models\AtamaYazisi;
use App\Models\Calisan;
use App\Models\CalisanTemsilcisiSecimi;
use App\Models\Firma;
use App\Models\KurulToplantisi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\AtamaYazisiWordUretici;
use App\Support\KurulCagriUretici;
use App\Support\KurulToplantisiUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/**
 * İSG Kurulu Toplantısı, Çalışan Temsilcisi Seçimi ve Atama Yazıları
 * Faz 1–3 mevzuat, belge, kapalı döngü ve SaaS UI doğrulama testi.
 */
class KurulTemsilciAtamaSuperTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['rol' => 'sahip', 'name' => 'Test Uzman']);
        $this->actingAs($this->uzman);
    }

    public function test_atama_yazisi_word_destek_esigi_ilkyardim_orani_ve_sha256(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 90,
        ]);
        Calisan::factory()->count(90)->for($firma)->create(['aktif' => true]);
        Calisan::factory()->count(5)->for($firma)->create(['aktif' => false]);

        $sondurme = AtamaYazisi::create([
            'firma_id' => $firma->id,
            'rol_anahtari' => 'sondurme_ekibi',
            'tarih' => today(),
            'uyeler' => [['ad_soyad' => 'Ali Kaya', 'tc' => '11111111111', 'gorev' => 'Operatör', 'bas_uye' => true]],
        ]);
        $ilkyardim = AtamaYazisi::create([
            'firma_id' => $firma->id,
            'rol_anahtari' => 'ilkyardim_ekibi',
            'tarih' => today(),
            'uyeler' => [['ad_soyad' => 'Ayşe Demir', 'tc' => '22222222222', 'gorev' => 'Hemşire', 'bas_uye' => true]],
        ]);
        $kurul = AtamaYazisi::create([
            'firma_id' => $firma->id,
            'rol_anahtari' => 'isg_kurulu',
            'tarih' => today(),
            'uyeler' => [['ad_soyad' => 'Hasan Başkan', 'tc' => '33333333333', 'gorev' => 'İşveren Vekili', 'bas_uye' => true]],
        ]);

        // Çok tehlikeli 90 aktif çalışan: Söndürme 90/30 = 3 kişi (eski ters eşik 2 veriyordu!)
        $sXml = $this->wordXml(AtamaYazisiWordUretici::docx($sondurme));
        $this->assertStringContainsString('Asgari Görevlendirme: 3 kişi', $sXml);
        $this->assertStringContainsString($sondurme->dokuman_no, $sXml);
        $this->assertStringContainsString('SHA-256:', $sXml);

        // Çok tehlikeli 90 aktif çalışan: İlkyardım 90/10 = 9 kişi (md.19)
        $iXml = $this->wordXml(AtamaYazisiWordUretici::docx($ilkyardim));
        $this->assertStringContainsString('Asgari Görevlendirme: 9 kişi', $iXml);

        // İSG Kurulu Word'de bas_uye etiketi 'Ekip Başı' değil 'Başkan' olmalı
        $kXml = $this->wordXml(AtamaYazisiWordUretici::docx($kurul));
        $this->assertStringContainsString('Başkan', $kXml);
    }

    public function test_calisan_temsilcisi_muafiyet_oy_sayisi_tek_temsilci_secimsiz_kayit_ve_adep_baglantisi(): void
    {
        // 6331 m.20/1: 1 çalışan muaf (0), 2-50 arası 1, 51-100 arası 2
        $this->assertSame(0, CalisanTemsilcisiSecimi::zorunluTemsilciSayisi(0));
        $this->assertSame(0, CalisanTemsilcisiSecimi::zorunluTemsilciSayisi(1));
        $this->assertSame(1, CalisanTemsilcisiSecimi::zorunluTemsilciSayisi(2));
        $this->assertSame(2, CalisanTemsilcisiSecimi::zorunluTemsilciSayisi(51));

        $firma = Firma::factory()->for($this->uzman)->create(['calisan_sayisi' => 12]);
        $c = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Zeynep Temsilci', 'gorev' => 'Teknisyen', 'aktif' => true]);

        // Personelden hızlı aday ekle, oy sayısını gir, kazanan seç ve kaydet
        $sayfa = Livewire::test(SecimSayfasi::class, ['firmaId' => $firma->id])
            ->set('seciliAdayCalisanId', $c->id)
            ->call('calisanAdayEkle')
            ->set('adaylar.0.oy', 9)
            ->call('kazananSec', 0)
            ->set('gorevlendirmeTarihi', today()->toDateString())
            ->call('kaydetVeBildir');

        $secim = CalisanTemsilcisiSecimi::where('firma_id', $firma->id)->firstOrFail();
        $adaylar = $secim->adaylarListesi();
        $this->assertSame(9, $adaylar[0]['oy']);
        $this->assertTrue($adaylar[0]['secildi']);
        // 12 çalışanlı işyerinde tek temsilciye BAŞ TEMSİLCİ basılmamalı (6331 m.20/2)
        $this->assertFalse($adaylar[0]['bas_temsilci']);

        // Tutanak PDF: oy sayısı (9), Tebliğ m.8/5, SHA-256 içermeli; BAŞ TEMSİLCİ içermemeli
        $tutanakHtml = view('pdf.calisan-temsilcisi-tutanak', ['secim' => $secim, 'firma' => $firma])->render();
        $this->assertStringContainsString('Tebliğ m.8/5', $tutanakHtml);
        $this->assertStringContainsString('SHA-256:', $tutanakHtml);
        $this->assertStringContainsString('>9<', $tutanakHtml);
        $this->assertStringNotContainsString('BAŞ TEMSİLCİ', $tutanakHtml);

        // Oy Pusulası PDF: MEHSE antet 16 kez değil yalnız 1 kez basılmalı
        $pusulaHtml = view('pdf.calisan-temsilcisi-oy-pusulasi', ['secim' => $secim, 'firma' => $firma])->render();
        $this->assertSame(1, substr_count($pusulaHtml, 'border-bottom:1.5px solid #0f294a'));

        // ADEP PDF imza bloğu seçilen temsilcinin adını gerçek metottan (secilenAdaylar) çekmeli
        $plan = AcilDurumPlani::firmaIcin($firma);
        $adepHtml = view('pdf.acil-durum-plani', [
            'plan' => $plan->fresh('firma'),
            'firma' => $firma->fresh(),
            'hakkinda' => config('isg.acil_durum.hakkinda'),
        ])->render();
        $this->assertStringContainsString('Zeynep Temsilci', $adepHtml);

        // Tek tıkla İSG Kuruluna aktar
        $sayfa->call('kurulaAktar');
        $this->assertTrue(
            $firma->kurulUyeleri()->where('rol', 'calisan_temsilcisi')->where('ad_soyad', 'Zeynep Temsilci')->exists()
        );

        // Seçimsiz atama artık veritabanına (CalisanTemsilcisiSecimi + AtamaYazisi) kaydedilmeli
        $firma2 = Firma::factory()->for($this->uzman)->create(['calisan_sayisi' => 8]);
        Livewire::test(SecimSayfasi::class, ['firmaId' => $firma2->id])
            ->callAction('secimsizAtama', [
                'atanan_ad_soyad' => 'Murat Atanan',
                'atanan_tc' => '12345678901',
                'atanan_unvan' => 'Usta',
                'atama_tarihi' => today()->toDateString(),
                'gerekce' => 'Aday çıkmaması nedeniyle işveren ataması',
            ]);

        $this->assertSame('Murat Atanan', CalisanTemsilcisiSecimi::where('firma_id', $firma2->id)->firstOrFail()->secilenAday()['ad_soyad']);
        $this->assertTrue(AtamaYazisi::where('firma_id', $firma2->id)->where('rol_anahtari', 'calisan_temsilcisi')->exists());
    }

    public function test_kurul_nisap_kilit_toplu_dof_cift_yonlu_senkron_ve_ycp(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 80,
        ]);

        // Başkan katılmadıysa (diğer 3 üye katılsa bile) nisap sağlanmaz (Yön. m.9/1-c)
        $baskansiz = KurulToplantisi::create([
            'firma_id' => $firma->id,
            'tarih' => today(),
            'durum' => 'taslak',
            'katilimcilar' => [
                ['ad_soyad' => 'Başkan Ali', 'rol' => 'baskan', 'katildi' => false],
                ['ad_soyad' => 'Uzman Veli', 'rol' => 'sekreter', 'katildi' => true],
                ['ad_soyad' => 'Hekim Ayşe', 'rol' => 'hekim', 'katildi' => true],
                ['ad_soyad' => 'Temsilci Can', 'rol' => 'calisan_temsilcisi', 'katildi' => true],
            ],
        ]);
        $this->assertStringStartsWith('KRL-', $baskansiz->belge_no);
        $this->assertSame(64, strlen($baskansiz->belgeHash()));
        $this->assertFalse($baskansiz->nisapSaglandiMi());

        // Başkan + 2 kurul üyesi katıldı (3/4), 4 misafir (rol=null) katılmadı -> nisap SAĞLANIR
        $yil = now()->year;
        $tarih = Carbon::create($yil, 6, 15);
        $yp = YillikPlan::firmaYilIcin($firma, $yil);

        $toplanti = KurulToplantisi::create([
            'firma_id' => $firma->id,
            'toplanti_no' => $yil.'/2',
            'tarih' => $tarih,
            'durum' => 'taslak',
            'katilimcilar' => [
                ['ad_soyad' => 'Başkan Ali', 'rol' => 'baskan', 'katildi' => true],
                ['ad_soyad' => 'Uzman Veli', 'rol' => 'sekreter', 'katildi' => true],
                ['ad_soyad' => 'Hekim Ayşe', 'rol' => 'hekim', 'katildi' => true],
                ['ad_soyad' => 'Temsilci Can', 'rol' => 'calisan_temsilcisi', 'katildi' => false],
                ['ad_soyad' => 'Misafir 1', 'rol' => null, 'katildi' => false],
                ['ad_soyad' => 'Misafir 2', 'rol' => null, 'katildi' => false],
                ['ad_soyad' => 'Misafir 3', 'rol' => null, 'katildi' => false],
                ['ad_soyad' => 'Misafir 4', 'rol' => null, 'katildi' => false],
            ],
            'gundem' => ['KKD denetimi'],
            'kararlar' => [
                ['gundem_maddesi' => 'KKD denetimi', 'karar_metni' => 'Baret stoğu yenilenecek', 'sorumlu' => 'Satın Alma', 'termin' => $tarih->copy()->addDays(15)->toDateString(), 'durum' => 'beklemede'],
                ['gundem_maddesi' => 'KKD denetimi', 'karar_metni' => 'Gözlük dağıtımı yapılacak', 'sorumlu' => 'Şef', 'termin' => $tarih->copy()->addDays(10)->toDateString(), 'durum' => 'devam_ediyor'],
            ],
        ]);
        $this->assertTrue($toplanti->nisapSaglandiMi());

        // Toplu DÖF aktarımı + çift yönlü kapanış senkronu
        $sayfa = Livewire::test(KurulSayfasi::class, ['firmaId' => $firma->id])
            ->call('toplantiSec', $toplanti->id)
            ->call('tumKararlariDofAktar');

        $this->assertSame(2, SahaBulgusu::where('firma_id', $firma->id)->count());

        // 1. karar tamamlandi: kapanış fotoğrafı yoksa DÖF açık kalır (500 vermez), fotoğraf varsa kapanır
        $bulguId = $toplanti->fresh()->kararlar[0]['bulgu_id'];
        $sayfa->call('kararDurumGuncelle', 0, 'tamamlandi')->assertNotified('Karar tamamlandı, bağlı DÖF açık kaldı');
        $this->assertSame('acik', SahaBulgusu::findOrFail($bulguId)->durum);

        $sayfa->call('kararDurumGuncelle', 0, 'beklemede');
        SahaBulgusu::whereKey($bulguId)->update(['kapanis_kaniti_dosya' => 'saha-bulgulari/kanit.jpg']);
        $sayfa->call('kararDurumGuncelle', 0, 'tamamlandi');
        $bulgu = SahaBulgusu::findOrFail($bulguId);
        $this->assertSame('kapandi', $bulgu->durum);
        $this->assertNotNull($bulgu->closed_by);

        // Kapanmış DÖF'ün kararı geri alınsa da DÖF değişmez (hata da vermez)
        $sayfa->call('kararDurumGuncelle', 0, 'beklemede');
        $this->assertSame('kapandi', SahaBulgusu::findOrFail($bulguId)->durum);

        // Toplantıyı tamamla -> YÇP 6. ay (indeks 5) otomatik tamamlandi + kilitli tutanakta katilimToggle engellenmeli
        $toplanti->update(['durum' => 'tamamlandi']);
        $sayfa->call('toplantiSec', $toplanti->id)
            ->call('katilimToggle', 0)
            ->call('hazirGundemEkle', 'Kilitli toplantıya eklenemez');

        $guncel = $toplanti->fresh();
        $this->assertTrue($guncel->katilimcilar[0]['katildi']);
        $this->assertNotContains('Kilitli toplantıya eklenemez', $guncel->gundem);

        // 48 saatten az çağrıda dürüst Md.9 uyarısı basılmalı
        $cagriVeri = KurulCagriUretici::veri($guncel, ['cagri_tarihi' => $tarih->toDateString()]);
        $this->assertFalse($cagriVeri['sure_yeterli']);
        $this->assertStringContainsString('48 saatten az önce', implode(' ', $cagriVeri['notlar']));

        // Word çıktısı nisap + ilan kutusu + SHA-256 içermeli
        $kurulWordXml = $this->wordXml(KurulToplantisiUretici::word($guncel));
        $this->assertStringContainsString('Kararların İşyerinde İlanı', $kurulWordXml);
        $this->assertStringContainsString('SHA-256:', $kurulWordXml);

        // Tek tıkla sonraki dönem planlama (Çok Tehlikeli -> 1 ay periyot)
        $sayfa->call('sonrakiToplantiyiHizliPlanla');
        $this->assertSame(3, KurulToplantisi::where('firma_id', $firma->id)->count());

        // YÇP senkron doğrulama (tamamlandi kayıt üzerinden)
        $sayfa2 = Livewire::test(KurulSayfasi::class, ['firmaId' => $firma->id]);
        $tTaslak = KurulToplantisi::create([
            'firma_id' => $firma->id,
            'tarih' => $tarih,
            'durum' => 'taslak',
            'katilimcilar' => [
                ['ad_soyad' => 'Başkan Ali', 'rol' => 'baskan', 'katildi' => true],
                ['ad_soyad' => 'Uzman Veli', 'rol' => 'sekreter', 'katildi' => true],
            ],
        ]);
        $firma->update(['calisan_sayisi' => 30]); // zorunlu üye engeli olmadan tamamlanabilsin
        $sayfa2->call('toplantiSec', $tTaslak->id)->set('durum', 'tamamlandi')->call('toplantiBilgileriniKaydet');
        $kurulSatiri = collect($yp->fresh()->faaliyetler ?? [])
            ->first(fn ($s) => str_contains(mb_strtolower((string) ($s['faaliyet'] ?? ''), 'UTF-8'), 'kurul'));
        $this->assertNotNull($kurulSatiri);
        $this->assertSame('tamamlandi', $kurulSatiri['aylar'][5] ?? null);
    }

    public function test_atama_yazilari_firma_degisimi_sizinti_pasif_filtre_ve_adep_koordinator(): void
    {
        $firmaA = Firma::factory()->for($this->uzman)->create(['unvan' => 'Firma A']);
        $firmaB = Firma::factory()->for($this->uzman)->create(['unvan' => 'Firma B']);
        $aktif = Calisan::factory()->for($firmaA)->create(['ad_soyad' => 'Aktif Personel', 'aktif' => true]);
        Calisan::factory()->for($firmaA)->create(['ad_soyad' => 'Ayrılan Personel', 'aktif' => false]);
        $adepA = AcilDurumPlani::firmaIcin($firmaA);

        $sayfa = Livewire::test(AtamaSayfasi::class, ['firmaId' => $firmaA->id])
            ->set('rolAnahtari', 'acil_durum_koordinatoru')
            ->set('tekAdSoyad', $aktif->ad_soyad)
            ->callAction('kaydet');

        // Pasif çalışan listede olmamalı
        $this->assertNotContains('Ayrılan Personel', $sayfa->instance()->calisanlar->pluck('ad_soyad')->all());

        // Acil Durum Koordinatörü ataması ADEP uygulama['koordinator_ad'] alanına senkronlanmalı
        $this->assertSame('Aktif Personel', $adepA->fresh()->uygulama['koordinator_ad'] ?? null);

        // Firma değiştirince eski firmanın çalışanı formdan temizlenmeli (sızıntı yok)
        $sayfa->set('firmaId', $firmaB->id)->assertSet('tekAdSoyad', null);

        // Atama PDF çıktısı yasal dayanak + Tebliğ/Tebellüğ + SHA-256 içermeli
        $kayit = AtamaYazisi::where('firma_id', $firmaA->id)->latest('id')->firstOrFail();
        $pdfHtml = view('pdf.atama-yazisi', ['kayit' => $kayit, 'firma' => $firmaA, 'rol' => $kayit->rol()])->render();
        foreach (['Yasal Dayanak ve Görev Kapsamı', 'Tebliğ Eden', 'Tebellüğ Eden', 'SHA-256:'] as $parca) {
            $this->assertStringContainsString($parca, $pdfHtml);
        }
    }

    private function wordXml($streamedResponse): string
    {
        ob_start();
        $streamedResponse->sendContent();
        $bytes = ob_get_clean();

        $yol = tempnam(sys_get_temp_dir(), 'kta-test').'.docx';
        file_put_contents($yol, $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($yol) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($yol);

        return $xml;
    }
}
