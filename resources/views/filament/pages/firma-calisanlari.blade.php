@php
    $firma = $this->firma;
    $kart = 'border:1px solid rgb(107 114 128 / .24);border-radius:.85rem;padding:1rem 1.15rem;background:var(--fi-body-bg, transparent)';
    $inp = 'width:100%;padding:.5rem .7rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .32);background:transparent;font-size:.84rem';
    $lbl = 'display:block;font-size:.76rem;font-weight:600;margin-bottom:.25rem';
@endphp

<x-filament-panels::page>
    <div style="display:flex;flex-direction:column;gap:1.1rem">

        {{-- ÜST BAR: FİRMA ANASAYFASINA DÖN + FİRMA SEÇİCİ + EXCEL ŞABLONU --}}
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap">
            <div>
                <div style="display:flex;align-items:center;gap:.55rem;margin-bottom:.35rem;flex-wrap:wrap">
                    @if ($firma)
                        <a href="{{ \App\Filament\Pages\FirmaAnasayfasi::getUrl(['firma' => $firma->id]) }}"
                            style="font-size:.78rem;font-weight:700;color:rgb(15 118 110);text-decoration:none">← Firma Anasayfası</a>
                        <span style="color:rgb(107 114 128 / .4)">|</span>
                    @endif
                    <select wire:model.live="firmaId"
                        style="padding:.35rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem;font-weight:700;max-width:24rem">
                        <option value="">— Firma seçin —</option>
                        @foreach ($this->firmalar as $id => $ad)
                            <option value="{{ $id }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                </div>
                <h1 style="font-size:1.5rem;font-weight:800;margin:0">Çalışan listesi</h1>
                @if ($firma)
                    <p style="margin:.25rem 0 0;font-size:.84rem;color:rgb(107 114 128)">
                        <strong>{{ $firma->unvan }}</strong> · {{ $this->aktifSayi }} aktif çalışan. Eğitim kayıtları, sağlık gözetimi, acil ekipler ve KKD modülleri bu listeden beslenir.
                    </p>
                @endif
            </div>

            <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-arrow-down-tray" wire:click="sablonIndir">
                    Excel şablonunu indir
                </x-filament::button>
                @if ($firma && $this->aktifSayi > 0)
                    <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-table-cells" wire:click="excelIndir">Excel</x-filament::button>
                    <x-filament::button size="sm" color="gray" outlined icon="heroicon-o-document-arrow-down" wire:click="pdfIndir">PDF</x-filament::button>
                @endif
            </div>
        </div>

        @if (! $firma)
            <div style="{{ $kart }};text-align:center;padding:2rem;color:rgb(107 114 128)">
                Çalışan eklemek veya görüntülemek için yukarıdan bir firma seçin.
            </div>
        @else
            {{-- 1. EXCEL'DEN / TOPLU EKLE KARTI (#calisan-dosya) --}}
            <div id="calisan-dosya" style="{{ $kart }}">
                <button type="button" wire:click="$toggle('topluAcik')"
                    style="width:100%;display:flex;justify-content:space-between;align-items:center;background:none;border:none;cursor:pointer;padding:0;color:inherit;text-align:left">
                    <span style="font-weight:800;font-size:.92rem">{{ $topluAcik ? '▼' : '▶' }} Excel'den / Toplu çalışan ekle</span>
                    <span style="font-size:.75rem;color:rgb(107 114 128)">Excel · Toplu Yapıştır · SGK PDF</span>
                </button>

                @if ($topluAcik)
                    {{-- 3 TOPLU EKLEME SEÇENEĞİ SEKMELERİ --}}
                    <div style="display:flex;gap:.45rem;flex-wrap:wrap;margin:.85rem 0;padding-top:.75rem;border-top:1px solid rgb(107 114 128 / .15)">
                        @foreach ([
                            'excel' => '📊 Excel / CSV Dosyasından Yükle',
                            'metin' => '📋 Toplu Metin / Tablo Yapıştır',
                            'sgk' => '📄 SGK İşe Giriş PDF\'inden Ekle',
                        ] as $sekme => $etiket)
                            @php $aktif = $topluSekme === $sekme; @endphp
                            <button type="button" wire:click="$set('topluSekme', '{{ $sekme }}')"
                                style="padding:.4rem .8rem;border-radius:.5rem;font-size:.8rem;font-weight:700;cursor:pointer;
                                    border:1px solid {{ $aktif ? 'rgb(15 118 110)' : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $aktif ? 'rgb(15 118 110)' : 'transparent' }};
                                    color:{{ $aktif ? '#fff' : 'inherit' }}">
                                {{ $etiket }}
                            </button>
                        @endforeach
                    </div>

                    @if ($topluSekme === 'excel')
                        <div style="display:flex;align-items:center;gap:.85rem;flex-wrap:wrap">
                            <label style="font-size:.84rem;font-weight:700">Excel dosyası:</label>
                            <input type="file" wire:model="excelDosyasi" accept=".xlsx,.xls,.csv" style="font-size:.82rem">
                            <x-filament::button size="sm" color="success" wire:click="excelYukle" wire:loading.attr="disabled">
                                Yükle
                            </x-filament::button>
                        </div>
                        <label style="display:inline-flex;align-items:center;gap:.45rem;font-size:.78rem;color:rgb(107 114 128);margin-top:.65rem;cursor:pointer">
                            <input type="checkbox" wire:model="eksikleriPasifeAl">
                            Excel'de yer almayan mevcut aktif çalışanları pasife al (işten ayrılanları temizle; silmez)
                        </label>
                        <p style="margin:.45rem 0 0;font-size:.78rem;color:rgb(107 114 128)">
                            Şablonu indirin, doldurun, buradan yükleyin. Aynı T.C. veya Ad Soyad güncellenir (mükerrer oluşmaz); hatalı satırlar sebepli raporlanır.
                        </p>
                    @elseif ($topluSekme === 'metin')
                        <div>
                            <label style="{{ $lbl }}">Her satıra 1 çalışan yapıştırın (Excel, WhatsApp veya Word'den doğrudan kopyalayabilirsiniz)</label>
                            <textarea wire:model.live.debounce.300ms="topluMetin" rows="6"
                                placeholder="Örnekler (Tab, ; veya , ile ayırabilir ya da yalnız Ad Soyad yazabilirsiniz):&#10;Ahmet Yılmaz ; 12345678901 ; Kaynakçı ; Üretim ; 0532 111 22 33 ; 01.03.2025&#10;Mehmet Kaya ; 98765432109 ; Forklift Operatörü ; Depo&#10;Ayşe Demir"
                                style="{{ $inp }};font-family:ui-monospace,monospace;font-size:.8rem"></textarea>
                            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:.55rem;flex-wrap:wrap;gap:.5rem">
                                <span style="font-size:.78rem;color:rgb(107 114 128)">
                                    Algılanan geçerli satır: <strong>{{ $this->topluMetinSatirSayisi }}</strong> · 11 haneli T.C., telefon ve tarih otomatik tanınır.
                                </span>
                                <x-filament::button size="sm" color="success" icon="heroicon-o-user-plus" wire:click="topluMetinEkle" :disabled="$this->topluMetinSatirSayisi === 0">
                                    {{ $this->topluMetinSatirSayisi }} Çalışanı Toplu Ekle
                                </x-filament::button>
                            </div>
                        </div>
                    @else
                        <div style="display:flex;align-items:center;gap:.85rem;flex-wrap:wrap">
                            <label style="font-size:.84rem;font-weight:700">SGK İşe Giriş PDF'leri:</label>
                            <input type="file" wire:model="sgkDosyalari" multiple accept=".pdf" style="font-size:.82rem">
                            <x-filament::button size="sm" color="success" wire:click="sgkPdfYukle" wire:loading.attr="disabled">
                                PDF'lerden Ekle
                            </x-filament::button>
                        </div>
                        <p style="margin:.5rem 0 0;font-size:.78rem;color:rgb(107 114 128)">
                            Birden fazla SGK İşe Giriş Bildirgesi PDF'ini aynı anda seçebilirsiniz; T.C., Ad Soyad, İşe Giriş ve Görev otomatik çıkarılır.
                        </p>
                    @endif

                    @if ($topluOzet)
                        <div style="margin-top:.75rem;padding:.55rem .8rem;border-radius:.5rem;background:rgb(21 128 61 / .08);border:1px solid rgb(21 128 61 / .35);font-size:.8rem">
                            ✓ <strong>{{ $topluOzet }}</strong>
                        </div>
                    @endif
                    @if ($topluHatalar)
                        <div style="margin-top:.55rem;padding:.55rem .8rem;border-radius:.5rem;background:rgb(220 38 38 / .08);border:1px solid rgb(220 38 38 / .35);font-size:.78rem">
                            <strong>Raporlanan Satırlar:</strong>
                            <ul style="margin:.3rem 0 0;padding-left:1.1rem">
                                @foreach (array_slice($topluHatalar, 0, 10) as $h)
                                    <li>{{ $h }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endif
            </div>

            {{-- 2. "+ YENİ ÇALIŞAN EKLE" (4 SÜTUNLU SADE FORM) --}}
            <div style="{{ $kart }}">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem">
                    <x-filament::button size="sm" color="success" icon="heroicon-o-plus" wire:click="$toggle('yeniFormAcik')">
                        {{ $duzenlenenId ? 'Çalışanı Düzenle' : '+ Yeni çalışan ekle' }}
                    </x-filament::button>
                    @if ($duzenlenenId)
                        <x-filament::button size="xs" color="gray" wire:click="formTemizle">İptal</x-filament::button>
                    @endif
                </div>

                @if ($yeniFormAcik)
                    <div style="margin-top:1rem;padding-top:.9rem;border-top:1px solid rgb(107 114 128 / .16)">
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.8rem">
                            <div>
                                <label style="{{ $lbl }}">TC Kimlik No</label>
                                <input type="text" inputmode="numeric" maxlength="11" wire:model="tcNo" placeholder="11 haneli T.C." style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Adı <span style="color:var(--mt-tehlike, #dc2626)">*</span></label>
                                <input type="text" maxlength="100" wire:model="ad" placeholder="Adı" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Soyadı</label>
                                <input type="text" maxlength="100" wire:model="soyad" placeholder="Soyadı" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Doğum tarihi</label>
                                <input type="date" wire:model="dogumTarihi" style="{{ $inp }}">
                            </div>

                            <div>
                                <label style="{{ $lbl }}">Cinsiyeti</label>
                                <select wire:model="cinsiyet" style="{{ $inp }}">
                                    <option value="">Seçilmedi</option>
                                    <option value="kadin">Kadın</option>
                                    <option value="erkek">Erkek</option>
                                </select>
                            </div>
                            <div>
                                <label style="{{ $lbl }}">İşe giriş tarihi</label>
                                <input type="date" wire:model="iseGirisTarihi" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Meslek kodu / unvan</label>
                                <input type="text" maxlength="60" wire:model="meslekKodu" placeholder="Kod ya da meslek adı" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Eğitim durumu</label>
                                <select wire:model="egitimDurumu" style="{{ $inp }}">
                                    @foreach (\App\Filament\Pages\FirmaCalisanlari::EGITIM_DURUMLARI as $k => $v)
                                        <option value="{{ $k }}">{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label style="{{ $lbl }}">Sicil no</label>
                                <input type="text" maxlength="40" wire:model="sicilNo" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Telefon</label>
                                <input type="tel" inputmode="tel" maxlength="40" wire:model="telefon" placeholder="0532 111 22 33" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Görevi</label>
                                <input type="text" maxlength="200" wire:model="gorevi" placeholder="Örn: Kaynakçı, Formen" style="{{ $inp }}">
                            </div>
                            <div>
                                <label style="{{ $lbl }}">Bölümü</label>
                                <input type="text" maxlength="200" list="firma-bolumleri" wire:model="bolumu" placeholder="Örn: Üretim, Şantiye" style="{{ $inp }}">
                                <datalist id="firma-bolumleri">
                                    @foreach ($this->mevcutBolumler as $b)
                                        <option value="{{ $b }}"></option>
                                    @endforeach
                                </datalist>
                                <div style="font-size:.7rem;color:rgb(107 114 128);margin-top:.2rem">Risk değerlendirmesindeki bölümle aynı yazılırsa KKD ve eğitim otomatik eşlenir.</div>
                            </div>
                        </div>

                        <div style="margin-top:.85rem;display:flex;flex-direction:column;gap:.45rem">
                            <label style="display:flex;align-items:flex-start;gap:.5rem;font-size:.8rem;cursor:pointer">
                                <input type="checkbox" wire:model="mesleki3308" style="margin-top:.15rem">
                                <span>
                                    <strong>3308 sayılı Kanun kapsamında mesleki ve teknik eğitim okulu mezunu</strong>
                                    <span style="display:block;font-size:.72rem;color:rgb(107 114 128)">
                                        Yalnız 18 yaşından küçük çalışan için sonuç doğurur (Çocuk ve Genç İşçiler Yön. m.5). Sıcak iş, kapalı alan, kazı ve gece çalışmasına 18 yaş altı çalışan eklenemez.
                                    </span>
                                </span>
                            </label>
                            <label style="display:inline-flex;align-items:center;gap:.5rem;font-size:.8rem;cursor:pointer">
                                <input type="checkbox" wire:model="agirTehlikeli">
                                <span>Ağır ve tehlikeli işte çalışıyor</span>
                            </label>
                        </div>

                        <div style="margin-top:.95rem;display:flex;gap:.5rem;flex-wrap:wrap">
                            <x-filament::button size="sm" color="success" wire:click="calisanKaydet(false)">
                                {{ $duzenlenenId ? 'Güncelle' : 'Kaydet' }}
                            </x-filament::button>
                            @if (! $duzenlenenId)
                                <x-filament::button size="sm" color="gray" wire:click="calisanKaydet(true)">
                                    Kaydet ve Yeni Ekle
                                </x-filament::button>
                            @endif
                        </div>
                    </div>
                @endif
            </div>

            {{-- 3. ÇALIŞAN TABLOSU / BOŞ DURUM --}}
            @if ($this->calisanlar->isEmpty() && trim($arama) === '' && $durumFiltre === 'aktif')
                <div style="border:1.5px dashed rgb(107 114 128 / .35);border-radius:.85rem;padding:1.75rem;text-align:center;color:rgb(107 114 128);font-size:.86rem">
                    Henüz çalışan kaydı yok
                    @if ($firma->calisan_sayisi > 0)
                        (kurulumda yalnız sayı girildi: <strong>{{ $firma->calisan_sayisi }}</strong>)
                    @endif.
                    Yukarıdan tek tek, Excel şablonuyla, toplu yapıştırarak veya SGK PDF'inden ekleyin.
                </div>
            @else
                <div style="{{ $kart }}">
                    <div style="display:flex;gap:.65rem;flex-wrap:wrap;margin-bottom:.85rem;align-items:center">
                        <input type="search" wire:model.live.debounce.250ms="arama" placeholder="Ad soyad, T.C., görev, bölüm veya telefon ara..."
                            style="{{ $inp }};flex:1;min-width:220px">
                        <select wire:model.live="durumFiltre" style="{{ $inp }};width:auto;min-width:140px">
                            <option value="aktif">Aktif çalışanlar</option>
                            <option value="pasif">Pasif / Ayrılanlar</option>
                            <option value="tumu">Tümü</option>
                        </select>
                        <span style="font-size:.78rem;color:rgb(107 114 128)">{{ $this->calisanlar->count() }} kayıt</span>
                    </div>

                    @if (count($seciliIdler) > 0)
                        <div style="display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;padding:.55rem .8rem;margin-bottom:.75rem;border-radius:.55rem;background:rgb(15 118 110 / .08);border:1px solid rgb(15 118 110 / .35)">
                            <span style="font-size:.8rem;font-weight:800;color:rgb(15 118 110)">✓ {{ count($seciliIdler) }} çalışan seçildi</span>
                            <x-filament::button size="xs" color="warning" wire:click="topluDurumDegistir(false)">Seçilenleri Pasife Al</x-filament::button>
                            <x-filament::button size="xs" color="success" outlined wire:click="topluDurumDegistir(true)">Aktife Al</x-filament::button>
                            <button type="button" wire:click="$set('seciliIdler', [])" style="font-size:.74rem;color:rgb(107 114 128);background:none;border:none;cursor:pointer">Temizle</button>
                        </div>
                    @endif

                    <div style="overflow-x:auto">
                        <table style="width:100%;border-collapse:collapse;font-size:.81rem">
                            <thead>
                                <tr style="text-align:left;border-bottom:1px solid rgb(107 114 128 / .24);color:rgb(107 114 128);font-size:.72rem;text-transform:uppercase">
                                    <th style="padding:.45rem .3rem;width:26px"></th>
                                    <th style="padding:.45rem .5rem">Ad Soyad</th>
                                    <th style="padding:.45rem .5rem">T.C.</th>
                                    <th style="padding:.45rem .5rem">Görevi</th>
                                    <th style="padding:.45rem .5rem">Bölüm</th>
                                    <th style="padding:.45rem .5rem">İşe Giriş</th>
                                    <th style="padding:.45rem .5rem">Telefon</th>
                                    <th style="padding:.45rem .5rem">Durum</th>
                                    <th style="padding:.45rem .5rem;text-align:right">İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($this->calisanlar as $c)
                                    <tr wire:key="cal-{{ $c->id }}" style="border-bottom:1px solid rgb(107 114 128 / .12)">
                                        <td style="padding:.5rem .3rem"><input type="checkbox" wire:model.live="seciliIdler" value="{{ $c->id }}"></td>
                                        <td style="padding:.5rem;font-weight:700">{{ $c->ad_soyad }}</td>
                                        <td style="padding:.5rem;font-family:monospace;font-size:.76rem">{{ $c->maskeliTc() ?: '—' }}</td>
                                        <td style="padding:.5rem">{{ $c->gorev ?: '—' }}</td>
                                        <td style="padding:.5rem">{{ $c->departman ?: '—' }}</td>
                                        <td style="padding:.5rem;white-space:nowrap">{{ $c->ise_giris?->format('d.m.Y') ?? '—' }}</td>
                                        <td style="padding:.5rem;white-space:nowrap">{{ $c->telefon ?: '—' }}</td>
                                        <td style="padding:.5rem">
                                            <span style="font-size:.72rem;font-weight:700;padding:.12rem .45rem;border-radius:999px;
                                                background:{{ $c->aktif ? 'rgb(21 128 61 / .12)' : 'rgb(107 114 128 / .15)' }};
                                                color:{{ $c->aktif ? 'var(--mt-basari, #15803d)' : 'rgb(107 114 128)' }}">
                                                {{ $c->aktif ? 'Aktif' : 'Pasif' }}
                                            </span>
                                        </td>
                                        <td style="padding:.5rem;text-align:right;white-space:nowrap">
                                            <x-filament::button size="xs" color="gray" wire:click="duzenle({{ $c->id }})">Düzenle</x-filament::button>
                                            <x-filament::button size="xs" color="warning" wire:click="durumDegistir({{ $c->id }})">{{ $c->aktif ? 'Pasif' : 'Aktif' }}</x-filament::button>
                                            <x-filament::button size="xs" color="danger" wire:click="sil({{ $c->id }})" wire:confirm="{{ $c->ad_soyad }} silinsin mi?">Sil</x-filament::button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" style="padding:1.25rem;text-align:center;color:rgb(107 114 128)">Bu filtreye uygun çalışan bulunamadı.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
