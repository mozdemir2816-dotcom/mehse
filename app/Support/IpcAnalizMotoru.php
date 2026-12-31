<?php

namespace App\Support;

use App\Models\AcilDurumPlani;
use App\Models\Calisan;
use App\Models\CalisanTemsilcisiSecimi;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\KurulToplantisi;
use App\Models\OrtamOlcumu;
use App\Models\RiskDegerlendirmesi;
use App\Models\TatbikatTutanagi;
use Illuminate\Support\Carbon;

/**
 * 6331 Sayılı Kanun m.26 İdari Para Cezası (İPC) Analiz & Projeksiyon Motoru (Faz 3.1).
 *
 * - 8 kategoride 34 ceza maddesi (26/1-a .. 26/1-o, kişi başı çarpan istisnası, Seveso dahil)
 * - 2026 tarifesi ve 2027 (%27,83 YDO) tahmini anahtarı
 * - 3 aylık ve 6 aylık katlanan ceza projeksiyonu + %25 peşin ödeme indirimi + 15 gün itiraz notu
 * - "Önce Neyi Kapatmalı?" öncelik sıralaması
 * - Firmanın mevcut MEHSE kayıtlarından otomatik eksik tarama
 */
class IpcAnalizMotoru
{
    public const YDO_2027_ORANI = 0.2783;

    public const PESIN_INDIRIM_ORANI = 0.25;

    /** 8 Kategori */
    public const KATEGORILER = [
        'isg_hizmetleri' => '1. İSG Hizmetleri & Görevlendirme',
        'risk_onleme' => '2. Risk Değerlendirmesi & Önleme',
        'acil_durum' => '3. Acil Durumlar, Yangın & Tahliye',
        'kaza_bildirim' => '4. İş Kazası & Meslek Hastalığı Bildirimi',
        'saglik_gozetimi' => '5. Sağlık Gözetimi & Muayeneler',
        'egitim_katilim' => '6. Çalışan Eğitimi, Bilgilendirme & Katılım',
        'kurul_denetim' => '7. İSG Kurulu, Koordinasyon & Durdurma',
        'seveso_yonetmelik' => '8. Seveso (BEKRA) & Alt Yönetmelikler',
    ];

