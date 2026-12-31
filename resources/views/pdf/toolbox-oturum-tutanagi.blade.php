<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <title>Toolbox Katılım Tutanağı — {{ $oturum->baslik }}</title>
    <style>
        @page { margin: 13mm 13mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #0f172a; margin: 0; }
        h1 { font-size: 13.5px; margin: 0 0 6px; text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 5px; }
        table.kunye { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 8.6px; }
        table.kunye td { border: 1px solid #94a3b8; padding: 4px 6px; }
        table.kunye td.e { background: #f1f5f9; font-weight: bold; width: 18%; }
        .bolum-baslik { font-size: 9.2px; font-weight: bold; color: #1e3a8a; margin: 7px 0 3px; }
        ol, ul { margin: 2px 0 7px 16px; padding: 0; font-size: 8.4px; }
        li { margin-bottom: 2px; line-height: 1.35; }
        .foto-kutu { margin: 6px 0 8px; text-align: center; }
        .foto-kutu img { max-height: 120px; max-width: 100%; border: 1px solid #cbd5e1; border-radius: 4px; }
        table.liste { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.liste thead { display: table-header-group; }
        table.liste tr { page-break-inside: avoid; }
        table.liste th, table.liste td { border: 1px solid #94a3b8; padding: 4px 6px; text-align: left; font-size: 8.3px; }
        table.liste th { background: #1e3a8a; color: #fff; }
        .onay-rozet { color: #166534; font-weight: bold; }
        .not { margin-top: 6px; font-size: 8px; color: #475569; }
        table.imza { width: 100%; border-collapse: collapse; margin-top: 10px; page-break-inside: avoid; font-size: 8.5px; }
        table.imza td { width: 50%; border: 1px solid #94a3b8; padding: 6px 8px 26px; vertical-align: top; }
    </style>
</head>
<body>
    @include('pdf.partials.mehse-antet-serit')
    <h1>TOOLBOX (5 DAKİKALIK İŞ BAŞI İSG KONUŞMASI) KATILIM TUTANAĞI</h1>

    <table class="kunye">
        <tr>
            <td class="e">İşyeri Unvanı</td><td><strong>{{ $firma?->unvan ?: '—' }}</strong></td>
            <td class="e">Tarih / Saat / Süre</td><td>{{ $oturum->tarih?->format('d.m.Y') ?? '—' }}{{ $oturum->saat ? ' · '.$oturum->saat : '' }} ({{ $oturum->sure_dk }} dk)</td>
        </tr>
        <tr>
            <td class="e">Konuşma Konusu</td><td><strong>{{ $oturum->baslik }}</strong></td>
            <td class="e">Kategori</td><td>{{ $kategoriEtiket }}</td>
        </tr>
        <tr>
            <td class="e">Eğitimi Veren</td><td>{{ $oturum->egitimi_veren_ad_soyad }}</td>
            <td class="e">Çalışma Alanı / Bölüm</td><td>{{ $oturum->calisma_alani ?: 'Genel Saha' }}</td>
        </tr>
    </table>

    @if (! empty($oturum->konusma_maddeleri))
        <div class="bolum-baslik">1. İş Başı Güvenlik Konuşması Özeti (6331 SK m.16–17)</div>
        <ol>
            @foreach ($oturum->konusma_maddeleri as $m)
                <li>{{ $m }}</li>
            @endforeach
        </ol>
    @endif

    @if (! empty($oturum->sorulacak_sorular))
        <div class="bolum-baslik">2. Saha Kontrol Soruları</div>
        <ul>
            @foreach ($oturum->sorulacak_sorular as $s)
                <li>{{ $s }}</li>
            @endforeach
        </ul>
    @endif

    @if (filled($oturum->ozet_notlar))
        <div class="bolum-baslik">Saha Notları</div>
        <p style="margin:0 0 6px;font-size:8.3px">{{ $oturum->ozet_notlar }}</p>
    @endif

    @if ($fotoDataUri)
        <div class="foto-kutu">
            <img src="{{ $fotoDataUri }}" alt="Saha Toolbox Fotoğrafı">
        </div>
    @endif

    <div class="bolum-baslik">3. Katılımcı Yoklama ve İmza Listesi ({{ $oturum->katilimcilar->where('katildi', true)->count() }} Katılımcı)</div>
    <table class="liste">
        <thead>
            <tr>
                <th style="width:24px">#</th>
                <th>Ad Soyad</th>
                <th style="width:140px">Görev / Bölüm</th>
                <th style="width:72px">Katılım</th>
                <th style="width:110px">İmza / Dijital Onay</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($oturum->katilimcilar as $i => $k)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $k->ad_soyad }}</strong></td>
                    <td>{{ $k->gorev ?: ($k->calisan?->gorev ?: '—') }}</td>
                    <td>{{ $k->katildi ? 'Katıldı' : 'Katılmadı' }}</td>
                    <td>
                        @if (filled($k->imza_data) && str_starts_with((string) $k->imza_data, 'data:image/'))
                            <img src="{{ $k->imza_data }}" alt="İmza" style="max-height:22px;max-width:95px">
                        @elseif (filled($k->imza_data))
                            <span class="onay-rozet">✓ {{ $k->imza_data }}</span>
                        @else
                            &nbsp;
                        @endif
                    </td>
                </tr>
            @empty
                @for ($i = 1; $i <= 8; $i++)
                    <tr><td>{{ $i }}</td><td></td><td></td><td></td><td></td></tr>
                @endfor
            @endforelse
        </tbody>
    </table>

    <p class="not">Yukarıda özeti yer alan iş başı İSG konuşmasını dinlediğimi, anladığımı ve çalışma süresince belirtilen güvenlik kurallarına uyacağımı beyan ederim.</p>

    <table class="imza">
        <tr>
            <td><strong>Konuşmayı Yapan:</strong><br>{{ $oturum->egitimi_veren_ad_soyad }}<br>İmza / Tarih</td>
            <td><strong>İşveren Vekili / Saha Amiri:</strong><br>{{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '................................') }}<br>İmza / Tarih</td>
        </tr>
    </table>
</body>
</html>
