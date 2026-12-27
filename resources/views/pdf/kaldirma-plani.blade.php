<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 16px 20px; }
    * { font-family: "DejaVu Sans", sans-serif; box-sizing: border-box; }
    body { margin: 0; color: #1e293b; font-size: 8.3px; line-height: 1.32; }
    table { width: 100%; border-collapse: collapse; }
    .ust { border: 1px solid #cbd5e1; margin-bottom: 6px; }
    .ust td { padding: 4px 7px; vertical-align: middle; }
    .ust .logo { width: 19%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust .logo img { max-height: 26px; max-width: 110px; }
    .ust .baslik { text-align: center; border-right: 1px solid #cbd5e1; }
    .ust h1 { margin: 0; font-size: 12px; color: #0f294a; letter-spacing: .2px; }
    .ust .alt { font-size: 7.8px; color: #475569; margin-top: 1px; }
    .ust .meta { width: 26%; font-size: 7.4px; line-height: 1.35; }
    .bolum { background: #0f294a; color: #ffffff; font-weight: bold; font-size: 8.2px; padding: 3px 7px; margin-top: 6px; }
    .tablo td, .tablo th { border: 1px solid #cbd5e1; padding: 3px 5px; }
    .tablo th { background: #f1f5f9; font-weight: bold; text-align: left; color: #0f294a; }
    .tablo td.et { background: #f8fafc; font-weight: bold; color: #334155; width: 17%; }
    .rozet { display: inline-block; padding: 2px 6px; border-radius: 3px; font-weight: bold; font-size: 7.8px; }
    .r-yesil { background: #dcfce7; color: #15803d; border: 1px solid #86efac; }
    .r-sari { background: #fef3c7; color: #b45309; border: 1px solid #fcd34d; }
    .r-kirmizi { background: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5; }
    .uyari-kutu { margin-top: 4px; padding: 4px 7px; border-radius: 3px; font-size: 7.6px; }
    .uyari-kirmizi { background: #fef2f2; border: 1px solid #f87171; color: #991b1b; }
    .uyari-sari { background: #fffbeb; border: 1px solid #fbbf24; color: #92400e; }
    .sema-kutu { border: 1px solid #cbd5e1; border-top: 0; padding: 4px; text-align: center; background: #ffffff; }
    .sema-kutu img { width: 100%; max-height: 195px; height: auto; }
    .kl-durum { text-align: center; font-weight: bold; width: 11%; }
    .ok { color: #15803d; }
    .no { color: #b91c1c; }
    .muaf { color: #64748b; }
    .eksik { color: #9a3412; font-style: italic; }
    .imza { margin-top: 6px; }
    .imza td { border: 1px solid #94a3b8; width: 20%; height: 54px; padding: 4px; vertical-align: top; text-align: center; font-size: 7.3px; }
    .imza .rol { font-weight: bold; color: #0f294a; border-bottom: 1px dashed #cbd5e1; padding-bottom: 2px; margin-bottom: 3px; }
    .alt-hash { margin-top: 5px; font-size: 6.7px; color: #64748b; text-align: right; font-family: "DejaVu Sans Mono", monospace; }
</style>
</head>
<body>
@php
    $mehseLogo = \App\Support\MarkaLogosu::logoDataUri();
    $mehseSembol = \App\Support\MarkaLogosu::sembolDataUri();
    $belgeNo = $plan->belgeNo();
    $belgeHash = $plan->belgeHash();
    $riskSinif = 'r-'.($hesap['risk_seviyesi'] ?? 'yesil');
    $sapan = $hesap['sapan'] ?? [];
    $kl = $plan->kontrol_listesi ?? [];
    $imz = $plan->imzalar ?? [];
    $yd = $plan->ekVeriler()['yuk_degerlendirme'] ?? [];
    $yukSekliAd = \App\Models\KaldirmaPlani::YUK_SEKILLERI[$yd['yuk_sekli'] ?? 'kutu_dikdortgen'] ?? 'Standart Kutu';
    $boyutParca = [];
    foreach (['uzunluk_m', 'genislik_m', 'yukseklik_m'] as $bk) {
        if (filled($yd[$bk] ?? null) && (float) $yd[$bk] > 0) {
            $boyutParca[] = number_format((float) $yd[$bk], 1, ',', '.');
        }
    }
    $boyutMetin = count($boyutParca) > 0 ? implode(' × ', $boyutParca).' m' : null;
    $vincTipiAd = \App\Models\KaldirmaPlani::VINC_TIPLERI[$plan->vinc_tipi] ?? $plan->vinc_tipi;
    $sapanTipiAd = \App\Models\KaldirmaPlani::SAPAN_TIPLERI[$sapan['tip'] ?? ''] ?? ($sapan['tip'] ?? '—');
    $durumAd = \App\Models\KaldirmaPlani::DURUMLAR[$plan->durum] ?? $plan->durum;
    $kaldirmaSinifi = $hesap['kaldirma_sinifi'] ?? $plan->kaldirma_sinifi ?? 'standart';
    $riskAd = match ($hesap['risk_seviyesi'] ?? 'yesil') {
        'kirmizi' => 'KIRMIZI',
        'sari' => 'SARI',
        default => 'YEŞİL',
    };
@endphp

<table class="ust">
    <tr>
        <td class="logo">
            @if ($mehseLogo)<img src="{{ $mehseLogo }}" alt="MEHSE">@endif
        </td>
        <td class="baslik">
            <h1>KALDIRMA PLANI (LIFTING PLAN) SAHA FORMU</h1>
            <div class="alt">İş Ekipmanlarının Kullanımında Sağlık ve Güvenlik Şartları Yönetmeliği · Ek-III Md. 2.2</div>
        </td>
        <td class="meta">
            <strong>Belge No:</strong> {{ $belgeNo }}<br>
            <strong>Plan Tarihi:</strong> {{ $plan->plan_tarihi?->format('d.m.Y') ?? '—' }}<br>
            <strong>Durum:</strong>
            @if ($hesap['kaldirma_yasak'])
                <span class="no"><strong>ONAYLANAMAZ (ENGEL)</strong></span>
            @else
                {{ $durumAd }}
            @endif
            · <strong>Sınıf:</strong> {{ $kaldirmaSinifi === 'kritik' ? 'KRİTİK' : 'Standart' }}
        </td>
    </tr>
</table>

<div class="bolum">1. İŞYERİ, OPERASYON VE VİNÇ KÜNYESİ</div>
<table class="tablo">
    <tr>
        <td class="et">İşyeri / Firma</td>
        <td style="width:33%">{{ $firma?->unvan ?: '—' }}</td>
        <td class="et">Plan Adı</td>
        <td>{{ $plan->plan_adi }}</td>
    </tr>
    <tr>
        <td class="et">Çalışma Alanı</td>
        <td>{{ $plan->calisma_alani ?: '—' }}</td>
        <td class="et">Yük Tanımı &amp; Şekli</td>
        <td>
            {{ $plan->yuk_tanimi ?: '—' }} · <strong>{{ $yukSekliAd }}</strong>@if ($boyutMetin) ({{ $boyutMetin }}) @endif
            @if (! empty($yd['yuk_tarifi']))<br><span style="color:#475569">{{ $yd['yuk_tarifi'] }}</span>@endif
            @if (! empty($yd['keskin_kenar']))<br><span style="color:#b45309;font-weight:bold">Keskin Kenar: Sapan koruyucu / köşe pedi zorunludur.</span>@endif
        </td>
    </tr>
    <tr>
        <td class="et">Vinç Tipi / Adı</td>
        <td>{{ $vincTipiAd }} — @if ($plan->vinc_adi){{ $plan->vinc_adi }}@else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif</td>
        <td class="et">Seri No / Vize</td>
        <td>
            @if ($plan->vinc_seri_no){{ $plan->vinc_seri_no }}@else<span class="eksik">Belirtilmedi</span>@endif ·
            Vize: @if ($plan->vinc_vize_tarihi){{ $plan->vinc_vize_tarihi->format('d.m.Y') }}@else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif
            @if (in_array($plan->vinc_vize_durumu, ['dolmus', 'uygun_degil'], true))
                <span class="no">(GEÇERSİZ!)</span>
            @endif
        </td>
    </tr>
</table>

<div class="bolum">2. YÜK, KAPASİTE VE SAPAN AÇI HESABI</div>
<table class="tablo">
    <tr>
        <th>Net Yük</th>
        <th>Dara (Kanca/Sapan)</th>
        <th>Toplam Brüt Yük</th>
        <th>Vinç Kapasitesi (R'de)</th>
        <th>Doluluk Oranı &amp; Risk</th>
    </tr>
    <tr>
        <td>{{ number_format($hesap['yuk_agirligi_kg'], 0, ',', '.') }} kg</td>
        <td>{{ number_format($hesap['dara_agirligi_kg'], 0, ',', '.') }} kg</td>
        <td><strong>{{ number_format($hesap['toplam_yuk_kg'], 0, ',', '.') }} kg</strong></td>
        <td><strong>{{ number_format($hesap['vinc_kapasitesi_kg'], 0, ',', '.') }} kg</strong></td>
        <td>
            <span class="rozet {{ $riskSinif }}">
                %{{ number_format($hesap['doluluk_orani'], 1, ',', '.') }} — {{ $hesap['kaldirma_yasak'] ? 'KALDIRMA YAPILAMAZ' : $riskAd }}
            </span>
        </td>
    </tr>
    <tr>
        <td class="et">Geometri</td>
        <td colspan="2">
            Yarıçap (R): <strong>{{ number_format((float) $plan->calisma_yaricapi_m, 1, ',', '.') }} m</strong> ·
            Bom (L): <strong>{{ number_format((float) $plan->bom_uzunlugu_m, 1, ',', '.') }} m</strong> ·
            Yükseklik (H): <strong>{{ number_format((float) $plan->kaldirma_yuksekligi_m, 1, ',', '.') }} m</strong>
            @if ($hesap['bom_acisi_derece'] !== null) · Açı: <strong>{{ number_format($hesap['bom_acisi_derece'], 1, ',', '.') }}°</strong>@endif
        </td>
        <td class="et">Sapan &amp; Aksesuar</td>
        <td>
            {{ $sapanTipiAd }} · <strong>{{ $sapan['kol_sayisi'] ?? 2 }} kol / {{ $sapan['sapan_acisi_derece'] ?? 45 }}°</strong>
            (M={{ number_format((float) ($sapan['aci_katsayisi'] ?? 1), 1, ',', '.') }})
            @if (($sapan['etkin_kapasite_kg'] ?? 0) > 0)
                · Etkin WLL: <strong>{{ number_format((float) $sapan['etkin_kapasite_kg'], 0, ',', '.') }} kg</strong>
                (%{{ number_format((float) ($sapan['sapan_doluluk_orani'] ?? 0), 1, ',', '.') }})
            @endif
            @if (! empty($sapan['onerilen_wll_metin']))
                <br><span class="no"><strong>Üst Sınıf Öneri:</strong> {{ $sapan['onerilen_wll_metin'] }}</span>
            @endif
        </td>
    </tr>
</table>

@foreach ($hesap['uyarilar'] as $u)
    <div class="uyari-kutu {{ $u['seviye'] === 'kirmizi' ? 'uyari-kirmizi' : 'uyari-sari' }}">
        <strong>{{ $u['seviye'] === 'kirmizi' ? 'UYARI / ENGEL:' : 'DİKKAT:' }}</strong> {{ $u['mesaj'] }}
    </div>
@endforeach

<div class="bolum">3. 2B YAN KESİT KALDIRMA ŞEMASI — {{ $vincTipiAd }} @if (! empty($fotoUri)) &amp; SAHA REFERANS FOTOĞRAFI @endif</div>
<div class="sema-kutu">
    @if (! empty($fotoUri))
        <table style="width:100%;border-collapse:collapse">
            <tr>
                <td style="width:68%;padding:0 4px 0 0;vertical-align:middle;border:0">
                    <img src="{{ $semaUri }}" alt="2B Kaldırma Şeması" style="width:100%;max-height:185px;height:auto">
                </td>
                <td style="width:32%;padding:0 0 0 4px;vertical-align:middle;text-align:center;border-left:1px dashed #cbd5e1">
                    <div style="font-size:7px;font-weight:bold;color:#0f294a;margin-bottom:3px">Saha / Ekipman Referans Fotoğrafı</div>
                    <img src="{{ $fotoUri }}" alt="Ekipman Fotoğrafı" style="max-width:100%;max-height:168px;height:auto;border:1px solid #cbd5e1;border-radius:3px">
                </td>
            </tr>
        </table>
    @else
        <img src="{{ $semaUri }}" alt="2B Kaldırma Şeması">
    @endif
</div>

<div class="bolum">4. SAHA ÖN KONTROL LİSTESİ (Rüzgar Hızı: {{ filled($kl['ruzgar_hizi_ms'] ?? null) ? $kl['ruzgar_hizi_ms'].' m/s' : 'Ölçülmedi' }})</div>
<table class="tablo">
    @php $maddeler = array_chunk(\App\Models\KaldirmaPlani::KONTROL_MADDELERI, 2, true); @endphp
    @foreach ($maddeler as $cift)
        <tr>
            @foreach ($cift as $anahtar => $metin)
                @php
                    $d = $kl[$anahtar] ?? 'uygun';
                    [$simge, $sinif] = match ($d) {
                        'uygun' => ['✓ Uygun', 'ok'],
                        'uygun_degil' => ['✗ Uygun Değil', 'no'],
                        default => ['— Muaf', 'muaf'],
                    };
                @endphp
                <td style="width:39%">{{ $metin }}</td>
                <td class="kl-durum {{ $sinif }}">{{ $simge }}</td>
            @endforeach
            @if (count($cift) === 1)
                <td></td><td></td>
            @endif
        </tr>
    @endforeach
    @if (filled($plan->ozel_notlar))
        <tr>
            <td class="et">Özel Notlar</td>
            <td colspan="3">{{ $plan->ozel_notlar }}</td>
        </tr>
    @endif
</table>

<div class="bolum">5. OPERASYON ONAY VE İMZALAR</div>
<table class="imza">
    <tr>
        <td>
            <div class="rol">Vinç Operatörü</div>
            @if (! empty($imz['operator_ad'])){{ $imz['operator_ad'] }}@else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif<br>
            <span style="color:#64748b">{{ ! empty($imz['operator_belge']) ? 'Belge: '.$imz['operator_belge'] : 'İmza' }}</span>
        </td>
        <td>
            <div class="rol">İşaretçi / Sapan Bağlayıcı</div>
            @if (! empty($imz['isaretci_ad'])){{ $imz['isaretci_ad'] }}@else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif<br>
            <span style="color:#64748b">İmza</span>
        </td>
        <td>
            <div class="rol">Kaldırma Sorumlusu</div>
            @if (! empty($imz['sorumlu_ad'])){{ $imz['sorumlu_ad'] }}@else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif<br>
            <span style="color:#64748b">İmza</span>
        </td>
        <td>
            <div class="rol">İSG Uzmanı (İGU)</div>
            {{ $imz['igu_ad'] ?? ($firma?->igu?->ad_soyad ?: '........................') }}<br>
            <span style="color:#64748b">İmza</span>
        </td>
        <td>
            <div class="rol">İşveren / Şantiye Şefi</div>
            {{ $imz['isveren_ad'] ?? ($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................')) }}<br>
            <span style="color:#64748b">Onay &amp; İmza</span>
        </td>
    </tr>
</table>

<div class="alt-hash">
    @if ($mehseSembol)<img src="{{ $mehseSembol }}" alt="MEHSE" style="height:9px;vertical-align:middle;margin-right:5px">&nbsp;·&nbsp;@endif
    {{ $belgeNo }} · SHA-256: {{ strtoupper($belgeHash) }}
</div>
</body>
</html>
