<?php

namespace Tests\Feature;

use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\KurulToplantisi as KurulSayfasi;
use App\Models\Firma;
use App\Models\User;
use App\Support\MadenSgdUretici;
use App\Support\SgkBildirimSayaci;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** 02.12.2026 denetiminde bulunan hataların geri gelmemesi için. */
class DenetimDuzeltmeleri0212Test extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();

        $this->uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $this->actingAs($this->uzman);
        Filament::setCurrentPanel('admin');
        $this->firma = Firma::factory()->for($this->uzman)->create();
    }

    public function test_tespit_fotografi_dof_kapatma_kaniti_sayilmaz(): void
    {
        $sayfa = Livewire::test(DofOlustur::class)
            ->set('firmaId', $this->firma->id)
            ->set('yeniTespit', 'Korkuluk eksik')
            ->set('yeniOncelik', 'kritik')
            ->call('maddeEkle');

        $maddeler = $sayfa->get('maddeler');
        $maddeler[0]['foto_yolu'] = 'dof-foto/tespit.jpg';

        $sayfa->set('maddeler', $maddeler)->call('durumGuncelle', 0, 'tamamlandi');

        $this->assertSame('acik', $sayfa->get('maddeler')[0]['durum']);
    }

    public function test_tamamlanmis_kurul_tutanagi_kaydet_ile_degistirilemez(): void
    {
        $toplanti = $this->firma->kurulToplantilari()->create([
            'toplanti_no' => '2026/1', 'tarih' => now(), 'durum' => 'tamamlandi',
            'katilimcilar' => [], 'gundem' => [], 'kararlar' => [],
        ]);

        Livewire::test(KurulSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->call('toplantiSec', $toplanti->id)
            ->set('toplantiNo', 'DEGISTI')
            ->set('durum', 'taslak')
            ->call('toplantiBilgileriniKaydet');

        $this->assertSame('2026/1', $toplanti->refresh()->toplanti_no);
        $this->assertSame('tamamlandi', $toplanti->durum);
    }

    public function test_skt_girilmemis_ferdi_kurtarici_gecerli_sayilmaz(): void
    {
        $ozet = MadenSgdUretici::ofkOzeti([['seri_no' => 'A', 'skt' => null]]);

        $this->assertSame(0, $ozet['gecerli']);
        $this->assertSame(1, $ozet['sktsiz']);
    }

    public function test_sektoru_eslesmeyen_firmada_santiye_kontrolu_cokmez(): void
    {
        $this->firma->update(['nace_kodu' => '00.00']);
        $this->assertFalse(\App\Support\IsKalemiKutuphanesi::santiyeFirmasiMi($this->firma->fresh()));

        $this->get(\App\Filament\Pages\EgitimKatilim::getUrl(['firma' => $this->firma->id]))->assertOk();
    }

    public function test_gaz_olcumu_olmadan_sicak_is_izni_tam_onaylanamaz(): void
    {
        $izin = \App\Models\IsIzinFormu::create([
            'firma_id' => $this->firma->id, 'calisma_alani' => 'Tank', 'izin_turleri' => ['sicak_is'],
            'durum' => 'onay_bekliyor', 'onay1_ad' => 'Ali', 'onay2_ad' => 'Veli',
            'onay1_durum' => 'onayladi', 'onay2_durum' => 'bekliyor',
        ]);

        $sayfa = Livewire::test(\App\Filament\Pages\IsIzinFormu::class)
            ->set('firmaId', $this->firma->id)
            ->call('onayla', $izin->id, 2);
        $this->assertSame('onay_bekliyor', $izin->refresh()->durum);

        // Sınır dışı LEL de engeller
        $kontroller = array_map(fn () => 'uygun', config('isg.is_izin.operasyon_kontrolleri'));
        $sayfa->call('islemBaslat', $izin->id, 'kontroller')
            ->set('islemKontroller', $kontroller)
            ->set('islemOlcum.gaz_o2', '20,9')->set('islemOlcum.gaz_lel', '40')
            ->call('islemiUygula')->call('onayla', $izin->id, 2);
        $this->assertSame('onay_bekliyor', $izin->refresh()->durum);

        $sayfa->call('islemBaslat', $izin->id, 'kontroller')
            ->set('islemOlcum.gaz_lel', '0')
            ->call('islemiUygula')->call('onayla', $izin->id, 2);
        $this->assertSame('onaylandi', $izin->refresh()->durum);
    }

    public function test_yabanci_uyruklu_icin_tc_algoritmasi_aranmaz(): void
    {
        $this->assertFalse(method_exists(\App\Filament\Resources\Calisans\Schemas\CalisanForm::class, 'tcGecerliMi'));
    }

    public function test_sgk_is_gunu_hesabi_dini_bayrami_atlar(): void
    {
        // 08.03.2027 Pazartesi kaza; 9-11 Mart Ramazan Bayramı → 3 iş günü: 12, 15, 16 Mart.
        $this->assertSame('2027-03-16', SgkBildirimSayaci::isGunuEkle(Carbon::parse('2027-03-08'), 3)->toDateString());
    }
}
