<?php

namespace App\Models;

use App\Support\KaldirmaPlaniHesaplayici;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Tek vinçli Kaldırma Planı (Lifting Plan) — İş Ekipmanları Yön. Ek-III Md. 2.2.
 *
 * Doluluk oranı > %100 olduğunda durum 'onaylandi' olarak kaydedilemez.
 */
class KaldirmaPlani extends Model
{
    protected $table = 'kaldirma_planlari';

    protected $guarded = ['id'];

    protected $casts = [
        'plan_tarihi' => 'date',
        'vinc_vize_tarihi' => 'date',
        'yuk_agirligi_kg' => 'float',
        'dara_agirligi_kg' => 'float',
        'toplam_yuk_kg' => 'float',
        'vinc_kapasitesi_kg' => 'float',
        'calisma_yaricapi_m' => 'float',
        'bom_uzunlugu_m' => 'float',
        'kaldirma_yuksekligi_m' => 'float',
        'bom_acisi_derece' => 'float',
        'doluluk_orani' => 'float',
        'sapan_bilgisi' => 'array',
        'kontrol_listesi' => 'array',
        'imzalar' => 'array',
    ];

    public const DURUMLAR = [
        'taslak' => 'Taslak',
        'onay_bekliyor' => 'Onay Bekliyor',
        'onaylandi' => 'Onaylandı',
        'tamamlandi' => 'Tamamlandı',
        'iptal' => 'İptal',
    ];

    public const VINC_TIPLERI = [
        'mobil' => 'Mobil Vinç',
        'kule' => 'Kule Vinç',
        'koprulu_tavan' => 'Köprülü / Tavan Vinci',
        'hiyap' => 'Hiyap (Araç Üstü Vinç)',
        'teleskopik' => 'Teleskopik Yükleyici (Manitou)',
    ];

    public const SAPAN_TIPLERI = [
        'polyester_bez' => 'Polyester Bez Sapan (EN 1492)',
        'celik_halat' => 'Çelik Halat Sapan (EN 13414)',
        'zincir' => 'Alaşım Zincir Sapan (EN 818)',
        'travers' => 'Kaldırma Traversi / Kirişi',
    ];

    /** Saha ön kontrol maddeleri — her biri 'uygun' | 'uygun_degil' | 'muaf'. */
    public const KONTROL_MADDELERI = [
        'zemin_takoz' => 'Zemin taşıma gücü uygun, denge ayakları tam açık ve takozlu',
        'enerji_hatti' => 'Havai enerji hatlarından güvenli çalışma mesafesi sağlandı',
        'yeralti_bosluk' => 'Zemin altı kanal, galeri, rögar ve tesisat kontrol edildi',
        'bariyer_serit' => 'Kaldırma ve yük salınım alanı emniyet şeridi/bariyer ile kapatıldı',
        'operator_belge' => 'Vinç operatörünün geçerli yetki belgesi (G sınıfı / MYK) doğrulandı',
        'sapan_muayene' => 'Sapan, kanca mandalı, kilit ve mapalar kullanım öncesi kontrol edildi',
        'iletisim' => 'Görevli işaretçi atandı; el işaretleri / telsiz kanalı teyit edildi',
        'kacis_alani' => 'Yük altında insan bulunmaması ve acil kaçış alanı doğrulandı',
    ];

    protected static function booted(): void
    {
        static::saving(function (KaldirmaPlani $plan): void {
            $hesap = KaldirmaPlaniHesaplayici::hesapla([
                'vinc_tipi' => $plan->vinc_tipi,
                'yuk_agirligi_kg' => $plan->yuk_agirligi_kg,
                'dara_agirligi_kg' => $plan->dara_agirligi_kg,
                'vinc_kapasitesi_kg' => $plan->vinc_kapasitesi_kg,
                'calisma_yaricapi_m' => $plan->calisma_yaricapi_m,
                'bom_uzunlugu_m' => $plan->bom_uzunlugu_m,
                'bom_acisi_derece' => $plan->bom_acisi_derece,
                'vinc_vize_durumu' => $plan->vinc_vize_durumu,
                'sapan_bilgisi' => $plan->sapan_bilgisi ?? [],
                'kontrol_listesi' => $plan->kontrol_listesi ?? [],
            ]);

            $plan->toplam_yuk_kg = $hesap['toplam_yuk_kg'];
            $plan->doluluk_orani = $hesap['doluluk_orani'];
            $plan->risk_seviyesi = $hesap['risk_seviyesi'];
            $plan->kaldirma_sinifi = $hesap['kaldirma_sinifi'];
            $plan->bom_acisi_derece = $hesap['bom_acisi_derece'];
            $plan->sapan_bilgisi = $hesap['sapan'];

            if (! array_key_exists($plan->durum, self::DURUMLAR)) {
                $plan->durum = 'taslak';
            }

            // Kesin güvenlik kilidi: > %100 dolulukta plan onaylanamaz.
            if ($plan->durum === 'onaylandi' && $hesap['kaldirma_yasak']) {
                throw new InvalidArgumentException('Doluluk oranı %100\'ü aştığı için kaldırma planı "Onaylandı" olarak kaydedilemez.');
            }
        });
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function ekipman(): BelongsTo
    {
        return $this->belongsTo(IsEkipmani::class, 'is_ekipmani_id');
    }

    public function olusturan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, mixed> */
    public function hesapOzeti(): array
    {
        return KaldirmaPlaniHesaplayici::hesapla([
            'vinc_tipi' => $this->vinc_tipi,
            'yuk_agirligi_kg' => $this->yuk_agirligi_kg,
            'dara_agirligi_kg' => $this->dara_agirligi_kg,
            'vinc_kapasitesi_kg' => $this->vinc_kapasitesi_kg,
            'calisma_yaricapi_m' => $this->calisma_yaricapi_m,
            'bom_uzunlugu_m' => $this->bom_uzunlugu_m,
            'bom_acisi_derece' => $this->bom_acisi_derece,
            'vinc_vize_durumu' => $this->vinc_vize_durumu,
            'sapan_bilgisi' => $this->sapan_bilgisi ?? [],
            'kontrol_listesi' => $this->kontrol_listesi ?? [],
        ]);
    }

    public function belgeNo(): string
    {
        if (filled($this->belge_no)) {
            return (string) $this->belge_no;
        }

        $yil = (int) ($this->plan_tarihi?->format('Y') ?? now()->format('Y'));

        return sprintf('KLD-%d-%04d', $yil, (int) ($this->id ?: 1));
    }

    public function belgeHash(): string
    {
        return hash('sha256', implode('|', [
            'MEHSE-KLD-V1',
            (string) $this->id,
            (string) $this->firma_id,
            (string) ($this->plan_tarihi?->toDateString() ?? ''),
            (string) $this->toplam_yuk_kg,
            (string) $this->vinc_kapasitesi_kg,
            (string) $this->doluluk_orani,
            (string) $this->durum,
        ]));
    }
}
