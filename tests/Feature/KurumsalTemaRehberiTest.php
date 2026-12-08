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

        // Marka & ana aksiyon renkleri
        $this->assertStringContainsString('#0F2A44', $panoCss);
        $this->assertStringContainsString('#1D4ED8', $panoCss);
        $this->assertStringContainsString('#1E40AF', $panoCss);
        $this->assertStringContainsString('#EFF6FF', $panoCss);
        $this->assertStringContainsString("Color::Blue", $panelPhp);

        // Nötr yüzey ve metinler
        $this->assertStringContainsString('#F8FAFC', $panoCss);
        $this->assertStringContainsString('#F1F5F9', $panoCss);
        $this->assertStringContainsString('#E2E8F0', $panoCss);
        $this->assertStringContainsString('#0F172A', $panoCss);
        $this->assertStringContainsString('#475569', $panoCss);
        $this->assertStringContainsString('#94A3B8', $panoCss);

        // İSG semantik risk rozetleri (yüksek kontrast)
        foreach (['#991B1B', '#FEE2E2', '#FCA5A5', '#9A3412', '#FFEDD5', '#FDBA74', '#854D0E', '#FEF9C3', '#FDE047', '#166534', '#DCFCE7', '#86EFAC', '#1E40AF', '#DBEAFE', '#93C5FD'] as $hex) {
            $this->assertStringContainsString($hex, $panoCss.$ortakCss);
        }

        // Tipografi: Inter + JetBrains Mono ve H1/H2/H3/Body boyutları
        $this->assertStringContainsString("->font('Inter'", $panelPhp);
        $this->assertStringContainsString("->monoFont('JetBrains Mono'", $panelPhp);
        $this->assertStringContainsString('font-size: 24px !important', $panoCss);
        $this->assertStringContainsString('font-size: 18px !important', $panoCss);
        $this->assertStringContainsString('font-size: 14px', $panoCss);

        // Ferah açık slate sidebar (#F4F7FA) + aktif şerit + 60px topbar + Heroicons 1.75 stroke
        $this->assertStringContainsString('#F4F7FA', $panoCss);
        $this->assertStringContainsString('inset 3px 0 0 #1D4ED8', $panoCss);
        $this->assertStringContainsString('min-height: 60px !important', $panoCss);
        $this->assertStringContainsString('stroke-width: 1.75', $panoCss);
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
