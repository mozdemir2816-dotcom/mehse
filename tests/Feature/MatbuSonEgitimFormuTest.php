<?php

namespace Tests\Feature;

use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\User;
use App\Support\EgitimIcerikOlusturucu;
use App\Support\FirmaEvrakPaketi;
use App\Support\YeniFirmaMatbuPaketi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** 23.12.2026: matbu paketteki eğitim katılım formu, firmanın en son düzenlenen formuyla aynı içerikte çıkar. */
class MatbuSonEgitimFormuTest extends TestCase
{
    use RefreshDatabase;

    private Firma $firma;

    /** @var array<int, array{kayit: EgitimKatilim, icerik: array<string, mixed>, imzali: bool}> */
    private array $basilan = [];

    protected function setUp(): void
    {
        parent::setUp();
        $uzman = User::factory()->create();
        $this->actingAs($uzman);
        $this->firma = Firma::factory()->for($uzman)->create([
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '25.11.01',
        ]);

        View::composer('pdf.egitim-katilim', function ($view): void {
            $veri = $view->getData();
            $this->basilan[] = ['kayit' => $veri['kayit'], 'icerik' => $veri['icerik'], 'imzali' => $veri['imzali']];
        });
    }

    /** Kullanıcının düzenlediği form: NACE dışı sektör, yenileme, elle değişmiş konu / dakika / saat. */
    private function form(array $ek = [], string $konu = 'Elle yazılan özel konu'): EgitimKatilim
    {
        $icerik = EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'cok_tehlikeli', 'tekrar');
        $icerik['saat'] = 6;
        $icerik['genel_konular'][0]['dahil'] = false;
        $icerik['teknik_konular'][0]['dakika'] = 77;
        $icerik['isyerine_ozgu']['maddeler'] = [['madde' => $konu, 'dakika' => 180, 'dahil' => true]];

        return EgitimKatilim::create([
            'firma_id' => $this->firma->id,
            'baslik_anahtari' => 'genel',
            'egitim_turu' => 'tekrar',
            'egitim_sekli' => 'karma',
            'sektor_anahtari' => 'insaat',
            'egitim_yeri' => 'Yemekhane',
            'belge_tarihi' => '2026-12-01',
            'sure_gun' => 2,
            'isg_uzmani_var' => true,
            'isyeri_hekimi_var' => false,
            'konu_secimleri' => $icerik,
            'katilimcilar' => [['ad_soyad' => 'Ali Veli', 'tc' => '1', 'gorev' => 'İşçi']],
            ...$ek,
        ]);
    }

    private function paket(bool $kayitli = true): array
    {
        YeniFirmaMatbuPaketi::belgeler($this->firma, ['egitim_katilim'], false, true, $kayitli);
        $this->assertCount(1, $this->basilan);

        return $this->basilan[0];
    }

    public function test_paketteki_form_son_formla_ayni_ama_katilimcisiz_ve_tarihsiz(): void
    {
        $son = $this->form();
        $b = $this->paket();

        $this->assertEquals($son->fresh()->konu_secimleri, $b['icerik']);
        foreach (['egitim_turu', 'egitim_sekli', 'sure_gun', 'egitim_yeri', 'isg_uzmani_var', 'isyeri_hekimi_var'] as $alan) {
            $this->assertSame($son->fresh()->{$alan}, $b['kayit']->{$alan}, $alan);
        }
        $this->assertSame([], $b['kayit']->katilimcilar);
        $this->assertNull($b['kayit']->belge_tarihi);
        $this->assertSame('BOŞ FORM', $b['kayit']->belge_no);
        $this->assertFalse($b['imzali']);
        $this->assertSame(1, EgitimKatilim::count(), 'boş form kayıt oluşturmaz');
    }

    public function test_en_son_form_secilir_tarihsiz_form_da_sayilir(): void
    {
        $this->form(['belge_tarihi' => '2026-01-05'], 'Eski konu');
        $this->form(['belge_tarihi' => null], 'En yeni konu');

        $this->assertSame('En yeni konu', $this->paket()['icerik']['isyerine_ozgu']['maddeler'][0]['madde']);
    }

    public function test_otomatik_planli_kayit_ve_ekip_formu_firma_geneli_formun_yerine_gecmez(): void
    {
        $this->form([], 'Gerçek form');
        $this->form(['belge_tarihi' => '2026-12-10', 'is_kolu' => 'Kalıp Ekibi'], 'Ekip konusu');
        $planli = $this->form(['belge_tarihi' => '2026-12-20', 'katilimcilar' => [['ad_soyad' => 'A B', 'katildi' => false]]], 'Planlı');
        $planli->update(['konu_secimleri' => [...$planli->konu_secimleri, 'planli_kaynak' => 'kurul']]);

        $this->assertSame('Gerçek form', $this->paket()['icerik']['isyerine_ozgu']['maddeler'][0]['madde']);
    }

    public function test_kayitli_kullanma_kapaliysa_ya_da_kayit_yoksa_sablon_basilir(): void
    {
        $this->form();
        $b = $this->paket(false);

        $this->assertSame('ilk', $b['kayit']->egitim_turu);
        $this->assertSame(16, $b['icerik']['saat']);
    }

    public function test_evraklari_indir_paketi_de_son_formu_kullanir(): void
    {
        $son = $this->form();
        $baskaFirma = Firma::factory()->create();
        $this->form(['firma_id' => $baskaFirma->id, 'belge_tarihi' => '2026-12-22'], 'Başka firmanın konusu');

        FirmaEvrakPaketi::zip($this->firma, ['egitim' => ['genel']]);

        $this->assertEquals($son->fresh()->konu_secimleri, $this->basilan[0]['icerik']);
        $this->assertSame('tekrar', $this->basilan[0]['kayit']->egitim_turu);
    }
}
