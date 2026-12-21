@php
    $evraklar = (array) ($this->veri['evrak_kasasi'] ?? []);
    $evrakKatlar = \App\Support\HapRehberVeArsivServisi::EVRAK_KATEGORILERI;
@endphp

{{-- MODÜL 5B & 6A: KROKİ/HARİTA (EK 4-D/4-R) & ISLAK İMZALI EVRAK ARŞİV KASASI --}}
<x-filament::section icon="heroicon-o-folder-open" icon-color="warning" collapsible>
    <x-slot name="heading">Modül 5B &amp; 6A — Kroki/Harita (EK 4-D/4-R) &amp; Islak İmzalı Evrak Arşiv Kasası ({{ count($evraklar) }} Dosya)</x-slot>
    <x-slot name="description">Denetime hazır güvenli özel kasa (yalnız yetkili hesaplar indirir): Toplanma/Triyaj/Heliport/B03 krokileri, imzalı EK 3-A/3-B, 15 Ocak/15 Şubat EBYS yazıları, EK 4-H protokol taramaları ve BRS yapısal raporları.</x-slot>

    <div style="padding:.85rem;border-radius:.75rem;border:1.5px dashed rgb(217 119 6 / .45);background:rgb(217 119 6 / .04);margin-bottom:.9rem">
        <div class="hap-grid-4" style="margin-bottom:.65rem">
            <div>
                <label style="{{ $lb }}">Plan Yılı</label>
                <input type="text" wire:model="evrakYili" style="{{ $kucukAlan }}" placeholder="2027">
            </div>
            <div>
                <label style="{{ $lb }}">Kategori</label>
                <select wire:model="evrakKategori" style="{{ $kucukAlan }}">
                    @foreach ($evrakKatlar as $ek)
                        <option value="{{ $ek }}">{{ $ek }}</option>
                    @endforeach
                </select>
            </div>
            <div style="grid-column:span 2">
                <label style="{{ $lb }}">Belge / Kroki Başlığı</label>
                <input type="text" wire:model="evrakBaslik" style="{{ $kucukAlan }}" placeholder="Örn: 2027 Islak İmzalı EK 3-A/3-B veya Acil Triyaj Krokisi">
            </div>
        </div>
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.65rem">
            <input type="file" wire:model="yuklenecekEvrak" accept=".pdf,.png,.jpg,.jpeg,.docx,.xlsx" style="font-size:.8rem">
            <x-filament::button size="sm" color="warning" icon="heroicon-o-arrow-up-tray" wire:click="evrakKasasinaYukle" wire:loading.attr="disabled">
                Kasaya Yükle
            </x-filament::button>
            <span wire:loading wire:target="yuklenecekEvrak,evrakKasasinaYukle" style="font-size:.77rem;color:#b45309">Yükleniyor…</span>
        </div>
        @error('yuklenecekEvrak') <div style="color:#dc2626;font-size:.76rem;margin-top:.35rem">{{ $message }}</div> @enderror
        @error('evrakBaslik') <div style="color:#dc2626;font-size:.76rem;margin-top:.35rem">{{ $message }}</div> @enderror
    </div>

    @if ($evraklar !== [])
        <div style="overflow-x:auto">
            <table class="hap-table">
                <thead>
                    <tr>
                        <th style="width:65px">Yıl</th>
                        <th style="width:210px">Kategori</th>
                        <th>Belge / Kroki Başlığı</th>
                        <th style="width:90px">Boyut</th>
                        <th style="width:125px">Yüklenme</th>
                        <th style="width:140px;text-align:right">İşlem</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($evraklar as $idx => $ev)
                        <tr wire:key="evk-{{ $idx }}">
                            <td style="font-weight:700">{{ $ev['yil'] ?? '' }}</td>
                            <td style="font-size:.75rem">{{ $ev['kategori'] ?? '' }}</td>
                            <td style="font-weight:600">{{ $ev['baslik'] ?? $ev['dosya'] ?? '' }}</td>
                            <td>{{ $ev['boyut_kb'] ?? 0 }} KB</td>
                            <td style="font-size:.75rem;color:rgb(100 116 139)">{{ $ev['tarih'] ?? '' }}</td>
                            <td style="text-align:right;white-space:nowrap">
                                <x-filament::button size="xs" color="primary" outlined wire:click="evrakIndir({{ $idx }})">İndir</x-filament::button>
                                <x-filament::button size="xs" color="danger" outlined wire:click="evrakSil({{ $idx }})" wire:confirm="Bu belge kalıcı olarak silinsin mi?">Sil</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div style="font-size:.8rem;color:rgb(100 116 139)">
            Henüz yüklenmiş kroki veya ıslak imzalı belge yok. Yukarıdan PDF, PNG/JPG kroki veya imzalı onay taramalarını yükleyerek yıllık denetim kasası oluşturabilirsiniz.
        </div>
    @endif
</x-filament::section>
