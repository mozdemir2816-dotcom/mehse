{{-- Tanıtım turu (11.12.2026) — App\Livewire\TanitimTuru. Hedef öğe vurgulanır, kart yanına konur; hedef yoksa ortada. --}}
<div>
        <script>
            window.mehseTanitimTuru = window.mehseTanitimTuru || function (adimlar) {
                return {
                    adimlar, adim: 0, kutu: null, kartStil: '', onceki: null,
                    baslat() { this.onceki = document.activeElement; this.$nextTick(() => this.goster()); },
                    // Odak kartın içinde kalır (aria-modal); Tab / Shift+Tab kart düğmeleri arasında döner.
                    tuzak(e) {
                        const d = [...this.$refs.kart.querySelectorAll('button')].filter((b) => b.offsetParent !== null);
                        if (! d.length) return;
                        const i = d.indexOf(document.activeElement);
                        e.preventDefault();
                        d[e.shiftKey ? (i <= 0 ? d.length - 1 : i - 1) : (i + 1) % d.length].focus();
                    },
                    hedef() {
                        const s = this.adimlar[this.adim].hedef;
                        const el = s ? document.querySelector(s) : null;
                        if (! el) return null;
                        const r = el.getBoundingClientRect();
                        // Görünmeyen (kapalı menü, telefon) ya da ekran dışı öğe → ortada göster.
                        if (r.width < 4 || r.height < 4 || r.bottom < 0 || r.top > innerHeight) return null;
                        return r;
                    },
                    goster() {
                        const s = this.adimlar[this.adim].hedef;
                        const el = s ? document.querySelector(s) : null;
                        if (el && el.getBoundingClientRect().width > 4) {
                            el.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
                        }
                        this.konumla();
                        this.$nextTick(() => this.$refs.kart?.focus());
                    },
                    konumla() {
                        const r = this.hedef();
                        const pay = 6;
                        if (! r) {
                            this.kutu = null;
                            this.kartStil = 'top:50%;left:50%;transform:translate(-50%,-50%)';
                            return;
                        }
                        // Uzun hedefte (sol menü) vurgu ekranda kalan kısımla sınırlanır.
                        const top = Math.max(r.top, 8) - pay, bottom = Math.min(r.bottom, innerHeight - 8) + pay;
                        this.kutu = { top, left: r.left - pay, width: r.width + pay * 2, height: bottom - top };
                        const kartG = Math.min(360, innerWidth - 24), kartY = 230;
                        let x, y;
                        if (r.right + 16 + kartG < innerWidth && r.width < innerWidth / 2 && r.height > 200) {
                            x = r.right + 16; y = Math.min(Math.max(top, 16), innerHeight - kartY - 16);   // sağına (sol menü)
                        } else {
                            x = Math.min(Math.max(r.left + r.width / 2 - kartG / 2, 12), innerWidth - kartG - 12);
                            y = bottom + 12 + kartY < innerHeight ? bottom + 12 : Math.max(top - kartY - 12, 12);   // altına / üstüne
                        }
                        this.kartStil = `top:${y}px;left:${x}px;width:${kartG}px`;
                    },
                    ileri() { this.adim < this.adimlar.length - 1 ? (this.adim++, this.goster()) : this.bitir(); },
                    geri() { if (this.adim > 0) { this.adim--; this.goster(); } },
                    gec() { this.bitir(); },
                    bitir() { this.onceki?.focus?.(); this.$wire.tamamla(); },
                };
            };
        </script>

    @if ($acik)
        <div x-data="mehseTanitimTuru(@js($adimlar))" x-init="baslat()" x-on:keydown.escape.window="gec()"
            x-on:keydown.right.window="ileri()" x-on:keydown.tab="tuzak($event)" x-on:keydown.left.window="geri()" x-on:resize.window="konumla()"
            class="mehse-tur" role="dialog" aria-modal="true" aria-labelledby="mehse-tur-baslik" aria-describedby="mehse-tur-metin">
            <div class="mehse-tur-perde" x-bind:class="{ 'seffaf': kutu }"></div>
            <div class="mehse-tur-vurgu" x-show="kutu" x-bind:style="kutu ? `top:${kutu.top}px;left:${kutu.left}px;width:${kutu.width}px;height:${kutu.height}px` : ''"></div>

            <div class="mehse-tur-kart" x-ref="kart" tabindex="-1" x-bind:style="kartStil">
                <div class="mehse-tur-ust">
                    <span class="mehse-tur-sayac" x-text="`${adim + 1} / ${adimlar.length}`"></span>
                    <button type="button" class="mehse-tur-kapat" x-on:click="gec()" aria-label="Turu kapat">
                        <x-filament::icon icon="heroicon-m-x-mark" class="h-5 w-5" />
                    </button>
                </div>
                <h2 id="mehse-tur-baslik" x-text="adimlar[adim].baslik"></h2>
                <p id="mehse-tur-metin" x-text="adimlar[adim].metin"></p>
                <div class="mehse-tur-noktalar" aria-hidden="true">
                    <template x-for="(a, i) in adimlar" :key="i"><span :class="{ 'aktif': i === adim }"></span></template>
                </div>
                <div class="mehse-tur-alt">
                    <button type="button" class="mehse-tur-dugme ikincil" x-on:click="gec()">Geç</button>
                    <div style="display:flex;gap:.5rem">
                        <button type="button" class="mehse-tur-dugme ikincil" x-show="adim > 0" x-on:click="geri()">Geri</button>
                        <button type="button" class="mehse-tur-dugme birincil" x-on:click="ileri()"
                            x-text="adim === adimlar.length - 1 ? 'Bitir' : 'İleri'"></button>
                    </div>
                </div>
            </div>
        </div>


        <style>
            .mehse-tur { position: fixed; inset: 0; z-index: 70; }
            .mehse-tur-perde { position: fixed; inset: 0; background: rgb(15 23 42 / .55); }
            .mehse-tur-perde.seffaf { background: transparent; }
            .mehse-tur-vurgu { position: fixed; border-radius: .75rem; box-shadow: 0 0 0 9999px rgb(15 23 42 / .55), 0 0 0 3px var(--primary-500); pointer-events: none;
                transition: top .2s ease-out, left .2s ease-out, width .2s ease-out, height .2s ease-out; }
            .mehse-tur-kart { position: fixed; width: min(360px, calc(100vw - 24px)); background: var(--mt-yuzey, #fff); color: var(--mt-metin-koyu, #0f172a); border-radius: .9rem; padding: 1rem 1.1rem;
                box-shadow: 0 20px 48px rgb(15 23 42 / .28); outline: none; }
            .dark .mehse-tur-kart { background: rgb(17 24 39); color: rgb(241 245 249); }
            .mehse-tur-kart:focus-visible { box-shadow: 0 0 0 3px var(--primary-500), 0 20px 48px rgb(15 23 42 / .28); }
            .mehse-tur-ust { display: flex; align-items: center; justify-content: space-between; margin-bottom: .2rem; }
            .mehse-tur-sayac { font-size: .78rem; font-weight: 600; color: rgb(71 85 105); }
            .dark .mehse-tur-sayac { color: rgb(148 163 184); }
            .mehse-tur-kapat { display: inline-flex; align-items: center; justify-content: center; width: 44px; height: 44px; margin: -.6rem -.7rem -.6rem 0; border-radius: .6rem; color: rgb(100 116 139); }
            .mehse-tur-kapat:hover { background: rgb(241 245 249); color: rgb(15 23 42); }
            .mehse-tur-kart h2 { font-size: 1.05rem; font-weight: 700; margin: 0 0 .35rem; }
            .mehse-tur-kart p { font-size: .92rem; line-height: 1.55; margin: 0; color: rgb(51 65 85); }
            .dark .mehse-tur-kart p { color: rgb(203 213 225); }
            .mehse-tur-noktalar { display: flex; gap: .3rem; margin: .8rem 0 .7rem; }
            .mehse-tur-noktalar span { width: .45rem; height: .45rem; border-radius: 999px; background: rgb(203 213 225); }
            .mehse-tur-noktalar span.aktif { width: 1.1rem; background: var(--primary-600); }
            .mehse-tur-alt { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
            .mehse-tur-dugme { min-height: 44px; padding: 0 1rem; border-radius: .6rem; font-size: .9rem; font-weight: 600; }
            .mehse-tur-dugme.birincil { background: var(--primary-600); color: #fff; }
            .mehse-tur-dugme.birincil:hover { background: var(--primary-700); }
            .mehse-tur-dugme.ikincil { color: rgb(51 65 85); }
            .mehse-tur-dugme.ikincil:hover { background: rgb(241 245 249); }
            .dark .mehse-tur-dugme.ikincil { color: rgb(203 213 225); }
            .dark .mehse-tur-dugme.ikincil:hover { background: rgb(31 41 55); }
            .mehse-tur-dugme:focus-visible, .mehse-tur-kapat:focus-visible { outline: 3px solid var(--primary-500); outline-offset: 2px; }
            @media (prefers-reduced-motion: reduce) { .mehse-tur-vurgu { transition: none; } }
        </style>
    @endif
</div>
