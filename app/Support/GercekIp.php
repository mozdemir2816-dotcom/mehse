<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Cloudflare / reverse proxy arkasında gerçek istemci IP adresini güvenli biçimde okur.
 *
 * [K1 · 10.12.2026] Başlıklar (CF-Connecting-IP, X-Forwarded-For) YALNIZCA isteği doğrudan
 * gönderen adres (REMOTE_ADDR) güvenilir bir vekil ise (Cloudflare IP aralıkları veya
 * sunucunun kendi yerel/özel ağı) dikkate alınır. Aksi hâlde herkes başlığa istediği IP'yi
 * yazıp tebellüğ ispat kaydını sahteleyebilir ve hız sınırlarını aşabilirdi.
 *
 * Öncelik: (güvenilir vekilden gelmişse) CF-Connecting-IP → X-Forwarded-For (sağdan ilk
 * güvenilmeyen adres) → REMOTE_ADDR.
 */
class GercekIp
{
    /**
     * Cloudflare yayınlanmış IP aralıkları (https://www.cloudflare.com/ips/) + yerel/özel ağlar.
     * Cloudflare listeyi nadiren değiştirir; değişirse buraya eklenir.
     *
     * @var array<int, string>
     */
    public const GUVENILIR_VEKILLER = [
        // Cloudflare IPv4
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        // Cloudflare IPv6
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        // Sunucunun kendi yerel / özel ağı (paylaşımlı sunucu ön vekili, XAMPP)
        '127.0.0.0/8', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7',
    ];

    public static function al(?Request $request = null): ?string
    {
        $req = $request ?? request();

        if (! $req instanceof Request) {
            return null;
        }

        $dogrudan = (string) $req->server('REMOTE_ADDR', '');
        $dogrudanGecerli = filter_var($dogrudan, FILTER_VALIDATE_IP) ? $dogrudan : null;

        if ($dogrudanGecerli === null || ! self::guvenilirVekilMi($dogrudanGecerli)) {
            return $dogrudanGecerli;
        }

        // 1. Cloudflare gerçek istemci başlığı
        $cfIp = trim((string) $req->header('CF-Connecting-IP', ''));
        if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return $cfIp;
        }

        // 2. Proxy zinciri: sağdan sola, güvenilir vekilleri atlayıp ilk güvenilmeyen adres istemcidir.
        $xff = trim((string) $req->header('X-Forwarded-For', ''));
        if ($xff !== '') {
            $adaylar = array_values(array_filter(
                array_map('trim', explode(',', $xff)),
                fn (string $a) => $a !== '' && filter_var($a, FILTER_VALIDATE_IP),
            ));

            for ($i = count($adaylar) - 1; $i >= 0; $i--) {
                if (! self::guvenilirVekilMi($adaylar[$i]) || $i === 0) {
                    return $adaylar[$i];
                }
            }
        }

        return $dogrudanGecerli;
    }

    public static function guvenilirVekilMi(string $ip): bool
    {
        return IpUtils::checkIp($ip, self::GUVENILIR_VEKILLER);
    }
}
