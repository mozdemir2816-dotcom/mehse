{{--
    "Eksik Olan Firmalar" hızlı erişim — bu belgeyi henüz tamamlamamış aktif
    firmaları listeler, tıklanınca sayfanın $firmaId'sini o firmaya ayarlar.
    Kullanım: @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'acil_durum_plani'])
--}}
@php
    $eksikFirmalar = \App\Support\PortfoyKarne::eksikFirmalar(\Filament\Facades\Filament::auth()->id(), $kriterAnahtari);
    $mevcutId = $this->firmaId ?? null;
    $siradaki = $eksikFirmalar->first(fn ($f) => $f->id !== $mevcutId) ?? $eksikFirmalar->first();
@endphp
@if ($eksikFirmalar->isNotEmpty())
    {{-- [H6] Varsayılan kapalı kompakt şerit: asıl form ekranın üstünde kalır, istenince 3 sütunlu ızgara açılır --}}
    <div style="border:1px solid rgb(217 119 6 / .32);background:rgb(217 119 6 / .06);border-radius:.7rem;padding:.55rem .85rem;margin-bottom:.75rem">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap">
            <span style="display:inline-flex;align-items:center;gap:.4rem;font-weight:600;font-size:.82rem;color:rgb(180 83 9)">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" style="width:1rem;height:1rem;flex-shrink:0" />
                <span>Eksik Olan Firmalar ({{ $eksikFirmalar->count() }})</span>
            </span>
            @if ($siradaki)
                <button type="button" wire:click="$set('firmaId', {{ $siradaki->id }})"
                    style="padding:.22rem .65rem;border-radius:9999px;border:1px solid rgb(180 83 9 / .6);background:rgb(217 119 6 / .12);color:rgb(180 83 9);cursor:pointer;font-size:.75rem;font-weight:700">
                    Sıradaki Eksik Firma: {{ \Illuminate\Support\Str::limit($siradaki->secimEtiketi(), 36) }} →
                </button>
            @endif
        </div>
        <details style="margin-top:.3rem">
            <summary style="cursor:pointer;font-size:.75rem;font-weight:600;color:rgb(146 64 14);user-select:none">Listeyi aç / gizle ({{ $eksikFirmalar->count() }} firma)</summary>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:.35rem;margin-top:.5rem">
                @foreach ($eksikFirmalar as $f)
                    @php $seciliMi = $mevcutId === $f->id; @endphp
                    <button type="button" wire:click="$set('firmaId', {{ $f->id }})" title="{{ $f->secimEtiketi() }}"
                        style="text-align:left;padding:.32rem .6rem;border-radius:.45rem;border:1px solid {{ $seciliMi ? 'rgb(180 83 9)' : 'rgb(107 114 128 / .28)' }};background:{{ $seciliMi ? 'rgb(217 119 6 / .16)' : 'transparent' }};font-weight:{{ $seciliMi ? '700' : '500' }};cursor:pointer;font-size:.76rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                        {{ $seciliMi ? '● ' : '' }}{{ $f->secimEtiketi() }}
                    </button>
                @endforeach
            </div>
        </details>
    </div>
@endif
