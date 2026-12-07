<?php

namespace Tests\Feature;

use App\Filament\Pages\AcilDurumPlani;
use App\Filament\Pages\RiskSihirbazi;
use App\Models\Firma;
use App\Models\User;
use App\Support\KomutaFirma;
use App\Support\SayfaAileleri;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Paket4PerformansVePdfTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Delta Metal Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '25.11.01',
        ]);
        $this->actingAs($this->uzman);
    }

    public function test_m7_metin_ve_sayi_inputlarinda_debounce_uygulanmistir(): void
    {
        $dosyalarVeAlanlar = [
            'resources/views/filament/pages/araclar.blade.php' => ['wire:model.live.debounce.400ms'],
            'resources/views/filament/pages/ceza-teblig.blade.php' => ['wire:model.live.debounce.400ms="cezaTutari"'],
            'resources/views/filament/pages/egitim-katilim.blade.php' => ['wire:model.live.debounce.400ms="dersSaati"'],
            'resources/views/filament/pages/firma-ekipmanlari.blade.php' => ['wire:model.live.debounce.400ms="muayenePeriyoduAy"'],
            'resources/views/filament/pages/isbasi-egitim.blade.php' => ['wire:model.live.debounce.400ms="calisanGorev"'],
            'resources/views/filament/pages/saglik-guvenlik-plani.blade.php' => [
                'wire:model.live.debounce.400ms="tahminiSureGun"',
                'wire:model.live.debounce.400ms="azamiCalisan"',
                'wire:model.live.debounce.400ms="toplamYevmiye"',
            ],
            'resources/views/filament/pages/sertifika-olustur.blade.php' => ['wire:model.live.debounce.400ms="gunSayisi"'],
            'resources/views/filament/pages/ziyaret-programi.blade.php' => ['wire:model.live.debounce.400ms="yil"'],
            'resources/views/filament/pages/partials/egitim-konulari.blade.php' => ['wire:model.live.debounce.400ms="'],
        ];

        foreach ($dosyalarVeAlanlar as $yol => $beklenenler) {
            $icerik = file_get_contents(base_path($yol));
            $this->assertNotFalse($icerik, "Dosya okunamadı: {$yol}");

            foreach ($beklenenler as $ifade) {
                $this->assertStringContainsString($ifade, $icerik, "{$yol} içinde {$ifade} eksik.");
            }
        }

        // Bu spesifik metin/sayı alanlarında artık debounce'suz wire:model.live= kalmamış olmalı
        $yasakliEslesmeler = [
            'resources/views/filament/pages/ceza-teblig.blade.php' => 'wire:model.live="cezaTutari"',
            'resources/views/filament/pages/egitim-katilim.blade.php' => 'wire:model.live="dersSaati"',
            'resources/views/filament/pages/firma-ekipmanlari.blade.php' => 'wire:model.live="muayenePeriyoduAy"',
            'resources/views/filament/pages/isbasi-egitim.blade.php' => 'wire:model.live="calisanGorev"',
            'resources/views/filament/pages/sertifika-olustur.blade.php' => 'wire:model.live="gunSayisi"',
            'resources/views/filament/pages/ziyaret-programi.blade.php' => 'wire:model.live="yil"',
        ];

        foreach ($yasakliEslesmeler as $yol => $yasakli) {
            $icerik = file_get_contents(base_path($yol));
            $this->assertStringNotContainsString($yasakli, (string) $icerik, "{$yol} içinde debounce'suz {$yasakli} hâlâ duruyor.");
        }
    }

    public function test_ux1_sayfa_aileleri_oturumdaki_aktif_firmayi_sekme_baglantilarina_aktarir(): void
    {
        KomutaFirma::sec($this->firma->id);

        // Düz sekmeli aile (acil)
        $sekmeler = SayfaAileleri::sekmeler([AcilDurumPlani::class]);
        $this->assertNotEmpty($sekmeler);
        foreach ($sekmeler as $sekme) {
            $this->assertStringContainsString('firma='.$this->firma->id, $sekme['url']);
        }

        // Gruplu sekmeli aile (risk)
        $gruplar = SayfaAileleri::sekmeGruplari([RiskSihirbazi::class]);
        $this->assertNotNull($gruplar);
        $this->assertNotEmpty($gruplar['ust']);
        foreach ($gruplar['ust'] as $ust) {
            $this->assertStringContainsString('firma='.$this->firma->id, $ust['url']);
        }
    }

    public function test_m6_ux8_topbar_bilesenleri_onbellekli_ve_kompakt_calisir(): void
    {
        $zil = file_get_contents(base_path('resources/views/filament/components/bildirim-zili.blade.php'));
        $secici = file_get_contents(base_path('resources/views/filament/components/hizli-firma-secici.blade.php'));
        $rehber = file_get_contents(base_path('resources/views/filament/components/nasil-kullanilir.blade.php'));

        // Bildirim zili 30 sn önbellek
        $this->assertStringContainsString('mehse_zil_sayi:', (string) $zil);
        $this->assertStringContainsString('Cache::remember', (string) $zil);

        // Hızlı firma seçici 60 sn önbellek + Bu Sayfada Aç aksiyonu
        $this->assertStringContainsString('mehse_hizli_firmalar:', (string) $secici);
        $this->assertStringContainsString('Bu Sayfada Aç', (string) $secici);
        $this->assertStringContainsString('buSayfaUrl(', (string) $secici);

        // Nasıl Kullanılır butonu mobilde kompakt, metni korunmuş
        $this->assertStringContainsString('Nasıl Kullanılır?', (string) $rehber);
        $this->assertStringContainsString('hidden sm:inline', (string) $rehber);
    }

    public function test_isg10_belge_no_ve_resmi_altbilgi_standart_dogrulama_bilgileri_uretir(): void
    {
        $belgeNoHtml = view('pdf.partials.belge-no', [
            'belgeNo' => 'MEHSE-TOD-2026-0001',
            'revizyon' => '02',
            'firma' => $this->firma,
        ])->render();

        $this->assertStringContainsString('MEHSE-TOD-2026-0001', $belgeNoHtml);
        $this->assertStringContainsString('Revizyon:', $belgeNoHtml);
        $this->assertStringContainsString('02', $belgeNoHtml);
        $this->assertStringContainsString('25.11.01', $belgeNoHtml);
        $this->assertStringContainsString('Çok Tehlikeli', $belgeNoHtml);
        $this->assertStringContainsString('Doğrulama (SHA-256):', $belgeNoHtml);

        $altbilgiHtml = view('pdf.partials.resmi-altbilgi', [
            'belgeNo' => 'MEHSE-DOF-2026-0007',
            'revizyon' => '01',
            'firma' => $this->firma,
            'dayanak' => '6331 Sayılı İSG Kanunu m.4 & m.10 · ISO 45001 m.10.2',
        ])->render();

        $this->assertStringContainsString('Yasal Dayanak:', $altbilgiHtml);
        $this->assertStringContainsString('ISO 45001 m.10.2', $altbilgiHtml);
        $this->assertStringContainsString('MEHSE-DOF-2026-0007 (Rev. 01)', $altbilgiHtml);
        $this->assertStringContainsString('SHA-256:', $altbilgiHtml);
        $this->assertStringContainsString('Sayfa {PAGE_NUM} / {PAGE_COUNT}', $altbilgiHtml);

        // Çekirdek resmî PDF şablonlarının resmi-altbilgi partial'ını dahil ettiği doğrulanır
        foreach ([
            'resources/views/pdf/tespit-oneri-defteri.blade.php',
            'resources/views/pdf/saha-denetimi.blade.php',
            'resources/views/pdf/dof-raporu.blade.php',
            'resources/views/pdf/periyodik-kontrol.blade.php',
            'resources/views/pdf/taseron-koordinasyon.blade.php',
            'resources/views/pdf/muayene-formu.blade.php',
        ] as $pdfYol) {
            $icerik = file_get_contents(base_path($pdfYol));
            $this->assertStringContainsString("pdf.partials.resmi-altbilgi", (string) $icerik, "{$pdfYol} içinde resmi-altbilgi eksik.");
        }
    }
}
