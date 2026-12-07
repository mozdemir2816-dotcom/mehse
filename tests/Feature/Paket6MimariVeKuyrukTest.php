<?php

namespace Tests\Feature;

use App\Jobs\FirmaEvrakPaketiHazirlaJob;
use App\Models\Bildirim;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\User;
use App\Support\IsgVerisi;
use App\Support\PdfMedyaOptimize;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class Paket6MimariVeKuyrukTest extends TestCase
{
    use RefreshDatabase;

    public function test_m4_isg_verisi_agir_kataloglari_tembel_yukler_ve_config_isg_hafiflemistir(): void
    {
        IsgVerisi::sifirla();

        // 4 büyük katalog artık config/isg.php monolitinde yer almıyor
        $this->assertNull(config('isg.haftalik_ekipman_kontrol'));
        $this->assertNull(config('isg.talimat'));
        $this->assertNull(config('isg.ceza_teblig'));
        $this->assertNull(config('isg.kroki'));

        // Tembel yükleme ile tüm kataloglara tam erişim sağlanır
        $this->assertNotEmpty(IsgVerisi::al('haftalik_ekipman_kontrol.tipler'));
        $this->assertNotEmpty(IsgVerisi::al('talimat.sablonlar'));
        $this->assertNotEmpty(IsgVerisi::al('ceza_teblig.ipc_maddeleri'));
        $this->assertSame(1400, (int) IsgVerisi::al('kroki.genislik'));

        // Çekirdek config/isg anahtarlarına şeffaf geri düşüş çalışır
        $this->assertNotEmpty(IsgVerisi::al('tehlike_siniflari'));

        // Çalışma zamanı eklemesi (OzelEkipmanTipleri) çalışır ve temizlenebilir
        $oncekiSayi = count(IsgVerisi::al('haftalik_ekipman_kontrol.tipler'));
        IsgVerisi::ekle('haftalik_ekipman_kontrol.tipler', ['ad' => 'Test Özel Makine', 'sorular' => ['Soru 1']]);
        $this->assertCount($oncekiSayi + 1, IsgVerisi::al('haftalik_ekipman_kontrol.tipler'));
        IsgVerisi::sifirla('haftalik_ekipman_kontrol');
        $this->assertCount($oncekiSayi, IsgVerisi::al('haftalik_ekipman_kontrol.tipler'));
    }

    public function test_m3_pdf_medya_optimize_buyuk_gorseli_kucultur_ve_kucuge_dokunmaz(): void
    {
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagejpeg')) {
            $this->markTestSkipped('GD eklentisi etkin değil.');
        }

        $kucukYol = tempnam(sys_get_temp_dir(), 'mehse-kucuk').'.jpg';
        $buyukYol = tempnam(sys_get_temp_dir(), 'mehse-buyuk').'.jpg';

        $imgK = imagecreatetruecolor(200, 150);
        imagejpeg($imgK, $kucukYol, 80);
        imagedestroy($imgK);

        $imgB = imagecreatetruecolor(2400, 1800);
        imagejpeg($imgB, $buyukYol, 95);
        imagedestroy($imgB);

        try {
            // Küçük görsel doğrudan orijinal yolu döner
            $this->assertSame($kucukYol, PdfMedyaOptimize::yol($kucukYol));

            // 2400x1800 büyük görsel ≤1200px hedefe küçültülür
            $optimizeYol = PdfMedyaOptimize::yol($buyukYol, 1200, 78);
            $this->assertNotSame($buyukYol, $optimizeYol);
            $this->assertFileExists($optimizeYol);
            $boyut = getimagesize($optimizeYol);
            $this->assertLessThanOrEqual(1200, $boyut[0]);
            $this->assertLessThanOrEqual(1200, $boyut[1]);
            @unlink($optimizeYol);
        } finally {
            @unlink($kucukYol);
            @unlink($buyukYol);
        }
    }

    public function test_m3_kuyruk_isi_zip_paketi_uretir_bildirim_yazar_ve_imzali_uc_yetki_denetler(): void
    {
        $uzman = User::factory()->create();
        $baskaUzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create(['unvan' => 'Zeta Lojistik A.Ş.']);

        DofRaporu::create([
            'firma_id' => $firma->id,
            'belge_no' => 'MEHSE-DOF-2026-9001',
            'rapor_tarihi' => now()->toDateString(),
            'maddeler' => [
                ['tespit' => 'Test tespiti', 'oncelik' => 'orta', 'oneri' => 'Test önerisi', 'durum' => 'acik'],
            ],
        ]);

        $job = new FirmaEvrakPaketiHazirlaJob($firma->id, $uzman->id, [], true);
        $this->assertInstanceOf(ShouldQueue::class, $job);

        $this->actingAs($uzman);
        $zipYolu = $job->handle();

        $this->assertNotNull($zipYolu);
        $this->assertFileExists($zipYolu);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($zipYolu) === true);
            $this->assertNotFalse($zip->locateName('00_ICINDEKILER_SHA256.txt'));
            $zip->close();

            $bildirim = Bildirim::where('user_id', $uzman->id)
                ->where('anahtar', "paket_hazir:denetim:{$firma->id}")
                ->first();
            $this->assertNotNull($bildirim);
            $this->assertNotEmpty($bildirim->url);

            // Paket sahibi imzalı bağlantıdan indirebilir
            $this->actingAs($uzman)
                ->get($bildirim->url)
                ->assertOk()
                ->assertHeader('Content-Type', 'application/zip');

            // Başka kullanıcı aynı imzalı bağlantıdan 403 alır
            $this->actingAs($baskaUzman)
                ->get($bildirim->url)
                ->assertForbidden();
        } finally {
            @unlink((string) $zipYolu);
        }
    }
}
