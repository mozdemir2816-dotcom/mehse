@php
    $b1 = (array) ($this->veri['bolum1_tablolar'] ?? []);
    $ozet = $this->bolum1Ozet;
    $yonetim = (array) ($b1['hastane_yonetimi'] ?? []);
    $binalar = (array) ($b1['tablo3_fiziki']['binalar'] ?? []);
    $otopark = (array) ($b1['tablo3_fiziki']['otopark'] ?? []);
    $bloklar = (array) ($b1['blok_dagilimi'] ?? []);
    $ameliyat = (array) ($b1['ameliyathaneler'] ?? []);
    $ybu = (array) ($b1['yogun_bakimlar'] ?? []);
    $suTank = (array) ($b1['su_depolari'] ?? []);
    $asansorler = (array) ($b1['asansorler'] ?? []);
    $asBloklar = array_keys($ozet['asansor']['blok_dagilimi'] ?? []);
    $qAs = mb_strtolower(trim($this->asansorArama));
@endphp

{{-- BÖLÜM 1 CANLI TUTARLILIK DENETİM PANELİ --}}
<x-filament::section icon="heroicon-o-shield-check" icon-color="primary">
    <x-slot name="heading">Bölüm 1 — Fiziki, Klinik &amp; Envanter Tabloları Canlı Denetimi (12 Başlık)</x-slot>
    <x-slot name="description">Hastane Yönetimi, 6.2 Komisyon, Tablo 3–4, 8.1.4–8.1.8 (Blok/Yatak/Poliklinik/Ameliyathane/YBÜ), 8.1.15 Su Deposu, 8.1.16 KBRN Ünitesi ve 92 Asansör envanteri tek merkezden yönetilir (Word şablonu değiştirilmez).</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
            <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="bolum1PdfIndir">
                Bölüm 1 Raporu (PDF)
            </x-filament::button>
            <x-filament::button size="sm" color="success" icon="heroicon-o-table-cells" wire:click="bolum1ExcelIndir">
                8 Sekmeli Excel (.xlsx)
            </x-filament::button>
            <x-filament::button size="sm" color="info" icon="heroicon-o-check" wire:click="kaydet">
                Tümünü Kaydet
            </x-filament::button>
        </div>
    </x-slot>

    <div class="hap-grid-4" style="margin-bottom:.9rem">
        <div class="hap-stat"><div class="hap-stat-l">Hastane Yönetimi</div><div class="hap-stat-v">{{ $ozet['yonetim_sayisi'] }} Kişi</div></div>
        <div class="hap-stat"><div class="hap-stat-l">Blok Yatak / Poliklinik</div><div class="hap-stat-v">{{ $ozet['blok']['toplam_yatak'] }} / {{ $ozet['blok']['poliklinik_toplam'] }}</div></div>
        <div class="hap-stat"><div class="hap-stat-l">YBÜ Yatak / Ventilatör</div><div class="hap-stat-v">{{ $ozet['ybu']['yatak_toplam'] }} / {{ $ozet['ybu']['ventilator_toplam'] }}</div></div>
        <div class="hap-stat"><div class="hap-stat-l">Asansör (Sedye / Yangın)</div><div class="hap-stat-v">{{ $ozet['asansor']['toplam'] }} ({{ $ozet['asansor']['sedye'] }}/{{ $ozet['asansor']['yangin'] }})</div></div>
    </div>

    <div class="hap-grid-2">
        @foreach ($ozet['uyarilar'] as $u)
            @php
                $renk = match ($u['durum']) { 'ok' => '#16a34a', 'err' => '#dc2626', default => '#d97706' };
                $pill = match ($u['durum']) { 'ok' => 'hap-pill-ok', 'err' => 'hap-pill-err', default => 'hap-pill-warn' };
                $lbl = match ($u['durum']) { 'ok' => '✓ Uyumlu', 'err' => '✕ Hata', default => '! Teyit / Fark' };
            @endphp
            <div style="border:1px solid rgb(148 163 184 / .28);border-left:4px solid {{ $renk }};border-radius:.6rem;padding:.6rem .8rem">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:.4rem;margin-bottom:.2rem">
                    <strong style="font-size:.8rem">{{ $u['bolum'] }}</strong>
                    <span class="acil-pill {{ $pill }}">{{ $lbl }}</span>
                </div>
                <div style="font-size:.76rem;color:rgb(100 116 139)">{{ $u['mesaj'] }}</div>
            </div>
        @endforeach
    </div>
