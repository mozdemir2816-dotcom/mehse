@props([
    'ton' => 'neutral',
])

@php
    $stil = match ($ton) {
        'info' => 'bg-blue-100 text-blue-800 border-blue-200',
        'success' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
        'warning' => 'bg-amber-100 text-amber-900 border-amber-300',
        'danger' => 'bg-red-100 text-red-800 border-red-200',
        default => 'bg-slate-100 text-slate-700 border-slate-200',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-semibold leading-5 '.$stil]) }}>
    {{ $slot }}
</span>
