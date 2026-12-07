{{--
    Firma seçilmemiş sayfalarda boş ekran yerine tek dokunuşla firma seçimi (denetim 07.12.2026, UX1).
    Sayfa sınıfı KomutaFirmaSecimi kullanır: $this->firmalar (id => unvan) ve $firmaId özelliği.
    wire:click="$set('firmaId', …)" updatedFirmaId() kancasını da tetikler (firma oturuma yazılır).
--}}
@php
    $firmaListesi = $this->firmalar ?? [];
    $gosterilen = array_slice($firmaListesi, 0, 8, true);
    $kalan = count($firmaListesi) - count($gosterilen);
@endphp
<div class="mehse-firma-sec-bos" role="group" aria-label="Firma seçimi">
    <p class="mehse-firma-sec-baslik">Devam etmek için bir firma seçin.</p>
    @if (count($gosterilen) > 0)
        <div class="mehse-firma-sec-liste">
            @foreach ($gosterilen as $id => $ad)
                <button type="button" class="mehse-firma-sec-dugme" wire:click="$set('firmaId', {{ (int) $id }})">{{ $ad }}</button>
            @endforeach
        </div>
        @if ($kalan > 0)
            <p class="mehse-firma-sec-ipucu">+ {{ $kalan }} firma daha: yukarıdaki listeden seçin veya <kbd>Alt+F</kbd> ile arayın.</p>
        @endif
    @else
        <p class="mehse-firma-sec-ipucu">Henüz aktif firma yok. Önce <a href="{{ \App\Filament\Resources\Firmas\FirmaResource::getUrl('index') }}">Firmalar</a> sayfasından firma ekleyin.</p>
    @endif
</div>
