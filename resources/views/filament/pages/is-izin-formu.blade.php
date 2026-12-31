@php
    $turuncu = 'var(--mt-uyari, rgb(245 158 11))';
    $yesil = 'var(--mt-basari-koyu, rgb(4 120 87))';
    $mor = 'var(--mt-vurgu, rgb(37 99 235))';
    $inp = 'margin-top:.3rem;width:100%;padding:.5rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent';
    $lbl = 'font-weight:600;font-size:.82rem';

    $durumRenk = [
        'taslak' => '#6b7280', 'onay_bekliyor' => '#b45309', 'onaylandi' => '#047857',
        'reddedildi' => '#ef4444', 'is_tamamlandi' => '#3b82f6', 'kapatildi' => '#6b7280', 'iptal' => '#ef4444',
    ];
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Yüksek riskli çalışmalar için iş izni (Permit to Work) düzenleyin. Kütüphaneden hazır bir
        izin türü seçip önlem/KKD listesini otomatik doldurabilir; düzenledikten sonra izni onaya
        gönderip <strong>onaylandı → iş tamamlandı → kapatıldı</strong> yaşam döngüsünü takip edebilirsiniz.
    </p>

    @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'calisma_izin_formu'])

    {{-- ÖZET KARTLARI — seçili firma, yoksa tüm firmalar --}}
    @php $oz = $this->ozet; @endphp
    <div class="mehse-kpi-4">
        @foreach ([
            ['Toplam izin', $oz['toplam'], '#0f766e'],
            ['Aktif izin', $oz['aktif'], '#047857'],
            ['Onay bekleyen', $oz['onay_bekleyen'], '#b45309'],
            ['Süresi geçen', $oz['suresi_gecen'], '#ef4444'],
        ] as [$etiket, $sayi, $renk])
            <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.75rem;padding:.8rem 1rem;border-left:4px solid {{ $renk }}">
                <div class="mehse-soluk">{{ $etiket }}</div>
                <div style="font-size:1.6rem;font-weight:700;color:{{ $renk }}">{{ $sayi }}</div>
            </div>
        @endforeach
    </div>
    <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:-.6rem">
        {{ $this->firma ? $this->firma->unvan.' için' : 'Tüm firmalarınız için' }} — aktif izin: onaylanmış ve geçerlilik süresi içinde.
    </p>

    {{-- 0. KÜTÜPHANE --}}
    <x-filament::section icon="heroicon-o-book-open" icon-color="primary">
        <x-slot name="heading">İzin Kütüphanesi</x-slot>
        <x-slot name="description">Hazır bir izin türü seçin — türler, önlemler, KKD, geçerlilik ve uyarılar otomatik dolar.</x-slot>

        <select wire:model.live="sablonSecim" style="{{ $inp }};max-width:34rem">
            <option value="">— Kütüphaneden seç (opsiyonel) —</option>
            <optgroup label="Hazır Katalog">
                @foreach ($this->sablonlar as $s)
                    @if ($s['kaynak'] === 'hazir')
                        <option value="hazir:{{ $s['anahtar'] }}">{{ $s['ad'] }}</option>
                    @endif
                @endforeach
            </optgroup>
            @if (collect($this->sablonlar)->firstWhere('kaynak', 'ozel'))
                <optgroup label="Kendi Şablonlarım">
                    @foreach ($this->sablonlar as $s)
                        @if ($s['kaynak'] === 'ozel')
                            <option value="ozel:{{ $s['anahtar'] }}">{{ $s['ad'] }}</option>
                        @endif
                    @endforeach
                </optgroup>
            @endif
        </select>

        @if (collect($this->sablonlar)->firstWhere('kaynak', 'ozel'))
            <div style="margin-top:.7rem;display:flex;gap:.4rem;flex-wrap:wrap">
                @foreach ($this->sablonlar as $s)
                    @if ($s['kaynak'] === 'ozel')
                        <span style="display:inline-flex;align-items:center;gap:.3rem;font-size:.75rem;border:1px solid rgb(107 114 128 / .3);border-radius:.4rem;padding:.15rem .5rem">
                            {{ $s['ad'] }}
                            <button type="button" wire:click="sablonSil({{ $s['anahtar'] }})" wire:confirm="Bu şablon kalıcı olarak silinsin mi?" style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer">✕</button>
                        </span>
                    @endif
                @endforeach
            </div>
        @endif
    </x-filament::section>

    {{-- 1. İŞ TANIMI & LOKASYON --}}
    <x-filament::section icon="heroicon-o-key" icon-color="warning">
        <x-slot name="heading">1. İş Tanımı ve Lokasyon</x-slot>

        <div class="mehse-izgara">
            <div>
                <label style="{{ $lbl }}">Firma Seçin <span class="mehse-hata">*</span></label>
                <select wire:model.live="firmaId" style="{{ $inp }}">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="{{ $lbl }}">Çalışma Alanı / Lokasyon</label>
                <input type="text" wire:model="calismaAlani" placeholder="Örn: Kazan Dairesi, Çatı Katı" style="{{ $inp }}">
            </div>
            <div>
                <label style="{{ $lbl }}">Başlangıç Zamanı</label>
                <input type="datetime-local" wire:model="baslangic" style="{{ $inp }}">
            </div>
            <div>
                <label style="{{ $lbl }}">Bitiş Zamanı</label>
                <input type="datetime-local" wire:model="bitis" style="{{ $inp }}">
            </div>
            <div>
                <label style="{{ $lbl }}">Geçerlilik (saat)</label>
                <input type="number" min="1" max="72" wire:model="gecerlilikSaat" placeholder="Örn: 8" style="{{ $inp }}">
                <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.2rem">Bitiş boşsa başlangıç + bu süre alınır.</p>
            </div>
        </div>
        <div style="margin-top:1rem">
            <label style="{{ $lbl }}">Yapılacak İşin Detayı</label>
            <textarea wire:model="isDetayi" rows="2" placeholder="Yapılacak işi detaylıca açıklayınız..." style="{{ $inp }};font-family:inherit;font-size:.85rem"></textarea>
        </div>
    </x-filament::section>

    @if ($this->firma)
        {{-- [ISG3] İşyeri Mevzuat Bağlam Şeridi (NACE, Tehlike Sınıfı, İGU Belge No, İşveren) --}}
        @php
            $ptwFirma = $this->firma;
            $ptwTehlike = $ptwFirma->tehlikeSinifiEtiketi();
            $ptwTehlikeRenk = match ($ptwFirma->tehlike_sinifi) {
                'cok_tehlikeli' => '#dc2626',
                'tehlikeli' => '#b45309',
                default => '#047857',
            };
        @endphp
        <div class="mehse-ptw-baglam" style="display:flex;flex-wrap:wrap;gap:.55rem 1.15rem;align-items:center;padding:.7rem 1rem;border-radius:.65rem;border:1px solid rgb(148 163 184 / .3);background:rgb(248 250 252 / .85);font-size:.8rem">
            <span style="font-weight:700">{{ $ptwFirma->unvan }}</span>
            <span style="display:inline-flex;align-items:center;padding:.15rem .55rem;border-radius:9999px;font-size:.72rem;font-weight:700;color:#fff;background:{{ $ptwTehlikeRenk }}">{{ $ptwTehlike }}</span>
            <span><strong>NACE:</strong> {{ $ptwFirma->nace_kodu ?: '—' }}</span>
            <span><strong>İSG Uzmanı:</strong> {{ $ptwFirma->igu?->ad_soyad ?: 'Atanmamış' }}@if ($ptwFirma->igu?->sertifika_no) ({{ $ptwFirma->igu->sertifika_no }})@endif</span>
            <span><strong>İşveren / Vekili:</strong> {{ $ptwFirma->isveren_ad ?: ($ptwFirma->isveren_vekili ?: '—') }}</span>
        </div>

        {{-- 2. İZİN TÜRÜ --}}
        <x-filament::section icon="heroicon-o-fire" icon-color="warning">
            <x-slot name="heading">2. İzin Türü (Birden Fazla Seçilebilir)</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.5rem">
                @foreach ($this->turler as $anahtar => $ad)
                    @php $secili = in_array($anahtar, $izinTurleri, true); @endphp
                    <button type="button" wire:click="izinTuruToggle('{{ $anahtar }}')"
                        style="padding:.6rem;border-radius:.5rem;cursor:pointer;font-size:.82rem;text-align:center;
                            border:2px solid {{ $secili ? $turuncu : 'rgb(107 114 128 / .3)' }};
                            background:{{ $secili ? 'rgb(245 158 11 / .1)' : 'transparent' }}">
                        {{ $ad }}
                    </button>
                @endforeach
            </div>
        </x-filament::section>

        {{-- 2b. ÇALIŞANLAR, TAŞERON, SAHA DENETİMİ --}}
        <x-filament::section icon="heroicon-o-users" icon-color="info">
            <x-slot name="heading">İzinde Çalışacak Personel</x-slot>
            <x-slot name="description">Firmanın aktif çalışanlarından seçin — ad ve görev izne kaydedilir.</x-slot>

            @if ($this->firmaCalisanlari->isEmpty())
                <p style="font-size:.82rem;color:rgb(107 114 128)">
                    Bu firmada kayıtlı aktif çalışan yok. Firma → Çalışanlar sekmesinden ekleyebilirsiniz.
                </p>
            @else
                <div x-data="{ ara: '' }">
                    <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap">
                        <input type="search" x-model="ara" placeholder="Çalışan ara..." style="{{ $inp }};max-width:18rem;margin-top:0">
                        <span style="font-size:.8rem;color:rgb(107 114 128)">{{ count($secilenCalisanlar) }} kişi seçildi</span>
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:.4rem;margin-top:.6rem;max-height:16rem;overflow-y:auto">
                        @foreach ($this->firmaCalisanlari as $c)
                            @php $secili = in_array($c->id, $secilenCalisanlar, true); @endphp
                            <button type="button" wire:click="calisanToggle({{ $c->id }})"
                                x-show="ara === '' || '{{ addslashes(mb_strtolower(strtr($c->ad_soyad.' '.$c->gorev, ['İ' => 'i', 'I' => 'ı']))) }}'.includes(ara.toLocaleLowerCase('tr'))"
                                style="text-align:left;padding:.45rem .65rem;border-radius:.4rem;cursor:pointer;font-size:.8rem;
                                    border:1px solid {{ $secili ? 'var(--mt-vurgu-parlak, #0ea5e9)' : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $secili ? 'rgb(14 165 233 / .08)' : 'transparent' }}">
                                {{ $secili ? '☑' : '☐' }} {{ $c->ad_soyad }}
                                @if ($c->gorev)
                                    <span class="mehse-soluk-metin">· {{ $c->gorev }}</span>
                                @endif
                            </button>
                        @endforeach
                    </div>

                    {{-- CANLI UYGUNLUK ROZETLERİ ("Şart tamamlanmadan iş başlamaz") --}}
                    @php $uyg = $this->calisanUygunluk; @endphp
                    @if ($uyg['secili_sayisi'] > 0)
                        <div style="margin-top:.75rem;padding:.65rem .85rem;border-radius:.55rem;border:1.5px solid {{ $uyg['uygun'] ? 'rgb(5 150 105 / .45)' : 'rgb(220 38 38 / .55)' }};background:{{ $uyg['uygun'] ? 'rgb(236 253 245 / .75)' : 'rgb(254 242 242 / .8)' }}">
                            <div style="display:flex;flex-wrap:wrap;gap:.55rem 1.2rem;align-items:center;font-size:.8rem;font-weight:700">
                                <span style="color:{{ $uyg['egitim_uygun'] ? '#047857' : '#b91c1c' }}">
                                    @if ($uyg['egitim_uygun'])
                                        ✅ Eğitimler geçerli
                                    @else
                                        ❌ Eğitim süresi doldu / eksik ({{ count($uyg['egitim_engelleri']) }})
                                    @endif
                                </span>
                                <span style="color:{{ $uyg['muayene_uygun'] ? '#047857' : '#b91c1c' }}">
                                    @if ($uyg['muayene_uygun'])
                                        ✅ Muayeneler geçerli
                                    @else
                                        ❌ Muayene süresi doldu / eksik ({{ count($uyg['muayene_engelleri']) }})
                                    @endif
                                </span>
                            </div>

                            @if (! $uyg['uygun'])
                                <ul style="margin:.45rem 0 .25rem;padding-left:1.1rem;font-size:.76rem;color:#991b1b;list-style:disc">
                                    @foreach ($uyg['engeller'] as $engelMetin)
                                        <li>{{ $engelMetin }}</li>
                                    @endforeach
                                </ul>
                                <div style="font-size:.72rem;color:#7f1d1d">
                                    Formu <strong>Taslak</strong> olarak kaydedebilirsiniz; ancak eksik/süresi dolmuş eğitim veya muayene kayıtları tamamlanmadan izin <strong>Onaylandı / Açık</strong> durumuna geçirilemez.
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem;margin-top:1rem">
                <div>
                    <label style="{{ $lbl }}">Taşeron (varsa)</label>
                    <input type="text" wire:model="taseron" placeholder="Taşeron firma adı — yoksa boş bırakın" style="{{ $inp }}">
                </div>
                <div>
                    <label style="{{ $lbl }}">Bağlı Saha Denetimi</label>
                    <select wire:model="sahaDenetimiId" style="{{ $inp }}">
                        <option value="">Bağlantı yok</option>
                        @foreach ($this->sahaDenetimleri as $id => $ad)
                            <option value="{{ $id }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="{{ $lbl }}">Bağlı Kurtarma Planı (Aynı Firma)</label>
                    <div style="display:flex;gap:.35rem;align-items:center">
                        <select wire:model="bagliKurtarmaPlaniId" style="{{ $inp }}">
                            <option value="">Bağlantı yok</option>
                            @foreach ($this->firmaKurtarmaPlanlari as $kpId => $kpAd)
                                <option value="{{ $kpId }}">{{ $kpAd }}</option>
                            @endforeach
                        </select>
                        <a href="{{ $this->kurtarmaPlaniUrl() }}" style="white-space:nowrap;font-size:.75rem;font-weight:700;padding:.42rem .55rem;border-radius:.4rem;border:1px solid #dc2626;color:#991b1b;text-decoration:none" title="Kurtarma Planları sayfasını aç">
                            🛟 Plan
                        </a>
                    </div>
                </div>
            </div>
        </x-filament::section>

        {{-- 3. GÜVENLİK ÖNLEMLERİ --}}
        <x-filament::section icon="heroicon-o-shield-check" icon-color="success">
            <x-slot name="heading">3. Güvenlik Önlemleri Kontrol Listesi</x-slot>
            <x-slot name="description">Aşağıdaki önlemlerin alındığını doğrulayınız</x-slot>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.4rem">
                @foreach ($this->onlemler as $madde)
                    @php $secili = in_array($madde, $secilenOnlemler, true); @endphp
                    <button type="button" wire:click="onlemToggle('{{ addslashes($madde) }}')"
                        style="text-align:left;padding:.5rem .7rem;border-radius:.4rem;cursor:pointer;font-size:.8rem;
                            border:1px solid {{ $secili ? $yesil : 'rgb(107 114 128 / .3)' }};
                            background:{{ $secili ? 'rgb(16 185 129 / .08)' : 'transparent' }}">
                        {{ $secili ? '☑' : '☐' }} {{ $madde }}
                    </button>
                @endforeach
            </div>
        </x-filament::section>

        {{-- 4. KKD --}}
        <x-filament::section icon="heroicon-o-shield-exclamation" icon-color="primary">
            <x-slot name="heading">4. Gerekli Kişisel Koruyucu Donanımlar</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:.5rem">
                @foreach ($this->kkdSecenekleri as $kkd)
                    @php $secili = in_array($kkd, $secilenKkdler, true); @endphp
                    <button type="button" wire:click="kkdToggle('{{ $kkd }}')"
                        style="padding:.5rem;border-radius:.5rem;cursor:pointer;font-size:.8rem;text-align:center;
                            border:2px solid {{ $secili ? $mor : 'rgb(107 114 128 / .3)' }};
                            background:{{ $secili ? 'rgb(37 99 235 / .1)' : 'transparent' }}">
                        {{ $kkd }}
                    </button>
                @endforeach
            </div>
        </x-filament::section>

        {{-- 4a. PTW OPERASYON KONTROLLERİ --}}
        <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="success">
            <x-slot name="heading">PTW Operasyon Kontrolleri</x-slot>
            <x-slot name="description">İzin türüne göre ilgisiz kontroller "Gerekli değil" gelir. Bekleyen veya uygun olmayan kontrol varken izin tam onaylanamaz.</x-slot>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.8rem">
                @foreach (config('isg.is_izin.operasyon_kontrolleri') as $anahtar => $k)
                    <div>
                        <label style="{{ $lbl }}">{{ $k['ad'] }}</label>
                        <select wire:model="kontroller.{{ $anahtar }}" style="{{ $inp }}">
                            @foreach (config('isg.is_izin.kontrol_durumlari') as $d => $etiket)
                                <option value="{{ $d }}">{{ $etiket }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>

            @php
                $gazZorunlu = array_intersect($izinTurleri, ['sicak_is', 'kapali_alan']) !== [];
                $lotoZorunlu = array_intersect($izinTurleri, ['elektrik', 'bakim', 'kapali_alan']) !== [];
                $sicakIsSecili = in_array('sicak_is', $izinTurleri, true);
            @endphp

            @if ($sicakIsSecili)
                <div style="margin-top:.85rem;padding:.7rem .85rem;border-radius:.5rem;border:1.5px solid rgb(220 38 38 / .45);background:rgb(254 242 242 / .6)">
                    <div style="font-size:.82rem;font-weight:700;color:#991b1b;margin-bottom:.4rem">
                        🔥 Sıcak İş İzni Zorunlu Onayları
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:.75rem 1.5rem;font-size:.8rem">
                        <label style="display:flex;align-items:center;gap:.45rem;font-weight:600;cursor:pointer">
                            <input type="checkbox" wire:model.live="sicakIsYanginGozcusu">
                            Yangın gözcüsü görevli ve sahada hazır
                        </label>
                        <label style="display:flex;align-items:center;gap:.45rem;font-weight:600;cursor:pointer">
                            <input type="checkbox" wire:model.live="sicakIsYanginSondurucu">
                            Yangın söndürücü (KKT / CO₂) çalışma noktasında hazır
                        </label>
                    </div>
                </div>
            @endif

            {{-- [ISG1] Sayısal Gaz Ölçümü & Dedektör Kalibrasyonu: sıcak iş / kapalı alanda otomatik açık, diğerlerinde açılabilir --}}
            <details @if ($gazZorunlu) open @endif style="margin-top:1rem;padding:.75rem;border-radius:.5rem;border:1px solid rgb(245 158 11 / .45);background:rgb(245 158 11 / .06)">
                <summary style="font-size:.82rem;font-weight:700;cursor:pointer;list-style-position:inside">
                    Sayısal Gaz Ölçümü ve Dedektör Kalibrasyonu
                    @if ($gazZorunlu)
                        <span style="color:var(--mt-uyari, #b45309);font-weight:600">(Sıcak İş / Kapalı Alan — Zorunlu)</span>
                    @else
                        <span style="color:var(--mt-metin-soluk, #64748b);font-weight:500">(İsteğe bağlı — açmak için tıklayın)</span>
                    @endif
                </summary>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.6rem;margin-top:.6rem">
                    <div>
                        <label style="{{ $lbl }}">O₂ (%) — [19.5–23.5]</label>
                        <input type="text" wire:model="gazO2" placeholder="Örn: 20.9" style="{{ $inp }}">
                    </div>
                    <div>
                        <label style="{{ $lbl }}">LEL (%) — [&lt;10]</label>
                        <input type="text" wire:model="gazLel" placeholder="Örn: 0" style="{{ $inp }}">
                    </div>
                    <div>
                        <label style="{{ $lbl }}">CO (ppm)</label>
                        <input type="text" wire:model="gazCo" placeholder="Örn: 0" style="{{ $inp }}">
                    </div>
                    <div>
                        <label style="{{ $lbl }}">H₂S (ppm)</label>
                        <input type="text" wire:model="gazH2s" placeholder="Örn: 0" style="{{ $inp }}">
                    </div>
                    <div>
                        <label style="{{ $lbl }}">Ölçüm Saati</label>
                        <input type="time" wire:model="gazSaat" style="{{ $inp }}">
                    </div>
                    <div>
                        <label style="{{ $lbl }}">Dedektör Kalibrasyon Tarihi</label>
                        <input type="date" wire:model="gazDedektorKalibrasyon" style="{{ $inp }}">
                    </div>
                </div>
            </details>

            {{-- [ISG1] LOTO (EKED) Kaydı: elektrik / bakım / kapalı alanda otomatik açık, diğerlerinde açılabilir --}}
            <details @if ($lotoZorunlu) open @endif style="margin-top:.8rem;padding:.75rem;border-radius:.5rem;border:1px solid rgb(14 165 233 / .45);background:rgb(14 165 233 / .06)">
                <summary style="font-size:.82rem;font-weight:700;cursor:pointer;list-style-position:inside">
                    LOTO (EKED — Kilitleme / Etiketleme) Kaydı
                    @if ($lotoZorunlu)
                        <span style="color:var(--mt-vurgu, #0369a1);font-weight:600">(Elektrik / Bakım / Kapalı Alan — Zorunlu)</span>
                    @else
                        <span style="color:var(--mt-metin-soluk, #64748b);font-weight:500">(İsteğe bağlı — açmak için tıklayın)</span>
                    @endif
                </summary>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.6rem;margin-top:.6rem">
                    <div>
                        <label style="{{ $lbl }}">LOTO Kilit / Etiket No</label>
                        <input type="text" wire:model="lotoKilitNo" placeholder="Örn: LOTO-2026-14" style="{{ $inp }}">
                    </div>
                    <div>
                        <label style="{{ $lbl }}">İzole Edilen Enerji / Ekipman</label>
                        <input type="text" wire:model="lotoCihaz" placeholder="Örn: Ana Dağıtım Panosu Şalter #3" style="{{ $inp }}">
                    </div>
                </div>
            </details>
        </x-filament::section>

        {{-- 4b. UYARILAR & ÖZEL KOŞULLAR --}}
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger">
            <x-slot name="heading">Uyarılar ve Özel Koşullar</x-slot>

            @if ($uyarilar)
                <div style="display:flex;flex-direction:column;gap:.35rem;margin-bottom:.75rem">
                    @foreach ($uyarilar as $i => $u)
                        <div style="display:flex;align-items:center;gap:.5rem;font-size:.8rem;background:rgb(239 68 68 / .06);border:1px solid rgb(239 68 68 / .25);border-radius:.4rem;padding:.4rem .6rem">
                            <span style="flex:1">⚠ {{ $u }}</span>
                            <button type="button" wire:click="uyariSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer">✕</button>
                        </div>
                    @endforeach
                </div>
            @endif

            <label style="{{ $lbl }}">Özel Koşullar / Ek Notlar</label>
            <textarea wire:model="ozelKosullar" rows="2" placeholder="Örn: Gaz ölçümü her 2 saatte tekrarlanacak; çalışma yalnızca gündüz vardiyasında." style="{{ $inp }};font-family:inherit;font-size:.85rem"></textarea>
        </x-filament::section>

        {{-- 5. ONAYCILAR --}}
        <x-filament::section icon="heroicon-o-pencil-square" icon-color="danger">
            <x-slot name="heading">5. Onaycılar</x-slot>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem">
                <div>
                    <label style="{{ $lbl }}">1. Onaycı — Başlık</label>
                    <input type="text" wire:model="onay1Baslik" placeholder="Saha Sorumlusu / Formen" style="{{ $inp }};margin-bottom:.4rem">
                    <label style="{{ $lbl }}">Ad Soyad</label>
                    <input type="text" wire:model="onay1Ad" placeholder="Ad Soyad" style="{{ $inp }}">
                </div>
                <div>
                    <label style="{{ $lbl }}">2. Onaycı — Başlık</label>
                    <input type="text" wire:model="onay2Baslik" placeholder="İSG Uzmanı / İşveren Vekili" style="{{ $inp }};margin-bottom:.4rem">
                    <label style="{{ $lbl }}">Ad Soyad</label>
                    <input type="text" wire:model="onay2Ad" placeholder="Ad Soyad" style="{{ $inp }}">
                </div>
            </div>
            <p style="font-size:.78rem;color:rgb(107 114 128);margin-top:.6rem">
                Form kaydedildikten sonra aşağıdaki "Geçmiş İş İzinleri" listesinden
                <strong>Onaya Gönder → 1. Onaycı Onayla / 2. Onaycı Onayla</strong> adımlarını yürütün.
                İki onay tamamlanınca izin <strong>Onaylandı</strong> olur ve çalışma yetkisi verilmiş sayılır.
                Sahada ıslak / dijital onay imzası toplamak için üst çubuktaki <strong>Tablette / QR İmzalat</strong> aracını kullanabilirsiniz.
            </p>
        </x-filament::section>

        {{-- 6. GEÇMİŞ İZİNLER --}}
        @if ($this->gecmisFormlar->isNotEmpty())
            <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                <x-slot name="heading">Geçmiş İş İzinleri</x-slot>

                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.8rem;min-width:760px">
                        <tr>
                            <th class="mehse-th">İzin No / Alan</th>
                            <th class="mehse-th">Durum</th>
                            <th class="mehse-th">Onaylar</th>
                            <th class="mehse-th">Geçerlilik</th>
                            <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                        </tr>
                        @foreach ($this->gecmisFormlar as $f)
                            <tr style="border-bottom:1px solid rgb(107 114 128 / .12)">
                                <td style="padding:.4rem .5rem">
                                    <strong>{{ $f->izin_no }}</strong><br>
                                    <span class="mehse-soluk-metin">{{ $f->calisma_alani ?: 'Alan belirtilmedi' }}</span>
                                    @if ($f->calisanlar || $f->taseron)
                                        <br><span class="mehse-soluk">
                                            {{ $f->calisanlar ? count($f->calisanlar).' çalışan' : '' }}{{ $f->calisanlar && $f->taseron ? ' · ' : '' }}{{ $f->taseron ? 'Taşeron: '.$f->taseron : '' }}
                                        </span>
                                    @endif
                                </td>
                                <td style="padding:.4rem .5rem;white-space:nowrap">
                                    <span style="display:inline-block;padding:.1rem .5rem;border-radius:.4rem;font-size:.75rem;color:#fff;background:{{ $durumRenk[$f->durum] ?? 'var(--mt-metin-soluk, #6b7280)' }}">
                                        {{ $f->durumEtiketi() }}
                                    </span>
                                    @if ($f->suresiGectiMi())
                                        <br><span style="font-size:.75rem;color:var(--mt-tehlike-koyu, #b91c1c)">süre doldu</span>
                                    @endif
                                </td>
                                <td style="padding:.4rem .5rem;font-size:.75rem">
                                    @if ($f->durum === 'taslak')
                                        —
                                    @else
                                        1: {{ $f->onay1Etiketi() }}{{ $f->onay1_tarih ? ' ('.$f->onay1_tarih->format('d.m H:i').')' : '' }}<br>
                                        2: {{ $f->onay2Etiketi() }}{{ $f->onay2_tarih ? ' ('.$f->onay2_tarih->format('d.m H:i').')' : '' }}
                                        @if ($f->red_gerekcesi)
                                            <br><span class="mehse-hata">Ret: {{ $f->red_gerekcesi }}</span>
                                        @endif
                                    @endif
                                    @if (in_array($f->durum, ['taslak', 'onay_bekliyor']) && ($gazEngeli = $f->gazOlcumEngeli()))
                                        <br><span class="mehse-hata">⚠ {{ $gazEngeli }}</span>
                                    @endif
                                    @if ($f->kontroller !== null)
                                        @php
                                            $uygunDegil = $f->kontrolAdlari('uygun_degil');
                                            $bekleyen = $f->kontrolAdlari('bekliyor');
                                        @endphp
                                        <br>
                                        @if ($uygunDegil)
                                            <span class="mehse-hata">✕ Uygun değil: {{ implode(', ', $uygunDegil) }}</span>
                                        @elseif ($bekleyen)
                                            <span style="color:var(--mt-uyari, #b45309)">⏳ {{ count($bekleyen) }} kontrol bekliyor</span>
                                        @else
                                            <span style="color:var(--mt-basari-koyu, #047857)">✓ Kontroller tamam</span>
                                        @endif
                                    @endif
                                </td>
                                <td style="padding:.4rem .5rem;font-size:.75rem;white-space:nowrap">
                                    {{ $f->baslangic?->format('d.m.Y H:i') ?: '—' }}<br>{{ $f->bitis?->format('d.m.Y H:i') ?: '—' }}
                                </td>
                                <td style="padding:.4rem .5rem;text-align:right;white-space:nowrap">
                                    @if ($f->durum === 'taslak')
                                        <x-filament::button size="xs" color="warning" wire:click="onayaGonder({{ $f->id }})">Onaya Gönder</x-filament::button>
                                    @elseif ($f->durum === 'onay_bekliyor')
                                        @if ($f->onay1_durum !== 'onayladi')
                                            <x-filament::button size="xs" color="success" wire:click="onayla({{ $f->id }}, 1)">1. Onaycı</x-filament::button>
                                        @endif
                                        @if ($f->onay2_durum !== 'onayladi')
                                            <x-filament::button size="xs" color="success" wire:click="onayla({{ $f->id }}, 2)">2. Onaycı</x-filament::button>
                                        @endif
                                        <x-filament::button size="xs" color="danger" wire:click="islemBaslat({{ $f->id }}, 'reddet')">Reddet</x-filament::button>
                                    @elseif ($f->durum === 'onaylandi')
                                        <x-filament::button size="xs" color="info" wire:click="isiTamamla({{ $f->id }})">İş Tamamlandı</x-filament::button>
                                        <x-filament::button size="xs" color="gray" wire:click="islemBaslat({{ $f->id }}, 'kapat')">Kapat</x-filament::button>
                                    @elseif ($f->durum === 'is_tamamlandi')
                                        <x-filament::button size="xs" color="gray" wire:click="islemBaslat({{ $f->id }}, 'kapat')">Kapat (Saha Teslim)</x-filament::button>
                                    @endif

                                    @if (! in_array($f->durum, ['kapatildi', 'iptal']))
                                        <x-filament::button size="xs" color="success" outlined wire:click="islemBaslat({{ $f->id }}, 'kontroller')">Kontroller</x-filament::button>
                                    @endif
                                    <x-filament::button size="xs" color="info" outlined tag="a" :href="$this->kurtarmaPlaniUrl($f->id)">
                                        🛟 Kurtarma{{ $f->relationLoaded('kurtarmaPlanlari') && $f->kurtarmaPlanlari->isNotEmpty() ? ' ('.$f->kurtarmaPlanlari->first()->plan_kodu.')' : '' }}
                                    </x-filament::button>
                                    <x-filament::button size="xs" color="gray" wire:click="gecmisPdf({{ $f->id }})">PDF</x-filament::button>
                                    @if (! in_array($f->durum, ['kapatildi', 'iptal']))
                                        <x-filament::button size="xs" color="danger" wire:click="iptalEt({{ $f->id }})" wire:confirm="Bu iş izni iptal edilsin mi?">İptal</x-filament::button>
                                    @endif
                                    <x-filament::button size="xs" color="danger" wire:click="gecmisSil({{ $f->id }})" wire:confirm="Bu iş izni kaydı kalıcı olarak silinsin mi?">Sil</x-filament::button>
                                </td>
                            </tr>

                            @if ($islemId === $f->id)
                                <tr>
                                    <td colspan="5" style="padding:.6rem .5rem;background:rgb(107 114 128 / .06)">
                                        @if ($islemTuru === 'kontroller')
                                            <strong style="font-size:.82rem">PTW operasyon kontrolleri: {{ $f->izin_no }}</strong>
                                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.6rem;margin-top:.5rem">
                                                @foreach (config('isg.is_izin.operasyon_kontrolleri') as $anahtar => $k)
                                                    <div>
                                                        <label style="{{ $lbl }}">{{ $k['ad'] }}</label>
                                                        <select wire:model="islemKontroller.{{ $anahtar }}" style="{{ $inp }}">
                                                            @foreach (config('isg.is_izin.kontrol_durumlari') as $d => $etiket)
                                                                <option value="{{ $d }}">{{ $etiket }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                @endforeach
                                            </div>
                                            @if ($f->gazOlcumuGerekliMi())
                                                <div style="margin-top:.75rem;padding:.65rem;border-radius:.5rem;border:1px solid rgb(245 158 11 / .45);background:rgb(245 158 11 / .06)">
                                                    <div style="font-size:.82rem;font-weight:700">Gaz Ölçümü (tam onay için O₂ ve LEL zorunlu)</div>
                                                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.6rem;margin-top:.5rem">
                                                        @foreach (['gaz_o2' => 'O₂ (%) — 19,5–23,5', 'gaz_lel' => 'LEL (%) — 10 altı', 'gaz_co' => 'CO (ppm)', 'gaz_h2s' => 'H₂S (ppm)'] as $alan => $etiket)
                                                            <div>
                                                                <label for="olcum-{{ $alan }}" style="{{ $lbl }}">{{ $etiket }}</label>
                                                                <input id="olcum-{{ $alan }}" type="text" inputmode="decimal" wire:model="islemOlcum.{{ $alan }}" style="{{ $inp }}">
                                                            </div>
                                                        @endforeach
                                                        <div>
                                                            <label for="olcum-gaz_saat" style="{{ $lbl }}">Ölçüm Saati</label>
                                                            <input id="olcum-gaz_saat" type="time" wire:model="islemOlcum.gaz_saat" style="{{ $inp }}">
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif
                                        @elseif ($islemTuru === 'reddet')
                                            <label style="{{ $lbl }}">Ret Gerekçesi <span class="mehse-hata">*</span></label>
                                            <textarea wire:model="islemNotu" rows="2" style="{{ $inp }};font-family:inherit;font-size:.82rem"></textarea>
                                        @else
                                            <label style="{{ $lbl }}">Kapanış Notu</label>
                                            <textarea wire:model="islemNotu" rows="2" style="{{ $inp }};font-family:inherit;font-size:.82rem"></textarea>
                                            <label style="display:flex;align-items:center;gap:.4rem;font-size:.82rem;cursor:pointer;margin-top:.5rem">
                                                <input type="checkbox" wire:model="islemSahaTeslim"> Saha temiz/güvenli teslim alındı
                                            </label>
                                        @endif
                                        <div style="margin-top:.6rem;display:flex;gap:.4rem">
                                            <x-filament::button size="xs" wire:click="islemiUygula">{{ $islemTuru === 'kontroller' ? 'Kontrolleri Kaydet' : 'Uygula' }}</x-filament::button>
                                            <x-filament::button size="xs" color="gray" wire:click="islemIptal">Vazgeç</x-filament::button>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </table>
                </div>
            </x-filament::section>
        @endif
    @else
        @include('filament.components.firma-sec-bos')
    @endif
</x-filament-panels::page>
