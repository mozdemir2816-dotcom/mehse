<?php

namespace App\Models;

use App\Support\KaldirmaPlaniHesaplayici;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Tek vinçli Kaldırma Planı (Lifting Plan) & Metot Beyanı (F01–F06).
 *
 * - Doluluk oranı > %100 olduğunda (Personel Sepeti aktifse > %50)
 *   durum 'onaylandi' olarak kaydedilemez.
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
        'ek_veriler' => 'array',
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
        'paletli' => 'Paletli Vinç (Kafes Bomlu)',
        'kule' => 'Kule Vinç',
        'koprulu_tavan' => 'Köprülü / Tavan Vinci',
        'hiyap' => 'Hiyap (Kamyon Üstü Vinç)',
        'teleskopik' => 'Teleskopik Yükleyici (Manitou)',
        'sepetli_vinc' => 'Sepetli Vinç (Araç Üstü Platform)',
        'eklemli_manlift' => 'Eklemli / Teleskopik Manlift (MEWP)',
        'makasli_platform' => 'Makaslı Platform (Scissor Lift)',
    ];

    /** Doğrudan insan kaldırmak üzere üretilmiş EN 280 personel yükseltici makineler. */
    public const PERSONEL_MAKINE_TIPLERI = [
        'sepetli_vinc',
        'eklemli_manlift',
        'makasli_platform',
    ];

    /** Makine tipine göre örnek Kaldırma Grafiği (Yük Diyagramı: R [m] -> Kapasite [kg]). */
    public const VARSAYILAN_YUK_DIYAGRAMLARI = [
        'mobil' => [
            ['yaricap_m' => 4, 'kapasite_kg' => 25000],
            ['yaricap_m' => 8, 'kapasite_kg' => 11500],
            ['yaricap_m' => 12, 'kapasite_kg' => 6800],
            ['yaricap_m' => 16, 'kapasite_kg' => 4300],
            ['yaricap_m' => 20, 'kapasite_kg' => 2800],
            ['yaricap_m' => 24, 'kapasite_kg' => 1800],
        ],
        'paletli' => [
            ['yaricap_m' => 6, 'kapasite_kg' => 45000],
            ['yaricap_m' => 12, 'kapasite_kg' => 24000],
            ['yaricap_m' => 18, 'kapasite_kg' => 14500],
            ['yaricap_m' => 24, 'kapasite_kg' => 9500],
            ['yaricap_m' => 30, 'kapasite_kg' => 6500],
        ],
        'kule' => [
            ['yaricap_m' => 10, 'kapasite_kg' => 8000],
            ['yaricap_m' => 20, 'kapasite_kg' => 5200],
            ['yaricap_m' => 30, 'kapasite_kg' => 3400],
            ['yaricap_m' => 40, 'kapasite_kg' => 2300],
            ['yaricap_m' => 50, 'kapasite_kg' => 1500],
        ],
        'koprulu_tavan' => [
            ['yaricap_m' => 2, 'kapasite_kg' => 10000],
            ['yaricap_m' => 6, 'kapasite_kg' => 10000],
            ['yaricap_m' => 10, 'kapasite_kg' => 10000],
            ['yaricap_m' => 14, 'kapasite_kg' => 10000],
        ],
        'hiyap' => [
            ['yaricap_m' => 4, 'kapasite_kg' => 8000],
            ['yaricap_m' => 8, 'kapasite_kg' => 4200],
            ['yaricap_m' => 12, 'kapasite_kg' => 2400],
            ['yaricap_m' => 16, 'kapasite_kg' => 1400],
        ],
        'teleskopik' => [
            ['yaricap_m' => 3, 'kapasite_kg' => 4000],
            ['yaricap_m' => 6, 'kapasite_kg' => 2500],
            ['yaricap_m' => 9, 'kapasite_kg' => 1500],
            ['yaricap_m' => 12, 'kapasite_kg' => 900],
        ],
        'sepetli_vinc' => [
            ['yaricap_m' => 4, 'kapasite_kg' => 300],
            ['yaricap_m' => 8, 'kapasite_kg' => 280],
            ['yaricap_m' => 12, 'kapasite_kg' => 230],
            ['yaricap_m' => 16, 'kapasite_kg' => 180],
            ['yaricap_m' => 20, 'kapasite_kg' => 120],
        ],
        'eklemli_manlift' => [
            ['yaricap_m' => 2, 'kapasite_kg' => 250],
            ['yaricap_m' => 5, 'kapasite_kg' => 250],
            ['yaricap_m' => 8, 'kapasite_kg' => 230],
            ['yaricap_m' => 11, 'kapasite_kg' => 200],
        ],
        'makasli_platform' => [
            ['yaricap_m' => 4, 'kapasite_kg' => 450],
            ['yaricap_m' => 8, 'kapasite_kg' => 350],
            ['yaricap_m' => 10, 'kapasite_kg' => 320],
            ['yaricap_m' => 12, 'kapasite_kg' => 250],
        ],
    ];

    public const SAPAN_TIPLERI = [
        'polyester_bez' => 'Polyester Bez Sapan (EN 1492)',
        'celik_halat' => 'Çelik Halat Sapan (EN 13414)',
        'zincir' => 'Alaşım Zincir Sapan (EN 818)',
        'travers' => 'Kaldırma Traversi / Kirişi',
    ];

    /** F03 – Rigging Register aksesuar türleri. */
    public const AKSESUAR_TURLERI = [
        'bez_sapan' => 'Polyester Bez Sapan (EN 1492)',
        'celik_halat' => 'Çelik Halat Sapan (EN 13414)',
        'zincir' => 'Alaşım Zincir Sapan (EN 818)',
        'kilit_mapa' => 'Kilit / Mapa (Shackle)',
        'travers' => 'Kaldırma Traversi / Spreader Beam',
        'kanca' => 'Kanca / Özel Kaldırma Aparatı',
    ];

    /** F06.1 – Kaldırılacak parçanın geometrik şekli / yük tipi. */
    public const YUK_SEKILLERI = [
        'kutu_dikdortgen' => 'Standart Kutu / Makine / Pano',
        'celik_kiris_makas' => 'Çelik Kiriş / I-Profil / Çatı Makası',
        'silindir_boru_tank' => 'Silindirik Yük / Boru / Tank',
        'panel_levha' => 'Sandviç Panel / Sac Levha / Paletli Yük',
        'personel_sepeti' => 'Personel Kaldırma Sepeti (F04/F05)',
        'duzensiz_ozel' => 'Düzensiz / Özel Şekil',
    ];

    public const AGIRLIK_MERKEZI_SECENEKLERI = [
        'simetrik' => 'Simetrik / Merkezde',
        'sola_kacik' => 'Sola Kaçık / Eksantrik (Sol Uç Ağır)',
        'saga_kacik' => 'Sağa Kaçık / Eksantrik (Sağ Uç Ağır)',
        'eksantrik' => 'Eksantrik / Kayık (Özel Dengeleme Gerekli)',
        'bilinmiyor' => 'Belirsiz (Deneme Kaldırma ile Doğrulanacak)',
    ];

    public const ZEMIN_TIPLERI = [
        'beton' => 'Betonarme / Endüstriyel Beton Zemin',
        'sikistirilmis_stabilize' => 'Sıkıştırılmış Stabilize / Mıcır',
        'asfalt' => 'Asfalt Kaplama',
        'toprak_yumusak' => 'Toprak / Yumuşak Zemin (Çelik Plaka Zorunlu)',
    ];

    public const ILETISIM_YONTEMLERI = [
        'el_isaretleri' => 'Standart El İşaretleri (Görüş Hattı Açık)',
        'telsiz_ve_el' => 'Telsiz (Özel Kanal) + Standart El İşaretleri',
        'ozel_kanal' => 'Kesintisiz Telsiz İletişimi (Kör Bölge / Yüksek Mesafe)',
    ];

    /** F06 – Doluluk > %75 dışındaki ilave Kritik Kaldırma tetikleyicileri. */
    public const KRITIK_KRITERLER = [
        'enerji_hatti_yakini' => 'Havai enerji hattı / tesisat yakınında çalışma',
        'kor_nokta' => 'Operatör görüş dışı (kör nokta) kaldırma',
        'eksantrik_yuk' => 'Asimetrik / dengesiz yük geometrisi',
        'tehlikeli_yuk' => 'Yanıcı, kimyasal veya hassas/yüksek değerli yük',
        'tandem_ozel' => 'Özel mühendislik / kısıtlı alan kaldırması',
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

    /** F02 – Vinç Operasyon Öncesi Mekanik & Emniyet Cihazı Kontrol Listesi. */
    public const VINC_KONTROL_MADDELERI = [
        'lmi' => 'Yük momenti sınırlayıcı (LMI / aşırı yük göstergesi) faal ve kalibreli',
        'anti_two_block' => 'Üst limit şalteri (Anti-Two-Block) çalışır durumda',
        'kanca_mandali' => 'Kanca bloğu, makaralar ve emniyet mandalı sağlam',
        'halat_tambur' => 'Çelik halatta tel kopması/ezilme yok; tambur sarımı düzgün',
        'hidrolik' => 'Hidrolik hortum, silindir ve bağlantılarda sızıntı/kaçak yok',
        'denge_ayaklari' => 'Denge ayakları tam açık, su terazisi yatay (%1 tolerans içinde)',
        'fren_donus' => 'Yürüyüş, dönüş (slew) ve kaldırma frenleri test edildi',
        'acil_stop' => 'Acil durdurma butonu, korna ve sesli/ışıklı ikazlar faal',
        'anemometre' => 'Rüzgar ölçer (anemometre) ve yük diyagramı kabinde mevcut',
        'yangin_tupu' => 'Kabinde geçerli tarihli yangın söndürme cihazı ve ilk yardım çantası var',
    ];

    /** F05 – Personel Sepeti (Man Basket / Workbox) Kontrol Listesi. */
    public const SEPET_KONTROL_MADDELERI = [
        'sertifika_test' => 'Sepet üretici sertifikası, net ağırlığı ve son periyodik testi mevcut',
        'korkuluk_kapi' => 'Çevre korkulukları (≥110 cm), içe açılan kilitli kapı ve tekmelik sağlam',
        'emniyet_kemeri' => 'Sepetteki her personel paraşüt tipi emniyet kemeriyle ayrı ankraja bağlı',
        'ust_koruma' => 'Düşen cisim tehlikesine karşı üst koruma tavanı mevcut',
        'anti_two_block_sepet' => 'Vinç üst limit şalteri (Anti-Two-Block) ve kontrollü indirme devrede',
        'kapasite_elli' => 'Toplam sepet + personel + ekipman yükü vinç kapasitesinin ≤ %50\'si',
        'ruzgar_yedi' => 'Rüzgar hızı ≤ 7 m/s ve görüş mesafesi tamamen açık',
        'deneme_kurtarma' => 'Boş deneme kaldırma yapıldı; acil kurtarma ekibi ve iletişim hazır',
    ];

    /** Metot Beyanı standart mevzuat ve mühendislik referansları. */
    public const YASAL_REFERANSLAR = [
        '6331 Sayılı İş Sağlığı ve Güvenliği Kanunu',
        'İş Ekipmanlarının Kullanımında Sağlık ve Güvenlik Şartları Yönetmeliği (Ek-III Md. 2.2)',
        'Yapı İşlerinde İş Sağlığı ve Güvenliği Yönetmeliği',
        'TS EN 1492 (Tekstil Sapanlar) · TS EN 13414 (Çelik Halat Sapanlar) · TS EN 818 (Zincir Sapanlar)',
        'BS 7121 / ISO 12480-1 (Vinçlerin Güvenli Kullanımı ve Kaldırma Planlaması)',
    ];

    /** Varsayılan `ek_veriler` şeması (eski kayıtlar dahil her yerde güvenli). */
    public static function varsayilanEkVeriler(string $vincTipi = 'mobil'): array
    {
        $vincKontrol = [];
        foreach (array_keys(self::VINC_KONTROL_MADDELERI) as $k) {
            $vincKontrol[$k] = 'uygun';
        }
        $sepetKontrol = [];
        foreach (array_keys(self::SEPET_KONTROL_MADDELERI) as $k) {
            $sepetKontrol[$k] = 'uygun';
        }

        return [
            'ekipman_foto_yolu' => null,
            'yuk_degerlendirme' => [
                'yuk_sekli' => 'kutu_dikdortgen',
                'yuk_tarifi' => '',
                'uzunluk_m' => '',
                'genislik_m' => '',
                'yukseklik_m' => '',
                'agirlik_merkezi' => 'simetrik',
                'cog_notu' => '',
                'keskin_kenar' => false,
                'kaldirma_noktasi_adedi' => 4,
                'kaldirma_noktasi_durumu' => 'uygun',
                'alis_yaricapi_m' => '',
                'birakis_yaricapi_m' => '',
                'zemin_tipi' => 'beton',
                'takoz_plaka_ebat' => '100 × 100 × 5 cm çelik / sert ahşap dağıtıcı plaka',
                'kritik_kriterler' => [],
            ],
            'yuk_diyagrami' => self::VARSAYILAN_YUK_DIYAGRAMLARI[$vincTipi] ?? self::VARSAYILAN_YUK_DIYAGRAMLARI['mobil'],
            'aksesuar_sicili' => [],
            'vinc_kontrol' => $vincKontrol,
            'metot_beyani' => [
                'amac' => 'Bu Metot Beyanı ve Kaldırma Planı; belirtilen yükün seçili vinç ve sertifikalı kaldırma aksesuarları ile 6331 sayılı Kanun, İş Ekipmanları Yönetmeliği Ek-III ve BS 7121 / ISO 12480-1 kurallarına uygun olarak sıfır kaza hedefiyle kaldırılıp yerleştirilmesini sağlamak amacıyla hazırlanmıştır.',
                'kapsam' => 'Operasyon öncesi saha hazırlığı, vinç kurulumu, aksesuar doğrulaması, deneme kaldırma, yükün taşınması/konumlandırılması, iletişim protokolü ve acil durum müdahale adımlarını kapsar.',
                'iletisim_yontemi' => 'telsiz_ve_el',
                'telsiz_kanali' => 'Kanal 4 (Kaldırma Özel)',
                'atanmis_kisi_ad' => '',
                'uygulama_adimlari' => "1. Operasyon öncesi ekip ile işbaşı (toolbox) konuşması yapılır; görev dağılımı ve durdurma yetkisi teyit edilir.\n2. Kaldırma ve salınım alanı emniyet şeridi/bariyer ile kapatılır; yetkisiz personel alandan çıkarılır.\n3. Vinç kurulumu, denge ayakları, takoz plakaları, su terazisi ve F02 mekanik emniyet cihazları doğrulanır.\n4. F03 aksesuar sicilindeki sapan, kilit ve mapalar görsel kontrolden geçirilir; yük dengeli şekilde bağlanır.\n5. Yük zeminden 20–30 cm kaldırılarak deneme kaldırma (trial lift) yapılır; frenler, denge ve sapan oturması kontrol edilir.\n6. Kılavuz halatlar (tag-line) ile yük kontrol altında tutulur; insan üzerinden geçirilmeden hedef konuma indirilir.\n7. Yük güvenli şekilde oturtulup takozlanmadan sapanlar gevşetilmez; operasyon sonrası saha normale döndürülür.",
                'acil_durum_plani' => 'Ani rüzgar artışı (>14 m/s; personel sepetinde >7 m/s), zemin çökmesi, LMI alarmı veya ekipman arızasında işaretçi/operatör operasyonu derhal durdurur; yük mümkünse kontrollü biçimde zemine indirilir, alan boşaltılır ve 112 / şantiye acil durum ekibi bilgilendirilir.',
            ],
            'personel_sepeti' => [
                'aktif' => false,
                'sepet_seri_no' => '',
                'sepet_agirligi_kg' => 350,
                'kisi_sayisi' => 2,
                'kurtarma_plani' => 'Vinç güç/hidrolik arızası halinde manuel kontrollü indirme valfi veya yedek kurtarma platformu devreye alınır; kurtarma ekibi telsizle sürekli irtibatta kalır.',
                'kontroller' => $sepetKontrol,
            ],
        ];
    }

    /** Kayıtlı `ek_veriler` ile varsayılanları derinlemesine birleştirir. */
    public function ekVeriler(): array
    {
        $v = self::varsayilanEkVeriler((string) ($this->vinc_tipi ?: 'mobil'));
        $m = is_array($this->ek_veriler) ? $this->ek_veriler : [];

        $sonuc = [
            'ekipman_foto_yolu' => is_string($m['ekipman_foto_yolu'] ?? null) && $m['ekipman_foto_yolu'] !== '' ? $m['ekipman_foto_yolu'] : null,
            'yuk_degerlendirme' => array_merge($v['yuk_degerlendirme'], is_array($m['yuk_degerlendirme'] ?? null) ? $m['yuk_degerlendirme'] : []),
            'yuk_diyagrami' => is_array($m['yuk_diyagrami'] ?? null) && count($m['yuk_diyagrami']) > 0
                ? array_values($m['yuk_diyagrami'])
                : $v['yuk_diyagrami'],
            'aksesuar_sicili' => is_array($m['aksesuar_sicili'] ?? null) ? array_values($m['aksesuar_sicili']) : [],
            'vinc_kontrol' => array_merge($v['vinc_kontrol'], is_array($m['vinc_kontrol'] ?? null) ? $m['vinc_kontrol'] : []),
            'metot_beyani' => array_merge($v['metot_beyani'], is_array($m['metot_beyani'] ?? null) ? $m['metot_beyani'] : []),
            'personel_sepeti' => array_merge(
                $v['personel_sepeti'],
                is_array($m['personel_sepeti'] ?? null) ? $m['personel_sepeti'] : [],
                [
                    'kontroller' => array_merge(
                        $v['personel_sepeti']['kontroller'],
                        is_array($m['personel_sepeti']['kontroller'] ?? null) ? $m['personel_sepeti']['kontroller'] : []
                    ),
                ]
            ),
        ];

        // Otomatik F05 engel senkronizasyonu: asılı sepet > %50 ise kapasite_elli her zaman uygun_degil
        $hesap = KaldirmaPlaniHesaplayici::hesapla([
            'vinc_tipi' => $this->vinc_tipi,
            'yuk_agirligi_kg' => $this->yuk_agirligi_kg,
            'dara_agirligi_kg' => $this->dara_agirligi_kg,
            'vinc_kapasitesi_kg' => $this->vinc_kapasitesi_kg,
            'calisma_yaricapi_m' => $this->calisma_yaricapi_m,
            'bom_uzunlugu_m' => $this->bom_uzunlugu_m,
            'kaldirma_yuksekligi_m' => $this->kaldirma_yuksekligi_m,
            'bom_acisi_derece' => $this->bom_acisi_derece,
            'vinc_vize_durumu' => $this->vinc_vize_durumu,
            'sapan_bilgisi' => $this->sapan_bilgisi ?? [],
            'kontrol_listesi' => $this->kontrol_listesi ?? [],
            'ek_veriler' => $sonuc,
        ]);
        if (! empty($hesap['sepet_kontroller_etkin'])) {
            $sonuc['personel_sepeti']['kontroller'] = $hesap['sepet_kontroller_etkin'];
        }

        return $sonuc;
    }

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
                'ek_veriler' => $plan->ek_veriler ?? [],
            ]);

            $plan->toplam_yuk_kg = $hesap['toplam_yuk_kg'];
            $plan->doluluk_orani = $hesap['doluluk_orani'];
            $plan->risk_seviyesi = $hesap['risk_seviyesi'];
            $plan->kaldirma_sinifi = $hesap['kaldirma_sinifi'];
            $plan->bom_acisi_derece = $hesap['bom_acisi_derece'];
            $plan->sapan_bilgisi = $hesap['sapan'];

            // F05 otomatik engel senkronizasyonu: personel sepetinde kapasite/rüzgar ihlali varsa 'uygun' kaydedilemez
            if (! empty($hesap['sepet_kontroller_etkin']) && is_array($plan->ek_veriler)) {
                $ekGuncel = $plan->ek_veriler;
                $ekGuncel['personel_sepeti']['kontroller'] = $hesap['sepet_kontroller_etkin'];
                $plan->ek_veriler = $ekGuncel;
            }

            if (! array_key_exists($plan->durum, self::DURUMLAR)) {
                $plan->durum = 'taslak';
            }

            // Kesin güvenlik kilidi: > %100 dolulukta (Personel Sepetinde > %50) plan onaylanamaz.
            if ($plan->durum === 'onaylandi' && $hesap['kaldirma_yasak']) {
                $limit = (int) $hesap['maks_izinli_doluluk'];
                throw new InvalidArgumentException("Doluluk oranı %{$limit} sınırını aştığı için kaldırma planı \"Onaylandı\" olarak kaydedilemez.");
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
            'ek_veriler' => $this->ek_veriler ?? [],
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
