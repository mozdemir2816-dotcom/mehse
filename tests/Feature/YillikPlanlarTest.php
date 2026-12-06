<?php

namespace Tests\Feature;

use App\Filament\Pages\YillikPlan\YillikCalismaPlani as PlanSayfasi;
use App\Filament\Pages\YillikPlan\YillikDegerlendirmeRaporu;
use App\Filament\Pages\YillikPlan\YillikEgitimPlani;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsgProfesyoneli;
use App\Models\RiskDegerlendirmesi;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\YillikPlanExcelIceAktarici;
use App\Support\YillikPlanSablonu;
use App\Support\YillikPlanUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class YillikPlanlarTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    /** Ocak'ta (ay 0) otomatik işaretlenmeyen bir faaliyetin indeksi. */
    private function bosBaslayanFaaliyetIndeksi(): int
    {
        foreach (config('yillik_plan_sablonu.faaliyetler') as $i => $f) {
            if (! in_array(0, $f['varsayilan_aylar'] ?? [], true)) {
                return $i;
            }
        }

        return 0;
    }

    public function test_firma_ve_yil_secilince_varsayilan_faaliyetler_yuklenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(PlanSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('yil', 2027);

        $plan = YillikPlan::where('firma_id', $firma->id)->where('yil', 2027)->firstOrFail();
        $this->assertCount(count(config('yillik_plan_sablonu.faaliyetler')), $plan->faaliyetler);
        // "Yıllık çalışma planının hazırlanması" varsayilan_aylar => [11] → Aralık otomatik Planlandı.
        $this->assertSame('PLANLAMA VE DOKÜMANTASYON', $plan->faaliyetler[0]['ana_konu']);
        $this->assertSame('planlandi', $plan->faaliyetler[0]['aylar'][11]);
        $this->assertSame('bos', $plan->faaliyetler[0]['aylar'][0]);
    }

    public function test_kullanici_veri_girmeden_plan_otomatik_dolar(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['sozlesme_baslangic' => null]);

        Livewire::test(PlanSayfasi::class)->set('firmaId', $firma->id)->set('yil', 2027);

        $plan = YillikPlan::where('firma_id', $firma->id)->where('yil', 2027)->firstOrFail();

        // "DÖF açılması ve kapanış takibi" (Sürekli) → 12 ayın tamamı Planlandı.
        $surekliSatir = collect($plan->faaliyetler)->firstWhere('frekans', 'Sürekli');
        $this->assertSame(array_fill(0, 12, 'planlandi'), $surekliSatir['aylar']);
        // Eğitimler de referans plana göre Aralık'ta dolu gelir.
        $this->assertSame('planlandi', $plan->egitimler[0]['aylar'][11]);
    }

    public function test_ay_durumu_tiklaninca_sirayla_degisir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $idx = $this->bosBaslayanFaaliyetIndeksi();

        Livewire::test(PlanSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('ayDurumDegistir', 'faaliyetler', $idx, 0);

        $plan = YillikPlan::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('planlandi', $plan->faaliyetler[$idx]['aylar'][0]);

        Livewire::test(PlanSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('ayDurumDegistir', 'faaliyetler', $idx, 0);

        $this->assertSame('tamamlandi', $plan->fresh()->faaliyetler[$idx]['aylar'][0]);
    }

    public function test_atanmis_uzman_oncesi_aylar_secilemez_ve_otomatik_dolmaz(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['sozlesme_baslangic' => '2027-05-10']);

        $component = Livewire::test(PlanSayfasi::class)->set('firmaId', $firma->id)->set('yil', 2027);
        $component->assertSet('kilitAyIndeksi', 4);

        $plan = YillikPlan::where('firma_id', $firma->id)->where('yil', 2027)->firstOrFail();
        // "DÖF açılması ve kapanış takibi" (Sürekli): Ocak–Nisan boş, Mayıs'tan itibaren dolu.
        $surekliSatir = collect($plan->faaliyetler)->firstWhere('frekans', 'Sürekli');
        $this->assertSame(['bos', 'bos', 'bos', 'bos'], array_slice($surekliSatir['aylar'], 0, 4));
        $this->assertSame('planlandi', $surekliSatir['aylar'][4]);

        // Nisan'a (indeks 3) tıklama reddedilir.
        $surekliIndeks = collect($plan->faaliyetler)->search(fn ($f) => ($f['frekans'] ?? null) === 'Sürekli');
        $component->call('ayDurumDegistir', 'faaliyetler', $surekliIndeks, 3)
            ->assertNotified('Bu ay seçilemez');
        $this->assertSame('bos', $plan->fresh()->faaliyetler[$surekliIndeks]['aylar'][3]);
    }

    public function test_farkli_yillar_ayri_plan_olusturur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(PlanSayfasi::class)->set('firmaId', $firma->id)->set('yil', 2026);
        Livewire::test(PlanSayfasi::class)->set('firmaId', $firma->id)->set('yil', 2027);

        $this->assertSame(2, YillikPlan::where('firma_id', $firma->id)->count());
    }

    public function test_faaliyet_eklenir_ve_silinir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(PlanSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('yeniFaaliyet', 'Özel Denetim')
            ->set('yeniSorumlu', 'İSG Uzmanı')
            ->call('faaliyetEkle');

        $plan = YillikPlan::where('firma_id', $firma->id)->firstOrFail();
        $varsayilanSayisi = count(config('yillik_plan_sablonu.faaliyetler'));
        $this->assertCount($varsayilanSayisi + 1, $plan->faaliyetler);
        $this->assertSame('Özel Denetim', $plan->faaliyetler[$varsayilanSayisi]['faaliyet']);

        Livewire::test(PlanSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('faaliyetSil', $varsayilanSayisi);

        $this->assertCount($varsayilanSayisi, $plan->fresh()->faaliyetler);
    }

    public function test_plani_kaydet_butonu_calisir_ve_bildirim_gonderir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(PlanSayfasi::class)
            ->set('firmaId', $firma->id)
            ->callAction('planiKaydet')
            ->assertNotified();

        $this->assertDatabaseHas('yillik_planlar', ['firma_id' => $firma->id]);
    }

    public function test_varsayilana_sifirlanir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $idx = $this->bosBaslayanFaaliyetIndeksi();
        $component = Livewire::test(PlanSayfasi::class)->set('firmaId', $firma->id);
        $component->call('ayDurumDegistir', 'faaliyetler', $idx, 0)->call('varsayilanaSifirla');

        $plan = YillikPlan::where('firma_id', $firma->id)->firstOrFail();
        // Sıfırlama otomatik doldurmayı da yeniden uygular: [0] Aralık'ta Planlandı olur.
        $this->assertSame('planlandi', $plan->faaliyetler[0]['aylar'][11]);
        $this->assertSame('bos', $plan->faaliyetler[$idx]['aylar'][0]);
    }

    public function test_pdf_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $plan = YillikPlan::firmaYilIcin($firma, 2026);

        $yanit = YillikPlanUretici::pdf($plan);

        $this->assertInstanceOf(StreamedResponse::class, $yanit);
        ob_start();
        $yanit->sendContent();
        $icerik = ob_get_clean();
        $this->assertStringStartsWith('%PDF', $icerik);
    }

    public function test_her_sayfada_imza_blogu_ve_sistemdeki_kaseler_yer_alir(): void
    {
        $hekim = IsgProfesyoneli::factory()->for($this->uzman)->create([
            'tip' => 'isyeri_hekimi', 'ad_soyad' => 'Dr. Hekim Test', 'kase_gorseli' => 'kase/hekim.png',
        ]);
        $igu = IsgProfesyoneli::factory()->for($this->uzman)->create([
            'ad_soyad' => 'İGU Test', 'kase_gorseli' => 'kase/igu.png',
        ]);
        $firma = Firma::factory()->for($this->uzman)->create([
            'igu_id' => $igu->id, 'isyeri_hekimi_id' => $hekim->id, 'isveren_vekili' => 'Patron Bey',
        ]);
        $plan = YillikPlan::firmaYilIcin($firma, 2026);

        $html = view('pdf.yillik-plan', [
            'plan' => $plan->load(['firma.igu', 'firma.isyeriHekimi']),
            'firma' => $plan->firma,
            'aylar' => ['Oca'],
        ])->render();

        // 36 satırlık Değerlendirme Raporu PDF'i tam 2 dengeli sayfa — her sayfada imza bloğu ve firma künyesi yer alır
        $this->assertSame(2, substr_count($html, '<table class="imza">'));
        $this->assertSame(2, substr_count($html, '<table class="kunye">'));
        $this->assertSame(2, substr_count($html, '<div class="rol">İş Güvenliği Uzmanı</div>'));
        $this->assertSame(2, substr_count($html, '<div class="rol">İşyeri Hekimi</div>'));
        $this->assertSame(2, substr_count($html, '<div class="rol">İşveren / İşveren Vekili</div>'));
        // Görevli ad soyadı basılmaz (kaşe yeterli — kullanıcı kararı 03.10.2026)
        $this->assertSame(0, substr_count($html, 'İGU Test'));
        $this->assertSame(0, substr_count($html, 'Dr. Hekim Test'));
        $this->assertSame(0, substr_count($html, 'Patron Bey'));
        // kaşe dosyası diskte yoksa img basılmaz (is_file guard)
        $this->assertStringNotContainsString('kase/igu.png', $html);
    }

    public function test_imzasiz_secilince_kase_gorseli_basilmaz(): void
    {
        $hekimKaseYolu = 'kase-test/hekim-'.uniqid().'.png';
        $iguKaseYolu = 'kase-test/igu-'.uniqid().'.png';
        @mkdir(storage_path('app/public/kase-test'), 0777, true);
        file_put_contents(storage_path('app/public/'.$hekimKaseYolu), 'x');
        file_put_contents(storage_path('app/public/'.$iguKaseYolu), 'x');

        $hekim = IsgProfesyoneli::factory()->for($this->uzman)->create([
            'tip' => 'isyeri_hekimi', 'ad_soyad' => 'Dr. Hekim Test', 'kase_gorseli' => $hekimKaseYolu,
        ]);
        $igu = IsgProfesyoneli::factory()->for($this->uzman)->create([
            'ad_soyad' => 'İGU Test', 'kase_gorseli' => $iguKaseYolu,
        ]);
        $firma = Firma::factory()->for($this->uzman)->create([
            'igu_id' => $igu->id, 'isyeri_hekimi_id' => $hekim->id, 'isveren_vekili' => 'Patron Bey',
        ]);
        $plan = YillikPlan::firmaYilIcin($firma, 2026);
        $veri = [
            'plan' => $plan->load(['firma.igu', 'firma.isyeriHekimi']),
            'firma' => $plan->firma,
            'aylar' => ['Oca'],
        ];

        try {
            $imzali = view('pdf.yillik-plan', [...$veri, 'imzali' => true])->render();
            $this->assertStringContainsString($hekimKaseYolu, $imzali);
            $this->assertStringContainsString($iguKaseYolu, $imzali);

            $imzasiz = view('pdf.yillik-plan', [...$veri, 'imzali' => false])->render();
            $this->assertStringNotContainsString($hekimKaseYolu, $imzasiz);
            $this->assertStringNotContainsString($iguKaseYolu, $imzasiz);
            $this->assertStringNotContainsString('İGU Test', $imzasiz);

            $yanit = YillikPlanUretici::pdf($plan, false);
            ob_start();
            $yanit->sendContent();
            $this->assertStringStartsWith('%PDF', ob_get_clean());
        } finally {
            @unlink(storage_path('app/public/'.$hekimKaseYolu));
            @unlink(storage_path('app/public/'.$iguKaseYolu));
        }
    }

    public function test_baska_uzmanin_firmasi_secilemez(): void
    {
        $baskaUzman = User::factory()->create();
        $baskaFirma = Firma::factory()->for($baskaUzman)->create();

        $firmalar = Livewire::test(PlanSayfasi::class)->instance()->firmalar();

        $this->assertArrayNotHasKey($baskaFirma->id, $firmalar);
    }

    public function test_firma_secilince_varsayilan_egitimler_ve_degerlendirmeler_yuklenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['nace_kodu' => null, 'is_kalemleri' => null]);

        Livewire::test(PlanSayfasi::class)->set('firmaId', $firma->id);

        $plan = YillikPlan::where('firma_id', $firma->id)->firstOrFail();
        $this->assertCount(count(YillikPlanSablonu::icerik($firma, (int) now()->year)['egitimler']), $plan->egitimler);
        // NACE / iş kalemi yoksa 4. bölüm (işe/işyerine özgü) boş gelir; eşleşme kuralları IseOzguEgitimKonulariTest'te.
        $this->assertFalse(collect($plan->egitimler)->contains('kategori', 'ise_ozgu'));
        $this->assertSame('planlandi', $plan->egitimler[0]['aylar'][11]);
        // Kullanıcının şablonu: 36 çalışma + 6 genel sonuç satırı; kayıt yoksa tarih boş
        $this->assertCount(42, $plan->degerlendirmeler);
        $this->assertSame('risk', $plan->degerlendirmeler[0]['anahtar']);
        $this->assertNull($plan->degerlendirmeler[0]['tarih']);
    }

    public function test_egitim_ay_durumu_degisir_ve_egitim_eklenip_silinir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(PlanSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('ayDurumDegistir', 'egitimler', 0, 0);

        // Şablonda her ay Planlandı gelen satır → bir tıkla Tamamlandı.
        $plan = YillikPlan::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('tamamlandi', $plan->egitimler[0]['aylar'][0]);

        Livewire::test(PlanSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('yeniEgitimKonu', 'Forklift Operatörlüğü')
            ->set('yeniEgitimEgitici', 'İSG Uzmanı')
            ->call('egitimEkle');

        $varsayilanSayisi = count($plan->egitimler);
        $this->assertCount($varsayilanSayisi + 1, $plan->fresh()->egitimler);

        Livewire::test(PlanSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('egitimSil', $varsayilanSayisi);

        $this->assertCount($varsayilanSayisi, $plan->fresh()->egitimler);
    }

    public function test_degerlendirme_satiri_guncellenir_eklenir_ve_silinir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(PlanSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('degerlendirmeGuncelle', 0, 'tarih', '05.03.2026')
            ->call('degerlendirmeGuncelle', 0, 'sonuc', 'Elle yazıldı');

        $plan = YillikPlan::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('05.03.2026', $plan->degerlendirmeler[0]['tarih']);
        $this->assertSame('Elle yazıldı', $plan->degerlendirmeler[0]['sonuc']);
        $this->assertTrue($plan->degerlendirmeler[0]['elle']);

        Livewire::test(PlanSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('yeniDegerlendirmeCalisma', 'Gürültü haritası güncellemesi')
            ->call('degerlendirmeEkle');

        // Ek satır genel sonuç bölümünden önce (36. çalışmanın ardından) girer
        $this->assertCount(43, $plan->fresh()->degerlendirmeler);
        $this->assertSame('Gürültü haritası güncellemesi', $plan->fresh()->degerlendirmeler[36]['calisma']);

        Livewire::test(PlanSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('degerlendirmeSil', 36);

        $this->assertCount(42, $plan->fresh()->degerlendirmeler);
    }

    public function test_egitim_sekmesi_varsayilana_sifirlanir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $component = Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->call('ayDurumDegistir', 'egitimler', 0, 0)
            ->call('varsayilanaSifirla');

        // Tıklamayla Tamamlandı olan ay, sıfırlamayla şablondaki Planlandı'ya döner.
        $plan = YillikPlan::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('planlandi', $plan->egitimler[0]['aylar'][0]);
    }

    /** Referans "YILLIK ÇALIŞMA PLANI.xlsx" düzeninde küçük bir dosya üretir. */
    private function calismaPlaniXlsx(): string
    {
        $kitap = new Spreadsheet;
        $s = $kitap->getActiveSheet();
        $s->fromArray(['FİRMA ADI: TEST', '', '', '', '', '', '2027 YILLIK ÇALIŞMA PLANI'], null, 'A1');
        //         A                B               C          D=OCA E=ŞUB F=MAR G=NIS H=MAY I=HAZ J=TEM K=AĞU L=EYL M=EKİ N=KAS O=ARA   P
        $s->fromArray(['YASAL GEREKLİLİK', 'ÖLÇÜM / RAPOR', 'SORUMLU', 'OCAK', 'ŞUBAT', 'MART', 'NİSAN', 'MAYIS', 'HAZİRAN', 'TEMMUZ', 'AĞUSTOS', 'EYLÜL', 'EKİM', 'KASIM', 'ARALIK', 'SON ÖLÇÜM'], null, 'A3');
        // Mevcut varsayılan satırla eşleşen bir isim (EKİM işaretli) + tamamen yeni bir satır (ŞUBAT + HAZİRAN).
        $s->fromArray(['Binaların Yangından Korunması Hakkında Yönetmelik', 'Yangın söndürücüler, hortumlar, hidrant/sprinkler ve yangın ekipmanlarının kontrol takibi', 'İşveren', '', '', '', '', '', '', '', '', '', 'X', '', '', 'Yılda 1'], null, 'A4');
        $s->fromArray(['Özel Yönetmelik', 'Vinç kabin içi kamera kontrolü', 'Teknik Ekip', '', 'X', '', '', '', 'X', '', '', '', '', '', '', '6 Ayda 1'], null, 'A5');

        $yol = tempnam(sys_get_temp_dir(), 'ycp').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        return $yol;
    }

    public function test_calisma_plani_serbest_excel_ile_yuklenir_isimle_eslenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['sozlesme_baslangic' => null]);
        $plan = YillikPlan::firmaYilIcin($firma, 2027);
        $oncekiSayi = count($plan->faaliyetler);

        $sonuc = YillikPlanExcelIceAktarici::iceAktar($this->calismaPlaniXlsx(), $plan, 'faaliyetler');

        $this->assertSame([], $sonuc['hatalar']);
        $this->assertSame(1, $sonuc['eklenen']);       // Vinç kabin içi kamera kontrolü
        $this->assertSame(1, $sonuc['guncellenen']);   // Yangın söndürme tüpleri (isim eşleşti)

        $plan->refresh();
        $this->assertCount($oncekiSayi + 1, $plan->faaliyetler);

        $yangin = collect($plan->faaliyetler)->firstWhere('faaliyet', 'Yangın söndürücüler, hortumlar, hidrant/sprinkler ve yangın ekipmanlarının kontrol takibi');
        $this->assertSame('planlandi', $yangin['aylar'][9]);  // EKİM
        $this->assertSame('bos', $yangin['aylar'][0]);

        $vinc = collect($plan->faaliyetler)->firstWhere('faaliyet', 'Vinç kabin içi kamera kontrolü');
        $this->assertSame('planlandi', $vinc['aylar'][1]);    // ŞUBAT
        $this->assertSame('planlandi', $vinc['aylar'][5]);    // HAZİRAN
    }

    public function test_excel_import_atanmis_uzman_oncesi_aylari_isaretlemez(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['sozlesme_baslangic' => '2027-04-01']);
        $plan = YillikPlan::firmaYilIcin($firma, 2027);

        YillikPlanExcelIceAktarici::iceAktar($this->calismaPlaniXlsx(), $plan, 'faaliyetler');
        $plan->refresh();

        // Excel'de ŞUBAT işaretliydi ama sözleşme Nisan'da başlıyor → boş kalmalı.
        $vinc = collect($plan->faaliyetler)->firstWhere('faaliyet', 'Vinç kabin içi kamera kontrolü');
        $this->assertSame('bos', $vinc['aylar'][1]);   // ŞUBAT — kilitli
        $this->assertSame('planlandi', $vinc['aylar'][5]); // HAZİRAN — serbest
    }

    public function test_degerlendirme_sistemden_doldur_gercek_kayitlardan_yazar(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        RiskDegerlendirmesi::create(['firma_id' => $firma->id, 'yontem' => 'matris_5x5', 'rapor_tarihi' => '2027-02-15']);
        RiskDegerlendirmesi::create(['firma_id' => $firma->id, 'yontem' => 'matris_5x5', 'rapor_tarihi' => '2027-08-01']);
        EgitimKatilim::create(['firma_id' => $firma->id, 'belge_tarihi' => '2027-06-10']);

        Livewire::test(YillikDegerlendirmeRaporu::class)
            ->set('firmaId', $firma->id)
            ->set('yil', 2027)
            ->callAction('degerlendirmeSistemdenDoldur')
            ->assertNotified();

        $plan = YillikPlan::where('firma_id', $firma->id)->where('yil', 2027)->firstOrFail();
        $risk = collect($plan->degerlendirmeler)->firstWhere('anahtar', 'risk');
        $this->assertSame('01.08.2027', $risk['tarih']);   // dönemdeki en son rapor
        $this->assertStringContainsString('Rapor tarihi: 01.08.2027', $risk['sonuc']);
        $this->assertTrue($risk['otomatik']);
    }
}
