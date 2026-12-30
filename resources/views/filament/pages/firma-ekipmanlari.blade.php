@php
    $firma = $this->firma;
    $ozet = $this->ozet;
    $ek3Kalemler = \App\Support\EkipmanEk3Meta::kalemler();
    $kart = 'border:1px solid rgb(107 114 128 / .22);border-radius:.9rem;padding:1.05rem 1.2rem;background:var(--fi-body-bg, transparent)';
    $inp = 'width:100%;padding:.5rem .7rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .32);background:transparent;font-size:.83rem;line-height:1.35';
    $lbl = 'display:block;font-size:.75rem;font-weight:700;margin-bottom:.28rem';
    $hint = 'display:block;font-size:.69rem;color:rgb(107 114 128);margin-top:.22rem;line-height:1.35';
    $filtreAktif = $arama !== '' || $ek3Filtre !== '' || $yerFiltre !== '' || $exproofFiltre !== '' || $sonucFiltre !== '' || $eksikFiltre || $eslesmeyenFiltre;
    $durumOnizleme = $this->onizlemeDurum;
    $durumTema = match ($durumOnizleme['kod']) {
        'tehlike' => ['bg' => '#b91c1c', 'soft' => 'rgb(220 38 38 / .10)', 'border' => 'rgb(220 38 38 / .45)', 'text' => '#b91c1c'],
        'uyari' => ['bg' => '#b45309', 'soft' => 'rgb(217 119 6 / .10)', 'border' => 'rgb(217 119 6 / .45)', 'text' => '#b45309'],
        'uygun' => ['bg' => '#0f766e', 'soft' => 'rgb(15 118 110 / .10)', 'border' => 'rgb(15 118 110 / .45)', 'text' => '#0f766e'],
        default => ['bg' => '#475569', 'soft' => 'rgb(100 116 139 / .10)', 'border' => 'rgb(100 116 139 / .35)', 'text' => '#475569'],
    };
@endphp

