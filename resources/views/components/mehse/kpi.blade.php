@props([
    'etiket',
    'deger',
    'alt' => null,
    'ton' => 'neutral',
])

@php
    $tonSiniflari = match ($ton) {
        'info' => 'border-blue-200 bg-blue-50/70 text-blue-900',
        'success' => 'border-emerald-200 bg-emerald-50/70 text-emerald-900',
        'warning' => 'border-amber-200 bg-amber-50/70 text-amber-900',
        'danger' => 'border-red-200 bg-red-50/70 text-red-900',
        default => 'border-slate-200 bg-white text-slate-900',
    };
@endphp

<div {{ $attributes->merge(['class' => 'rounded-xl border px-3.5 py-3 shadow-xs '.$tonSiniflari]) }}>
    <div class="text-xs font-medium text-slate-600">{{ $etiket }}</div>
    <div class="mt-1 text-xl font-bold tracking-tight tabular-nums">{{ $deger }}</div>
    @if ($alt)
        <div class="mt-0.5 text-xs text-slate-500">{{ $alt }}</div>
    @endif
</div>
