{{--
    <head> en başı (AdminPanelProvider HEAD_START). Alpine başlamadan, ilk boyamadan
    ÖNCE çalışır ki sayfa önce varsayılan görünümde açılıp sonra değişmesin.

    Tema önceliği: hesaba kayıtlı tema (Ayarlar / topbar seçicisi) > tarayıcıdaki
    eski localStorage seçimi (yalnız misafir sayfaları) > varsayılan (mehse). Yoğunluk ve yazı boyutu yalnız hesaptan gelir.
--}}
@php
    $kullanici = auth()->user();
    $ayar = $kullanici instanceof \App\Models\User ? \App\Support\KullaniciAyarlari::hepsi($kullanici) : null;

    $sunucu = [
        // Giriş yapmışsa tema her zaman hesaptan (kayıt yoksa VARSAYILAN_TEMA): tarayıcıda
        // kalmış eski 'klasik' seçimi yeni varsayılanı ezmesin (13.10.2026).
        'tema' => $kullanici instanceof \App\Models\User ? \App\Support\KullaniciAyarlari::tema($kullanici) : null,
        'varsayilan' => \App\Support\KullaniciAyarlari::VARSAYILAN_TEMA,
        'yogunluk' => $ayar['yogunluk'] ?? 'rahat',
        'yazi' => $ayar['yazi_boyutu'] ?? 'normal',
        'kaydetUrl' => $kullanici ? route('mehse.ayar.tema') : null,
        'csrf' => csrf_token(),
        'temalar' => array_keys(\App\Support\KullaniciAyarlari::TEMALAR),
    ];
@endphp
<script>
    // Tek seferlik geçiş: panel açık temaya çevrildi, ama tarayıcıda daha önce
    // kaydedilmiş "theme: dark" tercihi defaultThemeMode'u geçersiz kılıyordu
    // (bkz. filament/resources/js/dark-mode.js). Bir kereliğine "light"a zorla.
    (function () {
        try {
            if (!localStorage.getItem('mehse_acik_tema_geciti_20260904')) {
                localStorage.setItem('theme', 'light');
                localStorage.setItem('mehse_acik_tema_geciti_20260904', '1');
            }
        } catch (e) {}
    })();

    (function () {
        var sunucu = @json($sunucu);
        var kok = document.documentElement;

        // tema-secici.blade.php çağırır; kaydet=true ise hesaba da yazar.
        window.mehseTemaUygula = function (tema, kaydet) {
            if (sunucu.temalar.indexOf(tema) === -1) tema = sunucu.varsayilan;
            kok.dataset.mehseTema = tema;
            try { localStorage.setItem('mehse_tema', tema); } catch (e) {}

            if (kaydet && sunucu.kaydetUrl) {
                fetch(sunucu.kaydetUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': sunucu.csrf,
                    },
                    body: JSON.stringify({ tema: tema }),
                    credentials: 'same-origin',
                }).catch(function () {});
            }
        };

        var tema = sunucu.tema;
        if (!tema) {
            try { tema = localStorage.getItem('mehse_tema'); } catch (e) {}
        }
        window.mehseTemaUygula(tema || sunucu.varsayilan, false);

        kok.dataset.mehseYogunluk = sunucu.yogunluk;
        kok.dataset.mehseYazi = sunucu.yazi;
    })();
    // Zararsız ResizeObserver döngü uyarısını (Chrome/Filament form alanları) bastırır.
    window.addEventListener('error', function (e) {
        if (e && typeof e.message === 'string' && e.message.indexOf('ResizeObserver loop') !== -1) {
            e.stopImmediatePropagation();
        }
    });
</script>
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<meta name="theme-color" content="#0F172A">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="MEHSE">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="apple-touch-icon" href="{{ asset('images/pwa/apple-touch-icon.png') }}">
<script>
    if ('serviceWorker' in navigator && !window.__mehseSwKayitli) {
        window.__mehseSwKayitli = true;
        window.addEventListener('load', function () {
            navigator.serviceWorker.register(@js(asset('sw.js')), { scope: '/' }).catch(function () {});
        });
    }
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap">