<x-filament-panels::page>
    <style>
        .me-ekp-split { display: grid; grid-template-columns: minmax(0, 1.85fr) minmax(275px, 1fr); gap: 1.15rem; align-items: start; }
        .me-ekp-grid4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .8rem; }
        .me-ekp-grid3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .8rem; }
        .me-ekp-kpi { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; }
        .me-ekp-filtre { display: grid; grid-template-columns: minmax(170px, 1.5fr) minmax(170px, 1.35fr) minmax(130px, 1fr) minmax(110px, .85fr) minmax(110px, .9fr) auto; gap: .6rem; align-items: center; }
        @media (max-width: 1180px) {
            .me-ekp-split { grid-template-columns: 1fr; }
            .me-ekp-grid4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .me-ekp-filtre { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 640px) {
            .me-ekp-grid4, .me-ekp-grid3, .me-ekp-kpi, .me-ekp-filtre { grid-template-columns: 1fr; }
        }
    </style>

    <div style="display:flex;flex-direction:column;gap:1.1rem">

        {{-- ÜST BAR: FİRMA ANASAYFASINA DÖN + FİRMA SEÇİCİ + ÇIKTI BUTONLARI --}}
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap">
            <div>
                <div style="display:flex;align-items:center;gap:.55rem;margin-bottom:.35rem;flex-wrap:wrap">
                    @if ($firma)
                        <a href="{{ \App\Filament\Pages\FirmaAnasayfasi::getUrl(['firma' => $firma->id]) }}"
                            style="font-size:.78rem;font-weight:700;color:rgb(15 118 110);text-decoration:none">← Firma Anasayfası</a>
                        <span style="color:rgb(107 114 128 / .4)">|</span>
                    @endif
                    <select wire:model.live="firmaId"
                        style="padding:.35rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem;font-weight:700;max-width:24rem">
                        <option value="">— Firma seçin —</option>
                        @foreach ($this->firmalar as $id => $ad)
                            <option value="{{ $id }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                    @if ($firma)
                        <span style="color:rgb(107 114 128 / .4)">|</span>
                        <a href="{{ \App\Filament\Pages\PeriyodikKontrol::getUrl(['firma' => $firma->id]) }}"
                            style="font-size:.78rem;font-weight:700;color:rgb(15 118 110);text-decoration:none">Periyodik Kontrol Planı →</a>
                    @endif
                </div>
                <h1 style="font-size:1.55rem;font-weight:800;margin:0;letter-spacing:-.01em">Ekipman listesi</h1>
                @if ($firma)
                    <p style="margin:.25rem 0 0;font-size:.84rem;color:rgb(107 114 128)">
                        <strong>{{ $firma->unvan }}</strong> · {{ $ozet['toplam'] }} kayıt. Son muayene tarihi ve periyodu girilen ekipmanlar yıllık periyodik kontrol planına otomatik işlenir.
                    </p>
                @endif
            </div>

            <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
                <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-arrow-down-tray" wire:click="sablonIndir">
                    Excel şablonunu indir
                </x-filament::button>
                @if ($firma && $ozet['toplam'] > 0)
                    @if ($ozet['kritik'] > 0 || $ozet['yaklasan_eksik'] > 0)
                        @php
                            $ekpWaMetin = "Merhaba, {$firma->unvan} ekipman periyodik kontrol bildirimi (".now()->format('d.m.Y')."):\n"
                                ."• Toplam ekipman: {$ozet['toplam']}\n"
                                ."• Süresi dolmuş / KULLANILAMAZ: {$ozet['kritik']}\n"
                                ."• Yaklaşan / muayene bilgisi eksik: {$ozet['yaklasan_eksik']}\n"
                                .'Lütfen periyodik muayene planlamasını yapalım. — MEHSE İSG';
                            $ekpWaTel = preg_replace('/\D/', '', (string) ($firma->telefon ?? ''));
                            if (strlen($ekpWaTel) === 10) { $ekpWaTel = '90'.$ekpWaTel; } elseif (strlen($ekpWaTel) === 11 && str_starts_with($ekpWaTel, '0')) { $ekpWaTel = '9'.$ekpWaTel; }
                            $ekpWaUrl = 'https://wa.me/'.($ekpWaTel ?: '').'?text='.rawurlencode($ekpWaMetin);
                        @endphp
                        <x-filament::button tag="a" size="sm" color="success" outlined icon="heroicon-o-chat-bubble-left-ellipsis" :href="$ekpWaUrl" target="_blank">
                            WhatsApp Eksik Gönder
                        </x-filament::button>
                    @endif
                    <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-table-cells" wire:click="excelIndir">Excel</x-filament::button>
                    <x-filament::button size="sm" color="primary" outlined icon="heroicon-o-document-arrow-down" wire:click="pdfIndir">PDF Teftiş Paketi</x-filament::button>
                @endif
            </div>
        </div>

        @if (! $firma)
            <div style="{{ $kart }};text-align:center;padding:2.2rem;color:rgb(107 114 128)">
                Ekipman eklemek veya görüntülemek için yukarıdan bir firma seçin.
            </div>
        @else
            {{-- 4'LÜ CANLI DURUM KPI ŞERİDİ --}}
            <div class="me-ekp-kpi">
                <div style="{{ $kart }};padding:.8rem 1rem">
                    <div style="font-size:.72rem;font-weight:700;color:rgb(107 114 128);text-transform:uppercase;letter-spacing:.04em">Toplam Ekipman</div>
                    <div style="display:flex;align-items:baseline;justify-content:space-between;margin-top:.25rem">
                        <span style="font-size:1.5rem;font-weight:800">{{ $ozet['toplam'] }}</span>
                        @if ($ozet['exproof'] > 0)
                            <span style="font-size:.71rem;font-weight:700;padding:.12rem .45rem;border-radius:99px;background:rgb(234 179 8 / .16);color:var(--mt-uyari, #a16207)">⚡ {{ $ozet['exproof'] }} Exproof</span>
                        @endif
                    </div>
                </div>
                <div style="{{ $kart }};padding:.8rem 1rem;border-color:rgb(21 128 61 / .28)">
                    <div style="font-size:.72rem;font-weight:700;color:var(--mt-basari, #15803d);text-transform:uppercase;letter-spacing:.04em">Uygun / Geçerli</div>
                    <div style="font-size:1.5rem;font-weight:800;color:var(--mt-basari, #15803d);margin-top:.25rem">{{ $ozet['uygun'] }}</div>
                </div>
                <div style="{{ $kart }};padding:.8rem 1rem;border-color:rgb(217 119 6 / .28)">
                    <div style="font-size:.72rem;font-weight:700;color:var(--mt-uyari, #b45309);text-transform:uppercase;letter-spacing:.04em">Yaklaşan / Muayene Eksik</div>
                    <div style="font-size:1.5rem;font-weight:800;color:var(--mt-uyari, #b45309);margin-top:.25rem">{{ $ozet['yaklasan_eksik'] }}</div>
                </div>
                <div style="{{ $kart }};padding:.8rem 1rem;border-color:{{ $ozet['kritik'] > 0 ? 'rgb(220 38 38 / .55)' : 'rgb(107 114 128 / .22)' }};background:{{ $ozet['kritik'] > 0 ? 'rgb(220 38 38 / .05)' : 'var(--fi-body-bg, transparent)' }}">
                    <div style="font-size:.72rem;font-weight:700;color:var(--mt-tehlike-koyu, #b91c1c);text-transform:uppercase;letter-spacing:.04em">Süresi Dolmuş / Kullanılamaz</div>
                    <div style="font-size:1.5rem;font-weight:800;color:{{ $ozet['kritik'] > 0 ? 'var(--mt-tehlike-koyu, #b91c1c)' : 'inherit' }};margin-top:.25rem">{{ $ozet['kritik'] }}</div>
                </div>
            </div>

            {{-- DARALTILABİLİR "BURAYA NEREDEN BAŞLANIR?" REHBERİ --}}
            <div style="border:1px solid rgb(15 118 110 / .28);border-radius:.85rem;padding:.75rem 1.05rem;background:rgb(15 118 110 / .04)">
                <button type="button" wire:click="$toggle('rehberAcik')"
                    style="width:100%;display:flex;justify-content:space-between;align-items:center;background:none;border:none;cursor:pointer;padding:0;color:inherit;text-align:left">
                    <span style="font-size:.82rem;font-weight:800;color:rgb(15 118 110)">{{ $rehberAcik ? '▼' : '▶' }} Buraya nereden başlanır? (İş Ekipmanları Yön. EK-III Hızlı Akış)</span>
                    <span style="font-size:.73rem;color:rgb(107 114 128)">4 adım</span>
                </button>
                @if ($rehberAcik)
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:.75rem;margin-top:.75rem;padding-top:.7rem;border-top:1px solid rgb(15 118 110 / .16);font-size:.78rem;line-height:1.45">
                        <div><strong>1. EK-III sınıfını seçin:</strong> Basınçlı kap, kaldırma-iletme, yapı iskelesi (6 ay) veya elektrik/yangın tesisatı seçildiğinde yasal standart ve periyot otomatik önerilir.</div>
                        <div><strong>2. Toplu aktarın veya tekil ekleyin:</strong> 10+ ekipman için Excel şablonunu yükleyin ya da tabloyu doğrudan yapıştırın; seri no eşleşirse mükerrer oluşmaz.</div>
                        <div><strong>3. Sonuç, kusur ve EKİPNET girin:</strong> Ağır kusurlu veya <em>Uygun değil</em> kayıtlar kırmızı <strong>KULLANILAMAZ</strong> etiketi alır ve geçerli sayılmaz.</div>
                        <div><strong>4. QR Emniyet Pasaportu basın:</strong> Her makinenin üzerine asılacak QR kartı tek tıkla PDF indirin; operatör sahada okutup talimat ve günlük kontrole ulaşır.</div>
                    </div>
                @endif
            </div>

            {{-- 1. EXCEL'DEN / TOPLU EKİPMAN EKLE KARTI --}}
            <div style="{{ $kart }}">
                <button type="button" wire:click="$toggle('topluAcik')"
                    style="width:100%;display:flex;justify-content:space-between;align-items:center;background:none;border:none;cursor:pointer;padding:0;color:inherit;text-align:left">
                    <span style="font-weight:800;font-size:.92rem">{{ $topluAcik ? '▼' : '▶' }} Excel'den / Toplu ekipman ekle</span>
                    <span style="font-size:.75rem;color:rgb(107 114 128)">Excel / CSV · Toplu Metin / Tablo Yapıştır</span>
                </button>

                @if ($topluAcik)
                    <div style="display:flex;gap:.45rem;flex-wrap:wrap;margin:.85rem 0;padding-top:.75rem;border-top:1px solid rgb(107 114 128 / .15)">
                        @foreach ([
                            'excel' => '📊 Excel / CSV Dosyasından Yükle',
                            'metin' => '📋 Toplu Metin / Tablo Yapıştır',
                        ] as $sekme => $etiket)
                            @php $aktif = $topluSekme === $sekme; @endphp
                            <button type="button" wire:click="$set('topluSekme', '{{ $sekme }}')"
                                style="padding:.4rem .8rem;border-radius:.5rem;font-size:.8rem;font-weight:700;cursor:pointer;
                                    border:1px solid {{ $aktif ? 'rgb(15 118 110)' : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $aktif ? 'rgb(15 118 110)' : 'transparent' }};
                                    color:{{ $aktif ? '#fff' : 'inherit' }}">
                                {{ $etiket }}
                            </button>
                        @endforeach
                    </div>

                    @if ($topluSekme === 'excel')
                        <div style="display:flex;align-items:center;gap:.85rem;flex-wrap:wrap">
                            <label style="font-size:.83rem;font-weight:700">Excel / CSV dosyası:</label>
                            <input type="file" wire:model="excelDosyasi" accept=".xlsx,.xls,.csv" style="font-size:.82rem">
                            <x-filament::button size="sm" color="success" wire:click="excelYukle" wire:loading.attr="disabled">
                                Yükle
                            </x-filament::button>
                        </div>
                        <p style="margin:.5rem 0 0;font-size:.77rem;color:rgb(107 114 128)">
                            Şablonda yalnız <strong>Ekipman Adı *</strong> zorunludur. EK-III kalemi, marka/model, seri no, basınç/kapasite, Exproof, kusur ve EKİPNET sütunları otomatik eşleşir; aynı seri no veya ad güncellenir.
                        </p>
                    @else
                        <div>
                            <label style="{{ $lbl }}">Her satıra 1 ekipman yapıştırın (Excel, Word veya e-postadan doğrudan kopyalayabilirsiniz)</label>
                            <textarea wire:model.live.debounce.300ms="topluMetin" rows="5"
                                placeholder="Örnekler (Tab, ; veya | ile ayırabilir ya da yalnız Ekipman Adı yazabilirsiniz):&#10;Dizel Forklift 3 Ton ; Kaldırma ; Linde H30D ; FRK-001 ; Ana Depo ; 15.02.2026 ; 12&#10;Hava Kompresörü 500 Lt ; Basınçlı Kap ; Atlas Copco GX7 ; KMP-088 ; Kompresör Odası ; 01.03.2026 ; 12&#10;Cephe İskelesi A Blok ; Yapı İskelesi ; 6 ay"
                                style="{{ $inp }};font-family:ui-monospace,monospace;font-size:.79rem"></textarea>
                            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:.55rem;flex-wrap:wrap;gap:.5rem">
                                <span style="font-size:.78rem;color:rgb(107 114 128)">
                                    Algılanan geçerli satır: <strong>{{ $this->topluMetinSatirSayisi }}</strong> · EK-III sınıfı, muayene tarihi ve periyot otomatik tanınır.
                                </span>
                                <x-filament::button size="sm" color="success" icon="heroicon-o-plus-circle" wire:click="topluMetinEkle" :disabled="$this->topluMetinSatirSayisi === 0">
                                    {{ $this->topluMetinSatirSayisi }} Ekipmanı Toplu Ekle
                                </x-filament::button>
                            </div>
                        </div>
                    @endif

                    @if ($topluOzet)
                        <div style="margin-top:.75rem;padding:.6rem .85rem;border-radius:.55rem;background:rgb(21 128 61 / .1);border:1px solid rgb(21 128 61 / .3);font-size:.82rem;font-weight:700;color:var(--mt-basari, #15803d)">
                            ✓ {{ $topluOzet }}
                        </div>
                    @endif
                    @if ($topluHatalar)
                        <div style="margin-top:.6rem;padding:.65rem .85rem;border-radius:.55rem;background:rgb(220 38 38 / .08);border:1px solid rgb(220 38 38 / .28);font-size:.78rem;color:var(--mt-tehlike-koyu, #b91c1c)">
                            <strong>Atlanan / Hatalı Satırlar ({{ count($topluHatalar) }}):</strong>
                            <ul style="margin:.35rem 0 0 1.1rem;padding:0">
                                @foreach (array_slice($topluHatalar, 0, 10) as $h)
                                    <li>{{ $h }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endif
            </div>

            {{-- 2. PROFESYONEL 6'LI ARAMA VE FİLTRE ÇUBUĞU --}}
            <div style="{{ $kart }};padding:.8rem 1rem">
                <div class="me-ekp-filtre">
                    <input type="text" wire:model.live.debounce.250ms="arama"
                        placeholder="Ara (ad / marka / model / seri / EKİPNET)"
                        style="{{ $inp }}">

                    <select wire:model.live="ek3Filtre" style="{{ $inp }}">
                        <option value="">EK-III kalemi (Tümü)</option>
                        @foreach ($ek3Kalemler as $kod => $bilgi)
                            <option value="{{ $kod }}">{{ $bilgi['kisa'] }}</option>
                        @endforeach
                    </select>

                    <input type="text" wire:model.live.debounce.250ms="yerFiltre" list="me-ekp-bolum-list"
                        placeholder="Bölüm / Lokasyon"
                        style="{{ $inp }}">

                    <select wire:model.live="exproofFiltre" style="{{ $inp }}">
                        <option value="">Exproof (Tümü)</option>
                        <option value="evet">⚡ Exproof: Evet</option>
                        <option value="hayir">Exproof: Hayır</option>
                    </select>

                    <select wire:model.live="sonucFiltre" style="{{ $inp }}">
                        <option value="">Sonuç (Tümü)</option>
                        <option value="uygun">Uygun</option>
                        <option value="sartli">Şartlı uygun</option>
                        <option value="uygun_degil">Uygun değil</option>
                        <option value="bekliyor">Muayene bekliyor</option>
                    </select>

                    <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;white-space:nowrap">
                        <label style="display:inline-flex;align-items:center;gap:.38rem;font-size:.78rem;font-weight:600;cursor:pointer">
                            <input type="checkbox" wire:model.live="eksikFiltre">
                            Muayene bilgisi eksik
                        </label>
                        <label style="display:inline-flex;align-items:center;gap:.38rem;font-size:.78rem;font-weight:600;cursor:pointer;color:var(--mt-uyari, #b45309)">
                            <input type="checkbox" wire:model.live="eslesmeyenFiltre">
                            Eşleşmeyenler ({{ $this->eslesmeyenEkipmanlar->count() }})
                        </label>
                        @if ($filtreAktif)
                            <button type="button" wire:click="filtreTemizle"
                                style="font-size:.75rem;font-weight:700;color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer;padding:.2rem .35rem">
                                ✕ Temizle
                            </button>
                        @endif
                    </div>
                </div>
            </div>

            {{-- ARŞİVLE EŞLEŞMEYEN EKİPMANLAR UYARI BANDI --}}
            @if ($this->eslesmeyenEkipmanlar->isNotEmpty())
                <div style="{{ $kart }};border-color:rgb(217 119 6 / .48);background:rgb(217 119 6 / .06)">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap">
                        <button type="button" wire:click="$toggle('eslesmeyenPanelAcik')"
                            style="display:flex;align-items:center;gap:.5rem;background:none;border:none;cursor:pointer;padding:0;color:inherit;text-align:left">
                            <span style="font-weight:800;font-size:.88rem;color:var(--mt-uyari, #b45309)">
                                {{ $eslesmeyenPanelAcik ? '▼' : '▶' }} ⚠ Arşivle Eşleşmeyen Ekipmanlar ({{ $this->eslesmeyenEkipmanlar->count() }})
                            </span>
                            <span style="font-size:.74rem;color:rgb(107 114 128)">
                                Bir kez eşleştirdiğinizde Risk Analizi, Günlük Kontrol, Talimat ve Afiş otomatik bağlanır; özel ekipman adı korunur.
                            </span>
                        </button>

                        <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                            <button type="button" wire:click="$toggle('eslesmeyenFiltre')"
                                style="font-size:.74rem;font-weight:700;color:var(--mt-uyari, #b45309);background:#fff;border:1px solid rgb(217 119 6 / .4);border-radius:.45rem;padding:.28rem .65rem;cursor:pointer">
                                {{ $eslesmeyenFiltre ? '✓ Tüm ekipmanları göster' : 'Listede sadece eşleşmeyenleri göster' }}
                            </button>
                            <button type="button" wire:click="$toggle('eslesmeyenPanelAcik')"
                                style="font-size:.74rem;font-weight:700;color:#fff;background:var(--mt-uyari, #b45309);border:none;border-radius:.45rem;padding:.3rem .7rem;cursor:pointer">
                                {{ $eslesmeyenPanelAcik ? 'Paneli gizle' : 'Tek tıkla eşleştir' }}
                            </button>
                        </div>
                    </div>

                    @if ($eslesmeyenPanelAcik)
                        <div style="margin-top:.8rem;padding-top:.75rem;border-top:1px dashed rgb(217 119 6 / .35);display:flex;flex-direction:column;gap:.55rem">
                            @foreach ($this->eslesmeyenEkipmanlar as $eslesmeyen)
                                <div wire:key="eslesmeyen-ekp-{{ $eslesmeyen['id'] }}"
                                    style="display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap;padding:.55rem .7rem;border-radius:.55rem;background:var(--fi-body-bg, #fff);border:1px solid rgb(107 114 128 / .2)">
                                    <div style="min-width:200px;flex:1">
                                        <div style="font-weight:700;font-size:.82rem">{{ $eslesmeyen['ekipman_adi'] }}</div>
                                        <div style="font-size:.7rem;color:rgb(107 114 128)">
                                            @if (filled($eslesmeyen['tip'])) Mevcut tür: {{ $eslesmeyen['tip'] }} @else Katalog türü boş @endif
                                            @if (filled($eslesmeyen['konum'])) · {{ $eslesmeyen['konum'] }} @endif
                                        </div>
                                        @if (! empty($eslesmeyen['oneriler']))
                                            <div style="display:flex;flex-wrap:wrap;gap:.3rem;margin-top:.35rem">
                                                @foreach ($eslesmeyen['oneriler'] as $oneri)
                                                    <button type="button"
                                                        wire:click="kaydiArsivleEsle({{ $eslesmeyen['id'] }}, '{{ addslashes($oneri['tip']) }}')"
                                                        style="font-size:.71rem;font-weight:700;color:rgb(15 118 110);background:rgb(15 118 110 / .08);border:1px solid rgb(15 118 110 / .32);border-radius:.4rem;padding:.2rem .5rem;cursor:pointer">
                                                        ↪ {{ $oneri['tip'] }}
                                                    </button>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                    <div style="min-width:240px">
                                        <select wire:change="kaydiArsivleEsle({{ $eslesmeyen['id'] }}, $event.target.value)" style="{{ $inp }};font-size:.76rem;padding:.38rem .55rem">
                                            <option value="">— Arşivden seçerek eşleştir —</option>
                                            @foreach ($this->arsivTipSecenekleri as $grupAdi => $grupTipleri)
                                                <optgroup label="{{ $grupAdi }}">
                                                    @foreach ($grupTipleri as $tipDeger => $tipEtiket)
                                                        <option value="{{ $tipDeger }}">{{ $tipEtiket }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            {{-- 3. "+ YENİ EKİPMAN EKLE" (2 SÜTUNLU FORM + CANLI QR EMNİYET ETİKETİ ÖNİZLEMESİ) --}}
            <div style="{{ $kart }};border-color:{{ $duzenlenenId ? 'rgb(217 119 6 / .5)' : 'rgb(15 118 110 / .32)' }}">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap">
                    <button type="button" wire:click="$toggle('yeniFormAcik')"
                        style="display:flex;align-items:center;gap:.5rem;background:none;border:none;cursor:pointer;padding:0;color:inherit;text-align:left">
                        <span style="font-weight:800;font-size:.95rem;color:{{ $duzenlenenId ? 'var(--mt-uyari, #b45309)' : 'rgb(15 118 110)' }}">
                            {{ $yeniFormAcik ? '▼' : '▶' }} {{ $duzenlenenId ? '✎ Ekipman Kaydını Düzenle' : '+ Yeni ekipman ekle' }}
                        </span>
                        <span style="font-size:.74rem;color:rgb(107 114 128)">
                            {{ $duzenlenenId ? 'Değişiklikleri kaydedip listeye dönün' : 'EK-III künyesi · Exproof · Kusur · EKİPNET · Canlı QR kartı' }}
                        </span>
                    </button>

                    @if ($yeniFormAcik)
                        <button type="button" wire:click="$toggle('onizlemeAcik')"
                            style="font-size:.76rem;font-weight:700;color:rgb(15 118 110);background:rgb(15 118 110 / .08);border:1px solid rgb(15 118 110 / .28);border-radius:.45rem;padding:.28rem .65rem;cursor:pointer">
                            {{ $onizlemeAcik ? '🪪 Önizlemeyi gizle' : '🪪 Canlı QR kartını göster' }}
                        </button>
                    @endif
                </div>

                @if ($yeniFormAcik)
                    <div class="{{ $onizlemeAcik ? 'me-ekp-split' : '' }}" style="margin-top:.95rem;padding-top:.95rem;border-top:1px solid rgb(107 114 128 / .16)">

                        {{-- SOL SÜTUN: 20 ALANLIK PROFESYONEL FORM --}}
                        <div style="display:flex;flex-direction:column;gap:1rem">

                            {{-- BÖLÜM A: KİMLİK & EK-III SINIFLANDIRMA --}}
                            <div>
                                <div style="font-size:.71rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:rgb(15 118 110);margin-bottom:.55rem">
                                    1 · Kimlik, EK-III Sınıfı & Exproof
                                </div>
                                <div class="me-ekp-grid4">
                                    <div style="grid-column: span 2">
                                        <label style="{{ $lbl }}">Ekipman adı <span style="color:var(--mt-tehlike, #dc2626)">*</span></label>
                                        <input type="text" wire:model.live.debounce.250ms="ekipmanAdi" placeholder="Örn: Dizel Forklift 3 Ton, Hava Tankı 500 Lt" style="{{ $inp }}">
                                    </div>
                                    <div style="grid-column: span 2">
                                        <label style="{{ $lbl }}">EK-III kalemi</label>
                                        <select wire:model.live="ek3Kalemi" style="{{ $inp }}">
                                            @foreach ($ek3Kalemler as $kod => $bilgi)
                                                <option value="{{ $kod }}">{{ $bilgi['etiket'] }}</option>
                                            @endforeach
                                        </select>
                                        <span style="{{ $hint }}">Seçildiğinde yasal standart ve önerilen periyot (6 veya 12 ay) otomatik ayarlanır.</span>
                                    </div>

                                    <div style="grid-column: span 2">
                                        <label style="{{ $lbl }}">Ekipman türü (Katalog)</label>
                                        <input type="text" wire:model.live.debounce.250ms="ekipmanTuru" list="me-ekp-tip-list" placeholder="Örn: Forklift, Tavan Vinci, Kompresör..." style="{{ $inp }}">
                                        <datalist id="me-ekp-tip-list">
                                            @foreach ($this->tipOnerileri as $tipOneri)
                                                <option value="{{ $tipOneri }}"></option>
                                            @endforeach
                                        </datalist>
                                    </div>

                                    @php
                                        $eslesme = $this->arsivEslesme;
                                        $seciliArsivTip = $eslesme['bilgi']['tip'] ?? $ekipmanTuru;
                                    @endphp

                                    <div style="grid-column: span 2">
                                        <label style="{{ $lbl }}">Arşivdeki makineyle eşleştir</label>
                                        <select wire:change="arsivMakinesiEsle($event.target.value)" style="{{ $inp }}">
                                            <option value="">— Arşivden makine seçerek eşleştir —</option>
                                            @foreach ($this->arsivTipSecenekleri as $grupAdi => $grupTipleri)
                                                <optgroup label="{{ $grupAdi }}">
                                                    @foreach ($grupTipleri as $tipDeger => $tipEtiket)
                                                        <option value="{{ $tipDeger }}" {{ $seciliArsivTip === $tipDeger ? 'selected' : '' }}>{{ $tipEtiket }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>
                                        <span style="{{ $hint }}">Yazılan ad arşivde eşleşmezse buradan seçerek risk, talimat, kontrol formu ve afişi bağlayabilirsiniz.</span>
                                    </div>

                                    @if ($eslesme['durum'] === 'eslesti' && $eslesme['bilgi'])
                                        <div style="grid-column: span 4;padding:.55rem .75rem;border-radius:.55rem;background:rgb(21 128 61 / .08);border:1px solid rgb(21 128 61 / .28);display:flex;align-items:center;justify-content:space-between;gap:.6rem;flex-wrap:wrap">
                                            <div style="font-size:.77rem;color:var(--mt-basari, #15803d)">
                                                <strong>✓ Arşivle eşleşti:</strong> {{ $eslesme['bilgi']['tip'] }}
                                                @if ($eslesme['otomatik'])
                                                    <span style="opacity:.8"> (ekipman adından otomatik)</span>
                                                @endif
                                                @if (! empty($eslesme['bilgi']['belgeler']))
                                                    <span style="display:inline-flex;gap:.3rem;margin-left:.4rem;flex-wrap:wrap">
                                                        @foreach ($eslesme['bilgi']['belgeler'] as $belge)
                                                            <span style="font-size:.67rem;font-weight:700;padding:.1rem .4rem;border-radius:999px;background:rgb(21 128 61 / .14)">{{ $belge }}</span>
                                                        @endforeach
                                                    </span>
                                                @endif
                                            </div>
                                            @if ($eslesme['otomatik'])
                                                <button type="button" wire:click="arsivMakinesiEsle('{{ addslashes($eslesme['bilgi']['tip']) }}')"
                                                    style="font-size:.72rem;font-weight:700;color:var(--mt-basari, #15803d);background:#fff;border:1px solid rgb(21 128 61 / .35);border-radius:.4rem;padding:.2rem .55rem;cursor:pointer">
                                                    Türü sabitle
                                                </button>
                                            @endif
                                        </div>
                                    @elseif ($eslesme['durum'] === 'eslesmedi')
                                        <div style="grid-column: span 4;padding:.6rem .75rem;border-radius:.55rem;background:rgb(217 119 6 / .08);border:1px solid rgb(217 119 6 / .35)">
                                            <div style="font-size:.77rem;font-weight:700;color:var(--mt-uyari, #b45309)">
                                                ⚠ Yazılan ekipman arşivdeki bir makineyle doğrudan eşleşmedi.
                                            </div>
                                            @if (! empty($eslesme['oneriler']))
                                                <div style="font-size:.73rem;color:rgb(107 114 128);margin-top:.25rem">
                                                    Yakın arşiv makinelerinden birine tıklayarak hemen eşleştirebilirsiniz:
                                                </div>
                                                <div style="display:flex;flex-wrap:wrap;gap:.35rem;margin-top:.45rem">
                                                    @foreach ($eslesme['oneriler'] as $oneri)
                                                        <button type="button" wire:click="arsivMakinesiEsle('{{ addslashes($oneri['tip']) }}')"
                                                            style="font-size:.73rem;font-weight:700;color:rgb(15 118 110);background:rgb(15 118 110 / .08);border:1px solid rgb(15 118 110 / .32);border-radius:.45rem;padding:.25rem .55rem;cursor:pointer">
                                                            ↪ {{ $oneri['tip'] }}
                                                            @if (! empty($oneri['belgeler']))
                                                                <span style="font-weight:500;opacity:.75">({{ implode(' · ', $oneri['belgeler']) }})</span>
                                                            @endif
                                                        </button>
                                                    @endforeach
                                                </div>
                                            @else
                                                <div style="font-size:.73rem;color:rgb(107 114 128);margin-top:.2rem">
                                                    Yukarıdaki <strong>"Arşivdeki makineyle eşleştir"</strong> listesinden ilgili makineyi seçebilir veya serbest adla kaydedebilirsiniz.
                                                </div>
                                            @endif
                                        </div>
                                    @endif

                                    <div>
                                        <label style="{{ $lbl }}">Exproof mu? (ATEX)</label>
                                        <select wire:model.live="exproof" style="{{ $inp }}">
                                            <option value="">Seçilmedi</option>
                                            <option value="evet">Evet (Patlayıcı ortam)</option>
                                            <option value="hayir">Hayır</option>
                                        </select>
                                    </div>

                                    <div>
                                        <label style="{{ $lbl }}">Exproof etiketi</label>
                                        <input type="text" wire:model.live.debounce.250ms="exproofEtiketi" placeholder="Ex II 2G Ex db IIB T4" style="{{ $inp }}">
                                    </div>
                                </div>
                            </div>

                            {{-- BÖLÜM B: TEKNİK KÜNYE & YERLEŞİM --}}
                            <div style="padding-top:.75rem;border-top:1px dashed rgb(107 114 128 / .22)">
                                <div style="font-size:.71rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:rgb(15 118 110);margin-bottom:.55rem">
                                    2 · Teknik Künye, Kapasite & Yerleşim
                                </div>
                                <div class="me-ekp-grid4">
                                    <div>
                                        <label style="{{ $lbl }}">Markası</label>
                                        <input type="text" wire:model.live.debounce.250ms="marka" placeholder="Linde, Atlas Copco..." style="{{ $inp }}">
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">Modeli</label>
                                        <input type="text" wire:model.live.debounce.250ms="model" placeholder="H30D, GX7..." style="{{ $inp }}">
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">Seri no / Plaka</label>
                                        <input type="text" wire:model.live.debounce.250ms="seriNo" placeholder="FRK-2024-001" style="{{ $inp }}">
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">İmalat yılı</label>
                                        <input type="number" wire:model.live.debounce.250ms="uretimYili" min="1950" max="2035" placeholder="2024" style="{{ $inp }}">
                                    </div>

                                    <div>
                                        <label style="{{ $lbl }}">Bölüm</label>
                                        <input type="text" wire:model.live.debounce.250ms="bolum" list="me-ekp-bolum-list" placeholder="Üretim, Depo, Kazan..." style="{{ $inp }}">
                                        <datalist id="me-ekp-bolum-list">
                                            @foreach ($this->mevcutBolumler as $b)
                                                <option value="{{ $b }}"></option>
                                            @endforeach
                                        </datalist>
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">Lokasyon</label>
                                        <input type="text" wire:model.live.debounce.250ms="lokasyon" placeholder="Hat 2, Kuzey Hol..." style="{{ $inp }}">
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">Azami / işletme basıncı</label>
                                        <input type="text" wire:model.live.debounce.250ms="azamiBasinc" placeholder="10 bar" style="{{ $inp }}">
                                        <span style="{{ $hint }}">EK-III/2.1.4 (Basınçlı kaplar)</span>
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">Kaldırma / işletme kapasitesi</label>
                                        <input type="text" wire:model.live.debounce.250ms="kapasiteDegeri" placeholder="3000 kg / 500 Lt" style="{{ $inp }}">
                                        <span style="{{ $hint }}">EK-III/2.2.5 (Kaldırma-iletme)</span>
                                    </div>
                                </div>
                            </div>

                            {{-- BÖLÜM C: PERİYODİK MUAYENE, KUSUR & EKİPNET --}}
                            <div style="padding-top:.75rem;border-top:1px dashed rgb(107 114 128 / .22)">
                                <div style="font-size:.71rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:rgb(15 118 110);margin-bottom:.55rem">
                                    3 · Periyodik Muayene, Kusur & EKİPNET Kaydı
                                </div>
                                <div class="me-ekp-grid4">
                                    <div>
                                        <label style="{{ $lbl }}">Son periyodik muayene</label>
                                        <input type="date" wire:model.live="sonMuayeneTarihi" style="{{ $inp }}">
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">Muayene periyodu (ay)</label>
                                        <input type="number" wire:model.live.debounce.400ms="muayenePeriyoduAy" min="1" max="120" style="{{ $inp }}">
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">Son kontrolün sonucu</label>
                                        <select wire:model.live="sonuc" style="{{ $inp }}">
                                            <option value="bekliyor">Belirtilmedi / Bekliyor</option>
                                            <option value="uygun">Uygun (kullanılabilir)</option>
                                            <option value="sartli">Şartlı / kısmi uygun</option>
                                            <option value="uygun_degil">Uygun değil (KULLANILAMAZ)</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">Kusur derecesi</label>
                                        <select wire:model.live="kusurDerecesi" style="{{ $inp }}">
                                            @foreach (\App\Support\EkipmanEk3Meta::kusurSecenekleri() as $k => $v)
                                                <option value="{{ $k }}">{{ $v }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div>
                                        <label style="{{ $lbl }}">Kusur giderildi (tarih)</label>
                                        <input type="date" wire:model.live="kusurGiderildi" style="{{ $inp }}">
                                        <span style="{{ $hint }}">EK-III/1.9.1 kusur kapatma tarihi</span>
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">Kontrolü yapan yetkili / kuruluş</label>
                                        <input type="text" wire:model.live.debounce.250ms="muayeneYapan" placeholder="TÜRKAK Akredite Muayene..." style="{{ $inp }}">
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">EKİPNET kayıt no</label>
                                        <input type="text" wire:model.live.debounce.250ms="ekipnetNo" placeholder="K19004521" style="{{ $inp }}">
                                        @if (filled($ekipnetNo))
                                            @if (\App\Support\EkipmanPasaportUretici::ekipnetNoGecerliMi($ekipnetNo))
                                                <span style="display:block;font-size:.69rem;color:var(--mt-basari, #15803d);font-weight:700;margin-top:.2rem">✓ Geçerli EKİPNET formatı (Yön. m.7/5-6)</span>
                                            @else
                                                <span style="display:block;font-size:.69rem;color:var(--mt-uyari, #b45309);margin-top:.2rem">Örnek biçim: K19004521 veya EKP-202601</span>
                                            @endif
                                        @else
                                            <span style="{{ $hint }}">İş Ekipmanları Yön. m.7/5-6</span>
                                        @endif
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">TÜRKAK Akreditasyon No</label>
                                        <input type="text" wire:model.live.debounce.250ms="akreditasyonNo" placeholder="AB-0123-M" style="{{ $inp }};font-family:ui-monospace,monospace">
                                        <span style="{{ $hint }}">Muayene kuruluşu akreditasyon no</span>
                                    </div>
                                    @if ($ek3Kalemi === 'T3_YANGIN_TESISATI')
                                        <div>
                                            <label style="{{ $lbl }}">YSC Son Dolum (4 yıl)</label>
                                            <input type="date" wire:model.live="yscSonDolum" style="{{ $inp }}">
                                            <span style="{{ $hint }}">TS ISO 11602-2 · 4 yılda tekrar dolum</span>
                                        </div>
                                        <div>
                                            <label style="{{ $lbl }}">YSC Hidrostatik Test (10 yıl)</label>
                                            <input type="date" wire:model.live="yscSonHidrostatik" style="{{ $inp }}">
                                            <span style="{{ $hint }}">10 yılda hidrostatik basınç testi</span>
                                        </div>
                                    @endif
                                    <div>
                                        <label style="{{ $lbl }}">Özel not (opsiyonel)</label>
                                        <input type="text" wire:model.live.debounce.250ms="serbestNot" placeholder="Bakım/emniyet notu..." style="{{ $inp }}">
                                    </div>
                                </div>
                            </div>

                            {{-- BÖLÜM D: LOTO / ENERJİ İZOLASYONU & YETKİLİ PERSONEL --}}
                            <div style="padding-top:.75rem;border-top:1px dashed rgb(107 114 128 / .22)">
                                <div style="font-size:.71rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:rgb(180 83 9);margin-bottom:.55rem">
                                    4 · LOTO / Enerji İzolasyonu & Yetkili Personel (Makine Güvenlik Kartı)
                                </div>
                                <div class="me-ekp-grid4">
                                    <div>
                                        <label style="{{ $lbl }}">Enerji kaynakları</label>
                                        <input type="text" wire:model.live.debounce.250ms="enerjiKaynaklari" placeholder="380V Elektrik + 6 bar Pnömatik..." style="{{ $inp }}">
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">İzolasyon / şalter noktası</label>
                                        <input type="text" wire:model.live.debounce.250ms="izolasyonNoktasi" placeholder="Pano P-04 Ana Şalter + Hava Vanası" style="{{ $inp }}">
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">Acil durdurma (E-Stop) konumu</label>
                                        <input type="text" wire:model.live.debounce.250ms="acilDurdurma" placeholder="Ön kumanda paneli + sol yan kolon" style="{{ $inp }}">
                                    </div>
                                    <div>
                                        <label style="{{ $lbl }}">Yetkili operatörler</label>
                                        <input type="text" wire:model.live.debounce.250ms="yetkiliOperatorler" placeholder="A. Yılmaz, M. Demir (Belgeli)" style="{{ $inp }}">
                                    </div>
                                    <div style="grid-column: span 2">
                                        <label style="{{ $lbl }}">Yetkili bakım / LOTO sorumlusu</label>
                                        <input type="text" wire:model.live.debounce.250ms="yetkiliBakim" placeholder="Teknik Bakım Ekibi / Elektrik Birimi" style="{{ $inp }}">
                                    </div>
                                </div>
                            </div>

                            {{-- KAYDET BUTONLARI --}}
                            <div style="display:flex;align-items:center;gap:.55rem;flex-wrap:wrap;padding-top:.4rem">
                                <x-filament::button size="sm" color="success" icon="heroicon-o-check" wire:click="kaydet(false)">
                                    {{ $duzenlenenId ? 'Değişiklikleri Kaydet' : 'Kaydet' }}
                                </x-filament::button>
                                @if (! $duzenlenenId)
                                    <x-filament::button size="sm" color="primary" outlined icon="heroicon-o-plus" wire:click="kaydet(true)">
                                        Kaydet ve yenisini aç
                                    </x-filament::button>
                                @endif
                                <x-filament::button size="sm" color="gray" outlined wire:click="formTemizle">
                                    {{ $duzenlenenId ? 'Düzenlemeyi İptal Et' : 'Temizle' }}
                                </x-filament::button>
                            </div>
                        </div>

                        {{-- SAĞ SÜTUN: CANLI QR EMNİYET ETİKETİ ÖNİZLEMESİ --}}
                        @if ($onizlemeAcik)
                            <div style="border:2px solid {{ $durumTema['border'] }};border-radius:.9rem;overflow:hidden;background:var(--fi-body-bg, transparent);box-shadow:0 6px 20px rgb(0 0 0 / .06)">
                                {{-- ÜST DURUM BANDI --}}
                                <div style="background:{{ $durumTema['bg'] }};color:#fff;padding:.65rem .9rem;display:flex;justify-content:space-between;align-items:center;gap:.5rem">
                                    <div>
                                        <div style="font-size:.64rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;opacity:.9">MEHSE · QR EMNİYET PASAPORTU</div>
                                        <div style="font-size:.92rem;font-weight:800;margin-top:.1rem">{{ $durumOnizleme['etiket'] }}</div>
                                    </div>
                                    @if ($exproof === 'evet')
                                        <span style="background:var(--mt-uyari-parlak, #facc15);color:var(--mt-metin-koyu, #1e293b);font-size:.68rem;font-weight:900;padding:.2rem .45rem;border-radius:.35rem;letter-spacing:.03em">⚡ EXPROOF</span>
                                    @endif
                                </div>

                                {{-- ETİKET GÖVDESİ --}}
                                <div style="padding:.9rem;display:flex;flex-direction:column;gap:.65rem">
                                    <div>
                                        <div style="font-size:.68rem;color:rgb(107 114 128);font-weight:700;text-transform:uppercase">{{ $firma->unvan }}</div>
                                        <div style="font-size:1.05rem;font-weight:800;margin-top:.12rem;line-height:1.25">
                                            {{ trim($ekipmanAdi) !== '' ? $ekipmanAdi : 'Ekipman Adı Önizleme' }}
                                        </div>
                                        <div style="font-size:.73rem;color:rgb(15 118 110);font-weight:700;margin-top:.15rem">
                                            {{ $ek3Kalemler[$ek3Kalemi]['kisa'] ?? 'EK-III' }}
                                            @if (filled($ekipmanTuru)) · {{ $ekipmanTuru }} @endif
                                        </div>
                                    </div>

                                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.45rem;font-size:.74rem;padding:.55rem .65rem;border-radius:.55rem;background:{{ $durumTema['soft'] }};border:1px solid {{ $durumTema['border'] }}">
                                        <div>
                                            <div style="font-size:.64rem;color:rgb(107 114 128);font-weight:700">MARKA / MODEL</div>
                                            <div style="font-weight:700">{{ collect([$marka, $model])->filter()->implode(' / ') ?: '—' }}</div>
                                        </div>
                                        <div>
                                            <div style="font-size:.64rem;color:rgb(107 114 128);font-weight:700">SERİ NO</div>
                                            <div style="font-weight:700;font-family:ui-monospace,monospace">{{ $seriNo ?: '—' }}</div>
                                        </div>
                                        <div>
                                            <div style="font-size:.64rem;color:rgb(107 114 128);font-weight:700">BÖLÜM / LOKASYON</div>
                                            <div style="font-weight:700">{{ collect([$bolum, $lokasyon])->filter()->implode(' · ') ?: '—' }}</div>
                                        </div>
                                        <div>
                                            <div style="font-size:.64rem;color:rgb(107 114 128);font-weight:700">BASINÇ / KAPASİTE</div>
                                            <div style="font-weight:700">{{ collect([$azamiBasinc, $kapasiteDegeri])->filter()->implode(' · ') ?: '—' }}</div>
                                        </div>
                                    </div>

                                    <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;padding-top:.35rem;border-top:1px dashed rgb(107 114 128 / .25)">
                                        <div style="font-size:.73rem;line-height:1.5">
                                            <div><span style="color:rgb(107 114 128)">Son Muayene:</span> <strong>{{ $sonMuayeneTarihi ? \Carbon\Carbon::parse($sonMuayeneTarihi)->format('d.m.Y') : '—' }}</strong></div>
                                            <div><span style="color:rgb(107 114 128)">Sonraki Vize:</span> <strong style="color:{{ $durumTema['text'] }}">{{ $this->onizlemeSonrakiVize ?? '—' }}</strong> <span style="font-size:.68rem;color:rgb(107 114 128)">({{ $muayenePeriyoduAy }} ay)</span></div>
                                            <div><span style="color:rgb(107 114 128)">EKİPNET No:</span> <strong style="font-family:ui-monospace,monospace">{{ $ekipnetNo ?: '—' }}</strong></div>
                                            @if ($exproof === 'evet' && filled($exproofEtiketi))
                                                <div style="color:var(--mt-uyari, #a16207);font-weight:700;margin-top:.15rem">{{ $exproofEtiketi }}</div>
                                            @endif
                                        </div>
                                        {{-- QR MİNYATÜR ÇERÇEVESİ --}}
                                        <div style="width:66px;height:66px;flex-shrink:0;border-radius:.45rem;border:1.5px solid rgb(107 114 128 / .35);display:flex;flex-direction:column;align-items:center;justify-content:center;background:rgb(107 114 128 / .06);text-align:center;padding:.2rem">
                                            <svg viewBox="0 0 24 24" width="32" height="32" fill="none" stroke="currentColor" stroke-width="1.8" style="opacity:.8">
                                                <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>
                                                <rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM19 14h2v2h-2zM14 19h2v2h-2zM18 18h3v3h-3z"/>
                                            </svg>
                                            <span style="font-size:.55rem;font-weight:800;letter-spacing:.04em;opacity:.75">QR KART</span>
                                        </div>
                                    </div>

                                    <div style="font-size:.68rem;color:rgb(107 114 128);text-align:center;padding-top:.35rem;border-top:1px solid rgb(107 114 128 / .12)">
                                        {{ $durumOnizleme['aciklama'] }} · Kaydedince A5 QR PDF indirilebilir.
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            {{-- 4. CANLI EKİPMAN LİSTESİ TABLOSU (VEYA BOŞ DURUM) --}}
            <div style="{{ $kart }}">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem;flex-wrap:wrap;gap:.5rem">
                    <div style="font-weight:800;font-size:.92rem">
                        Kayıtlı ekipmanlar
                        <span style="font-size:.78rem;font-weight:600;color:rgb(107 114 128)">
                            ({{ $this->ekipmanlar->count() }} / {{ $ozet['toplam'] }})
                        </span>
                    </div>
                    <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;font-size:.74rem;color:rgb(107 114 128)">
                        <span>Güvenlik Kartı ayarı:</span>
                        <select wire:model.live="kartBoyut" aria-label="Kart boyutu" style="padding:.22rem .45rem;border-radius:.38rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.74rem;font-weight:700">
                            <option value="a4">A4 Dikey</option>
                            <option value="a5">A5 Kompakt</option>
                        </select>
                        <select wire:model.live="kartDil" aria-label="Kart dili" style="padding:.22rem .45rem;border-radius:.38rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.74rem;font-weight:700">
                            <option value="tr">Türkçe (TR)</option>
                            <option value="en">English (EN)</option>
                            <option value="bi">Çift Dilli (TR/EN)</option>
                        </select>
                    </div>
                </div>

                @if (count($seciliIdler) > 0)
                    <div style="display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;padding:.6rem .85rem;margin-bottom:.75rem;border-radius:.6rem;background:rgb(15 118 110 / .08);border:1px solid rgb(15 118 110 / .35)">
                        <span style="font-size:.8rem;font-weight:800;color:rgb(15 118 110)">✓ {{ count($seciliIdler) }} ekipman seçildi</span>
                        <input type="date" wire:model="topluMuayeneTarihi" style="padding:.32rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.78rem">
                        <select wire:model="topluMuayeneSonuc" style="padding:.32rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.78rem">
                            <option value="uygun">Uygun</option>
                            <option value="sartli">Şartlı uygun</option>
                            <option value="uygun_degil">Uygun değil</option>
                        </select>
                        <x-filament::button size="xs" color="success" wire:click="topluMuayeneGir">Toplu Muayene İşle</x-filament::button>
                        <button type="button" wire:click="$set('seciliIdler', [])" style="font-size:.74rem;color:rgb(107 114 128);background:none;border:none;cursor:pointer">Seçimi temizle</button>
                    </div>
                @endif

                @if ($this->ekipmanlar->isEmpty())
                    <div style="border:1.5px dashed rgb(107 114 128 / .3);border-radius:.75rem;padding:2.3rem 1.2rem;text-align:center;color:rgb(107 114 128)">
                        <div style="font-size:.92rem;font-weight:700;margin-bottom:.3rem">
                            {{ $filtreAktif ? 'Seçili filtrelere uyan ekipman bulunamadı.' : 'Bu firmada henüz ekipman kaydı yok.' }}
                        </div>
                        <div style="font-size:.8rem">
                            {{ $filtreAktif ? 'Filtreyi temizleyerek tüm ekipmanları görebilirsiniz.' : 'Yukarıdaki formdan tekil ekleyin veya Excel / Toplu Yapıştır ile envanteri saniyeler içinde aktarın.' }}
                        </div>
                    </div>
                @else
                    <div style="overflow-x:auto">
                        <table style="width:100%;border-collapse:collapse;font-size:.81rem">
                            <thead>
                                <tr style="border-bottom:1.5px solid rgb(107 114 128 / .22);text-align:left;font-size:.72rem;color:rgb(107 114 128);text-transform:uppercase;letter-spacing:.03em">
                                    <th style="padding:.55rem .35rem;width:28px"></th>
                                    <th style="padding:.55rem .5rem">Ekipman & Marka / Model</th>
                                    <th style="padding:.55rem .5rem">EK-III / Tür</th>
                                    <th style="padding:.55rem .5rem">Seri & Konum</th>
                                    <th style="padding:.55rem .5rem">Son / Sonraki Muayene</th>
                                    <th style="padding:.55rem .5rem">Sonuç / Kusur</th>
                                    <th style="padding:.55rem .5rem">Yetkili / EKİPNET</th>
                                    <th style="padding:.55rem .5rem;text-align:right">İşlemler</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->ekipmanlar as $satir)
                                    @php
                                        /** @var \App\Models\IsEkipmani $e */
                                        $e = $satir['model'];
                                        $m = $satir['meta'];
                                        $kullanilamaz = $satir['kullanilamaz'];
                                        $kalan = $satir['kalan_gun'];
                                        $ek3Kisa = $ek3Kalemler[$m['ek3_kalemi'] ?? '']['kisa'] ?? $e->kategoriAdi();
                                    @endphp
                                    <tr style="border-bottom:1px solid rgb(107 114 128 / .14);background:{{ $kullanilamaz ? 'rgb(220 38 38 / .04)' : 'transparent' }}">
                                        <td style="padding:.6rem .35rem;vertical-align:top">
                                            <input type="checkbox" wire:model.live="seciliIdler" value="{{ $e->id }}">
                                        </td>
                                        <td style="padding:.6rem .5rem;vertical-align:top">
                                            <div style="font-weight:800;display:flex;align-items:center;gap:.35rem;flex-wrap:wrap">
                                                <span>{{ $e->ekipman_adi }}</span>
                                                @if (($m['exproof'] ?? '') === 'evet')
                                                    <span title="{{ $m['exproof_etiketi'] ?: 'Exproof ekipman' }}"
                                                        style="font-size:.66rem;font-weight:800;padding:.08rem .38rem;border-radius:.3rem;background:rgb(234 179 8 / .2);color:var(--mt-uyari, #a16207)">
                                                        ⚡ Exproof
                                                    </span>
                                                @endif
                                            </div>
                                            <div style="font-size:.73rem;color:rgb(107 114 128);margin-top:.12rem">
                                                {{ $e->marka_model ?: '—' }}
                                                @if ($e->uretim_yili) · {{ $e->uretim_yili }} @endif
                                                @if ($e->kapasite) · {{ $e->kapasite }} @endif
                                            </div>
                                        </td>

                                        <td style="padding:.6rem .5rem;vertical-align:top">
                                            <span style="display:inline-block;font-size:.71rem;font-weight:700;padding:.14rem .45rem;border-radius:.35rem;background:rgb(15 118 110 / .1);color:rgb(15 118 110)">
                                                {{ $ek3Kisa }}
                                            </span>
                                            @if (filled($e->tip) && $e->tip !== $e->ekipman_adi)
                                                <div style="font-size:.72rem;color:rgb(107 114 128);margin-top:.18rem">{{ $e->tip }}</div>
                                            @endif
                                        </td>

                                        <td style="padding:.6rem .5rem;vertical-align:top">
                                            <div style="font-family:ui-monospace,monospace;font-size:.77rem;font-weight:700">{{ $e->seri_no ?: '—' }}</div>
                                            <div style="font-size:.73rem;color:rgb(107 114 128);margin-top:.12rem">{{ $e->konum ?: '—' }}</div>
                                        </td>

                                        <td style="padding:.6rem .5rem;vertical-align:top;white-space:nowrap">
                                            <div style="font-size:.76rem">
                                                <span style="color:rgb(107 114 128)">Son:</span>
                                                <strong>{{ $e->son_muayene_tarihi?->format('d.m.Y') ?? '—' }}</strong>
                                                <span style="font-size:.7rem;color:rgb(107 114 128)">({{ $e->muayene_periyodu_ay }} ay)</span>
                                            </div>
                                            <div style="font-size:.75rem;margin-top:.15rem">
                                                <span style="color:rgb(107 114 128)">Vize:</span>
                                                @if ($e->sonraki_vize_tarihi)
                                                    <strong>{{ $e->sonraki_vize_tarihi->format('d.m.Y') }}</strong>
                                                    @if ($kalan !== null)
                                                        @php
                                                            $gunRenk = $kalan < 0 ? '#b91c1c' : ($kalan <= 30 ? '#b45309' : '#15803d');
                                                        @endphp
                                                        <span style="font-size:.69rem;font-weight:800;color:{{ $gunRenk }}">
                                                            ({{ $kalan < 0 ? abs($kalan).'g geçti' : $kalan.'g' }})
                                                        </span>
                                                    @endif
                                                @else
                                                    <span style="color:rgb(107 114 128)">—</span>
                                                @endif
                                            </div>
                                        </td>

                                        <td style="padding:.6rem .5rem;vertical-align:top">
                                            @if ($kullanilamaz)
                                                <span style="display:inline-block;font-size:.7rem;font-weight:900;padding:.18rem .5rem;border-radius:.35rem;background:var(--mt-tehlike, #dc2626);color:#fff;letter-spacing:.03em">
                                                    ⛔ KULLANILAMAZ
                                                </span>
                                            @elseif ($e->sonuc === 'sartli')
                                                <span style="display:inline-block;font-size:.71rem;font-weight:800;padding:.16rem .48rem;border-radius:.35rem;background:rgb(217 119 6 / .15);color:var(--mt-uyari, #b45309)">
                                                    ⚠ Şartlı Uygun
                                                </span>
                                            @elseif ($e->sonuc === 'uygun')
                                                <span style="display:inline-block;font-size:.71rem;font-weight:800;padding:.16rem .48rem;border-radius:.35rem;background:rgb(21 128 61 / .14);color:var(--mt-basari, #15803d)">
                                                    ✓ Uygun
                                                </span>
                                            @else
                                                <span style="display:inline-block;font-size:.71rem;font-weight:700;padding:.16rem .48rem;border-radius:.35rem;background:rgb(107 114 128 / .14);color:rgb(107 114 128)">
                                                    Bekliyor
                                                </span>
                                            @endif
                                            @if (filled($m['kusur_derecesi'] ?? null))
                                                <div style="font-size:.7rem;margin-top:.18rem;color:{{ $m['kusur_derecesi'] === 'agir' ? 'var(--mt-tehlike-koyu, #b91c1c)' : 'var(--mt-uyari, #b45309)' }}">
                                                    {{ $m['kusur_derecesi'] === 'agir' ? 'Ağır kusur' : 'Hafif kusur' }}
                                                    @if (filled($m['kusur_giderildi'] ?? null))
                                                        <span style="color:var(--mt-basari, #15803d)">· Giderildi ({{ \Carbon\Carbon::parse($m['kusur_giderildi'])->format('d.m.Y') }})</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>

                                        <td style="padding:.6rem .5rem;vertical-align:top">
                                            <div style="font-size:.76rem">{{ $e->muayene_yapan ?: '—' }}</div>
                                            @php $ekpNo = $m['ekipnet_no'] ?: $e->rapor_no; @endphp
                                            @if (filled($ekpNo))
                                                <div style="font-size:.71rem;font-family:ui-monospace,monospace;color:rgb(15 118 110);margin-top:.12rem">EKİPNET: {{ $ekpNo }}</div>
                                            @endif
                                            @if (filled($m['akreditasyon_no'] ?? null))
                                                <div style="font-size:.69rem;color:rgb(107 114 128)">TÜRKAK: {{ $m['akreditasyon_no'] }}</div>
                                            @endif
                                            @if (filled($m['ysc_son_dolum'] ?? null))
                                                @php $dolumVade = \Carbon\Carbon::parse($m['ysc_son_dolum'])->addYears(4); @endphp
                                                <div style="font-size:.68rem;font-weight:700;color:{{ $dolumVade->isPast() ? 'var(--mt-tehlike-koyu, #b91c1c)' : 'var(--mt-basari, #15803d)' }}">YSC 4y Dolum: {{ $dolumVade->format('d.m.Y') }}</div>
                                            @endif
                                            @if (filled($m['ysc_son_hidrostatik'] ?? null))
                                                @php $hidroVade = \Carbon\Carbon::parse($m['ysc_son_hidrostatik'])->addYears(10); @endphp
                                                <div style="font-size:.68rem;font-weight:700;color:{{ $hidroVade->isPast() ? 'var(--mt-tehlike-koyu, #b91c1c)' : 'var(--mt-basari, #15803d)' }}">YSC 10y Hidro: {{ $hidroVade->format('d.m.Y') }}</div>
                                            @endif
                                        </td>

                                        <td style="padding:.6rem .5rem;vertical-align:top;text-align:right;white-space:nowrap">
                                            <button type="button" wire:click="guvenlikKartiIndir({{ $e->id }}, 'pdf')" title="Tek sayfa birleşik Makine Güvenlik Kartı (ISO 7010 + Vize + LOTO + QR)"
                                                style="font-size:.73rem;font-weight:700;padding:.24rem .5rem;border-radius:.4rem;border:1px solid rgb(29 78 216 / .35);background:rgb(29 78 216 / .09);color:rgb(29 78 216);cursor:pointer">
                                                🛡 Kart PDF
                                            </button>
                                            <button type="button" wire:click="guvenlikKartiIndir({{ $e->id }}, 'png')" title="WhatsApp paylaşımı için PNG indir"
                                                style="font-size:.73rem;font-weight:700;padding:.24rem .48rem;border-radius:.4rem;border:1px solid rgb(21 128 61 / .35);background:rgb(21 128 61 / .08);color:rgb(21 128 61);cursor:pointer;margin-left:.2rem">
                                                📱 PNG
                                            </button>
                                            <button type="button" wire:click="qrPasaportIndir({{ $e->id }})" title="Klasik A5 QR Emniyet Pasaportu"
                                                style="font-size:.73rem;font-weight:700;padding:.24rem .5rem;border-radius:.4rem;border:1px solid rgb(15 118 110 / .35);background:rgb(15 118 110 / .08);color:rgb(15 118 110);cursor:pointer;margin-left:.2rem">
                                                🪪 QR PDF
                                            </button>
                                            <button type="button" wire:click="duzenle({{ $e->id }})"
                                                style="font-size:.73rem;font-weight:700;padding:.24rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;color:inherit;cursor:pointer;margin-left:.2rem">
                                                Düzenle
                                            </button>
                                            <button type="button" wire:click="sil({{ $e->id }})" wire:confirm="Bu ekipman ve muayene geçmişi silinsin mi?"
                                                style="font-size:.73rem;font-weight:700;padding:.24rem .5rem;border-radius:.4rem;border:1px solid rgb(220 38 38 / .32);background:transparent;color:var(--mt-tehlike-koyu, #b91c1c);cursor:pointer;margin-left:.2rem">
                                                Sil
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </div>
</x-filament-panels::page>
