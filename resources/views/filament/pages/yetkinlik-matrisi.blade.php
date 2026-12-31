@php
    $m = $this->matris;
    $yetkinlikler = \App\Support\YetkinlikMatrisiMotoru::YETKINLIKLER;
    $girdi = 'width:100%;padding:.42rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem';

    $hucreStil = fn (string $durum): string => match ($durum) {
        'gecerli' => 'background:#dcfce7;color:#166534;border:1px solid #86efac',
        'yaklasan' => 'background:#fef3c7;color:#92400e;border:1px solid #fcd34d',
        'dolmus' => 'background:#fee2e2;color:#991b1b;border:1px solid #fca5a5',
        'eksik' => 'background:#fff1f2;color:#be123c;border:1px dashed #fda4af',
        default => 'background:transparent;color:#94a3b8;border:1px solid rgb(107 114 128 / .18)',
    };
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')

    <p class="mehse-bolum-aciklama">
        Tek ekranda <strong>Çalışan × 18 İSG Yetkinliği</strong> matrisini yönetin. Mevcut eğitim, EK-2 muayene (KVKK-güvenli),
        MYK/SRC/Operatörlük, Acil Durum Ekipleri ve KKD zimmet kayıtları otomatik senkronize edilir; hücrelere tıklayarak ek
        yetkinlik tarih ve belge numaralarını kaydedebilirsiniz.
    </p>

    {{-- Firma Seçimi --}}
    <x-filament::section icon="heroicon-o-building-office-2" icon-color="primary">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.85rem;align-items:end">
            <div>
                <label style="font-size:.76rem;font-weight:700;display:block;margin-bottom:.25rem">Firma</label>
                <select wire:model.live="firmaId" style="{{ $girdi }}">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            @if ($m)
                <div style="grid-column:span 2 / span 2;font-size:.8rem;color:rgb(107 114 128);padding-bottom:.35rem">
                    <strong>📜 {{ $m['rg_egitim_ozeti'] }}</strong>
                </div>
            @endif
        </div>
    </x-filament::section>

    @if ($this->firma && $m)
        {{-- 4 KPI Kartı --}}
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:.75rem">
            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.75rem;padding:.85rem">
                <div style="font-size:.73rem;font-weight:700;text-transform:uppercase;color:rgb(107 114 128)">Genel Yetkinlik Uyumu</div>
                <div style="font-size:1.65rem;font-weight:800;color:{{ $m['ozet']['genel_uyum'] >= 80 ? '#047857' : ($m['ozet']['genel_uyum'] >= 50 ? '#b45309' : '#dc2626') }}">%{{ $m['ozet']['genel_uyum'] }}</div>
                <div style="font-size:.72rem;color:rgb(107 114 128)">{{ $m['ozet']['uygun_zorunlu'] }} / {{ $m['ozet']['toplam_zorunlu'] }} zorunlu</div>
            </div>
            <div style="border:1px solid rgb(220 38 38 / .3);border-radius:.75rem;padding:.85rem;background:rgb(220 38 38 / .04)">
                <div style="font-size:.73rem;font-weight:700;text-transform:uppercase;color:#b91c1c">Süresi Dolmuş / Eksik</div>
                <div style="font-size:1.65rem;font-weight:800;color:#b91c1c">{{ $m['ozet']['gecikmis'] + $m['ozet']['eksik'] }}</div>
                <div style="font-size:.72rem;color:#991b1b">{{ $m['ozet']['gecikmis'] }} süresi dolmuş · {{ $m['ozet']['eksik'] }} eksik</div>
            </div>
            <div style="border:1px solid rgb(217 119 6 / .35);border-radius:.75rem;padding:.85rem;background:rgb(245 158 11 / .05)">
                <div style="font-size:.73rem;font-weight:700;text-transform:uppercase;color:#b45309">Yaklaşan (≤30 Gün)</div>
                <div style="font-size:1.65rem;font-weight:800;color:#b45309">{{ $m['ozet']['yaklasan'] }}</div>
                <div style="font-size:.72rem;color:#92400e">90 gün takviminde {{ count($m['yenileme_takvimi']) }} kalem</div>
            </div>
            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.75rem;padding:.85rem">
                <div style="font-size:.73rem;font-weight:700;text-transform:uppercase;color:rgb(107 114 128)">Aktif Çalışan</div>
                <div style="font-size:1.65rem;font-weight:800">{{ $m['calisan_sayisi'] }}</div>
                <div style="font-size:.72rem;color:rgb(107 114 128)">18 İSG yetkinlik sütunu</div>
            </div>
        </div>

        {{-- Canlı Acil Durum Ekip Yeterlilik Doğrulayıcısı --}}
        <x-filament::section icon="heroicon-o-shield-check" icon-color="warning" collapsible>
            <x-slot name="heading">🚨 Canlı Acil Durum Ekip Yeterlilik Doğrulayıcısı (ADHY m.11 &amp; İlkyardım Yön. m.19)</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:.7rem">
                @foreach ($m['ekip_yeterlilik'] as $ek)
                    <div style="border-radius:.65rem;padding:.75rem;border:1px solid {{ $ek['yeterli'] ? '#86efac' : '#fca5a5' }};background:{{ $ek['yeterli'] ? 'rgb(22 163 74 / .06)' : 'rgb(220 38 38 / .06)' }}">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.4rem">
                            <strong style="font-size:.82rem">{{ $ek['ad'] }}</strong>
                            <span style="font-size:.72rem;font-weight:700;padding:.12rem .5rem;border-radius:999px;background:{{ $ek['yeterli'] ? '#dcfce7' : '#fee2e2' }};color:{{ $ek['yeterli'] ? '#166534' : '#991b1b' }}">
                                {{ $ek['yeterli'] ? '✓ Yeterli' : $ek['eksik'].' Eksik' }}
                            </span>
                        </div>
                        <div style="margin-top:.35rem;font-size:.85rem">
                            Mevcut: <strong>{{ $ek['mevcut'] }}</strong> / Gereken: <strong>{{ $ek['gereken'] }}</strong>
                        </div>
                        <div style="margin-top:.2rem;font-size:.71rem;color:rgb(107 114 128)">{{ $ek['kural'] }}</div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        {{-- 16 Hazır Görev Rol Şablonu Toplu Atama --}}
        <x-filament::section icon="heroicon-o-sparkles" icon-color="info" collapsible>
            <x-slot name="heading">⚡ 16 Hazır Görev Rol Şablonu ile Zorunlu Yetkinlik Ata</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:.75rem;align-items:end">
                <div>
                    <label style="font-size:.75rem;font-weight:600;display:block;margin-bottom:.2rem">Görev Rol Şablonu (16 Hazır Rol)</label>
                    <select wire:model="rolKodu" style="{{ $girdi }}">
                        @foreach (\App\Support\YetkinlikMatrisiMotoru::ROL_SABLONLARI as $rk => $rv)
                            <option value="{{ $rk }}">{{ $rv['ad'] }} ({{ count($rv['yetkinlikler']) }} yetkinlik)</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="font-size:.75rem;font-weight:600;display:block;margin-bottom:.2rem">Hedef Çalışan</label>
                    <select wire:model="rolCalisanId" style="{{ $girdi }}">
                        <option value="">Tüm Aktif Çalışanlar ({{ $m['calisan_sayisi'] }})</option>
                        @foreach ($m['satirlar'] as $cs)
                            <option value="{{ $cs['calisan_id'] }}">{{ $cs['ad_soyad'] }} ({{ $cs['gorev'] }})</option>
                        @endforeach
                    </select>
                </div>
                <div style="text-align:right">
                    <x-filament::button size="sm" icon="heroicon-o-bolt" wire:click="rolSablonuUygula">Rol Şablonunu Uygula</x-filament::button>
                </div>
            </div>
        </x-filament::section>

        {{-- Hücre Hızlı Düzenleyici --}}
        @if ($duzenleCalisanId && $duzenleKod)
            @php $dMeta = $yetkinlikler[$duzenleKod]; @endphp
            <x-filament::section icon="heroicon-o-pencil-square" icon-color="primary">
                <x-slot name="heading">Yetkinlik Güncelle — {{ $dMeta['ad'] }}</x-slot>
                <x-slot name="description">{{ $dMeta['dayanak'] }}</x-slot>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:.7rem;align-items:end">
                    <label style="display:flex;align-items:center;gap:.45rem;font-size:.82rem;font-weight:600;cursor:pointer;padding-bottom:.4rem">
                        <input type="checkbox" wire:model="duzenleZorunlu"> Bu çalışan için zorunlu
                    </label>
                    <div><label style="font-size:.74rem;font-weight:600">Tamamlanma Tarihi</label><input type="date" wire:model="duzenleTamamlanma" style="{{ $girdi }}"></div>
                    <div><label style="font-size:.74rem;font-weight:600">Geçerlilik Bitiş (boşsa otomatik)</label><input type="date" wire:model="duzenleBitis" style="{{ $girdi }}"></div>
                    <div><label style="font-size:.74rem;font-weight:600">Belge / Sertifika No</label><input type="text" wire:model="duzenleBelgeNo" style="{{ $girdi }}"></div>
                    <div><label style="font-size:.74rem;font-weight:600">Kurum / Eğitmen</label><input type="text" wire:model="duzenleKurum" style="{{ $girdi }}"></div>
                    <div><label style="font-size:.74rem;font-weight:600">Not</label><input type="text" wire:model="duzenleNot" style="{{ $girdi }}"></div>
                    <div>
                        <label style="font-size:.74rem;font-weight:600">Sertifika / Belge (PDF / Görsel)</label>
                        <input type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" wire:model="duzenleDosya" style="{{ $girdi }}">
                        @if ($duzenleMevcutDosya)
                            <a href="{{ url('/storage/'.$duzenleMevcutDosya) }}" target="_blank" style="display:inline-block;margin-top:.2rem;font-size:.72rem;font-weight:600;color:#2563eb;text-decoration:underline">📎 Yüklü belgeyi aç</a>
                        @endif
                    </div>
                </div>
                <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:.75rem">
                    <x-filament::button size="sm" color="gray" outlined wire:click="hucreKapat">Vazgeç</x-filament::button>
                    <x-filament::button size="sm" color="success" icon="heroicon-o-check" wire:click="hucreKaydet">Kaydet</x-filament::button>
                </div>
            </x-filament::section>
        @endif

        {{-- Sekmeler: Matris | Kronolojik Yenileme Takvimi --}}
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;justify-content:space-between;align-items:center">
            <div style="display:flex;gap:.4rem">
                <x-filament::button size="sm" :color="$sekme === 'matris' ? 'primary' : 'gray'" wire:click="$set('sekme', 'matris')">
                    📋 Yetkinlik Matrisi ({{ count($this->filtrelenmisSatirlar) }})
                </x-filament::button>
                <x-filament::button size="sm" :color="$sekme === 'takvim' ? 'warning' : 'gray'" wire:click="$set('sekme', 'takvim')">
                    🗓️ Yenileme Takvimi ({{ count($m['yenileme_takvimi']) }})
                </x-filament::button>
            </div>

            @if ($sekme === 'matris')
                <div style="display:flex;gap:.45rem;flex-wrap:wrap">
                    <input type="text" wire:model.live.debounce.250ms="arama" placeholder="Çalışan veya görev ara..." style="{{ $girdi }};width:180px">
                    <select wire:model.live="gorevFiltre" style="{{ $girdi }};width:165px">
                        <option value="tumu">Tüm Görevler</option>
                        @foreach ($this->gorevSecenekleri as $gAd)
                            <option value="{{ $gAd }}">{{ $gAd }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="yetkinlikFiltre" style="{{ $girdi }};width:185px">
                        <option value="tumu">Tüm Yetkinlikler (18)</option>
                        @foreach ($yetkinlikler as $yKod => $meta)
                            <option value="{{ $yKod }}">{{ $meta['ad'] }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="durumFiltre" style="{{ $girdi }};width:185px">
                        <option value="tumu">Tüm Çalışanlar</option>
                        <option value="eksik_gecmis">Eksik / Süresi Dolmuş Olanlar</option>
                        <option value="yaklasan">Yaklaşan (≤30 gün)</option>
                    </select>
                </div>
            @endif
        </div>

        @if ($sekme === 'matris')
            @php $gorunenYetkinlikler = $this->gorunenYetkinlikler; @endphp
            <x-filament::section>
                @if (empty($this->filtrelenmisSatirlar))
                    <p style="font-size:.84rem;color:rgb(107 114 128)">Bu filtreye uyan aktif çalışan bulunmuyor.</p>
                @else
                    <div style="overflow-x:auto">
                        <table style="width:100%;border-collapse:collapse;font-size:.73rem;min-width:{{ count($gorunenYetkinlikler) > 3 ? '1280px' : '540px' }}">
                            <thead>
                                <tr style="background:rgb(107 114 128 / .09)">
                                    <th style="text-align:left;padding:.45rem;position:sticky;left:0;background:var(--mt-kart, #fff);z-index:2;min-width:165px">Çalışan</th>
                                    <th style="padding:.45rem;text-align:center">Uyum</th>
                                    @foreach ($gorunenYetkinlikler as $yKod => $meta)
                                        <th style="padding:.35rem .25rem;text-align:center;min-width:68px" title="{{ $meta['ad'] }} — {{ $meta['dayanak'] }}">
                                            {{ $meta['kisa'] }}
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->filtrelenmisSatirlar as $satir)
                                    <tr style="border-top:1px solid rgb(107 114 128 / .16)">
                                        <td style="padding:.42rem .45rem;position:sticky;left:0;background:var(--mt-kart, #fff);z-index:1">
                                            <div style="font-weight:700">{{ $satir['ad_soyad'] }}</div>
                                            <div style="font-size:.68rem;color:rgb(107 114 128)">{{ $satir['gorev'] }}</div>
                                        </td>
                                        <td style="padding:.35rem;text-align:center;font-weight:800;color:{{ $satir['uyum_yuzde'] >= 80 ? '#047857' : ($satir['uyum_yuzde'] >= 50 ? '#b45309' : '#dc2626') }}">
                                            %{{ $satir['uyum_yuzde'] }}
                                        </td>
                                        @foreach (array_keys($gorunenYetkinlikler) as $yKod)
                                            @php
                                                $h = $satir['hucreler'][$yKod];
                                                $ipucuParca = [$yetkinlikler[$yKod]['ad']];
                                                if ($h['bitis_tarihi']) {
                                                    $ipucuParca[] = 'Bitiş: '.$h['bitis_tarihi']->format('d.m.Y');
                                                }
                                                if ($h['kalan_gun'] !== null) {
                                                    $ipucuParca[] = $h['kalan_gun'] < 0 ? (abs($h['kalan_gun']).' gün geçti') : ($h['kalan_gun'].' gün kaldı');
                                                }
                                                $ipucuParca[] = 'Kaynak: '.($h['kaynak'] ?: 'Yok');
                                            @endphp
                                            <td style="padding:.25rem;text-align:center">
                                                <button
                                                    type="button"
                                                    wire:click="hucreAc({{ $satir['calisan_id'] }}, '{{ $yKod }}')"
                                                    title="{{ implode(' · ', $ipucuParca) }}"
                                                    style="width:100%;padding:.22rem .25rem;border-radius:.35rem;font-size:.68rem;font-weight:700;cursor:pointer;white-space:nowrap;{{ $hucreStil($h['durum']) }}"
                                                >
                                                    {{ $h['etiket'] }}@if (! empty($h['dosya_yolu'])) 📎@endif
                                                </button>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        @else
            <x-filament::section icon="heroicon-o-calendar-days" icon-color="warning">
                <x-slot name="heading">Kronolojik Yetkinlik Yenileme Takvimi (Geciken &amp; ≤90 Gün)</x-slot>
                @if (empty($m['yenileme_takvimi']))
                    <p style="font-size:.84rem;color:#047857">✅ 90 gün içinde süresi dolacak veya gecikmiş yetkinlik bulunmuyor.</p>
                @else
                    <div style="overflow-x:auto">
                        <table style="width:100%;border-collapse:collapse;font-size:.8rem">
                            <thead>
                                <tr style="text-align:left;background:rgb(107 114 128 / .08)">
                                    <th style="padding:.45rem">Çalışan</th>
                                    <th style="padding:.45rem">Yetkinlik</th>
                                    <th style="padding:.45rem">Bitiş Tarihi</th>
                                    <th style="padding:.45rem">Kalan / Geciken</th>
                                    <th style="padding:.45rem">Kaynak</th>
                                    <th style="padding:.45rem;text-align:right">İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($m['yenileme_takvimi'] as $y)
                                    <tr style="border-top:1px solid rgb(107 114 128 / .16)">
                                        <td style="padding:.45rem;font-weight:700">{{ $y['ad_soyad'] }}</td>
                                        <td style="padding:.45rem">{{ $y['yetkinlik_adi'] }}</td>
                                        <td style="padding:.45rem">{{ $y['bitis_tarihi']->format('d.m.Y') }}</td>
                                        <td style="padding:.45rem;font-weight:700;color:{{ $y['kalan_gun'] < 0 ? '#dc2626' : ($y['kalan_gun'] <= 30 ? '#b45309' : '#0369a1') }}">
                                            {{ $y['kalan_gun'] < 0 ? abs($y['kalan_gun']).' gün geçti' : $y['kalan_gun'].' gün kaldı' }}
                                        </td>
                                        <td style="padding:.45rem;font-size:.74rem;color:rgb(107 114 128)">{{ $y['kaynak'] ?: '—' }}</td>
                                        <td style="padding:.45rem;text-align:right">
                                            <x-filament::button size="xs" color="gray" wire:click="hucreAc({{ $y['calisan_id'] }}, '{{ $y['yetkinlik_kodu'] }}')">Güncelle</x-filament::button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
