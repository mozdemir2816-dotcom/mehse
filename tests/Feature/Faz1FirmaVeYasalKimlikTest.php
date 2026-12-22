<?php

namespace Tests\Feature;

use App\Filament\Pages\KurulToplantisi;
use App\Filament\Resources\Firmas\Pages\CreateFirma;
use App\Filament\Resources\Firmas\Pages\EditFirma;
use App\Filament\Resources\Firmas\Pages\ListFirmas;
use App\Filament\Resources\Firmas\Schemas\FirmaForm;
use App\Filament\Resources\IsgProfesyonelis\IsgProfesyoneliResource;
use App\Models\AcilDurumPlani;
use App\Models\AcilEkip;
use App\Models\AcilEkipUyesi;
use App\Models\Calisan;
use App\Models\EgitimKaydi;
use App\Models\Firma;
use App\Models\IsgProfesyoneli;
use App\Models\KkdZimmet;
use App\Models\KurulToplantisi as KurulToplantisiModel;
use App\Models\KurulUyesi;
use App\Models\MuayeneFormu;
use App\Models\RiskDegerlendirmesi;
use App\Models\SaglikTahlilDosyasi;
use App\Models\User;
use App\Support\Firma6331SureUyarilari;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Faz1FirmaVeYasalKimlikTest extends TestCase
{
    use RefreshDatabase;

    /** 1. Calisan SoftDeletes ile arşivlenir; geçmiş eğitim/tahlil kayıtları korunur ve pasif/silme uyarıları aktif görev sayılarını gösterir. */
    public function test_calisan_soft_delete_ve_pasife_alma_silme_uyarilari(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip']);
        $firma = Firma::factory()->for($sahip)->create(['aktif' => true, 'calisan_sayisi' => 0]);

        $calisan = Calisan::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Mehmet Yılmaz',
            'aktif' => true,
        ]);

        // Bağlı aktif KKD zimmeti, acil ekip görevi, kurul üyeliği, eğitim ve sağlık tahlili oluştur
        KkdZimmet::create([
            'firma_id' => $firma->id,
            'calisan_id' => $calisan->id,
            'kategori' => 'bas',
            'tur' => 'Baret',
            'durum' => 'teslim_edildi',
            'teslim_tarihi' => now()->toDateString(),
        ]);

        $ekip = AcilEkip::create([
            'firma_id' => $firma->id,
            'tur' => 'sondurme',
            'ad' => 'Söndürme Ekibi',
        ]);
        AcilEkipUyesi::create([
            'acil_ekip_id' => $ekip->id,
            'calisan_id' => $calisan->id,
            'ad_soyad' => 'Mehmet Yılmaz',
            'uyelik' => 'asil',
        ]);

        KurulUyesi::create([
            'firma_id' => $firma->id,
            'calisan_id' => $calisan->id,
            'ad_soyad' => 'Mehmet Yılmaz',
            'rol' => 'calisan_temsilcisi',
            'aktif' => true,
        ]);

        $egitim = EgitimKaydi::create([
            'firma_id' => $firma->id,
            'calisan_id' => $calisan->id,
            'tur' => 'temel',
            'tarih' => now()->toDateString(),
            'sure_saat' => 12,
        ]);

        $muayene = MuayeneFormu::create([
            'firma_id' => $firma->id,
            'calisan_id' => $calisan->id,
            'calisan_ad_soyad' => 'Mehmet Yılmaz',
            'muayene_tarihi' => now()->toDateString(),
            'muayene_turu' => 'ise_giris',
            'sonuc_kanaati' => 'uygun',
        ]);

        $tahlil = SaglikTahlilDosyasi::create([
            'firma_id' => $firma->id,
            'calisan_id' => $calisan->id,
            'muayene_formu_id' => $muayene->id,
            'yukleyen_user_id' => $sahip->id,
            'tetkik_turu' => 'kan_idrar',
            'baslik' => 'Hemogram & Biyokimya',
            'orijinal_ad' => 'tahlil.pdf',
            'dosya_yolu' => 'saglik-tahlil/test.pdf',
            'mime_tipi' => 'application/pdf',
            'boyut' => 1024,
        ]);

        // Pasife alma uyarısında aktif zimmet, acil ekip ve kurul görevleri yer almalı
        $pasifUyari = $calisan->pasifeAlmaUyarisi();
        $this->assertStringContainsString('1 adet aktif KKD zimmeti', $pasifUyari);
        $this->assertStringContainsString('1 adet aktif acil durum ekip görevi', $pasifUyari);
        $this->assertStringContainsString('1 adet aktif İSG kurulu üyeliği', $pasifUyari);

        // Arşivleme (silme) uyarısında eğitim ve sağlık tahlil sayıları yer almalı
        $silUyari = $calisan->arsivlemeUyarisi();
        $this->assertStringContainsString('1 eğitim kaydı', $silUyari);
        $this->assertStringContainsString('1 EK-2 sağlık muayenesi', $silUyari);
        $this->assertStringContainsString('1 sağlık tahlil dosyası', $silUyari);

        // SoftDelete: silindiğinde deleted_at dolar ama veritabanından silinmez; eğitim ve tahlil kayıtları korunur
        $calisan->delete();
        $this->assertSoftDeleted('calisanlar', ['id' => $calisan->id]);
        $this->assertDatabaseHas('egitim_kayitlari', ['id' => $egitim->id]);
        $this->assertDatabaseHas('muayene_formlari', ['id' => $muayene->id]);
        $this->assertDatabaseHas('saglik_tahlil_dosyalari', ['id' => $tahlil->id]);
    }

    /** 2. İşyeri Hekimi Grup 1 ekranlarına salt-okunur erişir, Kurul tutanağını imzalayabilir; İSG Profesyonelleri portföy bazlı süzülür. */
    public function test_hekim_grup1_salt_okunur_kurul_imza_ve_profesyonel_portfoy_suzgeci(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip', 'name' => 'Ana Uzman']);
        $hekim = User::factory()->create(['rol' => 'isyeri_hekimi', 'aktif' => true, 'name' => 'Dr. Selin Kaya']);
        $atanmisUzman = User::factory()->kisitli()->create(['rol' => 'uzman', 'aktif' => true, 'name' => 'Atanmış Uzman']);

        $profIgu = IsgProfesyoneli::create(['user_id' => $sahip->id, 'tip' => 'igu', 'ad_soyad' => 'Ali İGU']);
        $profHekim = IsgProfesyoneli::create(['user_id' => $sahip->id, 'tip' => 'isyeri_hekimi', 'ad_soyad' => 'Dr. Selin Kaya']);
        $profBaska = IsgProfesyoneli::create(['user_id' => $sahip->id, 'tip' => 'igu', 'ad_soyad' => 'Başka Firma Uzmanı']);

        $firma = Firma::factory()->for($sahip)->create([
            'aktif' => true,
            'igu_id' => $profIgu->id,
            'isyeri_hekimi_id' => $profHekim->id,
        ]);
        $baskaFirma = Firma::factory()->for($sahip)->create([
            'aktif' => true,
            'igu_id' => $profBaska->id,
        ]);

        $hekim->paylasilanFirmalar()->attach($firma->id);
        $atanmisUzman->paylasilanFirmalar()->attach($firma->id);

        $toplanti = KurulToplantisiModel::create([
            'firma_id' => $firma->id,
            'toplanti_no' => 'K-2026-01',
            'tarih' => now()->toDateString(),
            'tur' => 'olagan',
            'durum' => 'planlandi',
            'katilimcilar' => [
                ['ad_soyad' => 'Dr. Selin Kaya', 'gorev' => 'İşyeri Hekimi', 'rol' => 'isyeri_hekimi', 'katildi' => false],
            ],
            'gundem' => ['Sağlık gözetimi'],
            'kararlar' => [],
        ]);

        // a) İşyeri Hekimi Grup 1 sayfalarına salt-okunur erişebilir (200 OK)
        $this->actingAs($hekim, 'web');
        foreach ([
            '/admin/firmalar',
            '/admin/firma-anasayfasi?firma='.$firma->id,
            '/admin/kurul-toplantisi?firma='.$firma->id,
            '/admin/isg-katip-sozlesmeleri',
            '/admin/isg-profesyonelleri',
            '/admin/taseron-yonetimi?firma='.$firma->id,
        ] as $izinliUrl) {
            $this->get($izinliUrl)->assertOk();
        }

        // Ekleme / düzenleme URL'leri hekim için 403
        $this->get('/admin/firmalar/create')->assertForbidden();
        $this->get('/admin/firmalar/'.$firma->id.'/edit')->assertForbidden();
        $this->get('/admin/isg-profesyonelleri/create')->assertForbidden();

        // b) Kurul & Temsilci İSTİSNASI: hekim doğal üye olarak tutanağı imzalayabilir, ama toplantı silemez (403)
        Livewire::test(KurulToplantisi::class, ['firmaId' => $firma->id, 'toplantiId' => $toplanti->id])
            ->call('hekimImzala')
            ->assertNotified('Kurul tutanağı İşyeri Hekimi olarak imzalandı');

        $guncelKatilimci = collect($toplanti->fresh()->katilimcilar)->firstWhere('rol', 'isyeri_hekimi');
        $this->assertTrue((bool) ($guncelKatilimci['imzalandi'] ?? false));
        $this->assertSame($hekim->id, $guncelKatilimci['imzalayan_user_id'] ?? null);

        Livewire::test(KurulToplantisi::class, ['firmaId' => $firma->id, 'toplantiId' => $toplanti->id])
            ->call('toplantiSil', $toplanti->id)
            ->assertForbidden();

        // c) Firma bazlı / portföy profesyonel süzgeci: hekim ve atanmış uzman firma sahibinin girdiği İGU/Hekim kayıtlarını görür, başka firmadakini görmez
        $hekimProflari = IsgProfesyoneliResource::getEloquentQuery()->pluck('id')->all();
        $this->assertContains($profIgu->id, $hekimProflari);
        $this->assertContains($profHekim->id, $hekimProflari);
        $this->assertNotContains($profBaska->id, $hekimProflari);

        $this->actingAs($atanmisUzman, 'web');
        $uzmanProflari = IsgProfesyoneliResource::getEloquentQuery()->pluck('id')->all();
        $this->assertContains($profIgu->id, $uzmanProflari);
        $this->assertContains($profHekim->id, $uzmanProflari);
        $this->assertNotContains($profBaska->id, $uzmanProflari);
    }

    /** 3. Mükerrer SGK sicili engellenmez, global scope atlanarak başka uzmanın firmasında bile sarı uyarı metni üretilir. */
    public function test_mukerrer_sgk_sicil_engellemez_sadece_uyarir(): void
    {
        $uzman1 = User::factory()->create(['rol' => 'uzman', 'name' => 'Ayşe Demir']);
        $uzman2 = User::factory()->create(['rol' => 'uzman', 'name' => 'Veli Çelik']);

        $sgk = '24120010112345670340100000';
        $firma1 = Firma::factory()->for($uzman1)->create([
            'unvan' => 'Alpha İnşaat A.Ş.',
            'sgk_sicil_no' => $sgk,
        ]);

        // Uzman 2 normalde firma1'i göremez, ama SGK uyarısı global scope'u atlayarak uyarı verir
        $this->actingAs($uzman2, 'web');
        $uyari = FirmaForm::mukerrerSgkUyarisiMetni('2 4120 01 01 1234567 034 01 00 000');
        $this->assertSame('Bu SGK sicili zaten kayıtlı: Alpha İnşaat A.Ş. — sorumlu uzman Ayşe Demir', $uyari);

        // Kendi kaydını düzenlerken kendini mükerrer göstermemeli
        $this->assertNull(FirmaForm::mukerrerSgkUyarisiMetni($sgk, $firma1->id));

        // Unique kısıtı YOK: aynı SGK siciliyle ikinci kayıt sorunsuz oluşturulabilir
        $firma2 = Firma::factory()->for($uzman2)->create([
            'unvan' => 'Alpha Şube 2 A.Ş.',
            'sgk_sicil_no' => $sgk,
        ]);
        $this->assertDatabaseHas('firmalar', ['id' => $firma2->id, 'sgk_sicil_no' => $sgk]);
    }

    /** 4. Çalışan sayısı tablo gösterimi ("1 (KATİP: 18)"), etkin çalışan süresi ve tehlike sınıfı değişince RA/ADEP geçerlilik tarihi tutarlılığı. */
    public function test_calisan_sayisi_gosterimi_ve_tehlike_sinifi_gecerlilik_senkronizasyonu(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip']);
        $this->actingAs($sahip, 'web');

        // a) Elle 18 girilmiş firmada 1 aktif çalışan varsa: tablo "1 (KATİP: 18)" gösterir; calisan_sayisi 18 korunur
        $firma = Firma::factory()->for($sahip)->create([
            'aktif' => true,
            'tehlike_sinifi' => 'az_tehlikeli',
            'calisan_sayisi' => 18,
            'katip_aylik_dk' => 0,
        ]);
        Calisan::create(['firma_id' => $firma->id, 'ad_soyad' => 'Tek Çalışan', 'aktif' => true]);

        $this->assertSame(18, (int) $firma->fresh()->calisan_sayisi);
        $this->assertSame(1, $firma->fresh()->etkinCalisanSayisi());
        $this->assertSame(Firma::yasalAylikDk('az_tehlikeli', 1), $firma->fresh()->iguAylikDk());

        Livewire::test(ListFirmas::class)
            ->assertSee('1 (KATİP: 18)');

        // b) Tehlike sınıfı az_tehlikeli (6 yıl) -> cok_tehlikeli (2 yıl) değiştiğinde RA ve ADEP geçerlilik tarihi uyarı ekranıyla birebir aynı olur
        $raporTarihi = now()->subYears(2)->subDays(10)->toDateString();
        $rd = RiskDegerlendirmesi::create([
            'firma_id' => $firma->id,
            'baslik' => 'Test RD',
            'yontem' => 'l_matris',
            'durum' => 'yayinlandi',
            'rapor_tarihi' => $raporTarihi,
        ]);
        $adep = AcilDurumPlani::create([
            'firma_id' => $firma->id,
            'rapor_tarihi' => $raporTarihi,
        ]);

        // Başlangıçta az_tehlikeli = +6 yıl
        $this->assertSame(now()->subYears(2)->subDays(10)->addYears(6)->toDateString(), $rd->fresh()->gecerlilik_tarihi->toDateString());
        $this->assertSame(now()->subYears(2)->subDays(10)->addYears(6)->toDateString(), $adep->fresh()->gecerlilik_tarihi->toDateString());

        // Firma tehlike sınıfı cok_tehlikeli olarak güncellenince (+2 yıl → 10 gün geçmiş)
        $firma->update(['tehlike_sinifi' => 'cok_tehlikeli']);
        $beklenenTarih = now()->subYears(2)->subDays(10)->addYears(2);

        $this->assertSame($beklenenTarih->toDateString(), $rd->fresh()->gecerlilik_tarihi->toDateString());
        $this->assertSame($beklenenTarih->toDateString(), $adep->fresh()->gecerlilik_tarihi->toDateString());

        $uyarilar = collect(Firma6331SureUyarilari::hesapla($firma->fresh()));
        $rdUyari = $uyarilar->firstWhere('baslik', 'Risk Değerlendirmesi Süresi Doldu');
        $adepUyari = $uyarilar->firstWhere('baslik', 'Acil Durum Planı (ADEP) Süresi Doldu');

        $this->assertNotNull($rdUyari);
        $this->assertNotNull($adepUyari);
        $this->assertSame($beklenenTarih->format('d.m.Y'), $rdUyari['tarih']);
        $this->assertSame($beklenenTarih->format('d.m.Y'), $adepUyari['tarih']);
    }

    /** 5. Yeni Firma ve Düzenle ekranları tam genişlik (Width::Full) ve sadeleştirilmiş tasarım etiketleriyle açılır. */
    public function test_yeni_firma_ve_duzenle_tam_genislik_ve_sade_etiketler(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip']);
        $firma = Firma::factory()->for($sahip)->create(['aktif' => true]);
        $this->actingAs($sahip, 'web');

        $createRef = new \ReflectionProperty(CreateFirma::class, 'maxContentWidth');
        $editRef = new \ReflectionProperty(EditFirma::class, 'maxContentWidth');
        $this->assertSame(Width::Full, $createRef->getDefaultValue());
        $this->assertSame(Width::Full, $editRef->getDefaultValue());

        $createHtml = $this->get('/admin/firmalar/create')->assertOk()->getContent();
        $this->assertStringContainsString('Künye &amp; Yasal Kimlik', $createHtml);
        $this->assertStringContainsString('İletişim &amp; Yetkili', $createHtml);
        $this->assertStringContainsString('Tam süreli İGU', $createHtml);
        $this->assertStringNotContainsString('Tam süreli İGU (%100 kapasite kilidi)', $createHtml);

        $this->get('/admin/firmalar/'.$firma->id.'/edit')->assertOk();
    }
}
