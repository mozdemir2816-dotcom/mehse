@php
    $mor = 'var(--mt-vurgu, rgb(37 99 235))';
    $inp = 'width:100%;padding:.45rem .65rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $lbl = 'display:block;font-size:.75rem;font-weight:700;margin-bottom:.25rem';
    $riskRozet = fn ($seviye) => match (\App\Models\JsaSablonu::riskRengi($seviye)) {
        'kritik' => '#7f1d1d', 'yuksek' => '#dc2626', 'orta' => '#b45309', 'dusuk' => '#15803d', default => '#9ca3af',
    };
@endphp

<x-filament-panels::page>
    <p class="mehse-bolum-aciklama">
        <strong>İş Yapım Metodu (Method Statement) ve İş Tehlike Analizi (JSA / RAMS)</strong> kütüphanesi.
        Aşağıdaki <strong>10 hazır yüksek riskli iş şablonundan</strong> tek tıkla başlayın, tarayıcı içi
        <strong>5×5 RAMS editörüyle</strong> sıfırdan oluşturun veya mevcut Excel JSA’larınızı yükleyip
        firmalara atayın; <strong>PDF, Word ve Excel (.xlsx)</strong> çıktılarını alın.
    </p>

    {{-- FİRMA (opsiyonel — çıktı künyesi + çalışan listesi) --}}
    <x-filament::section icon="heroicon-o-building-office-2" icon-color="primary">
        <x-slot name="heading">Firmaya Uygula &amp; Çıktı Modu</x-slot>
        <x-slot name="description">Firma seçerseniz PDF/Word/Excel künyesine firma adı, logosu ve İSG Uzmanı kaşesi eklenir; firmanın çalışanları tebliğ listesine tek tıkla aktarılır.</x-slot>

        <div style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center">
            <select wire:model.live="firmaId"
                style="flex:1;min-width:240px;max-width:26rem;padding:.5rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.84rem">
                <option value="">— Firmasız (genel) —</option>
                @foreach ($this->firmalar as $id => $ad)
                    <option value="{{ $id }}">{{ $ad }}</option>
                @endforeach
            </select>

            <div style="display:flex;gap:.35rem;flex-wrap:wrap;align-items:center">
                <span style="font-size:.75rem;font-weight:700;color:rgb(107 114 128)">Çıktı Türü:</span>
                @foreach (\App\Support\JsaRamsMotoru::BELGE_TURLERI as $mKod => $mAd)
                    <button type="button" wire:click="$set('belgeTuru', '{{ $mKod }}')"
                        style="font-size:.74rem;font-weight:700;padding:.3rem .6rem;border-radius:.42rem;cursor:pointer;
                            border:1.5px solid {{ $belgeTuru === $mKod ? 'rgb(15 118 110)' : 'rgb(107 114 128 / .3)' }};
                            background:{{ $belgeTuru === $mKod ? 'rgb(15 118 110)' : 'transparent' }};
                            color:{{ $belgeTuru === $mKod ? '#fff' : 'inherit' }}">
                        {{ match ($mKod) { 'ikisi' => 'İkisi Birlikte (RAMS)', 'metot' => 'İş Yapım Metodu', default => 'Yalnız JSA' } }}
                    </button>
                @endforeach
            </div>
        </div>

        @if ($this->firma)
            <p style="margin-top:.65rem;font-size:.78rem;color:rgb(107 114 128)">
                <strong>Onay ve İmza</strong> bloğundaki <strong>“Hazırlayan”</strong> satırı, firmaya atanmış İş Güvenliği Uzmanı
                <strong>{{ $this->firma->igu?->ad_soyad ?? '— firmaya uzman atanmamış —' }}</strong>
                @if ($this->firma->igu && ! $this->firma->igu->kase_gorseli)
                    <span style="color:rgb(185 28 28)">(kaşe görseli yüklenmemiş)</span>
                @endif
                bilgisiyle ve kaşesiyle otomatik doldurulur.
            </p>
        @endif
    </x-filament::section>

    {{-- 10 HAZIR SEKTÖREL İŞ YAPIM METODU + JSA (RAMS) ŞABLONU --}}
    <x-filament::section icon="heroicon-o-sparkles" icon-color="warning" collapsible>
        <x-slot name="heading">10 Hazır Yüksek Riskli İş Şablonu (İş Yapım Metodu + 5×5 JSA)</x-slot>
        <x-slot name="description">6331 s.K. md. 10 &amp; Yapı İşlerinde İSG Yönetmeliği — Tek tıkla editörde özelleştirin veya doğrudan kütüphanenize ekleyin.</x-slot>

        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:.6rem">
            @foreach ($this->hazirSablonlar as $kod => $hs)
                <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.6rem;padding:.65rem .75rem;display:flex;flex-direction:column;gap:.35rem">
                    <div style="font-size:.7rem;font-weight:800;color:rgb(15 118 110)">{{ $hs['kod'] }} · {{ count($hs['adimlar']) }} adım</div>
                    <div style="font-weight:800;font-size:.84rem;line-height:1.25">{{ $hs['baslik'] }}</div>
                    <div style="font-size:.73rem;color:rgb(107 114 128)">{{ $hs['kisa'] }}</div>
                    <div style="display:flex;gap:.35rem;flex-wrap:wrap;margin-top:auto;padding-top:.3rem">
                        <button type="button" wire:click="hazirSablonYukle('{{ $kod }}', false)"
                            style="font-size:.72rem;font-weight:700;padding:.24rem .52rem;border-radius:.38rem;border:1px solid rgb(15 118 110 / .5);background:rgb(15 118 110 / .1);color:rgb(15 118 110);cursor:pointer">
                            Editörde Aç
                        </button>
                        <button type="button" wire:click="hazirSablonYukle('{{ $kod }}', true)"
                            style="font-size:.72rem;font-weight:700;padding:.24rem .52rem;border-radius:.38rem;border:1px solid rgb(107 114 128 / .35);background:transparent;cursor:pointer;color:inherit">
                            + Kütüphaneye Ekle
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    {{-- WEB İÇİ TAM RAMS (İŞ YAPIM METODU + 5×5 JSA) EDİTÖRÜ --}}
    @if ($editorAcik && $form)
        <x-filament::section icon="heroicon-o-wrench-screwdriver" icon-color="success">
            <x-slot name="heading">
                {{ $duzenlenenSablonId ? 'İş Yapım Metodu & JSA Düzenle' : 'Yeni İş Yapım Metodu & JSA Oluştur' }}
                @if (! empty($form['baslik'])) — {{ $form['baslik'] }} @endif
            </x-slot>

            {{-- ÜST SEKME ŞERİDİ --}}
            <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.9rem;padding-bottom:.65rem;border-bottom:1px solid rgb(107 114 128 / .2)">
                <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                    @foreach ([
                        'is' => '1. İş Künyesi',
                        'adimlar' => '2. İş Adımları & 5×5 Tehlike ('.count($form['adimlar'] ?? []).')',
                        'donanim' => '3. KKD Silüeti & İzinler ('.count($form['kkd'] ?? []).')',
                        'belge' => '4. Tebliğ, Notlar & Çıktı',
                    ] as $sk => $sAd)
                        <button type="button" wire:click="$set('editorSekme', '{{ $sk }}')"
                            style="font-size:.76rem;font-weight:800;padding:.38rem .75rem;border-radius:.48rem;cursor:pointer;
                                border:1.5px solid {{ $editorSekme === $sk ? 'rgb(15 118 110)' : 'rgb(107 114 128 / .3)' }};
                                background:{{ $editorSekme === $sk ? 'rgb(15 118 110)' : 'transparent' }};
                                color:{{ $editorSekme === $sk ? '#fff' : 'inherit' }}">
                            {{ $sAd }}
                        </button>
                    @endforeach
                </div>

                <div style="display:flex;gap:.4rem;flex-wrap:wrap;align-items:center">
                    <x-filament::button size="xs" color="success" icon="heroicon-o-check" wire:click="ramsKaydet">Kaydet</x-filament::button>
                    @if ($duzenlenenSablonId)
                        <x-filament::button size="xs" color="danger" outlined wire:click="pdf({{ $duzenlenenSablonId }}, '{{ $form['belge_turu'] ?? $belgeTuru }}')">PDF</x-filament::button>
                        <x-filament::button size="xs" color="info" outlined wire:click="word({{ $duzenlenenSablonId }}, '{{ $form['belge_turu'] ?? $belgeTuru }}')">Word</x-filament::button>
                        <x-filament::button size="xs" color="success" outlined wire:click="excel({{ $duzenlenenSablonId }}, '{{ $form['belge_turu'] ?? $belgeTuru }}')">Excel</x-filament::button>
                    @endif
                    <x-filament::button size="xs" color="gray" outlined wire:click="editorKapat">✕ Kapat</x-filament::button>
                </div>
            </div>

            @if ($this->editorYuksekKalintiSayisi > 0)
                <div style="margin-bottom:.85rem;padding:.55rem .8rem;border-radius:.5rem;border:1.5px solid #dc2626;background:rgb(220 38 38 / .08);color:#991b1b;font-size:.79rem;font-weight:700">
                    ⛔ DİKKAT: {{ $this->editorYuksekKalintiSayisi }} iş adımında kalıntı risk hâlâ YÜKSEK (≥15)! Yüksek risk varken işe başlanmaz — ek kontrol tedbiri ekleyip kalıntı riski düşürün.
                </div>
            @endif

            {{-- SEKME 1: İŞ KÜNYESİ --}}
            @if ($editorSekme === 'is')
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.75rem">
                    <div style="grid-column:span 2">
                        <label style="{{ $lbl }}">İşin / Analizin Adı *</label>
                        <input type="text" wire:model="form.baslik" placeholder="Örn: İskelede Cephe Boyama Çalışması" style="{{ $inp }}">
                    </div>
                    <div>
                        <label style="{{ $lbl }}">Yapılacağı Yer</label>
                        <input type="text" wire:model="form.yer" placeholder="Örn: B Blok Dış Cephe" style="{{ $inp }}">
                    </div>
                    <div>
                        <label style="{{ $lbl }}">İş Sorumlusu</label>
                        <input type="text" wire:model="form.sorumlu" placeholder="Şantiye Şefi / Bakım Amiri" style="{{ $inp }}">
                    </div>
                    <div>
                        <label style="{{ $lbl }}">Ekip Kaç Kişi?</label>
                        <input type="text" wire:model="form.ekip_sayisi" placeholder="Örn: 4" style="{{ $inp }}">
                    </div>
                    <div>
                        <label style="{{ $lbl }}">Doküman Ref</label>
                        <input type="text" wire:model="form.dokuman_ref" placeholder="RAMS-2026-01" style="{{ $inp }}">
                    </div>
                    <div>
                        <label style="{{ $lbl }}">Revizyon</label>
                        <input type="text" wire:model="form.revizyon" placeholder="00" style="{{ $inp }}">
                    </div>
                    <div>
                        <label style="{{ $lbl }}">Belge Tarihi</label>
                        <input type="text" wire:model="form.belge_tarihi" placeholder="{{ now()->format('d.m.Y') }}" style="{{ $inp }}">
                    </div>
                    <div style="grid-column:1 / -1">
                        <label style="{{ $lbl }}">Kapsam / İş Özeti</label>
                        <textarea wire:model="form.kapsam" rows="2" placeholder="İşin kapsamını, uygulanacağı alanı ve sınırlarını kısaca belirtin…" style="{{ $inp }}"></textarea>
                    </div>
                </div>

            {{-- SEKME 2: İŞ ADIMLARI + 5×5 TEHLİKE ANALİZİ --}}
            @elseif ($editorSekme === 'adimlar')
                <div style="display:flex;flex-direction:column;gap:.85rem">
                    @foreach ($form['adimlar'] ?? [] as $idx => $a)
                        @php
                            $basR = \App\Support\JsaRamsMotoru::riskHesapla((int) ($a['bas_o'] ?? 0) ?: null, (int) ($a['bas_s'] ?? 0) ?: null);
                            $kalR = \App\Support\JsaRamsMotoru::riskHesapla((int) ($a['kal_o'] ?? 0) ?: null, (int) ($a['kal_s'] ?? 0) ?: null);
                        @endphp
                        <div style="border:1px solid {{ $kalR['baslanamaz'] ? '#dc2626' : 'rgb(107 114 128 / .28)' }};border-radius:.65rem;padding:.8rem .9rem;background:rgb(107 114 128 / .02)">
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.6rem">
                                <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                                    <span style="font-size:.76rem;font-weight:800;padding:.15rem .5rem;border-radius:.35rem;background:rgb(15 118 110);color:#fff">Adım {{ $idx + 1 }}</span>
                                    @if ($basR['skor'])
                                        <span style="font-size:.71rem;font-weight:800;padding:.12rem .45rem;border-radius:.32rem;background:{{ $basR['renk'] }};color:#fff">Önce: {{ $basR['etiket'] }}</span>
                                    @endif
                                    @if ($kalR['skor'])
                                        <span style="font-size:.71rem;font-weight:800;padding:.12rem .45rem;border-radius:.32rem;background:{{ $kalR['renk'] }};color:#fff">Sonra: {{ $kalR['etiket'] }}</span>
                                    @endif
                                </div>
                                <div style="display:flex;gap:.3rem">
                                    <button type="button" wire:click="adimTasi({{ $idx }}, -1)" title="Yukarı taşı" style="font-size:.73rem;padding:.2rem .45rem;border-radius:.35rem;border:1px solid rgb(107 114 128 / .3);background:transparent;cursor:pointer">↑</button>
                                    <button type="button" wire:click="adimTasi({{ $idx }}, 1)" title="Aşağı taşı" style="font-size:.73rem;padding:.2rem .45rem;border-radius:.35rem;border:1px solid rgb(107 114 128 / .3);background:transparent;cursor:pointer">↓</button>
                                    <button type="button" wire:click="adimSil({{ $idx }})" title="Adımı sil" style="font-size:.73rem;padding:.2rem .45rem;border-radius:.35rem;border:1px solid rgb(220 38 38 / .4);color:#b91c1c;background:transparent;cursor:pointer">✕ Sil</button>
                                </div>
                            </div>

                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:.6rem">
                                <div>
                                    <label style="{{ $lbl }}">Adımın Adı *</label>
                                    <input type="text" wire:model="form.adimlar.{{ $idx }}.is_adimi" placeholder="Örn: İskeleye çıkış ve güvenlik kontrolü" style="{{ $inp }};font-weight:700">
                                </div>
                                <div>
                                    <label style="{{ $lbl }}">Sorumlu</label>
                                    <input type="text" wire:model="form.adimlar.{{ $idx }}.sorumlu" placeholder="Formen / Operatör / İGU" style="{{ $inp }}">
                                </div>
                                <div style="grid-column:1 / -1">
                                    <label style="{{ $lbl }}">Nasıl Yapılır? (İş Yapım Metodu)</label>
                                    <textarea wire:model="form.adimlar.{{ $idx }}.nasil_yapilir" rows="2" placeholder="Adımın sahada sırasıyla nasıl uygulanacağını yazın…" style="{{ $inp }}"></textarea>
                                </div>
                                <div>
                                    <label style="{{ $lbl }}">Olası Tehlikeler</label>
                                    <textarea wire:model="form.adimlar.{{ $idx }}.tehlikeler" rows="2" style="{{ $inp }}"></textarea>
                                </div>
                                <div>
                                    <label style="{{ $lbl }}">Olası Sonuçlar / Zarar</label>
                                    <textarea wire:model="form.adimlar.{{ $idx }}.sonuclar" rows="2" style="{{ $inp }}"></textarea>
                                </div>
                                <div style="grid-column:1 / -1">
                                    <label style="{{ $lbl }}">Alınacak Kontrol Tedbirleri / Güvenlik Kuralı</label>
                                    <textarea wire:model="form.adimlar.{{ $idx }}.kontrol_tedbirleri" rows="2" style="{{ $inp }}"></textarea>
                                </div>
                            </div>

                            {{-- 5×5 ÖNLEM ÖNCESİ VE KALINTI RİSK SEÇİCİ --}}
                            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:.5rem;margin-top:.55rem;padding-top:.55rem;border-top:1px dashed rgb(107 114 128 / .25)">
                                <div>
                                    <label style="{{ $lbl }}">Önce · Olasılık (1–5)</label>
                                    <select wire:model.live="form.adimlar.{{ $idx }}.bas_o" style="{{ $inp }}">
                                        @foreach (\App\Support\JsaRamsMotoru::OLASILIK_OLCEGI as $v => $t) <option value="{{ $v }}">{{ $t }}</option> @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label style="{{ $lbl }}">Önce · Şiddet (1–5)</label>
                                    <select wire:model.live="form.adimlar.{{ $idx }}.bas_s" style="{{ $inp }}">
                                        @foreach (\App\Support\JsaRamsMotoru::SIDDET_OLCEGI as $v => $t) <option value="{{ $v }}">{{ $t }}</option> @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label style="{{ $lbl }}">Sonra · Olasılık (1–5)</label>
                                    <select wire:model.live="form.adimlar.{{ $idx }}.kal_o" style="{{ $inp }}">
                                        @foreach (\App\Support\JsaRamsMotoru::OLASILIK_OLCEGI as $v => $t) <option value="{{ $v }}">{{ $t }}</option> @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label style="{{ $lbl }}">Sonra · Şiddet (1–5)</label>
                                    <select wire:model.live="form.adimlar.{{ $idx }}.kal_s" style="{{ $inp }}">
                                        @foreach (\App\Support\JsaRamsMotoru::SIDDET_OLCEGI as $v => $t) <option value="{{ $v }}">{{ $t }}</option> @endforeach
                                    </select>
                                </div>
                            </div>

                            {{-- 10 HIZLI TEHLİKE ÇİPİ --}}
                            <div style="margin-top:.55rem;display:flex;gap:.28rem;flex-wrap:wrap;align-items:center">
                                <span style="font-size:.7rem;font-weight:700;color:rgb(107 114 128)">Hızlı tehlike ekle:</span>
                                @foreach (\App\Support\JsaRamsMotoru::HIZLI_TEHLIKELER as $cIdx => $chip)
                                    <button type="button" wire:click="hizliTehlikeEkle({{ $idx }}, {{ $cIdx }})"
                                        style="font-size:.69rem;padding:.12rem .42rem;border-radius:999px;border:1px dashed rgb(107 114 128 / .45);background:transparent;cursor:pointer;color:inherit">
                                        + {{ $chip['tehlike'] }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                <div style="margin-top:.75rem">
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-plus" wire:click="adimEkle">+ Yeni İş Adımı Ekle</x-filament::button>
                </div>

            {{-- SEKME 3: 13 KKD CANLI SİLÜETİ + 6 İŞ İZNİ + EKİPMAN & ACİL DURUM --}}
            @elseif ($editorSekme === 'donanim')
                <div style="display:grid;grid-template-columns:210px 1fr;gap:1.1rem;align-items:start">
                    <div style="text-align:center">
                        {!! $this->kkdCalisanSvg !!}
                        <div style="font-size:.71rem;color:rgb(107 114 128);margin-top:.35rem">Donanımı seçin, çalışanın üzerinde anlık görün</div>
                    </div>

                    <div style="display:flex;flex-direction:column;gap:.9rem">
                        <div>
                            <label style="{{ $lbl }}">Koruyucu Donanım (13 KKD)</label>
                            <div style="display:flex;gap:.38rem;flex-wrap:wrap">
                                @foreach (\App\Support\JsaRamsMotoru::KKD_LISTESI as $kKod => $kAd)
                                    @php $sec = in_array($kKod, $form['kkd'] ?? [], true); @endphp
                                    <button type="button" wire:click="kkdToggle('{{ $kKod }}')"
                                        style="font-size:.75rem;font-weight:700;padding:.3rem .62rem;border-radius:.45rem;cursor:pointer;
                                            border:1.5px solid {{ $sec ? '#0f766e' : 'rgb(107 114 128 / .32)' }};
                                            background:{{ $sec ? '#0f766e' : 'transparent' }};
                                            color:{{ $sec ? '#fff' : 'inherit' }}">
                                        {{ $sec ? '✓ ' : '' }}{{ $kAd }}
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        <div>
                            <label style="{{ $lbl }}">Gerekli İş İzinleri (6 Yüksek Riskli İzin)</label>
                            <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                                @foreach (\App\Support\JsaRamsMotoru::IZIN_LISTESI as $iKod => $iBilgi)
                                    @php $sec = in_array($iKod, $form['izinler'] ?? [], true); @endphp
                                    <button type="button" wire:click="izinToggle('{{ $iKod }}')"
                                        style="font-size:.75rem;font-weight:700;padding:.3rem .62rem;border-radius:.45rem;cursor:pointer;
                                            border:1.5px solid {{ $sec ? '#b91c1c' : 'rgb(107 114 128 / .32)' }};
                                            background:{{ $sec ? 'rgb(220 38 38 / .12)' : 'transparent' }};
                                            color:{{ $sec ? '#b91c1c' : 'inherit' }}">
                                        {{ $sec ? '✓ ' : '' }}{{ $iBilgi['ad'] }}
                                    </button>
                                @endforeach
                            </div>
                            @if ($this->firma && ! empty($form['izinler']))
                                <div style="display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.45rem">
                                    @foreach ($form['izinler'] as $iKod)
                                        @if (isset(\App\Support\JsaRamsMotoru::IZIN_LISTESI[$iKod]))
                                            <a href="{{ \App\Filament\Pages\IsIzinFormu::getUrl(['firma' => $this->firma->id, 'tur' => \App\Support\JsaRamsMotoru::IZIN_LISTESI[$iKod]['izin_turu']]) }}"
                                                style="font-size:.72rem;font-weight:700;color:rgb(15 118 110);text-decoration:underline">
                                                ↗ {{ \App\Support\JsaRamsMotoru::IZIN_LISTESI[$iKod]['ad'] }} Formunu Aç
                                            </a>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div>
                            <label style="{{ $lbl }}">Kullanılacak Ekipman ve Malzeme</label>
                            <textarea wire:model="form.ekipman" rows="2" placeholder="İskele, LOTO kilit seti, 4-gaz dedektörü, yangın tüpü…" style="{{ $inp }}"></textarea>
                        </div>

                        <div>
                            <label style="{{ $lbl }}">Acil Durumda Ne Yapılacak?</label>
                            <textarea wire:model="form.acil_durum" rows="2" placeholder="Kaza, yangın, düşme veya gaz alarmı anında izlenecek adımlar…" style="{{ $inp }};border-color:rgb(220 38 38 / .4)"></textarea>
                        </div>
                    </div>
                </div>

            {{-- SEKME 4: TEBLİĞ EKİBİ, NOTLAR VE BELGE TÜRÜ --}}
            @elseif ($editorSekme === 'belge')
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.9rem">
                    <div>
                        <label style="{{ $lbl }}">Varsayılan Belge Türü</label>
                        <select wire:model.live="form.belge_turu" style="{{ $inp }}">
                            @foreach (\App\Support\JsaRamsMotoru::BELGE_TURLERI as $mKod => $mAd)
                                <option value="{{ $mKod }}">{{ $mAd }}</option>
                            @endforeach
                        </select>

                        <div style="margin-top:.8rem">
                            <label style="{{ $lbl }}">Notlar ve Ek Gereksinimler (her satıra bir madde)</label>
                            <textarea wire:model="form.notlar_metin" rows="5" style="{{ $inp }}"></textarea>
                        </div>
                    </div>

                    <div>
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.4rem;margin-bottom:.25rem">
                            <label style="{{ $lbl }};margin-bottom:0">Bilgilendirilecek Ekip ("Okudum, Anladım" Tebliğ Listesi)</label>
                            @if ($this->firmaCalisanlari->isNotEmpty())
                                <button type="button" wire:click="tumFirmaCalisanlariniEkibeEkle"
                                    style="font-size:.71rem;font-weight:700;padding:.18rem .48rem;border-radius:.38rem;border:1px solid rgb(15 118 110 / .5);background:rgb(15 118 110 / .09);color:rgb(15 118 110);cursor:pointer">
                                    + Tüm Firma Çalışanlarını Ekle ({{ $this->firmaCalisanlari->count() }})
                                </button>
                            @endif
                        </div>
                        <textarea wire:model="form.ekip_uyeleri_metin" rows="6" placeholder="Her satıra bir çalışan adı soyadı yazın (boş bırakılırsa çıktıda 4 boş imza satırı çıkar)…" style="{{ $inp }}"></textarea>

                        @if ($this->firmaCalisanlari->isNotEmpty())
                            <div style="display:flex;gap:.28rem;flex-wrap:wrap;margin-top:.4rem;max-height:110px;overflow-y:auto">
                                @foreach ($this->firmaCalisanlari->take(20) as $cal)
                                    <button type="button" wire:click="firmaCalisaniniEkibeEkle(@js($cal->ad_soyad . ($cal->gorev ? ' (' . $cal->gorev . ')' : '')))"
                                        style="font-size:.7rem;padding:.12rem .42rem;border-radius:999px;border:1px dashed rgb(107 114 128 / .45);background:transparent;cursor:pointer;color:inherit">
                                        + {{ $cal->ad_soyad }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </x-filament::section>
    @endif

    {{-- RİSK ANALİZİNDEN BESLENEN YÜKSEK RİSKLİ İŞLER --}}
    @if ($this->firma)
        <x-filament::section icon="heroicon-o-fire" icon-color="danger">
            <x-slot name="heading">Risk Analizinden Gelen Yüksek Riskli İşler</x-slot>
            <x-slot name="description">{{ $this->firma->unvan }} firmasının en güncel risk değerlendirmesindeki sıcak iş, kapalı alan, yüksekte çalışma gibi izin gerektiren işler. Kartlardan tek tıkla iş izni formu veya talimat hazırlayın.</x-slot>

            @forelse ($this->yuksekRiskliIsler as $is)
                @if ($loop->first)<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:.7rem">@endif
                    @php $renk = \App\Support\RiskSkorlama::panoRengi('fine_kinney', $is['en_yuksek'])['renk']; @endphp
                    <div style="border:1px solid var(--mt-kenar, #e2e8f0);border-left:4px solid {{ $renk }};border-radius:.9rem;padding:.8rem .95rem;background:var(--mt-yuzey, #fff);display:flex;flex-direction:column;gap:.45rem">
                        <div style="font-weight:700;font-size:.9rem">{{ $is['ad'] }}</div>
                        <div style="font-size:.75rem;color:var(--mt-metin-soluk, #64748b)">{{ $is['adet'] }} risk maddesi · en yüksek puan <strong style="color:{{ $renk }}">{{ number_format($is['en_yuksek'], 0, ',', '.') }}</strong></div>
                        <div style="font-size:.75rem;color:var(--mt-metin-soluk, #64748b)">{{ \Illuminate\Support\Str::limit($is['ornek'], 80) }}</div>
                        <div style="display:flex;gap:.4rem;flex-wrap:wrap;margin-top:auto">
                            <x-filament::button size="xs" icon="heroicon-o-document-check" tag="a" :href="\App\Filament\Pages\IsIzinFormu::getUrl(['firma' => $this->firma->id, 'tur' => $is['tur']])">İş İzni Formu</x-filament::button>
                            <x-filament::button size="xs" color="gray" icon="heroicon-o-clipboard-document-list" tag="a" :href="\App\Filament\Pages\TalimatOlustur::getUrl(['firma' => $this->firma->id])">Talimat Hazırla</x-filament::button>
                        </div>
                    </div>
                @if ($loop->last)</div>@endif
            @empty
                <div style="font-size:.82rem;color:var(--mt-metin-soluk, #64748b)">Bu firmanın risk değerlendirmesinde izin gerektiren iş (sıcak iş, kapalı alan, yüksekte çalışma…) tespit edilmedi ya da henüz değerlendirme yok.</div>
            @endforelse
        </x-filament::section>
    @endif

    {{-- KÜTÜPHANE --}}
    <x-filament::section icon="heroicon-o-clipboard-document-list" icon-color="primary">
        <x-slot name="heading">JSA / RAMS Kütüphanem ({{ $this->sablonlar->count() }})</x-slot>

        <input type="text" wire:model.live.debounce.400ms="arama" placeholder="Başlıkta ara (örn: iskele, kaynak, duvar örme)…"
            style="width:100%;max-width:24rem;padding:.5rem .7rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem;margin-bottom:1rem">

        {{-- TOPLU SEÇİM ÇUBUĞU --}}
        @if (count($secili) > 0)
            <div style="display:flex;align-items:center;gap:.55rem;flex-wrap:wrap;padding:.6rem .85rem;margin-bottom:.9rem;border:1px solid {{ $mor }};border-radius:.5rem;background:rgb(37 99 235 / .07)">
                <span style="font-weight:700;font-size:.82rem">{{ count($secili) }} JSA seçili</span>
                <x-filament::button size="xs" color="danger" icon="heroicon-o-document-arrow-down" wire:click="topluPdf" wire:loading.attr="disabled">
                    Seçilenleri PDF (tek belge)
                </x-filament::button>
                <x-filament::button size="xs" color="info" icon="heroicon-o-document-text" wire:click="topluWord" wire:loading.attr="disabled">
                    Seçilenleri Word
                </x-filament::button>
                <x-filament::button size="xs" color="gray" wire:click="tumunuSec">Tümünü Seç</x-filament::button>
                <x-filament::button size="xs" color="gray" wire:click="secimiTemizle">Temizle</x-filament::button>
                @unless ($this->firma)
                    <span style="font-size:.75rem;color:rgb(185 28 28)">Firma seçilmedi — çıktı firmasız (genel) gelir</span>
                @endunless
            </div>
        @endif

        @forelse ($this->sablonlar as $s)
            <div style="border:1px solid {{ in_array((string) $s->id, $secili, true) ? $mor : 'rgb(107 114 128 / .25)' }};border-radius:.6rem;padding:.85rem 1rem;margin-bottom:.6rem">
                <div style="display:flex;justify-content:space-between;gap:1rem;align-items:start;flex-wrap:wrap">
                    <div style="flex:1;min-width:220px;display:flex;gap:.65rem;align-items:start">
                        <input type="checkbox" wire:model.live="secili" value="{{ $s->id }}" title="Toplu çıktı için işaretle"
                            style="width:1.05rem;height:1.05rem;margin-top:.15rem;flex-shrink:0;cursor:pointer">
                        <div style="flex:1">
                            <div style="font-weight:700;font-size:.9rem;display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                                <span>{{ $s->baslik }}</span>
                                @if ($s->ramsVarMi())
                                    <span style="font-size:.66rem;font-weight:800;padding:.08rem .42rem;border-radius:999px;background:rgb(15 118 110 / .14);color:rgb(15 118 110)">RAMS + JSA</span>
                                @endif
                                @if (in_array((int) $s->id, $this->onerilenSablonIdleri, true))
                                    <span style="font-size:.68rem;font-weight:700;padding:.1rem .45rem;border-radius:999px;background:var(--mt-uyari-zemin, #fef3c7);color:var(--mt-uyari-koyu, #92400e);border:1px solid var(--mt-uyari-parlak, #f59e0b)">★ Bu Firma İçin Önerilen JSA</span>
                                @endif
                            </div>
                            <div style="font-size:.75rem;color:rgb(107 114 128);margin-top:.2rem">
                                {{ count($s->adimlar ?? []) }} iş adımı
                                @if ($s->dokuman_ref) &nbsp;•&nbsp; Ref: {{ $s->dokuman_ref }} @endif
                                @if ($s->revizyon) &nbsp;•&nbsp; Rev: {{ $s->revizyon }} @endif
                                @if ($s->belge_tarihi) &nbsp;•&nbsp; {{ $s->belge_tarihi }} @endif
                            </div>
                            @php
                                $seviyeler = collect($s->adimlar ?? [])->pluck('baslangic_risk')->filter()->countBy();
                            @endphp
                            @if ($seviyeler->isNotEmpty())
                                <div style="display:flex;gap:.3rem;flex-wrap:wrap;margin-top:.4rem">
                                    @foreach ($seviyeler as $seviye => $adet)
                                        <span style="display:inline-block;color:#fff;padding:1px 6px;border-radius:3px;font-size:.75rem;background:{{ $riskRozet($seviye) }}">{{ $seviye }}: {{ $adet }}</span>
                                    @endforeach
                                </div>
                            @endif

                            <div style="display:flex;gap:.3rem;flex-wrap:wrap;margin-top:.45rem;align-items:center">
                                <span style="font-size:.75rem;color:rgb(107 114 128);font-weight:700">FİRMALAR:</span>
                                @forelse ($s->firmalar as $f)
                                    <span style="display:inline-block;padding:1px 7px;border-radius:9999px;font-size:.75rem;border:1px solid {{ $mor }};color:{{ $mor }}">{{ $f->unvan }}</span>
                                @empty
                                    <span class="mehse-soluk">— hiçbir firmaya eklenmedi —</span>
                                @endforelse
                            </div>
                        </div>
                    </div>
                    <div style="display:flex;gap:.35rem;flex-wrap:wrap;align-items:center">
                        <x-filament::button size="xs" color="success" icon="heroicon-o-pencil" wire:click="sablonDuzenle({{ $s->id }})">Düzenle</x-filament::button>
                        <x-filament::button size="xs" color="danger" icon="heroicon-o-document-arrow-down" wire:click="pdf({{ $s->id }})">PDF</x-filament::button>
                        <x-filament::button size="xs" color="info" icon="heroicon-o-document-text" wire:click="word({{ $s->id }})">Word</x-filament::button>
                        <x-filament::button size="xs" color="success" outlined icon="heroicon-o-table-cells" wire:click="excel({{ $s->id }})">Excel</x-filament::button>
                        <x-filament::button size="xs" color="primary" icon="heroicon-o-building-office-2" wire:click="mountAction('firmalaraEkle', { id: {{ $s->id }} })">Firmalara Ekle</x-filament::button>
                        <x-filament::button size="xs" color="gray" icon="heroicon-o-pencil-square" wire:click="mountAction('kunyeDuzenle', { id: {{ $s->id }} })">Künye</x-filament::button>
                        <x-filament::button size="xs" color="gray" wire:click="sil({{ $s->id }})" wire:confirm="Bu JSA kütüphaneden silinsin mi?">Sil</x-filament::button>
                    </div>
                </div>
            </div>
        @empty
            <p style="font-size:.85rem;color:rgb(107 114 128)">
                Kütüphane boş. Yukarıdan <strong>“+ Yeni İş Yapım Metodu / JSA”</strong> başlatın, 10 hazır şablondan seçin veya
                <strong>“Excel’den Yükle”</strong> ile mevcut JSA’larınızı ekleyin.
            </p>
        @endforelse

        {{ $this->kunyeDuzenleAction }}
        {{ $this->firmalaraEkleAction }}
    </x-filament::section>
</x-filament-panels::page>
