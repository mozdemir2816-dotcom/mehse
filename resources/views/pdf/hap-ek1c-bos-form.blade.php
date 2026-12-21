<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>{{ $form['kod'] }} — {{ $form['baslik'] }}</title>
    <style>
        @page { margin: 12mm 12mm 13mm 12mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.2pt; color: #0f172a; line-height: 1.38; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        th, td { border: 1px solid #334155; padding: 4.5px 6px; vertical-align: top; text-align: left; }
        .ust-tablo td { border: 1px solid #0f294a; font-size: 7.8pt; }
        .ust-baslik { text-align: center; font-weight: bold; color: #0f294a; font-size: 9.8pt; }
        .ust-alt { text-align: center; font-size: 7.8pt; color: #334155; }
        .etiket { background: #e2e8f0; font-weight: bold; width: 18%; }
        .bolum { background: #0f294a; color: #fff; font-weight: bold; padding: 4px 7px; margin: 7px 0 4px 0; font-size: 8.3pt; }
        .form-tbl th { background: #e2e8f0; font-weight: bold; font-size: 7.5pt; }
        .form-tbl td { font-size: 7.6pt; min-height: 18px; }
        .bos-satir td { height: 22px; }
        .not-kutu { border: 1px dashed #64748b; background: #f8fafc; padding: 6px 8px; font-size: 7.4pt; color: #334155; margin-top: 6px; }
    </style>
</head>
<body>
    @php
        $ay = (array) ($veri['yillik_ayarlar'] ?? []);
        $py = (string) ($ay['plan_yili'] ?? '2027');
        $tablolar = (array) ($form['tablolar'] ?? []);
    @endphp

    {{-- RESMİ BURSA ŞEHİR HASTANESİ KALİTE / EK 1-C ÜST ANTETİ --}}
    <table class="ust-tablo">
        <tr>
            <td rowspan="4" style="width:17%;text-align:center;vertical-align:middle;font-weight:bold;color:#0f294a">
                EK 1-C<br><span style="font-size:11pt">{{ $form['kod'] }}</span>
            </td>
            <td rowspan="4" style="width:53%;vertical-align:middle">
                <div class="ust-alt">T.C. SAĞLIK BAKANLIĞI</div>
                <div class="ust-alt"><strong>BURSA ŞEHİR HASTANESİ</strong></div>
                <div class="ust-baslik" style="margin-top:3px">{{ mb_strtoupper((string) ($form['baslik'] ?? $form['kod'])) }}</div>
            </td>
            <td style="width:15%;background:#f1f5f9"><strong>Doküman Kodu</strong></td>
            <td style="width:15%"><strong>{{ $form['dokuman_kodu'] ?? 'HAP.FR.00' }}</strong></td>
        </tr>
        <tr>
            <td style="background:#f1f5f9"><strong>Plan Yılı</strong></td>
            <td>HAP {{ $py }}</td>
        </tr>
        <tr>
            <td style="background:#f1f5f9"><strong>Revizyon</strong></td>
            <td>{{ $ay['kalite_revizyon_no'] ?? '02' }} / {{ $ay['kalite_revizyon_tarihi'] ?? '01/09/2025' }}</td>
        </tr>
        <tr>
            <td style="background:#f1f5f9"><strong>Baskı Tarihi</strong></td>
            <td>{{ $tarih }}</td>
        </tr>
    </table>

    {{-- OLAY / SORUMLU BİLGİ BANDI --}}
    <table>
        <tr>
            <td class="etiket">Olay / Tatbikat Adı</td>
            <td style="width:32%">{{ $senaryoAd ?: '................................................' }}</td>
            <td class="etiket">Olay Tarih / Saat</td>
            <td style="width:32%">..... / ..... / {{ $py }} &nbsp;&nbsp; ..... : .....</td>
        </tr>
        <tr>
            <td class="etiket">Sorumlu OYE Görevi</td>
            <td>{{ $oye ? (($oye['id'] ?? '').' — '.($oye['gorev'] ?? '')) : '................................................' }}</td>
            <td class="etiket">Dolduran (Asil/Yedek)</td>
            <td>{{ $oye ? ($oye['asil_ad'] ?? '') : '................................................' }}</td>
        </tr>
    </table>

    {{-- RESMİ FORM TABLOLARI (WORD EK 1-C ŞABLONUNDAN) --}}
    @if ($tablolar !== [])
        @foreach ($tablolar as $tIdx => $rows)
            @if (! empty($rows))
                @php
                    $sutunSayisi = max(1, max(array_map('count', $rows)));
                    $baslikSatiri = $rows[0];
                    $govdeSatirlari = array_slice($rows, 1);
                    // Eğer Word şablonunda yalnızca başlık satırı veya az satır varsa yazılabilir boş satır ekle
                    $ekBosSayi = count($govdeSatirlari) < 5 ? (10 - count($govdeSatirlari)) : 0;
                @endphp
                <table class="form-tbl">
                    <thead>
                        <tr>
                            @for ($c = 0; $c < $sutunSayisi; $c++)
                                <th>{{ $baslikSatiri[$c] ?? '' }}</th>
                            @endfor
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($govdeSatirlari as $r)
                            <tr>
                                @for ($c = 0; $c < $sutunSayisi; $c++)
                                    <td style="height:19px">{{ $r[$c] ?? '' }}</td>
                                @endfor
                            </tr>
                        @endforeach
                        @for ($b = 0; $b < $ekBosSayi; $b++)
                            <tr class="bos-satir">
                                @for ($c = 0; $c < $sutunSayisi; $c++)
                                    <td>{{ ($c === 0 && str_contains(mb_strtolower((string) ($baslikSatiri[0] ?? '')), 'sıra')) ? (count($govdeSatirlari) + $b + 1) : '' }}</td>
                                @endfor
                            </tr>
                        @endfor
                    </tbody>
                </table>
            @endif
        @endforeach
    @else
        <table class="form-tbl">
            <thead>
                <tr>
                    <th style="width:8%">Sıra</th>
                    <th style="width:36%">Konu / Talep / İşlem Açıklaması</th>
                    <th style="width:16%">Birim / Miktar</th>
                    <th style="width:18%">Sorumlu</th>
                    <th style="width:22%">Tarih / Saat / Sonuç</th>
                </tr>
            </thead>
            <tbody>
                @for ($i = 1; $i <= 12; $i++)
                    <tr class="bos-satir">
                        <td>{{ $i }}</td><td></td><td></td><td></td><td></td>
                    </tr>
                @endfor
            </tbody>
        </table>
    @endif

    @if (! empty($form['notlar']))
        <div class="not-kutu">
            <strong>Form Kullanım Notu:</strong><br>
            @foreach ($form['notlar'] as $nt)
                <div>• {{ $nt }}</div>
            @endforeach
        </div>
    @endif

    {{-- RESMİ İMZA BLOĞU --}}
    <table style="margin-top:12px">
        <tr>
            <td style="width:34%;text-align:center;height:54px">
                <strong>Formu Dolduran / Hazırlayan</strong><br>
                <span style="font-size:7.3pt;color:#475569">{{ $oye ? ($oye['asil_ad'] ?? '') : 'Ad Soyad / Unvan' }}</span><br>
                <span style="font-size:7pt;color:#64748b">İmza / Saat</span>
            </td>
            <td style="width:33%;text-align:center;height:54px">
                <strong>Teslim Alan (OYM / Planlama)</strong><br>
                <span style="font-size:7.3pt;color:#475569">Ad Soyad / Unvan</span><br>
                <span style="font-size:7pt;color:#64748b">İmza / Saat</span>
            </td>
            <td style="width:33%;text-align:center;height:54px">
                <strong>Onaylayan (HAP Başkanı)</strong><br>
                <span style="font-size:7.3pt;color:#475569">{{ $veri['oye_ekibi'][0]['asil_ad'] ?? 'Doç. Dr. Salih METİN' }}</span><br>
                <span style="font-size:7pt;color:#64748b">İmza / Tarih</span>
            </td>
        </tr>
    </table>
</body>
</html>
