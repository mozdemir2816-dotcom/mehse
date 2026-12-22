<?php

namespace App\Support;

use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\RamakKalaBildirimi;
use App\Models\SahaBulgusu;
use App\Models\Teblig;
use App\Models\TebligEki;
use App\Models\User;
use App\Notifications\YeniIsgTebligiBildirimi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * QR Ramak Kala / Tehlikeli Durum Bildirimini tek tıkla resmi DÖF kaydına dönüştüren servis.
 *
 * - Yalnızca ilgili firmanın yetkili İSG uzmanı (User) çağırabilir (işveren veya atanmamış uzman → 403).
 * - DB::transaction + lockForUpdate ile mükerrer DÖF açılmasını kesin olarak engeller.
 * - Orijinal bildirimin fotoğrafını dokunmadan korur; DÖF için dof-foto/ klasörüne bağımsız kopya çıkarır.
 * - Onay kutusu işaretliyse (varsayılan: true) AYNI DB::transaction içinde değiştirilemez (SENT + SHA-256)
 *   işveren tebliği, teblig_ekleri (SHA-256) ve teblig_loglari (CREATED + SENT, gerçek IP, source_dof_id) oluşturur.
 * - Herhangi bir adımda hata olursa tüm işlem geri alınır (rollback) ve oluşturulan dosya kopyaları temizlenir.
 * - İşverene 3 kanallı (DB + E-posta + WhatsApp Cloud API) bildirim yalnızca DB::afterCommit ile COMMIT sonrası gönderilir.
 */
class RamakKalaDofDonusturucu
{
    public static function uzmanYetkiliMi(?User $uzman, int $companyId): bool
    {
        if (! $uzman instanceof User || ! $uzman->aktif || $uzman->hekimMi()) {
            return false;
        }

        if ($uzman->sahipMi()) {
            return true;
        }

        return DB::table('firmalar')
            ->where('id', $companyId)
            ->where('user_id', $uzman->id)
            ->exists()
            || DB::table('kullanici_firmalar')
                ->where('user_id', $uzman->id)
                ->where('firma_id', $companyId)
                ->exists();
    }

