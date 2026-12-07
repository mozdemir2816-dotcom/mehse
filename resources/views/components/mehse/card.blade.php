@props([
    'baslik' => null,
    'altBaslik' => null,
    'dolgu' => 'p-4 sm:p-5',
])

<div {{ $attributes->merge(['class' => 'rounded-xl border border-slate-200 bg-white shadow-xs '.$dolgu]) }}>
    @if ($baslik || isset($aksiyonlar))
        <div class="mb-3 flex flex-wrap items-start justify-between gap-2 border-b border-slate-100 pb-2.5">
            <div>
                @if ($baslik)
                    <h3 class="text-sm font-semibold text-slate-900">{{ $baslik }}</h3>
                @endif
                @if ($altBaslik)
                    <p class="mt-0.5 text-xs text-slate-500">{{ $altBaslik }}</p>
                @endif
            </div>
            @isset($aksiyonlar)
                <div class="flex flex-wrap items-center gap-2">{{ $aksiyonlar }}</div>
            @endisset
        </div>
    @endif

    {{ $slot }}
</div>
