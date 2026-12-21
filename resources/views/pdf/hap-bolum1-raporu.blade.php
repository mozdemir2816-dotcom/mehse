<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>HAP Bölüm 1 — Fiziki, Klinik ve Envanter Tabloları</title>
    <style>
        @page { margin: 12mm 12mm 13mm 12mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 7.8pt; color: #0f172a; line-height: 1.35; }
        .antet { border-bottom: 2.5px solid #0f294a; padding-bottom: 6px; margin-bottom: 8px; text-align: center; }
        .antet-ust { font-size: 8pt; font-weight: bold; color: #475569; }
        .antet-baslik { font-size: 11pt; font-weight: bold; color: #0f294a; margin-top: 2px; }
        .bolum { background: #0f294a; color: #fff; font-weight: bold; padding: 4px 7px; margin: 8px 0 4px 0; font-size: 8.2pt; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 7px; font-size: 7.2pt; }
        th, td { border: 1px solid #cbd5e1; padding: 3.5px 5px; vertical-align: top; text-align: left; }
        th { background: #e2e8f0; font-weight: bold; }
        .num { text-align: right; white-space: nowrap; }
        .sayfa-basi { page-break-before: always; }
        .ok { color: #15803d; font-weight: bold; }
        .warn { color: #b45309; font-weight: bold; }
        .err { color: #dc2626; font-weight: bold; }
    </style>
</head>
<body>
    @php
        $py = $veri['yillik_ayarlar']['plan_yili'] ?? '2027';
        $t3 = (array) ($b1['tablo3_fiziki'] ?? []);
        $kbrn = (array) ($b1['kbrn_unitesi'] ?? []);
        $suOzet = (array) ($b1['su_deposu_ozet'] ?? []);
    @endphp
    <div class="antet">
        <div class="antet-ust">{{ $veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi' }}</div>
        <div class="antet-baslik">HAP {{ $py }} — BÖLÜM 1 FİZİKİ, KLİNİK VE ENVANTER TABLOLARI RAPORU</div>
        <div style="font-size:7.2pt;color:#64748b">Düzenleme Tarihi: {{ $tarih }} · Doküman Kodu: {{ $veri['yillik_ayarlar']['dokuman_kodu'] ?? 'AD.PL.01' }}</div>
    </div>

    <div class="bolum">1. HASTANE YÖNETİMİ ({{ count($b1['hastane_yonetimi'] ?? []) }} Yönetici)</div>
    <table>
        <thead><tr><th style="width:6%">No</th><th style="width:44%">Ad Soyad</th><th style="width:50%">Görevi</th></tr></thead>
        <tbody>
            @foreach ((array) ($b1['hastane_yonetimi'] ?? []) as $i => $y)
                <tr><td>{{ $y['no'] ?? ($i + 1) }}</td><td><strong>{{ $y['ad_soyad'] ?? '' }}</strong></td><td>{{ $y['gorev'] ?? '' }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <div class="bolum">2. TABLO 3 — BİNA FİZİKİ BİLGİLERİ &amp; OTOPARK (Arsa: {{ number_format((int) ($t3['toplam_arsa_m2'] ?? 0), 0, ',', '.') }} m²)</div>
    <table>
        <thead><tr><th>Bina</th><th class="num">Kat</th><th class="num">Taban (m²)</th><th class="num">Oturum (m²)</th><th class="num">Kapalı (m²)</th><th class="num">Asansör</th><th class="num">Yür. Merd.</th></tr></thead>
        <tbody>
            @foreach ((array) ($t3['binalar'] ?? []) as $b)
                <tr>
                    <td><strong>{{ $b['ad'] ?? '' }}</strong></td>
                    <td class="num">{{ $b['kat'] ?? 0 }}</td>
                    <td class="num">{{ number_format((int) ($b['taban_m2'] ?? 0), 0, ',', '.') }}</td>
                    <td class="num">{{ number_format((int) ($b['oturum_m2'] ?? 0), 0, ',', '.') }}</td>
                    <td class="num">{{ number_format((int) ($b['kapali_m2'] ?? 0), 0, ',', '.') }}</td>
                    <td class="num">{{ $b['asansor'] ?? 0 }}</td>
                    <td class="num">{{ $b['yuruyen_merdiven'] ?? 0 }}</td>
                </tr>
            @endforeach
            <tr style="background:#f1f5f9;font-weight:bold">
                <td>TOPLAM</td>
                <td class="num">—</td>
                <td class="num">{{ number_format($ozet['tablo3']['taban_m2'], 0, ',', '.') }}</td>
                <td class="num">{{ number_format($ozet['tablo3']['oturum_m2'], 0, ',', '.') }}</td>
                <td class="num">{{ number_format($ozet['tablo3']['kapali_m2'], 0, ',', '.') }}</td>
                <td class="num">{{ $ozet['tablo3']['asansor'] }}</td>
                <td class="num">{{ $ozet['tablo3']['yuruyen'] }}</td>
            </tr>
        </tbody>
    </table>

    <div class="bolum">3. 8.1.4 – 8.1.6 BLOK BAZLI YATAK, ODA &amp; POLİKLİNİK DAĞILIMI</div>
    <table>
        <thead><tr><th>Blok / Hastane</th><th class="num">Toplam Yatak</th><th class="num">YBÜ</th><th class="num">Klinik</th><th class="num">Oda</th><th class="num">1 Ytk.</th><th class="num">2 Ytk.</th><th class="num">Poliklinik</th></tr></thead>
        <tbody>
            @foreach ((array) ($b1['blok_dagilimi'] ?? []) as $bl)
                <tr>
                    <td><strong>{{ $bl['blok'] ?? '' }}</strong></td>
                    <td class="num">{{ $bl['toplam_yatak'] ?? 0 }}</td>
                    <td class="num">{{ $bl['ybu_yatak'] ?? 0 }}</td>
                    <td class="num">{{ $bl['klinik_yatak'] ?? 0 }}</td>
                    <td class="num">{{ $bl['oda_sayisi'] ?? 0 }}</td>
                    <td class="num">{{ $bl['tek_oda'] ?? 0 }}</td>
                    <td class="num">{{ $bl['cift_oda'] ?? 0 }}</td>
                    <td class="num">{{ $bl['poliklinik_oda'] ?? 0 }}</td>
                </tr>
            @endforeach
            <tr style="background:#f1f5f9;font-weight:bold">
                <td>TOPLAM</td>
                <td class="num">{{ $ozet['blok']['toplam_yatak'] }}</td>
                <td class="num">{{ $ozet['blok']['ybu_yatak'] }}</td>
                <td class="num">{{ $ozet['blok']['klinik_yatak'] }}</td>
                <td class="num">{{ $ozet['blok']['oda_toplam'] }}</td>
                <td class="num">—</td>
                <td class="num">—</td>
                <td class="num">{{ $ozet['blok']['poliklinik_toplam'] }}</td>
            </tr>
        </tbody>
    </table>

    <div class="bolum">4. 8.1.7 AMELİYATHANELER ({{ $ozet['ameliyathane']['toplam_oda'] }} Salon · {{ $ozet['ameliyathane']['aktif'] }} Aktif / {{ $ozet['ameliyathane']['pasif'] }} Pasif)</div>
    <table>
        <thead><tr><th>Bölüm</th><th class="num">Toplam</th><th class="num">Aktif</th><th class="num">Pasif</th><th>Bina / Kanat</th><th>Kat</th></tr></thead>
        <tbody>
            @foreach ((array) ($b1['ameliyathaneler'] ?? []) as $a)
                <tr><td><strong>{{ $a['ad'] ?? '' }}</strong></td><td class="num">{{ $a['toplam_oda'] ?? 0 }}</td><td class="num">{{ $a['aktif'] ?? 0 }}</td><td class="num">{{ $a['pasif'] ?? 0 }}</td><td>{{ $a['bina_kanat'] ?? '' }}</td><td>{{ $a['kat'] ?? '' }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <div class="sayfa-basi"></div>
    <div class="bolum">5. 8.1.8 YOĞUN BAKIMLAR LİSTESİ ({{ $ozet['ybu']['birim_sayisi'] }} Birim · {{ $ozet['ybu']['yatak_toplam'] }} Yatak · {{ $ozet['ybu']['ventilator_toplam'] }} Ventilatör)</div>
    <table>
        <thead><tr><th>Yoğun Bakım Adı</th><th style="width:14%">Seviyesi</th><th>Bulunduğu Yer</th><th class="num">Yatak</th><th class="num">Vent.</th></tr></thead>
        <tbody>
            @foreach ((array) ($b1['yogun_bakimlar'] ?? []) as $y)
                <tr><td><strong>{{ $y['adi'] ?? '' }}</strong></td><td>{{ $y['seviye'] ?? '' }}</td><td>{{ $y['konum'] ?? '' }}</td><td class="num">{{ $y['yatak'] ?? 0 }}</td><td class="num">{{ $y['ventilator'] ?? 0 }}</td></tr>
            @endforeach
            <tr style="background:#f1f5f9;font-weight:bold"><td colspan="3">TOPLAM</td><td class="num">{{ $ozet['ybu']['yatak_toplam'] }}</td><td class="num">{{ $ozet['ybu']['ventilator_toplam'] }}</td></tr>
        </tbody>
    </table>

    <div class="bolum">6. 8.1.15 SU DEPOLARI (Kullanım: {{ number_format($ozet['su']['kullanim_m3'], 0, ',', '.') }} m³ · Yangın: {{ number_format($ozet['su']['yangin_m3'], 0, ',', '.') }} m³ · Sığınak: {{ $ozet['su']['siginak_m3'] }} m³)</div>
    <table>
        <thead><tr><th style="width:6%">No</th><th style="width:16%">Bina</th><th>Depo</th><th style="width:16%">Tür</th><th class="num">Kapasite (m³)</th></tr></thead>
        <tbody>
            @foreach ((array) ($b1['su_depolari'] ?? []) as $st)
                <tr><td>{{ $st['no'] ?? '' }}</td><td>{{ $st['bina'] ?? '' }}</td><td>{{ $st['depo'] ?? '' }}</td><td>{{ $st['tur'] ?? '' }}</td><td class="num">{{ number_format((int) ($st['kapasite_m3'] ?? 0), 0, ',', '.') }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <div class="bolum">7. 8.1.16 KBRN ÜNİTESİ BİLGİLERİ ({{ $kbrn['durum'] ?? 'Aktif' }})</div>
    <table>
        <tbody>
            <tr><td><strong>Sorumlu Hekim</strong></td><td>{{ $kbrn['sorumlu_hekim'] ?? '' }}</td><td><strong>Sorumlu Hemşire</strong></td><td>{{ $kbrn['sorumlu_hemsire'] ?? '' }}</td></tr>
            <tr><td><strong>Atık Tankı</strong></td><td>{{ $kbrn['atik_tanki'] ?? '' }}</td><td><strong>Duş Başlığı</strong></td><td>{{ $kbrn['dus_basligi'] ?? '' }} Adet</td></tr>
            <tr><td><strong>C Tipi Tulum/Çizme</strong></td><td>{{ $kbrn['c_tipi_tulum_cift'] ?? '' }} Çift</td><td><strong>D Tipi Tulum/Çizme</strong></td><td>{{ $kbrn['d_tipi_tulum_cift'] ?? '' }} Çift</td></tr>
            <tr><td><strong>Sünger / Yumuşak Fırça</strong></td><td>{{ $kbrn['temizleme_sungeri'] ?? '' }} / {{ $kbrn['yumusak_firca'] ?? '' }}</td><td><strong>Göz Duşu / Gözlük</strong></td><td>{{ $kbrn['goz_dusu'] ?? '' }} / {{ $kbrn['koruyucu_gozluk'] ?? '' }} Adet</td></tr>
            <tr><td><strong>Yıkama / Transfer Sedyesi</strong></td><td>{{ $kbrn['yikama_sedyesi'] ?? '' }} / {{ $kbrn['transfer_sedyesi'] ?? '' }} Adet</td><td><strong>Tekerlekli Sand. / Paspas</strong></td><td>{{ $kbrn['tekerlekli_sandalye'] ?? '' }} / {{ $kbrn['ayakta_yikanma_paspas'] ?? '' }} Adet</td></tr>
        </tbody>
    </table>

    <div class="sayfa-basi"></div>
    <div class="bolum">8. ASANSÖRLER ENVANTERİ ({{ $ozet['asansor']['toplam'] }} Asansör · {{ $ozet['asansor']['sedye'] }} Sedye/Hasta · {{ $ozet['asansor']['yangin'] }} Yangın)</div>
    <table style="font-size:6.5pt">
        <thead><tr><th>Blok</th><th>No</th><th>Mac/Tel</th><th>Seri No</th><th>Mahal</th><th>Görevi</th><th>Katlar</th></tr></thead>
        <tbody>
            @foreach ((array) ($b1['asansorler'] ?? []) as $as)
                <tr>
                    <td><strong>{{ $as['blok'] ?? '' }}</strong></td>
                    <td>{{ $as['asansor_no'] ?? '' }}</td>
                    <td>{{ $as['mac_tel'] ?? '' }}</td>
                    <td>{{ $as['seri_no'] ?? '' }}</td>
                    <td>{{ $as['mahal'] ?? '' }}</td>
                    <td>{{ $as['gorevi'] ?? '' }}</td>
                    <td>{{ $as['katlar'] ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="bolum">9. BÖLÜM 1 OTOMATİK TUTARLILIK DENETİM ÖZETİ</div>
    <table>
        <thead><tr><th style="width:28%">Bölüm</th><th style="width:12%">Durum</th><th>Denetim Sonucu</th></tr></thead>
        <tbody>
            @foreach ($ozet['uyarilar'] as $u)
                <tr>
                    <td><strong>{{ $u['bolum'] }}</strong></td>
                    <td class="{{ $u['durum'] }}">{{ $u['durum'] === 'ok' ? 'UYUMLU' : ($u['durum'] === 'err' ? 'HATA' : 'TEYİT') }}</td>
                    <td>{{ $u['mesaj'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
