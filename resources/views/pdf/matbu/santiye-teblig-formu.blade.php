<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 16px 22px 26px 22px; }
    * { font-family: "DejaVu Sans", sans-serif; box-sizing: border-box; }
    body { margin: 0; color: #0f172a; font-size: 7.9px; line-height: 1.36; }

    /* Sabit alt bilgi şeridi */
    .alt-bilgi {
        position: fixed; left: 0; right: 0; bottom: -16px;
        border-top: 1px solid #cbd5e1; padding-top: 3px;
        font-size: 6.7px; color: #64748b;
    }

    /* Üst kurumsal antet */
    table.antet { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    table.antet td { border: 1px solid #0f294a; vertical-align: middle; }
    table.antet td.logo-hucre {
        width: 19%; background: #0f294a; color: #fff; text-align: center; padding: 6px 6px;
    }
    table.antet td.logo-hucre .logo-rozet {
        display: inline-block; background: #ffffff; border-radius: 4px; padding: 3px 6px; margin-bottom: 3px;
    }
    table.antet td.logo-hucre img { max-height: 22px; max-width: 105px; display: block; margin: 0 auto; }
    table.antet td.logo-hucre .marka-alt { font-size: 6.4px; color: #93c5fd; letter-spacing: .06em; }
    table.antet td.baslik-hucre { width: 56%; text-align: center; padding: 6px 10px; background: #fff; }
    table.antet td.baslik-hucre h1 { font-size: 10.6px; margin: 0 0 3px; color: #0f294a; line-height: 1.25; }
    table.antet td.baslik-hucre .alt { font-size: 7.4px; color: #0284c7; font-weight: bold; }
    table.antet td.meta-hucre { width: 25%; padding: 0; vertical-align: top; }
    table.meta-ic { width: 100%; border-collapse: collapse; font-size: 7.1px; }
    table.meta-ic td { border: none; border-bottom: 1px solid #cbd5e1; padding: 3px 5px; }
    table.meta-ic tr:last-child td { border-bottom: none; }
    table.meta-ic td.me { background: #f1f5f9; font-weight: bold; width: 44%; color: #1e293b; border-right: 1px solid #cbd5e1; }

    /* Bölüm başlıkları */
    .bolum {
        font-size: 8.5px; font-weight: bold; color: #0f294a;
        border-left: 3.5px solid #0d9488; background: #f0fdfa;
        padding: 3.5px 7px; margin: 8px 0 4px;
        border-bottom: 1px solid #ccfbf1;
        page-break-after: avoid;
    }

    /* Künye tablosu */
    table.kunye { width: 100%; border-collapse: collapse; margin-bottom: 6px; font-size: 7.7px; }
    table.kunye td { border: 1px solid #94a3b8; padding: 3.5px 6px; vertical-align: middle; }
    table.kunye td.e { background: #f1f5f9; font-weight: bold; width: 18%; color: #1e293b; }

    /* Amaç ve kritik uyarı */
    .amac { font-size: 7.6px; text-align: justify; margin: 0 0 5px; line-height: 1.4; }
    .uyari {
        background: #fffbeb; border: 1px solid #f59e0b; border-left: 3.5px solid #d97706;
        color: #78350f; padding: 5px 8px; font-size: 7.4px; line-height: 1.38; margin-bottom: 6px;
        page-break-inside: avoid;
    }

    /* Ana kontrol / malzeme tabloları */
    table.liste { width: 100%; border-collapse: collapse; margin-bottom: 5px; font-size: 7.4px; }
    table.liste thead { display: table-header-group; }
    table.liste tr { page-break-inside: avoid; }
    table.liste th {
        background: #0f294a; color: #fff; border: 1px solid #0f294a;
        padding: 4px 4px; text-align: left; font-size: 7.2px;
    }
    table.liste td { border: 1px solid #94a3b8; padding: 3.2px 4.5px; vertical-align: top; }
    table.liste tr.alt-grup { page-break-after: avoid; }
    table.liste tr.alt-grup td {
        background: #ecfeff; color: #0f294a; font-weight: bold;
        border-top: 1.2px solid #0d9488; border-bottom: 1.2px solid #0d9488;
        padding: 3.5px 6px; font-size: 7.4px;
    }
    .c { text-align: center; }
    .kutu { font-size: 9px; line-height: 1; }
    .ozet-serit {
        background: #f1f5f9; border: 1px solid #94a3b8; border-top: none;
        padding: 3.5px 7px; font-size: 7.4px; font-weight: bold; color: #0f294a;
        margin-top: -5px; margin-bottom: 6px;
    }
    .kucuk-not { font-size: 7.1px; color: #334155; margin: 0 0 6px; line-height: 1.38; }

    /* MYK 4 sütunlu tablo */
    table.myk { width: 100%; border-collapse: collapse; margin-bottom: 6px; font-size: 7.2px; page-break-inside: avoid; }
    table.myk th { background: #0f294a; color: #fff; border: 1px solid #0f294a; padding: 4px 5px; text-align: left; width: 25%; }
    table.myk td { border: 1px solid #94a3b8; padding: 4px 6px; vertical-align: top; line-height: 1.42; }

    /* Kat bazlı matris */
    table.kat { width: 100%; border-collapse: collapse; margin-bottom: 6px; font-size: 7.1px; page-break-inside: avoid; }
    table.kat th { background: #0f294a; color: #fff; border: 1px solid #0f294a; padding: 3.5px 3px; text-align: center; }
    table.kat td { border: 1px solid #94a3b8; padding: 3.5px 4px; text-align: center; }
    table.kat td:first-child { text-align: left; font-weight: bold; background: #f8fafc; width: 13%; }

    /* Son kapanış + imza bloğu — asla bölünmez */
    .kapanis-blok { page-break-inside: avoid; margin-top: 6px; }
    .degerlendirme-kutu { border: 1px solid #94a3b8; background: #f8fafc; padding: 6px 8px; margin-bottom: 6px; font-size: 7.4px; line-height: 1.4; }
    .not-cizgi { border-bottom: 1px dotted #94a3b8; height: 15px; }
    table.imza { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    table.imza th {
        background: #0f294a; color: #fff; border: 1px solid #0f294a;
        padding: 4px 5px; font-size: 7.2px; text-align: center; width: 33.33%;
    }
    table.imza td {
        border: 1px solid #94a3b8; padding: 5px 7px; vertical-align: top;
        font-size: 7.4px; line-height: 1.42;
    }
    table.imza tr.imza-alan td { height: 42px; text-align: center; vertical-align: bottom; color: #64748b; font-style: italic; font-size: 7.1px; }
    .kase-img { max-height: 36px; max-width: 115px; display: block; margin: 0 auto 2px; }
    .arsiv-kutu { border: 1px solid #cbd5e1; background: #f8fafc; padding: 4.5px 7px; font-size: 7px; color: #334155; line-height: 1.4; }
</style>
</head>
<body>
@php
    $tehlike = $firma->tehlike_sinifi ?: '';
    $tik = fn (bool $v) => $v ? '☑' : '☐';
    $mehseLogo = \App\Support\MarkaLogosu::sembolDataUri();
    $iguAd = $firma->igu?->ad_soyad ?: '........................................';
    $iguSinif = $firma->igu?->sinif ? $firma->igu->sinif.' Sınıfı İş Güvenliği Uzmanı' : 'İş Güvenliği Uzmanı';
    $isverenAd = $firma->isveren_vekili ?: ($firma->isveren_ad ?: '........................................');
    $yayinTarih = $matbuTarih;
@endphp

<div class="alt-bilgi">
    MEHSE İSG (mehse.com) &middot; {{ $form['kod'] }} (Rev. {{ $form['revizyon'] }}) &middot; {{ $firma->kisa_ad ?: $firma->unvan }}
</div>

{{-- ÜST KURUMSAL ANTET --}}
<table class="antet">
    <tr>
        <td class="logo-hucre">
            @if ($mehseLogo)
                <span class="logo-rozet"><img src="{{ $mehseLogo }}" alt="MEHSE"></span>
            @endif
            <div style="font-size:10px;font-weight:bold;letter-spacing:.08em">MEHSE</div>
            <div class="marka-alt">İSG PLATFORMU · mehse.com</div>
        </td>
        <td class="baslik-hucre">
            <h1>{{ $form['baslik'] }}</h1>
            <div class="alt">{{ $form['alt_baslik'] }}</div>
        </td>
        <td class="meta-hucre">
            <table class="meta-ic">
                <tr><td class="me">Doküman Kodu</td><td><strong>{{ $form['kod'] }}</strong></td></tr>
                <tr><td class="me">Tarih</td><td>{{ $yayinTarih }}</td></tr>
                <tr><td class="me">Revizyon No</td><td>{{ $form['revizyon'] }}</td></tr>
                <tr><td class="me">Kapsam</td><td>{{ $form['kapsam'] }}</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- 01 İŞYERİ / ŞANTİYE BİLGİLERİ --}}
<div class="bolum">{{ $form['bolum1_baslik'] }}</div>
<table class="kunye">
    <tr>
        <td class="e">Firma / İşyeri Unvanı</td>
        <td style="width:36%"><strong>{{ $firma->unvan }}</strong></td>
        <td class="e">SGK Sicil No</td>
        <td>{{ $firma->sgk_sicil_no ?: '....................................' }}</td>
    </tr>
    <tr>
        <td class="e">Şantiye / İşyeri Adresi</td>
        <td>{{ $firma->adres ?: '..................................................' }}</td>
        <td class="e">Tehlike Sınıfı</td>
        <td>{{ $tik($tehlike === 'az_tehlikeli') }} Az &nbsp; {{ $tik($tehlike === 'tehlikeli') }} Tehlikeli &nbsp; {{ $tik($tehlike === 'cok_tehlikeli') }} Çok Tehlikeli</td>
    </tr>
    <tr>
        <td class="e">İşveren / Şantiye Şefi</td>
        <td>{{ $isverenAd }}</td>
        <td class="e">Çalışan Sayısı / İGU</td>
        <td>{{ $firma->calisan_sayisi ? $firma->calisan_sayisi.' kişi' : '..... kişi' }} &nbsp;|&nbsp; {{ $kaseBas ? $iguAd : 'İSG Uzmanı' }}</td>
    </tr>
    @foreach ($form['ek_kunye'] ?? [] as $satir)
        <tr>
            <td class="e">{{ $satir['etiket_sol'] }}</td>
            <td>{{ $satir['deger_sol'] === '__TARIH__' ? $matbuTarih : $satir['deger_sol'] }}</td>
            <td class="e">{{ $satir['etiket_sag'] }}</td>
            <td>{{ $satir['deger_sag'] === '__TARIH__' ? $matbuTarih : $satir['deger_sag'] }}</td>
        </tr>
    @endforeach
</table>

{{-- 02 AMAÇ VE KRİTİK UYARI --}}
<div class="bolum">{{ $form['bolum2_baslik'] }}</div>
<p class="amac">{{ $form['amac'] }}</p>
<div class="uyari">
    <strong>{{ $form['uyari_baslik'] }}</strong> {{ $form['uyari'] }}
</div>

{{-- A) EVRAK & PERİYODİK KONTROL TİPİ FORMLAR (DOS-01, ALT-01) --}}
@foreach ($form['tablolar'] ?? [] as $tablo)
    <div class="bolum">{{ $tablo['baslik'] }}</div>

    @if (($tablo['mod'] ?? 'evrak') === 'evrak')
        <table class="liste">
            <thead>
                <tr>
                    <th class="c" style="width:4%">No</th>
                    <th style="width:27%">Evrak / Belge</th>
                    <th style="width:43%">Kapsam, Geçerlilik ve Asgari Şartlar</th>
                    <th class="c" style="width:5.5%">{{ $tablo['sutun_onay'][0] ?? 'Tam' }}</th>
                    <th class="c" style="width:5.5%">{{ $tablo['sutun_onay'][1] ?? 'Eksik' }}</th>
                    <th style="width:15%">{{ $tablo['sutun_onay'][2] ?? 'Not / Tarih' }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($tablo['gruplar'] as $grup)
                    @if (! empty($grup['baslik']))
                        <tr class="alt-grup"><td colspan="6">&#9656; {{ $grup['baslik'] }}</td></tr>
                    @endif
                    @foreach ($grup['satirlar'] as $s)
                        <tr>
                            <td class="c"><strong>{{ $s[0] }}</strong></td>
                            <td><strong>{{ $s[1] }}</strong></td>
                            <td>{{ $s[2] }}</td>
                            <td class="c kutu">☐</td>
                            <td class="c kutu">☐</td>
                            <td></td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    @else
        <table class="liste">
            <thead>
                <tr>
                    <th class="c" style="width:4%">No</th>
                    <th style="width:26%">İş Ekipmanı / Tesisat</th>
                    <th class="c" style="width:13%">Azami Süre</th>
                    <th style="width:24%">Yetkili Kontrolör</th>
                    <th style="width:23%">İlgili Standart / Kriter</th>
                    <th class="c" style="width:5%">Var</th>
                    <th class="c" style="width:5%">Yok</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($tablo['satirlar'] as $s)
                    <tr>
                        <td class="c"><strong>{{ $s[0] }}</strong></td>
                        <td><strong>{{ $s[1] }}</strong></td>
                        <td class="c"><strong>{{ $s[2] }}</strong></td>
                        <td>{{ $s[3] }}</td>
                        <td>{{ $s[4] }}</td>
                        <td class="c kutu">☐</td>
                        <td class="c kutu">☐</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endforeach

{{-- MYK ZORUNLU MESLEKLER TABLOSU (ALT-01) --}}
@if (! empty($form['myk_bolum']))
    <div class="bolum">{{ $form['myk_bolum']['baslik'] }}</div>
    <p class="amac">{{ $form['myk_bolum']['aciklama'] }}</p>
    <table class="myk">
        <thead>
            <tr>
                @foreach (array_keys($form['myk_bolum']['sutunlar']) as $baslik)
                    <th>{{ $baslik }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            <tr>
                @foreach ($form['myk_bolum']['sutunlar'] as $meslekler)
                    <td>
                        @foreach ($meslekler as $m)
                            &bull; {{ $m }}<br>
                        @endforeach
                    </td>
                @endforeach
            </tr>
        </tbody>
    </table>
@endif

{{-- B) MALZEME TALEP & KONTROL TİPİ FORMLAR (KAZ-01, KAB-01, CEP-01) --}}
@if (! empty($form['malzeme_gruplari']))
    <div class="bolum">{{ $form['malzeme_baslik'] }}</div>
    <table class="liste">
        <thead>
            <tr>
                <th class="c" style="width:4%">No</th>
                <th style="width:22%">Malzeme / Koruyucu Sistem</th>
                <th style="width:42%">Standart / Asgari Teknik Kriter</th>
                <th class="c" style="width:6.5%">Birim</th>
                <th class="c" style="width:6.5%">Talep</th>
                <th class="c" style="width:4.5%">Mev.</th>
                <th class="c" style="width:4.5%">Tem.</th>
                <th style="width:10%">Termin / Not</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($form['malzeme_gruplari'] as $grup)
                <tr class="alt-grup"><td colspan="8">&#9656; {{ $grup['baslik'] }}</td></tr>
                @foreach ($grup['satirlar'] as $s)
                    <tr>
                        <td class="c"><strong>{{ $s[0] }}</strong></td>
                        <td><strong>{{ $s[1] }}</strong></td>
                        <td>{{ $s[2] }}</td>
                        <td class="c">{{ $s[3] }}</td>
                        <td></td>
                        <td class="c kutu">☐</td>
                        <td class="c kutu">☐</td>
                        <td></td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
    <div class="ozet-serit">
        LİSTE ÖZETİ — Toplam Standart Kalem Sayısı: {{ $form['malzeme_toplam'] }}
        &nbsp;&nbsp;|&nbsp;&nbsp; Mevcut: ......... kalem &nbsp;&nbsp;|&nbsp;&nbsp; Temin Edilecek: ......... kalem
    </div>
    @if (! empty($form['malzeme_not']))
        <p class="kucuk-not">{{ $form['malzeme_not'] }}</p>
    @endif

    {{-- PROJE ÖZEL EK MALZEME TALEPLERİ --}}
    <div style="page-break-inside: avoid">
        <div class="bolum">{{ $form['ek_talep_baslik'] }}</div>
        <table class="liste">
            <thead>
                <tr>
                    <th class="c" style="width:5%">No</th>
                    <th style="width:26%">Malzeme / Ekipman Adı</th>
                    <th style="width:31%">Teknik Özellik / Kullanım Yeri</th>
                    <th class="c" style="width:8%">Birim</th>
                    <th class="c" style="width:7%">Adet</th>
                    <th class="c" style="width:12%">Durum</th>
                    <th style="width:11%">Termin / Not</th>
                </tr>
            </thead>
            <tbody>
                @for ($k = 0; $k < 3; $k++)
                    <tr>
                        <td class="c" style="height:18px"><strong>{{ ($form['ek_talep_baslangic'] ?? 1) + $k }}</strong></td>
                        <td></td><td></td><td></td><td></td>
                        <td class="c">☐ Mev. &nbsp; ☐ Tem.</td>
                        <td></td>
                    </tr>
                @endfor
            </tbody>
        </table>
    </div>
@endif

{{-- KAT BAZLI KORKULUK & BOŞLUK MATRİSİ (KAB-01) --}}
@if (! empty($form['kat_matrisi']))
    <div class="bolum">{{ $form['kat_matrisi']['baslik'] }}</div>
    <table class="kat">
        <thead>
            <tr>
                <th>Kat / Bölüm</th>
                <th>Kat Kenarı Korkuluğu</th>
                <th>Kolon / Filiz Kapağı</th>
                <th>Merdiven Korkuluğu</th>
                <th>Asansör Boşluğu Kapısı</th>
                <th>Şaft / Döşeme Kapağı</th>
                <th style="width:15%">Açıklama / Termin</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($form['kat_matrisi']['katlar'] as $kat)
                <tr>
                    <td>{{ $kat }}</td>
                    <td>☐ Tam &nbsp; ☐ Eksik</td>
                    <td>☐ Tam &nbsp; ☐ Eksik</td>
                    <td>☐ Tam &nbsp; ☐ Eksik</td>
                    <td>☐ Tam &nbsp; ☐ Eksik</td>
                    <td>☐ Tam &nbsp; ☐ Eksik</td>
                    <td></td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- ÇALIŞMA ÖNCESİ SAHA DOĞRULAMA KONTROLÜ --}}
@if (! empty($form['dogrulama_sorulari']))
    <div class="bolum">{{ $form['dogrulama_baslik'] }}</div>
    <table class="liste">
        <thead>
            <tr>
                <th class="c" style="width:5%">No</th>
                <th style="width:74%">Kontrol Sorusu</th>
                <th class="c" style="width:7%">Evet</th>
                <th class="c" style="width:7%">Hayır</th>
                <th class="c" style="width:7%">İlgili Değil</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($form['dogrulama_sorulari'] as $idx => $soru)
                <tr>
                    <td class="c"><strong>{{ $idx + 1 }}</strong></td>
                    <td>{{ $soru }}</td>
                    <td class="c kutu">☐</td>
                    <td class="c kutu">☐</td>
                    <td class="c kutu">☐</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- KAPANIŞ: DEĞERLENDİRME + NOTLAR + İMZA BLOKLARI (BİRLİKTE, BÖLÜNMEZ) --}}
<div class="kapanis-blok">
    <div class="bolum">{{ $form['degerlendirme_baslik'] }}</div>
    <div class="degerlendirme-kutu">
        @if (! empty($form['degerlendirme_sonuc']))
            <div style="font-weight:bold;margin-bottom:5px">{{ $form['degerlendirme_sonuc'] }}</div>
        @endif
        @if (! empty($form['degerlendirme_metin']))
            <div style="text-align:justify;margin-bottom:5px">{{ $form['degerlendirme_metin'] }}</div>
        @endif
        <div><strong>{{ $form['not_etiket'] }}</strong></div>
        <div class="not-cizgi"></div>
        <div class="not-cizgi"></div>
    </div>

    <div class="bolum">{{ $form['imza_baslik'] }}</div>
    <table class="imza">
        <thead>
            <tr>
                <th>{{ $form['imza_roller'][0] }}</th>
                <th>{{ $form['imza_roller'][1] }}</th>
                <th>{{ $form['imza_roller'][2] }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <strong>Adı Soyadı:</strong> {{ $kaseBas ? $iguAd : '........................................' }}<br>
                    <strong>Unvanı:</strong> {{ $iguSinif }}<br>
                    <strong>Tarih:</strong> {{ $matbuTarih }}
                </td>
                <td>
                    <strong>Adı Soyadı:</strong> ........................................<br>
                    <strong>Unvanı:</strong> ........................................<br>
                    <strong>Tarih:</strong> {{ $matbuTarih }}
                </td>
                <td>
                    <strong>Adı Soyadı:</strong> {{ $isverenAd }}<br>
                    <strong>Unvanı:</strong> İşveren / İşveren Vekili<br>
                    <strong>Tarih:</strong> {{ $matbuTarih }}
                </td>
            </tr>
            <tr class="imza-alan">
                <td>
                    @if ($kaseBas && ! empty($iguKase))
                        <img src="{{ $iguKase }}" class="kase-img" alt="İGU Kaşe">
                    @endif
                    İmza / Kaşe
                </td>
                <td>İmza / Kaşe</td>
                <td>İmza / Kaşe</td>
            </tr>
        </tbody>
    </table>

    <div class="arsiv-kutu">
        @if (! empty($form['ekler']))
            <div style="margin-bottom:2px"><strong>{{ $form['ekler'] }}</strong></div>
        @endif
        <div>{{ $form['arsivleme'] }}</div>
    </div>
</div>
</body>
</html>
