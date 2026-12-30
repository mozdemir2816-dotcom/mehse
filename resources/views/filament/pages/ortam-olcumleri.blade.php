@php
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    $girdi = 'width:100%;padding:.4rem .55rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        İşyerinde risk değerlendirmesine göre yapılması gereken ortam ölçümlerini (gürültü, toz,
        aydınlatma, termal konfor, kimyasal maruziyet vb.) listeleyin; her ölçüm için tarih,
        laboratuvar, ölçülen/sınır değer ve sonucu girin. Sonraki ölçüm tarihi periyoda göre
        otomatik hesaplanır.
    </p>

    <x-filament::section icon="heroicon-o-beaker" icon-color="primary">
        <x-slot name="heading">Firma</x-slot>
        <select wire:model.live="firmaId" style="{{ $girdi }};max-width:420px">
            <option value="">— Firma seçin —</option>
            @foreach ($this->firmalar as $id => $ad)
                <option value="{{ $id }}">{{ $ad }}</option>
            @endforeach
        </select>
    </x-filament::section>

    @if ($this->firma)
        @php
            $terminEtiket = config('isg.ortam_olcum.termin_durumlari');
            $terminRenk = ['guncel' => 'rgb(22 163 74 / .55)', 'yaklasan' => 'rgb(245 158 11 / .6)', 'gecikmis' => 'rgb(220 38 38 / .6)', 'olculmedi' => 'rgb(107 114 128 / .45)'];
            $terminler = collect($satirlar)->map(fn ($s) => \App\Models\OrtamOlcumu::terminDurumu($s));
            $sonucSay = collect($satirlar)->countBy(fn ($s) => $s['sonuc'] ?? 'bekliyor');
        @endphp

        @if (count($satirlar))
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:.75rem">
                @foreach ([
                    ['Toplam ölçüm', count($satirlar), 'inherit'],
                    ['Güncel', $terminler->filter(fn ($t) => $t === 'guncel')->count(), '#15803d'],
                    ['Yaklaşan', $terminler->filter(fn ($t) => $t === 'yaklasan')->count(), '#b45309'],
                    ['Gecikmiş', $terminler->filter(fn ($t) => $t === 'gecikmis')->count(), '#dc2626'],
                    ['Ölçülmedi', $terminler->filter(fn ($t) => $t === 'olculmedi')->count(), 'rgb(107 114 128)'],
                    ['Sınır değer aşımı', $sonucSay['asim'] ?? 0, '#dc2626'],
                ] as [$ad, $sayi, $renk])
                    <div style="{{ $kutu }};padding:.7rem 1rem">
                        <div class="mehse-soluk">{{ $ad }}</div>
                        <div style="font-size:1.4rem;font-weight:700;color:{{ $sayi > 0 ? $renk : 'inherit' }}">{{ $sayi }}</div>
                    </div>
                @endforeach
            </div>

            @if (($sonucSay['asim'] ?? 0) > 0)
                <div style="border:1px solid rgb(220 38 38 / .35);background:rgb(254 242 242 / .85);border-radius:.75rem;padding:.75rem 1rem;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem">
                    <div style="font-size:.84rem;color:var(--mt-tehlike-koyu, #991b1b)">
                        <strong>{{ $sonucSay['asim'] }} ölçümde sınır değer aşımı tespit edildi.</strong>
                        <span style="opacity:.85">6331 m.10 kapsamında düzeltici faaliyet başlatıp Onaylı Deftere işleyebilirsiniz.</span>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                        <x-filament::button size="xs" color="danger" icon="heroicon-o-wrench-screwdriver" wire:click="asimlariDofaAktar">
                            Aşımlardan DÖF Oluştur
                        </x-filament::button>
                        <x-filament::button size="xs" color="gray" icon="heroicon-o-book-open" wire:click="asimlariDeftereAktar">
                            Onaylı Deftere İşle
                        </x-filament::button>
                    </div>
                </div>
            @endif
        @endif

        {{-- KATALOG + SERBEST EKLEME --}}
        <x-filament::section icon="heroicon-o-plus-circle" icon-color="gray" collapsible collapsed>
            <x-slot name="heading">Ölçüm Ekle</x-slot>

            <div style="display:flex;flex-direction:column;gap:.5rem">
                @foreach ($this->katalog as $grup => $maddeler)
                    <div style="{{ $kutu }}">
                        <div style="font-weight:600;font-size:.85rem;margin-bottom:.5rem">{{ $grup }}</div>
                        <div style="display:flex;flex-wrap:wrap;gap:.4rem">
                            @foreach ($maddeler as $m)
                                <x-filament::button size="xs" color="gray" icon="heroicon-o-plus"
                                    wire:click="katalogdanEkle('{{ addslashes($grup) }}', '{{ addslashes($m['ad']) }}')">
                                    {{ $m['ad'] }} <span style="opacity:.6">· önerilen {{ $m['periyot_ay'] }} ay</span>
                                </x-filament::button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="mehse-metin-soluk" style="font-size:.78rem;margin-top:.5rem">
                Katalogdaki süreler <b>önerilen sıklıktır</b>. Mevzuatta ortam ölçümü için genel ve sabit bir periyot yoktur;
                sıklık risk değerlendirmesine ve önceki ölçüm sonucuna göre belirlenir. Periyodu satırda değiştirebilirsiniz.
            </p>

            <div style="{{ $kutu }};margin-top:.75rem;display:grid;grid-template-columns:2fr 1.5fr .8fr auto;gap:.5rem;align-items:end">
                <div>
                    <label style="font-size:.78rem;font-weight:600">Ölçüm parametresi (serbest)</label>
                    <input type="text" wire:model="yeniParametre" style="{{ $girdi }}" placeholder="örn. Kaynak Dumanı - Kaynakhane">
                </div>
                <div>
                    <label style="font-size:.78rem;font-weight:600">Grup</label>
                    <input type="text" wire:model="yeniGrup" style="{{ $girdi }}" placeholder="Diğer">
                </div>
                <div>
                    <label style="font-size:.78rem;font-weight:600">Periyot (ay, öneri)</label>
                    <input type="number" min="1" wire:model="yeniPeriyot" style="{{ $girdi }}">
                </div>
                <x-filament::button size="sm" wire:click="serbestOlcumEkle">Ekle</x-filament::button>
            </div>
        </x-filament::section>

        {{-- ÖLÇÜM LİSTESİ --}}
        <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
            <x-slot name="heading">Ölçüm Listesi ({{ count($satirlar) }})</x-slot>
            <x-slot name="description">Değişiklikleri kaydetmek için sağ üstteki “Kaydet” butonunu kullanın.</x-slot>

            @if (count($satirlar) === 0)
                <p style="color:rgb(107 114 128);font-size:.85rem">Yukarıdan ölçüm ekleyin.</p>
            @else
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.8rem;min-width:1000px">
                        <thead>
                            <tr style="text-align:left;background:rgb(107 114 128 / .08)">
                                <th style="padding:.5rem">Parametre</th>
                                <th style="padding:.5rem;width:130px">Bölge / Ölçüm Noktası</th>
                                <th style="padding:.5rem;width:64px" title="Önerilen sıklık; risk değerlendirmesine göre değiştirilebilir">Periyot (ay)*</th>
                                <th style="padding:.5rem;width:130px">Ölçüm Tarihi</th>
                                <th style="padding:.5rem;width:150px">Laboratuvar / Rapor No</th>
                                <th style="padding:.5rem;width:150px">Ölçülen / Sınır / Birim</th>
                                <th style="padding:.5rem;width:140px">Sonuç</th>
                                <th style="padding:.5rem;width:130px">Sonraki Ölçüm</th>
                                <th style="padding:.5rem;width:90px">Durum</th>
                                <th style="padding:.5rem"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($satirlar as $i => $s)
                                <tr style="border-top:1px solid rgb(107 114 128 / .18)">
                                    <td style="padding:.4rem">
                                        <div style="font-weight:600">{{ $s['parametre'] }}</div>
                                        <div style="color:rgb(107 114 128);font-size:.75rem">{{ $s['grup'] }}</div>
                                    </td>
                                    <td style="padding:.4rem"><input type="text" wire:model.blur="satirlar.{{ $i }}.bolge" aria-label="Bölge / ölçüm noktası" style="{{ $girdi }}">
                                        <input type="text" wire:model.blur="satirlar.{{ $i }}.calisan_ad" placeholder="Kişi (kişisel ölçüm)" aria-label="Ölçüm yapılan kişi" style="{{ $girdi }};margin-top:.2rem">
                                    </td>
                                    <td style="padding:.4rem"><input type="number" min="1" wire:model.blur="satirlar.{{ $i }}.periyot_ay" style="{{ $girdi }}"></td>
                                    <td style="padding:.4rem"><input type="date" wire:model.blur="satirlar.{{ $i }}.olcum_tarihi" style="{{ $girdi }}"></td>
                                    <td style="padding:.4rem">
                                        <input type="text" wire:model.blur="satirlar.{{ $i }}.laboratuvar" placeholder="Yetkili laboratuvar" style="{{ $girdi }};margin-bottom:.2rem">
                                        <input type="text" wire:model.blur="satirlar.{{ $i }}.yetki_no" placeholder="TÜRKAK / İSGÜM Yetki No" style="{{ $girdi }};margin-bottom:.2rem">
                                        <input type="text" wire:model.blur="satirlar.{{ $i }}.rapor_no" placeholder="Rapor no" style="{{ $girdi }}">
                                        <div style="display:flex;gap:.35rem;align-items:center;margin-top:.25rem;flex-wrap:wrap">
                                            <button type="button" wire:click="mountAction('labRaporuYukle', { index: {{ $i }} })"
                                                style="font-size:.7rem;font-weight:600;color:var(--mt-vurgu, #1D4ED8);background:none;border:none;cursor:pointer;padding:0">
                                                📎 {{ filled($s['rapor_dosyasi'] ?? null) ? 'Lab PDF Değiştir' : 'Lab PDF Yükle' }}
                                            </button>
                                            @if (filled($s['rapor_dosyasi'] ?? null))
                                                <button type="button" wire:click="labRaporuIndir({{ $i }})"
                                                    style="font-size:.7rem;font-weight:700;color:var(--mt-basari, #15803D);background:none;border:none;cursor:pointer;padding:0">
                                                    ⬇ PDF İndir
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                    <td style="padding:.4rem">
                                        <div style="display:flex;gap:.2rem">
                                            <input type="text" wire:model.blur="satirlar.{{ $i }}.olculen_deger" placeholder="Ölçülen" style="{{ $girdi }}">
                                            <input type="text" wire:model.blur="satirlar.{{ $i }}.sinir_deger" placeholder="Sınır" style="{{ $girdi }}">
                                        </div>
                                        <input type="text" wire:model.blur="satirlar.{{ $i }}.birim" placeholder="Birim (dB(A), mg/m³ ...)" style="{{ $girdi }};margin-top:.2rem">
                                        <input type="text" wire:model.blur="satirlar.{{ $i }}.belirsizlik" placeholder="Belirsizlik (±)" aria-label="Ölçüm belirsizliği" style="{{ $girdi }};margin-top:.2rem">
                                    </td>
                                    <td style="padding:.4rem">
                                        <select wire:model.blur="satirlar.{{ $i }}.sonuc" style="{{ $girdi }}">
                                            @foreach ($this->sonuclar as $anahtar => $etiket)
                                                <option value="{{ $anahtar }}">{{ $etiket }}</option>
                                            @endforeach
                                        </select>
                                        @php
                                            $gurultu = \App\Models\OrtamOlcumu::gurultuMu($s['birim'] ?? null, $s['parametre'] ?? null)
                                                && ! str_contains(mb_strtolower((string) ($s['birim'] ?? ''), 'UTF-8'), 'db(c)')
                                                    ? \App\Models\OrtamOlcumu::gurultuEylemSeviyesi($s['olculen_deger'] ?? null)
                                                    : null;
                                        @endphp
                                        @if ($gurultu && $gurultu['kod'] !== 'uygun')
                                            <div style="font-size:.72rem;margin-top:.25rem" title="{{ $gurultu['aksiyon'] }}">{{ $gurultu['etiket'] }}</div>
                                        @endif
                                    </td>
                                    <td style="padding:.4rem">
                                        <input type="date" wire:model.blur="satirlar.{{ $i }}.sonraki_olcum_tarihi" style="{{ $girdi }}">
                                        <div class="mehse-soluk">boş = otomatik</div>
                                    </td>
                                    <td style="padding:.4rem">
                                        <span style="font-size:.75rem;padding:.1rem .5rem;border-radius:999px;white-space:nowrap;border:1px solid {{ $terminRenk[$terminler[$i]] }}">{{ $terminEtiket[$terminler[$i]] }}</span>
                                    </td>
                                    <td style="padding:.4rem;text-align:center;white-space:nowrap">
                                        @if (($s['sonuc'] ?? '') === 'asim')
                                            <x-filament::button size="xs" color="danger" icon="heroicon-o-wrench-screwdriver" wire:click="asimlariDofaAktar({{ $i }})" title="Bu aşımı DÖF Oluştur'a aktar">DÖF</x-filament::button>
                                            <x-filament::button size="xs" color="gray" icon="heroicon-o-book-open" wire:click="asimlariDeftereAktar({{ $i }})" title="Bu aşımı Onaylı Deftere işle">Defter</x-filament::button>
                                        @endif
                                        @if (filled($s['olcum_tarihi'] ?? null))
                                            <x-filament::button size="xs" color="gray" icon="heroicon-o-arrow-path" wire:click="yeniOlcum({{ $i }})" title="Mevcut sonucu geçmişe al, yeni ölçüm gir">Yeni ölçüm</x-filament::button>
                                        @endif
                                        <button type="button" wire:click="olcumSil({{ $i }})" wire:confirm="Bu ölçüm satırı (geçmişiyle birlikte) silinsin mi?"
                                            style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer;font-size:1rem">✕</button>
                                    </td>
                                </tr>
                                @if (! empty($s['gecmis']))
                                    <tr>
                                        <td colspan="10" style="padding:0 .4rem .5rem">
                                            <details class="mehse-soluk">
                                                <summary style="cursor:pointer">Önceki ölçümler ({{ count($s['gecmis']) }})</summary>
                                                <table style="width:100%;border-collapse:collapse;margin-top:.3rem">
                                                    @foreach (array_reverse($s['gecmis']) as $g)
                                                        <tr>
                                                            <td style="padding:.2rem .4rem">{{ filled($g['olcum_tarihi'] ?? null) ? \Illuminate\Support\Carbon::parse($g['olcum_tarihi'])->format('d.m.Y') : '—' }}</td>
                                                            <td style="padding:.2rem .4rem">{{ $g['olculen_deger'] ?? '—' }} {{ $g['birim'] ?? '' }} (sınır {{ $g['sinir_deger'] ?? '—' }})</td>
                                                            <td style="padding:.2rem .4rem">{{ $this->sonuclar[$g['sonuc'] ?? 'bekliyor'] ?? '' }}</td>
                                                            <td style="padding:.2rem .4rem">{{ $g['laboratuvar'] ?? '' }} {{ filled($g['rapor_no'] ?? null) ? '· '.$g['rapor_no'] : '' }}</td>
                                                        </tr>
                                                    @endforeach
                                                </table>
                                            </details>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div style="margin-top:1rem">
                <label style="font-size:.8rem;font-weight:600">Genel Not</label>
                <input type="text" wire:model.blur="genelNot" style="{{ $girdi }}" placeholder="örn. Ölçümleri yapan laboratuvar akreditasyon no; risk değerlendirmesi referansı">
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
