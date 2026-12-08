<x-filament-panels::page>
    <x-filament::section icon="heroicon-o-archive-box-arrow-down" icon-color="primary">
        <x-slot name="heading">{{ $this->firma->unvan }} — Denetim Klasörü ({{ count($this->evraklar) }} Belge)</x-slot>
        <x-slot name="afterHeader">
            @if ($this->evraklar !== [])
                <x-filament::button color="primary" size="sm" icon="heroicon-o-arrow-down-tray" wire:click="zipIndir">
                    Tüm Denetim Klasörünü İndir (ZIP)
                </x-filament::button>
            @endif
        </x-slot>

        <p style="font-size:.82rem;color:#475569;margin-bottom:.85rem">
            Çalışma Bakanlığı müfettiş denetimleri için firmanıza ait tüm güncel İSG belgelerini tek tek PDF olarak veya SHA-256 doğrulama listeli tek ZIP arşivi halinde indirebilirsiniz. KVKK m.6 gereği tıbbi muayene verileri denetim arşivinden otomatik hariç tutulur.
        </p>

        @if ($this->evraklar === [])
            <div style="font-size:.84rem;color:#64748B">Henüz oluşturulmuş belge bulunmamaktadır.</div>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.84rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Belge Türü</th>
                            <th style="padding:.5rem">Tarih</th>
                            <th style="padding:.5rem;text-align:right">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->evraklar as $evrak)
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.55rem .5rem;font-weight:600">{{ $evrak['tip'] }}</td>
                                <td style="padding:.55rem .5rem">{{ $evrak['tarih']->format('d.m.Y H:i') }}</td>
                                <td style="padding:.55rem .5rem;text-align:right">
                                    <x-filament::button size="xs" color="gray" icon="heroicon-o-document-arrow-down" wire:click="pdfIndir('{{ $evrak['anahtar'] }}')">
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
