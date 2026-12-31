<?php

namespace Tests\Feature;

use App\Filament\Pages\AcilDurumEkipleri;
use App\Filament\Pages\AcilDurumPlani as AcilDurumSayfasi;
use App\Models\AcilDurumPlani;
use App\Models\Firma;
use App\Models\User;
use App\Support\AcilDurumBelgeVerisi;
use App\Support\AcilEkipDurumu;
use App\Support\AcilEkipUretici;
use App\Support\KurtarmaSenaryoMalzemeHaritasi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class KurtarmaSenaryoMalzemeSenkronTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['rol' => 'sahip']);
        $this->actingAs($this->uzman);
    }

    public function test_yalniz_yuksekten_dusme_secilince_sadece_o_bes_kalem_gelir_digerleri_gelmez(): void
    {
        $kalemler = collect(KurtarmaSenaryoMalzemeHaritasi::senaryolarIcin(['yuksekten_dusme']));

        $this->assertCount(5, $kalemler);
        $kodlar = $kalemler->pluck('kod')->all();
        $this->assertSame([
            'aski_travmasi_kayisi',
            'desender_inis_cihazi',
            'cift_kollu_statik_halat',
            'ankraj_sapani_karabina',
            'boyun_ateli_omurga_destegi',
        ], $kodlar);

        // Heyelan, Su/Boğulma, Kimyasal malzemeleri kesinlikle yoktur
        $this->assertNotContains('kurek_kazma_seti', $kodlar);
        $this->assertNotContains('can_simidi_yuzer_halat', $kodlar);
        $this->assertNotContains('kimyasal_dokuntu_kiti', $kodlar);

        // Temel 12 kalem + 5 Yüksekten Düşme = 17 kalem
        $this->assertCount(17, AcilEkipDurumu::kurtarmaAraclariKatalogu('tehlikeli', ['yuksekten_dusme']));
    }

    public function test_yalniz_heyelan_secilince_sadece_heyelan_malzemeleri_gelir(): void
    {
        $kalemler = collect(KurtarmaSenaryoMalzemeHaritasi::senaryolarIcin(['heyelan']));
        $kodlar = $kalemler->pluck('kod')->all();

        $this->assertContains('kurek_kazma_seti', $kodlar);
        $this->assertContains('tahkimat_dikme_takimi', $kodlar);
        $this->assertContains('arama_kurtarma_duduk_megafon', $kodlar);
        $this->assertContains('exproof_el_feneri_projektor', $kodlar);
        $this->assertContains('ikaz_seridi_bariyer_koni', $kodlar);
        $this->assertContains('boyun_ateli_omurga_destegi', $kodlar);

        // Yüksekten Düşme askı kayışı, Kimyasal, Su malzemeleri gelmez
        $this->assertNotContains('aski_travmasi_kayisi', $kodlar);
        $this->assertNotContains('desender_inis_cihazi', $kodlar);
        $this->assertNotContains('kimyasal_dokuntu_kiti', $kodlar);
        $this->assertNotContains('can_simidi_yuzer_halat', $kodlar);

        // Firmada yalnızca zorunlu + heyelan seçiliyken AcilDurumEkipleri ve ADEP PDF kontrolü
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'az_tehlikeli',
            'nace_kodu' => '69.20',
            'calisan_sayisi' => 25,
        ]);
        $plan = AcilDurumPlani::firmaIcin($firma);
        $plan->forceFill(['konular' => ['yangin', 'is_kazasi', 'elektrik', 'heyelan']])->save();

        $ekip = Livewire::test(AcilDurumEkipleri::class)->set('firmaId', $firma->id);
        $ekipKodlar = collect($ekip->instance()->kurtarmaAraclari)->pluck('kod')->filter()->all();

        $this->assertContains('kurek_kazma_seti', $ekipKodlar);
        $this->assertContains('tahkimat_dikme_takimi', $ekipKodlar);
        $this->assertNotContains('aski_travmasi_kayisi', $ekipKodlar);
        $this->assertNotContains('can_simidi_yuzer_halat', $ekipKodlar);
        $this->assertNotContains('kimyasal_dokuntu_kiti', $ekipKodlar);
    }

    public function test_yuksekten_dusme_ve_heyelan_birlesince_ortak_malzemeler_tekillestirilir(): void
    {
        $birlesik = collect(KurtarmaSenaryoMalzemeHaritasi::senaryolarIcin(['yuksekten_dusme', 'heyelan']));

        // 5 (Yüksekten Düşme) + 6 (Heyelan) - 1 ortak (boyun_ateli_omurga_destegi) = 10 benzersiz kalem
        $this->assertCount(10, $birlesik);
        $this->assertCount(10, $birlesik->pluck('kod')->unique());

        $ortak = $birlesik->firstWhere('kod', 'boyun_ateli_omurga_destegi');
        $this->assertNotNull($ortak);
        $this->assertSame(['yuksekten_dusme', 'heyelan'], $ortak['kaynak_senaryolar']);
        $this->assertSame(['Yüksekten Düşme', 'Heyelan ve Toprak Kayması'], $ortak['kaynak_etiketler']);

        // Heyelan + Deprem ortak malzemeleri (düdük/megafon ve el feneri/projektör) tekilleştirilir
        $heyelanDeprem = collect(KurtarmaSenaryoMalzemeHaritasi::senaryolarIcin(['heyelan', 'deprem']));
        $this->assertSame(1, $heyelanDeprem->where('kod', 'arama_kurtarma_duduk_megafon')->count());
        $this->assertSame(1, $heyelanDeprem->where('kod', 'exproof_el_feneri_projektor')->count());
        $fener = $heyelanDeprem->firstWhere('kod', 'exproof_el_feneri_projektor');
        $this->assertSame(['Heyelan ve Toprak Kayması', 'Deprem / Çökme'], $fener['kaynak_etiketler']);
    }

    public function test_senaryo_kaldirilinca_sadece_o_senaryo_malzemeleri_duser_ortak_ve_manuel_kalemler_korunur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'az_tehlikeli',
            'nace_kodu' => '69.20',
            'calisan_sayisi' => 30,
        ]);
        $plan = AcilDurumPlani::firmaIcin($firma);
        $plan->forceFill(['konular' => ['yangin', 'is_kazasi', 'elektrik']])->save();

        // Kullanıcı manuel bir satır yazıp hem Yüksekten Düşme hem Heyelan hem Boğulma seçsin
        $test = Livewire::test(AcilDurumSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('uygulama.ekipman_kkd', "- Yangın söndürücüler\n- Depo 2 özel manuel sedye askısı")
            ->call('konuToggle', 'yuksekten_dusme')
            ->call('konuToggle', 'heyelan')
            ->call('konuToggle', 'bogulma')
            ->call('kaydet');

        $metinTumu = (string) $test->get('uygulama.ekipman_kkd');
        $this->assertStringContainsString('Depo 2 özel manuel sedye askısı', $metinTumu);
        $this->assertStringContainsString('Askı Travması Basamak Kayışı (Footloop) [Yüksekten Düşme]', $metinTumu);
        $this->assertStringContainsString('Teleskopik Kurtarma Kancası, Boyun Ateli & Omurga Tahtası Desteği [Yüksekten Düşme, Heyelan ve Toprak Kayması]', $metinTumu);
        $this->assertStringContainsString('Katlanır / Sökülebilir Kürek ve Kazma Seti [Heyelan ve Toprak Kayması]', $metinTumu);
        $this->assertStringContainsString('Can Simidi ve Yüzer Kurtarma Halatı', $metinTumu);

        // Şimdi Heyelan ve Boğulma kaldırılsın; Yüksekten Düşme kalsın
        $test->call('konuToggle', 'heyelan')
            ->call('konuToggle', 'bogulma')
            ->call('kaydet');

        $metinSonra = (string) $test->get('uygulama.ekipman_kkd');

        // Manuel kalem ve Yüksekten Düşme (ortak malzeme dahil!) korunur
        $this->assertStringContainsString('Depo 2 özel manuel sedye askısı', $metinSonra);
        $this->assertStringContainsString('Askı Travması Basamak Kayışı (Footloop) [Yüksekten Düşme]', $metinSonra);
        $this->assertStringContainsString('Teleskopik Kurtarma Kancası, Boyun Ateli & Omurga Tahtası Desteği [Yüksekten Düşme]', $metinSonra);

        // Kaldırılan Heyelan & Boğulma malzemeleri otomatik düşmüştür
        $this->assertStringNotContainsString('Katlanır / Sökülebilir Kürek ve Kazma Seti', $metinSonra);
        $this->assertStringNotContainsString('Tahkimat / İksa Destek Kalası', $metinSonra);
        $this->assertStringNotContainsString('Can Simidi ve Yüzer Kurtarma Halatı', $metinSonra);

        // Acil Durum Ekipleri listesi ve ADEP belge verisi de birebir senkronludur
        $ekip = Livewire::test(AcilDurumEkipleri::class)->set('firmaId', $firma->id);
        $ekipKodlar = collect($ekip->instance()->kurtarmaAraclari)->pluck('kod')->filter()->all();
        $this->assertContains('aski_travmasi_kayisi', $ekipKodlar);
        $this->assertContains('boyun_ateli_omurga_destegi', $ekipKodlar);
        $this->assertNotContains('kurek_kazma_seti', $ekipKodlar);
        $this->assertNotContains('can_simidi_yuzer_halat', $ekipKodlar);
    }

    public function test_tum_sekiz_senaryo_oed_ve_adep_ekipleri_pdf_senkronizasyonu(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '41.20',
            'calisan_sayisi' => 240, // ≥100 çalışan → OED zorunlu (200-499 → 01.01.2028)
        ]);

        $plan = AcilDurumPlani::firmaIcin($firma);
        $plan->forceFill([
            'konular' => ['yangin', 'is_kazasi', 'elektrik', 'yuksekten_dusme', 'kimyasal', 'zehirlenme', 'makine_arizasi'],
            'uygulanmayan_senaryolar' => ['heyelan', 'bogulma'],
            'uygulama' => array_replace($plan->uygulama ?? [], ['ekipman_kkd' => '6 kg KKT söndürücü']),
        ])->save();

        // 1) AcilDurumBelgeVerisi & ADEP PDF Bölüm 5.1 seçili senaryoları basar, uygulanmayanları basmaz
        $veri = AcilDurumBelgeVerisi::hazirla($plan->fresh('firma'));
        $veriKodlar = collect($veri['senaryo_kurtarma_malzemeleri'])->pluck('kod')->all();
        $this->assertContains('aski_travmasi_kayisi', $veriKodlar);
        $this->assertContains('kimyasal_dokuntu_kiti', $veriKodlar);
        $this->assertContains('dort_gaz_dedektoru', $veriKodlar);
        $this->assertContains('loto_kilit_etiket_seti', $veriKodlar);
        $this->assertContains('izole_kurtarma_istakasi', $veriKodlar);
        // Ortak halat (yuksekten_dusme + zehirlenme) tekilleştirilmiş
        $this->assertSame(1, collect($veri['senaryo_kurtarma_malzemeleri'])->where('kod', 'cift_kollu_statik_halat')->count());
        // Uygulanmayanlar kesinlikle yok
        $this->assertNotContains('kurek_kazma_seti', $veriKodlar);
        $this->assertNotContains('can_simidi_yuzer_halat', $veriKodlar);

        $adepHtml = view('pdf.acil-durum-plani', ['plan' => $plan->fresh('firma'), 'firma' => $firma->fresh()])->render();
        $this->assertStringContainsString('Kimyasal Dökülme Kiti', $adepHtml);
        $this->assertStringContainsString('Çoklu (4) Gaz Ölçüm Cihazı', $adepHtml);
        $this->assertStringContainsString('LOTO (Kilitleme-Etiketleme) Acil İzolasyon Kilit Seti', $adepHtml);
        $this->assertStringContainsString('Yürürlük: 01.01.2028', $adepHtml);
        $this->assertStringNotContainsString('Can Simidi ve Yüzer Kurtarma Halatı', $adepHtml);

        // 2) Acil Durum Ekipleri ekranında + Envanter PDF'te OED + tüm seçili senaryo malzemeleri yer alır
        $ekip = Livewire::test(AcilDurumEkipleri::class)->set('firmaId', $firma->id);
        $araclar = collect($ekip->instance()->kurtarmaAraclari);
        $this->assertTrue($araclar->contains(fn ($x) => ($x['kaynak'] ?? null) === 'oed_adhy2026'));
        $this->assertTrue($araclar->contains(fn ($x) => ($x['kod'] ?? null) === 'kimyasal_dokuntu_kiti'));
        $this->assertTrue($araclar->contains(fn ($x) => ($x['kod'] ?? null) === 'dort_gaz_dedektoru'));
        $this->assertFalse($araclar->contains(fn ($x) => ($x['kod'] ?? null) === 'can_simidi_yuzer_halat'));

        // Gerçek PDF stream üretimi hatasız çalışır
        $yanit = AcilEkipUretici::kurtarmaEnvanteriPdf($firma->fresh());
        ob_start();
        $yanit->sendContent();
        $pdf = ob_get_clean();
        $this->assertStringStartsWith('%PDF', $pdf);
    }
}
