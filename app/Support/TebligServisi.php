<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\Teblig;
use App\Models\TebligEki;
use App\Models\TebligLogu;
use App\Models\User;
use App\Policies\TebligPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * İşveren Tebliğ & Tebellüğ (Hukuki İspat) Yaşam Döngüsü Servisi.
 *
 * - Taslak oluşturma (DRAFT) & private diskte SHA-256'lı kanıt ekleri
 * - Gönderme ve kilitleme (SENT): SHA-256 içerik+ek özeti, eşzamanlı e-posta/SMS bildirimi
 * - Görüntüleme (VIEWED): Gerçek IP (Cloudflare/Proxy) + User-Agent + UTC zaman damgası
 * - Tebellüğ (ACKNOWLEDGED): Onay kutusu + HAYATI_TEHLIKE için 6 haneli tek kullanımlık OTP
 * - İtiraz (DISPUTED) ve İptal/Düzeltme Tebliği (silme yasağı yerine bağlı yeni tebliğ)
 * - Otomatik hatırlatma (HAYATI_TEHLIKE 24 sa, diğerleri 3 gün → REMINDER_SENT)
 */
class TebligServisi
{
    public const IZINLI_UZANTILAR = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'docx', 'xlsx'];

    public const IZINLI_MIMELER = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/zip',
    ];

    /** Çok kiracılı (multi-tenant) IDOR doğrulaması — yetkisiz erişimde AuthorizationException fırlatır. */
    public static function yetkiDogrula(Teblig $teblig, User|IsyeriHesabi $aktor, string $eylem = 'view'): void
    {
        $policy = new TebligPolicy;
        $yetkili = match ($eylem) {
            'send' => $policy->send($aktor, $teblig),
            'acknowledge' => $policy->acknowledge($aktor, $teblig),
            'dispute' => $policy->dispute($aktor, $teblig),
            default => $policy->view($aktor, $teblig),
        };

        if (! $yetkili) {
            throw new AuthorizationException('Bu tebliğ kaydına erişim veya işlem yetkiniz bulunmamaktadır.');
        }
    }

    /** @param array<string, mixed> $veri */
    public static function taslakOlustur(Firma $firma, User $gonderen, array $veri, ?Request $request = null): Teblig
    {
        if (! (new TebligPolicy)->uzmanFirmaYetkiliMi($gonderen, (int) $firma->id)) {
            throw new AuthorizationException('Bu firma adına tebliğ oluşturma yetkiniz bulunmamaktadır.');
        }

        $hesap = $firma->isyeriHesabi;

        $teblig = Teblig::create([
            'company_id' => $firma->id,
            'sender_user_id' => $gonderen->id,
            'receiver_user_id' => $hesap?->id,
            'receiver_name' => trim((string) ($veri['receiver_name'] ?? '')) ?: ($firma->isveren_ad ?: $firma->isveren_vekili),
            'receiver_email' => trim((string) ($veri['receiver_email'] ?? '')) ?: ($hesap?->eposta ?: $firma->eposta),
            'receiver_phone' => trim((string) ($veri['receiver_phone'] ?? '')) ?: $firma->telefon,
            'category' => array_key_exists((string) ($veri['category'] ?? ''), Teblig::KATEGORILER)
                ? (string) $veri['category']
                : 'GENEL',
            'title' => trim((string) $veri['title']),
            'content' => trim((string) $veri['content']),
            'due_date' => ($veri['due_date'] ?? null) ?: null,
            'parent_teblig_id' => $veri['parent_teblig_id'] ?? null,
            'status' => 'DRAFT',
        ]);

        self::logla($teblig, 'CREATED', $gonderen, [
            'category' => $teblig->category,
            'due_date' => $teblig->due_date?->toDateString(),
        ], $request);

        return $teblig;
    }

    /** Kanıt dosyasını public olmayan (local) diske SHA-256 hash ile kaydeder. */
    public static function ekEkle(Teblig $teblig, UploadedFile $dosya): TebligEki
    {
        if (! $teblig->taslakMi()) {
            throw new LogicException('Gönderilmiş bir tebliğe sonradan ek dosya eklenemez.');
        }

        $uzanti = strtolower($dosya->getClientOriginalExtension());
        $mime = (string) ($dosya->getMimeType() ?: $dosya->getClientMimeType());

        if (! in_array($uzanti, self::IZINLI_UZANTILAR, true) || ! in_array($mime, self::IZINLI_MIMELER, true)) {
            throw new LogicException('Yalnızca PDF, JPG, PNG, WEBP, DOCX veya XLSX dosyaları eklenebilir.');
        }

        if ($dosya->getSize() > 10 * 1024 * 1024) {
            throw new LogicException('Ek dosya boyutu en fazla 10 MB olabilir.');
        }

        $dizin = 'teblig-ekleri/'.$teblig->company_id.'/'.$teblig->id;
        $guvenliAd = Str::uuid()->toString().'.'.$uzanti;
        $yol = $dosya->storeAs($dizin, $guvenliAd, 'local');
        $tamYol = Storage::disk('local')->path($yol);
        $hash = hash_file('sha256', $tamYol);

        return TebligEki::create([
            'teblig_id' => $teblig->id,
            'file_name' => mb_substr($dosya->getClientOriginalName(), 0, 250),
            'file_path' => $yol,
            'file_hash' => $hash,
            'mime_type' => $mime,
            'file_size' => (int) $dosya->getSize(),
            'created_at' => now(),
        ]);
    }

    /** Taslağı gönderir, SHA-256 özetiyle kilitler ve işverene eşzamanlı bildirim iletir. */
    public static function gonder(Teblig $teblig, User $gonderen, ?Request $request = null): Teblig
    {
        self::yetkiDogrula($teblig, $gonderen, 'send');

        if (! $teblig->taslakMi()) {
            throw new LogicException('Bu tebliğ zaten gönderilmiş ve kilitlenmiştir.');
        }

        $simdi = now()->startOfSecond();
        $hash = $teblig->icerikHashHesapla($simdi);

        $teblig->forceFill([
            'sent_at' => $simdi,
            'content_hash' => $hash,
            'status' => 'SENT',
        ])->save();

        self::logla($teblig, 'SENT', $gonderen, [
            'content_hash' => $hash,
            'sent_at_utc' => $simdi->copy()->utc()->toIso8601String(),
            'attachment_count' => $teblig->ekler()->count(),
        ], $request);

        self::bildirimGonder($teblig, $request);

        return $teblig->fresh(['ekler', 'loglar']);
    }

    /** İşveren tebliği açtığında VIEWED olayını gerçek IP ve User-Agent ile kaydeder. */
    public static function goruntule(Teblig $teblig, User|IsyeriHesabi $aktor, ?Request $request = null): Teblig
    {
        self::yetkiDogrula($teblig, $aktor, 'view');

        if ($teblig->taslakMi() || ! $aktor instanceof IsyeriHesabi) {
            return $teblig;
        }

        if ($teblig->status === 'SENT') {
            $teblig->forceFill(['status' => 'VIEWED'])->save();
        }

        self::logla($teblig, 'VIEWED', $aktor, [
            'status_after' => $teblig->status,
            'viewed_at_utc' => now()->utc()->toIso8601String(),
        ], $request);

        return $teblig->fresh();
    }

    /** Yüksek riskli (HAYATI_TEHLIKE) tebliğler için tek kullanımlık 6 haneli doğrulama kodu üretip gönderir. */
    public const OTP_DENEME_SINIRI = 5;

    public const OTP_URETIM_SINIRI = 3;

    private static function otpDenemeAnahtari(Teblig $teblig): string
    {
        return 'teblig-otp-deneme:'.$teblig->id;
    }

    public static function otpGonder(Teblig $teblig, User|IsyeriHesabi $aktor, ?Request $request = null): string
    {
        self::yetkiDogrula($teblig, $aktor, 'view');

        if ($teblig->taslakMi() || in_array($teblig->status, ['ACKNOWLEDGED', 'DISPUTED'], true)) {
            throw new LogicException('Bu tebliğ için doğrulama kodu üretilemez.');
        }

        // [K5 · 10.12.2026] SMS / e-posta bombardımanına karşı: tebliğ başına 15 dakikada en çok 3 kod.
        $uretimAnahtari = 'teblig-otp-uretim:'.$teblig->id;
        if (RateLimiter::tooManyAttempts($uretimAnahtari, self::OTP_URETIM_SINIRI)) {
            $dk = max(1, (int) ceil(RateLimiter::availableIn($uretimAnahtari) / 60));

            throw new LogicException("Çok fazla doğrulama kodu istendi. Lütfen {$dk} dakika sonra tekrar deneyin.");
        }
        RateLimiter::hit($uretimAnahtari, 15 * 60);
        RateLimiter::clear(self::otpDenemeAnahtari($teblig));

        $kod = (string) random_int(100000, 999999);
        $sonGecerlilik = now()->addMinutes(15);

        $teblig->forceFill([
            'otp_code_hash' => Hash::make($kod),
            'otp_expires_at' => $sonGecerlilik,
        ])->save();

        $kanallar = [];
        $eposta = $teblig->receiver_email ?: ($teblig->firma?->isyeriHesabi?->eposta ?: $teblig->firma?->eposta);

        if (filled($eposta)) {
            try {
                Mail::raw(
                    "MEHSE İSG — Hayati Tehlike Tebliğ Onay Kodu\n\n"
                    ."Tebliğ No: {$teblig->teblig_no}\n"
                    ."Başlık: {$teblig->title}\n"
                    ."Tek Kullanımlık Onay Kodunuz (15 dk geçerli): {$kod}\n\n"
                    .'Bu kod yalnızca ilgili tebliği tebellüğ etmek için üretilmiştir.',
                    fn ($m) => $m->to($eposta)->subject("MEHSE İSG Tebliğ Onay Kodu ({$teblig->teblig_no})"),
                );
                $kanallar[] = 'email';
            } catch (Throwable) {
                // E-posta başarısız olsa da SMS / test akışı devam eder.
            }
        }

        if (filled($teblig->receiver_phone) && class_exists(SmsGonderici::class) && method_exists(SmsGonderici::class, 'gonder')) {
            $smsUser = $teblig->gonderen ?? $teblig->firma?->user;
            if ($smsUser instanceof User) {
                try {
                    SmsGonderici::gonder(
                        $smsUser,
                        $teblig->receiver_phone,
                        "MEHSE ISG Teblig ({$teblig->teblig_no}) tek kullanimlik onay kodunuz: {$kod} (15 dk gecerli)",
                    );
                    $kanallar[] = 'sms';
                } catch (Throwable) {
                    // Sessiz düşüş
                }
            }
        }

        self::logla($teblig, 'OTP_SENT', $aktor, [
            'channels' => $kanallar,
            'expires_at_utc' => $sonGecerlilik->toIso8601String(),
        ], $request);

        return $kod;
    }

    /** İşverenin tebliği hukuken tebellüğ etmesini tamamlar (HAYATI_TEHLIKE için OTP zorunlu). */
    public static function tebellugEt(
        Teblig $teblig,
        User|IsyeriHesabi $aktor,
        string $onaylayanAd,
        bool $onayKutusu,
        ?string $otpKodu = null,
        ?Request $request = null,
    ): Teblig {
        self::yetkiDogrula($teblig, $aktor, 'acknowledge');

        if ($teblig->taslakMi()) {
            throw new LogicException('Taslak durumundaki tebliğ onaylanamaz.');
        }

        if ($teblig->status === 'ACKNOWLEDGED') {
            return $teblig;
        }

        if (! $onayKutusu) {
            throw new LogicException('"Okudum, tebellüğ ettim ve yasal sorumlulukları anladım" kutucuğunu işaretlemelisiniz.');
        }

        $ad = trim($onaylayanAd);
        if (mb_strlen($ad) < 3) {
            throw new LogicException('Tebellüğ eden yetkili Ad Soyad bilgisi zorunludur.');
        }

        $otpDogrulandi = false;
        if ($teblig->hayatiTehlikeMi()) {
            $girilen = preg_replace('/\D/', '', (string) $otpKodu);
            if ($girilen === '' || blank($teblig->otp_code_hash) || ! $teblig->otp_expires_at || $teblig->otp_expires_at->isPast()) {
                throw new LogicException('Hayati tehlike tebliğleri için geçerli 6 haneli doğrulama kodu (OTP) zorunludur.');
            }
            // [K5 · 10.12.2026] Kaba kuvvete karşı: 5 yanlış denemede kod iptal edilir, yeni kod istenmelidir.
            $denemeAnahtari = self::otpDenemeAnahtari($teblig);
            if (! Hash::check($girilen, (string) $teblig->otp_code_hash)) {
                RateLimiter::hit($denemeAnahtari, 15 * 60);
                $kalan = self::OTP_DENEME_SINIRI - RateLimiter::attempts($denemeAnahtari);
                self::logla($teblig, 'OTP_FAILED', $aktor, ['remaining_attempts' => max(0, $kalan)], $request);

                if ($kalan <= 0) {
                    $teblig->forceFill(['otp_code_hash' => null, 'otp_expires_at' => null])->save();
                    RateLimiter::clear($denemeAnahtari);

                    throw new LogicException('Doğrulama kodu 5 kez hatalı girildiği için iptal edildi. Lütfen yeni kod isteyin.');
                }

                throw new LogicException("Girilen doğrulama kodu (OTP) hatalıdır. Kalan deneme hakkı: {$kalan}.");
            }
            RateLimiter::clear($denemeAnahtari);
            $otpDogrulandi = true;
        }

        $simdi = now()->startOfSecond();
        $teblig->forceFill([
            'status' => 'ACKNOWLEDGED',
            'acknowledged_at' => $simdi,
            'acknowledged_by_name' => $ad,
            'otp_code_hash' => null,
            'otp_expires_at' => null,
        ])->save();

        self::logla($teblig, 'ACKNOWLEDGED', $aktor, [
            'otp_verified' => $otpDogrulandi,
            'acknowledged_by_name' => $ad,
            'acknowledged_at_utc' => $simdi->copy()->utc()->toIso8601String(),
            'content_hash' => $teblig->content_hash,
            'declaration' => 'Okudum, tebellüğ ettim ve yasal sorumlulukları anladım.',
        ], $request);

        // İşveren onayladığı anda A4 "Tebliğ ve Tebellüğ Belgesi" PDF'ini otomatik üretip sunucuda sakla.
        try {
            $arsiv = TebligBelgesiUretici::uretVeSakla($teblig->fresh(['firma.igu', 'firma.isyeriHekimi', 'firma.isyeriHesabi', 'gonderen', 'ekler', 'loglar']));
            self::logla($teblig, 'PDF_ARCHIVED', null, [
                'pdf_path' => $arsiv['path'],
                'pdf_sha256' => $arsiv['sha256'],
                'file_size' => $arsiv['size'],
            ], $request);
        } catch (Throwable) {
            // PDF üretim hatası tebellüğ işlemini geri almaz; ilk indirmede yeniden üretilir.
        }

        return $teblig->fresh(['ekler', 'loglar']);
    }

    /** İşverenin itiraz / şerh kaydını düşer (orijinal tebliğ içeriği değişmez). */
    public static function itirazEt(
        Teblig $teblig,
        User|IsyeriHesabi $aktor,
        string $onaylayanAd,
        string $gerekce,
        ?Request $request = null,
    ): Teblig {
        self::yetkiDogrula($teblig, $aktor, 'dispute');

        if ($teblig->taslakMi()) {
            throw new LogicException('Taslak tebliğe itiraz edilemez.');
        }

        if ($teblig->status === 'ACKNOWLEDGED') {
            throw new LogicException('Tebellüğ edilmiş (onaylanmış) bir tebliğe sonradan itiraz edilemez.');
        }

        $metin = trim($gerekce);
        if (mb_strlen($metin) < 10) {
            throw new LogicException('İtiraz / şerh gerekçesi en az 10 karakter olmalıdır.');
        }

        $teblig->forceFill([
            'status' => 'DISPUTED',
            'dispute_reason' => $metin,
            'acknowledged_by_name' => trim($onaylayanAd) ?: $teblig->acknowledged_by_name,
        ])->save();

        self::logla($teblig, 'DISPUTED', $aktor, [
            'actor_name' => trim($onaylayanAd),
            'dispute_reason' => $metin,
        ], $request);

        // Gönderen İSG Uzmanı / İşyeri Hekimine itiraz bildirimi (DB + e-posta)
        $gonderen = $teblig->gonderen;
        if ($gonderen instanceof User) {
            $firmaAd = $teblig->firma?->unvan ?: 'İşyeri';
            try {
                \Filament\Notifications\Notification::make()
                    ->warning()
                    ->title("Tebliğe İtiraz / Şerh Girildi ({$teblig->teblig_no})")
                    ->body("{$firmaAd} — {$teblig->title} · Gerekçe: ".Str::limit($metin, 160))
                    ->sendToDatabase($gonderen);
            } catch (Throwable) {
                // Sessiz devam
            }

            if (filled($gonderen->email)) {
                try {
                    Mail::raw(
                        "MEHSE İSG — İşveren Tebliğ İtiraz / Şerh Bildirimi\n\n"
                        ."Tebliğ No: {$teblig->teblig_no}\n"
                        ."Firma: {$firmaAd}\n"
                        ."Başlık: {$teblig->title}\n"
                        .'İtiraz Eden: '.(trim($onaylayanAd) ?: 'İşveren')."\n"
                        ."Gerekçe: {$metin}\n",
                        fn ($m) => $m->to($gonderen->email)->subject("Tebliğ İtiraz Bildirimi ({$teblig->teblig_no}) — {$firmaAd}"),
                    );
                } catch (Throwable) {
                    // Mail hatası itiraz kaydını geri almaz
                }
            }
        }

        return $teblig->fresh(['ekler', 'loglar']);
    }

    /**
     * Silme yasağı gereği hatalı tebliğ silinmez; yerine bağlı "İptal / Düzeltme Tebliği" yayınlanır.
     */
    public static function iptalDuzeltmeYayinla(
        Teblig $orijinal,
        User $gonderen,
        string $yeniBaslik,
        string $yeniIcerik,
        ?Request $request = null,
    ): Teblig {
        self::yetkiDogrula($orijinal, $gonderen, 'send');

        if ($orijinal->taslakMi()) {
            throw new LogicException('Taslak tebliğ doğrudan düzenlenebilir veya silinebilir.');
        }

        $yeni = self::taslakOlustur($orijinal->firma, $gonderen, [
            'category' => $orijinal->category,
            'title' => $yeniBaslik,
            'content' => "[{$orijinal->teblig_no} nolu tebliğe ilişkin İptal / Düzeltme Tebliğidir]\n\n".$yeniIcerik,
            'due_date' => $orijinal->due_date?->toDateString(),
            'receiver_name' => $orijinal->receiver_name,
            'receiver_email' => $orijinal->receiver_email,
            'receiver_phone' => $orijinal->receiver_phone,
            'parent_teblig_id' => $orijinal->id,
        ], $request);

        $yeni = self::gonder($yeni, $gonderen, $request);

        self::logla($orijinal, 'CANCELLED', $gonderen, [
            'superseded_by_teblig_id' => $yeni->id,
            'superseded_by_teblig_no' => $yeni->teblig_no,
        ], $request);

        return $yeni;
    }

    /**
     * Cevapsız (SENT / VIEWED) tebliğlere 3 kanallı (Sistem içi + E-posta + WhatsApp Cloud API)
     * acil onay hatırlatması gönderir ve hukuki ispat için teblig_loglari'na REMINDER_SENT işler:
     *  - HAYATI_TEHLIKE: gönderimden (veya son hatırlatmadan) 24 saat geçtiyse
     *  - Diğer kategoriler: gönderimden (veya son hatırlatmadan) 72 saat geçtiyse
     */
    public static function hatirlatmalariCalistir(): int
    {
        $simdi = now();
        $adaylar = Teblig::query()
            ->with(['firma.isyeriHesaplari' => fn ($q) => $q->where('aktif', true)])
            ->whereIn('status', ['SENT', 'VIEWED'])
            ->whereNotNull('sent_at')
            ->get()
            ->filter(function (Teblig $t) use ($simdi): bool {
                $sonTemas = $t->reminder_sent_at ?? $t->sent_at;
                $esik = $t->hayatiTehlikeMi()
                    ? $simdi->copy()->subHours(24)
                    : $simdi->copy()->subHours(72);

                return $sonTemas->lessThanOrEqualTo($esik);
            });

        $adet = 0;

        foreach ($adaylar as $teblig) {
            $kanallar = [];
            $esikEtiketi = $teblig->hayatiTehlikeMi() ? '24 saat' : '72 saat';
            $bildirim = new \App\Notifications\CevapsizTebligHatirlatmaBildirimi($teblig, $esikEtiketi);

            $aktifHesaplar = $teblig->firma?->isyeriHesaplari?->where('aktif', true) ?? collect();
            $eposta = $teblig->receiver_email ?: ($aktifHesaplar->first()?->eposta ?: $teblig->firma?->eposta);
            $telefon = $teblig->receiver_phone ?: ($aktifHesaplar->first()?->telefon ?: $teblig->firma?->telefon);

            if ($aktifHesaplar->isNotEmpty()) {
                foreach ($aktifHesaplar as $hesap) {
                    try {
                        $via = $bildirim->via($hesap);
                        if ($via === []) {
                            continue;
                        }
                        $hesap->notify($bildirim);
                        foreach ($via as $k) {
                            $kanallar[$k === \App\Notifications\Channels\WhatsAppCloudChannel::class ? 'whatsapp' : $k] = true;
                        }
                    } catch (Throwable) {
                        // Log kaydı yine de alınır
                    }
                }
            } elseif (filled($eposta) || filled($telefon)) {
                try {
                    $anon = \Illuminate\Support\Facades\Notification::route('mail', $eposta ?: null);
                    if (filled($telefon)) {
                        $anon->route('whatsApp', $telefon);
                    }
                    $via = $bildirim->via($anon);
                    if ($via !== []) {
                        $anon->notify($bildirim);
                        foreach ($via as $k) {
                            $kanallar[$k === \App\Notifications\Channels\WhatsAppCloudChannel::class ? 'whatsapp' : $k] = true;
                        }
                    }
                } catch (Throwable) {
                    // Log kaydı yine de alınır
                }
            }

            $teblig->forceFill(['reminder_sent_at' => $simdi])->save();

            self::logla($teblig, 'REMINDER_SENT', null, [
                'channels' => array_keys($kanallar),
                'threshold' => $teblig->hayatiTehlikeMi() ? '24_hours' : '72_hours',
                'receiver_email' => $eposta,
                'receiver_phone' => $telefon,
                'sent_at_utc' => $simdi->copy()->utc()->toIso8601String(),
            ]);

            $adet++;
        }

        return $adet;
    }

    /** Değiştirilemez ispat günlüğüne (teblig_loglari) yalnızca INSERT yapar. */
    public static function logla(
        Teblig $teblig,
        string $olay,
        User|IsyeriHesabi|null $aktor = null,
        array $metadata = [],
        ?Request $request = null,
    ): TebligLogu {
        $req = $request ?? (app()->runningInConsole() ? null : request());

        [$actorType, $actorId, $actorName] = match (true) {
            $aktor instanceof User => ['uzman', $aktor->id, $aktor->name],
            $aktor instanceof IsyeriHesabi => ['isyeri', $aktor->id, $aktor->ad_soyad ?: ($aktor->firma?->isveren_ad ?: $aktor->eposta)],
            default => ['sistem', null, 'MEHSE Otomatik Sistem'],
        };

        return TebligLogu::create([
            'teblig_id' => $teblig->id,
            'actor_user_id' => $actorId,
            'actor_type' => $actorType,
            'actor_name' => $actorName,
            'event_type' => $olay,
            'ip_address' => $req ? GercekIp::al($req) : null,
            'user_agent' => $req ? mb_substr((string) $req->userAgent(), 0, 500) : 'CLI / Scheduler',
            'metadata' => $metadata ?: null,
            'created_at' => now(),
        ]);
    }

    private static function bildirimGonder(Teblig $teblig, ?Request $request = null): void
    {
        $eposta = $teblig->receiver_email ?: ($teblig->firma?->isyeriHesabi?->eposta ?: $teblig->firma?->eposta);
        $onayLink = url('/isyeri/tebligler?teblig='.$teblig->id);

        if (filled($eposta)) {
            try {
                Mail::raw(
                    "MEHSE İSG — Yeni Resmî İşveren Tebliği\n\n"
                    ."Tebliğ No: {$teblig->teblig_no}\n"
                    ."Firma: {$teblig->firma?->unvan}\n"
                    ."Kategori: {$teblig->kategoriEtiketi()}\n"
                    ."Başlık: {$teblig->title}\n"
                    .'Gönderim Zamanı: '.Teblig::trTarihSaat($teblig->sent_at)."\n"
                    ."İçerik SHA-256 Özeti: {$teblig->content_hash}\n\n"
                    ."Tebliği görüntülemek ve tebellüğ etmek için:\n{$onayLink}\n",
                    fn ($m) => $m->to($eposta)->subject("Resmî İSG Tebliği: {$teblig->title} ({$teblig->teblig_no})"),
                );

                self::logla($teblig, 'EMAIL_DELIVERED', null, [
                    'to' => $eposta,
                    'approval_url' => $onayLink,
                ], $request);
            } catch (Throwable $e) {
                self::logla($teblig, 'EMAIL_FAILED', null, [
                    'to' => $eposta,
                    'delivered' => false,
                    'error' => mb_substr($e->getMessage(), 0, 200),
                ], $request);
            }
        }

        $aktifHesaplar = $teblig->firma?->isyeriHesaplari()->where('aktif', true)->get() ?? collect();
        $bildirim = new \App\Notifications\YeniIsgTebligiBildirimi($teblig);

        // 1) Sistem içi (database) bildirim — aktif işveren hesaplarına
        foreach ($aktifHesaplar as $hesap) {
            try {
                $hesap->notifications()->create([
                    'id' => Str::uuid()->toString(),
                    'type' => \App\Notifications\YeniIsgTebligiBildirimi::class,
                    'data' => $bildirim->toDatabase($hesap),
                ]);
            } catch (Throwable) {
                // DB bildirim hatası gönderimi kesmez
            }
        }

        // 2) WhatsApp Cloud API bildirimi (yapılandırılmış ve telefon varsa)
        $waTelefon = $teblig->receiver_phone ?: ($aktifHesaplar->first()?->telefon ?: $teblig->firma?->telefon);
        if (filled($waTelefon) && class_exists(WhatsAppCloudServisi::class)) {
            try {
                $waVeri = $bildirim->toWhatsApp($aktifHesaplar->first() ?? new \Illuminate\Notifications\AnonymousNotifiable);
                $waSonuc = WhatsAppCloudServisi::gonder(
                    (string) $waTelefon,
                    (string) ($waVeri['message'] ?? ''),
                    (array) ($waVeri['template_params'] ?? []),
                    array_key_exists('template_name', $waVeri) ? (string) $waVeri['template_name'] : null,
                );
                if ($waSonuc['ok'] ?? false) {
                    self::logla($teblig, 'WHATSAPP_SENT', null, [
                        'to' => $waTelefon,
                        'message_id' => $waSonuc['message_id'] ?? null,
                    ], $request);
                }
            } catch (Throwable) {
                // WhatsApp yapılandırılmamışsa veya erişilemezse sessiz geç
            }
        }

        // 3) SMS bildirimi (varsa)
        if (filled($teblig->receiver_phone) && class_exists(SmsGonderici::class) && method_exists(SmsGonderici::class, 'gonder')) {
            $smsUser = $teblig->gonderen ?? $teblig->firma?->user;
            if ($smsUser instanceof User) {
                try {
                    $smsSonuc = SmsGonderici::gonder(
                        $smsUser,
                        $teblig->receiver_phone,
                        "MEHSE ISG Resmi Teblig ({$teblig->teblig_no}): ".mb_substr($teblig->title, 0, 70)." Onay: {$onayLink}",
                    );
                    self::logla($teblig, 'SMS_SENT', null, [
                        'to' => $teblig->receiver_phone,
                        'result' => is_array($smsSonuc) ? $smsSonuc : ['ok' => (bool) $smsSonuc],
                    ], $request);
                } catch (Throwable) {
                    // SMS sağlayıcısı kapalıysa sessiz geç
                }
            }
        }
    }
}
