<?php

namespace Tests\Feature;

use App\Filament\Pages\EgitimYenilemeTakibi;
use App\Filament\Pages\ErisimDefteri;
use App\Filament\Pages\FirmaIsgDosyasi;
use App\Filament\Pages\IsKazasiRaporu;
use App\Filament\Pages\JsaDegerlendirmesi;
use App\Filament\Pages\KimyasalRiskDegerlendirmesi;
use App\Filament\Pages\KimyasalSicili;
use App\Filament\Pages\MatbuEvrakPaketi;
use App\Filament\Pages\PkdSicili;
use App\Filament\Pages\RiskSihirbazi;
use App\Filament\Pages\SahaDenetimi;
use App\Filament\Pages\SertifikaOlustur;
use App\Filament\Pages\TalimatOlustur;
use App\Filament\Pages\TaseronYonetimi;
use App\Filament\Pages\TehlikeRiskAnalitigi;
use App\Filament\Pages\TespitOneriDefteri;
use App\Filament\Pages\ZiyaretciYonetimi;
use App\Models\Firma;
use App\Models\RiskDegerlendirmesi;
use App\Models\User;
use App\Support\KomutaFirma;
use App\Support\PortfoyKarne;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class Paket2MimariVeUxTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firmaA;

    private Firma $firmaB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->firmaA = Firma::factory()->for($this->uzman)->create(['unvan' => 'Alfa Üretim A.Ş.', 'tehlike_sinifi' => 'tehlikeli']);
        $this->firmaB = Firma::factory()->for($this->uzman)->create(['unvan' => 'Beta Lojistik Ltd.', 'tehlike_sinifi' => 'az_tehlikeli']);
        $this->actingAs($this->uzman);
    }

    public function test_m1_ux1_komuta_firma_tum_sayfalarda_korunur_ve_guncellenir(): void
    {
        KomutaFirma::sec($this->firmaA->id);

        foreach ([
            RiskSihirbazi::class,
            EgitimYenilemeTakibi::class,
            TaseronYonetimi::class,
            KimyasalSicili::class,
            KimyasalRiskDegerlendirmesi::class,
            PkdSicili::class,
            JsaDegerlendirmesi::class,
            MatbuEvrakPaketi::class,
            ZiyaretciYonetimi::class,
            TehlikeRiskAnalitigi::class,
            FirmaIsgDosyasi::class,
            ErisimDefteri::class,
        ] as $sayfaSinifi) {
            Livewire::test($sayfaSinifi)
                ->assertSet('firmaId', $this->firmaA->id);
        }

        // Bir sayfada firma değiştirilince oturumdaki aktif firma da güncellenir
        Livewire::test(TaseronYonetimi::class)
            ->set('firmaId', $this->firmaB->id);

        $this->assertSame($this->firmaB->id, KomutaFirma::oturumdaki());

        // Sonraki açılan farklı modül yeni seçilen firmayı açar
        Livewire::test(RiskSihirbazi::class)
            ->assertSet('firmaId', $this->firmaB->id);
    }

    public function test_m2_portfoy_karne_toplu_sorgu_n_plus_1_olusturmaz(): void
    {
        // Toplam 12 aktif firma oluştur (her ikinci firmada güncel Risk Değerlendirmesi var)
        for ($i = 1; $i <= 10; $i++) {
            $f = Firma::factory()->for($this->uzman)->create([
                'unvan' => "Portföy Firma {$i}",
                'tehlike_sinifi' => 'tehlikeli',
                'aktif' => true,
            ]);
            if ($i % 2 === 0) {
                RiskDegerlendirmesi::create([
                    'firma_id' => $f->id,
                    'yontem' => '5x5',
                    'rapor_tarihi' => now()->subMonth()->toDateString(),
                    'gecerlilik_tarihi' => now()->addYears(3)->toDateString(),
                ]);
            }
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $ozet = PortfoyKarne::ozet($this->uzman->id);
        $ozetSorguSayisi = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(12, $ozet['firma']);
        $this->assertSame(5, $ozet['risk_olan']);
        // 12 firma için eskiden ~600+ sorgu atılıyordu; toplu sorgu ile sabit <=35 sorgu
        $this->assertLessThanOrEqual(35, $ozetSorguSayisi, "PortfoyKarne::ozet fazla sorgu attı: {$ozetSorguSayisi}");

        DB::flushQueryLog();
        DB::enableQueryLog();
        $matris = PortfoyKarne::firmaKriterMatrisi($this->uzman->id);
        $matrisSorguSayisi = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertCount(12, $matris);
        $this->assertLessThanOrEqual(30, $matrisSorguSayisi, "PortfoyKarne::firmaKriterMatrisi fazla sorgu attı: {$matrisSorguSayisi}");
    }

    public function test_ux3_kaydedilmemis_degisiklik_uyarisi_kayitli_ve_tanimli(): void
    {
        $blade = file_get_contents(resource_path('views/filament/components/kaydedilmemis-uyari.blade.php'));
        $this->assertStringContainsString('beforeunload', $blade);
        $this->assertStringContainsString('mehse-dirty-pill', $blade);
        $this->assertStringContainsString('mehseFormTemizle', $blade);

        $provider = file_get_contents(app_path('Providers/Filament/AdminPanelProvider.php'));
        $this->assertStringContainsString('filament.components.kaydedilmemis-uyari', $provider);
    }

    public function test_ux4_kalabalik_ust_aksiyonlar_action_group_ile_sadelestirildi(): void
    {
        foreach ([
            IsKazasiRaporu::class => app_path('Filament/Pages/IsKazasiRaporu.php'),
            SahaDenetimi::class => app_path('Filament/Pages/SahaDenetimi.php'),
            TespitOneriDefteri::class => app_path('Filament/Pages/TespitOneriDefteri.php'),
            TalimatOlustur::class => app_path('Filament/Pages/TalimatOlustur.php'),
            KimyasalSicili::class => app_path('Filament/Pages/KimyasalSicili.php'),
            SertifikaOlustur::class => app_path('Filament/Pages/SertifikaOlustur.php'),
        ] as $sinif => $dosya) {
            $kod = file_get_contents($dosya);
            $this->assertStringContainsString('ActionGroup::make(', $kod, "{$sinif} içinde ActionGroup kullanılmalı");
        }

        // Gruplanmış sayfalar hatasız açılır
        Livewire::test(IsKazasiRaporu::class)->set('firmaId', $this->firmaA->id)->assertOk();
        Livewire::test(SahaDenetimi::class)->set('firmaId', $this->firmaA->id)->assertOk();
        Livewire::test(TespitOneriDefteri::class)->set('firmaId', $this->firmaA->id)->assertOk();
        Livewire::test(TalimatOlustur::class)->set('firmaId', $this->firmaA->id)->assertOk();
        Livewire::test(KimyasalSicili::class)->set('firmaId', $this->firmaA->id)->assertOk();
        Livewire::test(SertifikaOlustur::class)->set('firmaId', $this->firmaA->id)->assertOk();
    }
}
