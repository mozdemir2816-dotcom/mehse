{{--
    Resmi 3 Sütunlu İmza Bloğu (Hazırlayan İSG Uzmanı · İşyeri Hekimi · Onaylayan İşveren / Vekili).
    Sayfa sonlarında ortadan bölünmez (break-inside: avoid / page-break-inside: avoid).
--}}
@php
    $imzaFirma = $firma ?? null;
    $oturumKullanici = auth()->user();
    $iguAd = $uzmanAdi ?? ($imzaFirma?->igu?->ad_soyad ?: ($oturumKullanici?->name ?: '—'));
    $iguUnvan = $uzmanUnvan ?? ($imzaFirma?->igu?->unvan ?: (method_exists($oturumKullanici, 'unvanEtiketi') ? $oturumKullanici->unvanEtiketi() : 'İş Güvenliği Uzmanı'));
    $iguBelge = $imzaFirma?->igu?->sertifika_no ?? null;

    $hekimAd = $hekimAdi ?? ($imzaFirma?->isyeriHekimi?->ad_soyad ?: '—');
    $hekimBelge = $imzaFirma?->isyeriHekimi?->sertifika_no ?? null;

    $isverenAd = $isverenAdi ?? ($imzaFirma?->isveren_ad ?: ($imzaFirma?->isveren_vekili ?: '—'));
    $imzaTarih = $tarih ?? now()->format('d.m.Y');
    $hekimGoster = $hekimDahil ?? true;
    $hucreGenislik = $hekimGoster ? '33.33%' : '50%';
@endphp

<div class="signature-block" style="margin-top:12mm;display:table;width:100%;table-layout:fixed;border:1px solid #0F172A;page-break-inside:avoid;break-inside:avoid">
    <div class="signature-cell" style="display:table-cell;width:{{ $hucreGenislik }};padding:8px 10px 28px 10px;border-right:1px solid #0F172A;vertical-align:top;font-size:8.2pt;line-height:1.35;color:#0F172A">
        <div style="font-weight:700;text-transform:uppercase;font-size:7.5pt;color:#475569;margin-bottom:4px">Hazırlayan / İSG Uzmanı</div>
        <div style="font-weight:700">{{ $iguAd }}</div>
        <div style="color:#475569">{{ $iguUnvan }}{{ $iguBelge ? ' · Belge: '.$iguBelge : '' }}</div>
        <div style="margin-top:6px;color:#475569">Tarih: {{ $imzaTarih }} &nbsp;/&nbsp; İmza:</div>
    </div>

    @if ($hekimGoster)
        <div class="signature-cell" style="display:table-cell;width:33.33%;padding:8px 10px 28px 10px;border-right:1px solid #0F172A;vertical-align:top;font-size:8.2pt;line-height:1.35;color:#0F172A">
            <div style="font-weight:700;text-transform:uppercase;font-size:7.5pt;color:#475569;margin-bottom:4px">İşyeri Hekimi</div>
            <div style="font-weight:700">{{ $hekimAd }}</div>
            <div style="color:#475569">İşyeri Hekimi{{ $hekimBelge ? ' · Belge: '.$hekimBelge : '' }}</div>
            <div style="margin-top:6px;color:#475569">Tarih: {{ $imzaTarih }} &nbsp;/&nbsp; İmza:</div>
        </div>
    @endif

    <div class="signature-cell" style="display:table-cell;width:{{ $hucreGenislik }};padding:8px 10px 28px 10px;vertical-align:top;font-size:8.2pt;line-height:1.35;color:#0F172A">
        <div style="font-weight:700;text-transform:uppercase;font-size:7.5pt;color:#475569;margin-bottom:4px">Onaylayan / İşveren veya Vekili</div>
        <div style="font-weight:700">{{ $isverenAd }}</div>
        <div style="color:#475569">{{ $imzaFirma?->unvan ?: 'İşveren / İşveren Vekili' }}</div>
        <div style="margin-top:6px;color:#475569">Tarih: {{ $imzaTarih }} &nbsp;/&nbsp; Kaşe &amp; İmza:</div>
    </div>
</div>
