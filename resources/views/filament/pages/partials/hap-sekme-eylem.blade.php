@php
    $eylemler = (array) ($this->veri['yillik_eylem_plani'] ?? []);
    $dagitim = (array) ($this->veri['dagitim_cizelgesi'] ?? []);
@endphp

{{-- MODÜL 4A: YÖNETMELİK MD. 10(4) — YILLIK HAP EYLEM PLANI --}}
<x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
    <x-slot name="heading">Yönetmelik Md. 4/r &amp; Md. 10(4) — {{ $ay['plan_yili'] ?? '2027' }} Yıllık HAP Eylem Planı ({{ count($eylemler) }} Faaliyet)</x-slot>
    <x-slot name="description">15 Ocak'ta HAP ile birlikte İnceleme Makamına (KHHB) sunulması zorunlu yıllık yapısal/YORA iyileştirme, güncelleme, eğitim ve tatbikat çizelgesi.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
            <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="eylemPlaniPdfIndir">
                15 Ocak Eylem Planı &amp; Tablo 1–2 (PDF)
            </x-filament::button>
            <x-filament::button size="sm" color="info" icon="heroicon-o-plus" wire:click="eylemEkle">
                Faaliyet Ekle
            </x-filament::button>
        </div>
    </x-slot>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:82px">Kod</th>
                    <th style="width:145px">Kategori</th>
                    <th>Planlanan İyileştirme / Eğitim / Tatbikat Faaliyeti</th>
                    <th style="width:170px">Sorumlu Birim</th>
                    <th style="width:110px">Termin</th>
                    <th style="width:130px">Durum</th>
                    <th style="width:55px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($eylemler as $idx => $ep)
                    <tr wire:key="eyl-{{ $idx }}">
                        <td><input type="text" wire:model="veri.yillik_eylem_plani.{{ $idx }}.kod" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.yillik_eylem_plani.{{ $idx }}.kategori" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.yillik_eylem_plani.{{ $idx }}.faaliyet" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.yillik_eylem_plani.{{ $idx }}.sorumlu" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.yillik_eylem_plani.{{ $idx }}.termin" style="{{ $kucukAlan }}"></td>
                        <td>
                            <select wire:model="veri.yillik_eylem_plani.{{ $idx }}.durum" style="{{ $kucukAlan }}">
                                <option value="Planlandı">Planlandı</option>
                                <option value="Devam Ediyor">Devam Ediyor</option>
                                <option value="Tamamlandı">Tamamlandı ✓</option>
                                <option value="Gecikti">Gecikti !</option>
                            </select>
                        </td>
                        <td style="text-align:right">
                            <x-filament::button size="xs" color="danger" outlined wire:click="eylemSil({{ $idx }})">Sil</x-filament::button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="display:flex;justify-content:flex-end;margin-top:.8rem">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Yıllık Eylem Planını Kaydet</x-filament::button>
    </div>
</x-filament::section>

{{-- MODÜL 4B: KILAVUZ TABLO 1 — DAĞITIM ÇİZELGESİ (İÇ & DIŞ) --}}
<x-filament::section icon="heroicon-o-share" icon-color="success" collapsible>
    <x-slot name="heading">Kılavuz v2 Tablo 1 — HAP Dağıtım Çizelgesi (İç &amp; Dış Paylaşım)</x-slot>
    <x-slot name="description">Kılavuz 6.4 gereği onaylı plan OYM, HAP Ofisi ve Acil Serviste hem basılı hem dijital tutulur; dış paydaşlara yalnız KVKK Maskeli nüsha verilir.</x-slot>
    <x-slot name="afterHeader">
        <x-filament::button size="sm" color="info" icon="heroicon-o-plus" wire:click="dagitimEkle">Satır Ekle</x-filament::button>
    </x-slot>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:125px">Dağıtım Türü</th>
                    <th>Birim / Kurum</th>
                    <th style="width:75px">Adet</th>
                    <th style="width:75px">Basılı</th>
                    <th style="width:75px">Dijital</th>
                    <th>KVKK / Teslim Notu</th>
                    <th style="width:55px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($dagitim as $idx => $dc)
                    <tr wire:key="dgt-{{ $idx }}">
                        <td>
                            <select wire:model="veri.dagitim_cizelgesi.{{ $idx }}.tip" style="{{ $kucukAlan }}">
                                <option value="İç Dağıtım">İç Dağıtım</option>
                                <option value="Dış Dağıtım">Dış Dağıtım</option>
                            </select>
                        </td>
                        <td><input type="text" wire:model="veri.dagitim_cizelgesi.{{ $idx }}.birim" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model="veri.dagitim_cizelgesi.{{ $idx }}.adet" style="{{ $kucukAlan }}"></td>
                        <td style="text-align:center"><input type="checkbox" wire:model="veri.dagitim_cizelgesi.{{ $idx }}.basili"></td>
                        <td style="text-align:center"><input type="checkbox" wire:model="veri.dagitim_cizelgesi.{{ $idx }}.dijital"></td>
                        <td><input type="text" wire:model="veri.dagitim_cizelgesi.{{ $idx }}.not" style="{{ $kucukAlan }}"></td>
                        <td style="text-align:right">
                            <x-filament::button size="xs" color="danger" outlined wire:click="dagitimSil({{ $idx }})">Sil</x-filament::button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="display:flex;justify-content:flex-end;margin-top:.8rem">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Dağıtım Çizelgesini Kaydet</x-filament::button>
    </div>
