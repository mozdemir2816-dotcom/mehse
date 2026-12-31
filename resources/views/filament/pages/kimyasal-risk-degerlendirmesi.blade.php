@php
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    $girdi = 'width:100%;padding:.35rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.78rem';
    $yaklasimRenk = [1 => '#15803d', 2 => '#a16207', 3 => '#c2410c', 4 => '#dc2626'];
@endphp

<x-filament-panels::page>
    <p class="mehse-bolum-aciklama">
        Kimyasal envanterindeki her ürün için tehlike grubu, kullanım miktarı ve uçuculuk/tozlaşma
        girin; kontrol yaklaşımı (1: genel havalandırma → 4: uzman görüşü) COSHH Essentials
        yöntemiyle otomatik hesaplanır. Kimyasal Sicili'ndeki ürünler listeden çekilir.
    </p>

    <x-filament::section icon="heroicon-o-beaker" icon-color="primary">
        <x-slot name="heading">Firma</x-slot>
        <div style="display:flex;gap:1rem;flex-wrap:wrap;align-items:end">
            <select wire:model.live="firmaId" style="{{ $girdi }};max-width:380px">
                <option value="">— Firma seçin —</option>
                @foreach ($this->firmalar as $id => $ad)
                    <option value="{{ $id }}">{{ $ad }}</option>
                @endforeach
            </select>
            @if ($this->firma)
                <div style="width:170px">
                    <label class="mehse-etiket-kucuk">Değerlendirme Tarihi</label>
                    <input type="date" wire:model.blur="degerlendirmeTarihi" style="{{ $girdi }}">
                </div>
            @endif
        </div>
    </x-filament::section>

    @if ($this->firma)
        @if ($this->degerlendirmeBekleyenler->isNotEmpty())
            <div role="alert" style="border:1px solid rgb(217 119 6 / .45);background:rgb(217 119 6 / .08);border-radius:.75rem;padding:.75rem 1rem;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
                <div style="font-size:.84rem;color:var(--mt-uyari-koyu, #92400e)">
                    <strong>{{ $this->degerlendirmeBekleyenler->count() }} ürün değerlendirme bekliyor:</strong>
                    Kimyasal Sicili envanterindeki
                    {{ $this->degerlendirmeBekleyenler->take(4)->pluck('urun_adi')->implode(', ') }}@if ($this->degerlendirmeBekleyenler->count() > 4) ve +{{ $this->degerlendirmeBekleyenler->count() - 4 }} ürün @endif
                    henüz Kimyasal Risk Değerlendirmesine eklenmedi.
                </div>
                <x-filament::button size="xs" color="warning" icon="heroicon-o-bolt" wire:click="tumEnvanteriAktar" wire:loading.attr="disabled">
                    Bekleyenleri Aktar ({{ $this->degerlendirmeBekleyenler->count() }})
                </x-filament::button>
            </div>
        @endif

        @if ($this->sdsEksikUrunler->isNotEmpty())
            <div role="alert" style="border:1px solid rgb(220 38 38 / .4);background:rgb(220 38 38 / .06);border-radius:.75rem;padding:.75rem 1rem;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
                <div style="font-size:.84rem;color:var(--mt-tehlike-koyu, #b91c1c)">
                    <strong>{{ $this->sdsEksikUrunler->count() }} ürünün SDS / GBF belgesi eksik:</strong>
                    {{ $this->sdsEksikUrunler->take(4)->pluck('urun_adi')->implode(', ') }}@if ($this->sdsEksikUrunler->count() > 4) ve +{{ $this->sdsEksikUrunler->count() - 4 }} ürün @endif
                    — tehlike grubu ve kontrol yaklaşımını doğrulamak için SDS/GBF yükleyin.
                </div>
                <x-filament::button tag="a" size="xs" color="danger" icon="heroicon-o-arrow-up-tray"
                    :href="\App\Filament\Pages\KimyasalSicili::getUrl(['firma' => $this->firmaId])">
                    Kimyasal Siciline Git / SDS Yükle
                </x-filament::button>
            </div>
        @endif

        <x-filament::section icon="heroicon-o-plus-circle" icon-color="gray">
            <x-slot name="heading">Kimyasal Ekle</x-slot>

            <div style="{{ $kutu }};display:grid;grid-template-columns:1fr auto auto;gap:.5rem;align-items:end;margin-bottom:.5rem">
                <div>
                    <label style="font-size:.78rem;font-weight:600">Envanterden (Kimyasal Sicili)</label>
                    <select wire:model="yeniUrunId" style="{{ $girdi }}">
                        <option value="">— {{ $this->envanter->count() }} ürün —</option>
                        @foreach ($this->envanter as $u)
                            <option value="{{ $u->id }}">{{ $u->urun_adi }}</option>
                        @endforeach
                    </select>
                </div>
                <x-filament::button size="sm" wire:click="envanterdenEkle">Ekle</x-filament::button>
                @if ($this->envanter->isNotEmpty())
                    <x-filament::button size="sm" color="success" outlined icon="heroicon-o-bolt" wire:click="tumEnvanteriAktar" wire:loading.attr="disabled">
                        Sicilden Tümünü Aktar
                    </x-filament::button>
                @endif
            </div>
            <div style="{{ $kutu }};display:grid;grid-template-columns:1fr auto;gap:.5rem;align-items:end">
                <div>
                    <label style="font-size:.78rem;font-weight:600">Serbest kimyasal adı</label>
                    <input type="text" wire:model="yeniSerbest" style="{{ $girdi }}" placeholder="örn. Tiner / Selülozik">
                </div>
                <x-filament::button size="sm" color="gray" wire:click="serbestEkle">Ekle</x-filament::button>
            </div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-table-cells" icon-color="primary">
            <x-slot name="heading">Değerlendirme ({{ count($satirlar) }} kimyasal)</x-slot>
            <x-slot name="description">Kaydetmek için sağ üstteki “Kaydet”. Kontrol yaklaşımı seçimlere göre otomatik güncellenir.</x-slot>

            @if (count($satirlar) === 0)
                <p style="color:rgb(107 114 128);font-size:.85rem">Yukarıdan kimyasal ekleyin.</p>
            @else
                @foreach ($satirlar as $i => $s)
                    @php
                        $y = $this->yaklasimOnizle($i);
                        $coshh = $this->coshhOnizle($i);
                        $seciliH = is_array($s['h_kodlari'] ?? null) ? $s['h_kodlari'] : [];
                    @endphp
                    <div style="{{ $kutu }};margin-bottom:.6rem">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;margin-bottom:.5rem;flex-wrap:wrap">
                            <input type="text" wire:model.blur="satirlar.{{ $i }}.kimyasal_adi" style="{{ $girdi }};font-weight:700;max-width:320px">
                            <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                                @if (! empty($s['deri_goz_yolu']))
                                    <span style="background:#fef3c7;color:#92400e;border:1px solid #fcd34d;font-weight:700;border-radius:999px;padding:.12rem .5rem;font-size:.72rem">S-Grubu (Deri/Göz)</span>
                                @endif
                                @if ($coshh['svc_ozet'] && $coshh['svc_ozet']['oel_kati'] !== null)
                                    <span style="background:{{ $coshh['svc_ozet']['seviye'] === 'kritik' ? '#fee2e2' : '#eff6ff' }};color:{{ $coshh['svc_ozet']['seviye'] === 'kritik' ? '#991b1b' : '#1d4ed8' }};font-weight:700;border-radius:999px;padding:.12rem .5rem;font-size:.72rem">
                                        SVC {{ number_format($coshh['svc_ozet']['oel_kati'], 1, ',', '.') }}× OEL
                                    </span>
                                @endif
                                <span class="mehse-soluk">Kontrol Yaklaşımı</span>
                                <span style="background:{{ $yaklasimRenk[$y] }};color:#fff;font-weight:700;border-radius:.35rem;padding:.15rem .55rem;font-size:.9rem">{{ $y }}</span>
                                <button type="button" wire:click="satirSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer;font-size:1rem">✕</button>
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.5rem">
                            <div>
                                <label class="mehse-etiket-kucuk">Tehlike Grubu</label>
                                <select wire:model.blur="satirlar.{{ $i }}.tehlike_grubu" style="{{ $girdi }}">
                                    @foreach ($this->gruplar as $g => $ad)
                                        <option value="{{ $g }}">{{ $ad }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="mehse-etiket-kucuk">Kullanım Miktarı</label>
                                <select wire:model.blur="satirlar.{{ $i }}.miktar" style="{{ $girdi }}">
                                    @foreach ($this->miktarlar as $m => $ad)
                                        <option value="{{ $m }}">{{ $ad }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="mehse-etiket-kucuk">Uçuculuk / Tozlaşma</label>
                                <select wire:model.live="satirlar.{{ $i }}.ucuculuk" style="{{ $girdi }}">
                                    @foreach ($this->ucuculukSecenekleri as $u => $ad)
                                        <option value="{{ $u }}">{{ $ad }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="mehse-etiket-kucuk">Kullanım Alanı / Bölüm</label>
                                <input type="text" wire:model.blur="satirlar.{{ $i }}.kullanim_alani" style="{{ $girdi }}">
                            </div>
                        </div>
                        <div style="display:flex;gap:1.2rem;flex-wrap:wrap;margin:.5rem 0">
                            <label style="font-size:.75rem;display:flex;align-items:center;gap:.3rem"><input type="checkbox" wire:model.live="satirlar.{{ $i }}.cmr"> CMR (kanserojen/mutajen/üreme toksik)</label>
                            <label style="font-size:.75rem;display:flex;align-items:center;gap:.3rem"><input type="checkbox" wire:model.live="satirlar.{{ $i }}.deri_goz_yolu"> Deri/göz teması yolu</label>
                        </div>
                        <div style="display:grid;grid-template-columns:2fr 1fr;gap:.5rem">
                            <div>
                                <label class="mehse-etiket-kucuk">Alınan / Önerilen Önlemler</label>
                                <input type="text" wire:model.blur="satirlar.{{ $i }}.alinan_onlemler" style="{{ $girdi }}" placeholder="ikame, LEV, kapalı transfer, KKD, eğitim…">
                            </div>
                            <div>
                                <label class="mehse-etiket-kucuk">Artık Risk</label>
                                <select wire:model.blur="satirlar.{{ $i }}.artik_risk" style="{{ $girdi }}">
                                    <option value="dusuk">Düşük</option>
                                    <option value="orta">Orta</option>
                                    <option value="yuksek">Yüksek</option>
                                </select>
                            </div>
                        </div>

                        {{-- Faz 3.2: COSHH Gelişmiş Modelleme (33 H-Kodu, Kaynama×Sıcaklık, SVC/OEL) --}}
                        <details style="margin-top:.65rem;border:1px solid rgb(107 114 128 / .25);border-radius:.55rem;padding:.55rem .75rem">
                            <summary style="cursor:pointer;font-size:.77rem;font-weight:700;color:var(--mt-vurgu, #2563eb)">
                                🧪 COSHH Gelişmiş Modelleme — 33 Sağlık H-Kodu ({{ count($seciliH) }} seçili) · Kaynama×Sıcaklık · Doymuş Buhar (SVC/OEL)
                            </summary>

                            <div style="margin-top:.6rem">
                                <div style="font-size:.72rem;font-weight:700;margin-bottom:.35rem;color:rgb(107 114 128)">Sağlık H-Kodları (H300–H373) — Seçildikçe Tehlike Grubu (A–E), S-Grubu ve CMR otomatik güncellenir:</div>
                                <div style="display:flex;flex-wrap:wrap;gap:.3rem">
                                    @foreach (\App\Support\CoshhMaruziyetMotoru::H_KODLARI as $hKod => $hMeta)
                                        @php $aktifH = in_array($hKod, $seciliH, true); @endphp
                                        <button
                                            type="button"
                                            wire:click="hKoduToggle({{ $i }}, '{{ $hKod }}')"
                                            title="{{ $hMeta['tanim'] }} (Grup {{ $hMeta['grup'] }}{{ $hMeta['s_grubu'] ? ', S-Grubu' : '' }})"
                                            style="padding:.15rem .42rem;border-radius:.35rem;font-size:.7rem;font-weight:700;cursor:pointer;border:1px solid {{ $aktifH ? '#dc2626' : 'rgb(107 114 128 / .3)' }};background:{{ $aktifH ? '#fee2e2' : 'transparent' }};color:{{ $aktifH ? '#991b1b' : 'inherit' }}"
                                        >
                                            {{ $hKod }} ({{ $hMeta['grup'] }})
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.5rem;margin-top:.65rem">
                                <div>
                                    <label class="mehse-etiket-kucuk">Kaynama Noktası BP (°C)</label>
                                    <input type="number" step="0.1" wire:model.live.debounce.300ms="satirlar.{{ $i }}.kaynama_noktasi_c" style="{{ $girdi }}" placeholder="örn. 80.1">
                                </div>
                                <div>
                                    <label class="mehse-etiket-kucuk">Proses Sıcaklığı T (°C)</label>
                                    <input type="number" step="0.1" wire:model.live.debounce.300ms="satirlar.{{ $i }}.proses_sicakligi_c" style="{{ $girdi }}" placeholder="örn. 20">
                                </div>
                                <div>
                                    <label class="mehse-etiket-kucuk">Buhar Basıncı (Pa)</label>
                                    <input type="number" step="0.1" wire:model.live.debounce.300ms="satirlar.{{ $i }}.buhar_basinci_pa" style="{{ $girdi }}" placeholder="örn. 2900">
                                </div>
                                <div>
                                    <label class="mehse-etiket-kucuk">OEL / TWA Sınırı (ppm)</label>
                                    <input type="number" step="0.01" wire:model.live.debounce.300ms="satirlar.{{ $i }}.oel_ppm" style="{{ $girdi }}" placeholder="örn. 50">
                                </div>
                            </div>

                            @if ($coshh['ucuculuk_ozet'])
                                <div style="margin-top:.45rem;font-size:.74rem;color:#1d4ed8">
                                    <strong>Otomatik Uçuculuk:</strong> {{ $coshh['ucuculuk_ozet']['aciklama'] }}
                                </div>
                            @endif

                            @if ($coshh['svc_ozet'])
                                <div style="margin-top:.35rem;font-size:.74rem;color:{{ $coshh['svc_ozet']['seviye'] === 'kritik' ? '#b91c1c' : '#334155' }}">
                                    <strong>SVC &amp; OEL Analizi:</strong> {{ $coshh['svc_ozet']['uyari'] }}
                                </div>
                            @endif
                        </details>

                        {{-- Kontrol Yaklaşımı 4 Bloklayıcı Kapısı --}}
                        @if ($coshh['ca4_blokaj'])
                            <div role="alert" style="margin-top:.6rem;padding:.65rem .85rem;border-radius:.55rem;background:#fef2f2;border:1.5px solid #dc2626;color:#991b1b;font-size:.77rem">
                                <strong>⛔ {{ $coshh['ca4_mesaj'] }}</strong>
                                <label style="display:flex;align-items:center;gap:.45rem;margin-top:.4rem;font-weight:700;cursor:pointer">
                                    <input type="checkbox" wire:model.live="satirlar.{{ $i }}.uzman_degerlendirme_onayi">
                                    Özel uzman değerlendirmesi / kapalı sistem ve ortam ölçümü planlandığını onaylıyorum.
                                </label>
                            </div>
                        @endif
                    </div>
                @endforeach
            @endif

            <div style="margin-top:.5rem">
                <label style="font-size:.8rem;font-weight:600">Genel Not</label>
                <input type="text" wire:model.blur="genelNot" style="{{ $girdi }}" placeholder="örn. GBF'ler güncel; ölçüm gereken maddeler ortam ölçümüne yönlendirildi">
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