    /**
     * @param  array{termin: string, oncelik: string, sorumlu: string, teblig_olustur?: bool}  $veri
     */
    public static function donustur(
        RamakKalaBildirimi $bildirim,
        ?User $uzman,
        array $veri,
        ?Request $request = null,
    ): DofRaporu {
        if (! self::uzmanYetkiliMi($uzman, (int) $bildirim->company_id)) {
            throw new AuthorizationException('Bu bildirimi resmi DÖF kaydına dönüştürme yetkiniz bulunmamaktadır.');
        }

        $oncelik = in_array($veri['oncelik'] ?? '', ['dusuk', 'orta', 'yuksek', 'kritik'], true)
            ? (string) $veri['oncelik']
            : 'yuksek';
        $sorumlu = trim((string) ($veri['sorumlu'] ?? '')) ?: DofRaporu::VARSAYILAN_SORUMLU;
        $termin = trim((string) ($veri['termin'] ?? '')) ?: now()->addDays(7)->toDateString();
        $tebligOlustur = array_key_exists('teblig_olustur', $veri) ? (bool) $veri['teblig_olustur'] : true;

        $kopyalananPublicFoto = null;
        $kopyalananTebligEki = null;

        try {
            return DB::transaction(function () use (
                $bildirim,
                $uzman,
                $oncelik,
                $sorumlu,
                $termin,
                $tebligOlustur,
                $request,
                &$kopyalananPublicFoto,
                &$kopyalananTebligEki,
            ): DofRaporu {
                /** @var RamakKalaBildirimi $kayit */
                $kayit = RamakKalaBildirimi::query()
                    ->lockForUpdate()
                    ->with(['firma.igu', 'firma.isyeriHesabi'])
                    ->findOrFail($bildirim->id);

                if ($kayit->donusturulduMu() || DofRaporu::query()->where('source_near_miss_id', $kayit->id)->exists()) {
                    throw new LogicException('Bu bildirim daha önce resmi DÖF kaydına dönüştürülmüştür; mükerrer kayıt açılamaz.');
                }

                // Fotoğraf Bağımsızlığı: Orijinal QR fotoğrafını koru, DÖF klasörüne bağımsız kopya çıkar.
                $dofFotoYolu = self::fotografiDofaKopyala($kayit);
                $kopyalananPublicFoto = $dofFotoYolu;

                $firma = $kayit->firma;
                $alanBolge = trim($kayit->bolum.($kayit->konum ? ' — '.$kayit->konum : ''));
                $tespitBaslik = "[{$kayit->takip_no} · {$kayit->turEtiketi()}] {$kayit->aciklama}";
                $aksiyonMetni = 'Tespit edilen uygunsuzluk / ramak kala olayı için kök neden analizi yapılarak kalıcı düzeltici ve önleyici faaliyet uygulanmalıdır.';

                // Çift taraflı işveren kanıt/onay akışıyla bütünleşme:
                // Bağlı SahaBulgusu varsa modal termin/öncelik/sorumlu ile güncelle, yoksa oluştur.
                $bulgu = $kayit->saha_bulgusu_id
                    ? SahaBulgusu::query()->where('firma_id', $kayit->company_id)->find($kayit->saha_bulgusu_id)
                    : null;

                if ($bulgu && ! $bulgu->kapaliMi()) {
                    $bulgu->update([
                        'bolum' => $bulgu->bolum ?: $kayit->bolum,
                        'aksiyon' => $bulgu->aksiyon ?: $aksiyonMetni,
                        'oncelik' => $oncelik,
                        'sorumlu' => $sorumlu,
                        'termin' => $termin,
                    ]);
                } elseif (! $bulgu && Schema::hasTable('saha_bulgulari')) {
                    $bulgu = SahaBulgusu::create([
                        'firma_id' => $kayit->company_id,
                        'bolum' => $kayit->bolum,
                        'gozlem_konumu' => $kayit->konum,
                        'uygunsuzluk' => $tespitBaslik,
                        'aksiyon' => $aksiyonMetni,
                        'oncelik' => $oncelik,
                        'sorumlu' => $sorumlu,
                        'termin' => $termin,
                        'durum' => 'acik',
                        'kaynak' => 'qr_ramak_kala',
                        'kaydeden' => $uzman->name,
                        'fotograflar' => $dofFotoYolu ? [$dofFotoYolu] : [],
                    ]);
                }

                $dof = DofRaporu::create([
                    'firma_id' => $kayit->company_id,
                    'source_near_miss_id' => $kayit->id,
                    'status' => 'OPEN',
                    'created_by' => $uzman->id,
                    'alan_bolge' => $alanBolge ?: DofRaporu::VARSAYILAN_ALAN,
                    'rapor_tarihi' => now()->toDateString(),
                    'gozetim_yapan' => $uzman->name ?: $firma?->igu?->ad_soyad,
                    'gozetim_yapan_sertifika_no' => $uzman->sertifika_no ?: $firma?->igu?->sertifika_no,
                    'gozetim_yapan_kase' => $uzman->kase_gorseli ?: $firma?->igu?->kase_gorseli,
                    'sorumlu_kisi' => $sorumlu,
                    'isveren_vekili_adi' => $firma?->isveren_vekili ?: $firma?->isveren_ad,
                    'maddeler' => [[
                        'tespit' => $tespitBaslik,
                        'oncelik' => $oncelik,
                        'oneri' => $aksiyonMetni,
                        'sorumlu' => $sorumlu,
                        'termin' => $termin,
                        'durum' => 'acik',
                        'foto_yolu' => $dofFotoYolu,
                        'source_near_miss_id' => $kayit->id,
                        ...($bulgu ? ['bulgu_id' => $bulgu->id] : []),
                    ]],
                ]);

                $kayit->forceFill([
                    'status' => RamakKalaBildirimi::STATUS_CONVERTED_TO_DOF,
                    'dof_id' => $dof->id,
                    'saha_bulgusu_id' => $bulgu?->id ?? $kayit->saha_bulgusu_id,
                    'converted_at' => now(),
                    'converted_by' => $uzman->id,
                ])->save();

                $olusturulanTeblig = null;
                if ($tebligOlustur && $firma instanceof Firma && Schema::hasTable('tebligler')) {
                    [$olusturulanTeblig, $kopyalananTebligEki] = self::otomatikTebligOlustur(
                        firma: $firma,
                        uzman: $uzman,
                        kayit: $kayit,
                        dof: $dof,
                        alanBolge: $alanBolge ?: DofRaporu::VARSAYILAN_ALAN,
                        oncelik: $oncelik,
                        termin: $termin,
                        sorumlu: $sorumlu,
                        dofFotoYolu: $dofFotoYolu,
                        request: $request,
                    );

                    // 4. 3 Kanallı Bildirim (DB + E-posta + WhatsApp Cloud API):
                    // Yalnızca transaction COMMIT olduktan sonra tetiklenir (rollback olursa hiç çalışmaz).
                    $tebligId = $olusturulanTeblig->id;
                    DB::afterCommit(static function () use ($tebligId): void {
                        self::isvereneTebligBildir($tebligId);
                    });
                }

                DenetimKaydedici::kaydet(
                    'QR Ramak Kala → DÖF',
                    'olusturdu',
                    "{$kayit->takip_no} bildirimi resmi DÖF'e dönüştürüldü ({$dof->belge_no})"
                        .($olusturulanTeblig ? " · Otomatik Tebliğ: {$olusturulanTeblig->teblig_no}" : ''),
                    $kayit->company_id,
                    DofRaporu::class,
                    $dof->id,
                );

                return $dof->fresh(['firma', 'sourceNearMiss', 'teblig']);
            });
        } catch (Throwable $e) {
            // Rollback sonrası sahipsiz kopya dosya kalmasın
            if (filled($kopyalananPublicFoto) && Storage::disk('public')->exists($kopyalananPublicFoto)) {
                Storage::disk('public')->delete($kopyalananPublicFoto);
            }
            if (filled($kopyalananTebligEki) && Storage::disk('local')->exists($kopyalananTebligEki)) {
                Storage::disk('local')->delete($kopyalananTebligEki);
            }

            throw $e;
        }
    }

