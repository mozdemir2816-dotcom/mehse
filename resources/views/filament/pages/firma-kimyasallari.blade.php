@php
    $firma = $this->firma;
    $ozet = $this->ozet;
    $uyumsuzluklar = $this->uyumsuzluklar;
    $ghsIkonlar = $this->ghsIkonlar;
    $sutunGruplari = \App\Support\KimyasalKatalogVerisi::ciktiSutunGruplari();
    $kart = 'border:1px solid rgb(107 114 128 / .22);border-radius:.9rem;padding:1rem 1.15rem;background:var(--fi-body-bg, transparent)';
    $inp = 'width:100%;padding:.45rem .65rem;border-radius:.48rem;border:1px solid rgb(107 114 128 / .32);background:transparent;font-size:.82rem';
    $tinp = 'width:100%;padding:.34rem .48rem;border-radius:.42rem;border:1px solid rgb(107 114 128 / .28);background:transparent;font-size:.79rem';
    $lbl = 'display:block;font-size:.74rem;font-weight:700;margin-bottom:.25rem';
    $drawerIndeks = $acikUrunId ? $this->gosterilenUrunler->search(fn ($s) => $s['model']->id === $acikUrunId) : false;
    $toplamGosterilen = $this->gosterilenUrunler->count();
@endphp

