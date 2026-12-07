<?php

namespace Tests\Feature;

use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\EgitimKatilim;
use App\Filament\Pages\IsIzinFormu;
use App\Filament\Pages\SertifikaOlustur;
use App\Filament\Pages\YillikPlan\YillikCalismaPlani;
use App\Models\CanliImza;
use App\Models\Firma;
use App\Models\IsgProfesyoneli;
use App\Models\IsIzinFormu as IsIzinFormuModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CanliDenetim15KodTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();

        $this->uzman = User::factory()->create();
        $igu = IsgProfesyoneli::create([
            'user_id' => $this->uzman->id,
            'tip' => 'igu',
            'ad_soyad' => 'Ahmet Yılmaz',
            'sertifika_no' => 'IGU-2026-101',
        ]);
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Anadolu Çelik A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '24.10.01',
            'il' => 'MERSİN',
            'isveren_ad' => 'Mehmet Kaya',
            'igu_id' => $igu->id,
            'sozlesme_baslangic' => now()->year.'-05-01',
            'sozlesme_bitis' => null,
        ]);
        $this->actingAs($this->uzman);
    }

    public function test_tek1_ux1_ui1_mob1_mob2_mob3_css_ve_rehber_duzeltmeleri(): void
    {
        $darkCss = (string) file_get_contents(base_path('resources/css/filament/admin/karanlik-mod.css'));
        $mobilCss = (string) file_get_contents(base_path('resources/css/filament/admin/mobil.css'));
        $rehber = (string) file_get_contents(base_path('resources/views/filament/components/nasil-kullanilir.blade.php'));

        // [TEK1][UX1] Modal üst katman garantisi (top bar 30, mobil bar 40, asistan FAB 55 üzeri)
        $this->assertStringContainsString('.fi-modal.fi-modal-open > .fi-modal-window-ctn', $darkCss);
        $this->assertStringContainsString('z-index: 65 !important', $darkCss);

        // [UI1] Koyu modda gri / ActionGroup butonları ve rehber butonu kontrastı
        $this->assertStringContainsString('.fi-dropdown-trigger > .fi-btn.fi-color-gray', $darkCss);
        $this->assertStringContainsString('.mehse-nasil-kullanilir > button', $darkCss);

        // [MOB1] Mobilde ? Nasıl Kullanılır? 100% genişlikte boş hap olmasın, "Rehber" etiketi taşısın
        $this->assertStringContainsString('align-self: flex-end', $mobilCss);
        $this->assertStringContainsString('<span class="sm:hidden">Rehber</span>', $rehber);
        $this->assertStringContainsString('Nasıl Kullanılır?', $rehber);

        // [MOB2] Mobil 2 sütun butonlarda kırpılma yerine satır sarma
        $this->assertStringContainsString('white-space: normal !important', $mobilCss);
        $this->assertStringContainsString('overflow: visible !important', $mobilCss);

        // [MOB3] Alt boşluk koruması + yatay tablo kaydırma göstergesi
        $this->assertStringContainsString('7.5rem', $mobilCss);
        $this->assertStringContainsString('.fi-ta-content-ctn', $mobilCss);
    }

    public function test_ux3_kisa_modul_adresleri_301_ile_yonlenir(): void
    {
        $this->get('/admin/is-izni')
            ->assertStatus(301)
            ->assertRedirect('/admin/is-izin-formu');

        $this->get('/admin/sertifika-olustur')
            ->assertStatus(301)
            ->assertRedirect('/admin/sertifika');
    }

    public function test_ui2_ui3_ux2_baslik_aksiyonlari_temiz_ve_gruplu(): void
    {
        $ptwPhp = (string) file_get_contents(base_path('app/Filament/Pages/IsIzinFormu.php'));
        $sertifikaPhp = (string) file_get_contents(base_path('app/Filament/Pages/SertifikaOlustur.php'));
        $egitimPhp = (string) file_get_contents(base_path('app/Filament/Pages/EgitimKatilim.php'));

        // [UI2] PTW'den ilgisiz SGP aksiyonu kaldırıldı; Sertifika'da neon yeşil yerine çerçeveli nötr stil
        $this->assertStringNotContainsString('SaglikGuvenlikPlaniUretici::filamentAction', $ptwPhp);
        $this->assertStringNotContainsString('📦 Katılımcı', $sertifikaPhp);
        $this->assertStringContainsString('Width::Small', $sertifikaPhp);

        // [UX2] Eğitim Katılım'da çift kamera emojisi kaldırıldı ve ikincil araçlar gruplandı
        $this->assertStringNotContainsString('🎥 Canlı Eğitim', $egitimPhp);
        $this->assertStringContainsString('Araçlar & Boş Form', $egitimPhp);

        Livewire::test(DofOlustur::class)
            ->set('firmaId', $this->firma->id)
            ->assertSee('İçe Aktar')
            ->assertSee('Çıktı & Paylaş')
            ->assertSee('DÖF Raporu (Kaydet ve İndir)');

        Livewire::test(SertifikaOlustur::class)
            ->set('firmaId', $this->firma->id)
            ->assertSee('Sertifika Oluştur')
            ->assertSee('Diğer Çıktı & Araçlar');

        Livewire::test(EgitimKatilim::class)
            ->set('firmaId', $this->firma->id)
            ->assertSee('Araçlar & Boş Form')
            ->assertSee('Hızlı Geçiş');
    }

    public function test_tek2_tek3_performans_pwa_lazy_ve_mayis_ayi_turkcesi(): void
    {
        $listFirmas = (string) file_get_contents(base_path('app/Filament/Resources/Firmas/Pages/ListFirmas.php'));
        $pwa = (string) file_get_contents(base_path('resources/views/filament/components/pwa-yukle.blade.php'));

        // [TEK2] Çöp temizliği önbellekli + PWA ikonu masaüstünde boşuna yüklenmiyor
        $this->assertStringContainsString('mehse_firma_cop_temizle', $listFirmas);
        $this->assertStringContainsString('data-src=', $pwa);

        // [TEK3] YÇP sözleşme uyarısında "May ayı" yerine "Mayıs ayı" yazıyor
        Livewire::test(YillikCalismaPlani::class)
            ->set('firmaId', $this->firma->id)
            ->set('yil', now()->year)
            ->assertSee('Mayıs')
            ->assertDontSee('May</strong> ayı', false);
    }

    public function test_isg1_isg2_isg3_ptw_mevzuat_baglami_gaz_kalibrasyon_ve_il_normalizasyonu(): void
    {
        // [ISG2] İl adı kayıt sırasında otomatik Türkçe Başlık Harfine çevrilir ("MERSİN" -> "Mersin")
        $this->assertSame('Mersin', $this->firma->fresh()->il);

        $hosGeldin = (string) file_get_contents(base_path('resources/views/filament/widgets/hos-geldin-widget.blade.php'));
        $this->assertStringContainsString('Sözleşme bitiş tarihlerini eklemek için tıklayın', $hosGeldin);

        // [ISG1][ISG3] PTW ekranında işyeri bağlam şeridi + gaz ölçümü/kalibrasyon + LOTO + canlı imza türü
        $this->assertArrayHasKey('is_izni', CanliImza::BELGE_TURLERI);

        Livewire::test(IsIzinFormu::class)
            ->set('firmaId', $this->firma->id)
            ->assertSee('24.10.01')
            ->assertSee('IGU-2026-101')
            ->assertSee('Sayısal Gaz Ölçümü ve Dedektör Kalibrasyonu')
            ->assertSee('Dedektör Kalibrasyon Tarihi')
            ->assertSee('LOTO (EKED — Kilitleme / Etiketleme) Kaydı')
            ->set('calismaAlani', 'Kazan Dairesi')
            ->set('isDetayi', 'Kaynak çalışması')
            ->set('izinTurleri', ['sicak_is'])
            ->set('gazO2', '20.9')
            ->set('gazLel', '0')
            ->set('gazDedektorKalibrasyon', '2026-04-01')
            ->set('lotoKilitNo', 'LOTO-2026-99')
            ->callAction('sadeceKaydet');

        $kayit = IsIzinFormuModel::query()->where('firma_id', $this->firma->id)->latest('id')->firstOrFail();
        $this->assertSame('2026-04-01', $kayit->kontroller['_olcum']['gaz_kalibrasyon'] ?? null);
        $this->assertSame('LOTO-2026-99', $kayit->kontroller['_olcum']['loto_kilit_no'] ?? null);
    }
}