    /**
     * DÖF dönüşümü içinde aynı DB::transaction kapsamında kilitli (SENT + SHA-256) işveren tebliği,
     * özel depolamada SHA-256'lı fotoğraf eki ve CREATED/SENT ispat loglarını oluşturur.
     *
     * @return array{0: Teblig, 1: ?string}
     */
    private static function otomatikTebligOlustur(
        Firma $firma,
        User $uzman,
        RamakKalaBildirimi $kayit,
        DofRaporu $dof,
        string $alanBolge,
        string $oncelik,
        string $termin,
        string $sorumlu,
        ?string $dofFotoYolu,
        ?Request $request,
    ): array {
        $hesap = $firma->isyeriHesabi ?: IsyeriHesabi::firmaIcin($firma);

        // Risk seviyesi Yüksek/Hayati (yuksek / kritik) → HAYATI_TEHLIKE, diğerleri → DOF_EKSIKLIK
        $kategori = in_array($oncelik, ['yuksek', 'kritik'], true)
            ? 'HAYATI_TEHLIKE'
            : 'DOF_EKSIKLIK';

        $riskEtiketi = DofRaporu::oncelikEtiketi($oncelik);
        $terminTr = Carbon::parse($termin)->format('d.m.Y');
        $baslik = Str::limit("DÖF Bildirimi (#{$dof->belge_no}) - {$alanBolge}", 250, '');

        $icerik = implode("\n", [
            "6331 SAYILI İŞ SAĞLIĞI VE GÜVENLİĞİ KANUNU KAPSAMINDA RESMİ DÖF TEBLİĞİ",
            '',
            "DÖF Belge No: {$dof->belge_no}",
            "Kaynak Saha Bildirimi: {$kayit->takip_no} ({$kayit->turEtiketi()})",
            "Bölüm / Lokasyon: {$alanBolge}",
            "Risk / Öncelik Seviyesi: {$riskEtiketi}",
            "Verilen Termin Tarihi: {$terminTr}",
            "Sorumlu Kişi / Birim: {$sorumlu}",
            '',
            'Tespit Edilen Uygunsuzluk / Tehlike:',
            trim((string) $kayit->aciklama),
            '',
            'Yasal Bildirim ve Sorumluluk:',
            '6331 sayılı İş Sağlığı ve Güvenliği Kanunu\'nun 4. maddesi (İşverenin genel yükümlülüğü) ve 10. maddesi (Risk değerlendirmesi, kontrol, ölçüm ve araştırma) uyarınca, yukarıda belirtilen uygunsuzluk / tehlikenin en geç '.$terminTr.' tarihine kadar giderilmesi, gerekli teknik ve idari önlemlerin ivedilikle alınması ve kapanış kanıtlarının kayıt altına alınması hususunu bilginize ve gereğine resmi olarak tebliğ ederim.',
        ]);

        $tebligVerisi = [
            'company_id' => $firma->id,
            'sender_user_id' => $uzman->id,
            'receiver_user_id' => $hesap->id,
            'receiver_name' => $firma->isveren_ad ?: $firma->isveren_vekili,
            'receiver_email' => $firma->eposta ?: $hesap->eposta,
            'receiver_phone' => $firma->telefon,
            'category' => $kategori,
            'title' => $baslik,
            'content' => $icerik,
            'due_date' => $termin,
            'status' => 'DRAFT',
        ];

        if (Schema::hasColumn('tebligler', 'source_dof_id')) {
            $tebligVerisi['source_dof_id'] = $dof->id;
        }

        $teblig = Teblig::create($tebligVerisi);

        // CREATED logu — gerçek IP (CF-Connecting-IP / X-Forwarded-For) + source_dof_id metadata
        TebligServisi::logla($teblig, 'CREATED', $uzman, [
            'source_dof_id' => $dof->id,
            'source_near_miss_id' => $kayit->id,
            'dof_belge_no' => $dof->belge_no,
            'category' => $teblig->category,
            'due_date' => $termin,
        ], $request);

        // Saha fotoğrafını public olmayan (local) teblig_ekleri deposuna kopyala ve SHA-256 özetini kaydet
        $ekYolu = null;
        if (filled($dofFotoYolu) && Storage::disk('public')->exists($dofFotoYolu)) {
            $ek = self::fotografiTebligEkineKopyala($teblig, $dofFotoYolu);
            $ekYolu = $ek?->file_path;
        }

        // SHA-256 (başlık + içerik + sent_at UTC + ek file_hash) hesapla ve kaydı SENT durumunda kilitle
        // Not: TebligServisi::gonder() ile birebir aynı şekilde uygulama saat diliminde kaydedilip
        // icerikHashHesapla() içinde ->utc() ile kanonikleştirilir (Eloquent datetime cast tutarlılığı).
        $simdi = now()->startOfSecond();
        $contentHash = $teblig->icerikHashHesapla($simdi);

        $teblig->forceFill([
            'status' => 'SENT',
            'sent_at' => $simdi,
            'content_hash' => $contentHash,
        ])->save();

        // SENT logu — gerçek IP + source_dof_id metadata
        TebligServisi::logla($teblig, 'SENT', $uzman, [
            'source_dof_id' => $dof->id,
            'source_near_miss_id' => $kayit->id,
            'dof_belge_no' => $dof->belge_no,
            'content_hash' => $contentHash,
            'sent_at_utc' => $simdi->copy()->utc()->toIso8601String(),
            'attachment_count' => $ekYolu ? 1 : 0,
        ], $request);

        return [$teblig, $ekYolu];
    }

