<?php

namespace Tests\Feature;

use App\Filament\Pages\IdariParaCezasi;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\User;
use App\Support\IpcAnalizMotoru;
use App\Support\IpcAnalizUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class IdariParaCezasiTest extends TestCase
{
    use RefreshDatabase;

    private User $sahip;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sahip = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $this->actingAs($this->sahip);
        $this->firma = Firma::factory()->for($this->sahip)->create([
            'unvan' => 'Ege Lojistik A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 60,
            'aktif' => true,
        ]);
    }

    public function test_katalogda_8_kategori_ve_34_madde_tanimlidir(): void
    {
        $this->assertCount(8, IpcAnalizMotoru::KATEGORILER);
        $this->assertCount(34, IpcAnalizMotoru::MADDELER);

        foreach (IpcAnalizMotoru::MADDELER as $kod => $m) {
            $this->assertArrayHasKey($m['kategori'], IpcAnalizMotoru::KATEGORILER, "{$kod} geçersiz kategori");
        }
    }

    public function test_kademeli_carpan_kisi_basi_istisna_ve_2027_ydo_projeksiyonu_dogru_hesaplanir(): void
    {
        $this->assertSame(1.0, IpcAnalizMotoru::carpan('az_tehlikeli', 5));
        $this->assertSame(1.5, IpcAnalizMotoru::carpan('tehlikeli', 25));
        $this->assertSame(3.0, IpcAnalizMotoru::carpan('cok_tehlikeli', 60));

        // 2026: igu_gorevlendirmeme (aylık, 3x çarpan) + temel_egitim_yok (kişi başı 5 kişi, çarpan istisnası 1x) + kkd_temin_etmeme (tek sefer, 3x)
        $a2026 = IpcAnalizMotoru::hesapla(
            'cok_tehlikeli',
            60,
            ['kkd_temin_etmeme', 'temel_egitim_yok', 'igu_gorevlendirmeme'],
            ['temel_egitim_yok' => 5],
            2026,
        );

        $iguIlk = 88663 * 3.0;
        $egitimIlk = 7193 * 5; // çarpan istisnası!
        $kkdIlk = 35465 * 3.0;

        $this->assertEqualsWithDelta($iguIlk + $egitimIlk + $kkdIlk, $a2026['ilk_ay_toplam_tl'], 1.0);
        $this->assertEqualsWithDelta($iguIlk, $a2026['aylik_tekrarlayan_tl'], 1.0);
        $this->assertEqualsWithDelta(($iguIlk * 6) + $egitimIlk + $kkdIlk, $a2026['alti_aylik_toplam_tl'], 1.0);
        $this->assertEqualsWithDelta($a2026['ilk_ay_toplam_tl'] * 0.75, $a2026['pesin_ilk_ay_tl'], 1.0);

        // "Önce Neyi Kapatmalı?" en üstte aylık tekrarlayan İGU maddesini göstermeli
        $this->assertSame('igu_gorevlendirmeme', $a2026['once_neyi_kapatmali'][0]['kod']);

        // 2027 (+%27,83 YDO) oranı doğru uygulanmalı
        $a2027 = IpcAnalizMotoru::hesapla(
            'cok_tehlikeli',
            60,
            ['igu_gorevlendirmeme'],
            [],
            2027,
        );
        $this->assertSame(2027, $a2027['tarife_yili']);
        $this->assertEqualsWithDelta($iguIlk * 1.2783, $a2027['ilk_ay_toplam_tl'], 2.0);
    }

    public function test_firmadan_otomatik_doldurma_gercek_eksikleri_tespit_eder(): void
    {
        Calisan::factory()->for($this->firma)->count(2)->create(['aktif' => true]);
        IsEkipmani::create([
            'firma_id' => $this->firma->id,
            'ekipman_adi' => 'Forklift #1',
            'kategori' => 'kaldirma_iletme',
            'son_muayene_tarihi' => now()->subYears(2)->toDateString(),
            'sonraki_vize_tarihi' => now()->subDays(10)->toDateString(),
            'aktif' => true,
        ]);

        $tarama = IpcAnalizMotoru::firmadanOtomatikDoldur($this->firma);

        $this->assertContains('risk_degerlendirmesi_yok', $tarama['secili']);
        $this->assertContains('adep_yok', $tarama['secili']);
        $this->assertContains('tatbikat_yapmama', $tarama['secili']);
        $this->assertContains('ekipman_periyodik_yok', $tarama['secili']);
        $this->assertContains('temel_egitim_yok', $tarama['secili']);
        $this->assertContains('saglik_muayenesi_yok', $tarama['secili']);
        $this->assertSame(2, $tarama['kisi_sayilari']['temel_egitim_yok']);
        $this->assertSame(2, $tarama['kisi_sayilari']['saglik_muayenesi_yok']);
    }

    public function test_filament_sayfasi_ve_pdf_word_excel_ciktilari_calisir(): void
    {
        Calisan::factory()->for($this->firma)->create(['aktif' => true]);

        Livewire::test(IdariParaCezasi::class)
            ->set('firmaId', $this->firma->id)
            ->call('firmadanOtomatikDoldur')
            ->assertSee('Önce Neyi Kapatmalı?')
            ->set('tarifeYili', 2027)
            ->assertSee('+%27,83 YDO');

        $analiz = IpcAnalizMotoru::hesapla('cok_tehlikeli', 60, ['igu_gorevlendirmeme', 'risk_degerlendirmesi_yok'], [], 2027);

        foreach ([
            [IpcAnalizUretici::pdf($this->firma, $analiz), '%PDF'],
            [IpcAnalizUretici::word($this->firma, $analiz), 'PK'],
            [IpcAnalizUretici::excel($this->firma, $analiz), 'PK'],
        ] as [$yanit, $imza]) {
            $this->assertInstanceOf(StreamedResponse::class, $yanit);
            ob_start();
            $yanit->sendContent();
            $icerik = ob_get_clean();
            $this->assertStringStartsWith($imza, $icerik);
        }
    }
}
