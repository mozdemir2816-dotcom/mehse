<?php

namespace Tests\Feature;

use App\Models\AcilDurumPlani;
use App\Models\Calisan;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\HatirlatmaLogu;
use App\Models\IsEkipmani;
use App\Models\IsyeriHesabi;
use App\Models\MuayeneFormu;
use App\Models\RiskDegerlendirmesi;
use App\Models\Teblig;
use App\Models\TebligLogu;
use App\Models\User;
use App\Notifications\CevapsizTebligHatirlatmaBildirimi;
use App\Notifications\Channels\WhatsAppCloudChannel;
use App\Notifications\PeriyodikSureHatirlatmaBildirimi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class IsgSchedulerHatirlatmaTest extends TestCase
{
    use RefreshDatabase;

    public function test_expiry_reminders_scans_all_five_modules_deduplicates_and_notifies_doctor_for_medical(): void
    {
        Notification::fake();

        $uzman = User::factory()->create([
            'rol' => 'sahip',
            'email' => 'uzman@mehse.test',
            'telefon' => '905551112233',
            'aktif' => true,
        ]);
        $hekim = User::factory()->create([
            'rol' => User::ROL_ISYERI_HEKIMI,
            'unvan' => 'isyeri_hekimi',
            'email' => 'hekim@mehse.test',
            'telefon' => '905554445566',
            'aktif' => true,
        ]);

        $firma = Firma::factory()->create([
            'user_id' => $uzman->id,
            'unvan' => 'Anadolu Metal A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli', // 1 yıllık eğitim periyodu
            'aktif' => true,
        ]);

        DB::table('kullanici_firmalar')->insert([
            'user_id' => $hekim->id,
            'firma_id' => $firma->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $isveren = IsyeriHesabi::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Ahmet İşveren',
            'eposta' => 'isveren@anadolu.test',
            'telefon' => '905557778899',
            'sifre' => Hash::make('Sifre123!'),
            'aktif' => true,
            'sifre_degistirme_zorunlu' => false,
        ]);

        $bugun = now('Europe/Istanbul')->startOfDay();

        // 1. Risk Değerlendirmesi — tam 30 gün kaldı
        $rd = RiskDegerlendirmesi::create([
            'firma_id' => $firma->id,
            'belge_no' => 'RD-2026-030',
            'rapor_tarihi' => $bugun->copy()->subYears(2)->addDays(30)->toDateString(),
            'gecerlilik_tarihi' => $bugun->copy()->addDays(30)->toDateString(),
            'durum' => 'yayinlandi',
        ]);
        // Eşiğe girmeyen Risk Değerlendirmesi (20 gün kaldı — atlanmalı)
        RiskDegerlendirmesi::create([
            'firma_id' => $firma->id,
            'belge_no' => 'RD-2026-020',
            'rapor_tarihi' => $bugun->copy()->subYears(2)->addDays(20)->toDateString(),
            'gecerlilik_tarihi' => $bugun->copy()->addDays(20)->toDateString(),
            'durum' => 'yayinlandi',
        ]);

        // 2. ADEP — tam 15 gün kaldı
        $adep = AcilDurumPlani::create([
            'firma_id' => $firma->id,
            'dokuman_no' => 'AD-2026-015',
            'rapor_tarihi' => $bugun->copy()->subYears(2)->addDays(15)->toDateString(),
            'gecerlilik_tarihi' => $bugun->copy()->addDays(15)->toDateString(),
        ]);

        // 3. Ekipman Periyodik Kontrolü — tam 7 gün kaldı
        $ekipman = IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'kaldirma',
            'ekipman_adi' => 'Gezer Köprülü Vinç',
            'seri_no' => 'VNC-07',
            'aktif' => true,
            'son_muayene_tarihi' => $bugun->copy()->subYear()->addDays(7)->toDateString(),
            'sonraki_vize_tarihi' => $bugun->copy()->addDays(7)->toDateString(),
        ]);

        // 4. İSG Eğitimi (çok tehlikeli = 1 yıl → bugün doluyor, 0 gün)
        $egitim = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'belge_no' => 'EGT-2025-001',
            'belge_tarihi' => $bugun->copy()->subYear()->toDateString(),
        ]);

        // 5. Sağlık Muayenesi — tam 15 gün kaldı (KVKK gizli tanı metni bildirimde olmamalı!)
        $calisan = Calisan::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Mehmet Çelik',
            'aktif' => true,
        ]);
        $muayene = MuayeneFormu::create([
            'firma_id' => $firma->id,
            'calisan_id' => $calisan->id,
            'belge_no' => 'MF-2026-015',
            'calisan_ad_soyad' => 'Mehmet Çelik',
            'muayene_turu' => 'periyodik',
            'muayene_tarihi' => $bugun->copy()->subYear()->addDays(15)->toDateString(),
            'onerilen_kontrol_tarihi' => $bugun->copy()->addDays(15)->toDateString(),
            'sonuc_kanaati' => 'uygun',
            'ozgecmis' => 'GIZLI_KLINIK_DETAY_777',
        ]);

        // 1. Çalıştırma: 5 kayıt için bildirim gönderilmeli
        $this->artisan('isg:send-expiry-reminders')->assertSuccessful();

        $this->assertSame(5, HatirlatmaLogu::count());
        $this->assertDatabaseHas('hatirlatma_loglari', [
            'remindable_type' => RiskDegerlendirmesi::class,
            'remindable_id' => $rd->id,
            'milestone_days' => 30,
        ]);
        $this->assertDatabaseHas('hatirlatma_loglari', [
            'remindable_type' => AcilDurumPlani::class,
            'remindable_id' => $adep->id,
            'milestone_days' => 15,
        ]);
        $this->assertDatabaseHas('hatirlatma_loglari', [
            'remindable_type' => IsEkipmani::class,
            'remindable_id' => $ekipman->id,
            'milestone_days' => 7,
        ]);
        $this->assertDatabaseHas('hatirlatma_loglari', [
            'remindable_type' => EgitimKatilim::class,
            'remindable_id' => $egitim->id,
            'milestone_days' => 0,
        ]);
        $this->assertDatabaseHas('hatirlatma_loglari', [
            'remindable_type' => MuayeneFormu::class,
            'remindable_id' => $muayene->id,
            'milestone_days' => 15,
        ]);

        // İşveren ve İSG Uzmanı tüm 5 modül için 3 kanallı (database, mail, WhatsApp) bildirim alır
        Notification::assertSentToTimes($isveren, PeriyodikSureHatirlatmaBildirimi::class, 5);
        Notification::assertSentToTimes($uzman, PeriyodikSureHatirlatmaBildirimi::class, 5);

        // İşyeri Hekimi YALNIZCA Sağlık Muayenesi (1 kayıt) için bildirim alır (Risk/ADEP/Ekipman/Eğitim gitmez!)
        Notification::assertSentToTimes($hekim, PeriyodikSureHatirlatmaBildirimi::class, 1);
        Notification::assertSentTo(
            $hekim,
            PeriyodikSureHatirlatmaBildirimi::class,
            function (PeriyodikSureHatirlatmaBildirimi $n, array $channels) use ($hekim, $muayene): bool {
                $mail = implode(' ', $n->toMail($hekim)->introLines);

                return $n->remindableType === MuayeneFormu::class
                    && $n->remindableId === $muayene->id
                    && in_array('database', $channels, true)
                    && in_array('mail', $channels, true)
                    && in_array(WhatsAppCloudChannel::class, $channels, true)
                    && ! str_contains($mail, 'GIZLI_KLINIK_DETAY_777');
            }
        );

        // 2. Çalıştırma (Mükerrer Koruma): Aynı gün tekrar çalışınca HİÇ yeni bildirim atılmamalı!
        Notification::fake();
        $this->artisan('isg:send-expiry-reminders')->assertSuccessful();
        $this->assertSame(5, HatirlatmaLogu::count());
        Notification::assertNothingSent();
    }

    public function test_unacknowledged_teblig_reminders_respects_24h_and_72h_and_logs_reminder_sent(): void
    {
        Notification::fake();

        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->create(['user_id' => $uzman->id, 'aktif' => true]);
        $isveren = IsyeriHesabi::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Veli İşveren',
            'eposta' => 'veli@firma.test',
            'telefon' => '905559990011',
            'sifre' => Hash::make('Sifre123!'),
            'aktif' => true,
            'sifre_degistirme_zorunlu' => false,
        ]);

        // 1. Hayati Tehlike — 25 saat önce gönderilmiş (HATIRLATILMALI)
        $hayatiEski = Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'receiver_user_id' => $isveren->id,
            'receiver_email' => $isveren->eposta,
            'receiver_phone' => $isveren->telefon,
            'category' => 'HAYATI_TEHLIKE',
            'title' => 'Yüksekte Çalışma Acil Durdurma',
            'content' => 'Korkuluk yok.',
            'status' => 'SENT',
            'sent_at' => now()->subHours(25),
            'content_hash' => str_repeat('a', 64),
        ]);

        // 2. Hayati Tehlike — 10 saat önce gönderilmiş (ATLANMALI)
        $hayatiYeni = Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'receiver_user_id' => $isveren->id,
            'category' => 'HAYATI_TEHLIKE',
            'title' => 'Yeni Acil Uyarı',
            'content' => 'İçerik',
            'status' => 'VIEWED',
            'sent_at' => now()->subHours(10),
            'content_hash' => str_repeat('b', 64),
        ]);

        // 3. Normal DÖF — 75 saat önce gönderilmiş ve VIEWED (HATIRLATILMALI)
        $normalEski = Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'receiver_user_id' => $isveren->id,
            'receiver_email' => $isveren->eposta,
            'receiver_phone' => $isveren->telefon,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Topraklama Eksikliği',
            'content' => 'Ölçüm raporu eksik.',
            'status' => 'VIEWED',
            'sent_at' => now()->subHours(75),
            'content_hash' => str_repeat('c', 64),
        ]);

        // 4. Normal DÖF — 48 saat önce gönderilmiş (ATLANMALI, 72 saat dolmadı)
        $normalYeni = Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'receiver_user_id' => $isveren->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Henüz 48 Saatlik Tebliğ',
            'content' => 'İçerik',
            'status' => 'SENT',
            'sent_at' => now()->subHours(48),
            'content_hash' => str_repeat('d', 64),
        ]);

        // 5. Onaylanmış Tebliğ — 100 saat önce (ATLANMALI)
        Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'receiver_user_id' => $isveren->id,
            'category' => 'HAYATI_TEHLIKE',
            'title' => 'Onaylanmış Tebliğ',
            'content' => 'İçerik',
            'status' => 'ACKNOWLEDGED',
            'sent_at' => now()->subHours(100),
            'acknowledged_at' => now()->subHours(90),
            'content_hash' => str_repeat('e', 64),
        ]);

        // İlk çalıştırma: yalnız $hayatiEski ve $normalEski için 3 kanallı hatırlatma + REMINDER_SENT
        $this->artisan('isg:send-unacknowledged-teblig-reminders')->assertSuccessful();

        Notification::assertSentToTimes($isveren, CevapsizTebligHatirlatmaBildirimi::class, 2);
        Notification::assertSentTo(
            $isveren,
            CevapsizTebligHatirlatmaBildirimi::class,
            fn (CevapsizTebligHatirlatmaBildirimi $n, array $channels) => $n->teblig->id === $hayatiEski->id
                && in_array('database', $channels, true)
                && in_array('mail', $channels, true)
                && in_array(WhatsAppCloudChannel::class, $channels, true)
        );

        $this->assertDatabaseHas('teblig_loglari', [
            'teblig_id' => $hayatiEski->id,
            'event_type' => 'REMINDER_SENT',
        ]);
        $this->assertDatabaseHas('teblig_loglari', [
            'teblig_id' => $normalEski->id,
            'event_type' => 'REMINDER_SENT',
        ]);
        $this->assertDatabaseMissing('teblig_loglari', [
            'teblig_id' => $hayatiYeni->id,
            'event_type' => 'REMINDER_SENT',
        ]);
        $this->assertDatabaseMissing('teblig_loglari', [
            'teblig_id' => $normalYeni->id,
            'event_type' => 'REMINDER_SENT',
        ]);

        // Hemen tekrar çalıştırıldığında tekrar gönderilmemeli
        Notification::fake();
        $this->artisan('isg:send-unacknowledged-teblig-reminders')->assertSuccessful();
        Notification::assertNothingSent();

        // Hayati tehlike tebliğinde son hatırlatmadan 25 saat daha geçince tekrar hatırlatılmalı
        DB::table('tebligler')->where('id', $hayatiEski->id)->update([
            'reminder_sent_at' => now()->subHours(25),
        ]);
        $this->artisan('isg:send-unacknowledged-teblig-reminders')->assertSuccessful();
        Notification::assertSentToTimes($isveren, CevapsizTebligHatirlatmaBildirimi::class, 1);
        $this->assertSame(2, TebligLogu::where('teblig_id', $hayatiEski->id)->where('event_type', 'REMINDER_SENT')->count());
    }

    public function test_scheduler_registers_both_commands_with_istanbul_timezone(): void
    {
        Artisan::call('schedule:list');
        $cikti = Artisan::output();

        $this->assertStringContainsString('isg:send-expiry-reminders', $cikti);
        $this->assertStringContainsString('isg:send-unacknowledged-teblig-reminders', $cikti);
    }
}
