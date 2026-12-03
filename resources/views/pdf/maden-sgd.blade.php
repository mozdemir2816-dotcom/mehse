<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 9.4px; line-height: 1.48; }
    .sayfa { padding: 22px 28px; }
    .kapak { border: 2px solid #7c2d12; background: #fff7ed; padding: 13px 16px; margin-bottom: 12px; }
    .kapak .kurum { font-size: 10.5px; font-weight: bold; color: #7c2d12; }
    .kapak h1 { font-size: 14.5px; margin: 4px 0 3px; }
    .kapak .alt { font-size: 8.5px; color: #444; }
    .bolum { font-size: 9.5px; font-weight: bold; background: #7c2d12; color: #fff; padding: 4px 8px; margin: 10px 0 5px; }
    .metin { text-align: justify; white-space: pre-line; margin: 0 0 6px; font-size: 9.2px; }
    table.tablo { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 8.6px; }
    table.tablo th, table.tablo td { border: 1px solid #9ca3af; padding: 4px 6px; vertical-align: top; }
    table.tablo th { background: #e5e7eb; text-align: left; }
    table.tablo td.etiket { background: #f9fafb; font-weight: bold; width: 24%; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 16px; page-break-inside: avoid; }
    table.imza td { width: 33.3%; text-align: center; font-size: 8.8px; border: 1px solid #cbd5e1; padding: 6px; vertical-align: bottom; }
    table.imza .alan { height: 40px; border-bottom: 1px solid #111; margin: 4px 10px; }
</style>
</head>
<body>
<div class="sayfa">
    @include('pdf.partials.mehse-antet-serit')
<div class="kapak">
        <div class="kurum">{{ $doc->ocak_adi ?: ($firma?->unvan ?: 'MADEN İŞLETMESİ') }}</div>
        <h1>MADEN İŞYERİ SAĞLIK VE GÜVENLİK DOKÜMANI (SGD)</h1>
        <div class="alt">
            Maden İşyerlerinde İSG Yönetmeliği (19.09.2013 / 28770 RG) &nbsp;·&nbsp;
            <strong>Belge No:</strong> {{ $doc->belge_no }} &nbsp;·&nbsp;
            <strong>Revizyon:</strong> {{ $doc->revizyon_no }} &nbsp;·&nbsp;
            <strong>Ocak Türü:</strong> {{ $doc->ocakTuruEtiketi() }}
        </div>
    </div>

    <table class="tablo">
        <tr>
            <td class="etiket">İşletme / Ocak Adı</td><td><strong>{{ $doc->ocak_adi ?: ($firma?->unvan ?: '—') }}</strong></td>
            <td class="etiket">Ruhsat / Sicil No</td><td>{{ $doc->ruhsat_no ?: '—' }} / {{ $firma?->sgk_sicil_no ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiket">Daimi Nezaretçi</td><td>{{ $doc->daimi_nezaretci ?: '—' }}</td>
            <td class="etiket">Teknik Nezaretçi</td><td>{{ $doc->teknik_nezaretci ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiket">İSG Uzmanı / İşyeri Hekimi</td><td>{{ $doc->igu_adi ?: '—' }} / {{ $doc->isyeri_hekimi_adi ?: '—' }}</td>
            <td class="etiket">Çalışan Sayısı</td><td>{{ $doc->calisan_sayisi ?: ($firma?->calisan_sayisi ?: '—') }} çalışan</td>
        </tr>
        <tr>
            <td class="etiket">Hazırlama / Geçerlilik</td><td>{{ $doc->hazirlama_tarihi?->format('d.m.Y') ?? '—' }} — {{ $doc->gecerlilik_tarihi?->format('d.m.Y') ?? '—' }}</td>
            <td class="etiket">ÖFK Envanter Özeti</td><td>Toplam: {{ $ofkOzet['toplam'] }} · Geçerli: {{ $ofkOzet['gecerli'] }} · Süresi Dolan: {{ $ofkOzet['dolmus'] }} · SKT Girilmemiş: {{ $ofkOzet['sktsiz'] }}</td>
        </tr>
    </table>

    <div class="bolum">1. HAVALANDIRMA PLANI</div>
    <div class="metin">{{ $doc->havalandirma_plani ?: '—' }}</div>

    <div class="bolum">2. GAZ ÖLÇÜM VE İZLEME PLANI</div>
    <div class="metin">{{ $doc->gaz_olcum_plani ?: '—' }}</div>

    <div class="bolum">3. TAHKİMAT VE ŞEV STABİLİTESİ PLANI</div>
    <div class="metin">{{ $doc->tahkimat_plani ?: '—' }}</div>

    <div class="bolum">4. PATLAYICI MADDE VE ATEŞLEME PLANI</div>
    <div class="metin">{{ $doc->patlayici_plani ?: '—' }}</div>

    <div class="bolum">5. SIĞINMA ODASI / TEMİZ HAVA İSTASYONU VE HAYAT HATTI</div>
    <div class="metin"><strong>Sığınma Odası / Toplanma:</strong> {{ $doc->siginma_odasi_bilgisi ?: '—' }}
<strong>Hayat Hattı / Kaçış:</strong> {{ $doc->hayat_hatti_bilgisi ?: '—' }}</div>

    <div class="bolum">6. MADEN YÖNERGELERİ ({{ count($doc->yonergeler ?: []) }} YÖNERGE)</div>
    <table class="tablo">
        <thead><tr><th style="width:28%">Yönerge</th><th style="width:18%">Dayanak</th><th>Uygulama Esasları</th></tr></thead>
        <tbody>
            @foreach ($doc->yonergeler ?: [] as $y)
                <tr>
                    <td><strong>{{ $y['baslik'] ?? '—' }}</strong></td>
                    <td>{{ $y['dayanak'] ?? '—' }}</td>
                    <td>{{ $y['icerik'] ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($doc->notlar)
        <div class="bolum">7. İLAVE NOTLAR</div>
        <div class="metin">{{ $doc->notlar }}</div>
    @endif

    <table class="imza">
        <tr>
            <td><strong>DAİMİ NEZARETÇİ</strong><div class="alan"></div>{{ $doc->daimi_nezaretci ?: '........................' }}</td>
            <td><strong>İŞ GÜVENLİĞİ UZMANI</strong><div class="alan"></div>{{ $doc->igu_adi ?: '........................' }}</td>
            <td><strong>İŞVEREN / VEKİLİ</strong><div class="alan"></div>{{ $doc->isveren_adi ?: ($firma?->isveren_vekili ?: '........................') }}</td>
        </tr>
    </table>
</div>
</body>
</html>
