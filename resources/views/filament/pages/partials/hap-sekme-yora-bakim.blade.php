@php
    $yb = $this->yoraBakimAnaliz;
    $yoraList = (array) ($this->veri['yora_kayitlari'] ?? []);
    $bakimList = $yb['bakim']['satirlar'] ?? [];
    $yoraKat = \App\Support\HapYoraVeBakimServisi::YORA_KATEGORILER;
    $bakimKat = \App\Support\HapYoraVeBakimServisi::BAKIM_KATEGORILER;
@endphp

{{-- MODÜL 3A: YORA (EK 1-C FORM-48 & FORM-49) BLOK BAZLI RİSK AZALTMA --}}
<x-filament::section icon="heroicon-o-shield-exclamation" icon-color="warning" collapsible>
    <x-slot name="heading">Modül 3A — YORA (EK 1-C Form-48 &amp; Form-49) Blok Bazlı Sabitleme &amp; Risk Azaltma (%{{ $yb['yora']['yuzde'] }} Tamamlandı)</x-slot>
    <x-slot name="description">Kılavuz v2 Md. 8.3–8.4 gereği yapısal dayanıklılık (Form-48) ile cihaz/dolap/raf/O₂ tüpü/sunucu sabitlemelerinin (Form-49) blok bazlı yıllık takibi.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
            <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="yoraBakimPdfIndir('form48_49')">
                Form-48/49 PDF
            </x-filament::button>
            <x-filament::button size="xs" color="success" icon="heroicon-o-table-cells" wire:click="yoraBakimExcelIndir">
                2 Sekmeli Excel
            </x-filament::button>
            <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="yoraKayitEkle">
                YORA Maddesi Ekle
            </x-filament::button>
        </div>
    </x-slot>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:140px">Blok / Birim</th>
                    <th style="width:170px">Kategori</th>
                    <th>Tespit Edilen Risk / Sorun</th>
                    <th>Alınan Önlem / Sabitleme</th>
                    <th style="width:130px">Sorumlu</th>
                    <th style="width:115px">Termin</th>
                    <th style="width:125px">Durum</th>
                    <th style="width:50px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($yoraList as $idx => $y)
                    @php $st = (string) ($y['durum'] ?? 'Planlandı'); @endphp
                    <tr wire:key="yra-{{ $idx }}" style="{{ $st === 'Kritik' ? 'background:rgb(220 38 38 / .08)' : ($st === 'Tamamlandı' ? 'background:rgb(22 163 74 / .06)' : '') }}">
                        <td><input type="text" wire:model="veri.yora_kayitlari.{{ $idx }}.blok_birim" style="{{ $kucukAlan }}"></td>
                        <td>
                            <select wire:model="veri.yora_kayitlari.{{ $idx }}.kategori" style="{{ $kucukAlan }}">
                                @foreach ($yoraKat as $yk)
                                    <option value="{{ $yk }}">{{ $yk }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td><input type="text" wire:model="veri.yora_kayitlari.{{ $idx }}.risk_sorun" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.yora_kayitlari.{{ $idx }}.onlem_sabitleme" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.yora_kayitlari.{{ $idx }}.sorumlu" style="{{ $kucukAlan }}"></td>
                        <td><input type="date" wire:model="veri.yora_kayitlari.{{ $idx }}.termin" style="{{ $kucukAlan }}"></td>
                        <td>
                            <select wire:model.live="veri.yora_kayitlari.{{ $idx }}.durum" style="{{ $kucukAlan }}">
                                <option value="Planlandı">Planlandı</option>
                                <option value="Devam Ediyor">Devam Ediyor</option>
                                <option value="Kritik">Kritik !</option>
                                <option value="Tamamlandı">Tamamlandı ✓</option>
                            </select>
                        </td>
                        <td style="text-align:right"><x-filament::button size="xs" color="danger" outlined wire:click="yoraKayitSil({{ $idx }})">Sil</x-filament::button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament::section>

{{-- MODÜL 3B: KRİTİK ALTYAPI PERİYODİK BAKIM, TEST, NDK LİSANS & SKT TAKVİMİ --}}
<x-filament::section icon="heroicon-o-calendar-days" icon-color="danger" collapsible>
    <x-slot name="heading">Modül 3B — Kritik Altyapı Periyodik Bakım, NDK Lisans &amp; SKT Takvimi ({{ $yb['bakim']['gecikmis'] }} Gecikmiş · {{ $yb['bakim']['yaklasan'] }} ≤60 Gün)</x-slot>
    <x-slot name="description">92 Asansör yıllık muayene, 13+4 Jeneratör &amp; UPS yük testi, FM-200/yangın tüpü, 26 Su Deposu 6 aylık temizlik, NDK radyasyon cihazı lisansları ve KBRN/ilaç/gıda SKT alarmları.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
            <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="yoraBakimPdfIndir('bakim_skt')">
                Bakım &amp; SKT PDF
            </x-filament::button>
            <x-filament::button size="xs" color="warning" outlined wire:click="yoraBakimPdfIndir('tumu')">
                Tam YORA+Bakım PDF
            </x-filament::button>
            <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="bakimSktEkle">
                Kalem Ekle
            </x-filament::button>
        </div>
    </x-slot>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:72px">Kod</th>
                    <th style="width:175px">Kategori</th>
                    <th>Ekipman / Sistem / Lisans / SKT</th>
                    <th style="width:92px">Periyot</th>
                    <th style="width:125px">Son Test/Bakım</th>
                    <th style="width:125px">Sonraki / SKT</th>
                    <th style="width:130px">Durum</th>
                    <th style="width:50px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($bakimList as $b)
                    @php
                        $i = (int) $b['index'];
                        $st = $b['durum'] ?? 'belirsiz';
                        $bg = $st === 'err' ? 'background:rgb(220 38 38 / .09)' : ($st === 'warn' ? 'background:rgb(217 119 6 / .09)' : '');
                        $pill = $st === 'ok' ? 'hap-pill-ok' : ($st === 'err' ? 'hap-pill-err' : 'hap-pill-warn');
                    @endphp
                    <tr wire:key="bkm-{{ $i }}" style="{{ $bg }}">
                        <td><input type="text" wire:model="veri.periyodik_bakim_skt.{{ $i }}.kod" style="{{ $kucukAlan }}"></td>
                        <td>
                            <select wire:model="veri.periyodik_bakim_skt.{{ $i }}.kategori" style="{{ $kucukAlan }}">
                                @foreach ($bakimKat as $bk)
                                    <option value="{{ $bk }}">{{ $bk }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td><input type="text" wire:model="veri.periyodik_bakim_skt.{{ $i }}.ekipman_sistem" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.periyodik_bakim_skt.{{ $i }}.periyot" style="{{ $kucukAlan }}"></td>
                        <td><input type="date" wire:model="veri.periyodik_bakim_skt.{{ $i }}.son_tarih" style="{{ $kucukAlan }}"></td>
                        <td><input type="date" wire:model.live="veri.periyodik_bakim_skt.{{ $i }}.sonraki_tarih" style="{{ $kucukAlan }}"></td>
                        <td><span class="acil-pill {{ $pill }}">{{ $b['etiket'] }}</span></td>
                        <td style="text-align:right"><x-filament::button size="xs" color="danger" outlined wire:click="bakimSktSil({{ $i }})">Sil</x-filament::button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="display:flex;justify-content:flex-end;margin-top:.85rem">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">YORA &amp; Periyodik Bakım Takvimini Kaydet</x-filament::button>
    </div>
</x-filament::section>
