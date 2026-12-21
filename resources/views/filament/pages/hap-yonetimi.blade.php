@php
    $ay = $this->veri['yillik_ayarlar'] ?? [];
    $yf = $this->veri['yatak_ve_fiziki'] ?? [];
    $pe = $this->veri['personel_ve_envanter'] ?? [];
    $oye = $this->veri['oye_ekibi'] ?? [];
    $sorumlular = $this->veri['sema_sorumlulari'] ?? [];
    $komisyon = $this->veri['hap_komisyonu'] ?? [];
    $afetTimleri = $this->veri['afet_timleri'] ?? [];
    $mevzuatTakvimi = $this->veri['mevzuat_takvimi'] ?? [];
    $eksikler = $this->veri['eksikler_listesi'] ?? [];
    $tebligKayitlari = $this->veri['oye_teblig_kayitlari'] ?? [];
    $revizyonlar = $this->veri['revizyon_gecmisi'] ?? [];
    $dogrulamalar = $this->dogrulamalar;
    $mevzuat = $this->mevzuat;
    $geriSayimlar = $this->yasalGeriSayimlar;
    $arsivler = $this->arsivler;
    $sablonlar = $this->sablonlar;
    $sekmeler = \App\Filament\Pages\HapYonetimi::SEKMELER;

    $imzaliTebligSayisi = collect($oye)->filter(fn ($m) => (($tebligKayitlari[$m['id'] ?? '']['asil_durum'] ?? '') === 'İmzalı Tebellüğ Alındı'))->count();
    $aktifOlay = (array) ($this->veri['aktif_olay'] ?? []);
    $ampAktif = ! empty($aktifOlay['aktif']);
    $analiz72 = $this->analiz72Saat;

    $uyariSayisi = collect($oye)->filter(fn ($m) => filled($m['uyari'] ?? null))->count();
    $acikEksikSayisi = collect($eksikler)->filter(fn ($e) => empty($e['tamamlandi']))->count();
    $hataSayisi = collect($dogrulamalar)->where('durum', 'err')->count();

    $alan = 'width:100%;padding:.45rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $kucukAlan = $alan.';padding:.32rem .45rem;font-size:.78rem';
    $lb = 'display:block;font-size:.75rem;font-weight:600;margin-bottom:.22rem;color:rgb(100 116 139)';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')

    @if ($ampAktif)
        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.6rem;padding:.75rem 1rem;border-radius:.75rem;margin-bottom:.65rem;background:#dc2626;color:#fff;font-size:.84rem;font-weight:700">
            <div>
                ● CANLI AMP AKTİF: {{ $aktifOlay['olay_adi'] ?: 'Aktif Olay/Tatbikat' }} · {{ $aktifOlay['amp_seviyesi'] ?? '' }} · {{ $aktifOlay['renk_kodu'] ?? '' }}
            </div>
            <button type="button" wire:click="sekmeSec('kriz')" style="background:#fff;color:#b91c1c;border:none;border-radius:.45rem;padding:.32rem .75rem;font-weight:800;font-size:.76rem;cursor:pointer">
                OYM Komuta Ekranına Git →
            </button>
        </div>
    @endif

    <style>
        .hap-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: .85rem; }
        .hap-grid-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: .85rem; }
        .hap-grid-4 { display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: .75rem; }
        .hap-tab-bar { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: .25rem; }
        .hap-tab-btn {
            display: inline-flex; align-items: center; gap: .4rem;
            padding: .5rem .8rem; border-radius: .6rem; font-size: .79rem; font-weight: 700;
            border: 1.5px solid rgb(148 163 184 / .35); background: transparent; cursor: pointer;
            transition: all .15s ease;
        }
        .hap-tab-btn:hover { border-color: var(--mt-vurgu, #2563eb); }
        .hap-tab-btn.aktif {
            background: var(--mt-vurgu, #2563eb); color: #fff; border-color: var(--mt-vurgu, #2563eb);
        }
        .hap-badge {
            display: inline-flex; align-items: center; justify-content: center;
            padding: .08rem .42rem; border-radius: 9999px; font-size: .68rem; font-weight: 800;
        }
        .hap-dogrula-bar { display: flex; flex-wrap: wrap; gap: .45rem; margin-bottom: .35rem; }
        .hap-pill-ok { background: rgb(22 163 74 / .12); color: #15803d; border: 1px solid rgb(22 163 74 / .3); }
        .hap-pill-warn { background: rgb(217 119 6 / .12); color: #b45309; border: 1px solid rgb(217 119 6 / .35); }
        .hap-pill-err { background: rgb(220 38 38 / .12); color: #dc2626; border: 1px solid rgb(220 38 38 / .35); }
        .dark .hap-pill-ok { color: #86efac; }
        .dark .hap-pill-warn { color: #fcd34d; }
        .dark .hap-pill-err { color: #fca5a5; }
        .hap-pill-bilgi { background: rgb(100 116 139 / .1); color: #475569; border: 1px solid rgb(100 116 139 / .3); }
        .dark .hap-pill-bilgi { color: #cbd5e1; }
        .hap-oye-kart {
            border: 1px solid rgb(148 163 184 / .3); border-radius: .75rem; padding: .9rem;
            margin-bottom: .75rem; background: var(--mt-yuzey, #fff);
        }
        .dark .hap-oye-kart { background: rgb(24 24 27 / .7); border-color: rgb(255 255 255 / .1); }
        .hap-oye-kart.uyarili { border-left: 4px solid #d97706; }
        .hap-eksik-kart {
            border: 1px solid rgb(148 163 184 / .3); border-radius: .75rem; padding: .8rem .95rem;
            margin-bottom: .65rem; background: var(--mt-yuzey, #fff);
        }
        .dark .hap-eksik-kart { background: rgb(24 24 27 / .7); border-color: rgb(255 255 255 / .1); }
        .hap-eksik-kart.kritik { border-left: 4px solid #dc2626; }
        .hap-eksik-kart.yuksek { border-left: 4px solid #d97706; }
        .hap-eksik-kart.orta { border-left: 4px solid #2563eb; }
        .hap-eksik-kart.tamam { border-left: 4px solid #16a34a; opacity: .72; }
        .hap-table { width: 100%; border-collapse: collapse; font-size: .8rem; }
        .hap-table th {
            text-align: left; padding: .5rem .55rem; font-size: .72rem; text-transform: uppercase;
            letter-spacing: .03em; color: rgb(100 116 139); border-bottom: 1.5px solid rgb(148 163 184 / .3);
        }
        .hap-table td { padding: .42rem .45rem; border-bottom: 1px solid rgb(148 163 184 / .16); vertical-align: middle; }
        .hap-uyari-kutu {
            display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem;
            padding: .5rem .7rem; border-radius: .5rem; margin-bottom: .7rem; font-size: .78rem;
            background: rgb(217 119 6 / .12); border: 1px solid rgb(217 119 6 / .35); color: #92400e;
        }
        .dark .hap-uyari-kutu { color: #fde68a; }
    </style>

    <p class="mehse-bolum-aciklama">
        <strong>{{ $this->veri['hastane_adi'] ?? 'Bursa Şehir Hastanesi' }}</strong> — Orijinal <strong>{{ $ay['kaynak_dosya'] ?? 'HAP 2027 (güncel)3.docx' }}</strong> bazlı tek kaynak yönetim paneli.
        Sayısal verileri, OYE ve birim sorumlularını güncelleyin; 1.443 sayfalık Word belgesinin biçimini, tablolarını ve Şema 2.1/2.2 kutucuklarını bozmadan <strong>İç Nüsha</strong> veya <strong>KVKK Maskeli (8.939 GSM · 7.801 Ev Adresi · Kişisel E-posta)</strong> çıktısını tek tıkla üretin.
    </p>

    {{-- ÜST KPI KARTLARI --}}
    <div class="acil-kpi-grid">
        <div class="acil-kpi" style="border-top-color:#2563eb">
            <div class="acil-kpi-lbl">Plan Künyesi ({{ $ay['dokuman_kodu'] ?? 'AD.PL.01' }})</div>
            <div class="acil-kpi-val">HAP {{ $ay['plan_yili'] ?? '2027' }}</div>
            <div class="acil-kpi-sub">Rev. {{ $ay['ana_plan_revizyon_no'] ?? '06' }} ({{ $ay['ana_plan_revizyon_tarihi'] ?? '08.09.2026' }}) · {{ $ay['sayfa_sayisi'] ?? '1443' }} sayfa</div>
        </div>

        <div class="acil-kpi" style="border-top-color:{{ $hataSayisi > 0 ? '#dc2626' : '#15803d' }}">
            <div class="acil-kpi-lbl">Tescilli Yatak Kapasitesi</div>
            <div class="acil-kpi-val">{{ number_format((int) ($yf['tescilli_toplam_yatak'] ?? 0), 0, ',', '.') }}</div>
            <div class="acil-kpi-sub">{{ number_format((int) ($yf['klinik_yatak'] ?? 0), 0, ',', '.') }} Klinik · {{ number_format((int) ($yf['yogun_bakim_yatak'] ?? 0), 0, ',', '.') }} YBÜ · +{{ $yf['artirilabilir_yatak_adet'] ?? 0 }} Afet</div>
        </div>

        <div class="acil-kpi" style="border-top-color:#0f766e">
            <div class="acil-kpi-lbl">Toplam İnsan Kaynağı</div>
            <div class="acil-kpi-val">{{ number_format((int) ($pe['personel_genel_toplam'] ?? 0), 0, ',', '.') }}</div>
            <div class="acil-kpi-sub">{{ number_format((int) ($pe['kamu_personeli_toplam'] ?? 0), 0, ',', '.') }} Kamu · {{ number_format((int) ($pe['iss_firma_personeli'] ?? 0), 0, ',', '.') }} İSS</div>
        </div>

        <div class="acil-kpi" style="border-top-color:#7c3aed">
            <div class="acil-kpi-lbl">72 Saat Altyapı &amp; KBRN</div>
            <div class="acil-kpi-val">{{ (int) ($yf['jenerator_sabit'] ?? 0) + (int) ($yf['jenerator_seyyar'] ?? 0) }} Jeneratör</div>
            <div class="acil-kpi-sub">KBRN: <strong>{{ $ay['kbrn_durumu'] ?? '—' }}</strong> · Su: {{ number_format((int) ($yf['su_deposu_m3'] ?? 0), 0, ',', '.') }} m³</div>
        </div>

        <div class="acil-kpi" style="border-top-color:{{ ($mevzuat['uyum_yuzde'] ?? 0) >= 85 ? '#15803d' : '#d97706' }}">
            <div class="acil-kpi-lbl">Mevzuat Uyumu (RG 31072)</div>
            <div class="acil-kpi-val">%{{ $mevzuat['uyum_yuzde'] ?? 0 }}</div>
            <div class="acil-kpi-sub">
                Afet Timi: <strong>{{ $mevzuat['uygun_tim_sayisi'] ?? 0 }}/{{ $mevzuat['zorunlu_tim_sayisi'] ?? 6 }}</strong> · Komisyon: {{ $mevzuat['komisyon_dolu'] ?? 0 }}/{{ $mevzuat['komisyon_toplam'] ?? 19 }} · {{ $acikEksikSayisi }} açık eksik
            </div>
        </div>
    </div>

    {{-- CANLI TUTARLILIK DENETİM ÇUBUĞU --}}
    <div class="hap-dogrula-bar">
        @foreach ($dogrulamalar as $d)
            @php
                $cls = match ($d['durum']) {
                    'ok' => 'hap-pill-ok',
                    'warn' => 'hap-pill-warn',
                    default => 'hap-pill-err',
                };
                $ikon = match ($d['durum']) {
                    'ok' => '✓',
                    'warn' => '!',
                    default => '✕',
                };
            @endphp
            <span class="acil-pill {{ $cls }}">{{ $ikon }} {{ $d['mesaj'] }}</span>
        @endforeach
    </div>

    {{-- 7 SEKME ÇUBUĞU --}}
    <div class="hap-tab-bar" role="tablist">
        @foreach ($sekmeler as $kod => $etiket)
            @php $aktif = $aktifSekme === $kod; @endphp
            <button type="button" role="tab" aria-selected="{{ $aktif ? 'true' : 'false' }}"
                wire:click="sekmeSec('{{ $kod }}')"
                class="hap-tab-btn {{ $aktif ? 'aktif' : '' }}">
                <span>{{ $etiket }}</span>
                @if ($kod === 'oye' && $uyariSayisi > 0)
                    <span class="hap-badge" style="background:{{ $aktif ? 'rgba(255,255,255,.22)' : '#fef3c7' }};color:{{ $aktif ? '#fff' : '#92400e' }}">{{ $uyariSayisi }}</span>
                @elseif ($kod === 'mevzuat')
                    <span class="hap-badge" style="background:{{ $aktif ? 'rgba(255,255,255,.22)' : 'rgb(217 119 6 / .15)' }};color:{{ $aktif ? '#fff' : '#92400e' }}">%{{ $mevzuat['uyum_yuzde'] ?? 0 }}</span>
                @elseif ($kod === 'teblig')
                    <span class="hap-badge" style="background:{{ $aktif ? 'rgba(255,255,255,.22)' : 'rgb(22 163 74 / .14)' }};color:{{ $aktif ? '#fff' : '#15803d' }}">{{ $imzaliTebligSayisi }}/{{ count($oye) }}</span>
                @elseif ($kod === 'kriz' && $ampAktif)
                    <span class="hap-badge" style="background:#dc2626;color:#fff">AKTİF</span>
                @elseif ($kod === 'altyapi')
                    <span class="hap-badge" style="background:{{ $aktif ? 'rgba(255,255,255,.22)' : 'rgb(124 58 237 / .14)' }};color:{{ $aktif ? '#fff' : '#6d28d9' }}">%{{ $analiz72['yeterlilik_yuzde'] ?? 0 }}</span>
                @elseif ($kod === 'eksikler' && $acikEksikSayisi > 0)
                    <span class="hap-badge" style="background:{{ $aktif ? 'rgba(255,255,255,.22)' : '#fee2e2' }};color:{{ $aktif ? '#fff' : '#991b1b' }}">{{ $acikEksikSayisi }}</span>
                @elseif ($kod === 'cikti')
                    <span class="hap-badge" style="background:{{ $aktif ? 'rgba(255,255,255,.22)' : 'rgb(37 99 235 / .12)' }};color:{{ $aktif ? '#fff' : '#1d4ed8' }}">{{ count($sablonlar) }}</span>
                @endif
            </button>
        @endforeach
    </div>

    {{-- SEKME 1: YILLIK AYARLAR --}}
    @if ($aktifSekme === 'ofis')
        @include('filament.pages.partials.hap-sekme-ofis')
    @elseif ($aktifSekme === 'word')
        @include('filament.pages.partials.hap-sekme-word')
    @elseif ($aktifSekme === 'sihirbaz')
        @include('filament.pages.partials.hap-sekme-sihirbaz')

    @elseif ($aktifSekme === 'ayarlar')
        <x-filament::section icon="heroicon-o-calendar-days" icon-color="primary">
            <x-slot name="heading">Yıllık Plan Parametreleri, Kapak Künyesi &amp; Bölüm 5 Tarihleri</x-slot>
            <x-slot name="description">Orijinal HAP 2027 (güncel)3.docx kapağı (AD.PL.01), alt formlar, KAISER analizi ve eğitim/tatbikat rapor verileri.</x-slot>

            <div class="hap-grid-3" style="margin-bottom:1rem">
                <div style="grid-column:1 / -1">
                    <label style="{{ $lb }}">Hastane Resmi Adı</label>
                    <input type="text" wire:model="veri.hastane_adi" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Doküman Kodu (Kapak)</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.dokuman_kodu" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">İlk Yayın Tarihi</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.yayin_tarihi" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">HAP Plan Yılı (Kapak, Üstbilgi, Form-44)</label>
                    <input type="text" wire:model.live.debounce.300ms="veri.yillik_ayarlar.plan_yili" style="{{ $alan }}" placeholder="2027">
                </div>
                <div>
                    <label style="{{ $lb }}">Ana Plan Revizyon No / Tarihi</label>
                    <div style="display:grid;grid-template-columns:80px 1fr;gap:.45rem">
                        <input type="text" wire:model="veri.yillik_ayarlar.ana_plan_revizyon_no" style="{{ $alan }}" placeholder="06">
                        <input type="text" wire:model="veri.yillik_ayarlar.ana_plan_revizyon_tarihi" style="{{ $alan }}" placeholder="08.09.2026">
                    </div>
                </div>
                <div>
                    <label style="{{ $lb }}">Alt SOP/Form Revizyon No / Tarihi</label>
                    <div style="display:grid;grid-template-columns:80px 1fr;gap:.45rem">
                        <input type="text" wire:model="veri.yillik_ayarlar.kalite_revizyon_no" style="{{ $alan }}" placeholder="02">
                        <input type="text" wire:model="veri.yillik_ayarlar.kalite_revizyon_tarihi" style="{{ $alan }}" placeholder="01/09/2025">
                    </div>
                </div>
                <div>
                    <label style="{{ $lb }}">Plan Sayfa Sayısı / Ek Sayısı (EK 3-A Onay)</label>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.45rem">
                        <input type="text" inputmode="numeric" wire:model="veri.yillik_ayarlar.sayfa_sayisi" style="{{ $alan }}" placeholder="1443" aria-label="Plan sayfa sayısı">
                        <input type="text" inputmode="numeric" wire:model="veri.yillik_ayarlar.ek_sayisi" style="{{ $alan }}" placeholder="29" aria-label="Ek sayısı">
                    </div>
                </div>
                <div>
                    <label style="{{ $lb }}">İl Sağlık Müdürlüğü Teslim Tarihi</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.teslim_tarihi" style="{{ $alan }}" placeholder="15 Ocak 2027">
                </div>
                <div>
                    <label style="{{ $lb }}">EK 2-C KAISER Risk Analizi Tarihi</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.kaiser_analiz_tarihi" style="{{ $alan }}" placeholder="01.01.2027">
                </div>
                <div>
                    <label style="{{ $lb }}">Personel Sayım Baz Tarihi (EK 2-B)</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.personel_sayim_tarihi" style="{{ $alan }}" placeholder="07 Aralık 2026">
                </div>
                <div>
                    <label style="{{ $lb }}">KBRN Dekontaminasyon Ünitesi Durumu</label>
                    <select wire:model.live="veri.yillik_ayarlar.kbrn_durumu" style="{{ $alan }}">
                        <option value="Aktif">Aktif</option>
                        <option value="Kurulum aşamasında">Kurulum aşamasında</option>
                        <option value="Bakımda / Geçici Pasif">Bakımda / Geçici Pasif</option>
                    </select>
                </div>
                <div>
                    <label style="{{ $lb }}">Form-45 Yıllık Eğitim Katılımcı Sayısı</label>
                    <input type="number" wire:model="veri.yillik_ayarlar.form45_egitim_katilimci" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Form-46 Masabaşı Tatbikat Katılımcı</label>
                    <input type="number" wire:model="veri.yillik_ayarlar.form46_masabasi_katilimci" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Form-46 Uygulama Tatbikatı Katılımcı</label>
                    <input type="number" wire:model="veri.yillik_ayarlar.form46_uygulama_katilimci" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">YORA (Yapısal Olmayan Risk Azaltma)</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.yora_durumu" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Afet Konteyneri Durumu</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.afet_konteyneri_durumu" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Olay Yönetim Merkezi (OYM) Ana Konumu</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.oym_ana_konumu" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Alternatif OYM Konumu (Kılavuz 3.3 — Zorunlu)</label>
                    <input type="text" wire:model.live.debounce.300ms="veri.yillik_ayarlar.oym_alternatif_konumu" style="{{ $alan }}" placeholder="Örn: Ana Bina Konferans Salonu / Zemin Kat">
                </div>
                <div>
                    <label style="{{ $lb }}">Afete Özel Telefon Numarası (Kılavuz 3.3.2)</label>
                    <input type="text" wire:model.live.debounce.300ms="veri.yillik_ayarlar.afete_ozel_telefon" style="{{ $alan }}" placeholder="Örn: 0(224) 975 XX XX">
                </div>
                <div>
                    <label style="{{ $lb }}">İnceleme Makamı (Yönetmelik Md. 11/1 · 15 Ocak)</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.inceleme_makami" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Onay Makamı (Yönetmelik Md. 11/6 · 15 Şubat)</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.onay_makami" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Standart Triyaj Kartı (Yönetmelik Md. 18)</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.triyaj_karti_standardi" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Triyaj Kartı Teyit Tarihi (Md. 18 — standart kartın kullanıldığı görüldü)</label>
                    <input type="text" wire:model.live.debounce.300ms="veri.yillik_ayarlar.triyaj_karti_teyit_tarihi" style="{{ $alan }}" placeholder="Örn: 21.12.2026 — boşsa madde sarı kalır">
                </div>
                <div>
                    <label style="{{ $lb }}">Masa Başı Tatbikat Senaryosu (Md. 16 — Farklı Senaryo)</label>
                    <input type="text" wire:model.live.debounce.300ms="veri.yillik_ayarlar.tatbikat_masabasi_senaryo" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Masa Başı Tatbikat Tarihi</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.tatbikat_masabasi_tarih" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Saha (Fonksiyonel) Tatbikat Senaryosu (Md. 16)</label>
                    <input type="text" wire:model.live.debounce.300ms="veri.yillik_ayarlar.tatbikat_saha_senaryo" style="{{ $alan }}">
                </div>
                <div>
                    <label style="{{ $lb }}">Saha Tatbikat Tarihi</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.tatbikat_saha_tarih" style="{{ $alan }}">
                </div>
                <div style="grid-column:span 2">
                    <label style="{{ $lb }}">Yapısal Dayanıklılık Testi Durumu (Form-48 · Kılavuz 8.3)</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.yapisal_dayaniklilik_form48" style="{{ $alan }}">
                </div>
                <div style="grid-column:1 / -1">
                    <label style="{{ $lb }}">Medya / Basın Bilgilendirme Alanı</label>
                    <input type="text" wire:model="veri.yillik_ayarlar.medya_bilgilendirme_alani" style="{{ $alan }}">
                </div>
            </div>

            <div style="display:flex;justify-content:flex-end">
                <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Değişiklikleri Kaydet</x-filament::button>
            </div>
        </x-filament::section>

    {{-- SEKME 2: OYE & ŞEMA (ASİL/YEDEK) --}}
    @elseif ($aktifSekme === 'oye')
        {{-- MODÜL 6B: TEK TIKLA YÖNETİCİ DEĞİŞİKLİĞİ SİHİRBAZI (YÖN. MD. 15/1) --}}
        <x-filament::section icon="heroicon-o-arrow-path-rounded-square" icon-color="primary" collapsible collapsed>
            <x-slot name="heading">Modül 6B — Yönetici Değişikliği Sihirbazı (Yönetmelik Md. 15/1 · Anında Bildirim)</x-slot>
            <x-slot name="description">Yıl içinde bir OYE yöneticisi değiştiğinde tek adımda: OYE bilgisini günceller, yeni yöneticinin tebliğini sıfırlar, Tablo 2 Değişiklik Çizelgesine işler ve Bursa İl Sağlık Müdürlüğü (KHHB) resmi EBYS bildirim yazısını hazırlar.</x-slot>

            <div class="hap-grid-4" style="margin-bottom:.75rem">
                <div>
                    <label style="{{ $lb }}">Değişen OYE Görevi</label>
                    <select wire:model="degisimOyeId" style="{{ $kucukAlan }}">
                        @foreach ($oye as $m)
                            <option value="{{ $m['id'] ?? '' }}">{{ $m['id'] ?? '' }} — {{ $m['gorev'] ?? '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="{{ $lb }}">Görev Türü</label>
                    <select wire:model="degisimRol" style="{{ $kucukAlan }}">
                        <option value="asil">Asil Yönetici</option>
                        <option value="yedek">Yedek Yönetici</option>
                    </select>
                </div>
                <div>
                    <label style="{{ $lb }}">Yeni Görevli Ad Soyad</label>
                    <input type="text" wire:model="degisimYeniAd" style="{{ $kucukAlan }}" placeholder="Örn: Uzm. Dr. ...">
                </div>
                <div>
                    <label style="{{ $lb }}">Yeni Unvan</label>
                    <input type="text" wire:model="degisimYeniUnvan" style="{{ $kucukAlan }}" placeholder="Başhekim Yardımcısı / Müdür">
                </div>
                <div>
                    <label style="{{ $lb }}">Yeni GSM / Telefon</label>
                    <input type="text" wire:model="degisimYeniTel" style="{{ $kucukAlan }}" placeholder="0(5XX) XXX XXXX">
                </div>
                <div>
                    <label style="{{ $lb }}">Yeni E-posta</label>
                    <input type="text" wire:model="degisimYeniEmail" style="{{ $kucukAlan }}" placeholder="ad.soyad@saglik.gov.tr">
                </div>
                <div style="grid-column:span 2">
                    <label style="{{ $lb }}">Değişiklik Nedeni</label>
                    <input type="text" wire:model="degisimNedeni" style="{{ $kucukAlan }}" placeholder="İdari görev değişikliği / tayin / atama">
                </div>
            </div>

            <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
                <x-filament::button size="sm" color="primary" icon="heroicon-o-check-circle" wire:click="yoneticiDegisikligiUygula">
                    Değişikliği Uygula &amp; Tablo 2'ye İşle
                </x-filament::button>
                @if ($this->sonDegisimEbys !== '')
                    <x-filament::button size="sm" color="success" icon="heroicon-o-document-arrow-down" wire:click="tebligPdfIndir('{{ $this->degisimOyeId }}', 'tumu')">
                        Yeni Yönetici Tebliğ Föyü (PDF)
                    </x-filament::button>
                @endif
            </div>

            @if ($this->sonDegisimEbys !== '')
                <div x-data="{ ok: false }" style="margin-top:.85rem;padding:.75rem;border-radius:.65rem;border:1px solid #2563eb;background:rgb(37 99 235 / .05)">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.45rem">
                        <strong style="font-size:.82rem;color:#1d4ed8">İl Sağlık Müdürlüğü Md. 15(1) Hazır EBYS Bildirim Yazısı</strong>
                        <button type="button"
                            x-on:click="navigator.clipboard.writeText($refs.md15Ebys.value); ok = true; setTimeout(() => ok = false, 2200)"
                            style="padding:.3rem .65rem;border-radius:.45rem;border:none;background:#2563eb;color:#fff;font-size:.74rem;font-weight:700;cursor:pointer">
                            <span x-show="!ok">EBYS Yazısını Kopyala</span>
                            <span x-show="ok" x-cloak>✓ Kopyalandı</span>
                        </button>
                    </div>
                    <textarea x-ref="md15Ebys" readonly rows="10" style="{{ $alan }};font-family:ui-monospace,monospace;font-size:.76rem">{{ $this->sonDegisimEbys }}</textarea>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section icon="heroicon-o-users" icon-color="warning">
            <x-slot name="heading">Olay Yönetim Ekibi (OYE) — Asil &amp; Yedek Görevlendirmeler</x-slot>
            <x-slot name="description">İsim ve telefon güncellemeleri tüm 1.443 sayfalık Word belgesindeki tablolara ve Şema 2.1 / 2.2 kutucuklarına otomatik yansır.</x-slot>

            @foreach ($oye as $idx => $uye)
                @php $uyarili = filled($uye['uyari'] ?? null); @endphp
                <div class="hap-oye-kart {{ $uyarili ? 'uyarili' : '' }}" wire:key="oye-{{ $uye['id'] ?? $idx }}">
                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.65rem">
                        <div style="display:flex;align-items:center;gap:.5rem">
                            <span class="hap-badge" style="background:rgb(37 99 235 / .12);color:#1d4ed8">{{ $uye['id'] ?? 'OYE' }}</span>
                            <strong style="font-size:.92rem">{{ $uye['gorev'] ?? '' }}</strong>
                        </div>
                        @if ($uyarili)
                            <span class="acil-pill hap-pill-warn">Teyit Bekliyor</span>
                        @else
                            <span class="acil-pill hap-pill-ok">✓ Doğrulandı</span>
                        @endif
                    </div>

                    @if ($uyarili)
                        <div class="hap-uyari-kutu">
                            <span><strong>Denetim Notu:</strong> {{ $uye['uyari'] }}</span>
                            <x-filament::button size="xs" color="warning" wire:click="uyariTemizle({{ $idx }})">
                                Doğruladım, Uyarıyı Kaldır
                            </x-filament::button>
                        </div>
                    @endif

                    <div class="hap-grid-2">
                        <div style="padding:.65rem;border-radius:.55rem;background:rgb(148 163 184 / .07)">
                            <div style="font-size:.73rem;font-weight:800;color:#2563eb;margin-bottom:.45rem">ASİL GÖREVLİ</div>
                            <div class="hap-grid-2" style="gap:.5rem">
                                <div><label style="{{ $lb }}">Ad Soyad</label><input type="text" wire:model="veri.oye_ekibi.{{ $idx }}.asil_ad" style="{{ $kucukAlan }}"></div>
                                <div><label style="{{ $lb }}">Unvan</label><input type="text" wire:model="veri.oye_ekibi.{{ $idx }}.asil_unvan" style="{{ $kucukAlan }}"></div>
                                <div><label style="{{ $lb }}">GSM / Telefon</label><input type="text" wire:model="veri.oye_ekibi.{{ $idx }}.asil_tel" style="{{ $kucukAlan }}"></div>
                                <div><label style="{{ $lb }}">E-posta</label><input type="text" wire:model="veri.oye_ekibi.{{ $idx }}.asil_email" style="{{ $kucukAlan }}"></div>
                            </div>
                        </div>

                        <div style="padding:.65rem;border-radius:.55rem;background:rgb(148 163 184 / .07)">
                            <div style="font-size:.73rem;font-weight:800;color:#64748b;margin-bottom:.45rem">YEDEK GÖREVLİ</div>
                            <div class="hap-grid-2" style="gap:.5rem">
                                <div><label style="{{ $lb }}">Ad Soyad</label><input type="text" wire:model="veri.oye_ekibi.{{ $idx }}.yedek_ad" style="{{ $kucukAlan }}"></div>
                                <div><label style="{{ $lb }}">Unvan</label><input type="text" wire:model="veri.oye_ekibi.{{ $idx }}.yedek_unvan" style="{{ $kucukAlan }}"></div>
                                <div><label style="{{ $lb }}">GSM / Telefon</label><input type="text" wire:model="veri.oye_ekibi.{{ $idx }}.yedek_tel" style="{{ $kucukAlan }}"></div>
                                <div><label style="{{ $lb }}">E-posta</label><input type="text" wire:model="veri.oye_ekibi.{{ $idx }}.yedek_email" style="{{ $kucukAlan }}"></div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach

            <div style="display:flex;justify-content:flex-end;margin-top:.5rem">
                <x-filament::button wire:click="kaydet" icon="heroicon-o-check">OYE Listesini Kaydet</x-filament::button>
            </div>
        </x-filament::section>

    {{-- SEKME 3: ŞEMA BİRİM SORUMLULARI --}}
    @elseif ($aktifSekme === 'sorumlular')
        <x-filament::section icon="heroicon-o-squares-2x2" icon-color="info">
            <x-slot name="heading">Şema 2.1 / 2.2 Alt Birim Sorumluları ({{ count($sorumlular) }} Görev)</x-slot>
            <x-slot name="description">Operasyon, Planlama, Lojistik ve Finans alt birim sorumlularının yıllık atamaları. Eksik isim içeren satırlar sarı vurgulanır.</x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="info" icon="heroicon-o-plus" wire:click="sorumluEkle">
                    Yeni Sorumlu Ekle
                </x-filament::button>
            </x-slot>

            <div style="overflow-x:auto">
                <table class="hap-table">
                    <thead>
                        <tr>
                            <th style="width:90px">Kod</th>
                            <th style="width:130px">Bölüm</th>
                            <th>Görev / Birim</th>
                            <th>Asil Sorumlu</th>
                            <th>Yedek Sorumlu</th>
                            <th style="width:55px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sorumlular as $idx => $s)
                            @php
                                $eksik = str_contains((string) ($s['asil'] ?? ''), 'İSİM GİRİNİZ') || trim((string) ($s['asil'] ?? '')) === '';
                            @endphp
                            <tr wire:key="srm-{{ $idx }}" style="{{ $eksik ? 'background:rgb(217 119 6 / .10)' : '' }}">
                                <td><input type="text" wire:model="veri.sema_sorumlulari.{{ $idx }}.id" style="{{ $kucukAlan }}"></td>
                                <td>
                                    <select wire:model="veri.sema_sorumlulari.{{ $idx }}.bolum" style="{{ $kucukAlan }}">
                                        <option value="Operasyon">Operasyon</option>
                                        <option value="Planlama">Planlama</option>
                                        <option value="Lojistik">Lojistik</option>
                                        <option value="Finans">Finans</option>
                                    </select>
                                </td>
                                <td><input type="text" wire:model="veri.sema_sorumlulari.{{ $idx }}.gorev" style="{{ $kucukAlan }}"></td>
                                <td><input type="text" wire:model="veri.sema_sorumlulari.{{ $idx }}.asil" style="{{ $kucukAlan }};{{ $eksik ? 'border-color:#d97706' : '' }}"></td>
                                <td><input type="text" wire:model="veri.sema_sorumlulari.{{ $idx }}.yedek" style="{{ $kucukAlan }}"></td>
                                <td style="text-align:right">
                                    <x-filament::button size="xs" color="danger" outlined wire:click="sorumluSil({{ $idx }})">Sil</x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div style="display:flex;justify-content:flex-end;margin-top:.85rem">
                <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Birim Sorumlularını Kaydet</x-filament::button>
            </div>
        </x-filament::section>

    {{-- SEKME 4: YATAK & FİZİKİ ALTYAPI --}}
    @elseif ($aktifSekme === 'fiziki')
        <x-filament::section icon="heroicon-o-building-office" icon-color="success">
            <x-slot name="heading">Yatak Kapasitesi &amp; Fiziki Altyapı Verileri</x-slot>
            <x-slot name="description">Yatak toplamları (Klinik + YBÜ = Tescilli; Cerrahi + Dahili = Klinik) üstteki doğrulama çubuğunda anlık denetlenir.</x-slot>

            <h3 style="font-size:.82rem;font-weight:800;color:#2563eb;margin:.2rem 0 .6rem">A. Yatak, Servis ve Klinik Kapasite</h3>
            <div class="hap-grid-4" style="margin-bottom:1.1rem">
                <div><label style="{{ $lb }}">Tescilli Toplam Yatak</label><input type="number" wire:model.live.debounce.250ms="veri.yatak_ve_fiziki.tescilli_toplam_yatak" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Klinik Yatak</label><input type="number" wire:model.live.debounce.250ms="veri.yatak_ve_fiziki.klinik_yatak" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Yoğun Bakım (YBÜ) Yatak</label><input type="number" wire:model.live.debounce.250ms="veri.yatak_ve_fiziki.yogun_bakim_yatak" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Cerrahi Servis Yatak</label><input type="number" wire:model.live.debounce.250ms="veri.yatak_ve_fiziki.cerrahi_servis_yatak" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Dahili Servis Yatak</label><input type="number" wire:model.live.debounce.250ms="veri.yatak_ve_fiziki.dahili_servis_yatak" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Artırılabilir Afet Yatağı (%)</label><input type="number" wire:model="veri.yatak_ve_fiziki.artirilabilir_yatak_yuzde" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Artırılabilir Afet Yatağı (Adet)</label><input type="number" wire:model="veri.yatak_ve_fiziki.artirilabilir_yatak_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">İzolasyon Odası</label><input type="number" wire:model="veri.yatak_ve_fiziki.izolasyon_odasi" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Poliklinik Oda Sayısı</label><input type="number" wire:model="veri.yatak_ve_fiziki.poliklinik_oda_sayisi" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Ameliyathane Salon Sayısı</label><input type="number" wire:model="veri.yatak_ve_fiziki.ameliyathane_salon_sayisi" style="{{ $alan }}"></div>
            </div>

            <h3 style="font-size:.82rem;font-weight:800;color:#2563eb;margin:.5rem 0 .6rem">B. Kampüs Alanları, Bina &amp; Ulaşım</h3>
            <div class="hap-grid-4" style="margin-bottom:1.1rem">
                <div><label style="{{ $lb }}">Toplam Arsa Alanı (m²)</label><input type="number" wire:model="veri.yatak_ve_fiziki.arsa_alani_m2" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Ulaşım Arazisi (m²)</label><input type="number" wire:model="veri.yatak_ve_fiziki.ulasim_arazisi_m2" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Kapalı İnşaat Alanı (m²)</label><input type="number" wire:model="veri.yatak_ve_fiziki.kapali_insaat_alani_m2" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Oturum Alanı (m²)</label><input type="number" wire:model="veri.yatak_ve_fiziki.oturum_alani_m2" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Morg Kapasitesi (Adet)</label><input type="number" wire:model="veri.yatak_ve_fiziki.morg_kapasite_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">TSB Kat Adedi</label><input type="number" wire:model="veri.yatak_ve_fiziki.tsb_kat_adedi" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Toplam Asansör</label><input type="number" wire:model="veri.yatak_ve_fiziki.asansor_toplam" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Engelli Park Yeri</label><input type="number" wire:model="veri.yatak_ve_fiziki.engelli_park_yeri" style="{{ $alan }}"></div>
            </div>

            <h3 style="font-size:.82rem;font-weight:800;color:#2563eb;margin:.5rem 0 .6rem">C. Enerji, Su &amp; Yangın Altyapısı</h3>
            <div class="hap-grid-4">
                <div><label style="{{ $lb }}">Su Deposu Kapasitesi (m³)</label><input type="number" wire:model.live.debounce.250ms="veri.yatak_ve_fiziki.su_deposu_m3" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Sabit Jeneratör (Adet)</label><input type="number" wire:model.live.debounce.250ms="veri.yatak_ve_fiziki.jenerator_sabit" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Seyyar Jeneratör (Adet)</label><input type="number" wire:model.live.debounce.250ms="veri.yatak_ve_fiziki.jenerator_seyyar" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Jeneratör Devreye Giriş (sn)</label><input type="number" wire:model="veri.yatak_ve_fiziki.jenerator_devreye_giris_sn" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Jeneratör Yakıt Yeterliliği (Saat)</label><input type="number" wire:model="veri.yatak_ve_fiziki.jenerator_yakit_saat" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Yangın Söndürme Tüpü (Adet)</label><input type="number" wire:model="veri.yatak_ve_fiziki.yangin_tupu_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">FM-200 Otomatik Söndürme (Adet)</label><input type="number" wire:model="veri.yatak_ve_fiziki.fm200_sistem_adet" style="{{ $alan }}"></div>
            </div>

            <div style="display:flex;justify-content:flex-end;margin-top:1rem">
                <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Fiziki Verileri Kaydet</x-filament::button>
            </div>
        </x-filament::section>

    {{-- SEKME 5: PERSONEL, CİHAZ & MALZEME --}}
    @elseif ($aktifSekme === 'envanter')
        <x-filament::section icon="heroicon-o-clipboard-document-list" icon-color="primary">
            <x-slot name="heading">Personel, Tıbbi Cihaz, Afet Malzemesi &amp; İstatistikler</x-slot>
            <x-slot name="description">Kamu + İSS toplamı otomatik denetlenir. Güncellediğiniz tüm envanter sayıları Word belgesine yansıtılır.</x-slot>

            <h3 style="font-size:.82rem;font-weight:800;color:#2563eb;margin:.2rem 0 .6rem">A. İnsan Kaynağı</h3>
            <div class="hap-grid-4" style="margin-bottom:1.1rem">
                <div><label style="{{ $lb }}">Genel Personel Toplamı</label><input type="number" wire:model.live.debounce.250ms="veri.personel_ve_envanter.personel_genel_toplam" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Kamu Personeli</label><input type="number" wire:model.live.debounce.250ms="veri.personel_ve_envanter.kamu_personeli_toplam" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">İSS / Firma Personeli</label><input type="number" wire:model.live.debounce.250ms="veri.personel_ve_envanter.iss_firma_personeli" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Toplam Hekim</label><input type="number" wire:model="veri.personel_ve_envanter.hekim_toplam" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Hekim Dışı Sağlık Personeli</label><input type="number" wire:model="veri.personel_ve_envanter.hekim_disi_saglik_toplam" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Psikiyatri Uzmanı</label><input type="number" wire:model="veri.personel_ve_envanter.psikiyatri_uzmani" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Psikolog</label><input type="number" wire:model="veri.personel_ve_envanter.psikolog" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Sosyal Çalışmacı</label><input type="number" wire:model="veri.personel_ve_envanter.sosyal_calismaci" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Engelli Çalışan</label><input type="number" wire:model="veri.personel_ve_envanter.engelli_calisan_toplam" style="{{ $alan }}"></div>
            </div>

            <h3 style="font-size:.82rem;font-weight:800;color:#2563eb;margin:.5rem 0 .6rem">B. Kritik Tıbbi Cihaz &amp; Oksijen Altyapısı</h3>
            <div class="hap-grid-4" style="margin-bottom:1.1rem">
                <div><label style="{{ $lb }}">BT (Tomografi) Cihazı</label><input type="number" wire:model="veri.personel_ve_envanter.bt_cihaz_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">MR Cihazı</label><input type="number" wire:model="veri.personel_ve_envanter.mr_cihaz_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Dijital Röntgen</label><input type="number" wire:model="veri.personel_ve_envanter.rontgen_dijital_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Seyyar Röntgen</label><input type="number" wire:model="veri.personel_ve_envanter.rontgen_seyyar_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Hemodiyaliz (Toplam)</label><input type="number" wire:model="veri.personel_ve_envanter.hemodiyaliz_toplam_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Hemodiyaliz (Seyyar)</label><input type="number" wire:model="veri.personel_ve_envanter.hemodiyaliz_seyyar_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Ventilatör (Toplam)</label><input type="number" wire:model="veri.personel_ve_envanter.ventilator_toplam_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">O₂ Tankı (20 Ton)</label><input type="number" wire:model="veri.personel_ve_envanter.o2_tank_20ton_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">O₂ Tankı (10 Ton)</label><input type="number" wire:model="veri.personel_ve_envanter.o2_tank_10ton_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">O₂ Tüpü (Adet)</label><input type="number" wire:model="veri.personel_ve_envanter.o2_tup_adet" style="{{ $alan }}"></div>
            </div>

            <h3 style="font-size:.82rem;font-weight:800;color:#2563eb;margin:.5rem 0 .6rem">C. Afet Malzemesi, Stok &amp; Hasta İstatistikleri</h3>
            <div class="hap-grid-4">
                <div><label style="{{ $lb }}">Ambulans (Adet)</label><input type="number" wire:model="veri.personel_ve_envanter.ambulans_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Tekerlekli Sandalye</label><input type="number" wire:model="veri.personel_ve_envanter.tekerlekli_sandalye_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Elektrikli Sandalye</label><input type="number" wire:model="veri.personel_ve_envanter.elektrikli_sandalye_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Ginger (Adet)</label><input type="number" wire:model="veri.personel_ve_envanter.ginger_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Telsiz (Toplam)</label><input type="number" wire:model="veri.personel_ve_envanter.telsiz_toplam_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Görev Yeleği</label><input type="number" wire:model="veri.personel_ve_envanter.gorev_yelegi_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Görev Kartı</label><input type="number" wire:model="veri.personel_ve_envanter.gorev_karti_adet" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Ceset Torbası (Yetişkin)</label><input type="number" wire:model="veri.personel_ve_envanter.ceset_torbasi_yetiskin" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Ceset Torbası (Pediatrik)</label><input type="number" wire:model="veri.personel_ve_envanter.ceset_torbasi_pediatrik" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">İlaç Stoğu (Gün)</label><input type="number" wire:model="veri.personel_ve_envanter.ilac_stok_gun" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Tıbbi Sarf Stoğu (Gün)</label><input type="number" wire:model="veri.personel_ve_envanter.tibbi_sarf_stok_gun" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Günlük Acil Başvuru</label><input type="number" wire:model="veri.personel_ve_envanter.gunluk_acil_basvuru" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Günlük Poliklinik Başvuru</label><input type="number" wire:model="veri.personel_ve_envanter.gunluk_poliklinik_basvuru" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Yıllık Yatan Hasta</label><input type="number" wire:model="veri.personel_ve_envanter.yillik_yatan_hasta" style="{{ $alan }}"></div>
                <div><label style="{{ $lb }}">Yatak Doluluk Oranı (%)</label><input type="number" step="0.01" wire:model="veri.personel_ve_envanter.yatak_doluluk_orani" style="{{ $alan }}"></div>
            </div>

            <div style="display:flex;justify-content:flex-end;margin-top:1rem">
                <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Personel &amp; Envanteri Kaydet</x-filament::button>
            </div>
        </x-filament::section>

        @include('filament.pages.partials.hap-sekme-ik')

    {{-- SEKME 6: BÖLÜM 1 FİZİKİ, KLİNİK & ENVANTER TABLOLARI (12 BAŞLIK) --}}
    @elseif ($aktifSekme === 'bolum1')
        @include('filament.pages.partials.hap-sekme-bolum1')

    {{-- SEKME 7: MEVZUAT & KOMİSYON (RG 31072 & KILAVUZ V2) --}}
    @elseif ($aktifSekme === 'mevzuat')
        <x-filament::section icon="heroicon-o-scale" icon-color="primary">
            <x-slot name="heading">18 Mart 2020 RG 31072 HAP Yönetmeliği &amp; Kılavuz v2 Uyumluluk Karnesi (%{{ $mevzuat['uyum_yuzde'] ?? 0 }})</x-slot>
            <x-slot name="description">Şablona dokunulmadan hastanenin yasal yükümlülüklerini (72 saat yeterlilik, HAP Ofisi, 6 Afet Timi, 19 Komisyon üyesi, yıllık takvim, OYM ve Kılavuz v2 standartları) anlık denetler.</x-slot>

            <div class="hap-grid-2" style="margin-bottom:1rem">
                @foreach ($mevzuat['maddeler'] ?? [] as $m)
                    @php
                        $c = match ($m['durum']) {
                            'ok' => '#16a34a',
                            'warn' => '#d97706',
                            'bilgi' => '#64748b',
                            default => '#dc2626',
                        };
                        $pill = match ($m['durum']) {
                            'ok' => 'hap-pill-ok',
                            'warn' => 'hap-pill-warn',
                            'bilgi' => 'hap-pill-bilgi',
                            default => 'hap-pill-err',
                        };
                        $txt = match ($m['durum']) {
                            'ok' => '✓ Uyumlu',
                            'warn' => '! Tamamlanmalı',
                            'bilgi' => 'i Bilgi · puanlanmaz',
                            default => '✕ Yasal Eksik',
                        };
                    @endphp
                    <div style="border:1px solid rgb(148 163 184 / .28);border-left:4px solid {{ $c }};border-radius:.65rem;padding:.7rem .85rem">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:.4rem;margin-bottom:.25rem">
                            <span style="font-size:.72rem;font-weight:800;color:rgb(100 116 139)">{{ $m['madde'] }}</span>
                            <span class="acil-pill {{ $pill }}">{{ $txt }}</span>
                        </div>
                        <div style="font-weight:700;font-size:.84rem;margin-bottom:.2rem">{{ $m['baslik'] }}</div>
                        <div style="font-size:.76rem;color:rgb(100 116 139)">{{ $m['detay'] }}</div>
                    </div>
                @endforeach
            </div>

            {{-- Kılavuz 3.3.3 Görev Yeleği Renk Standardı --}}
            <div style="padding:.65rem .85rem;border-radius:.6rem;background:rgb(148 163 184 / .08);font-size:.77rem">
                <strong>Kılavuz v2 Md. 3.3.3 — Zorunlu Görev Yeleği Renk Standardı (Reflektör bant + unvan + telsiz cebi):</strong>
                <div style="display:flex;flex-wrap:wrap;gap:.45rem;margin-top:.4rem">
                    <span class="hap-badge" style="background:#334155;color:#fff;padding:.2rem .6rem">Yönetim: Gri / Siyah</span>
                    <span class="hap-badge" style="background:#dc2626;color:#fff;padding:.2rem .6rem">Operasyon: Kırmızı</span>
                    <span class="hap-badge" style="background:#2563eb;color:#fff;padding:.2rem .6rem">Planlama: Mavi</span>
                    <span class="hap-badge" style="background:#eab308;color:#1e293b;padding:.2rem .6rem">Lojistik: Sarı</span>
                    <span class="hap-badge" style="background:#16a34a;color:#fff;padding:.2rem .6rem">Finans: Yeşil</span>
                </div>
            </div>
        </x-filament::section>

        {{-- YÖNETMELİK MD. 19 — HASTANE AFET TİMLERİ / UMKE --}}
        <x-filament::section icon="heroicon-o-shield-exclamation" icon-color="danger">
            <x-slot name="heading">Yönetmelik Md. 19 — Hastane Afet Timleri / UMKE (Zorunlu: {{ $mevzuat['zorunlu_tim_sayisi'] ?? 6 }} Tim · 1 Hekim + 4 Sertifikalı)</x-slot>
            <x-slot name="description">1.000–1.999 yatak kapasitesi için en az 6 Afet Timi ve her timde biri doktor olmak üzere en az 5 temel eğitimli/UMKE sertifikalı sağlık personeli zorunludur.</x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="info" icon="heroicon-o-plus" wire:click="afetTimiEkle">Tim Ekle</x-filament::button>
            </x-slot>

            <div style="overflow-x:auto">
                <table class="hap-table">
                    <thead>
                        <tr>
                            <th style="width:105px">Tim</th>
                            <th>Sorumlu Hekim (Md. 4/j)</th>
                            <th style="width:100px">Toplam</th>
                            <th style="width:115px">Sertifikalı (≥5)</th>
                            <th>Durum / Eksik Notu</th>
                            <th style="width:55px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($afetTimleri as $idx => $t)
                            @php $uygun = trim((string) ($t['hekim'] ?? '')) !== '' && (int) ($t['sertifikali_personel'] ?? 0) >= 5; @endphp
                            <tr wire:key="tim-{{ $idx }}" style="{{ ! $uygun ? 'background:rgb(220 38 38 / .08)' : '' }}">
                                <td><input type="text" wire:model="veri.afet_timleri.{{ $idx }}.tim" style="{{ $kucukAlan }}"></td>
                                <td><input type="text" wire:model="veri.afet_timleri.{{ $idx }}.hekim" style="{{ $kucukAlan }}"></td>
                                <td><input type="number" wire:model="veri.afet_timleri.{{ $idx }}.toplam_personel" style="{{ $kucukAlan }}"></td>
                                <td><input type="number" wire:model.live.debounce.250ms="veri.afet_timleri.{{ $idx }}.sertifikali_personel" style="{{ $kucukAlan }};{{ ! $uygun ? 'border-color:#dc2626' : '' }}"></td>
                                <td><input type="text" wire:model="veri.afet_timleri.{{ $idx }}.eksik_notu" style="{{ $kucukAlan }}"></td>
                                <td style="text-align:right">
                                    <x-filament::button size="xs" color="danger" outlined wire:click="afetTimiSil({{ $idx }})">Sil</x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="display:flex;justify-content:flex-end;margin-top:.8rem">
                <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Afet Timlerini Kaydet</x-filament::button>
            </div>
        </x-filament::section>

        {{-- YÖNETMELİK MD. 8 & 17 — HAP HAZIRLAMA KOMİSYONU (19 ZORUNLU UNVAN) --}}
        <x-filament::section icon="heroicon-o-academic-cap" icon-color="warning" collapsible>
            <x-slot name="heading">Yönetmelik Md. 8 &amp; 17 — HAP Hazırlama Komisyonu ({{ $mevzuat['komisyon_dolu'] ?? 0 }}/{{ $mevzuat['komisyon_toplam'] ?? 19 }} Atandı · {{ $mevzuat['komisyon_sertifikali'] ?? 0 }} Sertifikalı)</x-slot>
            <x-slot name="description">Bakanlığa bağlı AI/AII hastanelerde zorunlu 19 komisyon üyesi (Md. 8/1-a) ve zorunlu HAP Uygulayıcı (3 gün) / Yönetici (1 gün) eğitim takibi (Md. 17). Tüm toplantılar tutanakla İnceleme Makamına gönderilir (Md. 10/5).</x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="ek3OnayPdfIndir">
                    EK 3-A &amp; EK 3-B Onay PDF İndir
                </x-filament::button>
            </x-slot>

            <div style="overflow-x:auto">
                <table class="hap-table">
                    <thead>
                        <tr>
                            <th style="width:45px">No</th>
                            <th>Yönetmelik Md. 8 Zorunlu Unvan</th>
                            <th>Atanan Ad Soyad</th>
                            <th style="width:205px">Zorunlu Eğitim (Md. 17)</th>
                            <th style="width:165px">Sertifika Durumu</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($komisyon as $idx => $k)
                            @php $bos = trim((string) ($k['ad_soyad'] ?? '')) === ''; @endphp
                            <tr wire:key="kom-{{ $idx }}" style="{{ $bos ? 'background:rgb(217 119 6 / .08)' : '' }}">
                                <td style="font-weight:700">{{ $k['no'] ?? ($idx + 1) }}</td>
                                <td style="font-weight:600">{{ $k['zorunlu_gorev'] ?? '' }}</td>
                                <td><input type="text" wire:model="veri.hap_komisyonu.{{ $idx }}.ad_soyad" style="{{ $kucukAlan }};{{ $bos ? 'border-color:#d97706' : '' }}" placeholder="Ad Soyad giriniz"></td>
                                <td style="font-size:.75rem;color:rgb(100 116 139)">{{ $k['egitim_turu'] ?? '' }}</td>
                                <td>
                                    <select wire:model.live="veri.hap_komisyonu.{{ $idx }}.sertifika" style="{{ $kucukAlan }}">
                                        <option value="Alındı">Alındı ✓</option>
                                        <option value="Teyit Edilecek">Teyit Edilecek</option>
                                        <option value="Eksik / Girilecek">Eksik / Girilecek</option>
                                        <option value="Varsa Girilecek">Varsa Girilecek</option>
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="display:flex;justify-content:flex-end;margin-top:.8rem">
                <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Komisyon Listesini Kaydet</x-filament::button>
                <x-filament::button wire:click="komisyonuWordeEsitle" color="gray" icon="heroicon-o-arrow-path" wire:loading.attr="disabled" wire:target="komisyonuWordeEsitle">
                    <span wire:loading.remove wire:target="komisyonuWordeEsitle">Word’deki komisyonla eşitle</span>
                    <span wire:loading wire:target="komisyonuWordeEsitle">Word okunuyor…</span>
                </x-filament::button>
            </div>
        </x-filament::section>

        {{-- YÖNETMELİK MD. 10(5) — HAP KOMİSYONU TOPLANTI TUTANAĞI --}}
        <x-filament::section icon="heroicon-o-document-text" icon-color="info" collapsible collapsed>
            <x-slot name="heading">Yönetmelik Md. 10(5) — HAP Komisyonu Toplantı Tutanağı (İnceleme Makamına Sunum)</x-slot>
            <x-slot name="description">Komisyon toplantısının gündem ve kararlarını buradan düzenleyip 19 üyeli ıslak imza çizelgesiyle resmi A4 PDF tutanağı olarak indirebilirsiniz.</x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="komisyonTutanagiPdfIndir">
                    Tutanak PDF İndir
                </x-filament::button>
            </x-slot>

            <div class="hap-grid-4" style="margin-bottom:.75rem">
                <div>
                    <label style="{{ $lb }}">Toplantı No</label>
                    <input type="text" wire:model="veri.komisyon_tutanagi.toplanti_no" style="{{ $alan }}" placeholder="2027/01">
                </div>
                <div>
                    <label style="{{ $lb }}">Toplantı Tarihi</label>
                    <input type="text" wire:model="veri.komisyon_tutanagi.tarih" style="{{ $alan }}" placeholder="08.01.2027">
                </div>
                <div>
                    <label style="{{ $lb }}">Saat</label>
                    <input type="text" wire:model="veri.komisyon_tutanagi.saat" style="{{ $alan }}" placeholder="10:00">
                </div>
                <div>
                    <label style="{{ $lb }}">Toplantı Yeri</label>
                    <input type="text" wire:model="veri.komisyon_tutanagi.yer" style="{{ $alan }}" placeholder="Başhekimlik Toplantı Salonu">
                </div>
            </div>
            <div class="hap-grid-2" style="margin-bottom:.75rem">
                <div>
                    <label style="{{ $lb }}">1. Toplantı Gündemi</label>
                    <textarea rows="5" wire:model="veri.komisyon_tutanagi.gundem" style="{{ $alan }};resize:vertical"></textarea>
                </div>
                <div>
                    <label style="{{ $lb }}">2. Alınan Kararlar</label>
                    <textarea rows="5" wire:model="veri.komisyon_tutanagi.kararlar" style="{{ $alan }};resize:vertical"></textarea>
                </div>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:.5rem">
                <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Tutanağı Kaydet</x-filament::button>
                <x-filament::button color="primary" icon="heroicon-o-document-arrow-down" wire:click="komisyonTutanagiPdfIndir">Tutanak PDF İndir</x-filament::button>
            </div>
        </x-filament::section>

        {{-- YÖNETMELİK MD. 10, 15, 16 — YILLIK ZORUNLU TAKVİM & ONAY ZİNCİRİ --}}
        <x-filament::section icon="heroicon-o-calendar" icon-color="info" collapsible>
            <x-slot name="heading">Yönetmelik Md. 10, 15 &amp; 16 — Yıllık Zorunlu HAP Takvimi ve Canlı Geri Sayım</x-slot>
            <x-slot name="description">15 Ocak İnceleme Makamı (KHHB) → 15 Şubat Onay Makamı (Acil Sağlık Bşk. / İl Sağlık Müdürü) → Temmuz/Ocak 6 aylık ekip güncellemesi → 3 aylık tatbikat raporları.</x-slot>

            <div class="hap-grid-4" style="margin-bottom:.9rem">
                @foreach ($geriSayimlar as $gs)
                    @php
                        $gsRenk = match ($gs['durum']) {
                            'gecmis' => '#dc2626',
                            'kritik' => '#d97706',
                            'yaklasiyor' => '#2563eb',
                            default => '#15803d',
                        };
                    @endphp
                    <div style="border:1px solid rgb(148 163 184 / .3);border-top:3px solid {{ $gsRenk }};border-radius:.6rem;padding:.6rem .75rem">
                        <div style="font-size:.7rem;font-weight:800;color:rgb(100 116 139)">{{ $gs['madde'] }} · {{ $gs['tarih'] }}</div>
                        <div style="font-weight:800;font-size:1.05rem;color:{{ $gsRenk }};margin:.15rem 0">
                            {{ $gs['kalan_gun'] < 0 ? abs($gs['kalan_gun']).' gün geçti' : ($gs['kalan_gun'] === 0 ? 'BUGÜN' : $gs['kalan_gun'].' gün kaldı') }}
                        </div>
                        <div style="font-size:.74rem;color:rgb(100 116 139)">{{ $gs['etiket'] }}</div>
                    </div>
                @endforeach
            </div>

            <div style="overflow-x:auto">
                <table class="hap-table">
                    <thead>
                        <tr>
                            <th style="width:170px">Yasal Dönem</th>
                            <th style="width:110px">Dayanak</th>
                            <th>Zorunlu İşlem</th>
                            <th style="width:140px;text-align:right">Durum</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($mevzuatTakvimi as $idx => $tk)
                            @php $tamam = ($tk['durum'] ?? '') === 'Tamamlandı'; @endphp
                            <tr wire:key="tkv-{{ $idx }}">
                                <td style="font-weight:700">{{ $tk['donem'] ?? '' }}</td>
                                <td style="font-family:monospace;font-size:.75rem">{{ $tk['madde'] ?? '' }}</td>
                                <td>{{ $tk['gorev'] ?? '' }}</td>
                                <td style="text-align:right">
                                    <x-filament::button size="xs" color="{{ $tamam ? 'success' : 'warning' }}" wire:click="takvimDurumDegistir({{ $idx }})">
                                        {{ $tamam ? '✓ Tamamlandı' : 'Bekliyor' }}
                                    </x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

    {{-- SEKME 8: BİNA ACİL DURUM EKİPLERİ, EĞİTİM (FORM-45), TATBİKAT (FORM-46) & DÖF --}}
    @elseif ($aktifSekme === 'ekipler')
        @include('filament.pages.partials.hap-sekme-ekipler')

    {{-- SEKME 9: OYE GÖREV KARTI & FORM TEBLİĞ MERKEZİ --}}
    @elseif ($aktifSekme === 'teblig')
        @php
            $kart = $this->oyeGorevKarti;
            $senaryoListesi = \App\Support\HapOyeTebligServisi::senaryolar();
            $waMetin = \App\Support\HapOyeTebligServisi::hizliBildirimMetni($kart);
            $hamTel = preg_replace('/\D+/', '', (string) ($kart['uye']['asil_tel'] ?? ''));
            if (strlen($hamTel) === 10 && str_starts_with($hamTel, '5')) {
                $hamTel = '90'.$hamTel;
            } elseif (strlen($hamTel) === 11 && str_starts_with($hamTel, '05')) {
                $hamTel = '9'.$hamTel;
            }
            $waUrl = strlen($hamTel) >= 12 ? 'https://wa.me/'.$hamTel.'?text='.rawurlencode($waMetin) : null;
            $mailAdres = trim((string) ($kart['uye']['asil_email'] ?? ''));
            $mailKonu = "HAP {$kart['plan_yili']} Görev ve Form Tebliği — ".($kart['uye']['gorev'] ?? '')." ({$kart['senaryo']['ad']})";
            $mailUrl = $mailAdres !== '' ? 'mailto:'.rawurlencode($mailAdres).'?subject='.rawurlencode($mailKonu).'&body='.rawurlencode($waMetin) : null;
        @endphp

        <x-filament::section icon="heroicon-o-document-check" icon-color="primary">
            <x-slot name="heading">OYE Yöneticileri — Olaya Özel Görev Kartı, Zorunlu Formlar &amp; Resmi Tebliğ</x-slot>
            <x-slot name="description">Yöneticiyi ve olay senaryosunu seçin. Görevler, SOP numaraları ve form listeleri hastanenin HAP Word planından (EK 1-A İşAT, EK 1-B, EK 1-C, Olaya Özel Planlar) alınır; föyü PDF olarak indirin veya gönderin.</x-slot>
            <x-slot name="afterHeader">
                <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                    <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="tebligPdfIndir()">
                        Tebliğ Föyü İndir (PDF)
                    </x-filament::button>
                    <x-filament::button size="sm" color="success" icon="heroicon-o-archive-box-arrow-down" wire:click="topluTebligZipIndir()">
                        Tüm 10 Yönetici (ZIP)
                    </x-filament::button>
                </div>
            </x-slot>

            {{-- YÖNETİCİ & SENARYO SEÇİCİ --}}
            <div class="hap-grid-2" style="margin-bottom:1rem;padding:.8rem;border-radius:.7rem;background:rgb(148 163 184 / .08)">
                <div>
                    <label style="{{ $lb }}">1. OYE Yöneticisi Seçin</label>
                    <select wire:model.live="seciliOyeId" style="{{ $alan }}">
                        @foreach ($oye as $m)
                            <option value="{{ $m['id'] ?? '' }}">{{ $m['id'] ?? '' }} — {{ $m['gorev'] ?? '' }} ({{ $m['asil_ad'] ?? '' }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="{{ $lb }}">2. Olay / Afet Senaryosu Seçin</label>
                    <select wire:model.live="seciliSenaryo" style="{{ $alan }}">
                        @foreach ($senaryoListesi as $sk => $sv)
                            <option value="{{ $sk }}">{{ $sv['ad'] }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- YÖNETİCİ ÖZET BANDI & HIZLI GÖNDERİM --}}
            <div style="border:1.5px solid rgb(148 163 184 / .35);border-left:5px solid {{ $kart['profil']['yelek_hex'] ?? '#334155' }};border-radius:.75rem;padding:.9rem;margin-bottom:1rem">
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.6rem;margin-bottom:.65rem">
                    <div>
                        <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                            <strong style="font-size:1rem">{{ $kart['uye']['gorev'] ?? '' }}</strong>
                            <span class="hap-badge" style="background:{{ $kart['profil']['yelek_hex'] ?? '#334155' }};color:#fff;padding:.18rem .55rem">Yelek: {{ $kart['profil']['yelek'] ?? '' }}</span>
                            <span class="acil-pill hap-pill-ok">{{ $kart['senaryo']['ad'] }}</span>
                        </div>
                        <div style="font-size:.78rem;color:rgb(100 116 139);margin-top:.25rem">
                            <strong>Asil:</strong> {{ $kart['uye']['asil_ad'] ?? '—' }} ({{ $kart['uye']['asil_tel'] ?? '' }}) ·
                            <strong>Yedek:</strong> {{ $kart['uye']['yedek_ad'] ?? '—' }} ({{ $kart['uye']['yedek_tel'] ?? '' }}) ·
                            <strong>Rapor Makamı:</strong> {{ $kart['profil']['rapor_makami'] ?? '' }}
                        </div>
                    </div>
                    <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                        @if ($waUrl)
                            <a href="{{ $waUrl }}" target="_blank" rel="noopener"
                               style="display:inline-flex;align-items:center;gap:.3rem;padding:.38rem .65rem;border-radius:.5rem;font-size:.76rem;font-weight:700;background:#16a34a;color:#fff;text-decoration:none">
                                WhatsApp Özet Gönder
                            </a>
                        @endif
                        @if ($mailUrl)
                            <a href="{{ $mailUrl }}"
                               style="display:inline-flex;align-items:center;gap:.3rem;padding:.38rem .65rem;border-radius:.5rem;font-size:.76rem;font-weight:700;background:#2563eb;color:#fff;text-decoration:none">
                                E-posta Taslağı Aç
                            </a>
                        @endif
                    </div>
                </div>

                <div style="font-size:.82rem;margin-bottom:.75rem">{{ $kart['profil']['ozet'] ?? '' }}</div>

                {{-- İŞ AKIŞ TALİMATI (İşAT) --}}
                <div class="hap-grid-3" style="margin-bottom:.85rem">
                    <div style="padding:.65rem;border-radius:.55rem;background:rgb(220 38 38 / .06);border:1px solid rgb(220 38 38 / .2)">
                        <div style="font-size:.74rem;font-weight:800;color:#dc2626;margin-bottom:.35rem">A. İLK EYLEMLER (0–30 DK)</div>
                        <ul style="margin:0;padding-left:1rem;font-size:.78rem">
                            @foreach ($kart['profil']['ilk_eylemler'] ?? [] as $ad)
                                <li style="margin-bottom:.25rem">{{ $ad }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <div style="padding:.65rem;border-radius:.55rem;background:rgb(37 99 235 / .06);border:1px solid rgb(37 99 235 / .2)">
                        <div style="font-size:.74rem;font-weight:800;color:#2563eb;margin-bottom:.35rem">B. DEVAM EDEN EYLEMLER</div>
                        <ul style="margin:0;padding-left:1rem;font-size:.78rem">
                            @foreach ($kart['profil']['devam_eden_eylemler'] ?? [] as $ad)
                                <li style="margin-bottom:.25rem">{{ $ad }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <div style="padding:.65rem;border-radius:.55rem;background:rgb(22 163 74 / .06);border:1px solid rgb(22 163 74 / .2)">
                        <div style="font-size:.74rem;font-weight:800;color:#15803d;margin-bottom:.35rem">C. SONLANDIRMA &amp; RAPORLAMA</div>
                        <ul style="margin:0;padding-left:1rem;font-size:.78rem">
                            @foreach ($kart['profil']['sonlandirma'] ?? [] as $ad)
                                <li style="margin-bottom:.25rem">{{ $ad }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                {{-- OLAYA ÖZEL GÖREVLER --}}
                <h4 style="font-size:.82rem;font-weight:800;color:#0f294a;margin:.4rem 0 .45rem">Olaya Özel Görev ve Karar Adımları ({{ $kart['senaryo']['ad'] }})</h4>
                <div class="hap-grid-2" style="margin-bottom:.85rem">
                    @foreach ($kart['olay_bloklari'] ?? [] as $ob)
                        <div style="border:1px solid rgb(148 163 184 / .28);border-left:3.5px solid #2563eb;border-radius:.55rem;padding:.6rem .75rem">
                            <div style="font-weight:700;font-size:.83rem">{{ $ob['ad'] }}</div>
                            <div style="font-size:.72rem;color:rgb(100 116 139);margin-bottom:.35rem">{{ $ob['renk_kodu'] }} · SOP: {{ implode(', ', $ob['soplar']) }}</div>
                            <ul style="margin:0;padding-left:1rem;font-size:.78rem">
                                @foreach ($ob['adimlar'] as $ad)
                                    <li style="margin-bottom:.2rem">{{ $ad }}</li>
                                @endforeach
                            </ul>
                            @if (! empty($ob['hap_notlari']))
                                <div style="font-size:.72rem;font-weight:700;color:#0f294a;margin:.4rem 0 .2rem">HAP planında yazanlar</div>
                                <ul style="margin:0;padding-left:1rem;font-size:.76rem;color:rgb(71 85 105)">
                                    @foreach ($ob['hap_notlari'] as $not)
                                        <li style="margin-bottom:.15rem">{{ $not }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endforeach
                </div>

                {{-- DOLDURULACAK RESMİ FORMLAR --}}
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;margin:.4rem 0 .45rem">
                    <h4 style="font-size:.82rem;font-weight:800;color:#0f294a;margin:0">Doldurması / Onaylaması Gereken Resmi HAP Formları ({{ count($kart['formlar'] ?? []) }} Form · EK 1-C — Tıklayıp İndirin)</h4>
                    <x-filament::button size="xs" color="success" icon="heroicon-o-archive-box-arrow-down" wire:click="uyeFormlariZipIndir('{{ $this->seciliOyeId }}', '{{ $this->seciliSenaryo }}')">
                        Tüm Formlarını İndir (ZIP)
                    </x-filament::button>
                </div>
                <div style="overflow-x:auto">
                    <table class="hap-table">
                        <thead>
                            <tr>
                                <th style="width:110px">Form Kodu</th>
                                <th>Resmi Form Adı</th>
                                <th style="width:165px">Doldurma Zamanı</th>
                                <th style="width:175px">Kapsam</th>
                                <th style="width:115px;text-align:right">Resmi Form</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($kart['formlar'] ?? [] as $f)
                                <tr>
                                    <td>
                                        <button type="button"
                                            wire:click="ek1cFormPdfIndir('{{ $f['kod'] }}', '{{ $this->seciliOyeId }}', '{{ $this->seciliSenaryo }}', '{{ addslashes((string) ($f['ad'] ?? '')) }}')"
                                            style="font-weight:800;color:#2563eb;background:none;border:none;padding:0;cursor:pointer;text-decoration:underline">
                                            {{ $f['kod'] }}
                                        </button>
                                    </td>
                                    <td style="font-weight:600">{{ $f['ad'] }}</td>
                                    <td style="font-size:.76rem;color:rgb(100 116 139)">{{ $f['zaman'] }}</td>
                                    <td style="font-size:.76rem">{{ $f['kaynak'] }}@if (($f['durum'] ?? '') === 'HAP planında zorunlu')<br><strong style="color:#b91c1c">HAP'ta zorunlu</strong>@endif</td>
                                    <td style="text-align:right">
                                        <x-filament::button size="xs" color="primary" outlined icon="heroicon-o-arrow-down-tray"
                                            wire:click="ek1cFormPdfIndir('{{ $f['kod'] }}', '{{ $this->seciliOyeId }}', '{{ $this->seciliSenaryo }}', '{{ addslashes((string) ($f['ad'] ?? '')) }}')">
                                            İndir PDF
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </x-filament::section>

        {{-- YILLIK OYE TEBLİĞ & İMZA TAKİP ÇİZELGESİ --}}
        <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="success">
            <x-slot name="heading">Yıllık OYE Tebliğ &amp; İmza Takip Çizelgesi ({{ $imzaliTebligSayisi }}/{{ count($oye) }} Asil İmzalı)</x-slot>
            <x-slot name="description">Her yıl başında ve yönetici değişiminde (Md. 15/1) görev ve form tebliği yapın. Islak imzalı föyün taranmış halini satırdan yükleyin: durum "İmzalandı" olur, dosya Evrak Kasası'na girer. Görev içeriği sonradan değişirse satırda yeniden tebliğ uyarısı çıkar.</x-slot>

            <div style="overflow-x:auto">
                <table class="hap-table">
                    <thead>
                        <tr>
                            <th style="width:75px">Kod</th>
                            <th>HAP Görevi</th>
                            <th>Asil Yönetici &amp; Tebliğ Durumu</th>
                            <th>Yedek Yönetici &amp; Tebliğ Durumu</th>
                            <th style="text-align:right;width:130px">Hızlı PDF</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($oye as $m)
                            @php
                                $oid = (string) ($m['id'] ?? '');
                                $tk = (array) ($tebligKayitlari[$oid] ?? []);
                                $ad = (string) ($tk['asil_durum'] ?? 'Tebliğ Edilmedi');
                                $at = (string) ($tk['asil_tarih'] ?? '');
                                $yd = (string) ($tk['yedek_durum'] ?? 'Tebliğ Edilmedi');
                                $yt = (string) ($tk['yedek_tarih'] ?? '');
                            @endphp
                            <tr wire:key="tbg-{{ $oid }}">
                                <td style="font-weight:700">{{ $oid }}</td>
                                <td style="font-weight:600">{{ $m['gorev'] ?? '' }}</td>
                                <td>
                                    <div style="font-size:.77rem;font-weight:600;margin-bottom:.25rem">{{ $m['asil_ad'] ?? '' }} @if($at)<span style="color:rgb(100 116 139)">({{ $at }})</span>@endif</div>
                                    <div style="display:flex;gap:.25rem;flex-wrap:wrap">
                                        @foreach (['Tebliğ Edilmedi', 'Gönderildi', 'İmzalı Tebellüğ Alındı'] as $st)
                                            @php
                                                $secili = $ad === $st;
                                                $renk = $st === 'İmzalı Tebellüğ Alındı' ? 'success' : ($st === 'Gönderildi' ? 'warning' : 'gray');
                                            @endphp
                                            <x-filament::button size="xs" :color="$renk" :outlined="! $secili"
                                                wire:click="tebligDurumGuncelle('{{ $oid }}', 'asil', '{{ $st }}')">
                                                {{ $st === 'İmzalı Tebellüğ Alındı' ? 'İmzalandı ✓' : ($st === 'Gönderildi' ? 'Gönderildi' : 'Bekliyor') }}
                                            </x-filament::button>
                                        @endforeach
                                    </div>
                                    @php
                                        $yenile_asil = \App\Support\HapOyeTebligServisi::yenidenTebligGerekli($tk, 'asil', $oid);
                                        $dosya_asil = (string) ($tk['asil_dosya'] ?? '');
                                        $sen_asil = (string) ($tk['asil_senaryo'] ?? '');
                                    @endphp
                                    @if ($yenile_asil)
                                        <div role="status" style="margin-top:.3rem;font-size:.72rem;font-weight:700;color:#92400e;background:#fef3c7;border:1px solid #f59e0b;border-radius:.4rem;padding:.2rem .45rem;display:inline-block">
                                            ⚠ Görev içeriği değişti — yeniden tebliğ edin
                                        </div>
                                    @elseif ($sen_asil !== '')
                                        <div style="margin-top:.25rem;font-size:.7rem;color:rgb(100 116 139)">Tebliğ edilen: {{ $senaryoListesi[$sen_asil]['ad'] ?? $sen_asil }}</div>
                                    @endif
                                    <div style="display:flex;gap:.35rem;align-items:center;flex-wrap:wrap;margin-top:.3rem;font-size:.72rem">
                                        <label style="position:relative;cursor:pointer;color:#2563eb;font-weight:600;text-decoration:underline">
                                            İmzalı föy yükle
                                            <input type="file" wire:model="imzaliFoylar.{{ $oid }}_asil" accept=".pdf,.png,.jpg,.jpeg" style="position:absolute;width:1px;height:1px;opacity:0" aria-label="{{ $oid }} asil imzalı tebliğ föyü yükle">
                                        </label>
                                        <span wire:loading wire:target="imzaliFoylar.{{ $oid }}_asil" style="color:rgb(100 116 139)">yükleniyor…</span>
                                        @if ($dosya_asil !== '')
                                            <button type="button" wire:click="imzaliFoyIndir('{{ $oid }}', 'asil')" style="background:none;border:none;padding:0;color:#15803d;font-weight:600;cursor:pointer;text-decoration:underline">İmzalı föyü aç</button>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div style="font-size:.77rem;font-weight:600;margin-bottom:.25rem">{{ $m['yedek_ad'] ?? '' }} @if($yt)<span style="color:rgb(100 116 139)">({{ $yt }})</span>@endif</div>
                                    <div style="display:flex;gap:.25rem;flex-wrap:wrap">
                                        @foreach (['Tebliğ Edilmedi', 'Gönderildi', 'İmzalı Tebellüğ Alındı'] as $st)
                                            @php
                                                $secili = $yd === $st;
                                                $renk = $st === 'İmzalı Tebellüğ Alındı' ? 'success' : ($st === 'Gönderildi' ? 'warning' : 'gray');
                                            @endphp
                                            <x-filament::button size="xs" :color="$renk" :outlined="! $secili"
                                                wire:click="tebligDurumGuncelle('{{ $oid }}', 'yedek', '{{ $st }}')">
                                                {{ $st === 'İmzalı Tebellüğ Alındı' ? 'İmzalandı ✓' : ($st === 'Gönderildi' ? 'Gönderildi' : 'Bekliyor') }}
                                            </x-filament::button>
                                        @endforeach
                                    </div>
                                    @php
                                        $yenile_yedek = \App\Support\HapOyeTebligServisi::yenidenTebligGerekli($tk, 'yedek', $oid);
                                        $dosya_yedek = (string) ($tk['yedek_dosya'] ?? '');
                                        $sen_yedek = (string) ($tk['yedek_senaryo'] ?? '');
                                    @endphp
                                    @if ($yenile_yedek)
                                        <div role="status" style="margin-top:.3rem;font-size:.72rem;font-weight:700;color:#92400e;background:#fef3c7;border:1px solid #f59e0b;border-radius:.4rem;padding:.2rem .45rem;display:inline-block">
                                            ⚠ Görev içeriği değişti — yeniden tebliğ edin
                                        </div>
                                    @elseif ($sen_yedek !== '')
                                        <div style="margin-top:.25rem;font-size:.7rem;color:rgb(100 116 139)">Tebliğ edilen: {{ $senaryoListesi[$sen_yedek]['ad'] ?? $sen_yedek }}</div>
                                    @endif
                                    <div style="display:flex;gap:.35rem;align-items:center;flex-wrap:wrap;margin-top:.3rem;font-size:.72rem">
                                        <label style="position:relative;cursor:pointer;color:#2563eb;font-weight:600;text-decoration:underline">
                                            İmzalı föy yükle
                                            <input type="file" wire:model="imzaliFoylar.{{ $oid }}_yedek" accept=".pdf,.png,.jpg,.jpeg" style="position:absolute;width:1px;height:1px;opacity:0" aria-label="{{ $oid }} yedek imzalı tebliğ föyü yükle">
                                        </label>
                                        <span wire:loading wire:target="imzaliFoylar.{{ $oid }}_yedek" style="color:rgb(100 116 139)">yükleniyor…</span>
                                        @if ($dosya_yedek !== '')
                                            <button type="button" wire:click="imzaliFoyIndir('{{ $oid }}', 'yedek')" style="background:none;border:none;padding:0;color:#15803d;font-weight:600;cursor:pointer;text-decoration:underline">İmzalı föyü aç</button>
                                        @endif
                                    </div>
                                </td>
                                <td style="text-align:right">
                                    <x-filament::button size="xs" color="primary" outlined wire:click="tebligPdfIndir('{{ $oid }}', '{{ $this->seciliSenaryo }}')">
                                        PDF İndir
                                    </x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

    {{-- SEKME 8: CANLI OYM & KRİZ KOMUTA MODU --}}
    @elseif ($aktifSekme === 'kriz')
        @include('filament.pages.partials.hap-sekme-kriz')

    {{-- SEKME 9: 72 SAAT ÖZ-YETERLİLİK, PROTOKOL & OYM 15 EKİPMAN --}}
    @elseif ($aktifSekme === 'altyapi')
        @include('filament.pages.partials.hap-sekme-altyapi')

    {{-- SEKME 10: YILLIK HAP EYLEM PLANI & KILAVUZ TABLO 1-2 --}}
    @elseif ($aktifSekme === 'eylem')
        @include('filament.pages.partials.hap-sekme-eylem')

    {{-- SEKME 11: EKSİKLER & TEYİT LİSTESİ --}}
    @elseif ($aktifSekme === 'eksikler')
        <x-filament::section icon="heroicon-o-exclamation-circle" icon-color="danger">
            <x-slot name="heading">HAP 2027 (güncel)3 Tam Denetim — Eksikler &amp; Yıllık Teyit Listesi ({{ $acikEksikSayisi }}/{{ count($eksikler) }} Açık)</x-slot>
            <x-slot name="description">Orijinal 1.443 sayfalık Word dosyasının (Bölüm 1–5) denetiminde tespit edilen, birim teyidi veya görsel güncelleme gerektiren tüm maddeler.</x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="info" icon="heroicon-o-plus" wire:click="eksikEkle">
                    Yeni Madde Ekle
                </x-filament::button>
            </x-slot>

            @foreach ($eksikler as $idx => $e)
                @php
                    $tamam = ! empty($e['tamamlandi']);
                    $onc = strtoupper((string) ($e['oncelik'] ?? 'ORTA'));
                    $cls = $tamam ? 'tamam' : match ($onc) {
                        'KRİTİK' => 'kritik',
                        'YÜKSEK' => 'yuksek',
                        default => 'orta',
                    };
                    $pillCls = $tamam ? 'hap-pill-ok' : ($onc === 'KRİTİK' ? 'hap-pill-err' : ($onc === 'YÜKSEK' ? 'hap-pill-warn' : ''));
                @endphp
                <div class="hap-eksik-kart {{ $cls }}" wire:key="eks-{{ $idx }}">
                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.45rem">
                        <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                            <span class="hap-badge" style="background:rgb(15 23 42 / .08);color:inherit">{{ $e['kod'] ?? 'EKS' }}</span>
                            <span class="acil-pill {{ $pillCls }}" style="{{ $pillCls === '' ? 'background:rgb(37 99 235 / .12);color:#1d4ed8' : '' }}">
                                {{ $tamam ? '✓ Tamamlandı' : $onc }}
                            </span>
                            <strong style="font-size:.86rem">{{ $e['konum'] ?? '' }}</strong>
                        </div>
                        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                            @php $hedefSekme = \App\Support\HapKolaylikServisi::eksikHedefSekme((string) ($e['kod'] ?? '')); @endphp
                            <x-filament::button size="xs" color="info" outlined wire:click="sekmeSec('{{ $hedefSekme }}')">
                                İlgili Sekmeye Git →
                            </x-filament::button>
                            <x-filament::button size="xs" color="{{ $tamam ? 'gray' : 'success' }}" wire:click="eksikDurumDegistir({{ $idx }})">
                                {{ $tamam ? 'Yeniden Aç' : 'Tamamlandı İşaretle' }}
                            </x-filament::button>
                            <x-filament::button size="xs" color="danger" outlined wire:click="eksikSil({{ $idx }})">Sil</x-filament::button>
                        </div>
                    </div>

                    @if (trim((string) ($e['aciklama'] ?? '')) === '' && trim((string) ($e['konum'] ?? '')) === '')
                        <div class="hap-grid-3" style="margin-top:.4rem">
                            <div>
                                <label style="{{ $lb }}">Öncelik</label>
                                <select wire:model="veri.eksikler_listesi.{{ $idx }}.oncelik" style="{{ $kucukAlan }}">
                                    <option value="KRİTİK">KRİTİK</option>
                                    <option value="YÜKSEK">YÜKSEK</option>
                                    <option value="ORTA">ORTA</option>
                                </select>
                            </div>
                            <div style="grid-column:span 2"><label style="{{ $lb }}">Bölüm / Konum</label><input type="text" wire:model="veri.eksikler_listesi.{{ $idx }}.konum" style="{{ $kucukAlan }}"></div>
                            <div style="grid-column:1 / -1"><label style="{{ $lb }}">Bulgu / Eksik</label><input type="text" wire:model="veri.eksikler_listesi.{{ $idx }}.aciklama" style="{{ $kucukAlan }}"></div>
                            <div style="grid-column:1 / -1"><label style="{{ $lb }}">Önerilen Aksiyon</label><input type="text" wire:model="veri.eksikler_listesi.{{ $idx }}.aksiyon" style="{{ $kucukAlan }}"></div>
                        </div>
                    @else
                        <div style="font-size:.82rem;margin-bottom:.25rem"><strong>Bulgu:</strong> {{ $e['aciklama'] ?? '' }}</div>
                        <div style="font-size:.78rem;color:rgb(100 116 139)"><strong>Aksiyon:</strong> {{ $e['aksiyon'] ?? '' }}</div>
                    @endif
                </div>
            @endforeach

            <div style="display:flex;justify-content:flex-end;margin-top:.7rem">
                <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Eksik Listesini Kaydet</x-filament::button>
            </div>
        </x-filament::section>

    {{-- SEKME 9: YILLIK DEVİR, WORD ÇIKTI & REVİZYON GÜNLÜĞÜ --}}
    @elseif ($aktifSekme === 'cikti')
        {{-- YILLIK PLAN DEVRİ & ARŞİV --}}
        <x-filament::section icon="heroicon-o-arrow-path" icon-color="primary">
            <x-slot name="heading">Yıllık Plan Devri &amp; Geçmiş Yıl Arşivi (Şablona Dokunmadan)</x-slot>
            <x-slot name="description">Her yıl başında mevcut yılın verilerini güvenle arşivleyip plan yılını, 15 Ocak / 15 Şubat / KAISER / 6 aylık takvim tarihlerini ve tebliğ listesini tek tıkla yeni yıla devredebilirsiniz.</x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="primary" icon="heroicon-o-forward"
                    wire:click="yeniYilaDevret"
                    wire:confirm="Mevcut {{ $ay['plan_yili'] ?? '2027' }} yılı verileri arşivlenip sistem {{ ((int) ($ay['plan_yili'] ?? 2027)) + 1 }} plan yılına devredilecek (Word şablonu değişmez). Onaylıyor musunuz?">
                    {{ ((int) ($ay['plan_yili'] ?? 2027)) + 1 }} Plan Yılına Devret
                </x-filament::button>
            </x-slot>

            @if (! empty($arsivler))
                <div style="overflow-x:auto">
                    <table class="hap-table">
                        <thead>
                            <tr>
                                <th>Arşiv Dosyası</th>
                                <th style="width:100px">Boyut</th>
                                <th style="width:155px">Arşiv Tarihi</th>
                                <th style="width:130px;text-align:right">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($arsivler as $ar)
                                <tr>
                                    <td style="font-family:monospace;font-size:.77rem;font-weight:600">{{ $ar['ad'] }}</td>
                                    <td>{{ $ar['boyut_kb'] }} KB</td>
                                    <td style="color:rgb(100 116 139)">{{ $ar['tarih'] }}</td>
                                    <td style="text-align:right">
                                        <x-filament::button size="xs" color="gray" outlined
                                            wire:click="arsivdenYukle('{{ $ar['ad'] }}')"
                                            wire:confirm="{{ $ar['ad'] }} arşivi aktif çalışma verisi olarak geri yüklensin mi?">
                                            Geri Yükle
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div style="font-size:.8rem;color:rgb(100 116 139)">
                    Henüz arşivlenmiş geçmiş yıl kaydı yok. Yeni yıla devir yaptığınızda mevcut yılın anlık yedeği burada saklanır.
                </div>
            @endif
        </x-filament::section>

        @include('filament.pages.partials.hap-sekme-evrak-kasasi')

        {{-- MASTER EXCEL TOPLU İÇE AKTARMA (FARK ÖNİZLEMELİ) --}}
        <x-filament::section icon="heroicon-o-table-cells" icon-color="info">
            <x-slot name="heading">Master Excel'den Toplu Veri İçe Aktar (Fark Önizlemeli)</x-slot>
            <x-slot name="description">Üstteki "Master Excel İndir" ile aldığınız .xlsx dosyasını birimlere doldurtup geri yükleyin. Sistem yalnızca değişen hücreleri (eski → yeni) listeler; siz onaylamadan hiçbir veri değişmez.</x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="info" outlined icon="heroicon-o-arrow-down-tray" wire:click="masterExcelIndir">
                    Güncel Master Excel Şablonunu İndir
                </x-filament::button>
            </x-slot>

            <div style="padding:.85rem;border-radius:.75rem;border:1.5px dashed rgb(37 99 235 / .4);background:rgb(37 99 235 / .04)">
                <div style="font-size:.78rem;color:rgb(100 116 139);margin-bottom:.6rem">
                    Desteklenen sekmeler: <strong>01_Yillik_Fiziki_Envanter</strong>, <strong>02_OYE_Asil_Yedek</strong>, <strong>03_Sema_Sorumlulari</strong>, <strong>05_HAP_Komisyonu_Md8</strong>, <strong>06_Afet_Timleri_Md19</strong>.
                </div>
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.65rem">
                    <input type="file" wire:model="yuklenecekExcel" accept=".xlsx" style="font-size:.8rem">
                    <x-filament::button size="sm" color="primary" icon="heroicon-o-magnifying-glass" wire:click="excelOnizle" wire:loading.attr="disabled">
                        Excel'i Analiz Et (Fark Önizle)
                    </x-filament::button>
                    <span wire:loading wire:target="yuklenecekExcel,excelOnizle" style="font-size:.78rem;color:#2563eb">Excel okunuyor…</span>
                </div>
                @error('yuklenecekExcel')
                    <div style="color:#dc2626;font-size:.78rem;margin-top:.4rem">{{ $message }}</div>
                @enderror
            </div>

            @if (! empty($this->excelFarkOnizleme))
                <div style="margin-top:.9rem;border:1.5px solid #2563eb;border-radius:.75rem;padding:.85rem;background:rgb(37 99 235 / .04)">
                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.65rem">
                        <strong style="font-size:.86rem;color:#1d4ed8">
                            {{ count($this->excelFarkOnizleme) }} Alan Değişikliği Tespit Edildi (Onay Bekliyor)
                        </strong>
                        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                            <x-filament::button size="sm" color="success" icon="heroicon-o-check-circle" wire:click="excelFarklariUygula">
                                Değişiklikleri Onayla ve Uygula
                            </x-filament::button>
                            <x-filament::button size="sm" color="gray" outlined wire:click="excelOnizlemeIptal">
                                İptal
                            </x-filament::button>
                        </div>
                    </div>
                    <div style="overflow-x:auto;max-height:320px;overflow-y:auto">
                        <table class="hap-table">
                            <thead>
                                <tr>
                                    <th style="width:165px">Sekme</th>
                                    <th style="width:220px">Alan</th>
                                    <th>Mevcut Değer</th>
                                    <th>Excel'deki Yeni Değer</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->excelFarkOnizleme as $f)
                                    <tr>
                                        <td style="font-weight:700;font-size:.76rem">{{ $f['sekme'] }}</td>
                                        <td style="font-family:monospace;font-size:.75rem">{{ $f['alan'] }}</td>
                                        <td style="color:#dc2626;text-decoration:line-through">{{ $f['eski'] !== '' ? $f['eski'] : '(boş)' }}</td>
                                        <td style="color:#15803d;font-weight:700">{{ $f['yeni'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section icon="heroicon-o-document-duplicate" icon-color="success">
            <x-slot name="heading">Aktif HAP Word Şablonları ({{ count($sablonlar) }} Dosya)</x-slot>
            <x-slot name="description">Orijinal HAP 2027 (güncel)3.docx üzerinden otomatik temizlenen tam plan. KVKK Maskeli indirme tüm 1.443 sayfadaki kişisel GSM, ev adresi ve şahsi e-postaları anlık maskeler.</x-slot>
            <x-slot name="afterHeader">
                <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                    <x-filament::button size="sm" color="success" icon="heroicon-o-document-arrow-down" wire:click="anaCiktiIndir(false)">
                        İç Nüsha İndir
                    </x-filament::button>
                    <x-filament::button size="sm" color="warning" icon="heroicon-o-shield-check" wire:click="anaCiktiIndir(true)">
                        KVKK Maskeli İndir
                    </x-filament::button>
                </div>
            </x-slot>

            @if (! empty($sonUretimOzeti))
                <div style="padding:.7rem .85rem;border-radius:.6rem;margin-bottom:.9rem;background:rgb(22 163 74 / .1);border:1px solid rgb(22 163 74 / .3);font-size:.8rem">
                    <strong style="color:#15803d">Son Üretim Özeti:</strong>
                    <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.35rem">
                        @foreach ($sonUretimOzeti as $oz)
                            <span class="acil-pill hap-pill-ok">
                                {{ $oz['dosya'] }} · {{ number_format((int) ($oz['duzeltme'] ?? 0), 0, ',', '.') }} alan
                                @if (($oz['kvkk_maske'] ?? 0) > 0)
                                    · {{ number_format((int) $oz['kvkk_maske'], 0, ',', '.') }} KVKK maske
                                @endif
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif

            <div style="overflow-x:auto">
                <table class="hap-table">
                    <thead>
                        <tr>
                            <th>Word Şablon Dosyası</th>
                            <th style="width:120px">Boyut</th>
                            <th style="width:150px">Son Şablon Tarihi</th>
                            <th style="text-align:right;width:300px">Çıktı Üret &amp; İndir</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($sablonlar as $s)
                            <tr>
                                <td style="font-weight:600">{{ $s['ad'] }}</td>
                                <td>
                                    @if (($s['boyut_mb'] ?? 0) >= 1)
                                        {{ number_format((float) $s['boyut_mb'], 2, ',', '.') }} MB
                                    @else
                                        {{ number_format((int) $s['boyut_kb'], 0, ',', '.') }} KB
                                    @endif
                                </td>
                                <td style="color:rgb(100 116 139)">{{ $s['guncelleme'] }}</td>
                                <td style="text-align:right">
                                    <div style="display:inline-flex;gap:.35rem;flex-wrap:wrap;justify-content:flex-end">
                                        <x-filament::button size="xs" color="success" outlined wire:click="tekModulIndir('{{ $s['ad'] }}', false)">
                                            İç Nüsha (.docx)
                                        </x-filament::button>
                                        <x-filament::button size="xs" color="warning" outlined wire:click="tekModulIndir('{{ $s['ad'] }}', true)">
                                            KVKK Maskeli (.docx)
                                        </x-filament::button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" style="text-align:center;color:rgb(100 116 139);padding:1rem">
                                    Henüz yüklü HAP Word şablonu yok.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- YENİ WORD ŞABLONU YÜKLEME ALANI --}}
            <div style="margin-top:1.1rem;padding:.9rem;border-radius:.75rem;border:1.5px dashed rgb(148 163 184 / .45)">
                <div style="font-weight:700;font-size:.85rem;margin-bottom:.25rem">Yeni veya Güncellenmiş Word Şablonu Yükle (.docx)</div>
                <div style="font-size:.76rem;color:rgb(100 116 139);margin-bottom:.65rem">
                    İmzalı EK-3A/3B görsellerini eklediğiniz yeni bir Word şablonunu (maks. 200 MB) buradan yükleyebilirsiniz.
                </div>
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.65rem">
                    <input type="file" wire:model="yuklenecekModul" accept=".docx" style="font-size:.8rem">
                    <x-filament::button size="sm" color="primary" icon="heroicon-o-arrow-up-tray" wire:click="modulYukle" wire:loading.attr="disabled">
                        Şablonu Yükle
                    </x-filament::button>
                    <span wire:loading wire:target="yuklenecekModul,modulYukle" style="font-size:.78rem;color:#2563eb">Yükleniyor…</span>
                </div>
                @error('yuklenecekModul')
                    <div style="color:#dc2626;font-size:.78rem;margin-top:.4rem">{{ $message }}</div>
                @enderror
            </div>
        </x-filament::section>

        {{-- REVİZYON GÜNLÜĞÜ --}}
        <x-filament::section icon="heroicon-o-clock" icon-color="gray" collapsible>
            <x-slot name="heading">Revizyon &amp; Üretim Günlüğü ({{ count($revizyonlar) }} Kayıt)</x-slot>
            <x-slot name="description">Yapılan master veri kayıtları, eksik kapatmaları ve Word/KVKK/Excel üretimleri otomatik izlenir.</x-slot>

            <div style="overflow-x:auto">
                <table class="hap-table">
                    <thead>
                        <tr>
                            <th style="width:150px">Tarih</th>
                            <th style="width:240px">İşlem</th>
                            <th>Açıklama</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($revizyonlar as $rev)
                            <tr>
                                <td style="white-space:nowrap;font-family:monospace;font-size:.75rem">{{ $rev['tarih'] ?? '' }}</td>
                                <td style="font-weight:700">{{ $rev['islem'] ?? '' }}</td>
                                <td>{{ $rev['aciklama'] ?? '' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" style="text-align:center;color:rgb(100 116 139);padding:.8rem">Henüz kayıt yok.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
