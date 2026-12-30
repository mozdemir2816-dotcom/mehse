@php
    $lbl = 'font-weight:600;font-size:.82rem;display:block;margin-bottom:.25rem';
    $inp = 'width:100%;padding:.45rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $sinifRenk = ['dusuk' => '#15803d', 'orta' => '#b45309', 'yuksek' => '#dc2626'];
    $ozelSorular = ['kapali_otopark' => 'Kapalı otopark var mı?', 'bodrum' => 'Bodrum kat var mı?', 'konaklama' => 'Konaklama / yataklı bölüm var mı?', 'toplanti' => 'Toplantı / eğlence alanı var mı?', 'kazan_dairesi' => 'Kazan dairesi var mı?'];
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Bina kullanımı, kat/kullanıcı yükü, bölümler ve faaliyet/depolama risklerini girin;
        bina yangın tehlike sınıfı otomatik belirlenir (Binaların Yangından Korunması Hakkında
        Yönetmelik). Kütüphaneden tespit seçip "Değerlendirme Raporu" alın.
    </p>

    <x-filament::section icon="heroicon-o-fire" icon-color="danger">
        <x-slot name="heading">Firma</x-slot>
        <select wire:model.live="firmaId" style="{{ $inp }};max-width:420px">
            <option value="">— Firma seçin —</option>
            @foreach ($this->firmalar as $id => $ad)
                <option value="{{ $id }}">{{ $ad }}</option>
            @endforeach
        </select>
    </x-filament::section>

    @if ($this->firma)
        {{-- Tehlike sınıfı önizleme --}}
        <div style="border:2px solid {{ $sinifRenk[$this->anlikSinif] }};border-radius:.75rem;padding:1rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.75rem">
            <div>
                <div style="font-size:.75rem;color:rgb(107 114 128);font-weight:700">BİNA YANGIN TEHLİKE SINIFI</div>
                <div style="font-size:1.5rem;font-weight:800;color:{{ $sinifRenk[$this->anlikSinif] }}">{{ $this->siniflar[$this->anlikSinif] }}</div>
            </div>
            <label style="display:flex;align-items:center;gap:.4rem;font-size:.8rem">
                <input type="checkbox" wire:model.live="sinifElle"> Sınıfı elle belirle
                @if ($sinifElle)
                    <select wire:model.live="elleSinif" style="{{ $inp }};max-width:160px;margin-left:.5rem">
                        <option value="">— seçin —</option>
                        @foreach ($this->siniflar as $a => $ad) <option value="{{ $a }}">{{ $ad }}</option> @endforeach
                    </select>
                @endif
            </label>
        </div>

        {{-- BYKHY hesapları (02.11.2026) --}}
        @php $h = $this->hesap; $say = fn ($n) => number_format((float) $n, fmod((float) $n, 1) ? 2 : 0, ',', '.'); @endphp
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.6rem">
            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.6rem;padding:.7rem .85rem">
                <div style="font-size:.75rem;color:rgb(107 114 128);font-weight:700">TOPLAM KAPALI ALAN</div>
                <div style="font-size:1.15rem;font-weight:800">{{ $h['alan'] ? $say($h['alan']).' m²' : '—' }}</div>
                <div class="mehse-soluk">{{ $h['alan'] ? 'Tüm katların toplamı (girdiğiniz değer)' : 'Toplam kapalı alanı girin' }}</div>
            </div>
            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.6rem;padding:.7rem .85rem">
                <div style="font-size:.75rem;color:rgb(107 114 128);font-weight:700">KULLANICI YÜKÜ (Md.32, Ek-5/A)</div>
                <div style="font-size:1.15rem;font-weight:800">{{ $h['yuk']['esas'] ? $say($h['yuk']['esas']).' kişi' : '—' }}</div>
                <div class="mehse-soluk">
                    @if ($h['yuk']['hesaplanan']) {{ $say($h['alan']) }} m² ÷ {{ $say($h['yuk']['katsayi']) }} m²/kişi = {{ $h['yuk']['hesaplanan'] }} · @endif
                    @if ($h['yuk']['calisan']) çalışan {{ $h['yuk']['calisan'] }} · @endif
                    @if ($h['yuk']['girilen']) beyan {{ $h['yuk']['girilen'] }} · @endif
                    büyük olan esas alınır
                </div>
            </div>
            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.6rem;padding:.7rem .85rem">
                <div style="font-size:.75rem;color:rgb(107 114 128);font-weight:700">ASGARİ SÖNDÜRÜCÜ (Md.99/2)</div>
                <div style="font-size:1.15rem;font-weight:800">{{ $h['ysc'] ? $h['ysc']['adet'].' adet 6 kg KKT' : '—' }}@if ($h['ysc']['uzman_adet'] ?? null) <span style="font-size:.85rem;color:var(--mt-tehlike-koyu, #b91c1c)">· uzman önerisi {{ $h['ysc']['uzman_adet'] }} adet</span>@endif</div>
                <div class="mehse-soluk">
                    @if ($h['ysc']) Her {{ $h['ysc']['birim'] }} m²'ye 1 adet, ulaşma ≤ 25 m{{ $h['ysc']['tekerlekli'] ? ' · tekerlekli: '.implode(', ', $h['ysc']['tekerlekli']) : '' }} @else Toplam kapalı alanı girin @endif
                </div>
            </div>
        </div>

        {{-- 1. BİNA / KULLANIM --}}
        <x-filament::section icon="heroicon-o-building-office-2" icon-color="danger">
            <x-slot name="heading">1. Bina Kullanımı ve Yangın Tehlike Sınıfı Ön Belirlemesi</x-slot>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem">
                <div><label style="{{ $lbl }}">İnceleme Yeri / Bölüm</label><input type="text" wire:model="incelemeYeri" style="{{ $inp }}"></div>
                <div>
                    <label style="{{ $lbl }}">Yapı Durumu</label>
                    <select wire:model="yapiDurumu" style="{{ $inp }}">
                        <option value="">— seçin —</option>
                        @foreach ($this->yapiDurumlari as $y) <option value="{{ $y }}">{{ $y }}</option> @endforeach
                    </select>
                </div>
                <div>
                    <label style="{{ $lbl }}">İşletme / Kullanım Türü</label>
                    <select wire:model.live="kullanimTuru" style="{{ $inp }}">
                        <option value="">— seçin —</option>
                        @foreach ($this->kullanimTurleri as $a => $ad) <option value="{{ $a }}">{{ $ad }}</option> @endforeach
                    </select>
                </div>
                <div><label style="{{ $lbl }}">Toplam Kapalı Alan (m²) <span style="font-weight:400">— tüm katların toplamı, bodrum dahil</span></label><input type="number" min="0" step="0.01" wire:model.live.debounce.500ms="tabanAlaniM2" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Uzman önerisi: her … m²'ye 1 söndürücü <span style="font-weight:400">(boşsa yalnız yönetmelik; ör. 200)</span></label><input type="number" min="50" max="499" wire:model.live.debounce.500ms="yscUzmanM2" placeholder="Yönetmelik: {{ $h['ysc']['birim'] ?? 250 }} m²" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Zemin Üstü Kat Sayısı</label><input type="number" min="0" wire:model.live.debounce.500ms="katSayisi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Bilinen azami kişi sayısı <span style="font-weight:400">(boşsa alan ve çalışan sayısından hesaplanır)</span></label><input type="number" min="0" wire:model.live.debounce.500ms="kullaniciYuku" style="{{ $inp }}"></div>
            </div>

            <div style="margin-top:1rem">
                <label style="{{ $lbl }}">Kullanımın Kısa Açıklaması</label>
                <textarea wire:model="kullanimAciklamasi" rows="2" style="{{ $inp }}"></textarea>
            </div>

            <div style="margin-top:1rem">
                <label style="{{ $lbl }}">Özel Kullanım Bilgileri</label>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.35rem">
                    @foreach ($ozelSorular as $anahtar => $soru)
                        <label style="display:flex;align-items:center;gap:.35rem;font-size:.8rem;cursor:pointer">
                            <input type="checkbox" wire:model="ozelKullanimlar.{{ $anahtar }}"> {{ $soru }}
                        </label>
                    @endforeach
                </div>
            </div>
        </x-filament::section>

        {{-- 2. BÖLÜMLER --}}
        <x-filament::section icon="heroicon-o-squares-2x2" icon-color="warning">
            <x-slot name="heading">2. İşletmede Bulunan Bölümler</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.35rem">
                @foreach ($this->bolumKutuphanesi as $b)
                    <label style="display:flex;align-items:center;gap:.35rem;font-size:.8rem;cursor:pointer">
                        <input type="checkbox" wire:model.live="bolumler" value="{{ $b }}"> {{ $b }}
                    </label>
                @endforeach
            </div>
        </x-filament::section>

        {{-- 3. RİSKLER --}}
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger">
            <x-slot name="heading">3. Ek Faaliyet / Depolama Riskleri</x-slot>
            <x-slot name="description">Seçilen risklerin en yükseği bina yangın tehlike sınıfını belirler.</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:.35rem">
                @foreach ($this->riskKutuphanesi as $risk => $sinif)
                    <label style="display:flex;align-items:center;gap:.35rem;font-size:.8rem;cursor:pointer">
                        <input type="checkbox" wire:model.live="riskler" value="{{ $risk }}"> {{ $risk }}
                        <span style="font-size:.68rem;color:{{ $sinifRenk[$sinif] }};font-weight:700">[{{ $this->siniflar[$sinif] }}]</span>
                    </label>
                @endforeach
            </div>
        </x-filament::section>

        {{-- 4. TESPİTLER --}}
        <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
            <x-slot name="heading">4. Tespit ve Öneriler ({{ count($tespitler) }})</x-slot>

            <div style="display:flex;flex-wrap:wrap;gap:.35rem;margin-bottom:.75rem">
                @foreach ($this->tespitKutuphanesi as $i => $t)
                    <x-filament::button size="xs" color="gray" icon="heroicon-o-plus" wire:click="tespitEkle({{ $i }})">
                        {{ \Illuminate\Support\Str::limit($t['madde'], 48) }}
                    </x-filament::button>
                @endforeach
            </div>

            <div x-data="{ metin: '' }" style="display:flex;gap:.5rem;margin-bottom:.75rem">
                <input type="text" x-model="metin" placeholder="Serbest tespit ekle…" style="{{ $inp }}">
                <x-filament::button size="sm" x-on:click="$wire.serbestTespitEkle(metin); metin=''">Ekle</x-filament::button>
            </div>

            @forelse ($tespitler as $i => $t)
                <div style="display:flex;gap:.5rem;align-items:start;margin-bottom:.3rem;font-size:.82rem">
                    <span style="font-weight:700;color:rgb(107 114 128)">{{ $i + 1 }}.</span>
                    <span style="flex:1">{{ $t['madde'] }}</span>
                    <button type="button" wire:click="oncelikDegistir({{ $i }})" title="Önceliği değiştirmek için tıklayın" style="font-size:.75rem;color:{{ $t['oncelik'] === 'yuksek' ? 'var(--mt-tehlike, #dc2626)' : 'var(--mt-uyari, #b45309)' }};font-weight:700;border:1px solid currentColor;border-radius:.3rem;padding:0 .35rem;background:none;cursor:pointer">{{ $t['oncelik'] === 'yuksek' ? 'Yüksek' : 'Orta' }} ⇄</button>
                    <button type="button" wire:click="tespitSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);border:none;background:none;cursor:pointer">✕</button>
                </div>
            @empty
                <p style="font-size:.82rem;color:rgb(107 114 128)">Kütüphaneden tespit ekleyin.</p>
            @endforelse

            <div style="margin-top:1rem">
                <label style="{{ $lbl }}">Genel Not / Değerlendirme</label>
                <textarea wire:model="genelNot" rows="2" style="{{ $inp }}"></textarea>
            </div>
        </x-filament::section>

        {{-- 5. KALORİFİK YANGIN YÜKÜ ANALİZİ (TS EN 1991-1-2 · JRC 2014 · BYKHY) --}}
        @php
            $yy = $this->yanginYukuAnalizi;
            $aktifMahal = $this->aktifMahalAnalizi;
            $whatIf = $this->whatIfSonuc;
            $seviyeStil = [
                'dusuk' => ['bg' => 'rgb(21 128 61 / .12)', 'fg' => '#15803d', 'ad' => 'Düşük Yoğunluk'],
                'orta' => ['bg' => 'rgb(180 83 9 / .12)', 'fg' => '#b45309', 'ad' => 'Orta Yoğunluk'],
                'yuksek' => ['bg' => 'rgb(220 38 38 / .12)', 'fg' => '#dc2626', 'ad' => 'Yüksek Yoğunluk'],
                'cok_yuksek' => ['bg' => 'rgb(153 27 27 / .16)', 'fg' => '#991b1b', 'ad' => 'Çok Yüksek Yoğunluk'],
            ];
        @endphp
        <x-filament::section icon="heroicon-o-calculator" icon-color="warning">
            <x-slot name="heading">5. Kalorifik Yangın Yükü Analizi (TS EN 1991-1-2 · JRC 2014 · MJ/m²)</x-slot>
            <x-slot name="description">
                Çoklu kompartıman/mahal bazlı yangın yükü yoğunluğu, kuru odun eşdeğeri (17,5 MJ/kg), azami pik stok, JRC 2014 referans kıyaslama ve "Azaltırsam Ne Olur?" simülatörü.
            </x-slot>

            {{-- ÜST EYLEM ÇUBUĞU --}}
            <div style="display:flex;gap:.45rem;flex-wrap:wrap;align-items:center;margin-bottom:.85rem">
                <x-filament::button size="xs" color="primary" icon="heroicon-o-plus" wire:click="mahalEkle">
                    + Yeni Mahal / Kompartıman
                </x-filament::button>
                <x-filament::button size="xs" color="gray" icon="heroicon-o-sparkles" wire:click="ornekYanginYukuYukle">
                    Örnek 3 Mahalli Senaryo Yükle
                </x-filament::button>
                <x-filament::button size="xs" color="warning" outlined icon="heroicon-o-beaker" wire:click="kimyasallardanYaniciCek">
                    🧪 Kimyasal Envanterden Yanıcıları Çek
                </x-filament::button>
                @if (! empty($yy['oneriler']))
                    <x-filament::button size="xs" color="danger" icon="heroicon-o-arrow-up-tray" wire:click="yanginYukuOnerileriniTespiteEkle">
                        Önerileri Tespitlere / DÖF'e Aktar ({{ count($yy['oneriler']) }})
                    </x-filament::button>
                @endif
                @if ($yy['mahal_sayisi'] > 0)
                    <x-filament::button size="xs" color="success" outlined icon="heroicon-o-table-cells" wire:click="yanginYukuExcelIndir">
                        Excel (.xlsx) İndir
                    </x-filament::button>
                @endif
            </div>

            @if ($yy['mahal_sayisi'] === 0)
                <div style="border:1.5px dashed rgb(107 114 128 / .3);border-radius:.7rem;padding:1.5rem;text-align:center;font-size:.82rem;color:rgb(107 114 128)">
                    Henüz yangın yükü mahali eklenmedi. <strong>+ Yeni Mahal</strong> ekleyin, <strong>Kimyasal Envanterden Yanıcıları Çek</strong> ile başlayın ya da <strong>Örnek 3 Mahalli Senaryo</strong>yu deneyin.
                </div>
            @else
                {{-- TESİS GENEL ÖZET KARTLARI --}}
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:.55rem;margin-bottom:.85rem">
                    <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.6rem;padding:.6rem .75rem">
                        <div style="font-size:.7rem;font-weight:700;color:rgb(107 114 128)">ORTALAMA YANGIN YÜKÜ</div>
                        <div style="font-size:1.2rem;font-weight:800;color:#b91c1c">{{ $say($yy['ortalama_yogunluk_mj_m2']) }} MJ/m²</div>
                        <div class="mehse-soluk">{{ $say($yy['ortalama_odun_esdegeri']) }} kg/m² kuru odun eşdeğeri</div>
                    </div>
                    <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.6rem;padding:.6rem .75rem">
                        <div style="font-size:.7rem;font-weight:700;color:rgb(107 114 128)">TOPLAM ISI ENERJİSİ</div>
                        <div style="font-size:1.2rem;font-weight:800">{{ $say($yy['toplam_mj']) }} MJ</div>
                        <div class="mehse-soluk">{{ $yy['mahal_sayisi'] }} mahal · {{ $say($yy['toplam_alan_m2']) }} m²</div>
                    </div>
                    @if ($yy['en_yuksek_mahal'])
                        <div style="border:1px solid rgb(220 38 38 / .35);border-radius:.6rem;padding:.6rem .75rem;background:rgb(220 38 38 / .04)">
                            <div style="font-size:.7rem;font-weight:700;color:#b91c1c">EN KRİTİK MAHAL</div>
                            <div style="font-size:1.05rem;font-weight:800">{{ $yy['en_yuksek_mahal']['ad'] }}</div>
                            <div class="mehse-soluk">{{ $say($yy['en_yuksek_mahal']['yogunluk_mj_m2']) }} MJ/m² · {{ $say($yy['en_yuksek_mahal']['odun_esdegeri_kg_m2']) }} kg/m² odun</div>
                        </div>
                    @endif
                </div>

                {{-- MAHAL SEKMELERİ --}}
                <div style="display:flex;gap:.4rem;flex-wrap:wrap;margin-bottom:.75rem">
                    @foreach ($yy['mahaller'] as $mIdx => $mH)
                        @php $st = $seviyeStil[$mH['seviye']] ?? $seviyeStil['orta']; @endphp
                        <div style="display:inline-flex;align-items:center;gap:.35rem;border:1.5px solid {{ $aktifMahalIndex === $mIdx ? '#2563eb' : 'rgb(107 114 128 / .25)' }};border-radius:.55rem;padding:.3rem .55rem;background:{{ $aktifMahalIndex === $mIdx ? 'rgb(37 99 235 / .08)' : 'transparent' }}">
                            <button type="button" wire:click="$set('aktifMahalIndex', {{ $mIdx }})" style="background:none;border:none;cursor:pointer;font-size:.78rem;font-weight:{{ $aktifMahalIndex === $mIdx ? '800' : '600' }};color:inherit">
                                {{ $mH['ad'] }}
                                <span style="font-size:.7rem;font-weight:800;padding:1px 5px;border-radius:999px;background:{{ $st['bg'] }};color:{{ $st['fg'] }};margin-left:.25rem">
                                    {{ $say($mH['yogunluk_mj_m2']) }} MJ/m²
                                </span>
                            </button>
                            <button type="button" wire:click="mahalSil({{ $mIdx }})" style="background:none;border:none;color:#dc2626;cursor:pointer;font-size:.75rem" title="Mahali sil">✕</button>
                        </div>
                    @endforeach
                </div>

                @if ($aktifMahal && isset($yanginYukuMahalleri[$aktifMahalIndex]))
                    {{-- AKTİF MAHAL BİLGİLERİ --}}
                    <div style="border:1px solid rgb(107 114 128 / .22);border-radius:.7rem;padding:.85rem;margin-bottom:.85rem">
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:.65rem;margin-bottom:.8rem">
                            <div>
                                <label style="{{ $lbl }}">Mahal / Kompartıman Adı</label>
                                <input type="text" wire:model.live.debounce.300ms="yanginYukuMahalleri.{{ $aktifMahalIndex }}.ad" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Mekan Türü (JRC Referansı)</label>
                                <select wire:model.live="yanginYukuMahalleri.{{ $aktifMahalIndex }}.mekan_turu" style="{{ $inp }}">
                                    @foreach ($this->yanginYukuMekanTurleri as $mk => $mv)
                                        <option value="{{ $mk }}">{{ $mv['ad'] }} (Ort. {{ $mv['ort_mj_m2'] }} MJ/m²)</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Kat / Bölge</label>
                                <input type="text" wire:model.live.debounce.300ms="yanginYukuMahalleri.{{ $aktifMahalIndex }}.kat" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Taban Alanı (m²)</label>
                                <input type="number" min="1" step="0.5" wire:model.live.debounce.300ms="yanginYukuMahalleri.{{ $aktifMahalIndex }}.alan_m2" style="{{ $inp }}">
                            </div>
                        </div>

                        {{-- HIZLI EKLEME: SEÇİLİ MEKANA UYGUN HAZIR NESNELER --}}
                        <div style="margin-bottom:.75rem">
                            <div style="font-size:.73rem;font-weight:700;color:rgb(107 114 128);margin-bottom:.35rem">Tek tıkla sık kullanılan nesne ekle (10 adet):</div>
                            <div style="display:flex;gap:.3rem;flex-wrap:wrap">
                                @foreach ($this->yanginYukuNesneleri as $nKod => $nObj)
                                    @if (in_array($aktifMahal['mekan_turu'], $nObj['mekanlar'], true))
                                        <button type="button" wire:click="hazirNesneEkle('{{ $nKod }}', 10)"
                                            style="font-size:.71rem;font-weight:600;padding:.2rem .48rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;cursor:pointer">
                                            + {{ $nObj['ad'] }} ({{ $nObj['birim_kutle'] }} kg · {{ $nObj['mj_kg'] }} MJ/kg)
                                        </button>
                                    @endif
                                @endforeach
                            </div>
                        </div>

                        {{-- MALZEME / NESNE / ÖZEL EKLEME SATIRI --}}
                        <div style="display:grid;grid-template-columns:130px 1fr 95px 95px auto;gap:.45rem;align-items:end;padding:.6rem;border-radius:.55rem;background:rgb(107 114 128 / .06);margin-bottom:.75rem">
                            <div>
                                <label style="font-size:.7rem;font-weight:700">Kaynak</label>
                                <select wire:model.live="yeniKalemTip" style="{{ $inp }}">
                                    <option value="malzeme">Ham Madde (32)</option>
                                    <option value="nesne">Hazır Nesne (25)</option>
                                    <option value="ozel">Özel Madde</option>
                                </select>
                            </div>
                            <div>
                                @if ($yeniKalemTip === 'malzeme')
                                    <label style="font-size:.7rem;font-weight:700">Yanıcı Malzeme (JRC 2014)</label>
                                    <select wire:model="seciliMalzeme" style="{{ $inp }}">
                                        @foreach ($this->yanginYukuMalzemeleri as $mKod => $mObj)
                                            <option value="{{ $mKod }}">{{ $mObj['ad'] }} — {{ $mObj['mj_kg'] }} MJ/kg ({{ $mObj['birim'] }})</option>
                                        @endforeach
                                    </select>
                                @elseif ($yeniKalemTip === 'nesne')
                                    <label style="font-size:.7rem;font-weight:700">Hazır Eşya / Nesne</label>
                                    <select wire:model="seciliNesne" style="{{ $inp }}">
                                        @foreach ($this->yanginYukuNesneleri as $nKod => $nObj)
                                            <option value="{{ $nKod }}">{{ $nObj['ad'] }} ({{ $nObj['birim_kutle'] }} kg/adet · {{ $nObj['mj_kg'] }} MJ/kg)</option>
                                        @endforeach
                                    </select>
                                @else
                                    <div style="display:grid;grid-template-columns:1fr 85px 75px;gap:.35rem">
                                        <div>
                                            <label style="font-size:.7rem;font-weight:700">Özel Madde Adı</label>
                                            <input type="text" wire:model="ozelKalemAd" placeholder="Örn. Epoksi Reçine" style="{{ $inp }}">
                                        </div>
                                        <div>
                                            <label style="font-size:.7rem;font-weight:700">MJ/kg</label>
                                            <input type="number" step="0.5" min="1" wire:model="ozelKalemMjKg" style="{{ $inp }}">
                                        </div>
                                        <div>
                                            <label style="font-size:.7rem;font-weight:700">Birim</label>
                                            <select wire:model="yeniKalemBirim" style="{{ $inp }}">
                                                <option value="kg">kg</option>
                                                <option value="g">g</option>
                                                <option value="ton">ton</option>
                                                <option value="litre">litre</option>
                                                <option value="adet">adet</option>
                                            </select>
                                        </div>
                                    </div>
                                @endif
                            </div>
                            <div>
                                <label style="font-size:.7rem;font-weight:700">Miktar</label>
                                <input type="number" min="0.1" step="1" wire:model="yeniKalemMiktar" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="font-size:.7rem;font-weight:700">Pik (ops.)</label>
                                <input type="number" min="0" step="1" wire:model="yeniKalemAzami" placeholder="Azami" style="{{ $inp }}">
                            </div>
                            <div>
                                <x-filament::button size="sm" color="primary" wire:click="malzemeEkle">+ Ekle</x-filament::button>
                            </div>
                        </div>

                        {{-- MALZEME TABLOSU --}}
                        @if (! empty($aktifMahal['kalemler']))
                            <div style="overflow-x:auto;margin-bottom:.85rem">
                                <table style="width:100%;border-collapse:collapse;font-size:.78rem">
                                    <thead>
                                        <tr style="border-bottom:1.5px solid rgb(107 114 128 / .25);text-align:left;font-size:.7rem;color:rgb(107 114 128)">
                                            <th style="padding:.35rem .45rem">Malzeme / Eşya</th>
                                            <th style="padding:.35rem .45rem">Grup</th>
                                            <th style="padding:.35rem .45rem">Miktar / Pik</th>
                                            <th style="padding:.35rem .45rem">Kütle (kg)</th>
                                            <th style="padding:.35rem .45rem">Kalorifik (MJ/kg)</th>
                                            <th style="padding:.35rem .45rem">Enerji (MJ)</th>
                                            <th style="padding:.35rem .45rem">Pay</th>
                                            <th style="padding:.35rem .45rem;text-align:right"></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($aktifMahal['kalemler'] as $kIdx => $k)
                                            <tr style="border-bottom:1px solid rgb(107 114 128 / .12)">
                                                <td style="padding:.35rem .45rem;font-weight:700">{{ $k['ad'] }}</td>
                                                <td style="padding:.35rem .45rem;color:rgb(107 114 128)">{{ $k['grup'] }}</td>
                                                <td style="padding:.35rem .45rem">{{ $say($k['miktar']) }} {{ $k['birim'] }}@if ($k['azami_miktar']) <span style="color:#b45309;font-size:.7rem">(Pik: {{ $say($k['azami_miktar']) }})</span>@endif</td>
                                                <td style="padding:.35rem .45rem">{{ $say($k['kutle_kg']) }} kg</td>
                                                <td style="padding:.35rem .45rem">{{ $say($k['mj_kg']) }}</td>
                                                <td style="padding:.35rem .45rem;font-weight:700">{{ $say($k['enerji_mj']) }} MJ</td>
                                                <td style="padding:.35rem .45rem;font-weight:700;color:#b91c1c">%{{ $k['pay_yuzde'] }}</td>
                                                <td style="padding:.35rem .45rem;text-align:right">
                                                    <button type="button" wire:click="kalemSil({{ $aktifMahalIndex }}, {{ $kIdx }})" style="background:none;border:none;color:#dc2626;cursor:pointer">✕</button>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        {{-- SONUÇ + JRC KARŞILAŞTIRMA + WHAT-IF SİMÜLATÖRÜ --}}
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.75rem">
                            <div style="border:1px solid rgb(107 114 128 / .22);border-radius:.6rem;padding:.7rem;background:rgb(248 250 252 / .7)">
                                <div style="font-size:.74rem;font-weight:800;color:#0f172a;margin-bottom:.45rem">📊 {{ $aktifMahal['ad'] }} — Sonuç Özeti</div>
                                <div style="font-size:1.35rem;font-weight:900;color:#b91c1c">{{ $say($aktifMahal['yogunluk_mj_m2']) }} MJ/m²</div>
                                <div style="font-size:.76rem;margin-top:.2rem">
                                    🪵 Kuru odun eşdeğeri: <strong>{{ $say($aktifMahal['odun_esdegeri_kg_m2']) }} kg/m²</strong> (17,5 MJ/kg)<br>
                                    📐 TS EN 1991-1-2 Tasarım (q<sub>f,d</sub>, m=0,8): <strong>{{ $say($aktifMahal['tasarim_qfd_mj_m2']) }} MJ/m²</strong><br>
                                    @if ($aktifMahal['pik_yogunluk_mj_m2'])
                                        🔥 Azami (Pik) Stok Yoğunluğu: <strong style="color:#dc2626">{{ $say($aktifMahal['pik_yogunluk_mj_m2']) }} MJ/m²</strong><br>
                                    @endif
                                    📌 {{ $aktifMahal['mekan_etiket'] }} JRC ort. ({{ $aktifMahal['referans_ort_mj_m2'] }} MJ/m²): <strong>%{{ $aktifMahal['referans_oran_yuzde'] }}</strong>
                                </div>

                                @if ($whatIf)
                                    <div style="margin-top:.65rem;padding-top:.55rem;border-top:1px dashed rgb(107 114 128 / .3)">
                                        <div style="font-size:.73rem;font-weight:800;color:#0369a1">🎛 "Azaltırsam Ne Olur?" Simülatörü</div>
                                        <div style="font-size:.72rem;color:rgb(71 85 105);margin:.2rem 0">
                                            En büyük kalem (<strong>{{ $whatIf['kalem_ad'] }}</strong>) %<strong>{{ $whatIfAzaltim }}</strong> azaltılırsa:
                                        </div>
                                        <input type="range" min="0" max="100" step="5" wire:model.live="whatIfAzaltim" style="width:100%;accent-color:#0369a1">
                                        <div style="font-size:.76rem;font-weight:700;color:#15803d">
                                            → Yeni yoğunluk: {{ $say($whatIf['yeni_yogunluk']) }} MJ/m² ({{ $say($whatIf['yeni_odun']) }} kg/m² odun · −%{{ $whatIf['dusus_yuzde'] }})
                                        </div>
                                    </div>
                                @endif
                            </div>

                            {{-- JRC 2014 TABLO 1.4.2 REFERANS BANTLARI --}}
                            <div style="border:1px solid rgb(107 114 128 / .22);border-radius:.6rem;padding:.7rem">
                                <div style="font-size:.74rem;font-weight:800;margin-bottom:.45rem">📏 JRC 2014 Tablo 1.4.2 Karşılaştırma (MJ/m²)</div>
                                @php $maxRef = max(1850, (float) $aktifMahal['yogunluk_mj_m2']); @endphp
                                @foreach ($this->jrcReferanslari as $ref)
                                    @php $genYuzde = min(100, round(($ref['ort'] / $maxRef) * 100)); @endphp
                                    <div style="display:flex;align-items:center;gap:.4rem;margin-bottom:.25rem;font-size:.7rem">
                                        <span style="width:110px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $ref['ad'] }}</span>
                                        <div style="flex:1;height:8px;background:rgb(107 114 128 / .15);border-radius:4px;position:relative">
                                            <div style="width:{{ $genYuzde }}%;height:100%;background:#64748b;border-radius:4px"></div>
                                            @php $mevYuzde = min(100, round(($aktifMahal['yogunluk_mj_m2'] / $maxRef) * 100)); @endphp
                                            <div style="position:absolute;top:-2px;bottom:-2px;left:{{ $mevYuzde }}%;width:2px;background:#dc2626"></div>
                                        </div>
                                        <span style="width:46px;text-align:right;font-family:ui-monospace,monospace">{{ $ref['ort'] }}</span>
                                    </div>
                                @endforeach
                                <div style="font-size:.66rem;color:rgb(107 114 128);margin-top:.35rem">
                                    Kırmızı çizgi: <strong>{{ $aktifMahal['ad'] }} ({{ $say($aktifMahal['yogunluk_mj_m2']) }} MJ/m²)</strong> · Karşılaştırma içindir, yasal tehlike sınıfı BYKHY Ek-1'den belirlenir.
                                </div>
                            </div>
                        </div>

                        {{-- OTOMATİK BYKHY + MALZEME BAZLI ÖNERİLER --}}
                        @if (! empty($aktifMahal['oneriler']))
                            <div style="margin-top:.75rem;border:1px solid rgb(220 38 38 / .3);border-radius:.6rem;padding:.65rem;background:rgb(220 38 38 / .03)">
                                <div style="font-size:.75rem;font-weight:800;color:#b91c1c;margin-bottom:.35rem">⚠ Otomatik Mühendislik & BYKHY Önerileri</div>
                                @foreach ($aktifMahal['oneriler'] as $oneri)
                                    <div style="font-size:.75rem;margin-bottom:.25rem">
                                        <strong style="color:{{ $oneri['oncelik'] === 'yuksek' ? '#b91c1c' : '#b45309' }}">[{{ $oneri['oncelik'] === 'yuksek' ? 'YÜKSEK' : 'ORTA' }}]</strong>
                                        {{ $oneri['madde'] }}
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
