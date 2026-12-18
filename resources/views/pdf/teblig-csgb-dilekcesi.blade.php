<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <style>
        * { font-family: "DejaVu Sans", sans-serif; box-sizing: border-box; }
        @page { margin: 16mm 16mm; }
        body { margin: 0; font-size: 9.2px; color: #0f172a; line-height: 1.45; }
        .ust { text-align: center; border-bottom: 2px solid #991b1b; padding-bottom: 8px; margin-bottom: 12px; }
        .ust h1 { font-size: 12.5px; margin: 0 0 3px; color: #991b1b; text-transform: uppercase; }
        .ust .alt { font-size: 9px; font-weight: bold; color: #1e293b; }
        .tarih { text-align: right; font-size: 8.8px; margin-bottom: 8px; }
        .kutu { border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px 10px; margin-bottom: 10px; background: #f8fafc; }
        .kutu-baslik { font-weight: bold; font-size: 9px; color: #991b1b; text-transform: uppercase; margin-bottom: 5px; border-bottom: 1px solid #e2e8f0; padding-bottom: 3px; }
        table.bilgi { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 8.6px; }
        table.bilgi th, table.bilgi td { border: 1px solid #94a3b8; padding: 4px 6px; text-align: left; vertical-align: top; }
        table.bilgi th { width: 24%; background: #f1f5f9; font-weight: bold; }
        .metin { text-align: justify; margin: 8px 0 10px; font-size: 9.1px; }
        .teblig-icerik { border: 1.5px solid #b91c1c; background: #fef2f2; padding: 8px 10px; margin: 8px 0 10px; white-space: pre-line; font-size: 8.8px; }
        table.loglar { width: 100%; border-collapse: collapse; font-size: 7.8px; margin-top: 6px; }
        table.loglar th, table.loglar td { border: 1px solid #cbd5e1; padding: 3px 5px; text-align: left; }
        table.loglar th { background: #e2e8f0; font-weight: bold; }
        .hash { font-family: "DejaVu Sans Mono", monospace; font-size: 7.4px; word-break: break-all; color: #334155; }
        .imza-blok { width: 100%; border-collapse: collapse; margin-top: 18px; page-break-inside: avoid; }
        .imza-blok td { width: 50%; vertical-align: top; padding: 6px 10px; border: 1px solid #cbd5e1; font-size: 8.5px; }
        .imza-alan { height: 42px; }
    </style>
</head>
<body>
<div class="ust">
    <h1>T.C. ÇALIŞMA VE SOSYAL GÜVENLİK BAKANLIĞI</h1>
    <div class="alt">Çalışma ve İş Kurumu (İŞKUR) İl Müdürlüğü / İş Teftiş Kurulu Başkanlığı'na</div>
    <div style="font-size:8.4px;margin-top:3px;color:#475569">6331 Sayılı İş Sağlığı ve Güvenliği Kanunu m.8/2 Kapsamında Hayati Tehlike Bildirim Dilekçesi &amp; İmtina Tutanağı</div>
</div>

<div class="tarih">
    <strong>Tarih:</strong> {{ now('Europe/Istanbul')->format('d.m.Y H:i') }} (TRT / UTC+3) &nbsp;·&nbsp;
    <strong>Referans Tebliğ No:</strong> {{ $teblig->teblig_no }}
</div>

<table class="bilgi">
    <tr>
        <th>İşyeri Unvanı</th>
        <td><strong>{{ $firma?->unvan ?: '—' }}</strong></td>
        <th>SGK Sicil No</th>
        <td>{{ $firma?->sgk_sicil_no ?: '—' }}</td>
    </tr>
    <tr>
        <th>NACE / Tehlike Sınıfı</th>
        <td>{{ $firma?->nace_kodu ?: '—' }} / {{ $firma?->tehlikeSinifiEtiketi() ?: '—' }}</td>
        <th>İşveren / Vekili</th>
        <td>{{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: ($teblig->receiver_name ?: '—')) }}</td>
    </tr>
    <tr>
        <th>İşyeri Adresi</th>
        <td colspan="3">{{ $firma?->adres ?: '—' }}</td>
    </tr>
    <tr>
        <th>Bildirimi Yapan İSG Profesyoneli</th>
        <td>{{ $bildirenAd }} ({{ $bildirenUnvan }})</td>
        <th>Bakanlık Belge No</th>
        <td>{{ $bildirenBelgeNo ?: '—' }}</td>
    </tr>
</table>

<p class="metin">
    <strong>KONU:</strong> 6331 sayılı İş Sağlığı ve Güvenliği Kanunu'nun 8'inci maddesinin ikinci fıkrası uyarınca,
    yukarıda bilgileri yer alan işyerinde tespit edilen <strong>hayati tehlike</strong> arz eden hususun işverene yazılı ve
    elektronik imzalı bütünlük kaydı (SHA-256) ile bildirilmesine rağmen süresi içinde giderilmemesi / işveren tarafından
    tebellüğ edilmekten imtina edilmesi hakkında resmî bildirimdir.
</p>

<p class="metin">
    <strong>AÇIKLAMA VE HUKUKİ DAYANAK:</strong> İşyerinde yapılan İSG gözetim ve denetimi sonucunda çalışanların yaşamı için
    yakın ve hayati tehlike oluşturan aşağıda özetlenen uygunsuzluk tespit edilmiş, <strong>{{ \App\Models\Teblig::trTarihSaat($teblig->sent_at) }}</strong>
    tarihinde <strong>{{ $teblig->teblig_no }}</strong> numaralı resmî tebliğ ile işverene iletilmiştir.
    İşbu belge düzenlendiği an itibarıyla tebliğin mevcut durumu: <strong>{{ $teblig->durumEtiketi() }}</strong>@if ($teblig->due_date) (Verilen Termin: {{ $teblig->due_date->format('d.m.Y') }})@endif.
    6331 sayılı Kanun'un 8/2 maddesi <em>("İşyeri hekimi ve iş güvenliği uzmanları; görevlendirildikleri işyerlerinde iş sağlığı ve
    güvenliğiyle ilgili alınması gereken tedbirleri işverene yazılı olarak bildirir; bildirilen hususlardan hayati tehlike arz
    edenlerin işveren tarafından yerine getirilmemesi hâlinde, bu hususu Bakanlığın yetkili birimine bildirir.")</em> hükmü gereği
    gereğinin yapılmasını arz ederim.
</p>

<div class="teblig-icerik">
    <strong>TEBLİĞ BAŞLIĞI:</strong> {{ $teblig->title }}

    {{ $teblig->content }}
</div>

<div class="kutu">
    <div class="kutu-baslik">Elektronik Bütünlük (SHA-256) ve Tebliğ / İmtina İspat Zinciri</div>
    <div style="margin-bottom:4px">
        <strong>İçerik SHA-256 Özeti:</strong> <span class="hash">{{ $teblig->content_hash ?: '—' }}</span>
        &nbsp;·&nbsp; <strong>Bütünlük:</strong> {{ $butunlukGecerli ? 'DOĞRULANDI' : 'UYUŞMAZLIK' }}
    </div>
    <table class="loglar">
        <thead>
            <tr>
                <th style="width:20%">Zaman (TRT / UTC+3)</th>
                <th style="width:28%">Olay</th>
                <th style="width:22%">Aktör</th>
                <th style="width:15%">IP Adresi</th>
                <th style="width:15%">Durum / Not</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($teblig->loglar as $log)
                <tr>
                    <td>{{ \App\Models\Teblig::trTarihSaat($log->created_at) }}</td>
                    <td>{{ $log->olayEtiketi() }}</td>
                    <td>{{ $log->actor_name ?: 'Sistem' }}</td>
                    <td>{{ $log->ip_address ?: '—' }}</td>
                    <td>{{ $log->event_type }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<table class="imza-blok">
    <tr>
        <td>
            <strong>BİLDİRİMİ YAPAN İSG PROFESYONELİ</strong><br>
            Adı Soyadı: {{ $bildirenAd }}<br>
            Unvan / Belge No: {{ $bildirenUnvan }} {{ $bildirenBelgeNo ? '· '.$bildirenBelgeNo : '' }}
            <div class="imza-alan"></div>
            İmza / Kaşe / Tarih: {{ now('Europe/Istanbul')->format('d.m.Y') }}
        </td>
        <td>
            <strong>İMTİNA / TEBLİĞ TESPİT ŞERHİ (VARSA TANIKLAR)</strong><br>
            İşveren veya vekilinin tebellüğden imtina etmesi hâlinde tanık imzaları:
            <div class="imza-alan"></div>
            Tanık 1 Ad-Soyad / İmza: .......................................<br>
            Tanık 2 Ad-Soyad / İmza: .......................................
        </td>
    </tr>
</table>
</body>
</html>
