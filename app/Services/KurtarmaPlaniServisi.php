<?php

namespace App\Services;

use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsIzinFormu;
use App\Models\KurtarmaPlani;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * İSG Kurtarma Planı İş Mantığı Servisi.
 *
 * 8 kritik senaryo, 10 dinamik rol, 28 ekipman kataloğu, bloklayıcı hazırlık
 * kapısı (Blocking Gate), çalışan veritabanı eşleştirme ve İş İzin Formu (PTW)
 * senaryo bağlantısını yönetir.
 */
class KurtarmaPlaniServisi
{
    /** @return array<string, array<string, mixed>> */
    public function senaryolar(): array
    {
        return (array) config('kurtarma_senaryolari.senaryolar', []);
    }

    public function senaryo(string $senaryoKodu): ?array
    {
        return $this->senaryolar()[$senaryoKodu] ?? null;
    }

    /** @return array<string, array<string, mixed>> */
    public function roller(): array
    {
        return (array) config('kurtarma_senaryolari.roller', []);
    }

    /** @return array<string, array{ad: string, kategori: string}> */
    public function ekipmanKatalogu(): array
    {
        return (array) config('kurtarma_senaryolari.ekipmanlar', []);
    }

    /** @return array<string, string> */
    public function ekipmanKategorileri(): array
    {
        return (array) config('kurtarma_senaryolari.ekipman_kategorileri', []);
    }

    /** @return array<int, array{kurum: string, telefon: ?string, mesafe_km: ?string, tahmini_dk: ?string}> */
    public function varsayilanDisYardim(): array
    {
        return (array) config('kurtarma_senaryolari.varsayilan_dis_yardim', []);
    }

    /**
     * Seçilen senaryo için zorunlu dinamik ekip rollerini satır olarak üretir.
     *
     * @return array<int, array<string, mixed>>
     */
    public function senaryoIcinVarsayilanEkip(string $senaryoKodu): array
    {
        $senaryo = $this->senaryo($senaryoKodu);
        $roller = $this->roller();
        $kodlar = $senaryo['zorunlu_roller'] ?? ['kurtarma_lideri', 'kurtarici', 'ilkyardimci', 'haberlesme_sorumlusu'];

        $satirlar = [];
        foreach ($kodlar as $rolKodu) {
            $rol = $roller[$rolKodu] ?? null;
            if (! $rol) {
                continue;
            }
            $satirlar[] = [
                'calisan_id' => null,
                'rol_kodu' => $rolKodu,
                'rol_adi' => $rol['ad'],
                'ad_soyad' => '',
                'telefon' => '',
                'yetkinlik_notu' => $rol['onerilen_yetkinlik'] ?? '',
                'yedek_mi' => false,
            ];
        }

        return $satirlar;
    }

    /**
     * Seçilen senaryo için zorunlu ekipman kontrol satırlarını üretir (varsayılan: durum='eksik').
     *
     * @return array<int, array<string, mixed>>
     */
    public function senaryoIcinVarsayilanEkipmanlar(string $senaryoKodu): array
    {
        $senaryo = $this->senaryo($senaryoKodu);
        $katalog = $this->ekipmanKatalogu();
        $kodlar = $senaryo['zorunlu_ekipmanlar'] ?? [];

        $satirlar = [];
        foreach ($kodlar as $ekipmanKodu) {
            $e = $katalog[$ekipmanKodu] ?? null;
            if (! $e) {
                continue;
            }
            $satirlar[] = [
                'ekipman_kodu' => $ekipmanKodu,
                'ekipman_adi' => $e['ad'],
                'kategori' => $e['kategori'],
                'zorunlu_mu' => true,
                'durum' => 'eksik',
                'adet' => 1,
                'son_kontrol_tarihi' => null,
                'not' => '',
            ];
        }

        return $satirlar;
    }

