@php
    $firma = $this->firma;
    $v = $this->veri;
    $kart = 'border:1px solid rgb(107 114 128 / .22);border-radius:.85rem;padding:1rem 1.15rem;background:var(--fi-body-bg, transparent)';
    $tehlikeRenk = match ($firma?->tehlike_sinifi) {
        'cok_tehlikeli' => 'background:rgb(220 38 38 / .12);color:#b91c1c;border:1px solid rgb(220 38 38 / .28)',
        'tehlikeli' => 'background:rgb(217 119 6 / .12);color:#b45309;border:1px solid rgb(217 119 6 / .28)',
        default => 'background:rgb(21 128 61 / .12);color:#15803d;border:1px solid rgb(21 128 61 / .28)',
    };
    $rozetStil = fn (string $renk) => match ($renk) {
        'success' => 'background:rgb(21 128 61 / .12);color:#15803d',
        'warning' => 'background:rgb(217 119 6 / .12);color:#b45309',
        'danger' => 'background:rgb(220 38 38 / .12);color:#b91c1c',
        'info' => 'background:rgb(37 99 235 / .12);color:#1d4ed8',
        default => 'background:rgb(107 114 128 / .12);color:rgb(107 114 128)',
    };
@endphp

<x-filament-panels::page>
    <div style="display:flex;flex-direction:column;gap:1.15rem">

        {{-- ÜST FİRMA ÇUBUĞU VE AÇILIR FİRMA MENÜSÜ --}}
        <div style="border:1.5px solid rgb(15 118 110 / .55);border-radius:.85rem;padding:.65rem .95rem;display:flex;align-items:center;justify-content:space-between;gap:.75rem;flex-wrap:wrap">
            <div style="display:flex;align-items:center;gap:.6rem;flex:1;min-width:220px">
                <a href="{{ \App\Filament\Resources\Firmas\FirmaResource::getUrl('index') }}"
                    style="font-size:.78rem;font-weight:600;color:rgb(15 118 110);text-decoration:none;white-space:nowrap">← Firmalar</a>
                <span style="color:rgb(107 114 128 / .4)">|</span>
                <select wire:model.live="firmaId"
                    style="flex:1;max-width:28rem;padding:.4rem .65rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.88rem;font-weight:700">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            @if ($firma)
                <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
                    <x-filament::button size="sm" color="primary" outlined icon="heroicon-o-bars-3" wire:click="$toggle('menuAcik')">
                        {{ $menuAcik ? 'Menüyü Kapat' : 'Firma Menüsü ▾' }}
                    </x-filament::button>
                    @unless (auth()->user()?->hekimMi())
                        <x-filament::button tag="a" size="sm" color="success" outlined icon="heroicon-o-users"
                            :href="\App\Filament\Pages\FirmaCalisanlari::getUrl(['firma' => $firma->id])">
                            Çalışan Listesi
                        </x-filament::button>
                        <x-filament::button tag="a" size="sm" color="warning" outlined icon="heroicon-o-wrench-screwdriver"
                            :href="\App\Filament\Pages\FirmaEkipmanlari::getUrl(['firma' => $firma->id])">
                            Ekipman Listesi
                        </x-filament::button>
                        <x-filament::button tag="a" size="sm" color="info" outlined icon="heroicon-o-beaker"
                            :href="\App\Filament\Pages\FirmaKimyasallari::getUrl(['firma' => $firma->id])">
                            Kimyasal Envanter
                        </x-filament::button>
                        <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-pencil-square"
                            :href="\App\Filament\Resources\Firmas\FirmaResource::getUrl('edit', ['record' => $firma])">
                            Firma Bilgileri
                        </x-filament::button>
                    @else
                        <x-filament::button tag="a" size="sm" color="success" outlined icon="heroicon-o-users"
                            :href="\App\Filament\Resources\Calisans\CalisanResource::getUrl('index')">
                            Çalışan Listesi
                        </x-filament::button>
                        <x-filament::button tag="a" size="sm" color="info" outlined icon="heroicon-o-heart"
                            :href="\App\Filament\Pages\SaglikGozetimi::getUrl(['firma' => $firma->id])">
                            Sağlık Muayeneleri
                        </x-filament::button>
                    @endunless
                </div>
            @endif
        </div>

        {{-- AÇILIR KATEGORİZE FİRMA MENÜSÜ --}}
        @if ($firma && $menuAcik)
            <div style="{{ $kart }};border-color:rgb(15 118 110 / .45)">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:1rem">
                    @foreach ($this->firmaMenusu as $grup => $linkler)
                        <div>
                            <div style="font-size:.72rem;font-weight:800;letter-spacing:.05em;text-transform:uppercase;color:rgb(15 118 110);margin-bottom:.45rem">{{ $grup }}</div>
                            <div style="display:flex;flex-direction:column;gap:.25rem">
                                @foreach ($linkler as $lnk)
                                    <a href="{{ $lnk['url'] }}"
                                        style="font-size:.82rem;padding:.3rem .5rem;border-radius:.4rem;text-decoration:none;color:inherit;border:1px solid transparent"
                                        onmouseover="this.style.background='rgb(15 118 110 / .08)'"
                                        onmouseout="this.style.background='transparent'">
                                        → {{ $lnk['ad'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if (! $firma || ! $v)
            <div style="{{ $kart }};text-align:center;padding:2rem;color:rgb(107 114 128)">
                Firma çalışma alanını görüntülemek için yukarıdan bir firma seçin.
            </div>
        @else
            {{-- FİRMA BAŞLIĞI & DENETİM DOSYASI İNDİR --}}
            <div style="{{ $kart }}">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap">
                    <div>
                        <h1 style="font-size:1.55rem;font-weight:800;margin:0 0 .45rem;letter-spacing:-.01em">{{ $firma->unvan }}</h1>
                        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.55rem .9rem;font-size:.83rem;color:rgb(107 114 128)">
                            <span style="{{ $tehlikeRenk }};font-size:.75rem;font-weight:700;padding:.15rem .55rem;border-radius:.4rem">{{ $v['sinif_etiket'] }}</span>
                            <span><strong>Sicil:</strong> {{ $firma->sgk_sicil_no ?: '—' }}</span>
                            <span><strong>NACE:</strong> {{ $firma->nace_kodu ?: '—' }}</span>
                            <span><strong>Kayıt:</strong> {{ $firma->created_at?->format('d.m.Y') ?? '—' }}</span>
                            <span><strong>İGU:</strong> {{ $firma->igu?->ad_soyad ?: 'Atanmamış' }}</span>
                            <span><strong>Hekim:</strong> {{ $firma->isyeriHekimi?->ad_soyad ?: 'Atanmamış' }}</span>
                        </div>
                    </div>
                    <div style="display:flex;gap:.45rem;flex-wrap:wrap">
                        @php
                            $waEksikler = collect($v['yukumlulukler'])->where('durum', '!=', 'tam')->where('durum', '!=', 'muaf')->pluck('baslik')->take(6)->implode(', ');
                            $waMetin = "Merhaba, {$firma->unvan} İSG durum özeti (".now()->format('d.m.Y')."):\n"
                                ."• Mevzuat uyumu: {$v['kpi']['tamamlanan_yukumluluk']}/{$v['kpi']['toplam_yukumluluk']}\n"
                                ."• Açık saha bulgusu: {$v['kpi']['acik_bulgu']}\n"
                                .($waEksikler ? "• Öncelikli eksikler: {$waEksikler}\n" : "• Tüm temel mevzuat kalemleri günceldir.\n")
                                .'— MEHSE İSG';
                            $waTel = preg_replace('/\D/', '', (string) ($firma->telefon ?? ''));
                            if (strlen($waTel) === 10) { $waTel = '90'.$waTel; } elseif (strlen($waTel) === 11 && str_starts_with($waTel, '0')) { $waTel = '9'.$waTel; }
                            $waUrl = 'https://wa.me/'.($waTel ?: '').'?text='.rawurlencode($waMetin);
                        @endphp
                        <x-filament::button tag="a" size="sm" color="success" outlined icon="heroicon-o-chat-bubble-left-ellipsis" :href="$waUrl" target="_blank">
                            WhatsApp Özeti
                        </x-filament::button>
                        <x-filament::button size="sm" color="info" outlined icon="heroicon-o-document-chart-bar" wire:click="isverenKarnesiIndir">
                            İşveren Karnesi (PDF)
                        </x-filament::button>
                        <x-filament::button tag="a" size="sm" color="gray" outlined icon="heroicon-o-shield-check"
                            :href="\App\Filament\Pages\ErisimDefteri::getUrl(['firma' => $firma->id])">
                            Erişim Defteri
                        </x-filament::button>
                    </div>
                </div>

                <div style="margin-top:.95rem;padding-top:.85rem;border-top:1px solid rgb(107 114 128 / .16);display:flex;align-items:center;gap:.9rem;flex-wrap:wrap">
                    <x-filament::button size="md" color="primary" outlined icon="heroicon-o-archive-box-arrow-down" wire:click="denetimDosyasiIndir" wire:loading.attr="disabled">
                        Denetim dosyası indir (ZIP)
                    </x-filament::button>
                    <p style="margin:0;font-size:.78rem;color:rgb(107 114 128);flex:1;min-width:240px;line-height:1.5">
                        Risk değerlendirmesi, SGP/SGD, acil durum planı ve krokisi, Sivil Savunma, PKD, kimyasal, yıllık plan/rapor,
                        eğitim, periyodik kontrol, açık DÖF, olay/kaza ve kurul tutanakları + <strong>SHA-256 doğrulama listesi</strong>;
                        KVKK m.6 gereği <strong>sağlık kayıtları hariç</strong>.
                    </p>
                </div>
            </div>

            {{-- 5 BÜYÜK KPI KARTI --}}
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:.75rem">
                <a href="{{ \App\Filament\Pages\FirmaIsgDosyasi::getUrl(['firma' => $firma->id]) }}" style="{{ $kart }};text-decoration:none;color:inherit">
                    <div style="font-size:1.7rem;font-weight:800;line-height:1.1">{{ $v['kpi']['belge_sayisi'] }}</div>
                    <div style="font-size:.8rem;color:rgb(107 114 128);margin-top:.25rem">Belge / Çalışma</div>
                </a>
                <div style="{{ $kart }};cursor:pointer" wire:click="$toggle('mevzuatAcik')">
                    <div style="font-size:1.7rem;font-weight:800;line-height:1.1;color:{{ $v['kpi']['tamamlanan_yukumluluk'] >= 10 ? 'var(--mt-basari, #15803d)' : 'var(--mt-uyari, #b45309)' }}">
                        {{ $v['kpi']['tamamlanan_yukumluluk'] }} / {{ $v['kpi']['toplam_yukumluluk'] }}
                    </div>
                    <div style="font-size:.8rem;color:rgb(107 114 128);margin-top:.25rem">Mevzuat Uyumu (14 kalem)</div>
                </div>
                <a href="{{ \App\Filament\Pages\FirmaCalisanlari::getUrl(['firma' => $firma->id]) }}" style="{{ $kart }};text-decoration:none;color:inherit">
                    <div style="font-size:1.45rem;font-weight:800;line-height:1.25">
                        @if ($v['kpi']['calisan_aktif'] > 0)
                            {{ $v['kpi']['calisan_aktif'] }}
                        @else
                            {{ $v['kpi']['calisan_bildirilen'] }} <span style="font-size:.82rem;font-weight:600;color:rgb(107 114 128)">(yalnız sayı)</span>
                        @endif
                    </div>
                    <div style="font-size:.8rem;color:rgb(107 114 128);margin-top:.25rem">Çalışan</div>
                </a>
                <a href="{{ \App\Filament\Pages\FirmaEkipmanlari::getUrl(['firma' => $firma->id]) }}" style="{{ $kart }};text-decoration:none;color:inherit">
                    <div style="font-size:1.7rem;font-weight:800;line-height:1.1">{{ $v['kpi']['ekipman'] }}</div>
                    <div style="font-size:.8rem;color:rgb(107 114 128);margin-top:.25rem">Ekipman</div>
                </a>
                <a href="{{ \App\Filament\Pages\FirmaKimyasallari::getUrl(['firma' => $firma->id]) }}" style="{{ $kart }};text-decoration:none;color:inherit">
                    <div style="font-size:1.7rem;font-weight:800;line-height:1.1">{{ $v['kpi']['kimyasal'] }}</div>
                    <div style="font-size:.8rem;color:rgb(107 114 128);margin-top:.25rem">Kimyasal Madde</div>
                </a>
            </div>

            {{-- İLK ADIMLAR (X/6) KURULUM REHBERİ --}}
            <div style="{{ $kart }}">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.65rem;flex-wrap:wrap;gap:.4rem">
                    <div style="font-weight:800;font-size:.95rem">İlk adımlar · {{ $v['ilk_adim_tamam'] }}/6</div>
                    <div style="font-size:.76rem;color:rgb(107 114 128)">Temel firma kurulumunu tamamlayarak vade takibini başlatın</div>
                </div>
                <div style="height:6px;border-radius:999px;background:rgb(107 114 128 / .18);overflow:hidden;margin-bottom:.8rem">
                    <div style="height:100%;width:{{ round(($v['ilk_adim_tamam'] / 6) * 100) }}%;background:rgb(15 118 110);transition:width .3s"></div>
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(195px,1fr));gap:.5rem">
                    @foreach ($v['ilk_adimlar'] as $adim)
                        <a href="{{ $adim['url'] }}"
                            style="display:flex;align-items:center;gap:.55rem;padding:.55rem .7rem;border-radius:.6rem;text-decoration:none;color:inherit;
                                border:1px solid {{ $adim['tamam'] ? 'rgb(21 128 61 / .35)' : 'rgb(107 114 128 / .24)' }};
                                background:{{ $adim['tamam'] ? 'rgb(21 128 61 / .06)' : 'transparent' }}">
                            <span style="width:1.35rem;height:1.35rem;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;font-size:.75rem;font-weight:800;flex:none;
                                background:{{ $adim['tamam'] ? 'var(--mt-basari, #15803d)' : 'rgb(107 114 128 / .18)' }};color:{{ $adim['tamam'] ? '#fff' : 'inherit' }}">
                                {{ $adim['tamam'] ? '✓' : $adim['no'] }}
                            </span>
                            <div style="min-width:0">
                                <div style="font-size:.82rem;font-weight:700">{{ $adim['baslik'] }}</div>
                                <div style="font-size:.72rem;color:rgb(107 114 128)">{{ $adim['dayanak'] }}</div>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>

            {{-- AÇILIR/KAPANIR İSG GÖSTERGELERİ & AYLIK HİZMET SÜRESİ --}}
            <div style="{{ $kart }}">
                <button type="button" wire:click="$toggle('gostergelerAcik')"
                    style="width:100%;display:flex;justify-content:space-between;align-items:center;background:none;border:none;cursor:pointer;padding:0;color:inherit;text-align:left">
                    @php
                        $iguHedefDk = max(1, (int) $v['sureler']['igu_dk']);
                        $gercekDk = (int) $v['sureler']['bu_ay_ziyaret_dk'];
                        $eksikDk = max(0, $iguHedefDk - $gercekDk);
                        $dkYuzde = min(100, (int) round(($gercekDk / $iguHedefDk) * 100));
                    @endphp
                    <div>
                        <span style="font-weight:800;font-size:.95rem">📊 İSG Göstergeleri &amp; Aylık Hizmet Süresi</span>
                        <span style="font-size:.76rem;color:rgb(107 114 128);margin-left:.45rem">
                            Bu ay: <strong style="color:{{ $eksikDk === 0 ? 'var(--mt-basari, #15803d)' : 'var(--mt-uyari, #b45309)' }}">{{ $gercekDk }} / {{ $v['sureler']['igu_dk'] }} dk (%{{ $dkYuzde }})</strong>
                            @if ($eksikDk > 0) · {{ $eksikDk }} dk eksik @else · ✓ Yasal süre tamam @endif
                            · {{ $v['sureler']['bu_ay_ziyaret'] }} ziyaret/denetim
                        </span>
                    </div>
                    <span style="font-size:.82rem;color:rgb(107 114 128)">{{ $gostergelerAcik ? '▲ Gizle' : '▼ Aç' }}</span>
                </button>
                @if ($gostergelerAcik)
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:.6rem;margin-top:.85rem;padding-top:.75rem;border-top:1px solid rgb(107 114 128 / .15)">
                        <div style="padding:.6rem .75rem;border-radius:.55rem;border:1px solid rgb(107 114 128 / .2)">
                            <div style="font-size:.72rem;color:rgb(107 114 128)">İGU Asgari Süre ({{ $v['sureler']['igu_oran'] }} dk/kişi)</div>
                            <div style="font-size:1.1rem;font-weight:800">{{ $v['sureler']['igu_metin'] }} / ay</div>
                        </div>
                        <div style="padding:.6rem .75rem;border-radius:.55rem;border:1px solid rgb(107 114 128 / .2)">
                            <div style="font-size:.72rem;color:rgb(107 114 128)">Hekim Asgari Süre ({{ $v['sureler']['hekim_oran'] }} dk/kişi)</div>
                            <div style="font-size:1.1rem;font-weight:800">{{ $v['sureler']['hekim_metin'] }} / ay</div>
                        </div>
                        <div style="padding:.6rem .75rem;border-radius:.55rem;border:1px solid rgb(107 114 128 / .2)">
                            <div style="font-size:.72rem;color:rgb(107 114 128)">DSP Zorunluluğu</div>
                            <div style="font-size:1.1rem;font-weight:800">{{ $v['sureler']['dsp_metin'] }}</div>
                        </div>
                        <div style="padding:.6rem .75rem;border-radius:.55rem;border:1px solid rgb(107 114 128 / .2)">
                            <div style="font-size:.72rem;color:rgb(107 114 128)">Açık Saha Bulgusu / DÖF</div>
                            <div style="font-size:1.1rem;font-weight:800;color:{{ $v['kpi']['acik_bulgu'] > 0 ? 'var(--mt-tehlike-koyu, #b91c1c)' : 'var(--mt-basari, #15803d)' }}">{{ $v['kpi']['acik_bulgu'] }} açık · {{ $v['kpi']['dof'] }} DÖF</div>
                        </div>
                        <div style="padding:.6rem .75rem;border-radius:.55rem;border:1px solid rgb(107 114 128 / .2)">
                            <div style="font-size:.72rem;color:rgb(107 114 128)">İş Kazası / Ramak Kala</div>
                            <div style="font-size:1.1rem;font-weight:800">{{ $v['kpi']['kaza_olay'] }} kayıt</div>
                        </div>
                    </div>
                @endif
            </div>

            {{-- AÇILIR/KAPANIR 14 KALEM MEVZUAT YÜKÜMLÜLÜKLERİ --}}
            <div style="{{ $kart }}">
                <button type="button" wire:click="$toggle('mevzuatAcik')"
                    style="width:100%;display:flex;justify-content:space-between;align-items:center;background:none;border:none;cursor:pointer;padding:0;color:inherit;text-align:left">
                    <div>
                        <span style="font-weight:800;font-size:.95rem">⚖️ Mevzuat Yükümlülükleri ({{ count($v['yukumlulukler']) }} kalem)</span>
                        <span style="font-size:.76rem;color:rgb(107 114 128);margin-left:.45rem">
                            {{ $v['sinif_etiket'] }} · {{ $v['calisan'] }} çalışan için otomatik hesaplanır
                        </span>
                    </div>
                    <span style="font-size:.82rem;color:rgb(107 114 128)">{{ $mevzuatAcik ? '▲ Gizle' : '▼ Aç' }}</span>
                </button>

                @if ($mevzuatAcik)
                    <div style="overflow-x:auto;margin-top:.85rem">
                        <table style="width:100%;border-collapse:collapse;font-size:.81rem">
                            <thead>
                                <tr style="text-align:left;border-bottom:1px solid rgb(107 114 128 / .22);color:rgb(107 114 128);font-size:.72rem;text-transform:uppercase">
                                    <th style="padding:.45rem .5rem;width:4%">#</th>
                                    <th style="padding:.45rem .5rem;width:20%">Yükümlülük</th>
                                    <th style="padding:.45rem .5rem">Yasal Gereklilik</th>
                                    <th style="padding:.45rem .5rem;width:19%">Mevcut Durum</th>
                                    <th style="padding:.45rem .5rem;width:20%">Yönetmelik Dayanağı</th>
                                    <th style="padding:.45rem .5rem;width:6%"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($v['yukumlulukler'] as $y)
                                    @php
                                        $durumRenk = match ($y['durum']) {
                                            'tam' => 'success',
                                            'eksik' => 'danger',
                                            'muaf' => 'gray',
                                            default => 'info',
                                        };
                                    @endphp
                                    <tr style="border-bottom:1px solid rgb(107 114 128 / .12)">
                                        <td style="padding:.5rem;color:rgb(107 114 128);font-weight:700">{{ $y['no'] }}</td>
                                        <td style="padding:.5rem;font-weight:700">{{ $y['baslik'] }}</td>
                                        <td style="padding:.5rem">{{ $y['gereklilik'] }}</td>
                                        <td style="padding:.5rem">
                                            <span style="{{ $rozetStil($durumRenk) }};font-size:.73rem;font-weight:700;padding:.15rem .5rem;border-radius:999px;display:inline-block">
                                                {{ $y['durum_metin'] }}
                                            </span>
                                        </td>
                                        <td style="padding:.5rem;font-size:.74rem;color:rgb(107 114 128)">{{ $y['dayanak'] }}</td>
                                        <td style="padding:.5rem;text-align:right;white-space:nowrap">
                                            <a href="{{ $y['url'] }}" style="font-size:.75rem;font-weight:700;color:rgb(15 118 110);text-decoration:none">Aç →</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- ÇALIŞMALARIN DURUMU (18 MODÜL KARTI) --}}
            <div>
                <div style="font-weight:800;font-size:1rem;margin-bottom:.65rem">Çalışmaların durumu</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(265px,1fr));gap:.75rem">
                    @foreach ($v['calismalar'] as $c)
                        <a href="{{ $c['url'] }}"
                            style="{{ $kart }};text-decoration:none;color:inherit;display:flex;flex-direction:column;gap:.35rem;transition:border-color .15s"
                            onmouseover="this.style.borderColor='rgb(15 118 110 / .65)'"
                            onmouseout="this.style.borderColor='rgb(107 114 128 / .22)'">
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem">
                                <div>
                                    <div style="font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:rgb(107 114 128)">{{ $c['kategori'] }}</div>
                                    <div style="font-size:.92rem;font-weight:800;margin-top:.1rem">{{ $c['baslik'] }}</div>
                                </div>
                                <span style="{{ $rozetStil($c['durum_renk']) }};font-size:.72rem;font-weight:700;padding:.15rem .5rem;border-radius:999px;white-space:nowrap">
                                    {{ $c['durum_etiket'] }}
                                </span>
                            </div>
                            <div style="font-size:.76rem;color:rgb(107 114 128);line-height:1.4">{{ $c['ozet'] }}</div>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
