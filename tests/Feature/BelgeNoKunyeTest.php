<?php

namespace Tests\Feature;

use App\Support\BelgeNo;
use Tests\TestCase;

class BelgeNoKunyeTest extends TestCase
{
    public function test_belge_no_bicimi_ve_kararliligi(): void
    {
        $this->assertSame('ITT-2026-0042', BelgeNo::uret('ITT', 2026, 42));
        $this->assertSame('ITT-2026-0042', BelgeNo::uret('ITT', new \DateTime('2026-03-01'), 42));
        $this->assertSame('ITT-2026-0001', BelgeNo::uret('ITT', 2026, null));
    }

    public function test_kunye_partiali_belge_no_ve_revizyonu_basar(): void
    {
        $html = view('pdf.partials.belge-no', ['belgeNo' => 'SHD-2026-0007', 'revizyon' => 3])->render();
        $this->assertStringContainsString('SHD-2026-0007', $html);
        $this->assertStringContainsString('Revizyon:', $html);

        $html2 = view('pdf.partials.belge-no', ['belgeNo' => 'OOL-2026-0001'])->render();
        // Paket 4 (6ebdb3a2): revizyon her belgede basılır, girilmemişse 00
        $this->assertStringContainsString('<strong>Revizyon:</strong> 00', $html2);
    }
}
