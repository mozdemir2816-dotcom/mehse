<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 10.8px; }
    .sayfa { padding: 28px 34px; }
    .ust { display: table; width: 100%; border-bottom: 2px solid #111; padding-bottom: 10px; margin-bottom: 14px; }
    .ust .sol { display: table-cell; }
    .ust .sag { display: table-cell; text-align: right; font-size: 8.8px; color: #555; vertical-align: top; }
    .ust h1 { font-size: 13.5px; margin: 4px 0 0; }
    .ust .firma { font-size: 11px; font-weight: bold; }
    .adres { margin-bottom: 10px; font-size: 10px; }
    .govde { font-size: 10.5px; line-height: 1.6; text-align: justify; margin-bottom: 11px; }
    .kunye { width: 100%; border-collapse: collapse; font-size: 10px; margin-bottom: 12px; }
    .kunye td { border: 1px solid #999; padding: 6px 8px; }
    .kunye td:first-child { background: #f0f0f0; font-weight: bold; width: 35%; }
    .gerekce { border: 1px solid #b45309; background: #fffbeb; padding: 8px 10px; font-size: 9.8px; margin: 10px 0 12px; }
    .imza { margin-top: 24px; width: 100%; border-collapse: collapse; page-break-inside: avoid; }
    .imza td { text-align: center; padding: 6px 8px; font-size: 9.2px; vertical-align: bottom; width: 33.3%; }
    .imza .alan { height: 42px; border-bottom: 1px solid #111; margin: 0 12px 4px; }
    .yasal { margin-top: 14px; font-size: 8.3px; color: #555; }
</style>
</head>
<body>
@php
    $ek = $ek ?? [];
    $atananAd = trim((string) ($ek['atanan_ad_soyad'] ?? ''));
    $atananUnvan = trim((string) ($ek['atanan_unvan'] ?? ''));
    $atananTc = trim((string) ($ek['atanan_tc'] ?? ''));
    $gerekce = trim((string) ($ek['gerekce'] ?? '')) ?: 'Seçim duyurusu ilan edilmiş olmasına rağmen yasal başvuru süresi sonunda aday çıkmaması / seçim yapılamaması';
    $atamaTarihi = ! empty($ek['atama_tarihi']) ? \Carbon\Carbon::parse($ek['atama_tarihi']) : ($secim->gorevlendirme_tarihi ?: ($secim->secim_tarihi ?: now()));
    $gecerlilikBitis = $atamaTarihi->copy()->addYears(5);
@endphp
<div class="sayfa">
    @include('pdf.partials.mehse-antet-serit')
<div class="ust">
        <div class="sol">
            <div class="firma">{{ $firma?->unvan ?: '................................................' }}</div>
            <h1>ÇALIŞAN TEMSİLCİSİ SEÇİMSİZ ATAMA TUTANAĞI</h1>
        </div>
        <div class="sag">
            Belge No: {{ ($secim->dokuman_no ?: 'ÇT').'-SA' }}<br>
            Düzenleme Tarihi: {{ $atamaTarihi->format('d.m.Y') }}<br>
            Dayanak: 6331 s.K. m.20/1-2
        </div>
    </div>

    <div class="adres"><strong>İşyeri Adresi:</strong> {{ $firma?->adres ?: '................................................' }} &nbsp;|&nbsp; <strong>SGK Sicil No:</strong> {{ $firma?->sgk_sicil_no ?: '—' }}</div>

    <div class="govde">
        <strong>{{ $firma?->unvan ?: '................................' }}</strong> işyerinde 6331 sayılı İş Sağlığı ve Güvenliği Kanununun 20 nci maddesi ile
        <em>İş Sağlığı ve Güvenliği ile İlgili Çalışan Temsilcisinin Nitelikleri ve Seçilme Usul ve Esaslarına İlişkin Tebliğ</em> hükümleri doğrultusunda çalışan temsilcisi
        seçimi için duyuru yapılmış; ancak aşağıdaki gerekçeyle seçim yoluyla belirleme gerçekleştirilemediğinden, işveren tarafından
        Tebliğin 6 ncı maddesindeki nitelikleri taşıyan çalışan aşağıda belirtildiği şekilde <strong>atama yoluyla</strong> Çalışan Temsilcisi olarak görevlendirilmiştir.
    </div>

    <div class="gerekce">
        <strong>Seçimsiz Atama Gerekçesi (6331 s.K. m.20/1):</strong> {{ $gerekce }}
    </div>

    <table class="kunye">
        <tr><td>Atanan Çalışanın Adı Soyadı</td><td><strong>{{ $atananAd !== '' ? $atananAd : '....................................................' }}</strong></td></tr>
        <tr><td>T.C. Kimlik Numarası</td><td>{{ $atananTc !== '' ? $atananTc : '....................................' }}</td></tr>
        <tr><td>Görevi / Bölümü</td><td>{{ $atananUnvan !== '' ? $atananUnvan : '....................................................' }}</td></tr>
        <tr><td>Seçim İlan / Son Başvuru Tarihi</td><td>{{ $secim->ilan_tarihi?->format('d.m.Y') ?? '..../..../20..' }} / {{ $secim->aday_basvuru_son_tarihi?->format('d.m.Y') ?? '..../..../20..' }}</td></tr>
        <tr><td>İşveren Atama / Görev Başlangıç Tarihi</td><td>{{ $atamaTarihi->format('d.m.Y') }}</td></tr>
        <tr><td>Görev Geçerlilik Süresi (5 Yıl)</td><td>{{ $gecerlilikBitis->format('d.m.Y') }} tarihine kadar</td></tr>
        <tr><td>İşyeri Çalışan / Zorunlu Temsilci Sayısı</td><td>{{ $secim->isyeri_calisan_sayisi ?: ($firma?->calisan_sayisi ?: '—') }} çalışan / {{ $secim->zorunlu_temsilci_sayisi ?: 1 }} temsilci (6331 m.20/1)</td></tr>
    </table>

    <div class="govde">
        Atanan çalışan temsilcisi; işyerinde daimi çalışan, en az 3 yıllık iş deneyimine ve en az ortaokul düzeyinde öğrenime sahip olma
        nitelikleri (işyerinde bulunmaması halinde mevcut şartlara en uygun çalışan) gözetilerek belirlenmiştir. Çalışan temsilcisi; İSG çalışmalarına
        katılmaya, çalışmaları izlemeye, tehlike kaynağının yok edilmesi veya riskin azaltılması için işverenden tedbir alınmasını istemeye ve
        çalışanları temsil etmeye yetkilidir. Görevini yürütmesi nedeniyle hakları kısıtlanamaz; işyeri sırlarını gizli tutmakla yükümlüdür.
    </div>

    <div class="govde">
        İşbu tutanak iki nüsha olarak düzenlenmiş olup bir nüshası atanan çalışana tebliğ edilmiş, bir nüshası işyeri İSG dosyasında muhafaza edilmek üzere imza altına alınmıştır.
    </div>

    <table class="imza">
        <tr>
            <td>
                <div class="alan"></div>
                <strong>ATANAN ÇALIŞAN TEMSİLCİSİ</strong><br>
                {{ $atananAd !== '' ? $atananAd : '........................' }}<br>Tebellüğ / İmza
            </td>
            <td>
                <div class="alan"></div>
                <strong>İŞ GÜVENLİĞİ UZMANI</strong><br>
                {{ $firma?->igu?->ad_soyad ?: '........................' }}<br>İmza
            </td>
            <td>
                <div class="alan"></div>
                <strong>İŞVEREN / İŞVEREN VEKİLİ</strong><br>
                {{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................') }}<br>Kaşe / İmza
            </td>
        </tr>
    </table>

    <p class="yasal">
        Dayanak: 6331 sayılı İş Sağlığı ve Güvenliği Kanunu m.20/1 ("İşveren; işyerinin değişik bölümlerindeki riskler ve çalışan sayılarını göz önünde bulundurarak dengeli dağılıma özen göstermek kaydıyla, çalışanlar arasında yapılacak seçim veya seçimle belirlenemediği durumda atama yoluyla çalışan temsilcisini görevlendirir.") ve ilgili Tebliğ m.6, m.8.
    </p>
    @php $mehseSembol = \App\Support\MarkaLogosu::sembolDataUri(); @endphp
    <div style="margin-top:4px;text-align:right;font-size:7.2px;color:#64748b;font-family:DejaVu Sans Mono, monospace">
        @if ($mehseSembol)<img src="{{ $mehseSembol }}" alt="MEHSE" style="height:10px;vertical-align:middle;margin-right:6px">&nbsp;·&nbsp;@endif
        {{ $secim->dokuman_no ?: 'ÇT' }} · SHA-256: {{ strtoupper($secim->belgeHash()) }}
    </div>
</div>
</body>
</html>
