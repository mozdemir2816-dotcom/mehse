<?php

namespace Tests\Feature;

use App\Filament\Pages\YillikPlan\YillikCalismaPlani;
use App\Filament\Pages\YillikPlan\YillikDegerlendirmeRaporu;
use App\Filament\Pages\YillikPlan\YillikEgitimPlani;
use App\Models\Calisan;
use App\Models\EgitimAtamasi;
use App\Models\EgitimPaketi;
use App\Models\Firma;
use App\Models\RiskDegerlendirmesi;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\EgitimKonulari;
use App\Support\YillikDegerlendirmeBelgeUretici;
use App\Support\YillikEgitimBelgeUretici;
use App\Support\YillikEgitimPlanlayici;
use App\Support\YillikPlanGerceklesme;
use App\Support\YillikPlanUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class YillikEgitimVeDegerlendirmeSuperTest extends TestCase
{
    use RefreshDatabase;

    private function hazirla(): array
    {
        $user = User::factory()->create();
        $firma = Firma::factory()->for($user)->create([
            'unvan' => 'Anadolu İnşaat A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 65,
            'nace_kodu' => '41.20.02',
        ]);

        return [$user, $firma];
    }

    public function test_yep_satir_ici_online_yuz_yuze_ve_egitim_yeri_secimi_ve_mevzuat_kilidi(): void
    {
        [$user, $firma] = $this->hazirla();
        $this->actingAs($user);

        $lw = Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->set('yil', (int) now()->format('Y'));

        $plan = YillikPlan::where('firma_id', $firma->id)->firstOrFail();
        $genelIdx = collect($plan->egitimler)->search(fn ($e) => ($e['kategori'] ?? '') === 'genel');
        $digerIdx = collect($plan->egitimler)->search(fn ($e) => ($e['kategori'] ?? '') === 'diger');

        $this->assertNotFalse($genelIdx);
        $this->assertNotFalse($digerIdx);

        // İSGNET tarzı doğrudan yöntem seçimi + Eğitim Yeri otomatik uyumu
        $lw->call('egitimYontemSec', $genelIdx, 'uzaktan');
        $plan->refresh();
        $this->assertSame('uzaktan', $plan->egitimler[$genelIdx]['yontem']);
        $this->assertSame('Online (MEHSE LMS)', $plan->egitimler[$genelIdx]['egitim_yeri']);

        $lw->call('egitimYontemSec', $genelIdx, 'karma');
        $plan->refresh();
        $this->assertSame('karma', $plan->egitimler[$genelIdx]['yontem']);
        $this->assertSame('Karma (LMS + Eğitim Salonu)', $plan->egitimler[$genelIdx]['egitim_yeri']);

        // Satır içi Eğitim Yeri güncelleme
        $lw->call('egitimYeriGuncelle', $genelIdx, 'İşyeri / Saha (Uygulamalı)');
        $plan->refresh();
        $this->assertSame('İşyeri / Saha (Uygulamalı)', $plan->egitimler[$genelIdx]['egitim_yeri']);

        // Zorunlu yüz yüze (5. bölüm) online yapılamaz
        $lw->call('egitimYontemSec', $digerIdx, 'uzaktan');
        $plan->refresh();
        $this->assertSame('yuz_yuze', $plan->egitimler[$digerIdx]['yontem']);
    }

    public function test_yep_ise_baslama_ve_teknoloji_bagimliligi_ekleme_ve_toplu_online(): void
    {
        [$user, $firma] = $this->hazirla();
        $this->actingAs($user);

        $lw = Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->set('yil', (int) now()->format('Y'))
            ->call('iseBaslamaEgitimiEkle');

        $plan = YillikPlan::where('firma_id', $firma->id)->firstOrFail();
        $konular = collect($plan->egitimler)->pluck('konu');

        $this->assertTrue($konular->contains(fn ($k) => str_contains($k, 'İşe Başlama Eğitimi')));
        $this->assertTrue($konular->contains(fn ($k) => str_contains($k, 'teknoloji bağımlılığı')));

        // İşe başlama satırı zorunlu yüz yüze kilitli olmalı
        $iseBaslama = collect($plan->egitimler)->first(fn ($e) => str_contains((string) ($e['konu'] ?? ''), 'İşe Başlama'));
        $this->assertTrue(YillikEgitimPlanlayici::zorunluYuzYuzeMi($iseBaslama, $firma));

        // Toplu online: uygunlar online olur, zorunlular yüz yüze kalır
        $lw->call('egitimTopluYontemUygula', 'uzaktan');
        $plan->refresh();
        foreach ($plan->egitimler as $satir) {
            if (YillikEgitimPlanlayici::zorunluYuzYuzeMi($satir, $firma)) {
                $this->assertSame('yuz_yuze', $satir['yontem']);
            } else {
                $this->assertSame('uzaktan', $satir['yontem']);
            }
        }
    }

    public function test_yep_analitik_satir_duzenleme_ve_pdf_word_cikti(): void
    {
        [$user, $firma] = $this->hazirla();
        $this->actingAs($user);

        $lw = Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->set('yil', (int) now()->format('Y'));

        $plan = YillikPlan::where('firma_id', $firma->id)->firstOrFail();

        // Satır içi düzenleme + periyot + toplu G
        $lw->call('egitimDuzenleAc', 0)
            ->set('duzenleEgitimKonu', 'Güncellenmiş Temel Mevzuat Eğitimi')
            ->set('duzenleEgitimYeri', 'Eğitim Salonu (Yüz Yüze)')
            ->set('duzenleEgitimHedefKitle', 'Şantiye Ekibi')
            ->call('egitimDuzenleKaydet')
            ->call('egitimPeriyotUygula', 0, 'alti_aylik');

        $plan->refresh();
        $this->assertSame('Güncellenmiş Temel Mevzuat Eğitimi', $plan->egitimler[0]['konu']);
        $this->assertSame('Şantiye Ekibi', $plan->egitimler[0]['hedef_kitle']);
        $this->assertSame('planlandi', $plan->egitimler[0]['aylar'][0]);
        $this->assertSame('planlandi', $plan->egitimler[0]['aylar'][6]);

        $analiz = $plan->egitimAnalizi();
        $this->assertGreaterThan(0, $analiz['satir_sayisi']);
        $this->assertCount(12, $analiz['aylik']);
        $this->assertCount(5, $analiz['kategoriler']);
        $this->assertSame(64, strlen($plan->egitimBelgeHash()));

        // PDF & Word çıktısı
        $pdfBytes = YillikEgitimBelgeUretici::pdfIcerik($plan, true);
        $this->assertStringStartsWith('%PDF-', $pdfBytes);

        $wordResp = YillikEgitimBelgeUretici::word($plan, true);
        $this->assertSame(200, $wordResp->getStatusCode());
        $this->assertStringContainsString('.docx', (string) $wordResp->headers->get('content-disposition'));
    }

    public function test_ydr_plan_gerceklesen_kpi_filtre_pdf_ve_word_cikti(): void
    {
        [$user, $firma] = $this->hazirla();
        $this->actingAs($user);

        $lw = Livewire::test(YillikDegerlendirmeRaporu::class)
            ->set('firmaId', $firma->id)
            ->set('yil', (int) now()->format('Y'))
            ->assertSee('Yıllık Çalışma Planı (YÇP)')
            ->assertSee('Yıllık Eğitim Planı (YEP)')
            ->assertSee('Verilerimi Getir')
            ->call('degerlendirmeSistemdenHizliYenile')
            ->set('ydFiltre', 'sablon')
            ->call('ydFiltreTemizle');

        $plan = YillikPlan::where('firma_id', $firma->id)->firstOrFail();
        $analiz = $plan->degerlendirmeAnalizi();
        $this->assertGreaterThan(30, $analiz['toplam']);
        $this->assertSame(64, strlen($plan->degerlendirmeBelgeHash()));

        // YDR PDF tam 2 dengeli sayfaya sığar + Word (.docx) 2 sayfa üretilir
        $ydrPdf = YillikPlanUretici::pdfIcerik($plan, true);
        $this->assertStringStartsWith('%PDF-', $ydrPdf);
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page\b/', $ydrPdf));

        $pdfResp = YillikPlanUretici::pdf($plan, true);
        $this->assertSame(200, $pdfResp->getStatusCode());

        $wordResp = YillikDegerlendirmeBelgeUretici::word($plan, true);
        $this->assertSame(200, $wordResp->getStatusCode());
        $this->assertStringContainsString('.docx', (string) $wordResp->headers->get('content-disposition'));

        // Resmi MEHSE logosu & sembolü evraklarda düz metin yerine görsel olarak kullanılır
        $this->assertStringStartsWith('data:image/png;base64,', (string) \App\Support\MarkaLogosu::logoDataUri());
        $this->assertStringStartsWith('data:image/png;base64,', (string) \App\Support\MarkaLogosu::sembolDataUri());
        $ycpHtml = view('pdf.yillik-calisma-plani', \App\Support\YillikCalismaBelgeUretici::veri($plan, true))->render();
        $yepHtml = view('pdf.yillik-egitim-plani', \App\Support\YillikEgitimBelgeUretici::veri($plan, true))->render();
        $this->assertStringContainsString('data:image/png;base64,', $ycpHtml);
        $this->assertStringNotContainsString('>MEHSE İSG<', $ycpHtml);
        $this->assertStringContainsString('data:image/png;base64,', $yepHtml);
        $this->assertStringNotContainsString('>MEHSE İSG<', $yepHtml);
    }

    public function test_yep_iki_sayfali_ciktida_her_sayfada_firma_bilgileri_ve_imza_alani_bulunur(): void
    {
        [$user, $firma] = $this->hazirla();
        $firma->update([
            'sgk_sicil_no' => '24120010112345670160883000',
            'adres' => 'Organize Sanayi Bölgesi 4. Cadde No:42 Nilüfer / Bursa',
        ]);
        $this->actingAs($user);

        $plan = YillikPlan::firmaYilIcin($firma->fresh(), 2026);
        $veri = YillikEgitimBelgeUretici::veri($plan, true);
        $this->assertCount(2, $veri['sayfalar']);

        $html = view('pdf.yillik-egitim-plani', $veri)->render();
        $this->assertSame(2, substr_count($html, '<table class="ust-serit">'));
        $this->assertSame(2, substr_count($html, '<table class="kunye">'));
        $this->assertSame(2, substr_count($html, '<table class="imza">'));
        $this->assertSame(2, substr_count($html, '24120010112345670160883000'));
        $this->assertSame(2, substr_count($html, 'Organize Sanayi Bölgesi 4. Cadde No:42 Nilüfer / Bursa'));
        $this->assertSame(2, substr_count($html, 'İŞVEREN / İŞVEREN VEKİLİ'));
        $this->assertStringContainsString('Sayfa:</strong> 1 / 2', $html);
        $this->assertStringContainsString('Sayfa:</strong> 2 / 2', $html);

        // Gerçek PDF çıktısı tam 2 sayfa olmalı (3. sayfaya taşmamalı)
        $pdfBytes = YillikEgitimBelgeUretici::pdfIcerik($plan, true);
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page\b/', $pdfBytes));

        // Word (.docx) çıktısında da 2 sayfa boyunca firma bilgileri ve imza bloğu tekrarlanır
        $wordResp = YillikEgitimBelgeUretici::word($plan, true);
        ob_start();
        $wordResp->sendContent();
        $docxBytes = (string) ob_get_clean();
        $tmpDocx = tempnam(sys_get_temp_dir(), 'yept');
        file_put_contents($tmpDocx, $docxBytes);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpDocx) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($tmpDocx);

        $this->assertSame(2, substr_count($xml, '24120010112345670160883000'));
        $this->assertSame(2, substr_count($xml, 'İŞVEREN / İŞVEREN VEKİLİ'));
        $this->assertStringContainsString('Sayfa 1/2', $xml);
        $this->assertStringContainsString('Sayfa 2/2', $xml);

        // Kısa (10 satırlık) plan tek sayfada kalır ve tek imza + tek firma künyesi içerir
        $plan->update(['egitimler' => array_slice($plan->egitimler, 0, 10)]);
        $tekVeri = YillikEgitimBelgeUretici::veri($plan->fresh(), true);
        $this->assertCount(1, $tekVeri['sayfalar']);
        $tekHtml = view('pdf.yillik-egitim-plani', $tekVeri)->render();
        $this->assertSame(1, substr_count($tekHtml, '<table class="kunye">'));
        $this->assertSame(1, substr_count($tekHtml, '<table class="imza">'));
        $tekPdf = YillikEgitimBelgeUretici::pdfIcerik($plan->fresh(), true);
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b/', $tekPdf));
    }

    public function test_ycp_yep_ve_ydr_otomatik_gelenler_uzerinde_elle_degisiklik_yapilabilir_ve_korunur(): void
    {
        [$user, $firma] = $this->hazirla();
        $firma->update(['calisan_sayisi' => 25, 'sozlesme_baslangic' => null]);
        $this->actingAs($user);

        // 1) YÇP: Sistem kaydından otomatik G gelen hücre elle değiştirilebilir ve sayfa yenilenince geri ezilmez
        RiskDegerlendirmesi::create([
            'firma_id' => $firma->id,
            'yontem' => 'fine_kinney',
            'rapor_tarihi' => '2026-02-15',
        ]);

        $ycp = Livewire::test(YillikCalismaPlani::class)
            ->set('firmaId', $firma->id)
            ->set('yil', 2026);

        $plan = YillikPlan::where('firma_id', $firma->id)->where('yil', 2026)->firstOrFail();
        $rdIdx = collect($plan->faaliyetler)->search(fn ($f) => str_contains((string) ($f['faaliyet'] ?? ''), 'Risk değerlendirmesinin'));
        $this->assertNotFalse($rdIdx);
        $this->assertSame('tamamlandi', $plan->faaliyetler[$rdIdx]['aylar'][1]);

        // Kullanıcı otomatik G'yi kaldırır → planlandi olur; tekrar YillikPlanGerceklesme::isle çalışsa da korunur
        $ycp->call('ayHucresiDegistir', 'faaliyetler', $rdIdx, 1, 'G');
        $plan->refresh();
        $this->assertSame('planlandi', $plan->faaliyetler[$rdIdx]['aylar'][1]);
        $this->assertTrue($plan->faaliyetler[$rdIdx]['elle_aylar'][1]);

        YillikPlanGerceklesme::isle($plan);
        $this->assertSame('planlandi', $plan->fresh()->faaliyetler[$rdIdx]['aylar'][1]);

        // 50 çalışan altı İSG Kurulu satırına kullanıcı elle P işaretlerse firmaYilIcin() bunu silmez
        $kurulIdx = collect($plan->faaliyetler)->search(fn ($f) => ($f['ana_konu'] ?? '') === 'İSG KURULU');
        $this->assertNotFalse($kurulIdx);
        $ycp->call('ayHucresiDegistir', 'faaliyetler', $kurulIdx, 2, 'P');
        $this->assertSame('planlandi', YillikPlan::firmaYilIcin($firma->fresh(), 2026)->faaliyetler[$kurulIdx]['aylar'][2]);

        // 2) YEP: LMS'ten otomatik G gelen ay hücresi elle değiştirilebilir + elle düzenlenen satır ekleme/silmede ezilmez
        $calisan = Calisan::factory()->for($firma)->create();
        $paket = EgitimPaketi::create([
            'user_id' => $user->id,
            'ad' => 'Temel İSG LMS',
            'egitim_turu' => 'ilk_defa',
            'gecme_puani' => 60,
            'aktif' => true,
        ]);
        EgitimAtamasi::create([
            'calisan_id' => $calisan->id,
            'egitim_paketi_id' => $paket->id,
            'atayan_user_id' => $user->id,
            'egitim_turu' => 'ilk_defa',
            'durum' => 'tamamlandi',
            'atandi_at' => '2026-03-01 10:00:00',
            'tamamlandi_at' => '2026-03-10 10:00:00',
        ]);

        $yep = Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->set('yil', 2026);

        $plan->refresh();
        $genelIdx = collect($plan->egitimler)->search(fn ($e) => ($e['kategori'] ?? '') === 'genel');
        $this->assertNotFalse($genelIdx);
        $this->assertSame('tamamlandi', $plan->egitimler[$genelIdx]['aylar'][2]);

        // Kullanıcı Mart'taki otomatik G'yi değiştirir → bos olur; kayitlariPlanaIsle tekrar çalışsa da geri ezilmez
        $yep->call('ayDurumDegistir', 'egitimler', $genelIdx, 2);
        $this->assertSame('bos', $plan->fresh()->egitimler[$genelIdx]['aylar'][2]);
        EgitimKonulari::kayitlariPlanaIsle($plan->fresh());
        $this->assertSame('bos', $plan->fresh()->egitimler[$genelIdx]['aylar'][2]);

        // Kullanıcı otomatik gelen eğitim satırının yöntem ve süresini düzenler; başka eğitim eklenince korunur
        $yep->call('egitimDuzenleAc', $genelIdx)
            ->set('duzenleEgitimYontem', 'yuz_yuze')
            ->set('duzenleEgitimSure', '1.5')
            ->call('egitimDuzenleKaydet')
            ->set('yeniEgitimKategori', 'genel')
            ->set('yeniEgitimKonu', 'Ek Genel Konu')
            ->call('egitimEkle');

        $plan->refresh();
        $this->assertSame('yuz_yuze', $plan->egitimler[$genelIdx]['yontem']);
        $this->assertSame(1.5, (float) $plan->egitimler[$genelIdx]['sure_saat']);

        // sure_saat anahtarı olmayan 5. bölüm satırında (ör. Koruma ekibi) düzenleme hatasız açılır ve kaydedilir
        $suresizIdx = collect($plan->egitimler)->search(fn ($e) => ! array_key_exists('sure_saat', $e));
        $this->assertNotFalse($suresizIdx);
        $yep->call('egitimDuzenleAc', $suresizIdx)
            ->assertSet('duzenleEgitimSure', '')
            ->set('duzenleEgitimSure', '2')
            ->call('egitimDuzenleKaydet');
        $this->assertSame(2.0, (float) $plan->fresh()->egitimler[$suresizIdx]['sure_saat']);

        // 3) YDR: Sistemden otomatik gelen satırın başlığı ('calisma') dahil tüm alanları düzenlenebilir ve 'elle' olur
        $ydr = Livewire::test(YillikDegerlendirmeRaporu::class)
            ->set('firmaId', $firma->id)
            ->set('yil', 2026);

        $plan->refresh();
        $riskYdIdx = collect($plan->degerlendirmeler)->search(fn ($d) => ($d['anahtar'] ?? '') === 'risk');
        $this->assertNotFalse($riskYdIdx);
        $this->assertTrue($plan->degerlendirmeler[$riskYdIdx]['otomatik']);

        $ydr->call('degerlendirmeGuncelle', $riskYdIdx, 'calisma', 'Özel Risk Değerlendirmesi Başlığı')
            ->call('degerlendirmeGuncelle', $riskYdIdx, 'sonuc', 'Elle güncellenmiş değerlendirme sonucu');

        $plan->refresh();
        $this->assertSame('Özel Risk Değerlendirmesi Başlığı', $plan->degerlendirmeler[$riskYdIdx]['calisma']);
        $this->assertSame('Elle güncellenmiş değerlendirme sonucu', $plan->degerlendirmeler[$riskYdIdx]['sonuc']);
        $this->assertTrue($plan->degerlendirmeler[$riskYdIdx]['elle']);
        $this->assertFalse($plan->degerlendirmeler[$riskYdIdx]['otomatik']);

        // Sistemden yenileme elle düzenlemeyi ezmez
        $ydr->call('degerlendirmeSistemdenHizliYenile');
        $plan->refresh();
        $this->assertSame('Özel Risk Değerlendirmesi Başlığı', $plan->degerlendirmeler[$riskYdIdx]['calisma']);
        $this->assertSame('Elle güncellenmiş değerlendirme sonucu', $plan->degerlendirmeler[$riskYdIdx]['sonuc']);

        // İstenirse sistem kaydına geri döndürülebilir
        $ydr->call('degerlendirmeOtomatigeDondur', $riskYdIdx);
        $plan->refresh();
        $this->assertTrue($plan->degerlendirmeler[$riskYdIdx]['otomatik']);
        $this->assertFalse($plan->degerlendirmeler[$riskYdIdx]['elle']);
    }
}
