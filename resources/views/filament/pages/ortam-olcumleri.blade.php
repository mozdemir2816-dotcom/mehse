@php
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    $girdi = 'width:100%;padding:.4rem .55rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $yetkiSecenekleri = \App\Support\OrtamOlcumHesapMotoru::labYetkiSecenekleri();
    $aktifYetki = $yetkiSecenekleri[$labYetkiDurumu] ?? $yetkiSecenekleri['evet'];
    $kategoriler = \App\Support\OrtamOlcumHesapMotoru::kategoriler();
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        İşyerinde risk değerlendirmesine göre yapılması gereken ortam ve kişisel maruziyet ölçümlerini
        (gürültü LEX,8h, titreşim A(8), 18 toz / 34 kimyasal &amp; sinerji, TS EN 12464-1 aydınlatma,
        WBGT ve PMV/PPD) hesaplayın, takip edin; PDF, Word (.docx), Excel ve tek tıkla DÖF/Onaylı Defter çıktısı alın.
    </p>

    {{-- FİRMA + LABORATUVAR YETKİ KONTROLÜ --}}
    <x-filament::section icon="heroicon-o-beaker" icon-color="primary">
        <x-slot name="heading">Firma &amp; Laboratuvar Yeterlik Kontrolü</x-slot>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.85rem;align-items:end">
            <div>
                <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Firma</label>
                <select wire:model.live="firmaId" style="{{ $girdi }}">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            @if ($this->firma)
                <div>
                    <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">
                        Laboratuvar İSGÜM / TÜRKAK Yeterlik veya Ön Yeterlik Belgesi (RG 27.01.2023/32086)
                    </label>
                    <select wire:model.live="labYetkiDurumu" style="{{ $girdi }}">
                        @foreach ($yetkiSecenekleri as $kod => $bilgi)
                            <option value="{{ $kod }}">{{ $bilgi['etiket'] }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>

        @if ($this->firma && $aktifYetki['uyari'])
            <div style="margin-top:.75rem;padding:.65rem .9rem;border-radius:.6rem;border:1px solid {{ $labYetkiDurumu === 'hayir' ? 'rgb(220 38 38 / .45)' : 'rgb(217 119 6 / .45)' }};background:{{ $labYetkiDurumu === 'hayir' ? 'rgb(254 242 242 / .9)' : 'rgb(255 251 235 / .9)' }};color:{{ $labYetkiDurumu === 'hayir' ? '#991b1b' : '#92400e' }};font-size:.82rem;font-weight:600">
                {{ $aktifYetki['uyari'] }}
            </div>
        @endif
    </x-filament::section>

    @if ($this->firma)
        @php
            $terminEtiket = config('isg.ortam_olcum.termin_durumlari');
            $terminRenk = ['guncel' => 'rgb(22 163 74 / .55)', 'yaklasan' => 'rgb(245 158 11 / .6)', 'gecikmis' => 'rgb(220 38 38 / .6)', 'olculmedi' => 'rgb(107 114 128 / .45)'];
            $terminler = collect($satirlar)->map(fn ($s) => \App\Models\OrtamOlcumu::terminDurumu($s));
            $sonucSay = collect($satirlar)->countBy(fn ($s) => $s['sonuc'] ?? 'bekliyor');
            $sinerjiler = $this->kimyasalSinerji;
            $katOzeti = $this->kategoriOzeti;
        @endphp

        {{-- ÖZET KARTLARI --}}
        @if (count($satirlar))
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(135px,1fr));gap:.75rem">
                @foreach ([
                    ['Toplam ölçüm', count($satirlar), 'inherit'],
                    ['Güncel', $terminler->filter(fn ($t) => $t === 'guncel')->count(), '#15803d'],
                    ['Yaklaşan', $terminler->filter(fn ($t) => $t === 'yaklasan')->count(), '#b45309'],
                    ['Gecikmiş', $terminler->filter(fn ($t) => $t === 'gecikmis')->count(), '#dc2626'],
                    ['Önlem gerekli', $sonucSay['sinir'] ?? 0, '#b45309'],
                    ['Sınır değer aşımı', $sonucSay['asim'] ?? 0, '#dc2626'],
                ] as [$ad, $sayi, $renk])
                    <div style="{{ $kutu }};padding:.7rem 1rem">
                        <div class="mehse-soluk">{{ $ad }}</div>
                        <div style="font-size:1.4rem;font-weight:700;color:{{ $sayi > 0 ? $renk : 'inherit' }}">{{ $sayi }}</div>
                    </div>
                @endforeach
            </div>

            {{-- ÇOKLU KİMYASAL TOPLAM ETKİ ORANI (∑ Ci/OELi) UYARILARI --}}
            @foreach ($sinerjiler as $sin)
                <div style="border:1px solid {{ $sin['asim'] ? 'rgb(220 38 38 / .45)' : 'rgb(217 119 6 / .45)' }};background:{{ $sin['asim'] ? 'rgb(254 242 242 / .9)' : 'rgb(255 251 235 / .9)' }};border-radius:.75rem;padding:.75rem 1rem;font-size:.83rem;color:{{ $sin['asim'] ? '#991b1b' : '#92400e' }}">
                    <strong>Çoklu Kimyasal Sinerji Uyarısı (∑ Ci/OELi = {{ number_format($sin['toplam_oran'], 2, ',', '.') }}):</strong>
                    {{ $sin['mesaj'] }}
                </div>
            @endforeach

            @if (($sonucSay['asim'] ?? 0) > 0)
                <div style="border:1px solid rgb(220 38 38 / .35);background:rgb(254 242 242 / .85);border-radius:.75rem;padding:.75rem 1rem;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
                    <div style="font-size:.84rem;color:var(--mt-tehlike-koyu, #991b1b)">
                        <strong>{{ $sonucSay['asim'] }} ölçümde sınır değer aşımı / yetersiz düzey tespit edildi.</strong>
                        <span style="opacity:.85">6331 m.10 kapsamında düzeltici faaliyet başlatıp Onaylı Deftere işleyebilirsiniz.</span>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                        <x-filament::button size="xs" color="danger" icon="heroicon-o-wrench-screwdriver" wire:click="asimlariDofaAktar">
                            Aşımlardan DÖF Oluştur
                        </x-filament::button>
                        <x-filament::button size="xs" color="gray" icon="heroicon-o-book-open" wire:click="asimlariDeftereAktar">
                            Onaylı Deftere İşle
                        </x-filament::button>
                    </div>
                </div>
            @endif
        @endif

        {{-- SEKME ÇUBUĞU: ÖLÇÜM LİSTESİ | HESAPLAMA MOTORU | DEĞERLENDİRME & AKSİYON --}}
        <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.25rem">
            @foreach ([
                'liste' => ['Ölçüm Takip Listesi ('.count($satirlar).')', 'heroicon-o-clipboard-document-check'],
                'hesaplayici' => ['İş Hijyeni Hesap Motoru (7 Kategori) & Toplu Ekle', 'heroicon-o-calculator'],
                'degerlendirme' => ['Değerlendirme, Önlem Çipleri & Görüş', 'heroicon-o-chart-bar'],
            ] as $sekmeKod => [$sekmeAd, $sekmeIkon])
                <x-filament::button
                    size="sm"
                    :color="$aktifSekme === $sekmeKod ? 'primary' : 'gray'"
                    :icon="$sekmeIkon"
                    wire:click="$set('aktifSekme', '{{ $sekmeKod }}')"
                >
                    {{ $sekmeAd }}
                </x-filament::button>
            @endforeach
        </div>

        {{-- ==================== SEKME 2: İŞ HİJYENİ HESAP MOTORU ==================== --}}
        @if ($aktifSekme === 'hesaplayici')
            <x-filament::section icon="heroicon-o-calculator" icon-color="primary">
                <x-slot name="heading">İş Hijyeni Hesap Motoru (TS EN / ISO &amp; Türk İSG Mevzuatı)</x-slot>
                <x-slot name="description">Ölçüm değerini hesaplayıp mevzuat eşiğiyle anında doğrulayın ve tek tıkla firmanın ölçüm listesine ekleyin.</x-slot>

                <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:1rem">
                    @foreach ($kategoriler as $kod => $bilgi)
                        <x-filament::button
                            size="xs"
                            :color="$hesapKategori === $kod ? 'primary' : 'gray'"
                            wire:click="$set('hesapKategori', '{{ $kod }}')"
                        >
                            {{ $bilgi['kisaltma'] }}
                        </x-filament::button>
                    @endforeach
                </div>

                {{-- Ortak Konum / Rapor Alanları --}}
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.6rem;margin-bottom:.85rem">
                    <div>
                        <label style="font-size:.76rem;font-weight:600">Bölge / Ölçüm Yeri</label>
                        <input type="text" wire:model.blur="hBolge" style="{{ $girdi }}" placeholder="örn. Boyahane / Pres Hattı">
                    </div>
                    <div>
                        <label style="font-size:.76rem;font-weight:600">Kişi (Kişisel Ölçümse)</label>
                        <input type="text" wire:model.blur="hCalisan" style="{{ $girdi }}" placeholder="İsteğe bağlı">
                    </div>
                    <div>
                        <label style="font-size:.76rem;font-weight:600">Ölçüm Tarihi</label>
                        <input type="date" wire:model.blur="hOlcumTarihi" style="{{ $girdi }}">
                    </div>
                    <div>
                        <label style="font-size:.76rem;font-weight:600">Laboratuvar</label>
                        <input type="text" wire:model.blur="hLaboratuvar" style="{{ $girdi }}" placeholder="Akredite Lab.">
                    </div>
                    <div>
                        <label style="font-size:.76rem;font-weight:600">Rapor No</label>
                        <input type="text" wire:model.blur="hRaporNo" style="{{ $girdi }}" placeholder="İsteğe bağlı">
                    </div>
                </div>

                {{-- Kategoriye Özel Hesap Girdileri --}}
                <div style="{{ $kutu }};background:rgb(107 114 128 / .04)">
                    @if ($hesapKategori === 'gurultu')
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:.6rem">
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Ölçülen Düzey — dB(A)</label>
                                <input type="text" wire:model.live.debounce.300ms="hGurultuDb" style="{{ $girdi }}" placeholder="örn. 89,4">
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Günlük Süre (saat, ≤24)</label>
                                <input type="text" wire:model.live.debounce.300ms="hSure" style="{{ $girdi }}" placeholder="8">
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Tepe Değeri — dB(C) (ops.)</label>
                                <input type="text" wire:model.live.debounce.300ms="hGurultuTepe" style="{{ $girdi }}" placeholder="Eşik: 135/137/140">
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">KKD ile Kulağa Ulaşan dB(A)</label>
                                <input type="text" wire:model.live.debounce.300ms="hGurultuKkd" style="{{ $girdi }}" placeholder="örn. 76 (opsiyonel)">
                            </div>
                        </div>
                    @elseif ($hesapKategori === 'titresim')
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:.6rem">
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Titreşim Türü</label>
                                <select wire:model.live="hTitresimTip" style="{{ $girdi }}">
                                    <option value="el_kol">El-Kol Titreşimi (Eylem 2,5 / Sınır 5 m/s²)</option>
                                    <option value="tum_vucut">Tüm Vücut Titreşimi (Eylem 0,5 / Sınır 1,15 m/s²)</option>
                                </select>
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Ölçülen Titreşim (m/s²)</label>
                                <input type="text" wire:model.live.debounce.300ms="hTitresimMs2" style="{{ $girdi }}" placeholder="örn. 4,2">
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Günlük Süre (saat)</label>
                                <input type="text" wire:model.live.debounce.300ms="hSure" style="{{ $girdi }}" placeholder="8">
                            </div>
                        </div>
                    @elseif ($hesapKategori === 'toz')
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:.6rem">
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Toz Türü (19 Mevzuat Şablonu)</label>
                                <select wire:model.live="hTozKod" style="{{ $girdi }}">
                                    @foreach (\App\Support\OrtamOlcumHesapMotoru::tozKatalogu() as $tk => $tv)
                                        <option value="{{ $tk }}">{{ $tv['ad'] }} ({{ $tv['sinir'] }} {{ $tv['birim'] }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Ölçülen Değer</label>
                                <input type="text" wire:model.live.debounce.300ms="hTozDeger" style="{{ $girdi }}" placeholder="örn. 2,8">
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Maruziyet Süresi (saat)</label>
                                <input type="text" wire:model.live.debounce.300ms="hSure" style="{{ $girdi }}" placeholder="8">
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Özel Sınır (ops.)</label>
                                <input type="text" wire:model.live.debounce.300ms="hTozOzelSinir" style="{{ $girdi }}" placeholder="Boş = mevzuat">
                            </div>
                        </div>
                    @elseif ($hesapKategori === 'kimyasal')
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.6rem">
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Kimyasal Madde (35 Madde — RG 2023)</label>
                                <select wire:model.live="hKimyasalKod" style="{{ $girdi }}">
                                    @foreach (\App\Support\OrtamOlcumHesapMotoru::kimyasalKatalogu() as $kk => $kv)
                                        <option value="{{ $kk }}">{{ $kv['ad'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Birim</label>
                                <select wire:model.live="hKimyasalBirim" style="{{ $girdi }}">
                                    <option value="mg/m³">mg/m³</option>
                                    <option value="ppm">ppm</option>
                                </select>
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">8s Ölçülen (TWA)</label>
                                <input type="text" wire:model.live.debounce.300ms="hKimyasalDeger" style="{{ $girdi }}" placeholder="örn. 115">
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">15 dk Ölçülen (STEL, ops.)</label>
                                <input type="text" wire:model.live.debounce.300ms="hKimyasalStel" style="{{ $girdi }}" placeholder="Opsiyonel">
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Süre (saat)</label>
                                <input type="text" wire:model.live.debounce.300ms="hSure" style="{{ $girdi }}" placeholder="8">
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Özel Sınır (ops.)</label>
                                <input type="text" wire:model.live.debounce.300ms="hKimyasalOzelSinir" style="{{ $girdi }}" placeholder="Boş = EK-1">
                            </div>
                        </div>
                    @elseif ($hesapKategori === 'aydinlatma')
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:.6rem">
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Görev / Alan (TS EN 12464-1 · 31 Şablon)</label>
                                <select wire:model.live="hAydinlatmaKod" style="{{ $girdi }}">
                                    @foreach (\App\Support\OrtamOlcumHesapMotoru::aydinlatmaKatalogu() as $ak => $av)
                                        <option value="{{ $ak }}">{{ $av['grup'] }} · {{ $av['ad'] }} ({{ $av['hedef'] }} lüks)</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Ölçülen Ortalama (lüks)</label>
                                <input type="text" wire:model.live.debounce.300ms="hAydinlatmaLux" style="{{ $girdi }}" placeholder="örn. 245">
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Özel Hedef Lüks (ops.)</label>
                                <input type="text" wire:model.live.debounce.300ms="hAydinlatmaOzelHedef" style="{{ $girdi }}" placeholder="Boş = TS EN hedef">
                            </div>
                        </div>
                    @elseif ($hesapKategori === 'wbgt')
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.6rem">
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Giriş Yöntemi</label>
                                <select wire:model.live="hWbgtMod" style="{{ $girdi }}">
                                    <option value="dogrudan">WBGT Raporda Var (°C)</option>
                                    <option value="golge">Kapalı Alan / Gölge (0,7·Yaş + 0,3·Küre)</option>
                                    <option value="gunes">Güneş Altı (0,7·Yaş + 0,2·Küre + 0,1·Hava)</option>
                                </select>
                            </div>
                            @if ($hWbgtMod === 'dogrudan')
                                <div>
                                    <label style="font-size:.76rem;font-weight:600">WBGT (°C)</label>
                                    <input type="text" wire:model.live.debounce.300ms="hWbgtDogrudan" style="{{ $girdi }}" placeholder="örn. 29,5">
                                </div>
                            @else
                                <div>
                                    <label style="font-size:.76rem;font-weight:600">Doğal Yaş Termometre (°C)</label>
                                    <input type="text" wire:model.live.debounce.300ms="hWbgtYas" style="{{ $girdi }}" placeholder="Tw">
                                </div>
                                <div>
                                    <label style="font-size:.76rem;font-weight:600">Küre Sıcaklığı (°C)</label>
                                    <input type="text" wire:model.live.debounce.300ms="hWbgtKure" style="{{ $girdi }}" placeholder="Tg">
                                </div>
                                @if ($hWbgtMod === 'gunes')
                                    <div>
                                        <label style="font-size:.76rem;font-weight:600">Hava Sıcaklığı (°C)</label>
                                        <input type="text" wire:model.live.debounce.300ms="hWbgtHava" style="{{ $girdi }}" placeholder="Ta">
                                    </div>
                                @endif
                            @endif
                            <div>
                                <label style="font-size:.76rem;font-weight:600">İş Yükü (TS EN ISO 7243)</label>
                                <select wire:model.live="hWbgtIsYuku" style="{{ $girdi }}">
                                    @foreach (\App\Support\OrtamOlcumHesapMotoru::wbgtReferansMatrisi() as $wk => $wv)
                                        <option value="{{ $wk }}">{{ $wv['ad'] }} ({{ $wv['alismis'] }}/{{ $wv['alismamis'] }} °C)</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="font-size:.76rem;font-weight:600">Çalışan Alışkanlığı</label>
                                <select wire:model.live="hWbgtAlismis" style="{{ $girdi }}">
                                    <option value="1">Sıcağa Alışmış Çalışan</option>
                                    <option value="0">Yeni Başlayan / Alışmamış</option>
                                </select>
                            </div>
                        </div>
                    @elseif ($hesapKategori === 'pmv')
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.6rem">
                            <div>
                                <label style="font-size:.76rem;font-weight:600">PMV Değeri (−3 çok soğuk · 0 rahat · +3 çok sıcak)</label>
                                <input type="text" wire:model.live.debounce.300ms="hPmvDeger" style="{{ $girdi }}" placeholder="örn. 0,9">
                            </div>
                        </div>
                    @endif

                    {{-- Canlı Hesap Sonucu Kartı --}}
                    @if ($onizleme = $this->hesapOnizleme)
                        @php
                            $oRenk = match ($onizleme['sonuc']) {
                                'asim' => ['#b91c1c', 'rgb(254 242 242 / .9)', 'rgb(220 38 38 / .4)'],
                                'sinir' => ['#92400e', 'rgb(255 251 235 / .9)', 'rgb(217 119 6 / .4)'],
                                default => ['#15803d', 'rgb(240 253 244 / .9)', 'rgb(22 163 74 / .4)'],
                            };
                        @endphp
                        <div style="margin-top:.85rem;padding:.75rem 1rem;border-radius:.65rem;border:1px solid {{ $oRenk[2] }};background:{{ $oRenk[1] }};display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.75rem">
                            <div style="color:{{ $oRenk[0] }};font-size:.84rem;max-width:760px">
                                <div style="font-weight:700;font-size:.92rem">
                                    Sonuç: {{ $onizleme['deger'] }} {{ $onizleme['birim'] }}
                                    @if (isset($onizleme['ppd'])) · PPD %{{ $onizleme['ppd'] }} @endif
                                    — {{ $onizleme['etiket'] }}
                                </div>
                                <div style="margin-top:.2rem">{{ $onizleme['aciklama'] }}</div>
                            </div>
                            <x-filament::button size="sm" icon="heroicon-o-plus-circle" wire:click="hesapSonucunuListeyeEkle">
                                Ölçüm Listesine Ekle
                            </x-filament::button>
                        </div>
                    @endif
                </div>

                {{-- EXCEL / LİSTEDEN TOPLU YAPIŞTIR --}}
                <div style="{{ $kutu }};margin-top:1rem">
                    <div style="font-weight:700;font-size:.86rem;margin-bottom:.4rem">Excel / Rapor Listesinden Toplu Ölçüm Ekle</div>
                    <p class="mehse-soluk" style="font-size:.76rem;margin-bottom:.5rem">
                        Her satıra <code>Bölge ; Parametre / Görev ; Ölçülen Değer [; Sınır] [; Birim]</code> biçiminde yazın veya Excel'den 3–5 sütunu doğrudan yapıştırın.
                    </p>
                    <div style="display:grid;grid-template-columns:220px 1fr;gap:.6rem;align-items:start">
                        <div>
                            <label style="font-size:.75rem;font-weight:600">Kategori</label>
                            <select wire:model="topluKategori" style="{{ $girdi }}">
                                @foreach ($kategoriler as $kod => $bilgi)
                                    <option value="{{ $kod }}">{{ $bilgi['kisaltma'] }}</option>
                                @endforeach
                            </select>
                            <div style="margin-top:.5rem">
                                <x-filament::button size="xs" icon="heroicon-o-document-plus" wire:click="topluListedenEkle">
                                    Satırları İçe Aktar
                                </x-filament::button>
                            </div>
                        </div>
                        <textarea wire:model="topluMetin" rows="4" style="{{ $girdi }};font-family:monospace" placeholder="Montaj Hattı; Orta Montaj Aydınlatma; 245; 300; lüks&#10;Boyahane; Toluen; 115; 192; mg/m³&#10;Boyahane; Ksilen; 105; 221; mg/m³"></textarea>
                    </div>
                </div>
            </x-filament::section>
        @endif

        {{-- ==================== SEKME 3: DEĞERLENDİRME, ÖNLEM ÇİPLERİ & GÖRÜŞ ==================== --}}
        @if ($aktifSekme === 'degerlendirme')
            <x-filament::section icon="heroicon-o-chart-bar" icon-color="primary">
                <x-slot name="heading">Kategori Bazlı Uygunluk Özeti &amp; Aksiyon Planı</x-slot>

                @if (count($katOzeti))
                    <div style="overflow-x:auto;margin-bottom:1rem">
                        <table style="width:100%;border-collapse:collapse;font-size:.81rem">
                            <thead>
                                <tr style="background:rgb(107 114 128 / .08);text-align:left">
                                    <th style="padding:.45rem .6rem">Kategori</th>
                                    <th style="padding:.45rem .6rem;width:70px;text-align:center">Toplam</th>
                                    <th style="padding:.45rem .6rem;width:75px;text-align:center;color:#15803d">Uygun</th>
                                    <th style="padding:.45rem .6rem;width:95px;text-align:center;color:#b45309">Önlem Gerekli</th>
                                    <th style="padding:.45rem .6rem;width:95px;text-align:center;color:#dc2626">Sınır Dışı</th>
                                    <th style="padding:.45rem .6rem;min-width:180px">Dağılım</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($katOzeti as $ko)
                                    @php
                                        $t = max(1, $ko['toplam']);
                                        $pU = round(($ko['uygun'] / $t) * 100);
                                        $pS = round(($ko['sinir'] / $t) * 100);
                                        $pA = round(($ko['asim'] / $t) * 100);
                                    @endphp
                                    <tr style="border-top:1px solid rgb(107 114 128 / .18)">
                                        <td style="padding:.45rem .6rem;font-weight:600">{{ $ko['ad'] }}</td>
                                        <td style="padding:.45rem .6rem;text-align:center">{{ $ko['toplam'] }}</td>
                                        <td style="padding:.45rem .6rem;text-align:center;color:#15803d;font-weight:600">{{ $ko['uygun'] }}</td>
                                        <td style="padding:.45rem .6rem;text-align:center;color:#b45309;font-weight:600">{{ $ko['sinir'] }}</td>
                                        <td style="padding:.45rem .6rem;text-align:center;color:#dc2626;font-weight:700">{{ $ko['asim'] }}</td>
                                        <td style="padding:.45rem .6rem">
                                            <div style="height:10px;border-radius:999px;overflow:hidden;background:rgb(107 114 128 / .15);display:flex">
                                                @if ($pU > 0)<div style="width:{{ $pU }}%;background:#16a34a"></div>@endif
                                                @if ($pS > 0)<div style="width:{{ $pS }}%;background:#f59e0b"></div>@endif
                                                @if ($pA > 0)<div style="width:{{ $pA }}%;background:#dc2626"></div>@endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                {{-- Aşım / Önlem Gerekli Noktalar + Tıklanabilir Önlem Çipleri --}}
                @php
                    $aksiyonIndeksleri = collect($satirlar)->keys()->filter(fn ($idx) => in_array($satirlar[$idx]['sonuc'] ?? 'bekliyor', ['asim', 'sinir'], true))->values();
                @endphp

                @if ($aksiyonIndeksleri->isEmpty())
                    <p class="mehse-soluk" style="font-size:.84rem">Sınır aşımı veya önlem gerektiren ölçüm kaydı bulunmuyor.</p>
                @else
                    <div style="display:flex;flex-direction:column;gap:.85rem">
                        @foreach ($aksiyonIndeksleri as $idx)
                            @php
                                $as = $satirlar[$idx];
                                $kat = \App\Support\OrtamOlcumHesapMotoru::satirKategorisi($as);
                                $cipler = \App\Support\OrtamOlcumHesapMotoru::kategoriOnlemCipleri($kat);
                                $asimMi = ($as['sonuc'] ?? '') === 'asim';
                            @endphp
                            <div style="{{ $kutu }};border-color:{{ $asimMi ? 'rgb(220 38 38 / .45)' : 'rgb(217 119 6 / .45)' }}">
                                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.5rem;margin-bottom:.5rem">
                                    <div>
                                        <span style="font-weight:700;font-size:.88rem">{{ $as['parametre'] }}</span>
                                        @if (filled($as['bolge'] ?? null))
                                            <span style="font-size:.8rem;opacity:.75"> · {{ $as['bolge'] }}</span>
                                        @endif
                                        <span style="font-size:.78rem;margin-left:.4rem;padding:.1rem .45rem;border-radius:999px;background:{{ $asimMi ? 'rgb(254 226 226)' : 'rgb(254 243 199)' }};color:{{ $asimMi ? '#991b1b' : '#92400e' }};font-weight:600">
                                            {{ $as['olculen_deger'] ?? '—' }} {{ $as['birim'] ?? '' }} (Sınır: {{ $as['sinir_deger'] ?? '—' }})
                                        </span>
                                    </div>
                                    <div style="display:flex;gap:.35rem">
                                        <x-filament::button size="xs" color="danger" icon="heroicon-o-wrench-screwdriver" wire:click="asimlariDofaAktar({{ $idx }})">DÖF'e Aktar</x-filament::button>
                                        <x-filament::button size="xs" color="gray" icon="heroicon-o-book-open" wire:click="asimlariDeftereAktar({{ $idx }})">Deftere İşle</x-filament::button>
                                    </div>
                                </div>

                                <div style="font-size:.74rem;font-weight:600;margin-bottom:.35rem;opacity:.8">Önerilen Önlemler (eklemek için tıklayın):</div>
                                <div style="display:flex;flex-wrap:wrap;gap:.35rem;margin-bottom:.6rem">
                                    @foreach ($cipler as $cip)
                                        <button type="button" wire:click="onlemCipiEkle({{ $idx }}, '{{ addslashes($cip) }}')"
                                            style="font-size:.73rem;padding:.2rem .55rem;border-radius:999px;border:1px solid rgb(59 130 246 / .35);background:rgb(239 246 255 / .75);color:#1e40af;cursor:pointer;text-align:left">
                                            + {{ $cip }}
                                        </button>
                                    @endforeach
                                </div>

                                <div style="display:grid;grid-template-columns:2fr 1fr 150px;gap:.5rem">
                                    <div>
                                        <label style="font-size:.74rem;font-weight:600">Alınacak Önlemler</label>
                                        <textarea wire:model.blur="satirlar.{{ $idx }}.eylem_onlemler" rows="2" style="{{ $girdi }}" placeholder="Yukarıdaki önerilerden seçin veya yazın"></textarea>
                                    </div>
                                    <div>
                                        <label style="font-size:.74rem;font-weight:600">Sorumlu</label>
                                        <input type="text" wire:model.blur="satirlar.{{ $idx }}.eylem_sorumlu" style="{{ $girdi }}" placeholder="Bakım / Üretim Şefi">
                                    </div>
                                    <div>
                                        <label style="font-size:.74rem;font-weight:600">Bitiş Tarihi</label>
                                        <input type="date" wire:model.blur="satirlar.{{ $idx }}.eylem_termin" style="{{ $girdi }}">
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Değerlendirme Görüşü (PDF & Word Raporuna Basılır) --}}
                <div style="{{ $kutu }};margin-top:1rem">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;margin-bottom:.45rem">
                        <label style="font-size:.82rem;font-weight:700">Rapor Değerlendirme Görüşü (PDF &amp; Word Çıktısında Yer Alır)</label>
                        <x-filament::button size="xs" color="gray" icon="heroicon-o-sparkles" wire:click="otomatikGorusuDoldur">
                            Otomatik Görüş Üret
                        </x-filament::button>
                    </div>
                    <textarea wire:model.blur="degerlendirmeGorusu" rows="3" style="{{ $girdi }}"
                        placeholder="{{ \App\Support\OrtamOlcumHesapMotoru::otomatikDegerlendirmeGorusu($satirlar, $labYetkiDurumu) }}"></textarea>
                    <p class="mehse-soluk" style="font-size:.74rem;margin-top:.35rem">
                        Boş bırakılırsa PDF ve Word raporuna yukarıdaki otomatik özet görüş basılır. Kayıtları en az 10 yıl saklayın (özel mevzuatta daha uzun süre varsa ona uyun).
                    </p>
                </div>
            </x-filament::section>
        @endif

        {{-- ==================== SEKME 1: KATALOG + ÖLÇÜM TAKİP LİSTESİ ==================== --}}
        @if ($aktifSekme === 'liste')
            {{-- KATALOG + SERBEST EKLEME --}}
            <x-filament::section icon="heroicon-o-plus-circle" icon-color="gray" collapsible collapsed>
                <x-slot name="heading">Katalogdan veya Serbest Ölçüm Ekle</x-slot>

                <div style="display:flex;flex-direction:column;gap:.5rem">
                    @foreach ($this->katalog as $grup => $maddeler)
                        <div style="{{ $kutu }}">
                            <div style="font-weight:600;font-size:.85rem;margin-bottom:.5rem">{{ $grup }}</div>
                            <div style="display:flex;flex-wrap:wrap;gap:.4rem">
                                @foreach ($maddeler as $m)
                                    <x-filament::button size="xs" color="gray" icon="heroicon-o-plus"
                                        wire:click="katalogdanEkle('{{ addslashes($grup) }}', '{{ addslashes($m['ad']) }}')">
                                        {{ $m['ad'] }} <span style="opacity:.6">· önerilen {{ $m['periyot_ay'] }} ay</span>
                                    </x-filament::button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="mehse-metin-soluk" style="font-size:.78rem;margin-top:.5rem">
                    Katalogdaki süreler <b>önerilen sıklıktır</b>. Mevzuatta ortam ölçümü için genel ve sabit bir periyot yoktur;
                    sıklık risk değerlendirmesine ve önceki ölçüm sonucuna göre belirlenir. Periyodu satırda değiştirebilirsiniz.
                </p>

                <div style="{{ $kutu }};margin-top:.75rem;display:grid;grid-template-columns:2fr 1.5fr .8fr auto;gap:.5rem;align-items:end">
                    <div>
                        <label style="font-size:.78rem;font-weight:600">Ölçüm parametresi (serbest)</label>
                        <input type="text" wire:model="yeniParametre" style="{{ $girdi }}" placeholder="örn. Kaynak Dumanı - Kaynakhane">
                    </div>
                    <div>
                        <label style="font-size:.78rem;font-weight:600">Grup</label>
                        <input type="text" wire:model="yeniGrup" style="{{ $girdi }}" placeholder="Diğer">
                    </div>
                    <div>
                        <label style="font-size:.78rem;font-weight:600">Periyot (ay, öneri)</label>
                        <input type="number" min="1" wire:model="yeniPeriyot" style="{{ $girdi }}">
                    </div>
                    <x-filament::button size="sm" wire:click="serbestOlcumEkle">Ekle</x-filament::button>
                </div>
            </x-filament::section>

            {{-- ÖLÇÜM LİSTESİ --}}
            <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
                <x-slot name="heading">Ölçüm Listesi ({{ count($satirlar) }})</x-slot>
                <x-slot name="description">Değişiklikleri kaydetmek için sağ üstteki “Kaydet” butonunu kullanın.</x-slot>

                @if (count($satirlar) === 0)
                    <p style="color:rgb(107 114 128);font-size:.85rem">Yukarıdan katalogla ekleyin veya “İş Hijyeni Hesap Motoru” sekmesinden hesaplayarak ölçüm ekleyin.</p>
                @else
                    <div style="overflow-x:auto">
                        <table style="width:100%;border-collapse:collapse;font-size:.8rem;min-width:1020px">
                            <thead>
                                <tr style="text-align:left;background:rgb(107 114 128 / .08)">
                                    <th style="padding:.5rem">Parametre</th>
                                    <th style="padding:.5rem;width:130px">Bölge / Ölçüm Noktası</th>
                                    <th style="padding:.5rem;width:64px" title="Önerilen sıklık; risk değerlendirmesine göre değiştirilebilir">Periyot (ay)*</th>
                                    <th style="padding:.5rem;width:130px">Ölçüm Tarihi</th>
                                    <th style="padding:.5rem;width:150px">Laboratuvar / Rapor No</th>
                                    <th style="padding:.5rem;width:160px">Ölçülen / Sınır / Birim</th>
                                    <th style="padding:.5rem;width:150px">Sonuç &amp; Eşik Ölçeği</th>
                                    <th style="padding:.5rem;width:130px">Sonraki Ölçüm</th>
                                    <th style="padding:.5rem;width:90px">Durum</th>
                                    <th style="padding:.5rem"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($satirlar as $i => $s)
                                    @php
                                        $olcek = \App\Support\OrtamOlcumHesapMotoru::satirOlcekVerisi($s);
                                    @endphp
                                    <tr style="border-top:1px solid rgb(107 114 128 / .18)">
                                        <td style="padding:.4rem">
                                            <div style="font-weight:600">{{ $s['parametre'] }}</div>
                                            <div style="color:rgb(107 114 128);font-size:.75rem">{{ $s['grup'] }}</div>
                                            @if (filled($s['not'] ?? null))
                                                <div style="font-size:.7rem;color:#475569;margin-top:.2rem">{{ \Illuminate\Support\Str::limit($s['not'], 110) }}</div>
                                            @endif
                                        </td>
                                        <td style="padding:.4rem">
                                            <input type="text" wire:model.blur="satirlar.{{ $i }}.bolge" aria-label="Bölge / ölçüm noktası" style="{{ $girdi }}">
                                            <input type="text" wire:model.blur="satirlar.{{ $i }}.calisan_ad" placeholder="Kişi (kişisel ölçüm)" aria-label="Ölçüm yapılan kişi" style="{{ $girdi }};margin-top:.2rem">
                                        </td>
                                        <td style="padding:.4rem"><input type="number" min="1" wire:model.blur="satirlar.{{ $i }}.periyot_ay" style="{{ $girdi }}"></td>
                                        <td style="padding:.4rem"><input type="date" wire:model.blur="satirlar.{{ $i }}.olcum_tarihi" style="{{ $girdi }}"></td>
                                        <td style="padding:.4rem">
                                            <input type="text" wire:model.blur="satirlar.{{ $i }}.laboratuvar" placeholder="Yetkili laboratuvar" style="{{ $girdi }};margin-bottom:.2rem">
                                            <input type="text" wire:model.blur="satirlar.{{ $i }}.yetki_no" placeholder="TÜRKAK / İSGÜM Yetki No" style="{{ $girdi }};margin-bottom:.2rem">
                                            <input type="text" wire:model.blur="satirlar.{{ $i }}.rapor_no" placeholder="Rapor no" style="{{ $girdi }}">
                                            <div style="display:flex;gap:.35rem;align-items:center;margin-top:.25rem;flex-wrap:wrap">
                                                <button type="button" wire:click="mountAction('labRaporuYukle', { index: {{ $i }} })"
                                                    style="font-size:.7rem;font-weight:600;color:var(--mt-vurgu, #1D4ED8);background:none;border:none;cursor:pointer;padding:0">
                                                    📎 {{ filled($s['rapor_dosyasi'] ?? null) ? 'Lab PDF Değiştir' : 'Lab PDF Yükle' }}
                                                </button>
                                                @if (filled($s['rapor_dosyasi'] ?? null))
                                                    <button type="button" wire:click="labRaporuIndir({{ $i }})"
                                                        style="font-size:.7rem;font-weight:700;color:var(--mt-basari, #15803D);background:none;border:none;cursor:pointer;padding:0">
                                                        ⬇ PDF İndir
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                        <td style="padding:.4rem">
                                            <div style="display:flex;gap:.2rem">
                                                <input type="text" wire:model.blur="satirlar.{{ $i }}.olculen_deger" placeholder="Ölçülen" style="{{ $girdi }}">
                                                <input type="text" wire:model.blur="satirlar.{{ $i }}.sinir_deger" placeholder="Sınır" style="{{ $girdi }}">
                                            </div>
                                            <input type="text" wire:model.blur="satirlar.{{ $i }}.birim" placeholder="Birim (dB(A), mg/m³ ...)" style="{{ $girdi }};margin-top:.2rem">
                                            <input type="text" wire:model.blur="satirlar.{{ $i }}.belirsizlik" placeholder="Belirsizlik (±)" aria-label="Ölçüm belirsizliği" style="{{ $girdi }};margin-top:.2rem">
                                        </td>
                                        <td style="padding:.4rem">
                                            <select wire:model.blur="satirlar.{{ $i }}.sonuc" style="{{ $girdi }}">
                                                @foreach ($this->sonuclar as $anahtar => $etiket)
                                                    <option value="{{ $anahtar }}">{{ $etiket }}</option>
                                                @endforeach
                                            </select>
                                            @if ($olcek)
                                                <div style="margin-top:.35rem">
                                                    <div style="position:relative;height:7px;border-radius:999px;background:linear-gradient(90deg,#22c55e 0%,#22c55e 45%,#f59e0b 45%,#f59e0b 78%,#ef4444 78%,#ef4444 100%)">
                                                        <div style="position:absolute;top:-2px;left:calc({{ $olcek['yuzde'] }}% - 4px);width:8px;height:11px;border-radius:2px;background:#111827;border:1px solid #fff"></div>
                                                    </div>
                                                    <div style="display:flex;justify-content:space-between;font-size:.64rem;color:#64748b;margin-top:.12rem">
                                                        <span>{{ $olcek['sol'] }}</span>
                                                        <span style="font-weight:700;color:{{ $olcek['renk'] }}">{{ $olcek['etiket'] }}</span>
                                                        <span>{{ $olcek['sag'] }}</span>
                                                    </div>
                                                </div>
                                            @endif
                                            @php
                                                $gurultu = \App\Models\OrtamOlcumu::gurultuMu($s['birim'] ?? null, $s['parametre'] ?? null)
                                                    && ! str_contains(mb_strtolower((string) ($s['birim'] ?? ''), 'UTF-8'), 'db(c)')
                                                        ? \App\Models\OrtamOlcumu::gurultuEylemSeviyesi($s['olculen_deger'] ?? null)
                                                        : null;
                                            @endphp
                                            @if ($gurultu && $gurultu['kod'] !== 'uygun')
                                                <div style="font-size:.72rem;margin-top:.25rem" title="{{ $gurultu['aksiyon'] }}">{{ $gurultu['etiket'] }}</div>
                                            @endif
                                        </td>
                                        <td style="padding:.4rem">
                                            <input type="date" wire:model.blur="satirlar.{{ $i }}.sonraki_olcum_tarihi" style="{{ $girdi }}">
                                            <div class="mehse-soluk">boş = otomatik</div>
                                        </td>
                                        <td style="padding:.4rem">
                                            <span style="font-size:.75rem;padding:.1rem .5rem;border-radius:999px;white-space:nowrap;border:1px solid {{ $terminRenk[$terminler[$i]] }}">{{ $terminEtiket[$terminler[$i]] }}</span>
                                        </td>
                                        <td style="padding:.4rem;text-align:center;white-space:nowrap">
                                            @if (($s['sonuc'] ?? '') === 'asim')
                                                <x-filament::button size="xs" color="danger" icon="heroicon-o-wrench-screwdriver" wire:click="asimlariDofaAktar({{ $i }})" title="Bu aşımı DÖF Oluştur'a aktar">DÖF</x-filament::button>
                                                <x-filament::button size="xs" color="gray" icon="heroicon-o-book-open" wire:click="asimlariDeftereAktar({{ $i }})" title="Bu aşımı Onaylı Deftere işle">Defter</x-filament::button>
                                            @endif
                                            @if (filled($s['olcum_tarihi'] ?? null))
                                                <x-filament::button size="xs" color="gray" icon="heroicon-o-arrow-path" wire:click="yeniOlcum({{ $i }})" title="Mevcut sonucu geçmişe al, yeni ölçüm gir">Yeni ölçüm</x-filament::button>
                                            @endif
                                            <button type="button" wire:click="olcumSil({{ $i }})" wire:confirm="Bu ölçüm satırı (geçmişiyle birlikte) silinsin mi?"
                                                style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer;font-size:1rem">✕</button>
                                        </td>
                                    </tr>
                                    @if (! empty($s['gecmis']))
                                        <tr>
                                            <td colspan="10" style="padding:0 .4rem .5rem">
                                                <details class="mehse-soluk">
                                                    <summary style="cursor:pointer">Önceki ölçümler ({{ count($s['gecmis']) }})</summary>
                                                    <table style="width:100%;border-collapse:collapse;margin-top:.3rem">
                                                        @foreach (array_reverse($s['gecmis']) as $g)
                                                            <tr>
                                                                <td style="padding:.2rem .4rem">{{ filled($g['olcum_tarihi'] ?? null) ? \Illuminate\Support\Carbon::parse($g['olcum_tarihi'])->format('d.m.Y') : '—' }}</td>
                                                                <td style="padding:.2rem .4rem">{{ $g['olculen_deger'] ?? '—' }} {{ $g['birim'] ?? '' }} (sınır {{ $g['sinir_deger'] ?? '—' }})</td>
                                                                <td style="padding:.2rem .4rem">{{ $this->sonuclar[$g['sonuc'] ?? 'bekliyor'] ?? '' }}</td>
                                                                <td style="padding:.2rem .4rem">{{ $g['laboratuvar'] ?? '' }} {{ filled($g['rapor_no'] ?? null) ? '· '.$g['rapor_no'] : '' }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </table>
                                                </details>
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div style="margin-top:1rem">
                    <label style="font-size:.8rem;font-weight:600">Genel Not</label>
                    <input type="text" wire:model.blur="genelNot" style="{{ $girdi }}" placeholder="örn. Ölçümleri yapan laboratuvar akreditasyon no; risk değerlendirmesi referansı">
                </div>
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
