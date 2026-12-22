<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 11px; line-height: 1.6; }
    .sayfa { padding: 34px 40px; }
    .cerceve { border: 3px double #1d4ed8; padding: 22px 26px; }
    .kurum { text-align: center; font-size: 12px; font-weight: bold; color: #1e3a8a; }
    h1 { text-align: center; font-size: 16px; margin: 8px 0 4px; color: #111; letter-spacing: .5px; }
    .alt { text-align: center; font-size: 9px; color: #555; margin-bottom: 18px; }
    .govde { text-align: justify; margin-bottom: 14px; font-size: 11px; }
    table.tablo { width: 100%; border-collapse: collapse; margin: 14px 0 18px; font-size: 10.5px; }
    table.tablo th, table.tablo td { border: 1px solid #9ca3af; padding: 7px 9px; text-align: left; }
    table.tablo th { background: #1e3a8a; color: #fff; }
    .imza { margin-top: 28px; width: 100%; border-collapse: collapse; }
    .imza td { width: 50%; text-align: center; font-size: 9.5px; vertical-align: bottom; }
    .imza .alan { height: 42px; border-bottom: 1px solid #111; margin: 4px 24px; }
    .dipnot { margin-top: 16px; font-size: 8.5px; color: #555; text-align: center; }
</style>
</head>
<body>
@php
    $secilenler = $secim->secilenAdaylar();
    $gorevTarihi = $secim->gorevlendirme_tarihi ?: ($secim->secim_tarihi ?: now());
    $gecerlilik = $gorevTarihi->copy()->addYears(5);
@endphp
<div class="sayfa">
    @include('pdf.partials.mehse-antet-serit')
<div class="cerceve">
        <div class="kurum">{{ $firma?->unvan ?: 'İŞYERİ' }}</div>
        <h1>ÇALIŞAN TEMSİLCİSİ DUYURUSU</h1>
        <div class="alt">
            İlan Panosu Nüshası · Belge No: {{ ($secim->dokuman_no ?: 'ÇT').'-DYN' }} · İlan Tarihi: {{ now()->format('d.m.Y') }}
        </div>

        <div class="govde">
            6331 sayılı İş Sağlığı ve Güvenliği Kanununun 20 nci maddesi ve <em>İş Sağlığı ve Güvenliği ile İlgili Çalışan Temsilcisinin
            Nitelikleri ve Seçilme Usul ve Esaslarına İlişkin Tebliğ</em>'in 4 üncü ve 5 inci maddeleri gereğince işyerimizde
            görev yapmak üzere belirlenen <strong>Çalışan Temsilcisi / Temsilcileri</strong> aşağıda tüm çalışanlarımıza ilan olunur.
        </div>

        <table class="tablo">
            <thead>
                <tr>
                    <th style="width:8%">#</th>
                    <th>Adı Soyadı</th>
                    <th style="width:28%">Görevi / Bölümü</th>
                    <th style="width:24%">Ünvanı</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($secilenler as $i => $s)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td><strong>{{ $s['ad_soyad'] ?? '—' }}</strong></td>
                        <td>{{ $s['unvan'] ?? '—' }}</td>
                        <td><strong>{{ ! empty($s['bas_temsilci']) ? 'Baş Temsilci (6331 m.20/2)' : 'Çalışan Temsilcisi' }}</strong></td>
                    </tr>
                @empty
                    <tr>
                        <td>1</td>
                        <td>....................................................</td>
                        <td>....................................</td>
                        <td>Çalışan Temsilcisi</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="govde">
            <strong>Görev Başlangıç / Geçerlilik Süresi:</strong> {{ $gorevTarihi->format('d.m.Y') }} — {{ $gecerlilik->format('d.m.Y') }} (5 Yıl).<br>
            Tüm çalışanlarımız; iş sağlığı ve güvenliği ile ilgili talep, tehlike bildirimi, ramak kala ve iyileştirme önerilerini
            çalışan temsilcisine doğrudan iletebilirler.
        </div>

        <table class="imza">
            <tr>
                <td>
                    <strong>İŞ GÜVENLİĞİ UZMANI</strong>
                    <div class="alan"></div>
                    {{ $firma?->igu?->ad_soyad ?: '........................' }}
                </td>
                <td>
                    <strong>İŞVEREN / İŞVEREN VEKİLİ</strong>
                    <div class="alan"></div>
                    {{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................') }}
                </td>
            </tr>
        </table>

        <div class="dipnot">
            Dayanak: 6331 s.K. m.20/2 ve Çalışan Temsilcisi Tebliği m.4/5 — İşyeri ilan panosunda çalışanların kolayca görebileceği yerde asılı bulundurulur.
        </div>
        @php $mehseSembol = \App\Support\MarkaLogosu::sembolDataUri(); @endphp
        <div style="margin-top:4px;text-align:right;font-size:7.2px;color:#64748b;font-family:DejaVu Sans Mono, monospace">
            @if ($mehseSembol)<img src="{{ $mehseSembol }}" alt="MEHSE" style="height:10px;vertical-align:middle;margin-right:6px">&nbsp;·&nbsp;@endif
            {{ $secim->dokuman_no ?: 'ÇT' }} · SHA-256: {{ strtoupper($secim->belgeHash()) }}
        </div>
    </div>
</div>
</body>
</html>
