<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriZorunluPlanlar;
use App\Filament\Pages\IsgKatipSozlesmeleri;
use App\Filament\Pages\IsverenTebligleri;
use App\Filament\Pages\MuayeneFormu;
use App\Filament\Pages\SoruBankasi;
use App\Livewire\FirmaIsyeriYetkilileri;
use App\Models\ArsivDosya;
use App\Models\Bildirim;
use App\Models\Calisan;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\OrtamOlcumu;
use App\Models\RamakKalaBildirimi;
use App\Models\SahaBulgusu;
use App\Models\SahaZiyaretKaniti;
use App\Models\SaglikTahlilDosyasi;
use App\Models\SoruBankasiSorusu;
use App\Models\TatbikatTutanagi;
use App\Models\Teblig;
use App\Models\TebligEki;
use App\Models\TeftisPaylasimi;
use App\Models\User;
use App\Models\YillikPlan;
use App\Notifications\PeriyodikSureHatirlatmaBildirimi;
use App\Support\BildirimTarayici;
use App\Support\CalisanOzlukZipUretici;
use App\Support\FirmaEvrakZipUretici;
use App\Support\RiskKutuphanesi;
use App\Support\StorageErisimDenetleyici;
use App\Support\TebligServisi;
use App\Support\YillikDegerlendirmeVerisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class Denetim21AralikDuzeltmeleriTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();

        $this->uzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $this->firma = Firma::factory()->for($this->uzman)->create(['aktif' => true]);
        $this->actingAs($this->uzman, 'web');
    }

    public function test_p0_1_firma_isyeri_yetkilileri_firma_id_kilitlidir_ve_cross_tenant_engellenir(): void
    {
        $digerUzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $digerFirma = Firma::factory()->for($digerUzman)->create(['aktif' => true]);
        IsyeriHesabi::firmaIcin($digerFirma);

        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);

        Livewire::test(FirmaIsyeriYetkilileri::class, ['firmaId' => $this->firma->id])
            ->set('firmaId', $digerFirma->id);
    }

    public function test_p0_2_isyeri_zorunlu_planlar_tatbikat_ve_yillik_plan_pdf_500_vermez(): void
    {
        TatbikatTutanagi::create([
            'firma_id' => $this->firma->id,
            'tatbikat_tarihi' => now()->subDays(10)->toDateString(),
            'senaryo_turu' => 'yangin',
            'durum' => 'yapildi',
        ]);
        $plan = YillikPlan::create([
            'firma_id' => $this->firma->id,
            'yil' => (int) now()->year,
            'faaliyetler' => [],
            'egitimler' => [],
        ]);

        $hesap = IsyeriHesabi::firmaIcin($this->firma);
        auth('web')->logout();
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('isyeri'));
        $this->actingAs($hesap, 'isyeri');

        $comp = Livewire::test(IsyeriZorunluPlanlar::class);
        $comp->assertSuccessful();
        $this->assertNotNull($comp->instance()->yillikPlanPdfIndir($plan->id, 'calisma'));
        $this->assertNotNull($comp->instance()->yillikPlanPdfIndir($plan->id, 'egitim'));
        $this->assertNotNull($comp->instance()->yillikPlanPdfIndir($plan->id, 'degerlendirme'));
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
    }

    public function test_p0_3_mufettis_teftis_ekrani_tatbikat_ve_ortam_olcumu_ile_200_doner(): void
    {
        TatbikatTutanagi::create([
            'firma_id' => $this->firma->id,
            'tatbikat_tarihi' => now()->subDays(5)->toDateString(),
            'senaryo_turu' => 'yangin',
            'durum' => 'yapildi',
        ]);
        OrtamOlcumu::create([
            'firma_id' => $this->firma->id,
            'olcumler' => [[
                'parametre' => 'Gürültü Ölçümü',
                'bolge' => 'Atölye',
                'olcum_tarihi' => now()->subMonths(1)->toDateString(),
                'sonuc' => 'uygun',
            ]],
        ]);
        $paylasim = TeftisPaylasimi::create([
            'firma_id' => $this->firma->id,
            'user_id' => $this->uzman->id,
            'token' => 'TestTeftisToken21Aralik2026',
            'baslik' => 'Bakanlık Teftişi',
            'bitis_tarihi' => now()->addDays(7),
            'aktif' => true,
        ]);

        auth('web')->logout();
        $this->get('/teftis/'.$paylasim->token)
            ->assertOk()
            ->assertSee('Gürültü Ölçümü');
    }

    public function test_p0_4_storage_erisim_denetleyici_gercek_sutunlar_ve_klasorler_ile_calisir(): void
    {
        SahaZiyaretKaniti::create([
            'firma_id' => $this->firma->id,
            'user_id' => $this->uzman->id,
            'ziyaret_tarihi' => now()->toDateString(),
            'defter_dosyasi' => 'saha-ziyaret-kanit/ornek.jpg',
        ]);

        $this->assertTrue(StorageErisimDenetleyici::erisebilirMi('saha-ziyaret-kanit/ornek.jpg', $this->uzman, null, null));
        $this->assertTrue(StorageErisimDenetleyici::erisebilirMi('arsiv/sgk-bildirim/'.$this->firma->id.'/rapor.pdf', $this->uzman, null, null));

        $baskaUzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $this->assertFalse(StorageErisimDenetleyici::erisebilirMi('saha-ziyaret-kanit/ornek.jpg', $baskaUzman, null, null));
        $this->assertFalse(StorageErisimDenetleyici::erisebilirMi('arsiv/sgk-bildirim/'.$this->firma->id.'/rapor.pdf', $baskaUzman, null, null));
    }

    public function test_p0_5_ve_6_kvkk_tibbi_veri_cli_varsayilan_reddet_ve_ozluk_zip_filtresi(): void
    {
        auth('web')->logout();
        $this->assertFalse(FirmaEvrakZipUretici::tibbiVeriYetkiliMi());

        $this->assertFalse(FirmaEvrakZipUretici::tibbiVeriYetkiliMi($this->uzman));

        $hekim = User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI, 'aktif' => true]);
        $this->assertTrue(FirmaEvrakZipUretici::tibbiVeriYetkiliMi($hekim));

        Storage::fake('local');
        Storage::disk('local')->put('arsiv/ek2.pdf', 'GIZLI-TIBBI');
        Storage::disk('local')->put('arsiv/kimlik.pdf', 'GENEL-OZLUK');

        $calisan = Calisan::create(['firma_id' => $this->firma->id, 'ad_soyad' => 'Ali Yılmaz', 'aktif' => true]);
        ArsivDosya::create([
            'firma_id' => $this->firma->id, 'kisi_adi' => 'Ali Yılmaz', 'kategori' => 'Sağlık / EK-2',
            'dosya_adi' => 'ek2.pdf', 'dosya_yolu' => 'arsiv/ek2.pdf',
        ]);
        ArsivDosya::create([
            'firma_id' => $this->firma->id, 'kisi_adi' => 'Ali Yılmaz', 'kategori' => 'Özlük',
            'dosya_adi' => 'kimlik.pdf', 'dosya_yolu' => 'arsiv/kimlik.pdf',
        ]);

        $this->actingAs($this->uzman, 'web');
        $yanit = CalisanOzlukZipUretici::indir($calisan);
        ob_start();
        $yanit->sendContent();
        $zipIcerik = ob_get_clean();

        $tmp = tempnam(sys_get_temp_dir(), 'ozluk-test').'.zip';
        file_put_contents($tmp, $zipIcerik);
        $zip = new \ZipArchive;
        $zip->open($tmp);
        $adlar = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $adlar[] = $zip->getNameIndex($i);
        }
        $zip->close();
        @unlink($tmp);

        $this->assertTrue(collect($adlar)->contains(fn ($a) => str_contains($a, 'kimlik.pdf')));
        $this->assertFalse(collect($adlar)->contains(fn ($a) => str_contains($a, 'ek2.pdf')));
    }

    public function test_p0_7_muayene_tahlil_silme_yalniz_hekime_aciktir(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $calisan = Calisan::create(['firma_id' => $this->firma->id, 'ad_soyad' => 'Ayşe Kaya', 'aktif' => true]);
        $tahlil = SaglikTahlilDosyasi::create([
            'firma_id' => $this->firma->id,
            'calisan_id' => $calisan->id,
            'yukleyen_user_id' => $sahip->id,
            'baslik' => 'Hemogram',
            'tetkik_turu' => 'kan',
            'dosya_yolu' => 'saglik-tahlilleri/'.$this->firma->id.'/'.$calisan->id.'/test.pdf',
            'orijinal_ad' => 'test.pdf',
        ]);

        $this->actingAs($sahip, 'web');
        Livewire::test(MuayeneFormu::class)
            ->set('firmaId', $this->firma->id)
            ->call('tahlilDosyasiSil', $tahlil->id)
            ->assertForbidden();

        $this->assertDatabaseHas('saglik_tahlil_dosyalari', ['id' => $tahlil->id]);
    }

    public function test_p0_8_soru_bankasi_ortak_soruyu_baska_kullanici_arsivleyemez(): void
    {
        $ortak = SoruBankasiSorusu::create([
            'user_id' => null,
            'konu' => 'genel',
            'soru' => 'Ortak sistem sorusu?',
            'secenekler' => ['A', 'B', 'C', 'D'],
            'dogru' => 0,
            'aciklama' => 'Gerekçe',
            'kaynaklar' => ['6331 Sayılı Kanun'],
            'durum' => 'onaylandi',
        ]);

        $this->uzman->sayfaYetkileri()->create(['sayfa_anahtari' => 'soru-bankasi']);
        $comp = Livewire::test(SoruBankasi::class);
        $comp->call('yeniSurum', $ortak->id);
        $kopya = SoruBankasiSorusu::where('onceki_surum_id', $ortak->id)->firstOrFail();
        $comp->call('onayla', $kopya->id);

        $this->assertSame('onaylandi', $ortak->fresh()->durum);
    }

    public function test_p0_9_gonderilmis_tebligin_ek_dosyasi_taslak_sil_ile_diskten_silinmez(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('teblig-ekleri/kanit.pdf', 'KANIT');

        $teblig = TebligServisi::taslakOlustur($this->firma, $this->uzman, [
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Tebliğ Başlığı',
            'content' => 'Resmi tebliğ metni en az yirmi karakter.',
        ]);
        TebligEki::create([
            'teblig_id' => $teblig->id,
            'file_name' => 'kanit.pdf',
            'file_path' => 'teblig-ekleri/kanit.pdf',
            'file_hash' => hash('sha256', 'KANIT'),
            'mime_type' => 'application/pdf',
            'file_size' => 5,
        ]);
        $teblig = TebligServisi::gonder($teblig, $this->uzman);

        $this->uzman->sayfaYetkileri()->create(['sayfa_anahtari' => 'isveren-tebligleri']);
        Livewire::test(IsverenTebligleri::class)
            ->set('firmaId', $this->firma->id)
            ->call('taslakSil', $teblig->id);

        $this->assertTrue(Storage::disk('local')->exists('teblig-ekleri/kanit.pdf'));
        $this->assertDatabaseHas('tebligler', ['id' => $teblig->id]);
    }

    public function test_p0_11_kapali_dof_maddesi_model_seviyesinde_kilitlidir(): void
    {
        $dof = DofRaporu::create([
            'firma_id' => $this->firma->id,
            'rapor_tarihi' => now()->toDateString(),
            'maddeler' => [[
                'tespit' => 'Korkuluk eksik',
                'durum' => 'tamamlandi',
                'kapatma_foto' => 'dof-foto/kapanis.jpg',
                'closed_at' => now()->toIso8601String(),
                'closed_by' => $this->uzman->id,
            ]],
        ]);

        $this->expectException(LogicException::class);
        $dof->update([
            'maddeler' => [[
                'tespit' => 'Değiştirilen tespit',
                'durum' => 'acik',
            ]],
        ]);
    }

    public function test_p1_13_18_19_24_26_hesaplama_ve_bildirim_duzeltmeleri(): void
    {
        // #13 RiskKutuphanesi::bosMadde($ek)
        $madde = RiskKutuphanesi::bosMadde(['tehlike' => 'Yüksekten düşme', 'olasilik' => 4, 'siddet' => 5]);
        $this->assertSame('Yüksekten düşme', $madde['tehlike']);
        $this->assertSame(4, $madde['olasilik']);

        // #18 Telefonu boş uzman için işveren telefonuna düşmemeli
        $bildirim = new PeriyodikSureHatirlatmaBildirimi(
            firmaId: $this->firma->id,
            firmaUnvan: $this->firma->unvan,
            modulEtiketi: 'Risk Değerlendirmesi',
            kayitBasligi: 'RD-1',
            bitisTarihi: now()->addDays(7)->format('d.m.Y'),
            kalanGun: 7,
            hedefUrl: url('/admin'),
            remindableType: Firma::class,
            remindableId: $this->firma->id,
            yedekEposta: 'isveren@ornek.com',
            yedekTelefon: '05321112233',
        );
        $telefonsuzUzman = User::factory()->create(['rol' => 'uzman', 'telefon' => null]);
        $this->assertNull($bildirim->toWhatsApp($telefonsuzUzman)['to']);

        // #19 BildirimTarayici paket_hazir:* kaydını kapatmamalı
        Bildirim::create([
            'user_id' => $this->uzman->id,
            'firma_id' => $this->firma->id,
            'anahtar' => 'paket_hazir:evrak:'.$this->firma->id,
            'seviye' => 'bilgi',
            'baslik' => 'ZIP hazır',
            'tarih' => now()->toDateString(),
        ]);
        BildirimTarayici::tara($this->uzman);
        $this->assertNull(
            Bildirim::where('user_id', $this->uzman->id)
                ->where('anahtar', 'paket_hazir:evrak:'.$this->firma->id)
                ->value('cozuldu_at')
        );

        // #24 IsgKatipSozlesmeleri::dakikaCoz
        $this->assertSame(1200, IsgKatipSozlesmeleri::dakikaCoz('1.200 dk'));
        $this->assertSame(IsgKatipSozlesmeleri::AZAMI_AYLIK_DK, IsgKatipSozlesmeleri::dakikaCoz('Tam Süreli'));

        // #26 YillikDegerlendirmeVerisi QR ramak kala sayımı
        RamakKalaBildirimi::create([
            'company_id' => $this->firma->id,
            'bolum' => 'İskele',
            'takip_no' => 'RK-2026-TEST1',
            'bildirim_turu' => 'ramak_kala',
            'aciklama' => 'İskele kenarında düşme tehlikesi atlatıldı',
            'status' => RamakKalaBildirimi::STATUS_NEW,
        ]);
        $ydr = YillikDegerlendirmeVerisi::hesapla($this->firma, (int) now()->year);
        $ramakSatir = $ydr['ramak_kala'] ?? null;
        $this->assertNotNull($ramakSatir);
        $this->assertStringContainsString('ramak kala: 1', (string) ($ramakSatir['sonuc'] ?? ''));
    }
}
