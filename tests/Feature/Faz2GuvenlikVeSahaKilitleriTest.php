<?php

namespace Tests\Feature;

use App\Filament\Pages\AcilDurumEkipleri;
use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\KkdTakip;
use App\Filament\Pages\QrBildirimNoktalari;
use App\Filament\Pages\TaseronYonetimi;
use App\Models\AcilDurumPlani;
use App\Models\AcilEkip;
use App\Models\AtamaYazisi;
use App\Models\Calisan;
use App\Models\DofRaporu;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsbasiEgitimTutanagi;
use App\Models\IsEkipmani;
use App\Models\IsgProfesyoneli;
use App\Models\KimyasalUrun;
use App\Models\KkdStokKarti;
use App\Models\KkdZimmet;
use App\Models\QrBildirimNoktasi;
use App\Models\RamakKalaBildirimi;
use App\Models\Sertifika;
use App\Models\Taseron;
use App\Models\User;
use App\Support\AcilEkipDurumu;
use App\Support\CanliEgitimYonetici;
use App\Support\EgitimTakibi;
use App\Support\EkipmanEk3Meta;
use App\Support\KimyasalKatalogVerisi;
use App\Support\KkdStok;
use App\Support\MevzuatYukumlulukMotoru;
use App\Support\RiskEkibiOtomatik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class Faz2GuvenlikVeSahaKilitleriTest extends TestCase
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
            'unvan' => 'Faz 2 Test Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 45,
        ]);
    }

    public function test_ekipman_qr_uygun_degilse_kirmizi_etiket_kilidi_uygulanir_ve_ek3_periyotlari_dogrudur(): void
    {
        $ekipman = IsEkipmani::create([
            'firma_id' => $this->firma->id,
            'kategori' => 'kaldirma_iletme',
            'tip' => 'Forklift',
            'ekipman_adi' => 'Forklift #1',
            'son_muayene_tarihi' => now()->subMonth(),
            'muayene_periyodu_ay' => 12,
            'sonraki_vize_tarihi' => now()->addMonths(11),
            'sonuc' => 'uygun_degil',
            'ozel_notlar' => "TÜRKAK Akreditasyon: AB-0123-M\nEKİPNET: EKP-999",
            'qr_anahtar' => Str::random(32),
            'aktif' => true,
        ]);

        $this->assertTrue(EkipmanEk3Meta::kullanilamazMi($ekipman));

        // QR operatör ekranı kırmızı etiket uyarısını gösterir ve kontrol formunu kilitler
        $this->get(route('ekipman.operator', $ekipman->qr_anahtar))
            ->assertOk()
            ->assertSee('KULLANILAMAZ / YASAK (KIRMIZI ETİKET')
            ->assertDontSee('Kontrolü Kaydet');

        // POST kontrol isteği backend'de engellenir
        $this->post(route('ekipman.operator.kontrol', $ekipman->qr_anahtar), [
            'operator' => 'Mehmet Operatör',
            'cevap' => [0 => 'U'],
        ])->assertSessionHasErrors('ekipman');

        // Emniyet pasaportu HTML çıktısında kırmızı etiket + akreditasyon numarası yer alır
        $html = view('pdf.ekipman-emniyet-pasaportu', [
            'firma' => $this->firma,
            'ekipman' => $ekipman,
            'ekipnetNo' => 'EKP-999',
            'tarih' => now()->format('d.m.Y'),
            'qrUri' => 'data:image/png;base64,iVBORw0KGgo=',
            'operatorUrl' => 'https://mehse.com/e/test',
        ])->render();
        $this->assertStringContainsString('KULLANILAMAZ / KIRMIZI ETİKET (LOTO)', $html);
        $this->assertStringContainsString('AB-0123-M', $html);

        // EK-III periyot düzeltmeleri: Manlift = 12 ay, LPG tankı = 120 ay
        $this->assertSame(12, EkipmanEk3Meta::kalemler()['T2_PLATFORM_MANLIFT']['periyot_ay']);
        $lpg = collect(config('isg.periyodik_kontrol.tipler.basincli_kap'))->firstWhere('ad', 'LPG / Kriyojenik Sıvı Gaz Deposu');
        $manlift = collect(config('isg.periyodik_kontrol.tipler.kaldirma_iletme'))->firstWhere('ad', 'Yükseltilebilir Seyyar İş Platformu (Manlift)');
        $this->assertSame(120, $lpg['periyot_ay'] ?? null);
        $this->assertSame(12, $manlift['periyot_ay'] ?? null);
    }

    public function test_egitim_bolum4_uzaktan_kilidi_isbasi_kuyrugu_ve_sertifika_egitici_belge_no(): void
    {
        $calisan = Calisan::factory()->for($this->firma)->create([
            'ad_soyad' => 'Ahmet Demir',
            'tc' => '12345678901',
            'aktif' => true,
            'ise_giris' => now()->subDays(10),
        ]);

        // Çok tehlikeli sınıfta yalnız "uzaktan" katılım formu tam temel eğitim sayılmaz (RG 02.04.2026 Md.12/3)
        EgitimKatilim::create([
            'firma_id' => $this->firma->id,
            'baslik_anahtari' => 'genel',
            'egitim_sekli' => 'uzaktan',
            'egitim_tarihleri' => [now()->subDays(2)->toDateString()],
            'katilimcilar' => [['ad_soyad' => 'Ahmet Demir', 'tc' => '12345678901', 'katildi' => true]],
        ]);

        $satir = EgitimTakibi::satirlar($this->firma)->firstWhere('calisan.id', $calisan->id);
        $this->assertNull($satir['son_egitim']);

        // Yüz yüze temel İSG sertifikası (tip = 'isg') yenileme takibine yansır
        Sertifika::create([
            'firma_id' => $this->firma->id,
            'tip' => 'isg',
            'sekil' => 'yuz_yuze',
            'egitim_tarihleri' => [now()->subDays(5)->toDateString()],
            'belge_tarihi' => now()->subDays(5),
            'katilimcilar' => [['ad_soyad' => 'Ahmet Demir', 'tc' => '12345678901']],
        ]);

        $satir2 = EgitimTakibi::satirlar($this->firma)->firstWhere('calisan.id', $calisan->id);
        $this->assertNotNull($satir2['son_egitim']);

        // İşbaşı eğitim tutanağı olan çalışan işe başlama eksik kuyruğundan düşer
        $yeniCalisan = Calisan::factory()->for($this->firma)->create([
            'ad_soyad' => 'Mehmet İşbaşı',
            'tc' => '98765432109',
            'aktif' => true,
            'ise_giris' => now()->subDays(3),
        ]);
        $this->assertTrue(CanliEgitimYonetici::iseBaslamaEksikKuyrugu($this->firma)->contains('id', $yeniCalisan->id));
        IsbasiEgitimTutanagi::create([
            'firma_id' => $this->firma->id,
            'calisan_ad_soyad' => 'Mehmet İşbaşı',
            'calisan_tc' => '98765432109',
            'egitim_tarihi' => now()->toDateString(),
        ]);
        $this->assertFalse(CanliEgitimYonetici::iseBaslamaEksikKuyrugu($this->firma)->contains('id', $yeniCalisan->id));

        // Firma İGU'su değişse bile sertifikadaki orijinal eğitici İGU'nun belge no'su IsgProfesyoneli'nden bulunur
        $eskiIgu = IsgProfesyoneli::create([
            'user_id' => $this->uzman->id,
            'tip' => 'igu',
            'ad_soyad' => 'Eski Uzman İGU',
            'unvan' => 'A Sınıfı İSG Uzmanı',
            'sertifika_no' => 'IGU-ESKI-9988',
        ]);
        $yeniIgu = IsgProfesyoneli::create([
            'user_id' => $this->uzman->id,
            'tip' => 'igu',
            'ad_soyad' => 'Yeni Uzman İGU',
            'unvan' => 'B Sınıfı İSG Uzmanı',
            'sertifika_no' => 'IGU-YENI-1122',
        ]);
        $this->firma->update(['igu_id' => $yeniIgu->id]);

        $sertifika = Sertifika::create([
            'firma_id' => $this->firma->id,
            'tip' => 'isg',
            'egitici_igu_dahil' => true,
            'egitici_igu_adi' => $eskiIgu->ad_soyad,
            'belge_tarihi' => now(),
            'katilimcilar' => [['ad_soyad' => 'Ahmet Demir', 'tc' => '12345678901', 'gorev' => 'Operatör']],
        ]);
        $sertifika->load('firma.igu', 'firma.isyeriHekimi');

        $html = view('pdf.sertifika', [
            'firma' => $this->firma->fresh(['igu', 'isyeriHekimi']),
            'sertifika' => $sertifika,
        ])->render();
        $this->assertStringContainsString('IGU-ESKI-9988', $html);
        $this->assertStringNotContainsString('IGU-YENI-1122', $html);
    }

    public function test_dof_kapali_madde_silme_kilidi_ve_qr_ramak_kala_anonim_ip_ile_durum_gecisleri(): void
    {
        $rapor = DofRaporu::create([
            'firma_id' => $this->firma->id,
            'rapor_tarihi' => now(),
            'baslik' => 'Kilitli DÖF',
            'maddeler' => [
                ['uygunsuzluk' => 'Koruyucu kapak eksik', 'durum' => 'tamamlandi'],
            ],
        ]);

        Livewire::test(DofOlustur::class)
            ->set('firmaId', $this->firma->id)
            ->call('gecmisSil', $rapor->id);

        $this->assertDatabaseHas('dof_raporlari', ['id' => $rapor->id]);

        // Anonim QR Ramak Kala bildiriminde IP kaydedilmez ve takip no flash mesajında döner
        $nokta = QrBildirimNoktasi::create([
            'firma_id' => $this->firma->id,
            'bolum' => 'Üretim Holü',
            'token' => Str::random(24),
            'aktif' => true,
        ]);

        $response = $this->post(route('qr.bildir.kaydet', $nokta->token), [
            'bildirim_turu' => 'ramak_kala',
            'aciklama' => 'Forklift geçiş yolunda yağ sızıntısı fark edildi.',
            'anonim' => '1',
        ]);

        $rk = RamakKalaBildirimi::latest('id')->firstOrFail();
        $this->assertNull($rk->ip_adresi);
        $this->assertStringContainsString($rk->takip_no, (string) session('basarili'));
        $response->assertRedirect(route('qr.bildir.goster', ['token' => $nokta->token]));

        // Uzman QR bildirimini İncelemeye Al (IN_REVIEW) ve Kapat (CLOSED) yapabilir
        Livewire::test(QrBildirimNoktalari::class)
            ->set('firmaId', $this->firma->id)
            ->call('bildirimIncele', $rk->id);
        $this->assertSame(RamakKalaBildirimi::STATUS_IN_REVIEW, $rk->fresh()->status);

        Livewire::test(QrBildirimNoktalari::class)
            ->set('firmaId', $this->firma->id)
            ->call('bildirimKapat', $rk->id);
        $this->assertSame(RamakKalaBildirimi::STATUS_CLOSED, $rk->fresh()->status);
    }

    public function test_rd_ekibi_tum_temsilciler_adep_capraz_asil_engeli_ve_maden_adep_periyodu(): void
    {
        // RD PDF imza sahiplerinde tüm çalışan temsilcileri + acil ekip destek elemanı fallback
        AtamaYazisi::create([
            'firma_id' => $this->firma->id,
            'rol_anahtari' => 'calisan_temsilcisi',
            'rol_basligi' => 'Çalışan Temsilcisi',
            'tarih' => now(),
            'uyeler' => [
                ['ad_soyad' => 'Temsilci Bir'],
                ['ad_soyad' => 'Temsilci İki'],
            ],
        ]);

        AcilEkipDurumu::temelEkipleriOlustur($this->firma);
        $sondurme = AcilEkip::where('firma_id', $this->firma->id)->where('tur', 'sondurme')->firstOrFail();
        $kurtarma = AcilEkip::where('firma_id', $this->firma->id)->where('tur', 'kurtarma')->firstOrFail();
        $sondurme->uyeler()->create(['ad_soyad' => 'Mustafa Destek', 'uyelik' => 'asil', 'lider' => true]);

        $imzalar = collect(RiskEkibiOtomatik::imzaSahipleri($this->firma));
        $this->assertTrue($imzalar->contains(fn ($i) => $i['ad'] === 'Temsilci Bir' && $i['unvan'] === 'Çalışan Temsilcisi'));
        $this->assertTrue($imzalar->contains(fn ($i) => $i['ad'] === 'Temsilci İki' && $i['unvan'] === 'Çalışan Temsilcisi'));
        $this->assertTrue($imzalar->contains(fn ($i) => $i['ad'] === 'Mustafa Destek' && $i['unvan'] === 'Destek Elemanı'));

        // ADHY m.11: 10+ çalışanlı işyerinde aynı personel ikinci çekirdek ekipte asil görevlendirilemez
        Livewire::test(AcilDurumEkipleri::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('uyeEkle', [
                'acil_ekip_id' => $kurtarma->id,
                'ad_soyad' => 'Mustafa Destek',
                'uyelik' => 'asil',
            ]);
        $this->assertSame(0, $kurtarma->uyeler()->where('ad_soyad', 'Mustafa Destek')->count());

        // Yedek olarak atanabilir
        Livewire::test(AcilDurumEkipleri::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('uyeEkle', [
                'acil_ekip_id' => $kurtarma->id,
                'ad_soyad' => 'Mustafa Destek',
                'uyelik' => 'yedek',
            ]);
        $this->assertSame(1, $kurtarma->uyeler()->where('ad_soyad', 'Mustafa Destek')->count());

        // ADEP PDF'de hekim belge no ve imzalı modda işveren kaşe görseli yer alır (görevli ad soyadı basılmaz)
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('isveren-kase/test-kase.png', 'fake-png');
        $hekim = IsgProfesyoneli::create([
            'user_id' => $this->uzman->id,
            'tip' => 'isyeri_hekimi',
            'ad_soyad' => 'Dr. Zeynep Hekim',
            'unvan' => 'İşyeri Hekimi',
            'sertifika_no' => 'IH-7744',
        ]);
        $this->firma->update([
            'isyeri_hekimi_id' => $hekim->id,
            'isveren_kase_gorseli' => 'isveren-kase/test-kase.png',
        ]);
        $plan = AcilDurumPlani::create([
            'firma_id' => $this->firma->id,
            'plan_tarihi' => now(),
            'gecerlilik_tarihi' => now()->addYears(2),
            'hazirlayan' => 'İGU Test',
        ]);
        $html = view('pdf.acil-durum-plani', [
            'firma' => $this->firma->fresh(['igu', 'isyeriHekimi']),
            'plan' => $plan,
            'imzali' => true,
        ])->render();
        $this->assertStringContainsString('IH-7744', $html);
        $this->assertStringContainsString('isveren-kase/test-kase.png', $html);
        $this->assertStringNotContainsString('Dr. Zeynep Hekim', $html);

        // Maden firmasında ADEP yenileme periyodu standart 2 yıl (ADHY m.14), tatbikat 6 ay (ADHY m.13/2)
        $madenFirma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '05.10.01',
            'nace_aciklama' => 'Taş kömürü madenciliği',
        ]);
        $yuk = collect(MevzuatYukumlulukMotoru::hesapla($madenFirma)['yukumlulukler'])->keyBy('no');
        $this->assertStringContainsString('2 yıl', $yuk[11]['gereklilik']);
        $this->assertStringContainsString('6 ayda 1', $yuk[12]['gereklilik']);
    }

    public function test_bekra_hpe_ayri_toplama_kkd_skt_kilidi_ve_taseron_alti_ay_ust_limit_kalkti(): void
    {
        // BEKRA Ek-1 Not 4: H (%60) + P (%60) ayrı toplanır → Alt seviye (1.0) DEĞİL, 'yaklasan' olmalı!
        $toksik = new KimyasalUrun([
            'urun_adi' => 'Akut Toksik Test',
            'cas_no' => '',
            'miktar' => '3 ton', // H1/H2 alt eşik 5 ton → 0.60
            'ghs' => ['ghs06'],
            'ozet' => ['miktar_sayi' => '3', 'birim' => 'ton'],
        ]);
        $alevlenirGaz = new KimyasalUrun([
            'urun_adi' => 'Alevlenir Gaz Test',
            'cas_no' => '',
            'miktar' => '6 ton', // P2 alevlenir gaz alt eşik 10 ton → 0.60
            'ghs' => ['ghs02', 'ghs04'],
            'ozet' => ['miktar_sayi' => '6', 'birim' => 'ton', 'h_ifadeleri' => 'H220'],
        ]);

        $analiz = KimyasalKatalogVerisi::bekraAnalizi(collect([$toksik, $alevlenirGaz]));
        $this->assertSame('yaklasan', $analiz['seviye']);
        $this->assertEqualsWithDelta(0.6, $analiz['gruplar']['H']['alt'], 0.001);
        $this->assertEqualsWithDelta(0.6, $analiz['gruplar']['P']['alt'], 0.001);

        // E1 (ghs09 + H410 → 100 ton eşik) tek başına 120 ton olunca alt seviye olur
        $cevre = new KimyasalUrun([
            'urun_adi' => 'Sucul Toksik Test',
            'cas_no' => '',
            'miktar' => '120 ton',
            'ghs' => ['ghs09'],
            'ozet' => ['miktar_sayi' => '120', 'birim' => 'ton', 'h_ifadeleri' => 'H410'],
        ]);
        $analizE = KimyasalKatalogVerisi::bekraAnalizi(collect([$cevre]));
        $this->assertSame('alt', $analizE['seviye']);
        $this->assertGreaterThanOrEqual(1.0, $analizE['gruplar']['E']['alt']);

        // KKD SKT geçmiş stok kartı zimmetlenemez
        $sktGecmisKart = $this->firma->kkdStokKartlari()->create([
            'kategori' => 'bas_yuz',
            'tur' => 'Baret',
            'marka' => '3M',
            'son_kullanma' => now()->subDays(5),
        ]);
        KkdStok::giris($sktGecmisKart, 5, 'İlk giriş');

        Livewire::test(KkdTakip::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('yeniZimmet', [
                'personel_ad_soyad' => 'Ali Yılmaz',
                'teslim_tarihi' => now()->toDateString(),
                'kategori' => 'bas_yuz',
                'tur' => 'Baret',
                'kkd_stok_karti_id' => $sktGecmisKart->id,
                'adet' => 1,
                'durum' => 'teslim_edildi',
            ]);
        $this->assertSame(0, KkdZimmet::where('firma_id', $this->firma->id)->count());

        // Taşeron sözleşmesi 6 aydan uzun (12 ay) kaydedilebilir + alt işveren zorunlu belgeleri aktif
        Livewire::test(TaseronYonetimi::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('yeniTaseron', [
                'firma_id' => $this->firma->id,
                'tur' => 'alt_isveren',
                'unvan' => 'Uzun Süreli Alt İşveren Ltd.',
                'sozlesme_baslangic' => now()->toDateString(),
                'sozlesme_bitis' => now()->addMonths(12)->toDateString(),
                'calisan_sayisi' => 12,
                'durum' => 'aktif',
            ])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('taseronlar', [
            'firma_id' => $this->firma->id,
            'unvan' => 'Uzun Süreli Alt İşveren Ltd.',
        ]);
        $this->assertContains('alt_isveren', config('isg.taseron.belge_turleri.sgk_ise_giris.zorunlu'));
        $this->assertContains('alt_isveren', config('isg.taseron.belge_turleri.kkd_zimmet.zorunlu'));
        $this->assertContains('alt_isveren', config('isg.taseron.belge_turleri.myk_belgeleri.zorunlu'));
    }
}
