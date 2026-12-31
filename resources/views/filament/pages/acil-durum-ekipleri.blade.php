@php
    use App\Models\AcilEkipUyesi;
    $firma = $this->firma;
    $o = $this->ozet;
    $girdi = 'padding:.45rem .7rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.85rem';
    $kart = 'border:1px solid rgb(107 114 128 / .2);border-radius:.75rem;padding:.75rem 1rem';
    $th = 'text-align:left;padding:.5rem .6rem;font-size:.75rem;letter-spacing:.05em;text-transform:uppercase;color:rgb(107 114 128);border-bottom:1px solid rgb(107 114 128 / .2)';
    $td = 'padding:.5rem .6rem;border-bottom:1px solid rgb(107 114 128 / .12);vertical-align:top';
    $durumRenk = ['tam' => 'rgb(21 128 61)', 'eksik' => 'rgb(180 83 9)', 'kritik' => 'rgb(220 38 38)'];
    $durumAd = ['tam' => 'Tam', 'eksik' => 'Eksik', 'kritik' => 'Kritik'];
    $belgeRenk = ['gecerli' => 'rgb(21 128 61)', 'yaklasan' => 'rgb(180 83 9)', 'dolmus' => 'rgb(220 38 38)', 'yok' => 'rgb(107 114 128)'];
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <div style="font-size:.85rem;color:rgb(107 114 128);margin-top:-.75rem">Söndürme, kurtarma, koruma, ilk yardım, tahliye ve haberleşme ekipleri ile destek elemanı görevlendirmeleri.</div>

    @if ($this->hekimMi())
        <div style="padding:.65rem .9rem;border-radius:.6rem;background:rgb(37 99 235 / .08);border:1px solid rgb(37 99 235 / .3);font-size:.82rem;color:#1e3a8a">
            🩺 <strong>Salt Okunur Görünüm (İşyeri Hekimi):</strong> Atandığınız işyerlerinin acil durum ekiplerini ve ilkyardımcı kontenjanını inceleyebilir, PDF/Excel çıktılarını indirebilirsiniz.
        </div>
    @endif

    @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'acil_durum_destek'])

    <div style="display:flex;flex-wrap:wrap;gap:.4rem">
        @if ($firma)
            @unless ($this->hekimMi())
                <x-filament::button size="sm" color="warning" icon="heroicon-o-bolt" wire:click="otomatikDagit" wire:loading.attr="disabled" wire:target="otomatikDagit" :disabled="$this->ekipler->isEmpty()"
                    tooltip="Lideri olmayan ekipte ilk asıl üyeyi lider yapar; yedeği olmayan ekibe görevi olmayan çalışanlardan 1 yedek atar">⚡ Otomatik Dağıt & Lider Ata</x-filament::button>
                <x-filament::button size="sm" icon="heroicon-o-user-plus" wire:click="mountAction('uyeEkle')" :disabled="$this->ekipler->isEmpty()">Destek Elemanı Ekle</x-filament::button>
                <x-filament::button size="sm" color="gray" icon="heroicon-o-plus" wire:click="mountAction('yeniEkip')">Yeni Ekip</x-filament::button>
                <x-filament::button size="sm" color="gray" icon="heroicon-o-squares-plus" wire:click="temelEkipler">Temel Ekipleri Oluştur</x-filament::button>
                <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-uturn-left" wire:click="$toggle('silinenlerAcik')">Silinenleri Geri Al</x-filament::button>
            @endunless
            <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="excel">Excel</x-filament::button>
            <x-filament::button size="sm" color="gray" icon="heroicon-o-document-arrow-down" wire:click="pdf">PDF</x-filament::button>
            <x-filament::button size="sm" color="gray" icon="heroicon-o-document-text" wire:click="tebellugPdf" :disabled="$this->ekipler->flatMap->uyeler->isEmpty()"
                tooltip="Her destek elemanı için tek sayfalık görevlendirme ve tebellüğ belgesi (Acil Durumlar Yön. Md.11)">📄 Tebellüğ Belgeleri (PDF)</x-filament::button>
            <x-filament::button size="sm" color="info" icon="heroicon-o-academic-cap" wire:click="destekEgitimTesti"
                tooltip="Acil durum destek ekipleri için 10 soruluk sınav ve cevap anahtarı (PDF)">📝 Destek Ekibi Sınavı (PDF)</x-filament::button>
            <x-filament::button size="sm" color="success" icon="heroicon-o-wrench-screwdriver" wire:click="kurtarmaEnvanteriPdf"
                tooltip="İlkyardımcı yasal kontenjanı ve {{ count($this->kurtarmaAraclari) }} kalem acil durum kurtarma ekipmanları envanter kontrol formu (PDF)">🧰 Kurtarma Araçları Envanteri (PDF)</x-filament::button>
        @endif
    </div>

    <div style="{{ $kart }}">
        <label style="display:block;font-size:.75rem;font-weight:600">İşyeri</label>
        <select wire:model.live="firmaId" style="{{ $girdi }};width:100%;max-width:520px">
            @foreach ($this->firmalar as $id => $ad)<option value="{{ $id }}">{{ $ad }}</option>@endforeach
        </select>
        @if ($firma)
            <div style="font-size:.75rem;color:rgb(107 114 128);margin-top:.4rem">
                <strong>SGK Sicil:</strong> {{ $firma->sgk_sicil_no ?: '—' }} · <strong>Tehlike Sınıfı:</strong> {{ $firma->tehlikeSinifiEtiketi() }} · <strong>Personel:</strong> {{ $o['calisan'] ?: '—' }} · <strong>İSG Uzmanı:</strong> {{ $firma->igu?->ad_soyad ?: '—' }}
                · <a href="{{ \App\Filament\Pages\AcilDurumPlani::getUrl(['firma' => $firma->id]) }}" style="color:rgb(15 118 110);font-weight:600">Acil Durum Planı</a>
            </div>
        @endif
    </div>

    @if (! $firma)
        <x-filament::section><div style="text-align:center;padding:1rem;color:rgb(107 114 128)">Aktif işyeri yok.</div></x-filament::section>
    @else
        <div class="acil-kpi-grid" style="grid-template-columns:repeat(auto-fit,minmax(145px,1fr))">
            @foreach ([
                ['Ekip / Üye', $o['ekip'].' / '.$o['uye'], '#1e3a8a', 'Aktif acil durum ekibi ve görevli'],
                ['Ekip Lideri', $o['lider'].' / '.$o['ekip'], $o['lider'] < $o['ekip'] ? '#b45309' : '#15803d', 'Her ekibe 1 lider'],
                ['Tam Ekip', $o['tam'].' / '.$o['ekip'], $o['tam'] === $o['ekip'] && $o['ekip'] ? '#15803d' : '#b45309', $o['kritik'] ? $o['kritik'].' kritik eksik' : 'Kritik eksik yok'],
                ['Belge Takibi', $o['belge_dolan'].' dolan', $o['belge_dolan'] ? '#dc2626' : ($o['yaklasan'] ? '#b45309' : '#15803d'), $o['yaklasan'].' belge 30 gün içinde doluyor'],
            ] as [$ad, $deger, $renk, $alt])
                <div class="acil-kpi" style="border-top-color:{{ $renk }}">
                    <div class="acil-kpi-lbl">{{ $ad }}</div>
                    <div class="acil-kpi-val" style="font-size:1.3rem;color:{{ $renk }}">{{ $deger }}</div>
                    <div class="acil-kpi-sub">{{ $alt }}</div>
                </div>
            @endforeach
        </div>

        @if ($this->silinenlerAcik)
            <x-filament::section heading="Silinen ekip ve üyeler">
                @php $sil = $this->silinenler; @endphp
                @if ($sil['ekipler']->isEmpty() && $sil['uyeler']->isEmpty())
                    <div style="font-size:.8rem;color:rgb(107 114 128)">Silinen kayıt yok.</div>
                @endif
                @foreach ($sil['ekipler'] as $e)
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:.35rem 0;border-bottom:1px solid rgb(107 114 128 / .12);font-size:.82rem">
                        <span><strong>Ekip:</strong> {{ $e->ad }} <span class="mehse-soluk-metin">· {{ $e->deleted_at->format('d.m.Y H:i') }}</span></span>
                        <x-filament::button size="xs" color="gray" wire:click="geriAl('ekip', {{ $e->id }})">Geri Al</x-filament::button>
                    </div>
                @endforeach
                @foreach ($sil['uyeler'] as $u)
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:.35rem 0;border-bottom:1px solid rgb(107 114 128 / .12);font-size:.82rem">
                        <span><strong>Üye:</strong> {{ $u->ad_soyad }} <span class="mehse-soluk-metin">· {{ $u->ekip?->ad }} · {{ $u->deleted_at->format('d.m.Y H:i') }}</span></span>
                        <x-filament::button size="xs" color="gray" wire:click="geriAl('uye', {{ $u->id }})">Geri Al</x-filament::button>
                    </div>
                @endforeach
            </x-filament::section>
        @endif

        @if (($o['pasif_sayisi'] ?? 0) > 0)
            <div style="border:1px solid rgb(220 38 38 / .5);border-left:4px solid rgb(220 38 38);border-radius:.6rem;padding:.65rem .95rem;background:rgb(254 242 242)">
                <div style="font-weight:700;font-size:.85rem;color:#991b1b;margin-bottom:.25rem">
                    ⛔ Pasif / İşten Ayrılmış Ekip Üyesi Uyarısı ({{ $o['pasif_sayisi'] }} kişi)
                </div>
                <div style="font-size:.78rem;color:#7f1d1d">
                    Aşağıdaki çalışanlar pasife alındığı için yasal asgari ekip sayısından <strong>otomatik düşüldü</strong>. Yerlerine aktif çalışan atayıp bu kayıtları ekipten çıkarın:
                </div>
                <ul style="margin:.3rem 0 0;padding-left:1.1rem;font-size:.78rem;color:#7f1d1d;list-style:disc">
                    @foreach ($o['pasif_uyeler'] as $pu)
                        <li><strong>{{ $pu['ad_soyad'] }}</strong> — {{ $pu['ekip'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($o['oneriler'])
            <div style="border:1px solid rgb(217 119 6 / .5);border-left:4px solid rgb(180 83 9);border-radius:.6rem;padding:.6rem .9rem">
                <div style="font-weight:700;font-size:.85rem;margin-bottom:.3rem">⚠ Kontrol Önerileri</div>
                <ul style="margin:0;padding-left:1.1rem;font-size:.78rem;list-style:disc">
                    @foreach ($o['oneriler'] as $oneri)<li>{{ $oneri }}</li>@endforeach
                </ul>
            </div>
        @endif

        @if ($knt = $this->ilkyardimciKontenjani)
            <div style="border:1px solid {{ $knt['uygun'] ? 'rgb(21 128 61 / .45)' : 'rgb(220 38 38 / .45)' }};border-left:4px solid {{ $knt['uygun'] ? 'rgb(21 128 61)' : 'rgb(220 38 38)' }};border-radius:.6rem;padding:.65rem .95rem;display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap">
                <div style="font-size:.8rem">
                    <strong>🩺 İlkyardımcı Yasal Kontenjan Kontrolü (İlkyardım Yön. m.19):</strong>
                    <span style="font-weight:700;color:{{ $knt['uygun'] ? 'rgb(21 128 61)' : 'rgb(220 38 38)' }}">
                        {{ $knt['gecerli_belgeli'] }} / {{ $knt['zorunlu'] }} geçerli sertifikalı
                    </span>
                    <span class="mehse-soluk">(Atanan asıl: {{ $knt['mevcut_asil'] }} · {{ $knt['sinif_etiket'] }}: her {{ $knt['oran'] }} çalışana 1)</span>
                    <div class="mehse-soluk" style="margin-top:.15rem">{{ $knt['mesaj'] }}</div>
                </div>
                <x-filament::button size="xs" color="gray" icon="heroicon-o-wrench-screwdriver" wire:click="kurtarmaEnvanteriPdf">🧰 Kurtarma Envanteri (PDF)</x-filament::button>
            </div>
        @endif

        {{-- ATAMA YAZISI VE EĞİTİM: üye atanınca / değişince atama yazıları otomatik hazırlanır, ekip eğitimi hatırlatılır --}}
        @if ($this->atamaEgitim)
            <x-filament::section icon="heroicon-o-document-check">
                <x-slot name="heading">Atama yazıları ve eğitim</x-slot>
                <x-slot name="description">Ekip üyesi atanınca ya da değişince atama yazısı otomatik hazırlanır; eğitim belgesi / eğitim kaydı olmayan üyelere ekip eğitimi verilmelidir.</x-slot>
                <table style="width:100%;border-collapse:collapse;font-size:.8rem">
                    @foreach ($this->atamaEgitim as $ekipId => $d)
                        @php $atama = $d['atama']; $egitim = $d['egitim']; @endphp
                        <tr wire:key="atama-egitim-{{ $ekipId }}" style="border-top:1px solid rgb(107 114 128 / .15);vertical-align:top">
                            <td style="padding:.5rem .4rem;font-weight:700;white-space:nowrap">{{ $d['ekip']->ad }}</td>
                            <td style="padding:.5rem .4rem">
                                <span style="font-weight:600;color:{{ $atama['guncel'] ? 'rgb(21 128 61)' : 'rgb(180 83 9)' }}">{{ $atama['guncel'] ? '✓ Atama yazısı güncel' : '⚠ Atama yazısı güncel değil' }}</span>
                                @unless ($atama['guncel'])
                                    <div class="mehse-soluk">
                                        @if (! $atama['var']) Henüz hazırlanmadı.
                                        @else
                                            @if ($atama['eklenen']) {{ implode(', ', $atama['eklenen']) }} eklendi @endif
                                            @if ($atama['cikan']) · {{ implode(', ', $atama['cikan']) }} çıktı @endif
                                        @endif
                                    </div>
                                @endunless
                                <div style="margin-top:.25rem"><x-filament::button size="xs" color="gray" icon="heroicon-o-document-text" wire:click="atamaPdf({{ $ekipId }})">Atama Yazısı (PDF)</x-filament::button></div>
                            </td>
                            <td style="padding:.5rem .4rem">
                                <span style="font-weight:600;color:{{ $egitim['eksik']->isEmpty() ? 'rgb(21 128 61)' : 'rgb(180 83 9)' }}">{{ $egitim['eksik']->isEmpty() ? '✓ Eğitimler tamam' : '⚠ '.$egitim['eksik']->count().' üyenin eğitimi yok' }}</span>
                                @if ($egitim['eksik']->isNotEmpty())
                                    <div class="mehse-soluk">{{ $egitim['eksik']->pluck('ad_soyad')->implode(', ') }}</div>
                                    @php $pl = $d['planli']; @endphp
                                    @if ($pl)
                                        <div style="font-size:.75rem;color:rgb(37 99 235);margin-top:.15rem">📋 Eğitim Katılım'da planlandı: <strong>{{ $pl->belge_no }}</strong> ({{ $pl->katilimciSayisi() }} kişi)</div>
                                    @endif
                                    <div style="margin-top:.25rem;display:flex;gap:.3rem;flex-wrap:wrap">
                                        <x-filament::button tag="a" size="xs" color="warning" icon="heroicon-o-academic-cap" :href="\App\Filament\Pages\EgitimKatilim::getUrl(['firma' => $firma->id, 'baslik' => \App\Support\EkipAtamaEgitim::ACIL[$d['ekip']->tur]['baslik']])">Eğitim Katılım'da aç</x-filament::button>
                                        <x-filament::button tag="a" size="xs" color="gray" icon="heroicon-o-check-circle" :href="\App\Filament\Pages\EgitimYenilemeTakibi::getUrl(['firma' => $firma->id, 'sekme' => 'kayitlar'])">Katılım / Sonuç gir</x-filament::button>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            </x-filament::section>
        @endif

        @if ($this->ekipler->isEmpty())
            <x-filament::section>
                <div style="text-align:center;padding:1rem">
                    <div style="font-weight:700">Bu işyerinde henüz acil durum ekibi yok</div>
                    <div style="font-size:.8rem;color:rgb(107 114 128);margin:.3rem 0 .8rem">Söndürme, kurtarma, koruma, ilk yardım, tahliye ve haberleşme ekiplerini tek tıkla oluşturun.</div>
                    @unless ($this->hekimMi())
                        <x-filament::button size="sm" wire:click="temelEkipler">Temel Ekipleri Oluştur</x-filament::button>
                    @endunless
                </div>
            </x-filament::section>
        @else
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:.6rem">
                @foreach ($this->ekipler as $e)
                    @php $d = $o['durumlar'][$e->id]; @endphp
                    <div wire:key="ekip-{{ $e->id }}" style="{{ $kart }};display:flex;flex-direction:column;gap:.3rem">
                        <div style="display:flex;justify-content:space-between;gap:.4rem;align-items:flex-start">
                            <div>
                                <div style="font-weight:700;font-size:.9rem">{{ $e->ad }}</div>
                                <div class="mehse-soluk">{{ collect([$e->turEtiketi() !== $e->ad ? $e->turEtiketi() : null, $e->yasalOranMetni() ? 'yasal: '.$e->yasalOranMetni() : 'yasal oran yok, öneri'])->filter()->implode(' · ') }}</div>
                            </div>
                            <span style="font-size:.75rem;font-weight:700;padding:.1rem .5rem;border-radius:9999px;color:{{ $durumRenk[$d['durum']] }};background:color-mix(in srgb, {{ $durumRenk[$d['durum']] }} 12%, transparent)">{{ $durumAd[$d['durum']] }}</span>
                        </div>
                        <div style="font-size:.75rem">Asıl: <strong>{{ $d['asil'] }}</strong> · Yedek: <strong>{{ $d['yedek'] }}</strong> · Min: <strong>{{ $d['min'] }}</strong>@if (($d['pasif_sayisi'] ?? 0) > 0) · <span style="color:#dc2626;font-weight:700">{{ $d['pasif_sayisi'] }} pasif</span>@endif</div>
                        <div class="mehse-soluk">Lider: {{ $d['lider'] ?: '—' }}</div>
                        @if ($e->uyeler->isNotEmpty())
                            <div style="font-size:.75rem;line-height:1.5">
                                @foreach ($e->uyeler as $u)
                                    @php $yedek = $u->uyelik === 'yedek'; $pasif = \App\Support\AcilEkipDurumu::pasifUyeMi($u); @endphp
                                    <div wire:key="kart-uye-{{ $u->id }}" style="display:flex;align-items:center;gap:.3rem;padding:.1rem 0;{{ $pasif ? 'opacity:.7;' : '' }}">
                                        <span style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;{{ $pasif ? 'text-decoration:line-through;color:#991b1b;' : '' }}">@if ($u->lider)<span title="Ekip lideri">👑</span> @endif{{ $u->ad_soyad }}</span>
                                        @if ($pasif)
                                            <span style="flex:none;font-size:.66rem;font-weight:700;padding:0 .35rem;border-radius:9999px;color:#b91c1c;background:rgb(220 38 38 / .14)" title="Pasif çalışan — asgari ekip sayısından düşüldü">Pasif</span>
                                        @endif
                                        <span style="flex:none;font-size:.68rem;font-weight:700;padding:0 .35rem;border-radius:9999px;{{ $yedek ? 'color:rgb(107 114 128);background:rgb(107 114 128 / .12)' : 'color:rgb(15 118 110);background:rgb(13 148 136 / .12)' }}">{{ $yedek ? 'Yedek' : 'Asıl' }}</span>
                                        @unless ($this->hekimMi())
                                            @unless ($u->lider || $pasif)
                                                <button type="button" wire:click="liderYap({{ $u->id }})" title="{{ $u->ad_soyad }} ekip lideri yapılsın" aria-label="{{ $u->ad_soyad }} lider yap"
                                                    style="flex:none;font-size:.68rem;padding:0 .3rem;border:1px solid rgb(107 114 128 / .3);border-radius:.3rem;background:none;cursor:pointer">👑 Lider Yap</button>
                                            @endunless
                                        @endunless
                                        <span style="width:.5rem;height:.5rem;border-radius:9999px;flex:none;background:{{ $belgeRenk[$u->belgeDurumu()] }}" title="{{ AcilEkipUyesi::BELGE_DURUMLARI[$u->belgeDurumu()] }}"></span>
                                        @unless ($this->hekimMi())
                                            <button type="button" wire:click="mountAction('uyeDuzenle', { id: {{ $u->id }} })" title="{{ $u->ad_soyad }} düzenle" aria-label="{{ $u->ad_soyad }} düzenle"
                                                style="flex:none;font-size:.75rem;padding:0 .25rem;border:1px solid rgb(107 114 128 / .3);border-radius:.3rem;background:none;cursor:pointer">✎</button>
                                            <button type="button" wire:click="uyeSil({{ $u->id }})" wire:confirm="{{ $u->ad_soyad }} ekipten çıkarılsın mı? (Geri alınabilir)" title="{{ $u->ad_soyad }} ekipten çıkar" aria-label="{{ $u->ad_soyad }} sil"
                                                style="flex:none;font-size:.75rem;padding:0 .25rem;border:1px solid rgb(220 38 38 / .4);color:rgb(185 28 28);border-radius:.3rem;background:none;cursor:pointer">✕</button>
                                        @endunless
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        @if ($d['uyarilar'])
                            <div style="font-size:.75rem;color:{{ $durumRenk[$d['durum'] === 'tam' ? 'eksik' : $d['durum']] }}">{{ $d['uyarilar'][0] }}</div>
                        @endif
                        @if ($e->uyeler->isNotEmpty() && in_array($e->tur, \App\Support\AcilEkipAtamaSenkron::ROL_EKIP, true))
                            <div style="display:flex;gap:.3rem;padding-top:.3rem">
                                <x-filament::button size="xs" color="gray" icon="heroicon-o-document-text" wire:click="atamaPdf({{ $e->id }})" tooltip="Atama yazısı bu ekibin güncel üyelerinden üretilir">Atama Yazısı (PDF)</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="atamaWord({{ $e->id }})">Word</x-filament::button>
                            </div>
                        @endif
                        @unless ($this->hekimMi())
                            <div style="display:flex;gap:.3rem;margin-top:auto;padding-top:.3rem">
                                <x-filament::button size="xs" color="gray" icon="heroicon-o-user-plus" wire:click="mountAction('uyeEkle', { ekip: {{ $e->id }} })">Üye</x-filament::button>
                                <x-filament::button size="xs" color="gray" icon="heroicon-o-pencil" wire:click="mountAction('ekipDuzenle', { id: {{ $e->id }} })">Düzenle</x-filament::button>
                                <x-filament::button size="xs" color="danger" icon="heroicon-o-trash" wire:click="ekipSil({{ $e->id }})" wire:confirm="{{ $e->ad }} silinsin mi? (Geri alınabilir)">Sil</x-filament::button>
                            </div>
                        @endunless
                    </div>
                @endforeach
            </div>

            <x-filament::section heading="Üye Filtreleri" description="Ekip üyelerini görev, ekip, üyelik, belge durumu ve vardiyaya göre süzün.">
                <x-slot name="afterHeader"><span style="font-size:.75rem;border:1px solid rgb(107 114 128 / .3);border-radius:9999px;padding:.1rem .6rem">{{ $this->uyeler->count() }} sonuç</span></x-slot>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:.5rem;margin-bottom:.8rem">
                    <div><label class="mehse-etiket-kucuk">Arama</label><input type="search" wire:model.live.debounce.400ms="arama" placeholder="Ad, görev, bölüm veya sicil no…" style="{{ $girdi }};width:100%"></div>
                    <div><label class="mehse-etiket-kucuk">Ekip</label>
                        <select wire:model.live="ekipFiltre" style="{{ $girdi }};width:100%"><option value="">Tüm ekipler</option>@foreach ($this->ekipler as $e)<option value="{{ $e->id }}">{{ $e->ad }}</option>@endforeach</select></div>
                    <div><label class="mehse-etiket-kucuk">Üyelik</label>
                        <select wire:model.live="uyelikFiltre" style="{{ $girdi }};width:100%"><option value="">Asıl + Yedek</option><option value="asil">Asıl</option><option value="yedek">Yedek</option></select></div>
                    <div><label class="mehse-etiket-kucuk">Belge durumu</label>
                        <select wire:model.live="belgeFiltre" style="{{ $girdi }};width:100%"><option value="">Tüm belgeler</option>@foreach (AcilEkipUyesi::BELGE_DURUMLARI as $k => $ad)<option value="{{ $k }}">{{ $ad }}</option>@endforeach</select></div>
                    <div><label class="mehse-etiket-kucuk">Vardiya</label>
                        <select wire:model.live="vardiyaFiltre" style="{{ $girdi }};width:100%"><option value="">Tümü</option>@foreach (config('isg.acil_durum.vardiyalar') as $v)<option value="{{ $v }}">{{ $v }}</option>@endforeach</select></div>
                </div>
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.8rem">
                        <thead><tr><th style="{{ $th }}">Ad Soyad</th><th style="{{ $th }}">Ekip</th><th style="{{ $th }}">Üyelik</th><th style="{{ $th }}">Görev</th><th style="{{ $th }}">Vardiya</th><th style="{{ $th }}">Belge</th><th style="{{ $th }}">Bitiş</th><th style="{{ $th }}"></th></tr></thead>
                        <tbody>
                            @forelse ($this->uyeler as $u)
                                @php $bd = $u->belgeDurumu(); $pasif = \App\Support\AcilEkipDurumu::pasifUyeMi($u); @endphp
                                <tr wire:key="uye-{{ $u->id }}" @if ($pasif) style="background:rgb(254 242 242 / .65)" @endif>
                                    <td style="{{ $td }}">
                                        <strong @if ($pasif) style="text-decoration:line-through;color:#991b1b" @endif>{{ $u->ad_soyad }}</strong>
                                        @if ($pasif) <span style="font-size:.7rem;font-weight:700;padding:0 .35rem;border-radius:9999px;color:#b91c1c;background:rgb(220 38 38 / .14)">Pasif Çalışan</span>@endif
                                        @if ($u->lider && ! $pasif) <span style="color:rgb(15 118 110);font-size:.75rem">★ Lider</span>@endif
                                    </td>
                                    <td style="{{ $td }}">{{ $u->ekip?->ad }}</td>
                                    <td style="{{ $td }}">{{ $u->uyelikEtiketi() }}</td>
                                    <td style="{{ $td }}">{{ collect([$u->gorev, $u->bolum])->filter()->implode(' / ') ?: '—' }}</td>
                                    <td style="{{ $td }}">{{ $u->vardiya ?: '—' }}</td>
                                    <td style="{{ $td }};color:{{ $belgeRenk[$bd] }}">{{ AcilEkipUyesi::BELGE_DURUMLARI[$bd] }}@if ($u->belge_no)<div class="mehse-soluk">{{ $u->belge_no }}</div>@endif</td>
                                    <td style="{{ $td }}">{{ $u->belgeBitisTarihi()?->format('d.m.Y') ?? '—' }}</td>
                                    <td style="{{ $td }};white-space:nowrap">
                                        <x-filament::button size="xs" color="gray" icon="heroicon-o-document-text" wire:click="tebellugPdf({{ $u->id }})" tooltip="Bu üyenin tebellüğ belgesi">Tebellüğ</x-filament::button>
                                        @unless ($this->hekimMi())
                                            <x-filament::button size="xs" color="gray" wire:click="mountAction('uyeDuzenle', { id: {{ $u->id }} })">Düzenle</x-filament::button>
                                            <x-filament::button size="xs" color="danger" wire:click="uyeSil({{ $u->id }})" wire:confirm="{{ $u->ad_soyad }} ekipten çıkarılsın mı? (Geri alınabilir)">Sil</x-filament::button>
                                        @endunless
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" style="{{ $td }};color:rgb(107 114 128)">Bu filtreye uygun üye bulunamadı.@if ($arama || $ekipFiltre || $uyelikFiltre || $belgeFiltre || $vardiyaFiltre) <button type="button" wire:click="filtreTemizle" style="color:rgb(15 118 110);font-weight:600">Filtreleri temizle</button>@endif</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif

        <x-filament::section icon="heroicon-o-wrench-screwdriver" icon-color="warning" collapsible collapsed>
            <x-slot name="heading">
                Acil Durum Kurtarma Araçları ve Malzeme Listesi ({{ count($this->kurtarmaAraclari) }} kalem)
            </x-slot>
            <x-slot name="description">
                İşyerlerinde Acil Durumlar Hk. Yönetmelik m.10 kapsamındaki acil durum müdahale ve kurtarma ekipmanları.
                @if ($this->senaryoMalzemeSayisi > 0)
                    ADEP'te seçili senaryolar ({{ implode(', ', $this->aktifSenaryoEtiketleri) }}) nedeniyle {{ $this->senaryoMalzemeSayisi }} kurtarma malzemesi tekilleştirilerek otomatik eklendi.
                @endif
            </x-slot>
            <x-slot name="afterHeader">
                <div style="display:flex;align-items:center;gap:.4rem;flex-wrap:wrap">
                    @if ($this->senaryoMalzemeSayisi > 0)
                        <x-filament::badge color="warning" size="sm">+{{ $this->senaryoMalzemeSayisi }} Senaryo Malzemesi</x-filament::badge>
                    @endif
                    <x-filament::button size="xs" color="success" icon="heroicon-o-document-arrow-down" wire:click="kurtarmaEnvanteriPdf">PDF İndir</x-filament::button>
                </div>
            </x-slot>
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.8rem">
                    <thead>
                        <tr>
                            <th style="{{ $th }};width:2rem">#</th>
                            <th style="{{ $th }}">Ekipman / Malzeme</th>
                            <th style="{{ $th }}">Kategori</th>
                            <th style="{{ $th }}">Önerilen Asgari</th>
                            <th style="{{ $th }}">Kontrol Periyodu</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->kurtarmaAraclari as $i => $item)
                            @php
                                $senaryoEtiketler = $item['kaynak_etiketler'] ?? [];
                                $senaryoMi = $senaryoEtiketler !== [];
                                $oedMi = ($item['kaynak'] ?? null) === 'oed_adhy2026';
                            @endphp
                            <tr @if ($senaryoMi) style="background:rgb(254 243 199 / .45)" @elseif ($oedMi) style="background:rgb(254 226 226 / .4)" @endif>
                                <td style="{{ $td }};font-weight:700">{{ $i + 1 }}</td>
                                <td style="{{ $td }}">
                                    <strong>{{ $item['ekipman'] }}</strong>
                                    @foreach ($senaryoEtiketler as $etiket)
                                        <span style="margin-left:.25rem;font-size:.68rem;font-weight:700;padding:.05rem .4rem;border-radius:9999px;color:#92400e;background:rgb(245 158 11 / .22)">{{ $etiket }}</span>
                                    @endforeach
                                    @if ($oedMi)
                                        <span style="margin-left:.3rem;font-size:.68rem;font-weight:700;padding:.05rem .4rem;border-radius:9999px;color:#991b1b;background:rgb(239 68 68 / .18)">≥100 Çalışan · 31.12.2026 ADHY</span>
                                    @endif
                                    <div class="mehse-soluk">{{ $item['aciklama'] }}</div>
                                </td>
                                <td style="{{ $td }}">{{ $item['kategori'] }}</td>
                                <td style="{{ $td }}">{{ $item['asgari'] }}</td>
                                <td style="{{ $td }}">{{ $item['kontrol_periyodu'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif

</x-filament-panels::page>
