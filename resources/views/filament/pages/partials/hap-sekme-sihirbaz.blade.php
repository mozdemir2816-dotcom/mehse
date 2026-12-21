@php
    $sz = $this->sihirbaz;
    $adimlar = \App\Support\HapYeniYilSihirbaziServisi::ADIMLAR;
    $sekmeler = \App\Filament\Pages\HapYonetimi::SEKMELER;
    $tamam = count($adimlar) - count($sz['eksik']);
    $gruplar = collect($sz['gostergeler'])->groupBy('grup');
@endphp

<style>
    .yy-sr { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
    .yy-ilerleme { display: flex; align-items: center; gap: .75rem; flex-wrap: wrap; margin-bottom: 1rem; }
    .yy-bar { flex: 1 1 240px; height: .6rem; border-radius: 999px; background: rgb(148 163 184 / .25); overflow: hidden; }
    .yy-bar > span { display: block; height: 100%; background: #16a34a; transition: width .3s ease-out; }
    .yy-adim { border: 1px solid rgb(148 163 184 / .3); border-left: 4px solid rgb(148 163 184 / .6); border-radius: .65rem; padding: .75rem .9rem; margin-bottom: .6rem; }
    .yy-adim.guncellendi { border-left-color: #16a34a; }
    .yy-adim.degismedi { border-left-color: #2563eb; }
    .yy-adim h4 { margin: 0; font-size: .92rem; font-weight: 700; }
    .yy-adim p { margin: .25rem 0 .55rem; font-size: .8rem; line-height: 1.45; color: rgb(100 116 139); }
    .yy-ust { display: flex; justify-content: space-between; align-items: center; gap: .5rem; flex-wrap: wrap; }
    .yy-eylem { display: flex; flex-wrap: wrap; gap: .45rem; align-items: center; }
    .yy-eylem .fi-btn, .yy-eylem input { min-height: 44px; }
    .yy-not { flex: 1 1 220px; min-width: 180px; }
    .yy-sayi { width: 7.5rem; text-align: right; font-variant-numeric: tabular-nums; }
    .yy-ornek { font-size: .74rem; color: rgb(100 116 139); line-height: 1.4; }
    .yy-paragraf { border: 1px solid rgb(148 163 184 / .3); border-radius: .65rem; padding: .7rem .85rem; margin-bottom: .6rem; }
    .yy-paragraf blockquote { margin: 0 0 .5rem; font-size: .8rem; line-height: 1.5; color: rgb(71 85 105); border-left: 3px solid rgb(148 163 184 / .5); padding-left: .6rem; }
    .dark .yy-paragraf blockquote { color: rgb(203 213 225); }
    .yy-paragraf textarea { width: 100%; min-height: 4.5rem; font-size: .82rem; line-height: 1.5; }
    .yy-kilit { font-size: .8rem; line-height: 1.5; border: 1px dashed rgb(148 163 184 / .6); border-radius: .65rem; padding: .7rem .9rem; }
    @media (prefers-reduced-motion: reduce) { .yy-bar > span { transition: none; } }
</style>

{{-- 1) KONTROL LİSTESİ --}}
<x-filament::section icon="heroicon-o-sparkles" icon-color="primary">
    <x-slot name="heading">Yeni Yıl Sihirbazı — HAP {{ $sz['plan_yili'] }}</x-slot>
    <x-slot name="description">Her Ocak'ta planın tamamı yerine yalnız yıldan yıla değişen yerler güncellenir. Prosedürler kilitli kalır, Word şablonu değişmez; tüm değişiklikler Word indirirken çıktıya yazılır. “Güncellendi” dediğiniz her adım Tablo 2'ye (Değişiklik ve Güncelleme Kayıt Çizelgesi, Yönetmelik Md. 15) otomatik satır ekler.</x-slot>

    <div class="yy-ilerleme">
        <strong style="font-size:.9rem">{{ $tamam }} / {{ count($adimlar) }} adım kontrol edildi</strong>
        <div class="yy-bar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ count($adimlar) }}" aria-valuenow="{{ $tamam }}" aria-label="Sihirbaz ilerlemesi">
            <span style="width:{{ count($adimlar) > 0 ? round($tamam * 100 / count($adimlar)) : 0 }}%"></span>
        </div>
        @if ($sz['eksik'] === [])
            <span class="acil-pill hap-pill-ok">✓ Hazır — Word'ü “14. Devir, Excel &amp; Word” sekmesinden indirin</span>
        @endif
    </div>

    <div class="hap-pill-bilgi" style="border-radius:.65rem;padding:.6rem .8rem;font-size:.8rem;line-height:1.5;margin-bottom:.9rem">
        <strong>Sıra:</strong> 1) “14. Devir” sekmesinden yeni plan yılına devredin (önceki yıl arşivlenir) → 2) aşağıdaki adımları tek tek kontrol edip işaretleyin → 3) önizlemeye bakın → 4) Word'ü indirin → 5) 15 Ocak'a kadar inceleme makamına gönderin.
    </div>

    @foreach ($adimlar as $kod => $adim)
        @php($d = $sz['durum'][$kod])
        <div class="yy-adim {{ $d['durum'] }}" wire:key="yy-{{ $kod }}">
            <div class="yy-ust">
                <h4>{{ $loop->iteration }}. {{ $adim['ad'] }}</h4>
                @if ($d['durum'] === 'guncellendi')
                    <span class="acil-pill hap-pill-ok">✓ Güncellendi · {{ $d['tarih'] }}</span>
                @elseif ($d['durum'] === 'degismedi')
                    <span class="acil-pill hap-pill-bilgi">= Değişmedi · {{ $d['tarih'] }}</span>
                @else
                    <span class="acil-pill hap-pill-warn">! Kontrol edilmedi</span>
                @endif
            </div>
            <p>{{ $adim['aciklama'] }}@if ($d['not'] !== '') <br><strong>Not:</strong> {{ $d['not'] }}@endif</p>
            <div class="yy-eylem">
                @if ($adim['sekme'] !== 'sihirbaz' && isset($sekmeler[$adim['sekme']]))
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-top-right-on-square" wire:click="sekmeSec('{{ $adim['sekme'] }}')">{{ $sekmeler[$adim['sekme']] }}</x-filament::button>
                @else
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-down" tag="a" href="#yy-{{ $kod }}-bolum">Aşağıda düzenle</x-filament::button>
                @endif
                <label class="yy-sr" for="yy-not-{{ $kod }}">{{ $adim['ad'] }} notu</label>
                <input id="yy-not-{{ $kod }}" type="text" class="yy-not" wire:model="sihirbazNotlar.{{ $kod }}" placeholder="Not (isteğe bağlı): ne değişti, EBYS sayısı…" style="{{ $alan }}">
                <x-filament::button size="sm" color="success" icon="heroicon-o-check" wire:click="sihirbazIsaretle('{{ $kod }}', 'guncellendi')">Güncellendi</x-filament::button>
                <x-filament::button size="sm" color="info" outlined wire:click="sihirbazIsaretle('{{ $kod }}', 'degismedi')">Değişmedi</x-filament::button>
                @if ($d['durum'] !== '')
                    <x-filament::button size="sm" color="gray" outlined wire:click="sihirbazIsaretle('{{ $kod }}', '')">İşareti kaldır</x-filament::button>
                @endif
            </div>
        </div>
    @endforeach

    <div class="yy-kilit">
        <strong>Kilitli (yıllık güncellemede dokunulmaz):</strong> EK 1-B SOP 1–46, EK 1-A İş Akış Talimatlarının gövdeleri, Olaya Özel Planlar, Bölüm 2–3 prosedür metinleri. Bunlar yalnız mevzuat değişince bilinçli olarak, “15. Word Tablo Takibi” sekmesindeki metin değişiklikleriyle düzenlenir.
    </div>
