{{-- Yıllık Planlar · egitim sekmesi — yillik-planlar.blade.php'den ayrıştırıldı (M1, 13.12.2026). Üst görünümün değişkenleri (\$p, \$kilit…) @include ile gelir. --}}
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
                    @unless ($this->hekimMi())
                        <x-filament::button size="xs" color="success" icon="heroicon-o-arrow-down-on-square-stack" wire:click="mountAction('egitimKatilimdanGuncelle')">
                            Eğitim Katılım'dan 4 Bölümü Güncelle
                        </x-filament::button>
                        @if (\App\Filament\Pages\UzaktanEgitimAtama::canAccess())
                            <x-filament::button size="xs" color="info" icon="heroicon-o-computer-desktop" tag="a" :href="\App\Filament\Pages\UzaktanEgitimAtama::getUrl(['firma' => $this->firmaId])">
                                Online Eğitim Ata →
                            </x-filament::button>
                        @endif
                    @endunless
                    <button type="button" wire:click="$toggle('egitimAnalitikAcik')" class="yep-pill {{ $egitimAnalitikAcik ? 'aktif' : '' }}">
                        📊 {{ $egitimAnalitikAcik ? 'Grafikleri Gizle' : 'Grafikleri Göster' }}
                    </button>
                    @unless ($this->hekimMi())
                        <button type="button" wire:click="$toggle('egitimAyarPanelAcik')" class="yep-pill {{ $egitimAyarPanelAcik ? 'aktif' : '' }}">
                            ⚙️ {{ $egitimAyarPanelAcik ? 'Mod & İş Kalemlerini Gizle' : 'RG Modu & İş Kalemleri ('.count($seciliIsKalemleri).')' }}
                        </button>
                    @endunless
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
            @if (! $this->hekimMi() && ($egitimAyarPanelAcik || ! empty($egitimOzet['uyarilar'])))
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

                @unless ($this->hekimMi())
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
                @endunless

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
                                @unless ($this->hekimMi())
                                    <th style="{{ $th }};width:4.8rem">İşlem</th>
                                @endunless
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
                                        @if ($this->hekimMi())
                                            <div style="font-weight:700;color:var(--mt-metin-koyu, #0f172a);line-height:1.28">{{ $e['konu'] ?? '' }}</div>
                                        @else
                                            <button type="button" wire:click="egitimDuzenleAc({{ $ei }})" title="Satırı düzenlemek için tıklayın"
                                                style="display:block;width:100%;text-align:left;background:none;border:none;padding:0;font-weight:700;color:var(--mt-metin-koyu, #0f172a);line-height:1.28;cursor:pointer">
                                                {{ $e['konu'] ?? '' }}
                                            </button>
                                        @endif
                                        @if (filled($satirHedef))
                                            <div style="font-size:.66rem;color:var(--mt-metin-soluk, #64748b);margin-top:.1rem;line-height:1.25">{{ \Illuminate\Support\Str::limit($satirHedef, 125) }}</div>
                                        @endif
                                    </td>
                                    <td style="{{ $td }};text-align:center;white-space:nowrap">
                                        @if ($this->hekimMi())
                                            @php $ys = $yontemStil[$yontem] ?? $yontemStil['yuz_yuze']; @endphp
                                            <span style="padding:.18rem .52rem;border-radius:9999px;font-size:.68rem;font-weight:700;border:1px solid {{ $ys['kenar'] }};background:{{ $ys['bg'] }};color:{{ $ys['renk'] }}">
                                                {{ $ys['ikon'] }} {{ $ys['etiket'] }}
                                            </span>
                                        @elseif ($zorunluYy)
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
                                        @if ($this->hekimMi())
                                            <span style="font-size:.69rem;color:var(--mt-metin-koyu, #334155)">{{ $egitimYeri }}</span>
                                        @else
                                            <select x-on:change="$wire.egitimYeriGuncelle({{ $ei }}, $event.target.value)"
                                                style="width:100%;font-size:.69rem;padding:.18rem .28rem;border-radius:.38rem;border:1px solid rgb(148 163 184 / .35);background:transparent;color:var(--mt-metin-koyu, #334155)">
                                                @foreach (\App\Support\YillikEgitimPlanlayici::EGITIM_YERLERI as $yerKod => $yerAd)
                                                    <option value="{{ $yerKod }}" @selected($egitimYeri === $yerKod)>{{ $yerAd }}</option>
                                                @endforeach
                                                @if (! array_key_exists($egitimYeri, \App\Support\YillikEgitimPlanlayici::EGITIM_YERLERI))
                                                    <option value="{{ $egitimYeri }}" selected>{{ $egitimYeri }}</option>
                                                @endif
                                            </select>
                                        @endif
                                    </td>
                                    <td style="{{ $td }};text-align:center;color:var(--mt-metin-koyu, #334155);font-weight:700;white-space:nowrap;font-variant-numeric:tabular-nums">{{ $sureMetin }}</td>
                                    <td style="{{ $td }};color:var(--mt-metin, #475569);font-size:.7rem">{{ $e['egitici'] ?? '—' }}</td>
                                    @foreach (($e['aylar'] ?? array_fill(0, 12, 'bos')) as $ai => $durum)
                                        @php
                                            $kilitli = $ai < $kilit;
                                            $devreDisi = $kilitli || $this->hekimMi();
                                            $gecikti = $durum === 'planlandi' && $ai < $sinirAy;
                                            $hucreBg = $kilitli ? 'rgb(148 163 184 / .12)' : ($durum === 'tamamlandi' ? '#10b981' : ($gecikti ? '#ef4444' : ($durum === 'planlandi' ? '#f59e0b' : 'rgb(248 250 252)')));
                                            $hucreRenk = $kilitli ? '#94a3b8' : ($durum === 'bos' ? '#cbd5e1' : '#ffffff');
                                            $hucreKenar = $durum === 'bos' && ! $kilitli ? 'rgb(148 163 184 / .38)' : 'transparent';
                                            $hucreMetin = $kilitli ? '·' : ($durum === 'tamamlandi' ? '✓' : ($gecikti ? '●' : ($durum === 'planlandi' ? 'P' : '')));
                                        @endphp
                                        <td style="{{ $cizgi }};padding:.18rem;text-align:center;vertical-align:middle;{{ $ai === $buAyIndeks ? 'background:rgb(239 246 255 / .5);' : '' }}">
                                            <button type="button" @disabled($devreDisi)
                                                @unless ($devreDisi) wire:click="ayDurumDegistir('egitimler', {{ $ei }}, {{ $ai }})" @endunless
                                                title="{{ $kilitli ? 'Uzman atanmadan önce — seçilemez' : ($this->hekimMi() ? \App\Filament\Pages\YillikPlanlar::AYLAR[$ai].': '.($gecikti ? 'Geciken (P)' : ($etiketler[$durum] ?? $durum)) : \App\Filament\Pages\YillikPlanlar::AYLAR[$ai].': '.($gecikti ? 'Geciken (P)' : ($etiketler[$durum] ?? $durum)).' — değiştirmek için tıklayın') }}"
                                                class="yep-cell"
                                                style="background:{{ $hucreBg }};color:{{ $hucreRenk }};border-color:{{ $hucreKenar }};cursor:{{ $devreDisi ? 'default' : 'pointer' }}">
                                                {{ $hucreMetin }}
                                            </button>
                                        </td>
                                    @endforeach
                                    @unless ($this->hekimMi())
                                        <td style="{{ $td }};text-align:center;white-space:nowrap">
                                            <button type="button" wire:click="egitimDuzenleAc({{ $ei }})" title="Satırı düzenle" style="background:none;border:none;cursor:pointer;color:var(--mt-vurgu, #2563eb);font-size:.78rem;padding:0 2px">✎</button>
                                            <button type="button" wire:click="egitimTasi({{ $ei }}, -1)" title="Yukarı taşı" style="background:none;border:none;cursor:pointer;color:var(--mt-metin-soluk, #64748b);font-size:.72rem;padding:0 1px">↑</button>
                                            <button type="button" wire:click="egitimTasi({{ $ei }}, 1)" title="Aşağı taşı" style="background:none;border:none;cursor:pointer;color:var(--mt-metin-soluk, #64748b);font-size:.72rem;padding:0 1px">↓</button>
                                            @if (($e['kategori'] ?? null) === 'ise_ozgu' && blank($e['kutuphane_anahtari'] ?? null))
                                                <button type="button" wire:click="mountAction('kutuphaneyeKaydet', { index: {{ $ei }} })" title="Kütüphaneye kaydet" style="color:var(--mt-uyari, #b45309);cursor:pointer;background:none;border:none;padding:0 2px">★</button>
                                            @endif
                                            <button type="button" wire:click="egitimSil({{ $ei }})" class="mehse-sil-dugme" title="Satırı sil">✕</button>
                                        </td>
                                    @endunless
                                </tr>
                                @if (! $this->hekimMi() && $duzenlemede)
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

                @unless ($this->hekimMi())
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
                @endunless

                {{-- Alt Aksiyon & Çoklu Çıktı Şeridi --}}
                <div style="margin-top:.85rem;padding-top:.75rem;border-top:1px dashed rgb(148 163 184 / .35);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem">
                    <div style="display:flex;gap:.38rem;flex-wrap:wrap;align-items:center">
                        @unless ($this->hekimMi())
                            <x-filament::button size="xs" color="primary" icon="heroicon-o-queue-list" wire:click="mountAction('iseOzguSec')">İşe Özgü Konuları Seç</x-filament::button>
                            <x-filament::button size="xs" color="info" icon="heroicon-o-sparkles" wire:click="mountAction('aiIseOzguUret')">✨ AI ile 4. Bölümü Planla</x-filament::button>
                            <x-filament::button size="xs" color="success" icon="heroicon-o-building-office-2" wire:click="mountAction('aiTopluFirmaPlanla')">✨ AI Tüm Firmalar</x-filament::button>
                            <x-filament::button size="xs" color="gray" tag="a" :href="\App\Filament\Pages\IseOzguEgitimKonulari::getUrl(['firmaId' => $this->firmaId])">Konu Kütüphanesi</x-filament::button>
                            <x-filament::button size="xs" color="gray" wire:click="varsayilanaSifirla">Varsayılana Sıfırla</x-filament::button>
                        @endunless
                    </div>
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                        <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="mountAction('egitimPdf')">PDF İndir</x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-table-cells" wire:click="mountAction('egitimExcel')">Excel İndir</x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-document-text" wire:click="mountAction('egitimWord')">Word (.docx)</x-filament::button>
                    </div>
                </div>
            </x-filament::section>
