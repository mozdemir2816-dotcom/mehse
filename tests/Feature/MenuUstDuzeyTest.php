<?php

namespace Tests\Feature;

use App\Filament\Pages\Ayarlar;
use App\Filament\Pages\HizliSahaBulgusu;
use App\Filament\Pages\KontrolMerkezi;
use App\Filament\Pages\Profilim;
use App\Filament\Pages\SahaEkrani;
use App\Models\User;
use App\Support\SayfaAileleri;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Saha üst düzey menü girişi; Saha Ekranı Ayarlar'ın, Profilim Kontrol Merkezi'nin alt sayfası (30.10.2026). */
class MenuUstDuzeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_sade_menu_ust_duzey_ve_dort_grup(): void
    {
        $this->actingAs(User::factory()->create(['rol' => 'sahip']));

        $menu = collect(Filament::getNavigation());

        // 08.12.2026 6331 5 ana grup + sabit üst özet + sistem menüsü.
        $gorunen = $menu->filter(fn ($g) => $g->getItems()->isNotEmpty())
            ->mapWithKeys(fn ($g) => [(string) $g->getLabel() => $g->getItems()->map(fn ($i) => $i->getLabel())->values()->all()])->all();
        $this->assertSame([
            '',
            '1. Firma ve Yasal Kimlik',
            '2. Zorunlu Plan ve Dokümanlar',
            '3. Saha Denetim ve DÖF',
            '4. Eğitim ve Sağlık',
            '5. Tebliğ ve Raporlama',
            'Sistem',
        ], array_keys($gorunen));
        $this->assertSame(['Ana Sayfa', 'Kontrol Merkezi'], $gorunen['']);
        $this->assertSame(['Firma Bilgileri', 'Çalışan Listesi', 'Kurul & Temsilci Atamaları', 'İSG-KATİP Sözleşmeleri', 'İSG Profesyonelleri', 'Dış Paydaş'], $gorunen['1. Firma ve Yasal Kimlik']);
        $this->assertSame(['Risk Değerlendirmesi', 'ADEP (Acil Durum Planı)', 'Acil Durum Ekipleri', 'Yıllık Çalışma & Eğitim Planları', 'HAP (Hastane Afet Planı)'], $gorunen['2. Zorunlu Plan ve Dokümanlar']);
        $this->assertSame(['Saha Gözlem & DÖF', 'QR Ramak Kala Bildirimleri', 'Ekipman Periyodik Kontrolleri', 'İş İzinleri', 'Ziyaret Planlama', 'KKD & Zimmet Takibi'], $gorunen['3. Saha Denetim ve DÖF']);
        $this->assertSame(['İSG Eğitimleri & Sınavlar', 'İşe Giriş & Periyodik Muayeneler'], $gorunen['4. Eğitim ve Sağlık']);
        $this->assertSame(['İşveren Tebliğ Kutusu', 'Tespit & Öneri Kayıtları', 'Kaza / Ramak Kala Arşivi', 'Denetim Klasörü (PDF)'], $gorunen['5. Tebliğ ve Raporlama']);
        $this->assertSame(['Ayarlar', 'Kullanıcı Yönetimi', 'Profil & Kaşe/İmza', 'Abonelik & Fatura', 'OSGB Cari & Tahsilat', 'Pazarlama & Talepler', 'Araçlar'], $gorunen['Sistem']);

        $this->assertTrue(HizliSahaBulgusu::shouldRegisterNavigation());
        $this->assertFalse(SahaEkrani::shouldRegisterNavigation());
        $this->assertTrue(Profilim::shouldRegisterNavigation());
    }

    public function test_saha_ekrani_saha_sekmesinde_profilim_ayri_menude(): void
    {
        $this->actingAs(User::factory()->create(['rol' => 'sahip']));

        $saha = SayfaAileleri::sekmeGruplari([SahaEkrani::class]);
        $this->assertSame('saha', $saha['aile']);
        $this->assertSame('Saha Bulguları & Denetim', collect($saha['ust'])->firstWhere('aktif', true)['etiket']);
        $this->assertContains('Saha Ekranı', array_column($saha['alt'], 'etiket'));

        $this->assertNull(SayfaAileleri::sekmeGruplari([Profilim::class]));

        foreach ([SahaEkrani::class, Profilim::class, Ayarlar::class, KontrolMerkezi::class] as $sayfa) {
            $this->get($sayfa::getUrl())->assertSuccessful();
        }
    }

    public function test_kontrol_merkezi_yetkisi_olmayan_kullanici_profilimi_menude_gorur(): void
    {
        $kisitli = User::factory()->create(['rol' => 'uye']);
        $kisitli->sayfaYetkileri()->create(['sayfa_anahtari' => 'profilim']);
        $this->actingAs($kisitli);

        $this->assertFalse(KontrolMerkezi::canAccess());
        $this->assertTrue(Profilim::shouldRegisterNavigation());
    }
}
