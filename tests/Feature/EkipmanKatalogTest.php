<?php

namespace Tests\Feature;

use App\Filament\Pages\PeriyodikKontrol as PeriyodikKontrolSayfasi;
use App\Filament\Resources\RiskDegerlendirmesis\Pages\EditRiskDegerlendirmesi;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\RiskDegerlendirmesi;
use App\Models\Talimat;
use App\Models\Tehlike;
use App\Models\TehlikeKategorisi;
use App\Models\User;
use App\Support\BildirimTarayici;
use App\Support\EkipmanKatalogu;
use App\Support\GunlukEkipmanKontrolUretici;
use Database\Seeders\MakineRiskKutuphanesiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Ekipman Kataloğu (13.10.2026): firmaya ekipman eklenince risk değerlendirmesi,
 * kontrol formu ve periyodik muayene uyarısı.
 */
class EkipmanKatalogTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Her firmada beklenen evrensel set (config ekipman_katalogu.her_firma_riskleri +
     * NACE'siz firmada varsayılan acil durum seti): egitim_saglik_yeterlilik (50) +
     * atolye_acil_durumlar (8). "genel_isyeri" bu testin seeder'ında (MakineRiskKutuphanesiSeeder)
     * yok, üretimde ayrıca seedleniyor — 23.10.2026.
     */
    private const HER_FIRMA_TOPLAM = 58;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MakineRiskKutuphanesiSeeder::class);
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        // NACE sabit: fabrika rastgele 41–43 üretirse firma "inşaat" grubuna düşüp acil durum seti değişiyordu (kararsız test).
        $this->firma = Firma::factory()->for($this->uzman)->create(['nace_kodu' => '28.29.01']);
    }

    private function ekipman(string $kategori, string $tip, array $ek = []): IsEkipmani
    {
        return IsEkipmani::create($ek + ['firma_id' => $this->firma->id, 'kategori' => $kategori, 'tip' => $tip, 'ekipman_adi' => $tip, 'aktif' => true]);
    }

    private function torna(): IsEkipmani
    {
        return $this->ekipman('uretim_atolye', 'Torna Tezgâhı');
    }

    private function degerlendirme(string $yontem = 'fine_kinney'): RiskDegerlendirmesi
    {
        return RiskDegerlendirmesi::create(['firma_id' => $this->firma->id, 'yontem' => $yontem, 'rapor_tarihi' => now(), 'revizyon_no' => '00']);
    }

    private function kategoriMaddeleri(string $anahtar)
    {
        return TehlikeKategorisi::where('anahtar', $anahtar)->sole()->tehlikeler()->orderBy('kod')->get();
    }

    public function test_katalog_tutarli_tip_form_ve_risk_kategorileri_var(): void
    {
        $tipler = collect(config('isg.periyodik_kontrol.tipler'))->flatten(1)->pluck('ad');
        $formlar = collect(\App\Support\IsgVerisi::al('haftalik_ekipman_kontrol.tipler'))->pluck('ad');
        $riskKategorileri = array_keys(MakineRiskKutuphanesiSeeder::KATEGORILER);

        foreach (config('ekipman_katalogu.tipler') as $tip => $tanim) {
            $this->assertContains($tip, $tipler, "Periyodik kontrol tiplerinde yok: $tip");
            if (isset($tanim['kontrol_formu'])) {
                $this->assertContains($tanim['kontrol_formu'], $formlar, "Kontrol formu yok: {$tanim['kontrol_formu']}");
            }
            foreach ($tanim['risk_kategorileri'] as $k) {
                $this->assertContains($k, $riskKategorileri, "Risk kategorisi yok: $k");
            }
        }
        foreach (collect(config('ekipman_katalogu.kategori_ortak_riskleri'))->flatten() as $k) {
            $this->assertContains($k, $riskKategorileri);
        }
        foreach (collect(\App\Support\IsgVerisi::al('haftalik_ekipman_kontrol.tipler'))->where('taslak', true) as $form) {
            $this->assertCount(12, $form['sorular'], $form['ad']);
        }
    }

    /** ISG_Ekipman_Degerlendirme_Araci.html karşılaştırmasında eksik çıkan ekipmanlar (19.10.2026). */
    private const YENI_EKIPMANLAR = [
        'kaldirma_iletme' => [
            'Araç Üstü Yüksek Platform (Sepetli Platform / Cherry Picker)', 'Gondol (Asılı Çalışma Platformu)',
            'Seyyar Yük Kaldırma Lifti (Sepetli Vinç / Mobilya Asansörü)',
        ],
        'diger_ekipman' => [
            'Düşmeyi Önleyici Ekipman (Yaşam Hattı / Emniyet Kemeri)', 'Traktör', 'Greyder', 'Transmikser (Beton Mikseri Kamyonu)',
            'Mobil Beton Pompası', 'Sabit Beton Pompası', 'Beton Vibratörü', 'Beton Karıştırıcı (Mikser)',
            'Fore Kazık / Kazık Çakma / Sondaj Makinesi', 'Konsolidasyon Ekipmanı (Drenaj / Zemin İyileştirme)',
            'Asfalt Finişeri / Distribütörü (Yol Kaplama)', 'Lowbed (Ağır Yük Taşıyıcı Dorse)',
        ],
        'uretim_atolye' => [
            'Hidrolik Pres', 'El Matkabı / Darbeli Matkap / Tornavida', 'Avuç Taşlama (Spiral)', 'Dekupaj / El Tipi Daire Testere',
            'Kırıcı / Delici (Jack Hammer)', 'Ark Kaynak / Tig / Plazma Kesme Makinesi',
            'Isı Makineleri (Sıcak Hava Tabancası / Havya / PVC Kaynak)', 'Uzatma Kablosu / Kablo Makarası', 'Seyyar Transformatör ve Vantilatör',
        ],
    ];

    public function test_ekipman_degerlendirme_araci_ekipmanlari_katalogda_formlu_ve_gruplu_gelir(): void
    {
        $gruplar = config('isg.periyodik_kontrol.tipler');
        $formlar = collect(\App\Support\IsgVerisi::al('haftalik_ekipman_kontrol.tipler'))->keyBy('ad');
        $toplam = 0;

        foreach (self::YENI_EKIPMANLAR as $grup => $tipler) {
            foreach ($tipler as $tip) {
                $toplam++;
                $kayit = collect($gruplar[$grup])->firstWhere('ad', $tip);
                $this->assertNotNull($kayit, "$grup grubunda yok: $tip");
                $this->assertNotEmpty($kayit['standart']);
                $this->assertSame(1, collect($gruplar[$grup])->where('ad', $tip)->count(), "Çift kayıt: $tip");

                $katalog = EkipmanKatalogu::tanim($tip);
                $this->assertNotNull($katalog, "Katalogda yok: $tip");
                $this->assertNotNull($katalog['kontrol_formu'], "Kontrol formu bağı yok: $tip");

                $form = $formlar[$katalog['kontrol_formu']] ?? null;
                $this->assertNotNull($form, "Kontrol formu bulunamadı: {$katalog['kontrol_formu']}");
                $sorular = $form['sorular'] ?? collect($form['satirlar'] ?? [])->where('no')->all();
                $this->assertGreaterThanOrEqual(6, count($sorular), $katalog['kontrol_formu']);
            }
        }
        $this->assertSame(24, $toplam);

        // Yeni açılan kontrol formu soruları soru işaretiyle biter ve tekrar etmez
        foreach (self::YENI_EKIPMANLAR as $tipler) {
            foreach ($tipler as $tip) {
                $form = $formlar[EkipmanKatalogu::tanim($tip)['kontrol_formu']];
                if ($form['ad'] !== $tip || empty($form['sorular'])) {
                    continue;   // mevcut formla bağlanan tip
                }
                foreach ($form['sorular'] as $soru) {
                    $this->assertStringEndsWith('?', $soru, $form['ad']);
                }
                $this->assertSame(count($form['sorular']), count(array_unique($form['sorular'])), $form['ad'].' tekrarlı soru');
            }
        }
    }

    public function test_yeni_ekipmanlar_sayfadan_eklenir_formlari_ve_vize_durumu_dogru(): void
    {
        Livewire::test(PeriyodikKontrolSayfasi::class)->set('firmaId', $this->firma->id)
            ->callAction('yeniEkipman', ['kategori' => 'uretim_atolye', 'tip' => 'Hidrolik Pres', 'ekipman_adi' => 'Pres-1'])->assertHasNoActionErrors()
            ->callAction('yeniEkipman', ['kategori' => 'kaldirma_iletme', 'tip' => 'Gondol (Asılı Çalışma Platformu)', 'ekipman_adi' => 'Gondol-1'])->assertHasNoActionErrors()
            ->callAction('yeniEkipman', ['kategori' => 'diger_ekipman', 'tip' => 'Traktör', 'ekipman_adi' => 'Traktör-1'])->assertHasNoActionErrors();

        // 18.02.2022/31754 RG Ek-III m.2.4: Hidrolik Pres (Tezgâhlar) periyodik kontrole tabi; Traktör muaf.
        $this->assertSame('bekliyor', IsEkipmani::where('ekipman_adi', 'Pres-1')->sole()->vizeDurumu());
        $this->assertSame('muaf', IsEkipmani::where('ekipman_adi', 'Traktör-1')->sole()->vizeDurumu());
        $this->assertSame('Kaldırma & İletme Araçları', IsEkipmani::where('ekipman_adi', 'Gondol-1')->sole()->kategori_adi);

        $adlar = collect(EkipmanKatalogu::kontrolFormuIndeksleri($this->firma))
            ->map(fn ($i) => \App\Support\IsgVerisi::al('haftalik_ekipman_kontrol.tipler')[$i]['ad'])->sort()->values()->all();
        $this->assertSame(['Gondol (Asılı Çalışma Platformu)', 'Hidrolik Pres', 'Traktör'], $adlar);

        Livewire::test(PeriyodikKontrolSayfasi::class)->set('firmaId', $this->firma->id)
            ->callAction('kontrolFormu')->assertFileDownloaded();
        $this->assertCount(3, GunlukEkipmanKontrolUretici::sayfalar($this->firma));
    }

    public function test_torna_eklenince_kendi_52_maddesi_eksik_gorunur(): void
    {
        $this->torna();
        $this->degerlendirme();

        $eksik = EkipmanKatalogu::riskEksikleri($this->firma);

        // TFD-RA-01 torna: 40 risk + 6 eğitim + 6 acil durum; ortak atölye maddelerini tetiklemez.
        $this->assertSame(['Torna Tezgâhı', EkipmanKatalogu::HER_FIRMA_ETIKET], array_keys($eksik['gruplar']));
        $this->assertSame(52 + self::HER_FIRMA_TOPLAM, $eksik['toplam']);
        $this->assertTrue($eksik['gruplar']['Torna Tezgâhı']->every(fn (Tehlike $t) => str_starts_with($t->kod, 'TFD-')));
    }

    public function test_dikey_freze_ve_trafo_kendi_maddeleriyle_gelir(): void
    {
        $this->ekipman('uretim_atolye', 'Dikey Freze Tezgâhı');
        $this->ekipman('elektrik_topraklama', 'Trafo & Yüksek Gerilim İşletmesi');
        $this->degerlendirme();

        $eksik = EkipmanKatalogu::riskEksikleri($this->firma);

        $this->assertEqualsCanonicalizing(['Dikey Freze Tezgâhı', 'Trafo & Yüksek Gerilim İşletmesi', EkipmanKatalogu::HER_FIRMA_ETIKET], array_keys($eksik['gruplar']));
        $this->assertSame(52 + 52 + self::HER_FIRMA_TOPLAM, $eksik['toplam']);
        // Trafo ve Dikey Freze Tezgâhı (Ek-III m.2.4) periyodik muayeneye tabi: tarih girilmeyince uyarı listesinde.
        $this->assertEqualsCanonicalizing(
            ['Trafo & Yüksek Gerilim İşletmesi', 'Dikey Freze Tezgâhı'],
            EkipmanKatalogu::muayeneTarihiEksik($this->firma)->pluck('tip')->all()
        );
    }

    public function test_ortak_atolye_maddeleri_yalniz_kendi_dosyasi_olmayan_makinede_gelir(): void
    {
        $this->ekipman('uretim_atolye', 'CNC Tezgâhı');
        $this->degerlendirme();

        $yalnizCnc = EkipmanKatalogu::riskEksikleri($this->firma);
        $this->assertSame(['CNC Tezgâhı', EkipmanKatalogu::HER_FIRMA_ETIKET], array_keys($yalnizCnc['gruplar']));
        $this->assertSame(80 + self::HER_FIRMA_TOPLAM, $yalnizCnc['toplam']);

        // Sütunlu matkap (RA-MAK, eğitim/elektrik maddesi yok) eklenince ortak maddeler gelir.
        $this->ekipman('uretim_atolye', 'Sütunlu Matkap');
        $ikisi = EkipmanKatalogu::riskEksikleri($this->firma);
        $this->assertSame(['CNC Tezgâhı', 'Sütunlu Matkap', EkipmanKatalogu::ORTAK_ETIKET, EkipmanKatalogu::HER_FIRMA_ETIKET], array_keys($ikisi['gruplar']));
        // Ortak makine güvenliği artık yalnız elektrik (14); evrensel set her firmada (HER_FIRMA_TOPLAM).
        $this->assertSame(80 + 14 + 14 + self::HER_FIRMA_TOPLAM, $ikisi['toplam']);
    }

    public function test_degerlendirmede_olan_madde_id_veya_benzer_metinle_tekrar_onerilmez(): void
    {
        $this->torna();
        $rd = $this->degerlendirme();
        [$ilk, $ikinci] = $this->kategoriMaddeleri('atolye_torna_tezgahi')->take(2)->all();

        // Kütüphaneden gelmiş, sonra metni değiştirilmiş madde (tehlike_id ile tanınır).
        $rd->maddeler()->create(['tehlike_id' => $ilk->id, 'tehlike' => $ilk->tehlike.' (tezgâh 2)']);
        // Elle yazılmış, yazımı farklı madde (metin benzerliğiyle tanınır).
        $rd->maddeler()->create(['tehlike' => mb_strtoupper(rtrim($ikinci->tehlike, '.')).'.']);
        // Alakasız madde hiçbir şeyi kapsamaz.
        $rd->maddeler()->create(['tehlike' => 'Ofiste ekranlı araçla uzun süre çalışma']);

        $torna = EkipmanKatalogu::riskEksikleri($this->firma)['gruplar']['Torna Tezgâhı'];

        $this->assertCount(50, $torna);
        $this->assertNotContains($ilk->id, $torna->pluck('id'));
        $this->assertNotContains($ikinci->id, $torna->pluck('id'));
    }

    public function test_revize_secilenleri_ekler_gerekmeyenler_bir_daha_gelmez(): void
    {
        $this->torna();
        $rd = $this->degerlendirme();
        $listelenen = collect(EkipmanKatalogu::riskEksikleri($this->firma)['gruplar'])->flatten()->pluck('id');
        $secilen = $listelenen->take(5)->all();

        $eklenen = EkipmanKatalogu::revizeEt($rd, $secilen, $listelenen->skip(5)->values()->all(), ['Torna Tezgâhı']);

        $this->assertSame(5, $eklenen);
        $rd->refresh();
        $this->assertSame('01', $rd->revizyon_no);
        $this->assertStringContainsString('Yeni ekipman: Torna Tezgâhı', $rd->revizyon_nedeni);
        $this->assertSame(5, $rd->maddeler()->whereNotNull('tehlike_id')->count());
        $this->assertSame(0, EkipmanKatalogu::riskEksikleri($this->firma)['toplam']);

        // Fine-Kinney puanları kütüphaneden aynen gelir.
        $m = $rd->maddeler()->where('tehlike_id', $secilen[0])->sole();
        $t = Tehlike::find($secilen[0]);
        $this->assertSame([(float) $t->olasilik, (float) $t->frekans, (float) $t->siddet], [$m->olasilik, $m->frekans, $m->siddet]);
        $this->assertNotNull($m->puan);
        // Hedef puanlar da kütüphaneden gelir (varsayılan O=1 yerine).
        $this->assertSame([(float) $t->son_olasilik, (float) $t->son_frekans, (float) $t->son_siddet], [$m->son_olasilik, $m->son_frekans, $m->son_siddet]);
        $this->assertNotSame(1.0, $m->son_olasilik);

        // Dosyadaki "Açıklayıcı DÖF" kütüphanede "Alınacak önlem"de; değerlendirmede Önerilen önlem olur (PDF Öneri sütunu).
        $this->assertNotEmpty($t->oneri);
        $this->assertNull($t->mevcut_onlem);
        $this->assertSame($t->oneri, $m->oneri);
    }

    public function test_matris_degerlendirmesine_puan_donusturulerek_eklenir(): void
    {
        $this->torna();
        $rd = $this->degerlendirme('matris_5x5');
        $t = Tehlike::where('kod', 'TFD-001')->sole(); // P=6, S=40

        EkipmanKatalogu::revizeEt($rd, [$t->id], [], ['Torna Tezgâhı']);

        $m = $rd->maddeler()->sole();
        $this->assertSame([4.0, null, 5.0], [$m->olasilik, $m->frekans, $m->siddet]);
    }

    public function test_revize_et_aksiyonu_sayfadan_calisir(): void
    {
        $this->torna();
        $rd = $this->degerlendirme();
        $torna = $this->kategoriMaddeleri('atolye_torna_tezgahi');

        Livewire::test(EditRiskDegerlendirmesi::class, ['record' => $rd->getRouteKey()])
            ->assertActionVisible('ekipmanEksikleri')
            ->callAction('ekipmanEksikleri', ['grup_0' => $torna->take(3)->pluck('id')->map(fn ($id) => (string) $id)->all(), 'grup_1' => []])
            ->assertHasNoActionErrors();

        $rd->refresh();
        $this->assertSame(3, $rd->maddeler()->count());
        $this->assertCount(52 - 3 + self::HER_FIRMA_TOPLAM, $rd->haric_tehlikeler);
        $this->assertSame(0, EkipmanKatalogu::riskEksikleri($this->firma)['toplam']);
    }

    public function test_atolye_makinesi_periyodik_muayeneden_muaf(): void
    {
        // 18.02.2022 / 31754 RG Ek-III m.2.4: CNC Tezgâhı artık periyodik kontrole tabidir;
        // Ek-III kapsamı dışındaki ekipmanlar (ör. Seyyar Merdiven) muaftır.
        $merdiven = $this->ekipman('diger_ekipman', 'Seyyar / Çok Amaçlı Merdiven', ['son_muayene_tarihi' => now()->subYears(2)]);
        $cnc = $this->ekipman('uretim_atolye', 'CNC Tezgâhı', ['son_muayene_tarihi' => now()->subYears(2)]);
        $this->ekipman('kaldirma_iletme', 'Forklift / Akülü & Dizel İstifleyici');

        $this->assertSame('muaf', $merdiven->vizeDurumu());
        $this->assertNull($merdiven->fresh()->sonraki_vize_tarihi);
        $this->assertSame('dolmus', $cnc->vizeDurumu());
        $this->assertNotNull($cnc->fresh()->sonraki_vize_tarihi);
        $this->assertSame(['Forklift / Akülü & Dizel İstifleyici'], EkipmanKatalogu::muayeneTarihiEksik($this->firma)->pluck('tip')->all());
    }

    public function test_kontrol_formu_firmanin_ekipmanlarindan_secilir(): void
    {
        $this->torna();
        $this->ekipman('uretim_atolye', 'CNC Tezgâhı');
        $this->ekipman('kaldirma_iletme', 'Forklift / Akülü & Dizel İstifleyici');

        $adlar = collect(EkipmanKatalogu::kontrolFormuIndeksleri($this->firma))
            ->map(fn ($i) => \App\Support\IsgVerisi::al('haftalik_ekipman_kontrol.tipler')[$i]['ad'])->sort()->values()->all();

        $this->assertSame(['CNC Tezgâhı', 'Forklift', 'Torna Tezgâhı'], $adlar);

        Livewire::test(PeriyodikKontrolSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->assertActionVisible('kontrolFormu')
            ->callAction('kontrolFormu')
            ->assertFileDownloaded();
    }

    public function test_gunluk_kontrol_formu_her_ekipmana_ayri_sayfa(): void
    {
        $this->ekipman('uretim_atolye', 'CNC Tezgâhı', ['ekipman_adi' => 'CNC-1', 'seri_no' => 'SN-111']);
        $this->ekipman('uretim_atolye', 'CNC Tezgâhı', ['ekipman_adi' => 'CNC-2', 'seri_no' => 'SN-222']);
        $this->ekipman('elektrik_topraklama', 'Trafo & Yüksek Gerilim İşletmesi');
        $this->ekipman('elektrik_topraklama', 'Topraklama Tesisatı ve Çevrim Empedansı'); // formu yok

        $sayfalar = GunlukEkipmanKontrolUretici::sayfalar($this->firma);

        $this->assertSame(['CNC-1', 'CNC-2', 'Trafo & Yüksek Gerilim İşletmesi'], collect($sayfalar)->map(fn ($s) => $s['ekipman']->ekipman_adi)->all());
        $this->assertSame('Trafo (OG/AG)', $sayfalar[2]['form']['ad']);
        // CNC: kullanıcının gruplu formu (İSG-FR-CNC-01) — 5 grup, 16 madde, U/UD/Y/X.
        $this->assertSame('İSG-FR-CNC-01', $sayfalar[0]['form']['form_no']);
        $this->assertCount(16, $sayfalar[0]['form']['sorular']);
        $this->assertSame(['U', 'UD', 'Y', 'X'], array_keys($sayfalar[0]['form']['kriterler']));
        $this->assertSame(['grup' => '1. GÜVENLİK & ACİL DURUM EKİPMANLARI'], $sayfalar[0]['form']['satirlar'][0]);
        $this->assertSame('1.1', $sayfalar[0]['form']['satirlar'][1]['no']);
        $this->assertCount(18, $sayfalar[2]['form']['sorular']); // Trafo İSG-FR-TRF-01

        Livewire::test(PeriyodikKontrolSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->assertActionVisible('gunlukKontrolFormu')
            ->callAction('gunlukKontrolFormu')
            ->assertFileDownloaded();
    }

    public function test_cnc_eklenince_talimati_firmaya_otomatik_eklenir_ve_cogalmaz(): void
    {
        $this->ekipman('uretim_atolye', 'CNC Tezgâhı', ['ekipman_adi' => 'CNC-1']);
        $this->ekipman('uretim_atolye', 'CNC Tezgâhı', ['ekipman_adi' => 'CNC-2']);

        $talimat = Talimat::where('firma_id', $this->firma->id)->sole();
        $this->assertSame('CNC MAKİNESİ GÜVENLİ ÇALIŞMA TALİMATI', $talimat->baslik);
        $this->assertSame('İSG-TLM-CNC-01', $talimat->dokuman_no);
        $this->assertTrue($talimat->bolumluMu());
        $this->assertSame(['AMAÇ VE KAPSAM', 'KİŞİSEL KORUYUCU DONANIMLAR (KKD)', 'ÇALIŞMA ÖNCESİ ALINACAK GÜVENLİK ÖNLEMLERİ', 'ÇALIŞMA SIRASINDA UYULACAK KURALLAR', 'ÇALIŞMA SONRASI VE BAKIM', 'ARIZA VEYA KAZA OLURSA'], array_column($talimat->bolumler, 'baslik'));
        $this->assertSame([], EkipmanKatalogu::eksikTalimatlar($this->firma));

        // Talimatı olmayan ekipman (satıh taşlama) talimat oluşturmaz.
        $this->ekipman('uretim_atolye', 'Satıh Taşlama Tezgâhı');
        $this->torna();
        $this->assertEqualsCanonicalizing(['CNC MAKİNESİ GÜVENLİ ÇALIŞMA TALİMATI', 'ÜNİVERSAL TORNA TEZGAHI GÜVENLİ ÇALIŞMA TALİMATI'], Talimat::where('firma_id', $this->firma->id)->pluck('baslik')->all());
    }

    public function test_kompresor_eklenince_talimat_gelir_ve_muayene_takibi_surer(): void
    {
        $this->ekipman('basincli_kap', 'Hava Kompresörü ve Hava Tankı');

        $this->assertSame(['İSG-TLM-KMP-01'], Talimat::where('firma_id', $this->firma->id)->pluck('dokuman_no')->all());
        $this->assertSame(['Hava Kompresörü ve Hava Tankı'], EkipmanKatalogu::muayeneTarihiEksik($this->firma)->pluck('tip')->all());

        $form = GunlukEkipmanKontrolUretici::sayfalar($this->firma)[0]['form'];
        $this->assertSame('İSG-FR-KMP-01', $form['form_no']);
        $this->assertSame('Yapıldı / Tahliye Edildi', $form['kriterler']['Y']);
        $this->assertCount(16, $form['sorular']);
    }

    public function test_talimat_silinirse_ve_risk_degerlendirmesi_yoksa_bildirim_verir(): void
    {
        $this->ekipman('uretim_atolye', 'CNC Tezgâhı');
        Talimat::where('firma_id', $this->firma->id)->delete();

        $anahtarlar = BildirimTarayici::firmaBildirimleri($this->firma)->pluck('anahtar');

        $this->assertContains('f'.$this->firma->id.':ekipman_talimat', $anahtarlar);
        $this->assertContains('f'.$this->firma->id.':ekipman_risk_yok', $anahtarlar);
    }

    public function test_ekipmansiz_firmada_da_ortak_egitim_ve_acil_durum_beklenir(): void
    {
        $rd = $this->degerlendirme();

        $eksik = EkipmanKatalogu::riskEksikleri($this->firma);
        $this->assertSame([EkipmanKatalogu::HER_FIRMA_ETIKET], array_keys($eksik['gruplar']));
        $this->assertSame(self::HER_FIRMA_TOPLAM, $eksik['toplam']);
        $this->assertContains('f'.$this->firma->id.':ekipman_risk', BildirimTarayici::firmaBildirimleri($this->firma)->pluck('anahtar'));

        // Eklenince revizyon nedeni "ekipman" değil ortak set olarak yazılır, bir daha önerilmez.
        EkipmanKatalogu::revizeEt($rd, $eksik['gruplar'][EkipmanKatalogu::HER_FIRMA_ETIKET]->pluck('id')->all(), [], []);
        $this->assertStringStartsWith('Ortak eğitim / acil durum maddeleri eklendi', $rd->fresh()->revizyon_nedeni);
        $this->assertSame(0, EkipmanKatalogu::riskEksikleri($this->firma)['toplam']);
    }

    /**
     * Katalogda risk kategorisi tanımlı olmayan ekipman tipi eklenince "eksik" değil, ayrı ve
     * daha dikkat çekici bir "kütüphanede yok" uyarısı verilir (23.10.2026 kullanıcı kararı).
     */
    public function test_kutuphanesiz_ekipman_tipi_icin_ozel_uyari_verilir(): void
    {
        $this->ekipman('kaldirma_iletme', 'Araç Üstü Yüksek Platform (Sepetli Platform / Cherry Picker)');

        $this->assertSame(['Araç Üstü Yüksek Platform (Sepetli Platform / Cherry Picker)'], EkipmanKatalogu::kutuphanesizTipler($this->firma));
        $this->assertContains('f'.$this->firma->id.':ekipman_kutuphane_yok', BildirimTarayici::firmaBildirimleri($this->firma)->pluck('anahtar'));

        // Kütüphanesi olan bir ekipman (torna) bu uyarıyı tetiklemez.
        $bosFirma = Firma::factory()->for($this->uzman)->create();
        $this->assertSame([], EkipmanKatalogu::kutuphanesizTipler($bosFirma));
    }

    public function test_risk_degerlendirmesi_olmayan_ekipmansiz_firmaya_kritik_uyari_verilmez(): void
    {
        $this->assertNotContains('f'.$this->firma->id.':ekipman_risk_yok', BildirimTarayici::firmaBildirimleri($this->firma)->pluck('anahtar'));
    }

    public function test_bildirimler_eksik_risk_ve_muayene_tarihi_icin_uyarir(): void
    {
        $this->torna();
        $this->ekipman('kaldirma_iletme', 'Forklift / Akülü & Dizel İstifleyici');
        $this->degerlendirme();

        $anahtarlar = BildirimTarayici::firmaBildirimleri($this->firma)->pluck('anahtar');

        $this->assertContains('f'.$this->firma->id.':ekipman_risk', $anahtarlar);
        $this->assertContains('f'.$this->firma->id.':ekipman_muayene', $anahtarlar);
    }

    /**
     * İş kalemi bazlı eksik kontrolü (23.10.2026): firma hangi iş kalemlerini yaptığını
     * işaretleyince (isg.kkd_matris.is_kalemleri[İnşaat / Şantiye]), o iş kaleminin
     * tehlike_kategorileri'ne karşılık gelen kütüphane maddeleri "eksik" sayılır — aynı NACE
     * kodundaki farklı kapsamlı firmaları ayırt eder.
     */
    public function test_is_kalemi_isaretlenince_kendi_kategorisi_eksik_gorunur(): void
    {
        $kategori = TehlikeKategorisi::create(['anahtar' => 'test_hafriyat', 'ad' => 'Hafriyat ve Kazı İşleri', 'sira' => 1]);
        Tehlike::create(['tehlike_kategorisi_id' => $kategori->id, 'kod' => 'TST-001', 'tehlike' => 'Kazı kenarının göçmesi']);
        Tehlike::create(['tehlike_kategorisi_id' => $kategori->id, 'kod' => 'TST-002', 'tehlike' => 'Kazı içinde yeraltı tesisatına zarar']);

        $this->firma->update(['is_kalemleri' => ['hafriyat_kazi']]);
        $this->degerlendirme();

        $eksik = EkipmanKatalogu::riskEksikleri($this->firma);

        $this->assertSame([EkipmanKatalogu::HER_FIRMA_ETIKET, 'İş Kalemi: Hafriyat ve Kazı İşleri'], array_keys($eksik['gruplar']));
        $this->assertCount(2, $eksik['gruplar']['İş Kalemi: Hafriyat ve Kazı İşleri']);
        $this->assertSame(2 + self::HER_FIRMA_TOPLAM, $eksik['toplam']);

        // İş kalemi işaretli değilse hiç önerilmez.
        $this->firma->update(['is_kalemleri' => null]);
        $bos = EkipmanKatalogu::riskEksikleri($this->firma);
        $this->assertArrayNotHasKey('İş Kalemi: Hafriyat ve Kazı İşleri', $bos['gruplar']);
    }

    /**
     * NACE grubu inşaat olan firmada acil durum seti atölyeye özgü yerine şantiyeye uygun
     * genel çalışma/tesis maddelerinden gelir (23.10.2026 kullanıcı kararı).
     */
    public function test_insaat_naceli_firmada_acil_durum_santiye_setinden_gelir(): void
    {
        $this->firma->update(['nace_kodu' => '41.20']);
        $this->degerlendirme();

        $eksik = EkipmanKatalogu::riskEksikleri($this->firma);
        $anahtarlar = $eksik['gruplar'][EkipmanKatalogu::HER_FIRMA_ETIKET]->pluck('tehlike_kategorisi_id')
            ->map(fn ($id) => TehlikeKategorisi::find($id)->anahtar)->unique()->values()->all();

        $this->assertNotContains('atolye_acil_durumlar', $anahtarlar);
    }

    public function test_sayfadan_cnc_eklenir_periyot_istenmez(): void
    {
        Livewire::test(PeriyodikKontrolSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('yeniEkipman', ['kategori' => 'uretim_atolye', 'tip' => 'CNC Tezgâhı', 'ekipman_adi' => 'CNC-1'])
            ->assertHasNoActionErrors();

        $cnc = IsEkipmani::where('firma_id', $this->firma->id)->sole();
        $this->assertSame('bekliyor', $cnc->vizeDurumu());
        $this->assertSame('Üretim & Atölye Makineleri (Tezgâhlar)', $cnc->kategori_adi);
    }

    /** 12.11.2026: birden çok talimat, tip değişince ekleme, listede var/yok + makine bazlı günlük form. */
    public function test_cok_talimatli_ekipman_tip_degisimi_ve_listedeki_belge_durumu(): void
    {
        $pano = $this->ekipman('elektrik_topraklama', 'Elektrik Ana & Tali Dağıtım Panoları');
        $this->assertEqualsCanonicalizing(['Elektrik Panosunda Çalışma Talimatı', 'Kilitleme-Etiketleme (LOTO) Talimatı'],
            Talimat::where('firma_id', $this->firma->id)->pluck('baslik')->all());

        // Önce talimatsız tiple kaydedilip sonradan torna yapılan makinenin talimatı da gelir.
        $makine = $this->ekipman('uretim_atolye', 'Satıh Taşlama Tezgâhı');
        $makine->update(['tip' => 'Torna Tezgâhı']);
        $this->assertTrue(Talimat::where('firma_id', $this->firma->id)->where('baslik', 'ÜNİVERSAL TORNA TEZGAHI GÜVENLİ ÇALIŞMA TALİMATI')->exists());

        $this->assertCount(1, GunlukEkipmanKontrolUretici::sayfalar($this->firma, $makine->id));

        $sayfa = Livewire::test(PeriyodikKontrolSayfasi::class)->set('firmaId', $this->firma->id);
        $satir = collect($sayfa->get('satirlar'))->keyBy('id');
        $this->assertSame('Torna Tezgâhı', $satir[$makine->id]['gunluk_form']);
        $this->assertNotNull($satir[$makine->id]['talimatlar'][0]['id']);
        $this->assertNull($satir[$pano->id]['gunluk_form']);
        $sayfa->assertSee('Günlük kontrol: yok')
            ->call('gunlukFormPdf', $makine->id)->assertFileDownloaded()
            ->call('talimatPdf', $satir[$makine->id]['talimatlar'][0]['id'])->assertFileDownloaded();

        // Firmadan silinen talimat "ekle" olarak görünür ve tek tıkla geri gelir.
        Talimat::where('baslik', 'Kilitleme-Etiketleme (LOTO) Talimatı')->delete();
        $sayfa->call('talimatlariTamamla')->assertSee('Talimat: Kilitleme-Etiketleme (LOTO) Talimatı');
    }

    public function test_katalogdaki_her_talimat_ve_form_kutuphanede_bulunur(): void
    {
        foreach (config('ekipman_katalogu.tipler') as $tip => $d) {
            $this->assertCount(count((array) ($d['talimat'] ?? [])), EkipmanKatalogu::talimatSablonlari($tip), $tip);
            if ($d['kontrol_formu'] ?? null) {
                $this->assertNotNull(EkipmanKatalogu::kontrolFormu($tip), $tip);
            }
        }
    }
}