    /**
     * Bloklayıcı Hazırlık Kapısı (Blocking Gate) canlı analizi.
     *
     * @param  array<int, array<string, mixed>>  $ekipmanSatirlari
     * @param  array<int, array<string, mixed>>  $ekipSatirlari
     * @return array{
     *     hazirlik_durumu: string,
     *     eksik_ekipman_sayisi: int,
     *     var_sayisi: int,
     *     gerekmiyor_sayisi: int,
     *     toplam_ekipman: int,
     *     atanmamis_rol_sayisi: int,
     *     bloklu: bool,
     *     blok_mesaji: ?string,
     *     eksik_adlar: array<int, string>,
     * }
     */
    public function hazirlikAnalizi(array $ekipmanSatirlari, array $ekipSatirlari = []): array
    {
        $eksikAdlar = [];
        $var = 0;
        $gerekmiyor = 0;

        foreach ($ekipmanSatirlari as $e) {
            $durum = (string) ($e['durum'] ?? 'eksik');
            $zorunlu = (bool) ($e['zorunlu_mu'] ?? true);

            if ($durum === 'var') {
                $var++;
            } elseif ($durum === 'gerekmiyor') {
                $gerekmiyor++;
            } elseif ($zorunlu && $durum === 'eksik') {
                $eksikAdlar[] = (string) ($e['ekipman_adi'] ?? $e['ekipman_kodu'] ?? 'Ekipman');
            }
        }

        $eksikSayisi = count($eksikAdlar);
        $atanmamisRol = 0;
        $liderAtanmis = false;
        foreach ($ekipSatirlari as $u) {
            $dolu = filled($u['ad_soyad'] ?? null) || ! empty($u['calisan_id']);
            if (! $dolu) {
                $atanmamisRol++;
            } elseif (($u['rol_kodu'] ?? '') === 'kurtarma_lideri') {
                $liderAtanmis = true;
            }
        }

        $zorunluToplam = 0;
        $zorunluVar = 0;
        foreach ($ekipmanSatirlari as $e) {
            $durum = (string) ($e['durum'] ?? 'eksik');
            $zorunlu = (bool) ($e['zorunlu_mu'] ?? true);
            if ($zorunlu && $durum !== 'gerekmiyor') {
                $zorunluToplam++;
                if ($durum === 'var') {
                    $zorunluVar++;
                }
            }
        }
        $hazirlikSkoru = $zorunluToplam > 0 ? (int) round(($zorunluVar / $zorunluToplam) * 100) : 0;

        $hazirlik = match (true) {
            $eksikSayisi > 0 => 'eksik_ekipman',
            count($ekipmanSatirlari) === 0 => 'taslak',
            default => 'hazir',
        };

        $bloklu = $eksikSayisi > 0;
        $blokMesaji = $bloklu
            ? "{$eksikSayisi} zorunlu kurtarma ekipmanı EKSİK işaretlendi; bu kurtarma planı mevcut hâliyle uygulanamaz ve çalışma başlatılamaz!"
            : null;

        $onayEngelleri = [];
        if ($eksikSayisi > 0) {
            $onayEngelleri[] = 'Eksik zorunlu ekipmanlar: '.implode(', ', $eksikAdlar);
        }
        if (! $liderAtanmis) {
            $onayEngelleri[] = 'Kurtarma Ekip Lideri atanmadan plan onaylanamaz.';
        }

        return [
            'hazirlik_durumu' => $hazirlik,
            'eksik_ekipman_sayisi' => $eksikSayisi,
            'var_sayisi' => $var,
            'gerekmiyor_sayisi' => $gerekmiyor,
            'toplam_ekipman' => count($ekipmanSatirlari),
            'atanmamis_rol_sayisi' => $atanmamisRol,
            'lider_atanmis' => $liderAtanmis,
            'hazirlik_skoru' => $hazirlikSkoru,
            'bloklu' => $bloklu,
            'blok_mesaji' => $blokMesaji,
            'eksik_adlar' => $eksikAdlar,
            'onay_engelleri' => $onayEngelleri,
        ];
    }

    /**
     * Blokajlı Hazırlık Kapısı: tüm zorunlu ekipmanlar 'var' ve Kurtarma Ekip Lideri atanmışsa planı 'onaylandi' yapar.
     *
     * @throws ValidationException
     */
    public function planiOnayla(KurtarmaPlani $plan): KurtarmaPlani
    {
        $plan->load(['ekipUyeleri', 'ekipmanKontrolleri']);

        $eksikler = $plan->ekipmanKontrolleri
            ->filter(fn ($e): bool => (bool) $e->zorunlu_mu && $e->durum === 'eksik')
            ->pluck('ekipman_adi')
            ->values()
            ->all();

        $engeller = [];
        if ($eksikler !== []) {
            $engeller[] = count($eksikler).' zorunlu kurtarma ekipmanı eksik: '.implode(', ', $eksikler);
        }
        if (! $plan->liderAtanmisMi()) {
            $engeller[] = 'Kurtarma Ekip Lideri atanmadan plan onaylanamaz.';
        }

        if ($engeller !== []) {
            throw ValidationException::withMessages(['hazirlik_durumu' => $engeller]);
        }

        $imza = (array) ($plan->imza_durumu ?? []);
        $lider = $plan->ekipUyeleri->firstWhere('rol_kodu', 'kurtarma_lideri');
        $imza['lider'] = [
            'rol' => 'Kurtarma Lideri',
            'ad' => (string) (($imza['lider']['ad'] ?? '') ?: ($lider?->ad_soyad ?? '')),
            'tarih' => now()->toDateString(),
            'onay' => true,
        ];

        $plan->forceFill([
            'hazirlik_durumu' => 'onaylandi',
            'eksik_ekipman_sayisi' => 0,
            'imza_durumu' => $imza,
        ])->save();

        return $plan->fresh(['firma', 'isIzinFormu', 'ekipUyeleri', 'ekipmanKontrolleri']);
    }

