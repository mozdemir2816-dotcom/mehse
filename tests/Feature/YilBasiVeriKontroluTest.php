<?php

namespace Tests\Feature;

use App\Support\YilBasiVeriKontrolu;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Denetim 07.12.2026 (ISG6): yıllık elle güncellenen yasal veriler eskirse uyarı çıkar, rakam tahmin edilmez. */
class YilBasiVeriKontroluTest extends TestCase
{
    public function test_ipc_tutarlari_yil_icinde_guncel_sayilir(): void
    {
        $yil = (int) config('isg.ipc_taban_tutarlar.yil');
        $this->assertFalse(YilBasiVeriKontrolu::ipcEskiMi(Carbon::create($yil, 12, 31)));
    }

    public function test_yeni_yilda_ipc_tutarlari_eski_sayilir_ve_uyari_uretilir(): void
    {
        $yil = (int) config('isg.ipc_taban_tutarlar.yil');
        $bugun = Carbon::create($yil + 1, 1, 5);

        $this->assertTrue(YilBasiVeriKontrolu::ipcEskiMi($bugun));
        $anahtarlar = array_column(YilBasiVeriKontrolu::uyarilar($bugun), 'anahtar');
        $this->assertContains('genel:ipc_tutar_eski:'.($yil + 1), $anahtarlar);
    }

    public function test_bayram_verisi_olmayan_yil_icin_kasimdan_itibaren_uyari_verir(): void
    {
        $this->assertTrue(YilBasiVeriKontrolu::bayramEksikMi(2099));
        $this->assertFalse(YilBasiVeriKontrolu::bayramEksikMi(2027));

        $anahtarlar = array_column(YilBasiVeriKontrolu::uyarilar(Carbon::create(2098, 11, 2)), 'anahtar');
        $this->assertContains('genel:bayram_eksik:2099', $anahtarlar);

        $ekimde = array_column(YilBasiVeriKontrolu::uyarilar(Carbon::create(2098, 10, 20)), 'anahtar');
        $this->assertNotContains('genel:bayram_eksik:2099', $ekimde);
    }

    public function test_ipc_kalemleri_yapilandirmadan_gelir(): void
    {
        $kalemler = config('isg.ipc_taban_tutarlar.kalemler');
        $this->assertCount(9, $kalemler);
        $this->assertSame(113337, $kalemler['Risk Değerlendirmesi Yaptırmama']['tutar']);
    }
}
