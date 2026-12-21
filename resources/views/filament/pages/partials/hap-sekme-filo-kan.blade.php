@php
    $fk = $this->filoKanAnaliz;
    $filo = (array) ($this->veri['arac_filosu'] ?? []);
    $kan = (array) ($this->veri['kan_merkezi_stok'] ?? []);
@endphp

{{-- MODÜL 4A: HASTANE ARAÇ FİLOSU (8 ARAÇ + 13 ŞOFÖR + 13 İÇ ARAÇ) --}}
<x-filament::section icon="heroicon-o-truck" icon-color="warning" collapsible collapsed>
    <x-slot name="heading">7. Modül 4A — Araç Filosu ({{ $fk['filo']['arac_toplam'] }} Araç · {{ $fk['filo']['sofor_toplam'] }} Şoför · {{ $fk['filo']['ic_arac_toplam'] }} Hastane İçi Araç)</x-slot>
    <x-slot name="description">Word TBL#1503 ambulans/hizmet aracı, plaka, muayene/sigorta bitiş alarmları ve 13 şoför iletişim/ehliyet listesi.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
            <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="filoKanPdfIndir(false)">İç Nüsha PDF</x-filament::button>
            <x-filament::button size="xs" color="warning" outlined wire:click="filoKanPdfIndir(true)">KVKK PDF</x-filament::button>
            <x-filament::button size="xs" color="success" icon="heroicon-o-table-cells" wire:click="filoKanExcelIndir">4 Sekmeli Excel</x-filament::button>
            <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="aracEkle">Araç Ekle</x-filament::button>
        </div>
    </x-slot>

    <div style="overflow-x:auto;margin-bottom:.9rem">
        <table class="hap-table">
            <thead><tr><th>Araç Adı</th><th style="width:120px">Plaka</th><th>Kullanım Amacı</th><th style="width:125px">Muayene Bitiş</th><th style="width:125px">Sigorta Bitiş</th><th style="width:115px">Durum</th><th style="width:50px"></th></tr></thead>
            <tbody>
                @foreach ($fk['filo']['arac_satirlar'] as $a)
                    @php
                        $i = (int) $a['index'];
                        $pill = $a['durum'] === 'ok' ? 'hap-pill-ok' : ($a['durum'] === 'err' ? 'hap-pill-err' : 'hap-pill-warn');
                    @endphp
                    <tr wire:key="arc-{{ $i }}">
                        <td><input type="text" wire:model="veri.arac_filosu.araclar.{{ $i }}.arac_adi" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.arac_filosu.araclar.{{ $i }}.plaka" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.arac_filosu.araclar.{{ $i }}.kullanim_amaci" style="{{ $kucukAlan }}"></td>
                        <td><input type="date" wire:model.live="veri.arac_filosu.araclar.{{ $i }}.muayene_bitis" style="{{ $kucukAlan }}"></td>
                        <td><input type="date" wire:model.live="veri.arac_filosu.araclar.{{ $i }}.sigorta_bitis" style="{{ $kucukAlan }}"></td>
                        <td><span class="acil-pill {{ $pill }}">{{ $a['etiket'] }}</span></td>
                        <td style="text-align:right"><x-filament::button size="xs" color="danger" outlined wire:click="aracSil({{ $i }})">Sil</x-filament::button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div style="display:flex;justify-content:space-between;align-items:center;margin:.5rem 0 .4rem">
        <h4 style="font-size:.8rem;font-weight:800;color:#2563eb;margin:0">Görevli Şoförler ({{ count($filo['soforler'] ?? []) }} Kişi)</h4>
        <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="soforEkle">Şoför Ekle</x-filament::button>
    </div>
    <div style="overflow-x:auto;margin-bottom:.9rem">
        <table class="hap-table">
            <thead><tr><th style="width:55px">No</th><th>Ad Soyad</th><th style="width:120px">Mezuniyet</th><th style="width:110px">Meslek</th><th style="width:140px">Telefon</th><th style="width:75px">Ehliyet</th><th style="width:50px"></th></tr></thead>
            <tbody>
                @foreach ((array) ($filo['soforler'] ?? []) as $idx => $s)
                    <tr wire:key="sfr-{{ $idx }}">
                        <td><input type="number" wire:model="veri.arac_filosu.soforler.{{ $idx }}.sira" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.arac_filosu.soforler.{{ $idx }}.ad_soyad" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.arac_filosu.soforler.{{ $idx }}.mezuniyet" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.arac_filosu.soforler.{{ $idx }}.meslek" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.arac_filosu.soforler.{{ $idx }}.telefon" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.arac_filosu.soforler.{{ $idx }}.ehliyet" style="{{ $kucukAlan }}"></td>
                        <td style="text-align:right"><x-filament::button size="xs" color="danger" outlined wire:click="soforSil({{ $idx }})">Sil</x-filament::button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <h4 style="font-size:.8rem;font-weight:800;color:#2563eb;margin:.4rem 0 .4rem">Hastane İçi Taşıma / Ulaşım Araçları ({{ $fk['filo']['ic_arac_toplam'] }} Adet)</h4>
    <div class="hap-grid-3">
        @foreach ((array) ($filo['ic_araclar'] ?? []) as $idx => $ic)
            <div wire:key="icar-{{ $idx }}">
                <label style="{{ $lb }}">{{ $ic['arac'] ?? '' }}</label>
                <input type="number" wire:model.live.debounce.250ms="veri.arac_filosu.ic_araclar.{{ $idx }}.miktar" style="{{ $kucukAlan }}">
            </div>
        @endforeach
    </div>
