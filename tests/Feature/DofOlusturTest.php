<?php

namespace Tests\Feature;

use App\Filament\Pages\DofOlustur as DofSayfasi;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\IsgProfesyoneli;
use App\Models\User;
use App\Support\DofRaporuUretici;
use App\Support\GeminiOneriDanismani;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class DofOlusturTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_firma_secilince_igu_bilgileri_otomatik_dolar(): void
    {
        $igu = IsgProfesyoneli::factory()->for($this->uzman)->create(['ad_soyad' => 'İGU Ayşe', 'sertifika_no' => 'A-12345']);
        $firma = Firma::factory()->for($this->uzman)->create(['igu_id' => $igu->id, 'isveren_ad' => 'Ali Patron']);

        $component = Livewire::test(DofSayfasi::class)->set('firmaId', $firma->id);

        $this->assertSame('İGU Ayşe', $component->get('gozetimYapan'));
        $this->assertSame('A-12345', $component->get('gozetimYapanSertifikaNo'));
        $this->assertSame('Ali Patron', $component->get('isverenVekiliAdi'));
    }

    public function test_ai_saha_analizinden_aktarilan_maddeler_mount_ile_yuklenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        session(['dof_aktarim' => [
            'firma_id' => $firma->id,
            'maddeler' => [
                ['tespit' => '[Depo] Hortumlar dağınık.', 'oncelik' => 'yuksek', 'oneri' => 'Topla.', 'sorumlu' => null, 'termin' => null, 'durum' => 'acik'],
            ],
        ]]);

        $component = Livewire::test(DofSayfasi::class);

        $this->assertSame($firma->id, $component->get('firmaId'));
        $this->assertCount(1, $component->get('maddeler'));
        $this->assertSame('[Depo] Hortumlar dağınık.', $component->get('maddeler')[0]['tespit']);
        $this->assertNull(session('dof_aktarim'));
    }

    public function test_dof_sablonu_kaydedilir_doldurur_ve_silinir(): void
    {
        // Site denetimi 22.11 madde 15 (11.12.2026)
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(DofSayfasi::class)->set('firmaId', $firma->id)
            ->call('dofSablonKaydet')->assertNotified('Önce tespiti yazın')
            ->set('yeniTespit', 'Pano kapağı açık')
            ->set('yeniOneri', 'Pano kapağı kilitlenmeli')
            ->set('yeniOncelik', 'yuksek')
            ->set('yeniSorumlu', 'Bakım şefi')
            ->call('dofSablonKaydet')->assertNotified('DÖF şablonu kaydedildi');

        $this->assertCount(1, $this->uzman->fresh()->ayarlar['dof_sablonlari']);

        Livewire::test(DofSayfasi::class)->set('firmaId', $firma->id)
            ->assertSee('Pano kapağı açık')
            ->set('dofSablonSecimi', '0')
            ->assertSet('yeniTespit', 'Pano kapağı açık')
            ->assertSet('yeniOneri', 'Pano kapağı kilitlenmeli')
            ->assertSet('yeniOncelik', 'yuksek')
            ->assertSet('yeniSorumlu', 'Bakım şefi')
            ->call('dofSablonSil')
            ->assertSet('dofSablonSecimi', '');

        $this->assertSame([], $this->uzman->fresh()->ayarlar['dof_sablonlari']);
    }

    public function test_madde_eklenir_ve_silinir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $component = Livewire::test(DofSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('yeniTespit', 'Acil çıkış kapısı önü dolu')
            ->set('yeniOncelik', 'yuksek')
            ->call('maddeEkle');

        $this->assertCount(1, $component->get('maddeler'));
        $this->assertSame('acik', $component->get('maddeler')[0]['durum']);

        $component->call('maddeSil', 0);
        $this->assertCount(0, $component->get('maddeler'));
    }

    public function test_madde_eklenirken_fotograf_yuklenip_kaydedilir(): void
    {
        Storage::fake('public');
        $firma = Firma::factory()->for($this->uzman)->create();

        $component = Livewire::test(DofSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('yeniTespit', 'Kaygan zemin')
            ->set('yeniFoto', UploadedFile::fake()->image('kanit.jpg'))
            ->call('maddeEkle');

        $madde = $component->get('maddeler')[0];
        $this->assertNotNull($madde['foto_yolu']);
        Storage::disk('public')->assertExists($madde['foto_yolu']);
        $this->assertNull($component->get('yeniFoto'));
    }

    public function test_fotografli_dof_pdfinde_kanit_sayfasi_olusur(): void
    {
        Storage::fake('public');
        $yol = UploadedFile::fake()->image('kanit.jpg')->store('dof-foto', 'public');

        $firma = Firma::factory()->for($this->uzman)->create();
        $rapor = DofRaporu::create([
            'firma_id' => $firma->id,
            'maddeler' => [['tespit' => 'Kaygan zemin', 'oncelik' => 'orta', 'durum' => 'acik', 'foto_yolu' => $yol]],
        ]);

        $html = view('pdf.dof-raporu', ['rapor' => $rapor, 'firma' => $firma])->render();

        $this->assertStringContainsString('FOTOĞRAF KANITI', $html);
        $this->assertStringContainsString($yol, $html);
    }

    public function test_14_fotografli_dof_pdfinde_fotograflar_2_sayfaya_sigdirilir(): void
    {
        Storage::fake('public');
        $yol = UploadedFile::fake()->image('kanit.jpg', 600, 800)->store('dof-foto', 'public');

        $maddeler = [];
        for ($i = 1; $i <= 14; $i++) {
            $maddeler[] = [
                'tespit' => "Madde {$i} — Dış cephe iskelesinde korkuluk ve platform eksikliği tespit edilmiştir.",
                'oncelik' => 'kritik',
                'durum' => 'acik',
                'foto_yolu' => $yol,
            ];
        }

        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Örnek Şantiye A.Ş.']);
        $rapor = DofRaporu::create(['firma_id' => $firma->id, 'maddeler' => $maddeler]);

        $html = view('pdf.dof-raporu', ['rapor' => $rapor, 'firma' => $firma])->render();

        $this->assertSame(2, substr_count($html, 'class="foto-sayfa"'));
        $this->assertStringContainsString('FOTOĞRAF KANITLARI (1 / 2) · Toplam 14 Fotoğraf', $html);
        $this->assertStringContainsString('FOTOĞRAF KANITLARI (2 / 2) · Toplam 14 Fotoğraf', $html);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4', 'landscape');
        $pdf->render();
        // 2 tablo sayfası + 2 fotoğraf kanıt sayfası = en fazla 4 sayfa (eskiden 16 sayfaydı)
        $this->assertLessThanOrEqual(4, $pdf->getDomPDF()->getCanvas()->get_page_count());
    }

    public function test_17_maddeli_dof_pdfinde_imza_tek_basina_bos_sayfaya_dusmez(): void
    {
        Storage::fake('public');
        $yol = UploadedFile::fake()->image('kanit.jpg', 450, 600)->store('dof-foto', 'public');

        $maddeler = [];
        for ($i = 1; $i <= 17; $i++) {
            $maddeler[] = [
                'tespit' => "Madde {$i} — Dış cephe iskelesinin çalışma platformlarında yürüyüş kalasları tek sıra döşenmiş olup dış kenarlarda korkuluk ve topukluk eksiktir.",
                'oncelik' => 'kritik',
                'oneri' => 'Platform genişliği standartlara uygun şekilde tamamlanmalı ve tüm katlara korkuluk/topukluk monte edilmelidir.',
                'durum' => 'acik',
                'foto_yolu' => $yol,
            ];
        }

        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Örnek Şantiye']);
        $rapor = DofRaporu::create(['firma_id' => $firma->id, 'maddeler' => $maddeler]);

        $html = view('pdf.dof-raporu', ['rapor' => $rapor, 'firma' => $firma])->render();
        $this->assertStringContainsString('class="son-blok"', $html);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4', 'landscape');
        $pdf->render();
        // 2 tablo+imza sayfası + 3 fotoğraf sayfası (17 fotoğraf) = en fazla 5 sayfa (imza ayrı sayfaya taşmaz)
        $this->assertLessThanOrEqual(5, $pdf->getDomPDF()->getCanvas()->get_page_count());
    }

    public function test_dof_pdf_madde_tablosunda_satir_ici_foto_gosterilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $rapor = DofRaporu::create([
            'firma_id' => $firma->id,
            'maddeler' => [['tespit' => 'Kaygan zemin', 'oncelik' => 'orta', 'durum' => 'acik', 'foto_yolu' => 'dof-foto/kanit.jpg']],
        ]);

        // Yalnız diskte gerçekten bulunan foto basılır (02.11.2026); yoksa "Görsel yok".
        $html = view('pdf.dof-raporu', ['rapor' => $rapor, 'firma' => $firma])->render();
        $this->assertStringNotContainsString('class="satir-foto"', $html);
        $this->assertStringContainsString('Görsel yok', $html);

        $yol = storage_path('app/public/dof-foto/kanit.jpg');
        @mkdir(dirname($yol), 0777, true);
        $varmiydi = is_file($yol);
        if (! $varmiydi) {
            imagejpeg(imagecreatetruecolor(4, 4), $yol);
        }
        try {
            $html = view('pdf.dof-raporu', ['rapor' => $rapor, 'firma' => $firma])->render();
            $this->assertStringContainsString('class="satir-foto"', $html);
        } finally {
            if (! $varmiydi) {
                @unlink($yol);
            }
        }
    }

    public function test_durum_guncellenir_ve_kapali_madde_kilitlenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $component = Livewire::test(DofSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('yeniTespit', 'Test tespit')
            ->call('maddeEkle')
            ->call('durumGuncelle', 0, 'tamamlandi');

        // Kapanış fotoğrafı olmadan tamamlandı yapılamaz
        $this->assertSame('acik', $component->get('maddeler')[0]['durum']);

        // Kapanış fotoğrafı eklendiğinde tamamlandı yapılır ve closed_at + closed_by dolar
        $maddeler = $component->get('maddeler');
        $maddeler[0]['kapatma_foto'] = 'dof-kanit/kanit.jpg';
        $component->set('maddeler', $maddeler)->call('durumGuncelle', 0, 'tamamlandi');

        $son = $component->get('maddeler')[0];
        $this->assertSame('tamamlandi', $son['durum']);
        $this->assertNotEmpty($son['closed_at'] ?? null);
        $this->assertSame($this->uzman->id, $son['closed_by'] ?? null);

        // Kapatıldıktan sonra tekrar açılamaz ve silinemez
        $component->call('durumGuncelle', 0, 'acik');
        $this->assertSame('tamamlandi', $component->get('maddeler')[0]['durum']);
        $component->call('maddeSil', 0);
        $this->assertCount(1, $component->get('maddeler'));
    }

    public function test_ai_onerisi_gecerli_yanit_maddeye_yazilir(): void
    {
        config(['services.gemini.key' => 'test-key']);

        Http::fake([
            '*generativelanguage.googleapis.com*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Kapı önü derhal boşaltılmalı.']]]]],
            ], 200),
        ]);

        $firma = Firma::factory()->for($this->uzman)->create();

        $component = Livewire::test(DofSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('yeniTespit', 'Acil çıkış kapısı önü dolu')
            ->call('aiOnerisiAl');

        $this->assertSame('Kapı önü derhal boşaltılmalı.', $component->get('yeniOneri'));
    }

    public function test_ai_api_anahtari_yokken_pasif(): void
    {
        config(['services.gemini.key' => null]);

        $this->assertFalse(GeminiOneriDanismani::aktifMi());
    }

    public function test_pdf_aksiyonu_kayit_olusturur_ve_kase_snapshotlanir(): void
    {
        $igu = IsgProfesyoneli::factory()->for($this->uzman)->create(['kase_gorseli' => 'isg-profesyonel-kase/x.png']);
        $firma = Firma::factory()->for($this->uzman)->create(['igu_id' => $igu->id]);

        Livewire::test(DofSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('yeniTespit', 'Test tespit')
            ->call('maddeEkle')
            ->callAction('pdf');

        $rapor = DofRaporu::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('isg-profesyonel-kase/x.png', $rapor->gozetim_yapan_kase);
        $this->assertCount(1, $rapor->maddeler);
        $this->assertStringStartsWith('DOF-'.now()->year.'-', $rapor->belge_no);
    }

    public function test_madde_olmadan_kaydedilemez(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(DofSayfasi::class)
            ->set('firmaId', $firma->id)
            ->callAction('pdf');

        $this->assertDatabaseCount('dof_raporlari', 0);
    }

    public function test_pdf_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $rapor = DofRaporu::create([
            'firma_id' => $firma->id,
            'maddeler' => [['tespit' => 'Test', 'oncelik' => 'orta', 'oneri' => null, 'sorumlu' => null, 'termin' => null, 'durum' => 'acik']],
        ]);

        $yanit = DofRaporuUretici::pdf($rapor);

        $this->assertInstanceOf(StreamedResponse::class, $yanit);
        ob_start();
        $yanit->sendContent();
        $icerik = ob_get_clean();
        $this->assertStringStartsWith('%PDF', $icerik);
    }

    public function test_gecmis_kayit_silinir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $rapor = DofRaporu::create(['firma_id' => $firma->id, 'maddeler' => []]);

        Livewire::test(DofSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('gecmisSil', $rapor->id);

        $this->assertDatabaseMissing('dof_raporlari', ['id' => $rapor->id]);
    }

    public function test_takip_ozeti_tum_firmalarin_maddelerini_sayar(): void
    {
        $firma1 = Firma::factory()->for($this->uzman)->create();
        $firma2 = Firma::factory()->for($this->uzman)->create();

        DofRaporu::create(['firma_id' => $firma1->id, 'maddeler' => [
            ['tespit' => 'A', 'oncelik' => 'kritik', 'durum' => 'acik'],
            ['tespit' => 'B', 'oncelik' => 'orta', 'durum' => 'tamamlandi'],
        ]]);
        DofRaporu::create(['firma_id' => $firma2->id, 'maddeler' => [
            ['tespit' => 'C', 'oncelik' => 'yuksek', 'durum' => 'devam_ediyor'],
        ]]);

        $ozet = Livewire::test(DofSayfasi::class)->instance()->takipOzeti();

        $this->assertSame(2, $ozet['toplam_dof']);
        $this->assertSame(2, $ozet['acik_madde']);
        $this->assertSame(1, $ozet['kapanmis_madde']);
        $this->assertEquals(33, $ozet['kapatma_orani']);
    }

    public function test_madde_kapat_durumu_tamamlandi_yapar_fotograf_ve_arsiv_sekmesi_calisir(): void
    {
        Storage::fake('public');
        $firma = Firma::factory()->for($this->uzman)->create();
        $rapor = DofRaporu::create(['firma_id' => $firma->id, 'maddeler' => [
            ['tespit' => 'Test tespit', 'oncelik' => 'orta', 'durum' => 'acik'],
        ]]);

        $sayfa = Livewire::test(DofSayfasi::class)
            ->set("kapatmaNotlari.{$rapor->id}-0", 'Düzeltildi, kontrol edildi.');

        // Kapanış fotoğrafı olmadan kapanmaz
        $sayfa->call('maddeKapat', $rapor->id, 0);
        $this->assertSame('acik', $rapor->fresh()->maddeler[0]['durum']);

        // Kapanış fotoğrafıyla kapanır ve closed_at + closed_by kaydedilir
        $sayfa->set("kapatmaFotolari.{$rapor->id}-0", UploadedFile::fake()->image('dof-kapanis.jpg'))
            ->call('maddeKapat', $rapor->id, 0);

        $rapor->refresh();
        $this->assertSame('tamamlandi', $rapor->maddeler[0]['durum']);
        $this->assertSame('Düzeltildi, kontrol edildi.', $rapor->maddeler[0]['kapatma_notu']);
        $this->assertNotNull($rapor->maddeler[0]['kapatma_tarihi']);
        $this->assertNotNull($rapor->maddeler[0]['closed_at']);
        $this->assertSame($this->uzman->id, $rapor->maddeler[0]['closed_by']);
        $this->assertNotEmpty($rapor->maddeler[0]['kapatma_foto']);

        // Kapatılanlar (Arşiv) sekmesinde görünür ve PDF İndir sunar
        $sayfa->call('takipSekmeSec', 'kapali')
            ->assertSee('Kapatılanlar (Arşiv)')
            ->assertSee('Test tespit')
            ->assertSee('PDF İndir');
    }

    public function test_baska_uzmanin_dof_raporunu_kapatamaz(): void
    {
        // Md.6 (Kullanıcı Yönetimi) sonrası "sahip" tüm firmaları görür — izolasyonu
        // test etmek için burada kasıtlı ->kisitli() (sahip olmayan) kullanıcı gerekiyor;
        // sayfaya girebilmesi için de 'dof-olustur' yetkisi tanımlanıyor.
        $kisitli = User::factory()->kisitli()->create();
        $kisitli->sayfaYetkileri()->create(['sayfa_anahtari' => 'dof-olustur']);
        $this->actingAs($kisitli);

        $baskaFirma = Firma::factory()->create();
        $rapor = DofRaporu::create(['firma_id' => $baskaFirma->id, 'maddeler' => [
            ['tespit' => 'X', 'oncelik' => 'orta', 'durum' => 'acik'],
        ]]);

        Livewire::test(DofSayfasi::class)->call('maddeKapat', $rapor->id, 0);

        $rapor->refresh();
        $this->assertSame('acik', $rapor->maddeler[0]['durum']);
    }

    public function test_acik_maddeler_oncelik_ve_arama_ile_filtrelenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Filtre Firması']);
        DofRaporu::create(['firma_id' => $firma->id, 'maddeler' => [
            ['tespit' => 'Yangın söndürücü eksik', 'oncelik' => 'kritik', 'durum' => 'acik'],
            ['tespit' => 'Merdiven aydınlatması', 'oncelik' => 'dusuk', 'durum' => 'acik'],
        ]]);

        $component = Livewire::test(DofSayfasi::class)->set('takipOncelikFiltre', 'kritik');
        $this->assertCount(1, $component->instance()->acikMaddelerFiltreli());

        $component->set('takipOncelikFiltre', '')->set('takipArama', 'merdiven');
        $this->assertCount(1, $component->instance()->acikMaddelerFiltreli());
    }

    public function test_baska_uzmanin_firmasi_secilemez(): void
    {
        // Md.6 (Kullanıcı Yönetimi) sonrası "sahip" tüm firmaları görür — izolasyonu
        // test etmek için burada kasıtlı ->kisitli() (sahip olmayan) kullanıcı gerekiyor;
        // sayfaya girebilmesi için de 'dof-olustur' yetkisi tanımlanıyor.
        $kisitli = User::factory()->kisitli()->create();
        $kisitli->sayfaYetkileri()->create(['sayfa_anahtari' => 'dof-olustur']);
        $this->actingAs($kisitli);

        $baskaUzman = User::factory()->create();
        $baskaFirma = Firma::factory()->for($baskaUzman)->create();

        $firmalar = Livewire::test(DofSayfasi::class)->instance()->firmalar();

        $this->assertArrayNotHasKey($baskaFirma->id, $firmalar);
    }
}
