@php
    $firma = $this->firma;
    $o = $this->ozet;
    $sgk = $o['sgk'];
    $tl = fn ($v) => \App\Support\KazaMaliyetiHesapMotoru::tl((float) $v);
    $alan = 'width:100%;padding:.45rem .65rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $lb = 'display:block;font-size:.73rem;font-weight:600;color:rgb(107 114 128);margin-bottom:.2rem';
    $dogPay = $o['genel_toplam_tl'] > 0 ? max(8, min(92, (float) $o['dogrudan_pay_yuzde'])) : 30;
    $dolPay = round(100 - $dogPay, 1);
@endphp

<x-filament-panels::page>
    <div style="font-size:.84rem;color:rgb(107 114 128);margin-top:-.7rem">
        5510 m.18 SGK ücret farkı, 13 Doğrudan + 13 Dolaylı maliyet kalemi, Buzdağı çarpanı, Eşdeğer Satış Cirosu ve Önleme Yatırımı ROI analizi.
    </div>

    {{-- ÜST BAR: FİRMA SEÇİMİ + KAZA RAPORUNDAN ÇEK + ÖRNEK SENARYOLAR + ÇIKTILAR --}}
    <x-filament::section icon="heroicon-o-building-office-2" icon-color="danger">
        <x-slot name="heading">İşyeri &amp; Kaza Bağlantısı</x-slot>
        <x-slot name="afterHeader">
            <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                @if ($firma)
                    @unless ($this->hekimMi())
                        <x-filament::button size="xs" color="gray" icon="heroicon-o-plus" wire:click="yeniAnalizHazirla">Yeni Analiz</x-filament::button>
                        <x-filament::button size="xs" color="primary" icon="heroicon-o-check" wire:click="kaydet">Kaydet</x-filament::button>
                    @endunless
                    <x-filament::button size="xs" color="danger" icon="heroicon-o-document-arrow-down" wire:click="pdfIndir">PDF</x-filament::button>
                    <x-filament::button size="xs" color="info" icon="heroicon-o-document-text" wire:click="wordIndir">Word</x-filament::button>
                    <x-filament::button size="xs" color="success" icon="heroicon-o-table-cells" wire:click="excelIndir">Excel</x-filament::button>
                @endif
            </div>
        </x-slot>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.65rem;align-items:end">
            <div>
                <label style="{{ $lb }}">İşyeri</label>
                <select wire:model.live="firmaId" style="{{ $alan }}">
                    <option value="">— İşyeri seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            @if ($firma)
                <div>
                    <label style="{{ $lb }}">Kayıtlı Kaza İnceleme Raporundan Çek</label>
                    <select wire:change="kazaRaporundanCek($event.target.value)" style="{{ $alan }}">
                        <option value="">— Kaza raporu seç (isteğe bağlı) —</option>
                        @foreach ($this->kazaRaporlari as $kr)
                            <option value="{{ $kr->id }}" @selected($this->isKazasiRaporuId === $kr->id)>
                                {{ $kr->belge_no }} · {{ $kr->kaza_tarihi?->format('d.m.Y') }} · {{ $kr->kazazede_ad_soyad ?: 'İsimsiz' }} ({{ (int) $kr->kayip_gun_sayisi }} gün)
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="{{ $lb }}">Analiz Başlığı</label>
                    <input type="text" wire:model="baslik" placeholder="Örn: Pres Makinesi Sıkışma Maliyet Analizi" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Kaza Tarihi</label>
                    <input type="date" wire:model="kazaTarihi" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Kazazede Adı Soyadı</label>
                    <input type="text" wire:model="kazazedeAdSoyad" placeholder="İsteğe bağlı" style="{{ $alan }}">
                </div>
            @endif
        </div>

        @if ($firma && ! $this->hekimMi())
            <div style="margin-top:.65rem;display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;font-size:.75rem">
                <span style="font-weight:700;color:rgb(107 114 128)">Örnekle Dene:</span>
                <x-filament::button size="xs" color="gray" wire:click="ornekYukle('hafif_kesik')">Hafif Kesik (5 gün ayakta)</x-filament::button>
                <x-filament::button size="xs" color="warning" wire:click="ornekYukle('makine_sikisma')">Makine Sıkışması (30 gün yatarak)</x-filament::button>
                <x-filament::button size="xs" color="danger" wire:click="ornekYukle('yuksekten_dusme')">Yüksekten Düşme (90 gün yatarak)</x-filament::button>
                <span style="margin-left:auto">
                    <x-filament::button size="xs" color="info" icon="heroicon-o-sparkles" wire:click="buzdagiTahminEt">Sektör Ortalamasıyla (1:4 Buzdağı) Tahmin Et</x-filament::button>
                </span>
            </div>
        @endif
    </x-filament::section>

    @if ($firma)
        {{-- CANLI BUZDAĞI KPI & GÖRSEL DİYAGRAM --}}
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:.65rem">
            <div style="border:1px solid rgb(220 38 38 / .35);border-top:4px solid #dc2626;border-radius:.75rem;padding:.75rem .9rem;background:rgb(254 242 242 / .55)">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;color:#991b1b">Genel Toplam Kaza Maliyeti</div>
                <div style="font-size:1.35rem;font-weight:800;color:#7f1d1d;margin-top:.2rem">{{ $tl($o['genel_toplam_tl']) }}</div>
                <div style="font-size:.73rem;color:#991b1b;margin-top:.2rem">Doğrudan: {{ $tl($o['dogrudan_toplam_tl']) }} · Dolaylı: {{ $tl($o['dolayli_toplam_tl']) }}</div>
            </div>

            <div style="border:1px solid rgb(29 78 216 / .35);border-top:4px solid #1d4ed8;border-radius:.75rem;padding:.75rem .9rem;background:rgb(239 246 255 / .65)">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;color:#1e3a8a">Buzdağı Çarpanı (Dolaylı / Doğrudan)</div>
                <div style="font-size:1.35rem;font-weight:800;color:#1e40af;margin-top:.2rem">{{ number_format($o['buzdagi_carpani'], 2, ',', '.') }}×</div>
                <div style="font-size:.73rem;color:#1e3a8a;margin-top:.2rem">Üst: %{{ number_format($o['dogrudan_pay_yuzde'], 1, ',', '.') }} · Alt: %{{ number_format($o['dolayli_pay_yuzde'], 1, ',', '.') }} · {{ number_format($o['toplam_kayip_saat'], 1, ',', '.') }} sa</div>
            </div>

            <div style="border:1px solid rgb(217 119 6 / .35);border-top:4px solid #d97706;border-radius:.75rem;padding:.75rem .9rem;background:rgb(255 251 235 / .7)">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;color:#92400e">Eşdeğer Satış Cirosu</div>
                <div style="font-size:1.35rem;font-weight:800;color:#78350f;margin-top:.2rem">{{ $tl($o['esdeger_ciro_tl']) }}</div>
                <div style="font-size:.73rem;color:#92400e;margin-top:.2rem">%{{ number_format($o['net_kar_marji_yuzde'], 1, ',', '.') }} net kâr marjı ile gereken ek satış</div>
            </div>

            <div style="border:1px solid rgb(15 118 110 / .35);border-top:4px solid #0f766e;border-radius:.75rem;padding:.75rem .9rem;background:rgb(240 253 250 / .75)">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;color:#0f766e">Önleme Yatırımı ROI Çarpanı</div>
                <div style="font-size:1.35rem;font-weight:800;color:#115e59;margin-top:.2rem">
                    {{ $o['onleme_roi_carpani'] !== null ? number_format($o['onleme_roi_carpani'], 2, ',', '.').'×' : '—' }}
                </div>
                <div style="font-size:.73rem;color:#0f766e;margin-top:.2rem">
                    {{ $o['onleme_roi_carpani'] !== null ? 'Kaza maliyeti önleme yatırımının '.number_format($o['onleme_roi_carpani'], 2, ',', '.').' katı' : 'Önleme yatırımı tutarını girin' }}
                </div>
            </div>
        </div>

        {{-- BUZDAĞI GÖRSEL ÖZETİ & YÖNETİCİ YORUMU --}}
        <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.75rem;padding:.85rem 1rem;display:grid;grid-template-columns:minmax(220px,260px) 1fr;gap:1rem;align-items:center">
            <div style="text-align:center">
                <svg viewBox="0 0 240 155" style="width:100%;max-width:240px;height:auto">
                    <rect x="0" y="0" width="240" height="58" fill="#eff6ff" rx="8" />
                    <rect x="0" y="58" width="240" height="97" fill="#0c4a6e" rx="8" />
                    <line x1="0" y1="58" x2="240" y2="58" stroke="#38bdf8" stroke-width="2.5" stroke-dasharray="5,3" />
                    <polygon points="120,10 156,58 84,58" fill="#ef4444" stroke="#991b1b" stroke-width="1.5" />
                    <polygon points="84,58 156,58 188,108 154,146 86,146 52,108" fill="#3b82f6" fill-opacity="0.88" stroke="#bfdbfe" stroke-width="1.5" />
                    <text x="120" y="45" text-anchor="middle" fill="#ffffff" font-size="11" font-weight="bold">%{{ number_format($o['dogrudan_pay_yuzde'], 1, ',', '.') }}</text>
                    <text x="120" y="102" text-anchor="middle" fill="#ffffff" font-size="14" font-weight="bold">%{{ number_format($o['dolayli_pay_yuzde'], 1, ',', '.') }}</text>
                    <text x="120" y="122" text-anchor="middle" fill="#e0f2fe" font-size="9">Görünmeyen Dolaylı Maliyet</text>
                    <text x="10" y="20" fill="#991b1b" font-size="8.5" font-weight="bold">Görünen (Doğrudan)</text>
                    <text x="10" y="146" fill="#bae6fd" font-size="8.5" font-weight="bold">Buzdağı Altı · {{ number_format($o['buzdagi_carpani'], 2, ',', '.') }}×</text>
                </svg>
            </div>
            <div>
                <div style="font-weight:700;font-size:.92rem;margin-bottom:.3rem">🧊 Yönetici Karar Özeti</div>
                <p style="font-size:.82rem;margin:0 0 .55rem;line-height:1.5">{{ $o['yorum'] }}</p>
                <div style="display:flex;height:14px;border-radius:9999px;overflow:hidden;border:1px solid rgb(107 114 128 / .25)">
                    <div style="width:{{ $dogPay }}%;background:#ef4444" title="Doğrudan %{{ $o['dogrudan_pay_yuzde'] }}"></div>
                    <div style="width:{{ $dolPay }}%;background:#2563eb" title="Dolaylı %{{ $o['dolayli_pay_yuzde'] }}"></div>
                </div>
                @if (! empty($o['en_yuksek_kalemler']))
                    <div style="margin-top:.55rem;display:flex;gap:.35rem;flex-wrap:wrap;font-size:.73rem">
                        <span style="font-weight:700;color:rgb(107 114 128)">En Büyük Kalemler:</span>
                        @foreach ($o['en_yuksek_kalemler'] as $top)
                            <span style="padding:.12rem .45rem;border-radius:9999px;background:{{ $top['tur'] === 'Doğrudan' ? 'rgb(239 68 68 / .12)' : 'rgb(37 99 235 / .12)' }};color:{{ $top['tur'] === 'Doğrudan' ? '#991b1b' : '#1e40af' }};font-weight:600">
                                {{ \Illuminate\Support\Str::limit($top['ad'], 28) }}: {{ $tl($top['tutar']) }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- 5510 m.18 SGK + SAATLİK ÜCRETLER + KÂR MARJI & ROI GİRDİLERİ --}}
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:.75rem">
            <x-filament::section icon="heroicon-o-shield-check" icon-color="warning">
                <x-slot name="heading">5510 m.18 SGK Geçici İş Göremezlik Ücret Farkı</x-slot>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:.55rem">
                    <div style="grid-column:1/-1">
                        <label style="{{ $lb }}">Tedavi Tipi</label>
                        <select wire:model.live="tedaviTipi" style="{{ $alan }}">
                            @foreach (\App\Support\KazaMaliyetiHesapMotoru::TEDAVI_TIPLERI as $k => $v)
                                <option value="{{ $k }}">{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label style="{{ $lb }}">İstirahat / Rapor Günü</label>
                        <input type="number" min="0" step="1" wire:model.live.debounce.300ms="istirahatGunu" style="{{ $alan }}">
                    </div>
                    <div>
                        <label style="{{ $lb }}">Günlük Brüt Ücret (TL)</label>
                        <input type="number" min="0" step="50" wire:model.live.debounce.300ms="gunlukBrutUcret" style="{{ $alan }}">
                    </div>
                    <div style="grid-column:1/-1">
                        <label style="display:flex;align-items:center;gap:.45rem;font-size:.8rem;font-weight:600">
                            <input type="checkbox" wire:model.live="isverenFarkOduyorMu">
                            İşveren SGK ödeneği ile ücret arasındaki farkı tamamlıyor (Doğrudan kalem #1'e ekle)
                        </label>
                    </div>
                </div>
                <div style="margin-top:.6rem;padding:.5rem .65rem;border-radius:.45rem;background:rgb(254 243 199 / .45);border:1px solid rgb(245 158 11 / .4);font-size:.76rem">
                    {{ $sgk['aciklama'] }}
                </div>
            </x-filament::section>

            <x-filament::section icon="heroicon-o-banknotes" icon-color="info">
                <x-slot name="heading">Saatlik Birim Ücretler, Kâr Marjı &amp; Önleme Yatırımı</x-slot>
                <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.5rem">
                    <div>
                        <label style="{{ $lb }}">Çalışan (TL/sa)</label>
                        <input type="number" min="0" step="10" wire:model.live.debounce.300ms="saatlikUcretCalisan" style="{{ $alan }}">
                    </div>
                    <div>
                        <label style="{{ $lb }}">İGU / İH (TL/sa)</label>
                        <input type="number" min="0" step="25" wire:model.live.debounce.300ms="saatlikUcretIgu" style="{{ $alan }}">
                    </div>
                    <div>
                        <label style="{{ $lb }}">Yönetici (TL/sa)</label>
                        <input type="number" min="0" step="25" wire:model.live.debounce.300ms="saatlikUcretYonetici" style="{{ $alan }}">
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:.5rem;margin-top:.55rem">
                    <div>
                        <label style="{{ $lb }}">Firma Net Kâr Marjı (%)</label>
                        <input type="number" min="0.5" max="100" step="0.5" wire:model.live.debounce.300ms="netKarMarjiYuzde" style="{{ $alan }}">
                    </div>
                    <div>
                        <label style="{{ $lb }}">Önleme İSG Yatırımı (TL)</label>
                        <input type="number" min="0" step="500" wire:model.live.debounce.300ms="onlemeYatirimiTl" placeholder="Örn: 25000" style="{{ $alan }}">
                    </div>
                </div>
                <div style="margin-top:.55rem">
                    <label style="{{ $lb }}">Yönetici Sunum Notu (PDF/Word)</label>
                    <input type="text" wire:model="yoneticiOzeti" placeholder="Örn: Pres ışık perdesi yatırımı 25.000 TL iken kaza maliyeti 8 katını aştı." style="{{ $alan }}">
                </div>
            </x-filament::section>
        </div>

        {{-- 13 DOĞRUDAN + 13 DOLAYLI MALİYET SEKMELERİ --}}
        <x-filament::section>
            <div style="display:flex;gap:.45rem;flex-wrap:wrap;align-items:center;margin-bottom:.75rem">
                <x-filament::button size="sm" :color="$aktifSekme === 'dogrudan' ? 'danger' : 'gray'" wire:click="$set('aktifSekme', 'dogrudan')">
                    13 Doğrudan Maliyet · {{ $tl($o['dogrudan_toplam_tl']) }}
                </x-filament::button>
                <x-filament::button size="sm" :color="$aktifSekme === 'dolayli' ? 'info' : 'gray'" wire:click="$set('aktifSekme', 'dolayli')">
                    13 Dolaylı Maliyet (Saat → TL) · {{ $tl($o['dolayli_toplam_tl']) }}
                </x-filament::button>
                @unless ($this->hekimMi())
                    <x-filament::button size="sm" color="warning" icon="heroicon-o-sparkles" wire:click="buzdagiTahminEt" style="margin-left:auto">
                        1:4 Buzdağı ile Dolaylıları Tahmin Et
                    </x-filament::button>
                @endunless
            </div>

            @if ($aktifSekme === 'dogrudan')
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.8rem">
                        <thead>
                            <tr style="border-bottom:1px solid rgb(107 114 128 / .25);text-align:left">
                                <th style="padding:.4rem;width:2rem">#</th>
                                <th style="padding:.4rem">Doğrudan Maliyet Kalemi (Buzdağı Üstü)</th>
                                <th style="padding:.4rem;width:160px">Tutar (TL)</th>
                                <th style="padding:.4rem;width:220px">Not / Dayanak</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $i = 1; @endphp
                            @foreach ($o['dogrudan_satirlar'] as $kod => $s)
                                <tr wire:key="dog-{{ $kod }}" style="border-bottom:1px solid rgb(107 114 128 / .12);{{ $s['tutar'] > 0 ? 'background:rgb(254 242 242 / .55)' : '' }}">
                                    <td style="padding:.45rem .4rem;font-weight:700">{{ $i++ }}</td>
                                    <td style="padding:.45rem .4rem">
                                        <strong>{{ $s['ad'] }}</strong>
                                        @if ($s['otomatik'])
                                            <span style="margin-left:.3rem;font-size:.68rem;font-weight:700;padding:.05rem .35rem;border-radius:9999px;background:rgb(245 158 11 / .2);color:#92400e">5510 m.18 Otomatik</span>
                                        @endif
                                        <div style="font-size:.73rem;color:rgb(107 114 128)">{{ $s['aciklama'] }}</div>
                                    </td>
                                    <td style="padding:.45rem .4rem">
                                        @if ($s['otomatik'])
                                            <div style="font-weight:800;color:#991b1b;padding:.4rem .55rem;border-radius:.4rem;background:rgb(254 226 226 / .6);text-align:right">{{ $tl($s['tutar']) }}</div>
                                        @else
                                            <input type="number" min="0" step="100" wire:model.live.debounce.300ms="dogrudanKalemler.{{ $kod }}.tutar" style="{{ $alan }};text-align:right">
                                        @endif
                                    </td>
                                    <td style="padding:.45rem .4rem">
                                        <input type="text" wire:model.blur="dogrudanKalemler.{{ $kod }}.not" placeholder="Fatura / tutanak notu" style="{{ $alan }}">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.8rem">
                        <thead>
                            <tr style="border-bottom:1px solid rgb(107 114 128 / .25);text-align:left">
                                <th style="padding:.4rem;width:2rem">#</th>
                                <th style="padding:.4rem">Dolaylı Maliyet Kalemi (Buzdağı Altı)</th>
                                <th style="padding:.4rem;width:135px">Rol</th>
                                <th style="padding:.4rem;width:95px">Saat</th>
                                <th style="padding:.4rem;width:125px">Ek / Direkt TL</th>
                                <th style="padding:.4rem;width:120px;text-align:right">Satır Toplamı</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $i = 1; @endphp
                            @foreach ($o['dolayli_satirlar'] as $kod => $s)
                                <tr wire:key="dol-{{ $kod }}" style="border-bottom:1px solid rgb(107 114 128 / .12);{{ $s['toplam'] > 0 ? 'background:rgb(239 246 255 / .55)' : '' }}">
                                    <td style="padding:.45rem .4rem;font-weight:700">{{ $i++ }}</td>
                                    <td style="padding:.45rem .4rem">
                                        <strong>{{ $s['ad'] }}</strong>
                                        <div style="font-size:.73rem;color:rgb(107 114 128)">{{ $s['aciklama'] }}</div>
                                    </td>
                                    <td style="padding:.45rem .4rem">
                                        <select wire:model.live="dolayliKalemler.{{ $kod }}.rol" style="{{ $alan }}">
                                            @foreach (\App\Support\KazaMaliyetiHesapMotoru::ROL_ETIKETLERI as $rk => $rv)
                                                <option value="{{ $rk }}">{{ $rv }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td style="padding:.45rem .4rem">
                                        @if ($s['rol'] === 'sabit')
                                            <span style="font-size:.75rem;color:rgb(107 114 128)">—</span>
                                        @else
                                            <input type="number" min="0" step="1" wire:model.live.debounce.300ms="dolayliKalemler.{{ $kod }}.saat" style="{{ $alan }};text-align:right">
                                        @endif
                                    </td>
                                    <td style="padding:.45rem .4rem">
                                        <input type="number" min="0" step="100" wire:model.live.debounce.300ms="dolayliKalemler.{{ $kod }}.tutar" style="{{ $alan }};text-align:right">
                                    </td>
                                    <td style="padding:.45rem .4rem;text-align:right;font-weight:800;color:#1e3a8a;white-space:nowrap">
                                        {{ $tl($s['toplam']) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- KAYITLI ANALİZLER GEÇMİŞİ --}}
        <x-filament::section icon="heroicon-o-archive-box" icon-color="gray">
            <x-slot name="heading">Kayıtlı Kaza Maliyet Analizleri ({{ $this->kayitliAnalizler->count() }})</x-slot>
            @if ($this->kayitliAnalizler->isEmpty())
                <div style="font-size:.8rem;color:rgb(107 114 128)">Bu işyeri için henüz kayıtlı kaza maliyet analizi yok. Yukarıdan kalemleri doldurup <strong>Kaydet</strong>'e basın.</div>
            @else
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.8rem">
                        <thead>
                            <tr style="border-bottom:1px solid rgb(107 114 128 / .25);text-align:left">
                                <th style="padding:.45rem">Kod</th>
                                <th style="padding:.45rem">Başlık / Kaza</th>
                                <th style="padding:.45rem;text-align:right">Doğrudan</th>
                                <th style="padding:.45rem;text-align:right">Dolaylı</th>
                                <th style="padding:.45rem;text-align:right">Genel Toplam</th>
                                <th style="padding:.45rem;text-align:center">Buzdağı</th>
                                <th style="padding:.45rem;text-align:right">Eşdeğer Ciro</th>
                                <th style="padding:.45rem;text-align:right">İşlemler</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->kayitliAnalizler as $k)
                                <tr wire:key="km-{{ $k->id }}" style="border-bottom:1px solid rgb(107 114 128 / .12);{{ $this->duzenlenenId === $k->id ? 'background:rgb(240 253 250 / .7)' : '' }}">
                                    <td style="padding:.45rem;font-weight:700;white-space:nowrap">{{ $k->analiz_kodu }}</td>
                                    <td style="padding:.45rem">
                                        <strong>{{ $k->baslik }}</strong>
                                        <div style="font-size:.72rem;color:rgb(107 114 128)">
                                            {{ $k->kaza_tarihi?->format('d.m.Y') ?? '—' }}
                                            @if ($k->kazazede_ad_soyad) · {{ $k->kazazede_ad_soyad }} @endif
                                            @if ($k->isKazasiRaporu) · Rapor: {{ $k->isKazasiRaporu->belge_no }} @endif
                                        </div>
                                    </td>
                                    <td style="padding:.45rem;text-align:right;white-space:nowrap">{{ $tl($k->dogrudan_toplam_tl) }}</td>
                                    <td style="padding:.45rem;text-align:right;white-space:nowrap">{{ $tl($k->dolayli_toplam_tl) }}</td>
                                    <td style="padding:.45rem;text-align:right;font-weight:800;color:#991b1b;white-space:nowrap">{{ $tl($k->genel_toplam_tl) }}</td>
                                    <td style="padding:.45rem;text-align:center;font-weight:700;color:#1e40af">{{ number_format($k->buzdagi_carpani, 2, ',', '.') }}×</td>
                                    <td style="padding:.45rem;text-align:right;white-space:nowrap">{{ $tl($k->esdeger_ciro_tl) }}</td>
                                    <td style="padding:.45rem;text-align:right;white-space:nowrap">
                                        <x-filament::button size="xs" color="gray" wire:click="analizYukle({{ $k->id }})">Aç</x-filament::button>
                                        <x-filament::button size="xs" color="danger" wire:click="pdfIndir({{ $k->id }})">PDF</x-filament::button>
                                        <x-filament::button size="xs" color="info" wire:click="wordIndir({{ $k->id }})">Word</x-filament::button>
                                        <x-filament::button size="xs" color="success" wire:click="excelIndir({{ $k->id }})">Excel</x-filament::button>
                                        @unless ($this->hekimMi())
                                            <x-filament::button size="xs" color="gray" wire:click="analizSil({{ $k->id }})" wire:confirm="{{ $k->analiz_kodu }} silinsin mi?">Sil</x-filament::button>
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
