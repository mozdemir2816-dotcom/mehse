{{-- Künye satırı: $belgeNo (zorunlu), $revizyon / $firma (isteğe bağlı) --}}
@php
    $revDegeri = (isset($revizyon) && $revizyon !== '' && $revizyon !== null) ? (string) $revizyon : '00';
    $firmaObj = $firma ?? null;
    $naceKod = $firmaObj?->nace_kodu ?? null;
    $tehlikeEtiket = $firmaObj?->tehlike_sinifi ? $firmaObj->tehlikeSinifiEtiketi() : null;
    $dogrulamaOzet = strtoupper(substr(hash('sha256', ($belgeNo ?? '').'|'.$revDegeri.'|'.($firmaObj?->unvan ?? '')), 0, 10));
@endphp
<div style="text-align:right;font-size:8px;color:#475569;margin:0 0 4px 0;line-height:1.35">
    <strong>Belge No:</strong> {{ $belgeNo }}
    &nbsp;·&nbsp; <strong>Revizyon:</strong> {{ $revDegeri }}
    @if ($naceKod) &nbsp;·&nbsp; <strong>NACE:</strong> {{ $naceKod }}@endif
    @if ($tehlikeEtiket) &nbsp;·&nbsp; <strong>Sınıf:</strong> {{ $tehlikeEtiket }}@endif
    &nbsp;·&nbsp; <strong>Doğrulama (SHA-256):</strong> #{{ $dogrulamaOzet }}
</div>
