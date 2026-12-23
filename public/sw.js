/*
 * MEHSE İSG Saha Service Worker (PWA — hibrit tema & KVKK güvenli önbellek).
 *
 * Bilerek dar tutuldu: yalnızca GET statik dosyaları (Vite build, Filament css/js,
 * ikon, font) ve offline.html önbelleğe alınır.
 * POST/PUT/PATCH/DELETE istekleri, Livewire çağrıları, /storage dosyaları ve
 * sağlık / EK-2 / KVKK / tebliğ / DÖF uçları KESİNLİKLE önbelleğe alınmaz.
 *
 * Değişiklikte SURUM'u artırın; eski önbellek activate'te silinir.
 */
const SURUM = 'mehse-v2';
const KOK = new URL('./', self.location).href;
const CEVRIMDISI = KOK + 'offline.html';
const ON_YUKLE = [CEVRIMDISI];

// Yalnızca uzun ömürlü statik dosya yolları (CSS/JS/ikon/font).
const STATIK = /\/(build\/assets|css|js|fonts|images)\//;

// KVKK, sağlık, özel evrak, Livewire ve API yolları hiçbir koşulda önbelleğe girmez.
const HASSAS_YOL = /\/(storage|saglik|muayene|tahlil|ek-2|meslek-hastaligi|ibys|arsiv|teblig|dof|livewire|api|mehse)\b/i;

self.addEventListener('install', (e) => {
    e.waitUntil(caches.open(SURUM).then((c) => c.addAll(ON_YUKLE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
    e.waitUntil(
        caches.keys()
            .then((adlar) => Promise.all(adlar.filter((a) => a !== SURUM).map((a) => caches.delete(a))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (e) => {
    const istek = e.request;
    // POST / PUT / PATCH / DELETE asla önbelleğe alınmaz.
    if (istek.method !== 'GET') return;

    const url = new URL(istek.url);

    // Hassas KVKK / sağlık / storage / API yollarını her zaman doğrudan ağa bırak.
    if (url.origin === self.location.origin && (url.pathname.includes('/storage/') || HASSAS_YOL.test(url.pathname))) {
        return;
    }

    // Sayfa açılışı: her zaman ağdan; bağlantı yoksa çevrimdışı sayfası.
    if (istek.mode === 'navigate') {
        e.respondWith(fetch(istek).catch(() => caches.match(CEVRIMDISI)));
        return;
    }

    // Google Fonts dosyaları (değişmez) ve kendi statik dosyalarımız: önce önbellek.
    const font = url.hostname === 'fonts.gstatic.com';
    const statik = url.origin === self.location.origin && STATIK.test(url.pathname) && !url.pathname.includes('/storage/');
    if (!font && !statik) return;

    const degismez = font || url.pathname.includes('/build/assets/') || url.searchParams.has('v');

    e.respondWith(caches.open(SURUM).then(async (c) => {
        const kayitli = await c.match(istek);
        if (kayitli && degismez) return kayitli;

        const ag = fetch(istek).then((yanit) => {
            if (yanit.ok || yanit.type === 'opaque') c.put(istek, yanit.clone());
            return yanit;
        });
        if (!kayitli) return ag;

        e.waitUntil(ag.catch(() => {}));
        return kayitli;
    }));
});

// ---- Telefon bildirimi (App\Support\WebPush / TelefonBildirimi) -------------
self.addEventListener('push', (e) => {
    let veri = {};
    try { veri = e.data ? e.data.json() : {}; } catch { veri = { body: e.data && e.data.text() }; }

    e.waitUntil(self.registration.showNotification(veri.title || 'MEHSE İSG Saha', {
        body: veri.body || '',
        tag: veri.tag || 'mehse',
        renotify: true,
        icon: KOK + 'images/pwa/ikon-192.png',
        badge: KOK + 'images/pwa/ikon-192.png',
        lang: 'tr',
        data: { url: veri.url || KOK + 'admin' },
    }));
});

// Dokununca: açık MEHSE penceresi varsa ona geç ve adrese git, yoksa yeni aç.
self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const hedef = new URL(e.notification.data?.url || KOK + 'admin', self.location).href;

    e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((pencereler) => {
        const acik = pencereler.find((p) => p.url.startsWith(KOK));
        if (acik) return acik.focus().then((p) => (p || acik).navigate(hedef));
        return self.clients.openWindow(hedef);
    }));
});