</x-filament::section>

{{-- 1. HASTANE YÖNETİMİ (24 KİŞİ) --}}
<x-filament::section icon="heroicon-o-user-group" icon-color="info" collapsible>
    <x-slot name="heading">1. Hastane Yönetimi ({{ count($yonetim) }} Yönetici) &amp; 6.2 Komisyon Bağlantısı</x-slot>
    <x-slot name="description">Yönetici değişimlerinde buradan güncelleyin. 6.2 HAP Hazırlama Komisyonu'ndaki tüm isimler (Özgür TOPRAK, Fatih AKTAŞ, Hatice DUZ, Sibel YILDIZ KEKİLLİ vb.) 7. Mevzuat &amp; Komisyon sekmesine aktarılmıştır.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
            <x-filament::button size="xs" color="warning" outlined wire:click="sekmeSec('mevzuat')">6.2 Komisyona Git →</x-filament::button>
            <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="yoneticiEkle">Yönetici Ekle</x-filament::button>
        </div>
    </x-slot>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead><tr><th style="width:65px">No</th><th>Ad Soyad</th><th>Görevi / Unvanı</th><th style="width:55px"></th></tr></thead>
            <tbody>
                @foreach ($yonetim as $idx => $y)
                    <tr wire:key="yon-{{ $idx }}">
                        <td><input type="number" wire:model="veri.bolum1_tablolar.hastane_yonetimi.{{ $idx }}.no" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.bolum1_tablolar.hastane_yonetimi.{{ $idx }}.ad_soyad" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.bolum1_tablolar.hastane_yonetimi.{{ $idx }}.gorev" style="{{ $kucukAlan }}"></td>
                        <td style="text-align:right"><x-filament::button size="xs" color="danger" outlined wire:click="yoneticiSil({{ $idx }})">Sil</x-filament::button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament::section>

