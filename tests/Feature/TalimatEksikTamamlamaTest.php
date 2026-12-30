<?php

namespace Tests\Feature;

use App\Support\TalimatKutuphanesi;
use Tests\TestCase;

class TalimatEksikTamamlamaTest extends TestCase
{
    /** @return array<string, mixed> */
    private function sablon(string $baslik): array
    {
        $s = collect(TalimatKutuphanesi::hazirSablonlar())->firstWhere('baslik', $baslik);
        $this->assertNotNull($s, $baslik);

        return $s;
    }

    private function metin(array $sablon): string
    {
        return implode("\n", [
            ...($sablon['maddeler'] ?? []),
            ...collect($sablon['bolumler'] ?? [])->flatMap(fn (array $b) => $b['maddeler'] ?? [])->all(),
        ]);
    }

    public function test_her_hazir_talimatta_ariza_kaza_ve_112_adimi_vardir(): void
    {
        $eksik = collect(TalimatKutuphanesi::hazirSablonlar())
            ->reject(fn (array $s) => str_contains($this->metin($s), '112'))
            ->pluck('baslik')->all();

        $this->assertSame([], $eksik);
    }

    public function test_bolumlu_talimatta_acil_bolumu_varsa_yeni_bolum_acilmaz(): void
    {
        $kalip = $this->sablon('KALIP İŞLERİ GÜVENLİ ÇALIŞMA TALİMATI');
        $this->assertCount(16, $kalip['bolumler']);
        $this->assertSame([], $kalip['maddeler'] ?? []);

        $cnc = $this->sablon('CNC MAKİNESİ GÜVENLİ ÇALIŞMA TALİMATI');
        $this->assertSame('ARIZA VEYA KAZA OLURSA', last($cnc['bolumler'])['baslik']);
    }

    public function test_her_makine_talimatinda_yetki_sarti_vardir_ve_kaynak_metin_degismez(): void
    {
        foreach (config('talimat_ekipman') as $kaynak) {
            $this->assertMatchesRegularExpression('/yetki|ehil|eğitim|belge|görevlendir/iu', $this->metin($this->sablon($kaynak['baslik'])), $kaynak['baslik']);
        }

        $this->assertStringNotContainsString('yetkilendirilmiş çalışan', $this->metin(config('talimat_ekipman')[0]));
    }

    public function test_genel_talimatlardaki_hatalar_duzeltildi(): void
    {
        $transpalet = $this->metin($this->sablon('Manuel Transpalet Kullanma Talimatı'));
        $this->assertStringNotContainsString('çekerek veya koşarak', $transpalet);

        $this->assertStringContainsString('insan taşınmaz', $this->metin($this->sablon('Forklift Kullanma Talimatı')));
        $this->assertStringContainsString('en az 15 dakika', $this->metin($this->sablon('Kimyasal Madde Depolama ve Kullanma Talimatı')));
        $this->assertStringContainsString('dokunulmaz', $this->metin($this->sablon('Elektrik Panosunda Çalışma Talimatı')));
        $this->assertStringNotContainsString('İki metre', $this->metin($this->sablon('Yükseklerde Çalışma Talimatı')));
        $this->assertNotContains('Anti-vibrasyon eldiveni', $this->sablon('Hidrolik Pres Makinesi Talimatı')['kkdler']);
        $this->assertNotContains('Bel koruma kemeri (gerekirse)', $this->sablon('Elle Malzeme Taşıma (Manuel Elleçleme) Talimatı')['kkdler']);
        $this->assertStringContainsString('hiçbir durumda kapalı alana girmez', $this->metin($this->sablon('Kapalı Alanda Çalışma Talimatı')));
        $this->assertStringNotContainsString('kenarında durup', $this->metin($this->sablon('Spiral (Avuç İçi) Taşlama Makinesi Talimatı')));
    }
}
