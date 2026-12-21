{{-- Sağ altta sabit yüzen İSG Mevzuat Asistanı — formdan çıkmadan anında 6331/yönetmelik danışma --}}
@if (auth()->check() && ! auth()->user()?->hekimMi())
<div
    x-data="{
        acik: false,
        soru: '',
        yukleniyor: false,
        yanit: '',
        kaynaklar: [],
        hata: '',
        async sorGonder(metin = null) {
            const q = (metin ?? this.soru).trim();
            if (!q || this.yukleniyor) return;
            this.soru = q;
            this.yukleniyor = true;
            this.hata = '';
            try {
                const r = await fetch('{{ route('mehse.mevzuat.sor') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''
                    },
                    body: JSON.stringify({ soru: q })
                });
                if (!r.ok) throw new Error('Yanıt alınamadı');
                const d = await r.json();
                this.yanit = d.yanit || '';
                this.kaynaklar = d.kaynaklar || [];
            } catch (e) {
                this.hata = 'Şu an yanıt alınamadı, lütfen tekrar deneyin.';
            } finally {
                this.yukleniyor = false;
            }
        }
    }"
    class="mehse-yuzen-asistan"
>
    <style>
        .mehse-yuzen-asistan { position: fixed; right: .6rem; bottom: .65rem; z-index: 55; }
        @media (max-width: 1023px) { .mehse-yuzen-asistan { bottom: 4.5rem; right: .55rem; } }
        @media (max-width: 639px) { .mehse-yuzen-asistan > div > button { width: 2.35rem !important; height: 2.35rem !important; opacity: .92; } }
    </style>
    <div
        x-show="acik"
        x-transition
        class="mehse-asistan-panel"
        style="width:min(calc(100vw - 2rem),24rem);background:var(--mt-yuzey, #ffffff);color:var(--mt-metin-koyu, #0f172a);border-radius:14px;border:1px solid var(--mt-kenar, #e2e8f0);box-shadow:var(--mt-golge-panel, 0 20px 50px -12px rgb(15 23 42 / .24));margin-bottom:.65rem;overflow:hidden"
        role="dialog" aria-label="İSG Mevzuat Asistanı"
    >
        <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem .95rem;background:var(--mt-vurgu-koyu, #1e3a8a);color:#ffffff">
            <div>
                <div style="font-weight:700;font-size:.88rem">İSG Asistanı (Canlı Veri + Mevzuat)</div>
                <div style="font-size:.72rem;opacity:.9">Portföy durumunuzu veya 6331 mevzuatını anında sorun</div>
            </div>
            <button type="button" x-on:click="acik = false" aria-label="Kapat"
                style="border:none;background:transparent;color:#fff;font-size:1.05rem;cursor:pointer;padding:.2rem .4rem">✕</button>
        </div>

        <div style="padding:.85rem .95rem;display:flex;flex-direction:column;gap:.6rem;max-height:25rem;overflow-y:auto">
            <div style="font-size:.72rem;font-weight:700;color:var(--mt-metin-soluk, #64748b);text-transform:uppercase;letter-spacing:.03em">Canlı Portföy Sorguları</div>
            <div style="display:flex;flex-wrap:wrap;gap:.35rem">
                @foreach (\App\Support\CanliPortfoyAsistani::HIZLI_SORGULAR as $hs)
                    @php $temizEtiket = trim((string) preg_replace('/^[\p{So}\p{Cs}\x{FE0F}\s]+/u', '', $hs['etiket'])); @endphp
                    <button type="button"
                        class="mehse-asistan-hap"
                        x-on:click="sorGonder(@js($hs['soru']))"
                        style="display:inline-flex;align-items:center;gap:.3rem;font-size:.74rem;padding:.28rem .6rem;border-radius:8px;border:1px solid var(--mt-kenar-koyu, #cbd5e1);background:var(--mt-yuzey-2, var(--mt-yuzey-2, #f8fafc));color:var(--mt-metin-koyu, #1e293b);cursor:pointer;text-align:left;font-weight:600;line-height:1.3">
                        <x-filament::icon icon="heroicon-o-bolt" style="width:.85rem;height:.85rem;color:var(--mt-vurgu, #2563eb);flex-shrink:0" />
                        <span>{{ $temizEtiket }}</span>
                    </button>
                @endforeach
            </div>
            <div style="font-size:.72rem;font-weight:700;color:var(--mt-metin-soluk, #64748b);text-transform:uppercase;letter-spacing:.03em;margin-top:.1rem">Mevzuat Soruları</div>
            <div style="display:flex;flex-direction:column;gap:.32rem">
                @foreach (array_slice(\App\Support\GeminiMevzuatDanismani::HAZIR_SORULAR, 0, 3) as $h)
                    <button type="button"
                        class="mehse-asistan-hap"
                        x-on:click="sorGonder(@js($h['soru']))"
                        style="display:flex;align-items:flex-start;gap:.38rem;font-size:.75rem;padding:.35rem .65rem;border-radius:8px;border:1px solid var(--mt-vurgu-kenar, #bfdbfe);background:var(--mt-vurgu-zemin, #eff6ff);color:var(--mt-vurgu-koyu, #1e40af);cursor:pointer;text-align:left;line-height:1.35;white-space:normal">
                        <x-filament::icon icon="heroicon-o-book-open" style="width:.85rem;height:.85rem;margin-top:.12rem;flex-shrink:0" />
                        <span>{{ $h['soru'] }}</span>
                    </button>
                @endforeach
            </div>

            <div style="display:flex;gap:.35rem">
                <input type="text" x-model="soru" maxlength="500"
                    x-on:keydown.enter.prevent="sorGonder()"
                    placeholder="Mevzuat sorunuzu yazın..."
                    style="flex:1;padding:.45rem .6rem;border-radius:8px;border:1px solid var(--mt-kenar-koyu, #cbd5e1);font-size:.8rem;color:var(--mt-metin-koyu, #0f172a);background:var(--mt-yuzey, #fff)">
                <button type="button" x-on:click="sorGonder()" :disabled="yukleniyor"
                    style="padding:.45rem .8rem;border-radius:8px;border:none;background:var(--mt-vurgu, #2563eb);color:#fff;font-size:.8rem;font-weight:600;cursor:pointer">
                    <span x-text="yukleniyor ? '...' : 'Sor'">Sor</span>
                </button>
            </div>

            <template x-if="hata">
                <div style="font-size:.78rem;color:var(--mt-tehlike, #dc2626)" x-text="hata"></div>
            </template>

            <template x-if="yanit">
                <div style="background:var(--mt-yuzey-2, var(--mt-yuzey-2, #f8fafc));border:1px solid var(--mt-kenar, #e2e8f0);border-radius:10px;padding:.65rem .75rem;font-size:.79rem;line-height:1.45;white-space:pre-line;color:var(--mt-metin-koyu, #1e293b)" x-text="yanit"></div>
            </template>
        </div>
    </div>

    <div style="display:flex;justify-content:flex-end">
        <button
            type="button"
            x-on:click="acik = !acik"
            style="width:2.5rem;height:2.5rem;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;border:1px solid var(--mt-vurgu-koyu, #1d4ed8);background:var(--mt-vurgu, #2563eb);color:#ffffff;cursor:pointer;box-shadow:var(--mt-golge-dugme, 0 8px 20px -4px rgb(37 99 235 / .45))"
            aria-label="İSG Mevzuat Asistanı"
            title="İSG Mevzuat Asistanı (6331 & Yönetmelikler)"
        >
            <x-filament::icon icon="heroicon-o-scale" style="width:1.2rem;height:1.2rem" />
        </button>
    </div>
</div>
@endif
