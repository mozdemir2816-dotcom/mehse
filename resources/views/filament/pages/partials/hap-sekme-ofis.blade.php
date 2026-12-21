@php
    $og = $this->ofisGorevleri;
    $grupStil = [
        'gecikmis' => ['renk' => '#dc2626', 'ikon' => '✕', 'pill' => 'hap-pill-err'],
        'bu_ay' => ['renk' => '#d97706', 'ikon' => '!', 'pill' => 'hap-pill-warn'],
        'yaklasan' => ['renk' => '#2563eb', 'ikon' => '◷', 'pill' => 'hap-pill-bilgi'],
        'surekli' => ['renk' => '#64748b', 'ikon' => '↻', 'pill' => 'hap-pill-bilgi'],
        'tamamlanan' => ['renk' => '#16a34a', 'ikon' => '✓', 'pill' => 'hap-pill-ok'],
    ];
    $bekleyenEkip = (array) ($this->veri['bekleyen_ekip_degisiklikleri'] ?? []);
    $cizelge = (array) ($this->veri['degisiklik_kayitlari'] ?? []);
@endphp

<style>
    .ofis-sr { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
    .ofis-ozet { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .6rem; margin-bottom: 1rem; }
    .ofis-ozet a { display: block; text-decoration: none; color: inherit; border: 1px solid rgb(148 163 184 / .3); border-top: 4px solid; border-radius: .65rem; padding: .6rem .8rem; min-height: 44px; }
    .ofis-ozet a:focus-visible { outline: 2px solid #2563eb; outline-offset: 2px; }
    .ofis-ozet .s { font-size: 1.5rem; font-weight: 800; line-height: 1.1; }
    .ofis-ozet .e { font-size: .78rem; font-weight: 600; color: rgb(100 116 139); }
    .ofis-gorev { border: 1px solid rgb(148 163 184 / .28); border-left: 4px solid; border-radius: .65rem; padding: .75rem .9rem; margin-bottom: .6rem; }
    .ofis-gorev-ust { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .4rem; }
    .ofis-gorev h4 { font-weight: 700; font-size: .9rem; margin: 0; }
    .ofis-gorev p { font-size: .8rem; color: rgb(100 116 139); margin: .25rem 0 .5rem; line-height: 1.45; }
    .ofis-meta { font-size: .75rem; font-weight: 600; color: rgb(100 116 139); }
    .ofis-eylem { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem; }
    .ofis-eylem .fi-btn { min-height: 44px; }
    .ofis-not { flex: 1 1 220px; min-width: 180px; min-height: 44px; }
</style>

{{-- ÖZET: grup sayaçları (tıklayınca ilgili gruba gider) --}}
<div class="ofis-ozet" role="navigation" aria-label="Görev grupları">
    @foreach (\App\Support\HapOfisGorevleriServisi::GRUPLAR as $grup => $etiket)
        <a href="#ofis-{{ $grup }}" style="border-top-color:{{ $grupStil[$grup]['renk'] }}">
            <div class="s" style="color:{{ $grupStil[$grup]['renk'] }}">{{ $og['sayac'][$grup] ?? 0 }}</div>
            <div class="e">{{ $grupStil[$grup]['ikon'] }} {{ $etiket }}</div>
        </a>
    @endforeach
</div>

<x-filament::section icon="heroicon-o-briefcase" icon-color="primary">
    <x-slot name="heading">HAP Ofisi Görevleri — Plan Yılı {{ $og['plan_yili'] }}</x-slot>
    <x-slot name="description">Yönetmelik (RG 31072) ve Kılavuz v2’den doğan işler son tarihe göre sıralanır. İşi yandaki butonla yapın, sonra “Yapıldı” ile işaretleyin; isterseniz not (EBYS sayısı vb.) yazın.</x-slot>

    @foreach (\App\Support\HapOfisGorevleriServisi::GRUPLAR as $grup => $etiket)
        @continue(($og['sayac'][$grup] ?? 0) === 0)
        <h3 id="ofis-{{ $grup }}" style="font-size:.85rem;font-weight:800;margin:1rem 0 .5rem;color:{{ $grupStil[$grup]['renk'] }}">
            {{ $grupStil[$grup]['ikon'] }} {{ $etiket }} ({{ $og['sayac'][$grup] }})
        </h3>

        @foreach ($og['gruplar'][$grup] as $g)
            <div class="ofis-gorev" style="border-left-color:{{ $grupStil[$grup]['renk'] }}" wire:key="ofis-{{ $g['kod'] }}">
                <div class="ofis-gorev-ust">
                    <h4>{{ $g['baslik'] }}</h4>
                    <span class="acil-pill {{ $grupStil[$grup]['pill'] }}">
                        @if ($g['yapildi'])
                            ✓ {{ $g['hesaplanan'] ? 'Bekleyen yok' : 'Yapıldı'.($g['yapildi_tarih'] !== '' ? ' · '.$g['yapildi_tarih'] : '') }}
                        @elseif ($g['kalan_gun'] === null)
                            ↻ {{ $g['hesaplanan'] ? $g['not'] : 'Tarihsiz / olaya bağlı' }}
                        @elseif ($g['kalan_gun'] < 0)
                            ✕ {{ abs($g['kalan_gun']) }} gün gecikti · {{ $g['son_tarih'] }}
                        @else
                            ◷ {{ $g['kalan_gun'] }} gün kaldı · {{ $g['son_tarih'] }}
                        @endif
                    </span>
                </div>
                <p>{{ $g['aciklama'] }}</p>
                <div class="ofis-meta" style="margin-bottom:.45rem">
                    Dayanak: {{ $g['madde'] }}
                    @if (! $g['hesaplanan'] && $g['not'] !== '')
                        · Not: {{ $g['not'] }}
                    @endif
                </div>
                <div class="ofis-eylem">
                    @foreach ($g['eylemler'] as $e)
                        @if ($e['tip'] === 'sekme')
                            <x-filament::button size="sm" color="gray" outlined :icon="$e['ikon']" wire:click="sekmeSec('{{ $e['hedef'] }}')">{{ $e['etiket'] }}</x-filament::button>
                        @elseif ($e['arg'] !== null)
                            <x-filament::button size="sm" color="primary" outlined :icon="$e['ikon']" wire:click="{{ $e['hedef'] }}('{{ $e['arg'] }}')">{{ $e['etiket'] }}</x-filament::button>
                        @else
                            <x-filament::button size="sm" color="primary" outlined :icon="$e['ikon']" wire:click="{{ $e['hedef'] }}">{{ $e['etiket'] }}</x-filament::button>
                        @endif
                    @endforeach

                    @unless ($g['hesaplanan'])
                        @unless ($g['yapildi'])
                            <label class="ofis-sr" for="ofis-not-{{ $g['kod'] }}">Not: {{ $g['baslik'] }}</label>
                            <input id="ofis-not-{{ $g['kod'] }}" type="text" class="ofis-not" wire:model="ofisNotlar.{{ $g['kod'] }}" style="{{ $kucukAlan }}" placeholder="Not (isteğe bağlı): EBYS sayısı, tarih…">
                        @endunless
                        <x-filament::button size="sm" :color="$g['yapildi'] ? 'gray' : 'success'" :icon="$g['yapildi'] ? 'heroicon-o-arrow-uturn-left' : 'heroicon-o-check'" wire:click="ofisGorevIsaretle('{{ $g['kod'] }}')">
                            {{ $g['yapildi'] ? 'Geri al' : 'Yapıldı' }}
                        </x-filament::button>
                    @endunless
                </div>
            </div>
        @endforeach
    @endforeach
</x-filament::section>

{{-- PERSONEL DEĞİŞİKLİĞİ BİLDİR (Md. 15/1) --}}
<x-filament::section icon="heroicon-o-user-group" icon-color="warning">
    <x-slot name="heading">Personel Değişikliği Bildir (Yönetmelik Md. 15/1)</x-slot>
    <x-slot name="description">Personel birimi her değişikliği HAP Ofisine bildirir. HAP şemasındaki idari görev ise ANINDA işlenir; ekip içi (stratejik olmayan) değişiklik Temmuz / Ocak’ta topluca plana yansıtılır.</x-slot>

    <div class="hap-grid-2" style="margin-bottom:.75rem">
        <div>
            <label style="{{ $lb }}" for="ofis-kisi">Personel adı soyadı</label>
            <input id="ofis-kisi" type="text" wire:model="ofisDegisimKisi" style="{{ $alan }}" placeholder="Örn: Ayşe YILMAZ">
        </div>
        <div>
            <label style="{{ $lb }}" for="ofis-neden">Neden</label>
            <input id="ofis-neden" type="text" wire:model="ofisDegisimNeden" style="{{ $alan }}" placeholder="Örn: Tayin, emeklilik, birim değişikliği">
        </div>
        <div>
            <label style="{{ $lb }}" for="ofis-eski">Önceki görevi / ekibi</label>
            <input id="ofis-eski" type="text" wire:model="ofisDegisimEski" style="{{ $alan }}" placeholder="Örn: 3. Afet Timi">
        </div>
        <div>
            <label style="{{ $lb }}" for="ofis-yeni">Yeni görevi / ekibi</label>
            <input id="ofis-yeni" type="text" wire:model="ofisDegisimYeni" style="{{ $alan }}" placeholder="Örn: Ayrıldı / 5. Afet Timi">
        </div>
    </div>
    <label style="display:flex;align-items:center;gap:.5rem;font-size:.82rem;font-weight:600;min-height:44px;cursor:pointer">
        <input type="checkbox" wire:model="ofisDegisimIdari" style="width:20px;height:20px">
        Bu bir idari görev (OYE / HAP şemasındaki pozisyon) değişikliği
    </label>
    <div class="ofis-eylem" style="margin-top:.5rem">
        <x-filament::button color="primary" icon="heroicon-o-paper-airplane" wire:click="ofisEkipDegisikligiBildir">Bildir</x-filament::button>
        @if ($bekleyenEkip !== [])
            <x-filament::button color="success" icon="heroicon-o-check" wire:click="ofisEkipDegisiklikleriniIsle"
                wire:confirm="{{ count($bekleyenEkip) }} bekleyen ekip değişikliği Tablo 2 değişiklik çizelgesine işlenecek. Onaylıyor musunuz?">
                Bekleyenleri Tablo 2’ye işle ({{ count($bekleyenEkip) }})
            </x-filament::button>
        @endif
    </div>

    @if ($bekleyenEkip !== [])
        <div style="overflow-x:auto;margin-top:.75rem">
            <table class="hap-table">
                <thead>
                    <tr><th>Personel</th><th>Önceki → Yeni</th><th>Neden</th><th style="width:110px">Bildirim</th><th style="width:70px"><span class="ofis-sr">Sil</span></th></tr>
                </thead>
                <tbody>
                    @foreach ($bekleyenEkip as $i => $b)
                        <tr wire:key="ofis-bekleyen-{{ $i }}">
                            <td style="font-weight:600">{{ $b['kisi'] ?? '' }}</td>
                            <td>{{ $b['eski_gorev'] ?? '' }} → {{ $b['yeni_gorev'] ?? '' }}</td>
                            <td>{{ $b['neden'] ?? '' }}</td>
                            <td>{{ $b['bildirim_tarihi'] ?? '' }}</td>
                            <td><x-filament::icon-button icon="heroicon-o-trash" color="danger" label="Bekleyen değişikliği sil" wire:click="ofisEkipDegisikligiSil({{ $i }})" wire:confirm="Bu bekleyen değişiklik silinsin mi?" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament::section>

{{-- KILAVUZ TABLO 2: DEĞİŞİKLİK VE GÜNCELLEME KAYIT ÇİZELGESİ --}}
<x-filament::section icon="heroicon-o-queue-list" icon-color="primary">
    <x-slot name="heading">Değişiklik ve Güncelleme Kayıt Çizelgesi — Kılavuz Tablo 2 ({{ count($cizelge) }} kayıt)</x-slot>
    <x-slot name="description">Plana işlenen her değişiklik buraya yazılır (Md. 15). OYE sihirbazı ve toplu ekip güncellemesi kendiliğinden satır ekler. Eylem Planı PDF’inde Tablo 2 olarak basılır.</x-slot>
    <x-slot name="afterHeader">
        <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="eylemPlaniPdfIndir">Tablo 1–2 PDF</x-filament::button>
    </x-slot>

    <div class="ofis-eylem" style="margin-bottom:.6rem">
        <label class="ofis-sr" for="ofis-yeni-konu">Yeni değişikliğin konusu</label>
        <input id="ofis-yeni-konu" type="text" class="ofis-not" wire:model="ofisYeniDegisiklikKonu" wire:keydown.enter="ofisDegisiklikEkle" style="{{ $alan }}" placeholder="Değişikliğin konusu — örn: Acil Servis telefon rehberi güncellendi">
        <x-filament::button color="info" icon="heroicon-o-plus" wire:click="ofisDegisiklikEkle">Satır ekle</x-filament::button>
    </div>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr><th style="width:50px">No</th><th>Konusu</th><th style="width:120px">İşlendiği tarih</th><th style="width:220px">İşleyen</th><th style="width:70px"><span class="ofis-sr">Sil</span></th></tr>
            </thead>
            <tbody>
                @forelse ($cizelge as $i => $dk)
                    <tr wire:key="ofis-cizelge-{{ $i }}">
                        <td>{{ $dk['no'] ?? $i + 1 }}</td>
                        <td style="font-weight:600">{{ $dk['konu'] ?? '' }}</td>
                        <td>{{ $dk['tarih'] ?? '' }}</td>
                        <td>{{ $dk['isleyen'] ?? '' }}</td>
                        <td><x-filament::icon-button icon="heroicon-o-trash" color="danger" label="Kaydı sil" wire:click="ofisDegisiklikSil({{ $i }})" wire:confirm="Bu değişiklik kaydı silinsin mi?" /></td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="color:rgb(100 116 139)">Bu plan yılında işlenmiş değişiklik yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament::section>
