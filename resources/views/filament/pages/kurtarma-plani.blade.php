@php
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    $girdi = 'width:100%;padding:.4rem .55rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $servis = app(\App\Services\KurtarmaPlaniServisi::class);
    $senaryolar = $servis->senaryolar();
    $roller = $servis->roller();
    $ekipmanKatalog = $servis->ekipmanKatalogu();
    $kategoriler = $servis->ekipmanKategorileri();
    $analiz = $this->hazirlikAnalizi;
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Yüksekte askıda kalma, kapalı alan, kazı göçüğü, makine sıkışması, elektrik, su/boğulma, yangın ve kimyasal
        bulaşma senaryoları için <strong>bloklayıcı ekipman hazırlık kapılı</strong> İSG Kurtarma Planı hazırlayın,
        İş İzin Formuna (PTW) bağlayın ve PDF / Word (.docx) / Excel çıktısı alın.
    </p>

    {{-- FİRMA SEÇİMİ + KAYITLI PLANLAR --}}
    <x-filament::section icon="heroicon-o-lifebuoy" icon-color="primary">
        <x-slot name="heading">Firma &amp; Kayıtlı Kurtarma Planları</x-slot>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.85rem;align-items:end">
            <div>
                <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Firma</label>
                <select wire:model.live="firmaId" style="{{ $girdi }}">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            @if ($this->firma)
                <div>
                    <label style="font-size:.78rem;font-weight:600;display:block;margin-bottom:.25rem">Bağlı İş İzin Formu (PTW — Opsiyonel)</label>
                    <select wire:model.live="isIzinFormuId" style="{{ $girdi }}">
                        <option value="">— Bağımsız kurtarma planı —</option>
                        @foreach ($this->isIzinFormlari as $izin)
                            <option value="{{ $izin->id }}">{{ $izin->izin_no }} · {{ $izin->calisma_alani ?: 'Çalışma Alanı' }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>

        @if ($this->firma && $this->kayitliPlanlar->isNotEmpty())
            <div style="margin-top:.85rem;display:flex;flex-wrap:wrap;gap:.5rem">
                @foreach ($this->kayitliPlanlar as $kp)
                    @php
                        $secili = $duzenlenenPlanId === $kp->id;
                        $bloklu = $kp->blokluMu();
                    @endphp
                    <div style="border:1px solid {{ $secili ? '#1d4ed8' : ($bloklu ? 'rgb(220 38 38 / .45)' : 'rgb(22 163 74 / .45)') }};background:{{ $secili ? 'rgb(239 246 255 / .75)' : 'transparent' }};border-radius:.6rem;padding:.45rem .65rem;display:flex;align-items:center;gap:.5rem;font-size:.78rem">
                        <button type="button" wire:click="planYukle({{ $kp->id }})" style="background:none;border:none;cursor:pointer;text-align:left;padding:0">
                            <strong>{{ $kp->plan_kodu }}</strong> · {{ $kp->baslik }}
                            <span style="display:inline-block;margin-left:.3rem;padding:.05rem .4rem;border-radius:999px;font-size:.7rem;font-weight:700;background:{{ $bloklu ? '#fee2e2' : ($kp->hazirlik_durumu === 'onaylandi' ? '#bbf7d0' : '#dcfce7') }};color:{{ $bloklu ? '#991b1b' : '#166534' }}">
                                {{ $bloklu ? "Eksik ({$kp->eksik_ekipman_sayisi})" : ($kp->hazirlik_durumu === 'onaylandi' ? 'Onaylandı ✓' : 'Hazır') }}
                            </span>
                        </button>
                        <button type="button" wire:click="pdfIndir({{ $kp->id }})" title="PDF İndir" style="background:none;border:none;cursor:pointer;font-size:.75rem;color:#1d4ed8;font-weight:600">PDF</button>
                        <button type="button" wire:click="planSil({{ $kp->id }})" wire:confirm="Bu kurtarma planı silinsin mi?" title="Sil" style="background:none;border:none;cursor:pointer;color:#b91c1c">✕</button>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>

    @if ($this->firma)
        {{-- BLOKLAYICI HAZIRLIK KAPISI (BLOCKING GATE) --}}
        @if ($analiz['bloklu'])
            <div style="border:2px solid #dc2626;background:#fef2f2;color:#991b1b;border-radius:.75rem;padding:.85rem 1rem">
                <div style="font-weight:800;font-size:.9rem">
                    ⛔ BLOKLAYICI HAZIRLIK KAPISI: {{ $analiz['blok_mesaji'] }}
                </div>
                <div style="font-size:.78rem;margin-top:.3rem">
                    <strong>Eksik Zorunlu Ekipmanlar:</strong> {{ implode(', ', $analiz['eksik_adlar']) }}
                </div>
            </div>
        @elseif ($analiz['hazirlik_durumu'] === 'hazir')
            <div style="border:1px solid #16a34a;background:#f0fdf4;color:#166534;border-radius:.75rem;padding:.7rem 1rem;font-size:.84rem;font-weight:700">
                ✅ HAZIRLIK KAPISI GEÇİLDİ — Tüm zorunlu kurtarma ekipmanları hazır ({{ $analiz['var_sayisi'] }} var, {{ $analiz['gerekmiyor_sayisi'] }} gerekmiyor). Plan sahada uygulanabilir.
            </div>
        @endif

        {{-- ÖZET KPI KARTLARI --}}
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:.7rem">
            @foreach ([
                ['Hedef Müdahale', $hedefMudahaleDakika.' dk', '#1d4ed8'],
                ['Hazırlık Skoru', '%'.($analiz['hazirlik_skoru'] ?? 0), ($analiz['hazirlik_skoru'] ?? 0) === 100 ? '#15803d' : '#dc2626'],
                ['Hazır Ekipman', $analiz['var_sayisi'].' / '.$analiz['toplam_ekipman'], '#15803d'],
                ['Eksik Zorunlu', $analiz['eksik_ekipman_sayisi'], $analiz['eksik_ekipman_sayisi'] > 0 ? '#dc2626' : '#15803d'],
                ['Atanmış Ekip', (count($ekipSatirlari) - $analiz['atanmamis_rol_sayisi']).' / '.count($ekipSatirlari), $analiz['atanmamis_rol_sayisi'] > 0 ? '#b45309' : '#15803d'],
            ] as [$ad, $deger, $renk])
                <div style="{{ $kutu }};padding:.65rem .9rem">
                    <div class="mehse-soluk">{{ $ad }}</div>
                    <div style="font-size:1.3rem;font-weight:700;color:{{ $renk }}">{{ $deger }}</div>
                </div>
            @endforeach
        </div>

        {{-- 5 ADIMLI SEKME ÇUBUĞU --}}
        <div style="display:flex;flex-wrap:wrap;gap:.45rem">
            @foreach ([
                'senaryo' => ['1. Senaryo & Alan', 'heroicon-o-shield-exclamation'],
                'ekip' => ['2. Kurtarma Ekibi ('.count($ekipSatirlari).')', 'heroicon-o-users'],
                'ekipman' => ['3. Ekipman Kontrolü ('.$analiz['eksik_ekipman_sayisi'].' eksik)', 'heroicon-o-wrench-screwdriver'],
                'plan' => ['4. Adımlar, Yasaklar & Tatbikat', 'heroicon-o-clipboard-document-list'],
                'belge' => ['5. Hazırlık Kapısı & Çıktılar', 'heroicon-o-document-check'],
            ] as $kod => [$etiket, $ikon])
                <x-filament::button
                    size="sm"
                    :color="$aktifSekme === $kod ? 'primary' : 'gray'"
                    :icon="$ikon"
                    wire:click="$set('aktifSekme', '{{ $kod }}')"
                >
                    {{ $etiket }}
                </x-filament::button>
            @endforeach
        </div>

        {{-- ==================== SEKME 1: SENARYO & ALAN ==================== --}}
        @if ($aktifSekme === 'senaryo')
            <x-filament::section icon="heroicon-o-shield-exclamation" icon-color="danger">
                <x-slot name="heading">8 Kritik Kurtarma Senaryosundan Birini Seçin</x-slot>
                <x-slot name="description">Senaryo seçildiğinde hedef süre, fizyolojik eşik, zorunlu ekip rolleri, zorunlu ekipmanlar ve yasaklar otomatik yüklenir.</x-slot>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:.6rem;margin-bottom:1rem">
                    @foreach ($senaryolar as $kod => $s)
                        @php $secili = $senaryoKodu === $kod; @endphp
                        <button type="button" wire:click="senaryoSec('{{ $kod }}')"
                            style="text-align:left;padding:.75rem;border-radius:.65rem;cursor:pointer;border:2px solid {{ $secili ? '#dc2626' : 'rgb(107 114 128 / .25)' }};background:{{ $secili ? 'rgb(254 242 242 / .85)' : 'transparent' }}">
                            <div style="font-weight:700;font-size:.84rem">{{ $s['ad'] }}</div>
                            <div style="font-size:.73rem;color:#b91c1c;font-weight:600;margin-top:.2rem">
                                Hedef: ≤ {{ $s['hedef_dakika'] }} dk · {{ count($s['zorunlu_ekipmanlar']) }} ekipman
                            </div>
                        </button>
                    @endforeach
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.65rem">
                    <div>
                        <label style="font-size:.76rem;font-weight:600">Plan Başlığı</label>
                        <input type="text" wire:model.blur="baslik" style="{{ $girdi }}">
                    </div>
                    <div>
                        <label style="font-size:.76rem;font-weight:600">Çalışma Alanı / Bölüm / Kat / Kot</label>
                        <input type="text" wire:model.blur="calismaAlani" style="{{ $girdi }}" placeholder="örn. Çatı +12 m kotu / Silo-2 Menholü">
                    </div>
                    <div>
                        <label style="font-size:.76rem;font-weight:600">Hedef Müdahale Süresi (dk)</label>
                        <input type="number" min="1" wire:model.blur="hedefMudahaleDakika" style="{{ $girdi }}">
                    </div>
                    <div>
                        <label style="font-size:.76rem;font-weight:600">Risk Seviyesi</label>
                        <select wire:model.blur="riskSeviyesi" style="{{ $girdi }}">
                            @foreach (\App\Models\KurtarmaPlani::RISK_SEVIYELERI as $rk => $rv)
                                <option value="{{ $rk }}">{{ $rv }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div style="margin-top:.75rem">
                    <label style="font-size:.76rem;font-weight:600">Fizyolojik Eşik ve Kritik Gerekçe</label>
                    <textarea wire:model.blur="fizyolojikEsikNotu" rows="2" style="{{ $girdi }}"></textarea>
                </div>

                <div style="margin-top:1rem">
                    <div style="font-weight:700;font-size:.82rem;margin-bottom:.4rem">Dış Acil Yardım Kurumları (112, İtfaiye, AFAD, En Yakın Hastane)</div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:.55rem">
                        @foreach ($disYardimKurumlari as $di => $dy)
                            <div style="{{ $kutu }};padding:.6rem">
                                <div style="font-weight:600;font-size:.78rem;margin-bottom:.35rem">{{ $dy['kurum'] }}</div>
                                <div style="display:grid;grid-template-columns:1fr 75px 75px;gap:.3rem">
                                    <input type="text" wire:model.blur="disYardimKurumlari.{{ $di }}.telefon" placeholder="Telefon" style="{{ $girdi }}">
                                    <input type="text" wire:model.blur="disYardimKurumlari.{{ $di }}.mesafe_km" placeholder="km" style="{{ $girdi }}">
                                    <input type="text" wire:model.blur="disYardimKurumlari.{{ $di }}.tahmini_dk" placeholder="dk" style="{{ $girdi }}">
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </x-filament::section>
        @endif

        {{-- ==================== SEKME 2: KURTARMA EKİBİ ==================== --}}
        @if ($aktifSekme === 'ekip')
            <x-filament::section icon="heroicon-o-users" icon-color="primary">
                <x-slot name="heading">Dinamik Kurtarma Ekibi (10 Rol · Çalışan Veritabanı Bağlı)</x-slot>

                <div style="display:flex;gap:.5rem;align-items:end;margin-bottom:.85rem;flex-wrap:wrap">
                    <div style="min-width:260px">
                        <label style="font-size:.76rem;font-weight:600">Ekip Rolü Ekle</label>
                        <select wire:model="eklenecekRolKodu" style="{{ $girdi }}">
                            @foreach ($roller as $rk => $rv)
                                <option value="{{ $rk }}">{{ $rv['ad'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-filament::button size="sm" icon="heroicon-o-plus" wire:click="ekipRoluEkle">Rol Ekle</x-filament::button>
                </div>

                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.8rem;min-width:860px">
                        <thead>
                            <tr style="background:rgb(107 114 128 / .08);text-align:left">
                                <th style="padding:.45rem">Rol</th>
                                <th style="padding:.45rem;width:210px">Firma Çalışanından Seç</th>
                                <th style="padding:.45rem;width:180px">Ad Soyad</th>
                                <th style="padding:.45rem;width:130px">Telefon</th>
                                <th style="padding:.45rem">Yetkinlik / Belge Notu</th>
                                <th style="padding:.45rem;width:65px">Yedek</th>
                                <th style="padding:.45rem;width:40px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($ekipSatirlari as $i => $u)
                                <tr style="border-top:1px solid rgb(107 114 128 / .18)">
                                    <td style="padding:.4rem">
                                        <div style="font-weight:700">{{ $u['rol_adi'] }}</div>
                                        <div style="font-size:.7rem;color:#64748b">{{ $roller[$u['rol_kodu']]['aciklama'] ?? '' }}</div>
                                    </td>
                                    <td style="padding:.4rem">
                                        <select wire:model.live="ekipSatirlari.{{ $i }}.calisan_id" style="{{ $girdi }}">
                                            <option value="">— Manuel gir / seç —</option>
                                            @foreach ($this->calisanlar as $c)
                                                <option value="{{ $c->id }}">{{ $c->ad_soyad }}{{ $c->gorev ? ' · '.$c->gorev : '' }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td style="padding:.4rem"><input type="text" wire:model.blur="ekipSatirlari.{{ $i }}.ad_soyad" placeholder="Ad Soyad" style="{{ $girdi }}"></td>
                                    <td style="padding:.4rem"><input type="text" wire:model.blur="ekipSatirlari.{{ $i }}.telefon" placeholder="05xx..." style="{{ $girdi }}"></td>
                                    <td style="padding:.4rem"><input type="text" wire:model.blur="ekipSatirlari.{{ $i }}.yetkinlik_notu" placeholder="MYK, İlkyardım..." style="{{ $girdi }}"></td>
                                    <td style="padding:.4rem;text-align:center"><input type="checkbox" wire:model="ekipSatirlari.{{ $i }}.yedek_mi"></td>
                                    <td style="padding:.4rem;text-align:center">
                                        <button type="button" wire:click="ekipRoluSil({{ $i }})" style="color:#b91c1c;background:none;border:none;cursor:pointer">✕</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif

        {{-- ==================== SEKME 3: EKİPMAN KONTROLÜ (28 EKİPMAN) ==================== --}}
        @if ($aktifSekme === 'ekipman')
            <x-filament::section icon="heroicon-o-wrench-screwdriver" icon-color="warning">
                <x-slot name="heading">Kurtarma Ekipmanı Hazırlık Kontrolü (Bloklayıcı Kapı)</x-slot>

                <div style="display:flex;justify-content:space-between;align-items:end;flex-wrap:wrap;gap:.6rem;margin-bottom:.85rem">
                    <div style="display:flex;gap:.5rem;align-items:end;flex-wrap:wrap">
                        <div style="min-width:290px">
                            <label style="font-size:.76rem;font-weight:600">28 Ekipman Kütüphanesinden Ekle</label>
                            <select wire:model="eklenecekEkipmanKodu" style="{{ $girdi }}">
                                @foreach ($ekipmanKatalog as $ek => $ev)
                                    <option value="{{ $ek }}">{{ $kategoriler[$ev['kategori']] ?? $ev['kategori'] }} · {{ $ev['ad'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-filament::button size="sm" icon="heroicon-o-plus" wire:click="ekipmanEkle">Ekipman Ekle</x-filament::button>
                    </div>
                    <x-filament::button size="xs" color="success" icon="heroicon-o-check-circle" wire:click="tumEkipmanlariVarIsaretle">
                        Eksikleri "Var" İşaretle
                    </x-filament::button>
                </div>

                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.8rem;min-width:880px">
                        <thead>
                            <tr style="background:rgb(107 114 128 / .08);text-align:left">
                                <th style="padding:.45rem">Ekipman &amp; Kategori</th>
                                <th style="padding:.45rem;width:70px;text-align:center">Zorunlu</th>
                                <th style="padding:.45rem;width:230px">Hazırlık Durumu</th>
                                <th style="padding:.45rem;width:65px">Adet</th>
                                <th style="padding:.45rem;width:130px">Son Kontrol</th>
                                <th style="padding:.45rem">Not</th>
                                <th style="padding:.45rem;width:36px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($ekipmanSatirlari as $i => $e)
                                @php $durum = $e['durum'] ?? 'eksik'; @endphp
                                <tr style="border-top:1px solid rgb(107 114 128 / .18);background:{{ ($e['zorunlu_mu'] ?? true) && $durum === 'eksik' ? 'rgb(254 242 242 / .5)' : 'transparent' }}">
                                    <td style="padding:.4rem">
                                        <div style="font-weight:600">{{ $e['ekipman_adi'] }}</div>
                                        <div style="font-size:.7rem;color:#64748b">{{ $kategoriler[$e['kategori']] ?? $e['kategori'] }}</div>
                                    </td>
                                    <td style="padding:.4rem;text-align:center">
                                        <input type="checkbox" wire:model.live="ekipmanSatirlari.{{ $i }}.zorunlu_mu">
                                    </td>
                                    <td style="padding:.4rem">
                                        <div style="display:flex;gap:.25rem">
                                            @foreach (['var' => ['Var', '#15803d', '#dcfce7'], 'eksik' => ['Eksik', '#b91c1c', '#fee2e2'], 'gerekmiyor' => ['Gerekmiyor', '#475569', '#f1f5f9']] as $dk => [$de, $dr, $db])
                                                <button type="button" wire:click="ekipmanDurumuAyarla({{ $i }}, '{{ $dk }}')"
                                                    style="font-size:.72rem;font-weight:700;padding:.2rem .5rem;border-radius:.35rem;cursor:pointer;border:1px solid {{ $durum === $dk ? $dr : 'rgb(107 114 128 / .3)' }};background:{{ $durum === $dk ? $db : 'transparent' }};color:{{ $durum === $dk ? $dr : 'inherit' }}">
                                                    {{ $de }}
                                                </button>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td style="padding:.4rem"><input type="number" min="1" wire:model.blur="ekipmanSatirlari.{{ $i }}.adet" style="{{ $girdi }}"></td>
                                    <td style="padding:.4rem"><input type="date" wire:model.blur="ekipmanSatirlari.{{ $i }}.son_kontrol_tarihi" style="{{ $girdi }}"></td>
                                    <td style="padding:.4rem"><input type="text" wire:model.blur="ekipmanSatirlari.{{ $i }}.not" placeholder="Konum / seri no..." style="{{ $girdi }}"></td>
                                    <td style="padding:.4rem;text-align:center">
                                        <button type="button" wire:click="ekipmanSil({{ $i }})" style="color:#b91c1c;background:none;border:none;cursor:pointer">✕</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif

        {{-- ==================== SEKME 4: ADIMLAR, YASAKLAR & TATBİKAT ==================== --}}
        @if ($aktifSekme === 'plan')
            <x-filament::section icon="heroicon-o-clipboard-document-list" icon-color="primary">
                <x-slot name="heading">Müdahale Adımları, Kritik Yasaklar ve Tatbikat Kaydı</x-slot>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:1rem">
                    <div style="{{ $kutu }}">
                        <div style="font-weight:700;font-size:.86rem;color:#0f766e;margin-bottom:.5rem">Adım Adım Kurtarma Protokolü ({{ $this->aktifSenaryo['ad'] ?? '' }})</div>
                        <ul style="margin:0;padding-left:1.1rem;font-size:.82rem;display:flex;flex-direction:column;gap:.4rem">
                            @foreach ($this->aktifSenaryo['adimlar'] ?? [] as $adim)
                                <li>{{ $adim }}</li>
                            @endforeach
                        </ul>
                    </div>

                    <div style="{{ $kutu }};border-color:rgb(220 38 38 / .45);background:rgb(254 242 242 / .45)">
                        <div style="font-weight:800;font-size:.86rem;color:#991b1b;margin-bottom:.5rem">🚫 YAPILMAYACAKLAR (Kritik Güvenlik Yasakları)</div>
                        <div style="display:flex;flex-direction:column;gap:.35rem;margin-bottom:.6rem">
                            @foreach ($yapilmayacaklar as $yi => $yasak)
                                <div style="display:flex;justify-content:space-between;gap:.5rem;align-items:start;font-size:.81rem;color:#7f1d1d">
                                    <span>• {{ $yasak }}</span>
                                    <button type="button" wire:click="yasakSil({{ $yi }})" style="background:none;border:none;color:#b91c1c;cursor:pointer">✕</button>
                                </div>
                            @endforeach
                        </div>
                        <div style="display:flex;gap:.4rem">
                            <input type="text" wire:model="yeniYasak" style="{{ $girdi }}" placeholder="Yeni kritik yasak ekle...">
                            <x-filament::button size="xs" color="danger" wire:click="yasakEkle">Ekle</x-filament::button>
                        </div>
                    </div>
                </div>

                <div style="{{ $kutu }};margin-top:1rem">
                    <div style="font-weight:700;font-size:.84rem;margin-bottom:.5rem">Tatbikat ve Onay / İmza Kayıtları</div>
                    <div style="display:grid;grid-template-columns:180px 1fr;gap:.6rem;margin-bottom:.75rem">
                        <div>
                            <label style="font-size:.76rem;font-weight:600">Tatbikat Tarihi</label>
                            <input type="date" wire:model.blur="tatbikatTarihi" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="font-size:.76rem;font-weight:600">Tatbikat Gözlem / Süre Notları</label>
                            <input type="text" wire:model.blur="tatbikatNotlari" style="{{ $girdi }}" placeholder="örn. İndirme süresi 6 dk 40 sn ölçüldü; ankraj noktası doğrulandı">
                        </div>
                    </div>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.5rem">
                        @foreach ($imzaDurumu as $ik => $iv)
                            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.5rem;padding:.55rem">
                                <div style="font-weight:700;font-size:.76rem;margin-bottom:.3rem">{{ $iv['rol'] ?? $ik }}</div>
                                <input type="text" wire:model.blur="imzaDurumu.{{ $ik }}.ad" placeholder="Ad Soyad" style="{{ $girdi }};margin-bottom:.3rem">
                                <div style="display:flex;gap:.4rem;align-items:center">
                                    <input type="date" wire:model.blur="imzaDurumu.{{ $ik }}.tarih" style="{{ $girdi }}">
                                    <label style="font-size:.72rem;white-space:nowrap">
                                        <input type="checkbox" wire:model="imzaDurumu.{{ $ik }}.onay"> Onay
                                    </label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </x-filament::section>
        @endif

        {{-- ==================== SEKME 5: HAZIRLIK KAPISI & ÇIKTILAR ==================== --}}
        @if ($aktifSekme === 'belge')
            <x-filament::section icon="heroicon-o-document-check" icon-color="primary">
                <x-slot name="heading">Hazırlık Kontrolü &amp; Belge Çıktıları</x-slot>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.8rem;margin-bottom:1rem">
                    <div style="{{ $kutu }}">
                        <div style="font-weight:700;font-size:.84rem;margin-bottom:.35rem">Plan Özeti</div>
                        <div style="font-size:.8rem;line-height:1.55">
                            <div><strong>Senaryo:</strong> {{ $this->aktifSenaryo['ad'] ?? $senaryoKodu }}</div>
                            <div><strong>Çalışma Alanı:</strong> {{ $calismaAlani ?: '—' }}</div>
                            <div><strong>Hedef Süre:</strong> ≤ {{ $hedefMudahaleDakika }} dk</div>
                            <div><strong>Dayanak:</strong> {{ $this->aktifSenaryo['mevzuat'] ?? '6331 s.K. m.11-12' }}</div>
                        </div>
                    </div>
                    <div style="{{ $kutu }}">
                        <div style="font-weight:700;font-size:.84rem;margin-bottom:.35rem">Hazırlık Durumu</div>
                        <div style="font-size:.8rem;line-height:1.55">
                            <div><strong>Durum:</strong> {{ \App\Models\KurtarmaPlani::HAZIRLIK_DURUMLARI[$analiz['hazirlik_durumu']] ?? $analiz['hazirlik_durumu'] }}</div>
                            <div><strong>Zorunlu Eksik Ekipman:</strong> {{ $analiz['eksik_ekipman_sayisi'] }}</div>
                            <div><strong>Atanmamış Ekip Rolü:</strong> {{ $analiz['atanmamis_rol_sayisi'] }}</div>
                        </div>
                    </div>
                </div>

                <div style="display:flex;flex-wrap:wrap;gap:.55rem">
                    <x-filament::button icon="heroicon-o-check" wire:click="kaydet">Planı Kaydet</x-filament::button>
                    <x-filament::button color="gray" icon="heroicon-o-document-arrow-down" wire:click="pdfIndir">PDF Kurtarma Planı</x-filament::button>
                    <x-filament::button color="gray" icon="heroicon-o-document-text" wire:click="wordIndir">Word (.docx) İndir</x-filament::button>
                    <x-filament::button color="gray" icon="heroicon-o-table-cells" wire:click="excelIndir">Excel (.xlsx) Kontrol Listesi</x-filament::button>
                </div>
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
