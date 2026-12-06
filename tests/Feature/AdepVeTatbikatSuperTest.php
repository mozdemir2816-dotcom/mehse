<?php

namespace Tests\Feature;

use App\Filament\Pages\AcilDurumPlani as AcilDurumSayfasi;
use App\Filament\Pages\TatbikatTutanagi as TatbikatSayfasi;
use App\Models\AcilDurumKrokisi;
use App\Models\AcilDurumPlani;
use App\Models\AcilEkip;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\SahaBulgusu;
use App\Models\TatbikatTutanagi;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\AcilDurumHazirlik;
use App\Support\AcilDurumKrokisiUretici;
use App\Support\AcilEkipDurumu;
use App\Support\TatbikatDofAktarici;
use App\Support\TatbikatPeriyodu;
use App\Support\TatbikatTutanagiUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PhpOffice\PhpWord\IOFactory as WordIO;
use Tests\TestCase;
use ZipArchive;

/**
 * ADEP, Acil Durum Ekipleri, Kroki ve Tatbikat Tutanağı Faz 1–3 kapsamlı doğrulama testi.
 */
class AdepVeTatbikatSuperTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['rol' => 'sahip', 'name' => 'Test Uzman']);
        $this->actingAs($this->uzman);
    }

    public function test_on_calisan_alti_cok_tehlikeli_md11_4_uyumu_ve_adep_pdf_iyilestirmeleri(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 6,
        ]);

        // 1 asıl söndürme + 1 asıl ilkyardım + 1 yedek kurtarma (4 temel ekip oluştur)
        foreach (['sondurme' => 'Söndürme Ekibi', 'kurtarma' => 'Kurtarma Ekibi', 'koruma' => 'Koruma Ekibi', 'ilk_yardim' => 'İlk Yardım Ekibi'] as $tur => $ad) {
            AcilEkip::create(['firma_id' => $firma->id, 'tur' => $tur, 'ad' => $ad]);
        }
        $sondurme = AcilEkip::where('firma_id', $firma->id)->where('tur', 'sondurme')->firstOrFail();
        $kurtarma = AcilEkip::where('firma_id', $firma->id)->where('tur', 'kurtarma')->firstOrFail();
        $koruma = AcilEkip::where('firma_id', $firma->id)->where('tur', 'koruma')->firstOrFail();
        $ilkyardim = AcilEkip::where('firma_id', $firma->id)->where('tur', 'ilk_yardim')->firstOrFail();

        $sondurme->uyeler()->create(['ad_soyad' => 'Ahmet Yılmaz', 'uyelik' => 'asil', 'lider' => true]);
        $ilkyardim->uyeler()->create(['ad_soyad' => 'Ayşe Demir', 'uyelik' => 'asil', 'lider' => true]);
        $kurtarma->uyeler()->create(['ad_soyad' => 'Yedek Kişi', 'uyelik' => 'yedek']);

        // Md.11/4 (01.10.2021): <10 çalışan için tüm tehlike sınıflarında 1 destek elemanı yeterlidir
        $ozet = AcilEkipDurumu::ozet($firma);
        $this->assertSame(0, $ozet['kritik']);
        $this->assertSame('tam', $ozet['durumlar'][$kurtarma->id]['durum']);
        $this->assertSame('tam', $ozet['durumlar'][$koruma->id]['durum']);

        // Sayfada ekipSayaclari() yedek üyeyi asıl saymamalı, <10 çalışan Md.11/4 kuralını uygulamalı
        $sayfa = Livewire::test(AcilDurumSayfasi::class, ['firmaId' => $firma->id]);
        $sayac = $sayfa->instance()->ekipSayaclari();
        $this->assertSame(0, $sayac['kurtarma']['atanan']);
        $this->assertSame(0, $sayac['kurtarma']['eksik']); // <10 çalışan ve 1 destek elemanı atanmış
        $this->assertSame(1, $sayac['sondurme']['atanan']);
        $this->assertSame(1, $sayac['ilk_yardim']['atanan']);

        // ADEP PDF: İçindekiler (TOC), Md.11/4 metni, 5'li onay bloğu, SHA-256 ve MEHSE sembolü
        $plan = AcilDurumPlani::firmaIcin($firma);
        $this->assertSame(64, strlen($plan->belgeHash()));

        $html = view('pdf.acil-durum-plani', [
            'plan' => $plan->fresh('firma'),
            'firma' => $firma->fresh(),
            'hakkinda' => config('isg.acil_durum.hakkinda'),
        ])->render();

        foreach ([
            'İÇİNDEKİLER',
            'Md.11/4 gereği söndürme, kurtarma ve koruma görevlerinin tamamı için en az bir destek elemanının görevlendirilmesi yeterlidir',
            'Çalışan Temsilcisi',
            'Destek Elemanı / Acil Durum Koordinatörü',
            'Ahmet Yılmaz',
            'SHA-256:',
            strtoupper($plan->belgeHash()),
        ] as $parca) {
            $this->assertStringContainsString($parca, $html);
        }
    }

    public function test_maden_isyerinde_alti_aylik_tatbikat_periyodu_ve_hazirlik(): void
    {
        $madenFirma = Firma::factory()->for($this->uzman)->create([
            'nace_kodu' => '05.10.01',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 45,
        ]);
        $genelFirma = Firma::factory()->for($this->uzman)->create([
            'nace_kodu' => '25.11.01',
            'tehlike_sinifi' => 'tehlikeli',
            'calisan_sayisi' => 45,
        ]);

        $this->assertTrue(TatbikatPeriyodu::madenMi($madenFirma));
        $this->assertSame(6, TatbikatPeriyodu::periyotAy($madenFirma));
        $this->assertFalse(TatbikatPeriyodu::madenMi($genelFirma));
        $this->assertSame(12, TatbikatPeriyodu::periyotAy($genelFirma));

        // 8 ay önce tatbikat yapılmış olsun
        $sekizAyOnce = Carbon::today()->subMonths(8);
        foreach ([$madenFirma, $genelFirma] as $f) {
            TatbikatTutanagi::create([
                'firma_id' => $f->id,
                'senaryo_anahtari' => 'yangin',
                'tatbikat_tarihi' => $sekizAyOnce,
                'durum' => 'yapildi',
            ]);
        }

        // Maden firması 6 aylık süreyi aştığı için gecikmiş, genel firma ise 12 ay içinde uyumlu olmalı
        $madenOzet = TatbikatPeriyodu::firmaOzeti($madenFirma);
        $genelOzet = TatbikatPeriyodu::firmaOzeti($genelFirma);
        $this->assertTrue($madenOzet['gecikti']);
        $this->assertFalse($madenOzet['uyumlu']);
        $this->assertFalse($genelOzet['gecikti']);
        $this->assertTrue($genelOzet['uyumlu']);

        $madenPlan = AcilDurumPlani::firmaIcin($madenFirma);
        $genelPlan = AcilDurumPlani::firmaIcin($genelFirma);

        $madenKontrol = collect(AcilDurumHazirlik::kontrol($madenPlan)['kontroller'])
            ->first(fn ($k) => str_contains($k['baslik'], 'Tatbikat'));
        $genelKontrol = collect(AcilDurumHazirlik::kontrol($genelPlan)['kontroller'])
            ->first(fn ($k) => str_contains($k['baslik'], 'Tatbikat'));

        $this->assertNotNull($madenKontrol);
        $this->assertFalse($madenKontrol['tamam']);
        $this->assertStringContainsString('6 ayda bir', $madenKontrol['baslik']);
        $this->assertTrue($genelKontrol['tamam']);

        // Maden ADEP PDF'i 6 aylık periyot metnini göstermeli
        $html = view('pdf.acil-durum-plani', [
            'plan' => $madenPlan->fresh('firma'),
            'firma' => $madenFirma->fresh(),
            'hakkinda' => config('isg.acil_durum.hakkinda'),
        ])->render();
        $this->assertStringContainsString('6 Ayda Bir (Maden — Md.13/2)', $html);
        $this->assertStringContainsString('en geç 6 ayda bir', $html);
    }

    public function test_kroki_3b_enerji_unsuru_ve_2b_svg_tam_cizimi(): void
    {
        $this->assertArrayHasKey('enerji', AcilDurumKrokisi::YONETMELIK_UNSURLARI_3B);

        $firma3b = Firma::factory()->for($this->uzman)->create();
        $firma2b = Firma::factory()->for($this->uzman)->create();

        // 3B krokide elektrik kesme (W012) eklenince enerji unsuru 'var => true' olmalı
        $kroki3b = AcilDurumKrokisi::create([
            'firma_id' => $firma3b->id,
            'kroki3b' => [
                'S' => [
                    ['t' => 's', 'k' => 'W012', 'x' => 1, 'z' => 1],
                ],
                'G' => ['w' => 24, 'h' => 16, 'cell' => 2.5],
                'I' => [],
            ],
        ]);
        $kontrol3b = $kroki3b->yonetmelikKontrolu3b();
        $this->assertTrue($kontrol3b['enerji']['var']);

        // 2B kroki: odalar + kaçış yolları + serbest metinler + ISO 7010 semboller
        $kroki2b = AcilDurumKrokisi::create([
            'firma_id' => $firma2b->id,
            'semboller' => [
                ['tip' => 'yangin_tupu', 'x' => 120, 'y' => 180, 'r' => 15, 's' => 1.2],
                ['tip' => 'elektrik_pano', 'x' => 240, 'y' => 180],
            ],
            'ogeler' => [
                'odalar' => [
                    ['x' => 40, 'y' => 50, 'w' => 240, 'h' => 180, 'etiket' => 'Ana Atölye', 'renk' => '#e2e8f0'],
                ],
                'yollar' => [
                    ['noktalar' => [[80, 100], [320, 100], [520, 220]]],
                ],
                'metinler' => [
                    ['x' => 420, 'y' => 300, 'metin' => 'TOPLANMA ALANI', 'boyut' => 18, 'renk' => '#111827'],
                ],
            ],
        ]);

        $this->assertStringStartsWith('KRK-', $kroki2b->belgeNo());
        $this->assertSame(64, strlen($kroki2b->belgeHash()));

        $svg = AcilDurumKrokisiUretici::svgIcerigi($kroki2b);
        foreach (['Ana Atölye', 'TOPLANMA ALANI', '<polyline', $kroki2b->belgeNo(), 'marker-end="url(#kacis-ok)"'] as $parca) {
            $this->assertStringContainsString($parca, $svg);
        }
    }

    public function test_tatbikat_dof_havuzuna_aktarim_ve_mukerrer_onleme(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $t = TatbikatTutanagi::create([
            'firma_id' => $firma->id,
            'senaryo_anahtari' => 'yangin',
            'tatbikat_tarihi' => now()->toDateString(),
            'eksiklikler' => ['Acil çıkış levhası sönük'],
            'dof_onerileri' => [
                ['faaliyet' => 'Acil aydınlatma armatürü değişimi', 'sorumlu' => 'Bakım Şefi', 'tarih' => now()->addDays(15)->toDateString()],
                ['faaliyet' => 'Toplanma alanı zemin çizgisi yenileme', 'sorumlu' => 'İdari İşler', 'tarih' => now()->addDays(20)->toDateString()],
            ],
        ]);

        $ilk = TatbikatDofAktarici::dofSatiriAktar($t, 0);
        $this->assertInstanceOf(SahaBulgusu::class, $ilk);
        $this->assertSame('tatbikat_tutanaklari', $ilk->kaynak_tablo);
        $this->assertSame($t->id, $ilk->kaynak_kayit_id);
        $this->assertSame($ilk->id, $t->fresh()->dof_onerileri[0]['bulgu_id']);

        // Aynı satır tekrar aktarılırsa mükerrer kayıt açılmamalı
        $tekrar = TatbikatDofAktarici::dofSatiriAktar($t->fresh(), 0);
        $this->assertSame($ilk->id, $tekrar->id);
        $this->assertSame(1, SahaBulgusu::where('firma_id', $firma->id)->count());

        // Tümünü aktar: 1 yeni DÖF + 1 mevcut DÖF
        $sonuc = TatbikatDofAktarici::tumunuAktar($t->fresh());
        $this->assertSame(['eklenen' => 1, 'mevcut' => 1], $sonuc);
        $this->assertSame(2, SahaBulgusu::where('firma_id', $firma->id)->count());

        // İkinci kez tümünü aktar: 0 yeni, 2 mevcut
        $sonuc2 = TatbikatDofAktarici::tumunuAktar($t->fresh());
        $this->assertSame(['eklenen' => 0, 'mevcut' => 2], $sonuc2);

        // Eksiklik doğrudan aktarım + mükerrer koruması
        $eksBulgu = TatbikatDofAktarici::eksiklikAktar($t->fresh(), 0);
        $this->assertInstanceOf(SahaBulgusu::class, $eksBulgu);
        $this->assertSame($eksBulgu->id, TatbikatDofAktarici::eksiklikAktar($t->fresh(), 0)->id);
        $this->assertSame(3, SahaBulgusu::where('firma_id', $firma->id)->count());
    }

    public function test_tatbikat_kaydi_yillik_plan_ve_adep_otomatik_senkronize_eder(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['nace_kodu' => '25.11.01']);
        $plan = AcilDurumPlani::firmaIcin($firma);
        $yil = now()->year;
        $tarih = Carbon::create($yil, 5, 14);
        $yp = YillikPlan::firmaYilIcin($firma, $yil);

        Livewire::test(TatbikatSayfasi::class, ['firmaId' => $firma->id])
            ->set('tatbikatTarihi', $tarih->toDateString())
            ->set('durum', 'yapildi')
            ->set('tahliyeDk', 3)
            ->callAction('kaydet');

        $t = TatbikatTutanagi::where('firma_id', $firma->id)->latest('id')->firstOrFail();

        // ADEP otomatik güncellenmiş olmalı
        $adepUygulama = $plan->fresh()->uygulama;
        $this->assertSame($tarih->toDateString(), $adepUygulama['son_tatbikat']);
        $this->assertSame($tarih->copy()->addMonths(12)->toDateString(), $adepUygulama['sonraki_tatbikat']);
        $this->assertSame($t->belgeNo(), $adepUygulama['tutanak_ref']);

        // Yıllık Çalışma Planı 5. ayda (0-tabanlı indeks 4) 'tamamlandi' (G) işaretli olmalı
        $tatbikatSatiri = collect($yp->fresh()->faaliyetler ?? [])
            ->first(fn ($s) => str_contains(mb_strtolower((string) ($s['faaliyet'] ?? ''), 'UTF-8'), 'tatbikat'));
        $this->assertNotNull($tatbikatSatiri);
        $this->assertSame('tamamlandi', $tatbikatSatiri['aylar'][4] ?? null);
    }

    public function test_tatbikat_mevcut_foto_yonetimi_dropdown_ekleme_ve_ciktilar(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['nace_kodu' => '05.10.01']);
        $calisan = Calisan::factory()->for($firma)->create([
            'ad_soyad' => 'Zeynep Kaya',
            'gorev' => 'Operatör',
        ]);

        $bugun = Carbon::today();
        $t = TatbikatTutanagi::create([
            'firma_id' => $firma->id,
            'senaryo_anahtari' => 'yangin',
            'tatbikat_tarihi' => $bugun->toDateString(),
            'durum' => 'yapildi',
            'degerlendirmeler' => [
                ['soru' => 'Alarm duyuldu mu?', 'cevap' => 'evet'],
                ['soru' => 'Tahliye düzenli miydi?', 'cevap' => 'kismen'],
                ['soru' => 'Yoklama alındı mı?', 'cevap' => 'evet'],
                ['soru' => 'Söndürücü kullanıldı mı?', 'cevap' => 'hayir'],
            ],
            'fotograflar' => [
                'tatbikat/eski-foto-1.jpg',
                ['yol' => 'tatbikat/foto-2.jpg', 'aciklama' => 'Silinecek kare'],
            ],
        ]);

        // Kontrol listesi başarı özeti (%63: (2 + 0.5) / 4 = 62.5 -> 63)
        $ozet = $t->kontrolOzeti();
        $this->assertSame(63, $ozet['oran']);
        $this->assertSame(2, $ozet['evet']);
        $this->assertSame(1, $ozet['kismen']);
        $this->assertSame(1, $ozet['hayir']);

        // Livewire düzenle -> fotoğraf açıklama düzenle + 2. fotoğrafı sil + dropdown'dan ekip & katılımcı ekle
        $sayfa = Livewire::test(TatbikatSayfasi::class, ['firmaId' => $firma->id])
            ->call('duzenle', $t->id)
            ->assertCount('mevcutFotograflar', 2)
            ->call('mevcutFotografAciklama', 0, 'Yangın söndürme anı')
            ->call('mevcutFotografSil', 1)
            ->set('seciliEkipCalisanId', $calisan->id)
            ->set('seciliEkipTipi', 'Söndürme Ekibi')
            ->call('seciliCalisaniEkibeEkle')
            ->set('seciliKatilimciCalisanId', $calisan->id)
            ->call('seciliCalisaniKatilimciEkle')
            ->callAction('kaydet');

        $tGuncel = $t->fresh();
        $this->assertCount(1, $tGuncel->fotograflar);
        $this->assertSame('tatbikat/eski-foto-1.jpg', TatbikatTutanagi::fotoYolu($tGuncel->fotograflar[0]));
        $this->assertSame('Yangın söndürme anı', TatbikatTutanagi::fotoAciklama($tGuncel->fotograflar[0]));
        $this->assertContains('Zeynep Kaya', array_column($tGuncel->ekipler ?? [], 'ad_soyad'));
        $this->assertContains('Zeynep Kaya', array_column($tGuncel->katilimcilar ?? [], 'ad_soyad'));

        // Bağımsız Katılımcı İmza Föyü PDF
        $foyHtml = view('pdf.tatbikat-imza-foyu', ['tutanak' => $tGuncel, 'firma' => $firma])->render();
        $this->assertStringContainsString('KATILIMCI İMZA FÖYÜ', $foyHtml);
        $this->assertStringContainsString($tGuncel->belgeNo().'-EK', $foyHtml);
        $this->assertStringContainsString('Zeynep Kaya', $foyHtml);
        $this->assertStringContainsString('SHA-256:', $foyHtml);

        $foyYanit = TatbikatTutanagiUretici::imzaFoyuPdf($tGuncel);
        ob_start();
        $foyYanit->sendContent();
        $this->assertStringStartsWith('%PDF', ob_get_clean());

        // Word çıktısı: MEHSE logo, Belge No, SHA-256, Başarı %, Ekip İmza sütunu
        $docxYol = tempnam(sys_get_temp_dir(), 'tat-super').'.docx';
        WordIO::createWriter(TatbikatTutanagiUretici::wordBelgesi($tGuncel), 'Word2007')->save($docxYol);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($docxYol) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $hasMedia = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_starts_with((string) $zip->getNameIndex($i), 'word/media/')) {
                $hasMedia = true;
                break;
            }
        }
        $zip->close();
        @unlink($docxYol);

        $this->assertTrue($hasMedia, 'Word belgesinde MEHSE logosu gömülü olmalıdır.');
        foreach ([$tGuncel->belgeNo(), 'SHA-256:', 'Başarı: %63', '6 Ay (Maden)', 'Zeynep Kaya'] as $parca) {
            $this->assertStringContainsString($parca, $xml);
        }

        // Tek tıkla sonraki dönem planlama (Maden firması -> +6 ay)
        $sayfa->call('sonrakiDonemiPlanla')
            ->assertSet('durum', 'planlandi')
            ->assertSet('tatbikatTarihi', $bugun->copy()->addMonths(6)->toDateString());
    }
}
