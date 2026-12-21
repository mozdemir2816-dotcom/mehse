@php
    $wt = $this->wordTakip;
    $wd = $this->wordDizin;
    $takipListesi = array_values(array_filter($wt['tablolar'], fn ($t) => ($t['sablon'] ?? '') === $this->wordSablon || $this->wordSablon === ''));
    $duz = $this->wordDuzenlenenId !== null ? ($wt['tablolar'][$this->wordDuzenlenenId] ?? null) : null;
    $sablonAdlari = array_column($this->sablonlar, 'ad');
    $periyotlar = [1 => 'Aylık', 3 => '3 ayda bir', 6 => '6 ayda bir', 12 => 'Yılda bir'];
@endphp

<style>
    .wt-sr { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
    .wt-arac { display: flex; flex-wrap: wrap; align-items: flex-end; gap: .6rem; margin-bottom: .8rem; }
    .wt-arac label { display: flex; flex-direction: column; gap: .2rem; font-size: .75rem; font-weight: 700; color: rgb(100 116 139); }
    .wt-arac input[type=text], .wt-arac input[type=search], .wt-arac select { min-height: 44px; }
    .wt-btn .fi-btn, .wt-arac .fi-btn { min-height: 44px; }
    .wt-izgara-kap { overflow: auto; max-height: 70vh; border: 1px solid rgb(148 163 184 / .35); border-radius: .5rem; }
    .wt-izgara { border-collapse: collapse; width: 100%; font-size: .8rem; }
    .wt-izgara th { position: sticky; top: 0; background: rgb(241 245 249); z-index: 1; font-size: .7rem; padding: .35rem; text-align: left; }
    .dark .wt-izgara th { background: rgb(30 41 59); }
    .wt-izgara td { border-top: 1px solid rgb(148 163 184 / .25); padding: .2rem; vertical-align: top; }
    .wt-izgara textarea { width: 100%; min-width: 120px; min-height: 44px; font-size: .8rem; line-height: 1.35; padding: .3rem .4rem; border-radius: .35rem; border: 1px solid rgb(148 163 184 / .45); background: transparent; resize: vertical; }
    .wt-izgara textarea:focus-visible { outline: 2px solid #2563eb; outline-offset: 1px; }
    .wt-degisti textarea { background: rgb(254 243 199); border-color: #d97706; }
    .dark .wt-degisti textarea { background: rgb(120 53 15 / .45); }
    .wt-silindi td { opacity: .55; }
    .wt-silindi textarea { text-decoration: line-through; }
    .wt-yeni td:first-child { box-shadow: inset 4px 0 0 #16a34a; }
    .wt-kilit { display: block; font-size: .72rem; color: rgb(100 116 139); padding: .4rem; font-style: italic; white-space: pre-wrap; }
    .wt-no { font-size: .7rem; font-weight: 700; color: rgb(100 116 139); white-space: nowrap; padding: .4rem !important; }
    .wt-ozet { font-size: .78rem; color: rgb(100 116 139); line-height: 1.4; }
    .wt-lejant { display: flex; flex-wrap: wrap; gap: .8rem; font-size: .75rem; color: rgb(100 116 139); margin: .4rem 0 .6rem; }
    .wt-lejant span::before { content: ''; display: inline-block; width: .8rem; height: .8rem; border-radius: .2rem; margin-right: .3rem; vertical-align: -2px; border: 1px solid; }
    .wt-l-degisti::before { background: rgb(254 243 199); border-color: #d97706 !important; }
    .wt-l-yeni::before { background: #16a34a; border-color: #16a34a !important; }
    .wt-l-sil::before { background: transparent; border-color: rgb(148 163 184) !important; }
</style>

{{-- 1. TAKİPTEKİ TABLOLAR --}}
<x-filament::section icon="heroicon-o-table-cells" icon-color="primary">
    <x-slot name="heading">Takipteki Word Tabloları ({{ count($takipListesi) }})</x-slot>
    <x-slot name="description">Burada düzenlediğiniz hücreler “İç Nüsha / KVKK Word İndir” ile üretilen belgede yalnız o hücrelere yazılır; şablonun biçimi, sayfa düzeni ve diğer 1.443 sayfa olduğu gibi kalır.</x-slot>

    @if ($takipListesi === [])
        <p class="wt-ozet">Henüz takipte tablo yok. Aşağıdaki “Şablondaki Tablolar” bölümünden 72 saat, ekipman, biyomedikal gibi tabloları takibe alın.</p>
    @else
        <div style="overflow-x:auto">
            <table class="hap-table">
                <thead>
                    <tr>
                        <th scope="col">Tablo</th>
                        <th scope="col">Periyot / Sorumlu</th>
                        <th scope="col">Son gözden geçirme</th>
                        <th scope="col">Bekleyen değişiklik</th>
                        <th scope="col"><span class="wt-sr">İşlemler</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($takipListesi as $t)
                        @php
                            $say = \App\Support\HapWordTabloServisi::degisiklikSayisi($t);
                            $doldu = \App\Support\HapWordTabloServisi::suresiDoldu($t);
                        @endphp
                        <tr wire:key="wt-{{ $t['id'] }}" @if ($this->wordDuzenlenenId === $t['id']) style="background:rgb(219 234 254 / .5)" @endif>
                            <td>
                                <strong>{{ $t['ad'] }}</strong>
                                <div class="wt-ozet">Tablo no {{ $t['sira'] }} · {{ count($t['orijinal'] ?? []) }} satır @if (($t['baslik'] ?? '') !== '' && $t['baslik'] !== $t['ad']) · {{ \Illuminate\Support\Str::limit($t['baslik'], 70) }} @endif</div>
                            </td>
                            <td class="wt-ozet">{{ $periyotlar[$t['periyot_ay'] ?? 6] ?? (($t['periyot_ay'] ?? 6).' ay') }}@if (($t['sorumlu'] ?? '') !== '')<br>{{ $t['sorumlu'] }}@endif</td>
                            <td>
                                @if ($doldu)
                                    <span class="acil-pill hap-pill-warn">! {{ ($t['son_guncelleme'] ?? '') === '' ? 'Hiç gözden geçirilmedi' : 'Süresi doldu · '.$t['son_guncelleme'] }}</span>
                                @else
                                    <span class="acil-pill hap-pill-ok">✓ {{ $t['son_guncelleme'] }}</span>
                                @endif
                            </td>
                            <td class="wt-ozet">
                                @if ($say['hucre'] + $say['eklenen'] + $say['silinen'] === 0)
                                    Şablonla aynı
                                @else
                                    {{ $say['hucre'] }} hücre · {{ $say['eklenen'] }} yeni · {{ $say['silinen'] }} silinen satır
                                @endif
                            </td>
                            <td>
                                <div class="wt-btn" style="display:flex;gap:.4rem;flex-wrap:wrap">
                                    <x-filament::button size="sm" icon="heroicon-o-pencil-square" wire:click="wordTabloDuzenle('{{ $t['id'] }}')">Düzenle</x-filament::button>
                                    <x-filament::button size="sm" color="gray" icon="heroicon-o-x-mark"
                                        wire:click="wordTabloTakiptenCikar('{{ $t['id'] }}')"
                                        wire:confirm="“{{ $t['ad'] }}” takipten çıkarılsın mı? Yaptığınız değişiklikler silinir, Word’de şablondaki hâli kalır.">Takipten çıkar</x-filament::button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament::section>

{{-- 2. DÜZENLEYİCİ --}}
@if ($duz !== null)
    @php $sutun = $this->wordSutunSayisi(); @endphp
    <x-filament::section icon="heroicon-o-pencil-square" icon-color="warning" id="wt-duzenleyici">
        <x-slot name="heading">Düzenleniyor: {{ $duz['ad'] }}</x-slot>
        <x-slot name="description">Hücreye tıklayıp yazın. Değişen hücre sarı görünür. Kilitli hücrelerde resim, alan kodu veya iç tablo vardır; bozulmaması için Word’e dokunulmaz. Yeni satır, tablonun son satırının biçimiyle sona eklenir.</x-slot>

        <div class="wt-arac">
            <label>Tablo adı
                <input type="text" class="fi-input" value="{{ $duz['ad'] }}" id="wt-ad-{{ $duz['id'] }}">
            </label>
            <label>Gözden geçirme sıklığı
                <select class="fi-select-input" id="wt-per-{{ $duz['id'] }}">
                    @foreach ($periyotlar as $ay => $et)
                        <option value="{{ $ay }}" @selected(($duz['periyot_ay'] ?? 6) == $ay)>{{ $et }}</option>
                    @endforeach
                </select>
            </label>
            <label>Sorumlu birim / kişi
                <input type="text" class="fi-input" value="{{ $duz['sorumlu'] ?? '' }}" id="wt-sor-{{ $duz['id'] }}">
            </label>
            <x-filament::button color="gray" icon="heroicon-o-check"
                x-on:click="$wire.wordTabloAyarKaydet('{{ $duz['id'] }}', document.getElementById('wt-ad-{{ $duz['id'] }}').value, parseInt(document.getElementById('wt-per-{{ $duz['id'] }}').value), document.getElementById('wt-sor-{{ $duz['id'] }}').value)">Bilgileri kaydet</x-filament::button>
        </div>

        <div class="wt-lejant" aria-hidden="true">
            <span class="wt-l-degisti">Değişen hücre</span>
            <span class="wt-l-yeni">Yeni satır</span>
            <span class="wt-l-sil">Silinecek satır (üstü çizili)</span>
        </div>

        <div class="wt-izgara-kap">
            <table class="wt-izgara">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        @for ($j = 0; $j < $sutun; $j++)
                            <th scope="col">Sütun {{ $j + 1 }}</th>
                        @endfor
                        <th scope="col"><span class="wt-sr">Satır işlemi</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->wordSatirlar as $r => $s)
                        @php
                            $k = $s['kaynak'] ?? null;
                            $durum = $s['durum'] ?? 'orijinal';
                        @endphp
                        <tr wire:key="wts-{{ $duz['id'] }}-{{ $r }}-{{ $durum }}" class="{{ $durum === 'silindi' ? 'wt-silindi' : '' }} {{ $durum === 'yeni' ? 'wt-yeni' : '' }}">
                            <td class="wt-no">{{ $durum === 'yeni' ? 'Yeni' : ((int) $k + 1) }}</td>
                            @for ($j = 0; $j < $sutun; $j++)
                                @php
                                    $var = array_key_exists($j, (array) $s['hucreler']);
                                    $kilitli = $durum !== 'yeni' && $k !== null && ! empty($duz['kilitli'][$k][$j]);
                                    $degisti = $durum === 'orijinal' && $var && $k !== null && (string) $s['hucreler'][$j] !== (string) ($duz['orijinal'][$k][$j] ?? '');
                                @endphp
                                <td class="{{ $degisti ? 'wt-degisti' : '' }}">
                                    @if (! $var)
                                        <span class="wt-kilit">— (birleşik hücre)</span>
                                    @elseif ($kilitli)
                                        <span class="wt-kilit">🔒 {{ \Illuminate\Support\Str::limit((string) $s['hucreler'][$j], 80) ?: 'Resim / alan' }}</span>
                                    @else
                                        <label class="wt-sr" for="wtc-{{ $r }}-{{ $j }}">Satır {{ $r + 1 }} sütun {{ $j + 1 }}</label>
                                        <textarea id="wtc-{{ $r }}-{{ $j }}" rows="1" wire:model.blur="wordSatirlar.{{ $r }}.hucreler.{{ $j }}" @disabled($durum === 'silindi')></textarea>
                                    @endif
                                </td>
                            @endfor
                            <td>
                                <x-filament::button size="sm" color="{{ $durum === 'silindi' ? 'gray' : 'danger' }}" outlined
                                    icon="{{ $durum === 'silindi' ? 'heroicon-o-arrow-uturn-left' : 'heroicon-o-trash' }}"
                                    wire:click="wordSatirSilToggle({{ $r }})">
                                    {{ $durum === 'silindi' ? 'Geri al' : ($durum === 'yeni' ? 'Kaldır' : 'Sil') }}
                                </x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="wt-btn" style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.8rem">
            <x-filament::button icon="heroicon-o-check-badge" wire:click="wordTabloKaydet(true)">Kaydet ve gözden geçirildi işaretle</x-filament::button>
            <x-filament::button color="gray" icon="heroicon-o-plus" wire:click="wordSatirEkle">Satır ekle</x-filament::button>
            <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="wordTabloOrijinaleDon"
                wire:confirm="Tüm hücreler şablondaki hâline döndürülsün mü?">Şablondaki hâline dön</x-filament::button>
            <x-filament::button color="gray" icon="heroicon-o-x-mark" wire:click="wordTabloDuzenle(null)">Kapat (kaydetmeden)</x-filament::button>
        </div>
    </x-filament::section>
@endif

{{-- 3. ŞABLONDAKİ TABLOLAR --}}
<x-filament::section icon="heroicon-o-magnifying-glass" icon-color="gray" collapsible :collapsed="$takipListesi !== [] && $duz !== null">
    <x-slot name="heading">Şablondaki Tablolar — takibe al</x-slot>
    <x-slot name="description">Word şablonundaki tablolar başlığı ve ilk satırıyla listelenir. Varsayılan olarak 72 saat, ekipman, malzeme, cihaz, telsiz, stok, araç gibi takip gerektiren tablolar önerilir.</x-slot>

    @if ($sablonAdlari === [])
        <p class="wt-ozet">Kayıtlı HAP Word şablonu yok. “14. Devir, Excel &amp; Word” sekmesinden yükleyin.</p>
    @else
        <div class="wt-arac">
            @if (count($sablonAdlari) > 1)
                <label>Şablon
                    <select class="fi-select-input" wire:model.live="wordSablon">
                        @foreach ($sablonAdlari as $sa)
                            <option value="{{ $sa }}">{{ $sa }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <x-filament::button icon="heroicon-o-arrow-path" wire:click="wordSablonuTara" wire:loading.attr="disabled" wire:target="wordSablonuTara">
                <span wire:loading.remove wire:target="wordSablonuTara">{{ $wd['taranmis'] ? 'Şablonu yeniden tara' : 'Şablonu tara' }}</span>
                <span wire:loading wire:target="wordSablonuTara">Taranıyor…</span>
            </x-filament::button>
            @if ($wd['taranmis'])
                <span class="wt-ozet">{{ $wd['toplam'] }} tablo bulundu.</span>
            @endif
        </div>

        @if ($wd['taranmis'])
            <div class="wt-arac">
                <label style="flex:1 1 260px">Ara (başlık, içerik ya da tablo no)
                    <input type="search" class="fi-input" wire:model.live.debounce.400ms="wordArama" placeholder="ör. jeneratör, telsiz, 41">
                </label>
                <label style="flex-direction:row;align-items:center;gap:.4rem;min-height:44px">
                    <input type="checkbox" wire:model.live="wordYalnizOneri"> Yalnız önerilenler
                </label>
            </div>
            <div class="wt-arac">
                <label>Takibe alırken ad (boşsa başlık)
                    <input type="text" class="fi-input" wire:model="wordYeniAd" placeholder="ör. 72 Saat Öz Yeterlilik">
                </label>
                <label>Gözden geçirme sıklığı
                    <select class="fi-select-input" wire:model="wordYeniPeriyot">
                        @foreach ($periyotlar as $ay => $et)
                            <option value="{{ $ay }}">{{ $et }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Sorumlu birim / kişi
                    <input type="text" class="fi-input" wire:model="wordYeniSorumlu" placeholder="ör. Biyomedikal Birimi">
                </label>
            </div>

            @if ($wd['liste'] === [])
                <p class="wt-ozet">Eşleşen tablo yok.</p>
            @else
                <div style="overflow-x:auto">
                    <table class="hap-table">
                        <thead>
                            <tr>
                                <th scope="col">No</th>
                                <th scope="col">Önceki başlık</th>
                                <th scope="col">İlk satır</th>
                                <th scope="col">Boyut</th>
                                <th scope="col"><span class="wt-sr">İşlem</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($wd['liste'] as $d)
                                <tr wire:key="wd-{{ $d['sira'] }}">
                                    <td class="wt-no">{{ $d['sira'] }}</td>
                                    <td>{{ \Illuminate\Support\Str::limit($d['baslik'] ?: '—', 70) }}</td>
                                    <td class="wt-ozet">{{ \Illuminate\Support\Str::limit($d['ilk_satir'] ?: '—', 90) }}</td>
                                    <td class="wt-ozet" style="white-space:nowrap">{{ $d['satir'] }} × {{ $d['sutun'] }}</td>
                                    <td class="wt-btn"><x-filament::button size="sm" icon="heroicon-o-plus" wire:click="wordTabloTakibeAl({{ $d['sira'] }})">Takibe al</x-filament::button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (count($wd['liste']) >= 60)
                    <p class="wt-ozet" style="margin-top:.4rem">İlk 60 sonuç gösteriliyor; aramayı daraltın.</p>
                @endif
            @endif
        @endif
    @endif
</x-filament::section>

{{-- 4. METİN DEĞİŞİKLİKLERİ --}}
<x-filament::section icon="heroicon-o-language" icon-color="gray">
    <x-slot name="heading">Tablo Dışı Metin Değişiklikleri</x-slot>
    <x-slot name="description">Tablo dışındaki bir ifade değiştiğinde (kişi adı, birim adı, telefon, sayı) eski metni Word’deki yazımıyla birebir girin. Kaydetmeden önce şablonda kaç yerde geçtiği gösterilir; çok yerde geçen kısa ifadeler yerine daha uzun, tek anlamlı bir parça seçin.</x-slot>

    <div class="wt-arac">
        <label style="flex:1 1 240px">Eski metin (Word’deki gibi)
            <input type="text" class="fi-input" wire:model.live.debounce.600ms="wordMetinEski" wire:change="wordMetinSay">
        </label>
        <label style="flex:1 1 240px">Yeni metin
            <input type="text" class="fi-input" wire:model="wordMetinYeni">
        </label>
        <x-filament::button color="gray" icon="heroicon-o-magnifying-glass" wire:click="wordMetinSay">Kaç yerde geçiyor?</x-filament::button>
        <x-filament::button icon="heroicon-o-plus" wire:click="wordMetinEkle">Ekle</x-filament::button>
    </div>
    <div aria-live="polite" class="wt-ozet" style="margin-bottom:.6rem">
        @if ($this->wordMetinSayisi !== null)
            @if ($this->wordMetinSayisi === 0)
                <span class="acil-pill hap-pill-err">✕ Şablonda bulunamadı</span>
            @elseif ($this->wordMetinSayisi === 1)
                <span class="acil-pill hap-pill-ok">✓ Şablonda 1 yerde geçiyor</span>
            @else
                <span class="acil-pill hap-pill-warn">! Şablonda {{ $this->wordMetinSayisi }} yerde geçiyor — hepsi değişir</span>
            @endif
        @endif
    </div>

    @if ($wt['metin_degisiklikleri'] !== [])
        <div style="overflow-x:auto">
            <table class="hap-table">
                <thead>
                    <tr>
                        <th scope="col">Eski</th>
                        <th scope="col">Yeni</th>
                        <th scope="col">Yer</th>
                        <th scope="col">Ekleyen / tarih</th>
                        <th scope="col"><span class="wt-sr">İşlemler</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($wt['metin_degisiklikleri'] as $i => $md)
                        <tr wire:key="wm-{{ $i }}" @if (empty($md['aktif'])) style="opacity:.55" @endif>
                            <td>{{ $md['eski'] }}</td>
                            <td>{{ $md['yeni'] !== '' ? $md['yeni'] : '(silinir)' }}</td>
                            <td class="wt-ozet">{{ $md['adet'] ?? '—' }}</td>
                            <td class="wt-ozet">{{ $md['isleyen'] ?? '' }} · {{ $md['tarih'] ?? '' }}</td>
                            <td>
                                <div class="wt-btn" style="display:flex;gap:.4rem;flex-wrap:wrap">
                                    <x-filament::button size="sm" color="gray" wire:click="wordMetinAktifToggle({{ $i }})">{{ empty($md['aktif']) ? 'Etkinleştir' : 'Durdur' }}</x-filament::button>
                                    <x-filament::button size="sm" color="danger" outlined icon="heroicon-o-trash" wire:click="wordMetinSil({{ $i }})" wire:confirm="Bu metin değişikliği silinsin mi?">Sil</x-filament::button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament::section>
