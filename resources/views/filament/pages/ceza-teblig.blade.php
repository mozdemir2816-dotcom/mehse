@php
    $kirmizi = 'var(--mt-tehlike-parlak, rgb(239 68 68))';
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Çalışana yönelik ceza/ihtar tutanağını ve işverene idari para cezası bilgilendirme
        tebliğini — resmi PDF çıktısı ile — hazırlayın.
    </p>

    {{-- FİRMA (paylaşılan) --}}
    <div style="{{ $kutu }}">
        <label class="mehse-etiket">Firma Seçin <span class="mehse-hata">*</span></label>
        <select wire:model.live="firmaId"
            class="mehse-girdi">
            <option value="">— Firma seçin —</option>
            @foreach ($this->firmalar as $id => $ad)
                <option value="{{ $id }}">{{ $ad }}</option>
            @endforeach
        </select>
    </div>

    {{-- SEKME SEÇİCİ --}}
    <div style="display:flex;gap:.5rem;border-bottom:1px solid rgb(107 114 128 / .25);padding-bottom:.5rem">
        @foreach (['tutanak' => 'Ceza ve Tebliğ Tutanağı', 'ipc' => 'İşverene İPC Tebliği'] as $anahtar => $etiket)
            @php $secili = $aktifSekme === $anahtar; @endphp
            <button type="button" wire:click="$set('aktifSekme', '{{ $anahtar }}')"
                style="padding:.5rem 1rem;border-radius:.5rem .5rem 0 0;cursor:pointer;font-size:.85rem;font-weight:600;
                    border:1px solid {{ $secili ? $kirmizi : 'transparent' }};border-bottom:none;
                    background:{{ $secili ? 'rgb(239 68 68 / .08)' : 'transparent' }};
                    color:{{ $secili ? $kirmizi : 'inherit' }}">
                {{ $etiket }}
            </button>
        @endforeach
    </div>

    @if ($aktifSekme === 'tutanak')

    {{-- 1. FİRMA & ÇALIŞAN --}}
    <x-filament::section icon="heroicon-o-scale" icon-color="danger">
        <x-slot name="heading">1. Çalışan Bilgileri</x-slot>

        <div style="margin-bottom:1rem;max-width:260px">
            <label class="mehse-etiket">Tutanak Tarihi</label>
            <input type="date" wire:model="tutanakTarihi"
                class="mehse-girdi">
        </div>

        @if ($this->firma)
            @if ($this->calisanlar->isNotEmpty())
                <div style="margin-bottom:.75rem">
                    <label class="mehse-etiket">Hızlı Çalışan Seç</label>
                    <select wire:model.live="calisanHizliSecId"
                        class="mehse-girdi">
                        <option value="">— Çalışan yok (elle girin) —</option>
                        @foreach ($this->calisanlar as $c)
                            <option value="{{ $c->id }}">{{ $c->ad_soyad }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem">
                <div>
                    <label class="mehse-etiket">Adı Soyadı <span class="mehse-hata">*</span></label>
                    <input type="text" wire:model="calisanAdSoyad"
                        class="mehse-girdi-kompakt mehse-tam">
                </div>
                <div>
                    <label class="mehse-etiket">T.C. Kimlik No</label>
                    <input type="text" wire:model="calisanTc"
                        class="mehse-girdi-kompakt mehse-tam">
                </div>
                <div>
                    <label class="mehse-etiket">Görevi</label>
                    <input type="text" wire:model="calisanGorev"
                        class="mehse-girdi-kompakt mehse-tam">
                </div>
                <div>
                    <label class="mehse-etiket">Bölümü</label>
                    <input type="text" wire:model="calisanBolum"
                        class="mehse-girdi-kompakt mehse-tam">
                </div>
                <div>
                    <label class="mehse-etiket">İşe Giriş Tarihi</label>
                    <input type="date" wire:model="iseGirisTarihi"
                        class="mehse-girdi-kompakt mehse-tam">
                </div>
            </div>

            <div style="margin-top:.75rem">
                <label class="mehse-etiket">İstihdam Şekli</label>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:.5rem;margin-top:.3rem">
                    @foreach (['kadrolu' => 'Kadrolu Çalışan', 'alt_isveren' => 'Alt İşveren (Taşeron) Çalışan', 'gecici_gorevli' => 'Geçici Görevli Çalışan'] as $anahtar => $etiket)
                        @php $secili = $istihdamSekli === $anahtar; @endphp
                        <button type="button" wire:click="$set('istihdamSekli', '{{ $anahtar }}')"
                            style="padding:.5rem;border-radius:.4rem;cursor:pointer;font-size:.78rem;text-align:center;
                                border:1px solid {{ $secili ? $kirmizi : 'rgb(107 114 128 / .3)' }};
                                background:{{ $secili ? 'rgb(239 68 68 / .08)' : 'transparent' }}">
                            {{ $etiket }}
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
    </x-filament::section>

    @if ($this->firma)
        {{-- 2. OLAY BİLGİLERİ --}}
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger">
            <x-slot name="heading">2. Olay Bilgileri</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:1rem">
                <div>
                    <label class="mehse-etiket">Olay Tarihi</label>
                    <input type="date" wire:model="olayTarihi"
                        class="mehse-girdi-kompakt mehse-tam">
                </div>
                <div>
                    <label class="mehse-etiket">Olay Saati</label>
                    <input type="time" wire:model="olaySaati"
                        class="mehse-girdi-kompakt mehse-tam">
                </div>
                <div>
                    <label class="mehse-etiket">Olay Yeri</label>
                    <input type="text" wire:model="olayYeri" placeholder="Örn: Üretim sahası"
                        class="mehse-girdi-kompakt mehse-tam">
                </div>
            </div>
            <div style="margin-top:.75rem">
                <label class="mehse-etiket">Olay Açıklaması</label>
                <textarea wire:model="olayAciklamasi" rows="2" placeholder="Olayın gelişimi, yapılan uyarılar ve çalışanın davranışı..."
                    style="width:100%;margin-top:.2rem;padding:.5rem .7rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-family:inherit;font-size:.82rem"></textarea>
            </div>

            <div style="margin-top:.75rem">
                <label class="mehse-etiket">Tanıklar</label>
                <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:.5rem;margin-top:.3rem;margin-bottom:.5rem">
                    <input type="text" wire:model="yeniTanikAd" placeholder="Adı Soyadı"
                        class="mehse-girdi-kompakt">
                    <input type="text" wire:model="yeniTanikGorev" placeholder="Görevi (örn. Vardiya Amiri)"
                        class="mehse-girdi-kompakt">
                    <x-filament::button size="sm" wire:click="tanikEkle">+ Ekle</x-filament::button>
                </div>
                @foreach ($taniklar as $i => $tk)
                    <div style="display:flex;justify-content:space-between;font-size:.8rem;padding:.2rem .4rem">
                        <span>{{ $tk['ad_soyad'] }} — {{ $tk['gorev'] ?: '—' }}</span>
                        <button type="button" wire:click="tanikSil({{ $i }})" class="mehse-sil-dugme">✕</button>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        {{-- 3. İHLAL EDİLEN KURALLAR --}}
        <x-filament::section icon="heroicon-o-x-circle" icon-color="danger">
            <x-slot name="heading">3. İhlal Edilen Kurallar ({{ count($ihlaller) }} seçili)</x-slot>
            <x-slot name="description">Katalogdan seçin; listede olmayan durumlar için serbest madde ekleyin</x-slot>

            @foreach ($this->ihlalKatalogu as $kategori => $maddeler)
                <div style="margin-bottom:.6rem">
                    <div style="font-weight:700;font-size:.78rem;color:{{ $kirmizi }};margin-bottom:.3rem;text-transform:uppercase">{{ $kategori }}</div>
                    <div style="display:flex;flex-direction:column;gap:.3rem">
                        @foreach ($maddeler as $m)
                            @php $secili = $this->ihlalSeciliMi($m['madde']); @endphp
                            <button type="button" wire:click="ihlalToggle('{{ addslashes($m['madde']) }}', '{{ addslashes($m['dayanak']) }}')"
                                style="text-align:left;padding:.4rem .6rem;border-radius:.4rem;cursor:pointer;font-size:.8rem;
                                    border:1px solid {{ $secili ? $kirmizi : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $secili ? 'rgb(239 68 68 / .08)' : 'transparent' }}">
                                {{ $secili ? '☑' : '☐' }} {{ $m['madde'] }}
                                <div class="mehse-soluk">{{ $m['dayanak'] }}</div>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <div style="{{ $kutu }};margin-top:.5rem">
                <div style="font-weight:600;font-size:.8rem;margin-bottom:.4rem">Serbest Madde Ekle</div>
                <textarea wire:model="serbestIhlalMetni" rows="2" placeholder="İhlal açıklaması (tutanağa yazılacak cümle)"
                    style="width:100%;padding:.5rem .7rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-family:inherit;font-size:.82rem;margin-bottom:.4rem"></textarea>
                <div style="display:grid;grid-template-columns:1fr auto;gap:.5rem">
                    <input type="text" wire:model="serbestIhlalDayanak" placeholder="Yasal dayanak (boşsa: işyeri iç yönetmeliği)"
                        class="mehse-girdi-kompakt">
                    <x-filament::button size="sm" wire:click="serbestIhlalEkle">+ Ekle</x-filament::button>
                </div>
            </div>

            @if ($ihlaller)
                <table style="width:100%;border-collapse:collapse;font-size:.8rem;margin-top:.75rem">
                    @foreach ($ihlaller as $i => $ih)
                        <tr>
                            <td style="padding:.25rem .5rem">{{ $ih['madde'] }}</td>
                            <td style="padding:.25rem .5rem;text-align:right">
                                <button type="button" wire:click="ihlalSil({{ $i }})" class="mehse-sil-dugme">✕</button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            @endif
        </x-filament::section>

        {{-- 4. YAPTIRIM --}}
        <x-filament::section icon="heroicon-o-shield-exclamation" icon-color="danger">
            <x-slot name="heading">4. Uygulanan Yaptırım</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.5rem">
                @foreach ($this->yaptirimlar as $anahtar => $y)
                    @php $secili = $yaptirim === $anahtar; @endphp
                    <button type="button" wire:click="$set('yaptirim', '{{ $anahtar }}')"
                        style="text-align:left;padding:.6rem;border-radius:.5rem;cursor:pointer;font-size:.82rem;
                            border:2px solid {{ $secili ? $kirmizi : 'rgb(107 114 128 / .3)' }};
                            background:{{ $secili ? 'rgb(239 68 68 / .08)' : 'transparent' }}">
                        <div style="font-weight:700">{{ $y['ad'] }}</div>
                        <div class="mehse-soluk">{{ $y['aciklama'] }}</div>
                    </button>
                @endforeach
            </div>
        </x-filament::section>

        {{-- 5. TEBLİĞ / TEBELLÜĞ --}}
        <x-filament::section icon="heroicon-o-calendar" icon-color="danger">
            <x-slot name="heading">5. Tebliğ / Tebellüğ</x-slot>
            <div class="mehse-izgara">
                <div>
                    <label class="mehse-etiket">Tebliğ Tarihi</label>
                    <input type="date" wire:model="tebligTarihi"
                        class="mehse-girdi-kompakt mehse-tam">
                </div>
                <div>
                    <label class="mehse-etiket">Çalışanın İmza Durumu</label>
                    <div style="display:flex;gap:.5rem;margin-top:.3rem">
                        @foreach (['imzaladi' => 'İmzaladı / Teslim Aldı', 'imtina_etti' => 'İmzadan İmtina Etti'] as $anahtar => $etiket)
                            @php $secili = $imzaDurumu === $anahtar; @endphp
                            <button type="button" wire:click="$set('imzaDurumu', '{{ $anahtar }}')"
                                style="flex:1;padding:.45rem;border-radius:.4rem;cursor:pointer;font-size:.78rem;
                                    border:1px solid {{ $secili ? $kirmizi : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $secili ? 'rgb(239 68 68 / .08)' : 'transparent' }}">
                                {{ $etiket }}
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            @if ($imzaDurumu !== 'imtina_etti')
                @include('filament.pages.partials.canli-imza', ['canliImza' => $canliImza])
            @endif
        </x-filament::section>

        {{-- 6. FOTOĞRAFLAR --}}
        <x-filament::section icon="heroicon-o-camera" icon-color="danger">
            <x-slot name="heading">6. Fotoğraflar ({{ count($yeniFotograflar) + count($sahaFotograflari) }})</x-slot>

            @if ($this->mevcutSahaFotograflari)
                <div style="margin-bottom:.85rem">
                    <div style="font-size:.78rem;font-weight:700;margin-bottom:.35rem">📸 Saha Bulgusu / Denetim Fotoğraflarından Seç ({{ count($sahaFotograflari) }} seçili)</div>
                    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                        @foreach ($this->mevcutSahaFotograflari as $sf)
                            @php $seciliFoto = in_array($sf['yol'], $sahaFotograflari, true); @endphp
                            <button type="button" wire:click="sahaFotoToggle('{{ addslashes($sf['yol']) }}')"
                                style="display:flex;align-items:center;gap:.4rem;padding:.3rem .55rem;border-radius:.45rem;cursor:pointer;font-size:.75rem;text-align:left;
                                    border:2px solid {{ $seciliFoto ? $kirmizi : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $seciliFoto ? 'rgb(239 68 68 / .08)' : 'transparent' }}">
                                <span>{{ $seciliFoto ? '☑' : '☐' }}</span>
                                <span>{{ $sf['etiket'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($yeniFotograflar)
                <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:.75rem">
                    @foreach ($yeniFotograflar as $i => $dosya)
                        <div style="position:relative">
                            <img alt="Yüklenen fotoğraf" src="{{ $dosya->temporaryUrl() }}" style="width:70px;height:70px;object-fit:cover;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3)">
                            <span style="position:absolute;bottom:2px;left:2px;background:rgb(0 0 0 / .65);color:#fff;border-radius:.25rem;padding:0 .3rem;font-size:.75rem;line-height:1.3">{{ $i + 1 }}</span>
                            <button type="button" wire:click="fotoSil({{ $i }})"
                                style="position:absolute;top:-6px;right:-6px;background:var(--mt-tehlike-parlak, #ef4444);color:#fff;border:none;border-radius:50%;width:18px;height:18px;font-size:.75rem;cursor:pointer;line-height:1">✕</button>
                        </div>
                    @endforeach
                </div>
            @endif

            <input type="file" wire:model="yeniFotograflar" multiple accept="image/*" style="font-size:.82rem">
            <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.3rem">
                Olay yerinin veya ihlalin fotoğraf kanıtı — PDF'in sonuna kanıt sayfası olarak eklenir.
            </p>
        </x-filament::section>

        {{-- 7. GEÇMİŞ TUTANAKLAR --}}
        @if ($this->gecmisTutanaklar->isNotEmpty())
            <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                <x-slot name="heading">Geçmiş Tutanaklar</x-slot>
                <table class="mehse-tablo">
                    @foreach ($this->gecmisTutanaklar as $t)
                        <tr>
                            <td style="padding:.3rem .5rem">{{ $t->tutanak_no }} — {{ $t->calisan_ad_soyad }}</td>
                            <td style="padding:.3rem .5rem;text-align:right;white-space:nowrap">
                                <x-filament::button size="xs" color="gray" wire:click="gecmisPdf({{ $t->id }})">PDF</x-filament::button>
                                <x-filament::button size="xs" color="danger" wire:click="gecmisSil({{ $t->id }})" wire:confirm="Bu tebliğ kaydı kalıcı olarak silinsin mi?">Sil</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </x-filament::section>
        @endif
    @else
        @include('filament.components.firma-sec-bos')
    @endif

    @endif{{-- /aktifSekme tutanak --}}

    @if ($aktifSekme === 'ipc')
        @if ($this->firma)
            {{-- 1. DENETİM BİLGİLERİ --}}
            <x-filament::section icon="heroicon-o-magnifying-glass" icon-color="warning">
                <x-slot name="heading">1. Denetim Bilgileri</x-slot>
                <div class="mehse-izgara">
                    <div>
                        <label class="mehse-etiket">Tebliğ Tarihi</label>
                        <input type="date" wire:model="tebligTarihiIpc"
                            class="mehse-girdi">
                    </div>
                    <div>
                        <label class="mehse-etiket">Denetim Tarihi</label>
                        <input type="date" wire:model="denetimTarihiIpc"
                            class="mehse-girdi">
                    </div>
                    <div>
                        <label class="mehse-etiket">Tespit Eden Kurum</label>
                        <input type="text" wire:model="tespitEdenKurum" placeholder="Örn: Çalışma ve Sosyal Güvenlik Bakanlığı"
                            class="mehse-girdi">
                    </div>
                    <div>
                        <label class="mehse-etiket">Müfettiş Adı</label>
                        <input type="text" wire:model="mufettisAdi"
                            class="mehse-girdi">
                    </div>
                </div>
            </x-filament::section>

            {{-- 2. İHLAL EDİLEN HÜKÜMLER --}}
            <x-filament::section icon="heroicon-o-x-circle" icon-color="warning">
                <x-slot name="heading">2. İhlal Edilen Hükümler — 6331 m.26 Tam Katalog ({{ count($ihlallerIpc) }} seçili / {{ count(\App\Support\IsgVerisi::al('ceza_teblig.ipc_maddeleri', [])) }} fıkra)</x-slot>
                <x-slot name="description">6331 sayılı Kanun m.26 kapsamındaki tüm fıkralardan arayıp seçin; Word (.docx) Önleme Raporu veya PDF tebliği alın.</x-slot>

                <div style="margin-bottom:.6rem">
                    <input type="search" wire:model.live.debounce.250ms="ipcArama"
                        placeholder="Madde, başlık veya kategori ara (örn: m.26, periyodik, KKD, eğitim, maden, PKD)..."
                        class="mehse-girdi">
                </div>

                <div style="display:flex;flex-direction:column;gap:.3rem;max-height:26rem;overflow-y:auto;padding-right:.2rem">
                    @foreach ($this->ipcMaddeKatalogu as $m)
                        @php
                            $secili = $this->ihlalIpcSeciliMi($m['baslik']);
                            $maddeTutar = $this->ipcMaddeTutari($m['baslik']);
                        @endphp
                        <button type="button" wire:click="ihlalIpcToggle('{{ addslashes($m['baslik']) }}', '{{ addslashes($m['aciklama']) }}')"
                            style="text-align:left;padding:.45rem .65rem;border-radius:.4rem;cursor:pointer;font-size:.8rem;
                                border:1px solid {{ $secili ? 'var(--mt-uyari, #b45309)' : 'rgb(107 114 128 / .3)' }};
                                background:{{ $secili ? 'rgb(180 83 9 / .08)' : 'transparent' }}">
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
                                <span>
                                    {{ $secili ? '☑' : '☐' }} <strong>{{ $m['baslik'] }}</strong>
                                    @if (! empty($m['madde']))
                                        <span style="font-size:.7rem;font-weight:600;color:rgb(37 99 235);background:rgb(37 99 235 / .1);padding:.05rem .35rem;border-radius:.3rem;margin-left:.25rem">{{ $m['madde'] }}</span>
                                    @endif
                                    @if (! empty($m['kategori']))
                                        <span style="font-size:.68rem;color:rgb(107 114 128);margin-left:.2rem">· {{ $m['kategori'] }}</span>
                                    @endif
                                </span>
                                @if ($maddeTutar)
                                    <span style="font-size:.74rem;font-weight:700;color:var(--mt-uyari, #b45309);background:rgb(180 83 9 / .12);padding:.1rem .45rem;border-radius:999px">
                                        {{ config('isg.ipc_taban_tutarlar.yil') }} Referans: {{ number_format($maddeTutar, 0, ',', '.') }} TL
                                    </span>
                                @endif
                            </div>
                            <div class="mehse-soluk">{{ $m['aciklama'] }}</div>
                        </button>
                    @endforeach
                </div>

                <div style="{{ $kutu }};margin-top:.75rem">
                    <label class="mehse-etiket">Ek Açıklama (serbest metin)</label>
                    <textarea wire:model="serbestIhlalMetniIpc" rows="2" placeholder="Tebligatta yer alan ek açıklama"
                        style="width:100%;margin-top:.3rem;padding:.5rem .7rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-family:inherit;font-size:.82rem"></textarea>
                </div>
            </x-filament::section>

            {{-- 3. CEZA TUTARI VE ÖDEME --}}
            <x-filament::section icon="heroicon-o-banknotes" icon-color="warning">
                <x-slot name="heading">3. Ceza Tutarı ve Ödeme</x-slot>

                @php $hesaplananIpc = $this->hesaplananToplamIpc(); @endphp
                @if (\App\Support\YilBasiVeriKontrolu::ipcEskiMi())
                    <div role="alert" style="margin-bottom:.85rem;padding:.6rem .85rem;border-radius:.5rem;background:rgb(220 38 38 / .08);border:1px solid rgb(220 38 38 / .35);font-size:.8rem">
                        <strong>Tutarlar {{ config('isg.ipc_taban_tutarlar.yil') }} yılına aittir.</strong>
                        {{ now()->year }} yeniden değerleme tutarları resmî tebliğden girilene kadar bu hesap yalnızca yaklaşık değerdir; kesin ceza tutarı için tebligatı esas alın.
                    </div>
                @endif
                @if ($hesaplananIpc > 0)
                    <div style="margin-bottom:.85rem;padding:.6rem .85rem;border-radius:.5rem;background:rgb(180 83 9 / .08);border:1px solid rgb(180 83 9 / .35);display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap">
                        <div style="font-size:.8rem">
                            🧮 <strong>6331 m.26 ({{ config('isg.ipc_taban_tutarlar.yil') }} Yılı) Otomatik Hesaplanan Risk Tutarı:</strong>
                            <span style="font-weight:800;color:var(--mt-uyari, #b45309)">{{ number_format($hesaplananIpc, 2, ',', '.') }} TL</span>
                            <span class="mehse-soluk">({{ $this->firma->tehlikeSinifiEtiketi() }} · Çarpan: {{ $this->ipcCarpani() }}x)</span>
                        </div>
                        <x-filament::button size="xs" color="warning" type="button" wire:click="yasalCezaTutariniUygula">
                            Tutara Aktar
                        </x-filament::button>
                    </div>
                @endif

                <div class="mehse-izgara">
                    <div>
                        <label class="mehse-etiket">İdari Para Cezası Tutarı (TL)</label>
                        <input type="number" step="0.01" min="0" wire:model.live.debounce.400ms="cezaTutari"
                            class="mehse-girdi">
                    </div>
                    <div style="{{ $kutu }};text-align:center">
                        <div style="font-size:.78rem;color:rgb(107 114 128)">Peşin Ödeme Tutarı (%25 indirimli)</div>
                        <div style="font-size:1.2rem;font-weight:800;color:var(--mt-uyari, #b45309)">{{ $this->pesinOdemeTutari() !== null ? number_format($this->pesinOdemeTutari(), 2, ',', '.').' TL' : '—' }}</div>
                    </div>
                </div>

                <div style="display:flex;gap:1.5rem;margin-top:1rem">
                    <label style="display:flex;align-items:center;gap:.4rem;font-size:.82rem">
                        <input type="checkbox" wire:model="odemeYapildi"> Ödeme Yapıldı
                    </label>
                    <label style="display:flex;align-items:center;gap:.4rem;font-size:.82rem">
                        <input type="checkbox" wire:model.live="itirazEdildi"> İtiraz Edildi
                    </label>
                </div>
                @if ($itirazEdildi)
                    <textarea wire:model="itirazNotu" rows="2" placeholder="İtiraz notu / dilekçe özeti"
                        style="width:100%;margin-top:.5rem;padding:.5rem .7rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-family:inherit;font-size:.82rem"></textarea>
                @endif

                <div style="{{ $kutu }};margin-top:1rem;background:rgb(107 114 128 / .06);font-size:.75rem;color:rgb(75 85 99)">
                    Bu karara karşı tebliğ tarihinden itibaren 15 gün içinde yetkili Sulh Ceza Hakimliği'ne itiraz
                    edilebilir (5326 s. Kabahatler Kanunu m.27). Cezanın 15 gün içinde peşin ödenmesi halinde
                    %25 indirim uygulanır (Kabahatler Kanunu m.17/6).
                </div>
            </x-filament::section>

            {{-- 4. GEÇMİŞ TEBLİĞLER --}}
            @if ($this->gecmisIpcTebligleri->isNotEmpty())
                <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                    <x-slot name="heading">Geçmiş İPC Tebliğleri</x-slot>
                    <table class="mehse-tablo">
                        @foreach ($this->gecmisIpcTebligleri as $t)
                            <tr>
                                <td style="padding:.3rem .5rem">{{ $t->belge_no }} — {{ $t->teblig_tarihi?->format('d.m.Y') }}</td>
                                <td style="padding:.3rem .5rem;text-align:right;white-space:nowrap">
                                    <x-filament::button size="xs" color="gray" wire:click="gecmisIpcPdf({{ $t->id }})">PDF</x-filament::button>
                                    <x-filament::button size="xs" color="info" wire:click="gecmisIpcWord({{ $t->id }})">Word</x-filament::button>
                                    <x-filament::button size="xs" color="danger" wire:click="gecmisIpcSil({{ $t->id }})" wire:confirm="Bu İPC kaydı kalıcı olarak silinsin mi?">Sil</x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </x-filament::section>
            @endif
        @else
            @include('filament.components.firma-sec-bos')
        @endif
    @endif
</x-filament-panels::page>
