<?php

namespace Tests\Feature;

use App\Filament\Pages\EgitimSorulari;
use App\Filament\Pages\SoruBankasi;
use App\Models\Firma;
use App\Models\SoruBankasiSorusu;
use App\Models\User;
use App\Support\EgitimSinavKagidiUretici;
use App\Support\SoruBankasiIceAktarici;
use App\Support\YeniFirmaMatbuPaketi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory as WordIO;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class FirmayaOzelSoruBankasiTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_tekli_formda_firmaya_ozel_soru_kaynaksiz_ve_dogrudan_onayli_eklenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Elit Asbest Ltd.']);

        Livewire::test(SoruBankasi::class)
            ->assertSet('dogrudanOnayla', true)
            ->set('yeniFirmaId', $firma->id)
            ->set('yeniSoru', 'Elit Asbest sahasında çalışma izni kimden alınır?')
            ->set('yeniSecenekler', ['Şantiye şefi ve İSG birimi', 'Herhangi bir çalışan', 'Ziyaretçi', 'Kimseye sorulmaz'])
            ->set('yeniDogruIndex', 0)
            ->call('soruEkle');

        $soru = SoruBankasiSorusu::query()->firstOrFail();
        $this->assertSame($firma->id, $soru->firma_id);
        $this->assertSame('onaylandi', $soru->durum);
        $this->assertSame($this->uzman->name, $soru->onaylayan);
        $this->assertNotNull($soru->onay_tarihi);
        $this->assertNull($soru->kaynak);
        $this->assertNull($soru->aciklama);
    }

    public function test_firmaya_ozel_soru_taslak_olarak_eklenip_kaynaksiz_yayimlanabilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(SoruBankasi::class)
            ->set('yeniFirmaId', $firma->id)
            ->set('dogrudanOnayla', false)
            ->set('yeniSoru', 'Asbest söküm alanında toz maskesi sınıfı nedir?')
            ->set('yeniSecenekler', ['FFP3', 'Bez maske', 'Cerrahi maske', 'Maske gerekmez'])
            ->set('yeniDogruIndex', 0)
            ->call('soruEkle');

        $soru = SoruBankasiSorusu::query()->firstOrFail();
        $this->assertSame('taslak', $soru->durum);
        $this->assertTrue(SoruBankasi::yayimlanabilirMi($soru));

        Livewire::test(SoruBankasi::class)->call('onayla', $soru->id);
        $this->assertSame('onaylandi', $soru->fresh()->durum);
    }

    public function test_toplu_yukleme_duz_metin_kopyala_yapistir_ile_onayli_ekler_ve_mukerreri_atlar(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $metin = <<<'TXT'
        1. Asbest söküm alanında hangi maske zorunludur?
        A) Cerrahi maske
        B) FFP3 solunum maskesi
        C) Bez maske
        D) Maske gerekmez
        Cevap: B
        Gerekçe: Asbest lifleri için en az FFP3 koruma gerekir.

        2. Çatı kenarında toplu koruma olarak ne kurulur?
        A) Emniyet şeridi
        *B) Standart kenar koruma korkuluğu ve topukluk
        C) Sadece uyarı levhası
        D) İp çekilmesi
        TXT;

        Livewire::test(SoruBankasi::class)
            ->callAction('topluYukle', data: [
                'firma_id' => $firma->id,
                'dogrudan_onayla' => true,
                'varsayilan_konu' => 'yuksekte_calisma',
                'metin' => $metin,
            ])
            ->assertHasNoActionErrors();

        $sorular = SoruBankasiSorusu::query()->where('firma_id', $firma->id)->orderBy('id')->get();
        $this->assertCount(2, $sorular);
        $this->assertSame('onaylandi', $sorular[0]->durum);
        $this->assertSame(1, $sorular[0]->dogru_index);
        $this->assertSame('Asbest lifleri için en az FFP3 koruma gerekir.', $sorular[0]->aciklama);
        $this->assertSame('onaylandi', $sorular[1]->durum);
        $this->assertSame(1, $sorular[1]->dogru_index);
        $this->assertSame('yuksekte_calisma', $sorular[1]->konu);

        // Aynı metin tekrar yüklenirse mükerrer eklenmez
        Livewire::test(SoruBankasi::class)
            ->callAction('topluYukle', data: [
                'firma_id' => $firma->id,
                'dogrudan_onayla' => true,
                'varsayilan_konu' => 'yuksekte_calisma',
                'metin' => $metin,
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(2, SoruBankasiSorusu::query()->where('firma_id', $firma->id)->count());
    }

    public function test_toplu_yukleme_excel_csv_ve_json_formatlarini_destekler(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        // 1) Excel (.xlsx)
        $kitap = new Spreadsheet;
        $kitap->getActiveSheet()->fromArray([
            ['Soru', 'A', 'B', 'C', 'D', 'Doğru Cevap', 'Zorluk'],
            ['Manlift üzerinde ne takılır?', 'Tam vücut emniyet kemeri', 'Sadece baret', 'Gözlük', 'Hiçbiri', 'A', 'kolay'],
        ], null, 'A1');
        $xlsxYol = tempnam(sys_get_temp_dir(), 'sb').'.xlsx';
        (new Xlsx($kitap))->save($xlsxYol);

        Livewire::test(SoruBankasi::class)
            ->callAction('topluYukle', data: [
                'firma_id' => $firma->id,
                'dogrudan_onayla' => true,
                'varsayilan_konu' => 'genel_isg',
                'dosya' => UploadedFile::fake()->createWithContent('sorular.xlsx', file_get_contents($xlsxYol)),
            ])
            ->assertHasNoActionErrors();
        @unlink($xlsxYol);

        // 2) CSV (.csv)
        $csv = "Soru;A;B;C;D;Doğru Cevap\nVinç yükü altında durulur mu?;Evet;Hayır;Bazen;Kısa süre;B";
        Livewire::test(SoruBankasi::class)
            ->callAction('topluYukle', data: [
                'firma_id' => $firma->id,
                'dogrudan_onayla' => true,
                'varsayilan_konu' => 'genel_isg',
                'dosya' => UploadedFile::fake()->createWithContent('sorular.csv', $csv),
            ])
            ->assertHasNoActionErrors();

        // 3) JSON (kaynaksız firma-özel)
        $json = json_encode([[
            'soru' => 'Kaynak yaparken hangi KKD kullanılır?',
            'secenekler' => ['Kaynak maskesi ve yanmaz eldiven', 'Güneş gözlüğü', 'Bez eldiven', 'Kulaklık'],
            'dogru' => 'A',
        ]], JSON_UNESCAPED_UNICODE);

        Livewire::test(SoruBankasi::class)
            ->callAction('topluYukle', data: [
                'firma_id' => $firma->id,
                'dogrudan_onayla' => true,
                'varsayilan_konu' => 'kkd',
                'metin' => $json,
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(3, SoruBankasiSorusu::query()->where('firma_id', $firma->id)->where('durum', 'onaylandi')->count());

        // Boş gönderim reddedilir
        Livewire::test(SoruBankasi::class)
            ->callAction('topluYukle', data: [
                'firma_id' => $firma->id,
                'varsayilan_konu' => 'genel_isg',
            ])
            ->assertHasActionErrors(['dosya' => 'required']);

        // Excel şablonu indirilir ve okunabilir
        Livewire::test(SoruBankasi::class)
            ->call('excelSablonu')
            ->assertFileDownloaded('soru-bankasi-sablonu.xlsx');
    }

    public function test_firmaya_ozel_sorular_baska_firmalara_ve_genel_havuza_asla_karismaz(): void
    {
        $firmaA = Firma::factory()->for($this->uzman)->create(['unvan' => 'Elit Asbest', 'nace_kodu' => '43.41.00']);
        $firmaB = Firma::factory()->for($this->uzman)->create(['unvan' => 'Diğer İnşaat', 'nace_kodu' => '43.41.00']);

        // Genel havuz sorusu
        SoruBankasiSorusu::create([
            'user_id' => $this->uzman->id,
            'sektor_anahtari' => 'insaat',
            'konu' => 'genel_isg',
            'zorluk' => 'orta',
            'soru' => 'Genel inşaat sorusu?',
            'secenekler' => ['A', 'B', 'C', 'D'],
            'dogru_index' => 0,
            'durum' => 'onaylandi',
            'aciklama' => 'Gerekçe',
            'kaynak' => '6331 sK',
        ]);

        // Yalnız Firma A'ya özel soru
        SoruBankasiSorusu::create([
            'user_id' => $this->uzman->id,
            'firma_id' => $firmaA->id,
            'konu' => 'genel_isg',
            'zorluk' => 'orta',
            'soru' => 'Sadece Elit Asbest özel sorusu?',
            'secenekler' => ['A', 'B', 'C', 'D'],
            'dogru_index' => 1,
            'durum' => 'onaylandi',
        ]);

        // Genel havuz sorgusu Firma A özel sorusunu görmemeli
        $this->assertSame(1, SoruBankasiSorusu::query()->onayli()->kapsamaUygun('insaat', '43.41.00', null)->count());
        // Firma B (aynı NACE + aynı sektör!) Firma A özel sorusunu görmemeli
        $this->assertSame(1, SoruBankasiSorusu::query()->onayli()->kapsamaUygun('insaat', '43.41.00', $firmaB->id)->count());
        // Firma A hem genel hem kendi özel sorusunu görmeli
        $this->assertSame(2, SoruBankasiSorusu::query()->onayli()->kapsamaUygun('insaat', '43.41.00', $firmaA->id)->count());

        // Eğitim Soruları ekranında Firma A özel sorularını tek tıkla ekler
        $lwA = Livewire::test(EgitimSorulari::class)
            ->set('firmaId', $firmaA->id)
            ->set('sektorAnahtari', 'insaat')
            ->assertSee('Firmaya Özel Soruları Ekle (1)')
            ->call('firmayaOzelSorulariEkle');

        $this->assertSame(['Sadece Elit Asbest özel sorusu?'], collect($lwA->get('sorular'))->pluck('soru')->all());

        // Firma B ekranında Firma A'nın sorusu gelmez
        $lwB = Livewire::test(EgitimSorulari::class)
            ->set('firmaId', $firmaB->id)
            ->set('sektorAnahtari', 'insaat')
            ->call('bankadanEkle', null, 10);

        $this->assertFalse(collect($lwB->get('sorular'))->pluck('soru')->contains('Sadece Elit Asbest özel sorusu?'));
    }

    public function test_egitim_sorulari_ekranindan_bu_firmaya_ozel_onayli_kaydedilir_ve_baska_uzman_firmasi_403_alir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $baskaUzman = User::factory()->create();
        $baskaFirma = Firma::factory()->for($baskaUzman)->create();

        Livewire::test(EgitimSorulari::class)
            ->set('firmaId', $firma->id)
            ->set('yeniSoruMetni', 'Şantiye acil toplanma alanı nerededir?')
            ->set('yeniSecenekler', ['Ana kapı yanı', 'Çatı', 'Depo içi', 'Asansör önü'])
            ->set('yeniDogruIndex', 0)
            ->call('soruEkle')
            ->call('firmayaOzelBankayaKaydet');

        $kayit = SoruBankasiSorusu::query()->where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('onaylandi', $kayit->durum);
        $this->assertSame('Şantiye acil toplanma alanı nerededir?', $kayit->soru);

        // IDOR koruması: başka uzmanın firmasına soru eklenemez
        Livewire::test(SoruBankasi::class)
            ->set('yeniFirmaId', $baskaFirma->id)
            ->set('yeniSoru', 'Yetkisiz soru?')
            ->set('yeniSecenekler', ['A', 'B', 'C', 'D'])
            ->call('soruEkle')
            ->assertForbidden();
    }

    public function test_word_docx_on_ve_son_test_cevap_anahtariyla_birlikte_dogru_ice_aktarilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Elit Asbest']);

        $word = new PhpWord;
        $sec = $word->addSection();

        // ÖN TEST başlığı
        $tOnBaslik = $sec->addTable();
        $tOnBaslik->addRow();
        $tOnBaslik->addCell()->addText('İŞ SAĞLIĞI VE GÜVENLİĞİ EĞİTİMİ');
        $tOnBaslik->addCell()->addText('ÖN TEST');

        $tOn = $sec->addTable();
        $tOn->addRow();
        $c1 = $tOn->addCell();
        $c1->addText('1. Yüksekte çalışmada temel KKD hangisidir?');
        $c1->addText('☐ A) Yalnızca baret☐ B) Paraşüt tipi emniyet kemeri');
        $c1->addText('☐ C) Bez eldiven☐ D) Toz maskesi');

        $tOn->addRow();
        $c2 = $tOn->addCell();
        $c2->addText('2. Manlift sepetinde hangisi kesinlikle yasaktır?');
        $c2->addText('☐ A) Kemer bağlamak☐ B) Zemin kontrolü yapmak');
        $c2->addText('☐ C) Korkuluklara basıp yükselmek☐ D) İşaretçiyi izlemek');

        // SON TEST başlığı
        $tSonBaslik = $sec->addTable();
        $tSonBaslik->addRow();
        $tSonBaslik->addCell()->addText('İŞ SAĞLIĞI VE GÜVENLİĞİ EĞİTİMİ');
        $tSonBaslik->addCell()->addText('SON TEST');

        $tSon = $sec->addTable();
        $tSon->addRow();
        $c3 = $tSon->addCell();
        $c3->addText('1. Yatay yaşam hattına hangi ekipmanla bağlanılır?');
        $c3->addText('☐ A) Plastik kelepçe☐ B) Şok emicili lanyard');
        $c3->addText('☐ C) İnce tel☐ D) Yalnız kemer tokası');

        $tSon->addRow();
        $c4 = $tSon->addCell();
        $c4->addText('2. Mobil vinç çalışırken yasak alan nasıl belirlenir?');
        $c4->addText('☐ A) Sözlü uyarı ile☐ B) Emniyet şeridi ve bariyer ile');
        $c4->addText('☐ C) Korna çalarak☐ D) Belirlemeye gerek yok');

        // CEVAP ANAHTARI tablosu
        $sec->addText('CEVAP ANAHTARI (EĞİTMEN NÜSHASI)');
        $tCevap = $sec->addTable();
        $tCevap->addRow();
        $tCevap->addCell()->addText('Soru No');
        $tCevap->addCell()->addText('Ön Test Doğru Cevap');
        $tCevap->addCell()->addText('Son Test Doğru Cevap');
        foreach ([['1', 'B', 'B'], ['2', 'C', 'B']] as $row) {
            $tCevap->addRow();
            foreach ($row as $cell) {
                $tCevap->addCell()->addText($cell);
            }
        }

        $yol = tempnam(sys_get_temp_dir(), 'sbw').'.docx';
        WordIO::createWriter($word, 'Word2007')->save($yol);

        try {
            Livewire::test(SoruBankasi::class)
                ->callAction('topluYukle', data: [
                    'firma_id' => $firma->id,
                    'dogrudan_onayla' => true,
                    'varsayilan_konu' => 'yuksekte_calisma',
                    'dosya' => UploadedFile::fake()->createWithContent('on-son-test.docx', file_get_contents($yol)),
                ])
                ->assertHasNoActionErrors();
        } finally {
            @unlink($yol);
        }

        $sorular = SoruBankasiSorusu::query()->where('firma_id', $firma->id)->orderBy('id')->get();
        $this->assertCount(4, $sorular);
        $this->assertSame(['word', 'word', 'word', 'word'], $sorular->pluck('uretim_kaynagi')->all());
        $this->assertSame(['onaylandi', 'onaylandi', 'onaylandi', 'onaylandi'], $sorular->pluck('durum')->all());
        // Ön Test: 1=B (1), 2=C (2); Son Test: 1=B (1), 2=B (1)
        $this->assertSame([1, 2, 1, 1], $sorular->pluck('dogru_index')->all());
        $this->assertSame('Paraşüt tipi emniyet kemeri', $sorular[0]->secenekler[1]);
        $this->assertSame('Korkuluklara basıp yükselmek', $sorular[1]->secenekler[2]);
    }

    public function test_matbu_evrak_paketi_firmaya_ozel_sorulari_kullanir_ve_20_soruda_on_son_test_ayirir(): void
    {
        $firmaA = Firma::factory()->for($this->uzman)->create(['unvan' => 'Elit Asbest']);
        $firmaB = Firma::factory()->for($this->uzman)->create(['unvan' => 'Sıradan Firma']);

        // 1) Firma A'da 4 özel soru varsa: ilk 4 özel + 6 genel = 10 soru, tek sınav PDF (Firmaya Özel)
        foreach (range(1, 4) as $i) {
            SoruBankasiSorusu::create([
                'user_id' => $this->uzman->id,
                'firma_id' => $firmaA->id,
                'konu' => 'yuksekte_calisma',
                'zorluk' => 'orta',
                'soru' => "Elit Özel Soru {$i}?",
                'secenekler' => ['Şık A', 'Şık B', 'Şık C', 'Şık D'],
                'dogru_index' => 1,
                'durum' => 'onaylandi',
            ]);
        }

        $karisik = EgitimSinavKagidiUretici::soruSec($firmaA, '2026-12-25', 'Ön Test', 10);
        $this->assertCount(10, $karisik);
        $this->assertSame('Elit Özel Soru 1?', $karisik[0]['soru']);
        $this->assertSame('Elit Özel Soru 4?', $karisik[3]['soru']);
        $this->assertSame('B', $karisik[0]['dogru']);

        $belgeler4 = YeniFirmaMatbuPaketi::belgeler($firmaA, ['egitim_katilim']);
        $yollar4 = array_column($belgeler4, 'yol');
        $this->assertContains('03-Egitim-ve-KKD-Zimmet/03-egitim-degerlendirme-sinav-kagidi.pdf', $yollar4);
        $sinav4 = collect($belgeler4)->firstWhere('yol', '03-Egitim-ve-KKD-Zimmet/03-egitim-degerlendirme-sinav-kagidi.pdf');
        $this->assertSame('Firmaya Özel', $sinav4['kaynak']);

        // 2) Firma A'yı 20 özel soruya tamamla: Ön Test (1..10) ve Son Test (11..20) ayrı iki PDF çıkar
        foreach (range(5, 20) as $i) {
            SoruBankasiSorusu::create([
                'user_id' => $this->uzman->id,
                'firma_id' => $firmaA->id,
                'konu' => 'yuksekte_calisma',
                'zorluk' => 'orta',
                'soru' => "Elit Özel Soru {$i}?",
                'secenekler' => ['Şık A', 'Şık B', 'Şık C', 'Şık D'],
                'dogru_index' => $i <= 10 ? 0 : 2,
                'durum' => 'onaylandi',
            ]);
        }

        $onTest = EgitimSinavKagidiUretici::soruSec($firmaA, '2026-12-25', 'Ön Test (Seviye Tespit Sınavı)', 10);
        $sonTest = EgitimSinavKagidiUretici::soruSec($firmaA, '2026-12-25', 'Son Test (Değerlendirme Sınavı)', 10);
        $this->assertSame('Elit Özel Soru 1?', $onTest[0]['soru']);
        $this->assertSame('Elit Özel Soru 10?', $onTest[9]['soru']);
        $this->assertSame('Elit Özel Soru 11?', $sonTest[0]['soru']);
        $this->assertSame('Elit Özel Soru 20?', $sonTest[9]['soru']);
        $this->assertSame('C', $sonTest[0]['dogru']);

        $belgeler20 = YeniFirmaMatbuPaketi::belgeler($firmaA, ['egitim_katilim']);
        $yollar20 = array_column($belgeler20, 'yol');
        $this->assertContains('03-Egitim-ve-KKD-Zimmet/03a-egitim-on-test-sinav-kagidi.pdf', $yollar20);
        $this->assertContains('03-Egitim-ve-KKD-Zimmet/03b-egitim-son-test-sinav-kagidi.pdf', $yollar20);

        // 3) Firma B (özel sorusu yok): Firma A'nın soruları asla karışmaz, standart Matbu 10 soru gelir
        $firmaBSorular = EgitimSinavKagidiUretici::soruSec($firmaB, '2026-12-25', 'Son Test', 10);
        $this->assertFalse(collect($firmaBSorular)->pluck('soru')->contains('Elit Özel Soru 1?'));
        $belgelerB = YeniFirmaMatbuPaketi::belgeler($firmaB, ['egitim_katilim']);
        $sinavB = collect($belgelerB)->firstWhere('yol', '03-Egitim-ve-KKD-Zimmet/03-egitim-degerlendirme-sinav-kagidi.pdf');
        $this->assertSame('Matbu', $sinavB['kaynak']);
    }

    public function test_cevap_anahtarsiz_word_sinavi_modal_cevap_anahtari_kutusuyla_ice_aktarilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Ecevit Kahraman Asansör']);

        $word = new PhpWord;
        $sec = $word->addSection();
        $sec->addText('Temel İSG Sınavı');
        $sec->addText("1.Kabin üstü çalışmalarda düşmeye karşı hangi KKD kullanılmalıdır?\nA) Eldiven\nB) Paraşüt tipi emniyet kemeri\nC) Toz maskesi\nD) Kulak tıkacı");
        $sec->addText("2.Asansör kuyusunda su bulunması durumunda ne yapılmalıdır?\nA) Çalışmaya devam edilir\nB) Suya rağmen elektrikli alet kullanılır\nC) Su tahliye edilmeden çalışmaya başlanmaz\nD) Sadece uyarı levhası konur");
        $sec->addText("3.Merdiven kullanımında doğru olan hangisidir?\nA) 1'e 1 kuralı\nB) 4'e 1 kuralı\nC) Yatay kullanım\nD) Sabitlemeye gerek yok");

        $yol = tempnam(sys_get_temp_dir(), 'sb_no_key').'.docx';
        WordIO::createWriter($word, 'Word2007')->save($yol);

        try {
            Livewire::test(SoruBankasi::class)
                ->callAction('topluYukle', data: [
                    'firma_id' => $firma->id,
                    'dogrudan_onayla' => true,
                    'varsayilan_konu' => 'yuksekte_calisma',
                    'dosya' => UploadedFile::fake()->createWithContent('asansor-sinavi.docx', file_get_contents($yol)),
                    'cevap_anahtari' => 'B C B',
                ])
                ->assertHasNoActionErrors();
        } finally {
            @unlink($yol);
        }

        $sorular = SoruBankasiSorusu::query()->where('firma_id', $firma->id)->orderBy('id')->get();
        $this->assertCount(3, $sorular);
        $this->assertSame([1, 2, 1], $sorular->pluck('dogru_index')->all());
        $this->assertSame(['onaylandi', 'onaylandi', 'onaylandi'], $sorular->pluck('durum')->all());

        // Numaralı, bitişik ve başlıklı biçimler de çözülür
        $this->assertSame([1 => 'C', 2 => 'B', 3 => 'A'], SoruBankasiIceAktarici::cevapAnahtariMetniniCoz('1-C, 2-B, 3-A')['genel']);
        $this->assertSame([1 => 'C', 2 => 'B', 3 => 'A'], SoruBankasiIceAktarici::cevapAnahtariMetniniCoz('1C 2B 3A')['genel']);
        $this->assertSame([1 => 'C', 2 => 'B', 3 => 'B'], SoruBankasiIceAktarici::cevapAnahtariMetniniCoz("CEVAP ANAHTARI:\nC B B")['genel']);
    }

    public function test_firmaya_ozel_yuz_yuze_soru_cevapsiz_veya_basliksiz_satir_ici_anahtarla_yuklenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Ecevit Kahraman Asansör']);

        // 1) Başlıksız satır içi anahtar ("1-C | 2-B") Word içinde otomatik okunur
        $w1 = new PhpWord;
        $s1 = $w1->addSection();
        $s1->addText("1.Kuyu aydınlatması nasıl olmalı?\nA) Karanlık\nB) Yetersiz\nC) Standartlara uygun\nD) Kapalı");
        $s1->addText("2.Merdiven kuralı nedir?\nA) 1'e 1\nB) 4'e 1\nC) Yatay\nD) Sabitlemesiz");
        $s1->addText('1-C | 2-B');
        $yol1 = tempnam(sys_get_temp_dir(), 'sb_inline').'.docx';
        WordIO::createWriter($w1, 'Word2007')->save($yol1);

        try {
            Livewire::test(SoruBankasi::class)
                ->callAction('topluYukle', data: [
                    'firma_id' => $firma->id,
                    'dogrudan_onayla' => true,
                    'varsayilan_konu' => 'genel_isg',
                    'dosya' => UploadedFile::fake()->createWithContent('inline-key.docx', file_get_contents($yol1)),
                ])
                ->assertHasNoActionErrors();
        } finally {
            @unlink($yol1);
        }

        $eklenen = SoruBankasiSorusu::query()->where('firma_id', $firma->id)->orderBy('id')->get();
        $this->assertCount(2, $eklenen);
        $this->assertSame([2, 1], $eklenen->pluck('dogru_index')->all());

        // 2) Hiç cevap anahtarı olmayan boş yüz yüze sınav da firmaya özel olarak 0 hatayla yüklenir
        $firma2 = Firma::factory()->for($this->uzman)->create(['unvan' => 'Cevapsız Yüz Yüze Firma']);
        $w2 = new PhpWord;
        $s2 = $w2->addSection();
        $s2->addText("1.Yüz yüze soru bir?\nA) Şık 1\nB) Şık 2\nC) Şık 3\nD) Şık 4");
        $yol2 = tempnam(sys_get_temp_dir(), 'sb_blank').'.docx';
        WordIO::createWriter($w2, 'Word2007')->save($yol2);

        try {
            Livewire::test(SoruBankasi::class)
                ->callAction('topluYukle', data: [
                    'firma_id' => $firma2->id,
                    'dogrudan_onayla' => true,
                    'varsayilan_konu' => 'genel_isg',
                    'dosya' => UploadedFile::fake()->createWithContent('bos-sinav.docx', file_get_contents($yol2)),
                ])
                ->assertHasNoActionErrors();
        } finally {
            @unlink($yol2);
        }

        $cevapsiz = SoruBankasiSorusu::query()->where('firma_id', $firma2->id)->firstOrFail();
        $this->assertNull($cevapsiz->dogru_index);
        $this->assertSame('onaylandi', $cevapsiz->durum);

        // Yüz yüze sınav kâğıdı PDF'inde tüm sorular cevapsızsa boş CEVAP ANAHTARI sayfası basılmaz
        $html = view('pdf.egitim-sinav-kagidi', [
            'firma' => $firma2,
            'egitimBasligi' => 'Temel İSG',
            'tarih' => '29.12.2026',
            'sinavTuru' => 'Son Test',
            'katilimcilar' => [['ad_soyad' => 'Ali', 'tc' => '', 'gorev' => '']],
            'sorular' => EgitimSinavKagidiUretici::firmaOzelSorulari($firma2),
        ])->render();
        $this->assertStringContainsString('Yüz yüze soru bir?', $html);
        $this->assertStringNotContainsString('CEVAP ANAHTARI', $html);

        // 3) Excel/CSV tablosunda "Soru No" sütunu "Soru" sütununun önüne gelse de doğru sütun eşleşir
        $csv = "Soru No;Soru;A;B;C;D;Doğru Cevap\n1;Yüksekte çalışma sınır yüksekliği kaç metredir?;0.5 m;2 m;5 m;10 m;B";
        $tablo = SoruBankasiIceAktarici::metindenCozumle($csv, true);
        $this->assertCount(1, $tablo['kayitlar']);
        $this->assertSame('Yüksekte çalışma sınır yüksekliği kaç metredir?', $tablo['kayitlar'][0]['soru']);
        $this->assertSame(1, $tablo['kayitlar'][0]['dogru_index']);
    }
}
