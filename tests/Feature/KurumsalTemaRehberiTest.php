<?php

namespace Tests\Feature;

use App\Models\Firma;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KurumsalTemaRehberiTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        Firma::factory()->for($this->uzman)->create(['unvan' => 'Kurumsal Tema Test A.Ş.']);
        $this->actingAs($this->uzman);
    }

    public function test_kurumsal_renk_paleti_tipografi_ve_bilesen_tokenlari_mevcut(): void
    {
        $panoCss = (string) file_get_contents(resource_path('css/filament/admin/tema-pano.css'));
        $ortakCss = (string) file_get_contents(resource_path('css/filament/admin/ortak.css'));
        $panelPhp = (string) file_get_contents(app_path('Providers/Filament/AdminPanelProvider.php'));

        // Tema 1 (Kurumsal Lacivert Sol Menü) + Tema 3 (Mühendislik Arduvaz & İSG Turuncusu) tokenları
        $this->assertStringContainsString('#0F172A', $panoCss);
        $this->assertStringContainsString('#1E293B', $panoCss);
        $this->assertStringContainsString('#334155', $panoCss);
        $this->assertStringContainsString('#EA580C', $panoCss);
        $this->assertStringContainsString('#C2410C', $panoCss);
        $this->assertStringContainsString('#D97706', $panoCss);
        $this->assertStringContainsString('#DC2626', $panoCss);
        $this->assertStringContainsString('#059669', $panoCss);
        $this->assertStringContainsString("Color::hex('#334155')", $panelPhp);
        $this->assertStringContainsString("Color::hex('#EA580C')", $panelPhp);

        // Nötr yüzey ve metinler
        $this->assertStringContainsString('#F8FAFC', $panoCss);
        $this->assertStringContainsString('#F1F5F9', $panoCss);
        $this->assertStringContainsString('#E2E8F0', $panoCss);
        $this->assertStringContainsString('#CBD5E1', $panoCss);
        $this->assertStringContainsString('#64748B', $panoCss);
        $this->assertStringContainsString('#94A3B8', $panoCss);

        // İSG semantik risk rozetleri (yüksek kontrast)
        foreach (['#991B1B', '#FEE2E2', '#FCA5A5', '#9A3412', '#FFEDD5', '#FDBA74', '#854D0E', '#FEF9C3', '#FDE047', '#166534', '#DCFCE7', '#86EFAC', '#1E40AF', '#DBEAFE', '#93C5FD'] as $hex) {
            $this->assertStringContainsString($hex, $panoCss.$ortakCss);
        }

        // Tipografi: Inter + Plus Jakarta Sans + JetBrains Mono ve H1(24px) / H2(16px) / Body(14px) / Etiket(12px)
        $this->assertStringContainsString("->font('Inter'", $panelPhp);
        $this->assertStringContainsString("->monoFont('JetBrains Mono'", $panelPhp);
        $this->assertStringContainsString('Plus Jakarta Sans', $panoCss);
        $this->assertStringContainsString('font-size: 24px !important', $panoCss);
        $this->assertStringContainsString('font-size: 16px !important', $panoCss);
        $this->assertStringContainsString('font-size: 14px', $panoCss);
        $this->assertStringContainsString('font-size: 12px', $panoCss);

        // Koyu lacivert sidebar (#0F172A) + aktif İSG turuncusu şerit + 60px topbar + @media screen baskı izolasyonu
        $this->assertStringContainsString('background: #0F172A !important', $panoCss);
        $this->assertStringContainsString('inset 3px 0 0 #EA580C', $panoCss);
        $this->assertStringContainsString('min-height: 60px !important', $panoCss);
        $this->assertStringContainsString('stroke-width: 1.75', $panoCss);
        $this->assertStringContainsString('@media screen', $panoCss);
    }

    public function test_topbar_breadcrumb_tum_panel_sayfalarinda_render_edilir(): void
    {
        $this->get('/admin')
            ->assertOk()
            ->assertSee('mehse-topbar-breadcrumb', false)
            ->assertSee('Ana Sayfa')
            ->assertSee('Yönetim Özeti');

        $this->get('/admin/firmalar')
            ->assertOk()
            ->assertSee('mehse-topbar-breadcrumb', false)
            ->assertSee('Firmalar');

        $this->get('/admin/dof')
            ->assertOk()
            ->assertSee('mehse-topbar-breadcrumb', false)
            ->assertSee('DÖF');

        $firma = Firma::firstOrFail();
        \App\Models\SahaDenetimi::create([
            'firma_id' => $firma->id,
            'denetim_tarihi' => now()->toDateString(),
            'denetci_adi' => 'Mehmet Özdemir',
            'cevaplar' => [
                ['sonuc' => 'uygun'],
                ['sonuc' => 'uygun_degil'],
            ],
            'uygunluk_yuzdesi' => 50,
        ]);

        foreach (['skor', 'firma360', 'uzman'] as $bolum) {
            $this->get('/admin/firma-denetim-operasyon?firma='.$firma->id.'&bolum='.$bolum)
                ->assertOk();
        }
    }
}