</x-filament::section>

{{-- MODÜL 4C: KILAVUZ V2 EK 2-C — CANLI KAISER RİSK ANALİZİ HESAPLAYICI --}}
@php
    $kaiserSatirlari = $this->kaiserSatirlari;
    $birimTalepleri = $this->birimTalepleri;
    $aktifBirim = $birimTalepleri[$this->seciliTalepBirimi] ?? reset($birimTalepleri);
@endphp

<x-filament::section icon="heroicon-o-chart-bar" icon-color="danger" collapsible>
    <x-slot name="heading">Kılavuz v2 EK 2-C — {{ $ay['plan_yili'] ?? '2027' }} Canlı KAISER Risk Analizi ({{ count($kaiserSatirlari) }} Tehlike)</x-slot>
    <x-slot name="description">Her kriteri 0 (Yok/İyi) ile 3 (Yüksek/Zayıf) arasında puanlayın; göreli risk yüzdesi anlık hesaplanıp yüksekten düşüğe sıralanır. Tek tıkla yatay A4 resmi PDF indirebilirsiniz.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
            <x-filament::button size="sm" color="danger" icon="heroicon-o-document-arrow-down" wire:click="kaiserPdfIndir">
                KAISER PDF İndir (EK 2-C)
            </x-filament::button>
            <x-filament::button size="sm" color="info" icon="heroicon-o-plus" wire:click="kaiserSatirEkle">
                Tehlike Ekle
            </x-filament::button>
        </div>
    </x-slot>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:105px">Kategori</th>
                    <th style="min-width:170px">Tehlike / Olay Türü</th>
                    <th style="width:62px;text-align:center" title="Olasılık (0-3)">Olas.</th>
                    <th style="width:62px;text-align:center" title="İnsan Etkisi (0-3)">İnsan</th>
                    <th style="width:62px;text-align:center" title="Mal/Altyapı Etkisi (0-3)">Mal</th>
                    <th style="width:62px;text-align:center" title="İş Sürekliliği Etkisi (0-3)">İş</th>
                    <th style="width:62px;text-align:center" title="Hazırlık Eksikliği (0-3)">Hazır.</th>
                    <th style="width:62px;text-align:center" title="İç Müdahale Zafiyeti (0-3)">İç</th>
                    <th style="width:62px;text-align:center" title="Dış Destek Zafiyeti (0-3)">Dış</th>
                    <th style="width:110px;text-align:center">Göreli Risk</th>
                    <th style="width:52px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($kaiserSatirlari as $s)
                    @php
                        $kIdx = (int) $s['index'];
                        $pillCls = match ($s['renk']) {
                            'err' => 'hap-pill-err',
                            'warn' => 'hap-pill-warn',
                            default => 'hap-pill-ok',
                        };
                    @endphp
                    <tr wire:key="ksr-{{ $kIdx }}">
                        <td>
                            <select wire:model="veri.kaiser_tehlikeler.{{ $kIdx }}.kategori" style="{{ $kucukAlan }}">
                                <option value="Doğal">Doğal</option>
                                <option value="Teknolojik">Teknolojik</option>
                                <option value="İnsan Kaynaklı">İnsan Kaynaklı</option>
                                <option value="Tehlikeli Madde">Tehlikeli Madde</option>
                            </select>
                        </td>
                        <td><input type="text" wire:model="veri.kaiser_tehlikeler.{{ $kIdx }}.tehlike" style="{{ $kucukAlan }}"></td>
                        @foreach (['olasilik', 'insan', 'mal', 'is', 'hazirlik', 'ic', 'dis'] as $alanAdi)
                            <td style="text-align:center">
                                <input type="number" min="0" max="3" wire:model.live.debounce.200ms="veri.kaiser_tehlikeler.{{ $kIdx }}.{{ $alanAdi }}" style="{{ $kucukAlan }};text-align:center;padding:.28rem .2rem">
                            </td>
                        @endforeach
                        <td style="text-align:center;white-space:nowrap">
                            <span class="acil-pill {{ $pillCls }}">%{{ $s['risk_yuzde'] }} · {{ $s['seviye'] }}</span>
                        </td>
                        <td style="text-align:right">
                            <x-filament::button size="xs" color="danger" outlined wire:click="kaiserSatirSil({{ $kIdx }})">Sil</x-filament::button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="display:flex;justify-content:flex-end;gap:.5rem;margin-top:.8rem">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">KAISER Puanlarını Kaydet</x-filament::button>
    </div>
