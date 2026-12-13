@php
    $inp = 'width:100%;padding:.45rem .65rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $lbl = 'display:block;font-size:.75rem;font-weight:600;margin-bottom:.25rem;color:rgb(107 114 128)';
    $ofk = $this->ofkOzet;
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')

    <p class="mehse-bolum-aciklama">
        Maden İşyerlerinde İş Sağlığı ve Güvenliği Yönetmeliği (19.09.2013 / 28770 RG) uyarınca
        <strong>Sağlık ve Güvenlik Dokümanı (SGD)</strong>, <strong>Maden Yönergeleri</strong> ve
        <strong>Oksijenli Ferdi Kurtarıcı (ÖFK) Seri/Lot/SKT Envanteri & Zimmet Tutanağı</strong>.
    </p>

    <x-filament::section icon="heroicon-o-building-office" icon-color="primary">
        <x-slot name="heading">1. Maden İşletmesi / Firma Seçimi</x-slot>
        <div style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center">
            <select wire:model.live="firmaId" style="{{ $inp }};max-width:28rem">
                <option value="">— Firma seçin —</option>
                @foreach ($this->firmalar as $id => $ad)
                    <option value="{{ $id }}">{{ $ad }}</option>
                @endforeach
            </select>
            @if ($this->firma)
                <x-filament::button size="sm" color="gray" icon="heroicon-o-plus" wire:click="yeniDokumanHazirla">Yeni SGD</x-filament::button>
                <span style="font-size:.78rem;color:rgb(107 114 128)">
                    Revizyon: <strong>{{ $revizyonNo }}</strong> · ÖFK Toplam: <strong>{{ $ofk['toplam'] }}</strong>
                    @if ($ofk['dolmus'] > 0) · <strong style="color:var(--mt-tehlike, #dc2626)">⚠ {{ $ofk['dolmus'] }} ÖFK SKT Dolmuş!</strong>@endif
                    @if ($ofk['sktsiz'] > 0) · <strong style="color:var(--mt-uyari, #d97706)">⚠ {{ $ofk['sktsiz'] }} ÖFK SKT girilmemiş</strong>@endif
                </span>
            @endif
        </div>
    </x-filament::section>

    @if ($this->firma)
        <x-filament::section icon="heroicon-o-identification" icon-color="warning">
            <x-slot name="heading">2. Ocak Künyesi ve Nezaretçiler</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:.75rem">
                <div>
                    <label style="{{ $lbl }}">Ocak Türü</label>
                    <select wire:model.live="ocakTuru" style="{{ $inp }}">
                        @foreach (\App\Models\MadenSgDokumani::OCAK_TURLERI as $k => $v)
                            <option value="{{ $k }}">{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label style="{{ $lbl }}">Ocak / İşletme Adı</label><input type="text" wire:model="ocakAdi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Maden Ruhsat / Sicil No</label><input type="text" wire:model="ruhsatNo" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Durum</label>
                    <select wire:model="durum" style="{{ $inp }}">
                        @foreach (\App\Models\MadenSgDokumani::DURUMLAR as $k => $v)
                            <option value="{{ $k }}">{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label style="{{ $lbl }}">Daimi Nezaretçi</label><input type="text" wire:model="daimiNezaretci" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Teknik Nezaretçi</label><input type="text" wire:model="teknikNezaretci" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">İSG Uzmanı</label><input type="text" wire:model="iguAdi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">İşyeri Hekimi</label><input type="text" wire:model="isyeriHekimiAdi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">İşveren / Vekili</label><input type="text" wire:model="isverenAdi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Çalışan Sayısı</label><input type="number" min="0" wire:model="calisanSayisi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Hazırlama Tarihi</label><input type="date" wire:model="hazirlamaTarihi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Geçerlilik Tarihi (Çok Tehlikeli: 2 Yıl)</label><input type="date" wire:model="gecerlilikTarihi" style="{{ $inp }}"></div>
            </div>
            <div style="margin-top:.75rem">
                <x-filament::button size="xs" color="warning" icon="heroicon-o-sparkles" wire:click="sablonDoldur">⚡ Seçili Ocak Türüne Göre Planları & 7 Yönergeyi Doldur</x-filament::button>
            </div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-document-text" icon-color="info">
            <x-slot name="heading">3. Teknik Maden Güvenlik Planları (Havalandırma, Gaz, Tahkimat, Sığınma & Hayat Hattı)</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:.75rem">
                <div><label style="{{ $lbl }}">Havalandırma Planı</label><textarea wire:model="havalandirmaPlani" rows="3" style="{{ $inp }}"></textarea></div>
                <div><label style="{{ $lbl }}">Gaz Ölçüm & İzleme Planı (CH4 / CO / O2 / H2S)</label><textarea wire:model="gazOlcumPlani" rows="3" style="{{ $inp }}"></textarea></div>
                <div><label style="{{ $lbl }}">Tahkimat / Şev Stabilitesi Planı</label><textarea wire:model="tahkimatPlani" rows="3" style="{{ $inp }}"></textarea></div>
                <div><label style="{{ $lbl }}">Patlayıcı Madde ve Ateşleme Planı</label><textarea wire:model="patlayiciPlani" rows="3" style="{{ $inp }}"></textarea></div>
                <div><label style="{{ $lbl }}">Sığınma Odası / Temiz Hava İstasyonu</label><textarea wire:model="siginmaOdasiBilgisi" rows="3" style="{{ $inp }}"></textarea></div>
                <div><label style="{{ $lbl }}">Hayat Hattı ve Acil Kaçış Düzeni</label><textarea wire:model="hayatHattiBilgisi" rows="3" style="{{ $inp }}"></textarea></div>
            </div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-book-open" icon-color="primary">
            <x-slot name="heading">4. Maden Yönergeleri ({{ count($yonergeler) }})</x-slot>
            <div style="margin-bottom:.65rem">
                <x-filament::button size="xs" color="gray" icon="heroicon-o-plus" wire:click="yonergeEkle">Yönerge Ekle</x-filament::button>
            </div>
            <div style="display:flex;flex-direction:column;gap:.55rem">
                @foreach ($yonergeler as $i => $y)
                    <div wire:key="ynr-{{ $i }}" style="border:1px solid rgb(107 114 128 / .25);border-radius:.5rem;padding:.6rem">
                        <div style="display:grid;grid-template-columns:1.6fr 1fr auto;gap:.5rem;align-items:end;margin-bottom:.4rem">
                            <div><label style="{{ $lbl }}">Yönerge Başlığı</label><input type="text" wire:model="yonergeler.{{ $i }}.baslik" style="{{ $inp }}"></div>
                            <div><label style="{{ $lbl }}">Mevzuat Dayanağı</label><input type="text" wire:model="yonergeler.{{ $i }}.dayanak" style="{{ $inp }}"></div>
                            <button type="button" wire:click="yonergeSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer;padding-bottom:.45rem">✕</button>
                        </div>
                        <textarea wire:model="yonergeler.{{ $i }}.icerik" rows="2" style="{{ $inp }}"></textarea>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-shield-check" icon-color="success">
            <x-slot name="heading">5. Oksijenli Ferdi Kurtarıcı (ÖFK) Seri / Lot / SKT Envanteri & Zimmet ({{ $ofk['toplam'] }})</x-slot>
            <x-slot name="description">EN 13794 standartlı ÖFK cihazlarının seri no, lot, son kullanma tarihi (SKT) ve zimmetli çalışan takibi.</x-slot>

            <div style="margin-bottom:.65rem">
                <x-filament::button size="xs" color="success" icon="heroicon-o-plus" wire:click="ofkEkle">ÖFK Cihazı Ekle</x-filament::button>
            </div>

            @foreach ($ofkEnvanter as $i => $o)
                <div wire:key="ofk-{{ $i }}" style="display:grid;grid-template-columns:1fr 1.3fr .9fr .9fr .9fr 1.2fr .8fr auto;gap:.35rem;margin-bottom:.4rem;align-items:center">
                    <input type="text" wire:model="ofkEnvanter.{{ $i }}.seri_no" placeholder="Seri No *" style="{{ $inp }}">
                    <input type="text" wire:model="ofkEnvanter.{{ $i }}.marka_model" placeholder="Marka / Model" style="{{ $inp }}">
                    <input type="text" wire:model="ofkEnvanter.{{ $i }}.lot_no" placeholder="Lot / Parti" style="{{ $inp }}">
                    <input type="date" wire:model="ofkEnvanter.{{ $i }}.uretim_tarihi" title="Üretim Tarihi" style="{{ $inp }}">
                    <input type="date" wire:model="ofkEnvanter.{{ $i }}.skt" title="Son Kullanma Tarihi (SKT)" style="{{ $inp }}">
                    <input type="text" wire:model="ofkEnvanter.{{ $i }}.calisan" placeholder="Zimmetli Çalışan" style="{{ $inp }}">
                    <input type="text" wire:model="ofkEnvanter.{{ $i }}.durum" placeholder="Durum" style="{{ $inp }}">
                    <button type="button" wire:click="ofkSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer">✕</button>
                </div>
            @endforeach

            <div style="margin-top:.75rem">
                <label style="{{ $lbl }}">İlave Notlar</label>
                <textarea wire:model="notlar" rows="2" style="{{ $inp }}"></textarea>
            </div>
        </x-filament::section>

        @if ($this->kayitliDokumanlar->isNotEmpty())
            <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                <x-slot name="heading">Kayıtlı Maden SGD Dokümanları ({{ $this->kayitliDokumanlar->count() }})</x-slot>
                <table class="mehse-tablo">
                    @foreach ($this->kayitliDokumanlar as $d)
                        <tr style="border-top:1px solid rgb(107 114 128 / .15)">
                            <td class="mehse-td"><strong>{{ $d->belge_no }}</strong> · Rev.{{ $d->revizyon_no }}</td>
                            <td class="mehse-td">{{ $d->ocakTuruEtiketi() }}</td>
                            <td class="mehse-td">{{ $d->durumEtiketi() }}</td>
                            <td style="padding:.35rem .5rem;text-align:right;white-space:nowrap">
                                <x-filament::button size="xs" color="gray" wire:click="dokumanSec({{ $d->id }})">Düzenle</x-filament::button>
                                <x-filament::button size="xs" color="danger" wire:click="dokumanPdf({{ $d->id }})">PDF</x-filament::button>
                                <x-filament::button size="xs" color="info" wire:click="dokumanWord({{ $d->id }})">Word</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="dokumanSil({{ $d->id }})" wire:confirm="Bu SGD silinsin mi?">Sil</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </x-filament::section>
        @endif
    @else
        @include('filament.components.firma-sec-bos')
    @endif
</x-filament-panels::page>
