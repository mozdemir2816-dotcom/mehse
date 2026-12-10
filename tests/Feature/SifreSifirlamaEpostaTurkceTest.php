<?php

namespace Tests\Feature;

use Filament\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\AnonymousNotifiable;
use Tests\TestCase;

class SifreSifirlamaEpostaTurkceTest extends TestCase
{
    public function test_sifre_sifirlama_epostasi_turkce_uretilir(): void
    {
        app()->setLocale('tr');

        $bildirim = new ResetPassword('ornek-token');
        $bildirim->url = 'https://mehse.com/admin/password-reset/reset?token=x';

        $mesaj = $bildirim->toMail(new AnonymousNotifiable);
        $html = (string) $mesaj->render();

        $this->assertSame('Şifre Sıfırlama', $mesaj->subject);
        $this->assertSame('Şifremi Sıfırla', $mesaj->actionText);
        $this->assertStringContainsString('Merhaba,', $html);
        $this->assertStringContainsString('Saygılarımızla,', $html);
        $this->assertStringContainsString('dakika boyunca geçerlidir', $html);
        $this->assertStringContainsString('düğmesi çalışmazsa', $html);
        $this->assertStringNotContainsString('Hello!', $html);
        $this->assertStringNotContainsString('Regards', $html);
        $this->assertStringNotContainsString('trouble clicking', $html);
    }
}
