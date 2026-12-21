<?php

namespace Tests\Feature;

use App\Filament\Pages\HapYonetimi;
use App\Models\User;
use App\Support\HapOfisGorevleriServisi;
use App\Support\HapYonetimServisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class HapOfisGorevleriTest extends TestCase
{
    use RefreshDatabase;

    /** Sayfa testleri gerçek HAP dosyasına yazmasın: geçici storage + gerçek verinin kopyası */
    private function geciciStorage(): string
    {
        $gercek = HapYonetimServisi::veriYolu();
        $kok = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_ofis_test_'.uniqid();
        File::ensureDirectoryExists($kok.'/app/private/hap');
        $this->app->useStoragePath($kok);
        if (is_file($gercek)) {
            File::copy($gercek, HapYonetimServisi::veriYolu());
        }
        $this->assertStringStartsWith($kok, HapYonetimServisi::veriYolu());

        return $kok;
    }

    public function test_sayfa_ofis_sekmesiyle_acilir_ve_gorev_isaretlenir(): void
    {
        $kok = $this->geciciStorage();
        $this->actingAs(User::factory()->create(['rol' => 'sahip', 'aktif' => true, 'name' => 'Sinan EMRE']));

        try {
            $sayfa = Livewire::test(HapYonetimi::class)
                ->assertSet('aktifSekme', 'ofis')
                ->assertSee('HAP Ofisi Görevleri')
                ->assertSee('Personel Değişikliği Bildir')
                ->assertSee('Değişiklik ve Güncelleme Kayıt Çizelgesi');

            $mevcut = (bool) ($sayfa->get('veri')['ofis_gorevleri']['hap_teslim']['yapildi'] ?? false);
            $sayfa->set('ofisNotlar.hap_teslim', 'EBYS 999')->call('ofisGorevIsaretle', 'hap_teslim');
            $kayit = json_decode(file_get_contents(HapYonetimServisi::veriYolu()), true);
            $this->assertSame(! $mevcut, $kayit['ofis_gorevleri']['hap_teslim']['yapildi']);

            // Ekip değişikliği: boş ad eklenmez; dolu ad bekler; toplu işlenince Tablo 2'ye düşer
            $once = count($kayit['degisiklik_kayitlari'] ?? []);
            $sayfa->call('ofisEkipDegisikligiBildir');
            $this->assertCount(0, $sayfa->get('veri')['bekleyen_ekip_degisiklikleri'] ?? []);
            $sayfa->set('ofisDegisimKisi', 'Test KİŞİ')->set('ofisDegisimEski', '2. Afet Timi')->call('ofisEkipDegisikligiBildir')
                ->call('ofisEkipDegisiklikleriniIsle');
            $kayit = json_decode(file_get_contents(HapYonetimServisi::veriYolu()), true);
            $this->assertSame([], $kayit['bekleyen_ekip_degisiklikleri']);
            $this->assertCount($once + 1, $kayit['degisiklik_kayitlari']);
            $this->assertSame('Sinan EMRE', end($kayit['degisiklik_kayitlari'])['isleyen']);

            // İdari değişiklik OYE sihirbazına yönlendirir
            $sayfa->set('ofisDegisimIdari', true)->call('ofisEkipDegisikligiBildir')->assertSet('aktifSekme', 'oye');
        } finally {
            File::deleteDirectory($kok);
        }
    }

    /** @return array<string, mixed> */
    private function veri(): array
    {
        return [
            'yillik_ayarlar' => [
                'plan_yili' => '2027',
                'tatbikat_masabasi_tarih' => '2027 takvimi belirlenecek',
                'tatbikat_saha_tarih' => '',
            ],
            'mevzuat_takvimi' => [
                ['donem' => 'Ocak 1. Hafta', 'durum' => 'Bekliyor'],
                ['donem' => 'En Geç 15 Ocak', 'durum' => 'Bekliyor'],
                ['donem' => 'En Geç 15 Şubat', 'durum' => 'Bekliyor'],
                ['donem' => 'Her Tatbikattan >= 5 Gün Önce', 'durum' => 'Bekliyor'],
                ['donem' => '3 Aylık Periyotlar', 'durum' => 'Bekliyor'],
                ['donem' => 'Temmuz & Ocak', 'durum' => 'Bekliyor'],
            ],
            'eksikler_listesi' => [['madde' => 'x', 'tamamlandi' => false]],
            'oye_teblig_kayitlari' => [],
            'degisiklik_kayitlari' => [],
        ];
    }

    /** @param array<string, mixed> $liste */
    private function bul(array $liste, string $kod): array
    {
        foreach ($liste['gruplar'] as $grup => $gorevler) {
            foreach ($gorevler as $g) {
                if ($g['kod'] === $kod) {
                    return $g + ['grup' => $grup];
                }
            }
        }
        $this->fail("Görev bulunamadı: {$kod}");
    }

    public function test_gorevler_son_tarihe_gore_gruplanir(): void
    {
        $liste = HapOfisGorevleriServisi::liste($this->veri(), Carbon::parse('2026-12-21', 'Europe/Istanbul'));

        $teslim = $this->bul($liste, 'hap_teslim');
        $this->assertSame('bu_ay', $teslim['grup']);
        $this->assertSame(25, $teslim['kalan_gun']);
        $this->assertSame('15.01.2027', $teslim['son_tarih']);
        $this->assertSame('yaklasan', $this->bul($liste, 'ekip_toplu_temmuz')['grup']);
        $this->assertSame('surekli', $this->bul($liste, 'komisyon_tutanak')['grup']);
        $this->assertSame('surekli', $this->bul($liste, 'acik_eksikler')['grup']);
        $this->assertSame('tamamlanan', $this->bul($liste, 'teblig_bekleyen')['grup']);

        $sonra = HapOfisGorevleriServisi::liste($this->veri(), Carbon::parse('2027-01-20', 'Europe/Istanbul'));
        $this->assertSame('gecikmis', $this->bul($sonra, 'hap_teslim')['grup']);
        $this->assertSame(count($sonra['gruplar']['gecikmis']), $sonra['sayac']['gecikmis']);
    }

    public function test_isaretle_yapildi_ve_geri_al_takvimi_senkronlar(): void
    {
        $veri = HapOfisGorevleriServisi::isaretle($this->veri(), 'hap_teslim', 'EBYS 12345 ile gönderildi', 'Sinan EMRE');

        $this->assertTrue($veri['ofis_gorevleri']['hap_teslim']['yapildi']);
        $this->assertSame('EBYS 12345 ile gönderildi', $veri['ofis_gorevleri']['hap_teslim']['not']);
        $this->assertSame('Sinan EMRE', $veri['ofis_gorevleri']['hap_teslim']['isleyen']);
        $this->assertNotSame('', $veri['ofis_gorevleri']['hap_teslim']['tarih']);
        $this->assertSame('Tamamlandı', $veri['mevzuat_takvimi'][1]['durum']);
        $this->assertSame('tamamlanan', $this->bul(HapOfisGorevleriServisi::liste($veri), 'hap_teslim')['grup']);

        $veri = HapOfisGorevleriServisi::isaretle($veri, 'hap_teslim');
        $this->assertFalse($veri['ofis_gorevleri']['hap_teslim']['yapildi']);
        $this->assertSame('Bekliyor', $veri['mevzuat_takvimi'][1]['durum']);

        $this->expectException(RuntimeException::class);
        HapOfisGorevleriServisi::isaretle($veri, 'acik_eksikler');
    }

    public function test_tatbikat_duyurusu_tarihten_bes_gun_once(): void
    {
        $veri = $this->veri();
        $veri['yillik_ayarlar']['tatbikat_saha_tarih'] = '15.03.2027';
        $liste = HapOfisGorevleriServisi::liste($veri, Carbon::parse('2026-12-21', 'Europe/Istanbul'));

        $this->assertSame('10.03.2027', $this->bul($liste, 'tatbikat_duyuru_saha')['son_tarih']);
        $this->assertNull($this->bul($liste, 'tatbikat_duyuru_masabasi')['son_tarih']);
        $this->assertSame('surekli', $this->bul($liste, 'tatbikat_duyuru_masabasi')['grup']);
    }

    public function test_ekip_degisikligi_bekletilir_ve_toplu_islenir(): void
    {
        $veri = HapOfisGorevleriServisi::ekipDegisikligiEkle($this->veri(), [
            'kisi' => 'Ayşe YILMAZ', 'eski_gorev' => '3. Afet Timi', 'yeni_gorev' => 'Ayrıldı', 'neden' => 'Tayin',
        ]);
        $this->assertCount(1, $veri['bekleyen_ekip_degisiklikleri']);
        $this->assertSame('surekli', $this->bul(HapOfisGorevleriServisi::liste($veri), 'ekip_bekleyen')['grup']);

        $sonuc = HapOfisGorevleriServisi::ekipDegisiklikleriniIsle($veri, 'Sinan EMRE');
        $this->assertSame(1, $sonuc['sayi']);
        $this->assertSame([], $sonuc['veri']['bekleyen_ekip_degisiklikleri']);
        $this->assertCount(1, $sonuc['veri']['degisiklik_kayitlari']);
        $this->assertStringContainsString('Ayşe YILMAZ', $sonuc['veri']['degisiklik_kayitlari'][0]['konu']);
        $this->assertSame('Sinan EMRE', $sonuc['veri']['degisiklik_kayitlari'][0]['isleyen']);

        $this->expectException(RuntimeException::class);
        HapOfisGorevleriServisi::ekipDegisikligiEkle($this->veri(), ['kisi' => '  ']);
    }

    public function test_eski_veri_ve_yeni_yil_sifirlama(): void
    {
        $liste = HapOfisGorevleriServisi::liste(['yillik_ayarlar' => ['plan_yili' => 'yok']]);
        $this->assertNotEmpty($liste['gruplar']['surekli']);

        $veri = HapOfisGorevleriServisi::isaretle($this->veri(), 'ofis_envanter');
        $veri = HapOfisGorevleriServisi::ekipDegisikligiEkle($veri, ['kisi' => 'Ali']);
        $veri = HapOfisGorevleriServisi::yeniYilaSifirla($veri);
        $this->assertSame([], $veri['ofis_gorevleri']);
        // Bekleyen ekip değişiklikleri henüz işlenmedi: yeni yıla taşınır
        $this->assertCount(1, $veri['bekleyen_ekip_degisiklikleri']);
    }
}
