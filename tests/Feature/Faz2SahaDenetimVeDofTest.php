<?php

namespace Tests\Feature;

use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\KontrolKarti as KontrolKartiSayfasi;
use App\Filament\Pages\TespitOneriDefteri as TespitOneriDefteriSayfasi;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\KontrolKarti;
use App\Models\QrBildirimNoktasi;
use App\Models\RamakKalaBildirimi;
use App\Models\SahaBulgusu;
use App\Models\SahaDenetimi;
use App\Models\Teblig;
use App\Models\TebligLogu;
use App\Models\TespitOneriDefteri;
use App\Models\User;
use App\Support\RamakKalaDofDonusturucu;
use App\Support\SahaDenetimiUretici;
use App\Support\SahaFineKinneyKutuphanesi;
use App\Support\TopluTespitDofUretici;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class Faz2SahaDenetimVeDofTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['rol' => 'sahip', 'unvan' => 'a_sinifi', 'aktif' => true]);
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Saha Grup3 Sanayi A.Ş.',
            'nace_kodu' => '41.20.01',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'eposta' => 'isveren@sahagrup3.test',
        ]);
    }

    public function test_saha_denetimi_pdf_belge_no_fine_kinney_ve_rolesi_temizdir(): void
    {
        // FK kütüphanesinde 'rõlesi' yazım hatası yok, 'rölesi' doğru yazılmış
        $jsonIcerik = (string) file_get_contents(resource_path('data/saha-fine-kinney-kutuphanesi.json'));
        $this->assertStringNotContainsString('rõlesi', $jsonIcerik);
        $this->assertStringContainsString('kaçak akım rölesi', $jsonIcerik);

        $fk6 = collect(SahaFineKinneyKutuphanesi::maddeler('insaat'))->firstWhere('kod', 'FK6');
        $this->assertNotNull($fk6);
        $this->assertStringContainsString('rölesi', (string) $fk6['ifade']);

        $denetim = SahaDenetimi::create([
            'firma_id' => $this->firma->id,
            'denetim_tarihi' => '2026-12-22',
            'durum' => 'tamamlandi',
            'revizyon' => 1,
            'cevaplar' => [
                [
                    'kategori_ad' => 'Fine-Kinney Saha Gözetimi — İnşaat ve Yapı İşleri',
                    'kod' => 'FK5',
                    'ifade' => 'Yüksekte çalışma korkulukları eksiksiz mi?',
                    'kritik' => true,
                    'sonuc' => 'uygun_degil',
                    'aciklama' => '3. kat kenar korkuluğu yok',
                    'fk_olasilik' => 6,
                    'fk_frekans' => 10,
                    'fk_siddet' => 15,
                    'fk_puan' => 900,
                    'fk_duzey' => 'Tolerans Gösterilemez Risk',
                ],
                [
                    'kategori_ad' => 'Fine-Kinney Saha Gözetimi — İnşaat ve Yapı İşleri',
                    'kod' => 'FK7',
                    'ifade' => 'Asansör boşlukları kapalı mı?',
                    'kritik' => true,
                    'sonuc' => 'uygun_degil',
                    'aciklama' => 'Boşluk kapağı sökülmüş',
                    'fk_olasilik' => 6,
                    'fk_frekans' => 6,
                    'fk_siddet' => 30,
                    'fk_puan' => 1080,
                    'fk_duzey' => 'Tolerans Gösterilemez Risk',
                ],
            ],
        ]);

        $html = view('pdf.saha-denetimi', ['denetim' => $denetim, 'firma' => $this->firma])->render();

        // DejaVu Sans kullanılır ve Belge No: SHD-... sabit .ust bandının dışında tam basılır
        $this->assertStringContainsString('font-family: DejaVu Sans, sans-serif;', $html);
        $this->assertStringContainsString('<strong>Belge No:</strong> SHD-', $html);
        $this->assertStringNotContainsString('Beige No', $html);
        $ustBas = strpos($html, '<div class="ust">');
        $belgeKonum = strpos($html, '<strong>Belge No:</strong> SHD-');
        $ustBlok = substr($html, (int) $ustBas, (int) $belgeKonum - (int) $ustBas);
        $this->assertStringContainsString('</div>', $ustBlok, 'Belge No sabit .ust başlık kutusunun dışında olmalı.');

        // Fine-Kinney skorları temiz Türkçe biçimde basılır (O:6 x F:10 x Ş:15 = 900)
        $this->assertStringContainsString('Fine-Kinney: O:6 x F:10 x Ş:15 = <strong>900</strong>', $html);
        $this->assertStringContainsString('Fine-Kinney: O:6 x F:6 x Ş:30 = <strong>1080</strong>', $html);

        // Gerçek PDF de hatasız üretilir
        $yanit = SahaDenetimiUretici::pdf($denetim, false);
        ob_start();
        $yanit->sendContent();
        $this->assertStringStartsWith('%PDF', ob_get_clean());
    }

    public function test_kontrol_karti_pdf_uygunsuz_yoksa_fine_kinney_notu_gizler_ve_select_genistir(): void
    {
        // 1) Uygunsuz madde yok -> "Uygunsuz madde işaretlenmedi." görünür, Fine-Kinney notu GİZLENİR
        $temizKart = KontrolKarti::create([
            'firma_id' => $this->firma->id,
            'sablon' => 'basincli_tup',
            'alan_adi' => 'Basınçlı Tüp Depolama Alanı',
            'kontrol_tarihi' => '2026-12-22',
            'maddeler' => [
                ['baslik' => 'Tüp sabitleme', 'kontrol' => 'Zincirli mi?', 'durum' => KontrolKarti::UYGUN],
            ],
        ]);

        $temizHtml = view('pdf.kontrol-karti', [
            'kart' => $temizKart,
            'firma' => $this->firma,
            'foto' => null,
            'imzali' => false,
        ])->render();

        $this->assertStringContainsString('Uygunsuz madde işaretlenmedi.', $temizHtml);
        $this->assertStringNotContainsString('Fine-Kinney: Risk = Olasılık (O)', $temizHtml);

        // 2) Uygunsuz madde ve Fine-Kinney skoru varsa -> Fine-Kinney notu GÖSTERİLİR
        $uygunsuzKart = KontrolKarti::create([
            'firma_id' => $this->firma->id,
            'sablon' => 'basincli_tup',
            'alan_adi' => 'Basınçlı Tüp Depolama Alanı',
            'kontrol_tarihi' => '2026-12-22',
            'maddeler' => [
                [
                    'baslik' => 'Tüp sabitleme',
                    'kontrol' => 'Zincirli mi?',
                    'durum' => KontrolKarti::UYGUNSUZ,
                    'tespit' => 'Tüpler zincirsiz bırakılmış',
                    'olasi_sonuc' => 'Devrilme / patlama',
                    'etkilenenler' => 'Çalışanlar',
                    'mevcut_onlem' => 'Yok',
                    'olasilik' => 3,
                    'frekans' => 6,
                    'siddet' => 15,
                    'oneri' => 'Zincirle sabitle',
                    'sorumlu' => 'Bakım',
                    'yeni_olasilik' => 0.5,
                    'yeni_frekans' => 6,
                    'yeni_siddet' => 15,
                ],
            ],
        ]);

        $uygunsuzHtml = view('pdf.kontrol-karti', [
            'kart' => $uygunsuzKart,
            'firma' => $this->firma,
            'foto' => null,
            'imzali' => false,
        ])->render();

        $this->assertStringContainsString('Fine-Kinney: Risk = Olasılık (O)', $uygunsuzHtml);

        // 3) UI: Kontrol listesi select kutusu geniş sınıfıyla (span 2 + min-width 280px) render edilir
        Livewire::test(KontrolKartiSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->assertSeeHtml('class="kk-sablon-kutu"')
            ->assertSeeHtml('grid-column:span 2')
            ->assertSeeHtml('min-width:280px')
            ->assertSee('Basınçlı Tüp Depolama Alanı');
    }

    public function test_toplu_tespit_dof_pdf_temiz_sayfa_altbilgisiyle_uretilir(): void
    {
        DofRaporu::create([
            'firma_id' => $this->firma->id,
            'alan_bolge' => 'Şantiye A',
            'maddeler' => [
                ['tespit' => 'Korkuluk eksik', 'oncelik' => 'yuksek', 'oneri' => 'Korkuluk tak', 'durum' => 'acik'],
            ],
        ]);

        $pdfBytes = TopluTespitDofUretici::pdfIcerigi($this->firma);
        $this->assertStringStartsWith('%PDF', $pdfBytes);

        // Kaynak kodda bozuk '$2/2$' veya gereksiz boşluklu sayfa numarası yok, temiz 'Sayfa {$pageNumber}/{$pageCount}' var
        $kaynak = (string) file_get_contents(app_path('Support/TopluTespitDofUretici.php'));
        $this->assertStringContainsString('"Sayfa {$pageNumber}/{$pageCount}"', $kaynak);
        $this->assertStringNotContainsString('$2/2$', $kaynak);
    }

    public function test_dof_olustur_aktif_firma_filtresi_varsayilan_diger_firmalari_karistirmaz(): void
    {
        $firmaB = Firma::factory()->for($this->uzman)->create(['unvan' => 'Diğer Firma B A.Ş.']);

        DofRaporu::create([
            'firma_id' => $this->firma->id,
            'maddeler' => [['tespit' => 'Firma A Açık Bulgu', 'oncelik' => 'kritik', 'durum' => 'acik']],
        ]);
        DofRaporu::create([
            'firma_id' => $firmaB->id,
            'maddeler' => [['tespit' => 'Firma B Açık Bulgu', 'oncelik' => 'yuksek', 'durum' => 'acik']],
        ]);

        // Aktif firma seçiliyken varsayılan (takipTumFirmalar = false): yalnız Firma A görünür
        $sayfa = Livewire::test(DofOlustur::class)
            ->set('firmaId', $this->firma->id)
            ->assertSet('takipTumFirmalar', false)
            ->assertSee('Aktif Firma: '.$this->firma->unvan)
            ->assertSee('Firma A Açık Bulgu')
            ->assertDontSee('Firma B Açık Bulgu');

        $this->assertCount(1, $sayfa->instance()->acikMaddelerFiltreli());
        $this->assertSame(1, $sayfa->instance()->takipOzeti()['toplam_dof']);

        // "Tüm Firmalar" toggle açılınca her iki firma da görünür
        $sayfa->set('takipTumFirmalar', true)
            ->assertSee('DÖF Takip (Tüm Firmalar)')
            ->assertSee('Firma A Açık Bulgu')
            ->assertSee('Firma B Açık Bulgu');

        $this->assertCount(2, $sayfa->instance()->acikMaddelerFiltreli());
        $this->assertSame(2, $sayfa->instance()->takipOzeti()['toplam_dof']);
    }

    public function test_qr_ramak_kala_dof_teblig_zinciri_ve_hekim_baska_uzman_izolasyonu(): void
    {
        Mail::fake();

        $nokta = QrBildirimNoktasi::create([
            'firma_id' => $this->firma->id,
            'bolum' => 'İskele Cephe A',
            'token' => 'qr-token-grup3-test-01',
            'aktif' => true,
        ]);

        $bildirim = RamakKalaBildirimi::create([
            'company_id' => $this->firma->id,
            'qr_noktasi_id' => $nokta->id,
            'takip_no' => 'RK-2026-9901',
            'tur' => 'ramak_kala',
            'bolum' => 'İskele Cephe A',
            'konum' => '2. Kat',
            'aciklama' => 'İskele kalası sabitlenmemişti, düşme tehlikesi atlatıldı.',
            'aciliyet' => 'kritik',
            'status' => RamakKalaBildirimi::STATUS_NEW,
        ]);

        // 1) Atanmamış başka uzman dönüştüremez (AuthorizationException)
        $baskaUzman = User::factory()->create(['rol' => 'kullanici', 'unvan' => 'b_sinifi', 'aktif' => true]);
        try {
            RamakKalaDofDonusturucu::donustur($bildirim, $baskaUzman, [
                'termin' => '2026-12-30',
                'oncelik' => 'kritik',
                'sorumlu' => 'Şantiye Şefi',
            ]);
            $this->fail('Atanmamış uzman QR bildirimini DÖF\'e dönüştürememeliydi.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // 2) Firmaya atanmış İşyeri Hekimi de DÖF'e dönüştüremez (AuthorizationException)
        $hekim = User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI, 'unvan' => 'isyeri_hekimi', 'aktif' => true]);
        DB::table('kullanici_firmalar')->insert([
            'user_id' => $hekim->id,
            'firma_id' => $this->firma->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        try {
            RamakKalaDofDonusturucu::donustur($bildirim, $hekim, [
                'termin' => '2026-12-30',
                'oncelik' => 'kritik',
                'sorumlu' => 'Şantiye Şefi',
            ]);
            $this->fail('İşyeri hekimi QR bildirimini DÖF\'e dönüştürememeliydi.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }

        // 3) Yetkili İSG uzmanı tek tıkla dönüştürür -> DÖF + SahaBulgusu + SHA-256 Tebliğ zinciri oluşur
        $istek = Request::create('/mehse/ramak-kala/donustur', 'POST', [], [], [], ['REMOTE_ADDR' => '198.51.100.42']);
        $dof = RamakKalaDofDonusturucu::donustur($bildirim, $this->uzman, [
            'termin' => '2026-12-30',
            'oncelik' => 'kritik',
            'sorumlu' => 'Şantiye Şefi',
            'teblig_olustur' => true,
        ], $istek);

        $bildirim->refresh();
        $this->assertSame(RamakKalaBildirimi::STATUS_CONVERTED_TO_DOF, $bildirim->status);
        $this->assertSame($dof->id, $bildirim->dof_id);
        $this->assertSame($this->firma->id, $dof->firma_id);

        $bulgu = SahaBulgusu::find($bildirim->saha_bulgusu_id);
        $this->assertNotNull($bulgu);
        $this->assertSame('qr_ramak_kala', $bulgu->kaynak);
        $this->assertSame($this->firma->id, $bulgu->firma_id);

        $teblig = Teblig::where('source_dof_id', $dof->id)->first();
        $this->assertNotNull($teblig);
        $this->assertSame('SENT', $teblig->status);
        $this->assertSame(64, strlen((string) $teblig->content_hash));
        $this->assertTrue(TebligLogu::where('teblig_id', $teblig->id)->where('event_type', 'SENT')->where('ip_address', '198.51.100.42')->exists());
    }

    public function test_tespit_oneri_defteri_resmi_teblig_gonder_sha256_ve_ip_log_olusturur(): void
    {
        Mail::fake();

        $defter = TespitOneriDefteri::firmaIcin($this->firma);
        $defter->update([
            'maddeler' => [
                [
                    'tespit' => 'Ana elektrik panosu önünde yalıtkan paspas yok.',
                    'oneri' => 'TS EN 61111 standardına uygun izole paspas serilmelidir.',
                    'dayanak' => '6331 Sayılı İSG Kanunu m.8/2',
                    'oncelik' => 'kritik',
                    'hayati_tehlike' => true,
                ],
            ],
        ]);

        Livewire::test(TespitOneriDefteriSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('resmiTebligGonder')
            ->assertNotified('Resmî işveren tebliği gönderildi');

        $teblig = Teblig::where('company_id', $this->firma->id)->latest('id')->first();
        $this->assertNotNull($teblig);
        $this->assertSame('HAYATI_TEHLIKE', $teblig->category);
        $this->assertSame('SENT', $teblig->status);
        $this->assertSame(64, strlen((string) $teblig->content_hash));
        $this->assertNotNull($teblig->sent_at);

        $loglar = TebligLogu::where('teblig_id', $teblig->id)->get();
        $this->assertTrue($loglar->contains('event_type', 'CREATED'));
        $this->assertTrue($loglar->contains('event_type', 'SENT'));
        $sentLog = $loglar->firstWhere('event_type', 'SENT');
        $this->assertNotEmpty($sentLog->ip_address);
        $this->assertNotNull($sentLog->created_at);
    }
}
