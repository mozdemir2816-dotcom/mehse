<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Tatbikat Form ve Sorumlu Dağıtım Paketi</title>
    <style>
        @page { margin: 12mm 12mm 13mm 12mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 7.8pt; color: #0f172a; line-height: 1.35; }
        .antet { border-bottom: 2.5px solid #0f294a; padding-bottom: 6px; margin-bottom: 8px; text-align: center; }
        .antet-ust { font-size: 8pt; font-weight: bold; color: #475569; }
        .antet-baslik { font-size: 11pt; font-weight: bold; color: #0f294a; margin-top: 2px; }
        .meta { font-size: 7.2pt; color: #64748b; margin-top: 2px; }
        .ozet-kutu { border: 1.5px solid #1d4ed8; background: #eff6ff; padding: 6px 8px; margin-bottom: 8px; font-size: 7.6pt; }
        .bolum { background: #0f294a; color: #fff; font-weight: bold; padding: 4px 7px; margin: 8px 0 4px 0; font-size: 8.2pt; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 7.2pt; }
        th, td { border: 1px solid #cbd5e1; padding: 3.5px 5px; vertical-align: top; text-align: left; }
        th { background: #e2e8f0; font-weight: bold; }
        .etiket-ozel { background: #dc2626; color: #fff; padding: 1px 4px; font-size: 6.5pt; font-weight: bold; }
        .etiket-tat { background: #2563eb; color: #fff; padding: 1px 4px; font-size: 6.5pt; font-weight: bold; }
        .etiket-temel { background: #64748b; color: #fff; padding: 1px 4px; font-size: 6.5pt; font-weight: bold; }
        .sayfa-basi { page-break-before: always; }
        .kutu { display: inline-block; width: 9px; height: 9px; border: 1px solid #334155; margin-right: 3px; vertical-align: middle; }
    </style>
</head>
<body>
    @php $py = $veri['yillik_ayarlar']['plan_yili'] ?? '2027'; @endphp
    <div class="antet">
        <div class="antet-ust">{{ $veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi' }}</div>
        <div class="antet-baslik">HAP {{ $py }} — TATBİKAT FORM VE SORUMLU DAĞITIM ÇİZELGESİ</div>
        <div class="meta">Senaryo: <strong>{{ $matris['senaryo']['ad'] }}</strong> · {{ $matris['senaryo']['renk_kodu'] }} · Tarih: {{ $tarih }}</div>
    </div>

    <div class="ozet-kutu">
        <strong>Senaryo Kapsamı:</strong> {{ $matris['senaryo']['ozet'] }}<br>
        <strong>İlgili SOP'lar:</strong> {{ implode(' · ', $matris['senaryo']['ozel_soplar'] ?? []) }}<br>
        <strong>Toplam Form:</strong> {{ $matris['toplam_form'] }} Resmi EK 1-C Formu ({{ $matris['ozel_form_sayisi'] }} Senaryoya Özel / Tatbikat Formu + Temel AMP Formları)
        @if (! empty($matris['hap_notlari']))
            <br><strong>HAP Planında Yazanlar:</strong>
            <ul style="margin:2px 0 0 14px;padding:0">
                @foreach ($matris['hap_notlari'] as $not)
                    <li>{{ $not }}</li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="bolum">A. FORMA GÖRE ÇAPRAZ KONTROL VE TESLİM MATRİSİ (Hangi Formu Kim Dolduracak?)</div>
    <table>
        <thead>
            <tr>
                <th style="width:11%">Form Kodu</th>
                <th style="width:27%">Resmi Form Adı</th>
                <th style="width:12%">Kapsam</th>
                <th style="width:13%">Doldurma Zamanı</th>
                <th style="width:25%">Sorumlu OYE Yöneticisi (Asil / Yedek)</th>
                <th style="width:12%">Takip</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($matris['forma_gore'] as $f)
                <tr>
                    <td><strong>{{ $f['kod'] }}</strong></td>
                    <td>{{ $f['ad'] }}</td>
                    <td>
                        @if ($f['tip'] === 'senaryo')
                            <span class="etiket-ozel">SENARYO ÖZEL</span>
                        @elseif ($f['tip'] === 'tatbikat')
                            <span class="etiket-tat">TATBİKAT RAPOR</span>
                        @else
                            <span class="etiket-temel">TEMEL AMP</span>
                        @endif
                    </td>
                    <td>{{ $f['zaman'] }}</td>
                    <td>
                        @foreach ($f['sorumlular'] as $sr)
                            <div><strong>{{ $sr['gorev'] }}:</strong> {{ $sr['asil_ad'] }} <span style="color:#64748b">({{ $sr['rol_notu'] }})</span></div>
                        @endforeach
                    </td>
                    <td style="white-space:nowrap">
                        <div><span class="kutu"></span> Teslim</div>
                        <div><span class="kutu"></span> Dolduruldu</div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="sayfa-basi"></div>
    <div class="bolum">B. KİŞİYE / OYE POZİSYONUNA GÖRE GRUPLANMIŞ FORM VE GÖREV LİSTESİ</div>
    @foreach ($matris['kisiye_gore'] as $k)
        <table>
            <thead>
                <tr>
                    <th colspan="4" style="background:{{ $k['yelek_hex'] }};color:#fff">
                        {{ $k['oye_id'] }} — {{ $k['gorev'] }} | Asil: {{ $k['asil_ad'] }} | Yedek: {{ $k['yedek_ad'] }} | Yelek: {{ $k['yelek'] }}
                    </th>
                </tr>
                <tr>
                    <th style="width:13%">Form Kodu</th>
                    <th style="width:45%">Dolduracağı / Onaylayacağı Form</th>
                    <th style="width:22%">Rolü</th>
                    <th style="width:20%">Zaman / İmza</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($k['formlar'] as $fl)
                    <tr style="{{ $fl['tip'] !== 'temel' ? 'background:#fef2f2' : '' }}">
                        <td><strong>{{ $fl['kod'] }}</strong></td>
                        <td>{{ $fl['ad'] }}</td>
                        <td>{{ $fl['rol_notu'] }}</td>
                        <td>{{ $fl['zaman'] }} · <span class="kutu"></span></td>
                    </tr>
                @endforeach
                @if (! empty($k['senaryo_adimlari']))
                    <tr>
                        <td colspan="4" style="background:#f8fafc;font-size:6.9pt">
                            <strong>{{ $matris['senaryo']['ad'] }} Özel Adımları:</strong>
                            {{ implode(' • ', $k['senaryo_adimlari']) }}
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach
</body>
</html>
