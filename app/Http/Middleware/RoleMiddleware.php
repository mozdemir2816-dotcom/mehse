<?php

namespace App\Http\Middleware;

use App\Models\Calisan;
use App\Models\IsyeriHesabi;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Merkezi Rol Bazlı Erişim Denetimi (RBAC) Middleware'i.
 *
 * Roller:
 *  - admin          : users.rol = 'sahip' (web guard)
 *  - uzman          : users.rol != 'sahip' && !hekimMi() (web guard — İSG Uzmanı / DSP)
 *  - isyeri_hekimi  : users.rol = 'isyeri_hekimi' (web guard — İşyeri Hekimi, KVKK sağlık izolasyonlu)
 *  - isveren        : isyeri_hesaplari (isyeri guard)
 *  - calisan        : calisanlar (calisan guard)
 *
 * Kural:
 *  - Hiçbir guard'da oturum yoksa misafir giriş sayfasına yönlendirir (JSON isteklerde 401).
 *  - Oturum açık ama kullanıcının rolü izinli listede değilse KESİN olarak HTTP 403 Forbidden döner
 *    (ör. İşveren hesabıyla /admin/dof veya uzman API'sine doğrudan URL girilmesi → 403).
 */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$izinliRoller): Response
    {
        if ($request->routeIs(
            'filament.admin.auth.*',
            'filament.admin.osgb-basvuru',
            'filament.isyeri.auth.*',
            'filament.portal.auth.*',
        )) {
            return $next($request);
        }

        $aktifRoller = self::aktifRoller();

        if ($aktifRoller === []) {
            if ($request->expectsJson()) {
                abort(401, 'Devam etmek için oturum açmalısınız.');
            }

            $hedef = $izinliRoller === ['isveren'] ? '/isyeri/login' : '/admin/login';

            return redirect()->guest($hedef);
        }

        foreach ($aktifRoller as $rol) {
            if (in_array($rol, $izinliRoller, true)) {
                return $next($request);
            }
        }

        abort(403, 'Bu ekran veya işlem için rol yetkiniz bulunmamaktadır.');
    }

    /** @return array<int, string> */
    public static function aktifRoller(): array
    {
        $roller = [];

        $web = auth('web')->user();
        if ($web instanceof User && $web->aktif) {
            if ($web->hekimMi()) {
                $roller[] = 'isyeri_hekimi';
            } elseif ($web->sahipMi()) {
                $roller[] = 'admin';
            } else {
                $roller[] = 'uzman';
            }
        }

        $isyeri = auth('isyeri')->user();
        if ($isyeri instanceof IsyeriHesabi && $isyeri->aktif) {
            $roller[] = 'isveren';
        }

        $calisan = auth('calisan')->user();
        if ($calisan instanceof Calisan) {
            $roller[] = 'calisan';
        }

        return $roller;
    }
}
