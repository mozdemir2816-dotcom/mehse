@php
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    $toplamKart = count(\App\Support\ToolboxKartlari::liste());
    $toplamPaket = count(\App\Support\UcluSahaPaketi::konular());
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        <strong>{{ $toplamKart }} hazır mobil ToolBox konuşma kartı</strong>, <strong>{{ $toplamPaket }} konuluk 3'lü Saha Paketi (Özel Eğitim + Talimat + ToolBox)</strong>
        ve kişisel Word/PDF konuşma arşivinize tek yerden ulaşın.
    </p>

    {{-- 35 KONULUK BÜTÜNLEŞİK 3'LÜ SAHA PAKETİ --}}
    <x-filament::section icon="heroicon-o-squares-plus" icon-color="success" collapsible>
        <x-slot name="heading">⚡ 3'lü Saha Paketi — Özel Eğitim + Talimat + ToolBox ({{ $toplamPaket }} Konu)</x-slot>
        <x-slot name="description">Tek tıkla seçtiğiniz konunun Özel Eğitim Katılım Formu + Güvenli Çalışma Talimatı &amp; Tebellüğ Formu + 5 dk ToolBox İmza Föyü belgelerini tek ZIP olarak indirin.</x-slot>

        <div class="mb-3">
            <input type="text" wire:model.live.debounce.250ms="paketArama" placeholder="Paket ara (ör. Yüksekte, LOTO, Forklift, Kazı, Boşluk, Yangın)..." class="mehse-girdi" style="max-width:440px">
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:.6rem">
            @foreach ($this->ucluPaketKonulari as $pAnahtar => $p)
                <div style="background:var(--mt-yuzey, #fff);border:1px solid var(--mt-kenar, #e2e8f0);border-radius:.85rem;padding:.75rem .9rem;display:flex;flex-direction:column;justify-content:space-between;gap:.5rem">
                    <div>
                        <span style="font-size:.68rem;font-weight:700;padding:.1rem .45rem;border-radius:9999px;background:rgb(16 185 129 / .12);color:var(--mt-basari-koyu, #047857)">{{ $p['kategori'] }}</span>
                        <div style="font-weight:700;font-size:.84rem;color:var(--mt-metin-koyu, #0f172a);margin-top:.3rem">{{ $p['ad'] }}</div>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:.35rem">
                        <x-filament::button size="xs" color="success" icon="heroicon-o-archive-box-arrow-down" wire:click="ucluPaketIndir('{{ $pAnahtar }}')">3'lü Paket (ZIP)</x-filament::button>
                        <x-filament::button size="xs" color="gray" tag="a" :href="\App\Filament\Pages\EgitimKatilim::getUrl(['baslik' => $p['egitim_baslik']])">Eğitim Formu →</x-filament::button>
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    {{-- 100+ HAZIR TOOLBOX KONUŞMA KARTI --}}
    <x-filament::section icon="heroicon-o-device-phone-mobile" icon-color="primary">
        <x-slot name="heading">Sahada Okunabilir Hazır ToolBox Kartları ({{ count($this->filtrelenmisKartlar) }} / {{ $toplamKart }})</x-slot>
        <x-slot name="description">Telefondan açıp ekibe okuyun; kartın altından boş katılım imza föyünü (PDF) indirip sahada imzalatın.</x-slot>

        <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:.85rem;align-items:center">
            <input type="text" wire:model.live.debounce.250ms="kartArama" placeholder="ToolBox kartı ara (ör. boşluk, spiral, baret, iskele, elektrik)..." class="mehse-girdi-kompakt" style="flex:1;min-width:220px;max-width:380px">
            <select wire:model.live="kartKategori" class="mehse-girdi-kompakt" style="max-width:290px">
                <option value="tumu">Tüm Kategoriler ({{ $toplamKart }})</option>
                @foreach (\App\Support\ToolboxKartlari::kategoriler() as $kKod => $kAd)
                    <option value="{{ $kKod }}">{{ $kAd }}</option>
                @endforeach
            </select>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.65rem">
            @forelse ($this->filtrelenmisKartlar as $anahtar => $kart)
                <details style="background:var(--mt-yuzey, #fff);border:1px solid var(--mt-kenar, #e2e8f0);border-radius:1rem;padding:.75rem .95rem">
                    <summary style="cursor:pointer;font-weight:700;font-size:.85rem;color:var(--mt-metin-koyu, #0f172a)">
                        {{ $kart['baslik'] }}
                        <span style="font-weight:500;font-size:.72rem;color:var(--mt-metin-soluk, #64748b);white-space:nowrap">· 5 madde</span>
                    </summary>
                    <ol style="margin:.55rem 0 .6rem 1.1rem;font-size:.8rem;color:var(--mt-metin-koyu, #334155);line-height:1.45">
                        @foreach ($kart['maddeler'] as $m)<li style="margin-bottom:.28rem">{{ $m }}</li>@endforeach
                    </ol>
                    <x-filament::button size="xs" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="imzaFoyu('{{ $anahtar }}')">İmza Föyü (PDF)</x-filament::button>
                </details>
            @empty
                <div style="grid-column:1/-1;text-align:center;color:var(--mt-metin-soluk, #64748b);padding:1rem">Aramanızla eşleşen ToolBox kartı bulunamadı.</div>
            @endforelse
        </div>
    </x-filament::section>

    @forelse ($this->konusmalar as $k)
        <div style="{{ $kutu }};display:flex;align-items:flex-start;justify-content:space-between;gap:1rem">
            <div style="font-size:.86rem">
                <div style="font-weight:700">{{ $k->baslik }}</div>
                <div style="color:rgb(107 114 128);margin-top:.15rem">
                    {{ $k->dosya_adi }} ({{ $k->boyutEtiketi() }}) · {{ $k->created_at->format('d.m.Y') }}
                </div>
                @if ($k->aciklama)
                    <div style="margin-top:.3rem">{{ $k->aciklama }}</div>
                @endif
            </div>
            <div style="display:flex;gap:.4rem;flex-shrink:0">
                <x-filament::button size="xs" color="gray" icon="heroicon-o-arrow-down-tray"
                    wire:click="konusmaIndir({{ $k->id }})">İndir</x-filament::button>
                <x-filament::button size="xs" color="danger" icon="heroicon-o-trash"
                    wire:click="konusmaSil({{ $k->id }})"
                    wire:confirm="{{ $k->baslik }} silinsin mi? Dosya da kaldırılır.">Sil</x-filament::button>
            </div>
        </div>
    @empty
        <x-filament::section>
            <div style="text-align:center;color:rgb(107 114 128);padding:1.25rem 0">
                Kendi özel Word/PDF ToolBox dosyanızı da sağ üstteki "Toolbox Konuşması Yükle" butonundan arşivinize ekleyebilirsiniz.
            </div>
        </x-filament::section>
    @endforelse
</x-filament-panels::page>
