{{-- KKD Seçim Matrisi — Kişisel Koruyucu Donanımların İşyerlerinde Kullanılması
     Hakkında Yönetmelik. A4 yatay. --}}
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: "DejaVu Sans", sans-serif; }
    @page { margin: 16px 20px; }
    body { margin: 0; color: #111; font-size: 7.3px; line-height: 1.24; }
    .sayfa.tek-sayfa { position: relative; height: 744px; }
    .sayfa.tek-sayfa .alt-blok { position: absolute; left: 0; right: 0; bottom: 0; }
    .alt-blok { page-break-inside: avoid; }
    h1 { font-size: 12.5px; text-align: center; margin: 0 0 2px; }
    .alt { text-align: center; color: #555; font-size: 7.6px; margin-bottom: 6px; }
    .kunye { width: 100%; border-collapse: collapse; margin-bottom: 6px; font-size: 7.8px; }
    .kunye td { border: 1px solid #999; padding: 2.5px 5px; }
    .kunye td.e { background: #eee; font-weight: bold; width: 12%; }
    table.m { width: 100%; border-collapse: collapse; }
    table.m th, table.m td { border: 1px solid #888; padding: 2.5px 3px; vertical-align: middle; }
    table.m.sikisik th, table.m.sikisik td { padding: 1.8px 2.5px; font-size: 6.7px; line-height: 1.15; }
    table.m th { background: #eee; font-size: 6.6px; text-align: center; }
    table.m td.is { text-align: left; font-weight: bold; width: 138px; }
    table.m td { text-align: center; }
    .grp { background: #f4f4f4; font-weight: bold; text-align: left; font-size: 7.6px; }
    .yasal { margin: 0 0 8px; font-size: 7.8px; color: #333; }
    .sim { font-weight: bold; font-size: 10px; }
    .yasal .sim { font-size: 11px; }
    .sim-zorunlu { color: #15803d; } .sim-duruma_gore, .sim-kosullu { color: #b45309; }
    .sim-onerilen { color: #15803d; } .sim-gerekmez, .sim-uygulanamaz { color: #475569; }
    h1 { margin-top: 4px; }
    .imza { width: 100%; border-collapse: collapse; font-size: 7.8px; page-break-inside: avoid; }
    .imza td { border-top: 1px solid #111; padding-top: 4px; padding-bottom: 14px; text-align: center; width: 33%; }
</style>
</head>
<body>
@php
    $satirSayisi = count($matris->satirlar ?? []);
    $tekSayfaMi = $satirSayisi <= 16;
    $sikisikMi = $satirSayisi > 12;
@endphp
<div class="sayfa {{ $tekSayfaMi ? 'tek-sayfa' : '' }}">

@include('pdf.partials.mehse-antet-serit')
<h1>KİŞİSEL KORUYUCU DONANIM (KKD) SEÇİM MATRİSİ</h1>
<div class="alt">Hangi işte hangi KKD'nin kullanılacağı — KKD Yönetmeliği ve risk değerlendirmesi sonuçlarına göre</div>

<table class="kunye">
    <tr>
        <td class="e">İşyeri</td><td>{{ $firma?->unvan ?: '—' }}</td>
        <td class="e">SGK Sicil No</td><td>{{ $firma?->sgk_sicil_no ?: '—' }}</td>
        <td class="e">Tarih</td><td>{{ $matbuTarih ?? now()->format('d.m.Y') }}</td>
    </tr>
    @if ($matris->genel_not)
        <tr><td class="e">Not</td><td colspan="5">{{ $matris->genel_not }}</td></tr>
    @endif
</table>

@php
    $sutunKisa = [
        'baret' => 'Baret (EN 397)',
        'gozluk' => 'Gözlük / Siperlik (EN 166)',
        'kulaklik' => 'Kulak Kor. (EN 352)',
        'maske' => 'Solunum (EN 149)',
        'eldiven' => 'Eldiven (EN 388)',
        'ayakkabi' => 'İş Ayakkabısı (EN 20345)',
        'yuksek_ayakkabi' => 'Çizme / Yüksek (EN 20345)',
        'yelek' => 'Reflektif (EN 20471)',
        'kemer' => 'Düşme Durd. (EN 361)',
        'diger' => 'Diğer KKD',
    ];
    $pastelRenk = [
        'zorunlu' => '#fee2e2',
        'duruma_gore' => '#fef3c7',
        'kosullu' => '#fef3c7',
        'onerilen' => '#dcfce7',
        'gerekmez' => '#f8fafc',
        'uygulanamaz' => '#f1f5f9',
    ];
    // DejaVu Sans'ta eksiksiz basılan glifler (✔ ve ⊘ DomPDF'te boş kutu çıkabilir).
    $pdfSembol = [
        'zorunlu' => '✓',
        'duruma_gore' => '▲',
        'gerekmez' => '–',
        'uygulanamaz' => '×',
    ];
    $notTemizle = static fn (?string $n): ?string => $n === null
        ? null
        : preg_replace('/(?<![A-Za-z0-9])(?:53|\$3)(?![A-Za-z0-9])/', 'S3', $n);
@endphp

<table class="m {{ $sikisikMi ? 'sikisik' : '' }}">
    <thead>
        <tr>
            <th style="width:130px">İş Kalemi / Görev</th>
            @foreach ($sutunlar as $anahtar => $tam)
                <th>{{ $sutunKisa[$anahtar] ?? $tam }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @php $sonGrup = null; @endphp
        @forelse ($matris->satirlar ?? [] as $s)
            @if (($s['grup'] ?? null) && $s['grup'] !== $sonGrup)
                <tr><td class="grp" colspan="{{ count($sutunlar) + 1 }}">{{ $s['grup'] }}</td></tr>
                @php $sonGrup = $s['grup']; @endphp
            @endif
            <tr>
                <td class="is">{{ $s['is_kalemi'] ?? '' }}</td>
                @foreach (array_keys($sutunlar) as $anahtar)
                    @php
                        $durum = $s[$anahtar] ?? 'gerekmez';
                        $meta = $durumlar[$durum] ?? $durumlar['gerekmez'];
                        $sembol = $pdfSembol[$durum] ?? $meta['sembol'];
                        $not = $notTemizle($s[$anahtar.'_not'] ?? null);
                        $bg = $pastelRenk[$durum] ?? '#f8fafc';
                    @endphp
                    <td style="background:{{ $bg }}">
                        <span class="sim sim-{{ $durum }}">{{ $sembol }}</span>
                        @if ($not)
                            <br><span style="font-size:7px;font-weight:bold;letter-spacing:0.2px">{{ $not }}</span>
                        @endif
                    </td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($sutunlar) + 1 }}" style="text-align:center;color:#888">İş kalemi girilmemiş.</td></tr>
        @endforelse
    </tbody>
</table>

<div class="alt-blok">
    @php $uyumNotlar = $uyumlulukNotlari ?? \App\Support\KkdSecimMotoru::matrisUyumlulukNotlari($matris->satirlar ?? []); @endphp
    @if (! empty($uyumNotlar))
        <div style="border:1px solid #d97706;background:#fffbeb;padding:4px 6px;margin-bottom:5px;font-size:7px;color:#78350f">
            <strong>Birlikte Kullanım &amp; CE Kategori III Notları:</strong>
            @foreach ($uyumNotlar as $uNot)
                <div>• {{ $uNot }}</div>
            @endforeach
        </div>
    @endif
    <p class="yasal">
        @foreach ($durumlar as $dAnahtar => $meta)
            <span class="sim sim-{{ $dAnahtar }}">{{ $pdfSembol[$dAnahtar] ?? $meta['sembol'] }}</span> = {{ $meta['etiket'] }};&nbsp;&nbsp;
        @endforeach
        KKD'ler ilgili uyumlaştırılmış standarda (EN/ISO) uygun, CE işaretli (Kategori III ürünlerde CE + 4 haneli onaylı kuruluş no) olmalı; çalışanlara zimmetle
        teslim edilmeli ve kullanımı denetlenmelidir. Bu matris risk değerlendirmesinin ekidir.
    </p>

    <table class="imza">
        <tr>
            <td>Hazırlayan (İş Güvenliği Uzmanı)<br>{{ $firma?->igu?->ad_soyad ?: '' }}<br>İmza / Tarih</td>
            <td>İşyeri Hekimi<br>{{ $firma?->isyeriHekimi?->ad_soyad ?: '' }}<br>İmza / Tarih</td>
            <td>İşveren / İşveren Vekili<br>{{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '') }}<br>Kaşe / İmza / Tarih</td>
        </tr>
    </table>
</div>

</div>
</body>
</html>
