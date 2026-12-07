{{-- Künye satırı: $belgeNo (zorunlu), $revizyon (isteğe bağlı) --}}
<div style="text-align:right;font-size:8.5px;color:#475569;margin:0 0 4px 0">
    <strong>Belge No:</strong> {{ $belgeNo }}@if (isset($revizyon) && $revizyon !== '' && $revizyon !== null) &nbsp;·&nbsp; <strong>Revizyon:</strong> {{ $revizyon }}@endif
</div>
