@php
    $mavi = 'var(--mt-vurgu, rgb(37 99 235))';
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    $grad = 'linear-gradient(135deg, rgb(37 99 235), rgb(29 78 216))';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        6331 sayılı Kanun md.20 uyarınca çalışan temsilcisi <strong>seçim</strong> süreci: duyuru → aday başvuruları →
        kesin aday listesi → oy pusulası → seçim sonucu atama tutanağı. Doğrudan atama için "Atama Yazıları"
        sayfasını kullanabilirsiniz.
    </p>

    <div style="{{ $kutu }};background:{{ $grad }};color:#fff;border:none;display:flex;align-items:center;gap:.6rem">
        <x-filament::icon icon="heroicon-o-user-group" style="width:1.4rem;height:1.4rem"/>
        <span style="font-size:1.05rem;font-weight:800">Çalışan Temsilcisi Seçimi</span>
    </div>

    @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'calisan_temsilcisi'])

    <x-filament::section icon="heroicon-o-building-office" icon-color="primary">
        <x-slot name="heading">1. Firma Seçin</x-slot>

        <select wire:model.live="firmaId"
            style="width:100%;max-width:28rem;padding:.55rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
            <option value="">— Firma seçin —</option>
            @foreach ($this->firmalar as $id => $ad)
                <option value="{{ $id }}">{{ $ad }}</option>
            @endforeach
        </select>
    </x-filament::section>

    @if ($this->firma)
        @php
            $tonRenk = ['yesil' => '#16a34a', 'sari' => '#d97706', 'kirmizi' => '#dc2626', 'mavi' => '#2563eb', 'notr' => '#64748b'];
        @endphp
        <div class="acil-kpi-grid">
            @foreach ($this->ustKpi as $kart)
                <div class="acil-kpi" style="border-top-color:{{ $tonRenk[$kart['ton']] ?? 'var(--mt-vurgu, #2563eb)' }}">
                    <div class="acil-kpi-lbl">{{ $kart['etiket'] }}</div>
                    <div class="acil-kpi-val" style="font-size:1.25rem">{{ $kart['deger'] }}</div>
                    <div class="acil-kpi-sub">{{ $kart['alt'] }}</div>
                </div>
            @endforeach
        </div>

        <x-filament::section icon="heroicon-o-megaphone" icon-color="primary">
            <x-slot name="heading">2. Seçim Bilgileri</x-slot>
            <x-slot name="description">Duyuru, aday listesi ve oy pusulasında kullanılır.</x-slot>

            <div class="mehse-izgara">
                <div>
                    <label class="mehse-etiket">İşyeri Çalışan Sayısı</label>
                    <input type="number" min="0" wire:model="isyeriCalisanSayisi"
                        class="mehse-girdi">
                </div>
                <div>
                    <label class="mehse-etiket">Zorunlu Temsilci Sayısı</label>
                    <input type="number" min="0" wire:model="zorunluTemsilciSayisi"
                        class="mehse-girdi">
                    <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.2rem">6331 md.20 kademesine göre önerilir (1 çalışanda muaf), gerekirse değiştirin.</p>
                </div>
                <div>
                    <label class="mehse-etiket">Aday Başvuru Son Tarihi</label>
                    <input type="date" wire:model="adayBasvuruSonTarihi"
                        class="mehse-girdi">
                </div>
                <div>
                    <label class="mehse-etiket">Seçim Tarihi</label>
                    <input type="date" wire:model="secimTarihi"
                        class="mehse-girdi">
                </div>
                <div>
                    <label class="mehse-etiket">Seçim Saati</label>
                    <input type="time" wire:model="secimSaati"
                        class="mehse-girdi">
                </div>
                <div>
                    <label class="mehse-etiket">Seçim Yeri</label>
                    <input type="text" wire:model="secimYeri" placeholder="Örn: Toplantı Salonu"
                        class="mehse-girdi">
                </div>
                <div>
                    <label class="mehse-etiket">Görevlendirme Tarihi</label>
                    <input type="date" wire:model="gorevlendirmeTarihi"
                        class="mehse-girdi">
                    <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.2rem">Boş bırakılırsa seçim tarihi kullanılır (Atama Tutanağı için).</p>
                </div>
            </div>

            <div style="margin-top:1rem">
                <x-filament::button size="sm" color="gray" wire:click="kaydetVeBildir">Kaydet</x-filament::button>
            </div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-list-bullet" icon-color="primary">
            @php
                $seciliSayisi = collect($adaylar)->filter(fn ($a, $idx) => ! empty($a['secildi']) || ($secilenAdayIndex === $idx && ! collect($adaylar)->contains(fn ($x) => ! empty($x['secildi']))))->count();
                $kota = max(1, (int) ($zorunluTemsilciSayisi ?? 1));
            @endphp
            <x-slot name="heading">3. Adaylar (Seçilen: {{ $seciliSayisi }} / {{ $kota }} zorunlu)</x-slot>
            <x-slot name="description">Kesin Aday Listesi ve Oy Pusulası bu listeden üretilir. 6331 m.20/2 gereği birden fazla temsilci seçildiğinde aralarından ★ Baş Temsilci belirleyin.</x-slot>

            @if ($this->calisanlar->isNotEmpty())
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-bottom:.75rem">
                    <select wire:model="seciliAdayCalisanId" class="mehse-girdi" style="max-width:22rem;padding:.4rem .6rem">
                        <option value="">— Aktif personelden hızlı aday seç —</option>
                        @foreach ($this->calisanlar as $c)
                            <option value="{{ $c->id }}">{{ $c->ad_soyad }}{{ $c->gorev ? ' — '.$c->gorev : '' }}</option>
                        @endforeach
                    </select>
                    <x-filament::button size="sm" color="info" icon="heroicon-o-user-plus" wire:click="calisanAdayEkle">Personelden Ekle</x-filament::button>
                </div>
            @endif

            <div style="display:flex;flex-direction:column;gap:.5rem">
                @forelse ($adaylar as $i => $aday)
                    @php
                        $secili = ! empty($aday['secildi']) || ($secilenAdayIndex === $i && ! collect($adaylar)->contains(fn ($x) => ! empty($x['secildi'])));
                        $bas = $secili && ($kota >= 2 || $seciliSayisi >= 2) && (! empty($aday['bas_temsilci']) || $secilenAdayIndex === $i);
                    @endphp
                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;padding:.5rem;border-radius:.5rem;
                        border:1px solid {{ $secili ? $mavi : 'rgb(107 114 128 / .3)' }};
                        background:{{ $secili ? 'rgb(37 99 235 / .08)' : 'transparent' }}">
                        <input type="text" wire:model="adaylar.{{ $i }}.ad_soyad" placeholder="Ad Soyad"
                            style="flex:2 1 11rem;padding:.4rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                        <input type="text" wire:model="adaylar.{{ $i }}.unvan" placeholder="Unvan / Görev"
                            style="flex:1 1 8rem;padding:.4rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                        <input type="number" min="0" wire:model="adaylar.{{ $i }}.oy" placeholder="Oy" title="Alınan geçerli oy sayısı"
                            style="width:4.8rem;padding:.4rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                        <button type="button" wire:click="kazananSec({{ $i }})" title="Seçim kazananı olarak işaretle / kaldır"
                            style="background:none;border:none;cursor:pointer;font-size:1.1rem;color:{{ $secili ? 'var(--mt-basari, #16a34a)' : 'rgb(107 114 128 / .45)' }}">
                            {{ $secili ? '✓' : '○' }}
                        </button>
                        @if ($kota >= 2 || $seciliSayisi >= 2)
                            <button type="button" wire:click="basTemsilciSec({{ $i }})" title="Baş Temsilci (6331 m.20/2)"
                                style="background:none;border:none;cursor:pointer;font-size:.82rem;font-weight:700;color:{{ $bas ? 'var(--mt-uyari, #d97706)' : 'rgb(107 114 128 / .45)' }}">
                                {{ $bas ? '★ Baş Temsilci' : '☆' }}
                            </button>
                        @endif
                        <button type="button" wire:click="adaySil({{ $i }})" title="Sil"
                            style="background:none;border:none;cursor:pointer;color:var(--mt-tehlike, #dc2626)">✕</button>
                    </div>
                @empty
                    <p style="font-size:.82rem;color:rgb(107 114 128)">Henüz aday eklenmedi.</p>
                @endforelse
            </div>

            <div style="margin-top:.75rem">
                <x-filament::button size="sm" color="gray" icon="heroicon-o-plus" wire:click="adayEkle">Aday Ekle</x-filament::button>
            </div>
        </x-filament::section>

        @if ($this->atamaEgitim)
            <x-filament::section icon="heroicon-o-document-check" icon-color="primary">
                <x-slot name="heading">Atama yazısı ve eğitim</x-slot>
                <x-slot name="description">Kazanan kaydedilince atama yazısı otomatik hazırlanır; çalışan temsilcisi eğitimi kaydı olmayanlara eğitim verilmelidir.</x-slot>
                <div class="overflow-x-auto">
                <table class="mehse-tablo">
                    @foreach ($this->atamaEgitim as $t)
                        <tr style="border-top:1px solid rgb(107 114 128 / .15)">
                            <td style="padding:.45rem .4rem;font-weight:700">{{ $t['ad_soyad'] }}@if ($t['unvan']) <span style="font-weight:400;color:rgb(107 114 128)">— {{ $t['unvan'] }}</span>@endif</td>
                            <td style="padding:.45rem .4rem;color:{{ $t['atama'] ? 'var(--mt-basari, #16a34a)' : 'var(--mt-uyari, #d97706)' }}">{{ $t['atama'] ? '✓ Atama yazısı var' : '⚠ Atama yazısı yok' }}</td>
                            <td style="padding:.45rem .4rem;color:{{ $t['egitim_yok'] ? 'var(--mt-uyari, #d97706)' : 'var(--mt-basari, #16a34a)' }}">{{ $t['egitim_yok'] ? '⚠ Eğitimi yok' : '✓ Eğitim kaydı var' }}</td>
                        </tr>
                    @endforeach
                </table>
                </div>
                <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.6rem">
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-document-arrow-down" wire:click="temsilciAtamaPdf">Atama yazısı (PDF)</x-filament::button>
                    <x-filament::button size="sm" color="info" icon="heroicon-o-user-group" wire:click="kurulaAktar">İSG Kuruluna Ekle</x-filament::button>
                    @php $pl = \App\Support\EkipAtamaEgitim::temsilciPlanliEgitim($this->firma); @endphp
                    @if ($pl)
                        <span style="font-size:.78rem;color:rgb(37 99 235);align-self:center">📋 Eğitim Katılım'da planlandı: <strong>{{ $pl->belge_no }}</strong> ({{ $pl->katilimciSayisi() }} kişi)</span>
                    @endif
                    <x-filament::button tag="a" size="sm" color="warning" icon="heroicon-o-academic-cap" :href="\App\Filament\Pages\EgitimKatilim::getUrl(['firma' => $this->firma->id, 'baslik' => 'calisan_temsilcisi'])">Eğitim Katılım'da aç</x-filament::button>
                    <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-check-circle" :href="\App\Filament\Pages\EgitimYenilemeTakibi::getUrl(['firma' => $this->firma->id, 'sekme' => 'kayitlar'])">Katılım / Sonuç gir</x-filament::button>
                </div>
            </x-filament::section>
        @endif
    @else
        @include('filament.components.firma-sec-bos')
    @endif

    <div style="{{ $kutu }};background:rgb(59 130 246 / .06);border-color:rgb(59 130 246 / .25)">
        <div style="display:flex;align-items:center;gap:.5rem;font-weight:700;color:{{ $mavi }};margin-bottom:.5rem">
            <x-filament::icon icon="heroicon-o-information-circle" style="width:1.15rem;height:1.15rem"/>
            Bilgi
        </div>
        <p style="margin:0;font-size:.78rem;opacity:.85;line-height:1.6">
            Aday başvuru süresi 6331 sayılı Kanun ve Çalışan Temsilcisinin Nitelikleri ve Seçilme Usul ve Esaslarına
            İlişkin Tebliğ uyarınca yedi günden az olamaz; görev süresi <strong>5 yıldır (Tebliğ m.8/5)</strong>. Zorunlu temsilci sayısı çalışan sayısına göre kademeli
            olarak belirlenir (1 çalışan: muaf, 2–50: 1, 51–100: 2, 101–500: 3, 501–1000: 4, 1001–2000: 5, 2001+: 6) — sistem bu
            kademeye göre öneri sunar, siz gerekirse değiştirebilirsiniz.
        </p>
    </div>
</x-filament-panels::page>
