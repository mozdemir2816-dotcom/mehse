@php
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    $girdi = 'width:100%;padding:.42rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $toplamKart = count(\App\Support\ToolboxKartlari::liste());
    $toplamPaket = count(\App\Support\UcluSahaPaketi::konular());
    $oneCikanlar = \App\Support\ToolboxKartlari::oneCikanSablonlar();
    $seciliCalisanIdleri = collect($katilimciSatirlari)->pluck('calisan_id')->filter()->map(fn ($id) => (int) $id)->all();
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Vardiya başı <strong>5 dakikalık Toolbox oturumları ve dijital yoklama</strong> oluşturup tek sayfa A4 PDF katılım tutanağı üretin;
        <strong>{{ $toplamKart }} hazır mobil ToolBox kartına</strong>, <strong>{{ $toplamPaket }} konuluk 3'lü Saha Paketine</strong> ve kişisel arşivinize tek yerden ulaşın.
    </p>

    {{-- SAHA OTURUMU OLUŞTUR & DİJİTAL YOKLAMA --}}
    <x-filament::section icon="heroicon-o-megaphone" icon-color="primary">
        <x-slot name="heading">🗣️ Saha Toolbox Oturumu Oluştur &amp; Dijital Yoklama</x-slot>
        <x-slot name="description">12 öne çıkan (veya 102 hazır) konudan birini seçin, aktif çalışanları tek tıkla ekleyin, fotoğraf yükleyin ve A4 PDF Katılım Tutanağı alın.</x-slot>
        <x-slot name="afterHeader">
            @if ($this->firma)
                <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                    <x-filament::button size="xs" color="gray" wire:click="yeniOturumHazirla">Yeni Oturum</x-filament::button>
                    <x-filament::button size="xs" color="primary" icon="heroicon-o-check" wire:click="oturumKaydet">Oturumu Kaydet</x-filament::button>
                    <x-filament::button size="xs" color="danger" icon="heroicon-o-document-arrow-down" wire:click="oturumPdfIndir">PDF Tutanak</x-filament::button>
                </div>
            @endif
        </x-slot>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.7rem;align-items:end">
            <div>
                <label style="font-size:.75rem;font-weight:700;display:block;margin-bottom:.2rem">İşyeri (Firma)</label>
                <select wire:model.live="firmaId" style="{{ $girdi }}">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $fId => $fAd)
                        <option value="{{ $fId }}">{{ $fAd }}</option>
                    @endforeach
                </select>
            </div>
            @if ($this->firma)
                <div>
                    <label style="font-size:.75rem;font-weight:700;display:block;margin-bottom:.2rem">Hazır Konu Şablonu (12 Öne Çıkan)</label>
                    <select wire:change="sablonSec($event.target.value)" style="{{ $girdi }}">
                        <option value="">— Şablon seçerek otomatik doldur —</option>
                        @foreach ($oneCikanlar as $sKod => $sKart)
                            <option value="{{ $sKod }}" @selected($sablonAnahtari === $sKod)>{{ $sKart['baslik'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label style="font-size:.75rem;font-weight:700;display:block;margin-bottom:.2rem">Konuşma Başlığı *</label>
                    <input type="text" wire:model="oturumBaslik" placeholder="Örn: Yüksekte Çalışma & Emniyet Kemeri" style="{{ $girdi }}">
                </div>
                <div>
                    <label style="font-size:.75rem;font-weight:700;display:block;margin-bottom:.2rem">Tarih / Saat / Süre (dk)</label>
                    <div style="display:grid;grid-template-columns:1fr 78px 58px;gap:.35rem">
                        <input type="date" wire:model="oturumTarih" style="{{ $girdi }}">
                        <input type="text" wire:model="oturumSaat" placeholder="08:30" style="{{ $girdi }}">
                        <input type="number" min="1" max="120" wire:model="oturumSureDk" style="{{ $girdi }}">
                    </div>
                </div>
                <div>
                    <label style="font-size:.75rem;font-weight:700;display:block;margin-bottom:.2rem">Çalışma Alanı / Saha</label>
                    <input type="text" wire:model="oturumCalismaAlani" placeholder="Örn: A Blok Çatı / Kaynak Atölyesi" style="{{ $girdi }}">
                </div>
                <div>
                    <label style="font-size:.75rem;font-weight:700;display:block;margin-bottom:.2rem">Eğitimi Veren Ad Soyad</label>
                    <input type="text" wire:model="oturumEgitici" style="{{ $girdi }}">
                </div>
                <div>
                    <label style="font-size:.75rem;font-weight:700;display:block;margin-bottom:.2rem">Durum</label>
                    <select wire:model="oturumDurum" style="{{ $girdi }}">
                        <option value="tamamlandi">Tamamlandı</option>
                        <option value="taslak">Taslak</option>
                    </select>
                </div>
                <div>
                    <label style="font-size:.75rem;font-weight:700;display:block;margin-bottom:.2rem">Saha Grup Fotoğrafı (Opsiyonel)</label>
                    <input type="file" accept=".jpg,.jpeg,.png,.webp" wire:model="oturumFoto" style="{{ $girdi }}">
                    @if ($mevcutFotoYolu)
                        <a href="{{ url('/storage/'.$mevcutFotoYolu) }}" target="_blank" style="display:inline-block;margin-top:.2rem;font-size:.72rem;font-weight:600;color:#2563eb;text-decoration:underline">📷 Yüklü fotoğrafı aç</a>
                    @endif
                </div>
            @endif
        </div>

        @if ($this->firma)
            @if (! empty($oturumMaddeler))
                <div style="margin-top:.85rem;display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.75rem;padding:.75rem;border-radius:.65rem;background:rgb(59 130 246 / .05);border:1px solid rgb(59 130 246 / .25);font-size:.78rem">
                    <div>
                        <strong style="color:#1e3a8a">📌 Konuşma Maddeleri ({{ count($oturumMaddeler) }})</strong>
                        <ol style="margin:.35rem 0 0 1.1rem;padding:0">
                            @foreach ($oturumMaddeler as $md)<li style="margin-bottom:.2rem">{{ $md }}</li>@endforeach
                        </ol>
                    </div>
                    @if (! empty($oturumSorular))
                        <div>
                            <strong style="color:#0f766e">❓ Ekibe Sorulacak Kontrol Soruları</strong>
                            <ul style="margin:.35rem 0 0 1.1rem;padding:0;list-style:disc">
                                @foreach ($oturumSorular as $sr)<li style="margin-bottom:.2rem">{{ $sr }}</li>@endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            @endif

            {{-- Katılımcı Yoklama & Dijital Onay --}}
            <div style="margin-top:.9rem;padding:.85rem;border-radius:.7rem;border:1px solid rgb(107 114 128 / .25)">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;margin-bottom:.6rem">
                    <strong style="font-size:.83rem">👥 Katılımcı Yoklama &amp; Dijital Onay ({{ count($katilimciSatirlari) }} Kişi)</strong>
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                        <x-filament::button size="xs" color="success" icon="heroicon-o-user-plus" wire:click="tumCalisanlariEkle">
                            Tüm Aktif Çalışanları Ekle ({{ $this->firmaCalisanlari->count() }})
                        </x-filament::button>
                    </div>
                </div>

                @if ($this->firmaCalisanlari->isNotEmpty())
                    <div style="display:flex;flex-wrap:wrap;gap:.35rem;margin-bottom:.7rem">
                        @foreach ($this->firmaCalisanlari as $c)
                            @php $ekli = in_array((int) $c->id, $seciliCalisanIdleri, true); @endphp
                            <button type="button" wire:click="calisanToggle({{ $c->id }})"
                                style="padding:.22rem .55rem;border-radius:999px;font-size:.73rem;font-weight:600;cursor:pointer;border:1px solid {{ $ekli ? '#16a34a' : 'rgb(107 114 128 / .3)' }};background:{{ $ekli ? '#dcfce7' : 'transparent' }};color:{{ $ekli ? '#166534' : 'inherit' }}">
                                {{ $ekli ? '✓ ' : '+ ' }}{{ $c->ad_soyad }}
                            </button>
                        @endforeach
                    </div>
                @endif

                <div style="display:flex;gap:.45rem;flex-wrap:wrap;align-items:center;margin-bottom:.65rem">
                    <input type="text" wire:model="manuelAdSoyad" placeholder="Dışarıdan / taşeron katılımcı ad soyad..." style="{{ $girdi }};max-width:250px">
                    <input type="text" wire:model="manuelGorev" placeholder="Görev / Taşeron firma..." style="{{ $girdi }};max-width:210px">
                    <x-filament::button size="xs" color="gray" wire:click="manuelKatilimciEkle">Manuel Ekle</x-filament::button>
                </div>

                @if (! empty($katilimciSatirlari))
                    <div style="overflow-x:auto">
                        <table style="width:100%;border-collapse:collapse;font-size:.78rem">
                            <thead>
                                <tr style="text-align:left;background:rgb(107 114 128 / .08)">
                                    <th style="padding:.35rem">Ad Soyad</th>
                                    <th style="padding:.35rem">Görev</th>
                                    <th style="padding:.35rem;text-align:center">Katıldı</th>
                                    <th style="padding:.35rem;text-align:center">Dijital Onay / İmza</th>
                                    <th style="padding:.35rem;text-align:right">Çıkar</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($katilimciSatirlari as $idx => $ks)
                                    <tr wire:key="tb-k-{{ $idx }}" style="border-top:1px solid rgb(107 114 128 / .15)">
                                        <td style="padding:.35rem;font-weight:700">{{ $ks['ad_soyad'] }}</td>
                                        <td style="padding:.35rem;color:rgb(107 114 128)">{{ $ks['gorev'] ?: '—' }}</td>
                                        <td style="padding:.35rem;text-align:center"><input type="checkbox" wire:model="katilimciSatirlari.{{ $idx }}.katildi"></td>
                                        <td style="padding:.35rem;text-align:center"><input type="checkbox" wire:model="katilimciSatirlari.{{ $idx }}.dijital_onay"></td>
                                        <td style="padding:.35rem;text-align:right">
                                            <button type="button" wire:click="katilimciSil({{ $idx }})" style="background:none;border:none;color:#b91c1c;cursor:pointer;font-weight:700">✕</button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Kayıtlı Saha Oturumları --}}
            @if ($this->oturumlar->isNotEmpty())
                <div style="margin-top:.9rem;overflow-x:auto">
                    <div style="font-size:.8rem;font-weight:700;margin-bottom:.4rem">📋 Kayıtlı Toolbox Oturumları ({{ $this->oturumlar->count() }})</div>
                    <table style="width:100%;border-collapse:collapse;font-size:.78rem">
                        <thead>
                            <tr style="text-align:left;background:rgb(107 114 128 / .08)">
                                <th style="padding:.4rem">Tarih</th>
                                <th style="padding:.4rem">Konu / Alan</th>
                                <th style="padding:.4rem;text-align:center">Katılımcı</th>
                                <th style="padding:.4rem;text-align:center">Durum</th>
                                <th style="padding:.4rem;text-align:right">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->oturumlar as $ot)
                                <tr wire:key="tb-ot-{{ $ot->id }}" style="border-top:1px solid rgb(107 114 128 / .15)">
                                    <td style="padding:.4rem;white-space:nowrap">{{ $ot->tarih?->format('d.m.Y') }}{{ $ot->saat ? ' · '.$ot->saat : '' }}</td>
                                    <td style="padding:.4rem">
                                        <strong>{{ $ot->baslik }}</strong>
                                        @if ($ot->calisma_alani)<span style="color:rgb(107 114 128)"> · {{ $ot->calisma_alani }}</span>@endif
                                        @if ($ot->foto_yolu)<span title="Saha fotoğrafı var"> 📷</span>@endif
                                    </td>
                                    <td style="padding:.4rem;text-align:center;font-weight:700">{{ $ot->katilan_sayisi }}</td>
                                    <td style="padding:.4rem;text-align:center">
                                        <span style="font-size:.7rem;font-weight:700;padding:.1rem .45rem;border-radius:999px;background:{{ $ot->durum === 'tamamlandi' ? '#dcfce7' : '#fef3c7' }};color:{{ $ot->durum === 'tamamlandi' ? '#166534' : '#92400e' }}">
                                            {{ $ot->durumEtiketi() }}
                                        </span>
                                    </td>
                                    <td style="padding:.4rem;text-align:right;white-space:nowrap">
                                        <x-filament::button size="xs" color="gray" wire:click="oturumYukle({{ $ot->id }})">Düzenle</x-filament::button>
                                        <x-filament::button size="xs" color="danger" wire:click="oturumPdfIndir({{ $ot->id }})">PDF Tutanak</x-filament::button>
                                        <x-filament::button size="xs" color="gray" outlined wire:click="oturumSil({{ $ot->id }})" wire:confirm="Bu oturum silinsin mi?">Sil</x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </x-filament::section>

    {{-- 35 KONULUK BÜTÜNLEŞİK 3'LÜ SAHA PAKETİ --}}
    <x-filament::section icon="heroicon-o-squares-plus" icon-color="success" collapsible>
        <x-slot name="heading">⚡ 3'lü Saha Paketi — Özel Eğitim + Talimat + ToolBox ({{ $toplamPaket }} Konu)</x-slot>
        <x-slot name="description">Tek tıkla seçtiğiniz konunun Özel Eğitim Katılım Formu + Güvenli Çalışma Talimatı &amp; Tebellüğ Formu + 5 dk ToolBox İmza Föyü belgelerini tek ZIP olarak indirin.</x-slot>

        <div class="mb-3">
            <input type="text" wire:model.live.debounce.250ms="paketArama" placeholder="Paket ara (ör. Yüksekte, LOTO, Forklift, Kazı, Boşluk, Yangın)..." class="mehse-girdi" style="max-width:440px">
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:.6rem">
            @foreach ($this->ucluPaketKonulari as $pAnahtar => $p)
                <div style="background:var(--mt-yuzey, #fff);border:1px solid var(--mt-kenar, #e2e8f0);border-radius:.85rem;padding:.75rem .9rem;display:flex;flex-direction:column;justify-content:space-between;gap:.5rem">
                    <div>
                        <span style="font-size:.68rem;font-weight:700;padding:.1rem .45rem;border-radius:9999px;background:rgb(16 185 129 / .12);color:var(--mt-basari-koyu, #047857)">{{ $p['kategori'] }}</span>
                        <div style="font-weight:700;font-size:.84rem;color:var(--mt-metin-koyu, #0f172a);margin-top:.3rem">{{ $p['ad'] }}</div>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:.35rem">
                        <x-filament::button size="xs" color="success" icon="heroicon-o-archive-box-arrow-down" wire:click="ucluPaketIndir('{{ $pAnahtar }}')">3'lü Paket (ZIP)</x-filament::button>
                        <x-filament::button size="xs" color="gray" tag="a" :href="\App\Filament\Pages\EgitimKatilim::getUrl(['baslik' => $p['egitim_baslik']])">Eğitim Formu →</x-filament::button>
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    {{-- 100+ HAZIR TOOLBOX KONUŞMA KARTI --}}
    <x-filament::section icon="heroicon-o-device-phone-mobile" icon-color="primary">
        <x-slot name="heading">Sahada Okunabilir Hazır ToolBox Kartları ({{ count($this->filtrelenmisKartlar) }} / {{ $toplamKart }})</x-slot>
        <x-slot name="description">Telefondan açıp ekibe okuyun; kartın altından boş katılım imza föyünü (PDF) indirip sahada imzalatın.</x-slot>

        <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:.85rem;align-items:center">
            <input type="text" wire:model.live.debounce.250ms="kartArama" placeholder="ToolBox kartı ara (ör. boşluk, spiral, baret, iskele, elektrik)..." class="mehse-girdi-kompakt" style="flex:1;min-width:220px;max-width:380px">
            <select wire:model.live="kartKategori" class="mehse-girdi-kompakt" style="max-width:290px">
                <option value="tumu">Tüm Kategoriler ({{ $toplamKart }})</option>
                @foreach (\App\Support\ToolboxKartlari::kategoriler() as $kKod => $kAd)
                    <option value="{{ $kKod }}">{{ $kAd }}</option>
                @endforeach
            </select>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.65rem">
            @forelse ($this->filtrelenmisKartlar as $anahtar => $kart)
                <details style="background:var(--mt-yuzey, #fff);border:1px solid var(--mt-kenar, #e2e8f0);border-radius:1rem;padding:.75rem .95rem">
                    <summary style="cursor:pointer;font-weight:700;font-size:.85rem;color:var(--mt-metin-koyu, #0f172a)">
                        {{ $kart['baslik'] }}
                        <span style="font-weight:500;font-size:.72rem;color:var(--mt-metin-soluk, #64748b);white-space:nowrap">· 5 madde</span>
                    </summary>
                    <ol style="margin:.55rem 0 .6rem 1.1rem;font-size:.8rem;color:var(--mt-metin-koyu, #334155);line-height:1.45">
                        @foreach ($kart['maddeler'] as $m)<li style="margin-bottom:.28rem">{{ $m }}</li>@endforeach
                    </ol>
                    <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                        <x-filament::button size="xs" color="primary" icon="heroicon-o-play" wire:click="sablonSec('{{ $anahtar }}')">Oturum Başlat</x-filament::button>
                        <x-filament::button size="xs" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="imzaFoyu('{{ $anahtar }}')">İmza Föyü (PDF)</x-filament::button>
                    </div>
                </details>
            @empty
                <div style="grid-column:1/-1;text-align:center;color:var(--mt-metin-soluk, #64748b);padding:1rem">Aramanızla eşleşen ToolBox kartı bulunamadı.</div>
            @endforelse
        </div>
    </x-filament::section>

    @forelse ($this->konusmalar as $k)
        <div style="{{ $kutu }};display:flex;align-items:flex-start;justify-content:space-between;gap:1rem">
            <div style="font-size:.86rem">
                <div style="font-weight:700">{{ $k->baslik }}</div>
                <div style="color:rgb(107 114 128);margin-top:.15rem">
                    {{ $k->dosya_adi }} ({{ $k->boyutEtiketi() }}) · {{ $k->created_at->format('d.m.Y') }}
                </div>
                @if ($k->aciklama)
                    <div style="margin-top:.3rem">{{ $k->aciklama }}</div>
                @endif
            </div>
            <div style="display:flex;gap:.4rem;flex-shrink:0">
                <x-filament::button size="xs" color="gray" icon="heroicon-o-arrow-down-tray"
                    wire:click="konusmaIndir({{ $k->id }})">İndir</x-filament::button>
                <x-filament::button size="xs" color="danger" icon="heroicon-o-trash"
                    wire:click="konusmaSil({{ $k->id }})"
                    wire:confirm="{{ $k->baslik }} silinsin mi? Dosya da kaldırılır.">Sil</x-filament::button>
            </div>
        </div>
    @empty
        <x-filament::section>
            <div style="text-align:center;color:rgb(107 114 128);padding:1.25rem 0">
                Kendi özel Word/PDF ToolBox dosyanızı da sağ üstteki "Toolbox Konuşması Yükle" butonundan arşivinize ekleyebilirsiniz.
            </div>
        </x-filament::section>
    @endforelse
</x-filament-panels::page>
