{{-- Görüş / Hata bildir penceresi — üst çubuk düğmesi window olayı gönderir, adres o anki sayfadır. --}}
<div
    x-data
    x-on:mehse-geri-bildirim-ac.window="$wire.mountAction('bildir', { adres: window.location.href })"
    @if ($hemenAc) x-init="$nextTick(() => $wire.mountAction('bildir', { adres: window.location.href }))" @endif
>
    <x-filament-actions::modals />
</div>
