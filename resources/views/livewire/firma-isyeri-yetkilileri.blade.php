<div x-data="{
        kopyalandi: '',
        kopyala(deger, ad) {
            const bitti = () => { this.kopyalandi = ad; setTimeout(() => this.kopyalandi = '', 1800) };
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(deger).then(bitti); return; }
            const t = document.createElement('textarea'); t.value = deger; t.style.position = 'fixed'; t.style.opacity = '0';
            document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); bitti();
        }
    }" style="display:flex;flex-direction:column;gap:1rem;font-size:.86rem">

    <div style="padding:.65rem .85rem;border-radius:.6rem;background:var(--mt-vurgu-zemin, #EFF6FF);border:1px solid var(--mt-vurgu-kenar, #BFDBFE);color:var(--mt-vurgu-koyu, #1E3A8A);font-size:.8rem;line-height:1.45">
        <strong>{{ $this->firma?->unvan }}</strong> — Giriş Adresi:
        <code style="font-weight:700">{{ url('/isyeri') }}</code>
        <button type="button" x-on:click="kopyala(@js(url('/isyeri')), 'adres')"
            style="margin-left:.35rem;padding:.12rem .45rem;border-radius:.35rem;border:1px solid var(--mt-vurgu-kenar, #93C5FD);background:var(--mt-yuzey, #FFF);color:var(--mt-vurgu, #1D4ED8);font-size:.72rem;cursor:pointer">
            Kopyala
        </button>
        <span x-show="kopyalandi === 'adres'" style="color:var(--mt-basari, #15803D);font-weight:700;margin-left:.35rem">✓</span>
        <div style="margin-top:.25rem;color:var(--mt-metin-koyu, #334155)">
            Aynı firmaya birden fazla <strong>İşveren / İşveren Vekili</strong> hesabı ekleyebilirsiniz. Yetkili kendi şifresini belirlediğinde geçici şifre kalıcı olarak silinir (6331 hukuki ispat güvencesi).
        </div>
    </div>

    @if ($sonDavetLinki)
        <div style="padding:.75rem .9rem;border-radius:.6rem;background:var(--mt-basari-zemin, #F0FDF4);border:1px solid var(--mt-basari-kenar, #86EFAC);color:var(--mt-basari-koyu, #166534);font-size:.8rem">
            <div style="font-weight:700;margin-bottom:.35rem">✓ {{ $sonDavetBilgi }}</div>
            <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                <input type="text" readonly value="{{ $sonDavetLinki }}"
                    style="flex:1;min-width:200px;padding:.35rem .55rem;border:1px solid var(--mt-basari-kenar, #86EFAC);border-radius:.4rem;font-family:ui-monospace,monospace;font-size:.76rem;background:var(--mt-yuzey, #FFF);color:var(--mt-metin-koyu, #0F172A)">
                <button type="button" x-on:click="kopyala(@js($sonDavetLinki), 'davet')"
                    style="padding:.35rem .65rem;border-radius:.4rem;border:1px solid var(--mt-basari, #15803D);background:var(--mt-basari, #15803D);color:#FFF;font-weight:700;font-size:.76rem;cursor:pointer">
                    Linki Kopyala
                </button>
                @if ($sonDavetWhatsappUrl)
                    <a href="{{ $sonDavetWhatsappUrl }}" target="_blank" rel="noopener"
                        style="padding:.35rem .65rem;border-radius:.4rem;background:var(--mt-basari, #16A34A);color:#FFF;font-weight:700;font-size:.76rem;text-decoration:none">
                        📲 WhatsApp'ta Gönder
                    </a>
                @endif
                <span x-show="kopyalandi === 'davet'" style="font-weight:700">✓ Kopyalandı</span>
            </div>
        </div>
    @endif

    {{-- MEVCUT YETKİLİ HESAPLARI --}}
    <div style="display:flex;flex-direction:column;gap:.65rem">
        <div style="font-weight:700;font-size:.88rem;color:var(--mt-metin-koyu, #0F172A)">
            Tanımlı İşveren / Yetkili Hesapları ({{ $this->hesaplar->count() }})
        </div>

        @forelse ($this->hesaplar as $h)
            @php $durum = $h->durumOzeti(); @endphp
            <div wire:key="isyeri-hesap-{{ $h->id }}" style="border:1px solid var(--mt-kenar-koyu, #CBD5E1);border-radius:.65rem;padding:.75rem .85rem;background:{{ $h->aktif ? '#FFFFFF' : 'var(--mt-tehlike-zemin, #FEF2F2)' }}">
                @if ($duzenlenenId === $h->id)
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:.55rem">
                        <div>
                            <label style="display:block;font-size:.74rem;font-weight:600">Ad Soyad *</label>
                            <input type="text" wire:model="duzAdSoyad" style="width:100%;padding:.4rem .55rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);border-radius:.4rem;font-size:.8rem">
                            @error('duzAdSoyad') <div style="color:var(--mt-tehlike-koyu, #B91C1C);font-size:.72rem">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <label style="display:block;font-size:.74rem;font-weight:600">Görev / Unvan</label>
                            <input type="text" wire:model="duzGorev" style="width:100%;padding:.4rem .55rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);border-radius:.4rem;font-size:.8rem">
                        </div>
                        <div>
                            <label style="display:block;font-size:.74rem;font-weight:600">Kullanıcı Adı / E-posta *</label>
                            <input type="text" wire:model="duzEposta" style="width:100%;padding:.4rem .55rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);border-radius:.4rem;font-size:.8rem">
                            @error('duzEposta') <div style="color:var(--mt-tehlike-koyu, #B91C1C);font-size:.72rem">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <label style="display:block;font-size:.74rem;font-weight:600">Telefon</label>
                            <input type="text" wire:model="duzTelefon" style="width:100%;padding:.4rem .55rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);border-radius:.4rem;font-size:.8rem">
                        </div>
                    </div>
                    <div style="margin-top:.55rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem">
                        <label style="display:inline-flex;align-items:center;gap:.35rem;font-size:.78rem">
                            <input type="checkbox" wire:model="duzAnaHesap"> Ana İşveren Hesabı
                        </label>
                        <div style="display:flex;gap:.4rem">
                            <button type="button" wire:click="duzenleKaydet" style="padding:.35rem .75rem;border-radius:.4rem;border:none;background:var(--mt-vurgu, #1D4ED8);color:#FFF;font-weight:700;font-size:.78rem;cursor:pointer">Kaydet</button>
                            <button type="button" wire:click="duzenleIptal" style="padding:.35rem .75rem;border-radius:.4rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);background:var(--mt-yuzey, #FFF);color:var(--mt-metin, #475569);font-size:.78rem;cursor:pointer">Vazgeç</button>
                        </div>
                    </div>
                @else
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.65rem;flex-wrap:wrap">
                        <div>
                            <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                                <strong style="font-size:.9rem;color:var(--mt-metin-koyu, #0F172A)">{{ $h->ad_soyad ?: 'İşveren Yetkilisi' }}</strong>
                                <span style="font-size:.74rem;color:var(--mt-metin, #475569)">({{ $h->gorev ?: 'İşveren' }})</span>
                                @if ($h->ana_hesap)
                                    <span style="padding:.1rem .45rem;border-radius:9999px;background:var(--mt-vurgu-zemin, #DBEAFE);color:var(--mt-vurgu-koyu, #1E40AF);font-size:.7rem;font-weight:700">★ Ana Yetkili</span>
                                @endif
                                <x-filament::badge size="xs" :color="$durum['renk']">{{ $durum['etiket'] }}</x-filament::badge>
                            </div>
                            <div style="margin-top:.35rem;display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;font-size:.8rem">
                                <span>Kullanıcı Adı: <code style="background:var(--mt-yuzey-2, #F1F5F9);padding:.15rem .4rem;border-radius:.3rem;font-weight:700">{{ $h->eposta }}</code></span>
                                <button type="button" x-on:click="kopyala(@js($h->eposta), 'ep-{{ $h->id }}')" style="padding:.1rem .4rem;border-radius:.3rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);background:var(--mt-yuzey, #FFF);font-size:.72rem;cursor:pointer">Kopyala</button>
                                <span x-show="kopyalandi === 'ep-{{ $h->id }}'" style="color:var(--mt-basari, #15803D);font-weight:700;font-size:.72rem">✓</span>
                                @if ($h->telefon)
                                    <span style="color:var(--mt-metin, #475569)">· Tel: {{ $h->telefon }}</span>
                                @endif
                            </div>

                            @if (filled($h->sifre_acik))
                                <div style="margin-top:.35rem;display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;font-size:.8rem">
                                    <span>Geçici Şifre: <code style="background:var(--mt-uyari-zemin, #FEF3C7);color:var(--mt-uyari-koyu, #92400E);padding:.15rem .45rem;border-radius:.3rem;font-weight:700">{{ $h->sifre_acik }}</code></span>
                                    <button type="button" x-on:click="kopyala(@js($h->sifre_acik), 'sf-{{ $h->id }}')" style="padding:.1rem .4rem;border-radius:.3rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);background:var(--mt-yuzey, #FFF);font-size:.72rem;cursor:pointer">Kopyala</button>
                                    <span x-show="kopyalandi === 'sf-{{ $h->id }}'" style="color:var(--mt-basari, #15803D);font-weight:700;font-size:.72rem">✓</span>
                                    @if ($h->sifre_degistirmeli)
                                        <span style="font-size:.72rem;color:var(--mt-uyari, #B45309)">(İlk girişte kendi şifresini belirleyecek)</span>
                                    @endif
                                </div>
                            @elseif ($h->sifre_degistirildi_at)
                                <div style="margin-top:.35rem;font-size:.76rem;color:var(--mt-basari, #15803D);font-weight:600">
                                    🔒 Kişisel şifre işveren tarafından belirlendi ({{ $h->sifre_degistirildi_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }} · IP: {{ $h->sifre_degistirme_ip ?: '—' }}) — uzman göremez.
                                </div>
                            @endif

                            <div style="margin-top:.25rem;font-size:.74rem;color:var(--mt-metin-soluk, #64748B)">
                                Son giriş: {{ $h->son_giris_at ? $h->son_giris_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') : 'Henüz giriş yapılmadı' }}
                            </div>
                        </div>

                        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                            <button type="button" wire:click="davetGonder({{ $h->id }})"
                                style="padding:.3rem .55rem;border-radius:.4rem;border:1px solid var(--mt-vurgu, #1D4ED8);background:var(--mt-vurgu-zemin, #EFF6FF);color:var(--mt-vurgu, #1D4ED8);font-weight:700;font-size:.74rem;cursor:pointer">
                                ✉️ Davet / Link Gönder
                            </button>
                            <button type="button" wire:click="duzenleBaslat({{ $h->id }})"
                                style="padding:.3rem .55rem;border-radius:.4rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);background:var(--mt-yuzey, #FFF);color:var(--mt-metin-koyu, #334155);font-size:.74rem;cursor:pointer">
                                ✏️ Düzenle
                            </button>
                            <button type="button" wire:click="geciciSifreSifirla({{ $h->id }})" wire:confirm="Yeni geçici şifre üretilsin mi? Eski şifre geçersiz olacak ve yetkili ilk girişte yeni şifre belirleyecek."
                                style="padding:.3rem .55rem;border-radius:.4rem;border:1px solid var(--mt-uyari-parlak, #F59E0B);background:var(--mt-uyari-zemin, #FFFBEB);color:var(--mt-uyari, #B45309);font-size:.74rem;cursor:pointer">
                                🔄 Şifre Sıfırla
                            </button>
                            <button type="button" wire:click="durumDegistir({{ $h->id }})"
                                style="padding:.3rem .55rem;border-radius:.4rem;border:1px solid {{ $h->aktif ? 'var(--mt-tehlike, #DC2626)' : 'var(--mt-basari, #15803D)' }};background:var(--mt-yuzey, #FFF);color:{{ $h->aktif ? 'var(--mt-tehlike, #DC2626)' : 'var(--mt-basari, #15803D)' }};font-size:.74rem;cursor:pointer">
                                {{ $h->aktif ? '🔒 Kapat' : '🔓 Aç' }}
                            </button>
                            @if ($this->hesaplar->count() > 1)
                                <button type="button" wire:click="sil({{ $h->id }})" wire:confirm="Bu yetkili hesabı kaldırılsın mı?"
                                    style="padding:.3rem .5rem;border-radius:.4rem;border:1px solid var(--mt-tehlike-kenar, #FCA5A5);background:var(--mt-tehlike-zemin, #FEF2F2);color:var(--mt-tehlike-koyu, #B91C1C);font-size:.74rem;cursor:pointer">
                                    Sil
                                </button>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        @empty
            <div style="padding:.75rem;border:1px dashed var(--mt-kenar-koyu, #CBD5E1);border-radius:.6rem;color:var(--mt-metin-soluk, #64748B);text-align:center">
                Bu firma için henüz işveren hesabı tanımlanmamış. Aşağıdan ilk yetkiliyi oluşturun.
            </div>
        @endforelse
    </div>

    {{-- YENİ İŞVEREN / VEKİL HESABI EKLEME FORMU --}}
    <div style="border:1px solid var(--mt-kenar-koyu, #CBD5E1);border-radius:.65rem;padding:.85rem;background:var(--mt-yuzey-2, #F8FAFC)">
        <div style="font-weight:700;font-size:.86rem;color:var(--mt-metin-koyu, #0F172A);margin-bottom:.65rem">
            ➕ Yeni İşveren / İşveren Vekili Hesabı Ekle
        </div>

        <form wire:submit="yetkiliEkle" style="display:flex;flex-direction:column;gap:.65rem">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:.6rem">
                <div>
                    <label style="display:block;font-size:.76rem;font-weight:600;margin-bottom:.2rem">Yetkili Ad Soyad *</label>
                    <input type="text" wire:model="adSoyad" placeholder="Örn: Ali Yılmaz"
                        style="width:100%;padding:.45rem .6rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);border-radius:.45rem;font-size:.82rem;background:var(--mt-yuzey, #FFF)">
                    @error('adSoyad') <div style="color:var(--mt-tehlike-koyu, #B91C1C);font-size:.72rem;margin-top:.15rem">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label style="display:block;font-size:.76rem;font-weight:600;margin-bottom:.2rem">Görev / Unvan</label>
                    <input type="text" wire:model="gorev" list="mehse-gorev-listesi" placeholder="İşveren / Fabrika Müdürü"
                        style="width:100%;padding:.45rem .6rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);border-radius:.45rem;font-size:.82rem;background:var(--mt-yuzey, #FFF)">
                    <datalist id="mehse-gorev-listesi">
                        @foreach (\App\Models\IsyeriHesabi::GOREVLER as $g)
                            <option value="{{ $g }}"></option>
                        @endforeach
                    </datalist>
                </div>
                <div>
                    <label style="display:block;font-size:.76rem;font-weight:600;margin-bottom:.2rem">Kullanıcı Adı / E-posta *</label>
                    <input type="text" wire:model="eposta" placeholder="ali@firma.com"
                        style="width:100%;padding:.45rem .6rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);border-radius:.45rem;font-size:.82rem;background:var(--mt-yuzey, #FFF)">
                    @error('eposta') <div style="color:var(--mt-tehlike-koyu, #B91C1C);font-size:.72rem;margin-top:.15rem">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label style="display:block;font-size:.76rem;font-weight:600;margin-bottom:.2rem">Telefon (WhatsApp için)</label>
                    <input type="text" wire:model="telefon" placeholder="05XX XXX XX XX"
                        style="width:100%;padding:.45rem .6rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);border-radius:.45rem;font-size:.82rem;background:var(--mt-yuzey, #FFF)">
                </div>
                <div>
                    <label style="display:block;font-size:.76rem;font-weight:600;margin-bottom:.2rem">Geçici Şifre (Opsiyonel)</label>
                    <input type="text" wire:model="geciciSifre" placeholder="Boşsa 12 haneli otomatik üretilir"
                        style="width:100%;padding:.45rem .6rem;border:1px solid var(--mt-kenar-koyu, #CBD5E1);border-radius:.45rem;font-size:.82rem;background:var(--mt-yuzey, #FFF)">
                    @error('geciciSifre') <div style="color:var(--mt-tehlike-koyu, #B91C1C);font-size:.72rem;margin-top:.15rem">{{ $message }}</div> @enderror
                </div>
            </div>

            <div style="display:flex;gap:1rem;flex-wrap:wrap;font-size:.78rem;color:var(--mt-metin-koyu, #334155)">
                <label style="display:inline-flex;align-items:center;gap:.35rem;cursor:pointer">
                    <input type="checkbox" wire:model="sifreDegistirmeli"> İlk girişte kendi şifresini belirlesin (6331 hukuki ispat)
                </label>
                <label style="display:inline-flex;align-items:center;gap:.35rem;cursor:pointer">
                    <input type="checkbox" wire:model="davetEpostasiGonder"> 48 saatlik e-posta / WhatsApp aktivasyon linki oluştur
                </label>
                <label style="display:inline-flex;align-items:center;gap:.35rem;cursor:pointer">
                    <input type="checkbox" wire:model="anaHesap"> Ana işveren hesabı yap
                </label>
            </div>

            <div>
                <x-filament::button type="submit" size="sm" color="primary" icon="heroicon-o-user-plus">
                    Yetkili Hesabını Oluştur
                </x-filament::button>
            </div>
        </form>
    </div>
</div>
