@php
    $renkler = ['bos' => '#374151', 'planlandi' => '#b45309', 'tamamlandi' => '#10b981'];
    $etiketler = ['bos' => 'Boş', 'planlandi' => 'Planlandı', 'tamamlandi' => 'Tamamlandı'];
    $mor = 'var(--mt-vurgu, rgb(37 99 235))';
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

    @if ($p && $kilit > 0 && $kilit < 12)
        @php
            $tamAylar = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
            $kilitAyAdi = $tamAylar[$kilit] ?? \App\Filament\Pages\YillikPlanlar::AYLAR[$kilit];
        @endphp
        <div style="border:1px solid rgb(245 158 11 / .4);background:rgb(245 158 11 / .08);border-radius:.6rem;padding:.6rem .85rem;font-size:.8rem;color:var(--mt-uyari, #b45309)">
            ⚠ Bu firmanın sözleşme başlangıcı (atanmış uzman tarihi) <strong>{{ $kilitAyAdi }}</strong> ayı — önceki aylar planda seçilemez ve otomatik doldurulmaz.
        </div>
    @elseif ($p && $kilit >= 12)
        <div style="border:1px solid rgb(239 68 68 / .4);background:rgb(239 68 68 / .08);border-radius:.6rem;padding:.6rem .85rem;font-size:.8rem;color:var(--mt-tehlike-koyu, #b91c1c)">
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
                $pRenk = 'var(--mt-uyari, #b45309)';
                $gRenk = 'var(--mt-basari, #15803d)';
                $anaKonular = collect($p->faaliyetler ?? [])->pluck('ana_konu')->filter()->unique()->values();
            @endphp

            <style>
                .ycp-card { background: var(--mt-yuzey, #fff); border: 1px solid rgb(148 163 184 / .28); border-radius: .85rem; padding: .9rem 1.05rem; box-shadow: 0 1px 3px rgb(15 23 42 / .04); }
                .dark .ycp-card { background: rgb(24 24 27 / .88); border-color: rgb(255 255 255 / .1); }
                .ycp-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: .75rem; margin-bottom: .9rem; }
                .ycp-kpi { background: var(--mt-yuzey, #fff); border: 1px solid rgb(148 163 184 / .26); border-top: 3px solid var(--mt-vurgu, #2563eb); border-radius: .8rem; padding: .75rem .95rem; }
                .dark .ycp-kpi { background: rgb(24 24 27 / .88); border-color: rgb(255 255 255 / .1); }
                .ycp-sticky-1 { position: sticky; left: 0; z-index: 3; background: var(--mt-yuzey, #fff); }
                .ycp-sticky-2 { position: sticky; left: 2.2rem; z-index: 3; background: var(--mt-yuzey, #fff); box-shadow: 3px 0 6px -3px rgb(15 23 42 / .12); }
                .dark .ycp-sticky-1, .dark .ycp-sticky-2 { background: rgb(24 24 27); }
                .ycp-th-sticky { background: rgb(241 245 249) !important; z-index: 5 !important; }
                .dark .ycp-th-sticky { background: rgb(39 39 42) !important; }
                .ycp-bar-col { display: flex; flex-direction: column; align-items: center; gap: .25rem; cursor: pointer; padding: .35rem .2rem; border-radius: .55rem; border: 1px solid transparent; transition: background .15s, border-color .15s; }
                .ycp-bar-col:hover { background: rgb(37 99 235 / .06); }
                .ycp-bar-col.is-active { background: rgb(37 99 235 / .1); border-color: var(--mt-vurgu, #2563eb); }
                .ycp-pill { display: inline-flex; align-items: center; gap: .3rem; padding: .24rem .62rem; border-radius: 9999px; font-size: .73rem; font-weight: 700; white-space: nowrap; }
                .ycp-mini-btn { padding: .16rem .38rem; border-radius: .35rem; border: 1px solid rgb(100 116 139 / .45); background: var(--mt-yuzey, #fff); font-size: .64rem; font-weight: 700; cursor: pointer; color: var(--mt-metin-koyu, #334155); line-height: 1.2; }
                .dark .ycp-mini-btn { background: rgb(39 39 42); color: var(--mt-kenar, #e2e8f0); border-color: rgb(148 163 184 / .35); }
                .ycp-mini-btn:hover { background: rgb(37 99 235 / .1); border-color: var(--mt-vurgu, #2563eb); color: var(--mt-vurgu, #1d4ed8); }
                /* [B6] İç dikey kaydırma kaldırıldı — yalnız yatay kaydırma + doğal sayfa akışı */
                .ycp-table-wrap { overflow-x: auto; overflow-y: visible; border-radius: .65rem; border: 1px solid rgb(148 163 184 / .3); }
                .ycp-table-wrap thead tr:first-child th { position: sticky; top: 0; z-index: 6; }
                .ycp-table-wrap thead tr:nth-child(2) th { position: sticky; top: 24px; z-index: 6; }
            </style>

            {{-- 1. YALNIZ YILLIK ÇALIŞMA PLANI KPI ŞERİDİ (4 KART) --}}
            <div class="ycp-kpi-grid">
                <div class="ycp-kpi" style="border-top-color:{{ $analiz['oran'] === null ? 'var(--mt-metin-soluk, #64748b)' : ($analiz['oran'] >= 80 ? 'var(--mt-basari, #16a34a)' : ($analiz['oran'] >= 50 ? 'var(--mt-uyari, #d97706)' : 'var(--mt-tehlike, #dc2626)')) }}">
                    <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:var(--mt-metin-soluk, #64748b)">Çalışma Planı Gerçekleşme</div>
                    <div style="display:flex;align-items:baseline;gap:.45rem;margin-top:.2rem">
                        <span style="font-size:1.65rem;font-weight:900;color:{{ $analiz['oran'] === null ? 'var(--mt-metin-soluk, #64748b)' : ($analiz['oran'] >= 80 ? 'var(--mt-basari, #15803d)' : ($analiz['oran'] >= 50 ? 'var(--mt-uyari, #b45309)' : 'var(--mt-tehlike, #dc2626)')) }}">
                            {{ $analiz['oran'] === null ? '—' : '%'.$analiz['oran'] }}
                        </span>
                        <span style="font-size:.73rem;color:var(--mt-metin-soluk, #64748b)">({{ $analiz['gerceklesen'] }} / {{ $analiz['vadesi_gelen'] }} vadesi gelen)</span>
                    </div>
                    <div style="height:6px;border-radius:9999px;background:rgb(148 163 184 / .25);margin-top:.45rem;overflow:hidden">
                        <div style="height:100%;width:{{ (int) ($analiz['oran'] ?? 0) }}%;background:{{ ($analiz['oran'] ?? 0) >= 80 ? 'var(--mt-basari, #16a34a)' : (($analiz['oran'] ?? 0) >= 50 ? 'var(--mt-uyari, #d97706)' : 'var(--mt-tehlike, #dc2626)') }};border-radius:9999px"></div>
                    </div>
                </div>

                <div class="ycp-kpi" style="border-top-color:var(--mt-vurgu, #2563eb)">
                    <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:var(--mt-metin-soluk, #64748b)">Toplam Planlanan (P)</div>
                    <div style="font-size:1.65rem;font-weight:900;color:var(--mt-vurgu-koyu, #1e3a8a);margin-top:.2rem">{{ $analiz['planlanan_toplam'] }}</div>
                    <div style="font-size:.73rem;color:var(--mt-metin-soluk, #64748b)">{{ $analiz['satir_sayisi'] }} faaliyet · {{ count($analiz['kategoriler']) }} ana konu</div>
                </div>

                <div class="ycp-kpi" style="border-top-color:var(--mt-basari, #16a34a)">
                    <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:var(--mt-metin-soluk, #64748b)">Gerçekleşen (G)</div>
                    <div style="font-size:1.65rem;font-weight:900;color:var(--mt-basari, #15803d);margin-top:.2rem">{{ $analiz['gerceklesen'] }}</div>
                    <div style="font-size:.73rem;color:var(--mt-metin-soluk, #64748b)">Yıllık genel ilerleme: {{ $analiz['yillik_oran'] !== null ? '%'.$analiz['yillik_oran'] : '—' }}</div>
                </div>

                <div class="ycp-kpi" style="border-top-color:{{ $analiz['geciken'] > 0 ? 'var(--mt-tehlike, #dc2626)' : 'var(--mt-basari, #16a34a)' }}">
                    <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:var(--mt-metin-soluk, #64748b)">Geciken Faaliyet (●)</div>
                    <div style="font-size:1.65rem;font-weight:900;color:{{ $analiz['geciken'] > 0 ? 'var(--mt-tehlike, #dc2626)' : 'var(--mt-basari, #15803d)' }};margin-top:.2rem">{{ $analiz['geciken'] }}</div>
                    <div style="font-size:.73rem;color:var(--mt-metin-soluk, #64748b)">{{ $analiz['geciken'] > 0 ? 'Vadesi geçmiş açık P hücresi' : 'Tüm vadesi gelenler tamamlandı' }}</div>
                </div>
            </div>

            {{-- 2. YASAL KÜNYE, 31 ARALIK GEÇERLİLİK, KURUL ONAYI & MEVZUAT REHBERİ ŞERİDİ --}}
            <div class="ycp-card" style="margin-bottom:.9rem;padding:.65rem .95rem;display:flex;align-items:center;justify-content:space-between;gap:.65rem;flex-wrap:wrap">
                <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;font-size:.77rem">
                    <span class="ycp-pill" style="background:rgb(37 99 235 / .1);color:var(--mt-vurgu, #1d4ed8)">{{ $belgeNo }}</span>
                    <span class="ycp-pill" style="background:rgb(15 23 42 / .07);color:inherit">Geçerlilik Sonu: 31.12.{{ $yil }}</span>
                    @if ($kurulOnay)
                        <span class="ycp-pill" style="background:{{ str_contains($kurulOnay, 'bekleniyor') ? 'rgb(245 158 11 / .14)' : 'rgb(22 163 74 / .12)' }};color:{{ str_contains($kurulOnay, 'bekleniyor') ? 'var(--mt-uyari-koyu, #92400e)' : 'var(--mt-basari-koyu, #166534)' }}">{{ $kurulOnay }}</span>
                    @endif
                    <span class="ycp-pill" style="background:rgb(148 163 184 / .14);color:var(--mt-metin, #475569);font-family:monospace">SHA-256: {{ $belgeHashKisa }}</span>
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
                    <div style="font-weight:800;font-size:.88rem;color:var(--mt-vurgu-koyu, #1e3a8a);margin-bottom:.5rem">6331 Sayılı Kanun & Yönetmelikler — Yıllık Çalışma Planı Müfettiş Kontrol Listesi</div>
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
                                <div style="font-size:.72rem;color:var(--mt-metin-soluk, #64748b)">Aya tıklayarak tabloyu o aya filtreleyebilirsiniz</div>
                            </div>
                            <div style="display:flex;gap:.5rem;font-size:.7rem;font-weight:700">
                                <span style="color:var(--mt-uyari, #d97706)">■ Planlı</span>
                                <span style="color:var(--mt-basari, #16a34a)">■ Gerçekleşen</span>
                                <span style="color:var(--mt-tehlike, #dc2626)">■ Geciken</span>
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
                                    <span style="font-size:.62rem;font-weight:700;color:{{ $kilitAy ? 'var(--mt-metin-silik, #94a3b8)' : ($a['geciken'] > 0 ? 'var(--mt-tehlike, #dc2626)' : 'var(--mt-metin-soluk, #64748b)') }}">{{ $kilitAy ? '—' : ($a['planlanan'] ?: '') }}</span>
                                    <div style="display:flex;align-items:flex-end;gap:2px;height:86px">
                                        @if ($kilitAy)
                                            <div style="width:18px;height:4px;border-radius:2px;background:var(--mt-kenar-koyu, #cbd5e1)"></div>
                                        @else
                                            <div style="width:9px;height:{{ $a['planlanan'] > 0 ? max(4, $pYuk) : 0 }}px;border-radius:3px 3px 0 0;background:{{ $a['geciken'] > 0 ? 'var(--mt-tehlike-kenar, #fca5a5)' : 'var(--mt-uyari-parlak, #fbbf24)' }}"></div>
                                            <div style="width:9px;height:{{ $a['gerceklesen'] > 0 ? max(4, $gYuk) : 0 }}px;border-radius:3px 3px 0 0;background:var(--mt-basari, #16a34a)"></div>
                                        @endif
                                    </div>
                                    <span style="font-size:.66rem;font-weight:{{ $a['ay'] === $buAyIndeks || $seciliMi ? 800 : 600 }};color:{{ $kilitAy ? 'var(--mt-metin-silik, #94a3b8)' : ($seciliMi ? 'var(--mt-vurgu, #1d4ed8)' : ($a['ay'] === $buAyIndeks ? 'var(--mt-vurgu, #2563eb)' : 'var(--mt-metin, #475569)')) }}">{{ $a['ad'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    {{-- Kategori (Ana Konu) İlerleme Çubukları + Sorumlu Dağılımı --}}
                    <div class="ycp-card" style="display:flex;flex-direction:column;gap:.65rem">
                        <div style="display:flex;justify-content:space-between;align-items:center">
                            <div style="font-weight:800;font-size:.86rem">Kategori & Sorumlu Analizi</div>
                            <span style="font-size:.71rem;color:var(--mt-metin-soluk, #64748b)">Tıklayarak filtreleyin</span>
                        </div>

                        <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.38rem">
                            @foreach ($analiz['sorumlular'] as $rolAd => $rVeri)
                                @php $aktifS = $calismaSorumlu === $rolAd; @endphp
                                <button type="button" wire:click="$set('calismaSorumlu', '{{ $aktifS ? '' : $rolAd }}')"
                                    class="ycp-pill"
                                    style="justify-content:space-between;cursor:pointer;border:1px solid {{ $aktifS ? 'var(--mt-vurgu, #2563eb)' : 'rgb(148 163 184 / .35)' }};background:{{ $aktifS ? 'var(--mt-vurgu, #2563eb)' : 'transparent' }};color:{{ $aktifS ? '#fff' : 'inherit' }};font-size:.7rem">
                                    <span>{{ $rolAd }}</span>
                                    <span>{{ $rVeri['gerceklesen'] }}/{{ $rVeri['planlanan'] }}@if ($rVeri['geciken'] > 0) <strong style="color:{{ $aktifS ? 'var(--mt-tehlike-kenar, #fecaca)' : 'var(--mt-tehlike, #dc2626)' }}">({{ $rVeri['geciken'] }}!)</strong>@endif</span>
                                </button>
                            @endforeach
                        </div>

                        <div style="max-height:175px;overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:.4rem .6rem;padding-right:.25rem">
                            @foreach ($analiz['kategoriler'] as $kat)
                                @php $aktifK = $calismaAnaKonu === $kat['ad']; $kOran = (int) ($kat['oran'] ?? 0); @endphp
                                <button type="button" wire:click="$set('calismaAnaKonu', '{{ $aktifK ? '' : addslashes($kat['ad']) }}')"
                                    style="text-align:left;background:{{ $aktifK ? 'rgb(37 99 235 / .08)' : 'rgb(248 250 252 / .6)' }};border:1px solid {{ $aktifK ? 'var(--mt-vurgu, #2563eb)' : 'rgb(148 163 184 / .2)' }};border-radius:.45rem;padding:.3rem .45rem;cursor:pointer">
                                    <div style="display:flex;justify-content:space-between;gap:.3rem;font-size:.67rem;font-weight:700;margin-bottom:.2rem">
                                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $kat['ad'] }}</span>
                                        <span style="color:{{ $kat['geciken'] > 0 ? 'var(--mt-tehlike, #dc2626)' : 'var(--mt-basari, #15803d)' }};white-space:nowrap">{{ $kat['gerceklesen'] }}/{{ $kat['planlanan'] }} (%{{ $kOran }})</span>
                                    </div>
                                    <div style="height:4px;border-radius:9999px;background:rgb(148 163 184 / .24);overflow:hidden">
                                        <div style="height:100%;width:{{ $kOran }}%;background:{{ $kOran >= 80 ? 'var(--mt-basari, #16a34a)' : ($kOran >= 40 ? 'var(--mt-vurgu, #2563eb)' : 'var(--mt-uyari, #d97706)') }};border-radius:9999px"></div>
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
                                style="padding:.3rem .68rem;border-radius:9999px;font-size:.74rem;font-weight:700;cursor:pointer;border:1px solid {{ $af ? 'var(--mt-vurgu, #2563eb)' : 'rgb(148 163 184 / .4)' }};background:{{ $af ? 'var(--mt-vurgu, #2563eb)' : '#fff' }};color:{{ $af ? '#fff' : 'var(--mt-metin-koyu, #334155)' }}">
                                {{ $fad }}
                            </button>
                        @endforeach

                        @if ($calismaSeciliAy !== null || $calismaAnaKonu !== '' || $calismaSorumlu !== '' || $calismaArama !== '' || $calismaFiltre !== 'hepsi')
                            <button type="button" wire:click="calismaFiltreTemizle"
                                style="padding:.28rem .58rem;border-radius:9999px;font-size:.72rem;font-weight:700;cursor:pointer;border:1px solid rgb(220 38 38 / .35);background:rgb(220 38 38 / .07);color:var(--mt-tehlike-koyu, #b91c1c)">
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
                                    <th colspan="2" style="{{ $th }};padding:.25rem .05rem;{{ $ayIdx === $buAyIndeks ? 'background:rgb(37 99 235 / .14);color:var(--mt-vurgu, #1d4ed8)' : '' }}">{{ $ay }}</th>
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
                                    <td style="{{ $td }};text-align:center;font-weight:700;color:var(--mt-metin-soluk, #64748b)">{{ $fi + 1 }}</td>
                                    <td style="{{ $td }}">
                                        {{-- [H7] Kategori rozetleri üstte, 12A/3A/6A/1Y kısayolları sabit alt satırda — tutarlı satır ritmi --}}
                                        <div style="display:flex;align-items:center;gap:.25rem;flex-wrap:wrap;margin-bottom:.16rem">
                                            @if (filled($f['ana_konu'] ?? null))
                                                <span style="display:inline-block;font-size:.6rem;font-weight:800;letter-spacing:.03em;color:var(--mt-vurgu-koyu, #1e40af);background:rgb(37 99 235 / .09);padding:.06rem .38rem;border-radius:9999px">{{ $f['ana_konu'] }}</span>
                                            @endif
                                            @if ($f['elle'] ?? false)
                                                <span style="display:inline-block;font-size:.58rem;font-weight:700;color:var(--mt-uyari, #b45309);background:rgb(217 119 6 / .12);padding:.04rem .34rem;border-radius:9999px">✎ Elle</span>
                                            @endif
                                        </div>
                                        <button type="button" wire:click="faaliyetDuzenleAc({{ $fi }})" title="Satırı düzenlemek için tıklayın"
                                            style="display:block;width:100%;text-align:left;background:none;border:none;padding:0;font-weight:600;line-height:1.3;cursor:pointer;color:inherit">
                                            {{ $f['faaliyet'] ?? '' }}
                                        </button>
                                        <div style="display:flex;align-items:center;justify-content:space-between;gap:.35rem;flex-wrap:wrap;margin-top:.2rem">
                                            <div style="font-size:.64rem;color:var(--mt-metin-soluk, #64748b)">
                                                <strong>Periyot:</strong> {{ $f['frekans'] ?? '—' }} · <strong>Sorumlu:</strong> {{ $f['sorumlu'] ?? '—' }}
                                            </div>
                                            <div style="display:inline-flex;gap:.16rem;flex-wrap:nowrap">
                                                <button type="button" class="ycp-mini-btn" wire:click="faaliyetPeriyotUygula({{ $fi }}, 'her_ay')" title="Tüm ayları P yap">12A</button>
                                                <button type="button" class="ycp-mini-btn" wire:click="faaliyetPeriyotUygula({{ $fi }}, 'uc_ay')" title="3 ayda 1 (Mar/Haz/Eyl/Ara)">3A</button>
                                                <button type="button" class="ycp-mini-btn" wire:click="faaliyetPeriyotUygula({{ $fi }}, 'alti_ay')" title="6 ayda 1 (Mar/Eyl)">6A</button>
                                                <button type="button" class="ycp-mini-btn" wire:click="faaliyetPeriyotUygula({{ $fi }}, 'yillik')" title="Yılda 1 (Haz)">1Y</button>
                                            </div>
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
                                    @php
                                        $kurulMuaf = \App\Models\YillikPlan::kurulMuafMi($f, $this->firma);
                                        $genelDurum = $kurulMuaf ? 'Muaf (<50)' : \App\Models\YillikPlan::faaliyetDurumu($f['aylar'] ?? []);
                                        $durumStil = match ($genelDurum) {
                                            'Gerçekleşti' => 'background:#dcfce7;color:#166534',
                                            'Devam Ediyor' => 'background:#dbeafe;color:#1d4ed8',
                                            'Planlandı' => 'background:#fef3c7;color:#92400e',
                                            'Muaf (<50)' => 'background:#eef2ff;color:#3730a3;border:1px solid #c7d2fe',
                                            default => 'background:#f1f5f9;color:#64748b',
                                        };
                                    @endphp
                                    <td style="{{ $td }};font-size:.64rem;color:var(--mt-metin, #475569);line-height:1.3">
                                        {{ \Illuminate\Support\Str::limit($f['yasal_gereklilik'] ?? '', 95) }}
                                        @if ($kurulMuaf)
                                            <div style="margin-top:.18rem;padding:.18rem .35rem;border-radius:.35rem;background:var(--mt-vurgu-zemin, #eef2ff);color:var(--mt-vurgu-koyu, #3730a3);font-size:.62rem;font-weight:600;line-height:1.25">
                                                ℹ️ {{ \App\Models\YillikPlan::KURUL_MUAF_ACIKLAMA }}
                                            </div>
                                        @endif
                                        @if (filled($f['kayit_notu'] ?? null))
                                            <div style="margin-top:.14rem;color:var(--mt-metin-koyu, #1e293b)"><strong>Not:</strong> {{ $f['kayit_notu'] }}</div>
                                        @endif
                                    </td>
                                    <td style="{{ $td }};text-align:center;vertical-align:middle">
                                        <span style="display:inline-block;padding:.15rem .4rem;border-radius:9999px;font-size:.63rem;font-weight:700;white-space:nowrap;{{ $durumStil }}">{{ $genelDurum }}</span>
                                    </td>
                                    <td style="{{ $td }};text-align:center;vertical-align:middle;white-space:nowrap;padding-right:.45rem">
                                        <button type="button" wire:click="faaliyetDuzenleAc({{ $fi }})" title="Satırı düzenle" class="ycp-mini-btn">✎</button>
                                        <button type="button" wire:click="faaliyetTasi({{ $fi }}, -1)" title="Yukarı taşı" class="ycp-mini-btn">↑</button>
                                        <button type="button" wire:click="faaliyetTasi({{ $fi }}, 1)" title="Aşağı taşı" class="ycp-mini-btn">↓</button>
                                        <button type="button" wire:click="faaliyetSil({{ $fi }})" wire:confirm="Bu faaliyet plandan silinsin mi?" title="Sil" class="ycp-mini-btn" style="color:var(--mt-tehlike-koyu, #b91c1c);border-color:rgb(220 38 38 / .35)">✕</button>
                                    </td>
                                </tr>
                                @if ($duzenlenenSatirIndex === $fi)
                                    <tr>
                                        <td colspan="29" style="padding:.8rem .95rem;background:rgb(37 99 235 / .05);border:2px solid var(--mt-vurgu, #2563eb)">
                                            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.55rem">
                                                <strong style="font-size:.82rem;color:var(--mt-vurgu-koyu, #1e3a8a)">Faaliyet Satırı #{{ $fi + 1 }} — Satır İçi Düzenleme</strong>
                                                <button type="button" wire:click="faaliyetDuzenleIptal" style="border:none;background:none;cursor:pointer;color:var(--mt-metin, #475569);font-weight:700;font-size:.76rem">✕ Kapat</button>
                                            </div>
                                            <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.55rem">
                                                <div>
                                                    <label style="display:block;font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569);margin-bottom:.15rem">ANA KONU</label>
                                                    <input type="text" wire:model="duzenleAnaKonu" list="ana-konu-listesi" class="mehse-girdi-kompakt" style="width:100%">
                                                </div>
                                                <div style="grid-column:span 2">
                                                    <label style="display:block;font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569);margin-bottom:.15rem">PLANLANAN FAALİYET</label>
                                                    <input type="text" wire:model="duzenleFaaliyet" class="mehse-girdi-kompakt" style="width:100%">
                                                </div>
                                                <div>
                                                    <label style="display:block;font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569);margin-bottom:.15rem">PERİYOT</label>
                                                    <input type="text" wire:model="duzenleFrekans" class="mehse-girdi-kompakt" style="width:100%">
                                                </div>
                                                <div>
                                                    <label style="display:block;font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569);margin-bottom:.15rem">SORUMLU</label>
                                                    <input type="text" wire:model="duzenleSorumlu" class="mehse-girdi-kompakt" style="width:100%">
                                                </div>
                                                <div>
                                                    <label style="display:block;font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569);margin-bottom:.15rem">KAYIT / NOT</label>
                                                    <input type="text" wire:model="duzenleKayitNotu" class="mehse-girdi-kompakt" style="width:100%">
                                                </div>
                                                <div style="grid-column:1/-1">
                                                    <label style="display:block;font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569);margin-bottom:.15rem">MEVZUAT DAYANAĞI</label>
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
                                    <td colspan="29" style="padding:1.2rem;text-align:center;color:var(--mt-metin-soluk, #64748b)">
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

                {{-- [B6] Sadeleştirilmiş kurumsal çıktı çubuğu (trafik lambası renkleri kaldırıldı) --}}
                <div style="margin-top:.85rem;padding-bottom:1.25rem;display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
                    <x-filament::button size="xs" color="gray" outlined wire:click="varsayilanaSifirla" wire:confirm="Çalışma planı standart şablona sıfırlansın mı? İşaretlenen P/G'ler silinir.">Varsayılana Sıfırla</x-filament::button>
                    <div style="display:flex;gap:.45rem;flex-wrap:wrap">
                        <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="mountAction('calismaPdf')">
                            PDF İndir (A4 Yatay)
                        </x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-table-cells" wire:click="mountAction('calismaExcel')">
                            Excel İndir (A4 Yatay)
                        </x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-document-text" wire:click="mountAction('calismaWord')">
                            Word (.docx)
                        </x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        @endif

        @if ($sekme === 'egitim')
            @php
                $egitimOzet = \App\Support\YillikEgitimPlanlayici::ozet($p->egitimler ?? [], $this->firma);
                $eAnaliz = $this->egitimAnalizi;
                $filtreliEgitimler = $this->filtreliEgitimler();
                $buAyIndeks = (int) now()->format('n') - 1;
                $sinirAy = $p->gecikmeAyIndeksi();
                $kurulOnay = $p->kurulOnayOzeti();
                $yepBelgeNo = $p->belgeNo('egitim');
                $yepHashKisa = strtoupper(substr($p->egitimBelgeHash(), 0, 14));
                $yontemStil = [
                    'uzaktan' => ['etiket' => 'Online', 'ikon' => '💻', 'bg' => 'rgb(37 99 235 / .12)', 'renk' => '#1d4ed8', 'kenar' => 'rgb(37 99 235 / .38)'],
                    'yuz_yuze' => ['etiket' => 'Yüz Yüze', 'ikon' => '🏫', 'bg' => 'rgb(217 119 6 / .12)', 'renk' => '#b45309', 'kenar' => 'rgb(217 119 6 / .38)'],
                    'karma' => ['etiket' => 'Karma', 'ikon' => '🔀', 'bg' => 'rgb(124 58 237 / .12)', 'renk' => '#6d28d9', 'kenar' => 'rgb(124 58 237 / .38)'],
                ];
                $cizgi = 'border:1px solid rgb(148 163 184 / .28)';
                $th = $cizgi.';padding:.42rem .35rem;font-size:.69rem;font-weight:700;text-align:center;background:rgb(241 245 249)';
                $td = $cizgi.';padding:.38rem .42rem;vertical-align:top';
            @endphp

            <style>
                .yep-card { background: var(--mt-yuzey, #fff); border: 1px solid rgb(148 163 184 / .28); border-radius: .85rem; padding: .9rem 1.05rem; box-shadow: 0 1px 3px rgb(15 23 42 / .04); }
                .dark .yep-card { background: rgb(24 24 27 / .88); border-color: rgb(255 255 255 / .1); }
                .yep-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(195px, 1fr)); gap: .75rem; margin-bottom: .85rem; }
                .yep-kpi { background: var(--mt-yuzey, #fff); border: 1px solid rgb(148 163 184 / .26); border-top: 3px solid var(--mt-vurgu, #2563eb); border-radius: .8rem; padding: .75rem .95rem; }
                .dark .yep-kpi { background: rgb(24 24 27 / .88); border-color: rgb(255 255 255 / .1); }
                .yep-bar-col { display: flex; flex-direction: column; align-items: center; gap: .25rem; cursor: pointer; padding: .35rem .2rem; border-radius: .55rem; border: 1px solid transparent; transition: background .15s, border-color .15s; }
                .yep-bar-col:hover { background: rgb(37 99 235 / .06); }
                .yep-bar-col.aktif { background: rgb(37 99 235 / .1); border-color: rgb(37 99 235 / .45); }
                .yep-pill { padding: .24rem .62rem; border-radius: 9999px; font-size: .73rem; font-weight: 600; cursor: pointer; border: 1px solid rgb(148 163 184 / .38); background: var(--mt-yuzey, #fff); color: var(--mt-metin-koyu, #334155); transition: all .12s; }
                .dark .yep-pill { background: rgb(39 39 42); color: var(--mt-kenar, #e2e8f0); border-color: rgb(255 255 255 / .14); }
                .yep-pill.aktif { background: var(--mt-vurgu-koyu, #1e3a8a); color: #fff; border-color: var(--mt-vurgu-koyu, #1e3a8a); }
                .yep-row:hover { background: rgb(37 99 235 / .035); }
                .yep-cell { width: 1.55rem; height: 1.55rem; border-radius: .35rem; font-size: .68rem; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; border: 1px solid transparent; transition: transform .1s, box-shadow .1s; }
                .yep-cell:not(:disabled):hover { transform: scale(1.08); box-shadow: 0 1px 4px rgb(15 23 42 / .18); }
                .yep-seg { display: inline-flex; border: 1px solid rgb(148 163 184 / .35); border-radius: .45rem; overflow: hidden; background: rgb(248 250 252); }
                .yep-seg button { border: none; background: transparent; padding: .16rem .38rem; font-size: .66rem; font-weight: 700; cursor: pointer; color: var(--mt-metin, #475569); line-height: 1.2; transition: background .12s, color .12s; }
                .yep-seg button + button { border-left: 1px solid rgb(148 163 184 / .25); }
                .yep-seg button.secili-uzaktan { background: var(--mt-vurgu, #1d4ed8); color: #fff; }
                .yep-seg button.secili-yuz_yuze { background: var(--mt-uyari, #b45309); color: #fff; }
                .yep-seg button.secili-karma { background: var(--mt-mor, #6d28d9); color: #fff; }
                .yep-seg button:disabled { opacity: .4; cursor: not-allowed; }
            </style>

            {{-- 1) 4 ADET YEP KPI KARTI --}}
            <div class="yep-kpi-grid">
                <div class="yep-kpi" style="border-top-color:{{ $eAnaliz['oran'] === null ? 'var(--mt-metin-soluk, #64748b)' : ($eAnaliz['oran'] >= 80 ? 'var(--mt-basari, #15803d)' : ($eAnaliz['oran'] >= 50 ? 'var(--mt-uyari, #b45309)' : 'var(--mt-tehlike, #dc2626)')) }}">
                    <div style="font-size:.7rem;font-weight:700;color:var(--mt-metin-soluk, #64748b);text-transform:uppercase;letter-spacing:.03em">Eğitim Gerçekleşme Oranı</div>
                    <div style="display:flex;align-items:baseline;justify-content:space-between;margin-top:.2rem">
                        <span style="font-size:1.55rem;font-weight:800;color:{{ $eAnaliz['oran'] === null ? 'var(--mt-metin-soluk, #64748b)' : ($eAnaliz['oran'] >= 80 ? 'var(--mt-basari, #15803d)' : ($eAnaliz['oran'] >= 50 ? 'var(--mt-uyari, #b45309)' : 'var(--mt-tehlike, #dc2626)')) }}">
                            {{ $eAnaliz['oran'] === null ? '—' : '%'.$eAnaliz['oran'] }}
                        </span>
                        <span style="font-size:.7rem;font-weight:600;color:var(--mt-metin, #475569)">Yıllık: {{ $eAnaliz['yillik_oran'] !== null ? '%'.$eAnaliz['yillik_oran'] : '—' }}</span>
                    </div>
                    <div style="font-size:.71rem;color:var(--mt-metin-soluk, #64748b);margin-top:.15rem">{{ $eAnaliz['gerceklesen'] }} G / {{ $eAnaliz['vadesi_gelen'] }} vadesi gelen ({{ $eAnaliz['planlanan_toplam'] }} P)</div>
                </div>

                <div class="yep-kpi" style="border-top-color:var(--mt-vurgu, #1d4ed8)">
                    <div style="font-size:.7rem;font-weight:700;color:var(--mt-metin-soluk, #64748b);text-transform:uppercase;letter-spacing:.03em">RG 02.04.2026 Toplam Süre</div>
                    <div style="display:flex;align-items:baseline;justify-content:space-between;margin-top:.2rem">
                        <span style="font-size:1.45rem;font-weight:800;color:var(--mt-vurgu-koyu, #1e3a8a)">{{ \App\Support\YillikEgitimPlanlayici::saatMetni($egitimOzet['ilk_toplam']) }}</span>
                        <span style="font-size:.69rem;font-weight:700;color:var(--mt-turkuaz, #0f766e)">{{ $egitimOzet['tehlike_etiketi'] }}</span>
                    </div>
                    <div style="font-size:.71rem;color:var(--mt-metin, #475569);margin-top:.15rem">
                        <strong style="color:var(--mt-vurgu, #1d4ed8)">💻 {{ \App\Support\YillikEgitimPlanlayici::saatMetni($egitimOzet['ilk_online']) }}</strong> Online +
                        <strong style="color:var(--mt-uyari, #b45309)">🏫 {{ \App\Support\YillikEgitimPlanlayici::saatMetni($egitimOzet['ilk_yuz_yuze']) }}</strong> YY
                        · Tekrar {{ \App\Support\YillikEgitimPlanlayici::saatMetni($egitimOzet['tekrar_toplam']) }}
                    </div>
                </div>

                <div class="yep-kpi" style="border-top-color:var(--mt-mor, #7c3aed)">
                    <div style="font-size:.7rem;font-weight:700;color:var(--mt-metin-soluk, #64748b);text-transform:uppercase;letter-spacing:.03em">Konu & Yöntem Dağılımı</div>
                    <div style="font-size:1.45rem;font-weight:800;color:var(--mt-metin-koyu, #1e293b);margin-top:.2rem">{{ $eAnaliz['satir_sayisi'] }} <span style="font-size:.82rem;font-weight:600;color:var(--mt-metin-soluk, #64748b)">Eğitim Konusu</span></div>
                    <div style="font-size:.71rem;color:var(--mt-metin-soluk, #64748b);margin-top:.15rem">
                        <span style="color:var(--mt-vurgu, #1d4ed8);font-weight:700">{{ $eAnaliz['yontemler']['uzaktan']['satir'] }} Online</span> ·
                        <span style="color:var(--mt-uyari, #b45309);font-weight:700">{{ $eAnaliz['yontemler']['yuz_yuze']['satir'] }} Yüz Yüze</span> ·
                        <span style="color:var(--mt-mor, #6d28d9);font-weight:700">{{ $eAnaliz['yontemler']['karma']['satir'] }} Karma</span>
                    </div>
                </div>

                <div class="yep-kpi" style="border-top-color:{{ $eAnaliz['geciken'] > 0 ? 'var(--mt-tehlike, #dc2626)' : 'var(--mt-basari, #15803d)' }}">
                    <div style="font-size:.7rem;font-weight:700;color:var(--mt-metin-soluk, #64748b);text-transform:uppercase;letter-spacing:.03em">Geciken Eğitim</div>
                    <div style="display:flex;align-items:baseline;justify-content:space-between;margin-top:.2rem">
                        <span style="font-size:1.55rem;font-weight:800;color:{{ $eAnaliz['geciken'] > 0 ? 'var(--mt-tehlike, #dc2626)' : 'var(--mt-basari, #15803d)' }}">{{ $eAnaliz['geciken'] }}</span>
                        @if ($eAnaliz['geciken'] > 0)
                            <button type="button" wire:click="$set('egitimFiltre', 'geciken')" style="font-size:.68rem;font-weight:700;color:var(--mt-tehlike, #dc2626);background:rgb(239 68 68 / .1);border:1px solid rgb(239 68 68 / .3);border-radius:9999px;padding:.12rem .5rem;cursor:pointer">Gecikenleri Gör →</button>
                        @endif
                    </div>
                    <div style="font-size:.71rem;color:var(--mt-metin-soluk, #64748b);margin-top:.15rem">Ayı geçmiş bekleyen P hücresi (kırmızı nokta ●)</div>
                </div>
            </div>

            {{-- 2) BELGE KÜNYESİ & RG 02.04.2026 UYUM ŞERİDİ --}}
            <div class="yep-card" style="margin-bottom:.85rem;padding:.62rem .9rem;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.55rem;font-size:.74rem">
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.45rem">
                    <span style="font-weight:800;color:var(--mt-vurgu-koyu, #1e3a8a);background:rgb(37 99 235 / .1);padding:.18rem .55rem;border-radius:9999px">🎓 {{ $yepBelgeNo }}</span>
                    <span style="color:var(--mt-metin, #475569)">Geçerlilik: <strong>31.12.{{ $yil }}</strong></span>
                    @if ($egitimOzet['uyumlu'])
                        <span style="color:var(--mt-basari, #15803d);background:rgb(22 163 74 / .1);padding:.16rem .5rem;border-radius:9999px;font-weight:700">✓ RG 02.04.2026 Uyumlu</span>
                    @else
                        <span style="color:var(--mt-tehlike-koyu, #b91c1c);background:rgb(239 68 68 / .12);padding:.16rem .5rem;border-radius:9999px;font-weight:700">⚠ Mevzuat Uyarısı</span>
                    @endif
                    @if ($kurulOnay)
                        <span style="color:var(--mt-turkuaz, #0f766e);background:rgb(15 118 110 / .1);padding:.16rem .5rem;border-radius:9999px;font-weight:600">🏛️ {{ $kurulOnay }}</span>
                    @endif
                    <span style="font-family:monospace;font-size:.68rem;color:var(--mt-metin-soluk, #64748b)" title="SHA-256 Belge Bütünlük Özeti">SHA-256: {{ $yepHashKisa }}</span>
                </div>
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.35rem">
                    @if (\App\Filament\Pages\UzaktanEgitimAtama::canAccess())
                        <x-filament::button size="xs" color="info" icon="heroicon-o-computer-desktop" tag="a" :href="\App\Filament\Pages\UzaktanEgitimAtama::getUrl(['firma' => $this->firmaId])">
                            Online Eğitim Ata →
                        </x-filament::button>
                    @endif
                    <button type="button" wire:click="$toggle('egitimAnalitikAcik')" class="yep-pill {{ $egitimAnalitikAcik ? 'aktif' : '' }}">
                        📊 {{ $egitimAnalitikAcik ? 'Grafikleri Gizle' : 'Grafikleri Göster' }}
                    </button>
                    <button type="button" wire:click="$toggle('egitimAyarPanelAcik')" class="yep-pill {{ $egitimAyarPanelAcik ? 'aktif' : '' }}">
                        ⚙️ {{ $egitimAyarPanelAcik ? 'Mod & İş Kalemlerini Gizle' : 'RG Modu & İş Kalemleri ('.count($seciliIsKalemleri).')' }}
                    </button>
                </div>
            </div>

            {{-- 3) 12 AYLIK EĞİTİM GRAFİĞİ + 5 BÖLÜM İLERLEME ÇUBUKLARI --}}
            @if ($egitimAnalitikAcik)
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:.8rem;margin-bottom:.85rem">
                    <div class="yep-card">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.55rem;gap:.4rem;flex-wrap:wrap">
                            <div>
                                <div style="font-size:.82rem;font-weight:800;color:var(--mt-metin-koyu, #0f172a)">📅 12 Aylık Eğitim Dağılımı (Planlanan / Gerçekleşen)</div>
                                <div style="font-size:.69rem;color:var(--mt-metin-soluk, #64748b)">Bir aya tıklayarak tabloyu o ayda planlanan eğitimlere filtreleyin</div>
                            </div>
                            @if ($egitimSeciliAy !== null)
                                <button type="button" wire:click="egitimAySec(null)" style="font-size:.68rem;font-weight:700;color:var(--mt-vurgu, #1d4ed8);background:rgb(37 99 235 / .1);border:none;border-radius:9999px;padding:.15rem .5rem;cursor:pointer">
                                    {{ \App\Filament\Pages\YillikPlanlar::AYLAR[$egitimSeciliAy] }} filtresini kaldır ✕
                                </button>
                            @endif
                        </div>
                        <div style="display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:.2rem;align-items:end;height:122px;padding-top:.4rem">
                            @foreach ($eAnaliz['aylik'] as $a)
                                @php
                                    $pYuk = $eAnaliz['max_aylik'] > 0 ? max(4, (int) round(82 * $a['planlanan'] / $eAnaliz['max_aylik'])) : 4;
                                    $gYuk = $eAnaliz['max_aylik'] > 0 ? (int) round(82 * $a['gerceklesen'] / $eAnaliz['max_aylik']) : 0;
                                    $seciliMi = $egitimSeciliAy === $a['ay'];
                                @endphp
                                <div wire:click="egitimAySec({{ $a['ay'] }})" class="yep-bar-col {{ $seciliMi ? 'aktif' : '' }}"
                                    title="{{ $a['ad'] }}: {{ $a['planlanan'] }} Planlı, {{ $a['gerceklesen'] }} Gerçekleşen{{ $a['geciken'] ? ', '.$a['geciken'].' Geciken' : '' }}">
                                    <div style="font-size:.62rem;font-weight:700;color:{{ $a['geciken'] > 0 ? 'var(--mt-tehlike, #dc2626)' : 'var(--mt-metin, #475569)' }}">{{ $a['planlanan'] ?: '' }}</div>
                                    <div style="display:flex;align-items:flex-end;gap:2px;height:82px">
                                        <div style="width:9px;height:{{ $a['planlanan'] ? $pYuk : 2 }}px;background:{{ $a['geciken'] > 0 ? 'var(--mt-tehlike-parlak, #f87171)' : 'var(--mt-uyari-parlak, #f59e0b)' }};border-radius:3px 3px 0 0"></div>
                                        <div style="width:9px;height:{{ $gYuk ?: 2 }}px;background:{{ $gYuk ? 'var(--mt-basari-parlak, #10b981)' : 'rgb(148 163 184 / .25)' }};border-radius:3px 3px 0 0"></div>
                                    </div>
                                    <div style="font-size:.65rem;font-weight:{{ $a['ay'] === $buAyIndeks ? '800' : '600' }};color:{{ $a['ay'] === $buAyIndeks ? 'var(--mt-vurgu, #1d4ed8)' : 'var(--mt-metin-soluk, #64748b)' }}">{{ $a['ad'] }}</div>
                                </div>
                            @endforeach
                        </div>
                        <div style="display:flex;gap:.85rem;justify-content:center;margin-top:.4rem;font-size:.68rem;color:var(--mt-metin-soluk, #64748b)">
                            <span><span style="display:inline-block;width:8px;height:8px;background:var(--mt-uyari-parlak, #f59e0b);border-radius:2px;margin-right:3px"></span>Planlanan (P)</span>
                            <span><span style="display:inline-block;width:8px;height:8px;background:var(--mt-basari-parlak, #10b981);border-radius:2px;margin-right:3px"></span>Gerçekleşen (G)</span>
                            <span><span style="display:inline-block;width:8px;height:8px;background:var(--mt-tehlike-parlak, #f87171);border-radius:2px;margin-right:3px"></span>Geciken Ay</span>
                        </div>
                    </div>

                    <div class="yep-card">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem">
                            <div style="font-size:.82rem;font-weight:800;color:var(--mt-metin-koyu, #0f172a)">📚 5 Bölüm Bazlı Eğitim İlerlemesi</div>
                            @if ($egitimKategoriFiltre !== '')
                                <button type="button" wire:click="$set('egitimKategoriFiltre', '')" style="font-size:.68rem;color:var(--mt-vurgu, #1d4ed8);background:none;border:none;cursor:pointer;font-weight:700">Tüm bölümler</button>
                            @endif
                        </div>
                        <div style="display:flex;flex-direction:column;gap:.45rem">
                            @foreach ($eAnaliz['kategoriler'] as $kat)
                                @php
                                    $oran = $kat['oran'] ?? 0;
                                    $aktifKat = $egitimKategoriFiltre === $kat['kod'];
                                @endphp
                                <div wire:click="$set('egitimKategoriFiltre', '{{ $aktifKat ? '' : $kat['kod'] }}')"
                                    style="cursor:pointer;padding:.28rem .45rem;border-radius:.45rem;background:{{ $aktifKat ? 'rgb(37 99 235 / .09)' : 'rgb(248 250 252)' }};border:1px solid {{ $aktifKat ? 'rgb(37 99 235 / .4)' : 'rgb(148 163 184 / .2)' }}">
                                    <div style="display:flex;justify-content:space-between;font-size:.71rem;margin-bottom:.2rem;gap:.35rem">
                                        <span style="font-weight:700;color:var(--mt-metin-koyu, #1e293b);overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $kat['ad'] }} <span style="font-weight:500;color:var(--mt-metin-soluk, #64748b)">({{ $kat['satir'] }} konu · {{ \App\Support\YillikEgitimPlanlayici::saatMetni($kat['saat']) }})</span></span>
                                        <span style="font-weight:800;color:{{ $oran >= 80 ? 'var(--mt-basari, #15803d)' : ($oran >= 50 ? 'var(--mt-uyari, #b45309)' : 'var(--mt-metin, #475569)') }};white-space:nowrap">{{ $kat['gerceklesen'] }}/{{ $kat['planlanan'] }} ({{ $kat['oran'] !== null ? '%'.$kat['oran'] : '—' }})</span>
                                    </div>
                                    <div style="height:5px;border-radius:9999px;background:rgb(148 163 184 / .25);overflow:hidden">
                                        <div style="height:100%;width:{{ min(100, $oran) }}%;background:{{ $oran >= 80 ? 'var(--mt-basari-parlak, #10b981)' : ($oran >= 50 ? 'var(--mt-uyari-parlak, #f59e0b)' : 'var(--mt-vurgu-parlak, #3b82f6)') }};border-radius:9999px"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            {{-- 4) DARALTILABİLİR RG 02.04.2026 MODU, 4. BÖLÜM GRUP & İŞ KALEMLERİ PANELİ --}}
            @if ($egitimAyarPanelAcik || ! empty($egitimOzet['uyarilar']))
                <div style="border:1px solid {{ $egitimOzet['uyumlu'] ? 'rgb(34 197 94 / .35)' : 'rgb(239 68 68 / .45)' }};background:{{ $egitimOzet['uyumlu'] ? 'rgb(34 197 94 / .04)' : 'rgb(239 68 68 / .06)' }};border-radius:.85rem;padding:.85rem 1rem;margin-bottom:.85rem">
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

                    @if ($egitimAyarPanelAcik)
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
                                <span style="font-size:.72rem;font-weight:700;padding:.18rem .55rem;border-radius:9999px;background:rgb(180 83 9 / .12);color:var(--mt-uyari-koyu, #92400e)">🔒 Yalnız Bu Firmaya Özel</span>
                                <x-filament::button size="xs" color="gray" wire:click="firmaOzelDurumuDegistir(false)">Gruba Geri Aç</x-filament::button>
                            @else
                                <x-filament::button size="xs" color="warning" outlined wire:click="firmaOzelDurumuDegistir(true)">
                                    🔒 Yalnız Bu Firmaya Özel Kilitle
                                </x-filament::button>
                            @endif
                        </div>

                        <div style="margin-top:.65rem;padding-top:.6rem;border-top:1px dashed rgb(100 116 139 / .25)">
                            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.45rem;margin-bottom:.45rem">
                                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.4rem">
                                    <span style="font-size:.76rem;font-weight:700;color:rgb(15 23 42)">🏗️ İşyerinde Yapılan İş Kalemleri</span>
                                    <span style="font-size:.71rem;color:rgb(100 116 139)">(Seçtikleriniz firmanın 4. Bölümünü ve Eğitim Katılım ekip butonlarını kurar)</span>
                                </div>
                                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.4rem">
                                    <button type="button" wire:click="$toggle('tumIsKalemleriniGoster')"
                                        style="font-size:.72rem;color:var(--mt-vurgu, #2563eb);text-decoration:underline;background:none;border:none;cursor:pointer">
                                        {{ $tumIsKalemleriniGoster ? 'Yalnız bu sektörün iş kalemlerini göster' : 'Diğer sektör iş kalemlerini göster' }}
                                    </button>
                                    <x-filament::button size="xs" color="success" icon="heroicon-o-check-circle" wire:click="isKalemleriniPlanaUygula">
                                        Seçili İş Kalemlerini 4. Bölüme Uygula ({{ count($seciliIsKalemleri) }})
                                    </x-filament::button>
                                </div>
                            </div>

                            @php $anaGrupAd = $this->anaIsKalemiGrubu; @endphp
                            @foreach ($this->isKalemiGruplari as $grupAdi => $kalemler)
                                @php
                                    $buGruptaSecili = collect(array_keys($kalemler))->contains(fn ($a) => in_array($a, $seciliIsKalemleri, true));
                                    $goster = $tumIsKalemleriniGoster || $grupAdi === $anaGrupAd || $buGruptaSecili;
                                @endphp
                                @if ($goster)
                                    <div style="margin-bottom:.4rem">
                                        <div style="font-size:.7rem;font-weight:700;color:rgb(71 85 105);margin-bottom:.25rem">
                                            {{ $grupAdi }}@if ($grupAdi === $anaGrupAd) <span style="font-weight:600;color:var(--mt-turkuaz, #0f766e)">· Öncelikli Grup</span>@endif
                                        </div>
                                        <div style="display:flex;flex-wrap:wrap;gap:.3rem">
                                            @foreach ($kalemler as $kAnahtar => $kVeri)
                                                @php
                                                    $aktif = in_array($kAnahtar, $seciliIsKalemleri, true);
                                                    $otomatikSantiye = $kAnahtar === \App\Support\IsKalemiKutuphanesi::SANTIYE_GENEL_ANAHTAR;
                                                @endphp
                                                <button type="button" wire:click="isKalemiToggle('{{ $kAnahtar }}')"
                                                    title="{{ $kVeri['egitim_konusu'] }}"
                                                    style="padding:.22rem .58rem;border-radius:9999px;cursor:pointer;font-size:.73rem;font-weight:{{ $aktif ? '700' : '500' }};border:1px solid {{ $aktif ? 'var(--mt-basari-koyu, #047857)' : 'rgb(107 114 128 / .35)' }};background:{{ $aktif ? 'rgb(16 185 129 / .14)' : '#fff' }};color:{{ $aktif ? 'var(--mt-basari-koyu, #065f46)' : 'var(--mt-metin-koyu, #334155)' }}">
                                                    {{ $aktif ? '✓ ' : '+ ' }}{{ $kVeri['ad'] }}@if ($otomatikSantiye) <span style="margin-left:.2rem;font-size:.65rem;padding:.05rem .35rem;border-radius:9999px;background:rgb(217 119 6 / .15);color:var(--mt-uyari-koyu, #92400e)">Otomatik</span>@endif
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @endif

                    @if (! empty($egitimOzet['uyarilar']))
                        <ul style="margin:.55rem 0 0;padding-left:1.1rem;font-size:.75rem;color:var(--mt-tehlike-koyu, #b91c1c)">
                            @foreach ($egitimOzet['uyarilar'] as $uyari)
                                <li>{{ $uyari }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            {{-- 5) ANA EĞİTİM MATRİSİ (İSGNET Online/Yüz Yüze/Karma + Eğitim Yeri + İSG Pratik 12 Ay P/G) --}}
            <x-filament::section icon="heroicon-o-academic-cap" icon-color="primary">
                <x-slot name="heading">
                    Yıllık Eğitim Planı — {{ $yil }}
                    <span style="font-weight:500;font-size:.75rem;color:rgb(100 116 139)">
                        ({{ count($filtreliEgitimler) }} / {{ $eAnaliz['satir_sayisi'] }} konu · İSGNET satır içi Online / Yüz Yüze / Karma + Eğitim Yeri)
                    </span>
                </x-slot>

                {{-- Filtre, Arama & İSGNET/İSG Pratik Hızlı Aksiyon Şeridi --}}
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.65rem">
                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.32rem">
                        <button type="button" wire:click="$set('egitimFiltre', 'hepsi')" class="yep-pill {{ $egitimFiltre === 'hepsi' ? 'aktif' : '' }}">Hepsi ({{ $eAnaliz['satir_sayisi'] }})</button>
                        <button type="button" wire:click="$set('egitimFiltre', 'uzaktan')" class="yep-pill {{ $egitimFiltre === 'uzaktan' ? 'aktif' : '' }}" style="{{ $egitimFiltre === 'uzaktan' ? 'background:var(--mt-vurgu, #1d4ed8);border-color:var(--mt-vurgu, #1d4ed8)' : 'color:var(--mt-vurgu, #1d4ed8)' }}">💻 Online ({{ $eAnaliz['yontemler']['uzaktan']['satir'] }})</button>
                        <button type="button" wire:click="$set('egitimFiltre', 'yuz_yuze')" class="yep-pill {{ $egitimFiltre === 'yuz_yuze' ? 'aktif' : '' }}" style="{{ $egitimFiltre === 'yuz_yuze' ? 'background:var(--mt-uyari, #b45309);border-color:var(--mt-uyari, #b45309)' : 'color:var(--mt-uyari, #b45309)' }}">🏫 Yüz Yüze ({{ $eAnaliz['yontemler']['yuz_yuze']['satir'] }})</button>
                        <button type="button" wire:click="$set('egitimFiltre', 'karma')" class="yep-pill {{ $egitimFiltre === 'karma' ? 'aktif' : '' }}" style="{{ $egitimFiltre === 'karma' ? 'background:var(--mt-mor, #6d28d9);border-color:var(--mt-mor, #6d28d9)' : 'color:var(--mt-mor, #6d28d9)' }}">🔀 Karma ({{ $eAnaliz['yontemler']['karma']['satir'] }})</button>
                        <button type="button" wire:click="$set('egitimFiltre', 'geciken')" class="yep-pill {{ $egitimFiltre === 'geciken' ? 'aktif' : '' }}" style="{{ $egitimFiltre === 'geciken' ? 'background:var(--mt-tehlike, #dc2626);border-color:var(--mt-tehlike, #dc2626)' : ($eAnaliz['geciken'] > 0 ? 'color:var(--mt-tehlike, #dc2626);border-color:rgb(239 68 68 / .4)' : '') }}">● Gecikenler ({{ $eAnaliz['geciken'] }})</button>
                        <button type="button" wire:click="$set('egitimFiltre', 'bu_ay')" class="yep-pill {{ $egitimFiltre === 'bu_ay' ? 'aktif' : '' }}">Bu Ay ({{ \App\Filament\Pages\YillikPlanlar::AYLAR[$buAyIndeks] }})</button>
                    </div>

                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.35rem">
                        <input type="text" wire:model.live.debounce.250ms="egitimArama" placeholder="Konu, eğitici, yer ara…"
                            class="mehse-girdi-kompakt" style="width:170px;font-size:.74rem">
                        <select wire:model.live="egitimKategoriFiltre" class="mehse-girdi-kompakt" style="width:155px;font-size:.73rem">
                            <option value="">Tüm Bölümler</option>
                            @foreach ($egitimKategorileri as $katKod => $katAd)
                                <option value="{{ $katKod }}">{{ $katAd }}</option>
                            @endforeach
                        </select>
                        @if ($egitimFiltre !== 'hepsi' || $egitimArama !== '' || $egitimKategoriFiltre !== '' || $egitimSeciliAy !== null)
                            <button type="button" wire:click="egitimFiltreTemizle" class="yep-pill" style="color:var(--mt-tehlike, #dc2626)">Temizle ✕</button>
                        @endif
                    </div>
                </div>

                {{-- İSGNET Standart Satır + Toplu Online/Yüz Yüze + Bu Ayı G Yap Şeridi --}}
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.4rem;margin-bottom:.65rem;padding:.45rem .65rem;border-radius:.6rem;background:rgb(248 250 252);border:1px solid rgb(148 163 184 / .24)">
                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.35rem">
                        <x-filament::button size="xs" color="info" icon="heroicon-o-plus-circle" wire:click="iseBaslamaEgitimiEkle"
                            title="İşe Başlama Eğitimi (2 saat, zorunlu yüz yüze — Md.7) ve RG 02.04.2026 Bağımlılık/Teknoloji konusunu plana ekler">
                            + İşe Başlama (2s) &amp; Teknoloji Bağımlılığı
                        </x-filament::button>
                        <x-filament::button size="xs" color="primary" outlined wire:click="egitimTopluYontemUygula('uzaktan')"
                            title="Mevzuatça izin verilen tüm konuları tek tıkla Online (LMS) yapar; 4. ve 5. bölüm kilitli kalır">
                            💻 Uygunları Online Yap
                        </x-filament::button>
                        <x-filament::button size="xs" color="warning" outlined wire:click="egitimTopluYontemUygula('yuz_yuze')">
                            🏫 Tümünü Yüz Yüze Yap
                        </x-filament::button>
                    </div>
                    @if ($buAyIndeks >= $kilit && $yil === (int) now()->format('Y'))
                        <x-filament::button size="xs" color="success" outlined icon="heroicon-o-check-circle"
                            wire:click="egitimAyiTopluGerceklestir({{ $buAyIndeks }})"
                            wire:confirm="{{ \App\Filament\Pages\YillikPlanlar::AYLAR[$buAyIndeks] }} ayındaki tüm planlı (P) eğitimler Gerçekleşti (G) işaretlensin mi?">
                            {{ \App\Filament\Pages\YillikPlanlar::AYLAR[$buAyIndeks] }} Ayını Toplu G Yap
                        </x-filament::button>
                    @endif
                </div>

                {{-- 12 Aylık Eğitim Matrisi --}}
                <div style="overflow-x:auto;max-height:70vh;overflow-y:auto;border-radius:.6rem;border:1px solid rgb(148 163 184 / .28)">
                    <table style="width:100%;border-collapse:separate;border-spacing:0;font-size:.73rem;min-width:1180px">
                        <thead style="position:sticky;top:0;z-index:6">
                            <tr>
                                <th style="{{ $th }};width:2rem">#</th>
                                <th style="{{ $th }};min-width:15rem;text-align:left">Eğitim Konusu / Hedef / Katılımcılar</th>
                                <th style="{{ $th }};width:10.5rem">Online / Yüz Yüze / Karma</th>
                                <th style="{{ $th }};width:9.5rem">Eğitim Yeri</th>
                                <th style="{{ $th }};width:4.2rem">Süre</th>
                                <th style="{{ $th }};width:6.8rem;text-align:left">Eğitici</th>
                                @foreach (\App\Filament\Pages\YillikPlanlar::AYLAR as $ai => $ay)
                                    <th style="{{ $th }};width:2.1rem;{{ $ai === $buAyIndeks ? 'background:rgb(219 234 254);color:var(--mt-vurgu-koyu, #1e3a8a);' : '' }}">
                                        {{ $ay }}
                                    </th>
                                @endforeach
                                <th style="{{ $th }};width:4.8rem">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($filtreliEgitimler as $ei => $e)
                                @php
                                    $yontem = (string) ($e['yontem'] ?? 'yuz_yuze');
                                    $katKod = (string) ($e['kategori'] ?? 'diger');
                                    $zorunluYy = \App\Support\YillikEgitimPlanlayici::zorunluYuzYuzeMi($e, $this->firma);
                                    $onSaat = (float) ($e['online_saat'] ?? 0);
                                    $yySaat = (float) ($e['yuz_yuze_saat'] ?? 0);
                                    $sureMetin = $yontem === 'karma' && $onSaat > 0 && $yySaat > 0
                                        ? \App\Support\YillikEgitimPlanlayici::saatSayi($onSaat).'s+' . \App\Support\YillikEgitimPlanlayici::saatSayi($yySaat).'s'
                                        : \App\Support\YillikEgitimPlanlayici::saatMetni($e['sure_saat'] ?? null);
                                    $egitimYeri = filled($e['egitim_yeri'] ?? null)
                                        ? (string) $e['egitim_yeri']
                                        : \App\Support\YillikEgitimPlanlayici::varsayilanEgitimYeri($yontem, $katKod);
                                    $satirHedef = \App\Support\IsKalemiKutuphanesi::hedefOlustur((string) ($e['konu'] ?? ''), $e['hedef'] ?? null);
                                    $duzenlemede = $duzenlenenEgitimIndex === $ei;
                                @endphp
                                <tr class="yep-row" wire:key="egitim-satir-{{ $ei }}">
                                    <td style="{{ $td }};text-align:center;color:var(--mt-metin-soluk, #64748b);font-weight:700">{{ $ei + 1 }}</td>
                                    <td style="{{ $td }}">
                                        <div style="display:flex;align-items:center;gap:.3rem;flex-wrap:wrap;margin-bottom:.12rem">
                                            <span style="font-size:.63rem;font-weight:700;padding:.04rem .4rem;border-radius:9999px;background:rgb(37 99 235 / .09);color:var(--mt-vurgu-koyu, #1e3a8a)">
                                                {{ $egitimKategorileri[$katKod] ?? 'Diğer' }}
                                            </span>
                                            @if (filled($e['hedef_kitle'] ?? null))
                                                <span style="font-size:.63rem;font-weight:700;padding:.04rem .4rem;border-radius:9999px;background:rgb(15 118 110 / .11);color:var(--mt-turkuaz, #0f766e)">👷 {{ $e['hedef_kitle'] }}</span>
                                            @endif
                                            @if ($e['elle'] ?? false)
                                                <span style="font-size:.6rem;font-weight:700;padding:.04rem .36rem;border-radius:9999px;background:rgb(217 119 6 / .12);color:var(--mt-uyari, #b45309)">✎ Elle</span>
                                            @endif
                                        </div>
                                        <button type="button" wire:click="egitimDuzenleAc({{ $ei }})" title="Satırı düzenlemek için tıklayın"
                                            style="display:block;width:100%;text-align:left;background:none;border:none;padding:0;font-weight:700;color:var(--mt-metin-koyu, #0f172a);line-height:1.28;cursor:pointer">
                                            {{ $e['konu'] ?? '' }}
                                        </button>
                                        @if (filled($satirHedef))
                                            <div style="font-size:.66rem;color:var(--mt-metin-soluk, #64748b);margin-top:.1rem;line-height:1.25">{{ \Illuminate\Support\Str::limit($satirHedef, 125) }}</div>
                                        @endif
                                    </td>
                                    <td style="{{ $td }};text-align:center;white-space:nowrap">
                                        @if ($zorunluYy)
                                            <button type="button" wire:click="egitimYontemDegistir({{ $ei }})"
                                                title="RG 02.04.2026 Md.12/3 & Md.7 gereği yüz yüze zorunlu"
                                                style="padding:.18rem .52rem;border-radius:9999px;font-size:.68rem;font-weight:700;border:1px solid rgb(217 119 6 / .4);background:rgb(217 119 6 / .12);color:var(--mt-uyari, #b45309);cursor:not-allowed">
                                                🏫 Yüz Yüze 🔒
                                            </button>
                                        @else
                                            <div class="yep-seg" role="group" aria-label="Eğitim Yöntemi">
                                                <button type="button" wire:click="egitimYontemSec({{ $ei }}, 'uzaktan')"
                                                    class="{{ $yontem === 'uzaktan' ? 'secili-uzaktan' : '' }}" title="Online (Uzaktan LMS)">
                                                    Online
                                                </button>
                                                <button type="button" wire:click="egitimYontemSec({{ $ei }}, 'yuz_yuze')"
                                                    class="{{ $yontem === 'yuz_yuze' ? 'secili-yuz_yuze' : '' }}" title="Yüz Yüze">
                                                    Yüz Yüze
                                                </button>
                                                <button type="button" wire:click="egitimYontemSec({{ $ei }}, 'karma')"
                                                    class="{{ $yontem === 'karma' ? 'secili-karma' : '' }}" title="Karma (Online + Yüz Yüze)">
                                                    Karma
                                                </button>
                                            </div>
                                        @endif
                                    </td>
                                    <td style="{{ $td }}">
                                        <select x-on:change="$wire.egitimYeriGuncelle({{ $ei }}, $event.target.value)"
                                            style="width:100%;font-size:.69rem;padding:.18rem .28rem;border-radius:.38rem;border:1px solid rgb(148 163 184 / .35);background:transparent;color:var(--mt-metin-koyu, #334155)">
                                            @foreach (\App\Support\YillikEgitimPlanlayici::EGITIM_YERLERI as $yerKod => $yerAd)
                                                <option value="{{ $yerKod }}" @selected($egitimYeri === $yerKod)>{{ $yerAd }}</option>
                                            @endforeach
                                            @if (! array_key_exists($egitimYeri, \App\Support\YillikEgitimPlanlayici::EGITIM_YERLERI))
                                                <option value="{{ $egitimYeri }}" selected>{{ $egitimYeri }}</option>
                                            @endif
                                        </select>
                                    </td>
                                    <td style="{{ $td }};text-align:center;color:var(--mt-metin-koyu, #334155);font-weight:700;white-space:nowrap;font-variant-numeric:tabular-nums">{{ $sureMetin }}</td>
                                    <td style="{{ $td }};color:var(--mt-metin, #475569);font-size:.7rem">{{ $e['egitici'] ?? '—' }}</td>
                                    @foreach (($e['aylar'] ?? array_fill(0, 12, 'bos')) as $ai => $durum)
                                        @php
                                            $kilitli = $ai < $kilit;
                                            $gecikti = $durum === 'planlandi' && $ai < $sinirAy;
                                            $hucreBg = $kilitli ? 'rgb(148 163 184 / .12)' : ($durum === 'tamamlandi' ? '#10b981' : ($gecikti ? '#ef4444' : ($durum === 'planlandi' ? '#f59e0b' : 'rgb(248 250 252)')));
                                            $hucreRenk = $kilitli ? '#94a3b8' : ($durum === 'bos' ? '#cbd5e1' : '#ffffff');
                                            $hucreKenar = $durum === 'bos' && ! $kilitli ? 'rgb(148 163 184 / .38)' : 'transparent';
                                            $hucreMetin = $kilitli ? '·' : ($durum === 'tamamlandi' ? '✓' : ($gecikti ? '●' : ($durum === 'planlandi' ? 'P' : '')));
                                        @endphp
                                        <td style="{{ $cizgi }};padding:.18rem;text-align:center;vertical-align:middle;{{ $ai === $buAyIndeks ? 'background:rgb(239 246 255 / .5);' : '' }}">
                                            <button type="button" @disabled($kilitli)
                                                @unless ($kilitli) wire:click="ayDurumDegistir('egitimler', {{ $ei }}, {{ $ai }})" @endunless
                                                title="{{ $kilitli ? 'Uzman atanmadan önce — seçilemez' : (\App\Filament\Pages\YillikPlanlar::AYLAR[$ai].': '.($gecikti ? 'Geciken (P)' : ($etiketler[$durum] ?? $durum)).' — değiştirmek için tıklayın') }}"
                                                class="yep-cell"
                                                style="background:{{ $hucreBg }};color:{{ $hucreRenk }};border-color:{{ $hucreKenar }};cursor:{{ $kilitli ? 'not-allowed' : 'pointer' }}">
                                                {{ $hucreMetin }}
                                            </button>
                                        </td>
                                    @endforeach
                                    <td style="{{ $td }};text-align:center;white-space:nowrap">
                                        <button type="button" wire:click="egitimDuzenleAc({{ $ei }})" title="Satırı düzenle" style="background:none;border:none;cursor:pointer;color:var(--mt-vurgu, #2563eb);font-size:.78rem;padding:0 2px">✎</button>
                                        <button type="button" wire:click="egitimTasi({{ $ei }}, -1)" title="Yukarı taşı" style="background:none;border:none;cursor:pointer;color:var(--mt-metin-soluk, #64748b);font-size:.72rem;padding:0 1px">↑</button>
                                        <button type="button" wire:click="egitimTasi({{ $ei }}, 1)" title="Aşağı taşı" style="background:none;border:none;cursor:pointer;color:var(--mt-metin-soluk, #64748b);font-size:.72rem;padding:0 1px">↓</button>
                                        @if (($e['kategori'] ?? null) === 'ise_ozgu' && blank($e['kutuphane_anahtari'] ?? null))
                                            <button type="button" wire:click="mountAction('kutuphaneyeKaydet', { index: {{ $ei }} })" title="Kütüphaneye kaydet" style="color:var(--mt-uyari, #b45309);cursor:pointer;background:none;border:none;padding:0 2px">★</button>
                                        @endif
                                        <button type="button" wire:click="egitimSil({{ $ei }})" class="mehse-sil-dugme" title="Satırı sil">✕</button>
                                    </td>
                                </tr>
                                @if ($duzenlemede)
                                    <tr wire:key="egitim-duzenle-{{ $ei }}" style="background:rgb(239 246 255 / .8)">
                                        <td colspan="19" style="{{ $cizgi }};padding:.7rem .85rem">
                                            <div style="font-size:.74rem;font-weight:800;color:var(--mt-vurgu-koyu, #1e3a8a);margin-bottom:.45rem">✎ {{ $ei + 1 }}. Eğitim Satırını Düzenle</div>
                                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.45rem;margin-bottom:.45rem">
                                                <div>
                                                    <label style="font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569)">Bölüm</label>
                                                    <select wire:model="duzenleEgitimKategori" class="mehse-girdi-kompakt">
                                                        @foreach ($egitimKategorileri as $kKod => $kAd)
                                                            <option value="{{ $kKod }}">{{ $kAd }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div style="grid-column:span 2">
                                                    <label style="font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569)">Eğitim Konusu</label>
                                                    <input type="text" wire:model="duzenleEgitimKonu" class="mehse-girdi-kompakt">
                                                </div>
                                                <div>
                                                    <label style="font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569)">Eğitim Yöntemi</label>
                                                    <select wire:model="duzenleEgitimYontem" class="mehse-girdi-kompakt">
                                                        @foreach (\App\Support\YillikEgitimPlanlayici::YONTEMLER as $yKod => $yAd)
                                                            <option value="{{ $yKod }}">{{ $yAd }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div>
                                                    <label style="font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569)">Eğitim Yeri</label>
                                                    <input type="text" wire:model="duzenleEgitimYeri" list="yep-yer-onerileri" class="mehse-girdi-kompakt">
                                                </div>
                                                <div>
                                                    <label style="font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569)">Süre (Saat)</label>
                                                    <input type="number" step="0.25" wire:model="duzenleEgitimSure" class="mehse-girdi-kompakt">
                                                </div>
                                                <div>
                                                    <label style="font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569)">Eğitici</label>
                                                    <input type="text" wire:model="duzenleEgitimEgitici" class="mehse-girdi-kompakt">
                                                </div>
                                                <div>
                                                    <label style="font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569)">Katılımcılar / Hedef Kitle</label>
                                                    <input type="text" wire:model="duzenleEgitimHedefKitle" class="mehse-girdi-kompakt">
                                                </div>
                                                <div style="grid-column:span 2">
                                                    <label style="font-size:.66rem;font-weight:700;color:var(--mt-metin, #475569)">Eğitim Hedefi / Not</label>
                                                    <input type="text" wire:model="duzenleEgitimHedef" class="mehse-girdi-kompakt">
                                                </div>
                                            </div>
                                            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:.45rem">
                                                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.3rem;font-size:.69rem">
                                                    <span style="font-weight:700;color:var(--mt-metin, #475569)">Hızlı Periyot:</span>
                                                    <button type="button" wire:click="egitimPeriyotUygula({{ $ei }}, 'aylik')" class="yep-pill">12A (Aylık)</button>
                                                    <button type="button" wire:click="egitimPeriyotUygula({{ $ei }}, 'uc_aylik')" class="yep-pill">3A (Çeyrek)</button>
                                                    <button type="button" wire:click="egitimPeriyotUygula({{ $ei }}, 'alti_aylik')" class="yep-pill">6A (Yarıyıl)</button>
                                                    <button type="button" wire:click="egitimPeriyotUygula({{ $ei }}, 'yillik')" class="yep-pill">1Y (Yıllık)</button>
                                                    <button type="button" wire:click="egitimPeriyotUygula({{ $ei }}, 'temizle')" class="yep-pill" style="color:var(--mt-tehlike, #dc2626)">P Temizle</button>
                                                </div>
                                                <div style="display:flex;gap:.4rem">
                                                    <x-filament::button size="xs" color="gray" wire:click="egitimDuzenleIptal">Vazgeç</x-filament::button>
                                                    <x-filament::button size="xs" color="primary" wire:click="egitimDuzenleKaydet">Kaydet</x-filament::button>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @empty
                                <tr>
                                    <td colspan="19" style="padding:1.4rem;text-align:center;color:var(--mt-metin-soluk, #64748b)">
                                        Aktif filtrelere uyan eğitim konusu bulunamadı.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <datalist id="yep-yer-onerileri">
                    @foreach (\App\Support\YillikEgitimPlanlayici::EGITIM_YERLERI as $yerAd)
                        <option value="{{ $yerAd }}">
                    @endforeach
                </datalist>

                {{-- Yeni Eğitim Satırı Ekleme Formu --}}
                <div style="margin-top:.85rem;display:grid;grid-template-columns:1fr 1.6fr .9fr 1fr .65fr .9fr .9fr auto;gap:.45rem">
                    <select wire:model="yeniEgitimKategori" title="Eğitim planındaki bölüm" class="mehse-girdi-kompakt">
                        @foreach ($egitimKategorileri as $anahtar => $ad)
                            <option value="{{ $anahtar }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                    <input type="text" wire:model="yeniEgitimKonu" placeholder="Eğitim konusu" class="mehse-girdi-kompakt">
                    <select wire:model="yeniEgitimYontem" title="Eğitim şekli" class="mehse-girdi-kompakt">
                        @foreach (\App\Support\YillikEgitimPlanlayici::YONTEMLER as $yKod => $yAd)
                            <option value="{{ $yKod }}">{{ $yAd }}</option>
                        @endforeach
                    </select>
                    <input type="text" wire:model="yeniEgitimYeri" list="yep-yer-onerileri" placeholder="Eğitim yeri (otomatik)" class="mehse-girdi-kompakt">
                    <input type="number" step="0.5" wire:model="yeniEgitimSure" placeholder="Saat" class="mehse-girdi-kompakt">
                    <input type="text" wire:model="yeniEgitimEgitici" placeholder="Eğitici" class="mehse-girdi-kompakt">
                    <input type="text" wire:model="yeniEgitimHedefKitle" placeholder="Katılımcılar" class="mehse-girdi-kompakt">
                    <x-filament::button size="sm" wire:click="egitimEkle">+ Ekle</x-filament::button>
                </div>

                {{-- Alt Aksiyon & Çoklu Çıktı Şeridi --}}
                <div style="margin-top:.85rem;padding-top:.75rem;border-top:1px dashed rgb(148 163 184 / .35);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem">
                    <div style="display:flex;gap:.38rem;flex-wrap:wrap;align-items:center">
                        <x-filament::button size="xs" color="primary" icon="heroicon-o-queue-list" wire:click="mountAction('iseOzguSec')">İşe Özgü Konuları Seç</x-filament::button>
                        <x-filament::button size="xs" color="info" icon="heroicon-o-sparkles" wire:click="mountAction('aiIseOzguUret')">✨ AI ile 4. Bölümü Planla</x-filament::button>
                        <x-filament::button size="xs" color="success" icon="heroicon-o-building-office-2" wire:click="mountAction('aiTopluFirmaPlanla')">✨ AI Tüm Firmalar</x-filament::button>
                        <x-filament::button size="xs" color="gray" tag="a" :href="\App\Filament\Pages\IseOzguEgitimKonulari::getUrl(['firmaId' => $this->firmaId])">Konu Kütüphanesi</x-filament::button>
                        <x-filament::button size="xs" color="gray" wire:click="varsayilanaSifirla">Varsayılana Sıfırla</x-filament::button>
                    </div>
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                        <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="mountAction('egitimPdf')">PDF İndir</x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-table-cells" wire:click="mountAction('egitimExcel')">Excel İndir</x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-document-text" wire:click="mountAction('egitimWord')">Word (.docx)</x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        @endif

        @if ($sekme === 'degerlendirme')
            @php
                $ydKunye = \App\Support\YillikDegerlendirmeVerisi::kunye($this->firma, $yil);
                $ydSatirlar = collect($p->degerlendirmeler ?? []);
                $filtreliYd = $this->filtreliDegerlendirmeler();
                $ycpAnaliz = $p->calismaAnalizi();
                $yepAnaliz = $p->egitimAnalizi();
                $ydrAnaliz = $p->degerlendirmeAnalizi();
                $kurulOnay = $p->kurulOnayOzeti();
                $ydrBelgeNo = $p->belgeNo('degerlendirme');
                $ydrHashKisa = strtoupper(substr($p->degerlendirmeBelgeHash(), 0, 14));
                $ydGirdi = 'width:100%;padding:.32rem .45rem;border-radius:.4rem;border:1px solid rgb(148 163 184 / .36);background:transparent;font-size:.74rem;font-family:inherit;line-height:1.32';
                $ydTh = 'text-align:left;padding:.45rem .5rem;border-bottom:1px solid rgb(148 163 184 / .35);font-size:.72rem;font-weight:700;background:rgb(241 245 249);color:#1e293b';
            @endphp

            <style>
                .ydr-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(195px, 1fr)); gap: .75rem; margin-bottom: .85rem; }
                .ydr-kpi { background: var(--mt-yuzey, #fff); border: 1px solid rgb(148 163 184 / .26); border-top: 3px solid var(--mt-vurgu, #2563eb); border-radius: .8rem; padding: .75rem .95rem; }
                .dark .ydr-kpi { background: rgb(24 24 27 / .88); border-color: rgb(255 255 255 / .1); }
                .ydr-card { background: var(--mt-yuzey, #fff); border: 1px solid rgb(148 163 184 / .28); border-radius: .85rem; padding: .68rem .95rem; margin-bottom: .85rem; }
                .dark .ydr-card { background: rgb(24 24 27 / .88); border-color: rgb(255 255 255 / .1); }
                .ydr-pill { padding: .24rem .62rem; border-radius: 9999px; font-size: .73rem; font-weight: 600; cursor: pointer; border: 1px solid rgb(148 163 184 / .38); background: var(--mt-yuzey, #fff); color: var(--mt-metin-koyu, #334155); }
                .dark .ydr-pill { background: rgb(39 39 42); color: var(--mt-kenar, #e2e8f0); border-color: rgb(255 255 255 / .14); }
                .ydr-pill.aktif { background: var(--mt-vurgu-koyu, #1e3a8a); color: #fff; border-color: var(--mt-vurgu-koyu, #1e3a8a); }
                .ydr-row:hover { background: rgb(37 99 235 / .03); }
            </style>

            {{-- 1) 4 ADET PLAN ↔ GERÇEKLEŞEN YDR KPI KARTI --}}
            <div class="ydr-kpi-grid">
                <div class="ydr-kpi" style="border-top-color:var(--mt-vurgu-koyu, #1e3a8a)">
                    <div style="font-size:.7rem;font-weight:700;color:var(--mt-metin-soluk, #64748b);text-transform:uppercase;letter-spacing:.03em">Yıllık Çalışma Planı (YÇP)</div>
                    <div style="display:flex;align-items:baseline;justify-content:space-between;margin-top:.2rem">
                        <span style="font-size:1.55rem;font-weight:800;color:{{ $ycpAnaliz['oran'] === null ? 'var(--mt-metin-soluk, #64748b)' : ($ycpAnaliz['oran'] >= 80 ? 'var(--mt-basari, #15803d)' : ($ycpAnaliz['oran'] >= 50 ? 'var(--mt-uyari, #b45309)' : 'var(--mt-tehlike, #dc2626)')) }}">
                            {{ $ycpAnaliz['oran'] !== null ? '%'.$ycpAnaliz['oran'] : '—' }}
                        </span>
                        <span style="font-size:.7rem;font-weight:700;color:var(--mt-metin, #475569)">{{ $ycpAnaliz['gerceklesen'] }} G / {{ $ycpAnaliz['planlanan_toplam'] }} P</span>
                    </div>
                    <div style="font-size:.71rem;color:var(--mt-metin-soluk, #64748b);margin-top:.15rem">{{ $ycpAnaliz['satir_sayisi'] }} faaliyet · {{ $ycpAnaliz['geciken'] }} geciken</div>
                </div>

                <div class="ydr-kpi" style="border-top-color:var(--mt-turkuaz, #0f766e)">
                    <div style="font-size:.7rem;font-weight:700;color:var(--mt-metin-soluk, #64748b);text-transform:uppercase;letter-spacing:.03em">Yıllık Eğitim Planı (YEP)</div>
                    <div style="display:flex;align-items:baseline;justify-content:space-between;margin-top:.2rem">
                        <span style="font-size:1.55rem;font-weight:800;color:{{ $yepAnaliz['oran'] === null ? 'var(--mt-metin-soluk, #64748b)' : ($yepAnaliz['oran'] >= 80 ? 'var(--mt-basari, #15803d)' : ($yepAnaliz['oran'] >= 50 ? 'var(--mt-uyari, #b45309)' : 'var(--mt-tehlike, #dc2626)')) }}">
                            {{ $yepAnaliz['oran'] !== null ? '%'.$yepAnaliz['oran'] : '—' }}
                        </span>
                        <span style="font-size:.7rem;font-weight:700;color:var(--mt-metin, #475569)">{{ $yepAnaliz['gerceklesen'] }} G / {{ $yepAnaliz['planlanan_toplam'] }} P</span>
                    </div>
                    <div style="font-size:.71rem;color:var(--mt-metin-soluk, #64748b);margin-top:.15rem">{{ $yepAnaliz['satir_sayisi'] }} konu · {{ $yepAnaliz['geciken'] }} geciken</div>
                </div>

                <div class="ydr-kpi" style="border-top-color:var(--mt-basari, #15803d)">
                    <div style="font-size:.7rem;font-weight:700;color:var(--mt-metin-soluk, #64748b);text-transform:uppercase;letter-spacing:.03em">Sistemden Otomatik Dolan</div>
                    <div style="display:flex;align-items:baseline;justify-content:space-between;margin-top:.2rem">
                        <span style="font-size:1.55rem;font-weight:800;color:var(--mt-basari, #15803d)">{{ $ydrAnaliz['otomatik'] }} <span style="font-size:.85rem;color:var(--mt-metin-soluk, #64748b)">/ {{ $ydrAnaliz['toplam'] }}</span></span>
                        <span style="font-size:.72rem;font-weight:700;color:var(--mt-basari, #15803d)">Doluluk %{{ $ydrAnaliz['doluluk_orani'] }}</span>
                    </div>
                    <div style="font-size:.71rem;color:var(--mt-metin-soluk, #64748b);margin-top:.15rem">14+ İSG modülünden gerçek kayıt verisi</div>
                </div>

                <div class="ydr-kpi" style="border-top-color:var(--mt-uyari, #d97706)">
                    <div style="font-size:.7rem;font-weight:700;color:var(--mt-metin-soluk, #64748b);text-transform:uppercase;letter-spacing:.03em">Elle &amp; Kayıt Bekleyen</div>
                    <div style="display:flex;align-items:baseline;justify-content:space-between;margin-top:.2rem">
                        <span style="font-size:1.45rem;font-weight:800;color:var(--mt-uyari, #b45309)">{{ $ydrAnaliz['elle'] }} <span style="font-size:.78rem;color:var(--mt-metin-soluk, #64748b)">elle</span></span>
                        <span style="font-size:.85rem;font-weight:700;color:var(--mt-metin-soluk, #64748b)">{{ $ydrAnaliz['sablon'] }} şablon</span>
                    </div>
                    <div style="font-size:.71rem;color:var(--mt-metin-soluk, #64748b);margin-top:.15rem">Elle düzenlemeler yenilemede korunur</div>
                </div>
            </div>

            {{-- 2) BELGE KÜNYESİ & HIZLI "VERİLERİMİ GETİR" ŞERİDİ --}}
            <div class="ydr-card" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.55rem;font-size:.74rem">
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.45rem">
                    <span style="font-weight:800;color:var(--mt-vurgu-koyu, #1e3a8a);background:rgb(37 99 235 / .1);padding:.18rem .55rem;border-radius:9999px">📋 {{ $ydrBelgeNo }}</span>
                    <span style="color:var(--mt-metin, #475569)">Dönem: <strong>{{ $ydKunye['donem'] }}</strong></span>
                    <span style="color:var(--mt-metin, #475569)">Çalışan: <strong>E:{{ $ydKunye['erkek'] }} / K:{{ $ydKunye['kadin'] }} / T:{{ $ydKunye['toplam'] }}</strong> (Genç {{ $ydKunye['genc'] }} · Çocuk {{ $ydKunye['cocuk'] }})</span>
                    @if ($kurulOnay)
                        <span style="color:var(--mt-turkuaz, #0f766e);background:rgb(15 118 110 / .1);padding:.16rem .5rem;border-radius:9999px;font-weight:600">🏛️ {{ $kurulOnay }}</span>
                    @endif
                    <span style="font-family:monospace;font-size:.68rem;color:var(--mt-metin-soluk, #64748b)">SHA-256: {{ $ydrHashKisa }}</span>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:.38rem">
                    <x-filament::button size="xs" color="primary" icon="heroicon-o-sparkles" wire:click="degerlendirmeSistemdenHizliYenile">
                        Verilerimi Getir (Sistemden Yenile)
                    </x-filament::button>
                    <x-filament::button size="xs" color="info" outlined icon="heroicon-o-arrow-path" wire:click="mountAction('yillikPlanSenkronizeEt')">
                        Plan ↔ Gerçekleşen İşle
                    </x-filament::button>
                </div>
            </div>

            {{-- 3) YDR ANA TABLO --}}
            <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
                <x-slot name="heading">
                    İSG Yıllık Değerlendirme Raporu — {{ $yil }}
                    <span style="font-weight:500;font-size:.74rem;color:rgb(100 116 139)">({{ count($filtreliYd) }} / {{ $ydrAnaliz['calisma_sayisi'] }} çalışma satırı · NACE: {{ $ydKunye['nace'] ?: '—' }})</span>
                </x-slot>
                <x-slot name="description">Satırlar sistem kayıtlarından otomatik dolar; elle düzelttiğiniz satırlar korunur. Çıktıda görevli adı yazılmaz, imza alanına kaşe basılır.</x-slot>

                {{-- Filtre & Arama --}}
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.45rem;margin-bottom:.65rem">
                    <div style="display:flex;flex-wrap:wrap;gap:.32rem">
                        <button type="button" wire:click="$set('ydFiltre', 'hepsi')" class="ydr-pill {{ $ydFiltre === 'hepsi' ? 'aktif' : '' }}">Hepsi ({{ $ydrAnaliz['calisma_sayisi'] }})</button>
                        <button type="button" wire:click="$set('ydFiltre', 'otomatik')" class="ydr-pill {{ $ydFiltre === 'otomatik' ? 'aktif' : '' }}" style="{{ $ydFiltre === 'otomatik' ? 'background:var(--mt-basari, #15803d);border-color:var(--mt-basari, #15803d)' : 'color:var(--mt-basari, #15803d)' }}">● Sistemden Dolanlar</button>
                        <button type="button" wire:click="$set('ydFiltre', 'elle')" class="ydr-pill {{ $ydFiltre === 'elle' ? 'aktif' : '' }}" style="{{ $ydFiltre === 'elle' ? 'background:var(--mt-uyari, #b45309);border-color:var(--mt-uyari, #b45309)' : 'color:var(--mt-uyari, #b45309)' }}">✎ Elle Düzenlenenler</button>
                        <button type="button" wire:click="$set('ydFiltre', 'sablon')" class="ydr-pill {{ $ydFiltre === 'sablon' ? 'aktif' : '' }}">Şablon / Kayıt Bekleyen</button>
                    </div>
                    <div style="display:flex;align-items:center;gap:.35rem">
                        <input type="text" wire:model.live.debounce.250ms="ydArama" placeholder="Çalışma, yöntem, sonuç ara…" class="mehse-girdi-kompakt" style="width:205px;font-size:.74rem">
                        @if ($ydFiltre !== 'hepsi' || $ydArama !== '')
                            <button type="button" wire:click="ydFiltreTemizle" class="ydr-pill" style="color:var(--mt-tehlike, #dc2626)">Temizle ✕</button>
                        @endif
                    </div>
                </div>

                <div style="overflow-x:auto;max-height:68vh;overflow-y:auto;border-radius:.6rem;border:1px solid rgb(148 163 184 / .28)">
                    <table style="width:100%;border-collapse:separate;border-spacing:0;font-size:.75rem;min-width:1020px">
                        <thead style="position:sticky;top:0;z-index:5">
                            <tr>
                                <th style="{{ $ydTh }};width:2.5rem;text-align:center">No</th>
                                <th style="{{ $ydTh }};width:9rem">Tarih / Dönem</th>
                                <th style="{{ $ydTh }};width:13.5rem">Yapılan çalışma</th>
                                <th style="{{ $ydTh }};width:10rem">Yapan / Ünvan</th>
                                <th style="{{ $ydTh }};width:11.5rem">Yöntem / Kanıt</th>
                                <th style="{{ $ydTh }}">Sonuç ve yorum</th>
                                <th style="{{ $ydTh }};width:3.5rem;text-align:center">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $no = 0; @endphp
                            @forelse ($filtreliYd as $di => $d)
                                @php $no++; @endphp
                                <tr class="ydr-row" wire:key="yd-{{ $ydRevizyon }}-{{ $di }}" style="vertical-align:top">
                                    <td style="padding:.4rem .4rem;text-align:center;color:var(--mt-metin-soluk, #64748b);font-weight:700;border-bottom:1px solid rgb(148 163 184 / .18)">{{ $no }}</td>
                                    <td style="padding:.22rem;border-bottom:1px solid rgb(148 163 184 / .18)"><input type="text" value="{{ $d['tarih'] ?? '' }}" placeholder="… / … / …" x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'tarih', $event.target.value)" style="{{ $ydGirdi }}"></td>
                                    <td style="padding:.22rem;border-bottom:1px solid rgb(148 163 184 / .18)">
                                        <textarea rows="2" x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'calisma', $event.target.value)" style="{{ $ydGirdi }};font-weight:700">{{ $d['calisma'] ?? '' }}</textarea>
                                        <div style="margin-top:.16rem;padding-left:.1rem">
                                            @if ($d['otomatik'] ?? false)
                                                <span style="font-size:.64rem;padding:.06rem .42rem;border-radius:9999px;background:rgb(22 163 74 / .12);color:var(--mt-basari, #15803d);font-weight:700">● Sistemden</span>
                                            @elseif ($d['elle'] ?? false)
                                                <span style="font-size:.64rem;padding:.06rem .42rem;border-radius:9999px;background:rgb(217 119 6 / .13);color:var(--mt-uyari, #b45309);font-weight:700">✎ Elle</span>
                                            @else
                                                <span style="font-size:.64rem;padding:.06rem .42rem;border-radius:9999px;background:rgb(148 163 184 / .16);color:var(--mt-metin, #475569);font-weight:600">Şablon</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td style="padding:.22rem;border-bottom:1px solid rgb(148 163 184 / .18)"><textarea rows="2" x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'yapan_kisi', $event.target.value)" style="{{ $ydGirdi }}">{{ $d['yapan_kisi'] ?? '' }}</textarea></td>
                                    <td style="padding:.22rem;border-bottom:1px solid rgb(148 163 184 / .18)"><textarea rows="2" x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'yontem', $event.target.value)" style="{{ $ydGirdi }}">{{ $d['yontem'] ?? '' }}</textarea></td>
                                    <td style="padding:.22rem;border-bottom:1px solid rgb(148 163 184 / .18)"><textarea rows="3" x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'sonuc', $event.target.value)" style="{{ $ydGirdi }}">{{ $d['sonuc'] ?? '' }}</textarea></td>
                                    <td style="padding:.38rem .25rem;text-align:center;white-space:nowrap;border-bottom:1px solid rgb(148 163 184 / .18)">
                                        @if (($d['elle'] ?? false) && ! str_starts_with((string) ($d['anahtar'] ?? ''), 'ek_'))
                                            <button type="button" wire:click="degerlendirmeOtomatigeDondur({{ $di }})" title="Sistem kaydına dön" style="color:rgb(15 118 110);cursor:pointer;background:none;border:none;font-size:.85rem">↺</button>
                                        @endif
                                        <button type="button" wire:click="degerlendirmeSil({{ $di }})" wire:confirm="Satır silinsin mi?" class="mehse-sil-dugme">✕</button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" style="padding:1.3rem;text-align:center;color:var(--mt-metin-soluk, #64748b)">Aktif filtreye uyan çalışma satırı bulunamadı.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div style="margin-top:.85rem;display:grid;grid-template-columns:1fr auto;gap:.5rem">
                    <input type="text" wire:model="yeniDegerlendirmeCalisma" placeholder="Ek çalışma ekle (şablon dışı)" class="mehse-girdi-kompakt">
                    <x-filament::button size="sm" wire:click="degerlendirmeEkle">+ Çalışma Ekle</x-filament::button>
                </div>

                @if ($ydSatirlar->where('tur', 'genel')->isNotEmpty())
                    <div style="margin-top:1.1rem;padding:.75rem .9rem;border-radius:.7rem;background:rgb(248 250 252);border:1px solid rgb(148 163 184 / .28)">
                        <div style="font-weight:800;font-size:.82rem;color:var(--mt-vurgu-koyu, #1e3a8a);margin-bottom:.45rem">📌 Genel Sonuç, İyileştirme Kararları ve Gelecek Yıl Önerileri</div>
                        <table style="width:100%;border-collapse:collapse;font-size:.75rem">
                            @foreach (($p->degerlendirmeler ?? []) as $di => $d)
                                @continue(($d['tur'] ?? 'calisma') !== 'genel')
                                <tr wire:key="ydg-{{ $ydRevizyon }}-{{ $di }}" style="border-bottom:1px solid rgb(148 163 184 / .18);vertical-align:top">
                                    <td style="padding:.22rem;width:16rem;color:var(--mt-metin-koyu, #0f172a)">
                                        <input type="text" value="{{ $d['calisma'] ?? '' }}" x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'calisma', $event.target.value)" style="{{ $ydGirdi }};font-weight:700">
                                        <div style="margin-top:.14rem;padding-left:.1rem">
                                            @if ($d['otomatik'] ?? false)
                                                <span style="font-size:.64rem;color:var(--mt-basari, #15803d);font-weight:600">● sistemden</span>
                                            @elseif ($d['elle'] ?? false)
                                                <span style="font-size:.64rem;color:var(--mt-uyari, #b45309);font-weight:600">✎ elle</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td style="padding:.22rem"><textarea rows="2" x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'sonuc', $event.target.value)" style="{{ $ydGirdi }}">{{ $d['sonuc'] ?? '' }}</textarea></td>
                                    <td style="padding:.35rem .2rem;width:3rem;text-align:center;white-space:nowrap">
                                        @if ($d['elle'] ?? false)
                                            <button type="button" wire:click="degerlendirmeOtomatigeDondur({{ $di }})" title="Sistem kaydına dön" style="color:rgb(15 118 110);cursor:pointer;background:none;border:none;font-size:.85rem">↺</button>
                                        @endif
                                        <button type="button" wire:click="degerlendirmeSil({{ $di }})" wire:confirm="Satır silinsin mi?" class="mehse-sil-dugme">✕</button>
                                    </td>
                                </tr>
                            @endforeach
                        </table>
                    </div>
                @endif

                <div style="margin-top:.85rem;padding-top:.75rem;border-top:1px dashed rgb(148 163 184 / .35);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem">
                    <x-filament::button size="xs" color="gray" outlined wire:click="varsayilanaSifirla" wire:confirm="Değerlendirme şablona sıfırlanıp sistem kayıtlarından yeniden doldurulsun mu? Elle yazdıklarınız silinir.">Şablona Sıfırla</x-filament::button>
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                        <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="mountAction('pdf')">PDF İndir</x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-table-cells" wire:click="mountAction('degerlendirmeExcel')">Excel İndir</x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-document-text" wire:click="mountAction('degerlendirmeWord')">Word (.docx)</x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        @endif
    @elseif (! $firmaId)
        @include('filament.components.firma-sec-bos')
    @endif
</x-filament-panels::page>
