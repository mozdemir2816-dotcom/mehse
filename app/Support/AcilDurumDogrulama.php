<?php

namespace App\Support;

use App\Models\AcilDurumKrokisi;
use App\Models\AcilDurumPlani;
use App\Models\Firma;
use Illuminate\Support\Carbon;

/**
 * Acil Durum Eylem Planı (ADEP) Doğrulama ve Çelişki Önleme Motoru.
 *
 * - EK-2 & Bölüm 3.2.1 Türkiye GSM / sabit hat format kontrolü (10–11 hane, örnek/hatalı numara engeli)
 * - EK-4 Destek Elemanı & EK-5 İşyeri Hekimi Adı Soyadı dışa aktarım öncesi uyarı badge'leri
 * - EK-7 Gerçek kroki / ISO 7010 & TS ISO 23601 SVG kroki eksikliği tespiti
 * - 1–29 Risk Değerlendirmesi boş satır tespiti ve İnşaat (41.xx) zorunlu satır vurgusu
 * - Yayın tarihi ↔ Son tatbikat tarihi ↔ Revizyon tarihi kronolojik tutarlılık kontrolü
 * - OED (≥100 çalışan) ve Doğalgaz/Vana iç çelişki kontrolü.
 */
class AcilDurumDogrulama
{
    /** Kısa resmî acil çağrı hatları (112, 110, 187, 186, 185, 174, 114, 122, 177, 184, 170). */
    private const KISA_ACIL_HATLAR = ['112', '110', '114', '122', '155', '156', '170', '174', '177', '184', '185', '186', '187'];

    /** İnşaat NACE (41.xx) için zorunlu / vurgulu risk tablosu satırları. */
    public const INSAAT_ZORUNLU_RISKLER = [
        'yuksekten_dusme' => 'Yüksekten Düşme',
        'elektrik' => 'Elektrik Çarpması',
        'heyelan' => 'Heyelan ve Toprak Kayması',
    ];

    /**
     * Türkiye GSM / sabit hat (10–11 hane) veya kısa resmî acil hat formatını doğrular.
     * Boş değer opsiyonel kabul edilir (true); harf, eksik/fazla hane veya sahte/örnek dizilim reddedilir.
     */
    public static function telefonGecerliMi(?string $tel): bool
    {
        $ham = trim((string) $tel);
        if ($ham === '') {
            return true;
        }

        // Harf veya yer tutucu (ör. "05xx xxx xx xx", "...") içeremez.
        if (preg_match('/[a-zA-ZçğıöşüÇĞİÖŞÜxX]/u', $ham)) {
            return false;
        }

        // Birden fazla telefon "/" ile ayrılmışsa her parça geçerli olmalıdır.
        if (str_contains($ham, '/')) {
            foreach (array_filter(array_map('trim', explode('/', $ham))) as $parca) {
                if (! self::telefonGecerliMi($parca)) {
                    return false;
                }
            }

            return true;
        }

        $rakam = preg_replace('/\D/', '', $ham);
        if ($rakam === '') {
            return false;
        }

        // Kısa resmî acil çağrı hatları (112, 187 vb.) veya 444 xxxx kurumsal çağrı merkezleri
        if (in_array($rakam, self::KISA_ACIL_HATLAR, true)) {
            return true;
        }
        if (strlen($rakam) === 7 && str_starts_with($rakam, '444')) {
            return true;
        }

        // +90 veya 0090 ülke kodunu ayıkla
        if (str_starts_with($rakam, '0090') && strlen($rakam) === 14) {
            $rakam = substr($rakam, 4);
        } elseif (str_starts_with($rakam, '90') && strlen($rakam) === 12) {
            $rakam = substr($rakam, 2);
        }

        // 10 hane (0'sız: 5xx..., 2xx..., 3xx..., 4xx..., 850...) veya 11 hane (05xx..., 02xx..., 03xx..., 04xx..., 0850...)
        $uzunluk = strlen($rakam);
        if ($uzunluk === 11) {
            if (! str_starts_with($rakam, '0') || ! in_array($rakam[1], ['2', '3', '4', '5', '8'], true)) {
                return false;
            }
            $onHane = substr($rakam, 1);
        } elseif ($uzunluk === 10) {
            if (! in_array($rakam[0], ['2', '3', '4', '5', '8'], true)) {
                return false;
            }
            $onHane = $rakam;
        } else {
            return false;
        }

        // Bariz sahte / örnek verileri reddet (tüm rakamlar aynı, son 7 hane aynı, ardışık 1234567890)
        $sonYedi = substr($onHane, 3);
        if (preg_match('/^(\d)\1{9}$/', $onHane)
            || preg_match('/^(\d)\1{6}$/', $sonYedi)
            || in_array($onHane, ['5000000000', '5123456789', '5321234567', '5551234567', '2121234567'], true)) {
            return false;
        }

        return true;
    }

