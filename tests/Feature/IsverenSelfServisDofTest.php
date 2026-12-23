<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriDofler;
use App\Filament\Isyeri\Pages\IsyeriEvraklari;
use App\Filament\Pages\HizliSahaBulgusu;
use App\Models\Calisan;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsyeriHesabi;
use App\Models\MuayeneFormu;
use App\Models\SahaBulgusu;
use App\Models\Teblig;
use App\Models\User;
use App\Notifications\DofKanitReddedildiBildirimi;
use App\Notifications\DofOnayaGonderildiBildirimi;
use App\Notifications\DofOnaylandiKapatildiBildirimi;
use App\Support\DofOnayServisi;
use App\Support\IsverenOzetServisi;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class IsverenSelfServisDofTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sahtePng(string $ad = 'kanit.png'): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($ad, $png);
    }

    /** @return array{uzman: User, firmaA: Firma, firmaB: Firma, isverenA: IsyeriHesabi, isverenB: IsyeriHesabi} */
    private function ikiFirmaKur(): array
    {
        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true, 'name' => 'Mehmet İGU']);
        $firmaA = Firma::factory()->for($uzman)->create([
            'unvan' => 'Alfa Makina A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'aktif' => true,
        ]);
        $firmaB = Firma::factory()->for($uzman)->create([
            'unvan' => 'Beta Kimya Ltd.',
            'tehlike_sinifi' => 'tehlikeli',
            'aktif' => true,
        ]);

        $isverenA = IsyeriHesabi::create([
            'firma_id' => $firmaA->id,
            'ad_soyad' => 'Ali Alfa',
            'eposta' => 'ali@alfa.test',
            'sifre' => Hash::make('Sifre123!'),
            'aktif' => true,
            'sifre_degistirilmeli' => false,
        ]);

        $isverenB = IsyeriHesabi::create([
            'firma_id' => $firmaB->id,
            'ad_soyad' => 'Burcu Beta',
            'eposta' => 'burcu@beta.test',
            'sifre' => Hash::make('Sifre123!'),
            'aktif' => true,
            'sifre_degistirilmeli' => false,
        ]);

        return compact('uzman', 'firmaA', 'firmaB', 'isverenA', 'isverenB');
    }

    public function test_isveren_ozet_paneli_dort_kpi_kartini_gosterir_tenant_ve_kvkk_izolasyonunu_korur(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-23 10:00:00', 'Europe/Istanbul'));
        $v = $this->ikiFirmaKur();

        // Firma A: 1 kapalı DÖF + 1 açık kritik DÖF → DÖF oranı %50
        SahaBulgusu::create([
            'firma_id' => $v['firmaA']->id,
            'uygunsuzluk' => 'Alfa Açık Kritik Korkuluk Eksikliği',
            'oncelik' => 'kritik',
            'olasilik' => 5,
            'siddet' => 5,
            'durum' => 'acik',
            'termin' => '2026-12-28',
        ]);
        SahaBulgusu::create([
            'firma_id' => $v['firmaA']->id,
            'uygunsuzluk' => 'Alfa Kapatılan Bulgu',
            'oncelik' => 'orta',
            'durum' => 'kapandi',
            'closed_at' => now(),
            'closed_by' => $v['uzman']->id,
            'kapanis_kaniti_dosya' => 'dof-kanit-ozel/'.$v['firmaA']->id.'/ok.png',
        ]);

        // Firma A: 1 onaylı tebliğ + 1 bekleyen hayati tebliğ → Tebliğ oranı %50 → Genel Uyumluluk %50
        Teblig::create([
            'company_id' => $v['firmaA']->id,
            'sender_user_id' => $v['uzman']->id,
            'category' => 'GENEL',
            'title' => 'Alfa Onaylı Tebliğ',
            'content' => 'Onaylandı.',
            'status' => 'ACKNOWLEDGED',
            'sent_at' => now()->subDays(5),
            'acknowledged_at' => now()->subDays(4),
        ]);
        Teblig::create([
            'company_id' => $v['firmaA']->id,
            'sender_user_id' => $v['uzman']->id,
            'category' => 'HAYATI_TEHLIKE',
            'title' => 'Alfa Bekleyen Hayati Tebliğ',
            'content' => 'Acil önlem.',
            'status' => 'SENT',
            'sent_at' => now()->subDay(),
        ]);

        // Firma A: 30 gün içinde 1 periyodik kontrol + 1 eğitim + 1 muayene (gizli tıbbi detay + T.C. içerir)
        IsEkipmani::create([
            'firma_id' => $v['firmaA']->id,
            'kategori' => 'kaldirma',
            'tip' => 'forklift',
            'ekipman_adi' => 'Alfa Forklift',
            'aktif' => true,
            'son_muayene_tarihi' => '2026-01-10',
            'sonraki_vize_tarihi' => '2027-01-10',
        ]);
        EgitimKatilim::create([
            'firma_id' => $v['firmaA']->id,
            'belge_tarihi' => '2026-01-05', // çok tehlikeli = 1 yıl → 2027-01-05
        ]);
        $calisanA = Calisan::factory()->for($v['firmaA'])->create([
            'ad_soyad' => 'Gizli Hasta Personel',
            'tc' => '12345678901',
            'aktif' => true,
        ]);
        MuayeneFormu::create([
            'firma_id' => $v['firmaA']->id,
            'calisan_id' => $calisanA->id,
            'calisan_ad_soyad' => 'Gizli Hasta Personel',
            'calisan_tc' => '12345678901',
            'muayene_turu' => 'periyodik',
            'muayene_tarihi' => '2026-01-15',
            'onerilen_kontrol_tarihi' => '2027-01-15',
            'ozgecmis' => 'GIZLI_TANI_KOAH_999',
            'tetkikler' => ['sft' => 'SFT_ANORMAL_888'],
        ]);

        // Firma B (başka kiracı) verileri — Firma A işvereni bunları ASLA görmemeli!
        SahaBulgusu::create([
            'firma_id' => $v['firmaB']->id,
            'uygunsuzluk' => 'BETA_GIZLI_BULGU_XYZ',
            'oncelik' => 'kritik',
            'durum' => 'acik',
        ]);
        Teblig::create([
            'company_id' => $v['firmaB']->id,
            'sender_user_id' => $v['uzman']->id,
            'category' => 'HAYATI_TEHLIKE',
            'title' => 'BETA_GIZLI_TEBLIG_XYZ',
            'content' => 'Gizli.',
            'status' => 'SENT',
            'sent_at' => now()->subDay(),
        ]);

        $ozetA = IsverenOzetServisi::hesapla($v['firmaA']);
        $this->assertSame(50, $ozetA['uyumluluk']['yuzde']);
        $this->assertSame(1, $ozetA['kritik_tehlike']['sayi']);
        $this->assertSame(1, $ozetA['bekleyen_teblig']['sayi']);
        $this->assertSame(3, $ozetA['yaklasan']['toplam']);
        $this->assertSame(1, $ozetA['yaklasan']['periyodik']);
        $this->assertSame(1, $ozetA['yaklasan']['egitim']);
        $this->assertSame(1, $ozetA['yaklasan']['muayene']);

        $this->actingAs($v['isverenA'], 'isyeri');
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));

        $this->get('/isyeri')
            ->assertOk()
            ->assertSee('Uyumluluk Puanı')
            ->assertSee('%50')
            ->assertSee('Açık Hayati / Kritik Tehlikeler')
            ->assertSee('Bekleyen Tebliğler')
            ->assertSee('İncele ve Onayla')
            ->assertSee('Yaklaşan Tarihler (30 Gün)')
            ->assertSee('Giderildi — Uzman Onayına Gönder')
            ->assertSee('Alfa Açık Kritik Korkuluk Eksikliği')
            // Tenant izolasyonu: Firma B verisi kesinlikle görünmez
            ->assertDontSee('BETA_GIZLI_BULGU_XYZ')
            ->assertDontSee('BETA_GIZLI_TEBLIG_XYZ')
            ->assertDontSee('Beta Kimya Ltd.')
            // KVKK koruması: Tıbbi tanı, tetkik sonucu, EK-2 içeriği ve T.C. sızmaz
            ->assertDontSee('GIZLI_TANI_KOAH_999')
            ->assertDontSee('SFT_ANORMAL_888')
            ->assertDontSee('12345678901')
            ->assertDontSee('Gizli Hasta Personel');
    }

    public function test_isveren_sadece_fotograf_ile_onaya_gonderebilir_dogrudan_kapatamaz_ve_baska_firmaya_erisemez(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();

        $v = $this->ikiFirmaKur();

        $bulguA = SahaBulgusu::create([
            'firma_id' => $v['firmaA']->id,
            'uygunsuzluk' => 'Korkuluk eksikliği — self servis kanıt testi',
            'oncelik' => 'kritik',
            'durum' => 'acik',
        ]);
        $bulguB = SahaBulgusu::create([
            'firma_id' => $v['firmaB']->id,
            'uygunsuzluk' => 'Beta firmasına ait DÖF',
            'durum' => 'acik',
        ]);

        // 1) İşveren A, Firma B'nin DÖF'üne kanıt yükleyemez (403)
        $this->actingAs($v['isverenA'], 'isyeri')
            ->postJson(route('mehse.dof.kanit-gonder', $bulguB), [
                'photo' => $this->sahtePng('yetkisiz.png'),
            ])
            ->assertForbidden();

        // 2) İşveren A, kendi DÖF'ünü doğrudan kapatamaz veya reddedemez (403)
        $this->actingAs($v['isverenA'], 'isyeri')
            ->postJson(route('mehse.dof.kapat', $bulguA), ['kapanis_notu' => 'Kendim kapattım'])
            ->assertForbidden();

        $this->actingAs($v['isverenA'], 'isyeri')
            ->postJson(route('mehse.dof.reddet', $bulguA), ['rejection_reason' => 'Yetkisiz ret'])
            ->assertForbidden();

        $this->assertSame('acik', $bulguA->fresh()->durum);

        // 3) İşveren A, isteğe bağlı notu boş bırakarak yalnızca kanıt fotoğrafıyla onaya gönderebilir
        $this->actingAs($v['isverenA'], 'isyeri')
            ->postJson(route('mehse.dof.kanit-gonder', $bulguA), [
                'photo' => $this->sahtePng('korkuluk-sonrasi.png'),
            ])
            ->assertOk()
            ->assertJsonPath('status', SahaBulgusu::STATUS_PENDING_APPROVAL);

        $bulguA->refresh();
        $this->assertSame(SahaBulgusu::STATUS_PENDING_APPROVAL, $bulguA->durum);
        $this->assertNull($bulguA->closed_at);
        $this->assertNotNull($bulguA->employer_proof_photo_path);
        Storage::disk('local')->assertExists($bulguA->employer_proof_photo_path);
        Notification::assertSentTo($v['uzman'], DofOnayaGonderildiBildirimi::class);

        // 4) Onay beklerken işveren tekrar yükleme yapamaz (403)
        $this->actingAs($v['isverenA'], 'isyeri')
            ->postJson(route('mehse.dof.kanit-gonder', $bulguA), [
                'photo' => $this->sahtePng('ikinci.png'),
            ])
            ->assertForbidden();
    }

    public function test_uzman_kaniti_gerekceyle_yeniden_acabilir_ve_sonrasinda_onaylayip_kapatabilir(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();

        $v = $this->ikiFirmaKur();

        $bulgu = SahaBulgusu::create([
            'firma_id' => $v['firmaA']->id,
            'uygunsuzluk' => 'Uyarı levhası ve korkuluk eksik',
            'oncelik' => 'kritik',
            'durum' => 'acik',
        ]);

        // İşveren /isyeri/dofler üzerinden kanıt gönderir (kısa not opsiyonel ama dolu)
        $this->actingAs($v['isverenA'], 'isyeri');
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));

        Livewire::test(IsyeriDofler::class)
            ->set("kanitFoto.{$bulgu->id}", $this->sahtePng('ilk-kanit.png'))
            ->set("kanitNot.{$bulgu->id}", 'Korkuluk takıldı, uyarı levhası asıldı.')
            ->call('kanitGonder', $bulgu->id)
            ->assertHasNoErrors();

        $bulgu->refresh();
        $this->assertSame(SahaBulgusu::STATUS_PENDING_APPROVAL, $bulgu->durum);
        $this->assertSame('Korkuluk takıldı, uyarı levhası asıldı.', $bulgu->employer_note);

        // İSG Uzmanı admin ekranında kanıtı "Eksik — Yeniden Aç" (gerekçeyle reddet) yapar
        $this->actingAs($v['uzman'], 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(HizliSahaBulgusu::class)
            ->call('sekmeSec', SahaBulgusu::STATUS_PENDING_APPROVAL)
            ->assertSee('Onayla ve Kapat')
            ->assertSee('Eksik — Yeniden Aç')
            ->call('isverenKanitReddet', $bulgu->id, 'Uyarı levhası net görünmüyor, yakından fotoğraf çekiniz.');

        $bulgu->refresh();
        $this->assertSame(SahaBulgusu::STATUS_REJECTED, $bulgu->durum);
        $this->assertSame('Uyarı levhası net görünmüyor, yakından fotoğraf çekiniz.', $bulgu->rejection_reason);
        Notification::assertSentTo($v['isverenA'], DofKanitReddedildiBildirimi::class);

        // İşveren tekrar kanıt yükler (bu kez /isyeri Dashboard modalı üzerinden)
        $this->actingAs($v['isverenA'], 'isyeri');
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));

        Livewire::test(IsyeriEvraklari::class)
            ->callAction('dofKanitGonder', [
                'dosya' => $this->sahtePng('ikinci-net-kanit.png'),
                'not' => '',
            ], ['id' => $bulgu->id])
            ->assertHasNoActionErrors();

        $bulgu->refresh();
        $this->assertSame(SahaBulgusu::STATUS_PENDING_APPROVAL, $bulgu->durum);

        // İSG Uzmanı yeni kanıtı "Onayla ve Kapat" ile kalıcı arşive kilitler
        $this->actingAs($v['uzman'], 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->postJson(route('mehse.dof.kapat', $bulgu), [
            'kapanis_notu' => 'Korkuluk ve uyarı levhası sahada doğrulandı.',
        ])->assertOk()->assertJsonPath('status', 'kapandi');

        $bulgu->refresh();
        $this->assertSame('kapandi', $bulgu->durum);
        $this->assertNotNull($bulgu->closed_at);
        $this->assertSame($v['uzman']->id, $bulgu->closed_by);
        Notification::assertSentTo($v['isverenA'], DofOnaylandiKapatildiBildirimi::class);
    }
}
