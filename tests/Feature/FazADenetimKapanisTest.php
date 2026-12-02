<?php

namespace Tests\Feature;

use App\Filament\Pages\IsIzinFormu;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsIzinFormu as IsIzinFormuModel;
use App\Models\KurulToplantisi;
use App\Models\MuayeneFormu;
use App\Models\RiskDegerlendirmesi;
use App\Models\TatbikatTutanagi;
use App\Models\User;
use App\Support\FirmaEvrakZipUretici;
use App\Support\KomutaFirma;
use App\Support\RiskDegerlendirmesiUretici;
use App\Support\YasalSaklama;
use App\Support\YasalTakvim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class FazADenetimKapanisTest extends TestCase
{
    use RefreshDatabase;

    public function test_kvkk_m6_zip_izolasyonu_is_degisikligi_ve_yasal_saklama(): void
    {
        $this->assertArrayHasKey('is_degisikligi', config('isg.muayene.muayene_turleri'));

        $ref = Carbon::parse('2026-01-01');
        $this->assertSame('2041-01-01', YasalSaklama::bitisTarihi($ref, false)->toDateString());
        $this->assertSame('2066-01-01', YasalSaklama::bitisTarihi($ref, true)->toDateString());
        $this->assertTrue(YasalSaklama::saklamaSuresiDevamEdiyorMu($ref, true));

        $iguUye = User::factory()->create(['rol' => 'uye', 'unvan' => 'igu_a']);
        $hekimUye = User::factory()->create(['rol' => 'uye', 'unvan' => 'isyeri_hekimi']);
        $firma = Firma::factory()->for($iguUye)->create();
        \Illuminate\Support\Facades\DB::table('kullanici_firmalar')->insert([
            'user_id' => $hekimUye->id,
            'firma_id' => $firma->id,
        ]);

        MuayeneFormu::create([
            'firma_id' => $firma->id,
            'muayene_turu' => 'is_degisikligi',
            'muayene_tarihi' => now()->toDateString(),
            'ad_soyad' => 'Test Çalışan',
        ]);

        // Hekim olmayan İGU üye için tıbbi MuayeneFormu ZIP seçeneklerinden gizlenmeli
        $this->actingAs($iguUye);
        $secenekIgu = FirmaEvrakZipUretici::secenekler($firma);
        $this->assertFalse(collect(array_keys($secenekIgu))->contains(fn ($k) => str_contains($k, 'MuayeneFormu')));

        // Hekim üye için görünür olmalı
        $this->actingAs($hekimUye);
        $secenekHekim = FirmaEvrakZipUretici::secenekler($firma);
        $this->assertTrue(collect(array_keys($secenekHekim))->contains(fn ($k) => str_contains($k, 'MuayeneFormu')));
    }

    public function test_isg_kurulu_nisap_hesabi_dogru_calisir(): void
    {
        $uzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create(['calisan_sayisi' => 60]);

        $eksik = KurulToplantisi::create([
            'firma_id' => $firma->id,
            'tarih' => now()->toDateString(),
            'katilimcilar' => [
                ['ad_soyad' => 'A', 'kurul_gorevi' => 'Başkan', 'katildi' => true],
                ['ad_soyad' => 'B', 'kurul_gorevi' => 'İGU', 'katildi' => true],
                ['ad_soyad' => 'C', 'kurul_gorevi' => 'Hekim', 'katildi' => false],
                ['ad_soyad' => 'D', 'kurul_gorevi' => 'Temsilci', 'katildi' => false],
                ['ad_soyad' => 'E', 'kurul_gorevi' => 'İK', 'katildi' => false],
            ],
        ]);
        $this->assertFalse($eksik->nisapSaglandiMi());

        $tam = KurulToplantisi::create([
            'firma_id' => $firma->id,
            'tarih' => now()->toDateString(),
            'katilimcilar' => [
                ['ad_soyad' => 'A', 'kurul_gorevi' => 'Başkan', 'katildi' => true],
                ['ad_soyad' => 'B', 'kurul_gorevi' => 'İGU', 'katildi' => true],
                ['ad_soyad' => 'C', 'kurul_gorevi' => 'Hekim', 'katildi' => true],
                ['ad_soyad' => 'D', 'kurul_gorevi' => 'Temsilci', 'katildi' => false],
                ['ad_soyad' => 'E', 'kurul_gorevi' => 'İK', 'katildi' => false],
            ],
        ]);
        $this->assertTrue($tam->nisapSaglandiMi());
    }

    public function test_risk_degerlendirmesi_ozel_politika_gruplarini_otomatik_sayar(): void
    {
        $uzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create();

        Calisan::create(['firma_id' => $firma->id, 'ad_soyad' => 'Genç İşçi', 'dogum_tarihi' => now()->subYears(17)->toDateString(), 'aktif' => true]);
        Calisan::create(['firma_id' => $firma->id, 'ad_soyad' => 'Gebe Çalışan', 'ozel_durum' => 'Gebe / emziren', 'aktif' => true]);
        Calisan::create(['firma_id' => $firma->id, 'ad_soyad' => 'Engelli Çalışan', 'ozel_durum' => 'Engelli personel', 'aktif' => true]);

        $rd = RiskDegerlendirmesi::create([
            'firma_id' => $firma->id,
            'belge_no' => 'RD-2026-01',
            'yontem' => 'fine_kinney',
            'rapor_tarihi' => now()->toDateString(),
        ]);

        $veri = RiskDegerlendirmesiUretici::veri($rd, true);
        $this->assertSame(1, $veri['ozelPolitika']['genc']);
        $this->assertSame(1, $veri['ozelPolitika']['gebe_emziren']);
        $this->assertSame(1, $veri['ozelPolitika']['engelli']);
    }

    public function test_kapali_alan_ptw_gaz_olcumu_kilidi_calisir(): void
    {
        $uzman = User::factory()->create();
        $this->actingAs($uzman);
        $firma = Firma::factory()->for($uzman)->create();

        $tehlikeli = IsIzinFormuModel::create([
            'firma_id' => $firma->id,
            'izin_no' => 'PTW-2026-01',
            'izin_turleri' => ['kapali_alan'],
            'durum' => 'onay_bekliyor',
            'onay1_durum' => 'bekliyor',
            'onay2_durum' => 'bekliyor',
            'onay1_ad' => 'Ali Formen',
            'onay2_ad' => 'Veli İGU',
            'baslangic' => now(),
            'bitis' => now()->addHours(4),
            'kontroller' => ['_olcum' => ['gaz_o2' => '17.0', 'gaz_lel' => '2']],
        ]);

        Livewire::test(IsIzinFormu::class, ['firmaId' => $firma->id])
            ->call('onayla', $tehlikeli->id, 1);

        $this->assertSame('bekliyor', $tehlikeli->fresh()->onay1_durum);

        // Güvenli ölçümle onay verilebilmeli
        $tehlikeli->update(['kontroller' => ['_olcum' => ['gaz_o2' => '20.9', 'gaz_lel' => '0']]]);
        Livewire::test(IsIzinFormu::class, ['firmaId' => $firma->id])
            ->call('onayla', $tehlikeli->id, 1);

        $this->assertSame('onayladi', $tehlikeli->fresh()->onay1_durum);
    }

    public function test_maden_tatbikat_periyodu_6_ay_ve_komuta_firma_oturumu_senkron(): void
    {
        $uzman = User::factory()->create();
        $this->actingAs($uzman);

        $maden = Firma::factory()->for($uzman)->create(['nace_kodu' => '05.10.01', 'tehlike_sinifi' => 'cok_tehlikeli']);
        TatbikatTutanagi::create([
            'firma_id' => $maden->id,
            'tatbikat_tarihi' => '2026-01-10',
            'durum' => 'yapildi',
        ]);

        $kalemler = collect(YasalTakvim::firmaKalemleri($maden));
        $tatbikat = $kalemler->firstWhere('baslik', 'Acil durum tatbikatı');
        $this->assertNotNull($tatbikat);
        $this->assertSame('2026-07-10', $tatbikat['tarih']->toDateString());

        KomutaFirma::sec($maden->id);
        $this->assertSame($maden->id, KomutaFirma::oturumdaki());
        $this->assertSame($maden->id, session('ziyaret_firma'));
    }
}