<x-filament-panels::page>
    <style>
        .mk-kpi { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; }
        .mk-filtre { display: grid; grid-template-columns: minmax(170px, 1.6fr) minmax(120px, .9fr) minmax(135px, 1fr) auto auto; gap: .55rem; align-items: center; }
        .mk-sticky-right { position: sticky; right: 0; background: var(--fi-body-bg, #fff); box-shadow: -6px 0 12px -8px rgb(0 0 0 / .18); }
        .mk-drawer-grid2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .7rem; }
        .mk-ghs-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .45rem; }
        @media (max-width: 960px) {
            .mk-kpi { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .mk-filtre { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 640px) {
            .mk-kpi, .mk-filtre, .mk-drawer-grid2 { grid-template-columns: 1fr; }
            .mk-ghs-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>

    <div style="display:flex;flex-direction:column;gap:1.05rem">

        {{-- ÜST BAR: BREADCRUMB + BAŞLIK + AKSİYON BUTONLARI --}}
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap">
            <div>
                <div style="display:flex;align-items:center;gap:.55rem;margin-bottom:.35rem;flex-wrap:wrap">
                    @if ($firma)
                        <a href="{{ \App\Filament\Pages\FirmaAnasayfasi::getUrl(['firma' => $firma->id]) }}"
                            style="font-size:.78rem;font-weight:700;color:rgb(15 118 110);text-decoration:none">← Firma Anasayfası</a>
                        <span style="color:rgb(107 114 128 / .4)">/</span>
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
                        <a href="{{ \App\Filament\Pages\PkdSicili::getUrl(['firma' => $firma->id]) }}"
                            style="font-size:.76rem;font-weight:700;color:rgb(15 118 110);text-decoration:none">PKD Sicili →</a>
                        <span style="color:rgb(107 114 128 / .4)">·</span>
                        <a href="{{ \App\Filament\Pages\KimyasalSicili::getUrl(['firma' => $firma->id]) }}"
                            style="font-size:.76rem;font-weight:700;color:rgb(107 114 128);text-decoration:none">Afiş & GBF Arşivi →</a>
                    @endif
                </div>
                <h1 style="font-size:1.55rem;font-weight:800;margin:0;letter-spacing:-.01em">Kimyasal Madde Envanteri</h1>
                @if ($firma)
                    <p style="margin:.22rem 0 0;font-size:.82rem;color:rgb(107 114 128)">
                        <strong>Firma: {{ $firma->unvan }}</strong> · {{ $ozet['toplam'] }} madde · KKDİK (m.27) & Kimyasal Maddeler Yönetmeliği (RG 28733)
                    </p>
                @endif
            </div>

            @if ($firma)
                <div style="display:flex;gap:.45rem;flex-wrap:wrap;align-items:center">
                    <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-eye" wire:click="$set('onizlemeAcik', true)">
                        Önizle
                    </x-filament::button>
                    <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-arrow-down-tray" wire:click="$toggle('indirAcik')">
                        İndir ▾
                    </x-filament::button>
                    <x-filament::button size="sm" color="warning" outlined icon="heroicon-o-beaker" wire:click="$toggle('matrisPanelAcik')">
                        TRGS 510 Uyumluluk Paneli
                    </x-filament::button>
                    <x-filament::button size="sm" color="warning" outlined icon="heroicon-o-table-cells" wire:click="depolamaMatrisiPdfIndir">
                        Depolama Matrisi (PDF)
                    </x-filament::button>
                    <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-document-chart-bar" wire:click="depolamaMatrisiExcelIndir">
                        Matris (Excel)
                    </x-filament::button>
                    <x-filament::button tag="a" size="sm" color="info" outlined icon="heroicon-o-shield-exclamation"
                        :href="\App\Filament\Pages\KimyasalRiskDegerlendirmesi::getUrl(['firma' => $firma->id])">
                        COSHH risk değerlendirmesi oluştur
                    </x-filament::button>
                    <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-table-cells" wire:click="$toggle('topluAcik')">
                        Toplu Ekle
                    </x-filament::button>
                    @if ($ozet['sds_eksik'] > 0 || count($uyumsuzluklar) > 0)
                        @php
                            $kimWaMetin = "Merhaba, {$firma->unvan} kimyasal envanter & GBF bildirimi (".now()->format('d.m.Y')."):\n"
                                ."• Toplam kimyasal madde: {$ozet['toplam']}\n"
                                ."• GBF (SDS) PDF eksik / gecikmiş: {$ozet['sds_eksik']}\n"
                                .(count($uyumsuzluklar) > 0 ? '• Çapraz depolama uyumsuzluğu uyarısı: '.count($uyumsuzluklar)." adet (acil ayrım gerekli!)\n" : '')
                                .'Tedarikçilerden güncel Türkçe GBF (KKDİK m.27) temin edilmesini rica ederiz. — MEHSE İSG';
                            $kimWaTel = preg_replace('/\D/', '', (string) ($firma->telefon ?? ''));
                            if (strlen($kimWaTel) === 10) { $kimWaTel = '90'.$kimWaTel; } elseif (strlen($kimWaTel) === 11 && str_starts_with($kimWaTel, '0')) { $kimWaTel = '9'.$kimWaTel; }
                            $kimWaUrl = 'https://wa.me/'.($kimWaTel ?: '').'?text='.rawurlencode($kimWaMetin);
                        @endphp
                        <x-filament::button tag="a" size="sm" color="success" outlined icon="heroicon-o-chat-bubble-left-ellipsis" :href="$kimWaUrl" target="_blank">
                            WhatsApp GBF İste
                        </x-filament::button>
                    @endif
                    <x-filament::button size="sm" color="success" icon="heroicon-o-plus" wire:click="bosMaddeEkle">
                        + Madde ekle
                    </x-filament::button>
                </div>
            @endif
        </div>

        {{-- İNDİR POPOVER PANELİ (35 SÜTUN SEÇİCİ + 3 BİÇİM) --}}
        @if ($firma && $indirAcik)
            <div style="{{ $kart }};border:1.5px solid rgb(15 118 110 / .5)">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.6rem;margin-bottom:.8rem;padding-bottom:.65rem;border-bottom:1px solid rgb(107 114 128 / .18)">
                    <div>
                        <div style="font-weight:800;font-size:.92rem">Çıktı Biçimi & Sütun Seçimi ({{ count($seciliSutunlar) }} / {{ count(\App\Support\KimyasalEnvanterUretici::duzSutunHaritasi()) }} sütun)</div>
                        <div style="font-size:.75rem;color:rgb(107 114 128)">PDF Belge biçimi özet tablo + her madde için GHS görselli teknik kart basar.</div>
                    </div>
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                        <button type="button" wire:click="sutunSecimi('varsayilan')" style="font-size:.74rem;font-weight:700;padding:.26rem .55rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;cursor:pointer">Varsayılan</button>
                        <button type="button" wire:click="sutunSecimi('tumu')" style="font-size:.74rem;font-weight:700;padding:.26rem .55rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;cursor:pointer">Tümünü seç</button>
                        <button type="button" wire:click="sutunSecimi('ilk')" style="font-size:.74rem;font-weight:700;padding:.26rem .55rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;cursor:pointer">Yalnız ilk sütun</button>
                        <button type="button" wire:click="$set('indirAcik', false)" style="font-size:.74rem;font-weight:700;padding:.26rem .55rem;border-radius:.4rem;border:1px solid rgb(220 38 38 / .35);color:var(--mt-tehlike-koyu, #b91c1c);background:transparent;cursor:pointer">✕ Kapat</button>
                    </div>
                </div>

                {{-- 3 İNDİRME BİÇİMİ KARTI --}}
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.65rem;margin-bottom:.9rem">
                    <button type="button" wire:click="pdfBelgeIndir('belge')"
                        style="text-align:left;padding:.75rem .9rem;border-radius:.65rem;border:1.5px solid rgb(15 118 110);background:rgb(15 118 110 / .07);cursor:pointer;color:inherit">
                        <div style="display:flex;justify-content:space-between;align-items:center">
                            <strong style="font-size:.86rem">📄 PDF · Belge</strong>
                            <span style="font-size:.66rem;font-weight:800;padding:.12rem .4rem;border-radius:99px;background:rgb(15 118 110);color:#fff">ÖNERİLEN</span>
                        </div>
                        <div style="font-size:.74rem;color:rgb(107 114 128);margin-top:.2rem">1) Özet tablo + 2) Her madde için GHS görselli tam teknik kart</div>
                    </button>
                    <button type="button" wire:click="pdfBelgeIndir('tablo')"
                        style="text-align:left;padding:.75rem .9rem;border-radius:.65rem;border:1px solid rgb(107 114 128 / .3);background:transparent;cursor:pointer;color:inherit">
                        <strong style="font-size:.86rem">📋 PDF · Tablo</strong>
                        <div style="font-size:.74rem;color:rgb(107 114 128);margin-top:.2rem">Aşağıda seçtiğiniz sütunlarla yatay A4 envanter tablosu</div>
                    </button>
                    <button type="button" wire:click="excelIndir"
                        style="text-align:left;padding:.75rem .9rem;border-radius:.65rem;border:1px solid rgb(107 114 128 / .3);background:transparent;cursor:pointer;color:inherit">
                        <strong style="font-size:.86rem">📊 Excel (.xlsx)</strong>
                        <div style="font-size:.74rem;color:rgb(107 114 128);margin-top:.2rem">Seçili sütunlarla filtrele, sırala, kendi hesabını yap</div>
                    </button>
                </div>

                <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:.85rem;padding-bottom:.75rem;border-bottom:1px dashed rgb(107 114 128 / .22)">
                    <button type="button" wire:click="ozelYonetmelikIndir('asbest')"
                        style="padding:.35rem .7rem;border-radius:.45rem;border:1px solid rgb(217 119 6 / .4);background:rgb(217 119 6 / .07);color:var(--mt-uyari, #b45309);font-size:.74rem;font-weight:700;cursor:pointer">
                        📄 Asbest İş Planı / İŞKUR Bildirimi (40 Yıl)
                    </button>
                    <button type="button" wire:click="ozelYonetmelikIndir('biyolojik')"
                        style="padding:.35rem .7rem;border-radius:.45rem;border:1px solid rgb(37 99 235 / .35);background:rgb(37 99 235 / .06);color:var(--mt-vurgu, #1d4ed8);font-size:.74rem;font-weight:700;cursor:pointer">
                        📄 Biyolojik Etken Grup 3–4 Maruziyet Listesi (15/40 Yıl)
                    </button>
                </div>

                {{-- 5 GRUP / 35 SÜTUN SEÇİCİ --}}
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:.8rem">
                    @foreach ($sutunGruplari as $grup => $alanlar)
                        <div>
                            <div style="font-size:.71rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:rgb(15 118 110);margin-bottom:.38rem">{{ $grup }} ({{ count($alanlar) }})</div>
                            <div style="display:flex;flex-direction:column;gap:.24rem">
                                @foreach ($alanlar as $kod => $etiket)
                                    <label style="display:flex;align-items:center;gap:.38rem;font-size:.76rem;cursor:pointer">
                                        <input type="checkbox" wire:model.live="seciliSutunlar" value="{{ $kod }}">
                                        <span>{{ $etiket }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if (! $firma)
            <div style="{{ $kart }};text-align:center;padding:2.2rem;color:rgb(107 114 128)">
                Kimyasal envanterini görüntülemek için yukarıdan bir firma seçin.
            </div>
        @else
            {{-- 4'LÜ CANLI KPI ÖZET ŞERİDİ --}}
            <div class="mk-kpi">
                <div style="{{ $kart }};padding:.75rem 1rem">
                    <div style="font-size:.71rem;font-weight:700;color:rgb(107 114 128);text-transform:uppercase">Toplam Madde</div>
                    <div style="font-size:1.45rem;font-weight:800;margin-top:.2rem">{{ $ozet['toplam'] }}</div>
                </div>
                <div style="{{ $kart }};padding:.75rem 1rem;border-color:rgb(21 128 61 / .28)">
                    <div style="font-size:.71rem;font-weight:700;color:var(--mt-basari, #15803d);text-transform:uppercase">GBF (SDS) PDF Yüklü</div>
                    <div style="font-size:1.45rem;font-weight:800;color:var(--mt-basari, #15803d);margin-top:.2rem">{{ $ozet['sds_var'] }}</div>
                </div>
                <div style="{{ $kart }};padding:.75rem 1rem;border-color:rgb(217 119 6 / .3)">
                    <div style="font-size:.71rem;font-weight:700;color:var(--mt-uyari, #b45309);text-transform:uppercase">GBF Eksik / Gecikmiş</div>
                    <div style="font-size:1.45rem;font-weight:800;color:var(--mt-uyari, #b45309);margin-top:.2rem">{{ $ozet['sds_eksik'] }}</div>
                </div>
                <div style="{{ $kart }};padding:.75rem 1rem;border-color:{{ $ozet['kritik'] > 0 ? 'rgb(220 38 38 / .5)' : 'rgb(107 114 128 / .22)' }};background:{{ $ozet['kritik'] > 0 ? 'rgb(220 38 38 / .05)' : 'var(--fi-body-bg, transparent)' }}">
                    <div style="font-size:.71rem;font-weight:700;color:var(--mt-tehlike-koyu, #b91c1c);text-transform:uppercase">Kritik (CMR / Toksik)</div>
                    <div style="font-size:1.45rem;font-weight:800;color:{{ $ozet['kritik'] > 0 ? 'var(--mt-tehlike-koyu, #b91c1c)' : 'inherit' }};margin-top:.2rem">{{ $ozet['kritik'] }}</div>
                </div>
            </div>

            {{-- BEKRA EK-1 (SEVESO III) BÜYÜK ENDÜSTRİYEL KAZALAR EŞİK BANDI --}}
            @php $bekra = $this->bekra; @endphp
            @if ($bekra['seviye'] !== 'kapsam_disi')
                <div style="border:1.5px solid {{ $bekra['seviye'] === 'yaklasan' ? 'rgb(217 119 6 / .55)' : 'rgb(220 38 38 / .65)' }};border-radius:.85rem;padding:.8rem 1.05rem;background:{{ $bekra['seviye'] === 'yaklasan' ? 'rgb(217 119 6 / .08)' : 'rgb(220 38 38 / .08)' }}">
                    <div style="font-size:.82rem;font-weight:800;color:{{ $bekra['seviye'] === 'yaklasan' ? 'var(--mt-uyari, #b45309)' : 'var(--mt-tehlike-koyu, #b91c1c)' }}">
                        🏭 BEKRA (Seveso III) Ek-1 Uyarısı: {{ $bekra['etiket'] }}
                    </div>
                    @if ($bekra['kalemler'])
                        <div style="font-size:.75rem;color:rgb(107 114 128);margin-top:.3rem">
                            @foreach ($bekra['kalemler'] as $bk)
                                <span style="margin-right:.8rem">• <strong>{{ $bk['madde'] }}</strong>: {{ $bk['ton'] }} ton (Alt eşik {{ $bk['alt_esik'] }}t — %{{ $bk['oran_alt'] }})</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            {{-- ÇAPRAZ DEPOLAMA UYUMSUZLUĞU MOTORU (MEHSE FARKI!) --}}
            @if ($uyumsuzluklar)
                <div style="border:1.5px solid rgb(220 38 38 / .55);border-radius:.85rem;padding:.85rem 1.05rem;background:rgb(220 38 38 / .06)">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:.6rem;flex-wrap:wrap;margin-bottom:.45rem">
                        <div style="font-size:.82rem;font-weight:800;color:var(--mt-tehlike-koyu, #b91c1c)">
                            ⛔ ÇAPRAZ DEPOLAMA UYUMSUZLUĞU TESPİT EDİLDİ ({{ count($uyumsuzluklar) }} uyarı)
                        </div>
                        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                            <button type="button" wire:click="$set('matrisPanelAcik', true)"
                                style="font-size:.73rem;font-weight:700;padding:.24rem .6rem;border-radius:.4rem;border:1px solid rgb(15 118 110 / .45);background:rgb(15 118 110 / .1);color:rgb(15 118 110);cursor:pointer">
                                🧪 TRGS 510 Yerleşim &amp; Matris
                            </button>
                            <button type="button" wire:click="depolamaCakismalariniDofeAktar"
                                style="font-size:.73rem;font-weight:700;padding:.24rem .6rem;border-radius:.4rem;border:1px solid rgb(220 38 38 / .5);background:rgb(220 38 38 / .12);color:var(--mt-tehlike-koyu, #b91c1c);cursor:pointer">
                                ↗ Çakışmaları DÖF'e Aktar
                            </button>
                        </div>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:.45rem">
                        @foreach ($uyumsuzluklar as $uy)
                            <div style="font-size:.78rem;line-height:1.45;padding:.45rem .65rem;border-radius:.5rem;background:var(--fi-body-bg, #fff);border-left:3.5px solid {{ $uy['seviye'] === 'danger' ? 'var(--mt-tehlike, #dc2626)' : 'var(--mt-uyari, #d97706)' }}">
                                <div style="font-weight:800;color:{{ $uy['seviye'] === 'danger' ? 'var(--mt-tehlike-koyu, #b91c1c)' : 'var(--mt-uyari, #b45309)' }}">{{ $uy['baslik'] }}</div>
                                <div style="color:rgb(107 114 128);margin-top:.12rem">{{ $uy['aciklama'] }}</div>
                                <div style="font-size:.73rem;font-weight:700;margin-top:.2rem">İlgili maddeler: {{ implode(' · ', $uy['maddeler']) }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- ETKİLEŞİMLİ TRGS 510 (2021) KİMYASAL DEPOLAMA UYUMLULUK & YERLEŞİM PANELİ --}}
            @if ($matrisPanelAcik)
                @php
                    $analiz = $this->depolamaAnalizi;
                    $dOzet = $analiz['ozet'];
                    $mMaddeler = $analiz['maddeler'];
                    $mHucreler = $analiz['hucreler'];
                    $mDetaylar = $analiz['detaylar'];
                    $seciliDetay = ($seciliHucreSatir !== null && $seciliHucreSutun !== null && isset($mDetaylar[$seciliHucreSatir][$seciliHucreSutun]))
                        ? [
                            'a' => $mMaddeler[$seciliHucreSatir],
                            'b' => $mMaddeler[$seciliHucreSutun],
                            'sonuc' => $mDetaylar[$seciliHucreSatir][$seciliHucreSutun],
                        ]
                        : null;
                @endphp
                <div style="{{ $kart }};border:1.5px solid rgb(15 118 110 / .55)">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.75rem;flex-wrap:wrap;margin-bottom:.8rem;padding-bottom:.65rem;border-bottom:1px solid rgb(107 114 128 / .2)">
                        <div>
                            <div style="font-weight:800;font-size:.98rem;color:rgb(15 118 110)">🧪 TRGS 510 (2021) Kimyasal Depolama Uyumluluk &amp; Yerleşim Planlayıcısı</div>
                            <div style="font-size:.75rem;color:rgb(107 114 128);margin-top:.15rem">
                                24 resmi TRGS 510 depolama sınıfı (LGK 1–13) ·
                                <strong>{{ $dOzet['bolge_sayisi'] }}</strong> önerilen bölüm ·
                                <strong style="color:#b91c1c">{{ $dOzet['yasak_sayisi'] }}</strong> yasak çift
                                @if ($dOzet['ayni_depo_sayisi'] > 0)
                                    (<strong style="color:#dc2626">{{ $dOzet['ayni_depo_sayisi'] }} aynı depoda!</strong>)
                                @endif
                                · <strong style="color:#b45309">{{ $dOzet['sartli_sayisi'] }}</strong> şartlı çift
                            </div>
                        </div>
                        <div style="display:flex;gap:.4rem;flex-wrap:wrap;align-items:center">
                            <button type="button" wire:click="depolamaMatrisiPdfIndir"
                                style="font-size:.74rem;font-weight:700;padding:.28rem .6rem;border-radius:.42rem;border:1px solid rgb(15 118 110 / .45);background:rgb(15 118 110 / .09);color:rgb(15 118 110);cursor:pointer">
                                📄 Matris PDF
                            </button>
                            <button type="button" wire:click="depolamaMatrisiExcelIndir"
                                style="font-size:.74rem;font-weight:700;padding:.28rem .6rem;border-radius:.42rem;border:1px solid rgb(21 128 61 / .45);background:rgb(21 128 61 / .09);color:#15803d;cursor:pointer">
                                📊 Matris Excel (3 Sekme)
                            </button>
                            @if ($dOzet['yasak_sayisi'] > 0 || $dOzet['ayni_depo_sayisi'] > 0)
                                <button type="button" wire:click="depolamaCakismalariniDofeAktar"
                                    style="font-size:.74rem;font-weight:700;padding:.28rem .6rem;border-radius:.42rem;border:1px solid rgb(220 38 38 / .5);background:rgb(220 38 38 / .1);color:#b91c1c;cursor:pointer">
                                    ↗ Çakışmaları DÖF'e Aktar
                                </button>
                            @endif
                            <button type="button" wire:click="$set('matrisPanelAcik', false)"
                                style="font-size:.74rem;font-weight:700;padding:.28rem .58rem;border-radius:.42rem;border:1px solid rgb(107 114 128 / .35);background:transparent;cursor:pointer">
                                ✕ Kapat
                            </button>
                        </div>
                    </div>

                    {{-- 4 ALT SEKME --}}
                    <div style="display:flex;gap:.45rem;flex-wrap:wrap;margin-bottom:.9rem">
                        @foreach ([
                            'yerlesim' => '🏗️ Depo Bölümleri (A–G)',
                            'matris' => '📊 Canlı N×N Matris',
                            'karsilastir' => '⚖️ İki Kimyasalı Karşılaştır',
                            'trgs510' => '📚 TRGS 510 Tablosu (24 Sınıf)',
                        ] as $sk => $sAd)
                            <button type="button" wire:click="$set('matrisSekme', '{{ $sk }}')"
                                style="font-size:.76rem;font-weight:800;padding:.38rem .75rem;border-radius:.5rem;cursor:pointer;
                                    border:1.5px solid {{ $matrisSekme === $sk ? 'rgb(15 118 110)' : 'rgb(107 114 128 / .28)' }};
                                    background:{{ $matrisSekme === $sk ? 'rgb(15 118 110)' : 'transparent' }};
                                    color:{{ $matrisSekme === $sk ? '#fff' : 'inherit' }}">
                                {{ $sAd }}
                            </button>
                        @endforeach
                    </div>

                    {{-- SEKME 1: OTOMATİK DEPO BÖLÜMLERİ (A–G) --}}
                    @if ($matrisSekme === 'yerlesim')
                        @if (empty($analiz['bolgeler']))
                            <div style="padding:1.4rem;text-align:center;color:rgb(107 114 128);font-size:.82rem">
                                Önerilen depo yerleşimi oluşturmak için firmanın kimyasal envanterine madde ekleyin.
                            </div>
                        @else
                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(270px,1fr));gap:.75rem;margin-bottom:.85rem">
                                @foreach ($analiz['bolgeler'] as $b)
                                    <div style="border:1px solid rgb(107 114 128 / .24);border-top:4px solid {{ $b['renk'] }};border-radius:.65rem;padding:.75rem .85rem;background:rgb(107 114 128 / .03)">
                                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.4rem;margin-bottom:.45rem">
                                            <span style="font-size:.71rem;font-weight:800;padding:.14rem .45rem;border-radius:.35rem;background:{{ $b['renk'] }};color:#fff">Bölüm {{ $b['kod'] }}</span>
                                            <span style="font-size:.7rem;font-weight:700;color:rgb(107 114 128)">{{ implode(' · ', array_map(fn ($l) => 'LGK '.$l, $b['lgkler'])) }}</span>
                                        </div>
                                        <div style="font-weight:800;font-size:.86rem;margin-bottom:.45rem">{{ $b['ad'] }}</div>
                                        <div style="display:flex;flex-direction:column;gap:.28rem;margin-bottom:.55rem">
                                            @foreach ($b['maddeler'] as $bm)
                                                <div style="font-size:.76rem;padding:.24rem .45rem;border-radius:.38rem;background:var(--fi-body-bg, #fff);border:1px solid rgb(107 114 128 / .18);display:flex;justify-content:space-between;gap:.4rem">
                                                    <strong>{{ $bm['ad'] }}</strong>
                                                    <span style="font-size:.69rem;color:rgb(107 114 128);white-space:nowrap">LGK {{ $bm['lgk'] }} · {{ $bm['depo'] }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                        <div style="font-size:.72rem;color:rgb(107 114 128);line-height:1.4;border-top:1px dashed rgb(107 114 128 / .2);padding-top:.4rem">
                                            <strong>Önlem:</strong> {{ $b['onlem'] }}
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            @if (! empty($analiz['yasak_ciftler']))
                                <div style="font-size:.79rem;font-weight:800;color:#b91c1c;margin-bottom:.4rem">⛔ Yasak Depolama Çiftleri ({{ count($analiz['yasak_ciftler']) }})</div>
                                <div style="display:flex;flex-direction:column;gap:.4rem">
                                    @foreach ($analiz['yasak_ciftler'] as $yc)
                                        <div style="font-size:.76rem;padding:.45rem .65rem;border-radius:.45rem;border-left:3.5px solid #dc2626;background:rgb(220 38 38 / .06)">
                                            @if ($yc['ayni_depo'])
                                                <span style="display:inline-block;font-size:.66rem;font-weight:800;padding:.08rem .35rem;border-radius:.25rem;background:#dc2626;color:#fff;margin-right:.35rem">AYNI DEPO — ACİL AYIR</span>
                                            @endif
                                            <strong>{{ $yc['a'] }} (LGK {{ $yc['a_lgk'] }}) × {{ $yc['b'] }} (LGK {{ $yc['b_lgk'] }})</strong> — {{ $yc['baslik'] }}
                                            <div style="color:rgb(107 114 128);margin-top:.12rem">{{ $yc['kosul'] }}</div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        @endif

                    {{-- SEKME 2: CANLI TIKLANABİLİR N×N MATRİS --}}
                    @elseif ($matrisSekme === 'matris')
                        @if (count($mMaddeler) === 0)
                            <div style="padding:1.4rem;text-align:center;color:rgb(107 114 128);font-size:.82rem">Matris için aktif kimyasal kaydı bulunmamaktadır.</div>
                        @else
                            <div style="font-size:.74rem;color:rgb(107 114 128);margin-bottom:.55rem">
                                Herhangi bir hücreye (<strong style="color:#166534">+</strong>, <strong style="color:#b45309">!</strong>, <strong style="color:#991b1b">×</strong>) tıklayarak TRGS 510 kuralını ve kimyasal tepkime açıklamasını inceleyin.
                            </div>
                            <div style="overflow-x:auto">
                                <table style="width:100%;border-collapse:collapse;font-size:.75rem">
                                    <thead>
                                        <tr>
                                            <th style="text-align:left;padding:.4rem .55rem;border:1px solid rgb(107 114 128 / .25);background:rgb(107 114 128 / .08);min-width:210px"># / Kimyasal Madde (LGK · Bölüm)</th>
                                            @foreach ($mMaddeler as $j => $m)
                                                <th style="text-align:center;padding:.35rem .4rem;border:1px solid rgb(107 114 128 / .25);background:rgb(107 114 128 / .08);min-width:44px" title="{{ $m['ad'] }} (LGK {{ $m['lgk'] }})">
                                                    {{ $j + 1 }}<div style="font-size:.63rem;font-weight:600;color:rgb(107 114 128)">{{ $m['lgk'] }}</div>
                                                </th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($mMaddeler as $i => $m)
                                            <tr>
                                                <th style="text-align:left;padding:.38rem .55rem;border:1px solid rgb(107 114 128 / .25);font-weight:700">
                                                    {{ $i + 1 }}. {{ $m['ad'] }}
                                                    <span style="font-size:.66rem;padding:.05rem .32rem;border-radius:.25rem;background:rgb(107 114 128 / .14);margin-left:.25rem">LGK {{ $m['lgk'] }}</span>
                                                    <span style="font-size:.66rem;padding:.05rem .32rem;border-radius:.25rem;background:rgb(15 118 110 / .16);color:rgb(15 118 110);margin-left:.2rem">Bölüm {{ $m['bolge_kod'] }}</span>
                                                </th>
                                                @foreach ($mMaddeler as $j => $m2)
                                                    @php
                                                        $dur = $mHucreler[$i][$j] ?? 'uyumlu';
                                                        $seciliMi = $seciliHucreSatir === $i && $seciliHucreSutun === $j;
                                                        [$bg, $fg, $sim] = match ($dur) {
                                                            'kendi' => ['rgb(107 114 128 / .14)', '#64748b', '—'],
                                                            'yasak' => ['rgb(220 38 38 / .18)', '#991b1b', '×'],
                                                            'sartli' => ['rgb(217 119 6 / .2)', '#92400e', '!'],
                                                            default => ['rgb(21 128 61 / .16)', '#166534', '+'],
                                                        };
                                                    @endphp
                                                    <td style="padding:0;border:1px solid rgb(107 114 128 / .25);text-align:center;background:{{ $bg }};{{ $seciliMi ? 'outline:2px solid #0f766e;outline-offset:-2px' : '' }}">
                                                        @if ($i === $j)
                                                            <span style="display:block;padding:.38rem;color:{{ $fg }}">{{ $sim }}</span>
                                                        @else
                                                            <button type="button" wire:click="hucreSec({{ $i }}, {{ $j }})"
                                                                style="width:100%;height:100%;padding:.38rem;border:none;background:transparent;color:{{ $fg }};font-weight:800;font-size:.86rem;cursor:pointer">
                                                                {{ $sim }}
                                                            </button>
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            @if ($seciliDetay)
                                @php
                                    $sd = $seciliDetay['sonuc'];
                                    $sRenk = match ($sd['durum']) { 'yasak' => '#dc2626', 'sartli' => '#d97706', default => '#15803d' };
                                @endphp
                                <div style="margin-top:.8rem;padding:.75rem .95rem;border-radius:.6rem;border:1.5px solid {{ $sRenk }};background:rgb(107 114 128 / .04)">
                                    <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
                                        <div style="font-weight:800;font-size:.86rem;color:{{ $sRenk }}">
                                            {{ $sd['simge'] }} {{ $seciliDetay['a']['ad'] }} (LGK {{ $seciliDetay['a']['lgk'] }}) ↔ {{ $seciliDetay['b']['ad'] }} (LGK {{ $seciliDetay['b']['lgk'] }}) — {{ $sd['baslik'] }}
                                        </div>
                                        <span style="font-size:.7rem;font-weight:700;color:rgb(107 114 128)">{{ $sd['kural'] }}</span>
                                    </div>
                                    <div style="font-size:.78rem;margin-top:.3rem">{{ $sd['aciklama'] }}</div>
                                    <div style="font-size:.76rem;margin-top:.28rem;color:rgb(107 114 128)"><strong>Gerekli Koşul / Önlem:</strong> {{ $sd['kosul'] }}</div>
                                </div>
                            @endif
                        @endif

                    {{-- SEKME 3: İKİ KİMYASALI HIZLI KARŞILAŞTIR --}}
                    @elseif ($matrisSekme === 'karsilastir')
                        @php
                            $kSec = $this->karsilastirmaSecenekleri;
                            $kSonuc = $this->ikiliKarsilastirmaSonucu;
                        @endphp
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.75rem;margin-bottom:.85rem">
                            <div>
                                <label style="{{ $lbl }}">1. Kimyasal Madde</label>
                                <select wire:model.live="karsilastirA" style="{{ $inp }}">
                                    <option value="">— Madde seçin —</option>
                                    @if (! empty($kSec['envanter']))
                                        <optgroup label="Firma Envanteri">
                                            @foreach ($kSec['envanter'] as $k => $v)
                                                <option value="{{ $k }}">{{ $v }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                    <optgroup label="MEHSE Katalog (Hızlı Kontrol)">
                                        @foreach ($kSec['katalog'] as $k => $v)
                                            <option value="{{ $k }}">{{ $v }}</option>
                                        @endforeach
                                    </optgroup>
                                </select>
                            </div>
                            <div>
                                <label style="{{ $lbl }}">2. Kimyasal Madde</label>
                                <select wire:model.live="karsilastirB" style="{{ $inp }}">
                                    <option value="">— Madde seçin —</option>
                                    @if (! empty($kSec['envanter']))
                                        <optgroup label="Firma Envanteri">
                                            @foreach ($kSec['envanter'] as $k => $v)
                                                <option value="{{ $k }}">{{ $v }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                    <optgroup label="MEHSE Katalog (Hızlı Kontrol)">
                                        @foreach ($kSec['katalog'] as $k => $v)
                                            <option value="{{ $k }}">{{ $v }}</option>
                                        @endforeach
                                    </optgroup>
                                </select>
                            </div>
                        </div>

                        @if ($kSonuc)
                            @php
                                $ks = $kSonuc['sonuc'];
                                [$kBorder, $kBg, $kText, $kEtiket] = match ($ks['durum']) {
                                    'yasak' => ['#dc2626', 'rgb(220 38 38 / .08)', '#991b1b', '× KESİNLİKLE YASAK'],
                                    'sartli' => ['#d97706', 'rgb(217 119 6 / .09)', '#92400e', '! ŞARTLI DEPOLAMA'],
                                    default => ['#15803d', 'rgb(21 128 61 / .08)', '#166534', '+ BİRLİKTE DEPOLANABİLİR'],
                                };
                            @endphp
                            <div style="padding:.85rem 1rem;border-radius:.65rem;border:1.5px solid {{ $kBorder }};background:{{ $kBg }}">
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
                                    <strong style="font-size:.9rem;color:{{ $kText }}">{{ $kEtiket }} — {{ $ks['baslik'] }}</strong>
                                    <span style="font-size:.71rem;font-weight:700;color:rgb(107 114 128)">{{ $ks['kural'] }}</span>
                                </div>
                                <div style="font-size:.78rem;margin-top:.35rem">
                                    <strong>{{ $kSonuc['a']['ad'] }}</strong> (LGK {{ $kSonuc['a']['lgk'] }}) ↔ <strong>{{ $kSonuc['b']['ad'] }}</strong> (LGK {{ $kSonuc['b']['lgk'] }})
                                </div>
                                <div style="font-size:.79rem;margin-top:.3rem">{{ $ks['aciklama'] }}</div>
                                <div style="font-size:.77rem;margin-top:.3rem;padding-top:.35rem;border-top:1px dashed rgb(107 114 128 / .25)">
                                    <strong>Önlem / Koşul:</strong> {{ $ks['kosul'] }}
                                </div>
                            </div>
                        @else
                            <div style="font-size:.78rem;color:rgb(107 114 128)">Yukarıdan iki kimyasal seçtiğinizde TRGS 510 + kimyasal tepkime uyumluluğu anında hesaplanır.</div>
                        @endif

                    {{-- SEKME 4: TRGS 510 (2021) 24 SINIF REFERANS TABLOSU --}}
                    @elseif ($matrisSekme === 'trgs510')
                        @php $ref = $this->trgs510Ref; @endphp
                        <div style="display:flex;gap:.35rem;flex-wrap:wrap;margin-bottom:.75rem">
                            @foreach (\App\Support\KimyasalDepolamaMotoru::LGK_SINIFLARI as $lKod => $lBilgi)
                                <button type="button" wire:click="$set('referansLgk', '{{ $lKod }}')"
                                    title="{{ $lBilgi['ad'] }}"
                                    style="font-size:.72rem;font-weight:800;padding:.24rem .5rem;border-radius:.38rem;cursor:pointer;
                                        border:1.5px solid {{ $referansLgk === (string) $lKod ? $lBilgi['renk'] : 'rgb(107 114 128 / .28)' }};
                                        background:{{ $referansLgk === (string) $lKod ? $lBilgi['renk'] : 'transparent' }};
                                        color:{{ $referansLgk === (string) $lKod ? '#fff' : 'inherit' }}">
                                    LGK {{ $lKod }}
                                </button>
                            @endforeach
                        </div>
                        <div style="font-weight:800;font-size:.86rem;margin-bottom:.6rem">
                            LGK {{ $ref['sinif'] }} — {{ $ref['ad'] }}
                        </div>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:.7rem">
                            <div style="border:1px solid rgb(21 128 61 / .35);border-radius:.55rem;padding:.65rem .75rem;background:rgb(21 128 61 / .05)">
                                <div style="font-size:.75rem;font-weight:800;color:#166534;margin-bottom:.4rem">+ Uyumlu Sınıflar ({{ count($ref['uyumlu']) }})</div>
                                <div style="display:flex;gap:.3rem;flex-wrap:wrap">
                                    @forelse ($ref['uyumlu'] as $uk)
                                        <span style="font-size:.71rem;font-weight:700;padding:.12rem .4rem;border-radius:.3rem;background:#dcfce7;color:#166534">LGK {{ $uk }}</span>
                                    @empty
                                        <span style="font-size:.74rem;color:rgb(107 114 128)">Yok (tam izolasyon gerekir)</span>
                                    @endforelse
                                </div>
                            </div>
                            <div style="border:1px solid rgb(217 119 6 / .4);border-radius:.55rem;padding:.65rem .75rem;background:rgb(217 119 6 / .06)">
                                <div style="font-size:.75rem;font-weight:800;color:#92400e;margin-bottom:.4rem">! Şartlı Sınıflar ({{ count($ref['sartli']) }})</div>
                                <div style="display:flex;flex-direction:column;gap:.3rem;max-height:170px;overflow-y:auto">
                                    @forelse ($ref['sartli'] as $skItem)
                                        <div style="font-size:.72rem;line-height:1.35">
                                            <strong>LGK {{ $skItem['lgk'] }}:</strong> <span style="color:rgb(107 114 128)">{{ $skItem['kosul'] }}</span>
                                        </div>
                                    @empty
                                        <span style="font-size:.74rem;color:rgb(107 114 128)">Şartlı sınıf yok</span>
                                    @endforelse
                                </div>
                            </div>
                            <div style="border:1px solid rgb(220 38 38 / .4);border-radius:.55rem;padding:.65rem .75rem;background:rgb(220 38 38 / .05)">
                                <div style="font-size:.75rem;font-weight:800;color:#991b1b;margin-bottom:.4rem">× Yasak Sınıflar ({{ count($ref['yasak']) }})</div>
                                <div style="display:flex;gap:.3rem;flex-wrap:wrap">
                                    @forelse ($ref['yasak'] as $yk)
                                        <span style="font-size:.71rem;font-weight:700;padding:.12rem .4rem;border-radius:.3rem;background:#fee2e2;color:#991b1b">LGK {{ $yk }}</span>
                                    @empty
                                        <span style="font-size:.74rem;color:rgb(107 114 128)">Yasak sınıf yok</span>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            {{-- KİMYASAL SEÇ (CANLI KATALOG ARAMA) + KKDİK m.27 YASAL UYARI --}}
            <div style="{{ $kart }};border-color:rgb(15 118 110 / .35)">
                <div style="display:flex;justify-content:space-between;align-items:baseline;gap:.75rem;flex-wrap:wrap;margin-bottom:.4rem">
                    <label style="font-size:.82rem;font-weight:800">Kimyasal seç <span style="font-weight:600;color:rgb(15 118 110)">(Hızlı Katalog Ekle)</span></label>
                    <span style="font-size:.74rem;color:rgb(107 114 128)">Endüstriyel katalog + kullanıcı kütüphanesi · seçince 35 alan otomatik dolar</span>
                </div>
                <input type="text" wire:model.live.debounce.250ms="katalogSorgu"
                    placeholder="Madde adı, CAS No, EC No ya da gündelik adı (örn: aseton, tuz ruhu, kezzap, tiner, 67-64-1)"
                    style="width:100%;padding:.6rem .85rem;border-radius:.55rem;border:2px solid rgb(15 118 110 / .65);background:transparent;font-size:.86rem;font-weight:500">

                {{-- ANLIK KATALOG SONUÇ KARTLARI --}}
                @if (mb_strlen(trim($katalogSorgu)) >= 2)
                    <div style="margin-top:.65rem;display:flex;flex-direction:column;gap:.45rem;max-height:310px;overflow-y:auto;padding:.2rem 0">
                        @forelse ($this->katalogSonuclari as $item)
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap;padding:.6rem .8rem;border-radius:.6rem;border:1px solid rgb(107 114 128 / .25);background:rgb(15 118 110 / .03)">
                                <div style="min-width:220px;flex:1">
                                    <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                                        <strong style="font-size:.86rem">{{ $item['ad'] }}</strong>
                                        @if (filled($item['sinyal'] ?? null))
                                            <span style="font-size:.67rem;font-weight:800;padding:.08rem .38rem;border-radius:.3rem;background:{{ $item['sinyal'] === 'Tehlike' ? 'rgb(220 38 38 / .14)' : 'rgb(217 119 6 / .15)' }};color:{{ $item['sinyal'] === 'Tehlike' ? 'var(--mt-tehlike-koyu, #b91c1c)' : 'var(--mt-uyari, #b45309)' }}">
                                                {{ $item['sinyal'] }}
                                            </span>
                                        @endif
                                        @foreach ($item['ghs'] ?? [] as $gk)
                                            @if (isset($ghsIkonlar[$gk]))
                                                <img src="{{ $ghsIkonlar[$gk] }}" alt="{{ strtoupper($gk) }}" style="width:18px;height:18px;vertical-align:middle">
                                            @endif
                                        @endforeach
                                    </div>
                                    <div style="font-size:.74rem;color:rgb(107 114 128);margin-top:.15rem">
                                        @if (filled($item['cas'] ?? null)) CAS <strong>{{ $item['cas'] }}</strong> @endif
                                        @if (filled($item['formul'] ?? null)) · {{ $item['formul'] }} @endif
                                        @if (filled($item['en_ad'] ?? null)) · {{ $item['en_ad'] }} @endif
                                        @if (filled($item['h_ifadeleri'] ?? null)) · <span style="font-family:monospace">{{ \Illuminate\Support\Str::limit($item['h_ifadeleri'], 45) }}</span> @endif
                                    </div>
                                </div>
                                <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                                    <button type="button" wire:click="katalogdanEkle('{{ $item['anahtar'] }}', false)"
                                        style="padding:.36rem .7rem;border-radius:.45rem;border:none;background:rgb(15 118 110);color:#fff;font-size:.76rem;font-weight:700;cursor:pointer">
                                        + Türkçe adıyla ekle
                                    </button>
                                    @if (filled($item['en_ad'] ?? null))
                                        <button type="button" wire:click="katalogdanEkle('{{ $item['anahtar'] }}', true)"
                                            style="padding:.36rem .65rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;color:inherit;font-size:.74rem;font-weight:600;cursor:pointer">
                                            EN: {{ \Illuminate\Support\Str::limit($item['en_ad'], 18) }}
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div style="font-size:.8rem;color:rgb(107 114 128);padding:.5rem">
                                "{{ $katalogSorgu }}" için katalog eşleşmesi bulunamadı — sağ üstteki <strong>+ Madde ekle</strong> ile doğrudan ekleyebilirsiniz.
                            </div>
                        @endforelse
                    </div>
                @endif

                {{-- KKDİK m.27 YASAL UYARI BANDI --}}
                <div style="margin-top:.7rem;padding:.6rem .85rem;border-radius:.55rem;background:rgb(245 158 11 / .12);border:1px solid rgb(245 158 11 / .35);font-size:.76rem;line-height:1.45;color:var(--mt-uyari-koyu, #92400e)">
                    <strong>Katalog yasal GBF yerine geçmez.</strong> KKDİK Yönetmeliği kapsamındaki Güvenlik Bilgi Formu (GBF) ürüne özgü olarak, Türkçe ve Ek-18'e göre belgelendirilmiş Kimyasal Değerlendirme Uzmanınca hazırlanır (m.27); buradaki katalog verisi madde bazlıdır ve hazırlık kolaylığı sağlar. Resmî belge için tedarikçinizden güncel GBF isteyip satır çekmecesinden PDF olarak yükleyin.
                </div>
            </div>

            {{-- TOPLU EKLEME KARTI (EXCEL / CSV + METİN YAPIŞTIR) --}}
            @if ($topluAcik)
                <div style="{{ $kart }}">
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.75rem">
                        <span style="font-weight:800;font-size:.9rem">Toplu Kimyasal Ekle (Excel / Tablo Yapıştır)</span>
                        <div style="display:flex;gap:.45rem">
                            <x-filament::button size="xs" color="gray" outlined icon="heroicon-o-arrow-down-tray" wire:click="sablonIndir">
                                Excel şablonunu indir
                            </x-filament::button>
                            <button type="button" wire:click="$set('topluAcik', false)" style="font-size:.75rem;color:rgb(107 114 128);background:none;border:none;cursor:pointer">✕</button>
                        </div>
                    </div>

                    <div style="display:flex;gap:.45rem;margin-bottom:.75rem;flex-wrap:wrap">
                        @foreach (['excel' => '📊 Excel / CSV Yükle', 'metin' => '📋 Toplu Metin / Liste Yapıştır'] as $s => $et)
                            <button type="button" wire:click="$set('topluSekme', '{{ $s }}')"
                                style="padding:.36rem .75rem;border-radius:.45rem;font-size:.78rem;font-weight:700;cursor:pointer;
                                    border:1px solid {{ $topluSekme === $s ? 'rgb(15 118 110)' : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $topluSekme === $s ? 'rgb(15 118 110)' : 'transparent' }};
                                    color:{{ $topluSekme === $s ? '#fff' : 'inherit' }}">
                                {{ $et }}
                            </button>
                        @endforeach
                    </div>

                    @if ($topluSekme === 'excel')
                        <div style="display:flex;align-items:center;gap:.8rem;flex-wrap:wrap">
                            <input type="file" wire:model="excelDosyasi" accept=".xlsx,.xls,.csv" style="font-size:.8rem">
                            <x-filament::button size="sm" color="success" wire:click="excelYukle" wire:loading.attr="disabled">Yükle</x-filament::button>
                        </div>
                        <p style="margin:.45rem 0 0;font-size:.75rem;color:rgb(107 114 128)">Yalnız <strong>Madde Adı *</strong> zorunludur; CAS veya ad katalogla eşleşirse GHS, H/P, KKD, ilk yardım ve yangın alanları otomatik zenginleştirilir.</p>
                    @else
                        <textarea wire:model.live.debounce.300ms="topluMetin" rows="4"
                            placeholder="Her satıra 1 madde yapıştırın (Madde Adı ; CAS No ; Miktar Birim ; Depolama Yeri — ya da yalnız Madde Adı):&#10;Aseton ; 67-64-1 ; 50 L ; Boyahane Dolap 1&#10;Hidroklorik Asit ; 7647-01-0 ; 20 L ; Asit Deposu&#10;Çamaşır Suyu ; 7681-52-9 ; 100 L ; Temizlik Odası"
                            style="{{ $inp }};font-family:ui-monospace,monospace;font-size:.78rem"></textarea>
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:.5rem;flex-wrap:wrap;gap:.5rem">
                            <span style="font-size:.76rem;color:rgb(107 114 128)">Algılanan satır: <strong>{{ $this->topluMetinSatirSayisi }}</strong> · Katalog eşleşmesi otomatik uygulanır.</span>
                            <x-filament::button size="sm" color="success" wire:click="topluMetinEkle" :disabled="$this->topluMetinSatirSayisi === 0">
                                {{ $this->topluMetinSatirSayisi }} Maddeyi Toplu Ekle
                            </x-filament::button>
                        </div>
                    @endif

                    @if ($topluOzet)
                        <div style="margin-top:.65rem;padding:.5rem .75rem;border-radius:.5rem;background:rgb(21 128 61 / .1);color:var(--mt-basari, #15803d);font-size:.79rem;font-weight:700">✓ {{ $topluOzet }}</div>
                    @endif
                </div>
            @endif

            {{-- HIZLI FİLTRE + SATIR İÇİ KAYDET ŞERİDİ --}}
            <div style="{{ $kart }};padding:.75rem 1rem">
                <div class="mk-filtre">
                    <input type="text" wire:model.live.debounce.250ms="arama" placeholder="Tabloda ara (madde, CAS, H kodu, depo...)" style="{{ $inp }}">
                    <select wire:model.live="sinyalFiltre" style="{{ $inp }}">
                        <option value="">Sinyal (Tümü)</option>
                        <option value="Tehlike">Tehlike</option>
                        <option value="Dikkat">Dikkat</option>
                    </select>
                    <select wire:model.live="ghsFiltre" style="{{ $inp }}">
                        <option value="">GHS (Tümü)</option>
                        @foreach (\App\Support\KimyasalKatalogVerisi::GHS_PIKTOGRAMLARI as $gk => $gb)
                            <option value="{{ $gk }}">{{ $gb['kod'] }} · {{ $gb['ad'] }}</option>
                        @endforeach
                    </select>
                    <label style="display:inline-flex;align-items:center;gap:.35rem;font-size:.78rem;font-weight:600;white-space:nowrap;cursor:pointer">
                        <input type="checkbox" wire:model.live="gbfEksikFiltre">
                        GBF eksik
                    </label>
                    <div style="text-align:right">
                        @if ($ozet['toplam'] > 0)
                            <x-filament::button size="xs" color="gray" outlined icon="heroicon-o-check" wire:click="tumSatirlariKaydet">
                                Şimdi kaydet
                            </x-filament::button>
                        @endif
                    </div>
                </div>
            </div>

            {{-- 12 SÜTUNLU INLINE DÜZENLENEBİLİR ENVANTER TABLOSU --}}
            <div style="{{ $kart }};padding:.75rem 0">
                <div style="padding:0 1.1rem .6rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;font-size:.76rem;color:rgb(107 114 128)">
                    <span>Satır içinden hızlı düzenleyebilir (alan dışına çıkınca otomatik kaydedilir) veya <strong>Aç →</strong> ile 35 alanlı teknik çekmeceyi açabilirsiniz.</span>
                    <span><strong>{{ $toplamGosterilen }}</strong> / {{ $ozet['toplam'] }} madde</span>
                </div>

                @if ($this->gosterilenUrunler->isEmpty())
                    <div style="margin:0 1.1rem;border:1.5px dashed rgb(107 114 128 / .3);border-radius:.75rem;padding:2.3rem 1.2rem;text-align:center;color:rgb(107 114 128)">
                        <div style="font-size:.92rem;font-weight:700;margin-bottom:.3rem">Bu firmada gösterilecek kimyasal madde yok.</div>
                        <div style="font-size:.8rem">Yukarıdaki <strong>Kimyasal seç</strong> arama kutusundan saniyeler içinde ekleyin, <strong>Toplu Ekle</strong> kullanın veya <strong>+ Madde ekle</strong>'ye tıklayın.</div>
                    </div>
                @else
                    <div style="overflow-x:auto">
                        <table style="width:100%;border-collapse:collapse;min-width:1280px;font-size:.79rem">
                            <thead>
                                <tr style="border-top:1px solid rgb(107 114 128 / .18);border-bottom:1.5px solid rgb(107 114 128 / .22);text-align:left;font-size:.7rem;color:rgb(107 114 128);text-transform:uppercase;letter-spacing:.03em">
                                    <th style="padding:.55rem .5rem .55rem 1rem;width:32px">#</th>
                                    <th style="padding:.55rem .45rem;min-width:190px;cursor:pointer" wire:click="sirala('urun_adi')">Madde adı ⇅</th>
                                    <th style="padding:.55rem .45rem;width:118px;cursor:pointer" wire:click="sirala('cas_no')">CAS No ⇅</th>
                                    <th style="padding:.55rem .45rem;width:102px;cursor:pointer" wire:click="sirala('fiziksel_hal')">Fiziksel hâl ⇅</th>
                                    <th style="padding:.55rem .45rem;width:78px">Miktar</th>
                                    <th style="padding:.55rem .45rem;width:76px">Birim</th>
                                    <th style="padding:.55rem .45rem;min-width:135px;cursor:pointer" wire:click="sirala('depolama_yeri')">Depolama yeri ⇅</th>
                                    <th style="padding:.55rem .45rem;width:96px;cursor:pointer" wire:click="sirala('sinyal_kelime')">Sinyal ⇅</th>
                                    <th style="padding:.55rem .45rem;min-width:205px">H ifadeleri</th>
                                    <th style="padding:.55rem .45rem;min-width:170px">Gerekli KKD</th>
                                    <th style="padding:.55rem .45rem;min-width:135px">Uyarılar</th>
                                    <th class="mk-sticky-right" style="padding:.55rem 1rem .55rem .65rem;width:145px;text-align:right">İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->gosterilenUrunler as $idx => $s)
                                    @php
                                        /** @var \App\Models\KimyasalUrun $m */
                                        $m = $s['model'];
                                        $secili = $acikUrunId === $m->id;
                                    @endphp
                                    <tr wire:key="kim-satir-{{ $m->id }}" style="border-bottom:1px solid rgb(107 114 128 / .14);background:{{ $secili ? 'rgb(15 118 110 / .06)' : 'transparent' }}">
                                        <td style="padding:.55rem .5rem .55rem 1rem;vertical-align:top;font-weight:700;color:rgb(107 114 128)">{{ $idx + 1 }}</td>
                                        <td style="padding:.45rem .45rem;vertical-align:top">
                                            <input type="text" wire:model="satirlar.{{ $m->id }}.urun_adi" wire:blur="satirKaydet({{ $m->id }})" style="{{ $tinp }};font-weight:700">
                                            @if ($m->ghsKodlari())
                                                <div style="display:flex;gap:.2rem;margin-top:.25rem;flex-wrap:wrap">
                                                    @foreach ($m->ghsKodlari() as $gk)
                                                        @if (isset($ghsIkonlar[$gk]))
                                                            <img src="{{ $ghsIkonlar[$gk] }}" title="{{ \App\Support\KimyasalKatalogVerisi::GHS_PIKTOGRAMLARI[$gk]['ad'] ?? strtoupper($gk) }}" style="width:17px;height:17px">
                                                        @endif
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                        <td style="padding:.45rem .45rem;vertical-align:top">
                                            <input type="text" wire:model="satirlar.{{ $m->id }}.cas_no" wire:blur="satirKaydet({{ $m->id }})" placeholder="67-64-1" style="{{ $tinp }};font-family:ui-monospace,monospace">
                                        </td>
                                        <td style="padding:.45rem .45rem;vertical-align:top">
                                            <select wire:model="satirlar.{{ $m->id }}.fiziksel_hal" wire:change="satirKaydet({{ $m->id }})" style="{{ $tinp }}">
                                                @foreach (\App\Support\KimyasalKatalogVerisi::FIZIKSEL_HALLER as $k => $v)
                                                    <option value="{{ $k }}">{{ $v }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td style="padding:.45rem .45rem;vertical-align:top">
                                            <input type="text" wire:model="satirlar.{{ $m->id }}.miktar_sayi" wire:blur="satirKaydet({{ $m->id }})" placeholder="0" style="{{ $tinp }}">
                                        </td>
                                        <td style="padding:.45rem .45rem;vertical-align:top">
                                            <select wire:model="satirlar.{{ $m->id }}.birim" wire:change="satirKaydet({{ $m->id }})" style="{{ $tinp }}">
                                                @foreach (\App\Support\KimyasalKatalogVerisi::BIRIMLER as $k => $v)
                                                    <option value="{{ $k }}">{{ $v }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td style="padding:.45rem .45rem;vertical-align:top">
                                            <input type="text" wire:model="satirlar.{{ $m->id }}.depolama_yeri" wire:blur="satirKaydet({{ $m->id }})" placeholder="Depo / Dolap" style="{{ $tinp }}">
                                        </td>
                                        <td style="padding:.45rem .45rem;vertical-align:top">
                                            <select wire:model="satirlar.{{ $m->id }}.sinyal_kelime" wire:change="satirKaydet({{ $m->id }})" style="{{ $tinp }};font-weight:700;color:{{ ($satirlar[$m->id]['sinyal_kelime'] ?? '') === 'Tehlike' ? 'var(--mt-tehlike-koyu, #b91c1c)' : (($satirlar[$m->id]['sinyal_kelime'] ?? '') === 'Dikkat' ? 'var(--mt-uyari, #b45309)' : 'inherit') }}">
                                                @foreach (\App\Support\KimyasalKatalogVerisi::SINYAL_KELIMELERI as $k => $v)
                                                    <option value="{{ $k }}">{{ $v }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td style="padding:.45rem .45rem;vertical-align:top">
                                            <input type="text" wire:model="satirlar.{{ $m->id }}.h_ifadeleri" wire:blur="satirKaydet({{ $m->id }})" placeholder="H225, H319" style="{{ $tinp }};font-family:ui-monospace,monospace">
                                            @if ($s['h_listesi'])
                                                <div style="margin-top:.22rem;font-size:.69rem;color:rgb(107 114 128);line-height:1.3">
                                                    @foreach (array_slice($s['h_listesi'], 0, 2) as $hl)
                                                        <div><strong>{{ $hl['kod'] }}</strong> · {{ \Illuminate\Support\Str::limit($hl['aciklama'], 46) }}</div>
                                                    @endforeach
                                                    @if (count($s['h_listesi']) > 2)
                                                        <div style="color:rgb(15 118 110)">+{{ count($s['h_listesi']) - 2 }} ifade daha</div>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                        <td style="padding:.45rem .45rem;vertical-align:top">
                                            <input type="text" wire:model="satirlar.{{ $m->id }}.kkd" wire:blur="satirKaydet({{ $m->id }})" placeholder="Eldiven, gözlük..." style="{{ $tinp }}">
                                        </td>
                                        <td style="padding:.45rem .45rem;vertical-align:top">
                                            @if ($s['uyarilar'])
                                                <div style="display:flex;flex-direction:column;gap:.2rem">
                                                    @foreach (array_slice($s['uyarilar'], 0, 3) as $uy)
                                                        @php
                                                            $st = match ($uy['renk']) {
                                                                'danger' => 'background:rgb(220 38 38 / .14);color:#b91c1c',
                                                                'warning' => 'background:rgb(217 119 6 / .15);color:#b45309',
                                                                default => 'background:rgb(107 114 128 / .14);color:rgb(107 114 128)',
                                                            };
                                                        @endphp
                                                        <span style="display:inline-block;font-size:.67rem;font-weight:800;padding:.1rem .38rem;border-radius:.3rem;{{ $st }}">{{ $uy['metin'] }}</span>
                                                    @endforeach
                                                </div>
                                            @else
                                                <span style="color:var(--mt-basari, #15803d);font-weight:700;font-size:.73rem">✓ Tam</span>
                                            @endif
                                        </td>
                                        <td class="mk-sticky-right" style="padding:.45rem 1rem .45rem .65rem;vertical-align:top;text-align:right;white-space:nowrap">
                                            <button type="button" wire:click="cekmeceAc({{ $m->id }})"
                                                style="font-size:.74rem;font-weight:800;padding:.28rem .58rem;border-radius:.42rem;border:1px solid rgb(15 118 110 / .45);background:rgb(15 118 110 / .09);color:rgb(15 118 110);cursor:pointer">
                                                Aç →
                                            </button>
                                            @if ($m->sdsVarMi())
                                                <button type="button" wire:click="sdsIndir({{ $m->id }})" title="GBF PDF indir"
                                                    style="font-size:.72rem;font-weight:700;padding:.28rem .42rem;border-radius:.42rem;border:1px solid rgb(21 128 61 / .35);color:var(--mt-basari, #15803d);background:transparent;cursor:pointer;margin-left:.2rem">
                                                    GBF
                                                </button>
                                            @endif
                                            <button type="button" wire:click="sil({{ $m->id }})" wire:confirm="'{{ $m->urun_adi }}' silinsin mi?"
                                                style="font-size:.72rem;font-weight:700;padding:.28rem .46rem;border-radius:.42rem;border:1px solid rgb(220 38 38 / .35);color:var(--mt-tehlike-koyu, #b91c1c);background:transparent;cursor:pointer;margin-left:.2rem">
                                                Sil
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div style="padding:.75rem 1.1rem 0">
                    <x-filament::button size="xs" color="gray" outlined icon="heroicon-o-plus" wire:click="bosMaddeEkle">
                        + Madde ekle
                    </x-filament::button>
                </div>
            </div>

            {{-- ALT AKORDEON: KAYNAK NOTLARI & UYUMSUZLUK REHBERİ --}}
            <div style="{{ $kart }};padding:.8rem 1.1rem">
                <button type="button" wire:click="$toggle('kaynakNotlariAcik')"
                    style="width:100%;display:flex;justify-content:space-between;align-items:center;background:none;border:none;cursor:pointer;padding:0;color:inherit;text-align:left">
                    <span style="font-weight:800;font-size:.86rem">{{ $kaynakNotlariAcik ? '▼' : '▶' }} Kaynak notları & reaktivite özeti · {{ $ozet['toplam'] }} madde</span>
                    <span style="font-size:.73rem;color:rgb(107 114 128)">Yalnız ekranda görünür, PDF/Excel'e basılmaz</span>
                </button>
                @if ($kaynakNotlariAcik)
                    <div style="margin-top:.7rem;padding-top:.7rem;border-top:1px solid rgb(107 114 128 / .16);display:flex;flex-direction:column;gap:.55rem;font-size:.78rem">
                        @forelse ($this->tumUrunler as $s)
                            @php $d = $s['detay']; @endphp
                            <div style="padding:.5rem .7rem;border-radius:.5rem;background:rgb(107 114 128 / .06)">
                                <strong>{{ $s['model']->urun_adi }}</strong>
                                @if (filled($d['veri_kaynagi'])) <span style="font-size:.71rem;color:rgb(15 118 110)">· {{ $d['veri_kaynagi'] }}</span> @endif
                                @if (filled($d['kaynak_notu'])) <div style="margin-top:.15rem;color:rgb(107 114 128)">{{ $d['kaynak_notu'] }}</div> @endif
                                @if (filled($d['uyumsuz'])) <div style="margin-top:.15rem;color:var(--mt-tehlike-koyu, #b91c1c)"><strong>Birlikte depolanmamalı:</strong> {{ $d['uyumsuz'] }}</div> @endif
                            </div>
                        @empty
                            <div style="color:rgb(107 114 128)">Henüz kayıtlı madde yok.</div>
                        @endforelse
                    </div>
                @endif
            </div>
        @endif
    </div>

    {{-- SAĞDAN AÇILAN "SATIR ALANLARI" DETAY ÇEKMECESİ (6 BÖLÜM, 35+ ALAN + GBF PDF YÜKLEME) --}}
    @if ($acikUrunId && $cekmece)
        <div style="position:fixed;inset:0;z-index:60;display:flex;justify-content:flex-end;background:rgb(15 23 42 / .48)">
            <div wire:click="cekmeceKapat" style="flex:1"></div>
            <div style="width:min(680px, 96vw);height:100vh;overflow-y:auto;background:var(--fi-body-bg, #fff);border-left:1.5px solid rgb(107 114 128 / .28);box-shadow:-12px 0 36px rgb(0 0 0 / .24);display:flex;flex-direction:column">
                {{-- ÇEKMECE ÜST BAŞLIK --}}
                <div style="position:sticky;top:0;z-index:5;background:var(--fi-body-bg, #fff);border-bottom:1px solid rgb(107 114 128 / .2);padding:.85rem 1.15rem;display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
                    <div>
                        <div style="font-size:.72rem;font-weight:700;color:rgb(15 118 110);text-transform:uppercase">
                            Satır alanları · {{ $drawerIndeks !== false ? ($drawerIndeks + 1).'. madde / '.$toplamGosterilen : '' }}
                        </div>
                        <div style="font-size:1.05rem;font-weight:800">{{ $cekmece['urun_adi'] ?: 'Yeni Madde' }}</div>
                    </div>
                    <div style="display:flex;gap:.35rem;align-items:center">
                        <button type="button" wire:click="cekmeceKomsu(-1)" style="font-size:.74rem;font-weight:700;padding:.3rem .55rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;cursor:pointer">← Önceki</button>
                        <button type="button" wire:click="cekmeceKomsu(1)" style="font-size:.74rem;font-weight:700;padding:.3rem .55rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;cursor:pointer">Sonraki →</button>
                        <button type="button" wire:click="cekmeceKapat" style="font-size:.78rem;font-weight:800;padding:.3rem .6rem;border-radius:.4rem;border:1px solid rgb(220 38 38 / .35);color:var(--mt-tehlike-koyu, #b91c1c);background:transparent;cursor:pointer">✕ Kapat</button>
                    </div>
                </div>

                {{-- ÇEKMECE GÖVDESİ (6 BÖLÜM) --}}
                <div style="padding:1.05rem 1.2rem;display:flex;flex-direction:column;gap:1.15rem">

                    {{-- BÖLÜM 1: TEMEL + GBF PDF YÜKLEME --}}
                    <div>
                        <div style="font-size:.74rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:rgb(15 118 110);margin-bottom:.55rem">1 · Temel Bilgiler & GBF (SDS)</div>
                        <div class="mk-drawer-grid2">
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">Madde adı <span style="color:var(--mt-tehlike, #dc2626)">*</span></label>
                                <input type="text" wire:model="cekmece.urun_adi" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">CAS No</label>
                                <input type="text" wire:model="cekmece.cas_no" placeholder="Örn: 67-64-1" style="{{ $inp }};font-family:ui-monospace,monospace">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">EC No</label>
                                <input type="text" wire:model="cekmece.ec_no" placeholder="Örn: 200-662-2" style="{{ $inp }};font-family:ui-monospace,monospace">
                            </div>
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">Üretici / tedarikçi</label>
                                <input type="text" wire:model="cekmece.tedarikci" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">GBF tarihi</label>
                                <input type="date" wire:model="cekmece.sds_tarihi" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">GBF sürümü</label>
                                <input type="text" wire:model="cekmece.gbf_surumu" placeholder="Örn. v3, Rev.2" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">KDU Ad Soyad (KKDİK m.27)</label>
                                <input type="text" wire:model="cekmece.kdu_ad_soyad" placeholder="Kimyasal Değerlendirme Uzmanı" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">KDU Sertifika No & Geçerlilik</label>
                                <input type="text" wire:model="cekmece.kdu_sertifika_no" placeholder="Örn: KDU-A-0-0123 / 2029" style="{{ $inp }};font-family:ui-monospace,monospace">
                            </div>
                            <div style="grid-column:span 2">
                                <label style="display:inline-flex;align-items:center;gap:.4rem;font-size:.77rem;font-weight:600;cursor:pointer">
                                    <input type="checkbox" wire:model="cekmece.turkce_gbf_uygun">
                                    GBF Türkçe hazırlanmış ve KKDİK Ek-18 onaylı KDU imzası doğrulanmıştır
                                </label>
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Fiziksel hâl</label>
                                <select wire:model="cekmece.fiziksel_hal" style="{{ $inp }}">
                                    @foreach (\App\Support\KimyasalKatalogVerisi::FIZIKSEL_HALLER as $k => $v)
                                        <option value="{{ $k }}">{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="{{ $lbl }}">UN No (Taşımacılık)</label>
                                <input type="text" wire:model="cekmece.un_no" placeholder="Örn: 1090" style="{{ $inp }};font-family:ui-monospace,monospace">
                            </div>
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">Kimyasal formül</label>
                                <input type="text" wire:model="cekmece.formul" placeholder="Örn: C3H6O" style="{{ $inp }};font-family:ui-monospace,monospace">
                            </div>
                            <div style="grid-column:span 2;padding:.65rem .8rem;border-radius:.55rem;border:1px dashed rgb(15 118 110 / .45);background:rgb(15 118 110 / .04)">
                                <label style="{{ $lbl }}">📎 Gerçek GBF / SDS PDF Dosyası (MEHSE Arşivi)</label>
                                @if ($cekmece['sds_var'] ?? false)
                                    <div style="font-size:.76rem;margin-bottom:.4rem;color:var(--mt-basari, #15803d);font-weight:700">
                                        ✓ Yüklü dosya: {{ $cekmece['sds_dosya_adi'] }}
                                        <button type="button" wire:click="sdsIndir({{ $acikUrunId }})" style="margin-left:.45rem;color:rgb(15 118 110);text-decoration:underline;background:none;border:none;cursor:pointer">İndir</button>
                                    </div>
                                @endif
                                <input type="file" wire:model="cekmeceSdsDosya" accept=".pdf,.doc,.docx" style="font-size:.78rem">
                            </div>
                        </div>
                    </div>

                    {{-- BÖLÜM 2: KULLANIM VE DEPOLAMA --}}
                    <div style="padding-top:.85rem;border-top:1px solid rgb(107 114 128 / .18)">
                        <div style="font-size:.74rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:rgb(15 118 110);margin-bottom:.55rem">2 · Kullanım ve Depolama</div>
                        <div class="mk-drawer-grid2">
                            <div>
                                <label style="{{ $lbl }}">Miktar</label>
                                <input type="text" wire:model="cekmece.miktar_sayi" placeholder="200" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Birim</label>
                                <select wire:model="cekmece.birim" style="{{ $inp }}">
                                    @foreach (\App\Support\KimyasalKatalogVerisi::BIRIMLER as $k => $v)
                                        <option value="{{ $k }}">{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Kullanım amacı / süreci</label>
                                <input type="text" wire:model="cekmece.kullanim_alani" placeholder="Boyahane temizlik, yüzey hazırlık..." style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Depolama yeri</label>
                                <input type="text" wire:model="cekmece.depolama_yeri" placeholder="Yanıcı Dolap 1, Kimyasal Deposu..." style="{{ $inp }}">
                            </div>
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">TRGS 510 Depolama Sınıfı (LGK) <span style="font-weight:500;color:rgb(107 114 128)">— GBF Böl. 7.2 / 15</span></label>
                                <select wire:model="cekmece.lgk_sinifi" style="{{ $inp }}">
                                    <option value="">Otomatik belirle (GHS + H-kodlarından)</option>
                                    @foreach (\App\Support\KimyasalDepolamaMotoru::LGK_SINIFLARI as $lKod => $lBilgi)
                                        <option value="{{ $lKod }}">LGK {{ $lKod }} — {{ $lBilgi['ad'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">Depolama koşulu</label>
                                <textarea wire:model="cekmece.depolama" rows="2" style="{{ $inp }}"></textarea>
                            </div>
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}" style="color:var(--mt-tehlike-koyu, #b91c1c)">Birlikte depolanmamalı (Uyumsuzluk)</label>
                                <textarea wire:model="cekmece.uyumsuz" rows="2" placeholder="Örn: kuvvetli oksitleyiciler, asitler, çamaşır suyu" style="{{ $inp }};border-color:rgb(220 38 38 / .38)"></textarea>
                            </div>
                        </div>
                    </div>

                    {{-- BÖLÜM 3: ZARARLILIK & 9 GHS PİKTOGRAMI --}}
                    <div style="padding-top:.85rem;border-top:1px solid rgb(107 114 128 / .18)">
                        <div style="font-size:.74rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:rgb(15 118 110);margin-bottom:.55rem">3 · Zararlılık & 9 GHS Piktogramı</div>
                        <div style="margin-bottom:.7rem">
                            <label style="{{ $lbl }}">Sinyal kelimesi</label>
                            <select wire:model="cekmece.sinyal_kelime" style="{{ $inp }};max-width:220px">
                                @foreach (\App\Support\KimyasalKatalogVerisi::SINYAL_KELIMELERI as $k => $v)
                                    <option value="{{ $k }}">{{ $v }}</option>
                                @endforeach
                            </select>
                        </div>

                        <label style="{{ $lbl }}">Piktogramlar (Tıklayarak seçin)</label>
                        <div class="mk-ghs-grid" style="margin-bottom:.75rem">
                            @foreach (\App\Support\KimyasalKatalogVerisi::GHS_PIKTOGRAMLARI as $gk => $gb)
                                @php $sec = in_array($gk, $cekmece['ghs'] ?? [], true); @endphp
                                <button type="button" wire:click="ghsToggle('{{ $gk }}')"
                                    style="display:flex;align-items:center;gap:.45rem;padding:.4rem .5rem;border-radius:.5rem;text-align:left;cursor:pointer;
                                        border:1.5px solid {{ $sec ? 'var(--mt-tehlike, #dc2626)' : 'rgb(107 114 128 / .28)' }};
                                        background:{{ $sec ? 'rgb(220 38 38 / .08)' : 'transparent' }};color:inherit">
                                    @if (isset($ghsIkonlar[$gk]))
                                        <img src="{{ $ghsIkonlar[$gk] }}" alt="{{ $gb['kod'] }}" style="width:24px;height:24px;flex-shrink:0">
                                    @endif
                                    <span style="font-size:.71rem;line-height:1.2">
                                        <strong style="display:block">{{ $gb['kod'] }}</strong>
                                        <span>{{ $gb['ad'] }}</span>
                                    </span>
                                </button>
                            @endforeach
                        </div>

                        <div class="mk-drawer-grid2">
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">H ifadeleri</label>
                                <input type="text" wire:model.live.debounce.300ms="cekmece.h_ifadeleri" placeholder="Örn: H225, H319, H336" style="{{ $inp }};font-family:ui-monospace,monospace">
                                @php $cozulenH = \App\Support\KimyasalKatalogVerisi::hKodlariniCoz($cekmece['h_ifadeleri'] ?? ''); @endphp
                                @if ($cozulenH)
                                    <div style="margin-top:.35rem;padding:.45rem .65rem;border-radius:.45rem;background:rgb(107 114 128 / .07);font-size:.73rem;line-height:1.4">
                                        @foreach ($cozulenH as $hl)
                                            <div><strong>{{ $hl['kod'] }}</strong> · {{ $hl['aciklama'] }}</div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">P ifadeleri</label>
                                <input type="text" wire:model="cekmece.p_ifadeleri" placeholder="Örn: P210, P280, P305+P351+P338" style="{{ $inp }};font-family:ui-monospace,monospace">
                            </div>
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">Zararlılık sınıfı</label>
                                <textarea wire:model="cekmece.zararlilik_sinifi" rows="2" style="{{ $inp }}"></textarea>
                            </div>
                        </div>
                    </div>

                    {{-- BÖLÜM 4: KORUNMA --}}
                    <div style="padding-top:.85rem;border-top:1px solid rgb(107 114 128 / .18)">
                        <div style="font-size:.74rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:rgb(15 118 110);margin-bottom:.55rem">4 · Korunma, KKD & İlk Yardım</div>
                        <div class="mk-drawer-grid2">
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">Maruziyet sınır değeri (TWA / STEL)</label>
                                <input type="text" wire:model="cekmece.maruziyet" style="{{ $inp }}">
                            </div>
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">Gerekli KKD (Solunum / El / Göz)</label>
                                <textarea wire:model="cekmece.kkd" rows="2" style="{{ $inp }}"></textarea>
                            </div>
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">İlk yardım notu (Solunum / Deri / Göz / Yutma)</label>
                                <textarea wire:model="cekmece.ilk_yardim" rows="3" style="{{ $inp }}"></textarea>
                            </div>
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">Döküntü / sızıntı müdahalesi</label>
                                <textarea wire:model="cekmece.dokulme" rows="2" style="{{ $inp }}"></textarea>
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Kanserojenlik (IARC / CLP)</label>
                                <input type="text" wire:model="cekmece.kanserojenlik" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Sorumlu kişi / birim</label>
                                <input type="text" wire:model="cekmece.sorumlu" style="{{ $inp }}">
                            </div>
                        </div>
                    </div>

                    {{-- BÖLÜM 5: YANGIN VE PATLAMA --}}
                    <div style="padding-top:.85rem;border-top:1px solid rgb(107 114 128 / .18)">
                        <div style="font-size:.74rem;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:rgb(15 118 110);margin-bottom:.55rem">5 · Yangın ve Patlama (PKD / ATEX)</div>
                        <div class="mk-drawer-grid2">
                            <div>
                                <label style="{{ $lbl }}">Parlama noktası</label>
                                <input type="text" wire:model="cekmece.parlama_noktasi" placeholder="-20 °C" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">NFPA 704</label>
                                <input type="text" wire:model="cekmece.nfpa" placeholder="S:1 Y:3 R:0" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">LEL (%)</label>
                                <input type="text" wire:model="cekmece.lel" placeholder="2.5" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">UEL (%)</label>
                                <input type="text" wire:model="cekmece.uel" placeholder="12.8" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Otoyanma sıcaklığı</label>
                                <input type="text" wire:model="cekmece.otoyanma" placeholder="465 °C" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Buhar yoğunluğu</label>
                                <input type="text" wire:model="cekmece.buhar_yogunlugu" placeholder="2.0 (hava=1)" style="{{ $inp }}">
                            </div>
                            <div style="grid-column:span 2">
                                <label style="{{ $lbl }}">Yangın söndürme</label>
                                <textarea wire:model="cekmece.yangin" rows="2" style="{{ $inp }}"></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ÇEKMECE ALT SABİT AKSİYON BAR --}}
                <div style="position:sticky;bottom:0;background:var(--fi-body-bg, #fff);border-top:1px solid rgb(107 114 128 / .2);padding:.8rem 1.15rem;display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
                    <div style="display:flex;gap:.4rem">
                        <x-filament::button size="sm" color="success" icon="heroicon-o-check" wire:click="cekmeceKaydet">
                            Değişiklikleri Kaydet
                        </x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined wire:click="cogalt({{ $acikUrunId }})">
                            Çoğalt
                        </x-filament::button>
                    </div>
                    <button type="button" wire:click="sil({{ $acikUrunId }})" wire:confirm="Bu maddeyi silmek istiyor musunuz?"
                        style="font-size:.76rem;font-weight:700;color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer">
                        🗑 Satırı Sil
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- CANLI BELGE ÖNİZLEME OVERLAY (ÖZET TABLO + MADDE KARTLARI) --}}
    @if ($firma && $onizlemeAcik)
        <div style="position:fixed;inset:0;z-index:70;background:rgb(15 23 42 / .65);display:flex;flex-direction:column;padding:1.25rem;overflow-y:auto">
            <div style="max-width:1080px;width:100%;margin:0 auto;background:var(--mt-yuzey, #fff);color:var(--mt-metin-koyu, #0f172a);border-radius:.85rem;overflow:hidden;box-shadow:0 24px 60px rgb(0 0 0 / .4)">
                <div style="background:var(--mt-metin-koyu, #0f172a);color:#fff;padding:.75rem 1.15rem;display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap">
                    <div style="font-size:.86rem;font-weight:700">
                        Kimyasal Envanter: Canlı Belge Önizleme · {{ $firma->unvan }} ({{ $ozet['toplam'] }} madde)
                    </div>
                    <div style="display:flex;gap:.45rem">
                        <button type="button" wire:click="pdfBelgeIndir('belge')"
                            style="padding:.35rem .75rem;border-radius:.4rem;border:none;background:var(--mt-turkuaz, #0f766e);color:#fff;font-size:.76rem;font-weight:700;cursor:pointer">
                            📄 PDF · Belge İndir
                        </button>
                        <button type="button" wire:click="$set('onizlemeAcik', false)"
                            style="padding:.35rem .7rem;border-radius:.4rem;border:1px solid rgb(255 255 255 / .3);background:transparent;color:#fff;font-size:.76rem;font-weight:700;cursor:pointer">
                            ✕ Kapat
                        </button>
                    </div>
                </div>

                <div style="padding:1.5rem 1.75rem;max-height:80vh;overflow-y:auto">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid var(--mt-turkuaz, #0f766e);padding-bottom:.6rem;margin-bottom:.9rem">
                        <div>
                            <div style="font-size:1.15rem;font-weight:900;letter-spacing:.02em">KİMYASAL MADDE ENVANTERİ</div>
                            <div style="font-size:.75rem;color:var(--mt-metin, #475569)">Kimyasal Maddelerle Çalışmalarda İSG Yönetmeliği (RG 12.08.2013 - 28733)</div>
                        </div>
                        <span style="font-size:.7rem;font-weight:800;padding:.2rem .55rem;border-radius:.35rem;background:var(--mt-tehlike-zemin, #fef2f2);color:var(--mt-tehlike-koyu, #b91c1c);border:1px solid var(--mt-tehlike-kenar, #fecaca)">CANLI ÖNİZLEME</span>
                    </div>

                    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.5rem;font-size:.78rem;padding:.65rem .8rem;background:var(--mt-yuzey-2, #f8fafc);border:1px solid var(--mt-kenar-koyu, #cbd5e1);border-radius:.5rem;margin-bottom:1rem">
                        <div><span style="color:var(--mt-metin-soluk, #64748b)">İŞYERİ:</span> <strong>{{ $firma->unvan }}</strong></div>
                        <div><span style="color:var(--mt-metin-soluk, #64748b)">GBF TARİHİ EKSİK:</span> <strong>{{ $ozet['gbf_tarihsiz'] }} / {{ $ozet['toplam'] }}</strong></div>
                        <div><span style="color:var(--mt-metin-soluk, #64748b)">GBF PDF YÜKLÜ:</span> <strong>{{ $ozet['sds_var'] }} / {{ $ozet['toplam'] }}</strong></div>
                    </div>

                    <h3 style="font-size:.88rem;font-weight:800;color:var(--mt-turkuaz, #0f766e);margin:0 0 .45rem">1. Özet Tablo</h3>
                    <table style="width:100%;border-collapse:collapse;font-size:.75rem;margin-bottom:1.15rem">
                        <thead>
                            <tr style="background:var(--mt-kenar, #e2e8f0);text-align:left">
                                <th style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem">#</th>
                                <th style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem">Madde Adı</th>
                                <th style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem">CAS No</th>
                                <th style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem">Hâl / Miktar</th>
                                <th style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem">Depolama Yeri</th>
                                <th style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem">Sinyal & GHS</th>
                                <th style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem">H İfadeleri</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($this->tumUrunler as $i => $s)
                                @php $m = $s['model']; $d = $s['detay']; @endphp
                                <tr>
                                    <td style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem">{{ $i + 1 }}</td>
                                    <td style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem"><strong>{{ $m->urun_adi }}</strong></td>
                                    <td style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem;font-family:monospace">{{ $m->cas_no ?: '—' }}</td>
                                    <td style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem">{{ \App\Support\KimyasalKatalogVerisi::FIZIKSEL_HALLER[$m->fiziksel_hal ?? ''] ?? '—' }} · {{ $m->miktar ?: '—' }}</td>
                                    <td style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem">{{ $d['depolama_yeri'] ?: '—' }}</td>
                                    <td style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem">
                                        <strong>{{ $d['sinyal_kelime'] ?: '—' }}</strong>
                                        @foreach ($m->ghsKodlari() as $gk)
                                            @if (isset($ghsIkonlar[$gk])) <img src="{{ $ghsIkonlar[$gk] }}" style="width:16px;height:16px;vertical-align:middle"> @endif
                                        @endforeach
                                    </td>
                                    <td style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.35rem;font-family:monospace">{{ $d['h_ifadeleri'] ?: '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);padding:.8rem;text-align:center;color:var(--mt-metin-soluk, #64748b)">Kayıtlı madde yok.</td></tr>
                            @endforelse
                        </tbody>
                    </table>

                    @if ($this->tumUrunler->isNotEmpty())
                        <h3 style="font-size:.88rem;font-weight:800;color:var(--mt-turkuaz, #0f766e);margin:0 0 .5rem">2. Teknik Madde Kartları</h3>
                        <div style="display:flex;flex-direction:column;gap:.65rem">
                            @foreach ($this->tumUrunler as $i => $s)
                                @php $m = $s['model']; $d = $s['detay']; @endphp
                                <div style="border:1px solid var(--mt-kenar-koyu, #cbd5e1);border-radius:.5rem;padding:.7rem .9rem;font-size:.76rem">
                                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.35rem">
                                        <div><strong>{{ $i + 1 }}. {{ $m->urun_adi }}</strong> <span style="color:var(--mt-metin-soluk, #64748b)">(CAS: {{ $m->cas_no ?: '—' }} · UN: {{ $d['un_no'] ?: '—' }})</span></div>
                                        <div>
                                            @foreach ($m->ghsKodlari() as $gk)
                                                @if (isset($ghsIkonlar[$gk])) <img src="{{ $ghsIkonlar[$gk] }}" style="width:22px;height:22px;margin-left:2px"> @endif
                                            @endforeach
                                        </div>
                                    </div>
                                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.45rem;color:var(--mt-metin-koyu, #334155)">
                                        <div><strong>KKD:</strong> {{ $d['kkd'] ?: '—' }}</div>
                                        <div style="color:var(--mt-tehlike-koyu, #991b1b)"><strong>Birlikte Depolanmamalı:</strong> {{ $d['uyumsuz'] ?: '—' }}</div>
                                        <div><strong>İlk Yardım:</strong> {{ $d['ilk_yardim'] ?: '—' }}</div>
                                        <div><strong>Yangın / Parlama / LEL-UEL:</strong> {{ $d['parlama_noktasi'] ?: '—' }} · {{ $d['lel'] ?: '-' }}/{{ $d['uel'] ?: '-' }} · {{ $d['yangin'] ?: '—' }}</div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>
