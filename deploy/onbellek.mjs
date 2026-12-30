// Canlı sunucuda Laravel önbelleklerini yeniler (config, rota, view, event, Filament bileşen + Blade ikon).
//
// Kullanım:
//   node deploy/onbellek.mjs            -> php artisan optimize        (önbellekleri kur / yenile)
//   node deploy/onbellek.mjs --temizle  -> php artisan optimize:clear  (geri al: önbelleksiz çalış)
//   node deploy/onbellek.mjs --komut "risk:puan-tamamla --rapor=RD-2026-127"
//                                       -> canlıda tek bir artisan komutu (yalnız risk:* ve kurulum:* komutları)
//
// deploy.mjs her yüklemenin sonunda bunu kendiliğinden çağırır (--onbelleksiz ile atlanır).
// Önbellek kuruluyken config/*.php değişiklikleri ancak bu yenilemeyle canlıya yansır.
//
// Paylaşımlı sunucuda SSH yok: rastgele adlı, gizli anahtarlı tek seferlik bir PHP dosyası
// web köküne yüklenir, HTTPS ile çağrılır, dosya ilk satırda kendini siler; ayrıca finally'de
// FTP ile de silinir. Anahtar yanlışsa 404 döner. (02.11.2026 — canlı yavaşlık incelemesi.)

import { Client } from 'basic-ftp';
import crypto from 'node:crypto';
import dns from 'node:dns/promises';
import fs from 'node:fs';
import https from 'node:https';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

/** Yerel ISP DNS eski IP önbellekliyorsa 1.1.1.1 üzerinden gerçek Cloudflare TLS ile çağırır. */
async function guvenliHttpsGet(urlStr) {
    try {
        const y = await fetch(urlStr, { signal: AbortSignal.timeout(240_000) });
        return { ok: y.ok, status: y.status, text: await y.text() };
    } catch {
        const u = new URL(urlStr);
        const r = new dns.Resolver();
        r.setServers(['1.1.1.1', '8.8.8.8']);
        const [ip] = await r.resolve4(u.hostname);
        return await new Promise((resolve, reject) => {
            const req = https.request({
                host: ip,
                port: u.port || 443,
                path: u.pathname + u.search,
                method: 'GET',
                servername: u.hostname,
                headers: { Host: u.hostname },
                timeout: 240_000,
            }, (res) => {
                let body = '';
                res.setEncoding('utf8');
                res.on('data', (c) => { body += c; });
                res.on('end', () => resolve({ ok: res.statusCode >= 200 && res.statusCode < 300, status: res.statusCode, text: body }));
            });
            req.on('error', reject);
            req.on('timeout', () => { req.destroy(new Error('timeout')); });
            req.end();
        });
    }
}

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

function envDeploy() {
    const env = {};
    for (const l of fs.readFileSync(path.join(ROOT, '.env.deploy'), 'utf8').split(/\r?\n/)) {
        const i = l.indexOf('=');
        if (i > 0 && !l.trim().startsWith('#')) env[l.slice(0, i).trim()] = l.slice(i + 1).trim();
    }
    return env;
}

function phpBetik(anahtar, komut) {
    return `<?php
// mehse — tek seferlik önbellek işlemi (deploy/onbellek.mjs yükler, çağırır, siler).
if (!hash_equals('${anahtar}', (string) ($_GET['t'] ?? ''))) { http_response_code(404); exit; }
@unlink(__FILE__);
@set_time_limit(300);
header('Content-Type: text/plain; charset=utf-8');
define('LARAVEL_START', microtime(true));
require __DIR__.'/mehse-app/vendor/autoload.php';
$app = require __DIR__.'/mehse-app/bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
try {
    $kod = Illuminate\\Support\\Facades\\Artisan::call('${komut}');
    echo preg_replace('/\\e\\[[0-9;]*m/', '', Illuminate\\Support\\Facades\\Artisan::output());
    echo "\\nSONUC=".$kod."\\n";
} catch (Throwable $e) {
    echo 'HATA: '.get_class($e).': '.$e->getMessage()."\\nSONUC=1\\n";
}
if (function_exists('opcache_reset')) { echo 'OPCACHE='.(@opcache_reset() ? 'sifirlandi' : 'kapali')."\\n"; }
`;
}

