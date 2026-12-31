<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 9.2px; line-height: 1.45; }
    .sayfa { padding: 20px 26px; }
    .ust { display: table; width: 100%; border-bottom: 2px solid #0f766e; padding-bottom: 7px; margin-bottom: 10px; }
    .ust .sol { display: table-cell; }
    .ust .sag { display: table-cell; text-align: right; font-size: 8.2px; color: #444; vertical-align: top; }
    .ust .firma { font-size: 10px; font-weight: bold; color: #0f766e; }
    .ust h1 { font-size: 13px; margin: 3px 0 0; }
    .kutu { border: 1.5px solid {{ $kontenjan['uygun'] ? '#15803d' : '#b45309' }}; background: {{ $kontenjan['uygun'] ? '#f0fdf4' : '#fffbeb' }}; padding: 7px 10px; margin-bottom: 10px; font-size: 9px; }
    table.tablo { width: 100%; border-collapse: collapse; font-size: 8.4px; margin-bottom: 12px; }
    table.tablo th, table.tablo td { border: 1px solid #9ca3af; padding: 4px 6px; vertical-align: top; }
    table.tablo th { background: #0f766e; color: #fff; text-align: left; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 14px; page-break-inside: avoid; }
    table.imza td { width: 33.3%; text-align: center; font-size: 8.8px; border: 1px solid #cbd5e1; padding: 6px; vertical-align: bottom; }
    table.imza .alan { height: 38px; border-bottom: 1px solid #111; margin: 4px 10px; }
</style>
</head>
<body>
<div class="sayfa">
    @include('pdf.partials.mehse-antet-serit')
<div class="ust">
        <div class="sol">
            <div class="firma">{{ $firma->unvan }}</div>
            <h1>ACİL DURUM KURTARMA ARAÇLARI ENVANTERİ & İLKYARDIMCI KONTENJAN FORMU</h1>
        </div>
        <div class="sag">
            Kontrol Tarihi: {{ $tarih }}<br>
            Tehlike Sınıfı: {{ $firma->tehlikeSinifiEtiketi() }}<br>
            Çalışan Sayısı: {{ $kontenjan['calisan'] }}
        </div>
    </div>

    <div class="kutu">
        <strong>İlkyardımcı Yasal Kontenjan Kontrolü (İlkyardım Yön. m.19):</strong><br>
        Zorunlu Oran: <strong>Her {{ $kontenjan['oran'] }} çalışana 1 ilkyardımcı</strong> &nbsp;·&nbsp;
        Zorunlu Asgari: <strong>{{ $kontenjan['zorunlu'] }}</strong> &nbsp;·&nbsp;
        Atanan Asıl: <strong>{{ $kontenjan['mevcut_asil'] }}</strong> &nbsp;·&nbsp;
        Geçerli Sertifikalı: <strong>{{ $kontenjan['gecerli_belgeli'] }}</strong><br>
        <strong>Durum:</strong> {{ $kontenjan['mesaj'] }}
    </div>

    @php
        $senaryoEtiketleri = $aktifSenaryoEtiketleri ?? (($yuksektenDusmeVar ?? false) ? ['Yüksekten Düşme'] : []);
    @endphp
    @if ($senaryoEtiketleri !== [])
        <div style="border:1.5px solid #d97706;background:#fffbeb;padding:6px 10px;margin-bottom:10px;font-size:8.6px;color:#78350f">
            <strong>Senaryo Bazlı Kurtarma Malzemeleri Otomatik Eklendi:</strong>
            Bu işyerinin Acil Durum Planında (ADEP) seçili senaryolar (<strong>{{ implode(', ', $senaryoEtiketleri) }}</strong>) kapsamında gerekli kurtarma ekipmanları tekilleştirilerek envantere otomatik dahil edilmiştir.
            @if ($yuksektenDusmeVar ?? false) (Yüksekte Askıda Kalma Kurtarma Malzemeleri dahildir.) @endif
        </div>
    @endif

    <table class="tablo">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th style="width:26%">Kurtarma / Acil Durum Ekipmanı</th>
                <th style="width:14%">Kategori</th>
                <th style="width:14%">Önerilen Asgari</th>
                <th style="width:11%">Kontrol Periyodu</th>
                <th style="width:11%">Durum</th>
                <th style="width:20%">Konum / Adet / SKT Notu</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($ekipmanlar as $i => $item)
                @php
                    $etiketler = $item['kaynak_etiketler'] ?? [];
                    $senaryoMi = $etiketler !== [] || ($item['kaynak'] ?? null) === 'yuksekten_dusme';
                    $oedMi = ($item['kaynak'] ?? null) === 'oed_adhy2026';
                @endphp
                <tr @if ($senaryoMi) style="background:#fffbeb" @elseif ($oedMi) style="background:#fef2f2" @endif>
                    <td style="text-align:center;font-weight:bold">{{ $i + 1 }}</td>
                    <td>
                        <strong>{{ $item['ekipman'] }}</strong>
                        @if ($etiketler !== [])
                            <span style="font-size:7px;font-weight:bold;color:#b45309"> [{{ implode(', ', $etiketler) }}]</span>
                        @elseif (($item['kaynak'] ?? null) === 'yuksekten_dusme')
                            <span style="font-size:7px;font-weight:bold;color:#b45309"> [Yüksekten Düşme]</span>
                        @endif
                        @if ($oedMi)<span style="font-size:7px;font-weight:bold;color:#991b1b"> [31.12.2026 ADHY]</span>@endif
                        <div style="color:#4b5563;font-size:7.6px">{{ $item['aciklama'] }}</div>
                    </td>
                    <td>{{ $item['kategori'] }}</td>
                    <td>{{ $item['asgari'] }}</td>
                    <td>{{ $item['kontrol_periyodu'] }}</td>
                    <td>☐ Tam<br>☐ Eksik</td>
                    <td>&nbsp;</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="imza">
        <tr>
            <td><strong>KONTROLÜ YAPAN (İGU)</strong><div class="alan"></div>{{ $firma->igu?->ad_soyad ?: '........................' }}</td>
            <td><strong>KURTARMA / İLKYARDIM EKİP LİDERİ</strong><div class="alan"></div>........................</td>
            <td><strong>İŞVEREN / VEKİLİ</strong><div class="alan"></div>{{ $firma->isveren_vekili ?: ($firma->isveren_ad ?: '........................') }}</td>
        </tr>
    </table>
</div>
</body>
</html>
