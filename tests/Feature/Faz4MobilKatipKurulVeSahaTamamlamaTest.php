<?php

namespace Tests\Feature;

use App\Filament\Pages\IsgKatipSozlesmeleri;
use App\Filament\Pages\QrBildirimNoktalari;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsgKatipSozlesmesi;
use App\Models\IsIzinFormu;
use App\Models\MuayeneFormu;
use App\Models\OrtamOlcumu;
use App\Models\QrBildirimNoktasi;
use App\Models\Taseron;
use App\Models\User;
use App\Support\CalisanIsgDurumu;
use App\Support\MevzuatYukumlulukMotoru;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class Faz4MobilKatipKurulVeSahaTamamlamaTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Faz 4 Saha Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 35,
        ]);
    }

    public function test_mobil_menu_kapatma_butonu_ve_breadcrumb_temizligi_bulunur(): void
    {
        $menuHtml = view('filament.components.menu-arama')->render();
        $this->assertStringContainsString('mehse-mobil-menu-kapat', $menuHtml);
        $this->assertStringContainsString('$store.sidebar.close()', $menuHtml);
        $this->assertStringContainsString('.fi-sidebar-close-overlay', $menuHtml);

        $asistanHtml = view('filament.components.yuzen-isg-asistan')->render();
        $this->assertStringContainsString('@media (max-width: 639px)', $asistanHtml);
    }

    public function test_isg_katip_180_saat_kapasite_asimi_ve_yasal_asgari_dakika_hesabi(): void
    {
        $this->assertSame(2400, IsgKatipSozlesmeleri::dakikaCoz('2400 dk'));
        $this->assertSame(10800, IsgKatipSozlesmeleri::dakikaCoz('180 saat'));

        // Çok tehlikeli 35 çalışan → İGU asgari 35 * 40 = 1400 dk
        IsgKatipSozlesmesi::create([
            'user_id' => $this->uzman->id,
            'firma_id' => $this->firma->id,
            'katip_sozlesme_id' => 'KTP-1',
            'kisi_tc' => '11111111110',
            'kisi_ad' => 'Ahmet İGU',
            'sertifika_tipi' => 'A Sınıfı İş Güvenliği Uzmanı',
            'hizmet_alan_unvan' => $this->firma->unvan,
            'hizmet_alan_calisan_sayisi' => 35,
            'hizmet_alan_tehlike_sinifi' => 'Çok Tehlikeli',
            'calisma_suresi' => '1000 dk', // 1400 dk'dan eksik!
            'statu' => 'Sözleşme Devam Ediyor',
        ]);

        IsgKatipSozlesmesi::create([
            'user_id' => $this->uzman->id,
            'firma_id' => $this->firma->id,
            'katip_sozlesme_id' => 'KTP-2',
            'kisi_tc' => '11111111110',
            'kisi_ad' => 'Ahmet İGU',
            'sertifika_tipi' => 'A Sınıfı İş Güvenliği Uzmanı',
            'hizmet_alan_unvan' => 'Diğer Dev Tesis A.Ş.',
            'hizmet_alan_calisan_sayisi' => 250,
            'hizmet_alan_tehlike_sinifi' => 'Çok Tehlikeli',
            'calisma_suresi' => '10000 dk', // Toplam 11.000 dk > 10.800 dk (180 saat)
            'statu' => 'Sözleşme Devam Ediyor',
        ]);

        $sayfa = Livewire::test(IsgKatipSozlesmeleri::class);
        $ozet = $sayfa->instance()->kisiler->get('11111111110');

        $this->assertSame(11000, $ozet['toplam_dk']);
        $this->assertTrue($ozet['kapasite_asimi']);
        $this->assertSame(1, $ozet['eksik_sure']);
        $sayfa->assertSee('180 sa (10.800 dk) Kapasite Aşımı!');
    }

    public function test_tam_sureli_hekim_dsp_muafiyeti_ve_alt_isveren_6_ay_ortak_kurul_hesabi(): void
    {
        // Tam süreli hekim varken DSP zorunlu olmaz (6331 m.6/1-a)
        $this->firma->update(['tam_sureli_hekim' => true]);
        $yuk1 = collect(MevzuatYukumlulukMotoru::hesapla($this->firma->fresh())['yukumlulukler'])->keyBy('no');
        $this->assertSame('muaf', $yuk1[3]['durum']);

        // Firma 35 kişi + 6 aydan uzun (12 ay) 20 çalışanlı alt işveren = 55 kişi → İSG Kurulu ZORUNLU (6331 m.22/2)
        $taseron = Taseron::create([
            'firma_id' => $this->firma->id,
            'tur' => 'alt_isveren',
            'unvan' => 'Sürekli Alt İşveren Ltd.',
            'sozlesme_baslangic' => now()->subMonth(),
            'sozlesme_bitis' => now()->addMonths(11),
            'aktif' => true,
        ]);
        for ($i = 1; $i <= 20; $i++) {
            $taseron->calisanlar()->create(['ad_soyad' => "Alt İşveren Çalışan {$i}", 'aktif' => true]);
        }

        $yuk2 = collect(MevzuatYukumlulukMotoru::hesapla($this->firma->fresh())['yukumlulukler'])->keyBy('no');
        $this->assertNotSame('muaf', $yuk2[10]['durum']);
        $this->assertStringContainsString('Zorunlu (50+ çalışan)', $yuk2[10]['gereklilik']);
    }

    public function test_qr_ramak_kala_a4_duvar_afisi_pdf_indirilir_ve_yetkisize_403_doner(): void
    {
        $nokta = QrBildirimNoktasi::create([
            'firma_id' => $this->firma->id,
            'bolum' => 'Kaynak Atölyesi',
            'aciklama' => 'Giriş kapısı yanı',
            'token' => Str::random(24),
            'aktif' => true,
        ]);

        $yanit = $this->get(route('mehse.qr-bildirim.afis', $nokta));
        $yanit->assertOk();
        $this->assertStringStartsWith('%PDF', $yanit->getContent());

        // Livewire sayfasından da A4 afiş indirilir
        Livewire::test(QrBildirimNoktalari::class)
            ->set('firmaId', $this->firma->id)
            ->call('afisPdfIndir', $nokta->id)
            ->assertFileDownloaded();

        // Başka uzman 403 alır
        $baskaUzman = User::factory()->kisitli()->create();
        $this->actingAs($baskaUzman)
            ->get(route('mehse.qr-bildirim.afis', $nokta))
            ->assertForbidden();
    }

    public function test_calisan_ozel_politika_6_aylik_muayene_ve_ortam_ptw_pdf_alanlari(): void
    {
        // Az tehlikeli (normalde 5 yıl) firmada gebe çalışanın 8 ay önceki muayenesi 6 aylık kural nedeniyle GECİKMİŞ sayılır
        $azFirma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'az_tehlikeli']);
        $calisan = Calisan::factory()->for($azFirma)->create([
            'ad_soyad' => 'Zeynep Özel',
            'ozel_durum' => 'Gebe çalışan',
            'aktif' => true,
        ]);
        MuayeneFormu::create([
            'firma_id' => $azFirma->id,
            'calisan_id' => $calisan->id,
            'calisan_ad_soyad' => 'Zeynep Özel',
            'muayene_turu' => 'periyodik',
            'muayene_tarihi' => now()->subMonths(8),
            'sonuc_kanaati' => 'uygun',
        ]);

        $kayit = CalisanIsgDurumu::sorgu(Calisan::query()->whereKey($calisan->id))->with('firma')->firstOrFail();
        $rozetler = collect(CalisanIsgDurumu::rozetler($kayit));
        $muayeneRozet = $rozetler->first(fn ($r) => str_contains($r['etiket'], 'Muayene'));
        $this->assertSame('Muayene Gecikmiş', $muayeneRozet['etiket']);
        $this->assertStringContainsString('6 ay', $muayeneRozet['ipucu']);

        // Ortam ölçümü PDF'inde belirsizlik (±) ve çalışan adı basılır
        $olcum = OrtamOlcumu::create([
            'firma_id' => $this->firma->id,
            'olcumler' => [[
                'parametre' => 'Kişisel Gürültü Maruziyeti',
                'grup' => 'Fiziksel',
                'bolge' => 'Pres Hattı',
                'calisan_ad' => 'Hasan Operatör',
                'olculen_deger' => '83.5',
                'belirsizlik' => '1.2',
                'sinir_deger' => '85',
                'birim' => 'dB(A)',
                'sonuc' => 'uygun',
            ]],
        ]);
        $ortamHtml = view('pdf.ortam-olcumleri', [
            'firma' => $this->firma,
            'olcum' => $olcum,
            'sonuclar' => config('isg.ortam_olcum.sonuclar', []),
        ])->render();
        $this->assertStringContainsString('Hasan Operatör', $ortamHtml);
        $this->assertStringContainsString('± 1.2', $ortamHtml);

        // PTW PDF'inde yangın gözcüsü, 30 dk gözetim ve kapalı alan gözcüsü basılır
        $ptw = IsIzinFormu::create([
            'firma_id' => $this->firma->id,
            'izin_no' => 'PTW-2026-88',
            'calisma_alani' => 'Kazan Dairesi',
            'is_detayi' => 'Boru kaynak işi',
            'izin_turleri' => ['sicak_is', 'kapali_alan'],
            'durum' => 'onaylandi',
            'kontroller' => [
                '_olcum' => [
                    'yangin_gozcusu' => 'Kemal Gözcü',
                    'yangin_gozetim_dk' => '30',
                    'alan_gozcusu' => 'Murat Kapalı Alan',
                    'periyodik_gaz' => '10:00 O2:20.9 LEL:0 | 12:00 O2:20.8 LEL:0',
                ],
            ],
        ]);
        $ptwHtml = view('pdf.is-izin-formu', [
            'firma' => $this->firma,
            'form' => $ptw,
        ])->render();
        $this->assertStringContainsString('Kemal Gözcü', $ptwHtml);
        $this->assertStringContainsString('30 dk', $ptwHtml);
        $this->assertStringContainsString('Murat Kapalı Alan', $ptwHtml);
    }
}
