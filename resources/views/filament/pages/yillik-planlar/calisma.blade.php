{{-- Yıllık Planlar · calisma sekmesi — yillik-planlar.blade.php'den ayrıştırıldı (M1, 13.12.2026). Üst görünümün değişkenleri (\$p, \$kilit…) @include ile gelir. --}}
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
                        @unless ($this->hekimMi())
                            <x-filament::button size="xs" color="success" outlined icon="heroicon-o-check-circle"
                                wire:click="ayiTopluGerceklestir({{ $calismaSeciliAy ?? $buAyIndeks }})"
                                wire:confirm="{{ \App\Filament\Pages\YillikPlanlar::AYLAR[$calismaSeciliAy ?? $buAyIndeks] }} ayındaki tüm Planlandı (P) faaliyetleri Gerçekleşti (G) olarak işaretlensin mi?">
                                {{ \App\Filament\Pages\YillikPlanlar::AYLAR[$calismaSeciliAy ?? $buAyIndeks] }} Ayını Toplu G Yap
                            </x-filament::button>
                        @endunless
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
                                @unless ($this->hekimMi())
                                    <th rowspan="2" style="{{ $th }};width:4.8rem">İşlem</th>
                                @endunless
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
                                        @if ($this->hekimMi())
                                            <div style="font-weight:600;line-height:1.3;color:inherit">{{ $f['faaliyet'] ?? '' }}</div>
                                        @else
                                            <button type="button" wire:click="faaliyetDuzenleAc({{ $fi }})" title="Satırı düzenlemek için tıklayın"
                                                style="display:block;width:100%;text-align:left;background:none;border:none;padding:0;font-weight:600;line-height:1.3;cursor:pointer;color:inherit">
                                                {{ $f['faaliyet'] ?? '' }}
                                            </button>
                                        @endif
                                        <div style="display:flex;align-items:center;justify-content:space-between;gap:.35rem;flex-wrap:wrap;margin-top:.2rem">
                                            <div style="font-size:.64rem;color:var(--mt-metin-soluk, #64748b)">
                                                <strong>Periyot:</strong> {{ $f['frekans'] ?? '—' }} · <strong>Sorumlu:</strong> {{ $f['sorumlu'] ?? '—' }}
                                            </div>
                                            @unless ($this->hekimMi())
                                                <div style="display:inline-flex;gap:.16rem;flex-wrap:nowrap">
                                                    <button type="button" class="ycp-mini-btn" wire:click="faaliyetPeriyotUygula({{ $fi }}, 'her_ay')" title="Tüm ayları P yap">12A</button>
                                                    <button type="button" class="ycp-mini-btn" wire:click="faaliyetPeriyotUygula({{ $fi }}, 'uc_ay')" title="3 ayda 1 (Mar/Haz/Eyl/Ara)">3A</button>
                                                    <button type="button" class="ycp-mini-btn" wire:click="faaliyetPeriyotUygula({{ $fi }}, 'alti_ay')" title="6 ayda 1 (Mar/Eyl)">6A</button>
                                                    <button type="button" class="ycp-mini-btn" wire:click="faaliyetPeriyotUygula({{ $fi }}, 'yillik')" title="Yılda 1 (Haz)">1Y</button>
                                                </div>
                                            @endunless
                                        </div>
                                    </td>
                                    @foreach (($f['aylar'] ?? array_fill(0, 12, 'bos')) as $ai => $durum)
                                        @php
                                            $kilitli = $ai < $kilit;
                                            $devreDisi = $kilitli || $this->hekimMi();
                                            $hucreler = [
                                                'P' => [$durum !== 'bos', $pRenk, 'Planlandı'],
                                                'G' => [$durum === 'tamamlandi', $gRenk, 'Gerçekleşti'],
                                            ];
                                        @endphp
                                        @foreach ($hucreler as $hucre => [$dolu, $renk, $ad])
                                            <td style="{{ $cizgi }};padding:0;text-align:center;{{ $kilitli ? 'background:rgb(148 163 184 / .16)' : ($ai === $buAyIndeks ? 'background:rgb(37 99 235 / .04)' : '') }}">
                                                <button type="button" @disabled($devreDisi)
                                                    @unless ($devreDisi) wire:click="ayHucresiDegistir('faaliyetler', {{ $fi }}, {{ $ai }}, '{{ $hucre }}')" @endunless
                                                    title="{{ $kilitli ? 'Uzman atanmadan önce — seçilemez' : ($this->hekimMi() ? \App\Models\ZiyaretProgrami::AYLAR[$ai].' — '.$ad : \App\Models\ZiyaretProgrami::AYLAR[$ai].' — '.$ad.($dolu ? ' (kaldırmak için tıklayın)' : '')) }}"
                                                    style="width:100%;min-height:2.1rem;border:none;background:{{ $dolu ? ($hucre === 'G' ? 'rgb(22 163 74 / .18)' : 'rgb(245 158 11 / .2)') : 'transparent' }};color:{{ $renk }};font-weight:800;font-size:.7rem;padding:0;{{ $devreDisi ? 'cursor:default' : 'cursor:pointer' }}">{{ $dolu ? ($hucre === 'G' ? '✓' : 'P') : '' }}@if ($hucre === 'G' && $durum === 'planlandi' && $ai < $sinirAy)<span title="Gecikmiş faaliyet" class="mehse-hata">●</span>@endif</button>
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
                                    @unless ($this->hekimMi())
                                        <td style="{{ $td }};text-align:center;vertical-align:middle;white-space:nowrap;padding-right:.45rem">
                                            <button type="button" wire:click="faaliyetDuzenleAc({{ $fi }})" title="Satırı düzenle" class="ycp-mini-btn">✎</button>
                                            <button type="button" wire:click="faaliyetTasi({{ $fi }}, -1)" title="Yukarı taşı" class="ycp-mini-btn">↑</button>
                                            <button type="button" wire:click="faaliyetTasi({{ $fi }}, 1)" title="Aşağı taşı" class="ycp-mini-btn">↓</button>
                                            <button type="button" wire:click="faaliyetSil({{ $fi }})" wire:confirm="Bu faaliyet plandan silinsin mi?" title="Sil" class="ycp-mini-btn" style="color:var(--mt-tehlike-koyu, #b91c1c);border-color:rgb(220 38 38 / .35)">✕</button>
                                        </td>
                                    @endunless
                                </tr>
                                @if (! $this->hekimMi() && $duzenlenenSatirIndex === $fi)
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

                @unless ($this->hekimMi())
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
                @endunless

                {{-- [B6] Sadeleştirilmiş kurumsal çıktı çubuğu (trafik lambası renkleri kaldırıldı) --}}
                <div style="margin-top:.85rem;padding-bottom:1.25rem;display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
                    <div>
                        @unless ($this->hekimMi())
                            <x-filament::button size="xs" color="gray" outlined wire:click="varsayilanaSifirla" wire:confirm="Çalışma planı standart şablona sıfırlansın mı? İşaretlenen P/G'ler silinir.">Varsayılana Sıfırla</x-filament::button>
                        @endunless
                    </div>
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
