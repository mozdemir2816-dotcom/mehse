<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Yıllık HAP Eylem Planı &amp; Resmi Çizelgeler</title>
    <style>
        @page { margin: 14mm 14mm 15mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.6pt; color: #0f172a; line-height: 1.4; }
        .antet { border-bottom: 2.5px solid #0f294a; padding-bottom: 7px; margin-bottom: 10px; text-align: center; }
        .antet-ust { font-size: 8.3pt; font-weight: bold; color: #475569; }
        .antet-baslik { font-size: 11.5pt; font-weight: bold; color: #0f294a; margin-top: 3px; }
        .antet-alt { font-size: 8pt; color: #334155; margin-top: 2px; }
        .bolum { background: #0f294a; color: #fff; font-weight: bold; padding: 5px 8px; margin: 10px 0 6px 0; font-size: 9pt; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 8pt; }
        th, td { border: 1px solid #cbd5e1; padding: 4.5px 6px; vertical-align: top; text-align: left; }
        th { background: #e2e8f0; font-weight: bold; color: #0f172a; }
        .ok { color: #15803d; font-weight: bold; }
        .warn { color: #b45309; font-weight: bold; }
        .err { color: #dc2626; font-weight: bold; }
        .imza td { height: 68px; width: 33.3%; }
        .pb { page-break-before: always; }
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
        <div class="antet-baslik">{{ $ay['plan_yili'] ?? '2027' }} YILI HAP EYLEM PLANI, 72 SAAT ÖZ-YETERLİLİK VE RESMİ ÇİZELGELER</div>
        <div class="antet-alt">
            Dayanak: 18.03.2020 tarih ve 31072 sayılı RG HAP Uygulama Yönetmeliği (Md. 1, Md. 10/4, Md. 15) · Doküman: {{ $ay['dokuman_kodu'] ?? 'AD.PL.01' }} · Tarih: {{ $tarih }}
        </div>
    </div>

    <div class="bolum">1. YILLIK HAP EYLEM PLANI (YÖNETMELİK MD. 4/r &amp; MD. 10/4 — 15 OCAK TESLİM EKİ)</div>
    <table>
        <thead>
            <tr>
                <th style="width:9%">Kod</th>
                <th style="width:18%">Kategori</th>
                <th>Planlanan Yapısal / YORA / Eğitim / Tatbikat / İyileştirme Faaliyeti</th>
                <th style="width:20%">Sorumlu Birim</th>
                <th style="width:11%">Termin</th>
                <th style="width:12%">Durum</th>
            </tr>
        </thead>
        <tbody>
            @foreach ((array) ($veri['yillik_eylem_plani'] ?? []) as $ep)
                <tr>
                    <td><strong>{{ $ep['kod'] ?? '' }}</strong></td>
                    <td>{{ $ep['kategori'] ?? '' }}</td>
                    <td>{{ $ep['faaliyet'] ?? '' }}</td>
                    <td>{{ $ep['sorumlu'] ?? '' }}</td>
                    <td>{{ $ep['termin'] ?? '' }}</td>
                    <td><strong>{{ $ep['durum'] ?? '' }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="bolum">2. İLK 72 SAAT KENDİ KENDİNE YETERLİLİK VE KAPASİTE ÖZETİ (YÖNETMELİK MD. 1 · SKOR: %{{ $analiz72['yeterlilik_yuzde'] ?? 0 }})</div>
    <table>
        <thead>
            <tr>
                <th style="width:28%">Kritik Kaynak / Altyapı</th>
                <th style="width:24%">Mevcut Kapasite</th>
                <th style="width:20%">72 Saat / Mevzuat Hedefi</th>
                <th style="width:10%">Durum</th>
                <th>Değerlendirme Notu</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($analiz72['kalemler'] ?? [] as $k)
                <tr>
                    <td><strong>{{ $k['ad'] }}</strong></td>
                    <td>{{ $k['deger'] }}</td>
                    <td>{{ $k['hedef'] }}</td>
                    <td class="{{ $k['durum'] }}">{{ $k['durum'] === 'ok' ? 'Yeterli' : ($k['durum'] === 'warn' ? 'Kısmi' : 'Eksik') }}</td>
                    <td>{{ $k['not'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="pb"></div>
    <div class="bolum">3. TABLO 1 — HAP DAĞITIM ÇİZELGESİ (İÇ VE DIŞ PAYLAŞIM · KILAVUZ v2 SAYFA 15)</div>
    <table>
        <thead>
            <tr>
                <th style="width:14%">Tür</th>
                <th>Birim / Kurum</th>
                <th style="width:8%">Adet</th>
                <th style="width:10%">Basılı</th>
                <th style="width:10%">Dijital</th>
                <th style="width:26%">Paylaşım / KVKK Notu</th>
            </tr>
        </thead>
        <tbody>
            @foreach ((array) ($veri['dagitim_cizelgesi'] ?? []) as $dc)
                <tr>
                    <td><strong>{{ $dc['tip'] ?? '' }}</strong></td>
                    <td>{{ $dc['birim'] ?? '' }}</td>
                    <td>{{ $dc['adet'] ?? 1 }}</td>
                    <td>{{ ! empty($dc['basili']) ? 'Evet' : 'Hayır' }}</td>
                    <td>{{ ! empty($dc['dijital']) ? 'Evet' : 'Hayır' }}</td>
                    <td>{{ $dc['not'] ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="bolum">4. TABLO 2 — DEĞİŞİKLİK VE GÜNCELLEME KAYIT ÇİZELGESİ (KILAVUZ v2 SAYFA 16)</div>
    <table>
        <thead>
            <tr>
                <th style="width:6%">No</th>
                <th>Konusu</th>
                <th style="width:16%">Değişikliğin İşlendiği Tarih</th>
                <th style="width:26%">Değişikliği İşleyen (Adı Soyadı / Görevi)</th>
                <th style="width:12%">İmzası</th>
            </tr>
        </thead>
        <tbody>
            {{-- Kılavuz Tablo 2: gerçek plan değişiklikleri (degisiklik_kayitlari); yazılım kayıt geçmişi değil --}}
            @forelse ((array) ($veri['degisiklik_kayitlari'] ?? []) as $idx => $dk)
                <tr>
                    <td>{{ $dk['no'] ?? $idx + 1 }}</td>
                    <td><strong>{{ $dk['konu'] ?? '' }}</strong></td>
                    <td>{{ $dk['tarih'] ?? '' }}</td>
                    <td>{{ $dk['isleyen'] ?? '' }}</td>
                    <td></td>
                </tr>
            @empty
                <tr><td colspan="5">Bu plan yılında işlenmiş değişiklik yok.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="imza">
        <tr>
            <td>
                <strong>HAZIRLAYAN (HAP OFİSİ)</strong><br><br>
                Sinan EMRE / Filiz ÇAĞLAR<br>
                Tarih: {{ $tarih }} · İmza:
            </td>
            <td>
                <strong>ONAYLAYAN (HAP BAŞKANI)</strong><br><br>
                {{ $baskan['asil_ad'] ?? 'Başhekim' }}<br>
                Tarih: {{ $tarih }} · İmza:
            </td>
            <td>
                <strong>İNCELEME MAKAMI (KHHB)</strong><br><br>
                {{ $ay['inceleme_makami'] ?? 'Kamu Hastaneleri Hiz. Bşk.' }}<br>
                Tarih / İmza:
            </td>
        </tr>
    </table>
</body>
</html>
