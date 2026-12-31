<?php

namespace Tests\Feature;

use App\Filament\Pages\YapilacakIsler;
use App\Filament\Resources\YasalEvraks\Pages\ListYasalEvraks;
use App\Filament\Widgets\YapilacakIslerWidget;
use App\Models\Calisan;
use App\Models\EgitimKaydi;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsyeriHesabi;
use App\Models\KkdZimmet;
use App\Models\MuayeneFormu;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Models\YasalEvrak;
use App\Support\YapilacakIslerServisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class YapilacakIslerVeYasalEvrakTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $this->actingAs($this->uzman);
    }

    public function test_yasal_evrak_kalan_gun_ve_durum_rozetleri_dogru_hesaplanir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['aktif' => true]);
        $bugun = Carbon::create(2026, 12, 31)->startOfDay();

        $dolmus = YasalEvrak::create([
            'firma_id' => $firma->id,
            'kategori' => 'ruhsat',
            'baslik' => 'İşyeri Açma Ruhsatı',
            'bitis_tarihi' => $bugun->copy()->subDays(9)->toDateString(),
            'hatirlatma_gun' => 30,
        ]);

        $yaklasan = YasalEvrak::create([
            'firma_id' => $firma->id,
            'kategori' => 'sozlesme',
            'baslik' => 'Kira Sözleşmesi',
            'bitis_tarihi' => $bugun->copy()->addDays(14)->toDateString(),
            'hatirlatma_gun' => 30,
        ]);

        $gecerli = YasalEvrak::create([
            'firma_id' => $firma->id,
            'kategori' => 'sertifika',
            'baslik' => 'ISO 45001 Belgesi',
            'bitis_tarihi' => $bugun->copy()->addDays(120)->toDateString(),
            'hatirlatma_gun' => 30,
        ]);

        $rDolmus = $dolmus->durumRozeti($bugun);
        $this->assertSame('suresi_doldu', $rDolmus['kod']);
        $this->assertSame('danger', $rDolmus['renk']);
        $this->assertSame('Süresi Doldu (9 gün)', $rDolmus['etiket']);

        $rYaklasan = $yaklasan->durumRozeti($bugun);
        $this->assertSame('yaklasiyor', $rYaklasan['kod']);
        $this->assertSame('warning', $rYaklasan['renk']);
        $this->assertSame('Yaklaşıyor (14 gün)', $rYaklasan['etiket']);

        $rGecerli = $gecerli->durumRozeti($bugun);
        $this->assertSame('gecerli', $rGecerli['kod']);
        $this->assertSame('success', $rGecerli['renk']);
        $this->assertSame('Geçerli (120 gün)', $rGecerli['etiket']);

        // Hızlı yenileme sonrası durum geçerli olmalı
        $dolmus->yenile($bugun->copy()->addYear(), $bugun, 'RUH-2027-01');
        $this->assertSame('gecerli', $dolmus->fresh()->takipDurumu($bugun));
        $this->assertSame('RUH-2027-01', $dolmus->fresh()->belge_no);
    }

    public function test_yapilacak_isler_kuyrugu_tum_kaynaklari_en_acilden_baslayarak_siralar(): void
    {
        $bugun = Carbon::today();
        $firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Örnek Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'aktif' => true,
        ]);

        // 1) Eğitim süresi 12 gün geçmiş, muayenesi geçerli (+6 ay)
        $cEgitim = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Ali Eğitim', 'aktif' => true]);
        EgitimKaydi::create([
            'calisan_id' => $cEgitim->id,
            'tur' => 'temel_isg',
            'tarih' => $bugun->copy()->subYear()->subDays(12)->toDateString(),
        ]);
        MuayeneFormu::create([
            'firma_id' => $firma->id,
            'calisan_id' => $cEgitim->id,
            'muayene_tarihi' => $bugun->copy()->subMonths(6)->toDateString(),
        ]);

        // 2) DÖF termini 5 gün geçmiş
        SahaBulgusu::create([
            'firma_id' => $firma->id,
            'uygunsuzluk' => 'İskele korkuluğu eksik',
            'durum' => 'acik',
            'termin' => $bugun->copy()->subDays(5)->toDateString(),
        ]);

        // 3) Ekipman periyodik kontrolü 2 gün geçmiş
        IsEkipmani::create([
            'firma_id' => $firma->id,
            'ekipman_adi' => 'Tavan Vinci #1',
            'kategori' => 'kaldirma_iletme',
            'son_muayene_tarihi' => $bugun->copy()->subYear()->subDays(2)->toDateString(),
            'sonraki_vize_tarihi' => $bugun->copy()->subDays(2)->toDateString(),
            'aktif' => true,
        ]);

        // 4) Sağlık muayenesi 3 gün içinde dolacak (eğitimi geçerli)
        $cMuayene = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Veli Muayene', 'aktif' => true]);
        EgitimKaydi::create([
            'calisan_id' => $cMuayene->id,
            'tur' => 'temel_isg',
            'tarih' => $bugun->copy()->subMonths(4)->toDateString(),
        ]);
        MuayeneFormu::create([
            'firma_id' => $firma->id,
            'calisan_id' => $cMuayene->id,
            'muayene_tarihi' => $bugun->copy()->subYear()->addDays(3)->toDateString(),
        ]);

        // 5) KKD yenilemesine 8 gün kalmış
        KkdZimmet::create([
            'firma_id' => $firma->id,
            'calisan_id' => $cMuayene->id,
            'tur' => 'Emniyet Kemeri',
            'durum' => 'teslim_edildi',
            'teslim_tarihi' => $bugun->copy()->subYear()->toDateString(),
            'yenileme_tarihi' => $bugun->copy()->addDays(8)->toDateString(),
        ]);

        // 6) Yasal Evrak bitişine 15 gün kalmış (hatirlatma_gun = 30)
        YasalEvrak::create([
            'firma_id' => $firma->id,
            'kategori' => 'ortam_olcum',
            'baslik' => 'Gürültü Ortam Ölçüm Raporu',
            'bitis_tarihi' => $bugun->copy()->addDays(15)->toDateString(),
            'hatirlatma_gun' => 30,
            'durum' => 'aktif',
        ]);

        // Listeye GİRMEMESİ gereken güncel yasal evrak (+90 gün)
        YasalEvrak::create([
            'firma_id' => $firma->id,
            'kategori' => 'ruhsat',
            'baslik' => 'Güncel Ruhsat',
            'bitis_tarihi' => $bugun->copy()->addDays(90)->toDateString(),
            'hatirlatma_gun' => 30,
            'durum' => 'aktif',
        ]);

        $kuyruk = YapilacakIslerServisi::kuyruk($this->uzman, $bugun);

        $this->assertCount(6, $kuyruk);
        $this->assertSame([-12, -5, -2, 3, 8, 15], $kuyruk->pluck('kalan_gun')->all());
        $this->assertSame(['egitim', 'dof', 'ekipman', 'muayene', 'kkd', 'yasal_evrak'], $kuyruk->pluck('kategori')->all());
        $this->assertSame(['gecikmis', 'gecikmis', 'gecikmis', 'acil', 'yaklasan', 'yaklasan'], $kuyruk->pluck('oncelik')->all());

        $ozet = YapilacakIslerServisi::ozet($kuyruk);
        $this->assertSame(3, $ozet['gecikmis']);
        $this->assertSame(3, $ozet['otuz_gun']);
        $this->assertSame(1, $ozet['yasal_evrak']);
        $this->assertSame(6, $ozet['toplam']);
    }

    public function test_rol_izolasyonu_ve_kvkk_korunur(): void
    {
        $bugun = Carbon::today();
        $baskaUzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $hekim = User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI, 'unvan' => 'isyeri_hekimi', 'aktif' => true]);

        $benimFirmam = Firma::factory()->for($this->uzman)->create(['unvan' => 'Benim Firmam', 'tehlike_sinifi' => 'cok_tehlikeli', 'aktif' => true]);
        $baskaFirma = Firma::factory()->for($baskaUzman)->create(['unvan' => 'Başkasının Firması', 'tehlike_sinifi' => 'cok_tehlikeli', 'aktif' => true]);

        // Hekim sadece benimFirmam'a atanmış
        DB::table('kullanici_firmalar')->insert([
            'user_id' => $hekim->id,
            'firma_id' => $benimFirmam->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Benim firmamda muayenesi yaklaşan çalışan (gizli klinik notlu!) + DÖF + Yasal Evrak
        $calisan = Calisan::factory()->for($benimFirmam)->create(['ad_soyad' => 'Zeynep Personel', 'aktif' => true]);
        MuayeneFormu::create([
            'firma_id' => $benimFirmam->id,
            'calisan_id' => $calisan->id,
            'muayene_tarihi' => $bugun->copy()->subYear()->addDays(5)->toDateString(),
            'ozgecmis' => 'GIZLI_HEKIM_KLINIK_NOTU_KVKK',
        ]);
        SahaBulgusu::create([
            'firma_id' => $benimFirmam->id,
            'uygunsuzluk' => 'Topraklama eksik',
            'durum' => 'acik',
            'termin' => $bugun->copy()->subDays(1)->toDateString(),
        ]);
        YasalEvrak::create([
            'firma_id' => $benimFirmam->id,
            'kategori' => 'ruhsat',
            'baslik' => 'Benim Ruhsatım',
            'bitis_tarihi' => $bugun->copy()->addDays(5)->toDateString(),
        ]);

        // Başkasının firmasında gecikmiş evrak + muayene
        $baskaCalisan = Calisan::factory()->for($baskaFirma)->create(['ad_soyad' => 'Gizli Başka Personel', 'aktif' => true]);
        MuayeneFormu::create([
            'firma_id' => $baskaFirma->id,
            'calisan_id' => $baskaCalisan->id,
            'muayene_tarihi' => $bugun->copy()->subYears(2)->toDateString(),
        ]);
        YasalEvrak::create([
            'firma_id' => $baskaFirma->id,
            'kategori' => 'sozlesme',
            'baslik' => 'Başkasının Gizli Sözleşmesi',
            'bitis_tarihi' => $bugun->copy()->subDays(3)->toDateString(),
        ]);

        // 1) Uzman: yalnızca kendi firmasını görür, klinik not görmez
        $uzmanKuyruk = YapilacakIslerServisi::kuyruk($this->uzman, $bugun);
        $this->assertTrue($uzmanKuyruk->every(fn ($k) => $k['firma_id'] === $benimFirmam->id));
        $this->assertStringNotContainsString('GIZLI_HEKIM_KLINIK_NOTU_KVKK', json_encode($uzmanKuyruk->all()));
        $this->assertStringNotContainsString('Başkasının Gizli Sözleşmesi', json_encode($uzmanKuyruk->all()));

        // 2) Hekim: yalnızca atandığı firmadaki muayene kategorisini görür (DÖF / Yasal Evrak / başka firma yok)
        $hekimKuyruk = YapilacakIslerServisi::kuyruk($hekim, $bugun);
        $this->assertCount(1, $hekimKuyruk);
        $this->assertSame('muayene', $hekimKuyruk->first()['kategori']);
        $this->assertSame($benimFirmam->id, $hekimKuyruk->first()['firma_id']);

        // 3) İşveren: yalnızca kendi firmasını görür, hekim klinik notu sızmaz
        $isveren = IsyeriHesabi::create([
            'firma_id' => $benimFirmam->id,
            'ad_soyad' => 'İşveren Yetkilisi',
            'eposta' => 'isveren@benimfirma.test',
            'sifre' => Hash::make('Sifre123!'),
            'aktif' => true,
            'sifre_degistirme_zorunlu' => false,
        ]);
        $isverenKuyruk = YapilacakIslerServisi::kuyruk($isveren, $bugun);
        $this->assertTrue($isverenKuyruk->every(fn ($k) => $k['firma_id'] === $benimFirmam->id));
        $this->assertStringNotContainsString('GIZLI_HEKIM_KLINIK_NOTU_KVKK', json_encode($isverenKuyruk->all()));

        // 4) YasalEvrak Filament Resource tablosu da başkasının kaydını göstermez
        Livewire::test(ListYasalEvraks::class)
            ->assertOk()
            ->assertSee('Benim Ruhsatım')
            ->assertDontSee('Başkasının Gizli Sözleşmesi');
    }

    public function test_dashboard_widget_ve_yapilacak_isler_sayfasi_filtreleme_calisir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['aktif' => true]);
        YasalEvrak::create([
            'firma_id' => $firma->id,
            'kategori' => 'ruhsat',
            'baslik' => 'Yangın İtfaiye Raporu',
            'bitis_tarihi' => now()->addDays(10)->toDateString(),
        ]);
        SahaBulgusu::create([
            'firma_id' => $firma->id,
            'uygunsuzluk' => 'Acil çıkış kapısı kilitli',
            'durum' => 'acik',
            'termin' => now()->subDays(2)->toDateString(),
        ]);

        Livewire::test(YapilacakIslerWidget::class)
            ->assertOk()
            ->assertSee('Yangın İtfaiye Raporu')
            ->assertSee('Acil çıkış kapısı kilitli')
            ->call('kategoriSec', 'yasal_evrak')
            ->assertSee('Yangın İtfaiye Raporu')
            ->assertDontSee('Acil çıkış kapısı kilitli');

        Livewire::test(YapilacakIsler::class)
            ->assertOk()
            ->assertSee('Yangın İtfaiye Raporu')
            ->set('kategori', 'dof')
            ->assertSee('Acil çıkış kapısı kilitli')
            ->assertDontSee('Yangın İtfaiye Raporu');
    }

    public function test_artisan_yapilacak_isler_ozet_komutu_dry_run_ve_kurulum_calisir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Cron Test A.Ş.', 'aktif' => true]);
        YasalEvrak::create([
            'firma_id' => $firma->id,
            'kategori' => 'sozlesme',
            'baslik' => 'Hizmet Sözleşmesi',
            'bitis_tarihi' => now()->subDays(4)->toDateString(),
        ]);

        $this->artisan('mehse:yapilacak-isler-ozet')
            ->expectsOutputToContain('DRY-RUN')
            ->assertSuccessful();

        $this->assertSame(0, $this->uzman->notifications()->count());

        $this->artisan('mehse:yapilacak-isler-ozet', ['--send' => true])
            ->expectsOutputToContain('SEND')
            ->assertSuccessful();

        $this->assertSame(1, $this->uzman->notifications()->count());

        $this->artisan('kurulum:yasal-evrak')
            ->expectsOutputToContain('KURULUM_TAMAM')
            ->assertSuccessful();

        $events = app(\Illuminate\Console\Scheduling\Schedule::class)->events();
        $ozetGorevi = collect($events)->first(fn ($e) => $e->description === 'mehse:yapilacak-isler-ozet');
        $this->assertNotNull($ozetGorevi);
        $this->assertSame('45 8 * * 1', $ozetGorevi->expression);
        $this->assertSame('Europe/Istanbul', $ozetGorevi->timezone);
    }
}
