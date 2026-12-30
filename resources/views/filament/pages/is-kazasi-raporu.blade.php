@php
    $kirmizi = 'var(--mt-tehlike, #dc2626)';
    $lbl = 'font-weight:600;font-size:.82rem;display:block;margin-bottom:.25rem';
    $inp = 'width:100%;padding:.45rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $ozet = $this->onizleme;
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        İş Kazası İnceleme ve Kök Neden Analiz Raporu — 6331 s.K. Madde 14. Bölümleri sırayla
        doldurun; "Taslak Kaydet" ile ara kayıt alın, "Raporu Tamamla ve İndir" ile PDF üretin.
        @if ($duzenlenenId) <strong style="color:{{ $kirmizi }}">(Geçmiş bir kayıt düzenleniyor.)</strong> @endif
    </p>

    <x-filament::section icon="heroicon-o-exclamation-circle" icon-color="danger">
        <x-slot name="heading">Firma</x-slot>
        <select wire:model.live="firmaId" style="{{ $inp }};max-width:460px">
            <option value="">— Firma seçin —</option>
            @foreach ($this->firmalar as $id => $ad)
                <option value="{{ $id }}">{{ $ad }}</option>
            @endforeach
        </select>
    </x-filament::section>

    {{-- CANLI KAZA İSTATİSTİKLERİ (6 KPI + 12 OTOMATİK KIRILIM TABLOSU) --}}
    @php
        $ist = $this->canliIstatistikler;
        $istKpi = $ist['kpi'];
    @endphp
    <details style="border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:.85rem 1rem">
        <summary style="cursor:pointer;font-weight:700;font-size:.9rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem">
            <span>📊 Kaza İstatistikleri &amp; 12 Kırılım Analizi ({{ $this->firma ? $this->firma->unvan : 'Tüm Portföy' }} — {{ $istKpi['toplam'] }} Kayıt · {{ $istKpi['kayip_gun'] }} Kayıp Gün)</span>
            <span style="font-size:.76rem;color:{{ $kirmizi }}">Tabloları Göster / Gizle ▾</span>
        </summary>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.55rem;margin-top:.75rem">
            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.5rem;padding:.55rem;text-align:center">
                <div style="font-size:1.25rem;font-weight:800">{{ $istKpi['toplam'] }}</div>
                <div style="font-size:.7rem;color:rgb(107 114 128)">Toplam Kaza / Olay</div>
            </div>
            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.5rem;padding:.55rem;text-align:center">
                <div style="font-size:1.25rem;font-weight:800;color:{{ $kirmizi }}">{{ $istKpi['kayip_gun'] }}</div>
                <div style="font-size:.7rem;color:rgb(107 114 128)">Toplam Kayıp Gün</div>
            </div>
            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.5rem;padding:.55rem;text-align:center">
                <div style="font-size:1.25rem;font-weight:800;color:var(--mt-uyari, #d97706)">{{ $istKpi['ramak_kala'] }}</div>
                <div style="font-size:.7rem;color:rgb(107 114 128)">Kayıp Günsüz / Hafif</div>
            </div>
            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.5rem;padding:.55rem;text-align:center">
                <div style="font-size:1.25rem;font-weight:800;color:var(--mt-tehlike-koyu, #991b1b)">{{ $istKpi['agir_kaza'] }}</div>
                <div style="font-size:.7rem;color:rgb(107 114 128)">Ağır / 15+ Gün Kayıp</div>
            </div>
            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.5rem;padding:.55rem;text-align:center">
                <div style="font-size:1.25rem;font-weight:800;color:var(--mt-basari, #16a34a)">{{ $istKpi['sgk_bildirilen'] }}</div>
                <div style="font-size:.7rem;color:rgb(107 114 128)">SGK Bildirimi Yapılan</div>
            </div>
            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.5rem;padding:.55rem;text-align:center">
                <div style="font-size:1.25rem;font-weight:800;color:var(--mt-vurgu, #2563eb)">{{ $istKpi['acik_dof'] }}</div>
                <div style="font-size:.7rem;color:rgb(107 114 128)">Açık DÖF Aksiyonu</div>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.65rem;margin-top:.75rem">
            @foreach ($ist['kirilimlar'] as $kr)
                <div style="border:1px solid rgb(107 114 128 / .22);border-radius:.5rem;padding:.55rem .7rem">
                    <div style="font-weight:700;font-size:.78rem;margin-bottom:.3rem">{{ $kr['baslik'] }}</div>
                    @forelse ($kr['satirlar'] as $etiket => $adet)
                        <div style="display:flex;justify-content:space-between;font-size:.76rem;padding:.15rem 0;border-top:1px solid rgb(107 114 128 / .12)">
                            <span>{{ $etiket }}</span>
                            <strong>{{ $adet }}</strong>
                        </div>
                    @empty
                        <div style="font-size:.74rem;color:rgb(107 114 128);font-style:italic">Veri yok</div>
                    @endforelse
                </div>
            @endforeach
        </div>
    </details>

    @if ($this->firma)
        {{-- 1. GENEL BİLGİLER --}}
        <x-filament::section icon="heroicon-o-clipboard-document" icon-color="danger">
            <x-slot name="heading">1. Genel Bilgiler ve Kaza Özeti</x-slot>

            {{-- 4 HAZIR ÖRNEK SENARYO ŞERİDİ --}}
            <div style="margin-bottom:.85rem;padding:.55rem .75rem;border-radius:.55rem;border:1px dashed rgb(107 114 128 / .35);background:rgb(107 114 128 / .04)">
                <div style="font-size:.73rem;font-weight:700;color:rgb(107 114 128);margin-bottom:.4rem">⚡ Örnek Bir Olayla Hızlı Doldur (Eğitim / Şablon):</div>
                <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                    @foreach ($this->ornekSenaryolar as $sKod => $sen)
                        <button type="button" wire:click="ornekSenaryoYukle('{{ $sKod }}')" title="{{ $sen['kisa'] }}"
                            style="font-size:.74rem;font-weight:700;padding:.26rem .6rem;border-radius:.42rem;border:1px solid rgb(107 114 128 / .32);background:transparent;cursor:pointer;color:inherit">
                            {{ $sen['etiket'] }}
                        </button>
                    @endforeach
                </div>
            </div>

            @if ($this->calisanlar->isNotEmpty())
                <div style="margin-bottom:.75rem">
                    <label style="{{ $lbl }}">Kazazede Hızlı Seç</label>
                    <select wire:model.live="kazazedeHizliSecId" style="{{ $inp }}">
                        <option value="">— manuel gir —</option>
                        @foreach ($this->calisanlar as $c)
                            <option value="{{ $c->id }}">{{ $c->ad_soyad }}@if ($c->gorev) — {{ $c->gorev }} @endif</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="mehse-izgara">
                <div><label style="{{ $lbl }}">Kaza Tarihi <span style="color:{{ $kirmizi }}">*</span></label><input type="date" wire:model="kazaTarihi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Kaza Saati</label><input type="time" wire:model="kazaSaati" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Kaza Yeri / Bölümü <span style="color:{{ $kirmizi }}">*</span></label><input type="text" wire:model="kazaYeri" placeholder="Örn: Pres bölümü" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Kazazede Ad Soyad <span style="color:{{ $kirmizi }}">*</span></label><input type="text" wire:model="kazazedeAdSoyad" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">T.C. Kimlik No</label><input type="text" wire:model="kazazedeTc" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Görev</label><input type="text" wire:model="kazazedeGorev" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Kıdem</label><input type="text" wire:model="kazazedeKidem" placeholder="Örn: 4 yıl" style="{{ $inp }}"></div>
                <div>
                    <label style="{{ $lbl }}">Kaza Türü</label>
                    <select wire:model="kazaTuru" style="{{ $inp }}">
                        <option value="">— seçin —</option>
                        @foreach ($this->kazaTurleri as $a => $ad) <option value="{{ $a }}">{{ $ad }}</option> @endforeach
                    </select>
                </div>
                <div>
                    <label style="{{ $lbl }}">Ağırlık Derecesi</label>
                    <select wire:model="agirlikDerecesi" style="{{ $inp }}">
                        <option value="">— seçin —</option>
                        @foreach ($this->agirlikDereceleri as $a => $ad) <option value="{{ $a }}">{{ $ad }}</option> @endforeach
                    </select>
                </div>
                <div><label style="{{ $lbl }}">Kayıp Gün Sayısı</label><input type="number" min="0" wire:model="kayipGunSayisi" style="{{ $inp }}"></div>
            </div>

            <div style="margin-top:1rem">
                <label style="{{ $lbl }}">Kaza Özeti <span style="color:{{ $kirmizi }}">*</span></label>
                <p style="font-size:.75rem;color:rgb(107 114 128);margin-bottom:.3rem">Olayın oluş şeklini teknik terimlerle, yorum katmadan, olduğu gibi ifade edin.</p>
                <textarea wire:model="kazaTanimi" rows="4" style="{{ $inp }}"></textarea>
            </div>

            {{-- YARALANMA KAYDI + 11 BÖLGELİ TIKLANABİLİR SVG VÜCUT HARİTASI --}}
            @php
                $seciliBolgeler = $this->seciliVucutBolgeleri;
                $vucutRenk = fn (string $k) => in_array($k, $seciliBolgeler, true) ? '#dc2626' : '#cbd5e1';
                $vucutStroke = fn (string $k) => in_array($k, $seciliBolgeler, true) ? '#991b1b' : '#64748b';
            @endphp
            <div style="margin-top:1.25rem;border:1px solid rgb(107 114 128 / .2);border-radius:.5rem;padding:.85rem">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.6rem;flex-wrap:wrap;gap:.4rem">
                    <label style="{{ $lbl }};margin-bottom:0">Yaralanma(lar) — Tıklanabilir Vücut Haritası &amp; Tür</label>
                    <x-filament::button size="xs" color="gray" icon="heroicon-o-plus" wire:click="yaralanmaEkle">Yaralanma Ekle</x-filament::button>
                </div>

                <div style="display:grid;grid-template-columns:195px 1fr;gap:1rem;align-items:start">
                    {{-- Etkileşimli SVG İnsan Vücudu Haritası --}}
                    <div style="border:1px solid rgb(107 114 128 / .2);border-radius:.5rem;padding:.5rem;text-align:center;background:rgb(107 114 128 / .03)">
                        <svg viewBox="0 0 180 295" width="155" height="255" style="margin:0 auto;display:block">
                            {{-- Baş / Kafa --}}
                            <circle cx="90" cy="28" r="18" fill="{{ $vucutRenk('bas') }}" stroke="{{ $vucutStroke('bas') }}" stroke-width="1.6" style="cursor:pointer" wire:click="vucutBolgesiToggle('bas')"><title>Baş / Kafa</title></circle>
                            {{-- Gözler --}}
                            <rect x="78" y="21" width="24" height="6" rx="3" fill="{{ $vucutRenk('goz') }}" stroke="{{ $vucutStroke('goz') }}" stroke-width="1.2" style="cursor:pointer" wire:click="vucutBolgesiToggle('goz')"><title>Göz</title></rect>
                            {{-- Yüz --}}
                            <rect x="81" y="30" width="18" height="9" rx="4" fill="{{ $vucutRenk('yuz') }}" stroke="{{ $vucutStroke('yuz') }}" stroke-width="1.2" style="cursor:pointer" wire:click="vucutBolgesiToggle('yuz')"><title>Yüz</title></rect>
                            {{-- Boyun --}}
                            <rect x="82" y="47" width="16" height="12" rx="4" fill="{{ $vucutRenk('boyun') }}" stroke="{{ $vucutStroke('boyun') }}" stroke-width="1.4" style="cursor:pointer" wire:click="vucutBolgesiToggle('boyun')"><title>Boyun</title></rect>
                            {{-- Omuzlar --}}
                            <rect x="48" y="59" width="84" height="16" rx="8" fill="{{ $vucutRenk('omuz') }}" stroke="{{ $vucutStroke('omuz') }}" stroke-width="1.4" style="cursor:pointer" wire:click="vucutBolgesiToggle('omuz')"><title>Omuz</title></rect>
                            {{-- Göğüs / Karın --}}
                            <rect x="62" y="76" width="56" height="44" rx="7" fill="{{ $vucutRenk('govde_karin') }}" stroke="{{ $vucutStroke('govde_karin') }}" stroke-width="1.5" style="cursor:pointer" wire:click="vucutBolgesiToggle('govde_karin')"><title>Gövde / Karın / Göğüs</title></rect>
                            {{-- Sırt / Bel --}}
                            <rect x="64" y="122" width="52" height="24" rx="6" fill="{{ $vucutRenk('sirt_bel') }}" stroke="{{ $vucutStroke('sirt_bel') }}" stroke-width="1.5" style="cursor:pointer" wire:click="vucutBolgesiToggle('sirt_bel')"><title>Sırt / Bel</title></rect>
                            {{-- Kollar (Sol & Sağ) --}}
                            <rect x="34" y="76" width="22" height="66" rx="9" fill="{{ $vucutRenk('kol') }}" stroke="{{ $vucutStroke('kol') }}" stroke-width="1.4" style="cursor:pointer" wire:click="vucutBolgesiToggle('kol')"><title>Kol / Dirsek / Bilek</title></rect>
                            <rect x="124" y="76" width="22" height="66" rx="9" fill="{{ $vucutRenk('kol') }}" stroke="{{ $vucutStroke('kol') }}" stroke-width="1.4" style="cursor:pointer" wire:click="vucutBolgesiToggle('kol')"><title>Kol / Dirsek / Bilek</title></rect>
                            {{-- Eller / Parmaklar --}}
                            <ellipse cx="45" cy="158" rx="12" ry="15" fill="{{ $vucutRenk('el_parmak') }}" stroke="{{ $vucutStroke('el_parmak') }}" stroke-width="1.5" style="cursor:pointer" wire:click="vucutBolgesiToggle('el_parmak')"><title>El / Parmak</title></ellipse>
                            <ellipse cx="135" cy="158" rx="12" ry="15" fill="{{ $vucutRenk('el_parmak') }}" stroke="{{ $vucutStroke('el_parmak') }}" stroke-width="1.5" style="cursor:pointer" wire:click="vucutBolgesiToggle('el_parmak')"><title>El / Parmak</title></ellipse>
                            {{-- Bacaklar / Dizler --}}
                            <rect x="64" y="150" width="23" height="106" rx="9" fill="{{ $vucutRenk('bacak') }}" stroke="{{ $vucutStroke('bacak') }}" stroke-width="1.5" style="cursor:pointer" wire:click="vucutBolgesiToggle('bacak')"><title>Bacak / Diz</title></rect>
                            <rect x="93" y="150" width="23" height="106" rx="9" fill="{{ $vucutRenk('bacak') }}" stroke="{{ $vucutStroke('bacak') }}" stroke-width="1.5" style="cursor:pointer" wire:click="vucutBolgesiToggle('bacak')"><title>Bacak / Diz</title></rect>
                            {{-- Ayaklar --}}
                            <ellipse cx="74" cy="272" rx="15" ry="10" fill="{{ $vucutRenk('ayak_parmak') }}" stroke="{{ $vucutStroke('ayak_parmak') }}" stroke-width="1.5" style="cursor:pointer" wire:click="vucutBolgesiToggle('ayak_parmak')"><title>Ayak / Ayak Parmağı</title></ellipse>
                            <ellipse cx="106" cy="272" rx="15" ry="10" fill="{{ $vucutRenk('ayak_parmak') }}" stroke="{{ $vucutStroke('ayak_parmak') }}" stroke-width="1.5" style="cursor:pointer" wire:click="vucutBolgesiToggle('ayak_parmak')"><title>Ayak / Ayak Parmağı</title></ellipse>
                        </svg>
                        <div style="font-size:.67rem;color:rgb(107 114 128);margin-top:.25rem">Bölgeye tıklayın → kırmızı işaretlenir</div>
                    </div>

                    <div>
                        {{-- 11 Hızlı Bölge Düğmesi --}}
                        <div style="display:flex;gap:.3rem;flex-wrap:wrap;margin-bottom:.65rem">
                            @foreach (\App\Support\KokNedenAnalizMotoru::vucutHaritasiBolgeleri() as $bKod => $bBilgi)
                                @php $aktif = in_array($bKod, $seciliBolgeler, true); @endphp
                                <button type="button" wire:click="vucutBolgesiToggle('{{ $bKod }}')"
                                    style="font-size:.71rem;font-weight:700;padding:.18rem .48rem;border-radius:999px;cursor:pointer;
                                        border:1px solid {{ $aktif ? '#dc2626' : 'rgb(107 114 128 / .35)' }};
                                        background:{{ $aktif ? '#dc2626' : 'transparent' }};
                                        color:{{ $aktif ? '#fff' : 'inherit' }}">
                                    {{ $bBilgi['kisa'] }}
                                </button>
                            @endforeach
                        </div>

                        @forelse ($yaralanmalar as $i => $y)
                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr)) 1.5fr auto;gap:.45rem;align-items:start;margin-bottom:.45rem">
                                <select wire:model.live="yaralanmalar.{{ $i }}.bolge" style="{{ $inp }}">
                                    <option value="">— vücut bölgesi —</option>
                                    @foreach ($this->vucutBolgeleri as $a => $ad) <option value="{{ $a }}">{{ $ad }}</option> @endforeach
                                </select>
                                <select wire:model="yaralanmalar.{{ $i }}.tur" style="{{ $inp }}">
                                    <option value="">— yaralanma türü —</option>
                                    @foreach ($this->yaralanmaTurleri as $a => $ad) <option value="{{ $a }}">{{ $ad }}</option> @endforeach
                                </select>
                                <input type="text" wire:model="yaralanmalar.{{ $i }}.aciklama" placeholder="Açıklama (isteğe bağlı)" style="{{ $inp }}">
                                <button type="button" wire:click="yaralanmaSil({{ $i }})" style="color:{{ $kirmizi }};background:none;border:none;cursor:pointer;font-size:1rem" title="Sil">✕</button>
                            </div>
                        @empty
                            <p style="font-size:.78rem;color:rgb(107 114 128)">Henüz yaralanma eklenmedi. Vücut haritasından bölge tıklayın veya "Yaralanma Ekle" kullanın.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- KAZANIN FINE-KINNEY PUANI --}}
            <div style="margin-top:.75rem;border:1px solid rgb(107 114 128 / .2);border-radius:.5rem;padding:.8rem">
                <label style="{{ $lbl }}">Kazanın Risk Puanı (Fine-Kinney)</label>
                <p style="font-size:.75rem;color:rgb(107 114 128);margin-bottom:.5rem">İsteğe bağlı — DÖF önceliklendirme ve "Risk Analizine Ekle" için kullanılır.</p>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.6rem;align-items:end">
                    <div>
                        <label class="mehse-soluk">Olasılık</label>
                        <select wire:model.live="kinneyOlasilik" style="{{ $inp }}">
                            <option value="">—</option>
                            @foreach ($this->kinneyOlcekleri['olasilik'] as $deger => $etiket) <option value="{{ $deger }}">{{ $etiket }}</option> @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mehse-soluk">Frekans (maruz kalma)</label>
                        <select wire:model.live="kinneyFrekans" style="{{ $inp }}">
                            <option value="">—</option>
                            @foreach ($this->kinneyOlcekleri['frekans'] as $deger => $etiket) <option value="{{ $deger }}">{{ $etiket }}</option> @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mehse-soluk">Şiddet</label>
                        <select wire:model.live="kinneySiddet" style="{{ $inp }}">
                            <option value="">—</option>
                            @foreach ($this->kinneyOlcekleri['siddet'] as $deger => $etiket) <option value="{{ $deger }}">{{ $etiket }}</option> @endforeach
                        </select>
                    </div>
                    @php $kinney = $this->kinneySonuc @endphp
                    <div style="text-align:center;padding:.5rem;border-radius:.4rem;background:{{ $kinney['renk'] }}22">
                        <div style="font-size:1.3rem;font-weight:800;color:{{ $kinney['renk'] }}">{{ $kinney['puan'] ?: '—' }}</div>
                        <div style="font-size:.75rem;color:{{ $kinney['renk'] }}">{{ $kinney['duzey'] }}</div>
                    </div>
                </div>
            </div>

            @php $sgk = \App\Support\SgkBildirimSayaci::hesapla($kazaTarihi, (bool) $sgkBildirimiYapildi); [$sgkMetin, $sgkRenk, $sgkZemin] = $sgk ? \App\Support\SgkBildirimSayaci::metin($sgk) : [null, null, null]; @endphp
            @if ($sgkMetin)<div style="background:{{ $sgkZemin }};color:{{ $sgkRenk }};border:1px solid {{ $sgkRenk }}33;border-radius:.75rem;padding:.55rem .9rem;font-size:.82rem;font-weight:700;margin-top:1rem">{{ $sgkMetin }}</div>@endif

            <div style="margin-top:1rem;display:flex;gap:1.5rem;flex-wrap:wrap;align-items:center">
                <label style="display:flex;align-items:center;gap:.4rem;font-size:.82rem"><input type="checkbox" wire:model.live="sgkBildirimiYapildi"> SGK bildirimi yapıldı</label>
                @if ($sgkBildirimiYapildi)
                    <input type="date" wire:model="sgkBildirimTarihi" style="{{ $inp }};max-width:180px">
                @endif
            </div>
        </x-filament::section>

        {{-- 1B. KRONOLOJİK OLAY ZAMAN ÇİZELGESİ --}}
        <x-filament::section icon="heroicon-o-clock" icon-color="danger">
            <x-slot name="heading">1b. Kronolojik Olay Zaman Çizelgesi</x-slot>
            <x-slot name="description">Olaydan önce, olay anında ve olaydan sonra yaşananları dakika dakika sıralayın. "Olay Anı" satırı PDF/Word/Excel çıktılarında kırmızı vurgulanır.</x-slot>

            <div style="display:flex;gap:.45rem;flex-wrap:wrap;margin-bottom:.75rem">
                <x-filament::button size="xs" color="gray" icon="heroicon-o-plus" wire:click="zamanAdimiEkle(false)">+ Adım Ekle</x-filament::button>
                <x-filament::button size="xs" color="danger" icon="heroicon-o-bolt" wire:click="zamanAdimiEkle(true)">+ Olay Anı Ekle</x-filament::button>
                @if (count($zamanCizelgesi) > 1)
                    <x-filament::button size="xs" color="info" outlined icon="heroicon-o-bars-arrow-up" wire:click="zamanCizelgesiSirala">Saate Göre Sırala</x-filament::button>
                @endif
            </div>

            @forelse ($zamanCizelgesi as $zi => $z)
                @php $olayAni = (bool) ($z['olay_ani'] ?? false); @endphp
                <div style="display:grid;grid-template-columns:115px 1fr auto auto;gap:.45rem;align-items:center;margin-bottom:.45rem;padding:.45rem .55rem;border-radius:.48rem;
                    border:1px solid {{ $olayAni ? '#dc2626' : 'rgb(107 114 128 / .25)' }};
                    background:{{ $olayAni ? 'rgb(220 38 38 / .07)' : 'transparent' }}">
                    <input type="time" wire:model="zamanCizelgesi.{{ $zi }}.saat" style="{{ $inp }}">
                    <input type="text" wire:model="zamanCizelgesi.{{ $zi }}.aciklama" placeholder="Ne oldu? (örn: Işık perdesi baypas edildi / 112 arandı)" style="{{ $inp }}">
                    <button type="button" wire:click="zamanOlayAniIsaretle({{ $zi }})"
                        style="font-size:.72rem;font-weight:800;padding:.28rem .55rem;border-radius:.4rem;cursor:pointer;white-space:nowrap;
                            border:1px solid {{ $olayAni ? '#dc2626' : 'rgb(107 114 128 / .35)' }};
                            background:{{ $olayAni ? '#dc2626' : 'transparent' }};
                            color:{{ $olayAni ? '#fff' : 'inherit' }}">
                        {{ $olayAni ? '★ OLAY ANI' : 'Olay Anı Yap' }}
                    </button>
                    <button type="button" wire:click="zamanAdimiSil({{ $zi }})" style="color:{{ $kirmizi }};background:none;border:none;cursor:pointer;font-size:1rem" title="Sil">✕</button>
                </div>
            @empty
                <p style="font-size:.78rem;color:rgb(107 114 128)">Henüz zaman çizelgesi adımı eklenmedi. Olayın öncesi ve sonrasını kronolojik izlemek için "+ Adım Ekle" tıklayın.</p>
            @endforelse
        </x-filament::section>

        {{-- 2. 5 NEDEN + PARALEL KÖK NEDEN ZİNCİRLERİ --}}
        <x-filament::section icon="heroicon-o-magnifying-glass" icon-color="warning">
            <x-slot name="heading">2. Kök Neden Analizi (5 Neden)</x-slot>
            <x-slot name="description">Her soruyu yanıtlayarak kök nedene ulaşın. Görünür neden "tedbirsizlik" gibi durabilir; kök neden sistemdedir.</x-slot>

            <div style="margin-bottom:.75rem">
                <x-filament::button size="xs" color="warning" icon="heroicon-o-sparkles" wire:click="besNedenOtomatikDoldur">
                    ✨ Kaza Özetinden 5 Neden &amp; Kök Nedenleri Otomatik Doldur
                </x-filament::button>
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:.9rem">
                @foreach ($this->besNedenSorulari as $i => $soru)
                    <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.5rem;padding:.7rem">
                        <div style="font-weight:700;font-size:.82rem;margin-bottom:.35rem"><span style="color:{{ $kirmizi }}">{{ $i + 1 }}.</span> {{ $soru }}</div>
                        <textarea wire:model.blur="besNeden.{{ $i }}" rows="2" placeholder="Yanıtı yazın…" style="{{ $inp }}"></textarea>
                    </div>
                @endforeach
            </div>

            <div style="margin-top:1rem">
                <label style="{{ $lbl }}">Kök Neden Kategorileri (balık kılçığına otomatik dağıtılır)</label>
                <div style="display:flex;flex-direction:column;gap:.6rem;margin-top:.4rem">
                    @foreach ($this->kokNedenGruplari as $grup => $anahtarlar)
                        <div style="border:1px solid rgb(107 114 128 / .2);border-radius:.5rem;padding:.6rem">
                            <div style="font-weight:600;font-size:.76rem;color:rgb(107 114 128);margin-bottom:.4rem">{{ $grup }}</div>
                            <div style="display:flex;gap:.6rem;flex-wrap:wrap">
                                @foreach ($anahtarlar as $a)
                                    <label style="display:flex;align-items:center;gap:.3rem;font-size:.8rem;cursor:pointer">
                                        <input type="checkbox" wire:model="kokNedenKategorileri" value="{{ $a }}"> {{ $this->kokNedenSecenekleri[$a] ?? $a }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- PARALEL KÖK NEDEN ZİNCİRLERİ (ÇOKLU 5 NEDEN) --}}
            <div style="margin-top:1.1rem;padding-top:.9rem;border-top:1px dashed rgb(107 114 128 / .3)">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.6rem">
                    <div>
                        <div style="font-weight:800;font-size:.86rem">🌿 Paralel Kök Neden Zincirleri ({{ count($ekZincirler) }} ek dal)</div>
                        <div style="font-size:.74rem;color:rgb(107 114 128)">Bir kazanın 2. veya 3. farklı nedenini ayrı dallar hâlinde derinleştirin (Balık Kılçığındaki "Köküne in" düğmeleri de buraya ekler).</div>
                    </div>
                    <x-filament::button size="xs" color="warning" outlined icon="heroicon-o-plus" wire:click="ekZincirBaslat()">
                        + Yeni Paralel Zincir
                    </x-filament::button>
                </div>

                @foreach ($ekZincirler as $zi => $zincir)
                    @php
                        $doluAdimlar = array_values(array_filter(array_map('trim', (array) ($zincir['adimlar'] ?? [])), fn ($x) => $x !== ''));
                        $sonKok = $doluAdimlar !== [] ? end($doluAdimlar) : trim((string) ($zincir['baslangic'] ?? ''));
                    @endphp
                    <div style="border:1px solid rgb(217 119 6 / .4);border-radius:.6rem;padding:.75rem;margin-bottom:.65rem;background:rgb(217 119 6 / .04)">
                        <div style="display:flex;gap:.5rem;align-items:center;margin-bottom:.5rem">
                            <span style="font-size:.74rem;font-weight:800;color:#b45309;white-space:nowrap">Zincir #{{ $zi + 1 }} · Görünen Neden:</span>
                            <input type="text" wire:model.blur="ekZincirler.{{ $zi }}.baslangic" placeholder="Örn: Parça alma maşası kullanılmadı" style="{{ $inp }};font-weight:700">
                            <button type="button" wire:click="ekZincirSil({{ $zi }})" style="color:{{ $kirmizi }};background:none;border:none;cursor:pointer;font-size:.95rem" title="Zinciri Sil">✕</button>
                        </div>

                        <div style="display:flex;flex-direction:column;gap:.4rem;padding-left:.85rem;border-left:2.5px solid rgb(217 119 6 / .45)">
                            @foreach ($zincir['adimlar'] ?? [] as $ai => $adim)
                                <div style="display:flex;gap:.4rem;align-items:center">
                                    <span style="font-size:.73rem;font-weight:700;color:rgb(107 114 128);min-width:66px">{{ $ai + 1 }}. Neden?</span>
                                    <input type="text" wire:model.blur="ekZincirler.{{ $zi }}.adimlar.{{ $ai }}" placeholder="Çünkü…" style="{{ $inp }}">
                                    @if (count($zincir['adimlar'] ?? []) > 1)
                                        <button type="button" wire:click="ekZincirAdimSil({{ $zi }}, {{ $ai }})" style="color:rgb(107 114 128);background:none;border:none;cursor:pointer">✕</button>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;margin-top:.55rem">
                            <x-filament::button size="xs" color="gray" wire:click="ekZincirAdimEkle({{ $zi }})" icon="heroicon-o-plus">Bir Kat Daha İn</x-filament::button>
                            @if ($sonKok !== '')
                                <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
                                    <span style="font-size:.74rem;font-weight:700;padding:.2rem .55rem;border-radius:.38rem;background:#fef9c3;color:#854d0e">
                                        Kök Neden: {{ \Illuminate\Support\Str::limit($sonKok, 65) }}
                                    </span>
                                    <button type="button" wire:click="kokNedendenDofEkle(@js($sonKok))"
                                        style="font-size:.72rem;font-weight:700;padding:.2rem .5rem;border-radius:.38rem;border:1px solid rgb(21 128 61 / .45);background:rgb(21 128 61 / .09);color:#15803d;cursor:pointer">
                                        + DÖF Yaz
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        {{-- 3. BALIK KILÇIĞI (CANLI SVG + 6M KARTLAR) --}}
        <x-filament::section icon="heroicon-o-share" icon-color="info">
            <x-slot name="heading">3. Balık Kılçığı (Ishikawa) — 6M Modeli</x-slot>
            <x-slot name="description">Kazanın olası tüm nedenlerini 6 ana kategoride analiz edin. Aşağıdaki SVG diyagram canlı güncellenir; her nedenden "Köküne in" ile paralel 5 Neden zinciri açabilirsiniz.</x-slot>

            <div style="margin-bottom:.75rem">
                <x-filament::button size="xs" color="gray" wire:click="balikKilcigiOtomatik">
                    5N ve Kök Nedenlerden Doldur
                </x-filament::button>
            </div>

            {{-- CANLI SVG BALIK KILÇIĞI DİYAGRAMI --}}
            <div style="margin-bottom:.9rem;overflow-x:auto">
                {!! $this->balikKilcigiSvg !!}
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:.75rem">
                @foreach ($this->balikKategorileri as $anahtar => $tanim)
                    <div style="border:1px solid rgb(107 114 128 / .3);border-radius:.5rem;padding:.6rem">
                        <div style="font-weight:700;font-size:.82rem">{{ $tanim['ad'] }}
                            <span style="font-weight:400;color:rgb(107 114 128)">({{ count($balikKilcigi[$anahtar] ?? []) }})</span>
                        </div>
                        <div style="font-size:.75rem;color:rgb(107 114 128);margin-bottom:.4rem">{{ $tanim['aciklama'] }}</div>

                        <div style="display:flex;flex-wrap:wrap;gap:.25rem;margin-bottom:.4rem">
                            @foreach ($tanim['ornekler'] as $ornek)
                                <button type="button" wire:click="balikNedenEkle('{{ $anahtar }}', @js($ornek))"
                                    style="font-size:.75rem;border:1px dashed rgb(107 114 128 / .5);border-radius:999px;padding:.1rem .45rem;cursor:pointer;background:transparent">
                                    + {{ $ornek }}
                                </button>
                            @endforeach
                        </div>

                        @foreach ($balikKilcigi[$anahtar] ?? [] as $i => $neden)
                            <div style="display:flex;gap:.3rem;margin-bottom:.3rem;align-items:center">
                                <input type="text" wire:model.blur="balikKilcigi.{{ $anahtar }}.{{ $i }}" placeholder="Neden…" style="{{ $inp }};font-size:.78rem">
                                @if (filled(trim((string) $neden)))
                                    <button type="button" wire:click="ekZincirBaslat(@js($neden))" title="Bu neden için paralel 5 Neden zinciri aç"
                                        style="font-size:.68rem;font-weight:700;padding:.2rem .4rem;border-radius:.35rem;border:1px solid rgb(217 119 6 / .45);background:rgb(217 119 6 / .1);color:#b45309;cursor:pointer;white-space:nowrap">
                                        Köküne in
                                    </button>
                                @endif
                                <button type="button" wire:click="balikNedenSil('{{ $anahtar }}', {{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer">✕</button>
                            </div>
                        @endforeach
                        <x-filament::button size="xs" color="gray" wire:click="balikNedenEkle('{{ $anahtar }}')" icon="heroicon-o-plus">Neden</x-filament::button>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        {{-- 4. DÖF & 5 BASAMAKLI KONTROL HİYERARŞİSİ PİRAMİDİ --}}
        @php $hiyerarsi = $this->kontrolHiyerarsisi; @endphp
        <x-filament::section icon="heroicon-o-wrench" icon-color="success">
            <x-slot name="heading">4. Düzeltici ve Önleyici Faaliyetler (DÖF — 5 Basamaklı Kontrol Hiyerarşisi)</x-slot>
            <x-slot name="description">Her kök neden için mümkün olan en üst basamakta (1. Ortadan Kaldırma → 5. KKD) önlem tanımlayın.</x-slot>

            {{-- 5 BASAMAKLI TERS PİRAMİT + CANLI KOÇLUK --}}
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.85rem;align-items:center;margin-bottom:.9rem;padding:.75rem;border-radius:.6rem;border:1px solid rgb(107 114 128 / .22);background:rgb(107 114 128 / .03)">
                <div style="display:flex;flex-direction:column;align-items:center;gap:.3rem">
                    @foreach ($hiyerarsi['basamaklar'] as $b)
                        <div style="width:{{ $b['genislik'] }}%;min-width:190px;padding:.3rem .65rem;border-radius:.38rem;background:{{ $b['renk'] }};color:#fff;display:flex;justify-content:space-between;align-items:center;font-size:.73rem;font-weight:700" title="{{ $b['ornek'] }}">
                            <span>{{ $b['kisa'] }}</span>
                            <span style="padding:.06rem .42rem;border-radius:999px;background:rgb(255 255 255 / .24);font-size:.71rem">{{ $b['adet'] }}</span>
                        </div>
                    @endforeach
                </div>
                @php
                    [$hBorder, $hBg, $hText] = match ($hiyerarsi['durum']) {
                        'guclu' => ['#16a34a', 'rgb(21 128 61 / .08)', '#166534'],
                        'zayif' => ['#dc2626', 'rgb(220 38 38 / .08)', '#991b1b'],
                        default => ['#64748b', 'rgb(107 114 128 / .08)', 'inherit'],
                    };
                @endphp
                <div style="padding:.75rem .9rem;border-radius:.55rem;border:1.5px solid {{ $hBorder }};background:{{ $hBg }}">
                    <div style="font-size:.82rem;font-weight:800;color:{{ $hText }}">{{ $hiyerarsi['baslik'] }}</div>
                    <div style="font-size:.76rem;margin-top:.25rem;line-height:1.45">{{ $hiyerarsi['mesaj'] }}</div>
                    <div style="font-size:.72rem;color:rgb(107 114 128);margin-top:.35rem">
                        Kaynakta / Teknik (1–3. basamak): <strong>{{ $hiyerarsi['guclu_sayisi'] }}</strong> · İdari / KKD (4–5. basamak): <strong>{{ $hiyerarsi['zayif_sayisi'] }}</strong>
                    </div>
                </div>
            </div>

            <div style="margin-bottom:.75rem">
                <x-filament::button size="xs" color="success" icon="heroicon-o-sparkles" wire:click="kokNedenlerdenDofUret">
                    ✨ Kök Nedenlerden Otomatik DÖF Aksiyonu Üret
                </x-filament::button>
            </div>

            @foreach ($dofMaddeleri as $i => $d)
                <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.5rem;padding:.7rem;margin-bottom:.6rem">
                    <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:.6rem;align-items:end;margin-bottom:.5rem">
                        <div>
                            <label style="{{ $lbl }}">Önlem Tipi</label>
                            <select wire:model.blur="dofMaddeleri.{{ $i }}.tip" style="{{ $inp }}">
                                @foreach ($this->dofTipleri as $a => $ad) <option value="{{ $a }}">{{ $ad }}</option> @endforeach
                            </select>
                        </div>
                        <div><label style="{{ $lbl }}">Sorumlu</label><input type="text" wire:model.blur="dofMaddeleri.{{ $i }}.sorumlu" placeholder="Örn: Bakım Md." style="{{ $inp }}"></div>
                        <button type="button" wire:click="dofSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer;font-size:1rem;padding-bottom:.4rem">✕</button>
                    </div>
                    <div style="margin-bottom:.5rem">
                        <label style="{{ $lbl }}">Açıklama <span style="color:{{ $kirmizi }}">*</span></label>
                        <textarea wire:model.blur="dofMaddeleri.{{ $i }}.aciklama" rows="2" style="{{ $inp }}"></textarea>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem">
                        <div><label style="{{ $lbl }}">Hedef Tarih</label><input type="date" wire:model.blur="dofMaddeleri.{{ $i }}.hedef_tarih" style="{{ $inp }}"></div>
                        <div>
                            <label style="{{ $lbl }}">Durum</label>
                            <select wire:model.blur="dofMaddeleri.{{ $i }}.durum" style="{{ $inp }}">
                                @foreach ($this->dofDurumlari as $a => $ad) <option value="{{ $a }}">{{ $ad }}</option> @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            @endforeach
            <x-filament::button size="sm" color="gray" wire:click="dofEkle" icon="heroicon-o-plus">Yeni DÖF Ekle</x-filament::button>
        </x-filament::section>

        {{-- 5. FOTO & NOTLAR --}}
        <x-filament::section icon="heroicon-o-camera" icon-color="primary">
            <x-slot name="heading">5. Fotoğraf ve Kritik Notlar</x-slot>
            <x-slot name="description">Olay yerini "kaza olduğu haliyle" her açıdan fotoğraflayın; tanık ifadelerini ayrı ayrı alın.</x-slot>

            <div style="margin-bottom:.75rem">
                <label style="{{ $lbl }}">Kaza Yeri Fotoğrafları</label>
                <input type="file" wire:model="yeniFotograflar" multiple accept="image/*" style="font-size:.8rem">
                @if ($yeniFotograflar)
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.4rem">
                        @foreach ($yeniFotograflar as $i => $f)
                            <span style="font-size:.75rem;background:rgb(107 114 128 / .1);padding:.15rem .5rem;border-radius:.3rem">
                                {{ $f->getClientOriginalName() }} <button type="button" wire:click="fotoSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);border:none;background:none;cursor:pointer">✕</button>
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>

            <label style="{{ $lbl }}">Kritik Notlar ve Gözlemler</label>
            <textarea wire:model="kritikNotlar" rows="3" placeholder="Olay yeri gözlemleri, tanık ifade özetleri, ramak kala kayıtları kontrolü, varsa ek notlar…" style="{{ $inp }}"></textarea>

            <div style="margin-top:.75rem">
                <label style="{{ $lbl }}">Tanıklar</label>
                <div style="display:flex;gap:.4rem;flex-wrap:wrap;align-items:end;margin-bottom:.4rem">
                    <input type="text" wire:model="yeniTanikAd" placeholder="Ad Soyad" style="{{ $inp }};max-width:220px">
                    <input type="text" wire:model="yeniTanikGorev" placeholder="Görevi" style="{{ $inp }};max-width:180px">
                    <x-filament::button size="sm" wire:click="tanikEkle">Ekle</x-filament::button>
                </div>
                @foreach ($taniklar as $i => $t)
                    <div style="font-size:.8rem">• {{ $t['ad_soyad'] }} @if ($t['gorev']) ({{ $t['gorev'] }}) @endif
                        <button type="button" wire:click="tanikSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);border:none;background:none;cursor:pointer">✕</button>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        {{-- 6. ÖNİZLEME --}}
        <x-filament::section icon="heroicon-o-check-badge" icon-color="gray">
            <x-slot name="heading">6. Önizleme ve Son Kontrol</x-slot>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.6rem;margin-bottom:.75rem">
                <div style="border:1px solid rgb(107 114 128 / .3);border-radius:.5rem;padding:.7rem;text-align:center">
                    <div style="font-size:1.4rem;font-weight:800">{{ $ozet['zaman'] ?? 0 }}</div>
                    <div class="mehse-soluk">Zaman Adımı</div>
                </div>
                <div style="border:1px solid rgb(107 114 128 / .3);border-radius:.5rem;padding:.7rem;text-align:center">
                    <div style="font-size:1.4rem;font-weight:800">{{ $ozet['bes_neden'] }}/5 @if (($ozet['ek_zincir'] ?? 0) > 0)<span style="font-size:.85rem;color:#b45309">+{{ $ozet['ek_zincir'] }}</span>@endif</div>
                    <div class="mehse-soluk">Kök Neden</div>
                </div>
                <div style="border:1px solid rgb(107 114 128 / .3);border-radius:.5rem;padding:.7rem;text-align:center">
                    <div style="font-size:1.4rem;font-weight:800">{{ $ozet['ishikawa'] }}</div>
                    <div class="mehse-soluk">Ishikawa Bulgu</div>
                </div>
                <div style="border:1px solid rgb(107 114 128 / .3);border-radius:.5rem;padding:.7rem;text-align:center">
                    <div style="font-size:1.4rem;font-weight:800">{{ $ozet['dof'] }}</div>
                    <div class="mehse-soluk">DÖF Aksiyonu</div>
                </div>
            </div>

            @if ($ozet['eksik'])
                <div style="border:1px solid var(--mt-uyari, #b45309);background:rgb(245 158 11 / .1);border-radius:.5rem;padding:.6rem .85rem;font-size:.8rem">
                    <strong style="color:var(--mt-uyari, #b45309)">Eksik Alanlar:</strong> {{ implode(', ', $ozet['eksik']) }}
                </div>
            @endif

            <div style="margin-top:1rem;display:flex;gap:1.5rem;flex-wrap:wrap;align-items:center">
                <label style="display:flex;align-items:center;gap:.4rem;font-size:.82rem"><input type="checkbox" wire:model.live="isyeriHekimiDahil"> İndirilen PDF'e İşyeri Hekimi kaşesi ekle</label>
                @if ($isyeriHekimiDahil)
                    <input type="text" wire:model="isyeriHekimiAdi" placeholder="İşyeri Hekimi Ad Soyad" style="{{ $inp }};max-width:240px">
                @endif
            </div>
            <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.4rem">
                İSG Uzmanı kaşesi firma kaydından (İGU) otomatik alınır. "Raporu Tamamla ve İndir" ile durum
                "Tamamlandı" olur ve PDF üretilir.
            </p>
        </x-filament::section>

        {{-- GEÇMİŞ --}}
        @if ($this->gecmisKayitlar->isNotEmpty())
            <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                <x-slot name="heading">Geçmiş Raporlar</x-slot>
                <table class="mehse-tablo">
                    @foreach ($this->gecmisKayitlar as $k)
                        <tr style="border-top:1px solid rgb(107 114 128 / .15)">
                            <td class="mehse-td">{{ $k->belge_no }}</td>
                            <td class="mehse-td">{{ $k->kazazede_ad_soyad }} — {{ $k->kaza_tarihi?->format('d.m.Y') }}</td>
                            <td class="mehse-td">{{ $k->durumEtiketi() }}</td>
                            <td style="padding:.35rem .5rem;text-align:right;white-space:nowrap">
                                <x-filament::button size="xs" color="success" wire:click="gecmisDonusEgitimiPdf({{ $k->id }})" title="İSG Eğitim Yön. m.6/4 İş Kazası Sonrası İşe Dönüş Eğitimi Tutanağı (PDF)">🎓 Dönüş Eğitimi</x-filament::button>
                                <x-filament::button size="xs" color="warning" wire:click="gecmisSgkPdf({{ $k->id }})" title="SGK İl Müdürlüğü 3 İş Günü Resmi Bildirim Üst Yazısı (PDF)">🏛️ SGK PDF</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="gecmisSgkWord({{ $k->id }})" title="SGK Resmi Bildirim Üst Yazısı (Düzenlenebilir Word)">SGK Word</x-filament::button>
                                <x-filament::button size="xs" color="success" wire:click="dofModuluneAktar({{ $k->id }})" title="Bu kazanın DÖF maddelerini DÖF Oluştur modülüne aktar">📤 DÖF'e Aktar</x-filament::button>
                                <x-filament::button size="xs" color="warning" wire:click="kurulGundemineEkle({{ $k->id }})" title="İSG Kurulu toplantı gündemine ekle">📋 Kurul Gündemi</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="duzenle({{ $k->id }})">Düzenle</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="gecmisPdf({{ $k->id }})">PDF</x-filament::button>
                                <x-filament::button size="xs" color="info" wire:click="gecmisWord({{ $k->id }})">Word</x-filament::button>
                                <x-filament::button size="xs" color="success" outlined wire:click="gecmisExcel({{ $k->id }})">Excel</x-filament::button>
                                <x-filament::button size="xs" color="danger" wire:click="gecmisSil({{ $k->id }})" wire:confirm="Bu iş kazası raporu kalıcı olarak silinsin mi?">Sil</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