    /**
     * Kurtarma planını, ekip üyelerini ve ekipman kontrollerini tek transaction'da kaydeder.
     *
     * @param  array<string, mixed>  $planVerisi
     * @param  array<int, array<string, mixed>>  $ekipSatirlari
     * @param  array<int, array<string, mixed>>  $ekipmanSatirlari
     */
    public function planOlusturVeyaGuncelle(
        Firma $firma,
        array $planVerisi,
        array $ekipSatirlari,
        array $ekipmanSatirlari,
        ?KurtarmaPlani $mevcut = null,
        ?int $olusturanId = null,
    ): KurtarmaPlani {
        $senaryoKodu = (string) ($planVerisi['senaryo_kodu'] ?? 'yuksekte_askida_kalma');
        $senaryo = $this->senaryo($senaryoKodu);
        $analiz = $this->hazirlikAnalizi($ekipmanSatirlari, $ekipSatirlari);

        $yapilmayacaklar = array_values(array_filter(
            array_map(fn ($v) => trim((string) $v), (array) ($planVerisi['yapilmayacaklar'] ?? ($senaryo['yapilmayacaklar'] ?? []))),
            fn (string $v): bool => $v !== '',
        ));

        return DB::transaction(function () use ($firma, $planVerisi, $ekipSatirlari, $ekipmanSatirlari, $mevcut, $olusturanId, $senaryoKodu, $senaryo, $analiz, $yapilmayacaklar): KurtarmaPlani {
            $nitelikler = [
                'firma_id' => $firma->id,
                'is_izin_formu_id' => filled($planVerisi['is_izin_formu_id'] ?? null) ? (int) $planVerisi['is_izin_formu_id'] : null,
                'baslik' => trim((string) ($planVerisi['baslik'] ?? ($senaryo['ad'] ?? 'İSG Kurtarma Planı'))),
                'senaryo_kodu' => $senaryoKodu,
                'calisma_alani' => trim((string) ($planVerisi['calisma_alani'] ?? 'Genel Çalışma Alanı')),
                'risk_seviyesi' => (string) ($planVerisi['risk_seviyesi'] ?? ($senaryo['risk_seviyesi'] ?? 'kritik')),
                'hedef_mudahale_dakika' => max(1, (int) ($planVerisi['hedef_mudahale_dakika'] ?? ($senaryo['hedef_dakika'] ?? 15))),
                'fizyolojik_esik_notu' => $planVerisi['fizyolojik_esik_notu'] ?? ($senaryo['fizyolojik_esik'] ?? null),
                'hazirlik_durumu' => $analiz['hazirlik_durumu'],
                'eksik_ekipman_sayisi' => $analiz['eksik_ekipman_sayisi'],
                'dis_yardim_kurumlari' => $planVerisi['dis_yardim_kurumlari'] ?? $this->varsayilanDisYardim(),
                'yapilmayacaklar' => $yapilmayacaklar,
                'tatbikat_tarihi' => filled($planVerisi['tatbikat_tarihi'] ?? null) ? $planVerisi['tatbikat_tarihi'] : null,
                'tatbikat_notlari' => $planVerisi['tatbikat_notlari'] ?? null,
                'imza_durumu' => $planVerisi['imza_durumu'] ?? null,
                'aktif_mi' => (bool) ($planVerisi['aktif_mi'] ?? true),
            ];

            if ($mevcut) {
                $mevcut->update($nitelikler);
                $plan = $mevcut;
            } else {
                $nitelikler['olusturan_id'] = $olusturanId;
                $plan = KurtarmaPlani::create($nitelikler);
            }

            // Ekip üyelerini senkronize et
            $plan->ekipUyeleri()->delete();
            $calisanHarita = Calisan::query()
                ->where('firma_id', $firma->id)
                ->get(['id', 'ad_soyad', 'telefon', 'gorev'])
                ->keyBy('id');
            $roller = $this->roller();

            foreach ($ekipSatirlari as $u) {
                $calisanId = filled($u['calisan_id'] ?? null) ? (int) $u['calisan_id'] : null;
                $calisan = $calisanId ? $calisanHarita->get($calisanId) : null;
                $rolKodu = (string) ($u['rol_kodu'] ?? 'kurtarici');
                $rolAdi = trim((string) ($u['rol_adi'] ?? ($roller[$rolKodu]['ad'] ?? $rolKodu)));
                $adSoyad = trim((string) ($u['ad_soyad'] ?? ''));

                if ($calisan && $adSoyad === '') {
                    $adSoyad = (string) $calisan->ad_soyad;
                }
                if ($adSoyad === '') {
                    continue;
                }

                $plan->ekipUyeleri()->create([
                    'calisan_id' => $calisan?->id,
                    'rol_kodu' => $rolKodu,
                    'rol_adi' => $rolAdi,
                    'ad_soyad' => $adSoyad,
                    'telefon' => filled($u['telefon'] ?? null) ? trim((string) $u['telefon']) : ($calisan?->telefon ?: null),
                    'yetkinlik_notu' => filled($u['yetkinlik_notu'] ?? null) ? trim((string) $u['yetkinlik_notu']) : ($calisan?->gorev ?: null),
                    'yedek_mi' => (bool) ($u['yedek_mi'] ?? false),
                ]);
            }

            // Ekipman kontrollerini senkronize et
            $plan->ekipmanKontrolleri()->delete();
            $katalog = $this->ekipmanKatalogu();

            foreach ($ekipmanSatirlari as $e) {
                $kod = (string) ($e['ekipman_kodu'] ?? 'ozel');
                $ad = trim((string) ($e['ekipman_adi'] ?? ($katalog[$kod]['ad'] ?? '')));
                if ($ad === '') {
                    continue;
                }
                $durum = in_array($e['durum'] ?? 'eksik', ['var', 'eksik', 'gerekmiyor'], true)
                    ? (string) $e['durum']
                    : 'eksik';

                $plan->ekipmanKontrolleri()->create([
                    'ekipman_kodu' => $kod,
                    'ekipman_adi' => $ad,
                    'kategori' => (string) ($e['kategori'] ?? ($katalog[$kod]['kategori'] ?? 'medikal_iletisim')),
                    'zorunlu_mu' => (bool) ($e['zorunlu_mu'] ?? true),
                    'durum' => $durum,
                    'adet' => max(1, (int) ($e['adet'] ?? 1)),
                    'son_kontrol_tarihi' => filled($e['son_kontrol_tarihi'] ?? null) ? $e['son_kontrol_tarihi'] : null,
                    'not' => filled($e['not'] ?? null) ? trim((string) $e['not']) : null,
                ]);
            }

            return $plan->hazirlikDurumunuGuncelle()->load(['firma', 'isIzinFormu', 'ekipUyeleri.calisan', 'ekipmanKontrolleri']);
        });
    }