    /**
     * 6331 s.K. m.26 — 34 Ceza Maddesi (2026 baz TL tutarları).
     *
     * Alanlar:
     *  - kategori: 8 kategoriden biri
     *  - madde: 6331 kanun fıkra referansı
     *  - baslik: kısa ihlal başlığı
     *  - baz_2026: 2026 temel TL tutarı
     *  - devam_2026: (opsiyonel) devam eden her ay farklı tutarsa (örn. RD 1,5x)
     *  - aylik: her ay tekrarlar mı?
     *  - kisi_basi: etkilenen çalışan sayısıyla çarpılır mı?
     *  - carpan_istisnasi: 6331 m.26/2 tehlike+çalışan çarpanı uygulanmaz mı?
     *  - oneri: hızlı kapatma eylemi
     */
    public const MADDELER = [
        // 1. İSG Hizmetleri (4)
        'igu_gorevlendirmeme' => [
            'kategori' => 'isg_hizmetleri',
            'madde' => '6331 m.26/1-b (m.6)',
            'baslik' => 'İş Güvenliği Uzmanı (İGU) görevlendirmemek',
            'baz_2026' => 88663,
            'aylik' => true,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'İSG-KATİP üzerinden derhal İGU ataması/OSGB sözleşmesi yapın.',
        ],
        'hekim_gorevlendirmeme' => [
            'kategori' => 'isg_hizmetleri',
            'madde' => '6331 m.26/1-b (m.6)',
            'baslik' => 'İşyeri Hekimi görevlendirmemek',
            'baz_2026' => 88663,
            'aylik' => true,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'İSG-KATİP üzerinden işyeri hekimi atamasını tamamlayın.',
        ],
        'dsp_gorevlendirmeme' => [
            'kategori' => 'isg_hizmetleri',
            'madde' => '6331 m.26/1-b (m.6)',
            'baslik' => 'Diğer Sağlık Personeli (DSP) görevlendirmemek (Çok Tehlikeli ≥10)',
            'baz_2026' => 44324,
            'aylik' => true,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Çok tehlikeli sınıfta 10+ çalışan için DSP ataması yapın (tam süreli hekim yoksa).',
        ],
        'isgb_ekipman_eksik' => [
            'kategori' => 'isg_hizmetleri',
            'madde' => '6331 m.26/1-b (m.6/1-b,c)',
            'baslik' => 'İSG hizmetleri için araç-gereç, mekân ve işbirliği sağlamamak',
            'baz_2026' => 26588,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Revir / İSGB oda ve temel çalışma donanımını temin edip tutanakla kayıt altına alın.',
        ],

        // 2. Risk Değerlendirmesi & Önleme (4)
        'risk_degerlendirmesi_yok' => [
            'kategori' => 'risk_onleme',
            'madde' => '6331 m.26/1-ç (m.10/1)',
            'baslik' => 'Risk değerlendirmesi yapmamak veya yenilememek',
            'baz_2026' => 53195,
            'devam_2026' => 79793,
            'aylik' => true,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Risk Sihirbazı ile ekibi kurup güncel risk değerlendirmesini imzalayın.',
        ],
        'risk_kontrol_olcum_yok' => [
            'kategori' => 'risk_onleme',
            'madde' => '6331 m.26/1-ç (m.10/4)',
            'baslik' => 'Risk değerlendirmesi için gerekli kontrol, ölçüm ve araştırmaları yapmamak',
            'baz_2026' => 26588,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Gerekli ortam ölçümlerini akredite laboratuvara yaptırıp RD raporuna ekleyin.',
        ],
        'genel_yukumluluk_ihlal' => [
            'kategori' => 'risk_onleme',
            'madde' => '6331 m.26/1-a (m.4/1-a,b)',
            'baslik' => 'İşverenin genel İSG önleme ve denetim yükümlülüğüne uymamak',
            'baz_2026' => 35465,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Açık saha DÖF bulgularını kapatıp Onaylı Deftere işleyin.',
        ],
        'kkd_temin_etmeme' => [
            'kategori' => 'risk_onleme',
            'madde' => '6331 m.26/1-a (m.4/1-a)',
            'baslik' => 'Gerekli KKD temin etmemek veya kullanımını denetlememek',
            'baz_2026' => 35465,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'KKD zimmetlerini tamamlayıp imzalı teslim formlarını arşivleyin.',
        ],

        // 3. Acil Durumlar, Yangın & Tahliye (4)
        'adep_yok' => [
            'kategori' => 'acil_durum',
            'madde' => '6331 m.26/1-d (m.11)',
            'baslik' => 'Acil Durum Eylem Planı (ADEP) hazırlamamak / güncellememek',
            'baz_2026' => 17721,
            'aylik' => true,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'ADEP ve EK-7 tahliye krokisini oluşturup işverene onaylatın.',
        ],
        'acil_ekip_eksik' => [
            'kategori' => 'acil_durum',
            'madde' => '6331 m.26/1-d (m.11)',
            'baslik' => 'Yeterli sayıda acil durum destek elemanı (söndürme/kurtarma/koruma/ilkyardım) görevlendirmemek',
            'baz_2026' => 17721,
            'aylik' => true,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Acil Durum Ekipleri ve Yetkinlik Matrisinden eksik destek elemanlarını atayın.',
        ],
        'tatbikat_yapmama' => [
            'kategori' => 'acil_durum',
            'madde' => '6331 m.26/1-d (m.11)',
            'baslik' => 'Periyodik yangın / acil durum tatbikatı yapmamak (ADHY 31.12.2026)',
            'baz_2026' => 17721,
            'aylik' => true,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Yangın tatbikatını yıllık periyotta yapıp fotoğraflı Tatbikat Tutanağı düzenleyin.',
        ],
        'ciddi_tehlike_tahliye_ihlal' => [
            'kategori' => 'acil_durum',
            'madde' => '6331 m.26/1-d (m.12)',
            'baslik' => 'Ciddi ve yakın tehlike halinde tahliye düzenlemesi yapmamak',
            'baz_2026' => 17721,
            'aylik' => true,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Acil çıkış yollarını, toplanma alanını ve tahliye krokilerini görünür şekilde asın.',
        ],

        // 4. İş Kazası & Meslek Hastalığı Bildirimi (4)
        'kaza_kayit_tutmama' => [
            'kategori' => 'kaza_bildirim',
            'madde' => '6331 m.26/1-e (m.14/1)',
            'baslik' => 'İş kazaları ve meslek hastalıklarının kaydını tutmamak / incelememek',
            'baz_2026' => 26588,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Tüm kazaları Kaza İnceleme & Kök Neden Raporu modülüne işleyin.',
        ],
        'kaza_sgk_bildirmeme' => [
            'kategori' => 'kaza_bildirim',
            'madde' => '6331 m.26/1-e (m.14/2)',
            'baslik' => 'İş kazasını / meslek hastalığını 3 iş günü içinde SGK\'ya bildirmemek',
            'baz_2026' => 35465,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'İş kazası öğrenildiği andan itibaren 3 iş günü içinde e-SGK bildirimini tamamlayın.',
        ],
        'ramak_kala_incelememe' => [
            'kategori' => 'kaza_bildirim',
            'madde' => '6331 m.26/1-e (m.14/1-b)',
            'baslik' => 'Ramak kala olayları inceleyip rapor düzenlememek',
            'baz_2026' => 26588,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'QR Ramak Kala bildirim noktaları kurup kayıtları DÖF\'e dönüştürün.',
        ],
        'saglik_sunucusu_bildirmeme' => [
            'kategori' => 'kaza_bildirim',
            'madde' => '6331 m.26/1-e (m.14/4)',
            'baslik' => 'Sağlık hizmeti sunucusunun iş kazası / meslek hastalığı bildirimini 10 gün içinde yapmaması',
            'baz_2026' => 35465,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => true,
            'oneri' => 'Sevk edilen iş kazası vakalarının SGK bildirim teyidini takip edin.',
        ],

        // 5. Sağlık Gözetimi & Muayeneler (4)
        'saglik_muayenesi_yok' => [
            'kategori' => 'saglik_gozetimi',
            'madde' => '6331 m.26/1-f (m.15/1)',
            'baslik' => 'Çalışanlara işe giriş / periyodik sağlık muayenesi yaptırmamak (kişi başı)',
            'baz_2026' => 17721,
            'aylik' => false,
            'kisi_basi' => true,
            'carpan_istisnasi' => true,
            'oneri' => 'Eksik/geçmiş EK-2 muayenelerini tamamlatın (PTW blokaj kapısıyla takip edilir).',
        ],
        'tehlikeli_is_raporsuz' => [
            'kategori' => 'saglik_gozetimi',
            'madde' => '6331 m.26/1-f (m.15/2)',
            'baslik' => 'Tehlikeli / çok tehlikeli sınıfta sağlık raporu olmadan çalıştırmak (kişi başı)',
            'baz_2026' => 17721,
            'aylik' => false,
            'kisi_basi' => true,
            'carpan_istisnasi' => true,
            'oneri' => 'İşe başlamadan önce EK-2 işe uygunluk raporu alınmadan fiili çalışma başlatmayın.',
        ],
        'saglik_maliyet_yansitma' => [
            'kategori' => 'saglik_gozetimi',
            'madde' => '6331 m.26/1-f (m.15/4)',
            'baslik' => 'Sağlık gözetimi maliyetini çalışana yansıtmak',
            'baz_2026' => 17721,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Tüm zorunlu tetkik ve muayene giderlerini işveren bütçesinden karşılayın.',
        ],
        'saglik_gizlilik_ihlal' => [
            'kategori' => 'saglik_gozetimi',
            'madde' => '6331 m.26/1-f (m.15/5)',
            'baslik' => 'Sağlık muayenesi verilerinin gizliliğini (KVKK) ihlal etmek',
            'baz_2026' => 17721,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Klinik tahlil ve EK-2 notlarını yalnız İşyeri Hekimi yetkisinde tutun.',
        ],

        // 6. Çalışan Eğitimi, Bilgilendirme & Katılım (5)
        'temel_egitim_yok' => [
            'kategori' => 'egitim_katilim',
            'madde' => '6331 m.26/1-ğ (m.17/1–2)',
            'baslik' => 'Çalışanlara temel İSG eğitimi vermemek / yenilememek (kişi başı)',
            'baz_2026' => 7193,
            'aylik' => false,
            'kisi_basi' => true,
            'carpan_istisnasi' => true,
            'oneri' => 'Yüz yüze veya Uzaktan Eğitim modülüyle eksik temel İSG eğitimlerini tamamlatın.',
        ],
        'mesleki_egitim_myk_yok' => [
            'kategori' => 'egitim_katilim',
            'madde' => '6331 m.26/1-ğ (m.17/3)',
            'baslik' => 'Tehlikeli/çok tehlikeli işte mesleki eğitim / MYK belgesiz çalıştırmak (kişi başı)',
            'baz_2026' => 7193,
            'aylik' => false,
            'kisi_basi' => true,
            'carpan_istisnasi' => true,
            'oneri' => 'Yetkinlik Matrisinden MYK/mesleki belgesi eksik personeli sınav/belgelendirmeye yönlendirin.',
        ],
        'calisan_bilgilendirmeme' => [
            'kategori' => 'egitim_katilim',
            'madde' => '6331 m.26/1-g (m.16)',
            'baslik' => 'Çalışanları riskler, haklar ve acil durumlar hakkında bilgilendirmemek (kişi başı)',
            'baz_2026' => 17721,
            'aylik' => false,
            'kisi_basi' => true,
            'carpan_istisnasi' => true,
            'oneri' => 'İşe başlama bilgilendirme tutanaklarını ve risk/ADEP duyurularını imzalatın.',
        ],
        'calisan_gorus_almama' => [
            'kategori' => 'egitim_katilim',
            'madde' => '6331 m.26/1-h (m.18)',
            'baslik' => 'Çalışanların İSG konularında görüşünü almamak / katılımını sağlamamak',
            'baz_2026' => 17721,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Risk değerlendirmesi ve kurul toplantılarına çalışan temsilcisini dahil edin.',
        ],
        'calisan_temsilcisi_yok' => [
            'kategori' => 'egitim_katilim',
            'madde' => '6331 m.26/1-i (m.20)',
            'baslik' => 'Çalışan temsilcisi seçmemek veya atamamak',
            'baz_2026' => 17721,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Çalışan Temsilcisi Seçimi modülünden seçim tutanağı ve atama yazısı düzenleyin.',
        ],

        // 7. İSG Kurulu, Koordinasyon & İşin Durdurulması (5)
        'isg_kurulu_kurmama' => [
            'kategori' => 'kurul_denetim',
            'madde' => '6331 m.26/1-j (m.22)',
            'baslik' => '50+ çalışanlı işyerinde İSG Kurulu kurmamak / toplamamak',
            'baz_2026' => 35465,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'İSG Kurulu üyelerini atayıp periyodik kurul toplantı tutanaklarını imzalatın.',
        ],
        'kurul_karari_uygulamama' => [
            'kategori' => 'kurul_denetim',
            'madde' => '6331 m.26/1-j (m.22/1)',
            'baslik' => 'İSG Kurulu tarafından alınan kararları uygulamamak',
            'baz_2026' => 35465,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Kurul kararlarını termin ve sorumlu atayarak DÖF takibine bağlayın.',
        ],
        'koordinasyon_saglamama' => [
            'kategori' => 'kurul_denetim',
            'madde' => '6331 m.26/1-k (m.23)',
            'baslik' => 'Aynı çalışma alanında alt işveren / birden fazla işveren koordinasyonunu sağlamamak',
            'baz_2026' => 88663,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Taşeron Yönetimi modülünden koordinasyon protokolü ve belge kapısı uygulayın.',
        ],
        'denetim_engelleme' => [
            'kategori' => 'kurul_denetim',
            'madde' => '6331 m.26/1-l (m.24/2)',
            'baslik' => 'İş müfettişinin ölçüm, inceleme ve belge talebini engellemek',
            'baz_2026' => 88663,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Dijital İSG Dosyası & Teftiş ZIP paketini denetime hazır bulundurun.',
        ],
        'is_durdurma_ihlal' => [
            'kategori' => 'kurul_denetim',
            'madde' => '6331 m.26/1-m (m.25)',
            'baslik' => 'İşin durdurulması kararına rağmen izinsiz çalışmaya devam etmek',
            'baz_2026' => 177335,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => true,
            'oneri' => 'Durdurma gerekçesi giderilip resmi mühür kaldırılmadan kesinlikle çalışma başlatmayın.',
        ],

        // 8. Seveso (BEKRA) & Alt Yönetmelikler (4)
        'bkop_hazirlamama' => [
            'kategori' => 'seveso_yonetmelik',
            'madde' => '6331 m.26/1-n (m.29)',
            'baslik' => 'Büyük Kaza Önleme Politikası (BKÖP) belgesi hazırlamamak (Seveso Alt Seviye)',
            'baz_2026' => 886688,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => true,
            'oneri' => 'BEKRA bildirimini yapıp BKÖP belgesini hazırlayın.',
        ],
        'guvenlik_raporu_yok' => [
            'kategori' => 'seveso_yonetmelik',
            'madde' => '6331 m.26/1-n (m.29)',
            'baslik' => 'Güvenlik Raporu hazırlamadan faaliyete geçmek (Seveso Üst Seviye)',
            'baz_2026' => 1418704,
            'aylik' => false,
            'kisi_basi' => false,
            'carpan_istisnasi' => true,
            'oneri' => 'Üst seviyeli kuruluşlarda Bakanlık onaylı Güvenlik Raporu olmadan işletmeye açmayın.',
        ],
        'ekipman_periyodik_yok' => [
            'kategori' => 'seveso_yonetmelik',
            'madde' => '6331 m.26/1-o (m.30)',
            'baslik' => 'İş ekipmanlarının periyodik kontrolünü yaptırmamak (EK-III — her ay)',
            'baz_2026' => 17721,
            'aylik' => true,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'Süresi geçen vinç, basınçlı kap, elektrik/topraklama kontrollerini EKİPNET kayıtlı kişiye yaptırın.',
        ],
        'ortam_olcumu_yok' => [
            'kategori' => 'seveso_yonetmelik',
            'madde' => '6331 m.26/1-o (m.30)',
            'baslik' => 'İş hijyeni ortam ölçümlerini (gürültü/toz/kimyasal/aydınlatma) yaptırmamak',
            'baz_2026' => 17721,
            'aylik' => true,
            'kisi_basi' => false,
            'carpan_istisnasi' => false,
            'oneri' => 'İSGÜM yetkili laboratuvarla ortam ölçümlerini planlayıp Ortam Ölçümleri modülüne kaydedin.',
        ],
    ];

