<?php

namespace Tests\Feature;

use App\Filament\Pages\HizliSahaBulgusu;
use App\Filament\Pages\IsgKatipSozlesmeleri;
use App\Filament\Pages\IsverenTebligleri;
use App\Filament\Pages\MeslekHastaligiBildirimi;
use App\Filament\Pages\MuayeneFormu;
use App\Filament\Pages\OrtamOlcumleri;
use App\Models\AcilDurumKrokisi;
use App\Models\Calisan;
use App\Models\CalisanTemsilcisiSecimi;
use App\Models\Firma;
use App\Models\IsgKatipSozlesmesi;
use App\Models\IsKazasiRaporu;
use App\Models\KimyasalUrun;
use App\Models\KkdZimmet;
use App\Models\MeslekHastaligiBildirimi as MeslekHastaligiBildirimiModel;
use App\Models\MuayeneFormu as MuayeneFormuModel;
use App\Models\OrtamOlcumu;
use App\Models\QrBildirimNoktasi;
use App\Models\RamakKalaBildirimi;
use App\Models\SahaBulgusu;
use App\Models\Teblig;
use App\Models\User;
use App\Notifications\PeriyodikSureHatirlatmaBildirimi;
use App\Support\FirmaEvrakZipUretici;
use App\Support\PeriyodikHatirlatmaServisi;
use App\Support\RamakKalaDofDonusturucu;
use App\Support\SgkBildirimSayaci;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class Faz2ModullerTamamlamaTest extends TestCase
{
    use RefreshDatabase;

    public function test_qr_ramak_kala_convert_to_dof_creates_linked_saha_bulgusu_for_employer_proof_flow(): void
    {
        Notification::fake();

        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->create(['user_id' => $uzman->id, 'aktif' => true]);
        $nokta = QrBildirimNoktasi::create([
            'firma_id' => $firma->id,
            'bolum' => 'Kaynak Atölyesi',
            'token' => Str::random(24),
            'aktif' => true,
        ]);

        $bildirim = RamakKalaBildirimi::create([
            'company_id' => $firma->id,
            'qr_nokta_id' => $nokta->id,
            'bolum' => 'Kaynak Atölyesi',
            'bildirim_turu' => 'tehlikeli_durum',
            'aciklama' => 'Topraklama kablosu zedelenmiş',
            'status' => RamakKalaBildirimi::STATUS_NEW,
        ]);

        $termin = now()->addDays(10)->toDateString();
        $dof = RamakKalaDofDonusturucu::donustur($bildirim, $uzman, [
            'termin' => $termin,
            'oncelik' => 'kritik',
            'sorumlu' => 'Elektrik Bakım Şefi',
            'teblig_olustur' => false,
        ]);

        $bildirim->refresh();
        $this->assertNotNull($bildirim->saha_bulgusu_id);

        $bulgu = SahaBulgusu::find($bildirim->saha_bulgusu_id);
        $this->assertNotNull($bulgu);
        $this->assertSame('kritik', $bulgu->oncelik);
        $this->assertSame('Elektrik Bakım Şefi', $bulgu->sorumlu);
        $this->assertSame($termin, $bulgu->termin?->toDateString());
        $this->assertTrue($bulgu->isverenKanitYukleyebilirMi());
        $this->assertSame($bulgu->id, $dof->maddeler[0]['bulgu_id'] ?? null);
    }

    public function test_hizli_saha_bulgusu_duzenle_edits_open_record(): void
    {
        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->create(['user_id' => $uzman->id, 'aktif' => true]);
        $bulgu = SahaBulgusu::create([
            'firma_id' => $firma->id,
            'bolum' => 'Depo',
            'uygunsuzluk' => 'Eski tespit metni',
            'oncelik' => 'orta',
            'durum' => 'acik',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($uzman, 'web');

        Livewire::test(HizliSahaBulgusu::class, ['firmaId' => $firma->id])
            ->callAction('duzenle', data: [
                'bolum' => 'Ana Depo',
                'gozlem_konumu' => 'A-Koridoru',
                'uygunsuzluk' => 'Güncellenmiş tespit metni',
                'aksiyon' => 'Yeni raf sabitlemesi yapılacak',
                'oncelik' => 'yuksek',
                'sorumlu' => 'Depo Sorumlusu',
                'termin' => now()->addDays(7)->toDateString(),
            ], arguments: ['id' => $bulgu->id])
            ->assertHasNoActionErrors();

        $bulgu->refresh();
        $this->assertSame('Ana Depo', $bulgu->bolum);
        $this->assertSame('Güncellenmiş tespit metni', $bulgu->uygunsuzluk);
        $this->assertSame('yuksek', $bulgu->oncelik);
    }

    public function test_denetim_dosyasi_ek_belgeleri_includes_msds_kroki_temsilci_and_excludes_health_teblig(): void
    {
        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->create(['user_id' => $uzman->id, 'aktif' => true]);

        KimyasalUrun::create([
            'firma_id' => $firma->id,
            'urun_adi' => 'Tiner 100',
            'aktif' => true,
        ]);

        AcilDurumKrokisi::create([
            'firma_id' => $firma->id,
            'baslik' => 'Zemin Kat Krokisi',
            'veri' => ['duvarlar' => [], 'semboller' => []],
        ]);

        CalisanTemsilcisiSecimi::create([
            'firma_id' => $firma->id,
            'secim_tarihi' => now()->toDateString(),
            'adaylar' => [['ad' => 'Ali Yılmaz', 'oy' => 12, 'secildi' => true]],
        ]);

        // Normal İSG tebliği dahil edilmeli
        $genelTeblig = Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'receiver_user_id' => $uzman->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'DÖF Tebliği',
            'content' => 'Eksikliklerin giderilmesi hakkında resmi tebliğ.',
            'status' => 'SENT',
            'sent_at' => now(),
            'content_hash' => hash('sha256', 'genel'),
        ]);

        // KVKK m.6 Sağlık tebliği denetim dosyasına DAHİL EDİLMEMELİ
        $saglikTeblig = Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'receiver_user_id' => $uzman->id,
            'category' => 'SAGLIK_UYARI',
            'title' => 'Gizli Sağlık Tebliği',
            'content' => 'Sağlık muayene tebliği.',
            'status' => 'SENT',
            'sent_at' => now(),
            'content_hash' => hash('sha256', 'saglik'),
        ]);

        $ekler = FirmaEvrakZipUretici::ekDenetimBelgeleri($firma);

        $this->assertArrayHasKey('kimyasal-msds-envanteri.pdf', $ekler);
        $this->assertArrayHasKey('acil-durum-krokisi.pdf', $ekler);
        $this->assertArrayHasKey('calisan-temsilcisi-atama-tutanagi.pdf', $ekler);
        $this->assertArrayHasKey('tebligler/'.Str::slug($genelTeblig->teblig_no).'.pdf', $ekler);
        $this->assertArrayNotHasKey('tebligler/'.Str::slug($saglikTeblig->teblig_no).'.pdf', $ekler);
    }

    public function test_muayene_meslek_hastaligi_and_draft_teblig_edit_flows(): void
    {
        $hekim = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->create(['user_id' => $hekim->id, 'aktif' => true]);

        $muayene = MuayeneFormuModel::create([
            'firma_id' => $firma->id,
            'calisan_ad_soyad' => 'Veli Kaya',
            'muayene_tarihi' => now()->toDateString(),
            'muayene_turu' => 'periyodik',
            'sonuc_kanaati' => 'uygun',
        ]);

        $mh = MeslekHastaligiBildirimiModel::create([
            'firma_id' => $firma->id,
            'calisan_ad_soyad' => 'Ayşe Demir',
            'ogrenme_kaynagi' => 'saglik_kurulu',
            'ogrenme_tarihi' => now()->toDateString(),
            'sgk_bildirimi_yapildi' => false,
        ]);

        $taslak = Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $hekim->id,
            'receiver_user_id' => $hekim->id,
            'category' => 'GENEL',
            'title' => 'Eski Taslak Başlığı',
            'content' => 'Eski taslak metni burada yer alıyor.',
            'status' => 'DRAFT',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($hekim, 'web');

        // 1) MuayeneFormu düzenleme
        Livewire::test(MuayeneFormu::class, ['firmaId' => $firma->id])
            ->call('duzenle', $muayene->id)
            ->set('sonucKanaati', 'sartli_uygun')
            ->set('sartAciklamasi', 'Yüksekte çalışamaz')
            ->callAction('kaydet');

        $this->assertSame(1, MuayeneFormuModel::where('firma_id', $firma->id)->count());
        $this->assertSame('sartli_uygun', $muayene->fresh()->sonuc_kanaati);

        // 2) MeslekHastaligiBildirimi düzenleme
        Livewire::test(MeslekHastaligiBildirimi::class, ['firmaId' => $firma->id])
            ->call('duzenle', $mh->id)
            ->set('sgkBildirimiYapildi', true)
            ->set('sgkBildirimTarihi', now()->toDateString())
            ->callAction('kaydet');

        $this->assertSame(1, MeslekHastaligiBildirimiModel::where('firma_id', $firma->id)->count());
        $this->assertTrue($mh->fresh()->sgk_bildirimi_yapildi);

        // 3) IsverenTebligleri DRAFT düzenleme
        Livewire::test(IsverenTebligleri::class, ['firmaId' => $firma->id])
            ->call('taslakDuzenle', $taslak->id)
            ->set('tebligBaslik', 'Güncel Taslak Başlığı')
            ->set('tebligIcerik', 'Güncellenmiş taslak tebliğ metni en az 15 karakter.')
            ->call('taslakKaydet', false);

        $this->assertSame(1, Teblig::where('company_id', $firma->id)->count());
        $this->assertSame('Güncel Taslak Başlığı', $taslak->fresh()->title);
    }

    public function test_isg_katip_manual_contract_create_and_delete(): void
    {
        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->create(['user_id' => $uzman->id, 'unvan' => 'Katip Test A.Ş.', 'aktif' => true]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($uzman, 'web');

        Livewire::test(IsgKatipSozlesmeleri::class)
            ->callAction('sozlesmeEkle', data: [
                'firma_id' => $firma->id,
                'kisi_ad' => 'Can Uzman',
                'sertifika_tipi' => 'A Sınıfı İş Güvenliği Uzmanı',
                'calisma_suresi' => '600 dk',
                'baslangic_tarihi' => now()->toDateString(),
                'bitis_tarihi' => now()->addYear()->toDateString(),
                'statu' => 'Sözleşme Devam Ediyor',
                'onay_durumu' => 'Onaylandı',
            ])
            ->assertHasNoActionErrors();

        $sozlesme = IsgKatipSozlesmesi::where('user_id', $uzman->id)->first();
        $this->assertNotNull($sozlesme);
        $this->assertSame('Katip Test A.Ş.', $sozlesme->hizmet_alan_unvan);

        Livewire::test(IsgKatipSozlesmeleri::class)
            ->call('sozlesmeSil', $sozlesme->id);

        $this->assertDatabaseMissing('isg_katip_sozlesmeleri', ['id' => $sozlesme->id]);
    }

    public function test_ortam_olcumleri_lab_pdf_private_storage_download(): void
    {
        Storage::fake('local');
        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->create(['user_id' => $uzman->id, 'aktif' => true]);

        $yol = 'ortam-olcum-rapor/'.$firma->id.'/gurultu-raporu.pdf';
        Storage::disk('local')->put($yol, '%PDF-1.4 sahte rapor');

        OrtamOlcumu::create([
            'firma_id' => $firma->id,
            'olcumler' => [[
                'grup' => 'Fiziksel',
                'parametre' => 'Gürültü Ölçümü',
                'rapor_dosyasi' => $yol,
                'rapor_dosya_adi' => 'gurultu-raporu.pdf',
            ]],
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($uzman, 'web');

        Livewire::test(OrtamOlcumleri::class, ['firmaId' => $firma->id])
            ->call('labRaporuIndir', 0)
            ->assertFileDownloaded('gurultu-olcumu.pdf');
    }

    public function test_cron_sends_ortam_olcum_kkd_and_sgk_3_business_day_alerts_with_dedup(): void
    {
        Notification::fake();

        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $hekim = User::factory()->create(['rol' => 'isyeri_hekimi', 'aktif' => true]);
        $firma = Firma::factory()->create(['user_id' => $uzman->id, 'aktif' => true]);
        DB::table('kullanici_firmalar')->insert(['user_id' => $hekim->id, 'firma_id' => $firma->id]);

        $calisan = Calisan::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Hasan Çalışan',
            'aktif' => true,
        ]);

        // Referans gün: 2026-06-10 Çarşamba (resmi tatil değil, hafta içi)
        $ref = Carbon::parse('2026-06-10', 'Europe/Istanbul');

        // 1) Ortam Ölçümü — 15 gün kaldı
        OrtamOlcumu::create([
            'firma_id' => $firma->id,
            'olcumler' => [[
                'grup' => 'Fiziksel',
                'parametre' => 'Gürültü Ölçümü',
                'bolge' => 'Pres Hattı',
                'sonraki_olcum_tarihi' => $ref->copy()->addDays(15)->toDateString(),
            ]],
        ]);

        // 2) KKD Zimmet — 7 gün kaldı
        KkdZimmet::create([
            'firma_id' => $firma->id,
            'calisan_id' => $calisan->id,
            'tur' => 'Baret',
            'durum' => 'teslim_edildi',
            'teslim_tarihi' => $ref->copy()->subYear()->toDateString(),
            'yenileme_tarihi' => $ref->copy()->addDays(7)->toDateString(),
        ]);

        // 3) İş Kazası — 3 iş günü son günü = $ref (2026-06-05 Cuma + 3 iş günü = 2026-06-10 Çarşamba)
        $kazaTarihi = Carbon::parse('2026-06-05', 'Europe/Istanbul');
        $this->assertSame($ref->toDateString(), SgkBildirimSayaci::isGunuEkle($kazaTarihi, 3)->toDateString());
        IsKazasiRaporu::create([
            'firma_id' => $firma->id,
            'kaza_tarihi' => $kazaTarihi->toDateString(),
            'sgk_bildirimi_yapildi' => false,
        ]);

        // 4) Meslek Hastalığı — bildirim_son_tarihi = $ref
        MeslekHastaligiBildirimiModel::create([
            'firma_id' => $firma->id,
            'calisan_ad_soyad' => 'Hasan Çalışan',
            'ogrenme_kaynagi' => 'saglik_kurulu',
            'ogrenme_tarihi' => $kazaTarihi->toDateString(),
            'sgk_bildirimi_yapildi' => false,
        ]);

        $sonuc1 = PeriyodikHatirlatmaServisi::calistir($ref);
        $this->assertSame(1, $sonuc1['detay']['ortam_olcum']);
        $this->assertSame(1, $sonuc1['detay']['kkd']);
        $this->assertSame(2, $sonuc1['detay']['sgk_3_is_gunu']);

        // İşyeri Hekimi SGK 3 iş günü alarmını almış olmalı, KKD/Ortam almamış olmalı
        Notification::assertSentTo($hekim, PeriyodikSureHatirlatmaBildirimi::class, fn ($n) => str_contains($n->modulEtiketi, 'SGK 3 İş Günü'));
        Notification::assertNotSentTo($hekim, PeriyodikSureHatirlatmaBildirimi::class, fn ($n) => $n->modulEtiketi === 'KKD Zimmet Yenileme');

        // İkinci çalıştırmada mükerrer gönderim engellenmeli (0 yeni, 4 atlanan)
        $sonuc2 = PeriyodikHatirlatmaServisi::calistir($ref);
        $this->assertSame(0, $sonuc2['gonderilen']);
        $this->assertSame(4, $sonuc2['atlanan']);
    }

    public function test_osgb_assigned_expert_sees_shared_firm_via_calisma_portfoyu(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $atananUzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $ilgisizUzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);

        $firma = Firma::factory()->create(['user_id' => $sahip->id, 'unvan' => 'Paylaşılan OSGB Firması', 'aktif' => true]);
        DB::table('kullanici_firmalar')->insert(['user_id' => $atananUzman->id, 'firma_id' => $firma->id]);

        $this->actingAs($atananUzman, 'web');
        $this->assertTrue(Firma::calismaPortfoyu($atananUzman)->whereKey($firma->id)->exists());

        $this->actingAs($ilgisizUzman, 'web');
        $this->assertFalse(Firma::calismaPortfoyu($ilgisizUzman)->whereKey($firma->id)->exists());
    }
}