    /**
     * EK-2 ve Bölüm 3.2.1 telefon alanlarındaki geçersiz numaraları döndürür.
     *
     * @return array<string, string> alanEtiketi => hatalı değer
     */
    public static function telefonHatalari(array $u): array
    {
        $hatalar = [];
        $alanlar = [
            'koordinator_tel' => 'Bölüm 3.2.1 Koordinatör Telefonu',
            'koordinator_vekil_tel' => 'Bölüm 3.2.1 Koordinatör Vekili Telefonu',
            'isveren_tel' => 'EK-2 İşveren Telefonu',
            'isveren_vekili_tel' => 'EK-2 İşveren Vekili Telefonu',
            'hastane_tel' => 'EK-2 En Yakın Hastane Telefonu',
        ];

        foreach ($alanlar as $anahtar => $etiket) {
            $deger = trim((string) ($u[$anahtar] ?? ''));
            if ($deger !== '' && ! self::telefonGecerliMi($deger)) {
                $hatalar[$etiket] = $deger;
            }
        }

        foreach ((array) ($u['iletisim'] ?? []) as $i => $satir) {
            if (! is_array($satir)) {
                continue;
            }
            $tel = trim((string) ($satir['telefon'] ?? ''));
            if ($tel !== '' && ! self::telefonGecerliMi($tel)) {
                $ad = trim((string) ($satir['ad'] ?? '')) ?: ('İrtibat #'.($i + 1));
                $hatalar['EK-2 '.$ad] = $tel;
            }
        }

        return $hatalar;
    }

    public static function insaatNaceMi(?Firma $firma): bool
    {
        $nace = preg_replace('/\D/', '', (string) ($firma?->nace_kodu ?? ''));

        return str_starts_with($nace, '41');
    }

