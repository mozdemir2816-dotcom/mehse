<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriTebligleri;
use App\Filament\Pages\IsverenTebligleri;
use App\Filament\Pages\QrBildirimNoktalari;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\QrBildirimNoktasi;
use App\Models\RamakKalaBildirimi;
use App\Models\Teblig;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 6331 İSG 5 Ana Gruplu Sidebar Doğrulama Paketi:
 *  1) Kırık Link Kontrolü (Admin + İşveren panellerindeki tüm görünür rotalar 200 OK)
 *  2) Rozet (Badge) Görünümü (Onay bekleyen Tebliğ kırmızı rozeti + yeni QR Ramak Kala rozeti)
 *  3) Rol Bazlı Gizleme (İşveren & Kısıtlı kullanıcıda boş gruplar gizlenir) + Aktif Grup + Mobil Off-Canvas
 */
class SidebarBesGrupTest extends TestCase
{
    use RefreshDatabase;

    /** Kontrol 1a: Admin paneli tüm 5+2 gruptaki menü linkleri 404/500 vermeden açılır */
    public function test_kirik_link_kontrolu_admin_tum_menu_rotalari_acilir(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip']);
        Firma::factory()->for($sahip)->create(['aktif' => true]);

        $this->actingAs($sahip, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $adminLinkler = collect(Filament::getNavigation())
            ->flatMap(fn ($grup) => $grup->getItems())
            ->map(fn ($item) => ['etiket' => $item->getLabel(), 'url' => $item->getUrl()])
            ->values();

        $this->assertGreaterThanOrEqual(25, $adminLinkler->count());

        foreach ($adminLinkler as $link) {
            $yanit = $this->get($link['url']);
            $this->assertTrue(
                $yanit->isSuccessful(),
                "Kırık veya hatalı admin menü linki: {$link['etiket']} ({$link['url']}) → HTTP {$yanit->getStatusCode()}",
            );
        }
    }

    /** Kontrol 1b: İşveren (/isyeri) paneli tüm görünür menü linkleri 404/500 vermeden açılır ve boş gruplar gizlenir */
    public function test_kirik_link_kontrolu_ve_rol_gizleme_isyeri_paneli(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip']);
        $firma = Firma::factory()->for($sahip)->create(['aktif' => true]);
        $isyeriHesap = IsyeriHesabi::firmaIcin($firma);

        $this->actingAs($isyeriHesap, 'isyeri');
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));

        $nav = collect(Filament::getNavigation());
        $isyeriGruplari = $nav
            ->filter(fn ($g) => $g->getItems()->isNotEmpty())
            ->map(fn ($g) => (string) $g->getLabel())
            ->values()
            ->all();

        $this->assertSame([
            '',
            '1. Firma ve Yasal Kimlik',
            '4. Eğitim ve Sağlık',
            '5. Tebliğ ve Raporlama',
        ], $isyeriGruplari);
        $this->assertNotContains('2. Zorunlu Plan ve Dokümanlar', $isyeriGruplari);
        $this->assertNotContains('3. Saha Denetim ve DÖF', $isyeriGruplari);

        $isyeriLinkler = $nav
            ->flatMap(fn ($grup) => $grup->getItems())
            ->map(fn ($item) => ['etiket' => $item->getLabel(), 'url' => $item->getUrl()])
            ->values();

        $this->assertCount(4, $isyeriLinkler);

