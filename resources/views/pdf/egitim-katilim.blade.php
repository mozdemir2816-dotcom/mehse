<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0; }
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 8px; }
    /* alt-şerit position:fixed olduğundan her sayfada tekrarlar; içerik onun
       üstünde kalsın diye alta boşluk bırakılır (kaşe/imza büyüyünce bu da büyütüldü). */
    .sayfa { padding: 12px 20px 102px; }

    .baslik { text-align: center; border-bottom: 2px double #111; padding-bottom: 3px; margin-bottom: 5px; }
    .baslik img { max-height: 32px; float: left; }
    .baslik h1 { font-size: 13px; margin: 0; }
    .baslik div { font-size: 8px; }

    .kunye { width: 100%; border-collapse: collapse; font-size: 7.5px; margin-bottom: 4px; }
    .kunye td { border: 1px solid #999; padding: 2px 5px; }
    .kunye td.e { background: #f0f0f0; font-weight: bold; width: 12%; }

    table.secim { width: 100%; border-collapse: collapse; font-size: 7.5px; margin-bottom: 5px; }
    table.secim td { border: 1px solid #999; padding: 2.5px 5px; }
    table.secim td.e { background: #f0f0f0; font-weight: bold; width: 12%; }
    .kutu { display: inline-block; width: 8px; height: 8px; border: 1px solid #333; text-align: center; line-height: 7px; font-size: 8px; margin: 0 2px 0 6px; }
    .kutu:first-child, td .kutu:first-of-type { margin-left: 0; }

    table.grid { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
    table.grid > tr > td { width: 50%; vertical-align: top; padding: 0; }
    .blok { border: 1px solid #999; margin-bottom: 3px; page-break-inside: avoid; }
    .blok.l { margin-right: 3px; }
    .blok.r { margin-left: 3px; }
    .blok h3 { background: #ecf0f1; margin: 0; padding: 2px 5px; font-size: 7.3px; border-bottom: 1px solid #999; }
    .blok ol { margin: 2px 6px 2px; padding-left: 12px; font-size: 6.7px; line-height: 1.22; }
    .blok ol li { margin: 0; }
    .blok.ozel ol { font-size: 8px; margin: 5px 12px; line-height: 1.4; }
    .dk { color: #666; font-weight: normal; }

    .lt { font-weight: bold; font-size: 8px; margin: 4px 0 2px; }
    table.katilim { width: 100%; border-collapse: collapse; font-size: 7.8px; }
    table.katilim th, table.katilim td { border: 1px solid #999; padding: 1.5px 5px; text-align: left; }
    table.katilim th { background: #f0f0f0; font-size: 7.3px; }
    table.katilim td { height: 14px; }

    .alt-serit { position: fixed; left: 20px; right: 20px; bottom: 8px; background: #fff; }
    table.imza { width: 100%; border-collapse: collapse; }
    table.imza td { width: 50%; vertical-align: top; border: 1px solid #999; padding: 4px 7px; font-size: 8px; text-align: center; }
    table.imza .rol { font-weight: bold; margin-bottom: 1px; }
    table.imza .ad { margin-bottom: 2px; }
    table.imza .kase { height: 50px; }
    table.imza .kase img { max-height: 50px; max-width: 90%; }
    table.imza .imza-satir { color: #666; }

    .yasal { margin: 3px 0 0; font-size: 6.5px; color: #666; text-align: center; }
</style>
</head>
<body>

{{-- Eğitmen kaşe/imzası — position:fixed olduğu için formun HER sayfasında görünür.
     Katılımcı listesi ikinci sayfaya taşarsa da eğitmen imzası orada da olur. --}}
    @php
        $en = ($dil ?? 'tr') === 'tr_en';
        $bosFormMu = ($kayit->belge_no ?? null) === 'BOŞ FORM';
        $isverenVar = ! $bosFormMu;
        $sutunSayisi = max(1, ($isverenVar ? 1 : 0) + ($kayit->isg_uzmani_var ? 1 : 0) + ($kayit->isyeri_hekimi_var ? 1 : 0));
        $sutunGenislik = round(100 / $sutunSayisi, 2).'%';
    @endphp
    <div class="alt-serit">
        <table class="imza">
            <tr>
                @if ($kayit->isg_uzmani_var)
                    <td style="width:{{ $sutunGenislik }}">
                        <div class="rol">{{ $en ? 'Eğitimi Veren — İGU / OHS Specialist' : 'Eğitimi Veren — İş Güvenliği Uzmanı' }}</div>
                        <div class="ad">{{ $kayit->isg_uzmani_adi ?: ($kayit->isg_uzmani_ad ?: ($firma?->igu?->ad_soyad ?: '')) }}@if ($firma?->igu?->sertifika_no) ({{ $firma->igu->sertifika_no }})@endif&nbsp;</div>
                        <div class="kase">
                            @if (($imzali ?? true) && $kayit->isg_uzmani_kase && is_file(storage_path('app/public/'.$kayit->isg_uzmani_kase)))
                                <img src="{{ storage_path('app/public/'.$kayit->isg_uzmani_kase) }}">
                            @endif
                        </div>
                        <div class="imza-satir">{{ $en ? 'Kaşe / İmza · Stamp / Signature' : 'Kaşe / İmza' }}</div>
                    </td>
                @endif
                @if ($kayit->isyeri_hekimi_var)
                    <td style="width:{{ $sutunGenislik }}">
                        <div class="rol">{{ $en ? 'Eğitimi Veren — İşyeri Hekimi / Physician' : 'Eğitimi Veren — İşyeri Hekimi' }}</div>
                        <div class="ad">{{ $kayit->isyeri_hekimi_adi ?: ($kayit->isyeri_hekimi_ad ?: ($firma?->isyeriHekimi?->ad_soyad ?: '')) }}@if ($firma?->isyeriHekimi?->sertifika_no) ({{ $firma->isyeriHekimi->sertifika_no }})@endif&nbsp;</div>
                        <div class="kase">
                            @if (($imzali ?? true) && $kayit->isyeri_hekimi_kase && is_file(storage_path('app/public/'.$kayit->isyeri_hekimi_kase)))
                                <img src="{{ storage_path('app/public/'.$kayit->isyeri_hekimi_kase) }}">
                            @endif
                        </div>
                        <div class="imza-satir">{{ $en ? 'Kaşe / İmza · Stamp / Signature' : 'Kaşe / İmza' }}</div>
                    </td>
                @endif
                @if ($isverenVar)
                    <td style="width:{{ $sutunGenislik }}">
                        <div class="rol">{{ $en ? 'İşveren / Vekili · Employer' : 'İşveren / İşveren Vekili' }}</div>
                        <div class="ad">{{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '') }}&nbsp;</div>
                        <div class="kase"></div>
                        <div class="imza-satir">{{ $en ? 'Kaşe / İmza · Stamp / Signature' : 'Kaşe / İmza' }}</div>
                    </td>
                @endif
            </tr>
        </table>
        @include('pdf.partials.resmi-altbilgi', [
            'belgeNo' => $kayit->belge_no,
            'firma' => $firma,
            'sayfaNoGoster' => false,
            'dayanak' => $en ? '6331 Sayılı İSG Kanunu m.17 uyarınca düzenlenmiştir. / Issued pursuant to OHS Law No. 6331 Art. 17.' : '6331 Sayılı İş Sağlığı ve Güvenliği Kanunu Madde 17 uyarınca düzenlenmiştir.',
        ])
    </div>

<div class="sayfa">

    @php
        $sekil = $kayit->egitim_sekli ?? 'yuz_yuze';
        $formBaslik = match ($sekil) {
            'uzaktan' => $en
                ? 'UZAKTAN (ONLİNE) EĞİTİM KATILIM FORMU / ONLINE TRAINING ATTENDANCE FORM'
                : 'UZAKTAN (ONLİNE) EĞİTİM KATILIM FORMU',
            'karma' => $en
                ? 'YÜZ YÜZE TAMAMLAMA EĞİTİM KATILIM FORMU (KARMA) / FACE-TO-FACE COMPLETION FORM'
                : 'YÜZ YÜZE TAMAMLAMA EĞİTİM KATILIM FORMU (KARMA)',
            default => $en
                ? 'EĞİTİM KATILIM FORMU / TRAINING ATTENDANCE FORM'
                : 'EĞİTİM KATILIM FORMU',
        };
    @endphp

    <div class="baslik">
        @php
            $markaLogo = \App\Support\MarkaLogosu::firmaVeyaMehseDataUri($firma);
        @endphp
        @if ($gorselLogo = $markaLogo === \App\Support\MarkaLogosu::logoDataUri() ? \App\Support\MarkaLogosu::ayracliLogoDataUri() : $markaLogo)
            <img src="{{ $gorselLogo }}" alt="MEHSE">
        @endif
        <h1>{{ $formBaslik }}</h1>
        <div>{{ $firma?->unvan }}</div>
    </div>

    @php
        $ikiGun = ($kayit->sure_gun ?? 1) >= 2;
        // Ders saati / tarih boşsa elle doldurulacak noktalı yer basılır.
        $sureMetni = ($icerik['saat'] ?? null)
            ? $icerik['saat'].' Ders Saati · '.($kayit->sure_gun ?? 1).' gün'.($ikiGun ? ' (1. ve 2. gün)' : '')
            : '.......... Ders Saati';
        $gunTarihleri = collect($kayit->gun_tarihleri ?? [])->filter()
            ->map(fn ($t) => \Illuminate\Support\Carbon::parse($t)->format('d.m.Y'))->values();
        // Matbu (imzasız) çıktıda veya eğitim tarihi silinip boş bırakıldığında elle doldurulacak boşluk basılır.
        $tarihMetni = ! ($imzali ?? true)
            ? '..... / ..... / ..........'
            : ($gunTarihleri->count() > 1
                ? $gunTarihleri->map(fn ($t, $i) => ($i + 1).'. Gün: '.$t)->implode(' · ')
                : ($gunTarihleri->first() ?? $kayit->belge_tarihi?->format('d.m.Y') ?? '..... / ..... / ..........'));
        $tekrarMi = ($kayit->egitim_turu ?? 'ilk') === 'tekrar';
        $tik = fn (bool $v) => '<span class="kutu">'.($v ? 'X' : '').'</span>';
    @endphp

    <table class="kunye">
        <tr>
            <td class="e">Eğitim Konusu</td><td style="width:38%">{{ $kayit->basliklarEtiketi() }}@if (filled($kayit->is_kolu))<br><strong>İş Kolu / Grup: {{ $kayit->is_kolu }}</strong>@endif</td>
            <td class="e">Belge No</td><td>{{ $kayit->belge_no }}</td>
        </tr>
        <tr>
            <td class="e">Eğitim Yeri</td><td>{{ $kayit->egitim_yeri ?: '..............................................' }}</td>
            <td class="e">Tarih</td><td>{{ $tarihMetni }}</td>
        </tr>
        <tr>
            <td class="e">Süre</td>
            <td>{{ $sureMetni }}</td>
            <td class="e">Eğitimciler</td>
            <td>
                @if ($kayit->isg_uzmani_var) İş Güvenliği Uzmanı @endif
                @if ($kayit->isg_uzmani_var && $kayit->isyeri_hekimi_var) · @endif
                @if ($kayit->isyeri_hekimi_var) İşyeri Hekimi @endif
                @if (! $kayit->isg_uzmani_var && ! $kayit->isyeri_hekimi_var) — @endif
            </td>
        </tr>
    </table>

    <table class="secim">
        <tr>
            <td class="e">Eğitim Türü</td>
            <td>{!! $tik(! $tekrarMi) !!} İlk Defa &nbsp;&nbsp;&nbsp; {!! $tik($tekrarMi) !!} Tekrar (Yenileme)</td>
            <td class="e">Eğitim Şekli</td>
            <td>{!! $tik($sekil === 'yuz_yuze') !!} Yüz Yüze &nbsp;&nbsp; {!! $tik($sekil === 'uzaktan') !!} Uzaktan &nbsp;&nbsp; {!! $tik($sekil === 'karma') !!} Karma</td>
        </tr>
    </table>

    @if (filled($icerik['oturum_notu'] ?? null))
        <div style="border:1px solid #334155;background:#f8fafc;padding:3px 6px;margin-bottom:5px;font-size:7.2px;color:#0f172a">
            <strong>Oturum Kapsamı:</strong> {{ $icerik['oturum_notu'] }}
        </div>
    @endif

    @php
        $goster = fn (array $maddeler) => collect($maddeler)->where('dahil', true)->values();
        $sure = fn (array $maddeler) => \App\Support\EgitimIcerikOlusturucu::bolumSuresi($maddeler);
        $blok = function (string $baslik, array $maddeler, string $kenar) use ($goster, $sure, $sekil) {
            $secili = $goster($maddeler);
            if ($secili->isEmpty()) {
                $not = match ($sekil) {
                    'karma' => 'Bu bölüm uzaktan (Online / LMS) eğitim oturumunda tamamlanmıştır.',
                    'uzaktan' => 'Bu bölüm yüz yüze tamamlama oturumunda ayrı tutanak ile verilir.',
                    default => 'Bu oturumda seçili konu yok.',
                };
                return '<div class="blok '.$kenar.'"><h3>'.e($baslik).' <span class="dk">(Bu oturumda yok)</span></h3><p style="font-size:6.8px;color:#555;margin:3px 6px;font-style:italic">'.e($not).'</p></div>';
            }
            $s = $sure($maddeler);
            $html = '<div class="blok '.$kenar.'"><h3>'.e($baslik).' <span class="dk">('.$s['fiili'].'+'.$s['dinlenme'].' dk)</span></h3><ol>';
            foreach ($secili as $m) {
                $html .= '<li>'.e($m['madde']).' <span class="dk">('.$m['dakika'].')</span></li>';
            }
            return $html.'</ol></div>';
        };
    @endphp

    @if (($icerik['tip'] ?? null) === 'genel')
        <table class="grid">
            <tr>
                <td>
                    {!! $blok('Genel Konular', $icerik['genel_konular'], 'l') !!}
                    {!! $blok('Sağlık Konuları', $icerik['saglik_konulari'], 'l') !!}
                </td>
                <td>
                    {!! $blok('Teknik Konular', $icerik['teknik_konular'], 'r') !!}
                    @if ($icerik['isyerine_ozgu'] ?? null)
                        {!! $blok('İşyerine Özgü Riskler — '.$icerik['isyerine_ozgu']['sektor'], $icerik['isyerine_ozgu']['maddeler'], 'r') !!}
                    @else
                        <div class="blok r"><h3>İşyerine Özgü Riskler</h3><p style="font-size:7px;color:#888;margin:4px 8px">Sektör seçilmedi.</p></div>
                    @endif
                </td>
            </tr>
        </table>
    @else
        @php $ozelSure = $sure($icerik['maddeler'] ?? []); @endphp
        <div class="blok ozel">
            <h3>{{ $icerik['ad'] ?? $kayit->basliklarEtiketi() }} <span class="dk">(Fiili: {{ $ozelSure['fiili'] }}dk / Din: {{ $ozelSure['dinlenme'] }}dk)</span></h3>
            <ol>
                @foreach ($goster($icerik['maddeler'] ?? []) as $m)
                    <li>{{ $m['madde'] }} <span class="dk">({{ $m['dakika'] }} dk)</span></li>
                @endforeach
            </ol>
        </div>
    @endif

    @php
        $katilimcilar = $kayit->katilimcilar ?? [];
        // Sabit 24 imza satırı — tutarlı imza yeri. Katılımcı sayısı 24'ü aşarsa
        // hepsi listelenir (fazlası 2. sayfaya taşar, eğitmen imzası orada da var).
        $satirSayisi = max(count($katilimcilar), 24);
    @endphp
    <div class="lt">{{ $en ? 'Katılımcı Listesi ve İmzaları / Participant Attendance & Signatures' : 'Katılımcı Listesi ve İmzaları' }}</div>
    <table class="katilim">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th>{{ $en ? 'Ad Soyad / Full Name' : 'Ad Soyad' }}</th>
                <th style="width:13%">{{ $en ? 'T.C. / ID No' : 'T.C. No' }}</th>
                <th style="width:14%">{{ $en ? 'Görevi / Title' : 'Görevi' }}</th>
                @if ($ikiGun)
                    <th style="width:13%">{{ $en ? 'İmza (1. Gün / Day 1)' : 'İmza (1. Gün)' }}</th>
                    <th style="width:13%">{{ $en ? 'İmza (2. Gün / Day 2)' : 'İmza (2. Gün)' }}</th>
                @else
                    <th style="width:18%">{{ $en ? 'İmza / Signature' : 'İmza' }}</th>
                @endif
                {{-- Sınav puanları elle yazılır; imza yerleriyle karışmasın diye imzalardan sonra yan yana. --}}
                <th style="width:7%">{{ $en ? 'Ön / Pre' : 'Ön Test' }}</th>
                <th style="width:7%">{{ $en ? 'Son / Final' : 'Son Test' }}</th>
            </tr>
        </thead>
        <tbody>
            @for ($i = 0; $i < $satirSayisi; $i++)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $katilimcilar[$i]['ad_soyad'] ?? '' }}</td>
                    <td>{{ $katilimcilar[$i]['tc'] ?? '' }}</td>
                    <td>{{ $katilimcilar[$i]['gorev'] ?? '' }}</td>
                    <td></td>
                    @if ($ikiGun) <td></td> @endif
                    @php
                        $onTest = $katilimcilar[$i]['on_test'] ?? null;
                        $sonTest = $katilimcilar[$i]['son_test'] ?? ($katilimcilar[$i]['puan'] ?? null);
                    @endphp
                    <td style="text-align:center">{{ filled($onTest) ? $onTest : '' }}</td>
                    <td style="text-align:center">{{ filled($sonTest) ? $sonTest : '' }}</td>
                </tr>
            @endfor
        </tbody>
    </table>

    @if (! $kayit->isg_uzmani_var && ! $kayit->isyeri_hekimi_var)
        <p class="yasal">6331 Sayılı İş Sağlığı ve Güvenliği Kanunu Madde 17 uyarınca düzenlenmiştir.</p>
    @endif

</div>
</body>
</html>
