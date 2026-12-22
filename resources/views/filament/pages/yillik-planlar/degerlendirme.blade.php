{{-- Yıllık Planlar · degerlendirme sekmesi — yillik-planlar.blade.php'den ayrıştırıldı (M1, 13.12.2026). Üst görünümün değişkenleri (\$p, \$kilit…) @include ile gelir. --}}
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
            @if (! empty($ydKunye['donem_uyari']))
                <div role="alert" style="border:1px solid rgb(239 68 68 / .45);border-left:4px solid #dc2626;background:rgb(254 242 242);border-radius:.65rem;padding:.65rem .95rem;margin-bottom:.85rem;font-size:.8rem;color:#991b1b">
                    ⚠ <strong>Dönem Uyarısı:</strong> {{ $ydKunye['donem_uyari'] }}
                </div>
            @endif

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
                @unless ($this->hekimMi())
                    <div style="display:flex;flex-wrap:wrap;gap:.38rem">
                        <x-filament::button size="xs" color="primary" icon="heroicon-o-sparkles" wire:click="degerlendirmeSistemdenHizliYenile">
                            Verilerimi Getir (Sistemden Yenile)
                        </x-filament::button>
                        <x-filament::button size="xs" color="info" outlined icon="heroicon-o-arrow-path" wire:click="mountAction('plandanDegerlendirmeSenkron')">
                            Plan ↔ Gerçekleşen İşle
                        </x-filament::button>
                    </div>
                @endunless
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
                                @unless ($this->hekimMi())
                                    <th style="{{ $ydTh }};width:3.5rem;text-align:center">İşlem</th>
                                @endunless
                            </tr>
                        </thead>
                        <tbody>
                            @php $no = 0; $saltOkunur = $this->hekimMi(); @endphp
                            @forelse ($filtreliYd as $di => $d)
                                @php $no++; @endphp
                                <tr class="ydr-row" wire:key="yd-{{ $ydRevizyon }}-{{ $di }}" style="vertical-align:top">
                                    <td style="padding:.4rem .4rem;text-align:center;color:var(--mt-metin-soluk, #64748b);font-weight:700;border-bottom:1px solid rgb(148 163 184 / .18)">{{ $no }}</td>
                                    <td style="padding:.22rem;border-bottom:1px solid rgb(148 163 184 / .18)"><input type="text" value="{{ $d['tarih'] ?? '' }}" placeholder="… / … / …" @disabled($saltOkunur) @unless ($saltOkunur) x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'tarih', $event.target.value)" @endunless style="{{ $ydGirdi }}"></td>
                                    <td style="padding:.22rem;border-bottom:1px solid rgb(148 163 184 / .18)">
                                        <textarea rows="2" @disabled($saltOkunur) @unless ($saltOkunur) x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'calisma', $event.target.value)" @endunless style="{{ $ydGirdi }};font-weight:700">{{ $d['calisma'] ?? '' }}</textarea>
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
                                    <td style="padding:.22rem;border-bottom:1px solid rgb(148 163 184 / .18)"><textarea rows="2" @disabled($saltOkunur) @unless ($saltOkunur) x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'yapan_kisi', $event.target.value)" @endunless style="{{ $ydGirdi }}">{{ $d['yapan_kisi'] ?? '' }}</textarea></td>
                                    <td style="padding:.22rem;border-bottom:1px solid rgb(148 163 184 / .18)"><textarea rows="2" @disabled($saltOkunur) @unless ($saltOkunur) x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'yontem', $event.target.value)" @endunless style="{{ $ydGirdi }}">{{ $d['yontem'] ?? '' }}</textarea></td>
                                    <td style="padding:.22rem;border-bottom:1px solid rgb(148 163 184 / .18)"><textarea rows="3" @disabled($saltOkunur) @unless ($saltOkunur) x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'sonuc', $event.target.value)" @endunless style="{{ $ydGirdi }}">{{ $d['sonuc'] ?? '' }}</textarea></td>
                                    @unless ($saltOkunur)
                                        <td style="padding:.38rem .25rem;text-align:center;white-space:nowrap;border-bottom:1px solid rgb(148 163 184 / .18)">
                                            @if (($d['elle'] ?? false) && ! str_starts_with((string) ($d['anahtar'] ?? ''), 'ek_'))
                                                <button type="button" wire:click="degerlendirmeOtomatigeDondur({{ $di }})" title="Sistem kaydına dön" style="color:rgb(15 118 110);cursor:pointer;background:none;border:none;font-size:.85rem">↺</button>
                                            @endif
                                            <button type="button" wire:click="degerlendirmeSil({{ $di }})" wire:confirm="Satır silinsin mi?" class="mehse-sil-dugme">✕</button>
                                        </td>
                                    @endunless
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" style="padding:1.3rem;text-align:center;color:var(--mt-metin-soluk, #64748b)">Aktif filtreye uyan çalışma satırı bulunamadı.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @unless ($this->hekimMi())
                    <div style="margin-top:.85rem;display:grid;grid-template-columns:1fr auto;gap:.5rem">
                        <input type="text" wire:model="yeniDegerlendirmeCalisma" placeholder="Ek çalışma ekle (şablon dışı)" class="mehse-girdi-kompakt">
                        <x-filament::button size="sm" wire:click="degerlendirmeEkle">+ Çalışma Ekle</x-filament::button>
                    </div>
                @endunless

                @if ($ydSatirlar->where('tur', 'genel')->isNotEmpty())
                    <div style="margin-top:1.1rem;padding:.75rem .9rem;border-radius:.7rem;background:rgb(248 250 252);border:1px solid rgb(148 163 184 / .28)">
                        <div style="font-weight:800;font-size:.82rem;color:var(--mt-vurgu-koyu, #1e3a8a);margin-bottom:.45rem">📌 Genel Sonuç, İyileştirme Kararları ve Gelecek Yıl Önerileri</div>
                        <table style="width:100%;border-collapse:collapse;font-size:.75rem">
                            @foreach (($p->degerlendirmeler ?? []) as $di => $d)
                                @continue(($d['tur'] ?? 'calisma') !== 'genel')
                                <tr wire:key="ydg-{{ $ydRevizyon }}-{{ $di }}" style="border-bottom:1px solid rgb(148 163 184 / .18);vertical-align:top">
                                    <td style="padding:.22rem;width:16rem;color:var(--mt-metin-koyu, #0f172a)">
                                        <input type="text" value="{{ $d['calisma'] ?? '' }}" @disabled($this->hekimMi()) @unless ($this->hekimMi()) x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'calisma', $event.target.value)" @endunless style="{{ $ydGirdi }};font-weight:700">
                                        <div style="margin-top:.14rem;padding-left:.1rem">
                                            @if ($d['otomatik'] ?? false)
                                                <span style="font-size:.64rem;color:var(--mt-basari, #15803d);font-weight:600">● sistemden</span>
                                            @elseif ($d['elle'] ?? false)
                                                <span style="font-size:.64rem;color:var(--mt-uyari, #b45309);font-weight:600">✎ elle</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td style="padding:.22rem"><textarea rows="2" @disabled($this->hekimMi()) @unless ($this->hekimMi()) x-on:change="$wire.degerlendirmeGuncelle({{ $di }}, 'sonuc', $event.target.value)" @endunless style="{{ $ydGirdi }}">{{ $d['sonuc'] ?? '' }}</textarea></td>
                                    @unless ($this->hekimMi())
                                        <td style="padding:.35rem .2rem;width:3rem;text-align:center;white-space:nowrap">
                                            @if ($d['elle'] ?? false)
                                                <button type="button" wire:click="degerlendirmeOtomatigeDondur({{ $di }})" title="Sistem kaydına dön" style="color:rgb(15 118 110);cursor:pointer;background:none;border:none;font-size:.85rem">↺</button>
                                            @endif
                                            <button type="button" wire:click="degerlendirmeSil({{ $di }})" wire:confirm="Satır silinsin mi?" class="mehse-sil-dugme">✕</button>
                                        </td>
                                    @endunless
                                </tr>
                            @endforeach
                        </table>
                    </div>
                @endif

                <div style="margin-top:.85rem;padding-top:.75rem;border-top:1px dashed rgb(148 163 184 / .35);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem">
                    <div>
                        @unless ($this->hekimMi())
                            <x-filament::button size="xs" color="gray" outlined wire:click="varsayilanaSifirla" wire:confirm="Değerlendirme şablona sıfırlanıp sistem kayıtlarından yeniden doldurulsun mu? Elle yazdıklarınız silinir.">Şablona Sıfırla</x-filament::button>
                        @endunless
                    </div>
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                        <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="mountAction('pdf')">PDF İndir</x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-table-cells" wire:click="mountAction('degerlendirmeExcel')">Excel İndir</x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-document-text" wire:click="mountAction('degerlendirmeWord')">Word (.docx)</x-filament::button>
                    </div>
                </div>
            </x-filament::section>
