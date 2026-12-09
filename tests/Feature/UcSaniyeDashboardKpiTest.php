<?php

namespace Tests\Feature;

use App\Filament\Widgets\HosGeldinWidget;
use App\Models\Firma;
use App\Models\QrBildirimNoktasi;
use App\Models\RamakKalaBildirimi;
use App\Models\SahaBulgusu;
use App\Models\Teblig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class UcSaniyeDashboardKpiTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_four_tenant_isolated_kpi_cards(): void
    {
        $uzmanA = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $uzmanB = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);

        $firmaA = Firma::factory()->create(['user_id' => $uzmanA->id, 'aktif' => true]);
        $firmaB = Firma::factory()->create(['user_id' => $uzmanB->id, 'aktif' => true]);

        // Uzman A: 2 açık DÖF (1 gecikmiş), 1 hayati tebliğ (SENT), 1 yeni QR ramak kala
        SahaBulgusu::create([
            'firma_id' => $firmaA->id,
            'bolum' => 'Üretim',
            'uygunsuzluk' => 'Koruyucu kapak eksik',
            'durum' => 'acik',
            'oncelik' => 'yuksek',
            'termin' => now()->subDays(2)->toDateString(),
        ]);
        SahaBulgusu::create([
            'firma_id' => $firmaA->id,
            'bolum' => 'Depo',
            'uygunsuzluk' => 'Yol çizgisi silinmiş',
            'durum' => 'devam_ediyor',
            'oncelik' => 'orta',
            'termin' => now()->addDays(10)->toDateString(),
        ]);

        Teblig::create([
            'company_id' => $firmaA->id,
            'sender_user_id' => $uzmanA->id,
            'receiver_user_id' => $uzmanA->id,
            'category' => 'HAYATI_TEHLIKE',
            'title' => 'Yüksekte Çalışma Acil Uyarı',
            'content' => 'İskele korkuluğu eksik.',
            'status' => 'SENT',
            'sent_at' => now(),
            'content_hash' => hash('sha256', 'test-a'),
        ]);

        $qrA = QrBildirimNoktasi::create([
            'firma_id' => $firmaA->id,
            'bolum' => 'Atölye',
            'token' => Str::random(32),
            'aktif' => true,
        ]);
        RamakKalaBildirimi::create([
            'company_id' => $firmaA->id,
            'qr_nokta_id' => $qrA->id,
            'bolum' => 'Atölye',
            'bildirim_turu' => 'ramak_kala',
            'aciklama' => 'Yağ sızıntısı fark edildi',
            'status' => RamakKalaBildirimi::STATUS_NEW,
        ]);

        // Uzman B (başka tenant — Uzman A'nın sayaçlarına kesinlikle yansımamalı)
        for ($i = 0; $i < 4; $i++) {
            SahaBulgusu::create([
                'firma_id' => $firmaB->id,
                'bolum' => 'B-Saha',
                'uygunsuzluk' => "Diğer tenant bulgu {$i}",
                'durum' => 'acik',
                'oncelik' => 'yuksek',
                'termin' => now()->subDays(5)->toDateString(),
            ]);
        }
        Teblig::create([
            'company_id' => $firmaB->id,
            'sender_user_id' => $uzmanB->id,
            'receiver_user_id' => $uzmanB->id,
            'category' => 'DOF_EKSIKLIK',
            'title' => 'Diğer Tenant Tebliğ',
            'content' => 'İçerik',
            'status' => 'SENT',
            'sent_at' => now(),
            'content_hash' => hash('sha256', 'test-b'),
        ]);
        $qrB = QrBildirimNoktasi::create([
            'firma_id' => $firmaB->id,
            'bolum' => 'B-Depo',
            'token' => Str::random(32),
            'aktif' => true,
        ]);
        RamakKalaBildirimi::create([
            'company_id' => $firmaB->id,
            'qr_nokta_id' => $qrB->id,
            'bolum' => 'B-Depo',
            'bildirim_turu' => 'tehlikeli_durum',
            'aciklama' => 'Başka firmanın bildirimi',
            'status' => RamakKalaBildirimi::STATUS_NEW,
        ]);

        $this->actingAs($uzmanA);

        Livewire::test(HosGeldinWidget::class)
            ->assertSee('Acil / Süresi Geçenler')
            ->assertSee("Açık DÖF'ler")
            ->assertSee('1 termini geçmiş')
            ->assertSee('Onay Bekleyen Tebliğler')
            ->assertSee('1 hayati tehlike')
            ->assertSee('Yeni QR Ramak Kala')
            ->assertSee("DÖF'e dönüştürün")
            ->assertDontSee('5 termini geçmiş');

        // Tam sayfa /admin yanıtını da doğrula
        $this->get('/admin')
            ->assertOk()
            ->assertSee('data-kpi="acil_suresi_gecen"', false)
            ->assertSee('data-kpi="acik_dof"', false)
            ->assertSee('data-kpi="bekleyen_teblig"', false)
            ->assertSee('data-kpi="yeni_qr_ramak_kala"', false);
    }
}
