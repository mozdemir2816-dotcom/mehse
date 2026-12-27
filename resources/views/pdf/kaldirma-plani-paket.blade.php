<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 22px 24px 26px 24px; }
    * { font-family: "DejaVu Sans", sans-serif; box-sizing: border-box; }
    body { margin: 0; color: #1e293b; font-size: 8.4px; line-height: 1.38; }
    table { width: 100%; border-collapse: collapse; }
    .sayfa-sonu { page-break-before: always; }
    .ust { border: 1px solid #cbd5e1; margin-bottom: 8px; }
    .ust td { padding: 5px 8px; vertical-align: middle; }
    .ust .logo { width: 19%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust .logo img { max-height: 28px; max-width: 112px; }
    .ust .baslik { text-align: center; border-right: 1px solid #cbd5e1; }
    .ust h1 { margin: 0; font-size: 11.5px; color: #0f294a; letter-spacing: .2px; }
    .ust .alt { font-size: 7.6px; color: #475569; margin-top: 2px; }
    .ust .meta { width: 26%; font-size: 7.4px; line-height: 1.38; }
    .bolum { background: #0f294a; color: #ffffff; font-weight: bold; font-size: 8.4px; padding: 4px 8px; margin-top: 8px; }
    .alt-bolum { background: #e2e8f0; color: #0f294a; font-weight: bold; font-size: 8.1px; padding: 3px 7px; margin-top: 6px; border-left: 3px solid #0f294a; }
    .tablo td, .tablo th { border: 1px solid #cbd5e1; padding: 3.5px 6px; vertical-align: top; }
    .tablo th { background: #f1f5f9; font-weight: bold; text-align: left; color: #0f294a; }
    .tablo td.et { background: #f8fafc; font-weight: bold; color: #334155; width: 19%; }
    .kutu { border: 1px solid #cbd5e1; border-top: 0; padding: 6px 8px; background: #ffffff; }
    .rozet { display: inline-block; padding: 2px 6px; border-radius: 3px; font-weight: bold; font-size: 7.8px; }
    .r-yesil { background: #dcfce7; color: #15803d; border: 1px solid #86efac; }
    .r-sari { background: #fef3c7; color: #b45309; border: 1px solid #fcd34d; }
    .r-kirmizi { background: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5; }
    .uyari-kutu { margin-top: 4px; padding: 4px 7px; border-radius: 3px; font-size: 7.7px; }
    .uyari-kirmizi { background: #fef2f2; border: 1px solid #f87171; color: #991b1b; }
    .uyari-sari { background: #fffbeb; border: 1px solid #fbbf24; color: #92400e; }
    .sema-kutu { border: 1px solid #cbd5e1; border-top: 0; padding: 5px; text-align: center; background: #ffffff; }
    .sema-kutu img { width: 100%; max-height: 215px; height: auto; }
    .kl-durum { text-align: center; font-weight: bold; width: 13%; }
    .ok { color: #15803d; }
    .no { color: #b91c1c; }
    .muaf { color: #64748b; }
    .eksik { color: #9a3412; font-style: italic; }
    .engel-damga { margin-top: 5px; padding: 6px 9px; background: #fee2e2; border: 2px solid #b91c1c; color: #991b1b; font-weight: bold; font-size: 8.5px; text-align: center; border-radius: 4px; }
    .imza { margin-top: 7px; }
    .imza td { border: 1px solid #94a3b8; width: 20%; height: 56px; padding: 4px; vertical-align: top; text-align: center; font-size: 7.4px; }
    .imza .rol { font-weight: bold; color: #0f294a; border-bottom: 1px dashed #cbd5e1; padding-bottom: 2px; margin-bottom: 3px; }
    .alt-hash { margin-top: 6px; font-size: 6.8px; color: #64748b; text-align: right; font-family: "DejaVu Sans Mono", monospace; }
    ul.liste { margin: 2px 0 2px 15px; padding: 0; }
    ul.liste li { margin-bottom: 2px; }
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
    $kl = is_array($plan->kontrol_listesi) ? $plan->kontrol_listesi : [];
    $imz = array_merge([
        'operator_ad' => '',
        'operator_belge' => '',
        'isaretci_ad' => '',
        'sorumlu_ad' => '',
        'igu_ad' => '',
        'isveren_ad' => '',
    ], is_array($plan->imzalar) ? $plan->imzalar : []);
    $yd = $ek['yuk_degerlendirme'] ?? [];
    $akListe = $ek['aksesuar_sicili'] ?? [];
    $vincKontrol = $ek['vinc_kontrol'] ?? [];
    $ms = $ek['metot_beyani'] ?? [];
    $sepet = $ek['personel_sepeti'] ?? [];
    $vincTipiAd = \App\Models\KaldirmaPlani::VINC_TIPLERI[$plan->vinc_tipi] ?? $plan->vinc_tipi;
    $sapanTipiAd = \App\Models\KaldirmaPlani::SAPAN_TIPLERI[$sapan['tip'] ?? ''] ?? ($sapan['tip'] ?? '—');
    $durumAd = \App\Models\KaldirmaPlani::DURUMLAR[$plan->durum] ?? $plan->durum;
    $kaldirmaSinifi = $hesap['kaldirma_sinifi'] ?? $plan->kaldirma_sinifi ?? 'standart';
    $riskAd = match ($hesap['risk_seviyesi'] ?? 'yesil') {
        'kirmizi' => 'KIRMIZI',
        'sari' => 'SARI',
        default => 'YEŞİL',
    };
    $iletisimAd = \App\Models\KaldirmaPlani::ILETISIM_YONTEMLERI[$ms['iletisim_yontemi'] ?? ''] ?? 'Telsiz + El İşaretleri';
    $yukSekliAd = \App\Models\KaldirmaPlani::YUK_SEKILLERI[$yd['yuk_sekli'] ?? 'kutu_dikdortgen'] ?? 'Standart Kutu';
    $cogAd = \App\Models\KaldirmaPlani::AGIRLIK_MERKEZI_SECENEKLERI[$yd['agirlik_merkezi'] ?? 'simetrik'] ?? 'Simetrik';
    $zeminAd = \App\Models\KaldirmaPlani::ZEMIN_TIPLERI[$yd['zemin_tipi'] ?? 'beton'] ?? 'Beton';
    $toplamSayfa = ! empty($sepet['aktif']) ? 4 : 3;
@endphp

{{-- ==================== SAYFA 1: METOT BEYANI (METHOD STATEMENT) ==================== --}}
<table class="ust">
    <tr>
        <td class="logo">@if ($mehseLogo)<img src="{{ $mehseLogo }}" alt="MEHSE">@endif</td>
        <td class="baslik">
            <h1>KALDIRMA OPERASYONU METOT BEYANI &amp; PLAN PAKETİ</h1>
            <div class="alt">Lifting Operations Method Statement · F01–F06 Kurumsal Onay Dosyası (Sayfa 1 / {{ $toplamSayfa }})</div>
        </td>
        <td class="meta">
            <strong>Belge No:</strong> {{ $belgeNo }}<br>
            <strong>Plan Tarihi:</strong> {{ $plan->plan_tarihi?->format('d.m.Y') ?? 'Belirtilmedi' }}<br>
            <strong>Durum:</strong> @if ($hesap['kaldirma_yasak'])<span class="no"><strong>ONAYLANAMAZ</strong></span>@else{{ $durumAd }}@endif · <strong>Sınıf:</strong> {{ $kaldirmaSinifi === 'kritik' ? 'KRİTİK' : 'Standart' }}
        </td>
    </tr>
</table>

<table class="tablo">
    <tr>
        <td class="et">İşyeri / Proje</td>
        <td style="width:31%">{{ $firma?->unvan ?: '—' }}</td>
        <td class="et">Operasyon / Plan Adı</td>
        <td><strong>{{ $plan->plan_adi }}</strong></td>
    </tr>
    <tr>
        <td class="et">Çalışma Alanı</td>
        <td>{{ $plan->calisma_alani ?: '—' }}</td>
        <td class="et">Vinç / Ekipman</td>
        <td>{{ $vincTipiAd }}@if ($plan->vinc_adi) — {{ $plan->vinc_adi }}@endif</td>
    </tr>
    <tr>
        <td class="et">Atanmış Kişi (AP)</td>
        <td>{{ $ms['atanmis_kisi_ad'] ?: ($imz['sorumlu_ad'] ?: '—') }}</td>
        <td class="et">Kaldırma Sınıfı</td>
        <td>
            <span class="rozet {{ $riskSinif }}">{{ $kaldirmaSinifi === 'kritik' ? 'KRİTİK KALDIRMA' : 'STANDART KALDIRMA' }} · %{{ number_format($hesap['doluluk_orani'], 1, ',', '.') }}</span>
            @if (! empty($sepet['aktif']))
                <span class="rozet r-kirmizi">PERSONEL SEPETİ (F04–F05)</span>
            @endif
        </td>
    </tr>
</table>

<div class="bolum">1.0 AMAÇ VE 2.0 KAPSAM</div>
<div class="kutu">
    <strong>1.0 Amaç:</strong> {{ $ms['amac'] }}<br><br>
    <strong>2.0 Kapsam:</strong> {{ $ms['kapsam'] }}
</div>

<div class="bolum">3.0 YASAL MEVZUAT VE TEKNİK REFERANSLAR</div>
<div class="kutu">
    <ul class="liste">
        @foreach (\App\Models\KaldirmaPlani::YASAL_REFERANSLAR as $ref)
            <li>{{ $ref }}</li>
        @endforeach
    </ul>
</div>

<div class="bolum">4.0 GÖREV, YETKİ VE SORUMLULUKLAR</div>
<table class="tablo">
    <tr>
        <th style="width:24%">Görev / Rol</th>
        <th style="width:22%">Atanan Personel</th>
        <th>Temel Emniyet Sorumlulukları</th>
    </tr>
    <tr>
        <td><strong>Atanmış Kişi (Appointed Person)</strong></td>
        <td>@if ($ms['atanmis_kisi_ad'] ?: $imz['sorumlu_ad']){{ $ms['atanmis_kisi_ad'] ?: $imz['sorumlu_ad'] }}@else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif</td>
        <td>Kaldırma planını hazırlar, vinç/sapan kapasitelerini ve zemin koşullarını doğrular; kritik kaldırma onayını verir.</td>
    </tr>
    <tr>
        <td><strong>Kaldırma Sorumlusu (Lift Supervisor)</strong></td>
        <td>@if ($imz['sorumlu_ad']){{ $imz['sorumlu_ad'] }}@else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif</td>
        <td>Sahadaki uygulamayı plana birebir uygun yönetir, işbaşı konuşmasını yapar; güvensiz koşulda işi durdurur.</td>
    </tr>
    <tr>
        <td><strong>Vinç Operatörü</strong></td>
        <td>@if ($imz['operator_ad']){{ $imz['operator_ad'] }}@if (! empty($imz['operator_belge'])) ({{ $imz['operator_belge'] }})@endif @else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif</td>
        <td>F02 mekanik/LMI kontrollerini yapar, yalnızca yetkili işaretçinin komutlarına uyar, aşırı yük/rüzgarda durdurur.</td>
    </tr>
    <tr>
        <td><strong>İşaretçi / Sapan Bağlayıcı (Rigger)</strong></td>
        <td>@if ($imz['isaretci_ad']){{ $imz['isaretci_ad'] }}@else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif</td>
        <td>F03 sertifikalı aksesuarları seçer, yükü dengeli bağlar, kılavuz halatları yönetir ve operatörle kesintisiz iletişim kurar.</td>
    </tr>
    <tr>
        <td><strong>İSG Uzmanı (İGU) &amp; İşveren Vekili</strong></td>
        <td>{{ $imz['igu_ad'] ?: '—' }} / {{ $imz['isveren_ad'] ?: '—' }}</td>
        <td>Mevzuat, periyodik vize ve saha bariyer kontrollerini denetler; iş izni ve saha koordinasyon onayını sağlar.</td>
    </tr>
</table>

<div class="bolum">5.0 İLETİŞİM PROTOKOLÜ VE ADIM ADIM UYGULAMA PROSEDÜRÜ</div>
<div class="kutu">
    <strong>İletişim Yöntemi:</strong> {{ $iletisimAd }}
    @if (! empty($ms['telsiz_kanali'])) · <strong>Telsiz Kanalı:</strong> {{ $ms['telsiz_kanali'] }} @endif
    <br><br>
    {!! nl2br(e($ms['uygulama_adimlari'])) !!}
</div>

<div class="bolum">6.0 ACİL DURUM VE KURTARMA PROSEDÜRÜ</div>
<div class="kutu">
    {{ $ms['acil_durum_plani'] }}
</div>

<div class="alt-hash">
    @if ($mehseSembol)<img src="{{ $mehseSembol }}" alt="MEHSE" style="height:9px;vertical-align:middle;margin-right:4px">&nbsp;·&nbsp;@endif
    {{ $belgeNo }} · Metot Beyanı (Sayfa 1/{{ $toplamSayfa }})
</div>

{{-- ==================== SAYFA 2: F06 YÜK & KALDIRMA DEĞERLENDİRME + 2B ŞEMA ==================== --}}
<div class="sayfa-sonu"></div>
<table class="ust">
    <tr>
        <td class="logo">@if ($mehseLogo)<img src="{{ $mehseLogo }}" alt="MEHSE">@endif</td>
        <td class="baslik">
            <h1>EK F06 — YÜK &amp; KALDIRMA DEĞERLENDİRME FORMU + 2B ŞEMA</h1>
            <div class="alt">Lift Evaluation Form · Kapasite, Sapan Açı Hesabı ve Geometri (Sayfa 2 / {{ $toplamSayfa }})</div>
        </td>
        <td class="meta">
            <strong>Belge No:</strong> {{ $belgeNo }}<br>
            <strong>Plan Tarihi:</strong> {{ $plan->plan_tarihi?->format('d.m.Y') ?? '—' }}<br>
            <strong>Sınıf:</strong> {{ $kaldirmaSinifi === 'kritik' ? 'KRİTİK' : 'Standart' }}
        </td>
    </tr>
</table>

<div class="bolum">F06.1 YÜK ÖZELLİKLERİ, GEOMETRİ VE ZEMİN KOŞULLARI</div>
<table class="tablo">
    <tr>
        <td class="et">Yük Tanımı &amp; Şekli</td>
        <td style="width:31%">{{ $plan->yuk_tanimi ?: '—' }}<br><strong>Şekil:</strong> {{ $yukSekliAd }}</td>
        <td class="et">Yük Boyutları (U×G×Y)</td>
        <td>
            {{ filled($yd['uzunluk_m'] ?? null) ? number_format((float) $yd['uzunluk_m'], 1, ',', '.').' m' : '—' }} ×
            {{ filled($yd['genislik_m'] ?? null) ? number_format((float) $yd['genislik_m'], 1, ',', '.').' m' : '—' }} ×
            {{ filled($yd['yukseklik_m'] ?? null) ? number_format((float) $yd['yukseklik_m'], 1, ',', '.').' m' : '—' }}
            @if (! empty($yd['keskin_kenar']))
                <br><span style="color:#b45309;font-weight:bold">Keskin Kenar: Sapan koruyucu / köşe pedi zorunludur</span>
            @endif
        </td>
    </tr>
    @if (! empty($yd['yuk_tarifi']))
        <tr>
            <td class="et">Şekil / Özel Tarif</td>
            <td colspan="3">{{ $yd['yuk_tarifi'] }}</td>
        </tr>
    @endif
    <tr>
        <td class="et">Ağırlık Merkezi (COG)</td>
        <td>{{ $cogAd }}@if (! empty($yd['cog_notu'])) <br><span style="color:#475569">{{ $yd['cog_notu'] }}</span> @endif</td>
        <td class="et">Kaldırma Noktası / Mapa</td>
        <td>{{ (int) ($yd['kaldirma_noktasi_adedi'] ?? 4) }} adet ({{ ($yd['kaldirma_noktasi_durumu'] ?? 'uygun') === 'ozel_aparat' ? 'Özel Aparat / Travers' : 'Standart Kaldırma Kulağı' }})</td>
    </tr>
    <tr>
        <td class="et">Alış / Bırakış Yarıçapı</td>
        <td>
            Alış (R1): <strong>{{ filled($yd['alis_yaricapi_m'] ?? null) ? $yd['alis_yaricapi_m'].' m' : number_format((float) $plan->calisma_yaricapi_m, 1, ',', '.').' m' }}</strong> ·
            Bırakış (R2): <strong>{{ filled($yd['birakis_yaricapi_m'] ?? null) ? $yd['birakis_yaricapi_m'].' m' : number_format((float) $plan->calisma_yaricapi_m, 1, ',', '.').' m' }}</strong> ·
            Etkin R: <strong>{{ number_format((float) $hesap['etkin_yaricap_m'], 1, ',', '.') }} m</strong>
        </td>
        <td class="et">Bom &amp; Yükseklik</td>
        <td>
            Bom (L): <strong>{{ number_format((float) $plan->bom_uzunlugu_m, 1, ',', '.') }} m</strong> ·
            H: <strong>{{ number_format((float) $plan->kaldirma_yuksekligi_m, 1, ',', '.') }} m</strong>
            @if ($hesap['bom_acisi_derece'] !== null) · Açı: <strong>{{ number_format($hesap['bom_acisi_derece'], 1, ',', '.') }}°</strong>@endif
        </td>
    </tr>
    <tr>
        <td class="et">Zemin Tipi</td>
        <td>{{ $zeminAd }}</td>
        <td class="et">Takoz / Dağıtıcı Plaka</td>
        <td>{{ $yd['takoz_plaka_ebat'] ?: 'Standart vinç takozu' }}</td>
    </tr>
    @if (! empty($hesap['kritik_nedenler']))
        <tr>
            <td class="et">Kritik Kaldırma Gerekçesi</td>
            <td colspan="3" style="color:#b45309;font-weight:bold">{{ implode(' · ', $hesap['kritik_nedenler']) }}</td>
        </tr>
    @endif
</table>

<div class="bolum">F06.2 KAPASİTE, DOLULUK ORANI VE SAPAN AÇI HESABI</div>
<table class="tablo">
    <tr>
        <th>Net Yük</th>
        <th>Dara (Kanca/Sapan)</th>
        <th>Toplam Brüt Yük</th>
        <th>Vinç Kapasitesi (Etkin R)</th>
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
        <td class="et">Sapan Konfigürasyonu</td>
        <td colspan="4">
            {{ $sapanTipiAd }} · <strong>{{ $sapan['kol_sayisi'] ?? 2 }} kol / {{ $sapan['sapan_acisi_derece'] ?? 45 }}°</strong>
            (EN Açı Katsayısı M = {{ number_format((float) ($sapan['aci_katsayisi'] ?? 1), 1, ',', '.') }}) ·
            Tek Kol WLL: {{ number_format((float) ($sapan['tek_kol_wll_kg'] ?? 0), 0, ',', '.') }} kg ·
            Etkin Sapan WLL: <strong>{{ number_format((float) ($sapan['etkin_kapasite_kg'] ?? 0), 0, ',', '.') }} kg</strong>
            @if (($sapan['etkin_kapasite_kg'] ?? 0) > 0) (%{{ number_format((float) ($sapan['sapan_doluluk_orani'] ?? 0), 1, ',', '.') }})@endif
            @if (($sapan['kilit_mapa_wll_kg'] ?? 0) > 0) · Kilit/Mapa WLL: {{ number_format((float) $sapan['kilit_mapa_wll_kg'], 0, ',', '.') }} kg @endif
            @if (! empty($sapan['onerilen_wll_metin']))
                <br><span class="no"><strong>Bir Üst Sınıf Sapan WLL Önerisi:</strong> {{ $sapan['onerilen_wll_metin'] }}</span>
            @endif
        </td>
    </tr>
</table>

@foreach ($hesap['uyarilar'] as $u)
    <div class="uyari-kutu {{ $u['seviye'] === 'kirmizi' ? 'uyari-kirmizi' : 'uyari-sari' }}">
        <strong>{{ $u['seviye'] === 'kirmizi' ? 'UYARI / ENGEL:' : 'DİKKAT:' }}</strong> {{ $u['mesaj'] }}
    </div>
@endforeach

<div class="bolum">F06.3 2B YAN KESİT KALDIRMA ŞEMASI &amp; KALDIRMA GRAFİĞİ (YÜK DİYAGRAMI) — {{ $vincTipiAd }}</div>
<div class="sema-kutu" style="padding:4px 5px">
    @if (! empty($fotoUri))
        <table style="width:100%;border-collapse:collapse">
            <tr>
                <td style="width:66%;padding:0 4px 0 0;vertical-align:middle;border:0">
                    <img src="{{ $semaUri }}" alt="2B Kaldırma Şeması" style="width:100%;max-height:172px;height:auto">
                </td>
                <td style="width:34%;padding:0 0 0 4px;vertical-align:middle;text-align:center;border-left:1px dashed #cbd5e1">
                    <div style="font-size:7px;font-weight:bold;color:#0f294a;margin-bottom:3px">Saha / Ekipman Referans Fotoğrafı</div>
                    <img src="{{ $fotoUri }}" alt="Ekipman Fotoğrafı" style="max-width:100%;max-height:156px;height:auto;border:1px solid #cbd5e1;border-radius:3px">
                </td>
            </tr>
        </table>
    @else
        <img src="{{ $semaUri }}" alt="2B Kaldırma Şeması" style="width:94%;max-height:178px;height:auto">
    @endif
    @if (! empty($grafikUri))
        <div style="border-top:1px dashed #cbd5e1;margin:5px 0 4px"></div>
        <img src="{{ $grafikUri }}" alt="Kaldırma Grafiği / Yük Diyagramı" style="width:94%;max-height:152px;height:auto">
    @endif
</div>

<div class="alt-hash">
    @if ($mehseSembol)<img src="{{ $mehseSembol }}" alt="MEHSE" style="height:9px;vertical-align:middle;margin-right:4px">&nbsp;·&nbsp;@endif
    {{ $belgeNo }} · F06 Yük Değerlendirme &amp; Şema (Sayfa 2/{{ $toplamSayfa }})
</div>

{{-- ==================== SAYFA 3: F01, F02, F03 VE ONAY İMZALARI ==================== --}}
<div class="sayfa-sonu"></div>
<table class="ust">
    <tr>
        <td class="logo">@if ($mehseLogo)<img src="{{ $mehseLogo }}" alt="MEHSE">@endif</td>
        <td class="baslik">
            <h1>EK F01 · F02 · F03 — MUAYENE, VİNÇ KONTROLÜ VE AKSESUAR SİCİLİ</h1>
            <div class="alt">Equipment Inspection · Crane Checklist · Rigging Register (Sayfa 3 / {{ $toplamSayfa }})</div>
        </td>
        <td class="meta">
            <strong>Belge No:</strong> {{ $belgeNo }}<br>
            <strong>Plan Tarihi:</strong> {{ $plan->plan_tarihi?->format('d.m.Y') ?? '—' }}<br>
            <strong>Rüzgar:</strong> {{ filled($kl['ruzgar_hizi_ms'] ?? null) ? $kl['ruzgar_hizi_ms'].' m/s' : 'Ölçülmedi' }}
        </td>
    </tr>
</table>

<div class="bolum">EK F01 — VİNÇ VE PERİYODİK MUAYENE ÖZETİ (İŞ EKİPMANLARI YÖN. EK-III)</div>
<table class="tablo">
    <tr>
        <th>Vinç Tipi</th>
        <th>Marka / Model / Tanım</th>
        <th>Seri No / Plaka</th>
        <th>Vize Bitiş Tarihi</th>
        <th>Vize Durumu</th>
    </tr>
    <tr>
        <td>{{ $vincTipiAd }}</td>
        <td>@if ($plan->vinc_adi){{ $plan->vinc_adi }}@else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif</td>
        <td>@if ($plan->vinc_seri_no){{ $plan->vinc_seri_no }}@else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif</td>
        <td>@if ($plan->vinc_vize_tarihi){{ $plan->vinc_vize_tarihi->format('d.m.Y') }}@else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif</td>
        <td>
            @if (in_array($plan->vinc_vize_durumu, ['dolmus', 'uygun_degil'], true))
                <span class="no"><strong>GEÇERSİZ / DOLMUŞ</strong></span>
            @elseif ($plan->vinc_vize_durumu === 'yaklasan')
                <span style="color:#b45309;font-weight:bold">Vize Yaklaşıyor</span>
            @elseif (! $plan->vinc_vize_tarihi)
                <span class="eksik">Doğrulanmadı</span>
            @else
                <span class="ok"><strong>Geçerli</strong></span>
            @endif
        </td>
    </tr>
</table>

<div class="bolum">EK F02 — VİNÇ OPERASYON ÖNCESİ MEKANİK &amp; EMNİYET CİHAZI KONTROL LİSTESİ</div>
<table class="tablo">
    @foreach (array_chunk(\App\Models\KaldirmaPlani::VINC_KONTROL_MADDELERI, 2, true) as $cift)
        <tr>
            @foreach ($cift as $anahtar => $metin)
                @php
                    $d = $vincKontrol[$anahtar] ?? 'uygun';
                    [$simge, $sinif] = match ($d) {
                        'uygun' => ['✓ Uygun', 'ok'],
                        'uygun_degil' => ['✗ Uygun Değil', 'no'],
                        default => ['— Muaf', 'muaf'],
                    };
                @endphp
                <td style="width:37%">{{ $metin }}</td>
                <td class="kl-durum {{ $sinif }}">{{ $simge }}</td>
            @endforeach
            @if (count($cift) === 1)<td></td><td></td>@endif
        </tr>
    @endforeach
</table>

<div class="bolum">EK F03 — KALDIRMA AKSESUAR SİCİLİ (RIGGING REGISTER)</div>
<table class="tablo">
    <tr>
        <th style="width:24%">Aksesuar Türü</th>
        <th style="width:18%">Etiket / Seri No</th>
        <th style="width:13%">WLL (kg)</th>
        <th style="width:16%">Periyodik Renk Kodu</th>
        <th style="width:15%">Vize Tarihi</th>
        <th style="width:14%">Görsel Kontrol</th>
    </tr>
    @forelse ($akListe as $ak)
        <tr>
            <td>{{ \App\Models\KaldirmaPlani::AKSESUAR_TURLERI[$ak['tur'] ?? ''] ?? ($ak['tur'] ?? '—') }}</td>
            <td>{{ ($ak['etiket_no'] ?? '') ?: '—' }}</td>
            <td>{{ ! empty($ak['wll_kg']) ? number_format((float) $ak['wll_kg'], 0, ',', '.').' kg' : '—' }}</td>
            <td>{{ ($ak['renk_kodu'] ?? '') ?: '—' }}</td>
            <td>{{ ! empty($ak['vize_tarihi']) ? \Illuminate\Support\Carbon::parse($ak['vize_tarihi'])->format('d.m.Y') : '—' }}</td>
            <td class="kl-durum {{ ($ak['durum'] ?? 'uygun') === 'uygun' ? 'ok' : 'no' }}">
                {{ ($ak['durum'] ?? 'uygun') === 'uygun' ? '✓ Uygun' : '✗ Uygun Değil' }}
            </td>
        </tr>
    @empty
        <tr>
            <td>{{ $sapanTipiAd }}</td>
            <td>Ana Sapan ({{ $sapan['kol_sayisi'] ?? 2 }} kol / {{ $sapan['sapan_acisi_derece'] ?? 45 }}°)</td>
            <td>{{ ! empty($sapan['tek_kol_wll_kg']) ? number_format((float) $sapan['tek_kol_wll_kg'], 0, ',', '.').' kg' : '—' }}</td>
            <td>—</td>
            <td>—</td>
            <td class="kl-durum ok">✓ Uygun</td>
        </tr>
    @endforelse
</table>
@if (! empty($yd['keskin_kenar']))
    <div class="uyari-kutu uyari-sari">
        <strong>F03 KORUYUCU AKSESUAR ZORUNLULUĞU:</strong> Yük üzerinde keskin kenar bulunduğundan tüm sapan temas noktalarında <strong>sapan koruyucu / köşe pedi zorunludur</strong> (TS EN 1492).
    </div>
@endif

<div class="bolum">SAHA ÖN KONTROL LİSTESİ &amp; ÖZEL NOTLAR</div>
<table class="tablo">
    @foreach (array_chunk(\App\Models\KaldirmaPlani::KONTROL_MADDELERI, 2, true) as $cift)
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
                <td style="width:37%">{{ $metin }}</td>
                <td class="kl-durum {{ $sinif }}">{{ $simge }}</td>
            @endforeach
            @if (count($cift) === 1)<td></td><td></td>@endif
        </tr>
    @endforeach
    @if (filled($plan->ozel_notlar))
        <tr>
            <td class="et">Özel Notlar</td>
            <td colspan="3">{{ $plan->ozel_notlar }}</td>
        </tr>
    @endif
</table>

<div class="bolum">OPERASYON ONAY VE İMZALAR</div>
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
            <div class="rol">Kaldırma Sorumlusu / AP</div>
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
    @if ($mehseSembol)<img src="{{ $mehseSembol }}" alt="MEHSE" style="height:9px;vertical-align:middle;margin-right:4px">&nbsp;·&nbsp;@endif
    {{ $belgeNo }} · SHA-256: {{ strtoupper($belgeHash) }} (Sayfa 3/{{ $toplamSayfa }})
</div>

{{-- ==================== SAYFA 4 (OPSİYONEL): F04 & F05 PERSONEL SEPETİ İZNİ ==================== --}}
@if (! empty($sepet['aktif']))
<div class="sayfa-sonu"></div>
<table class="ust">
    <tr>
        <td class="logo">@if ($mehseLogo)<img src="{{ $mehseLogo }}" alt="MEHSE">@endif</td>
        <td class="baslik">
            <h1>EK F04 &amp; F05 — PERSONEL SEPETİ (MAN BASKET) İZNİ &amp; KONTROL LİSTESİ</h1>
            <div class="alt">İş Ekipmanları Yön. Ek-III İstisnai İnsan Kaldırma İzni · Maks. %50 Kapasite Kuralı (Sayfa 4 / 4)</div>
        </td>
        <td class="meta">
            <strong>Belge No:</strong> {{ $belgeNo }}-F04<br>
            <strong>Plan Tarihi:</strong> {{ $plan->plan_tarihi?->format('d.m.Y') ?? '—' }}<br>
            <strong>Doluluk:</strong> %{{ number_format($hesap['doluluk_orani'], 1, ',', '.') }} / ≤%50
        </td>
    </tr>
</table>

<div class="uyari-kutu uyari-sari">
    <strong>YASAL İSTİSNA UYARISI:</strong> Vinç ile personel kaldırma yalnızca iskele, mobil yükseltici platform (manlift) veya başka güvenli erişim yönteminin teknik olarak mümkün olmadığı istisnai durumlarda, İşveren + İGU + Atanmış Kişi ortak yazılı izniyle yapılabilir. Vinç doluluk oranı <strong>%50'yi</strong>, rüzgar hızı <strong>7 m/s'yi</strong> aşamaz.
</div>

@if ($hesap['kaldirma_yasak'] || ! empty($hesap['sepet_kapasite_engel']))
    <div class="engel-damga">
        ONAYLANAMAZ — KALDIRMA YAPILAMAZ (ENGEL MEVCUT): Vinç doluluk oranı %{{ number_format($hesap['doluluk_orani'], 1, ',', '.') }} (&gt; %{{ (int) $hesap['maks_izinli_doluluk'] }}). F04 nihai izin onayı kilitlidir!
    </div>
@endif

<div class="bolum">F04 — PERSONEL SEPETİ TEKNİK BİLGİLERİ VE KURTARMA PLANI</div>
<table class="tablo">
    <tr>
        <td class="et">Sepet Seri / Sertifika No</td>
        <td style="width:31%">@if (! empty($sepet['sepet_seri_no'])){{ $sepet['sepet_seri_no'] }}@else<span class="eksik">Belirtilmedi / Doldurulmadı</span>@endif</td>
        <td class="et">Sepet Darası &amp; Kişi Sayısı</td>
        <td>{{ number_format((float) ($sepet['sepet_agirligi_kg'] ?? 0), 0, ',', '.') }} kg · Maks. {{ (int) ($sepet['kisi_sayisi'] ?? 2) }} personel</td>
    </tr>
    <tr>
        <td class="et">Toplam Yük / Kapasite</td>
        <td>{{ number_format($hesap['toplam_yuk_kg'], 0, ',', '.') }} kg / {{ number_format($hesap['vinc_kapasitesi_kg'], 0, ',', '.') }} kg (<strong class="{{ ! empty($hesap['sepet_kapasite_engel']) ? 'no' : '' }}">%{{ number_format($hesap['doluluk_orani'], 1, ',', '.') }}</strong>)</td>
        <td class="et">Rüzgar Hızı (≤ 7 m/s)</td>
        <td>{{ filled($kl['ruzgar_hizi_ms'] ?? null) ? $kl['ruzgar_hizi_ms'].' m/s' : 'Operasyon öncesi ölçülecek' }}</td>
    </tr>
    <tr>
        <td class="et">Acil Kurtarma Planı</td>
        <td colspan="3">{{ $sepet['kurtarma_plani'] ?: 'Belirtilmedi / Doldurulmadı' }}</td>
    </tr>
</table>

<div class="bolum">F05 — PERSONEL SEPETİ OPERASYON ÖNCESİ KONTROL LİSTESİ</div>
<table class="tablo">
    <tr>
        <th style="width:6%">No</th>
        <th>Kontrol Maddesi</th>
        <th style="width:22%;text-align:center">Durum</th>
    </tr>
    @php
        $i = 1;
        $etkinSepetKontrol = ! empty($hesap['sepet_kontroller_etkin']) ? $hesap['sepet_kontroller_etkin'] : ($sepet['kontroller'] ?? []);
    @endphp
    @foreach (\App\Models\KaldirmaPlani::SEPET_KONTROL_MADDELERI as $anahtar => $metin)
        @php
            $d = $etkinSepetKontrol[$anahtar] ?? 'uygun';
            $otomatikEngel = ($anahtar === 'kapasite_elli' && ! empty($hesap['sepet_kapasite_engel']))
                || ($anahtar === 'ruzgar_yedi' && ! empty($hesap['sepet_ruzgar_engel']));
        @endphp
        <tr>
            <td style="text-align:center">{{ $i++ }}</td>
            <td>{{ $metin }}</td>
            <td class="kl-durum {{ $d === 'uygun' ? 'ok' : 'no' }}">
                @if ($otomatikEngel)
                    ✗ Uygun Değil / ENGEL
                @else
                    {{ $d === 'uygun' ? '✓ Uygun' : '✗ Uygun Değil' }}
                @endif
            </td>
        </tr>
    @endforeach
</table>

<div class="bolum">F04 ÖZEL PERSONEL KALDIRMA İZNİ ONAYI @if ($hesap['kaldirma_yasak']) — KİLİTLİ (ONAYLANAMAZ) @endif</div>
<table class="imza">
    <tr>
        <td><div class="rol">Sepet Görevli Personel 1</div>........................<br><span style="color:#64748b">İmza</span></td>
        <td><div class="rol">Sepet Görevli Personel 2</div>........................<br><span style="color:#64748b">İmza</span></td>
        <td><div class="rol">Vinç Operatörü</div>@if ($imz['operator_ad']){{ $imz['operator_ad'] }}@else<span class="eksik">Belirtilmedi</span>@endif<br><span style="color:#64748b">İmza</span></td>
        <td><div class="rol">İSG Uzmanı (İGU)</div>@if ($imz['igu_ad']){{ $imz['igu_ad'] }}@else<span class="eksik">Belirtilmedi</span>@endif<br><span style="color:#64748b">{{ $hesap['kaldirma_yasak'] ? 'ONAYLANAMAZ' : 'İzin Onayı' }}</span></td>
        <td><div class="rol">İşveren / Proje Müdürü</div>@if ($imz['isveren_ad']){{ $imz['isveren_ad'] }}@else<span class="eksik">Belirtilmedi</span>@endif<br><span style="color:#64748b">{{ $hesap['kaldirma_yasak'] ? 'ONAYLANAMAZ' : 'Nihai İzin' }}</span></td>
    </tr>
</table>

<div class="alt-hash">
    @if ($mehseSembol)<img src="{{ $mehseSembol }}" alt="MEHSE" style="height:9px;vertical-align:middle;margin-right:4px">&nbsp;·&nbsp;@endif
    {{ $belgeNo }}-F04 · Personel Sepeti İzni &amp; Kontrol Listesi (Sayfa 4/4)
</div>
@endif

</body>
</html>
