<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriEvraklari;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Notifications\DofOnayaGonderildiBildirimi;
use App\Support\DofOnayServisi;
use App\Support\FirmaRiskBildirimQrUretici;
use App\Support\GeminiIstemci;
use App\Support\GuvenliFoto;
use App\Support\TebligServisi;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpIstegi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

/** 10.12.2026 güvenlik / dayanıklılık denetimi düzeltmeleri (K1–K5, O1–O8). */
class Denetim10AralikDuzeltmeleriTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Mail::fake();

        $this->uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $this->firma = Firma::factory()->for($this->uzman)->create(['aktif' => true, 'eposta' => 'isveren@ornek.test']);
        $this->actingAs($this->uzman);
    }

    public function test_k3_zamanlayicida_kuyruk_isleyicisi_her_dakika_ve_cakismasiz_calisir(): void
    {
        $gorev = collect(Schedule::events())->first(fn ($e) => $e->description === 'queue:work');

        $this->assertNotNull($gorev, 'queue:work zamanlayıcıda yok');
        $this->assertSame('* * * * *', $gorev->expression);
        $this->assertTrue($gorev->withoutOverlapping);

        foreach (['model:prune', 'mehse:telefon-bildirimi', 'mehse:yedekle'] as $ad) {
            $this->assertTrue(collect(Schedule::events())->first(fn ($e) => $e->description === $ad)->withoutOverlapping, $ad);
        }
    }

    public function test_o7_kuyruklu_bildirimler_3_deneme_ve_artan_bekleme_kullanir(): void
    {
        $bulgu = SahaBulgusu::create(['firma_id' => $this->firma->id, 'uygunsuzluk' => 'Deneme', 'durum' => 'acik']);
        $bildirim = new DofOnayaGonderildiBildirimi($bulgu);

        $this->assertSame(3, $bildirim->tries);
        $this->assertSame([60, 300], $bildirim->backoff());
    }

    public function test_k4_gemini_anahtari_adreste_degil_baslikta_gider(): void
    {
        config(['services.gemini.key' => 'GIZLI-ANAHTAR-123', 'services.gemini.yedek_modeller' => []]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '{"a":1}']]], 'finishReason' => 'STOP']]])]);

        $yanit = GeminiIstemci::post(['contents' => [['parts' => [['text' => 'k4 deneme']]]]], 10);

        $this->assertSame(['a' => 1], GeminiIstemci::json($yanit));
        Http::assertSent(fn (HttpIstegi $r) => ! str_contains($r->url(), 'GIZLI-ANAHTAR-123')
            && ! str_contains($r->url(), 'key=')
            && $r->header('x-goog-api-key') === ['GIZLI-ANAHTAR-123']);
    }

    public function test_o8_kesilen_yanit_iki_kat_sinirla_bir_kez_yeniden_istenir(): void
    {
        config(['services.gemini.key' => 'x', 'services.gemini.yedek_modeller' => []]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
            ->push(['candidates' => [['content' => ['parts' => [['text' => '{"maddeler":[{"a":']]], 'finishReason' => 'MAX_TOKENS']]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => '{"maddeler":[{"a":1}]}']]], 'finishReason' => 'STOP']]]),
        ]);

        $yanit = GeminiIstemci::post([
            'contents' => [['parts' => [['text' => 'o8 deneme']]]],
            'generationConfig' => ['maxOutputTokens' => 4096],
        ], 10);

        $this->assertSame(['maddeler' => [['a' => 1]]], GeminiIstemci::json($yanit));
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpIstegi $r) => data_get($r->data(), 'generationConfig.maxOutputTokens') === 8192);
    }

    public function test_o8_json_cozucu_kod_citi_ve_aciklama_metnini_tolere_eder_bozugu_reddeder(): void
    {
        $this->assertSame(['x' => 1], GeminiIstemci::jsonCoz("İşte sonuç:\n```json\n{\"x\": 1}\n```\nKolay gelsin."));
        $this->assertSame([1, 2], GeminiIstemci::jsonCoz('Liste: [1, 2] tamam.'));
        $this->assertNull(GeminiIstemci::jsonCoz('{"maddeler":[{"a":'));
        $this->assertNull(GeminiIstemci::jsonCoz(''));
    }

    public function test_k5_otp_bes_yanlis_denemede_iptal_olur_ve_ucuncuden_fazla_kod_istenemez(): void
    {
        $hesap = IsyeriHesabi::firmaIcin($this->firma);
        $teblig = TebligServisi::gonder(TebligServisi::taslakOlustur($this->firma, $this->uzman, [
            'category' => 'HAYATI_TEHLIKE',
            'title' => 'Yaşam hattı eksik',
            'content' => 'Çatı kenarında yaşam hattı kurulmadan çalışma durdurulmalıdır.',
        ]), $this->uzman);

        $kod = TebligServisi::otpGonder($teblig, $hesap);
        $yanlis = $kod === '111111' ? '222222' : '111111';

        for ($i = 1; $i <= 4; $i++) {
            try {
                TebligServisi::tebellugEt($teblig->fresh(), $hesap, 'Ali Veli', true, $yanlis);
                $this->fail('Yanlış kod kabul edildi');
            } catch (LogicException $e) {
                $this->assertStringContainsString('Kalan deneme hakkı: '.(5 - $i), $e->getMessage());
            }
        }

        try {
            TebligServisi::tebellugEt($teblig->fresh(), $hesap, 'Ali Veli', true, $yanlis);
            $this->fail('5. yanlış kod kabul edildi');
        } catch (LogicException $e) {
            $this->assertStringContainsString('iptal edildi', $e->getMessage());
        }

        $this->assertNull($teblig->fresh()->otp_code_hash);
        $this->assertSame(5, $teblig->loglar()->where('event_type', 'OTP_FAILED')->count());

        // Doğru kod artık işe yaramaz (iptal edildi)
        try {
            TebligServisi::tebellugEt($teblig->fresh(), $hesap, 'Ali Veli', true, $kod);
            $this->fail('İptal edilmiş kod kabul edildi');
        } catch (LogicException) {
            $this->assertNotSame('ACKNOWLEDGED', $teblig->fresh()->status);
        }

        TebligServisi::otpGonder($teblig->fresh(), $hesap);
        TebligServisi::otpGonder($teblig->fresh(), $hesap);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Çok fazla doğrulama kodu');
        TebligServisi::otpGonder($teblig->fresh(), $hesap);
    }

    public function test_o1_isveren_evraklari_formu_kaniti_gizli_diske_yazip_onay_bekliyor_yapar(): void
    {
        Notification::fake();
        $hesap = IsyeriHesabi::firmaIcin($this->firma);
        $hesap->forceFill(['aktif' => true, 'sifre_degistirmeli' => false])->save();
        $bulgu = SahaBulgusu::create(['firma_id' => $this->firma->id, 'uygunsuzluk' => 'Korkuluk eksik', 'durum' => 'acik']);

        Filament::setCurrentPanel(Filament::getPanel('isyeri'));
        $this->actingAs($hesap, 'isyeri');

        Livewire::test(IsyeriEvraklari::class)
            ->callAction('dofKanitGonder', [
                'gonderen' => 'Ali Veli — Fabrika Müdürü',
                'not' => 'Korkuluk monte edildi ve kontrol edildi.',
                'dosya' => UploadedFile::fake()->image('korkuluk.jpg'),
            ], ['id' => $bulgu->id])
            ->assertHasNoActionErrors();

        $bulgu->refresh();
        $this->assertSame(SahaBulgusu::STATUS_PENDING_APPROVAL, $bulgu->durum);
        $this->assertStringStartsWith(DofOnayServisi::OZEL_KLASOR.'/'.$this->firma->id.'/', (string) $bulgu->employer_proof_photo_path);
        Storage::disk('local')->assertExists($bulgu->employer_proof_photo_path);
        $this->assertSame([], Storage::disk('public')->allFiles('dof-kanit'));
        $this->assertSame('Ali Veli — Fabrika Müdürü', $bulgu->isveren_kapanis_gonderen);
        Notification::assertSentTo($this->uzman, DofOnayaGonderildiBildirimi::class);
    }

    public function test_o2_onay_ucu_yalniz_onay_bekleyen_kayitta_calisir(): void
    {
        $bulgu = SahaBulgusu::create([
            'firma_id' => $this->firma->id,
            'uygunsuzluk' => 'Eski kanıtlı açık kayıt',
            'durum' => 'acik',
            'kapanis_kaniti_dosya' => 'dof-kanit/eski.jpg',
        ]);

        $this->postJson(route('mehse.dof.kapat', $bulgu))->assertStatus(422);
        $this->postJson(route('mehse.dof.reddet', $bulgu), ['rejection_reason' => 'Yetersiz'])->assertStatus(422);
        $this->assertSame('acik', $bulgu->fresh()->durum);
    }

    public function test_o3_qr_fotografi_exif_konum_verisinden_arindirilir(): void
    {
        $gd = imagecreatetruecolor(40, 30);
        ob_start();
        imagejpeg($gd);
        $jpeg = (string) ob_get_clean();

        // SOI'den hemen sonra konum bilgisi taşıyan sahte bir EXIF (APP1) segmenti göm.
        $exif = "Exif\0\0MM\0*\0\0\0\x08GPS-ENLEM-40.1885-BOYLAM-29.0610";
        $app1 = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;
        $konumlu = substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
        $this->assertStringContainsString('GPS-ENLEM', $konumlu);

        $yol = GuvenliFoto::konumsuzYukle(UploadedFile::fake()->createWithContent('saha.jpg', $konumlu), 'saha-bulgulari/qr');

        $this->assertNotNull($yol);
        $kayitli = Storage::disk('public')->get($yol);
        $this->assertStringNotContainsString('GPS-ENLEM', $kayitli);
        $this->assertSame("\xFF\xD8", substr($kayitli, 0, 2));
    }

    public function test_o3_risk_bildir_formunda_bot_tuzagi_kayit_acmaz(): void
    {
        $nokta = \App\Models\QrBildirimNoktasi::create([
            'firma_id' => $this->firma->id,
            'bolum' => 'Depo',
            'token' => 'TestBotTuzakToken2026',
            'aktif' => true,
        ]);
        auth()->logout();

        $this->post(route('qr.bildir.kaydet', ['token' => $nokta->token]), [
            'bildirim_turu' => 'tehlikeli_durum',
            'aciklama' => 'Bot tarafından doldurulmuş sahte bildirim',
            'aciliyet' => 'orta',
            'website_url' => 'http://spam.example',
        ])->assertRedirect();

        $this->assertSame(0, SahaBulgusu::query()->count());
    }

    public function test_o6_atanan_uzman_calisma_firmalarinda_gorunur_sahip_tum_sisteme_genislemez(): void
    {
        $atanan = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        DB::table('kullanici_firmalar')->insert(['user_id' => $atanan->id, 'firma_id' => $this->firma->id]);
        $baskaUzmaninFirmasi = Firma::factory()->for(User::factory()->create())->create();

        $this->assertSame([$this->firma->id], $atanan->calismaFirmaIdleri());
        $this->assertNotContains($baskaUzmaninFirmasi->id, $this->uzman->calismaFirmaIdleri());
        $this->assertContains($baskaUzmaninFirmasi->id, $this->uzman->erisilebilirFirmaIdleri()->all());
    }

    public function test_portfoy_karnesi_atanan_firmalari_da_sayar_baskasinin_firmasini_saymaz(): void
    {
        $atanan = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        DB::table('kullanici_firmalar')->insert(['user_id' => $atanan->id, 'firma_id' => $this->firma->id]);
        Firma::factory()->for(User::factory()->create())->create(['aktif' => true]);

        $this->assertSame(1, \App\Support\PortfoyKarne::ozet($atanan->id)['firma']);
        $this->assertSame(1, \App\Support\PortfoyKarne::ozet($atanan->id, $this->firma->id)['firma']);
        $this->assertCount(1, \App\Support\PortfoyKarne::firmaKriterMatrisi($atanan->id));
        $this->assertSame(1, \App\Support\PortfoyKarne::ozet($this->uzman->id)['firma'], 'sahibin sayımı değişmez');
    }

    public function test_muayene_formu_ve_ise_donus_sahip_ve_hekime_acik_diger_uzmana_kapali(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $hekim = User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI, 'aktif' => true]);
        $uzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);

        foreach ([\App\Filament\Pages\MuayeneFormu::class, \App\Filament\Pages\IseDonusBelgesi::class] as $sayfa) {
            $this->actingAs($sahip);
            $this->assertTrue($sayfa::canAccess(), $sayfa.' sahip');
            $this->actingAs($hekim);
            $this->assertTrue($sayfa::canAccess(), $sayfa.' hekim');
            $this->actingAs($uzman);
            $this->assertFalse($sayfa::canAccess(), $sayfa.' uzman');
        }

        $this->actingAs($sahip)->get('/admin/muayene-formu')->assertOk();
        $this->actingAs($sahip)->get('/admin/ise-donus-belgesi')->assertOk();
    }
}
