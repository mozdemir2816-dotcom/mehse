@php
    $analiz72 = $this->analiz72Saat;
    $protokoller = $this->protokollerAnaliz;
    $ekipmanlar = (array) ($this->veri['oym_ekipmanlari'] ?? []);
    $hazirEkipman = collect($ekipmanlar)->where('durum', 'Hazır')->count();
@endphp

{{-- MODÜL 2: 72 SAAT ÖZ-YETERLİLİK & SURGE KAPASİTE HESAPLAYICISI --}}
<x-filament::section icon="heroicon-o-shield-check" icon-color="{{ ($analiz72['yeterlilik_yuzde'] ?? 0) >= 80 ? 'success' : 'warning' }}">
    <x-slot name="heading">Yönetmelik Md. 1 — İlk 72 Saat Öz-Yeterlilik &amp; Kademeli Surge Kapasitesi (%{{ $analiz72['yeterlilik_yuzde'] ?? 0 }})</x-slot>
    <x-slot name="description">
        Tahmini 72 saatlik aktif kampüs nüfusu: <strong>~{{ number_format((int) ($analiz72['tahmini_kisi'] ?? 0), 0, ',', '.') }} kişi</strong>
        (1.435 hasta + vardiya personeli + refakatçiler) · Kademeli Surge Kapasite: <strong>+{{ $analiz72['toplam_surge'] ?? 0 }} yatak (%{{ $analiz72['surge_yuzde'] ?? 0 }})</strong>.
    </x-slot>

    <div class="hap-grid-2" style="margin-bottom:1rem">
        @foreach ($analiz72['kalemler'] ?? [] as $k)
            @php
                $renk = $k['durum'] === 'ok' ? '#16a34a' : ($k['durum'] === 'warn' ? '#d97706' : '#dc2626');
                $pill = $k['durum'] === 'ok' ? 'hap-pill-ok' : ($k['durum'] === 'warn' ? 'hap-pill-warn' : 'hap-pill-err');
            @endphp
            <div style="border:1px solid rgb(148 163 184 / .28);border-left:4px solid {{ $renk }};border-radius:.65rem;padding:.65rem .8rem">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:.4rem">
                    <strong style="font-size:.83rem">{{ $k['ad'] }}</strong>
                    <span class="acil-pill {{ $pill }}">{{ $k['deger'] }}</span>
                </div>
                <div style="font-size:.74rem;color:rgb(100 116 139);margin-top:.25rem">
                    <strong>Hedef:</strong> {{ $k['hedef'] }} · {{ $k['not'] }}
                </div>
            </div>
        @endforeach
    </div>

    <div class="hap-grid-4" style="margin-bottom:.85rem">
        <div><label style="{{ $lb }}">O₂ Tam Doluluk Yeterliliği (Saat)</label><input type="number" wire:model.live.debounce.300ms="veri.yetmis_iki_saat.o2_yeterlilik_saat" style="{{ $alan }}"></div>
        <div><label style="{{ $lb }}">72 Saat Gıda Stoğu (Öğün · Hedef {{ number_format((int) ($analiz72['hedef_ogun'] ?? 0), 0, ',', '.') }})</label><input type="number" wire:model.live.debounce.300ms="veri.yetmis_iki_saat.gida_ogun_stogu" style="{{ $alan }}"></div>
        <div><label style="{{ $lb }}">Kapalı İçme Suyu (Litre · Hedef {{ number_format((int) ($analiz72['hedef_icme_suyu_l'] ?? 0), 0, ',', '.') }})</label><input type="number" wire:model.live.debounce.300ms="veri.yetmis_iki_saat.icme_suyu_litre_stogu" style="{{ $alan }}"></div>
        <div><label style="{{ $lb }}">Kan &amp; Kan Ürünleri Stoğu (Saat)</label><input type="number" wire:model.live.debounce.300ms="veri.yetmis_iki_saat.kan_stok_saat" style="{{ $alan }}"></div>
        <div><label style="{{ $lb }}">Tıbbi Atık Depolama (Saat)</label><input type="number" wire:model.live.debounce.300ms="veri.yetmis_iki_saat.tibbi_atik_depolama_saat" style="{{ $alan }}"></div>
        <div><label style="{{ $lb }}">Surge: Erken Taburcu (+Yatak)</label><input type="number" wire:model.live.debounce.300ms="veri.yetmis_iki_saat.surge_erken_taburcu_yatak" style="{{ $alan }}"></div>
        <div><label style="{{ $lb }}">Surge: Elektif İptal (+Yatak)</label><input type="number" wire:model.live.debounce.300ms="veri.yetmis_iki_saat.surge_elektif_iptal_yatak" style="{{ $alan }}"></div>
        <div><label style="{{ $lb }}">Surge: Sahra / Ek Alan (+Yatak)</label><input type="number" wire:model.live.debounce.300ms="veri.yetmis_iki_saat.surge_sahra_alan_yatak" style="{{ $alan }}"></div>
        <div style="grid-column:1 / -1">
            <label style="{{ $lb }}">Frigorifik (Soğutmalı) Geçici Morg / Konteyner Protokol Durumu</label>
            <input type="text" wire:model.live.debounce.300ms="veri.yetmis_iki_saat.frigorifik_morg_protokol" style="{{ $alan }}">
        </div>
    </div>
    <div style="display:flex;justify-content:flex-end">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">72 Saat Verilerini Kaydet</x-filament::button>
    </div>
