{{--
    [ISG10] Standart Resmî PDF Altbilgi — Yasal Dayanak, Belge No / Revizyon,
    SHA-256 doğrulama özeti ve DomPDF native "Sayfa X / Y" numaralandırması.
--}}
@php
    $altBelgeNo = (string) ($belgeNo ?? 'MEHSE-DOC');
    $altRev = (string) ($revizyon ?? '00');
    $altFirma = ($firma ?? null)?->unvan ?? '';
    $altDayanak = (string) ($dayanak ?? '6331 Sayılı İş Sağlığı ve Güvenliği Kanunu ve ilgili alt yönetmelikler kapsamında düzenlenmiştir.');
    $altHash = strtoupper(substr(hash('sha256', $altBelgeNo.'|'.$altRev.'|'.$altFirma), 0, 12));
@endphp
<div style="margin-top:6px;padding-top:3px;border-top:1px solid #cbd5e1;font-size:6.8px;color:#475569;line-height:1.3;page-break-inside:avoid">
    <span><strong>Yasal Dayanak:</strong> {{ $altDayanak }}</span>
    &nbsp;·&nbsp; <span><strong>Belge No:</strong> {{ $altBelgeNo }} (Rev. {{ $altRev }})</span>
    &nbsp;·&nbsp; <span><strong>SHA-256:</strong> {{ $altHash }}</span>
</div>
@if ($sayfaNoGoster ?? true)
<script type="text/php">
    if (isset($pdf)) {
        $font = $fontMetrics->get_font('DejaVu Sans', 'normal');
        $y = $pdf->get_height() - 20;
        $x = $pdf->get_width() - 88;
        $pdf->page_text($x, $y, 'Sayfa {PAGE_NUM} / {PAGE_COUNT}', $font, 7, [0.28, 0.33, 0.41]);
    }
</script>
@endif
