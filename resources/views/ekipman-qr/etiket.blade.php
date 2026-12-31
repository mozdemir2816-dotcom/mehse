<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $ekipman->ekipman_adi }} — A7 QR Etiket</title>
    <style>
        @page { size: 74mm 105mm; margin: 4mm; }
        body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:#e2e8f0; color:#0f172a; display:flex; flex-direction:column; align-items:center; padding:1.25rem; gap:1rem; }
        .etiket { width:74mm; min-height:105mm; background:#fff; border:2px solid #0f172a; border-radius:8px; padding:5mm; box-sizing:border-box; display:flex; flex-direction:column; justify-content:space-between; text-align:center; }
        .ust { border-bottom:1.5px solid #0f172a; padding-bottom:2.5mm; }
        .ust small { font-size:7.5pt; font-weight:800; letter-spacing:.06em; color:#334155; display:block; }
        .ust h1 { margin:1.5mm 0 0; font-size:11pt; line-height:1.25; color:#0f172a; }
        .qr { margin:3mm auto; width:44mm; height:44mm; }
        .qr img { width:100%; height:100%; display:block; }
        .bilgi { font-size:8pt; line-height:1.4; border-top:1px dashed #94a3b8; padding-top:2.5mm; text-align:left; }
        .bilgi div { display:flex; justify-content:space-between; gap:2mm; }
        .bilgi span { color:#475569; }
        .bilgi strong { color:#0f172a; text-align:right; }
        .vize { margin-top:2.5mm; padding:2mm; border-radius:5px; font-size:8.5pt; font-weight:800; background:#f1f5f9; border:1px solid #cbd5e1; }
        .yazdir-bar { display:flex; gap:.5rem; }
        .btn { padding:.55rem 1.1rem; border-radius:8px; border:none; background:#2563eb; color:#fff; font-weight:700; cursor:pointer; font-size:.88rem; }
        @media print {
            body { background:#fff; padding:0; }
            .yazdir-bar { display:none; }
            .etiket { border-width:1.5px; }
        }
    </style>
</head>
<body>
    <div class="yazdir-bar">
        <button type="button" class="btn" onclick="window.print()">🖨️ A7 QR Etiket Yazdır</button>
    </div>

    <div class="etiket">
        <div class="ust">
            <small>MEHSE İSG · EKİPMAN QR KARTI</small>
            <h1>{{ $ekipman->ekipman_adi }}</h1>
        </div>

        <div class="qr">
            <img src="{{ $qrDataUri }}" alt="Ekipman QR Kodu">
        </div>

        <div>
            <div class="bilgi">
                <div><span>Firma:</span><strong>{{ \Illuminate\Support\Str::limit($ekipman->firma?->unvan ?? '—', 24) }}</strong></div>
                <div><span>Seri No:</span><strong>{{ $ekipman->seri_no ?: '—' }}</strong></div>
                <div><span>Konum:</span><strong>{{ $ekipman->konum ?: '—' }}</strong></div>
            </div>
            <div class="vize">
                Sonraki Kontrol: {{ $ekipman->sonraki_vize_tarihi?->format('d.m.Y') ?? 'Belirtilmemiş' }}
            </div>
        </div>
    </div>
</body>
</html>
