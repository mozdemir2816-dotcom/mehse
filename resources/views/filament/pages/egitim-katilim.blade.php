@php
    $yesil = 'var(--mt-basari-koyu, rgb(4 120 87))';
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Firma, eğitim başlığı ve katılımcı listesini seçin; "Form PDF" ile 6331 Sayılı Kanun
        Madde 17 kapsamındaki eğitim katılım formunu oluşturun.
    </p>

    {{-- "Bugün Ne Yapmalıyım?" — İşe Başlama Eğitimi Eksik Çalışanlar Öncelik Kuyruğu (E5) --}}
    @if ($this->firma && $this->iseBaslamaEksik->isNotEmpty())
        <div style="border-left:4px solid var(--mt-tehlike, #dc2626);background:rgb(220 38 38/.06);border-radius:.75rem;padding:.75rem 1rem;margin-bottom:.75rem;font-size:.82rem">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
                <strong style="color:var(--mt-tehlike-koyu, #b91c1c)">🚨 Bugün Ne Yapmalıyım? — {{ $this->iseBaslamaEksik->count() }} aktif çalışanın İşe Başlama / Temel İSG Eğitimi eksik</strong>
                <span style="font-size:.74rem;color:var(--mt-tehlike-koyu, #7f1d1d)">6331 m.17 · Öncelik: Kırmızı</span>
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:.35rem;margin-top:.45rem">
                @foreach ($this->iseBaslamaEksik->take(10) as $c)
                    <span style="padding:.15rem .55rem;border-radius:999px;background:var(--mt-tehlike-zemin, #fee2e2);color:var(--mt-tehlike-koyu, #991b1b);font-size:.74rem;font-weight:600">
                        {{ $c->ad_soyad }}@if ($c->ise_giris) ({{ $c->ise_giris->format('d.m.Y') }})@endif
                    </span>
                @endforeach
                @if ($this->iseBaslamaEksik->count() > 10)
                    <span style="font-size:.74rem;color:var(--mt-tehlike-koyu, #991b1b);font-weight:700">+{{ $this->iseBaslamaEksik->count() - 10 }} kişi daha</span>
                @endif
            </div>
        </div>
    @endif

    {{-- ÇIKTI AL: butonun hemen altında açılan sabit konumlu menü (Filament açılır menüsü bazı ekranlarda sol üst köşede açılıyordu).
         Eylemler başlıkta gizli durur; buradan mountAction ile açılır (önce kaydeder, Kaydet ile aynı belgeyi kullanır). --}}
    @if ($this->firma)
        @php
            $ciktilar = [
                ['pdf', 'heroicon-o-document-arrow-down', 'Eğitim Katılım Formu — PDF', 'İmza föyü, yazdırmaya hazır'],
                ['excel', 'heroicon-o-table-cells', 'Eğitim Katılım Formu — Excel', 'Düzenlenebilir tablo'],
                ['word', 'heroicon-o-document-text', 'Eğitim Katılım Formu — Word', 'Düzenlenebilir belge'],
                ['sertifika', 'heroicon-o-check-badge', 'Katılımcı Sertifikaları — PDF', 'Her katılımcı için sertifika'],
                ['sinavKagidi', 'heroicon-o-clipboard-document-check', 'Eğitim Sınav Kâğıdı & Cevap Anahtarı — PDF', '10 soruluk çoktan seçmeli test + cevap anahtarı'],
            ];
            if ($baslikAnahtari === 'genel') {
                $ciktilar[] = ['yildizGrupSertifika', 'heroicon-o-academic-cap', 'Yıldız Grup Eğitim Sertifikası — Excel / PDF', 'Her katılımcı için belge + eğitim konuları'];
            }
        @endphp
        <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap">
            <div x-data="{ ac: false }" x-on:click.outside="ac = false" x-on:keydown.escape.window="ac = false" style="position:relative;display:inline-block">
                <x-filament::button type="button" icon="heroicon-o-arrow-down-tray" x-on:click="ac = !ac">Çıktı Al ▾</x-filament::button>
                <div x-show="ac" x-cloak x-transition.opacity.duration.120ms
                    style="position:absolute;left:0;top:calc(100% + 6px);z-index:60;width:min(26rem,92vw);padding:.35rem;border-radius:12px;background:var(--panel-bg,#fff);border:1px solid rgb(107 114 128 / .3);box-shadow:0 12px 32px -10px rgb(15 23 42 / .35)">
                    @foreach ($ciktilar as [$eylem, $ikon, $baslik, $alt])
                        <button type="button" wire:click="mountAction('{{ $eylem }}')" x-on:click="ac = false"
                            style="display:flex;align-items:center;gap:.65rem;width:100%;text-align:left;padding:.55rem .7rem;border:0;border-radius:8px;background:transparent;cursor:pointer;color:inherit"
                            onmouseover="this.style.background='rgb(107 114 128 / .1)'" onmouseout="this.style.background='transparent'">
                            <x-filament::icon :icon="$ikon" style="width:1.25rem;height:1.25rem;flex:none"/>
                            <span style="display:flex;flex-direction:column;line-height:1.25">
                                <span style="font-size:.85rem;font-weight:600">{{ $baslik }}</span>
                                <span class="mehse-soluk">{{ $alt }}</span>
                            </span>
                        </button>
                    @endforeach
                </div>
            </div>
            <span class="mehse-soluk">Seçtiğiniz çıktı için form önce kaydedilir; Kaydet ile aynı belge kullanılır, kopya açılmaz.</span>
        </div>
    @endif

    @php $eksikIdler = \App\Support\PortfoyKarne::eksikFirmalar(\Filament\Facades\Filament::auth()->id(), 'egitim_katilim_formu')->pluck('id')->all(); @endphp

    @include('filament.pages.partials.eksik-firmalar', ['kriterAnahtari' => 'egitim_katilim_formu'])

    {{-- 0. BOŞ İMZA FORMU — firma/katılımcı seçmeden, tek tıkla --}}
    <x-filament::section icon="heroicon-o-pencil-square" icon-color="gray" collapsible collapsed>
        <x-slot name="heading">Boş İmza Formu İndir</x-slot>
        <x-slot name="description">Firma/katılımcı seçmeden, yalnız konu içeriğiyle — eğitime gelenlerin kendi el yazısıyla ad/T.C./imza atması için (en az 10 satır).</x-slot>

        <div style="{{ $kutu }};margin-bottom:.75rem;display:flex;gap:1rem;flex-wrap:wrap;align-items:end">
            <div>
                <label style="font-weight:600;font-size:.78rem">Tehlike Sınıfı (Genel başlığı için)</label>
                <select wire:model="bosFormTehlikeSinifi" style="margin-top:.3rem;padding:.4rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem">
                    <option value="az_tehlikeli">Az Tehlikeli</option>
                    <option value="tehlikeli">Tehlikeli</option>
                    <option value="cok_tehlikeli">Çok Tehlikeli</option>
                </select>
            </div>
            <div>
                <label style="font-weight:600;font-size:.78rem">Eğitim Türü</label>
                <select wire:model="bosFormTuru" style="margin-top:.3rem;padding:.4rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem">
                    <option value="ilk">İlk Defa</option>
                    <option value="tekrar">Yenileme (Tekrar)</option>
                </select>
            </div>
            <div>
                <label style="font-weight:600;font-size:.78rem">İşyerine Özgü Sektör (opsiyonel)</label>
                <select wire:model="bosFormSektor" style="margin-top:.3rem;padding:.4rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem">
                    <option value="">— Seçilmedi —</option>
                    @foreach ($this->sektorler as $anahtar => $ad)
                        <option value="{{ $anahtar }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.5rem">
            @foreach ($this->basliklar as $anahtar => $ad)
                <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="bosFormIndir('{{ $anahtar }}')">
                    {{ $ad }}
                </x-filament::button>
            @endforeach
        </div>
    </x-filament::section>

    {{-- 1. FİRMA & EĞİTİM BİLGİLERİ --}}
    <x-filament::section icon="heroicon-o-academic-cap" icon-color="success">
        <x-slot name="heading">1. Firma & Eğitim Bilgileri</x-slot>

        @if ($kayitNo)
            <div style="border:1px solid rgb(37 99 235 / .35);background:rgb(37 99 235 / .07);border-radius:.6rem;padding:.55rem .85rem;margin-bottom:.75rem;display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap;font-size:.82rem">
                <span>✏️ Düzenlenen kayıt: <strong>{{ $kayitNo }}</strong> — <strong>İlk Defa / Yenileme</strong> ve diğer alanları güncelleyip <strong>Kaydet</strong>'e basabilirsiniz.</span>
                <x-filament::button size="xs" color="gray" wire:click="kayitUnut">Yeni Kayda Geç</x-filament::button>
            </div>
        @endif

        <div class="mehse-izgara">
            <div>
                <label class="mehse-etiket">Firma Seçin <span class="mehse-hata">*</span></label>
                <select wire:model.live="firmaId"
                    class="mehse-girdi">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}{{ in_array($id, $eksikIdler, true) ? ' (Eksik)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mehse-etiket">Eğitim Başlığı <span class="mehse-hata">*</span></label>
                <select wire:model.live="baslikAnahtari"
                    class="mehse-girdi">
                    @foreach ($this->basliklar as $anahtar => $ad)
                        <option value="{{ $anahtar }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mehse-etiket">Eğitim Türü (İlk Defa / Yenileme) <span class="mehse-hata">*</span></label>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:.35rem">
                    <button type="button" wire:click="$set('egitimTuru', 'ilk')"
                        style="padding:.48rem .6rem;border-radius:.45rem;font-size:.8rem;font-weight:700;cursor:pointer;border:1px solid {{ $egitimTuru === 'ilk' ? $yesil : 'rgb(107 114 128 / .35)' }};background:{{ $egitimTuru === 'ilk' ? 'rgb(16 185 129 / .14)' : 'transparent' }};color:{{ $egitimTuru === 'ilk' ? $yesil : 'inherit' }}">
                        {{ $egitimTuru === 'ilk' ? '✓ ' : '' }}İlk Defa
                    </button>
                    <button type="button" wire:click="$set('egitimTuru', 'tekrar')"
                        style="padding:.48rem .6rem;border-radius:.45rem;font-size:.8rem;font-weight:700;cursor:pointer;border:1px solid {{ $egitimTuru === 'tekrar' ? 'var(--mt-vurgu, #2563eb)' : 'rgb(107 114 128 / .35)' }};background:{{ $egitimTuru === 'tekrar' ? 'rgb(37 99 235 / .14)' : 'transparent' }};color:{{ $egitimTuru === 'tekrar' ? 'var(--mt-vurgu, #2563eb)' : 'inherit' }}">
                        {{ $egitimTuru === 'tekrar' ? '✓ ' : '' }}Yenileme
                    </button>
                </div>
                <p style="font-size:.73rem;color:rgb(107 114 128);margin-top:.22rem">
                    İlk Defa / Yenileme değişiminde 4. bölüm (işe özgü) süresi sabit kalır.
                </p>
            </div>
            <div style="grid-column:1/-1">
                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.4rem">
                    <label class="mehse-etiket" style="margin-bottom:0">
                        Çalışan Grubu / İş Kolu <span style="font-weight:400;color:rgb(107 114 128)">(isteğe bağlı)</span>
                        @if ($this->firma && filled($this->firma->is_kalemleri) && ! $tumIsKalemleriGoster)
                            <span style="margin-left:.35rem;padding:.1rem .45rem;border-radius:9999px;font-size:.7rem;font-weight:700;background:rgb(16 185 129 / .12);color:var(--mt-basari-koyu, #047857)">Firmanın seçili iş kalemleri ({{ count($this->firma->is_kalemleri) }})</span>
                        @endif
                    </label>
                    @if ($this->firma)
                        <button type="button" wire:click="$toggle('tumIsKalemleriGoster')"
                            style="font-size:.74rem;color:var(--mt-vurgu, #2563eb);text-decoration:underline;background:none;border:none;cursor:pointer">
                            {{ $tumIsKalemleriGoster ? (filled($this->firma->is_kalemleri) ? 'Yalnız firmanın iş kalemlerini göster' : 'Yalnız bu sektörün iş kalemlerini göster') : 'Tüm sektör iş kalemlerini göster' }}
                        </button>
                    @endif
                </div>
                @if ($this->isKalemiSecenekleri)
                    <div style="display:flex;flex-wrap:wrap;gap:.35rem;margin:.35rem 0">
                        @foreach ($this->isKalemiSecenekleri as $anahtar => $ad)
                            @php $sec = in_array($anahtar, $isKoluKalemleri, true); @endphp
                            <button type="button" wire:click="isKoluToggle('{{ $anahtar }}')"
                                style="padding:.3rem .65rem;border-radius:9999px;cursor:pointer;font-size:.78rem;border:1px solid {{ $sec ? $yesil : 'rgb(107 114 128 / .35)' }};background:{{ $sec ? 'rgb(16 185 129 / .12)' : 'transparent' }}">{{ $sec ? '✓ ' : '' }}{{ $ad }}</button>
                        @endforeach
                    </div>
                @endif
                <input type="text" wire:model.blur="isKolu" placeholder="Örn: Kazı Ekibi, Kaba İnşaat Ekibi, Boyahane"
                    class="mehse-girdi">
                <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.25rem">
                    Aynı firmada farklı çalışan gruplarına ayrı form düzenlemek için: önce grubu seçin/yazın, sonra katılımcıları seçin.
                    İş kalemi seçerseniz işe özgü konular yalnız seçtiğiniz iş kalemlerinden gelir; her grubun konu şablonu ayrı hatırlanır.
                    Grup değişince konu bölümü yeniden kurulur — konuları grup adını girdikten SONRA düzenleyin. Yeni grup için "Yeni kayıt"a basın.
                </p>
            </div>
            <div>
                <label class="mehse-etiket">Eğitim Yeri</label>
                <input type="text" wire:model="egitimYeri" placeholder="Örn: Şantiye şefliği toplantı odası"
                    class="mehse-girdi">
            </div>
            <div>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:.4rem">
                    <label class="mehse-etiket" style="margin-bottom:0">Belge Düzenleme Tarihi</label>
                    @if (filled($belgeTarihi) || collect($gunTarihleri)->filter()->isNotEmpty())
                        <button type="button" wire:click="tarihiTemizle"
                            style="font-size:.72rem;color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer;text-decoration:underline;padding:0">
                            Boş bırak
                        </button>
                    @endif
                </div>
                <input type="date" wire:model.live="belgeTarihi"
                    class="mehse-girdi" style="margin-top:.25rem">
                <p style="font-size:.73rem;color:rgb(107 114 128);margin-top:.22rem">
                    Tarihi silerseniz veya Matbu (İmzasız) çıktı alırsanız belgede tarih boş kalır.
                </p>
            </div>
            <div>
                    <label class="mehse-etiket">Ders Saati</label>
                    <input type="number" min="1" wire:model.live.debounce.400ms="dersSaati"
                        class="mehse-girdi">
                    <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.25rem">
                        Tehlike sınıfına göre otomatik (Az Tehl. 8 · Tehl. 12 · Çok Tehl. 16). Az tehlikeli işyeri için
                        gerekirse 16 yapabilirsiniz — belgede "{{ $dersSaati ?? '…' }} Ders Saati" yazar.
                        Tarihi veya ders saatini boş bırakırsanız belgede kalemle doldurulacak boşluk çıkar.
                    </p>
                    @if ($this->sureYasalUyarisi)
                        <div style="margin-top:.4rem;padding:.45rem .65rem;border-radius:.45rem;border:1px solid rgb(217 119 6 / .6);background:rgb(217 119 6 / .08);color:var(--mt-uyari, #b45309);font-size:.78rem">
                            ⚠ {{ $this->sureYasalUyarisi }}
                        </div>
                    @endif
                </div>
            <div>
                <label class="mehse-etiket">Eğitim Süresi (Gün)</label>
                <input type="number" min="1" wire:model="sureGun"
                    class="mehse-girdi">
                @php $toplamDk = \App\Support\EgitimIcerikOlusturucu::toplamDakika($icerik); @endphp
                <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.25rem">
                    @if ($sureGun >= 2)
                        <strong>{{ $sureGun }} gün</strong> — imzalar her gün ayrı alınır. Elle değiştirebilirsiniz.
                    @else
                        Toplam süre 11 saati geçince (12 ders saati ve üstü) otomatik 2 gün seçilir.
                    @endif
                </p>
            </div>
            @if ($sureGun >= 2)
                @foreach (range(1, $sureGun) as $g)
                    <div>
                        <label class="mehse-etiket">{{ $g }}. Gün Eğitim Tarihi</label>
                        <input type="date" wire:model.live="gunTarihleri.{{ $g - 1 }}"
                            class="mehse-girdi">
                        @if ($g === 1)
                            <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.25rem">
                                Formun künyesinde ve sertifikada gün gün yazılır.
                            </p>
                        @endif
                    </div>
                @endforeach
            @endif
            <div>
                <label class="mehse-etiket">Eğitim Şekli (Katılım Formu Tipi)</label>
                <select wire:model.live="egitimSekli"
                    class="mehse-girdi">
                    <option value="yuz_yuze">Tamamı Yüz Yüze (Tüm Konular — Tam Süre)</option>
                    <option value="uzaktan">Uzaktan / Online Verilen Eğitim Formu (LMS — 8s / 4s)</option>
                    <option value="karma">Yüz Yüze Tamamlama Formu — Online Sonrası Kalan (4s / 8s)</option>
                </select>
                <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.25rem">Her eğitim şekli için ayrı başlık, konu kapsamı ve süre ile ayrı katılım formu üretilir.</p>
            </div>
            @if ($baslikAnahtari === 'genel')
                <div>
                    <label class="mehse-etiket">İşyerine Özgü Risk Sektörü</label>
                    <select wire:model.live="sektorAnahtari"
                        class="mehse-girdi">
                        <option value="">— Sektör seçin —</option>
                        @foreach ($this->sektorler as $anahtar => $ad)
                            <option value="{{ $anahtar }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                    @if (! $this->naceSektoru)
                        <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.25rem">Firmanın NACE kodundan sektör çıkarılamadı — elle seçin.</p>
                    @elseif ($sektorAnahtari && $sektorAnahtari !== $this->naceSektoru)
                        <p style="font-size:.75rem;color:rgb(180 83 9);margin-top:.25rem">
                            NACE koduna ({{ $this->firma?->nace_kodu }}) göre önerilen: <strong>{{ $this->sektorler[$this->naceSektoru] ?? $this->naceSektoru }}</strong>. Elle değiştirdiniz; bu firmada sonraki eğitimlerde de sizin seçiminiz gelir.
                            <button type="button" wire:click="naceSektorunuKullan" style="text-decoration:underline;margin-left:.25rem">NACE'ye göre seç</button>
                        </p>
                    @else
                        <p style="font-size:.75rem;color:rgb(107 114 128);margin-top:.25rem">Firmanın NACE kodundan ({{ $this->firma?->nace_kodu }}) geldi. Yapılan iş farklıysa değiştirebilirsiniz.</p>
                    @endif
                </div>
            @endif
        </div>

        @if ($baslikAnahtari === 'genel' && ($icerik['saat'] ?? null))
            <div style="{{ $kutu }};margin-top:1rem;background:rgb(16 185 129 / .06);border-color:rgb(16 185 129 / .3);font-size:.82rem">
                @if (filled($icerik['oturum_notu'] ?? null))
                    <div style="margin-bottom:.4rem;padding:.4rem .6rem;border-radius:.45rem;background:rgb(37 99 235 / .09);border:1px solid rgb(37 99 235 / .28);color:var(--mt-vurgu-koyu, #1e3a8a);font-weight:600">
                        {{ $icerik['oturum_notu'] }}
                    </div>
                @endif
                @if ($egitimTuru === 'tekrar')
                    <strong>Tekrar eğitimi</strong> — tehlike sınıfından bağımsız <strong>8 Ders Saati</strong> (bu form: <strong>{{ $dersSaati ?? $icerik['saat'] }} Ders Saati</strong>).
                @else
                    <strong>{{ $this->firma?->tehlikeSinifiEtiketi() ?? 'Az Tehlikeli' }}</strong> sınıfı için bu oturum formu:
                    <strong>{{ $dersSaati ?? $icerik['saat'] }} Ders Saati</strong>. "Ders Saati" alanından değiştirebilirsiniz.
                @endif
                Konuları ve dakikaları aşağıdaki "Eğitim Konuları" bölümünden düzenleyebilirsiniz.
                <div style="margin-top:.4rem;color:rgb(107 114 128)">
                    Tekrar eğitimi periyodu — Az Tehlikeli: {{ config('isg.egitim.tekrar_periyodu_yil.az_tehlikeli') }} yılda 1 ·
                    Tehlikeli: {{ config('isg.egitim.tekrar_periyodu_yil.tehlikeli') }} yılda 1 ·
                    Çok Tehlikeli: {{ config('isg.egitim.tekrar_periyodu_yil.cok_tehlikeli') }} yılda 1.
                </div>
            </div>
        @endif

        <div style="margin-top:1rem">
            <div style="font-weight:600;font-size:.85rem;margin-bottom:.4rem">Eğitimciler</div>
            <div style="display:flex;gap:1.5rem;flex-wrap:wrap;align-items:center">
                <label style="display:flex;align-items:center;gap:.4rem;font-size:.85rem;cursor:pointer">
                    <input type="checkbox" wire:model="isgUzmaniVar"> İş Güvenliği Uzmanı
                </label>
                <label style="display:flex;align-items:center;gap:.4rem;font-size:.85rem;cursor:pointer">
                    <input type="checkbox" wire:model.live="isyeriHekimiVar"> İşyeri Hekimi
                </label>
                @if ($isyeriHekimiVar)
                    <input type="text" wire:model="isyeriHekimiAdi" placeholder="İşyeri Hekimi Ad Soyad"
                        style="padding:.4rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem">
                @endif
            </div>
            @if ($this->firma)
                <div style="margin-top:.5rem;font-size:.78rem;color:rgb(107 114 128)">
                    İş Güvenliği Uzmanı:
                    <strong>{{ $this->firma->igu?->ad_soyad ?? 'firmaya atanmamış' }}</strong>
                    @if ($this->firma->igu && ! $this->firma->igu->kase_gorseli) (kaşe görseli yok) @endif
                    &nbsp;•&nbsp; İşyeri Hekimi:
                    <strong>{{ $this->firma->isyeriHekimi?->ad_soyad ?? 'firmaya atanmamış' }}</strong>
                    @if ($this->firma->isyeriHekimi && ! $this->firma->isyeriHekimi->kase_gorseli) (kaşe görseli yok) @endif
                    <br>Ad ve kaşe, belge oluşturulduğunda firma kaydından (İSG Profesyonelleri) alınır.
                </div>
            @endif
        </div>
    </x-filament::section>

    @if ($this->firma)
        {{-- 2. KONU İÇERİĞİ --}}
        <x-filament::section icon="heroicon-o-book-open" icon-color="success">
            <x-slot name="heading">2. Eğitim Konuları</x-slot>
            <x-slot name="description">Her maddeyi işaretleyip dakikasını değiştirebilirsiniz. İşyerine özgü konuları ayrıca ekleyip metnini düzenleyebilirsiniz.</x-slot>

            @if ($oncekidenYuklendi)
                <div style="border:1px solid rgb(16 185 129 / .4);background:rgb(16 185 129 / .08);border-radius:.5rem;padding:.6rem .85rem;margin-bottom:.75rem;display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;font-size:.82rem">
                    <span>{{ $oncekiKaynak ?? 'Önceki eğitim katılım kaydından' }} konu içeriği (işe özgü konular dâhil) yüklendi.</span>
                    <x-filament::button size="xs" color="gray" wire:click="icerigiSifirla">Standart İçerikten Başlat</x-filament::button>
                </div>
            @endif

            @php $wireModelKok = 'icerik'; $konularDuzenlenebilir = true; @endphp
            @include('filament.pages.partials.egitim-konulari')
        </x-filament::section>

        {{-- 3. KATILIMCI LİSTESİ --}}
        <x-filament::section icon="heroicon-o-users" icon-color="success">
            <x-slot name="heading">
                3. Katılımcı Listesi
                <span style="font-weight:400;font-size:.8rem;color:rgb(107 114 128)">({{ count($secilenCalisanIdler) + count($manuelKatilimcilar) }} kişi)</span>
            </x-slot>

            @if ($uyelerOtomatik)
                <p style="font-size:.78rem;color:rgb(37 99 235);margin:0 0 .6rem">📋 Bu eğitimin katılımcıları ilgili ekip / kurul / temsilci üyelerinden <strong>otomatik</strong> geldi. Fazlasını aşağıdan işaretleyerek ya da "Ek Katılımcı Ekle" ile ekleyebilirsiniz. (Başlığı değiştirirseniz liste yeniden kurulur.)</p>
            @endif

            @if ($this->calisanlar->isNotEmpty())
                <div style="font-weight:600;font-size:.82rem;margin-bottom:.4rem">Firma Çalışanları</div>
                @if ($this->calisanFiltreSecenekleri || $this->gorevFiltreSecenekleri)
                    <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;margin-bottom:.5rem">
                        @if ($this->calisanFiltreSecenekleri)
                            <label style="font-size:.78rem">Şube / departman:</label>
                            <select wire:model.live="calisanFiltre" style="padding:.35rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem">
                                <option value="">Tümü</option>
                                @foreach ($this->calisanFiltreSecenekleri as $f)<option value="{{ $f }}">{{ $f }}</option>@endforeach
                            </select>
                        @endif
                        @if ($this->gorevFiltreSecenekleri)
                            <label style="font-size:.78rem">Görev:</label>
                            <select wire:model.live="gorevFiltre" style="padding:.35rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem">
                                <option value="">Tüm Görevler</option>
                                @foreach ($this->gorevFiltreSecenekleri as $g)<option value="{{ $g }}">{{ $g }}</option>@endforeach
                            </select>
                        @endif
                        @if ($calisanFiltre !== '' || $gorevFiltre !== '')
                            <x-filament::button size="xs" color="success" wire:click="filtredekileriSec">Yalnız bu listedekileri seç ({{ $this->gorunenCalisanlar->count() }})</x-filament::button>
                        @endif
                    </div>
                @endif
                <x-mehse.calisan-secici baslik="Eğitim Katılımcıları" yer-tutucu="Çalışan adı veya görev ara..." class="mb-4">
                    <x-slot:aksiyonlar>
                        <x-filament::button size="xs" color="gray" wire:click="tumCalisanlar(true)">Tümünü Seç</x-filament::button>
                        <x-filament::button size="xs" color="gray" wire:click="tumCalisanlar(false)">Tümünü Kaldır</x-filament::button>
                    </x-slot:aksiyonlar>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.35rem">
                        @foreach ($this->gorunenCalisanlar as $c)
                            @php $secili = in_array($c->id, $secilenCalisanIdler, true); @endphp
                            <button type="button" data-calisan-oge wire:click="calisanToggle({{ $c->id }})"
                                style="text-align:left;padding:.45rem .65rem;border-radius:.4rem;cursor:pointer;font-size:.8rem;
                                    border:1px solid {{ $secili ? $yesil : 'rgb(107 114 128 / .3)' }};
                                    background:{{ $secili ? 'rgb(16 185 129 / .08)' : 'transparent' }}">
                                {{ $secili ? '☑' : '☐' }} {{ $c->ad_soyad }}
                                @if ($grupGorevleri[$c->id] ?? $c->gorev) <span class="mehse-soluk-metin">— {{ $grupGorevleri[$c->id] ?? $c->gorev }}</span> @endif
                            </button>
                        @endforeach
                    </div>
                </x-mehse.calisan-secici>
            @else
                <p style="font-size:.82rem;color:rgb(107 114 128)">Bu firmaya kayıtlı çalışan bulunamadı.</p>
            @endif

            <div style="font-weight:600;font-size:.82rem;margin-bottom:.4rem">Ek Katılımcı Ekle</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr)) auto;gap:.5rem;align-items:end;margin-bottom:.5rem">
                <div>
                    <input type="text" wire:model="yeniAdSoyad" placeholder="Ad Soyad"
                        style="width:100%;padding:.45rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem">
                </div>
                <div>
                    <input type="text" wire:model="yeniTc" placeholder="T.C. Kimlik No"
                        style="width:100%;padding:.45rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem">
                </div>
                <div>
                    <input type="text" wire:model="yeniGorev" placeholder="Görevi"
                        style="width:100%;padding:.45rem .6rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem">
                </div>
                <x-filament::button size="sm" wire:click="manuelEkle">Ekle</x-filament::button>
            </div>

            @if ($manuelKatilimcilar)
                <table style="width:100%;border-collapse:collapse;font-size:.8rem;margin-bottom:.75rem">
                    <tr>
                        <th class="mehse-th">Ad Soyad</th>
                        <th class="mehse-th">T.C. No</th>
                        <th class="mehse-th">Görevi</th>
                        <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                    </tr>
                    @foreach ($manuelKatilimcilar as $i => $k)
                        <tr>
                            <td style="padding:.3rem .5rem">{{ $k['ad_soyad'] }}</td>
                            <td style="padding:.3rem .5rem">{{ $k['tc'] ?: '—' }}</td>
                            <td style="padding:.3rem .5rem">{{ $k['gorev'] ?: '—' }}</td>
                            <td style="padding:.3rem .5rem;text-align:right">
                                <button type="button" wire:click="manuelCikar({{ $i }})" class="mehse-sil-dugme">✕</button>
                            </td>
                        </tr>
                    @endforeach
                </table>

                <p style="font-size:.75rem;color:rgb(107 114 128);margin-bottom:1rem">
                    Firmada kayıtlı olmayan katılımcılar, form kaydedilince firma çalışan listesine otomatik eklenir.
                </p>
            @endif

            <div style="font-weight:600;font-size:.82rem;margin-bottom:.4rem">Excel ile Toplu Yükle</div>
            <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                <input type="file" wire:model="excelDosya" accept=".xlsx,.xls,.csv" style="font-size:.8rem">
                <x-filament::button size="sm" color="gray" wire:click="excelIceAktar">Excel Yükle</x-filament::button>
                <x-filament::button size="sm" color="gray" wire:click="excelSablonIndir">Şablon İndir</x-filament::button>
            </div>
            @if ($excelHatalar)
                <div style="margin-top:.5rem;font-size:.78rem;color:var(--mt-uyari, #b45309)">
                    @foreach ($excelHatalar as $h) <div>{{ $h }}</div> @endforeach
                </div>
            @endif
        </x-filament::section>

        {{-- 4. GEÇMİŞ KAYITLAR --}}
        @if ($this->gecmisKayitlar->isNotEmpty())
            <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                <x-slot name="heading">Geçmiş Eğitim Kayıtları</x-slot>
                <x-mehse.tablo-sar aranabilir arama-yer-tutucu="Eğitim belge no, konu veya tarih ara...">
                <table class="mehse-tablo">
                    <tr>
                        <th class="mehse-th">Belge No</th>
                        <th class="mehse-th">Başlık</th>
                        <th class="mehse-th">Tarih</th>
                        <th class="mehse-th">Katılımcı</th>
                        <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                    </tr>
                    @foreach ($this->gecmisKayitlar as $k)
                        <tr>
                            <td class="mehse-td">{{ $k->belge_no }}</td>
                            <td class="mehse-td">
                                {{ $k->basliklarEtiketi() }}
                                <span style="margin-left:.3rem;font-size:.7rem;font-weight:700;padding:.05rem .42rem;border-radius:9999px;background:{{ ($k->egitim_turu ?? 'ilk') === 'tekrar' ? 'rgb(37 99 235 / .12)' : 'rgb(16 185 129 / .12)' }};color:{{ ($k->egitim_turu ?? 'ilk') === 'tekrar' ? 'var(--mt-vurgu, #2563eb)' : $yesil }}">{{ ($k->egitim_turu ?? 'ilk') === 'tekrar' ? 'Yenileme' : 'İlk Defa' }}</span>
                                @if (filled($k->is_kolu))<br><span style="font-size:.75rem;color:rgb(15 118 110);font-weight:600">{{ $k->is_kolu }}</span>@endif
                                @if (($k->konu_secimleri['planli_kaynak'] ?? null) && collect($k->katilimcilar)->contains(fn ($x) => ($x['katildi'] ?? true) === false))<br><span style="font-size:.75rem;font-weight:700;padding:.05rem .45rem;border-radius:9999px;color:rgb(37 99 235);background:rgb(37 99 235 / .1)" title="Atama / üye değişikliğiyle otomatik planlandı; eğitim yapılınca Eğitim Yenileme Takibi > Yüz Yüze Kayıtlar > Katılım / Sonuç ile işaretleyin">Planlı — sonuç bekliyor</span>@endif
                            </td>
                            <td class="mehse-td">{{ $k->belge_tarihi?->format('d.m.Y') }}</td>
                            <td class="mehse-td">{{ $k->katilimciSayisi() }}</td>
                            <td style="padding:.35rem .5rem;text-align:right;white-space:nowrap">
                                <x-filament::button size="xs" color="primary" outlined wire:click="gecmisDuzenle({{ $k->id }})">Düzenle</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="gecmisPdf({{ $k->id }})">PDF</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="gecmisExcel({{ $k->id }})">Excel</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="gecmisWord({{ $k->id }})">Word</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="mountAction('gecmisSertifika', { id: {{ $k->id }} })">Sertifika</x-filament::button>
                                @if ($k->baslik_anahtari === 'genel')
                                    <x-filament::button size="xs" color="gray" wire:click="mountAction('gecmisYildizGrup', { id: {{ $k->id }} })">Yıldız Grup</x-filament::button>
                                @endif
                                <x-filament::button size="xs" color="danger" wire:click="gecmisSil({{ $k->id }})" wire:confirm="Bu eğitim katılım kaydı kalıcı olarak silinsin mi?">Sil</x-filament::button>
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

    <div style="{{ $kutu }};background:rgb(107 114 128 / .05);font-size:.78rem;color:rgb(107 114 128)">
        6331 Sayılı İş Sağlığı ve Güvenliği Kanunu Madde 17 uyarınca çalışanlara verilen eğitimler
        belgelendirilerek özlük dosyasında saklanmalıdır.
    </div>
</x-filament-panels::page>
