<?php

namespace Tests\Feature;

use App\Filament\Pages\Ayarlar;
use App\Jobs\WhatsAppBildirimGonderJob;
use App\Models\Calisan;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsyeriHesabi;
use App\Models\MuayeneFormu;
use App\Models\SahaBulgusu;
use App\Models\Teblig;
use App\Models\User;
use App\Models\WhatsAppLogu;
use App\Services\WhatsAppServisi;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsAppBildirimTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_telefon_numarasi_turkiye_formatina_normalize_edilir(): void
    {
        $this->assertSame('905321112233', WhatsAppServisi::telefonNormalize('05321112233'));
        $this->assertSame('905321112233', WhatsAppServisi::telefonNormalize('0 (532) 111 22 33'));
        $this->assertSame('905424445566', WhatsAppServisi::telefonNormalize('+90 542-444-55-66'));
        $this->assertSame('905559998877', WhatsAppServisi::telefonNormalize('5559998877'));
        $this->assertSame('905051234567', WhatsAppServisi::telefonNormalize('0090 505 123 45 67'));
        $this->assertSame('905301112233', WhatsAppServisi::telefonNormalize('905301112233'));

        // Sabit hat veya eksik numara reddedilir
        $this->assertNull(WhatsAppServisi::telefonNormalize('0212 444 55 66'));
        $this->assertNull(WhatsAppServisi::telefonNormalize('532111'));
        $this->assertNull(WhatsAppServisi::telefonNormalize(''));
    }

    public function test_enabled_false_iken_api_cagrisi_yapilmaz_guvenli_atlanir_ve_loga_yazilir(): void
    {
        Http::fake();

        config([
            'services.whatsapp.enabled' => false,
            'services.whatsapp.token' => 'gizli-test-token-123',
            'services.whatsapp.phone_number_id' => '109876543210',
            'services.whatsapp.api_version' => 'v21.0',
            'services.whatsapp.timeout' => 10,
        ]);

        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->for($uzman)->create(['unvan' => 'Pasif Test A.Ş.']);

        WhatsAppBildirimGonderJob::dispatchSync(
            telefon: '0532 111 22 33',
            sablonAdi: 'isg_teblig_hatirlatma',
            parametreler: ['Pasif Test A.Ş.', 'TB-2026-0001', '3 gündür onay bekliyor', 'https://mehse.com/isyeri/tebligler'],
            tur: 'teblig',
            firmaId: $firma->id,
            dedupAnahtari: 'teblig:test:pasif',
        );

        Http::assertNothingSent();

        $log = WhatsAppLogu::sole();
        $this->assertSame($firma->id, $log->firma_id);
        $this->assertSame('905321112233', $log->hedef_telefon);
        $this->assertSame('teblig', $log->tur);
        $this->assertSame('isg_teblig_hatirlatma', $log->sablon_adi);
        $this->assertSame(WhatsAppLogu::DURUM_ATLANDI, $log->durum);
        $this->assertNull($log->meta_message_id);
        $this->assertStringContainsString('WHATSAPP_ENABLED=false', (string) $log->hata_mesaji);
    }

    public function test_enabled_true_iken_meta_graph_api_cagrilir_ve_meta_message_id_kaydedilir(): void
    {
        Http::fake([
            'https://graph.facebook.com/v21.0/998877665544/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'contacts' => [['input' => '905321112233', 'wa_id' => '905321112233']],
                'messages' => [['id' => 'wamid.HBgMOTA1MzIxMTEyMjMzVAgARGBI']],
            ], 200),
        ]);

        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.token' => 'EAA_TEST_PERMANENT_TOKEN',
            'services.whatsapp.phone_number_id' => '998877665544',
            'services.whatsapp.api_version' => 'v21.0',
            'services.whatsapp.timeout' => 10,
            'services.whatsapp.template_lang' => 'tr',
        ]);

        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->for($uzman)->create(['unvan' => 'Aktif Sanayi A.Ş.']);

        $job = new WhatsAppBildirimGonderJob(
            telefon: '+90 (532) 111 22 33',
            sablonAdi: 'isg_dof_termin_hatirlatma',
            parametreler: ['Aktif Sanayi A.Ş.', '2 açık DÖF kaydının termini 3 gün içinde doluyor', 'https://mehse.com/isyeri'],
            tur: 'dof',
            firmaId: $firma->id,
            dedupAnahtari: 'dof:test:aktif',
        );

        $this->assertSame(3, $job->tries);
        $this->assertSame([60, 300, 900], $job->backoff);

        $job->handle(app(WhatsAppServisi::class));

        Http::assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->url() === 'https://graph.facebook.com/v21.0/998877665544/messages'
                && $request->hasHeader('Authorization', 'Bearer EAA_TEST_PERMANENT_TOKEN')
                && ($body['messaging_product'] ?? null) === 'whatsapp'
                && ($body['to'] ?? null) === '905321112233'
                && ($body['type'] ?? null) === 'template'
                && ($body['template']['name'] ?? null) === 'isg_dof_termin_hatirlatma'
                && ($body['template']['language']['code'] ?? null) === 'tr'
                && count($body['template']['components'][0]['parameters'] ?? []) === 3;
        });

        $log = WhatsAppLogu::sole();
        $this->assertSame(WhatsAppLogu::DURUM_GONDERILDI, $log->durum);
        $this->assertSame('wamid.HBgMOTA1MzIxMTEyMjMzVAgARGBI', $log->meta_message_id);
        $this->assertNull($log->hata_mesaji);
    }

    public function test_gunluk_hatirlatma_komutu_bes_turu_gonderir_ayni_gun_mukerrer_engeller_ve_kvkk_korur(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-23 09:00:00', 'Europe/Istanbul'));

        $gonderilenIstekler = [];
        Http::fake([
            'https://graph.facebook.com/v21.0/554433221100/messages' => function (Request $request) use (&$gonderilenIstekler) {
                $gonderilenIstekler[] = $request->data();

                return Http::response([
                    'messaging_product' => 'whatsapp',
                    'messages' => [['id' => 'wamid.TEST_'.count($gonderilenIstekler)]],
                ], 200);
            },
        ]);

        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.token' => 'EAA_TEST_SCANNER_TOKEN',
            'services.whatsapp.phone_number_id' => '554433221100',
            'services.whatsapp.api_version' => 'v21.0',
            'services.whatsapp.timeout' => 10,
            'services.whatsapp.template_lang' => 'tr',
        ]);

        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->for($uzman)->create([
            'unvan' => 'KVKK Güvenli Metal A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'telefon' => '0533 222 33 44',
            'aktif' => true,
        ]);

        IsyeriHesabi::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Ahmet İşveren',
            'eposta' => 'isveren@kvkkmetal.test',
            'telefon' => '0533 222 33 44',
            'sifre' => Hash::make('Sifre123!'),
            'aktif' => true,
        ]);

        // 1) 4 gün önce gönderilmiş, henüz onaylanmamış İşveren Tebliği
        Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Yüksekte Çalışma Önlemleri',
            'content' => 'Korkuluk eksikliklerinin giderilmesi.',
            'status' => 'SENT',
            'sent_at' => now('UTC')->subDays(4),
            'receiver_phone' => '0533 222 33 44',
        ]);

        // 2) Termini 3 gün içinde dolacak açık DÖF + gecikmiş açık DÖF
        SahaBulgusu::create([
            'firma_id' => $firma->id,
            'uygunsuzluk' => 'Pano önü yalıtkan paspas eksik',
            'durum' => 'acik',
            'termin' => '2026-12-26',
        ]);
        SahaBulgusu::create([
            'firma_id' => $firma->id,
            'uygunsuzluk' => 'Yangın dolabı erişim engeli',
            'durum' => 'acik',
            'termin' => '2026-12-20',
        ]);

        // 3) 30 gün sonra süresi dolacak ekipman periyodik kontrolü
        IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'kaldirma',
            'tip' => 'forklift',
            'ekipman_adi' => 'Forklift 3 Ton',
            'aktif' => true,
            'son_muayene_tarihi' => '2026-01-22',
            'sonraki_vize_tarihi' => '2027-01-22',
        ]);

        // 4) 7 gün sonra yenilemesi gelen eğitim (çok tehlikeli = 1 yıl geçerlilik)
        EgitimKatilim::create([
            'firma_id' => $firma->id,
            'belge_tarihi' => '2025-12-30',
        ]);

        // 5) 7 gün sonra muayene tarihi yaklaşan çalışan — hassas tıbbi tanı, tetkik ve T.C. içerir!
        $calisan = Calisan::factory()->for($firma)->create([
            'ad_soyad' => 'Gizli Hasta Çalışan',
            'tc' => '12345678901',
            'aktif' => true,
        ]);
        MuayeneFormu::create([
            'firma_id' => $firma->id,
            'calisan_id' => $calisan->id,
            'calisan_ad_soyad' => 'Gizli Hasta Çalışan',
            'calisan_tc' => '12345678901',
            'muayene_turu' => 'periyodik',
            'muayene_tarihi' => '2025-12-30',
            'onerilen_kontrol_tarihi' => '2026-12-30',
            'ozgecmis' => 'GIZLI_AKCIGER_TANISI_999',
            'tetkikler' => ['odyometri' => 'ODYOMETRI_KAYIP_45DB'],
        ]);

        // 1. Çalıştırma
        $this->artisan('isg:whatsapp-hatirlatma-gonder', ['--tarih' => '2026-12-23'])
            ->assertSuccessful();

        // Beklenen 6 gönderim: 1 teblig + 2 dof (yaklasan_3g + gecikmis) + 1 periyodik (30g) + 1 egitim (7g) + 1 muayene (7g)
        $this->assertSame(6, WhatsAppLogu::count());
        $this->assertSame(6, count($gonderilenIstekler));
        $this->assertSame(6, WhatsAppLogu::where('durum', WhatsAppLogu::DURUM_GONDERILDI)->count());

        foreach (['teblig', 'dof', 'periyodik', 'egitim', 'muayene'] as $tur) {
            $this->assertDatabaseHas('whatsapp_loglari', [
                'firma_id' => $firma->id,
                'tur' => $tur,
                'durum' => WhatsAppLogu::DURUM_GONDERILDI,
            ]);
        }

        // KVKK doğrulaması: gönderilen HİÇBİR payload'da tanı, tetkik, T.C. kimlik no veya hasta adı olmamalı!
        $tumPayloadMetni = json_encode($gonderilenIstekler, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('GIZLI_AKCIGER_TANISI_999', (string) $tumPayloadMetni);
        $this->assertStringNotContainsString('ODYOMETRI_KAYIP_45DB', (string) $tumPayloadMetni);
        $this->assertStringNotContainsString('12345678901', (string) $tumPayloadMetni);
        $this->assertStringNotContainsString('Gizli Hasta Çalışan', (string) $tumPayloadMetni);
        $this->assertStringContainsString('1 çalışan için periyodik muayene tarihi 7 gün içinde yaklaşıyor', (string) $tumPayloadMetni);

        // 2. Çalıştırma (aynı gün): dedup sebebiyle HİÇ yeni istek veya log eklenmemeli!
        $oncekiSayi = count($gonderilenIstekler);
        $this->artisan('isg:whatsapp-hatirlatma-gonder', ['--tarih' => '2026-12-23'])
            ->assertSuccessful();

        $this->assertSame($oncekiSayi, count($gonderilenIstekler));
        $this->assertSame(6, WhatsAppLogu::count());
    }

    public function test_ayarlar_whatsapp_bolumu_gizli_anahtar_sizdirmaz_ve_test_butonu_sadece_sahip_admine_aciktir(): void
    {
        Http::fake([
            'https://graph.facebook.com/v21.0/112233445566/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.AYARLAR_TEST_01']],
            ], 200),
        ]);

        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.token' => 'COK_GIZLI_META_TOKEN_XYZ987',
            'services.whatsapp.phone_number_id' => '112233445566',
            'services.whatsapp.business_account_id' => '778899001122',
            'services.whatsapp.webhook_verify_token' => 'COK_GIZLI_WEBHOOK_XYZ',
            'services.whatsapp.api_version' => 'v21.0',
            'services.whatsapp.timeout' => 10,
        ]);

        $sahip = User::factory()->create(['rol' => 'sahip', 'aktif' => true, 'telefon' => '0532 555 66 77']);
        $this->actingAs($sahip);

        // Ayarlar sayfası açılır, WhatsApp bölümü görünür, gerçek token/webhook değeri HTML'e ASLA basılmaz
        $this->get(Ayarlar::getUrl())
            ->assertOk()
            ->assertSee('WhatsApp Bildirim &amp; Test', false)
            ->assertSee('Tanımlı')
            ->assertDontSee('COK_GIZLI_META_TOKEN_XYZ987')
            ->assertDontSee('COK_GIZLI_WEBHOOK_XYZ');

        // Sahip rolü test mesajı gönderebilir
        Livewire::test(Ayarlar::class)
            ->callAction('whatsappTestGonder', [
                'telefon' => '0532 555 66 77',
                'sablon_adi' => 'hello_world',
            ])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('whatsapp_loglari', [
            'tur' => 'test',
            'hedef_telefon' => '905325556677',
            'sablon_adi' => 'hello_world',
            'durum' => WhatsAppLogu::DURUM_GONDERILDI,
            'meta_message_id' => 'wamid.AYARLAR_TEST_01',
        ]);

        // Normal uzman/üye test aksiyonunu göremez
        $uzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $this->actingAs($uzman);

        Livewire::test(Ayarlar::class)
            ->assertActionHidden('whatsappTestGonder');
    }

    public function test_console_zamanlayicida_whatsapp_hatirlatma_her_gun_09_00_istanbul_olarak_kayitli(): void
    {
        $olay = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) ($e->description ?? ''), 'isg:whatsapp-hatirlatma-gonder'));

        $this->assertNotNull($olay, 'isg:whatsapp-hatirlatma-gonder zamanlayıcıda bulunamadı.');
        $this->assertSame('0 9 * * *', $olay->expression);
        $this->assertSame('Europe/Istanbul', $olay->timezone);
        $this->assertTrue($olay->withoutOverlapping);
    }
}