    /** DÖF fotoğrafını private (local) diske kopyalar ve SHA-256 file_hash ile teblig_ekleri kaydını oluşturur. */
    private static function fotografiTebligEkineKopyala(Teblig $teblig, string $dofFotoYolu): ?TebligEki
    {
        $publicDisk = Storage::disk('public');
        $icerik = $publicDisk->get($dofFotoYolu);
        if (! is_string($icerik) || $icerik === '') {
            return null;
        }

        $uzanti = strtolower(pathinfo($dofFotoYolu, PATHINFO_EXTENSION)) ?: 'jpg';
        if (! in_array($uzanti, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $uzanti = 'jpg';
        }

        $mime = match ($uzanti) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        $hedef = 'teblig-ekleri/'.$teblig->company_id.'/'.$teblig->id.'/'.Str::uuid()->toString().'.'.$uzanti;
        Storage::disk('local')->put($hedef, $icerik);

        return TebligEki::create([
            'teblig_id' => $teblig->id,
            'file_name' => basename($dofFotoYolu),
            'file_path' => $hedef,
            'file_hash' => hash('sha256', $icerik),
            'mime_type' => $mime,
            'file_size' => strlen($icerik),
            'created_at' => now(),
        ]);
    }

    /**
     * Transaction kesinleştikten (afterCommit) sonra işverene eşzamanlı olarak
     * sistem içi (database), e-posta (mail) ve WhatsApp Cloud API bildirimi gönderir.
     */
    private static function isvereneTebligBildir(int $tebligId): void
    {
        try {
            $teblig = Teblig::query()
                ->with(['firma.isyeriHesabi'])
                ->find($tebligId);

            if (! $teblig || ! $teblig->firma) {
                return;
            }

            $hesap = $teblig->firma->isyeriHesabi ?: IsyeriHesabi::firmaIcin($teblig->firma);
            $hesap->setRelation('firma', $teblig->firma);

            $hesap->notify(new YeniIsgTebligiBildirimi($teblig));
        } catch (Throwable $e) {
            Log::warning('Otomatik DÖF tebliğ bildirimi gönderilemedi: '.$e->getMessage(), [
                'teblig_id' => $tebligId,
            ]);
        }
    }

    /** Orijinal QR fotoğrafını dokunmadan dof-foto/ klasörüne bağımsız olarak kopyalar. */
    private static function fotografiDofaKopyala(RamakKalaBildirimi $kayit): ?string
    {
        if (blank($kayit->foto_yolu)) {
            return null;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($kayit->foto_yolu)) {
            return null;
        }

        $uzanti = strtolower(pathinfo($kayit->foto_yolu, PATHINFO_EXTENSION)) ?: 'jpg';
        if (! in_array($uzanti, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $uzanti = 'jpg';
        }

        $hedef = 'dof-foto/rk-'.$kayit->id.'-'.Str::uuid()->toString().'.'.$uzanti;

        return $disk->copy($kayit->foto_yolu, $hedef) ? $hedef : null;
    }
}
