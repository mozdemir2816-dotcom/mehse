<?php

namespace Tests\Feature;

use App\Filament\Widgets\BaslangicListesiWidget;
use App\Models\AcilEkip;
use App\Models\AcilEkipUyesi;
use App\Models\Calisan;
use App\Models\CanliImza;
use App\Models\Firma;
use App\Models\IsgProfesyoneli;
use App\Models\IsyeriHesabi;
use App\Models\QrBildirimNoktasi;
use App\Models\RamakKalaBildirimi;
use App\Models\RiskDegerlendirmesi;
use App\Models\RiskMaddesi;
use App\Models\SahaBulgusu;
use App\Models\TaseronBasvurusu;
use App\Models\Teblig;
use App\Models\TebligLogu;
use App\Models\TeftisPaylasimi;
use App\Models\User;
use App\Models\Ziyaretci;
use App\Support\GorevDurumu;
use App\Support\OsgbKadroAnalizi;
use App\Support\PortfoyKarne;
use App\Support\YasalTakvim;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class VeritabaniButunlukPerformansTest extends TestCase
{
    use RefreshDatabase;

    public function test_firma_force_delete_cleans_orphan_child_tables_and_disk_directories(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['rol' => 'admin']);
        $firma = Firma::factory()->create(['user_id' => $user->id]);
        $digerFirma = Firma::factory()->create(['user_id' => $user->id]);

        // Bağlı tablolar (FK'sız veya dolaylı bağlı)
        $bulgu = SahaBulgusu::create([
            'firma_id' => $firma->id,
            'bolum' => 'Üretim',
            'uygunsuzluk' => 'Kablo açıkta',
            'durum' => 'acik',
            'oncelik' => 'yuksek',
        ]);
        $digerBulgu = SahaBulgusu::create([
            'firma_id' => $digerFirma->id,
            'bolum' => 'Depo',
            'uygunsuzluk' => 'Diğer firma bulgusu',
            'durum' => 'acik',
            'oncelik' => 'orta',
        ]);

        $hesap = IsyeriHesabi::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Yetkili Deneme',
            'eposta' => 'yetkili.deneme@firma.test',
            'sifre' => Hash::make('Sifre123!'),
            'aktif' => true,
        ]);

        $qrNokta = QrBildirimNoktasi::create([
            'firma_id' => $firma->id,
            'bolum' => 'Atölye',
            'token' => Str::random(32),
            'aktif' => true,
        ]);

        $ramakKala = RamakKalaBildirimi::create([
            'company_id' => $firma->id,
            'qr_nokta_id' => $qrNokta->id,
            'bolum' => 'Atölye',
            'bildirim_turu' => 'RAMAK_KALA',
            'aciklama' => 'Zemin kaygan',
            'status' => 'NEW',
        ]);

        $teblig = Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $user->id,
            'receiver_user_id' => $user->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Test Tebliğ',
            'content' => 'İçerik',
            'status' => 'DRAFT',
        ]);

        TebligLogu::create([
            'teblig_id' => $teblig->id,
            'actor_user_id' => $user->id,
            'event_type' => 'CREATED',
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
        ]);

        $ekip = AcilEkip::create([
            'firma_id' => $firma->id,
            'tur' => 'sondurme',
            'ad' => 'Söndürme Ekibi',
        ]);
        AcilEkipUyesi::create([
            'acil_ekip_id' => $ekip->id,
            'ad_soyad' => 'Ali Yılmaz',
        ]);

        // Disk klasörleri
        Storage::disk('local')->put("arsiv/{$firma->id}/ornek.pdf", 'pdf');
        Storage::disk('local')->put("teblig-ekleri/{$firma->id}/ek.jpg", 'jpg');
        Storage::disk('local')->put("teblig-arsiv/{$firma->id}/teblig.pdf", 'pdf');
        Storage::disk('local')->put("arsiv/{$digerFirma->id}/korunmali.pdf", 'pdf');

        // Kalıcı silme
        $firma->forceDelete();

        // Silinen firmaya ait tüm alt kayıtlar temizlenmiş olmalı
        $this->assertDatabaseMissing('saha_bulgulari', ['id' => $bulgu->id]);
        $this->assertDatabaseMissing('isyeri_hesaplari', ['id' => $hesap->id]);
        $this->assertDatabaseMissing('qr_bildirim_noktalari', ['id' => $qrNokta->id]);
        $this->assertDatabaseMissing('ramak_kala_bildirimleri', ['id' => $ramakKala->id]);
        $this->assertDatabaseMissing('tebligler', ['id' => $teblig->id]);
        $this->assertDatabaseMissing('teblig_loglari', ['teblig_id' => $teblig->id]);
        $this->assertDatabaseMissing('acil_ekipleri', ['id' => $ekip->id]);
        $this->assertDatabaseMissing('acil_ekip_uyeleri', ['acil_ekip_id' => $ekip->id]);

        // Disk klasörleri temizlenmiş olmalı
        Storage::disk('local')->assertMissing("arsiv/{$firma->id}/ornek.pdf");
        Storage::disk('local')->assertMissing("teblig-ekleri/{$firma->id}/ek.jpg");
        Storage::disk('local')->assertMissing("teblig-arsiv/{$firma->id}/teblig.pdf");

        // Diğer firmanın verisi ve dosyası kesinlikle korunmuş olmalı
        $this->assertDatabaseHas('saha_bulgulari', ['id' => $digerBulgu->id]);
        Storage::disk('local')->assertExists("arsiv/{$digerFirma->id}/korunmali.pdf");
    }

    public function test_soft_deleted_or_inactive_firm_is_blocked_from_public_links_and_portal(): void
    {
        $user = User::factory()->create(['rol' => 'admin']);
        $firma = Firma::factory()->create(['user_id' => $user->id, 'aktif' => true]);

        $calisan = Calisan::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Ayşe Demir',
            'aktif' => true,
            'sifre' => Hash::make('123456'),
        ]);

        $paket = \App\Models\EgitimPaketi::create([
            'user_id' => $user->id,
            'ad' => 'Temel İSG',
            'tehlike_sinifi' => 'tehlikeli',
            'gecme_puani' => 70,
            'aktif' => true,
        ]);
        \App\Models\EgitimAtamasi::create([
            'egitim_paketi_id' => $paket->id,
            'calisan_id' => $calisan->id,
            'atayan_user_id' => $user->id,
            'atandi_at' => now(),
            'durum' => 'atandi',
        ]);

        $qrNokta = QrBildirimNoktasi::create([
            'firma_id' => $firma->id,
            'bolum' => 'Depo',
            'token' => Str::random(32),
            'aktif' => true,
        ]);

        $teftis = TeftisPaylasimi::create([
            'firma_id' => $firma->id,
            'user_id' => $user->id,
            'token' => Str::random(40),
            'baslik' => 'Bakanlık Teftişi',
            'aktif' => true,
            'bitis_tarihi' => now()->addDays(5),
        ]);

        $imza = CanliImza::create([
            'user_id' => $user->id,
            'firma_id' => $firma->id,
            'belge_turu' => 'egitim_katilim',
            'belge_baslik' => 'Eğitim İmza',
            'imza_token' => Str::random(32),
        ]);

        $taseron = TaseronBasvurusu::create([
            'firma_id' => $firma->id,
            'unvan' => 'Alt Yüklenici A.Ş.',
            'token' => Str::random(32),
            'durum' => 'link_acik',
        ]);

        $ziyaretci = Ziyaretci::create([
            'firma_id' => $firma->id,
            'token' => Str::random(32),
            'ad_soyad' => 'Ziyaretçi Test',
            'gecerlilik_baslangic' => now()->subHour(),
            'gecerlilik_bitis' => now()->addHours(4),
            'giris_zamani' => now(),
        ]);

        $portalPanel = Panel::make()->id('portal');
        $this->assertTrue($calisan->canAccessPanel($portalPanel));

        // Firmayı soft-delete et
        $firma->delete();
        $calisan->refresh();

        $this->assertFalse($calisan->canAccessPanel($portalPanel));
        $this->get("/bildir/{$qrNokta->token}")->assertNotFound();
        $this->get('/risk-bildir/'.$firma->id.'/'.\App\Support\FirmaRiskBildirimQrUretici::imzaKodu($firma))->assertNotFound();
        $this->get("/teftis/{$teftis->token}")->assertForbidden();
        $this->get("/imza/{$imza->imza_token}")->assertNotFound();
        $this->get("/taseron-basvuru/{$taseron->token}")->assertNotFound();
        $this->get("/ziyaretci/{$ziyaretci->token}")->assertNotFound();
    }

    public function test_portfoy_karne_oncelikli_firmalar_is_tenant_isolated(): void
    {
        $uzmanA = User::factory()->create(['rol' => 'uzman']);
        $uzmanB = User::factory()->create(['rol' => 'uzman']);

        $firmaA = Firma::factory()->create(['user_id' => $uzmanA->id, 'unvan' => 'Alfa A.Ş.', 'calisan_sayisi' => 10]);
        $firmaB = Firma::factory()->create(['user_id' => $uzmanB->id, 'unvan' => 'Beta A.Ş.', 'calisan_sayisi' => 50]);

        $rdB = RiskDegerlendirmesi::create([
            'firma_id' => $firmaB->id,
            'belge_no' => 'RD-B-01',
            'rapor_tarihi' => now(),
            'yontem' => 'fine_kinney',
            'durum' => 'yayinda',
        ]);
        RiskMaddesi::create([
            'risk_degerlendirmesi_id' => $rdB->id,
            'sira' => 1,
            'bolum' => 'Atölye',
            'tehlike' => 'Yüksekte çalışma',
            'risk' => 'Düşme',
            'olasilik' => 6,
            'frekans' => 6,
            'siddet' => 15,
            'puan' => 540,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $sonuc = PortfoyKarne::oncelikliFirmalar($uzmanA->id);
        $sorgular = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $sonuc);
        $this->assertSame($firmaA->id, $sonuc[0]['id']);
        $this->assertSame(0, $sonuc[0]['kritik_risk']);

        // RiskMaddesi sorgusunun firma_id ile filtrelendiğini doğrula
        $riskSorgusu = collect($sorgular)->first(fn (array $q) => str_contains($q['query'], 'risk_maddeleri'));
        $this->assertNotNull($riskSorgusu);
        $this->assertStringContainsString('firma_id', $riskSorgusu['query']);
    }

    public function test_gorev_durumu_osgb_kadro_ve_yasal_takvim_batched_queries_work_accurately(): void
    {
        $user = User::factory()->create(['rol' => 'admin']);
        $igu = IsgProfesyoneli::create([
            'user_id' => $user->id,
            'ad_soyad' => 'Uzman Ahmet',
            'tip' => 'igu',
            'belge_sinifi' => 'A',
            'aktif' => true,
        ]);

        for ($i = 1; $i <= 3; $i++) {
            Firma::factory()->create([
                'user_id' => $user->id,
                'unvan' => "Firma {$i} A.Ş.",
                'igu_id' => $igu->id,
                'tehlike_sinifi' => 'tehlikeli',
                'calisan_sayisi' => 15,
            ]);
        }

        $gorevler = GorevDurumu::gorevler($user);
        $this->assertNotEmpty($gorevler);
        $this->assertSame(3, $gorevler->pluck('firma_id')->unique()->count());

        $karneler = OsgbKadroAnalizi::uzmanKarneleri($user->id);
        $this->assertCount(1, $karneler);
        $this->assertSame(3, $karneler[0]['firma_sayisi']);

        $takvim = YasalTakvim::kalemler($user->id);
        $this->assertNotEmpty($takvim);
        $this->assertSame(3, $takvim->pluck('firma_id')->unique()->count());
    }

    public function test_baslangic_listesi_widget_memoizes_adimlar_per_request(): void
    {
        BaslangicListesiWidget::onbellegiTemizle();
        $user = User::factory()->create(['rol' => 'admin']);
        Firma::factory()->create(['user_id' => $user->id]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $ilk = BaslangicListesiWidget::adimlar($user);
        $ilkSorguSayisi = count(DB::getQueryLog());

        DB::flushQueryLog();
        $ikinci = BaslangicListesiWidget::adimlar($user);
        $ikinciSorguSayisi = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($ilk, $ikinci);
        $this->assertGreaterThan(0, $ilkSorguSayisi);
        $this->assertSame(0, $ikinciSorguSayisi);
    }
}