    /** 6331 m.26/2 kademeli tehlike sınıfı × çalışan sayısı çarpanı */
    public static function carpan(?string $tehlikeSinifi, int $calisanSayisi): float
    {
        $n = max(1, $calisanSayisi);
        $sinif = in_array($tehlikeSinifi, ['az_tehlikeli', 'tehlikeli', 'cok_tehlikeli'], true)
            ? $tehlikeSinifi
            : 'tehlikeli';

        if ($n < 10) {
            return match ($sinif) {
                'az_tehlikeli' => 1.0,
                'tehlikeli' => 1.25,
                default => 1.5,
            };
        }

        if ($n < 50) {
            return match ($sinif) {
                'az_tehlikeli' => 1.0,
                'tehlikeli' => 1.5,
                default => 2.0,
            };
        }

        return match ($sinif) {
            'az_tehlikeli' => 1.5,
            'tehlikeli' => 2.0,
            default => 3.0,
        };
    }

    public static function ydoOrani2027(): float
    {
        return max(0.0, (float) config('isg_ipc.ydo_orani_2027', self::YDO_2027_ORANI));
    }

    public static function pesinIndirimOrani(): float
    {
        return max(0.0, min(1.0, (float) config('isg_ipc.pesin_indirim_orani', self::PESIN_INDIRIM_ORANI)));
    }