</x-filament::section>

{{-- MODÜL 4B: KAN TRANSFÜZYON MERKEZİ KRİTİK STOK EŞİKLERİ --}}
<x-filament::section icon="heroicon-o-beaker" icon-color="danger" collapsible collapsed>
    <x-slot name="heading">8. Modül 4B — Kan Transfüzyon Merkezi Kritik Stok Eşikleri (Eritrosit: {{ $fk['kan']['eritrosit_mevcut'] }}/{{ $fk['kan']['eritrosit_esik'] }} · TDP: {{ $fk['kan']['tdp_mevcut'] }}/{{ $fk['kan']['tdp_esik'] }})</x-slot>
    <x-slot name="description">24 saat kesintisiz hizmet (Gündüz {{ $kan['gunduz_personel'] ?? 15 }} / Gece {{ $kan['gece_personel'] ?? 4 }} kişi). Kritik eşiğin altına düşen kan grubu kırmızı alarm verir (Kızılay Bölge Kan Merkezi acil talep).</x-slot>

    @if (! empty($fk['kan']['kritik_alti']))
        <div style="margin-bottom:.75rem;padding:.6rem .85rem;border-radius:.55rem;background:rgb(220 38 38 / .1);border:1px solid rgb(220 38 38 / .35);color:#b91c1c;font-size:.79rem;font-weight:700">
            Kritik Eşik Altında Kan Ürünü: {{ implode(' · ', $fk['kan']['kritik_alti']) }}
        </div>
    @endif

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:110px">Kan Grubu</th>
                    <th>Eritrosit Eşik</th><th>Eritrosit Mevcut</th>
                    <th>TDP Eşik</th><th>TDP Mevcut</th>
                    <th>Kriyopres. Eşik</th><th>Kriyopres. Mevcut</th>
                </tr>
            </thead>
            <tbody>
                @foreach ((array) ($kan['gruplar'] ?? []) as $idx => $g)
                    @php
                        $eAz = (int) ($g['eritrosit_mevcut'] ?? 0) < (int) ($g['eritrosit_esik'] ?? 0);
                        $tAz = (int) ($g['tdp_mevcut'] ?? 0) < (int) ($g['tdp_esik'] ?? 0);
                        $kAz = (int) ($g['kriyo_mevcut'] ?? 0) < (int) ($g['kriyo_esik'] ?? 0);
                    @endphp
                    <tr wire:key="kan-{{ $idx }}" style="{{ ($eAz || $tAz || $kAz) ? 'background:rgb(220 38 38 / .08)' : '' }}">
                        <td style="font-weight:800">{{ $g['grup'] ?? '' }}</td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.kan_merkezi_stok.gruplar.{{ $idx }}.eritrosit_esik" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.kan_merkezi_stok.gruplar.{{ $idx }}.eritrosit_mevcut" style="{{ $kucukAlan }};{{ $eAz ? 'border-color:#dc2626;font-weight:700' : '' }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.kan_merkezi_stok.gruplar.{{ $idx }}.tdp_esik" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.kan_merkezi_stok.gruplar.{{ $idx }}.tdp_mevcut" style="{{ $kucukAlan }};{{ $tAz ? 'border-color:#dc2626;font-weight:700' : '' }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.kan_merkezi_stok.gruplar.{{ $idx }}.kriyo_esik" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.kan_merkezi_stok.gruplar.{{ $idx }}.kriyo_mevcut" style="{{ $kucukAlan }};{{ $kAz ? 'border-color:#dc2626;font-weight:700' : '' }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="display:flex;justify-content:flex-end;margin-top:.8rem">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Araç Filosu &amp; Kan Stoklarını Kaydet</x-filament::button>
    </div>
</x-filament::section>
