@php
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    $girdi = 'width:100%;padding:.35rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.78rem';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Hangi işte hangi KKD'nin gerektiğini belirleyin. Sektörel katalogdan iş kalemi ekleyin
        (varsayılan KKD önerileriyle gelir) veya serbest satır girin; hücreye tıklayarak durumu
        değiştirin, isterseniz altına kısa bir not yazın (ör. "mekanik", "iskelede"). Matris, risk
        değerlendirmesinin ekidir.
    </p>

    <x-filament::section icon="heroicon-o-shield-exclamation" icon-color="primary">
        <x-slot name="heading">Firma</x-slot>
        <select wire:model.live="firmaId" style="{{ $girdi }};max-width:420px">
            <option value="">— Firma seçin —</option>
            @foreach ($this->firmalar as $id => $ad)
                <option value="{{ $id }}">{{ $ad }}</option>
            @endforeach
        </select>
    </x-filament::section>

    @if ($this->firma)
        {{-- TEHLİKE BAZLI KKD SEÇİM SİHİRBAZI & ETKİLEŞİMLİ ETİKET OKUYUCU --}}
        @if ($sihirbazAcik)
            @php
                $sSonuc = $this->sihirbazSonucu;
                $sDonanimlar = $sSonuc['donanimlar'];
                $sUyum = $sSonuc['uyumluluk_uyarilari'];
            @endphp
            <x-filament::section icon="heroicon-o-sparkles" icon-color="warning">
                <x-slot name="heading">🧪 Tehlike Bazlı KKD Seçim Sihirbazı &amp; Etiket Okuyucu (EN/ISO · CE Kat. I–III)</x-slot>
                <x-slot name="description">12 hazır işten seçin veya 8 vücut bölgesindeki tehlikeleri işaretleyip EN/ISO standartlarını otomatik hesaplayın; tek tıkla aşağıdaki KKD Matrisine aktarın.</x-slot>

                {{-- 3 SEKME + AKSİYONLAR --}}
                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.85rem;padding-bottom:.65rem;border-bottom:1px solid rgb(107 114 128 / .2)">
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                        @foreach ([
                            'tehlikeler' => '1. Tehlikeler ('.count($seciliTehlikeler).')',
                            'donanim' => '2. Donanım & Standart ('.count($sDonanimlar).')',
                            'etiket' => '3. Etiket Okuyucu (EN/CE)',
                        ] as $sk => $sAd)
                            <button type="button" wire:click="$set('sihirbazSekme', '{{ $sk }}')"
                                style="font-size:.76rem;font-weight:800;padding:.38rem .75rem;border-radius:.48rem;cursor:pointer;
                                    border:1.5px solid {{ $sihirbazSekme === $sk ? 'rgb(15 118 110)' : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $sihirbazSekme === $sk ? 'rgb(15 118 110)' : 'transparent' }};
                                    color:{{ $sihirbazSekme === $sk ? '#fff' : 'inherit' }}">
                                {{ $sAd }}
                            </button>
                        @endforeach
                    </div>
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap;align-items:center">
                        @if (count($sDonanimlar) > 0)
                            <x-filament::button size="xs" color="success" icon="heroicon-o-arrow-down-on-square" wire:click="sihirbazdanMatriseAktar">
                                ↓ KKD Matrisine İş Kalemi Olarak Aktar
                            </x-filament::button>
                        @endif
                        <x-filament::button size="xs" color="gray" outlined wire:click="sihirbaziSifirla">Sıfırla</x-filament::button>
                        <x-filament::button size="xs" color="gray" outlined wire:click="$set('sihirbazAcik', false)">✕ Kapat</x-filament::button>
                    </div>
                </div>

                {{-- SEKME 1: 12 HAZIR İŞ + 8 VÜCUT BÖLGESİ / 25 TEHLİKE + CANLI ÇALIŞAN SVG --}}
                @if ($sihirbazSekme === 'tehlikeler')
                    <div style="margin-bottom:.85rem">
                        <div style="font-size:.75rem;font-weight:800;color:rgb(15 118 110);margin-bottom:.4rem">⚡ 12 Hazır İş Profili (Tek Tıkla Doldur):</div>
                        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                            @foreach (\App\Support\KkdSecimMotoru::HAZIR_ISLER as $hKod => $hIs)
                                <button type="button" wire:click="hazirIsYukle('{{ $hKod }}')" title="{{ $hIs['kisa'] }}"
                                    style="font-size:.73rem;font-weight:700;padding:.26rem .58rem;border-radius:.42rem;border:1px solid rgb(107 114 128 / .32);background:transparent;cursor:pointer;color:inherit">
                                    {{ $hIs['ad'] }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div style="display:grid;grid-template-columns:205px 1fr;gap:1rem;align-items:start">
                        <div style="text-align:center;position:sticky;top:1rem">
                            {!! $this->sihirbazCalisanSvg !!}
                            <div style="margin-top:.5rem">
                                <label style="font-size:.71rem;font-weight:700;display:block;margin-bottom:.2rem;text-align:left">İş Kalemi Adı (Matrise aktarılacak)</label>
                                <input type="text" wire:model="sihirbazIsAdi" placeholder="Örn: Kaynak İşleri" style="{{ $girdi }}">
                            </div>
                        </div>

                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:.65rem">
                            @foreach (\App\Support\KkdSecimMotoru::TEHLIKE_GRUPLARI as $gKod => $grup)
                                <div style="{{ $kutu }};padding:.65rem .75rem">
                                    <div style="font-weight:800;font-size:.82rem;color:rgb(15 118 110);margin-bottom:.45rem">{{ $grup['ad'] }}</div>
                                    <div style="display:flex;flex-direction:column;gap:.4rem">
                                        @foreach ($grup['tehlikeler'] as $tKod => $tBilgi)
                                            @php $sec = in_array($tKod, $seciliTehlikeler, true); @endphp
                                            <div>
                                                <label style="display:flex;align-items:center;gap:.4rem;font-size:.77rem;font-weight:{{ $sec ? '700' : '500' }};cursor:pointer">
                                                    <input type="checkbox" wire:click="tehlikeToggle('{{ $tKod }}')" @checked($sec)>
                                                    <span>{{ $tBilgi['ad'] }}</span>
                                                </label>
                                                @if ($sec && isset($tBilgi['alt']))
                                                    @php $alt = $tBilgi['alt']; @endphp
                                                    <div style="margin:.3rem 0 .15rem 1.35rem">
                                                        <label style="display:block;font-size:.69rem;color:rgb(107 114 128);margin-bottom:.15rem">{{ $alt['etiket'] }}</label>
                                                        @if (($alt['tip'] ?? 'secim') === 'sayi')
                                                            <input type="number" min="80" max="125" wire:model.live="sihirbazParametreler.{{ $alt['anahtar'] }}" style="{{ $girdi }};max-width:110px">
                                                        @else
                                                            <select wire:model.live="sihirbazParametreler.{{ $alt['anahtar'] }}" style="{{ $girdi }}">
                                                                @foreach ($alt['secenekler'] as $sK => $sV)
                                                                    <option value="{{ $sK }}">{{ $sV }}</option>
                                                                @endforeach
                                                            </select>
                                                        @endif
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                {{-- SEKME 2: HESAPLANAN KKD + EN/ISO STANDART + CE KATEGORİ + BİRLİKTE KULLANIM --}}
                @elseif ($sihirbazSekme === 'donanim')
                    @if (empty($sDonanimlar))
                        <p style="font-size:.82rem;color:rgb(107 114 128)">Önce 1. sekmeden en az bir tehlike veya 12 hazır işten birini seçin.</p>
                    @else
                        <div style="display:flex;gap:.65rem;align-items:end;flex-wrap:wrap;margin-bottom:.8rem;padding:.6rem .75rem;border-radius:.55rem;background:rgb(15 118 110 / .06);border:1px solid rgb(15 118 110 / .3)">
                            <div style="flex:1;min-width:220px">
                                <label style="font-size:.73rem;font-weight:700;display:block;margin-bottom:.2rem">Matrise Aktarılacak İş Kalemi Adı</label>
                                <input type="text" wire:model="sihirbazIsAdi" placeholder="Örn: Kaynak ve Taşlama" style="{{ $girdi }}">
                            </div>
                            <x-filament::button size="sm" color="success" icon="heroicon-o-arrow-down-on-square" wire:click="sihirbazdanMatriseAktar">
                                ↓ {{ count($sDonanimlar) }} KKD’yi Matrise Aktar
                            </x-filament::button>
                        </div>

                        @if (! empty($sUyum))
                            <div style="margin-bottom:.85rem;display:flex;flex-direction:column;gap:.4rem">
                                <div style="font-weight:800;font-size:.8rem;color:#b45309">⚠️ Birlikte Kullanım &amp; Uyumluluk Uyarıları ({{ count($sUyum) }})</div>
                                @foreach ($sUyum as $uy)
                                    @php
                                        $uRenk = match ($uy['seviye']) { 'danger' => '#dc2626', 'warning' => '#d97706', default => '#2563eb' };
                                    @endphp
                                    <div style="font-size:.77rem;padding:.45rem .65rem;border-radius:.45rem;border-left:3.5px solid {{ $uRenk }};background:rgb(107 114 128 / .05)">
                                        <strong style="color:{{ $uRenk }}">{{ $uy['baslik'] }}:</strong> {{ $uy['aciklama'] }}
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(275px,1fr));gap:.65rem">
                            @foreach ($sDonanimlar as $d)
                                @php $kat3 = str_contains($d['kategori'], 'III'); @endphp
                                <div style="border:1px solid rgb(107 114 128 / .25);border-top:3.5px solid {{ $kat3 ? '#dc2626' : '#0f766e' }};border-radius:.55rem;padding:.65rem .75rem;font-size:.76rem">
                                    <div style="display:flex;justify-content:space-between;align-items:center;gap:.35rem;margin-bottom:.3rem">
                                        <strong style="font-size:.84rem">{{ $d['ad'] }}</strong>
                                        <span style="font-size:.66rem;font-weight:800;padding:.1rem .4rem;border-radius:999px;background:{{ $kat3 ? 'rgb(220 38 38 / .14)' : 'rgb(15 118 110 / .14)' }};color:{{ $kat3 ? '#991b1b' : '#0f766e' }}">{{ $d['kategori'] }}</span>
                                    </div>
                                    <div style="font-weight:700;color:#1d4ed8">{{ $d['standart'] }}</div>
                                    <div style="margin-top:.2rem"><strong>Etiket Seviyesi:</strong> {{ $d['seviye'] }}</div>
                                    <div style="margin-top:.2rem;color:rgb(107 114 128)"><strong>Neden:</strong> {{ $d['neden'] }}</div>
                                    <div style="margin-top:.2rem;color:#92400e"><strong>Dikkat:</strong> {{ $d['uyari'] }}</div>
                                    <div style="margin-top:.28rem;font-size:.69rem;font-weight:700;color:{{ $kat3 ? '#991b1b' : 'rgb(107 114 128)' }}">CE Kontrol: {{ $d['ce_notu'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                {{-- SEKME 3: ETKİLEŞİMLİ KKD ETİKET OKUYUCU (LABEL DECODER) --}}
                @elseif ($sihirbazSekme === 'etiket')
                    @php $eSonuc = $this->etiketSonucu; @endphp
                    <div style="margin-bottom:.75rem">
                        <label style="font-size:.77rem;font-weight:800;display:block;margin-bottom:.3rem">Elimdeki Ürünün Etiket Kodunu Çözümle (EN 388 · FFP · ABEK · S3S · SNR · CE xxxx)</label>
                        <input type="text" wire:model.live.debounce.200ms="etiketKodu"
                            placeholder="Örn: EN 388 4X43D · FFP2 NR D CE 2797 · S3S SR FO · EN 352-1 SNR 31 · A2B2E2K2P3"
                            style="{{ $girdi }};padding:.55rem .75rem;font-size:.86rem;font-family:ui-monospace,monospace">

                        <div style="display:flex;gap:.35rem;flex-wrap:wrap;margin-top:.45rem;align-items:center">
                            <span style="font-size:.71rem;font-weight:700;color:rgb(107 114 128)">Hızlı örnekler:</span>
                            @foreach (\App\Support\KkdSecimMotoru::ETIKET_ORNEKLERI as $eo)
                                <button type="button" wire:click="etiketOrnekYukle('{{ $eo['kod'] }}')"
                                    style="font-size:.72rem;font-weight:700;padding:.2rem .5rem;border-radius:999px;border:1px solid rgb(15 118 110 / .4);background:rgb(15 118 110 / .07);color:rgb(15 118 110);cursor:pointer">
                                    {{ $eo['etiket'] }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    @if (filled(trim($etiketKodu)))
                        <div style="{{ $kutu }};border-color:rgb(15 118 110 / .45);margin-bottom:.85rem">
                            <div style="font-weight:800;font-size:.88rem;color:rgb(15 118 110);margin-bottom:.45rem">{{ $eSonuc['baslik'] }}</div>
                            @if ($eSonuc['ce_notu'])
                                <div style="font-size:.76rem;padding:.4rem .6rem;border-radius:.4rem;background:rgb(15 118 110 / .08);color:#0f766e;font-weight:700;margin-bottom:.5rem">
                                    ✓ {{ $eSonuc['ce_notu'] }}
                                </div>
                            @endif
                            <div style="display:flex;flex-direction:column;gap:.35rem">
                                @foreach ($eSonuc['maddeler'] as $em)
                                    <div style="display:flex;gap:.55rem;align-items:baseline;font-size:.78rem">
                                        <span style="font-size:.72rem;font-weight:800;padding:.12rem .45rem;border-radius:.32rem;background:{{ $em['renk'] }};color:#fff;white-space:nowrap">{{ $em['kod'] }}</span>
                                        <span>{{ $em['anlam'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div style="{{ $kutu }};background:rgb(107 114 128 / .04)">
                        <div style="font-weight:800;font-size:.78rem;margin-bottom:.35rem">📋 Her KKD Ürününde Bulunması Gereken 5 Zorunlu İşaret (2016/425/AB)</div>
                        <ul style="margin:0;padding-left:1.1rem;font-size:.74rem;color:rgb(107 114 128);line-height:1.5">
                            @foreach (\App\Support\KkdSecimMotoru::ZORUNLU_ISARETLER as $zi)
                                <li>{{ $zi }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-filament::section>
        @endif

        {{-- MATRİS GENELİ BİRLİKTE KULLANIM UYARILARI --}}
        @if (! empty($this->matrisUyumlulukUyarilari))
            <div style="border:1px solid rgb(217 119 6 / .45);border-radius:.65rem;padding:.65rem .85rem;background:rgb(217 119 6 / .06);font-size:.77rem">
                <div style="font-weight:800;color:#b45309;margin-bottom:.3rem">⚠️ Matristeki İş Kalemleri İçin Birlikte Kullanım &amp; CE Kategori III Hatırlatmaları</div>
                @foreach ($this->matrisUyumlulukUyarilari as $mUy)
                    <div style="margin-top:.18rem">• {{ $mUy }}</div>
                @endforeach
            </div>
        @endif

        <x-filament::section icon="heroicon-o-plus-circle" icon-color="gray" collapsible collapsed>
            <x-slot name="heading">İş Kalemi Ekle</x-slot>

            <div style="display:flex;flex-direction:column;gap:.5rem">
                @foreach ($this->katalog as $grup => $maddeler)
                    <div style="{{ $kutu }}">
                        <div style="font-weight:600;font-size:.85rem;margin-bottom:.5rem">{{ $grup }}</div>
                        <div style="display:flex;flex-wrap:wrap;gap:.4rem">
                            @foreach ($maddeler as $m)
                                <x-filament::button size="xs" color="gray" icon="heroicon-o-plus"
                                    wire:click="katalogdanEkle('{{ addslashes($grup) }}', '{{ addslashes($m['ad']) }}')">{{ $m['ad'] }}</x-filament::button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <div style="{{ $kutu }};margin-top:.75rem;display:flex;gap:.5rem;align-items:end">
                <div style="flex:1">
                    <label style="font-size:.78rem;font-weight:600">İş kalemi / görev (serbest)</label>
                    <input type="text" wire:model="yeniIsKalemi" style="{{ $girdi }}" placeholder="örn. Vinç ile yük kaldırma">
                </div>
                <x-filament::button size="sm" wire:click="serbestEkle">Ekle</x-filament::button>
            </div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-table-cells" icon-color="primary">
            <x-slot name="heading">KKD Matrisi ({{ count($satirlar) }} iş kalemi)</x-slot>
            <x-slot name="description">Hücreye tıklayarak durumu değiştirin (sırayla Zorunlu → Duruma göre → Gerekmez → Uygulanamaz). Her tıklama otomatik kaydedilir.</x-slot>

            @if (count($satirlar) === 0)
                <p style="color:rgb(107 114 128);font-size:.85rem">Yukarıdan iş kalemi ekleyin.</p>
            @else
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.75rem;min-width:1100px">
                        <thead>
                            <tr style="text-align:left;background:rgb(107 114 128 / .08)">
                                <th style="padding:.4rem;min-width:150px">İş Kalemi</th>
                                @foreach ($this->sutunlar as $anahtar => $tam)
                                    <th style="padding:.4rem;font-size:.75rem" title="{{ $tam }}">{{ trim(explode('(', $tam)[0]) }}</th>
                                @endforeach
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($satirlar as $i => $s)
                                <tr style="border-top:1px solid rgb(107 114 128 / .18)">
                                    <td style="padding:.3rem">
                                        <input type="text" wire:model.blur="satirlar.{{ $i }}.is_kalemi" style="{{ $girdi }};font-weight:600">
                                        <div style="font-size:.68rem;color:rgb(107 114 128)">{{ $s['grup'] ?? '' }}</div>
                                    </td>
                                    @foreach (array_keys($this->sutunlar) as $anahtar)
                                        @php
                                            $durum = $s[$anahtar] ?? 'gerekmez';
                                            $meta = $this->durumlar[$durum] ?? $this->durumlar['gerekmez'];
                                        @endphp
                                        <td style="padding:.3rem;text-align:center">
                                            <button type="button" wire:click="hucreDegistir({{ $i }}, '{{ $anahtar }}')"
                                                title="{{ $meta['etiket'] }}"
                                                style="width:28px;height:28px;border-radius:50%;border:0;cursor:pointer;font-weight:700;font-size:.85rem;color:#fff;background:{{ $meta['renk'] }}">{{ $meta['sembol'] }}</button>
                                            <input type="text" wire:model.blur="satirlar.{{ $i }}.{{ $anahtar }}_not"
                                                placeholder="not" title="İsteğe bağlı kısa not"
                                                style="width:100%;margin-top:.2rem;padding:.1rem .25rem;border-radius:.3rem;border:1px solid rgb(107 114 128 / .25);background:transparent;font-size:.68rem;text-align:center">
                                        </td>
                                    @endforeach
                                    <td style="padding:.3rem;text-align:center;white-space:nowrap">
                                        @if (filled($s['is_kalemi'] ?? null))
                                            <x-filament::button size="xs" color="gray" icon="heroicon-o-document-check" wire:click="kkdFormunaGec({{ $i }})" title="Bu iş kaleminin KKD listesiyle Zimmet Formu aç">Zimmet</x-filament::button>
                                        @endif
                                        <button type="button" wire:click="satirSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer;font-size:1rem;margin-left:.25rem">✕</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div style="display:flex;flex-wrap:wrap;gap:1rem;font-size:.75rem;margin-top:.75rem;align-items:center">
                    @foreach ($this->durumlar as $meta)
                        <span style="display:inline-flex;align-items:center;gap:.35rem">
                            <span style="display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:50%;background:{{ $meta['renk'] }};color:#fff;font-size:.75rem;font-weight:700">{{ $meta['sembol'] }}</span>
                            {{ $meta['etiket'] }}
                        </span>
                    @endforeach
                </div>
            @endif

            <div style="margin-top:1rem">
                <label style="font-size:.8rem;font-weight:600">Genel Not</label>
                <input type="text" wire:model.blur="genelNot" style="{{ $girdi }}" placeholder="örn. Tüm KKD'ler CE işaretli ve zimmetle teslim edilir; risk değerlendirmesi ref. no">
            </div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-book-open" icon-color="gray" collapsible collapsed>
            <x-slot name="heading">KKD Standartları ve Teknik Özellikleri Rehberi</x-slot>
            <x-slot name="description">Salt-okunur referans (Şantiye KKD Teknik Standartlar Matrisi) — yukarıdaki tabloya hiçbir etkisi yoktur.</x-slot>

            <div style="display:flex;flex-direction:column;gap:1rem">
                <div style="{{ $kutu }}">
                    <div style="font-weight:600;font-size:.85rem;margin-bottom:.4rem">Bu firma için geçerli faaliyet bölümleri</div>
                    <p style="font-size:.75rem;color:rgb(107 114 128);margin:0 0 .5rem">
                        Firma her inşaat aşamasını yapmıyor olabilir (örn. sadece kazı, veya sadece dış cephe/iskele/sıva/boya).
                        Hiçbiri seçilmezse tüm bölümler gösterilir. Seçim bu firma için kaydedilir.
                    </p>
                    <div style="display:flex;flex-wrap:wrap;gap:.9rem">
                        @foreach ($this->faaliyetBolumleri as $bolum)
                            <label style="display:flex;align-items:center;gap:.35rem;font-size:.78rem;cursor:pointer">
                                <input type="checkbox" wire:click="bolumToggle('{{ addslashes($bolum) }}')" @checked(in_array($bolum, $gecerliBolumler, true))>
                                {{ $bolum }}
                            </label>
                        @endforeach
                    </div>
                </div>

                @foreach ($this->teknikStandartlar as $bolum => $bolumSatirlari)
                    <div style="{{ $kutu }}">
                        <div style="font-weight:600;font-size:.85rem;margin-bottom:.5rem">{{ $bolum }}</div>
                        <div style="overflow-x:auto">
                            <table style="width:100%;border-collapse:collapse;font-size:.75rem;min-width:900px">
                                <thead>
                                    <tr style="text-align:left;background:rgb(107 114 128 / .08)">
                                        <th style="padding:.3rem">İş Kolu</th>
                                        <th style="padding:.3rem">Vücut Bölgesi</th>
                                        <th style="padding:.3rem">KKD Tanımı</th>
                                        <th style="padding:.3rem">Standart</th>
                                        <th style="padding:.3rem">Performans / Kod Detayı</th>
                                        <th style="padding:.3rem">Koruma Amacı</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($bolumSatirlari as $s)
                                        <tr style="border-top:1px solid rgb(107 114 128 / .18)">
                                            <td style="padding:.3rem">{{ $s['is_kolu'] }}</td>
                                            <td style="padding:.3rem">{{ $s['vucut_bolgesi'] }}</td>
                                            <td style="padding:.3rem;font-weight:600">{{ $s['kkd'] }}</td>
                                            <td style="padding:.3rem">{{ $s['standart'] }}</td>
                                            <td style="padding:.3rem">{{ $s['performans'] }}</td>
                                            <td style="padding:.3rem;color:rgb(107 114 128)">{{ $s['koruma_amaci'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach

                <div style="{{ $kutu }}">
                    <div style="font-weight:600;font-size:.85rem;margin-bottom:.5rem">Standart Kod Okuma Rehberi</div>
                    <div style="overflow-x:auto">
                        <table style="width:100%;border-collapse:collapse;font-size:.75rem;min-width:900px">
                            <thead>
                                <tr style="text-align:left;background:rgb(107 114 128 / .08)">
                                    <th style="padding:.3rem">Standart</th>
                                    <th style="padding:.3rem">Temel Tanım</th>
                                    <th style="padding:.3rem">Kodlama / Performans Basamakları</th>
                                    <th style="padding:.3rem">Sahadaki Pratik Karşılığı</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->standartRehberi as $r)
                                    <tr style="border-top:1px solid rgb(107 114 128 / .18)">
                                        <td style="padding:.3rem;font-weight:600">{{ $r['standart'] }}</td>
                                        <td style="padding:.3rem">{{ $r['tanim'] }}</td>
                                        <td style="padding:.3rem">{{ $r['kodlama'] }}</td>
                                        <td style="padding:.3rem;color:rgb(107 114 128)">{{ $r['pratik'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
