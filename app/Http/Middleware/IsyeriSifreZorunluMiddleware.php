<?php

namespace App\Http\Middleware;

use App\Filament\Isyeri\Pages\IsyeriSifreDegistir;
use App\Models\IsyeriHesabi;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * İşveren veya İşveren Vekili geçici şifreyle ilk kez giriş yaptığında
 * (`sifre_degistirmeli = true`) kendi özel şifresini belirlemeden diğer
 * ekranlara geçmesini engeller — 6331 tebellüğ hukuki ispatı için.
 */
class IsyeriSifreZorunluMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $hesap = auth('isyeri')->user();

        if (
            $hesap instanceof IsyeriHesabi
            && Schema::hasColumn('isyeri_hesaplari', 'sifre_degistirmeli')
            && $hesap->sifre_degistirmeli
            && ! $request->routeIs(
                'filament.isyeri.pages.sifre-degistir',
                'filament.isyeri.auth.logout',
            )
        ) {
            return redirect()->to(IsyeriSifreDegistir::getUrl());
        }

        return $next($request);
    }
}
