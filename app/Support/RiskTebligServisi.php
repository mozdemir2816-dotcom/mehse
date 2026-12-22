<?php

namespace App\Support;

use App\Models\RiskDegerlendirmesi;
use App\Models\RiskMaddesi;
use App\Models\Teblig;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Risk Değerlendirmesinden (tam rapor veya seçili yüksek/kritik maddelerden)
 * hukuki ispatlı resmi İşveren Tebliği (SHA-256 + IP/UA log + bildirimler) üretir.
 */
class RiskTebligServisi
{
    /**
     * @param  Collection<int, RiskMaddesi>|null  $maddeler  null ise tüm değerlendirme (yüksek/kritik maddeler öne çıkarılarak) tebliğ edilir
     */
    public static function gonder(
        RiskDegerlendirmesi $rd,
        User $gonderen,
        ?Collection $maddeler = null,
        ?Request $request = null,
    ): Teblig {
        if ($gonderen->hekimMi()) {
            throw new AuthorizationException('İşyeri Hekimi risk değerlendirmesi tebliği gönderemez.');
        }

        $rd->loadMissing('firma', 'maddeler');
        $firma = $rd->firma;
        if (! $firma) {
            throw new \LogicException('Risk değerlendirmesine bağlı firma bulunamadı.');
        }

        $secilenMaddeler = $maddeler !== null ? $maddeler->values() : $rd->maddeler->values();
        $kritikVar = $secilenMaddeler->contains(fn (RiskMaddesi $m) => in_array($m->duzeyKisa(), ['ÇY', 'KR'], true));
        $yuksekVar = $secilenMaddeler->contains(fn (RiskMaddesi $m) => $m->duzeyKisa() === 'YK');

        $kategori = $kritikVar ? 'HAYATI_TEHLIKE' : 'DOF_EKSIKLIK';
        $terminGun = $kritikVar ? 3 : ($yuksekVar ? 14 : 30);

        $belgeNo = $rd->belge_no ?: ('RD-'.$rd->id);
        $revNo = filled($rd->revizyon_no) ? 'v'.$rd->revizyon_no : 'v00';
        $kismi = $maddeler !== null;

        $baslik = $kismi
            ? ($secilenMaddeler->count() === 1
                ? "Risk Değerlendirmesi Tebliği ({$belgeNo}) — ".Str::limit((string) $secilenMaddeler->first()->tehlike, 90)
                : "Risk Değerlendirmesi Yüksek Riskli Maddeler Tebliği ({$belgeNo} · {$secilenMaddeler->count()} madde)")
            : "Risk Değerlendirmesi Tebliği ({$belgeNo} {$revNo})";

        $satirlar = [
            '6331 Sayılı İş Sağlığı ve Güvenliği Kanunu m.10 ve İSG Risk Değerlendirmesi Yönetmeliği gereğince hazırlanan risk değerlendirmesi kayıtları işverenliğinizin bilgisine ve gereğine resmi olarak tebliğ edilmiştir.',
            '',
            'Belge No        : '.$belgeNo.' ('.$revNo.')',
            'Firma           : '.($firma->unvan ?: '—'),
            'Yöntem          : '.$rd->yontemEtiketi(),
            'Rapor Tarihi    : '.($rd->rapor_tarihi?->format('d.m.Y') ?: '—'),
            'Geçerlilik      : '.($rd->gecerlilik_tarihi?->format('d.m.Y') ?: '—'),
            'Durum           : '.($rd->kilitliMi() ? 'İmzalı & Kilitli ('.$rd->kilitli_at->format('d.m.Y H:i').')' : (RiskDegerlendirmesi::DURUMLAR[$rd->durum] ?? $rd->durum)),
            'Belge SHA-256   : '.strtoupper(substr($rd->belgeHash(), 0, 16)),
            'Toplam Madde    : '.$rd->maddeler->count(),
        ];

        $oncelikli = $kismi
            ? $secilenMaddeler
            : $secilenMaddeler
                ->filter(fn (RiskMaddesi $m) => in_array($m->duzeyKisa(), ['ÇY', 'KR', 'YK'], true))
                ->sortByDesc('puan')
                ->take(25)
                ->values();

        if ($oncelikli->isNotEmpty()) {
            $satirlar[] = '';
            $satirlar[] = $kismi
                ? 'TEBLİĞ EDİLEN RİSK MADDELERİ ('.$oncelikli->count().' adet):'
                : 'ÖNCELİKLİ / YÜKSEK RİSKLİ MADDELER ('.$oncelikli->count().' adet):';
            $satirlar[] = str_repeat('-', 60);

            foreach ($oncelikli as $i => $m) {
                $duzey = $m->duzey ? " [{$m->puan} - {$m->duzey}]" : '';
                $satirlar[] = ($i + 1).'. '.($m->bolum ?: 'Genel').' — '.trim((string) $m->tehlike).$duzey;
                if (filled($m->oneri)) {
                    $satirlar[] = '   Önlem/DÖF: '.Str::limit(trim((string) $m->oneri), 220);
                }
                $satirlar[] = '   Sorumlu: '.$m->sorumluMetni().' | Termin: '.$m->terminMetni($rd->yontem);
            }
        }

        $satirlar[] = '';
        $satirlar[] = 'İşbu tebliğ sistem tarafından SHA-256 içerik özeti ve zaman damgasıyla mühürlenmiştir. Belirtilen düzeltici/önleyici faaliyetlerin termin süreleri içerisinde tamamlanması gerekmektedir.';

        return DB::transaction(function () use ($firma, $gonderen, $kategori, $baslik, $satirlar, $terminGun, $request): Teblig {
            $taslak = TebligServisi::taslakOlustur($firma, $gonderen, [
                'category' => $kategori,
                'title' => Str::limit($baslik, 180, ''),
                'content' => implode("\n", $satirlar),
                'due_date' => now()->addDays($terminGun)->toDateString(),
            ], $request);

            return TebligServisi::gonder($taslak, $gonderen, $request);
        });
    }
}
