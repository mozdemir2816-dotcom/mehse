<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Cloudflare / reverse proxy arkasında gerçek istemci IP adresini güvenli biçimde okur.
 * Öncelik: CF-Connecting-IP → X-Forwarded-For (ilk geçerli IP) → REMOTE_ADDR / $request->ip().
 */
class GercekIp
{
    public static function al(?Request $request = null): ?string
    {
        $req = $request ?? request();

        if (! $req instanceof Request) {
            return null;
        }

        // 1. Cloudflare gerçek istemci başlığı
        $cfIp = trim((string) $req->header('CF-Connecting-IP', ''));
        if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return $cfIp;
        }

        // 2. Proxy zinciri (X-Forwarded-For: ilk adres asıl istemcidir)
        $xff = trim((string) $req->header('X-Forwarded-For', ''));
        if ($xff !== '') {
            foreach (explode(',', $xff) as $parca) {
                $aday = trim($parca);
                if ($aday !== '' && filter_var($aday, FILTER_VALIDATE_IP)) {
                    return $aday;
                }
            }
        }

        // 3. Standart Laravel / REMOTE_ADDR
        $ip = $req->ip();

        return ($ip && filter_var($ip, FILTER_VALIDATE_IP)) ? $ip : null;
    }
}
