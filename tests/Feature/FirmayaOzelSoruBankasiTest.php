<?php

namespace Tests\Feature;

use App\Filament\Pages\EgitimSorulari;
use App\Filament\Pages\SoruBankasi;
use App\Models\Firma;
use App\Models\SoruBankasiSorusu;
use App\Models\User;
use App\Support\SoruBankasiIceAktarici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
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
}
