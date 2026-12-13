<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        Yapı İşlerinde İSG Yönetmeliği (m.5, m.7, m.8, Ek-1, Ek-2, Ek-3) kapsamındaki Sağlık ve Güvenlik Planını (SGP)
        firmaya kalıcı olarak kaydedin, revize edin ve resmî PDF veya düzenlenebilir Word (.docx) olarak indirin.
    </p>

    {{-- Firma & Kayıt Seçimi --}}
    <x-filament::section icon="heroicon-o-building-office-2" icon-color="primary">
        <x-slot name="heading">Firma & Kayıtlı SGP Planları</x-slot>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label class="mehse-etiket">Firma / İşyeri <span class="mehse-hata">*</span></label>
                <select wire:model.live="firmaId" class="mehse-girdi">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            @if ($this->firma)
                <div class="flex items-end gap-2 sm:col-span-2 flex-wrap">
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-plus" wire:click="yeniFormHazirla">Yeni SGP Planı</x-filament::button>
                    @unless ($arsivRevizyon)
                        <x-filament::button size="sm" color="primary" icon="heroicon-o-check" wire:click="kaydet(false)">Kaydet</x-filament::button>
                    @endunless
                    @if ($sgpId)
                        <x-filament::button size="sm" color="warning" icon="heroicon-o-arrow-path" wire:click="kaydet(true)">Yeni Revizyon Kaydet</x-filament::button>
                    @endif
                    <x-filament::button size="sm" color="success" icon="heroicon-o-document-arrow-down" wire:click="pdfIndir">PDF İndir</x-filament::button>
                    <x-filament::button size="sm" color="info" icon="heroicon-o-document-text" wire:click="wordIndir">Word (.docx) İndir</x-filament::button>
                </div>
            @endif
        </div>

        @if ($arsivRevizyon)
            <p class="mehse-uyari-not" style="margin-top:.75rem">Eski (arşiv) revizyon görüntüleniyor. PDF/Word saklandığı hâliyle indirilir; değişiklik yapacaksanız "Yeni Revizyon Kaydet" kullanın.</p>
        @endif

        @if ($this->kayitlar->isNotEmpty())
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($this->kayitlar as $k)
                    <div style="display:inline-flex;align-items:center;gap:.4rem;padding:.3rem .65rem;border-radius:9999px;font-size:.78rem;border:1px solid {{ $sgpId === $k->id ? 'var(--mt-vurgu, #2563eb)' : 'var(--mt-kenar-koyu, #cbd5e1)' }};background:{{ $sgpId === $k->id ? 'rgb(37 99 235 / .1)' : '#fff' }}">
                        <button type="button" wire:click="kayitYukle({{ $k->id }})" style="background:none;border:none;cursor:pointer;font-weight:{{ $sgpId === $k->id ? '700' : '500' }}">
                            {{ $k->dokuman_no }} · Rev.{{ $k->revizyon_no }}{{ $k->arsivMi() ? ' (arşiv)' : '' }} — {{ \Illuminate\Support\Str::limit($k->proje_adi, 32) }}
                        </button>
                        <button type="button" wire:click="kayitSil({{ $k->id }})" wire:confirm="Bu SGP kaydı silinsin mi?" style="color:var(--mt-tehlike, #dc2626);background:none;border:none;cursor:pointer">✕</button>
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>

    @if ($this->firma)
        {{-- 1. Proje & Şantiye Künyesi --}}
        <x-filament::section icon="heroicon-o-document-text">
            <x-slot name="heading">1. Proje / Şantiye Künyesi ve Ek-3 Bildirim Hesabı</x-slot>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div><label class="mehse-etiket">Doküman No</label><input type="text" wire:model="dokumanNo" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Revizyon</label><input type="text" wire:model="revizyonNo" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Hazırlama Tarihi</label><input type="date" wire:model="hazirlamaTarihi" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Proje Başlama Tarihi</label><input type="date" wire:model="projeBaslamaTarihi" class="mehse-girdi"></div>
                <div class="sm:col-span-2"><label class="mehse-etiket">Proje / Şantiye Adı</label><input type="text" wire:model="projeAdi" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">İşin Sahibi</label><input type="text" wire:model="isinSahibi" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Yapı Denetim Firması</label><input type="text" wire:model="yapiDenetimFirmasi" class="mehse-girdi"></div>
                <div class="sm:col-span-2"><label class="mehse-etiket">Yapı Açık Adresi</label><input type="text" wire:model="yapiAcikAdresi" class="mehse-girdi"></div>
                <div class="sm:col-span-2"><label class="mehse-etiket">Tebligat Adresi</label><input type="text" wire:model="tebligatAdresi" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Tahmini Bitiş Tarihi</label><input type="date" wire:model="projeBitisTarihi" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Tahmini Süre (İş Günü)</label><input type="number" min="1" wire:model.live.debounce.400ms="tahminiSureGun" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Azami Çalışan</label><input type="number" min="1" wire:model.live.debounce.400ms="azamiCalisan" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Toplam Yevmiye</label><input type="number" min="1" wire:model.live.debounce.400ms="toplamYevmiye" class="mehse-girdi"></div>
                <div class="sm:col-span-2 lg:col-span-4"><label class="mehse-etiket">Proje Tanımı</label><textarea wire:model="projeTanimi" rows="2" class="mehse-girdi"></textarea></div>
            </div>

            <div style="margin-top:.75rem;padding:.6rem .85rem;border-radius:.6rem;font-size:.82rem;border:1px solid {{ $this->ek3ZorunluMu ? 'rgb(220 38 38 / .45)' : 'rgb(2 132 199 / .4)' }};background:{{ $this->ek3ZorunluMu ? 'rgb(220 38 38 / .07)' : 'rgb(2 132 199 / .07)' }};color:{{ $this->ek3ZorunluMu ? 'var(--mt-tehlike-koyu, #991b1b)' : 'var(--mt-vurgu-koyu, #075985)' }}">
                @if ($this->ek3ZorunluMu)
                    <strong>⚠ EK-3 YAPI İŞLERİ BİLDİRİMİ ZORUNLU (Yönetmelik m.8):</strong> 30 iş günü &gt; 20 çalışan veya 500 yevmiye üstü olduğundan işe başlamadan önce Çalışma ve İş Kurumu İl Müdürlüğüne Ek-3 bildirimi yapılmalıdır.
                @else
                    <strong>ℹ Standart / İhtiyari SGP:</strong> Ek-3 eşiği altında olsa da birden fazla işveren/ekip çalışan şantiyelerde SGP uygulanır.
                @endif
            </div>
        </x-filament::section>

        {{-- 2. Proje Sorumlusu, Koordinatörler, Ana Yüklenici & Temsilci --}}
        <x-filament::section icon="heroicon-o-users" collapsible>
            <x-slot name="heading">2. Proje Sorumlusu, Sağlık & Güvenlik Koordinatörleri, Ana Yüklenici ve Çalışan Temsilcisi</x-slot>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div><label class="mehse-etiket">Proje Sorumlusu / Müdürü</label><input type="text" wire:model="projeSorumlusuAdi" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Proje Sorumlusu T.C.</label><input type="text" wire:model="projeSorumlusuTc" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Meslek / Unvan</label><input type="text" wire:model="projeSorumlusuMeslek" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">GSM</label><input type="text" wire:model="projeSorumlusuGsm" class="mehse-girdi"></div>

                <div><label class="mehse-etiket">Hazırlık Koordinatörü</label><input type="text" wire:model="hazirlikKoordinatoruAdi" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Hazırlık Koord. T.C.</label><input type="text" wire:model="hazirlikKoordinatoruTc" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Meslek</label><input type="text" wire:model="hazirlikKoordinatoruMeslek" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">GSM</label><input type="text" wire:model="hazirlikKoordinatoruGsm" class="mehse-girdi"></div>

                <div><label class="mehse-etiket">Uygulama Koordinatörü</label><input type="text" wire:model="uygulamaKoordinatoruAdi" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Uygulama Koord. T.C.</label><input type="text" wire:model="uygulamaKoordinatoruTc" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Meslek</label><input type="text" wire:model="uygulamaKoordinatoruMeslek" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">GSM</label><input type="text" wire:model="uygulamaKoordinatoruGsm" class="mehse-girdi"></div>

                <div><label class="mehse-etiket">Çalışan Temsilcisi</label><input type="text" wire:model="calisanTemsilcisiAdi" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Temsilci T.C.</label><input type="text" wire:model="calisanTemsilcisiTc" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Görevi</label><input type="text" wire:model="calisanTemsilcisiGorevi" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">GSM</label><input type="text" wire:model="calisanTemsilcisiGsm" class="mehse-girdi"></div>

                <div class="sm:col-span-2"><label class="mehse-etiket">Ana Yüklenici Unvanı</label><input type="text" wire:model="anaYukleniciUnvani" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Ana Yüklenici Yetkili</label><input type="text" wire:model="anaYukleniciIsveren" class="mehse-girdi"></div>
                <div><label class="mehse-etiket">Ana Yüklenici SGK No</label><input type="text" wire:model="anaYukleniciSgkNo" class="mehse-girdi"></div>
            </div>
        </x-filament::section>

        {{-- 3. Alt İşverenler & Kendi Nam ve Hesabına Çalışanlar --}}
        <x-filament::section icon="heroicon-o-briefcase" collapsible>
            <x-slot name="heading">3. Alt İşverenler ({{ count($altIsverenler) }}) ve Kendi Nam ve Hesabına Çalışanlar ({{ count($kendiNaminaCalisanlar) }})</x-slot>

            <div class="mb-2 text-sm font-semibold">Alt İşverenler (Taşeronlar)</div>
            @if ($altIsverenler)
                <div class="mb-3 overflow-x-auto">
                    <table class="w-full text-xs">
                        <thead><tr style="color:var(--text-secondary)">
                            <th class="px-2 py-1 text-left">Unvan / SGK</th>
                            <th class="px-2 py-1 text-left">Yapılan İş</th>
                            <th class="px-2 py-1 text-left">Başlama – Bitiş</th>
                            <th class="px-2 py-1 text-left">İGU / İYH</th>
                            <th></th>
                        </tr></thead>
                        <tbody>
                        @foreach ($altIsverenler as $ai => $a)
                            <tr style="border-top:1px solid var(--border-light)">
                                <td class="px-2 py-1 font-semibold">{{ $a['unvan'] ?? '—' }} @if (! empty($a['sgk_no']))<span style="color:var(--mt-metin-soluk, #64748b)">({{ $a['sgk_no'] }})</span>@endif</td>
                                <td class="px-2 py-1">{{ $a['is_detayi'] ?? '—' }}</td>
                                <td class="px-2 py-1">{{ collect([$a['baslama'] ?? null, $a['bitis'] ?? null])->filter()->implode(' – ') ?: '—' }}</td>
                                <td class="px-2 py-1">İGU: {{ $a['igu'] ?? '—' }} / İH: {{ $a['iyh'] ?? '—' }}</td>
                                <td class="px-2 py-1"><button type="button" wire:click="altIsverenSil({{ $ai }})" class="mehse-sil-dugme">✕</button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="mb-4 grid gap-2 sm:grid-cols-4 lg:grid-cols-7">
                <input type="text" wire:model="yeniAltUnvan" placeholder="Alt işveren unvanı" class="mehse-girdi-kompakt">
                <input type="text" wire:model="yeniAltSgk" placeholder="SGK No" class="mehse-girdi-kompakt">
                <input type="text" wire:model="yeniAltIs" placeholder="İş detayı" class="mehse-girdi-kompakt">
                <input type="date" wire:model="yeniAltBaslama" title="Başlama" class="mehse-girdi-kompakt">
                <input type="date" wire:model="yeniAltBitis" title="Bitiş" class="mehse-girdi-kompakt">
                <input type="text" wire:model="yeniAltIgu" placeholder="Alt İGU / İH" class="mehse-girdi-kompakt">
                <x-filament::button size="xs" wire:click="altIsverenEkle">+ Alt İşveren Ekle</x-filament::button>
            </div>

            <div class="mb-2 text-sm font-semibold">Kendi Nam ve Hesabına Çalışanlar (Yönetmelik m.5)</div>
            @if ($kendiNaminaCalisanlar)
                <div class="mb-3 overflow-x-auto">
                    <table class="w-full text-xs">
                        <tbody>
                        @foreach ($kendiNaminaCalisanlar as $ki => $k)
                            <tr style="border-top:1px solid var(--border-light)">
                                <td class="px-2 py-1 font-semibold">{{ $k['ad_soyad'] ?? '—' }} ({{ $k['tc'] ?? '—' }})</td>
                                <td class="px-2 py-1">{{ $k['gsm'] ?? '—' }}</td>
                                <td class="px-2 py-1">{{ $k['is_detayi'] ?? '—' }}</td>
                                <td class="px-2 py-1">{{ collect([$k['baslama'] ?? null, $k['bitis'] ?? null])->filter()->implode(' – ') ?: '—' }}</td>
                                <td class="px-2 py-1"><button type="button" wire:click="kendiNaminaSil({{ $ki }})" class="mehse-sil-dugme">✕</button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="grid gap-2 sm:grid-cols-3 lg:grid-cols-6">
                <input type="text" wire:model="yeniKendiAd" placeholder="Ad Soyad" class="mehse-girdi-kompakt">
                <input type="text" wire:model="yeniKendiTc" placeholder="T.C. No" class="mehse-girdi-kompakt">
                <input type="text" wire:model="yeniKendiGsm" placeholder="GSM" class="mehse-girdi-kompakt">
                <input type="text" wire:model="yeniKendiIs" placeholder="Yapılan iş" class="mehse-girdi-kompakt">
                <input type="date" wire:model="yeniKendiBaslama" title="Başlama" class="mehse-girdi-kompakt">
                <x-filament::button size="xs" color="gray" wire:click="kendiNaminaEkle">+ Ekle</x-filament::button>
            </div>
        </x-filament::section>

        {{-- 4. Yapı İş Fazları & Özel Kurallar --}}
        <x-filament::section icon="heroicon-o-shield-check">
            <x-slot name="heading">4. Kapsamdaki Yapı İş Fazları (Ek-2 Özel Riskler) ve Özel Kurallar</x-slot>
            <div class="mb-3 flex flex-wrap gap-2">
                @foreach ($this->fazSecenekleri as $fKod => $fAd)
                    @php $aktif = in_array($fKod, $fazlar, true); @endphp
                    <button type="button" wire:click="fazToggle('{{ $fKod }}')"
                        style="padding:.35rem .7rem;border-radius:9999px;cursor:pointer;font-size:.78rem;font-weight:{{ $aktif ? '700' : '500' }};border:1px solid {{ $aktif ? 'var(--mt-basari-koyu, #047857)' : 'var(--mt-kenar-koyu, #cbd5e1)' }};background:{{ $aktif ? 'rgb(16 185 129 / .14)' : '#fff' }};color:{{ $aktif ? 'var(--mt-basari-koyu, #065f46)' : 'var(--mt-metin-koyu, #334155)' }}">
                        {{ $aktif ? '✓ ' : '+ ' }}{{ $fAd }}
                    </button>
                @endforeach
            </div>
            <div>
                <label class="mehse-etiket">Projeye / Şantiyeye Özel Ek Kurallar</label>
                <textarea wire:model="ozelKurallar" rows="3" placeholder="Örn: Boşluk kapakları izinsiz sökülemez, gece çalışma izni, kule vinç rüzgâr sınırı..." class="mehse-girdi"></textarea>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
