<?php

namespace App\Filament\Pages\Concerns;

use App\Models\Firma;
use App\Support\EgitimIcerikOlusturucu;
use App\Support\IseOzguSenkron;
use App\Support\IsKalemiKutuphanesi;
use App\Support\YillikEgitimPlanlayici;
use App\Support\YillikPlanSablonu;
use Filament\Notifications\Notification;
use Livewire\Attributes\Computed;

/**
 * İşyerinde yapılan iş kalemleri, firmanın eğitim iş grubu ve "yalnız bu firmaya özel" yalıtımı.
 * Yıllık Planlar sayfasından ayrıştırıldı (M1, 13.12.2026) — kod değişmeden taşındı.
 */
trait YillikPlanIsKalemleri
{
    #[Computed]
    public function anaIsKalemiGrubu(): string
    {
        return IsKalemiKutuphanesi::anaGrup(null, $this->firma);
    }

    #[Computed]
    public function isKalemiGruplari(): array
    {
        $gruplar = IsKalemiKutuphanesi::gruplar();
        $ana = $this->anaIsKalemiGrubu;

        if (! isset($gruplar[$ana])) {
            return $gruplar;
        }

        $sirali = [$ana => $gruplar[$ana]];
        foreach ($gruplar as $ad => $kalemler) {
            if ($ad !== $ana) {
                $sirali[$ad] = $kalemler;
            }
        }

        return $sirali;
    }

    /** İşyerinde yapılan bir iş kalemini seç / kaldır. */
    public function isKalemiToggle(string $anahtar): void
    {
        abort_if($this->hekimMi(), 403);

        $tumu = IsKalemiKutuphanesi::tumu();
        if (! $tumu->has($anahtar)) {
            return;
        }

        if ($anahtar === IsKalemiKutuphanesi::SANTIYE_GENEL_ANAHTAR) {
            $this->santiyeGenelOtomatikSecildi = false;
        } elseif ($this->santiyeGenelOtomatikSecildi && ($tumu->get($anahtar)['grup'] ?? null) !== 'İnşaat / Şantiye') {
            // NACE'si inşaat ama gerçek işi fabrika/hizmet olan firmada başka sektör kalemi seçilince
            // otomatik ön-seçili gelen şantiye genel başlığını temizle.
            $this->seciliIsKalemleri = array_values(array_diff($this->seciliIsKalemleri, [IsKalemiKutuphanesi::SANTIYE_GENEL_ANAHTAR]));
            $this->santiyeGenelOtomatikSecildi = false;
        }

        $this->seciliIsKalemleri = in_array($anahtar, $this->seciliIsKalemleri, true)
            ? array_values(array_diff($this->seciliIsKalemleri, [$anahtar]))
            : [...$this->seciliIsKalemleri, $anahtar];
    }

    /**
     * Seçili iş kalemlerini firmanın kaydına (`firmalar.is_kalemleri`) kaydeder ve
     * Yıllık Eğitim Planı 4. Bölümünü yalnız bu iş kalemlerinin makine/ekipman konularıyla kurar.
     * Mevcut tamamlanmış (G) aylar korunur; 4. bölüm saatleri yasal saate göre otomatik dağıtılır.
     */
    public function isKalemleriniPlanaUygula(): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        if (! $p || ! $this->firma) {
            return;
        }

        $tumu = IsKalemiKutuphanesi::tumu();
        $gecerli = array_values(array_unique(array_filter(
            $this->seciliIsKalemleri,
            fn ($a) => is_string($a) && $tumu->has($a),
        )));
        $gecerli = IsKalemiKutuphanesi::santiyeBasliginiEkle($gecerli);
        $this->seciliIsKalemleri = $gecerli;

        $this->firma->update(['is_kalemleri' => $gecerli ?: null]);
        unset($this->firma);

        if ($gecerli === []) {
            Notification::make()
                ->title('Firmanın iş kalemleri temizlendi')
                ->body('Mevcut 4. bölüm satırları korundu; yeni iş kalemi seçip tekrar uygulayabilirsiniz.')
                ->info()
                ->send();

            return;
        }

        // Seçilen iş kalemlerinden biri firmanın NACE ana grubundan farklıysa firmayı otomatik yalıt
        // (diğer aynı NACE'li firmaların şablonlarını etkilemez).
        $naceSektor = EgitimIcerikOlusturucu::naceSektoru($this->firma?->nace_kodu);
        $farkliGrupVar = false;
        if (filled($naceSektor)) {
            $naceAnaGrup = IsKalemiKutuphanesi::anaGrup($naceSektor);
            $farkliGrupVar = collect($gecerli)->contains(fn (string $a) => ($tumu[$a]['grup'] ?? null) !== $naceAnaGrup);
            if ($farkliGrupVar && $this->firma) {
                IseOzguSenkron::firmaOzelKaydet($this->firma, true);
                unset($this->firmaEgitimOzelMi, $this->ayniIsGrubuFirmaSayisi);
            }
        }

        $satirlar = IsKalemiKutuphanesi::planSatirlari($gecerli, $this->kilitAyIndeksi(), $p->egitimler ?? []);
        $yeniPlan = YillikPlanSablonu::iseOzguYerlestir($p->egitimler ?? [], $satirlar);
        $yeniPlan = YillikEgitimPlanlayici::satirlaraUygula($yeniPlan, $this->firma, $this->egitimPlanModu, true);

        $p->update(['egitimler' => $yeniPlan]);
        unset($this->plan);

        Notification::make()
            ->title(count($satirlar).' iş kalemi 4. bölüme uygulandı')
            ->body('Seçili iş kalemleri firmaya kaydedildi; Eğitim Katılım Formu ekip butonları da bu kalemlerden beslenir.'
                .($farkliGrupVar ? ' (NACE dışı iş kalemi seçildiği için firma yalnız kendine özel olarak yalıtıldı.)' : ''))
            ->success()
            ->send();
    }

    #[Computed]
    public function egitimSektorSecenekleri(): array
    {
        return EgitimIcerikOlusturucu::sektorler();
    }

    #[Computed]
    public function ayniIsGrubuFirmaSayisi(): int
    {
        return $this->firma ? IseOzguSenkron::ayniGrubunFirmalari($this->firma)->count() : 0;
    }

    #[Computed]
    public function firmaEgitimOzelMi(): bool
    {
        return IseOzguSenkron::firmaOzelMi($this->firma);
    }

    /** Firmayı "yalnız bu firmaya özel" yalıtımına alır veya tekrar sektör grubuna dahil eder. */
    public function firmaOzelDurumuDegistir(bool $ozel): void
    {
        abort_if($this->hekimMi(), 403);

        if (! $this->firma) {
            return;
        }

        IseOzguSenkron::firmaOzelKaydet($this->firma, $ozel);
        unset($this->firmaEgitimOzelMi, $this->ayniIsGrubuFirmaSayisi);

        Notification::make()
            ->title($ozel ? 'Firma yalnız kendine özel olarak yalıtıldı' : 'Firma tekrar iş grubu eşitlemesine açıldı')
            ->body($ozel
                ? 'Bu firmaya eklenen NACE dışı konular yalnız bu firmada kalır; diğer inşaat/NACE şablonlarını bozmaz ve grup eşitlemede ezilmez.'
                : 'Artık bu firma etkin iş grubundaki firmalarla eşitlenebilir.')
            ->success()
            ->send();
    }
}
