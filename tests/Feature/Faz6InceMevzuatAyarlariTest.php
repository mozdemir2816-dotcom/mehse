<?php

namespace Tests\Feature;

use App\Filament\Pages\IsbasiEgitim;
use App\Filament\Pages\KkdTakip;
use App\Filament\Pages\ZiyaretciYonetimi;
use App\Filament\Portal\Pages\EgitimIzle;
use App\Filament\Resources\Calisans\Pages\CreateCalisan;
use App\Filament\Resources\Firmas\Pages\CreateFirma;
use App\Models\Calisan;
use App\Models\EgitimAtamasi;
use App\Models\EgitimDersi;
use App\Models\EgitimPaketi;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\KimyasalUrun;
use App\Models\KkdStokKarti;
use App\Models\KkdTalebi;
use App\Models\KkdZimmet;
use App\Models\OrtamOlcumu;
use App\Models\RamakKalaBildirimi;
use App\Models\RiskDegerlendirmesi;
use App\Models\User;
use App\Models\Ziyaretci;
use App\Policies\TebligPolicy;
use App\Support\KkdStok;
use App\Support\TebligServisi;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class Faz6InceMevzuatAyarlariTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Faz 6 Mevzuat Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 40,
        ]);
    }

    public function test_tc_algoritma_18_yas_alti_cok_tehlikeli_engeli_ve_26_hane_sgk_dogrulamasi(): void
    {
        // 1) Geçersiz kontrol haneli TC reddedilir
        Livewire::test(CreateCalisan::class)
            ->fillForm([
                'firma_id' => $this->firma->id,
                'ad_soyad' => 'Hatalı TC Çalışan',
                'tc' => '11111111111',
            ])
            ->call('create')
            ->assertHasFormErrors(['tc']);

        // 2) Çok tehlikeli sınıfta 18 yaş altı çalışan engellenir (4857 m.85)
        Livewire::test(CreateCalisan::class)
            ->fillForm([
                'firma_id' => $this->firma->id,
                'ad_soyad' => 'Genç Çalışan',
                'tc' => '10000000146',
                'dogum_tarihi' => now()->subYears(17)->toDateString(),
            ])
            ->call('create')
            ->assertHasFormErrors(['dogum_tarihi']);

        // 3) Geçerli TC + 18+ yaş başarıyla kaydedilir
        Livewire::test(CreateCalisan::class)
            ->fillForm([
                'firma_id' => $this->firma->id,
                'ad_soyad' => 'Geçerli Yetişkin',
                'tc' => '10000000146',
                'dogum_tarihi' => now()->subYears(25)->toDateString(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertDatabaseHas('calisanlar', ['tc' => '10000000146']);

        // 4) Firma formunda 26 hane olmayan SGK sicil no reddedilir, 26 hane kabul edilir
        Livewire::test(CreateFirma::class)
            ->fillForm([
                'unvan' => 'Kısa SGK Ltd.',
                'tehlike_sinifi' => 'tehlikeli',
                'sgk_sicil_no' => '1234567890',
            ])
            ->call('create')
            ->assertHasFormErrors(['sgk_sicil_no']);

        Livewire::test(CreateFirma::class)
            ->fillForm([
                'unvan' => 'Tam SGK 26 Hane A.Ş.',
                'tehlike_sinifi' => 'tehlikeli',
                'sgk_sicil_no' => '2 4120 01 01 1234567 034 01 85 000',
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertDatabaseHas('firmalar', ['unvan' => 'Tam SGK 26 Hane A.Ş.']);
    }

    public function test_teblig_manuel_3_kanalli_bildirim_itiraz_bildirimi_ve_acknowledged_kilidi(): void
    {
        Mail::fake();

        $hesap = IsyeriHesabi::create([
            'firma_id' => $this->firma->id,
            'ad_soyad' => 'Ali İşveren',
            'eposta' => 'ali.isveren@faz6.test',
            'telefon' => '05551112233',
            'sifre' => bcrypt('secret123'),
            'aktif' => true,
        ]);

        // 1) Manuel gönderimde işveren hesabına database bildirimi düşer
        $taslak = TebligServisi::taslakOlustur($this->firma, $this->uzman, [
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Yangın Dolabı Eksikliği',
            'content' => '2. kat yangın dolabı hortumu eksik olup ivedilikle tamamlanmalıdır.',
            'receiver_email' => 'ali.isveren@faz6.test',
        ]);
        $teblig = TebligServisi::gonder($taslak, $this->uzman);

        $this->assertSame(1, $hesap->notifications()->count());

        // 2) İtiraz edilince gönderen İSG uzmanına database bildirimi düşer
        TebligServisi::itirazEt($teblig, $hesap, 'Ali İşveren', 'Yangın hortumu dün yenilendi, fatura ektedir.');
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $this->uzman->id,
        ]);

        // 3) ACKNOWLEDGED olmuş tebliğe sonradan itiraz policy ve servis seviyesinde engellenir
        $t2 = TebligServisi::gonder(
            TebligServisi::taslakOlustur($this->firma, $this->uzman, [
                'category' => 'GENEL',
                'title' => 'Genel İSG Tebliği',
                'content' => 'İşyeri genel tertip düzen kontrolü hakkında resmi bildirim.',
            ]),
            $this->uzman,
        );
        TebligServisi::tebellugEt($t2, $hesap, 'Ali İşveren', true);
        $t2->refresh();

        $this->assertFalse((new TebligPolicy)->dispute($hesap, $t2));
        $this->expectException(AuthorizationException::class);
        TebligServisi::itirazEt($t2, $this->uzman, 'Ali İşveren', 'Sonradan vazgeçtim itiraz ediyorum.');
    }

    public function test_rd_revizyon_tetikleyicileri_ve_ortam_olcumu_asbest_toz_yetim_pdf_temizligi(): void
    {
        Storage::fake('local');

        $rdTarih = now()->subDays(10);
        $rd = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'belge_no' => 'RD-2026-601',
            'yontem' => 'matris_5x5',
            'rapor_tarihi' => $rdTarih,
        ]);

        // Yeni QR Ramak Kala, Yeni Kimyasal ve Sınır Değer Aşan Ortam Ölçümü ekle
        RamakKalaBildirimi::create([
            'company_id' => $this->firma->id,
            'bolum' => 'Sevkiyat',
            'bildirim_turu' => 'RAMAK_KALA',
            'aciklama' => 'Forklift kayması yaşandı',
            'status' => 'NEW',
        ]);
        KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Yeni Solvent X',
            'ghs' => ['ghs02'],
            'aktif' => true,
        ]);

        Storage::disk('local')->put('ortam-rapor/test-rapor.pdf', '%PDF-1.4 test');
        $olcum = OrtamOlcumu::create([
            'firma_id' => $this->firma->id,
            'olcumler' => [[
                'parametre' => 'Asbest Lifleri',
                'olcum_tarihi' => now()->subDays(2)->toDateString(),
                'olculen_deger' => '0.25',
                'sinir_deger' => '0.1',
                'birim' => 'lif/cm³',
                'rapor_dosyasi' => 'ortam-rapor/test-rapor.pdf',
            ]],
        ]);

        $gerekceler = implode(' | ', $rd->fresh('firma')->revizyonGerekceleri());
        $this->assertStringContainsString('ramak kala', $gerekceler);
        $this->assertStringContainsString('yeni tehlikeli kimyasal', $gerekceler);
        $this->assertStringContainsString('ortam ölçümü sınır değer aşımı', $gerekceler);

        // Katalogda Asbest (0.1 lif/cm³) ve inert toz (15 / 5 mg/m³) sınır değerleri tanımlı
        $tozKatalog = collect(config('isg.ortam_olcum.katalog.Toz Maruziyeti', []));
        $this->assertTrue($tozKatalog->contains(fn ($k) => str_contains($k['ad'], 'Asbest') && $k['sinir_deger'] === '0.1'));
        $this->assertTrue($tozKatalog->contains(fn ($k) => str_contains($k['ad'], 'Toplam Toz') && $k['sinir_deger'] === '15'));
        $this->assertTrue($tozKatalog->contains(fn ($k) => str_contains($k['ad'], 'Solunabilir Toz') && $k['sinir_deger'] === '5'));

        // OrtamOlcumu silinince local diskteki yetim rapor PDF'i de temizlenir
        $this->assertTrue(Storage::disk('local')->exists('ortam-rapor/test-rapor.pdf'));
        $olcum->delete();
        $this->assertFalse(Storage::disk('local')->exists('ortam-rapor/test-rapor.pdf'));
    }

    public function test_gecikmeli_isbasi_uyarisi_lms_0_sn_engeli_ziyaretci_silme_kilidi_ve_kkd_talep_zimmet(): void
    {
        // 1) İşe giriş tarihinden sonra yapılan işbaşı eğitiminde uyarı bildirimi çıkar
        $calisan = Calisan::factory()->for($this->firma)->create([
            'ad_soyad' => 'Mehmet Yeni',
            'tc' => '10000000146',
            'ise_giris' => now()->subDays(10)->toDateString(),
            'kvkk_onay_at' => now(),
        ]);

        Livewire::test(IsbasiEgitim::class)
            ->set('firmaId', $this->firma->id)
            ->set('calisanAdSoyad', 'Mehmet Yeni')
            ->set('calisanTc', '10000000146')
            ->set('egitimTarihi', now()->toDateString())
            ->set('sureSaat', 2)
            ->callAction('kaydet')
            ->assertNotified('Gecikmeli İşbaşı Eğitimi Uyarısı (6331 m.17/1)');

        // 2) Geçmiş (giriş yapmış) ziyaretçi silinemez, giriş yapmamış planlı ziyaretçi silinebilir
        $girmis = Ziyaretci::create([
            'firma_id' => $this->firma->id,
            'ad_soyad' => 'Giriş Yapmış Ziyaretçi',
            'giris_zamani' => now()->subHour(),
            'gecerlilik_baslangic' => now()->subHour(),
            'gecerlilik_bitis' => now()->addHours(4),
        ]);
        $planli = Ziyaretci::create([
            'firma_id' => $this->firma->id,
            'ad_soyad' => 'Henüz Gelmemiş Ziyaretçi',
            'gecerlilik_baslangic' => now()->addHour(),
            'gecerlilik_bitis' => now()->addHours(5),
        ]);

        Livewire::test(ZiyaretciYonetimi::class)
            ->set('firmaId', $this->firma->id)
            ->call('sil', $girmis->id)
            ->assertNotified('Geçmiş ziyaretçi kaydı silinemez');
        $this->assertDatabaseHas('ziyaretciler', ['id' => $girmis->id]);

        Livewire::test(ZiyaretciYonetimi::class)
            ->set('firmaId', $this->firma->id)
            ->call('sil', $planli->id);
        $this->assertDatabaseMissing('ziyaretciler', ['id' => $planli->id]);

        // 3) KKD talebi 'teslim_edildi' olunca otomatik KkdZimmet oluşur ve stoktan 1 adet düşer
        $kart = KkdStokKarti::create([
            'firma_id' => $this->firma->id,
            'kategori' => 'bas_yuz',
            'tur' => 'Endüstriyel Emniyet Bareti',
            'marka' => '3M',
            'mevcut' => 0,
            'asgari' => 2,
        ]);
        KkdStok::giris($kart, 3, 'İlk stok');

        $talep = KkdTalebi::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $calisan->id,
            'calisan_ad_soyad' => $calisan->ad_soyad,
            'kkd_turu' => 'Endüstriyel Emniyet Bareti',
            'beden' => 'Standart',
            'durum' => 'bekliyor',
        ]);

        Livewire::test(KkdTakip::class)
            ->set('firmaId', $this->firma->id)
            ->call('kkdTalepDurum', $talep->id, 'teslim_edildi');

        $this->assertSame('teslim_edildi', $talep->fresh()->durum);
        $this->assertSame(2, $kart->fresh()->mevcut);
        $this->assertDatabaseHas('kkd_zimmetleri', [
            'firma_id' => $this->firma->id,
            'calisan_id' => $calisan->id,
            'tur' => 'Endüstriyel Emniyet Bareti',
            'kkd_stok_karti_id' => $kart->id,
        ]);

        // 4) YouTube dışı LMS dersinde 0. saniyede 'dersTamamla' engellenir, süre dolunca geçer
        $paket = EgitimPaketi::create([
            'user_id' => $this->uzman->id,
            'ad' => 'Faz 6 Harici Video Paketi',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'video_zorunlu_yuzde' => 80,
            'gecme_puani' => 60,
            'aktif' => true,
        ]);
        $ders = EgitimDersi::create([
            'egitim_paketi_id' => $paket->id,
            'baslik' => 'Harici MP4 Ders',
            'saglayici' => 'harici',
            'video_url' => 'https://example.com/ders.mp4',
            'sure_sn' => 80,
            'sira' => 1,
        ]);
        $atama = EgitimAtamasi::create([
            'egitim_paketi_id' => $paket->id,
            'calisan_id' => $calisan->id,
            'atayan_user_id' => $this->uzman->id,
            'atandi_at' => now(),
            'durum' => 'atandi',
            'son_tarih' => now()->addDays(15),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('portal'));
        $this->actingAs($calisan, 'calisan');

        $ekran = Livewire::test(EgitimIzle::class, ['atama' => $atama->id]);
        $ekran->call('dersTamamla', $ders->id)
            ->assertNotified('Ders süresi henüz dolmadı');
        $this->assertFalse($atama->ilerlemeler()->where('egitim_dersi_id', $ders->id)->where('izlendi', true)->exists());

        $this->travel(45)->seconds();
        $ekran->call('dersTamamla', $ders->id)
            ->assertNotified('Ders izlendi olarak işaretlendi');
        $this->assertTrue($atama->ilerlemeler()->where('egitim_dersi_id', $ders->id)->where('izlendi', true)->exists());
    }
}
