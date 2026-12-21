<?php

namespace Tests\Feature;

use App\Filament\Pages\HapYonetimi;
use App\Models\User;
use App\Support\HapEkipVeTatbikatServisi;
use App\Support\HapOfisGorevleriServisi;
use App\Support\HapOyeTebligServisi;
use App\Support\HapRehberVeArsivServisi;
use App\Support\HapYonetimServisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** OYE tebliğ föyü ve tatbikat form matrisi, Bursa Şehir Hastanesi HAP Word planıyla uyumlu olmalı. */
class HapTebligTest extends TestCase
{
    use RefreshDatabase;

    private function geciciStorage(): void
    {
        $kok = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_teblig_test_'.uniqid();
        $this->app->useStoragePath($kok);
        File::ensureDirectoryExists(HapYonetimServisi::anaKlasor());
        $this->assertStringStartsWith($kok, HapYonetimServisi::anaKlasor());
    }

    public function test_sop_numaralari_ve_seviyeler_word_planina_uyar(): void
    {
        $s = HapOyeTebligServisi::senaryolar();
        $sop = fn (string $k) => implode(' | ', $s[$k]['ozel_soplar']);

        $this->assertStringContainsString('SOP-27 (Sel Su Baskını)', $sop('sel'));
        $this->assertStringContainsString('SOP-21 (Hastane İçi Yangın)', $sop('yangin'));
        $this->assertStringContainsString('SOP-45 (Kırmızı Kod)', $sop('yangin'));
        $this->assertStringContainsString('SOP-26 (Deprem)', $sop('deprem'));
        $this->assertStringContainsString('SOP-22 (Kimyasal', $sop('kbrn'));
        $this->assertStringContainsString('SOP-23 (Tesis Tahliyesi)', $sop('tahliye'));
        $this->assertStringContainsString('SOP-24 (İş Sürekliliği', $sop('is_surekliligi'));
        $this->assertStringContainsString('SOP-25 (Pandemi)', $sop('pandemi'));
        $this->assertStringNotContainsString('Ameliyathane', $sop('tahliye'), 'Word: SOP 22 Kimyasal Olaylardır');

        $tumMetin = json_encode([$s, HapOyeTebligServisi::oyeProfilleri()], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Seviye 1–4', $tumMetin, 'AMP seviyesi Word 5.3: I–III');
        $this->assertStringContainsString('Seviye I–III', $tumMetin);
        foreach (['telsiz (88)', '400 tekerlekli', '53 oda', '53 izolasyon', 'Özel Alanlar Formu', 'Olay Eylem Planı İş Güvenliği'] as $yanlis) {
            $this->assertStringNotContainsString($yanlis, $tumMetin);
        }
    }

    public function test_yonetici_form_listeleri_word_isat_listesinden_gelir(): void
    {
        $p = HapOyeTebligServisi::oyeProfilleri();
        $kodlar = fn (string $id) => array_column($p[$id]['temel_formlar'], 'kod');

        $this->assertSame(['Form-01', 'Form-02'], $kodlar('OYE-01'));
        $this->assertSame(['Form-03', 'Form-04', 'Form-05', 'Form-06', 'Form-07', 'Form-11', 'Form-13', 'Form-14', 'Form-29'], $kodlar('OYE-06'));
        $this->assertContains('Form-48', $kodlar('OYE-03'));
        foreach (['OYE-02', 'OYE-03', 'OYE-04', 'OYE-05', 'OYE-06', 'OYE-07', 'OYE-08', 'OYE-09', 'OYE-10'] as $id) {
            $this->assertContains('Form-29', $kodlar($id), "{$id} İşAT'ında Form-29 var");
        }
        $f24 = collect($p['OYE-07']['temel_formlar'])->firstWhere('kod', 'Form-24');
        $this->assertNull($f24);
        $this->assertSame('Operasyonel Alanlar Formu', HapOyeTebligServisi::FORM_ADLARI['Form-24']);
    }

    public function test_sel_senaryosu_hap_plan_7_ye_gore_kurulur(): void
    {
        $sel = HapOyeTebligServisi::senaryolar()['sel'];
        $f3 = collect($sel['ozel_formlar'])->firstWhere('kod', 'Form-03');
        $this->assertSame('HAP planında zorunlu', $f3['durum']);
        $this->assertSame('Önerilen', collect($sel['ozel_formlar'])->firstWhere('kod', 'Form-24')['durum']);
        $notlar = implode(' ', $sel['hap_notlari']);
        $this->assertStringContainsString('üst katlara', $notlar);
        $this->assertStringContainsString('tutanak', $notlar);
        $this->assertStringContainsString('6060 Teknik Birim', $notlar);

        $p = HapOyeTebligServisi::oyeProfilleri();
        $this->assertStringContainsString('ilk devreye gir', $p['OYE-09']['senaryo_gorevleri']['sel'][0], 'Word 7.6.2: Lojistik Şefi devreye girer');
        $this->assertStringContainsString('Lojistik Şefini uyar', $p['OYE-05']['senaryo_gorevleri']['sel'][0], 'Word 7.6.1: İrtibat Direktörü uyarır');
        $this->assertStringNotContainsString('su baskını tahliyesini', implode(' ', $p['OYE-07']['senaryo_gorevleri']['sel']));

        $kart = HapOyeTebligServisi::gorevKartiHazirla(['oye_ekibi' => [['id' => 'OYE-09', 'gorev' => 'Lojistik Şefi', 'asil_ad' => 'A', 'yedek_ad' => 'B']]], 'OYE-09', 'sel');
        $this->assertNotEmpty($kart['olay_bloklari'][0]['hap_notlari']);
        $this->assertSame(HapOyeTebligServisi::icerikSurumu('OYE-09'), $kart['icerik_surumu']);
        $this->assertStringContainsString('HAP Notu: Form-3', HapOyeTebligServisi::hizliBildirimMetni($kart));

        $matris = HapEkipVeTatbikatServisi::tatbikatFormMatrisi(['oye_ekibi' => []], 'sel');
        $this->assertNotEmpty($matris['hap_notlari']);
        $f24 = collect($matris['forma_gore'])->firstWhere('kod', 'Form-24');
        $this->assertSame('OYE-07', $f24['sorumlular'][0]['oye_id'], 'Word: Form-24 Operasyon alt birimlerinde');
    }

    public function test_icerik_degisince_yeniden_teblig_uyarisi_verir(): void
    {
        $guncel = HapOyeTebligServisi::icerikSurumu('OYE-01');
        $this->assertSame(8, strlen($guncel));
        $this->assertNotSame($guncel, HapOyeTebligServisi::icerikSurumu('OYE-02'));

        $imzali = ['asil_durum' => 'İmzalı Tebellüğ Alındı', 'asil_surum' => $guncel];
        $this->assertFalse(HapOyeTebligServisi::yenidenTebligGerekli($imzali, 'asil', 'OYE-01'));
        $this->assertTrue(HapOyeTebligServisi::yenidenTebligGerekli(['asil_surum' => 'eskisurm'] + $imzali, 'asil', 'OYE-01'));
        $this->assertTrue(HapOyeTebligServisi::yenidenTebligGerekli(['asil_durum' => 'İmzalı Tebellüğ Alındı'], 'asil', 'OYE-01'), 'Sürümsüz eski imza yenilenmeli');
        $this->assertFalse(HapOyeTebligServisi::yenidenTebligGerekli(['asil_durum' => 'Gönderildi'], 'asil', 'OYE-01'));

        $this->geciciStorage();
        $liste = HapOfisGorevleriServisi::liste(['oye_teblig_kayitlari' => ['OYE-01' => [
            'asil_durum' => 'İmzalı Tebellüğ Alındı', 'asil_surum' => 'eskisurm',
            'yedek_durum' => 'İmzalı Tebellüğ Alındı', 'yedek_surum' => $guncel,
        ]]]);
        $ofis = collect($liste['gruplar'])->flatten(1)->firstWhere('kod', 'teblig_bekleyen');
        $this->assertStringContainsString('(1)', $ofis['baslik']);
    }

    public function test_imzali_foy_evrak_kasasina_girer_ve_teblig_kaydina_baglanir(): void
    {
        $this->geciciStorage();
        $this->assertStringStartsWith(HapYonetimServisi::anaKlasor(), HapRehberVeArsivServisi::evrakKlasoru());

        $kaynak = tempnam(sys_get_temp_dir(), 'foy');
        file_put_contents($kaynak, '%PDF-1.4 imzali');
        $veri = HapOyeTebligServisi::imzaliFoyKaydet(
            ['oye_ekibi' => [['id' => 'OYE-01', 'gorev' => 'HAP Başkanı', 'asil_ad' => 'Ali VELİ']], 'yillik_ayarlar' => ['plan_yili' => '2027']],
            'OYE-01', 'asil', $kaynak, 'PDF', 'sel'
        );
        @unlink($kaynak);

        $k = $veri['oye_teblig_kayitlari']['OYE-01'];
        $this->assertSame('İmzalı Tebellüğ Alındı', $k['asil_durum']);
        $this->assertSame('sel', $k['asil_senaryo']);
        $this->assertSame(HapOyeTebligServisi::icerikSurumu('OYE-01'), $k['asil_surum']);
        $this->assertFileExists(HapRehberVeArsivServisi::guvenliEvrakYolu($k['asil_dosya']));
        $this->assertStringEndsWith('_HAP_2027_Teblig_OYE-01_ASIL.pdf', $k['asil_dosya']);
        $this->assertSame('OYE Görev Tebliği (Islak İmzalı)', $veri['evrak_kasasi'][0]['kategori']);
        $this->assertSame('İmzalı OYE Tebliğ Föyü Yüklendi', $veri['revizyon_gecmisi'][0]['islem']);

        $this->expectException(\RuntimeException::class);
        HapOyeTebligServisi::imzaliFoyKaydet($veri, 'OYE-01', 'asil', __FILE__, 'exe', 'sel');
    }

    public function test_sekmeden_imzali_foy_yuklenir_ve_durum_surumle_kaydedilir(): void
    {
        $this->geciciStorage();
        $this->actingAs(User::factory()->create(['rol' => 'sahip', 'aktif' => true]));

        $sayfa = Livewire::test(HapYonetimi::class)
            ->set('veri.oye_ekibi', [
                ['id' => 'OYE-01', 'gorev' => 'HAP Başkanı', 'asil_ad' => 'Ali VELİ', 'yedek_ad' => 'Ayşe KAYA'],
                ['id' => 'OYE-02', 'gorev' => 'Halkla İlişkiler Sorumlusu', 'asil_ad' => 'Can ÖZ', 'yedek_ad' => 'Ece SU'],
            ])
            ->call('sekmeSec', 'teblig')
            ->set('seciliSenaryo', 'sel')
            ->call('tebligDurumGuncelle', 'OYE-02', 'asil', 'Gönderildi');
        $k = $sayfa->get('veri')['oye_teblig_kayitlari']['OYE-02'];
        $this->assertSame('sel', $k['asil_senaryo']);
        $this->assertSame(HapOyeTebligServisi::icerikSurumu('OYE-02'), $k['asil_surum']);

        $sayfa->set('imzaliFoylar.OYE-01_yedek', UploadedFile::fake()->create('imzali.pdf', 20, 'application/pdf'))
            ->assertHasNoErrors();
        $k = $sayfa->get('veri')['oye_teblig_kayitlari']['OYE-01'];
        $this->assertSame('İmzalı Tebellüğ Alındı', $k['yedek_durum']);
        $this->assertNotEmpty($k['yedek_dosya']);
        $sayfa->assertSee('İmzalı föyü aç');
    }
}
