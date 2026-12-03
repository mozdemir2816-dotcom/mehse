<?php

namespace Tests\Feature;

use App\Filament\Pages\YillikPlan\YillikCalismaPlani;
use App\Models\AcilDurumPlani;
use App\Models\AtamaYazisi;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsgProfesyoneli;
use App\Models\KimyasalUrun;
use App\Models\KurulToplantisi;
use App\Models\MuayeneFormu;
use App\Models\OrtamOlcumu;
use App\Models\RiskDegerlendirmesi;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\YillikCalismaBelgeUretici;
use App\Support\YillikCalismaSektorSablonu;
use App\Support\YillikPlanExcelUretici;
use App\Support\YillikPlanGerceklesme;
use App\Support\YillikPlanTopluIndirme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class YillikCalismaPlaniSuperYukseltmeTest extends TestCase
{
    use RefreshDatabase;

    private function hazirla(array $firmaEk = []): array
    {
        $user = User::factory()->create();
        $igu = IsgProfesyoneli::create([
            'user_id' => $user->id,
            'tip' => 'igu',
            'ad_soyad' => 'Mehmet Uzman',
            'unvan' => 'A Sınıfı İGU',
            'sertifika_no' => 'IGU-2026-999',
        ]);
        $hekim = IsgProfesyoneli::create([
            'user_id' => $user->id,
            'tip' => 'isyeri_hekimi',
            'ad_soyad' => 'Dr. Ayşe Hekim',
            'unvan' => 'İşyeri Hekimi',
            'sertifika_no' => 'IH-2026-555',
        ]);
        $firma = Firma::factory()->for($user)->create(array_merge([
            'unvan' => 'Örnek Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 65,
            'nace_kodu' => '25.11.01',
            'isveren_ad' => 'Ali Patron',
            'igu_id' => $igu->id,
            'isyeri_hekimi_id' => $hekim->id,
            'sozlesme_baslangic' => null,
        ], $firmaEk));

        return [$user, $firma];
    }

    public function test_tum_varsayilan_faaliyetlerde_mevzuat_dayanagi_tam_ve_sektor_sablonlari_calisir(): void
    {
        foreach (config('yillik_plan_sablonu.faaliyetler') as $i => $f) {
            $yasal = (string) ($f['yasal_gereklilik'] ?? '');
            $this->assertGreaterThan(20, mb_strlen($yasal), "Satır {$i} mevzuat dayanağı eksik: {$yasal}");
        }

        [$user, $firma] = $this->hazirla(['nace_kodu' => '62.01.01', 'tehlike_sinifi' => 'az_tehlikeli']);
        $ofis = YillikCalismaSektorSablonu::uret($firma, 2027, 'ofis_hizmet');
        $ofisKonular = collect($ofis)->pluck('ana_konu')->all();
        $this->assertNotContains('PATLAYICI ORTAM', $ofisKonular);
        $this->assertContains('ÖZEL POLİTİKA GRUPLARI', $ofisKonular);

        [$user2, $madenFirma] = $this->hazirla(['nace_kodu' => '07.10.01', 'tehlike_sinifi' => 'cok_tehlikeli']);
        $maden = YillikCalismaSektorSablonu::uret($madenFirma, 2027, 'maden');
        $tatbikat = collect($maden)->first(fn ($f) => str_contains($f['faaliyet'], 'tatbikat'));
        $this->assertSame('planlandi', $tatbikat['aylar'][3]);
        $this->assertSame('planlandi', $tatbikat['aylar'][9]);
        $this->assertContains('MADEN GÜVENLİĞİ', collect($maden)->pluck('ana_konu')->all());
    }

    public function test_ondort_modulden_otomatik_g_gerceklesme_islenir(): void
    {
        [$user, $firma] = $this->hazirla();
        $plan = YillikPlan::firmaYilIcin($firma, 2026);

        RiskDegerlendirmesi::create(['firma_id' => $firma->id, 'yontem' => 'fine_kinney', 'rapor_tarihi' => '2026-02-15']);
        AcilDurumPlani::create(['firma_id' => $firma->id, 'rapor_tarihi' => '2026-03-10']);
        IsEkipmani::create(['firma_id' => $firma->id, 'ekipman_adi' => 'Vinç 1', 'kategori' => 'kaldirma_iletme', 'son_muayene_tarihi' => '2026-04-20', 'aktif' => true]);
        MuayeneFormu::create(['firma_id' => $firma->id, 'calisan_ad' => 'Test Kişi', 'muayene_tarihi' => '2026-05-05']);
        OrtamOlcumu::create(['firma_id' => $firma->id, 'olcumler' => [['parametre' => 'Gürültü', 'olcum_tarihi' => '2026-06-12']]]);
        KimyasalUrun::create(['firma_id' => $firma->id, 'urun_adi' => 'Tiner', 'sds_tarihi' => '2026-07-08']);
        AtamaYazisi::create(['firma_id' => $firma->id, 'rol_anahtari' => 'calisan_temsilcisi', 'calisan_ad' => 'Veli', 'tarih' => '2026-01-18']);

        $degisen = YillikPlanGerceklesme::isle($plan);
        $this->assertGreaterThanOrEqual(7, $degisen);

        $faaliyetler = collect($plan->fresh()->faaliyetler);
        $this->assertSame('tamamlandi', $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Risk değerlendirmesinin'))['aylar'][1]);
        $this->assertSame('tamamlandi', $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Acil durum planının'))['aylar'][2]);
        $this->assertSame('tamamlandi', $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Kaldırma ve iletme'))['aylar'][3]);
        $this->assertSame('tamamlandi', $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Periyodik sağlık muayeneleri'))['aylar'][4]);
        $this->assertSame('tamamlandi', $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Gürültü, toz'))['aylar'][5]);
        $this->assertSame('tamamlandi', $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Kimyasal envanter'))['aylar'][6]);
        $this->assertSame('tamamlandi', $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Çalışan temsilcisi'))['aylar'][0]);
    }

    public function test_pdf_word_imzali_excel_ve_tum_firmalar_zip_uretilir(): void
    {
        [$user, $firma] = $this->hazirla();
        KurulToplantisi::create([
            'firma_id' => $firma->id,
            'toplanti_no' => 'KRL-2026-01',
            'tarih' => '2026-01-15',
            'durum' => 'tamamlandi',
        ]);

        $plan = YillikPlan::firmaYilIcin($firma, 2026);
        $veri = YillikCalismaBelgeUretici::veri($plan, true);
        $html = view('pdf.yillik-calisma-plani', $veri)->render();

        $this->assertStringContainsString('31.12.2026', $html);
        $this->assertStringContainsString('KRL-2026-01', $html);
        $this->assertStringContainsString('IGU-2026-999', $html);
        $this->assertStringContainsString('SHA-256', $html);

        $pdf = YillikCalismaBelgeUretici::pdfIcerik($plan, true);
        $this->assertStringStartsWith('%PDF-', $pdf);

        $wordResp = YillikCalismaBelgeUretici::word($plan, true);
        $this->assertSame(200, $wordResp->getStatusCode());

        // İmzalı Excel görevli adı ve belge numarasını basmalı
        $excel = YillikPlanExcelUretici::calismaDoldur($plan, null, true);
        $sayfa = $excel->getSheetByName('Yıllık Çalışma Planı');
        $metinler = collect($sayfa->toArray())->flatten()->filter()->implode(' ');
        $this->assertStringContainsString('IGU-2026-999', $metinler);

        // Tüm Firmalar YÇP Klasörlü ZIP
        $zipSonuc = YillikPlanTopluIndirme::tumFirmalarCalismaZip(collect([$firma]), 2026, null, true, 'pdf_excel');
        $this->assertSame(1, $zipSonuc['adet']);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipSonuc['zip_yolu']) === true);
        $this->assertSame(2, $zip->numFiles); // 1 PDF + 1 Excel
        $zip->close();
        @unlink($zipSonuc['zip_yolu']);
    }

    public function test_faz3_analitik_satir_duzenleme_siralama_periyot_ve_filtre_calisir(): void
    {
        [$user, $firma] = $this->hazirla();
        $this->actingAs($user);

        $comp = Livewire::test(YillikCalismaPlani::class)
            ->set('firmaId', $firma->id)
            ->set('yil', 2026)
            ->assertSee('12 Aylık Planlanan (P) vs Gerçekleşen (G)')
            ->assertSee('Kategori & Sorumlu Analizi', false);

        $analiz = $comp->get('calismaAnalizi');
        $this->assertCount(12, $analiz['aylik']);
        $this->assertNotEmpty($analiz['kategoriler']);

        // Satır içi düzenleme
        $comp->call('faaliyetDuzenleAc', 0)
            ->set('duzenleFaaliyet', 'Güncellenmiş YÇP Faaliyeti')
            ->set('duzenleSorumlu', 'İGU & İşveren')
            ->call('faaliyetDuzenleKaydet');

        $plan = YillikPlan::where('firma_id', $firma->id)->where('yil', 2026)->firstOrFail();
        $this->assertSame('Güncellenmiş YÇP Faaliyeti', $plan->faaliyetler[0]['faaliyet']);
        $this->assertSame('İGU & İşveren', $plan->faaliyetler[0]['sorumlu']);

        // Tek tık 3 ayda 1 periyot dağıtımı
        $comp->call('faaliyetPeriyotUygula', 0, 'uc_ay');
        $aylar = $plan->fresh()->faaliyetler[0]['aylar'];
        $this->assertSame('planlandi', $aylar[2]);
        $this->assertSame('planlandi', $aylar[5]);
        $this->assertSame('bos', $aylar[0]);

        // Satır taşıma (0 → 1)
        $comp->call('faaliyetTasi', 0, 1);
        $this->assertSame('Güncellenmiş YÇP Faaliyeti', $plan->fresh()->faaliyetler[1]['faaliyet']);

        // Ayı toplu G yapma (Mart = 2)
        $comp->call('ayiTopluGerceklestir', 2);
        $this->assertSame('tamamlandi', $plan->fresh()->faaliyetler[1]['aylar'][2]);
    }

    public function test_elli_calisan_alti_isyerinde_isg_kurulu_satiri_muafiyet_aciklamasi_tasir(): void
    {
        [$user, $firma] = $this->hazirla();
        $firma->update(['calisan_sayisi' => 18]);
        $this->actingAs($user);

        $plan = YillikPlan::firmaYilIcin($firma->fresh(), 2026);
        $kurulIdx = collect($plan->faaliyetler)->search(fn ($f) => ($f['ana_konu'] ?? '') === 'İSG KURULU');
        $this->assertNotFalse($kurulIdx);
        $this->assertTrue(YillikPlan::kurulMuafMi($plan->faaliyetler[$kurulIdx], $firma->fresh()));

        // PDF HTML & Excel çıktısında yönetmelik dayanaklı muafiyet açıklaması
        $pdfHtml = view('pdf.yillik-calisma-plani', YillikCalismaBelgeUretici::veri($plan, true))->render();
        $this->assertStringContainsString('Muaf (&lt;50)', $pdfHtml);
        $this->assertStringContainsString('6331 s.K. md.22', $pdfHtml);

        $kitap = YillikPlanExcelUretici::calismaDoldur($plan, null, false);
        $sayfa = $kitap->getActiveSheet();
        $kurulSatir = null;
        for ($r = 8; $r <= 50; $r++) {
            if (trim((string) $sayfa->getCell("B{$r}")->getValue()) === 'İSG KURULU') {
                $kurulSatir = $r;
                break;
            }
        }
        $this->assertNotNull($kurulSatir);
        $this->assertSame('Muaf (<50)', $sayfa->getCell("AE{$kurulSatir}")->getValue());
        $this->assertStringContainsString('6331 s.K. md.22', (string) $sayfa->getCell("AD{$kurulSatir}")->getValue());

        // YÇP PDF tam 2 sayfaya dengeli sığar ve MEHSE logosunu taşır
        $pdfBytes = YillikCalismaBelgeUretici::pdfIcerik($plan, true);
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page\b/', $pdfBytes));
        $this->assertTrue(collect($sayfa->getDrawingCollection())->contains(fn ($d) => $d->getName() === 'MEHSE Logosu'));
    }
}
