{{-- Çekirdek kroki sembolü — 40x40 kutu, ($x,$y) merkez. Editör, SVG ve PDF çıktısı bu partial'ı paylaşır. --}}
@php
    $meta = \App\Support\IsgVerisi::al('kroki.semboller.'.$tip, []);
    $renk = $meta['renk'] ?? '#334155';
    $makine = ($meta['sekil'] ?? null) === 'makine';
    $ikonMetni = trim((string) ($meta['ikon'] ?? ''));
    $rot = (float) ($r ?? 0);
    $olcek = (float) ($s ?? 1);
    if ($olcek <= 0.1 || $olcek > 5) {
        $olcek = 1.0;
    }
    $donusum = "translate({$x},{$y})"
        .($rot != 0.0 ? " rotate({$rot})" : '')
        .($olcek != 1.0 ? " scale({$olcek})" : '');
@endphp
@if ($makine)
<g transform="{{ $donusum }}">
    <rect x="-33" y="-22" width="66" height="44" rx="4" fill="#e2e8f0" stroke="{{ $renk }}" stroke-width="2.5" />
    <text x="0" y="5" text-anchor="middle" font-size="11" font-weight="bold" fill="{{ $renk }}">{{ $ikonMetni ?: 'MAK' }}</text>
</g>
@else
<g transform="{{ $donusum }}">
    <rect x="-18" y="-18" width="36" height="36" rx="6" fill="{{ $renk }}" />

    @switch($tip)
        @case('cikis')
        @case('cikis_sag')
            <line x1="-8" y1="-9" x2="-8" y2="9" stroke="#fff" stroke-width="3" />
            <polygon points="-2,-8 -2,8 10,0" fill="#fff" />
            @break
        @case('cikis_sol')
            <line x1="8" y1="-9" x2="8" y2="9" stroke="#fff" stroke-width="3" />
            <polygon points="2,-8 2,8 -10,0" fill="#fff" />
            @break
        @case('toplanma')
            <circle cx="0" cy="-6" r="4" fill="#fff" />
            <circle cx="-8" cy="7" r="4" fill="#fff" />
            <circle cx="8" cy="7" r="4" fill="#fff" />
            @break
        @case('merdiven')
            <polyline points="-9,9 -3,9 -3,3 3,3 3,-3 9,-3" fill="none" stroke="#fff" stroke-width="3" />
            <polygon points="9,-9 9,1 1,-4" fill="#fff" />
            @break
        @case('sondurucu')
        @case('co2')
        @case('kkt')
            <circle cx="0" cy="-10" r="3" fill="#fff" />
            <rect x="-6" y="-7" width="12" height="18" rx="3" fill="#fff" />
            <rect x="-8" y="10" width="16" height="3" fill="#fff" />
            @break
        @case('hidrant')
            <circle cx="0" cy="0" r="10" fill="none" stroke="#fff" stroke-width="3" />
            <circle cx="0" cy="0" r="4" fill="#fff" />
            @break
        @case('alarm')
            <polygon points="0,-10 9,8 -9,8" fill="#fff" />
            <rect x="-2" y="1" width="4" height="4" fill="{{ $renk }}" />
            @break
        @case('ilkyardim')
        @case('sedye')
        @case('aed')
            <rect x="-9" y="-3" width="18" height="6" fill="#fff" />
            <rect x="-3" y="-9" width="6" height="18" fill="#fff" />
            @break
        @case('elektrik_pano')
        @case('elektrik')
            <polygon points="2,-11 -8,1 -1,1 -3,11 8,-1 1,-1" fill="#fff" />
            @break
        @case('gaz_vana')
        @case('vana')
            <circle cx="0" cy="0" r="9" fill="none" stroke="#fff" stroke-width="3" />
            <line x1="-9" y1="0" x2="9" y2="0" stroke="#fff" stroke-width="2.5" />
            <line x1="0" y1="-9" x2="0" y2="9" stroke="#fff" stroke-width="2.5" />
            @break
        @case('buradasiniz')
            <circle cx="0" cy="0" r="10" fill="#fff" />
            <circle cx="0" cy="0" r="5" fill="{{ $renk }}" />
            @break
        @default
            @if ($ikonMetni !== '')
                <text x="0" y="4" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" font-weight="bold" fill="#fff">{{ \Illuminate\Support\Str::limit($ikonMetni, 5, '') }}</text>
            @else
                <circle cx="0" cy="0" r="8" fill="#fff" />
            @endif
    @endswitch
</g>
@endif
@if (($etiket ?? null))
    <text x="{{ $x }}" y="{{ $y + 28 }}" font-size="10" text-anchor="middle" fill="#333">{{ $etiket }}</text>
@endif
