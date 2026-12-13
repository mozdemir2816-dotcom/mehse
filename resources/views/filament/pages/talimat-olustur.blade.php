@php
    $mavi = 'var(--mt-vurgu-parlak, rgb(59 130 246))';
    $mor = 'var(--mt-vurgu, rgb(37 99 235))';
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Hazır şablonlardan veya kendi arşivinizden yüklediğiniz talimatlardan seçin ya
        da yapay zeka ile saniyeler içinde profesyonel İSG talimatı oluşturun.
    </p>

    {{-- 1. FİRMA --}}
    <x-filament::section icon="heroicon-o-document-duplicate" icon-color="info">
        <x-slot name="heading">1. Firma</x-slot>
        <div class="mehse-izgara">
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
        </div>
    </x-filament::section>

    {{-- 2. ŞABLON KÜTÜPHANESİ (hazır + kendi arşivim) --}}
    <x-filament::section icon="heroicon-o-book-open" icon-color="info">
        <x-slot name="heading">2. Şablon Kütüphanesi ({{ count($this->sablonlar) }})</x-slot>
        <x-slot name="description">Sağ üstteki "Şablon İndir" ile Excel şablonunu alıp kendi arşivinizdeki talimatları toplu yükleyebilirsiniz</x-slot>

        <div style="display:grid;grid-template-columns:1fr 2fr;gap:.75rem;margin-bottom:1rem">
            <select wire:model.live="kategoriFiltre"
                style="padding:.5rem .7rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem">
                <option value="">Tüm kategoriler</option>
                @foreach ($this->kategoriler as $anahtar => $ad)
                    <option value="{{ $anahtar }}">{{ $ad }}</option>
                @endforeach
            </select>
            <input type="text" wire:model.live.debounce.400ms="arama" placeholder="Talimat ara..."
                style="padding:.5rem .7rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem">
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:.6rem;max-height:420px;overflow-y:auto;padding-right:.3rem">
            @forelse ($this->sablonlar as $s)
                @php $secili = $secilenKaynak === $s['kaynak'] && (string) $secilenAnahtar === (string) $s['anahtar']; @endphp
                <div role="button" tabindex="0" wire:click="sablonSec('{{ $s['kaynak'] }}', '{{ $s['anahtar'] }}')"
                    style="text-align:left;padding:.6rem .7rem;border-radius:.5rem;cursor:pointer;position:relative;
                        border:1px solid {{ $secili ? $mavi : 'rgb(107 114 128 / .3)' }};
                        background:{{ $secili ? 'rgb(59 130 246 / .08)' : 'transparent' }}">
                    <div style="display:flex;justify-content:space-between;align-items:start;gap:.4rem">
                        <div style="font-size:.75rem;color:rgb(107 114 128);text-transform:uppercase">{{ $this->kategoriler[$s['kategori']] ?? ($s['kategori'] ?: 'Genel') }}</div>
                        @if ($s['kaynak'] === 'ozel')
                            <span style="display:flex;align-items:center;gap:.3rem;flex-shrink:0">
                                <span style="font-size:.68rem;background:{{ $mor }};color:#fff;padding:1px 6px;border-radius:3px">Arşivim</span>
                                <span role="button" wire:click.stop="kendiSablonSil({{ $s['anahtar'] }})" title="Şablonu sil"
                                    style="color:var(--mt-tehlike-koyu, #b91c1c);cursor:pointer;font-size:.8rem">✕</span>
                            </span>
                        @endif
                    </div>
                    <div style="font-weight:700;font-size:.85rem;margin:.15rem 0">
                        {{ $s['baslik'] }}
                        @if (! empty($s['onerilen']))
                            <span title="Firmanın ekipman envanterinde bu talimatla ilgili makine var" style="font-size:.68rem;background:var(--mt-vurgu-parlak, #0ea5e9);color:#fff;padding:1px 5px;border-radius:3px;vertical-align:middle">Önerilen</span>
                        @endif
                        @if (! empty($s['bolumler']))
                            <span style="font-size:.68rem;background:rgb(4 120 87);color:#fff;padding:1px 5px;border-radius:3px;vertical-align:middle">Bölümlü</span>
                        @endif
                    </div>
                    <div class="mehse-soluk">{{ $s['aciklama'] }}</div>
                </div>
            @empty
                <p style="font-size:.82rem;color:rgb(107 114 128)">Sonuç bulunamadı.</p>
            @endforelse
        </div>
    </x-filament::section>

    {{-- 3. TALİMAT DÜZENLE --}}
    @if ($baslik)
        <x-filament::section icon="heroicon-o-pencil-square" icon-color="info">
            <x-slot name="heading">3. Talimatı Düzenle</x-slot>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem;margin-bottom:.75rem">
                <div>
                    <label class="mehse-etiket">Başlık</label>
                    <input type="text" wire:model="baslik"
                        class="mehse-girdi-kompakt mehse-tam">
                </div>
                <div>
                    <label class="mehse-etiket">Kategori</label>
                    <select wire:model="kategori"
                        class="mehse-girdi-kompakt mehse-tam">
                        <option value="">—</option>
                        @foreach ($this->kategoriler as $anahtar => $ad)
                            <option value="{{ $anahtar }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div style="margin-bottom:.75rem">
                <div style="font-weight:600;font-size:.8rem;margin-bottom:.3rem">Gerekli KKD'ler</div>
                <div style="display:flex;flex-wrap:wrap;gap:.3rem">
                    @foreach ($kkdler as $kkd)
                        <span style="display:inline-block;background:{{ $mavi }};color:#fff;padding:2px 8px;border-radius:4px;font-size:.75rem">{{ $kkd }}</span>
                    @endforeach
                </div>
            </div>

            @php $girdi = 'margin-top:.2rem;width:100%;padding:.45rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem'; @endphp

            {{-- Künye: çıktının her sayfasındaki üst tablo --}}
            <div style="{{ $kutu }};margin-bottom:.75rem">
                <div style="font-weight:600;font-size:.8rem;margin-bottom:.4rem">Doküman Bilgileri <span style="font-weight:400;color:rgb(107 114 128)">(her sayfanın üstündeki tabloya basılır; boş doküman no / yayın tarihi otomatik doldurulur)</span></div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:.6rem">
                    <div><label style="font-size:.75rem">Doküman No</label><input type="text" wire:model="dokumanNo" placeholder="Otomatik" style="{{ $girdi }}"></div>
                    <div><label style="font-size:.75rem">Yayınlanma Tarihi</label><input type="date" wire:model="yayinTarihi" style="{{ $girdi }}"></div>
                    <div><label style="font-size:.75rem">Revizyon No</label><input type="text" wire:model="revizyonNo" style="{{ $girdi }}"></div>
                    <div><label style="font-size:.75rem">Revizyon Tarihi</label><input type="date" wire:model="revizyonTarihi" style="{{ $girdi }}"></div>
                </div>
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-bottom:.75rem">
                <x-filament::button color="info" icon="heroicon-o-sparkles" wire:click="aiIleUret">
                    @if ($this->aiAktif) AI ile Üret @else AI ile Üret (devre dışı) @endif
                </x-filament::button>
                @if ($bolumlu)
                    <x-filament::button color="gray" icon="heroicon-o-list-bullet" wire:click="duzYap"
                        wire:confirm="Tüm bölümlerin maddeleri tek numaralı listede toplanacak; Amaç/Kapsam gibi açıklamalar düşecek. Devam edilsin mi?">Düz listeye çevir</x-filament::button>
                @else
                    <x-filament::button color="gray" icon="heroicon-o-queue-list" wire:click="bolumluYap">Bölümlü yapıya çevir (Amaç, Kapsam, KKD…)</x-filament::button>
                @endif
                <span class="mehse-soluk">
                    {{ $bolumlu ? 'Bölümlü yapı: başlıklar otomatik numaralanır, maddeler madde işaretiyle basılır. Boş bölümler çıktıya girmez.' : 'Düz yapı: maddeler 1, 2, 3… diye numaralanır.' }}
                </span>
            </div>

            @if ($bolumlu)
                <div style="display:flex;flex-direction:column;gap:.6rem;margin-bottom:.75rem">
                    @foreach ($bolumler as $i => $b)
                        <div wire:key="bolum-{{ $i }}" style="{{ $kutu }};padding:.7rem">
                            <div style="display:grid;grid-template-columns:auto 1fr auto;gap:.5rem;align-items:center">
                                <span style="font-weight:700;font-size:.85rem">{{ $i + 1 }}.</span>
                                <input type="text" wire:model="bolumler.{{ $i }}.baslik" placeholder="Bölüm başlığı (ör. KALIP SÖKÜM KURALLARI)" style="{{ $girdi }};margin-top:0;font-weight:600">
                                <span style="white-space:nowrap">
                                    <button type="button" wire:click="bolumTasi({{ $i }}, -1)" title="Yukarı" style="cursor:pointer;background:none;border:none">▲</button>
                                    <button type="button" wire:click="bolumTasi({{ $i }}, 1)" title="Aşağı" style="cursor:pointer;background:none;border:none">▼</button>
                                    <button type="button" wire:click="bolumSil({{ $i }})" wire:confirm="Bu bölüm silinsin mi?" title="Bölümü sil" class="mehse-sil-dugme">✕</button>
                                </span>
                            </div>
                            <textarea wire:model="bolumler.{{ $i }}.aciklama" rows="2" placeholder="Açıklama paragrafı (isteğe bağlı — Amaç/Kapsam metni veya maddelerden önceki giriş cümlesi)" style="{{ $girdi }};margin-top:.4rem"></textarea>
                            <textarea wire:model="bolumler.{{ $i }}.maddeler" rows="{{ max(3, min(10, substr_count($b['maddeler'], "\n") + 2)) }}" placeholder="Her satıra bir madde" style="{{ $girdi }};margin-top:.4rem"></textarea>
                        </div>
                    @endforeach
                    <div><x-filament::button size="sm" color="gray" icon="heroicon-o-plus" wire:click="bolumEkle">Bölüm Ekle</x-filament::button></div>
                </div>
            @else
                @if ($maddeler)
                    <ol style="margin:0 0 .75rem 1.2rem;padding:0;font-size:.82rem;display:flex;flex-direction:column;gap:.3rem">
                        @foreach ($maddeler as $i => $m)
                            <li style="display:flex;justify-content:space-between;gap:.5rem">
                                <span style="white-space:pre-line">{{ $m }}</span>
                                <button type="button" wire:click="maddeSil({{ $i }})" style="color:var(--mt-tehlike-koyu, #b91c1c);cursor:pointer;background:none;border:none;flex-shrink:0">✕</button>
                            </li>
                        @endforeach
                    </ol>
                @endif

                <div style="display:grid;grid-template-columns:1fr auto;gap:.5rem;margin-bottom:.75rem">
                    <input type="text" wire:model="yeniMadde" placeholder="Madde ekle..."
                        class="mehse-girdi-kompakt">
                    <x-filament::button size="sm" wire:click="maddeEkle">+ Ekle</x-filament::button>
                </div>
            @endif

            <div>
                <label class="mehse-etiket">{{ $bolumlu ? 'Taahhüt (son bölüm)' : 'Talimat sonu tebliğ metni' }}</label>
                <textarea wire:model="taahhut" rows="{{ $bolumlu ? 2 : 5 }}" style="{{ $girdi }}"></textarea>
                <div style="font-size:.75rem;color:rgb(107 114 128);margin-top:.2rem">Altına TEBLİĞ EDEN / TEBELLÜĞ EDEN imza alanı basılır.</div>
            </div>

            @if ($this->firma)
                <div style="{{ $kutu }};margin-top:.85rem">
                    <div style="font-weight:700;font-size:.83rem;margin-bottom:.4rem">📱 Tablette / Telefonda Çalışana Tebliğ Et (İsteğe Bağlı)</div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:.6rem">
                        @if ($this->calisanlar->isNotEmpty())
                            <div>
                                <label style="font-size:.75rem">Hızlı Çalışan Seç</label>
                                <select wire:model.live="tebellugCalisanId" style="{{ $girdi }}">
                                    <option value="">— Boş bırak / Elle gir —</option>
                                    @foreach ($this->calisanlar as $c)
                                        <option value="{{ $c->id }}">{{ $c->ad_soyad }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div>
                            <label style="font-size:.75rem">Tebellüğ Eden Ad Soyad</label>
                            <input type="text" wire:model="tebellugAdSoyad" placeholder="Ad Soyad" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="font-size:.75rem">Görevi</label>
                            <input type="text" wire:model="tebellugGorev" placeholder="Görevi" style="{{ $girdi }}">
                        </div>
                    </div>

                    @include('filament.pages.partials.canli-imza', [
                        'canliImza' => $canliImza,
                        'baslik' => '📱 Tebellüğ Eden Çalışan Canlı İmzası (Telefon / Tablet / Fare)',
                        'aciklama' => 'Talimatı okuyan çalışana doğrudan ekrandan imzalatın; PDF çıktısındaki "TEBELLÜĞ EDEN" imza alanına otomatik basılır.',
                    ])
                </div>
            @endif
        </x-filament::section>
    @endif

    @if ($this->firma)
        {{-- 4. KAYITLI TALİMATLARIM --}}
        @if ($this->kayitliTalimatlar->isNotEmpty())
            <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                <x-slot name="heading">Kayıtlı Talimatlarım (bu firma)</x-slot>
                <table class="mehse-tablo">
                    @foreach ($this->kayitliTalimatlar as $t)
                        <tr>
                            <td style="padding:.3rem .5rem">
                                {{ $t->baslik }} — {{ $t->kategoriEtiketi() }}
                                @unless ($t->dosyaVarMi())
                                    <span class="mehse-soluk">· {{ $t->dokumanNoGoster() }}@if ($t->revizyon_no) · Rev. {{ $t->revizyon_no }}@endif</span>
                                @endunless
                                @if ($t->dosyaVarMi())
                                    <span style="font-size:.68rem;background:{{ $mor }};color:#fff;padding:1px 6px;border-radius:3px;margin-left:.3rem">Yüklenen dosya</span>
                                @endif
                            </td>
                            <td style="padding:.3rem .5rem;text-align:right;white-space:nowrap">
                                @if ($t->dosyaVarMi())
                                    <x-filament::button size="xs" color="gray" wire:click="kayitliDosyaIndir({{ $t->id }})">Dosyayı İndir</x-filament::button>
                                @endif
                                @if ($t->maddeler || $t->bolumler)
                                    <x-filament::button size="xs" color="info" wire:click="kayitliDuzenle({{ $t->id }})">Düzenle</x-filament::button>
                                    <x-filament::button size="xs" color="gray" wire:click="kayitliPdf({{ $t->id }})">PDF</x-filament::button>
                                    <x-filament::button size="xs" color="gray" wire:click="kayitliWord({{ $t->id }})">Word</x-filament::button>
                                @endif
                                <x-filament::button size="xs" color="danger" wire:click="kayitliSil({{ $t->id }})" wire:confirm="Bu talimat kaydı kalıcı olarak silinsin mi?">Sil</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </x-filament::section>
        @endif
    @else
        <p class="mehse-uyari-not">PDF olarak kaydetmek için bir firma seçin.</p>
    @endif
</x-filament-panels::page>
