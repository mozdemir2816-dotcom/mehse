<?php

namespace App\Filament\Pages\Concerns;

use App\Models\Firma;
use App\Models\YillikPlan as YillikPlanModel;
use Filament\Notifications\Notification;
use Livewire\Attributes\Computed;

/**
 * Ay hücreleri (P/G), sözleşme kilidi ve Yıllık Çalışma Planı satırları: filtre, analiz, düzenleme, taşıma, periyot.
 * Yıllık Planlar sayfasından ayrıştırıldı (M1, 13.12.2026) — kod değişmeden taşındı.
 */
trait YillikCalismaPlaniIslemleri
{
    /** Atanmış uzman (sözleşme başlangıcı) öncesi ay indeksi — bu aylar kilitli. */
    #[Computed]
    public function kilitAyIndeksi(): int
    {
        return $this->firma?->planKilitAyIndeksi($this->yil) ?? 0;
    }

    /*
    |--------------------------------------------------------------------------
    | Ay durum matrisi (Çalışma Planı + Eğitim Planı ortak) — $alan: 'faaliyetler'|'egitimler'
    |--------------------------------------------------------------------------
    */

    public function ayDurumDegistir(string $alan, int $index, int $ayIndex): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $satirlar = $p?->{$alan} ?? [];

        if (! $p || ! isset($satirlar[$index])) {
            return;
        }

        // Atanmış uzman öncesindeki aylar seçilemez.
        if ($ayIndex < $this->kilitAyIndeksi()) {
            Notification::make()
                ->title('Bu ay seçilemez')
                ->body('Firma sözleşme başlangıcından (atanmış uzman tarihi) önceki aylar için plan işaretlenemez.')
                ->warning()
                ->send();

            return;
        }

        $mevcut = $satirlar[$index]['aylar'][$ayIndex] ?? 'bos';
        $siraIndex = array_search($mevcut, self::DURUM_SIRASI, true);
        $yeni = self::DURUM_SIRASI[($siraIndex + 1) % count(self::DURUM_SIRASI)];

