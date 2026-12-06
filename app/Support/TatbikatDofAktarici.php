<?php

namespace App\Support;

use App\Models\SahaBulgusu;
use App\Models\TatbikatTutanagi;

/**
 * Tatbikat Tutanağı'nda tespit edilen eksiklik ve DÖF önerilerini
 * Saha Bulgu & DÖF Takip Havuzu'na aktarır (KararDofAktarici ile aynı desen).
 * Aktarılan her satırda `bulgu_id` / kaynak anahtarı saklanır; mükerrer aktarım önlenir.
 */
class TatbikatDofAktarici
{
    public static function dofSatiriAktar(TatbikatTutanagi $tutanak, int $index): ?SahaBulgusu
    {
        $satirlar = $tutanak->dof_onerileri ?? [];
        $satir = $satirlar[$index] ?? null;
        $faaliyet = is_array($satir) ? trim((string) ($satir['faaliyet'] ?? ($satir['aksiyon'] ?? ''))) : '';

        if ($faaliyet === '') {
            return null;
        }

        $mevcut = filled($satir['bulgu_id'] ?? null)
            ? SahaBulgusu::find($satir['bulgu_id'])
            : SahaBulgusu::query()
                ->where('kaynak_tablo', $tutanak->getTable())
                ->where('kaynak_kayit_id', $tutanak->getKey())
                ->where('kaynak_sira', $index)
                ->first();

        if ($mevcut) {
            if (empty($satir['bulgu_id'])) {
                $satirlar[$index]['bulgu_id'] = $mevcut->id;
                $tutanak->update(['dof_onerileri' => $satirlar]);
            }

            return $mevcut;
        }

        $termin = $satir['tarih'] ?? ($satir['termin'] ?? null);

        $bulgu = SahaBulgusu::create([
            'firma_id' => $tutanak->firma_id,
            'kaynak_tablo' => $tutanak->getTable(),
            'kaynak_kayit_id' => $tutanak->getKey(),
            'kaynak_sira' => $index,
            'kategori' => 'Acil Durum Tatbikatı',
            'bolum' => $tutanak->senaryoEtiketi(),
            'uygunsuzluk' => $faaliyet,
            'aksiyon' => $faaliyet,
            'yasal_gerekce' => 'İşyerlerinde Acil Durumlar Hk. Yönetmelik Md.13 — tatbikat sonrası düzeltici ve önleyici faaliyet',
            'sorumlu' => filled($satir['sorumlu'] ?? null) ? trim((string) $satir['sorumlu']) : null,
            'termin' => filled($termin) ? $termin : now()->addDays(30)->toDateString(),
            'durum' => 'acik',
            'kaydeden' => auth()->user()?->name,
        ]);

        $satirlar[$index]['bulgu_id'] = $bulgu->id;
        $tutanak->update(['dof_onerileri' => $satirlar]);

        return $bulgu;
    }

    public static function eksiklikAktar(TatbikatTutanagi $tutanak, int $index): ?SahaBulgusu
    {
        $satirlar = $tutanak->eksiklikler ?? [];
        $ham = $satirlar[$index] ?? null;
        $metin = is_string($ham)
            ? trim($ham)
            : (is_array($ham) ? trim((string) ($ham['aciklama'] ?? ($ham['metin'] ?? ''))) : '');

        if ($metin === '') {
            return null;
        }

        $sira = 1000 + $index;
        $mevcut = SahaBulgusu::query()
            ->where('kaynak_tablo', $tutanak->getTable())
            ->where('kaynak_kayit_id', $tutanak->getKey())
            ->where('kaynak_sira', $sira)
            ->first();

        if ($mevcut) {
            return $mevcut;
        }

        return SahaBulgusu::create([
            'firma_id' => $tutanak->firma_id,
            'kaynak_tablo' => $tutanak->getTable(),
            'kaynak_kayit_id' => $tutanak->getKey(),
            'kaynak_sira' => $sira,
            'kategori' => 'Acil Durum Tatbikatı',
            'bolum' => $tutanak->senaryoEtiketi(),
            'uygunsuzluk' => $metin,
            'aksiyon' => 'Tatbikat eksikliğinin giderilmesi ve doğrulama kontrolü',
            'yasal_gerekce' => 'İşyerlerinde Acil Durumlar Hk. Yönetmelik Md.13 — tatbikat eksikliklerinin giderilmesi',
            'sorumlu' => $tutanak->isverenAdi(),
            'termin' => now()->addDays(30)->toDateString(),
            'durum' => 'acik',
            'kaydeden' => auth()->user()?->name,
        ]);
    }

    /** @return array{eklenen: int, mevcut: int} */
    public static function tumunuAktar(TatbikatTutanagi $tutanak): array
    {
        $eklenen = 0;
        $mevcut = 0;

        foreach (($tutanak->dof_onerileri ?? []) as $i => $d) {
            $faaliyet = is_array($d) ? trim((string) ($d['faaliyet'] ?? ($d['aksiyon'] ?? ''))) : '';
            if ($faaliyet === '') {
                continue;
            }
            $zatenVar = filled($d['bulgu_id'] ?? null) && SahaBulgusu::whereKey($d['bulgu_id'])->exists();
            if ($zatenVar) {
                $mevcut++;
                continue;
            }
            if (self::dofSatiriAktar($tutanak->fresh(), $i)) {
                $eklenen++;
            }
        }

        if ($eklenen === 0 && $mevcut === 0) {
            foreach (($tutanak->eksiklikler ?? []) as $i => $e) {
                $metin = is_string($e) ? trim($e) : (is_array($e) ? trim((string) ($e['aciklama'] ?? '')) : '');
                if ($metin === '') {
                    continue;
                }
                $zatenVar = SahaBulgusu::query()
                    ->where('kaynak_tablo', $tutanak->getTable())
                    ->where('kaynak_kayit_id', $tutanak->getKey())
                    ->where('kaynak_sira', 1000 + $i)
                    ->exists();
                if ($zatenVar) {
                    $mevcut++;
                    continue;
                }
                if (self::eksiklikAktar($tutanak->fresh(), $i)) {
                    $eklenen++;
                }
            }
        }

        return ['eklenen' => $eklenen, 'mevcut' => $mevcut];
    }
}
