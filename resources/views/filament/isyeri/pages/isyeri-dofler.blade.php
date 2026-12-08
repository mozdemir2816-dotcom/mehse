<x-filament-panels::page>
    <div style="margin-bottom:.75rem;padding:.7rem 1rem;border-radius:.65rem;background:#EFF6FF;border:1px solid #BFDBFE;color:#1E3A8A;font-size:.82rem">
        <strong>{{ $this->firma->unvan }}</strong> — Salt okunur DÖF ve termin takip ekranı. DÖF oluşturma ve kapatma işlemleri yalnızca yetkili İSG uzmanınız tarafından gerçekleştirilir.
    </div>

    <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.85rem">
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">
            <button type="button" wire:click="sekmeSec('acik')"
                style="display:inline-flex;align-items:center;gap:.45rem;padding:.45rem .9rem;border-radius:.55rem;font-size:.82rem;font-weight:700;cursor:pointer;border:1px solid {{ $sekme === 'acik' ? '#1D4ED8' : '#CBD5E1' }};background:{{ $sekme === 'acik' ? '#EFF6FF' : '#FFFFFF' }};color:{{ $sekme === 'acik' ? '#1D4ED8' : '#475569' }}">
                <span>Açık DÖF'ler</span>
                <span style="padding:.06rem .45rem;border-radius:9999px;font-size:.72rem;background:{{ $sekme === 'acik' ? '#1D4ED8' : '#E2E8F0' }};color:{{ $sekme === 'acik' ? '#FFFFFF' : '#334155' }}">{{ $this->acikMaddeler->count() }}</span>
            </button>
            <button type="button" wire:click="sekmeSec('kapali')"
                style="display:inline-flex;align-items:center;gap:.45rem;padding:.45rem .9rem;border-radius:.55rem;font-size:.82rem;font-weight:700;cursor:pointer;border:1px solid {{ $sekme === 'kapali' ? '#15803D' : '#CBD5E1' }};background:{{ $sekme === 'kapali' ? '#DCFCE7' : '#FFFFFF' }};color:{{ $sekme === 'kapali' ? '#166534' : '#475569' }}">
                <span>Kapatılanlar (Arşiv)</span>
                <span style="padding:.06rem .45rem;border-radius:9999px;font-size:.72rem;background:{{ $sekme === 'kapali' ? '#15803D' : '#E2E8F0' }};color:{{ $sekme === 'kapali' ? '#FFFFFF' : '#334155' }}">{{ $this->kapaliMaddeler->count() }}</span>
            </button>
        </div>
        <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="topluPdfIndir">
            Toplu Tespit &amp; DÖF PDF İndir
        </x-filament::button>
    </div>

    @php $liste = $sekme === 'acik' ? $this->acikMaddeler : $this->kapaliMaddeler; @endphp

    <x-filament::section>
        <x-slot name="heading">{{ $sekme === 'acik' ? "Açık DÖF Maddeleri ({$liste->count()})" : "Kapatılan DÖF Arşivi ({$liste->count()})" }}</x-slot>

        @if ($liste->isEmpty())
            <div style="font-size:.84rem;color:#64748B">{{ $sekme === 'acik' ? 'Açık DÖF maddesi bulunmamaktadır.' : 'Henüz kapatılmış DÖF arşivi bulunmamaktadır.' }}</div>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.83rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Belge No</th>
                            <th style="padding:.5rem">Tespit / Alan</th>
                            <th style="padding:.5rem">Öncelik</th>
                            <th style="padding:.5rem">Sorumlu</th>
                            <th style="padding:.5rem">Termin</th>
                            <th style="padding:.5rem;text-align:right">PDF</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($liste as $m)
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.55rem .5rem;font-weight:700;white-space:nowrap">{{ $m['belge_no'] }}</td>
                                <td style="padding:.55rem .5rem">
                                    <div style="font-weight:600;color:#0F172A">{{ $m['tespit'] }}</div>
                                    <div style="font-size:.74rem;color:#64748B">{{ $m['alan_bolge'] }} · {{ $m['rapor_tarihi'] }}</div>
                                </td>
                                <td style="padding:.55rem .5rem">
                                    <x-filament::badge :color="match ($m['oncelik']) { 'kritik' => 'danger', 'yuksek' => 'warning', 'dusuk' => 'success', default => 'gray' }">
                                        {{ $m['oncelik_etiketi'] }}
                                    </x-filament::badge>
                                </td>
                                <td style="padding:.55rem .5rem">{{ $m['sorumlu'] }}</td>
                                <td style="padding:.55rem .5rem;white-space:nowrap">
                                    <div>{{ $m['termin_tr'] }}</div>
                                    @if (! $m['kapali'] && $m['kalan_gun'] !== null)
                                        <span style="font-size:.72rem;font-weight:700;color:{{ $m['kalan_gun'] < 0 ? '#B91C1C' : ($m['kalan_gun'] <= 7 ? '#B45309' : '#15803D') }}">
                                            {{ $m['kalan_gun'] < 0 ? abs($m['kalan_gun']).' gün gecikti' : $m['kalan_gun'].' gün kaldı' }}
                                        </span>
                                    @elseif ($m['kapali'])
                                        <span style="font-size:.72rem;font-weight:700;color:#15803D">Kapatıldı (Arşiv)</span>
                                    @endif
                                </td>
                                <td style="padding:.55rem .5rem;text-align:right">
                                    <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="pdfIndir({{ $m['rapor_id'] }})">
                                        PDF İndir
                                    </x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
