@php
    $renkler = ['bos' => '#374151', 'planlandi' => '#b45309', 'tamamlandi' => '#10b981'];
    $etiketler = ['bos' => 'Boş', 'planlandi' => 'Planlandı', 'tamamlandi' => 'Tamamlandı'];
    $mor = 'rgb(37 99 235)';
    $p = $this->plan;
    $kilit = $this->kilitAyIndeksi;
    $egitimKategorileri = config('isg.yillik_plan.egitim_kategorileri');
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        @switch ($sekme)
            @case('egitim')
                Firmanın yıllık eğitim planı. Ay hücrelerine tıklayarak durumu Boş → Planlandı → Tamamlandı
                arasında değiştirin; o ay planlanan eğitimler Ziyaret Programı'ndaki yapılacaklar listesine gelir.
                @break
            @case('degerlendirme')
                İSG yıllık değerlendirme raporu — 36 çalışma satırı sistemdeki kayıtlardan otomatik dolar; eksikleri tamamlayıp çıktı alın.
                @break
            @default
                Her ayın P (Planlandı) ve G (Gerçekleşti) hücresine tıklayarak işaretleyin; o ay P olan
                maddeler Ziyaret Programı'nda o ayın ziyaret yapılacaklar listesine otomatik gelir.
        @endswitch
    </p>

    @php
        $yillikKriter = match ($sekme) {
            'egitim' => 'yillik_egitim_plani',
            'degerlendirme' => 'yillik_degerlendirme',
            default => 'yillik_calisma_plani',
        };
    @endphp
    @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => $yillikKriter])

    @if ($p && $sekme !== 'calisma')
        @php $oz = $p->gerceklesmeOzeti(); @endphp
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:.75rem">
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:1rem;padding:.8rem 1rem">
                <div style="font-size:.75rem;color:#64748b;font-weight:600">Yıllık Plan Gerçekleşme Oranı</div>
                <div style="font-size:1.6rem;font-weight:800;color:{{ $oz['oran'] === null ? '#64748b' : ($oz['oran'] >= 80 ? '#047857' : ($oz['oran'] >= 50 ? '#b45309' : '#dc2626')) }}">
                    {{ $oz['oran'] === null ? '—' : '%'.$oz['oran'] }}
                </div>
                <div style="font-size:.75rem;color:#64748b">{{ $oz['gerceklesen'] }} G / {{ $oz['planlanan'] }} vadesi gelen faaliyet (çalışma + eğitim)</div>
            </div>
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:1rem;padding:.8rem 1rem">
                <div style="font-size:.75rem;color:#64748b;font-weight:600">Geciken Faaliyet</div>
                <div style="font-size:1.6rem;font-weight:800;color:{{ $oz['geciken'] > 0 ? '#dc2626' : '#047857' }}">{{ $oz['geciken'] }}</div>
                <div style="font-size:.75rem;color:#64748b">P'de kalan, ayı geçmiş hücre (kırmızı nokta ●)</div>
            </div>
        </div>
    @endif

    @if ($p && $kilit > 0 && $kilit < 12)
        <div style="border:1px solid rgb(245 158 11 / .4);background:rgb(245 158 11 / .08);border-radius:.6rem;padding:.6rem .85rem;font-size:.8rem;color:#b45309">
            ⚠ Bu firmanın sözleşme başlangıcı (atanmış uzman tarihi) <strong>{{ \App\Filament\Pages\YillikPlanlar::AYLAR[$kilit] }}</strong> ayı — önceki aylar planda seçilemez ve otomatik doldurulmaz.
        </div>
    @elseif ($p && $kilit >= 12)
        <div style="border:1px solid rgb(239 68 68 / .4);background:rgb(239 68 68 / .08);border-radius:.6rem;padding:.6rem .85rem;font-size:.8rem;color:#b91c1c">
            ⚠ Bu firmanın sözleşme başlangıcı {{ $yil }} yılından sonra — bu yıl için plan ayları seçilemez.
        </div>
    @endif

    {{-- FİRMA & YIL --}}
    <x-filament::section icon="heroicon-o-calendar-days" icon-color="primary">
        <x-slot name="heading">Firma & Yıl</x-slot>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem">
            <div>
                <label class="mehse-etiket">Firma Seçin <span class="mehse-hata">*</span></label>
                <select wire:model.live="firmaId"
                    class="mehse-girdi">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mehse-etiket">Yıl</label>
                <select wire:model.live="yil"
                    class="mehse-girdi">
                    @foreach (range(now()->year - 1, now()->year + 2) as $y)
                        <option value="{{ $y }}">{{ $y }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </x-filament::section>

    @if ($p)
        {{-- Diğer yıllık plan sayfaları (aynı firma + yıl ile) --}}
        <div style="display:flex;gap:.4rem;margin-bottom:1rem;flex-wrap:wrap;font-size:.78rem;color:rgb(107 114 128);align-items:center">
            Aynı firmanın diğer planları:
            @foreach ([
                'calisma' => [\App\Filament\Pages\YillikPlan\YillikCalismaPlani::class, 'Yıllık Çalışma Planı'],
                'egitim' => [\App\Filament\Pages\YillikPlan\YillikEgitimPlani::class, 'Yıllık Eğitim Planı'],
                'degerlendirme' => [\App\Filament\Pages\YillikPlan\YillikDegerlendirmeRaporu::class, 'Yıllık Değerlendirme Raporu'],
            ] as $anahtar => [$sinif, $etiket])
                @continue($anahtar === $sekme)
                <x-filament::link :href="$sinif::getUrl(['firma' => $firmaId, 'yil' => $yil])" size="sm" icon="heroicon-o-arrow-top-right-on-square">
                    {{ $etiket }}
                </x-filament::link>
            @endforeach
        </div>

        @if ($sekme === 'calisma')
            @php
                $analiz = $this->calismaAnalizi;
                $filtreliFaaliyetler = $this->filtreliCalismaFaaliyetleri();
                $buAyIndeks = (int) now()->format('n') - 1;
                $sinirAy = $p->gecikmeAyIndeksi();
                $kurulOnay = $p->kurulOnayOzeti();
                $belgeNo = $p->belgeNo('calisma');
                $belgeHashKisa = strtoupper(substr($p->calismaBelgeHash(), 0, 14));
                $cizgi = 'border:1px solid rgb(148 163 184 / .28)';
                $th = $cizgi.';padding:.4rem .35rem;font-size:.69rem;font-weight:700;text-align:center;background:rgb(241 245 249)';
                $td = $cizgi.';padding:.38rem .45rem;vertical-align:top';
                $pRenk = '#b45309';
                $gRenk = '#15803d';
                $anaKonular = collect($p->faaliyetler ?? [])->pluck('ana_konu')->filter()->unique()->values();
            @endphp

            <style>
                .ycp-card { background: #fff; border: 1px solid rgb(148 163 184 / .28); border-radius: .85rem; padding: .9rem 1.05rem; box-shadow: 0 1px 3px rgb(15 23 42 / .04); }
                .dark .ycp-card { background: rgb(24 24 27 / .88); border-color: rgb(255 255 255 / .1); }
                .ycp-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: .75rem; margin-bottom: .9rem; }
                .ycp-kpi { background: #fff; border: 1px solid rgb(148 163 184 / .26); border-top: 3px solid #2563eb; border-radius: .8rem; padding: .75rem .95rem; }
                .dark .ycp-kpi { background: rgb(24 24 27 / .88); border-color: rgb(255 255 255 / .1); }
                .ycp-sticky-1 { position: sticky; left: 0; z-index: 3; background: #fff; }
                .ycp-sticky-2 { position: sticky; left: 2.2rem; z-index: 3; background: #fff; box-shadow: 3px 0 6px -3px rgb(15 23 42 / .12); }
                .dark .ycp-sticky-1, .dark .ycp-sticky-2 { background: rgb(24 24 27); }
                .ycp-th-sticky { background: rgb(241 245 249) !important; z-index: 5 !important; }
                .dark .ycp-th-sticky { background: rgb(39 39 42) !important; }
                .ycp-bar-col { display: flex; flex-direction: column; align-items: center; gap: .25rem; cursor: pointer; padding: .35rem .2rem; border-radius: .55rem; border: 1px solid transparent; transition: background .15s, border-color .15s; }
                .ycp-bar-col:hover { background: rgb(37 99 235 / .06); }
                .ycp-bar-col.is-active { background: rgb(37 99 235 / .1); border-color: #2563eb; }
                .ycp-pill { display: inline-flex; align-items: center; gap: .3rem; padding: .24rem .62rem; border-radius: 9999px; font-size: .73rem; font-weight: 700; white-space: nowrap; }
                .ycp-mini-btn { padding: .16rem .38rem; border-radius: .35rem; border: 1px solid rgb(100 116 139 / .45); background: #fff; font-size: .64rem; font-weight: 700; cursor: pointer; color: #334155; line-height: 1.2; }
                .dark .ycp-mini-btn { background: rgb(39 39 42); color: #e2e8f0; border-color: rgb(148 163 184 / .35); }
                .ycp-mini-btn:hover { background: rgb(37 99 235 / .1); border-color: #2563eb; color: #1d4ed8; }
                .ycp-table-wrap { max-height: 70vh; overflow: auto; border-radius: .65rem; border: 1px solid rgb(148 163 184 / .3); }
                .ycp-table-wrap thead tr:first-child th { position: sticky; top: 0; z-index: 6; }
                .ycp-table-wrap thead tr:nth-child(2) th { position: sticky; top: 24px; z-index: 6; }
            </style>

            {{-- 1. YALNIZ YILLIK ÇALIŞMA PLANI KPI ŞERİDİ (4 KART) --}}
            <div class="ycp-kpi-grid">
                <div class="ycp-kpi" style="border-top-color:{{ $analiz['oran'] === null ? '#64748b' : ($analiz['oran'] >= 80 ? '#16a34a' : ($analiz['oran'] >= 50 ? '#d97706' : '#dc2626')) }}">
                    <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#64748b">Çalışma Planı Gerçekleşme</div>
                    <div style="display:flex;align-items:baseline;gap:.45rem;margin-top:.2rem">
                        <span style="font-size:1.65rem;font-weight:900;color:{{ $analiz['oran'] === null ? '#64748b' : ($analiz['oran'] >= 80 ? '#15803d' : ($analiz['oran'] >= 50 ? '#b45309' : '#dc2626')) }}">
                            {{ $analiz['oran'] === null ? '—' : '%'.$analiz['oran'] }}
                        </span>
                        <span style="font-size:.73rem;color:#64748b">({{ $analiz['gerceklesen'] }} / {{ $analiz['vadesi_gelen'] }} vadesi gelen)</span>
                    </div>
                    <div style="height:6px;border-radius:9999px;background:rgb(148 163 184 / .25);margin-top:.45rem;overflow:hidden">
                        <div style="height:100%;width:{{ (int) ($analiz['oran'] ?? 0) }}%;background:{{ ($analiz['oran'] ?? 0) >= 80 ? '#16a34a' : (($analiz['oran'] ?? 0) >= 50 ? '#d97706' : '#dc2626') }};border-radius:9999px"></div>
                    </div>
                </div>

                <div class="ycp-kpi" style="border-top-color:#2563eb">
                    <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#64748b">Toplam Planlanan (P)</div>
                    <div style="font-size:1.65rem;font-weight:900;color:#1e3a8a;margin-top:.2rem">{{ $analiz['planlanan_toplam'] }}</div>
                    <div style="font-size:.73rem;color:#64748b">{{ $analiz['satir_sayisi'] }} faaliyet · {{ count($analiz['kategoriler']) }} ana konu</div>
                </div>

                <div class="ycp-kpi" style="border-top-color:#16a34a">
                    <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#64748b">Gerçekleşen (G)</div>
                    <div style="font-size:1.65rem;font-weight:900;color:#15803d;margin-top:.2rem">{{ $analiz['gerceklesen'] }}</div>
                    <div style="font-size:.73rem;color:#64748b">Yıllık genel ilerleme: {{ $analiz['yillik_oran'] !== null ? '%'.$analiz['yillik_oran'] : '—' }}</div>
                </div>

                <div class="ycp-kpi" style="border-top-color:{{ $analiz['geciken'] > 0 ? '#dc2626' : '#16a34a' }}">
                    <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#64748b">Geciken Faaliyet (●)</div>
                    <div style="font-size:1.65rem;font-weight:900;color:{{ $analiz['geciken'] > 0 ? '#dc2626' : '#15803d' }};margin-top:.2rem">{{ $analiz['geciken'] }}</div>
                    <div style="font-size:.73rem;color:#64748b">{{ $analiz['geciken'] > 0 ? 'Vadesi geçmiş açık P hücresi' : 'Tüm vadesi gelenler tamamlandı' }}</div>
                </div>
            </div>

            {{-- 2. YASAL KÜNYE, 31 ARALIK GEÇERLİLİK, KURUL ONAYI & MEVZUAT REHBERİ ŞERİDİ --}}
            <div class="ycp-card" style="margin-bottom:.9rem;padding:.65rem .95rem;display:flex;align-items:center;justify-content:space-between;gap:.65rem;flex-wrap:wrap">
                <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;font-size:.77rem">
                    <span class="ycp-pill" style="background:rgb(37 99 235 / .1);color:#1d4ed8">{{ $belgeNo }}</span>
                    <span class="ycp-pill" style="background:rgb(15 23 42 / .07);color:inherit">Geçerlilik Sonu: 31.12.{{ $yil }}</span>
                    @if ($kurulOnay)
                        <span class="ycp-pill" style="background:{{ str_contains($kurulOnay, 'bekleniyor') ? 'rgb(245 158 11 / .14)' : 'rgb(22 163 74 / .12)' }};color:{{ str_contains($kurulOnay, 'bekleniyor') ? '#92400e' : '#166534' }}">{{ $kurulOnay }}</span>
                    @endif
                    <span class="ycp-pill" style="background:rgb(148 163 184 / .14);color:#475569;font-family:monospace">SHA-256: {{ $belgeHashKisa }}</span>
                </div>
                <div style="display:flex;gap:.45rem;flex-wrap:wrap">
                    <x-filament::button size="xs" color="gray" icon="heroicon-o-chart-bar" wire:click="$toggle('analitikPanelAcik')">
                        {{ $analitikPanelAcik ? 'Grafikleri Gizle' : 'Grafikleri Göster' }}
                    </x-filament::button>
                    <x-filament::button size="xs" color="info" outlined icon="heroicon-o-book-open" wire:click="$toggle('mevzuatRehberiAcik')">
                        6331 YÇP Mevzuat Rehberi
                    </x-filament::button>
                </div>
            </div>

            {{-- 6331 MEVZUAT REHBERİ (AÇILIR KART — İSG SUITE'TEN) --}}
            @if ($mevzuatRehberiAcik)
                <div class="ycp-card" style="margin-bottom:.9rem;border-color:rgb(37 99 235 / .35);background:rgb(37 99 235 / .03)">
                    <div style="font-weight:800;font-size:.88rem;color:#1e3a8a;margin-bottom:.5rem">6331 Sayılı Kanun & Yönetmelikler — Yıllık Çalışma Planı Müfettiş Kontrol Listesi</div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.6rem;font-size:.77rem;line-height:1.45">
                        <div><strong>• Hazırlama & İmza (İGU Yön. m.9/2-ç, İH Yön. m.9/2-ç):</strong> Yıl başlamadan (veya atanma tarihinde) hazırlanır; <strong>İşveren + İGU + İşyeri Hekimi</strong> tarafından ad-soyad ve belge no ile imzalanır.</div>
                        <div><strong>• Geçerlilik Kuralı:</strong> Hangi tarihte hazırlanırsa hazırlansın ait olduğu takvim yılının <strong>31 Aralık</strong> tarihinde sona erer ve Yıllık Değerlendirme Raporu ile kıyaslanır.</div>
                        <div><strong>• İSG Kurulu Onayı (Kurul Yön. m.8/1-ç):</strong> 50+ çalışanlı işyerlerinde YÇP mutlaka İSG Kurulu'nda görüşülerek karara bağlanır (Çok Tehlikeli: ayda 1 · Tehlikeli: 2 ayda 1 · Az Tehlikeli: 3 ayda 1).</div>
                        <div><strong>• Tehlike Sınıfı Yasal Periyotları:</strong> RD (2/4/6 yıl), Sağlık Muayenesi (1/3/5 yıl), Temel Eğitim (1/2/3 yıl), Tatbikat (Yılda 1; Maden: 6 ayda 1), Özel Politika Grupları (6331 m.10).</div>
                    </div>
                </div>
            @endif

            {{-- 3. GRAFİKLER & KATEGORİ ANALİZİ PANELİ (İSG SUITE + MODERN SAAS) --}}
            @if ($analitikPanelAcik)
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:.85rem;margin-bottom:.95rem">
                    {{-- 12 Aylık Planlanan vs Gerçekleşen Çubuk Grafiği --}}
                    <div class="ycp-card">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;margin-bottom:.65rem;flex-wrap:wrap">
                            <div>
                                <div style="font-weight:800;font-size:.86rem">12 Aylık Planlanan (P) vs Gerçekleşen (G)</div>
                                <div style="font-size:.72rem;color:#64748b">Aya tıklayarak tabloyu o aya filtreleyebilirsiniz</div>
                            </div>
                            <div style="display:flex;gap:.5rem;font-size:.7rem;font-weight:700">
                                <span style="color:#d97706">■ Planlı</span>
                                <span style="color:#16a34a">■ Gerçekleşen</span>
                                <span style="color:#dc2626">■ Geciken</span>
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:repeat(12,1fr);gap:.2rem;align-items:end;height:132px;padding-top:.4rem">
                            @foreach ($analiz['aylik'] as $a)
                                @php
                                    $max = max(1, (int) ($analiz['max_aylik'] ?? 1));
                                    $kilitAy = $a['ay'] < $kilit;
                                    $pYuk = $kilitAy ? 0 : (int) round(($a['planlanan'] / $max) * 84);
                                    $gYuk = (int) round(($a['gerceklesen'] / $max) * 84);
                                    $seciliMi = $calismaSeciliAy === $a['ay'];
                                @endphp
                                <button type="button" wire:click="calismaAySec({{ $a['ay'] }})"
                                    class="ycp-bar-col {{ $seciliMi ? 'is-active' : '' }}"
                                    title="{{ $kilitAy ? $a['ad'].' — Sözleşme başlangıcı öncesi (kilitli)' : $a['ad'].': '.$a['planlanan'].' Planlı · '.$a['gerceklesen'].' Gerçekleşen · '.$a['geciken'].' Geciken' }}">
                                    <span style="font-size:.62rem;font-weight:700;color:{{ $kilitAy ? '#94a3b8' : ($a['geciken'] > 0 ? '#dc2626' : '#64748b') }}">{{ $kilitAy ? '—' : ($a['planlanan'] ?: '') }}</span>
                                    <div style="display:flex;align-items:flex-end;gap:2px;height:86px">
                                        @if ($kilitAy)
                                            <div style="width:18px;height:4px;border-radius:2px;background:#cbd5e1"></div>
                                        @else
                                            <div style="width:9px;height:{{ $a['planlanan'] > 0 ? max(4, $pYuk) : 0 }}px;border-radius:3px 3px 0 0;background:{{ $a['geciken'] > 0 ? '#fca5a5' : '#fbbf24' }}"></div>
                                            <div style="width:9px;height:{{ $a['gerceklesen'] > 0 ? max(4, $gYuk) : 0 }}px;border-radius:3px 3px 0 0;background:#16a34a"></div>
                                        @endif
                                    </div>
                                    <span style="font-size:.66rem;font-weight:{{ $a['ay'] === $buAyIndeks || $seciliMi ? 800 : 600 }};color:{{ $kilitAy ? '#94a3b8' : ($seciliMi ? '#1d4ed8' : ($a['ay'] === $buAyIndeks ? '#2563eb' : '#475569')) }}">{{ $a['ad'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    {{-- Kategori (Ana Konu) İlerleme Çubukları + Sorumlu Dağılımı --}}
                    <div class="ycp-card" style="display:flex;flex-direction:column;gap:.65rem">
                        <div style="display:flex;justify-content:space-between;align-items:center">
                            <div style="font-weight:800;font-size:.86rem">Kategori & Sorumlu Analizi</div>
                            <span style="font-size:.71rem;color:#64748b">Tıklayarak filtreleyin</span>
                        </div>

                        <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.38rem">
                            @foreach ($analiz['sorumlular'] as $rolAd => $rVeri)
                                @php $aktifS = $calismaSorumlu === $rolAd; @endphp
                                <button type="button" wire:click="$set('calismaSorumlu', '{{ $aktifS ? '' : $rolAd }}')"
                                    class="ycp-pill"
                                    style="justify-content:space-between;cursor:pointer;border:1px solid {{ $aktifS ? '#2563eb' : 'rgb(148 163 184 / .35)' }};background:{{ $aktifS ? '#2563eb' : 'transparent' }};color:{{ $aktifS ? '#fff' : 'inherit' }};font-size:.7rem">
                                    <span>{{ $rolAd }}</span>
                                    <span>{{ $rVeri['gerceklesen'] }}/{{ $rVeri['planlanan'] }}@if ($rVeri['geciken'] > 0) <strong style="color:{{ $aktifS ? '#fecaca' : '#dc2626' }}">({{ $rVeri['geciken'] }}!)</strong>@endif</span>
                                </button>
                            @endforeach
                        </div>

                        <div style="max-height:175px;overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:.4rem .6rem;padding-right:.25rem">
                            @foreach ($analiz['kategoriler'] as $kat)
                                @php $aktifK = $calismaAnaKonu === $kat['ad']; $kOran = (int) ($kat['oran'] ?? 0); @endphp
                                <button type="button" wire:click="$set('calismaAnaKonu', '{{ $aktifK ? '' : addslashes($kat['ad']) }}')"
                                    style="text-align:left;background:{{ $aktifK ? 'rgb(37 99 235 / .08)' : 'rgb(248 250 252 / .6)' }};border:1px solid {{ $aktifK ? '#2563eb' : 'rgb(148 163 184 / .2)' }};border-radius:.45rem;padding:.3rem .45rem;cursor:pointer">
                                    <div style="display:flex;justify-content:space-between;gap:.3rem;font-size:.67rem;font-weight:700;margin-bottom:.2rem">
                                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $kat['ad'] }}</span>
                                        <span style="color:{{ $kat['geciken'] > 0 ? '#dc2626' : '#15803d' }};white-space:nowrap">{{ $kat['gerceklesen'] }}/{{ $kat['planlanan'] }} (%{{ $kOran }})</span>
                                    </div>
                                    <div style="height:4px;border-radius:9999px;background:rgb(148 163 184 / .24);overflow:hidden">
                                        <div style="height:100%;width:{{ $kOran }}%;background:{{ $kOran >= 80 ? '#16a34a' : ($kOran >= 40 ? '#2563eb' : '#d97706') }};border-radius:9999px"></div>
                                    </div>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            {{-- 4. MASTER P/G MATRİSİ KARTI --}}
            <x-filament::section icon="heroicon-o-table-cells" icon-color="primary">
                <x-slot name="heading">
                    İş Sağlığı ve Güvenliği Yıllık Çalışma Planı – {{ $yil }}
                    <span style="font-weight:500;font-size:.78rem;color:rgb(100 116 139)">
                        ({{ count($filtreliFaaliyetler) }} / {{ count($p->faaliyetler ?? []) }} faaliyet ·
                        <strong style="color:{{ $pRenk }}">P</strong> Planlandı ·
                        <strong style="color:{{ $gRenk }}">G</strong> Gerçekleşti)
                    </span>
                </x-slot>

                {{-- Hızlı Filtre Çipleri + Arama + Ay Toplu Tamamlama --}}
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.6rem;margin-bottom:.85rem;padding:.6rem .8rem;border-radius:.7rem;border:1px solid rgb(148 163 184 / .28);background:rgb(248 250 252 / .75)">
                    <div style="display:flex;flex-wrap:wrap;gap:.35rem;align-items:center">
                        @foreach ([
                            'hepsi' => 'Hepsi',
                            'geciken' => 'Gecikenler ('.$analiz['geciken'].')',
                            'bu_ay' => 'Bu Ay ('.\App\Filament\Pages\YillikPlanlar::AYLAR[$buAyIndeks].')',
                            'gerceklesen' => 'Gerçekleşenler',
                        ] as $fk => $fad)
                            @php $af = $calismaFiltre === $fk; @endphp
                            <button type="button" wire:click="$set('calismaFiltre', '{{ $fk }}')"
                                style="padding:.3rem .68rem;border-radius:9999px;font-size:.74rem;font-weight:700;cursor:pointer;border:1px solid {{ $af ? '#2563eb' : 'rgb(148 163 184 / .4)' }};background:{{ $af ? '#2563eb' : '#fff' }};color:{{ $af ? '#fff' : '#334155' }}">
                                {{ $fad }}
                            </button>
                        @endforeach

                        @if ($calismaSeciliAy !== null || $calismaAnaKonu !== '' || $calismaSorumlu !== '' || $calismaArama !== '' || $calismaFiltre !== 'hepsi')
                            <button type="button" wire:click="calismaFiltreTemizle"
                                style="padding:.28rem .58rem;border-radius:9999px;font-size:.72rem;font-weight:700;cursor:pointer;border:1px solid rgb(220 38 38 / .35);background:rgb(220 38 38 / .07);color:#b91c1c">
                                Filtreyi Temizle ✕
                            </button>
                        @endif
                    </div>

                    <div style="display:flex;flex-wrap:wrap;gap:.45rem;align-items:center">
                        <input type="search" wire:model.live.debounce.250ms="calismaArama" placeholder="Faaliyet, konu veya mevzuat ara…"
                            class="mehse-girdi-kompakt" style="min-width:215px;font-size:.78rem">
                        <select wire:model.live="calismaAnaKonu" class="mehse-girdi-kompakt" style="max-width:170px;font-size:.76rem">
                            <option value="">Tüm Ana Konular</option>
                            @foreach ($anaKonular as $ak)
                                <option value="{{ $ak }}">{{ $ak }}</option>
                            @endforeach
                        </select>
                        <x-filament::button size="xs" color="success" outlined icon="heroicon-o-check-circle"
                            wire:click="ayiTopluGerceklestir({{ $calismaSeciliAy ?? $buAyIndeks }})"
                            wire:confirm="{{ \App\Filament\Pages\YillikPlanlar::AYLAR[$calismaSeciliAy ?? $buAyIndeks] }} ayındaki tüm Planlandı (P) faaliyetleri Gerçekleşti (G) olarak işaretlensin mi?">
                            {{ \App\Filament\Pages\YillikPlanlar::AYLAR[$calismaSeciliAy ?? $buAyIndeks] }} Ayını Toplu G Yap
                        </x-filament::button>
                    </div>
                </div>

                {{-- EKRANA SIĞAN, YATAY TAŞMASIZ & DİKEY SABİT BAŞLIKLI MASTER P/G MATRİSİ --}}
                <div class="ycp-table-wrap">
                    <table style="width:100%;border-collapse:collapse;font-size:.7rem;min-width:880px">
                        <thead>
                            <tr>
                                <th rowspan="2" style="{{ $th }};width:1.9rem">No</th>
                                <th rowspan="2" style="{{ $th }};min-width:13.5rem;text-align:left">Ana Konu, Planlanan Faaliyet, Periyot & Sorumlu</th>
                                @foreach (['OCA', 'ŞUB', 'MAR', 'NİS', 'MAY', 'HAZ', 'TEM', 'AĞU', 'EYL', 'EKİ', 'KAS', 'ARA'] as $ayIdx => $ay)
                                    <th colspan="2" style="{{ $th }};padding:.25rem .05rem;{{ $ayIdx === $buAyIndeks ? 'background:rgb(37 99 235 / .14);color:#1d4ed8' : '' }}">{{ $ay }}</th>
                                @endforeach
                                <th rowspan="2" style="{{ $th }};width:9.5rem;text-align:left">Mevzuat Dayanağı / Kayıt-Kanıt / Açıklama</th>
                                <th rowspan="2" style="{{ $th }};width:4.4rem">Durum</th>
                                <th rowspan="2" style="{{ $th }};width:4.8rem">İşlem</th>
                            </tr>
                            <tr>
                                @foreach (range(0, 11) as $ayIdx)
                                    <th style="{{ $th }};width:1.05rem;padding:.15rem 0;color:{{ $pRenk }};{{ $ayIdx === $buAyIndeks ? 'background:rgb(37 99 235 / .08)' : '' }}">P</th>
                                    <th style="{{ $th }};width:1.05rem;padding:.15rem 0;color:{{ $gRenk }};{{ $ayIdx === $buAyIndeks ? 'background:rgb(37 99 235 / .08)' : '' }}">G</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($filtreliFaaliyetler as $fi => $f)
                                <tr>
                                    <td style="{{ $td }};text-align:center;font-weight:700;color:#64748b">{{ $fi + 1 }}</td>
                                    <td style="{{ $td }}">
                                        <div style="display:flex;align-items:center;justify-content:space-between;gap:.35rem;flex-wrap:wrap;margin-bottom:.18rem">
                                            @if (filled($f['ana_konu'] ?? null))
                                                <span style="display:inline-block;font-size:.6rem;font-weight:800;letter-spacing:.03em;color:#1e40af;background:rgb(37 99 235 / .09);padding:.06rem .38rem;border-radius:9999px">{{ $f['ana_konu'] }}</span>
                                            @endif
                                            <div style="display:inline-flex;gap:.16rem;flex-wrap:nowrap">
                                                <button type="button" class="ycp-mini-btn" wire:click="faaliyetPeriyotUygula({{ $fi }}, 'her_ay')" title="Tüm ayları P yap">12A</button>
                                                <button type="button" class="ycp-mini-btn" wire:click="faaliyetPeriyotUygula({{ $fi }}, 'uc_ay')" title="3 ayda 1 (Mar/Haz/Eyl/Ara)">3A</button>
                                                <button type="button" class="ycp-mini-btn" wire:click="faaliyetPeriyotUygula({{ $fi }}, 'alti_ay')" title="6 ayda 1 (Mar/Eyl)">6A</button>
                                                <button type="button" class="ycp-mini-btn" wire:click="faaliyetPeriyotUygula({{ $fi }}, 'yillik')" title="Yılda 1 (Haz)">1Y</button>
                                            </div>
                                        </div>
                                        <div style="font-weight:600;line-height:1.3">{{ $f['faaliyet'] }}</div>
                                        <div style="font-size:.64rem;color:#64748b;margin-top:.18rem">
                                            <strong>Periyot:</strong> {{ $f['frekans'] ?? '—' }} · <strong>Sorumlu:</strong> {{ $f['sorumlu'] ?? '—' }}
                                        </div>
                                    </td>
                                    @foreach (($f['aylar'] ?? array_fill(0, 12, 'bos')) as $ai => $durum)
                                        @php
                                            $kilitli = $ai < $kilit;
                                            $hucreler = [
                                                'P' => [$durum !== 'bos', $pRenk, 'Planlandı'],
                                                'G' => [$durum === 'tamamlandi', $gRenk, 'Gerçekleşti'],
                                            ];
                                        @endphp
                                        @foreach ($hucreler as $hucre => [$dolu, $renk, $ad])
                                            <td style="{{ $cizgi }};padding:0;text-align:center;{{ $kilitli ? 'background:rgb(148 163 184 / .16)' : ($ai === $buAyIndeks ? 'background:rgb(37 99 235 / .04)' : '') }}">
                                                <button type="button" @disabled($kilitli)
                                                    @unless ($kilitli) wire:click="ayHucresiDegistir('faaliyetler', {{ $fi }}, {{ $ai }}, '{{ $hucre }}')" @endunless
                                                    title="{{ $kilitli ? 'Uzman atanmadan önce — seçilemez' : \App\Models\ZiyaretProgrami::AYLAR[$ai].' — '.$ad.($dolu ? ' (kaldırmak için tıklayın)' : '') }}"
                                                    style="width:100%;min-height:2.1rem;border:none;background:{{ $dolu ? ($hucre === 'G' ? 'rgb(22 163 74 / .18)' : 'rgb(245 158 11 / .2)') : 'transparent' }};color:{{ $renk }};font-weight:800;font-size:.7rem;padding:0;{{ $kilitli ? 'cursor:not-allowed' : 'cursor:pointer' }}">{{ $dolu ? ($hucre === 'G' ? '✓' : 'P') : '' }}@if ($hucre === 'G' && $durum === 'planlandi' && $ai < $sinirAy)<span title="Gecikmiş faaliyet" class="mehse-hata">●</span>@endif</button>
                                            </td>
                                        @endforeach
                                    @endforeach
                                    <td style="{{ $td }};font-size:.64rem;color:#475569;line-height:1.3">
                                        {{ \Illuminate\Support\Str::limit($f['yasal_gereklilik'] ?? '', 95) }}
                                        @if (filled($f['kayit_notu'] ?? null))
                                            <div style="margin-top:.14rem;color:#1e293b"><strong>Not:</strong> {{ $f['kayit_notu'] }}</div>
                                        @endif
                                    </td>
                                    @php
                                        $genelDurum = \App\Models\YillikPlan::faaliyetDurumu($f['aylar'] ?? []);
                                        $durumStil = match ($genelDurum) {
                                            'Gerçekleşti' => 'background:#dcfce7;color:#166534',
                                            'Devam Ediyor' => 'background:#dbeafe;color:#1d4ed8',
                                            'Planlandı' => 'background:#fef3c7;color:#92400e',
                                            default => 'background:#f1f5f9;color:#64748b',
                                        };
                                    @endphp
                                    <td style="{{ $td }};text-align:center;vertical-align:middle">
                                        <span style="display:inline-block;padding:.15rem .4rem;border-radius:9999px;font-size:.63rem;font-weight:700;white-space:nowrap;{{ $durumStil }}">{{ $genelDurum }}</span>
                                    </td>
                                    <td style="{{ $td }};text-align:center;vertical-align:middle;white-space:nowrap;padding-right:.45rem">
                                        <button type="button" wire:click="faaliyetDuzenleAc({{ $fi }})" title="Satırı düzenle" class="ycp-mini-btn">✎</button>
                                        <button type="button" wire:click="faaliyetTasi({{ $fi }}, -1)" title="Yukarı taşı" class="ycp-mini-btn">↑</button>
                                        <button type="button" wire:click="faaliyetTasi({{ $fi }}, 1)" title="Aşağı taşı" class="ycp-mini-btn">↓</button>
                                        <button type="button" wire:click="faaliyetSil({{ $fi }})" wire:confirm="Bu faaliyet plandan silinsin mi?" title="Sil" class="ycp-mini-btn" style="color:#b91c1c;border-color:rgb(220 38 38 / .35)">✕</button>
                                    </td>
                                </tr>
                                @if ($duzenlenenSatirIndex === $fi)
                                    <tr>
                                        <td colspan="29" style="padding:.8rem .95rem;background:rgb(37 99 235 / .05);border:2px solid #2563eb">
                                            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.55rem">
                                                <strong style="font-size:.82rem;color:#1e3a8a">Faaliyet Satırı #{{ $fi + 1 }} — Satır İçi Düzenleme</strong>
                                                <button type="button" wire:click="faaliyetDuzenleIptal" style="border:none;background:none;cursor:pointer;color:#475569;font-weight:700;font-size:.76rem">✕ Kapat</button>
                                            </div>
                                            <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.55rem">
                                                <div>
                                                    <label style="display:block;font-size:.66rem;font-weight:700;color:#475569;margin-bottom:.15rem">ANA KONU</label>
                                                    <input type="text" wire:model="duzenleAnaKonu" list="ana-konu-listesi" class="mehse-girdi-kompakt" style="width:100%">
                                                </div>
                                                <div style="grid-column:span 2">
                                                    <label style="display:block;font-size:.66rem;font-weight:700;color:#475569;margin-bottom:.15rem">PLANLANAN FAALİYET</label>
                                                    <input type="text" wire:model="duzenleFaaliyet" class="mehse-girdi-kompakt" style="width:100%">
                                                </div>
                                                <div>
                                                    <label style="display:block;font-size:.66rem;font-weight:700;color:#475569;margin-bottom:.15rem">PERİYOT</label>
                                                    <input type="text" wire:model="duzenleFrekans" class="mehse-girdi-kompakt" style="width:100%">
                                                </div>
                                                <div>
                                                    <label style="display:block;font-size:.66rem;font-weight:700;color:#475569;margin-bottom:.15rem">SORUMLU</label>
                                                    <input type="text" wire:model="duzenleSorumlu" class="mehse-girdi-kompakt" style="width:100%">
                                                </div>
                                                <div>
                                                    <label style="display:block;font-size:.66rem;font-weight:700;color:#475569;margin-bottom:.15rem">KAYIT / NOT</label>
                                                    <input type="text" wire:model="duzenleKayitNotu" class="mehse-girdi-kompakt" style="width:100%">
                                                </div>
                                                <div style="grid-column:1/-1">
                                                    <label style="display:block;font-size:.66rem;font-weight:700;color:#475569;margin-bottom:.15rem">MEVZUAT DAYANAĞI</label>
                                                    <input type="text" wire:model="duzenleMevzuat" class="mehse-girdi-kompakt" style="width:100%">
                                                </div>
                                            </div>
                                            <div style="display:flex;justify-content:flex-end;gap:.5rem;margin-top:.6rem">
                                                <x-filament::button size="xs" color="gray" wire:click="faaliyetDuzenleIptal">Vazgeç</x-filament::button>
                                                <x-filament::button size="xs" color="primary" icon="heroicon-o-check" wire:click="faaliyetDuzenleKaydet">Değişiklikleri Kaydet</x-filament::button>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @empty
                                <tr>
                                    <td colspan="29" style="padding:1.2rem;text-align:center;color:#64748b">
                                        Seçili filtre veya arama kriteriyle eşleşen faaliyet bulunamadı.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- YENİ FAALİYET EKLEME SATIRI --}}
                <div style="margin-top:1rem;display:grid;grid-template-columns:1.1fr 2fr .9fr 1fr 1.6fr auto;gap:.45rem">
                    <input type="text" wire:model="yeniAnaKonu" placeholder="Ana konu" list="ana-konu-listesi"
                        class="mehse-girdi-kompakt">
                    <datalist id="ana-konu-listesi">
                        @foreach ($anaKonular as $konu)
                            <option value="{{ $konu }}"></option>
                        @endforeach
                    </datalist>
                    <input type="text" wire:model="yeniFaaliyet" placeholder="Planlanan faaliyet"
                        class="mehse-girdi-kompakt">
                    <input type="text" wire:model="yeniPeriyot" placeholder="Periyot"
                        class="mehse-girdi-kompakt">
                    <input type="text" wire:model="yeniSorumlu" placeholder="Sorumlu"
                        class="mehse-girdi-kompakt">
                    <input type="text" wire:model="yeniAciklama" placeholder="Mevzuat / açıklama"
                        class="mehse-girdi-kompakt">
                    <x-filament::button size="sm" wire:click="faaliyetEkle">+ Ekle</x-filament::button>
                </div>

                {{-- ALT ÇIKTI ÇUBUĞU: PDF + EXCEL + WORD --}}
                <div style="margin-top:.85rem;padding-bottom:3.5rem;display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
                    <x-filament::button size="xs" color="gray" wire:click="varsayilanaSifirla" wire:confirm="Çalışma planı standart şablona sıfırlansın mı? İşaretlenen P/G'ler silinir.">Varsayılana Sıfırla</x-filament::button>
                    <div style="display:flex;gap:.45rem;flex-wrap:wrap">
                        <x-filament::button size="sm" color="danger" icon="heroicon-o-document-arrow-down" wire:click="mountAction('calismaPdf')">
                            PDF İndir (A4 Yatay)
                        </x-filament::button>
                        <x-filament::button size="sm" color="success" icon="heroicon-o-table-cells" wire:click="mountAction('calismaExcel')">
                            Excel İndir (A4 Yatay)
                        </x-filament::button>
                        <x-filament::button size="sm" color="info" icon="heroicon-o-document-text" wire:click="mountAction('calismaWord')">
                            Word (.docx)
                        </x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        @endif

        @if ($sekme === 'egitim')
            @php
                $egitimOzet = \App\Support\YillikEgitimPlanlayici::ozet($p->egitimler ?? [], $this->firma);
                $yontemStil = [
                    'uzaktan' => ['etiket' => '💻 Online', 'bg' => 'rgb(37 99 235 / .12)', 'renk' => '#1d4ed8', 'kenar' => 'rgb(37 99 235 / .35)'],
                    'yuz_yuze' => ['etiket' => '🏫 Yüz Yüze', 'bg' => 'rgb(217 119 6 / .12)', 'renk' => '#b45309', 'kenar' => 'rgb(217 119 6 / .35)'],
                    'karma' => ['etiket' => '🔀 Karma', 'bg' => 'rgb(124 58 237 / .12)', 'renk' => '#6d28d9', 'kenar' => 'rgb(124 58 237 / .35)'],
                ];
            @endphp
            <x-filament::section icon="heroicon-o-academic-cap" icon-color="primary">
                <x-slot name="heading">
                    Yıllık Eğitim Planı — {{ $yil }}
                    <span style="font-weight:400;font-size:.78rem;color:rgb(107 114 128)">(ay hücresine tıklayarak durumu, yöntem rozetine tıklayarak Online/Yüz Yüze seçimini değiştirin)</span>
                </x-slot>

                {{-- Online / Yüz Yüze Planlama Kontrol Şeridi & RG 02.04.2026 Uyum Özeti --}}
                <div style="border:1px solid {{ $egitimOzet['uyumlu'] ? 'rgb(34 197 94 / .35)' : 'rgb(239 68 68 / .45)' }};background:{{ $egitimOzet['uyumlu'] ? 'rgb(34 197 94 / .05)' : 'rgb(239 68 68 / .06)' }};border-radius:.85rem;padding:.85rem 1rem;margin-bottom:1rem">
                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.65rem;margin-bottom:.65rem">
                        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.45rem;font-size:.8rem">
                            <span style="font-weight:700;padding:.2rem .6rem;border-radius:9999px;background:rgb(15 23 42 / .08)">{{ $egitimOzet['tehlike_etiketi'] }}</span>
                            <span style="font-weight:700;padding:.2rem .6rem;border-radius:9999px;background:rgb(37 99 235 / .12);color:#1d4ed8">💻 Online: {{ \App\Support\YillikEgitimPlanlayici::saatMetni($egitimOzet['ilk_online']) }}</span>
                            <span style="font-weight:700;padding:.2rem .6rem;border-radius:9999px;background:rgb(217 119 6 / .12);color:#b45309">🏫 Yüz Yüze: {{ \App\Support\YillikEgitimPlanlayici::saatMetni($egitimOzet['ilk_yuz_yuze']) }}</span>
                            <span style="font-weight:700;padding:.2rem .6rem;border-radius:9999px;background:rgb(15 23 42 / .08)">Toplam İlk Defa: {{ \App\Support\YillikEgitimPlanlayici::saatMetni($egitimOzet['ilk_toplam']) }}</span>
                            <span style="font-size:.75rem;color:rgb(71 85 105)">Tekrar: {{ \App\Support\YillikEgitimPlanlayici::saatMetni($egitimOzet['tekrar_online']) }} Online + {{ \App\Support\YillikEgitimPlanlayici::saatMetni($egitimOzet['tekrar_yuz_yuze']) }} Yüz Yüze</span>
                            @if ($egitimOzet['uyumlu'])
                                <span style="font-weight:700;color:#15803d">✓ RG 02.04.2026 Uyumlu</span>
                            @else
                                <span style="font-weight:700;color:#b91c1c">⚠ Mevzuat Uyarısı</span>
                            @endif
                        </div>
                        @if (\App\Filament\Pages\UzaktanEgitimAtama::canAccess())
                            <x-filament::button size="xs" color="info" icon="heroicon-o-computer-desktop" tag="a" :href="\App\Filament\Pages\UzaktanEgitimAtama::getUrl(['firma' => $this->firmaId])">
                                Online Eğitim Ata →
                            </x-filament::button>
                        @endif
                    </div>

                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.5rem">
                        <select wire:model="egitimPlanModu" class="mehse-girdi-kompakt" style="max-width:440px;font-size:.78rem">
                            @foreach (\App\Support\YillikEgitimPlanlayici::MODLAR as $modKod => $modAd)
                                <option value="{{ $modKod }}">{{ $modAd }}</option>
                            @endforeach
                        </select>
                        <x-filament::button size="xs" color="primary" icon="heroicon-o-sparkles" wire:click="egitimModuUygula">
                            Online / Yüz Yüze Otomatik Planla
                        </x-filament::button>
                        <span style="font-size:.73rem;color:rgb(100 116 139)">
                            {{ $egitimOzet['online_konu'] }} online · {{ $egitimOzet['yuz_yuze_konu'] }} yüz yüze{{ $egitimOzet['karma_konu'] > 0 ? ' · '.$egitimOzet['karma_konu'].' karma' : '' }} temel konu{{ $egitimOzet['diger_saat'] > 0 ? ' · Ek uygulamalı: '.\App\Support\YillikEgitimPlanlayici::saatMetni($egitimOzet['diger_saat']) : '' }}
                        </span>
                    </div>

                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;margin-top:.55rem;padding-top:.55rem;border-top:1px dashed rgb(100 116 139 / .25)">
                        @php
                            $naceGrup = \App\Support\EgitimIcerikOlusturucu::naceSektoru($this->firma?->nace_kodu);
                            $naceGrupAd = $naceGrup ? ($this->egitimSektorSecenekleri[$naceGrup] ?? $naceGrup) : 'Tespit edilemedi';
                        @endphp
                        <span style="font-size:.75rem;font-weight:700;color:rgb(51 65 85)">4. Bölüm Gerçek İş Grubu:</span>
                        <select wire:model="firmaEgitimGrubu" class="mehse-girdi-kompakt" style="max-width:260px;font-size:.76rem">
                            <option value="">— NACE Otomatik ({{ $naceGrupAd }}) —</option>
                            @foreach ($this->egitimSektorSecenekleri as $sKod => $sAd)
                                <option value="{{ $sKod }}">{{ $sAd }}</option>
                            @endforeach
                        </select>
                        <x-filament::button size="xs" color="gray" wire:click="firmaEgitimGrubunuUygula(false)">Grubu Kaydet</x-filament::button>
                        <x-filament::button size="xs" color="info" wire:click="firmaEgitimGrubunuUygula(true)">4. Bölümü Gruba Göre Doldur</x-filament::button>
                        <x-filament::button size="xs" color="success" icon="heroicon-o-arrow-path" wire:click="dorduncuBolumuGrubaEsitle" wire:confirm="Bu firmanın 4. bölüm konuları aynı iş grubundaki tüm firmaların {{ $yil }} planına eşitlensin mi? (Diğer firmalardaki tamamlanmış G ayları ve firmaya özel yalıtılmış firmalar korunur.)">
                            Aynı İş Grubundaki Firmalara Eşitle ({{ $this->ayniIsGrubuFirmaSayisi }} firma)
                        </x-filament::button>
                        @if ($this->firmaEgitimOzelMi)
                            <span style="font-size:.72rem;font-weight:700;padding:.18rem .55rem;border-radius:9999px;background:rgb(180 83 9 / .12);color:#92400e">🔒 Yalnız Bu Firmaya Özel (Diğer şablonları etkilemez)</span>
                            <x-filament::button size="xs" color="gray" wire:click="firmaOzelDurumuDegistir(false)">Gruba Geri Aç</x-filament::button>
                        @else
                            <x-filament::button size="xs" color="warning" outlined wire:click="firmaOzelDurumuDegistir(true)" title="Bu firmanın NACE dışı özel konularını yalnız bu firmaya kilitler; diğer inşaat/NACE şablonlarına karışmaz.">
                                🔒 Yalnız Bu Firmaya Özel Kilitle
                            </x-filament::button>
                        @endif
                    </div>

                    {{-- İşyerinde Yapılan İş Kalemleri → 4. Bölüm & Eğitim Katılım Ekip Kaynağı --}}
                    <div style="margin-top:.65rem;padding-top:.6rem;border-top:1px dashed rgb(100 116 139 / .25)">
                        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.45rem;margin-bottom:.45rem">
                            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.4rem">
                                <span style="font-size:.76rem;font-weight:700;color:rgb(15 23 42)">🏗️ İşyerinde Yapılan İş Kalemleri</span>
                                <span style="font-size:.71rem;color:rgb(100 116 139)">(Seçtikleriniz firmanın 4. Bölümünü ve Eğitim Katılım ekip butonlarını kurar)</span>
                            </div>
                            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.4rem">
                                <button type="button" wire:click="$toggle('tumIsKalemleriniGoster')"
                                    style="font-size:.72rem;color:#2563eb;text-decoration:underline;background:none;border:none;cursor:pointer">
                                    {{ $tumIsKalemleriniGoster ? 'Yalnız bu sektörün iş kalemlerini göster' : 'Diğer sektör iş kalemlerini göster' }}
                                </button>
                                <x-filament::button size="xs" color="success" icon="heroicon-o-check-circle" wire:click="isKalemleriniPlanaUygula">
                                    Seçili İş Kalemlerini 4. Bölüme Uygula ({{ count($seciliIsKalemleri) }})
                                </x-filament::button>
                            </div>
                        </div>

                        @php
                            $anaGrupAd = $this->anaIsKalemiGrubu;
                        @endphp
                        @foreach ($this->isKalemiGruplari as $grupAdi => $kalemler)
                            @php
                                $buGruptaSecili = collect(array_keys($kalemler))->contains(fn ($a) => in_array($a, $seciliIsKalemleri, true));
                                $goster = $tumIsKalemleriniGoster || $grupAdi === $anaGrupAd || $buGruptaSecili;
                            @endphp
                            @if ($goster)
                                <div style="margin-bottom:.4rem">
                                    <div style="font-size:.7rem;font-weight:700;color:rgb(71 85 105);margin-bottom:.25rem">
                                        {{ $grupAdi }}@if ($grupAdi === $anaGrupAd) <span style="font-weight:600;color:#0f766e">· Öncelikli Grup</span>@endif
                                    </div>
                                    <div style="display:flex;flex-wrap:wrap;gap:.3rem">
                                        @foreach ($kalemler as $kAnahtar => $kVeri)
                                            @php
                                                $aktif = in_array($kAnahtar, $seciliIsKalemleri, true);
                                                $otomatikSantiye = $kAnahtar === \App\Support\IsKalemiKutuphanesi::SANTIYE_GENEL_ANAHTAR;
                                            @endphp
                                            <button type="button" wire:click="isKalemiToggle('{{ $kAnahtar }}')"
                                                title="{{ $kVeri['egitim_konusu'] }}"
                                                style="padding:.22rem .58rem;border-radius:9999px;cursor:pointer;font-size:.73rem;font-weight:{{ $aktif ? '700' : '500' }};border:1px solid {{ $aktif ? '#047857' : 'rgb(107 114 128 / .35)' }};background:{{ $aktif ? 'rgb(16 185 129 / .14)' : '#fff' }};color:{{ $aktif ? '#065f46' : '#334155' }}">
                                                {{ $aktif ? '✓ ' : '+ ' }}{{ $kVeri['ad'] }}@if ($otomatikSantiye) <span style="margin-left:.2rem;font-size:.65rem;padding:.05rem .35rem;border-radius:9999px;background:rgb(217 119 6 / .15);color:#92400e">Otomatik</span>@endif
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>

                    @if (! empty($egitimOzet['uyarilar']))
                        <ul style="margin:.55rem 0 0;padding-left:1.1rem;font-size:.75rem;color:#b91c1c">
                            @foreach ($egitimOzet['uyarilar'] as $uyari)
                                <li>{{ $uyari }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.75rem;min-width:1100px">
                        <tr>
                            <th class="mehse-th">Kategori</th>
                            <th class="mehse-th">Eğitim Konusu</th>
                            <th class="mehse-th">Yöntem</th>
                            <th class="mehse-th">Süre</th>
                            <th class="mehse-th">Eğitici</th>
                            @foreach (\App\Filament\Pages\YillikPlanlar::AYLAR as $ay)
                                <th style="padding:.3rem .3rem;border-bottom:1px solid rgb(107 114 128 / .3);width:2.2rem">{{ $ay }}</th>
                            @endforeach
                            <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                        </tr>
                        @foreach (($p->egitimler ?? []) as $ei => $e)
                            @php
                                $yontem = $e['yontem'] ?? 'yuz_yuze';
                                $ys = $yontemStil[$yontem] ?? $yontemStil['yuz_yuze'];
                                $zorunluYy = \App\Support\YillikEgitimPlanlayici::zorunluYuzYuzeMi($e, $this->firma);
                                $onSaat = (float) ($e['online_saat'] ?? 0);
                                $yySaat = (float) ($e['yuz_yuze_saat'] ?? 0);
                                $sureMetin = $yontem === 'karma' && $onSaat > 0 && $yySaat > 0
                                    ? \App\Support\YillikEgitimPlanlayici::saatSayi($onSaat).'s 💻 + '.\App\Support\YillikEgitimPlanlayici::saatSayi($yySaat).'s 🏫'
                                    : \App\Support\YillikEgitimPlanlayici::saatMetni($e['sure_saat'] ?? null);
                            @endphp
                            <tr>
                                <td style="padding:.3rem .5rem;color:rgb(107 114 128);font-size:.75rem">{{ $egitimKategorileri[$e['kategori'] ?? ''] ?? '—' }}</td>
                                <td style="padding:.3rem .5rem;font-weight:600">
                                    {{ $e['konu'] }}
                                    @if (filled($e['hedef_kitle'] ?? null))
                                        <span style="display:inline-block;margin-left:.35rem;padding:.05rem .45rem;border-radius:9999px;font-size:.66rem;font-weight:700;background:rgb(15 118 110 / .12);color:#0f766e">👷 {{ $e['hedef_kitle'] }}</span>
                                    @endif
                                    @php
                                        $satirHedef = \App\Support\IsKalemiKutuphanesi::hedefOlustur((string) ($e['konu'] ?? ''), $e['hedef'] ?? null);
                                    @endphp
                                    @if (filled($satirHedef))
                                        <div style="font-weight:400;font-size:.68rem;color:rgb(100 116 139);margin-top:.12rem;line-height:1.25">{{ \Illuminate\Support\Str::limit($satirHedef, 140) }}</div>
                                    @endif
                                </td>
                                <td style="padding:.3rem .4rem;white-space:nowrap">
                                    <button type="button"
                                        wire:click="egitimYontemDegistir({{ $ei }})"
                                        title="{{ $zorunluYy ? 'RG 02.04.2026 Md.12/3 & Md.7 gereği yüz yüze zorunlu' : 'Değiştirmek için tıklayın (Online / Yüz Yüze / Karma)' }}"
                                        style="padding:.18rem .5rem;border-radius:9999px;font-size:.7rem;font-weight:700;border:1px solid {{ $ys['kenar'] }};background:{{ $ys['bg'] }};color:{{ $ys['renk'] }};cursor:{{ $zorunluYy ? 'not-allowed' : 'pointer' }}">
                                        {{ $ys['etiket'] }}{{ $zorunluYy ? ' 🔒' : '' }}
                                    </button>
                                </td>
                                <td style="padding:.3rem .5rem;color:rgb(71 85 105);white-space:nowrap;font-variant-numeric:tabular-nums">{{ $sureMetin }}</td>
                                <td style="padding:.3rem .5rem;color:rgb(107 114 128)">{{ $e['egitici'] ?? '—' }}</td>
                                @foreach (($e['aylar'] ?? array_fill(0, 12, 'bos')) as $ai => $durum)
                                    @php $kilitli = $ai < $kilit; @endphp
                                    <td style="padding:.15rem;text-align:center">
                                        <button type="button" @disabled($kilitli)
                                            @unless ($kilitli) wire:click="ayDurumDegistir('egitimler', {{ $ei }}, {{ $ai }})" @endunless
                                            title="{{ $kilitli ? 'Uzman atanmadan önce — seçilemez' : ($etiketler[$durum] ?? $durum) }}"
                                            style="width:1.4rem;height:1.4rem;border-radius:.25rem;border:none;background:{{ $kilitli ? '#111827' : ($renkler[$durum] ?? $renkler['bos']) }};{{ $kilitli ? 'opacity:.3;cursor:not-allowed' : 'cursor:pointer' }}"></button>
                                    </td>
                                @endforeach
                                <td style="padding:.3rem .3rem;white-space:nowrap">
                                    @if (($e['kategori'] ?? null) === 'ise_ozgu' && blank($e['kutuphane_anahtari'] ?? null))<button type="button" wire:click="mountAction('kutuphaneyeKaydet', { index: {{ $ei }} })" title="Kütüphaneye kaydet" style="color:#b45309;cursor:pointer;background:none;border:none">★</button>@endif
                                    <button type="button" wire:click="egitimSil({{ $ei }})" class="mehse-sil-dugme">✕</button>
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </div>

                <div style="margin-top:1rem;display:grid;grid-template-columns:1.1fr 1.8fr 1fr .8fr 1fr 1fr auto;gap:.5rem">
                    <select wire:model="yeniEgitimKategori" title="Eğitim planındaki bölüm"
                        class="mehse-girdi-kompakt">
                        @foreach ($egitimKategorileri as $anahtar => $ad)
                            <option value="{{ $anahtar }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                    <input type="text" wire:model="yeniEgitimKonu" placeholder="Eğitim konusu"
                        class="mehse-girdi-kompakt">
                    <select wire:model="yeniEgitimYontem" title="Eğitim şekli"
                        class="mehse-girdi-kompakt">
                        @foreach (\App\Support\YillikEgitimPlanlayici::YONTEMLER as $yKod => $yAd)
                            <option value="{{ $yKod }}">{{ $yAd }}</option>
                        @endforeach
                    </select>
                    <input type="number" step="0.5" wire:model="yeniEgitimSure" placeholder="Süre (saat)"
                        class="mehse-girdi-kompakt">
                    <input type="text" wire:model="yeniEgitimEgitici" placeholder="Eğitici"
                        class="mehse-girdi-kompakt">
                    <input type="text" wire:model="yeniEgitimHedefKitle" placeholder="Hedef kitle"
                        class="mehse-girdi-kompakt">
                    <x-filament::button size="sm" wire:click="egitimEkle">+ Ekle</x-filament::button>
                </div>

                <div style="margin-top:.75rem;display:flex;gap:.4rem;flex-wrap:wrap;align-items:center">
                    <x-filament::button size="xs" color="primary" icon="heroicon-o-queue-list" wire:click="mountAction('iseOzguSec')">İşe Özgü Konuları Seç</x-filament::button>
                    <x-filament::button size="xs" color="info" icon="heroicon-o-sparkles" wire:click="mountAction('aiIseOzguUret')">✨ AI ile Bu Firmanın 4. Bölümünü Planla</x-filament::button>
                    <x-filament::button size="xs" color="success" icon="heroicon-o-building-office-2" wire:click="mountAction('aiTopluFirmaPlanla')">✨ AI ile Tüm Firmaları Planla</x-filament::button>
                    <x-filament::button size="xs" color="gray" tag="a" :href="\App\Filament\Pages\IseOzguEgitimKonulari::getUrl(['firmaId' => $this->firmaId])">Konu kütüphanesi</x-filament::button>
                    <x-filament::button size="xs" color="gray" wire:click="varsayilanaSifirla">Varsayılana Sıfırla</x-filament::button>
                    <span class="mehse-soluk">Ana kaynak Yıllık Eğitim Planıdır: burada planlanan 4. bölüm ve süreler Eğitim Katılım, Boş Form ve Sertifikalara birebir aktarılır.</span>
                </div>
            </x-filament::section>
        @endif

        @if ($sekme === 'degerlendirme')
            @php
                $ydKunye = \App\Support\YillikDegerlendirmeVerisi::kunye($this->firma, $yil);
                $ydSatirlar = collect($p->degerlendirmeler ?? []);
                $ydGirdi = 'width:100%;padding:.3rem .4rem;border-radius:.3rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.75rem;font-family:inherit';
                $ydTh = 'text-align:left;padding:.35rem .5rem;border-bottom:1px solid rgb(107 114 128 / .3);font-size:.75rem';
            @endphp
            <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
                <x-slot name="heading">İSG Yıllık Değerlendirme Raporu — {{ $yil }}</x-slot>
                <x-slot name="description">Dönem: {{ $ydKunye['donem'] }} (atandığınız tarih → yıl sonu). Satırlar sayfa açılınca sistem kayıtlarından yenilenir; elle düzelttiğiniz satır korunur. Çıktıda görevli adı yazılmaz, imza alanına kaşe basılır.</x-slot>

                <div style="font-size:.75rem;color:rgb(107 114 128);margin-bottom:.6rem">
                    NACE / Faaliyet: {{ $ydKunye['nace'] ?: '—' }} · Çalışan: Erkek {{ $ydKunye['erkek'] }} / Kadın {{ $ydKunye['kadin'] }} / Toplam {{ $ydKunye['toplam'] }} | Genç {{ $ydKunye['genc'] }} / Çocuk {{ $ydKunye['cocuk'] }}
                    · Sistemden dolan: <strong>{{ $ydSatirlar->where('otomatik', true)->count() }}</strong> / {{ $ydSatirlar->count() }} satır
                </div>

                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.76rem;min-width:1000px">
                        <tr>
                            <th style="{{ $ydTh }};width:2.5rem">No</th>
                            <th style="{{ $ydTh }};width:9rem">Tarih / Dönem</th>
                            <th style="{{ $ydTh }};width:12rem">Yapılan çalışma</th>
                            <th style="{{ $ydTh }};width:10rem">Yapan / Ünvan</th>
                            <th style="{{ $ydTh }};width:11rem">Yöntem / Kanıt</th>
                            <th style="{{ $ydTh }}">Sonuç ve yorum</th>
                            <th style="{{ $ydTh }};width:3.5rem"></th>
                        </tr>
                        @php $no = 0; @endphp
                        @foreach (($p->degerlendirmeler ?? []) as $di => $d)
                            @continue(($d['tur'] ?? 'calisma') === 'genel')
                            @php $no++; @endphp
                            <tr wire:key="yd-{{ $di }}-{{ md5(json_encode($d)) }}" style="border-bottom:1px solid rgb(107 114 128 / .12);vertical-align:top">
                                <td style="padding:.3rem .5rem">{{ $no }}</td>
                                <td style="padding:.15rem"><input type="text" value="{{ $d['tarih'] ?? '' }}" placeholder="… / … / …" x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'tarih', $event.target.value)" style="{{ $ydGirdi }}"></td>
                                <td style="padding:.3rem .5rem;font-weight:600">{{ $d['calisma'] }}
                                    @if ($d['otomatik'] ?? false)<div style="font-size:.68rem;color:rgb(21 128 61);font-weight:500">● sistemden</div>@elseif ($d['elle'] ?? false)<div style="font-size:.68rem;color:rgb(180 83 9);font-weight:500">✎ elle</div>@else<div style="font-size:.68rem;color:rgb(107 114 128);font-weight:500">kayıt yok — şablon</div>@endif
                                </td>
                                <td style="padding:.15rem"><textarea rows="2" x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'yapan_kisi', $event.target.value)" style="{{ $ydGirdi }}">{{ $d['yapan_kisi'] ?? '' }}</textarea></td>
                                <td style="padding:.15rem"><textarea rows="2" x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'yontem', $event.target.value)" style="{{ $ydGirdi }}">{{ $d['yontem'] ?? '' }}</textarea></td>
                                <td style="padding:.15rem"><textarea rows="3" x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'sonuc', $event.target.value)" style="{{ $ydGirdi }}">{{ $d['sonuc'] ?? '' }}</textarea></td>
                                <td style="padding:.3rem .2rem;white-space:nowrap">
                                    @if (($d['elle'] ?? false) && ! str_starts_with((string) ($d['anahtar'] ?? ''), 'ek_'))
                                        <button type="button" wire:click="degerlendirmeOtomatigeDondur({{ $di }})" title="Sistem kaydına dön" style="color:rgb(15 118 110);cursor:pointer;background:none;border:none">↺</button>
                                    @endif
                                    <button type="button" wire:click="degerlendirmeSil({{ $di }})" wire:confirm="Satır silinsin mi?" class="mehse-sil-dugme">✕</button>
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </div>

                <div style="margin-top:1rem;display:grid;grid-template-columns:1fr auto;gap:.5rem">
                    <input type="text" wire:model="yeniDegerlendirmeCalisma" placeholder="Ek çalışma (şablon dışı)"
                        class="mehse-girdi-kompakt">
                    <x-filament::button size="sm" wire:click="degerlendirmeEkle">+ Çalışma Ekle</x-filament::button>
                </div>

                @if ($ydSatirlar->where('tur', 'genel')->isNotEmpty())
                    <div style="margin-top:1.2rem;font-weight:700;font-size:.85rem">Genel sonuç, iyileştirme kararları ve gelecek yıl önerileri</div>
                    <table style="width:100%;border-collapse:collapse;font-size:.76rem;margin-top:.4rem">
                        @foreach (($p->degerlendirmeler ?? []) as $di => $d)
                            @continue(($d['tur'] ?? 'calisma') !== 'genel')
                            <tr wire:key="ydg-{{ $di }}-{{ md5(json_encode($d)) }}" style="border-bottom:1px solid rgb(107 114 128 / .12);vertical-align:top">
                                <td style="padding:.35rem .5rem;font-weight:600;width:14rem">{{ $d['calisma'] }}@if ($d['otomatik'] ?? false)<div style="font-size:.68rem;color:rgb(21 128 61);font-weight:500">● sistemden</div>@endif</td>
                                <td style="padding:.15rem"><textarea rows="2" x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'sonuc', $event.target.value)" style="{{ $ydGirdi }}">{{ $d['sonuc'] ?? '' }}</textarea></td>
                            </tr>
                        @endforeach
                    </table>
                @endif

                <div style="margin-top:.75rem">
                    <x-filament::button size="xs" color="gray" wire:click="varsayilanaSifirla" wire:confirm="Değerlendirme şablona sıfırlanıp sistem kayıtlarından yeniden doldurulsun mu? Elle yazdıklarınız silinir.">Şablona Sıfırla</x-filament::button>
                </div>
            </x-filament::section>
        @endif
    @else
        <p class="mehse-uyari-not">Devam etmek için bir firma seçin.</p>
    @endif
</x-filament-panels::page>