    /**
     * Dışa aktarım (PDF/Word) öncesinde ekranda gösterilecek doğrulama ve çelişki uyarıları.
     *
     * @return array<int, array{kod: string, seviye: string, etiket: string, detay: string, hedef_adim: int, hedef_url: ?string}>
     */
    public static function uyarilar(
        AcilDurumPlani $plan,
        ?array $canliUygulama = null,
        ?array $canliKonular = null,
        ?string $canliRaporTarihi = null,
        ?string $canliRevizyonNo = null,
        ?array $canliEkipMetni = null,
    ): array {
        $firma = $plan->firma;
        $u = array_replace(AcilDurumHazirlik::varsayilan(), $canliUygulama ?? ($plan->uygulama ?? []));
        $konular = $canliKonular ?? ($plan->konular ?? []);
        $raporTarihi = $canliRaporTarihi ?? $plan->rapor_tarihi?->toDateString();
        $revizyonNo = $canliRevizyonNo ?? $plan->revizyon_no;

        $uyarilar = [];

        // 1. Telefon format hataları (EK-2 & 3.2.1)
        $telHatalari = self::telefonHatalari($u);
        if ($telHatalari !== []) {
            $uyarilar[] = [
                'kod' => 'telefon_hatasi',
                'seviye' => 'hata',
                'etiket' => 'Geçersiz Telefon Formatı ('.count($telHatalari).')',
                'detay' => 'Türkiye 10–11 haneli GSM/sabit hat formatına uymayan alanlar: '.implode(', ', array_keys($telHatalari)).'.',
                'hedef_adim' => 2,
                'hedef_url' => null,
            ];
        }

        // 2. EK-4 Destek Elemanı boş kontrolü
        $ekipler = $plan->ekipListesi();
        if ($canliEkipMetni !== null) {
            foreach ($canliEkipMetni as $k => $metin) {
                if (empty($ekipler[$k]) && filled($metin)) {
                    $ekipler[$k] = array_values(array_filter(array_map('trim', explode(',', (string) $metin))));
                }
            }
        }
        $calisanSayisi = $firma ? AcilEkipDurumu::calisanSayisi($firma) : 0;
        $kucukDestekVar = $calisanSayisi > 0 && $calisanSayisi < 10
            && collect(['sondurme', 'kurtarma', 'koruma'])->contains(fn (string $t) => ! empty($ekipler[$t]));
        $bosEkipler = [];
        foreach (config('isg.acil_durum.ekipler', []) as $k => $ad) {
            if (! empty($ekipler[$k])) {
                continue;
            }
            if ($kucukDestekVar && in_array($k, ['sondurme', 'kurtarma', 'koruma'], true)) {
                continue;
            }
            $bosEkipler[] = $ad;
        }
        if ($bosEkipler !== []) {
            $uyarilar[] = [
                'kod' => 'ek4_eksik',
                'seviye' => 'uyari',
                'etiket' => 'EK-4 Destek Elemanı Eksik',
                'detay' => 'Boş ekipler: '.implode(', ', $bosEkipler).'. PDF/Word çıktısında noktalı satır olarak kalacaktır.',
                'hedef_adim' => 2,
                'hedef_url' => $firma ? \App\Filament\Pages\AcilDurumEkipleri::getUrl(['firma' => $firma->id]) : null,
            ];
        }

        // 2b. EK-4 Teknik Müdahale Ekibi boş uyarısı
        $teknikDetay = $plan->ekipDetaylari(['teknik'])['teknik'] ?? [];
        if ($teknikDetay === [] && blank($canliEkipMetni['teknik'] ?? null)) {
            $uyarilar[] = [
                'kod' => 'ek4_teknik_eksik',
                'seviye' => 'uyari',
                'etiket' => 'EK-4 Teknik Müdahale Ekibi Boş',
                'detay' => 'Teknik Müdahale Ekibinde atanmış personel yok; PDF çıktısında "Mevcut çalışanlar arasından atanacak / yetkili teknik servis" bilgi notu basılacaktır.',
                'hedef_adim' => 2,
                'hedef_url' => $firma ? \App\Filament\Pages\AcilDurumEkipleri::getUrl(['firma' => $firma->id]) : null,
            ];
        }

        // 3. EK-5 İşyeri Hekimi Adı Soyadı boş kontrolü (Belge No kayıtlıysa ayrıca vurgulanır)
        $ek5HekimAd = trim((string) ($u['ek5_hekim_ad'] ?? ''));
        $hekimBelgeNo = trim((string) ($firma?->isyeriHekimi?->sertifika_no ?? ''));
        if ($ek5HekimAd === '') {
            $uyarilar[] = [
                'kod' => 'ek5_hekim_eksik',
                'seviye' => 'uyari',
                'etiket' => $hekimBelgeNo !== '' ? 'EK-5 İşyeri Hekimi Adı Boş (Belge No Var)' : 'EK-5 İşyeri Hekimi Boş',
                'detay' => $hekimBelgeNo !== ''
                    ? 'İşyeri Hekimi belge numarası ('.$hekimBelgeNo.') kayıtlı ancak EK-5 Adı Soyadı boş bırakılmış — PDF çıktısında noktalı satır kalacaktır.'
                    : 'EK-5 Firma Bilgileri tablosunda İşyeri Hekimi Adı Soyadı girilmemiş.',
                'hedef_adim' => 2,
                'hedef_url' => null,
            ];
        }

        // 4. EK-7 Gerçek Kroki eksik kontrolü (ISO 7010 / TS ISO 23601 SVG kroki veya yüklü görsel)
        $kroki = $firma ? AcilDurumKrokisi::query()->where('firma_id', $firma->id)->first() : null;
        $krokiCizili = $kroki && (count($kroki->semboller ?? []) > 0 || count($kroki->duvarlar ?? []) > 0 || $kroki->kroki3bVar());
        $krokiVar = filled($plan->tahliye_plani_gorseli) || $krokiCizili;
        if (! $krokiVar) {
            $uyarilar[] = [
                'kod' => 'ek7_kroki_eksik',
                'seviye' => 'uyari',
                'etiket' => 'EK-7 Kroki Eksik',
                'detay' => 'Gerçek tahliye krokisi yüklenmemiş veya ISO 7010 / TS ISO 23601 kroki editöründe çizilmemiş.',
                'hedef_adim' => 4,
                'hedef_url' => $firma ? \App\Filament\Pages\AcilDurumKrokisi::getUrl(['firma' => $firma->id]) : null,
            ];
        }

        // 5. Risk Değerlendirmesi Tablosu (1-29, özellikle 21-29) boş satırlar + İnşaat 41.xx zorunlu/vurgulu satırlar
        $uygulanmayan = array_values(array_unique(array_merge(
            (array) ($plan->uygulanmayan_senaryolar ?? []),
            (array) ($u['uygulanmayan_senaryolar'] ?? []),
        )));
        $aktifKonular = array_values(array_diff($konular, $uygulanmayan));
        $riskSatirlari = AcilDurumKonuSecici::riskSatirlari($aktifKonular);
        $puanlar = (array) ($u['risk_puanlari'] ?? []);
        $bosRiskler = [];
        foreach ($riskSatirlari as $rAnahtar => $rAd) {
            $satirPuan = array_filter((array) ($puanlar[$rAnahtar] ?? []));
            if ($satirPuan === []) {
                $bosRiskler[$rAnahtar] = $rAd;
            }
        }
        if (self::insaatNaceMi($firma)) {
            $insaatEksik = [];
            foreach (self::INSAAT_ZORUNLU_RISKLER as $rk => $rAd) {
                $konudaYok = ! in_array($rk, $aktifKonular, true);
                $puansiz = array_filter((array) ($puanlar[$rk] ?? [])) === [];
                if ($konudaYok || $puansiz) {
                    $insaatEksik[] = $rAd.($konudaYok ? ' (senaryo seçili değil)' : ' (puan boş)');
                }
            }
            if ($insaatEksik !== []) {
                $uyarilar[] = [
                    'kod' => 'insaat_risk_zorunlu',
                    'seviye' => 'hata',
                    'etiket' => 'İnşaat (41.xx) Zorunlu Risk Satırları Eksik',
                    'detay' => 'İnşaat NACE kodu için vurgulu satırlar doldurulmalıdır: '.implode(', ', $insaatEksik).'.',
                    'hedef_adim' => 3,
                    'hedef_url' => null,
                ];
            }
        }
        if ($bosRiskler !== []) {
            $uyarilar[] = [
                'kod' => 'risk_bos_satirlar',
                'seviye' => 'uyari',
                'etiket' => 'Risk Tablosunda '.count($bosRiskler).' Boş Satır',
                'detay' => 'Puanı girilmemiş aktif risk satırları (uygulanmayanları Uyg. Dışı işaretleyin): '.implode(', ', array_slice(array_values($bosRiskler), 0, 6)).(count($bosRiskler) > 6 ? '…' : '').'.',
                'hedef_adim' => 3,
                'hedef_url' => null,
            ];
        }

        // 6. Kronolojik tutarlılık: son tatbikat tarihi > yayın tarihi ve revizyon tarihi boşsa revizyon uyarısı
        $sonTatbikatHam = $u['son_tatbikat'] ?? null;
        $revTarihVar = filled($revizyonNo) && preg_match('/\d{2}\.\d{2}\.\d{4}/', (string) $revizyonNo);
        if (filled($raporTarihi) && filled($sonTatbikatHam) && ! $revTarihVar) {
            try {
                $yayinC = Carbon::parse($raporTarihi)->startOfDay();
                $tatC = Carbon::parse($sonTatbikatHam)->startOfDay();
                if ($tatC->gt($yayinC)) {
                    $uyarilar[] = [
                        'kod' => 'kronoloji_celiskisi',
                        'seviye' => 'uyari',
                        'etiket' => 'Revizyon Tarihi Gerekli (Kronoloji)',
                        'detay' => 'Son tatbikat tarihi ('.$tatC->format('d.m.Y').'), plan yayın tarihinden ('.$yayinC->format('d.m.Y').') sonradır ancak Revizyon Tarihi boştur. Planı revize edip revizyon tarihini işleyin.',
                        'hedef_adim' => 1,
                        'hedef_url' => null,
                    ];
                }
            } catch (\Throwable) {
                // geçersiz tarih biçimi sessizce atlanır
            }
        }

        // 7. OED zorunluluk kontrolü (calisan_sayisi >= 100)
        if (TatbikatPeriyodu::oedZorunluMu($firma) && blank($u['oed_konum'] ?? $plan->oed_konum)) {
            $uyarilar[] = [
                'kod' => 'oed_eksik',
                'seviye' => 'uyari',
                'etiket' => 'OED Konumu Girilmedi (≥100 Çalışan)',
                'detay' => '31.12.2026 ADHY değişikliği gereği 100 ve üzeri çalışanlı işyerinde OED konumu ve bakım maddesi belirtilmelidir.',
                'hedef_adim' => 2,
                'hedef_url' => null,
            ];
        }

        // 8. Doğalgaz durumu ↔ gaz vanası çelişki uyarısı
        $dgDurum = (string) ($u['dogalgaz_durumu'] ?? $plan->dogalgaz_durumu ?? 'mevcut');
        $gazVana = trim((string) ($u['gaz_vanasi'] ?? ''));
        if ($dgDurum !== 'mevcut' && $gazVana !== '' && ! preg_match('/yok|bulunmamaktad|kullanılmamaktad/iu', $gazVana)) {
            $uyarilar[] = [
                'kod' => 'dogalgaz_celiskisi',
                'seviye' => 'uyari',
                'etiket' => 'Doğalgaz / Vana Çelişkisi',
                'detay' => 'Doğalgaz durumu "'.(AcilDurumHazirlik::DOGALGAZ_DURUMLARI[$dgDurum] ?? $dgDurum).'" seçili olmasına rağmen gaz vanası konumu dolu ("'.$gazVana.'"). PDF/Word çıktısında çelişkiyi önlemek için vana metni otomatik bastırılır.',
                'hedef_adim' => 2,
                'hedef_url' => null,
            ];
        }

        return $uyarilar;
    }
}
