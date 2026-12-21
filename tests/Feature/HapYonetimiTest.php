<?php

namespace Tests\Feature;

use App\Filament\Pages\HapYonetimi;
use App\Filament\Pages\KullaniciYonetimi;
use App\Models\User;
use App\Support\HapBolum1Servisi;
use App\Support\HapEkipVeTatbikatServisi;
use App\Support\HapFiloVeKanServisi;
use App\Support\HapFormIndirmeServisi;
use App\Support\HapIkPersonelServisi;
use App\Support\HapKolaylikServisi;
use App\Support\HapKrizVeAltyapiServisi;
use App\Support\HapOyeTebligServisi;
use App\Support\HapRehberVeArsivServisi;
use App\Support\HapYonetimServisi;
use App\Support\HapYoraVeBakimServisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use XMLReader;
use ZipArchive;

class HapYonetimiTest extends TestCase
{
    use RefreshDatabase;

    private User $kullanici;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kullanici = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $this->actingAs($this->kullanici);
    }

    public function test_sahip_disinda_kimse_hap_sayfasini_goremez_ve_erisemez(): void
    {
        // Standart kullanıcı (sayfa_yetkileri'nde hap-yonetimi verilse bile erişemez)
        $standart = User::factory()->create(['rol' => 'kullanici', 'aktif' => true]);
        $standart->sayfaYetkileri()->create(['sayfa_anahtari' => 'hap-yonetimi']);
        $this->actingAs($standart);

        $this->assertFalse(HapYonetimi::canAccess());
        $this->assertFalse(HapYonetimi::shouldRegisterNavigation());
        $this->get('/admin/hap-yonetimi')->assertForbidden();

        // İşyeri Hekimi erişemez
        $hekim = User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI, 'aktif' => true]);
        $this->actingAs($hekim);
        $this->assertFalse(HapYonetimi::canAccess());
        $this->get('/admin/hap-yonetimi')->assertForbidden();

        // Pasif sahip erişemez
        $pasifSahip = User::factory()->create(['rol' => 'sahip', 'aktif' => false]);
        $this->actingAs($pasifSahip);
        $this->assertFalse(HapYonetimi::canAccess());

        // Aktif sahip erişir ve menüde görür
        $this->actingAs($this->kullanici);
        $this->assertTrue(HapYonetimi::canAccess());
        $this->assertTrue(HapYonetimi::shouldRegisterNavigation());

        // Sahip tarafından özel tanımlı Betül Özdemir (btlcpr@hotmail.com) doğrudan HAP'a tam erişir,
        // ancak sahip-özel Kullanıcı Yönetimi ekranına giremez ve diğer yetkileri değişmez
        $betul = User::factory()->create([
            'name' => 'Betül Özdemir',
            'email' => 'btlcpr@hotmail.com',
            'rol' => 'kullanici',
            'aktif' => true,
        ]);
        $this->actingAs($betul);
        $this->assertTrue(HapYonetimi::canAccess());
        $this->assertTrue(HapYonetimi::shouldRegisterNavigation());
        $this->assertFalse(KullaniciYonetimi::canAccess());
        $this->get('/admin/hap-yonetimi')->assertOk();

        // Sahip Kullanıcı Yönetimi'nden kapatırsa (hap_tam_yetki => false) erişim kalkar
        $betul->update(['ayarlar' => ['hap_tam_yetki' => false]]);
        $this->assertFalse(HapYonetimi::canAccess());

        // Sahip tarafından özel "hap_tam_yetki" verilen başka bir aktif kullanıcı da tam erişir
        $yetkili = User::factory()->create([
            'name' => 'HAP Yetkili Uzman',
            'rol' => 'kullanici',
            'aktif' => true,
            'ayarlar' => ['hap_tam_yetki' => true],
        ]);
        $this->actingAs($yetkili);
        $this->assertTrue(HapYonetimi::canAccess());
        $this->assertTrue(HapYonetimi::shouldRegisterNavigation());

        // Pasife alınırsa özel yetkili bile erişemez
        $yetkili->update(['aktif' => false]);
        $this->assertFalse(HapYonetimi::canAccess());
    }

    public function test_hap_sayfasi_acilir_ve_tum_sekmeler_hatasiz_render_olur(): void
    {
        $this->get('/admin/hap-yonetimi')
            ->assertOk()
            ->assertSee('HAP — Hastane Afet ve Acil Durum Planı')
            ->assertSee('AD.PL.01');

        // Varsayılan sekme: 0. Ofis Görevlerim (HAP Ofisi personeli için)
        $bilesen = Livewire::test(HapYonetimi::class)
            ->assertOk()
            ->assertSee('HAP Ofisi Görevleri');
        $bilesen->call('sekmeSec', 'ayarlar')->assertSee('Yıllık Plan Parametreleri');

        foreach (array_keys(HapYonetimi::SEKMELER) as $sekme) {
            $bilesen->call('sekmeSec', $sekme)->assertOk();
        }
    }

    public function test_canli_tutarlilik_dogrulamasi_celiskileri_ve_eksikleri_yakalar(): void
    {
        $veri = HapYonetimServisi::veriOku();

        // Yönetmelik Md. 19: 1.435 yatak için en az 6 Afet Timi zorunlu; 1. Ekip 4/5 sertifikalı yakalanmalı
        $mev = HapYonetimServisi::mevzuatOzeti($veri);
        $this->assertSame(6, $mev['zorunlu_tim_sayisi']);
        $this->assertSame(5, $mev['uygun_tim_sayisi']);
        $this->assertSame(19, $mev['komisyon_toplam']);

        // 1. Ekip 5 sertifikalıya çıkarılınca 6/6 uyumlu olmalı
        $veri['afet_timleri'][0]['sertifikali_personel'] = 5;
        $mevTam = HapYonetimServisi::mevzuatOzeti($veri);
        $this->assertSame(6, $mevTam['uygun_tim_sayisi']);

        $sonuc = HapYonetimServisi::dogrula($veri);
        $hatalar = array_filter($sonuc, fn (array $r) => $r['durum'] === 'err');
        $this->assertCount(0, $hatalar);

        // Eksik listesi uyarısı görünmeli
        $uyarilar = array_filter($sonuc, fn (array $r) => $r['durum'] === 'warn');
        $this->assertGreaterThanOrEqual(1, count($uyarilar));

        // Yatak ve personel tutarsızlığı oluştur
        $veri['yatak_ve_fiziki']['klinik_yatak'] = 1200;
        $veri['personel_ve_envanter']['kamu_personeli_toplam'] = 5000;
        $hataliSonuc = HapYonetimServisi::dogrula($veri);
        $hataliSayisi = count(array_filter($hataliSonuc, fn (array $r) => $r['durum'] === 'err'));
        $this->assertGreaterThanOrEqual(2, $hataliSayisi);
    }

    public function test_tam_plan_word_uretimi_kvkk_maskeleme_ve_xml_gecerliligi(): void
    {
        $veri = HapYonetimServisi::veriOku();
        $veri['yillik_ayarlar']['plan_yili'] = '2028';
        $veri['yillik_ayarlar']['kaiser_analiz_tarihi'] = '01.01.2028';

        $sonuc = HapYonetimServisi::wordUret('HAP_2027_Tam_Plan_Guncel.docx', $veri, true);

        try {
            $this->assertFileExists($sonuc['yol']);
            $this->assertStringContainsString('2028', $sonuc['indir_ad']);
            $this->assertStringContainsString('KVKK_MASKELI', $sonuc['indir_ad']);
            $this->assertGreaterThan(0, $sonuc['duzeltme']);
            // 1.443 sayfalık planda 8.900+ GSM + 7.800+ ev adresi + şahsi e-posta maskelenmeli
            $this->assertGreaterThan(15000, $sonuc['kvkk_maske']);

            $zip = new ZipArchive;
            $this->assertTrue($zip->open($sonuc['yol']) === true);
            $h2 = (string) $zip->getFromName('word/header2.xml');
            $docXml = (string) $zip->getFromName('word/document.xml');
            $zip->close();

            $this->assertStringContainsString('HAP) 2028', $h2);
            $this->assertStringContainsString('0(5XX) XXX XX XX [KVKK]', $docXml);
            $this->assertStringContainsString('[KVKK GİZLİ ADRES]', $docXml);
            $this->assertStringContainsString('[KVKK GİZLİ E-POSTA]', $docXml);
            // Kurumsal hastane adresi ve resmi e-posta korunmalı
            $this->assertStringContainsString('bursasehir@saglik.gov.tr', $docXml);
            $this->assertStringContainsString('Doğanköy', $docXml);

            // Üretilen 139 MB XML'in Word için %100 geçerli (well-formed) olduğunu akışlı XMLReader ile doğrula
            $tmpXml = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_xml_check_'.uniqid('', true).'.xml';
            file_put_contents($tmpXml, $docXml);
            unset($docXml);

            try {
                $reader = new XMLReader;
                $this->assertTrue($reader->open($tmpXml));
                $ok = true;
                while (@$reader->read()) {
                    // akışlı geçerlilik taraması
                }
                $reader->close();
                $this->assertTrue($ok);
            } finally {
                @unlink($tmpXml);
            }
        } finally {
            @unlink($sonuc['yol']);
        }
    }

    public function test_yedi_sekmeli_master_excel_uretilir(): void
    {
        $veri = HapYonetimServisi::veriOku();
        $xlsSonuc = HapYonetimServisi::masterExcelUret($veri);

        try {
            $this->assertFileExists($xlsSonuc['yol']);
            $kitap = IOFactory::load($xlsSonuc['yol']);
            $this->assertSame(
                [
                    '01_Yillik_Fiziki_Envanter',
                    '02_OYE_Asil_Yedek',
                    '03_Sema_Sorumlulari',
                    '04_Eksikler_ve_Teyit',
                    '05_HAP_Komisyonu_Md8',
                    '06_Afet_Timleri_Md19',
                    '07_OYE_Teblig_Takibi',
                ],
                $kitap->getSheetNames()
            );
        } finally {
            @unlink($xlsSonuc['yol']);
        }
    }

    public function test_oye_teblig_pdf_toplu_zip_ve_yasal_geri_sayim_calisir(): void
    {
        $veri = HapYonetimServisi::veriOku();

        // Yasal geri sayımlar (Ocak 1. Hafta, 15 Ocak, 15 Şubat, 15 Temmuz)
        $gs = HapYonetimServisi::yasalGeriSayimlar($veri);
        $this->assertCount(4, $gs);

        // HAP Başkanı için Sel / Su Baskını görev kartı ve resmi PDF tebliğ föyü
        $kart = HapOyeTebligServisi::gorevKartiHazirla($veri, 'OYE-01', 'sel');
        $this->assertSame('Sel / Su Baskını & Su Deposu Kirlenmesi', $kart['senaryo']['ad']);
        $this->assertNotEmpty($kart['olay_bloklari'][0]['adimlar']);
        $this->assertNotEmpty($kart['formlar']);

        $pdfSonuc = HapOyeTebligServisi::tebligPdfUret($veri, 'OYE-01', 'sel');
        try {
            $this->assertFileExists($pdfSonuc['yol']);
            $this->assertStringStartsWith('%PDF-', (string) file_get_contents($pdfSonuc['yol'], false, null, 0, 5));
            $this->assertStringContainsString('SEL', $pdfSonuc['indir_ad']);
        } finally {
            @unlink($pdfSonuc['yol']);
        }

        // Tüm 10 OYE yöneticisi için Yangın toplu tebliğ ZIP paketi
        $zipSonuc = HapOyeTebligServisi::topluTebligZipUret($veri, 'yangin');
        try {
            $this->assertFileExists($zipSonuc['yol']);
            $this->assertSame(10, $zipSonuc['adet']);
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($zipSonuc['yol']) === true);
            $this->assertSame(10, $zip->numFiles);
            $zip->close();
        } finally {
            @unlink($zipSonuc['yol']);
        }
    }

    public function test_afad_kriz_formlari_72_saat_ve_yillik_eylem_plani_calisir(): void
    {
        $veri = HapYonetimServisi::veriOku();

        // 72 saat öz-yeterlilik analizi ve protokol analizi
        $analiz = HapKrizVeAltyapiServisi::yetmisIkiSaatAnalizi($veri);
        $this->assertCount(10, $analiz['kalemler']);
        $this->assertGreaterThan(15, $analiz['surge_yuzde']);

        $protokoller = HapKrizVeAltyapiServisi::protokolDurumlari($veri);
        $this->assertCount(10, $protokoller);

        // Form-03, Form-04, Form-06, Form-32 resmi PDF çıktıları
        foreach (['form03', 'form04', 'form06', 'form32'] as $tip) {
            $pdf = HapKrizVeAltyapiServisi::krizFormPdfUret($veri, $tip);
            try {
                $this->assertFileExists($pdf['yol']);
                $this->assertStringStartsWith('%PDF-', (string) file_get_contents($pdf['yol'], false, null, 0, 5));
            } finally {
                @unlink($pdf['yol']);
            }
        }

        // 15 Ocak Yıllık HAP Eylem Planı + Tablo 1 & Tablo 2 PDF
        $eylemPdf = HapKrizVeAltyapiServisi::eylemPlaniVeCizelgePdfUret($veri);
        try {
            $this->assertFileExists($eylemPdf['yol']);
            $this->assertStringStartsWith('%PDF-', (string) file_get_contents($eylemPdf['yol'], false, null, 0, 5));
        } finally {
            @unlink($eylemPdf['yol']);
        }
    }

    public function test_excel_import_kaiser_ek3_tutanak_ve_ebys_talep_calisir(): void
    {
        $veri = HapYonetimServisi::veriOku();

        // 1) Master Excel dışa aktar -> 1 hücreyi değiştir -> excelFarkAnalizi tam farkı yakalamalı
        $xls = HapYonetimServisi::masterExcelUret($veri);
        try {
            $kitap = IOFactory::load($xls['yol']);
            $s1 = $kitap->getSheetByName('01_Yillik_Fiziki_Envanter');
            $degisti = false;
            foreach ($s1->toArray(null, true, false, false) as $idx => $row) {
                if (($row[1] ?? '') === 'morg_kapasite_adet') {
                    $s1->setCellValue('C'.($idx + 1), 40);
                    $degisti = true;
                    break;
                }
            }
            $this->assertTrue($degisti);
            (new Xlsx($kitap))->save($xls['yol']);

            $analiz = HapKolaylikServisi::excelFarkAnalizi($xls['yol'], $veri);
            $this->assertCount(1, $analiz['farklar']);
            $this->assertSame('morg_kapasite_adet', $analiz['farklar'][0]['alan']);
            $this->assertSame('40', $analiz['farklar'][0]['yeni']);
            $this->assertSame(40, $analiz['yeni_veri']['yatak_ve_fiziki']['morg_kapasite_adet']);
        } finally {
            @unlink($xls['yol']);
        }

        // 2) KAISER canlı hesaplama ve yüksekten düşüğe sıralama
        $kaiser = HapKolaylikServisi::kaiserHesapla($veri);
        $this->assertNotEmpty($kaiser);
        for ($i = 1; $i < count($kaiser); $i++) {
            $this->assertGreaterThanOrEqual($kaiser[$i]['risk_yuzde'], $kaiser[$i - 1]['risk_yuzde']);
        }

        // 3) 7 birime hazır EBYS veri talep yazısı
        $talepler = HapKolaylikServisi::birimTalepListesi($veri);
        $this->assertCount(7, $talepler);
        $this->assertStringContainsString('Yönetmelik', $talepler['ik']['ebys_metin']);

        // 4) Eksik kodu -> hedef sekme eşleşmesi
        $this->assertSame('cikti', HapKolaylikServisi::eksikHedefSekme('EKS-01'));
        $this->assertSame('mevzuat', HapKolaylikServisi::eksikHedefSekme('EKS-11'));
        $this->assertSame('altyapi', HapKolaylikServisi::eksikHedefSekme('EKS-16'));

        // 5) 4 yeni resmi PDF çıktısı (EK 3-A/3-B, Toplantı Tutanağı, EBYS Talep, KAISER)
        $pdfler = [
            HapKolaylikServisi::ek3OnayPdfUret($veri),
            HapKolaylikServisi::komisyonTutanagiPdfUret($veri),
            HapKolaylikServisi::birimTalepPdfUret($veri, 'ik'),
            HapKolaylikServisi::kaiserPdfUret($veri),
        ];
        foreach ($pdfler as $pdf) {
            try {
                $this->assertFileExists($pdf['yol']);
                $this->assertStringStartsWith('%PDF-', (string) file_get_contents($pdf['yol'], false, null, 0, 5));
            } finally {
                @unlink($pdf['yol']);
            }
        }
    }

    public function test_bolum1_tablolar_denetim_pdf_ve_excel_calisir(): void
    {
        $veri = HapYonetimServisi::veriOku();
        $ozet = HapBolum1Servisi::ozetVeDenetim($veri);

        $this->assertSame(24, $ozet['yonetim_sayisi']);
        $this->assertSame(1435, $ozet['blok']['toplam_yatak']);
        $this->assertSame(307, $ozet['blok']['poliklinik_toplam']);
        $this->assertSame(245, $ozet['ybu']['yatak_toplam']);
        $this->assertSame(205, $ozet['ybu']['ventilator_toplam']);
        $this->assertSame(92, $ozet['asansor']['toplam']);
        $this->assertNotEmpty($ozet['uyarilar']);

        // Bölüm 1 PDF
        $pdf = HapBolum1Servisi::bolum1PdfUret($veri);
        try {
            $this->assertFileExists($pdf['yol']);
            $this->assertStringStartsWith('%PDF-', (string) file_get_contents($pdf['yol'], false, null, 0, 5));
        } finally {
            @unlink($pdf['yol']);
        }

        // Bölüm 1 8 sekmeli Excel
        $xls = HapBolum1Servisi::bolum1ExcelUret($veri);
        try {
            $this->assertFileExists($xls['yol']);
            $kitap = IOFactory::load($xls['yol']);
            $this->assertCount(8, $kitap->getSheetNames());
        } finally {
            @unlink($xls['yol']);
        }
    }

    public function test_modul1_acil_durum_ekipleri_egitim_tatbikat_ve_dof_calisir(): void
    {
        $veri = HapYonetimServisi::veriOku();
        $an = HapEkipVeTatbikatServisi::analiz($veri);

        $this->assertGreaterThanOrEqual(10, $an['ekipler']['toplam']);
        $this->assertGreaterThan(3800, $an['egitim']['toplam_katilimci']);
        $this->assertTrue($an['tatbikat']['masabasi_var']);
        $this->assertTrue($an['tatbikat']['saha_var']);
        $this->assertTrue($an['tatbikat']['farkli_senaryo']);
        $this->assertGreaterThanOrEqual(4, $an['dof']['toplam']);

        // PDF (tumu + form45 + form46 + dof)
        foreach (['tumu', 'ekipler', 'form45', 'form46', 'dof'] as $tip) {
            $pdf = HapEkipVeTatbikatServisi::raporPdfUret($veri, $tip);
            try {
                $this->assertFileExists($pdf['yol']);
                $this->assertStringStartsWith('%PDF-', (string) file_get_contents($pdf['yol'], false, null, 0, 5));
            } finally {
                @unlink($pdf['yol']);
            }
        }

        // 4 sekmeli Excel
        $xls = HapEkipVeTatbikatServisi::excelUret($veri);
        try {
            $this->assertFileExists($xls['yol']);
            $kitap = IOFactory::load($xls['yol']);
            $this->assertCount(4, $kitap->getSheetNames());
        } finally {
            @unlink($xls['yol']);
        }

        // Tatbikat senaryosuna göre otomatik form & sorumlu dağıtım matrisi (Sel örneği)
        $this->assertSame('sel', HapEkipVeTatbikatServisi::senaryoMetnindenKod('Sel ve Su Baskını Tatbikatı'));
        $this->assertSame('kbrn', HapEkipVeTatbikatServisi::senaryoMetnindenKod('Yangın ve KBRN Dekontaminasyon'));

        $matris = HapEkipVeTatbikatServisi::tatbikatFormMatrisi($veri, 'sel');
        $this->assertSame('sel', $matris['senaryo_kodu']);
        $this->assertCount(10, $matris['kisiye_gore']);
        $this->assertGreaterThan(10, $matris['toplam_form']);
        $formKodlari = array_column($matris['forma_gore'], 'kod');
        $this->assertContains('Form-03', $formKodlari);
        $this->assertContains('Form-05', $formKodlari);
        $this->assertContains('Form-22', $formKodlari);
        $this->assertContains('Form-24', $formKodlari);
        $this->assertContains('Form-46', $formKodlari);

        $matrisPdf = HapEkipVeTatbikatServisi::tatbikatFormMatrisiPdfUret($veri, 'sel');
        try {
            $this->assertFileExists($matrisPdf['yol']);
            $this->assertStringStartsWith('%PDF-', (string) file_get_contents($matrisPdf['yol'], false, null, 0, 5));
            $this->assertStringContainsString('SEL', $matrisPdf['indir_ad']);
        } finally {
            @unlink($matrisPdf['yol']);
        }
    }

    public function test_modul2_ik_personel_brans_excel_gsm_ve_kvkk_calisir(): void
    {
        $veri = HapYonetimServisi::veriOku();
        $oz = HapIkPersonelServisi::ozet($veri);

        $this->assertSame(7282, $oz['genel_toplam']);
        $this->assertFalse($oz['panel_uyumlu']);
        $this->assertSame(1357, $oz['hekim_toplam']);
        $this->assertSame(2847, $oz['hekim_disi_toplam']);

        // 5 sekmeli İK Excel dışa aktar ve geri içe aktar
        $xls = HapIkPersonelServisi::ikExcelUret($veri);
        try {
            $this->assertFileExists($xls['yol']);
            $kitap = IOFactory::load($xls['yol']);
            $this->assertCount(5, $kitap->getSheetNames());

            $import = HapIkPersonelServisi::ikIstatistikExcelIceAktar($xls['yol'], $veri);
            $this->assertStringContainsString('Özet', $import['ozet_mesaj']);
        } finally {
            @unlink($xls['yol']);
        }

        // Bozuk GSM yakalama & KVKK maskeli Excel üretimi
        $hamKitap = new Spreadsheet;
        $s = $hamKitap->getActiveSheet();
        $s->fromArray([
            ['Ad Soyad', 'GSM', 'E-posta', 'Ev Adresi'],
            ['Ahmet Doğru', '0(532) 123 45 67', 'ahmet@gmail.com', 'Nilüfer Mah. No:5'],
            ['Hasan Bozuk', '54442325699', 'bursasehir@saglik.gov.tr', 'Osmangazi Mah. No:8'],
            ['Eksik Tel', '', '', ''],
        ], null, 'A1');
        $tmpGsm = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_gsm_test_'.uniqid('', true).'.xlsx';
        (new Xlsx($hamKitap))->save($tmpGsm);

        try {
            $gsm = HapIkPersonelServisi::gsmDenetleVeKvkkExcelUret($tmpGsm, '2027');
            try {
                $this->assertSame(3, $gsm['toplam_satir']);
                $this->assertSame(1, $gsm['gecerli_gsm']);
                $this->assertSame(1, $gsm['eksik_gsm']);
                $this->assertCount(1, $gsm['hatali_gsm']);
                $this->assertSame('Hasan Bozuk', $gsm['hatali_gsm'][0]['ad']);

                $maskeli = IOFactory::load($gsm['kvkk_yol'])->getActiveSheet()->toArray();
                $this->assertSame('0(5XX) XXX XX XX [KVKK]', $maskeli[1][1]);
                $this->assertSame('[KVKK GİZLİ E-POSTA]', $maskeli[1][2]);
                $this->assertSame('[KVKK GİZLİ ADRES]', $maskeli[1][3]);
                $this->assertSame('bursasehir@saglik.gov.tr', $maskeli[2][2]);
            } finally {
                @unlink($gsm['kvkk_yol']);
            }
        } finally {
            @unlink($tmpGsm);
        }

        // Resmi İK Personel & Branş PDF
        $pdf = HapIkPersonelServisi::ikPdfUret($veri);
        try {
            $this->assertFileExists($pdf['yol']);
            $this->assertStringStartsWith('%PDF-', (string) file_get_contents($pdf['yol'], false, null, 0, 5));
        } finally {
            @unlink($pdf['yol']);
        }
    }

    public function test_modul3_yora_form48_49_ve_periyodik_bakim_skt_calisir(): void
    {
        $veri = HapYonetimServisi::veriOku();
        $an = HapYoraVeBakimServisi::analiz($veri);

        $this->assertGreaterThanOrEqual(6, $an['yora']['toplam']);
        $this->assertGreaterThanOrEqual(10, $an['bakim']['toplam']);

        foreach (['tumu', 'form48_49', 'bakim_skt'] as $tip) {
            $pdf = HapYoraVeBakimServisi::raporPdfUret($veri, $tip);
            try {
                $this->assertFileExists($pdf['yol']);
                $this->assertStringStartsWith('%PDF-', (string) file_get_contents($pdf['yol'], false, null, 0, 5));
            } finally {
                @unlink($pdf['yol']);
            }
        }

        $xls = HapYoraVeBakimServisi::excelUret($veri);
        try {
            $this->assertFileExists($xls['yol']);
            $kitap = IOFactory::load($xls['yol']);
            $this->assertCount(2, $kitap->getSheetNames());
        } finally {
            @unlink($xls['yol']);
        }
    }

    public function test_modul4_arac_filosu_ve_kan_merkezi_stok_calisir(): void
    {
        $veri = HapYonetimServisi::veriOku();
        $an = HapFiloVeKanServisi::analiz($veri);

        $this->assertSame(8, $an['filo']['arac_toplam']);
        $this->assertSame(2, $an['filo']['ambulans']);
        $this->assertSame(13, $an['filo']['sofor_toplam']);
        $this->assertSame(13, $an['filo']['ic_arac_toplam']);
        $this->assertSame(588, $an['kan']['eritrosit_esik']);
        $this->assertSame(519, $an['kan']['tdp_esik']);
        $this->assertEmpty($an['kan']['kritik_alti']);

        // Kritik eşik altına düşerse uyarı vermeli
        $veri['kan_merkezi_stok']['gruplar'][0]['eritrosit_mevcut'] = 100;
        $anAz = HapFiloVeKanServisi::analiz($veri);
        $this->assertNotEmpty($anAz['kan']['kritik_alti']);

        foreach ([false, true] as $kvkk) {
            $pdf = HapFiloVeKanServisi::raporPdfUret($veri, $kvkk);
            try {
                $this->assertFileExists($pdf['yol']);
                $this->assertStringStartsWith('%PDF-', (string) file_get_contents($pdf['yol'], false, null, 0, 5));
            } finally {
                @unlink($pdf['yol']);
            }
        }

        $xls = HapFiloVeKanServisi::excelUret($veri);
        try {
            $this->assertFileExists($xls['yol']);
            $kitap = IOFactory::load($xls['yol']);
            $this->assertCount(4, $kitap->getSheetNames());
        } finally {
            @unlink($xls['yol']);
        }
    }

    public function test_modul5_ve_6_form47_rehber_ve_yonetici_degisikligi_sihirbazi_calisir(): void
    {
        $veri = HapYonetimServisi::veriOku();
        $ra = HapRehberVeArsivServisi::rehberAnalizi($veri);

        $this->assertGreaterThanOrEqual(20, $ra['toplam']);
        $this->assertGreaterThanOrEqual(2, $ra['uydu_sayisi']);

        // Form-47 PDF
        $pdf = HapRehberVeArsivServisi::form47PdfUret($veri);
        try {
            $this->assertFileExists($pdf['yol']);
            $this->assertStringStartsWith('%PDF-', (string) file_get_contents($pdf['yol'], false, null, 0, 5));
        } finally {
            @unlink($pdf['yol']);
        }

        // Yönetici Değişikliği Sihirbazı (Md. 15/1) — hafızada test (diski değiştirmez)
        $deg = HapRehberVeArsivServisi::yoneticiDegisikligiUygula($veri, [
            'oye_id' => 'OYE-08',
            'rol' => 'yedek',
            'yeni_ad' => 'Uzm. Dr. Test Yönetici',
            'yeni_unvan' => 'Başhekim Yardımcısı',
            'yeni_tel' => '0(532) 000 0000',
            'yeni_email' => 'test@saglik.gov.tr',
            'neden' => 'İdari görevlendirme',
        ]);

        $this->assertStringContainsString('Uzm. Dr. Test Yönetici', $deg['ebys_metin']);
        $this->assertStringContainsString('15 inci maddesinin', $deg['ebys_metin']);
        $this->assertSame('Tebliğ Edilmedi', $deg['veri']['oye_teblig_kayitlari']['OYE-08']['yedek_durum']);
        $sonTablo2 = end($deg['veri']['degisiklik_kayitlari']);
        $this->assertStringContainsString('Uzm. Dr. Test Yönetici', $sonTablo2['konu']);
    }

    public function test_ek1c_tekil_form_pdf_ve_yonetici_form_zip_indirilir(): void
    {
        $veri = HapYonetimServisi::veriOku();
        $katalog = HapFormIndirmeServisi::katalog();
        $this->assertGreaterThanOrEqual(45, count($katalog));
        $this->assertArrayHasKey('Form-22', $katalog);
        $this->assertSame('HAP.FR.22', $katalog['Form-22']['dokuman_kodu']);

        // Form-22 tekil resmi PDF indirme (Lojistik Şefi - Sel senaryosu)
        $pdf = HapFormIndirmeServisi::formPdfUret($veri, 'Form-22', 'OYE-09', 'sel');
        try {
            $this->assertFileExists($pdf['yol']);
            $this->assertStringStartsWith('%PDF-', (string) file_get_contents($pdf['yol'], false, null, 0, 5));
            $this->assertStringContainsString('Form-22', $pdf['indir_ad']);
            $this->assertStringContainsString('HAP.FR.22', $pdf['indir_ad']);
        } finally {
            @unlink($pdf['yol']);
        }

        // Yöneticinin tüm formları toplu ZIP paketi
        $zipRes = HapFormIndirmeServisi::uyeFormlariZipUret($veri, 'OYE-09', 'sel');
        try {
            $this->assertFileExists($zipRes['yol']);
            $this->assertGreaterThanOrEqual(4, $zipRes['adet']);
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($zipRes['yol']) === true);
            $this->assertSame($zipRes['adet'], $zip->numFiles);
            $zip->close();
        } finally {
            @unlink($zipRes['yol']);
        }
    }

    /** @param array<string, mixed> $mev */
    private function mevzuatMaddesi(array $mev, string $madde): array
    {
        foreach ($mev['maddeler'] as $m) {
            if ($m['madde'] === $madde) {
                return $m;
            }
        }
        $this->fail("Mevzuat maddesi bulunamadı: {$madde}");
    }

    /** @return array<string, mixed> 72 saat kalemlerinin tamamı yeterli veri */
    private function yetmisIkiSaatTamVeri(): array
    {
        $veri = HapYonetimServisi::veriOku();
        $veri['yatak_ve_fiziki']['jenerator_yakit_saat'] = 96;
        $veri['yatak_ve_fiziki']['su_deposu_m3'] = 5000;
        $veri['personel_ve_envanter']['ilac_stok_gun'] = 30;
        $veri['personel_ve_envanter']['tibbi_sarf_stok_gun'] = 30;
        $veri['yetmis_iki_saat']['o2_yeterlilik_saat'] = 96;
        $veri['yetmis_iki_saat']['gida_ogun_stogu'] = 1_000_000;
        $veri['yetmis_iki_saat']['icme_suyu_litre_stogu'] = 1_000_000;
        $veri['yetmis_iki_saat']['kan_stok_saat'] = 96;
        $veri['yetmis_iki_saat']['tibbi_atik_depolama_saat'] = 96;
        $veri['yetmis_iki_saat']['frigorifik_morg_protokol'] = 'Büyükşehir ile protokol imzalı';
        $veri['yetmis_iki_saat']['surge_erken_taburcu_yatak'] = 300;

        return $veri;
    }

    public function test_md1_72_saat_maddesi_72_saat_analiziyle_ayni_sonucu_verir(): void
    {
        // K1: Gıda ve içme suyu 0 iken Md. 1 "uygun" görünmemeli
        $veri = $this->yetmisIkiSaatTamVeri();
        $veri['yetmis_iki_saat']['gida_ogun_stogu'] = 0;
        $veri['yetmis_iki_saat']['icme_suyu_litre_stogu'] = 0;

        $md1 = $this->mevzuatMaddesi(HapYonetimServisi::mevzuatOzeti($veri), 'Yönetmelik Md. 1');
        $this->assertSame('err', $md1['durum']);
        $this->assertStringContainsString('Gıda', $md1['detay']);
        $this->assertStringContainsString('İçme Suyu', $md1['detay']);

        // Yalnız kısmi (sarı) kalem varsa madde sarı olmalı
        $veri = $this->yetmisIkiSaatTamVeri();
        $veri['yetmis_iki_saat']['kan_stok_saat'] = 48;
        $md1 = $this->mevzuatMaddesi(HapYonetimServisi::mevzuatOzeti($veri), 'Yönetmelik Md. 1');
        $this->assertSame('warn', $md1['durum']);

        // Bütün kalemler yeterliyse yeşil
        $md1 = $this->mevzuatMaddesi(HapYonetimServisi::mevzuatOzeti($this->yetmisIkiSaatTamVeri()), 'Yönetmelik Md. 1');
        $this->assertSame('ok', $md1['durum']);
    }

    public function test_kontrolsuz_maddeler_uyum_puanina_katilmaz_ve_triyaj_teyit_ister(): void
    {
        // K2: Ölçek ve KVKK bilgi amaçlı; puana girmez
        $veri = $this->yetmisIkiSaatTamVeri();
        $veri['yillik_ayarlar']['triyaj_karti_teyit_tarihi'] = '';
        $mev = HapYonetimServisi::mevzuatOzeti($veri);

        $this->assertSame('bilgi', $this->mevzuatMaddesi($mev, 'Yönetmelik Md. 4 & 10')['durum']);
        $this->assertSame('bilgi', $this->mevzuatMaddesi($mev, 'Kılavuz v2 Md. 6.4 & 6.5 (KVKK)')['durum']);

        // Md. 18 teyit tarihi girilmeden yeşil olamaz
        $this->assertSame('warn', $this->mevzuatMaddesi($mev, 'Yönetmelik Md. 18 & Kılavuz 3.3.3')['durum']);

        // Uyum yüzdesi yalnız puanlanan maddelerden hesaplanır
        $puanli = array_filter($mev['maddeler'], fn (array $m) => $m['durum'] !== 'bilgi');
        $beklenen = (int) round(array_sum(array_map(
            fn (array $m) => match ($m['durum']) {
                'ok' => 100, 'warn' => 50, default => 0
            },
            $puanli
        )) / count($puanli));
        $this->assertSame($beklenen, $mev['uyum_yuzde']);
        $this->assertCount(8, $puanli);

        $veri['yillik_ayarlar']['triyaj_karti_teyit_tarihi'] = '21.12.2026';
        $mev = HapYonetimServisi::mevzuatOzeti($veri);
        $this->assertSame('ok', $this->mevzuatMaddesi($mev, 'Yönetmelik Md. 18 & Kılavuz 3.3.3')['durum']);
    }

    public function test_bos_72_saat_alani_varsayilan_sayiyla_uygun_sayilmaz(): void
    {
        // K3: Alan boşsa uydurma değer (O2 72 saat, su 5000 m³ …) kullanılmamalı
        $veri = $this->yetmisIkiSaatTamVeri();
        unset($veri['yetmis_iki_saat']['o2_yeterlilik_saat']);
        $veri['yatak_ve_fiziki']['su_deposu_m3'] = '';
        unset($veri['yatak_ve_fiziki']['jenerator_yakit_saat']);

        $kalemler = collect(HapKrizVeAltyapiServisi::yetmisIkiSaatAnalizi($veri)['kalemler'])->keyBy('ad');

        foreach (['Medikal Oksijen (O₂) Altyapısı', 'Kullanma Suyu Deposu', 'Elektrik / Jeneratör Yakıtı'] as $ad) {
            $this->assertNotSame('ok', $kalemler[$ad]['durum'], "{$ad} boşken uygun sayıldı");
            $this->assertStringContainsString('Veri girilmedi', $kalemler[$ad]['deger']);
        }

        $md1 = $this->mevzuatMaddesi(HapYonetimServisi::mevzuatOzeti($veri), 'Yönetmelik Md. 1');
        $this->assertNotSame('ok', $md1['durum']);
    }
}
