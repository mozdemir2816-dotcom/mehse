@php
    $mor = 'var(--mt-vurgu, rgb(37 99 235))';
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    $rol = $this->rol;
    $grad = 'linear-gradient(135deg, rgb(37 99 235), rgb(29 78 216))';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Firma ve görev tipini seçin, üye bilgilerini girin; "PDF İndir" ile 6331 sayılı Kanun ve
        ilgili yönetmelikler kapsamındaki görevlendirme yazısını oluşturun.
    </p>

    <p style="font-size:.78rem;color:rgb(107 114 128)">Söndürme, kurtarma, koruma ve ilk yardım ekiplerinin atama yazıları artık <a href="{{ \App\Filament\Pages\AcilDurumEkipleri::getUrl(['firma' => $this->firmaId]) }}" style="color:rgb(15 118 110);font-weight:600">Acil Durum Ekipleri</a> sayfasındaki ekip kartından alınır (ekibe eklenen personelle aynı kayıt).</p>

    @if ($rolAnahtari === 'calisan_temsilcisi')
        @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'calisan_temsilcisi'])
    @elseif ($rolAnahtari === 'isg_kurulu')
        @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'isg_kurulu'])
    @endif

    {{-- SEKME PİLLERİ --}}
    <div style="display:flex;gap:.4rem;flex-wrap:wrap;background:rgb(107 114 128 / .06);padding:.5rem;border-radius:9999px">
        @foreach ($this->gorunenRoller as $anahtar => $r)
            @php $secili = $rolAnahtari === $anahtar; @endphp
            <button type="button" wire:click="$set('rolAnahtari','{{ $anahtar }}')"
                style="display:inline-flex;align-items:center;gap:.35rem;padding:.45rem .9rem;border-radius:9999px;cursor:pointer;font-size:.78rem;font-weight:600;border:none;white-space:nowrap;
                    color:{{ $secili ? '#fff' : 'inherit' }};
                    background:{{ $secili ? $grad : 'transparent' }}">
                @if ($r['ikon'] ?? null)
                    <x-filament::icon :icon="$r['ikon']" style="width:1rem;height:1rem"/>
                @endif
                {{ $r['ad'] }}
            </button>
        @endforeach
    </div>

    {{-- BAŞLIK BANNER --}}
    <div style="{{ $kutu }};background:{{ $grad }};color:#fff;border:none;display:flex;align-items:center;gap:.6rem">
        <x-filament::icon icon="heroicon-o-document-text" style="width:1.4rem;height:1.4rem"/>
        <span style="font-size:1.05rem;font-weight:800">{{ $rol['ad'] ?? '' }} Atama Yazısı</span>
    </div>

    {{-- 1. FİRMA BİLGİLERİ --}}
    <x-filament::section icon="heroicon-o-building-office" icon-color="primary">
        <x-slot name="heading">1. Firma Bilgileri</x-slot>

        <div class="mehse-izgara">
            <div>
                <label class="mehse-etiket">Firma Seçin <span class="mehse-hata">*</span></label>
                <select wire:model.live="firmaId"
                    class="mehse-girdi">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mehse-etiket">Tarih</label>
                <input type="date" wire:model="tarih"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">İşveren / İşveren Vekili</label>
                <input type="text" wire:model="isverenVekiliAdi" placeholder="İşveren / vekili adı"
                    class="mehse-girdi">
            </div>
        </div>
    </x-filament::section>

    @if ($this->firma)
        @php
            $tonRenk = ['yesil' => '#16a34a', 'sari' => '#d97706', 'kirmizi' => '#dc2626', 'mavi' => '#2563eb', 'notr' => '#64748b'];
        @endphp
        <div class="acil-kpi-grid">
            @foreach ($this->ustKpi as $kart)
                <div class="acil-kpi" style="border-top-color:{{ $tonRenk[$kart['ton']] ?? 'var(--mt-vurgu, #2563eb)' }}">
                    <div class="acil-kpi-lbl">{{ $kart['etiket'] }}</div>
                    <div class="acil-kpi-val" style="font-size:1.25rem">{{ $kart['deger'] }}</div>
                    <div class="acil-kpi-sub">{{ $kart['alt'] }}</div>
                </div>
            @endforeach
        </div>

        {{-- 2. ÜYE BİLGİLERİ --}}
        <x-filament::section icon="heroicon-o-user-group" icon-color="primary">
            <x-slot name="heading">2. {{ $rol['ad'] ?? '' }} — Üye Bilgileri</x-slot>
            <x-slot name="description">{{ $rol['aciklama'] ?? '' }}</x-slot>

            @if (! $this->ekipMi)
                @if ($this->topluMu)
                    @php
                        $kaynaklar = [
                            'İş Güvenliği Uzmanı' => 'Firma düzenleme sayfasından İGU atayın.',
                            'İşyeri Hekimi' => 'Firma düzenleme sayfasından işyeri hekimi atayın.',
                            'Çalışan Temsilcisi' => 'Önce "Çalışan Temsilcisi" atama yazısı çıkarın (veya Çalışan Temsilcisi Seçimi yapın).',
                            'Bilgi Sahibi Çalışan' => 'Önce "Bilgi Sahibi Çalışan" atama yazısı çıkarın.',
                        ];
                    @endphp
                    <div style="font-weight:600;font-size:.82rem;margin-bottom:.4rem">Sistemden Otomatik Gelen Üyeler</div>
                    <div class="overflow-x-auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.8rem;margin-bottom:1rem">
                        @foreach ($kaynaklar as $gorev => $ipucu)
                            @php $kisiler = $this->otomatikEkip[$gorev] ?? []; @endphp
                            <tr>
                                <td style="padding:.35rem .5rem;border-bottom:1px solid rgb(107 114 128 / .2);font-weight:600;width:34%">{{ $gorev }}</td>
                                <td style="padding:.35rem .5rem;border-bottom:1px solid rgb(107 114 128 / .2)">
                                    @forelse ($kisiler as $k)
                                        <div>✓ {{ $k['ad_soyad'] }} @if ($k['gorev']) <span class="mehse-soluk-metin">— {{ $k['gorev'] }}</span> @endif</div>
                                    @empty
                                        <span style="color:var(--mt-uyari, #d97706)">Kayıt yok — {{ $ipucu }}</span>
                                    @endforelse
                                </td>
                            </tr>
                        @endforeach
                    </table>
                    </div>
                    <div style="font-weight:600;font-size:.82rem;margin-bottom:.4rem">Destek Elemanı</div>
                @endif
                <div class="mehse-izgara">
                    <div>
                        <label class="mehse-etiket">Hızlı Çalışan Seç</label>
                        <select wire:model.live="tekHizliSecId"
                            class="mehse-girdi">
                            <option value="">— Çalışan yok (elle girin) —</option>
                            @foreach ($this->calisanlar as $c)
                                <option value="{{ $c->id }}">{{ $c->ad_soyad }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mehse-etiket">Ad Soyad @unless ($this->topluMu)<span class="mehse-hata">*</span>@endunless</label>
                        <input type="text" wire:model="tekAdSoyad"
                            class="mehse-girdi">
                    </div>
                    <div>
                        <label class="mehse-etiket">T.C. Kimlik No</label>
                        <input type="text" wire:model="tekTc"
                            class="mehse-girdi">
                    </div>
                    <div>
                        <label class="mehse-etiket">Görev / Unvan</label>
                        <input type="text" wire:model="tekGorev"
                            class="mehse-girdi">
                    </div>
                    <div>
                        <label class="mehse-etiket">Görev Başlangıç Tarihi</label>
                        <input type="date" wire:model="gorevBaslangic"
                            class="mehse-girdi">
                    </div>
                    <div>
                        <label class="mehse-etiket">Görev Bitiş Tarihi (Opsiyonel)</label>
                        <input type="date" wire:model="gorevBitis"
                            class="mehse-girdi">
                    </div>
                </div>
                @if ($rolAnahtari === 'calisan_temsilcisi')
                    <label style="display:flex;align-items:center;gap:.4rem;font-size:.82rem;cursor:pointer;margin-top:.75rem">
                        <input type="checkbox" wire:model="basTemsilci"> Baş Çalışan Temsilcisi
                    </label>
                @endif
            @else
                @if ($rolAnahtari === 'isg_kurulu')
                    <div style="margin-bottom:1rem">
                        <div style="font-weight:600;font-size:.82rem;margin-bottom:.4rem">İSG Profesyonelleri (Otomatik)</div>
                        @if ($this->firmaProfesyonelleri->isEmpty())
                            <p style="font-size:.8rem;color:rgb(107 114 128)">
                                Bu firmaya İGU / İşyeri Hekimi / DSP atanmamış —
                                <a href="{{ \App\Filament\Resources\IsgProfesyonelis\IsgProfesyoneliResource::getUrl() }}" style="color:{{ $mor }};text-decoration:underline">İSG Profesyonelleri</a>
                                panelinden ekleyip Firma düzenleme sayfasından atayın.
                            </p>
                        @else
                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.35rem">
                                @foreach ($this->firmaProfesyonelleri as $p)
                                    @php $psecili = in_array($p->id, $secilenProfesyonelIdler, true); @endphp
                                    <button type="button" wire:click="profesyonelToggle({{ $p->id }})"
                                        style="text-align:left;padding:.45rem .6rem;border-radius:.4rem;cursor:pointer;font-size:.8rem;color:inherit;
                                            border:1px solid {{ $psecili ? $mor : 'rgb(107 114 128 / .3)' }};
                                            background:{{ $psecili ? 'rgb(37 99 235 / .08)' : 'transparent' }}">
                                        {{ $psecili ? '☑' : '☐' }} {{ $p->ad_soyad }}
                                        <span class="mehse-soluk-metin">— {{ $p->tipEtiketi() }}</span>
                                        @if ($p->kase_gorseli) <span title="Kaşe yüklü">🖋️</span> @endif
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
                    <div class="mehse-etiket">Ekip Üyeleri</div>
                    @if ($rolAnahtari === 'isg_kurulu')
                        <div style="display:flex;gap:.4rem">
                            <x-filament::button size="xs" color="primary" wire:click="kurulOtomatikSec">Sistemden Otomatik Seç</x-filament::button>
                            <x-filament::button size="xs" color="gray" wire:click="firmaProfilindenDoldur">Tüm Çalışanları Seç</x-filament::button>
                        </div>
                    @endif
                </div>

                @if ($rolAnahtari === 'isg_kurulu')
                    <p style="font-size:.75rem;color:rgb(107 114 128);margin:-.2rem 0 .5rem">Kurul Üyeleri, işveren vekili ve çalışan temsilcisi atamalarındaki kişiler otomatik seçili ve kurul görevi atanmış gelir; listeden tıklayarak ekleyip çıkarabilirsiniz.</p>
                @endif

                @if ($this->calisanlar->isEmpty())
                    <p style="font-size:.82rem;color:rgb(107 114 128)">Bu firmaya kayıtlı aktif çalışan bulunamadı — önce Çalışanlar sekmesinden ekleyin.</p>
                @else
                    <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-bottom:.6rem">
                        <input type="search" wire:model.live.debounce.250ms="calisanArama" placeholder="Personel ara (ad, T.C., görev)..."
                            class="mehse-girdi" style="max-width:20rem;padding:.38rem .65rem">
                        <span class="acil-pill" style="background:rgb(37 99 235 / .12);color:var(--mt-vurgu, #2563eb)">Seçili: {{ count($secilenCalisanIdler) }} / {{ $this->calisanlar->count() }}</span>
                    </div>
                    {{-- Kurul görevi listesi olan kutular geniş: ad+görev üstte, görev seçimi + baş üye yıldızı alt satırda (sayfaya sığsın). --}}
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax({{ $rolAnahtari === 'isg_kurulu' ? '300px' : '240px' }},1fr));gap:.35rem;max-height:24rem;overflow-y:auto;padding-right:.2rem">
                        @foreach ($this->filtrelenmisCalisanlar as $c)
                            @php $secili = in_array($c->id, $secilenCalisanIdler, true); @endphp
                            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.3rem;min-width:0;padding:.45rem .3rem;border-radius:.4rem;
                                border:1px solid {{ $secili ? $mor : 'rgb(107 114 128 / .3)' }};
                                background:{{ $secili ? 'rgb(37 99 235 / .08)' : 'transparent' }}">
                                <button type="button" wire:click="calisanToggle({{ $c->id }})" style="flex:1 1 {{ $secili && $rolAnahtari === 'isg_kurulu' ? '100%' : '0' }};min-width:0;overflow-wrap:anywhere;text-align:left;background:none;border:none;cursor:pointer;font-size:.8rem;color:inherit">
                                    {{ $secili ? '☑' : '☐' }} {{ $c->ad_soyad }}
                                    @if ($c->gorev) <span class="mehse-soluk-metin">— {{ $c->gorev }}</span> @endif
                                </button>
                                @if ($secili && $rolAnahtari === 'isg_kurulu')
                                    <select wire:model="kurulGorevleri.{{ $c->id }}"
                                        style="flex:1 1 0;min-width:0;font-size:.75rem;padding:.2rem .3rem;border-radius:.3rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                                        <option value="">Kurul görevi seç</option>
                                        @foreach ($this->kurulGorevSecenekleri as $ganahtar => $gad)
                                            <option value="{{ $ganahtar }}">{{ $gad }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                @if ($secili)
                                    <button type="button" wire:click="basUyeSec({{ $c->id }})" title="Baş üye"
                                        style="background:none;border:none;cursor:pointer;font-size:.9rem;color:{{ $basUyeId === $c->id ? 'var(--mt-uyari, #b45309)' : 'rgb(107 114 128 / .4)' }}">★</button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            @endif
        </x-filament::section>

        {{-- 3. GEÇMİŞ KAYITLAR --}}
        @if ($this->gecmisKayitlar->isNotEmpty())
            <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                <x-slot name="heading">Geçmiş Atama Yazıları ({{ $this->gecmisKayitlar->count() }})</x-slot>
                <x-slot name="afterHeader">
                    <select wire:model.live="gecmisRolFiltre" class="mehse-girdi" style="width:auto;padding:.28rem .55rem;font-size:.76rem">
                        <option value="">Tüm Roller</option>
                        @foreach ($this->roller as $rk => $rv)
                            <option value="{{ $rk }}">{{ $rv['ad'] }}</option>
                        @endforeach
                    </select>
                </x-slot>
                <div class="overflow-x-auto">
                <table class="mehse-tablo">
                    <tr>
                        <th class="mehse-th">Doküman No</th>
                        <th class="mehse-th">Görev Tipi</th>
                        <th class="mehse-th">Tarih</th>
                        <th class="mehse-th">Görevlendirilenler</th>
                        <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                    </tr>
                    @foreach ($this->gecmisKayitlar->when($gecmisRolFiltre !== '', fn ($c) => $c->where('rol_anahtari', $gecmisRolFiltre)) as $k)
                        @php
                            $adlar = collect($k->uyeler ?? [])->pluck('ad_soyad')->filter()->values();
                        @endphp
                        <tr>
                            <td class="mehse-td" style="white-space:nowrap;font-weight:600">{{ $k->dokuman_no }}</td>
                            <td class="mehse-td">{{ $k->rolEtiketi() }}</td>
                            <td class="mehse-td" style="white-space:nowrap">{{ $k->tarih?->format('d.m.Y') }}</td>
                            <td class="mehse-td">
                                <strong>{{ $adlar->count() }} kişi</strong>
                                @if ($adlar->isNotEmpty())
                                    <span class="mehse-soluk-metin"> — {{ $adlar->take(3)->implode(', ') }}{{ $adlar->count() > 3 ? ' +'.($adlar->count() - 3) : '' }}</span>
                                @endif
                            </td>
                            <td style="padding:.35rem .5rem;text-align:right;white-space:nowrap">
                                <x-filament::button size="xs" color="danger" wire:click="gecmisPdf({{ $k->id }})">PDF</x-filament::button>
                                @if (\App\Support\AtamaYazisiWordUretici::sablonVarMi($k->rol_anahtari))
                                    <x-filament::button size="xs" color="info" wire:click="gecmisWord({{ $k->id }})">Word</x-filament::button>
                                @endif
                                <x-filament::button size="xs" color="gray" wire:click="gecmisSil({{ $k->id }})" wire:confirm="{{ $k->dokuman_no }} numaralı atama yazısı silinsin mi?">Sil</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
                </div>
            </x-filament::section>
        @endif
    @else
        @include('filament.components.firma-sec-bos')
    @endif

    {{-- BİLGİ: tüm görev tiplerinin yasal dayanağı --}}
    <div style="{{ $kutu }};background:rgb(59 130 246 / .06);border-color:rgb(59 130 246 / .25)">
        <div style="display:flex;align-items:center;gap:.5rem;font-weight:700;color:rgb(37 99 235);margin-bottom:.5rem">
            <x-filament::icon icon="heroicon-o-information-circle" style="width:1.15rem;height:1.15rem"/>
            Bilgi
        </div>
        <ul style="margin:0;padding-left:1.1rem;font-size:.78rem;opacity:.85;display:flex;flex-direction:column;gap:.4rem">
            @foreach ($this->gorunenRoller as $r)
                <li><strong>{{ $r['ad'] }}:</strong> {{ $r['aciklama'] }}</li>
            @endforeach
        </ul>
    </div>
</x-filament-panels::page>
