<?php

namespace Tests\Feature;

use App\Filament\Pages\SaglikGozetimi as SaglikGozetimiSayfasi;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\SaglikGozetimi;
use App\Models\User;
use App\Support\SaglikGereklilikMotoru;
use App\Support\SaglikGereklilikUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class SaglikGereklilikMotoruTest extends TestCase
{
    use RefreshDatabase;

    private User $sahip;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sahip = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $this->actingAs($this->sahip);
        $this->firma = Firma::factory()->for($this->sahip)->create(['tehlike_sinifi' => 'tehlikeli', 'aktif' => true]);
    }

    public function test_katalogda_19_maruziyet_6_ozel_grup_ve_17_tetkik_tanimlidir(): void
    {
        $this->assertCount(19, SaglikGereklilikMotoru::MARUZIYETLER);
        $this->assertCount(6, SaglikGereklilikMotoru::OZEL_GRUPLAR);
        $this->assertCount(17, SaglikGereklilikMotoru::TETKIKLER);

        $tanimliTurler = array_keys(config('isg.saglik_tetkik.turleri', []));
        foreach (SaglikGereklilikMotoru::TETKIKLER as $kod => $meta) {
            $this->assertContains($meta['takip_anahtari'], $tanimliTurler, "{$kod} takip_anahtari geçerli değil");
        }
    }

    public function test_maruziyet_ve_ozel_grup_secimleri_tetkik_matrisini_ve_40_yil_saklamayi_hesaplar(): void
    {
        // Standart gürültü -> 15 yıl saklama, tehlikeli sınıf 36 ay genel muayene
        $sadeceGurultu = SaglikGereklilikMotoru::analizEt('tehlikeli', ['gurultu'], []);
        $this->assertSame(15, $sadeceGurultu['saklama_yil']);
        $this->assertSame([], $sadeceGurultu['saklama_40_yil_sebepleri']);
        $this->assertSame(36, $sadeceGurultu['etkin_muayene_ay']);
        $this->assertContains('odyometri', array_column($sadeceGurultu['tetkikler'], 'kod'));

        // Asbest + Kurşun + Genç Çalışan + İşe Dönüş -> 40 yıl saklama, 6 ay genel muayene
        $karma = SaglikGereklilikMotoru::analizEt(
            'tehlikeli',
            ['gurultu', 'asbest', 'kursun'],
            ['genc_calisan', 'uzun_devamsizlik'],
        );

        $this->assertSame(40, $karma['saklama_yil']);
        $this->assertContains('Asbest Maruziyeti', $karma['saklama_40_yil_sebepleri']);
        $this->assertSame(6, $karma['etkin_muayene_ay']);

        $kodlar = array_column($karma['tetkikler'], 'kod');
        foreach (['ek2_fizik_muayene', 'ise_donus_muayenesi', 'odyometri', 'sft', 'akciger_ilo', 'kan_kursunu', 'hemogram_biyokimya', 'tam_idrar', 'norolojik_denge'] as $beklenen) {
            $this->assertContains($beklenen, $kodlar);
        }
    }

    public function test_tek_tikla_calisan_takip_listesine_aktarma_mukerrer_olusturmaz(): void
    {
        $calisan = Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Kemal Demir', 'gorev' => 'Kaynakçı', 'aktif' => true]);

        $lw = Livewire::test(SaglikGozetimiSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->call('sekmeSec', 'gereklilik')
            ->call('maruziyetToggle', 'gurultu')
            ->call('maruziyetToggle', 'toz_silika')
            ->assertSee('40 YIL SAKLAMA ZORUNLULUĞU')
            ->assertSee('İşitme Testi (Odyometri)')
            ->assertSee('PA Akciğer Grafisi (ILO Pnömokonyoz Okuması)')
            ->set('gereklilikCalisanId', $calisan->id)
            ->call('gereklilikleriTakibeAktar')
            ->call('gereklilikleriTakibeAktar'); // ikinci kez mükerrer oluşturmamalı

        $gozetim = SaglikGozetimi::where('firma_id', $this->firma->id)->sole();
        $turler = array_column($gozetim->satirlar, 'tetkik_turu');
        sort($turler);

        $this->assertSame(['akciger_grafisi', 'odyometri', 'periyodik', 'sft'], $turler);
    }

    public function test_pdf_word_ve_excel_gereklilik_raporlari_uretilir(): void
    {
        $analiz = SaglikGereklilikMotoru::analizEt('cok_tehlikeli', ['asbest', 'gurultu'], ['gebe_emziren']);

        $pdfYanit = SaglikGereklilikUretici::pdf($this->firma, $analiz);
        $this->assertInstanceOf(StreamedResponse::class, $pdfYanit);
        ob_start();
        $pdfYanit->sendContent();
        $pdfIcerik = ob_get_clean();
        $this->assertStringStartsWith('%PDF', $pdfIcerik);

        $wordYanit = SaglikGereklilikUretici::word($this->firma, $analiz);
        $this->assertInstanceOf(StreamedResponse::class, $wordYanit);
        ob_start();
        $wordYanit->sendContent();
        $wordIcerik = ob_get_clean();
        $this->assertStringStartsWith('PK', $wordIcerik);

        $excelYanit = SaglikGereklilikUretici::excel($this->firma, $analiz);
        $this->assertInstanceOf(StreamedResponse::class, $excelYanit);
        ob_start();
        $excelYanit->sendContent();
        $excelIcerik = ob_get_clean();
        $this->assertStringStartsWith('PK', $excelIcerik);
    }

    public function test_kvkk_normal_uzman_gereklilik_motorunu_gorur_ama_takibe_aktaramaz(): void
    {
        $normalUzman = User::factory()->create(['rol' => 'kullanici', 'unvan' => 'b_sinifi', 'aktif' => true]);
        \App\Models\SayfaYetkisi::create([
            'user_id' => $normalUzman->id,
            'sayfa_anahtari' => 'saglik-gozetimi',
        ]);
        DB::table('kullanici_firmalar')->insert([
            'user_id' => $normalUzman->id,
            'firma_id' => $this->firma->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($normalUzman);

        Livewire::test(SaglikGozetimiSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->assertSee('Sağlık Gözetimi Gereklilik Motoru')
            ->assertDontSee('Tek Tıkla Takibe Aktar')
            ->call('gereklilikleriTakibeAktar')
            ->assertForbidden();
    }
}
