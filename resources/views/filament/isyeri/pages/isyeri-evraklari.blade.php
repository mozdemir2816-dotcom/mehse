@php
    $firma = $this->firma;
    $oz = $this->ozet;
    $kart = 'border:1px solid #E2E8F0;border-radius:12px;padding:1rem 1.15rem;background:#FFFFFF;box-shadow:0 1px 2px rgb(15 23 42 / .04)';
    $etiket = 'font-size:.73rem;letter-spacing:.04em;text-transform:uppercase;color:#64748B;font-weight:600';
@endphp

<x-filament-panels::page>
    {{-- KÜNYE --}}
    <div style="{{ $kart }}">
        <div style="display:flex;align-items:center;gap:.9rem;flex-wrap:wrap">
            @if ($firma->logo)
                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($firma->logo) }}" alt="" style="height:44px;max-width:120px;object-fit:contain">
            @endif
            <div style="flex:1;min-width:14rem">
                <div style="{{ $etiket }}">Firma</div>
                <div style="font-size:1.15rem;font-weight:700">{{ $firma->unvan }}</div>
            </div>
            @if ($this->evraklar)
                <x-filament::button size="sm" color="primary" icon="heroicon-o-folder-arrow-down" wire:click="tumunuIndir">
                    Denetim Klasörü İndir (ZIP)
                </x-filament::button>
            @endif
            <span class="isyeri-kpi-rozet" style="font-size:.75rem;padding:.2rem .6rem;border-radius:999px;background:rgb(0 112 74 / .1);color:#00704A;font-weight:600;white-space:nowrap">Aktif</span>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:.6rem;margin-top:.9rem">
            @foreach ([
                'SGK sicil no' => $firma->sgk_sicil_no,
                'NACE kodu' => $firma->nace_kodu,
                'Tehlike sınıfı' => $firma->tehlike_sinifi ? $firma->tehlikeSinifiEtiketi() : null,
                'İş güvenliği uzmanı' => $firma->igu?->ad_soyad,
                'İşyeri hekimi' => $firma->isyeriHekimi?->ad_soyad,
                'Sözleşme' => $firma->sozlesme_baslangic ? $firma->sozlesme_baslangic->format('d.m.Y').($firma->sozlesme_bitis ? ' – '.$firma->sozlesme_bitis->format('d.m.Y') : '') : null,
            ] as $ad => $deger)
                <div style="border:1px solid rgb(107 114 128 / .15);border-radius:.5rem;padding:.5rem .65rem">
                    <div style="{{ $etiket }}">{{ $ad }}</div>
                    <div style="font-size:.85rem;margin-top:.15rem;word-break:break-word">{{ $deger ?: '—' }}</div>
                </div>
            @endforeach
        </div>
        @if ($firma->nace_aciklama || $firma->adres)
            <div style="font-size:.8rem;color:rgb(75 85 99);margin-top:.7rem">
                {{ $firma->nace_aciklama }}{{ $firma->nace_aciklama && $firma->adres ? ' · ' : '' }}{{ $firma->adres }}
            </div>
        @endif
    </div>

    {{-- TEK EKRAN YÖNETİCİ ÖZETİ — 4 KPI & AKSİYON KARTI --}}
    @php
        $po = $this->portalOzeti;
        $uyum = $po['uyumluluk'];
        $kritik = $po['kritik_tehlike'];
        $teb = $po['bekleyen_teblig'];
        $yak = $po['yaklasan'];
        $uyumRenk = $uyum['yuzde'] >= 80 ? '#059669' : ($uyum['yuzde'] >= 50 ? '#D97706' : '#DC2626');
    @endphp
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.85rem">
        {{-- 1. Uyumluluk Puanı (%) --}}
        <div style="{{ $kart }};border-left:4px solid {{ $uyumRenk }};display:flex;flex-direction:column;justify-content:space-between;gap:.45rem;min-width:0">
            <div class="isyeri-kpi-baslik">
                <div style="{{ $etiket }};min-width:0">Uyumluluk Puanı</div>
                <span class="isyeri-kpi-rozet" style="font-size:.72rem;font-weight:700;padding:.14rem .55rem;border-radius:999px;white-space:nowrap;background:{{ $uyum['yuzde'] >= 80 ? '#ECFDF5' : ($uyum['yuzde'] >= 50 ? '#FFFBEB' : '#FEF2F2') }};color:{{ $uyumRenk }}">
                    {{ $uyum['yuzde'] >= 80 ? 'İyi' : ($uyum['yuzde'] >= 50 ? 'Takipte' : 'Öncelikli') }}
                </span>
            </div>
            <div style="font-size:1.85rem;font-weight:800;line-height:1.1;color:{{ $uyumRenk }}">%{{ $uyum['yuzde'] }}</div>
            <div style="height:6px;border-radius:999px;background:#E2E8F0;overflow:hidden">
                <div style="height:100%;width:{{ max(0, min(100, $uyum['yuzde'])) }}%;background:{{ $uyumRenk }};border-radius:999px"></div>
            </div>
            <div style="font-size:.75rem;color:#64748B">
                DÖF: <strong style="color:#334155">{{ $uyum['kapali_dof'] }}/{{ $uyum['toplam_dof'] }}</strong> ·
                Tebliğ: <strong style="color:#334155">{{ $uyum['onayli_teblig'] }}/{{ $uyum['toplam_teblig'] }}</strong>
            </div>
        </div>

        {{-- 2. Açık Hayati / Kritik Tehlikeler --}}
        <div style="{{ $kart }};border-left:4px solid {{ $kritik['sayi'] > 0 ? '#EA580C' : '#059669' }};display:flex;flex-direction:column;justify-content:space-between;gap:.45rem;min-width:0">
            <div class="isyeri-kpi-baslik">
                <div style="{{ $etiket }};min-width:0">Açık Hayati / Kritik Tehlikeler</div>
                @if ($kritik['sayi'] > 0)
                    <span class="isyeri-kpi-rozet isyeri-rozet-dolgu" style="font-size:.72rem;font-weight:700;padding:.14rem .55rem;border-radius:999px;white-space:nowrap;background:#EA580C;color:#FFFFFF">Acil Müdahale</span>
                @endif
            </div>
            <div style="font-size:1.85rem;font-weight:800;line-height:1.1;color:{{ $kritik['sayi'] > 0 ? '#EA580C' : '#059669' }}">{{ $kritik['sayi'] }}</div>
            <div style="font-size:.75rem;color:#64748B">
                Toplam açık DÖF: <strong style="color:#334155">{{ $kritik['acik_dof'] }}</strong>
                @if ($kritik['onay_bekleyen'] > 0)
                    · Onayda: <strong style="color:#D97706">{{ $kritik['onay_bekleyen'] }}</strong>
                @endif
            </div>
            <div>
                <a href="{{ $kritik['url'] }}" style="font-size:.78rem;font-weight:700;color:#EA580C;text-decoration:none">Açık DÖF'leri Gör →</a>
            </div>
        </div>

        {{-- 3. Bekleyen Tebliğler --}}
        <div style="{{ $kart }};border-left:4px solid {{ $teb['sayi'] > 0 ? '#DC2626' : '#334155' }};display:flex;flex-direction:column;justify-content:space-between;gap:.45rem;min-width:0">
            <div class="isyeri-kpi-baslik">
                <div style="{{ $etiket }};min-width:0">Bekleyen Tebliğler</div>
                @if ($teb['hayati_sayi'] > 0)
                    <span class="isyeri-kpi-rozet" style="font-size:.72rem;font-weight:700;padding:.14rem .55rem;border-radius:999px;white-space:nowrap;background:#FEE2E2;color:#991B1B">{{ $teb['hayati_sayi'] }} Hayati</span>
                @endif
            </div>
            <div style="font-size:1.85rem;font-weight:800;line-height:1.1;color:{{ $teb['sayi'] > 0 ? '#DC2626' : '#0F172A' }}">{{ $teb['sayi'] }}</div>
            <div style="font-size:.75rem;color:#64748B">
                {{ $teb['sayi'] > 0 ? 'Onayınızı bekleyen resmi İSG tebliği bulunuyor.' : 'Onay bekleyen resmi tebliğ bulunmuyor.' }}
            </div>
            <div>
                <x-filament::button size="xs" :color="$teb['sayi'] > 0 ? 'accent' : 'gray'" icon="heroicon-o-check-badge" tag="a" :href="$teb['url']">
                    İncele ve Onayla
                </x-filament::button>
            </div>
        </div>

        {{-- 4. Yaklaşan Tarihler (30 Gün — KVKK Güvenli: Sadece Sayı/Tarih) --}}
        <div style="{{ $kart }};border-left:4px solid {{ $yak['toplam'] > 0 ? '#D97706' : '#334155' }};display:flex;flex-direction:column;justify-content:space-between;gap:.45rem;min-width:0">
            <div class="isyeri-kpi-baslik">
                <div style="{{ $etiket }};min-width:0">Yaklaşan Tarihler (30 Gün)</div>
                @if ($yak['en_yakin_tarih'])
                    <span class="isyeri-kpi-rozet" style="font-size:.72rem;font-weight:600;color:#64748B;white-space:nowrap">En yakın: {{ $yak['en_yakin_tarih'] }}</span>
                @endif
            </div>
            <div style="font-size:1.85rem;font-weight:800;line-height:1.1;color:{{ $yak['toplam'] > 0 ? '#D97706' : '#0F172A' }}">{{ $yak['toplam'] }}</div>
            <div style="font-size:.75rem;color:#64748B">
                Periyodik: <strong style="color:#334155">{{ $yak['periyodik'] }}</strong> ·
                Eğitim: <strong style="color:#334155">{{ $yak['egitim'] }}</strong> ·
                Muayene: <strong style="color:#334155">{{ $yak['muayene'] }}</strong>
            </div>
            <div style="display:flex;gap:.75rem;flex-wrap:wrap">
                <a href="{{ $yak['teknik_url'] }}" style="font-size:.76rem;font-weight:600;color:#334155;text-decoration:none">Teknik Takip →</a>
                <a href="{{ $yak['egitim_saglik_url'] }}" style="font-size:.76rem;font-weight:600;color:#334155;text-decoration:none">Eğitim &amp; Muayene →</a>
            </div>
        </div>
    </div>

    {{-- KOMPAKT İŞYERİ SAYILARI --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:.75rem">
        @foreach ([['Aktif çalışan', $oz['calisan'], '#334155'], ['Evrak', $oz['evrak'], '#0F172A'], ['Aktif iş izni', $oz['aktif_izin'], '#059669']] as [$ad, $sayi, $renk])
            <div style="{{ $kart }};border-left:4px solid {{ $renk }};padding:.7rem 1rem">
                <div style="font-size:.73rem;color:#64748B;font-weight:600">{{ $ad }}</div>
                <div style="font-size:1.35rem;font-weight:800;color:{{ $renk }}">{{ $sayi }}</div>
            </div>
        @endforeach
    </div>

    {{-- 6331 YASAL SÜRE UYARILARI (30 GÜN KALA SARI / SÜRESİ GEÇMİŞ KIRMIZI) [H2] --}}
    @php
        $uyarilar = $this->sureUyarilari;
        $kirmiziSayi = count(array_filter($uyarilar, fn ($u) => $u['seviye'] === 'kirmizi'));
    @endphp
    @if ($uyarilar !== [])
        <div style="{{ $kart }};border-left:4px solid {{ $kirmiziSayi > 0 ? '#DC2626' : '#D97706' }}">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap;margin-bottom:.55rem">
                <div style="font-weight:700;color:#0F172A">6331 Sayılı Kanun Periyodik Süre Uyarıları ({{ count($uyarilar) }})</div>
                <span class="isyeri-kpi-rozet" style="font-size:.73rem;font-weight:700;padding:.15rem .55rem;border-radius:999px;white-space:nowrap;background:{{ $kirmiziSayi > 0 ? '#FEE2E2' : '#FEF3C7' }};color:{{ $kirmiziSayi > 0 ? '#991B1B' : '#92400E' }}">
                    {{ $kirmiziSayi > 0 ? $kirmiziSayi.' acil / süresi dolmuş' : '30 gün içinde yenilenecek' }}
                </span>
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.55rem">
                @foreach ($uyarilar as $u)
                    <div style="border-radius:8px;padding:.55rem .75rem;border:1px solid {{ $u['seviye'] === 'kirmizi' ? '#FCA5A5' : '#FCD34D' }};background:{{ $u['seviye'] === 'kirmizi' ? '#FEF2F2' : '#FFFBEB' }}">
                        <div style="font-weight:700;font-size:.82rem;color:{{ $u['seviye'] === 'kirmizi' ? '#991B1B' : '#92400E' }}">{{ $u['baslik'] }}</div>
                        <div style="font-size:.76rem;color:#334155;margin-top:.15rem">{{ $u['detay'] }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- RESMİ İSG TEBLİĞLERİ (SHA-256 + IP LOGLU TEK TEBLİĞ KUTUSU) --}}
    @if ($this->bekleyenTebligler->isNotEmpty())
        <div style="{{ $kart }};border-left:4px solid #DC2626">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:.6rem;flex-wrap:wrap;margin-bottom:.5rem">
                <div>
                    <div style="font-weight:700;color:#0F172A">Onayınızı Bekleyen Resmi İSG Tebliğleri ({{ $this->bekleyenTebligler->count() }})</div>
                    <div style="font-size:.8rem;color:#64748B">Tüm tebliğler SHA-256 bütünlük kodu ve değiştirilemez IP/zaman damgasıyla İşveren Tebliğ Kutusu'nda saklanır.</div>
                </div>
                <x-filament::button size="sm" color="danger" icon="heroicon-o-inbox-arrow-down" tag="a" :href="\App\Filament\Isyeri\Pages\IsyeriTebligleri::getUrl()">
                    Tebliğ Kutusuna Git →
                </x-filament::button>
            </div>
            @foreach ($this->bekleyenTebligler as $t)
                <div style="display:flex;gap:.6rem;align-items:center;flex-wrap:wrap;border-top:1px solid rgb(107 114 128 / .15);padding:.55rem 0">
                    <div style="flex:1;min-width:14rem">
                        <div style="font-weight:600;font-size:.87rem;color:#0F172A">
                            <span style="color:{{ $t->hayatiTehlikeMi() ? '#DC2626' : '#1D4ED8' }}">{{ $t->teblig_no }}</span> · {{ $t->title }}
                        </div>
                        <div style="font-size:.75rem;color:#64748B">
                            {{ $t->kategoriEtiketi() }} · Gönderim: {{ \App\Models\Teblig::trTarihSaat($t->sent_at) }}
                            @if ($t->due_date) · Termin: <strong>{{ $t->due_date->format('d.m.Y') }}</strong>@endif
                        </div>
                    </div>
                    <x-filament::button size="xs" :color="$t->hayatiTehlikeMi() ? 'danger' : 'warning'" icon="heroicon-o-check-badge" tag="a" :href="\App\Filament\Isyeri\Pages\IsyeriTebligleri::getUrl(['teblig' => $t->id])">
                        İncele ve Tebellüğ Et
                    </x-filament::button>
                </div>
            @endforeach
        </div>
    @endif

    {{-- AÇIK DÖF / SAHA BULGULARI — KAPANIŞ KANITI GÖNDER (F1) --}}
    @if ($this->acikBulgular->isNotEmpty())
        <div style="{{ $kart }};border-left:4px solid #DC2626">
            <div style="font-weight:700;margin-bottom:.2rem">Açık DÖF &amp; Saha Bulguları ({{ $this->acikBulgular->count() }})</div>
            <div style="font-size:.8rem;color:rgb(107 114 128);margin-bottom:.6rem">
                Giderilen uygunsuzluklar için fotoğraf veya belge yükleyip İSG uzmanınızın onayına gönderebilirsiniz.
            </div>
            @foreach ($this->acikBulgular as $b)
                <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap;border-top:1px solid rgb(107 114 128 / .15);padding:.6rem 0">
                    <div style="flex:1;min-width:15rem">
                        <div style="font-weight:600;font-size:.87rem">
                            <span style="color:#dc2626">{{ $b->bulgu_no }}</span> · {{ \Illuminate\Support\Str::limit($b->uygunsuzluk, 120) }}
                        </div>
                        <div style="font-size:.75rem;color:rgb(107 114 128);margin-top:.15rem">
                            @if ($b->kontrol_hiyerarsisi)
                                <span style="padding:.05rem .4rem;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-weight:600">{{ $b->kontrolHiyerarsisiEtiketi() }}</span> ·
                            @endif
                            Termin: <strong style="color:{{ $b->terminGectiMi() ? '#dc2626' : 'inherit' }}">{{ $b->termin?->format('d.m.Y') ?: 'Belirtilmedi' }}</strong>
                            @if ($b->sorumlu) · Sorumlu: {{ $b->sorumlu }}@endif
                        </div>
                        @if ($b->onayBekliyorMu())
                            @php $kanitZamani = ($b->submitted_for_approval_at ?? $b->isveren_kapanis_talebi_at)?->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i'); @endphp
                            <div style="font-size:.75rem;color:#b45309;font-weight:600;margin-top:.2rem">
                                ⏳ {{ $kanitZamani ? $kanitZamani.' tarihinde kanıt gönderildi' : 'Kanıt gönderildi' }} — İSG uzmanı onayı bekleniyor.
                            </div>
                        @elseif (! empty($b->isveren_ret_gecmisi))
                            @php $sonRet = collect($b->isveren_ret_gecmisi)->last(); @endphp
                            <div style="font-size:.75rem;color:#dc2626;font-weight:600;margin-top:.2rem">
                                ↩ Uzman Revizyon Talebi ({{ $sonRet['tarih'] ?? '' }}): {{ $sonRet['neden'] ?? '' }}
                            </div>
                        @endif
                    </div>
                    @if ($b->isverenKanitYukleyebilirMi())
                        <x-filament::button size="sm" :color="$b->reddedildiMi() ? 'warning' : 'accent'" icon="heroicon-o-camera" wire:click="mountAction('dofKanitGonder', { id: {{ $b->id }} })">
                            {{ $b->reddedildiMi() ? 'Yeni Kanıt Gönder' : 'Giderildi — Uzman Onayına Gönder' }}
                        </x-filament::button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- PERSONEL --}}
    <div style="{{ $kart }}">
        <div style="font-weight:700;margin-bottom:.6rem">Personel</div>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">
            <x-filament::button color="gray" icon="heroicon-o-document-text" wire:click="personelListesi">Personel Listesi (PDF)</x-filament::button>
            <x-filament::button color="gray" icon="heroicon-o-table-cells" wire:click="personelDosyasi">Personel Dosyası — Eğitim ve Sağlık (Excel)</x-filament::button>
        </div>
    </div>

    {{-- EVRAKLAR --}}
    <div style="{{ $kart }}">
        <div style="display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;margin-bottom:.6rem">
            <div style="font-weight:700;flex:1">İSG Evrakları</div>
            @if ($this->evraklar)
                <x-filament::button icon="heroicon-o-archive-box-arrow-down" wire:click="tumunuIndir">Tümünü İndir (ZIP)</x-filament::button>
            @endif
        </div>

        @if (! $this->evraklar)
            <p style="font-size:.85rem;color:rgb(107 114 128)">Henüz hazırlanmış evrak yok. İSG uzmanınız evrak hazırladıkça burada görünecek.</p>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.85rem">
                    <tr>
                        <th style="text-align:left;padding:.45rem .5rem;border-bottom:1px solid rgb(107 114 128 / .3)">Evrak</th>
                        <th style="text-align:left;padding:.45rem .5rem;border-bottom:1px solid rgb(107 114 128 / .3);white-space:nowrap">Tarih</th>
                        <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                    </tr>
                    @foreach ($this->evraklar as $e)
                        <tr style="border-bottom:1px solid rgb(107 114 128 / .12)">
                            <td style="padding:.45rem .5rem">{{ $e['tip'] }}</td>
                            <td style="padding:.45rem .5rem;white-space:nowrap;color:rgb(75 85 99)">{{ $e['tarih']->format('d.m.Y') }}</td>
                            <td style="padding:.45rem .5rem;text-align:right">
                                <x-filament::button size="xs" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="evrakIndir('{{ addslashes($e['anahtar']) }}')">PDF</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif
    </div>

    <p style="font-size:.75rem;color:rgb(107 114 128)">
        Bu sayfa yalnız görüntüleme içindir. Evraklarda değişiklik veya yeni evrak için İSG uzmanınızla iletişime geçin.
        Personel dosyası kişisel veri içerir; KVKK kapsamında yalnız yetkili kişilerle paylaşınız.
    </p>
</x-filament-panels::page>
