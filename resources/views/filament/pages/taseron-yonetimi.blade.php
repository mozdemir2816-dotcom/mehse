@php
    $inp = 'margin-top:.3rem;width:100%;padding:.5rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent';
    $lbl = 'font-weight:600;font-size:.82rem';
    $th = 'text-align:left;padding:.4rem .5rem;border-bottom:1px solid rgb(107 114 128 / .3);font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;color:rgb(107 114 128)';
    $td = 'padding:.4rem .5rem;border-bottom:1px solid rgb(107 114 128 / .12);vertical-align:top';
    $rozet = fn (string $renk) => "font-size:.75rem;padding:.1rem .5rem;border-radius:999px;white-space:nowrap;border:1px solid {$renk};";
    $yesil = 'rgb(22 163 74 / .55)';
    $sari = 'rgb(245 158 11 / .6)';
    $kirmizi = 'rgb(220 38 38 / .6)';
    $gri = 'rgb(107 114 128 / .45)';
    $tarih = fn ($d) => $d?->format('d.m.Y') ?? '—';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <p class="mehse-bolum-aciklama">
        İşyerlerinizin altında çalışan alt işveren ve taşeron firmaların sözleşme, çalışan, belge ve iş izni
        uygunluğunu işyeri bazında yönetin. Taşeron çalışanları ana personel listesine ve personel sayısına eklenmez.
    </p>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem;align-items:end">
        <div>
            <label style="{{ $lbl }}">İşyeri</label>
            <select wire:model.live="firmaId" style="{{ $inp }}">
                <option value="">Tüm işyerleri</option>
                @foreach ($this->firmalar as $id => $ad)
                    <option value="{{ $id }}">{{ $ad }}</option>
                @endforeach
            </select>
        </div>
        <label style="display:flex;align-items:center;gap:.4rem;font-size:.85rem;cursor:pointer;padding-bottom:.5rem">
            <input type="checkbox" wire:model.live="pasifleriGoster"> Pasifleri de göster
        </label>
        @unless (auth()->user()?->hekimMi())
            <div style="text-align:right">
                <x-filament::button icon="heroicon-o-plus" wire:click="mountAction('yeniTaseron')">Yeni Taşeron / Alt İşveren</x-filament::button>
            </div>
        @endunless
    </div>

    {{-- SELF-SERVİS TAŞERON BAŞVURULARI & QR LİNKLERİ (K2) --}}
    @if ($this->basvurular->isNotEmpty())
        <x-filament::section icon="heroicon-o-qr-code" icon-color="warning" collapsible>
            <x-slot name="heading">Self-Servis Taşeron Başvuru Linkleri &amp; Gelen Evraklar ({{ $this->basvurular->count() }})</x-slot>
            <div style="display:flex;flex-direction:column;gap:.6rem">
                @foreach ($this->basvurular as $bv)
                    <div style="display:flex;gap:.85rem;align-items:center;flex-wrap:wrap;padding:.6rem .75rem;border:1px solid rgb(107 114 128 / .22);border-radius:.6rem">
                        <img src="{{ $bv->qrDataUri() }}" alt="QR" style="width:54px;height:54px;border-radius:6px;border:1px solid var(--mt-kenar, #e2e8f0)">
                        <div style="flex:1;min-width:220px;font-size:.82rem">
                            <div>
                                <strong>{{ $bv->unvan ?: 'Başvuru bekleniyor' }}</strong>
                                <span style="font-size:.73rem;color:rgb(107 114 128)">· {{ $bv->firma?->unvan }}</span>
                                <span style="{{ $rozet($bv->durum === 'onaylandi' ? $yesil : ($bv->durum === 'reddedildi' ? $kirmizi : $sari)) }}">{{ \App\Models\TaseronBasvurusu::DURUMLAR[$bv->durum] ?? $bv->durum }}</span>
                            </div>
                            <div style="font-size:.75rem;color:rgb(107 114 128);margin-top:.15rem">
                                Link: <a href="{{ $bv->basvuruLinki() }}" target="_blank" style="color:var(--mt-vurgu, #2563eb);text-decoration:underline">{{ $bv->basvuruLinki() }}</a>
                                · Geçerlilik: <strong>{{ $bv->gecerlilikBitis()->format('d.m.Y') }}</strong>@if ($bv->linkSuresiDolduMu()) <span style="color:var(--mt-tehlike, #dc2626)">(Süresi doldu)</span>@endif
                                @if ($bv->yetkili_ad) · {{ $bv->yetkili_ad }} ({{ $bv->telefon }})@endif
                                @if (! empty($bv->yuklenen_belgeler)) · <strong>{{ count($bv->yuklenen_belgeler) }} evrak yüklü</strong>@endif
                            </div>
                            @if ($bv->ret_nedeni)
                                <div style="font-size:.74rem;color:var(--mt-tehlike, #dc2626);margin-top:.15rem">Eksik notu: {{ $bv->ret_nedeni }}</div>
                            @endif
                        </div>
                        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
                            @if ($bv->durum === 'bekliyor')
                                <x-filament::button size="xs" color="success" wire:click="basvuruOnayla({{ $bv->id }})">✓ 6 Ay Onayla &amp; Sicile Aktar</x-filament::button>
                                <x-filament::button size="xs" color="danger" outlined wire:click="mountAction('basvuruReddet', { id: {{ $bv->id }} })">Eksik İste</x-filament::button>
                            @endif
                            @if ($bv->durum !== 'onaylandi')
                                <x-filament::button size="xs" color="gray" outlined wire:click="basvuruLinkYenile({{ $bv->id }})" wire:confirm="Eski link iptal edilip yeni 6 aylık link üretilsin mi?">Linki Yenile (6 Ay)</x-filament::button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif

    {{-- ŞU AN SAHADA KİM VAR? (TAŞERON SAHA GİRİŞİ & BELGE KAPISI) --}}
    <x-filament::section icon="heroicon-o-shield-check" icon-color="info" collapsible>
        <x-slot name="heading">🏗️ Şu An Sahada Kim Var? ({{ $this->sahadakiTaseronlar->count() }} Kişi İçeride)</x-slot>
        <x-slot name="description">Taşeron çalışanlarının saha giriş/çıkış takibi ve otomatik İSG eğitim + sağlık muayenesi belge kapısı.</x-slot>

        @unless (auth()->user()?->hekimMi())
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.75rem;align-items:end;margin-bottom:.75rem">
                <div style="grid-column:span 2 / span 2">
                    <label style="{{ $lbl }}">Saha Girişi Yapacak Taşeron Çalışanı</label>
                    <select wire:model.live="girisCalisanId" style="{{ $inp }}">
                        <option value="">— Çalışan seçin —</option>
                        @foreach ($this->girisYapabilecekCalisanlar as $gc)
                            @php $gd = $gc->sahaGirisDurumu(); @endphp
                            <option value="{{ $gc->id }}">
                                {{ $gc->ad_soyad }} · {{ $gc->taseron?->unvan }} ({{ $gc->taseron?->firma?->unvan }}) — {{ $gd['giris_yapabilir'] ? '✅ Uygun' : '⛔ Belgesi Eksik' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div style="text-align:right">
                    <x-filament::button size="sm" color="success" icon="heroicon-o-arrow-right-end-on-rectangle" wire:click="sahaGirisiAc">Saha Girişi Aç (İçeride)</x-filament::button>
                </div>
            </div>

            @if ($this->seciliGirisCalisanDurumu && ! $this->seciliGirisCalisanDurumu['giris_yapabilir'])
                <div style="border:1px solid {{ $kirmizi }};background:rgb(220 38 38 / .07);border-radius:.6rem;padding:.75rem .9rem;margin-bottom:.85rem;font-size:.82rem">
                    <div style="font-weight:700;color:var(--mt-tehlike, #dc2626)">⛔ Belge Kapısı Uyarısı — Belgesi Eksik / Giriş Engelli</div>
                    <ul style="margin:.3rem 0 .5rem 1.1rem;color:var(--mt-tehlike, #b91c1c)">
                        @foreach ($this->seciliGirisCalisanDurumu['eksikler'] as $ek)
                            <li>{{ $ek }}</li>
                        @endforeach
                    </ul>
                    <label style="display:flex;align-items:center;gap:.45rem;font-weight:600;cursor:pointer">
                        <input type="checkbox" wire:model.live="girisEksikOnayi">
                        Belge eksiğini gördüm; sorumlu onayıyla istisnai saha girişi verilmesini onaylıyorum.
                    </label>
                    @if ($girisEksikOnayi)
                        <input type="text" wire:model="girisEksikNotu" placeholder="İstisnai onay gerekçesi (opsiyonel)..." style="{{ $inp }};margin-top:.45rem">
                    @endif
                </div>
            @endif
        @endunless

        @if ($this->sahadakiTaseronlar->isNotEmpty())
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.8rem;min-width:720px">
                    <tr>
                        @foreach (['İşyeri', 'Taşeron Firma', 'Çalışan / Görev', 'Belge Durumu', 'Giriş Saati', ''] as $b)
                            <th style="{{ $th }}">{{ $b }}</th>
                        @endforeach
                    </tr>
                    @foreach ($this->sahadakiTaseronlar as $sg)
                        <tr>
                            <td style="{{ $td }}">{{ $sg->firma?->unvan ?? '—' }}</td>
                            <td style="{{ $td }}">{{ $sg->taseron?->unvan ?? '—' }}</td>
                            <td style="{{ $td }}">
                                <strong>{{ $sg->calisan?->ad_soyad ?? '—' }}</strong>
                                @if ($sg->calisan?->gorev)<div style="font-size:.73rem;color:rgb(107 114 128)">{{ $sg->calisan->gorev }}</div>@endif
                            </td>
                            <td style="{{ $td }}">
                                @if ($sg->belge_durumu === 'uygun')
                                    <span style="{{ $rozet($yesil) }}">✅ Uygun</span>
                                @else
                                    <span style="{{ $rozet($kirmizi) }}">⛔ Belgesi Eksik{{ $sg->eksik_onayi_verildi ? ' (Onaylı)' : '' }}</span>
                                @endif
                            </td>
                            <td style="{{ $td }}">{{ $sg->giris_zamani?->format('d.m.Y H:i') ?? '—' }}</td>
                            <td style="{{ $td }};text-align:right">
                                @unless (auth()->user()?->hekimMi())
                                    <x-filament::button size="xs" color="gray" icon="heroicon-o-arrow-left-start-on-rectangle" wire:click="sahaCikisiYap({{ $sg->id }})">Çıkış Yap</x-filament::button>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @else
            <p style="font-size:.82rem;color:rgb(107 114 128)">Şu an sahada aktif taşeron girişi bulunmuyor.</p>
        @endif
    </x-filament::section>

    {{-- LİSTE --}}
    <x-filament::section icon="heroicon-o-building-office" icon-color="primary">
        <x-slot name="heading">Taşeronlar / Alt İşverenler ({{ $this->taseronlar->count() }})</x-slot>

        @if ($this->taseronlar->isNotEmpty())
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.8rem;min-width:820px">
                    <tr>
                        @foreach (['Firma', 'Tür', 'İşyeri', 'Sözleşme', 'Çalışan', 'Belge', 'Durum', ''] as $b)
                            <th style="{{ $th }}">{{ $b }}</th>
                        @endforeach
                    </tr>
                    @foreach ($this->taseronlar as $t)
                        @php $eksik = $t->eksikler(); @endphp
                        <tr @if ($seciliId === $t->id) style="background:rgb(37 99 235 / .08)" @endif>
                            <td style="{{ $td }}">
                                <strong>{{ $t->unvan }}</strong>
                                @if ($t->faaliyet)<div class="mehse-soluk">{{ $t->faaliyet }}</div>@endif
                            </td>
                            <td style="{{ $td }}">{{ $t->tur === 'taseron' ? 'Taşeron' : 'Alt İşveren' }}</td>
                            <td style="{{ $td }}">{{ $t->firma?->unvan }}</td>
                            <td style="{{ $td }}">
                                {{ $t->sozlesme_no ?: '—' }}
                                <div style="font-size:.75rem;color:{{ in_array($t->sozlesmeDurumu(), ['bitti', 'yaklasan'], true) ? 'var(--mt-tehlike, #dc2626)' : 'rgb(107 114 128)' }}">bitiş: {{ $tarih($t->sozlesme_bitis) }}</div>
                            </td>
                            <td style="{{ $td }}">{{ $t->calisanlar->where('aktif', true)->count() }}</td>
                            <td style="{{ $td }}">{{ $t->belgeler->count() }}</td>
                            <td style="{{ $td }}">
                                @if (! $t->aktif)
                                    <span style="{{ $rozet($gri) }}">Pasif</span>
                                @elseif ($eksik)
                                    <span style="{{ $rozet($kirmizi) }}" title="{{ implode("\n", $eksik) }}">Eksik var ({{ count($eksik) }})</span>
                                @else
                                    <span style="{{ $rozet($yesil) }}">Uygun</span>
                                @endif
                            </td>
                            <td style="{{ $td }};text-align:right;white-space:nowrap">
                                @if (! auth()->user()?->hekimMi() && in_array($t->sozlesmeDurumu(), ['bitti', 'yaklasan', 'belirsiz'], true) && $t->tur !== 'ziyaretci_firma')
                                    <x-filament::button size="xs" color="success" wire:click="altiAyOnayla({{ $t->id }})" wire:confirm="{{ $t->unvan }} için 6 aylık yeni onay verilsin mi?">✓ 6 Ay Onayla</x-filament::button>
                                @endif
                                <x-filament::button size="xs" wire:click="yonet({{ $t->id }})">{{ auth()->user()?->hekimMi() ? 'Görüntüle' : 'Yönet' }}</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @else
            <p style="font-size:.83rem;color:rgb(107 114 128);text-align:center;padding:1rem">Kayıt yok. "Yeni Taşeron / Alt İşveren" ile ekleyin.</p>
        @endif
    </x-filament::section>

    {{-- YÖNET PANELİ --}}
    @if ($t = $this->secili)
        @php $eksik = $t->eksikler(); @endphp
        <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
            <x-slot name="heading">{{ $t->unvan }} — {{ $t->turEtiketi() }}</x-slot>
            <x-slot name="description">
                {{ $t->firma?->unvan }} · Sözleşme {{ $t->sozlesme_no ?: '—' }} ({{ $tarih($t->sozlesme_baslangic) }} – {{ $tarih($t->sozlesme_bitis) }})
                @if ($t->yetkili) · Yetkili: {{ $t->yetkili }} {{ $t->telefon }} @endif
            </x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="xs" color="gray" icon="heroicon-o-x-mark" wire:click="kapat">Kapat</x-filament::button>
            </x-slot>

            <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:.9rem">
                @unless (auth()->user()?->hekimMi())
                    <x-filament::button size="sm" color="success" icon="heroicon-o-check-badge" wire:click="altiAyOnayla" wire:confirm="{{ $t->unvan }} için bugünden itibaren 6 aylık yeni onay verilsin mi?">✓ 6 Ay Onayla / Yenile</x-filament::button>
                @endunless
                <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="uygunlukRaporu">Uygunluk Raporu (PDF)</x-filament::button>
                <x-filament::button size="sm" color="gray" icon="heroicon-o-document-text" wire:click="ornekForm('taahhut')">İSG Taahhütnamesi (PDF)</x-filament::button>
                @if ($t->tur === 'ziyaretci_firma')
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-identification" wire:click="ornekForm('ziyaretci')">Ziyaretçi Bilgilendirme Formu (PDF)</x-filament::button>
                @endif
                @unless (auth()->user()?->hekimMi())
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-pencil-square" wire:click="mountAction('taseronDuzenle')">Bilgileri Düzenle</x-filament::button>
                    <x-filament::button size="sm" color="{{ $t->aktif ? 'warning' : 'success' }}" wire:click="aktiflikDegistir">{{ $t->aktif ? 'Pasife Al' : 'Aktifleştir' }}</x-filament::button>
                    <x-filament::button size="sm" color="danger" wire:click="taseronSil" wire:confirm="Bu kayıt; çalışanları, belgeleri ve iş izni bağlarıyla birlikte silinsin mi?">Sil</x-filament::button>
                @endunless
            </div>

            @if (! $t->aktif)
                <div style="border:1px solid {{ $gri }};border-radius:.6rem;padding:.6rem .9rem;font-size:.82rem">Bu kayıt pasif — uygunluk kontrolü yapılmaz.</div>
            @elseif ($eksik)
                <div style="border:1px solid {{ $kirmizi }};background:rgb(220 38 38 / .06);border-radius:.6rem;padding:.7rem .95rem;font-size:.82rem;color:var(--mt-tehlike-koyu, #b91c1c)">
                    <div style="display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:.75rem">
                        <div>
                            <strong>Eksik var (6331 m.23 koordinasyon):</strong>
                            @foreach ($eksik as $e)<br>• {{ $e }}@endforeach
                        </div>
                        <div style="display:flex;flex-wrap:wrap;gap:.45rem;shrink:0">
                            <x-filament::button size="xs" color="danger" icon="heroicon-o-wrench-screwdriver" wire:click="eksikleriDofaAktar">Eksiklerden DÖF Oluştur</x-filament::button>
                            <x-filament::button size="xs" color="gray" icon="heroicon-o-book-open" wire:click="eksikleriDeftereAktar">Onaylı Deftere İşle</x-filament::button>
                        </div>
                    </div>
                </div>
            @else
                <div style="border:1px solid {{ $yesil }};background:rgb(22 163 74 / .06);border-radius:.6rem;padding:.6rem .9rem;font-size:.82rem;color:var(--mt-basari, #15803d)">
                    Uygun — sözleşme, zorunlu belgeler ve çalışan eğitim / sağlık kayıtları geçerli.
                </div>
            @endif
        </x-filament::section>

        {{-- ÇALIŞANLAR --}}
        <x-filament::section icon="heroicon-o-users" icon-color="gray">
            <x-slot name="heading">Taşeron Çalışanları</x-slot>
            <x-slot name="description">Ana personel listesine eklenmez. Eğitim / sağlık geçerliliği {{ config('isg.tehlike_siniflari.'.$t->etkinTehlikeSinifi(), 'tehlike sınıfı') }} periyoduna göre hesaplanır.</x-slot>

            @unless (auth()->user()?->hekimMi())
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:.75rem;align-items:end">
                    <div><label style="{{ $lbl }}">Ad soyad *</label><input type="text" wire:model="calisanAd" style="{{ $inp }}"></div>
                    <div><label style="{{ $lbl }}">Görev</label><input type="text" wire:model="calisanGorev" style="{{ $inp }}"></div>
                    <div><label style="{{ $lbl }}">Kimlik no (maskelenir)</label><input type="text" wire:model="calisanTc" maxlength="11" style="{{ $inp }}"></div>
                    <div><label style="{{ $lbl }}">İşe giriş</label><input type="date" wire:model="calisanIseGiris" style="{{ $inp }}"></div>
                    <div><label style="{{ $lbl }}">Son İSG eğitimi</label><input type="date" wire:model="calisanEgitim" style="{{ $inp }}"></div>
                    <div><label style="{{ $lbl }}">Son sağlık raporu</label><input type="date" wire:model="calisanSaglik" style="{{ $inp }}"></div>
                    <div><label style="{{ $lbl }}">MYK bitiş (opsiyonel)</label><input type="date" wire:model="calisanMykBitis" style="{{ $inp }}"></div>
                </div>
                <div style="text-align:right;margin-top:.6rem">
                    <x-filament::button size="sm" icon="heroicon-o-user-plus" wire:click="calisanEkle">Çalışan Ekle</x-filament::button>
                </div>
            @endunless

            @if ($t->calisanlar->isNotEmpty())
                <div style="overflow-x:auto;margin-top:.75rem">
                    <table style="width:100%;border-collapse:collapse;font-size:.8rem;min-width:760px">
                        <tr>
                            @foreach (['Ad Soyad', 'Görev', 'Kimlik', 'İSG Eğitimi', 'Sağlık Raporu', 'Durum', ''] as $b)
                                <th style="{{ $th }}">{{ $b }}</th>
                            @endforeach
                        </tr>
                        @foreach ($t->calisanlar as $c)
                            @php $sgDurum = $c->sahaGirisDurumu(); @endphp
                            <tr style="{{ $c->aktif ? '' : 'opacity:.55' }}">
                                <td style="{{ $td }}">{{ $c->ad_soyad }}</td>
                                <td style="{{ $td }}">{{ $c->gorev ?: '—' }}</td>
                                <td style="{{ $td }}">{{ $c->tc_maskeli ?: '—' }}</td>
                                <td style="{{ $td }}">
                                    <span style="{{ $rozet($c->egitimGecerliMi() ? $yesil : $kirmizi) }}">{{ $c->egitimBitis() ? 'bitiş '.$tarih($c->egitimBitis()) : 'Yok' }}</span>
                                </td>
                                <td style="{{ $td }}">
                                    <span style="{{ $rozet($c->saglikGecerliMi() ? $yesil : $kirmizi) }}">{{ $c->saglikBitis() ? 'bitiş '.$tarih($c->saglikBitis()) : 'Yok' }}</span>
                                </td>
                                <td style="{{ $td }}">
                                    <span style="{{ $rozet($sgDurum['giris_yapabilir'] ? $yesil : $kirmizi) }}">{{ $sgDurum['etiket'] }}</span>
                                </td>
                                <td style="{{ $td }};text-align:right;white-space:nowrap">
                                    @unless (auth()->user()?->hekimMi())
                                        <x-filament::button size="xs" color="primary" wire:click="mountAction('calisanDuzenle', { id: {{ $c->id }} })">Düzenle</x-filament::button>
                                        <x-filament::button size="xs" color="{{ $c->aktif ? 'warning' : 'success' }}" wire:click="calisanAktiflik({{ $c->id }})">{{ $c->aktif ? 'Pasife Al' : 'Aktifleştir' }}</x-filament::button>
                                        <x-filament::button size="xs" color="danger" wire:click="calisanSil({{ $c->id }})" wire:confirm="Çalışan silinsin mi?">Sil</x-filament::button>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- BELGELER --}}
        <x-filament::section icon="heroicon-o-paper-clip" icon-color="gray">
            <x-slot name="heading">Belge ve Geçerlilik</x-slot>
            <x-slot name="description">
                {{ $t->turEtiketi() }} için zorunlu belgeler:
                {{ collect(config('isg.taseron.belge_turleri'))->filter(fn ($b) => in_array($t->tur, $b['zorunlu'], true))->pluck('ad')->implode(', ') }}
            </x-slot>
            <x-slot name="afterHeader">
                @unless (auth()->user()?->hekimMi())
                    <x-filament::button size="sm" icon="heroicon-o-plus" wire:click="mountAction('belgeEkle')">Belge Ekle</x-filament::button>
                @endunless
            </x-slot>

            @if ($t->belgeler->isNotEmpty())
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.8rem;min-width:640px">
                        <tr>
                            @foreach (['Belge', 'Geçerlilik', 'Dosya', 'Not', ''] as $b)
                                <th style="{{ $th }}">{{ $b }}</th>
                            @endforeach
                        </tr>
                        @foreach ($t->belgeler as $b)
                            @php $d = $b->durum(); @endphp
                            <tr>
                                <td style="{{ $td }}">{{ $b->turEtiketi() }}@if ($b->baslik)<div class="mehse-soluk">{{ $b->baslik }}</div>@endif</td>
                                <td style="{{ $td }}">
                                    <span style="{{ $rozet(['dolmus' => $kirmizi, 'yaklasan' => $sari, 'gecerli' => $yesil, 'suresiz' => $gri][$d]) }}">
                                        {{ $b->gecerlilik_sonu ? $tarih($b->gecerlilik_sonu) : 'Süresiz' }}{{ $d === 'dolmus' ? ' — doldu' : ($d === 'yaklasan' ? ' — yaklaşıyor' : '') }}
                                    </span>
                                </td>
                                <td style="{{ $td }}">
                                    @if ($b->dosya_yolu)
                                        <x-filament::button size="xs" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="belgeIndir({{ $b->id }})">{{ \Illuminate\Support\Str::limit($b->dosya_adi, 28) }}</x-filament::button>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td style="{{ $td }}">{{ $b->notu }}</td>
                                <td style="{{ $td }};text-align:right">
                                    @unless (auth()->user()?->hekimMi())
                                        <x-filament::button size="xs" color="danger" wire:click="belgeSil({{ $b->id }})" wire:confirm="Belge ve dosyası silinsin mi?">Sil</x-filament::button>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            @else
                <p style="font-size:.83rem;color:rgb(107 114 128)">Belge kaydı yok.</p>
            @endif
        </x-filament::section>

        {{-- İŞ İZNİ BAĞLARI --}}
        <x-filament::section icon="heroicon-o-key" icon-color="gray">
            <x-slot name="heading">Çalışma İzni Bağlantıları</x-slot>
            <x-slot name="description">Bağ kurmak iş izni kaydını değiştirmez; yalnız taşeronla ilişkilendirir.</x-slot>

            <div style="display:flex;gap:.75rem;align-items:end;flex-wrap:wrap">
                <div style="flex:1;min-width:240px">
                    <label style="{{ $lbl }}">İş izni</label>
                    <select wire:model="baglanacakIzinId" style="{{ $inp }}">
                        <option value="">— İş izni seçin —</option>
                        @foreach ($this->baglanabilirIzinler as $id => $ad)
                            <option value="{{ $id }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                </div>
                <x-filament::button size="sm" icon="heroicon-o-link" wire:click="izinBagla">Taşerona Bağla</x-filament::button>
            </div>
            @if (! $this->baglanabilirIzinler && $t->isIzinleri->isEmpty())
                <p style="font-size:.78rem;color:rgb(107 114 128);margin-top:.4rem">
                    Bu işyerinde iş izni kaydı yok —
                    <a href="{{ \App\Filament\Pages\IsIzinFormu::getUrl(['firma' => $t->firma_id]) }}" style="color:var(--mt-vurgu, #2563eb);font-weight:600;text-decoration:underline">Resmi Belgeler &amp; PTW (İş İzin Formu)</a>'ndan oluşturabilirsiniz.
                </p>
            @endif

            @if ($t->isIzinleri->isNotEmpty())
                <table style="width:100%;border-collapse:collapse;font-size:.8rem;margin-top:.75rem">
                    <tr>
                        @foreach (['İzin No', 'Çalışma Alanı', 'Başlangıç', ''] as $b)
                            <th style="{{ $th }}">{{ $b }}</th>
                        @endforeach
                    </tr>
                    @foreach ($t->isIzinleri as $iz)
                        <tr>
                            <td style="{{ $td }}">{{ $iz->izin_no ?: '#'.$iz->id }}</td>
                            <td style="{{ $td }}">{{ $iz->calisma_alani ?: '—' }}</td>
                            <td style="{{ $td }}">{{ $iz->baslangic?->format('d.m.Y H:i') ?? '—' }}</td>
                            <td style="{{ $td }};text-align:right">
                                <x-filament::button size="xs" color="danger" wire:click="izinBagKaldir({{ $iz->id }})" wire:confirm="Taşeron bağlantısı bu iş izninden kaldırılsın mı?">Bağı Kaldır</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
