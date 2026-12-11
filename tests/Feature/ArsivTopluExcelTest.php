<?php

namespace Tests\Feature;

use App\Filament\Pages\DokumanYonetimi;
use App\Models\ArsivDosya;
use App\Models\Firma;
use App\Models\User;
use App\Support\ArsivKurali;
use App\Support\ArsivTopluExcel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Site denetimi 22.11 madde 17 (11.12.2026): Uyum Tablosu Excel ile toplu kayıt. */
class ArsivTopluExcelTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Deneme Metal', 'aktif' => true, 'tehlike_sinifi' => 'tehlikeli']);
    }

    /** Şablonu indirip verilen hücreleri doldurur, geçici dosya yolunu döner. */
    private function doluSablon(array $hucreler): string
    {
        $yanit = ArsivTopluExcel::sablonIndir($this->uzman->id);
        ob_start();
        $yanit->sendContent();
        $icerik = ob_get_clean();

        $yol = tempnam(sys_get_temp_dir(), 'arz').'.xlsx';
        file_put_contents($yol, $icerik);
        $kitap = IOFactory::load($yol);
        $sayfa = $kitap->getSheet(0);
        $anahtarlar = $sayfa->rangeToArray('A2:'.$sayfa->getHighestColumn().'2')[0];

        $this->assertSame($this->firma->id, (int) $sayfa->getCell('A3')->getValue());
        $this->assertSame('Deneme Metal', $sayfa->getCell('B3')->getValue());

        foreach ($hucreler as $anahtar => $deger) {
            $sutun = array_search($anahtar, $anahtarlar, true);
            $this->assertNotFalse($sutun, $anahtar.' sütunu şablonda yok');
            $sayfa->setCellValue([$sutun + 1, 3], $deger);
        }
        (new Xlsx($kitap))->save($yol);

        return $yol;
    }

    public function test_doldurulan_tarihler_arsive_kayit_olur_ve_tekrar_eklenmez(): void
    {
        $tarih = now()->subMonths(2)->startOfDay();
        $yol = $this->doluSablon([
            'risk_degerlendirmesi' => $tarih->format('d.m.Y'),
            'yillik_calisma_plani' => (string) now()->year,
        ]);

        $sonuc = ArsivTopluExcel::iceAktar($yol, $this->uzman->id);
        $this->assertSame(2, $sonuc['eklenen'], implode(' | ', $sonuc['hatalar']));

        $risk = ArsivDosya::where('kategori', 'risk_degerlendirmesi')->sole();
        $this->assertTrue($risk->baslangic_tarihi->isSameDay($tarih));
        $this->assertSame(ArsivDosya::DOSYADA, $risk->asama);
        Storage::disk('public')->assertExists($risk->dosya_yolu);

        $plan = ArsivDosya::where('kategori', 'yillik_calisma_plani')->sole();
        $this->assertSame((int) now()->year, $plan->yil);
        $this->assertSame('tamam', ArsivKurali::matris(collect([$this->firma->fresh()]), ArsivDosya::all())[$this->firma->id]['yillik_calisma_plani']['durum']);

        // İkinci yükleme aynı kayıtları açmaz.
        $tekrar = ArsivTopluExcel::iceAktar($yol, $this->uzman->id);
        $this->assertSame(0, $tekrar['eklenen']);
        $this->assertSame(2, $tekrar['atlanan']);
        @unlink($yol);
    }

    public function test_okunamayan_tarih_hata_olarak_doner(): void
    {
        $yol = $this->doluSablon(['risk_degerlendirmesi' => 'geçen ay', 'yillik_calisma_plani' => now()->addYear()->format('d.m.Y')]);

        $sonuc = ArsivTopluExcel::iceAktar($yol, $this->uzman->id);
        $this->assertSame(0, $sonuc['eklenen']);
        $this->assertCount(2, $sonuc['hatalar']);
        @unlink($yol);
    }

    public function test_tarih_cozumleme(): void
    {
        $this->assertSame('2026-03-15', ArsivTopluExcel::tarihCoz('15.03.2026', 'periyodik')[0]?->toDateString());
        $this->assertSame([null, 2025], ArsivTopluExcel::tarihCoz('2025', 'yillik_rapor'));
        $this->assertSame([null, null], ArsivTopluExcel::tarihCoz('2025', 'periyodik'));
        $this->assertSame(2025, ArsivTopluExcel::tarihCoz('20.01.2026', 'yillik_rapor')[1]);   // Ocak'taki rapor geçen yılın
        $this->assertSame('2026-03-15', ArsivTopluExcel::tarihCoz(46096, 'periyodik')[0]?->toDateString()); // Excel seri tarihi
    }

    public function test_uyum_sekmesinde_excel_dugmeleri_gorunur(): void
    {
        Livewire::test(DokumanYonetimi::class)
            ->set('sekme', 'uyum')
            ->assertSee('Excel şablonu indir')
            ->assertSee('Excel ile toplu ekle');
    }
}
