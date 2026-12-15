<?php

namespace Tests\Feature;

use App\Filament\Pages\EgitimKatilim as EgitimSayfasi;
use App\Models\Calisan;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Eğitim Katılım Formu:
 *  - İlk Defa / Yenileme seçimi (yeni kayıt + geçmiş kayıt düzenleme)
 *  - 4. Bölüm (İşe ve İşyerine Özgü Riskler) eğitim saatinin İlk Defa ↔ Yenileme
 *    ve Ders Saati değişikliklerinde sabit kalması.
 */
class EgitimKatilimYenilemeVeSabitDorduncuBolumTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_ilk_defa_yenileme_gecisinde_dorduncu_bolum_sureleri_sabit_kalir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '41.00.01',
        ]);

        $sayfa = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->assertSee('İlk Defa')
            ->assertSee('Yenileme')
            ->assertSee('Süre Sabit')
            ->assertSet('egitimTuru', 'ilk')
            ->assertSet('dersSaati', 16);

        // 4. bölümün başlangıç maddelerini ve dakikalarını özel değerlerle sabitle (toplam 180 dk = 4 saat)
        $icerik = $sayfa->get('icerik');
        $icerik['isyerine_ozgu']['maddeler'] = [
            ['madde' => 'Yüksekte Çalışma ve Düşmeye Karşı Koruma', 'dakika' => 60, 'dahil' => true],
            ['madde' => 'İskele ve Kalıp Güvenliği', 'dakika' => 75, 'dahil' => true],
            ['madde' => 'Kazı ve Şev Güvenliği', 'dakika' => 45, 'dahil' => true],
        ];
        $sayfa->set('icerik', $icerik);

        // İlk Defa → Yenileme geçişi: ders saati 8'e düşer, 1–3. bölümler 180 dk'ya uyarlanır, 4. bölüm BİREBİR SABİT kalır!
        $sayfa->set('egitimTuru', 'tekrar')
            ->assertSet('dersSaati', 8);

        $tekrarIcerik = $sayfa->get('icerik');
        $this->assertSame(
            [60, 75, 45],
            collect($tekrarIcerik['isyerine_ozgu']['maddeler'])->pluck('dakika')->all(),
        );
        $this->assertSame(180, collect($tekrarIcerik['isyerine_ozgu']['maddeler'])->sum('dakika'));

        // 1–3. blokların toplamı kalan 180 dk (4 saat) olmalı; toplam 360 dk = 8 saat
        $ucBlokToplam = collect($tekrarIcerik['genel_konular'])->sum('dakika')
            + collect($tekrarIcerik['saglik_konulari'])->sum('dakika')
            + collect($tekrarIcerik['teknik_konular'])->sum('dakika');
        $this->assertSame(180, $ucBlokToplam);

        // Yenileme → İlk Defa geri dönüş: 4. bölüm HÂLÂ birebir [60, 75, 45] = 180 dk!
        $sayfa->set('egitimTuru', 'ilk')
            ->assertSet('dersSaati', 16);

        $ilkIcerik = $sayfa->get('icerik');
        $this->assertSame(
            [60, 75, 45],
            collect($ilkIcerik['isyerine_ozgu']['maddeler'])->pluck('dakika')->all(),
        );
    }

    public function test_ders_saati_degistirilince_dorduncu_bolum_sureleri_degismez(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'tehlikeli',
            'nace_kodu' => '25.62.01',
        ]);

        $sayfa = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->assertSet('dersSaati', 12);

        $icerik = $sayfa->get('icerik');
        $icerik['isyerine_ozgu']['maddeler'] = [
            ['madde' => 'CNC Tezgah Güvenliği', 'dakika' => 100, 'dahil' => true],
            ['madde' => 'Taşlama ve Kaynak Riskleri', 'dakika' => 80, 'dahil' => true],
        ];
        $sayfa->set('icerik', $icerik);

        // Ders saatini 12 → 10 yap: 4. bölüm [100, 80] sabit kalır, kalan 270 dk 1–3. bölümlere dağıtılır
        $sayfa->set('dersSaati', 10);

        $guncel = $sayfa->get('icerik');
        $this->assertSame([100, 80], collect($guncel['isyerine_ozgu']['maddeler'])->pluck('dakika')->all());
        $ucBlokToplam = collect($guncel['genel_konular'])->sum('dakika')
            + collect($guncel['saglik_konulari'])->sum('dakika')
            + collect($guncel['teknik_konular'])->sum('dakika');
        $this->assertEqualsWithDelta(270, $ucBlokToplam, 2);
    }

    public function test_gecmis_kayit_duzenle_ile_acilir_yenileme_secilir_4_bolum_sabit_kalarak_guncellenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'tehlikeli',
            'nace_kodu' => '25.62.01',
        ]);
        $calisan = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Mehmet Demir']);

        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'sektor_anahtari' => 'nace_metal',
            'egitim_turu' => 'ilk',
            'egitim_sekli' => 'yuz_yuze',
            'belge_tarihi' => '2026-06-10',
            'sure_gun' => 2,
            'konu_secimleri' => [
                'tip' => 'genel',
                'saat' => 12,
                'genel_konular' => [['kod' => 'G1', 'madde' => 'Çalışma mevzuatı ile ilgili bilgiler', 'dakika' => 90, 'dahil' => true]],
                'saglik_konulari' => [['kod' => 'S1', 'madde' => 'Meslek hastalıklarının sebepleri', 'dakika' => 90, 'dahil' => true]],
                'teknik_konular' => [['kod' => 'T1', 'madde' => 'Kimyasal, fiziksel ve ergonomik risk etmenleri', 'dakika' => 180, 'dahil' => true]],
                'isyerine_ozgu' => [
                    'sektor' => 'Metal',
                    'maddeler' => [
                        ['madde' => 'Pres ve Giyotin Güvenliği', 'dakika' => 95, 'dahil' => true],
                        ['madde' => 'Kaynak İşlerinde Havalandırma', 'dakika' => 85, 'dahil' => true],
                    ],
                ],
            ],
            'katilimcilar' => [
                ['ad_soyad' => $calisan->ad_soyad, 'tc' => $calisan->tc, 'gorev' => $calisan->gorev],
            ],
        ]);

        $sayfa = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->assertSee('Düzenle')
            ->call('gecmisDuzenle', $kayit->id)
            ->assertSet('egitimTuru', 'ilk')
            ->assertSet('dersSaati', 12)
            ->assertSet('kayitNo', $kayit->belge_no);

        // Düzenleme sırasında Yenileme'ye çevir ve kaydet: aynı kayıt güncellenir, 4. bölüm [95, 85] sabit kalır!
        $sayfa->set('egitimTuru', 'tekrar')
            ->assertSet('dersSaati', 8)
            ->callAction('sadeceKaydet');

        $this->assertSame(1, EgitimKatilim::where('firma_id', $firma->id)->count());

        $guncel = $kayit->fresh();
        $this->assertSame('tekrar', $guncel->egitim_turu);
        $this->assertSame(8, $guncel->konu_secimleri['saat']);
        $this->assertSame(
            [95, 85],
            collect($guncel->konu_secimleri['isyerine_ozgu']['maddeler'])->pluck('dakika')->all(),
        );
    }

    public function test_baska_firmanin_egitim_katilim_kaydi_duzenleme_icin_acilamaz(): void
    {
        $firmaA = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $digerUzman = User::factory()->create();
        $firmaB = Firma::factory()->for($digerUzman)->create(['tehlike_sinifi' => 'tehlikeli']);

        $yabanci = EgitimKatilim::create([
            'firma_id' => $firmaB->id,
            'baslik_anahtari' => 'genel',
            'egitim_turu' => 'tekrar',
            'belge_tarihi' => '2026-06-10',
            'konu_secimleri' => ['tip' => 'genel', 'saat' => 8],
        ]);

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firmaA->id)
            ->call('gecmisDuzenle', $yabanci->id)
            ->assertSet('kayitNo', null)
            ->assertSet('egitimTuru', 'ilk');
    }
}
