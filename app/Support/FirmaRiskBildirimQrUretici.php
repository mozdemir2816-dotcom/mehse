<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\QrBildirimNoktasi;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Firma Bazlı "Sahadan Risk, Tehlike ve Ramak Kala Bildirim QR Posteri" (A4 PDF).
 *
 * 15.12.2026: Tüm QR posterleri tek standart olan `/bildir/{token}` (QrBildirimNoktasi)
 * adresine tekilleştirilmiştir. `imzaKodu` ve `imzaGecerliMi` metodları yalnızca eski
 * basılı posterlerin 301 yönlendirmesi ve SahaZiyaretKanitYonetici doğrulaması için korunur.
 */
class FirmaRiskBildirimQrUretici
{
    public static function imzaKodu(Firma $firma): string
    {
        return substr(hash_hmac('sha256', 'mehse-risk-qr-'.$firma->id, (string) config('app.key')), 0, 20);
    }

    public static function imzaGecerliMi(Firma $firma, string $imza): bool
    {
        return hash_equals(static::imzaKodu($firma), $imza);
    }

    /** Firma için aktif QR Ramak Kala bildirim noktasını döndürür; yoksa "Genel Saha" noktası açar. */
    public static function varsayilanNokta(Firma $firma): QrBildirimNoktasi
    {
        $mevcut = QrBildirimNoktasi::query()
            ->where('firma_id', $firma->id)
            ->where('aktif', true)
            ->orderBy('id')
            ->first();

        if ($mevcut) {
            return $mevcut;
        }

        return QrBildirimNoktasi::create([
            'firma_id' => $firma->id,
            'bolum' => 'Genel Saha',
            'aciklama' => 'Firma geneli QR Ramak Kala ve Tehlikeli Durum bildirim noktası.',
            'token' => Str::random(24),
            'aktif' => true,
        ]);
    }

    public static function bildirimAdresi(Firma $firma): string
    {
        if (Schema::hasTable('qr_bildirim_noktalari')) {
            return route('qr.bildir.goster', ['token' => static::varsayilanNokta($firma)->token]);
        }

        return route('risk.bildir', [
            'firma' => $firma->id,
            'imza' => static::imzaKodu($firma),
        ]);
    }

    public static function qrDataUri(Firma $firma): string
    {
        return (new QRCode(new QROptions([
            'outputBase64' => true,
            'addQuietzone' => true,
        ])))->render(static::bildirimAdresi($firma));
    }

    public static function pdf(Firma $firma): StreamedResponse
    {
        $firma->loadMissing(['igu', 'isyeriHekimi']);

        $pdf = Pdf::loadView('pdf.firma-risk-bildirim-qr', [
            'firma' => $firma,
            'qrDataUri' => static::qrDataUri($firma),
            'bildirimUrl' => static::bildirimAdresi($firma),
            'tarih' => now()->format('d.m.Y'),
        ])->setPaper('a4');

        $ad = 'risk-bildirim-qr-posteri-'.Str::slug($firma->unvan).'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }
}
