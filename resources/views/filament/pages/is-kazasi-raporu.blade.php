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

            {{-- YARALANMA KAYDI --}}
            <div style="margin-top:1.25rem;border:1px solid rgb(107 114 128 / .2);border-radius:.5rem;padding:.8rem">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
                    <label style="{{ $lbl }};margin-bottom:0">Yaralanma(lar) — Vücut Bölgesi & Tür</label>
                    <x-filament::button size="xs" color="gray" icon="heroicon-o-plus" wire:click="yaralanmaEkle">Yaralanma Ekle</x-filament::button>
                </div>
                @forelse ($yaralanmalar as $i => $y)
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr)) 2fr auto;gap:.5rem;align-items:start;margin-bottom:.5rem">
                        <select wire:model="yaralanmalar.{{ $i }}.bolge" style="{{ $inp }}">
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
                    <p style="font-size:.78rem;color:rgb(107 114 128)">Henüz yaralanma eklenmedi.</p>
                @endforelse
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

        {{-- 2. 5 NEDEN --}}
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
        </x-filament::section>

        {{-- 3. BALIK KILÇIĞI --}}
        <x-filament::section icon="heroicon-o-share" icon-color="info">
            <x-slot name="heading">3. Balık Kılçığı (Ishikawa) — 6M Modeli</x-slot>
            <x-slot name="description">Kazanın olası tüm nedenlerini 6 ana kategoride analiz edin. Örnek bulgulara tıklayarak ekleyebilirsiniz.</x-slot>

            <x-filament::button size="xs" color="gray" wire:click="balikKilcigiOtomatik" style="margin-bottom:.75rem">
                5N ve Kök Nedenlerden Doldur
            </x-filament::button>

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
                            <div style="display:flex;gap:.3rem;margin-bottom:.3rem">
                                <input type="text" wire:model="balikKilcigi.{{ $anahtar }}.{{ $i }}" placeholder="Neden…" style="{{ $inp }};font-size:.78rem">
                                <button type="button" wire:click="balikNedenSil('{{ $anahtar }}', {{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer">✕</button>
                            </div>
                        @endforeach
                        <x-filament::button size="xs" color="gray" wire:click="balikNedenEkle('{{ $anahtar }}')" icon="heroicon-o-plus">Neden</x-filament::button>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        {{-- 4. DÖF --}}
        <x-filament::section icon="heroicon-o-wrench" icon-color="success">
            <x-slot name="heading">4. Düzeltici ve Önleyici Faaliyetler (DÖF)</x-slot>
            <x-slot name="description">Her kök neden için en az bir düzeltici faaliyet tanımlayın. Sorumlu kişi ve hedef tarih belirlemeyi unutmayın.</x-slot>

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

            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.6rem;margin-bottom:.75rem">
                <div style="border:1px solid rgb(107 114 128 / .3);border-radius:.5rem;padding:.7rem;text-align:center">
                    <div style="font-size:1.4rem;font-weight:800">{{ $ozet['bes_neden'] }}/5</div>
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
                                <x-filament::button size="xs" color="danger" wire:click="gecmisSil({{ $k->id }})" wire:confirm="Bu iş kazası raporu kalıcı olarak silinsin mi?">Sil</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
