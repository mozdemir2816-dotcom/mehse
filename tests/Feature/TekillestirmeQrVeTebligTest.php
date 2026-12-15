<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriEvraklari;
use App\Filament\Pages\IsverenTebligleri;
use App\Filament\Pages\OnBilgilendirmeler;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\QrBildirimNoktasi;
use App\Models\Teblig;
use App\Models\User;
use App\Support\FirmaRiskBildirimQrUretici;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TekillestirmeQrVeTebligTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_risk_bildir_redirects_301_to_unified_bildir_token_and_blocks_invalid_or_deleted(): void
    {
        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->create(['user_id' => $uzman->id, 'aktif' => true]);
        $imza = FirmaRiskBildirimQrUretici::imzaKodu($firma);

        // Yeni poster adresi doğrudan /bildir/{token} üretir
        $posterUrl = FirmaRiskBildirimQrUretici::bildirimAdresi($firma);
        $this->assertStringContainsString('/bildir/', $posterUrl);
        $this->assertStringNotContainsString('/risk-bildir/', $posterUrl);

        $nokta = QrBildirimNoktasi::where('firma_id', $firma->id)->firstOrFail();

        // Eski basılı QR linki 301 ile yeni /bildir/{token}'a yönlenir
        $this->get('/risk-bildir/'.$firma->id.'/'.$imza)
            ->assertStatus(301)
            ->assertRedirect(route('qr.bildir.goster', ['token' => $nokta->token]));

        // Geçersiz imza → 403
        $this->get('/risk-bildir/'.$firma->id.'/00000000000000000000')
            ->assertForbidden();

        // Eski POST /risk-bildir rotası tamamen kapatıldı (405 Method Not Allowed)
        $this->post('/risk-bildir/'.$firma->id.'/'.$imza, [])
            ->assertStatus(405);

        // Silinen firma → 404
        $firma->delete();
        $this->get('/risk-bildir/'.$firma->id.'/'.$imza)
            ->assertNotFound();

        $this->assertFileDoesNotExist(resource_path('views/qr-risk-bildir.blade.php'));
    }

    public function test_legacy_on_bilgilendirmeler_redirects_to_isveren_tebligleri_and_isyeri_dashboard_shows_unified_teblig(): void
    {
        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $firma = Firma::factory()->create(['user_id' => $uzman->id, 'aktif' => true]);
        $isveren = IsyeriHesabi::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Ali İşveren',
            'eposta' => 'ali@tekteblig.local',
            'sifre' => 'GucluSifre123!',
            'aktif' => true,
            'ana_hesap' => true,
        ]);

        // Admin eski /admin/on-bilgilendirmeler adresine girince İşveren Tebliğ Kutusu'na yönlenir
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($uzman, 'web');

        Livewire::test(OnBilgilendirmeler::class)
            ->assertRedirect(IsverenTebligleri::getUrl());

        $this->assertFileDoesNotExist(resource_path('views/filament/pages/on-bilgilendirmeler.blade.php'));

        // İşveren dashboard'unda yeni SHA-256 + IP loglu bekleyen tebliğ kartı görünür
        $teblig = Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'receiver_user_id' => $isveren->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Birleştirilmiş Resmi İSG Tebliği',
            'content' => '6331 sayılı kanun kapsamında resmi tebliğ metni.',
            'status' => 'SENT',
            'sent_at' => now(),
            'content_hash' => hash('sha256', 'birlesik'),
        ]);

        auth('web')->logout();
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));
        $this->actingAs($isveren, 'isyeri');

        Livewire::test(IsyeriEvraklari::class)
            ->assertSee('Onayınızı Bekleyen Resmi İSG Tebliğleri')
            ->assertSee($teblig->teblig_no)
            ->assertSee('Birleştirilmiş Resmi İSG Tebliği')
            ->assertSee('Tebliğ Kutusuna Git');
    }
}
