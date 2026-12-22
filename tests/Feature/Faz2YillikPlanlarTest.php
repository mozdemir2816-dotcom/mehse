<?php

namespace Tests\Feature;

use App\Filament\Pages\EgitimKatilim as EgitimKatilimSayfasi;
use App\Filament\Pages\YillikPlan\YillikCalismaPlani;
use App\Filament\Pages\YillikPlan\YillikDegerlendirmeRaporu;
use App\Filament\Pages\YillikPlan\YillikEgitimPlani;
use App\Models\Calisan;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsgKatipSozlesmesi;
use App\Models\KontrolKarti;
use App\Models\PkdKaydi;
use App\Models\SahaDenetimi;
use App\Models\Taseron;
use App\Models\TaseronBelgesi;
use App\Models\ToolboxKonusmasi;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\EgitimIcerikOlusturucu;
use App\Support\EgitimKonulari;
use App\Support\FirmaDevirServisi;
use App\Support\IseOzguSenkron;
use App\Support\YillikCalismaBelgeUretici;
use App\Support\YillikDegerlendirmeVerisi;
use App\Support\YillikEgitimBelgeUretici;
use App\Support\YillikPlanExcelUretici;
use App\Support\YillikPlanGerceklesme;
use App\Support\YillikPlanSablonu;
use App\Support\YillikPlanUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class Faz2YillikPlanlarTest extends TestCase
{
    use RefreshDatabase;

    private function hazirlaFirma(?User $user = null, array $ek = []): array
    {
        $user ??= User::factory()->create(['rol' => 'sahip', 'unvan' => 'a_sinifi', 'aktif' => true]);
        $firma = Firma::factory()->for($user)->create(array_merge([
            'unvan' => 'Faz2 Yıllık Plan A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 30,
            'sozlesme_baslangic' => '2025-01-01',
        ], $ek));

        return [$user, $firma];
    }

    public function test_kaldirma_hatali_yedek_kalkti_ve_altı_eksik_modul_g_islenir(): void
    {
        [$user, $firma] = $this->hazirlaFirma();
        $this->actingAs($user);

        $plan = YillikPlan::firmaYilIcin($firma, 2026);

        // Yalnızca basınçlı kap + yangın algılama ekipmanı ekle (kaldırma ekipmanı YOK!)
        IsEkipmani::create([
            'firma_id' => $firma->id,
            'ekipman_adi' => 'Hava Kompresörü 1',
            'kategori' => 'basincli_kap',
            'son_muayene_tarihi' => '2026-03-10',
            'aktif' => true,
        ]);

        // Satır 14: Yangın algılama / alarm -> Periyodik Kontrol
        IsEkipmani::create([
            'firma_id' => $firma->id,
            'ekipman_adi' => 'Yangın Algılama ve İhbar Paneli',
            'kategori' => 'yangin_algilama',
            'tip' => 'duman_dedektoru',
            'son_muayene_tarihi' => '2026-04-12',
            'aktif' => true,
        ]);

        // Satır 8: Toolbox -> ToolBox modülü (yalnız bu firmaya ait kayıt)
        $tb = ToolboxKonusmasi::create([
            'user_id' => $user->id,
            'firma_id' => $firma->id,
            'baslik' => 'Yüksekte Çalışma Brifingi',
            'dosya_adi' => 'yuksekte.pdf',
            'dosya_yolu' => 'toolbox/yuksekte.pdf',
            'boyut' => 1024,
        ]);
        $tb->timestamps = false;
        $tb->created_at = Carbon::parse('2026-02-15 10:00:00');
        $tb->save();

        // Satır 12: Acil çıkışlar / levhalar / aydınlatma -> Kontrol Kartı
        KontrolKarti::create([
            'firma_id' => $firma->id,
            'sablon' => 'acil_cikis_kontrol',
            'alan_adi' => 'Acil Çıkış Kapısı ve Aydınlatma',
            'kontrol_tarihi' => '2026-05-18',
        ]);

        // Satır 21: KKD saha denetimi -> Saha Denetimi
        SahaDenetimi::create([
            'firma_id' => $firma->id,
            'denetim_tarihi' => '2026-06-20',
            'durum' => 'tamamlandi',
        ]);

        // Satır 24: PKD -> Patlamadan Korunma modülü
        PkdKaydi::create([
            'firma_id' => $firma->id,
            'dokuman_no' => 'PKD-2026-01',
            'bolum' => 'Boyahane',
            'dokuman_tarihi' => '2026-07-09',
            'durum' => 'yururlukte',
        ]);

        // Satır 33: Alt işveren / taşeron -> Taşeron Yönetimi
        $taseron = Taseron::create([
            'firma_id' => $firma->id,
            'unvan' => 'Beta Montaj Ltd.',
            'sozlesme_baslangic' => '2026-08-04',
            'aktif' => true,
        ]);
        $belge = TaseronBelgesi::create([
            'taseron_id' => $taseron->id,
            'tur' => 'isg_sozlesmesi',
            'baslik' => 'İSG Protokolü',
        ]);
        $belge->timestamps = false;
        $belge->created_at = Carbon::parse('2026-09-11 09:00:00');
        $belge->save();

        YillikPlanGerceklesme::isle($plan);
        $faaliyetler = collect($plan->fresh()->faaliyetler);

        // Kaldırma ve iletme (Satır 15): kaldırma ekipmanı olmadığı için Mart ayında (index 2) kesinlikle 'tamamlandi' OLMAMALI
        $kaldirma = $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Kaldırma ve iletme'));
        $this->assertNotSame('tamamlandi', $kaldirma['aylar'][2], 'Hatalı yedek kalkmalıydı: kompresör muayenesi kaldırma satırını G yapmamalı.');
        $this->assertNotSame('tamamlandi', $kaldirma['aylar'][3]);

        // Basınçlı kap Mart (2) gerçekleşmiş olmalı
        $basincli = $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Basınçlı kap'));
        $this->assertSame('tamamlandi', $basincli['aylar'][2]);

        // Satır 8 (Toolbox) -> Şubat (1)
        $toolbox = $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'toolbox'));
        $this->assertSame('tamamlandi', $toolbox['aylar'][1]);

        // Satır 12 (Acil çıkışlar / aydınlatma) -> Mayıs (4)
        $acilCikis = $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Acil çıkış yolları'));
        $this->assertSame('tamamlandi', $acilCikis['aylar'][4]);

        // Satır 14 (Yangın algılama / alarm) -> Nisan (3)
        $yanginAlgilama = $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Yangın algılama'));
        $this->assertSame('tamamlandi', $yanginAlgilama['aylar'][3]);

        // Satır 21 (KKD saha denetimi) -> Haziran (5)
        $kkdDenetim = $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'KKD kullanımının saha denetimi'));
        $this->assertSame('tamamlandi', $kkdDenetim['aylar'][5]);

        // Satır 24 (PKD) -> Temmuz (6)
        $pkd = $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Patlamadan korunma'));
        $this->assertSame('tamamlandi', $pkd['aylar'][6]);

        // Satır 33 (Alt işveren / taşeron) -> Ağustos (7) ve Eylül (8)
        $taseronSatiri = $faaliyetler->first(fn ($f) => str_contains($f['faaliyet'], 'Alt işveren / taşeron'));
        $this->assertSame('tamamlandi', $taseronSatiri['aylar'][7]);
        $this->assertSame('tamamlandi', $taseronSatiri['aylar'][8]);
    }

    public function test_isyeri_hekimi_yillik_planlarda_salt_okunur_erisime_sahiptir(): void
    {
        [$admin, $firma] = $this->hazirlaFirma();

        $hekim = User::factory()->create([
            'rol' => User::ROL_ISYERI_HEKIMI,
            'unvan' => 'isyeri_hekimi',
            'aktif' => true,
        ]);
        DB::table('kullanici_firmalar')->insert([
            'user_id' => $hekim->id,
            'firma_id' => $firma->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        YillikPlan::firmaYilIcin($firma, 2026);

        $this->actingAs($hekim, 'web');

        // 3 sayfa da 200 OK ve salt-okunur banner görünür
        Livewire::test(YillikCalismaPlani::class)
            ->set('firmaId', $firma->id)
            ->assertOk()
            ->assertSee('İşyeri Hekimi (Salt-Okunur Erişim)')
            ->assertDontSee('Faaliyet ekle')
            ->assertActionHidden('gerceklesmeleriIsle')
            ->assertActionHidden('sektorSablonuUygula')
            ->assertActionHidden('planiKaydet')
            ->assertActionVisible('calismaPdf');

        Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->assertOk()
            ->assertSee('İşyeri Hekimi (Salt-Okunur Erişim)')
            ->assertDontSee('Eğitim satırı ekle')
            ->assertActionHidden('otomatikPlanUret')
            ->assertActionHidden('egitimKayitlariniIsle')
            ->assertActionHidden('planiKaydet')
            ->assertActionVisible('egitimPdf');

        Livewire::test(YillikDegerlendirmeRaporu::class)
            ->set('firmaId', $firma->id)
            ->assertOk()
            ->assertSee('İşyeri Hekimi (Salt-Okunur Erişim)')
            ->assertDontSee('Sistemden Yeniden Doldur')
            ->assertActionHidden('degerlendirmeSistemdenDoldur')
            ->assertActionHidden('planiKaydet')
            ->assertActionVisible('pdf')
            ->assertActionVisible('degerlendirmeExcel');

        // Yazma metotlarına doğrudan Livewire çağrıları 403 Forbidden döner
        Livewire::test(YillikCalismaPlani::class)
            ->set('firmaId', $firma->id)
            ->call('ayHucresiDegistir', 'faaliyetler', 0, 0, 'P')
            ->assertForbidden();

        Livewire::test(YillikCalismaPlani::class)
            ->set('firmaId', $firma->id)
            ->call('faaliyetEkle')
            ->assertForbidden();

        Livewire::test(YillikCalismaPlani::class)
            ->set('firmaId', $firma->id)
            ->call('planiKaydet')
            ->assertForbidden();

        Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->call('egitimEkle')
            ->assertForbidden();

        Livewire::test(YillikDegerlendirmeRaporu::class)
            ->set('firmaId', $firma->id)
            ->call('degerlendirmeEkle')
            ->assertForbidden();
    }

    public function test_donem_hesabi_gelecek_yil_uyarisi_ve_firma_devri_sonrasi_atama_tarihi(): void
    {
        [$sahip, $gelecekFirma] = $this->hazirlaFirma(ek: ['sozlesme_baslangic' => '2027-03-01']);
        $this->actingAs($sahip);

        // Gelecek yıl başlangıçlı firma 2026 raporu için dönem dışı + uyarı
        $this->assertTrue(YillikDegerlendirmeVerisi::donemGecersizMi($gelecekFirma, 2026));
        $this->assertSame('Dönem dışı (başlangıç: 01.03.2027)', YillikDegerlendirmeVerisi::donemMetni($gelecekFirma, 2026));
        $this->assertNotNull(YillikDegerlendirmeVerisi::donemUyarisi($gelecekFirma, 2026));
        $this->assertSame([], YillikDegerlendirmeVerisi::hesapla($gelecekFirma, 2026));
        $this->assertNotNull(YillikDegerlendirmeVerisi::kunye($gelecekFirma, 2026)['donem_uyari']);

        // Firma Devri sonrası yeni uzmanın aktif İSG-KATİP sözleşmesi ve devir tarihi dikkate alınır
        $eskiUzman = User::factory()->create(['rol' => 'calisan', 'unvan' => 'b_sinifi', 'aktif' => true]);
        $yeniUzman = User::factory()->create(['rol' => 'calisan', 'unvan' => 'a_sinifi', 'aktif' => true]);
        $devirFirma = Firma::factory()->for($eskiUzman)->create([
            'unvan' => 'Devredilen Sanayi Ltd.',
            'sozlesme_baslangic' => '2024-02-01',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00'));
        try {
            FirmaDevirServisi::devret($devirFirma, $yeniUzman, $sahip);
            $devirFirma->refresh();

            // Devir tarihi 15.06.2026 -> 2026 dönemi 15.06.2026–31.12.2026 olmalı
            $this->assertSame('15.06.2026–31.12.2026', YillikDegerlendirmeVerisi::donemMetni($devirFirma, 2026));

            // Yeni uzmanın daha güncel aktif İSG-KATİP sözleşmesi varsa (2026-07-10) onu esas almalı
            IsgKatipSozlesmesi::create([
                'user_id' => $yeniUzman->id,
                'firma_id' => $devirFirma->id,
                'katip_sozlesme_id' => 'KTP-2026-777',
                'statu' => 'Sözleşme Devam Ediyor',
                'baslangic_tarihi' => '2026-07-10',
            ]);

            $this->assertSame('10.07.2026–31.12.2026', YillikDegerlendirmeVerisi::donemMetni($devirFirma, 2026));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_pdf_logo_ayraci_ve_pg_sutun_genislikleri(): void
    {
        [$user, $firma] = $this->hazirlaFirma();
        $this->actingAs($user);
        $plan = YillikPlan::firmaYilIcin($firma, 2026);

        $ycpHtml = view('pdf.yillik-calisma-plani', YillikCalismaBelgeUretici::veri($plan, false))->render();
        $yepHtml = view('pdf.yillik-egitim-plani', YillikEgitimBelgeUretici::veri($plan, false))->render();
        $ydrHtml = view('pdf.yillik-plan', YillikPlanUretici::veri($plan, false))->render();

        // MEHSE "M" logosu ile belge numarası arasında · ayracı var (bitişik MYDR/MYCP/MYEP yok)
        foreach ([$ycpHtml, $yepHtml, $ydrHtml] as $html) {
            $this->assertStringContainsString('&nbsp;·&nbsp;', $html);
            $this->assertStringNotContainsString('>M</span>Y', $html);
        }

        // YÇP ve YEP'te 24 P/G sütunu için sabit %1.275 genişlik + nowrap + overflow:hidden ve 0.5px küçültülmüş font
        foreach ([$ycpHtml, $yepHtml] as $html) {
            $this->assertStringContainsString('width: 1.275%', $html);
            $this->assertStringContainsString('width:1.275%;white-space:nowrap;overflow:hidden;', $html);
            $this->assertStringContainsString('white-space: nowrap', $html);
            $this->assertStringContainsString('overflow: hidden', $html);
        }
        $this->assertStringContainsString('font-size: 5.8px', $ycpHtml);
        $this->assertStringContainsString('font-size: 5.9px', $yepHtml);
    }

    public function test_otomatik_plan_uret_onay_metni_gercek_davranisla_uyumludur(): void
    {
        [$user, $firma] = $this->hazirlaFirma();
        $this->actingAs($user);

        $component = Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->assertActionVisible('otomatikPlanUret');

        $action = $component->instance()->getAction('otomatikPlanUret');
        $this->assertNotNull($action);
        $this->assertSame('Boş Plan Satırları Otomatik Doldurulsun mu?', (string) $action->getModalHeading());
        $this->assertStringContainsString(
            'Yalnız boş satırları doldurur; satır başına en fazla 4 P ekler.',
            (string) $action->getModalDescription()
        );
        $this->assertStringNotContainsString('12 aya dengeli', (string) $action->getModalDescription());
    }

    public function test_ise_ozgu_merge_mevcut_satirlari_ve_gecmis_g_aylarini_korur(): void
    {
        [$user, $firma] = $this->hazirlaFirma(ek: ['tehlike_sinifi' => 'tehlikeli', 'nace_kodu' => '25.62.01']);
        $this->actingAs($user);

        $plan = YillikPlan::firmaYilIcin($firma, 2026);
        $egitimler = collect($plan->egitimler)->reject(fn ($e) => ($e['kategori'] ?? null) === 'ise_ozgu')->values()->all();
        $mevcutAylar = array_fill(0, 12, 'planlandi');
        $mevcutAylar[0] = 'tamamlandi'; // Ocak G
        $egitimler[] = [
            'konu' => 'CNC Torna Güvenliği',
            'kategori' => 'ise_ozgu',
            'hedef' => 'Dönen parça koruması',
            'egitici' => 'İŞ GÜVENLİĞİ UZMANI',
            'hafta' => 2,
            'aylar' => $mevcutAylar,
        ];
        $plan->update(['egitimler' => $egitimler]);

        // $isKolu === null iken yalnızca yeni bir konu içeren Eğitim Katılım kaydedildiğinde
        // mevcut 'CNC Torna Güvenliği' ve Ocak G işareti ASLA silinmemeli!
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'egitim_turu' => 'ilk',
            'egitim_sekli' => 'yuz_yuze',
            'belge_tarihi' => '2026-04-15',
            'is_kolu' => null,
            'katilimcilar' => [],
            'konu_secimleri' => [
                'tip' => 'genel',
                'isyerine_ozgu' => [
                    'maddeler' => [
                        ['madde' => 'Pres Makinesi Çift El Kumanda', 'dakika' => 180, 'dahil' => true],
                    ],
                ],
            ],
        ]);

        $sonuc = IseOzguSenkron::formdanPlanaDetayli($kayit);
        $this->assertTrue($sonuc['degisti']);
        $this->assertSame(1, $sonuc['eklenen']);

        EgitimKonulari::planiIsleDetayli($kayit);

        $ozgu = collect($plan->fresh()->egitimler)->where('kategori', 'ise_ozgu')->values();
        $this->assertCount(2, $ozgu);

        $cnc = $ozgu->firstWhere('konu', 'CNC Torna Güvenliği');
        $pres = $ozgu->firstWhere('konu', 'Pres Makinesi Çift El Kumanda');
        $this->assertNotNull($cnc);
        $this->assertNotNull($pres);
        $this->assertSame('tamamlandi', $cnc['aylar'][0], 'Mevcut satırın geçmiş G ayı korunmalı.');
        $this->assertSame('tamamlandi', $pres['aylar'][3], 'Yeni eklenen konunun Nisan ayı G olmalı.');
        $this->assertNotEmpty($cnc['konu_anahtari']);
        $this->assertNotEmpty($pres['konu_anahtari']);
    }

    public function test_ozel_egitimler_besinci_bolume_otomatik_eklenir_ve_g_isaretlenir(): void
    {
        [$user, $firma] = $this->hazirlaFirma();
        $this->actingAs($user);

        $plan = YillikPlan::firmaYilIcin($firma, 2026);

        // 1) Şablonda zaten var olan özel başlık: sondurme_ekibi -> mevcut satıra O:sondurme_ekibi + Mart G
        $sondurme = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'sondurme_ekibi',
            'egitim_turu' => 'ilk',
            'egitim_sekli' => 'yuz_yuze',
            'belge_tarihi' => '2026-03-14',
            'katilimcilar' => [],
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('sondurme_ekibi', null, 'cok_tehlikeli'),
        ]);
        $r1 = EgitimKonulari::planiIsleDetayli($sondurme);
        $this->assertSame(0, $r1['eklenen_konu']);
        $this->assertSame(1, $r1['isaretlenen_hucre']);

        // 2) Şablonda olmayan özel başlık: kapali_alan -> 5. bölüme yeni yüz yüze satır + Mayıs G
        $kapali = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'kapali_alan',
            'egitim_turu' => 'ilk',
            'egitim_sekli' => 'yuz_yuze',
            'belge_tarihi' => '2026-05-20',
            'katilimcilar' => [],
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('kapali_alan', null, 'cok_tehlikeli'),
        ]);
        $r2 = EgitimKonulari::planiIsleDetayli($kapali);
        $this->assertSame(1, $r2['eklenen_konu']);
        $this->assertSame(1, $r2['isaretlenen_hucre']);

        $diger = collect($plan->fresh()->egitimler)->where('kategori', 'diger')->values();
        $sondurmeSatir = $diger->firstWhere('kod', 'O:sondurme_ekibi');
        $kapaliSatir = $diger->firstWhere('kod', 'O:kapali_alan');

        $this->assertNotNull($sondurmeSatir);
        $this->assertSame('tamamlandi', $sondurmeSatir['aylar'][2]);

        $this->assertNotNull($kapaliSatir);
        $this->assertSame('yuz_yuze', $kapaliSatir['yontem']);
        $this->assertSame('tamamlandi', $kapaliSatir['aylar'][4]);

        // 3) Geçmiş özel kayıt kayitlariPlanaIsle ile de 5. bölüme işlenir
        EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'loto_kilitleme',
            'egitim_turu' => 'ilk',
            'egitim_sekli' => 'yuz_yuze',
            'belge_tarihi' => '2026-07-08',
            'katilimcilar' => [],
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('loto_kilitleme', null, 'cok_tehlikeli'),
        ]);
        $islenen = EgitimKonulari::kayitlariPlanaIsle($plan->fresh());
        $this->assertGreaterThanOrEqual(1, $islenen);

        $lotoSatir = collect($plan->fresh()->egitimler)->where('kategori', 'diger')->firstWhere('kod', 'O:loto_kilitleme');
        $this->assertNotNull($lotoSatir);
        $this->assertSame('tamamlandi', $lotoSatir['aylar'][6]);
    }

    public function test_rg_02_04_2026_uzaktan_egitimde_dorduncu_bolum_ve_bos_tarihli_matbu_form_g_yapmaz(): void
    {
        [$user, $firma] = $this->hazirlaFirma(ek: ['tehlike_sinifi' => 'tehlikeli', 'nace_kodu' => '25.62.01']);
        $this->actingAs($user);

        $plan = YillikPlan::firmaYilIcin($firma, 2026);
        $ozguKonu = collect($plan->egitimler)->firstWhere('kategori', 'ise_ozgu')['konu'] ?? 'Metal İşleme Riskleri';

        // 1) Uzaktan oturumda 4. bölüm dahil gelse bile Tehlikeli sınıfta 4. bölüm ASLA G yapılmamalı
        $icerik = EgitimIcerikOlusturucu::olustur('genel', null, 'tehlikeli');
        $icerik['isyerine_ozgu'] = [
            'sektor' => 'Metal',
            'maddeler' => [['madde' => $ozguKonu, 'dakika' => 180, 'dahil' => true]],
        ];

        $uzaktan = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'egitim_turu' => 'ilk',
            'egitim_sekli' => 'uzaktan',
            'belge_tarihi' => '2026-06-10',
            'katilimcilar' => [],
            'konu_secimleri' => $icerik,
        ]);

        $this->assertFalse(IseOzguSenkron::formdanPlana($uzaktan));
        EgitimKonulari::planiIsleDetayli($uzaktan);

        $guncel = collect($plan->fresh()->egitimler);
        $this->assertSame('tamamlandi', $guncel->firstWhere('kod', 'G1')['aylar'][5], '1. bölüm online G olmalı.');
        foreach ($guncel->where('kategori', 'ise_ozgu') as $s) {
            $this->assertNotSame('tamamlandi', $s['aylar'][5], 'RG 02.04.2026 Md.12/3: uzaktan oturumda 4. bölüm G olamaz.');
        }

        // 2) Tarih boş bırakılan matbu form asla G tetiklememeli
        $matbu = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'kapali_alan',
            'egitim_turu' => 'ilk',
            'egitim_sekli' => 'yuz_yuze',
            'belge_tarihi' => null,
            'katilimcilar' => [],
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('kapali_alan', null, 'tehlikeli'),
        ]);
        $matbuSonuc = EgitimKonulari::planiIsleDetayli($matbu);
        $this->assertSame(['eklenen_konu' => 0, 'isaretlenen_hucre' => 0], $matbuSonuc);
    }

    public function test_egitim_katilim_kaydinda_yep_bildirimi_gosterilir(): void
    {
        [$user, $firma] = $this->hazirlaFirma(ek: ['tehlike_sinifi' => 'cok_tehlikeli']);
        Calisan::factory()->for($firma)->create(['ad_soyad' => 'Mehmet Demir']);
        $this->actingAs($user);

        YillikPlan::firmaYilIcin($firma, (int) now()->year);

        Livewire::test(EgitimKatilimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'kapali_alan')
            ->set('belgeTarihi', now()->toDateString())
            ->callAction('sadeceKaydet')
            ->assertNotified("Yıllık Eğitim Planı'na 1 konu eklendi, 1 hücre G işaretlendi");
    }

    public function test_toolbox_firma_izolasyonu_baska_firmayi_g_yapmaz(): void
    {
        [$user, $firmaA] = $this->hazirlaFirma(ek: ['unvan' => 'Firma A']);
        [, $firmaB] = $this->hazirlaFirma($user, ['unvan' => 'Firma B']);
        $this->actingAs($user);

        $planA = YillikPlan::firmaYilIcin($firmaA, 2026);
        $planB = YillikPlan::firmaYilIcin($firmaB, 2026);

        // Firma A'ya bağlı toolbox (Mart) + firma_id = null genel kütüphane toolbox'ı (Nisan)
        $tbA = ToolboxKonusmasi::create([
            'user_id' => $user->id,
            'firma_id' => $firmaA->id,
            'baslik' => 'Firma A Saha Brifingi',
            'dosya_adi' => 'a.pdf',
            'dosya_yolu' => 'toolbox/a.pdf',
            'boyut' => 512,
        ]);
        $tbA->timestamps = false;
        $tbA->created_at = Carbon::parse('2026-03-10 10:00:00');
        $tbA->save();

        $tbGenel = ToolboxKonusmasi::create([
            'user_id' => $user->id,
            'firma_id' => null,
            'baslik' => 'Genel Kütüphane Brifingi',
            'dosya_adi' => 'genel.pdf',
            'dosya_yolu' => 'toolbox/genel.pdf',
            'boyut' => 512,
        ]);
        $tbGenel->timestamps = false;
        $tbGenel->created_at = Carbon::parse('2026-04-10 10:00:00');
        $tbGenel->save();

        YillikPlanGerceklesme::isle($planA);
        YillikPlanGerceklesme::isle($planB);

        $tbSatirA = collect($planA->fresh()->faaliyetler)->first(fn ($f) => str_contains($f['faaliyet'], 'toolbox'));
        $tbSatirB = collect($planB->fresh()->faaliyetler)->first(fn ($f) => str_contains($f['faaliyet'], 'toolbox'));

        $this->assertSame('tamamlandi', $tbSatirA['aylar'][2], 'Firma A toolbox Mart G olmalı.');
        $this->assertNotSame('tamamlandi', $tbSatirA['aylar'][3], 'Genel (firma_id=null) toolbox Firma A Nisan G yapmamalı.');
        $this->assertNotSame('tamamlandi', $tbSatirB['aylar'][2], 'Firma A toolbox Firma B Mart G yapmamalı.');
        $this->assertNotSame('tamamlandi', $tbSatirB['aylar'][3], 'Genel toolbox Firma B Nisan G yapmamalı.');
    }

    public function test_buton_etiketi_ve_dinamik_tekrar_saat_metinleri_tutarlidir(): void
    {
        [$user, $firma] = $this->hazirlaFirma(ek: ['tehlike_sinifi' => 'cok_tehlikeli']);
        $this->actingAs($user);

        // 1) Yıllık Çalışma Planı buton etiketi 'Tüm Modüllerden G İşle' olmalı
        $calismaSayfa = Livewire::test(YillikCalismaPlani::class)
            ->set('firmaId', $firma->id)
            ->assertActionVisible('gerceklesmeleriIsle');
        $this->assertSame('Tüm Modüllerden G İşle', (string) $calismaSayfa->instance()->getAction('gerceklesmeleriIsle')->getLabel());

        // 2) Statik config + dinamik YillikPlanSablonu::egitimBilgileri + Excel çıktısı 1+1+2+4=8s tekrar dağılımıyla uyumlu
        $statik = YillikPlanSablonu::egitimBilgileri();
        $this->assertStringContainsString('/ 1 SAAT', $statik['bolum_sureleri']['genel']);
        $this->assertStringContainsString('/ 1 SAAT', $statik['bolum_sureleri']['saglik']);
        $this->assertStringContainsString('/ 2 SAAT', $statik['bolum_sureleri']['teknik']);
        $this->assertStringContainsString('/ 4 SAAT', $statik['bolum_sureleri']['ise_ozgu']);
        $this->assertStringContainsString('tekrar (yenileme) eğitiminde 1 ders saati', $statik['bolum_aciklamalari']['saglik']);
        $this->assertStringContainsString('tekrar (yenileme) eğitiminde 2 ders saati', $statik['bolum_aciklamalari']['teknik']);

        $plan = YillikPlan::firmaYilIcin($firma, 2026);
        $dinamik = YillikPlanSablonu::egitimBilgileri($firma, $plan->egitimler ?? []);
        $this->assertStringContainsString('Tekrar: 1s Online', $dinamik['bolum_sureleri']['genel']);
        $this->assertStringContainsString('Tekrar: 1s Online', $dinamik['bolum_sureleri']['saglik']);
        $this->assertStringContainsString('Tekrar: 2s Online', $dinamik['bolum_sureleri']['teknik']);
        $this->assertStringContainsString('Tekrar: 4s Yüz Yüze', $dinamik['bolum_sureleri']['ise_ozgu']);

        $sheet = YillikPlanExcelUretici::egitimDoldur($plan)->getSheet(0);
        $hepsi = collect($sheet->toArray())->flatten()->implode(' ');
        $this->assertStringContainsString('Tekrar: 2s Online', $hepsi);
        $this->assertStringContainsString('Tekrar: 4s Yüz Yüze', $hepsi);
    }
}
