<?php

namespace Tests\Feature;

use App\Filament\Pages\AcilDurumEkipleri;
use App\Filament\Pages\AtamaYazilari;
use App\Filament\Pages\CalisanTemsilcisiSecimi as SecimSayfasi;
use App\Filament\Pages\CezaTeblig as CezaSayfasi;
use App\Filament\Pages\IsKazasiRaporu as IsKazasiSayfasi;
use App\Filament\Pages\KurulToplantisi;
use App\Filament\Pages\SivilSavunmaPlani as SivilSavunmaSayfasi;
use App\Models\AcilEkip;
use App\Models\AcilEkipUyesi;
use App\Models\CalisanTemsilcisiSecimi;
use App\Models\Firma;
use App\Models\IpcTebligi;
use App\Models\IsKazasiRaporu;
use App\Models\SivilSavunmaPlani;
use App\Models\User;
use App\Support\AcilEkipDurumu;
use App\Support\AcilEkipUretici;
use App\Support\CalisanTemsilcisiSecimiUretici;
use App\Support\EkipEgitimTestiUretici;
use App\Support\IpcTebligiUretici;
use App\Support\IsKazasiRaporuUretici;
use App\Support\SayfaAileleri;
use App\Support\SayfaRehberi;
use App\Support\SivilSavunmaPlaniUretici;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;
use ZipArchive;

class Faz2IsgnetGelistirmeleriTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    private function streamIcerigi(StreamedResponse $yanit): string
    {
        ob_start();
        $yanit->sendContent();

        return (string) ob_get_clean();
    }

    private function docxDogrula(string $icerik): void
    {
        $this->assertStringStartsWith('PK', $icerik);
        $tmp = tempnam(sys_get_temp_dir(), 'mehse-docx-test').'.docx';
        file_put_contents($tmp, $icerik);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmp) === true);
        $this->assertNotFalse($zip->locateName('word/document.xml'));
        $zip->close();
        @unlink($tmp);
    }

    /*
    |--------------------------------------------------------------------------
    | Faz 2.1 — İş Kazası İşe Dönüş Eğitimi + SGK 3 İş Günü Üst Yazısı
    |--------------------------------------------------------------------------
    */

    public function test_sgk_3_is_gunu_hafta_sonlarini_atlayarak_hesaplanir(): void
    {
        // Cuma (2026-12-04) + 3 iş günü => Çarşamba (2026-12-09)
        $cuma = Carbon::parse('2026-12-04');
        $son = IsKazasiRaporuUretici::sgkSonBildirimTarihi($cuma);

        $this->assertSame('2026-12-09', $son?->toDateString());
    }

    public function test_is_kazasi_ise_donus_egitimi_ve_sgk_pdf_word_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Anadolu Metal A.Ş.', 'il' => 'Ankara']);
        $rapor = IsKazasiRaporu::create([
            'firma_id' => $firma->id,
            'kazazede_ad_soyad' => 'Mehmet Kaya',
            'kazazede_tc' => '12345678901',
            'kazazede_gorev' => 'Pres Operatörü',
            'kaza_tarihi' => '2026-12-01',
            'kaza_saati' => '10:30',
            'kaza_yeri' => 'Pres Atölyesi',
            'kaza_turu' => 'sikisma',
            'agirlik_derecesi' => 'yarali',
            'kayip_gun_sayisi' => 7,
            'kaza_tanimi' => 'Pres kalıp ayarında parmak sıkışması.',
            'dof_maddeleri' => [
                ['tip' => 'teknik', 'sorumlu' => 'Bakım Şefi', 'aciklama' => 'Işık bariyeri montajı yapılacak.', 'durum' => 'acik'],
            ],
        ]);

        $donusPdf = $this->streamIcerigi(IsKazasiRaporuUretici::donusEgitimiPdf($rapor, ['egitim_tarihi' => '2026-12-09']));
        $this->assertStringStartsWith('%PDF', $donusPdf);

        $sgkPdf = $this->streamIcerigi(IsKazasiRaporuUretici::sgkBildirimYazisiPdf($rapor));
        $this->assertStringStartsWith('%PDF', $sgkPdf);

        $sgkWord = $this->streamIcerigi(IsKazasiRaporuUretici::sgkBildirimYazisiWord($rapor));
        $this->docxDogrula($sgkWord);

        Livewire::test(IsKazasiSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('kazazedeAdSoyad', 'Ali Veli')
            ->set('kazaTanimi', 'Merdivenden kayma')
            ->callAction('donusEgitimiPdf', ['egitim_tarihi' => now()->toDateString()])
            ->callAction('sgkBildirimPdf')
            ->callAction('sgkBildirimWord');
    }

    /*
    |--------------------------------------------------------------------------
    | Faz 2.2 — Çalışan Temsilcisi Seçimsiz Atama + 4 Ekip Sınavı
    |--------------------------------------------------------------------------
    */

    public function test_calisan_temsilcisi_secimsiz_atama_pdf_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Kuzey Lojistik Ltd.']);
        $secim = CalisanTemsilcisiSecimi::firmaIcin($firma);

        $pdf = $this->streamIcerigi(CalisanTemsilcisiSecimiUretici::secimsizAtamaPdf($secim, [
            'atanan_ad_soyad' => 'Ayşe Demir',
            'atanan_unvan' => 'Depo Sorumlusu',
        ]));
        $this->assertStringStartsWith('%PDF', $pdf);

        // Kazanan seçilmemiş olsa bile seçimsizAtama aksiyonu çalışır
        Livewire::test(SecimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->assertActionEnabled('secimsizAtama')
            ->callAction('secimsizAtama', ['atanan_ad_soyad' => 'Ayşe Demir'])
            ->callAction('temsilciEgitimTesti');
    }

    public function test_dort_yasal_ekip_sinav_pdf_10_soru_ile_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        foreach (array_keys(EkipEgitimTestiUretici::TURLER) as $tur) {
            $veri = EkipEgitimTestiUretici::veri($tur);
            $this->assertCount(10, $veri['sorular'], "{$tur} için 10 soru olmalı");

            $pdf = $this->streamIcerigi(EkipEgitimTestiUretici::pdf($tur, $firma));
            $this->assertStringStartsWith('%PDF', $pdf);
        }

        Livewire::test(KurulToplantisi::class)
            ->set('firmaId', $firma->id)
            ->callAction('kurulEgitimTesti');

        Livewire::test(AtamaYazilari::class)
            ->set('firmaId', $firma->id)
            ->callAction('ekipEgitimTesti', ['tur' => 'rd_ekibi']);
    }

    /*
    |--------------------------------------------------------------------------
    | Faz 2.3 — Sivil Savunma Planı Modülü (7126 s.K.)
    |--------------------------------------------------------------------------
    */

    public function test_sivil_savunma_plani_crud_revizyon_pdf_word_ve_navigasyon(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Ege Makine San. A.Ş.', 'calisan_sayisi' => 65]);
        $ekip = AcilEkip::create(['firma_id' => $firma->id, 'tur' => 'sondurme', 'ad' => 'Söndürme Ekibi']);
        AcilEkipUyesi::create(['acil_ekip_id' => $ekip->id, 'ad_soyad' => 'Hasan Çelik', 'uyelik' => 'asil', 'lider' => true]);

        $component = Livewire::test(SivilSavunmaSayfasi::class)
            ->assertOk()
            ->set('firmaId', $firma->id);

        // 7 yasal servis + acil ekipten otomatik doldurma
        $this->assertCount(7, $component->get('servisler'));
        $itfaiye = collect($component->get('servisler'))->firstWhere('kod', 'itfaiye');
        $this->assertSame('Hasan Çelik', $itfaiye['amiri']);

        $component->callAction('kaydet');

        $plan = SivilSavunmaPlani::where('firma_id', $firma->id)->firstOrFail();
        $this->assertStringStartsWith('SSP-'.now()->year.'-', $plan->belge_no);
        $this->assertSame('00', $plan->revizyon_no);

        // Yeni revizyon 00 -> 01 ve eski kayıt arşiv
        $component->callAction('yeniRevizyon');
        $this->assertSame(2, SivilSavunmaPlani::where('firma_id', $firma->id)->count());
        $this->assertSame('arsiv', $plan->fresh()->durum);
        $yeni = SivilSavunmaPlani::where('firma_id', $firma->id)->latest('id')->firstOrFail();
        $this->assertSame('01', $yeni->revizyon_no);

        // PDF & Word
        $this->assertStringStartsWith('%PDF', $this->streamIcerigi(SivilSavunmaPlaniUretici::pdf($yeni)));
        $this->docxDogrula($this->streamIcerigi(SivilSavunmaPlaniUretici::word($yeni)));

        // SayfaAileleri & SayfaRehberi kaydı
        $acilSiniflar = collect(SayfaAileleri::aileler()['acil'])->pluck(0)->all();
        $this->assertContains(SivilSavunmaSayfasi::class, $acilSiniflar);
        $this->assertArrayHasKey(SivilSavunmaSayfasi::class, SayfaRehberi::harita());

        // Idempotent kurulum komutu
        $this->artisan('kurulum:faz2-guncelleme')->assertExitCode(0);
    }

    /*
    |--------------------------------------------------------------------------
    | Faz 2.4 — 6331 Tam İPC Kataloğu (35+ fıkra) + Word + İlkyardımcı & Kurtarma
    |--------------------------------------------------------------------------
    */

    public function test_ipc_tam_katalog_arama_ve_word_onleme_raporu(): void
    {
        $maddeler = \App\Support\IsgVerisi::al('ceza_teblig.ipc_maddeleri');
        $this->assertGreaterThanOrEqual(35, count($maddeler));
        $this->assertSame('Risk Değerlendirmesi Yaptırmama', $maddeler[0]['baslik']);

        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Marmara Yapı A.Ş.', 'tehlike_sinifi' => 'cok_tehlikeli', 'calisan_sayisi' => 60]);

        $component = Livewire::test(CezaSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('aktifSekme', 'ipc')
            ->set('ipcArama', 'PKD');

        $this->assertNotEmpty($component->instance()->ipcMaddeKatalogu());
        $this->assertLessThan(count($maddeler), count($component->instance()->ipcMaddeKatalogu()));

        $component->set('ipcArama', '')
            ->call('ihlalIpcToggle', $maddeler[0]['baslik'], $maddeler[0]['aciklama'])
            ->set('cezaTutari', 265989)
            ->callAction('wordIpc');

        $t = IpcTebligi::where('firma_id', $firma->id)->firstOrFail();
        $this->docxDogrula($this->streamIcerigi(IpcTebligiUretici::word($t)));
    }

    public function test_ilkyardimci_yasal_kontenjan_ve_kurtarma_araclari_envanteri(): void
    {
        // Çok tehlikeli, 25 çalışan => her 10 çalışana 1 => asgari 3 ilkyardımcı
        $firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Toros İnşaat A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 25,
        ]);

        $ekip = AcilEkip::create(['firma_id' => $firma->id, 'tur' => 'ilk_yardim', 'ad' => 'İlk Yardım Ekibi']);
        AcilEkipUyesi::create([
            'acil_ekip_id' => $ekip->id,
            'ad_soyad' => 'Fatma Aydın',
            'uyelik' => 'asil',
            'lider' => true,
            'belge_no' => 'IY-2026-01',
            'belge_tarihi' => now()->subMonths(2)->toDateString(),
            'belge_bitis' => now()->addYears(2)->toDateString(),
        ]);

        $knt = AcilEkipDurumu::ilkyardimciKontenjani($firma);
        $this->assertSame(10, $knt['oran']);
        $this->assertSame(3, $knt['zorunlu']);
        $this->assertSame(1, $knt['mevcut_asil']);
        $this->assertSame(1, $knt['gecerli_belgeli']);
        $this->assertSame(2, $knt['eksik']);
        $this->assertFalse($knt['uygun']);

        $ekipmanlar = AcilEkipDurumu::kurtarmaAraclariKatalogu('cok_tehlikeli');
        $this->assertCount(12, $ekipmanlar);

        $pdf = $this->streamIcerigi(AcilEkipUretici::kurtarmaEnvanteriPdf($firma));
        $this->assertStringStartsWith('%PDF', $pdf);

        Livewire::test(AcilDurumEkipleri::class)
            ->set('firmaId', $firma->id)
            ->call('destekEgitimTesti')
            ->call('kurtarmaEnvanteriPdf');
    }
}
