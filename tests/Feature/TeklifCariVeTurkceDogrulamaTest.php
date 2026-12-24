<?php

namespace Tests\Feature;

use App\Filament\Pages\CariHesap;
use App\Filament\Resources\Calisans\Pages\CreateCalisan;
use App\Filament\Resources\Firmas\Pages\CreateFirma;
use App\Filament\Resources\TeklifTalepleris\Pages\ListTeklifTalepleris;
use App\Models\Firma;
use App\Models\TeklifTalebi;
use App\Models\User;
use App\Rules\GecerliTelefon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Livewire\Livewire;
use Tests\TestCase;

class TeklifCariVeTurkceDogrulamaTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function teklifFormu(array $ek = []): array
    {
        return $ek + [
            'firma' => 'Test Metal A.Ş.',
            'kisi' => 'Ayşe Demir',
            'telefon' => '+905321112233',
            'calisan' => 25,
            'sinif' => 'Tehlikeli',
            'kvkk' => '1',
        ];
    }

    public function test_herkese_acik_teklif_formu_rakamsiz_ve_kisa_telefonlari_reddeder_gecerlileri_kabul_eder(): void
    {
        // throttle:5,60 koruması yüzünden çoklu doğrulama senaryosunu tek testte tam koşmak için yalnız bu testte throttle'ı atla
        $this->withoutMiddleware(ThrottleRequests::class);

        foreach (['((((((((((', 'abc123', '0532 111', '--- --- -- --', '()()()()()'] as $gecersiz) {
            $yanit = $this->from('/')->post(route('tanitim.teklif'), $this->teklifFormu(['telefon' => $gecersiz]));
            $yanit->assertSessionHasErrors('telefon');

            $mesaj = (string) session('errors')->first('telefon');
            $this->assertSame(GecerliTelefon::HATA_MESAJI, $mesaj);
            $this->assertStringNotContainsString('The ', $mesaj);
        }

        $this->assertSame(0, TeklifTalebi::count());

        foreach (['+905321112233', '0532 111 22 33', '5300000000', '(0532) 111-22-33'] as $gecerli) {
            $this->post(route('tanitim.teklif'), $this->teklifFormu(['telefon' => $gecerli]))
                ->assertSessionHasNoErrors()
                ->assertSessionHas('teklif_gonderildi');
        }

        $this->assertSame(4, TeklifTalebi::count());
    }

    public function test_panel_teklif_formu_en_az_10_rakam_kuralini_uygular(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        // Tablo üst başlığındaki `yeniGiris` aksiyonunun görünür olması için 1 mevcut kayıt oluştur
        TeklifTalebi::create([
            'firma_adi' => 'Mevcut Başlangıç A.Ş.',
            'kisi' => 'Başlangıç Yetkili',
            'telefon' => '0532 000 00 00',
            'calisan_sayisi' => 10,
            'tehlike_sinifi' => 'Az Tehlikeli',
            'durum' => 'yeni',
        ]);

        $this->actingAs($sahip, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        foreach (['((((((((((', 'abc123', '12345'] as $gecersiz) {
            $lw = Livewire::test(ListTeklifTalepleris::class)
                ->callTableAction('yeniGiris', data: [
                    'firma_adi' => 'Panel Test Ltd.',
                    'kisi' => 'Ali Yılmaz',
                    'telefon' => $gecersiz,
                    'calisan_sayisi' => 15,
                    'tehlike_sinifi' => 'Tehlikeli',
                    'durum' => 'yeni',
                ])
                ->assertHasTableActionErrors(['telefon']);

            $hataMetni = implode(' ', $lw->errors()->all());
            $this->assertStringContainsString('en az 10 rakam', $hataMetni);
            $this->assertStringNotContainsString('The ', $hataMetni);
        }

        $this->assertSame(1, TeklifTalebi::count());

        Livewire::test(ListTeklifTalepleris::class)
            ->callTableAction('yeniGiris', data: [
                'firma_adi' => 'Panel Geçerli A.Ş.',
                'kisi' => 'Ayşe Demir',
                'telefon' => '+905321112233',
                'calisan_sayisi' => 25,
                'tehlike_sinifi' => 'Tehlikeli',
                'durum' => 'yeni',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(2, TeklifTalebi::count());
    }

    public function test_cari_hesap_bos_sifir_ve_negatif_tutarda_engeller_ve_alan_altinda_turkce_hata_gosterir(): void
    {
        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->for($uzman)->create(['unvan' => 'Cari Test A.Ş.', 'aktif' => true]);

        $this->actingAs($uzman, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // 1) Boş tutar -> required Türkçe mesajı alan altında görünür
        $lwBos = Livewire::test(CariHesap::class)
            ->set('firmaId', $firma->id)
            ->set('hareketTutar', '')
            ->call('hareketEkle')
            ->assertHasErrors(['hareketTutar' => 'required'])
            ->assertSee('tutar alanı zorunludur.');
        $this->assertCount(0, $lwBos->get('firmaCari')['hareketler']);

        // 2) Sıfır tutar (0) -> gt:0 Türkçe mesajı alan altında görünür
        $lwSifir = Livewire::test(CariHesap::class)
            ->set('firmaId', $firma->id)
            ->set('hareketTutar', 0)
            ->call('hareketEkle')
            ->assertHasErrors(['hareketTutar' => 'gt'])
            ->assertSee('tutar 0 değerinden büyük olmalıdır.');
        $this->assertCount(0, $lwSifir->get('firmaCari')['hareketler']);

        // 3) Negatif tutar (-50) -> gt:0 Türkçe mesajı alan altında görünür
        $lwNegatif = Livewire::test(CariHesap::class)
            ->set('firmaId', $firma->id)
            ->set('hareketTutar', -50)
            ->call('hareketEkle')
            ->assertHasErrors(['hareketTutar' => 'gt'])
            ->assertSee('tutar 0 değerinden büyük olmalıdır.');
        $this->assertCount(0, $lwNegatif->get('firmaCari')['hareketler']);

        // 4) Negatif aylık ücret -> alan altında Türkçe min mesajı görünür
        Livewire::test(CariHesap::class)
            ->set('firmaId', $firma->id)
            ->set('aylikUcret', -50)
            ->call('ucretKaydet')
            ->assertHasErrors(['aylikUcret' => 'min'])
            ->assertSee('aylık ücret en az 0 olmalıdır.');

        // 5) Geçerli tutar (250) eklenir ve hata kalmaz
        $lwGecerli = Livewire::test(CariHesap::class)
            ->set('firmaId', $firma->id)
            ->set('hareketTur', 'tahsilat')
            ->set('hareketTutar', 250)
            ->set('hareketAciklama', 'Geçerli tahsilat')
            ->call('hareketEkle')
            ->assertHasNoErrors();
        $this->assertCount(1, $lwGecerli->get('firmaCari')['hareketler']);
    }

    public function test_lang_tr_validation_ingilizce_hata_mesaji_sizdirmaz(): void
    {
        $this->assertSame('tr', app()->getLocale());
        $this->assertFileExists(base_path('lang/tr/validation.php'));

        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->for($uzman)->create(['aktif' => true]);

        $this->actingAs($uzman, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Firma formu doğrulama hataları tamamen Türkçe dönmeli
        $lwFirma = Livewire::test(CreateFirma::class)
            ->fillForm([
                'unvan' => '',
                'tehlike_sinifi' => 'tehlikeli',
                'eposta' => 'hatali-eposta@',
                'telefon' => 'abc123',
                'calisan_sayisi' => -50,
            ])
            ->call('create')
            ->assertHasFormErrors(['unvan', 'eposta', 'telefon', 'calisan_sayisi']);

        $firmaMesajlar = $lwFirma->errors()->all();
        $this->assertNotEmpty($firmaMesajlar);
        foreach ($firmaMesajlar as $m) {
            $this->assertStringNotContainsString('The ', $m, "İngilizce doğrulama mesajı sızdı: {$m}");
            $this->assertStringNotContainsString('field ', $m, "İngilizce doğrulama mesajı sızdı: {$m}");
        }

        // Çalışan formu doğrulama hataları tamamen Türkçe dönmeli
        $lwCalisan = Livewire::test(CreateCalisan::class)
            ->fillForm([
                'firma_id' => $firma->id,
                'ad_soyad' => '',
                'eposta' => 'hatali-eposta@',
                'telefon' => 'abc123',
            ])
            ->call('create')
            ->assertHasFormErrors(['ad_soyad', 'eposta', 'telefon']);

        $calisanMesajlar = $lwCalisan->errors()->all();
        $this->assertNotEmpty($calisanMesajlar);
        foreach ($calisanMesajlar as $m) {
            $this->assertStringNotContainsString('The ', $m, "İngilizce doğrulama mesajı sızdı: {$m}");
            $this->assertStringNotContainsString('field ', $m, "İngilizce doğrulama mesajı sızdı: {$m}");
        }
    }
}
