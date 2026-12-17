<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <style>
        * { font-family: "DejaVu Sans", sans-serif; box-sizing: border-box; }
        @page { margin: 14mm 14mm; }
        body { margin: 0; color: #0f172a; }
        .cerceve { border: 4px solid #b91c1c; border-radius: 12px; overflow: hidden; }
        .ust { background: #b91c1c; color: #ffffff; text-align: center; padding: 18px 20px; }
        .ust .etiket { display: inline-block; background: #fef2f2; color: #991b1b; font-size: 11px; font-weight: bold; padding: 4px 12px; border-radius: 999px; letter-spacing: .04em; }
        .ust h1 { margin: 10px 0 4px; font-size: 24px; letter-spacing: .02em; }
        .ust p { margin: 0; font-size: 12.5px; opacity: .95; }
        .govde { padding: 20px 24px; text-align: center; }
        .firma-kutu { background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 10px; padding: 10px 14px; margin-bottom: 18px; }
        .firma-unvan { font-size: 15px; font-weight: bold; color: #0f172a; }
        .bolum-ad { font-size: 13px; font-weight: bold; color: #1d4ed8; margin-top: 3px; }
        .qr-kapsa { display: inline-block; border: 3px dashed #1e3a8a; border-radius: 14px; padding: 14px; background: #ffffff; margin: 6px 0 12px; }
        .qr-kapsa img { width: 230px; height: 230px; display: block; }
        .okut { font-size: 16px; font-weight: bold; color: #1e3a8a; margin: 6px 0 4px; }
        .url { font-size: 9.5px; color: #475569; word-break: break-all; margin-bottom: 16px; }
        table.adimlar { width: 100%; border-collapse: separate; border-spacing: 8px 0; margin: 10px 0 16px; }
        table.adimlar td { width: 33.33%; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 10px 8px; vertical-align: top; text-align: center; }
        .adim-no { display: inline-block; width: 22px; height: 22px; line-height: 22px; border-radius: 999px; background: #1d4ed8; color: #fff; font-weight: bold; font-size: 11px; margin-bottom: 5px; }
        .adim-baslik { font-size: 10.5px; font-weight: bold; color: #0f172a; margin-bottom: 3px; }
        .adim-metin { font-size: 9px; color: #334155; line-height: 1.35; }
        .guvence { background: #ecfdf5; border: 1.5px solid #10b981; border-radius: 8px; padding: 10px 14px; font-size: 10.5px; color: #065f46; font-weight: bold; }
        .alt-not { margin-top: 14px; font-size: 8.5px; color: #64748b; text-align: center; }
    </style>
</head>
<body>
<div class="cerceve">
    <div class="ust">
        <div class="etiket">6331 SAYILI İSG KANUNU · GİRİŞ GEREKTİRMEZ</div>
        <h1>RAMAK KALA &amp; TEHLİKELİ DURUM BİLDİR</h1>
        <p>Gördüğünüz tehlikeyi 30 saniyede bildirin, bir iş kazasını önleyin!</p>
    </div>
    <div class="govde">
        <div class="firma-kutu">
            <div class="firma-unvan">{{ $firma?->unvan ?: 'İşyeri' }}</div>
            <div class="bolum-ad">Bölüm / Lokasyon: {{ $nokta->bolum }}@if ($nokta->aciklama) · {{ $nokta->aciklama }}@endif</div>
        </div>

        <div class="qr-kapsa">
            <img src="{{ $qrUri }}" alt="QR Bildirim Kodu">
        </div>

        <div class="okut">TELEFONUNUZUN KAMERASI İLE QR KODU OKUTUN</div>
        <div class="url">{{ $url }}</div>

        <table class="adimlar">
            <tr>
                <td>
                    <div class="adim-no">1</div>
                    <div class="adim-baslik">QR Kodu Okutun</div>
                    <div class="adim-metin">Şifre veya uygulama gerekmeden mobil bildirim formu anında açılır.</div>
                </td>
                <td>
                    <div class="adim-no">2</div>
                    <div class="adim-baslik">Kısaca Yazın &amp; Foto Çekin</div>
                    <div class="adim-metin">Ramak kala veya tehlikeli durumu seçip isterseniz fotoğraf ekleyin.</div>
                </td>
                <td>
                    <div class="adim-no">3</div>
                    <div class="adim-baslik">Anında Müdahale</div>
                    <div class="adim-metin">Bildiriminiz anında İSG Uzmanı ve İşverene iletilir, takip numarası alırsınız.</div>
                </td>
            </tr>
        </table>

        <div class="guvence">
            ANONİM BİLDİRİM GÜVENCESİ: İsterseniz adınızı ve telefonunuzu paylaşmadan tamamen anonim bildirim yapabilirsiniz. Anonim bildirimlerde kimlik ve IP bilgisi saklanmaz.
        </div>

        <div class="alt-not">
            MEHSE İSG · Saha Güvenlik Bildirim Afişi · {{ now('Europe/Istanbul')->format('d.m.Y') }}
        </div>
    </div>
</div>
</body>
</html>