    /**
     * Seçilen İPC maddeleri için tam finansal analiz, 3/6 aylık projeksiyon ve "Önce Neyi Kapatmalı?" sıralaması.
     *
     * @param  array<int, string>  $seciliKodlar
     * @param  array<string, int>  $kisiSayilari  madde_kodu => etkilenen kişi sayısı (kişi başı maddeler için)
     * @param  array<string, int>  $aySayilari    madde_kodu => devam eden ay sayısı (aylık maddeler için, varsayılan 1)
     */
    public static function hesapla(
        ?string $tehlikeSinifi,
        int $calisanSayisi,
        array $seciliKodlar,
        array $kisiSayilari = [],
        int $tarifeYili = 2026,
        array $aySayilari = [],
    ): array {
        $n = max(1, $calisanSayisi);
        $carpan = static::carpan($tehlikeSinifi, $n);
        $ydoOrani = static::ydoOrani2027();
        $pesinOrani = static::pesinIndirimOrani();
        $ydoCarpan = $tarifeYili >= 2027 ? (1.0 + $ydoOrani) : 1.0;

        $kodlar = array_values(array_unique(array_filter(
            $seciliKodlar,
            fn ($k) => is_string($k) && array_key_exists($k, self::MADDELER),
        )));

        $kalemler = [];
        $ilkAyToplam = 0.0;
        $seciliSureToplam = 0.0;
        $aylikTekrarlayanToplam = 0.0;
        $ucAylikToplam = 0.0;
        $altiAylikToplam = 0.0;

        foreach ($kodlar as $kod) {
            $m = self::MADDELER[$kod];
            $etkinCarpan = $m['carpan_istisnasi'] ? 1.0 : $carpan;
            $kisi = $m['kisi_basi'] ? max(1, (int) ($kisiSayilari[$kod] ?? 1)) : 1;
            $ay = $m['aylik'] ? max(1, min(36, (int) ($aySayilari[$kod] ?? 1))) : 1;

            $birimIlk = round($m['baz_2026'] * $ydoCarpan * $etkinCarpan, 2);
            $birimDevam = round(($m['devam_2026'] ?? $m['baz_2026']) * $ydoCarpan * $etkinCarpan, 2);

            $ilkAy = round($birimIlk * $kisi, 2);
            $aylikDevam = $m['aylik'] ? round($birimDevam * $kisi, 2) : 0.0;
            $seciliSure = $m['aylik'] && $ay > 1 ? round($ilkAy + ($aylikDevam * ($ay - 1)), 2) : $ilkAy;
            $ucAy = $m['aylik'] ? round($ilkAy + ($aylikDevam * 2), 2) : $ilkAy;
            $altiAy = $m['aylik'] ? round($ilkAy + ($aylikDevam * 5), 2) : $ilkAy;

            $ilkAyToplam += $ilkAy;
            $seciliSureToplam += $seciliSure;
            $aylikTekrarlayanToplam += $aylikDevam;
            $ucAylikToplam += $ucAy;
            $altiAylikToplam += $altiAy;

            $kalemler[] = [
                'kod' => $kod,
                'kategori' => $m['kategori'],
                'kategori_etiket' => self::KATEGORILER[$m['kategori']] ?? $m['kategori'],
                'madde' => $m['madde'],
                'baslik' => $m['baslik'],
                'aylik' => (bool) $m['aylik'],
                'ay_sayisi' => $ay,
                'kisi_basi' => (bool) $m['kisi_basi'],
                'kisi_sayisi' => $kisi,
                'carpan_istisnasi' => (bool) $m['carpan_istisnasi'],
                'etkin_carpan' => $etkinCarpan,
                'ilk_ay_tl' => $ilkAy,
                'secili_sure_tl' => $seciliSure,
                'aylik_devam_tl' => $aylikDevam,
                'uc_ay_tl' => $ucAy,
                'alti_ay_tl' => $altiAy,
                'oneri' => $m['oneri'],
            ];
        }

        // "Önce Neyi Kapatmalı?" sıralaması: aylık tekrarlayan yüksekliği, ardından 6 aylık toplam
        $oncelikSirali = $kalemler;
        usort($oncelikSirali, function (array $a, array $b): int {
            if ($a['aylik'] !== $b['aylik']) {
                return $b['aylik'] <=> $a['aylik'];
            }

            return [$b['alti_ay_tl'], $b['ilk_ay_tl']] <=> [$a['alti_ay_tl'], $a['ilk_ay_tl']];
        });

        return [
            'tarife_yili' => $tarifeYili >= 2027 ? 2027 : 2026,
            'ydo_orani_yuzde' => $tarifeYili >= 2027 ? round($ydoOrani * 100, 2) : 0.0,
            'tehlike_sinifi' => $tehlikeSinifi ?: 'tehlikeli',
            'calisan_sayisi' => $n,
            'kademeli_carpan' => $carpan,
            'secili_sayisi' => count($kalemler),
            'ilk_ay_toplam_tl' => round($ilkAyToplam, 2),
            'secili_sure_toplam_tl' => round($seciliSureToplam, 2),
            'pesin_ilk_ay_tl' => round($ilkAyToplam * (1.0 - $pesinOrani), 2),
            'pesin_secili_sure_tl' => round($seciliSureToplam * (1.0 - $pesinOrani), 2),
            'aylik_tekrarlayan_tl' => round($aylikTekrarlayanToplam, 2),
            'uc_aylik_toplam_tl' => round($ucAylikToplam, 2),
            'alti_aylik_toplam_tl' => round($altiAylikToplam, 2),
            'kalemler' => $kalemler,
            'once_neyi_kapatmali' => $oncelikSirali,
            'itiraz_notu' => 'Kabahatler Kanunu m.17/6 ve m.27 gereği idari para cezası tebliğ tarihinden itibaren 15 gün içinde Sulh Ceza Hakimliğine itiraz edilebilir veya 15 gün içinde peşin ödeme halinde %25 indirim uygulanır.',
            'yasal_uyari' => (string) config('isg_ipc.yasal_uyari', 'Bilgilendirme amaçlıdır; kesin idari para cezası tutarı Çalışma ve Sosyal Güvenlik Bakanlığı / SGK denetim ve tebligat süreçleriyle belirlenir.'),
        ];
    }

