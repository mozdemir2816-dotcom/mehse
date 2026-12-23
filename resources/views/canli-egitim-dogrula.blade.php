<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Eğitim Sertifikası Doğrulama | Mehse İSG</title>
    <style>
        body { margin:0; font-family:system-ui,sans-serif; background:#f1f5f9; color:#0f172a; padding:1.5rem; }
        .kart { max-width:540px; margin:2rem auto; background:#fff; border:1px solid #cbd5e1; border-radius:16px; padding:1.5rem; }
        .satir { display:flex; justify-content:space-between; gap:1rem; padding:.55rem 0; border-bottom:1px solid #e2e8f0; font-size:.9rem; }
        .etiket { color:#475569; }
    </style>
</head>
<body>
<main class="kart">
    @if ($sonuc)
        @php
            $maskeliAd = collect(preg_split('/\s+/u', trim((string) ($sonuc['ad_soyad'] ?? ''))) ?: [])
                ->filter()
                ->map(fn ($k) => mb_substr($k, 0, 2, 'UTF-8').str_repeat('*', max(1, mb_strlen($k, 'UTF-8') - 2)))
                ->implode(' ');
        @endphp
        <h1 style="color:#15803d;font-size:1.1rem;margin:0 0 .75rem">Geçerli Eğitim Sertifikası</h1>
        <div class="satir"><span class="etiket">İşyeri</span><strong>{{ $oturum->firma?->unvan }}</strong></div>
        <div class="satir"><span class="etiket">Eğitim</span><strong>{{ $oturum->baslik }}</strong></div>
        <div class="satir"><span class="etiket">Süre</span><strong>{{ $oturum->sure_saat }} saat</strong></div>
        <div class="satir"><span class="etiket">Katılımcı (Maskeli)</span><strong>{{ $maskeliAd ?: '—' }}</strong></div>
        <div class="satir"><span class="etiket">Sınav Puanı</span><strong>{{ $sonuc['puan'] ?? '—' }}</strong></div>
        <div class="satir"><span class="etiket">Sınav Zamanı</span><strong>{{ $sonuc['tarih'] ?? '—' }}</strong></div>
        <div class="satir"><span class="etiket">Doğrulama Kodu</span><strong>{{ $sonuc['kod'] }}</strong></div>
    @else
        <h1 style="color:#b91c1c;font-size:1.1rem;margin:0">Sertifika Kaydı Bulunamadı</h1>
        <p style="font-size:.9rem;color:#475569">Bu doğrulama koduna ait geçerli bir sertifika kaydı yok.</p>
    @endif
</main>
</body>
</html>
