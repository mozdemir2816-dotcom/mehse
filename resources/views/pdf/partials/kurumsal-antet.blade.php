{{--
    Kurumsal 3 Sütunlu Resmi Doküman Anteti (%20 Logo/İşletme · %55 Rapor Adı · %25 Doküman Künyesi).
    Hem DomPDF PDF çıktılarında hem de tarayıcı A4 baskısında (.print-only) ortak kullanılır.
--}}
@php
    $antetLogo = \App\Support\MarkaLogosu::logoDataUri();
    $antetFirma = $firma ?? null;
    $antetBaslik = (string) ($belgeBaslik ?? 'İŞ SAĞLIĞI VE GÜVENLİĞİ RAPORU');
    $antetAlt = (string) ($belgeAltBaslik ?? ($antetFirma?->unvan ?? ''));
    $antetNo = (string) ($belgeNo ?? 'MEHSE-DOC');
    $antetRev = (string) ($revizyon ?? '00');
    $antetTarih = (string) ($yayinTarihi ?? now()->format('d.m.Y'));
    $antetRevTarih = (string) ($revizyonTarihi ?? $antetTarih);
    $antetTehlike = $antetFirma?->tehlikeSinifiEtiketi() ?: '—';
    $antetNace = $antetFirma?->nace_kodu ?: '—';
@endphp

<table class="kurumsal-antet" style="width:100%;border-collapse:collapse;table-layout:fixed;border:1px solid #0F172A;margin:0 0 8px 0;page-break-inside:avoid;break-inside:avoid">
    <tr>
        <td class="kurumsal-antet-sol" style="width:20%;border:1px solid #0F172A;padding:6px 8px;text-align:center;vertical-align:middle">
            @if ($antetLogo)
                <img src="{{ $antetLogo }}" alt="MEHSE İSG" style="max-height:28px;max-width:100%;display:block;margin:0 auto">
            @else
                <div style="font-weight:700;font-size:9.5pt;color:#0F2A44">{{ $antetFirma?->kisa_ad ?: ($antetFirma?->unvan ?: 'MEHSE İSG') }}</div>
            @endif
        </td>
        <td class="kurumsal-antet-orta" style="width:55%;border:1px solid #0F172A;padding:6px 10px;text-align:center;vertical-align:middle">
            <div style="font-size:11.5pt;font-weight:700;color:#0F172A;letter-spacing:.2px;line-height:1.25">{{ $antetBaslik }}</div>
            @if ($antetAlt !== '')
                <div style="font-size:8.5pt;color:#475569;margin-top:2px;line-height:1.25">{{ $antetAlt }}</div>
            @endif
        </td>
        <td class="kurumsal-antet-sag" style="width:25%;border:1px solid #0F172A;padding:5px 7px;vertical-align:top;font-size:7.5pt;line-height:1.35;color:#0F172A">
            <div><strong>Doküman No:</strong> {{ $antetNo }}</div>
            <div><strong>Yayın Tarihi:</strong> {{ $antetTarih }}</div>
            <div><strong>Revizyon:</strong> {{ $antetRev }} / {{ $antetRevTarih }}</div>
            <div><strong>Tehlike / NACE:</strong> {{ $antetTehlike }} · {{ $antetNace }}</div>
        </td>
    </tr>
</table>
