@php
    $konular = config('isg.acil_durum.konular');
    $cerceveler = config('isg.acil_durum.kapak_cerceveleri');
    $ekipler = config('isg.acil_durum.ekipler');
    $afisler = config('isg.acil_durum.afisler');
    $sablonlar = config('isg.acil_durum.word_sablonlari');
    $ornekMetinler = config('isg.acil_durum.ornek_metinler', []);
    $mor = 'var(--mt-vurgu, rgb(37 99 235))';
    $kirmizi = 'var(--mt-tehlike-parlak, rgb(239 68 68))';
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    $alan = 'width:100%;padding:.45rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $lb = 'display:block;font-size:.78rem;font-weight:600;margin-bottom:.2rem';
    $kucukAlan = $alan.';padding:.3rem .4rem;font-size:.75rem';
    $adimlar = \App\Filament\Pages\AcilDurumPlani::ADIMLAR;
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Acil Durum Eylem Planı 4 adımda hazırlanır. Senaryolar firmanın NACE kodundan, resmî kurum telefonları adresinden
        otomatik gelir; siz yalnız eksik saha bilgilerini (şalter, vana, toplanma yeri…) girersiniz. 6331 SK kapsamında her işyerinde zorunludur.
    </p>

    @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'acil_durum_plani'])

    @if ($this->hekimMi())
        <div role="status" style="border:1px solid rgb(37 99 235 / .38);background:rgb(37 99 235 / .06);border-radius:.75rem;padding:.7rem 1rem;font-size:.84rem;margin-bottom:.75rem">
            <strong>İşyeri Hekimi (Salt-Okunur Erişim):</strong>
            Atandığınız firmaların Acil Durum Eylem Planlarını (ADEP) inceleyebilir, PDF / Word çıktısını indirebilirsiniz. Plan düzenleme, kaydetme ve tebliğ gönderimi kapalıdır.
        </div>
    @endif

    @if ($this->firma && ($kpi = $this->ustKpi))
        @php
            $tPer = $kpi['tatbikat'];
            $hazRenk = $kpi['hazirlik_yuzde'] >= 80 ? '#15803d' : ($kpi['hazirlik_yuzde'] >= 50 ? '#b45309' : '#dc2626');
            $gecRenk = $kpi['kalan_gun'] === null ? '#64748b' : ($kpi['kalan_gun'] < 0 ? '#dc2626' : ($kpi['kalan_gun'] <= 60 ? '#b45309' : '#15803d'));
            $tatRenk = $tPer['gecikti'] ? '#dc2626' : ($tPer['uyumlu'] ? '#15803d' : '#b45309');
        @endphp
        <div class="acil-kpi-grid">
            <div class="acil-kpi" style="border-top-color:{{ $hazRenk }}">
                <div class="acil-kpi-lbl">ADEP Hazırlık Oranı</div>
                <div style="display:flex;align-items:baseline;justify-content:space-between">
                    <span class="acil-kpi-val" style="color:{{ $hazRenk }}">%{{ $kpi['hazirlik_yuzde'] }}</span>
                    <span style="font-size:.7rem;font-weight:700;color:{{ $hazRenk }}">{{ $kpi['hazirlik_durum'] }}</span>
                </div>
                <div style="height:5px;border-radius:9999px;background:rgb(148 163 184 / .25);margin-top:.3rem;overflow:hidden">
                    <div style="height:100%;width:{{ min(100, $kpi['hazirlik_yuzde']) }}%;background:{{ $hazRenk }};border-radius:9999px"></div>
                </div>
            </div>

            <div class="acil-kpi" style="border-top-color:{{ $gecRenk }}">
                <div class="acil-kpi-lbl">Geçerlilik &amp; Belge Künyesi</div>
                <div class="acil-kpi-val" style="font-size:1.25rem;color:{{ $gecRenk }}">{{ $kpi['gecerlilik_tarihi'] }}</div>
                <div class="acil-kpi-sub">
                    <strong>{{ $kpi['dokuman_no'] }}</strong> ·
                    @if ($kpi['kalan_gun'] !== null)
                        {{ $kpi['kalan_gun'] < 0 ? abs($kpi['kalan_gun']).' gün geçti' : $kpi['kalan_gun'].' gün kaldı' }}
                    @else
                        Tarih bekleniyor
                    @endif
                    · <span style="font-family:monospace">SHA:{{ $kpi['hash_kisa'] }}</span>
                </div>
            </div>

            <div class="acil-kpi" style="border-top-color:{{ $kpi['ekip_tam'] >= $kpi['ekip_toplam'] ? 'var(--mt-basari, #15803d)' : 'var(--mt-uyari, #b45309)' }}">
                <div class="acil-kpi-lbl">Acil Durum Ekipleri</div>
                <div style="display:flex;align-items:baseline;justify-content:space-between">
                    <span class="acil-kpi-val">{{ $kpi['ekip_tam'] }} / {{ $kpi['ekip_toplam'] }}</span>
                    <a href="{{ \App\Filament\Pages\AcilDurumEkipleri::getUrl(['firma' => $this->firmaId]) }}" style="font-size:.7rem;font-weight:700;color:var(--mt-vurgu, #2563eb)">Ekipleri Yönet →</a>
                </div>
                <div class="acil-kpi-sub">Toplam {{ $kpi['ekip_uye'] }} görevli destek elemanı</div>
            </div>

            <div class="acil-kpi" style="border-top-color:{{ $tatRenk }}">
                <div class="acil-kpi-lbl">Tatbikat Durumu ({{ $tPer['maden'] ? 'Maden · 6 Ay' : 'Yıllık · 12 Ay' }})</div>
                <div style="display:flex;align-items:baseline;justify-content:space-between">
                    <span class="acil-kpi-val" style="font-size:1.2rem;color:{{ $tatRenk }}">
                        {{ $tPer['sonraki_tatbikat'] ? $tPer['sonraki_tatbikat']->format('d.m.Y') : 'Kayıt Yok' }}
                    </span>
                    <a href="{{ \App\Filament\Pages\TatbikatTutanagi::getUrl(['firma' => $this->firmaId]) }}" style="font-size:.7rem;font-weight:700;color:var(--mt-vurgu, #2563eb)">Tatbikat →</a>
                </div>
                <div class="acil-kpi-sub">
                    @if ($tPer['son_tatbikat'])
                        Son: {{ $tPer['son_tatbikat']->format('d.m.Y') }} · {{ $tPer['gecikti'] ? abs($tPer['kalan_gun']).' gün gecikti' : $tPer['kalan_gun'].' gün kaldı' }}
                    @else
                        {{ $tPer['periyot_etiketi'] }}
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- KAYITLI PLANLAR — varsayılan kapalı akordeon --}}
    @php
        $pf = $this->portfoy;
        $pfSay = ['toplam' => $pf->filter(fn ($r) => $r['kontrol'])->count(), 'hazir' => $pf->filter(fn ($r) => ($r['kontrol']['durum'] ?? null) === 'hazir')->count(),
            'aksiyon' => $pf->filter(fn ($r) => ($r['kontrol']['durum'] ?? null) === 'aksiyon')->count(), 'gozden' => $pf->filter(fn ($r) => ($r['kontrol']['durum'] ?? null) === 'gozden_gecirme')->count()];
    @endphp
    <x-filament::section icon="heroicon-o-folder-open" icon-color="danger" collapsible collapsed>
        <x-slot name="heading">Kayıtlı Planlar ve Hazırlık Durumu ({{ $pf->count() }})</x-slot>
        <x-slot name="description">{{ $pfSay['toplam'] }} plan · {{ $pfSay['hazir'] }} hazır · {{ $pfSay['aksiyon'] }} aksiyon gerekli · {{ $pfSay['gozden'] }} gözden geçirme — açmak için tıklayın</x-slot>
        <x-slot name="afterHeader"><x-filament::button size="sm" color="gray" icon="heroicon-o-table-cells" wire:click="portfoyExcel">Excel dışa aktar</x-filament::button></x-slot>
        <div style="font-size:.75rem;color:rgb(107 114 128);margin-bottom:.6rem">Hazırlık düzeyi hukuki uygunluk beyanı değildir; saha doğrulaması, işveren onayı, ekip eğitimleri ve tatbikat kayıtları ayrıca tamamlanmalıdır.</div>
        <div style="max-height:320px;overflow:auto">
            <table style="width:100%;border-collapse:collapse;font-size:.8rem">
                @foreach ($pf as $r)
                    @php $k = $r['kontrol']; $renk = ['hazir' => 'rgb(21 128 61)', 'aksiyon' => 'rgb(180 83 9)', 'gozden_gecirme' => 'rgb(220 38 38)'][$k['durum'] ?? ''] ?? 'rgb(107 114 128)'; @endphp
                    <tr style="border-top:1px solid rgb(107 114 128 / .12)">
                        <td style="padding:.35rem .4rem">{{ $r['firma']->unvan }}</td>
                        <td style="padding:.35rem .4rem;white-space:nowrap;color:{{ $renk }};font-weight:700">{{ $k ? \App\Support\AcilDurumHazirlik::DURUM_ETIKET[$k['durum']].' · %'.$k['yuzde'] : 'Plan yok' }}</td>
                        <td style="padding:.35rem .4rem;white-space:nowrap;color:rgb(107 114 128)">{{ $r['plan']?->gecerlilik_tarihi ? 'Gözden geçirme '.$r['plan']->gecerlilik_tarihi->format('d.m.Y') : '' }}</td>
                        <td style="padding:.35rem .4rem;text-align:right"><a href="{{ \App\Filament\Pages\AcilDurumPlani::getUrl(['firma' => $r['firma']->id]) }}" style="color:rgb(37 99 235);font-size:.75rem">{{ $k ? 'Aç →' : 'Plan oluştur →' }}</a></td>
                    </tr>
                @endforeach
            </table>
        </div>
    </x-filament::section>

    {{-- ADIM ÇUBUĞU --}}
    @php
        $eksikSoru = $this->firma ? $this->eksikSorular() : [];
        $h = $this->firma ? $this->hazirlik : null;
        $kurumSayisi = collect($this->uygulama['iletisim'] ?? [])->reject(fn ($i) => trim((string) ($i['telefon'] ?? '')) === '112')->count();
        $durumlar = [
            1 => $this->firma ? count($this->konular).' senaryo' : 'firma seçin',
            2 => $this->firma ? ($eksikSoru ? count($eksikSoru).' eksik' : 'tamam ✓') : '',
            3 => $this->firma ? $kurumSayisi.' kurum' : '',
            4 => $h ? '%'.$h['yuzde'] : '',
        ];
    @endphp
    <div style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.4rem" role="tablist">
        @foreach ($adimlar as $no => $ad)
            @php $aktif = $adim === $no; $kilitli = $no > 1 && ! $this->firma; @endphp
            <button type="button" role="tab" aria-selected="{{ $aktif ? 'true' : 'false' }}" wire:click="adimaGit({{ $no }})" @disabled($kilitli)
                style="text-align:left;padding:.6rem .75rem;border-radius:.6rem;cursor:{{ $kilitli ? 'not-allowed' : 'pointer' }};opacity:{{ $kilitli ? .5 : 1 }};
                    border:2px solid {{ $aktif ? 'var(--mt-tehlike, #e11d48)' : 'rgb(107 114 128 / .25)' }};background:{{ $aktif ? 'var(--mt-tehlike-zemin, #fff1f2)' : 'transparent' }}">
                <div style="display:flex;align-items:center;gap:.45rem">
                    <span style="flex:none;width:1.5rem;height:1.5rem;border-radius:9999px;display:grid;place-items:center;font-size:.75rem;font-weight:800;color:#fff;background:{{ $aktif ? 'var(--mt-tehlike, #e11d48)' : 'rgb(107 114 128 / .6)' }}">{{ $no }}</span>
                    <span style="font-weight:700;font-size:.82rem;color:{{ $aktif ? 'var(--mt-tehlike-koyu, #9f1239)' : 'inherit' }}">{{ $ad }}</span>
                </div>
                <div style="font-size:.75rem;color:rgb(107 114 128);margin:.2rem 0 0 1.95rem">{{ $durumlar[$no] }}</div>
            </button>
        @endforeach
    </div>

    {{-- Firma seçilince resmî kurum telefonları arka planda (ayrı istekle) aranır --}}
    @if ($this->firma && $this->iletisimOtomatikGerekli())
        <div wire:key="iletisim-oto-{{ $this->firmaId }}" x-data x-init="$wire.iletisimOtomatikBul()"
            style="display:flex;align-items:center;gap:.5rem;font-size:.78rem;padding:.45rem .7rem;border-radius:.5rem;background:rgb(37 99 235 / .07);border:1px solid rgb(37 99 235 / .25)">
            <x-filament::loading-indicator style="width:1rem;height:1rem" />
            Adrese göre en yakın hastane, itfaiye, emniyet, kaymakamlık, elektrik ve doğalgaz arıza telefonları arka planda aranıyor…
        </div>
    @endif

    {{-- ==================== ADIM 1 — FİRMA & SENARYOLAR ==================== --}}
    @if ($adim === 1)
        <x-filament::section icon="heroicon-o-building-office-2" icon-color="danger">
            <x-slot name="heading">Firma & Rapor Bilgileri</x-slot>

            <div class="mehse-izgara">
                <div>
                    <label class="mehse-etiket">Firma Seçin <span class="mehse-hata">*</span></label>
                    <select wire:model.live="firmaId" style="margin-top:.3rem;{{ $alan }};padding:.55rem .75rem">
                        <option value="">— Firma seçin —</option>
                        @foreach ($this->firmalar as $id => $ad)
                            <option value="{{ $id }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mehse-etiket">Rapor Tarihi <span class="mehse-hata">*</span></label>
                    <input type="date" wire:model="raporTarihi" style="margin-top:.3rem;{{ $alan }}">
                </div>
                <div>
                    <label class="mehse-etiket">Geçerlilik / Gözden Geçirme</label>
                    <div style="margin-top:.3rem;{{ $alan }};color:rgb(107 114 128)">{{ $this->plan()?->gecerlilik_tarihi?->format('d.m.Y') ?? 'Kaydedince hesaplanır' }}</div>
                </div>
                <div>
                    <label class="mehse-etiket">Doküman No</label>
                    <input type="text" wire:model="dokumanNo" placeholder="Örn: AD-01" style="margin-top:.3rem;{{ $alan }}">
                </div>
                <div>
                    <label class="mehse-etiket">Rev. Tarihi / No</label>
                    <input type="text" wire:model="revizyonNo" placeholder="Örn: Rev.01 — 15.03.2027" style="margin-top:.3rem;{{ $alan }}">
                </div>
            </div>

            @if ($this->firma)
                <div style="{{ $kutu }};margin-top:1rem;background:rgb(239 68 68 / .05);border-color:rgb(239 68 68 / .3)">
                    <div style="font-weight:700">{{ $this->firma->unvan }}</div>
                    <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin:.4rem 0">
                        <x-filament::badge color="danger">{{ $this->firma->tehlikeSinifiEtiketi() }}</x-filament::badge>
                        <x-filament::badge color="gray">NACE {{ $this->firma->nace_kodu ?: '—' }}</x-filament::badge>
                        <x-filament::badge color="gray">SGK: {{ $this->firma->sgk_sicil_no ?: '—' }}</x-filament::badge>
                        <x-filament::badge color="gray">{{ $this->firma->calisan_sayisi ?: '—' }} çalışan</x-filament::badge>
                    </div>
                    <div style="font-size:.8rem;color:rgb(107 114 128)">{{ $this->firma->adres ?: 'Adres girilmemiş' }}</div>
                </div>

                @php $sektorOneri = \App\Support\AcilDurumSektor::oner($this->firma); @endphp
                <div style="margin-top:1rem;max-width:520px">
                    <label style="{{ $lb }}">Sektör (plana sektöre özgü önlem ve senaryo metni ekler)</label>
                    <select wire:model="uygulama.sektor" style="{{ $alan }}">
                        @foreach (\App\Support\AcilDurumSektor::liste() as $sk => $skAd)
                            <option value="{{ $sk }}">{{ $skAd }}{{ $sk === $sektorOneri ? ' — NACE önerisi' : '' }}</option>
                        @endforeach
                    </select>
                </div>
            @else
                @include('filament.components.firma-sec-bos')
            @endif
        </x-filament::section>

        @if ($this->firma)
            <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger">
                <x-slot name="heading">
                    Acil Durum Senaryoları
                    <span style="font-weight:400;font-size:.8rem;color:rgb(107 114 128)">({{ count($konular) }} konudan {{ count($this->konular) }} seçili)</span>
                </x-slot>
                <x-slot name="description">NACE koduna ve risk analizine göre otomatik işaretlendi — yalnız seçilenler PDF / Word'e (EK-1 ve risk tablosu) girer. 🔒 işaretliler her planda bulunur.</x-slot>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.35rem">
                    @php
                        $zorunlu = \App\Support\AcilDurumKonuSecici::zorunlu();
                        $uygulanmayanlar = (array) ($this->uygulama['uygulanmayan_senaryolar'] ?? []);
                        $sira = 0;
                    @endphp
                    @foreach ($konular as $i => $k)
                        @php
                            $secili = in_array($k['anahtar'], $this->konular, true);
                            $kilit = in_array($k['anahtar'], $zorunlu, true);
                            $uygulanmaz = in_array($k['anahtar'], $uygulanmayanlar, true);
                        @endphp
                        <div style="display:flex;align-items:stretch;gap:.2rem">
                            <button type="button" wire:click="konuToggle('{{ $k['anahtar'] }}')" class="acil-merkez-secenek"
                                style="flex:1;text-align:left;padding:.5rem .65rem;cursor:pointer;font-size:.78rem;font-weight:{{ $secili ? 600 : 500 }};
                                    border:1px solid {{ $secili ? 'var(--mt-tehlike, #e11d48)' : ($uygulanmaz ? '#94a3b8' : 'var(--mt-kenar, #e2e8f0)') }};background:{{ $secili ? 'var(--mt-tehlike-zemin, #fff1f2)' : ($uygulanmaz ? '#f8fafc' : '#fff') }};color:{{ $secili ? 'var(--mt-tehlike-koyu, #9f1239)' : 'var(--mt-metin-koyu, #334155)' }}">
                                {{ $kilit ? '🔒' : ($secili ? '☑' : ($uygulanmaz ? '⊘' : '☐')) }}
                                <span style="display:inline-block;width:1.25rem;text-align:center;color:rgb(107 114 128)">{{ $secili ? ++$sira : '' }}</span>
                                {{ mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $k['ad']), 'UTF-8') }}
                                @if ($uygulanmaz)<span style="font-size:.66rem;color:#64748b"> (Uygulanmaz)</span>@endif
                            </button>
                            @unless ($kilit)
                                <button type="button" wire:click="senaryoUygulanabilirToggle('{{ $k['anahtar'] }}')" title="PDF'te 'Bu işyerinde uygulanmamaktadır' olarak işaretle"
                                    style="padding:.25rem .45rem;font-size:.68rem;border-radius:.35rem;cursor:pointer;border:1px solid {{ $uygulanmaz ? '#475569' : '#cbd5e1' }};background:{{ $uygulanmaz ? '#334155' : '#fff' }};color:{{ $uygulanmaz ? '#fff' : '#64748b' }}">
                                    {{ $uygulanmaz ? 'Uyg. Dışı' : 'Yok' }}
                                </button>
                            @endunless
                        </div>
                    @endforeach
                </div>
                <div style="margin-top:.6rem;display:flex;gap:.5rem;flex-wrap:wrap">
                    <x-filament::button size="xs" color="danger" icon="heroicon-o-sparkles" wire:click="riskAnalizindenBelirle">Risk Analizinden Otomatik Belirle</x-filament::button>
                    <x-filament::button size="xs" color="gray" wire:click="tumKonular(true)">Tümünü Seç</x-filament::button>
                    <x-filament::button size="xs" color="gray" wire:click="tumKonular(false)">Zorunlular Hariç Kaldır</x-filament::button>
                </div>

                {{-- Özel senaryolar (yapay zekâ) --}}
                @php $ozeller = $this->uygulama['ozel_senaryolar'] ?? []; $kutuphane = $this->ozelKutuphanesi(); @endphp
                <details style="margin-top:.9rem" @if ($ozeller || $ozelPanel) open @endif>
                    <summary style="cursor:pointer;font-size:.8rem;font-weight:700">✨ Listede olmayan özel senaryolar ({{ count($ozeller) }}) <span style="font-weight:400;color:rgb(107 114 128)">— EK-1'de seçili senaryolardan sonra numaralanır</span></summary>
                    @foreach ($ozeller as $oi => $o)
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;margin-top:.35rem;padding:.45rem .7rem;border:1px solid var(--mt-tehlike, #e11d48);background:var(--mt-tehlike-zemin, #fff1f2);color:var(--mt-tehlike-koyu, #9f1239);font-size:.8rem;font-weight:600" wire:key="ozel-{{ $o['anahtar'] }}">
                            <span>✨ <span style="display:inline-block;width:1.4rem;text-align:center;color:rgb(107 114 128)">{{ $sira + $loop->iteration }}</span> ACİL DURUM: {{ mb_strtoupper(str_replace('i', 'İ', $o['ad']), 'UTF-8') }}
                                <span style="font-weight:400;color:rgb(107 114 128);font-size:.75rem">— {{ count($o['mudahale']) }} müdahale, {{ count($o['olay_sonrasi']) }} olay sonrası, {{ count($o['onleyici']) }} önleyici, {{ count($o['kkd']) }} KKD maddesi</span></span>
                            <x-filament::icon-button icon="heroicon-o-trash" color="danger" size="sm" wire:click="ozelSenaryoSil({{ $oi }})" wire:confirm="Bu özel senaryo plandan kaldırılsın mı? (Kütüphanenizde kalır.)" label="Kaldır" />
                        </div>
                    @endforeach

                    @php $kutuphaneEklenebilir = collect($kutuphane)->reject(fn ($k) => collect($ozeller)->pluck('ad')->map(fn ($a) => mb_strtolower($a))->contains(mb_strtolower($k['ad']))); @endphp
                    @if ($kutuphaneEklenebilir->isNotEmpty())
                        <div style="display:flex;flex-wrap:wrap;gap:.35rem;margin-top:.45rem;align-items:center">
                            <span class="mehse-soluk">Kütüphanenizden ekle:</span>
                            @foreach ($kutuphaneEklenebilir as $ki => $k)
                                <button type="button" wire:click="kutuphanedenEkle({{ $ki }})" wire:key="kutuphane-{{ $ki }}"
                                    style="padding:.25rem .55rem;border-radius:.4rem;font-size:.75rem;cursor:pointer;border:1px dashed var(--mt-tehlike, #e11d48);background:var(--mt-yuzey, #fff);color:var(--mt-tehlike-koyu, #9f1239)">+ {{ $k['ad'] }}</button>
                            @endforeach
                        </div>
                    @endif

                    <div style="margin-top:.5rem">
                        @unless ($ozelPanel)
                            <x-filament::button size="xs" color="danger" outlined icon="heroicon-o-sparkles" wire:click="$set('ozelPanel', true)">✨ Listede Olmayan Özel Senaryo Ekle (Yapay Zekâ)</x-filament::button>
                        @else
                            @php $oAlan = 'width:100%;padding:.4rem .55rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.78rem'; @endphp
                            <div style="border:1px solid var(--mt-tehlike-kenar, #fda4af);border-radius:.6rem;padding:.75rem .85rem;background:rgb(255 241 242 / .5)">
                                <div style="font-size:.82rem;font-weight:700;margin-bottom:.35rem">✨ Özel senaryo üret</div>
                                <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                                    <input type="text" wire:model="ozelBaslik" wire:keydown.enter="ozelSenaryoUret" placeholder="Örn: COVID-19 Benzeri Solunum Yolu Salgını · Amonyak Tankı Sızıntısı · Lityum İyon Batarya Termal Kaçağı" style="{{ $oAlan }};flex:1;min-width:260px">
                                    <x-filament::button size="sm" color="danger" icon="heroicon-o-sparkles" wire:click="ozelSenaryoUret" wire:loading.attr="disabled" wire:target="ozelSenaryoUret">
                                        <span wire:loading.remove wire:target="ozelSenaryoUret">Yapay Zekâ ile Üret</span>
                                        <span wire:loading wire:target="ozelSenaryoUret">Üretiliyor…</span>
                                    </x-filament::button>
                                    <x-filament::button size="sm" color="gray" wire:click="$set('ozelPanel', false)">Kapat</x-filament::button>
                                </div>

                                @if ($ozelOnizleme)
                                    <div style="margin-top:.7rem;font-size:.75rem;color:rgb(107 114 128)">Önizleme — maddeleri okuyup gerekirse düzeltin (her satır bir madde). Onaylamadan plana hiçbir şey eklenmez.</div>
                                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:.55rem;margin-top:.4rem">
                                        <div><label class="mehse-etiket-kucuk">Başlık</label><input type="text" wire:model="ozelOnizleme.ad" style="{{ $oAlan }}"></div>
                                        <div style="grid-column:1/-1"><label class="mehse-etiket-kucuk">Tanım</label><textarea wire:model="ozelOnizleme.aciklama" rows="3" style="{{ $oAlan }}"></textarea></div>
                                        @foreach (\App\Support\GeminiAcilSenaryoUretici::LISTELER as $lk => $lad)
                                            <div><label class="mehse-etiket-kucuk">{{ $lad }}</label><textarea wire:model="ozelOnizleme.{{ $lk }}" rows="7" style="{{ $oAlan }}"></textarea></div>
                                        @endforeach
                                    </div>
                                    <div style="margin-top:.6rem;display:flex;gap:.8rem;align-items:center;flex-wrap:wrap">
                                        <x-filament::button size="sm" icon="heroicon-o-check" wire:click="ozelSenaryoOnayla">Onayla ve Plana Ekle</x-filament::button>
                                        <label style="display:flex;gap:.35rem;align-items:center;font-size:.76rem"><input type="checkbox" wire:model="ozelKutuphaneye"> Senaryo kütüphaneme de kaydet (diğer firmalarda tek tıkla eklenir)</label>
                                        <x-filament::button size="sm" color="gray" wire:click="$set('ozelOnizleme', null)">Vazgeç</x-filament::button>
                                    </div>
                                @endif
                            </div>
                        @endunless
                    </div>
                </details>

                @php $kkdSecili = $this->kkdFaaliyetleri(); @endphp
                <details style="margin-top:.7rem">
                    <summary style="cursor:pointer;font-size:.8rem;font-weight:700">EK-3 KKD tablosu — işyerindeki faaliyetler ({{ count($kkdSecili) }} seçili)</summary>
                    <div style="display:flex;flex-wrap:wrap;gap:.35rem;margin-top:.35rem">
                        @foreach (config('isg.acil_durum.kkd_matrisi.faaliyetler') as $f)
                            @php $on = in_array($f, $kkdSecili, true); @endphp
                            <button type="button" wire:click="kkdFaaliyetToggle(@js($f))" wire:key="kkd-{{ $loop->index }}"
                                style="padding:.3rem .55rem;border-radius:.4rem;font-size:.75rem;cursor:pointer;border:1px solid {{ $on ? 'var(--mt-tehlike, #e11d48)' : 'var(--mt-kenar, #e2e8f0)' }};background:{{ $on ? 'var(--mt-tehlike-zemin, #fff1f2)' : '#fff' }};color:{{ $on ? 'var(--mt-tehlike-koyu, #9f1239)' : 'var(--mt-metin-soluk, #64748b)' }}">{{ $on ? '☑' : '☐' }} {{ $f }}</button>
                        @endforeach
                    </div>
                </details>
            </x-filament::section>
        @endif
    @endif

    {{-- ==================== ADIM 2 — SAHA BİLGİLERİ ==================== --}}
    @if ($adim === 2 && $this->firma)
        @php
            $sorular = \App\Support\AcilDurumHazirlik::SIHIRBAZ_SORULARI;
            $kartlar = [
                ['📍 Fiziksel Konumlar', 'heroicon-o-map-pin', ['toplanma_yeri', 'yedek_toplanma', 'elektrik_salteri', 'gaz_vanasi', 'kroki_kat', 'kroki_hazirlayan']],
                ['👤 Yetkililer', 'heroicon-o-user-group', ['koordinator_ad', 'koordinator_tel', 'koordinator_vekil', 'koordinator_vekil_tel', 'refakatci', 'tatbikat_sorumlusu']],
                ['🏢 Bina Özellikleri', 'heroicon-o-building-office', ['bina_bilgisi', 'vardiyalar', 'alarm_yontemi', 'kayit_yedekleme']],
            ];
        @endphp
        <p style="font-size:.8rem;color:rgb(107 114 128);margin:0">○ boş alan belgede noktalı (elle doldurulacak) satır olarak çıkar · ✓ dolu. Hastane bilgisi 3. adımda adrese göre otomatik gelir.</p>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1rem;align-items:start">
            @foreach ($kartlar as [$baslik, $ikon, $alanlar])
                @php $kartEksik = count(array_intersect($alanlar, array_keys($eksikSoru))); @endphp
                <x-filament::section :icon="$ikon" icon-color="danger">
                    <x-slot name="heading">{{ $baslik }}</x-slot>
                    <x-slot name="description"><span style="color:{{ $kartEksik ? 'rgb(180 83 9)' : 'rgb(21 128 61)' }}">{{ count($alanlar) - $kartEksik }} / {{ count($alanlar) }} tamam</span></x-slot>
                    <div style="display:flex;flex-direction:column;gap:.6rem">
                        @foreach ($alanlar as $alanAd)
                            @php [$soru, $ornek] = $sorular[$alanAd]; $bos = array_key_exists($alanAd, $eksikSoru); $model = $alanAd === 'toplanma_yeri' ? 'toplanmaYeri' : 'uygulama.'.$alanAd; @endphp
                            <div wire:key="soru-{{ $alanAd }}">
                                <label style="display:block;font-size:.76rem;font-weight:600;margin-bottom:.2rem;color:{{ $bos ? 'rgb(180 83 9)' : 'rgb(21 128 61)' }}">{{ $bos ? '○' : '✓' }} {{ $soru }}</label>
                                @if (in_array($alanAd, ['koordinator_ad', 'koordinator_vekil'], true))
                                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.35rem">
                                        <select style="{{ $alan }}" wire:change="koordinatorSec('{{ $alanAd === 'koordinator_ad' ? 'koordinator' : 'koordinator_vekil' }}', $event.target.value)">
                                            <option value="">{{ $this->calisanSecenekleri->isEmpty() ? 'Çalışan kaydı yok' : 'Çalışanlardan seç…' }}</option>
                                            @foreach ($this->calisanSecenekleri as $c)
                                                <option value="{{ $c->id }}">{{ $c->ad_soyad }}{{ $c->gorev ? ' — '.$c->gorev : '' }}</option>
                                            @endforeach
                                        </select>
                                        <input type="text" wire:model="{{ $model }}" placeholder="veya elle yazın" style="{{ $alan }}">
                                    </div>
                                @else
                                    <input type="text" wire:model="{{ $model }}" placeholder="Örn: {{ $ornek }}" style="{{ $alan }}">
                                @endif
                            </div>
                        @endforeach

                        @if ($baslik === '📍 Fiziksel Konumlar')
                            <div>
                                <label style="{{ $lb }}">Doğalgaz / LPG Durumu (Bölüm 5.1 &amp; 5.2 Çelişki Koruması)</label>
                                <select wire:model.live="uygulama.dogalgaz_durumu" style="{{ $alan }}">
                                    @foreach (\App\Support\AcilDurumHazirlik::DOGALGAZ_DURUMLARI as $dk => $dv)
                                        <option value="{{ $dk }}">{{ $dv }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <label style="display:flex;gap:.45rem;align-items:flex-start;font-size:.77rem;font-weight:600;padding:.45rem .55rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .25)">
                                <input type="checkbox" wire:model.live="uygulama.santiye_pano_dinamik" style="margin-top:.12rem">
                                <span>Değişken geçici şantiye elektrik panosu <span class="mehse-soluk-metin" style="font-weight:400">(Bölüm 5.2'ye güncel konum EK-7 krokisinde işaretlidir notunu otomatik ekler)</span></span>
                            </label>
                            <div>
                                <div style="display:flex;justify-content:space-between;align-items:center">
                                    <label style="{{ $lb }}">Enerji / Geçici Şantiye Panosu Notu</label>
                                    <button type="button" wire:click="santiyeSablonuUygula('enerji_tipi_notu')" style="font-size:.7rem;color:#1d4ed8;background:none;border:none;cursor:pointer;text-decoration:underline">Şantiye Şablonu</button>
                                </div>
                                <input type="text" wire:model="uygulama.enerji_tipi_notu" placeholder="Geçici şantiye panosu konumu..." style="{{ $alan }}">
                            </div>
                            <div style="display:grid;grid-template-columns:2fr 1fr;gap:.35rem">
                                <div>
                                    <div style="display:flex;justify-content:space-between;align-items:center">
                                        <label style="{{ $lb }}">Faz Bazlı Toplanma Alanı Notu</label>
                                        <button type="button" wire:click="santiyeSablonuUygula('toplanma_faz_notu')" style="font-size:.7rem;color:#1d4ed8;background:none;border:none;cursor:pointer;text-decoration:underline">Faz Şablonu</button>
                                    </div>
                                    <input type="text" wire:model="uygulama.toplanma_faz_notu" placeholder="Kazı / kaba / ince işler geçici alanı" style="{{ $alan }}">
                                </div>
                                <div>
                                    <label style="{{ $lb }}">Toplanma Rev. Tarihi</label>
                                    <input type="date" wire:model="uygulama.toplanma_revizyon_tarihi" style="{{ $alan }}">
                                </div>
                            </div>
                            <div>
                                <label style="{{ $lb }}">İşyerini dışarıdan etkileyebilecek işyerleri</label>
                                <textarea wire:model="disaridanEtkileyebilecekIsyerleri" rows="2" placeholder="Her satıra bir işyeri: unvan — faaliyet — olası etki" style="{{ $alan }}"></textarea>
                            </div>
                        @elseif ($baslik === '👤 Yetkililer')
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.4rem">
                                <div><label style="{{ $lb }}">İşveren telefonu (10–11 hane)</label><input type="text" wire:model="uygulama.isveren_tel" placeholder="Boşsa firma telefonu" style="{{ $alan }}"></div>
                                <div><label style="{{ $lb }}">İşveren vekili telefonu</label><input type="text" wire:model="uygulama.isveren_vekili_tel" style="{{ $alan }}"></div>
                            </div>
                            <div>
                                <label style="{{ $lb }}">EK-5 İşyeri Hekimi Adı Soyadı</label>
                                <input type="text" wire:model="uygulama.ek5_hekim_ad" placeholder="Dr. Ad Soyad (EK-5'te görünür)" style="{{ $alan }}">
                            </div>
                        @else
                            @php
                                $oedZorunlu = \App\Support\TatbikatPeriyodu::oedZorunluMu($this->firma);
                                $oedYururluk = \App\Support\TatbikatPeriyodu::oedYururlukTarihi($this->firma);
                            @endphp
                            <div style="border:1px solid {{ $oedZorunlu ? 'rgb(220 38 38 / .35)' : 'rgb(107 114 128 / .25)' }};border-radius:.5rem;padding:.55rem;background:{{ $oedZorunlu ? 'rgb(254 242 242 / .55)' : 'rgb(107 114 128 / .04)' }}">
                                <div style="font-size:.76rem;font-weight:700;color:{{ $oedZorunlu ? '#991b1b' : '#475569' }}">
                                    OED (Otomatik Eksternal Defibrilatör — 31.12.2026 ADHY)
                                    @if ($oedYururluk)
                                        <span style="margin-left:.3rem;font-size:.68rem;padding:.05rem .35rem;border-radius:999px;background:#fee2e2;color:#991b1b">Yürürlük: {{ $oedYururluk }}</span>
                                    @endif
                                </div>
                                @if ($oedZorunlu)
                                    <div style="font-size:.72rem;color:#991b1b;margin:.2rem 0 .4rem">
                                        ≥ 100 çalışan: OED konumu (ATEX/patlayıcı ortam dışı güvenli alan) ve bakım bilgisi zorunludur.<br>
                                        <span style="color:#7f1d1d">Kademeli yürürlük: 500+: 01.01.2027 · 200–499: 01.01.2028 · 100–199: 01.01.2029</span>
                                    </div>
                                    <input type="text" wire:model="uygulama.oed_konum" placeholder="OED konumu (ör. Ana giriş güvenlik yanı — ATEX dışı)" style="{{ $alan }};margin-bottom:.3rem">
                                    <input type="text" wire:model="uygulama.oed_bakim_notu" placeholder="Ped/batarya SKT & bakım sorumlusu" style="{{ $alan }}">
                                @else
                                    <div style="font-size:.73rem;color:#475569;margin-top:.2rem">100 çalışan altı olduğu için OED bulundurma zorunluluğu kapsam dışındadır (planda otomatik bilgi notu olarak yer alır).</div>
                                @endif
                            </div>
                            <div>
                                <div style="display:flex;justify-content:space-between;align-items:center">
                                    <label style="{{ $lb }}">Ziyaretçi / Refakatçi Politikası</label>
                                    <button type="button" wire:click="santiyeSablonuUygula('ziyaretci_politikasi')" style="font-size:.7rem;color:#1d4ed8;background:none;border:none;cursor:pointer;text-decoration:underline">Şantiye Şablonu</button>
                                </div>
                                <textarea wire:model="uygulama.ziyaretci_politikasi" rows="2" placeholder="Refakatçi ve temel KKD (baret, yelek, ayakkabı) kuralları..." style="{{ $alan }}"></textarea>
                            </div>
                            <div style="display:flex;flex-direction:column;gap:.35rem">
                                @foreach (['ziyaretci_dahil' => 'Ziyaretçiler dahil', 'gecici_calisan_dahil' => 'Geçici çalışanlar dahil', 'coklu_isveren' => 'Birden fazla işveren / ortak saha'] as $anahtar => $ad)
                                    <label style="display:flex;gap:.4rem;align-items:center;font-size:.8rem"><input type="checkbox" wire:model="uygulama.{{ $anahtar }}"> {{ $ad }}</label>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </x-filament::section>
            @endforeach
        </div>

        <x-filament::section icon="heroicon-o-users" icon-color="danger" collapsible collapsed>
            <x-slot name="heading">Destek Elemanı Atamaları</x-slot>
            <x-slot name="description">İsimleri virgülle ayırın. Acil Durum Ekipleri sayfasında üyesi girilen ekip plana oradan gelir ve buradakinin yerine geçer.</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.6rem">
                @foreach ($ekipler as $anahtar => $ad)
                    @php $sayac = $this->ekipSayaclari()[$anahtar] ?? null; @endphp
                    <div>
                        <label style="font-size:.78rem;color:rgb(107 114 128)">{{ $ad }}</label>
                        @if ($sayac)
                            <span style="margin-left:.3rem;font-size:.75rem;font-weight:600;color:{{ $sayac['eksik'] ? 'rgb(225 29 72)' : 'rgb(5 150 105)' }}">Gereken {{ $sayac['gereken'] }} | Atanan {{ $sayac['atanan'] }}{{ $sayac['eksik'] ? ' (⚠ '.$sayac['eksik'].' eksik)' : ' ✓' }}</span>
                        @endif
                        <input type="text" wire:model="ekipMetni.{{ $anahtar }}" placeholder="Ad Soyad, Ad Soyad" style="margin-top:.2rem;{{ $alan }}">
                    </div>
                @endforeach
            </div>
            <a href="{{ \App\Filament\Pages\AcilDurumEkipleri::getUrl(['firma' => $this->firmaId]) }}" style="display:inline-block;margin-top:.5rem;color:rgb(15 118 110);font-weight:600;font-size:.78rem">Acil Durum Ekipleri sayfasına git →</a>
        </x-filament::section>
    @endif

    {{-- ==================== ADIM 3 — MÜDAHALE & İLETİŞİM ==================== --}}
    @if ($adim === 3 && $this->firma)
        @php $sAlan = $alan; @endphp
        <x-filament::section icon="heroicon-o-phone" icon-color="danger">
            <x-slot name="heading">Acil İletişim ve Resmî Kurumlar (EK-2)</x-slot>
            <x-slot name="description">Adres: {{ $this->firma->adres ?: 'girilmemiş — Firmalar ekranından açık adresi (ilçe / il) doldurun' }}</x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="danger" icon="heroicon-o-sparkles" wire:click="iletisimBul" wire:loading.attr="disabled" wire:target="iletisimBul,iletisimOtomatikBul" :disabled="blank($this->firma->adres)">
                    <span wire:loading.remove wire:target="iletisimBul,iletisimOtomatikBul">Adrese Göre Kurumları Bul (Yapay Zekâ)</span>
                    <span wire:loading wire:target="iletisimBul,iletisimOtomatikBul">Aranıyor…</span>
                </x-filament::button>
            </x-slot>

            @if ($iletisimOnerileri)
                <div style="padding:.45rem .6rem;border-radius:.4rem;background:rgb(217 119 6 / .1);font-size:.75rem">
                    ⚠ Telefonu bulunamayan kurumlar — numarayı girip işaretleyin. Telefonlar {{ $iletisimAramali ? 'web aramasıyla' : 'yapay zekânın kendi bilgisinden' }} geldi; acil çağrı her durumda 112'dir.
                </div>
                <div style="display:grid;gap:.35rem;margin-top:.5rem">
                    @foreach ($iletisimOnerileri as $i => $o)
                        <div style="display:grid;grid-template-columns:auto 170px 2fr 1fr 1.4fr;gap:.4rem;align-items:center;font-size:.75rem" wire:key="oneri-{{ $i }}">
                            <input type="checkbox" wire:model="iletisimOnerileri.{{ $i }}.sec">
                            <b style="font-size:.75rem">{{ $o['birim'] }}</b>
                            <input type="text" wire:model="iletisimOnerileri.{{ $i }}.ad" style="{{ $sAlan }}">
                            <input type="text" wire:model="iletisimOnerileri.{{ $i }}.telefon" placeholder="Telefon (bulunamadı)" style="{{ $sAlan }}">
                            <input type="text" wire:model="iletisimOnerileri.{{ $i }}.not" placeholder="Not" style="{{ $sAlan }}">
                        </div>
                    @endforeach
                </div>
                <div style="margin:.55rem 0 .8rem;display:flex;gap:.5rem;flex-wrap:wrap">
                    <x-filament::button size="sm" icon="heroicon-o-check" wire:click="iletisimOnerileriniEkle">Seçilenleri EK-2'ye Ekle ve Kaydet</x-filament::button>
                    <x-filament::button size="sm" color="gray" wire:click="$set('iletisimOnerileri', [])">Vazgeç</x-filament::button>
                </div>
            @endif

            <div style="display:grid;grid-template-columns:2fr 1fr;gap:.4rem;margin-bottom:.6rem">
                <div><label style="{{ $lb }}">En yakın hastane</label><input type="text" wire:model="uygulama.hastane_ad" placeholder="Adrese göre bulucu doldurur" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Hastane telefonu</label><input type="text" wire:model="uygulama.hastane_tel" style="{{ $alan }}"></div>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.4rem">
                <span style="font-size:.8rem;font-weight:700">Acil iletişim listesi</span>
                <x-filament::button size="xs" color="gray" icon="heroicon-o-plus" wire:click="iletisimEkle">İrtibat ekle</x-filament::button>
            </div>
            @foreach ($this->uygulama['iletisim'] ?? [] as $i => $irtibat)
                <div style="display:grid;grid-template-columns:2fr 1fr 2fr auto;gap:.4rem;margin-bottom:.35rem" wire:key="irtibat-{{ $i }}">
                    <input type="text" wire:model="uygulama.iletisim.{{ $i }}.ad" placeholder="Kurum / kişi" style="{{ $alan }}">
                    <input type="text" wire:model="uygulama.iletisim.{{ $i }}.telefon" placeholder="Telefon" style="{{ $alan }}">
                    <input type="text" wire:model="uygulama.iletisim.{{ $i }}.aciklama" placeholder="Açıklama" style="{{ $alan }}">
                    <x-filament::icon-button icon="heroicon-o-x-mark" color="danger" wire:click="iletisimSil({{ $i }})" />
                </div>
            @endforeach
        </x-filament::section>

        {{-- Standart metinler — tek satır özet, tıklayınca açılır --}}
        <x-filament::section icon="heroicon-o-document-text" icon-color="danger">
            <x-slot name="heading">Müdahale ve Tedbir Metinleri</x-slot>
            <x-slot name="description">Boş kutular hazır mevzuat metniyle gelir. Değiştirmek istediğiniz başlığa tıklayın.</x-slot>
            <div style="display:flex;flex-direction:column;gap:.4rem">
                @foreach ([
                    'onleyici_tedbirler' => ['Önleyici ve sınırlandırıcı tedbirler', 8],
                    'mudahale_yontemi' => ['Müdahale, haberleşme ve tahliye yöntemi', 7],
                    'ekipman_kkd' => ['Acil durum ekipmanı ve KKD listesi', 5],
                    'olcum_notu' => ['Ölçüm ve değerlendirme notu', 5],
                    'ozel_destek' => ['Özel desteğe ihtiyaç duyan kişiler için yöntem', 3],
                ] as $metinAlani => [$baslik, $satir])
                    @php
                        $deger = trim((string) ($this->uygulama[$metinAlani] ?? ''));
                        $ornekMi = $deger !== '' && $deger === trim((string) ($ornekMetinler[$metinAlani] ?? ''));
                        $senaryoMalzemeleri = $metinAlani === 'ekipman_kkd' ? $this->senaryoKurtarmaMalzemeleri : [];
                        $senaryoMetindeVar = $metinAlani === 'ekipman_kkd' && str_contains($deger, \App\Support\KurtarmaSenaryoMalzemeHaritasi::OTOMATIK_BASLIK);
                    @endphp
                    <div x-data="{ acik: false }" wire:key="metin-{{ $metinAlani }}" style="border:1px solid rgb(107 114 128 / .25);border-radius:.55rem">
                        <button type="button" x-on:click="acik = ! acik" style="width:100%;display:flex;align-items:center;gap:.6rem;padding:.55rem .75rem;background:none;border:none;cursor:pointer;text-align:left">
                            <span x-text="acik ? '▾' : '▸'" class="mehse-soluk-metin">▸</span>
                            <span style="font-size:.82rem;font-weight:600;flex:none">{{ $baslik }}</span>
                            @if ($deger === '')
                                <x-filament::badge color="warning" size="sm">Boş</x-filament::badge>
                            @elseif ($ornekMi)
                                <x-filament::badge color="success" size="sm">✓ Örnek mevzuat metni uygulandı</x-filament::badge>
                            @else
                                <x-filament::badge color="info" size="sm">Düzenlendi</x-filament::badge>
                            @endif
                            @if ($metinAlani === 'ekipman_kkd' && count($senaryoMalzemeleri) > 0)
                                <x-filament::badge color="warning" size="sm">+{{ count($senaryoMalzemeleri) }} Senaryo Malzemesi</x-filament::badge>
                            @endif
                            <span x-show="! acik" style="flex:1;min-width:0;font-size:.75rem;color:rgb(107 114 128);white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $deger), 140) }}</span>
                        </button>
                        <div x-show="acik" x-cloak style="padding:0 .75rem .7rem">
                            @if ($metinAlani === 'ekipman_kkd' && count($senaryoMalzemeleri) > 0)
                                <div style="margin-bottom:.5rem;padding:.55rem .7rem;border-radius:.5rem;background:rgb(254 243 199 / .5);border:1px solid rgb(245 158 11 / .45);font-size:.74rem;color:#78350f">
                                    <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap;margin-bottom:.4rem">
                                        <span><strong>Seçili Senaryolara Göre Otomatik Kurtarma Malzemeleri ({{ count($senaryoMalzemeleri) }} kalem):</strong> ADEP PDF/Word Bölüm 5.1 ve Acil Durum Ekipleri Kurtarma Envanterine tekilleştirilerek eklenir.</span>
                                        <button type="button" wire:click="senaryoEkipmanlariniSenkronla" style="font-size:.72rem;font-weight:700;color:#92400e;text-decoration:underline;background:none;border:none;cursor:pointer">{{ $senaryoMetindeVar ? 'Listeyi yeniden senkronize et' : 'Metin kutusuna aktar' }}</button>
                                    </div>
                                    <div style="display:flex;flex-direction:column;gap:.22rem">
                                        @foreach ($senaryoMalzemeleri as $sm)
                                            <div style="display:flex;align-items:center;flex-wrap:wrap;gap:.3rem;font-size:.72rem;color:#451a03">
                                                <span>• {{ $sm['ekipman'] }}</span>
                                                @foreach ($sm['kaynak_etiketler'] ?? [] as $etiket)
                                                    <span style="font-size:.66rem;font-weight:700;padding:.05rem .38rem;border-radius:9999px;background:rgb(245 158 11 / .22);color:#92400e">{{ $etiket }}</span>
                                                @endforeach
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                            <textarea wire:model="uygulama.{{ $metinAlani }}" rows="{{ $satir }}" style="{{ $alan }}"></textarea>
                            <button type="button" wire:click="ornekMetin('{{ $metinAlani }}')" wire:confirm="Kutudaki metin örnek metinle değiştirilecek. Devam edilsin mi?" style="margin-top:.25rem;font-size:.75rem;color:rgb(180 83 9);text-decoration:underline;background:none;border:none;cursor:pointer">Örnek metni geri getir</button>
                        </div>
                    </div>
                @endforeach
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:.6rem;margin-top:.8rem">
                @foreach ([
                    'ozel_risk_alanlari' => ['Özel risk alanları', 'ozel_risk_notu', 'Kimyasal yayılım, parlama / patlama riski olan bölümler — örn. boya deposu, LPG tüp alanı (Md.12/1-f-6)'],
                    'enerji_kesme' => ['Enerji kesme / vana noktaları', 'enerji_kesme_notu', 'Ana elektrik şalteri ve doğalgaz / LPG vanalarının yeri — örn. giriş sağı ana pano (Md.12/1-f-7)'],
                ] as $anahtar => [$ad, $notAnahtar, $ipucu])
                    <div style="{{ $kutu }};padding:.6rem .8rem"><span style="{{ $lb }}">{{ $ad }}</span>
                        <div style="display:flex;gap:.8rem;flex-wrap:wrap;font-size:.8rem">
                            @foreach (\App\Support\AcilDurumHazirlik::UC_DURUM as $k => $v)
                                <label style="display:flex;gap:.3rem;align-items:center"><input type="radio" wire:model.live="uygulama.{{ $anahtar }}" value="{{ $k }}"> {{ $v }}</label>
                            @endforeach
                        </div>
                        @if (($uygulama[$anahtar] ?? null) === 'var')
                            <textarea wire:model="uygulama.{{ $notAnahtar }}" rows="2" style="{{ $alan }};margin-top:.4rem" placeholder="{{ $ipucu }}"></textarea>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-table-cells" icon-color="danger" collapsible collapsed>
            <x-slot name="heading">Risk Puanları ve Çevresel Riskler</x-slot>
            <x-slot name="description">Olası acil durumların 1-5 puanları ve komşu tesis / çevresel riskler (Md.8, Md.10/7).</x-slot>
            @php
                $riskUyarilari = collect($this->dogrulamaUyarilari)->whereIn('kod', ['insaat_risk_zorunlu', 'risk_bos_satirlar'])->values();
            @endphp
            @if ($riskUyarilari->isNotEmpty())
                <div style="margin-bottom:.5rem;padding:.5rem .7rem;border-radius:.45rem;background:#fffbeb;border:1px solid #d97706;font-size:.75rem;color:#92400e">
                    @foreach ($riskUyarilari as $ru)
                        <div><strong>⚠ {{ $ru['etiket'] }}:</strong> {{ $ru['detay'] }}</div>
                    @endforeach
                </div>
            @endif
            @if ($puanlarSablondan)
                <div style="margin-bottom:.4rem;padding:.4rem .6rem;border-radius:.4rem;background:rgb(37 99 235 / .08);font-size:.75rem">Bu firmaya puan girilmemişti; puanlar ve çevresel riskler <b>varsayılanınızdan</b> getirildi.</div>
            @endif
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.75rem">
                    <thead><tr>
                        <th style="text-align:left;padding:.25rem">Risk</th>
                        @foreach (config('isg.acil_durum.risk_kolonlari') as $kolon)
                            <th style="padding:.25rem;font-weight:600">{{ $kolon }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                        @php $insaatNace = \App\Support\AcilDurumDogrulama::insaatNaceMi($this->firma); @endphp
                        @foreach (\App\Support\AcilDurumKonuSecici::riskSatirlari($this->konular) as $r => $riskAd)
                            @php $insaatZorunlu = $insaatNace && array_key_exists($r, \App\Support\AcilDurumDogrulama::INSAAT_ZORUNLU_RISKLER); @endphp
                            <tr style="border-top:1px solid rgb(107 114 128 / .2);background:{{ $insaatZorunlu ? 'rgb(254 242 242 / .6)' : 'transparent' }}">
                                <td style="padding:.2rem .25rem;white-space:nowrap;font-weight:{{ $insaatZorunlu ? 700 : 400 }}">
                                    {{ $riskAd }}
                                    @if ($insaatZorunlu)<span style="font-size:.66rem;padding:.05rem .3rem;border-radius:999px;background:#fee2e2;color:#991b1b;margin-left:.25rem">İnşaat Zorunlu</span>@endif
                                </td>
                                @foreach (array_keys(config('isg.acil_durum.risk_kolonlari')) as $k)
                                    <td style="padding:.15rem"><select wire:model="uygulama.risk_puanlari.{{ $r }}.{{ $k }}" style="{{ $kucukAlan }}"><option value="">—</option>@for ($p = 1; $p <= 5; $p++)<option value="{{ $p }}">{{ $p }}</option>@endfor</select></td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="display:grid;gap:.35rem;margin-top:.8rem">
                @foreach (config('isg.acil_durum.cevresel_riskler') as $i => $cr)
                    <div style="display:grid;grid-template-columns:minmax(180px,2fr) 90px 3fr;gap:.4rem;align-items:center;font-size:.75rem" wire:key="cevre-{{ $i }}">
                        <span>{{ $cr['ad'] }}</span>
                        <select wire:model="uygulama.cevresel_riskler.{{ $i }}.durum" style="{{ $kucukAlan }}"><option value="">—</option><option value="var">VAR</option><option value="yok">YOK</option></select>
                        <input type="text" wire:model="uygulama.cevresel_riskler.{{ $i }}.not" placeholder="Konum / tedbir / sorumlu" style="{{ $kucukAlan }}">
                    </div>
                @endforeach
            </div>
            <div style="margin-top:.75rem;padding:.6rem .75rem;border:1px solid rgb(107 114 128 / .25);border-radius:.5rem">
                <label style="display:flex;gap:.45rem;align-items:center;font-size:.8rem;font-weight:600">
                    <input type="checkbox" wire:model.live="uygulama.ortak_alan_koordinasyonu">
                    EK-6 Ortak Alan &amp; Komşu İşletmeler Koordinasyon Protokolü (çevredeki diğer işletmeleri etkileyebilecek acil durumlarda)
                </label>
                @if (! empty($uygulama['ortak_alan_koordinasyonu']))
                    <textarea wire:model="uygulama.ortak_alan_notu" rows="2" style="{{ $alan }};margin-top:.4rem" placeholder="Ortak site/OSB yönetimi, komşu işyeri ihbar hattı ve eşgüdüm protokolü açıklaması..."></textarea>
                @endif
            </div>
            <div style="margin-top:.7rem">
                <x-filament::button size="sm" color="gray" icon="heroicon-o-document-duplicate" wire:click="puanlariVarsayilanYap" wire:confirm="Bu risk puanları ve çevresel riskler, puanı girilmemiş tüm firmalarınızda otomatik gelsin mi? Puanı kayıtlı planlar değişmez.">Bu puanları tüm firmalarım için varsayılan yap</x-filament::button>
            </div>
        </x-filament::section>
    @endif

    {{-- ==================== ADIM 4 — ONAY & ÇIKTI ==================== --}}
    @if ($adim === 4 && $this->firma)
        <x-filament::section icon="heroicon-o-arrow-down-tray" icon-color="danger">
            <x-slot name="heading">Çıktı ve Gönderim</x-slot>
            @php $uyarilar = $this->dogrulamaUyarilari; @endphp
            @if ($uyarilar !== [])
                <div style="margin-bottom:.75rem;display:flex;flex-wrap:wrap;gap:.4rem">
                    @foreach ($uyarilar as $uy)
                        @php $hataMi = $uy['seviye'] === 'hata'; @endphp
                        @if (! empty($uy['hedef_url']) && ! $this->hekimMi())
                            <a href="{{ $uy['hedef_url'] }}" title="{{ $uy['detay'] }}"
                                style="font-size:.73rem;font-weight:700;padding:.25rem .6rem;border-radius:999px;text-decoration:none;border:1px solid {{ $hataMi ? '#dc2626' : '#d97706' }};background:{{ $hataMi ? '#fef2f2' : '#fffbeb' }};color:{{ $hataMi ? '#991b1b' : '#92400e' }}">
                                ⚠ {{ $uy['etiket'] }} →
                            </a>
                        @else
                            <button type="button" wire:click="adimaGit({{ (int) ($uy['hedef_adim'] ?? 1) }})" title="{{ $uy['detay'] }}"
                                style="font-size:.73rem;font-weight:700;padding:.25rem .6rem;border-radius:999px;cursor:pointer;border:1px solid {{ $hataMi ? '#dc2626' : '#d97706' }};background:{{ $hataMi ? '#fef2f2' : '#fffbeb' }};color:{{ $hataMi ? '#991b1b' : '#92400e' }}">
                                ⚠ {{ $uy['etiket'] }}
                            </button>
                        @endif
                    @endforeach
                </div>
            @endif
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <x-filament::button color="danger" icon="heroicon-o-document-arrow-down" wire:click="mountAction('pdf')">Plan Çıktısı (PDF / Word)</x-filament::button>
                @unless ($this->hekimMi())
                    <x-filament::button color="warning" icon="heroicon-o-paper-airplane" wire:click="mountAction('tebligGonder')">İşveren Tebliğ Kutusu'na Gönder</x-filament::button>
                    <x-filament::button color="success" icon="heroicon-o-chat-bubble-left-right" wire:click="mountAction('whatsapp')">WhatsApp ile İşverene Gönder</x-filament::button>
                @endunless
                <x-filament::button color="gray" icon="heroicon-o-document" wire:click="mountAction('word')">Word (seçili şablon)</x-filament::button>
                @unless ($this->hekimMi())
                    <x-filament::button color="gray" icon="heroicon-o-map" tag="a" :href="\App\Filament\Pages\AcilDurumKrokisi::getUrl(['firma' => $this->firmaId])">EK-7 Kroki Editörü (ISO 7010 / TS ISO 23601)</x-filament::button>
                @endunless
            </div>
        </x-filament::section>

        @if ($h)
            <x-filament::section icon="heroicon-o-check-badge" icon-color="danger">
                <x-slot name="heading">Hazırlık kontrolü — %{{ $h['yuzde'] }} · {{ \App\Support\AcilDurumHazirlik::DURUM_ETIKET[$h['durum']] }}</x-slot>
                <x-slot name="description">Eksik maddelere tıklayarak doğrudan ilgili adıma veya sayfaya gidebilirsiniz.</x-slot>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:.4rem">
                    @foreach ($h['kontroller'] as $k)
                        @php
                            $kStil = 'display:flex;gap:.5rem;align-items:flex-start;justify-content:space-between;width:100%;text-align:left;padding:.45rem .6rem;border-radius:.45rem;text-decoration:none;color:inherit;cursor:pointer;border:1px solid '.($k['tamam'] ? 'rgb(21 128 61 / .35)' : 'rgb(217 119 6 / .45)').';background:'.($k['tamam'] ? 'rgb(21 128 61 / .05)' : 'rgb(217 119 6 / .06)');
                            $hedefUrl = $k['hedef_url'] ?? null;
                            $hedefAdim = (int) ($k['hedef_adim'] ?? 4);
                        @endphp
                        @if ($hedefUrl && ! $this->hekimMi())
                            <a href="{{ $hedefUrl }}" style="{{ $kStil }}">
                                <span style="display:flex;gap:.5rem;align-items:flex-start">
                                    <span style="font-weight:800;color:{{ $k['tamam'] ? 'rgb(21 128 61)' : 'rgb(180 83 9)' }}">{{ $k['tamam'] ? '✓' : '!' }}</span>
                                    <span><span style="font-size:.8rem;font-weight:600">{{ $k['baslik'] }}</span><br><span class="mehse-soluk">{{ $k['aciklama'] }}</span></span>
                                </span>
                                @unless ($k['tamam'])
                                    <span style="font-size:.7rem;font-weight:700;color:rgb(180 83 9);white-space:nowrap;flex-shrink:0">Tamamla →</span>
                                @endunless
                            </a>
                        @else
                            <button type="button" wire:click="adimaGit({{ $hedefAdim }})" style="{{ $kStil }}">
                                <span style="display:flex;gap:.5rem;align-items:flex-start">
                                    <span style="font-weight:800;color:{{ $k['tamam'] ? 'rgb(21 128 61)' : 'rgb(180 83 9)' }}">{{ $k['tamam'] ? '✓' : '!' }}</span>
                                    <span><span style="font-size:.8rem;font-weight:600">{{ $k['baslik'] }}</span><br><span class="mehse-soluk">{{ $k['aciklama'] }}</span></span>
                                </span>
                                @unless ($k['tamam'])
                                    <span style="font-size:.7rem;font-weight:700;color:rgb(180 83 9);white-space:nowrap;flex-shrink:0">Adım {{ $hedefAdim }} →</span>
                                @endunless
                            </button>
                        @endif
                    @endforeach
                </div>
            </x-filament::section>
        @endif

        <x-filament::section id="yayin-onay-tatbikat" icon="heroicon-o-clipboard-document-check" icon-color="danger">
            <x-slot name="heading">Yayın, Onay ve Tatbikat</x-slot>
            <x-slot name="description">Tatbikat modülünde "tamamlandı" kaydı varsa sistem onu öncelikli kaynak kabul eder.</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:.6rem">
                <div><label style="{{ $lb }}">Onay / imza durumu</label>
                    <select wire:model="uygulama.onay_durumu" style="{{ $alan }}">@foreach (\App\Support\AcilDurumHazirlik::ONAY as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div><label style="{{ $lb }}">Son Yangın Tatbikatı (12 ay)</label><input type="date" wire:model="uygulama.son_tatbikat" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Planlanan Yangın Tatbikatı</label><input type="date" wire:model="uygulama.sonraki_tatbikat" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Son Diğer Acil Durum Tatbikatı ({{ \App\Support\TatbikatPeriyodu::digerPeriyotYil($this->firma) }} yıl)</label><input type="date" wire:model="uygulama.son_diger_tatbikat" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Planlanan Diğer Tatbikat</label><input type="date" wire:model="uygulama.sonraki_diger_tatbikat" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Tutanak / kayıt referansı</label><input type="text" wire:model="uygulama.tutanak_ref" placeholder="Örn. TAT-2026-004" style="{{ $alan }}"></div>
            </div>
            <div style="display:flex;gap:1.2rem;flex-wrap:wrap;margin-top:.6rem;font-size:.8rem">
                <label style="display:flex;gap:.35rem;align-items:center"><input type="checkbox" wire:model="uygulama.kroki_asildi"> Krokiler görünür yerlere asıldı</label>
                <label style="display:flex;gap:.35rem;align-items:center"><input type="checkbox" wire:model="uygulama.calisan_bilgilendirildi"> Çalışan bilgilendirmesi tamamlandı</label>
            </div>
            <div style="margin-top:.6rem"><label style="{{ $lb }}">Ek not</label>
                <textarea wire:model="uygulama.ek_not" rows="2" style="{{ $alan }}" placeholder="Planın saha uygulamasına ilişkin ek notlar"></textarea></div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-swatch" icon-color="danger" collapsible collapsed>
            <x-slot name="heading">Kapak Çerçevesi ve Şablon</x-slot>
            <x-slot name="description">Seçili: {{ \Illuminate\Support\Str::before($cerceveler[$kapakCercevesi] ?? $kapakCercevesi, ' — ') }} · {{ $sablonlar[$sablonId]['ad'] ?? $sablonId }}</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.5rem">
                @foreach ($cerceveler as $anahtar => $ad)
                    @php $secili = $kapakCercevesi === $anahtar; @endphp
                    <button type="button" wire:click="$set('kapakCercevesi','{{ $anahtar }}')"
                        style="padding:.6rem;border-radius:.5rem;cursor:pointer;font-size:.8rem;border:2px solid {{ $secili ? $mor : 'rgb(107 114 128 / .3)' }};background:{{ $secili ? 'rgb(37 99 235 / .08)' : 'transparent' }}">
                        <div style="font-weight:600">{{ Str::before($ad, ' — ') }}</div>
                        <div class="mehse-soluk">{{ Str::after($ad, ' — ') }}</div>
                    </button>
                @endforeach
            </div>
            <div style="margin-top:.8rem;font-size:.8rem;font-weight:700">Word / kapak şablonu</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.5rem;margin-top:.35rem">
                @foreach ($sablonlar as $anahtar => $s)
                    @php $secili = $sablonId === $anahtar; @endphp
                    <button type="button" wire:click="$set('sablonId','{{ $anahtar }}')"
                        style="padding:.6rem;border-radius:.5rem;cursor:pointer;font-size:.8rem;text-align:left;border:2px solid {{ $secili ? $kirmizi : 'rgb(107 114 128 / .3)' }};background:{{ $secili ? 'rgb(239 68 68 / .1)' : 'transparent' }}">
                        <div style="font-weight:600">{{ $s['ad'] }}</div>
                        <div class="mehse-soluk">{{ $s['aciklama'] }}</div>
                    </button>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-printer" icon-color="danger" collapsible collapsed>
            <x-slot name="heading">Acil Durum Afişleri ({{ count($this->afisTipleri) }} firmaya uygun)</x-slot>
            <x-slot name="description">A3 / A4 talimat afişleri — ✓ işaretliler firmaya otomatik tanımlı</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:.5rem">
                @foreach ($afisler as $anahtar => $afis)
                    @php $secili = $afisTipi === $anahtar; $tanimli = in_array($anahtar, $this->afisTipleri, true); @endphp
                    <button type="button" wire:click="$set('afisTipi','{{ $anahtar }}')"
                        style="position:relative;padding:.6rem;border-radius:.5rem;cursor:pointer;font-size:.8rem;text-align:center;border:2px solid {{ $secili ? $kirmizi : 'rgb(107 114 128 / .3)' }};background:{{ $secili ? 'rgb(239 68 68 / .1)' : 'transparent' }};opacity:{{ $tanimli ? 1 : .55 }}">
                        @if ($tanimli)
                            <span style="position:absolute;top:2px;right:4px;color:var(--mt-basari, #15803d);font-size:.75rem" title="Firmaya otomatik tanımlı">✓</span>
                        @endif
                        ⚠ {{ $afis['ad'] }}
                    </button>
                @endforeach
            </div>
            <div style="display:flex;align-items:center;gap:1rem;margin-top:.85rem;flex-wrap:wrap">
                <div style="display:flex;gap:.3rem">
                    @foreach (['a4' => 'A4 Boyutu', 'a3' => 'A3 Boyutu'] as $e => $et)
                        <button type="button" wire:click="$set('afisEbat','{{ $e }}')"
                            style="padding:.35rem .7rem;border-radius:.4rem;cursor:pointer;font-size:.8rem;border:1px solid {{ $afisEbat === $e ? $kirmizi : 'rgb(107 114 128 / .3)' }};background:{{ $afisEbat === $e ? 'rgb(239 68 68 / .1)' : 'transparent' }}">{{ $et }}</button>
                    @endforeach
                </div>
                <x-filament::button color="danger" icon="heroicon-o-arrow-down-tray" wire:click="afisIndir">Afişi İndir ({{ strtoupper($afisEbat) }})</x-filament::button>
                <x-filament::button color="gray" icon="heroicon-o-archive-box-arrow-down" wire:click="afislerZipIndir">Tüm Afişleri İndir — {{ count($this->afisTipleri) }} adet (ZIP, {{ strtoupper($afisEbat) }})</x-filament::button>
            </div>
            <div style="{{ $kutu }};margin-top:.85rem">
                <div style="font-weight:700;color:{{ $kirmizi }};font-size:.9rem">{{ $afisler[$afisTipi]['baslik'] }}</div>
                <ol style="margin:.5rem 0 0;padding-left:1.2rem;font-size:.82rem;display:flex;flex-direction:column;gap:.25rem">
                    @foreach ($afisler[$afisTipi]['adimlar'] as $afisAdim) <li>{{ $afisAdim }}</li> @endforeach
                </ol>
            </div>
        </x-filament::section>
    @endif

    {{-- ADIM GEZİNME --}}
    @if ($this->firma)
        <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
            <div>
                @if ($adim > 1)
                    <x-filament::button color="gray" icon="heroicon-o-chevron-left" wire:click="adimaGit({{ $adim - 1 }})">{{ $adimlar[$adim - 1] }}</x-filament::button>
                @endif
            </div>
            <div style="display:flex;gap:.5rem">
                @unless ($this->hekimMi())
                    <x-filament::button color="gray" icon="heroicon-o-check" wire:click="kaydet">Kaydet</x-filament::button>
                @endunless
                @if ($adim < 4)
                    @if ($this->hekimMi())
                        <x-filament::button icon="heroicon-o-chevron-right" icon-position="after" wire:click="adimaGit({{ $adim + 1 }})">İleri: {{ $adimlar[$adim + 1] }}</x-filament::button>
                    @else
                        <x-filament::button icon="heroicon-o-chevron-right" icon-position="after" wire:click="kaydetVeIlerle">Kaydet ve İleri: {{ $adimlar[$adim + 1] }}</x-filament::button>
                    @endif
                @endif
            </div>
        </div>
    @endif

    <div style="{{ $kutu }};background:rgb(245 158 11 / .06);border-color:rgb(245 158 11 / .3);font-size:.82rem">
        <strong>⚠ Acil Durum Eylem Planı Hakkında</strong><br>
        {{ config('isg.acil_durum.hakkinda') }}
    </div>
</x-filament-panels::page>
