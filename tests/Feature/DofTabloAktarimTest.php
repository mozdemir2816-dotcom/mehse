<?php

namespace Tests\Feature;

use App\Filament\Pages\DofOlustur;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\User;
use App\Support\DofTabloOkuyucu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory as WordIO;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class DofTabloAktarimTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    private function wordDosyasi(): string
    {
        $word = new PhpWord;
        $bolum = $word->addSection();
        $bolum->addText('ÇOKLU DÖF RAPORU');

        $bilgi = $bolum->addTable();
        $bilgi->addRow();
        $bilgi->addCell()->addText('Alan / Bölge');
        $bilgi->addCell()->addText('Mekanik Bakım');
        $bilgi->addCell()->addText('Gözetim Tarihi');
        $bilgi->addCell()->addText('06.10.2026');
        $bilgi->addRow();
        $bilgi->addCell()->addText('Gözetim Yapan');
        $bilgi->addCell()->addText('Uzman Adı');
        $bilgi->addCell()->addText('Sertifika No');
        $bilgi->addCell()->addText('405044');

        $t = $bolum->addTable();
        $t->addRow();
        foreach (['#', 'Tespit Edilen Uygunsuzluk', 'Öncelik', 'Öneri / Düzeltici Faaliyet', 'Sorumlu', 'Termin', 'Durum', 'Foto'] as $b) {
            $t->addCell()->addText($b);
        }
        foreach ([
            ['1', 'Torna aynası muhafazasız', 'Yüksek', ['1- Muhafaza takılmalı.', '2- Talaş toplanmalı.'], 'İşveren', '13.10.2026', 'Açık'],
            ['2', 'Merdane ezilme noktası', 'Çok Yüksek', ['Tünel muhafaza'], 'İşveren Vekili', '09.10.2026', 'Devam Ediyor'],
        ] as $s) {
            $t->addRow();
            $t->addCell()->addText($s[0]);
            $t->addCell()->addText($s[1]);
            $t->addCell()->addText($s[2]);
            $hucre = $t->addCell();
            foreach ($s[3] as $p) {
                $hucre->addText($p);
            }
            $t->addCell()->addText($s[4]);
            $t->addCell()->addText($s[5]);
            $t->addCell()->addText($s[6]);
            $t->addCell()->addText('Foto');
        }

        $yol = tempnam(sys_get_temp_dir(), 'dof').'.docx';
        WordIO::createWriter($word, 'Word2007')->save($yol);

        return $yol;
    }

    public function test_word_tablosu_maddelere_ve_ust_bilgilere_cozulur(): void
    {
        $sonuc = DofTabloOkuyucu::oku($this->wordDosyasi());

        $this->assertSame('Mekanik Bakım', $sonuc['bilgi']['alanBolge']);
        $this->assertSame('06.10.2026', $sonuc['bilgi']['gozetimTarihAraligi']);
        $this->assertSame('Uzman Adı', $sonuc['bilgi']['gozetimYapan']);
        $this->assertSame('405044', $sonuc['bilgi']['gozetimYapanSertifikaNo']);

        $this->assertCount(2, $sonuc['maddeler']);
        [$m1, $m2] = $sonuc['maddeler'];
        $this->assertSame('Torna aynası muhafazasız', $m1['tespit']);
        $this->assertSame('yuksek', $m1['oncelik']);
        $this->assertSame("1- Muhafaza takılmalı.\n2- Talaş toplanmalı.", $m1['oneri']);
        $this->assertSame('2026-10-13', $m1['termin']);
        $this->assertSame('acik', $m1['durum']);
        $this->assertSame('kritik', $m2['oncelik']);
        $this->assertSame('devam_ediyor', $m2['durum']);
    }

    /** Hücreye gömülü fotoğraf VML (v:imagedata — PhpWord / eski uyumluluk modu) olarak da okunur. */
    public function test_word_hucresindeki_vml_fotografi_maddeye_eklenir(): void
    {
        $resim = UploadedFile::fake()->image('saha.jpg', 120, 90);

        $word = new PhpWord;
        $t = $word->addSection()->addTable();
        $t->addRow();
        foreach (['#', 'Tespit', 'Öncelik', 'Öneri / Düzeltici Faaliyet', 'Sorumlu', 'Termin', 'Durum', 'Foto'] as $b) {
            $t->addCell()->addText($b);
        }
        $t->addRow();
        foreach (['1', 'Korkuluk yok', 'Yüksek', 'Korkuluk kurulmalı', 'İşveren', '15.10.2026', 'Açık'] as $d) {
            $t->addCell()->addText($d);
        }
        $t->addCell()->addImage($resim->getPathname(), ['width' => 60]);
        $yol = tempnam(sys_get_temp_dir(), 'dof').'.docx';
        WordIO::createWriter($word, 'Word2007')->save($yol);

        $madde = DofTabloOkuyucu::oku($yol)['maddeler'][0];

        $this->assertNotNull($madde['foto_yolu']);
        Storage::disk('public')->assertExists($madde['foto_yolu']);
    }

    public function test_excel_tablosu_sutun_sirasi_farkli_olsa_da_okunur(): void
    {
        $kitap = new Spreadsheet;
        $s = $kitap->getActiveSheet();
        $s->fromArray([
            ['DÖF TAKİP LİSTESİ'],
            [],
            ['Sıra', 'Öneri / Düzeltici Faaliyet', 'Tespit', 'Termin', 'Öncelik', 'Sorumlu'],
            [1, 'Kablolar kanala alınmalı', 'Zeminde serbest kablo', null, 'Düşük', 'Bakım şefi'],
            [2, 'Tüp zincirle sabitlenmeli', 'Gaz tüpü sabitlenmemiş', '20.10.2026', 'Orta', null],
            [null, null, null, null, null, null],
        ]);
        $s->setCellValue('D4', \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(new \DateTime('2026-10-15')));
        $s->getStyle('D4')->getNumberFormat()->setFormatCode('dd.mm.yyyy');

        $yol = tempnam(sys_get_temp_dir(), 'dof').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        $m = DofTabloOkuyucu::oku($yol)['maddeler'];

        $this->assertCount(2, $m);
        $this->assertSame('Zeminde serbest kablo', $m[0]['tespit']);
        $this->assertSame('Kablolar kanala alınmalı', $m[0]['oneri']);
        $this->assertSame('dusuk', $m[0]['oncelik']);
        $this->assertSame('2026-10-15', $m[0]['termin']);
        $this->assertSame('Bakım şefi', $m[0]['sorumlu']);
        $this->assertSame('2026-10-20', $m[1]['termin']);
        $this->assertNull($m[1]['sorumlu']);
    }

    public function test_sayfadan_aktarilir_fotograf_eklenir_ve_dof_raporu_kaydedilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $sayfa = Livewire::test(DofOlustur::class)
            ->set('firmaId', $firma->id)
            ->callAction('tablodanAktar', data: [
                'dosya' => UploadedFile::fake()->createWithContent('dof.docx', file_get_contents($this->wordDosyasi())),
            ])
            ->assertHasNoActionErrors()
            ->assertSet('alanBolge', 'Mekanik Bakım')
            // Firmada İGU atanmamış → dosyadaki "Uzman Adı" değil hesap sahibi
            ->assertSet('gozetimYapan', $this->uzman->name)
            ->assertCount('maddeler', 2)
            ->assertSee('Torna aynası muhafazasız')
            ->set('maddeFotolari.1', UploadedFile::fake()->image('saha.jpg'));

        $foto = $sayfa->get('maddeler')[1]['foto_yolu'];
        $this->assertNotNull($foto);
        Storage::disk('public')->assertExists($foto);

        $sayfa->callAction('pdf')->assertHasNoActionErrors();

        $rapor = DofRaporu::sole();
        $this->assertSame('Mekanik Bakım', $rapor->alan_bolge);
        $this->assertCount(2, $rapor->maddeler);
        $this->assertSame($foto, $rapor->maddeler[1]['foto_yolu']);
    }

    /** 14.11.2026: aktarımla seçilen fotoğraflar tablodaki Fotoğraf No'ya göre maddelere bağlanır. */
    public function test_aktarimda_fotograflar_fotograf_noya_gore_baglanir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $k = new Spreadsheet;
        $k->getActiveSheet()->fromArray([
            ['Fotoğraf No', 'Tespit', 'Öneri', 'Öncelik'],
            ['2', 'Raf sabitlenmemiş', 'Ankrajla sabitlenmeli', 'Kritik'],
            ['', 'Talimat asılı değil', 'Talimat asılmalı', 'Düşük'],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'dof').'.xlsx';
        (new Xlsx($k))->save($yol);

        $sayfa = Livewire::test(DofOlustur::class)
            ->set('firmaId', $firma->id)
            ->callAction('tablodanAktar', data: [
                'dosya' => UploadedFile::fake()->createWithContent('dof.xlsx', file_get_contents($yol)),
                'fotograflar' => [UploadedFile::fake()->image('IMG_1.jpg'), UploadedFile::fake()->image('IMG_2.jpg')],
            ])
            ->assertHasNoActionErrors();

        $m = $sayfa->get('maddeler');
        $this->assertCount(2, $m);
        $this->assertNotNull($m[0]['foto_yolu']);
        $this->assertNull($m[1]['foto_yolu']);
        $this->assertArrayNotHasKey('foto_no', $m[0]);
        Storage::disk('public')->assertExists($m[0]['foto_yolu']);
        $this->assertCount(1, Storage::disk('public')->files('dof-foto'));   // kullanılmayan silindi
    }

    /** 14.11.2026: Gemini'nin "İşaret X/Y/Çap" değerleriyle DÖF fotoğrafına madde numaralı çember çizilir. */
    public function test_aktarimda_isaret_varsa_fotograf_cemberlenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $k = new Spreadsheet;
        $k->getActiveSheet()->fromArray([
            ['Fotoğraf No', 'Tespit', 'Öneri', 'Öncelik', 'İşaret X', 'İşaret Y', 'İşaret Çap'],
            ['1', 'Merdiven kenarında korkuluk yok', 'Korkuluk yapılmalı', 'Kritik', '25', '50', '30'],
            ['1', 'Zeminde dağınık kablo', 'Kablolar toplanmalı', 'Orta', '70,5', '80', ''],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'dof').'.xlsx';
        (new Xlsx($k))->save($yol);

        $sayfa = Livewire::test(DofOlustur::class)
            ->set('firmaId', $firma->id)
            ->callAction('tablodanAktar', data: [
                'dosya' => UploadedFile::fake()->createWithContent('dof.xlsx', file_get_contents($yol)),
                'fotograflar' => [UploadedFile::fake()->image('1.jpg', 400, 300)],
            ])
            ->assertHasNoActionErrors();

        $m = $sayfa->get('maddeler');
        $this->assertCount(2, $m);
        $this->assertStringContainsString('isaretli-', $m[0]['foto_yolu']);
        $this->assertStringContainsString('isaretli-', $m[1]['foto_yolu']);
        $this->assertNotSame($m[0]['foto_yolu'], $m[1]['foto_yolu']);   // her madde kendi çemberiyle
        $this->assertArrayNotHasKey('isaret', $m[0]);
        Storage::disk('public')->assertExists($m[0]['foto_yolu']);
        $this->assertCount(2, Storage::disk('public')->files('dof-foto'));   // orijinal kullanılmadığı için silindi
    }

    /** Fotoğraf No dolu ama fotoğraf seçilmediyse uyarı verilir (14.11.2026). */
    public function test_fotograf_no_var_fotograf_secilmediyse_uyarir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $k = new Spreadsheet;
        $k->getActiveSheet()->fromArray([
            ['Fotoğraf No', 'Tespit', 'Öneri'],
            ['1', 'Merdiven kenarında korkuluk yok', 'Korkuluk yapılmalı'],
            ['', 'Acil durum planı güncel değil', 'Plan güncellenmeli'],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'dof').'.xlsx';
        (new Xlsx($k))->save($yol);

        Livewire::test(DofOlustur::class)
            ->set('firmaId', $firma->id)
            ->callAction('tablodanAktar', data: [
                'dosya' => UploadedFile::fake()->createWithContent('dof.xlsx', file_get_contents($yol)),
            ])
            ->assertHasNoActionErrors()
            ->assertCount('maddeler', 2)
            ->assertNotified('Bazı maddeler fotoğrafsız eklendi');
    }

    /** Künyenin kişi bilgileri firma kaydından gelir, dosyadaki değerlerle ezilmez (08.10.2026). */
    public function test_aktarimda_kunye_kisileri_firma_kaydindan_gelir(): void
    {
        $igu = \App\Models\IsgProfesyoneli::factory()->create(['ad_soyad' => 'Kayıtlı İGU', 'sertifika_no' => 'A-111']);
        $firma = Firma::factory()->for($this->uzman)->create(['igu_id' => $igu->id, 'isveren_vekili' => 'Kayıtlı Vekil']);

        Livewire::test(DofOlustur::class)
            ->set('firmaId', $firma->id)
            ->assertSet('gozetimYapan', 'Kayıtlı İGU')
            ->callAction('tablodanAktar', data: [
                'dosya' => UploadedFile::fake()->createWithContent('dof.docx', file_get_contents($this->wordDosyasi())),
            ])
            ->assertHasNoActionErrors()
            ->assertSet('gozetimYapan', 'Kayıtlı İGU')          // dosyada "Uzman Adı"
            ->assertSet('gozetimYapanSertifikaNo', 'A-111')     // dosyada "405044"
            ->assertSet('isverenVekiliAdi', 'Kayıtlı Vekil')
            ->assertSet('alanBolge', 'Mekanik Bakım')           // alan/bölge dosyadan
            ->assertSet('gozetimTarihAraligi', '06.10.2026');
    }

    public function test_tablo_olmayan_dosya_madde_eklemez(): void
    {
        $word = new PhpWord;
        $word->addSection()->addText('Sadece düz metin');
        $yol = tempnam(sys_get_temp_dir(), 'dof').'.docx';
        WordIO::createWriter($word, 'Word2007')->save($yol);

        Livewire::test(DofOlustur::class)
            ->callAction('tablodanAktar', data: [
                'dosya' => UploadedFile::fake()->createWithContent('bos.docx', file_get_contents($yol)),
            ])
            ->assertCount('maddeler', 0)
            ->assertNotified('Dosyada DÖF tablosu bulunamadı');
    }

    /** 13.12.2026: "Hazır Rapor Yükle"de Excel'le birlikte seçilen fotoğraflar arşive ZIP'lenmez, maddelere bağlanır. */
    public function test_hazir_rapor_yukle_excel_ve_fotograflari_birlikte_aktarir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $k = new Spreadsheet;
        $k->getActiveSheet()->fromArray([
            ['DÖF TAKİP LİSTESİ'],
            ['Fotoğraf No', 'Tespit', 'Öneri', 'Öncelik', 'İşaret X', 'İşaret Y', 'İşaret Çap'],
            ['2', 'Raf sabitlenmemiş', 'Ankrajla sabitlenmeli', 'Kritik', '40', '50', '20'],
            ['1', 'Yangın tüpünün önü kapalı', 'Önü boşaltılmalı', 'Yüksek', '', '', ''],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'dof').'.xlsx';
        (new Xlsx($k))->save($yol);

        $sayfa = Livewire::test(DofOlustur::class)
            ->set('firmaId', $firma->id)
            ->callAction('hazirRaporYukle', data: [
                'dosyalar' => [
                    UploadedFile::fake()->image('2.jpg', 400, 300),
                    UploadedFile::fake()->createWithContent('dof.xlsx', file_get_contents($yol)),
                    UploadedFile::fake()->image('1.jpg', 400, 300),
                ],
                'tarih' => now()->toDateString(),
            ])
            ->assertHasNoActionErrors();

        $m = $sayfa->get('maddeler');
        $this->assertCount(2, $m);
        $this->assertNotNull($m[0]['foto_yolu']);
        $this->assertNotNull($m[1]['foto_yolu']);
        $this->assertStringStartsWith('dof-foto/', $m[1]['foto_yolu']);
        Storage::disk('public')->assertExists($m[0]['foto_yolu']);
        $this->assertSame(0, \App\Models\ArsivDosya::count());   // arşive ZIP olarak gitmedi
    }

    public function test_tespit_oneri_defteri_basliksiz_iki_sutunlu_numarali_word_tablosunu_aktarir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Elit Asbest']);

        $word = new PhpWord;
        $sec = $word->addSection();
        $kunye = $sec->addTable();
        $kunye->addRow();
        $kunye->addCell()->addText('Öneri Süresi / Öncelik:');
        $kunye->addCell()->addText('İşe devam eden ekipler için DERHAL');

        $t = $sec->addTable();
        $t->addRow();
        $t->addCell()->addText('1. Yüksekte Çalışma ve Panel Montajı');
        $t->addCell()->addText('Çatı ve yan panel montajında çalışan tüm personelin yaşam hattına bağlı çalışması sağlanmalıdır.');
        $t->addRow();
        $t->addCell()->addText('2. Manlift Güvenliği');
        $t->addCell()->addText('Çalışma öncesinde zemin eğimi, üst engeller ve emniyet kemeri bağlantısı kontrol edilmelidir.');

        $yol = tempnam(sys_get_temp_dir(), 'tod').'.docx';
        WordIO::createWriter($word, 'Word2007')->save($yol);

        try {
            Livewire::test(\App\Filament\Pages\TespitOneriDefteri::class)
                ->set('firmaId', $firma->id)
                ->callAction('wordAktar', data: [
                    'dosya' => UploadedFile::fake()->createWithContent('tespit-oneri.docx', file_get_contents($yol)),
                ])
                ->assertHasNoActionErrors()
                ->assertNotified('2 madde deftere eklendi');
        } finally {
            @unlink($yol);
        }

        $defter = \App\Models\TespitOneriDefteri::query()->where('firma_id', $firma->id)->firstOrFail();
        $this->assertCount(2, $defter->maddeler);
        $this->assertSame('Yüksekte Çalışma ve Panel Montajı', $defter->maddeler[0]['tespit']);
        $this->assertSame('yuksek', $defter->maddeler[0]['oncelik']);
        $this->assertStringContainsString('yaşam hattına', $defter->maddeler[0]['oneri']);

        // Metin yapıştırarak da eklenebilir
        Livewire::test(\App\Filament\Pages\TespitOneriDefteri::class)
            ->set('firmaId', $firma->id)
            ->callAction('wordAktar', data: [
                'metin' => "Tespit | Öneri | Öncelik\nBez sapan etiketi okunmuyor | Etiketsiz sapanı kullanım dışı bırak | Yüksek",
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('1 madde deftere eklendi');

        $this->assertCount(3, $defter->fresh()->maddeler);
    }

    public function test_tespit_oneri_defteri_sira_no_ve_baslik_iki_nokta_oneri_word_tablosunu_aktarir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Ecevit Kahraman Asansör']);

        $word = new PhpWord;
        $sec = $word->addSection();
        $t = $sec->addTable();
        $t->addRow();
        $t->addCell()->addText('No');
        $t->addCell()->addText('Öneri / Alınması Gereken İSG Önlemi ve Tedbirler');
        $t->addRow();
        $t->addCell()->addText('1');
        $t->addCell()->addText('Kuyu ve Yüksekte Çalışma Güvenliği: Tüm katlardaki asansör kuyusu açıklıklarında standart korkuluk kurulmalıdır.');
        $t->addRow();
        $t->addCell()->addText('2');
        $t->addCell()->addText('Elektrik Güvenliği ve LOTO: Enerji altındaki bakım öncesi kilitleme ve etiketleme prosedürü uygulanmalıdır.');

        $yol = tempnam(sys_get_temp_dir(), 'tod_no').'.docx';
        WordIO::createWriter($word, 'Word2007')->save($yol);

        try {
            Livewire::test(\App\Filament\Pages\TespitOneriDefteri::class)
                ->set('firmaId', $firma->id)
                ->callAction('wordAktar', data: [
                    'dosya' => UploadedFile::fake()->createWithContent('asansor-oneri.docx', file_get_contents($yol)),
                ])
                ->assertHasNoActionErrors()
                ->assertNotified('2 madde deftere eklendi');
        } finally {
            @unlink($yol);
        }

        $defter = \App\Models\TespitOneriDefteri::query()->where('firma_id', $firma->id)->firstOrFail();
        $this->assertCount(2, $defter->maddeler);
        $this->assertSame('Kuyu ve Yüksekte Çalışma Güvenliği', $defter->maddeler[0]['tespit']);
        $this->assertStringStartsWith('Tüm katlardaki asansör kuyusu', $defter->maddeler[0]['oneri']);
        $this->assertSame('Elektrik Güvenliği ve LOTO', $defter->maddeler[1]['tespit']);
        $this->assertStringStartsWith('Enerji altındaki bakım öncesi', $defter->maddeler[1]['oneri']);
    }
}
