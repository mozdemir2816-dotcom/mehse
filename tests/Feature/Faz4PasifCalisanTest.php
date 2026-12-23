<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriEgitimSaglik;
use App\Filament\Pages\EgitimKatilim;
use App\Filament\Pages\IsbasiEgitim;
use App\Filament\Pages\MeslekHastaligiBildirimi;
use App\Filament\Pages\MuayeneFormu;
use App\Filament\Pages\SaglikGozetimi;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\MuayeneFormu as Muayene;
use App\Models\SaglikGozetimi as Gozetim;
use App\Models\User;
use App\Support\IsyeriDurumu;
use App\Support\PasifCalisanlar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** 23.12.2026 Faz 4 denetimi — adım 3: pasif / silinmiş çalışanlar uyarı ve seçicilerden düşer. */
class Faz4PasifCalisanTest extends TestCase
{
    use RefreshDatabase;

    private Firma $firma;

    private Calisan $aktif;

    private Calisan $pasif;

    private Calisan $silinmis;

    protected function setUp(): void
    {
        parent::setUp();
        $u = User::factory()->create();
        $this->actingAs($u);
        $this->firma = Firma::factory()->for($u)->create(['aktif' => true]);
        $this->aktif = Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Aktif Kişi']);
        $this->pasif = Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Pasif Kişi', 'aktif' => false]);
        $this->silinmis = Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Silinen Kişi']);
        $this->silinmis->delete();

        $satirlar = [];
        foreach ([$this->aktif, $this->pasif, $this->silinmis] as $c) {
            Muayene::create(['firma_id' => $this->firma->id, 'calisan_id' => $c->id, 'calisan_ad_soyad' => $c->ad_soyad, 'muayene_turu' => 'periyodik',
                'muayene_tarihi' => now()->subYear(), 'onerilen_kontrol_tarihi' => now()->subDay(), 'sonuc_kanaati' => 'uygun']);
            $satirlar[] = ['calisan_id' => $c->id, 'calisan_adi' => $c->ad_soyad, 'tetkik_turu' => 'periyodik', 'tarih' => now()->subYear()->toDateString(), 'sonraki_tarih' => now()->subDay()->toDateString(), 'sonuc' => 'uygun'];
        }
        Gozetim::create(['firma_id' => $this->firma->id, 'satirlar' => $satirlar]);
    }

    public function test_yardimci_id_ve_ada_gore_pasifi_tanir(): void
    {
        $s = PasifCalisanlar::icin($this->firma->id);

        $this->assertFalse($s->mi($this->firma->id, $this->aktif->id, null));
        $this->assertTrue($s->mi($this->firma->id, $this->pasif->id, null));
        $this->assertTrue($s->mi($this->firma->id, $this->silinmis->id, null));
        $this->assertTrue($s->mi($this->firma->id, null, 'PASİF KİŞİ'));
        $this->assertFalse($s->mi($this->firma->id, null, 'Listede Olmayan'));
    }

    public function test_saglik_takibi_yalniz_aktif_calisani_gosterir(): void
    {
        $sayfa = new SaglikGozetimi;
        $sayfa->firmaId = $this->firma->id;
        $this->assertSame(['Aktif Kişi'], $sayfa->genelTakipSatirlari()->pluck('ad_soyad')->unique()->values()->all());

        $this->assertSame(1, IsyeriDurumu::gostergeler($this->firma)['gecikmis_muayene']);
    }

    public function test_isveren_paneli_pasif_calisani_gostermez(): void
    {
        $hesap = \App\Models\IsyeriHesabi::create(['firma_id' => $this->firma->id, 'ad' => 'Yetkili', 'eposta' => 'isveren@ornek.test', 'sifre' => bcrypt('gizli123'), 'aktif' => true]);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('isyeri'));
        $this->actingAs($hesap, 'isyeri');

        $adlar = Livewire::test(IsyeriEgitimSaglik::class)->instance()->saglikTakvimi->pluck('ad_soyad')->unique()->values()->all();

        $this->assertSame(['Aktif Kişi'], $adlar);
    }

    public function test_form_secicileri_yalniz_aktif_calisani_listeler(): void
    {
        foreach ([EgitimKatilim::class, IsbasiEgitim::class, MuayeneFormu::class, MeslekHastaligiBildirimi::class] as $sayfa) {
            $bilesen = Livewire::test($sayfa)->set('firmaId', $this->firma->id)->instance();
            $this->assertSame([$this->aktif->id], $bilesen->calisanlar->pluck('id')->all(), $sayfa);
        }
    }
}
