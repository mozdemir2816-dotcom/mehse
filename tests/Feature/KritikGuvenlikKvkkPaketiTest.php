<?php

namespace Tests\Feature;

use App\Filament\Pages\Profilim;
use App\Filament\Pages\SaglikGozetimi as SaglikGozetimiSayfasi;
use App\Filament\Resources\Tehlikes\Pages\EkipmanRiskYukle;
use App\Filament\Resources\Tehlikes\Pages\ListTehlikes;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\MuayeneFormu;
use App\Models\RevirKaydi;
use App\Models\SaglikGozetimi;
use App\Models\Tehlike;
use App\Models\TehlikeKategorisi;
use App\Models\User;
use App\Support\CalisanDosyasiUretici;
use App\Support\FirmaEvrakZipUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * [G1]-[G5] Kritik Güvenlik ve KVKK Paketi Doğrulama Testleri.
 */
class KritikGuvenlikKvkkPaketiTest extends TestCase
{
    use RefreshDatabase;

    public function test_g1_storage_varsayilan_reddet_isyeri_hesabi_ve_calisan_izolasyonu(): void
    {
        Storage::fake('public');

        $uzmanA = User::factory()->kisitli()->create(['imza_gorseli' => 'uzman-imza/uzman-a.png']);
        $uzmanB = User::factory()->kisitli()->create(['imza_gorseli' => 'uzman-imza/uzman-b.png']);
        $firmaA = Firma::factory()->for($uzmanA)->create();
        $firmaB = Firma::factory()->for($uzmanB)->create();
        $isyeriA = IsyeriHesabi::firmaIcin($firmaA);
        $calisanA = Calisan::factory()->for($firmaA)->create();

        Storage::disk('public')->put("arsiv/{$firmaA->id}/rapor.pdf", '%PDF-1.4 A');
        Storage::disk('public')->put("arsiv/{$firmaB->id}/rapor.pdf", '%PDF-1.4 B');
        Storage::disk('public')->put("sds/{$firmaA->id}/kimyasal.pdf", '%PDF-1.4 SDS');
        Storage::disk('public')->put('uzman-imza/uzman-a.png', 'PNG-A');
        Storage::disk('public')->put('uzman-imza/uzman-b.png', 'PNG-B');
        Storage::disk('public')->put('bilinmeyen-klasor/gizli.pdf', '%PDF-1.4 GIZLI');

        // İşveren (IsyeriHesabi) kendi firmasının arşivini görebilir, başka firmayı ve bilinmeyen klasörü göremez
        $this->actingAs($isyeriA, 'isyeri');
        $this->get("/storage/arsiv/{$firmaA->id}/rapor.pdf")->assertOk();
        $this->get("/storage/arsiv/{$firmaB->id}/rapor.pdf")->assertForbidden();
        $this->get('/storage/uzman-imza/uzman-a.png')->assertForbidden();
        $this->get('/storage/bilinmeyen-klasor/gizli.pdf')->assertForbidden();

        // Çalışan (Calisan) kendi firmasının SDS'ini görebilir ama şirket arşivini göremez
        auth('isyeri')->logout();
        $this->actingAs($calisanA, 'calisan');
        $this->get("/storage/sds/{$firmaA->id}/kimyasal.pdf")->assertOk();
        $this->get("/storage/arsiv/{$firmaA->id}/rapor.pdf")->assertForbidden();

        // Uzman A kendi imzasını görür, Uzman B'nin imzasını ve bilinmeyen klasörü göremez
        auth('calisan')->logout();
        $this->actingAs($uzmanA, 'web');
        $this->get('/storage/uzman-imza/uzman-a.png')->assertOk();
        $this->get('/storage/uzman-imza/uzman-b.png')->assertForbidden();
        $this->get('/storage/bilinmeyen-klasor/gizli.pdf')->assertForbidden();
    }

