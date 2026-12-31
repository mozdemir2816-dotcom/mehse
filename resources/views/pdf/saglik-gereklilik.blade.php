<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <title>Sağlık Gözetimi Gereklilik Analizi — {{ $firma->unvan }}</title>
    <style>
        @page { margin: 14mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #0f172a; margin: 0; }
        .baslik { border-bottom: 2px solid #0f172a; padding-bottom: 6px; margin-bottom: 10px; }
        .baslik h1 { font-size: 13pt; margin: 0; color: #0f172a; }
        .baslik p { font-size: 8pt; margin: 3px 0 0; color: #475569; }
        .uyari-40 { background: #fef2f2; border: 1.5px solid #dc2626; color: #991b1b; padding: 7px 10px; border-radius: 5px; margin-bottom: 10px; font-size: 8.2pt; }
        .uyari-15 { background: #f0fdf4; border: 1px solid #16a34a; color: #166534; padding: 7px 10px; border-radius: 5px; margin-bottom: 10px; font-size: 8.2pt; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th { background: #0f172a; color: #fff; padding: 5px 6px; text-align: left; font-size: 7.8pt; }
        td { border: 1px solid #cbd5e1; padding: 5px 6px; vertical-align: top; font-size: 7.8pt; }
        .merkez { text-align: center; font-weight: bold; }
        .evet { color: #047857; }
        .kvkk { margin-top: 10px; padding: 7px 10px; background: #fffbeb; border: 1px solid #f59e0b; border-radius: 4px; font-size: 7.6pt; color: #78350f; }
        .bolum { margin-top: 10px; font-size: 9pt; font-weight: bold; color: #0f172a; }
        ul { margin: 4px 0 0 16px; padding: 0; }
        li { margin-bottom: 2px; font-size: 7.8pt; }
    </style>
</head>
<body>
    <div class="baslik">
        <h1>SAĞLIK GÖZETİMİ GEREKLİLİK ANALİZİ &amp; TIBBİ TETKİK MATRİSİ</h1>
        <p>
            <strong>Firma:</strong> {{ $firma->unvan }} ·
            <strong>Tehlike Sınıfı:</strong> {{ $firma->tehlikeSinifiEtiketi() }} ·
            <strong>Genel Muayene Periyodu:</strong> {{ \App\Support\SaglikGereklilikMotoru::periyotEtiketi($analiz['etkin_muayene_ay']) }} ·
            <strong>Rapor Tarihi:</strong> {{ $tarih }}
        </p>
    </div>

    @if ($analiz['saklama_yil'] >= 40)
        <div class="uyari-40">
            <strong>⚠ 40 YIL SAKLAMA ZORUNLULUĞU:</strong> Seçilen maruziyet/grup ({{ implode(', ', $analiz['saklama_40_yil_sebepleri']) }}) nedeniyle kişisel sağlık ve maruziyet kayıtları maruziyetin sona ermesinden itibaren <strong>en az 40 yıl</strong> süreyle saklanmalıdır.
        </div>
    @else
        <div class="uyari-15">
            <strong>Kayıt Saklama Süresi:</strong> 6331 s.K. m.15 ve İşyeri Hekimi Yönetmeliği uyarınca kişisel sağlık dosyaları işten ayrılma tarihinden itibaren <strong>en az 15 yıl</strong> saklanır.
        </div>
    @endif

    <table>
        <thead>
            <tr>
                <th style="width:22%">Tıbbi Tetkik Başlığı</th>
                <th style="width:7%;text-align:center">İşe Giriş</th>
                <th style="width:7%;text-align:center">Periyodik</th>
                <th style="width:7%;text-align:center">Ayrılış</th>
                <th style="width:13%">Önerilen Periyot</th>
                <th style="width:24%">Tetikleyen Maruziyet / Grup</th>
                <th style="width:20%">Mevzuat Dayanağı</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($analiz['tetkikler'] as $t)
                <tr>
                    <td><strong>{{ $t['ad'] }}</strong></td>
                    <td class="merkez {{ $t['ise_giris'] ? 'evet' : '' }}">{{ $t['ise_giris'] ? 'Zorunlu' : '—' }}</td>
                    <td class="merkez {{ $t['periyodik'] ? 'evet' : '' }}">{{ $t['periyodik'] ? 'Zorunlu' : '—' }}</td>
                    <td class="merkez {{ $t['ayrilis'] ? 'evet' : '' }}">{{ $t['ayrilis'] ? 'Evet' : '—' }}</td>
                    <td>{{ $t['periyot_etiket'] }}</td>
                    <td>{{ implode(', ', $t['kaynaklar']) }}</td>
                    <td>{{ $t['dayanak'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($analiz['ozel_uyarilar'] !== [])
        <div class="bolum">Özel Politika Grubu &amp; Sıklaştırılmış Gözetim Notları</div>
        <ul>
            @foreach ($analiz['ozel_uyarilar'] as $u)
                <li>{{ $u }}</li>
            @endforeach
        </ul>
    @endif

    <div class="kvkk">
        <strong>KVKK m.6 &amp; 6331 m.15/5 Tıbbi Gizlilik Hatırlatması:</strong> {{ $analiz['kvkk_notu'] }}
    </div>
</body>
</html>
