@php
    $adimlar = \App\Filament\Pages\RiskSihirbazi::ADIMLAR;
    $yontemler = \App\Filament\Pages\RiskSihirbazi::YONTEMLER;
    $ileriEtiket = \App\Filament\Pages\RiskSihirbazi::ILERI_ETIKET;
    $sorular = config('isg.risk_ai.sorular', []);
    $sektorler = config('isg.risk_ai.sektorler', []);
    $mor = 'rgb(37 99 235)';
    $yesil = 'rgb(22 163 74)';
    $grad = 'linear-gradient(90deg, rgb(37 99 235), rgb(29 78 216))';
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.6rem';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'risk_degerlendirmesi'])

    {{-- BAŞLIK + SIFIRLA -------------------------------------------------- --}}
    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;flex-wrap:wrap">
        <div>
            <div style="font-size:1.15rem;font-weight:700">Risk Değerlendirme Sihirbazı</div>
            <div style="font-size:.85rem;color:rgb(107 114 128)">Adım adım risk değerlendirme raporu oluşturun</div>
        </div>
        <x-filament::button color="gray" size="sm" icon="heroicon-o-arrow-path"
            wire:click="sifirla" wire:confirm="Tüm sihirbaz verileri sıfırlansın mı?">
            Sıfırla
        </x-filament::button>
    </div>

    {{-- ADIM ÇUBUĞU ------------------------------------------------------- --}}
    <div class="mehse-adim-cubuk" style="display:flex;align-items:flex-start;gap:.25rem;overflow-x:auto;padding-bottom:.5rem">
        @foreach ($adimlar as $no => $ad)
            @php
                $tamam = $no < $adim; $aktif = $no === $adim;
                $renk = $tamam ? $yesil : ($aktif ? $mor : 'rgb(107 114 128)');
            @endphp
            <div style="display:flex;align-items:center;flex:1 1 0;min-width:110px">
                <button type="button" wire:click="adimaGit({{ $no }})"
                    style="display:flex;flex-direction:column;align-items:center;gap:.35rem;flex:1;background:none;border:none;cursor:pointer">
                    <span style="width:2.25rem;height:2.25rem;border-radius:9999px;display:flex;align-items:center;justify-content:center;
                        font-weight:700;color:#fff;background:{{ $renk }};box-shadow:{{ $aktif ? '0 0 0 4px rgb(37 99 235 / .25)' : 'none' }}">
                        {{ $tamam ? '✓' : $no }}
                    </span>
                    <span style="font-size:.75rem;text-align:center;color:{{ $aktif ? 'inherit' : 'rgb(107 114 128)' }};font-weight:{{ $aktif ? 600 : 400 }}">{{ $ad }}</span>
                </button>
                @if (! $loop->last)
                    <span style="height:2px;flex:1;background:{{ $tamam ? $yesil : 'rgb(107 114 128 / .35)' }};margin-top:-1.1rem"></span>
                @endif
            </div>
        @endforeach
    </div>

    {{-- ============================ ADIM 1 =============================== --}}
    @if ($adim === 1)
        <x-filament::section icon="heroicon-o-building-office-2" icon-color="primary">
            <x-slot name="heading">Firma Bilgileri</x-slot>
            <x-slot name="description">Raporda kullanılacak firma ve tarih bilgilerini seçin</x-slot>

            <div style="display:flex;flex-direction:column;gap:1rem">
                <div>
                    <label style="font-weight:600;font-size:.85rem">Firma Seçin <span class="mehse-hata">*</span></label>
                    <select wire:model.live="firmaId"
                        style="margin-top:.35rem;width:100%;padding:.6rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                        <option value="">— Firma seçin —</option>
                        @foreach ($this->firmalar as $id => $ad)
                            <option value="{{ $id }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                    @if (empty($this->firmalar))
                        <p style="margin-top:.35rem;font-size:.8rem;color:#b45309">
                            Henüz firma yok — önce <a href="{{ \App\Filament\Resources\Firmas\FirmaResource::getUrl() }}" style="text-decoration:underline">Firmalar</a>'dan ekleyin.
                        </p>
                    @endif
                </div>

                @if ($this->firma)
                    @php $hazirlik = $this->firmaHazirlikOzeti; @endphp
                    <div style="border:1px solid rgb(37 99 235 / .35);border-radius:.75rem;padding:1rem;background:rgb(37 99 235 / .06)">
                        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem;flex-wrap:wrap">
                            <div>
                                <div style="font-weight:700">{{ $this->firma->unvan }}</div>
                                <div style="font-size:.85rem;color:rgb(107 114 128)">{{ $this->firma->adres ?: 'Adres girilmemiş' }}</div>
                            </div>
                            @if ($hazirlik)
                                <x-filament::badge :color="$hazirlik['hazir_rol'] >= 6 ? 'success' : ($hazirlik['hazir_rol'] >= 4 ? 'warning' : 'danger')">
                                    Md.6 Ekip: {{ $hazirlik['hazir_rol'] }} / {{ $hazirlik['toplam_rol'] }} rol hazır
                                </x-filament::badge>
                            @endif
                        </div>
                        <div style="margin-top:.5rem;display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
                            <x-filament::badge>{{ $this->firma->tehlikeSinifiEtiketi() }}</x-filament::badge>
                            <x-filament::badge color="gray">Geçerlilik: +{{ $this->firma->riskGecerlilikYili() }} yıl</x-filament::badge>
                            @if ($hazirlik && $hazirlik['acik_bulgu'] > 0)
                                <x-filament::badge color="warning">{{ $hazirlik['acik_bulgu'] }} açık saha bulgusu (Adım 2'den aktarılabilir)</x-filament::badge>
                            @endif
                        </div>

                        @if ($hazirlik && ! empty($hazirlik['eksik_roller']))
                            <div style="margin-top:.6rem;font-size:.78rem;color:#b45309">
                                <strong>⚠️ Eksik Md.6 Ekip Rolleri:</strong> {{ implode(' · ', $hazirlik['eksik_roller']) }}
                            </div>
                        @endif

                        @if ($hazirlik && $hazirlik['mevcut_rd'])
                            <div style="margin-top:.7rem;padding:.65rem .8rem;border-radius:.55rem;border:1px solid rgb(107 114 128 / .25);background:rgb(255 255 255 / .55);display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap">
                                <div style="font-size:.8rem">
                                    <strong>Mevcut Geçerli RD:</strong> {{ $hazirlik['mevcut_rd']->belge_no }} (v{{ $hazirlik['mevcut_rd']->revizyon_no ?? '0' }} · {{ $hazirlik['mevcut_rd_madde'] }} madde · Geçerlilik: {{ $hazirlik['mevcut_rd']->gecerlilik_tarihi?->format('d.m.Y') ?? '—' }})
                                    @if (! empty($hazirlik['revizyon_gerekceleri']))
                                        <div style="color:#b91c1c;font-weight:600;margin-top:.2rem">
                                            🔔 Yasal Yenileme Tetikleyicisi (Md.12): {{ implode(', ', $hazirlik['revizyon_gerekceleri']) }}
                                        </div>
                                    @endif
                                </div>
                                <x-filament::button size="xs" color="warning" icon="heroicon-o-document-duplicate" wire:click="mevcutRdYeniRevizyonAc">
                                    Maddeleri Kopyalayarak Yeni Revizyon Aç
                                </x-filament::button>
                            </div>
                        @endif
                    </div>
                @endif

                <div>
                    <label style="font-weight:600;font-size:.85rem">Analiz Yöntemi <span class="mehse-hata">*</span></label>
                    <select wire:model.live="yontem"
                        style="margin-top:.35rem;width:100%;padding:.6rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                        <option value="">— Yöntem seçin —</option>
                        @foreach (config('isg.risk_yontemleri') as $k => $v)
                            <option value="{{ $k }}">{{ $v }}</option>
                        @endforeach
                    </select>
                    <p style="margin-top:.3rem;font-size:.78rem;color:rgb(107 114 128)">Kütüphane ve şablonlar bu yönteme göre süzülür. Yöntem tüm adımlarda aynı kalır.</p>
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem">
                    <div>
                        <label style="font-weight:600;font-size:.85rem">Rapor Tarihi <span class="mehse-hata">*</span></label>
                        <input type="date" wire:model.live="raporTarihi"
                            style="margin-top:.35rem;width:100%;padding:.55rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                    </div>
                    <div>
                        <label style="font-weight:600;font-size:.85rem">Geçerlilik Tarihi <span style="font-weight:400;color:rgb(107 114 128)">(otomatik, değiştirilebilir)</span></label>
                        <input type="date" wire:model="gecerlilikTarihi"
                            style="margin-top:.35rem;width:100%;padding:.55rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                    </div>
                    <div>
                        <label style="font-weight:600;font-size:.85rem">Hazırlayan İş Güvenliği Uzmanı</label>
                        <select wire:model="iguId"
                            style="margin-top:.35rem;width:100%;padding:.55rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                            <option value="">— Firmanın atanmış İGU'su —</option>
                            @foreach ($this->iguSecenekleri as $id => $ad)
                                <option value="{{ $id }}">{{ $ad }}</option>
                            @endforeach
                        </select>
                        <p style="margin-top:.3rem;font-size:.78rem;color:rgb(107 114 128)">Bu değerlendirmeyi firmanın atanmış İGU'sundan farklı biri hazırladıysa seçin.</p>
                    </div>
                </div>
            </div>
        </x-filament::section>
    @endif

    {{-- ============================ ADIM 2 =============================== --}}
    @if ($adim === 2)
        <x-filament::section icon="heroicon-o-queue-list" icon-color="primary">
            <x-slot name="heading">Risk Ekleme Yöntemi</x-slot>
            <x-slot name="description">Riskleri nasıl eklemek istediğinizi seçin</x-slot>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:1rem">
                @foreach ($yontemler as $anahtar => $y)
                    @php $secili = $yontemSecim === $anahtar; @endphp
                    <button type="button" wire:click="yontemSec('{{ $anahtar }}')"
                        @style([
                            'text-align:left;padding:1rem;border-radius:.75rem;cursor:pointer;position:relative;display:flex;flex-direction:column;gap:.5rem',
                            'border:2px solid '.($secili ? $mor : 'rgb(107 114 128 / .3)'),
                            'background:'.($secili ? 'rgb(37 99 235 / .08)' : 'transparent'),
                            'opacity:.55' => ! $y['hazir'],
                        ])>
                        @if ($y['onerilen'])
                            <span style="position:absolute;top:-.6rem;left:1rem;font-size:.68rem;font-weight:700;background:{{ $yesil }};color:#fff;padding:.15rem .5rem;border-radius:9999px">ÖNERİLEN</span>
                        @endif
                        @unless ($y['hazir'])
                            <span style="position:absolute;top:.5rem;right:.5rem;font-size:.68rem;color:rgb(107 114 128)">yakında</span>
                        @endunless
                        <div style="font-weight:700">{{ $y['ad'] }}</div>
                        <div style="font-size:.8rem;color:rgb(107 114 128)">{{ $y['aciklama'] }}</div>
                        <ul style="margin:0;padding-left:1rem;font-size:.75rem;color:rgb(107 114 128)">
                            @foreach ($y['maddeler'] as $m) <li>{{ $m }}</li> @endforeach
                        </ul>
                    </button>
                @endforeach
            </div>

            @if ($yontemSecim)
                <div style="margin-top:1rem;border:1px solid {{ $mor }};border-radius:.5rem;padding:.75rem;font-size:.85rem;background:rgb(37 99 235 / .06)">
                    <strong>{{ $yontemler[$yontemSecim]['ad'] }}</strong> seçildi. Devam etmek için "{{ $ileriEtiket[2] }}" butonuna tıklayın.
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
            <x-slot name="description">Analize eklenen: {{ count($secilenler) }} madde · sonra "İleri" ile tercihlere geçin</x-slot>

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
                                @error('aiEkipmanAdi') <div style="color:#b91c1c;font-size:.78rem;margin-top:.25rem">{{ $message }}</div> @enderror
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
                            <div wire:loading.remove wire:target="aiOzelEkipmanEkle" style="margin-top:.6rem;font-size:.82rem;color:#b45309">{{ $aiEkipmanHata }}</div>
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
                    @error('excelDosya') <span style="color:#b91c1c;font-size:.8rem">{{ $message }}</span> @enderror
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
                    @error('pdfDosya') <span style="color:#b91c1c;font-size:.8rem">{{ $message }}</span> @enderror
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
            <x-slot name="heading">Tercihler</x-slot>
            <x-slot name="description">Tüm maddelere uygulanacak varsayılanlar</x-slot>

            <div style="display:flex;flex-direction:column;gap:1rem;max-width:32rem">
                <div>
                    <label style="font-weight:600;font-size:.85rem">Analiz yöntemi</label>
                    <div style="margin-top:.35rem"><x-filament::badge color="gray">{{ config('isg.risk_yontemleri.'.$yontem) }}</x-filament::badge></div>
                    <p style="margin-top:.3rem;font-size:.75rem;color:rgb(107 114 128)">Yöntem adım 1'de seçildi; burada değiştirilemez.</p>
                </div>
                <label style="display:flex;align-items:center;gap:.6rem;font-size:.9rem">
                    <input type="checkbox" wire:model="etkilenenDiger">
                    Taşeron / ziyaretçiler de etkileniyor (tüm maddeler)
                </label>
                <div>
                    <label style="font-weight:600;font-size:.85rem">Varsayılan termin</label>
                    <input type="text" wire:model="varsayilanTermin" placeholder='gg.aa.yyyy veya "Sürekli"'
                        style="margin-top:.35rem;width:100%;padding:.55rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                </div>
            </div>
        </x-filament::section>
    @endif

    {{-- ============================ ADIM 5 =============================== --}}
    @if ($adim === 5)
        @php
            $ozet5 = $this->risklerimOzeti;
            $filtreliListe = $this->filtreliSecilenler();
        @endphp
        <x-filament::section icon="heroicon-o-table-cells" icon-color="primary">
            <x-slot name="heading">Risklerim ({{ count($secilenler) }})</x-slot>
            <x-slot name="description">
                {{ $this->fineKinney ? 'Olasılık × Frekans × Şiddet' : 'Olasılık × Şiddet' }} girin — puan, kontrol hiyerarşisi ve risk azaltma otomatik hesaplanır
            </x-slot>

            @if (count($secilenler) === 0)
                <p class="mehse-soluk-metin">Henüz madde yok. Adım 3'e dönüp ekleyin.</p>
            @else
                {{-- Canlı KPI Şeridi (FirstİSG + İSG Studio + İSG Suite) --}}
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.55rem;margin-bottom:.85rem">
                    <div style="{{ $kutu }};padding:.55rem .75rem">
                        <div style="font-size:.7rem;color:rgb(107 114 128)">Toplam Madde</div>
                        <div style="font-size:1.1rem;font-weight:800">{{ $ozet5['toplam'] }}</div>
                    </div>
                    <div style="{{ $kutu }};padding:.55rem .75rem;border-color:rgb(220 38 38 / .35)">
                        <div style="font-size:.7rem;color:#b91c1c">Çok Yüksek / Yüksek</div>
                        <div style="font-size:1.1rem;font-weight:800;color:#b91c1c">{{ $ozet5['yuksek_kritik'] }}</div>
                    </div>
                    <div style="{{ $kutu }};padding:.55rem .75rem;border-color:rgb(217 119 6 / .35)">
                        <div style="font-size:.7rem;color:#b45309">Orta / Önemli</div>
                        <div style="font-size:1.1rem;font-weight:800;color:#b45309">{{ $ozet5['orta'] }}</div>
                    </div>
                    <div style="{{ $kutu }};padding:.55rem .75rem;border-color:rgb(22 163 74 / .35)">
                        <div style="font-size:.7rem;color:#15803d">Hedef Risk Azaltma</div>
                        <div style="font-size:1.1rem;font-weight:800;color:#15803d">%{{ $ozet5['risk_azaltma_yuzde'] }}</div>
                    </div>
                    <div style="{{ $kutu }};padding:.55rem .75rem">
                        <div style="font-size:.7rem;color:rgb(107 114 128)">Önlem Eksik / Puansız</div>
                        <div style="font-size:1.1rem;font-weight:800">{{ $ozet5['eksik_onlem'] }} / {{ $ozet5['puansiz'] }}</div>
                    </div>
                </div>

                {{-- Hızlı Filtre Çipleri + Arama + Tek Tık Toplu Doldurma --}}
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.6rem;margin-bottom:.9rem;padding:.65rem .75rem;border-radius:.6rem;border:1px solid rgb(107 114 128 / .25);background:rgb(107 114 128 / .04)">
                    <div style="display:flex;flex-wrap:wrap;gap:.35rem;align-items:center">
                        @foreach ([
                            'hepsi' => 'Hepsi ('.$ozet5['toplam'].')',
                            'yuksek' => '🔴 Kritik / Yüksek ('.$ozet5['yuksek_kritik'].')',
                            'eksik_onlem' => '📝 Önlem Eksik ('.$ozet5['eksik_onlem'].')',
                            'puansiz' => '⚠️ Puansız ('.$ozet5['puansiz'].')',
                        ] as $fKey => $fAd)
                            <button type="button" wire:click="$set('riskFiltre', '{{ $fKey }}')"
                                style="padding:.3rem .65rem;border-radius:9999px;font-size:.75rem;font-weight:600;cursor:pointer;border:1px solid {{ $riskFiltre === $fKey ? $mor : 'rgb(107 114 128 / .35)' }};background:{{ $riskFiltre === $fKey ? $mor : 'transparent' }};color:{{ $riskFiltre === $fKey ? '#fff' : 'inherit' }}">
                                {{ $fAd }}
                            </button>
                        @endforeach
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:.45rem;align-items:center">
                        <input type="search" wire:model.live.debounce.250ms="riskArama" placeholder="Bölüm, tehlike veya önlem ara…"
                            style="padding:.35rem .65rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem;min-width:200px">
                        <x-filament::button size="xs" color="gray" icon="heroicon-o-bolt" wire:click="eksikMevcutOnlemleriDoldur">
                            Boş Mevcut Durumu Doldur
                        </x-filament::button>
                        <x-filament::button size="xs" color="primary" icon="heroicon-o-plus" wire:click="bosMaddeEkle">
                            + Madde
                        </x-filament::button>
                    </div>
                </div>
            @endif

            <div style="display:flex;flex-direction:column;gap:.75rem">
                @forelse ($filtreliListe as $i => $m)
                    @php
                        $p = $this->maddePuani($m);
                        $aktifHiyerarsi = \App\Models\RiskDegerlendirmesi::kontrolHiyerarsisiTahmin($m['oneri'] ?? null);
                    @endphp
                    <div wire:key="madde-{{ $m['anahtar'] }}" style="{{ $kutu }};padding:.85rem">
                        <div style="display:flex;justify-content:space-between;gap:1rem">
                            <div style="flex:1">
                                <input type="text" wire:model.blur="secilenler.{{ $i }}.tehlike" placeholder="Tehlike"
                                    style="width:100%;font-weight:600;padding:.35rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .25);background:transparent">
                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;margin-top:.4rem">
                                    <input type="text" wire:model.blur="secilenler.{{ $i }}.bolum" placeholder="Bölüm"
                                        style="padding:.3rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .25);background:transparent;font-size:.82rem">
                                    <input type="text" wire:model.blur="secilenler.{{ $i }}.faaliyet" placeholder="Faaliyet"
                                        style="padding:.3rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .25);background:transparent;font-size:.82rem">
                                </div>
                                <div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;margin-top:.4rem">
                                    <input type="text" wire:model.blur="secilenler.{{ $i }}.mevcut_onlem" placeholder="Mevcut durum / önlemler"
                                        style="padding:.3rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .25);background:transparent;font-size:.8rem">
                                    <input type="text" wire:model.blur="secilenler.{{ $i }}.oneri" placeholder="Alınacak önlem / DÖF"
                                        style="padding:.3rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .25);background:transparent;font-size:.8rem">
                                </div>
                                {{-- ISO 45001 Kontrol Hiyerarşisi Tek Tık Etiketleri --}}
                                <div style="display:flex;flex-wrap:wrap;gap:.3rem;align-items:center;margin-top:.4rem">
                                    <span style="font-size:.7rem;color:rgb(107 114 128)">Kontrol Hiyerarşisi:</span>
                                    @foreach (\App\Models\SahaBulgusu::KONTROL_HIYERARSISI_KISA as $hk => $hAd)
                                        @php $secH = $aktifHiyerarsi === $hk; $hRenk = \App\Models\SahaBulgusu::KONTROL_HIYERARSISI_RENK[$hk] ?? '#64748b'; @endphp
                                        <button type="button" wire:click="hiyerarsiEtiketiUygula({{ $i }}, '{{ $hk }}')"
                                            style="padding:.12rem .45rem;border-radius:9999px;font-size:.68rem;font-weight:600;cursor:pointer;border:1px solid {{ $hRenk }};background:{{ $secH ? $hRenk : 'transparent' }};color:{{ $secH ? '#fff' : $hRenk }}">
                                            {{ $hAd }}
                                        </button>
                                    @endforeach
                                </div>
                                @if (!empty($m['mevzuat']))
                                    <div style="font-size:.75rem;color:rgb(107 114 128);margin-top:.3rem">📖 {{ $m['mevzuat'] }}</div>
                                @endif
                                @if (!empty($m['hazop']))
                                    {{-- HAZOP senaryosu: Excel'den gelen alanlar (kılavuz, nedenler, sonuçlar, korumalar). --}}
                                    <dl style="display:grid;grid-template-columns:auto 1fr;gap:.15rem .6rem;font-size:.78rem;margin-top:.4rem">
                                        @foreach (['parametre' => 'Parametre', 'kilavuz' => 'Kılavuz', 'neden' => 'Olası nedenler', 'sonuc' => 'Olası sonuçlar', 'korumalar' => 'Doğrulanacak korumalar'] as $alan => $etiket)
                                            @if (filled($m['hazop'][$alan] ?? null))
                                                <dt class="mehse-soluk-metin">{{ $etiket }}</dt>
                                                <dd style="margin:0">{{ $m['hazop'][$alan] }}</dd>
                                            @endif
                                        @endforeach
                                    </dl>
                                @endif
                            </div>
                            <button type="button" wire:click="maddeCikar('{{ $m['anahtar'] }}')"
                                style="background:none;border:none;color:#b91c1c;cursor:pointer;font-size:1.1rem;flex-shrink:0">✕</button>
                        </div>

                        {{-- HAZOP puansızdır: Olasılık / Şiddet seçicileri ve puan gösterilmez. --}}
                        @unless ($yontem === 'hazop')
                        <div style="display:flex;flex-wrap:wrap;align-items:flex-end;gap:.6rem;margin-top:.6rem">
                            <div>
                                <label class="mehse-soluk">{{ \App\Support\RiskSkorlama::eksenEtiketleri($yontem)['olasilik'] }}</label>
                                <select wire:model.live="secilenler.{{ $i }}.olasilik"
                                    style="display:block;padding:.35rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent">
                                    <option value="">—</option>
                                    @foreach (\App\Support\RiskSkorlama::olcek($yontem, 'olasilik') as $deger => $etiket)
                                        <option value="{{ $deger }}">{{ $deger }} — {{ $etiket }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @if ($this->fineKinney)
                                <div>
                                    <label class="mehse-soluk">{{ \App\Support\RiskSkorlama::eksenEtiketleri($yontem)['frekans'] }}</label>
                                    <select wire:model.live="secilenler.{{ $i }}.frekans"
                                        style="display:block;padding:.35rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent">
                                        <option value="">—</option>
                                        @foreach (\App\Support\RiskSkorlama::olcek($yontem, 'frekans') as $deger => $etiket)
                                            <option value="{{ $deger }}">{{ $deger }} — {{ $etiket }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <div>
                                <label class="mehse-soluk">{{ \App\Support\RiskSkorlama::eksenEtiketleri($yontem)['siddet'] }}</label>
                                <select wire:model.live="secilenler.{{ $i }}.siddet"
                                    style="display:block;padding:.35rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent">
                                    <option value="">—</option>
                                    @foreach (\App\Support\RiskSkorlama::olcek($yontem, 'siddet') as $deger => $etiket)
                                        <option value="{{ $deger }}">{{ $deger }} — {{ $etiket }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div style="padding:.3rem .7rem;border-radius:.4rem;font-weight:700;color:#fff;background:{{ $p['renk'] }}">
                                {{ $p['puan'] ? $p['puan'].' · '.$p['duzey'] : 'puan yok' }}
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
        </x-filament::section>
    @endif

    {{-- ============================ ADIM 6 =============================== --}}
    @if ($adim === 6)
        <x-filament::section icon="heroicon-o-document-check" icon-color="primary">
            <x-slot name="heading">Önizleme & Kaydet</x-slot>
            <x-slot name="description">Kontrol edin ve risk değerlendirmesini kaydedin</x-slot>

            <div style="display:flex;flex-wrap:wrap;gap:.75rem;margin-bottom:1rem">
                <x-filament::badge>{{ $this->firma?->unvan }}</x-filament::badge>
                <x-filament::badge color="gray">{{ config('isg.risk_yontemleri.'.$yontem) }}</x-filament::badge>
                <x-filament::badge color="gray">Rapor: {{ $raporTarihi }}</x-filament::badge>
                @if ($this->firma?->tehlike_sinifi)
                    <x-filament::badge :color="match ($this->firma->tehlike_sinifi) { 'cok_tehlikeli' => 'danger', 'tehlikeli' => 'warning', default => 'success' }">{{ $this->firma->tehlikeSinifiEtiketi() }} · {{ $this->firma->riskGecerlilikYili() }} yıl geçerli</x-filament::badge>
                @endif
                <x-filament::badge color="gray">Geçerlilik: {{ $gecerlilikTarihi }}</x-filament::badge>
                <x-filament::badge color="gray">{{ count($secilenler) }} madde</x-filament::badge>
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                @foreach ($this->duzeyDagilimi as $duzey => $adet)
                    <div style="{{ $kutu }};padding:.4rem .75rem;font-size:.85rem"><strong>{{ $adet }}</strong> · {{ $duzey }}</div>
                @endforeach
            </div>

            {{-- Canlı Belge Önizleme (İSG Studio + İSG Pratik + FirstİSG) --}}
            @php $ozet6 = $this->risklerimOzeti; @endphp
            <div style="{{ $kutu }};padding:.9rem;margin-top:1rem">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap">
                    <div>
                        <div style="font-weight:700;font-size:.92rem">📄 Canlı Belge Önizleme (Kapak + Risk Azaltma + Tablo)</div>
                        <div style="font-size:.78rem;color:rgb(107 114 128)">
                            Hedef risk azaltma: <strong style="color:#15803d">%{{ $ozet6['risk_azaltma_yuzde'] }}</strong> ·
                            Kontrol Hiyerarşisi: Eliminasyon {{ $ozet6['hiyerarsi']['eliminasyon'] }}, İkame {{ $ozet6['hiyerarsi']['ikame'] }}, Mühendislik {{ $ozet6['hiyerarsi']['muhendislik'] }}, İdari {{ $ozet6['hiyerarsi']['idari'] }}, KKD {{ $ozet6['hiyerarsi']['kkd'] }}
                        </div>
                    </div>
                    <x-filament::button size="xs" color="gray" wire:click="$toggle('canliOnizlemeAcik')">
                        {{ $canliOnizlemeAcik ? 'Önizlemeyi Gizle' : 'Canlı Önizlemeyi Göster' }}
                    </x-filament::button>
                </div>

                @if ($canliOnizlemeAcik && ! empty($ozet6['onizleme_maddeler']))
                    <div style="margin-top:.75rem;overflow-x:auto">
                        <table style="width:100%;border-collapse:collapse;font-size:.76rem">
                            <thead>
                                <tr style="background:rgb(37 99 235 / .1)">
                                    <th style="text-align:left;padding:.4rem .5rem;border:1px solid rgb(107 114 128 / .25)">#</th>
                                    <th style="text-align:left;padding:.4rem .5rem;border:1px solid rgb(107 114 128 / .25)">Bölüm</th>
                                    <th style="text-align:left;padding:.4rem .5rem;border:1px solid rgb(107 114 128 / .25)">Tehlike</th>
                                    <th style="text-align:center;padding:.4rem .5rem;border:1px solid rgb(107 114 128 / .25)">İlk Risk</th>
                                    <th style="text-align:center;padding:.4rem .5rem;border:1px solid rgb(107 114 128 / .25)">Kontrol</th>
                                    <th style="text-align:left;padding:.4rem .5rem;border:1px solid rgb(107 114 128 / .25)">Önlem / DÖF</th>
                                    <th style="text-align:center;padding:.4rem .5rem;border:1px solid rgb(107 114 128 / .25)">Termin</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($ozet6['onizleme_maddeler'] as $oi => $om)
                                    <tr>
                                        <td style="padding:.35rem .5rem;border:1px solid rgb(107 114 128 / .2)">{{ $oi + 1 }}</td>
                                        <td style="padding:.35rem .5rem;border:1px solid rgb(107 114 128 / .2)">{{ $om['bolum'] }}</td>
                                        <td style="padding:.35rem .5rem;border:1px solid rgb(107 114 128 / .2)">{{ \Illuminate\Support\Str::limit($om['tehlike'], 75) }}</td>
                                        <td style="text-align:center;padding:.35rem .5rem;border:1px solid rgb(107 114 128 / .2)">
                                            <span style="display:inline-block;padding:.1rem .4rem;border-radius:.3rem;color:#fff;font-weight:700;background:{{ $om['renk'] }}">{{ $om['puan'] ? $om['puan'].' ('.$om['duzey_kisa'].')' : '—' }}</span>
                                        </td>
                                        <td style="text-align:center;padding:.35rem .5rem;border:1px solid rgb(107 114 128 / .2);font-weight:600">{{ $om['hiyerarsi_etiket'] }}</td>
                                        <td style="padding:.35rem .5rem;border:1px solid rgb(107 114 128 / .2)">{{ \Illuminate\Support\Str::limit($om['oneri'], 85) }}</td>
                                        <td style="text-align:center;padding:.35rem .5rem;border:1px solid rgb(107 114 128 / .2)">{{ $om['termin'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if ($ozet6['toplam'] > 15)
                            <div style="font-size:.73rem;color:rgb(107 114 128);margin-top:.35rem">
                                İlk 15 en yüksek riskli madde önizleniyor (toplam {{ $ozet6['toplam'] }} madde PDF, Word ve Excel çıktısına puana göre sıralı basılır; SHA-256 doğrulama özeti ve DÖF Takip Çizelgesi otomatik eklenir).
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Risk değerlendirme ekibi (imza bloğu) — sistemden otomatik --}}
            <div style="{{ $kutu }};padding:.85rem;margin-top:1rem">
                <div style="font-weight:600;font-size:.9rem;margin-bottom:.5rem">Risk Değerlendirme Ekibi (imza bloğu)</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,200px),1fr));gap:.5rem">
                    @foreach ($this->ekipOnizleme as $gorev => $uyeler)
                        <div style="font-size:.82rem">
                            <div style="color:rgb(107 114 128);font-size:.75rem">{{ $gorev }}</div>
                            @forelse ($uyeler as $u)
                                <div style="font-weight:600">{{ $u['ad_soyad'] }}@if (! empty($u['imza_gorseli'])) <span style="color:{{ $yesil }};font-weight:400;font-size:.75rem">· imza kayıtlı</span>@endif</div>
                            @empty
                                <div style="color:#b45309">Tanımlı değil</div>
                            @endforelse
                        </div>
                    @endforeach
                </div>
                <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.5rem">
                    Ekip; firmaya atanan İSG profesyonelleri ve Atama Yazıları'ndan otomatik gelir. İşveren / vekili ve destek elemanı kayıttan sonra açılan sayfada eklenir.
                </p>
                {{-- 02.11.2026: İSG Risk Değerlendirmesi Yönetmeliği Md. 6 — ekipte çalışan temsilcisi bulunur --}}
                @if ($this->firma && empty($this->ekipOnizleme['Çalışan Temsilcisi'] ?? []))
                    <div role="alert" style="margin-top:.6rem;padding:.6rem .8rem;border-radius:.5rem;border:1px solid rgb(220 38 38 / .45);background:rgb(220 38 38 / .07);font-size:.82rem;color:#b91c1c">
                        <strong>⚠️ Yasal Uyarı:</strong> Çalışan temsilcisi imzası bulunmayan risk analizi teftişte geçersiz sayılabilir (6331 s. Kanun Md. 6, İSG Risk Değerlendirmesi Yönetmeliği Md. 6).
                        Çalışan temsilcisini <a href="{{ \App\Filament\Pages\CalisanTemsilcisiSecimi::getUrl(['firma' => $this->firma->id]) }}" style="text-decoration:underline;color:inherit">Çalışan Temsilcisi Seçimi</a>
                        ya da Atama Yazıları'ndan belirleyin; PDF'te imza yeri noktalı çizgiyle açık bırakılır.
                    </div>
                @endif
            </div>

            @unless ($this->tumMaddelerPuanli())
                <p style="margin-top:1rem;color:#b91c1c;font-size:.85rem">Bazı maddelerin puanı eksik — Adım 5'e dönün.</p>
            @endunless

            @if (($mukerrer = $this->mukerrerSayisi()) > 0)
                <div style="{{ $kutu }};margin-top:1rem;padding:.75rem 1rem;border-color:rgb(217 119 6 / .5);background:rgb(217 119 6 / .06);display:flex;flex-wrap:wrap;gap:.75rem;align-items:center">
                    <div style="font-size:.88rem;flex:1;min-width:240px">
                        <strong>{{ $mukerrer }}</strong> mükerrer madde var (bölüm, faaliyet, tehlike ve risk metni aynı).
                        Kaydetmeden önce silmek ister misiniz? En dolu olan kalır.
                    </div>
                    <x-filament::button color="warning" icon="heroicon-o-trash" wire:click="mukerrerleriSil">Mükerrerleri sil</x-filament::button>
                </div>
            @endif

            <div style="margin-top:1.25rem;display:flex;gap:.75rem">
                <x-filament::button color="primary" icon="heroicon-o-check" wire:click="kaydet" :disabled="! $this->tumMaddelerPuanli()">Kaydet</x-filament::button>
            </div>
            <p style="font-size:.78rem;color:rgb(107 114 128);margin-top:.4rem">
                Kaydettikten sonra açılan sayfada kapak, prosedür, risk tablosu ve ekip imzalarıyla birlikte "PDF", "Word" veya "Excel" olarak indirebilirsiniz.
            </p>

            {{-- Sektör şablonu olarak kaydet --}}
            <div style="{{ $kutu }};padding:.85rem;margin-top:1.25rem">
                <div style="font-weight:600;font-size:.9rem">📋 Sektör şablonu olarak kaydet</div>
                <p style="font-size:.8rem;color:rgb(107 114 128);margin:.35rem 0 .6rem">
                    Bu risk setini bir sektöre etiketleyip saklayın; aynı sektörden yeni firma gelince
                    "Şablonlar" yönteminden tek tıkla uygularsınız.
                </p>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.6rem">
                    <input type="text" wire:model="sablonAd" placeholder="Şablon adı (örn. Küçük ofis)"
                        style="padding:.5rem .7rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.85rem">
                    <select wire:model="sablonSektor"
                        style="padding:.5rem .7rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.85rem">
                        <option value="">Sektör seçin…</option>
                        @foreach (config('isg.risk_ai.sektorler') as $k => $s)
                            <option value="{{ $k }}" @selected($aiSektor === $k)>{{ $s['ad'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="margin-top:.6rem">
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-bookmark"
                        wire:click="sablonlaKaydet" :disabled="count($secilenler) === 0">
                        Şablon olarak kaydet
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>
    @endif

    {{-- NAVİGASYON ------------------------------------------------------- --}}
    <div style="display:flex;align-items:center;justify-content:space-between;margin-top:.5rem;padding-bottom:1.5rem;padding-right:4rem">
        <div>
            @if ($adim > 1)
                <x-filament::button color="gray" icon="heroicon-o-chevron-left" wire:click="geri">Geri</x-filament::button>
            @endif
        </div>
        <div style="font-size:.8rem;color:rgb(107 114 128)">{{ $adim }} / 6</div>
        <div>
            @if ($adim < 6 && ! ($adim === 3 && in_array($yontemSecim, ['ai', 'sablon', 'excel'], true)))
                <x-filament::button icon="heroicon-o-chevron-right" icon-position="after"
                    wire:click="ileri" :disabled="! $this->adimGecerli($adim)">
                    {{ $ileriEtiket[$adim] ?? 'İleri' }}
                </x-filament::button>
            @endif
        </div>
    </div>
</x-filament-panels::page>
