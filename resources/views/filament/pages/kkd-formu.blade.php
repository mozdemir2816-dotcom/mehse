@php
    $mavi = 'var(--mt-vurgu-parlak, rgb(59 130 246))';
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Firma, çalışan(lar) ve teslim edilecek kişisel koruyucu donanımları seçip
        "PDF Oluştur" ile her çalışan için ayrı zimmet tutanağı üretin.
    </p>

    {{-- 1. FİRMA & TESLİM BİLGİLERİ --}}
    <x-filament::section icon="heroicon-o-shield-check" icon-color="info">
        <x-slot name="heading">1. Firma & Teslim Bilgileri</x-slot>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem">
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
            <div>
                <label class="mehse-etiket">Teslim Tarihi</label>
                <input type="date" wire:model="teslimTarihi"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">Periyodik Kontrol Tarihi</label>
                <input type="date" wire:model="periyodikKontrolTarihi"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">Teslim Eden (Ad Soyad / Ünvan)</label>
                <input type="text" wire:model="teslimEden" placeholder="İSG Uzmanı / Depo Sorumlusu vb."
                    class="mehse-girdi">
            </div>
        </div>
    </x-filament::section>

    @if ($this->firma)
        @include('filament.pages.partials.pasif-zimmet-uyari', ['pasifZimmetliler' => \App\Models\KkdZimmet::pasifCalisandakiler($this->firma)])

        {{-- 2. ÇALIŞAN SEÇİMİ --}}
        <x-filament::section icon="heroicon-o-user-group" icon-color="info">
            <x-slot name="heading">
                2. Çalışan Seçimi
                <span style="font-weight:400;font-size:.8rem;color:rgb(107 114 128)">({{ count($secilenCalisanIdler) + count($manuelCalisanlar) }} çalışan)</span>
            </x-slot>

            @if ($this->calisanlar->where('aktif', true)->isNotEmpty())
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;margin-bottom:.5rem">
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                        <x-filament::button size="xs" color="info" wire:click="tumCalisanlariSec">+ Tüm Çalışanları Seç</x-filament::button>
                        @if ($secilenCalisanIdler)
                            <x-filament::button size="xs" color="gray" wire:click="$set('secilenCalisanIdler', [])">Seçimi Temizle</x-filament::button>
                        @endif
                    </div>
                    <label style="display:inline-flex;align-items:center;gap:.35rem;font-size:.78rem;cursor:pointer">
                        <input type="checkbox" wire:model="tcGizli">
                        🔒 T.C. Kimlik No Maskele (KVKK)
                    </label>
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.35rem;margin-bottom:.75rem">
                    @foreach ($this->calisanlar->where('aktif', true) as $c)
                        @php $secili = in_array($c->id, $secilenCalisanIdler, true); @endphp
                        <button type="button" wire:click="calisanToggle({{ $c->id }})"
                            style="text-align:left;padding:.45rem .65rem;border-radius:.4rem;cursor:pointer;font-size:.8rem;
                                border:1px solid {{ $secili ? $mavi : 'rgb(107 114 128 / .3)' }};
                                background:{{ $secili ? 'rgb(59 130 246 / .08)' : 'transparent' }}">
                            {{ $secili ? '☑' : '☐' }} {{ $c->ad_soyad }}
                        </button>
                    @endforeach
                </div>
            @endif

            <div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:.5rem;margin-bottom:.5rem">
                <input type="text" wire:model="manuelAdSoyad" placeholder="Ad Soyad"
                    class="mehse-girdi-kompakt">
                <input type="text" wire:model="manuelTc" placeholder="T.C. Kimlik No"
                    class="mehse-girdi-kompakt">
                <input type="text" wire:model="manuelDepartman" placeholder="Departman / Görev"
                    class="mehse-girdi-kompakt">
                <x-filament::button size="sm" wire:click="manuelCalisanEkle">+ Ekle</x-filament::button>
            </div>

            @if ($manuelCalisanlar)
                <table style="width:100%;border-collapse:collapse;font-size:.8rem">
                    @foreach ($manuelCalisanlar as $i => $c)
                        <tr>
                            <td style="padding:.25rem .5rem">{{ $c['ad_soyad'] }}</td>
                            <td style="padding:.25rem .5rem;text-align:right">
                                <button type="button" wire:click="manuelCalisanSil({{ $i }})" class="mehse-sil-dugme">✕</button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            @endif

            @include('filament.pages.partials.canli-imza', ['canliImza' => $canliImza])
        </x-filament::section>

        {{-- 3. KKD SEÇİMİ --}}
        <x-filament::section icon="heroicon-o-shield-exclamation" icon-color="info">
            <x-slot name="heading">
                3. KKD Seçimi
                <span style="font-weight:400;font-size:.8rem;color:rgb(107 114 128)">({{ count($secilenKkdler) + count($matristenGelenKkdler) }} seçili)</span>
            </x-slot>

            @if (count($this->isKalemleri))
                <div style="{{ $kutu }};margin-bottom:1rem;background:rgb(59 130 246 / .04)">
                    <div style="font-weight:700;font-size:.82rem;color:{{ $mavi }};margin-bottom:.5rem">
                        İş Kalemine Göre Doldur — KKD Seçim Matrisi'nden
                    </div>
                    <p style="font-size:.75rem;color:rgb(107 114 128);margin-bottom:.5rem">
                        Bu firma için KKD Seçim Matrisi'nde tanımlı iş kalemini seçin, o iş kalemi
                        için zorunlu KKD'ler otomatik eklensin — kişiyi atarken form hazır olsun.
                    </p>
                    <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
                        <select wire:model="secilenIsKalemi" style="border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);padding:.35rem .5rem;font-size:.8rem">
                            <option value="">— İş kalemi seçin —</option>
                            @foreach ($this->isKalemleri as $ik)
                                <option value="{{ $ik }}">{{ $ik }}</option>
                            @endforeach
                        </select>
                        <x-filament::button size="xs" wire:click="isKalemindenDoldur">Doldur</x-filament::button>
                        @if (count($matristenGelenKkdler))
                            <x-filament::button size="xs" color="gray" wire:click="matristenTemizle">Matristen Gelenleri Temizle</x-filament::button>
                        @endif
                    </div>

                    @if (count($matristenGelenKkdler))
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.35rem;margin-top:.75rem">
                            @foreach ($matristenGelenKkdler as $i => $m)
                                <div style="display:flex;justify-content:space-between;align-items:center;padding:.4rem .6rem;border-radius:.4rem;border:1px solid {{ $mavi }};background:rgb(59 130 246 / .08);font-size:.78rem">
                                    <div>
                                        {{ $m['ad'] }}
                                        <div class="mehse-soluk">{{ $m['standart'] }}</div>
                                    </div>
                                    <button type="button" wire:click="matristenSil({{ $i }})" class="mehse-sil-dugme">✕</button>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;margin-bottom:.75rem">
                <div style="display:flex;align-items:center;gap:.35rem;flex-wrap:wrap">
                    <span style="font-size:.76rem;font-weight:700;color:rgb(107 114 128)">Sektör Önerisiyle Hızlı Seç:</span>
                    <x-filament::button size="xs" color="info" icon="heroicon-o-building-office-2" wire:click="sektorKkdPaketiUygula('insaat')">Yapı / İnşaat</x-filament::button>
                    <x-filament::button size="xs" color="info" icon="heroicon-o-wrench-screwdriver" wire:click="sektorKkdPaketiUygula('uretim')">Metal / Üretim</x-filament::button>
                    <x-filament::button size="xs" color="info" icon="heroicon-o-beaker" wire:click="sektorKkdPaketiUygula('kimya')">Kimyasal / Boyahane</x-filament::button>
                    <x-filament::button size="xs" color="info" icon="heroicon-o-archive-box" wire:click="sektorKkdPaketiUygula('depo')">Depo / Lojistik</x-filament::button>
                </div>
                <x-filament::button size="xs" color="gray" wire:click="kkdSecimiTemizle">Temizle</x-filament::button>
            </div>

            {{-- Şablonlarım (11.12.2026): uzmanın kendi KKD setleri, tüm firmalarda kullanılır. --}}
            <div class="mehse-kkd-sablon">
                <div class="mehse-kkd-sablon-satir">
                    <span class="mehse-kkd-sablon-etiket">Şablonlarım:</span>
                    @forelse ($this->kkdSablonlari as $i => $s)
                        <span class="mehse-kkd-sablon-cip">
                            <button type="button" wire:click="sablonUygula({{ $i }})" title="{{ count($s['kkdler'] ?? []) + count($s['matris'] ?? []) }} KKD — seçime ekler">
                                <x-filament::icon icon="heroicon-m-bookmark" class="h-4 w-4" />{{ $s['ad'] }}
                                <small>{{ count($s['kkdler'] ?? []) + count($s['matris'] ?? []) }}</small>
                            </button>
                            <button type="button" class="mehse-kkd-sablon-sil" wire:click="sablonSil({{ $i }})"
                                wire:confirm="&quot;{{ $s['ad'] }}&quot; şablonu silinsin mi?" aria-label="{{ $s['ad'] }} şablonunu sil">
                                <x-filament::icon icon="heroicon-m-x-mark" class="h-4 w-4" />
                            </button>
                        </span>
                    @empty
                        <span class="mehse-soluk">Henüz şablon yok. Sık kullandığınız KKD setini seçip aşağıdan kaydedin.</span>
                    @endforelse
                </div>
                <form wire:submit="sablonKaydet" class="mehse-kkd-sablon-satir">
                    <label for="kkd-sablon-ad" class="sr-only">Şablon adı</label>
                    <input id="kkd-sablon-ad" type="text" wire:model="yeniSablonAdi" maxlength="60"
                        placeholder="Şablon adı (örn. Kaynakçı)" class="mehse-kkd-sablon-girdi">
                    <x-filament::button type="submit" size="sm" color="gray" icon="heroicon-o-bookmark-square">Seçimi şablon olarak kaydet</x-filament::button>
                </form>
            </div>

            @foreach ($this->kategoriler as $anahtar => $kategori)
                <details style="margin-bottom:.6rem" open>
                    <summary style="cursor:pointer;font-weight:700;font-size:.85rem;color:{{ $mavi }};margin-bottom:.4rem">
                        {{ $kategori['ad'] }} ({{ count($kategori['maddeler']) }})
                    </summary>
                    <div style="margin-bottom:.4rem">
                        <x-filament::button size="xs" color="gray" wire:click="kategoriTumunuSec('{{ $anahtar }}')">+ Kategorinin Tümünü Seç</x-filament::button>
                    </div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.35rem">
                        @foreach ($kategori['maddeler'] as $m)
                            @php $secili = in_array($anahtar.'|'.$m['ad'], $secilenKkdler, true); @endphp
                            <button type="button" wire:click="kkdToggle('{{ $anahtar }}', '{{ addslashes($m['ad']) }}')"
                                style="text-align:left;padding:.4rem .6rem;border-radius:.4rem;cursor:pointer;font-size:.78rem;
                                    border:1px solid {{ $secili ? $mavi : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $secili ? 'rgb(59 130 246 / .08)' : 'transparent' }}">
                                {{ $secili ? '☑' : '☐' }} {{ $m['ad'] }}
                                <div class="mehse-soluk">{{ $m['standart'] }}</div>
                            </button>
                        @endforeach
                    </div>
                </details>
            @endforeach
        </x-filament::section>

        {{-- 4. GEÇMİŞ FORMLAR --}}
        @if ($this->gecmisFormlar->isNotEmpty())
            <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                <x-slot name="heading">Geçmiş KKD Formları</x-slot>
                <table class="mehse-tablo">
                    @foreach ($this->gecmisFormlar as $f)
                        <tr>
                            <td style="padding:.3rem .5rem">{{ $f->form_no }} — {{ $f->teslim_tarihi?->format('d.m.Y') }} ({{ count($f->calisanlar ?? []) }} çalışan, {{ count($f->kkdler ?? []) }} KKD)</td>
                            <td style="padding:.3rem .5rem;text-align:right;white-space:nowrap">
                                <x-filament::button size="xs" color="gray" wire:click="gecmisPdf({{ $f->id }})">PDF</x-filament::button>
                                <x-filament::button size="xs" color="danger" wire:click="gecmisSil({{ $f->id }})" wire:confirm="Bu KKD zimmet formunu silmek istediğinize emin misiniz?">Sil</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </x-filament::section>
        @endif

        {{-- Yapışkan seçim özeti (site denetimi 22.11 madde 14, 11.12.2026): sayfa uzunken de
             kaç çalışan / KKD seçildiği görünür, PDF tek tıkla alınır. --}}
        @php
            $calisanSayisi = count($secilenCalisanIdler) + count($manuelCalisanlar);
            $kkdSayisi = count($secilenKkdler) + count($matristenGelenKkdler);
        @endphp
        <div class="mehse-secim-cubugu" role="region" aria-label="Seçim özeti">
            <div class="mehse-secim-cubugu-ozet" aria-live="polite">
                <span class="{{ $calisanSayisi ? '' : 'eksik' }}"><x-filament::icon icon="heroicon-m-user-group" class="h-5 w-5" /><strong>{{ $calisanSayisi }}</strong> çalışan</span>
                <span class="{{ $kkdSayisi ? '' : 'eksik' }}"><x-filament::icon icon="heroicon-m-shield-check" class="h-5 w-5" /><strong>{{ $kkdSayisi }}</strong> KKD</span>
                @if ($calisanSayisi && $kkdSayisi)
                    <span class="mehse-soluk">→ {{ $calisanSayisi }} sayfa teslim tutanağı</span>
                @else
                    <span class="mehse-soluk">{{ ! $calisanSayisi ? 'Çalışan seçin' : 'KKD seçin' }}</span>
                @endif
            </div>
            <x-filament::button icon="heroicon-o-document-arrow-down" wire:click="mountAction('pdf')"
                :disabled="! ($calisanSayisi && $kkdSayisi)">PDF Oluştur (Kaydet)</x-filament::button>
        </div>
    @else
        @include('filament.components.firma-sec-bos')
    @endif

    <style>
        .mehse-kkd-sablon { border: 1px dashed rgb(107 114 128 / .35); border-radius: .6rem; padding: .6rem .75rem; margin-bottom: .9rem; display: grid; gap: .5rem; }
        .mehse-kkd-sablon-satir { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
        .mehse-kkd-sablon-etiket { font-size: .76rem; font-weight: 700; color: rgb(75 85 99); }
        .mehse-kkd-sablon-cip { display: inline-flex; align-items: stretch; border: 1px solid color-mix(in oklab, var(--primary-500) 45%, transparent); border-radius: 999px; background: color-mix(in oklab, var(--primary-500) 7%, transparent); overflow: hidden; }
        .mehse-kkd-sablon-cip button { display: inline-flex; min-width: 36px; justify-content: center; align-items: center; gap: .3rem; min-height: 36px; padding: 0 .7rem; font-size: .8rem; font-weight: 600; color: var(--primary-700); cursor: pointer; }
        .dark .mehse-kkd-sablon-cip button { color: var(--primary-300); }
        .mehse-kkd-sablon-cip button small { font-weight: 500; color: rgb(75 85 99); }
        .mehse-kkd-sablon-cip button:hover { background: color-mix(in oklab, var(--primary-500) 14%, transparent); }
        .mehse-kkd-sablon-cip .mehse-kkd-sablon-sil { padding: 0 .5rem; color: rgb(107 114 128); border-left: 1px solid color-mix(in oklab, var(--primary-500) 30%, transparent); }
        .mehse-kkd-sablon-cip .mehse-kkd-sablon-sil:hover { color: rgb(185 28 28); background: rgb(254 226 226); }
        .mehse-kkd-sablon-girdi { min-height: 36px; min-width: 14rem; flex: 0 1 18rem; border-radius: .45rem; border: 1px solid rgb(107 114 128 / .35); padding: 0 .6rem; font-size: .85rem; background: transparent; }
        .mehse-secim-cubugu { position: sticky; bottom: .75rem; z-index: 20; margin-top: 1rem; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem;
            padding: .65rem .9rem; border-radius: .8rem; border: 1px solid color-mix(in oklab, var(--primary-500) 40%, transparent); background: rgb(255 255 255 / .96);
            box-shadow: 0 8px 24px rgb(15 23 42 / .12); backdrop-filter: blur(6px); }
        .dark .mehse-secim-cubugu { background: rgb(17 24 39 / .96); }
        .mehse-secim-cubugu-ozet { display: flex; flex-wrap: wrap; align-items: center; gap: .9rem; font-size: .9rem; }
        .mehse-secim-cubugu-ozet > span { display: inline-flex; align-items: center; gap: .35rem; }
        .mehse-secim-cubugu-ozet .eksik { color: rgb(180 83 9); }
        /* Telefonda alttaki sabit menünün üstünde dursun (mobil.css .mehse-pwa-bant ile aynı pay). */
        @media (max-width: 1023px) { .mehse-secim-cubugu { bottom: calc(5rem + env(safe-area-inset-bottom, 0px)); } }
        /* Yapışkan çubuk sayfanın son içeriğini örtmesin. */
        .fi-page:has(.mehse-secim-cubugu) { padding-bottom: 6rem; }
        @media (max-width: 1023px) { .fi-page:has(.mehse-secim-cubugu) { padding-bottom: calc(11rem + env(safe-area-inset-bottom, 0px)); } }
    </style>
</x-filament-panels::page>
