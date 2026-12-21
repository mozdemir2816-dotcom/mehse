<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>HAP {{ $kart['plan_yili'] }} — OYE Görev ve Form Tebliğ Föyü</title>
    <style>
        @page { margin: 14mm 14mm 16mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #0f172a; line-height: 1.4; }
        .antet { border-bottom: 2.5px solid #0f294a; padding-bottom: 8px; margin-bottom: 10px; }
        .antet-ust { font-size: 8.5pt; font-weight: bold; color: #475569; text-align: center; }
        .antet-baslik { font-size: 12pt; font-weight: bold; color: #0f294a; text-align: center; margin-top: 3px; }
        .antet-alt { font-size: 8.5pt; color: #334155; text-align: center; margin-top: 2px; }
        .kunye { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 8.4pt; }
        .kunye td { border: 1px solid #cbd5e1; padding: 5px 7px; vertical-align: top; }
        .kunye .lbl { background: #f1f5f9; font-weight: bold; color: #1e293b; width: 22%; }
        .yelek-band {
            display: inline-block; padding: 2px 8px; border-radius: 3px;
            color: #ffffff; font-weight: bold; font-size: 8pt;
            background: {{ $kart['profil']['yelek_hex'] ?? '#334155' }};
        }
        .bolum-baslik {
            background: #0f294a; color: #ffffff; font-weight: bold; font-size: 9.2pt;
            padding: 5px 8px; margin: 10px 0 6px 0; border-radius: 2px;
        }
        .alt-baslik { font-weight: bold; font-size: 8.7pt; color: #1d4ed8; margin: 6px 0 3px 0; }
        ul { margin: 2px 0 6px 16px; padding: 0; }
        li { margin-bottom: 3px; }
        .senaryo-kutu {
            border: 1px solid #cbd5e1; border-left: 3.5px solid #2563eb;
            padding: 6px 8px; margin-bottom: 7px; page-break-inside: avoid;
        }
        .senaryo-ust { font-weight: bold; font-size: 8.8pt; color: #0f294a; margin-bottom: 2px; }
        .senaryo-kod { font-size: 7.7pt; color: #64748b; margin-bottom: 4px; }
        .form-tbl { width: 100%; border-collapse: collapse; font-size: 8pt; margin-top: 4px; }
        .form-tbl th { background: #e2e8f0; color: #0f172a; border: 1px solid #cbd5e1; padding: 4px 6px; text-align: left; }
        .form-tbl td { border: 1px solid #cbd5e1; padding: 4px 6px; vertical-align: top; }
        .imza-tbl { width: 100%; border-collapse: collapse; margin-top: 14px; font-size: 8.2pt; page-break-inside: avoid; }
        .imza-tbl td { border: 1px solid #94a3b8; padding: 7px 8px; width: 33.3%; vertical-align: top; height: 76px; }
        .imza-baslik { font-weight: bold; color: #0f294a; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; margin-bottom: 5px; font-size: 8pt; }
        .not { font-size: 7.5pt; color: #64748b; margin-top: 6px; }
    </style>
</head>
<body>
    <div class="antet">
        <div class="antet-ust">{{ $kart['hastane_adi'] }}</div>
        <div class="antet-baslik">HAP {{ $kart['plan_yili'] }} — OYE GÖREV, İŞ AKIŞ TALİMATI (İşAT) VE FORM TEBLİĞ FÖYÜ</div>
        <div class="antet-alt">
            Doküman: {{ $kart['dokuman_kodu'] }} · Senaryo Kapsamı: <strong>{{ $kart['senaryo']['ad'] }}</strong> · Tebliğ Tarihi: {{ $kart['teblig_tarihi'] }}
        </div>
    </div>

    <table class="kunye">
        <tr>
            <td class="lbl">HAP OYE Görevi</td>
            <td><strong>{{ $kart['uye']['gorev'] ?? $kart['oye_id'] }}</strong> ({{ $kart['oye_id'] }})</td>
            <td class="lbl">Görev Yeleği</td>
            <td><span class="yelek-band">{{ $kart['profil']['yelek'] }}</span></td>
        </tr>
        <tr>
            <td class="lbl">Asil Yönetici</td>
            <td>
                <strong>{{ $kart['uye']['asil_ad'] ?? '—' }}</strong><br>
                {{ $kart['uye']['asil_unvan'] ?? '' }} · {{ $kart['uye']['asil_tel'] ?? '' }}
            </td>
            <td class="lbl">Yedek Yönetici</td>
            <td>
                <strong>{{ $kart['uye']['yedek_ad'] ?? '—' }}</strong><br>
                {{ $kart['uye']['yedek_unvan'] ?? '' }} · {{ $kart['uye']['yedek_tel'] ?? '' }}
            </td>
        </tr>
        <tr>
            <td class="lbl">Olay Yönetim Merkezi</td>
            <td>Ana: {{ $kart['oym_ana'] }}<br>Alternatif: {{ $kart['oym_alternatif'] }}</td>
            <td class="lbl">Rapor Makamı</td>
            <td>{{ $kart['profil']['rapor_makami'] }}<br>Afet Tel: {{ $kart['afete_ozel_tel'] }}</td>
        </tr>
    </table>

    <div class="bolum-baslik">1. TEMEL GÖREV TANIMI VE İŞ AKIŞ TALİMATI (KILAVUZ v2 BÖLÜM 2.2 &amp; EK 1-A)</div>
    <p style="margin:3px 0 6px 0">{{ $kart['profil']['ozet'] }}</p>

    <div class="alt-baslik">A. İlk Eylemler (0–30 Dakika)</div>
    <ul>
        @foreach ($kart['profil']['ilk_eylemler'] as $adim)
            <li>{{ $adim }}</li>
        @endforeach
    </ul>

    <div class="alt-baslik">B. Devam Eden Eylemler (Operasyonel Dönem Boyunca)</div>
    <ul>
        @foreach ($kart['profil']['devam_eden_eylemler'] as $adim)
            <li>{{ $adim }}</li>
        @endforeach
    </ul>

    <div class="alt-baslik">C. Sonlandırma ve İyileştirme Eylemleri</div>
    <ul>
        @foreach ($kart['profil']['sonlandirma'] as $adim)
            <li>{{ $adim }}</li>
        @endforeach
    </ul>

    <div class="bolum-baslik">2. OLAYA ÖZEL GÖREVLER VE KARAR ADIMLARI ({{ mb_strtoupper($kart['senaryo']['ad'], 'UTF-8') }})</div>
    @foreach ($kart['olay_bloklari'] as $ob)
        <div class="senaryo-kutu">
            <div class="senaryo-ust">{{ $ob['ad'] }}</div>
            <div class="senaryo-kod">{{ $ob['renk_kodu'] }} · İlgili SOP: {{ implode(', ', $ob['soplar']) }}</div>
            <ul>
                @foreach ($ob['adimlar'] as $adim)
                    <li>{{ $adim }}</li>
                @endforeach
            </ul>
            @if (! empty($ob['hap_notlari']))
                <div class="senaryo-kod" style="margin-top:3px"><strong>HAP planında yazanlar:</strong></div>
                <ul>
                    @foreach ($ob['hap_notlari'] as $not)
                        <li>{{ $not }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endforeach

    <div class="bolum-baslik">3. DOLDURULMASI / ONAYLANMASI GEREKEN RESMİ HAP FORMLARI (EK 1-C)</div>
    <table class="form-tbl">
        <thead>
            <tr>
                <th style="width:13%">Form Kodu</th>
                <th style="width:45%">Resmi Form Adı (HAP EK 1-C)</th>
                <th style="width:20%">Doldurma Zamanı</th>
                <th style="width:22%">Kapsam</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($kart['formlar'] as $f)
                <tr>
                    <td><strong>{{ $f['kod'] }}</strong></td>
                    <td>{{ $f['ad'] }}</td>
                    <td>{{ $f['zaman'] }}</td>
                    <td>{{ $f['kaynak'] }}@if (($f['durum'] ?? '') === 'HAP planında zorunlu')<br><strong>HAP'ta zorunlu</strong>@endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="imza-tbl">
        <tr>
            <td>
                <div class="imza-baslik">TEBLİĞ EDEN (HAP BAŞKANLIĞI / OFİSİ)</div>
                Ad Soyad: ................................<br>
                Tarih: {{ $kart['teblig_tarihi'] }}<br>
                İmza:
            </td>
            <td>
                <div class="imza-baslik">TEBELLÜĞ EDEN (ASİL YÖNETİCİ)</div>
                <strong>{{ $kart['uye']['asil_ad'] ?? '' }}</strong><br>
                Görev ve formları okudum, teslim aldım.<br>
                Tarih / İmza:
            </td>
            <td>
                <div class="imza-baslik">TEBELLÜĞ EDEN (YEDEK YÖNETİCİ)</div>
                <strong>{{ $kart['uye']['yedek_ad'] ?? '' }}</strong><br>
                Görev ve formları okudum, teslim aldım.<br>
                Tarih / İmza:
            </td>
        </tr>
    </table>

    <div class="not">
        Dayanak: 18 Mart 2020 tarih ve 31072 sayılı Resmî Gazete HAP Uygulama Yönetmeliği ile T.C. Sağlık Bakanlığı HAP Hazırlama Kılavuzu (Sürüm 2).
        Bu föy yıllık HAP revizyonunda güncellenir; idari görev değişikliklerinde anında yenilenir (Md. 15/1).
    </div>
</body>
</html>
