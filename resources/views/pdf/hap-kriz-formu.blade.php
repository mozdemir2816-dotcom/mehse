<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>{{ $meta['baslik'] }}</title>
    <style>
        @page { margin: 14mm 14mm 15mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #0f172a; line-height: 1.42; }
        .antet { border-bottom: 2.5px solid #0f294a; padding-bottom: 7px; margin-bottom: 10px; text-align: center; }
        .antet-ust { font-size: 8.4pt; font-weight: bold; color: #475569; }
        .antet-baslik { font-size: 11.5pt; font-weight: bold; color: #0f294a; margin-top: 3px; }
        .antet-alt { font-size: 8pt; color: #334155; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 8.3pt; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 7px; vertical-align: top; text-align: left; }
        th { background: #e2e8f0; font-weight: bold; color: #0f172a; }
        .lbl { background: #f1f5f9; font-weight: bold; width: 24%; }
        .bolum { background: #0f294a; color: #fff; font-weight: bold; padding: 5px 8px; margin: 10px 0 6px 0; font-size: 9pt; }
        .kutu { border: 1px solid #cbd5e1; padding: 8px; margin-bottom: 8px; white-space: pre-line; font-size: 8.5pt; }
        .imza td { height: 68px; width: 50%; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 3px; font-weight: bold; font-size: 8pt; background: #dc2626; color: #fff; }
    </style>
</head>
<body>
    @php
        $ay = (array) ($veri['yillik_ayarlar'] ?? []);
        $oye = (array) ($veri['oye_ekibi'] ?? []);
        $baskan = $oye[0] ?? [];
    @endphp

    <div class="antet">
        <div class="antet-ust">{{ $veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi' }}</div>
        <div class="antet-baslik">{{ $meta['baslik'] }}</div>
        <div class="antet-alt">
            Doküman Kodu: <strong>{{ $meta['kod'] }}</strong> · Plan Yılı: {{ $ay['plan_yili'] ?? '2027' }} ·
            Tür: <strong>{{ $olay['tur'] ?? 'Tatbikat' }}</strong> · Düzenleme: {{ $tarihSaat }}
        </div>
    </div>

    <table>
        <tr>
            <td class="lbl">Olay / Tatbikat Adı</td>
            <td><strong>{{ $olay['olay_adi'] ?: '—' }}</strong></td>
            <td class="lbl">AMP Seviyesi</td>
            <td><span class="badge">{{ $olay['amp_seviyesi'] ?? 'Seviye 2' }}</span></td>
        </tr>
        <tr>
            <td class="lbl">Renk Kodu / Senaryo</td>
            <td>{{ $olay['renk_kodu'] ?? '—' }}</td>
            <td class="lbl">Başlangıç / Bitiş</td>
            <td>{{ $olay['baslangic_zamani'] ?: $tarihSaat }} @if(!empty($olay['bitis_zamani'])) / {{ $olay['bitis_zamani'] }} @endif</td>
        </tr>
        <tr>
            <td class="lbl">OYM Konumu</td>
            <td>Ana: {{ $ay['oym_ana_konumu'] ?? '—' }}<br>Alt: {{ $ay['oym_alternatif_konumu'] ?: '—' }}</td>
            <td class="lbl">Yaralı / Ölü Sayısı</td>
            <td>Yaralı: <strong>{{ (int) ($olay['yarali_sayisi'] ?? 0) }}</strong> · Ölü: <strong>{{ (int) ($olay['olu_sayisi'] ?? 0) }}</strong></td>
        </tr>
    </table>

    @if ($formTipi === 'form03')
        <div class="bolum">1. OLAY TANIMI VE YAPILAN İLK MÜDAHALE</div>
        <div class="kutu">{{ $olay['olay_ozeti'] ?: 'Olay özeti girilmedi.' }}</div>

        <div class="bolum">2. RESMİ BİLDİRİM HATLARI (112 AÇM / KKM / İL SAKOM)</div>
        <table>
            <tr><td class="lbl">İl / İlçe</td><td>Bursa / Nilüfer</td><td class="lbl">Bilgi Veren</td><td>{{ $olay['bilgi_veren'] ?? 'HAP Ofisi' }}</td></tr>
            <tr><td class="lbl">112 AÇM / KKM</td><td>112 Acil Çağrı Merkezi</td><td class="lbl">Afete Özel Tel</td><td>{{ $ay['afete_ozel_telefon'] ?: '+90 224 975 00 00' }}</td></tr>
            <tr><td class="lbl">İl SAKOM</td><td>Bursa İl Sağlık Müdürlüğü — Acil Sağlık Hizmetleri Başkanlığı</td><td class="lbl">Bildirim Saati</td><td>{{ $tarihSaat }}</td></tr>
        </table>
    @elseif ($formTipi === 'form04')
        <div class="bolum">OYM OPERASYON KAYIT VE DAKİKA-DAKİKA KARAR GÜNLÜĞÜ</div>
        <table>
            <thead>
                <tr>
                    <th style="width:15%">Tarih / Saat</th>
                    <th style="width:20%">Birim / Pozisyon</th>
                    <th>Alınan Karar, Temel Sorun, Verilen Talimat ve Bildirimler</th>
                </tr>
            </thead>
            <tbody>
                @forelse ((array) ($olay['karar_gunlugu'] ?? []) as $k)
                    <tr>
                        <td style="font-family:monospace">{{ $k['saat'] ?? '' }}</td>
                        <td><strong>{{ $k['pozisyon'] ?? '' }}</strong><br>{{ $k['birim'] ?? '' }}</td>
                        <td>{{ $k['karar'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">Henüz operasyon kayıt satırı eklenmedi.</td></tr>
                @endforelse
            </tbody>
        </table>
    @elseif ($formTipi === 'form06')
        <div class="bolum">1. OLAY ÖZETİ VE STRATEJİK DEĞERLENDİRME</div>
        <div class="kutu">{{ $olay['olay_ozeti'] ?: 'Olay özeti girilmedi.' }}</div>

        <div class="bolum">2. OPERASYONEL DÖNEM HEDEFLERİ (0–2 SAAT)</div>
        <div class="kutu">{{ $olay['hedefler_0_2'] ?: '—' }}</div>

        <div class="bolum">3. OPERASYONEL DÖNEM HEDEFLERİ (2–6 SAAT)</div>
        <div class="kutu">{{ $olay['hedefler_2_6'] ?: '—' }}</div>

        <div class="bolum">4. AKTİF OYE YÖNETİM KADROSU (FORM-01 ÖZETİ)</div>
        <table>
            <thead><tr><th>Kod</th><th>HAP Görevi</th><th>Asil Yönetici</th><th>Yedek Yönetici</th></tr></thead>
            <tbody>
                @foreach ($oye as $m)
                    <tr>
                        <td>{{ $m['id'] ?? '' }}</td>
                        <td><strong>{{ $m['gorev'] ?? '' }}</strong></td>
                        <td>{{ $m['asil_ad'] ?? '' }}</td>
                        <td>{{ $m['yedek_ad'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif ($formTipi === 'form32')
        <div class="bolum">1. ACİL MÜDAHALE PLANI (AMP) SONLANDIRMA KARARI</div>
        <div class="kutu">
            Olay / Tatbikat: {{ $olay['olay_adi'] ?: '—' }} ({{ $olay['tur'] ?? 'Tatbikat' }})
            Başlangıç: {{ $olay['baslangic_zamani'] ?: '—' }} · Sonlandırma Zamanı: {{ $olay['bitis_zamani'] ?: $tarihSaat }}
            Sonuç / Değerlendirme: {{ $olay['olay_ozeti'] ?: 'Tehlike sona ermiş olup hastanemiz kademeli olarak olağan hizmet düzenine geçmiştir.' }}
        </div>
        <div class="bolum">2. SONLANDIRMA KONTROL ADIMLARI (KILAVUZ v2 BÖLÜM 3)</div>
        <table>
            <tr><td class="lbl">Tıbbi Kapasite</td><td>Artırılan yatak ve geçici triyaj alanları kademeli kapatıldı; normal poliklinik/ameliyathane düzenine geçildi.</td></tr>
            <tr><td class="lbl">Personel &amp; Psikososyal</td><td>Görevli personel dinlendirme ve psikososyal destek yönlendirmeleri (SOP-13) başlatıldı.</td></tr>
            <tr><td class="lbl">Hasar &amp; Stok</td><td>Tesis sistemleri (Form-05) son kontrolü yapıldı; eksilen afet stoklarının ikmali (Lojistik/Finans) başlatıldı.</td></tr>
            <tr><td class="lbl">Resmi Bildirim</td><td>AMP sonlandırma kararı İl SAKOM, 112 KKM ve tüm hastane birimlerine duyuruldu; Form-33 raporlama süreci başladı.</td></tr>
        </table>
    @endif

    <table class="imza">
        <tr>
            <td>
                <strong>DÜZENLEYEN (OYM / PLANLAMA / HAP OFİSİ)</strong><br><br>
                Ad Soyad: .........................................<br>
                Tarih / Saat: {{ $tarihSaat }} · İmza:
            </td>
            <td>
                <strong>ONAYLAYAN (HAP BAŞKANI)</strong><br><br>
                {{ $baskan['asil_ad'] ?? 'Başhekim' }} ({{ $baskan['asil_unvan'] ?? 'Başhekim' }})<br>
                Tarih / Saat: {{ $tarihSaat }} · İmza:
            </td>
        </tr>
    </table>
</body>
</html>
