<?php

use App\Http\Controllers\TeklifTalebiController;
use App\Models\SahaAnalizi;
use App\Models\User;
use App\Models\Ziyaretci;
use App\Support\KullaniciAyarlari;
use App\Support\SahaAnaliziUretici;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

// Ziyaretçi kartı QR doğrulaması + giriş öncesi İSG brifing & bilgi testi kilidi (N1).
Route::get('/ziyaretci/{token}', function (string $token) {
    $z = Ziyaretci::query()->with(['firma' => fn ($q) => $q->withoutGlobalScope('gorunurluk')])->where('token', $token)->first();
    if ($z && (! $z->firma || ! $z->firma->aktif)) {
        $z = null;
    }

    return response()->view('ziyaretci-dogrula', ['z' => $z], $z ? 200 : 404);
})->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:60,1')->name('ziyaretci.dogrula');

Route::post('/ziyaretci/{token}/test', function (Request $request, string $token) {
    $z = Ziyaretci::query()->with(['firma' => fn ($q) => $q->withoutGlobalScope('gorunurluk')])->where('token', $token)->firstOrFail();
    abort_unless($z->firma && $z->firma->aktif, 404);

    if ($z->iptal || $z->cikis_zamani !== null || ($z->gecerlilik_bitis && $z->gecerlilik_bitis->isPast())) {
        return back()->with('test_hata', 'Bu ziyaretçi kartı iptal edilmiş, çıkış yapmış veya geçerlilik süresi dolmuştur.');
    }
    $cevaplar = (array) $request->input('cevaplar', []);
    $sorular = Ziyaretci::BRIFING_SORULARI;
    $dogru = 0;

    foreach ($sorular as $i => $s) {
        if (($cevaplar[$i] ?? null) === $s['dogru']) {
            $dogru++;
        }
    }

    $puan = (int) round(($dogru / max(1, count($sorular))) * 100);
    if ($puan < 67 || ! $request->boolean('kvkk_onay')) {
        return back()->with('test_hata', "Test puanınız: %{$puan}. Giriş onayı için tüm kuralları onaylayıp en az 2/3 soruyu doğru yanıtlamalısınız.");
    }

    $z->update([
        'isg_bilgilendirme' => true,
        'egitim_tamamlandi_at' => now(),
        'test_puani' => $puan,
        'test_cevaplari' => $cevaplar,
    ]);

    return back()->with('test_ok', "Tebrikler! İSG giriş brifingi ve bilgi testi (%{$puan}) başarıyla tamamlandı. Kartınız kapıda girişe açıldı.");
})->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:20,1')->name('ziyaretci.test');

// Uzaktan eğitim belgesi QR doğrulaması — denetçi giriş yapmadan okutur; kişisel veri maskelenir.
Route::get('/belge-dogrula/{kod}', function (string $kod) {
    $atama = \App\Models\EgitimAtamasi::query()->with(['calisan.firma', 'paket'])->where('dogrulama_kodu', $kod)->first();

    return response()->view('belge-dogrula', ['a' => $atama], $atama ? 200 : 404);
})->where('kod', '[A-Za-z0-9]{16,32}')->middleware('throttle:30,1')->name('belge.dogrula');

// QR operatör ekranı (12.11.2026) — makinedeki QR: talimat + günlük kontrol, giriş gerektirmez (PIN isteğe bağlı).
Route::prefix('ekipman/{anahtar}')->where(['anahtar' => '[A-Za-z0-9]{32}'])->controller(\App\Http\Controllers\EkipmanOperatorController::class)->group(function () {
    Route::get('/', 'goster')->middleware('throttle:60,1')->name('ekipman.operator');
    Route::post('/pin', 'pin')->middleware('throttle:20,1')->name('ekipman.operator.pin');
    Route::post('/kontrol', 'kontrol')->middleware('throttle:10,1')->name('ekipman.operator.kontrol');
    Route::get('/talimat.pdf', 'talimatPdf')->middleware('throttle:20,1')->name('ekipman.operator.talimat');
});

// Mobil Hızlı Ekipman QR Kartı — login gerektirmez, token korumalı, kişisel veri içermez.
Route::get('/ekipman-qr/{token}', [\App\Http\Controllers\EkipmanQrKartController::class, 'goster'])
    ->where('token', '[A-Za-z0-9]{32}')
    ->middleware('throttle:60,1')
    ->name('ekipman.qr-kart');

