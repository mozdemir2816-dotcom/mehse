@php
    $inp = 'margin-top:.3rem;width:100%;padding:.55rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent';
    $lbl = 'font-weight:600;font-size:.82rem';
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:.7rem 1rem';
    $th = 'text-align:left;padding:.4rem .5rem;border-bottom:1px solid rgb(107 114 128 / .3);font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;color:rgb(107 114 128)';
    $td = 'padding:.45rem .5rem;border-bottom:1px solid rgb(107 114 128 / .12);vertical-align:top';
    $hata = fn (string $alan) => $errors->first($alan);
    $skor = $olasilik * $siddet;
    $otoOncelik = \App\Models\SahaBulgusu::skordanOncelik($skor);
    $gecerliOncelik = $oncelik ?: $otoOncelik;
@endphp

<x-filament-panels::page>
    {{-- ÇEVRİMDIŞI (OFFLINE) BAĞLANTI & TASLAK KUYRUĞU ÇUBUĞU (IndexedDB: mehse_offline_dof) --}}
    <div id="mehse-offline-saha"
        wire:ignore
        data-sync-url="{{ route('mehse.saha-bulgulari.offline-kaydet') }}"
        data-csrf="{{ csrf_token() }}"
        style="display:flex;flex-direction:column;gap:.55rem;padding:.65rem .9rem;border:1px solid #E2E8F0;border-radius:.75rem;background:#FFFFFF">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:.65rem;flex-wrap:wrap">
            <div style="display:inline-flex;align-items:center;gap:.5rem;font-size:.82rem;font-weight:600;color:#0F172A">
                <span data-offline-nokta style="width:.6rem;height:.6rem;border-radius:9999px;background:#059669;display:inline-block;flex-shrink:0"></span>
                <span data-offline-metin>Çevrimiçi</span>
            </div>
            <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                <button type="button" data-offline-taslak-btn hidden
                    style="border:0;border-radius:.55rem;padding:.4rem .8rem;font-size:.78rem;font-weight:700;background:#334155;color:#FFFFFF;cursor:pointer">
                    Çevrimdışı Taslak Kaydet
                </button>
                <button type="button" data-offline-gonder-btn hidden
                    style="border:0;border-radius:.55rem;padding:.4rem .85rem;font-size:.78rem;font-weight:700;background:#EA580C;color:#FFFFFF;cursor:pointer">
                    Bekleyen Taslakları Gönder
                </button>
                <button type="button" data-offline-liste-btn hidden
                    style="border:1px solid #CBD5E1;border-radius:.55rem;padding:.38rem .7rem;font-size:.76rem;font-weight:600;background:#F8FAFC;color:#334155;cursor:pointer">
                    Taslaklar (0)
                </button>
            </div>
        </div>
        <div data-offline-mesaj style="display:none;font-size:.78rem;font-weight:600;padding:.45rem .65rem;border:1px solid #CBD5E1;border-radius:.5rem"></div>
        <div data-offline-liste hidden style="display:flex;flex-direction:column;gap:.4rem"></div>
    </div>

    <p class="mehse-bolum-aciklama">
        Sahada gördüğünüz her uygunsuzluk burada <strong>bir kez</strong> kaydedilir: elle, fotoğraftan ya da kısa açıklamadan AI ile,
        veya başka bir yapay zekaya hazırlattığınız Word/Excel dosyasından ("Word/Excel'den Aktar"). DÖF raporu için listeden bulguları
        seçip "Seçilenleri DÖF'e Aktar"ı kullanın. Kapsamlı kontrol listesi için
        <a href="{{ \App\Filament\Pages\SahaDenetimi::getUrl() }}" style="color:rgb(37 99 235);text-decoration:underline">Saha Denetimi</a>.
    </p>

    @php $o = $this->ozet; @endphp
    {{-- KPI çubuğu: Toplam · Açık (kritik / termini geçen rozetleriyle) · Kapatılan · Başarı oranı --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:.6rem">
        <div style="{{ $kutu }};border-radius:1rem">
            <div style="font-size:1.4rem;font-weight:800">{{ $o['toplam'] }}</div>
            <div class="mehse-soluk">Toplam bulgu</div>
        </div>
        <div style="{{ $kutu }};border-radius:1rem">
            <div style="font-size:1.4rem;font-weight:800;color:{{ $o['acik'] > 0 ? 'var(--mt-uyari, #b45309)' : 'inherit' }}">{{ $o['acik'] }}</div>
            <div class="mehse-soluk">Açık</div>
            @if ($o['kritik'] > 0 || $o['gecikmis'] > 0)
                <div style="display:flex;gap:.3rem;flex-wrap:wrap;margin-top:.3rem">
                    @if ($o['kritik'] > 0)<span style="font-size:.75rem;font-weight:700;padding:.05rem .5rem;border-radius:9999px;background:rgb(220 38 38 / .12);color:var(--mt-tehlike-koyu, #b91c1c)">{{ $o['kritik'] }} kritik</span>@endif
                    @if ($o['gecikmis'] > 0)<span style="font-size:.75rem;font-weight:700;padding:.05rem .5rem;border-radius:9999px;background:rgb(220 38 38 / .12);color:var(--mt-tehlike-koyu, #b91c1c)">{{ $o['gecikmis'] }} termini geçen</span>@endif
                </div>
            @endif
        </div>
        <div style="{{ $kutu }};border-radius:1rem">
            <div style="font-size:1.4rem;font-weight:800;color:{{ $o['kapandi'] > 0 ? 'var(--mt-basari, #15803d)' : 'inherit' }}">{{ $o['kapandi'] }}</div>
            <div class="mehse-soluk">Kapatılan</div>
        </div>
        <div style="{{ $kutu }};border-radius:1rem">
            <div style="font-size:1.4rem;font-weight:800;color:{{ $o['basari'] >= 75 ? 'var(--mt-basari, #15803d)' : ($o['basari'] >= 40 ? 'var(--mt-uyari, #b45309)' : 'var(--mt-tehlike-koyu, #b91c1c)') }}">%{{ $o['basari'] }}</div>
            <div class="mehse-soluk">Başarı oranı</div>
            <div style="height:5px;border-radius:9999px;background:rgb(107 114 128 / .2);margin-top:.3rem;overflow:hidden"><div style="height:100%;width:{{ max($o['basari'], 1) }}%;background:var(--mt-basari, #15803d)"></div></div>
        </div>
    </div>

    {{-- TEK DOKUNUŞLA AI BULGU GİRİŞİ: fotoğraf (sol) + hızlı not (sağ) + tek AI düğmesi --}}
    <x-filament::section icon="heroicon-o-sparkles" icon-color="primary">
        <x-slot name="heading">Tek Dokunuşla AI Bulgu Girişi</x-slot>
        <x-slot name="description">Fotoğraf çekin ya da gördüğünüzü yazın; yapay zekâ tehlikeyi, olasılık/şiddet skorunu ve yasal dayanağı forma yazar. Kaydetmeden önce kontrol edin.</x-slot>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:1rem;align-items:start">
            <div>
                <label style="{{ $lbl }}">Fotoğraf ({{ count($kaydedilenFotolar) + count($yeniFotograflar) }}/{{ config('isg.saha_bulgu.max_foto') }})</label>
                <label style="position:relative;display:flex;align-items:center;justify-content:center;flex-direction:column;gap:.25rem;min-height:7.5rem;margin-top:.3rem;border:2px dashed rgb(107 114 128 / .45);border-radius:1rem;cursor:pointer;text-align:center;padding:.8rem;font-size:.85rem;color:rgb(107 114 128)">
                    <input type="file" data-offline-foto wire:model="yeniFotograflar" multiple accept="image/*" aria-label="Fotoğraf yükle"
                        style="position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer">
                    <span style="font-size:1.6rem">📷</span>
                    <span><strong>Fotoğraf çek veya sürükle-bırak</strong></span>
                    <span style="font-size:.75rem">En fazla {{ config('isg.saha_bulgu.max_foto') }} fotoğraf</span>
                </label>
                <div wire:loading wire:target="yeniFotograflar" style="font-size:.78rem;color:rgb(107 114 128)">Yükleniyor…</div>
                @if ($hata('yeniFotograflar.*'))<div style="color:var(--mt-tehlike-koyu, #b91c1c);font-size:.75rem">{{ $hata('yeniFotograflar.*') }}</div>@endif

                <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.6rem">
                    @php $isaretDugme = 'position:absolute;left:0;right:0;bottom:0;background:rgb(0 0 0 / .6);color:#fff;border:none;border-radius:0 0 .4rem .4rem;font-size:.75rem;padding:.15rem 0;cursor:pointer'; @endphp
                    @foreach ($kaydedilenFotolar as $i => $yol)
                        @php $fotoUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($yol); @endphp
                        <div style="position:relative">
                            <img alt="Bulgu fotoğrafı" src="{{ $fotoUrl }}" style="width:80px;height:80px;object-fit:cover;border-radius:.4rem">
                            <button type="button" x-data x-on:click="$dispatch('foto-isaretle', { src: @js($fotoUrl), tur: 'kayitli', index: {{ $i }} })" style="{{ $isaretDugme }}">✎ İşaretle</button>
                        </div>
                    @endforeach
                    @foreach ($yeniFotograflar as $i => $f)
                        @php $fotoUrl = $f->temporaryUrl(); @endphp
                        <div style="position:relative">
                            <img alt="Bulgu fotoğrafı" src="{{ $fotoUrl }}" style="width:80px;height:80px;object-fit:cover;border-radius:.4rem">
                            <button type="button" wire:click="fotoSil({{ $i }})" aria-label="Fotoğrafı kaldır" style="position:absolute;top:-6px;right:-6px;background:var(--mt-tehlike-parlak, #ef4444);color:#fff;border:none;border-radius:50%;width:20px;height:20px;font-size:.75rem;cursor:pointer">✕</button>
                            <button type="button" x-data x-on:click="$dispatch('foto-isaretle', { src: @js($fotoUrl), tur: 'yeni', index: {{ $i }} })" style="{{ $isaretDugme }}">✎ İşaretle</button>
                        </div>
                    @endforeach
                </div>
            </div>

            <div>
                <label style="{{ $lbl }}" for="hizli-not">Hızlı not</label>
                <textarea id="hizli-not" data-offline-alan="not" wire:model="aciklamaMetni" rows="4" placeholder="Örn. 3. kat döşeme kenarında korkuluk yok, işçiler kenarda çalışıyor" style="{{ $inp }}"></textarea>

                <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.6rem">
                    <button type="button" wire:click="aiDofAnalizEt" wire:loading.attr="disabled" wire:target="aiDofAnalizEt"
                        style="flex:1;min-width:190px;min-height:3rem;padding:.55rem 1rem;border:0;border-radius:.6rem;background:#EA580C;color:#FFFFFF;font-weight:700;font-size:.86rem;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:.45rem">
                        <span wire:loading.remove wire:target="aiDofAnalizEt">✨ AI ile Analiz Et (Doldur)</span>
                        <span wire:loading wire:target="aiDofAnalizEt">AI analiz ediyor…</span>
                    </button>
                    <x-filament::button color="gray" outlined icon="heroicon-o-sparkles" wire:click="aiDegerlendir" wire:loading.attr="disabled" wire:target="aiDegerlendir,aiIleDoldur,aciklamadanDoldur"
                        style="min-height:3rem">
                        <span wire:loading.remove wire:target="aiDegerlendir,aiIleDoldur,aciklamadanDoldur">Çoklu Tespit</span>
                        <span wire:loading wire:target="aiDegerlendir,aiIleDoldur,aciklamadanDoldur">Değerlendiriliyor…</span>
                    </x-filament::button>
                </div>
                @if ($aiDofOneri)
                    @php $fk = $aiDofOneri['fine_kinney']; @endphp
                    <div style="margin-top:.65rem;padding:.65rem .8rem;border-radius:.65rem;border:1px solid #FDBA74;background:#FFF7ED;font-size:.78rem;color:#0F172A">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;font-weight:700">
                            <span>{{ $aiDofOneri['ai_aktif'] ? 'AI Yapılandırılmış Öneri' : 'Kural Tabanlı Öneri (AI Pasif)' }}</span>
                            <span style="padding:.12rem .5rem;border-radius:9999px;background:#EA580C;color:#FFFFFF;font-size:.72rem">
                                Fine-Kinney: {{ $fk['olasilik'] }}×{{ $fk['frekans'] }}×{{ $fk['siddet'] }} = {{ $fk['skor'] }} ({{ $fk['risk_sinifi'] }})
                            </span>
                        </div>
                        <div style="margin-top:.3rem;color:#334155">
                            <strong>Mevzuat:</strong> {{ $aiDofOneri['mevzuat_dayanagi'] }} · <strong>Önerilen Termin:</strong> {{ $aiDofOneri['onerilen_termin_gun'] }} gün
                        </div>
                        @if (! empty($aiDofOneri['uyari']))
                            <div style="margin-top:.25rem;color:#9A3412">{{ $aiDofOneri['uyari'] }}</div>
                        @endif
                        <div style="margin-top:.25rem;color:#64748B">Öneri henüz kaydedilmedi — aşağıdaki alanları kontrol edip <strong>Bulguyu Kaydet</strong> ile onaylayın.</div>
                    </div>
                @endif
                @if ($kaynak === 'ai')<div style="font-size:.78rem;color:rgb(37 99 235);margin-top:.4rem">AI taslağı yazıldı — aşağıdaki özet kartını kontrol edin; gerekirse "Ayrıntıları düzenle" ile açıp kaydedin.</div>@endif
                @if ($aiEkTespitler)
                    <x-filament::button color="warning" icon="heroicon-o-plus" wire:click="kalanTespitleriEkle" style="margin-top:.5rem">Kalan {{ count($aiEkTespitler) }} tespiti de ekle</x-filament::button>
                @endif
            </div>
        </div>
    </x-filament::section>

    {{-- BULGU (02.11.2026 sadeleştirme): zorunlu iki alan + kompakt özet; ayrıntılar varsayılan kapalı --}}
    <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
        <x-slot name="heading">Bulgu</x-slot>
        <div style="display:grid;grid-template-columns:minmax(220px,1fr) minmax(0,2fr);gap:1rem;align-items:start">
            <div>
                <label style="{{ $lbl }}">İşyeri *</label>
                <select data-offline-alan="firma_id" wire:model.live="firmaId" style="{{ $inp }}">
                    <option value="">İşyeri seçin</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
                @if ($hata('firmaId'))<div style="color:var(--mt-tehlike-koyu, #b91c1c);font-size:.75rem">{{ $hata('firmaId') }}</div>@endif
            </div>
            <div>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:.4rem">
                    <label style="{{ $lbl }}">Uygunsuzluk / risk tanımı *</label>
                    @include('filament.pages.partials.sesle-yaz', ['hedefModel' => 'uygunsuzluk'])
                </div>
                <textarea data-offline-alan="uygunsuzluk" wire:model="uygunsuzluk" rows="3" placeholder="Ne gördünüz, hangi çalışanı veya süreci etkiliyor?" style="{{ $inp }}"></textarea>
                @if ($hata('uygunsuzluk'))<div style="color:var(--mt-tehlike-koyu, #b91c1c);font-size:.75rem">{{ $hata('uygunsuzluk') }}</div>@endif
            </div>
        </div>

        {{-- Özet kartı: AI / elle doldurulan ayrıntıların tek satırlık görünümü --}}
        @php
            $ozetParca = array_filter([
                $bolum ? '📍 '.$bolum.($gozlemKonumu ? ' · '.$gozlemKonumu : '') : ($gozlemKonumu ? '📍 '.$gozlemKonumu : null),
                $kategori ? '⚠ '.$kategori : null,
                $tehlike ? 'Tehlike: '.\Illuminate\Support\Str::limit($tehlike, 50) : null,
                $yasalGerekce ? '§ '.\Illuminate\Support\Str::limit($yasalGerekce, 60) : null,
                $sorumlu || $termin ? '👤 '.($sorumlu ?: '—').($termin ? ' · '.\Illuminate\Support\Carbon::parse($termin)->format('d.m.Y') : '') : null,
            ]);
        @endphp
        <div x-data="{ acik: false }" style="margin-top:.9rem">
            <div style="display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;padding:.55rem .8rem;border-radius:.6rem;border:1px solid rgb(107 114 128 / .25);background:rgb(107 114 128 / .04)">
                <span style="display:inline-flex;flex-direction:column;align-items:center;justify-content:center;min-width:3.2rem;padding:.2rem .5rem;border-radius:.5rem;color:#fff;background:{{ \App\Models\SahaBulgusu::ONCELIK_RENK[$gecerliOncelik] }}">
                    <strong style="font-size:1.05rem;line-height:1">{{ $skor }}</strong><span style="font-size:.68rem">{{ \App\Models\SahaBulgusu::ONCELIKLER[$gecerliOncelik] }}</span>
                </span>
                <div style="flex:1;min-width:0;display:flex;flex-wrap:wrap;gap:.3rem .8rem;font-size:.8rem;color:rgb(71 85 105)">
                    @forelse ($ozetParca as $p)<span>{{ $p }}</span>@empty<span class="mehse-soluk-metin">Bölüm, kategori, dayanak, aksiyon henüz girilmedi — AI ile doldurun ya da ayrıntıları açın.</span>@endforelse
                </div>
                <x-filament::button size="sm" color="gray" outlined x-on:click="acik = ! acik">
                    <span x-text="acik ? 'Ayrıntıları gizle ▴' : 'Ayrıntıları düzenle ▾'">Ayrıntıları düzenle ▾</span>
                </x-filament::button>
            </div>

            <div x-show="acik" x-cloak style="margin-top:1rem;display:flex;flex-direction:column;gap:1rem">
                <div style="font-weight:700;font-size:.85rem">Yer</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem">
            <div>
                <label style="{{ $lbl }}">Bölüm / saha alanı</label>
                <input type="text" data-offline-alan="bolum" wire:model="bolum" list="bolum-onerileri" placeholder="Örn. Pres hattı" style="{{ $inp }}">
                <datalist id="bolum-onerileri">
                    @foreach ($this->bolumOnerileri as $b)<option value="{{ $b }}">@endforeach
                </datalist>
            </div>
            <div>
                <label style="{{ $lbl }}">Gözlem konumu</label>
                <input type="text" data-offline-alan="gozlem_konumu" wire:model="gozlemKonumu" placeholder="Örn. Üretim alanı, pres önü" style="{{ $inp }}">
            </div>
                </div>
        <div x-data="{ hata: '' }" style="margin-top:.75rem;display:flex;gap:.75rem;align-items:center;flex-wrap:wrap;font-size:.8rem">
            <x-filament::button size="sm" color="gray" icon="heroicon-o-map-pin"
                x-on:click="hata = ''; if (! navigator.geolocation) { hata = 'Tarayıcı konum desteklemiyor.'; return; }
                    navigator.geolocation.getCurrentPosition(p => $wire.konumAyarla(p.coords.latitude, p.coords.longitude), e => hata = 'Konum alınamadı: ' + e.message, { enableHighAccuracy: true, timeout: 15000 })">
                Konum al
            </x-filament::button>
            @if ($enlem !== null)
                <span>📍 {{ $enlem }}, {{ $boylam }}</span>
            @else
                <span class="mehse-soluk-metin">Konum isteğe bağlıdır.</span>
            @endif
            <span x-show="hata" x-text="hata" class="mehse-hata"></span>
        </div>

                <div style="font-weight:700;font-size:.85rem;margin-top:.4rem">Tehlike ve risk</div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:1rem">
            <div>
                <label style="{{ $lbl }}">Tehlike kategorisi</label>
                <select wire:model="kategori" style="{{ $inp }}">
                    <option value="">Kategori seçin</option>
                    @foreach (config('isg.saha_tehlike_kategorileri') as $i => $k)
                        <option value="{{ $k }}">{{ $i + 1 }}. {{ $k }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="{{ $lbl }}">Tehlike</label>
                <input type="text" wire:model="tehlike" placeholder="Örn. Korkuluksuz platform kenarı" style="{{ $inp }}">
            </div>
        </div>
        <div style="margin-top:1rem">
            <label style="{{ $lbl }}">Mevcut önlemler</label>
            <textarea wire:model="mevcutOnlemler" rows="2" placeholder="Varsa mevcut kontrol / bariyer" style="{{ $inp }}"></textarea>
        </div>
        <div style="margin-top:1rem">
            <label style="{{ $lbl }}">Yasal gerekçe / dayanak</label>
            <input type="text" wire:model="yasalGerekce" placeholder="Örn. Yapı İşlerinde İSG Yönetmeliği Ek-4 / TS EN 13374" style="{{ $inp }}">
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:1rem;align-items:end;margin-top:1rem">
            <div>
                <label style="{{ $lbl }}">Olasılık</label>
                <select data-offline-alan="olasilik" wire:model.live="olasilik" style="{{ $inp }}">
                    @foreach (config('isg.saha_bulgu.olasilik') as $d => $ad)<option value="{{ $d }}">{{ $d }} · {{ $ad }}</option>@endforeach
                </select>
            </div>
            <div>
                <label style="{{ $lbl }}">Şiddet</label>
                <select data-offline-alan="siddet" wire:model.live="siddet" style="{{ $inp }}">
                    @foreach (config('isg.saha_bulgu.siddet') as $d => $ad)<option value="{{ $d }}">{{ $d }} · {{ $ad }}</option>@endforeach
                </select>
            </div>
            <div>
                <label style="{{ $lbl }}">Öncelik</label>
                <select data-offline-alan="oncelik" wire:model.live="oncelik" style="{{ $inp }}">
                    <option value="">Otomatik ({{ \App\Models\SahaBulgusu::ONCELIKLER[$otoOncelik] }})</option>
                    @foreach (\App\Models\SahaBulgusu::ONCELIKLER as $k => $ad)<option value="{{ $k }}">{{ $ad }}</option>@endforeach
                </select>
            </div>
            <div style="text-align:center;padding:.35rem .8rem;border-radius:.6rem;color:#fff;background:{{ \App\Models\SahaBulgusu::ONCELIK_RENK[$gecerliOncelik] }}">
                <div style="font-size:1.4rem;font-weight:800;line-height:1">{{ $skor }}</div>
                <div style="font-size:.75rem">{{ \App\Models\SahaBulgusu::ONCELIKLER[$gecerliOncelik] }}</div>
            </div>
        </div>

                <div style="font-weight:700;font-size:.85rem;margin-top:.4rem">Düzeltici faaliyet</div>
                <div>
        <label style="{{ $lbl }}">Aksiyon açıklaması</label>
        <textarea data-offline-alan="aksiyon" wire:model="aksiyon" rows="2" placeholder="Kapatmak için yapılması gereken iş" style="{{ $inp }}"></textarea>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem;margin-top:1rem">
            <div>
                <label style="{{ $lbl }}">Kontrol Hiyerarşisi (ISO 45001)</label>
                <select wire:model="kontrolHiyerarsisi" style="{{ $inp }}">
                    <option value="">Seçiniz (Eliminasyon → KKD)</option>
                    @foreach (\App\Models\SahaBulgusu::KONTROL_HIYERARSISI as $k => $ad)<option value="{{ $k }}">{{ $ad }}</option>@endforeach
                </select>
            </div>
            <div><label style="{{ $lbl }}">Sorumlu kişi</label><input type="text" data-offline-alan="sorumlu" wire:model="sorumlu" style="{{ $inp }}"></div>
            <div><label style="{{ $lbl }}">Termin</label><input type="date" data-offline-alan="termin" wire:model="termin" style="{{ $inp }}"></div>
        </div>
                </div>
            </div>
        </div>
    </x-filament::section>

    {{-- KAYDET & DAĞIT: bulgu nereye gitsin --}}
    <x-filament::section icon="heroicon-o-paper-airplane" icon-color="gray">
        <x-slot name="heading">Kaydet ve Dağıt</x-slot>
        <x-slot name="description">Bulgu her durumda Saha Bulguları'na kaydedilir; ek olarak seçtiğiniz yerlere de gider.</x-slot>

        <div style="display:flex;flex-wrap:wrap;gap:.6rem">
            @foreach ([
                ['dagitDof', "DÖF Listesine Ekle", 'Kayıttan sonra DÖF Oluştur ekranı bulguyla açılır'],
                ['dagitDefter', 'Onaylı Deftere Yaz', 'Firmanın Tespit-Öneri defterine madde olarak eklenir'],
            ] as [$alan, $ad, $ipucu])
                <label title="{{ $ipucu }}" style="display:inline-flex;align-items:center;gap:.55rem;min-height:2.9rem;padding:0 1rem;border:1px solid rgb(107 114 128 / .35);border-radius:9999px;cursor:pointer;font-size:.85rem;font-weight:600;{{ $this->{$alan} ? 'background:rgb(2 132 199 / .1);border-color:var(--mt-vurgu, #0284C7);color:var(--mt-vurgu, #0369A1)' : '' }}">
                    <input type="checkbox" wire:model.live="{{ $alan }}" style="width:1.2rem;height:1.2rem">
                    {{ $ad }}
                </label>
            @endforeach
            <label title="Resmi işveren tebliği (SHA-256 + IP loglu) İşveren Tebliğ Kutusu'ndan hazırlanır" style="display:inline-flex;align-items:center;gap:.55rem;min-height:2.9rem;padding:0 1rem;border:1px dashed rgb(107 114 128 / .35);border-radius:9999px;font-size:.85rem;color:rgb(107 114 128)">
                <a href="{{ \App\Filament\Pages\IsverenTebligleri::getUrl(['firma' => $firmaId]) }}" style="color:inherit;text-decoration:underline">İşveren Tebliğ Kutusu → ayrı sekme</a>
            </label>
        </div>

        <div style="margin-top:1rem">
            <x-filament::button data-offline-kaydet-tetik icon="heroicon-o-check" wire:click="kaydet" style="min-height:3rem;padding-inline:1.5rem">Bulguyu Kaydet</x-filament::button>
        </div>
    </x-filament::section>

    {{-- DÖF YAŞLANDIRMA & SORUMLU PERFORMANS PANELİ (K4) --}}
    @php $ya = $this->dofYaslandirma; @endphp
    @if (($ya['toplam_acik'] + $ya['toplam_kapali']) > 0)
        <x-filament::section icon="heroicon-o-chart-bar" icon-color="primary" collapsible collapsed>
            <x-slot name="heading">DÖF Yaşlandırma &amp; Sorumlu Performansı ({{ $ya['toplam_acik'] }} açık · {{ $ya['toplam_kapali'] }} kapalı)</x-slot>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:.65rem;margin-bottom:.9rem">
                @foreach ([
                    ['0–7 Gün Açık', $ya['yaslandirma']['0_7'], '#059669'],
                    ['8–15 Gün Açık', $ya['yaslandirma']['8_15'], '#2563eb'],
                    ['16–30 Gün Açık', $ya['yaslandirma']['16_30'], '#d97706'],
                    ['30+ Gün (Kritik Yaş)', $ya['yaslandirma']['30_ustu'], '#dc2626'],
                ] as [$etiket, $sayi, $renk])
                    <div style="border:1px solid rgb(107 114 128 / .22);border-left:4px solid {{ $renk }};border-radius:.6rem;padding:.55rem .75rem">
                        <div style="font-size:.72rem;color:rgb(107 114 128);font-weight:600">{{ $etiket }}</div>
                        <div style="font-size:1.35rem;font-weight:800;color:{{ $sayi > 0 ? $renk : 'inherit' }}">{{ $sayi }}</div>
                    </div>
                @endforeach
            </div>
            @if (count($ya['sorumlular']))
                <div style="font-size:.78rem;font-weight:700;margin-bottom:.35rem">Sorumlu Bazlı Kapanış Performansı</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:.55rem">
                    @foreach ($ya['sorumlular'] as $sr)
                        <div style="border:1px solid rgb(107 114 128 / .18);border-radius:.55rem;padding:.45rem .65rem;font-size:.78rem">
                            <div style="display:flex;justify-content:space-between;font-weight:600">
                                <span>{{ $sr['ad'] }}</span>
                                <span style="color:var(--mt-basari, #059669)">%{{ $sr['oran'] }}</span>
                            </div>
                            <div style="height:5px;background:var(--mt-kenar, #e2e8f0);border-radius:999px;overflow:hidden;margin:.25rem 0">
                                <div style="height:100%;width:{{ $sr['oran'] }}%;background:var(--mt-basari, #059669)"></div>
                            </div>
                            <div style="font-size:.71rem;color:rgb(107 114 128)">Açık: {{ $sr['acik'] }} · Kapalı: {{ $sr['kapali'] }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>
    @endif

    {{-- LİSTE: AÇIK KAYITLAR VE KAPATILANLAR (ARŞİV) SEKMELERİ --}}
    <x-filament::section icon="heroicon-o-queue-list" icon-color="gray">
        <x-slot name="heading">Saha Gözlem &amp; DÖF Kayıtları {{ $firmaId ? '' : '— tüm işyerleri' }} ({{ $this->bulguToplamSayisi }})</x-slot>
        <x-slot name="afterHeader">
            <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                @if ($listeDurum !== 'kapandi' && count($secili))
                    <x-filament::button size="sm" color="warning" icon="heroicon-o-arrow-right" wire:click="dofeAktar">Seçilenleri DÖF'e Aktar ({{ count($secili) }})</x-filament::button>
                @endif
            </div>
        </x-slot>

        {{-- Sekme Çubuğu: Açık Kayıtlar / Onay Bekleyenler / Ertelenenler / Kapatılanlar (Arşiv) --}}
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1rem;padding-bottom:.75rem;border-bottom:1px solid var(--mt-kenar, #E2E8F0)">
            <button type="button" wire:click="sekmeSec('acik')"
                style="display:inline-flex;align-items:center;gap:.45rem;padding:.5rem .95rem;border-radius:.6rem;font-size:.82rem;font-weight:700;cursor:pointer;border:1px solid {{ $listeDurum === 'acik' ? 'var(--mt-vurgu, #1D4ED8)' : 'var(--mt-kenar-koyu, #CBD5E1)' }};background:{{ $listeDurum === 'acik' ? 'var(--mt-vurgu-zemin, #EFF6FF)' : '#FFFFFF' }};color:{{ $listeDurum === 'acik' ? 'var(--mt-vurgu, #1D4ED8)' : 'var(--mt-metin, #475569)' }}">
                <span>Açık Kayıtlar</span>
                <span style="padding:.08rem .48rem;border-radius:9999px;font-size:.72rem;background:{{ $listeDurum === 'acik' ? 'var(--mt-vurgu, #1D4ED8)' : 'var(--mt-kenar, #E2E8F0)' }};color:{{ $listeDurum === 'acik' ? '#FFFFFF' : 'var(--mt-metin-koyu, #334155)' }}">{{ $o['acik'] }}</span>
            </button>

            @php $onayBekleyenSayi = $this->onayBekleyenSayisi; @endphp
            <button type="button" wire:click="sekmeSec('PENDING_APPROVAL')"
                style="display:inline-flex;align-items:center;gap:.45rem;padding:.5rem .95rem;border-radius:.6rem;font-size:.82rem;font-weight:700;cursor:pointer;border:1px solid {{ $listeDurum === 'PENDING_APPROVAL' ? 'var(--mt-uyari, #EA580C)' : ($onayBekleyenSayi > 0 ? 'var(--mt-uyari-kenar, #FDBA74)' : 'var(--mt-kenar-koyu, #CBD5E1)') }};background:{{ $listeDurum === 'PENDING_APPROVAL' ? 'var(--mt-uyari-zemin, #FFF7ED)' : '#FFFFFF' }};color:{{ $listeDurum === 'PENDING_APPROVAL' ? 'var(--mt-uyari, #C2410C)' : 'var(--mt-metin, #475569)' }}">
                <span>Onay Bekleyenler</span>
                <span style="padding:.08rem .48rem;border-radius:9999px;font-size:.72rem;background:{{ $onayBekleyenSayi > 0 ? 'var(--mt-uyari, #EA580C)' : 'var(--mt-kenar, #E2E8F0)' }};color:{{ $onayBekleyenSayi > 0 ? '#FFFFFF' : 'var(--mt-metin-koyu, #334155)' }}">{{ $onayBekleyenSayi }}</span>
            </button>

            @if (($o['ertelenen'] ?? 0) > 0 || $listeDurum === 'ertelendi')
                <button type="button" wire:click="sekmeSec('ertelendi')"
                    style="display:inline-flex;align-items:center;gap:.45rem;padding:.5rem .95rem;border-radius:.6rem;font-size:.82rem;font-weight:700;cursor:pointer;border:1px solid {{ $listeDurum === 'ertelendi' ? 'var(--mt-uyari, #D97706)' : 'var(--mt-kenar-koyu, #CBD5E1)' }};background:{{ $listeDurum === 'ertelendi' ? 'var(--mt-uyari-zemin, #FFFBEB)' : '#FFFFFF' }};color:{{ $listeDurum === 'ertelendi' ? 'var(--mt-uyari, #B45309)' : 'var(--mt-metin, #475569)' }}">
                    <span>Ertelenen</span>
                    <span style="padding:.08rem .48rem;border-radius:9999px;font-size:.72rem;background:{{ $listeDurum === 'ertelendi' ? 'var(--mt-uyari, #D97706)' : 'var(--mt-kenar, #E2E8F0)' }};color:{{ $listeDurum === 'ertelendi' ? '#FFFFFF' : 'var(--mt-metin-koyu, #334155)' }}">{{ $o['ertelenen'] ?? 0 }}</span>
                </button>
            @endif

            <button type="button" wire:click="sekmeSec('kapandi')"
                style="display:inline-flex;align-items:center;gap:.45rem;padding:.5rem .95rem;border-radius:.6rem;font-size:.82rem;font-weight:700;cursor:pointer;border:1px solid {{ $listeDurum === 'kapandi' ? 'var(--mt-basari, #15803D)' : 'var(--mt-kenar-koyu, #CBD5E1)' }};background:{{ $listeDurum === 'kapandi' ? 'var(--mt-basari-zemin, #DCFCE7)' : '#FFFFFF' }};color:{{ $listeDurum === 'kapandi' ? 'var(--mt-basari-koyu, #166534)' : 'var(--mt-metin, #475569)' }}">
                <span>Kapatılanlar (Arşiv)</span>
                <span style="padding:.08rem .48rem;border-radius:9999px;font-size:.72rem;background:{{ $listeDurum === 'kapandi' ? 'var(--mt-basari, #15803D)' : 'var(--mt-kenar, #E2E8F0)' }};color:{{ $listeDurum === 'kapandi' ? '#FFFFFF' : 'var(--mt-metin-koyu, #334155)' }}">{{ $o['kapandi'] }}</span>
            </button>
        </div>

        @if ($listeDurum === 'PENDING_APPROVAL')
            <div style="margin-bottom:.85rem;padding:.65rem .9rem;border-radius:.6rem;border:1px solid var(--mt-uyari-kenar, #FDBA74);background:var(--mt-uyari-zemin, #FFF7ED);color:var(--mt-uyari-koyu, #9A3412);font-size:.79rem;line-height:1.45">
                <strong>İşveren Kanıt Onay Kuyruğu:</strong> İşverenin yüklediği düzeltme fotoğrafını (Sonrası) ilk tespit fotoğrafıyla (Öncesi) yan yana karşılaştırıp <strong>Onayla ve Kapat</strong> ile kalıcı arşive alabilir veya <strong>Reddet / Tekrar Düzeltme İste</strong> ile gerekçeli iade edebilirsiniz.
            </div>
        @endif

        @if ($listeDurum === 'kapandi')
            <div style="margin-bottom:.85rem;padding:.65rem .9rem;border-radius:.6rem;border:1px solid var(--mt-basari-kenar, #86EFAC);background:var(--mt-basari-zemin, #F0FDF4);color:var(--mt-basari-koyu, #166534);font-size:.79rem;line-height:1.45">
                <strong>Kalıcı Arşiv (Salt Okunur):</strong> Kapatıldı (CLOSED) durumuna geçen kayıtlar kapanış zamanı, kapatan yetkili ve kapanış fotoğrafıyla birlikte kilitlenir; düzenlenemez, yeniden açılamaz ve silinemez. Her kayıt için dilediğiniz zaman <strong>PDF İndir</strong> alabilirsiniz.
            </div>
        @endif

        @if ($this->bulgular->isNotEmpty())
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.8rem;min-width:780px">
                    <tr>@foreach ([$listeDurum === 'kapandi' ? 'Arşiv' : '', 'Bulgu', 'İşyeri / Bölüm', 'Uygunsuzluk', 'Risk / Durum', 'Sorumlu / Termin', $listeDurum === 'kapandi' ? 'Kapanış Kanıtı' : 'Kapatma', $listeDurum === 'kapandi' ? 'Çıktı' : ''] as $b)<th style="{{ $th }}">{{ $b }}</th>@endforeach</tr>
                    @foreach ($this->bulgular as $b)
                        @php $kapali = $b->kapaliMi(); @endphp
                        <tr wire:key="bulgu-{{ $b->id }}" style="{{ $kapali ? 'background:var(--mt-yuzey-2, var(--mt-yuzey-2, #F8FAFC))' : '' }}">
                            <td style="{{ $td }}">
                                @if (! $kapali)
                                    <input type="checkbox" wire:model.live="secili" value="{{ $b->id }}" title="DÖF'e aktarmak için seç" style="width:1.1rem;height:1.1rem">
                                @else
                                    <span title="Kilitli Arşiv Kaydı (Düzenlenemez / Silinemez)" style="display:inline-flex;align-items:center;padding:.12rem .45rem;border-radius:9999px;background:var(--mt-basari-zemin, #DCFCE7);color:var(--mt-basari-koyu, #166534);font-size:.7rem;font-weight:700;white-space:nowrap">🔒 Kilitli</span>
                                @endif
                            </td>
                            <td style="{{ $td }};white-space:nowrap"><strong>{{ $b->bulgu_no }}</strong><div class="mehse-soluk">{{ $b->created_at?->format('d.m.Y') }}{{ match ($b->kaynak) { 'ai' => ' · AI', 'dosya' => ' · dosya', default => '' } }}@if (count($b->fotograflar ?? [])) · 📷 {{ count($b->fotograflar) }}@endif</div></td>
                            <td style="{{ $td }}">{{ $b->firma?->unvan }}<div class="mehse-soluk">{{ collect([$b->bolum, $b->gozlem_konumu])->filter()->implode(' · ') }}@if ($b->konumLinki()) · <a href="{{ $b->konumLinki() }}" target="_blank" style="color:rgb(37 99 235)">harita</a>@endif</div></td>
                            <td style="{{ $td }};max-width:16rem">{{ \Illuminate\Support\Str::limit($b->uygunsuzluk, 110) }}@if ($b->kategori)<div class="mehse-soluk">{{ $b->kategori }}</div>@endif</td>
                            <td style="{{ $td }};white-space:nowrap">
                                <span style="display:inline-block;color:#fff;background:{{ $b->oncelikRengi() }};border-radius:9999px;padding:.15rem .65rem;font-weight:700;font-size:.75rem">{{ $b->skor() }} · {{ $b->oncelikEtiketi() }}</span>
                                @if ($b->kontrol_hiyerarsisi)
                                    <div style="margin-top:.22rem"><span style="display:inline-block;font-size:.7rem;font-weight:700;padding:.05rem .45rem;border-radius:9999px;color:#fff;background:{{ \App\Models\SahaBulgusu::KONTROL_HIYERARSISI_RENK[$b->kontrol_hiyerarsisi] ?? 'var(--mt-metin, #475569)' }}">{{ $b->kontrolHiyerarsisiEtiketi() }}</span></div>
                                @endif
                                @if ($b->isverenOnayiBekliyorMu())
                                    <div style="margin-top:.22rem"><span style="display:inline-block;font-size:.7rem;font-weight:700;padding:.05rem .45rem;border-radius:9999px;background:var(--mt-uyari-zemin, #fef3c7);color:var(--mt-uyari-koyu, #92400e);border:1px solid var(--mt-uyari-parlak, #f59e0b)">📩 İşveren Kanıtı Onay Bekliyor</span></div>
                                @endif
                                @if ($b->durum !== 'acik')
                                    <div style="margin-top:.25rem"><span style="display:inline-block;font-size:.75rem;font-weight:700;padding:.05rem .5rem;border-radius:9999px;{{ $kapali ? 'background:rgb(22 163 74 / .14);color:var(--mt-basari, #15803d)' : 'background:rgb(217 119 6 / .14);color:var(--mt-uyari, #b45309)' }}">{{ $kapali ? 'Kapatıldı (CLOSED)' : (\App\Models\SahaBulgusu::DURUMLAR[$b->durum] ?? $b->durum) }}</span></div>
                                @endif
                            </td>
                            <td style="{{ $td }};white-space:nowrap">{{ $b->sorumlu ?: '—' }}<div style="font-size:.75rem;color:{{ $b->terminGectiMi() ? 'var(--mt-tehlike, #dc2626)' : 'rgb(107 114 128)' }}">{{ $b->termin?->format('d.m.Y') }}{{ $b->terminGectiMi() ? ' · geçti' : '' }}</div></td>
                            <td style="{{ $td }};min-width:10rem">
                                @if (! $kapali)
                                    @if ($b->isverenOnayiBekliyorMu())
                                        @php
                                            $oncesiFoto = collect($b->fotograflar ?? [])->first();
                                            $sonrasiUrl = $b->kanitFotoUrl();
                                            $gonderimNotu = $b->employer_note ?: $b->isveren_kapanis_notu;
                                            $gonderimZamani = ($b->submitted_for_approval_at ?? $b->isveren_kapanis_talebi_at)?->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i');
                                        @endphp
                                        <div style="background:var(--mt-uyari-zemin, #fffbeb);border:1px solid var(--mt-uyari-parlak, #f59e0b);border-radius:.55rem;padding:.55rem .65rem;margin-bottom:.4rem;font-size:.75rem;min-width:17rem">
                                            <div style="font-weight:700;color:var(--mt-uyari-koyu, #92400e);margin-bottom:.3rem">
                                                📩 {{ $b->isveren_kapanis_gonderen ?: 'İşveren' }} @if ($gonderimZamani)({{ $gonderimZamani }})@endif
                                            </div>
                                            @if (filled($gonderimNotu))
                                                <div style="color:var(--mt-uyari-koyu, #451a03);margin-bottom:.4rem">{{ \Illuminate\Support\Str::limit((string) $gonderimNotu, 140) }}</div>
                                            @endif
                                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.4rem;margin-bottom:.45rem">
                                                <div style="border:1px solid var(--mt-kenar, #e2e8f0);border-radius:.4rem;padding:.25rem;background:var(--mt-yuzey, #fff);text-align:center">
                                                    <div style="font-size:.66rem;font-weight:700;color:var(--mt-tehlike-koyu, #b91c1c);margin-bottom:.2rem">ÖNCESİ (TESPİT)</div>
                                                    @if ($oncesiFoto)
                                                        <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($oncesiFoto) }}" target="_blank">
                                                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($oncesiFoto) }}" alt="Öncesi" style="width:100%;height:72px;object-fit:cover;border-radius:.3rem">
                                                        </a>
                                                    @else
                                                        <div style="height:72px;display:flex;align-items:center;justify-content:center;font-size:.68rem;color:var(--mt-metin-silik, #94a3b8)">Fotoğraf yok</div>
                                                    @endif
                                                </div>
                                                <div style="border:1px solid var(--mt-basari-kenar, #86efac);border-radius:.4rem;padding:.25rem;background:var(--mt-yuzey, #fff);text-align:center">
                                                    <div style="font-size:.66rem;font-weight:700;color:var(--mt-basari, #15803d);margin-bottom:.2rem">SONRASI (KANIT)</div>
                                                    @if ($sonrasiUrl)
                                                        <a href="{{ $sonrasiUrl }}" target="_blank">
                                                            <img src="{{ $sonrasiUrl }}" alt="Sonrası" style="width:100%;height:72px;object-fit:cover;border-radius:.3rem">
                                                        </a>
                                                    @else
                                                        <div style="height:72px;display:flex;align-items:center;justify-content:center;font-size:.68rem;color:var(--mt-metin-silik, #94a3b8)">Kanıt yok</div>
                                                    @endif
                                                </div>
                                            </div>
                                            <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                                                <x-filament::button size="xs" color="success" icon="heroicon-o-check-circle" wire:click="onaylaVeKapat({{ $b->id }})" wire:confirm="İşverenin yüklediği kanıtı onaylayıp DÖF'ü kalıcı olarak kapatmak istediğinize emin misiniz?">
                                                    Onayla ve Kapat
                                                </x-filament::button>
                                                <x-filament::button size="xs" color="danger" outlined icon="heroicon-o-x-circle" wire:click="mountAction('isverenKanitReddet', { id: {{ $b->id }} })">
                                                    Eksik — Yeniden Aç / Reddet
                                                </x-filament::button>
                                            </div>
                                        </div>
                                    @elseif ($b->reddedildiMi() && filled($b->rejection_reason))
                                        <div style="font-size:.72rem;color:var(--mt-tehlike-koyu, #991b1b);background:var(--mt-tehlike-zemin, #fef2f2);border:1px solid var(--mt-tehlike-kenar, #fecaca);border-radius:.4rem;padding:.35rem .5rem;margin-bottom:.35rem">
                                            <strong>✕ Reddedildi:</strong> {{ \Illuminate\Support\Str::limit((string) $b->rejection_reason, 90) }}
                                        </div>
                                    @elseif (! empty($b->isveren_ret_gecmisi))
                                        @php $sonRet = collect($b->isveren_ret_gecmisi)->last(); @endphp
                                        <div style="font-size:.71rem;color:var(--mt-tehlike-koyu, #b91c1c);margin-bottom:.25rem">
                                            ↩ Son ret ({{ $sonRet['tarih'] ?? '' }}): {{ \Illuminate\Support\Str::limit((string) ($sonRet['neden'] ?? ''), 70) }}
                                        </div>
                                    @endif
                                    <div style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap">
                                        <x-filament::button size="sm" color="success" icon="heroicon-o-camera" wire:click="mountAction('kapat', { id: {{ $b->id }} })">
                                            Fotoğraflı Kapat
                                        </x-filament::button>
                                    </div>
                                @else
                                    <div style="font-size:.76rem;line-height:1.45;color:var(--mt-metin-koyu, #334155)">
                                        <div><strong>Kapanış:</strong> {{ ($b->closed_at ?? $b->kapanis_tarihi)?->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?? '—' }}</div>
                                        @if ($b->closed_by_name || $b->closedBy?->name)
                                            <div><strong>Kapatan:</strong> {{ $b->closed_by_name ?: $b->closedBy?->name }}</div>
                                        @endif
                                        @if ($b->artikRiskSkoru() || $b->etkinlik_puani)
                                            <div>
                                                @if ($b->artikRiskSkoru())Artık Risk: <strong>{{ $b->artikRiskSkoru() }}</strong>@endif
                                                @if ($b->etkinlik_puani) · Etkinlik: <strong>{{ $b->etkinlik_puani }}/5</strong>@endif
                                            </div>
                                        @endif
                                        @php $arsivKanitUrl = $b->kanitFotoUrl() ?: ($b->kapanis_kaniti_dosya ? \Illuminate\Support\Facades\Storage::disk('public')->url($b->kapanis_kaniti_dosya) : null); @endphp
                                        @if ($arsivKanitUrl)
                                            <div style="margin-top:.25rem">
                                                <a href="{{ $arsivKanitUrl }}" target="_blank" style="color:var(--mt-vurgu, #1D4ED8);font-weight:600;text-decoration:underline">📷 Kapanış Fotoğrafını Gör</a>
                                            </div>
                                        @endif
                                        @if ($b->kapanis_notu)
                                            <div class="mehse-soluk" style="margin-top:.15rem">{{ \Illuminate\Support\Str::limit($b->kapanis_notu, 70) }}</div>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td style="{{ $td }};text-align:right;white-space:nowrap">
                                @if (! $kapali)
                                    <x-filament::button size="xs" color="success" outlined wire:click="whatsappHatirlat({{ $b->id }})" title="İşverene WhatsApp hatırlatması">📲 WhatsApp</x-filament::button>
                                    <x-filament::dropdown placement="bottom-end">
                                        <x-slot name="trigger">
                                            <x-filament::icon-button icon="heroicon-m-ellipsis-horizontal" label="Diğer işlemler" color="gray" size="lg" />
                                        </x-slot>
                                        <x-filament::dropdown.list>
                                            <x-filament::dropdown.list.item icon="heroicon-m-pencil-square" wire:click="mountAction('duzenle', { id: {{ $b->id }} })">Düzenle</x-filament::dropdown.list.item>
                                            <x-filament::dropdown.list.item icon="heroicon-m-document-arrow-down" wire:click="pdf({{ $b->id }})">PDF İndir (Tutanak)</x-filament::dropdown.list.item>
                                            <x-filament::dropdown.list.item icon="heroicon-m-arrow-right" wire:click="dofeAktar({{ $b->id }})">DÖF'e Aktar</x-filament::dropdown.list.item>
                                            @if ($b->durum === 'acik')
                                                <x-filament::dropdown.list.item icon="heroicon-m-play" wire:click="durumDegistir({{ $b->id }}, 'devam_ediyor')">Devam ediyor</x-filament::dropdown.list.item>
                                                <x-filament::dropdown.list.item icon="heroicon-m-clock" wire:click="durumDegistir({{ $b->id }}, 'ertelendi')">Ertele</x-filament::dropdown.list.item>
                                            @else
                                                <x-filament::dropdown.list.item icon="heroicon-m-arrow-uturn-left" wire:click="yenidenAc({{ $b->id }})">Açığa al</x-filament::dropdown.list.item>
                                            @endif
                                            <x-filament::dropdown.list.item icon="heroicon-m-check-circle" wire:click="mountAction('kapat', { id: {{ $b->id }} })">Fotoğraflı Kapat…</x-filament::dropdown.list.item>
                                            <x-filament::dropdown.list.item icon="heroicon-m-trash" color="danger" wire:click="sil({{ $b->id }})" wire:confirm="Açık bulgu ve fotoğrafları silinsin mi?">Sil</x-filament::dropdown.list.item>
                                        </x-filament::dropdown.list>
                                    </x-filament::dropdown>
                                @else
                                    {{-- Kapatılmış (CLOSED) kayıtlar kalıcı arşivdir: yalnızca PDF indirilebilir, düzenleme/silme kapalıdır. --}}
                                    <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="pdf({{ $b->id }})">
                                        PDF İndir
                                    </x-filament::button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
            @if ($this->bulgular->count() < $this->bulguToplamSayisi)
                <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin-top:.85rem;padding-top:.75rem;border-top:1px solid rgb(107 114 128 / .2);font-size:.8rem">
                    <span class="mehse-soluk">{{ $this->bulgular->count() }} / {{ $this->bulguToplamSayisi }} bulgu gösteriliyor</span>
                    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
                        <x-filament::button size="sm" color="gray" outlined wire:click="dahaFazlaGoster">
                            +25 Daha Göster
                        </x-filament::button>
                        <x-filament::button size="sm" color="gray" outlined wire:click="tumunuGoster">
                            Tümünü Göster ({{ $this->bulguToplamSayisi }})
                        </x-filament::button>
                    </div>
                </div>
            @endif
        @else
            <p style="font-size:.83rem;color:rgb(107 114 128)">Bu filtrede saha bulgusu yok.</p>
        @endif
    </x-filament::section>

    @include('filament.pages.partials.foto-isaretle')
    @vite('resources/js/offline-saha.js')
</x-filament-panels::page>
