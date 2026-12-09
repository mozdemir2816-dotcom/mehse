<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriDofler;
use App\Filament\Pages\HizliSahaBulgusu;
use App\Filament\Widgets\HosGeldinWidget;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Notifications\DofKanitReddedildiBildirimi;
use App\Notifications\DofOnayaGonderildiBildirimi;
use App\Notifications\DofOnaylandiKapatildiBildirimi;
use App\Support\SahaBulgusuUretici;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class DofCiftTarafliOnayAkisiTest extends TestCase
{
    use RefreshDatabase;

    private function sahtePng(string $ad = 'kanit.png'): UploadedFile
    {
        // 1x1 gerçek PNG (GD gerektirmez)
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent($ad, $png);
    }

    /** @return array{uzman: User, firma: Firma, isveren: IsyeriHesabi, bulgu: SahaBulgusu} */
    private function hazirla(): array
    {
        Storage::fake('local');
        Storage::fake('public');

        $uzman = User::factory()->create([
            'name' => 'Ahmet İSG Uzmanı',
            'email' => 'uzman@mehse-test.local',
            'rol' => 'sahip',
            'aktif' => true,
        ]);

        $firma = Firma::factory()->create([
            'user_id' => $uzman->id,
            'unvan' => 'Örnek Metal A.Ş.',
            'aktif' => true,
        ]);

        $isveren = IsyeriHesabi::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Mehmet İşveren',
            'gorev' => 'İşveren',
            'eposta' => 'isveren@ornekmetal.local',
            'sifre' => 'GucluSifre123!',
            'aktif' => true,
            'ana_hesap' => true,
            'sifre_degistirmeli' => false,
        ]);

        $tespitFoto = 'saha-bulgu-foto/tespit-1.png';
        Storage::disk('public')->put(
            $tespitFoto,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII='),
        );

        $bulgu = SahaBulgusu::create([
            'firma_id' => $firma->id,
            'bolum' => 'Pres Atölyesi',
            'uygunsuzluk' => 'Pres makinesi koruyucu bariyeri sökülmüş.',
            'aksiyon' => 'Koruyucu bariyer yeniden monte edilecek.',
            'sorumlu' => 'Bakım Şefi',
            'durum' => 'acik',
            'oncelik' => 'yuksek',
            'termin' => now()->addDays(5)->toDateString(),
            'fotograflar' => [$tespitFoto],
        ]);

        return compact('uzman', 'firma', 'isveren', 'bulgu');
    }

    /** Kontrol 1: Yetki Sınırı Testi — İşveren DÖF'ü doğrudan CLOSED yapamaz veya reddedemez (403). */
    public function test_employer_cannot_directly_close_or_reject_dof_returns_403(): void
    {
        $v = $this->hazirla();

        $this->actingAs($v['isveren'], 'isyeri')
            ->postJson(route('mehse.dof.kapat', $v['bulgu']), [
                'kapanis_notu' => 'Kendim kapattım',
            ])
            ->assertForbidden();

        $this->actingAs($v['isveren'], 'isyeri')
            ->postJson(route('mehse.dof.reddet', $v['bulgu']), [
                'rejection_reason' => 'Yetkisiz ret denemesi',
            ])
            ->assertForbidden();

        $v['bulgu']->refresh();
        $this->assertSame('acik', $v['bulgu']->durum);
        $this->assertNull($v['bulgu']->closed_at);
    }

    /** İşveren kanıt yükler → private local disk, PENDING_APPROVAL, kuyruklu uzman bildirimi, tekrar yükleme engeli. */
    public function test_employer_uploads_proof_to_private_storage_and_queues_expert_notification(): void
    {
        Notification::fake();
        $v = $this->hazirla();

        // Geçersiz dosya uzantısı (PDF) engellenir
        $this->actingAs($v['isveren'], 'isyeri')
            ->postJson(route('mehse.dof.kanit-gonder', $v['bulgu']), [
                'photo' => UploadedFile::fake()->create('evrak.pdf', 100, 'application/pdf'),
                'employer_note' => 'Koruyucu bariyer takıldı.',
            ])
            ->assertUnprocessable();

        // Geçerli fotoğraf + açıklama ile onaya gönderme
        $this->actingAs($v['isveren'], 'isyeri')
            ->postJson(route('mehse.dof.kanit-gonder', $v['bulgu']), [
                'photo' => $this->sahtePng('duzeltme-1.png'),
                'employer_note' => 'Pres bariyeri cıvatalandı ve emniyet swichi test edildi.',
            ])
            ->assertOk()
            ->assertJsonPath('status', SahaBulgusu::STATUS_PENDING_APPROVAL);

        $bulgu = $v['bulgu']->fresh();
        $this->assertSame(SahaBulgusu::STATUS_PENDING_APPROVAL, $bulgu->durum);
        $this->assertNotNull($bulgu->submitted_for_approval_at);
        $this->assertNotNull($bulgu->employer_proof_photo_path);
        $this->assertStringStartsWith('dof-kanit-ozel/', $bulgu->employer_proof_photo_path);
        Storage::disk('local')->assertExists($bulgu->employer_proof_photo_path);
        Storage::disk('public')->assertMissing($bulgu->employer_proof_photo_path);

        // Atanan İSG Uzmanına kuyruklu (ShouldQueue) bildirim gönderildi
        Notification::assertSentTo($v['uzman'], DofOnayaGonderildiBildirimi::class, function ($n) {
            return $n instanceof ShouldQueue;
        });

        // PENDING_APPROVAL durumundayken işveren tekrar yükleme yapamaz (403)
        $this->actingAs($v['isveren'], 'isyeri')
            ->postJson(route('mehse.dof.kanit-gonder', $bulgu), [
                'photo' => $this->sahtePng('duzeltme-2.png'),
                'employer_note' => 'İkinci kez yükleme denemesi.',
            ])
            ->assertForbidden();
    }

    /** Kontrol 2: Ret Döngüsü — Uzman reddeder (REJECTED) → kırmızı uyarı kutusunda gerekçe → işveren yeniden yükler. */
    public function test_rejection_cycle_shows_red_alert_reason_and_allows_employer_resubmit(): void
    {
        Notification::fake();
        $v = $this->hazirla();

        // 1) İşveren ilk kanıtı gönderir
        $this->actingAs($v['isveren'], 'isyeri')
            ->postJson(route('mehse.dof.kanit-gonder', $v['bulgu']), [
                'photo' => $this->sahtePng('ilk-kanit.png'),
                'employer_note' => 'Geçici tel kafes konuldu.',
            ])
            ->assertOk();

        $ilkYol = $v['bulgu']->fresh()->employer_proof_photo_path;

        // 2) İSG Uzmanı zorunlu gerekçe ile reddeder
        $gerekce = 'Geçici tel kafes uygun değil; sabit çelik muhafaza ve sensör montajı yapılmalı.';
        $this->actingAs($v['uzman'], 'web')
            ->postJson(route('mehse.dof.reddet', $v['bulgu']), [
                'rejection_reason' => $gerekce,
            ])
            ->assertOk()
            ->assertJsonPath('status', SahaBulgusu::STATUS_REJECTED);

        $bulgu = $v['bulgu']->fresh();
        $this->assertSame(SahaBulgusu::STATUS_REJECTED, $bulgu->durum);
        $this->assertSame($gerekce, $bulgu->rejection_reason);

        Notification::assertSentTo($v['isveren'], DofKanitReddedildiBildirimi::class);

        // 3) İşveren ekranında kırmızı uyarı kutusu + gerekçe + yeniden yükleme formu görünür
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));
        $this->actingAs($v['isveren'], 'isyeri');

        Livewire::test(IsyeriDofler::class)
            ->assertSee('Tekrar Düzeltme Gerekli')
            ->assertSee($gerekce)
            ->assertSee('Düzeltme Kanıtı Yükle ve Onaya Gönder');

        // 4) İşveren yeni fotoğraf yükleyip tekrar onaya gönderir
        $this->actingAs($v['isveren'], 'isyeri')
            ->postJson(route('mehse.dof.kanit-gonder', $bulgu), [
                'photo' => $this->sahtePng('yeni-kanit.png'),
                'employer_note' => 'Sabit çelik muhafaza ve güvenlik sensörü takıldı.',
            ])
            ->assertOk()
            ->assertJsonPath('status', SahaBulgusu::STATUS_PENDING_APPROVAL);

        $bulgu->refresh();
        $this->assertNull($bulgu->rejection_reason);
        $this->assertNotSame($ilkYol, $bulgu->employer_proof_photo_path);
        Storage::disk('local')->assertExists($bulgu->employer_proof_photo_path);
    }

    /** Kontrol 3: Onayla & Kapat, Kalıcı Kilit, Öncesi/Sonrası PDF Uyumu ve Gizli Dosya IDOR Koruması. */
    public function test_expert_approves_closes_generates_before_after_pdf_and_enforces_idor(): void
    {
        Notification::fake();
        $v = $this->hazirla();

        // İşveren kanıt yükler
        $this->actingAs($v['isveren'], 'isyeri')
            ->postJson(route('mehse.dof.kanit-gonder', $v['bulgu']), [
                'photo' => $this->sahtePng('onayli-kanit.png'),
                'employer_note' => 'Koruyucu bariyer standartlara uygun şekilde sabitlendi.',
            ])
            ->assertOk();

        // İSG Uzmanı onaylar ve kapatır
        $this->actingAs($v['uzman'], 'web')
            ->postJson(route('mehse.dof.kapat', $v['bulgu']), [
                'kapanis_notu' => 'Saha kontrolü ile doğrulandı, kapatıldı.',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'kapandi');

        $bulgu = $v['bulgu']->fresh();
        $this->assertTrue($bulgu->kapaliMi());
        $this->assertNotNull($bulgu->closed_at);
        $this->assertSame($v['uzman']->id, $bulgu->closed_by);
        $this->assertSame($bulgu->employer_proof_photo_path, $bulgu->kapanis_kaniti_dosya);

        Notification::assertSentTo($v['isveren'], DofOnaylandiKapatildiBildirimi::class);

        // Kapatılan (CLOSED) kayda işveren artık yeni kanıt yükleyemez (403)
        $this->actingAs($v['isveren'], 'isyeri')
            ->postJson(route('mehse.dof.kanit-gonder', $bulgu), [
                'photo' => $this->sahtePng('sonradan.png'),
                'employer_note' => 'Sonradan ekleme denemesi.',
            ])
            ->assertForbidden();

        // Kapatılan kayıt düzenlenemez (model kilidi)
        $kilitlendi = false;
        try {
            $bulgu->update(['uygunsuzluk' => 'Değiştirme denemesi']);
        } catch (LogicException) {
            $kilitlendi = true;
        }
        $this->assertTrue($kilitlendi, 'Kapatılmış (CLOSED) DÖF düzenlemeye karşı kilitli olmalıdır.');

        // PDF HTML'de Öncesi / Sonrası yan yana karşılaştırma ve her iki fotoğraf yolu doğrulanır
        $html = view('pdf.saha-bulgusu', ['b' => $bulgu, 'firma' => $v['firma']])->render();
        $this->assertStringContainsString('ÖNCESİ / SONRASI KANIT KARŞILAŞTIRMASI', $html);
        $this->assertStringContainsString('ÖNCESİ (İLK TESPİT FOTOĞRAFI)', $html);
        $this->assertStringContainsString('SONRASI (İŞVEREN DÜZELTME / KAPANIŞ KANITI)', $html);
        $this->assertStringContainsString('tespit-1.png', $html);
        $this->assertStringContainsString(basename((string) $bulgu->employer_proof_photo_path), $html);

        // DomPDF gerçek PDF çıktısı üretir
        $response = SahaBulgusuUretici::pdf($bulgu);
        ob_start();
        $response->sendContent();
        $pdfBytes = (string) ob_get_clean();
        $this->assertStringStartsWith('%PDF-', $pdfBytes);

        // Gizli kanıt URL erişim yetkisi (IDOR + Hekim koruması)
        auth('web')->logout();
        auth('isyeri')->logout();
        $this->actingAs($v['isveren'], 'isyeri')
            ->get(route('mehse.dof-kanit.goster', $bulgu))
            ->assertOk();

        auth('isyeri')->logout();
        $this->actingAs($v['uzman'], 'web')
            ->get(route('mehse.dof-kanit.goster', $bulgu))
            ->assertOk();

        auth('web')->logout();
        $baskaFirma = Firma::factory()->create(['user_id' => $v['uzman']->id, 'aktif' => true]);
        $baskaIsveren = IsyeriHesabi::create([
            'firma_id' => $baskaFirma->id,
            'ad_soyad' => 'Diğer İşveren',
            'eposta' => 'diger@firma.local',
            'sifre' => 'GucluSifre123!',
            'aktif' => true,
        ]);
        $this->actingAs($baskaIsveren, 'isyeri')
            ->get(route('mehse.dof-kanit.goster', $bulgu))
            ->assertForbidden();

        auth('isyeri')->logout();
        $hekim = User::factory()->create(['rol' => 'isyeri_hekimi', 'aktif' => true]);
        $this->actingAs($hekim, 'web')
            ->get(route('mehse.dof-kanit.goster', $bulgu))
            ->assertForbidden();
    }

    /** Uzman Dashboard'unda onay bekleyen DÖF rozeti ve HizliSahaBulgusu'nda Onay Bekleyenler sekmesi. */
    public function test_expert_dashboard_badge_and_pending_approval_tab(): void
    {
        Notification::fake();
        $v = $this->hazirla();

        $this->actingAs($v['isveren'], 'isyeri')
            ->postJson(route('mehse.dof.kanit-gonder', $v['bulgu']), [
                'photo' => $this->sahtePng('kanit-dashboard.png'),
                'employer_note' => 'Muhafaza monte edildi.',
            ])
            ->assertOk();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($v['uzman'], 'web');

        // Dashboard rozeti
        Livewire::test(HosGeldinWidget::class)
            ->assertSee('1 onay bekliyor')
            ->assertSee('sekme=PENDING_APPROVAL');

        // Onay Bekleyenler sekmesi + Öncesi/Sonrası karşılaştırma
        Livewire::test(HizliSahaBulgusu::class)
            ->call('sekmeSec', SahaBulgusu::STATUS_PENDING_APPROVAL)
            ->assertSee('Onay Bekleyenler')
            ->assertSee('ÖNCESİ (TESPİT)')
            ->assertSee('SONRASI (KANIT)')
            ->assertSee('Onayla ve Kapat')
            ->assertSee('Reddet / Tekrar Düzeltme İste');
    }
}