    /** Mevcut İş İzin Formu (PTW) türlerinden en uygun kurtarma senaryosunu önerir. */
    public function isIzinFormundanSenaryoOner(IsIzinFormu $izin): string
    {
        $metin = mb_strtolower(implode(' ', (array) ($izin->izin_turleri ?? [])).' '.($izin->is_detayi ?? ''), 'UTF-8');

        return match (true) {
            str_contains($metin, 'kapalı') || str_contains($metin, 'kapali') || str_contains($metin, 'kuyu') || str_contains($metin, 'tank') => 'kapali_alan',
            str_contains($metin, 'yüksek') || str_contains($metin, 'yuksek') || str_contains($metin, 'çatı') || str_contains($metin, 'iskele') => 'yuksekte_askida_kalma',
            str_contains($metin, 'kazı') || str_contains($metin, 'kazi') || str_contains($metin, 'hafriyat') => 'kazi_gocugu',
            str_contains($metin, 'elektrik') || str_contains($metin, 'enerji') || str_contains($metin, 'pano') => 'elektrik_carpmasi',
            str_contains($metin, 'kimyasal') || str_contains($metin, 'asit') || str_contains($metin, 'solvent') => 'kimyasal_bulasma',
            str_contains($metin, 'sıcak') || str_contains($metin, 'sicak') || str_contains($metin, 'kaynak') || str_contains($metin, 'yangın') => 'yanginda_mahsur_kalma',
            str_contains($metin, 'su') || str_contains($metin, 'havuz') => 'su_sivi_bogulma',
            default => 'makineye_sikisma',
        };
    }
}
