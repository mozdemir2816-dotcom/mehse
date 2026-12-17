<?php

namespace Tests\Feature;

use App\Filament\Pages\IsIzinFormu as IsIzinFormuSayfasi;
use App\Filament\Pages\MuayeneFormu as MuayeneFormuSayfasi;
use App\Models\Calisan;
use App\Models\DofRaporu;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsgProfesyoneli;
use App\Models\IsIzinFormu;
use App\Models\IsKazasiRaporu;
use App\Models\MuayeneFormu;
use App\Models\OrtamOlcumu;
use App\Models\RamakKalaBildirimi;
use App\Models\SahaBulgusu;
use App\Models\Teblig;
use App\Models\TebligLogu;
use App\Models\User;
use App\Support\BulguHavuzu;
use App\Support\Firma6331SureUyarilari;
use App\Support\IsKazasiRaporuUretici;
use App\Support\TopluTespitDofUretici;
use App\Support\YillikDegerlendirmeVerisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class Faz1KritikGuclendirmeTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');

        $this->uzman = User::factory()->create(['rol' => 'sahip', 'name' => 'A Sınıfı İGU']);
        $this->actingAs($this->uzman);

        $igu = IsgProfesyoneli::factory()->for($this->uzman)->create([
            'ad_soyad' => 'Murat Uzman',
            'sertifika_no' => 'IGU-A-778899',
        ]);

        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Faz1 Test Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 30,
            'igu_id' => $igu->id,
        ]);
    }

    public function test_1_hekim_kanaat_pdf_gercek_sutunlari_ve_ozel_grup_periyodunu_basar(): void
    {
        $genc = Calisan::factory()->for($this->firma)->create([
            'ad_soyad' => 'Genç Çalışan',
            'dogum_tarihi' => now()->subYears(17)->toDateString(),
            'ozel_durum' => 'Genç işçi (<18)',
        ]);

        $form = MuayeneFormu::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $genc->id,
            'calisan_ad_soyad' => $genc->ad_soyad,
            'calisan_gorevi' => 'Montaj',
            'muayene_turu' => 'periyodik',
            'muayene_tarihi' => '2026-06-01',
            'sonuc_kanaati' => 'sartli_uygun',
            'sart_aciklamasi' => 'Ağır yük kaldırmaması şartıyla uygundur.',
            'onerilen_kontrol_tarihi' => '2026-12-01',
        ]);

        $html = view('pdf.hekim-kanaat', ['form' => $form->fresh('calisan'), 'firma' => $this->firma, 'imzali' => false])->render();
        $this->assertStringContainsString('☒ <strong>Montaj</strong> işinde KOŞULLU OLARAK', $html);
        $this->assertStringContainsString('Ağır yük kaldırmaması şartıyla uygundur.', $html);
        $this->assertStringContainsString('01.12.2026 (6 ay', $html);

        // MuayeneFormu sayfasında kontrolTarihiOner() 17 yaş için +6 ay önerir
        $lw = Livewire::test(MuayeneFormuSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('calisanHizliSecId', $genc->id)
            ->set('muayeneTarihi', '2026-06-01')
            ->call('kontrolTarihiOner');
        $this->assertSame('2026-12-01', $lw->get('onerilenKontrolTarihi'));
    }

    public function test_2_isveren_dashboard_6331_uyarilari_gercek_egitim_ve_ekipman_tablolarini_okur(): void
    {
        // Süresi dolmuş iş ekipmanı (is_ekipmanlari)
        IsEkipmani::create([
            'firma_id' => $this->firma->id,
            'ekipman_adi' => 'Tavan Vinci #1',
            'kategori' => 'kaldirma',
            'muayene_periyodu_ay' => 12,
            'son_muayene_tarihi' => now()->subMonths(14)->toDateString(),
            'sonraki_vize_tarihi' => now()->subMonths(2)->toDateString(),
            'aktif' => true,
        ]);

        // Süresi dolmuş temel eğitimi olan çalışan (Çok Tehlikeli: 1 yıl)
        $calisan = Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Ali Yılmaz', 'tc' => '12345678901', 'aktif' => true]);
        EgitimKatilim::create([
            'firma_id' => $this->firma->id,
            'baslik_anahtari' => 'genel',
            'belge_tarihi' => now()->subMonths(15)->toDateString(),
            'katilimcilar' => [['ad_soyad' => $calisan->ad_soyad, 'tc' => $calisan->tc, 'katildi' => true]],
        ]);

        $uyarilar = collect(Firma6331SureUyarilari::hesapla($this->firma));
        $this->assertTrue($uyarilar->contains(fn ($u) => str_contains($u['baslik'], 'Ekipman') && $u['seviye'] === 'kirmizi'));
        $this->assertTrue($uyarilar->contains(fn ($u) => str_contains($u['baslik'], 'İSG Eğitim Süresi Dolan') && $u['seviye'] === 'kirmizi'));
    }

    public function test_3_ptw_loto_kilidi_kontroller_kaydi_kalibrasyon_ve_kapali_silme_engeli(): void
    {
        $lotoForm = IsIzinFormu::create([
            'firma_id' => $this->firma->id,
            'izin_turleri' => ['loto'],
            'calisma_alani' => 'Trafo Odası',
            'durum' => 'onay_bekliyor',
            'kontroller' => array_map(fn () => 'uygun', config('isg.is_izin.operasyon_kontrolleri')),
        ]);

        $this->assertTrue($lotoForm->lotoGerekliMi());
        $this->assertNotNull($lotoForm->lotoEngeli());

        // Kontroller modalından LOTO kilit no + gaz kalibrasyonu kaydedilir
        Livewire::test(IsIzinFormuSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->call('islemBaslat', $lotoForm->id, 'kontroller')
            ->set('islemOlcum.loto_kilit_no', 'LOTO-42')
            ->set('islemOlcum.loto_cihaz', 'Ana Şalter #3')
            ->call('islemiUygula');

        $lotoForm->refresh();
        $this->assertNull($lotoForm->lotoEngeli());
        $this->assertSame('LOTO-42', $lotoForm->olcumVerileri()['loto_kilit_no'] ?? null);

        // Kapatılmış PTW silinemez
        $lotoForm->update(['durum' => 'kapatildi']);
        Livewire::test(IsIzinFormuSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->call('gecmisSil', $lotoForm->id);
        $this->assertDatabaseHas('is_izin_formlari', ['id' => $lotoForm->id]);

        // PDF'te gaz_kalibrasyon ve ekip sorumlusu basılır
        $gazForm = IsIzinFormu::create([
            'firma_id' => $this->firma->id,
            'izin_turleri' => ['kapali_alan'],
            'calisanlar' => [['ad_soyad' => 'Kemal Usta', 'gorev' => 'Formen']],
            'kontroller' => ['_olcum' => ['gaz_o2' => '20.9', 'gaz_lel' => '0', 'gaz_kalibrasyon' => '2026-11-15']],
        ]);
        $pdfHtml = view('pdf.is-izin-formu', ['form' => $gazForm, 'firma' => $this->firma])->render();
        $this->assertStringContainsString('Kalibrasyon: 2026-11-15', $pdfHtml);
        $this->assertStringContainsString('Kemal Usta', $pdfHtml);
    }

    public function test_4_toplu_dof_pdf_private_local_disk_kanitini_ve_bulgu_havuzunu_okur(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Storage::disk('local')->put('dof-kanit-ozel/test-kanit.png', $png);
        Storage::disk('public')->put('saha-bulgulari/tespit.png', $png);

        $bulgu = SahaBulgusu::create([
            'firma_id' => $this->firma->id,
            'uygunsuzluk' => 'Pano kapağı açık bırakılmış',
            'bolum' => 'Üretim',
            'oncelik' => 'kritik',
            'fotograflar' => ['saha-bulgulari/tespit.png'],
            'durum' => 'kapandi',
            'kapanis_tarihi' => today(),
            'kapanis_notu' => 'Kilitli pano kapağı takıldı',
            'employer_proof_photo_path' => 'dof-kanit-ozel/test-kanit.png',
            'closed_at' => now(),
            'closed_by' => $this->uzman->id,
            'closed_by_name' => $this->uzman->name,
        ]);

        $dof = DofRaporu::create([
            'firma_id' => $this->firma->id,
            'rapor_tarihi' => today(),
            'maddeler' => [[
                'bulgu_id' => $bulgu->id,
                'tespit' => $bulgu->uygunsuzluk,
                'durum' => 'acik',
                'oncelik' => 'kritik',
                'foto_yolu' => 'saha-bulgulari/tespit.png',
            ]],
        ]);

        BulguHavuzu::dofaYansit($bulgu);
        $dof->refresh();
        $this->assertSame('dof-kanit-ozel/test-kanit.png', $dof->maddeler[0]['kapatma_foto'] ?? null);

        $veri = TopluTespitDofUretici::veriHazirla($this->firma, ['durum' => 'tumu']);
        $this->assertNotEmpty($veri['fotograflar']);
        // DÖF PDF çıktısında da private local disk kapanış kanıtı (SONRASI) görünür
        $dofPdfHtml = view('pdf.dof-raporu', ['rapor' => $dof->fresh(), 'firma' => $this->firma])->render();
        $this->assertStringContainsString('SONRASI / KAPANIŞ KANITI', $dofPdfHtml);
    }

    public function test_5_teblig_email_failed_etiketi_igu_sertifika_no_ve_sgk_resmi_tatil(): void
    {
        $teblig = Teblig::create([
            'company_id' => $this->firma->id,
            'sender_user_id' => $this->uzman->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Test Tebliği',
            'content' => 'İçerik',
            'status' => 'SENT',
            'sent_at' => now(),
            'content_hash' => hash('sha256', 'test'),
        ]);

        $logFailed = TebligLogu::create([
            'teblig_id' => $teblig->id,
            'event_type' => 'EMAIL_FAILED',
            'metadata' => ['delivered' => false, 'error' => 'SMTP timeout'],
            'created_at' => now(),
        ]);
        $logLegacy = TebligLogu::create([
            'teblig_id' => $teblig->id,
            'event_type' => 'EMAIL_DELIVERED',
            'metadata' => ['delivered' => false],
            'created_at' => now(),
        ]);

        $this->assertSame('E-posta Bildirimi İletilemedi (Hata)', $logFailed->olayEtiketi());
        $this->assertSame('E-posta Bildirimi İletilemedi (Hata)', $logLegacy->olayEtiketi());

        $pdfHtml = view('pdf.teblig-ispat-belgesi', [
            'teblig' => $teblig->load(['firma.igu', 'gonderen', 'ekler', 'loglar']),
            'firma' => $this->firma->load('igu'),
            'butunlukGecerli' => true,
        ])->render();
        $this->assertStringContainsString('IGU-A-778899', $pdfHtml);
        $this->assertStringNotContainsString('E-posta Bildirimi İletildi', $pdfHtml);

        // 27 Ekim 2026 Salı kazası: 28 Çarşamba (1), 29 Ekim Cumhuriyet Bayramı (atla!), 30 Cuma (2), 31-1 haftasonu, 2 Kasım Pazartesi (3)
        $sonGun = IsKazasiRaporuUretici::sgkSonBildirimTarihi(Carbon::parse('2026-10-27'));
        $this->assertSame('2026-11-02', $sonGun?->toDateString());
    }

    public function test_6_ortam_olcumu_aydinlatma_alt_sinir_ve_titresim_eylem_degerleri(): void
    {
        // Aydınlatma: 500 lüks alt sınırın altında (180 lüks) → asim!
        $this->assertSame('asim', OrtamOlcumu::otomatikSonuc('180', '500', 'lüks', 'Aydınlatma'));
        $this->assertSame('uygun', OrtamOlcumu::otomatikSonuc('650', '500', 'lüks', 'Aydınlatma'));

        // Titreşim: El-Kol 3,0 m/s² ≥ 2,5 eylem değeri → sinir! Tüm Vücut 0,7 m/s² ≥ 0,5 eylem değeri → sinir!
        $this->assertSame('sinir', OrtamOlcumu::otomatikSonuc('3.0', '5', 'm/s²', 'El-Kol Titreşim'));
        $this->assertSame('sinir', OrtamOlcumu::otomatikSonuc('0.7', '1.15', 'm/s²', 'Tüm Vücut Titreşim'));
        $this->assertSame('asim', OrtamOlcumu::otomatikSonuc('5.4', '5', 'm/s²', 'El-Kol Titreşim'));
    }

    public function test_7_ydr_is_kazasi_raporu_ve_qr_ramak_kala_verilerini_dahil_eder(): void
    {
        IsKazasiRaporu::create([
            'firma_id' => $this->firma->id,
            'kaza_tarihi' => '2026-05-10',
            'calisan_ad_soyad' => 'Hasan Demir',
            'kayip_gun_sayisi' => 6,
            'sgk_bildirimi_yapildi' => true,
            'kok_neden_ozeti' => 'Koruyucu kapak iptal edilmiş',
        ]);

        RamakKalaBildirimi::create([
            'company_id' => $this->firma->id,
            'bolum' => 'Depo',
            'tur' => 'ramak_kala',
            'aciklama' => 'Forklift kör noktada ani fren yaptı',
            'status' => RamakKalaBildirimi::STATUS_NEW,
            'created_at' => Carbon::parse('2026-06-15 10:00:00'),
        ]);

        $satirlar = collect(YillikDegerlendirmeVerisi::planiDoldur($this->firma, 2026, [])['satirlar'])->keyBy('anahtar');
        $this->assertStringContainsString('İş kazası: 1', $satirlar['is_kazasi']['sonuc']);
        $this->assertStringContainsString('kayıp iş günü: 6', $satirlar['is_kazasi']['sonuc']);
        $this->assertStringContainsString('1 ramak kala/tehlike bildirimi', $satirlar['ramak_kala']['sonuc']);
        $this->assertStringContainsString('QR: 1', $satirlar['ramak_kala']['sonuc']);
        $this->assertStringContainsString('İş kazası: 1; ramak kala: 1; kayıp iş günü: 6', $satirlar['genel_2']['sonuc']);
    }
}
