<?php

namespace Tests\Feature;

use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\EgitimKatilim;
use App\Filament\Pages\KontrolMerkezi;
use App\Filament\Pages\RiskSihirbazi;
use App\Filament\Pages\YillikPlan\YillikCalismaPlani;
use App\Models\Firma;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TasarimIyilestirme16KodTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Kurumsal Test A.Ş.',
            'tehlike_sinifi' => 'tehlikeli',
            'il' => 'BURSA',
        ]);
        $this->actingAs($this->uzman);
    }

    public function test_t1_t2_b1_h1_koyu_mod_sidebar_ve_asistan_duzeltmeleri_mevcut(): void
    {
        $darkCss = (string) file_get_contents(base_path('resources/css/filament/admin/karanlik-mod.css'));
        $tasarimCss = (string) file_get_contents(base_path('resources/css/filament/admin/tasarim.css'));
        $sidebar = (string) file_get_contents(base_path('resources/views/filament/components/sidebar-alt.blade.php'));
        $asistan = (string) file_get_contents(base_path('resources/views/filament/components/yuzen-isg-asistan.blade.php'));

        // [T1] Koyu modda logo, aktif sidebar, topbar arama, profil kartı ve gri butonlar
        $this->assertStringContainsString('.mehse-marka-acik', $darkCss);
        $this->assertStringContainsString('.fi-sidebar-item-active .fi-sidebar-item-btn', $darkCss);
        $this->assertStringContainsString('.fi-global-search-field .fi-input-wrp', $darkCss);
        $this->assertStringContainsString('.mehse-sidebar-alt-kart', $darkCss);
        $this->assertStringContainsString('.fi-btn.fi-color-gray', $darkCss);

        // [H1] FAB alt boşluk koruması
        $this->assertStringContainsString('padding-bottom: 4.25rem', $darkCss);

        // [B1] Sidebar alt kırpılma koruması (2 sütunlu 1fr CSS grid)
        $this->assertStringContainsString('grid-template-columns:minmax(0,1fr) minmax(0,1fr)', $sidebar);
        $this->assertStringContainsString('mehse-konum-btn', $sidebar);

        // [T2] Asistan kurumsal hap stili ve satır sarma
        $this->assertStringContainsString('mehse-asistan-panel', $asistan);
        $this->assertStringContainsString('white-space:normal', $asistan);
        $this->assertStringNotContainsString('#86efac', $asistan);

        // [H4] Masaüstü kompakt sekme yüksekliği
        $this->assertStringContainsString('min-height: 36px', $tasarimCss);
    }

    public function test_h2_b2_b3_h3_ana_sayfa_kontrol_merkezi_ve_firmalar_duzeltmeleri(): void
    {
        $sanal = (string) file_get_contents(base_path('app/Filament/Support/SanalMufettisAksiyonu.php'));
        $firmas = (string) file_get_contents(base_path('app/Filament/Resources/Firmas/Tables/FirmasTable.php'));
        $gorev = (string) file_get_contents(base_path('resources/views/filament/widgets/gorev-durumu-widget.blade.php'));

        // [B2] Çift terazi emojisi kaldırıldı ve Kontrol Merkezi tek satır aksiyon grubu
        $this->assertStringNotContainsString('⚖ Sanal Müfettiş', $sanal);
        Livewire::test(KontrolMerkezi::class)->assertSee('Denetim & Karne');

        // [B3] & [H3] Firmalar aksiyon başlığı, İl başlık harfi ve temiz aktif filtre şeridi
        $this->assertStringContainsString("recordActionsColumnLabel('İşlemler')", $firmas);
        $this->assertStringContainsString('MB_CASE_TITLE', $firmas);
        $this->assertStringContainsString('indicateUsing(', $firmas);

        // [H2] Ana sayfa termin netliği ve birleşik tamamlanma rozeti
        $this->assertStringContainsString('firmada terminler güncel', $gorev);
        $this->assertStringContainsString('Genel Tamamlanma:', $gorev);
    }

    public function test_t3_h4_h5_h6_h7_b4_b5_b6_form_ve_matris_ekranlari_duzeltmeleri(): void
    {
        $kaydet = (string) file_get_contents(base_path('app/Filament/Concerns/KaydetSecenegi.php'));
        $dof = (string) file_get_contents(base_path('resources/views/filament/pages/dof-olustur.blade.php'));
        $eksik = (string) file_get_contents(base_path('resources/views/filament/pages/partials/eksik-firmalar.blade.php'));
        $ycp = (string) file_get_contents(base_path('resources/views/filament/pages/yillik-planlar.blade.php'));

        // [T3][B5] Kaydet artık neon yeşil değil, kurumsal mavi / firma seçilmeden sakin çerçeveli
        $this->assertStringNotContainsString("->color('success')", $kaydet);
        $this->assertStringContainsString("'primary'", $kaydet);

        // [H5] DÖF takip açık madde=0 iken kapalı başlar ve parti emojisi yok
        $this->assertStringContainsString(':collapsed="$ozet[\'acik_madde\'] === 0"', $dof);
        $this->assertStringNotContainsString('🎉', $dof);

        // [H6] Eksik firmalar listesi varsayılan kapalı ve ızgara düzeninde
        $this->assertStringNotContainsString('<details open>', $eksik);
        $this->assertStringContainsString('grid-template-columns:repeat(auto-fill,minmax(230px,1fr))', $eksik);

        // [B6][H7] YÇP iç dikey scroll kaldırıldı ve trafik lambası alt butonlar sadeleştirildi
        $this->assertStringNotContainsString('max-height: 70vh', $ycp);
        $this->assertStringNotContainsString('color="danger" icon="heroicon-o-document-arrow-down"', $ycp);
        $this->assertStringContainsString('@elseif (! $firmaId)', $ycp);

        // Tüm 4 sayfa hatasız render edilir
        Livewire::test(RiskSihirbazi::class)->assertDontSee('Sağlık &amp; Güvenlik Planı (SGP) Üret');
        Livewire::test(DofOlustur::class)->assertSee('DÖF Takip (Tüm Firmalar)');
        Livewire::test(EgitimKatilim::class)->assertSee('Eğitim Katılım');
        Livewire::test(YillikCalismaPlani::class)->assertSee('Firma & Yıl', false);
    }
}