    /**
     * Firmanın mevcut MEHSE kayıtlarını (RD, ADEP, Tatbikat, Kurul, Temsilci, İGU/İH,
     * Ekipman, Ortam Ölçümü, Eğitim & Muayene eksikleri) tarayıp İPC maddelerini otomatik doldurur.
     *
     * @return array{secili: array<int, string>, kisi_sayilari: array<string, int>, tespit_ozetleri: array<int, string>}
     */
    public static function firmadanOtomatikDoldur(Firma $firma, ?Carbon $referans = null): array
    {
        $bugun = ($referans ?? Carbon::today())->copy()->startOfDay();
        $secili = [];
        $kisiSayilari = [];
        $tespitler = [];

        $calisanSayisi = max(
            (int) ($firma->calisan_sayisi ?? 0),
            Calisan::query()->where('firma_id', $firma->id)->where('aktif', true)->count(),
        );

        // 1) İGU / İşyeri Hekimi ataması
        if (! $firma->igu_id && ! $firma->igu_hizmeti_yok) {
            $secili[] = 'igu_gorevlendirmeme';
            $tespitler[] = 'Firma kartında İGU ataması bulunmuyor.';
        }
        if (! $firma->isyeri_hekimi_id && ! $firma->hekim_hizmeti_yok) {
            $secili[] = 'hekim_gorevlendirmeme';
            $tespitler[] = 'Firma kartında İşyeri Hekimi ataması bulunmuyor.';
        }
        if ($firma->tehlike_sinifi === 'cok_tehlikeli' && $calisanSayisi >= 10 && ! $firma->dsp_id && ! $firma->tam_sureli_hekim && ! $firma->dsp_hizmeti_yok) {
            $secili[] = 'dsp_gorevlendirmeme';
            $tespitler[] = 'Çok tehlikeli sınıfta 10+ çalışan için DSP ataması eksik.';
        }

        // 2) Risk Değerlendirmesi
        $sonRd = RiskDegerlendirmesi::query()->where('firma_id', $firma->id)->latest('rapor_tarihi')->first();
        if (! $sonRd || ($sonRd->gecerlilik_tarihi && $sonRd->gecerlilik_tarihi->lt($bugun))) {
            $secili[] = 'risk_degerlendirmesi_yok';
            $tespitler[] = $sonRd ? 'Risk değerlendirmesinin geçerlilik süresi dolmuş.' : 'Kayıtlı risk değerlendirmesi yok.';
        }

        // 3) ADEP
        $adep = AcilDurumPlani::query()->where('firma_id', $firma->id)->first();
        if (! $adep || ($adep->gecerlilik_tarihi && $adep->gecerlilik_tarihi->lt($bugun))) {
            $secili[] = 'adep_yok';
            $tespitler[] = $adep ? 'Acil Durum Eylem Planı süresi dolmuş.' : 'Kayıtlı Acil Durum Eylem Planı yok.';
        }

        // 4) Tatbikat (ADHY 31.12.2026: son 12 ayda yangın tatbikatı)
        $sonTatbikat = TatbikatTutanagi::query()
            ->where('firma_id', $firma->id)
            ->whereIn('durum', TatbikatTutanagi::YAPILMIS)
            ->latest('tatbikat_tarihi')
            ->first();
        if (! $sonTatbikat || ! $sonTatbikat->tatbikat_tarihi || $sonTatbikat->tatbikat_tarihi->lt($bugun->copy()->subYear())) {
            $secili[] = 'tatbikat_yapmama';
            $tespitler[] = 'Son 12 ay içinde yapılmış tatbikat tutanağı bulunmuyor.';
        }

        // 5) Çalışan Temsilcisi
        if ($calisanSayisi >= 2 && ! CalisanTemsilcisiSecimi::query()->where('firma_id', $firma->id)->exists()) {
            $secili[] = 'calisan_temsilcisi_yok';
            $tespitler[] = 'Çalışan temsilcisi seçim kaydı bulunmuyor.';
        }

        // 6) İSG Kurulu (50+ çalışan)
        if ($calisanSayisi >= 50 && ! KurulToplantisi::query()->where('firma_id', $firma->id)->exists()) {
            $secili[] = 'isg_kurulu_kurmama';
            $tespitler[] = '50+ çalışanlı işyerinde İSG Kurulu toplantı kaydı yok.';
        }

        // 7) Süresi geçmiş iş ekipmanı periyodik kontrolü
        $gecikmisEkipman = IsEkipmani::query()
            ->where('firma_id', $firma->id)
            ->where('aktif', true)
            ->whereNotNull('sonraki_vize_tarihi')
            ->whereDate('sonraki_vize_tarihi', '<', $bugun->toDateString())
            ->count();
        if ($gecikmisEkipman > 0) {
            $secili[] = 'ekipman_periyodik_yok';
            $tespitler[] = "{$gecikmisEkipman} iş ekipmanının periyodik kontrol süresi dolmuş.";
        }

        // 8) Ortam Ölçümü
        if (! OrtamOlcumu::query()->where('firma_id', $firma->id)->exists()) {
            $secili[] = 'ortam_olcumu_yok';
            $tespitler[] = 'Kayıtlı ortam ölçümü (iş hijyeni) raporu bulunmuyor.';
        }

        // 9) Eğitimi eksik/geçmiş çalışan sayısı (kişi başı)
        $egitimEksik = IsIzinUygunlukKontrol::egitimEksikVeyaGecmisSorgusu(
            Calisan::query()->where('firma_id', $firma->id)->where('aktif', true),
            $bugun,
        )->count();
        if ($egitimEksik > 0) {
            $secili[] = 'temel_egitim_yok';
            $kisiSayilari['temel_egitim_yok'] = $egitimEksik;
            $tespitler[] = "{$egitimEksik} çalışanın temel İSG eğitimi eksik/süresi dolmuş.";
        }

        // 10) Sağlık muayenesi eksik/geçmiş çalışan sayısı (kişi başı, KVKK-güvenli)
        $muayeneEksik = IsIzinUygunlukKontrol::muayeneEksikVeyaGecmisSorgusu(
            Calisan::query()->where('firma_id', $firma->id)->where('aktif', true),
            $bugun,
        )->count();
        if ($muayeneEksik > 0) {
            $secili[] = 'saglik_muayenesi_yok';
            $kisiSayilari['saglik_muayenesi_yok'] = $muayeneEksik;
            $tespitler[] = "{$muayeneEksik} çalışanın periyodik sağlık muayenesi eksik/süresi dolmuş.";
        }

        return [
            'secili' => array_values(array_unique($secili)),
            'kisi_sayilari' => $kisiSayilari,
            'tespit_ozetleri' => $tespitler,
        ];
    }

    public static function tl(float $tutar): string
    {
        return number_format($tutar, 0, ',', '.').' ₺';
    }
}
