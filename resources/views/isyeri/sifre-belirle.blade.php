<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kişisel Şifre Belirle — MEHSE İSG İşveren Paneli</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: #F1F5F9; color: #0F172A; display: grid; place-items: center; min-height: 100vh; padding: 1rem; }
        .kart { width: 100%; max-width: 460px; background: #FFF; border: 1px solid #E2E8F0; border-radius: 14px; padding: 1.75rem; box-shadow: 0 10px 30px rgb(15 23 42 / .06); }
        h1 { font-size: 1.2rem; margin: 0 0 .35rem; color: #0F172A; }
        p { font-size: .85rem; color: #475569; margin: 0 0 1rem; line-height: 1.45; }
        .bilgi { background: #EFF6FF; border: 1px solid #BFDBFE; color: #1E3A8A; padding: .65rem .8rem; border-radius: 8px; font-size: .82rem; margin-bottom: 1rem; }
        label { display: block; font-size: .82rem; font-weight: 600; margin: .65rem 0 .25rem; }
        input { width: 100%; box-sizing: border-box; padding: .62rem .75rem; border: 1px solid #CBD5E1; border-radius: 8px; font-size: .9rem; }
        button { width: 100%; margin-top: 1rem; padding: .7rem 1rem; border: none; border-radius: 8px; background: #15803D; color: #FFF; font-weight: 700; font-size: .9rem; cursor: pointer; }
        .hata { background: #FEE2E2; border: 1px solid #FCA5A5; color: #991B1B; padding: .7rem .85rem; border-radius: 8px; font-size: .83rem; margin-bottom: 1rem; }
        .alt { margin-top: 1rem; text-align: center; font-size: .82rem; }
        .alt a { color: #1D4ED8; font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
    <div class="kart">
        <h1>İşveren Paneli — Kişisel Şifre Belirle</h1>

        @if (! $gecerli)
            <div class="hata">Bu şifre belirleme bağlantısı geçersiz veya 48 saatlik süresi dolmuş.</div>
            <div class="alt">
                <a href="{{ route('isyeri.sifre.unuttum') }}">Yeni Şifre Sıfırlama Bağlantısı İste →</a>
            </div>
        @else
            <div class="bilgi">
                <strong>{{ $hesap->firma?->unvan }}</strong><br>
                Yetkili: {{ $hesap->ad_soyad ?: 'İşveren Yetkilisi' }} ({{ $hesap->gorev ?: 'İşveren' }})<br>
                Kullanıcı Adı: <strong>{{ $hesap->eposta }}</strong>
            </div>

            <p>Aşağıdan yalnızca sizin bileceğiniz şifrenizi belirleyin. Kaydettiğinizde geçici şifre sistemden kalıcı olarak silinir.</p>

            @if ($errors->any())
                <div class="hata">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('isyeri.sifre.belirle.kaydet', ['token' => $token]) }}">
                @csrf
                <label for="sifre">Yeni Şifreniz (En az 8 karakter)</label>
                <input id="sifre" name="sifre" type="password" required minlength="8" autocomplete="new-password" autofocus>

                <label for="sifre_confirmation">Yeni Şifre (Tekrar)</label>
                <input id="sifre_confirmation" name="sifre_confirmation" type="password" required minlength="8" autocomplete="new-password">

                <button type="submit">Kişisel Şifremi Kaydet ve Girişe Geç</button>
            </form>
        @endif
    </div>
</body>
</html>
