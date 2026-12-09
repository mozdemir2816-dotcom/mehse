<?php

namespace App\Http\Controllers;

use App\Models\ErisimKaydi;
use App\Models\SaglikTahlilDosyasi;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * KVKK m.6 Gizli Tahlil / Tetkik Dosyası İndirme Denetleyicisi.
 *
 * Yalnızca aktif `isyeri_hekimi` rolü ve dosyanın ait olduğu firmaya atanmış hekim
 * bu dosyaları indirebilir. İSG Uzmanı, Admin, İşveren ve Çalışan kesin 403 Forbidden alır.
 */
class SaglikTahlilController extends Controller
{
    public function indir(SaglikTahlilDosyasi $dosya, Request $request): StreamedResponse
    {
        $kullanici = auth('web')->user();

        if (! $kullanici instanceof User || ! $kullanici->aktif || ! $kullanici->hekimMi()) {
            abort(403, 'Gizli tıbbi tahlil ve tetkik dosyalarına yalnızca İşyeri Hekimi erişebilir.');
        }

        if (! $kullanici->erisilebilirFirmaIdleri()->contains((int) $dosya->firma_id)) {
            abort(403, 'Bu firmaya atanmış İşyeri Hekimi değilsiniz.');
        }

        $disk = Storage::disk('local');
        abort_unless(filled($dosya->dosya_yolu) && $disk->exists($dosya->dosya_yolu), 404);

        ErisimKaydi::kaydet(
            islem: 'saglik_goruntule',
            firma: $dosya->firma,
            hedef: 'SaglikTahlilDosyasi#'.$dosya->id,
            detay: 'Tahlil/tetkik dosyası indirildi: '.$dosya->baslik,
        );

        return $disk->download($dosya->dosya_yolu, $dosya->orijinal_ad ?: basename($dosya->dosya_yolu), [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