{{-- 2. TABLO 3 FİZİKİ BİLGİLER & OTOPARK --}}
<x-filament::section icon="heroicon-o-building-office" icon-color="success" collapsible collapsed>
    <x-slot name="heading">2. 8.1.2 Tablo 3 — Hastane Binaları Fiziki Bilgileri (Kapalı: {{ number_format($ozet['tablo3']['kapali_m2'], 0, ',', '.') }} m² · Otopark: {{ number_format($ozet['tablo3']['otopark_toplam_adet'], 0, ',', '.') }} Araç)</x-slot>
    <x-slot name="description">Word'deki 3 farklı taban/oturum toplamı (89.380 / 98.490 / 105.670 m²) burada canlı toplanıp karşılaştırılır.</x-slot>

    <div class="hap-grid-4" style="margin-bottom:.8rem">
        <div><label style="{{ $lb }}">Kuzey Enlemi</label><input type="text" wire:model="veri.bolum1_tablolar.tablo3_fiziki.enlem" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Doğu Boylamı</label><input type="text" wire:model="veri.bolum1_tablolar.tablo3_fiziki.boylam" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Ada / Parsel</label><input type="text" wire:model="veri.bolum1_tablolar.tablo3_fiziki.ada_parsel" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Toplam Arsa (m²)</label><input type="number" wire:model="veri.bolum1_tablolar.tablo3_fiziki.toplam_arsa_m2" style="{{ $kucukAlan }}"></div>
    </div>

    <div style="overflow-x:auto;margin-bottom:.85rem">
        <table class="hap-table">
            <thead>
                <tr><th>Bina Adı</th><th style="width:70px">Kat</th><th style="width:110px">Taban (m²)</th><th style="width:110px">Oturum (m²)</th><th style="width:120px">Kapalı (m²)</th><th style="width:85px">Asansör</th><th style="width:85px">Yür. Merd.</th></tr>
            </thead>
            <tbody>
                @foreach ($binalar as $idx => $b)
                    <tr wire:key="t3b-{{ $idx }}">
                        <td><input type="text" wire:model="veri.bolum1_tablolar.tablo3_fiziki.binalar.{{ $idx }}.ad" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model="veri.bolum1_tablolar.tablo3_fiziki.binalar.{{ $idx }}.kat" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.tablo3_fiziki.binalar.{{ $idx }}.taban_m2" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.tablo3_fiziki.binalar.{{ $idx }}.oturum_m2" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.tablo3_fiziki.binalar.{{ $idx }}.kapali_m2" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.tablo3_fiziki.binalar.{{ $idx }}.asansor" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model="veri.bolum1_tablolar.tablo3_fiziki.binalar.{{ $idx }}.yuruyen_merdiven" style="{{ $kucukAlan }}"></td>
                    </tr>
                @endforeach
                <tr style="font-weight:800;background:rgb(148 163 184 / .12)">
                    <td>HESAPLANAN TOPLAM</td>
                    <td>—</td>
                    <td>{{ number_format($ozet['tablo3']['taban_m2'], 0, ',', '.') }}</td>
                    <td>{{ number_format($ozet['tablo3']['oturum_m2'], 0, ',', '.') }}</td>
                    <td>{{ number_format($ozet['tablo3']['kapali_m2'], 0, ',', '.') }}</td>
                    <td>{{ $ozet['tablo3']['asansor'] }}</td>
                    <td>{{ $ozet['tablo3']['yuruyen'] }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <h4 style="font-size:.8rem;font-weight:800;color:#2563eb;margin:.3rem 0 .45rem">Otopark Kapasitesi (Toplam: {{ number_format($ozet['tablo3']['otopark_toplam_m2'], 0, ',', '.') }} m² · {{ number_format($ozet['tablo3']['otopark_toplam_adet'], 0, ',', '.') }} Araç)</h4>
    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead><tr><th>Bina</th><th>Kapalı (m²)</th><th>Kapalı (Adet)</th><th>Açık (m²)</th><th>Açık (Adet)</th></tr></thead>
            <tbody>
                @foreach ($otopark as $idx => $o)
                    <tr wire:key="oto-{{ $idx }}">
                        <td style="font-weight:600">{{ $o['bina'] ?? '' }}</td>
                        <td><input type="number" wire:model="veri.bolum1_tablolar.tablo3_fiziki.otopark.{{ $idx }}.kapali_m2" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.tablo3_fiziki.otopark.{{ $idx }}.kapali_adet" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model="veri.bolum1_tablolar.tablo3_fiziki.otopark.{{ $idx }}.acik_m2" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.tablo3_fiziki.otopark.{{ $idx }}.acik_adet" style="{{ $kucukAlan }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament::section>

{{-- 3. TABLO 4 + 8.1.4 + 8.1.5 + 8.1.6 BLOK YATAK & POLİKLİNİK + 8.1.7 AMELİYATHANELER --}}
<x-filament::section icon="heroicon-o-squares-2x2" icon-color="warning" collapsible>
    <x-slot name="heading">3. Tablo 4 &amp; 8.1.4–8.1.7 — Blok Yatak ({{ $ozet['blok']['toplam_yatak'] }}), Poliklinik ({{ $ozet['blok']['poliklinik_toplam'] }}) &amp; Ameliyathane ({{ $ozet['ameliyathane']['toplam_oda'] }})</x-slot>
    <x-slot name="description">Blok bazlı Yatak = Klinik + YBÜ formülü anlık denetlenir (E Blok 71 olarak düzeltilmiş, Poliklinik 614 hatası 307 olarak sabitlenmiştir).</x-slot>

    <div style="overflow-x:auto;margin-bottom:1rem">
        <table class="hap-table">
            <thead>
                <tr><th>Blok / Hastane</th><th style="width:90px">Toplam Ytk.</th><th style="width:80px">YBÜ</th><th style="width:85px">Klinik</th><th style="width:80px">Oda</th><th style="width:80px">1 Ytk.</th><th style="width:80px">2 Ytk.</th><th style="width:90px">Poliklinik</th></tr>
            </thead>
            <tbody>
                @foreach ($bloklar as $idx => $bl)
                    @php $hatali = ((int) ($bl['ybu_yatak'] ?? 0) + (int) ($bl['klinik_yatak'] ?? 0)) !== (int) ($bl['toplam_yatak'] ?? 0); @endphp
                    <tr wire:key="blk-{{ $idx }}" style="{{ $hatali ? 'background:rgb(220 38 38 / .08)' : '' }}">
                        <td style="font-weight:700">{{ $bl['blok'] ?? '' }}</td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.blok_dagilimi.{{ $idx }}.toplam_yatak" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.blok_dagilimi.{{ $idx }}.ybu_yatak" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.blok_dagilimi.{{ $idx }}.klinik_yatak" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.blok_dagilimi.{{ $idx }}.oda_sayisi" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model="veri.bolum1_tablolar.blok_dagilimi.{{ $idx }}.tek_oda" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model="veri.bolum1_tablolar.blok_dagilimi.{{ $idx }}.cift_oda" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.blok_dagilimi.{{ $idx }}.poliklinik_oda" style="{{ $kucukAlan }}"></td>
                    </tr>
                @endforeach
                <tr style="font-weight:800;background:rgb(148 163 184 / .12)">
                    <td>TOPLAM</td>
                    <td>{{ $ozet['blok']['toplam_yatak'] }}</td>
                    <td>{{ $ozet['blok']['ybu_yatak'] }}</td>
                    <td>{{ $ozet['blok']['klinik_yatak'] }}</td>
                    <td>{{ $ozet['blok']['oda_toplam'] }}</td>
                    <td>—</td>
                    <td>—</td>
                    <td>{{ $ozet['blok']['poliklinik_toplam'] }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <h4 style="font-size:.8rem;font-weight:800;color:#2563eb;margin:.4rem 0 .45rem">8.1.7 Ameliyathaneler ({{ $ozet['ameliyathane']['toplam_oda'] }} Salon · {{ $ozet['ameliyathane']['aktif'] }} Aktif / {{ $ozet['ameliyathane']['pasif'] }} Pasif)</h4>
    <div style="overflow-x:auto;margin-bottom:.85rem">
        <table class="hap-table">
            <thead><tr><th>Ameliyathane</th><th style="width:85px">Toplam</th><th style="width:85px">Aktif</th><th style="width:85px">Pasif</th><th>Bina / Kanat</th><th style="width:120px">Kat</th></tr></thead>
            <tbody>
                @foreach ($ameliyat as $idx => $a)
                    <tr wire:key="aml-{{ $idx }}">
                        <td><input type="text" wire:model="veri.bolum1_tablolar.ameliyathaneler.{{ $idx }}.ad" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.ameliyathaneler.{{ $idx }}.toplam_oda" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.ameliyathaneler.{{ $idx }}.aktif" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.ameliyathaneler.{{ $idx }}.pasif" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.bolum1_tablolar.ameliyathaneler.{{ $idx }}.bina_kanat" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.bolum1_tablolar.ameliyathaneler.{{ $idx }}.kat" style="{{ $kucukAlan }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <h4 style="font-size:.8rem;font-weight:800;color:#2563eb;margin:.4rem 0 .45rem">Tablo 4 Donanım &amp; O₂ Kaynakları (Teyit Alanı)</h4>
    <div class="hap-grid-4">
        <div><label style="{{ $lb }}">Ameliyat Masası</label><input type="number" wire:model="veri.bolum1_tablolar.tablo4_tibbi.ameliyat_masa" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Anestezi Cihazı</label><input type="number" wire:model="veri.bolum1_tablolar.tablo4_tibbi.anestezi_cihaz" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Monitör Sayısı</label><input type="number" wire:model="veri.bolum1_tablolar.tablo4_tibbi.monitor" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Acil Müşahede Yatağı</label><input type="number" wire:model="veri.bolum1_tablolar.tablo4_tibbi.acil_musahede_yatak" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Diyaliz (Normal/İzole/Seyyar)</label><input type="number" wire:model="veri.bolum1_tablolar.tablo4_tibbi.diyaliz_normal" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Tablo 4 O₂ Tank (20 Ton)</label><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.tablo4_tibbi.o2_tank_20t_tablo4" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Tablo 4 O₂ Tank (10 Ton)</label><input type="number" wire:model="veri.bolum1_tablolar.tablo4_tibbi.o2_tank_10t_tablo4" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Tablo 4 O₂ Tüp</label><input type="number" wire:model="veri.bolum1_tablolar.tablo4_tibbi.o2_tup_tablo4" style="{{ $kucukAlan }}"></div>
    </div>
</x-filament::section>

{{-- 4. 8.1.8 YOĞUN BAKIMLAR LİSTESİ --}}
<x-filament::section icon="heroicon-o-heart" icon-color="danger" collapsible>
    <x-slot name="heading">4. 8.1.8 Yoğun Bakımlar Listesi ({{ $ozet['ybu']['birim_sayisi'] }} Birim · {{ $ozet['ybu']['yatak_toplam'] }} Yatak · {{ $ozet['ybu']['ventilator_toplam'] }} Ventilatör)</x-slot>
    <x-slot name="description">Blok/T-kodu uyuşmayan satırlar (C Blok T2 / D Blok T2) kırmızı vurgulanır; doğrudan düzeltebilirsiniz.</x-slot>
    <x-slot name="afterHeader">
        <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="ybuSatirEkle">Satır Ekle</x-filament::button>
    </x-slot>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead><tr><th>Yoğun Bakım Adı</th><th style="width:125px">Seviyesi</th><th>Bulunduğu Yer</th><th style="width:85px">Yatak</th><th style="width:95px">Ventilatör</th><th style="width:55px"></th></tr></thead>
            <tbody>
                @foreach ($ybu as $idx => $y)
                    @php $tHata = str_contains((string) ($y['konum'] ?? ''), 'C Blok T2') || str_contains((string) ($y['konum'] ?? ''), 'D Blok T2'); @endphp
                    <tr wire:key="ybu-{{ $idx }}" style="{{ $tHata ? 'background:rgb(220 38 38 / .09)' : '' }}">
                        <td><input type="text" wire:model="veri.bolum1_tablolar.yogun_bakimlar.{{ $idx }}.adi" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.bolum1_tablolar.yogun_bakimlar.{{ $idx }}.seviye" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model.live.debounce.250ms="veri.bolum1_tablolar.yogun_bakimlar.{{ $idx }}.konum" style="{{ $kucukAlan }};{{ $tHata ? 'border-color:#dc2626' : '' }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.yogun_bakimlar.{{ $idx }}.yatak" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.yogun_bakimlar.{{ $idx }}.ventilator" style="{{ $kucukAlan }}"></td>
                        <td style="text-align:right"><x-filament::button size="xs" color="danger" outlined wire:click="ybuSatirSil({{ $idx }})">Sil</x-filament::button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament::section>

{{-- 5. 8.1.15 SU DEPOSU & 8.1.16 KBRN ÜNİTESİ --}}
<x-filament::section icon="heroicon-o-beaker" icon-color="info" collapsible collapsed>
    <x-slot name="heading">5. 8.1.15 Su Deposu ({{ count($suTank) }} Tank · {{ number_format($ozet['su']['kullanim_m3'], 0, ',', '.') }} m³ Kullanım ≈ {{ $ozet['su']['yeterlilik_saat'] }} Saat) &amp; 8.1.16 KBRN Ünitesi</x-slot>
    <x-slot name="description">Tüm 26 su tankının kullanım/yangın/sığınak ayrımı ve KBRN dekontaminasyon ünitesi sarf-ekipman envanteri.</x-slot>
    <x-slot name="afterHeader">
        <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="suTankEkle">Su Tankı Ekle</x-filament::button>
    </x-slot>

    <div class="hap-grid-4" style="margin-bottom:.8rem">
        <div><label style="{{ $lb }}">Saatlik Tüketim (m³/h)</label><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.su_deposu_ozet.saatlik_tuketim_m3" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Kule Suyu (m³)</label><input type="number" wire:model="veri.bolum1_tablolar.su_deposu_ozet.kule_suyu_m3" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Gri Su Bahçe (m³)</label><input type="number" wire:model="veri.bolum1_tablolar.su_deposu_ozet.gri_su_m3" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Bakım Periyodu</label><input type="text" wire:model="veri.bolum1_tablolar.su_deposu_ozet.bakim_periyodu" style="{{ $kucukAlan }}"></div>
    </div>

    <div style="overflow-x:auto;max-height:320px;overflow-y:auto;margin-bottom:1rem">
        <table class="hap-table">
            <thead><tr><th style="width:55px">No</th><th style="width:115px">Bina</th><th>Depo Adı</th><th style="width:120px">Tür</th><th style="width:110px">Kapasite (m³)</th><th style="width:55px"></th></tr></thead>
            <tbody>
                @foreach ($suTank as $idx => $st)
                    <tr wire:key="su-{{ $idx }}">
                        <td><input type="number" wire:model="veri.bolum1_tablolar.su_depolari.{{ $idx }}.no" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.bolum1_tablolar.su_depolari.{{ $idx }}.bina" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.bolum1_tablolar.su_depolari.{{ $idx }}.depo" style="{{ $kucukAlan }}"></td>
                        <td>
                            <select wire:model.live="veri.bolum1_tablolar.su_depolari.{{ $idx }}.tur" style="{{ $kucukAlan }}">
                                <option value="Kullanım">Kullanım</option>
                                <option value="Yangın">Yangın</option>
                                <option value="Sığınak">Sığınak</option>
                            </select>
                        </td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.bolum1_tablolar.su_depolari.{{ $idx }}.kapasite_m3" style="{{ $kucukAlan }}"></td>
                        <td style="text-align:right"><x-filament::button size="xs" color="danger" outlined wire:click="suTankSil({{ $idx }})">Sil</x-filament::button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <h4 style="font-size:.82rem;font-weight:800;color:#dc2626;margin:.6rem 0 .5rem">8.1.16 KBRN Ünitesi (Dekontaminasyon Donanım &amp; Sorumlular)</h4>
    <div class="hap-grid-4">
        <div><label style="{{ $lb }}">Ünite Durumu</label><input type="text" wire:model="veri.bolum1_tablolar.kbrn_unitesi.durum" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Sorumlu Hekim</label><input type="text" wire:model="veri.bolum1_tablolar.kbrn_unitesi.sorumlu_hekim" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Sorumlu Hemşire</label><input type="text" wire:model="veri.bolum1_tablolar.kbrn_unitesi.sorumlu_hemsire" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Atık Tankı</label><input type="text" wire:model="veri.bolum1_tablolar.kbrn_unitesi.atik_tanki" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Duş Başlığı (Adet)</label><input type="number" wire:model="veri.bolum1_tablolar.kbrn_unitesi.dus_basligi" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">C Tipi Tulum/Çizme (Çift)</label><input type="number" wire:model="veri.bolum1_tablolar.kbrn_unitesi.c_tipi_tulum_cift" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">D Tipi Tulum/Çizme (Çift)</label><input type="number" wire:model="veri.bolum1_tablolar.kbrn_unitesi.d_tipi_tulum_cift" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Temizleme Süngeri</label><input type="text" wire:model="veri.bolum1_tablolar.kbrn_unitesi.temizleme_sungeri" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Yumuşak Fırça</label><input type="text" wire:model.live.debounce.250ms="veri.bolum1_tablolar.kbrn_unitesi.yumusak_firca" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Koruyucu Gözlük (Adet)</label><input type="number" wire:model="veri.bolum1_tablolar.kbrn_unitesi.koruyucu_gozluk" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Yıkama / Transfer Sedyesi</label><input type="number" wire:model="veri.bolum1_tablolar.kbrn_unitesi.yikama_sedyesi" style="{{ $kucukAlan }}"></div>
        <div><label style="{{ $lb }}">Ayakta Yıkanma Paspas</label><input type="number" wire:model="veri.bolum1_tablolar.kbrn_unitesi.ayakta_yikanma_paspas" style="{{ $kucukAlan }}"></div>
    </div>
</x-filament::section>

{{-- 6. A BLOK, B BLOK VE TÜM BLOKLAR ASANSÖR ENVANTERİ (92 ASANSÖR) --}}
<x-filament::section icon="heroicon-o-arrows-up-down" icon-color="primary" collapsible collapsed>
    <x-slot name="heading">6. Asansörler Envanteri — A, B, C, D, E, FTR, TSB &amp; YGAP ({{ count($asansorler) }} Asansör)</x-slot>
    <x-slot name="description">Blok veya göreve (Sedye, Yangın, Ziyaretçi, Ameliyathane) göre anında filtreleyip seri/kimlik/kat bilgilerini düzenleyebilirsiniz.</x-slot>
    <x-slot name="afterHeader">
        <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="asansorEkle">Asansör Ekle</x-filament::button>
    </x-slot>

    <div class="hap-grid-2" style="margin-bottom:.75rem">
        <div>
            <label style="{{ $lb }}">Blok Filtresi</label>
            <select wire:model.live="asansorBlokFiltre" style="{{ $kucukAlan }}">
                <option value="TUMU">Tüm Bloklar ({{ count($asansorler) }} Asansör)</option>
                @foreach ($asBloklar as $bl)
                    <option value="{{ $bl }}">{{ $bl }} ({{ $ozet['asansor']['blok_dagilimi'][$bl] ?? 0 }} Adet)</option>
                @endforeach
            </select>
        </div>
        <div>
            <label style="{{ $lb }}">Ara (Sedye, Yangın, No, Seri No, Mahal)</label>
            <input type="search" wire:model.live.debounce.250ms="asansorArama" placeholder="Örn: Sedye, Yangın, 1A02..." style="{{ $kucukAlan }}">
        </div>
    </div>

    <div style="overflow-x:auto;max-height:420px;overflow-y:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:92px">Blok</th>
                    <th style="width:95px">Asansör No</th>
                    <th style="width:72px">Mac/Tel</th>
                    <th style="width:95px">Seri No</th>
                    <th style="width:110px">Kimlik No</th>
                    <th>Mahal</th>
                    <th>Görevi</th>
                    <th style="width:155px">Çalıştığı Kat</th>
                    <th style="width:50px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($asansorler as $idx => $as)
                    @php
                        $blokUygun = $this->asansorBlokFiltre === 'TUMU' || ($as['blok'] ?? '') === $this->asansorBlokFiltre;
                        $aramaUygun = $qAs === '' || str_contains(mb_strtolower(implode(' ', $as)), $qAs);
                    @endphp
                    @if ($blokUygun && $aramaUygun)
                        <tr wire:key="asn-{{ $idx }}">
                            <td style="font-weight:700;font-size:.73rem">{{ $as['blok'] ?? '' }}</td>
                            <td><input type="text" wire:model="veri.bolum1_tablolar.asansorler.{{ $idx }}.asansor_no" style="{{ $kucukAlan }}"></td>
                            <td><input type="text" wire:model="veri.bolum1_tablolar.asansorler.{{ $idx }}.mac_tel" style="{{ $kucukAlan }}"></td>
                            <td><input type="text" wire:model="veri.bolum1_tablolar.asansorler.{{ $idx }}.seri_no" style="{{ $kucukAlan }}"></td>
                            <td><input type="text" wire:model="veri.bolum1_tablolar.asansorler.{{ $idx }}.kimlik_no" style="{{ $kucukAlan }}"></td>
                            <td><input type="text" wire:model="veri.bolum1_tablolar.asansorler.{{ $idx }}.mahal" style="{{ $kucukAlan }}"></td>
                            <td><input type="text" wire:model="veri.bolum1_tablolar.asansorler.{{ $idx }}.gorevi" style="{{ $kucukAlan }}"></td>
                            <td><input type="text" wire:model="veri.bolum1_tablolar.asansorler.{{ $idx }}.katlar" style="{{ $kucukAlan }}"></td>
                            <td style="text-align:right"><x-filament::button size="xs" color="danger" outlined wire:click="asansorSil({{ $idx }})">Sil</x-filament::button></td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="display:flex;justify-content:flex-end;margin-top:.8rem">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Bölüm 1 Tablolarını Kaydet</x-filament::button>
    </div>
</x-filament::section>

@include('filament.pages.partials.hap-sekme-filo-kan')
