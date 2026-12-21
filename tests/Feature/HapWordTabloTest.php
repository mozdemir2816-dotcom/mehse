<?php

namespace Tests\Feature;

use App\Filament\Pages\HapYonetimi;
use App\Models\User;
use App\Support\HapKolaylikServisi;
use App\Support\HapOfisGorevleriServisi;
use App\Support\HapWordTabloServisi;
use App\Support\HapYonetimServisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class HapWordTabloTest extends TestCase
{
    use RefreshDatabase;

    /** Geçici storage + içinde küçük bir HAP şablonu; gerçek HAP klasörüne asla yazılmaz. */
    private function geciciSablon(): string
    {
        $kok = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_word_test_'.uniqid();
        $this->app->useStoragePath($kok);
        File::ensureDirectoryExists(HapYonetimServisi::sablonKlasoru());
        $this->assertStringStartsWith($kok, HapYonetimServisi::anaKlasor());

        $yol = HapYonetimServisi::sablonKlasoru().DIRECTORY_SEPARATOR.'HAP_Test.docx';
        $zip = new ZipArchive;
        $zip->open($yol, ZipArchive::CREATE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types/>');
        $zip->addFromString('word/document.xml', $this->belge());
        $zip->close();

        return $yol;
    }

    private function hucre(string $metin, string $ek = '', string $tcPr = ''): string
    {
        $run = $metin === '' ? '' : '<w:r><w:rPr><w:b/><w:sz w:val="18"/></w:rPr><w:t>'.htmlspecialchars($metin, ENT_XML1).'</w:t></w:r>';

        return '<w:tc><w:tcPr><w:tcW w:w="2000" w:type="dxa"/>'.$tcPr.'</w:tcPr><w:p w14:paraId="1A2B3C4D"><w:pPr><w:jc w:val="center"/></w:pPr>'.$run.$ek.'</w:p></w:tc>';
    }

    private function satir(array $hucreler, string $attr = ' w14:paraId="00AA11BB" w14:textId="77777777"'): string
    {
        return '<w:tr'.$attr.'><w:trPr><w:cantSplit/></w:trPr>'.implode('', $hucreler).'</w:tr>';
    }

    private function belge(): string
    {
        $t1 = '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/></w:tblPr><w:tblGrid><w:gridCol w:w="2000"/><w:gridCol w:w="2000"/></w:tblGrid>'
            .$this->satir([$this->hucre('Kalem'), $this->hucre('Süre')])
            .$this->satir([$this->hucre('Jeneratör Yakıtı'), $this->hucre('72 Saat')])
            .$this->satir([$this->hucre('Oksijen'), $this->hucre('', '', '<w:vMerge w:val="restart"/>')])
            .'</w:tbl>';

        $ic = '<w:tbl><w:tblPr/>'.$this->satir([$this->hucre('iç tablo')]).'</w:tbl>';
        $resim = '<w:r><w:drawing><wp:inline/></w:drawing></w:r>';
        $t2 = '<w:tbl><w:tblPr/>'
            .$this->satir([$this->hucre('Cihaz'), $this->hucre('Adet'), $this->hucre('Logo')])
            .$this->satir([$this->hucre('Telsiz'), $this->hucre('18'), $this->hucre('', $resim)])
            .$this->satir(['<w:tc><w:tcPr/>'.$ic.'<w:p/></w:tc>', $this->hucre('x'), $this->hucre('y')])
            .'</w:tbl>';

        return '<?xml version="1.0"?><w:document><w:body>'
            .'<w:p><w:r><w:t>Giriş metni</w:t></w:r></w:p>'
            .'<w:p><w:r><w:t>TABLO 4: 72 SAAT ÖZ YETERLİLİK</w:t></w:r></w:p>'.$t1
            .'<w:p><w:r><w:t>EK 4-H Telsiz Listesi</w:t></w:r></w:p>'.$t2
            .'<w:p><w:r><w:t>Son</w:t></w:r></w:p></w:body></w:document>';
    }

    public function test_tara_ust_duzey_tablolari_baslik_ve_boyutla_listeler(): void
    {
        $dizin = HapWordTabloServisi::tara($this->belge());

        $this->assertCount(2, $dizin, 'İç içe tablo ayrı sayılmamalı');
        $this->assertSame(0, $dizin[0]['sira']);
        $this->assertSame('TABLO 4: 72 SAAT ÖZ YETERLİLİK', $dizin[0]['baslik']);
        $this->assertSame('Kalem | Süre', $dizin[0]['ilk_satir']);
        $this->assertSame(3, $dizin[0]['satir']);
        $this->assertSame(2, $dizin[0]['sutun']);
        $this->assertSame('EK 4-H Telsiz Listesi', $dizin[1]['baslik']);
        $this->assertNotSame($dizin[0]['parmak_izi'], $dizin[1]['parmak_izi']);
    }

    public function test_tablo_oku_kilitli_hucreleri_isaretler(): void
    {
        $t = HapWordTabloServisi::tabloOku($this->belge(), 1);

        $this->assertSame(['Telsiz', '18', ''], $t['orijinal'][1]);
        $this->assertTrue($t['kilitli'][1][2], 'Resimli hücre kilitli olmalı');
        $this->assertTrue($t['kilitli'][2][0], 'İç içe tablolu hücre kilitli olmalı');
        $this->assertFalse($t['kilitli'][1][1]);
    }

    /** @return array<string, mixed> */
    private function takip(int $sira, array $satirlar, ?string $parmakIzi = null): array
    {
        $okunan = HapWordTabloServisi::tabloOku($this->belge(), $sira);

        return [
            'id' => 'T'.$sira,
            'ad' => 'Test',
            'sira' => $sira,
            'parmak_izi' => $parmakIzi ?? $okunan['parmak_izi'],
            'orijinal' => $okunan['orijinal'],
            'kilitli' => $okunan['kilitli'],
            'satirlar' => $satirlar,
        ];
    }

    private function orijinalSatirlar(int $sira): array
    {
        $o = HapWordTabloServisi::tabloOku($this->belge(), $sira)['orijinal'];

        return array_map(fn (array $h, int $i) => ['durum' => 'orijinal', 'kaynak' => $i, 'hucreler' => $h], $o, array_keys($o));
    }

    public function test_uygula_yalniz_degisen_hucreyi_bicimiyle_yazar(): void
    {
        $belge = $this->belge();
        $satirlar = $this->orijinalSatirlar(0);
        $satirlar[1]['hucreler'][1] = '96 Saat & yedek <tank>';
        $satirlar[2]['hucreler'][1] = "10 ton\n2 tank";

        $s = HapWordTabloServisi::uygula($belge, [$this->takip(0, $satirlar)]);

        $this->assertSame(1, $s['rapor']['tablo']);
        $this->assertSame(2, $s['rapor']['hucre']);
        $this->assertStringContainsString('<w:rPr><w:b/><w:sz w:val="18"/></w:rPr><w:t xml:space="preserve">96 Saat &amp; yedek &lt;tank&gt;</w:t>', $s['xml']);
        $this->assertStringNotContainsString('>72 Saat<', $s['xml']);
        // Boş hücreye yazıldı, satır sonu korunur
        $this->assertStringContainsString('10 ton</w:t><w:br/><w:t xml:space="preserve">2 tank', $s['xml']);
        // Diğer tablo ve tablo dışı metin bayt bayt aynı
        $ikinciTablo = substr($belge, strpos($belge, '<w:p><w:r><w:t>EK 4-H'));
        $this->assertStringEndsWith($ikinciTablo, $s['xml']);
        $this->assertStringStartsWith(substr($belge, 0, strpos($belge, '<w:tbl>')), $s['xml']);
        $this->assertNotFalse(simplexml_load_string(str_replace(['w14:', 'wp:'], ['w14_', 'wp_'], str_replace('w:', '', $s['xml']))), 'XML geçerli olmalı');
    }

    public function test_satir_silme_ve_ekleme(): void
    {
        $satirlar = $this->orijinalSatirlar(0);
        $satirlar[1]['durum'] = 'silindi';
        $satirlar[] = ['durum' => 'yeni', 'kaynak' => null, 'hucreler' => ['Su', '48 Saat']];

        $s = HapWordTabloServisi::uygula($this->belge(), [$this->takip(0, $satirlar)]);
        $t = HapWordTabloServisi::tabloOku($s['xml'], 0);

        $this->assertSame([['Kalem', 'Süre'], ['Oksijen', ''], ['Su', '48 Saat']], $t['orijinal']);
        $this->assertSame(1, $s['rapor']['satir_silinen']);
        $this->assertSame(1, $s['rapor']['satir_eklenen']);
        $tablo = substr($s['xml'], strpos($s['xml'], '<w:tbl>'), strpos($s['xml'], '</w:tbl>') - strpos($s['xml'], '<w:tbl>'));
        $sonSatir = substr($tablo, strrpos($tablo, '<w:tr'));
        $this->assertStringNotContainsString('w14:paraId', $sonSatir);
        $this->assertStringNotContainsString('vMerge', $sonSatir);
    }

    public function test_sira_kaysa_parmak_iziyle_bulur_bulamazsa_uyarir(): void
    {
        $satirlar = $this->orijinalSatirlar(1);
        $satirlar[1]['hucreler'][1] = '24';
        $takip = $this->takip(1, $satirlar);
        $takip['sira'] = 0; // şablon değişmiş gibi

        $s = HapWordTabloServisi::uygula($this->belge(), [$takip]);
        $this->assertSame(1, $s['rapor']['hucre']);
        $this->assertSame(['Telsiz', '24', ''], HapWordTabloServisi::tabloOku($s['xml'], 1)['orijinal'][1]);

        $takip['parmak_izi'] = 'yok';
        $s = HapWordTabloServisi::uygula($this->belge(), [$takip]);
        $this->assertSame(0, $s['rapor']['tablo']);
        $this->assertCount(1, $s['rapor']['uyarilar']);
        $this->assertSame($this->belge(), $s['xml']);
    }

    public function test_kilitli_hucre_degistirilmez_ve_metin_sayilir(): void
    {
        $satirlar = $this->orijinalSatirlar(1);
        $satirlar[1]['hucreler'][2] = 'resmi sil';
        $s = HapWordTabloServisi::uygula($this->belge(), [$this->takip(1, $satirlar)]);
        $this->assertSame(0, $s['rapor']['hucre']);
        $this->assertStringContainsString('<w:drawing>', $s['xml']);

        $this->assertSame(2, HapWordTabloServisi::metinSay("72 Saat\nkalem 72 saat\n72 Saat", '72 Saat'));
        $this->assertSame(0, HapWordTabloServisi::metinSay('abc', ''));
    }

    public function test_sablon_metni_paragraf_satirlari(): void
    {
        $metin = HapWordTabloServisi::metinCikar($this->belge());
        $this->assertStringContainsString("Giriş metni\n", $metin);
        $this->assertStringContainsString("Jeneratör Yakıtı\n", $metin);
    }

    public function test_word_uretimi_takipteki_tabloyu_ve_metin_degisikligini_yazar_sablon_degismez(): void
    {
        $sablon = $this->geciciSablon();
        $ozet = md5_file($sablon);

        $kayit = HapWordTabloServisi::takibeAl($sablon, 0, '', 3, 'Teknik Hizmetler');
        $this->assertSame('TABLO 4: 72 SAAT ÖZ YETERLİLİK', $kayit['ad']);
        $takip = HapWordTabloServisi::takipOku();
        $takip['tablolar'][$kayit['id']]['satirlar'][1]['hucreler'][1] = '96 Saat';
        $takip['metin_degisiklikleri'][] = ['eski' => 'Giriş metni', 'yeni' => 'Yeni giriş', 'aktif' => true];
        $takip['metin_degisiklikleri'][] = ['eski' => 'Son', 'yeni' => 'KAPALI', 'aktif' => false];
        HapWordTabloServisi::takipKaydet($takip);

        $sonuc = HapYonetimServisi::wordUret('HAP_Test.docx', ['yillik_ayarlar' => ['plan_yili' => '2027']]);

        $this->assertSame(1, $sonuc['tablo_rapor']['tablo']);
        $this->assertSame(1, $sonuc['tablo_rapor']['hucre']);
        $zip = new ZipArchive;
        $zip->open($sonuc['yol']);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($sonuc['yol']);
        $this->assertStringContainsString('>96 Saat<', $xml);
        $this->assertStringNotContainsString('>72 Saat<', $xml);
        $this->assertStringContainsString('Yeni giriş', $xml);
        $this->assertStringContainsString('>Son<', $xml, 'Durdurulmuş metin değişikliği uygulanmaz');
        $this->assertSame($ozet, md5_file($sablon), 'Şablon dosyası değişmemeli');

        $this->expectException(\RuntimeException::class);
        HapWordTabloServisi::takibeAl($sablon, 0, 'tekrar', 6);
    }

    public function test_sekme_tarar_takibe_alir_duzenler_ve_ofis_gorevi_kapanir(): void
    {
        $this->geciciSablon();
        $this->actingAs(User::factory()->create(['rol' => 'sahip', 'aktif' => true, 'name' => 'Sinan EMRE']));

        $sayfa = Livewire::test(HapYonetimi::class)
            ->call('sekmeSec', 'word')
            ->assertSee('Takipteki Word Tabloları')
            ->call('wordSablonuTara')
            ->assertSee('TABLO 4: 72 SAAT')
            ->call('wordTabloTakibeAl', 1);

        $id = $sayfa->get('wordDuzenlenenId');
        $this->assertNotNull($id);
        $gorev = fn () => collect(HapOfisGorevleriServisi::liste([])['gruplar'])->flatten(1)->firstWhere('kod', 'word_tablolari');
        $this->assertFalse($gorev()['yapildi'], 'Hiç gözden geçirilmemiş tablo görev olarak düşmeli');

        $sayfa->set('wordSatirlar.1.hucreler.1', '24')
            ->call('wordSatirSilToggle', 0)
            ->call('wordSatirEkle')
            ->set('wordSatirlar.3.hucreler.0', 'Uydu telefonu')
            ->call('wordTabloKaydet', true)
            ->assertSee('Düzenleniyor');

        $t = HapWordTabloServisi::takipOku()['tablolar'][$id];
        $this->assertSame('24', $t['satirlar'][1]['hucreler'][1]);
        $this->assertSame(['hucre' => 1, 'silinen' => 1, 'eklenen' => 1], HapWordTabloServisi::degisiklikSayisi($t));
        $this->assertSame(now()->timezone('Europe/Istanbul')->format('d.m.Y'), $t['son_guncelleme']);
        $this->assertTrue($gorev()['yapildi']);

        $sayfa->set('wordMetinEski', 'Bulunmayan ifade')->call('wordMetinEkle');
        $this->assertSame([], HapWordTabloServisi::takipOku()['metin_degisiklikleri']);
        $sayfa->set('wordMetinEski', 'Giriş metni')->set('wordMetinYeni', 'Giriş')->call('wordMetinEkle');
        $this->assertSame(1, HapWordTabloServisi::takipOku()['metin_degisiklikleri'][0]['adet']);

        $sayfa->call('wordTabloTakiptenCikar', $id);
        $this->assertSame([], HapWordTabloServisi::takipOku()['tablolar']);
    }

    private function tablo2VeForm44(): string
    {
        $satir = fn (array $h) => $this->satir(array_map(fn ($m) => $this->hucre($m), $h));
        $t2 = '<w:tbl><w:tblPr/>'
            .$satir(['DEĞİŞİKLİK VE GÜNCELLEME KAYIT ÇİZELGESİ'])
            .$satir(['No', 'Konusu', 'Değişikliğin işlendiği Tarih', 'Değişikliği İşleyen'])
            .$satir(['', '', '', 'Görevi/Unvanı', 'Adı Soyadı', 'İmzası'])
            .$satir(['1', 'Olay Yönetim Ekibi', '08.09.2026', 'Sağlık Memuru', 'Sinan EMRE', ''])
            .$satir(['2', '', '', '', '', ''])
            .'</w:tbl>';
        $f44 = '<w:tbl><w:tblPr/>'
            .$satir(['Sıra', 'Konusu', 'Yeri', 'Veren', 'Katılacaklar', 'Tarih', 'Süre'])
            .$satir(['7', 'Masabaşı tatbikatı', 'Salon', 'İl Sağlık', 'HAP görevlileri', "23/09/2026\n09:30-12:30", '3 Saat'])
            .$satir(['8', 'Uygulama tatbikatı', 'Hastane Geneli', 'İl Sağlık', 'Tüm personel', "16/12/2026\n09:30-12:30", '3 Saat'])
            .'</w:tbl>';

        return '<?xml version="1.0"?><w:document><w:body><w:p><w:r><w:t>Giriş</w:t></w:r></w:p>'.$t2.'<w:p/>'.$f44.'</w:body></w:document>';
    }

    public function test_tablo2_mehse_kayitlariyla_doldurulur_fazlasi_icin_satir_eklenir(): void
    {
        $kayitlar = [
            ['no' => 1, 'konu' => 'Olay Yönetim Ekibi', 'tarih' => '08.09.2026', 'isleyen' => 'Sinan EMRE (Sağlık Memuru)'],
            ['no' => 2, 'konu' => 'Ekip Değişikliği: Ali VELİ', 'tarih' => '15.01.2027', 'isleyen' => 'Sinan EMRE (Sağlık Memuru)'],
            ['no' => 3, 'konu' => 'Telsiz listesi', 'tarih' => '20.01.2027', 'isleyen' => 'Filiz ÇAĞLAR'],
        ];
        $s = HapWordTabloServisi::degisiklikCizelgesiYaz($this->tablo2VeForm44(), $kayitlar);
        $t = HapWordTabloServisi::tabloOku($s['xml'], 0)['orijinal'];

        $this->assertSame(['1', 'Olay Yönetim Ekibi', '08.09.2026', 'Sağlık Memuru', 'Sinan EMRE', ''], $t[3]);
        $this->assertSame(['2', 'Ekip Değişikliği: Ali VELİ', '15.01.2027', 'Sağlık Memuru', 'Sinan EMRE', ''], $t[4]);
        $this->assertSame(['3', 'Telsiz listesi', '20.01.2027', '', 'Filiz ÇAĞLAR', ''], $t[5]);
        $this->assertSame(3, $s['kayit']);
        $this->assertSame([], HapWordTabloServisi::degisiklikCizelgesiYaz($this->tablo2VeForm44(), [])['uyarilar']);
        $this->assertSame($this->tablo2VeForm44(), HapWordTabloServisi::degisiklikCizelgesiYaz($this->tablo2VeForm44(), [])['xml'], 'Kayıt yoksa Word değişmez');
    }

    public function test_form44_tatbikat_tarihleri_yazilir_girilmemisse_uyarir(): void
    {
        $s = HapWordTabloServisi::tatbikatTarihleriYaz($this->tablo2VeForm44(), '12.03.2027', '2027 takvimi belirlenecek');
        $t = HapWordTabloServisi::tabloOku($s['xml'], 1)['orijinal'];

        $this->assertSame("12/03/2027\n09:30-12:30", $t[1][5], 'Tarih yazılır, saat satırı korunur');
        $this->assertSame("16/12/2026\n09:30-12:30", $t[2][5]);
        $this->assertSame(1, $s['hucre']);
        $this->assertCount(1, $s['uyarilar']);
        $this->assertStringContainsString('saha', mb_strtolower($s['uyarilar'][0]));
    }

    public function test_cikti_ayarina_alan_guncelleme_eklenir_sira_kurala_uygun(): void
    {
        $ayar = '<?xml version="1.0"?><w:settings xmlns:w="x"><w:zoom w:percent="100"/><w:defaultTabStop w:val="708"/><w:compat/><w:rsids/></w:settings>';
        $yeni = HapWordTabloServisi::alanGuncellemeEkle($ayar);
        $this->assertStringContainsString('<w:defaultTabStop w:val="708"/><w:updateFields w:val="true"/><w:compat/>', $yeni);
        $this->assertSame($yeni, HapWordTabloServisi::alanGuncellemeEkle($yeni), 'İkinci kez eklenmez');
    }

    public function test_word_uretimi_kesin_yazim_hatalarini_duzeltir_dogru_metne_dokunmaz(): void
    {
        $this->geciciSablon();
        $p = fn (string $m) => '<w:p><w:r><w:t>'.$m.'</w:t></w:r></w:p>';
        $xml = '<?xml version="1.0"?><w:document><w:body>'
            .$p('0/07/2018 tarih ve 30474 Sayılı Resmî Gazete')
            .'<w:p><w:r><w:t>Uzm.Dr. </w:t></w:r><w:r><w:t>Uzm. Dr. Burcu</w:t></w:r></w:p>'
            .$p('1 ACİL MÜDAHELE PLANI').$p('Dış Kuramlarla Paylaşım').$p('Uzm. Dr. Doğru KİŞİ')
            .'</w:body></w:document>';
        $yol = HapYonetimServisi::sablonKlasoru().DIRECTORY_SEPARATOR.'HAP_Test.docx';
        $zip = new ZipArchive;
        $zip->open($yol);
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();

        // OYE isim kalıbı unvan ekler ("Burcu" → "Uzm. Dr. Burcu"); çift unvan yine temizlenmeli
        $veri = ['yillik_ayarlar' => ['plan_yili' => '2027'], 'oye_ekibi' => [['gorev' => 'Test', 'asil_ad' => 'Uzm. Dr. Zeynep KAYA', 'eski_degerler' => ['asil_ad' => 'Zeynep KAYA']]]];
        $zip->open($yol);
        $zip->addFromString('word/document.xml', str_replace('</w:body>', $p('Uzm.Dr. Zeynep KAYA').'</w:body>', $xml));
        $zip->close();
        $sonuc = HapYonetimServisi::wordUret('HAP_Test.docx', $veri);
        $zip->open($sonuc['yol']);
        $metin = HapWordTabloServisi::metinCikar((string) $zip->getFromName('word/document.xml'));
        $zip->close();
        @unlink($sonuc['yol']);

        $this->assertStringContainsString('10/07/2018 tarih ve 30474', $metin);
        $this->assertStringNotContainsString('110/07', $metin);
        $this->assertStringContainsString("Uzm. Dr. Burcu\n", $metin);
        $this->assertStringContainsString('ACİL MÜDAHALE PLANI', $metin);
        $this->assertStringContainsString('Dış Kurumlarla', $metin);
        $this->assertStringContainsString('Uzm. Dr. Doğru KİŞİ', $metin);
        $this->assertStringNotContainsString('Uzm. Dr. Uzm. Dr.', $metin);
    }

    public function test_plan_ekleri_capa_paragrafin_arkasina_bicimiyle_eklenir_tekrar_eklenmez(): void
    {
        $xml = '<?xml version="1.0"?><w:document><w:body>'
            .'<w:p w14:paraId="1"><w:pPr><w:jc w:val="both"/><w:numPr><w:ilvl w:val="0"/></w:numPr></w:pPr><w:r><w:rPr><w:sz w:val="22"/></w:rPr><w:t>HAP Hazırlama </w:t></w:r><w:r><w:t>Komisyonu onaylar.</w:t></w:r></w:p>'
            .'<w:p><w:r><w:t>Sonraki</w:t></w:r></w:p>'
            .'</w:body></w:document>';
        $ekler = ['x' => ['sonrasina' => 'HAP Hazırlama Komisyonu onaylar', 'kontrol' => 'Ocak & Temmuz', 'metin' => 'Yeni cümle: Ocak & Temmuz.']];

        $s = HapWordTabloServisi::planEkleriniYaz($xml, $ekler);

        $this->assertSame(1, $s['eklenen']);
        $this->assertStringContainsString('Komisyonu onaylar.</w:t></w:r></w:p><w:p><w:pPr><w:jc w:val="both"/></w:pPr><w:r><w:rPr><w:sz w:val="22"/></w:rPr><w:t xml:space="preserve">Yeni cümle: Ocak &amp; Temmuz.</w:t></w:r></w:p><w:p><w:r><w:t>Sonraki', $s['xml']);
        $this->assertSame(0, HapWordTabloServisi::planEkleriniYaz($s['xml'], $ekler)['eklenen'], 'İkinci kez eklenmez');

        $yok = HapWordTabloServisi::planEkleriniYaz($xml, ['y' => ['sonrasina' => 'Olmayan paragraf', 'kontrol' => 'zz', 'metin' => 'zz']]);
        $this->assertSame($xml, $yok['xml']);
        $this->assertCount(1, $yok['uyarilar']);
    }

    public function test_komisyon_word_tablosuna_gore_esitlenir(): void
    {
        $word = [
            ['ad' => 'Doç. Dr. Salih METİN', 'gorev' => 'Başhekim'],
            ['ad' => 'Dr. Engin ERTEK', 'gorev' => 'Başhekim Yardımcısı'],
            ['ad' => 'Kadir ÇAKIR', 'gorev' => 'Destek ve Kalite Hizmetleri Müdürü'],
            ['ad' => 'Prof. Dr. Hande GÜRBÜZ', 'gorev' => 'Ameliyathane Sorumlu Hekimi'],
            ['ad' => 'Yasemin ZENGİN ŞEN', 'gorev' => 'Destek ve Kalite Hizmetleri Müdür Yard.'],
            ['ad' => 'İsmail KORKMAZ', 'gorev' => 'İdari ve Mali İşler Müdür Yardımcısı'],
            ['ad' => 'Filiz ÇAĞLAR', 'gorev' => 'HAP Sekretaryası'],
            ['ad' => 'Sinan EMRE', 'gorev' => 'HAP Sekretaryası'],
            ['ad' => 'Seda Yasemin YAMAN', 'gorev' => 'İSG Birim Sorumlusu'],
        ];
        $kom = [
            ['no' => 1, 'zorunlu_gorev' => 'Başhekim (HAP Başkanı)', 'ad_soyad' => 'Doç. Dr. Salih METİN', 'sertifika' => 'Alındı'],
            ['no' => 2, 'zorunlu_gorev' => 'Başhekim Yardımcısı', 'ad_soyad' => 'Uzm. Dr. Engin ERTEK', 'sertifika' => 'Alındı'],
            ['no' => 3, 'zorunlu_gorev' => 'Hasta Hizmetleri ve Sağlık Otelciliği Müdürü (varsa)', 'ad_soyad' => 'Kadir ÇAKIR (Destek ve Kalite Hiz. Md.)', 'sertifika' => 'Alındı'],
            ['no' => 4, 'zorunlu_gorev' => 'Ameliyathaneden Sorumlu Hekim', 'ad_soyad' => 'Doç. Dr. Eralp ÇEVİKKALP', 'sertifika' => 'Alındı'],
            ['no' => 5, 'zorunlu_gorev' => 'Halk Sağlığı Uzmanı (varsa)', 'ad_soyad' => '', 'sertifika' => 'Varsa Girilecek'],
            ['no' => 6, 'zorunlu_gorev' => 'Güvenlikten Sorumlu Müdür Yardımcısı', 'ad_soyad' => 'Fatih AKAN (Güvenlik Sor.)', 'sertifika' => 'Alındı'],
            ['no' => 7, 'zorunlu_gorev' => 'Döner Sermayeden Sorumlu Müdür Yardımcısı', 'ad_soyad' => 'İsmail KORKMAZ', 'sertifika' => 'Alındı'],
            ['no' => 8, 'zorunlu_gorev' => 'HAP Ofisi Personeli', 'ad_soyad' => 'Sinan EMRE / Filiz ÇAĞLAR', 'sertifika' => 'Alındı'],
            ['no' => 9, 'zorunlu_gorev' => 'İş Sağlığı Profesyoneli (İGU / İşyeri Hekimi)', 'ad_soyad' => 'Seda Yasemin YAMAN / Nurullah ARSLAN', 'sertifika' => 'Alındı'],
        ];

        $s = HapWordTabloServisi::komisyonuEsitle($kom, $word);
        $ad = array_column($s['komisyon'], 'ad_soyad', 'zorunlu_gorev');

        $this->assertSame('Dr. Engin ERTEK', $ad['Başhekim Yardımcısı'], 'Word yazımı esas');
        $this->assertSame('Kadir ÇAKIR', $ad['Hasta Hizmetleri ve Sağlık Otelciliği Müdürü (varsa)']);
        $this->assertSame('Prof. Dr. Hande GÜRBÜZ', $ad['Ameliyathaneden Sorumlu Hekim']);
        $this->assertSame('', $ad['Güvenlikten Sorumlu Müdür Yardımcısı'], 'Word komisyonunda olmayan kişi çıkarılır');
        $this->assertSame('İsmail KORKMAZ', $ad['Döner Sermayeden Sorumlu Müdür Yardımcısı'], 'Word’de olan kişi korunur');
        $this->assertSame('Filiz ÇAĞLAR / Sinan EMRE', $ad['HAP Ofisi Personeli']);
        $this->assertSame('Seda Yasemin YAMAN', $ad['İş Sağlığı Profesyoneli (İGU / İşyeri Hekimi)']);
        $this->assertSame('Yasemin ZENGİN ŞEN', $ad['Diğer üye — Destek ve Kalite Hizmetleri Müdür Yard.']);
        $this->assertCount(10, $s['komisyon'], 'İsmail KORKMAZ ikinci kez eklenmez');
        $this->assertSame(range(1, 10), array_column($s['komisyon'], 'no'));

        $sert = array_column($s['komisyon'], 'sertifika', 'zorunlu_gorev');
        $this->assertSame('Alındı', $sert['Başhekim Yardımcısı'], 'Aynı kişi: sertifika korunur');
        $this->assertSame('Teyit Edilecek', $sert['Ameliyathaneden Sorumlu Hekim'], 'Kişi değişti: sertifika teyide döner');
        $this->assertSame('Alındı', $sert['HAP Ofisi Personeli'], 'Yalnız sıra değişti: sertifika korunur');
        $this->assertNotContains('HAP Ofisi Personeli', array_column($s['degisiklikler'], 'gorev'));

        $tekrar = HapWordTabloServisi::komisyonuEsitle($s['komisyon'], $word);
        $this->assertSame([], $tekrar['degisiklikler'], 'İkinci eşitlemede değişiklik yok');
        $this->assertSame($s['komisyon'], $tekrar['komisyon']);
    }

    public function test_komisyon_tablosu_okunur(): void
    {
        $satir = fn (array $h) => $this->satir(array_map(fn ($m) => $this->hucre($m), $h));
        $xml = '<?xml version="1.0"?><w:document><w:body><w:tbl><w:tblPr/>'
            .$satir(['No', 'Adı Soyadı', 'Görevi', 'İmza'])
            .$satir(['', 'Doç. Dr. Salih METİN', 'Başhekim', ''])
            .$satir(['', '', '', ''])
            .'</w:tbl></w:body></w:document>';
        $this->assertSame([['ad' => 'Doç. Dr. Salih METİN', 'gorev' => 'Başhekim']], HapWordTabloServisi::komisyonTablosu($xml));
    }

    public function test_komisyon_dugmesi_formu_word_e_gore_doldurur_kaydedince_kalir(): void
    {
        $this->geciciSablon();
        $satir = fn (array $h) => $this->satir(array_map(fn ($m) => $this->hucre($m), $h));
        $yol = HapYonetimServisi::sablonKlasoru().DIRECTORY_SEPARATOR.'HAP_2027_Tam_Plan_Test.docx';
        $zip = new ZipArchive;
        $zip->open($yol, ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document><w:body><w:tbl><w:tblPr/>'
            .$satir(['No', 'Adı Soyadı', 'Görevi', 'İmza'])
            .$satir(['', 'Prof. Dr. Hande GÜRBÜZ', 'Ameliyathane Sorumlu Hekimi', ''])
            .'</w:tbl></w:body></w:document>');
        $zip->close();
        $this->actingAs(User::factory()->create(['rol' => 'sahip', 'aktif' => true]));

        $sayfa = Livewire::test(HapYonetimi::class)
            ->set('veri.hap_komisyonu', [['no' => 1, 'zorunlu_gorev' => 'Ameliyathaneden Sorumlu Hekim', 'ad_soyad' => 'Eski HEKİM', 'egitim_turu' => '', 'sertifika' => 'Alındı']])
            ->call('komisyonuWordeEsitle')
            ->assertNotified();

        $this->assertSame('Prof. Dr. Hande GÜRBÜZ', $sayfa->get('veri.hap_komisyonu.0.ad_soyad'));
        $this->assertSame('Teyit Edilecek', $sayfa->get('veri.hap_komisyonu.0.sertifika'));

        $sayfa->call('kaydet');
        $this->assertSame('Prof. Dr. Hande GÜRBÜZ', HapYonetimServisi::veriOku()['hap_komisyonu'][0]['ad_soyad']);
    }

    public function test_baslik_numaralari_duzeltilir_otomatik_elle_numarasiz_ve_stil(): void
    {
        $bp = fn (string $stil, string $ic, string $num = '') => '<w:p><w:pPr><w:pStyle w:val="'.$stil.'"/>'.$num.'</w:pPr>'.$ic.'</w:p>';
        $r = fn (string $t) => '<w:r><w:rPr><w:b/></w:rPr><w:t>'.$t.'</w:t></w:r>';
        $numPr = '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="5"/></w:numPr>';
        $xml = '<w:document><w:body>'
            .$bp('DZEY3', $r('Tahliye'), $numPr)                  // 0: ilk "Tahliye" (dokunulmaz, sıra dışı)
            .$bp('DZEY2', $r('6.').$r('2 Yeni Alanlar'))           // 1: elle numara, run’lara bölünmüş
            .$bp('DZEY3', $r('Tahliye'), $numPr)                  // 2: otomatik → 3.5.18
            .$bp('DZEY2', $r('KBRN'))                             // 3: numarasız → 2.4
            .$bp('DZEY3', $r('5.3 Hazırlıklar'))                   // 4: yalnız stil
            .'<w:p><w:pPr><w:pStyle w:val="AralkYok"/></w:pPr>'.$r('7.2.2').$r('Alandaki Personel').'</w:p>' // 5: stil eksik
            .'</w:body></w:document>';
        $num = '<w:numbering><w:abstractNum w:abstractNumId="9"><w:lvl w:ilvl="0"><w:pPr><w:ind w:left="720" w:hanging="360"/></w:pPr></w:lvl></w:abstractNum><w:num w:numId="5"><w:abstractNumId w:val="9"/></w:num></w:numbering>';
        $duz = [
            ['6.2', 'Yeni Alanlar', '6.3', null, false],
            ['', 'Tahliye', '3.5.18', null, true],
            ['+', 'KBRN', '2.4', null, true],
            ['5.3', 'Hazırlıklar', null, 'DZEY2', false],
            ['', 'Olmayan Başlık', '9.9', null, true],
        ];

        $s = HapWordTabloServisi::basliklariDuzelt($xml, $num, $duz, [['7.2.2', 'Alandaki Personel', 'DZEY3']], []);

        $this->assertSame(['Olmayan Başlık'], $s['bulunamayan']);
        $this->assertSame(5, $s['duzeltilen']);
        preg_match_all('/<w:p>.*?<\/w:p>/s', $s['xml'], $m);
        $p = $m[0];
        $this->assertStringContainsString('<w:numId w:val="5"/>', $p[0], 'Sıradaki ilk eşleşme “6.2”den önce: dokunulmaz');
        $this->assertStringContainsString('<w:t xml:space="preserve">6.3</w:t>', $p[1], 'Bölünmüş numara: “6.2” → “6.3”');
        $this->assertStringContainsString('<w:t xml:space="preserve"> Yeni Alanlar</w:t>', $p[1]);
        $this->assertStringNotContainsString('<w:numPr>', $p[2]);
        $this->assertStringContainsString('<w:pStyle w:val="DZEY3"/><w:ind w:left="720" w:hanging="360"/></w:pPr><w:r><w:rPr><w:b/></w:rPr><w:t xml:space="preserve">3.5.18</w:t></w:r><w:r><w:rPr><w:b/></w:rPr><w:tab/></w:r>', $p[2]);
        $this->assertStringContainsString('<w:t xml:space="preserve">2.4</w:t></w:r><w:r><w:rPr><w:b/></w:rPr><w:tab/></w:r><w:r><w:rPr><w:b/></w:rPr><w:t>KBRN</w:t>', $p[3]);
        $this->assertStringContainsString('<w:pStyle w:val="DZEY2"/>', $p[4]);
        $this->assertStringContainsString('5.3 Hazırlıklar', $p[4]);
        $this->assertStringContainsString('<w:pStyle w:val="DZEY3"/>', $p[5]);
    }

    public function test_ek3b_satirlari_kisi_basina_ve_word_gorevi_oncelikli(): void
    {
        $komisyon = [
            ['zorunlu_gorev' => 'Başhekim (HAP Başkanı)', 'ad_soyad' => 'Doç. Dr. Ali VELİ', 'word_gorevler' => ['Doç. Dr. Ali VELİ' => 'Başhekim']],
            ['zorunlu_gorev' => 'Hasta Hizmetleri Müdürü (varsa)', 'ad_soyad' => 'Kadir ÇAKIR (Destek ve Kalite Hiz. Md.)'],
            ['zorunlu_gorev' => 'HAP Ofisi Personeli', 'ad_soyad' => 'Filiz ÇAĞLAR / Sinan EMRE'],
            ['zorunlu_gorev' => 'Halk Sağlığı Uzmanı', 'ad_soyad' => ''],
            ['zorunlu_gorev' => HapWordTabloServisi::DIGER_UYE_ONEKI.'Teknik Hizmetler Müdürü', 'ad_soyad' => 'Sadık V.'],
        ];

        $this->assertSame([
            ['ad' => 'Doç. Dr. Ali VELİ', 'gorev' => 'Başhekim'],
            ['ad' => 'Kadir ÇAKIR', 'gorev' => 'Destek ve Kalite Hiz. Md.'],
            ['ad' => 'Filiz ÇAĞLAR', 'gorev' => 'HAP Ofisi Personeli'],
            ['ad' => 'Sinan EMRE', 'gorev' => 'HAP Ofisi Personeli'],
            ['ad' => 'Sadık V.', 'gorev' => 'Teknik Hizmetler Müdürü'],
        ], HapKolaylikServisi::ek3bSatirlari($komisyon));
    }

    public function test_komisyon_esitleme_word_gorevlerini_saklar(): void
    {
        $sonuc = HapWordTabloServisi::komisyonuEsitle(
            [['no' => 1, 'zorunlu_gorev' => 'İdari ve Mali Hizmetler Müdürü', 'ad_soyad' => 'Eski KİŞİ']],
            [['ad' => 'Serkan PEHLİVAN', 'gorev' => 'İdari ve Mali İşler Müdürü'], ['ad' => 'Sadık V.', 'gorev' => 'Teknik Hizmetler Müdürü']],
        )['komisyon'];

        $this->assertSame(['Serkan PEHLİVAN' => 'İdari ve Mali İşler Müdürü'], $sonuc[0]['word_gorevler']);
        $this->assertSame(['Sadık V.' => 'Teknik Hizmetler Müdürü'], $sonuc[1]['word_gorevler']);
        $this->assertSame('İdari ve Mali İşler Müdürü', HapKolaylikServisi::ek3bSatirlari($sonuc)[0]['gorev']);
    }

    public function test_ek3_onay_sayfasi_sayfa_ve_ek_sayisini_ve_turkce_buyuk_harfi_kullanir(): void
    {
        $html = view('pdf.hap-ek3-onay', ['tarih' => '21.12.2026', 'veri' => [
            'hastane_adi' => 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi',
            'yillik_ayarlar' => ['plan_yili' => '2027', 'sayfa_sayisi' => '1500', 'ek_sayisi' => '31'],
            'hap_komisyonu' => [['zorunlu_gorev' => 'Başhekim (HAP Başkanı)', 'ad_soyad' => 'Doç. Dr. Ali VELİ']],
        ]])->render();

        $this->assertStringContainsString('(1500 Sayfa ve 31 adet Eklerden', $html);
        $this->assertStringContainsString('2027 YILI BURSA ŞEHİR HASTANESİ', $html);
        $this->assertStringContainsString('Doç. Dr. Ali VELİ<br>Hastane Başhekimi', $html);
        $this->assertSame(20, substr_count($html, '<td class="no">'), 'Kılavuz: en az 20 satır');
    }
}