</x-filament::section>

{{-- 2) GÖSTERGE KARTI --}}
<div id="yy-gosterge-bolum"></div>
<x-filament::section icon="heroicon-o-calculator" icon-color="primary" style="margin-top:1rem">
    <x-slot name="heading">Gösterge Kartı — Sayısal Bilgiler</x-slot>
    <x-slot name="description">Her değeri bir kez girin; planda geçtiği yerlerin hepsine Word çıktısında yazılır. “Plandaki” sütunu şablondaki değerdir; aynı bırakırsanız metne dokunulmaz.</x-slot>

    @unless ($sz['sablon_var'])
        <p class="hap-pill-warn" style="border-radius:.5rem;padding:.5rem .7rem;font-size:.8rem">Word şablonu bulunamadı; geçiş sayıları gösterilemiyor.</p>
    @endunless

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr><th scope="col">Gösterge</th><th scope="col" style="text-align:right">Plandaki</th><th scope="col" style="text-align:right">{{ $sz['plan_yili'] }} değeri</th><th scope="col" style="text-align:right">Planda geçtiği yer</th><th scope="col">Örnek</th></tr>
            </thead>
            <tbody>
                @foreach ($gruplar as $grup => $satirlar)
                    <tr><th colspan="5" scope="colgroup" style="text-align:left;background:rgb(148 163 184 / .12)">{{ $grup }}</th></tr>
                    @foreach ($satirlar as $g)
                        <tr wire:key="yy-g-{{ $g['kod'] }}">
                            <td>
                                <label for="yy-g-{{ $g['kod'] }}" style="font-weight:600">{{ $g['ad'] }}</label>
                                @if ($g['degisti'])
                                    <span class="acil-pill hap-pill-warn" style="margin-left:.3rem">değişecek</span>
                                @endif
                            </td>
                            <td style="text-align:right;font-variant-numeric:tabular-nums">{{ number_format($g['baz'], 0, ',', '.') }}</td>
                            <td style="text-align:right">
                                <input id="yy-g-{{ $g['kod'] }}" type="number" min="1" inputmode="numeric" class="yy-sayi" wire:model="veri.{{ $g['yol'] }}" placeholder="{{ $g['baz'] }}" style="{{ $alan }}">
                            </td>
                            <td style="text-align:right;font-variant-numeric:tabular-nums">{{ $g['adet'] }}</td>
                            <td class="yy-ornek">{{ $g['ornek'] !== '' ? $g['ornek'] : 'Planda bu ifadeyle geçmiyor; değiştirmek Word’ü etkilemez.' }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="margin-top:.75rem;display:flex;gap:.5rem;flex-wrap:wrap">
        <x-filament::button icon="heroicon-o-check" wire:click="sihirbazGostergeKaydet" wire:loading.attr="disabled" wire:target="sihirbazGostergeKaydet">Göstergeleri kaydet</x-filament::button>
        <span class="yy-ornek" style="align-self:center">Plan içinde aynı bilgi farklı yazılmışsa (ör. jeneratör 5 / 13), yalnız buradaki ifade değişir; diğerini “15. Word Tablo Takibi → Metin değişiklikleri” ile düzeltin.</span>
    </div>
</x-filament::section>

{{-- 3) İSTATİSTİK PARAGRAFLARI --}}
<div id="yy-istatistik-bolum"></div>
<x-filament::section icon="heroicon-o-chart-bar" icon-color="primary" style="margin-top:1rem" collapsible>
    <x-slot name="heading">Yıllık İstatistik Paragrafları ({{ count($sz['istatistik']) }})</x-slot>
    <x-slot name="description">Şablonda {{ (int) $sz['plan_yili'] - 1 }} ve {{ (int) $sz['plan_yili'] - 2 }} yılına ait sayılar içeren paragraflar. Yeni yıl metnini yazıp kaydedin; Word'de bu paragrafın yerine geçer. Boş bırakıp kaydederseniz şablondaki hâline döner.</x-slot>

    @forelse ($sz['istatistik'] as $p)
        <div class="yy-paragraf" wire:key="yy-p-{{ $p['anahtar'] }}">
            <div class="yy-ust" style="margin-bottom:.35rem">
                <span class="acil-pill hap-pill-bilgi">{{ $p['yil'] }} verisi</span>
                @if ($p['yeni'] !== '')
                    <span class="acil-pill hap-pill-ok">✓ Yeni metin kayıtlı</span>
                @endif
            </div>
            <blockquote>{{ $p['metin'] }}</blockquote>
            <label class="yy-sr" for="yy-p-{{ $p['anahtar'] }}">Yeni yıl metni</label>
            <textarea id="yy-p-{{ $p['anahtar'] }}" wire:model="sihirbazIstatistik.{{ $p['anahtar'] }}" placeholder="{{ $p['yeni'] !== '' ? $p['yeni'] : 'Yeni yıl metnini yazın (eski metni kopyalayıp sayıları değiştirebilirsiniz)…' }}" style="{{ $alan }}"></textarea>
            <div style="margin-top:.4rem">
                <x-filament::button size="sm" icon="heroicon-o-check" wire:click="sihirbazIstatistikKaydet('{{ $p['anahtar'] }}')">Kaydet</x-filament::button>
            </div>
        </div>
    @empty
        <p class="yy-ornek">Geçen yıla ait istatistik paragrafı bulunamadı.</p>
    @endforelse
