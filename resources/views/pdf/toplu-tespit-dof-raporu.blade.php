<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 18px 24px 28px 24px; }
    * { font-family: DejaVu Sans, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { margin: 0; color: #0F172A; font-size: 9.2px; line-height: 1.32; }

    .baslik { width: 100%; text-align: center; border-bottom: 3px double #0F172A; padding-bottom: 6px; margin: 0 0 8px; }
    .baslik h1 { font-size: 14.5px; margin: 0 0 2px; letter-spacing: .25px; color: #0F172A; }
    .baslik .firma { font-size: 11px; font-weight: bold; color: #1E3A8A; }
    .baslik .alt { font-size: 8.2px; color: #475569; margin-top: 2px; }

    table.kunye { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 8.6px; margin: 0 0 8px; }
    table.kunye td { border: 1px solid #94A3B8; padding: 3.5px 6px; vertical-align: top; }
    table.kunye td.e { background: #F1F5F9; font-weight: bold; width: 14%; color: #1E293B; }

    table.kpi { width: 100%; border-collapse: separate; border-spacing: 6px 0; table-layout: fixed; margin: 0 -6px 9px; }
    table.kpi td { border: 1px solid #CBD5E1; border-radius: 4px; padding: 5px 6px; text-align: center; background: #F8FAFC; }
    table.kpi .sayi { font-size: 13px; font-weight: bold; color: #0F172A; }
    table.kpi .etiket { font-size: 7.4px; color: #475569; margin-top: 1px; }
    table.kpi td.kritik { border-color: #FCA5A5; background: #FEF2F2; }
    table.kpi td.kritik .sayi { color: #991B1B; }
    table.kpi td.acik { border-color: #FCD34D; background: #FFFBEB; }
    table.kpi td.acik .sayi { color: #92400E; }
    table.kpi td.kapali { border-color: #86EFAC; background: #F0FDF4; }
    table.kpi td.kapali .sayi { color: #166534; }

    .bolum-baslik {
        background: #1E3A8A;
        color: #FFFFFF;
        font-size: 9.6px;
        font-weight: bold;
        padding: 4.5px 8px;
        margin: 10px 0 4px;
        border-radius: 3px;
        page-break-after: avoid;
    }

    table.liste { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 8.2px; margin: 0 0 6px; }
    table.liste thead { display: table-header-group; }
    table.liste tr { page-break-inside: avoid; }
    table.liste th, table.liste td { border: 1px solid #94A3B8; padding: 3.5px 5px; text-align: left; vertical-align: top; word-wrap: break-word; }
    table.liste thead th { background: #E2E8F0; color: #0F172A; font-size: 8.4px; text-align: center; vertical-align: middle; }
    table.liste td.sira { text-align: center; font-weight: bold; }
    table.liste td.orta { text-align: center; }
    table.liste td.foto { text-align: center; color: #64748B; font-size: 7.2px; }
    table.liste img.satir-foto { width: 100%; max-height: 44px; }

    .oncelik-kritik { color: #991B1B; background: #FEE2E2; font-weight: bold; text-align: center; }
    .oncelik-yuksek { color: #9A3412; background: #FFEDD5; font-weight: bold; text-align: center; }
    .oncelik-orta { color: #854D0E; background: #FEF9C3; font-weight: bold; text-align: center; }
    .oncelik-dusuk { color: #166534; background: #DCFCE7; font-weight: bold; text-align: center; }
    .gecikti { color: #991B1B; font-weight: bold; }
    .kapali-etiket { color: #166534; font-weight: bold; }
    .dayanak { font-size: 7.3px; color: #475569; font-style: italic; }

    .yasal-not {
        margin-top: 8px;
        padding: 6px 8px;
        border: 1px solid #CBD5E1;
        background: #F8FAFC;
        border-radius: 3px;
        font-size: 7.8px;
        color: #334155;
        page-break-inside: avoid;
    }

    table.imza { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 12px; page-break-inside: avoid; }
    table.imza td { width: 33.33%; padding: 0 18px; text-align: center; vertical-align: top; font-size: 8.6px; line-height: 1.35; }
    table.imza .cizgi { height: 28px; border-bottom: 1px solid #0F172A; margin-bottom: 4px; }
    table.imza .ad { font-weight: bold; font-size: 9.2px; }
    table.imza .kucuk { color: #475569; font-size: 7.6px; }

    .foto-sayfa { page-break-before: always; }
    .foto-sayfa-alt { font-size: 9px; font-weight: bold; color: #1E293B; margin: 0 0 6px; text-align: center; }
    table.foto-izgara { width: 100%; border-collapse: separate; border-spacing: 6px; table-layout: fixed; }
    table.foto-izgara td.foto-kart { width: 25%; border: 1px solid #94A3B8; border-radius: 4px; padding: 5px; vertical-align: top; background: #FAFAFA; }
    table.foto-izgara td.foto-bos { width: 25%; border: none; background: transparent; }
    .foto-kutu { text-align: center; background: #FFFFFF; border: 1px solid #E2E8F0; padding: 3px; margin-bottom: 4px; height: 190px; }
    .foto-kutu img { max-width: 100%; max-height: 184px; width: auto; height: auto; display: block; margin: 0 auto; }
    .foto-baslik { font-size: 7.8px; font-weight: bold; color: #0F172A; margin-bottom: 2px; }
    .foto-aciklama { font-size: 7.2px; color: #334155; line-height: 1.25; }
    .bos-kutu { border: 1px dashed #94A3B8; padding: 14px; text-align: center; color: #475569; font-size: 9px; margin: 8px 0; }
</style>
</head>
<body>
@php
    $uzman = \App\Support\FirmaImza::uzman($firma);
    $hekim = \App\Support\FirmaImza::hekim($firma);
    $isveren = \App\Support\FirmaImza::isveren($firma);
@endphp

@include('pdf.partials.mehse-antet-serit')

<div class="baslik">
    <h1>TOPLU İSG TESPİT, ÖNERİ VE DÖF İLETİM RAPORU</h1>
    <div class="firma">{{ $firma->unvan }}</div>
    <div class="alt">Rapor No: {{ $rapor_no }} · Düzenleme Tarihi: {{ $rapor_tarihi }} · Kapsam: {{ $kapsam_etiketi }}</div>
</div>

<table class="kunye">
    <tr>
        <td class="e">İşyeri Unvanı</td><td>{{ $firma->unvan }}</td>
        <td class="e">SGK Sicil / NACE</td><td>{{ $firma->sgk_sicil_no ?: '—' }} / {{ $firma->nace_kodu ?: '—' }}</td>
    </tr>
    <tr>
        <td class="e">Tehlike Sınıfı</td><td>{{ $firma->tehlikeSinifiEtiketi() }}</td>
        <td class="e">İşveren / Vekili</td><td>{{ $isveren ?: '—' }}</td>
    </tr>
    <tr>
        <td class="e">İş Güvenliği Uzmanı</td><td>{{ ! empty($uzman['ad']) ? $uzman['ad'].' ('.($uzman['kisa_unvan'] ?? 'İGU').')' : ($uzman['unvan'] ?? 'İş Güvenliği Uzmanı') }}{{ ! empty($uzman['belge_no']) ? ' · Belge: '.$uzman['belge_no'] : '' }}</td>
        <td class="e">İşyeri Hekimi</td><td>{{ ! empty($hekim['ad']) ? $hekim['ad'].(! empty($hekim['belge_no']) ? ' · Belge: '.$hekim['belge_no'] : '') : '—' }}</td>
    </tr>
</table>

<table class="kpi">
    <tr>
        <td>
            <div class="sayi">{{ $ozet['toplam_tespit'] }}</div>
            <div class="etiket">Tespit &amp; Öneri Maddesi</div>
        </td>
        <td>
            <div class="sayi">{{ $ozet['toplam_dof'] }}</div>
            <div class="etiket">Toplam DÖF Maddesi</div>
        </td>
        <td class="acik">
            <div class="sayi">{{ $ozet['acik_dof'] }}@if ($ozet['geciken_dof'] > 0) <span style="font-size:8.5px;color:#991B1B">({{ $ozet['geciken_dof'] }} geciken)</span>@endif</div>
            <div class="etiket">Açık / Takip DÖF</div>
        </td>
        <td class="kapali">
            <div class="sayi">{{ $ozet['kapali_dof'] }} (%{{ $ozet['kapanma_orani'] }})</div>
            <div class="etiket">Kapatılan DÖF (Arşiv)</div>
        </td>
        <td class="kritik">
            <div class="sayi">{{ $ozet['kritik_yuksek'] }}</div>
            <div class="etiket">Kritik &amp; Yüksek Öncelikli</div>
        </td>
    </tr>
</table>

@if ($ozet['toplam_kayit'] === 0)
    <div class="bos-kutu">
        Seçilen filtre kapsamında bu işyeri için hazırlanmış tespit, öneri veya DÖF kaydı bulunmamaktadır.
    </div>
@endif

{{-- BÖLÜM 1: TESPİT VE ÖNERİ DEFTERİ KAYITLARI --}}
@if ($tespitler !== [])
    <div class="bolum-baslik">1. TESPİT VE ÖNERİ DEFTERİ KAYITLARI ({{ count($tespitler) }} Madde)</div>
    <table class="liste">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th style="width:11%">Tarih / Tür</th>
                <th style="width:33%">Tespit Edilen Husus &amp; Yasal Dayanak</th>
                <th style="width:9%">Öncelik</th>
                <th style="width:34%">Öneri / Alınacak Koruyucu Tedbir</th>
                <th style="width:9%">Foto</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($tespitler as $t)
                <tr>
                    <td class="sira">{{ $t['sira'] }}</td>
                    <td class="orta">
                        <strong>{{ $t['tarih'] }}</strong><br>
                        <span style="font-size:7.2px;color:#475569">{{ $t['tur'] }}</span>
                    </td>
                    <td>
                        {{ $t['tespit'] }}
                        @if ($t['dayanak'] !== '')
                            <br><span class="dayanak">Dayanak: {{ $t['dayanak'] }}</span>
                        @endif
                    </td>
                    <td class="oncelik-{{ $t['oncelik'] }}">{{ $t['oncelik_etiketi'] }}</td>
                    <td>{!! nl2br(e($t['oneri'])) !!}</td>
                    <td class="foto">
                        @if ($t['foto'])
                            <img class="satir-foto" src="{{ $t['foto'] }}">
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- BÖLÜM 2: DÜZELTİCİ VE ÖNLEYİCİ FAALİYET (DÖF) KAYITLARI --}}
@if ($dofler !== [])
    <div class="bolum-baslik">2. DÜZELTİCİ VE ÖNLEYİCİ FAALİYET (DÖF) KAYITLARI ({{ count($dofler) }} Madde)</div>
    <table class="liste">
        <thead>
            <tr>
                <th style="width:3.5%">#</th>
                <th style="width:11.5%">Belge No / Alan</th>
                <th style="width:24%">Tespit / Uygunsuzluk</th>
                <th style="width:8%">Öncelik</th>
                <th style="width:22%">Öneri / Düzeltici Faaliyet</th>
                <th style="width:10%">Sorumlu</th>
                <th style="width:8%">Termin</th>
                <th style="width:6.5%">Durum</th>
                <th style="width:6.5%">Foto</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($dofler as $d)
                <tr>
                    <td class="sira">{{ $d['sira'] }}</td>
                    <td>
                        <strong>{{ $d['belge_no'] }}</strong><br>
                        <span style="font-size:7.2px;color:#475569">{{ $d['alan_bolge'] }}</span><br>
                        <span style="font-size:7px;color:#64748B">{{ $d['rapor_tarihi'] }}</span>
                    </td>
                    <td>
                        {{ $d['tespit'] }}
                        @if ($d['kok_neden'] !== '')
                            <br><span class="dayanak"><strong>Kök Neden:</strong> {{ $d['kok_neden'] }}</span>
                        @endif
                        @if ($d['dayanak'] !== '')
                            <br><span class="dayanak">Dayanak: {{ $d['dayanak'] }}</span>
                        @endif
                    </td>
                    <td class="oncelik-{{ $d['oncelik'] }}">{{ $d['oncelik_etiketi'] }}</td>
                    <td>{!! nl2br(e($d['oneri'])) !!}</td>
                    <td>{{ $d['sorumlu'] }}</td>
                    <td class="orta {{ $d['gecikti'] ? 'gecikti' : '' }}">
                        {{ $d['termin'] }}
                        @if ($d['gecikti'])
                            <br><span style="font-size:6.8px">GECİKTİ</span>
                        @endif
                    </td>
                    <td class="orta {{ $d['kapali'] ? 'kapali-etiket' : '' }}">
                        {{ $d['durum_etiketi'] }}
                        @if ($d['kapanis_tarihi'])
                            <br><span style="font-size:6.8px;color:#475569">{{ $d['kapanis_tarihi'] }}</span>
                        @endif
                    </td>
                    <td class="foto">
                        @if ($d['foto'])
                            <img class="satir-foto" src="{{ $d['foto'] }}">
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- BÖLÜM 3: BAĞIMSIZ SAHA GÖZLEM BULGULARI --}}
@if ($bagimsiz_bulgular !== [])
    <div class="bolum-baslik">3. DİĞER SAHA GÖZLEM BULGULARI ({{ count($bagimsiz_bulgular) }} Kayıt)</div>
    <table class="liste">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th style="width:12%">Bulgu No / Bölüm</th>
                <th style="width:32%">Tespit Edilen Uygunsuzluk</th>
                <th style="width:9%">Öncelik</th>
                <th style="width:24%">Önerilen Aksiyon</th>
                <th style="width:10%">Termin / Durum</th>
                <th style="width:9%">Foto</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($bagimsiz_bulgular as $b)
                <tr>
                    <td class="sira">{{ $b['sira'] }}</td>
                    <td>
                        <strong>{{ $b['bulgu_no'] }}</strong><br>
                        <span style="font-size:7.2px;color:#475569">{{ $b['bolum'] }}</span><br>
                        <span style="font-size:7px;color:#64748B">{{ $b['tarih'] }}</span>
                    </td>
                    <td>{{ $b['uygunsuzluk'] }}</td>
                    <td class="oncelik-{{ $b['oncelik'] }}">{{ $b['oncelik_etiketi'] }}</td>
                    <td>{!! nl2br(e($b['oneri'])) !!}</td>
                    <td class="orta">
                        {{ $b['termin'] }}<br>
                        <span class="{{ $b['kapali'] ? 'kapali-etiket' : '' }}">{{ $b['durum_etiketi'] }}</span>
                    </td>
                    <td class="foto">
                        @if ($b['foto'])
                            <img class="satir-foto" src="{{ $b['foto'] }}">
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<div class="yasal-not">
    <strong>Yasal Dayanak ve İşveren Bildirim Notu:</strong>
    İşbu toplu rapor, 6331 sayılı İş Sağlığı ve Güvenliği Kanunu'nun 4., 8. ve 10. maddeleri ile ISO 45001 m.10.2 kapsamında işyerinde tespit edilen uygunsuzlukların, önerilen koruyucu tedbirlerin ve düzeltici/önleyici faaliyetlerin (DÖF) işverene toplu olarak iletilmesi ve termin takibinin yapılması amacıyla düzenlenmiştir. Hayati tehlike arz eden hususlar derhal giderilmeli, diğer maddeler belirtilen termin tarihlerine kadar kapatılarak kanıtlarıyla kayıt altına alınmalıdır.
</div>

<table class="imza">
    <tr>
        <td>
            <div class="cizgi"></div>
            <div class="ad">{{ ! empty($uzman['ad']) ? $uzman['ad'] : '.............................' }}</div>
            <div>{{ $uzman['unvan'] ?? 'İş Güvenliği Uzmanı' }}</div>
            @if (! empty($uzman['belge_no']))<div class="kucuk">Belge No: {{ $uzman['belge_no'] }}</div>@endif
            <div class="kucuk">(Hazırlayan / İleten — İmza &amp; Kaşe)</div>
        </td>
        <td>
            <div class="cizgi"></div>
            <div class="ad">{{ ! empty($hekim['ad']) ? $hekim['ad'] : '.............................' }}</div>
            <div>İşyeri Hekimi</div>
            @if (! empty($hekim['belge_no']))<div class="kucuk">Belge No: {{ $hekim['belge_no'] }}</div>@endif
            <div class="kucuk">(Bilgi / Görüş — İmza &amp; Kaşe)</div>
        </td>
        <td>
            <div class="cizgi"></div>
            <div class="ad">{{ $isveren ?: '.............................' }}</div>
            <div>İşveren / İşveren Vekili</div>
            <div class="kucuk">Teslim Aldım — Tarih: ..../..../202.. (İmza &amp; Kaşe)</div>
        </td>
    </tr>
</table>

{{-- FOTOĞRAF KANITLARI EK SAYFALARI --}}
@if ($fotograflari_dahil_et && $fotograflar !== [])
    @php
        $fotoSayfalari = array_chunk($fotograflar, 8);
        $toplamSayfa = count($fotoSayfalari);
        $toplamFoto = count($fotograflar);
    @endphp
    @foreach ($fotoSayfalari as $sayfaIndex => $sayfaFotolari)
        @php $satirlar = array_chunk($sayfaFotolari, 4); @endphp
        <div class="foto-sayfa">
            <div class="baslik">
                <h1>TOPLU İSG TESPİT, ÖNERİ VE DÖF İLETİM RAPORU — FOTOĞRAF KANITLARI</h1>
                <div class="firma">{{ $firma->unvan }}</div>
            </div>
            <div class="foto-sayfa-alt">
                FOTOĞRAF KANITLARI ({{ $sayfaIndex + 1 }} / {{ $toplamSayfa }}) · Toplam {{ $toplamFoto }} Fotoğraf
            </div>
            <table class="foto-izgara">
                @foreach ($satirlar as $satir)
                    <tr>
                        @foreach ($satir as $f)
                            <td class="foto-kart">
                                <div class="foto-kutu">
                                    <img src="{{ $f['yol'] }}">
                                </div>
                                <div class="foto-baslik">
                                    KANIT #{{ $f['no'] }} · {{ $f['kaynak'] }}
                                </div>
                                <div class="foto-aciklama">
                                    {{ \Illuminate\Support\Str::limit($f['tespit'], 110) }}
                                </div>
                            </td>
                        @endforeach
                        @for ($bos = count($satir); $bos < 4; $bos++)
                            <td class="foto-bos"></td>
                        @endfor
                    </tr>
                @endforeach
            </table>
        </div>
    @endforeach
@endif

</body>
</html>
