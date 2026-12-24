<?php

namespace Tests\Feature;

use App\Filament\Pages\HizliSahaBulgusu;
use App\Filament\Pages\KurulToplantisi;
use App\Models\Calisan;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsKazasiRaporu;
use App\Models\IsyeriHesabi;
use App\Models\MuayeneFormu;
use App\Models\RamakKalaBildirimi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Services\AiDofAnalizServisi;
use App\Services\AiKurulOzetiServisi;
use App\Support\GeminiAnahtarHavuzu;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AiIsgOtomasyonTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        GeminiAnahtarHavuzu::sogumalariTemizle();
    }

    private function sahtePng(string $ad = 'saha-foto.png'): UploadedFile
    {
        $gd = imagecreatetruecolor(32, 32);
        ob_start();
        imagepng($gd);
        $icerik = (string) ob_get_clean();
        imagedestroy($gd);

        return UploadedFile::fake()->createWithContent($ad, $icerik)->mimeType('image/png');
    }

    public function test_ai_devre_disi_iken_dis_istek_atmadan_guvenli_kural_tabanli_oneri_doner(): void
    {
        Http::fake();

        config([
            'services.ai_isg.enabled' => false,
            'services.ai_isg.api_key' => null,
        ]);

        $dofSonuc = app(AiDofAnalizServisi::class)->analizEt(
            null,
            '3. kat platform kenarında korkuluk yok, düşme riski mevcut.',
        );

        $this->assertTrue($dofSonuc['ok']);
        $this->assertFalse($dofSonuc['ai_aktif']);
        $this->assertSame('kural_tabanli', $dofSonuc['kaynak']);
        $this->assertNotEmpty($dofSonuc['uyari']);
        $this->assertStringContainsString('6331', $dofSonuc['mevzuat_dayanagi']);
        $this->assertLessThanOrEqual(40, $dofSonuc['fine_kinney']['siddet']);
        $this->assertContains($dofSonuc['onerilen_termin_gun'], [1, 7, 15, 30]);

        $uzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create(['aktif' => true, 'calisan_sayisi' => 60]);

        $kurulSonuc = app(AiKurulOzetiServisi::class)->ozetUret($firma, (int) now()->year);

        $this->assertTrue($kurulSonuc['ok']);
        $this->assertFalse($kurulSonuc['ai_aktif']);
        $this->assertSame('kural_tabanli', $kurulSonuc['kaynak']);
        $this->assertNotEmpty($kurulSonuc['gundem_maddeleri']);
        $this->assertNotEmpty($kurulSonuc['taslak_metin']);

        Http::assertNothingSent();
    }

    public function test_ai_aktifken_fotograf_analizi_json_parse_eder_siddeti_40_ile_sinirlar_ve_otomatik_kaydetmez(): void
    {
        Storage::fake('public');

        config([
            'services.ai_isg.enabled' => true,
            'services.ai_isg.provider' => 'gemini',
            'services.ai_isg.api_key' => 'test-ai-key-not-real',
            'services.ai_isg.model' => 'gemini-3.5-flash-lite',
            'services.ai_isg.timeout' => 20,
            'services.ai_isg.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);

        $aiJson = json_encode([
            'tehlike_basligi' => 'Korkuluksuz Yüksekte Çalışma Platformu',
            'mevzuat_dayanagi' => '6331 sayılı Kanun m.4; Yapı İşlerinde İSG Yönetmeliği Ek-4',
            'duzeltici_onleyici_faaliyet' => 'Platform kenarına 110 cm korkuluk, ara korkuluk ve eteklik monte edilmelidir.',
            'fine_kinney' => [
                'olasilik' => 6,
                'frekans' => 6,
                // AI 100 dönse bile sistem MEHSE kuralı gereği maks. 40'a sınırlandırmalı!
                'siddet' => 100,
            ],
            'onerilen_termin_gun' => 1,
        ], JSON_UNESCAPED_UNICODE);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => $aiJson]]],
                ]],
            ], 200),
        ]);

        $uzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create(['aktif' => true]);

        $this->actingAs($uzman, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $firma->id)
            ->set('aciklamaMetni', 'Pres üst platformda korkuluk eksik')
            ->set('yeniFotograflar', [$this->sahtePng('platform.png')])
            ->call('aiDofAnalizEt')
            ->assertSet('tehlike', 'Korkuluksuz Yüksekte Çalışma Platformu')
            ->assertSet('yasalGerekce', '6331 sayılı Kanun m.4; Yapı İşlerinde İSG Yönetmeliği Ek-4')
            ->assertSet('aiDofOneri.fine_kinney.siddet', 40)
            ->assertSet('aiDofOneri.fine_kinney.skor', 1440.0)
            ->assertSet('aiDofOneri.onerilen_termin_gun', 1)
            ->assertSee('AI ile Analiz Et (Doldur)')
            ->assertSee('Fine-Kinney: 6×6×40 = 1440');

        // Öneri doğrudan DB'ye kaydedilmez; uzman onayı bekler.
        $this->assertSame(0, SahaBulgusu::count());

        Http::assertSent(function (HttpClientRequest $req): bool {
            $body = json_encode($req->data());

            return $req->hasHeader('x-goog-api-key', 'test-ai-key-not-real')
                && ! str_contains($req->url(), 'test-ai-key-not-real')
                && str_contains((string) $body, 'inline_data');
        });
    }

    public function test_yillik_kurul_ozetinde_kvkk_verileri_ai_istegine_asla_sizmaz(): void
    {
        config([
            'services.ai_isg.enabled' => true,
            'services.ai_isg.provider' => 'gemini',
            'services.ai_isg.api_key' => 'test-ai-key-not-real',
            'services.ai_isg.model' => 'gemini-3.5-flash-lite',
            'services.ai_isg.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);

        $yil = (int) now()->year;
        $uzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create([
            'unvan' => 'KVKK Test Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 75,
            'aktif' => true,
        ]);

        SahaBulgusu::create([
            'firma_id' => $firma->id,
            'kategori' => 'Yüksekte Çalışma',
            'uygunsuzluk' => 'İskele korkuluğu eksik',
            'oncelik' => 'kritik',
            'durum' => 'acik',
        ]);
        RamakKalaBildirimi::create([
            'company_id' => $firma->id,
            'bolum' => 'Depo',
            'aciklama' => 'Palet kayması',
        ]);
        IsKazasiRaporu::create([
            'firma_id' => $firma->id,
            'kaza_tarihi' => now()->toDateString(),
            'olay_ozeti' => 'El kesilmesi',
        ]);
        EgitimKatilim::create([
            'firma_id' => $firma->id,
            'egitim_konusu' => 'Temel İSG',
            'belge_tarihi' => now()->toDateString(),
        ]);
        IsEkipmani::create([
            'firma_id' => $firma->id,
            'ekipman_adi' => 'Kompresör',
            'kategori' => 'basincli_kaplar',
            'sonraki_vize_tarihi' => now()->addMonths(6)->toDateString(),
            'aktif' => true,
        ]);

        // Hassas KVKK sağlık verisi — AI istemine ASLA girmemeli!
        $calisan = Calisan::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Gizli Hasta Kişi',
            'tc_kimlik' => '98765432109',
            'aktif' => true,
        ]);
        MuayeneFormu::create([
            'firma_id' => $firma->id,
            'calisan_id' => $calisan->id,
            'calisan_ad_soyad' => $calisan->ad_soyad,
            'ozgecmis' => 'GIZLI_TANI_SILIKOZIS_999',
            'tetkikler' => ['akciger' => 'AKCIGER_GRAFISI_ANORMAL_888'],
            'ek2' => ['not' => 'EK2_OZEL_SAGLIK_NOTU_777'],
        ]);

        $aiKurulJson = json_encode([
            'gundem_maddeleri' => [
                "{$yil} yılı DÖF ve kritik saha bulguları kapanış değerlendirmesi",
                'Ramak kala ve iş kazası kök neden analizi',
            ],
            'risk_egilimleri' => ['Yüksekte çalışma kategorisinde açık kritik bulgu bulunuyor.'],
            'sonraki_donem_onerileri' => ['Açık kritik DÖF maddeleri için haftalık saha doğrulaması yapılmalıdır.'],
            'taslak_metin' => "{$yil} Yılı Anonim Kurul Faaliyet Özeti Taslağı.",
        ], JSON_UNESCAPED_UNICODE);

        $yakalananIstekGovdesi = '';
        Http::fake([
            'generativelanguage.googleapis.com/*' => function (HttpClientRequest $req) use ($aiKurulJson, &$yakalananIstekGovdesi) {
                $yakalananIstekGovdesi = (string) json_encode($req->data(), JSON_UNESCAPED_UNICODE);

                return Http::response([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => $aiKurulJson]]],
                    ]],
                ], 200);
            },
        ]);

        $this->actingAs($uzman, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(KurulToplantisi::class)
            ->set('firmaId', $firma->id)
            ->set('aiOzetYili', $yil)
            ->call('kurulOzetiUret')
            ->assertSet('aiKurulOzeti.ai_aktif', true)
            ->assertSet('aiKurulOzeti.istatistikler.dof.toplam', 1)
            ->assertSet('aiKurulOzeti.istatistikler.olay.ramak_kala', 1)
            ->assertSet('aiKurulOzeti.istatistikler.olay.is_kazasi', 1)
            ->assertSee('Kurul Gündemi & Yıllık Özet Taslağı Üret');

        // KVKK doğrulaması: T.C., çalışan adı, tanı, tetkik ve EK-2 notu AI isteğinde KESİNLİKLE yok!
        $this->assertNotEmpty($yakalananIstekGovdesi);
        $this->assertStringNotContainsString('98765432109', $yakalananIstekGovdesi);
        $this->assertStringNotContainsString('Gizli Hasta Kişi', $yakalananIstekGovdesi);
        $this->assertStringNotContainsString('GIZLI_TANI_SILIKOZIS_999', $yakalananIstekGovdesi);
        $this->assertStringNotContainsString('AKCIGER_GRAFISI_ANORMAL_888', $yakalananIstekGovdesi);
        $this->assertStringNotContainsString('EK2_OZEL_SAGLIK_NOTU_777', $yakalananIstekGovdesi);
    }

    public function test_isveren_ve_hekim_ai_aksiyonlarina_erisemez_403_alir(): void
    {
        Http::fake();
        config(['services.ai_isg.enabled' => false]);

        $uzmanA = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $uzmanA->sayfaYetkileri()->create(['sayfa_anahtari' => 'hizli-saha-bulgusu']);
        $uzmanA->sayfaYetkileri()->create(['sayfa_anahtari' => 'kurul-toplantisi']);

        $uzmanB = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $hekim = User::factory()->create(['rol' => 'isyeri_hekimi', 'aktif' => true]);

        $firmaA = Firma::factory()->for($uzmanA)->create(['aktif' => true]);
        $firmaB = Firma::factory()->for($uzmanB)->create(['aktif' => true]);

        $isverenA = IsyeriHesabi::firmaIcin($firmaA);
        $isverenA->forceFill(['aktif' => true, 'sifre_degistirmeli' => false])->save();

        // 1) İşveren (isyeri guard) -> her iki AI ucunda da 403 Forbidden
        $this->actingAs($isverenA, 'isyeri')
            ->postJson(route('mehse.ai.dof-analiz'), ['saha_notu' => 'Korkuluk eksik'])
            ->assertForbidden();

        $this->actingAs($isverenA, 'isyeri')
            ->postJson(route('mehse.ai.kurul-ozeti'), ['firma_id' => $firmaA->id])
            ->assertForbidden();

        // 2) İşyeri hekimi -> her iki AI ucunda da 403 Forbidden
        auth('isyeri')->logout();
        $this->actingAs($hekim, 'web')
            ->postJson(route('mehse.ai.dof-analiz'), ['saha_notu' => 'Korkuluk eksik'])
            ->assertForbidden();

        $this->actingAs($hekim, 'web')
            ->postJson(route('mehse.ai.kurul-ozeti'), ['firma_id' => $firmaA->id])
            ->assertForbidden();

        // 3) Uzman A başka kiracının firmasına (Firma B) kurul özeti üretemez (403)
        auth('web')->logout();
        $this->actingAs($uzmanA, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->postJson(route('mehse.ai.kurul-ozeti'), ['firma_id' => $firmaB->id])
            ->assertForbidden();

        // 4) Yetkili Uzman A kendi firması için 200 OK alır
        $this->postJson(route('mehse.ai.dof-analiz'), ['saha_notu' => 'Elektrik panosunda yalıtkan paspas yok'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->postJson(route('mehse.ai.kurul-ozeti'), ['firma_id' => $firmaA->id, 'yil' => (int) now()->year])
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_ai_isg_api_keys_kota_429_durumunda_otomatik_yedek_anahtara_rotasyon_yapar(): void
    {
        config([
            'services.ai_isg.enabled' => true,
            'services.ai_isg.provider' => 'gemini',
            'services.ai_isg.api_key' => null,
            'services.ai_isg.api_keys' => ['anahtar_1', 'anahtar_2', 'anahtar_3'],
            'services.ai_isg.model' => 'gemini-2.5-flash',
            'services.ai_isg.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);

        $this->assertSame(['anahtar_1', 'anahtar_2', 'anahtar_3'], AiDofAnalizServisi::anahtarlar());

        $denenenDofAnahtarlar = [];
        $denenenKurulAnahtarlar = [];
        Http::fake([
            'generativelanguage.googleapis.com/*' => function (HttpClientRequest $req) use (&$denenenDofAnahtarlar, &$denenenKurulAnahtarlar) {
                $key = $req->header('x-goog-api-key')[0] ?? '';
                $kurulMu = str_contains((string) json_encode($req->data()), 'gundem_maddeleri');

                if ($kurulMu) {
                    $denenenKurulAnahtarlar[] = $key;
                } else {
                    $denenenDofAnahtarlar[] = $key;
                }

                if ($key === 'anahtar_1') {
                    return Http::response(['error' => ['message' => 'Quota exceeded']], 429);
                }

                $payload = $kurulMu
                    ? [
                        'gundem_maddeleri' => ['Yedek anahtar kurul gündemi'],
                        'risk_egilimleri' => ['Stabil'],
                        'sonraki_donem_onerileri' => ['Planlı saha turu'],
                        'taslak_metin' => 'Kurul özeti taslağı',
                    ]
                    : [
                        'tehlike_basligi' => 'Yedek Anahtarla Üretilen Tehlike',
                        'mevzuat_dayanagi' => '6331 sayılı Kanun m.4',
                        'duzeltici_onleyici_faaliyet' => 'Yedek anahtar rotasyonu ile öneri üretildi.',
                        'fine_kinney' => ['olasilik' => 3, 'frekans' => 6, 'siddet' => 15],
                        'onerilen_termin_gun' => 7,
                    ];

                return Http::response([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => json_encode($payload, JSON_UNESCAPED_UNICODE)]]],
                    ]],
                ], 200);
            },
        ]);

        $dofSonuc = app(AiDofAnalizServisi::class)->analizEt(null, 'Kompresör emniyet valfi testi eksik');
        $this->assertTrue($dofSonuc['ai_aktif']);
        $this->assertSame('ai', $dofSonuc['kaynak']);
        $this->assertSame('Yedek Anahtarla Üretilen Tehlike', $dofSonuc['tehlike_basligi']);
        $this->assertSame(['anahtar_1', 'anahtar_2'], $denenenDofAnahtarlar);

        $uzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create(['aktif' => true]);

        $kurulSonuc = app(AiKurulOzetiServisi::class)->ozetUret($firma, (int) now()->year);
        $this->assertTrue($kurulSonuc['ai_aktif']);
        $this->assertSame('ai', $kurulSonuc['kaynak']);
        // anahtar_1 60 sn soğumada olduğu için ikinci çağrıda tekrar denenmeden doğrudan sıradaki müsait anahtara geçilir.
        $this->assertTrue(GeminiAnahtarHavuzu::sogumadaMi('anahtar_1'));
        $this->assertSame(['anahtar_2'], $denenenKurulAnahtarlar);
    }
}
