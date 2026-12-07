<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Tests\TestCase;

/** M2 (07.12.2026): uygulama saat dilimi İstanbul; gece yarısından sonraki "bugün" doğru gün olmalı. */
class SaatDilimiTest extends TestCase
{
    public function test_uygulama_saat_dilimi_istanbul(): void
    {
        $this->assertSame('Europe/Istanbul', config('app.timezone'));
        $this->assertSame('Europe/Istanbul', now()->getTimezone()->getName());
    }

    public function test_gece_yarisindan_sonra_bugun_dogru_gun_olur(): void
    {
        // İstanbul 01:30 = UTC önceki gün 22:30; eski UTC ayarında "bugün" bir gün geriydi.
        Carbon::setTestNow(Carbon::create(2027, 1, 5, 1, 30, 0, 'Europe/Istanbul'));
        $this->assertSame('2027-01-05', Carbon::today()->toDateString());
        Carbon::setTestNow();
    }
}
