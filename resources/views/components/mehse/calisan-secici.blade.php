@props([
    'baslik' => 'Çalışan Seçimi',
    'yerTutucu' => 'Ad, T.C. veya görev ara...',
    'maxYukseklik' => 'max-h-72',
])

<div
    x-data="{
        q: '',
        gorunen: null,
        ara() {
            const aranan = this.q.trim().toLocaleLowerCase('tr-TR');
            const ogeler = this.$refs.liste.querySelectorAll('[data-calisan-oge], label');
            let s = 0;
            ogeler.forEach((el) => {
                const eslesti = !aranan || el.textContent.toLocaleLowerCase('tr-TR').includes(aranan);
                el.style.display = eslesti ? '' : 'none';
                if (eslesti) s++;
            });
            this.gorunen = aranan ? s : null;
        }
    }"
    {{ $attributes->merge(['class' => 'space-y-2']) }}
>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2 flex-1 min-w-[200px] max-w-md">
            <input
                type="search"
                x-model="q"
                @input.debounce.120ms="ara()"
                placeholder="{{ $yerTutucu }}"
                aria-label="{{ $baslik }} — {{ $yerTutucu }}"
                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:border-blue-600 focus:outline-none focus:ring-1 focus:ring-blue-600"
            >
            <span x-show="gorunen !== null" x-cloak class="shrink-0 text-xs font-medium text-slate-600">
                <span x-text="gorunen"></span> kişi
            </span>
        </div>
        @isset($aksiyonlar)
            <div class="flex flex-wrap items-center gap-1.5">{{ $aksiyonlar }}</div>
        @endisset
    </div>

    <div x-ref="liste" class="{{ $maxYukseklik }} overflow-y-auto rounded-lg border border-slate-200/80 bg-white/60 p-2">
        {{ $slot }}
    </div>
</div>
