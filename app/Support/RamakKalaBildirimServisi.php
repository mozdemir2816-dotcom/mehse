<?php

namespace App\Support;

use App\Models\Bildirim;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\QrBildirimNoktasi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Notifications\RamakKalaTehlikeBildirimi;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * QR Ramak Kala / Tehlikeli Durum Bildirimi Orkestratörü.
 *
 * Bildirim gönderildiğinde ilgili firmanın:
 *  1) İşverenine (IsyeriHesabi veya firma iletişim bilgileri)
 *  2) Atanan İSG Uzmanlarına (firmalar.user_id + kullanici_firmalar + firma.igu)
 * eşzamanlı olarak:
 *  (a) Sistem içi bildirim (Laravel notifications + MEHSE bildirimler zili)
 *  (b) E-posta bildirimi
 *  (c) WhatsApp Cloud API otomatik mesajı
 * iletir.
 */
class RamakKalaBildirimServisi
{
    /** @return array{isveren_bildirildi: bool, uzman_sayisi: int} */
    public static function bildir(
        SahaBulgusu $bulgu,
        QrBildirimNoktasi $nokta,
        string $bildirimTuru,
        bool $anonim = true,
        ?string $bildirenAd = null,
    ): array {
        $firma = $nokta->firma()->withoutGlobalScopes()->with(['user', 'igu', 'isyeriHesabi'])->first();
        if (! $firma) {
            return ['isveren_bildirildi' => false, 'uzman_sayisi' => 0];
        }

        $nokta->setRelation('firma', $firma);

        $adminUrl = url('/admin/hizli-saha-bulgusu?firma='.$firma->id);
        $isyeriUrl = url('/isyeri/evraklar');

        // 1. İŞVEREN BİLDİRİMİ (DB + Mail + WhatsApp Cloud API)
        $isverenBildirildi = self::isvereneBildir($firma, $bulgu, $nokta, $bildirimTuru, $anonim, $bildirenAd, $isyeriUrl);

        // 2. ATANAN İSG UZMANI / UZMANLARI BİLDİRİMİ (DB + MEHSE Zili + Mail + WhatsApp Cloud API)
        $uzmanSayisi = self::uzmanlaraBildir($firma, $bulgu, $nokta, $bildirimTuru, $anonim, $bildirenAd, $adminUrl);

        return [
            'isveren_bildirildi' => $isverenBildirildi,
            'uzman_sayisi' => $uzmanSayisi,
        ];
    }

    private static function isvereneBildir(
        Firma $firma,
        SahaBulgusu $bulgu,
        QrBildirimNoktasi $nokta,
        string $bildirimTuru,
        bool $anonim,
        ?string $bildirenAd,
        string $isyeriUrl,
    ): bool {
        $bildirim = new RamakKalaTehlikeBildirimi($bulgu, $nokta, $bildirimTuru, $anonim, $bildirenAd, $isyeriUrl);

        try {
            $hesap = $firma->isyeriHesabi;
            if ($hesap instanceof IsyeriHesabi) {
                $hesap->setRelation('firma', $firma);
                $hesap->notify($bildirim);

                return true;
            }

            if (filled($firma->eposta) || filled($firma->telefon)) {
                $anon = new AnonymousNotifiable;
                if (filled($firma->eposta)) {
                    $anon->route('mail', $firma->eposta);
                }
                if (filled($firma->telefon)) {
                    $anon->route('whatsApp', $firma->telefon);
                }
                $anon->notify($bildirim);

                return true;
            }
        } catch (Throwable $e) {
            Log::warning('QR Ramak Kala işveren bildirimi gönderilemedi: '.$e->getMessage(), [
                'firma_id' => $firma->id,
                'bulgu_id' => $bulgu->id,
            ]);
        }

        return false;
    }

    private static function uzmanlaraBildir(
        Firma $firma,
        SahaBulgusu $bulgu,
        QrBildirimNoktasi $nokta,
        string $bildirimTuru,
        bool $anonim,
        ?string $bildirenAd,
        string $adminUrl,
    ): int {
        $uzmanIdleri = collect([$firma->user_id])
            ->merge(
                Schema::hasTable('kullanici_firmalar')
                    ? DB::table('kullanici_firmalar')->where('firma_id', $firma->id)->pluck('user_id')
                    : collect()
            )
            ->filter()
            ->map(static fn ($id) => (int) $id)
            ->unique()
            ->values();

        $uzmanlar = User::query()
            ->whereIn('id', $uzmanIdleri)
            ->where('aktif', true)
            ->get();

        $bildirim = new RamakKalaTehlikeBildirimi($bulgu, $nokta, $bildirimTuru, $anonim, $bildirenAd, $adminUrl);
        $gonderilenEpostalar = [];
        $sayac = 0;

        foreach ($uzmanlar as $uzman) {
            try {
                $uzman->notify($bildirim);
                if (filled($uzman->email)) {
                    $gonderilenEpostalar[] = mb_strtolower((string) $uzman->email);
                }
                self::mehseZilineYaz($uzman->id, $firma, $bulgu, $nokta, $bildirimTuru, $adminUrl);
                $sayac++;
            } catch (Throwable $e) {
                Log::warning('QR Ramak Kala uzman bildirimi gönderilemedi: '.$e->getMessage(), [
                    'user_id' => $uzman->id,
                    'bulgu_id' => $bulgu->id,
                ]);
            }
        }

        // Firmaya atanmış ayrı İGU personel kaydı varsa (farklı e-posta/telefon) ona da mail + WhatsApp gönder.
        $igu = $firma->igu;
        if ($igu && (filled($igu->eposta) || filled($igu->telefon))) {
            $iguEposta = filled($igu->eposta) ? mb_strtolower((string) $igu->eposta) : null;
            if (! $iguEposta || ! in_array($iguEposta, $gonderilenEpostalar, true)) {
                try {
                    $rota = new AnonymousNotifiable;
                    if (filled($igu->eposta)) {
                        $rota->route('mail', $igu->eposta);
                    }
                    if (filled($igu->telefon)) {
                        $rota->route('whatsApp', $igu->telefon);
                    }
                    $rota->notify($bildirim);
                    $sayac++;
                } catch (Throwable $e) {
                    Log::warning('QR Ramak Kala İGU personel bildirimi gönderilemedi: '.$e->getMessage());
                }
            }
        }

        return $sayac;
    }

    /** MEHSE üst çubuktaki bildirim ziline (bildirimler tablosu) anında okunmamış kayıt düşer. */
    private static function mehseZilineYaz(
        int $userId,
        Firma $firma,
        SahaBulgusu $bulgu,
        QrBildirimNoktasi $nokta,
        string $bildirimTuru,
        string $adminUrl,
    ): void {
        if (! Schema::hasTable('bildirimler')) {
            return;
        }

        $tur = $bildirimTuru === 'ramak_kala' ? 'Ramak Kala' : 'Tehlikeli Durum';

        Bildirim::query()->updateOrCreate(
            [
                'user_id' => $userId,
                'anahtar' => 'qr-bildirim-'.$bulgu->id,
            ],
            [
                'firma_id' => $firma->id,
                'seviye' => $bildirimTuru === 'tehlikeli_durum' ? 'kritik' : 'uyari',
                'baslik' => "Yeni QR {$tur} — {$firma->unvan} ({$nokta->bolum})",
                'aciklama' => Str::limit((string) $bulgu->uygunsuzluk, 240),
                'tarih' => now()->toDateString(),
                'url' => $adminUrl,
                'okundu_at' => null,
                'cozuldu_at' => null,
            ],
        );
    }
}
