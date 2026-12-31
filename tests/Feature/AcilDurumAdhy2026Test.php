<?php

namespace Tests\Feature;

use App\Filament\Pages\AcilDurumPlani as AcilDurumSayfasi;
use App\Models\AcilDurumKrokisi;
use App\Models\AcilDurumPlani;
use App\Models\Firma;
use App\Models\User;
use App\Support\AcilDurumBelgeWord;
use App\Support\AcilDurumDogrulama;
use App\Support\AcilDurumHazirlik;
use App\Support\TatbikatPeriyodu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AcilDurumAdhy2026Test extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['rol' => 'sahip']);
        $this->actingAs($this->uzman);
    }

    public function test_31_12_2026_tatbikat_periyotlari_ayrisir_ve_oed_kapsami_otomatik_basilir(): void
    {
        $buyuk = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 120,
            'nace_kodu' => '25.11',
        ]);
        $kucuk = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'az_tehlikeli',
            'calisan_sayisi' => 45,
            'nace_kodu' => '47.11',
        ]);
        $orta = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'tehlikeli',
            'calisan_sayisi' => 80,
            'nace_kodu' => '10.71',
        ]);

        $this->assertSame(2, TatbikatPeriyodu::digerPeriyotYil($buyuk));
        $this->assertSame(4, TatbikatPeriyodu::digerPeriyotYil($orta));
        $this->assertSame(6, TatbikatPeriyodu::digerPeriyotYil($kucuk));
        $this->assertTrue(TatbikatPeriyodu::oedZorunluMu($buyuk));
        $this->assertFalse(TatbikatPeriyodu::oedZorunluMu($kucuk));

        $planBuyuk = AcilDurumPlani::firmaIcin($buyuk);
        $planBuyuk->forceFill([
            'oed_konum' => 'Ana giriş güvenlik yanı (ATEX dışı)',
            'uygulama' => ['oed_konum' => 'Ana giriş güvenlik yanı (ATEX dışı)', 'oed_bakim_notu' => 'Aylık ped/batarya kontrolü'],
        ])->save();

        $htmlBuyuk = view('pdf.acil-durum-plani', ['plan' => $planBuyuk->fresh('firma'), 'firma' => $buyuk])->render();
        $this->assertStringNotContainsString('Yılda En Az Bir (Md.13/1)', $htmlBuyuk);
        $this->assertStringContainsString('YANGIN TATBİKATI PERİYODU', $htmlBuyuk);
        $this->assertStringContainsString('Her Yıl (En Geç 12 Ayda Bir)', $htmlBuyuk);
        $this->assertStringContainsString('DİĞER ACİL DURUM TATBİKATLARI', $htmlBuyuk);
        $this->assertStringContainsString('2 Yılda Bir', $htmlBuyuk);
        $this->assertStringContainsString('Ana giriş güvenlik yanı (ATEX dışı)', $htmlBuyuk);
        $this->assertStringContainsString('patlayıcı/parlayıcı (ATEX/Ex)', $htmlBuyuk);
        // Bölüm 5.1 & 4.1 standart hükümleri
        $this->assertStringContainsString('her zaman kullanıma hazır, görünür, kolay ulaşılabilir, önü engellenmemiş', $htmlBuyuk);
        $this->assertStringContainsString('Sağlık ve Güvenlik İşaretleri Yönetmeliği', $htmlBuyuk);

        // < 100 çalışan: OED kapsam dışı bilgi notu + 6 yılda bir
        $planKucuk = AcilDurumPlani::firmaIcin($kucuk);
        $htmlKucuk = view('pdf.acil-durum-plani', ['plan' => $planKucuk->fresh('firma'), 'firma' => $kucuk])->render();
        $this->assertStringContainsString('6 Yılda Bir', $htmlKucuk);
        $this->assertStringContainsString('100 çalışan altı olduğu için OED bulundurma zorunluluğu kapsam dışındadır', $htmlKucuk);

        // Word (.docx) çıktısı da yeni ADHY metinlerini içerir
        $docx = (new AcilDurumBelgeWord)->uret($planBuyuk->fresh(), resource_path('belge/acil-durum-plani-fom.docx'));
        $tmp = tempnam(sys_get_temp_dir(), 'adep26');
        file_put_contents($tmp, $docx);
        $zip = new \ZipArchive;
        $zip->open($tmp);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($tmp);
        $this->assertStringContainsString('31.12.2026', $xml);
        $this->assertStringContainsString('Ana giriş güvenlik yanı (ATEX dışı)', $xml);
    }

    public function test_insaat_santiye_dinamik_alanlari_celiski_giderir_ve_uygulanmaz_senaryo_basar(): void
    {
        $santiye = Firma::factory()->for($this->uzman)->create([
            'nace_kodu' => '41.20.02',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 35,
        ]);

        Livewire::test(AcilDurumSayfasi::class)
            ->set('firmaId', $santiye->id)
            ->set('uygulama.dogalgaz_durumu', 'insaat_ilk_asama_yok')
            ->set('uygulama.gaz_vanasi', 'Kazan dairesi girişi') // kasıtlı çelişki: PDF'te bastırılmalı
            ->call('santiyeSablonuUygula', 'enerji_tipi_notu')
            ->call('santiyeSablonuUygula', 'ziyaretci_politikasi')
            ->call('santiyeSablonuUygula', 'toplanma_faz_notu')
            ->set('uygulama.ortak_alan_koordinasyonu', true)
            ->set('uygulama.ortak_alan_notu', 'Bitişik parsel şantiye şefliği ile ortak telsiz kanalı.')
            ->set('uygulama.ek5_hekim_ad', 'Dr. Selin Demir')
            ->call('senaryoUygulanabilirToggle', 'radyasyon')
            ->call('senaryoUygulanabilirToggle', 'asansor')
            ->call('kaydet');

        $plan = AcilDurumPlani::where('firma_id', $santiye->id)->firstOrFail();
        $this->assertSame('insaat_ilk_asama_yok', $plan->dogalgaz_durumu);
        $this->assertTrue($plan->ortak_alan_koordinasyonu);
        $this->assertContains('radyasyon', $plan->uygulanmayan_senaryolar);
        $this->assertContains('asansor', $plan->uygulanmayan_senaryolar);

        $html = view('pdf.acil-durum-plani', ['plan' => $plan->fresh('firma'), 'firma' => $santiye])->render();
        $this->assertStringContainsString('İnşaatın mevcut aşamasında doğalgaz/LPG hattı bulunmamaktadır', $html);
        $this->assertStringNotContainsString('Doğalgaz / LPG ana kesme vanası: Kazan dairesi girişi', $html);
        $this->assertStringNotContainsString('doğalgaz/LPG vanası işaretlidir', $html);
        $this->assertStringContainsString(AcilDurumHazirlik::ENERJI_SANTIYE_SABLONU, $html);
        $this->assertStringContainsString('yalnızca refakatçi eşliğinde, temel KKD', $html);
        $this->assertStringContainsString('kazı / kaba / ince işler', $html);
        $this->assertStringContainsString('Ortak Alan ve Komşu İşletmeler Koordinasyon Protokolü', $html);
        $this->assertStringContainsString('Dr. Selin Demir', $html);
        $this->assertStringContainsString('— Bu işyerinde uygulanmamaktadır', $html);
    }

    public function test_telefon_dogrulama_hatali_ornek_veriyi_engeller_ve_uyari_badgeleri_uretilir(): void
    {
        $this->assertTrue(AcilDurumDogrulama::telefonGecerliMi('0532 486 29 14'));
        $this->assertTrue(AcilDurumDogrulama::telefonGecerliMi('0224 234 56 78'));
        $this->assertTrue(AcilDurumDogrulama::telefonGecerliMi('+90 533 987 65 43'));
        $this->assertTrue(AcilDurumDogrulama::telefonGecerliMi('112'));
        $this->assertFalse(AcilDurumDogrulama::telefonGecerliMi('0532 123 45 67'));
        $this->assertFalse(AcilDurumDogrulama::telefonGecerliMi('05xx xxx xx xx'));
        $this->assertFalse(AcilDurumDogrulama::telefonGecerliMi('0555 555 55 55'));
        $this->assertFalse(AcilDurumDogrulama::telefonGecerliMi('12345'));

        $santiye = Firma::factory()->for($this->uzman)->create([
            'nace_kodu' => '41.00.01',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 110,
        ]);

        // Hatalı telefon girilirse kaydetme engellenir
        Livewire::test(AcilDurumSayfasi::class)
            ->set('firmaId', $santiye->id)
            ->set('toplanmaYeri', 'Kaydedilmemeli')
            ->set('uygulama.koordinator_tel', '0555 555 55 55')
            ->call('kaydet');

        $plan = AcilDurumPlani::where('firma_id', $santiye->id)->firstOrFail();
        $this->assertNotSame('Kaydedilmemeli', $plan->toplanma_yeri);

        // Kronoloji çelişkisi (tatbikat > yayın ve revizyon boş) + EK-4 + EK-5 + EK-7 + İnşaat 41.xx + OED uyarıları
        $plan->forceFill([
            'rapor_tarihi' => '2026-01-10',
            'revizyon_no' => null,
            'konular' => ['yangin', 'is_kazasi', 'elektrik'],
            'uygulama' => ['son_tatbikat' => '2026-06-15'],
        ])->save();

        $uyarilar = collect(AcilDurumDogrulama::uyarilar($plan->fresh('firma')))->pluck('kod')->all();
        $this->assertContains('ek4_eksik', $uyarilar);
        $this->assertContains('ek5_hekim_eksik', $uyarilar);
        $this->assertContains('ek7_kroki_eksik', $uyarilar);
        $this->assertContains('insaat_risk_zorunlu', $uyarilar);
        $this->assertContains('kronoloji_celiskisi', $uyarilar);
        $this->assertContains('oed_eksik', $uyarilar);

        // ISO 7010 SVG kroki çizilince ek7_kroki_eksik uyarısı kalkar
        AcilDurumKrokisi::create([
            'firma_id' => $santiye->id,
            'semboller' => [['tip' => 'cikis', 'x' => 10, 'y' => 10]],
        ]);
        $uyarilarSonra = collect(AcilDurumDogrulama::uyarilar($plan->fresh('firma')))->pluck('kod')->all();
        $this->assertNotContains('ek7_kroki_eksik', $uyarilarSonra);
    }

    public function test_yuksekten_dusme_secilince_askida_kalma_malzemeleri_otomatik_eklenir(): void
    {
        // Az tehlikeli ofis: başlangıçta yuksekten_dusme seçili değil
        $ofis = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'az_tehlikeli',
            'nace_kodu' => '69.20',
            'calisan_sayisi' => 15,
        ]);

        $plan = AcilDurumPlani::firmaIcin($ofis);
        $plan->forceFill(['konular' => ['yangin', 'is_kazasi', 'elektrik']])->save();

        $this->assertFalse(\App\Support\AcilEkipDurumu::yuksektenDusmeSeciliMi($ofis));
        $this->assertCount(12, \App\Support\AcilEkipDurumu::kurtarmaAraclariKatalogu($ofis->tehlike_sinifi, false));

        // 1) ADEP'te yuksekten_dusme seçilince ekipman_kkd'ye askıda kalma malzemeleri otomatik eklenir
        $test = Livewire::test(AcilDurumSayfasi::class)
            ->set('firmaId', $ofis->id)
            ->call('konuToggle', 'yuksekten_dusme');

        $ekipmanMetin = (string) $test->get('uygulama.ekipman_kkd');
        $this->assertStringContainsString('Askı Travması Basamak Kayışı (Footloop)', $ekipmanMetin);
        $this->assertStringContainsString('Desender / Kontrollü İniş', $ekipmanMetin);

        // Kaydet sonrası Acil Durum Ekipleri Kurtarma Araçları Envanteri: 12 temel + 4 Elektrik + 5 Yüksekten Düşme = 21 kalem
        $test->call('kaydet');

        $this->assertTrue(\App\Support\AcilEkipDurumu::yuksektenDusmeSeciliMi($ofis->fresh()));

        $ekipSayfa = Livewire::test(\App\Filament\Pages\AcilDurumEkipleri::class)
            ->set('firmaId', $ofis->id);
        $this->assertTrue($ekipSayfa->instance()->yuksektenDusmeVar);
        $this->assertCount(21, $ekipSayfa->instance()->kurtarmaAraclari);
        $ekipSayfa->assertSee('Askı Travması Basamak Kayışı (Footloop)');

        // Kurtarma Envanteri PDF görünümü askıda kalma malzemelerini ve otomatik notu basar
        $envanterHtml = view('pdf.acil-kurtarma-envanteri', [
            'firma' => $ofis->fresh(),
            'kontenjan' => \App\Support\AcilEkipDurumu::ilkyardimciKontenjani($ofis->fresh()),
            'ekipmanlar' => \App\Support\AcilEkipDurumu::kurtarmaAraclariKatalogu($ofis->tehlike_sinifi, true),
            'yuksektenDusmeVar' => true,
            'tarih' => now()->format('d.m.Y'),
        ])->render();
        $this->assertStringContainsString('Senaryo Bazlı Kurtarma Malzemeleri Otomatik Eklendi', $envanterHtml);
        $this->assertStringContainsString('Askı Travması Basamak Kayışı (Footloop)', $envanterHtml);

        // 2) yuksekten_dusme kaldırılınca otomatik eklenen blok ekipman_kkd'den temizlenir
        $test->call('konuToggle', 'yuksekten_dusme')->call('kaydet');
        $temizMetin = (string) $test->get('uygulama.ekipman_kkd');
        $this->assertStringNotContainsString('Askı Travması Basamak Kayışı', $temizMetin);
        $this->assertStringContainsString('Yangın söndürücüler', $temizMetin);
        $this->assertFalse(\App\Support\AcilEkipDurumu::yuksektenDusmeSeciliMi($ofis->fresh()));

        // 3) Önceden kaydedilmiş planda ekipman_kkd'de yazmasa bile yuksekten_dusme aktifse ADEP PDF Bölüm 5.1 otomatik basar
        $plan->fresh()->forceFill([
            'konular' => ['yangin', 'is_kazasi', 'elektrik', 'yuksekten_dusme'],
            'uygulama' => array_replace($plan->fresh()->uygulama ?? [], ['ekipman_kkd' => '6 kg KKT söndürücü']),
        ])->save();

        $adepHtml = view('pdf.acil-durum-plani', [
            'plan' => $plan->fresh('firma'),
            'firma' => $ofis->fresh(),
        ])->render();
        $this->assertStringContainsString('Yüksekte Askıda Kalma Kurtarma Malzemeleri', $adepHtml);
        $this->assertStringContainsString('Askı Travması Basamak Kayışı (Footloop)', $adepHtml);
    }

    public function test_oed_kademeli_yururluk_santiye_dinamik_pano_ve_dogalgaz_sablon_celiski_korumasi(): void
    {
        // OED kademeli yürürlük takvimi: 500+ → 01.01.2027, 200-499 → 01.01.2028, 100-199 → 01.01.2029, <100 → null
        $f550 = Firma::factory()->for($this->uzman)->create(['calisan_sayisi' => 550, 'tehlike_sinifi' => 'cok_tehlikeli', 'nace_kodu' => '41.20']);
        $f250 = Firma::factory()->for($this->uzman)->create(['calisan_sayisi' => 250, 'tehlike_sinifi' => 'tehlikeli', 'nace_kodu' => '25.11']);
        $f120 = Firma::factory()->for($this->uzman)->create(['calisan_sayisi' => 120, 'tehlike_sinifi' => 'az_tehlikeli', 'nace_kodu' => '69.20']);
        $f40 = Firma::factory()->for($this->uzman)->create(['calisan_sayisi' => 40, 'tehlike_sinifi' => 'az_tehlikeli', 'nace_kodu' => '69.20']);

        $this->assertSame('01.01.2027', TatbikatPeriyodu::oedYururlukTarihi($f550));
        $this->assertSame('01.01.2028', TatbikatPeriyodu::oedYururlukTarihi($f250));
        $this->assertSame('01.01.2029', TatbikatPeriyodu::oedYururlukTarihi($f120));
        $this->assertNull(TatbikatPeriyodu::oedYururlukTarihi($f40));

        // 550 çalışanlı şantiyede (41.20): OED + Yüksekten Düşme → 12 + 1 OED + 5 Askıda Kalma = 18 kalem!
        $plan550 = AcilDurumPlani::firmaIcin($f550);
        Livewire::test(AcilDurumSayfasi::class)
            ->set('firmaId', $f550->id)
            ->set('uygulama.dogalgaz_durumu', 'insaat_ilk_asama_yok')
            ->set('uygulama.santiye_pano_dinamik', true)
            ->set('uygulama.oed_konum', 'Şantiye giriş güvenlik kabini (ATEX dışı)')
            ->set('uygulama.ortak_alan_koordinasyonu', true)
            ->call('kaydet');

        $ekip550 = Livewire::test(\App\Filament\Pages\AcilDurumEkipleri::class)->set('firmaId', $f550->id);
        $araclar550 = collect($ekip550->instance()->kurtarmaAraclari);
        $this->assertTrue($araclar550->contains(fn ($x) => ($x['kaynak'] ?? null) === 'oed_adhy2026'));
        $this->assertTrue($araclar550->contains(fn ($x) => ($x['kod'] ?? null) === 'aski_travmasi_kayisi'));
        $this->assertTrue($araclar550->contains(fn ($x) => ($x['kod'] ?? null) === 'kurek_kazma_seti'));
        $this->assertGreaterThanOrEqual(18, $araclar550->count());

        // Bölüm 5.1 genel şablonundaki "doğalgaz/LPG vanası işaretlidir" cümlesi otomatik gizlenir/uyarlanır;
        // Bölüm 5.2'ye santiye_pano_dinamik notu, OED kademeli yürürlük (01.01.2027) ve EK-6 ortak alan metni basılır.
        $html550 = view('pdf.acil-durum-plani', [
            'plan' => $plan550->fresh('firma'),
            'firma' => $f550->fresh(),
        ])->render();

        $this->assertStringNotContainsString('doğalgaz/LPG vanası işaretlidir', $html550);
        $this->assertStringContainsString('İnşaatın mevcut aşamasında doğalgaz/LPG hattı bulunmamaktadır', $html550);
        $this->assertStringContainsString('Geçici şantiye elektrik panosunun konumu çalışma aşamasına göre değişmekte olup güncel konum EK-7 krokisinde işaretlidir.', $html550);
        $this->assertStringContainsString('Yürürlük: 01.01.2027', $html550);
        $this->assertStringContainsString('500+ çalışan: 01.01.2027', $html550);
        $this->assertStringContainsString('çevredeki diğer işyerlerini/alanları da etkileyebileceği', $html550);
        $this->assertStringContainsString('Askı Travması Basamak Kayışı (Footloop)', $html550);

        // <100 çalışanlı firmada OED kapsam dışı notu
        $plan40 = AcilDurumPlani::firmaIcin($f40);
        $html40 = view('pdf.acil-durum-plani', [
            'plan' => $plan40->fresh('firma'),
            'firma' => $f40->fresh(),
        ])->render();
        $this->assertStringContainsString('100 çalışan altı olduğu için OED bulundurma zorunluluğu kapsam dışındadır.', $html40);
    }

    public function test_ad_2026_31_bes_tutarlilik_ve_dogrulama_duzeltmesi(): void
    {
        $hekim = \App\Models\IsgProfesyoneli::create([
            'user_id' => $this->uzman->id,
            'tip' => 'hekim',
            'ad_soyad' => 'Dr. Mehmet Yılmaz',
            'sertifika_no' => 'IH-2026-9988',
        ]);

        $firma = Firma::factory()->for($this->uzman)->create([
            'nace_kodu' => '41.20.02',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 30,
            'isyeri_hekimi_id' => $hekim->id,
        ]);

        // Çalışan telefonu kayıtlı, ancak ekip üyesinin telefon sütunu boş (AD-2026-31 senaryosu)
        $calisan1 = \App\Models\Calisan::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Ahmet Demir',
            'telefon' => '05378736573',
            'aktif' => true,
        ]);
        $sondurme = \App\Models\AcilEkip::create(['firma_id' => $firma->id, 'tur' => 'sondurme', 'ad' => 'Söndürme Ekibi']);
        \App\Models\AcilEkipUyesi::create([
            'acil_ekip_id' => $sondurme->id,
            'calisan_id' => $calisan1->id,
            'ad_soyad' => 'Ahmet Demir',
            'uyelik' => 'asil',
            'lider' => true,
            'telefon' => null, // kasıtlı boş → Calisan'dan otomatik dolmalı
        ]);

        $tahliye = \App\Models\AcilEkip::create(['firma_id' => $firma->id, 'tur' => 'tahliye', 'ad' => 'Tahliye Ekibi']);
        \App\Models\AcilEkipUyesi::create([
            'acil_ekip_id' => $tahliye->id,
            'ad_soyad' => 'Mehmet Kaya',
            'uyelik' => 'asil',
            'lider' => true,
            'telefon' => null, // EK-2 iletişim/koordinatörden otomatik dolmalı
        ]);

        $plan = AcilDurumPlani::firmaIcin($firma);
        $plan->forceFill([
            'dokuman_no' => 'AD-2026-31',
            'rapor_tarihi' => '2026-06-23', // Yayın tarihi 23.06.2026 (31.12.2026 ADHY öncesi)
            'revizyon_no' => null,          // Boş → otomatik Rev.01 + tarih üretilmeli
            'dogalgaz_durumu' => 'mevcut',  // dogalgaz_durumu mevcut ama gaz_vanasi = 'yok.'!
            'konular' => ['yangin', 'is_kazasi', 'elektrik', 'yuksekten_dusme', 'heyelan'],
            'uygulanmayan_senaryolar' => ['radyasyon', 'asansor'],
            'uygulama' => array_replace(AcilDurumHazirlik::varsayilan(), [
                'onleyici_tedbirler' => config('isg.acil_durum.ornek_metinler.onleyici_tedbirler'),
                'gaz_vanasi' => 'yok.',
                'koordinator_ad' => 'Mehmet Kaya',
                'koordinator_tel' => '05374347474',
                'son_tatbikat' => '2026-12-31',
                'ek5_hekim_ad' => '', // Belge No var ama Adı Soyadı boş!
            ]),
        ])->save();

        // 1) Bölüm 5.1 doğalgaz çelişkisi kesin kapalı (gaz_vanasi='yok.' olsa bile!)
        $html = view('pdf.acil-durum-plani', ['plan' => $plan->fresh('firma'), 'firma' => $firma->fresh()])->render();
        $this->assertStringNotContainsString('doğalgaz/LPG vanası işaretlidir', $html);
        $this->assertStringNotContainsString('Doğalgaz / LPG ana kesme vanası: yok.', $html);
        $this->assertStringContainsString('Doğalgaz/LPG hattı ve vanası bulunmamaktadır.', $html);

        // 2) Risk tablosunda uygulanmayan senaryolar "Uygulanamaz" basılır; boş aktif 21-29 satırları için sarı uyarı üretilir
        $this->assertStringContainsString('Radyasyon Sızıntısı', $html);
        $this->assertStringContainsString('Uygulanamaz', $html);
        $uyarilar = collect(AcilDurumDogrulama::uyarilar($plan->fresh('firma.isyeriHekimi')));
        $this->assertTrue($uyarilar->contains('kod', 'insaat_risk_zorunlu'));
        $this->assertTrue($uyarilar->contains('kod', 'risk_bos_satirlar'));

        // 3) Kapak & Sayfa 58 revizyon otomasyonu: Yayın 23.06.2026 + 31.12.2026 güncellemesi → AD-2026-31 · Rev.01 + 31.12.2026
        $this->assertStringContainsString('AD-2026-31 · Rev.01', $html);
        $this->assertStringContainsString('REVİZYON TARİHİ', $html);
        $this->assertStringContainsString('31.12.2026 ADHY mevzuat güncellemesi', $html);

        // 4) EK-4 telefon senkronizasyonu + Teknik Müdahale bilgi notu + EK-5 Belge No var / Adı Soyadı boş uyarısı
        $this->assertStringContainsString('Telefon: 05378736573', $html);
        $this->assertStringContainsString('Mevcut çalışanlar arasından atanacak / yetkili teknik servis', $html);
        $this->assertTrue($uyarilar->contains('kod', 'ek4_teknik_eksik'));
        $hekimUyari = $uyarilar->firstWhere('kod', 'ek5_hekim_eksik');
        $this->assertNotNull($hekimUyari);
        $this->assertStringContainsString('IH-2026-9988', $hekimUyari['detay']);

        // 5) EK-7 Kroki şeridi: Söndürme & Tahliye lider telefonları otomatik dolmalı ve Tahliye Ekibi → "Kurtarma / Tahliye"
        $krokiSayfa = new \App\Filament\Pages\AcilDurumKrokisi;
        $krokiEkipler = collect($krokiSayfa->firmaEkipleri($firma->fresh()));

        $kSondurme = $krokiEkipler->firstWhere('lead', 'Ahmet Demir');
        $this->assertNotNull($kSondurme);
        $this->assertSame('05378736573', $kSondurme['tel']);

        $kTahliye = $krokiEkipler->firstWhere('lead', 'Mehmet Kaya');
        $this->assertNotNull($kTahliye);
        $this->assertSame('Kurtarma / Tahliye', $kTahliye['n']);
        $this->assertSame('05374347474', $kTahliye['tel']);
    }
}
