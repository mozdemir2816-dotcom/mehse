<?php

namespace Tests\Feature;

use App\Filament\Pages\FirmaEkipmanlari;
use App\Filament\Pages\PeriyodikKontrol;
use App\Filament\Pages\RiskSihirbazi;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsgProfesyoneli;
use App\Models\RiskDegerlendirmesi;
use App\Models\RiskMaddesi;
use App\Models\RiskSablonu;
use App\Models\Teblig;
use App\Models\Tehlike;
use App\Models\TehlikeKategorisi;
use App\Models\User;
use App\Support\EkipmanKatalogu;
use App\Support\FirmaEvrakZipUretici;
use App\Support\FirmaIsgDosyasi;
use App\Support\RaporKayitlari;
use App\Support\RiskDegerlendirmesiUretici;
use App\Support\RiskEkibiOtomatik;
use App\Support\RiskTebligServisi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;
use ZipArchive;

class Faz2RiskDegerlendirmesiTest extends TestCase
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
            'unvan' => 'Faz 2 Metal Makina A.Ş.',
            'tehlike_sinifi' => 'tehlikeli',
            'nace_kodu' => '25.62.01',
            'isveren_ad' => 'Ahmet Yılmaz',
            'eposta' => 'isveren@faz2metal.test',
        ]);
    }

    private function streamIcerigi(StreamedResponse $yanit): string
    {
        ob_start();
        $yanit->sendContent();

        return (string) ob_get_clean();
    }

    public function test_yeni_ekipman_eklenince_risk_maddesi_yoksa_uyari_ve_ekleme_aksiyonu_gosterir(): void
    {
        $rd = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'yontem' => 'matris_5x5',
            'rapor_tarihi' => now()->toDateString(),
            'durum' => 'yayinlandi',
        ]);
        $rd->maddeler()->create([
            'sira' => 1,
            'bolum' => 'Ofis',
            'tehlike' => 'Kablo dağınıklığı',
            'olasilik' => 2,
            'siddet' => 2,
            'durum' => 'acik',
        ]);

        // 1) Periyodik Kontrol ekranından kütüphanede olmayan CNC eklenince uyarı çıkar
        Livewire::test(PeriyodikKontrol::class, ['firmaId' => $this->firma->id])
            ->call('ekipmanKaydet', [
                'kategori' => 'uretim_atolye',
                'ekipman_adi' => 'CNC Torna 1',
                'tip' => 'CNC Torna',
            ])
            ->assertNotified('CNC Torna — bağlantılı işler');

        $cnc = IsEkipmani::where('firma_id', $this->firma->id)->where('ekipman_adi', 'CNC Torna 1')->firstOrFail();
        $durum = EkipmanKatalogu::ekipmanRiskteVarMi($this->firma, $cnc);
        $this->assertFalse($durum['var']);
        $this->assertSame($rd->id, $durum['rd']?->id);
        $this->assertStringContainsString('ekipman=CNC', EkipmanKatalogu::ekipmanRiskEkleUrl($this->firma, $cnc, $rd, false));

        // 2) Firma Ekipmanları ekranından yeni makine eklenince de aynı uyarı bildirimi gider
        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $this->firma->id])
            ->set('ekipmanAdi', 'Lazer Kesim 2')
            ->set('ekipmanTuru', 'Lazer Kesim')
            ->call('kaydet')
            ->assertNotified('Lazer Kesim — Risk Değerlendirmesi Uyarısı');

        // 3) Risk maddesi eklenince artık kapsanmış kabul edilir
        $rd->maddeler()->create([
            'sira' => 2,
            'bolum' => 'Atölye',
            'faaliyet' => 'CNC Torna kullanımı',
            'tehlike' => 'CNC Torna dönen aksama kapılma',
            'olasilik' => 3,
            'siddet' => 4,
            'durum' => 'acik',
        ]);
        $this->assertTrue(EkipmanKatalogu::ekipmanRiskteVarMi($this->firma, $cnc)['var']);
    }

    public function test_kutuphane_eksik_ekipman_uyarisi_yalniz_ilgili_ekipman_araninca_gorunur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['nace_kodu' => '28.29.01']);
        $k = TehlikeKategorisi::create([
            'anahtar' => 'metal_genel_faz2',
            'ad' => 'Metal Genel',
            'sira' => 1,
            'yontem' => 'matris_5x5',
            'nace_gruplari' => ['metal'],
        ]);
        Tehlike::create(['tehlike_kategorisi_id' => $k->id, 'kod' => 'M-1', 'tehlike' => 'Dönen aksam']);

        IsEkipmani::create([
            'firma_id' => $firma->id,
            'ekipman_adi' => 'CNC Tezgahı',
            'tip' => 'cnc',
            'kategori' => 'uretim_atolye',
            'aktif' => true,
        ]);

        // Varsayılan açılışta (cnc aranmamışken) sabit kırmızı ekipman uyarısı görünmez
        Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->set('yontemSecim', 'hizli')
            ->set('adim', 3)
            ->assertDontSee("'cnc' kütüphanede tanımlı değil")
            // Kullanıcı 'cnc' aradığında ilgili uyarı görünür
            ->set('aiEkipmanAdi', 'cnc')
            ->assertSee("'cnc' kütüphanede tanımlı değil")
            // Başka sektör seçildiğinde sabit kırmızı uyarı kaybolur
            ->set('aiSektor', 'ofis')
            ->set('aiSektorOtomatik', false)
            ->assertDontSee("'cnc' kütüphanede tanımlı değil");
    }

    public function test_sablon_hizli_kurulum_ve_kaydet_oncesi_otomatik_tekillestirme(): void
    {
        $kat = TehlikeKategorisi::create([
            'anahtar' => 'ekipman_cnc_test',
            'ad' => 'Ekipman – CNC',
            'sira' => 1,
            'yontem' => 'matris_5x5',
            'nace_gruplari' => ['ortak'],
        ]);
        $t1 = Tehlike::create([
            'tehlike_kategorisi_id' => $kat->id,
            'kod' => 'CNC-1',
            'bolum' => 'Üretim',
            'faaliyet' => 'Talaşlı İmalat',
            'tehlike' => 'Dönen aynaya el sıkışması',
            'risk' => 'Uzuv kaybı',
            'olasilik' => 3,
            'siddet' => 5,
        ]);

        $sablon = RiskSablonu::create([
            'user_id' => $this->uzman->id,
            'ad' => 'Metal Şablonu',
            'sektor' => 'uretim',
            'yontem' => 'matris_5x5',
            'maddeler' => [
                [
                    'bolum' => 'Atölye',
                    'faaliyet' => 'Talaşlı İmalat',
                    'tehlike' => 'Dönen aynaya el sıkışması',
                    'risk' => 'Yaralanma',
                    'olasilik' => 3,
                    'siddet' => 5,
                ],
                [
                    'bolum' => 'Atölye',
                    'faaliyet' => 'Talaş Temizliği',
                    'tehlike' => 'Talaş sıçraması',
                    'risk' => 'Göz yaralanması',
                    'olasilik' => 3,
                    'siddet' => 3,
                ],
            ],
        ]);

        // Kütüphaneden t1 eklendikten sonra şablon uygulanınca aynı tehlike+faaliyet mükerrer eklenmez
        $comp = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $this->firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('tehlikeEkle', $t1->id)
            ->call('sablonUygula', $sablon->id);

        $this->assertCount(2, $comp->get('secilenler'));

        // Aynı madde elle ikinci kez dizide olsa bile kaydet() öncesinde otomatik temizlenir
        $secilenler = $comp->get('secilenler');
        $secilenler[] = $secilenler[0];
        $comp->set('secilenler', $secilenler)
            ->set('adim', 6)
            ->call('kaydet')
            ->assertNoRedirect();

        $rd = RiskDegerlendirmesi::firstOrFail();
        $this->assertSame($rd->id, $comp->get('kaydedilenRdId'));
        $this->assertCount(2, $rd->maddeler);
    }

    public function test_adim6_kayit_sonrasi_kilitle_ve_resmi_teblig_gonderir_ve_igu_portfoyu_korunur(): void
    {
        // Başka sahibin (OSGB sahibi) tanımladığı İGU + firma, paylaşımlı uzmana atanır
        $sahip = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $igu = IsgProfesyoneli::factory()->create(['user_id' => $sahip->id, 'tip' => 'igu', 'ad_soyad' => 'OSGB Uzman Ali']);
        $paylasilanFirma = Firma::factory()->for($sahip)->create([
            'unvan' => 'Paylaşımlı OSGB Firması A.Ş.',
            'igu_id' => $igu->id,
            'eposta' => 'osgb-musteri@test.local',
        ]);
        $this->uzman->paylasilanFirmalar()->attach($paylasilanFirma->id);

        $kat = TehlikeKategorisi::create([
            'anahtar' => 'genel_faz2',
            'ad' => 'Genel',
            'sira' => 1,
            'yontem' => 'matris_5x5',
            'nace_gruplari' => ['ortak'],
        ]);
        $t = Tehlike::create([
            'tehlike_kategorisi_id' => $kat->id,
            'kod' => 'G-1',
            'bolum' => 'Saha',
            'tehlike' => 'Yüksekte korumasız çalışma',
            'risk' => 'Ölümcül düşme',
            'olasilik' => 5,
            'siddet' => 5,
        ]);

        // Paylaşımlı uzman olarak sihirbazda firma seçilince OSGB İGU'su null düşmemeli
        $comp = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $paylasilanFirma->id)
            ->set('yontem', 'matris_5x5')
            ->assertSet('iguId', $igu->id)
            ->call('tehlikeEkle', $t->id)
            ->set('secilenler.0.olasilik', 5)
            ->set('secilenler.0.siddet', 5)
            ->set('adim', 6)
            ->call('kaydet')
            ->assertSee('PDF İndir')
            ->assertSee('Excel İndir')
            ->assertSee('İmzala & Kilitle')
            ->assertSee("İşveren Tebliğ Kutusu'na Gönder", false);

        $rd = RiskDegerlendirmesi::firstOrFail();
        $this->assertSame($igu->id, $rd->igu_id, 'Portföydeki İGU kayıtta null düşmemelidir.');

        // Adım 6'dan doğrudan İmzala & Kilitle + İşveren Tebliğ Kutusu'na Gönder
        $comp->call('kaydedilenImzalaKilitle');
        $this->assertTrue($rd->fresh()->kilitliMi());

        $comp->call('kaydedilenTebligGonder');
        $teblig = Teblig::where('company_id', $paylasilanFirma->id)->firstOrFail();
        $this->assertSame('SENT', $teblig->status);
        $this->assertSame('HAYATI_TEHLIKE', $teblig->category);
        $this->assertNotEmpty($teblig->content_hash);
        $this->assertDatabaseHas('teblig_loglari', [
            'teblig_id' => $teblig->id,
            'event_type' => 'SENT',
        ]);
    }

    public function test_isyeri_hekimi_risk_modulunde_salt_okunur_yetkiye_sahiptir(): void
    {
        $hekim = User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI, 'aktif' => true]);
        $hekim->paylasilanFirmalar()->attach($this->firma->id);

        $rd = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'yontem' => 'matris_5x5',
            'rapor_tarihi' => now()->toDateString(),
            'durum' => 'yayinlandi',
        ]);

        $this->actingAs($hekim);

        // Salt-okunur görüntüleme ekranları 200 OK
        $this->get('/admin/risk-degerlendirme')->assertOk();
        $this->get('/admin/risk-degerlendirmelerim')->assertOk();
        $this->get('/admin/risk-degerlendirmelerim/'.$rd->id.'/edit')->assertOk();

        // Oluşturma ve Excel yükleme doğrudan URL ile 403 Forbidden
        $this->get('/admin/risk-degerlendirmelerim/create')->assertForbidden();
        $this->get('/admin/risk-degerlendirmelerim/excel-yukle')->assertForbidden();

        // Livewire yazma / AI / kayıt çağrıları 403 Forbidden
        Livewire::test(RiskSihirbazi::class)
            ->assertSee('Salt-Okunur Erişim')
            ->call('kaydet')
            ->assertForbidden();

        // Resmi Risk Tebliği gönderimi de hekimde engelli
        $this->expectException(AuthorizationException::class);
        RiskTebligServisi::gonder($rd, $hekim);
    }

    public function test_denetim_zip_yalniz_yururlukteki_riski_alir_ve_hastane_ile_disk_onbellegi_kullanir(): void
    {
        Storage::fake('local');

        $taslak = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'yontem' => 'matris_5x5',
            'belge_no' => 'RD-TASLAK-01',
            'rapor_tarihi' => now()->subDays(5)->toDateString(),
            'durum' => 'taslak',
        ]);
        $arsiv = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'yontem' => 'matris_5x5',
            'belge_no' => 'RD-ARSIV-01',
            'rapor_tarihi' => now()->subYear()->toDateString(),
            'durum' => 'arsiv',
            'kilitli_at' => now()->subYear(),
        ]);
        $yayinli = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'yontem' => 'matris_5x5',
            'belge_no' => 'RD-YAYINLI-01',
            'rapor_tarihi' => now()->toDateString(),
            'durum' => 'yayinlandi',
        ]);

        // Disk önbelleği (200+ maddeli büyük raporlar için timeout koruması)
        $cacheYol = RiskDegerlendirmesiUretici::onbellekYolu($yayinli, true);
        Storage::disk('local')->put($cacheYol, '%PDF-1.4 CACHED-BIG-REPORT');
        $yayinli->forceFill(['pdf_yolu' => $cacheYol, 'pdf_hazir_at' => now()])->saveQuietly();
        $this->assertTrue($yayinli->fresh()->pdfHazirMi(true));

        // 1) RaporKayitlari::firmaIcin yalnızca yürürlükteki RD'yi döndürür
        $rdKayitlari = collect(RaporKayitlari::firmaIcin($this->firma))
            ->filter(fn (array $s) => $s['kayit'] instanceof RiskDegerlendirmesi)
            ->pluck('kayit.id')
            ->all();
        $this->assertSame([$yayinli->id], $rdKayitlari);

        // 2) Denetim ZIP'i önbellekten hızlıca okur, taslak/arşivi almaz
        $zipBytes = $this->streamIcerigi(FirmaEvrakZipUretici::denetimDosyasiZip($this->firma));
        $tmp = tempnam(sys_get_temp_dir(), 'faz2-zip').'.zip';
        file_put_contents($tmp, $zipBytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmp) === true);

        $rdDosyalari = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $ad = $zip->getNameIndex($i);
            if (str_contains($ad, 'risk-degerlendirmesi')) {
                $rdDosyalari[$ad] = $zip->getFromIndex($i);
            }
        }
        $zip->close();
        @unlink($tmp);

        $this->assertCount(1, $rdDosyalari);
        $this->assertSame('%PDF-1.4 CACHED-BIG-REPORT', array_values($rdDosyalari)[0]);

        // 3) Hastane şablonlu rapor FirmaIsgDosyasi ve RiskDegerlendirmesiUretici üzerinden HastaneRiskPdfUretici'yi kullanır
        $hastaneFirma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Özel Şifa Hastanesi',
            'risk_cikti_sablonu' => 'hastane',
        ]);
        $hastaneRd = RiskDegerlendirmesi::create([
            'firma_id' => $hastaneFirma->id,
            'yontem' => 'fine_kinney',
            'rapor_tarihi' => now()->toDateString(),
            'durum' => 'yayinlandi',
        ]);
        $hastaneRd->maddeler()->create([
            'sira' => 1,
            'bolum' => 'Acil Servis',
            'tehlike' => 'Kesici delici alet yaralanması',
            'olasilik' => 3,
            'frekans' => 6,
            'siddet' => 7,
            'durum' => 'acik',
        ]);
        $this->assertTrue($hastaneRd->fresh()->hastaneMi());
        $pdfYanit = FirmaIsgDosyasi::pdf($hastaneFirma, 'risk:'.$hastaneRd->id);
        $this->assertNotNull($pdfYanit);
        $this->assertStringStartsWith('%PDF-', $this->streamIcerigi($pdfYanit));
    }

    public function test_pdf_yazim_temizleyici_ekip_isveren_otomatik_ve_pdf_adimi_buton_duzeltmesi(): void
    {
        // 1) RiskEkibiOtomatik İşveren / İşveren Vekili rolünü otomatik dahil eder
        $ekip = RiskEkibiOtomatik::uyeler($this->firma);
        $this->assertArrayHasKey('İşveren / İşveren Vekili', $ekip);
        $this->assertSame('Ahmet Yılmaz', $ekip['İşveren / İşveren Vekili'][0]['ad_soyad']);

        // 2) OCR yazım hataları ve tekrarlı Makina Emniyeti Yön. metni temizlenir
        $this->assertSame(
            'Kaçak akım rölesi ve uyarı levhası kontrol edilmelidir.',
            RiskMaddesi::pdfMetinTemizle('Kaçak akım rõlesi ve uyan levhası kontrol edilmelidir.'),
        );
        $kisaMevzuat = RiskMaddesi::pdfKisaMevzuat('Makina Emniyeti Yönetmeliği (2006/42/AT): Makina Emniyeti Yön.: Acil durdurma ve uyan işareti bulunmalıdır.');
        $this->assertStringStartsWith('Makina Emn. Yön.:', $kisaMevzuat);
        $this->assertStringContainsString('uyarı işareti', $kisaMevzuat);
        $this->assertStringNotContainsString('Makina Emn. Yön.: Makina Emn. Yön.:', $kisaMevzuat);

        // 3) PDF blade şablonunda ONAY bloğu bölünme koruması ve geniş O/F/Ş sütunları mevcut
        $blade = file_get_contents(resource_path('views/pdf/risk-degerlendirmesi.blade.php'));
        $this->assertStringContainsString('page-break-inside:avoid', $blade);
        $this->assertStringContainsString('table.risk th.sayi { white-space: nowrap; }', $blade);

        // 4) Sihirbaz 'pdf' adımında erken 'Devam Et' butonu görünmez
        Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $this->firma->id)
            ->set('yontem', 'matris_5x5')
            ->set('yontemSecim', 'pdf')
            ->set('adim', 3)
            ->assertDontSee('wire:click="ileri"', false);
    }

    public function test_kimyasal_risk_bekleyen_ve_sds_eksik_uyarisi_ile_sicil_sds_yukle_aksiyonu(): void
    {
        $tiner = \App\Models\KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Selülozik Tiner',
            'fiziksel_hal' => 'sivi',
            'ghs' => ['ghs02', 'ghs07'],
            'aktif' => true,
        ]);

        // Kimyasal Yönetimi kartında "1 ürün değerlendirme bekliyor" görünür
        Livewire::test(\App\Filament\Pages\KimyasalYonetimi::class, ['firmaId' => $this->firma->id])
            ->assertOk()
            ->assertSee('1 ürün değerlendirme bekliyor');

        // Kimyasal Risk Değerlendirmesi ekranında hem bekleyen ürün hem SDS eksik uyarısı görünür
        Livewire::test(\App\Filament\Pages\KimyasalRiskDegerlendirmesi::class, ['firmaId' => $this->firma->id])
            ->assertOk()
            ->assertSee('1 ürün değerlendirme bekliyor')
            ->assertSee('1 ürünün SDS / GBF belgesi eksik')
            ->assertSee('Selülozik Tiner')
            ->call('tumEnvanteriAktar')
            ->assertDontSee('1 ürün değerlendirme bekliyor');

        // Kimyasal Sicili tablosunda EKSİK rozetinin yanında doğrudan "SDS Yükle" aksiyonu çıkar
        Livewire::test(\App\Filament\Pages\KimyasalSicili::class, ['firmaId' => $this->firma->id])
            ->assertOk()
            ->assertSee('EKSİK')
            ->assertSee('SDS Yükle')
            ->assertSee("mountAction('sdsYukle', { id: {$tiner->id} })", false);
    }

    public function test_pkd_sicili_ghs02_yanici_kimyasal_uyarisi_gosterir(): void
    {
        \App\Models\KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Aseton Solvent',
            'fiziksel_hal' => 'sivi',
            'ghs' => ['ghs02'],
            'aktif' => true,
        ]);

        Livewire::test(\App\Filament\Pages\PkdSicili::class, ['firmaId' => $this->firma->id])
            ->assertOk()
            ->assertSee('Envanterde Yanıcı / Patlayıcı (GHS01–GHS03) Kimyasal Tespit Edildi')
            ->assertSee('Aseton Solvent (GHS02)')
            ->assertSee('Henüz PKD kaydı yok');
    }

    public function test_kayitli_degerlendirmeler_durum_sekmeleri_ve_risk_havuzu_kapsam_bilgisi(): void
    {
        $taslak = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'yontem' => 'matris_5x5',
            'belge_no' => 'RD-TSL-01',
            'durum' => 'taslak',
        ]);
        $yayin = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'yontem' => 'matris_5x5',
            'belge_no' => 'RD-YAY-01',
            'durum' => 'yayinlandi',
        ]);
        $arsiv = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'yontem' => 'matris_5x5',
            'belge_no' => 'RD-ARS-01',
            'durum' => 'arsiv',
        ]);

        // Kayıtlı Değerlendirmeler: Taslak / Yürürlükte / Arşiv sekmeleri doğru süzer
        Livewire::test(\App\Filament\Resources\RiskDegerlendirmesis\Pages\ListRiskDegerlendirmesis::class)
            ->assertOk()
            ->set('activeTab', 'taslak')
            ->assertCanSeeTableRecords([$taslak])
            ->assertCanNotSeeTableRecords([$yayin, $arsiv])
            ->set('activeTab', 'yayinlandi')
            ->assertCanSeeTableRecords([$yayin])
            ->assertCanNotSeeTableRecords([$taslak, $arsiv])
            ->set('activeTab', 'arsiv')
            ->assertCanSeeTableRecords([$arsiv])
            ->assertCanNotSeeTableRecords([$taslak, $yayin]);

        // Risk & Evrak Havuzu: paylaşılan kartta firma adının yanında Bölüm / Birim / Kapsam görünür
        $digerUzman = User::factory()->create(['rol' => 'uzman']);
        $digerFirma = Firma::factory()->for($digerUzman)->create(['unvan' => 'Ortak Şantiye A.Ş.']);
        $havuzRd = RiskDegerlendirmesi::create([
            'firma_id' => $digerFirma->id,
            'yontem' => 'fine_kinney',
            'proje_adi' => 'B Blok Kaba İnşaat',
            'kapsam_notu' => 'Kazı ve kalıp işleri',
            'rapor_tarihi' => now()->toDateString(),
            'durum' => 'yayinlandi',
        ]);
        $havuzRd->maddeler()->create([
            'sira' => 1,
            'bolum' => 'Temel Kazısı',
            'tehlike' => 'Şev kayması',
            'olasilik' => 3,
            'frekans' => 6,
            'siddet' => 15,
            'durum' => 'acik',
        ]);

        Livewire::test(\App\Filament\Pages\EkipEvraklari::class)
            ->assertOk()
            ->assertSee('Ortak Şantiye A.Ş.')
            ->assertSee('B Blok Kaba İnşaat')
            ->assertSee('Kazı ve kalıp işleri')
            ->assertSee('Bölüm: Temel Kazısı');
    }
}
