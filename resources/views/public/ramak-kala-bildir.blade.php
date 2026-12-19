<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title>Ramak Kala ve Tehlikeli Durum Bildirimi — {{ $firma->unvan }}</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 16px 12px 32px;
            font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, sans-serif;
            background: #F8FAFC;
            color: #0F172A;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }
        .kapsayici {
            max-width: 520px;
            margin: 0 auto;
        }
        .ust-kart {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-top: 4px solid #1D4ED8;
            border-radius: 14px;
            padding: 18px 18px 16px;
            margin-bottom: 14px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, .05);
        }
        .marka {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .06em;
            text-transform: uppercase;
            color: #1D4ED8;
            margin-bottom: 4px;
        }
        .baslik {
            margin: 0 0 8px;
            font-size: 20px;
            font-weight: 800;
            color: #0F172A;
            line-height: 1.25;
        }
        .firma-rozet {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 8px;
        }
        .rozet {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 600;
            background: #F1F5F9;
            color: #334155;
            border: 1px solid #E2E8F0;
        }
        .rozet-bolum {
            background: #EFF6FF;
            color: #1E40AF;
            border-color: #BFDBFE;
        }
        .form-kart {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 14px;
            padding: 18px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, .05);
        }
        .alan { margin-bottom: 16px; }
        .etiket {
            display: block;
            font-size: 13.5px;
            font-weight: 700;
            color: #0F172A;
            margin-bottom: 7px;
        }
        .zorunlu { color: #DC2626; }
        .tur-izgara {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        .tur-secim {
            position: relative;
            display: flex;
            flex-direction: column;
            gap: 4px;
            padding: 14px 12px;
            border: 2px solid #E2E8F0;
            border-radius: 12px;
            background: #FFFFFF;
            cursor: pointer;
            transition: border-color .15s, background .15s;
            min-height: 82px;
        }
        .tur-secim input { position: absolute; opacity: 0; pointer-events: none; }
        .tur-secim:has(input:checked) {
            border-color: #1D4ED8;
            background: #EFF6FF;
        }
        .tur-secim.tehlike:has(input:checked) {
            border-color: #DC2626;
            background: #FEF2F2;
        }
        .tur-baslik { font-size: 14px; font-weight: 700; color: #0F172A; }
        .tur-aciklama { font-size: 11.5px; color: #475569; line-height: 1.35; }
        .aciliyet-satir {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 6px;
        }
        .aciliyet-hap {
            position: relative;
            text-align: center;
            padding: 9px 4px;
            border: 1.5px solid #E2E8F0;
            border-radius: 10px;
            font-size: 12.5px;
            font-weight: 600;
            color: #475569;
            cursor: pointer;
            background: #FFFFFF;
        }
        .aciliyet-hap input { position: absolute; opacity: 0; }
        .aciliyet-hap:has(input:checked) {
            border-color: #1D4ED8;
            background: #EFF6FF;
            color: #1D4ED8;
        }
        textarea, input[type="text"], input[type="tel"] {
            width: 100%;
            padding: 12px 13px;
            border: 1.5px solid #CBD5E1;
            border-radius: 10px;
            font-size: 15px;
            font-family: inherit;
            color: #0F172A;
            background: #FFFFFF;
        }
        textarea:focus, input:focus {
            outline: none;
            border-color: #1D4ED8;
            box-shadow: 0 0 0 3px rgba(29, 78, 216, .12);
        }
        .foto-kutu {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 16px;
            border: 2px dashed #CBD5E1;
            border-radius: 12px;
            background: #F8FAFC;
            text-align: center;
            cursor: pointer;
        }
        .foto-kutu input { display: none; }
        .foto-onizleme {
            display: none;
            margin-top: 10px;
            max-width: 100%;
            max-height: 220px;
            border-radius: 10px;
            border: 1px solid #E2E8F0;
        }
        .anonim-kutu {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 13px;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            background: #F8FAFC;
            cursor: pointer;
        }
        .anonim-kutu input {
            width: 20px;
            height: 20px;
            margin-top: 2px;
            accent-color: #1D4ED8;
            flex-shrink: 0;
        }
        .kimlik-alanlar {
            display: grid;
            grid-template-columns: 1fr;
            gap: 10px;
            margin-top: 10px;
        }
        .gonder-btn {
            width: 100%;
            min-height: 50px;
            border: 0;
            border-radius: 12px;
            background: #1D4ED8;
            color: #FFFFFF;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: background .15s;
        }
        .gonder-btn:hover { background: #1E40AF; }
        .uyari-basari {
            background: #DCFCE7;
            border: 1px solid #86EFAC;
            color: #166534;
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 14px;
            font-size: 14px;
        }
        .uyari-hata {
            background: #FEE2E2;
            border: 1px solid #FCA5A5;
            color: #991B1B;
            border-radius: 12px;
            padding: 12px 14px;
            margin-bottom: 14px;
            font-size: 13.5px;
        }
        .alt-not {
            text-align: center;
            font-size: 11.5px;
            color: #64748B;
            margin-top: 14px;
        }
        .hp-gizli {
            position: absolute;
            left: -9999px;
            width: 1px;
            height: 1px;
            overflow: hidden;
        }
    </style>
</head>
<body>
<div class="kapsayici">
    <div class="ust-kart">
        <div class="marka">MEHSE İSG · 6331 Sayılı Kanun Kapsamında</div>
        <h1 class="baslik">Ramak Kala &amp; Tehlikeli Durum Bildirimi</h1>
        <div style="font-size:13px;color:#475569">
            Giriş yapmadan saniyeler içinde bildirin; işveren ve İSG uzmanına anında ulaşır.
        </div>
        <div class="firma-rozet">
            <span class="rozet">🏢 {{ $firma->unvan }}</span>
            <span class="rozet rozet-bolum">📍 {{ $nokta->bolum }}</span>
            @if ($nokta->aciklama)
                <span class="rozet">{{ $nokta->aciklama }}</span>
            @endif
        </div>
    </div>

    @if (session('basarili'))
        <div class="uyari-basari" role="status">
            <strong>✓ Bildiriminiz Alındı</strong>
            <div style="margin-top:4px">{{ session('basarili') }}</div>
            @if (session('takip_url'))
                <div style="margin-top:8px">
                    <a href="{{ session('takip_url') }}" style="color:#166534;font-weight:700;text-decoration:underline">Bildirim Durumunu Takip Et →</a>
                </div>
            @endif
        </div>
    @endif

    @if ($errors->any())
        <div class="uyari-hata" role="alert">
            <strong>Lütfen aşağıdaki alanları kontrol edin:</strong>
            <ul style="margin:6px 0 0 18px;padding:0">
                @foreach ($errors->all() as $hata)
                    <li>{{ $hata }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form class="form-kart" method="POST" action="{{ route('qr.bildir.kaydet', ['token' => $nokta->token]) }}" enctype="multipart/form-data">
        @csrf

        {{-- Honeypot spam koruması --}}
        <div class="hp-gizli" aria-hidden="true">
            <label for="website_url">Web sitesi</label>
            <input type="text" id="website_url" name="website_url" value="" tabindex="-1" autocomplete="off">
        </div>

        <div class="alan">
            <span class="etiket">1. Bildirim Türü <span class="zorunlu">*</span></span>
            <div class="tur-izgara">
                <label class="tur-secim">
                    <input type="radio" name="bildirim_turu" value="ramak_kala" {{ old('bildirim_turu', 'ramak_kala') === 'ramak_kala' ? 'checked' : '' }} required>
                    <span class="tur-baslik">⚠️ Ramak Kala</span>
                    <span class="tur-aciklama">Zarara yol açmadan atlatılan tehlikeli olay</span>
                </label>
                <label class="tur-secim tehlike">
                    <input type="radio" name="bildirim_turu" value="tehlikeli_durum" {{ old('bildirim_turu') === 'tehlikeli_durum' ? 'checked' : '' }} required>
                    <span class="tur-baslik">🚨 Tehlikeli Durum</span>
                    <span class="tur-aciklama">Acil önlem gerektiren güvensiz koşul/ekipman</span>
                </label>
            </div>
        </div>

        <div class="alan">
            <span class="etiket">2. Aciliyet Düzeyi</span>
            <div class="aciliyet-satir">
                @foreach (['dusuk' => 'Düşük', 'orta' => 'Orta', 'yuksek' => 'Yüksek', 'kritik' => 'Kritik'] as $k => $ad)
                    <label class="aciliyet-hap">
                        <input type="radio" name="aciliyet" value="{{ $k }}" {{ old('aciliyet', 'yuksek') === $k ? 'checked' : '' }}>
                        <span>{{ $ad }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="alan">
            <label class="etiket" for="aciklama">3. Açıklama <span class="zorunlu">*</span></label>
            <textarea id="aciklama" name="aciklama" rows="4" required minlength="10" maxlength="2000"
                placeholder="Ne gördünüz? Nerede ve nasıl bir tehlike / ramak kala yaşandı?">{{ old('aciklama') }}</textarea>
        </div>

        <div class="alan">
            <span class="etiket">4. Fotoğraf Yükleme (Opsiyonel)</span>
            <label class="foto-kutu" for="foto">
                <span style="font-size:24px">📷</span>
                <span style="font-size:14px;font-weight:700;color:#1D4ED8">Fotoğraf Çek veya Galeriden Seç</span>
                <span style="font-size:12px;color:#64748B">JPG / PNG / WEBP · En fazla 8 MB</span>
                <input type="file" id="foto" name="foto" accept="image/*" capture="environment">
            </label>
            <img id="foto-onizleme" class="foto-onizleme" alt="Seçilen fotoğraf önizlemesi">
        </div>

        <div class="alan">
            <label class="anonim-kutu" for="anonim">
                <input type="hidden" name="anonim" value="0">
                <input type="checkbox" id="anonim" name="anonim" value="1" {{ old('anonim', '1') ? 'checked' : '' }}>
                <span>
                    <strong style="display:block;font-size:14px;color:#0F172A">Anonim Bildirim</strong>
                    <span style="font-size:12px;color:#475569">İşaretliyken kimlik bilgileriniz istenmez ve paylaşılmaz. İsterseniz işareti kaldırıp adınızı yazabilirsiniz.</span>
                </span>
            </label>

            <div id="kimlik-alanlar" class="kimlik-alanlar" style="{{ old('anonim', '1') ? 'display:none' : '' }}">
                <input type="text" name="bildiren_ad" value="{{ old('bildiren_ad') }}" placeholder="Adınız Soyadınız (opsiyonel)">
                <input type="tel" name="bildiren_telefon" value="{{ old('bildiren_telefon') }}" placeholder="Telefon numaranız (opsiyonel)">
            </div>
        </div>

        <button type="submit" class="gonder-btn">Bildirimi Gönder</button>
    </form>

    <div class="alt-not">
        MEHSE İSG · Güvenli Çalışma Kültürü · Spam koruması aktif
    </div>
</div>

<script>
    const anonimCb = document.getElementById('anonim');
    const kimlikDiv = document.getElementById('kimlik-alanlar');
    if (anonimCb && kimlikDiv) {
        const guncelle = () => { kimlikDiv.style.display = anonimCb.checked ? 'none' : 'grid'; };
        anonimCb.addEventListener('change', guncelle);
        guncelle();
    }

    const fotoInput = document.getElementById('foto');
    const onizleme = document.getElementById('foto-onizleme');
    if (fotoInput && onizleme) {
        fotoInput.addEventListener('change', (e) => {
            const dosya = e.target.files && e.target.files[0];
            if (!dosya) { onizleme.style.display = 'none'; return; }
            onizleme.src = URL.createObjectURL(dosya);
            onizleme.style.display = 'block';
        });
    }
</script>
</body>
</html>
