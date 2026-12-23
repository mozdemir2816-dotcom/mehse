<x-filament-panels::page>
    @php
        $firma = $this->firma;
        $ekipmanlar = $this->ekipmanlar;
        $kimyasallar = $this->kimyasallar;
        $ozetsizler = $this->ozetsizler;
        $yeniler = $this->yeniler;
        $yeniSayi = count($yeniler['ekipman']) + count($yeniler['kimyasal']);
    @endphp

    <style>
        .mep-satir { display:flex; flex-wrap:wrap; gap:.5rem; align-items:center; }
        .mep-adim { display:flex; flex-direction:column; gap:.7rem; }
        .mep-girdi { width:100%; max-width:440px; padding:.55rem .75rem; border-radius:.5rem; border:1px solid rgb(128 128 140 / .35); background:transparent; color:inherit; }
        .mep-metin { display:block; width:100%; box-sizing:border-box; padding:.75rem .9rem; border:1px solid rgb(128 128 140 / .35); border-radius:.6rem; background:rgb(128 128 140 / .05); color:inherit; font-family:ui-monospace, Consolas, monospace; font-size:.82rem; line-height:1.5; resize:vertical; }
        .mep-etiket { display:inline-flex; align-items:center; gap:.3rem; font-size:.78rem; font-weight:600; padding:.15rem .5rem; border-radius:.35rem; background:rgb(128 128 140 / .14); white-space:nowrap; }
        .mep-etiket.var { background:rgb(22 163 74 / .12); color:var(--mt-basari-koyu, #166534); }
        .mep-etiket.yok { background:rgb(220 38 38 / .1); color:var(--mt-tehlike-koyu, #991b1b); }
        .mep-etiket.bekle { background:rgb(245 158 11 / .16); color:var(--mt-uyari-koyu, #92400e); }
        .dark .mep-etiket.var { color:var(--mt-basari-kenar, #86efac); } .dark .mep-etiket.yok { color:var(--mt-tehlike-kenar, #fca5a5); } .dark .mep-etiket.bekle { color:var(--mt-uyari-kenar, #fcd34d); }
        .mep-tablo { width:100%; border-collapse:collapse; }
        .mep-tablo td, .mep-tablo th { padding:.55rem .6rem; text-align:left; vertical-align:top; border-bottom:1px solid rgb(128 128 140 / .2); font-size:.88rem; }
        .mep-tablo th { font-size:.78rem; font-weight:600; opacity:.75; }
        .mep-tablo td.sec { width:2.2rem; }
        .mep-tablo input[type=checkbox] { width:1.1rem; height:1.1rem; }
        .mep-soluk { font-size:.78rem; opacity:.7; }
        .mep-ozet { display:flex; flex-wrap:wrap; gap:1rem 2rem; align-items:center; justify-content:space-between; }
        .mep-sayi { font-size:1.05rem; }
        .mep-sayi strong { font-size:1.5rem; font-variant-numeric:tabular-nums; }
    </style>

    <p class="mehse-bolum-aciklama" style="max-width:76ch">
        Firmaya eklenen ekipman ve kimyasalların takip edilmesi gereken tüm evrakı tek PDF'te alın, yazdırıp işverene teslim edin:
        ekipman için çalışma talimatı, aylık günlük kontrol çizelgesi ve güvenlik afişi; kimyasal için yüklediğiniz MSDS'den hazırlanan, kullanım alanına asılacak tek sayfalık MSDS özeti afişi.
        Paketin ilk sayfası içindekiler ve işverenin imzalayacağı teslim tutanağıdır.
    </p>

    <x-filament::section icon="heroicon-o-building-office-2" icon-color="primary">
        <x-slot name="heading">Firma</x-slot>
        <select wire:model.live="firmaId" class="mep-girdi" aria-label="Firma">
            <option value="">— Firma seçin —</option>
            @foreach ($this->firmalar as $id => $ad)<option value="{{ $id }}">{{ $ad }}</option>@endforeach
        </select>
    </x-filament::section>

    @if ($firma)
        <x-filament::section icon="heroicon-o-folder-arrow-down" icon-color="primary">
            <x-slot name="heading">Yeni Firma Matbu Başlangıç &amp; Tam Teslim Paketi</x-slot>
            <x-slot name="description">
                Yeni gelen işyeri için henüz çalışan veya plan kaydı açmadan dahi; KKD matrisi, YÇP, YEP, boş KKD zimmet, çalışan temsilcisi, görevlendirme, eğitim katılım, talimatlar, makine/kimyasal, iş kazası tutanağı/araştırması ve ilk defter yazısını tek tıkla klasörlü ZIP veya kapaklı tek PDF olarak indirin.
            </x-slot>

            <div class="mep-adim" style="gap:.85rem">
                @php
                    $seciliGrupSayisi = count($this->matbuKalemler);
                    $toplamGrupSayisi = \App\Support\YeniFirmaMatbuPaketi::toplamGrupSayisi();
                    $seciliSirali = $this->matbuKalemler;
                    sort($seciliSirali);
                @endphp
                <div class="mep-satir">
                    @foreach (\App\Support\YeniFirmaMatbuPaketi::PRESETLER as $pAnahtar => $p)
                        @php
                            $pSirali = $p['kalemler'];
                            sort($pSirali);
                            $aktifPreset = $seciliSirali === $pSirali;
                        @endphp
                        <x-filament::button size="xs" :color="$aktifPreset ? 'primary' : 'gray'" wire:click="presetUygula('{{ $pAnahtar }}')">
                            {{ \App\Support\YeniFirmaMatbuPaketi::presetEtiketi($pAnahtar) }}
                        </x-filament::button>
                    @endforeach
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(265px,1fr));gap:.5rem">
                    @foreach (\App\Support\YeniFirmaMatbuPaketi::KALEMLER as $anahtar => $k)
                        <label wire:key="mk-{{ $anahtar }}" style="display:flex;align-items:flex-start;gap:.5rem;padding:.5rem .65rem;border:1px solid rgb(128 128 140 / .24);border-radius:.5rem;cursor:pointer">
                            <input type="checkbox" value="{{ $anahtar }}" wire:model.live="matbuKalemler" style="margin-top:.18rem;width:1rem;height:1rem;flex-shrink:0">
                            <span style="min-width:0">
                                <span style="display:block;font-size:.82rem;font-weight:600">{{ $k['ad'] }}</span>
                                <span class="mep-soluk" style="display:block;font-size:.73rem;line-height:1.3">{{ $k['aciklama'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>

                <div class="mep-satir" style="gap:.85rem 1.4rem;padding:.6rem .75rem;border-radius:.5rem;background:rgb(128 128 140 / .07)">
                    <label style="display:inline-flex;align-items:center;gap:.4rem;font-size:.83rem;font-weight:600;cursor:pointer">
                        <input type="checkbox" wire:model.live="tarihlerBos" style="width:1rem;height:1rem">
                        <span>Tarihler elle doldurulacak (<code>.... / .... / 20....</code>)</span>
                    </label>
                    <label style="display:inline-flex;align-items:center;gap:.4rem;font-size:.83rem;font-weight:600;cursor:pointer">
                        <input type="checkbox" wire:model.live="kaseBas" style="width:1rem;height:1rem">
                        <span>İGU / İşyeri Hekimi kaşesi basılsın (işaretsiz = tamamen imzasız)</span>
                    </label>
                    <label style="display:inline-flex;align-items:center;gap:.4rem;font-size:.83rem;cursor:pointer">
                        <input type="checkbox" wire:model.live="kayitliVarsaKullan" style="width:1rem;height:1rem">
                        <span>Firmada kayıtlı plan/eğitim formu/talimat/matris varsa onu kullan, eksikleri matbu tamamla</span>
                    </label>
                </div>

                <div class="mep-satir">
                    <x-filament::button icon="heroicon-o-archive-box-arrow-down" color="primary" wire:click="baslangicZipIndir" wire:loading.attr="disabled" wire:target="baslangicZipIndir">
                        <span wire:loading.remove wire:target="baslangicZipIndir">Klasörlü ZIP Paketi İndir ({{ $seciliGrupSayisi }} / {{ $toplamGrupSayisi }} grup)</span>
                        <span wire:loading wire:target="baslangicZipIndir">ZIP paketi hazırlanıyor…</span>
                    </x-filament::button>
                    <x-filament::button icon="heroicon-o-printer" color="success" wire:click="baslangicBirlesikPdfIndir" wire:loading.attr="disabled" wire:target="baslangicBirlesikPdfIndir">
                        <span wire:loading.remove wire:target="baslangicBirlesikPdfIndir">Tek Birleşik Yazdırılabilir PDF İndir ({{ $seciliGrupSayisi }} grup, Kapaklı)</span>
                        <span wire:loading wire:target="baslangicBirlesikPdfIndir">Birleşik PDF hazırlanıyor…</span>
                    </x-filament::button>
                </div>

                <div style="padding:.6rem .75rem;border-radius:.5rem;border:1px dashed rgb(13 148 136 / .45);background:rgb(13 148 136 / .05)">
                    <div style="font-size:.79rem;font-weight:700;margin-bottom:.4rem">
                        Şantiye İşveren Tebliğ &amp; Malzeme / Evrak Kontrol Formları (Tekil PDF İndir)
                    </div>
                    <div class="mep-satir" style="gap:.4rem">
                        @foreach (\App\Support\YeniFirmaMatbuPaketi::santiyeFormlari() as $fAnahtar => $fMeta)
                            <x-filament::button size="xs" color="gray" icon="heroicon-o-document-arrow-down" wire:click="santiyeFormuIndir('{{ $fAnahtar }}')">
                                {{ $fMeta['kisa_ad'] }}
                            </x-filament::button>
                        @endforeach
                    </div>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section>
            <div class="mep-ozet">
                <div class="mep-sayi" role="status" aria-atomic="true">
                    @if ($yeniSayi)
                        Evrakı gönderilmemiş: <strong>{{ count($yeniler['ekipman']) }}</strong> ekipman, <strong>{{ count($yeniler['kimyasal']) }}</strong> kimyasal
                    @else
                        Tüm evrak gönderilmiş. Yeni ekipman ya da kimyasal eklenince burada görünür.
                    @endif
                </div>
                <div class="mep-satir">
                    @if ($yeniSayi)
                        <x-filament::button icon="heroicon-o-printer" wire:click="yenileriIndir" wire:loading.attr="disabled" wire:target="yenileriIndir">
                            <span wire:loading.remove wire:target="yenileriIndir">Yalnız yenileri indir</span><span wire:loading wire:target="yenileriIndir">PDF hazırlanıyor…</span>
                        </x-filament::button>
                    @endif
                    <x-filament::button color="gray" icon="heroicon-o-check-circle" wire:click="secilenleriIndir" wire:loading.attr="disabled" wire:target="secilenleriIndir">
                        <span wire:loading.remove wire:target="secilenleriIndir">Seçilenleri indir</span><span wire:loading wire:target="secilenleriIndir">PDF hazırlanıyor…</span>
                    </x-filament::button>
                    <x-filament::button color="gray" icon="heroicon-o-document-duplicate" wire:click="tumunuIndir" wire:loading.attr="disabled" wire:target="tumunuIndir">
                        <span wire:loading.remove wire:target="tumunuIndir">Tümünü indir</span><span wire:loading wire:target="tumunuIndir">PDF hazırlanıyor…</span>
                    </x-filament::button>
                </div>
            </div>
            @if ($ozetsizler->isNotEmpty())
                <p class="mep-soluk" style="margin-top:.6rem">MSDS özeti hazırlanacak ya da yenilenecek {{ $ozetsizler->count() }} kimyasal var; özeti olmayanlar pakete girmez. Aşağıdan hazırlayın.</p>
            @endif
        </x-filament::section>

        <x-filament::section icon="heroicon-o-wrench-screwdriver" icon-color="primary">
            <x-slot name="heading">Ekipmanlar ({{ count($ekipmanlar) }})</x-slot>
            @if ($ekipmanlar === [])
                <p style="font-size:.9rem">Bu firmada aktif ekipman yok. Ekipmanları <a class="text-primary-600 underline" href="{{ \App\Filament\Pages\PeriyodikKontrol::getUrl(['firma' => $firma->id]) }}">Periyodik Kontrol</a> sayfasından ekleyin.</p>
            @else
                <div style="overflow-x:auto">
                    <table class="mep-tablo">
                        <thead><tr><th scope="col"><span class="sr-only">Seç</span></th><th scope="col">Ekipman</th><th scope="col">Belgeler</th><th scope="col">Durum</th></tr></thead>
                        <tbody>
                            @foreach ($ekipmanlar as $d)
                                @php $e = $d['e']; @endphp
                                <tr wire:key="e-{{ $e->id }}">
                                    <td class="sec"><input type="checkbox" value="{{ $e->id }}" wire:model="seciliEkipman" aria-label="{{ $e->ekipman_adi }} seç"></td>
                                    <td>
                                        <div style="font-weight:600">{{ $e->ekipman_adi }}</div>
                                        <div class="mep-soluk">{{ collect([$e->tip, $e->konum])->filter()->implode(' — ') }}</div>
                                    </td>
                                    <td>
                                        @php
                                            $makineAd = $e->tip ?: $e->ekipman_adi;
                                            $topluPaketUrl = \App\Filament\Pages\TopluMakinePaketi::getUrl(['makine' => $makineAd]);
                                            $topluPaketAcik = \App\Filament\Pages\TopluMakinePaketi::canAccess();
                                        @endphp
                                        <div class="mep-satir">
                                            @if ($d['talimat'])
                                                <span class="mep-etiket var">Talimat: var</span>
                                            @elseif ($topluPaketAcik)
                                                <a href="{{ $topluPaketUrl }}" class="mep-etiket yok" style="text-decoration:none" title="Toplu Makine Paketi'nde bu makine için talimat üret">Talimat: yok</a>
                                            @else
                                                <span class="mep-etiket yok">Talimat: yok</span>
                                            @endif
                                            @if ($d['form'])
                                                <span class="mep-etiket var">Günlük kontrol: var</span>
                                            @elseif ($topluPaketAcik)
                                                <a href="{{ $topluPaketUrl }}" class="mep-etiket yok" style="text-decoration:none" title="Toplu Makine Paketi'nde bu makine için günlük kontrol formu üret">Günlük kontrol: yok</a>
                                            @else
                                                <span class="mep-etiket yok">Günlük kontrol: yok</span>
                                            @endif
                                            @if (! $d['afis'])
                                                @if ($topluPaketAcik)
                                                    <a href="{{ $topluPaketUrl }}" class="mep-etiket yok" style="text-decoration:none" title="Toplu Makine Paketi'nde bu makine için güvenlik afişi üret">Afiş: yok</a>
                                                @else
                                                    <span class="mep-etiket yok">Afiş: yok</span>
                                                @endif
                                            @elseif ($d['afis']->onayBekliyorMu())
                                                <span class="mep-etiket bekle">Afiş: onay bekliyor</span>
                                            @else
                                                <span class="mep-etiket var">Afiş: var</span>
                                            @endif
                                        </div>
                                        @if (! $d['talimat'] || ! $d['form'])
                                            <div class="mep-soluk" style="margin-top:.35rem">Eksik belgeyi <a class="text-primary-600 underline" href="{{ $topluPaketUrl }}">Toplu Makine Paketi</a> ile üretin.</div>
                                        @elseif (! $d['afis'])
                                            <div class="mep-soluk" style="margin-top:.35rem">Afiş için <a class="text-primary-600 underline" href="{{ $topluPaketUrl }}">Toplu Makine Paketi</a> veya <a class="text-primary-600 underline" href="{{ \App\Filament\Pages\EkipmanAfisleri::getUrl() }}">Ekipman Afişleri</a>'ni kullanın.</div>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($e->isverene_teblig_edildi)
                                            <span class="mep-etiket var">Tebliğ edildi {{ $e->teblig_tarihi?->format('d.m.Y') }}</span>
                                        @elseif ($d['gonderildi'])
                                            <span class="mep-etiket var">Gönderildi {{ $d['gonderildi']->format('d.m.Y') }}</span>
                                        @else
                                            <span class="mep-etiket bekle">Yeni — gönderilmedi</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section icon="heroicon-o-beaker" icon-color="primary">
            <x-slot name="heading">Kimyasallar ({{ $kimyasallar->count() }})</x-slot>
            @if ($kimyasallar->isEmpty())
                <p style="font-size:.9rem">Bu firmada kayıtlı kimyasal yok. Kimyasalları <a class="text-primary-600 underline" href="{{ \App\Filament\Pages\KimyasalSicili::getUrl(['firma' => $firma->id]) }}">Kimyasal Sicili</a>'nden ekleyin.</p>
            @else
                <div style="overflow-x:auto">
                    <table class="mep-tablo">
                        <thead><tr><th scope="col"><span class="sr-only">Seç</span></th><th scope="col">Kimyasal</th><th scope="col">MSDS</th><th scope="col">MSDS özeti</th><th scope="col">Durum</th><th scope="col">Belgeler</th></tr></thead>
                        <tbody>
                            @foreach ($kimyasallar as $k)
                                <tr wire:key="k-{{ $k->id }}">
                                    <td class="sec">
                                        @if ($k->ozetVarMi())<input type="checkbox" value="{{ $k->id }}" wire:model="seciliKimyasal" aria-label="{{ $k->urun_adi }} seç">@endif
                                    </td>
                                    <td>
                                        <div style="font-weight:600">{{ $k->urun_adi }}</div>
                                        <div class="mep-soluk">{{ collect([$k->cas_no ? 'CAS '.$k->cas_no : null, $k->kullanim_alani])->filter()->implode(' — ') }}</div>
                                    </td>
                                    <td>
                                        @if ($k->sdsVarMi())
                                            <span class="mep-etiket var">Yüklü{{ $k->sds_tarihi ? ' '.$k->sds_tarihi->format('d.m.Y') : '' }}</span>
                                        @else
                                            <span class="mep-etiket yok">Yüklenmedi</span>
                                            <div class="mep-soluk" style="margin-top:.3rem"><a class="text-primary-600 underline" href="{{ \App\Filament\Pages\KimyasalSicili::getUrl(['firma' => $firma->id]) }}">Kimyasal Sicili</a>'nden yükleyin</div>
                                        @endif
                                    </td>
                                    <td>
                                        @if (! $k->ozetVarMi())
                                            <span class="mep-etiket yok">Yok</span>
                                        @elseif ($k->ozetEskiMi())
                                            <span class="mep-etiket bekle">MSDS güncellendi — özeti yenileyin</span>
                                        @elseif ($k->ozetOnayBekliyorMu())
                                            <div class="mep-adim" style="gap:.35rem;align-items:flex-start">
                                                <span class="mep-etiket bekle">YZ taslağı — onay bekliyor</span>
                                                <x-filament::button size="sm" icon="heroicon-o-check" wire:click="onayla({{ $k->id }})">Özeti onayla</x-filament::button>
                                            </div>
                                        @else
                                            <span class="mep-etiket var">Onaylı {{ $k->ozet_onaylandi_at?->format('d.m.Y') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if (! $k->ozetVarMi())
                                            <span class="mep-soluk">Özet hazırlanınca basılır</span>
                                        @elseif ($k->evrak_cikti_at)
                                            <span class="mep-etiket var">Gönderildi {{ $k->evrak_cikti_at->format('d.m.Y') }}</span>
                                        @else
                                            <span class="mep-etiket bekle">Yeni — gönderilmedi</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($k->ozetVarMi())
                                            <div class="mep-satir">
                                                <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="kimyasalAfisi({{ $k->id }})">MSDS özeti afişi</x-filament::button>
                                                <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="msdsOzeti({{ $k->id }})" tooltip="İmzalı, belge biçiminde özet; İSG dosyasına konur">Dosya nüshası</x-filament::button>
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        @if ($ozetsizler->isNotEmpty())
            <x-filament::section icon="heroicon-o-sparkles" icon-color="primary">
                <x-slot name="heading">Eksik MSDS özetlerini hazırlayın ({{ $ozetsizler->count() }})</x-slot>
                <x-slot name="description">MSDS'si yüklü kimyasalın istemi MSDS metnini içerir, özet o formdan çıkar. MSDS'si yüklü olmayanlar için Gemini genel bilgiyle yazar; önce MSDS'yi yüklemeniz önerilir. İstemi Gemini'ye yapıştırıp cevabı aşağıya kaydedin; yapay zekâ kotası harcanmaz.</x-slot>
                <div class="mep-adim">
                    <div class="mep-satir">
                        <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="hazirOzetleriKullan">Başka firmalardaki özetleri kullan</x-filament::button>
                        <span class="mep-soluk">Aynı ad ya da CAS numarasıyla eşleşenler kopyalanır.</span>
                    </div>

                    @foreach ($this->istemler as $i => $istem)
                        <div x-data="{ k: false, kopyala() { navigator.clipboard.writeText(this.$refs.m.value).then(() => { this.k = true; setTimeout(() => this.k = false, 2000) }) } }" wire:key="istem-{{ $i }}-{{ md5($istem['istem']) }}">
                            <div class="mep-satir" style="margin-bottom:.4rem">
                                <strong style="font-size:.9rem">İstem {{ $i + 1 }}: {{ $istem['baslik'] }}</strong>
                                <x-filament::button size="sm" icon="heroicon-o-clipboard-document" x-on:click="kopyala()">
                                    <span x-show="! k">Kopyala</span><span x-show="k" x-cloak>Kopyalandı</span>
                                </x-filament::button>
                                <x-filament::button size="sm" color="gray" tag="a" href="https://gemini.google.com/app" target="_blank" rel="noopener" icon="heroicon-o-arrow-top-right-on-square">Gemini'yi aç</x-filament::button>
                            </div>
                            <textarea x-ref="m" readonly rows="5" class="mep-metin" aria-label="İstem {{ $i + 1 }}">{{ $istem['istem'] }}</textarea>
                        </div>
                    @endforeach

                    <label for="mep-cevap" style="font-weight:600;font-size:.9rem">Gemini'nin cevabı</label>
                    <textarea id="mep-cevap" class="mep-metin" rows="8" wire:model="cevap" placeholder='[{"id": 12, "urun_adi": "...", ...}]'></textarea>
                    <div class="mep-satir">
                        <x-filament::button icon="heroicon-o-arrow-down-tray" wire:click="ozetleriKaydet" wire:loading.attr="disabled" wire:target="ozetleriKaydet">
                            <span wire:loading.remove wire:target="ozetleriKaydet">Özetleri kaydet</span><span wire:loading wire:target="ozetleriKaydet">Kaydediliyor…</span>
                        </x-filament::button>
                        <span class="mep-soluk">Köşeli parantezle başlayan bölümün tamamını yapıştırın. Birden çok istem varsa her cevabı sırayla kaydedin.</span>
                    </div>
                </div>
            </x-filament::section>
        @endif
    @endif
</x-filament-panels::page>