        YillikPlanModel::elleDurumYaz($satirlar[$index], $ayIndex, $yeni);
        $p->update([$alan => $satirlar]);
        unset($this->plan, $this->calismaAnalizi, $this->egitimAnalizi);
    }

    /** Çalışma planı tablosundaki P (Planlandı) / G (Gerçekleşti) hücresine tıklama. */
    public function ayHucresiDegistir(string $alan, int $index, int $ayIndex, string $hucre): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $satirlar = $p?->{$alan} ?? [];

        if (! $p || ! isset($satirlar[$index]) || ! in_array($hucre, ['P', 'G'], true)) {
            return;
        }

        if ($ayIndex < $this->kilitAyIndeksi()) {
            Notification::make()
                ->title('Bu ay seçilemez')
                ->body('Firma sözleşme başlangıcından (atanmış uzman tarihi) önceki aylar için plan işaretlenemez.')
                ->warning()
                ->send();

            return;
        }

        YillikPlanModel::elleDurumYaz($satirlar[$index], $ayIndex, YillikPlanModel::hucreDurumu($satirlar[$index]['aylar'][$ayIndex] ?? 'bos', $hucre));
        $p->update([$alan => $satirlar]);
        unset($this->plan, $this->calismaAnalizi, $this->egitimAnalizi);
    }

    /*
    |--------------------------------------------------------------------------
    | Yıllık Çalışma Planı — Analitik, Filtre, Satır Düzenleme & Toplu İşlemler
    |--------------------------------------------------------------------------
    */

    /** @return array<string, mixed> */
    #[Computed]
    public function calismaAnalizi(): array
    {
        $p = $this->plan();

        return $p ? $p->calismaAnalizi() : [
            'satir_sayisi' => 0, 'planlanan_toplam' => 0, 'vadesi_gelen' => 0, 'gerceklesen' => 0,
            'geciken' => 0, 'oran' => null, 'yillik_oran' => null, 'max_aylik' => 1,
            'aylik' => [], 'kategoriler' => [], 'sorumlular' => [],
        ];
    }

    public function calismaAySec(?int $ay): void
    {
        $this->calismaSeciliAy = ($this->calismaSeciliAy === $ay) ? null : $ay;
    }

    public function calismaFiltreTemizle(): void
    {
        $this->calismaFiltre = 'hepsi';
        $this->calismaArama = '';
        $this->calismaAnaKonu = '';
        $this->calismaSorumlu = '';
        $this->calismaSeciliAy = null;
    }

    /**
     * Aktif filtrelere göre Yıllık Çalışma Planı faaliyetlerini orijinal indeksleriyle döndürür.
     *
     * @return array<int, array<string, mixed>>
     */
    public function filtreliCalismaFaaliyetleri(): array
    {
        $p = $this->plan();
        if (! $p) {
            return [];
        }

        $sinir = $p->gecikmeAyIndeksi();
        $buAy = (int) now()->format('n') - 1;
        $ara = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], trim($this->calismaArama)), 'UTF-8');
        $sonuc = [];

        foreach (($p->faaliyetler ?? []) as $i => $f) {
            $aylar = $f['aylar'] ?? array_fill(0, 12, 'bos');

            if ($this->calismaAnaKonu !== '' && trim((string) ($f['ana_konu'] ?? '')) !== $this->calismaAnaKonu) {
                continue;
            }

            if ($this->calismaSorumlu !== '') {
                $sMetin = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], (string) ($f['sorumlu'] ?? '')), 'UTF-8');
                $uygunSorumlu = match ($this->calismaSorumlu) {
                    'İGU' => str_contains($sMetin, 'igu') || str_contains($sMetin, 'uzman'),
                    'İşyeri Hekimi' => str_contains($sMetin, 'hekim'),
                    'İşveren' => str_contains($sMetin, 'işveren'),
                    default => ! str_contains($sMetin, 'igu') && ! str_contains($sMetin, 'uzman') && ! str_contains($sMetin, 'hekim') && ! str_contains($sMetin, 'işveren'),
                };
                if (! $uygunSorumlu) {
                    continue;
                }
            }

            if ($this->calismaSeciliAy !== null && ($aylar[$this->calismaSeciliAy] ?? 'bos') === 'bos') {
                continue;
            }

            if ($this->calismaFiltre !== 'hepsi') {
                $gecikenVar = false;
                $tamamVar = false;
                foreach ($aylar as $ai => $d) {
                    if ($d === 'planlandi' && $ai < $sinir) {
                        $gecikenVar = true;
                    }
                    if ($d === 'tamamlandi') {
                        $tamamVar = true;
                    }
                }
                $uygun = match ($this->calismaFiltre) {
                    'geciken' => $gecikenVar,
                    'bu_ay' => ($aylar[$buAy] ?? 'bos') !== 'bos',
                    'gerceklesen' => $tamamVar,
                    default => true,
                };
                if (! $uygun) {
                    continue;
                }
            }

            if ($ara !== '') {
                $metin = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], implode(' ', [
                    $f['ana_konu'] ?? '', $f['faaliyet'] ?? '', $f['frekans'] ?? '', $f['sorumlu'] ?? '', $f['yasal_gereklilik'] ?? '', $f['kayit_notu'] ?? '',
                ])), 'UTF-8');
                if (! str_contains($metin, $ara)) {
                    continue;
                }
            }

            $sonuc[$i] = $f;
        }

        return $sonuc;
    }

    public function faaliyetDuzenleAc(int $index): void
    {
        abort_if($this->hekimMi(), 403);

        $f = ($this->plan()?->faaliyetler ?? [])[$index] ?? null;
        if (! $f) {
            return;
        }

        $this->duzenlenenSatirIndex = $index;
        $this->duzenleAnaKonu = (string) ($f['ana_konu'] ?? '');
        $this->duzenleFaaliyet = (string) ($f['faaliyet'] ?? '');
        $this->duzenleFrekans = (string) ($f['frekans'] ?? '');
        $this->duzenleSorumlu = (string) ($f['sorumlu'] ?? '');
        $this->duzenleMevzuat = (string) ($f['yasal_gereklilik'] ?? '');
        $this->duzenleKayitNotu = (string) ($f['kayit_notu'] ?? '');
    }

    public function faaliyetDuzenleIptal(): void
    {
        $this->duzenlenenSatirIndex = null;
    }

    public function faaliyetDuzenleKaydet(): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $i = $this->duzenlenenSatirIndex;
        $faaliyetler = $p?->faaliyetler ?? [];

        if (! $p || $i === null || ! isset($faaliyetler[$i]) || blank($this->duzenleFaaliyet)) {
            return;
        }

        $faaliyetler[$i]['ana_konu'] = filled($this->duzenleAnaKonu) ? trim($this->duzenleAnaKonu) : 'DİĞER';
        $faaliyetler[$i]['faaliyet'] = trim($this->duzenleFaaliyet);
        $faaliyetler[$i]['frekans'] = trim($this->duzenleFrekans);
        $faaliyetler[$i]['sorumlu'] = trim($this->duzenleSorumlu);
        $faaliyetler[$i]['yasal_gereklilik'] = trim($this->duzenleMevzuat);
        $faaliyetler[$i]['kayit_notu'] = filled($this->duzenleKayitNotu) ? trim($this->duzenleKayitNotu) : null;
        $faaliyetler[$i]['elle'] = true;

        $p->update(['faaliyetler' => $faaliyetler]);
        $this->duzenlenenSatirIndex = null;
        unset($this->plan, $this->calismaAnalizi);

        Notification::make()->title('Faaliyet satırı güncellendi')->success()->send();
    }

    /** Satırı yukarı (-1) veya aşağı (+1) taşır. */
    public function faaliyetTasi(int $index, int $yon): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $faaliyetler = array_values($p?->faaliyetler ?? []);
        $hedef = $index + $yon;

        if (! $p || ! isset($faaliyetler[$index], $faaliyetler[$hedef])) {
            return;
        }

        [$faaliyetler[$index], $faaliyetler[$hedef]] = [$faaliyetler[$hedef], $faaliyetler[$index]];
        $p->update(['faaliyetler' => $faaliyetler]);
        unset($this->plan, $this->calismaAnalizi);
    }

    /** Tek tıkla bir faaliyetin 12 ayını (Her Ay / 3 Ayda 1 / 6 Ayda 1 / Yıllık / Temizle) dağıtır; mevcut G'leri korur. */
    public function faaliyetPeriyotUygula(int $index, string $periyot): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $faaliyetler = $p?->faaliyetler ?? [];

        if (! $p || ! isset($faaliyetler[$index])) {
            return;
        }

        $kilit = $this->kilitAyIndeksi();
        $hedefAylar = match ($periyot) {
            'her_ay' => range(0, 11),
            'uc_ay' => [2, 5, 8, 11],
            'alti_ay' => [2, 8],
            'yillik' => [5],
            default => [],
        };

        $mevcut = $faaliyetler[$index]['aylar'] ?? array_fill(0, 12, 'bos');
        $yeniAylar = array_fill(0, 12, 'bos');

        $elleAylar = is_array($faaliyetler[$index]['elle_aylar'] ?? null) ? $faaliyetler[$index]['elle_aylar'] : [];
        for ($a = 0; $a < 12; $a++) {
            if (($mevcut[$a] ?? 'bos') === 'tamamlandi') {
                $yeniAylar[$a] = 'tamamlandi';
            } elseif ($a >= $kilit && in_array($a, $hedefAylar, true)) {
                $yeniAylar[$a] = 'planlandi';
                $elleAylar[$a] = true;
            } elseif ($a >= $kilit && ($mevcut[$a] ?? 'bos') !== 'bos') {
                $elleAylar[$a] = true;
            }
        }

        $faaliyetler[$index]['aylar'] = $yeniAylar;
        $faaliyetler[$index]['elle_aylar'] = $elleAylar;
        $p->update(['faaliyetler' => $faaliyetler]);
        unset($this->plan, $this->calismaAnalizi);
    }

    /** Seçili ay sütunundaki tüm Planlandı (P) hücrelerini tek tıkla Gerçekleşti (G) yapar. */
    public function ayiTopluGerceklestir(int $ay): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        if (! $p || $ay < 0 || $ay > 11 || $ay < $this->kilitAyIndeksi()) {
            return;
        }

        $faaliyetler = $p->faaliyetler ?? [];
        $degisen = 0;
        foreach ($faaliyetler as $i => $f) {
            if (($f['aylar'][$ay] ?? 'bos') === 'planlandi') {
                $faaliyetler[$i]['aylar'][$ay] = 'tamamlandi';
                $faaliyetler[$i]['elle_aylar'][$ay] = true;
                $degisen++;
            }
        }

        if ($degisen > 0) {
            $p->update(['faaliyetler' => $faaliyetler]);
            unset($this->plan, $this->calismaAnalizi);
        }

        Notification::make()
            ->title($degisen ? self::AYLAR[$ay].' ayında '.$degisen.' faaliyet Gerçekleşti (G) işaretlendi' : self::AYLAR[$ay].' ayında bekleyen P bulunamadı')
            ->color($degisen ? 'success' : 'info')
            ->send();
    }

    public function faaliyetEkle(): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();

        if (! $p || blank($this->yeniFaaliyet)) {
            return;
        }

        $faaliyetler = $p->faaliyetler ?? [];
        $faaliyetler[] = [
            'ana_konu' => filled($this->yeniAnaKonu) ? $this->yeniAnaKonu : 'DİĞER',
            'faaliyet' => $this->yeniFaaliyet,
            'frekans' => $this->yeniPeriyot,
            'sorumlu' => $this->yeniSorumlu,
            'yasal_gereklilik' => $this->yeniAciklama,
            'aylar' => array_fill(0, 12, 'bos'),
        ];
        $p->update(['faaliyetler' => $faaliyetler]);

        $this->reset('yeniFaaliyet', 'yeniSorumlu', 'yeniAciklama', 'yeniAnaKonu', 'yeniPeriyot');
        unset($this->plan, $this->calismaAnalizi);
    }

    public function faaliyetSil(int $index): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $faaliyetler = $p?->faaliyetler ?? [];

        if (! $p || ! isset($faaliyetler[$index])) {
            return;
        }

        unset($faaliyetler[$index]);
        $p->update(['faaliyetler' => array_values($faaliyetler)]);
        unset($this->plan, $this->calismaAnalizi);
    }
}
