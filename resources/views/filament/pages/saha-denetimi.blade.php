@php
    $turuncu = 'var(--mt-uyari, rgb(194 65 12))';
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
    // Kontrol listesi maddeleri kompakt (02.11.2026: dikey kaydırma ~yarıya)
    $madde_kutu = 'border:1px solid rgb(107 114 128 / .25);border-radius:.6rem;padding:.45rem .7rem';
    $sonucRengi = fn ($s) => match ($s) {
        'uygun' => ['#15803d', 'rgb(22 163 74 / .1)'],
        'uygun_degil' => ['#dc2626', 'rgb(220 38 38 / .1)'],
        'uygulanamaz' => ['rgb(107 114 128)', 'rgb(107 114 128 / .1)'],
        default => ['rgb(107 114 128)', 'transparent'],
    };
    $canli = $this->canliSonuc;
@endphp

<x-filament-panels::page>
    <p class="mehse-bolum-aciklama">
        Firma ve denetim bilgilerini girin, 9 kategorideki 41 maddeyi Uygun / Uygun Değil /
        Uygulanamaz olarak işaretleyin; "Denetimi Tamamla" ile PDF raporu indirin.
    </p>

    @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'saha_denetim_formu'])

    {{-- Çevrimdışı (Offline) Otomatik Tarayıcı Taslağı (C20) --}}
    @if ($this->firma)
        <div
            x-data="{
                anahtar: 'mehse_saha_denetim_offline_' + {{ (int) $this->firma->id }},
                varMi: false,
                cevrimdisi: !navigator.onLine,
                init() {
                    window.addEventListener('online', () => { this.cevrimdisi = false; });
                    window.addEventListener('offline', () => { this.cevrimdisi = true; });
                    try { this.varMi = !!localStorage.getItem(this.anahtar); } catch (_) {}
                    $watch('$wire.cevaplar', (v) => {
                        try {
                            if (v && Object.keys(v).length > 0) {
                                localStorage.setItem(this.anahtar, JSON.stringify({ cevaplar: v, notlar: $wire.genelNotlar || '', zaman: new Date().toLocaleTimeString('tr-TR') }));
                                this.varMi = true;
                            }
                        } catch (_) {}
                    });
                },
                geriYukle() {
                    try {
                        const raw = localStorage.getItem(this.anahtar);
                        if (!raw) return;
                        const d = JSON.parse(raw);
                        if (d.cevaplar) $wire.set('cevaplar', d.cevaplar);
                        if (d.notlar) $wire.set('genelNotlar', d.notlar);
                    } catch (_) {}
                },
                sil() {
                    try { localStorage.removeItem(this.anahtar); } catch (_) {}
                    this.varMi = false;
                }
            }"
            x-show="cevrimdisi || varMi"
            x-cloak
            style="border:1px solid rgb(2 132 199/.35);background:rgb(2 132 199/.06);border-radius:.75rem;padding:.65rem .95rem;margin-bottom:.75rem;display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap;font-size:.8rem"
        >
            <div>
                <strong x-text="cevrimdisi ? '📡 Çevrimdışı Mod — yanıtlar cihazda güvenle saklanıyor' : '💾 Bu cihazda yerel çevrimdışı taslak kayıtlı'"></strong>
            </div>
            <div style="display:flex;gap:.45rem">
                <button type="button" x-show="varMi" x-on:click="geriYukle()" style="padding:.28rem .65rem;border-radius:8px;border:1px solid var(--mt-vurgu, #0284c7);background:var(--mt-vurgu, #0284c7);color:#fff;font-weight:700;cursor:pointer;font-size:.76rem">Taslağı Geri Yükle</button>
                <button type="button" x-show="varMi" x-on:click="sil()" style="padding:.28rem .65rem;border-radius:8px;border:1px solid var(--mt-metin-silik, #94a3b8);background:transparent;cursor:pointer;font-size:.76rem">Temizle</button>
            </div>
        </div>
    @endif

    @if ($this->firma && $taslakYuklendi)
        <div style="border:1px solid {{ $turuncu }};background:rgb(234 88 12 / .08);border-radius:.75rem;padding:.85rem 1rem;display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
            <div style="font-size:.83rem">
                <strong>Kaydedilmiş taslağınız yüklendi</strong> — {{ $this->firma->unvan }}.
                Yanlış firma veya işse temizleyin.
            </div>
            <x-filament::button size="xs" color="gray" wire:click="taslakTemizle" wire:confirm="Kaydedilmiş saha denetimi taslağı temizlensin mi?">Taslağı Temizle</x-filament::button>
        </div>
    @endif

    {{-- 1. DENETİM BİLGİLERİ --}}
    <x-filament::section icon="heroicon-o-clipboard-document-list" icon-color="warning">
        <x-slot name="heading">1. Denetim Bilgileri</x-slot>

        {{-- Künye firmadan otomatik (02.11.2026): denetçi = firmaya atanmış İGU, tarih/saat = şimdi, NACE / tehlike / SGK firma kaydından --}}
        @if ($this->firma)
            @php
                $f = $this->firma;
                $igu = $f->igu;
                $kunyeHucre = 'display:flex;flex-direction:column;min-width:0';
                $kunyeEtiket = 'font-size:.75rem;font-weight:700;letter-spacing:.03em;text-transform:uppercase;color:rgb(107 114 128)';
            @endphp
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:.4rem 1rem;padding:.6rem .85rem;margin-bottom:1rem;border-radius:.6rem;background:rgb(234 88 12 / .05);border:1px solid rgb(234 88 12 / .25);font-size:.82rem">
                <div style="{{ $kunyeHucre }}"><span style="{{ $kunyeEtiket }}">Denetçi</span><strong>{{ $denetciAdi ?: '—' }}</strong>
                    <span class="mehse-soluk">{{ collect([$igu?->unvan ? \Illuminate\Support\Str::title(mb_strtolower($igu->unvan)) : null, $igu?->sertifika_no ? 'Belge No: '.$igu->sertifika_no : null])->filter()->implode(' · ') ?: 'Firmaya atanmış İGU' }}</span></div>
                <div style="{{ $kunyeHucre }}"><span style="{{ $kunyeEtiket }}">Tarih / Saat</span><strong>{{ $denetimTarihi ? \Illuminate\Support\Carbon::parse($denetimTarihi)->format('d.m.Y') : '—' }} · {{ $denetimSaati ?: '—' }}</strong></div>
                <div style="{{ $kunyeHucre }}"><span style="{{ $kunyeEtiket }}">NACE</span><strong title="{{ $f->nace_aciklama }}">{{ $f->nace_kodu ?: '—' }}</strong>
                    <span style="font-size:.75rem;color:rgb(107 114 128);overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $f->nace_aciklama }}</span></div>
                <div style="{{ $kunyeHucre }}"><span style="{{ $kunyeEtiket }}">Tehlike Sınıfı</span><strong>{{ $f->tehlike_sinifi ? $f->tehlikeSinifiEtiketi() : '—' }}</strong></div>
                <div style="{{ $kunyeHucre }}"><span style="{{ $kunyeEtiket }}">SGK Sicil</span><strong style="font-size:.78rem">{{ $f->sgk_sicil_no ?: '—' }}</strong></div>
            </div>
        @endif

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
            <div>
                <label class="mehse-etiket">Sektör (opsiyonel)</label>
                <select wire:model.live="sektorAnahtari"
                    class="mehse-girdi">
                    <option value="">— Genel (sektörsüz) —</option>
                    @foreach ($this->sektorler as $anahtar => $ad)
                        <option value="{{ $anahtar }}">{{ $ad }}</option>
                    @endforeach
                </select>
                <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.2rem">Sektör seçilince aşağıya o sektöre eklediğiniz özel maddeler de dahil olur.</p>
            </div>
            <div>
                <label class="mehse-etiket">Sektöre özgü kontrol listesi</label>
                <select wire:model.live="defterSektoru"
                    class="mehse-girdi">
                    <option value="">— Ekleme —</option>
                    @foreach ($this->defterSektorleri as $anahtar => $ad)
                        <option value="{{ $anahtar }}">{{ $ad }}</option>
                    @endforeach
                </select>
                <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.2rem">Seçilen sektörün 40 maddelik kontrol listesi (dayanak mevzuat ve öneriyle) aşağıya eklenir.</p>
            </div>
            <div>
                <label class="mehse-etiket">Fine-Kinney saha gözetimi (40 sektör)</label>
                <select wire:model.live="fkSektoru"
                    class="mehse-girdi">
                    <option value="">— Ekleme —</option>
                    @foreach ($this->fkSektorleri as $anahtar => $ad)
                        <option value="{{ $anahtar }}">{{ $ad }}</option>
                    @endforeach
                </select>
                <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.2rem">Firmanın NACE koduna göre otomatik seçilir. 20 madde; uygunsuz işaretlenince varsayılan Fine-Kinney puanı ve DÖF önerisi gelir.</p>
            </div>
        </div>

        @if ($this->firma && ! $this->firma->igu)
            <p style="font-size:.78rem;color:rgb(107 114 128);margin-top:.75rem">
                Kaşe yok — <a href="{{ \App\Filament\Resources\IsgProfesyonelis\IsgProfesyoneliResource::getUrl() }}" style="color:{{ $turuncu }};text-decoration:underline">İSG Profesyonelleri</a>
                panelinden İGU ekleyip Firma düzenleme sayfasından atayın.
            </p>
        @endif
        <details style="margin-top:.9rem;border:1px dashed rgb(107 114 128 / .35);border-radius:.6rem;padding:.5rem .8rem">
            <summary style="cursor:pointer;font-size:.82rem;font-weight:600">Ek bilgiler / künyeyi düzelt <span style="font-weight:400;color:rgb(107 114 128)">(iş tanımı, şantiye, referans no, tarih, denetçi — isteğe bağlı)</span></summary>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem;margin-top:.7rem">
            <div>
                <label class="mehse-etiket">İş Tanımı</label>
                <input type="text" wire:model="isTanimi"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">Şantiye Adı</label>
                <input type="text" wire:model="santiyeAdi"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">Şantiye Sorumlusu</label>
                <input type="text" wire:model="santiyeSorumlusu"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">İş Referans No</label>
                <input type="text" wire:model="isReferansNo"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">Denetim Tarihi</label>
                <input type="date" wire:model="denetimTarihi"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">Denetim Saati</label>
                <input type="time" wire:model="denetimSaati"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">Denetçi</label>
                <input type="text" wire:model="denetciAdi"
                    class="mehse-girdi">
            </div>
            </div>
        </details>
    </x-filament::section>

    {{-- SEKTÖRE ÖZEL KONTROL MADDELERİ (firma seçmeden de eklenebilir/yönetilebilir) --}}
    <x-filament::section icon="heroicon-o-squares-plus" icon-color="warning" collapsible collapsed>
        <x-slot name="heading">Kendi Kontrol Başlığı / Maddesi Ekle</x-slot>
        <x-slot name="description">
            İnşaat, metal, orman gibi sektörlere özel başlık (örn. "Kazı Kontrolü", "İskele") ve
            madde ekleyin. Sektör seçmezseniz madde tüm denetimlerde görünür; sektör seçerseniz
            yalnızca üstte o sektör seçiliyken kontrol listesine dahil olur. Var olan bir başlık
            adını yazarsanız madde o başlığın altına eklenir.
        </x-slot>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:.6rem;margin-bottom:.6rem">
            <div>
                <label class="mehse-etiket-kucuk">Sektör</label>
                <select wire:model="yeniOzelSektorAnahtari"
                    style="margin-top:.2rem;width:100%;padding:.4rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.8rem">
                    <option value="">Tüm Sektörler</option>
                    @foreach ($this->sektorler as $anahtar => $ad)
                        <option value="{{ $anahtar }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mehse-etiket-kucuk">Başlık (Kategori) Adı</label>
                <input list="saha-denetimi-kategori-oneri" wire:model="yeniOzelKategoriAdi" placeholder="Örn: Kazı Kontrolü"
                    style="margin-top:.2rem;width:100%;padding:.4rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.8rem">
                <datalist id="saha-denetimi-kategori-oneri">
                    @foreach ($this->kategoriler as $k)
                        <option value="{{ $k['ad'] }}"></option>
                    @endforeach
                </datalist>
            </div>
            <div style="grid-column:span 2">
                <label class="mehse-etiket-kucuk">Madde İfadesi</label>
                <input type="text" wire:model="yeniOzelIfade" placeholder="Örn: Kazı şevi/iksa sistemi güvenli ve yönetmeliğe uygun mu?"
                    style="margin-top:.2rem;width:100%;padding:.4rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.8rem">
            </div>
        </div>

        <div style="display:flex;gap:1rem;align-items:center;margin-bottom:.75rem;flex-wrap:wrap">
            <label style="display:flex;align-items:center;gap:.3rem;font-size:.8rem;cursor:pointer">
                <input type="checkbox" wire:model="yeniOzelKritik"> Kritik
            </label>
            <label style="display:flex;align-items:center;gap:.3rem;font-size:.8rem;cursor:pointer">
                <input type="checkbox" wire:model="yeniOzelUygulanamazIzni"> "Uygulanamaz" seçeneği olsun
            </label>
            <x-filament::button size="sm" wire:click="ozelMaddeEkle">Madde Ekle</x-filament::button>
        </div>

        @if ($this->ozelMaddeler->isNotEmpty())
            <table style="width:100%;border-collapse:collapse;font-size:.78rem">
                <tr>
                    <th class="mehse-th">Sektör</th>
                    <th class="mehse-th">Başlık</th>
                    <th class="mehse-th">Madde</th>
                    <th class="mehse-th">Kritik</th>
                    <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                </tr>
                @foreach ($this->ozelMaddeler as $m)
                    <tr>
                        <td style="padding:.3rem .5rem">{{ $m->sektorEtiketi() }}</td>
                        <td style="padding:.3rem .5rem">{{ $m->kategori_ad }}</td>
                        <td style="padding:.3rem .5rem">{{ $m->ifade }}</td>
                        <td style="padding:.3rem .5rem">{{ $m->kritik ? 'Evet' : '—' }}</td>
                        <td style="padding:.3rem .5rem;text-align:right">
                            <button type="button" wire:click="ozelMaddeSil({{ $m->id }})" wire:confirm="Bu özel kontrol maddesi kalıcı olarak silinsin mi?" class="mehse-sil-dugme">✕</button>
                        </td>
                    </tr>
                @endforeach
            </table>
        @endif
    </x-filament::section>

    @if ($this->firma)
        {{-- CANLI SONUÇ --}}
        <div style="{{ $kutu }};background:rgb(234 88 12 / .05);display:flex;gap:2rem;align-items:center;flex-wrap:wrap">
            <div><strong style="font-size:1.3rem">%{{ $canli['yuzde'] }}</strong> <span style="font-size:.8rem;color:rgb(107 114 128)">uygunluk</span></div>
            <div style="font-size:.85rem">Uygun: <strong style="color:var(--mt-basari, #15803d)">{{ $canli['uygun'] }}</strong></div>
            <div style="font-size:.85rem">Uygun Değil: <strong class="mehse-hata">{{ $canli['uygun_degil'] }}</strong></div>
            @if ($canli['kritik_var'])
                <div style="font-size:.8rem;color:var(--mt-tehlike-koyu, #b91c1c);font-weight:600">⚠ Kritik uygunsuzluk var</div>
            @endif
        </div>

        {{-- 2. KONTROL LİSTESİ --}}
        <div style="display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap;padding:.6rem .9rem;border-radius:.6rem;border:1px solid rgb(22 163 74 / .35);background:rgb(22 163 74 / .06)">
            <div style="font-size:.82rem">Sorunsuz alanları tek tıkla geçin; yalnız sorunlu maddeleri <strong>✕ Uygun Değil</strong> yapın (açıklama, foto, risk, sorumlu ve termin aynı kartta açılır; denetim tamamlanınca DÖF havuzuna düşer).</div>
            <x-filament::button color="success" size="lg" icon="heroicon-o-check-badge" wire:click="tumunuUygunIsaretle">Tümünü Uygun İşaretle</x-filament::button>
        </div>
        @foreach ($this->kategoriler as $kategoriAnahtari => $kategori)
            <x-filament::section icon="heroicon-o-list-bullet" icon-color="warning" compact>
                <x-slot name="heading">{{ $kategori['ad'] }}</x-slot>
                <x-slot name="afterHeader">
                    <x-filament::button size="xs" color="success" outlined wire:click="tumunuUygunIsaretle('{{ $kategoriAnahtari }}')">✓ Bu bölümü uygun işaretle</x-filament::button>
                </x-slot>

                <div style="display:flex;flex-direction:column;gap:.4rem">
                    @foreach ($kategori['maddeler'] as $madde)
                        @php
                            $kod = $madde['kod'];
                            $anahtar = $this->anahtar($kod);
                            $cevap = $cevaplar[$anahtar] ?? ['sonuc' => null, 'aciklama' => null];
                            [$renk, $bgRenk] = $sonucRengi($cevap['sonuc']);
                            $ifade = str_replace('{FIRMA}', $this->firma->unvan, $madde['ifade']);
                        @endphp
                        <div style="{{ $madde_kutu }};border-left:4px solid {{ $renk }}">
                            <div style="display:flex;gap:.5rem;align-items:baseline;flex-wrap:wrap;margin-bottom:.3rem">
                                <span style="font-size:.75rem;font-weight:700;color:rgb(107 114 128)">{{ $kod }}</span>
                                @if ($madde['kritik'])
                                    <span style="font-size:.75rem;font-weight:700;padding:.1rem .4rem;border-radius:.3rem;color:var(--mt-tehlike-koyu, #b91c1c);background:rgb(220 38 38 / .1)">KRİTİK</span>
                                @endif
                                @if (! empty($madde['fk_kategori']))
                                    <span style="font-size:.75rem;font-weight:600;padding:.1rem .4rem;border-radius:.3rem;background:rgb(107 114 128 / .12)">{{ $madde['fk_kategori'] }}</span>
                                @endif
                                <span style="font-size:.85rem">{{ $ifade }}</span>
                            </div>
                            @if (! empty($madde['dayanak']))
                                <div style="font-size:.75rem;color:rgb(107 114 128);margin:-.15rem 0 .3rem">Dayanak: {{ $madde['dayanak'] }}</div>
                            @endif
                            <div style="display:flex;gap:.45rem;flex-wrap:wrap">
                                <button type="button" wire:click="cevapVer('{{ $kod }}','uygun')"
                                    style="padding:.48rem .85rem;min-height:2.4rem;border-radius:.5rem;cursor:pointer;font-size:.8rem;font-weight:600;
                                        border:1px solid {{ $cevap['sonuc'] === 'uygun' ? 'var(--mt-basari, #15803d)' : 'rgb(107 114 128 / .3)' }};
                                        background:{{ $cevap['sonuc'] === 'uygun' ? 'rgb(22 163 74 / .1)' : 'transparent' }};
                                        color:{{ $cevap['sonuc'] === 'uygun' ? 'var(--mt-basari, #15803d)' : 'inherit' }}">✓ Uygun</button>
                                <button type="button" wire:click="cevapVer('{{ $kod }}','uygun_degil')"
                                    style="padding:.48rem .85rem;min-height:2.4rem;border-radius:.5rem;cursor:pointer;font-size:.8rem;font-weight:600;
                                        border:1px solid {{ $cevap['sonuc'] === 'uygun_degil' ? 'var(--mt-tehlike, #dc2626)' : 'rgb(107 114 128 / .3)' }};
                                        background:{{ $cevap['sonuc'] === 'uygun_degil' ? 'rgb(220 38 38 / .1)' : 'transparent' }};
                                        color:{{ $cevap['sonuc'] === 'uygun_degil' ? 'var(--mt-tehlike, #dc2626)' : 'inherit' }}">✕ Uygun Değil</button>
                                @if ($madde['uygulanamaz_izni'])
                                    <button type="button" wire:click="cevapVer('{{ $kod }}','uygulanamaz')"
                                        style="padding:.48rem .85rem;min-height:2.4rem;border-radius:.5rem;cursor:pointer;font-size:.8rem;font-weight:600;
                                            border:1px solid {{ $cevap['sonuc'] === 'uygulanamaz' ? 'rgb(107 114 128)' : 'rgb(107 114 128 / .3)' }};
                                            background:{{ $cevap['sonuc'] === 'uygulanamaz' ? 'rgb(107 114 128 / .15)' : 'transparent' }}">Uygulanamaz</button>
                                @endif
                            </div>

                            @if ($cevap['sonuc'] === 'uygun_degil')
                                <div style="margin-top:.6rem">
                                    <label style="font-size:.75rem;font-weight:600;color:var(--mt-tehlike-koyu, #b91c1c)">Uygunsuzluk açıklaması <span class="mehse-hata">*</span></label>
                                    <textarea wire:model="cevaplar.{{ $anahtar }}.aciklama" rows="2"
                                        style="width:100%;margin-top:.2rem;padding:.4rem .6rem;border-radius:.4rem;border:1px solid rgb(220 38 38 / .4);background:transparent;font-size:.8rem"></textarea>
                                    @if (! empty($madde['oneri']))
                                        <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;margin-top:.3rem;font-size:.75rem;color:rgb(107 114 128)">
                                            <span>Önerilen düzeltici faaliyet: <strong>{{ $madde['oneri'] }}</strong></span>
                                            <button type="button" wire:click="oneriyiAciklamayaEkle('{{ $kod }}')" style="padding:.15rem .5rem;border-radius:.3rem;border:1px solid rgb(107 114 128 / .4);cursor:pointer">Açıklamaya ekle</button>
                                        </div>
                                    @endif
                                    @if (! empty($madde['fk']))
                                        @php $fkPuan = $this->fkPuani($kod); @endphp
                                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:.5rem;margin-top:.5rem;align-items:end">
                                            @foreach (['olasilik' => 'Olasılık (O)', 'frekans' => 'Frekans (F)', 'siddet' => 'Şiddet (Ş)'] as $eksen => $etiket)
                                                <div>
                                                    <label class="mehse-etiket-kucuk">{{ $etiket }}</label>
                                                    <select wire:model.live="cevaplar.{{ $anahtar }}.fk_{{ $eksen }}" style="width:100%;margin-top:.15rem;padding:.35rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem">
                                                        <option value="">—</option>
                                                        @foreach ($this->kinneyOlcekleri[$eksen] as $deger => $aciklama)
                                                            <option value="{{ $deger }}">{{ $deger }} — {{ $aciklama }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            @endforeach
                                            <div style="text-align:center;padding:.35rem;border-radius:.4rem;background:{{ $fkPuan['renk'] }}22;border:1px solid {{ $fkPuan['renk'] }}66">
                                                <div style="font-size:.95rem;font-weight:700;color:{{ $fkPuan['renk'] }}">R = {{ $fkPuan['seviye'] ? $fkPuan['puan'] : '—' }}</div>
                                                <div style="font-size:.75rem">{{ $fkPuan['duzey'] }}</div>
                                            </div>
                                        </div>
                                    @endif
                                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:.5rem;margin-top:.5rem">
                                        <div>
                                            <label class="mehse-etiket-kucuk">Risk @if (! empty($madde['fk']))<span style="font-weight:400;color:rgb(107 114 128)">(boşsa puandan)</span>@endif</label>
                                            <select wire:model="cevaplar.{{ $anahtar }}.risk" style="width:100%;margin-top:.15rem;padding:.35rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem">
                                                <option value="">—</option>
                                                @foreach (config('isg.saha_denetimi.risk_seviyeleri') as $rk => $re)
                                                    <option value="{{ $rk }}">{{ $re }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="mehse-etiket-kucuk">Sorumlu</label>
                                            <input type="text" wire:model="cevaplar.{{ $anahtar }}.sorumlu" placeholder="Kişi / birim" style="width:100%;margin-top:.15rem;padding:.35rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem">
                                        </div>
                                        <div>
                                            <label class="mehse-etiket-kucuk">Termin</label>
                                            <input type="date" wire:model="cevaplar.{{ $anahtar }}.termin" style="width:100%;margin-top:.15rem;padding:.35rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem">
                                        </div>
                                    </div>
                                </div>
                            @endif

                            @php
                                $yuklenenFotolar = array_filter(\Illuminate\Support\Arr::wrap($fotoYuklemeleri[$anahtar] ?? []), fn ($f) => is_object($f));
                                $kayitliFotolar = \App\Models\SahaDenetimi::maddeFotolari($cevap);
                            @endphp
                            <div style="margin-top:.5rem;display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
                                <span style="font-size:.75rem;font-weight:600;color:rgb(107 114 128)">📷 Fotoğraf</span>
                                @foreach ($kayitliFotolar as $fi => $yol)
                                    @continue(! \Illuminate\Support\Facades\Storage::disk('public')->exists($yol))
                                    <span style="position:relative;display:inline-block">
                                        <img alt="Denetim fotoğrafı" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($yol) }}" style="width:44px;height:44px;object-fit:cover;border-radius:.3rem;border:1px solid rgb(107 114 128 / .4)">
                                        <button type="button" wire:click="kayitliFotoSil('{{ $kod }}', {{ $fi }})" wire:confirm="Bu kayıtlı fotoğraf kalıcı olarak silinsin mi?" title="Bu fotoğrafı kaldır"
                                            style="position:absolute;top:-6px;right:-6px;width:16px;height:16px;border-radius:999px;border:none;background:var(--mt-tehlike-parlak, #ef4444);color:#fff;font-size:.68rem;line-height:16px;cursor:pointer;padding:0">✕</button>
                                    </span>
                                @endforeach
                                @foreach ($yuklenenFotolar as $yf)
                                    <img alt="Denetim fotoğrafı" src="{{ $yf->temporaryUrl() }}" style="width:44px;height:44px;object-fit:cover;border-radius:.3rem;border:1px dashed rgb(107 114 128 / .6)">
                                @endforeach
                                <input type="file" wire:model="fotoYuklemeleri.{{ $anahtar }}" accept="image/*" multiple style="font-size:.75rem">
                                @if ($yuklenenFotolar || $kayitliFotolar)
                                    <button type="button" wire:click="fotoKaldir('{{ $kod }}')"
                                        style="color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer;font-size:.75rem">✕ kaldır</button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endforeach

        {{-- 3. EKİP, KKD VE NOTLAR --}}
        <x-filament::section icon="heroicon-o-user-group" icon-color="warning">
            <x-slot name="heading">Ekip Üyeleri, KKD ve Notlar</x-slot>

            @if ($this->calisanlar->isNotEmpty())
                <div style="font-weight:600;font-size:.82rem;margin-bottom:.4rem">Firma Çalışanları</div>
                <div style="display:flex;gap:.4rem;flex-wrap:wrap;margin-bottom:1rem">
                    @foreach ($this->calisanlar as $c)
                        <button type="button" wire:click="ekipHizliEkle({{ $c->id }})"
                            style="padding:.3rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;cursor:pointer;font-size:.78rem">
                            + {{ $c->ad_soyad }}
                        </button>
                    @endforeach
                </div>
            @endif

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr)) auto;gap:.5rem;align-items:end;margin-bottom:.5rem">
                <div>
                    <input type="text" wire:model="yeniEkipAdSoyad" placeholder="Ad Soyad"
                        style="width:100%;padding:.45rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem">
                </div>
                <div>
                    <input type="text" wire:model="yeniEkipGorev" placeholder="Görevi"
                        style="width:100%;padding:.45rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem">
                </div>
                <x-filament::button size="sm" wire:click="ekipEkle">Ekle</x-filament::button>
            </div>

            <div style="display:flex;gap:.6rem;flex-wrap:wrap;margin-bottom:1rem">
                @foreach ($this->kkdSecenekleri as $kkd)
                    <label style="display:flex;align-items:center;gap:.3rem;font-size:.78rem;cursor:pointer">
                        <input type="checkbox" wire:model="yeniEkipKkd" value="{{ $kkd }}"> {{ $kkd }}
                    </label>
                @endforeach
            </div>

            @if ($ekipUyeleri)
                <table style="width:100%;border-collapse:collapse;font-size:.8rem;margin-bottom:1rem">
                    <tr>
                        <th class="mehse-th">Ad Soyad</th>
                        <th class="mehse-th">Görev</th>
                        <th class="mehse-th">KKD</th>
                        <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                    </tr>
                    @foreach ($ekipUyeleri as $i => $e)
                        <tr>
                            <td style="padding:.3rem .5rem">{{ $e['ad_soyad'] }}</td>
                            <td style="padding:.3rem .5rem">{{ $e['gorev'] ?: '—' }}</td>
                            <td style="padding:.3rem .5rem">{{ $e['kkd'] ?: '—' }}</td>
                            <td style="padding:.3rem .5rem;text-align:right">
                                <button type="button" wire:click="ekipSil({{ $i }})" class="mehse-sil-dugme">✕</button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            @endif

            <label class="mehse-etiket">Genel Notlar</label>
            <textarea wire:model="genelNotlar" rows="3"
                class="mehse-girdi"></textarea>
        </x-filament::section>

        {{-- 4. GEÇMİŞ KAYITLAR --}}
        @if ($this->gecmisKayitlar->isNotEmpty())
            <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                <x-slot name="heading">Geçmiş Saha Denetimleri</x-slot>
                <x-mehse.tablo-sar aranabilir arama-yer-tutucu="Revizyon, tarih veya sonuç ara...">
                <table class="mehse-tablo">
                    <tr>
                        <th class="mehse-th">Revizyon</th>
                        <th class="mehse-th">Tarih</th>
                        <th class="mehse-th">Uygunluk</th>
                        <th class="mehse-th">Sonuç</th>
                        <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                    </tr>
                    @foreach ($this->gecmisKayitlar as $k)
                        <tr>
                            <td class="mehse-td">Rev {{ $k->revizyon }}</td>
                            <td class="mehse-td">{{ $k->denetim_tarihi?->format('d.m.Y') }}</td>
                            <td class="mehse-td">%{{ $k->uygunluk_yuzdesi ?? '—' }}</td>
                            <td class="mehse-td">{{ $k->sonucEtiketi() }}</td>
                            <td style="padding:.35rem .5rem;text-align:right;white-space:nowrap">
                                <x-filament::button size="xs" color="gray" wire:click="gecmisPdf({{ $k->id }})">PDF</x-filament::button>
                                <x-filament::button size="xs" color="success" wire:click="gecmisWhatsapp({{ $k->id }})" title="İşverene WhatsApp ile gönder">📲 WhatsApp</x-filament::button>
                                <x-filament::button size="xs" color="danger" wire:click="gecmisSil({{ $k->id }})" wire:confirm="Bu saha denetimi kaydı kalıcı olarak silinsin mi?">Sil</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
                </x-mehse.tablo-sar>
            </x-filament::section>
        @endif
    @else
        @include('filament.components.firma-sec-bos')
    @endif
</x-filament-panels::page>
