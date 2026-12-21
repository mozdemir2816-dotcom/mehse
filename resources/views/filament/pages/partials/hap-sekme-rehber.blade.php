@php
    $ra = $this->rehberAnaliz;
    $qRehber = mb_strtolower(trim($this->rehberArama));
@endphp

{{-- MODÜL 5A: DIŞ KURUM & TAMP ACİL İLETİŞİM REHBERİ (EK 1-C FORM-47 / HAP.FR.47) --}}
<x-filament::section icon="heroicon-o-phone" icon-color="danger" collapsible>
    <x-slot name="heading">Modül 5 — Dış Kurum &amp; TAMP Acil İletişim Rehberi (EK 1-C Form-47 · {{ $ra['toplam'] }} Hat · {{ $ra['uydu_sayisi'] }} Uydu)</x-slot>
    <x-slot name="description">Word HAP.FR.47 resmi acil iletişim rehberi (SAKOM, 112 KKM, AFAD + Uydu Telefonları, KBRN, BUSKİ, İtfaiye, Kızılay, Komşu Hastaneler). 6 ayda bir teyit edilmeyen hatlar sarı vurgulanır.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
            <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="form47PdfIndir">
                Form-47 OYM Duvar PDF
            </x-filament::button>
            <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="rehberSatirEkle">
                Kurum / Hat Ekle
            </x-filament::button>
        </div>
    </x-slot>

    <div style="margin-bottom:.75rem">
        <input type="search" wire:model.live.debounce.250ms="rehberArama" placeholder="Kurum, uydu, AFAD, SAKOM, 112, KBRN veya numara ara..." style="{{ $kucukAlan }};max-width:380px">
    </div>

    <div style="overflow-x:auto;max-height:380px;overflow-y:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th>Kurum / Makam Adı</th>
                    <th style="width:185px">Telefon / Uydu / Faks</th>
                    <th style="width:135px">Hat Türü</th>
                    <th style="width:125px">Son Teyit (6 Ay)</th>
                    <th style="width:50px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($ra['satirlar'] as $r)
                    @php
                        $i = (int) $r['index'];
                        $uygun = $qRehber === '' || str_contains(mb_strtolower(($r['kurum'] ?? '').' '.($r['telefon'] ?? '').' '.($r['ozellik'] ?? '')), $qRehber);
                        $isUydu = str_contains(mb_strtolower((string) ($r['ozellik'] ?? '')), 'uydu');
                    @endphp
                    @if ($uygun)
                        <tr wire:key="f47-{{ $i }}" style="{{ $isUydu ? 'background:rgb(234 179 8 / .12)' : (! empty($r['teyit_gerekli']) ? 'background:rgb(217 119 6 / .07)' : '') }}">
                            <td><input type="text" wire:model="veri.dis_kurum_rehberi.{{ $i }}.kurum" style="{{ $kucukAlan }}"></td>
                            <td><input type="text" wire:model="veri.dis_kurum_rehberi.{{ $i }}.telefon" style="{{ $kucukAlan }};font-family:monospace;font-weight:700"></td>
                            <td><input type="text" wire:model="veri.dis_kurum_rehberi.{{ $i }}.ozellik" style="{{ $kucukAlan }}"></td>
                            <td><input type="date" wire:model="veri.dis_kurum_rehberi.{{ $i }}.son_teyit" style="{{ $kucukAlan }}"></td>
                            <td style="text-align:right"><x-filament::button size="xs" color="danger" outlined wire:click="rehberSatirSil({{ $i }})">Sil</x-filament::button></td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="display:flex;justify-content:flex-end;margin-top:.8rem">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Form-47 Rehberini Kaydet</x-filament::button>
    </div>
</x-filament::section>
