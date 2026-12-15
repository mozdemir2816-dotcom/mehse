<?php

namespace Tests\Feature;

use App\Filament\Pages\KurulToplantisi;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\KurulToplantisi as KurulToplantisiModel;
use App\Models\QrBildirimNoktasi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Notifications\PeriyodikSureHatirlatmaBildirimi;
use App\Notifications\RamakKalaTehlikeBildirimi;
use App\Support\PeriyodikHatirlatmaServisi;
use App\Support\RamakKalaBildirimServisi;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class Faz1TemizlikVeGuvenlikTest extends TestCase
{
    use RefreshDatabase;

    public function test_ramak_kala_bildirim_sends_valid_isyeri_dofler_url_not_404(): void
    {
        Notification::fake();

        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->create(['user_id' => $uzman->id, 'aktif' => true]);
        $isveren = IsyeriHesabi::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Ali İşveren',
            'eposta' => 'ali@testfirma.local',
            'sifre' => 'GucluSifre123!',
            'aktif' => true,
            'ana_hesap' => true,
        ]);

        $nokta = QrBildirimNoktasi::create([
            'firma_id' => $firma->id,
            'bolum' => 'Depo',
            'token' => Str::random(24),
            'aktif' => true,
        ]);

        $bulgu = SahaBulgusu::create([
            'firma_id' => $firma->id,
            'bolum' => 'Depo',
            'uygunsuzluk' => 'Raf sabitleme cıvatası gevşemiş',
            'durum' => 'acik',
        ]);

        RamakKalaBildirimServisi::bildir($bulgu, $nokta, 'ramak_kala', true);

        Notification::assertSentTo($isveren, RamakKalaTehlikeBildirimi::class, function (RamakKalaTehlikeBildirimi $n): bool {
            return str_ends_with($n->hedefUrl, '/isyeri/dofler')
                && ! str_contains($n->hedefUrl, '/isyeri/evraklar');
        });
    }

    public function test_periyodik_hatirlatma_sends_valid_egitim_takibi_url_not_404(): void
    {
        Notification::fake();

        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->create([
            'user_id' => $uzman->id,
            'tehlike_sinifi' => 'cok_tehlikeli',
            'aktif' => true,
        ]);

        // Çok tehlikeli → 1 yıl geçerlilik; bitişe tam 15 gün kalsın
        EgitimKatilim::create([
            'firma_id' => $firma->id,
            'belge_no' => 'EG-TEST-01',
            'belge_tarihi' => now()->subYear()->addDays(15)->toDateString(),
        ]);

        PeriyodikHatirlatmaServisi::calistir();

        Notification::assertSentTo($uzman, PeriyodikSureHatirlatmaBildirimi::class, function (PeriyodikSureHatirlatmaBildirimi $n) use ($firma): bool {
            return str_contains($n->hedefUrl, '/admin/egitim-takibi?firma='.$firma->id)
                && ! str_contains($n->hedefUrl, '/admin/egitim-yenileme-takibi');
        });
    }

    public function test_kurul_karari_tamamlandi_closes_linked_dof_with_audit_fields_and_blocks_cross_tenant(): void
    {
        $uzmanA = User::factory()->create(['name' => 'Uzman A', 'rol' => 'sahip', 'aktif' => true]);
        $uzmanB = User::factory()->create(['name' => 'Uzman B', 'rol' => 'sahip', 'aktif' => true]);

        $firmaA = Firma::factory()->create(['user_id' => $uzmanA->id, 'aktif' => true]);
        $firmaB = Firma::factory()->create(['user_id' => $uzmanB->id, 'aktif' => true]);

        $bulguA = SahaBulgusu::create([
            'firma_id' => $firmaA->id,
            'uygunsuzluk' => 'Pano kapağı açık',
            'durum' => 'acik',
            'employer_proof_photo_path' => 'dof-kanit-ozel/'.$firmaA->id.'/kanit.png',
        ]);

        $bulguB = SahaBulgusu::create([
            'firma_id' => $firmaB->id,
            'uygunsuzluk' => 'Başka firmanın bulgusu',
            'durum' => 'acik',
            'employer_proof_photo_path' => 'dof-kanit-ozel/'.$firmaB->id.'/kanit.png',
        ]);

        $toplanti = KurulToplantisiModel::create([
            'firma_id' => $firmaA->id,
            'toplanti_no' => 1,
            'toplanti_tarihi' => now()->toDateString(),
            'kararlar' => [
                ['id' => 'k1', 'metin' => 'Pano kapağı sabitlensin', 'durum' => 'acik', 'bulgu_id' => $bulguA->id],
                ['id' => 'k2', 'metin' => 'Çapraz kiracı testi', 'durum' => 'acik', 'bulgu_id' => $bulguB->id],
            ],
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($uzmanA, 'web');

        Livewire::test(KurulToplantisi::class, ['firmaId' => $firmaA->id, 'toplantiId' => $toplanti->id])
            ->call('kararDurumGuncelle', 0, 'tamamlandi')
            ->call('kararDurumGuncelle', 1, 'tamamlandi');

        $bulguA->refresh();
        $bulguB->refresh();

        $this->assertTrue($bulguA->kapaliMi());
        $this->assertNotNull($bulguA->closed_at);
        $this->assertSame($uzmanA->id, $bulguA->closed_by);

        // Başka firmanın DÖF'üne dokunulmamış olmalı (IDOR koruması)
        $this->assertSame('acik', $bulguB->durum);
        $this->assertNull($bulguB->closed_at);
    }

    public function test_mehse_notlar_blocks_cross_tenant_firma_id_with_403(): void
    {
        $uzmanA = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $uzmanB = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);

        $firmaA = Firma::factory()->create(['user_id' => $uzmanA->id, 'aktif' => true]);
        $firmaB = Firma::factory()->create(['user_id' => $uzmanB->id, 'aktif' => true]);

        $this->actingAs($uzmanA, 'web')
            ->postJson(route('mehse.notlar.ekle'), [
                'metin' => 'Kendi firmam için not',
                'firma_id' => $firmaA->id,
            ])
            ->assertOk();

        $this->actingAs($uzmanA, 'web')
            ->postJson(route('mehse.notlar.ekle'), [
                'metin' => 'Başka firmanın ID denemesi',
                'firma_id' => $firmaB->id,
            ])
            ->assertForbidden();
    }

    public function test_dead_blade_views_and_stray_console_warn_are_cleaned(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/filament/pages/saha-takvimi.blade.php'));
        $this->assertFileDoesNotExist(resource_path('views/pdf/layouts/kurumsal.blade.php'));
        $this->assertFileDoesNotExist(base_path('TEDBIR-ON-KARSILASTIRMA.md'));

        $krokiBlade = file_get_contents(resource_path('views/filament/pages/acil-durum-krokisi.blade.php'));
        $this->assertStringNotContainsString('console.warn(', (string) $krokiBlade);
    }
}