</x-filament::section>

{{-- 4) ÖNİZLEME --}}
<x-filament::section icon="heroicon-o-eye" icon-color="primary" style="margin-top:1rem">
    <x-slot name="heading">Önizleme — Word'e Uygulanacak Değişiklikler</x-slot>
    <x-slot name="description">Word indirilmeden önce hangi ifadenin neyle değişeceğini ve şablonda kaç yerde geçtiğini gösterir (yıllık güncellemeler + yazım düzeltme paketi). Tablo ve OYE değişiklikleri ayrıca uygulanır.</x-slot>

    <x-filament::button color="gray" icon="{{ $sihirbazOnizlemeAcik ? 'heroicon-o-eye-slash' : 'heroicon-o-eye' }}" wire:click="sihirbazOnizlemeDegistir" wire:loading.attr="disabled" wire:target="sihirbazOnizlemeDegistir">
        {{ $sihirbazOnizlemeAcik ? 'Önizlemeyi kapat' : 'Önizlemeyi göster' }}
    </x-filament::button>

    @if ($sihirbazOnizlemeAcik)
        @php($oz = collect($sz['onizleme']))
        <p style="font-size:.8rem;margin:.6rem 0">
            <strong>{{ $oz->where('tur', 'Yıllık güncelleme')->count() }}</strong> yıllık güncelleme ({{ $oz->where('tur', 'Yıllık güncelleme')->sum('adet') }} yer) ·
            <strong>{{ $oz->where('tur', 'Yazım düzeltmesi')->count() }}</strong> yazım düzeltmesi ({{ $oz->where('tur', 'Yazım düzeltmesi')->sum('adet') }} yer)
        </p>
        <div style="overflow-x:auto;max-height:28rem">
            <table class="hap-table">
                <thead><tr><th scope="col">Tür</th><th scope="col">Şablondaki</th><th scope="col">Word çıktısında</th><th scope="col" style="text-align:right">Yer</th></tr></thead>
                <tbody>
                    @forelse ($sz['onizleme'] as $o)
                        <tr>
                            <td><span class="acil-pill {{ $o['tur'] === 'Yazım düzeltmesi' ? 'hap-pill-bilgi' : 'hap-pill-warn' }}">{{ $o['tur'] }}</span></td>
                            <td style="max-width:28rem"><del>{{ \Illuminate\Support\Str::limit($o['eski'], 160) }}</del></td>
                            <td style="max-width:28rem"><strong>{{ \Illuminate\Support\Str::limit($o['yeni'], 160) }}</strong></td>
                            <td style="text-align:right;font-variant-numeric:tabular-nums">{{ $o['adet'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4">Uygulanacak metin değişikliği yok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</x-filament::section>
