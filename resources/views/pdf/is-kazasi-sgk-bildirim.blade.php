<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 10.5px; line-height: 1.55; }
    .sayfa { padding: 30px 36px; }
    .kurum { text-align: center; font-weight: bold; font-size: 12px; line-height: 1.4; margin-bottom: 16px; }
    .ust-bilgi { display: table; width: 100%; border-top: 1.5px solid #111; border-bottom: 1.5px solid #111; padding: 6px 0; margin-bottom: 14px; font-size: 9.5px; }
    .ust-bilgi .sol { display: table-cell; }
    .ust-bilgi .sag { display: table-cell; text-align: right; font-weight: bold; }
    .ilgi { font-size: 9.2px; color: #374151; margin-bottom: 12px; }
    .metin { text-align: justify; margin-bottom: 10px; text-indent: 24px; }
    .sure-kutu { border: 1.5px solid #b45309; background: #fffbeb; padding: 7px 10px; font-size: 9.3px; margin: 10px 0 12px; }
    table.tablo { width: 100%; border-collapse: collapse; margin: 8px 0 12px; font-size: 9.6px; }
    table.tablo td { border: 1px solid #9ca3af; padding: 5px 7px; vertical-align: top; }
    table.tablo td.etiket { background: #f3f4f6; font-weight: bold; width: 32%; }
    .ekler { font-size: 9.5px; margin: 10px 0 18px; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 16px; page-break-inside: avoid; }
    table.imza td { width: 50%; text-align: center; font-size: 9.5px; vertical-align: bottom; padding: 6px; }
    table.imza .alan { height: 46px; border-bottom: 1px solid #111; margin: 6px 26px 4px; }
    .altnot { margin-top: 14px; font-size: 8px; color: #555; border-top: 1px solid #d1d5db; padding-top: 6px; }
</style>
</head>
<body>
@php
    $kazaTarihStr = $rapor->kaza_tarihi?->format('d.m.Y') ?? '..../..../20..';
    $kazaSaatStr = $rapor->kaza_saati ?: '....:....';
    $sonTarihStr = $sonBildirimTarihi?->format('d.m.Y') ?? '—';
@endphp
<div class="sayfa">
    @include('pdf.partials.mehse-antet-serit')
<div class="kurum">
        T.C.<br>
        SOSYAL GÜVENLİK KURUMU BAŞKANLIĞI<br>
        {{ mb_strtoupper(($firma?->il ?: '................').' SOSYAL GÜVENLİK İL MÜDÜRLÜĞÜNE', 'UTF-8') }}
    </div>

    <div class="ust-bilgi">
        <div class="sol">
            <strong>Sayı:</strong> {{ $rapor->belge_no ?: 'İK-SGK' }} &nbsp;|&nbsp;
            <strong>Konu:</strong> İş Kazası Bildirimi (5510 s.K. m.13 / 6331 s.K. m.14)
        </div>
        <div class="sag">Tarih: {{ now()->format('d.m.Y') }}</div>
    </div>

    <div class="ilgi">
        <strong>İlgi:</strong> 5510 sayılı Sosyal Sigortalar ve Genel Sağlık Sigortası Kanununun 13 üncü maddesi ile 6331 sayılı İş Sağlığı ve Güvenliği Kanununun 14 üncü maddesi.
    </div>

    <p class="metin">
        Müdürlüğünüzde <strong>{{ $firma?->sgk_sicil_no ?: '........................' }}</strong> işyeri sicil numarası ile tescilli bulunan
        <strong>{{ $firma?->unvan ?: '................................................' }}</strong> unvanlı işyerimizde görev yapan sigortalı çalışanımız
        <strong>{{ $rapor->kazazede_ad_soyad ?: '........................' }}</strong>
        (T.C. Kimlik No: {{ $rapor->kazazede_tc ?: '....................' }}),
        <strong>{{ $kazaTarihStr }}</strong> tarihinde saat <strong>{{ $kazaSaatStr }}</strong> sıralarında iş kazası geçirmiştir.
    </p>

    <p class="metin">
        Söz konusu iş kazası, 5510 sayılı Kanunun 13 üncü maddesi ve 6331 sayılı Kanunun 14 üncü maddesi gereğince
        kazadan sonraki <strong>3 (üç) iş günü</strong> yasal süresi içinde Kurumunuz e-SGK İş Kazası ve Meslek Hastalığı
        Bildirim Sistemi üzerinden bildirilmiş olup, olaya ilişkin detaylı bilgi ve inceleme belgeleri ekte sunulmaktadır.
        Bilgilerinize ve gereğine arz olunur.
    </p>

    <div class="sure-kutu">
        <strong>Yasal Bildirim Süresi Takibi (6331 m.14/2-a):</strong>
        Kaza Tarihi: <strong>{{ $kazaTarihStr }}</strong> &nbsp;·&nbsp;
        3 İş Günü Son Bildirim Tarihi: <strong>{{ $sonTarihStr }}</strong> &nbsp;·&nbsp;
        e-SGK Durumu:
        <strong>{{ $rapor->sgk_bildirimi_yapildi ? 'Bildirildi ('.($rapor->sgk_bildirim_tarihi?->format('d.m.Y') ?? 'tarih belirtilmedi').')' : 'e-SGK üzerinden 3 iş günü içinde onaylanacaktır' }}</strong>
    </div>

    <table class="tablo">
        <tr><td class="etiket">İşyeri Unvanı</td><td>{{ $firma?->unvan ?: '—' }}</td></tr>
        <tr><td class="etiket">SGK İşyeri Sicil Numarası</td><td>{{ $firma?->sgk_sicil_no ?: '—' }}</td></tr>
        <tr><td class="etiket">İşyeri Adresi</td><td>{{ $firma?->adres ?: '—' }}</td></tr>
        <tr><td class="etiket">Kazazede Adı Soyadı / T.C.</td><td>{{ $rapor->kazazede_ad_soyad ?: '—' }} / {{ $rapor->kazazede_tc ?: '—' }}</td></tr>
        <tr><td class="etiket">Görevi / İşyerindeki Kıdemi</td><td>{{ $rapor->kazazede_gorev ?: '—' }} / {{ $rapor->kazazede_kidem ?: '—' }}</td></tr>
        <tr><td class="etiket">Kaza Tarihi, Saati ve Yeri</td><td>{{ $kazaTarihStr }} {{ $kazaSaatStr }} — {{ $rapor->kaza_yeri ?: '—' }}</td></tr>
        <tr><td class="etiket">Kaza Türü / Ağırlık Derecesi</td><td>{{ $rapor->kazaTuruEtiketi() ?: '—' }} / {{ $rapor->agirlikDerecesiEtiketi() ?: '—' }}</td></tr>
        <tr><td class="etiket">Tahmini Kayıp Gün / İstirahat</td><td>{{ $rapor->kayip_gun_sayisi !== null ? $rapor->kayip_gun_sayisi.' gün' : 'Hastane raporu bekleniyor' }}</td></tr>
        <tr><td class="etiket">Kaza Oluş Özeti</td><td>{{ $rapor->kaza_tanimi ?: '—' }}</td></tr>
        @if (! empty($rapor->taniklar))
            <tr>
                <td class="etiket">Olay Tanıkları</td>
                <td>
                    @foreach ($rapor->taniklar as $t)
                        {{ $t['ad_soyad'] ?? '' }}@if (! empty($t['gorev'])) ({{ $t['gorev'] }})@endif{{ ! $loop->last ? ', ' : '' }}
                    @endforeach
                </td>
            </tr>
        @endif
    </table>

    <div class="ekler">
        <strong>EKLER:</strong><br>
        1. İş Kazası İnceleme ve Kök Neden Analiz Raporu (Belge No: {{ $rapor->belge_no ?: '—' }})<br>
        2. SGK e-Bildirim Sistem Çıktısı<br>
        3. Varsa Tanık İfade Tutanakları ve Sağlık Kurulu / İstirahat Raporu Sureti
    </div>

    <table class="imza">
        <tr>
            <td>
                <strong>İŞ GÜVENLİĞİ UZMANI</strong>
                <div class="alan"></div>
                {{ $rapor->rapor_hazirlayan ?: ($firma?->igu?->ad_soyad ?: '........................') }}<br>İmza
            </td>
            <td>
                <strong>İŞVEREN / İŞVEREN VEKİLİ</strong>
                <div class="alan"></div>
                {{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................') }}<br>Kaşe / İmza
            </td>
        </tr>
    </table>

    <div class="altnot">
        Not: 6331 sayılı Kanun m.14 gereğince iş kazalarının kazadan sonraki 3 iş günü içinde SGK'ya bildirilmemesi halinde 6331 m.26/1-e uyarınca idari para cezası uygulanır.
        Bu üst yazı, e-SGK elektronik bildirimine ek resmi dosya ve evrak kaydı niteliğindedir.
    </div>
</div>
</body>
</html>
