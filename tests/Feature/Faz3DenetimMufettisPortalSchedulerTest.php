<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriDenetimKlasoru;
use App\Filament\Isyeri\Pages\IsyeriEgitimSaglik;
use App\Filament\Isyeri\Pages\IsyeriZorunluPlanlar;
use App\Models\AcilEkip;
use App\Models\ArsivDosya;
use App\Models\EgitimKatilim;
use App\Models\ErisimKaydi;
use App\Models\Firma;
use App\Models\HatirlatmaLogu;
use App\Models\IsgKatipSozlesmesi;
use App\Models\IsKazasiRaporu;
use App\Models\IsyeriHesabi;
use App\Models\KimyasalUrun;
use App\Models\KurulToplantisi;
use App\Models\MuayeneFormu;
use App\Models\OlayKaydi;
use App\Models\OnayliDefterNushasi;
use App\Models\PkdKaydi;
use App\Models\RiskDegerlendirmesi;
use App\Models\SaglikGozetimi;
use App\Models\Taseron;
use App\Models\Teblig;
use App\Models\TeftisPaylasimi;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\AcilEkipDurumu;
use App\Support\FirmaEvrakZipUretici;
use App\Support\PeriyodikHatirlatmaServisi;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class Faz3DenetimMufettisPortalSchedulerTest extends TestCase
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
            'unvan' => 'Faz 3 Teftiş Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 60,
            'eposta' => 'isveren@faz3test.com',
        ]);
    }

    public function test_denetim_zip_tum_6331_ek_belgeleri_icerdigini_ve_kvkk_saglik_verilerini_disladigini_dogrular(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('defter/nusha1.pdf', '%PDF-1.4 defter');
        Storage::disk('public')->put('arsiv/topraklama.pdf', '%PDF-1.4 topraklama');
        Storage::disk('public')->put('arsiv/gizli-tahlil.pdf', '%PDF-1.4 gizli');

        AcilEkipDurumu::temelEkipleriOlustur($this->firma);
        AcilEkip::where('firma_id', $this->firma->id)->first()->uyeler()->create(['ad_soyad' => 'Ali Ekip', 'uyelik' => 'asil']);

        PkdKaydi::create([
            'firma_id' => $this->firma->id,
            'dokuman_no' => 'PKD-2026-01',
            'bolum' => 'Boya Kabini',
            'ortam' => 'gaz',
            'dokuman_tarihi' => now()->toDateString(),
        ]);

        MuayeneFormu::create([
            'firma_id' => $this->firma->id,
            'calisan_ad_soyad' => 'Ayşe Çalışan',
            'muayene_turu' => 'periyodik',
            'muayene_tarihi' => now()->subMonth(),
            'onerilen_kontrol_tarihi' => now()->addMonths(11),
            'sonuc_kanaati' => 'uygun',
            'sart_aciklamasi' => 'GIZLI_TIBBI_BULGU_YOK',
        ]);

        OnayliDefterNushasi::create([
            'firma_id' => $this->firma->id,
            'defter_turu' => 'tespit_oneri',
            'onay_tarihi' => now()->subDays(10),
            'dosya_adi' => 'nusha1.pdf',
            'dosya_yolu' => 'defter/nusha1.pdf',
            'boyut' => 128,
        ]);

        IsgKatipSozlesmesi::create([
            'user_id' => $this->uzman->id,
            'firma_id' => $this->firma->id,
            'katip_sozlesme_id' => 'KTP-2026-01',
            'sozlesme_tipi' => 'İş Güvenliği Uzmanlığı',
            'kisi_ad' => 'Mehmet Uzman',
            'calisma_suresi' => '2400 dk',
            'statu' => 'Sözleşme Devam Ediyor',
        ]);

        ArsivDosya::create([
            'firma_id' => $this->firma->id,
            'kategori' => 'periyodik_kontrol',
            'baslik' => 'Topraklama Raporu',
            'dosya_adi' => 'topraklama.pdf',
            'dosya_yolu' => 'arsiv/topraklama.pdf',
            'boyut' => 128,
            'aktif' => true,
        ]);

        ArsivDosya::create([
            'firma_id' => $this->firma->id,
            'kategori' => 'saglik_tahlil',
            'baslik' => 'Gizli Kan Tahlili',
            'dosya_adi' => 'gizli-tahlil.pdf',
            'dosya_yolu' => 'arsiv/gizli-tahlil.pdf',
            'boyut' => 128,
            'aktif' => true,
        ]);

        Teblig::create([
            'teblig_no' => 'TB-2026-9901',
            'company_id' => $this->firma->id,
            'sender_user_id' => $this->uzman->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'İtirazlı Tebliğ',
            'content' => 'Acil düzeltme gerekli.',
            'content_hash' => hash('sha256', 'test'),
            'status' => 'DISPUTED',
            'sent_at' => now(),
        ]);

        $yanit = FirmaEvrakZipUretici::denetimDosyasiZip($this->firma);
        ob_start();
        $yanit->sendContent();
        $zipBayt = ob_get_clean();

        $tmp = tempnam(sys_get_temp_dir(), 'faz3').'.zip';
        file_put_contents($tmp, $zipBayt);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmp) === true);

        $adlar = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $adlar[] = $zip->getNameIndex($i);
        }
        $zip->close();
        @unlink($tmp);

        $this->assertContains('00_ICINDEKILER_SHA256.txt', $adlar);
        $this->assertContains('acil-durum/ekipler-tebellug-listesi.pdf', $adlar);
        $this->assertContains('isg-katip/aktif-sozlesmeler.txt', $adlar);
        $this->assertTrue(collect($adlar)->contains(fn ($n) => str_starts_with($n, 'pkd/')));
        $this->assertTrue(collect($adlar)->contains(fn ($n) => str_starts_with($n, 'hekim-kanaat/')));
        $this->assertTrue(collect($adlar)->contains(fn ($n) => str_starts_with($n, 'onayli-defter/')));
        $this->assertTrue(collect($adlar)->contains(fn ($n) => str_starts_with($n, 'arsiv/periyodik-kontrol')));
        $this->assertTrue(collect($adlar)->contains(fn ($n) => str_starts_with($n, 'tebligler/tb-2026-9901')));
        // KVKK: sağlık arşiv dosyası kesinlikle ZIP'e girmez
        $this->assertFalse(collect($adlar)->contains(fn ($n) => str_contains($n, 'gizli-tahlil')));
    }

    public function test_mufettis_ekrani_gercek_alanlari_gosterir_ve_kvkk_korumali_zip_pdf_indirir(): void
    {
        $rd = RiskDegerlendirmesi::create([
            'firma_id' => $this->firma->id,
            'yontem' => 'matris_5x5',
            'rapor_tarihi' => now(),
            'durum' => 'yayinlandi',
        ]);

        EgitimKatilim::create([
            'firma_id' => $this->firma->id,
            'baslik_anahtari' => 'genel',
            'belge_tarihi' => now()->subDays(5),
            'sure_gun' => 2,
            'katilimcilar' => [['ad_soyad' => 'Ali Veli']],
        ]);

        KurulToplantisi::create([
            'firma_id' => $this->firma->id,
            'toplanti_no' => 'KRL-2026-04',
            'tarih' => Carbon::parse('2026-10-15'),
            'durum' => 'tamamlandi',
        ]);

        $muayene = MuayeneFormu::create([
            'firma_id' => $this->firma->id,
            'calisan_ad_soyad' => 'Gizli Hasta',
            'muayene_turu' => 'periyodik',
            'muayene_tarihi' => now(),
            'sonuc_kanaati' => 'uygun',
        ]);

        $paylasim = TeftisPaylasimi::create([
            'firma_id' => $this->firma->id,
            'user_id' => $this->uzman->id,
            'token' => Str::random(32),
            'baslik' => 'Bakanlık Teftişi',
            'bitis_tarihi' => now()->addDays(7),
            'aktif' => true,
        ]);

        $this->get(route('mufettis.teftis', $paylasim->token))
            ->assertOk()
            ->assertSee('16 saat (2 gün)')
            ->assertSee('15.10.2026')
            ->assertSee('Tek Tık Denetim Klasörü İndir (ZIP)');

        // Müfettiş ZIP indirebilir
        $zipYanit = $this->get(route('mufettis.teftis.zip', $paylasim->token));
        $zipYanit->assertOk();

        // Müfettiş Risk Değerlendirmesi PDF indirebilir
        $rdAnahtar = rtrim(strtr(base64_encode(RiskDegerlendirmesi::class.':'.$rd->id), '+/', '-_'), '=');
        $this->get(route('mufettis.teftis.pdf', ['token' => $paylasim->token, 'anahtar' => $rdAnahtar]))
            ->assertOk();

        // KVKK: Müfettiş EK-2 Muayene Formu PDF indirmeye çalışırsa 403 alır
        $ek2Anahtar = rtrim(strtr(base64_encode(MuayeneFormu::class.':'.$muayene->id), '+/', '-_'), '=');
        $this->get(route('mufettis.teftis.pdf', ['token' => $paylasim->token, 'anahtar' => $ek2Anahtar]))
            ->assertForbidden();
    }

    public function test_isyeri_portali_hekim_kanaat_indirir_cift_log_atmaz_ve_yeni_6331_bolumlerini_gosterir(): void
    {
        $hesap = IsyeriHesabi::create([
            'firma_id' => $this->firma->id,
            'ad_soyad' => 'İşveren Yetkili',
            'eposta' => 'portal@faz3test.com',
            'kullanici_adi' => 'faz3portal',
            'sifre' => bcrypt('Secret123!'),
            'aktif' => true,
        ]);

        $muayene = MuayeneFormu::create([
            'firma_id' => $this->firma->id,
            'calisan_ad_soyad' => 'Fatma Tekil',
            'muayene_turu' => 'periyodik',
            'muayene_tarihi' => now()->subMonth(),
            'onerilen_kontrol_tarihi' => now()->addMonths(11),
            'sonuc_kanaati' => 'uygun',
        ]);
        SaglikGozetimi::create([
            'firma_id' => $this->firma->id,
            'satirlar' => [
                ['calisan_adi' => 'Fatma Tekil', 'tarih' => now()->subMonth()->toDateString(), 'sonraki_tarih' => now()->addMonths(11)->toDateString(), 'sonuc' => 'uygun'],
            ],
        ]);
        YillikPlan::create(['firma_id' => $this->firma->id, 'yil' => 2026]);
        IsKazasiRaporu::create([
            'firma_id' => $this->firma->id,
            'kaza_tarihi' => now()->subDays(2),
            'kazazede_ad_soyad' => 'Kaza Test',
            'sgk_bildirimi_yapildi' => false,
        ]);
        RiskDegerlendirmesi::create(['firma_id' => $this->firma->id, 'yontem' => 'matris_5x5', 'rapor_tarihi' => now()]);

        $this->actingAs($hesap, 'isyeri');
        Filament::setCurrentPanel('isyeri');

        // 1) IsyeriEgitimSaglik: çiftleme yok (1 satır) + Hekim Kanaat PDF indirilir
        $egitimSaglik = Livewire::test(IsyeriEgitimSaglik::class);
        $this->assertCount(1, $egitimSaglik->instance()->saglikTakvimi);
        $egitimSaglik->call('kanaatPdfIndir', $muayene->id)->assertFileDownloaded();

        // 2) IsyeriZorunluPlanlar: Yıllık Plan ve Kurul görünüyor
        Livewire::test(IsyeriZorunluPlanlar::class)
            ->assertSee('2026 Yılı İSG Plan ve Raporları');

        // 3) IsyeriDenetimKlasoru: İş Kazası takibi görünüyor ve zipIndir tek ErisimKaydi yazar (çift log yok)
        ErisimKaydi::query()->delete();
        Livewire::test(IsyeriDenetimKlasoru::class)
            ->assertSee('Kaza Test')
            ->call('zipIndir')
            ->assertFileDownloaded();
        $this->assertSame(1, ErisimKaydi::where('islem', 'denetim_zip')->count());
    }

    public function test_periyodik_hatirlatma_sgk_1_2_3_gun_gecikme_ve_taseron_gbf_defter_alarmlarini_gonderir(): void
    {
        Notification::fake();

        $referans = Carbon::parse('2026-10-14')->startOfDay(); // Çarşamba (tatilsiz hafta)

        // 1) SGK İş Kazası — 1 gün önce (13.10 → son gün 16.10, kalan = 2 gün → 1. gün alarmı)
        IsKazasiRaporu::create([
            'firma_id' => $this->firma->id,
            'kaza_tarihi' => Carbon::parse('2026-10-13'),
            'kazazede_ad_soyad' => 'SGK Gün1',
            'sgk_bildirimi_yapildi' => false,
        ]);

        // 2) SGK Olay Kaydı — gecikmiş (05.10 → son gün 08.10, gecikme → milestone_days = 999)
        OlayKaydi::create([
            'firma_id' => $this->firma->id,
            'olay_tipi' => 'is_kazasi',
            'olay_tarihi' => Carbon::parse('2026-10-05'),
            'sgk_bildirimi_yapildi' => false,
        ]);

        // 3) Taşeron sözleşme bitişine tam 15 gün kaldı
        Taseron::create([
            'firma_id' => $this->firma->id,
            'tur' => 'alt_isveren',
            'unvan' => 'Vade Test Taşeron Ltd.',
            'sozlesme_bitis' => $referans->copy()->addDays(15),
            'aktif' => true,
        ]);

        // 4) Kimyasal GBF gözden geçirmeye tam 7 gün kaldı
        KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Tiner Test',
            'sonraki_gozden_gecirme' => $referans->copy()->addDays(7),
            'aktif' => true,
        ]);

        // 5) Onaylı Defter periyodik vadesine tam 30 gün kaldı (periyot 3 ay = 90 gün önce onaylanmış)
        $onayTarihi = $referans->copy()->addDays(30)->subMonthsNoOverflow((int) config('isg.onayli_defter.periyot_ay', 3));
        OnayliDefterNushasi::create([
            'firma_id' => $this->firma->id,
            'defter_turu' => 'tespit_oneri',
            'onay_tarihi' => $onayTarihi,
        ]);

        $sonuc = PeriyodikHatirlatmaServisi::calistir($referans);

        $this->assertSame(2, $sonuc['detay']['sgk_3_is_gunu']);
        $this->assertSame(1, $sonuc['detay']['taseron']);
        $this->assertSame(1, $sonuc['detay']['kimyasal_gbf']);
        $this->assertSame(1, $sonuc['detay']['onayli_defter']);
        $this->assertDatabaseHas('hatirlatma_loglari', [
            'remindable_type' => OlayKaydi::class,
            'milestone_days' => 999,
        ]);

        // İkinci çalıştırmada mükerrer gönderim yapılmaz
        $sonuc2 = PeriyodikHatirlatmaServisi::calistir($referans);
        $this->assertSame(0, $sonuc2['gonderilen']);
        $this->assertGreaterThanOrEqual(5, $sonuc2['atlanan']);
    }
}
