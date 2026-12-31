<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $ekipmanAdi }} — Ekipman QR Kartı | MEHSE İSG</title>
    <style>
        body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:#f1f5f9; color:#0f172a; }
        .kap { max-width:480px; margin:0 auto; padding:1rem; }
        .kart { background:#fff; border:1px solid #cbd5e1; border-radius:18px; overflow:hidden; box-shadow:0 6px 24px rgba(15,23,42,.08); }
        .ust { background:#0f172a; color:#fff; padding:1.1rem 1.25rem; }
        .ust small { color:#94a3b8; font-size:.75rem; text-transform:uppercase; letter-spacing:.05em; display:block; }
        .ust h1 { margin:.25rem 0 0; font-size:1.25rem; line-height:1.3; }
        .durum { padding:.85rem 1.25rem; font-weight:700; font-size:.95rem; display:flex; justify-content:space-between; align-items:center; gap:.5rem; flex-wrap:wrap; }
        .durum--uygun { background:#ecfdf5; color:#065f46; border-bottom:1px solid #a7f3d0; }
        .durum--uygun_degil { background:#fef2f2; color:#991b1b; border-bottom:1px solid #fecaca; }
        .durum--bekliyor { background:#fffbeb; color:#92400e; border-bottom:1px solid #fde68a; }
        .icerik { padding:1.1rem 1.25rem; }
        .satir { display:flex; justify-content:space-between; gap:.75rem; padding:.55rem 0; border-bottom:1px solid #e2e8f0; font-size:.9rem; }
        .satir:last-child { border-bottom:none; }
        .etiket { color:#64748b; font-weight:600; }
        .deger { font-weight:700; text-align:right; color:#0f172a; }
        .rozet { display:inline-block; padding:.2rem .65rem; border-radius:999px; font-size:.78rem; font-weight:700; }
        .rozet--yesil { background:#dcfce7; color:#166534; }
        .rozet--sari { background:#fef3c7; color:#92400e; }
        .rozet--kirmizi { background:#fee2e2; color:#991b1b; }
        .bakim { margin-top:.85rem; background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:.8rem .95rem; font-size:.85rem; }
        .alt { text-align:center; padding:.85rem; font-size:.75rem; color:#64748b; }
    </style>
</head>
<body>
<div class="kap">
    <div class="kart">
        <div class="ust">
            <small>MEHSE İSG · Ekipman Hızlı Durum Kartı</small>
            <h1>{{ $ekipmanAdi }}</h1>
        </div>

        <div class="durum durum--{{ $sonucKodu }}">
            <span>
                @if ($sonucKodu === 'uygun')
                    ✅ {{ $sonucEtiketi }}
                @elseif ($sonucKodu === 'uygun_degil')
                    ⛔ {{ $sonucEtiketi }}
                @else
                    ⏳ {{ $sonucEtiketi }}
                @endif
            </span>

            @if ($kalanGun !== null)
                @if ($kalanGun < 0)
                    <span class="rozet rozet--kirmizi">Süresi Doldu ({{ abs($kalanGun) }} gün)</span>
                @elseif ($kalanGun <= 30)
                    <span class="rozet rozet--sari">{{ $kalanGun }} gün kaldı</span>
                @else
                    <span class="rozet rozet--yesil">{{ $kalanGun }} gün kaldı</span>
                @endif
            @endif
        </div>

        <div class="icerik">
            <div class="satir">
                <span class="etiket">Firma</span>
                <span class="deger">{{ $firmaAdi }}</span>
            </div>
            <div class="satir">
                <span class="etiket">Seri No / Kodu</span>
                <span class="deger">{{ $seriNo ?: '—' }}</span>
            </div>
            <div class="satir">
                <span class="etiket">Kategori</span>
                <span class="deger">{{ $kategoriAdi }}</span>
            </div>
            <div class="satir">
                <span class="etiket">Konum / Bölüm</span>
                <span class="deger">{{ $konum ?: '—' }}</span>
            </div>
            <div class="satir">
                <span class="etiket">Son Periyodik Kontrol</span>
                <span class="deger">{{ $sonKontrolTarihi?->format('d.m.Y') ?? 'Kayıt yok' }}</span>
            </div>
            <div class="satir">
                <span class="etiket">Sonraki Kontrol Tarihi</span>
                <span class="deger">{{ $sonrakiKontrolTarihi?->format('d.m.Y') ?? 'Belirtilmemiş' }}</span>
            </div>

            @if ($sonBakimNotu)
                <div class="bakim">
                    <div style="font-weight:700;color:#334155;margin-bottom:.25rem">
                        🔧 Son Bakım / Kontrol Notu
                        @if ($sonBakimTarihi)
                            <span style="font-weight:500;color:#64748b">({{ $sonBakimTarihi->format('d.m.Y') }})</span>
                        @endif
                    </div>
                    <div style="color:#475569;line-height:1.45">{{ $sonBakimNotu }}</div>
                </div>
            @endif
        </div>
    </div>

    <div class="alt">
        Bu kart MEHSE İSG platformu üzerinden canlı olarak doğrulanmıştır. Kişisel veri içermez.
    </div>
</div>
</body>
</html>
