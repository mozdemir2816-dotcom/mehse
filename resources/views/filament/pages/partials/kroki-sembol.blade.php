{{-- Çekirdek kroki sembolü — ($x,$y) merkez. ISO 7010 & TS ISO 23601 vektörel SVG kütüphanesini kullanır. --}}
@php
    $meta = \App\Support\IsgVerisi::al('kroki.semboller.'.$tip, []);
    $renk = $meta['renk'] ?? '#334155';
    $makine = ($meta['sekil'] ?? null) === 'makine';
    $ikonMetni = trim((string) ($meta['ikon'] ?? ''));
    $svgKod = \App\Support\KrokiSembolKutuphanesi::svgKodu((string) $tip);
    $icSvg = $svgKod ? \App\Support\KrokiSembolKutuphanesi::icSvg($svgKod, 44.0) : null;
    $rot = (float) ($r ?? 0);
    $olcek = (float) ($s ?? 1);
    if ($olcek <= 0.1 || $olcek > 5) {
        $olcek = 1.0;
    }
    $donusum = "translate({$x},{$y})"
        .($rot != 0.0 ? " rotate({$rot})" : '')
        .($olcek != 1.0 ? " scale({$olcek})" : '');
@endphp
@if ($icSvg)
<g transform="{{ $donusum }}">
    {!! $icSvg !!}
</g>
@elseif ($makine)
<g transform="{{ $donusum }}">
    <rect x="-33" y="-22" width="66" height="44" rx="4" fill="#e2e8f0" stroke="{{ $renk }}" stroke-width="2.5" />
    <text x="0" y="5" text-anchor="middle" font-size="11" font-weight="bold" fill="{{ $renk }}">{{ $ikonMetni ?: 'MAK' }}</text>
</g>
@else
<g transform="{{ $donusum }}">
    @switch($meta['sekil'] ?? 'kare')
        @case('kapi')
            <line x1="-22" y1="0" x2="22" y2="0" stroke="#fff" stroke-width="8" />
            <line x1="-22" y1="0" x2="-22" y2="-40" stroke="{{ $renk }}" stroke-width="3" />
            <path d="M -22 -40 A 40 40 0 0 1 22 0" fill="none" stroke="{{ $renk }}" stroke-width="1.5" stroke-dasharray="4 3" />
            @break
        @case('cift_kapi')
            <line x1="-28" y1="0" x2="28" y2="0" stroke="#fff" stroke-width="8" />
            <line x1="-28" y1="0" x2="-28" y2="-28" stroke="{{ $renk }}" stroke-width="3" />
            <line x1="28" y1="0" x2="28" y2="-28" stroke="{{ $renk }}" stroke-width="3" />
            @break
        @case('merdiven')
            <rect x="-28" y="-20" width="56" height="40" fill="#fff" stroke="{{ $renk }}" stroke-width="2" />
            <line x1="-14" y1="-20" x2="-14" y2="20" stroke="{{ $renk }}" stroke-width="1.5" />
            <line x1="0" y1="-20" x2="0" y2="20" stroke="{{ $renk }}" stroke-width="1.5" />
            <line x1="14" y1="-20" x2="14" y2="20" stroke="{{ $renk }}" stroke-width="1.5" />
            @break
        @case('ucgen')
            <polygon points="0,-22 22,18 -22,18" fill="#F7C600" stroke="#000" stroke-width="2.5" stroke-linejoin="round" />
            <text x="0" y="12" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="11" font-weight="bold" fill="#000">{{ \Illuminate\Support\Str::limit($ikonMetni ?: '!', 4, '') }}</text>
            @break
        @case('yasak')
            <circle cx="0" cy="0" r="19" fill="#fff" stroke="#B52221" stroke-width="4" />
            <line x1="-13" y1="-13" x2="13" y2="13" stroke="#B52221" stroke-width="4" />
            @break
        @case('daire')
            <circle cx="0" cy="0" r="19" fill="{{ $renk }}" />
            <text x="0" y="4" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" font-weight="bold" fill="#fff">{{ \Illuminate\Support\Str::limit($ikonMetni, 5, '') }}</text>
            @break
        @default
            <rect x="-18" y="-18" width="36" height="36" rx="5" fill="{{ $renk }}" />
            @if ($ikonMetni !== '')
                <text x="0" y="4" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" font-weight="bold" fill="#fff">{{ \Illuminate\Support\Str::limit($ikonMetni, 5, '') }}</text>
            @else
                <circle cx="0" cy="0" r="8" fill="#fff" />
            @endif
    @endswitch
</g>
@endif
@if (($etiket ?? null))
    <text x="{{ $x }}" y="{{ $y + round(22 * $olcek + 13) }}" font-size="10" font-weight="bold" text-anchor="middle" fill="#1e293b">{{ $etiket }}</text>
@endif
