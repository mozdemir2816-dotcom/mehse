<?php

namespace Tests\Feature;

use App\Models\Firma;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Denetim 07.12.2026 (UX1): firma seçilmemiş sayfalar boş kalmaz, firma listesi düğme olarak sunulur.
 */
class FirmaSecBosEkranTest extends TestCase
{
    use RefreshDatabase;

    public static function sayfalar(): array
    {
        return [
            'dof olustur' => ['/admin/dof'],
            'atama yazilari' => ['/admin/atama-yazilari'],
            'kkd formu' => ['/admin/kkd-formu'],
            'muayene formu' => ['/admin/muayene-formu'],
            'ziyaret programi' => ['/admin/ziyaret-programi'],
        ];
    }

    #[DataProvider('sayfalar')]
    public function test_firma_yokken_yonlendirme_gosterilir(string $url): void
    {
        $this->actingAs(User::factory()->create());

        $this->get($url)->assertOk()->assertSee('Devam etmek için bir firma seçin');
    }

    public function test_firma_varken_firma_dugmesi_listelenir(): void
    {
        $user = User::factory()->create();
        Firma::factory()->create(['user_id' => $user->id, 'unvan' => 'DENEME INSAAT A.S.', 'aktif' => true]);
        $this->actingAs($user);

        $this->get('/admin/ziyaret-programi?firma=999999')->assertOk()->assertSee('mehse-firma-sec-dugme', false)->assertSee('DENEME INSAAT A.S.');
    }
}