// Canlı Çalışan İmzası (Tablette / QR İmzalat — C15): giriş gerektirmeyen imza pad + QR doğrulama + mühürlü PDF.
Route::get('/imza/{token}', [\App\Http\Controllers\CanliImzaController::class, 'goster'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:60,1')->name('canli-imza.form');

// Canlı Mobil Tahliye Krokisi QR Görüntüleyici (TS ISO 23601 + ADHY m.12/3) — giriş gerektirmez, HMAC-SHA256 korumalı.
Route::get('/kroki/{kroki}/{imza}', [\App\Http\Controllers\KrokiQrController::class, 'goster'])
    ->where(['kroki' => '[0-9]+', 'imza' => '[a-f0-9]{24}'])
    ->middleware('throttle:60,1')
    ->name('kroki.qr');

// KVKK m.6 Gizli Tahlil / Tetkik Dosyası İndirme — SADECE İşyeri Hekimi (İSG Uzmanı, Admin, İşveren → 403).
Route::middleware(['auth:web,isyeri,calisan', 'role:isyeri_hekimi'])->group(function () {
    Route::get('/mehse/saglik-tahlil/{dosya}', [\App\Http\Controllers\SaglikTahlilController::class, 'indir'])
        ->whereNumber('dosya')->name('mehse.saglik-tahlil.indir');
});

// İşveren Tebliğ & Tebellüğ (Hukuki İspat) — Rol Bazlı + IDOR korumalı uç noktalar.
Route::middleware(['auth:web,isyeri', 'role:admin,uzman,isyeri_hekimi,isveren'])->group(function () {
    Route::get('/mehse/teblig-ek/{ek}', [\App\Http\Controllers\TebligController::class, 'ekIndir'])
        ->whereNumber('ek')->name('mehse.teblig-ek');
    Route::get('/mehse/tebligler/{teblig}', [\App\Http\Controllers\TebligController::class, 'goruntule'])
        ->whereNumber('teblig')->name('mehse.teblig.goruntule');
    Route::get('/mehse/tebligler/{teblig}/pdf', [\App\Http\Controllers\TebligController::class, 'pdf'])
        ->whereNumber('teblig')->name('mehse.teblig.pdf');
});

// Firmaya Toplu Tespit, Öneri ve DÖF İletim Raporu (PDF) — Uzman/Admin ve İşveren (Hekim → 403).
Route::middleware(['auth:web,isyeri', 'role:admin,uzman,isveren'])->group(function () {
    Route::get('/mehse/firma/{firma}/toplu-tespit-dof-pdf', function (Request $request, int $firma) {
        $f = \App\Models\Firma::query()->withoutGlobalScopes()->findOrFail($firma);

        $web = auth('web')->user();
        $isyeri = auth('isyeri')->user();

        $yetkili = ($web instanceof User && $web->aktif && ($web->sahipMi() || \App\Support\RamakKalaDofDonusturucu::uzmanYetkiliMi($web, $f->id)))
            || ($isyeri instanceof \App\Models\IsyeriHesabi && $isyeri->aktif && (int) $isyeri->firma_id === (int) $f->id);

        abort_unless($yetkili, 403);

        return \App\Support\TopluTespitDofUretici::pdf($f, [
            'durum' => (string) $request->query('durum', 'tumu'),
            'tespitleri_dahil_et' => $request->boolean('tespitler', true),
            'dofleri_dahil_et' => $request->boolean('dofler', true),
            'bulgulari_dahil_et' => $request->boolean('bulgular', true),
            'fotograflari_dahil_et' => $request->boolean('fotograflar', true),
        ]);
    })->whereNumber('firma')->name('mehse.firma.toplu-tespit-dof.pdf');

    Route::get('/mehse/dof-kanit/{bulgu}', [\App\Http\Controllers\DofOnayController::class, 'kanitGoster'])
        ->whereNumber('bulgu')->name('mehse.dof-kanit.goster');

    Route::get('/mehse/ekipman/{ekipman}/qr-etiket', [\App\Http\Controllers\EkipmanQrKartController::class, 'etiket'])
        ->whereNumber('ekipman')->name('mehse.ekipman.qr-etiket');
});

// Tebliğ gönderme (İSG Uzmanı / Admin + Sağlık Tebliği için İşyeri Hekimi; TebligPolicy ile kategori denetimli).
Route::middleware(['auth:web,isyeri', 'role:admin,uzman,isyeri_hekimi'])->group(function () {
    Route::post('/mehse/tebligler/{teblig}/gonder', [\App\Http\Controllers\TebligController::class, 'gonder'])
        ->whereNumber('teblig')->name('mehse.teblig.gonder');
});

// Yalnızca İSG Uzmanı / Admin erişebilir (İşveren ve İşyeri Hekimi doğrudan URL çağırırsa 403 Forbidden).
Route::middleware(['auth:web,isyeri', 'role:admin,uzman'])->group(function () {
    Route::get('/mehse/canli-imza/{id}/pdf', [\App\Http\Controllers\CanliImzaController::class, 'pdf'])
        ->whereNumber('id')->name('canli-imza.pdf');
    Route::get('/mehse/qr-bildirim/{nokta}/svg', [\App\Http\Controllers\PublicRamakKalaBildirimController::class, 'svgIndir'])
        ->whereNumber('nokta')->name('mehse.qr-bildirim.svg');
    Route::get('/mehse/qr-bildirim/{nokta}/png', [\App\Http\Controllers\PublicRamakKalaBildirimController::class, 'pngIndir'])
        ->whereNumber('nokta')->name('mehse.qr-bildirim.png');
    Route::get('/mehse/qr-bildirim/{nokta}/afis-pdf', [\App\Http\Controllers\PublicRamakKalaBildirimController::class, 'afisPdf'])
        ->whereNumber('nokta')->name('mehse.qr-bildirim.afis');
    Route::post('/mehse/ramak-kala/{bildirim}/convert-to-dof', [\App\Http\Controllers\PublicRamakKalaBildirimController::class, 'convertToDof'])
        ->whereNumber('bildirim')->name('mehse.ramak-kala.convert-to-dof');
    Route::post('/mehse/dof/{bulgu}/kapat', [\App\Http\Controllers\DofOnayController::class, 'onaylaVeKapat'])
        ->whereNumber('bulgu')->name('mehse.dof.kapat');
    Route::post('/mehse/dof/{bulgu}/reddet', [\App\Http\Controllers\DofOnayController::class, 'reddet'])
        ->whereNumber('bulgu')->name('mehse.dof.reddet');
});

// Yalnızca İşveren (IsyeriHesabi) tebellüğ onayı verebilir veya DÖF düzeltme kanıtı gönderebilir (Uzman/Admin → 403 Forbidden).
// [K5 · 10.12.2026] throttle: doğrulama kodu / kanıt yükleme uçlarına otomatik istek sınırı.
Route::middleware(['auth:web,isyeri', 'role:isveren', 'throttle:20,1'])->group(function () {
    Route::post('/mehse/tebligler/{teblig}/tebellug', [\App\Http\Controllers\TebligController::class, 'tebellugEt'])
        ->whereNumber('teblig')->name('mehse.teblig.tebellug');
    Route::post('/mehse/dof/{bulgu}/kanit-gonder', [\App\Http\Controllers\DofOnayController::class, 'kanitGonder'])
        ->whereNumber('bulgu')->name('mehse.dof.kanit-gonder');
});

Route::post('/imza/{token}', [\App\Http\Controllers\CanliImzaController::class, 'kaydet'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:20,1')->name('canli-imza.kaydet');
Route::get('/imza-dogrula/{kod}', [\App\Http\Controllers\CanliImzaController::class, 'dogrula'])
    ->where('kod', '[A-Za-z0-9]{12,32}')->middleware('throttle:60,1')->name('canli-imza.dogrula');

// Public QR Kodlu Ramak Kala ve Tehlikeli Durum Bildirimi (/bildir/{token}).
Route::get('/bildir/{token}', [\App\Http\Controllers\PublicRamakKalaBildirimController::class, 'goster'])
    ->where('token', '[A-Za-z0-9]{12,40}')->middleware('throttle:60,1')->name('qr.bildir.goster');
Route::post('/bildir/{token}', [\App\Http\Controllers\PublicRamakKalaBildirimController::class, 'kaydet'])
    ->where('token', '[A-Za-z0-9]{12,40}')->middleware('throttle:qr-bildirim')->name('qr.bildir.kaydet');
Route::get('/bildir-takip/{takipNo}', [\App\Http\Controllers\PublicRamakKalaBildirimController::class, 'takip'])
    ->where('takipNo', '[A-Za-z0-9\-]{6,40}')->middleware('throttle:30,1')->name('qr.bildir.takip');

// İşveren Paneli — Şifremi Unuttum ve 48 Saatlik Tek Kullanımlık Davet / Şifre Belirleme Akışı.
Route::get('/isyeri/sifremi-unuttum', [\App\Http\Controllers\IsyeriSifreController::class, 'unuttumForm'])
    ->middleware('throttle:30,1')->name('isyeri.sifre.unuttum');
Route::post('/isyeri/sifremi-unuttum', [\App\Http\Controllers\IsyeriSifreController::class, 'unuttumGonder'])
    ->middleware('throttle:5,1')->name('isyeri.sifre.unuttum.gonder');
Route::get('/isyeri/sifre-belirle/{token}', [\App\Http\Controllers\IsyeriSifreController::class, 'belirleForm'])
    ->where('token', '[A-Za-z0-9]{20,80}')->middleware('throttle:30,1')->name('isyeri.sifre.belirle');
Route::post('/isyeri/sifre-belirle/{token}', [\App\Http\Controllers\IsyeriSifreController::class, 'belirleKaydet'])
    ->where('token', '[A-Za-z0-9]{20,80}')->middleware('throttle:10,1')->name('isyeri.sifre.belirle.kaydet');

// Eski basılı QR posterleri için geriye uyumlu 301 yönlendirme → tek standart /bildir/{token}.
Route::get('/risk-bildir/{firma}/{imza}', [\App\Http\Controllers\QrRiskBildirimController::class, 'goster'])
    ->whereNumber('firma')->where('imza', '[a-f0-9]{20}')->middleware('throttle:60,1')->name('risk.bildir');

// Taşeron Self-Servis Evrak & Başvuru Portalı — giriş gerektirmeden taşeron evrak yükler (K2).
Route::get('/taseron-basvuru/{token}', [\App\Http\Controllers\TaseronBasvuruController::class, 'goster'])
    ->where('token', '[A-Za-z0-9]{20,48}')->middleware('throttle:60,1')->name('taseron.basvuru');
Route::post('/taseron-basvuru/{token}', [\App\Http\Controllers\TaseronBasvuruController::class, 'kaydet'])
    ->where('token', '[A-Za-z0-9]{20,48}')->middleware('throttle:20,1')->name('taseron.basvuru.kaydet');

// Müfettiş / Denetçi için süreli, salt-okunur ve erişim loglu teftiş ekranı (C21).
Route::get('/teftis/{token}', [\App\Http\Controllers\MufettisTeftisController::class, 'goster'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:60,1')->name('mufettis.teftis');
Route::get('/teftis/{token}/denetim-zip', [\App\Http\Controllers\MufettisTeftisController::class, 'denetimZip'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:15,1')->name('mufettis.teftis.zip');
Route::get('/teftis/{token}/pdf/{anahtar}', [\App\Http\Controllers\MufettisTeftisController::class, 'pdfIndir'])
    ->where('token', '[A-Za-z0-9]{20,64}')->where('anahtar', '[A-Za-z0-9\\\\_:.-]+')->middleware('throttle:40,1')->name('mufettis.teftis.pdf');

// Canlı (Senkron) Eğitim Oturumu sınav ve >=60 puan QR sertifika (E5).
Route::get('/canli-egitim-dogrula/{kod}', [\App\Http\Controllers\CanliEgitimController::class, 'dogrula'])
    ->where('kod', '[A-Za-z0-9]{8,32}')->middleware('throttle:60,1')->name('canli-egitim.dogrula');
Route::get('/canli-egitim/{token}', [\App\Http\Controllers\CanliEgitimController::class, 'goster'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:60,1')->name('canli-egitim.form');
Route::post('/canli-egitim/{token}', [\App\Http\Controllers\CanliEgitimController::class, 'sinavGonder'])
    ->where('token', '[A-Za-z0-9]{20,64}')->middleware('throttle:20,1')->name('canli-egitim.gonder');
Route::get('/canli-egitim/{token}/sertifika/{kod}', [\App\Http\Controllers\CanliEgitimController::class, 'sertifika'])
    ->where('token', '[A-Za-z0-9]{20,64}')->where('kod', '[A-Za-z0-9]{8,32}')->middleware('throttle:60,1')->name('canli-egitim.sertifika');

// OSGB opsiyonel canlı saha konumu paylaşımı (opt-in heartbeat — E9).
Route::post('/mehse/konum-bildir', function (Request $request) {
    $veri = $request->validate([
        'aktif' => ['required', 'boolean'],
        'enlem' => ['nullable', 'numeric', 'between:-90,90'],
        'boylam' => ['nullable', 'numeric', 'between:-180,180'],
    ]);

    /** @var User $user */
    $user = $request->user();
    $aktif = (bool) $veri['aktif'];
    $guncelleme = now()->timezone('Europe/Istanbul')->format('d.m.Y H:i');

    KullaniciAyarlari::kaydet($user, [
        'canli_konum' => [
            'aktif' => $aktif,
            'enlem' => $aktif ? ($veri['enlem'] ?? null) : null,
            'boylam' => $aktif ? ($veri['boylam'] ?? null) : null,
            'guncelleme' => $guncelleme,
            'guncelleme_ts' => now()->timestamp,
        ],
    ]);

    return response()->json([
        'ok' => true,
        'aktif' => $aktif,
        'guncelleme' => $guncelleme,
    ]);
})->middleware(['auth:web,isyeri', 'role:admin,uzman', 'throttle:30,1'])->name('mehse.konum.bildir');

// Sol bar "Aktif İşyeri Bağlamı" temizleme — tüm portföy görünümüne döner (Uzman, Admin ve İşyeri Hekimi).
Route::post('/mehse/aktif-firma/temizle', function () {
    \App\Support\KomutaFirma::sec(null);

    return response()->json(['ok' => true]);
})->middleware(['auth:web,isyeri', 'role:admin,uzman,isyeri_hekimi', 'throttle:60,1'])->name('mehse.aktif-firma.temizle');

// Kök adres = herkese açık tanıtım sayfası (29.10.2026); üye olmayanlar teklif isteyebilir,
// panel /admin'de. Teklif formu kayıt açar (TeklifTalebi), sahip hesap panelde görür.
Route::view('/', 'tanitim')->name('tanitim');
// url() alt klasörde (localhost/mehse) de doğru adresi üretir; düz '/admin' klasör adını düşürüyordu.
Route::get('/tanitim', fn () => redirect(url('/'), 301));
Route::view('/kvkk', 'pages.kvkk')->name('kvkk');
Route::view('/cerez-politikasi', 'pages.cerez-politikasi')->name('cerez');
Route::view('/bilgi-guvenligi', 'pages.bilgi-guvenligi')->name('bilgi-guvenligi');
Route::view('/android', 'pages.android')->name('android');
Route::view('/fiyatlandirma', 'pages.fiyatlandirma')->name('fiyatlandirma');
Route::get('/demo', [\App\Http\Controllers\UcretsizAraclarController::class, 'canliDemo'])->name('demo');
Route::view('/isg-sure-hesaplayici', 'pages.isg-sure-hesaplayici')->name('araclar.sure-tarih');
Route::view('/kaza-maliyeti-hesaplayici', 'pages.kaza-maliyeti-hesaplayici')->name('araclar.kaza-maliyeti');
Route::view('/ipc-hesaplayici', 'pages.ipc-hesaplayici')->name('araclar.ipc-hesaplayici');
Route::get('/araclar/tehlike-sinifi-sorgulama', [\App\Http\Controllers\UcretsizAraclarController::class, 'tehlikeSinifi'])->name('araclar.tehlike');
Route::get('/araclar/kaza-siklik-orani', [\App\Http\Controllers\UcretsizAraclarController::class, 'kazaSiklikOrani'])->name('araclar.kso');
Route::get('/araclar/isg-sure-hesaplama', [\App\Http\Controllers\UcretsizAraclarController::class, 'isgSureHesaplama'])->name('araclar.sure');
Route::get('/araclar/ipc-ceza-hesaplama', [\App\Http\Controllers\UcretsizAraclarController::class, 'ipcCezaHesaplama'])->name('araclar.ipc');
Route::get('/araclar/ilkyardimci-destek-elemani-hesaplama', [\App\Http\Controllers\UcretsizAraclarController::class, 'ilkyardimciDestekHesaplama'])->name('araclar.ekip');
Route::get('/araclar/fine-kinney-risk-hesaplama', [\App\Http\Controllers\UcretsizAraclarController::class, 'fineKinneyRiskHesaplama'])->name('araclar.risk');
Route::get('/sektor/{slug}', [\App\Http\Controllers\SektorController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('sektor.show');
// Arama motorları için site haritası (public/robots.txt bunu gösterir). lastmod = sayfa şablonunun son değişikliği.
Route::get('/sitemap.xml', function () {
    $tarih = fn (string $gorunum): string => date('Y-m-d', filemtime(resource_path("views/{$gorunum}.blade.php")));

    return response()->view('sitemap', [
        'sayfalar' => [
            ['adres' => 'https://mehse.com/', 'lastmod' => $tarih('tanitim'), 'changefreq' => 'weekly', 'priority' => '1.0'],
            ['adres' => 'https://mehse.com/fiyatlandirma', 'lastmod' => $tarih('pages/fiyatlandirma'), 'changefreq' => 'weekly', 'priority' => '0.9'],
            ['adres' => 'https://mehse.com/demo', 'lastmod' => $tarih('pages/demo'), 'changefreq' => 'weekly', 'priority' => '0.9'],
            ['adres' => 'https://mehse.com/isg-sure-hesaplayici', 'lastmod' => $tarih('pages/isg-sure-hesaplayici'), 'changefreq' => 'monthly', 'priority' => '0.9'],
            ['adres' => 'https://mehse.com/kaza-maliyeti-hesaplayici', 'lastmod' => $tarih('pages/kaza-maliyeti-hesaplayici'), 'changefreq' => 'monthly', 'priority' => '0.9'],
            ['adres' => 'https://mehse.com/ipc-hesaplayici', 'lastmod' => $tarih('pages/ipc-hesaplayici'), 'changefreq' => 'monthly', 'priority' => '0.9'],
            ['adres' => 'https://mehse.com/araclar/tehlike-sinifi-sorgulama', 'lastmod' => $tarih('pages/ucretsiz-araclar'), 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['adres' => 'https://mehse.com/araclar/isg-sure-hesaplama', 'lastmod' => $tarih('pages/ucretsiz-araclar'), 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['adres' => 'https://mehse.com/araclar/kaza-siklik-orani', 'lastmod' => $tarih('pages/ucretsiz-araclar'), 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['adres' => 'https://mehse.com/araclar/ipc-ceza-hesaplama', 'lastmod' => $tarih('pages/ucretsiz-araclar'), 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['adres' => 'https://mehse.com/araclar/ilkyardimci-destek-elemani-hesaplama', 'lastmod' => $tarih('pages/ucretsiz-araclar'), 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['adres' => 'https://mehse.com/araclar/fine-kinney-risk-hesaplama', 'lastmod' => $tarih('pages/ucretsiz-araclar'), 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['adres' => 'https://mehse.com/kvkk', 'lastmod' => $tarih('pages/kvkk'), 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['adres' => 'https://mehse.com/cerez-politikasi', 'lastmod' => $tarih('pages/cerez-politikasi'), 'changefreq' => 'monthly', 'priority' => '0.5'],
            ['adres' => 'https://mehse.com/bilgi-guvenligi', 'lastmod' => $tarih('pages/bilgi-guvenligi'), 'changefreq' => 'monthly', 'priority' => '0.6'],
            ['adres' => 'https://mehse.com/android', 'lastmod' => $tarih('pages/android'), 'changefreq' => 'monthly', 'priority' => '0.7'],
            // Sektör sayfaları (config/sektorler.php); içerik config'te olduğundan lastmod = config dosyası tarihi.
            ...collect(array_keys(config('sektorler', [])))->map(fn (string $slug) => [
                'adres' => 'https://mehse.com/sektor/'.$slug,
                'lastmod' => date('Y-m-d', max(filemtime(config_path('sektorler.php')), filemtime(resource_path('views/pages/sektor_detay.blade.php')))),
                'changefreq' => 'monthly',
                'priority' => '0.8',
            ])->all(),
        ],
    ])->header('Content-Type', 'application/xml; charset=utf-8');
})->name('sitemap');
// İşverene WhatsApp ile gönderilen rapor PDF'i — yalnız imzalı, süreli bağlantıyla (App\Support\IsverenWhatsApp).
Route::get('/paylasim/{tur}/{id}', \App\Http\Controllers\PaylasimPdfController::class)
    ->whereIn('tur', array_keys(\App\Support\IsverenWhatsApp::TURLER))->whereNumber('id')
    ->middleware(['signed', 'throttle:30,1'])->name('paylasim.pdf');

Route::post('/teklif-talebi', TeklifTalebiController::class)->middleware('throttle:5,60')->name('tanitim.teklif');

// Yıllık Planlar tek sayfadan üç ayrı sayfaya bölündü (01.10.2026) — eski yer imleri (yalnızca Uzman/Admin).
Route::middleware(['auth:web,isyeri', 'role:admin,uzman'])->group(function () {
    Route::redirect('/admin/yillik-planlar', '/admin/yillik-calisma-plani');
    Route::redirect('/admin/is-izni', '/admin/is-izin-formu', 301);
    Route::redirect('/admin/sertifika-olustur', '/admin/sertifika', 301);
    Route::get('/admin/saha-hizli-islem', fn (Request $request) => redirect('/admin/ziyaret'.($request->integer('firma') ? '?firma='.$request->integer('firma') : '')));
});

// Tema seçici — /admin panelindeki tüm roller (Admin, Uzman, İşyeri Hekimi) kullanabilir.
Route::post('/mehse/ayar/tema', function (Request $request) {
    $veri = $request->validate([
        'tema' => ['required', Rule::in(array_keys(KullaniciAyarlari::TEMALAR))],
    ], [
        'tema.required' => 'Tema seçimi zorunludur.',
        'tema.in' => 'Geçersiz tema seçimi.',
    ]);

    /** @var User $user */
    $user = $request->user();
    KullaniciAyarlari::kaydet($user, ['tema' => $veri['tema']]);

    return response()->noContent();
})->middleware(['auth:web', 'role:admin,uzman,isyeri_hekimi'])->name('mehse.ayar.tema');

// Profilim: uzmanın veya işyeri hekiminin kendi kaşe / imza görseli (Admin, Uzman, İşyeri Hekimi).
Route::get('/mehse/ayar/uzman-gorsel/{tur}', function (Request $request, string $tur) {
    abort_unless(in_array($tur, ['kase', 'imza'], true), 404);

    $yol = $request->user()?->{$tur.'_gorseli'};
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    abort_unless($yol && $disk->exists($yol), 404);

    return response()->file($disk->path($yol), ['Cache-Control' => 'private, max-age=300']);
})->where('tur', 'kase|imza')->middleware(['auth:web', 'role:admin,uzman,isyeri_hekimi'])->name('mehse.uzman-gorsel');

// PWA statik dosyaları: canlıda Apache doğrudan public/'ten sunar; yerel test/yerleşik sunucuda doğru MIME ile döner.
Route::get('/manifest.webmanifest', function () {
    $yol = public_path('manifest.webmanifest');
    abort_unless(is_file($yol), 404);

    return response()->file($yol, [
        'Content-Type' => 'application/manifest+json; charset=UTF-8',
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->name('pwa.manifest');

Route::get('/sw.js', function () {
    $yol = public_path('sw.js');
    abort_unless(is_file($yol), 404);

    return response()->file($yol, [
        'Content-Type' => 'application/javascript; charset=UTF-8',
        'Cache-Control' => 'no-cache, max-age=0',
        'Service-Worker-Allowed' => '/',
    ]);
})->name('pwa.sw');

Route::get('/offline.html', function () {
    $yol = public_path('offline.html');
    abort_unless(is_file($yol), 404);

    return response()->file($yol, [
        'Content-Type' => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-cache',
    ]);
})->name('pwa.offline');

// Çevrimdışı (IndexedDB) Hızlı Saha Bulgusu taslak senkronizasyon ucu (yalnızca yetkili Admin / İSG Uzmanı).
Route::post('/mehse/saha-bulgulari/cevrimdisi-kaydet', [\App\Http\Controllers\OfflineSahaBulgusuController::class, 'kaydet'])
    ->middleware(['auth:web,isyeri', 'role:admin,uzman', 'throttle:30,1'])
    ->name('mehse.saha-bulgulari.offline-kaydet');

// Gelişmiş AI İSG Otomasyonları (Saha Fotoğrafından DÖF & Yıllık Kurul Özeti — yalnızca Admin / İSG Uzmanı).
Route::middleware(['auth:web,isyeri', 'role:admin,uzman', 'throttle:20,1'])->prefix('/mehse/ai')->group(function () {
    Route::post('/dof-analiz', [\App\Http\Controllers\AiIsgController::class, 'dofAnaliz'])->name('mehse.ai.dof-analiz');
    Route::post('/kurul-ozeti', [\App\Http\Controllers\AiIsgController::class, 'kurulOzeti'])->name('mehse.ai.kurul-ozeti');
});

// Saha Gözlem PDF, Notlar ve Mevzuat Asistanı (yalnızca Uzman/Admin).
Route::middleware(['auth:web,isyeri', 'role:admin,uzman'])->group(function () {
    Route::get('/mehse/saha-gozlem/{rapor}/pdf', function (int $rapor, Request $request) {
        $s = SahaAnalizi::query()
            // [O6] Sahibi olunan + atanan firmalar (atanan uzman 404 almasın).
            ->whereIn('firma_id', $request->user()->calismaFirmaIdleri())
            ->findOrFail($rapor);

        return SahaAnaliziUretici::pdf($s);
    })->name('mehse.saha-gozlem.pdf');

    Route::prefix('/mehse/notlar')->group(function () {
        Route::get('/', function (Request $request) {
            /** @var User $user */
            $user = $request->user();

            return response()->json([
                'notlar' => \App\Support\UzmanNotlari::liste($user),
                'firmalar' => \App\Models\Firma::query()->calismaPortfoyu($user)->where('aktif', true)->orderBy('unvan')->get(['id', 'unvan']),
            ]);
        })->name('mehse.notlar.liste');

        Route::post('/', function (Request $request) {
            $veri = $request->validate([
                'metin' => ['required', 'string', 'max:500'],
                'etiket' => ['nullable', 'string', Rule::in(array_keys(\App\Support\UzmanNotlari::ETIKETLER))],
                'firma_id' => ['nullable', 'integer'],
            ]);

            /** @var User $user */
            $user = $request->user();
            $firmaId = isset($veri['firma_id']) ? (int) $veri['firma_id'] : null;

            if ($firmaId !== null) {
                $erisimVar = \App\Models\Firma::query()
                    ->whereKey($firmaId)
                    ->where(function ($q) use ($user): void {
                        $q->where('user_id', $user->id)
                            ->orWhereIn('id', $user->erisilebilirFirmaIdleri());
                    })
                    ->exists();
                abort_unless($erisimVar, 403, 'Bu firmaya not ekleme yetkiniz yok.');
            }

            return response()->json([
                'notlar' => \App\Support\UzmanNotlari::ekle($user, $veri['metin'], $veri['etiket'] ?? 'genel', $firmaId),
            ]);
        })->name('mehse.notlar.ekle');

        Route::post('/{id}/tamamla', function (string $id, Request $request) {
            /** @var User $user */
            $user = $request->user();

            return response()->json(['notlar' => \App\Support\UzmanNotlari::tamamlaToggle($user, $id)]);
        })->name('mehse.notlar.tamamla');

        Route::delete('/{id}', function (string $id, Request $request) {
            /** @var User $user */
            $user = $request->user();

            return response()->json(['notlar' => \App\Support\UzmanNotlari::sil($user, $id)]);
        })->name('mehse.notlar.sil');
    });

    Route::post('/mehse/mevzuat-sor', function (Request $request) {
        $veri = $request->validate(['soru' => ['required', 'string', 'max:500']]);
        $user = $request->user();

        if ($user instanceof User) {
            $canli = \App\Support\CanliPortfoyAsistani::sor($user, $veri['soru']);
            if ($canli !== null) {
                return response()->json($canli);
            }
        }

        return response()->json(\App\Support\GeminiMevzuatDanismani::sor($veri['soru']));
    })->middleware('throttle:30,1')->name('mehse.mevzuat.sor');
});

// Paylaşımlı sunucuda public_html/storage sembolik bağlantısı eksik olduğunda public diskindeki
// saha/DÖF fotoğrafları ve görsellerin 404 vermemesi için oturum + kiracı korumalı güvenli akış.
Route::get('/storage/{yol}', function (string $yol) {
    $temiz = ltrim($yol, '/');
    abort_if(
        $temiz === ''
        || str_contains($temiz, '..')
        || str_contains($temiz, "\0")
        || preg_match('#(^|/)\.#', $temiz),
        404,
    );

    $uzanti = strtolower(pathinfo($temiz, PATHINFO_EXTENSION));
    abort_unless(in_array($uzanti, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'pdf'], true), 404);

    // [G1] Varsayılan-reddet (default-deny) çoklu-kiracı sahiplik doğrulaması.
    $webUser = auth('web')->user();
    $isyeriHesap = auth('isyeri')->user();
    $calisan = auth('calisan')->user();

    abort_unless(
        \App\Support\StorageErisimDenetleyici::erisebilirMi(
            $temiz,
            $webUser instanceof User ? $webUser : null,
            $isyeriHesap instanceof \App\Models\IsyeriHesabi ? $isyeriHesap : null,
            $calisan instanceof \App\Models\Calisan ? $calisan : null,
        ),
        403,
    );

    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    abort_unless($disk->exists($temiz), 404);

    $basliklar = [
        'Cache-Control' => 'private, max-age=3600',
        'X-Content-Type-Options' => 'nosniff',
    ];

    // SVG inline script/XSS vektörünü tamamen etkisizleştir.
    if ($uzanti === 'svg') {
        $basliklar['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; sandbox";
        $basliklar['Content-Disposition'] = 'attachment; filename="'.basename($temiz).'"';
    }

    return response()->file($disk->path($temiz), $basliklar);
})->where('yol', '.*')->middleware('auth:web,isyeri,calisan')->name('mehse.storage.dosya');

// [M3] Arka planda kuyruk işi (FirmaEvrakPaketiHazirlaJob) ile üretilen ZIP paketlerinin süreli imzalı indirme ucu.
Route::get('/mehse/paket-indir/{dosya}', function (Request $request, string $dosya) {
    $user = $request->user();
    abort_unless($user instanceof User && (int) $request->integer('uid') === (int) $user->id, 403);

    $guvenliAd = basename($dosya);
    $tamYol = storage_path('app/private/paketler'.DIRECTORY_SEPARATOR.$guvenliAd);
    abort_unless(is_file($tamYol), 404);

    return response()->download($tamYol, $guvenliAd, [
        'Content-Type' => 'application/zip',
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->where('dosya', '[A-Za-z0-9._-]+\.zip')->middleware(['auth:web,isyeri', 'role:admin,uzman', 'signed'])->name('mehse.paket.indir');
