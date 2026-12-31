@php
    $ozet = $this->ozet;
    $kalemler = $this->filtrelenmisKalemler;
    $kategoriler = $this->kategoriler;

    $oncelikSinif = fn (string $oncelik): string => match ($oncelik) {
        'gecikmis' => 'bg-rose-50 text-rose-800 ring-1 ring-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:ring-rose-800',
        'acil' => 'bg-amber-50 text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:ring-amber-800',
        default => 'bg-sky-50 text-sky-800 ring-1 ring-sky-200 dark:bg-sky-950/50 dark:text-sky-300 dark:ring-sky-800',
    };

    $kategoriSinif = fn (string $kat): string => match ($kat) {
        'egitim' => 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300',
        'yetkinlik' => 'bg-teal-50 text-teal-700 dark:bg-teal-950/50 dark:text-teal-300',
        'muayene' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
        'kkd' => 'bg-purple-50 text-purple-700 dark:bg-purple-950/50 dark:text-purple-300',
        'ekipman' => 'bg-cyan-50 text-cyan-700 dark:bg-cyan-950/50 dark:text-cyan-300',
        'dof' => 'bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300',
        'yasal_evrak' => 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300',
        default => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
    };
@endphp

<x-filament-panels::page>
    <div class="space-y-5">
        {{-- 4 KPI Kartı --}}
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="rounded-xl border border-rose-200 bg-rose-50/70 p-4 dark:border-rose-900 dark:bg-rose-950/30">
                <div class="text-xs font-semibold uppercase tracking-wide text-rose-700 dark:text-rose-300">Gecikmiş İşler</div>
                <div class="mt-1 text-3xl font-bold text-rose-800 dark:text-rose-200">{{ $ozet['gecikmis'] }}</div>
            </div>
            <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-900 dark:bg-amber-950/30">
                <div class="text-xs font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-300">30 Gün İçinde</div>
                <div class="mt-1 text-3xl font-bold text-amber-800 dark:text-amber-200">{{ $ozet['otuz_gun'] }}</div>
            </div>
            <div class="rounded-xl border border-sky-200 bg-sky-50/70 p-4 dark:border-sky-900 dark:bg-sky-950/30">
                <div class="text-xs font-semibold uppercase tracking-wide text-sky-700 dark:text-sky-300">Yasal Evrak / Sözleşme</div>
                <div class="mt-1 text-3xl font-bold text-sky-800 dark:text-sky-200">{{ $ozet['yasal_evrak'] }}</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Toplam Açık Aksiyon</div>
                <div class="mt-1 text-3xl font-bold text-gray-900 dark:text-white">{{ $ozet['toplam'] }}</div>
            </div>
        </div>

        {{-- Filtre Şeridi --}}
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">Firma</label>
                    <select wire:model.live="firmaId" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                        <option value="">Tüm Yetkili Firmalar</option>
                        @foreach ($this->firmalar as $f)
                            <option value="{{ $f->id }}">{{ $f->unvan }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">Kategori</label>
                    <select wire:model.live="kategori" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                        <option value="tumu">Tümü ({{ $ozet['toplam'] }})</option>
                        @foreach ($kategoriler as $kod => $etiket)
                            <option value="{{ $kod }}">{{ $etiket }} ({{ $ozet['kategori_sayilari'][$kod] ?? 0 }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">Öncelik</label>
                    <select wire:model.live="oncelik" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                        <option value="tumu">Tüm Öncelikler</option>
                        @foreach (\App\Support\YapilacakIslerServisi::ONCELIKLER as $kod => $etiket)
                            <option value="{{ $kod }}">{{ $etiket }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600 dark:text-gray-300">Ara</label>
                    <input
                        type="text"
                        wire:model.live.debounce.300ms="arama"
                        placeholder="Kişi, ekipman, belge veya firma..."
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-white"
                    />
                </div>
            </div>
        </div>

        {{-- Birleşik Kuyruk Tablosu --}}
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            @if ($kalemler->isEmpty())
                <div class="rounded-lg border border-emerald-200 bg-emerald-50/70 px-4 py-8 text-center text-sm font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300">
                    ✅ Seçili filtrelerde gecikmiş veya yaklaşan açık aksiyon bulunmuyor.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                        <thead class="bg-gray-50 text-left text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <tr>
                                <th class="px-3 py-2.5 font-semibold">Kategori</th>
                                <th class="px-3 py-2.5 font-semibold">Başlık / Kişi veya Ekipman</th>
                                <th class="px-3 py-2.5 font-semibold">Firma</th>
                                <th class="px-3 py-2.5 font-semibold">Son Tarih</th>
                                <th class="px-3 py-2.5 font-semibold">Kalan Gün</th>
                                <th class="px-3 py-2.5 font-semibold">Öncelik</th>
                                <th class="px-3 py-2.5 text-right font-semibold">Aksiyon</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($kalemler as $k)
                                <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-800/40">
                                    <td class="whitespace-nowrap px-3 py-2.5">
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $kategoriSinif($k['kategori']) }}">
                                            {{ $k['kategori_etiket'] }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <div class="font-semibold text-gray-900 dark:text-white">{{ $k['baslik'] }}</div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $k['alt_bilgi'] }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-gray-700 dark:text-gray-300">{{ $k['firma'] }}</td>
                                    <td class="whitespace-nowrap px-3 py-2.5 font-medium text-gray-700 dark:text-gray-300">{{ $k['son_tarih']->format('d.m.Y') }}</td>
                                    <td class="whitespace-nowrap px-3 py-2.5 font-semibold {{ $k['kalan_gun'] < 0 ? 'text-rose-600 dark:text-rose-400' : ($k['kalan_gun'] <= 7 ? 'text-amber-600 dark:text-amber-400' : 'text-gray-700 dark:text-gray-300') }}">
                                        @if ($k['kalan_gun'] < 0)
                                            {{ abs($k['kalan_gun']) }} gün geçti
                                        @elseif ($k['kalan_gun'] === 0)
                                            Bugün son gün
                                        @else
                                            {{ $k['kalan_gun'] }} gün kaldı
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2.5">
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $oncelikSinif($k['oncelik']) }}">
                                            {{ $k['oncelik_etiket'] }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2.5 text-right">
                                        @if ($k['url'])
                                            <a href="{{ $k['url'] }}" class="inline-flex items-center rounded-md bg-gray-100 px-2.5 py-1 text-[11px] font-semibold text-gray-800 hover:bg-primary-600 hover:text-white dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-primary-600">
                                                İncele / Git →
                                            </a>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