/** Önbelleği yeniler (temizle=true ise kaldırır). Başarılıysa true döner. */
export async function onbellekYenile({ temizle = false, sessiz = false, ozelKomut = null } = {}) {
    const env = envDeploy();
    const site = (env.SITE_URL || 'https://mehse.com').replace(/\/$/, '');
    // kurulum:* — tek tabloyu kuran, tekrar çalıştırılabilir komutlar (14.11.2026, ör. kurulum:kontrol-karti).
    if (ozelKomut && !/^(risk|kurulum):[a-z0-9:-]+( --?[a-zA-Z0-9-]+(=[A-Za-z0-9._-]+)?)*$/.test(ozelKomut)) {
        throw new Error(`İzin verilmeyen komut: ${ozelKomut} (yalnız "risk:..." / "kurulum:..." ve basit seçenekler)`);
    }
    const komut = ozelKomut ?? (temizle ? 'optimize:clear' : 'optimize');
    const anahtar = crypto.randomBytes(24).toString('hex');
    const dosya = `onbellek-${crypto.randomBytes(8).toString('hex')}.php`;
    const yerel = path.join(os.tmpdir(), dosya);
    fs.writeFileSync(yerel, phpBetik(anahtar, komut));

    const c = new Client(30_000);
    const log = (...a) => { if (!sessiz) console.log(...a); };
    const baglan = async () => {
        c.close();
        await c.access({
            host: env.FTP_HOST, port: Number(env.FTP_PORT || 21), user: env.FTP_USER, password: env.FTP_PASSWORD,
            secure: env.FTP_SECURE === 'false' ? false : true, secureOptions: { rejectUnauthorized: false },
        });
    };
    try {
        for (let deneme = 1; deneme <= 5; deneme++) {
            try {
                await baglan();
                await c.uploadFrom(yerel, dosya);
                break;
            } catch (e) {
                if (deneme === 5) throw e;
                log(`[onbellek] FTPS yükleme denemesi ${deneme}/5 başarısız: ${e.message} — tekrar deneniyor...`);
                await new Promise((r) => setTimeout(r, 3000 * deneme));
            }
        }
        log(`[onbellek] php artisan ${komut} çalıştırılıyor...`);

        const yanit = await guvenliHttpsGet(`${site}/${dosya}?t=${anahtar}`);
        const metin = yanit.text;
        const basarili = yanit.ok && /SONUC=0/.test(metin);
        log(metin.split('\n').filter((s) => s.trim()).map((s) => '[onbellek]   ' + s.trim()).join('\n'));
        log(basarili ? '[onbellek] tamamlandı.' : ozelKomut
            ? `[onbellek] UYARI: komut yanıtı alınamadı (HTTP ${yanit.status}) — sunucu uzun isteği kesmiş olabilir; iş arka planda sürüyor olabilir.`
            : `[onbellek] UYARI: başarısız (HTTP ${yanit.status}). Geri almak için: node deploy/onbellek.mjs --temizle`);

        return basarili;
    } finally {
        try { await c.remove(dosya); } catch { /* betik kendini zaten sildi */ }
        c.close();
        fs.rmSync(yerel, { force: true });
    }
}

// Doğrudan çalıştırıldıysa
if (import.meta.url === pathToFileURL(process.argv[1]).href) {
    const i = process.argv.indexOf('--komut');
    const ok = await onbellekYenile({ temizle: process.argv.includes('--temizle'), ozelKomut: i > -1 ? process.argv[i + 1] : null });
    process.exit(ok ? 0 : 1);
}
