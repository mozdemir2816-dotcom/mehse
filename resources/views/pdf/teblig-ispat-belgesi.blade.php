<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Tebliğ ve Tebellüğ Belgesi — {{ $teblig->teblig_no }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 13mm 13mm 15mm 13mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8.6pt;
            line-height: 1.4;
            color: #0F172A;
            margin: 0;
            padding: 0;
        }

        /* Üst Başlık (mehse_teblig_tebellug_sablonu.pdf referansı) */
        .ust-marka {
            font-size: 8.2pt;
            font-weight: bold;
            letter-spacing: 0.6px;
            color: #334155;
            text-transform: uppercase;
            margin: 0 0 2px 0;
        }

        .belge-baslik {
            font-size: 16.5pt;
            font-weight: bold;
            color: #0F172A;
            margin: 0 0 2px 0;
            letter-spacing: 0.2px;
        }

        .belge-alt {
            font-size: 8.5pt;
            color: #475569;
            margin: 0 0 8px 0;
        }

        .ust-cizgi {
            border: 0;
            border-top: 2px solid #0F172A;
            margin: 0 0 9px 0;
        }

        /* Bölüm Başlıkları */
        h2.bolum-baslik {
            font-size: 9.8pt;
            font-weight: bold;
            color: #0F172A;
            text-transform: uppercase;
            margin: 10px 0 4px 0;
            padding: 0;
            page-break-after: avoid;
            break-after: avoid;
        }

        /* Tablolar */
        table.resmi-tablo {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 8px;
            font-size: 8.1pt;
        }

        table.resmi-tablo thead {
            display: table-header-group;
        }

        table.resmi-tablo tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        table.resmi-tablo th {
            background-color: #F1F5F9;
            color: #0F172A;
            font-weight: bold;
            text-align: left;
            padding: 5px 7px;
            border: 1px solid #CBD5E1;
            vertical-align: top;
        }

        table.resmi-tablo td {
            padding: 5px 7px;
            border: 1px solid #CBD5E1;
            vertical-align: top;
            color: #0F172A;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .kalin {
            font-weight: bold;
        }

        .bilgi-satir {
            margin: 0 0 2px 0;
        }

        .bilgi-satir:last-child {
            margin-bottom: 0;
        }

        /* Tebliğ İçerik Kutusu */
        .icerik-kutu {
            border: 1px solid #CBD5E1;
            background-color: #F8FAFC;
            padding: 8px 10px;
            margin: 0 0 8px 0;
            font-size: 8.4pt;
            line-height: 1.48;
            white-space: pre-wrap;
            word-wrap: break-word;
            color: #0F172A;
        }

        .itiraz-kutu {
            border: 1px solid #FDBA74;
            border-left: 3.5px solid #9A3412;
            background-color: #FFF7ED;
            padding: 8px 11px;
            margin: 0 0 10px 0;
            font-size: 8.5pt;
            color: #9A3412;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        /* Monospace Hash & IP */
        .mono {
            font-family: "DejaVu Sans Mono", monospace;
            font-size: 7.5pt;
            word-break: break-all;
            color: #0F172A;
        }

        .ip-kod {
            font-family: "DejaVu Sans Mono", monospace;
            font-size: 7.4pt;
            word-break: break-all;
        }

        /* Beyan Paragrafları */
        .beyan-metin {
            margin: 0 0 8px 0;
            font-size: 8.8pt;
            line-height: 1.5;
            text-align: justify;
        }

        .dogrulama-satir {
            margin: 0 0 10px 0;
            font-size: 8.6pt;
            line-height: 1.45;
        }

        /* Kriptografik Bütünlük Kutusu (Şablon Sayfa 2) */
        .hash-kutu {
            border: 1px solid #CBD5E1;
            border-left: 3.5px solid #0F172A;
            background-color: #F8FAFC;
            padding: 9px 12px;
            margin: 10px 0 12px 0;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .hash-baslik {
            font-size: 8.8pt;
            font-weight: bold;
            color: #0F172A;
            margin: 0 0 4px 0;
        }

        .hash-deger {
            font-size: 8.2pt;
            margin: 0 0 5px 0;
        }

        .hash-aciklama {
            font-size: 7.7pt;
            line-height: 1.45;
            color: #334155;
            margin: 0;
        }

        /* İmza Bloğu (Şablon Sayfa 2) */
        .imza-blok {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .imza-alan {
            height: 56px;
        }

        .imza-etiket {
            color: #475569;
            font-size: 8pt;
            margin-top: 3px;
        }

        /* Sabit Alt Bilgi (Her Sayfada) */
        .sayfa-altbilgi {
            position: fixed;
            bottom: -9mm;
            left: 0;
            right: 0;
            border-top: 0.75px solid #CBD5E1;
            padding-top: 4px;
            font-size: 7.4pt;
            color: #64748B;
        }

        .soluk {
            color: #475569;
            font-size: 7.7pt;
        }

        .vurgulu-satir td {
            font-weight: bold;
            background-color: #F8FAFC;
        }
    </style>
</head>
<body>
@php
    $uretimTarihi = now('Europe/Istanbul')->format('d.m.Y H:i').' (TRT)';
    $gonderenAd = $teblig->gonderen?->name ?: ($firma?->igu?->ad_soyad ?: '—');
    $gonderenUnvan = trim(implode(' / ', array_filter([
        $teblig->gonderen?->unvanEtiketi() !== '—' ? $teblig->gonderen?->unvanEtiketi() : null,
        $teblig->gonderen?->sertifika_no ? 'Belge No: '.$teblig->gonderen->sertifika_no : null,
        (! $teblig->gonderen?->sertifika_no && $firma?->igu?->sertifika_no) ? 'Belge No: '.$firma->igu->sertifika_no : null,
    ]))) ?: 'İSG Profesyoneli';
    $gonderenEposta = $teblig->gonderen?->email ?: '—';

    $muhatapAd = $teblig->acknowledged_by_name ?: ($teblig->receiver_name ?: ($firma?->isveren_ad ?: ($firma?->isveren_vekili ?: '—')));
    $muhatapEposta = $teblig->receiver_email ?: ($firma?->isyeriHesabi?->eposta ?: ($firma?->eposta ?: '—'));
    $tehlikeEtiket = match ((string) ($firma?->tehlike_sinifi ?? '')) {
        'cok_tehlikeli' => 'Çok Tehlikeli',
        'tehlikeli' => 'Tehlikeli',
        'az_tehlikeli' => 'Az Tehlikeli',
        default => 'Belirtilmedi',
    };
    $sgkNace = trim(implode(' / ', array_filter([
        $firma?->sgk_sicil_no ?: null,
        $firma?->nace_kodu ? $firma->nace_kodu.' ('.$tehlikeEtiket.')' : $tehlikeEtiket,
    ]))) ?: '—';

    $ackLog = $teblig->loglar->firstWhere('event_type', 'ACKNOWLEDGED');
    $otpDogrulandi = (bool) ($ackLog?->metadata['otp_verified'] ?? false);
    $dogrulamaYontemi = match (true) {
        $teblig->status === 'ACKNOWLEDGED' && $otpDogrulandi => 'Kullanıcı Oturumu + Onay Kutusu + 6 Haneli E-posta / SMS OTP Doğrulaması: Doğrulandı',
        $teblig->status === 'ACKNOWLEDGED' => 'Kullanıcı Oturumu + Onay Kutusu (Tebellüğ Beyanı): Doğrulandı',
        $teblig->status === 'DISPUTED' => 'Kullanıcı Oturumu + Gerekçeli İtiraz / Şerh Kaydı',
        default => 'Tebellüğ Onayı Bekleniyor (Henüz Onaylanmadı)',
    };
@endphp

<div class="sayfa-altbilgi">
    MEHSE.COM — Elektronik Tebliğ ve Tebellüğ Belgesi ({{ $teblig->teblig_no }})
</div>

<div class="ust-marka">MEHSE.COM — İŞ SAĞLIĞI VE GÜVENLİĞİ TAKİP SİSTEMİ</div>
<div class="belge-baslik">TEBLİĞ VE TEBELLÜĞ BELGESİ</div>
<div class="belge-alt">6331 Sayılı İş Sağlığı ve Güvenliği Kanunu Kapsamında Elektronik Bildirim ve Onay Kaydı</div>
<hr class="ust-cizgi">

{{-- Üst 4 Sütunlu Özet Tablosu --}}
<table class="resmi-tablo">
    <thead>
        <tr>
            <th style="width:20%">Tebliğ Numarası</th>
            <th style="width:28%">Bildirim Kategorisi</th>
            <th style="width:26%">Onay Durumu</th>
            <th style="width:26%">Belge Üretim Tarihi</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td class="kalin">{{ $teblig->teblig_no }}</td>
            <td>{{ $teblig->kategoriEtiketi() }}</td>
            <td class="kalin">{{ $teblig->durumEtiketi() }}</td>
            <td>{{ $uretimTarihi }}</td>
        </tr>
    </tbody>
</table>

{{-- 1. TARAFLAR VE İŞYERİ BİLGİLERİ --}}
<h2 class="bolum-baslik">1. TARAFLAR VE İŞYERİ BİLGİLERİ</h2>
<table class="resmi-tablo">
    <thead>
        <tr>
            <th style="width:50%">Tebliğ Eden (İSG Profesyoneli)</th>
            <th style="width:50%">Tebellüğ Eden (İşveren / İşveren Vekili)</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>
                <div class="bilgi-satir"><span class="kalin">Ad Soyad:</span> {{ $gonderenAd }}</div>
                <div class="bilgi-satir"><span class="kalin">Unvan / Belge No:</span> {{ $gonderenUnvan }}</div>
                <div class="bilgi-satir"><span class="kalin">E-posta:</span> {{ $gonderenEposta }}</div>
            </td>
            <td>
                <div class="bilgi-satir"><span class="kalin">Firma Unvanı:</span> {{ $firma?->unvan ?: '—' }}</div>
                <div class="bilgi-satir"><span class="kalin">SGK Sicil / NACE:</span> {{ $sgkNace }}</div>
                <div class="bilgi-satir"><span class="kalin">Muhatap Ad Soyad:</span> {{ $muhatapAd }}</div>
                <div class="bilgi-satir"><span class="kalin">E-posta:</span> {{ $muhatapEposta }}</div>
            </td>
        </tr>
    </tbody>
</table>

{{-- 2. TEBLİĞ KONUSU VE İÇERİĞİ --}}
<h2 class="bolum-baslik">2. TEBLİĞ KONUSU VE İÇERİĞİ</h2>
<table class="resmi-tablo" style="margin-bottom:8px">
    <thead>
        <tr>
            <th style="width:70%">Tebliğ Başlığı</th>
            <th style="width:30%">Giderilme Termin Tarihi</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td class="kalin">{{ $teblig->title }}</td>
            <td>{{ $teblig->due_date?->format('d.m.Y') ?? 'Belirtilmedi' }}</td>
        </tr>
    </tbody>
</table>

<div class="icerik-kutu">{{ $teblig->content }}</div>

@if ($teblig->dispute_reason)
    <div class="itiraz-kutu">
        <div class="kalin" style="margin-bottom:3px">İşveren İtiraz / Şerh Metni:</div>
        <div style="white-space:pre-wrap">{{ $teblig->dispute_reason }}</div>
    </div>
@endif

{{-- 3. TEBLİĞ EKLERİ VE DOSYA BÜTÜNLÜK KODLARI --}}
<h2 class="bolum-baslik">3. TEBLİĞ EKLERİ VE DOSYA BÜTÜNLÜK KODLARI</h2>
<table class="resmi-tablo">
    <thead>
        <tr>
            <th style="width:40%">Ek Dosya Adı</th>
            <th style="width:60%">Dosya SHA-256 Özeti</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($teblig->ekler as $ek)
            <tr>
                <td>
                    {{ $ek->file_name }}
                    <div class="soluk">{{ number_format($ek->file_size / 1024, 1, ',', '.') }} KB</div>
                </td>
                <td class="mono">{{ $ek->file_hash }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="2" class="soluk">Bu tebliğe eklenmiş kanıt dosyası bulunmamaktadır.</td>
            </tr>
        @endforelse
    </tbody>
</table>

{{-- 4. TEBELLÜĞ BEYANI --}}
<h2 class="bolum-baslik">4. TEBELLÜĞ BEYANI</h2>
<p class="beyan-metin">
    <span class="kalin">İşveren / İşveren Vekili Onay Metni:</span>
    Yukarıda belirtilen tebliğ metnini ve eklerini eksiksiz olarak okuduğumu, 6331 sayılı İş Sağlığı ve Güvenliği Kanunu kapsamındaki yasal sorumlulukları ve belirtilen termin tarihlerini anladığımı, işbu bildirimi elektronik ortamda tebellüğ ettiğimi beyan ederim.
</p>
<p class="dogrulama-satir">
    <span class="kalin">Doğrulama Yöntemi:</span> {{ $dogrulamaYontemi }}
    @if ($teblig->acknowledged_at)
        — <span class="kalin">Onay Zamanı:</span> {{ \App\Models\Teblig::trTarihSaat($teblig->acknowledged_at) }}
    @endif
</p>

{{-- 5. ELEKTRONİK İSPAT VE DENETİM GÜNLÜĞÜ --}}
<h2 class="bolum-baslik">5. ELEKTRONİK İSPAT VE DENETİM GÜNLÜĞÜ (DENETİM İZİ)</h2>
<table class="resmi-tablo">
    <thead>
        <tr>
            <th style="width:20%">İşlem Aşaması</th>
            <th style="width:19%">Zaman Damgası (TRT / UTC+3)</th>
            <th style="width:18%">İşlemi Yapan</th>
            <th style="width:16%">IP Adresi</th>
            <th style="width:27%">Cihaz / Tarayıcı</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($teblig->loglar as $log)
            <tr class="{{ $log->event_type === 'ACKNOWLEDGED' ? 'vurgulu-satir' : '' }}">
                <td>{{ $log->olayEtiketi() }}</td>
                <td>{{ $log->created_at?->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i:s') ?? '—' }}</td>
                <td>{{ $log->actor_name ?: 'Sistem (MEHSE.COM)' }}</td>
                <td class="ip-kod">{{ $log->ip_address ?: 'Sunucu / Sistem' }}</td>
                <td style="font-size:7.4pt;color:#334155">
                    @if (! empty($log->metadata['otp_verified']))
                        <span class="kalin" style="color:#166534">[OTP Doğrulandı]</span>
                    @endif
                    {{ \Illuminate\Support\Str::limit((string) ($log->user_agent ?: 'Sistem Kaydı'), 110) }}
                </td>
            </tr>
        @endforeach
    </tbody>
</table>

{{-- Kriptografik Belge Bütünlüğü Kutusu --}}
<div class="hash-kutu">
    <div class="hash-baslik">Kriptografik Belge Bütünlüğü (SHA-256 Doğrulama)</div>
    <div class="hash-deger">
        <span class="kalin">Belge İçerik Özeti (SHA-256):</span>
        <span class="mono">{{ $teblig->content_hash ?: 'Taslak — Gönderim anında hesaplanır ve kilitlenir' }}</span>
        @if ($butunlukGecerli)
            <span class="kalin" style="color:#166534;font-size:7.6pt"> [DOĞRULANDI]</span>
        @endif
    </div>
    <p class="hash-aciklama">
        Bu özet kodu; tebliğ başlığı, tebliğ metni, ek dosya özetleri ve gönderim zaman damgasının birleştirilmesiyle sistem tarafından otomatik olarak üretilmiştir. Belge içeriğinde tek bir karakter değişikliği yapılması halinde özet kodu geçersiz hale gelir. İşbu elektronik kayıt, noter veya İŞKUR onaylı Tespit ve Öneri Defteri yerine geçmemekle birlikte destekleyici resmi takip ve ispat belgesi niteliğindedir.
    </p>
</div>

{{-- 6. FİZİKİ ARŞİV İÇİN İMZA BLOĞU (OPSİYONEL) --}}
<div class="imza-blok">
    <h2 class="bolum-baslik">6. FİZİKİ ARŞİV İÇİN İMZA BLOĞU (OPSİYONEL)</h2>
    <table class="resmi-tablo">
        <thead>
            <tr>
                <th style="width:50%">Tebliğ Eden</th>
                <th style="width:50%">Tebellüğ Eden</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="imza-alan">
                    <div class="kalin">{{ $gonderenAd }}</div>
                    <div class="imza-etiket">Tarih / İmza:</div>
                </td>
                <td class="imza-alan">
                    <div class="kalin">{{ $muhatapAd }}</div>
                    <div class="imza-etiket">Tarih / Kaşe - İmza:</div>
                </td>
            </tr>
        </tbody>
    </table>
</div>

<script type="text/php">
    if (isset($pdf)) {
        $font = $fontMetrics->get_font("DejaVu Sans", "normal");
        $size = 7.4;
        $color = [0.39, 0.45, 0.55];
        $y = $pdf->get_height() - 28;
        $x = $pdf->get_width() - 88;
        $pdf->page_text($x, $y, "Sayfa {PAGE_NUM} / {PAGE_COUNT}", $font, $size, $color);
    }
</script>
</body>
</html>
