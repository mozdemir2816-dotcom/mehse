@php
    $ik = (array) ($this->veri['ik_personel_tablolari'] ?? []);
    $ikOzet = $this->ikOzet;
    $qHekim = mb_strtolower(trim($this->ikBransArama));
    $gsmRapor = $this->gsmDenetimSonucu;
@endphp

{{-- MODÜL 2: 6 AYLIK İK EXCEL İÇE AKTARMA, BOZUK GSM YAKALAMA & KVKK MASKELİ EXCEL --}}
<x-filament::section icon="heroicon-o-users" icon-color="info" collapsible>
    <x-slot name="heading">Modül 2 — 6 Aylık İK Personel &amp; Branş İstatistikleri (Yön. Md. 15 · Sayım: {{ $ik['sayim_tarihi'] ?? '—' }})</x-slot>
    <x-slot name="description">Temmuz ve Ocak 6 aylık güncellemelerinde İK'dan gelen 5 sekmeli istatistik Excel'ini tek tıkla içe aktarın veya Bölüm 5 Personel İletişim Excel'indeki bozuk GSM numaralarını yakalayıp KVKK maskeli Excel indirin.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
            <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="ikPdfIndir">
                Personel &amp; Branş PDF
            </x-filament::button>
            <x-filament::button size="xs" color="success" icon="heroicon-o-table-cells" wire:click="ikExcelIndir">
                5 Sekmeli İK Excel
            </x-filament::button>
            <x-filament::button size="xs" color="warning" outlined wire:click="ikOzetiEnvantereEsitle">
                Toplamları Yukarıya Eşitle
            </x-filament::button>
        </div>
    </x-slot>

    <div class="hap-grid-4" style="margin-bottom:.9rem">
        <div class="hap-stat"><div class="hap-stat-l">İK Genel Toplam (Kamu + İSS)</div><div class="hap-stat-v">{{ number_format($ikOzet['genel_toplam'], 0, ',', '.') }}</div><div style="font-size:.71rem;color:rgb(100 116 139)">{{ number_format($ikOzet['kamu_toplam'], 0, ',', '.') }} Kamu + {{ number_format($ikOzet['iss_toplam'], 0, ',', '.') }} İSS</div></div>
        <div class="hap-stat"><div class="hap-stat-l">8.1.26 Aktif Hekim</div><div class="hap-stat-v">{{ number_format($ikOzet['hekim_toplam'], 0, ',', '.') }}</div><div style="font-size:.71rem;color:rgb(100 116 139)">{{ $ikOzet['hekim_satir'] }} branş/unvan satırı</div></div>
        <div class="hap-stat"><div class="hap-stat-l">Hekim Dışı Sağlık</div><div class="hap-stat-v">{{ number_format($ikOzet['hekim_disi_toplam'], 0, ',', '.') }}</div><div style="font-size:.71rem;color:rgb(100 116 139)">{{ $ikOzet['hekim_disi_satir'] }} branş satırı</div></div>
        <div class="hap-stat"><div class="hap-stat-l">GİH/THS &amp; Sürekli İşçi</div><div class="hap-stat-v">{{ $ikOzet['gih_toplam'] }} / {{ $ikOzet['isci_toplam'] }}</div><div style="font-size:.71rem;color:{{ $ikOzet['panel_uyumlu'] ? '#15803d' : '#d97706' }}">{{ $ikOzet['panel_uyumlu'] ? '✓ Envanterle Uyumlu' : '! Eşitleme Gerekli' }}</div></div>
    </div>

    {{-- İKİ HIZLI EXCEL YÜKLEME KUTUSU --}}
    <div class="hap-grid-2" style="margin-bottom:1rem">
        <div style="padding:.8rem;border-radius:.7rem;border:1.5px dashed rgb(37 99 235 / .4);background:rgb(37 99 235 / .04)">
            <div style="font-weight:700;font-size:.82rem;margin-bottom:.25rem">A. 5 Sekmeli İK İstatistik Excel'i İçe Aktar</div>
            <div style="font-size:.74rem;color:rgb(100 116 139);margin-bottom:.55rem">Yukarıdaki "5 Sekmeli İK Excel" şablonunu İK'ya doldurtup geri yükleyin; tüm branş/ünvan tabloları ve genel personel sayıları güncellenir.</div>
            <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center">
                <input type="file" wire:model="yuklenecekIkExcel" accept=".xlsx" style="font-size:.78rem">
                <x-filament::button size="xs" color="primary" wire:click="ikIstatistikExcelYukle" wire:loading.attr="disabled">İçe Aktar</x-filament::button>
            </div>
            @error('yuklenecekIkExcel') <div style="color:#dc2626;font-size:.75rem;margin-top:.3rem">{{ $message }}</div> @enderror
        </div>

        <div style="padding:.8rem;border-radius:.7rem;border:1.5px dashed rgb(217 119 6 / .45);background:rgb(217 119 6 / .05)">
            <div style="font-weight:700;font-size:.82rem;margin-bottom:.25rem">B. Bölüm 5 İletişim Excel'inde Bozuk GSM Yakala + KVKK Maskele</div>
            <div style="font-size:.74rem;color:rgb(100 116 139);margin-bottom:.55rem">İK'dan gelen ham personel iletişim listesini yükleyin: 10 haneli olmayan bozuk GSM'leri listeler ve dış paylaşım için KVKK maskeli Excel indirir.</div>
            <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center">
                <input type="file" wire:model="yuklenecekGsmExcel" accept=".xlsx" style="font-size:.78rem">
                <x-filament::button size="xs" color="warning" wire:click="gsmDenetleVeKvkkIndir" wire:loading.attr="disabled">GSM Denetle &amp; KVKK İndir</x-filament::button>
            </div>
            @error('yuklenecekGsmExcel') <div style="color:#dc2626;font-size:.75rem;margin-top:.3rem">{{ $message }}</div> @enderror
        </div>
    </div>

    @if (! empty($gsmRapor))
        <div style="margin-bottom:1rem;padding:.8rem;border-radius:.7rem;border:1px solid rgb(217 119 6 / .4);background:rgb(217 119 6 / .06)">
            <div style="font-weight:700;font-size:.83rem;margin-bottom:.35rem">
                Son GSM Denetimi: {{ $gsmRapor['toplam_satir'] ?? 0 }} Satır ·
                <span style="color:#15803d">{{ $gsmRapor['gecerli_gsm'] ?? 0 }} Geçerli</span> ·
                <span style="color:#dc2626">{{ count($gsmRapor['hatali_gsm'] ?? []) }} Hatalı</span> ·
                <span>{{ $gsmRapor['eksik_gsm'] ?? 0 }} Eksik</span>
            </div>
            @if (! empty($gsmRapor['hatali_gsm']))
                <div style="overflow-x:auto;max-height:200px;overflow-y:auto">
                    <table class="hap-table">
                        <thead><tr><th style="width:65px">Satır</th><th>Ad Soyad</th><th>Hatalı Numara</th><th>Tespit</th></tr></thead>
                        <tbody>
                            @foreach ($gsmRapor['hatali_gsm'] as $hg)
                                <tr><td>{{ $hg['satir'] }}</td><td style="font-weight:600">{{ $hg['ad'] }}</td><td style="font-family:monospace;color:#dc2626">{{ $hg['ham_tel'] }}</td><td style="font-size:.75rem">{{ $hg['neden'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    {{-- 8.1.28 ÜNVAN ÖZET TABLOSU --}}
    <h4 style="font-size:.82rem;font-weight:800;color:#2563eb;margin:.4rem 0 .45rem">8.1.28 Ünvan Bazlı Personel Dağılımı ({{ count($ik['ozet_dagilim'] ?? []) }} Kalem)</h4>
    <div style="overflow-x:auto;margin-bottom:1rem">
        <table class="hap-table">
            <thead><tr><th>Ünvan / Kadro</th><th style="width:140px">Grup</th><th style="width:110px">Adet</th></tr></thead>
            <tbody>
                @foreach ((array) ($ik['ozet_dagilim'] ?? []) as $idx => $r)
                    <tr wire:key="ikoz-{{ $idx }}">
                        <td><input type="text" wire:model="veri.ik_personel_tablolari.ozet_dagilim.{{ $idx }}.unvan" style="{{ $kucukAlan }}"></td>
                        <td>
                            <select wire:model.live="veri.ik_personel_tablolari.ozet_dagilim.{{ $idx }}.grup" style="{{ $kucukAlan }}">
                                <option value="Kamu">Kamu</option>
                                <option value="İSS / Firma">İSS / Firma</option>
                            </select>
                        </td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.ik_personel_tablolari.ozet_dagilim.{{ $idx }}.adet" style="{{ $kucukAlan }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- 8.1.26 BRANŞLARA GÖRE HEKİMLER (ARAMALI) --}}
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;margin:.5rem 0 .45rem">
        <h4 style="font-size:.82rem;font-weight:800;color:#2563eb;margin:0">8.1.26 Branşlara Göre Aktif Hekim Dağılımı ({{ $ikOzet['hekim_satir'] }} Satır · {{ number_format($ikOzet['hekim_toplam'], 0, ',', '.') }} Hekim)</h4>
        <input type="search" wire:model.live.debounce.250ms="ikBransArama" placeholder="Branş veya unvan ara (örn. Acil, Anestezi, Çocuk)..." style="{{ $kucukAlan }};max-width:290px">
    </div>
    <div style="overflow-x:auto;max-height:320px;overflow-y:auto;margin-bottom:1rem">
        <table class="hap-table">
            <thead><tr><th>Uzmanlık / Branş</th><th style="width:210px">Unvan</th><th style="width:95px">Aktif</th></tr></thead>
            <tbody>
                @foreach ((array) ($ik['hekim_branslar'] ?? []) as $idx => $h)
                    @if ($qHekim === '' || str_contains(mb_strtolower(($h['brans'] ?? '').' '.($h['unvan'] ?? '')), $qHekim))
                        <tr wire:key="ikhk-{{ $idx }}">
                            <td style="font-weight:600">{{ $h['brans'] ?? '' }}</td>
                            <td style="font-size:.76rem;color:rgb(100 116 139)">{{ $h['unvan'] ?? '' }}</td>
                            <td><input type="number" wire:model.live.debounce.250ms="veri.ik_personel_tablolari.hekim_branslar.{{ $idx }}.aktif" style="{{ $kucukAlan }}"></td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>

    <div style="display:flex;justify-content:flex-end">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">İK Tablolarını Kaydet</x-filament::button>
    </div>
</x-filament::section>
