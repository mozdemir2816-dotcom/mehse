@if (filament()->auth()->check())
@php
    $hizliUid = (int) filament()->auth()->id();
    $hizliFirmalarYukle = fn () => \App\Models\Firma::query()
        ->where('user_id', $hizliUid)
        ->where('aktif', true)
        ->orderBy('unvan')
        ->get(['id', 'unvan', 'tehlike_sinifi', 'calisan_sayisi'])
        ->map(fn ($f) => [
            'id' => $f->id,
            'unvan' => $f->unvan,
            'sinif' => match ($f->tehlike_sinifi) {
                'cok_tehlikeli' => 'Çok Tehlikeli',
                'tehlikeli' => 'Tehlikeli',
                default => 'Az Tehlikeli',
            },
            'calisan' => (int) $f->calisan_sayisi,
            'anasayfa' => \App\Filament\Pages\FirmaAnasayfasi::getUrl(['firma' => $f->id]),
            'calisanlar' => \App\Filament\Pages\FirmaCalisanlari::getUrl(['firma' => $f->id]),
            'ekipmanlar' => \App\Filament\Pages\FirmaEkipmanlari::getUrl(['firma' => $f->id]),
            'kimyasallar' => \App\Filament\Pages\FirmaKimyasallari::getUrl(['firma' => $f->id]),
        ])
        ->values()
        ->all();

    $hizliFirmalar = app()->runningUnitTests()
        ? $hizliFirmalarYukle()
        : \Illuminate\Support\Facades\Cache::remember("mehse_hizli_firmalar:{$hizliUid}", 60, $hizliFirmalarYukle);
@endphp

<div
    x-data="{
        acik: false,
        q: '',
        firmalar: @js($hizliFirmalar),
        buSayfaUrl(id) {
            try {
                const u = new URL(window.location.href);
                u.searchParams.set('firma', String(id));
                return u.pathname + '?' + u.searchParams.toString();
            } catch (e) {
                return '?firma=' + id;
            }
        },
        get filtrelenmis() {
            const s = (this.q || '').toLocaleLowerCase('tr').trim();
            if (!s) return this.firmalar.slice(0, 12);
            return this.firmalar.filter(f => f.unvan.toLocaleLowerCase('tr').includes(s)).slice(0, 15);
        },
        ac() {
            this.acik = true;
            this.q = '';
            this.$nextTick(() => this.$refs.arama?.focus());
        }
    }"
    x-on:keydown.window.alt.f.prevent="ac()"
    x-on:mehse-firma-secici-ac.window="ac()"
    x-on:keydown.escape.window="acik = false"
>
    <template x-if="acik">
        <div style="position:fixed;inset:0;z-index:80;background:rgb(15 23 42 / .55);display:flex;align-items:flex-start;justify-content:center;padding:8vh 1rem 1rem" x-on:click.self="acik = false">
            <div style="width:min(640px, 96vw);background:var(--fi-body-bg, #fff);color:var(--text-heading, #0f172a);border-radius:.9rem;border:1px solid rgb(107 114 128 / .3);box-shadow:0 24px 60px rgb(0 0 0 / .35);overflow:hidden">
                <div style="padding:.8rem 1rem;border-bottom:1px solid rgb(107 114 128 / .2);display:flex;align-items:center;gap:.6rem">
                    <span style="font-size:.95rem">🏢</span>
                    <input x-ref="arama" x-model="q" type="text" placeholder="Hızlı Firma Değiştir (40+ firma içinde ara...)"
                        style="flex:1;border:none;outline:none;background:transparent;font-size:.9rem;font-weight:600;color:inherit">
                    <span style="font-size:.68rem;font-weight:700;padding:.18rem .45rem;border-radius:.35rem;border:1px solid rgb(107 114 128 / .35);color:rgb(107 114 128)">ESC</span>
                </div>
                <div style="max-height:58vh;overflow-y:auto;padding:.55rem">
                    <template x-for="f in filtrelenmis" :key="f.id">
                        <div style="padding:.55rem .7rem;border-radius:.55rem;display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;border-bottom:1px solid rgb(107 114 128 / .12)">
                            <div>
                                <a :href="f.anasayfa" style="font-weight:800;font-size:.86rem;color:inherit;text-decoration:none" x-text="f.unvan"></a>
                                <div style="font-size:.71rem;color:rgb(107 114 128)" x-text="f.sinif + ' · ' + f.calisan + ' çalışan'"></div>
                            </div>
                            <div style="display:flex;gap:.32rem;flex-wrap:wrap">
                                <a :href="buSayfaUrl(f.id)" style="font-size:.75rem;font-weight:700;padding:.24rem .55rem;border-radius:.38rem;background:var(--mt-vurgu, #2563EB);color:#fff;text-decoration:none">Bu Sayfada Aç</a>
                                <a :href="f.anasayfa" style="font-size:.75rem;font-weight:700;padding:.24rem .5rem;border-radius:.38rem;background:rgb(15 118 110);color:#fff;text-decoration:none">Anasayfa</a>
                                <a :href="f.calisanlar" style="font-size:.75rem;font-weight:700;padding:.24rem .48rem;border-radius:.38rem;border:1px solid rgb(107 114 128 / .3);color:inherit;text-decoration:none">Çalışan</a>
                                <a :href="f.ekipmanlar" style="font-size:.75rem;font-weight:700;padding:.24rem .48rem;border-radius:.38rem;border:1px solid rgb(107 114 128 / .3);color:inherit;text-decoration:none">Ekipman</a>
                                <a :href="f.kimyasallar" style="font-size:.75rem;font-weight:700;padding:.24rem .48rem;border-radius:.38rem;border:1px solid rgb(107 114 128 / .3);color:inherit;text-decoration:none">Kimyasal</a>
                            </div>
                        </div>
                    </template>
                    <div x-show="filtrelenmis.length === 0" style="padding:1.5rem;text-align:center;font-size:.82rem;color:rgb(107 114 128)">
                        Eşleşen firma bulunamadı.
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
@endif