</x-filament::section>

{{-- MODÜL 3A: KRİZ HABERLEŞME, SİSMİK İZOLATÖR (B03), HELİPORT & NDK --}}
<x-filament::section icon="heroicon-o-signal" icon-color="danger" collapsible>
    <x-slot name="heading">Kriz Haberleşme (Uydu/Telsiz), Sismik İzolatör Katı (B03), Heliport &amp; Radyasyon (NDK)</x-slot>
    <x-slot name="description">GSM çöküşünde kesintisiz iletişim, deprem sonrası ilk 15 dk sismik izolatör/dilatasyon kontrolü ve Linac/Nükleer Tıp NDK ihbar zinciri.</x-slot>

    <div class="hap-grid-3" style="margin-bottom:.85rem">
        <div><label style="{{ $lb }}">Uydu Telefonu Numarası (GSM Yedeği)</label><input type="text" wire:model="veri.kriz_altyapi.uydu_telefonu_no" style="{{ $alan }}" placeholder="Örn: +8816..."></div>
        <div><label style="{{ $lb }}">AFAD / İl SAKOM Ortak Telsiz Kanalı / Röle</label><input type="text" wire:model="veri.kriz_altyapi.afad_sakom_telsiz_kanali" style="{{ $alan }}" placeholder="Kanal / Frekans / Çağrı Kodu"></div>
        <div><label style="{{ $lb }}">88 Telsiz &amp; Batarya Son Kontrol Tarihi</label><input type="text" wire:model="veri.kriz_altyapi.telsiz_batarya_son_kontrol" style="{{ $alan }}" placeholder="GG.AA.YYYY"></div>
        <div style="grid-column:span 2"><label style="{{ $lb }}">B03 Sismik İzolatör &amp; Dilatasyon Hızlı Kontrol Sorumlusu (BRS/İSS + ÇŞB)</label><input type="text" wire:model="veri.kriz_altyapi.sismik_izolator_sorumlusu" style="{{ $alan }}"></div>
        <div><label style="{{ $lb }}">İzolatör Hedef Kontrol Süresi (dk)</label><input type="number" wire:model="veri.kriz_altyapi.sismik_izolator_kontrol_suresi_dk" style="{{ $alan }}"></div>
        <div><label style="{{ $lb }}">Heliport GPS Koordinatı (EK 4-D)</label><input type="text" wire:model="veri.kriz_altyapi.heliport_koordinat" style="{{ $alan }}"></div>
        <div>
            <label style="{{ $lb }}">Heliport Gece Aydınlatma &amp; İtfaiye Hazırlığı</label>
            <select wire:model="veri.kriz_altyapi.heliport_gece_aydinlatma" style="{{ $alan }}">
                <option value="Hazır / Aktif">Hazır / Aktif</option>
                <option value="Teyit Edilecek">Teyit Edilecek</option>
                <option value="Eksik / Bakımda">Eksik / Bakımda</option>
            </select>
        </div>
        <div><label style="{{ $lb }}">Radyasyon Güvenliği (NDK / TENMAK İhbar — Linac/İyotlu)</label><input type="text" wire:model="veri.kriz_altyapi.radyasyon_ndk_sorumlusu" style="{{ $alan }}"></div>
    </div>
    <div style="display:flex;justify-content:flex-end">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Altyapı Kartını Kaydet</x-filament::button>
    </div>
</x-filament::section>

