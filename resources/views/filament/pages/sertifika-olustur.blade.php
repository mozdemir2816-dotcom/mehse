@php
    $altin = 'var(--mt-vurgu, #2563EB)';
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    $icerik = $this->icerik;
    $coklu = $this->cokluEgiticiMi;
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Firma, sertifika tipi ve katılımcı listesini seçin; "Sertifikayı Oluştur" ile
        katılımcı başına ayrı bir sayfa halinde eğitim sertifikası PDF'i indirin.
    </p>

    {{-- 1. FİRMA & SERTİFİKA TİPİ --}}
    <x-filament::section icon="heroicon-o-check-badge" icon-color="primary">
        <x-slot name="heading">1. Firma & Sertifika Tipi</x-slot>

        <div class="mehse-izgara">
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
        </div>

        <div style="margin-top:1rem;display:flex;gap:.4rem;flex-wrap:wrap">
            @foreach ($this->tipler as $anahtar => $t)
                @php $secili = $tip === $anahtar; @endphp
                <button type="button" wire:click="$set('tip','{{ $anahtar }}')"
                    style="padding:.4rem .7rem;border-radius:.4rem;cursor:pointer;font-size:.8rem;
                        border:1px solid {{ $secili ? $altin : 'rgb(107 114 128 / .3)' }};
                        background:{{ $secili ? 'rgb(37 99 235 / .1)' : 'transparent' }};
                        color:{{ $secili ? 'var(--mt-vurgu, #1D4ED8)' : 'inherit' }};font-weight:{{ $secili ? '600' : '400' }}">
                    {{ $t['ad'] }}
                </button>
            @endforeach
        </div>

        @if ($this->firma)
            @php
                $rozetler = [
                    'cok_tehlikeli' => ['16 Saat / Çok Tehlikeli', '#C02626'],
                    'tehlikeli' => ['12 Saat / Tehlikeli', '#c2410c'],
                    'az_tehlikeli' => ['8 Saat / Az Tehlikeli', '#2563eb'],
                ];
            @endphp
            <div style="margin-top:1rem;display:flex;gap:.4rem;flex-wrap:wrap;align-items:center">
                <span style="font-size:.78rem;color:rgb(107 114 128)">Firma tehlike sınıfı:</span>
                @foreach ($rozetler as $anahtar => [$etiket, $renk])
                    @php $aktif = $this->firma->tehlike_sinifi === $anahtar; @endphp
                    <span style="padding:.15rem .65rem;border-radius:999px;font-size:.75rem;font-weight:700;
                        color:{{ $aktif ? '#fff' : $renk }};background:{{ $aktif ? $renk : 'transparent' }};border:1px solid {{ $renk }};opacity:{{ $aktif ? 1 : .45 }}">{{ $etiket }}</span>
                @endforeach
            </div>
        @endif

        @if ($tip === 'isg')
            <div style="margin-top:1rem;display:flex;gap:.8rem;align-items:center;padding:.7rem;border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;background:rgb(248 250 252 / .04)">
                <div style="width:56px;aspect-ratio:210/297;background:var(--mt-yuzey, #fff);border:2px double var(--mt-tehlike, #C02626);display:flex;flex-direction:column;align-items:center;padding:5px 3px;gap:3px;flex-shrink:0">
                    <span style="font-size:5px;font-weight:800;color:var(--mt-tehlike, #C02626)">YILDIZ GRUP</span>
                    <span style="width:80%;height:3px;background:var(--mt-metin-koyu, #1E293B)"></span>
                    <span style="width:80%;height:2px;background:var(--mt-kenar-koyu, #cbd5e1)"></span><span style="width:80%;height:2px;background:var(--mt-kenar-koyu, #cbd5e1)"></span><span style="width:80%;height:2px;background:var(--mt-kenar-koyu, #cbd5e1)"></span>
                </div>
                <div>
                    <div style="font-weight:700;font-size:.85rem">Yıldız Grup OSGB Orijinal Formatı</div>
                    <div class="mehse-soluk">2 sayfa A4: ön yüz belge + arka yüz eğitim konuları ve süreleri. Çıktı için üstteki "Yıldız Grup Eğitim Sertifikası" / "Yıldız Grup Sertifika İndir (PDF)" düğmeleri.</div>
                </div>
            </div>
        @endif
    </x-filament::section>

    @if ($this->firma)
        {{-- 2. EĞİTİM BİLGİLERİ --}}
        <x-filament::section icon="heroicon-o-calendar" icon-color="primary">
            <x-slot name="heading">2. Eğitim Bilgileri</x-slot>

            <div class="mehse-izgara">
                @if ($coklu)
                    <div>
                        <label class="mehse-etiket">İşyerine Özgü Risk Sektörü</label>
                        <select wire:model.live="sektorAnahtari"
                            class="mehse-girdi">
                            <option value="">— Sektör seçin —</option>
                            @foreach ($this->sektorler as $anahtar => $ad)
                                <option value="{{ $anahtar }}">{{ $ad }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div>
                    <label class="mehse-etiket">Eğitim Gün Sayısı</label>
                    <input type="number" min="1" max="10" wire:model.live.debounce.400ms="gunSayisi"
                        class="mehse-girdi">
                </div>
                <div>
                    <label class="mehse-etiket">Eğitim Süresi</label>
                    <select wire:model="sureMetni"
                        class="mehse-girdi">
                        <option value="">— Seçin —</option>
                        @foreach (config('isg.sertifika.sureler') as $s)
                            <option value="{{ $s }}">{{ $s }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div style="margin-top:1rem;display:flex;gap:1.5rem;flex-wrap:wrap">
                <div>
                    <label class="mehse-etiket">Eğitim Türü</label>
                    <div style="display:flex;gap:.4rem;margin-top:.3rem">
                        @foreach (config('isg.sertifika.turler') as $anahtar => $ad)
                            @php $secili = $tur === $anahtar; @endphp
                            <button type="button" wire:click="$set('tur','{{ $anahtar }}')"
                                style="padding:.4rem .7rem;border-radius:.4rem;cursor:pointer;font-size:.78rem;
                                    border:1px solid {{ $secili ? $altin : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $secili ? 'rgb(217 119 6 / .1)' : 'transparent' }}">
                                {{ $ad }}
                            </button>
                        @endforeach
                    </div>
                </div>
                <div>
                    <label class="mehse-etiket">Eğitim Şekli</label>
                    <div style="display:flex;gap:.4rem;margin-top:.3rem">
                        @foreach (config('isg.sertifika.sekiller') as $anahtar => $ad)
                            @php $secili = $sekil === $anahtar; @endphp
                            <button type="button" wire:click="$set('sekil','{{ $anahtar }}')"
                                style="padding:.4rem .7rem;border-radius:.4rem;cursor:pointer;font-size:.78rem;
                                    border:1px solid {{ $secili ? $altin : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $secili ? 'rgb(217 119 6 / .1)' : 'transparent' }}">
                                {{ $ad }}
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <div style="margin-top:1rem;display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.6rem">
                @foreach ($egitimTarihleri as $i => $tarih)
                    <div>
                        <label style="font-weight:600;font-size:.78rem">Eğitim Tarihi {{ $i + 1 }}</label>
                        <input type="date" wire:model="egitimTarihleri.{{ $i }}"
                            style="margin-top:.2rem;width:100%;padding:.45rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                    </div>
                @endforeach
            </div>

            <div style="margin-top:1rem;display:flex;gap:1rem;flex-wrap:wrap;align-items:end">
                <div>
                    <label class="mehse-etiket">Geçerlilik Tarihi</label>
                    <input type="date" wire:model="gecerlilikTarihi"
                        style="margin-top:.3rem;padding:.5rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                </div>
                <x-filament::button size="xs" color="gray" wire:click="gecerlilikOtomatik('az_tehlikeli')">Az Tehlikeli (+{{ config('isg.sertifika.gecerlilik_yili.az_tehlikeli') }} yıl)</x-filament::button>
                <x-filament::button size="xs" color="warning" wire:click="gecerlilikOtomatik('tehlikeli')">Tehlikeli (+{{ config('isg.sertifika.gecerlilik_yili.tehlikeli') }} yıl)</x-filament::button>
                <x-filament::button size="xs" color="danger" wire:click="gecerlilikOtomatik('cok_tehlikeli')">Çok Tehlikeli (+{{ config('isg.sertifika.gecerlilik_yili.cok_tehlikeli') }} yıl)</x-filament::button>
            </div>

            <div style="margin-top:1.2rem">
                <div style="font-weight:600;font-size:.85rem;margin-bottom:.4rem">Eğiticiler</div>
                @if ($coklu)
                    <div style="display:flex;gap:1.5rem;flex-wrap:wrap;align-items:center">
                        <label style="display:flex;align-items:center;gap:.4rem;font-size:.85rem;cursor:pointer">
                            <input type="checkbox" wire:model.live="egiticiIguDahil"> İş Güvenliği Uzmanı
                        </label>
                        @if ($egiticiIguDahil)
                            <input type="text" wire:model="egiticiIguAdi" placeholder="İGU Ad Soyad"
                                style="padding:.4rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem">
                        @endif
                        <label style="display:flex;align-items:center;gap:.4rem;font-size:.85rem;cursor:pointer">
                            <input type="checkbox" wire:model.live="egiticiHekimDahil"> İşyeri Hekimi
                        </label>
                        @if ($egiticiHekimDahil)
                            <input type="text" wire:model="egiticiHekimAdi" placeholder="İşyeri Hekimi Ad Soyad"
                                style="padding:.4rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem">
                        @endif
                    </div>
                @else
                    <input type="text" wire:model="egiticiIguAdi" placeholder="Eğitimi Veren Ad Soyad"
                        style="width:100%;max-width:24rem;padding:.5rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem">
                @endif

                <p style="font-size:.78rem;color:rgb(107 114 128);margin-top:.5rem">
                    @if ($this->firma->igu?->kase_gorseli || $this->firma->isyeriHekimi?->kase_gorseli)
                        Kaşe: bu firmaya atanmış İSG Profesyoneli'nin kaşesi sertifikaya otomatik basılır.
                    @else
                        Kaşe yok — <a href="{{ \App\Filament\Resources\IsgProfesyonelis\IsgProfesyoneliResource::getUrl() }}" style="color:{{ $altin }};text-decoration:underline">İSG Profesyonelleri</a>
                        panelinden kaşe yükleyip Firma düzenleme sayfasından atayın.
                    @endif
                </p>
            </div>

            <div style="margin-top:1.2rem">
                <div style="font-weight:600;font-size:.85rem;margin-bottom:.4rem">Sertifika Logosu</div>
                <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                    @foreach (['yok' => 'Logo Yok', 'sol' => 'Sol', 'sag' => 'Sağ', 'iki_taraf' => 'Her İki Taraf'] as $anahtar => $etiket)
                        @php $secili = $logoKonumu === $anahtar; @endphp
                        <button type="button" wire:click="$set('logoKonumu','{{ $anahtar }}')"
                            style="padding:.35rem .65rem;border-radius:.4rem;cursor:pointer;font-size:.78rem;
                                border:1px solid {{ $secili ? $altin : 'rgb(107 114 128 / .3)' }};
                                background:{{ $secili ? 'rgb(217 119 6 / .1)' : 'transparent' }}">
                            {{ $etiket }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div style="margin-top:1rem">
                <label class="mehse-etiket">Sertifika Çerçevesi</label>
                <select wire:model="cerceve"
                    style="margin-top:.3rem;width:100%;max-width:24rem;padding:.55rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;display:block">
                    @foreach (config('isg.sertifika.cerceveler') as $anahtar => $ad)
                        <option value="{{ $anahtar }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>

            <div style="margin-top:.85rem">
                <label style="display:inline-flex;align-items:center;gap:.45rem;font-size:.82rem;cursor:pointer">
                    <input type="checkbox" wire:model="tcMaskele">
                    <span>KVKK: Sertifikada T.C. Kimlik Numarasını Maskele (123*****89)</span>
                </label>
            </div>
        </x-filament::section>

        {{-- 3. KONU İÇERİĞİ --}}
        <x-filament::section icon="heroicon-o-book-open" icon-color="warning" collapsible>
            <x-slot name="heading">3. Eğitim Konuları</x-slot>
            <x-slot name="description">Her maddeyi işaretleyip dakikasını değiştirebilirsiniz. İşyerine özgü konuları ayrıca ekleyip metnini düzenleyebilirsiniz (eğitim katılım formundaki içerikle aynı).</x-slot>

            @php $wireModelKok = 'icerik'; $konularDuzenlenebilir = true; @endphp
            @include('filament.pages.partials.egitim-konulari')
        </x-filament::section>

        {{-- 4. KATILIMCI LİSTESİ --}}
        <x-filament::section icon="heroicon-o-users" icon-color="warning">
            <x-slot name="heading">
                4. Katılımcı Listesi
                <span style="font-weight:400;font-size:.8rem;color:rgb(107 114 128)">({{ count($secilenCalisanIdler) + count($manuelKatilimcilar) }} kişi)</span>
            </x-slot>

            @if ($this->calisanlar->isNotEmpty())
                <div style="font-weight:600;font-size:.82rem;margin-bottom:.4rem">Firma Çalışanları</div>
                <x-mehse.calisan-secici baslik="Sertifika Katılımcıları" yer-tutucu="Çalışan adı veya görev ara..." class="mb-4">
                    <x-slot:aksiyonlar>
                        <x-filament::button size="xs" color="gray" wire:click="tumCalisanlar(true)">Tümünü Seç</x-filament::button>
                        <x-filament::button size="xs" color="gray" wire:click="tumCalisanlar(false)">Tümünü Kaldır</x-filament::button>
                    </x-slot:aksiyonlar>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.35rem">
                        @foreach ($this->calisanlar as $c)
                            @php $secili = in_array($c->id, $secilenCalisanIdler, true); @endphp
                            <button type="button" data-calisan-oge wire:click="calisanToggle({{ $c->id }})"
                                style="text-align:left;padding:.45rem .65rem;border-radius:.4rem;cursor:pointer;font-size:.8rem;
                                    border:1px solid {{ $secili ? $altin : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $secili ? 'rgb(217 119 6 / .08)' : 'transparent' }}">
                                {{ $secili ? '☑' : '☐' }} {{ $c->ad_soyad }}
                                @if ($c->gorev) <span class="mehse-soluk-metin">— {{ $c->gorev }}</span> @endif
                            </button>
                        @endforeach
                    </div>
                </x-mehse.calisan-secici>
            @else
                <p style="font-size:.82rem;color:rgb(107 114 128)">Bu firmaya kayıtlı çalışan bulunamadı.</p>
            @endif

            <div style="font-weight:600;font-size:.82rem;margin-bottom:.4rem">Ek Katılımcı Ekle</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr)) auto;gap:.5rem;align-items:end;margin-bottom:.5rem">
                <div>
                    <input type="text" wire:model="yeniAdSoyad" placeholder="Ad Soyad"
                        style="width:100%;padding:.45rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem">
                </div>
                <div>
                    <input type="text" wire:model="yeniTc" placeholder="T.C. Kimlik No"
                        style="width:100%;padding:.45rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem">
                </div>
                <div>
                    <input type="text" wire:model="yeniGorev" placeholder="Görevi"
                        style="width:100%;padding:.45rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem">
                </div>
                <x-filament::button size="sm" wire:click="manuelEkle">Ekle</x-filament::button>
            </div>

            @if ($manuelKatilimcilar)
                <table style="width:100%;border-collapse:collapse;font-size:.8rem;margin-bottom:.75rem">
                    <tr>
                        <th class="mehse-th">Ad Soyad</th>
                        <th class="mehse-th">T.C. No</th>
                        <th class="mehse-th">Görevi</th>
                        <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                    </tr>
                    @foreach ($manuelKatilimcilar as $i => $k)
                        <tr>
                            <td style="padding:.3rem .5rem">{{ $k['ad_soyad'] }}</td>
                            <td style="padding:.3rem .5rem">{{ $k['tc'] ?: '—' }}</td>
                            <td style="padding:.3rem .5rem">{{ $k['gorev'] ?: '—' }}</td>
                            <td style="padding:.3rem .5rem;text-align:right">
                                <button type="button" wire:click="manuelCikar({{ $i }})" class="mehse-sil-dugme">✕</button>
                            </td>
                        </tr>
                    @endforeach
                </table>

                <label style="display:flex;align-items:center;gap:.4rem;font-size:.8rem;cursor:pointer;margin-bottom:1rem">
                    <input type="checkbox" wire:model="elleEklenenleriFirmayaKaydet"> Elle eklenenleri firmaya da kaydet
                </label>
            @endif

            <div style="font-weight:600;font-size:.82rem;margin-bottom:.4rem">Excel ile Toplu Yükle</div>
            <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                <input type="file" wire:model="excelDosya" accept=".xlsx,.xls,.csv" style="font-size:.8rem">
                <x-filament::button size="sm" color="gray" wire:click="excelIceAktar">Excel Yükle</x-filament::button>
                <x-filament::button size="sm" color="gray" wire:click="excelSablonIndir">Şablon İndir</x-filament::button>
            </div>
            @if ($excelHatalar)
                <div style="margin-top:.5rem;font-size:.78rem;color:var(--mt-uyari, #b45309)">
                    @foreach ($excelHatalar as $h) <div>{{ $h }}</div> @endforeach
                </div>
            @endif
        </x-filament::section>

        {{-- 5. GEÇMİŞ KAYITLAR --}}
        @if ($this->gecmisKayitlar->isNotEmpty())
            <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                <x-slot name="heading">Geçmiş Sertifikalar</x-slot>
                <x-mehse.tablo-sar aranabilir arama-yer-tutucu="Sertifika belge no, tip veya tarih ara...">
                <table class="mehse-tablo">
                    <tr>
                        <th class="mehse-th">Belge No</th>
                        <th class="mehse-th">Tip</th>
                        <th class="mehse-th">Geçerlilik</th>
                        <th class="mehse-th">Katılımcı</th>
                        <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                    </tr>
                    @foreach ($this->gecmisKayitlar as $k)
                        <tr>
                            <td class="mehse-td">{{ $k->belge_no }}</td>
                            <td class="mehse-td">{{ $k->tipEtiketi() }}</td>
                            <td class="mehse-td">{{ $k->gecerlilik_tarihi?->format('d.m.Y') ?: '—' }}</td>
                            <td class="mehse-td">{{ count($k->katilimcilar ?? []) }}</td>
                            <td style="padding:.35rem .5rem;text-align:right;white-space:nowrap">
                                <x-filament::button size="xs" color="gray" wire:click="mountAction('gecmisPdf', { id: {{ $k->id }} })">PDF</x-filament::button>
                                @if ($k->tip === 'isg')
                                    <x-filament::button size="xs" color="success" wire:click="mountAction('gecmisYildizGrup', { id: {{ $k->id }} })">Yıldız Grup</x-filament::button>
                                @endif
                                <x-filament::button size="xs" color="danger" wire:click="gecmisSil({{ $k->id }})" wire:confirm="Bu sertifika kaydı kalıcı olarak silinsin mi?">Sil</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
                </x-mehse.tablo-sar>
            </x-filament::section>
        @endif
    @else
        @include('filament.components.firma-sec-bos')
    @endif
</x-filament-panels::page>
