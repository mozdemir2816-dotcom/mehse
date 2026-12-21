<?php

namespace Tests\Feature;

use App\Filament\Pages\IsverenTebligleri;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\Teblig;
use App\Models\TebligLogu;
use App\Models\User;
use App\Support\GercekIp;
use App\Support\TebligBelgesiUretici;
use App\Support\TebligServisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class IsverenTebligHukukiIspatTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    private IsyeriHesabi $isyeriHesap;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Mail::fake();

        $this->uzman = User::factory()->create(['name' => 'Mehmet Özdemir']);
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Anadolu İnşaat A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '41.00.01',
            'isveren_ad' => 'Ali Veli',
            'eposta' => 'isveren@anadolu.test',
        ]);
        $this->isyeriHesap = IsyeriHesabi::firmaIcin($this->firma);
        $this->actingAs($this->uzman);
    }

    public function test_cloudflare_ve_proxy_gercek_ip_okuma_kurallari(): void
    {
        $cfReq = Request::create('/isyeri/tebligler', 'GET', [], [], [], [
            'REMOTE_ADDR' => '172.68.10.5',
            'HTTP_CF_CONNECTING_IP' => '185.12.34.56',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9, 172.68.10.5',
        ]);
        $this->assertSame('185.12.34.56', GercekIp::al($cfReq));

        $xffReq = Request::create('/isyeri/tebligler', 'GET', [], [], [], [
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9, 10.0.0.1',
        ]);
        $this->assertSame('203.0.113.9', GercekIp::al($xffReq));

        $sahteReq = Request::create('/isyeri/tebligler', 'GET', [], [], [], [
            'REMOTE_ADDR' => '198.51.100.7',
            'HTTP_CF_CONNECTING_IP' => 'gecersiz-ip-degeri',
        ]);
        $this->assertSame('198.51.100.7', GercekIp::al($sahteReq));

        // [K1] Cloudflare / yerel vekil olmayan doğrudan istemci başlık yazarak IP sahteleyemez.
        $sahteCf = Request::create('/isyeri/tebligler', 'GET', [], [], [], [
            'REMOTE_ADDR' => '198.51.100.7',
            'HTTP_CF_CONNECTING_IP' => '185.12.34.56',
            'HTTP_X_FORWARDED_FOR' => '1.2.3.4',
        ]);
        $this->assertSame('198.51.100.7', GercekIp::al($sahteCf));

        // [K1] Zincirin başına istemcinin eklediği sahte adres atlanır: sağdan ilk güvenilmeyen alınır.
        $zincir = Request::create('/isyeri/tebligler', 'GET', [], [], [], [
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 203.0.113.9, 10.0.0.2',
        ]);
        $this->assertSame('203.0.113.9', GercekIp::al($zincir));
    }

    public function test_gonderilen_teblig_sha256_ile_kilitlenir_degistirilemez_ve_silinemez(): void
    {
        $teblig = TebligServisi::taslakOlustur($this->firma, $this->uzman, [
            'category' => 'DOF_EKSIKLIK',
            'title' => 'İskele Korkuluk Eksikliği Bildirimi',
            'content' => 'B blok dış cephe iskelesinde korkuluk ve topuk levhası eksikliği tespit edilmiştir.',
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $dosya = UploadedFile::fake()->createWithContent('kanit.pdf', '%PDF-1.4 sahte kanit icerigi');
        $ek = TebligServisi::ekEkle($teblig, $dosya);

        $this->assertSame(64, strlen($ek->file_hash));
        Storage::disk('local')->assertExists($ek->file_path);

        $teblig = TebligServisi::gonder($teblig, $this->uzman);

        $this->assertSame('SENT', $teblig->status);
        $this->assertSame(64, strlen((string) $teblig->content_hash));
        $this->assertTrue($teblig->butunlukDogrula());
        $this->assertStringContainsString('(TRT / UTC+3)', Teblig::trTarihSaat($teblig->sent_at));

        // 1. Gönderilmiş tebliğin içeriği değiştirilemez
        $this->expectException(LogicException::class);
        $teblig->update(['content' => 'Sonradan değiştirilmeye çalışılan metin']);
    }

    public function test_gonderilen_teblig_ek_ve_loglar_silinemez_duzeltme_tebligi_yayinlanir(): void
    {
        $teblig = TebligServisi::taslakOlustur($this->firma, $this->uzman, [
            'category' => 'GENEL',
            'title' => 'Genel İSG Uyarı Tebliği',
            'content' => 'Saha içinde baret ve yelek kullanımı zorunludur; eksiklikler giderilmelidir.',
        ]);
        $ek = TebligServisi::ekEkle($teblig, UploadedFile::fake()->createWithContent('rapor.pdf', '%PDF-1.4 rapor'));
        $teblig = TebligServisi::gonder($teblig, $this->uzman);

        // Gönderilmiş tebliğ silinemez
        try {
            $teblig->delete();
            $this->fail('Gönderilmiş tebliğ silinebildi!');
        } catch (LogicException $e) {
            $this->assertStringContainsString('silinemez', $e->getMessage());
        }

        // Ek dosya silinemez
        try {
            $ek->delete();
            $this->fail('Gönderilmiş tebliğ eki silinebildi!');
        } catch (LogicException $e) {
            $this->assertStringContainsString('silinemez', $e->getMessage());
        }

        // İspat günlüğü (teblig_loglari) güncellenemez ve silinemez
        $log = $teblig->loglar()->firstOrFail();
        try {
            $log->update(['ip_address' => '1.1.1.1']);
            $this->fail('teblig_loglari güncellenebildi!');
        } catch (LogicException $e) {
            $this->assertStringContainsString('değiştirilemez', $e->getMessage());
        }

        try {
            $log->delete();
            $this->fail('teblig_loglari silinebildi!');
        } catch (LogicException $e) {
            $this->assertStringContainsString('silinemez', $e->getMessage());
        }

        // Silmek yerine İptal / Düzeltme Tebliği yayınlanır
        $duzeltme = TebligServisi::iptalDuzeltmeYayinla(
            $teblig,
            $this->uzman,
            'Düzeltme: Genel İSG Uyarı Tebliği',
            'Önceki tebliğdeki termin tarihi 15.12.2026 olarak güncellenmiştir.',
        );

        $this->assertSame($teblig->id, $duzeltme->parent_teblig_id);
        $this->assertSame('SENT', $duzeltme->status);
        $this->assertTrue($teblig->loglar()->where('event_type', 'CANCELLED')->exists());
    }

    public function test_hayati_tehlike_tebliginde_viewed_otp_tebellug_ve_pdf_ispat_akisi(): void
    {
        $teblig = TebligServisi::taslakOlustur($this->firma, $this->uzman, [
            'category' => 'HAYATI_TEHLIKE',
            'title' => 'Yüksekte Çalışma Yaşam Hattı Eksikliği — İş Durdurma',
            'content' => 'Çatı kenarında yaşam hattı kurulmadan çalışma kesinlikle durdurulmalıdır.',
        ]);
        $teblig = TebligServisi::gonder($teblig, $this->uzman);

        $isverenReq = Request::create('/isyeri/tebligler', 'POST', [], [], [], [
            'HTTP_CF_CONNECTING_IP' => '95.70.120.44',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 TestBrowser/1.0',
        ]);

        // 1. Görüntüleme (VIEWED + gerçek IP + UA)
        $teblig = TebligServisi::goruntule($teblig, $this->isyeriHesap, $isverenReq);
        $this->assertSame('VIEWED', $teblig->status);
        $viewLog = $teblig->loglar()->where('event_type', 'VIEWED')->firstOrFail();
        $this->assertSame('95.70.120.44', $viewLog->ip_address);
        $this->assertSame('Mozilla/5.0 TestBrowser/1.0', $viewLog->user_agent);

        // 2. HAYATI_TEHLIKE için OTP olmadan onay reddedilir
        try {
            TebligServisi::tebellugEt($teblig, $this->isyeriHesap, 'Ali Veli', true, null, $isverenReq);
            $this->fail('OTP olmadan hayati tehlike tebliği onaylandı!');
        } catch (LogicException $e) {
            $this->assertStringContainsString('OTP', $e->getMessage());
        }

        // 3. OTP üret + yanlış kod reddedilir + doğru kodla ACKNOWLEDGED
        $otp = TebligServisi::otpGonder($teblig, $this->isyeriHesap, $isverenReq);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $otp);
        $this->assertTrue($teblig->loglar()->where('event_type', 'OTP_SENT')->exists());

        try {
            TebligServisi::tebellugEt($teblig->fresh(), $this->isyeriHesap, 'Ali Veli', true, '000000', $isverenReq);
            $this->fail('Yanlış OTP kabul edildi!');
        } catch (LogicException $e) {
            $this->assertStringContainsString('hatalıdır', $e->getMessage());
        }

        $teblig = TebligServisi::tebellugEt($teblig->fresh(), $this->isyeriHesap, 'Ali Veli', true, $otp, $isverenReq);
        $this->assertSame('ACKNOWLEDGED', $teblig->status);
        $this->assertNotNull($teblig->acknowledged_at);
        $this->assertSame('Ali Veli', $teblig->acknowledged_by_name);

        $ackLog = $teblig->loglar()->where('event_type', 'ACKNOWLEDGED')->firstOrFail();
        $this->assertTrue((bool) ($ackLog->metadata['otp_verified'] ?? false));
        $this->assertSame('95.70.120.44', $ackLog->ip_address);

        // 4. İspat PDF çıktısı + PDF_DOWNLOADED logu
        $pdfYanit = TebligBelgesiUretici::pdf($teblig, $this->isyeriHesap, $isverenReq);
        $this->assertSame('application/pdf', $pdfYanit->headers->get('content-type'));
        $this->assertTrue($teblig->loglar()->where('event_type', 'PDF_DOWNLOADED')->exists());
    }

    public function test_cevapsiz_tebliglerde_24_saat_ve_3_gun_otomatik_hatirlatma_calisir(): void
    {
        // Hayati tehlike: 25 saat önce gönderilmiş → REMINDER_SENT almalı
        $hayati = TebligServisi::taslakOlustur($this->firma, $this->uzman, [
            'category' => 'HAYATI_TEHLIKE',
            'title' => 'Acil Gaz Kaçağı Uyarısı',
            'content' => 'Kazan dairesinde gaz kaçağı tespiti sonrası acil tahliye ve müdahale gereklidir.',
        ]);
        $hayati = TebligServisi::gonder($hayati, $this->uzman);
        \Illuminate\Support\Facades\DB::table('tebligler')
            ->where('id', $hayati->id)
            ->update(['sent_at' => now()->subHours(25)]);

        // Genel: 2 gün önce gönderilmiş → henüz 3 gün dolmadı, hatırlatma almamalı
        $erken = TebligServisi::taslakOlustur($this->firma, $this->uzman, [
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Yangın Tüpü Bakım Bildirimi',
            'content' => 'Kat koridorundaki yangın tüplerinin dolum tarihleri yaklaşmaktadır.',
        ]);
        $erken = TebligServisi::gonder($erken, $this->uzman);
        \Illuminate\Support\Facades\DB::table('tebligler')
            ->where('id', $erken->id)
            ->update(['sent_at' => now()->subDays(2)]);

        // Genel: 4 gün önce gönderilmiş → 3 günü geçti, REMINDER_SENT almalı
        $gecikmis = TebligServisi::taslakOlustur($this->firma, $this->uzman, [
            'category' => 'EGITIM_UYARI',
            'title' => 'Yıllık İSG Eğitim Süre Uyarısı',
            'content' => 'Çalışanların yıllık periyodik İSG eğitim süresi dolmak üzeredir.',
        ]);
        $gecikmis = TebligServisi::gonder($gecikmis, $this->uzman);
        \Illuminate\Support\Facades\DB::table('tebligler')
            ->where('id', $gecikmis->id)
            ->update(['sent_at' => now()->subDays(4)]);

        Artisan::call('isg:send-unacknowledged-teblig-reminders');

        $this->assertTrue($hayati->loglar()->where('event_type', 'REMINDER_SENT')->exists());
        $this->assertFalse($erken->loglar()->where('event_type', 'REMINDER_SENT')->exists());
        $this->assertTrue($gecikmis->loglar()->where('event_type', 'REMINDER_SENT')->exists());

        // Tekrar çalıştırıldığında mükerrer hatırlatma üretmez
        $this->assertSame(0, TebligServisi::hatirlatmalariCalistir());
    }

    public function test_coklu_kiraci_ek_dosya_izolasyonu_ve_ekran_renderi(): void
    {
        $teblig = TebligServisi::taslakOlustur($this->firma, $this->uzman, [
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Elektrik Panosu Topraklama Eksikliği',
            'content' => 'Ana dağıtım panosunda kaçak akım rölesi ve yalıtkan paspas eksikliği vardır.',
        ]);
        $ek = TebligServisi::ekEkle($teblig, UploadedFile::fake()->createWithContent('pano.pdf', '%PDF-1.4 pano'));
        $teblig = TebligServisi::gonder($teblig, $this->uzman);

        // Kendi uzmanı ekranı açabilir ve eki indirebilir
        Livewire::test(IsverenTebligleri::class)
            ->set('firmaId', $this->firma->id)
            ->assertOk()
            ->assertSee($teblig->teblig_no);

        $this->get(route('mehse.teblig-ek', $ek))->assertOk();

        // Başka bir kiracı (uzman) bu eki indiremez (403)
        $baskaUzman = User::factory()->kisitli()->create();
        $this->actingAs($baskaUzman);
        $this->get(route('mehse.teblig-ek', $ek))->assertForbidden();

        // İşveren kendi panelinden görebilir ve eki indirebilir
        auth('web')->logout();
        $this->actingAs($this->isyeriHesap, 'isyeri');
        $this->get('/isyeri/tebligler')->assertOk()->assertSee($teblig->teblig_no);
        $this->get(route('mehse.teblig-ek', $ek))->assertOk();
    }

    public function test_controller_ve_servis_idor_korumasi_cf_ip_utc_ve_duzenleme_engeli(): void
    {
        $teblig = TebligServisi::taslakOlustur($this->firma, $this->uzman, [
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Yüksekte Çalışma Yaşam Hattı Eksikliği',
            'content' => 'Çatı bakım alanında yatay yaşam hattı ve paraşüt tipi emniyet kemeri kullanımı sağlanmalıdır.',
            'due_date' => now()->addDays(7)->toDateString(),
        ]);

        // 1. Atanmamış İSG uzmanı gönderemez veya görüntüleyemez (IDOR → 403)
        $atanmamisUzman = User::factory()->kisitli()->create();
        $this->actingAs($atanmamisUzman, 'web');
        $this->postJson(route('mehse.teblig.gonder', $teblig))->assertForbidden();
        $this->getJson(route('mehse.teblig.goruntule', $teblig))->assertForbidden();
        $this->get(route('mehse.teblig.pdf', $teblig))->assertForbidden();

        // 2. Yetkili İSG uzmanı gönderir → SENT + SHA-256 + düzenleme engeli
        $this->actingAs($this->uzman, 'web');
        $this->withServerVariables(['HTTP_CF_CONNECTING_IP' => '185.10.20.30'])
            ->postJson(route('mehse.teblig.gonder', $teblig))
            ->assertOk()
            ->assertJsonPath('status', 'SENT');

        $teblig->refresh();
        $this->assertSame(64, strlen((string) $teblig->content_hash));
        $this->assertTrue($teblig->butunlukDogrula());
        $sentLog = $teblig->loglar()->where('event_type', 'SENT')->firstOrFail();
        $this->assertSame('185.10.20.30', $sentLog->ip_address);
        $this->assertNotEmpty($sentLog->metadata['sent_at_utc'] ?? null);

        // Gönderilmiş kaydı düzenleme denemesi engellenir
        try {
            $teblig->update(['title' => 'Değiştirilmeye Çalışılan Başlık']);
            $this->fail('Gönderilmiş tebliğ düzenlenebildi!');
        } catch (LogicException $e) {
            $this->assertStringContainsString('değiştirilemez', $e->getMessage());
        }

        // 3. Firmaya atanmış (kullanici_firmalar) başka bir uzman tebliği görebilir
        \Illuminate\Support\Facades\DB::table('kullanici_firmalar')->insert([
            'user_id' => $atanmamisUzman->id,
            'firma_id' => $this->firma->id,
        ]);
        $this->actingAs($atanmamisUzman, 'web');
        $this->getJson(route('mehse.teblig.goruntule', $teblig))
            ->assertOk()
            ->assertJsonPath('teblig_no', $teblig->teblig_no);

        // 4. Başka bir firmanın işvereni bu kayda erişemez veya onaylayamaz (IDOR → 403)
        $baskaFirma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Başka Firma Ltd.']);
        $baskaIsyeri = IsyeriHesabi::firmaIcin($baskaFirma);
        auth('web')->logout();
        $this->actingAs($baskaIsyeri, 'isyeri');
        $this->getJson(route('mehse.teblig.goruntule', $teblig))->assertForbidden();
        $this->postJson(route('mehse.teblig.tebellug', $teblig), [
            'onaylayan_ad' => 'Yetkisiz Kişi',
            'onay_kutusu' => true,
        ])->assertForbidden();

        // Servis katmanında da doğrudan çağrıda AuthorizationException fırlatır
        try {
            TebligServisi::tebellugEt($teblig, $baskaIsyeri, 'Yetkisiz Kişi', true);
            $this->fail('Servis katmanı yetkisiz işvereni engellemedi!');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // 5. İlgili firmanın yetkili işvereni tebliği açar (CF-Connecting-IP → VIEWED) ve tebellüğ eder (XFF → ACKNOWLEDGED + UTC)
        $this->actingAs($this->isyeriHesap, 'isyeri');
        $this->withServerVariables(['HTTP_CF_CONNECTING_IP' => '185.77.88.99'])
            ->getJson(route('mehse.teblig.goruntule', $teblig))
            ->assertOk()
            ->assertJsonPath('status', 'VIEWED');

        $viewedLog = $teblig->loglar()->where('event_type', 'VIEWED')->latest('id')->firstOrFail();
        $this->assertSame('185.77.88.99', $viewedLog->ip_address);
        $this->assertNotEmpty($viewedLog->metadata['viewed_at_utc'] ?? null);

        $this->withServerVariables([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '195.44.55.66, 10.0.0.1',
        ])->postJson(route('mehse.teblig.tebellug', $teblig), [
            'onaylayan_ad' => 'Ali Veli',
            'onay_kutusu' => true,
        ])->assertOk()
            ->assertJsonPath('status', 'ACKNOWLEDGED');

        $ackLog = $teblig->loglar()->where('event_type', 'ACKNOWLEDGED')->firstOrFail();
        $this->assertSame('195.44.55.66', $ackLog->ip_address);
        $this->assertNotEmpty($ackLog->metadata['acknowledged_at_utc'] ?? null);
        $this->assertStringEndsWith('+00:00', (string) $ackLog->metadata['acknowledged_at_utc']);

        // 6. Onay anında A4 PDF otomatik üretilip sunucuda (private local disk) saklanır ve PDF İndir rotası bunu sunar
        $arsivYolu = TebligBelgesiUretici::arsivYolu($teblig);
        Storage::disk('local')->assertExists($arsivYolu);
        $this->assertStringStartsWith('%PDF-', (string) Storage::disk('local')->get($arsivYolu));
        $this->assertTrue($teblig->loglar()->where('event_type', 'PDF_ARCHIVED')->exists());

        $pdfYanit = $this->get(route('mehse.teblig.pdf', $teblig));
        $pdfYanit->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfYanit->headers->get('Content-Type'));
    }
}
