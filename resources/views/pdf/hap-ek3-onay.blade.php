<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>EK 3-A HAP Onay Sayfası ve EK 3-B Komisyon Üyeleri Listesi</title>
    <style>
        @page { margin: 15mm 15mm 14mm 15mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #000; line-height: 1.45; }
        .ek-kod { font-size: 9pt; font-weight: bold; text-align: right; margin-bottom: 4px; }
        .ust { text-align: center; font-weight: bold; font-size: 11.5pt; margin-bottom: 14px; line-height: 1.45; }
        .metin { text-align: justify; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #000; padding: 5px 7px; vertical-align: middle; text-align: left; }
        th { background: #e5e7eb; font-weight: bold; text-align: center; font-size: 8.8pt; }
        .onay td { height: 64px; }
        .onay td.asama { text-align: center; font-size: 8.8pt; }
        .onay td.tarih { text-align: center; white-space: nowrap; }
        .dipnot { font-size: 8pt; margin-top: 12px; line-height: 1.55; }
        .kunye td { font-size: 8pt; padding: 4px 6px; }
        .liste td { height: 21px; padding: 3px 6px; font-size: 8.4pt; }
        .liste td.no { text-align: center; }
        .pb { page-break-before: always; }
    </style>
</head>
<body>
    @php
        // Türkçe büyük harf: mb_strtoupper "i"yi "I" yapar, önce "i" → "İ"
        $buyuk = fn (string $s) => mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $s), 'UTF-8');
        $ay = (array) ($veri['yillik_ayarlar'] ?? []);
        $py = $ay['plan_yili'] ?? '2027';
        $hastane = trim(str_replace(['T.C. Sağlık Bakanlığı', 'T.C. SAĞLIK BAKANLIĞI'], '', $veri['hastane_adi'] ?? 'Bursa Şehir Hastanesi'));
        $komisyon = (array) ($veri['hap_komisyonu'] ?? []);
        $satirlar = \App\Support\HapKolaylikServisi::ek3bSatirlari($komisyon);
        // Hazırlayan: komisyondaki Başhekim (HAP Başkanı); yoksa OYE başkanı
        $baskanAd = '';
        foreach ($komisyon as $k) {
            if (str_starts_with(mb_strtolower((string) ($k['zorunlu_gorev'] ?? ''), 'UTF-8'), 'başhekim') && ! str_contains(mb_strtolower((string) $k['zorunlu_gorev'], 'UTF-8'), 'yardımcı')) {
                $baskanAd = trim(explode('/', (string) ($k['ad_soyad'] ?? ''))[0]);
                break;
            }
        }
        $baskanAd = $baskanAd !== '' ? $baskanAd : (string) ($veri['oye_ekibi'][0]['asil_ad'] ?? '');
        $satirSayisi = max(20, count($satirlar));
    @endphp

    {{-- EK 3-A HAP ONAY SAYFASI — Kılavuz v2 s. 358 metni; düzen hastanenin onaylı EK 3-A sayfasına göre --}}
    <div class="ek-kod">EK 3-A</div>
    <div class="ust">
        T.C.<br>
        SAĞLIK BAKANLIĞI<br><br>
        {{ $py }} YILI {{ $buyuk($hastane) }}<br>
        HASTANE AFET VE ACİL DURUM PLANI (HAP)<br>
        ONAY SAYFASI
    </div>

    <div class="metin">
        Ekte sunulan Hastane Afet ve Acil Durum Planı ({{ $ay['sayfa_sayisi'] ?? '1443' }} Sayfa ve {{ $ay['ek_sayisi'] ?? '29' }} adet Eklerden oluşan ve dijital ortamda sunulan)
        EK 1'de sunulan HAP Hazırlama Komisyon Üyeleri tarafından hazırlanmış, EK 2'de sunulan Standart İnceleme Formuna uygun olarak inceleme makamı
        tarafından incelenmiş, EK 3'te sunulan Standart Denetleme Formuna uygun olarak denetim makamı tarafından hazırlanarak İl Sağlık Müdürü onayına sunulmuştur.
    </div>

    <table class="onay">
        <thead>
            <tr>
                <th style="width:24%"></th>
                <th style="width:34%">Adı Soyadı<br>Unvanı / Görevi</th>
                <th style="width:18%">Tarih</th>
                <th style="width:24%">İmzası</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="asama"><strong>HAZIRLAYAN *</strong><br>{{ $hastane }}</td>
                <td style="text-align:center">{{ $baskanAd }}<br>Hastane Başhekimi</td>
                <td class="tarih">.... / .... / {{ $py }}</td>
                <td></td>
            </tr>
            <tr>
                <td class="asama"><strong>İNCELEYEN **</strong><br>Kamu Hastaneleri Hizmetleri Başkanlığı</td>
                <td></td>
                <td class="tarih">.... / .... / {{ $py }}</td>
                <td></td>
            </tr>
            <tr>
                <td class="asama"><strong>DENETLEYEN ***</strong></td>
                <td></td>
                <td class="tarih">.... / .... / {{ $py }}</td>
                <td></td>
            </tr>
            <tr>
                <td class="asama"><strong>ONAYLAYAN</strong><br>Bursa İl Sağlık Müdürlüğü</td>
                <td></td>
                <td class="tarih">.... / .... / {{ $py }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <div class="dipnot">
        EK1: HAP Hazırlama Komisyon Üyeleri Listesi (1 Sayfa)<br>
        EK2: Standart İnceleme Formu (İnceleme makamı tarafından doldurularak eklenecektir)<br>
        EK3: Standart Denetleme Formu (Denetleme makamı tarafından doldurularak eklenecektir)<br><br>
        *Hazırlayan bölümü HAP Hazırlama Komisyonu adına HAP Başkanı tarafından imzalanacaktır.<br>
        **İnceleyen bölümü kamu ve özel hastaneler için ilgili Başkan, üniversite hastaneleri için Rektör, belediye hastaneleri için Belediye Başkanı tarafından imzalanacaktır.<br>
        ***Afetlerde Sağlık Hizmetleri Biriminin bağlı olduğu başkan tarafından imzalanacaktır.<br><br>
        Onay A4 formatında ıslak imzalı olarak sunulmuştur.
    </div>

    {{-- EK 3-B HAP HAZIRLAMA KOMİSYON ÜYELERİ LİSTESİ — Kılavuz v2 s. 360 sütunları --}}
    <div class="pb"></div>
    <div class="ek-kod">EK 3-B</div>
    <div class="ust" style="margin-bottom:10px">
        {{ $buyuk($hastane) }}<br>
        {{ $py }} YILI HAP HAZIRLAMA KOMİSYON ÜYELERİ LİSTESİ
    </div>

    <table class="kunye" style="margin-bottom:8px">
        <tr>
            <td style="width:24%"><strong>Doküman Kodu:</strong> {{ $ay['dokuman_kodu'] ?? 'AD.PL.01' }}/EK 3-B</td>
            <td><strong>Yürürlük Tarihi:</strong> {{ $ay['yayin_tarihi'] ?? '' }}</td>
            <td><strong>Revizyon No:</strong> {{ $ay['ana_plan_revizyon_no'] ?? '' }}</td>
            <td><strong>Revizyon Tarihi:</strong> {{ $ay['ana_plan_revizyon_tarihi'] ?? $tarih }}</td>
            <td><strong>Sayfa No:</strong> 1 / 1</td>
        </tr>
    </table>

    <table class="liste">
        <thead>
            <tr>
                <th style="width:6%">Sıra<br>No</th>
                <th style="width:27%">Adı Soyadı</th>
                <th style="width:37%">Unvanı / Görevi</th>
                <th style="width:13%">Çalıştığı Birim</th>
                <th style="width:17%">İmzası</th>
            </tr>
        </thead>
        <tbody>
            @for ($i = 0; $i < $satirSayisi; $i++)
                <tr>
                    <td class="no">{{ $i + 1 }}</td>
                    <td>{{ $satirlar[$i]['ad'] ?? '' }}</td>
                    <td>{{ $satirlar[$i]['gorev'] ?? '' }}</td>
                    <td></td>
                    <td></td>
                </tr>
            @endfor
        </tbody>
    </table>
</body>
</html>
