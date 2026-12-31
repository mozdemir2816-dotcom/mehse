<?php

namespace App\Models;

use App\Support\KazaMaliyetiHesapMotoru;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * İş Kazası Maliyet Analizi — Buzdağı Modeli (`kaza_maliyetleri`).
 * 5510 m.18 SGK ücret farkı + 13 Doğrudan + 13 Dolaylı maliyet kalemi,
 * Buzdağı çarpanı, Eşdeğer Satış Cirosu ve Önleme Yatırımı ROI.
 */
class KazaMaliyeti extends Model
{
    use SoftDeletes;

    protected $table = 'kaza_maliyetleri';

    protected $guarded = ['id'];

    protected $casts = [
        'kaza_tarihi' => 'date',
        'istirahat_gunu' => 'integer',
        'gunluk_brut_ucret' => 'float',
        'isveren_fark_oduyor_mu' => 'boolean',
        'saatlik_ucret_calisan' => 'float',
        'saatlik_ucret_igu' => 'float',
        'saatlik_ucret_yonetici' => 'float',
        'net_kar_marji_yuzde' => 'float',
        'onleme_yatirimi_tl' => 'float',
        'dogrudan_kalemler' => 'array',
        'dolayli_kalemler' => 'array',
        'sgk_ucret_farki_tl' => 'float',
        'dogrudan_toplam_tl' => 'float',
        'dolayli_toplam_tl' => 'float',
        'genel_toplam_tl' => 'float',
        'buzdagi_carpani' => 'float',
        'esdeger_ciro_tl' => 'float',
        'onleme_roi_carpani' => 'float',
    ];

    protected static function booted(): void
    {
        static::saving(function (KazaMaliyeti $m): void {
            if (blank($m->analiz_kodu)) {
                $m->analiz_kodu = static::yeniKodUret();
            }

            $sonuc = KazaMaliyetiHesapMotoru::hesapla([
                'tedavi_tipi' => $m->tedavi_tipi ?: 'ayakta',
                'istirahat_gunu' => $m->istirahat_gunu ?? 0,
                'gunluk_brut_ucret' => $m->gunluk_brut_ucret ?? 0,
                'isveren_fark_oduyor_mu' => (bool) ($m->isveren_fark_oduyor_mu ?? true),
                'saatlik_ucret_calisan' => $m->saatlik_ucret_calisan ?? 250,
                'saatlik_ucret_igu' => $m->saatlik_ucret_igu ?? 650,
                'saatlik_ucret_yonetici' => $m->saatlik_ucret_yonetici ?? 900,
                'net_kar_marji_yuzde' => $m->net_kar_marji_yuzde ?? 10,
                'onleme_yatirimi_tl' => $m->onleme_yatirimi_tl ?? 0,
                'dogrudan_kalemler' => $m->dogrudan_kalemler ?? [],
                'dolayli_kalemler' => $m->dolayli_kalemler ?? [],
            ]);

            $m->sgk_ucret_farki_tl = $sonuc['sgk']['isveren_farki_tl'];
            $m->dogrudan_toplam_tl = $sonuc['dogrudan_toplam_tl'];
            $m->dolayli_toplam_tl = $sonuc['dolayli_toplam_tl'];
            $m->genel_toplam_tl = $sonuc['genel_toplam_tl'];
            $m->buzdagi_carpani = $sonuc['buzdagi_carpani'];
            $m->esdeger_ciro_tl = $sonuc['esdeger_ciro_tl'];
            $m->onleme_roi_carpani = $sonuc['onleme_roi_carpani'];
        });
    }

    public static function yeniKodUret(): string
    {
        $onek = 'KM-'.now()->format('Y').'-';
        $son = static::withTrashed()
            ->where('analiz_kodu', 'like', $onek.'%')
            ->orderByDesc('analiz_kodu')
            ->value('analiz_kodu');

        $no = $son ? ((int) substr($son, strlen($onek)) + 1) : 1;

        return $onek.str_pad((string) $no, 4, '0', STR_PAD_LEFT);
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function isKazasiRaporu(): BelongsTo
    {
        return $this->belongsTo(IsKazasiRaporu::class);
    }

    public function olusturan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'olusturan_id');
    }

    /** Canlı / güncel tam hesap özeti. */
    public function hesapOzeti(): array
    {
        return KazaMaliyetiHesapMotoru::hesapla([
            'tedavi_tipi' => $this->tedavi_tipi ?: 'ayakta',
            'istirahat_gunu' => $this->istirahat_gunu ?? 0,
            'gunluk_brut_ucret' => $this->gunluk_brut_ucret ?? 0,
            'isveren_fark_oduyor_mu' => (bool) ($this->isveren_fark_oduyor_mu ?? true),
            'saatlik_ucret_calisan' => $this->saatlik_ucret_calisan ?? 250,
            'saatlik_ucret_igu' => $this->saatlik_ucret_igu ?? 650,
            'saatlik_ucret_yonetici' => $this->saatlik_ucret_yonetici ?? 900,
            'net_kar_marji_yuzde' => $this->net_kar_marji_yuzde ?? 10,
            'onleme_yatirimi_tl' => $this->onleme_yatirimi_tl ?? 0,
            'dogrudan_kalemler' => $this->dogrudan_kalemler ?? [],
            'dolayli_kalemler' => $this->dolayli_kalemler ?? [],
        ]);
    }
}
