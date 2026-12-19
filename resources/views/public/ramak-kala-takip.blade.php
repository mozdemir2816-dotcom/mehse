<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bildirim Durum Takibi — {{ $takipNo }}</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; padding: 20px 12px 36px; font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", sans-serif; background: #F8FAFC; color: #0F172A; line-height: 1.5; }
        .kapsayici { max-width: 520px; margin: 0 auto; }
        .kart { background: #FFFFFF; border: 1px solid #E2E8F0; border-top: 4px solid #1D4ED8; border-radius: 14px; padding: 20px; box-shadow: 0 1px 3px rgba(15, 23, 42, .05); }
        .marka { font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #1D4ED8; margin-bottom: 4px; }
        h1 { margin: 0 0 12px; font-size: 19px; font-weight: 800; }
        .durum { display: inline-block; padding: 5px 12px; border-radius: 9999px; font-size: 13px; font-weight: 700; margin-bottom: 14px; }
        .durum-yeni { background: #FEF3C7; color: #92400E; }
        .durum-inceleme { background: #DBEAFE; color: #1E40AF; }
        .durum-dof { background: #EDE9FE; color: #5B21B6; }
        .durum-kapali { background: #DCFCE7; color: #166534; }
        .satir { display: flex; justify-content: space-between; gap: 10px; padding: 8px 0; border-bottom: 1px solid #F1F5F9; font-size: 13.5px; }
        .satir:last-child { border-bottom: none; }
        .etiket { color: #64748B; font-weight: 600; }
        .deger { color: #0F172A; font-weight: 600; text-align: right; }
        .not { margin-top: 14px; font-size: 12px; color: #64748B; background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 10px; padding: 10px 12px; }
    </style>
</head>
<body>
<div class="kapsayici">
    <div class="kart">
        <div class="marka">MEHSE İSG · Çalışan Bildirim Takip Ekranı</div>
        <h1>Takip No: {{ $takipNo }}</h1>

        @php
            $stilSinifi = match ($durumKodu) {
                'CONVERTED_TO_DOF' => 'durum-dof',
                'CLOSED' => 'durum-kapali',
                'IN_REVIEW' => 'durum-inceleme',
                default => 'durum-yeni',
            };
        @endphp
        <div class="durum {{ $stilSinifi }}">{{ $durumEtiketi }}</div>

        <div>
            <div class="satir"><span class="etiket">İşyeri</span><span class="deger">{{ $firmaUnvan }}</span></div>
            <div class="satir"><span class="etiket">Bölüm / Konum</span><span class="deger">{{ $bolum }}</span></div>
            <div class="satir"><span class="etiket">Bildirim Türü</span><span class="deger">{{ $turEtiketi }}</span></div>
            <div class="satir"><span class="etiket">Bildirim Tarihi</span><span class="deger">{{ $tarih }}</span></div>
            @if ($dofNo)
                <div class="satir"><span class="etiket">İlgili Resmî DÖF</span><span class="deger">{{ $dofNo }} ({{ $dofDurum }})</span></div>
            @endif
        </div>

        <div class="not">
            KVKK ve anonim bildirim gizliliği gereği bu ekranda bildiren kişinin kimlik, iletişim veya IP bilgisi görüntülenmez; yalnızca İSG aksiyon durumu paylaşılır.
        </div>
    </div>
</div>
</body>
</html>
