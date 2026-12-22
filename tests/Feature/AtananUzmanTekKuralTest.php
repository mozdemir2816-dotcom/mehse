<?php

namespace Tests\Feature;

use App\Filament\Pages;
use App\Models\Firma;
use App\Models\User;
use App\Support\SayfaKatalogu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 22.12.2026 kullanıcı kararı: firma erişimi tüm sayfalarda tek kural — Firma::calismaPortfoyu()
 * (firmayı oluşturan + kullanici_firmalar ile atanan). Uzman değişse de yeni atanan uzman firmanın
 * tüm evrakını görür; atanmamış uzman görmez.
 */
class AtananUzmanTekKuralTest extends TestCase
{
    use RefreshDatabase;

    /** Firma seçicisinde portföyü listeleyen ve tek kurala geçirilen sayfalar. */
    private const SAYFALAR = [
        Pages\EgitimKatilim::class,
        Pages\KazaIstatistikleri::class,
        Pages\KimyasalRiskDegerlendirmesi::class,
        Pages\KkdSecimMatrisi::class,
        Pages\KontrolKarti::class,
        Pages\SahaDenetimi::class,
        Pages\SertifikaOlustur::class,
        Pages\TalimatOlustur::class,
        Pages\JsaDegerlendirmesi::class,
        Pages\YanginGuvenligi::class,
    ];

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $eskiUzman = User::factory()->kisitli()->create();
        $this->firma = Firma::factory()->for($eskiUzman)->create(['unvan' => 'Devralınan Tekstil A.Ş.']);
    }

    private function uzman(bool $atanmis): User
    {
        $uzman = User::factory()->kisitli()->create();
        foreach (self::SAYFALAR as $sinif) {
            $uzman->sayfaYetkileri()->create(['sayfa_anahtari' => SayfaKatalogu::anahtar(class_basename($sinif))]);
        }
        if ($atanmis) {
            DB::table('kullanici_firmalar')->insert(['user_id' => $uzman->id, 'firma_id' => $this->firma->id]);
        }

        return $uzman;
    }

    public function test_yeni_atanan_uzman_firmayi_tum_sayfalarda_gorur(): void
    {
        $this->actingAs($this->uzman(true));

        foreach (self::SAYFALAR as $sinif) {
            $sayfa = Livewire::test($sinif)->set('firmaId', $this->firma->id)->instance();
            $this->assertArrayHasKey($this->firma->id, $sayfa->firmalar(), "$sinif firma listesinde atanan firma yok");
            $this->assertSame($this->firma->id, $sayfa->firma()?->id, "$sinif atanan firmayı açamıyor");
        }
    }

    public function test_atanmamis_uzman_firmayi_goremez(): void
    {
        $this->actingAs($this->uzman(false));

        foreach (self::SAYFALAR as $sinif) {
            $sayfa = Livewire::test($sinif)->instance();
            $sayfa->firmaId = $this->firma->id;
            $this->assertArrayNotHasKey($this->firma->id, $sayfa->firmalar(), "$sinif atanmamış firmayı listeliyor");
            $this->assertNull($sayfa->firma(), "$sinif atanmamış firmayı açıyor");
        }
    }

    public function test_calisma_portfoyu_sahip_ve_atanani_kapsar(): void
    {
        $atanan = $this->uzman(true);
        $baska = $this->uzman(false);

        $this->assertTrue(Firma::query()->withoutGlobalScopes()->calismaPortfoyu($atanan)->whereKey($this->firma->id)->exists());
        $this->assertTrue(Firma::query()->withoutGlobalScopes()->calismaPortfoyu($this->firma->user_id)->whereKey($this->firma->id)->exists());
        $this->assertFalse(Firma::query()->withoutGlobalScopes()->calismaPortfoyu($baska)->whereKey($this->firma->id)->exists());
    }
}
