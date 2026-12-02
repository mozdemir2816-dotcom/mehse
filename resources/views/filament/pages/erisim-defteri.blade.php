<x-filament-panels::page>
    <p style="font-size:.84rem;color:rgb(107 114 128);margin-top:-.5rem">
        KVKK hesap verebilirlik ilkesi gereği Firma Anasayfası erişimleri, Denetim Dosyası (ZIP) indirmeleri ve
        kritik belge aktarımları değiştirilemez olarak kayıt altına alınır.
    </p>

    <x-filament::section>
        <div style="display:flex;gap:.65rem;flex-wrap:wrap;margin-bottom:.85rem">
            <select wire:model.live="firmaId"
                style="padding:.45rem .65rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem;min-width:220px">
                <option value="">Tüm firmalar</option>
                @foreach ($this->firmalar as $id => $ad)
                    <option value="{{ $id }}">{{ $ad }}</option>
                @endforeach
            </select>
            <input type="search" wire:model.live.debounce.300ms="arama" placeholder="Kullanıcı, işlem veya detay ara..."
                style="flex:1;min-width:220px;padding:.45rem .65rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem">
        </div>

        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse;font-size:.8rem">
                <thead>
                    <tr style="text-align:left;border-bottom:1px solid rgb(107 114 128 / .25);color:rgb(107 114 128);font-size:.72rem;text-transform:uppercase">
                        <th style="padding:.45rem .5rem">Tarih / Saat</th>
                        <th style="padding:.45rem .5rem">Kullanıcı</th>
                        <th style="padding:.45rem .5rem">İşlem</th>
                        <th style="padding:.45rem .5rem">Hedef / Firma</th>
                        <th style="padding:.45rem .5rem">Detay</th>
                        <th style="padding:.45rem .5rem">IP</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->kayitlar as $k)
                        <tr style="border-bottom:1px solid rgb(107 114 128 / .12)">
                            <td style="padding:.45rem .5rem;white-space:nowrap">{{ $k->created_at?->format('d.m.Y H:i:s') }}</td>
                            <td style="padding:.45rem .5rem;font-weight:600">{{ $k->kullanici_adi ?: '—' }}</td>
                            <td style="padding:.45rem .5rem">{{ $k->islemEtiketi() }}</td>
                            <td style="padding:.45rem .5rem">{{ $k->hedef ?: '—' }}</td>
                            <td style="padding:.45rem .5rem;color:rgb(107 114 128)">{{ $k->detay ?: '—' }}</td>
                            <td style="padding:.45rem .5rem;font-family:monospace;font-size:.74rem">{{ $k->ip_adresi ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="padding:1.25rem;text-align:center;color:rgb(107 114 128)">Henüz erişim kaydı yok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
