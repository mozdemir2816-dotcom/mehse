@php
    $t = $this->toplanti;
    $firma = $this->firma;
    $m = $this->metrikler;
    $roller = \App\Support\KurulUyeleri::roller();
    $girdi = 'width:100%;padding:.45rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $etiket = 'display:block;font-weight:600;font-size:.75rem;color:var(--text-secondary);margin-bottom:.2rem';
    $durumRenk = ['taslak' => 'gray', 'planlandi' => 'info', 'tamamlandi' => 'success'];
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'isg_kurulu'])

    {{-- AKTİF İŞYERİ BAĞLAMI --}}
    <x-filament::section icon="heroicon-o-building-office-2">
        <x-slot name="heading">Aktif işyeri</x-slot>
        <x-slot name="description">Kurul üyeleri, toplantılar ve tutanaklar yalnız seçilen işyerinden gelir.</x-slot>

        <div class="grid gap-4 md:grid-cols-2 md:items-end">
            <div>
                <label style="{{ $etiket }}">İşyeri</label>
                <select wire:model.live="firmaId" style="{{ $girdi }}">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>

            @if ($firma)
                <div class="flex flex-wrap gap-2 text-xs">
                    <x-filament::badge color="gray">NACE {{ $firma->nace_kodu ?: '—' }}</x-filament::badge>
                    <x-filament::badge :color="$firma->tehlike_sinifi === 'cok_tehlikeli' ? 'danger' : ($firma->tehlike_sinifi === 'tehlikeli' ? 'warning' : 'success')">
                        {{ config('isg.tehlike_siniflari.'.$firma->tehlike_sinifi, '—') }}
                    </x-filament::badge>
                    <x-filament::badge color="info">Toplantı: {{ \App\Support\KurulUyeleri::periyotEtiketi($firma) }}</x-filament::badge>
                    <x-filament::badge :color="($firma->calisan_sayisi ?? 0) >= 50 ? 'warning' : 'gray'">
                        {{ (int) $firma->calisan_sayisi }} çalışan{{ ($firma->calisan_sayisi ?? 0) >= 50 ? ' · kurul zorunlu' : '' }}
                    </x-filament::badge>
                </div>
            @endif
        </div>

        @if ($firma && ($firma->calisan_sayisi ?? 0) < 50)
            <div style="margin-top:.85rem;display:flex;align-items:center;gap:.55rem;padding:.6rem .85rem;border-radius:10px;border:1px solid rgb(37 99 235 / .28);background:rgb(37 99 235 / .08);font-size:.8rem;line-height:1.45">
                <x-filament::icon icon="heroicon-o-information-circle" class="h-4 w-4 shrink-0" style="color:var(--mt-vurgu, #2563eb)" />
                <span><strong>50'den az çalışan:</strong> İSG Kurulu yasal zorunluluk değildir (6331 s.K. m.22) — isteğe bağlı kurul yönetebilirsiniz.</span>
            </div>
        @endif
    </x-filament::section>

    @if ($firma)
        {{-- 4 KARTLI SAAS KPI ŞERİDİ --}}
        @php
            $so = $this->sonrakiOzeti;
            $zorunluDegilBos = ($firma->calisan_sayisi ?? 0) < 50 && ($m['aktif_uye'] ?? 0) === 0;
            $sonrakiRenk = $so['gecikti'] ? '#dc2626' : ($so['yaklasiyor'] ? '#d97706' : '#16a34a');
            $sonrakiMetin = $so['sonraki_toplanti'] ? $so['sonraki_toplanti']->format('d.m.Y') : 'Planlanmadı';
            $sonrakiAlt = match (true) {
                $so['gecikti'] => abs((int) $so['kalan_gun']).' gün gecikti · '.$so['periyot_etiketi'],
                $so['kalan_gun'] !== null => $so['kalan_gun'].' gün kaldı · '.$so['periyot_etiketi'],
                default => $so['periyot_etiketi'],
            };
        @endphp
        <div class="acil-kpi-grid">
            <div class="acil-kpi" style="border-top-color:{{ $sonrakiRenk }}">
                <div class="acil-kpi-lbl">Sonraki Zorunlu Toplantı</div>
                <div class="acil-kpi-val" style="font-size:1.2rem">{{ $sonrakiMetin }}</div>
                <div class="acil-kpi-sub">{{ $sonrakiAlt }}</div>
                @unless ($this->hekimSaltOkunurMu())
                    <div class="mt-2">
                        <x-filament::button size="xs" color="primary" icon="heroicon-o-calendar-days" wire:click="sonrakiToplantiyiHizliPlanla">+ Sonraki Dönemi Planla</x-filament::button>
                    </div>
                @endunless
            </div>
            <div class="acil-kpi" style="border-top-color:var(--mt-vurgu, #2563eb)">
                <div class="acil-kpi-lbl">Aktif Kurul Üyeleri</div>
                <div class="acil-kpi-val">{{ $m['aktif_uye'] }}</div>
                <div class="acil-kpi-sub">Yeni toplantıya otomatik katılımcı olarak aktarılır</div>
            </div>
            <div class="acil-kpi" style="border-top-color:var(--mt-vurgu-parlak, #0ea5e9)">
                <div class="acil-kpi-lbl">Toplantılar (Planlı / Toplam)</div>
                <div class="acil-kpi-val">{{ $m['planli'] }} / {{ $m['toplam'] }}</div>
                <div class="acil-kpi-sub">Tarihsel tutanaklar ve yaklaşan oturumlar</div>
            </div>
            <div class="acil-kpi" style="border-top-color:{{ $zorunluDegilBos ? 'var(--mt-vurgu, #2563eb)' : ($m['eksik'] ? 'var(--mt-uyari, #d97706)' : 'var(--mt-basari, #16a34a)') }}">
                <div class="acil-kpi-lbl">Zorunlu Üye Durumu</div>
                <div class="acil-kpi-val" style="font-size:1.2rem">{{ $zorunluDegilBos ? 'İsteğe bağlı' : ($m['eksik'] ? $m['eksik'].' eksik' : 'Tam') }}</div>
                <div class="acil-kpi-sub">{{ $zorunluDegilBos ? "50'den az çalışan (üye eklenebilir)" : ($m['eksik'] ? 'Yalnız taslak kaydedilebilir' : 'Resmî tutanak kesinleştirilebilir') }}</div>
            </div>
        </div>

        {{-- AI KURUL GÜNDEMİ & YILLIK FAALİYET ÖZETİ TASLAĞI (Anonim Sayısal Veriler — KVKK Güvenli) --}}
        @unless ($this->hekimSaltOkunurMu())
            <x-filament::section icon="heroicon-o-sparkles" icon-color="warning">
                <x-slot name="heading">Kurul Gündemi &amp; Yıllık Faaliyet Özeti Taslağı</x-slot>
                <x-slot name="description">Yalnızca anonim sayısal verilerden (DÖF, ramak kala, kaza, eğitim ve periyodik kontrol oranları; tıbbi detay ve T.C. olmadan) toplantı gündemi ve yıllık özet taslağı üretir.</x-slot>

                <div style="display:flex;align-items:flex-end;gap:.75rem;flex-wrap:wrap">
                    <div style="width:120px">
                        <label style="{{ $etiket }}" for="ai-kurul-yil">Dönem Yılı</label>
                        <input id="ai-kurul-yil" type="number" min="2020" max="2100" wire:model="aiOzetYili" placeholder="{{ now()->year }}" style="{{ $girdi }}">
                    </div>
                    <button type="button" wire:click="kurulOzetiUret" wire:loading.attr="disabled" wire:target="kurulOzetiUret"
                        style="min-height:2.35rem;padding:.45rem 1rem;border:0;border-radius:.55rem;background:#EA580C;color:#FFFFFF;font-weight:700;font-size:.82rem;cursor:pointer">
                        <span wire:loading.remove wire:target="kurulOzetiUret">✨ Kurul Gündemi &amp; Yıllık Özet Taslağı Üret</span>
                        <span wire:loading wire:target="kurulOzetiUret">Taslak hazırlanıyor…</span>
                    </button>
                    @if ($aiKurulOzeti && $t)
                        <x-filament::button size="sm" color="primary" icon="heroicon-o-plus-circle" wire:click="aiGundemiToplantiyaEkle">
                            Gündem Maddelerini Seçili Toplantıya Ekle
                        </x-filament::button>
                    @endif
                </div>

                @if ($aiKurulOzeti)
                    @php $ist = $aiKurulOzeti['istatistikler']; @endphp
                    <div style="margin-top:.85rem;padding:.85rem 1rem;border-radius:.75rem;border:1px solid #E2E8F0;background:#F8FAFC;display:flex;flex-direction:column;gap:.7rem">
                        <div style="display:flex;gap:.5rem;flex-wrap:wrap;font-size:.76rem;color:#334155">
                            <span style="padding:.15rem .55rem;border-radius:9999px;background:#FFFFFF;border:1px solid #CBD5E1;font-weight:600">DÖF: {{ $ist['dof']['kapali'] }}/{{ $ist['dof']['toplam'] }} (%{{ $ist['dof']['kapanis_orani_yuzde'] }})</span>
                            <span style="padding:.15rem .55rem;border-radius:9999px;background:#FFFFFF;border:1px solid #CBD5E1;font-weight:600">Ramak Kala: {{ $ist['olay']['ramak_kala'] }} · Kaza: {{ $ist['olay']['is_kazasi'] }}</span>
                            <span style="padding:.15rem .55rem;border-radius:9999px;background:#FFFFFF;border:1px solid #CBD5E1;font-weight:600">Eğitim Oturumu: {{ $ist['egitim']['oturum_sayisi'] }}</span>
                            <span style="padding:.15rem .55rem;border-radius:9999px;background:#FFFFFF;border:1px solid #CBD5E1;font-weight:600">Periyodik Uygunluk: %{{ $ist['periyodik_kontrol']['uygunluk_orani_yuzde'] }}</span>
                        </div>
                        @if (! empty($aiKurulOzeti['uyari']))
                            <div style="font-size:.76rem;color:#9A3412;font-weight:600">{{ $aiKurulOzeti['uyari'] }}</div>
                        @endif
                        <div>
                            <label style="{{ $etiket }}">Düzenlenebilir Taslak Metin</label>
                            <textarea wire:model="aiKurulOzetiMetin" rows="9" style="{{ $girdi }};background:#FFFFFF;font-family:inherit;line-height:1.5"></textarea>
                        </div>
                    </div>
                @endif
            </x-filament::section>
        @endunless

        {{-- ATAMA YAZISI VE EĞİTİM: üye atanınca / değişince atama yazısı otomatik hazırlanır, kurul eğitimi hatırlatılır --}}
        @php $ae = $this->atamaEgitim; @endphp
        @if ($ae)
            <x-filament::section icon="heroicon-o-document-check">
                <x-slot name="heading">Atama ve eğitim</x-slot>
                <x-slot name="description">Kurul üyesi atanınca ya da değişince İSG Kurulu atama yazısı otomatik hazırlanır; eğitimi olmayan üyelere İSG Kurulu eğitimi verilmelidir.</x-slot>

                <div class="grid gap-3 md:grid-cols-2">
                    <div style="border:1px solid {{ $ae['atama']['guncel'] ? 'var(--success-border)' : 'rgb(217 119 6 / .5)' }};border-radius:12px;padding:.8rem 1rem">
                        <div class="text-sm font-bold">Atama yazısı {!! $ae['atama']['guncel'] ? '<span style="color:rgb(21 128 61)">✓ güncel</span>' : '<span style="color:rgb(180 83 9)">⚠ güncel değil</span>' !!}</div>
                        <div class="mt-1 text-xs" style="color:var(--text-secondary)">
                            @if (! $ae['atama']['var'])
                                Bu işyeri için İSG Kurulu atama yazısı henüz hazırlanmadı.
                            @elseif ($ae['atama']['guncel'])
                                Son yazı: {{ $ae['atama']['son']->tarih?->format('d.m.Y') }} · {{ $ae['atama']['son']->dokuman_no }}
                            @else
                                Son yazıdan sonra
                                @if ($ae['atama']['eklenen']) <strong>{{ implode(', ', $ae['atama']['eklenen']) }}</strong> eklendi@endif@if ($ae['atama']['cikan']) · <strong>{{ implode(', ', $ae['atama']['cikan']) }}</strong> çıktı@endif.
                            @endif
                        </div>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <x-filament::button size="xs" icon="heroicon-o-document-arrow-down" wire:click="atamaYazisiPdf">Atama yazısı (PDF)</x-filament::button>
                            <x-filament::button size="xs" color="info" icon="heroicon-o-document-text" wire:click="atamaYazisiWord">Word</x-filament::button>
                        </div>
                    </div>

                    <div style="border:1px solid {{ $ae['egitim']['eksik']->isEmpty() ? 'var(--success-border)' : 'rgb(217 119 6 / .5)' }};border-radius:12px;padding:.8rem 1rem">
                        <div class="text-sm font-bold">İSG Kurulu eğitimi {!! $ae['egitim']['eksik']->isEmpty() ? '<span style="color:rgb(21 128 61)">✓ tüm üyeler almış</span>' : '<span style="color:rgb(180 83 9)">⚠ '.$ae['egitim']['eksik']->count().' üye bekliyor</span>' !!}</div>
                        <div class="mt-1 text-xs" style="color:var(--text-secondary)">
                            @if ($ae['egitim']['eksik']->isEmpty())
                                {{ $ae['egitim']['toplam'] }} üyenin tamamının İSG Kurulu eğitimi kaydı var.
                            @else
                                Eğitim verilmesi gereken: <strong>{{ $ae['egitim']['eksik']->pluck('ad_soyad')->implode(', ') }}</strong>
                            @endif
                        </div>
                        @if ($ae['egitim']['eksik']->isNotEmpty())
                        @php $pl = $ae['planli']; @endphp
                        @if ($pl)
                            <div class="mt-1 text-xs" style="color:rgb(37 99 235)">📋 Eğitim Katılım'da planlandı: <strong>{{ $pl->belge_no }}</strong> ({{ $pl->katilimciSayisi() }} kişi, {{ $pl->belge_tarihi?->format('d.m.Y') }})</div>
                        @endif
                        <div class="mt-2 flex flex-wrap gap-2">
                            <x-filament::button tag="a" size="xs" color="warning" icon="heroicon-o-academic-cap" :href="\App\Filament\Pages\EgitimKatilim::getUrl(['firma' => $firma->id, 'baslik' => 'isg_kurulu'])">Eğitim Katılım'da aç</x-filament::button>
                            <x-filament::button tag="a" size="xs" color="gray" icon="heroicon-o-check-circle" :href="\App\Filament\Pages\EgitimYenilemeTakibi::getUrl(['firma' => $firma->id, 'sekme' => 'kayitlar'])">Katılım / Sonuç gir</x-filament::button>
                        </div>
                        @endif
                    </div>
                </div>
            </x-filament::section>
        @endif

        @if ($this->eksikZorunlular)
            <div style="border:1px solid rgb(217 119 6 / .35);background:rgb(217 119 6 / .07);border-radius:12px;padding:.8rem 1rem" class="flex flex-wrap items-center gap-3">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5" style="color:rgb(180 83 9)" />
                <div class="flex-1 text-sm" style="min-width:14rem">
                    <strong style="color:rgb(180 83 9)">Resmî durum engeli.</strong>
                    Eksik zorunlu üyeler: {{ implode(' · ', $this->eksikZorunlular) }}.
                    Tamamlanmadan toplantılar yalnız <em>Taslak</em> olarak kaydedilebilir.
                </div>
                <x-filament::button size="sm" color="warning" icon="heroicon-o-user-plus" wire:click="mountAction('uyeYonet')">Üyeleri tamamla</x-filament::button>
            </div>
        @endif

        {{-- KURUL ÜYELERİ --}}
        <x-filament::section icon="heroicon-o-user-group" collapsible>
            <x-slot name="heading">Kurul üyeleri ({{ $this->uyeler->count() }})</x-slot>
            <x-slot name="description">İSG Kurulları Hakkında Yönetmelik Md.6 — kalıcı üye listesi. Toplantı oluşturulurken katılımcı olarak kopyalanır.</x-slot>

            @if ($this->uyeler->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr style="color:var(--text-secondary);font-size:.75rem;text-transform:uppercase;letter-spacing:.05em">
                                <th class="px-3 py-2 text-left">#</th>
                                <th class="px-3 py-2 text-left">Ad soyad</th>
                                <th class="px-3 py-2 text-left">Görevi / unvanı</th>
                                <th class="px-3 py-2 text-left">Kurul rolü</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->uyeler as $i => $u)
                                <tr style="border-top:1px solid var(--border-light)">
                                    <td class="px-3 py-2" style="color:var(--text-label)">{{ $i + 1 }}</td>
                                    <td class="px-3 py-2 font-semibold">{{ $u->ad_soyad }}</td>
                                    <td class="px-3 py-2">{{ $u->gorev ?: '—' }}</td>
                                    <td class="px-3 py-2">
                                        <x-filament::badge :color="($roller[$u->rol]['zorunlu'] ?? false) ? 'info' : 'gray'">{{ $u->rolEtiketi() }}</x-filament::badge>
                                    </td>
                                    <td class="px-3 py-2 text-right">
                                        @unless ($this->hekimSaltOkunurMu())
                                            <x-filament::icon-button icon="heroicon-o-x-mark" color="danger" size="sm" label="Kuruldan çıkar"
                                                wire:click="uyeKaldir({{ $u->id }})" wire:confirm="{{ $u->ad_soyad }} kuruldan çıkarılsın mı? (Geçmiş tutanaklar etkilenmez.)" />
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="py-6 text-center text-sm" style="color:var(--text-secondary)">
                    Henüz kurul üyesi yok. <strong>Üye Yönet</strong> ile işveren, İGU, işyeri hekimi, İK sorumlusu ve çalışan temsilcisini ekleyin.
                </div>
            @endif
        </x-filament::section>

        {{-- TOPLANTILAR --}}
        <x-filament::section icon="heroicon-o-calendar-days">
            <x-slot name="heading">Toplantılar ({{ $this->filtrelenmisToplantilar->count() }} / {{ $this->toplantilar->count() }})</x-slot>
            <x-slot name="afterHeader">
                <div class="flex flex-wrap items-center gap-2">
                    <select wire:model.live="toplantiDurumFiltre" style="{{ $girdi }};width:auto;padding:.28rem .5rem;font-size:.75rem">
                        <option value="">Tüm Durumlar</option>
                        <option value="taslak">Taslak</option>
                        <option value="planlandi">Planlandı</option>
                        <option value="tamamlandi">Tamamlandı</option>
                    </select>
                    <input type="search" wire:model.live.debounce.250ms="toplantiArama" placeholder="No / gündem ara..."
                        style="{{ $girdi }};width:11rem;padding:.28rem .55rem;font-size:.75rem">
                </div>
            </x-slot>

            @if ($this->filtrelenmisToplantilar->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr style="color:var(--text-secondary);font-size:.75rem;text-transform:uppercase;letter-spacing:.05em">
                                <th class="px-3 py-2 text-left">Tarih</th>
                                <th class="px-3 py-2 text-left">No</th>
                                <th class="px-3 py-2 text-left">Tür / durum</th>
                                <th class="px-3 py-2 text-left">Gündem</th>
                                <th class="px-3 py-2 text-center">Karar</th>
                                <th class="px-3 py-2 text-center">Katılım</th>
                                <th class="px-3 py-2 text-left">Sonraki</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->filtrelenmisToplantilar as $tp)
                                @php $secili = $toplantiId === $tp->id; @endphp
                                <tr style="border-top:1px solid var(--border-light);{{ $secili ? 'background:var(--info-bg)' : '' }}">
                                    <td class="px-3 py-2 whitespace-nowrap font-semibold">{{ $tp->tarih?->format('d.m.Y') ?: '—' }}
                                        <div class="text-xs font-normal" style="color:var(--text-label)">{{ $tp->saatAraligi() }}</div>
                                    </td>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ $tp->toplanti_no ?: '—' }}</td>
                                    <td class="px-3 py-2">
                                        <div class="flex flex-wrap gap-1">
                                            <x-filament::badge color="gray">{{ $tp->turEtiketi() }}</x-filament::badge>
                                            <x-filament::badge :color="$durumRenk[$tp->durum] ?? 'gray'">{{ $tp->durumEtiketi() }}</x-filament::badge>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2" style="max-width:18rem">
                                        <span class="line-clamp-2">{{ ($tp->gundem ?? [])[0] ?? '—' }}</span>
                                        @if (count($tp->gundem ?? []) > 1)
                                            <span class="text-xs" style="color:var(--text-label)">+{{ count($tp->gundem) - 1 }} madde</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-center">{{ count($tp->kararlar ?? []) }}</td>
                                    <td class="px-3 py-2 text-center whitespace-nowrap">{{ $tp->katilanSayisi() }}/{{ count($tp->katilimcilar ?? []) }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ $tp->sonraki_toplanti?->format('d.m.Y') ?: '—' }}</td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">
                                        <x-filament::button size="xs" :color="$secili ? 'primary' : 'gray'" icon="heroicon-o-pencil-square" wire:click="toplantiSec({{ $tp->id }})">
                                            {{ $secili ? 'Açık' : ($this->hekimSaltOkunurMu() ? 'Görüntüle / İmzala' : 'Aç') }}
                                        </x-filament::button>
                                        @unless ($this->hekimSaltOkunurMu())
                                            <x-filament::icon-button icon="heroicon-o-trash" color="danger" size="sm" label="Sil"
                                                wire:click="toplantiSil({{ $tp->id }})" wire:confirm="Bu toplantı ve tutanağı silinsin mi?" />
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="py-6 text-center text-sm" style="color:var(--text-secondary)">
                    Toplantı kaydı yok. <strong>Toplantı Planla</strong> ile ilk toplantıyı oluşturun.
                </div>
            @endif
        </x-filament::section>
    @else
        <p class="text-sm" style="color:rgb(180 83 9)">Devam etmek için bir işyeri seçin.</p>
    @endif

    @if ($t)
        {{-- SEÇİLİ TOPLANTI: KÜNYE --}}
        <x-filament::section icon="heroicon-o-document-text">
            <x-slot name="heading">Toplantı {{ $t->toplanti_no ?: '' }} — {{ $t->tarih?->format('d.m.Y') }}</x-slot>
            <x-slot name="description">Tutanak künyesi. PDF / Excel sayfanın üstündeki düğmelerden indirilir.</x-slot>
            <x-slot name="afterHeader">
                @php
                    $hekimImzaKaydi = collect($t->katilimcilar ?? [])->first(fn ($k) => ($k['rol'] ?? null) === 'isyeri_hekimi' && ! empty($k['imzalandi']));
                @endphp
                @if ($hekimImzaKaydi)
                    <x-filament::badge color="success" icon="heroicon-o-check-badge">
                        Hekim İmzalı ({{ $hekimImzaKaydi['imza_tarihi'] ?? '' }})
                    </x-filament::badge>
                @elseif ($this->hekimSaltOkunurMu())
                    <x-filament::button size="xs" color="success" icon="heroicon-o-pencil-square"
                        wire:click="hekimImzala"
                        wire:confirm="İşyeri Hekimi (doğal üye) olarak bu kurul tutanağını imzalamak istiyor musunuz?">
                        Tutanağı İmzala (İşyeri Hekimi)
                    </x-filament::button>
                @endif
                @if ($t->durum === 'tamamlandi' && ! $this->hekimSaltOkunurMu())
                    <x-filament::button size="xs" color="warning" icon="heroicon-o-lock-open"
                        wire:click="revizyonaAc({{ $t->id }})"
                        wire:confirm="Tamamlanmış tutanağın kilidi açılıp Taslak durumuna alınsın mı?">
                        Revizyona Aç
                    </x-filament::button>
                @endif
                <x-filament::icon-button icon="heroicon-o-x-mark" color="gray" label="Kapat" wire:click="toplantiKapat" />
            </x-slot>

            @if ($t->durum === 'tamamlandi')
                <div style="margin-bottom:.85rem;padding:.55rem .8rem;border-radius:.5rem;border:1px solid rgb(217 119 6 / .5);background:rgb(217 119 6 / .08);color:var(--mt-uyari-koyu, #92400e);font-size:.8rem">
                    🔒 <strong>Tamamlanmış Toplantı Kilitlidir:</strong> İmzalı tutanak bütünlüğü için gündem, katılımcı ve karar metinleri korunur. Kararların takip durumunu güncelleyebilir veya değişiklik için <strong>Revizyona Aç</strong> düğmesini kullanabilirsiniz.
                </div>
            @endif

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div><label style="{{ $etiket }}">Toplantı no</label><input type="text" wire:model="toplantiNo" style="{{ $girdi }}"></div>
                <div><label style="{{ $etiket }}">Belge no</label><input type="text" wire:model="belgeNo" style="{{ $girdi }}"></div>
                <div><label style="{{ $etiket }}">Revizyon</label><input type="text" wire:model="revizyonNo" style="{{ $girdi }}"></div>
                <div><label style="{{ $etiket }}">Tarih</label><input type="date" wire:model="tarih" style="{{ $girdi }}"></div>
                <div><label style="{{ $etiket }}">Başlangıç</label><input type="time" wire:model="saat" style="{{ $girdi }}"></div>
                <div><label style="{{ $etiket }}">Bitiş</label><input type="time" wire:model="bitisSaati" style="{{ $girdi }}"></div>
                <div><label style="{{ $etiket }}">Toplantı yeri</label><input type="text" wire:model="yer" style="{{ $girdi }}"></div>
                <div><label style="{{ $etiket }}">Toplantı başkanı</label><input type="text" wire:model="baskan" placeholder="İşveren / vekili" style="{{ $girdi }}"></div>
                <div>
                    <label style="{{ $etiket }}">Tür</label>
                    <select wire:model="tur" style="{{ $girdi }}">
                        @foreach (config('isg.kurul_toplantisi.turler') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label style="{{ $etiket }}">Durum</label>
                    <select wire:model="durum" style="{{ $girdi }}">
                        @foreach (config('isg.kurul_toplantisi.durumlar') as $k => $v)
                            <option value="{{ $k }}" @disabled($this->eksikZorunlular && $k !== 'taslak')>{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label style="{{ $etiket }}">Sonraki toplantı</label><input type="date" wire:model="sonrakiToplanti" style="{{ $girdi }}"></div>
                <div class="sm:col-span-2 lg:col-span-4">
                    <label style="{{ $etiket }}">Notlar</label>
                    <textarea wire:model="notlar" rows="2" style="{{ $girdi }};font-family:inherit"></textarea>
                </div>
            </div>
            @unless ($this->hekimSaltOkunurMu())
                <div class="mt-3">
                    <x-filament::button size="sm" icon="heroicon-o-check" wire:click="toplantiBilgileriniKaydet">Kaydet</x-filament::button>
                </div>
            @endunless
        </x-filament::section>

        {{-- KATILIMCILAR --}}
        <x-filament::section icon="heroicon-o-user-group">
            <x-slot name="heading">Katılım ({{ $t->katilanSayisi() }} / {{ count($t->katilimcilar ?? []) }})</x-slot>
            <x-slot name="description">Toplantı anındaki kurul üyeleri — tarihsel kopya. Üyeler değiştiyse "Üyeleri yeniden aktar".</x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-path" wire:click="uyeleriAktar">Üyeleri yeniden aktar</x-filament::button>
                <x-filament::button size="sm" color="success" icon="heroicon-o-clipboard-document-check" wire:click="mountAction('oncekindenAktar')">Önceki toplantıdan katılanları aktar</x-filament::button>
            </x-slot>

            @if ($t->katilimcilar)
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        @foreach ($t->katilimcilar as $i => $k)
                            <tr style="border-top:{{ $i ? '1px solid var(--border-light)' : 'none' }}">
                                <td class="px-3 py-2 font-semibold">{{ ($k['ad_soyad'] ?? '') ?: '—' }}</td>
                                <td class="px-3 py-2">{{ ($k['gorev'] ?? null) ?: '—' }}</td>
                                <td class="px-3 py-2">
                                    @if (filled($k['rol'] ?? null))
                                        <x-filament::badge color="gray">{{ config('isg.kurul_toplantisi.roller.'.$k['rol'].'.ad', $k['rol']) }}</x-filament::badge>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-center">
                                    <x-filament::button size="xs" :color="($k['katildi'] ?? false) ? 'success' : 'danger'" wire:click="katilimToggle({{ $i }})">
                                        {{ ($k['katildi'] ?? false) ? 'Katıldı' : 'Katılmadı' }}
                                    </x-filament::button>
                                </td>
                                <td class="px-3 py-2 text-right whitespace-nowrap">
                                    <x-filament::button size="xs" color="gray" icon="heroicon-o-pencil" wire:click="katilimciDuzenle({{ $i }})">Düzenle</x-filament::button>
                                    <x-filament::icon-button icon="heroicon-o-x-mark" color="danger" size="sm" label="Çıkar" wire:click="katilimciSil({{ $i }})" />
                                </td>
                            </tr>
                            @if ($duzenlenenKatilimciIndex === $i)
                                <tr>
                                    <td colspan="5" class="p-2">
                                        <div style="border:1px solid var(--primary);background:var(--info-bg);border-radius:12px;padding:.9rem">
                                            <div class="mb-2 text-sm font-semibold">Katılımcıyı düzenle (yalnız bu toplantı)</div>
                                            <div class="grid gap-2 sm:grid-cols-3">
                                                <div><label style="{{ $etiket }}">Ad soyad</label><input type="text" wire:model="katilimciForm.ad_soyad" style="{{ $girdi }}"></div>
                                                <div><label style="{{ $etiket }}">Görevi</label><input type="text" wire:model="katilimciForm.gorev" style="{{ $girdi }}"></div>
                                                <div>
                                                    <label style="{{ $etiket }}">Kuruldaki görevi</label>
                                                    <select wire:model="katilimciForm.rol" style="{{ $girdi }}">
                                                        <option value="">Kurul Üyesi</option>
                                                        @foreach (config('isg.kurul_toplantisi.roller') as $rk => $rt)<option value="{{ $rk }}">{{ $rt['ad'] }}</option>@endforeach
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="mt-2 flex gap-2">
                                                <x-filament::button size="sm" wire:click="katilimciGuncelle">Güncelle</x-filament::button>
                                                <x-filament::button size="sm" color="gray" wire:click="katilimciDuzenlemeIptal">Vazgeç</x-filament::button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </table>
                </div>
            @endif

            @if ($this->calisanlar->isNotEmpty())
                <div class="mt-3">
                    <select x-on:change="if ($event.target.value) { $wire.katilimHizliEkle(+$event.target.value); $event.target.value = '' }" style="{{ $girdi }}">
                        <option value="">+ Firma personelinden katılımcı ekle…</option>
                        @foreach ($this->calisanlar as $c)
                            <option value="{{ $c->id }}">{{ $c->ad_soyad }}{{ $c->gorev ? ' — '.$c->gorev : '' }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="mt-2 grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                <input type="text" wire:model="yeniKatilimciAd" placeholder="Kurul dışı katılımcı — ad soyad" style="{{ $girdi }}">
                <select wire:model="yeniKatilimciGorev" style="{{ $girdi }}">
                    <option value="">Görev seçin</option>
                    @foreach ($this->katilimciGorevleri as $g)<option value="{{ $g }}">{{ $g }}</option>@endforeach
                </select>
                <x-filament::button size="sm" color="gray" wire:click="katilimciEkle">Ekle</x-filament::button>
            </div>
        </x-filament::section>

        {{-- GÜNDEM --}}
        <x-filament::section icon="heroicon-o-clipboard-document-list">
            <x-slot name="heading">Gündem</x-slot>

            <div class="mb-3 grid gap-2 sm:grid-cols-[1fr_auto]">
                <input type="text" wire:model="yeniGundemMaddesi" wire:keydown.enter="gundemEkle" placeholder="Gündem maddesi yazın" style="{{ $girdi }}">
                <x-filament::button size="sm" wire:click="gundemEkle">+ Ekle</x-filament::button>
            </div>

            <details class="mb-3">
                <summary class="cursor-pointer text-sm font-semibold" style="color:var(--text-secondary)">Hazır gündem maddeleri</summary>
                <div class="mt-2 flex flex-col gap-2">
                    @foreach ($this->hazirGundemMaddeleri as $kategori => $maddeler)
                        <div>
                            <div class="mb-1 text-xs font-bold" style="color:var(--primary)">{{ $kategori }}</div>
                            <div class="flex flex-wrap gap-1">
                                @foreach ($maddeler as $madde)
                                    <x-filament::button size="xs" color="gray" wire:click="hazirGundemEkle('{{ addslashes($madde) }}')">+ {{ $madde }}</x-filament::button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </details>

            @if ($t->gundem)
                <div class="flex flex-col gap-2">
                    @foreach ($t->gundem as $i => $madde)
                        @if ($duzenlenenGundemIndex === $i)
                            <div class="flex flex-wrap items-center gap-2" style="border:1px solid var(--primary);background:var(--info-bg);border-radius:10px;padding:.5rem .75rem">
                                <strong class="text-sm">{{ $i + 1 }}.</strong>
                                <input type="text" wire:model="gundemDuzenMetni" wire:keydown.enter="gundemGuncelle" style="{{ $girdi }};flex:1;min-width:12rem">
                                <x-filament::button size="xs" wire:click="gundemGuncelle">Güncelle</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="gundemDuzenlemeIptal">Vazgeç</x-filament::button>
                            </div>
                        @else
                            <div class="flex flex-wrap items-center gap-2" style="border:1px solid var(--border);border-radius:10px;padding:.5rem .75rem">
                                <span class="flex-1 text-sm" style="min-width:12rem"><strong>{{ $i + 1 }}.</strong> {{ $madde }}</span>
                                <x-filament::button size="xs" color="gray" icon="heroicon-o-chat-bubble-left-ellipsis" wire:click="kararFormuAc({{ $i }})">Karar yaz</x-filament::button>
                                <x-filament::button size="xs" color="gray" icon="heroicon-o-pencil" wire:click="gundemDuzenle({{ $i }})">Düzenle</x-filament::button>
                                <x-filament::icon-button icon="heroicon-o-x-mark" color="danger" size="sm" label="Sil" wire:click="gundemSil({{ $i }})" />
                            </div>
                        @endif
                    @endforeach
                </div>
            @else
                <p class="text-sm" style="color:var(--text-secondary)">Henüz gündem maddesi eklenmedi.</p>
            @endif

            @if ($kararGundemIndex !== null && isset($t->gundem[$kararGundemIndex]))
                <div class="mt-3" style="border:1px solid var(--primary);background:var(--info-bg);border-radius:12px;padding:.9rem">
                    <div class="mb-2 text-sm font-semibold">Karar: {{ $t->gundem[$kararGundemIndex] }}</div>
                    <textarea wire:model="yeniKararMetni" rows="2" placeholder="Karar metni" style="{{ $girdi }};font-family:inherit"></textarea>
                    <div class="mt-2 grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                        <input type="text" wire:model="yeniKararSorumlu" placeholder="Sorumlu" style="{{ $girdi }}">
                        <input type="date" wire:model="yeniKararTermin" style="{{ $girdi }}">
                        @if ($this->aiAktif)
                            <x-filament::button size="sm" color="gray" wire:click="kararAiOner">✨ AI öner</x-filament::button>
                        @endif
                    </div>
                    <div class="mt-2 flex gap-2">
                        <x-filament::button size="sm" wire:click="kararEkle">Karar ekle</x-filament::button>
                        <x-filament::button size="sm" color="gray" wire:click="$set('kararGundemIndex', null)">Vazgeç</x-filament::button>
                    </div>
                </div>
            @endif
        </x-filament::section>

        {{-- ÖNCEKİ TOPLANTILARDAN DEVREDEN KARARLAR --}}
        @php $devreden = $t->devredenKararlar(); @endphp
        @if ($devreden)
            <x-filament::section icon="heroicon-o-arrow-path">
                <x-slot name="heading">Önceki toplantılardan devreden kararlar ({{ count($devreden) }})</x-slot>
                <x-slot name="description">Kapanmamış kararlar otomatik gelir. Bu toplantıdaki durumu ve görüşme notunu girin; tutanağa işlenir, "Tamamlandı" yapılan karar sonraki toplantılara devretmez.</x-slot>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr style="color:var(--text-secondary);font-size:.75rem;text-transform:uppercase;letter-spacing:.05em">
                                <th class="px-3 py-2 text-left">Alındığı toplantı</th>
                                <th class="px-3 py-2 text-left" style="width:42%">Karar</th>
                                <th class="px-3 py-2 text-left">Sorumlu</th>
                                <th class="px-3 py-2 text-left">Termin</th>
                                <th class="px-3 py-2 text-left" style="width:1%;white-space:nowrap">Bu toplantıdaki durum</th>
                                <th class="px-3 py-2 text-left" style="width:22%">Görüşme notu</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($devreden as $d)
                                <tr wire:key="devreden-{{ $d['kaynak_id'] }}-{{ $d['id'] }}" style="border-top:1px solid var(--border-light);background:rgb(251 191 36 / .07)">
                                    <td class="px-3 py-2 whitespace-nowrap">{{ $d['kaynak_no'] ?: '—' }}<br><span style="font-size:.75rem;color:var(--text-secondary)">{{ $d['kaynak_tarih']?->format('d.m.Y') }}</span></td>
                                    <td class="px-3 py-2">@if ($d['gundem'])<span style="font-size:.75rem;color:var(--text-secondary)">{{ $d['gundem'] }}</span><br>@endif{{ $d['karar'] }}</td>
                                    <td class="px-3 py-2">{{ $d['sorumlu'] ?: '—' }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap" @if ($d['gecikti']) style="color:var(--mt-tehlike-koyu, #b91c1c);font-weight:600" @endif>
                                        {{ filled($d['termin']) ? \Illuminate\Support\Carbon::parse($d['termin'])->format('d.m.Y') : '—' }}
                                        @if ($d['gecikti'])<br><span style="font-size:.75rem">süresi geçti</span>@endif
                                    </td>
                                    <td class="px-3 py-2">
                                        <select x-on:change="$wire.devredenDurum({{ $d['kaynak_id'] }}, '{{ $d['id'] }}', $event.target.value)" style="{{ $girdi }};width:auto;padding:.25rem .45rem">
                                            @foreach (\App\Models\KurulToplantisi::KARAR_DURUMLARI as $kod => $ad)
                                                <option value="{{ $kod }}" @selected($d['durum'] === $kod)>{{ $ad }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="px-3 py-2">
                                        <textarea x-on:change="$wire.devredenNotu({{ $d['kaynak_id'] }}, '{{ $d['id'] }}', $event.target.value)" rows="2" placeholder="Görüşme notu" style="{{ $girdi }};font-family:inherit;min-width:8rem">{{ $d['not'] }}</textarea>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif

        {{-- KARARLAR --}}
        <x-filament::section icon="heroicon-o-check-circle">
            <x-slot name="heading">Kararlar ve takip ({{ count($t->kararlar ?? []) }})</x-slot>
            @if ($t->kararlar)
                <x-slot name="afterHeader">
                    <x-filament::button size="xs" color="info" icon="heroicon-o-arrow-right-circle" wire:click="tumKararlariDofAktar">
                        Tüm Açık Kararları DÖF'e Aktar
                    </x-filament::button>
                </x-slot>
            @endif

            @if ($t->kararlar)
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr style="color:var(--text-secondary);font-size:.75rem;text-transform:uppercase;letter-spacing:.05em">
                                <th class="px-3 py-2 text-left">Gündem</th>
                                <th class="px-3 py-2 text-left">Karar</th>
                                <th class="px-3 py-2 text-left">Sorumlu</th>
                                <th class="px-3 py-2 text-left">Termin</th>
                                <th class="px-3 py-2 text-left">Durum</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($t->kararlar as $i => $k)
                                <tr style="border-top:1px solid var(--border-light)">
                                    <td class="px-3 py-2">{{ $k['gundem_maddesi'] ?? '' }}</td>
                                    <td class="px-3 py-2">{{ $k['karar_metni'] ?? '' }}</td>
                                    <td class="px-3 py-2">{{ ($k['sorumlu'] ?? null) ?: '—' }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap">{{ ($k['termin'] ?? null) ?: '—' }}</td>
                                    <td class="px-3 py-2">
                                        <select x-on:change="$wire.kararDurumGuncelle({{ $i }}, $event.target.value)" style="{{ $girdi }};width:auto;padding:.25rem .45rem">
                                            <option value="beklemede" @selected(($k['durum'] ?? '') === 'beklemede')>Beklemede</option>
                                            <option value="devam_ediyor" @selected(($k['durum'] ?? '') === 'devam_ediyor')>Devam ediyor</option>
                                            <option value="tamamlandi" @selected(($k['durum'] ?? '') === 'tamamlandi')>Tamamlandı</option>
                                            <option value="ertelendi" @selected(($k['durum'] ?? '') === 'ertelendi')>Ertelendi</option>
                                        </select>
                                        @if (filled($k['kapanis_tarihi'] ?? null) && ($k['durum'] ?? '') === 'tamamlandi')
                                            <div style="font-size:.75rem;color:var(--text-secondary)">Kapanış: {{ \Illuminate\Support\Carbon::parse($k['kapanis_tarihi'])->format('d.m.Y') }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap">
                                        @if (filled($k['bulgu_id'] ?? null))
                                            <x-filament::badge color="success" size="sm" icon="heroicon-o-check-circle">DÖF'te</x-filament::badge>
                                        @else
                                            <x-filament::button size="xs" color="info" icon="heroicon-o-arrow-right-circle" wire:click="kararDofAktar({{ $i }})">DÖF Havuzuna Aktar</x-filament::button>
                                        @endif
                                        <x-filament::button size="xs" color="gray" icon="heroicon-o-pencil" wire:click="kararDuzenle({{ $i }})">Düzenle</x-filament::button>
                                        <x-filament::icon-button icon="heroicon-o-x-mark" color="danger" size="sm" label="Sil" wire:click="kararSil({{ $i }})" />
                                    </td>
                                </tr>
                                @if ($duzenlenenKararIndex === $i)
                                    <tr>
                                        <td colspan="6" class="p-2">
                                            <div style="border:1px solid var(--primary);background:var(--info-bg);border-radius:12px;padding:.9rem">
                                                <div class="mb-2 text-sm font-semibold">Kararı düzenle</div>
                                                <label style="{{ $etiket }}">Gündem maddesi</label>
                                                <input type="text" wire:model="yeniKararGundem" list="kurul-gundem-listesi" style="{{ $girdi }}">
                                                <datalist id="kurul-gundem-listesi">
                                                    @foreach ($t->gundem ?? [] as $g)<option value="{{ $g }}"></option>@endforeach
                                                </datalist>
                                                <label style="{{ $etiket }};margin-top:.5rem;display:block">Karar metni</label>
                                                <textarea wire:model="yeniKararMetni" rows="3" placeholder="Karar metni" style="{{ $girdi }};font-family:inherit"></textarea>
                                                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                                    <input type="text" wire:model="yeniKararSorumlu" placeholder="Sorumlu" style="{{ $girdi }}">
                                                    <input type="date" wire:model="yeniKararTermin" style="{{ $girdi }}">
                                                </div>
                                                <div class="mt-2 flex gap-2">
                                                    <x-filament::button size="sm" wire:click="kararGuncelle">Güncelle</x-filament::button>
                                                    <x-filament::button size="sm" color="gray" wire:click="kararDuzenlemeIptal">Vazgeç</x-filament::button>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm" style="color:var(--text-secondary)">Henüz karar alınmadı — bir gündem maddesinden "Karar yaz" ile ekleyin.</p>
            @endif
        </x-filament::section>

        {{-- MUHALEFET ŞERHLERİ (İSG Kurulları Yönetmeliği m.9/5) --}}
        <x-filament::section icon="heroicon-o-scale">
            <x-slot name="heading">Muhalefet Şerhleri ({{ count($t->serhler ?? []) }})</x-slot>
            <x-slot name="description">İSG Kurulları Yönetmeliği m.9/5 uyarınca alınan kararlara katılmayan kurul üyelerinin yazılı muhalefet şerhleri; tutanak PDF ve Word çıktısında ayrı bölüm olarak basılır.</x-slot>

            @if (! empty($t->serhler))
                <div class="mb-3 flex flex-col gap-2">
                    @foreach ($t->serhler as $si => $s)
                        <div style="border:1px solid rgb(217 119 6 / .45);background:rgb(251 191 36 / .08);border-radius:10px;padding:.65rem .85rem">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="text-sm font-semibold" style="color:var(--mt-uyari-koyu, #92400e)">
                                    ⚖️ {{ $s['uye_ad'] ?? '—' }}
                                    <span style="font-weight:400;font-size:.78rem;color:var(--text-secondary)">({{ $s['uye_gorev'] ?? 'Kurul Üyesi' }}) · Karar: {{ $s['karar_no'] ?? 'Genel' }} · {{ $s['tarih'] ?? '' }}</span>
                                </div>
                                @if ($t->durum !== 'tamamlandi')
                                    <x-filament::icon-button icon="heroicon-o-x-mark" color="danger" size="sm" label="Sil" wire:click="serhSil({{ $si }})" />
                                @endif
                            </div>
                            <div class="mt-1 text-sm" style="white-space:pre-line">{{ $s['metin'] ?? '' }}</div>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="grid gap-2 sm:grid-cols-3">
                <div>
                    <label style="{{ $etiket }}">Şerh Koyan Üye *</label>
                    <input type="text" wire:model="yeniSerhUye" list="kurul-serh-uyeler" placeholder="Üye adı seçin veya yazın" style="{{ $girdi }}">
                    <datalist id="kurul-serh-uyeler">
                        @foreach (($t->katilimcilar ?? []) as $k)
                            @if (filled($k['ad_soyad'] ?? null))<option value="{{ $k['ad_soyad'] }}"></option>@endif
                        @endforeach
                    </datalist>
                </div>
                <div>
                    <label style="{{ $etiket }}">İlgili Karar No / Konu</label>
                    <input type="text" wire:model="yeniSerhKararNo" placeholder="Örn: Karar #2 veya Genel" style="{{ $girdi }}">
                </div>
                <div class="flex items-end">
                    <x-filament::button size="sm" color="warning" icon="heroicon-o-plus" wire:click="serhEkle">Muhalefet Şerhi İşle</x-filament::button>
                </div>
                <div class="sm:col-span-3">
                    <label style="{{ $etiket }}">Şerh Gerekçesi *</label>
                    <textarea wire:model="yeniSerhMetni" rows="2" placeholder="Karara katılmama gerekçesi ve önerilen alternatif önlem..." style="{{ $girdi }};font-family:inherit"></textarea>
                </div>
            </div>
        </x-filament::section>

        {{-- SÜRÜM VE KESİNLEŞTİRME GEÇMİŞİ (Denetim İzi) --}}
        @if (! empty($t->surum_gecmisi))
            <x-filament::section icon="heroicon-o-clock" collapsible collapsed>
                <x-slot name="heading">Sürüm & Kesinleştirme Geçmişi ({{ count($t->surum_gecmisi) }} kayıt)</x-slot>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead>
                            <tr style="color:var(--text-secondary);text-transform:uppercase">
                                <th class="px-2 py-1 text-left">Sürüm</th>
                                <th class="px-2 py-1 text-left">Rev</th>
                                <th class="px-2 py-1 text-left">İşlem</th>
                                <th class="px-2 py-1 text-left">Açıklama</th>
                                <th class="px-2 py-1 text-left">Özet</th>
                                <th class="px-2 py-1 text-left">Bütünlük Kodu</th>
                                <th class="px-2 py-1 text-left">Kullanıcı / Zaman</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (array_reverse($t->surum_gecmisi) as $sg)
                                <tr style="border-top:1px solid var(--border-light)">
                                    <td class="px-2 py-1 font-bold">#{{ $sg['surum_no'] ?? '?' }}</td>
                                    <td class="px-2 py-1">Rev.{{ $sg['revizyon_no'] ?? '00' }}</td>
                                    <td class="px-2 py-1">{{ $sg['tur'] ?? '' }}</td>
                                    <td class="px-2 py-1">{{ $sg['gerekce'] ?? '—' }}</td>
                                    <td class="px-2 py-1">{{ $sg['karar_sayisi'] ?? 0 }} karar · {{ $sg['serh_sayisi'] ?? 0 }} şerh</td>
                                    <td class="px-2 py-1 font-mono">{{ $sg['ozet_hash'] ?? '—' }}</td>
                                    <td class="px-2 py-1">{{ $sg['kullanici'] ?? '' }} · {{ $sg['zaman'] ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
