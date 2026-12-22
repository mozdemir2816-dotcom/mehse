<?php

namespace Tests\Feature;

use App\Filament\Pages\RiskSihirbazi;
use App\Models\Firma;
use App\Models\IsgProfesyoneli;
use App\Models\User;
use App\Support\KomutaFirma;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrintVePdfStandartTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();

        $this->uzman = User::factory()->create(['name' => 'Mehmet Özdemir']);
        $igu = IsgProfesyoneli::create([
            'user_id' => $this->uzman->id,
            'tip' => 'igu',
            'ad_soyad' => 'Mehmet Özdemir',
            'unvan' => 'A Sınıfı İş Güvenliği Uzmanı',
            'sertifika_no' => '405044',
        ]);
        $hekim = IsgProfesyoneli::create([
            'user_id' => $this->uzman->id,
            'tip' => 'isyeri_hekimi',
            'ad_soyad' => 'Dr. Ayşe Demir',
            'sertifika_no' => 'IH-2026-88',
        ]);
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Marmara Metal Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '25.11.01',
            'isveren_ad' => 'Hasan Yılmaz',
            'igu_id' => $igu->id,
            'isyeri_hekimi_id' => $hekim->id,
        ]);
        $this->actingAs($this->uzman);
        KomutaFirma::sec($this->firma->id);
    }

    public function test_print_css_a4_sayfa_renk_koruma_tablo_foto_ve_imza_kurallari_mevcut(): void
    {
        $printCss = (string) file_get_contents(resource_path('css/filament/admin/print.css'));
        $themeCss = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString("@import './print.css';", $themeCss);

        // 1. @page portrait & landscape
        $this->assertStringContainsString('size: A4 portrait;', $printCss);
        $this->assertStringContainsString('margin: 12mm 10mm;', $printCss);
        $this->assertStringContainsString('@page landscape-page', $printCss);
        $this->assertStringContainsString('size: A4 landscape;', $printCss);
        $this->assertStringContainsString('.print-landscape', $printCss);

        // 2. Renk koruma + görünürlük kontrolleri
        $this->assertStringContainsString('print-color-adjust: exact !important;', $printCss);
        $this->assertStringContainsString('.no-print', $printCss);
        $this->assertStringContainsString('.print-only', $printCss);

        // 3. Tablo, fotoğraf ve imza bloğu korumaları
        $this->assertStringContainsString('display: table-header-group !important;', $printCss);
        $this->assertStringContainsString('break-inside: avoid !important;', $printCss);
        $this->assertStringContainsString('max-height: 75mm !important;', $printCss);
        $this->assertStringContainsString('.signature-block', $printCss);
        $this->assertStringContainsString('width: 33.33% !important;', $printCss);
    }

    // pdf.layouts.kurumsal 4afa6a4f'de (Faz 1) bilerek kaldırıldı; antet ve imza bloğu
    // aşağıdaki panel baskısı testinde doğrulanır.

    public function test_panel_sayfalari_baski_icin_antet_imza_ve_yatay_yonlendirme_icerir(): void
    {
        $this->get('/admin/dof')
            ->assertOk()
            ->assertSee('print-only', false)
            ->assertSee('kurumsal-antet', false)
            ->assertSee('signature-block', false);

        $this->get(RiskSihirbazi::getUrl())
            ->assertOk()
            ->assertSee('print-landscape', false)
            ->assertSee('kurumsal-antet', false)
            ->assertSee('signature-block', false);
    }
}
