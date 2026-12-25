<?php

namespace Tests\Feature;

use App\Filament\Pages\AiSahaAnalizi;
use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\HizliSahaBulgusu;
use App\Models\Firma;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Support\DofTabloOkuyucu;
use App\Support\HazirIstemler;
use App\Support\SahaBulguExcelOkuyucu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MetinVeCsvTabloAktarimTest extends TestCase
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

    private function ornekSahaCsv(): string
    {
        return implode("\n", [
            'Fotoğraf No,Bina / Bölge,Fotoğraftaki Konum,Kategori,Tespit,Öneriler,Yasal Gerekçe,Olasılık,Frekans,Şiddet,İşaret X,İşaret Y,İşaret Çap',
            '1,Ana Hol / İç Alan,"orta alt, makaslı platform taban çevresi",Ekipman Güvenliği,"Yükseltilmiş makaslı platformun çevresinde bariyer bulunmamaktadır.",Platform alt çevresini bariyerle kapat • Malzemeleri güvenli mesafeye taşı,"İş Ekipmanları Yönetmeliği, TS EN 280",3,6,15,44,66,36',
            '2,Üst Kat Döşeme,"orta sağ, açık döşeme kenarı",Yüksekte Çalışma,"Açık kat kenarında standart korkuluk bulunmamaktadır.","Standart kenar koruma sistemi kur • Çalışma alanını kapat","Yapı İşlerinde İSG Yönetmeliği, TS EN 13374",6,6,40,68,43,32',
            ',,,,Çok tehlikeli sınıfta çalışanların İSG eğitim kayıtları sahada doğrulanamadı.,Eğitim kayıtlarını tamamla,"Çalışanların İSG Eğitimleri Yönetmeliği",6,10,15,,,',
        ]);
    }

    public function test_hazir_istemler_dogrudan_xlsx_ve_yedek_csv_tablo_ister(): void
    {
        foreach (['risk_analizi', 'tehlike_kutuphanesi', 'talimat', 'saha_gozlem', 'dof'] as $tur) {
            $istem = HazirIstemler::istem($tur, null, ['adet' => 5]);
            $this->assertStringContainsString('doğrudan indirilebilir .xlsx Excel dosyası', $istem, "Tür: {$tur}");
            $this->assertStringContainsString('TABLO veya CSV', $istem, "Tür: {$tur}");
        }
    }

    public function test_saha_bulgu_okuyucu_virgullu_csv_ve_markdown_metni_okur(): void
    {
        $csvSonuc = SahaBulguExcelOkuyucu::okuMetin("```csv\n".$this->ornekSahaCsv()."\n```");

        $this->assertCount(3, $csvSonuc['bulgular']);
        $this->assertSame(0, $csvSonuc['atlanan']);
        $this->assertSame(1, $csvSonuc['bulgular'][0]['foto_no']);
        $this->assertSame('Ana Hol / İç Alan', $csvSonuc['bulgular'][0]['bina_bolge']);
        $this->assertSame('orta alt, makaslı platform taban çevresi', $csvSonuc['bulgular'][0]['fotograftaki_konum']);
        $this->assertCount(2, $csvSonuc['bulgular'][0]['oneriler']);
        $this->assertSame(['x' => 44.0, 'y' => 66.0, 'cap' => 36.0], $csvSonuc['bulgular'][0]['isaret']);
        $this->assertNull($csvSonuc['bulgular'][2]['foto_no']);
        $this->assertNull($csvSonuc['bulgular'][2]['isaret']);

        $markdown = <<<'MD'
        | Fotoğraf No | Bina / Bölge | Fotoğraftaki Konum | Kategori | Tespit | Öneriler | Yasal Gerekçe | Olasılık | Frekans | Şiddet | İşaret X | İşaret Y | İşaret Çap |
        | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
        | 1 | Depo | sol alt | Elektrik | Zeminde ezilmiş uzatma kablosu var | Kablo kanala alınmalı • Hasarlı kablo yenilenmeli | Elektrik İç Tesisleri Yön. | 3 | 6 | 15 | 25 | 70 | 20 |
        MD;

        $mdSonuc = SahaBulguExcelOkuyucu::okuMetin($markdown);
        $this->assertCount(1, $mdSonuc['bulgular']);
        $this->assertSame('Depo', $mdSonuc['bulgular'][0]['bina_bolge']);
        $this->assertSame(1, $mdSonuc['bulgular'][0]['foto_no']);
        $this->assertSame(['x' => 25.0, 'y' => 70.0, 'cap' => 20.0], $mdSonuc['bulgular'][0]['isaret']);
    }

    public function test_dof_tablo_okuyucu_csv_dosya_ve_noktali_virgullu_metni_okur(): void
    {
        $metin = implode("\n", [
            'Fotoğraf No;Tespit;Öneri;Öncelik;Sorumlu;Termin;Dayanak;İşaret X;İşaret Y;İşaret Çap',
            '1;Açık döşeme kenarında korkuluk yok;Standart korkuluk takılmalı.;Kritik;İşveren;31.12.2026;Yapı İşlerinde İSG Yön.;50;40;30',
        ]);

        $sonuc = DofTabloOkuyucu::okuMetin($metin);
        $this->assertCount(1, $sonuc['maddeler']);
        $this->assertSame('kritik', $sonuc['maddeler'][0]['oncelik']);
        $this->assertSame('2026-12-31', $sonuc['maddeler'][0]['termin']);
        $this->assertSame(1, $sonuc['maddeler'][0]['foto_no']);
        $this->assertSame(['x' => 50.0, 'y' => 40.0, 'cap' => 30.0], $sonuc['maddeler'][0]['isaret']);

        $yol = tempnam(sys_get_temp_dir(), 'dof').'.csv';
        file_put_contents($yol, "\xEF\xBB\xBF".$metin);
        try {
            $dosyaSonuc = DofTabloOkuyucu::oku($yol, 'csv');
            $this->assertCount(1, $dosyaSonuc['maddeler']);
            $this->assertSame('Açık döşeme kenarında korkuluk yok', $dosyaSonuc['maddeler'][0]['tespit']);
        } finally {
            @unlink($yol);
        }
    }

    public function test_ai_saha_analizi_yapistirilan_csv_ve_fotograflarla_bulgu_ekler(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $sayfa = Livewire::test(AiSahaAnalizi::class)
            ->set('firmaId', $firma->id)
            ->callAction('exceldenBulgu', data: [
                'metin' => $this->ornekSahaCsv(),
                'fotograflar' => [
                    UploadedFile::fake()->image('1.jpg', 400, 300),
                    UploadedFile::fake()->image('2.jpg', 400, 300),
                ],
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('3 bulgu eklendi');

        $bulgular = $sayfa->get('bulgular');
        $this->assertCount(3, $bulgular);
        $this->assertStringContainsString('isaretli-', (string) $bulgular[0]['foto_yolu']);
        $this->assertStringContainsString('isaretli-', (string) $bulgular[1]['foto_yolu']);
        $this->assertNull($bulgular[2]['foto_yolu']);
    }

    public function test_ai_saha_analizi_csv_dosyasi_yukler_ve_bos_gonderimi_reddeder(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(AiSahaAnalizi::class)
            ->set('firmaId', $firma->id)
            ->callAction('exceldenBulgu', data: [])
            ->assertHasActionErrors(['dosya' => 'required']);

        Livewire::test(AiSahaAnalizi::class)
            ->set('firmaId', $firma->id)
            ->callAction('exceldenBulgu', data: [
                'dosya' => UploadedFile::fake()->createWithContent('gozlem.csv', $this->ornekSahaCsv()),
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('3 bulgu eklendi');
    }

    public function test_dof_olustur_yapistirilan_csv_ve_csv_dosyasindan_aktarir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $dofCsv = implode("\n", [
            'Fotoğraf No,Tespit,Öneri,Öncelik,Sorumlu,Termin,Dayanak,İşaret X,İşaret Y,İşaret Çap',
            '1,"Korkuluksuz döşeme kenarı","Standart korkuluk ve topukluk kurulmalı",Kritik,İşveren,31.12.2026,"Yapı İşlerinde İSG Yön.",55,45,25',
            ',"Eğitim kayıtları eksik","İSG eğitimleri tamamlanmalı",Yüksek,İSG Uzmanı,15.01.2027,"İSG Eğitim Yön.",,,',
        ]);

        $sayfa = Livewire::test(DofOlustur::class)
            ->set('firmaId', $firma->id)
            ->callAction('tablodanAktar', data: [
                'metin' => $dofCsv,
                'fotograflar' => [UploadedFile::fake()->image('1.jpg', 400, 300)],
            ])
            ->assertHasNoActionErrors()
            ->assertCount('maddeler', 2);

        $maddeler = $sayfa->get('maddeler');
        $this->assertSame('kritik', $maddeler[0]['oncelik']);
        $this->assertStringContainsString('isaretli-', (string) $maddeler[0]['foto_yolu']);
        $this->assertNull($maddeler[1]['foto_yolu']);
    }

    public function test_hizli_saha_bulgusu_yapistirilan_markdown_tablodan_aktarir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $md = <<<'MD'
        | Fotoğraf No | Tespit | Öneri | Öncelik | Sorumlu |
        | --- | --- | --- | --- | --- |
        |  | Elektrik panosu kapağı açık bırakılmış | Pano kapağı kilitlenmeli ve yalıtkan paspas konmalı | Kritik | Bakım Sorumlusu |
        MD;

        Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $firma->id)
            ->callAction('dosyadanAktar', data: [
                'metin' => $md,
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('1 bulgu eklendi');

        $this->assertSame(1, SahaBulgusu::query()->where('firma_id', $firma->id)->count());
    }
}
