@php
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    $girdi = 'width:100%;padding:.4rem .55rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem';
    $durumRenk = ['gecerli' => '#15803d', 'yaklasan' => '#b45309', 'dolmus' => '#dc2626', 'uygun_degil' => '#991b1b', 'bekliyor' => '#6b7280', 'muaf' => '#0369a1'];
    $durumEtiket = ['gecerli' => 'Vizesi Geçerli', 'yaklasan' => 'Vize Yaklaşan', 'dolmus' => 'Süresi Dolan / Yasak', 'uygun_degil' => 'Uygun Değil — Giderilmeli', 'bekliyor' => 'Muayene Bekliyor', 'muaf' => 'Periyodik Muayene Yok'];
@endphp

<x-filament-panels::page>
    <style>
        .mehse-ekipman-belge { display:flex; flex-wrap:wrap; gap:.25rem; margin-top:.3rem }
        .mehse-belge { display:inline-flex; align-items:center; gap:.2rem; max-width:100%; white-space:nowrap; font-size:.68rem; font-weight:600;
            line-height:1; padding:.25rem .45rem; border-radius:999px; border:1px solid transparent; background:none; font-family:inherit }
        .mehse-belge > span { overflow:hidden; text-overflow:ellipsis; min-width:0 }
        .mehse-belge__ikon { width:.8rem; height:.8rem; flex:none }
        button.mehse-belge { cursor:pointer; transition:background-color .15s, border-color .15s }
        button.mehse-belge:focus-visible { outline:2px solid currentColor; outline-offset:1px }
        .mehse-belge--var { color:var(--mt-basari, #15803d); background:rgb(21 128 61 / .08); border-color:rgb(21 128 61 / .25) }
        .mehse-belge--var:hover { background:rgb(21 128 61 / .16) }
        .mehse-belge--eksik { color:var(--mt-uyari, #a16207); background:rgb(161 98 7 / .08); border-color:rgb(161 98 7 / .3) }
        .mehse-belge--eksik:hover { background:rgb(161 98 7 / .16) }
        .mehse-belge--yok { color:rgb(107 114 128); border-color:rgb(107 114 128 / .3); border-style:dashed }
        .mehse-belge--yz { color:var(--mt-mor, #6d28d9); background:rgb(109 40 217 / .07); border-color:rgb(109 40 217 / .3) }
        .mehse-belge--yz:hover { background:rgb(109 40 217 / .14) } .dark .mehse-belge--yz { color:#c4b5fd }
        .mehse-belge--ariza { color:#fff; background:var(--mt-tehlike-koyu, #b91c1c); border-color:var(--mt-tehlike-koyu, #b91c1c) }
        .mehse-kalan { font-size:.7rem; font-weight:600; margin-top:.2rem; color:rgb(107 114 128) }
        .mehse-kalan--yesil { color:var(--mt-basari, #15803d) } .mehse-kalan--sari { color:var(--mt-uyari, #a16207) } .mehse-kalan--kirmizi { color:var(--mt-tehlike-koyu, #b91c1c) }
        .dark .mehse-kalan--yesil { color:var(--mt-basari-parlak, #4ade80) } .dark .mehse-kalan--sari { color:var(--mt-uyari-parlak, #facc15) } .dark .mehse-kalan--kirmizi { color:var(--mt-tehlike-parlak, #f87171) }
        .dark .mehse-belge--var { color:var(--mt-basari-parlak, #4ade80) } .dark .mehse-belge--eksik { color:var(--mt-uyari-parlak, #facc15) } .dark .mehse-belge--yok { color:rgb(156 163 175) }
    </style>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        6331 sayılı Kanun & EKİPNET doğrulamalı muayene takip sistemi. Her iş ekipmanını kategori
        ve tipiyle tanımlayın (tip seçilince yasal standart, deney/test ve önerilen periyot
        otomatik gelir). Son muayene tarihi girilince <strong>sonraki vize</strong> hesaplanır.
    </p>

    @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'periyodik_kontrol_raporu'])

    <x-filament::section icon="heroicon-o-wrench-screwdriver" icon-color="primary">
        <x-slot name="heading">Firma</x-slot>
        <select wire:model.live="firmaId" style="{{ $girdi }};max-width:460px">
            <option value="">— Tüm firmalar (termin listesi) —</option>
            @foreach ($this->firmalar as $id => $ad)
                <option value="{{ $id }}">{{ $ad }}</option>
            @endforeach
        </select>
    </x-filament::section>

    @if ($this->firma)
        {{-- KPI KARTLARI --}}
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.6rem">
            @foreach ([
                ['TOPLAM EKİPMAN', $this->kpi['toplam'], 'Aktif takibe alınan iş ekipmanları', '#111827'],
                ['VİZESİ GEÇERLİ', $this->kpi['gecerli'], 'Yasal muayenesi uygun ve onaylı', '#15803d'],
                ['VİZE YAKLAŞAN', $this->kpi['yaklasan'], '<30 gün kalanlar / randevu bekleyen', '#b45309'],
                ['SÜRESİ DOLAN / YASAK', $this->kpi['dolmus'], 'Kullanımı kanunen durdurulmalıdır', '#dc2626'],
            ] as [$baslik, $deger, $aciklama, $renk])
                <div style="{{ $kutu }}">
                    <div style="font-size:.75rem;font-weight:700;color:rgb(107 114 128);letter-spacing:.02em">{{ $baslik }}</div>
                    <div style="font-size:1.7rem;font-weight:800;color:{{ $renk }};line-height:1.1">{{ $deger }}</div>
                    <div class="mehse-soluk">{{ $aciklama }}</div>
                </div>
            @endforeach
        </div>

        {{-- ARŞİVLE EŞLEŞMEYEN EKİPMANLAR UYARI BANDI --}}
        @if ($this->eslesmeyenEkipmanlar->isNotEmpty())
            <div style="{{ $kutu }};border-color:rgb(217 119 6 / .48);background:rgb(217 119 6 / .06)">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:.65rem;flex-wrap:wrap">
                    <button type="button" wire:click="$toggle('eslesmeyenPanelAcik')"
                        style="display:flex;align-items:center;gap:.45rem;background:none;border:none;cursor:pointer;padding:0;color:inherit;text-align:left">
                        <span style="font-weight:800;font-size:.86rem;color:#b45309">
                            {{ $eslesmeyenPanelAcik ? '▼' : '▶' }} ⚠ Arşivle Eşleşmeyen Ekipmanlar ({{ $this->eslesmeyenEkipmanlar->count() }})
                        </span>
                        <span style="font-size:.74rem;color:rgb(107 114 128)">
                            Tek tıkla eşleştirin; Risk Analizi, Günlük Kontrol, Talimat ve Afiş otomatik bağlansın (özel ekipman adı korunur).
                        </span>
                    </button>
                    <div style="display:flex;align-items:center;gap:.4rem;flex-wrap:wrap">
                        <button type="button" wire:click="$toggle('eslesmeyenFiltre')"
                            style="font-size:.74rem;font-weight:700;color:#b45309;background:#fff;border:1px solid rgb(217 119 6 / .4);border-radius:.45rem;padding:.26rem .6rem;cursor:pointer">
                            {{ $eslesmeyenFiltre ? '✓ Tüm ekipmanları göster' : 'Sadece eşleşmeyenleri göster' }}
                        </button>
                        <button type="button" wire:click="$toggle('eslesmeyenPanelAcik')"
                            style="font-size:.74rem;font-weight:700;color:#fff;background:#b45309;border:none;border-radius:.45rem;padding:.28rem .65rem;cursor:pointer">
                            {{ $eslesmeyenPanelAcik ? 'Gizle' : 'Tek tıkla eşleştir' }}
                        </button>
                    </div>
                </div>

                @if ($eslesmeyenPanelAcik)
                    <div style="margin-top:.75rem;padding-top:.7rem;border-top:1px dashed rgb(217 119 6 / .35);display:flex;flex-direction:column;gap:.5rem">
                        @foreach ($this->eslesmeyenEkipmanlar as $eslesmeyen)
                            <div wire:key="pk-eslesmeyen-{{ $eslesmeyen['id'] }}"
                                style="display:flex;justify-content:space-between;align-items:center;gap:.7rem;flex-wrap:wrap;padding:.5rem .65rem;border-radius:.5rem;background:var(--fi-body-bg, #fff);border:1px solid rgb(107 114 128 / .2)">
                                <div style="min-width:200px;flex:1">
                                    <div style="font-weight:700;font-size:.8rem">{{ $eslesmeyen['ekipman_adi'] }}</div>
                                    <div style="font-size:.69rem;color:rgb(107 114 128)">
                                        @if (filled($eslesmeyen['tip'])) Mevcut tür: {{ $eslesmeyen['tip'] }} @else Katalog bağı yok @endif
                                        @if (filled($eslesmeyen['konum'])) · {{ $eslesmeyen['konum'] }} @endif
                                    </div>
                                    @if (! empty($eslesmeyen['oneriler']))
                                        <div style="display:flex;flex-wrap:wrap;gap:.3rem;margin-top:.32rem">
                                            @foreach ($eslesmeyen['oneriler'] as $oneri)
                                                <button type="button"
                                                    wire:click="kaydiArsivleEsle({{ $eslesmeyen['id'] }}, '{{ addslashes($oneri['tip']) }}')"
                                                    style="font-size:.7rem;font-weight:700;color:#0f766e;background:rgb(15 118 110 / .08);border:1px solid rgb(15 118 110 / .32);border-radius:.4rem;padding:.18rem .48rem;cursor:pointer">
                                                    ↪ {{ $oneri['tip'] }}
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                                <div style="min-width:235px">
                                    <select wire:change="kaydiArsivleEsle({{ $eslesmeyen['id'] }}, $event.target.value)" style="{{ $girdi }};font-size:.75rem">
                                        <option value="">— Arşivden seçerek eşleştir —</option>
                                        @foreach ($this->arsivTipSecenekleri as $grupAdi => $grupTipleri)
                                            <optgroup label="{{ $grupAdi }}">
                                                @foreach ($grupTipleri as $tipDeger => $tipEtiket)
                                                    <option value="{{ $tipDeger }}">{{ $tipEtiket }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        {{-- KATEGORİ SEKMELERİ + FİLTRE --}}
        <x-filament::section>
            <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:.75rem">
                <button type="button" wire:click="$set('kategoriFiltre', '')"
                    style="padding:.35rem .7rem;border-radius:999px;font-size:.78rem;cursor:pointer;
                        border:1px solid {{ $kategoriFiltre === '' ? 'rgb(16 185 129)' : 'rgb(107 114 128 / .3)' }};
                        background:{{ $kategoriFiltre === '' ? 'rgb(16 185 129 / .1)' : 'transparent' }}">
                    Tüm Kategoriler ({{ $this->kpi['toplam'] }})
                </button>
                @foreach ($this->kategoriler as $anahtar => $k)
                    @php $say = $this->kategoriSayaclari[$anahtar] ?? 0; @endphp
                    <button type="button" wire:click="$set('kategoriFiltre', '{{ $anahtar }}')"
                        title="{{ $k['mevzuat'] }}"
                        style="padding:.35rem .7rem;border-radius:999px;font-size:.78rem;cursor:pointer;
                            border:1px solid {{ $kategoriFiltre === $anahtar ? 'rgb(16 185 129)' : 'rgb(107 114 128 / .3)' }};
                            background:{{ $kategoriFiltre === $anahtar ? 'rgb(16 185 129 / .1)' : 'transparent' }}">
                        {{ $k['ad'] }} ({{ $say }})
                    </button>
                @endforeach
            </div>

            <div style="display:flex;gap:.6rem;flex-wrap:wrap">
                <input type="text" wire:model.live.debounce.400ms="arama" placeholder="Ekipman adı, seri no veya marka ara…"
                    style="{{ $girdi }};max-width:340px">
                <select wire:model.live="durumFiltre" style="{{ $girdi }};max-width:200px">
                    <option value="">Tüm Durumlar</option>
                    <option value="gecerli">Vizesi Geçerli</option>
                    <option value="yaklasan">Vize Yaklaşan</option>
                    <option value="dolmus">Süresi Dolan</option>
                    <option value="bekliyor">Muayene Bekliyor</option>
                    <option value="muaf">Periyodik Muayene Yok</option>
                </select>
                <label style="display:inline-flex;align-items:center;gap:.38rem;font-size:.78rem;font-weight:600;cursor:pointer;color:#b45309">
                    <input type="checkbox" wire:model.live="eslesmeyenFiltre">
                    Eşleşmeyenler ({{ $this->eslesmeyenEkipmanlar->count() }})
                </label>
            </div>
        </x-filament::section>

        {{-- EKİPMAN LİSTESİ --}}
        <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
            <x-slot name="heading">İş Ekipmanları ({{ count($satirlar) }})</x-slot>
            <x-slot name="description">Muayene tarihi / sonuç / rapor no alanlarını satır içinde girip sağ üstteki “Kaydet” ile yazın. Yeni ekipman için “Yeni Ekipman Tanımla”.</x-slot>

            @if (count($satirlar) === 0)
                <div style="text-align:center;padding:2rem 1rem;color:rgb(107 114 128)">
                    <p style="font-weight:600">Kayıtlı İş Ekipmanı Bulunamadı</p>
                    <p style="font-size:.82rem">Filtre kriterlerinize uygun kayıt yok. “Yeni Ekipman Tanımla” ile ekleyin.</p>
                </div>
            @else
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.76rem;min-width:980px">
                        <thead>
                            <tr style="text-align:left;background:rgb(107 114 128 / .08)">
                                <th style="padding:.4rem;min-width:210px">Ekipman</th>
                                <th style="padding:.4rem;width:82px">Seri / Marka</th>
                                <th style="padding:.4rem;width:54px">Per. (Ay)</th>
                                <th style="padding:.4rem;width:118px">Son Muayene</th>
                                <th style="padding:.4rem;width:86px">Sonraki Vize</th>
                                <th style="padding:.4rem;min-width:215px;width:215px">Muayene Yapan / Rapor No</th>
                                <th style="padding:.4rem;width:125px">Sonuç</th>
                                <th style="padding:.4rem;width:104px">Vize Durumu</th>
                                <th style="padding:.4rem;width:170px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $sonKat = null;
                                $topluPaketAcik = \App\Filament\Pages\TopluMakinePaketi::canAccess();
                            @endphp
                            @foreach ($satirlar as $i => $s)
                                @php
                                    $makineAdi = $s['tip'] ?: $s['ekipman_adi'];
                                    $topluPaketUrl = \App\Filament\Pages\TopluMakinePaketi::getUrl(['makine' => $makineAdi]);
                                    $kritikDurum = $s['sonuc'] === 'uygun_degil' || in_array($s['vize_durumu'], ['uygun_degil', 'dolmus'], true);
                                @endphp
                                @if ($s['kategori_adi'] !== $sonKat)
                                    <tr><td colspan="9" style="background:rgb(107 114 128 / .06);font-weight:700;font-size:.75rem;padding:.3rem .4rem">{{ $s['kategori_adi'] }}</td></tr>
                                    @php $sonKat = $s['kategori_adi']; @endphp
                                @endif
                                <tr style="border-top:1px solid rgb(107 114 128 / .18)">
                                    <td style="padding:.35rem">
                                        <div style="font-weight:600">{{ $s['ekipman_adi'] }}</div>
                                        <div style="font-size:.68rem;color:rgb(107 114 128)">
                                            {{ $s['konum'] ?: '—' }}@if ($s['kapasite']) · {{ $s['kapasite'] }} @endif
                                            @if ($s['yasal_standart']) · {{ $s['yasal_standart'] }} @endif
                                        </div>
                                        {{-- 12.11.2026: makinenin talimatı, günlük kontrol formu ve afişi — var / yok (tıklanabilir) --}}
                                        <div class="mehse-ekipman-belge">
                                            @if (! ($s['katalog_eslesti'] ?? true))
                                                <button type="button" wire:click="mountAction('ekipmanAyar', { id: {{ $s['id'] }} })" class="mehse-belge mehse-belge--eksik" title="Arşivdeki makineyle eşleştir (Risk, Günlük Kontrol, Talimat ve Afiş bağlansın)">
                                                    <x-filament::icon icon="heroicon-m-link" class="mehse-belge__ikon" /> <span>Arşivle eşleştir</span>
                                                </button>
                                            @endif
                                            @php $eksikTalimat = collect($s['talimatlar'])->whereNull('id'); @endphp
                                            @foreach (collect($s['talimatlar'])->whereNotNull('id') as $t)
                                                <button type="button" wire:click="talimatPdf({{ $t['id'] }})" class="mehse-belge mehse-belge--var" title="{{ $t['baslik'] }} — PDF indir">
                                                    <x-filament::icon icon="heroicon-m-document-check" class="mehse-belge__ikon" /> <span>Talimat: {{ \Illuminate\Support\Str::limit($t['baslik'], 38) }}</span>
                                                </button>
                                            @endforeach
                                            @if ($eksikTalimat->isNotEmpty())
                                                <button type="button" wire:click="talimatlariTamamla" class="mehse-belge mehse-belge--eksik" title="Kütüphanede hazır, firmaya eklenmemiş: {{ $eksikTalimat->pluck('baslik')->implode(' · ') }}">
                                                    <x-filament::icon icon="heroicon-m-plus-circle" class="mehse-belge__ikon" /> <span>{{ $eksikTalimat->count() > 1 ? $eksikTalimat->count().' talimatı ekle' : 'Talimatı ekle' }}</span>
                                                </button>
                                            @endif
                                            @if ($s['talimatlar'] === [])
                                                @if ($topluPaketAcik)
                                                    <a href="{{ $topluPaketUrl }}" class="mehse-belge mehse-belge--yok" title="Toplu Makine Paketi'nde bu makine için talimat üret">
                                                        <x-filament::icon icon="heroicon-m-minus-circle" class="mehse-belge__ikon" /> <span>Talimat: yok</span>
                                                    </a>
                                                @endif
                                                <button type="button" wire:click="talimatTaslagiHazirla({{ $s['id'] }})" wire:loading.attr="disabled"
                                                    wire:target="talimatTaslagiHazirla({{ $s['id'] }})" class="mehse-belge mehse-belge--yz" title="Kütüphanede talimat yok — yapay zekâ taslak hazırlasın (yarım dakika sürebilir)">
                                                    <x-filament::icon icon="heroicon-m-sparkles" class="mehse-belge__ikon" />
                                                    <span wire:loading.remove wire:target="talimatTaslagiHazirla({{ $s['id'] }})">YZ taslağı</span>
                                                    <span wire:loading wire:target="talimatTaslagiHazirla({{ $s['id'] }})">Hazırlanıyor…</span>
                                                </button>
                                            @endif
                                            @if ($s['gunluk_form'])
                                                <button type="button" wire:click="gunlukFormPdf({{ $s['id'] }})" class="mehse-belge mehse-belge--var" title="Günlük kontrol formu: {{ $s['gunluk_form'] }}">
                                                    <x-filament::icon icon="heroicon-m-clipboard-document-check" class="mehse-belge__ikon" /> <span>Günlük kontrol formu</span>
                                                </button>
                                            @elseif ($topluPaketAcik)
                                                <a href="{{ $topluPaketUrl }}" class="mehse-belge mehse-belge--yok" title="Toplu Makine Paketi'nde günlük kontrol formu üret">
                                                    <x-filament::icon icon="heroicon-m-minus-circle" class="mehse-belge__ikon" /> <span>Günlük kontrol: yok</span>
                                                </a>
                                            @else
                                                <span class="mehse-belge mehse-belge--yok">
                                                    <x-filament::icon icon="heroicon-m-minus-circle" class="mehse-belge__ikon" /> <span>Günlük kontrol: yok</span>
                                                </span>
                                            @endif
                                            @if ($s['afis'] ?? null)
                                                <button type="button" wire:click="afisPdf({{ $s['id'] }})" class="mehse-belge mehse-belge--var" title="Makinenin yanına asılacak A4 güvenlik afişi (firma logosu + QR)">
                                                    <x-filament::icon icon="heroicon-m-photo" class="mehse-belge__ikon" /> <span>Güvenlik afişi</span>
                                                </button>
                                            @elseif ($topluPaketAcik)
                                                <a href="{{ $topluPaketUrl }}" class="mehse-belge mehse-belge--yok" title="Toplu Makine Paketi'nde güvenlik afişi üret">
                                                    <x-filament::icon icon="heroicon-m-photo" class="mehse-belge__ikon" /> <span>Afiş: yok</span>
                                                </a>
                                            @else
                                                <span class="mehse-belge mehse-belge--yok">
                                                    <x-filament::icon icon="heroicon-m-photo" class="mehse-belge__ikon" /> <span>Afiş: yok</span>
                                                </span>
                                            @endif
                                            <button type="button" wire:click="guvenlikKartiPdf({{ $s['id'] }})" class="mehse-belge mehse-belge--var" title="Tek sayfa birleşik Makine Güvenlik Kartı (Künye + Vize + ISO 7010 + LOTO + QR)">
                                                <x-filament::icon icon="heroicon-m-shield-check" class="mehse-belge__ikon" /> <span>Güvenlik kartı</span>
                                            </button>
                                            <button type="button" wire:click="guvenlikKartiPng({{ $s['id'] }})" class="mehse-belge mehse-belge--var" title="WhatsApp paylaşımı için PNG Makine Güvenlik Kartı">
                                                <x-filament::icon icon="heroicon-m-device-phone-mobile" class="mehse-belge__ikon" /> <span>PNG</span>
                                            </button>
                                            <a href="{{ route('mehse.ekipman.qr-etiket', $s['id']) }}" target="_blank" class="mehse-belge mehse-belge--var" title="A7 boyutunda SVG QR Etiket Yazdır (mobil hızlı görünüm kartı)">
                                                <x-filament::icon icon="heroicon-m-qr-code" class="mehse-belge__ikon" /> <span>QR Etiket Yazdır</span>
                                            </a>
                                            @if ($s['acik_ariza'])
                                                <button type="button" wire:click="mountAction('ekipmanDetay', { id: {{ $s['id'] }} })" class="mehse-belge mehse-belge--ariza">
                                                    <x-filament::icon icon="heroicon-m-exclamation-triangle" class="mehse-belge__ikon" /> <span>Arızalı — kullanılmamalı</span>
                                                </button>
                                            @endif
                                            @if ($s['teblig'] === 'edildi')
                                                <span class="mehse-belge mehse-belge--var"><x-filament::icon icon="heroicon-m-check-badge" class="mehse-belge__ikon" /> <span>İşverene tebliğ edildi ({{ $s['teblig_tarihi'] }})</span></span>
                                            @elseif ($s['teblig'] === 'bekliyor')
                                                <button type="button" wire:click="mountAction('tebligYukle', { id: {{ $s['id'] }} })" class="mehse-belge mehse-belge--eksik" title="İmzalı nüshanın fotoğrafını yükleyin">
                                                    <x-filament::icon icon="heroicon-m-clock" class="mehse-belge__ikon" /> <span>Çıktı alındı — imza bekliyor</span>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                    <td style="padding:.35rem;font-size:.75rem">{{ $s['seri_no'] ?: '—' }}<br><span class="mehse-soluk-metin">{{ $s['marka_model'] ?: '' }}</span></td>
                                    <td style="padding:.35rem"><input type="number" min="1" wire:model.blur="satirlar.{{ $i }}.muayene_periyodu_ay" style="{{ $girdi }}"></td>
                                    <td style="padding:.35rem"><input type="date" wire:model.blur="satirlar.{{ $i }}.son_muayene_tarihi" style="{{ $girdi }}"></td>
                                    <td style="padding:.35rem;font-size:.75rem;color:rgb(107 114 128);white-space:nowrap">{{ $s['sonraki_vize_tarihi'] ? \Illuminate\Support\Carbon::parse($s['sonraki_vize_tarihi'])->format('d.m.Y') : '—' }}</td>
                                    <td style="padding:.35rem;min-width:205px">
                                        <input type="text" wire:model.blur="satirlar.{{ $i }}.muayene_yapan" placeholder="A tipi muayene kuruluşu" style="{{ $girdi }};min-width:195px;margin-bottom:.2rem">
                                        <input type="text" wire:model.blur="satirlar.{{ $i }}.rapor_no" placeholder="Rapor no" style="{{ $girdi }};min-width:195px">
                                    </td>
                                    <td style="padding:.35rem">
                                        <select wire:model.blur="satirlar.{{ $i }}.sonuc" style="{{ $girdi }}">
                                            @foreach ($this->sonuclar as $anahtar => $etiket)
                                                <option value="{{ $anahtar }}">{{ $etiket }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td style="padding:.35rem">
                                        <span style="display:inline-block;background:{{ $durumRenk[$s['vize_durumu']] }};color:#fff;font-size:.75rem;font-weight:600;border-radius:.3rem;padding:.15rem .45rem">
                                            {{ $durumEtiket[$s['vize_durumu']] }}
                                        </span>
                                        @if ($s['kalan_gun'] !== null && ! in_array($s['vize_durumu'], ['bekliyor', 'muaf'], true))
                                            <div class="mehse-kalan mehse-kalan--{{ $s['uyari'] ?? 'yok' }}">{{ $s['kalan_gun'] < 0 ? (-$s['kalan_gun']).' gün gecikti' : $s['kalan_gun'].' gün kaldı' }}</div>
                                        @endif
                                    </td>
                                    <td style="padding:.35rem;text-align:center">
                                        <div style="display:flex;flex-wrap:wrap;gap:.25rem;justify-content:center;align-items:center">
                                            <x-filament::button size="xs" color="primary" wire:click="mountAction('kontrolGir', { id: {{ $s['id'] }} })">Kontrol Gir</x-filament::button>
                                            <x-filament::button size="xs" color="gray" wire:click="mountAction('ekipmanDetay', { id: {{ $s['id'] }} })">Detay</x-filament::button>
                                            <x-filament::button size="xs" color="gray" wire:click="mountAction('kontrolGecmisi', { id: {{ $s['id'] }} })">Geçmiş</x-filament::button>
                                            @if ($kritikDurum)
                                                <x-filament::button size="xs" color="warning" wire:click="ekipmandanDofAc({{ $s['id'] }})" title="Bu ekipman için DÖF kaydı başlat">DÖF Aç</x-filament::button>
                                                <x-filament::button size="xs" color="danger" wire:click="ekipmandanTebligEt({{ $s['id'] }})" wire:confirm="Bu ekipman için işverene resmi (SHA-256) tebliğ gönderilsin mi?" title="İşverene SHA-256 doğrulamalı resmi tebliğ gönder">İşverene Tebliğ Et</x-filament::button>
                                            @endif
                                            <button type="button" wire:click="ekipmanSil({{ $s['id'] }})"
                                                wire:confirm="Bu ekipman silinsin mi?"
                                                style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer;font-size:1rem">✕</button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div style="margin-top:1rem">
                <label style="font-size:.8rem;font-weight:600">Genel Not</label>
                <input type="text" wire:model.blur="genelNot" style="{{ $girdi }}" placeholder="örn. Kapasite raporu tarih/no; muayeneleri yapan A tipi muayene kuruluşu">
            </div>
        </x-filament::section>
    @else
        {{-- TÜM FİRMALAR — PERİYODİK KONTROL SİCİLİ --}}
        <x-filament::section icon="heroicon-o-queue-list" icon-color="primary">
            <x-slot name="heading">Tüm Firmalar — Periyodik Kontrol Sicili ({{ $this->portfoyEkipmanlari->count() }})</x-slot>
            <x-slot name="description">Bütün firmalarınızdaki ekipmanlar, en yakın termin önce. Ekipman eklemek / kontrol girmek için firma adına tıklayın.</x-slot>

            <div style="display:flex;gap:.6rem;flex-wrap:wrap;margin-bottom:.75rem">
                <input type="text" wire:model.live.debounce.400ms="arama" placeholder="Ekipman, yer, seri no, firma ara…" style="{{ $girdi }};max-width:340px">
                <select wire:model.live="durumFiltre" style="{{ $girdi }};max-width:200px">
                    <option value="">Tüm Durumlar</option>
                    @foreach ($durumEtiket as $anahtar => $etiket)
                        <option value="{{ $anahtar }}">{{ $etiket }}</option>
                    @endforeach
                </select>
            </div>

            @if ($this->portfoyEkipmanlari->isEmpty())
                <p style="font-size:.85rem;color:rgb(107 114 128)">Kayıt yok. Bir firma seçip “Yeni Ekipman Tanımla” ile başlayın.</p>
            @else
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.78rem;min-width:900px">
                        <thead>
                            <tr style="text-align:left;background:rgb(107 114 128 / .08)">
                                @foreach (['Firma', 'Kategori', 'Ekipman', 'Yer', 'Son Kontrol', 'Sonraki', 'Durum', ''] as $b)
                                    <th style="padding:.4rem">{{ $b }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->portfoyEkipmanlari as $e)
                                @php $d = $e->vizeDurumu(); $kalan = $e->kalanGun(); @endphp
                                <tr style="border-top:1px solid rgb(107 114 128 / .18)">
                                    <td style="padding:.35rem">
                                        <button type="button" wire:click="firmaSec({{ $e->firma_id }})" style="background:none;border:none;padding:0;cursor:pointer;color:rgb(37 99 235);text-align:left;text-decoration:underline">{{ $e->firma?->unvan }}</button>
                                    </td>
                                    <td style="padding:.35rem">{{ $e->kategoriAdi() }}</td>
                                    <td style="padding:.35rem;font-weight:600">{{ $e->ekipman_adi }}@if ($e->seri_no)<div style="font-weight:400;font-size:.75rem;color:rgb(107 114 128)">{{ $e->seri_no }}</div>@endif</td>
                                    <td style="padding:.35rem">{{ $e->konum ?: '—' }}</td>
                                    <td style="padding:.35rem;white-space:nowrap">{{ $e->son_muayene_tarihi?->format('d.m.Y') ?? '—' }}</td>
                                    <td style="padding:.35rem;white-space:nowrap">{{ $e->sonraki_vize_tarihi?->format('d.m.Y') ?? '—' }}</td>
                                    <td style="padding:.35rem">
                                        <span style="display:inline-block;background:{{ $durumRenk[$d] }};color:#fff;font-size:.75rem;font-weight:600;border-radius:.3rem;padding:.15rem .45rem">{{ $durumEtiket[$d] }}</span>
                                        @if ($kalan !== null && ! in_array($d, ['bekliyor', 'muaf'], true))<div style="font-size:.68rem;color:rgb(107 114 128)">{{ $kalan }} gün</div>@endif
                                    </td>
                                    <td style="padding:.35rem;white-space:nowrap;text-align:right">
                                        <x-filament::button size="xs" color="primary" wire:click="mountAction('kontrolGir', { id: {{ $e->id }} })">Kontrol Gir</x-filament::button>
                                        <x-filament::button size="xs" color="gray" wire:click="mountAction('kontrolGecmisi', { id: {{ $e->id }} })">Geçmiş</x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
