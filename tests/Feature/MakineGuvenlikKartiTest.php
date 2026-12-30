<?php

namespace Tests\Feature;

use App\Filament\Pages\EkipmanAfisleri;
use App\Filament\Pages\FirmaEkipmanlari;
use App\Filament\Pages\PeriyodikKontrol;
use App\Models\EkipmanAfisi;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\User;
use App\Support\EkipmanAfisKutuphanesi;
use App\Support\EkipmanEk3Meta;
use App\Support\Iso7010PiktogramKutuphanesi;
use App\Support\MakineGuvenlikKartiUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MakineGuvenlikKartiTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_tum_iso_7010_makine_svg_dosyalari_yerel_gecerli_xml_ve_dis_baglantisizdir(): void
    {
        $kodlar = array_keys(Iso7010PiktogramKutuphanesi::KODLAR);
        $this->assertGreaterThanOrEqual(28, count($kodlar));

        libxml_use_internal_errors(true);
        foreach ($kodlar as $kod) {
            $svg = Iso7010PiktogramKutuphanesi::svgIcerik($kod);
            $this->assertNotNull($svg, "SVG dosyası eksik: {$kod}");
            $this->assertStringContainsString('<svg', $svg);
            $this->assertStringNotContainsString('https://', $svg, "SVG dış bağlantı içeriyor: {$kod}");
            $this->assertNotFalse(simplexml_load_string($svg), "Geçersiz XML: {$kod}");

            $uri = Iso7010PiktogramKutuphanesi::dataUri($kod);
            $this->assertNotNull($uri);
            $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);
        }

        // Tüm 12 KKD config girdisi yerel ISO 7010 SVG piktogramına eşlenir
        foreach (config('ekipman_afis.kkd', []) as $kkdAdi => $beklenenKod) {
            $this->assertSame($beklenenKod, Iso7010PiktogramKutuphanesi::kkdKodu($kkdAdi));
            $this->assertNotNull(Iso7010PiktogramKutuphanesi::dataUri($beklenenKod));
        }
    }

    public function test_loto_ve_enerji_alanlari_migration_gerektirmeden_kaydedilir_ve_okunur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Bursa Pres Otomotiv A.Ş.']);

        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->set('ekipmanAdi', 'Eksantrik Pres 100 Ton')
            ->set('ek3Kalemi', 'T4_TEZGAHLAR')
            ->set('ekipmanTuru', 'Mekanik / Eksantrik Pres')
            ->set('enerjiKaynaklari', '380V Elektrik + 6 bar Pnömatik')
            ->set('izolasyonNoktasi', 'Pano P-12 Ana Şalter + Hava Şartlandırıcı Vanası')
            ->set('acilDurdurma', 'Ön kumanda paneli + sol kolon E-Stop')
            ->set('yetkiliOperatorler', 'Ahmet Yılmaz, Mehmet Kaya')
            ->set('yetkiliBakim', 'Teknik Bakım Ekibi — Dahili 118')
            ->call('kaydet', false);

        $ekipman = IsEkipmani::where('firma_id', $firma->id)->firstOrFail();
        $loto = $ekipman->lotoBilgileri();

        $this->assertSame('380V Elektrik + 6 bar Pnömatik', $loto['enerji_kaynaklari']);
        $this->assertSame('Pano P-12 Ana Şalter + Hava Şartlandırıcı Vanası', $loto['izolasyon_noktasi']);
        $this->assertSame('Ön kumanda paneli + sol kolon E-Stop', $loto['acil_durdurma']);
        $this->assertSame('Ahmet Yılmaz, Mehmet Kaya', $loto['yetkili_operatorler']);
        $this->assertSame('Teknik Bakım Ekibi — Dahili 118', $loto['yetkili_bakim']);

        // Düzenleme formu LOTO alanlarını geri yükler
        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->call('duzenle', $ekipman->id)
            ->assertSet('enerjiKaynaklari', '380V Elektrik + 6 bar Pnömatik')
            ->assertSet('izolasyonNoktasi', 'Pano P-12 Ana Şalter + Hava Şartlandırıcı Vanası')
            ->assertSet('acilDurdurma', 'Ön kumanda paneli + sol kolon E-Stop')
            ->assertSet('yetkiliOperatorler', 'Ahmet Yılmaz, Mehmet Kaya')
            ->assertSet('yetkiliBakim', 'Teknik Bakım Ekibi — Dahili 118');
    }

    public function test_genisletilen_ek3_sablonlari_ve_ts_en_standartlari_hazirdir(): void
    {
        $tipler = config('ekipman_afis.tipler', []);
        $this->assertGreaterThanOrEqual(105, count($tipler));

        foreach ([
            'buhar-kazani' => 'TS EN 12953',
            'hava-tanki' => 'TS 1203 EN 286-1',
            'otoklav' => 'TS EN 13445',
            'elektrik-panosu' => 'TS HD 60364-6',
            'yangin-pompasi' => 'TS EN 12845',
            'mekanik-pres' => 'TS EN ISO 16092-2',
            'giyotin-makas' => 'TS EN 13985',
            'abkant-pres' => 'TS EN 12622',
            'kiyma-makinesi' => 'TS EN 12331',
            'hamur-yogurma' => 'TS EN 453',
            'endustriyel-firin' => 'TS EN 746',
            'paketleme-makinesi' => 'TS EN 415',
        ] as $anahtar => $standart) {
            $this->assertArrayHasKey($anahtar, $tipler);
            $this->assertSame($standart, $tipler[$anahtar]['standart']);
            $this->assertNotEmpty($tipler[$anahtar]['varsayilan_yapin']);
            $this->assertNotEmpty($tipler[$anahtar]['varsayilan_yapmayin']);
            $this->assertNotEmpty($tipler[$anahtar]['varsayilan_kkd']);
        }

        $bilgi = EkipmanEk3Meta::ek3StandartBilgisi('T1_BASINCLI_KAP', 'Buhar Kazanı');
        $this->assertSame('TS EN 12953', $bilgi['standart']);
    }

    public function test_birlesik_makine_guvenlik_karti_a4_a5_ve_tr_en_bi_tek_sayfa_pdf_uretir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Örnek Makina Sanayi A.Ş.']);
        $ekipman = IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'basincli_kap',
            'tip' => 'Buhar Kazanı',
            'ekipman_adi' => 'Buhar Kazanı #1',
            'seri_no' => 'BK-2026-01',
            'marka_model' => 'Alarko / BK500',
            'konum' => 'Kazan Dairesi / Zemin Kat',
            'kapasite' => '8 bar · 2000 kg/h',
            'son_muayene_tarihi' => now()->subMonths(2)->toDateString(),
            'muayene_periyodu_ay' => 12,
            'muayene_yapan' => 'TÜRKAK Akredite Muayene',
            'sonuc' => 'uygun',
            'ozel_notlar' => EkipmanEk3Meta::birlestir([
                'ek3_kalemi' => 'T1_BASINCLI_KAP',
                'ekipnet_no' => 'K26001234',
                'akreditasyon_no' => 'AB-0123-M',
                'enerji_kaynaklari' => 'Doğalgaz + 380V Elektrik + 8 bar Buhar',
                'izolasyon_noktasi' => 'Ana Gaz Vanası V-01 + Pano K-01',
                'acil_durdurma' => 'Kazan Dairesi Giriş Kapısı Yanı',
                'yetkili_operatorler' => 'Belgeli Kazan Operatörleri',
                'yetkili_bakim' => 'Mekanik Bakım Birimi',
            ]),
            'aktif' => true,
        ]);

        // HTML görünümünde ISO 7010 SVG, LOTO, TS EN standart ve Canlı QR bulunuyor
        $veri = MakineGuvenlikKartiUretici::veriler($ekipman, ['boyut' => 'a4', 'dil' => 'bi']);
        $html = view('pdf.ekipman.guvenlik-karti', $veri)->render();
        $this->assertStringContainsString('data:image/svg+xml;base64,', $html);
        $this->assertStringContainsString('TS EN 12953', $html);
        $this->assertStringContainsString('Ana Gaz Vanası V-01 + Pano K-01', $html);
        $this->assertStringContainsString($ekipman->operatorAdresi(), $html);
        $this->assertStringContainsString('MACHINE SAFETY CARD', $html);

        // A4 TR, A5 EN, A4 Çift Dilli PDF'lerin tamamı geçerli ve TEK SAYFA
        foreach ([
            ['boyut' => 'a4', 'dil' => 'tr'],
            ['boyut' => 'a5', 'dil' => 'en'],
            ['boyut' => 'a4', 'dil' => 'bi'],
        ] as $secenek) {
            $pdf = MakineGuvenlikKartiUretici::pdfIcerik($ekipman, $secenek);
            $this->assertStringStartsWith('%PDF-', $pdf);
            $this->assertSame(
                1,
                preg_match_all('/\/Type\s*\/Page[^s]/', $pdf),
                "Güvenlik kartı tek sayfaya sığmalı ({$secenek['boyut']} / {$secenek['dil']})",
            );
        }
    }

    public function test_kirmizi_etiket_uygun_degil_veya_vizesi_dolmus_ekipmanda_otomatik_acilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $ekipman = IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'kaldirma_iletme',
            'tip' => 'Forklift',
            'ekipman_adi' => 'Dizel Forklift 3T',
            'son_muayene_tarihi' => now()->subMonths(15)->toDateString(),
            'muayene_periyodu_ay' => 12,
            'sonuc' => 'uygun_degil',
            'aktif' => true,
        ]);

        $veri = MakineGuvenlikKartiUretici::veriler($ekipman);
        $this->assertTrue($veri['kirmiziEtiket']);

        $html = view('pdf.ekipman.guvenlik-karti', $veri)->render();
        $this->assertStringContainsString('KIRMIZI ETİKET', $html);
        $this->assertStringContainsString('KULLANILAMAZ', $html);
    }

    public function test_whatsapp_png_ciktisi_a4_ve_a5_gecerli_png_ve_dogru_boyutta_uretir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Test Gıda Sanayi']);
        $ekipman = IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'uretim_atolye',
            'tip' => 'Hamur Yoğurma Makinesi',
            'ekipman_adi' => 'Hamur Yoğurma #2',
            'seri_no' => 'HY-2026',
            'son_muayene_tarihi' => now()->subMonth()->toDateString(),
            'muayene_periyodu_ay' => 12,
            'sonuc' => 'uygun',
            'aktif' => true,
        ]);

        $pngA4 = MakineGuvenlikKartiUretici::pngIcerik($ekipman, ['boyut' => 'a4', 'dil' => 'tr']);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $pngA4);
        $infoA4 = getimagesizefromstring($pngA4);
        $this->assertSame(1240, $infoA4[0]);
        $this->assertSame(1754, $infoA4[1]);

        $pngA5 = MakineGuvenlikKartiUretici::pngIcerik($ekipman, ['boyut' => 'a5', 'dil' => 'en']);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $pngA5);
        $infoA5 = getimagesizefromstring($pngA5);
        $this->assertSame(874, $infoA5[0]);
        $this->assertSame(1240, $infoA5[1]);
    }

    public function test_ui_ekranlarindan_guvenlik_karti_pdf_ve_png_indirilebilir(): void
    {
        Storage::fake('public');
        $firma = Firma::factory()->for($this->uzman)->create();
        $ekipman = IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'uretim_atolye',
            'tip' => 'Giyotin Makas',
            'ekipman_adi' => 'Giyotin Makas 3000mm',
            'son_muayene_tarihi' => now()->subMonth()->toDateString(),
            'muayene_periyodu_ay' => 12,
            'sonuc' => 'uygun',
            'aktif' => true,
        ]);

        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->set('kartBoyut', 'a5')
            ->set('kartDil', 'bi')
            ->call('guvenlikKartiIndir', $ekipman->id, 'pdf')
            ->assertFileDownloaded('makine-guvenlik-karti-giyotin-makas-3000mm-a5-bi.pdf')
            ->call('guvenlikKartiIndir', $ekipman->id, 'png')
            ->assertFileDownloaded('makine-guvenlik-karti-giyotin-makas-3000mm-a5-bi.png');

        Livewire::test(PeriyodikKontrol::class)
            ->set('firmaId', $firma->id)
            ->call('guvenlikKartiPdf', $ekipman->id, 'a4', 'tr')
            ->assertFileDownloaded('makine-guvenlik-karti-giyotin-makas-3000mm.pdf')
            ->call('guvenlikKartiPng', $ekipman->id, 'a5', 'en')
            ->assertFileDownloaded('makine-guvenlik-karti-giyotin-makas-3000mm-a5-en.png');

        // EkipmanAfisleri: A5 + EN PDF ve PNG indirme
        EkipmanAfisKutuphanesi::kayitlariHazirla();
        $afis = EkipmanAfisi::where('anahtar', 'forklift')->firstOrFail();
        $afis->forceFill([
            'yapin' => ['Emniyet kemerini takın', 'Hız limitine uyun'],
            'yapmayin' => ['Çatal üzerinde insan taşımayın'],
            'kkd' => ['Baret', 'İş ayakkabısı', 'Yüksek görünürlüklü yelek'],
        ])->save();

        Livewire::test(EkipmanAfisleri::class)
            ->set('ciktiBoyut', 'a5')
            ->set('ciktiDil', 'en')
            ->call('onizle', $afis->id)
            ->assertFileDownloaded('afis-forklift-a5-en.pdf')
            ->call('pngIndir', $afis->id)
            ->assertFileDownloaded('afis-forklift-a5-en.png');
    }
}
