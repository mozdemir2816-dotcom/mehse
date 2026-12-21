<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>EK 3-A HAP Onay Sayfası ve EK 3-B Komisyon Üyeleri</title>
    <style>
        @page { margin: 15mm 15mm 15mm 15mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #0f172a; line-height: 1.45; }
        .ust { text-align: center; font-weight: bold; font-size: 11pt; color: #0f294a; margin-bottom: 14px; }
        .ek-kod { font-size: 9pt; font-weight: bold; color: #475569; margin-bottom: 6px; }
        .metin { text-align: justify; margin-bottom: 16px; font-size: 9.2pt; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 8.4pt; }
        th, td { border: 1px solid #334155; padding: 6px 7px; vertical-align: middle; text-align: left; }
        th { background: #e2e8f0; font-weight: bold; }
        .imza-row td { height: 52px; }
        .dipnot { font-size: 7.8pt; color: #334155; margin-top: 8px; line-height: 1.5; }
        .pb { page-break-before: always; }
    </style>
</head>
<body>
    @php
        $ay = (array) ($veri['yillik_ayarlar'] ?? []);
        $py = $ay['plan_yili'] ?? '2027';
        $hastane = $veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi';
        $baskan = $veri['oye_ekibi'][0] ?? [];
        $komisyon = (array) ($veri['hap_komisyonu'] ?? []);
    @endphp

    {{-- SAYFA 1: EK 3-A HAP ONAY SAYFASI (KILAVUZ v2 SAYFA 358 BİREBİR) --}}
    <div class="ek-kod">EK 3-A</div>
    <div class="ust">
        T.C.<br>
        SAĞLIK BAKANLIĞI<br><br>
        {{ $py }} YILI {{ mb_strtoupper(str_replace('T.C. Sağlık Bakanlığı ', '', $hastane), 'UTF-8') }}<br>
        HASTANE AFET VE ACİL DURUM PLANI (HAP)<br>
        ONAY SAYFASI
    </div>

    <div class="metin">
        Ekte sunulan Hastane Afet ve Acil Durum Planı (<strong>{{ $ay['sayfa_sayisi'] ?? '1443' }}</strong> Sayfa, EK 1–EK 4 eklerden oluşan ve dijital ortamda sunulan)
        EK 1'de sunulan HAP Hazırlama Komisyon Üyeleri tarafından hazırlanmış, EK 2'de sunulan Standart İnceleme Formuna uygun olarak inceleme makamı
        ({{ $ay['inceleme_makami'] ?? 'Kamu Hastaneleri Hizmetleri Başkanlığı' }}) tarafından incelenmiş, EK 3'te sunulan Standart Denetleme Formuna uygun olarak
        denetim makamı (Acil Sağlık Hizmetleri Başkanlığı) tarafından değerlendirilerek İl Sağlık Müdürü onayına sunulmuştur.
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:20%">Aşama</th>
                <th style="width:28%">Adı Soyadı</th>
                <th style="width:26%">Unvanı / Görevi</th>
                <th style="width:13%">Tarih</th>
                <th style="width:13%">İmzası</th>
            </tr>
        </thead>
        <tbody>
            <tr class="imza-row">
                <td><strong>HAZIRLAYAN *</strong></td>
                <td>{{ $baskan['asil_ad'] ?? '' }}</td>
                <td>Başhekim / HAP Başkanı</td>
                <td>.... / .... / {{ $py }}</td>
                <td></td>
            </tr>
            <tr class="imza-row">
                <td><strong>İNCELEYEN **</strong></td>
                <td></td>
                <td>Kamu Hastaneleri Hizmetleri Başkanı</td>
                <td>.... / .... / {{ $py }}</td>
                <td></td>
            </tr>
            <tr class="imza-row">
                <td><strong>DENETLEYEN ***</strong></td>
                <td></td>
                <td>Acil Sağlık Hizmetleri Başkanı</td>
                <td>.... / .... / {{ $py }}</td>
                <td></td>
            </tr>
            <tr class="imza-row">
                <td><strong>ONAYLAYAN</strong></td>
                <td></td>
                <td>Bursa İl Sağlık Müdürü</td>
                <td>.... / .... / {{ $py }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <div class="dipnot">
        <strong>EK 1:</strong> HAP Hazırlama Komisyon Üyeleri Listesi (1 Sayfa)<br>
        <strong>EK 2:</strong> Standart İnceleme Formu (İnceleme makamı tarafından doldurularak eklenecektir)<br>
        <strong>EK 3:</strong> Standart Denetleme Formu (Denetleme makamı tarafından doldurularak eklenecektir)<br><br>
        * Hazırlayan bölümü HAP Hazırlama Komisyonu adına HAP Başkanı tarafından imzalanacaktır.<br>
        ** İnceleyen bölümü kamu ve özel hastaneler için ilgili Başkan, üniversite hastaneleri için Rektör, belediye hastaneleri için Belediye Başkanı tarafından imzalanacaktır.<br>
        *** Afetlerde Sağlık Hizmetleri Biriminin bağlı olduğu Başkan tarafından imzalanacaktır.<br>
        <em>Not: Kılavuz v2 gereği iki nüsha düzenlenir; onaylanana kadar dijital gönderilir, onay sonrası yazılı/basılı doküman haline getirilir.</em>
    </div>

    {{-- SAYFA 2: EK 3-B HAP HAZIRLAMA KOMİSYON ÜYELERİ LİSTESİ (KILAVUZ v2 SAYFA 360 BİREBİR) --}}
    <div class="pb"></div>
    <div class="ek-kod">EK 3-B</div>
    <div class="ust" style="margin-bottom:8px">
        {{ mb_strtoupper($hastane, 'UTF-8') }}<br>
        {{ $py }} YILI HAP HAZIRLAMA KOMİSYON ÜYELERİ LİSTESİ
    </div>

    <table style="margin-bottom:8px;font-size:7.8pt">
        <tr>
            <td><strong>Doküman Kodu:</strong> {{ $ay['dokuman_kodu'] ?? 'AD.PL.01' }} / EK 3-B</td>
            <td><strong>Yürürlük Tarihi:</strong> {{ $ay['yayin_tarihi'] ?? '13.07.2021' }}</td>
            <td><strong>Revizyon No:</strong> {{ $ay['ana_plan_revizyon_no'] ?? '06' }}</td>
            <td><strong>Revizyon Tarihi:</strong> {{ $ay['ana_plan_revizyon_tarihi'] ?? $tarih }}</td>
        </tr>
    </table>

    <table style="font-size:7.9pt">
        <thead>
            <tr>
                <th style="width:6%">No</th>
                <th style="width:26%">Adı Soyadı</th>
                <th style="width:36%">Yönetmelik Md. 8 Zorunlu Görev / Unvanı</th>
                <th style="width:16%">HAP Sertifikası</th>
                <th style="width:16%">İmzası</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($komisyon as $idx => $k)
                <tr>
                    <td style="text-align:center">{{ $k['no'] ?? ($idx + 1) }}</td>
                    <td><strong>{{ $k['ad_soyad'] ?: '................................' }}</strong></td>
                    <td>{{ $k['zorunlu_gorev'] ?? '' }}</td>
                    <td>{{ $k['sertifika'] ?? '' }}</td>
                    <td style="height:24px"></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
