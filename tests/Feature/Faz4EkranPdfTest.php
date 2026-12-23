<?php

namespace Tests\Feature;

use App\Filament\Pages\UzaktanEgitimSorulari;
use App\Filament\Pages\UzaktanEgitimYilBasi;
use App\Models\EgitimKatilim;
use App\Models\EgitimPaketi;
use App\Models\Firma;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** 23.12.2026 Faz 4 denetimi — adım 4: ekran ve PDF düzeltmeleri. */
class Faz4EkranPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create(['aktif' => true]);
    }

    public function test_katilim_formu_bos_yer_noktali_ve_altbilgili(): void
    {
        $kayit = new EgitimKatilim(['baslik_anahtari' => 'genel', 'egitim_turu' => 'ilk', 'katilimcilar' => [], 'konu_secimleri' => []]);
        $kayit->belge_no = 'EGT-2026-001';
        $kayit->setRelation('firma', $this->firma);

        $html = view('pdf.egitim-katilim', ['kayit' => $kayit, 'firma' => $this->firma, 'icerik' => ['tip' => 'ozel', 'maddeler' => []], 'imzali' => true, 'dil' => 'tr'])->render();

        $this->assertMatchesRegularExpression('/Eğitim Yeri<\/td><td>\s*\.{10,}/u', $html);
        $this->assertStringContainsString('Yasal Dayanak:', $html);
    }

    public function test_diger_formlar_standart_altbilgiyi_kullanir(): void
    {
        foreach (['hekim-kanaat', 'saglik-gozetimi', 'meslek-hastaligi-bildirimi', 'isbasi-egitim-tutanagi'] as $ad) {
            $this->assertStringContainsString("pdf.partials.resmi-altbilgi", file_get_contents(resource_path("views/pdf/{$ad}.blade.php")), $ad);
        }

        $sinav = file_get_contents(resource_path('views/pdf/egitim-sinav-kagidi.blade.php'));
        $this->assertStringNotContainsString('1072px', $sinav);
        $this->assertStringNotContainsString('position: absolute', $sinav);
    }

    public function test_yil_basi_toplu_onay_modal_ile_calisir(): void
    {
        Livewire::test(UzaktanEgitimYilBasi::class)
            ->mountAction('topluOnayVer')
            ->assertActionMounted('topluOnayVer');
    }

    public function test_konusuz_sorular_suzulur_ve_toplu_konu_atanir(): void
    {
        $paket = EgitimPaketi::create(['user_id' => $this->uzman->id, 'ad' => 'Paket']);
        $bos = $paket->sorular()->create(['soru' => 'Boş', 'secenekler' => ['a', 'b'], 'dogru_index' => 0, 'kullanim' => 'ortak']);
        $dolu = $paket->sorular()->create(['soru' => 'Dolu', 'secenekler' => ['a', 'b'], 'dogru_index' => 0, 'kullanim' => 'ortak', 'modul' => 1]);

        Livewire::test(UzaktanEgitimSorulari::class)
            ->set('paketId', $paket->id)
            ->filterTable('konusuz')
            ->assertCanSeeTableRecords([$bos])
            ->assertCanNotSeeTableRecords([$dolu])
            ->callTableBulkAction('konuAta', [$bos], ['modul' => 2]);

        $this->assertSame(2, (int) $bos->fresh()->modul);
        $this->assertSame(1, (int) $dolu->fresh()->modul);
    }
}