    public function test_g2_isveren_ve_igu_tibbi_verileri_goremez_ve_unvan_yukseltemez(): void
    {
        $igu = User::factory()->kisitli()->create(['unvan' => 'a_sinifi_igu']);
        $hekim = User::factory()->kisitli()->create(['unvan' => 'isyeri_hekimi']);
        $firma = Firma::factory()->for($igu)->create();
        DB::table('kullanici_firmalar')->insert(['user_id' => $hekim->id, 'firma_id' => $firma->id]);
        $isyeri = IsyeriHesabi::firmaIcin($firma);
        Calisan::factory()->for($firma)->create();

        MuayeneFormu::create([
            'firma_id' => $firma->id,
            'calisan_ad_soyad' => 'Ali Yılmaz',
            'muayene_tarihi' => now()->toDateString(),
            'ozgecmis' => 'Hipertansiyon öyküsü',
        ]);

        // 1. İşveren (/isyeri) evrak listesinde ve personel dosyası Excel'inde tıbbi veri/Sağlık sekmesi görünmez
        $this->actingAs($isyeri, 'isyeri');
        $this->assertSame([], FirmaEvrakZipUretici::liste($firma));
        $kitapIsveren = CalisanDosyasiUretici::kitap($firma);
        $this->assertNotContains('Sağlık', $kitapIsveren->getSheetNames());

        // 2. İGU (hekim değil) tıbbi belgeleri göremez, Sağlık sekmesini alamaz ve Profilim'de kendi ünvanını hekim yapamaz
        auth('isyeri')->logout();
        $igu->sayfaYetkileri()->create(['sayfa_anahtari' => 'profilim']);
        $igu->sayfaYetkileri()->create(['sayfa_anahtari' => 'saglik-gozetimi']);
        $this->actingAs($igu, 'web');
        $this->assertSame([], FirmaEvrakZipUretici::liste($firma));
        $kitapIgu = CalisanDosyasiUretici::kitap($firma);
        $this->assertNotContains('Sağlık', $kitapIgu->getSheetNames());

        Livewire::test(Profilim::class)
            ->callAction('unvanAyari', [
                'unvan' => 'isyeri_hekimi',
                'telefon' => '05321112233',
            ]);
        $this->assertSame('a_sinifi_igu', $igu->fresh()->unvan);

        // İGU doğrudan revir protokol defteri PDF'ini çağıramaz (403)
        Livewire::test(SaglikGozetimiSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('protokolDefteriPdf')
            ->assertForbidden();

        // 3. İşyeri Hekimi tıbbi belgeleri ve Sağlık sekmesini görebilir
        $this->actingAs($hekim, 'web');
        $hekimListe = FirmaEvrakZipUretici::liste($firma);
        $this->assertGreaterThanOrEqual(1, count($hekimListe));
        $this->assertTrue(collect($hekimListe)->contains(fn (array $s) => str_starts_with($s['anahtar'], MuayeneFormu::class.':')));
        $kitapHekim = CalisanDosyasiUretici::kitap($firma);
        $this->assertContains('Sağlık', $kitapHekim->getSheetNames());
    }

    public function test_g3_global_risk_kutuphanesi_yalniz_sahip_tarafindan_silinebilir_ve_yuklenebilir(): void
    {
        $kat = TehlikeKategorisi::create(['anahtar' => 'genel-insaat', 'ad' => 'Genel İnşaat', 'yontem' => 'fine_kinney']);
        Tehlike::create([
            'tehlike_kategorisi_id' => $kat->id,
            'tehlike' => 'Yüksekten düşme riski',
            'risk' => 'Ölüm / ağır yaralanma',
        ]);

        $kisitliUzman = User::factory()->kisitli()->create();
        $this->actingAs($kisitliUzman);

        $this->assertFalse(EkipmanRiskYukle::canAccess());
        Livewire::test(ListTehlikes::class)->assertForbidden();

        // Kütüphane okuma yetkisi verilse bile toplu silme / yükleme butonları kapalıdır
        $kisitliUzman->sayfaYetkileri()->create(['sayfa_anahtari' => 'risk-kutuphanesi']);
        $this->assertFalse(EkipmanRiskYukle::canAccess());
        $this->assertSame(1, Tehlike::count());
    }

    public function test_g4_livewire_svg_onizleme_kapali_ve_g5_kvkk_sifreli_castler_geriye_uyumlu(): void
    {
        // [G4] Livewire preview_mimes içinde SVG bulunmamalı
        $this->assertNotContains('svg', config('livewire.temporary_file_upload.preview_mimes', []));

        // [G5] Yeni kaydedilen tıbbi veriler DB'de şifreli saklanır, Eloquent'te düz okunur
        $sahip = User::factory()->create();
        $firma = Firma::factory()->for($sahip)->create();

        $muayene = MuayeneFormu::create([
            'firma_id' => $firma->id,
            'calisan_ad_soyad' => 'Ayşe Demir',
            'muayene_tarihi' => now()->toDateString(),
            'ozgecmis' => 'Astım tanısı ve düzenli inhaler kullanımı',
            'sistemik_muayene' => ['solunum' => 'Wheezing mevcut'],
            'ek2' => ['kan_grubu' => 'A Rh(+)'],
        ]);

        $hamMuayene = DB::table('muayene_formlari')->where('id', $muayene->id)->first();
        $this->assertStringStartsWith('enc::', (string) $hamMuayene->ozgecmis);
        $this->assertStringNotContainsString('Astım', (string) $hamMuayene->ozgecmis);
        $this->assertStringContainsString('_kvkk_enc', (string) $hamMuayene->sistemik_muayene);
        $this->assertStringNotContainsString('Wheezing', (string) $hamMuayene->sistemik_muayene);

        $okunan = MuayeneFormu::findOrFail($muayene->id);
        $this->assertSame('Astım tanısı ve düzenli inhaler kullanımı', $okunan->ozgecmis);
        $this->assertSame(['solunum' => 'Wheezing mevcut'], $okunan->sistemik_muayene);
        $this->assertSame(['kan_grubu' => 'A Rh(+)'], $okunan->ek2);

        // Geriye uyumluluk: eski düz-metin ve düz-JSON kayıtları sorunsuz okunur
        $eskiId = DB::table('muayene_formlari')->insertGetId([
            'firma_id' => $firma->id,
            'calisan_ad_soyad' => 'Eski Kayıt',
            'ozgecmis' => 'Düz metin eski kayıt',
            'sistemik_muayene' => json_encode(['kvs' => 'Doğal']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $eski = MuayeneFormu::findOrFail($eskiId);
        $this->assertSame('Düz metin eski kayıt', $eski->ozgecmis);
        $this->assertSame(['kvs' => 'Doğal'], $eski->sistemik_muayene);

        // Sağlık Gözetimi ve Revir Kaydı şifrelemesi
        $sg = SaglikGozetimi::create([
            'firma_id' => $firma->id,
            'satirlar' => [['calisan_adi' => 'Veli Kaya', 'tetkik_turu' => 'odyometri', 'sonuc' => 'uygun']],
        ]);
        $hamSg = DB::table('saglik_gozetimleri')->where('id', $sg->id)->value('satirlar');
        $this->assertStringContainsString('_kvkk_enc', (string) $hamSg);
        $this->assertStringNotContainsString('Veli Kaya', (string) $hamSg);
        $this->assertSame('Veli Kaya', $sg->fresh()->satirlar[0]['calisan_adi']);

        $revir = RevirKaydi::create([
            'firma_id' => $firma->id,
            'calisan_ad_soyad' => 'Can Öz',
            'tarih' => now(),
            'basvuru_nedeni' => 'Baş ağrısı',
            'bulgu_tani' => 'Migren atağı tespit edildi',
            'yapilan_islem' => 'İstirahat önerildi',
        ]);
        $hamRevir = DB::table('revir_kayitlari')->where('id', $revir->id)->first();
        $this->assertStringStartsWith('enc::', (string) $hamRevir->bulgu_tani);
        $this->assertSame('Migren atağı tespit edildi', $revir->fresh()->bulgu_tani);
    }
}