{{-- MODÜL 3B: EK 4-H PROTOKOLLER & GEÇERLİLİK TAKİBİ --}}
<x-filament::section icon="heroicon-o-document-text" icon-color="warning" collapsible>
    <x-slot name="heading">EK 4-H Protokoller &amp; Karşılıklı Yardım Sözleşmeleri ({{ count($protokoller) }} Protokol)</x-slot>
    <x-slot name="description">Akaryakıt, su/gıda, ilaç, Kızılay kan, frigorifik morg ve komşu hastane protokollerinin imza ve bitiş tarihlerini izleyin.</x-slot>
    <x-slot name="afterHeader">
        <x-filament::button size="sm" color="info" icon="heroicon-o-plus" wire:click="protokolEkle">Protokol Ekle</x-filament::button>
    </x-slot>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th>Protokol Adı</th>
                    <th>Paydaş Kurum / Firma</th>
                    <th style="width:125px">İmza Tarihi</th>
                    <th style="width:125px">Bitiş Tarihi</th>
                    <th style="width:130px">Durum / Kalan</th>
                    <th style="width:55px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($protokoller as $p)
                    @php
                        $idx = $p['index'];
                        $pCls = $p['renk'] === 'ok' ? 'hap-pill-ok' : ($p['renk'] === 'err' ? 'hap-pill-err' : 'hap-pill-warn');
                    @endphp
                    <tr wire:key="prt-{{ $idx }}">
                        <td><input type="text" wire:model="veri.protokoller.{{ $idx }}.ad" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.protokoller.{{ $idx }}.kurum" style="{{ $kucukAlan }}"></td>
                        <td><input type="date" wire:model="veri.protokoller.{{ $idx }}.imza_tarihi" style="{{ $kucukAlan }}"></td>
                        <td><input type="date" wire:model.live="veri.protokoller.{{ $idx }}.bitis_tarihi" style="{{ $kucukAlan }}"></td>
                        <td>
                            @if ($p['kalan_gun'] !== null)
                                <span class="acil-pill {{ $pCls }}">
                                    {{ $p['kalan_gun'] < 0 ? abs($p['kalan_gun']).'g geçti' : $p['kalan_gun'].' gün' }}
                                </span>
                            @else
                                <span class="acil-pill {{ $pCls }}">{{ $p['durum'] ?? 'Tarih yok' }}</span>
                            @endif
                        </td>
                        <td style="text-align:right">
                            <x-filament::button size="xs" color="danger" outlined wire:click="protokolSil({{ $idx }})">Sil</x-filament::button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="display:flex;justify-content:flex-end;margin-top:.8rem">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Protokolleri Kaydet</x-filament::button>
    </div>
</x-filament::section>

{{-- MODÜL 3C: KILAVUZ 3.3 — OYM 15 ZORUNLU FİZİKİ EKİPMAN DENETİMİ --}}
<x-filament::section icon="heroicon-o-wrench-screwdriver" icon-color="info" collapsible collapsed>
    <x-slot name="heading">Kılavuz v2 Md. 3.3 — OYM 15 Zorunlu Fiziki Ekipman Kontrol Listesi ({{ $hazirEkipman }}/{{ count($ekipmanlar) }} Hazır)</x-slot>
    <x-slot name="description">Olay Yönetim Merkezinde daima çalışır ve erişilebilir olması gereken asgari 15 ekipmanın periyodik kontrol çizelgesi.</x-slot>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:45px">No</th>
                    <th>Zorunlu OYM Ekipmanı</th>
                    <th style="width:155px">Durum</th>
                    <th style="width:130px">Son Kontrol</th>
                    <th>Not</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($ekipmanlar as $idx => $ek)
                    <tr wire:key="oymek-{{ $idx }}">
                        <td style="font-weight:700">{{ $ek['no'] ?? ($idx + 1) }}</td>
                        <td style="font-weight:600">{{ $ek['ekipman'] ?? '' }}</td>
                        <td>
                            <select wire:model="veri.oym_ekipmanlari.{{ $idx }}.durum" style="{{ $kucukAlan }}">
                                <option value="Hazır">Hazır ✓</option>
                                <option value="Kontrol Edilecek">Kontrol Edilecek</option>
                                <option value="Eksik">Eksik ✕</option>
                            </select>
                        </td>
                        <td><input type="date" wire:model="veri.oym_ekipmanlari.{{ $idx }}.son_kontrol" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.oym_ekipmanlari.{{ $idx }}.not" style="{{ $kucukAlan }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="display:flex;justify-content:flex-end;margin-top:.8rem">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">OYM Ekipman Listesini Kaydet</x-filament::button>
    </div>
</x-filament::section>

@include('filament.pages.partials.hap-sekme-yora-bakim')
