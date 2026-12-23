<?php

namespace Tests\Feature;

use App\Filament\Pages\DokumanYonetimi;
use App\Filament\Pages\MeslekHastaligiBildirimi;
use App\Filament\Pages\MuayeneFormu;
use App\Filament\Pages\SaglikGozetimi;
use App\Filament\Pages\UzaktanEgitimAtama;
use App\Models\ArsivDosya;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\MuayeneFormu as Muayene;
use App\Models\SaglikGozetimi as Gozetim;
use App\Models\SayfaYetkisi;
use App\Models\User;
use App\Support\IbysAktarimUretici;
use App\Support\SayfaKatalogu;
use App\Support\StorageErisimDenetleyici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** 23.12.2026 Faz 4 denetimi — adım 1: KVKK ve yetki açıkları. */
class Faz4SaglikKvkkTest extends TestCase
{
    use RefreshDatabase;

    private User $sahip;

    private User $uzman;

    private Firma $firma;

    private Calisan $calisan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sahip = User::factory()->create();
        $this->uzman = User::factory()->create(['rol' => 'uzman']);
        $this->firma = Firma::factory()->create(['user_id' => $this->uzman->id, 'aktif' => true, 'tehlike_sinifi' => 'tehlikeli']);
        $this->calisan = Calisan::factory()->create(['firma_id' => $this->firma->id, 'ad_soyad' => 'Ayşe Yılmaz', 'tc' => '12345678950']);

