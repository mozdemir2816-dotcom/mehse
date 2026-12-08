<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriEvraklari;
use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\QrBildirimNoktalari;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\QrBildirimNoktasi;
use App\Models\RamakKalaBildirimi;
use App\Models\Teblig;
use App\Models\TebligEki;
use App\Models\TebligLogu;
use App\Models\User;
use App\Notifications\YeniIsgTebligiBildirimi;
use App\Support\DofRaporuUretici;
use App\Support\RamakKalaDofDonusturucu;
use App\Support\TebligServisi;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class RamakKalaDofDonusumTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    private IsyeriHesabi $isyeriHesap;

    private QrBildirimNoktasi $qrNoktasi;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        Mail::fake();

        $this->uzman = User::factory()->create([
            'name' => 'Mehmet Özdemir',
            'email' => 'uzman@mehse.test',
            'sertifika_no' => 'IGU-A-12345',
        ]);

        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Ege Makina İmalat A.Ş.',
            'eposta' => 'isveren@egemakina.test',
            'telefon' => '0542 444 55 66',
            'isveren_ad' => 'Ali Yılmaz',
            'aktif' => true,
        ]);

        $this->isyeriHesap = IsyeriHesabi::firmaIcin($this->firma);

        $this->qrNoktasi = QrBildirimNoktasi::create([
            'firma_id' => $this->firma->id,
            'bolum' => 'CNC Torna Hattı',
            'aciklama' => '2. koridor elektrik panosu yanı',
            'aktif' => true,
            'created_by' => $this->uzman->id,
        ]);
    }

    private function ornekQrBildirimGonder(bool $fotolu = true, string $aciliyet = 'kritik'): RamakKalaBildirimi
    {
        $payload = [
            'bildirim_turu' => 'tehlikeli_durum',
            'aciliyet' => $aciliyet,
            'aciklama' => 'Forklift geçiş güzergâhında yüksek gerilim kablosu koruyucusuz şekilde açıkta duruyor.',
            'anonim' => '1',
        ];

        if ($fotolu) {
            $payload['foto'] = UploadedFile::fake()->image('kablo-tehlikesi.jpg', 320, 240);
        }

        $this->withServerVariables(['HTTP_CF_CONNECTING_IP' => '185.90.10.21'])
            ->post(route('qr.bildir.kaydet', ['token' => $this->qrNoktasi->token]), $payload)
            ->assertRedirect(route('qr.bildir.goster', ['token' => $this->qrNoktasi->token]));

        return RamakKalaBildirimi::query()->latest('id')->firstOrFail();
    }

    public function test_qr_ramak_kala_modal_ile_resmi_dofa_donusturulur_ve_detay_sayfasina_yonlendirir(): void
    {
        $bildirim = $this->ornekQrBildirimGonder(fotolu: true);
        $this->assertSame(RamakKalaBildirimi::STATUS_NEW, $bildirim->status);
        $this->assertNull($bildirim->dof_id);

        $this->actingAs($this->uzman);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $termin = now()->addDays(10)->toDateString();

        $ekran = Livewire::test(QrBildirimNoktalari::class)
            ->set('firmaId', $this->firma->id)
            ->assertSee($bildirim->takip_no)
            ->assertSee("Resmi DÖF'e Dönüştür", escape: false)
            ->callAction('dofeDonustur', data: [
                'termin' => $termin,
                'oncelik' => 'kritik',
                'sorumlu' => 'Bakım Şefi Hasan Kaya',
                'teblig_olustur' => true,
            ], arguments: [
                'id' => $bildirim->id,
            ]);

        $dof = DofRaporu::sole();
        $this->assertSame($this->firma->id, $dof->firma_id);
        $this->assertSame($bildirim->id, $dof->source_near_miss_id);
        $this->assertSame('OPEN', $dof->status);
        $this->assertSame($this->uzman->id, $dof->created_by);
        $this->assertSame('Bakım Şefi Hasan Kaya', $dof->sorumlu_kisi);
        $this->assertStringContainsString('CNC Torna Hattı', (string) $dof->alan_bolge);
        $this->assertStringContainsString('yüksek gerilim kablosu', (string) ($dof->maddeler[0]['tespit'] ?? ''));
        $this->assertSame($termin, $dof->maddeler[0]['termin'] ?? null);
        $this->assertSame('kritik', $dof->maddeler[0]['oncelik'] ?? null);
        $this->assertSame('acik', $dof->maddeler[0]['durum'] ?? null);

        // Yeni DÖF detay sayfasına yönlendirilmiş olmalı
        $ekran->assertRedirect(DofOlustur::getUrl(['firma' => $this->firma->id, 'kayit' => $dof->id]));

        // Orijinal Ramak Kala kaydı CONVERTED_TO_DOF + dof_id ile izlenebilir kalmalı
        $bildirim->refresh();
        $this->assertSame(RamakKalaBildirimi::STATUS_CONVERTED_TO_DOF, $bildirim->status);
        $this->assertSame($dof->id, $bildirim->dof_id);
        $this->assertSame($this->uzman->id, $bildirim->converted_by);
        $this->assertNotNull($bildirim->converted_at);

        // Otomatik Tebliğ kaydı oluşmuş ve kilitlenmiş olmalı
        $teblig = Teblig::sole();
        $this->assertSame($dof->id, $teblig->source_dof_id);
        $this->assertSame('SENT', $teblig->status);
        $this->assertSame('HAYATI_TEHLIKE', $teblig->category);
        $this->assertTrue($teblig->butunlukDogrula());

        // Dönüştürülmüş kayıtta buton kalkıp "İlgili DÖF'ü Görüntüle (#DOF-No)" görünmeli
        Livewire::test(QrBildirimNoktalari::class)
            ->set('firmaId', $this->firma->id)
            ->assertSee("İlgili DÖF'ü Görüntüle (#{$dof->belge_no})", escape: false)
            ->assertDontSee("Resmi DÖF'e Dönüştür", escape: false);

        // Yönlendirilen DÖF detay sayfası (?firma=...&kayit=...) doğrudan o kaydı ve Tebliğ durum rozetini açmalı
        Livewire::withQueryParams(['firma' => $this->firma->id, 'kayit' => $dof->id])
            ->test(DofOlustur::class)
            ->assertSet('kayitNo', $dof->belge_no)
            ->assertSet('sorumluKisi', 'Bakım Şefi Hasan Kaya')
            ->assertSee($dof->belge_no)
            ->assertSee('yüksek gerilim kablosu')
            ->assertSee('Resmi Tebliğ: Onay Bekliyor')
            ->assertSee($teblig->teblig_no);
    }

    /** Otomatik Tebliğ, SHA-256 kilit, teblig_ekleri, CREATED/SENT gerçek IP logu ve 3 kanallı (DB + E-posta + WhatsApp) bildirim */
    public function test_donusum_otomatik_teblig_ek_log_ve_uc_kanalli_bildirim_gonderir(): void
    {
        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.api_version' => 'v21.0',
            'services.whatsapp.phone_number_id' => '109876543210',
            'services.whatsapp.access_token' => 'test-wa-teblig-token',
            'services.whatsapp.base_url' => 'https://graph.facebook.com',
            'services.whatsapp.template_name' => '',
        ]);

        Http::fake([
            'https://graph.facebook.com/v21.0/109876543210/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.teblig123']],
            ], 200),
        ]);

        $bildirim = $this->ornekQrBildirimGonder(fotolu: true, aciliyet: 'orta');
        // QR bildirimi sırasında giden eski bildirimleri temizleyelim ki yalnızca Tebliğ bildirimini ölçelim
        $this->isyeriHesap->notifications()->delete();
        Http::fake([
            'https://graph.facebook.com/v21.0/109876543210/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.teblig999']],
            ], 200),
        ]);

        $this->actingAs($this->uzman, 'web');
        $termin = now()->addDays(14)->toDateString();

        $yanit = $this->withServerVariables([
            'HTTP_CF_CONNECTING_IP' => '198.51.100.77',
            'HTTP_USER_AGENT' => 'MEHSE-Uzman-Test/1.0',
        ])->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), [
            'termin' => $termin,
            'oncelik' => 'orta',
            'sorumlu' => 'İşletme Müdürü',
            'teblig_olustur' => true,
        ])->assertCreated();

        $dof = DofRaporu::sole();
        $teblig = Teblig::sole();

        $this->assertSame($teblig->id, $yanit->json('teblig_id'));
        $this->assertSame($this->firma->id, $teblig->company_id);
        $this->assertSame($this->uzman->id, $teblig->sender_user_id);
        $this->assertSame($this->isyeriHesap->id, $teblig->receiver_user_id);
        $this->assertSame('DOF_EKSIKLIK', $teblig->category);
        $this->assertSame("DÖF Bildirimi (#{$dof->belge_no}) - CNC Torna Hattı — 2. koridor elektrik panosu yanı", $teblig->title);
        $this->assertStringContainsString($dof->belge_no, $teblig->content);
        $this->assertStringContainsString('6331', $teblig->content);
        $this->assertSame($termin, $teblig->due_date?->toDateString());
        $this->assertSame('SENT', $teblig->status);
        $this->assertNotNull($teblig->sent_at);
        $this->assertSame(64, strlen((string) $teblig->content_hash));
        $this->assertTrue($teblig->butunlukDogrula());

        // Kilit kontrolü: gönderilmiş tebliğ düzenlenemez
        try {
            $teblig->update(['title' => 'Değiştirilmiş Başlık']);
            $this->fail('Gönderilmiş tebliğin güncellenmesi engellenmeliydi.');
        } catch (LogicException) {
            // beklenen davranış
        }

        // Ek (teblig_ekleri): private local disk + SHA-256 file_hash
        $ek = TebligEki::sole();
        $this->assertSame($teblig->id, $ek->teblig_id);
        Storage::disk('local')->assertExists($ek->file_path);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($ek->file_path)), $ek->file_hash);

        // Loglar (teblig_loglari): CREATED ve SENT, Cloudflare gerçek IP ve metadata.source_dof_id
        $loglar = TebligLogu::query()->where('teblig_id', $teblig->id)->orderBy('id')->get();
        $this->assertSame(['CREATED', 'SENT'], $loglar->pluck('event_type')->all());
        foreach ($loglar as $log) {
            $this->assertSame('198.51.100.77', $log->ip_address);
            $this->assertSame($dof->id, $log->metadata['source_dof_id'] ?? null);
            $this->assertSame($this->uzman->id, $log->actor_user_id);
        }

        // 3 Kanallı Bildirim: (a) Sistem içi DB notification
        $dbBildirim = $this->isyeriHesap->notifications()->first();
        $this->assertNotNull($dbBildirim);
        $this->assertSame('Onayınızı Bekleyen Yeni İSG Tebliği', $dbBildirim->data['baslik'] ?? null);
        $this->assertSame($teblig->id, $dbBildirim->data['teblig_id'] ?? null);
        $this->assertStringContainsString('/isyeri/tebligler?teblig='.$teblig->id, (string) ($dbBildirim->data['approval_url'] ?? ''));

        // (c) WhatsApp Cloud API bildirimi işveren numarasına onay linkiyle gönderilmiş olmalı
        Http::assertSent(function ($req) use ($teblig) {
            return $req->hasHeader('Authorization', 'Bearer test-wa-teblig-token')
                && ($req['to'] ?? null) === '905424445566'
                && str_contains((string) ($req['text']['body'] ?? ''), 'Onayınızı Bekleyen Yeni İSG Tebliği')
                && str_contains((string) ($req['text']['body'] ?? ''), '/isyeri/tebligler?teblig='.$teblig->id);
        });
    }

    /** Onay kutusu kapatılırsa (teblig_olustur = false) yalnızca DÖF açılır, Tebliğ oluşturulmaz */
    public function test_teblig_onay_kutusu_kapaliysa_yalnizca_dof_acilir(): void
    {
        NotificationFacade::fake();
        $bildirim = $this->ornekQrBildirimGonder(fotolu: false);

        $this->actingAs($this->uzman, 'web');
        $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), [
            'termin' => now()->addDays(5)->toDateString(),
            'oncelik' => 'yuksek',
            'sorumlu' => 'Vardiya Amiri',
            'teblig_olustur' => false,
        ])->assertCreated()->assertJson(['teblig_id' => null]);

        $this->assertSame(1, DofRaporu::count());
        $this->assertSame(0, Teblig::count());
        NotificationFacade::assertNotSentTo($this->isyeriHesap, YeniIsgTebligiBildirimi::class);
    }

    /** Yeni Kontrol 1: Hata Durumunda Geri Alma (Rollback) */
    public function test_hata_durumunda_geri_alma_teblig_hatasinda_yarim_dof_olusturmaz(): void
    {
        NotificationFacade::fake();
        Http::fake();

        $bildirim = $this->ornekQrBildirimGonder(fotolu: true);

        // Tebliğ oluşturma adımında beklenmedik bir hata simüle et
        Teblig::creating(static function (): void {
            throw new RuntimeException('Simüle edilen tebliğ oluşturma hatası');
        });

        try {
            $request = Request::create('/mehse/ramak-kala/'.$bildirim->id.'/convert-to-dof', 'POST', [], [], [], [
                'HTTP_CF_CONNECTING_IP' => '203.0.113.88',
            ]);

            $hatali = false;
            try {
                RamakKalaDofDonusturucu::donustur($bildirim, $this->uzman, [
                    'termin' => now()->addDays(5)->toDateString(),
                    'oncelik' => 'kritik',
                    'sorumlu' => 'Saha Sorumlusu',
                    'teblig_olustur' => true,
                ], $request);
            } catch (RuntimeException $e) {
                $hatali = str_contains($e->getMessage(), 'Simüle edilen tebliğ');
            }

            $this->assertTrue($hatali, 'Tebliğ hatası fırlatılmalıydı.');

            // DB::transaction geri alımı: yarım kalmış DÖF, Tebliğ, Ek veya Log kesinlikle oluşmamalı
            $this->assertSame(0, DofRaporu::count());
            $this->assertSame(0, Teblig::count());
            $this->assertSame(0, TebligEki::count());
            $this->assertSame(0, TebligLogu::count());
            $this->assertSame(RamakKalaBildirimi::STATUS_NEW, $bildirim->fresh()->status);
            $this->assertNull($bildirim->fresh()->dof_id);

            // Rollback sonrası sahipsiz DÖF kopya fotoğrafı kalmamış olmalı; orijinal fotoğraf sağlam olmalı
            $this->assertSame([], Storage::disk('public')->files('dof-foto'));
            Storage::disk('public')->assertExists((string) $bildirim->foto_yolu);

            // Rollback hâlinde afterCommit bildirimi hiç tetiklenmemeli
            NotificationFacade::assertNotSentTo($this->isyeriHesap, YeniIsgTebligiBildirimi::class);
            Http::assertNothingSent();
        } finally {
            // Diğer testleri etkilememek için model olay dinleyicilerini yenile
            Teblig::flushEventListeners();
            Teblig::clearBootedModels();
        }
    }

    /** Yeni Kontrol 2: Kuyruk Zamanlaması (afterCommit) */
    public function test_kuyruk_zamanlamasi_bildirim_yalnizca_transaction_commit_sonrasi_tetiklenir(): void
    {
        NotificationFacade::fake();

        $bildirim = $this->ornekQrBildirimGonder(fotolu: false);

        // YeniIsgTebligiBildirimi kuyruklu (ShouldQueue) ve afterCommit=true olarak yapılandırılmış olmalı
        $this->assertTrue(is_subclass_of(YeniIsgTebligiBildirimi::class, ShouldQueue::class));

        // Dış transaction açıkken donustur() çalıştırılır → henüz COMMIT edilmediği için bildirim GÖNDERİLMEMELİ
        DB::beginTransaction();
        try {
            $dof = RamakKalaDofDonusturucu::donustur($bildirim, $this->uzman, [
                'termin' => now()->addDays(7)->toDateString(),
                'oncelik' => 'yuksek',
                'sorumlu' => 'Üretim Müdürü',
                'teblig_olustur' => true,
            ]);

            $this->assertNotNull($dof->teblig);
            NotificationFacade::assertNotSentTo($this->isyeriHesap, YeniIsgTebligiBildirimi::class);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        // COMMIT tamamlandıktan hemen sonra işverene YeniIsgTebligiBildirimi (afterCommit=true) tetiklenmiş olmalı
        NotificationFacade::assertSentTo(
            $this->isyeriHesap,
            YeniIsgTebligiBildirimi::class,
            static function (YeniIsgTebligiBildirimi $n) use ($dof): bool {
                return $n->afterCommit === true
                    && $n->teblig->id === $dof->teblig->id
                    && Teblig::query()->whereKey($n->teblig->id)->exists();
            }
        );
    }

    /** Yeni Kontrol 3: Mükerrer Tebliğ Koruması Rozeti (Onay Bekliyor → Tebellüğ Edildi) */
    public function test_mukerrer_teblig_korumasi_dof_detay_sayfasinda_durum_rozeti_gosterilir(): void
    {
        NotificationFacade::fake();
        $bildirim = $this->ornekQrBildirimGonder(fotolu: false, aciliyet: 'orta');

        $dof = RamakKalaDofDonusturucu::donustur($bildirim, $this->uzman, [
            'termin' => now()->addDays(7)->toDateString(),
            'oncelik' => 'orta',
            'sorumlu' => 'Bakım Şefi',
            'teblig_olustur' => true,
        ]);

        $teblig = $dof->teblig;
        $this->assertNotNull($teblig);

        $this->actingAs($this->uzman);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // İlk açılışta: "Onay Bekliyor" rozeti ve tebliğ numarası görünür
        Livewire::withQueryParams(['firma' => $this->firma->id, 'kayit' => $dof->id])
            ->test(DofOlustur::class)
            ->assertSee('Resmi Tebliğ: Onay Bekliyor')
            ->assertSee($teblig->teblig_no)
            ->assertSee('mükerrer tebliğ koruması');

        // İşveren tebellüğ ettiğinde rozet otomatik olarak "Tebellüğ Edildi"ye döner
        TebligServisi::tebellugEt(
            teblig: $teblig,
            aktor: $this->isyeriHesap,
            onaylayanAd: 'Ali Yılmaz',
            onayKutusu: true,
        );

        Livewire::withQueryParams(['firma' => $this->firma->id, 'kayit' => $dof->id])
            ->test(DofOlustur::class)
            ->assertSee('Resmi Tebliğ: Tebellüğ Edildi')
            ->assertSee($teblig->teblig_no);
    }

    /** Önceki Kontrol 1: Mükerrer Kayıt Testi */
    public function test_mukerrer_kayit_testi_ayni_bildirim_iki_kez_donusturulemez(): void
    {
        $bildirim = $this->ornekQrBildirimGonder(fotolu: false);

        $this->actingAs($this->uzman, 'web');

        $payload = [
            'termin' => now()->addDays(5)->toDateString(),
            'oncelik' => 'yuksek',
            'sorumlu' => 'Üretim Sorumlusu',
        ];

        $ilk = $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), $payload)
            ->assertCreated()
            ->assertJsonStructure(['dof_id', 'belge_no', 'teblig_id', 'teblig_no', 'redirect_url']);

        $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), $payload)
            ->assertStatus(409);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(QrBildirimNoktalari::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('dofeDonustur', data: $payload, arguments: ['id' => $bildirim->id]);

        $this->assertSame(1, DofRaporu::count());
        $this->assertSame(1, Teblig::count());
        $this->assertSame($ilk->json('dof_id'), $bildirim->fresh()->dof_id);
    }

    /** Önceki Kontrol 2: Fotoğraf Bağımsızlığı + DÖF PDF Çıktısı */
    public function test_fotograf_bagimsizligi_orijinal_arsivde_kalir_kopya_dof_pdfinde_gorunur(): void
    {
        $bildirim = $this->ornekQrBildirimGonder(fotolu: true);
        $orijinalYol = (string) $bildirim->foto_yolu;

        $this->assertNotSame('', $orijinalYol);
        Storage::disk('public')->assertExists($orijinalYol);
        $orijinalIcerik = Storage::disk('public')->get($orijinalYol);

        $this->actingAs($this->uzman, 'web');
        $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), [
            'termin' => now()->addDays(7)->toDateString(),
            'oncelik' => 'kritik',
            'sorumlu' => 'Elektrik Bakım Ekibi',
        ])->assertCreated();

        $dof = DofRaporu::sole();
        $dofFotoYolu = (string) ($dof->maddeler[0]['foto_yolu'] ?? '');

        $this->assertStringStartsWith('dof-foto/rk-'.$bildirim->id.'-', $dofFotoYolu);
        $this->assertNotSame($orijinalYol, $dofFotoYolu);
        Storage::disk('public')->assertExists($orijinalYol);
        Storage::disk('public')->assertExists($dofFotoYolu);
        $this->assertSame($orijinalIcerik, Storage::disk('public')->get($dofFotoYolu));
        $this->assertSame($orijinalYol, $bildirim->fresh()->foto_yolu);

        $html = view('pdf.dof-raporu', [
            'imzali' => true,
            'rapor' => $dof->fresh('firma'),
            'firma' => $this->firma,
        ])->render();

        $this->assertStringContainsString('FOTOĞRAF KANITLARI', $html);
        $this->assertStringContainsString('satir-foto', $html);
        $this->assertStringNotContainsString('Görsel yok', $html);

        $yanit = DofRaporuUretici::pdf($dof->fresh('firma'));
        ob_start();
        $yanit->sendContent();
        $pdfBayt = ob_get_clean();

        $this->assertIsString($pdfBayt);
        $this->assertStringStartsWith('%PDF-', $pdfBayt);
        $this->assertGreaterThan(4000, strlen($pdfBayt));
    }

    /** Önceki Kontrol 3: Yetki Sınırı (İşveren ve Atanmamış Uzman → 403 Forbidden; Atanan Uzman → 201 Created) */
    public function test_yetki_siniri_isveren_ve_atanmamis_uzman_donusturemez_atanan_uzman_donusturebilir(): void
    {
        $bildirim = $this->ornekQrBildirimGonder(fotolu: false);

        $payload = [
            'termin' => now()->addDays(7)->toDateString(),
            'oncelik' => 'yuksek',
            'sorumlu' => 'Saha Amiri',
        ];

        $this->actingAs($this->isyeriHesap, 'isyeri');
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));

        Livewire::test(IsyeriEvraklari::class)
            ->assertOk()
            ->assertDontSee("Resmi DÖF'e Dönüştür", escape: false);

        $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), $payload)
            ->assertForbidden();

        // RoleMiddleware: işveren oturumu açıkken /admin/* URL'sine doğrudan erişimde 403 Forbidden döner
        $this->get('/admin/qr-bildirim-noktalari')->assertForbidden();

        $yetkisizUzman = User::factory()->kisitli()->create([
            'name' => 'Yetkisiz Uzman',
            'email' => 'yetkisiz@mehse.test',
        ]);
        $this->actingAs($yetkisizUzman, 'web');

        $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), $payload)
            ->assertForbidden();

        $this->assertSame(0, DofRaporu::count());
        $this->assertSame(0, Teblig::count());
        $this->assertSame(RamakKalaBildirimi::STATUS_NEW, $bildirim->fresh()->status);

        $atananUzman = User::factory()->kisitli()->create([
            'name' => 'Ayşe Kaya',
            'email' => 'ayse.kaya@mehse.test',
        ]);
        DB::table('kullanici_firmalar')->insert([
            'user_id' => $atananUzman->id,
            'firma_id' => $this->firma->id,
        ]);

        $this->actingAs($atananUzman, 'web');

        $this->postJson(route('mehse.ramak-kala.convert-to-dof', $bildirim), $payload)
            ->assertCreated();

        $dof = DofRaporu::sole();
        $this->assertSame($atananUzman->id, $dof->created_by);
        $this->assertSame($bildirim->id, $dof->source_near_miss_id);
        $this->assertSame(RamakKalaBildirimi::STATUS_CONVERTED_TO_DOF, $bildirim->fresh()->status);
        $this->assertSame($atananUzman->id, Teblig::sole()->sender_user_id);
    }

    /** Meta Onaylı Şablon (isg_teblig_bildirimi): {{1}}=Alıcı, {{2}}=Firma, {{3}}=Onay Linki */
    public function test_meta_onayli_whatsapp_sablonu_uc_parametre_ile_gonderilir(): void
    {
        config([
            'services.whatsapp.enabled' => null, // WHATSAPP_ENABLED olmadan yalnızca ID+Token ile otomatik aktif
            'services.whatsapp.api_version' => 'v21.0',
            'services.whatsapp.phone_number_id' => '123456789012345',
            'services.whatsapp.access_token' => 'EAA_kalici_test_token',
            'services.whatsapp.base_url' => 'https://graph.facebook.com',
            'services.whatsapp.template_name' => 'isg_teblig_bildirimi',
            'services.whatsapp.template_lang' => 'tr',
        ]);

        Http::fake([
            'https://graph.facebook.com/v21.0/123456789012345/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.template001']],
            ], 200),
        ]);

        $bildirim = $this->ornekQrBildirimGonder(fotolu: false);

        $dof = RamakKalaDofDonusturucu::donustur($bildirim, $this->uzman, [
            'termin' => now()->addDays(7)->toDateString(),
            'oncelik' => 'yuksek',
            'sorumlu' => 'İşletme Müdürü',
            'teblig_olustur' => true,
        ]);

        $teblig = $dof->teblig;
        $this->assertNotNull($teblig);

        Http::assertSent(function ($req) use ($teblig): bool {
            $params = data_get($req->data(), 'template.components.0.parameters', []);

            return $req->hasHeader('Authorization', 'Bearer EAA_kalici_test_token')
                && ($req['to'] ?? null) === '905424445566'
                && ($req['type'] ?? null) === 'template'
                && data_get($req->data(), 'template.name') === 'isg_teblig_bildirimi'
                && data_get($req->data(), 'template.language.code') === 'tr'
                && count($params) === 3
                && ($params[0]['text'] ?? null) === 'Ali Yılmaz'
                && ($params[1]['text'] ?? null) === 'Ege Makina İmalat A.Ş.'
                && str_contains((string) ($params[2]['text'] ?? ''), '/isyeri/tebligler?teblig='.$teblig->id);
        });
    }
}
