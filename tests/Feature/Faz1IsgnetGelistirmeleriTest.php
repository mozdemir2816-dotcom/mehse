<?php

namespace Tests\Feature;

use App\Filament\Pages\KurulToplantisi as KurulSayfasi;
use App\Filament\Pages\Mevzuat as MevzuatSayfasi;
use App\Filament\Pages\SaglikGuvenlikPlani as SgpSayfasi;
use App\Filament\Pages\ToolboxKonusmalari as ToolboxSayfasi;
use App\Models\Firma;
use App\Models\KurulToplantisi;
use App\Models\KurulUyesi;
use App\Models\SaglikGuvenlikPlani;
use App\Models\User;
use App\Support\EgitimIcerikOlusturucu;
use App\Support\KurulToplantisiUretici;
use App\Support\MevzuatMaddeRehberi;
use App\Support\SaglikGuvenlikPlaniUretici;
use App\Support\ToolboxKartlari;
use App\Support\UcluSahaPaketi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class Faz1IsgnetGelistirmeleriTest extends TestCase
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
            'unvan' => 'Örnek Şantiye Yapı A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '41.00.01',
            'calisan_sayisi' => 35,
        ]);
    }

    public function test_faz1_1_kurul_muhalefet_serhi_surum_gecmisi_ve_pdf_word_ciktisi(): void
    {
        // Zorunlu kurul üyelerini tanımla ki toplantı "tamamlandi" yapılabilsin
        foreach (['baskan', 'igu', 'isyeri_hekimi', 'ik', 'calisan_temsilcisi'] as $rol) {
            KurulUyesi::create([
                'firma_id' => $this->firma->id,
                'rol' => $rol,
                'ad_soyad' => strtoupper($rol).' Üye',
                'gorev' => $rol,
                'aktif' => true,
            ]);
        }

        $toplanti = KurulToplantisi::create([
            'firma_id' => $this->firma->id,
            'toplanti_no' => '2026/1',
            'belge_no' => 'KRL-001',
            'revizyon_no' => '00',
            'tarih' => now()->toDateString(),
            'tur' => 'olagan',
            'durum' => 'taslak',
            'katilimcilar' => [
                ['ad_soyad' => 'IGU Üye', 'gorev' => 'İGU', 'rol' => 'igu', 'katildi' => true],
                ['ad_soyad' => 'BASKAN Üye', 'gorev' => 'İşveren', 'rol' => 'baskan', 'katildi' => true],
            ],
            'gundem' => ['Yüksekte çalışma önlemleri'],
            'kararlar' => [['gundem_maddesi' => 'Yüksekte çalışma önlemleri', 'karar_metni' => 'Korkuluk yapılacak', 'durum' => 'beklemede']],
        ]);

        // 1) Muhalefet şerhi ekle ve tutanağı tamamlandı (kesinleştirilmiş) yap
        $sayfa = Livewire::test(KurulSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->call('toplantiSec', $toplanti->id)
            ->set('yeniSerhUye', 'IGU Üye')
            ->set('yeniSerhKararNo', 'Karar #1')
            ->set('yeniSerhMetni', 'Asansör boşlukları derhal kapatılmadan katta çalışmaya devam edilmemesi şerhidir.')
            ->call('serhEkle')
            ->set('durum', 'tamamlandi')
            ->call('toplantiBilgileriniKaydet');

        $toplanti->refresh();
        $this->assertCount(1, $toplanti->serhler);
        $this->assertSame('IGU Üye', $toplanti->serhler[0]['uye_ad']);
        $this->assertCount(1, $toplanti->surum_gecmisi);
        $this->assertSame('kesinlestirme', $toplanti->surum_gecmisi[0]['tur']);
        $this->assertNotEmpty($toplanti->surum_gecmisi[0]['ozet_hash']);

        // 2) PDF ve Word çıktısında Muhalefet Şerhleri görünür
        $html = view('pdf.kurul-toplantisi', ['toplanti' => $toplanti, 'firma' => $this->firma])->render();
        $this->assertStringContainsString('Muhalefet Şerhleri', $html);
        $this->assertStringContainsString('Asansör boşlukları derhal kapatılmadan', $html);

        $word = KurulToplantisiUretici::word($toplanti);
        ob_start();
        $word->sendContent();
        $this->assertStringStartsWith('PK', ob_get_clean(), 'Word (.docx) geçerli zip/docx çıktısı olmalı');

        // 3) Kilitli toplantıda şerh silinemez; Revizyona Aç revizyon numarasını 00 → 01 artırır ve sürüm geçmişine yazar
        $sayfa->call('serhSil', 0);
        $this->assertCount(1, $toplanti->fresh()->serhler, 'Kilitli tutanaktaki şerh silinememeli');

        $sayfa->call('revizyonaAc', $toplanti->id, 'Ek madde eklenecek');
        $toplanti->refresh();
        $this->assertSame('taslak', $toplanti->durum);
        $this->assertSame('01', $toplanti->revizyon_no);
        $this->assertCount(2, $toplanti->surum_gecmisi);
        $this->assertSame('revizyona_acma', $toplanti->surum_gecmisi[1]['tur']);
    }

    public function test_faz1_2_sgp_kalici_kayit_revizyon_alt_isveren_pdf_ve_word(): void
    {
        $sayfa = Livewire::test(SgpSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('projeAdi', 'Nilüfer Konut Projesi')
            ->set('isinSahibi', 'Nilüfer Yatırım A.Ş.')
            ->set('yapiDenetimFirmasi', 'Bursa Yapı Denetim Ltd.')
            ->set('tahminiSureGun', 120)
            ->set('azamiCalisan', 35)
            ->set('hazirlikKoordinatoruAdi', 'Mehmet Özdemir')
            ->set('uygulamaKoordinatoruAdi', 'Mehmet Özdemir')
            ->set('yeniAltUnvan', 'Alfa Kalıp Taşeron Ltd.')
            ->set('yeniAltSgk', '1234567890')
            ->set('yeniAltIs', 'Kaba inşaat kalıp ve demir')
            ->set('yeniAltIgu', 'Ali Uzman')
            ->call('altIsverenEkle')
            ->set('yeniKendiAd', 'Hasan Usta')
            ->set('yeniKendiTc', '11111111111')
            ->set('yeniKendiIs', 'Özel mermer işçiliği')
            ->call('kendiNaminaEkle')
            ->call('kaydet', false)
            ->assertNotified();

        $sgp = SaglikGuvenlikPlani::where('firma_id', $this->firma->id)->firstOrFail();
        $this->assertSame('Nilüfer Konut Projesi', $sgp->proje_adi);
        $this->assertSame('Bursa Yapı Denetim Ltd.', $sgp->yapi_denetim_firmasi);
        $this->assertTrue($sgp->ek3_zorunlu);
        $this->assertCount(1, $sgp->alt_isverenler);
        $this->assertCount(1, $sgp->kendi_namina_calisanlar);

        // Yeni revizyon kaydet: 00 → 01
        $sayfa->call('kaydet', true);
        $this->assertSame('00', $sgp->fresh()->revizyon_no);
        $this->assertSame('arsiv', $sgp->fresh()->durum);
        $yeni = SaglikGuvenlikPlani::where('firma_id', $this->firma->id)->latest('id')->firstOrFail();
        $this->assertSame('01', $yeni->revizyon_no);
        $this->assertSame($sgp->dokuman_no, $yeni->dokuman_no);

        // Arşiv revizyonu "Kaydet" ile değiştirilemez
        $sayfa->call('kayitYukle', $sgp->id)->set('projeAdi', 'DEGISTI')->call('kaydet', false);
        $this->assertSame('Nilüfer Konut Projesi', $sgp->fresh()->proje_adi);

        // PDF & Word çıktısı sorunsuz üretilir
        $pdfYanit = SaglikGuvenlikPlaniUretici::kayittanPdf($sgp->fresh());
        ob_start();
        $pdfYanit->sendContent();
        $this->assertStringStartsWith('%PDF', ob_get_clean());

        $wordYanit = SaglikGuvenlikPlaniUretici::kayittanWord($sgp->fresh());
        ob_start();
        $wordYanit->sendContent();
        $this->assertStringStartsWith('PK', ob_get_clean());
    }

    public function test_faz1_3_uclu_saha_paketi_ve_100_ustu_toolbox_kutuphanesi(): void
    {
        $kartlar = ToolboxKartlari::liste();
        $this->assertGreaterThanOrEqual(100, count($kartlar), 'En az 100 hazır ToolBox kartı olmalı');

        $ozelBasliklar = EgitimIcerikOlusturucu::basliklar();
        $this->assertGreaterThanOrEqual(35, count($ozelBasliklar), 'En az 35 eğitim başlığı olmalı');

        $paketler = UcluSahaPaketi::konular();
        $this->assertCount(35, $paketler, 'Tam 35 konuluk 3lü saha paketi olmalı');

        // Her 3'lü paket anahtarının eğitim başlığı ve toolbox kartı geçerli olmalı
        foreach ($paketler as $k => $p) {
            $this->assertArrayHasKey($p['egitim_baslik'], $ozelBasliklar, "{$k} egitim_baslik eksik");
            $this->assertArrayHasKey($p['toolbox'], $kartlar, "{$k} toolbox kartı eksik");
        }

        // ZIP indirimi 3 PDF dosyası üretir (Eğitim + Talimat + ToolBox)
        $zipYanit = UcluSahaPaketi::zipIndir('insaat_bosluklar', $this->firma);
        $this->assertNotNull($zipYanit);
        ob_start();
        $zipYanit->sendContent();
        $icerik = (string) ob_get_clean();
        $this->assertStringStartsWith('PK', $icerik);

        $tmp = tempnam(sys_get_temp_dir(), 'test-uclu').'.zip';
        file_put_contents($tmp, $icerik);
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($tmp) === true);
            $this->assertSame(3, $zip->numFiles, '3lü paket ZIP içinde 3 PDF olmalı');
            $zip->close();
        } finally {
            @unlink($tmp);
        }

        // Toolbox sayfası arama ve kategori filtresiyle çalışır
        Livewire::test(ToolboxSayfasi::class)
            ->assertSee('3\'lü Saha Paketi', false)
            ->set('kartArama', 'Asansör')
            ->assertSee('Asansör Kuyusu');
    }

    public function test_faz1_4_mevzuat_madde_rehberi_ve_tehlike_otomatik_esleme(): void
    {
        $this->assertGreaterThanOrEqual(30, count(MevzuatMaddeRehberi::maddeler()));

        $boslukOnerileri = MevzuatMaddeRehberi::tehlikeIcinOner('asansör boşluğu ve kat kenarı korkuluk yok');
        $this->assertNotEmpty($boslukOnerileri);
        $this->assertSame('YAPI', $boslukOnerileri[0]['kod']);

        $elektrikDayanak = MevzuatMaddeRehberi::dayanakMetni('pano topraklama ve 30 mA kaçak akım rölesi');
        $this->assertNotNull($elektrikDayanak);
        $this->assertStringContainsString('Topraklama', $elektrikDayanak);

        Livewire::test(MevzuatSayfasi::class)
            ->set('tehlikeEslemeMetni', 'asansör boşluğu korkuluk')
            ->assertSee('Yapı İşleri İSG Yön.')
            ->set('maddeMevzuat', 'KURUL')
            ->assertSee('Muhalefet Şerhi');
    }
}