        foreach (['MeslekHastaligiBildirimi', 'MuayeneFormu', 'SaglikGozetimi', 'DokumanYonetimi'] as $sinif) {
            SayfaYetkisi::create(['user_id' => $this->uzman->id, 'sayfa_anahtari' => SayfaKatalogu::anahtar($sinif)]);
        }
    }

    private function gozetim(?string $sonuc = 'sartli'): void
    {
        Gozetim::create(['firma_id' => $this->firma->id, 'satirlar' => [[
            'calisan_id' => $this->calisan->id, 'calisan_adi' => 'Ayşe Yılmaz', 'tetkik_turu' => 'periyodik',
            'tarih' => '2026-03-10', 'sonraki_tarih' => '2027-03-10', 'sonuc' => $sonuc,
        ]]]);
    }

    public function test_k1_meslek_hastaligi_sayfasi_yetkisiz_uzmana_kapali(): void
    {
        $this->actingAs($this->uzman);
        $this->assertFalse(MeslekHastaligiBildirimi::canAccess());
        Livewire::test(MeslekHastaligiBildirimi::class)->assertForbidden();

        $this->actingAs($this->sahip);
        $this->assertTrue(MeslekHastaligiBildirimi::canAccess());
    }

    public function test_k1_baska_firmanin_calisani_kayda_baglanamaz(): void
    {
        $yabanci = Calisan::factory()->create();
        $this->actingAs($this->sahip);

        Livewire::test(MeslekHastaligiBildirimi::class)
            ->set('firmaId', $this->firma->id)
            ->set('calisanHizliSecId', $yabanci->id)
            ->set('calisanAdSoyad', 'Deneme Kişi')
            ->set('ogrenmeTarihi', '2026-03-10')
            ->callAction('pdf');

        $this->assertDatabaseHas('meslek_hastaligi_bildirimleri', ['firma_id' => $this->firma->id, 'calisan_id' => null]);
    }

    public function test_k2_ibys_saglik_satirlari_yetkisiz_role_verilmez(): void
    {
        $this->gozetim();
        $this->actingAs($this->uzman);

        $this->assertSame([], IbysAktarimUretici::veri($this->firma)['muayene_bildirimleri']);
    }

    public function test_k2_ibys_ad_tc_dolu_ve_bos_sonuc_uygun_yazilmaz(): void
    {
        $this->gozetim(null);
        $this->actingAs($this->sahip);

        $satir = IbysAktarimUretici::veri($this->firma)['muayene_bildirimleri'][0];

        $this->assertSame('Ayşe Yılmaz', $satir['ad_soyad']);
        $this->assertSame('12345678950', $satir['tc']);
        $this->assertNotSame('uygun', $satir['sonuc']);
    }

    private function saglikDosyasi(): ArsivDosya
    {
        return ArsivDosya::create([
            'user_id' => $this->uzman->id, 'firma_id' => $this->firma->id, 'kategori' => 'saglik_raporlari', 'baslik' => 'Odyometri sonucu',
            'dosya_adi' => 'odyo.pdf', 'dosya_yolu' => 'arsiv/'.$this->firma->id.'/2026/odyo.pdf', 'boyut' => 10,
        ]);
    }

    public function test_k3_saglik_arsivi_yetkisiz_listede_gorunmez(): void
    {
        $d = $this->saglikDosyasi();

        $this->actingAs($this->uzman);
        $sayfa = Livewire::test(DokumanYonetimi::class)->instance();
        $this->assertFalse($sayfa->tumu->contains('id', $d->id));

        $this->firma->update(['user_id' => $this->sahip->id]);
        $this->actingAs($this->sahip);
        $sayfa = Livewire::test(DokumanYonetimi::class)->instance();
        $this->assertTrue($sayfa->tumu->contains('id', $d->id));
    }

    public function test_k3_saglik_arsivi_dosya_yolu_yetkisize_kapali(): void
    {
        $d = $this->saglikDosyasi();

        $this->assertFalse(StorageErisimDenetleyici::erisebilirMi($d->dosya_yolu, $this->uzman, null, null));
        $this->assertTrue(StorageErisimDenetleyici::erisebilirMi($d->dosya_yolu, $this->sahip, null, null));
        $this->actingAs($this->uzman)->get('/storage/'.$d->dosya_yolu)->assertForbidden();
    }

    public function test_uzaktan_egitim_hekim_igu_onayi_ve_atama_silme_yapamaz(): void
    {
        $hekim = User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI]);
        DB::table('kullanici_firmalar')->insert(['user_id' => $hekim->id, 'firma_id' => $this->firma->id]);
        $this->actingAs($hekim);

        $sayfa = new UzaktanEgitimAtama;

        foreach (['iguOnayla', 'atamaSil'] as $metot) {
            try {
                $sayfa->{$metot}(1);
                $this->fail($metot.' hekime açık');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_muayene_formu_oturumsuz_tibbi_veri_yok_ve_silme_yetki_ister(): void
    {
        $this->assertFalse((new MuayeneFormu)->tibbiVeriGorebilirMi());

        $m = Muayene::create(['firma_id' => $this->firma->id, 'calisan_ad_soyad' => 'Ayşe Yılmaz', 'muayene_tarihi' => '2026-03-10', 'muayene_turu' => 'periyodik']);
        $this->actingAs($this->uzman);
        $sayfa = new MuayeneFormu;
        $sayfa->firmaId = $this->firma->id;

        try {
            $sayfa->gecmisSil($m->id);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseHas('muayene_formlari', ['id' => $m->id]);
    }

    public function test_saglik_gozetimi_revir_sayisi_ve_ecza_yetkisize_bos(): void
    {
        DB::table('revir_kayitlari')->insert(['firma_id' => $this->firma->id, 'tarih' => '2026-03-10', 'sonuc' => 'ayakta', 'calisan_ad_soyad' => 'Ayşe Yılmaz', 'basvuru_nedeni' => 'Baş ağrısı']);
        \App\Models\EczaDolabiKalemi::create(['firma_id' => $this->firma->id, 'malzeme_adi' => 'Sargı bezi', 'miktar' => 1]);
        $this->actingAs($this->uzman);
        $sayfa = new SaglikGozetimi;
        $sayfa->firmaId = $this->firma->id;

        $this->assertSame(0, $sayfa->revirToplamSayisi());
        $this->assertCount(0, $sayfa->eczaKalemleri());
    }
}
