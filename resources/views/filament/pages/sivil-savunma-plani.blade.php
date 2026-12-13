@php
    $inp = 'width:100%;padding:.45rem .65rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $lbl = 'display:block;font-size:.75rem;font-weight:600;margin-bottom:.25rem;color:rgb(107 114 128)';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')

    <p class="mehse-bolum-aciklama">
        7126 sayılı Sivil Savunma Kanunu ve 6/3150 sayılı Tüzük uyarınca işyeri <strong>Sivil Savunma Planı</strong>:
        6 yasal bölüm, 7 sivil savunma servisi (mevcut Acil Durum Ekiplerinden tek tıkla doldurulabilir),
        sığınak / toplanma alanı, öncelikli kurtarılacak evraklar, revizyon takibi, PDF ve düzenlenebilir Word (.docx) çıktısı.
    </p>

    <x-filament::section icon="heroicon-o-building-office" icon-color="primary">
        <x-slot name="heading">1. İşyeri / Tesis Seçimi</x-slot>
        <div style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center">
            <select wire:model.live="firmaId" style="{{ $inp }};max-width:28rem">
                <option value="">— Firma seçin —</option>
                @foreach ($this->firmalar as $id => $ad)
                    <option value="{{ $id }}">{{ $ad }}</option>
                @endforeach
            </select>
            @if ($this->firma)
                <x-filament::button size="sm" color="gray" icon="heroicon-o-plus" wire:click="yeniPlanHazirla">Yeni Boş Plan</x-filament::button>
                <span style="font-size:.78rem;color:rgb(107 114 128)">
                    SGK: <strong>{{ $this->firma->sgk_sicil_no ?: '—' }}</strong> · Tehlike: <strong>{{ $this->firma->tehlikeSinifiEtiketi() }}</strong> · Revizyon: <strong>{{ $revizyonNo }}</strong>
                </span>
            @endif
        </div>
    </x-filament::section>

    @if ($this->firma)
        <x-filament::section icon="heroicon-o-identification" icon-color="primary">
            <x-slot name="heading">2. Tesis Künyesi ve Sorumlular</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:.75rem">
                <div><label style="{{ $lbl }}">Tesis / İşyeri Adı</label><input type="text" wire:model="tesisAdi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Faaliyet Konusu</label><input type="text" wire:model="faaliyetKonusu" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Çalışan Sayısı</label><input type="number" min="0" wire:model="calisanSayisi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Vardiya Sayısı</label><input type="number" min="1" max="4" wire:model="vardiyaSayisi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Plan Durumu</label>
                    <select wire:model="durum" style="{{ $inp }}">
                        @foreach (\App\Models\SivilSavunmaPlani::DURUMLAR as $k => $v)
                            <option value="{{ $k }}">{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label style="{{ $lbl }}">Revizyon No</label><input type="text" wire:model="revizyonNo" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Hazırlama Tarihi</label><input type="date" wire:model="hazirlamaTarihi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Geçerlilik Tarihi</label><input type="date" wire:model="gecerlilikTarihi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Onay Tarihi</label><input type="date" wire:model="onayTarihi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Sivil Savunma Amiri</label><input type="text" wire:model="sivilSavunmaAmiri" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Sivil Savunma Uzmanı</label><input type="text" wire:model="sivilSavunmaUzmani" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">İSG Uzmanı</label><input type="text" wire:model="iguAdi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">İşyeri Hekimi</label><input type="text" wire:model="isyeriHekimiAdi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">İşveren / Vekili</label><input type="text" wire:model="isverenAdi" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Sığınak Durumu / Kapasite</label><input type="text" wire:model="siginakDurumu" style="{{ $inp }}"></div>
                <div><label style="{{ $lbl }}">Toplanma Alanı</label><input type="text" wire:model="toplanmaAlani" style="{{ $inp }}"></div>
            </div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-user-group" icon-color="warning">
            <x-slot name="heading">3. Sivil Savunma Servisleri (7 Yasal Servis — 7126 s.K.)</x-slot>
            <x-slot name="description">Kontrol Merkezi, Emniyet-Kılavuz, İtfaiye, Kurtarma, İlkyardım, Sosyal Yardım ve Teknik Onarım servisleri.</x-slot>

            <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:.75rem">
                <x-filament::button size="xs" color="warning" icon="heroicon-o-bolt" wire:click="acilEkiplerdenServisDoldur">⚡ Acil Durum Ekiplerinden Otomatik Doldur</x-filament::button>
                <x-filament::button size="xs" color="gray" icon="heroicon-o-plus" wire:click="servisEkle">Servis Ekle</x-filament::button>
            </div>

            <div style="display:flex;flex-direction:column;gap:.55rem">
                @foreach ($servisler as $i => $srv)
                    <div wire:key="srv-{{ $i }}" style="border:1px solid rgb(107 114 128 / .25);border-radius:.5rem;padding:.6rem">
                        <div style="display:grid;grid-template-columns:1.2fr 1fr 1.2fr auto;gap:.5rem;align-items:end;margin-bottom:.4rem">
                            <div><label style="{{ $lbl }}">Servis Adı</label><input type="text" wire:model="servisler.{{ $i }}.ad" style="{{ $inp }}"></div>
                            <div><label style="{{ $lbl }}">Servis Amiri</label><input type="text" wire:model="servisler.{{ $i }}.amiri" placeholder="Ad Soyad" style="{{ $inp }}"></div>
                            <div><label style="{{ $lbl }}">Görevli Personel</label><input type="text" wire:model="servisler.{{ $i }}.personel" placeholder="Üye adları..." style="{{ $inp }}"></div>
                            <button type="button" wire:click="servisSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer;padding-bottom:.45rem">✕</button>
                        </div>
                        <div><label style="{{ $lbl }}">Görev ve Sorumluluklar</label><input type="text" wire:model="servisler.{{ $i }}.gorev" style="{{ $inp }}"></div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-document-text" icon-color="info">
            <x-slot name="heading">4. Plan Bölümleri (7126 s.K. — 6 Zorunlu Bölüm)</x-slot>
            <div style="display:flex;flex-direction:column;gap:.75rem">
                <div><label style="{{ $lbl }}">1. Bölüm — Tesisin Genel Durumu ve Amaç</label><textarea wire:model="bolum1TesisBilgileri" rows="3" style="{{ $inp }}"></textarea></div>
                <div><label style="{{ $lbl }}">2. Bölüm — İkaz, Alarm İşaretleri (Sarı / Kırmızı / KBRN / Beyaz) ve Karartma</label><textarea wire:model="bolum2IkazAlarm" rows="4" style="{{ $inp }}"></textarea></div>
                <div><label style="{{ $lbl }}">3. Bölüm — Tahliye, Seyreltme ve Sığınak Kullanımı</label><textarea wire:model="bolum3TahliyeSiginak" rows="3" style="{{ $inp }}"></textarea></div>
                <div><label style="{{ $lbl }}">4. Bölüm — Koruma, Güvenlik ve Enerji / Gaz Kesme</label><textarea wire:model="bolum4KorumaGuvenlik" rows="3" style="{{ $inp }}"></textarea></div>
                <div><label style="{{ $lbl }}">5. Bölüm — Yangın, Kurtarma, İlkyardım ve KBRN Müdahalesi</label><textarea wire:model="bolum5YanginKurtarma" rows="3" style="{{ $inp }}"></textarea></div>
                <div><label style="{{ $lbl }}">6. Bölüm — Eğitim, Tatbikat ve Plan Güncelleme</label><textarea wire:model="bolum6EgitimTatbikat" rows="3" style="{{ $inp }}"></textarea></div>
            </div>
        </x-filament::section>

        <x-filament::section icon="heroicon-o-archive-box" icon-color="gray">
            <x-slot name="heading">5. Öncelikli Kurtarılacak Evraklar & Acil Telefonlar</x-slot>

            <div style="margin-bottom:1rem">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.4rem">
                    <strong style="font-size:.82rem">Öncelikli Kurtarılacak Evrak / Malzeme</strong>
                    <x-filament::button size="xs" color="gray" icon="heroicon-o-plus" wire:click="evrakEkle">Satır Ekle</x-filament::button>
                </div>
                @foreach ($onemliEvraklar as $i => $ev)
                    <div wire:key="ev-{{ $i }}" style="display:grid;grid-template-columns:1.5fr 1fr 1fr 1fr auto;gap:.4rem;margin-bottom:.35rem;align-items:center">
                        <input type="text" wire:model="onemliEvraklar.{{ $i }}.ad" placeholder="Evrak / Malzeme" style="{{ $inp }}">
                        <input type="text" wire:model="onemliEvraklar.{{ $i }}.konum" placeholder="Bulunduğu Yer" style="{{ $inp }}">
                        <input type="text" wire:model="onemliEvraklar.{{ $i }}.oncelik" placeholder="Öncelik" style="{{ $inp }}">
                        <input type="text" wire:model="onemliEvraklar.{{ $i }}.sorumlu" placeholder="Sorumlu" style="{{ $inp }}">
                        <button type="button" wire:click="evrakSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer">✕</button>
                    </div>
                @endforeach
            </div>

            <div>
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.4rem">
                    <strong style="font-size:.82rem">Acil Haberleşme ve Kurum Telefonları</strong>
                    <x-filament::button size="xs" color="gray" icon="heroicon-o-plus" wire:click="telefonEkle">Telefon Ekle</x-filament::button>
                </div>
                @foreach ($acilTelefonlar as $i => $tel)
                    <div wire:key="tel-{{ $i }}" style="display:grid;grid-template-columns:1.5fr .7fr 1.3fr auto;gap:.4rem;margin-bottom:.35rem;align-items:center">
                        <input type="text" wire:model="acilTelefonlar.{{ $i }}.kurum" placeholder="Kurum / Birim" style="{{ $inp }}">
                        <input type="text" wire:model="acilTelefonlar.{{ $i }}.telefon" placeholder="Telefon" style="{{ $inp }}">
                        <input type="text" wire:model="acilTelefonlar.{{ $i }}.aciklama" placeholder="Açıklama" style="{{ $inp }}">
                        <button type="button" wire:click="telefonSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer">✕</button>
                    </div>
                @endforeach
            </div>

            <div style="margin-top:.75rem">
                <label style="{{ $lbl }}">İlave Notlar</label>
                <textarea wire:model="notlar" rows="2" placeholder="Varsa tesis özelinde ilave notlar..." style="{{ $inp }}"></textarea>
            </div>
        </x-filament::section>

        @if ($this->kayitliPlanlar->isNotEmpty())
            <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                <x-slot name="heading">Kayıtlı Sivil Savunma Planları ({{ $this->kayitliPlanlar->count() }})</x-slot>
                <table class="mehse-tablo">
                    @foreach ($this->kayitliPlanlar as $p)
                        <tr style="border-top:1px solid rgb(107 114 128 / .15)">
                            <td class="mehse-td"><strong>{{ $p->belge_no }}</strong> · Rev.{{ $p->revizyon_no }}</td>
                            <td class="mehse-td">{{ $p->durumEtiketi() }}</td>
                            <td class="mehse-td">{{ $p->hazirlama_tarihi?->format('d.m.Y') ?? '—' }} → {{ $p->gecerlilik_tarihi?->format('d.m.Y') ?? '—' }}</td>
                            <td style="padding:.35rem .5rem;text-align:right;white-space:nowrap">
                                <x-filament::button size="xs" color="gray" wire:click="planSec({{ $p->id }})">Düzenle</x-filament::button>
                                <x-filament::button size="xs" color="danger" wire:click="planPdf({{ $p->id }})">PDF</x-filament::button>
                                <x-filament::button size="xs" color="info" wire:click="planWord({{ $p->id }})">Word</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="planSil({{ $p->id }})" wire:confirm="Bu plan silinsin mi?">Sil</x-filament::button>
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