</x-filament::section>

{{-- MODÜL 4D: 7 HASTANE BİRİMİNE HAZIR EBYS VERİ TALEP YAZILARI --}}
<x-filament::section icon="heroicon-o-envelope" icon-color="warning" collapsible>
    <x-slot name="heading">7 Hastane Birimine Hazır EBYS Veri Talep Yazıları (Eksik Kapatma Paketi)</x-slot>
    <x-slot name="description">Denetimde tespit edilen tüm açık maddeleri ilgili 7 birime göre gruplar. EBYS'ye yapıştırmak için tek tıkla kopyalayabilir veya resmi antetli A4 PDF olarak indirebilirsiniz.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
            <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="birimTalepPdfIndir()">
                Seçili Birim PDF İndir
            </x-filament::button>
            <x-filament::button size="sm" color="success" icon="heroicon-o-document-duplicate" wire:click="birimTalepPdfIndir('tumu')">
                Tüm 7 Birim Toplu PDF
            </x-filament::button>
        </div>
    </x-slot>

    <div style="margin-bottom:.85rem">
        <label style="{{ $lb }}">Veri İstenecek Hastane Birimini Seçin</label>
        <select wire:model.live="seciliTalepBirimi" style="{{ $alan }}">
            @foreach ($birimTalepleri as $bk => $bv)
                <option value="{{ $bk }}">{{ $bv['birim'] }} ({{ count($bv['maddeler']) }} Talep Maddesi)</option>
            @endforeach
        </select>
    </div>

    @if (is_array($aktifBirim))
        <div x-data="{ kopyalandi: false }" style="border:1px solid rgb(148 163 184 / .3);border-radius:.7rem;padding:.85rem;background:rgb(148 163 184 / .06)">
            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.55rem">
                <div>
                    <strong style="font-size:.88rem">{{ $aktifBirim['birim'] }}</strong>
                    <div style="font-size:.75rem;color:rgb(100 116 139)">{{ $aktifBirim['konu'] }}</div>
                </div>
                <button type="button"
                    x-on:click="navigator.clipboard.writeText($refs.ebysAlan.value); kopyalandi = true; setTimeout(() => kopyalandi = false, 2200)"
                    style="display:inline-flex;align-items:center;gap:.35rem;padding:.4rem .75rem;border-radius:.5rem;border:1px solid #2563eb;background:#2563eb;color:#fff;font-size:.76rem;font-weight:700;cursor:pointer">
                    <span x-show="!kopyalandi">EBYS Metnini Kopyala</span>
                    <span x-show="kopyalandi" x-cloak>✓ Panoya Kopyalandı</span>
                </button>
            </div>
            <textarea x-ref="ebysAlan" readonly rows="13" style="{{ $alan }};font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.78rem;line-height:1.48">{{ $aktifBirim['ebys_metin'] }}</textarea>
        </div>
    @endif
</x-filament::section>
