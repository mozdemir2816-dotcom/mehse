<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriEvraklari;
use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\QrBildirimNoktalari;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\QrBildirimNoktasi;
use App\Models\RamakKalaBildirimi;
use App\Models\User;
use App\Support\DofRaporuUretici;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class RamakKalaDofDonusumTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    private IsyeriHesabi $isyeriHesap;

    private QrBildirimNoktasi $qrNoktasi;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Mail::fake();

        $this->uzman = User::factory()->create([
            'name' => 'Mehmet Özdemir',
            'email' => 'uzman@mehse.test',
            'sertifika_no' => 'IGU-A-12345',
        ]);

        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Ege Makina İmalat A.Ş.',
            'eposta' => 'isveren@egemakina.test',
            'isveren_ad' => 'Ali Yılmaz',
            'aktif' => true,
        ]);

        $this->isyeriHesap = IsyeriHesabi::firmaIcin($this->firma);

        $this->qrNoktasi = QrBildirimNoktasi::create([
            'firma_id' => $this->firma->id,
            'bolum' => 'CNC Torna Hattı',
            'aciklama' => '2. koridor elektrik panosu yanı',
            'aktif' => true,
            'created_by' => $this->uzman->id,
        ]);
    }

    private function ornekQrBildirimGonder(bool $fotolu = true): RamakKalaBildirimi
    {
        $payload = [
            'bildirim_turu' => 'tehlikeli_durum',
            'aciliyet' => 'kritik',
            'aciklama' => 'Forklift geçiş güzergâhında yüksek gerilim kablosu koruyucusuz şekilde açıkta duruyor.',
            'anonim' => '1',
        ];

        if ($fotolu) {
            $payload['foto'] = UploadedFile::fake()->image('kablo-tehlikesi.jpg', 320, 240);
        }

        $this->withServerVariables(['HTTP_CF_CONNECTING_IP' => '185.90.10.21'])
            ->post(route('qr.bildir.kaydet', ['token' => $this->qrNoktasi->token]), $payload)
            ->assertRedirect(route('qr.bildir.goster', ['token' => $this->qrNoktasi->token]));

        return RamakKalaBildirimi::query()->latest('id')->firstOrFail();
    }

    public function test_qr_ramak_kala_modal_ile_resmi_dofa_donusturulur_ve_detay_sayfasina_yonlendirir(): void
    {
        $bildirim = $this->ornekQrBildirimGonder(fotolu: true);
        $this->assertSame(RamakKalaBildirimi::STATUS_NEW, $bildirim->status);
        $this->assertNull($bildirim->dof_id);

        $this->actingAs($this->uzman);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $termin = now()->addDays(10)->toDateString();

        $ekran = Livewire::test(QrBildirimNoktalari::class)
            ->set('firmaId', $this->firma->id)
            ->assertSee($bildirim->takip_no)
            ->assertSee("Resmi DÖF'e Dönüştür", escape: false)
            ->callAction('dofeDonustur', data: [
                'termin' => $termin,
                'oncelik' => 'kritik',
                'sorumlu' => 'Bakım Şefi Hasan Kaya',
            ], arguments: [
                'id' => $bildirim->id,
            ]);

        $dof = DofRaporu::sole();
        $this->assertSame($this->firma->id, $dof->firma_id);
        $this->assertSame($bildirim->id, $dof->source_near_miss_id);
        $this->assertSame('OPEN', $dof->status);
        $this->assertSame($this->uzman->id, $dof->created_by);
        $this->assertSame('Bakım Şefi Hasan Kaya', $dof->sorumlu_kisi);
        $this->assertStringContainsString('CNC Torna Hattı', (string) $dof->alan_bolge);
        $this->assertStringContainsString('yüksek gerilim kablosu', (string) ($dof->maddeler[0]['tespit'] ?? ''));
        $this->assertSame($termin, $dof->maddeler[0]['termin'] ?? null);
        $this->assertSame('kritik', $dof->maddeler[0]['oncelik'] ?? null);
        $this->assertSame('acik', $dof->maddeler[0]['durum'] ?? null);

        // Yeni DÖF detay sayfasına yönlendirilmiş olmalı
        $ekran->assertRedirect(DofOlustur::getUrl(['firma' => $this->firma->id, 'kayit' => $dof->id]));

        // Orijinal Ramak Kala kaydı CONVERTED_TO_DOF + dof_id ile izlenebilir kalmalı
        $bildirim->refresh();
        $this->assertSame(RamakKalaBildirimi::STATUS_CONVERTED_TO_DOF, $bildirim->status);
        $this->assertSame($dof->id, $bildirim->dof_id);
        $this->assertSame($this->uzman->id, $bildirim->converted_by);
        $this->assertNotNull($bildirim->converted_at);

        // Dönüştürülmüş kayıtta buton kalkıp "İlgili DÖF'ü Görüntüle (#DOF-No)" görünmeli
        Livewire::test(QrBildirimNoktalari::class)
            ->set('firmaId', $this->firma->id)
            ->assertSee("İlgili DÖF'ü Görüntüle (#{$dof->belge_no})", escape: false)
            ->assertDontSee("Resmi DÖF'e Dönüştür", escape: false);

        // Yönlendirilen DÖF detay sayfası (?firma=...&kayit=...) doğrudan o kaydı açmalı
        Livewire::withQueryParams(['firma' => $this->firma->id, 'kayit' => $dof->id])
            ->test(DofOlustur::class)
            ->assertSet('kayitNo', $dof->belge_no)
            ->assertSet('sorumluKisi', 'Bakım Şefi Hasan Kaya')
            ->assertSee($dof->belge_no)
            ->assertSee('yüksek gerilim kablosu');
    }

    /** Kontrol 1: Mükerrer Kayıt Testi */
    public function test_mukerrer_kayit_testi_ayni_bildirim_iki_kez_donusturulemez(): void
    {
        $bildirim = $this->ornekQrBildirimGonder(fotolu: false);

        $this->actingAs($this->uzman, 'web');

        $payload = [
            'termin' => now()->addDays(5)->toDateString(),
            'oncelik' => 'yuksek',
            'sorumlu' => 'Üretim Sorumlusu',
        ];

        // 1. tıklama / istek → 201 Created ve 1 adet DÖF
        $ilk = $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), $payload)
            ->assertCreated()
            ->assertJsonStructure(['dof_id', 'belge_no', 'redirect_url']);

        // 2. arka arkaya tıklama / istek → 409 Conflict ve yeni DÖF açılmaz
        $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), $payload)
            ->assertStatus(409);

        // Arayüz aksiyonu ile zorlama çağrı da ikinci DÖF açmaz
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(QrBildirimNoktalari::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('dofeDonustur', data: $payload, arguments: ['id' => $bildirim->id]);

        $this->assertSame(1, DofRaporu::count());
        $this->assertSame($ilk->json('dof_id'), $bildirim->fresh()->dof_id);
    }

    /** Kontrol 2: Fotoğraf Bağımsızlığı + DÖF PDF Çıktısı */
    public function test_fotograf_bagimsizligi_orijinal_arsivde_kalir_kopya_dof_pdfinde_gorunur(): void
    {
        $bildirim = $this->ornekQrBildirimGonder(fotolu: true);
        $orijinalYol = (string) $bildirim->foto_yolu;

        $this->assertNotSame('', $orijinalYol);
        Storage::disk('public')->assertExists($orijinalYol);
        $orijinalIcerik = Storage::disk('public')->get($orijinalYol);

        $this->actingAs($this->uzman, 'web');
        $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), [
            'termin' => now()->addDays(7)->toDateString(),
            'oncelik' => 'kritik',
            'sorumlu' => 'Elektrik Bakım Ekibi',
        ])->assertCreated();

        $dof = DofRaporu::sole();
        $dofFotoYolu = (string) ($dof->maddeler[0]['foto_yolu'] ?? '');

        // Farklı, bağımsız klasörde kopyalanmış olmalı; orijinal fotoğraf arşivde dokunulmadan durmalı
        $this->assertStringStartsWith('dof-foto/rk-'.$bildirim->id.'-', $dofFotoYolu);
        $this->assertNotSame($orijinalYol, $dofFotoYolu);
        Storage::disk('public')->assertExists($orijinalYol);
        Storage::disk('public')->assertExists($dofFotoYolu);
        $this->assertSame($orijinalIcerik, Storage::disk('public')->get($dofFotoYolu));
        $this->assertSame($orijinalYol, $bildirim->fresh()->foto_yolu);

        // DÖF PDF görünümü kopyalanmış fotoğrafı sorunsuz görür ve "FOTOĞRAF KANITLARI" bloğunu basar
        $html = view('pdf.dof-raporu', [
            'imzali' => true,
            'rapor' => $dof->fresh('firma'),
            'firma' => $this->firma,
        ])->render();

        $this->assertStringContainsString('FOTOĞRAF KANITLARI', $html);
        $this->assertStringContainsString('satir-foto', $html);
        $this->assertStringNotContainsString('Görsel yok', $html);

        // Gerçek DomPDF motoru geçerli PDF baytları üretir
        $yanit = DofRaporuUretici::pdf($dof->fresh('firma'));
        ob_start();
        $yanit->sendContent();
        $pdfBayt = ob_get_clean();

        $this->assertIsString($pdfBayt);
        $this->assertStringStartsWith('%PDF-', $pdfBayt);
        $this->assertGreaterThan(4000, strlen($pdfBayt));
    }

    /** Kontrol 3: Yetki Sınırı (İşveren ve Atanmamış Uzman → 403 Forbidden; Atanan Uzman → 201 Created) */
    public function test_yetki_siniri_isveren_ve_atanmamis_uzman_donusturemez_atanan_uzman_donusturebilir(): void
    {
        $bildirim = $this->ornekQrBildirimGonder(fotolu: false);

        $payload = [
            'termin' => now()->addDays(7)->toDateString(),
            'oncelik' => 'yuksek',
            'sorumlu' => 'Saha Amiri',
        ];

        // 1) İşveren hesabıyla giriş: evrak/panel ekranında dönüştür butonu görünmez ve endpoint 403 döner
        $this->actingAs($this->isyeriHesap, 'isyeri');
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));

        Livewire::test(IsyeriEvraklari::class)
            ->assertOk()
            ->assertDontSee("Resmi DÖF'e Dönüştür", escape: false);

        $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), $payload)
            ->assertForbidden();

        // İşveren doğrudan admin QR sayfasına da giremez
        $this->get('/admin/qr-bildirim-noktalari')->assertRedirect();

        // 2) Firmaya atanmamış başka bir uzman → 403 Forbidden
        $yetkisizUzman = User::factory()->kisitli()->create([
            'name' => 'Yetkisiz Uzman',
            'email' => 'yetkisiz@mehse.test',
        ]);
        $this->actingAs($yetkisizUzman, 'web');

        $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), $payload)
            ->assertForbidden();

        $this->assertSame(0, DofRaporu::count());
        $this->assertSame(RamakKalaBildirimi::STATUS_NEW, $bildirim->fresh()->status);

        // 3) Firmaya kullanici_firmalar ile atanan uzman → 201 Created
        $atananUzman = User::factory()->kisitli()->create([
            'name' => 'Ayşe Kaya',
            'email' => 'ayse.kaya@mehse.test',
        ]);
        DB::table('kullanici_firmalar')->insert([
            'user_id' => $atananUzman->id,
            'firma_id' => $this->firma->id,
        ]);

        $this->actingAs($atananUzman, 'web');

        $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), $payload)
            ->assertCreated();

        $dof = DofRaporu::sole();
        $this->assertSame($atananUzman->id, $dof->created_by);
        $this->assertSame($bildirim->id, $dof->source_near_miss_id);
        $this->assertSame(RamakKalaBildirimi::STATUS_CONVERTED_TO_DOF, $bildirim->fresh()->status);
    }
}
