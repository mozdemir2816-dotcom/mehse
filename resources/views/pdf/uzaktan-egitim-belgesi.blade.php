<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
{{-- Ek-2 TEMEL EĞİTİM BELGESİ — Çalışanların İSG Eğitimlerinin Usul ve Esasları
     Hakkında Yönetmelik (RG 02.04.2026) örneğiyle birebir: sol ön yüz, sağ arka yüz. --}}
<style>
    * { font-family: "DejaVu Sans", sans-serif; }
    @page { margin: 22px 26px; }
    body { margin: 0; color: #111; font-size: 9.5px; }
    .ek { text-align: right; font-weight: bold; font-size: 11px; }
    .baslik { text-align: center; font-weight: bold; font-size: 13px; margin: 2px 0 6px; }
    table.sayfa { width: 100%; border-collapse: collapse; }
    table.sayfa > tbody > tr > td { vertical-align: top; border: 1px solid #000; padding: 0; }
    .on { width: 52%; padding: 8px 12px !important; line-height: 1.55; }
    .arka { width: 48%; }
    .yuz { font-size: 9px; padding: 2px 4px; border-bottom: 1px solid #000; }
    table.konu { width: 100%; border-collapse: collapse; }
    table.konu td { border-bottom: 1px solid #000; padding: 1.5px 4px; font-size: 8.3px; }
    table.konu td.sure { width: 44px; border-left: 1px solid #000; text-align: center; }
    table.konu tr.ana td { font-weight: bold; }
    .kutu { font-size: 11px; }
    .dolu { font-weight: bold; }
    .not { font-size: 7.5px; margin-top: 4px; }
    .alan { margin-top: 2px; }
</style>
</head>
<body>
@php
    $tehlike = $firma?->tehlike_sinifi;
    $dorduncuYuzYuze = $atama->dorduncuKonuYuzYuzeMi();
    $uzaktanBasliklar = $dorduncuYuzYuze ? '1, 2, 3' : '1, 2, 3, 4';
    $kutu = fn (bool $isaretli) => $isaretli ? '<span class="kutu dolu">☒</span>' : '<span class="kutu">☐</span>';
    $dk = $paket?->onlineSureDk() ?? 0;   // videolar + ön test + final (20.11.2026)
    $dersSaati = (int) config('isg.uzaktan_egitim.ders_saati_dk', 45);
    $egitimci = $atama->atayan;
    $egitimciUnvan = $egitimci ? config('isg.uzman_unvanlari.'.$egitimci->unvan, '') : '';
    $tarih = $atama->tamamlandi_at?->format('d.m.Y') ?? '../../....';
    // Eğiticiler (08.11.2026): İGU (teknik konular) + işyeri hekimi (sağlık konuları).
    $igu = $firma?->igu;
    $iguAd = $igu?->ad_soyad ?? $egitimci?->name;
    $iguNo = $igu?->sertifika_no;
    $ihAd = $atama->ih_ad_soyad ?? $firma?->isyeriHekimi?->ad_soyad;
    $ihNo = $atama->ih_belge_no ?? $firma?->isyeriHekimi?->sertifika_no;
    // Firma ayarları (16.11.2026): eğitici adı/unvanı, kaşe, logo ve çalışan imza alanı.
    $ayar = $firma ? \App\Models\UzaktanEgitimFirmaAyari::firmaIcin($firma->id) : null;
    $iguAd = $ayar?->egitici_igu_ad ?: $iguAd;
    $ihAd = $atama->ih_ad_soyad ?: ($ayar?->egitici_hekim_ad ?: $ihAd);
    $iguUnvan = $ayar?->egitici_igu_unvan ?: 'İş Güvenliği Uzmanı';
    $ihUnvan = $ayar?->egitici_hekim_unvan ?: 'İşyeri Hekimi';
    $iguKase = ($ayar?->kase_bas ?? false) ? \App\Models\UzaktanEgitimFirmaAyari::gorselVeri($firma?->igu?->kase_gorseli ?: $firma?->user?->kase_gorseli) : null;
    $ihKase = ($ayar?->kase_bas ?? false) ? \App\Models\UzaktanEgitimFirmaAyari::gorselVeri($firma?->isyeriHekimi?->kase_gorseli) : null;
    $logo = in_array($ayar?->logo_konumu, ['sol', 'sag'], true) ? \App\Models\UzaktanEgitimFirmaAyari::gorselVeri($firma?->logo) : null;
    // Konu başlığı bazında fiilen izlenen net süre (dk) — Ek-1 1/2/3.
    $atama->loadMissing('ilerlemeler.ders');
    $konuDk = $atama->ilerlemeler->groupBy(fn ($il) => (int) ($il->ders?->modul ?? 0))->map(fn ($g) => (int) round($g->sum('izlenen_sn') / 60));
    $netDk = (int) $konuDk->sum();
    $belgeTur = $atama->egitim_turu === 'ilk_defa' ? 'ilk_defa' : 'yenileme';
    // 23.11.2026: 4 saatlik yenileme paketinde kalan süre her sınıfta yüz yüze — paket türüyle hesaplanır.
    $yuzYuzeSaat = $atama->paket?->egitim_turu === 'yenileme'
        ? $atama->paket->gerekenSure((string) $tehlike, $belgeTur)['yuz_yuze_saat']
        : ($dorduncuYuzYuze ? \App\Models\EgitimPaketi::gerekenUzaktanSure((string) $tehlike, $belgeTur, $belgeTur)['yuz_yuze_saat'] : 0);
    $konuNo = 0;
@endphp

@php $belgeLogo = $logo ?: \App\Support\MarkaLogosu::logoDataUri(); @endphp
@if ($belgeLogo)
    <div style="text-align:{{ ($ayar?->logo_konumu ?? 'sol') === 'sag' ? 'right' : 'left' }};margin-bottom:4px"><img src="{{ $belgeLogo }}" alt="MEHSE" style="max-height:32px;max-width:135px"></div>
@endif
<div class="ek">Ek-2</div>
<div class="baslik">TEMEL EĞİTİM BELGESİ</div>

<table class="sayfa">
    <tr>
        <td class="on">
            <div style="font-size:9px">(ÖN YÜZ)</div>
            <div style="font-weight:bold;font-size:11px;margin:8px 0 12px">TEMEL EĞİTİM BELGESİ</div>

            <div>İşbu belge,</div>
            <div style="margin:8px 0">
                <strong>{{ $calisan?->ad_soyad }}</strong>@if ($calisan?->gorev) ({{ $calisan->gorev }})@endif
                @if ($calisan?->tc)<br><span style="font-size:8.5px;color:#333">T.C. Kimlik No: {{ $calisan->tc }}</span>@endif
                adına
            </div>

            <div style="text-indent:24px;text-align:justify">
                Çalışanların İş Sağlığı ve Güvenliği Eğitimlerinin Usul ve Esasları Hakkında Yönetmelik kapsamında
                <strong>{{ $iguAd ?? '—' }}</strong> (İş Güvenliği Uzmanı)@if ($ihAd) ve <strong>{{ $ihAd }}</strong> (İşyeri Hekimi)@endif tarafından
                <strong>{{ $tarih }}</strong> tarihinde gerçekleştirilen temel eğitim sonunda düzenlenmiştir.
            </div>

            @php
                $duzenlemeCarbon = $atama->tamamlandi_at ?? $atama->updated_at ?? now();
                $gecerlilikYil = match ($tehlike) {
                    'cok_tehlikeli' => 1,
                    'tehlikeli' => 2,
                    default => 3,
                };
                $gecerlilikTarihi = $duzenlemeCarbon->copy()->addYears($gecerlilikYil)->format('d.m.Y');
            @endphp
            <div style="margin-top:14px">
                <div class="alan">Belge düzenlenme tarihi: <strong>{{ $duzenlemeCarbon->format('d.m.Y') }}</strong> &nbsp;·&nbsp; Geçerlilik tarihi: <strong>{{ $gecerlilikTarihi }}</strong></div>
                <div class="alan">Eğitimin süresi: <strong>{{ intdiv($dk, 60) }} saat {{ $dk % 60 }} dk</strong> (≈ {{ round($dk / max(1, $dersSaati), 1) }} ders saati, uzaktan)@if ($yuzYuzeSaat) + <strong>{{ $yuzYuzeSaat }} ders saati yüz yüze</strong>@if ($dorduncuYuzYuze) (4. konu dahil)@endif @endif</div>
                <div class="alan">Fiilen izlenen net uzaktan süre: <strong>{{ intdiv($netDk, 60) }} saat {{ $netDk % 60 }} dk</strong></div>
                <div class="alan">
                    Eğitimin türü: İlk defa verilen temel eğitim {!! $kutu($atama->egitim_turu === 'ilk_defa') !!}
                    <div style="padding-left:62px">Tekrar verilen temel eğitim {!! $kutu($atama->egitim_turu === 'yenileme') !!}</div>
                </div>
                <div class="alan">
                    Eğitimin şekli: Uzaktan {!! $kutu(true) !!} (Başlık {{ $uzaktanBasliklar }})
                    <div style="padding-left:62px">Yüz yüze {!! $kutu($yuzYuzeSaat > 0 || $dorduncuYuzYuze) !!} (Başlık {{ $dorduncuYuzYuze ? '4 — ayrıca yüz yüze verilir' : ($yuzYuzeSaat > 0 ? 'pratik / yüz yüze tamamlama' : '……') }})</div>
                </div>
                <div class="alan">Eğiticilerin adı soyadı ve unvanı:</div>
                <div class="alan" style="padding-left:10px">— <strong>{{ $iguAd }}</strong>, {{ $iguUnvan }}@if ($egitimciUnvan && ! $igu) ({{ $egitimciUnvan }})@endif @if ($iguNo) · Belge no: {{ $iguNo }}@endif @if ($atama->igu_onay_at) · onay {{ $atama->igu_onay_at->format('d.m.Y') }}@endif</div>
                @if ($ihAd)
                    <div class="alan" style="padding-left:10px">— <strong>{{ $ihAd }}</strong>, {{ $ihUnvan }} @if ($ihNo) · Diploma / belge no: {{ $ihNo }}@endif @if ($atama->ih_onay_at) · onay {{ $atama->ih_onay_at->format('d.m.Y') }}@endif</div>
                @endif
                <div class="alan">Eğiticilerin imzası:</div>
                @if ($iguKase || $ihKase)
                    <div class="alan">
                        @if ($iguKase)<img src="{{ $iguKase }}" style="max-height:46px;max-width:120px;margin-right:10px">@endif
                        @if ($ihKase)<img src="{{ $ihKase }}" style="max-height:46px;max-width:120px">@endif
                    </div>
                @endif
            </div>

            <div style="margin-top:18px">
                <div class="alan">Çalışanın işyerinin unvanı: <strong>{{ $firma?->unvan }}</strong></div>
                <div class="alan">İşverenin/işveren vekilinin adı soyadı: <strong>{{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '') }}</strong></div>
                <div class="alan">İşveren/işveren vekilinin imzası:</div>
                @if ($ayar?->calisan_imza_alani)
                    <div class="alan" style="margin-top:14px">Çalışanın imzası: ..................................................</div>
                @endif
            </div>

            <div style="margin-top:22px;font-size:7.5px;color:#444">
                Uzaktan eğitim kaydı: {{ $paket?->ad }} · sınav puanı {{ $sinav?->puan ?? '—' }}
                @if ($atama->on_test_puani !== null) · ön test {{ $atama->on_test_puani }} @endif
                · belge no UE-{{ $atama->id }}
            </div>
            <table style="margin-top:8px;border:0"><tr>
                <td style="border:0;padding:0;width:62px"><img src="{{ \App\Support\UzaktanEgitimBelgesiUretici::qr($atama) }}" style="width:58px;height:58px"></td>
                <td style="border:0;padding:0 0 0 6px;font-size:7.5px;color:#444;vertical-align:middle">
                    Belge doğrulama: QR kodu okutun ya da<br>{{ preg_replace('~^https?://~', '', $atama->dogrulamaUrl()) }}
                </td>
            </tr></table>
        </td>

        <td class="arka">
            <div class="yuz">(ARKA YÜZ)</div>
            <table class="konu">
                <tr class="ana"><td>EĞİTİM KONULARI</td><td class="sure">SÜRE</td></tr>
                @foreach (config('isg.uzaktan_egitim.ek1_konulari') as $baslik => $maddeler)
                    @php($konuNo++)
                    <tr class="ana"><td>{{ $baslik }}</td><td class="sure">{{ ($konuDk[$konuNo] ?? 0) ? $konuDk[$konuNo].' dk' : '' }}</td></tr>
                    @foreach ($maddeler as $m)
                        <tr><td>{{ $m }}</td><td class="sure"></td></tr>
                    @endforeach
                @endforeach
                <tr class="ana"><td>ÖLÇME VE DEĞERLENDİRME (ön test + final sınavı)</td><td class="sure">{{ \App\Models\EgitimPaketi::sinavSureDk() }} dk</td></tr>
                <tr><td>Seviye tespit (ön test)</td><td class="sure">{{ \App\Models\EgitimPaketi::sinavSureDk('on_test') }} dk</td></tr>
                <tr><td>Final sınavı</td><td class="sure">{{ \App\Models\EgitimPaketi::sinavSureDk('final') }} dk</td></tr>
                <tr class="ana"><td>{{ config('isg.uzaktan_egitim.ek1_dorduncu_baslik') }}</td><td class="sure">{{ $yuzYuzeSaat ? $yuzYuzeSaat.' ders saati (yüz yüze)' : (($konuDk[4] ?? 0) ? $konuDk[4].' dk' : '') }}</td></tr>
                <tr><td>{{ config('isg.uzaktan_egitim.ek1_dorduncu_a') }} {!! $kutu($dorduncuYuzYuze) !!}@if ($dorduncuYuzYuze) <em>(yüz yüze verilir)</em>@endif</td><td class="sure"></td></tr>
                <tr><td>{{ config('isg.uzaktan_egitim.ek1_dorduncu_b') }} {!! $kutu($tehlike === 'az_tehlikeli') !!}</td><td class="sure"></td></tr>
            </table>
        </td>
    </tr>
</table>
<div class="not">* İşveren, Ek-2'de yer alan temel eğitimin dördüncü konu başlığını tehlike sınıfına uygun şekilde a) veya b) seçeneğini işaretler ve varsa ilave konuları da ekler.</div>
</body>
</html>
