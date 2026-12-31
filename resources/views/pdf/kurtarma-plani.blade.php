{{-- İSG Kurtarma Planı — 6331 s.K. m.11-12, İşyerlerinde Acil Durumlar Yön. A4 dikey. --}}
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: "DejaVu Sans", sans-serif; }
    @page { margin: 20px 24px; }
    body { margin: 0; color: #111827; font-size: 8.2px; line-height: 1.38; }
    h1 { font-size: 13.5px; text-align: center; margin: 0 0 2px; color: #991b1b; }
    h2 { font-size: 9px; margin: 9px 0 4px; color: #0f766e; border-bottom: 1px solid #cbd5e1; padding-bottom: 2px; }
    .alt { text-align: center; color: #475569; font-size: 7.8px; margin-bottom: 8px; }
    .blok-banner { background: #fef2f2; border: 2px solid #dc2626; color: #991b1b; padding: 6px 8px; margin-bottom: 8px; font-weight: bold; font-size: 8.4px; }
    .hazir-banner { background: #f0fdf4; border: 1px solid #16a34a; color: #166534; padding: 5px 8px; margin-bottom: 8px; font-weight: bold; font-size: 8px; }
    .esik-kutu { background: #fff7ed; border-left: 3px solid #ea580c; padding: 5px 8px; margin-bottom: 8px; font-size: 7.9px; }
    .yasak-kutu { background: #fef2f2; border: 1px solid #dc2626; padding: 6px 8px; margin-top: 6px; }
    .yasak-kutu h3 { margin: 0 0 3px; font-size: 8.6px; color: #991b1b; }
    .yasak-kutu ul { margin: 0; padding-left: 14px; color: #7f1d1d; }
    table.kunye, table.liste { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    table.kunye td, table.liste th, table.liste td { border: 1px solid #94a3b8; padding: 3px 5px; vertical-align: top; }
    table.kunye td.e { background: #f1f5f9; font-weight: bold; width: 17%; }
    table.liste th { background: #e2e8f0; text-align: left; font-size: 7.5px; }
    .d-var { background: #dcfce7; color: #166534; font-weight: bold; }
    .d-eksik { background: #fee2e2; color: #991b1b; font-weight: bold; }
    .d-gerekmiyor { background: #f1f5f9; color: #475569; }
    .yasal { margin-top: 8px; font-size: 7.2px; color: #475569; }
    .imza { margin-top: 18px; width: 100%; border-collapse: collapse; font-size: 7.8px; page-break-inside: avoid; }
    .imza td { border-top: 1px solid #111; padding-top: 4px; text-align: center; width: 25%; }
</style>
</head>
<body>

@include('pdf.partials.mehse-antet-serit')
@include('pdf.partials.belge-no', ['belgeNo' => $plan->plan_kodu])

<h1>İSG ACİL KURTARMA PLANI</h1>
<div class="alt">{{ $plan->baslik }} · {{ $firma?->unvan ?: 'İşyeri' }} · {{ now()->format('d.m.Y') }}</div>

@if ($plan->blokluMu())
    <div class="blok-banner">
        UYARI — BLOKLAYICI HAZIRLIK KAPISI: {{ $plan->blokMesaji() }}
    </div>
@elseif ($plan->hazirlik_durumu === 'hazir')
    <div class="hazir-banner">
        HAZIRLIK DURUMU: HAZIR — Tüm zorunlu kurtarma ekipmanları doğrulandı; plan sahada uygulanabilir.
    </div>
@endif

<table class="kunye">
    <tr>
        <td class="e">Plan Kodu</td><td><strong>{{ $plan->plan_kodu }}</strong></td>
        <td class="e">Risk Seviyesi</td><td>{{ \App\Models\KurtarmaPlani::RISK_SEVIYELERI[$plan->risk_seviyesi] ?? $plan->risk_seviyesi }}</td>
    </tr>
    <tr>
        <td class="e">Senaryo</td><td>{{ $senaryo['ad'] ?? $plan->senaryo_kodu }}</td>
        <td class="e">Hedef Müdahale</td><td><strong>≤ {{ $plan->hedef_mudahale_dakika }} dakika</strong></td>
    </tr>
    <tr>
        <td class="e">Çalışma Alanı</td><td>{{ $plan->calisma_alani }}</td>
        <td class="e">Bağlı İş İzni (PTW)</td><td>{{ $plan->isIzinFormu?->izin_no ?: 'Bağımsız Plan' }}</td>
    </tr>
    <tr>
        <td class="e">SGK Sicil No</td><td>{{ $firma?->sgk_sicil_no ?: '—' }}</td>
        <td class="e">Tatbikat Tarihi</td><td>{{ $plan->tatbikat_tarihi?->format('d.m.Y') ?: 'Planlanacak' }}</td>
    </tr>
</table>

@if (filled($plan->fizyolojik_esik_notu))
    <div class="esik-kutu">
        <strong>Fizyolojik Eşik / Kritik Gerekçe:</strong> {{ $plan->fizyolojik_esik_notu }}
    </div>
@endif

@if (! empty($plan->dis_yardim_kurumlari))
    <h2>1. Dış Acil Yardım Kurumları</h2>
    <table class="liste">
        <thead>
            <tr>
                <th>Kurum</th>
                <th style="width:95px">Telefon</th>
                <th style="width:75px">Mesafe (km)</th>
                <th style="width:85px">Tahmini Varış (dk)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($plan->dis_yardim_kurumlari as $dy)
                <tr>
                    <td><strong>{{ $dy['kurum'] ?? '' }}</strong></td>
                    <td>{{ $dy['telefon'] ?: '—' }}</td>
                    <td>{{ $dy['mesafe_km'] ?: '—' }}</td>
                    <td>{{ $dy['tahmini_dk'] ?: '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<h2>2. Kurtarma Ekibi ve Dinamik Roller</h2>
<table class="liste">
    <thead>
        <tr>
            <th style="width:125px">Rol</th>
            <th style="width:130px">Ad Soyad</th>
            <th style="width:85px">Telefon</th>
            <th>Yetkinlik / Belge Notu</th>
            <th style="width:45px">Tip</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($plan->ekipUyeleri as $u)
            <tr>
                <td><strong>{{ $u->rol_adi }}</strong></td>
                <td>{{ $u->ad_soyad }}</td>
                <td>{{ $u->telefon ?: '—' }}</td>
                <td>{{ $u->yetkinlik_notu ?: '—' }}</td>
                <td>{{ $u->yedek_mi ? 'Yedek' : 'Asil' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" style="text-align:center;color:#64748b">Henüz kurtarma ekibi üyesi atanmamış.</td></tr>
        @endforelse
    </tbody>
</table>

<h2>3. Kurtarma Ekipmanı Hazırlık Kontrolü</h2>
<table class="liste">
    <thead>
        <tr>
            <th>Ekipman</th>
            <th style="width:88px">Kategori</th>
            <th style="width:42px;text-align:center">Zorunlu</th>
            <th style="width:68px">Durum</th>
            <th style="width:32px;text-align:center">Adet</th>
            <th style="width:105px">Son Kontrol / Not</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($plan->ekipmanKontrolleri as $e)
            <tr>
                <td><strong>{{ $e->ekipman_adi }}</strong></td>
                <td>{{ $kategoriler[$e->kategori] ?? $e->kategori }}</td>
                <td style="text-align:center">{{ $e->zorunlu_mu ? 'Evet' : 'Hayır' }}</td>
                <td class="d-{{ $e->durum }}">{{ $durumlar[$e->durum] ?? $e->durum }}</td>
                <td style="text-align:center">{{ $e->adet }}</td>
                <td>{{ $e->son_kontrol_tarihi?->format('d.m.Y') ?: '—' }}{{ $e->not ? ' · '.$e->not : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" style="text-align:center;color:#64748b">Ekipman kontrol listesi boş.</td></tr>
        @endforelse
    </tbody>
</table>

@if (! empty($senaryo['adimlar']))
    <h2>4. Adım Adım Kurtarma Protokolü</h2>
    <ol style="margin:0 0 6px;padding-left:16px">
        @foreach ($senaryo['adimlar'] as $adim)
            <li style="margin-bottom:2px">{{ preg_replace('/^\d+\.\s*/', '', $adim) }}</li>
        @endforeach
    </ol>
@endif

@if (! empty($plan->yapilmayacaklar))
    <div class="yasak-kutu">
        <h3>YAPILMAYACAKLAR (KRİTİK GÜVENLİK YASAKLARI)</h3>
        <ul>
            @foreach ($plan->yapilmayacaklar as $y)
                <li><strong>{{ $y }}</strong></li>
            @endforeach
        </ul>
    </div>
@endif

@if (filled($plan->tatbikat_notlari))
    <p class="yasal"><strong>Tatbikat Notları:</strong> {{ $plan->tatbikat_notlari }}</p>
@endif

<p class="yasal">
    <strong>Mevzuat Dayanağı:</strong> {{ $senaryo['mevzuat'] ?? '6331 Sayılı Kanun m.11-12 · İşyerlerinde Acil Durumlar Hakkında Yönetmelik' }}
</p>

@php $imzalar = (array) ($plan->imza_durumu ?? []); @endphp
<table class="imza">
    <tr>
        <td>Kurtarma Lideri<br>{{ $imzalar['lider']['ad'] ?? '' }}</td>
        <td>Kurtarıcı<br>{{ $imzalar['kurtarici']['ad'] ?? '' }}</td>
        <td>İş Güvenliği Uzmanı<br>{{ ($imzalar['igu']['ad'] ?? '') ?: ($firma?->igu?->ad_soyad ?: '') }}</td>
        <td>İşveren / Vekili<br>{{ ($imzalar['isveren']['ad'] ?? '') ?: ($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '')) }}</td>
    </tr>
</table>

</body>
</html>