        foreach ($isyeriLinkler as $link) {
            $yanit = $this->get($link['url']);
            $this->assertTrue(
                $yanit->isSuccessful(),
                "Kırık veya hatalı işveren menü linki: {$link['etiket']} ({$link['url']}) → HTTP {$yanit->getStatusCode()}",
            );
        }
    }

    /** Kontrol 2a: Admin paneli rozetleri (Onay bekleyen Tebliğ kırmızı rozeti + Yeni QR Ramak Kala rozeti) */
    public function test_rozet_gorunumu_admin_teblig_ve_qr_ramak_kala(): void
    {
        $uzman = User::factory()->create(['rol' => 'sahip']);
        $firma = Firma::factory()->for($uzman)->create(['aktif' => true]);
        $isyeriHesap = IsyeriHesabi::firmaIcin($firma);

        $this->ornekTebligVeQrOlustur($uzman, $firma, $isyeriHesap);

        $this->actingAs($uzman, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->assertSame('2', IsverenTebligleri::getNavigationBadge());
        $this->assertSame('danger', IsverenTebligleri::getNavigationBadgeColor());
        $this->assertSame('3', QrBildirimNoktalari::getNavigationBadge());
        $this->assertSame('warning', QrBildirimNoktalari::getNavigationBadgeColor());

        $adminHtml = $this->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('İşveren Tebliğ Kutusu', $adminHtml);
        $this->assertStringContainsString('QR Ramak Kala Bildirimleri', $adminHtml);
        $this->assertStringContainsString('fi-color-danger', $adminHtml);
    }

    /** Kontrol 2b: İşveren paneli kırmızı onay bekleyen tebliğ rozeti */
    public function test_rozet_gorunumu_isyeri_paneli_teblig_rozeti(): void
    {
        $uzman = User::factory()->create(['rol' => 'sahip']);
        $firma = Firma::factory()->for($uzman)->create(['aktif' => true]);
        $isyeriHesap = IsyeriHesabi::firmaIcin($firma);

        $this->ornekTebligVeQrOlustur($uzman, $firma, $isyeriHesap);

        $this->actingAs($isyeriHesap, 'isyeri');
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));

        $this->assertSame('2', IsyeriTebligleri::getNavigationBadge());
        $this->assertSame('danger', IsyeriTebligleri::getNavigationBadgeColor());

        $isyeriHtml = $this->get('/isyeri')->assertOk()->getContent();
        $this->assertStringContainsString('İşveren Tebliğ Kutusu', $isyeriHtml);
        $this->assertStringContainsString('fi-color-danger', $isyeriHtml);
    }

    /** Kontrol 3: Kısıtlı rolde boş gruplar gizlenir + Aktif grup + Mobil Off-Canvas + Çıkış */
    public function test_kisitli_rol_gizleme_aktif_grup_ve_mobil_off_canvas(): void
    {
        $kisitli = User::factory()->kisitli()->create();
        $kisitli->sayfaYetkileri()->create(['sayfa_anahtari' => 'hizli-saha-bulgusu']);

        $this->actingAs($kisitli, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $gorunenGruplar = collect(Filament::getNavigation())
            ->filter(fn ($g) => $g->getItems()->isNotEmpty())
            ->map(fn ($g) => (string) $g->getLabel())
            ->values()
            ->all();

        $this->assertContains('3. Saha Denetim ve DÖF', $gorunenGruplar);
        $this->assertNotContains('1. Firma ve Yasal Kimlik', $gorunenGruplar);
        $this->assertNotContains('2. Zorunlu Plan ve Dokümanlar', $gorunenGruplar);
        $this->assertNotContains('4. Eğitim ve Sağlık', $gorunenGruplar);

        $tumEtiketler = collect(Filament::getNavigation())
            ->flatMap(fn ($g) => $g->getItems())
            ->map(fn ($i) => $i->getLabel())
            ->all();
        $this->assertNotContains('Kullanıcı Yönetimi', $tumEtiketler);

        // Aktif grup, mobil off-canvas CSS ve güvenli çıkış formu
        $sahip = User::factory()->create(['rol' => 'sahip']);
        $this->actingAs($sahip, 'web');

        $html = $this->get('/admin/tespit-oneri-defteri')->assertOk()->getContent();
        $this->assertStringContainsString('5. Tebliğ ve Raporlama', $html);
        $this->assertStringContainsString('max-width: min(86vw, 280px)', $html);
        $this->assertStringContainsString('aria-label="Çıkış"', $html);
    }

    private function ornekTebligVeQrOlustur(User $uzman, Firma $firma, IsyeriHesabi $isyeriHesap): void
    {
        Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'receiver_user_id' => $isyeriHesap->id,
            'category' => 'HAYATI_TEHLIKE',
            'title' => 'Bekleyen Tebliğ 1',
            'content' => 'İçerik 1',
            'status' => 'SENT',
            'sent_at' => now(),
            'content_hash' => str_repeat('a', 64),
        ]);
        Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'receiver_user_id' => $isyeriHesap->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Bekleyen Tebliğ 2',
            'content' => 'İçerik 2',
            'status' => 'VIEWED',
            'sent_at' => now(),
            'content_hash' => str_repeat('b', 64),
        ]);
        Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'receiver_user_id' => $isyeriHesap->id,
            'category' => 'GENEL',
            'title' => 'Onaylanmış Tebliğ',
            'content' => 'İçerik 3',
            'status' => 'ACKNOWLEDGED',
            'sent_at' => now(),
            'acknowledged_at' => now(),
            'content_hash' => str_repeat('c', 64),
        ]);

        $nokta = QrBildirimNoktasi::create([
            'firma_id' => $firma->id,
            'bolum' => 'Üretim',
            'aktif' => true,
        ]);
        for ($i = 1; $i <= 3; $i++) {
            RamakKalaBildirimi::create([
                'company_id' => $firma->id,
                'qr_noktasi_id' => $nokta->id,
                'bolum' => 'Üretim',
                'bildirim_turu' => 'ramak_kala',
                'aciliyet' => 'yuksek',
                'aciklama' => "Yeni ramak kala #{$i}",
                'status' => RamakKalaBildirimi::STATUS_NEW,
            ]);
        }
        RamakKalaBildirimi::create([
            'company_id' => $firma->id,
            'qr_noktasi_id' => $nokta->id,
            'bolum' => 'Üretim',
            'bildirim_turu' => 'ramak_kala',
            'aciliyet' => 'orta',
            'aciklama' => 'Dönüştürülmüş kayıt',
            'status' => RamakKalaBildirimi::STATUS_CONVERTED_TO_DOF,
        ]);
    }
}
