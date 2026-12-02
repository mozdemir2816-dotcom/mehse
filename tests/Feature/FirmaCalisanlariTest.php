<?php

namespace Tests\Feature;

use App\Filament\Pages\FirmaCalisanlari;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FirmaCalisanlariTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_sayfa_acilir_ve_tekil_calisan_eklenip_duzenlenip_pasife_alinir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Ahmet Bulut İnşaat', 'calisan_sayisi' => 9]);

        $component = Livewire::test(FirmaCalisanlari::class, ['firmaId' => $firma->id])
            ->assertOk()
            ->assertSee('Ahmet Bulut İnşaat')
            ->assertSee('Henüz çalışan kaydı yok')
            ->set('tcNo', '12345678901')
            ->set('ad', 'Ahmet')
            ->set('soyad', 'Yılmaz')
            ->set('cinsiyet', 'erkek')
            ->set('iseGirisTarihi', '2025-03-01')
            ->set('gorevi', 'Kaynakçı')
            ->set('bolumu', 'Üretim')
            ->set('telefon', '0532 111 22 33')
            ->set('mesleki3308', true)
            ->call('calisanKaydet', false);

        $calisan = Calisan::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('Ahmet Yılmaz', $calisan->ad_soyad);
        $this->assertSame('12345678901', $calisan->tc);
        $this->assertSame('Kaynakçı', $calisan->gorev);
        $this->assertSame('Üretim', $calisan->departman);
        $this->assertStringContainsString('3308', (string) $calisan->notlar);

        // Düzenle & Pasife al
        $component->call('duzenle', $calisan->id)
            ->set('gorevi', 'Usta Başı')
            ->call('calisanKaydet', false);

        $this->assertSame('Usta Başı', $calisan->fresh()->gorev);

        $component->call('durumDegistir', $calisan->id);
        $this->assertFalse($calisan->fresh()->aktif);
    }

    public function test_toplu_metin_yapistirma_tc_telefon_tarih_tanir_ve_mukerrer_olusturmaz(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $metin = "Ad Soyad ; TC ; Görev ; Bölüm\n"
            ."Ali Kaya ; 11111111111 ; Forklift Operatörü ; Depo ; 0533 222 33 44 ; 15.04.2025\n"
            ."22222222222\tAyşe Demir\tKalite Kontrol\tLaboratuvar\n"
            ."Mehmet Çelik\n";

        $ayristirilan = FirmaCalisanlari::topluMetinAyristir($metin);
        $this->assertCount(3, $ayristirilan);
        $this->assertSame('Ali Kaya', $ayristirilan[0]['ad_soyad']);
        $this->assertSame('11111111111', $ayristirilan[0]['tc']);
        $this->assertSame('2025-04-15', $ayristirilan[0]['ise_giris']);
        $this->assertSame('Ayşe Demir', $ayristirilan[1]['ad_soyad']);
        $this->assertSame('22222222222', $ayristirilan[1]['tc']);
        $this->assertSame('Mehmet Çelik', $ayristirilan[2]['ad_soyad']);

        $component = Livewire::test(FirmaCalisanlari::class, ['firmaId' => $firma->id])
            ->set('topluSekme', 'metin')
            ->set('topluMetin', $metin)
            ->call('topluMetinEkle');

        $this->assertSame(3, Calisan::where('firma_id', $firma->id)->count());

        // Aynı TC tekrar yapıştırılınca günceller, mükerrer oluşturmaz
        $component->set('topluMetin', 'Ali Kaya ; 11111111111 ; Depo Şefi ; Lojistik')
            ->call('topluMetinEkle');

        $this->assertSame(3, Calisan::where('firma_id', $firma->id)->count());
        $this->assertSame('Depo Şefi', Calisan::where('tc', '11111111111')->firstOrFail()->gorev);
    }

    public function test_sablon_excel_ve_pdf_indirme_calisir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        Calisan::factory()->for($firma)->create(['ad_soyad' => 'Veli Öz', 'aktif' => true]);

        $sayfa = Livewire::test(FirmaCalisanlari::class, ['firmaId' => $firma->id]);
        $this->assertNotNull($sayfa->instance()->sablonIndir());
        $this->assertNotNull($sayfa->instance()->excelIndir());
        $this->assertNotNull($sayfa->instance()->pdfIndir());
    }
}
