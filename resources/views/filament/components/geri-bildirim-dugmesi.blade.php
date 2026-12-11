{{-- Üst çubuk "Görüş / Hata bildir" düğmesi (bildirim zilinin solunda). --}}
<button type="button" class="mehse-geri-bildirim-dugme"
        onclick="window.dispatchEvent(new CustomEvent('mehse-geri-bildirim-ac'))"
        title="Görüş / Hata bildir" aria-label="Görüş veya hata bildir">
    <x-filament::icon icon="heroicon-o-chat-bubble-left-ellipsis" class="mehse-geri-bildirim-ikon" aria-hidden="true" />
    <span class="mehse-geri-bildirim-yazi">Görüş bildir</span>
</button>
<style>
    .mehse-geri-bildirim-dugme { display: inline-flex; align-items: center; gap: .35rem; min-height: 2.25rem; min-width: 2.25rem;
        padding: 0 .6rem; border-radius: 9999px; border: 1px solid var(--gray-200); background: transparent; color: inherit;
        font-size: .8rem; font-weight: 600; cursor: pointer; transition: background-color .15s ease; }
    .mehse-geri-bildirim-dugme:hover { background: var(--gray-50); }
    .mehse-geri-bildirim-dugme:focus-visible { outline: 2px solid var(--primary-500); outline-offset: 2px; }
    .mehse-geri-bildirim-ikon { width: 1.2rem; height: 1.2rem; }
    .dark .mehse-geri-bildirim-dugme { border-color: rgb(255 255 255 / .15); }
    .dark .mehse-geri-bildirim-dugme:hover { background: rgb(255 255 255 / .06); }
    @media (max-width: 1279px) {
        .mehse-geri-bildirim-dugme { padding: 0; justify-content: center; border-color: transparent; }
        .mehse-geri-bildirim-yazi { display: none; }
    }
</style>
