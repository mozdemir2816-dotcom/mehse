<?php

namespace App\Http\Controllers;

use App\Models\CanliEgitimOturumu;
use App\Support\CanliEgitimYonetici;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Canlı (Senkron) Eğitim Oturumu sınav ve geçme puanına (60) otomatik QR sertifika denetleyicisi (E5).
 */
class CanliEgitimController extends Controller
{
    public const DENEME_HAKKI = 3;

    /** Bu andan önce verilmiş sertifikaların QR'ı katılım anahtarını taşıyordu (düzeltme: 23.12.2026). */
    private const ESKI_QR_SINIRI = '2026-12-23 12:00:00';

    /** Sınava açık oturum; eski QR'lı sertifika vermiş oturumlarda sınav kapalıdır. */
    private function sinavOturumu(string $token): CanliEgitimOturumu
    {
        $oturum = CanliEgitimOturumu::query()->with('firma')->where('katilim_token', $token)->where('aktif', true)->firstOrFail();

        abort_if(
            $oturum->created_at?->lt(self::ESKI_QR_SINIRI) && collect($oturum->sonuclar ?? [])->contains(fn (array $s) => ! empty($s['gecti'])),
            410,
            'Bu sınav oturumu kapatıldı. Eğitimciden yeni sınav bağlantısı isteyin.',
        );

        return $oturum;
    }

    /** Sertifika doğrulama sayfası (QR hedefi) — indirme ve sınav bağlantısı içermez. */
    public function dogrula(string $kod)
    {
        $kod = strtoupper($kod);
        $oturum = CanliEgitimOturumu::query()->with('firma')->where('sonuclar', 'like', '%"'.$kod.'"%')->first();
        $sonuc = collect($oturum?->sonuclar ?? [])->first(fn (array $s) => ($s['kod'] ?? null) === $kod && ! empty($s['gecti']));

        return response()->view('canli-egitim-dogrula', ['oturum' => $oturum, 'sonuc' => $sonuc], $sonuc ? 200 : 404);
    }

    /** Aynı kişi: iki tarafta da T.C. varsa T.C., yoksa ad soyad eşleşir (T.C. boş bırakarak sınır aşılmasın). */
    private static function ayniKisi(array $a, array $b): bool
    {
        if (filled($a['tc'] ?? null) && filled($b['tc'] ?? null)) {
            return $a['tc'] === $b['tc'];
        }

        return \App\Support\EgitimTakibi::adAnahtari($a['ad_soyad'] ?? null) === \App\Support\EgitimTakibi::adAnahtari($b['ad_soyad'] ?? null);
    }

    public function goster(string $token)
    {
        $oturum = $this->sinavOturumu($token);

        return view('canli-egitim-sinav', [
            'oturum' => $oturum,
            'sonuc' => session('canli_egitim_sonuc'),
        ]);
    }

    public function sinavGonder(string $token, Request $request)
    {
        $oturum = $this->sinavOturumu($token);

        $veri = $request->validate([
            'ad_soyad' => ['required', 'string', 'min:3', 'max:160'],
            'tc' => ['nullable', 'string', 'max:14'],
            'cevaplar' => ['required', 'array'],
        ]);

        $sorular = (array) ($oturum->sorular ?? []);
        $toplam = max(1, count($sorular));
        $dogruSayisi = 0;

        foreach ($sorular as $i => $s) {
            if (isset($veri['cevaplar'][$i]) && (int) $veri['cevaplar'][$i] === (int) ($s['dogru'] ?? 0)) {
                $dogruSayisi++;
            }
        }

        $puan = (int) round(($dogruSayisi / $toplam) * 100);
        $gecti = $puan >= (int) $oturum->gecme_notu;
        $kod = strtoupper(Str::random(14));

        $kayit = [
            'ad_soyad' => trim($veri['ad_soyad']),
            'tc' => $veri['tc'] ? substr(preg_replace('/\D/', '', $veri['tc']), 0, 11) : null,
            'puan' => $puan,
            'dogru' => $dogruSayisi,
            'toplam' => $toplam,
            'gecti' => $gecti,
            'kod' => $kod,
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y H:i'),
        ];

        // Eşzamanlı gönderimlerde JSON sonuclar yarış koşulunu (race condition) engelle.
        DB::transaction(function () use ($oturum, $kayit): void {
            $kilitli = CanliEgitimOturumu::query()->lockForUpdate()->findOrFail($oturum->id);
            $sonuclar = array_values((array) ($kilitli->sonuclar ?? []));
            if (count(array_filter($sonuclar, fn (array $s) => self::ayniKisi($s, $kayit))) >= self::DENEME_HAKKI) {
                throw \Illuminate\Validation\ValidationException::withMessages(['ad_soyad' => 'Bu sınav için '.self::DENEME_HAKKI.' deneme hakkınız dolmuştur.']);
            }
            $sonuclar[] = $kayit;
            $kilitli->forceFill(['sonuclar' => $sonuclar])->save();
        });

        return redirect()
            ->route('canli-egitim.form', ['token' => $token])
            ->with('canli_egitim_sonuc', $kayit);
    }

    public function sertifika(string $token, string $kod)
    {
        $oturum = CanliEgitimOturumu::query()->with(['firma', 'user'])->where('katilim_token', $token)->firstOrFail();
        $sonuc = collect($oturum->sonuclar ?? [])->firstWhere('kod', $kod);
        abort_unless($sonuc && ! empty($sonuc['gecti']), 404);

        return CanliEgitimYonetici::sertifikaPdf($oturum, $sonuc);
    }
}
