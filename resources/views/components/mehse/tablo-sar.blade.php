@props([
    'aranabilir' => false,
    'aramaYerTutucu' => 'Tabloda ara (belge no, ad, tarih)...',
])

<div
    @if ($aranabilir)
        x-data="{
            q: '',
            gorunen: null,
            filtrele() {
                const aranan = this.q.trim().toLocaleLowerCase('tr-TR');
                const satirlar = this.$refs.sar.querySelectorAll('tbody tr, table > tr');
                let sayac = 0;
                satirlar.forEach((tr) => {
                    if (tr.querySelector('th')) return;
                    const eslesti = !aranan || tr.textContent.toLocaleLowerCase('tr-TR').includes(aranan);
                    tr.style.display = eslesti ? '' : 'none';
                    if (eslesti) sayac++;
                });
                this.gorunen = aranan ? sayac : null;
            }
        }"
    @endif
    {{ $attributes->merge(['class' => 'space-y-2']) }}
>
    @if ($aranabilir)
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="relative flex-1 min-w-[200px] max-w-sm">
                <input
                    type="search"
                    x-model="q"
                    @input.debounce.150ms="filtrele()"
                    placeholder="{{ $aramaYerTutucu }}"
                    aria-label="{{ $aramaYerTutucu }}"
                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:border-blue-600 focus:outline-none focus:ring-1 focus:ring-blue-600"
                >
            </div>
            <span x-show="gorunen !== null" x-cloak class="text-xs font-medium text-slate-600">
                <span x-text="gorunen"></span> kayıt eşleşti
            </span>
        </div>
    @endif

    <div x-ref="sar" class="w-full overflow-x-auto rounded-lg border border-slate-200/80">
        {{ $slot }}
    </div>
</div>
