@php
    $adimlar = \App\Filament\Pages\RiskSihirbazi::ADIMLAR;
    $yontemler = \App\Filament\Pages\RiskSihirbazi::YONTEMLER;
    $ileriEtiket = \App\Filament\Pages\RiskSihirbazi::ILERI_ETIKET;
    $sorular = config('isg.risk_ai.sorular', []);
    $sektorler = config('isg.risk_ai.sektorler', []);
    $mor = 'var(--mt-vurgu, rgb(37 99 235))';
    $yesil = 'var(--mt-basari, rgb(22 163 74))';
    $grad = 'linear-gradient(90deg, rgb(37 99 235), rgb(29 78 216))';
    $kutu = 'border:1px solid rgb(148 163 184 / .32);border-radius:.75rem';
@endphp

<x-filament-panels::page>
    <style>
        .rs-top-card { background: var(--fi-body-bg, #fff); border: 1px solid rgb(148 163 184 / .28); border-radius: .85rem; padding: .6rem .95rem; box-shadow: 0 1px 3px rgb(15 23 42 / .05); }
        .dark .rs-top-card, .dark .rs-surface { background: rgb(24 24 27 / .85); border-color: rgb(255 255 255 / .1); }
        .rs-surface { background: var(--mt-yuzey, #fff); border: 1px solid rgb(148 163 184 / .28); border-radius: .85rem; padding: 1rem 1.1rem; box-shadow: 0 1px 2px rgb(15 23 42 / .04); }
        .rs-label { display: block; font-size: .72rem; font-weight: 700; letter-spacing: .03em; text-transform: uppercase; color: rgb(100 116 139); margin-bottom: .3rem; }
        .rs-control { width: 100%; padding: .52rem .72rem; border-radius: .55rem; border: 1px solid rgb(148 163 184 / .42); background: var(--fi-body-bg, #fff); color: inherit; font-size: .86rem; line-height: 1.35; transition: border-color .15s, box-shadow .15s; box-sizing: border-box; }
        .dark .rs-control { background: rgb(39 39 42 / .8); border-color: rgb(255 255 255 / .15); }
        .rs-control:focus { outline: none; border-color: var(--mt-vurgu, #2563eb); box-shadow: 0 0 0 3px rgb(37 99 235 / .14); }
        select.rs-control { appearance: auto; text-overflow: ellipsis; white-space: nowrap; overflow: hidden; padding-right: 1.75rem; height: 2.4rem; }
        textarea.rs-control { resize: vertical; min-height: 3.4rem; }
        .rs-method-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: .85rem; }
        .rs-method-card { text-align: left; padding: 1.05rem; border-radius: .85rem; cursor: pointer; display: flex; flex-direction: column; gap: .6rem; height: 100%; border: 1.5px solid rgb(148 163 184 / .32); background: var(--mt-yuzey, #fff); transition: transform .15s, border-color .15s, box-shadow .15s; position: relative; }
        .dark .rs-method-card { background: rgb(24 24 27 / .85); border-color: rgb(255 255 255 / .12); }
        .rs-method-card:hover { transform: translateY(-2px); border-color: rgb(37 99 235 / .55); box-shadow: 0 6px 18px rgb(15 23 42 / .07); }
        .rs-method-card.is-selected { border-color: var(--mt-vurgu, #2563eb); background: rgb(37 99 235 / .05); box-shadow: 0 0 0 3px rgb(37 99 235 / .14); }
        .rs-method-icon { width: 2.4rem; height: 2.4rem; border-radius: .65rem; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .rs-method-list { margin: auto 0 0; padding: .55rem 0 0; list-style: none; border-top: 1px dashed rgb(148 163 184 / .28); display: flex; flex-direction: column; gap: .25rem; font-size: .75rem; color: rgb(100 116 139); }
        .rs-method-list li { display: flex; align-items: flex-start; gap: .38rem; }
        .rs-method-list li::before { content: '✓'; color: var(--mt-basari, #16a34a); font-weight: 800; flex-shrink: 0; }
        .rs-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .65rem; margin-bottom: .9rem; }
        .rs-kpi-card { background: var(--mt-yuzey, #fff); border: 1px solid rgb(148 163 184 / .26); border-top: 3px solid rgb(148 163 184 / .45); border-radius: .7rem; padding: .65rem .85rem; }
        .dark .rs-kpi-card { background: rgb(24 24 27 / .8); border-color: rgb(255 255 255 / .1); }
        .rs-hazard-card { background: var(--mt-yuzey, #fff); border: 1px solid rgb(148 163 184 / .28); border-left-width: 4px; border-radius: .75rem; padding: .95rem 1.05rem; box-shadow: 0 1px 2px rgb(15 23 42 / .03); }
        .dark .rs-hazard-card { background: rgb(24 24 27 / .85); border-color: rgb(255 255 255 / .1); }
        .rs-score-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: .65rem; align-items: end; margin-top: .75rem; padding-top: .75rem; border-top: 1px dashed rgb(148 163 184 / .28); }
        .rs-paper { background: var(--mt-yuzey, #fff); border: 1px solid rgb(148 163 184 / .35); border-radius: .85rem; overflow: hidden; box-shadow: 0 4px 16px rgb(15 23 42 / .06); }
        .dark .rs-paper { background: rgb(24 24 27 / .9); border-color: rgb(255 255 255 / .12); }
        .rs-paper-head { background: linear-gradient(135deg, var(--mt-metin-koyu, #0f172a), var(--mt-vurgu-koyu, #1e3a8a)); color: #fff; padding: 1rem 1.15rem; display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap; }
        .rs-pill-chip { display: inline-flex; align-items: center; gap: .3rem; padding: .22rem .58rem; border-radius: 9999px; font-size: .72rem; font-weight: 600; }
    </style>

    @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'risk_degerlendirmesi'])

    @if ($this->hekimMi())
        <div role="status" class="rs-surface" style="border-color:rgb(37 99 235 / .38);background:rgb(37 99 235 / .06);display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:.75rem">
            <div style="font-size:.85rem">
                <strong>İşyeri Hekimi (Salt-Okunur Erişim):</strong>
                Atandığınız firmaların risk değerlendirmelerini görüntüleyebilir ve PDF/Excel çıktısını indirebilirsiniz. Yeni kayıt oluşturma, düzenleme, kilitleme ve yapay zekâ üretimi kapalıdır.
            </div>
            <x-filament::button tag="a" size="sm" color="primary" icon="heroicon-o-folder-open"
                :href="\App\Filament\Resources\RiskDegerlendirmesis\RiskDegerlendirmesiResource::getUrl('index')">
                Kayıtlı Değerlendirmeleri Görüntüle
            </x-filament::button>
        </div>
    @endif

    {{-- BİRLEŞİK ÜST BAŞLIK + 6 ADIMLI İLERLEME ÇUBUĞU --------------------- --}}
    <div class="rs-top-card">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:.6rem;flex-wrap:wrap;margin-bottom:.45rem">
            <div style="display:flex;align-items:center;gap:.65rem">
                <div style="width:2.2rem;height:2.2rem;border-radius:.6rem;background:rgb(37 99 235 / .12);color:var(--mt-vurgu, #2563eb);display:flex;align-items:center;justify-content:center;flex-shrink:0">
                    <x-filament::icon icon="heroicon-o-shield-check" style="width:1.25rem;height:1.25rem"/>
                </div>
                <div>
                    <div style="font-size:1.05rem;font-weight:800;line-height:1.2">Risk Değerlendirme Sihirbazı</div>
                    <div style="font-size:.78rem;color:rgb(100 116 139)">Adım {{ $adim }} / 6 · {{ $adimlar[$adim] ?? '' }}@if($this->firma) · <strong>{{ \Illuminate\Support\Str::limit($this->firma->unvan, 42) }}</strong>@endif</div>
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:.5rem">
                @if (count($secilenler) > 0)
                    <span class="rs-pill-chip" style="background:rgb(37 99 235 / .1);color:var(--mt-vurgu, #2563eb)">{{ count($secilenler) }} risk maddesi</span>
                @endif
                <x-filament::button color="gray" size="xs" icon="heroicon-o-arrow-path"
                    wire:click="sifirla" wire:confirm="Tüm sihirbaz verileri sıfırlansın mı?">
                    Sıfırla
                </x-filament::button>
            </div>
        </div>

        <div class="mehse-adim-cubuk" style="display:flex;align-items:center;gap:.2rem;overflow-x:auto;padding:.15rem 0">
            @foreach ($adimlar as $no => $ad)
                @php
                    $tamam = $no < $adim; $aktif = $no === $adim;
                    $renk = $tamam ? '#16a34a' : ($aktif ? '#2563eb' : 'rgb(148 163 184 / .65)');
                @endphp
                <div style="display:flex;align-items:center;flex:1 1 0;min-width:108px">
                    <button type="button" wire:click="adimaGit({{ $no }})"
                        style="display:flex;align-items:center;gap:.45rem;padding:.35rem .55rem;border-radius:.6rem;background:{{ $aktif ? 'rgb(37 99 235 / .08)' : 'transparent' }};border:1px solid {{ $aktif ? 'rgb(37 99 235 / .28)' : 'transparent' }};cursor:pointer;white-space:nowrap">
                        <span style="width:1.65rem;height:1.65rem;border-radius:9999px;display:flex;align-items:center;justify-content:center;font-size:.75rem;font-weight:800;color:#fff;background:{{ $renk }};flex-shrink:0">
                            {{ $tamam ? '✓' : $no }}
                        </span>
                        <span style="font-size:.76rem;color:{{ $aktif ? 'var(--mt-vurgu, #1d4ed8)' : ($tamam ? 'inherit' : 'rgb(100 116 139)') }};font-weight:{{ $aktif ? 700 : 500 }}">{{ $ad }}</span>
                    </button>
                    @if (! $loop->last)
                        <span style="height:2px;flex:1;min-width:12px;margin:0 .2rem;border-radius:2px;background:{{ $tamam ? 'var(--mt-basari, #16a34a)' : 'rgb(148 163 184 / .28)' }}"></span>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- ============================ ADIM 1 =============================== --}}
    @if ($adim === 1)
        <x-filament::section icon="heroicon-o-building-office-2" icon-color="primary">
            <x-slot name="heading">Firma ve Değerlendirme Bilgileri</x-slot>
            <x-slot name="description">İşyerini, risk analiz yöntemini ve geçerlilik tarihlerini belirleyin</x-slot>

            <div style="display:flex;flex-direction:column;gap:1.15rem">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:1rem">
                    <div x-data="{ firmaAra: '' }">
                        <label class="rs-label">Firma Seçin <span class="mehse-hata">*</span></label>
                        {{-- [B4] Tekleşik aramalı firma seçici bloğu --}}
                        <div style="display:flex;flex-direction:column;gap:.35rem">
                            @if (count($this->firmalar) > 8)
                                <input type="search" x-model="firmaAra" placeholder="Firma adıyla hızlı filtrele…" aria-label="Firmalarda hızlı filtrele"
                                    class="rs-control" style="font-size:.8rem;padding:.38rem .65rem">
                            @endif
                            <select wire:model.live="firmaId" class="rs-control">
                                <option value="">— Firma seçin ({{ count($this->firmalar) }} aktif işyeri) —</option>
                                @foreach ($this->firmalar as $id => $ad)
                                    <option value="{{ $id }}" x-show="!firmaAra || @js(mb_strtolower(str_replace(['I','İ'], ['ı','i'], $ad))).includes(firmaAra.toLocaleLowerCase('tr'))">{{ $ad }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if (empty($this->firmalar))
                            <p style="margin-top:.35rem;font-size:.8rem;color:var(--mt-uyari, #b45309)">
                                Henüz firma yok — önce <a href="{{ \App\Filament\Resources\Firmas\FirmaResource::getUrl() }}" style="text-decoration:underline">Firmalar</a>'dan ekleyin.
                            </p>
                        @endif
                    </div>

                    <div>
                        <label class="rs-label">Analiz Yöntemi <span class="mehse-hata">*</span></label>
                        <select wire:model.live="yontem" class="rs-control">
                            <option value="">— Yöntem seçin —</option>
                            @foreach (config('isg.risk_yontemleri') as $k => $v)
                                <option value="{{ $k }}">{{ $v }}</option>
                            @endforeach
                        </select>
                        <p style="margin-top:.3rem;font-size:.75rem;color:rgb(100 116 139)">Kütüphane, şablonlar ve puanlama ölçeği seçilen yönteme göre otomatik ayarlanır.</p>
                    </div>
                </div>

                @if ($this->firma)
                    @php
                        $hazirlik = $this->firmaHazirlikOzeti;
                        $rolYuzde = $hazirlik ? (int) round(($hazirlik['hazir_rol'] / max(1, $hazirlik['toplam_rol'])) * 100) : 0;
                    @endphp
                    <div class="rs-surface" style="border-color:rgb(37 99 235 / .28);background:linear-gradient(180deg, rgb(37 99 235 / .045), transparent)">
                        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;flex-wrap:wrap">
                            <div>
                                <div style="font-size:.98rem;font-weight:800">{{ $this->firma->unvan }}</div>
                                <div style="font-size:.8rem;color:rgb(100 116 139);margin-top:.15rem">{{ $this->firma->adres ?: 'Adres girilmemiş' }}</div>
                                <div style="margin-top:.55rem;display:flex;gap:.45rem;flex-wrap:wrap;align-items:center">
                                    <x-filament::badge :color="match ($this->firma->tehlike_sinifi) { 'cok_tehlikeli' => 'danger', 'tehlikeli' => 'warning', default => 'success' }">{{ $this->firma->tehlikeSinifiEtiketi() }}</x-filament::badge>
                                    <x-filament::badge color="gray">Geçerlilik: +{{ $this->firma->riskGecerlilikYili() }} yıl</x-filament::badge>
                                    @if ($hazirlik && $hazirlik['acik_bulgu'] > 0)
                                        <x-filament::badge color="info">{{ $hazirlik['acik_bulgu'] }} açık saha bulgusu</x-filament::badge>
                                    @endif
                                </div>
                            </div>

                            @if ($hazirlik)
                                <div style="min-width:210px;max-width:260px;flex:0 1 240px">
                                    <div style="display:flex;justify-content:space-between;align-items:center;font-size:.75rem;margin-bottom:.3rem">
                                        <span style="font-weight:700;color:rgb(71 85 105)">Md.6 Ekip Hazırlığı</span>
                                        <span style="font-weight:800;color:{{ $hazirlik['hazir_rol'] >= 6 ? 'var(--mt-basari, #15803d)' : ($hazirlik['hazir_rol'] >= 4 ? 'var(--mt-uyari, #b45309)' : 'var(--mt-tehlike-koyu, #b91c1c)') }}">
                                            {{ $hazirlik['hazir_rol'] }} / {{ $hazirlik['toplam_rol'] }} rol
                                        </span>
                                    </div>
                                    <div style="height:6px;border-radius:9999px;background:rgb(148 163 184 / .25);overflow:hidden">
                                        <div style="height:100%;width:{{ $rolYuzde }}%;border-radius:9999px;background:{{ $hazirlik['hazir_rol'] >= 6 ? 'var(--mt-basari, #16a34a)' : ($hazirlik['hazir_rol'] >= 4 ? 'var(--mt-uyari, #d97706)' : 'var(--mt-tehlike, #dc2626)') }}"></div>
                                    </div>
                                </div>
                            @endif
                        </div>

                        @if ($hazirlik && ! empty($hazirlik['eksik_roller']))
                            <div style="margin-top:.75rem;padding-top:.65rem;border-top:1px dashed rgb(148 163 184 / .3);display:flex;flex-wrap:wrap;align-items:center;gap:.35rem">
                                <span style="font-size:.72rem;font-weight:700;color:var(--mt-uyari, #b45309);margin-right:.2rem">Eksik Md.6 Roller:</span>
                                @foreach ($hazirlik['eksik_roller'] as $eksikRol)
                                    <span class="rs-pill-chip" style="background:rgb(245 158 11 / .12);color:var(--mt-uyari-koyu, #92400e);border:1px solid rgb(245 158 11 / .3)">{{ $eksikRol }}</span>
                                @endforeach
                            </div>
                        @endif

                        @if ($hazirlik && $hazirlik['mevcut_rd'])
                            <div style="margin-top:.75rem;padding:.7rem .9rem;border-radius:.65rem;border:1px solid rgb(37 99 235 / .22);background:rgb(37 99 235 / .04);display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap">
                                <div style="font-size:.8rem">
                                    <div style="font-weight:700;color:var(--mt-vurgu-koyu, #1e3a8a)">
                                        Mevcut Geçerli Rapor: {{ $hazirlik['mevcut_rd']->belge_no }}
                                        <span style="font-weight:500;color:rgb(100 116 139)">(v{{ $hazirlik['mevcut_rd']->revizyon_no ?? '0' }} · {{ $hazirlik['mevcut_rd_madde'] }} madde · Geçerlilik: {{ $hazirlik['mevcut_rd']->gecerlilik_tarihi?->format('d.m.Y') ?? '—' }})</span>
                                    </div>
                                    @if (! empty($hazirlik['revizyon_gerekceleri']))
                                        <div style="color:var(--mt-tehlike-koyu, #b91c1c);font-weight:600;margin-top:.2rem;font-size:.76rem">
                                            Md.12 Yasal Yenileme Tetikleyicisi: {{ implode(', ', $hazirlik['revizyon_gerekceleri']) }}
                                        </div>
                                    @endif
                                </div>
                                <x-filament::button size="xs" color="primary" outlined icon="heroicon-o-document-duplicate" wire:click="mevcutRdYeniRevizyonAc">
                                    Maddeleri Kopyalayarak Yeni Revizyon Aç
                                </x-filament::button>
                            </div>
                        @endif
                    </div>
                @endif

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem">
                    <div>
                        <label class="rs-label">Rapor Tarihi <span class="mehse-hata">*</span></label>
                        <input type="date" wire:model.live="raporTarihi" class="rs-control">
                    </div>
                    <div>
                        <label class="rs-label">Geçerlilik Tarihi <span style="font-weight:500;text-transform:none">(otomatik)</span></label>
                        <input type="date" wire:model="gecerlilikTarihi" class="rs-control">
                    </div>
                    <div>
                        <label class="rs-label">Hazırlayan İş Güvenliği Uzmanı</label>
                        <select wire:model="iguId" class="rs-control">
                            <option value="">— Firmanın atanmış İGU'su —</option>
                            @foreach ($this->iguSecenekleri as $id => $ad)
                                <option value="{{ $id }}">{{ $ad }}</option>
                            @endforeach
                        </select>
                        <p style="margin-top:.28rem;font-size:.73rem;color:rgb(100 116 139)">Farklı bir uzman hazırladıysa buradan seçebilirsiniz.</p>
                    </div>
                </div>
            </div>
        </x-filament::section>
    @endif

    {{-- ============================ ADIM 2 =============================== --}}
    @if ($adim === 2)
        <x-filament::section icon="heroicon-o-queue-list" icon-color="primary">
            <x-slot name="heading">Risk Ekleme Yöntemi</x-slot>
            <x-slot name="description">Risk maddelerini nasıl oluşturmak istediğinizi seçin (sonradan farklı kaynaklardan da ekleme yapabilirsiniz)</x-slot>

            <div class="rs-method-grid">
                @foreach ($yontemler as $anahtar => $y)
                    @php $secili = $yontemSecim === $anahtar; @endphp
                    <button type="button" wire:click="yontemSec('{{ $anahtar }}')"
                        class="rs-method-card {{ $secili ? 'is-selected' : '' }}"
                        @style(['opacity:.55' => ! $y['hazir']])>
                        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.65rem;width:100%">
                            <div class="rs-method-icon" style="background:{{ $y['zemin'] ?? 'rgb(37 99 235 / .1)' }};color:{{ $y['renk'] ?? 'var(--mt-vurgu, #2563eb)' }}">
                                <x-filament::icon :icon="$y['ikon'] ?? 'heroicon-o-sparkles'" style="width:1.25rem;height:1.25rem"/>
                            </div>
                            <div style="display:flex;align-items:center;gap:.35rem">
                                @if ($y['onerilen'])
                                    <span class="rs-pill-chip" style="background:var(--mt-basari-zemin, #dcfce7);color:var(--mt-basari, #15803d);font-size:.66rem;letter-spacing:.03em">ÖNERİLEN</span>
                                @endif
                                @if ($secili)
                                    <span style="width:1.35rem;height:1.35rem;border-radius:9999px;background:var(--mt-vurgu, #2563eb);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:800">✓</span>
                                @endif
                            </div>
                        </div>

                        <div style="font-weight:700;font-size:.92rem;line-height:1.3">{{ $y['ad'] }}</div>
                        <div style="font-size:.79rem;color:rgb(100 116 139);line-height:1.45">{{ $y['aciklama'] }}</div>

                        <ul class="rs-method-list">
                            @foreach ($y['maddeler'] as $m)
                                <li><span>{{ $m }}</span></li>
                            @endforeach
                        </ul>
                    </button>
                @endforeach
            </div>

            @if ($yontemSecim)
                <div style="margin-top:1rem;border:1px solid rgb(37 99 235 / .28);border-radius:.65rem;padding:.7rem 1rem;font-size:.83rem;background:rgb(37 99 235 / .05);color:var(--mt-vurgu-koyu, #1e3a8a)">
                    <strong>{{ $yontemler[$yontemSecim]['ad'] }}</strong> seçildi — devam etmek için aşağıdaki <strong>"{{ $ileriEtiket[2] }}"</strong> butonuna tıklayın.
                </div>
            @endif
        </x-filament::section>
    @endif

    {{-- ==================== ADIM 3 — KÜTÜPHANE EKSİKLERİ ================= --}}
    @if ($adim === 3 && $this->kutuphaneEksikleri)
        <div style="border:1px solid rgb(220 38 38 / .4);background:rgb(220 38 38 / .05);border-radius:.6rem;padding:.75rem 1rem">
            <div style="font-weight:700;font-size:.9rem;color:rgb(185 28 28)">Kütüphanede eksik tanım var ({{ count($this->kutuphaneEksikleri) }})</div>
            <ul style="margin:.4rem 0 .5rem 1.1rem;list-style:disc;font-size:.82rem;color:rgb(185 28 28)">
                @foreach ($this->kutuphaneEksikleri as $e)
                    <li>{{ $e['mesaj'] }}</li>
                @endforeach
            </ul>
            <div style="font-size:.78rem;color:rgb(107 114 128)">
                Bu riskler listeye gelmeyecek; elle ekleyebilir ya da
                <a href="{{ \App\Filament\Resources\Tehlikes\TehlikeResource::getUrl('ekipman-yukle') }}" style="text-decoration:underline;font-weight:600">Risk Kütüphanesi → Risk Analizi Yükle</a>
                ile kütüphaneye ekleyebilirsiniz.
            </div>
        </div>
    @endif

    {{-- ==================== ADIM 3 — MANUEL ============================= --}}
    {{-- ==================== ADIM 3 — HIZLI KURULUM ===================== --}}
    @if ($adim === 3 && $yontemSecim === 'hizli')
        @php
            $hg = $this->hizliGruplar;
            $genelMaddeler = $hg['genel']['maddeler'];
            $seciliIdler = array_flip(array_filter(array_column($secilenler, 'tehlike_id')));
            $genelEklenen = $genelMaddeler->filter(fn ($t) => isset($seciliIdler[$t->id]))->count();
        @endphp
        <x-filament::section icon="heroicon-o-bolt" icon-color="primary">
            <x-slot name="heading">Hızlı Kurulum</x-slot>
            <x-slot name="description">Analize eklenen: {{ count($secilenler) }} madde · seçiminiz bitince "Devam Et" ile tercihlere geçin</x-slot>

            <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1rem;align-items:center">
                <span style="font-size:.8rem;color:rgb(107 114 128)">Yöntem:</span>
                <x-filament::badge :color="$yontem === 'fine_kinney' ? 'warning' : 'info'">{{ config('isg.risk_yontemleri.'.$yontem, $yontem) }}</x-filament::badge>
                <span style="font-size:.78rem;color:rgb(107 114 128)">Maddeler bu yönteme göre puanlanarak eklenir.</span>
            </div>

            {{-- 1 · Genel riskler --}}
            <div style="{{ $kutu }};padding:1rem;margin-bottom:1rem">
                <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between">
                    <div style="min-width:220px;flex:1">
                        <div style="font-weight:700">1 · Ortak genel riskler</div>
                        <div style="font-size:.8rem;color:rgb(107 114 128)">Genel işyeri, acil durum, eğitim/yetkilendirme, elektrik ve ortak makine güvenliği — her işyerinde bulunması gereken maddeler.</div>
                    </div>
                    @if ($genelMaddeler->isEmpty())
                        <x-filament::badge color="gray">Kütüphanede genel madde bulunamadı</x-filament::badge>
                    @elseif ($genelEklenen >= $genelMaddeler->count())
                        <x-filament::badge color="success" icon="heroicon-o-check">{{ $genelMaddeler->count() }} genel risk eklendi</x-filament::badge>
                    @else
                        <x-filament::button size="lg" icon="heroicon-o-plus-circle" wire:click="genelRiskleriAktar" wire:loading.attr="disabled">
                            {{ $genelMaddeler->count() - $genelEklenen }} Ortak Genel Riski Analize Ekle
                        </x-filament::button>
                    @endif
                </div>
                @if ($genelMaddeler->isNotEmpty())
                    <details style="margin-top:.6rem">
                        <summary style="cursor:pointer;font-size:.8rem;color:{{ $mor }}">Eklenecek maddeleri göster ({{ $genelMaddeler->count() }})</summary>
                        <ol style="margin:.5rem 0 0;padding-left:1.25rem;font-size:.8rem;max-height:260px;overflow:auto;display:flex;flex-direction:column;gap:.2rem">
                            @foreach ($genelMaddeler as $t)
                                <li @style(['color:rgb(107 114 128)' => isset($seciliIdler[$t->id])])>{{ \Illuminate\Support\Str::limit($t->tehlike, 140) }}@if (isset($seciliIdler[$t->id])) ✓@endif</li>
                            @endforeach
                        </ol>
                    </details>
                @endif
            </div>

            {{-- 2 · Ekipman / proses ızgarası --}}
            <div style="{{ $kutu }};padding:1rem">
                <div style="font-weight:700">2 · Tesisteki ekipman ve prosesler</div>
                <div style="font-size:.8rem;color:rgb(107 114 128);margin-bottom:.75rem">Bulunanları işaretleyin; hepsinin risk maddeleri tek seferde eklenir.</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,190px),1fr));gap:.6rem">
                    @foreach (collect($hg['ekipmanlar'])->reject(fn ($e) => $e['diger'] ?? false) as $ek => $e)
                        @include('filament.pages.partials.hizli-ekipman-kutu')
                    @endforeach
                </div>
                @php $digerler = collect($hg['ekipmanlar'])->filter(fn ($e) => $e['diger'] ?? false); @endphp
                @if ($digerler->isNotEmpty())
                    {{-- Manuel listedeki diğer ekipman klasörleri (config'te kutusu olmayanlar) --}}
                    <details x-data="{ ara: '' }" @if (collect($hizliEkipmanSecim)->contains(fn ($k) => str_starts_with($k, 'kat_'))) open @endif style="margin-top:.8rem">
                        <summary style="cursor:pointer;font-size:.85rem;font-weight:600">Kütüphanedeki diğer ekipman ve prosesler ({{ $digerler->count() }})</summary>
                        <input type="search" x-model="ara" placeholder="Ekipman ara… (ör. vinç, kaynak, konveyör)"
                            style="margin:.6rem 0;width:100%;max-width:360px;padding:.4rem .6rem;border:1px solid rgb(107 114 128 / .35);border-radius:.45rem;background:transparent;font-size:.82rem">
                        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,190px),1fr));gap:.6rem">
                            @foreach ($digerler as $ek => $e)
                                <div wire:key="hizli-sar-{{ $ek }}" x-show="! ara || @js(mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $e['ad']))).includes(ara.toLocaleLowerCase('tr'))">
                                    @include('filament.pages.partials.hizli-ekipman-kutu')
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
                <div style="margin-top:.9rem;display:flex;flex-wrap:wrap;gap:.75rem;align-items:center">
                    <x-filament::button icon="heroicon-o-table-cells" wire:click="ekipmanRiskleriAktar" wire:loading.attr="disabled" :disabled="count($hizliEkipmanSecim) === 0">
                        Seçilen Ekipmanların Risklerini Tabloya Ekle @if (count($hizliEkipmanSecim)) ({{ count($hizliEkipmanSecim) }}) @endif
                    </x-filament::button>
                </div>
            </div>

            {{-- 3 · Kütüphanede olmayan ekipman — yapay zekâ --}}
            <div style="{{ $kutu }};padding:1rem;margin-top:1rem;display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between">
                <div style="min-width:220px;flex:1">
                    <div style="font-weight:700">3 · Listede olmayan ekipman veya proses</div>
                    <div style="font-size:.8rem;color:rgb(107 114 128)">Adını yazın, yapay zekâ teknik risk maddelerini önersin; beğendiklerinizi seçip tabloya ekleyin.</div>
                </div>
                @include('filament.pages.partials.ai-ekipman-risk')
            </div>
        </x-filament::section>
    @endif

    @if ($adim === 3 && $yontemSecim === 'manuel')
        <x-filament::section icon="heroicon-o-book-open" icon-color="primary">
            <x-slot name="heading">Manuel Risk Seçimi</x-slot>
            <x-slot name="description">Risk Kütüphanesinden seçim yapın — seçilenler: {{ count($secilenler) }}</x-slot>

            <div style="display:flex;justify-content:flex-end;margin-bottom:.75rem">
                @include('filament.pages.partials.ai-ekipman-risk')
            </div>

            @php $seciliTehlikeler = array_flip(array_filter(array_column($secilenler, 'tehlike_id'))); @endphp
            <div style="display:flex;flex-direction:column;gap:.5rem">
                @foreach ($this->kategoriler as $kat)
                    @php
                        $acik = in_array($kat->id, $acikKategoriler, true);
                        // Kapalıyken de görünsün: bu klasörden kaç madde eklendi.
                        $toplam = $kat->tehlikeler->count();
                        $eklenen = $kat->tehlikeler->filter(fn ($t) => isset($seciliTehlikeler[$t->id]))->count();
                        // Klasör başlığı rengi: grup türüne göre (Genel eğitim / acil, Şantiye, Atölye, Ekipman, diğer).
                        $renk = match (true) {
                            $kat->id === -1 => '22 163 74',
                            $kat->id === -2 => '220 38 38',
                            str_starts_with($kat->ad, 'Şantiye') => '217 119 6',
                            str_starts_with($kat->ad, 'Atölye') => '37 99 235',
                            str_starts_with($kat->ad, 'Ekipman') => '124 58 237',
                            default => '13 148 136',
                        };
                    @endphp
                    <div style="{{ $kutu }};overflow:hidden;border-left:4px solid rgb({{ $renk }})">
                        <div style="display:flex;align-items:center;justify-content:space-between;padding:.75rem 1rem;background:rgb({{ $renk }} / .14)">
                            <button type="button" wire:click="kategoriToggle({{ $kat->id }})"
                                style="display:flex;align-items:center;gap:.5rem;background:none;border:none;cursor:pointer;font-weight:700;color:rgb({{ $renk }})">
                                <span>{{ $acik ? '▾' : '▸' }}</span> {{ $kat->ad }}
                                <x-filament::badge :color="$eklenen === 0 ? 'gray' : ($eklenen === $toplam ? 'success' : 'warning')">
                                    {{ $eklenen > 0 ? "{$eklenen} / {$toplam} eklendi" : $toplam }}
                                </x-filament::badge>
                            </button>
                            @if ($toplam > 0 && $eklenen === $toplam)
                                <x-filament::button size="xs" color="success" disabled>Tümü eklendi ✓</x-filament::button>
                            @else
                                <x-filament::button size="xs" color="gray" wire:click="kategoriTumunuEkle({{ $kat->id }})">Tümünü ekle</x-filament::button>
                            @endif
                        </div>
                        @if ($acik)
                            <div style="display:flex;flex-direction:column">
                                @foreach ($kat->tehlikeler as $t)
                                    @php $ekli = $this->tehlikeSecili($t->id); @endphp
                                    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;padding:.6rem 1rem;border-top:1px solid rgb(107 114 128 / .18)">
                                        <div style="font-size:.85rem">
                                            <div style="font-weight:600">{{ $t->tehlike }}</div>
                                            <div class="mehse-soluk-metin">{{ $t->bolum }} · {{ $t->faaliyet }}</div>
                                        </div>
                                        <x-filament::button size="xs" :color="$ekli ? 'success' : 'primary'" :disabled="$ekli"
                                            wire:click="tehlikeEkle({{ $t->id }})" style="flex-shrink:0">
                                            {{ $ekli ? 'Eklendi ✓' : '+ Ekle' }}
                                        </x-filament::button>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            <div style="margin-top:1rem">
                <x-filament::button color="gray" icon="heroicon-o-plus" wire:click="bosMaddeEkle">Elle boş madde ekle</x-filament::button>
            </div>
        </x-filament::section>
    @endif

    {{-- ==================== ADIM 3 — YAPAY ZEKA ======================== --}}
    @if ($adim === 3 && $yontemSecim === 'ai')
        <x-filament::section>
            <x-slot name="heading">
                <span style="display:flex;align-items:center;gap:.5rem">
                    <x-filament::icon icon="heroicon-o-sparkles" style="width:1.25rem;height:1.25rem;color:{{ $mor }}"/>
                    Yapay Zeka ile Risk Ekleme
                </span>
            </x-slot>
            <x-slot name="description">İşyerinize özgü sorular → mevzuat referanslı risk maddeleri (kural tabanlı)</x-slot>

            {{-- Sohbet başlık şeridi --}}
            <div style="background:{{ $grad }};color:#fff;border-radius:.6rem;padding:.75rem 1rem;display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap">
                <div>
                    <div style="font-weight:700">AI İSG Uzmanı — Kural Tabanlı Motor</div>
                    <div style="font-size:.8rem;opacity:.9">Önce birkaç soru sorulur, sonra işyerinize özel risk önerileri üretilir.</div>
                </div>
                @if ($aiAsama === 'sohbet')
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                        <span style="background:rgb(255 255 255 / .2);padding:.2rem .55rem;border-radius:9999px;font-size:.75rem">Soru {{ $this->aiIlerleme() }}</span>
                        <span style="background:rgb(255 255 255 / .2);padding:.2rem .55rem;border-radius:9999px;font-size:.75rem">✨ {{ $this->aiTetiklenenSayisi() }} aday risk</span>
                    </div>
                @endif
            </div>

            {{-- Başlangıç --}}
            @if ($aiAsama === 'baslangic')
                <div style="text-align:center;padding:1.75rem 1rem;border:1px dashed rgb(37 99 235 / .5);border-radius:.75rem;margin-top:1rem">
                    <div style="font-size:1.5rem">✨</div>
                    <div style="font-weight:700;margin-top:.35rem">AI ile Risk Değerlendirmesi Başlat</div>
                    <p style="font-size:.85rem;color:rgb(107 114 128);max-width:36rem;margin:.5rem auto">
                        Yangın, acil durum, ilk yardım, genel bina, aydınlatma ve elektrik gibi her işyerinde zorunlu
                        ortak riskler soru sorulmadan eklenir. Ardından işyerinde kullanılan ekipmanları seçersiniz;
                        son olarak yalnız firmanın NACE koduna / sektörüne özgü sorular sorulur.
                    </p>
                    <x-filament::button icon="heroicon-o-chat-bubble-left-right" wire:click="aiBaslat">Sohbeti Başlat</x-filament::button>
                </div>
            @endif

            {{-- 1. Aşama — Ana Sektör --}}
            @if ($aiAsama === 'sektor')
                <div style="margin-top:1rem">
                    <div style="background:{{ $grad }};color:#fff;border-radius:.5rem;padding:.5rem .85rem;font-weight:600">1. Aşama — Ana Sektör Seç</div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.75rem;margin-top:.75rem">
                        @foreach ($sektorler as $anahtar => $s)
                            @php $sec = $aiSektor === $anahtar; @endphp
                            <button type="button" wire:click="aiSektorSec('{{ $anahtar }}')"
                                style="text-align:left;padding:.85rem;border-radius:.6rem;cursor:pointer;
                                    border:2px solid {{ $sec ? $mor : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $sec ? 'rgb(37 99 235 / .08)' : 'transparent' }}">
                                <div style="display:flex;align-items:center;gap:.5rem;font-weight:600">
                                    <x-filament::icon :icon="$s['ikon']" style="width:1.1rem;height:1.1rem"/>
                                    {{ $s['ad'] }}
                                </div>
                                <div style="font-size:.78rem;color:rgb(107 114 128);margin-top:.25rem">{{ $s['aciklama'] }}</div>
                            </button>
                        @endforeach
                    </div>
                    @if ($aiSektor)
                        @php $sektorSablonlari = $this->aiSektorSablonlari(); @endphp
                        @if ($sektorSablonlari->isNotEmpty())
                            <div style="{{ $kutu }};border-color:{{ $mor }};padding:.75rem;margin-top:1rem;background:rgb(37 99 235 / .06)">
                                <div style="font-size:.85rem;font-weight:600">
                                    ⚡ Bu sektör için {{ $sektorSablonlari->count() }} kayıtlı şablonunuz var — sohbete girmeden direkt kullanabilirsiniz:
                                </div>
                                <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.5rem">
                                    @foreach ($sektorSablonlari as $s)
                                        <x-filament::button size="xs" color="gray" icon="heroicon-o-bolt"
                                            wire:click="aiSablonKullan({{ $s->id }})">
                                            {{ $s->ad }} ({{ $s->maddeSayisi() }})
                                        </x-filament::button>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endif

                    <div style="display:flex;justify-content:flex-end;margin-top:1rem">
                        <x-filament::button icon="heroicon-o-chevron-right" icon-position="after"
                            wire:click="aiSektorOnayla" :disabled="! $aiSektor">İleri</x-filament::button>
                    </div>
                </div>
            @endif

            {{-- 2. Aşama — Alt Kategori --}}
            @if ($aiAsama === 'altkategori')
                <div style="margin-top:1rem">
                    <div style="background:{{ $grad }};color:#fff;border-radius:.5rem;padding:.5rem .85rem;font-weight:600">2. Aşama — Alt Kategori Seç</div>
                    <div style="font-size:.82rem;color:rgb(107 114 128);margin:.5rem 0">
                        {{ $this->aiSektorEtiketi() }} — {{ count($aiAltKategoriler) }} alt kategori seçildi (boş bırakılabilir)
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                        @foreach (($sektorler[$aiSektor]['alt_kategoriler'] ?? []) as $ai => $ak)
                            @php $sec = in_array($ak, $aiAltKategoriler, true); @endphp
                            <button type="button" wire:click="aiAltKategoriToggle({{ $ai }})"
                                style="padding:.35rem .7rem;border-radius:9999px;cursor:pointer;font-size:.8rem;
                                    border:1px solid {{ $sec ? $mor : 'rgb(107 114 128 / .4)' }};
                                    background:{{ $sec ? 'rgb(37 99 235 / .12)' : 'transparent' }}">
                                {{ $sec ? '✓ ' : '' }}{{ $ak }}
                            </button>
                        @endforeach
                    </div>
                    <div style="display:flex;justify-content:space-between;margin-top:1rem">
                        <x-filament::button color="gray" wire:click="$set('aiAsama','sektor')">← Geri</x-filament::button>
                        <x-filament::button icon="heroicon-o-check" wire:click="aiAltKategoriOnayla">Onayla ve Ekipmanlara Geç</x-filament::button>
                    </div>
                </div>
            @endif

            {{-- Zorunlu ortak riskler bilgisi (soru sorulmadan eklendi) --}}
            @if ($aiOrtakEklenen && in_array($aiAsama, ['sektor', 'altkategori', 'ekipman', 'sohbet', 'sonuc'], true))
                <div style="margin-top:.75rem;font-size:.8rem;padding:.45rem .7rem;border-radius:.5rem;background:rgb(34 197 94 / .08);border:1px solid rgb(34 197 94 / .3)">
                    ✅ Her işyerinde zorunlu <strong>{{ $aiOrtakEklenen }} ortak risk</strong> (yangın, acil durum, ilk yardım, genel bina, aydınlatma, elektrik, eğitim, sağlık gözetimi, KKD) soru sorulmadan analize eklendi · analizde toplam {{ count($secilenler) }} madde
                </div>
            @endif

            {{-- Ekipman ve Prosesler — NACE'ye göre öne çıkanlar + önce kütüphane, yoksa AI --}}
            @if ($aiAsama === 'ekipman')
                @php $ak = $this->aiEkipmanKutulari; @endphp
                <div style="margin-top:1rem">
                    <div style="background:{{ $grad }};color:#fff;border-radius:.5rem;padding:.5rem .85rem;font-weight:600">İşyerinde Kullanılan Ekipman ve Prosesler</div>
                    @if ($aiSektorOtomatik)
                        <div style="margin-top:.6rem;display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;font-size:.8rem;padding:.45rem .7rem;border-radius:.5rem;background:rgb(37 99 235 / .07);border:1px solid rgb(37 99 235 / .25)">
                            <span>🏷 Sektör firmanın NACE kodundan ({{ $this->firma?->nace_kodu }}) belirlendi: <strong>{{ $this->aiSektorEtiketi() }}</strong></span>
                            <button type="button" wire:click="aiSektorDegistir" style="background:none;border:none;color:rgb(37 99 235);text-decoration:underline;cursor:pointer;font-size:.78rem">Sektörü değiştir</button>
                        </div>
                    @endif
                    <div style="font-size:.82rem;color:rgb(107 114 128);margin:.6rem 0">
                        İşyerinde bulunanları işaretleyin — her birinin kütüphanedeki hazır riskleri (puanlarıyla) doğrudan analize eklenir.
                    </div>

                    @if ($ak['one_cikan'])
                        <div style="font-size:.8rem;font-weight:600;margin-bottom:.4rem">Bu sektörde sık kullanılanlar</div>
                        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,190px),1fr));gap:.6rem">
                            @foreach ($ak['one_cikan'] as $ek => $e)
                                @include('filament.pages.partials.hizli-ekipman-kutu')
                            @endforeach
                        </div>
                    @endif

                    @if ($ak['diger'])
                        <details x-data="{ ara: '' }" @if (collect($hizliEkipmanSecim)->contains(fn ($k) => str_starts_with($k, 'kat_')) || ! $ak['one_cikan']) open @endif style="margin-top:.8rem">
                            <summary style="cursor:pointer;font-size:.85rem;font-weight:600">Kütüphanedeki diğer ekipman ve prosesler ({{ count($ak['diger']) }}) — ara ve çoklu seç</summary>
                            <input type="search" x-model="ara" placeholder="Ekipman ara… (ör. vinç, kaynak, konveyör)"
                                style="margin:.6rem 0;width:100%;max-width:360px;padding:.4rem .6rem;border:1px solid rgb(107 114 128 / .35);border-radius:.45rem;background:transparent;font-size:.82rem">
                            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,190px),1fr));gap:.6rem;max-height:22rem;overflow:auto">
                                @foreach ($ak['diger'] as $ek => $e)
                                    <div wire:key="ai-ek-{{ $ek }}" x-show="! ara || @js(mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $e['ad']))).includes(ara.toLocaleLowerCase('tr'))">
                                        @include('filament.pages.partials.hizli-ekipman-kutu')
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif

                    {{-- Listede olmayan ekipman / özel iş: önce kütüphane, yoksa yapay zekâ --}}
                    <div style="{{ $kutu }};padding:.85rem;margin-top:1rem">
                        <div style="font-weight:600;font-size:.88rem">Listede Olmayan Ekipman / Özel İş Ekle</div>
                        <div style="font-size:.78rem;color:rgb(107 114 128);margin:.2rem 0 .6rem">
                            Önce kütüphanede aranır (kota harcanmaz); bulunamazsa yapay zekâ firmanın NACE kodu ve tehlike sınıfıyla
                            puanlı maddeler üretir, analize ekler ve "Özel Ekipman" olarak kütüphaneye kaydeder.
                        </div>
                        <form wire:submit="aiOzelEkipmanEkle" style="display:flex;flex-wrap:wrap;gap:.6rem;align-items:flex-start">
                            <div style="flex:1;min-width:220px">
                                <x-filament::input.wrapper :valid="! $errors->has('aiEkipmanAdi')">
                                    <x-filament::input type="text" wire:model="aiEkipmanAdi" placeholder="Örn. Ultrasonik kaynak makinesi, Kumlama kabini, Şerit testere" maxlength="120" />
                                </x-filament::input.wrapper>
                                @error('aiEkipmanAdi') <div style="color:var(--mt-tehlike-koyu, #b91c1c);font-size:.78rem;margin-top:.25rem">{{ $message }}</div> @enderror
                            </div>
                            <x-filament::button type="submit" icon="heroicon-o-plus" wire:loading.attr="disabled" wire:target="aiOzelEkipmanEkle">Ekle</x-filament::button>
                        </form>
                        <div wire:loading.flex wire:target="aiOzelEkipmanEkle" style="align-items:center;gap:.5rem;margin-top:.6rem;font-size:.8rem;color:rgb(107 114 128)">
                            <x-filament::loading-indicator style="width:1.1rem;height:1.1rem" />
                            Kütüphanede aranıyor; yoksa yapay zekâ maddeleri hazırlıyor… (10-30 sn)
                        </div>
                        @if ($aiOzelSonuc)
                            <div wire:loading.remove wire:target="aiOzelEkipmanEkle" style="margin-top:.6rem;font-size:.82rem">{{ $aiOzelSonuc }}</div>
                        @elseif ($aiEkipmanHata)
                            <div wire:loading.remove wire:target="aiOzelEkipmanEkle" style="margin-top:.6rem;font-size:.82rem;color:var(--mt-uyari, #b45309)">{{ $aiEkipmanHata }}</div>
                        @endif
                    </div>

                    <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:.5rem;margin-top:1rem">
                        <x-filament::button color="gray" wire:click="$set('aiAsama', '{{ $aiSektorOtomatik ? 'baslangic' : 'altkategori' }}')">← Geri</x-filament::button>
                        <x-filament::button icon="heroicon-o-chevron-right" icon-position="after" wire:click="aiEkipmanAdiminiTamamla" wire:loading.attr="disabled">
                            @if (count($hizliEkipmanSecim))
                                Seçilen {{ count($hizliEkipmanSecim) }} Ekipmanın Risklerini Ekle ve Sorulara Geç
                            @else
                                Sektöre Özel Sorulara Geç
                            @endif
                        </x-filament::button>
                    </div>
                </div>
            @endif

            {{-- Sohbet — Sorular --}}
            @if ($aiAsama === 'sohbet')
                @php $siradaki = $this->aiSiradakiSoru(); @endphp
                <div style="margin-top:.75rem;display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;font-size:.8rem;padding:.45rem .7rem;border-radius:.5rem;background:rgb(37 99 235 / .07);border:1px solid rgb(37 99 235 / .25)">
                    <span>🏷 {{ $aiSektorOtomatik ? 'NACE kodundan ('.$this->firma?->nace_kodu.') belirlenen sektör' : 'Sektör' }}: <strong>{{ $this->aiSektorEtiketi() }}</strong> — yalnız bu işyerine özgü sorular soruluyor</span>
                    <button type="button" wire:click="$set('aiAsama', 'ekipman')" style="background:none;border:none;color:rgb(37 99 235);text-decoration:underline;cursor:pointer;font-size:.78rem">← Ekipmanlara dön</button>
                    @if ($aiSektorOtomatik)
                        <button type="button" wire:click="aiSektorDegistir" style="background:none;border:none;color:rgb(37 99 235);text-decoration:underline;cursor:pointer;font-size:.78rem">Sektörü değiştir</button>
                    @endif
                </div>
                <div style="margin-top:1rem;display:flex;flex-direction:column;gap:.6rem;max-height:22rem;overflow-y:auto;padding-right:.25rem">
                    @foreach ($sorular as $s)
                        @php
                            $cevap = $aiCevaplar[$s['anahtar']] ?? null;
                            $atlandi = in_array($s['anahtar'], $aiAtlananlar, true);
                        @endphp
                        @if ($cevap !== null || $atlandi)
                            <div style="align-self:flex-start;max-width:80%;background:rgb(107 114 128 / .12);padding:.5rem .75rem;border-radius:.75rem;font-size:.85rem">{{ $s['soru'] }}</div>
                            <div style="align-self:flex-end;max-width:80%;background:{{ $mor }};color:#fff;padding:.5rem .75rem;border-radius:.75rem;font-size:.85rem">
                                @if ($atlandi) [ATLANDI]
                                @else
                                    @php
                                        $degerler = (array) $cevap;
                                        $etiketler = collect($s['secenekler'])->whereIn('deger', $degerler)->pluck('etiket')->implode(', ');
                                    @endphp
                                    {{ $etiketler }}
                                @endif
                            </div>
                        @endif
                    @endforeach
                </div>

                @if ($siradaki)
                    <div style="{{ $kutu }};padding:.85rem;margin-top:.75rem">
                        <div style="font-weight:600">{{ $siradaki['soru'] }}</div>
                        <div style="font-size:.78rem;color:rgb(107 114 128);font-style:italic;margin:.4rem 0 .6rem">{{ $siradaki['ipucu'] }}</div>

                        @php $coklu = $siradaki['tip'] === 'coklu'; @endphp
                        <div style="display:flex;flex-direction:column;gap:.4rem">
                            @foreach ($siradaki['secenekler'] as $sec)
                                @php $isaretli = $coklu && in_array($sec['deger'], $aiGecici, true); @endphp
                                <button type="button"
                                    wire:click="aiCevapla('{{ $siradaki['anahtar'] }}', '{{ $sec['deger'] }}', {{ $coklu ? 'true' : 'false' }})"
                                    style="text-align:left;padding:.55rem .75rem;border-radius:.5rem;cursor:pointer;font-size:.85rem;
                                        border:1px solid {{ $isaretli ? $mor : 'rgb(107 114 128 / .35)' }};
                                        background:{{ $isaretli ? 'rgb(37 99 235 / .1)' : 'transparent' }}">
                                    {{ $coklu ? ($isaretli ? '☑ ' : '☐ ') : '○ ' }}{{ $sec['etiket'] }}
                                </button>
                            @endforeach
                        </div>

                        <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-top:.75rem">
                            <x-filament::button size="sm" color="gray" wire:click="aiOncekiSoru"
                                :disabled="empty($aiCevaplar) && empty($aiAtlananlar)">← Önceki Soru</x-filament::button>
                            <div style="display:flex;gap:.5rem">
                                @if ($coklu)
                                    <x-filament::button size="sm" icon="heroicon-o-paper-airplane"
                                        wire:click="aiCokluGonder('{{ $siradaki['anahtar'] }}')" :disabled="empty($aiGecici)">Cevabı Gönder</x-filament::button>
                                @endif
                                <x-filament::button size="sm" color="gray" wire:click="aiSoruAtla('{{ $siradaki['anahtar'] }}')">Atla »</x-filament::button>
                            </div>
                        </div>
                    </div>
                @else
                    <div style="margin-top:1rem;text-align:center">
                        <x-filament::button icon="heroicon-o-sparkles" wire:click="aiAdaylariUret">Risk adaylarını üret</x-filament::button>
                    </div>
                @endif
            @endif

            {{-- Sonuç — Aday riskler --}}
            @if ($aiAsama === 'sonuc')
                <div style="margin-top:1rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem">
                    <div style="font-weight:600">{{ count($aiAdaylar) }} aday risk — seçili: {{ count($aiSecilenAdaylar) }}</div>
                    <div style="display:flex;gap:.5rem">
                        <x-filament::button size="xs" color="gray" wire:click="aiTumAdaylar(true)">Tümünü Seç</x-filament::button>
                        <x-filament::button size="xs" color="gray" wire:click="aiTumAdaylar(false)">Tümünü Kaldır</x-filament::button>
                    </div>
                </div>
                <div style="margin-top:.6rem;display:flex;flex-direction:column;gap:.4rem;max-height:24rem;overflow-y:auto;padding-right:.25rem">
                    @foreach ($aiAdaylar as $aday)
                        @php $sec = in_array($aday['anahtar'], $aiSecilenAdaylar, true); @endphp
                        <button type="button" wire:click="aiAdayToggle('{{ $aday['anahtar'] }}')"
                            style="text-align:left;padding:.6rem .75rem;border-radius:.5rem;cursor:pointer;
                                border:1px solid {{ $sec ? $mor : 'rgb(107 114 128 / .3)' }};
                                background:{{ $sec ? 'rgb(37 99 235 / .08)' : 'transparent' }}">
                            <div style="font-weight:600;font-size:.85rem">{{ $sec ? '☑ ' : '☐ ' }}{{ $aday['tehlike'] }}</div>
                            <div style="font-size:.78rem;color:rgb(107 114 128)">
                                {{ $aday['risk'] }}
                                @if ($aday['mevzuat']) · <em>{{ $aday['mevzuat'] }}</em> @endif
                                @if (in_array($aday['kaynak'], ['ai', 'llm'], true))
                                    · <span style="color:{{ $mor }}">{{ $aday['kaynak'] === 'llm' ? 'Gemini önerisi' : 'öneri' }} O/Ş {{ $aday['olasilik'] }}/{{ $aday['siddet'] }}</span>
                                @endif
                            </div>
                        </button>
                    @endforeach
                </div>
                <div style="display:flex;justify-content:space-between;margin-top:1rem">
                    <x-filament::button color="gray" wire:click="$set('aiAsama','sohbet')">← Sorulara dön</x-filament::button>
                    <x-filament::button icon="heroicon-o-plus" wire:click="aiAdaylariEkle" :disabled="empty($aiSecilenAdaylar)">
                        Seçili {{ count($aiSecilenAdaylar) }} riski ekle
                    </x-filament::button>
                </div>
            @endif
        </x-filament::section>
    @endif

    {{-- ==================== ADIM 3 — ŞABLONLAR ========================= --}}
    @if ($adim === 3 && $yontemSecim === 'kayitli')
        <x-filament::section icon="heroicon-o-folder-open" icon-color="primary">
            <x-slot name="heading">Kayıtlı Risklerimden Seç</x-slot>
            <x-slot name="description">Daha önce hazırladığınız risk değerlendirmelerinden madde seçip bu analize ekleyin — eklenen: {{ count($secilenler) }}</x-slot>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.75rem;margin-bottom:1rem">
                <div>
                    <label style="font-size:.8rem;font-weight:600">Kaynak Risk Değerlendirmesi Seçin</label>
                    <select wire:model.live="kayitliKaynakRdId"
                        style="margin-top:.3rem;width:100%;padding:.5rem .7rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem">
                        <option value="">— Geçmiş değerlendirme seçin —</option>
                        @foreach ($this->kayitliDegerlendirmeler as $krd)
                            <option value="{{ $krd->id }}">{{ $krd->firma?->secimEtiketi() ?? $krd->firma_unvan }} — {{ $krd->belge_no }} ({{ $krd->maddeler_count }} madde)</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="font-size:.8rem;font-weight:600">Maddelerde Ara</label>
                    <input type="search" wire:model.live.debounce.300ms="kayitliArama" placeholder="Bölüm, tehlike veya önlem ara…"
                        style="margin-top:.3rem;width:100%;padding:.5rem .7rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem">
                </div>
            </div>

            @if ($this->kayitliKaynakRdId)
                @php $kMaddeler = $this->kayitliKaynakMaddeler; @endphp
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.6rem;flex-wrap:wrap;gap:.5rem">
                    <span style="font-size:.82rem;font-weight:600">{{ $kMaddeler->count() }} madde listeleniyor</span>
                    @if ($kMaddeler->isNotEmpty())
                        <x-filament::button size="xs" icon="heroicon-o-plus-circle" wire:click="kayitliTumunuEkle">
                            Listelenen Tüm Maddeleri Ekle ({{ $kMaddeler->count() }})
                        </x-filament::button>
                    @endif
                </div>
                <div style="display:flex;flex-direction:column;gap:.4rem;max-height:26rem;overflow-y:auto;padding-right:.25rem">
                    @forelse ($kMaddeler as $km)
                        <div style="{{ $kutu }};padding:.6rem .85rem;display:flex;justify-content:space-between;align-items:flex-start;gap:.75rem">
                            <div style="font-size:.82rem">
                                <div style="font-weight:600">{{ $km->tehlike }}</div>
                                <div class="mehse-soluk">{{ collect([$km->bolum, $km->faaliyet, $km->risk])->filter()->implode(' · ') }}</div>
                            </div>
                            <x-filament::button size="xs" wire:click="kayitliMaddeEkle({{ $km->id }})">+ Ekle</x-filament::button>
                        </div>
                    @empty
                        <p class="mehse-soluk">Eşleşen madde bulunamadı.</p>
                    @endforelse
                </div>
            @else
                <p class="mehse-soluk">Yukarıdan daha önce hazırladığınız bir risk değerlendirmesini seçin.</p>
            @endif
        </x-filament::section>
    @endif

    @if ($adim === 3 && $yontemSecim === 'saha')
        <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
            <x-slot name="heading">Saha Denetimi & Bulgulardan Risk Aktar</x-slot>
            <x-slot name="description">{{ $this->firma?->unvan }} işyerindeki saha bulgularını doğrudan risk değerlendirmesine madde olarak aktarın — eklenen: {{ count($secilenler) }}</x-slot>

            @php $sahaAdaylar = $this->sahaRiskAdaylari; @endphp
            @if ($sahaAdaylar->isEmpty())
                <div style="{{ $kutu }};padding:1rem;font-size:.85rem;color:rgb(107 114 128)">
                    Bu işyerinde henüz kayıtlı saha bulgusu bulunamadı. Saha ziyaretlerinizde tespit ettiğiniz bulgular burada otomatik listelenir.
                </div>
            @else
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.6rem;flex-wrap:wrap;gap:.5rem">
                    <span style="font-size:.82rem;font-weight:600">{{ $sahaAdaylar->count() }} saha bulgusu bulundu</span>
                    <x-filament::button size="xs" icon="heroicon-o-plus-circle" wire:click="sahaTumunuEkle">
                        Tüm Saha Bulgularını Risklere Ekle ({{ $sahaAdaylar->count() }})
                    </x-filament::button>
                </div>
                <div style="display:flex;flex-direction:column;gap:.45rem;max-height:26rem;overflow-y:auto;padding-right:.25rem">
                    @foreach ($sahaAdaylar as $sa)
                        <div style="{{ $kutu }};padding:.65rem .9rem;display:flex;justify-content:space-between;align-items:flex-start;gap:.75rem">
                            <div style="font-size:.82rem">
                                <span style="font-size:.7rem;font-weight:700;color:{{ $mor }}">{{ $sa['kaynak_etiket'] }} · {{ $sa['bolum'] }}</span>
                                <div style="font-weight:600;margin-top:.15rem">{{ $sa['tehlike'] }}</div>
                                <div class="mehse-soluk">Öneri: {{ $sa['oneri'] }}</div>
                            </div>
                            <x-filament::button size="xs" wire:click="sahaAdayEkle('{{ $sa['id'] }}')">+ Ekle</x-filament::button>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>
    @endif

    @if ($adim === 3 && $yontemSecim === 'sablon')
        <x-filament::section icon="heroicon-o-rectangle-stack" icon-color="primary">
            <x-slot name="heading">Şablonlar & Paylaşılanlar</x-slot>
            <x-slot name="description">Sektöre göre kaydettiğiniz risk setleri — tıklayın, tabloya toplu eklensin</x-slot>

            <div style="max-width:20rem;margin-bottom:1rem">
                <label style="font-weight:600;font-size:.85rem">Analiz yöntemi</label>
                <div style="margin-top:.35rem"><x-filament::badge color="gray">{{ config('isg.risk_yontemleri.'.$yontem) }}</x-filament::badge></div>
                <p style="margin-top:.3rem;font-size:.75rem;color:rgb(107 114 128)">Yöntem adım 1'de seçildi; burada değiştirilemez.</p>
                <p style="margin-top:.3rem;font-size:.75rem;color:rgb(107 114 128)">
                    Sadece seçili yönteme ait şablonlar listelenir.
                </p>
            </div>

            @php $gruplar = $this->sablonlar(); @endphp
            @if ($gruplar->isEmpty())
                <div style="{{ $kutu }};padding:1rem;font-size:.85rem;color:rgb(107 114 128)">
                    Henüz şablon yok. <strong>Manuel</strong> veya <strong>Yapay Zeka</strong> ile risk seti
                    oluşturup Adım 6'da <em>"Sektör şablonu olarak kaydet"</em> ile buraya ekleyebilirsiniz.
                </div>
            @else
                <div style="display:flex;flex-direction:column;gap:1rem">
                    @foreach ($gruplar as $sektorAd => $liste)
                        <div>
                            <div style="font-weight:700;font-size:.9rem;margin-bottom:.4rem">🏭 {{ $sektorAd }}</div>
                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.6rem">
                                @foreach ($liste as $s)
                                    <div style="{{ $kutu }};padding:.75rem;display:flex;flex-direction:column;gap:.4rem">
                                        <div style="font-weight:600;font-size:.88rem">{{ $s->ad }}</div>
                                        <div class="mehse-soluk">
                                            {{ $s->maddeSayisi() }} madde · {{ config('isg.risk_yontemleri.'.$s->yontem) }}
                                            @if ($s->kullanim_sayisi) · {{ $s->kullanim_sayisi }}× kullanıldı @endif
                                            @if ($s->paylasildi) · paylaşılan @endif
                                        </div>
                                        <x-filament::button size="xs" icon="heroicon-o-plus" wire:click="sablonUygula({{ $s->id }})">
                                            Bu şablonu uygula
                                        </x-filament::button>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>
    @endif

    @if ($adim === 3 && $yontemSecim === 'excel')
        <x-filament::section icon="heroicon-o-arrow-up-tray" icon-color="primary">
            <x-slot name="heading">Risk Değerlendirmenizden Yükleyin</x-slot>
            <x-slot name="description">
                Kendi Excel dosyanızı olduğu gibi yükleyin — sütun adlarınız ve sıralamanız önemli değil,
                başlık satırı otomatik bulunur.
            </x-slot>

            @if (empty($excelAdaylar))
                <div style="display:flex;flex-direction:column;gap:.75rem;max-width:28rem">
                    <input type="file" wire:model="excelDosya" accept=".xlsx,.xls,.csv"
                        style="padding:.5rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.85rem">
                    @error('excelDosya') <span style="color:var(--mt-tehlike-koyu, #b91c1c);font-size:.8rem">{{ $message }}</span> @enderror
                    <div wire:loading wire:target="excelDosya" style="font-size:.8rem;color:rgb(107 114 128)">Yükleniyor…</div>
                    <x-filament::button icon="heroicon-o-magnifying-glass" wire:click="excelIceAktar" :disabled="! $excelDosya">
                        Dosyayı Tara ve Maddeleri Bul
                    </x-filament::button>
                </div>

                @if ($excelHatalar)
                    <div style="{{ $kutu }};margin-top:1rem;background:rgb(239 68 68 / .06);border-color:rgb(239 68 68 / .3);font-size:.82rem">
                        @foreach ($excelHatalar as $hata) <div>{{ $hata }}</div> @endforeach
                    </div>
                @endif
            @else
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem">
                    <div style="font-weight:600">{{ count($excelAdaylar) }} madde bulundu — seçili: {{ count($excelSecilenAdaylar) }}</div>
                    <div style="display:flex;gap:.5rem">
                        <x-filament::button size="xs" color="gray" wire:click="excelTumAdaylar(true)">Tümünü Seç</x-filament::button>
                        <x-filament::button size="xs" color="gray" wire:click="excelTumAdaylar(false)">Tümünü Kaldır</x-filament::button>
                        <x-filament::button size="xs" color="gray" wire:click="$set('excelAdaylar', [])">Farklı Dosya</x-filament::button>
                    </div>
                </div>
                <div style="margin-top:.6rem;display:flex;flex-direction:column;gap:.4rem;max-height:24rem;overflow-y:auto;padding-right:.25rem">
                    @foreach ($excelAdaylar as $aday)
                        @php $sec = in_array($aday['anahtar'], $excelSecilenAdaylar, true); @endphp
                        <button type="button" wire:click="excelAdayToggle('{{ $aday['anahtar'] }}')"
                            style="text-align:left;padding:.6rem .75rem;border-radius:.5rem;cursor:pointer;
                                border:1px solid {{ $sec ? $mor : 'rgb(107 114 128 / .3)' }};
                                background:{{ $sec ? 'rgb(37 99 235 / .08)' : 'transparent' }}">
                            <div style="font-weight:600;font-size:.85rem">{{ $sec ? '☑ ' : '☐ ' }}{{ $aday['tehlike'] }}</div>
                            <div style="font-size:.78rem;color:rgb(107 114 128)">
                                @if ($aday['faaliyet'] ?? null) {{ $aday['faaliyet'] }} · @endif
                                @if ($aday['bolum'] ?? null) <span style="opacity:.7">[{{ Str::limit($aday['bolum'], 28) }}]</span> @endif
                                {{ Str::limit($aday['risk'] ?? '', 90) }}
                                @if ($aday['olasilik'] !== null)
                                    · <span style="color:{{ $mor }}">O:{{ $aday['olasilik'] }}@if($aday['frekans'] !== null) F:{{ $aday['frekans'] }}@endif Ş:{{ $aday['siddet'] }}</span>
                                @endif
                            </div>
                        </button>
                    @endforeach
                </div>
                @if ($excelTekrarSayisi > 0)
                    <label style="margin-top:.8rem;display:flex;align-items:flex-start;gap:.5rem;font-size:.82rem;cursor:pointer;
                        border:1px solid rgb(217 119 6 / .4);background:rgb(217 119 6 / .08);border-radius:.5rem;padding:.6rem .75rem">
                        <input type="checkbox" wire:model="excelTekrarBirlestir" style="margin-top:.15rem">
                        <span>
                            <strong>{{ $excelTekrarSayisi }} tekrar eden satır</strong> var (aynı bölüm + faaliyet + tehlike + risk).
                            İşaretlerseniz tek maddeye indirilir; boş bırakırsanız hepsi ayrı ayrı eklenir.
                        </span>
                    </label>
                @endif

                @if (count($excelSecilenAdaylar) > 400)
                    <p style="margin-top:.6rem;font-size:.78rem;color:rgb(107 114 128)">
                        400'den fazla madde seçili — sihirbaza yüklenmeden doğrudan bir risk değerlendirmesi
                        oluşturulup düzenleme sayfasına yönlendirileceksiniz. (Önce 1. adımdan firma seçili olmalı.)
                    </p>
                @endif

                <div style="margin-top:1rem">
                    <x-filament::button color="primary" icon="heroicon-o-plus" wire:click="excelSecilenleriEkle" :disabled="count($excelSecilenAdaylar) === 0">
                        Seçili {{ count($excelSecilenAdaylar) }} riski ekle
                    </x-filament::button>
                </div>
            @endif
        </x-filament::section>
    @endif

    {{-- ==================== ADIM 3 — PDF (GEMİNİ) ======================== --}}
    @if ($adim === 3 && $yontemSecim === 'pdf')
        <x-filament::section icon="heroicon-o-arrow-up-tray" icon-color="primary">
            <x-slot name="heading">PDF Yükleyin (AI ile Oku)</x-slot>
            <x-slot name="description">
                Taranmış/görsel bir risk analizi PDF'i yükleyin — Gemini tabloyu okuyup maddeleri çıkarır.
                İnceleme ve seçim ekranı Excel yüklemesiyle aynıdır.
            </x-slot>

            @if (! \App\Support\GeminiRiskPdfOkuyucu::aktifMi())
                <div style="{{ $kutu }};padding:1rem;font-size:.85rem;color:rgb(180 83 9)">
                    Gemini API anahtarı yapılandırılmamış — bu özellik şu an kullanılamıyor.
                </div>
            @elseif (empty($excelAdaylar))
                <div style="display:flex;flex-direction:column;gap:.75rem;max-width:28rem">
                    <input type="file" wire:model="pdfDosya" accept=".pdf"
                        style="padding:.5rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.85rem">
                    @error('pdfDosya') <span style="color:var(--mt-tehlike-koyu, #b91c1c);font-size:.8rem">{{ $message }}</span> @enderror
                    <div wire:loading wire:target="pdfDosya,pdfIceAktar" style="font-size:.8rem;color:rgb(107 114 128)">
                        Okunuyor… (büyük belgelerde birkaç dakika sürebilir)
                    </div>
                    <x-filament::button icon="heroicon-o-magnifying-glass" wire:click="pdfIceAktar" :disabled="! $pdfDosya">
                        PDF'i Tara ve Maddeleri Bul
                    </x-filament::button>
                </div>

                @if ($excelHatalar)
                    <div style="{{ $kutu }};margin-top:1rem;background:rgb(239 68 68 / .06);border-color:rgb(239 68 68 / .3);font-size:.82rem">
                        @foreach ($excelHatalar as $hata) <div>{{ $hata }}</div> @endforeach
                    </div>
                @endif
            @else
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem">
                    <div style="font-weight:600">{{ count($excelAdaylar) }} madde bulundu — seçili: {{ count($excelSecilenAdaylar) }}</div>
                    <div style="display:flex;gap:.5rem">
                        <x-filament::button size="xs" color="gray" wire:click="excelTumAdaylar(true)">Tümünü Seç</x-filament::button>
                        <x-filament::button size="xs" color="gray" wire:click="excelTumAdaylar(false)">Tümünü Kaldır</x-filament::button>
                        <x-filament::button size="xs" color="gray" wire:click="$set('excelAdaylar', [])">Farklı Dosya</x-filament::button>
                    </div>
                </div>
                <div style="margin-top:.6rem;display:flex;flex-direction:column;gap:.4rem;max-height:24rem;overflow-y:auto;padding-right:.25rem">
                    @foreach ($excelAdaylar as $aday)
                        @php $sec = in_array($aday['anahtar'], $excelSecilenAdaylar, true); @endphp
                        <button type="button" wire:click="excelAdayToggle('{{ $aday['anahtar'] }}')"
                            style="text-align:left;padding:.6rem .75rem;border-radius:.5rem;cursor:pointer;
                                border:1px solid {{ $sec ? $mor : 'rgb(107 114 128 / .3)' }};
                                background:{{ $sec ? 'rgb(37 99 235 / .08)' : 'transparent' }}">
                            <div style="font-weight:600;font-size:.85rem">{{ $sec ? '☑ ' : '☐ ' }}{{ $aday['tehlike'] }}</div>
                            <div style="font-size:.78rem;color:rgb(107 114 128)">
                                @if ($aday['faaliyet'] ?? null) {{ $aday['faaliyet'] }} · @endif
                                @if ($aday['bolum'] ?? null) <span style="opacity:.7">[{{ Str::limit($aday['bolum'], 28) }}]</span> @endif
                                {{ Str::limit($aday['risk'] ?? '', 90) }}
                                @if ($aday['olasilik'] !== null)
                                    · <span style="color:{{ $mor }}">O:{{ $aday['olasilik'] }}@if($aday['frekans'] !== null) F:{{ $aday['frekans'] }}@endif Ş:{{ $aday['siddet'] }}</span>
                                @endif
                            </div>
                        </button>
                    @endforeach
                </div>
                @if ($excelTekrarSayisi > 0)
                    <label style="margin-top:.8rem;display:flex;align-items:flex-start;gap:.5rem;font-size:.82rem;cursor:pointer;
                        border:1px solid rgb(217 119 6 / .4);background:rgb(217 119 6 / .08);border-radius:.5rem;padding:.6rem .75rem">
                        <input type="checkbox" wire:model="excelTekrarBirlestir" style="margin-top:.15rem">
                        <span>
                            <strong>{{ $excelTekrarSayisi }} tekrar eden satır</strong> var (aynı bölüm + faaliyet + tehlike + risk).
                            İşaretlerseniz tek maddeye indirilir; boş bırakırsanız hepsi ayrı ayrı eklenir.
                        </span>
                    </label>
                @endif

                @if (count($excelSecilenAdaylar) > 400)
                    <p style="margin-top:.6rem;font-size:.78rem;color:rgb(107 114 128)">
                        400'den fazla madde seçili — sihirbaza yüklenmeden doğrudan bir risk değerlendirmesi
                        oluşturulup düzenleme sayfasına yönlendirileceksiniz. (Önce 1. adımdan firma seçili olmalı.)
                    </p>
                @endif

                <div style="margin-top:1rem">
                    <x-filament::button color="primary" icon="heroicon-o-plus" wire:click="excelSecilenleriEkle" :disabled="count($excelSecilenAdaylar) === 0">
                        Seçili {{ count($excelSecilenAdaylar) }} riski ekle
                    </x-filament::button>
                </div>
            @endif
        </x-filament::section>
    @endif

    {{-- ============================ ADIM 4 =============================== --}}
    @if ($adim === 4)
        <x-filament::section icon="heroicon-o-adjustments-horizontal" icon-color="primary">
            <x-slot name="heading">Değerlendirme Tercihleri</x-slot>
            <x-slot name="description">Tüm risk maddelerine toplu uygulanacak kapsam ve termin varsayılanlarını belirleyin</x-slot>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:1rem">
                <div class="rs-surface" style="display:flex;flex-direction:column;gap:.85rem">
                    <div>
                        <span class="rs-label">Aktif Analiz Yöntemi</span>
                        <div style="display:flex;align-items:center;gap:.5rem;margin-top:.25rem">
                            <x-filament::badge color="primary" size="lg">{{ config('isg.risk_yontemleri.'.$yontem) }}</x-filament::badge>
                            <span style="font-size:.76rem;color:rgb(100 116 139)">{{ count($secilenler) }} risk maddesi hazır</span>
                        </div>
                        <p style="margin-top:.35rem;font-size:.75rem;color:rgb(100 116 139)">Yöntem 1. adımda seçildi; tüm puanlama ve rapor prosedürü bu yönteme göre üretilir.</p>
                    </div>

                    <label style="display:flex;align-items:flex-start;gap:.65rem;padding:.75rem;border-radius:.65rem;border:1px solid rgb(148 163 184 / .3);cursor:pointer">
                        <input type="checkbox" wire:model="etkilenenDiger" style="margin-top:.2rem">
                        <span>
                            <span style="display:block;font-weight:700;font-size:.86rem">Taşeron / ziyaretçiler de etkileniyor</span>
                            <span style="display:block;font-size:.75rem;color:rgb(100 116 139);margin-top:.1rem">İşaretlenirse tüm maddelerde "Etkilenenler" bölümüne alt işveren ve ziyaretçiler de dahil edilir.</span>
                        </span>
                    </label>
                </div>

                <div class="rs-surface" style="display:flex;flex-direction:column;gap:.65rem">
                    <div>
                        <label class="rs-label">Varsayılan Termin (Opsiyonel)</label>
                        <input type="text" wire:model="varsayilanTermin" placeholder='Örn: 30.06.2026 veya "1 Ay"' class="rs-control">
                        <p style="margin-top:.4rem;font-size:.76rem;color:rgb(100 116 139);line-height:1.45">
                            Boş bırakırsanız sistem her maddenin risk düzeyine göre yasal termin atar:
                            <strong>Çok Yüksek → Derhal</strong>, <strong>Yüksek → 1 Ay</strong>, <strong>Önemli/Orta → 3 Ay</strong>, <strong>Düşük → Sürekli / Rutin</strong>.
                        </p>
                    </div>
                </div>
            </div>
        </x-filament::section>
    @endif

    {{-- ============================ ADIM 5 =============================== --}}
    @if ($adim === 5)
        @php
            $ozet5 = $this->risklerimOzeti;
            $filtreliListe = $this->filtreliSecilenler();
            $filtreliToplam = count($filtreliListe);
            $toplamSayfa = max(1, (int) ceil($filtreliToplam / max(1, $riskSayfaBoyutu)));
            $aktifSayfa = min(max(1, $riskSayfa), $toplamSayfa);
            $sayfaListe = array_slice($filtreliListe, ($aktifSayfa - 1) * $riskSayfaBoyutu, $riskSayfaBoyutu, true);
        @endphp
        <x-filament::section icon="heroicon-o-table-cells" icon-color="primary">
            <x-slot name="heading">Risklerim ({{ count($secilenler) }})</x-slot>
            <x-slot name="description">
                {{ $this->fineKinney ? 'Olasılık × Frekans × Şiddet' : 'Olasılık × Şiddet' }} değerlerini gözden geçirin — puan, kontrol hiyerarşisi ve risk azaltma otomatik hesaplanır
            </x-slot>

            @if (count($secilenler) === 0)
                <p class="mehse-soluk-metin">Henüz madde yok. Adım 3'e dönüp ekleyin.</p>
            @else
                {{-- Canlı KPI Şeridi --}}
                <div class="rs-kpi-grid">
                    <div class="rs-kpi-card" style="border-top-color:var(--mt-vurgu, #2563eb)">
                        <div class="rs-label" style="margin-bottom:.15rem">Toplam Madde</div>
                        <div style="font-size:1.25rem;font-weight:800">{{ $ozet5['toplam'] }}</div>
                    </div>
                    <div class="rs-kpi-card" style="border-top-color:var(--mt-tehlike, #dc2626)">
                        <div class="rs-label" style="margin-bottom:.15rem;color:var(--mt-tehlike-koyu, #b91c1c)">Çok Yüksek / Yüksek</div>
                        <div style="font-size:1.25rem;font-weight:800;color:var(--mt-tehlike-koyu, #b91c1c)">{{ $ozet5['yuksek_kritik'] }}</div>
                    </div>
                    <div class="rs-kpi-card" style="border-top-color:var(--mt-uyari, #d97706)">
                        <div class="rs-label" style="margin-bottom:.15rem;color:var(--mt-uyari, #b45309)">Orta / Önemli</div>
                        <div style="font-size:1.25rem;font-weight:800;color:var(--mt-uyari, #b45309)">{{ $ozet5['orta'] }}</div>
                    </div>
                    <div class="rs-kpi-card" style="border-top-color:var(--mt-basari, #16a34a)">
                        <div class="rs-label" style="margin-bottom:.15rem;color:var(--mt-basari, #15803d)">Hedef Risk Azaltma</div>
                        <div style="font-size:1.25rem;font-weight:800;color:var(--mt-basari, #15803d)">%{{ $ozet5['risk_azaltma_yuzde'] }}</div>
                    </div>
                    <div class="rs-kpi-card" style="border-top-color:var(--mt-metin-soluk, #64748b)">
                        <div class="rs-label" style="margin-bottom:.15rem">Önlem Eksik</div>
                        <div style="font-size:1.25rem;font-weight:800">{{ $ozet5['eksik_onlem'] }}@if($ozet5['puansiz'] > 0) <span style="font-size:.78rem;color:var(--mt-tehlike, #dc2626)">({{ $ozet5['puansiz'] }} puansız)</span>@endif</div>
                    </div>
                </div>

                {{-- Hızlı Filtre Çipleri + Arama + Tek Tık Toplu İşlemler --}}
                <div class="rs-surface" style="padding:.65rem .85rem;margin-bottom:1rem;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.65rem">
                    <div style="display:flex;flex-wrap:wrap;gap:.35rem;align-items:center">
                        @foreach ([
                            'hepsi' => 'Hepsi ('.$ozet5['toplam'].')',
                            'yuksek' => 'Kritik / Yüksek ('.$ozet5['yuksek_kritik'].')',
                            'eksik_onlem' => 'Önlem Eksik ('.$ozet5['eksik_onlem'].')',
                            'puansiz' => 'Puansız ('.$ozet5['puansiz'].')',
                        ] as $fKey => $fAd)
                            @php $aktifF = $riskFiltre === $fKey; @endphp
                            <button type="button" wire:click="$set('riskFiltre', '{{ $fKey }}')"
                                style="padding:.34rem .72rem;border-radius:9999px;font-size:.76rem;font-weight:600;cursor:pointer;border:1px solid {{ $aktifF ? 'var(--mt-vurgu, #2563eb)' : 'rgb(148 163 184 / .4)' }};background:{{ $aktifF ? 'var(--mt-vurgu, #2563eb)' : 'transparent' }};color:{{ $aktifF ? '#fff' : 'inherit' }};white-space:nowrap">
                                {{ $fAd }}
                            </button>
                        @endforeach
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;flex:1;justify-content:flex-end;min-width:260px">
                        <input type="search" wire:model.live.debounce.250ms="riskArama" placeholder="Bölüm, tehlike veya önlem ara…"
                            class="rs-control" style="max-width:250px;height:2.1rem;font-size:.8rem;padding:.3rem .65rem">
                        <x-filament::button size="xs" color="gray" icon="heroicon-o-bolt" wire:click="eksikMevcutOnlemleriDoldur">
                            Boş Mevcut Durumu Doldur
                        </x-filament::button>
                        <x-filament::button size="xs" color="primary" icon="heroicon-o-plus" wire:click="bosMaddeEkle">
                            Yeni Madde
                        </x-filament::button>
                    </div>
                </div>
            @endif

            <div style="display:flex;flex-direction:column;gap:.85rem">
                @forelse ($sayfaListe as $i => $m)
                    @php
                        $p = $this->maddePuani($m);
                        $aktifHiyerarsi = \App\Models\RiskDegerlendirmesi::kontrolHiyerarsisiTahmin($m['oneri'] ?? null);
                    @endphp
                    <div wire:key="madde-{{ $m['anahtar'] }}" class="rs-hazard-card" style="border-left-color:{{ $p['renk'] }}">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.85rem">
                            <div style="flex:1;min-width:0">
                                <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.25rem">
                                    <label class="rs-label" style="margin:0">Madde #{{ $i + 1 }} · Tehlike Tanımı</label>
                                    @if (!empty($m['mevzuat']))
                                        <span class="rs-pill-chip" style="background:rgb(148 163 184 / .14);color:rgb(71 85 105);font-size:.69rem">{{ \Illuminate\Support\Str::limit($m['mevzuat'], 55) }}</span>
                                    @endif
                                </div>
                                <input type="text" wire:model.blur="secilenler.{{ $i }}.tehlike" placeholder="Tehlike tanımını yazın"
                                    class="rs-control" style="font-weight:700">

                                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.65rem;margin-top:.6rem">
                                    <div>
                                        <label class="rs-label">Bölüm / Ünite</label>
                                        <input type="text" wire:model.blur="secilenler.{{ $i }}.bolum" placeholder="Örn: Pres Atölyesi" class="rs-control">
                                    </div>
                                    <div>
                                        <label class="rs-label">Faaliyet</label>
                                        <input type="text" wire:model.blur="secilenler.{{ $i }}.faaliyet" placeholder="Örn: Sac kesim işlemi" class="rs-control">
                                    </div>
                                </div>

                                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.65rem;margin-top:.6rem">
                                    <div>
                                        <label class="rs-label">Mevcut Durum / Önlemler</label>
                                        <textarea rows="3" wire:model.blur="secilenler.{{ $i }}.mevcut_onlem" placeholder="Mevcut önlemleri yazın…" class="rs-control"></textarea>
                                    </div>
                                    <div>
                                        <label class="rs-label">Alınacak Önlem / DÖF</label>
                                        <textarea rows="3" wire:model.blur="secilenler.{{ $i }}.oneri" placeholder="Planlanan düzeltici/önleyici faaliyeti yazın…" class="rs-control"></textarea>
                                    </div>
                                </div>

                                {{-- ISO 45001 Kontrol Hiyerarşisi Tek Tık Etiketleri --}}
                                <div style="display:flex;flex-wrap:wrap;gap:.35rem;align-items:center;margin-top:.55rem">
                                    <span class="rs-label" style="margin:0 .25rem 0 0">Kontrol Hiyerarşisi:</span>
                                    @foreach (\App\Models\SahaBulgusu::KONTROL_HIYERARSISI_KISA as $hk => $hAd)
                                        @php $secH = $aktifHiyerarsi === $hk; $hRenk = \App\Models\SahaBulgusu::KONTROL_HIYERARSISI_RENK[$hk] ?? '#64748b'; @endphp
                                        <button type="button" wire:click="hiyerarsiEtiketiUygula({{ $i }}, '{{ $hk }}')"
                                            style="padding:.18rem .55rem;border-radius:9999px;font-size:.7rem;font-weight:700;cursor:pointer;border:1px solid {{ $hRenk }};background:{{ $secH ? $hRenk : 'transparent' }};color:{{ $secH ? '#fff' : $hRenk }}">
                                            {{ $hAd }}
                                        </button>
                                    @endforeach
                                </div>

                                @if (!empty($m['hazop']))
                                    <dl style="display:grid;grid-template-columns:auto 1fr;gap:.15rem .6rem;font-size:.78rem;margin-top:.5rem">
                                        @foreach (['parametre' => 'Parametre', 'kilavuz' => 'Kılavuz', 'neden' => 'Olası nedenler', 'sonuc' => 'Olası sonuçlar', 'korumalar' => 'Doğrulanacak korumalar'] as $alan => $etiket)
                                            @if (filled($m['hazop'][$alan] ?? null))
                                                <dt class="mehse-soluk-metin">{{ $etiket }}</dt>
                                                <dd style="margin:0">{{ $m['hazop'][$alan] }}</dd>
                                            @endif
                                        @endforeach
                                    </dl>
                                @endif
                            </div>

                            <button type="button" wire:click="maddeCikar('{{ $m['anahtar'] }}')" title="Maddeyi kaldır"
                                style="width:1.9rem;height:1.9rem;border-radius:.45rem;border:1px solid rgb(220 38 38 / .25);background:rgb(220 38 38 / .06);color:var(--mt-tehlike-koyu, #b91c1c);cursor:pointer;font-size:.9rem;font-weight:700;flex-shrink:0;display:flex;align-items:center;justify-content:center">✕</button>
                        </div>

                        {{-- HAZOP puansızdır: Olasılık / Frekans / Şiddet seçicileri ve puan şeridi --}}
                        @unless ($yontem === 'hazop')
                        <div class="rs-score-grid">
                            <div>
                                <label class="rs-label">{{ \App\Support\RiskSkorlama::eksenEtiketleri($yontem)['olasilik'] }}</label>
                                <select wire:model.live="secilenler.{{ $i }}.olasilik" class="rs-control">
                                    <option value="">— Seçin —</option>
                                    @foreach (\App\Support\RiskSkorlama::olcek($yontem, 'olasilik') as $deger => $etiket)
                                        <option value="{{ $deger }}">{{ $deger }} — {{ $etiket }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @if ($this->fineKinney)
                                <div>
                                    <label class="rs-label">{{ \App\Support\RiskSkorlama::eksenEtiketleri($yontem)['frekans'] }}</label>
                                    <select wire:model.live="secilenler.{{ $i }}.frekans" class="rs-control">
                                        <option value="">— Seçin —</option>
                                        @foreach (\App\Support\RiskSkorlama::olcek($yontem, 'frekans') as $deger => $etiket)
                                            <option value="{{ $deger }}">{{ $deger }} — {{ $etiket }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <div>
                                <label class="rs-label">{{ \App\Support\RiskSkorlama::eksenEtiketleri($yontem)['siddet'] }}</label>
                                <select wire:model.live="secilenler.{{ $i }}.siddet" class="rs-control">
                                    <option value="">— Seçin —</option>
                                    @foreach (\App\Support\RiskSkorlama::olcek($yontem, 'siddet') as $deger => $etiket)
                                        <option value="{{ $deger }}">{{ $deger }} — {{ $etiket }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="rs-label">Hesaplanan Skor</label>
                                <div style="height:2.4rem;padding:0 .85rem;border-radius:.55rem;font-weight:800;font-size:.82rem;color:#fff;background:{{ $p['renk'] }};display:flex;align-items:center;justify-content:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                                    {{ $p['puan'] ? $p['puan'].' · '.$p['duzey'] : 'Puan eksik' }}
                                </div>
                            </div>
                        </div>
                        @endunless
                    </div>
                @empty
                    @if (count($secilenler) > 0)
                        <p class="mehse-soluk-metin">Seçili filtre veya aramayla eşleşen risk maddesi bulunamadı.</p>
                    @endif
                @endforelse
            </div>

            @if ($toplamSayfa > 1)
                <div class="rs-surface" style="margin-top:.9rem;padding:.65rem .9rem;display:flex;align-items:center;justify-content:space-between;gap:.65rem;flex-wrap:wrap">
                    <span style="font-size:.78rem;color:rgb(100 116 139)">
                        Gösterilen: <strong>{{ (($aktifSayfa - 1) * $riskSayfaBoyutu) + 1 }}–{{ min($filtreliToplam, $aktifSayfa * $riskSayfaBoyutu) }}</strong> / {{ $filtreliToplam }} madde (Sayfa {{ $aktifSayfa }} / {{ $toplamSayfa }})
                    </span>
                    <div style="display:flex;align-items:center;gap:.45rem">
                        <x-filament::button size="xs" color="gray" wire:click="$set('riskSayfa', {{ max(1, $aktifSayfa - 1) }})" :disabled="$aktifSayfa <= 1">← Önceki</x-filament::button>
                        <x-filament::button size="xs" color="gray" wire:click="$set('riskSayfa', {{ min($toplamSayfa, $aktifSayfa + 1) }})" :disabled="$aktifSayfa >= $toplamSayfa">Sonraki →</x-filament::button>
                    </div>
                </div>
            @endif
        </x-filament::section>
    @endif

    {{-- ============================ ADIM 6 =============================== --}}
    @if ($adim === 6)
        @php $ozet6 = $this->risklerimOzeti; @endphp
        <x-filament::section icon="heroicon-o-document-check" icon-color="primary">
            <x-slot name="heading">Önizleme & Kaydet</x-slot>
            <x-slot name="description">Belge kapağını, risk dağılımını ve Md.6 ekibini son kez kontrol edip kaydedin</x-slot>

            {{-- Önem Sırasına Göre Renkli Risk Düzeyi Dağılımı --}}
            <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1rem">
                @foreach ($this->siraliDuzeyDagilimi as $item)
                    <span class="rs-pill-chip" style="background:{{ $item['renk'] }};color:#fff;padding:.32rem .75rem;font-size:.78rem;white-space:nowrap">
                        <strong style="font-size:.86rem">{{ $item['adet'] }}</strong> · {{ $item['duzey'] }}
                    </span>
                @endforeach
            </div>

            {{-- Mini A4 Kapak + Canlı Belge Önizleme --}}
            <div class="rs-paper">
                <div class="rs-paper-head">
                    <div>
                        <div style="font-size:.7rem;letter-spacing:.06em;text-transform:uppercase;opacity:.82">İş Sağlığı ve Güvenliği · Risk Değerlendirmesi · Canlı Belge Önizleme</div>
                        <div style="font-size:1.08rem;font-weight:800;margin-top:.2rem">{{ $this->firma?->unvan }}</div>
                        <div style="font-size:.78rem;opacity:.85;margin-top:.2rem">
                            {{ config('isg.risk_yontemleri.'.$yontem) }} · Rapor: {{ $raporTarihi }} · Geçerlilik: {{ $gecerlilikTarihi }} · {{ count($secilenler) }} madde
                        </div>
                    </div>
                    <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap">
                        <div style="text-align:right">
                            <div style="font-size:.68rem;opacity:.8;text-transform:uppercase">Hedef Risk Azaltma</div>
                            <div style="font-size:1.35rem;font-weight:900;color:var(--mt-basari-kenar, #86efac)">%{{ $ozet6['risk_azaltma_yuzde'] }}</div>
                        </div>
                        <x-filament::button size="xs" color="gray" wire:click="$toggle('canliOnizlemeAcik')">
                            {{ $canliOnizlemeAcik ? 'Tabloyu Gizle' : 'Tabloyu Göster' }}
                        </x-filament::button>
                    </div>
                </div>

                {{-- Kontrol Hiyerarşisi Dağılım Şeridi --}}
                <div style="padding:.7rem 1.15rem;border-bottom:1px solid rgb(148 163 184 / .24);display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;background:rgb(248 250 252 / .7)">
                    <span class="rs-label" style="margin:0">ISO 45001 Kontrol Hiyerarşisi</span>
                    <div style="display:flex;flex-wrap:wrap;gap:.4rem">
                        @foreach (\App\Models\SahaBulgusu::KONTROL_HIYERARSISI_KISA as $hk => $hAd)
                            @php $hRenk = \App\Models\SahaBulgusu::KONTROL_HIYERARSISI_RENK[$hk] ?? '#64748b'; @endphp
                            <span class="rs-pill-chip" style="border:1px solid {{ $hRenk }};color:{{ $hRenk }};background:transparent;font-size:.71rem">
                                {{ $hAd }}: <strong>{{ $ozet6['hiyerarsi'][$hk] ?? 0 }}</strong>
                            </span>
                        @endforeach
                    </div>
                </div>

                @if ($canliOnizlemeAcik && ! empty($ozet6['onizleme_maddeler']))
                    <div style="overflow-x:auto">
                        <table style="width:100%;border-collapse:collapse;font-size:.78rem">
                            <thead>
                                <tr style="background:rgb(37 99 235 / .07)">
                                    <th style="text-align:center;padding:.5rem .45rem;border-bottom:1px solid rgb(148 163 184 / .28);width:36px">#</th>
                                    <th style="text-align:left;padding:.5rem .6rem;border-bottom:1px solid rgb(148 163 184 / .28)">Bölüm</th>
                                    <th style="text-align:left;padding:.5rem .6rem;border-bottom:1px solid rgb(148 163 184 / .28)">Tehlike</th>
                                    <th style="text-align:center;padding:.5rem .6rem;border-bottom:1px solid rgb(148 163 184 / .28);white-space:nowrap">İlk Risk</th>
                                    <th style="text-align:center;padding:.5rem .6rem;border-bottom:1px solid rgb(148 163 184 / .28);white-space:nowrap">Kontrol</th>
                                    <th style="text-align:left;padding:.5rem .6rem;border-bottom:1px solid rgb(148 163 184 / .28)">Önlem / DÖF</th>
                                    <th style="text-align:center;padding:.5rem .6rem;border-bottom:1px solid rgb(148 163 184 / .28);white-space:nowrap">Termin</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($ozet6['onizleme_maddeler'] as $oi => $om)
                                    <tr style="border-bottom:1px solid rgb(148 163 184 / .16)">
                                        <td style="text-align:center;padding:.45rem .45rem;color:rgb(100 116 139)">{{ $oi + 1 }}</td>
                                        <td style="padding:.45rem .6rem;font-weight:600">{{ $om['bolum'] }}</td>
                                        <td style="padding:.45rem .6rem">{{ \Illuminate\Support\Str::limit($om['tehlike'], 75) }}</td>
                                        <td style="text-align:center;padding:.45rem .6rem;white-space:nowrap">
                                            <span style="display:inline-block;padding:.16rem .5rem;border-radius:9999px;color:#fff;font-weight:700;font-size:.72rem;background:{{ $om['renk'] }};white-space:nowrap">{{ $om['puan'] ? $om['puan'].' ('.$om['duzey_kisa'].')' : '—' }}</span>
                                        </td>
                                        <td style="text-align:center;padding:.45rem .6rem;font-weight:600;white-space:nowrap">{{ $om['hiyerarsi_etiket'] }}</td>
                                        <td style="padding:.45rem .6rem;color:rgb(71 85 105)">{{ \Illuminate\Support\Str::limit($om['oneri'], 85) }}</td>
                                        <td style="text-align:center;padding:.45rem .6rem;white-space:nowrap">{{ \App\Support\TerminBicimi::goster($om['termin']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if ($ozet6['toplam'] > 15)
                            <div style="padding:.55rem .9rem;font-size:.74rem;color:rgb(100 116 139);background:rgb(248 250 252 / .5)">
                                İlk 15 en yüksek riskli madde önizleniyor — kayıt sonrası tüm {{ $ozet6['toplam'] }} madde puana göre sıralı olarak PDF (SHA-256 doğrulama + DÖF Takip Çizelgesi dahil), Word ve Excel çıktısına aktarılır.
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Risk değerlendirme ekibi (imza bloğu) — sistemden otomatik --}}
            <div class="rs-surface" style="margin-top:1rem">
                <div style="font-weight:700;font-size:.9rem;margin-bottom:.6rem">Risk Değerlendirme Ekibi (Yön. Md.6 İmza Bloğu)</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,190px),1fr));gap:.65rem">
                    @foreach ($this->ekipOnizleme as $gorev => $uyeler)
                        <div style="padding:.55rem .7rem;border-radius:.55rem;border:1px solid rgb(148 163 184 / .24);font-size:.81rem">
                            <div class="rs-label" style="margin-bottom:.2rem">{{ $gorev }}</div>
                            @forelse ($uyeler as $u)
                                <div style="font-weight:700">{{ $u['ad_soyad'] }}@if (! empty($u['imza_gorseli'])) <span style="color:{{ $yesil }};font-weight:500;font-size:.72rem"> · imza hazır</span>@endif</div>
                            @empty
                                <div style="color:var(--mt-uyari, #b45309);font-weight:600">Tanımlı değil</div>
                            @endforelse
                        </div>
                    @endforeach
                </div>
                <p style="font-size:.75rem;color:rgb(100 116 139);margin-top:.55rem">
                    Ekip; firmaya atanan İSG profesyonelleri ve Atama Yazıları'ndan otomatik gelir. Eksik roller kayıttan sonra açılan sayfada da eklenebilir.
                </p>
                @if ($this->firma && empty($this->ekipOnizleme['Çalışan Temsilcisi'] ?? []))
                    <div role="alert" style="margin-top:.65rem;padding:.65rem .85rem;border-radius:.6rem;border:1px solid rgb(220 38 38 / .35);background:rgb(220 38 38 / .06);font-size:.8rem;color:var(--mt-tehlike-koyu, #b91c1c)">
                        <strong>Yasal Uyarı (Md.6):</strong> Çalışan temsilcisi imzası bulunmayan risk analizi teftişte geçersiz sayılabilir.
                        Çalışan temsilcisini <a href="{{ \App\Filament\Pages\CalisanTemsilcisiSecimi::getUrl(['firma' => $this->firma->id]) }}" style="text-decoration:underline;font-weight:700;color:inherit">Çalışan Temsilcisi Seçimi</a>
                        sayfasından belirleyebilirsiniz; PDF'te imza yeri noktalı çizgiyle açık bırakılır.
                    </div>
                @endif
            </div>

            @unless ($this->tumMaddelerPuanli())
                <div style="margin-top:1rem;padding:.65rem .9rem;border-radius:.6rem;border:1px solid rgb(220 38 38 / .35);background:rgb(220 38 38 / .06);color:var(--mt-tehlike-koyu, #b91c1c);font-size:.84rem;font-weight:600">
                    Bazı maddelerin puanı eksik — kaydetmeden önce Adım 5'e dönüp "Puansız" filtresiyle tamamlayın.
                </div>
            @endunless

            @if (($mukerrer = $this->mukerrerSayisi()) > 0)
                <div class="rs-surface" style="margin-top:1rem;border-color:rgb(217 119 6 / .45);background:rgb(217 119 6 / .05);display:flex;flex-wrap:wrap;gap:.75rem;align-items:center">
                    <div style="font-size:.85rem;flex:1;min-width:240px">
                        <strong>{{ $mukerrer }}</strong> mükerrer madde tespit edildi (bölüm, faaliyet, tehlike ve risk metni aynı). En dolu olan korunur.
                    </div>
                    <x-filament::button color="warning" size="sm" icon="heroicon-o-trash" wire:click="mukerrerleriSil">Mükerrerleri Sil</x-filament::button>
                </div>
            @endif

            {{-- Sektör şablonu olarak kaydet (Opsiyonel) --}}
            <details class="rs-surface" style="margin-top:1rem">
                <summary style="cursor:pointer;font-weight:700;font-size:.86rem">Opsiyonel: Bu risk setini Sektör Şablonu olarak sakla</summary>
                <p style="font-size:.78rem;color:rgb(100 116 139);margin:.4rem 0 .7rem">
                    Aynı sektörden yeni firma geldiğinde "Şablonlar" adımından tek tıkla tekrar kullanabilirsiniz.
                </p>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.65rem">
                    <input type="text" wire:model="sablonAd" placeholder="Şablon adı (örn. Metal işleme atölyesi)" class="rs-control">
                    <select wire:model="sablonSektor" class="rs-control">
                        <option value="">Sektör seçin…</option>
                        @foreach (config('isg.risk_ai.sektorler') as $k => $s)
                            <option value="{{ $k }}" @selected($aiSektor === $k)>{{ $s['ad'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="margin-top:.65rem">
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-bookmark"
                        wire:click="sablonlaKaydet" :disabled="count($secilenler) === 0">
                        Şablon Olarak Kaydet
                    </x-filament::button>
                </div>
            </details>
            {{-- Kayıt Sonrası Doğrudan Aksiyon Paneli (PDF / Excel / Kilitle / Tebliğ) --}}
            @if ($kaydedilen = $this->kaydedilenRd)
                <div class="rs-surface" style="margin-top:1rem;border-color:rgb(22 163 74 / .45);background:rgb(22 163 74 / .06)">
                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:.75rem">
                        <div>
                            <div style="font-weight:800;font-size:.95rem;color:rgb(21 128 61)">
                                ✓ Risk Değerlendirmesi Kaydedildi — {{ $kaydedilen->belge_no }} (v{{ $kaydedilen->revizyon_no ?: '00' }})
                            </div>
                            <div style="font-size:.8rem;color:rgb(71 85 105);margin-top:.15rem">
                                {{ $kaydedilen->kilitliMi() ? 'İmzalı & Kilitli · Yürürlükte' : 'Taslak olarak kaydedildi' }} · {{ $kaydedilen->maddeler()->count() }} madde
                            </div>
                        </div>
                        <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-pencil-square"
                            :href="\App\Filament\Resources\RiskDegerlendirmesis\RiskDegerlendirmesiResource::getUrl('edit', ['record' => $kaydedilen])">
                            Düzenleme Ekranında Aç
                        </x-filament::button>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:.55rem">
                        <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="kaydedilenPdfIndir">
                            PDF İndir
                        </x-filament::button>
                        <x-filament::button size="sm" color="success" icon="heroicon-o-table-cells" wire:click="kaydedilenExcelIndir">
                            Excel İndir
                        </x-filament::button>
                        @unless ($kaydedilen->kilitliMi())
                            <x-filament::button size="sm" color="warning" icon="heroicon-o-lock-closed"
                                wire:click="kaydedilenImzalaKilitle"
                                wire:confirm="Risk değerlendirmesi yürürlüğe alınıp imzalanarak kilitlensin mi?">
                                İmzala &amp; Kilitle
                            </x-filament::button>
                        @else
                            <x-filament::badge color="success" icon="heroicon-m-lock-closed">İmzalı &amp; Kilitli</x-filament::badge>
                        @endunless
                        <x-filament::button size="sm" color="danger" icon="heroicon-o-paper-airplane"
                            wire:click="kaydedilenTebligGonder"
                            wire:confirm="Bu risk değerlendirmesi işverenin resmi Tebliğ Kutusu'na SHA-256 doğrulama özetiyle gönderilsin mi?">
                            İşveren Tebliğ Kutusu'na Gönder
                        </x-filament::button>
                    </div>
                </div>
            @endif
        </x-filament::section>
    @endif

    {{-- NAVİGASYON ALT ÇUBUĞU ---------------------------------------------- --}}
    <div class="rs-surface" style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin-top:.5rem;margin-bottom:1.5rem;padding:.8rem 1.1rem">
        <div>
            @if ($adim > 1)
                <x-filament::button color="gray" icon="heroicon-o-chevron-left" wire:click="geri">Geri</x-filament::button>
            @endif
        </div>
        <div style="font-size:.8rem;font-weight:600;color:rgb(100 116 139)">Adım {{ $adim }} / 6</div>
        <div>
            @if ($adim === 6)
                @unless ($this->hekimMi() || $kaydedilenRdId)
                    <x-filament::button color="primary" size="lg" icon="heroicon-o-check-circle" wire:click="kaydet" :disabled="! $this->tumMaddelerPuanli()">
                        Risk Değerlendirmesini Kaydet
                    </x-filament::button>
                @endunless
            @elseif ($adim < 6 && ! ($adim === 3 && in_array($yontemSecim, ['ai', 'sablon', 'excel', 'pdf'], true)))
                <x-filament::button icon="heroicon-o-chevron-right" icon-position="after"
                    wire:click="ileri" :disabled="! $this->adimGecerli($adim)">
                    {{ $ileriEtiket[$adim] ?? 'İleri' }}
                </x-filament::button>
            @endif
        </div>
    </div>
</x-filament-panels::page>
