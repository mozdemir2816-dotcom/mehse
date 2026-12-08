<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Şifremi Unuttum — MEHSE İSG İşveren Paneli</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: #F1F5F9; color: #0F172A; display: grid; place-items: center; min-height: 100vh; padding: 1rem; }
        .kart { width: 100%; max-width: 440px; background: #FFF; border: 1px solid #E2E8F0; border-radius: 14px; padding: 1.75rem; box-shadow: 0 10px 30px rgb(15 23 42 / .06); }
        h1 { font-size: 1.2rem; margin: 0 0 .35rem; color: #0F172A; }
        p { font-size: .86rem; color: #475569; margin: 0 0 1rem; line-height: 1.45; }
        label { display: block; font-size: .82rem; font-weight: 600; margin-bottom: .3rem; }
        input { width: 100%; box-sizing: border-box; padding: .62rem .75rem; border: 1px solid #CBD5E1; border-radius: 8px; font-size: .9rem; }
        button { width: 100%; margin-top: .9rem; padding: .68rem 1rem; border: none; border-radius: 8px; background: #1D4ED8; color: #FFF; font-weight: 700; font-size: .9rem; cursor: pointer; }
        .ok { background: #DCFCE7; border: 1px solid #86EFAC; color: #166534; padding: .7rem .85rem; border-radius: 8px; font-size: .83rem; margin-bottom: 1rem; }
        .hata { background: #FEE2E2; border: 1px solid #FCA5A5; color: #991B1B; padding: .7rem .85rem; border-radius: 8px; font-size: .83rem; margin-bottom: 1rem; }
        .alt { margin-top: 1rem; text-align: center; font-size: .82rem; }
        .alt a { color: #1D4ED8; font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
    <div class="kart">
        <h1>İşveren Paneli — Şifre Sıfırlama</h1>
        <p>Kayıtlı kullanıcı adınızı veya firma e-posta adresinizi yazın; 48 saat geçerli tek kullanımlık şifre belirleme bağlantısı gönderelim.</p>

        @if (session('basarili'))
            <div class="ok">{{ session('basarili') }}</div>
        @endif
        @if ($errors->any())
            <div class="hata">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('isyeri.sifre.unuttum.gonder') }}">
            @csrf
            <label for="eposta">Kullanıcı Adı / E-posta</label>
            <input id="eposta" name="eposta" type="text" value="{{ old('eposta') }}" required autofocus placeholder="ornek@firma.com">
            <button type="submit">Şifre Belirleme Bağlantısı Gönder</button>
        </form>

        <div class="alt">
            <a href="{{ url('/isyeri/login') }}">← İşveren Girişine Dön</a>
        </div>
    </div>
</body>
</html>
