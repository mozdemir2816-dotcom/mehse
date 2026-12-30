<?php

namespace Tests\Feature;

use App\Filament\Pages\IsKazasiRaporu as KazaSayfasi;
use App\Models\Firma;
use App\Models\IsKazasiRaporu;
use App\Models\User;
use App\Support\IsKazasiRaporuUretici;
use App\Support\KokNedenAnalizMotoru;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use ZipArchive;

class IsKazasiKokNedenGelistirmeTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_bes_basamakli_kontrol_hiyerarsisi_ve_canli_kocluk_dogru_calisir(): void
    {
        $bos = KokNedenAnalizMotoru::kontrolHiyerarsisiAnalizi([]);
        $this->assertSame('bos', $bos['durum']);
        $this->assertCount(5, $bos['basamaklar']);

        // Yalnızca idari/eğitim/KKD → zayıf uyarı
        $zayif = KokNedenAnalizMotoru::kontrolHiyerarsisiAnalizi([
            ['tip' => 'kkd', 'aciklama' => 'Kesilmez eldiven verilecek'],
            ['tip' => 'yonetsel', 'aciklama' => 'Talimat hatırlatılacak'],
            ['tip' => 'egitim', 'aciklama' => 'Eski kayıt uyumluluğu'],
        ]);
        $this->assertSame('zayif', $zayif['durum']);
        $this->assertSame(0, $zayif['guclu_sayisi']);
        $this->assertSame(3, $zayif['zayif_sayisi']);

        // Kaynakta / mühendislik önlemi varsa → güçlü
        $guclu = KokNedenAnalizMotoru::kontrolHiyerarsisiAnalizi([
            ['tip' => 'ortadan_kaldirma', 'aciklama' => 'Otomatik parça itici'],
            ['tip' => 'teknik', 'aciklama' => 'Işık perdesi montajı'],
            ['tip' => 'kkd', 'aciklama' => 'Eldiven'],
        ]);
        $this->assertSame('guclu', $guclu['durum']);
        $this->assertSame(2, $guclu['guclu_sayisi']);
        $this->assertSame(1, $guclu['zayif_sayisi']);
    }

    public function test_svg_balik_kilcigi_ve_zaman_cizelgesi_siralayici_calisir(): void
    {
        $svg = KokNedenAnalizMotoru::balikKilcigiSvg([
            'insan' => ['Acelecilik'],
            'makine' => ['Işık perdesi baypas'],
            'metot' => ['LOTO eksik'],
            'malzeme' => [],
            'olcum' => ['Vardiya kontrolü yok'],
            'cevre' => ['Üretim baskısı'],
        ], 'Pres makinesinde el sıkışması');

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('İNSAN (1)', $svg);
        $this->assertStringContainsString('MAKİNE (1)', $svg);
        $this->assertStringContainsString('Işık perdesi baypas', $svg);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', KokNedenAnalizMotoru::balikKilcigiDataUri(['makine' => ['Test']]));

        $sirali = KokNedenAnalizMotoru::zamanCizelgesiSirala([
            ['saat' => '10:38', 'aciklama' => '112 arandı', 'olay_ani' => false],
            ['saat' => '08:00', 'aciklama' => 'Vardiya başladı', 'olay_ani' => false],
            ['saat' => '10:35', 'aciklama' => 'El sıkıştı', 'olay_ani' => true],
        ]);
        $this->assertSame(['08:00', '10:35', '10:38'], array_column($sirali, 'saat'));
        $this->assertTrue($sirali[1]['olay_ani']);
    }

    public function test_vucut_haritasi_senaryo_zaman_cizelgesi_paralel_zincir_ve_sifir_migration_kayit(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Anadolu Pres A.Ş.']);

        $component = Livewire::test(KazaSayfasi::class, ['firmaId' => $firma->id])
            ->assertOk()
            // 1) Tıklanabilir SVG vücut haritası
            ->call('vucutBolgesiToggle', 'el_parmak')
            ->call('vucutBolgesiToggle', 'goz');

        $this->assertSame(['el_parmak', 'goz'], $component->get('seciliVucutBolgeleri'));
        $component->call('vucutBolgesiToggle', 'goz');
        $this->assertSame(['el_parmak'], $component->get('seciliVucutBolgeleri'));

        // 2) Hazır örnek senaryo yükleme (Pres Sıkışma)
        $component->call('ornekSenaryoYukle', 'pres_sikisma')
            ->assertSet('kazaTuru', 'sikisma')
            ->assertSet('kayipGunSayisi', 15)
            ->assertSee('Güçlü Kontrol Hiyerarşisi')
            // 3) Balık Kılçığından "Köküne in" ile 2. paralel zincir açma + katman ekleme + DÖF oluşturma
            ->call('ekZincirBaslat', 'Koruyucusuz ayak pedalı')
            ->call('ekZincirAdimEkle', 1)
            ->set('ekZincirler.1.adimlar.0', 'Pedal koruma kapağı kırıktı')
            ->set('ekZincirler.1.adimlar.1', 'Bakım onarım talebi kapatılmamıştı')
            ->call('kokNedendenDofEkle', 'Bakım onarım talebi kapatılmamıştı')
            // 4) Zaman çizelgesi sıralama & taslak kaydetme
            ->call('zamanCizelgesiSirala')
            ->callAction('taslakKaydet');

        $r = IsKazasiRaporu::where('firma_id', $firma->id)->firstOrFail();

        // 0 migration: zaman çizelgesi ve ek zincirler balik_kilcigi içinde saklanır ama 6M sayımını bozmaz!
        $this->assertCount(5, $r->zamanCizelgesiSatirlari());
        $this->assertCount(2, $r->ekKokNedenZincirleri());
        $this->assertCount(6, $r->balikKilcigiKategorileri());
        $this->assertSame(9, $r->balikKilcigiBulguSayisi());
        $this->assertSame('guclu', $r->kontrolHiyerarsisiOzeti()['durum']);

        // Geri yükleme (`duzenle`) her şeyi kayıpsız doldurur
        $yeniden = Livewire::test(KazaSayfasi::class, ['firmaId' => $firma->id])
            ->call('duzenle', $r->id);
        $this->assertCount(5, $yeniden->get('zamanCizelgesi'));
        $this->assertCount(2, $yeniden->get('ekZincirler'));
        $this->assertArrayNotHasKey('_zaman_cizelgesi', $yeniden->get('balikKilcigi'));
    }

    public function test_gelistirilmis_pdf_word_ve_bes_sekmeli_excel_ciktilari_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Ege Makine Ltd.']);
        $sen = KokNedenAnalizMotoru::ornekSenaryolar()['pres_sikisma'];

        $r = IsKazasiRaporu::create([
            'firma_id' => $firma->id,
            'durum' => 'tamamlandi',
            'kazazede_ad_soyad' => 'Mehmet Kaya',
            'kazazede_gorev' => $sen['kazazede_gorev'],
            'kaza_tarihi' => now()->toDateString(),
            'kaza_saati' => $sen['kaza_saati'],
            'kaza_yeri' => $sen['kaza_yeri'],
            'kaza_turu' => $sen['kaza_turu'],
            'agirlik_derecesi' => $sen['agirlik_derecesi'],
            'kayip_gun_sayisi' => $sen['kayip_gun_sayisi'],
            'kaza_tanimi' => $sen['kaza_tanimi'],
            'yaralanmalar' => $sen['yaralanmalar'],
            'bes_neden' => $sen['bes_neden'],
            'balik_kilcigi' => $sen['balik_kilcigi'] + [
                '_zaman_cizelgesi' => $sen['zaman_cizelgesi'],
                '_ek_zincirler' => $sen['ek_zincirler'],
            ],
            'dof_maddeleri' => $sen['dof_maddeleri'],
        ]);

        // 1) PDF HTML + Binary doğrulama
        $html = view('pdf.is-kazasi-raporu', ['rapor' => $r, 'firma' => $firma])->render();
        $this->assertStringContainsString('KRONOLOJİK OLAY ZAMAN ÇİZELGESİ', $html);
        $this->assertStringContainsString('OLAY ANI', $html);
        $this->assertStringContainsString('PARALEL KÖK NEDEN ZİNCİRİ #1', $html);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $html);
        $this->assertStringContainsString('Kontrol Hiyerarşisi (5 Basamak)', $html);

        ob_start();
        IsKazasiRaporuUretici::pdf($r)->sendContent();
        $pdfBytes = (string) ob_get_clean();
        $this->assertStringStartsWith('%PDF-', $pdfBytes);

        // 2) Word (.docx) doğrulama — Zaman Çizelgesi + Balık Kılçığı dahil
        ob_start();
        IsKazasiRaporuUretici::word($r)->sendContent();
        $docxBytes = (string) ob_get_clean();
        $tmpDocx = tempnam(sys_get_temp_dir(), 'test_ikr_w').'.docx';
        file_put_contents($tmpDocx, $docxBytes);
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($tmpDocx) === true);
            $docXml = (string) $zip->getFromName('word/document.xml');
            $zip->close();
            $this->assertStringContainsString('KRONOLOJİK OLAY ZAMAN ÇİZELGESİ', $docXml);
            $this->assertStringContainsString('BALIK KILÇIĞI', $docXml);
            $this->assertStringContainsString('KONTROL HİYERARŞİSİ', $docXml);
        } finally {
            @unlink($tmpDocx);
        }

        // 3) 5 Sekmeli Excel (.xlsx) doğrulama
        ob_start();
        IsKazasiRaporuUretici::excel($r)->sendContent();
        $xlsxBytes = (string) ob_get_clean();
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'test_ikr_x').'.xlsx';
        file_put_contents($tmpXlsx, $xlsxBytes);
        try {
            $kitap = IOFactory::load($tmpXlsx);
            $this->assertSame(
                ['Kaza Ozeti', 'Zaman Cizelgesi', '5 Neden ve Kok Neden', 'Balik Kilcigi 6M', 'DOF ve Onlemler'],
                $kitap->getSheetNames()
            );
            $this->assertSame('OLAY ANI', (string) $kitap->getSheet(1)->getCell('C5')->getValue());
            $this->assertStringContainsString('1. Basamak', (string) $kitap->getSheet(4)->getCell('B3')->getValue());
        } finally {
            @unlink($tmpXlsx);
        }

        // 4) Livewire geçmiş Excel indirme aksiyonu
        Livewire::test(KazaSayfasi::class, ['firmaId' => $firma->id])
            ->call('gecmisExcel', $r->id)
            ->assertFileDownloaded();
    }
}
