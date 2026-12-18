<?php

namespace Tests\Feature;

use App\Filament\Pages\FirmaKimyasallari;
use App\Filament\Pages\IsIzinFormu as IsIzinSayfasi;
use App\Filament\Pages\IsverenTebligleri;
use App\Filament\Pages\KkdTakip;
use App\Models\ArsivDosya;
use App\Models\AtamaYazisi;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsIzinFormu;
use App\Models\KimyasalUrun;
use App\Models\KkdZimmet;
use App\Models\KurulToplantisi;
use App\Models\RiskDegerlendirmesi;
use App\Models\Taseron;
use App\Models\TatbikatTutanagi;
use App\Models\Teblig;
use App\Models\TebligLogu;
use App\Models\TespitOneriDefteri;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\KimyasalEnvanterUretici;
use App\Support\KimyasalKatalogVerisi;
use App\Support\KkdTakipUretici;
use App\Support\RiskDegerlendirmesiUretici;
use App\Support\TaseronKoordinasyonUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class Faz5IleriMevzuatVeBelgeTamamlamaTest extends TestCase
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
            'unvan' => 'Faz 5 İleri Mevzuat Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 65,
        ]);
    }

    public function test_hayati_tehlike_csgb_m8_2_dilekcesi_pdf_uretir_ve_ministry_escalated_loglar(): void
    {
        $teblig = Teblig::create([
            'teblig_no' => 'TB-2026-8801',
            'company_id' => $this->firma->id,
            'sender_user_id' => $this->uzman->id,
            'category' => 'HAYATI_TEHLIKE',
            'title' => 'Yüksekte Çalışmada Yaşam Hattı Yok',
            'content' => 'Çatı kenarında korkuluk ve yaşam hattı bulunmadan çalışma yapıldığı tespit edilmiştir.',
            'content_hash' => hash('sha256', 'hayati-test'),
            'status' => 'SENT',
            'sent_at' => now()->subHours(30),
        ]);

        Livewire::test(IsverenTebligleri::class)
            ->set('firmaId', $this->firma->id)
            ->call('csgbDilekcesiIndir', $teblig->id)
            ->assertFileDownloaded();

        $this->assertDatabaseHas('teblig_loglari', [
            'teblig_id' => $teblig->id,
            'event_type' => 'MINISTRY_ESCALATED',
        ]);
        $this->assertStringContainsString('6331 m.8/2', TebligLogu::OLAY_ETIKETLERI['MINISTRY_ESCALATED']);

        // Genel kategorili tebliğde ÇSGB dilekçesi üretilmez
        $genel = Teblig::create([
            'teblig_no' => 'TB-2026-8802',
            'company_id' => $this->firma->id,
            'sender_user_id' => $this->uzman->id,
            'category' => 'GENEL',
            'title' => 'Genel Hatırlatma',
            'content' => 'Standart bildirim metni.',
            'content_hash' => hash('sha256', 'genel-test'),
            'status' => 'SENT',
            'sent_at' => now(),
        ]);
        Livewire::test(IsverenTebligleri::class)
            ->set('firmaId', $this->firma->id)
            ->call('csgbDilekcesiIndir', $genel->id)
            ->assertNoFileDownloaded();
    }

    public function test_rd_revizyon_tarihcesi_yillik_plan_ocak_kurul_onayi_tatbikat_ve_defter_suretleri(): void
    {
        // 1) Yıllık Plan kurul onay özeti sonraki yıl Ocak toplantısını (YDR gündemli) yakalar
        $yp = YillikPlan::create(['firma_id' => $this->firma->id, 'yil' => 2026]);
        KurulToplantisi::create([
            'firma_id' => $this->firma->id,
            'toplanti_no' => 'KRL-2026-11',
            'tarih' => Carbon::parse('2026-11-10'),
            'durum' => 'tamamlandi',
            'notlar' => 'Rutin saha gündemi',
        ]);
        KurulToplantisi::create([
            'firma_id' => $this->firma->id,
            'toplanti_no' => 'KRL-2027-01',
            'tarih' => Carbon::parse('2027-01-18'),
            'durum' => 'tamamlandi',
            'notlar' => '2026 Yıllık Değerlendirme Raporu onaylandı',
        ]);
        $this->assertStringContainsString('KRL-2027-01 (18.01.2027)', (string) $yp->fresh('firma')->kurulOnayOzeti());

        // 2) Şablon yazım hataları temizlendi
        $sablonMetin = json_encode(config('yillik_plan_sablonu'), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('EkibiEğitimi', (string) $sablonMetin);
        $this->assertStringNotContainsString('Yangın sündürme', (string) $sablonMetin);
        $this->assertStringNotContainsString('Kuruluşutan', (string) $sablonMetin);

        // 3) Tatbikat PDF'inde Çalışan Temsilcisi imza kutusu yer alır
        AtamaYazisi::create([
            'firma_id' => $this->firma->id,
            'rol_anahtari' => 'calisan_temsilcisi',
            'rol_basligi' => 'Çalışan Temsilcisi',
            'tarih' => now(),
            'uyeler' => [['ad_soyad' => 'Ayşe Temsilci']],
        ]);
        $tatbikat = TatbikatTutanagi::create([
            'firma_id' => $this->firma->id,
            'senaryo' => 'yangin',
            'tatbikat_tarihi' => now(),
        ]);
        $tatHtml = view('pdf.tatbikat-tutanagi', [
            'tutanak' => $tatbikat,
            'firma' => $this->firma->fresh(),
        ])->render();
        $this->assertStringContainsString('Çalışan Temsilcisi', $tatHtml);
        $this->assertStringContainsString('Ayşe Temsilci', $tatHtml);

        // 4) Onaylı Defter PDF suret dağılımı m.7/4 uyumlu
        $defter = TespitOneriDefteri::create(['firma_id' => $this->firma->id, 'maddeler' => []]);
        $defterHtml = view('pdf.tespit-oneri-defteri', [
            'firma' => $this->firma,
            'defter' => $defter,
            'maddeler' => [],
            'uzman' => ['ad' => 'Uzman', 'unvan' => 'İGU', 'belge_no' => '123'],
            'hekim' => ['ad' => 'Hekim', 'unvan' => 'İH', 'belge_no' => '456'],
            'isveren' => 'İşveren Test',
        ])->render();
        $this->assertStringContainsString('1. Asıl Suret: İşveren', $defterHtml);
        $this->assertStringContainsString('2. Suret: İş Güvenliği Uzmanı', $defterHtml);
        $this->assertStringContainsString('3. Suret: İşyeri Hekimi', $defterHtml);

        // 5) RD PDF Revizyon Tarihçesi tablosunu basar
        $rd = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'belge_no' => 'RD-2026-501',
            'yontem' => 'matris_5x5',
            'revizyon_no' => 1,
            'revizyon_nedeni' => 'Yeni makine kurulumu',
            'rapor_tarihi' => now(),
        ]);
        $rdHtml = view('pdf.risk-degerlendirmesi', RiskDegerlendirmesiUretici::veri($rd) + [
            'bolum' => 'yatay',
        ])->render();
        $this->assertStringContainsString('REVİZYON TARİHÇESİ', $rdHtml);
        $this->assertStringContainsString('Yeni makine kurulumu', $rdHtml);
    }

    public function test_kimyasal_genisletilmis_uyumsuzluk_nxn_matris_pdf_ve_egitim_puan_basimi(): void
    {
        $asit = KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Hidroklorik Asit',
            'cas_no' => '7647-01-0',
            'ghs' => ['ghs05'],
            'aktif' => true,
        ]);
        $siyanur = KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Sodyum Siyanür',
            'cas_no' => '143-33-9',
            'ghs' => ['ghs06'],
            'aktif' => true,
        ]);
        $oksijen = KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Oksijen Tüpü',
            'cas_no' => '7782-44-7',
            'ghs' => ['ghs03', 'ghs04'],
            'aktif' => true,
        ]);
        $asetilen = KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Asetilen Gazı Tüpü',
            'cas_no' => '74-86-2',
            'ghs' => ['ghs02', 'ghs04'],
            'aktif' => true,
        ]);

        $uyumsuzluklar = collect(KimyasalKatalogVerisi::depolamaUyumsuzluklari(collect([$asit, $siyanur, $oksijen, $asetilen])));
        $this->assertTrue($uyumsuzluklar->contains(fn ($u) => str_contains($u['baslik'], 'HCN')));
        $this->assertTrue($uyumsuzluklar->contains(fn ($u) => str_contains($u['baslik'], '≥6 m')));

        $matris = KimyasalKatalogVerisi::depolamaMatrisi(collect([$asit, $siyanur]));
        $this->assertSame('yasak', $matris['hucreler'][0][1]);

        // N×N Depolama Matrisi PDF üretilir
        $yanit = KimyasalEnvanterUretici::depolamaMatrisiPdf($this->firma);
        ob_start();
        $yanit->sendContent();
        $this->assertStringStartsWith('%PDF', ob_get_clean());

        Livewire::test(FirmaKimyasallari::class)
            ->set('firmaId', $this->firma->id)
            ->call('depolamaMatrisiPdfIndir')
            ->assertFileDownloaded();

        // Eğitim Katılım PDF'inde girilmiş ön test / son test puanları basılır
        $egitim = EgitimKatilim::create([
            'firma_id' => $this->firma->id,
            'baslik_anahtari' => 'genel',
            'belge_tarihi' => now(),
            'katilimcilar' => [
                ['ad_soyad' => 'Ali Puanlı', 'tc' => '12345678901', 'gorev' => 'Operatör', 'on_test' => 55, 'son_test' => 95],
            ],
        ]);
        $egHtml = view('pdf.egitim-katilim', [
            'kayit' => $egitim,
            'firma' => $this->firma,
            'konuBloklari' => [],
            'en' => false,
            'ikiGun' => false,
        ])->render();
        $this->assertStringContainsString('>55<', $egHtml);
        $this->assertStringContainsString('>95<', $egHtml);
    }

    public function test_kkd_ce_nb_taseron_ptw_kilidi_ve_kalici_koordinasyon_arsivi(): void
    {
        Storage::fake('public');

        // 1) KKD CE/NB + EN standardı zimmette kaydedilip PDF'e aktarılır
        Livewire::test(KkdTakip::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('yeniZimmet', [
                'personel_ad_soyad' => 'Veli KKD',
                'teslim_tarihi' => now()->toDateString(),
                'kategori' => 'bas_yuz',
                'tur' => 'Endüstriyel Emniyet Bareti',
                'adet' => 1,
                'durum' => 'teslim_edildi',
                'en_standardi' => 'EN 361',
                'ce_nb_no' => 'CE 0082',
                'kkd_kategorisi_ab' => 'Kat III',
            ])
            ->assertHasNoActionErrors();

        $zimmet = KkdZimmet::where('firma_id', $this->firma->id)->firstOrFail();
        $this->assertStringContainsString('CE 0082', (string) $zimmet->aciklama);
        $this->assertStringContainsString('EN 361', (string) $zimmet->aciklama);

        $kkdPdf = KkdTakipUretici::personelZimmetFormu($zimmet);
        ob_start();
        $kkdPdf->sendContent();
        $this->assertStringStartsWith('%PDF', ob_get_clean());

        // 2) Evrakı eksik taşerona PTW onaya gönderilemez
        Taseron::create([
            'firma_id' => $this->firma->id,
            'tur' => 'alt_isveren',
            'unvan' => 'Eksik Evraklı Taşeron Ltd.',
            'sozlesme_baslangic' => now()->subMonth(),
            'sozlesme_bitis' => now()->addMonths(5),
            'aktif' => true,
        ]);
        $ptw = IsIzinFormu::create([
            'firma_id' => $this->firma->id,
            'izin_no' => 'PTW-2026-99',
            'calisma_alani' => 'Çatı',
            'is_detayi' => 'Bakım',
            'izin_turleri' => ['yuksekte_calisma'],
            'taseron' => 'Eksik Evraklı Taşeron Ltd.',
            'durum' => 'taslak',
        ]);

        Livewire::test(IsIzinSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->call('onayaGonder', $ptw->id);
        $this->assertSame('taslak', $ptw->fresh()->durum);

        // 3) Koordinasyon Tutanağı PDF üretilince ArsivDosya'ya kalıcı arşivlenir
        $koordPdf = TaseronKoordinasyonUretici::pdf($this->firma);
        ob_start();
        $koordPdf->sendContent();
        $this->assertStringStartsWith('%PDF', ob_get_clean());

        $this->assertDatabaseHas('arsiv_dosyalari', [
            'firma_id' => $this->firma->id,
            'kategori' => 'taseron_koordinasyon',
        ]);
        $arsiv = ArsivDosya::where('firma_id', $this->firma->id)->where('kategori', 'taseron_koordinasyon')->firstOrFail();
        $this->assertTrue(Storage::disk('public')->exists($arsiv->dosya_yolu));
    }
}
