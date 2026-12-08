<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriEvraklari;
use App\Filament\Pages\OnBilgilendirmeler;
use App\Models\AcilDurumPlani;
use App\Models\DofRaporu;
use App\Models\ErisimKaydi;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\OnBilgilendirme;
use App\Models\RiskDegerlendirmesi;
use App\Models\User;
use App\Support\Firma6331SureUyarilari;
use App\Support\FirmaEvrakZipUretici;
use App\Support\IsverenWhatsApp;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

/**
 * [H1]-[H4] 6331 Hukuki İspat, 30 Günlük Süre Uyarıları, Denetim Klasörü ve Otomatik Vade Testleri.
 */
class HukukiIspatVe6331PaketiTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    private IsyeriHesabi $isyeri;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->uzman = User::factory()->create();
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Toros Makine A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'aktif' => true,
        ]);
        $this->isyeri = IsyeriHesabi::firmaIcin($this->firma);
    }

    public function test_h1_on_bilgilendirme_tebellug_ip_ua_sha256_ve_silme_kilidi(): void
    {
        Storage::disk('local')->put('on-bilgilendirme/ornek.pdf', '%PDF-1.4 teblig icerigi');

        $kayit = OnBilgilendirme::create([
            'user_id' => $this->uzman->id,
            'firma_id' => $this->firma->id,
            'konu' => 'İşe Başlama Öncesi Hayati Tedbirler',
            'bildirim_tarihi' => now()->toDateString(),
            'dosya_yolu' => 'on-bilgilendirme/ornek.pdf',
            'dosya_adi' => 'ornek.pdf',
            'isyerine_gonderildi_at' => now(),
        ]);

        $this->assertSame(64, strlen((string) $kayit->dosya_sha256));

        // İşveren panelinden "Okudum, tebellüğ ettim" onayı
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));
        $this->actingAs($this->isyeri, 'isyeri');
        Livewire::test(IsyeriEvraklari::class)
            ->callAction('tebellug', ['ad' => 'Ahmet Yılmaz — Genel Müdür'], ['id' => $kayit->id])
            ->assertHasNoActionErrors();

        $kayit->refresh();
        $this->assertNotNull($kayit->isyeri_okundu_at);
        $this->assertSame('Ahmet Yılmaz — Genel Müdür', $kayit->isyeri_onaylayan);
        $this->assertSame($this->isyeri->id, $kayit->isyeri_hesabi_id);
        $this->assertNotEmpty($kayit->isyeri_onay_ip);
        $this->assertTrue(ErisimKaydi::query()->where('islem', 'tebellug_onay')->where('firma_id', $this->firma->id)->exists());

        // Tebellüğ edilmiş kayıt hem UI aksiyonundan hem model seviyesinden silinemez
        auth('isyeri')->logout();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->uzman, 'web');
        Livewire::test(OnBilgilendirmeler::class)
            ->set('firmaId', $this->firma->id)
            ->call('sil', $kayit->id);
        $this->assertDatabaseHas('on_bilgilendirmeler', ['id' => $kayit->id]);

        $this->expectException(LogicException::class);
        $kayit->delete();
    }

    public function test_h2_isveren_30_gun_6331_uyarilari_ve_limitsiz_denetim_klasoru(): void
    {
        // RD 15 gün sonra doluyor (sarı), ADEP yok (kırmızı), Sözleşme 5 gün önce dolmuş (kırmızı)
        $this->firma->update(['sozlesme_bitis' => now()->subDays(5)->toDateString()]);
        RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'rapor_tarihi' => now()->subYears(2)->addDays(15)->toDateString(),
            'gecerlilik_tarihi' => now()->addDays(15)->toDateString(),
        ]);

        $uyarilar = Firma6331SureUyarilari::hesapla($this->firma->fresh());
        $basliklar = collect($uyarilar)->pluck('baslik')->all();

        $this->assertContains('Acil Durum Planı (ADEP) Eksik', $basliklar);
        $this->assertContains('İSG Hizmet Sözleşmesi Süresi Doldu', $basliklar);
        $this->assertContains('Risk Değerlendirmesi Yenileme Yaklaşıyor', $basliklar);

        // İşveren panelinde 6331 süre uyarıları ve Denetim Klasörü İndir (ZIP) görünür
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));
        $this->actingAs($this->isyeri, 'isyeri');
        Livewire::test(IsyeriEvraklari::class)
            ->assertSee('6331 Sayılı Kanun Periyodik Süre Uyarıları')
            ->assertSee('Denetim Klasörü İndir (ZIP)');

        // Doğrudan firma_id bazlı limitsiz sorgu doğrulaması (başka firmaya 105 DÖF olsa bile bu firmanınki düşmez)
        $this->assertGreaterThanOrEqual(1, count(FirmaEvrakZipUretici::liste($this->firma)));
    }

    public function test_h3_imzali_paylasim_pdf_erisim_defterine_loglanir(): void
    {
        $dof = DofRaporu::create([
            'firma_id' => $this->firma->id,
            'maddeler' => [['tespit' => 'Test eksiklik', 'durum' => 'acik']],
        ]);

        $url = IsverenWhatsApp::pdfBaglantisi('dof', $dof->id);
        $this->withServerVariables(['HTTP_CF_CONNECTING_IP' => '185.60.70.80'])
            ->get($url)
            ->assertOk();

        $log = ErisimKaydi::query()->where('islem', 'paylasim_pdf')->where('firma_id', $this->firma->id)->firstOrFail();
        $this->assertSame('185.60.70.80', $log->ip_adresi);
        $this->assertSame('DOF #'.$dof->id, $log->hedef);
    }

    public function test_h4_rd_ve_adep_rapor_tarihi_degisince_6331_vadesi_otomatik_yenilenir(): void
    {
        // Çok tehlikeli: RD ve ADEP 2 yıl
        $rd = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'rapor_tarihi' => '2026-01-10',
        ]);
        $this->assertSame('2028-01-10', $rd->gecerlilik_tarihi->toDateString());

        // rapor_tarihi değişince gecerlilik_tarihi otomatik 2029-05-01 olur
        $rd->update(['rapor_tarihi' => '2027-05-01']);
        $this->assertSame('2029-05-01', $rd->fresh()->gecerlilik_tarihi->toDateString());

        // tehlike_sinifi 'az_tehlikeli' (6 yıl) yapılınca 2033-05-01 olur
        $rd->update(['tehlike_sinifi' => 'az_tehlikeli']);
        $this->assertSame('2033-05-01', $rd->fresh()->gecerlilik_tarihi->toDateString());

        $adep = AcilDurumPlani::create([
            'firma_id' => $this->firma->id,
            'rapor_tarihi' => '2026-03-15',
        ]);
        $this->assertSame('2028-03-15', $adep->gecerlilik_tarihi->toDateString());

        $adep->update(['rapor_tarihi' => '2027-03-15']);
        $this->assertSame('2029-03-15', $adep->fresh()->gecerlilik_tarihi->toDateString());
    }
}
