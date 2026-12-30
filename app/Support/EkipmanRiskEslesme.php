<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\RiskDegerlendirmesi;
use App\Models\Tehlike;
use Illuminate\Support\Collection;

/**
 * Ekipman envanteri ↔ risk analizi eşleştirmesi.
 * Öncelik ekipmanın kalıcı katalog anahtarındadır (`is_ekipmanlari.tip`): katalog
 * kategorisine ait risk maddeleri değerlendirmede varsa özel ekipman adı farklı
 * yazılmış olsa bile kapsanmış sayılır; katalog bağı yoksa metin eşleşmesine düşer.
 */
class EkipmanRiskEslesme
{
    /** Karşılaştırma için: Türkçe küçük harf, noktalama/işaretler boşluğa, tek boşluk. */
    public static function normalize(?string $metin): string
    {
        $kucuk = mb_strtolower(strtr((string) $metin, ['I' => 'ı', 'İ' => 'i']));
        $temiz = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $kucuk);

        return trim(preg_replace('/\s+/u', ' ', $temiz));
    }

    /**
     * Firmanın envanterinde olup hiçbir risk değerlendirmesinde kapsanmayan ekipmanlar.
     * Hiç risk değerlendirmesi yoksa boş döner (o durum ayrı bir uyarıyla zaten bildirilir).
     *
     * @return Collection<int, IsEkipmani>
     */
    public static function eksikEkipmanlar(Firma $firma): Collection
    {
        $rdler = RiskDegerlendirmesi::query()->where('firma_id', $firma->id)->with('maddeler')->get();

        if ($rdler->isEmpty()) {
            return collect();
        }

        $maddeler = $rdler->flatMap(fn (RiskDegerlendirmesi $rd) => $rd->maddeler);
        $tehlikeIdler = $maddeler->pluck('tehlike_id')->filter()->map(fn ($id) => (int) $id)->flip();
        $metin = EkipmanKatalogu::sade($maddeler
            ->map(fn ($m) => implode(' ', [$m->bolum, $m->faaliyet, $m->tehlike, $m->risk]))
            ->implode(' | '));

        return EkipmanKatalogu::ekipmanlar($firma)
            ->filter(function (IsEkipmani $e) use ($metin, $tehlikeIdler): bool {
                // 1) Kalıcı katalog anahtarı varsa önce bağlı risk kategorilerindeki tehlike ID'lerine bak.
                $katalog = $e->katalogAnahtari();
                if ($katalog !== null) {
                    $tanim = EkipmanKatalogu::tanim($katalog);
                    $kategoriler = $tanim['risk_kategorileri'] ?? [];
                    if ($kategoriler !== [] && $tehlikeIdler->isNotEmpty()) {
                        $eslesenVar = Tehlike::query()
                            ->whereHas('kategori', fn ($q) => $q->whereIn('anahtar', $kategoriler))
                            ->whereIn('id', $tehlikeIdler->keys()->all())
                            ->exists();
                        if ($eslesenVar) {
                            return false;
                        }
                    }

                    // Katalog kontrol formu / kısa adı değerlendirme metninde geçiyorsa da kapsanmıştır.
                    foreach (array_filter([$tanim['kontrol_formu'] ?? null, $katalog]) as $katalogEtiket) {
                        $sadeEtiket = EkipmanKatalogu::sade($katalogEtiket);
                        if (mb_strlen($sadeEtiket) >= 4 && str_contains($metin, $sadeEtiket)) {
                            return false;
                        }
                    }
                }

                // 2) Serbest/özel ad metin eşleşmesi (Türkçe karakter sadeleştirilmiş).
                $ad = EkipmanKatalogu::sade($e->ekipman_adi);

                return $ad !== '' && ! str_contains($metin, $ad);
            })
            ->values();
    }
}
