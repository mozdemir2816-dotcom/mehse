<?php

namespace Tests\Feature;

use App\Filament\Pages\YillikPlan\YillikDegerlendirmeRaporu;
use App\Filament\Pages\YillikPlan\YillikEgitimPlani;
use App\Models\Firma;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\YillikDegerlendirmeBelgeUretici;
use App\Support\YillikEgitimBelgeUretici;
use App\Support\YillikEgitimPlanlayici;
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

        // YDR PDF + Word (.docx)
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
}
