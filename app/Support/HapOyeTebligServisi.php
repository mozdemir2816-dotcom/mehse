<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * T.C. Sağlık Bakanlığı HAP Hazırlama Kılavuzu v2 (Bölüm 2, Bölüm 4, EK 1-A İşAT,
 * EK 1-B SOP ve EK 1-C Formlar) esas alınarak 10 OYE yöneticisi için olaya özel
 * görev, doldurulacak form listesi, WhatsApp/E-posta özeti ve resmi imzalı PDF
 * tebliğ föyü üretir.
 */
class HapOyeTebligServisi
{
    /**
     * Bursa Şehir Hastanesi HAP Word planındaki EK 1-C form adları (Word esas alınır).
     *
     * @var array<string, string>
     */
    public const FORM_ADLARI = [
        'Form-01' => 'HAP Organizasyon Görevlendirme Formu',
        'Form-02' => 'Brifing Formu',
        'Form-03' => 'Olay Bildirim Formu',
        'Form-04' => 'Operasyon Kayıt Formu',
        'Form-05' => 'Tesis Sistemleri Durum Formu',
        'Form-06' => 'Olay Eylem Planı Standart Formu',
        'Form-07' => 'Olay Eylem Planı Takip Kayıt Formu',
        'Form-08' => 'Hastane Giriş Kayıt Formu',
        'Form-09' => 'Hasta Dosyası Formu',
        'Form-10' => 'Hasta Takip Listesi Formu',
        'Form-11' => 'Hastane Olay İstatistik Formu',
        'Form-12' => 'Hasta Son Durum Listesi Formu',
        'Form-13' => 'Durum Rapor (İdari Birimler) Formu',
        'Form-14' => 'Durum Raporu (Yataklı Servis İçin) Formu',
        'Form-15' => 'Hasta Eşyası Teslim Formu',
        'Form-16' => 'Mevcut Personel Kayıt Formu',
        'Form-17' => 'Göreve Gelen Personel Kayıt Formu',
        'Form-18' => 'Personel Mesai Tablosu Formu',
        'Form-19' => 'Afet Eylem Planı İş Güvenliği Analiz Formu',
        'Form-20' => 'Alanda Personel Görevlendirme Takip Formu',
        'Form-21' => 'Alana Malzeme (Demirbaş, İlaç, Tıbbi Sarf vb.) Gönderme Takip Formu',
        'Form-22' => 'İlaç, Tıbbi Sarf, Demirbaş vb. Talep Formu',
        'Form-23' => 'Malzeme Takip Formu',
        'Form-24' => 'Operasyonel Alanlar Formu',
        'Form-25' => 'Finans Yönetimi Kayıt Formu',
        'Form-26' => 'Lojistik Yönetimi Kayıt Formu',
        'Form-27' => 'Hastane Yönetimi Kayıt Formu',
        'Form-28' => 'Bilgi Yönetimi Genel Takip Formu',
        'Form-29' => 'Hastane İçinde Bilgi Paylaşımı Takip Formu',
        'Form-30' => 'Sağlık Yetkilileriyle Bilgi Paylaşımı Takip Formu',
        'Form-31' => 'Psikososyal Risk Analizi Formu',
        'Form-32' => 'Afet ve Acil Durum Sonlandırma Formu',
        'Form-33' => 'Hastane Afet ve Acil Durum Müdahale Planı Rapor Formu',
        'Form-34' => 'Diyaliz Bilgisi Formu',
        'Form-35' => 'Hastane Yatak-Oda Bilgisi Formu',
        'Form-41' => 'Firmalar ve Kritik Tedarikçiler Takip Formu',
        'Form-42' => 'HAP Yönetim Ekibi İletişim Formu',
        'Form-46' => 'HAP Yılı Tatbikat Rapor Formu',
        'Form-47' => 'Afet ve Acil Durum Rehberi',
        'Form-48' => 'Yapısal Risklerin Azaltılması Uygulama Bilgi Formu',
        'Form-49' => 'Yapısal Olmayan Risklerin Azaltılması Formu',
    ];

    /** Form satırı: adı Word EK 1-C'den alınır; "not" parantez içinde bağlam ekler. */
    private static function form(string $kod, string $zaman, string $not = '', bool $zorunlu = false): array
    {
        $ad = self::FORM_ADLARI[$kod] ?? $kod;

        return [
            'kod' => $kod,
            'ad' => $not !== '' ? "{$ad} ({$not})" : $ad,
            'zaman' => $zaman,
            'durum' => $zorunlu ? 'HAP planında zorunlu' : 'Önerilen',
        ];
    }

    /**
     * Kişinin Word EK 1-A İşAT'ındaki "kullanılacak formlar" listesi.
     *
     * @param  list<int>  $numaralar
     * @param  array<int, string>  $zamanlar
     * @return list<array{kod: string, ad: string, zaman: string}>
     */
    private static function isatFormlari(array $numaralar, array $zamanlar = []): array
    {
        $varsayilan = [
            1 => 'OYM açılışında', 2 => 'Her brifingde', 3 => 'Derhal (olay bildiriminde)', 4 => 'Sürekli',
            5 => 'İlk 30 dk & periyodik', 6 => 'Her operasyonel dönem başı', 7 => 'Dönem içi', 8 => 'Sürekli',
            9 => 'Hasta kabulünde', 10 => 'Sürekli', 11 => 'Periyodik', 12 => 'Sevk/taburcuda', 13 => 'Periyodik',
            14 => 'Periyodik', 15 => 'Eşya tesliminde', 16 => 'İlk 30 dk', 17 => 'Personel gelişinde',
            18 => 'Vardiya bazlı', 19 => 'Her OEP döneminde', 20 => 'Sürekli', 21 => 'Her sevkte', 22 => 'Talep anında',
            23 => 'Sürekli', 25 => 'Sürekli', 26 => 'Sürekli', 28 => 'Sürekli', 29 => 'Her iç bilgi paylaşımında',
            30 => 'Her dış bildirimde', 32 => 'Olay bitiminde', 33 => 'Olay sonrası', 35 => 'Periyodik',
            47 => 'Referans', 48 => 'Olay sonrası', 49 => 'Olay sonrası',
        ];
        $liste = [];
        foreach ($numaralar as $n) {
            $kod = 'Form-'.str_pad((string) $n, 2, '0', STR_PAD_LEFT);
            $liste[] = [
                'kod' => $kod,
                'ad' => self::FORM_ADLARI[$kod] ?? $kod,
                'zaman' => $zamanlar[$n] ?? ($varsayilan[$n] ?? 'Gerektiğinde'),
            ];
        }

        return $liste;
    }

    /**
     * Olay senaryoları. SOP numaraları Bursa Şehir Hastanesi HAP Word planı EK 1-B dizinine,
     * seviyeler Word Bölüm 5.1 (olay seviyesi 1–4) ve 5.3'e (AMP aktivasyon seviyesi I–III) göredir.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function senaryolar(): array
    {
        return [
            'tumu' => [
                'ad' => 'Tam Tebliğ Dosyası (Tüm Senaryolar)',
                'renk_kodu' => 'Tüm Renk Kodları · Olay Seviyesi 1–4 / AMP Seviye I–III',
                'ozet' => 'AMP aktivasyonu (SOP 2–3) ile birlikte Deprem, Yangın, Sel/Su Baskını, KBRN, Tahliye, İş Sürekliliği ve Pandemi senaryolarının tamamını tek tebliğ dosyasında içerir.',
                'ozel_soplar' => ['SOP-1', 'SOP-2', 'SOP-3', 'SOP-9', 'SOP-10', 'SOP-15', 'SOP-18'],
                'ozel_formlar' => [],
                'hap_notlari' => [],
            ],
            'deprem' => [
                'ad' => 'Deprem & Kitlesel Yaralanma',
                'renk_kodu' => 'Mor Kod (AMP Aktivasyonu, SOP 41) · Olay Seviyesi 3–4',
                'ozet' => 'Yapısal hasar tespiti, artçı sarsıntı güvenliği, hastane afet triyaj alanının açılması, toplu yaralı kabulü ve gerekirse kısmi/tam tahliye yönetimi.',
                'ozel_soplar' => ['SOP-26 (Deprem)', 'SOP-41 (Mor Kod)', 'SOP-1 (Kapasite Değerlendirme)', 'SOP-2 (AMP Aktivasyon - Alarm)', 'SOP-3 (OYE/OYM/AMP Aktivasyonu)', 'SOP-4 (Afet Triyaj Alanı & Hasta Nakli)', 'SOP-5 (Tıbbi Triyaj)', 'SOP-17 (Ölü ve Kayıplar)', 'SOP-18 (Teknik Bakım & Kritik Ekipman)'],
                'ozel_formlar' => [
                    self::form('Form-03', 'İlk 15 dk', '112-KKM\'ye faks', true),
                    self::form('Form-05', 'İlk 30 dk', 'Hasar tespiti'),
                    self::form('Form-11', 'Saatlik'),
                    self::form('Form-14', 'İlk 1 saat & 6 saatte bir'),
                ],
                'hap_notlari' => ['Form-3 doldurularak 112-KKM\'ye faks çekilir (HAP Plan 6.5).'],
            ],
            'yangin' => [
                'ad' => 'Hastane İçi Yangın',
                'renk_kodu' => 'Kırmızı Kod (SOP 45) · Olay Seviyesi 2–4',
                'ozet' => 'Kırmızı Kod aktivasyonu, yangın söndürme/kurtarma müdahalesi, duman izolasyonu, medikal gaz/elektrik kesme kararı, yatay/dikey tahliye ve İtfaiye (112) koordinasyonu.',
                'ozel_soplar' => ['SOP-21 (Hastane İçi Yangın)', 'SOP-45 (Kırmızı Kod)', 'SOP-2 (AMP Aktivasyon - Alarm)', 'SOP-3 (OYE/OYM/AMP Aktivasyonu)', 'SOP-15 (Güvenlik)', 'SOP-18 (Teknik Bakım & Kritik Ekipman)', 'SOP-23 (Tesis Tahliyesi)'],
                'ozel_formlar' => [
                    self::form('Form-03', 'Derhal', '112 İtfaiye / SAKOM', true),
                    self::form('Form-05', 'İlk 30 dk', 'Yangın/gaz/elektrik'),
                    self::form('Form-14', 'Tahliye anında', 'Tahliye durumu'),
                    self::form('Form-19', 'İlk 1 saat'),
                ],
                'hap_notlari' => [],
            ],
            'sel' => [
                'ad' => 'Sel / Su Baskını',
                'renk_kodu' => 'Su Baskını Acil Durumu · Olay Seviyesi 2–3',
                'ozet' => 'Hastane çevresinde sel riski oluşturacak göl/baraj yoktur; risk iç veya dış kaynaklı su baskınıdır. En riskli alanlar bodrum ve zemin kattır: arşiv, depolar, röntgen, kalorifer dairesi, mutfak, pano odası, çamaşırhane ve zemin kat poliklinikler (HAP Plan 7).',
                'ozel_soplar' => ['SOP-27 (Sel Su Baskını)', 'SOP-18 (Teknik Bakım & Kritik Ekipman)', 'SOP-23 (Tesis Tahliyesi — üst katlara)', 'SOP-16 (Temizlik / Atık)', 'SOP-29 (Hastane Su Yokluğu — gelişirse)'],
                'ozel_formlar' => [
                    self::form('Form-03', 'Derhal', '112-SAKOM-KKM\'ye faks', true),
                    self::form('Form-05', 'İlk 30 dk', 'Su, kanalizasyon, elektrik'),
                    self::form('Form-22', 'İhtiyaç anında', 'Temiz su, pompa, ekipman'),
                    self::form('Form-24', 'Alan değişiminde', 'Alternatif hizmet alanları'),
                ],
                'hap_notlari' => [
                    'Form-3 doldurularak 112-SAKOM-KKM\'ye faks çekilir (HAP Plan 7.4).',
                    'Hastaların tahliyesi gerekiyorsa üst katlara tahliye edilir (HAP Plan 7.6.2).',
                    'Birim dışında güvenli alana götürülen evrak ve cihazlar için tutanak hazırlanır (HAP Plan 7.6.2).',
                    'İrtibat: 1087 Güvenlik, 6060 Teknik Birim, 1021 Otomasyon (HAP Plan 7.5–7.6.2).',
                    'Saha ekipleri (HAP Plan 7.4): Arama-Kurtarma ve Koruma — toplanma, önce canlıları sonra malzeme/doküman kurtarma, su girişine bariyer; Söndürme — gaz vanası, elektrik şalteri, kapı ve pencereleri kapatma; Haberleşme — (0) ve 112\'ye haber; İlk Yardım — yaralılara müdahale.',
                ],
            ],
            'kbrn' => [
                'ad' => 'Kimyasal / Biyolojik / Radyolojik / Nükleer (KBRN)',
                'renk_kodu' => 'Turuncu Kod (SOP 43) · Olay Seviyesi 2–4',
                'ozet' => 'Hastane giriş izolasyonu, KBRN Dekontaminasyon Ünitesi aktivasyonu, KKE kullanımı, kontamine hasta/atık yönetimi ve AFAD KBRN / UMKE koordinasyonu.',
                'ozel_soplar' => ['SOP-22 (Kimyasal Olaylarda Hasta Yönetimi)', 'SOP-22.1 (Dekontaminasyon)', 'SOP-43 (Turuncu Kod)', 'SOP-5 (Tıbbi Triyaj)', 'SOP-15 (Güvenlik / Giriş İzolasyonu)', 'SOP-16 (Kontamine Atık)'],
                'ozel_formlar' => [
                    self::form('Form-03', 'Derhal', 'SAKOM / AFAD KBRN', true),
                    self::form('Form-08', 'Sürekli', 'İzole giriş'),
                    self::form('Form-15', 'Dekontaminasyonda', 'Kontamine eşya'),
                    self::form('Form-19', 'İlk 30 dk', 'KKE / maruziyet'),
                ],
                'hap_notlari' => [],
            ],
            'tahliye' => [
                'ad' => 'Kısmi veya Tam Hastane Tahliyesi',
                'renk_kodu' => 'Mor / Kırmızı Kod · Olay Seviyesi 3–4',
                'ozet' => 'Yatay/dikey tahliye sırası (önce yürüyebilenler, sonra tekerlekli sandalye/yürüteçle hareket edebilenler, en son yatağa bağımlı ve yaşam destekli hastalar), hasta takip kayıtları ve 112 KKM ile sevk koordinasyonu.',
                'ozel_soplar' => ['SOP-23 (Tesis Tahliyesi)', 'SOP-23-1…23-8 (A–E Blok, CORE Yoğun Bakım, FTR, YGAP Tahliyesi)', 'SOP-6 (Acil Servis & Hasta Nakli)', 'SOP-15 (Güvenlik / Trafik)', 'SOP-34 (Erken Taburcu)'],
                'ozel_formlar' => [
                    self::form('Form-10', 'Tahliye boyunca'),
                    self::form('Form-12', 'Sevk anında', 'Sevk/taburcu'),
                    self::form('Form-14', 'Tahliye öncesi/sonrası'),
                    self::form('Form-20', 'Tahliye süresince'),
                ],
                'hap_notlari' => [],
            ],
            'is_surekliligi' => [
                'ad' => 'İş Sürekliliği Kesintisi (Elektrik / Su / O₂ / HBYS)',
                'renk_kodu' => 'Kritik Sistem Kesintisi · Olay Seviyesi 2–3',
                'ozet' => 'Jeneratör/UPS geçişi, medikal gaz/O₂ tüp desteği, HBYS kesintisinde manuel kağıt kayıt düzeni ve ertelenebilir işlemlerin durdurulması.',
                'ozel_soplar' => ['SOP-24 (İş Sürekliliğinin Etkilendiği Durumlar)', 'SOP-9 (Bilgi Yönetimi)', 'SOP-18 (Teknik Bakım & Kritik Ekipman)', 'SOP-29 (Hastane Su Yokluğu)', 'SOP-31 (Siber Saldırı)', 'SOP-32 (Bilgi Güvenliği / SBYS)'],
                'ozel_formlar' => [
                    self::form('Form-05', 'İlk 15 dk & 2 saatte bir', 'Elektrik/su/O₂/HBYS'),
                    self::form('Form-13', '2 saatte bir'),
                    self::form('Form-22', 'Derhal', 'Ekipman/yakıt/tüp'),
                    self::form('Form-34', 'İlk 30 dk', 'Su/elektrik kesintisi'),
                ],
                'hap_notlari' => [],
            ],
            'pandemi' => [
                'ad' => 'Pandemi / Bulaşıcı Hastalık Salgını',
                'renk_kodu' => 'Salgın Yönetimi · Olay Seviyesi 2–4',
                'ozet' => 'İzolasyon odaları ve kohort alanlarının açılması, KKE stoğu, enfeksiyon sürveyansı, elektif vakaların ertelenmesi ve çalışan sağlığı/psikososyal destek.',
                'ozel_soplar' => ['SOP-25 (Pandemi)', 'SOP-5 (Tıbbi Triyaj)', 'SOP-11 (Eczane)', 'SOP-12 (Laboratuvar & Kan Merkezi)', 'SOP-13 (Psikososyal Destek)'],
                'ozel_formlar' => [
                    self::form('Form-11', 'Günlük', 'Günlük vaka/YBÜ'),
                    self::form('Form-24', 'Alan açılışında', 'Kohort/izolasyon servisleri'),
                    self::form('Form-30', 'Günlük'),
                    self::form('Form-31', 'Haftalık'),
                ],
                'hap_notlari' => [],
            ],
        ];
    }

    /**
     * Kılavuz v2 Bölüm 2.2 ve EK 1-A (İşAT) uyarınca 10 OYE yöneticisinin temel görev,
     * yelek rengi, İşAT adımları, zorunlu formları ve olaya özel görevleri.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function oyeProfilleri(): array
    {
        return [
            'OYE-01' => [
                'yelek' => 'Gri / Siyah (Yönetim)',
                'yelek_hex' => '#334155',
                'rapor_makami' => 'İl Sağlık Müdürü / İl SAKOM',
                'ozet' => 'Hastane Olay Yönetim Merkezini (OYM) organize eder ve yönetir; acil müdahaleden sonlandırmaya kadar tüm stratejik direktifleri verir ve Olay Eylem Planını (OEP) onaylar.',
                'ilk_eylemler' => [
                    'Olay seviyesini (1–4) değerlendir; AMP aktivasyon seviyesini (Seviye I–III) ilan et ve OYM\'nin açılması talimatını ver. Seviye I\'i Acil Servis sorumlu hekimi açar; Seviye II ve III\'e yalnız OYE karar verir (HAP 5.1, 5.3).',
                    'Görev yeleğini (Gri/Siyah) giy, OYE üyelerini başlangıç brifingine çağır ve pozisyon görevlendirmelerini onayla (Form-01).',
                    'İlk durum özetini ve stratejik hedefleri belirle (Form-02), İl SAKOM / 112 KKM bildirimini doğrula (Form-03).',
                ],
                'devam_eden_eylemler' => [
                    'Her operasyonel dönem için Planlama Şefi tarafından hazırlanan Olay Eylem Planını (Form-06) incele ve onayla.',
                    'Kapasite artırımı, elektif ameliyat/poliklinik erteleme, erken taburcu veya tahliye kararlarını ver.',
                    'Basın/medya açıklamalarını (Halkla İlişkiler üzerinden) ve acil harcama/satınalma limitlerini (Finans Şefi) onayla.',
                ],
                'sonlandirma' => [
                    'Tehlike geçtiğinde AMP sonlandırma kararını ilan et (Form-32) ve kademeli normalleşmeyi başlat.',
                    'Faaliyet Sonrası Değerlendirme Toplantısını yap, HAP Müdahale Raporunu (Form-33) onaylayarak İl Sağlık Müdürlüğüne gönder.',
                ],
                'temel_formlar' => self::isatFormlari([1, 2]),
                'senaryo_gorevleri' => [
                    'deprem' => [
                        'Hızlı hasar tespit raporu (Form-05) gelmeden hasarlı bloklara hasta alınmasını yasakla; gerekirse Alternatif OYM\'yi aktive et.',
                        'Hastane Afet Triyaj Alanının açılması ve 6 hastane afet timinin (UMKE timleri, EK 4-N; Yönetmelik Md. 19) devreye alınması talimatını ver.',
                        'Yatak kapasitesini %5 (+72 afet yatağı) artır ve erken taburcu / elektif vaka iptali kararını duyur.',
                    ],
                    'yangin' => [
                        'Kırmızı Kod aktivasyonunu doğrula, 112 İtfaiye çağrısını ve Kırmızı Kod/Söndürme ekibinin müdahalesini teyit et.',
                        'İtfaiye amiri ve İSG/Altyapı Sorumlusunun görüşüyle etkilenen katta yatay veya dikey tahliye kararını ver.',
                        'Gerekli görülmesi halinde ilgili blokta elektrik ve medikal gaz vanalarının kesilmesi onayını ver.',
                    ],
                    'sel' => [
                        'OYE\'yi topla, müdahale yönetimini üstlen ve gerekli emniyet tedbirlerinin alınmasını emret (HAP Plan 7.3).',
                        'Su miktarı hastaneye büyük zarar verecek düzeydeyse alarm verdir; acil hasta müdahalesi dışında işlerin bırakılması ve suyun içeri girmesini engelleme (kanal/set) çalışması talimatını ver.',
                        'Elektrik çarpma riskine karşı elektriklerin elektrik bakım sorumlularınca kesilmesini ve gerekirse hastaların üst katlara tahliyesini onayla; su yokluğu gelişirse SOP-29\'u devreye al.',
                        'Kanal açma/su boşaltma için gerekirse itfaiyeden yardım istenmesini onayla; Form-3\'ün 112-SAKOM-KKM\'ye gönderildiğini teyit et.',
                    ],
                    'kbrn' => [
                        'Turuncu Kod (KBRN) ilan et; Acil Servis girişlerini kontrol altına alarak kontamine hastaların KBRN Dekontaminasyon Ünitesine yönlendirilmesini emret.',
                        'Personel güvenliği için KKE olmadan müdahale yasağı koy (İSG Sorumlusu ile birlikte).',
                        'AFAD KBRN ve İl SAKOM\'dan ek dekontaminasyon/antidot desteği talep et.',
                    ],
                    'tahliye' => [
                        'Kısmi veya tam tahliye kararını resmi olarak ilan et (Form-04\'e saat/dakika ile kaydet).',
                        'İl SAKOM ve 112 KKM ile koordineli olarak kritik hastaların (YBÜ/Ameliyathane) sevk edileceği alıcı hastaneleri onayla.',
                        'Tüm hastaların Form-10 ve Form-12 ile kimliklendirilerek sevk edildiğini denetle.',
                    ],
                    'is_surekliligi' => [
                        'Kesinti süresine göre elektif ameliyat, poliklinik ve görüntüleme hizmetlerinin ertelenmesi kararını ver.',
                        '72 saatlik jeneratör yakıtı, su ve oksijen yeterliliğini saatlik raporlat (Form-05).',
                        'HBYS kesintisinde manuel kağıt kayıt/reçete prosedürüne geçiş talimatını ver.',
                    ],
                    'pandemi' => [
                        'Kohort/izolasyon servisleri ve izolasyon odalarının açılması kararını onayla (Form-24).',
                        'Enfeksiyon Kontrol Komitesi ve Tıbbi-Teknik Danışma Kurulu önerisiyle ziyaretçi kısıtlaması ve vardiya planını uygula.',
                        'Günlük vaka/YBÜ doluluk verilerinin İl Sağlık Müdürlüğüne bildirilmesini onayla (Form-30).',
                    ],
                ],
            ],
            'OYE-02' => [
                'yelek' => 'Gri / Siyah (Yönetim)',
                'yelek_hex' => '#334155',
                'rapor_makami' => 'HAP Başkanı',
                'ozet' => 'HAP Başkanı tarafından onaylanan bilgilerin personel, hasta yakınları, toplum ve medyaya doğru, tek elden ve KVKK\'ya uygun iletilmesini sağlar.',
                'ilk_eylemler' => [
                    'Medya/Basın Bilgilendirme Alanını (Başhekimlik Camlı İdari Toplantı Salonu) hazırla ve basın mensuplarının klinik alanlara girmesini önle.',
                    'HAP Başkanından onaylı ilk bilgi notunu al (Form-02) ve hasta yakını bilgilendirme noktasını kur.',
                    'Bilgi paylaşım takip kayıtlarını başlat (Form-28, Form-29).',
                ],
                'devam_eden_eylemler' => [
                    'Hastane içi tüm birimlere düzenli personel brifingi ve durum duyurularını yayınla (Form-29).',
                    'İl Sağlık Müdürlüğü Basın Birimi ile koordineli basın açıklaması taslaklarını HAP Başkanına onayla (Yönetmelik Md. 16/5).',
                    'Sosyal medya ve yanlış bilgi/dezenformasyon takibini yaparak HAP Başkanına raporla.',
                ],
                'sonlandirma' => [
                    'AMP sonlandırma ve rutin hizmete dönüş duyurusunu iç ve dış paydaşlara ilet.',
                    'Tüm basın bültenleri ve bilgilendirme kayıtlarını Dokümantasyon Sorumlusuna teslim et (Form-04, Form-28).',
                ],
                'temel_formlar' => self::isatFormlari([4, 29]),
                'senaryo_gorevleri' => [
                    'deprem' => ['Hasta yakınlarına güvenli toplanma alanında bilgi ver; teyitsiz ölü/yaralı sayısı paylaşımını engelle.'],
                    'yangin' => ['Panik önleyici anons metinlerini HAP Başkanı onayıyla yayınla; basın mensuplarını güvenli mesafede tut.'],
                    'sel' => ['Paniği önleyici duyuruları yap; sel/su baskınını ve etkilenen giriş/poliklinik yönlendirmelerini personel ve hasta yakınlarına duyur (HAP Plan 7.5).'],
                    'kbrn' => ['Kontaminasyon ve karantina kurallarını net, panik yaratmayan dille duyur; kimyasal madde adını teyit olmadan açıklama.'],
                    'tahliye' => ['Sevk edilen hastaların hangi hastanelere nakledildiğine dair (KVKK uyumlu) danışma masası oluştur.'],
                    'is_surekliligi' => ['Randevu/poliklinik ertelemelerini ve alternatif başvuru kanallarını halka ve personele bildir.'],
                    'pandemi' => ['Ziyaretçi yasağı, maske/izolasyon kuralları ve koruyucu sağlık mesajlarını düzenli yayınla.'],
                ],
            ],
            'OYE-03' => [
                'yelek' => 'Gri / Siyah (Yönetim)',
                'yelek_hex' => '#334155',
                'rapor_makami' => 'HAP Başkanı',
                'ozet' => 'Hasta, personel ve ziyaretçilere yönelik mevcut/olası tehlikeleri izler, KKE kullanımını denetler; hayatı tehdit eden durumlarda HAP Başkanı onayıyla operasyonu durdurmaya yetkilidir.',
                'ilk_eylemler' => [
                    'Olay bölgesinde hızlı iş güvenliği risk değerlendirmesi yap (Form-19) ve güvenli/güvensiz alanları belirle.',
                    'Müdahale personelinin uygun KKE (baret, maske, koruyucu tulum, eldiven, görev yeleği) kullanımını kontrol et.',
                    'Tehlikeli/yıkılma/elektrik/kimyasal riskli alanlara girişi derhal sınırla ve HAP Başkanına raporla.',
                ],
                'devam_eden_eylemler' => [
                    'Her Olay Eylem Planı (Form-06) için İş Güvenliği Analizini (Form-19) güncelle.',
                    'Çalışan yaralanmaları, mesleki maruziyetler ve yorgunluk/vardiya güvenliğini izle.',
                    'Tıbbi/tehlikeli atık ve kesici-delici alet güvenliğini denetle.',
                ],
                'sonlandirma' => [
                    'İyileştirme ve enkaz/hasar temizliği sırasında güvenli çalışma koşullarını onayla.',
                    'Tüm İSG bulgularını ve olay içi iş kazası kayıtlarını raporla (Form-04, Form-19).',
                ],
                'temel_formlar' => self::isatFormlari([2, 4, 5, 19, 29, 32, 33, 48, 49]),
                'senaryo_gorevleri' => [
                    'deprem' => ['Artçı sarsıntı ve yapısal olmayan devrilme risklerini denetle; güvenli toplanma alanlarının güvenliğini onayla.'],
                    'yangin' => ['Duman zehirlenmesi riskini izle; eğitimsiz personelin alev içine girmesini engelle; kaçış yollarını açık tut.'],
                    'sel' => ['Su basan alanlarda elektrik çarpması, boğulma, kimyasal ve kanalizasyon kaynaklı maruziyet riskine karşı giriş yasağı koy; tahliye sonrası dezenfeksiyon ve hijyen sağlanmadan alanın kullanılmasına izin verme (HAP Plan 7.5, 7.6.3).'],
                    'kbrn' => ['Sıcak/ılık/soğuk zon sınırlarını ve Seviye C/B KKE giyme-çıkarma kurallarını sıkı denetle.'],
                    'tahliye' => ['Tahliye güzergahlarının engelsizliğini, sedye/asansör kullanım yasağını (yangın/depremde) denetle.'],
                    'is_surekliligi' => ['Jeneratör egzoz/yakıt güvenliği ve karanlık alan aydınlatma güvenliğini kontrol et.'],
                    'pandemi' => ['N95/FFP3, tulum, siperlik uygunluğu ve çalışan maruziyet/temas takibini yürüt.'],
                ],
            ],
            'OYE-04' => [
                'yelek' => 'Gri / Siyah (Yönetim)',
                'yelek_hex' => '#334155',
                'rapor_makami' => 'HAP Başkanı',
                'ozet' => 'Biyolojik, kimyasal, radyolojik/nükleer, klinik yönetim, hukuk, pediatri ve tıbbi etik alanlarında HAP Başkanına ve bölüm şeflerine uzman danışmanlık verir.',
                'ilk_eylemler' => [
                    'Olayın türüne göre gerekli uzman danışmanları (KBRN, Enfeksiyon, Klinik, Hukuk, Pediatri, Etik) OYM\'ye çağır.',
                    'Klinik önceliklendirme, triyaj protokolleri ve özellikli hasta grupları (YBÜ, yenidoğan, diyaliz, onkoloji) için bilimsel görüş oluştur.',
                ],
                'devam_eden_eylemler' => [
                    'Tedavi kapasitesi zorlandığında tıbbi etik, kaynak paylaşımı ve sevk önceliklendirme kriterlerini belirle.',
                    'Adli olgular, kanıt korunması ve hukuki sorumluluklar konusunda HAP Başkanına danışmanlık ver.',
                ],
                'sonlandirma' => [
                    'Tıbbi müdahale etkinliğini ve klinik dersleri faaliyet sonrası rapora (Form-33) ekle.',
                ],
                'temel_formlar' => self::isatFormlari([4, 29]),
                'senaryo_gorevleri' => [
                    'deprem' => ['Crush (ezilme) sendromu, diyaliz ihtiyacı ve masif transfüzyon klinik protokollerini devreye al.'],
                    'yangin' => ['İnhalasyon yanığı, karbonmonoksit zehirlenmesi ve yanık merkezi sevk kriterlerini yönet.'],
                    'sel' => ['Su kaynaklı enfeksiyon, tetanoz profilaksisi ve su deposu mikrobiyolojik/kimyasal analiz onayını ver.'],
                    'kbrn' => ['Etken tespiti, antidot protokolleri, dekontaminasyon süresi ve radyasyon güvenliği danışmanlığı sağla.'],
                    'tahliye' => ['Ventilatöre bağlı YBÜ, yenidoğan ve ameliyattaki hastaların tıbbi tahliye sırasını belirle.'],
                    'is_surekliligi' => ['Diyaliz, kan bankası soğuk zinciri ve yaşam destek cihazlarının kesinti klinik risklerini yönet.'],
                    'pandemi' => ['Vaka tanımları, izolasyon/kohort algoritmaları ve güncel Bilim Kurulu rehber uyumunu sağla.'],
                ],
            ],
            'OYE-05' => [
                'yelek' => 'Gri / Siyah (Yönetim)',
                'yelek_hex' => '#334155',
                'rapor_makami' => 'HAP Başkanı',
                'ozet' => 'İl SAKOM, 112 KKM, AFAD, İtfaiye, Emniyet, Belediye, diğer hastaneler ve dış paydaş temsilcileriyle resmi bilgi akışını ve koordinasyonu yürütür.',
                'ilk_eylemler' => [
                    'İl SAKOM, 112 KKM ve ilgili dış kurumlarla iletişimi kur; ilk olay bildirimini (Form-03) gönder.',
                    'Hastanemize gelen dış kurum temsilcilerini karşıla ve OYM ile bağlantılarını sağla (Form-01).',
                    'Sağlık yetkilileriyle bilgi paylaşım kaydını başlat (Form-30).',
                ],
                'devam_eden_eylemler' => [
                    'Hasta sevk/kabul kapasitesini (boş yatak, YBÜ, ameliyathane) İl SAKOM ve 112 KKM\'ye periyodik bildir (Form-30).',
                    'Dış kaynaklı malzeme, ambulans, güvenlik, su/yakıt, jeneratör veya personel destek taleplerini resmi kanallardan ilet.',
                    'Protokol yapılan komşu hastanelerle (EK 4-H) hasta/kaynak paylaşımını koordine et.',
                ],
                'sonlandirma' => [
                    'AMP sonlandırmasını tüm dış paydaşlara ve İl SAKOM\'a bildir (Form-30, Form-32).',
                ],
                'temel_formlar' => self::isatFormlari([3, 4, 8, 11, 17, 29, 30, 47]),
                'senaryo_gorevleri' => [
                    'deprem' => ['İl SAKOM, AFAD ve UMKE ile hasta dağılımı ve saha desteği koordinasyonunu kesintisiz yürüt.'],
                    'yangin' => ['112 İtfaiye, Emniyet (trafik/çevre) ve 112 KKM (ambulans sevk) ile anlık temas kur.'],
                    'sel' => ['Sel uyarısı alındığında OYE\'yi ve Lojistik Şefini uyar (HAP Plan 7.6.1).', 'AFAD ve BUSKİ ile irtibata geç, gerekirse itfaiyeden yardım iste; Form-3\'ü doldurarak 112-SAKOM-KKM\'ye faks çek (HAP Plan 7.3–7.4).'],
                    'kbrn' => ['AFAD KBRN ekipleri, İl Sağlık KBRN birimi ve kolluk kuvvetleriyle sıcak alan/sevk koordinasyonu yap.'],
                    'tahliye' => ['112 KKM üzerinden hasta alacak hastanelerin yatak teyidini ve ambulans planlamasını yönet.'],
                    'is_surekliligi' => ['UEDAŞ, BUSKİ, Bursagaz, yakıt ve tıbbi gaz tedarikçileriyle (Form-41) acil müdahale koordinasyonu yap.'],
                    'pandemi' => ['İl Sağlık Müdürlüğü Halk Sağlığı ve Kamu Hastaneleri Başkanlıklarıyla günlük sürveyans koordinasyonu sağla.'],
                ],
            ],
            'OYE-06' => [
                'yelek' => 'Gri / Siyah (Yönetim)',
                'yelek_hex' => '#334155',
                'rapor_makami' => 'HAP Başkanı',
                'ozet' => 'OYM\'nin fiziksel açılışını, haberleşme/form/ekipman hazırlığını, OYE çağrısını ve tüm OYM toplantı/talimat kayıtlarını yönetir.',
                'ilk_eylemler' => [
                    'OYM\'yi (FTR Binası 2. Klinik Kat veya hasarlıysa Alternatif OYM) 15 dk içinde aktif hale getir; telsiz, bilgisayar, yazıcı, beyaz tahta ve basılı formları hazırla.',
                    'OYE Asil/Yedek üyelerini telefon/telsiz/SMS ile göreve çağır ve katılımı Form-01\'e işle.',
                    'Görev yeleklerini ve İşAT (Eylem Kartları) klasörlerini ilgili yöneticilere teslim et.',
                ],
                'devam_eden_eylemler' => [
                    'OYM toplantı notlarını, HAP Başkanı talimatlarını ve zaman damgalı kararları Form-04\'e kaydet.',
                    'Gelen-giden tüm resmi faks, e-posta, EBYS ve telefon bildirimlerini kayıt altında tut (Form-28).',
                ],
                'sonlandirma' => [
                    'Tüm birimlerden dönen formları topla, arşivle ve Form-33 (HAP Rapor Formu) taslağını oluştur.',
                    'OYM ekipman ve görev yeleklerini kontrol ederek bir sonraki olaya hazır halde teslim al.',
                ],
                'temel_formlar' => self::isatFormlari([3, 4, 5, 6, 7, 11, 13, 14, 29]),
                'senaryo_gorevleri' => [
                    'deprem' => ['Ana OYM hasarlıysa Alternatif OYM\'yi ve yedek USB/basılı HAP klasörünü derhal devreye al.'],
                    'yangin' => ['Kırmızı Kod anons saatini, kat/blok bilgisini ve tahliye karar saatlerini dakika dakika kaydet.'],
                    'sel' => ['Sel uyarısı, alarm, elektrik kesimi ve tahliye kararlarının saatlerini Form-4\'e kaydet; etkilenen birimlerin durum raporlarını topla.', 'Birim dışına taşınan evrak ve cihaz tutanaklarını toplayıp arşivle.'],
                    'kbrn' => ['KBRN çağrı zincirini aktive et, dekontaminasyon ünitesi açılış saatini kaydet.'],
                    'tahliye' => ['Tahliye edilen servislerin hasta sayılarını ve sevk dökümlerini OYM tahtasında konsolide et.'],
                    'is_surekliligi' => ['HBYS/elektrik kesintisinde basılı kağıt form setlerini tüm kliniklere dağıt.'],
                    'pandemi' => ['Günlük komisyon toplantı tutanaklarını ve resmi üst yazıları takip et.'],
                ],
            ],
            'OYE-07' => [
                'yelek' => 'Kırmızı (Operasyon)',
                'yelek_hex' => '#dc2626',
                'rapor_makami' => 'HAP Başkanı',
                'ozet' => 'Tıbbi bakım, afet triyajı, yoğun bakım, ameliyathane, altyapı, güvenlik, KBRN ve psikososyal destek dahil tüm saha müdahale operasyonlarını yönetir.',
                'ilk_eylemler' => [
                    'HAP Başkanından brifing al, kırmızı görev yeleğini giy ve bağlı 6 birim sorumlusunu (Tıbbi Bakım, Altyapı, Güvenlik, Alan, KBRN, Psikososyal) aktive et.',
                    'Acil Servis, YBÜ, Ameliyathane ve Afet Triyaj Alanının başlangıç kapasite değerlendirmesini al (SOP-1, Form-14).',
                    'Altyapı Sorumlusundan Tesis Sistemleri Durum Formunu (Form-05) talep et ve HAP Başkanına sun.',
                ],
                'devam_eden_eylemler' => [
                    'Olay Eylem Planının (Form-06) operasyon hedeflerini sahada uygula ve birimlerden periyodik durum raporu al (Form-14).',
                    'Ek personel, ilaç, kan, cihaz veya güvenlik ihtiyacını Lojistik Şefine ilet (Form-22).',
                    'Hasta kayıt, triyaj akışı, güvenlik giriş kontrolü ve morg/ölü işlemlerini (SOP-17) denetle.',
                ],
                'sonlandirma' => [
                    'Kapasite artışının kademeli sonlandırılmasını, geçici alanların kapatılmasını ve hasar onarımını koordine et.',
                    'Operasyon kayıtlarını (Form-04, Form-11, Form-12, Form-14) Planlama Şefine teslim et.',
                ],
                'temel_formlar' => self::isatFormlari([2, 4, 5, 6, 7, 8, 9, 10, 11, 12, 15, 16, 17, 18, 20, 21, 22, 23, 28, 29, 35]),
                'senaryo_gorevleri' => [
                    'deprem' => ['Afet Triyaj Alanını aç, 6 hastane afet timini (UMKE timleri, EK 4-N) konuşlandır, travma ameliyathanelerini önceliklendir.'],
                    'yangin' => ['Kırmızı Kod söndürme/kurtarma müdahalesini, duman kapılarının kapatılmasını ve yatay/dikey tahliyeyi saha düzeyinde yönet.'],
                    'sel' => ['Yaralanmalara ve hastaneye gelebilecek hastalara karşı hazırlıklı ol; İlk Yardım ekibinin yaralılara müdahalesini ve acil servise yönlendirmeyi sağla (HAP Plan 7.4, 7.6.2).', 'Güvenlik Sorumlusu ile çevre güvenliğini, birim sorumluları ile riskli birimlerdeki hastaların gerekirse üst katlara tahliyesini koordine et.'],
                    'kbrn' => ['KBRN Sorumlusu ile dekontaminasyon ünitesini ve Güvenlik Sorumlusu ile hastane giriş izolasyonunu anında devreye al.'],
                    'tahliye' => ['Tahliye öncelik sırasına göre servis boşaltmayı, geçici toplanma alanlarında hasta bakımının sürdürülmesini yönet.'],
                    'is_surekliligi' => ['Kritik birimlerde (YBÜ, Ameliyathane, Diyaliz, Kan Bankası) yedek enerji/O₂/manuel işleyişi sahada sağla.'],
                    'pandemi' => ['Triyajda solunum yolu enfeksiyonu ayrımını, enfeksiyon servisi izolasyon odaları (3) ve kohort servislerinin açılışını yönet.'],
                ],
            ],
            'OYE-08' => [
                'yelek' => 'Mavi (Planlama)',
                'yelek_hex' => '#2563eb',
                'rapor_makami' => 'HAP Başkanı',
                'ozet' => 'Olay verilerini toplar ve analiz eder, her operasyonel dönem için Olay Eylem Planını (OEP) hazırlar, hasta/yatak/kaynak izlemeyi ve tüm dokümantasyonu yönetir.',
                'ilk_eylemler' => [
                    'Mavi görev yeleğini giy; Personel/Malzeme Yönetimi, Durum Değerlendirme, Dokümantasyon ve Sonlandırma sorumlularını aktive et.',
                    'Mevcut yatak, boş yatak, YBÜ, personel ve kaynak envanterini topla (Form-11, Form-13, Form-14, Form-16).',
                    'İlk operasyonel dönem (0–2 / 2–6 saat) için Olay Eylem Planı taslağını (Form-06) hazırla ve HAP Başkanına sun.',
                ],
                'devam_eden_eylemler' => [
                    'OEP hedeflerinin gerçekleşme durumunu takip et (Form-07) ve bir sonraki dönem planlamasını hazırla.',
                    'Hasta izleme (Form-10, Form-12) ve hastane olay istatistiklerini (Form-11) konsolide ederek HAP Başkanına raporla.',
                    'Hukuki ve bilimsel kanıt niteliğindeki tüm formların eksiksiz arşivlenmesini (Dokümantasyon Sorumlusu) denetle.',
                ],
                'sonlandirma' => [
                    'Acil Durum Sonlandırma Planını (Form-32) hazırla ve iyileştirme/normalleşme takvimini çıkar.',
                    'Faaliyet Sonrası Değerlendirme Raporunu (Form-33) hazırlayarak HAP Başkanına sun.',
                ],
                'temel_formlar' => self::isatFormlari([2, 4, 6, 7, 11, 16, 17, 18, 20, 21, 22, 23, 28, 29]),
                'senaryo_gorevleri' => [
                    'deprem' => ['24 ve 48 saatlik yatak/personel/cerrahi kapasite projeksiyonu yap; artçı riskine karşı alternatif bakım alanlarını planla (Form-24).'],
                    'yangin' => ['Etkilenen servislerin yatak kaybını hesapla ve hastaların aktarılacağı güvenli servis dağılım planını çıkar.'],
                    'sel' => ['Etkilenen bodrum/zemin kat birimlerinin (arşiv, depolar, röntgen, mutfak, çamaşırhane, pano odası) hizmet kaybını ve alternatif alan planını (Form-24) hazırla.'],
                    'kbrn' => ['Maruz kalan hasta/personel kayıtlarının eksiksiz tutulmasını ve takip listelerini (Form-08, Form-10) yönet.'],
                    'tahliye' => ['Tahliye edilecek tüm hastaların servis bazlı sayımını ve sevk hastanesi eşleştirmesini (Form-10, Form-12) takip et.'],
                    'is_surekliligi' => ['Kesintinin 6/24/72 saat sürmesi halinde hizmet önceliklendirme ve iyileştirme planını oluştur.'],
                    'pandemi' => ['Vaka artış projeksiyonuna göre servislerin kademeli pandemi servisine dönüşüm planını yönet.'],
                ],
            ],
            'OYE-09' => [
                'yelek' => 'Sarı (Lojistik)',
                'yelek_hex' => '#ca8a04',
                'rapor_makami' => 'HAP Başkanı',
                'ozet' => 'Müdahale için gerekli personel geri çağırma, gönüllü yönetimi, ilaç, tıbbi malzeme, cihaz, gıda-su, sterilizasyon, temizlik, ulaştırma ve haberleşme kaynaklarını sağlar.',
                'ilk_eylemler' => [
                    'Sarı görev yeleğini giy; Sağlık Otelciliği, İnsan Kaynakları, Cihaz/Araç-Gereç ve İlaç/Tıbbi Malzeme sorumlularını aktive et.',
                    'Mevcut personel (Form-16), ilaç/sarf stoğu (130/93 gün) ve kritik cihaz/oksijen/yakıt durumunu kontrol et (Form-26).',
                    'Gerekiyorsa personel geri çağırma (SOP-8) ve harici gönüllü kayıt/doğrulama noktasını başlat.',
                ],
                'devam_eden_eylemler' => [
                    'Operasyon birimlerinden gelen ilaç, sarf, cihaz, sedye, KKE ve araç taleplerini karşıla (Form-21, Form-22, Form-23).',
                    '72 saat boyunca hasta, hasta yakını ve personel için kesintisiz gıda-su, çamaşırhane, sterilizasyon ve tıbbi atık hizmetlerini sürdür.',
                    'Personel vardiya/dinlenme alanlarını ve mesai takip çizelgelerini düzenle (Form-18, Form-20).',
                ],
                'sonlandirma' => [
                    'Kullanılan malzeme/ilaç/ekipman envanter sayımını yap, eksilen afet stoklarını tamamlat (Form-23, Form-26).',
                ],
                'temel_formlar' => self::isatFormlari([2, 4, 18, 20, 21, 22, 26, 29]),
                'senaryo_gorevleri' => [
                    'deprem' => ['Personel geri çağırma zincirini başlat; afet deposu, portatif yatak, sedye, tekerlekli sandalye (300 + 10 elektrikli), telsiz (50) ve kan/serum tedarikini yönet.'],
                    'yangin' => ['Tahliye için sedye/tekerlekli sandalye, portatif O₂ tüpü (300 adet), battaniye ve taşıma personelini hızla yönlendir.'],
                    'sel' => [
                        'Sel uyarısında ilk devreye gir: önceden belirlenen su basma riskli alanlarda (arşiv, depolar, röntgen, kalorifer dairesi, mutfak, pano odası, çamaşırhane, zemin kat poliklinikler) planlanan önlemleri başlat (HAP Plan 7.6.1–7.6.2).',
                        'Su tahliye kompresörlerini ve hidroforu çalıştır; Teknik Hizmetler ile suların tahliyesini yaptır, tahliye sonrası dezenfeksiyon ve temizliği sağla (HAP Plan 7.3, 7.6.3).',
                        'Temiz su, yedek yakıt ve su baskınından etkilenen ilaç/malzemenin güvenli depoya naklini sağla; taşınan evrak/cihaz için tutanak hazırlat.',
                    ],
                    'kbrn' => ['KBRN koruyucu kıyafet (KKE), antidot, dekontaminasyon solüsyonları ve temiz hasta giysisi/örtü tedarikini sağla.'],
                    'tahliye' => ['Ambulans ve hasta nakil araçlarını, taşınabilir ventilatör/monitörleri ve hasta dosyası/ilaç paketlerini hazırla.'],
                    'is_surekliligi' => ['Jeneratör yakıt ikmali (72 saat+), seyyar jeneratör (4 adet), O₂ tüpü ve basılı kağıt form stoğunu sağla.'],
                    'pandemi' => ['Maske/N95/tulum/dezenfektan stok takibi, 24 saatlik tüketim hesabı ve kritik tedarikçi (Form-41) teminini yönet.'],
                ],
            ],
            'OYE-10' => [
                'yelek' => 'Yeşil (Finans)',
                'yelek_hex' => '#16a34a',
                'rapor_makami' => 'HAP Başkanı',
                'ozet' => 'Acil satınalma ve kiralamaları, olay maliyet analizini, bağış/ek fon kayıtlarını, hukuk/tazminat taleplerini ve personel fazla mesai/yolluk tahakkuklarını yönetir.',
                'ilk_eylemler' => [
                    'Yeşil görev yeleğini giy; Satınalma, Faturalama/Maliyetlendirme, Hukuk/Tazminat ve Tahakkuk sorumlularını aktive et.',
                    'Finans Yönetimi Kayıt Formunu (Form-25) başlat ve HAP Başkanından acil harcama/satınalma yetki limitlerini al.',
                ],
                'devam_eden_eylemler' => [
                    'Lojistik Şefinden gelen acil ilaç, malzeme, yakıt, su, cihaz kiralama taleplerini (Form-22) hızlı tedarik prosedürüyle karşıla.',
                    'Olay kaynaklı tüm harcamaları, hasar maliyetlerini, bağışları ve sigorta/tazminat bildirimlerini ayrı hesap/dosyada izle (Form-25).',
                    'Personel fazla mesai kayıtlarını (Form-18) tahakkuk için topla.',
                ],
                'sonlandirma' => [
                    'Olayın toplam maliyet analizini, ödenek/geri ödeme ve sigorta hasar dosyasını tamamlayarak HAP Başkanına sun (Form-25, Form-33).',
                ],
                'temel_formlar' => self::isatFormlari([2, 4, 17, 18, 21, 23, 25, 29]),
                'senaryo_gorevleri' => [
                    'deprem' => ['Acil medikal malzeme, çadır/konteyner, gıda ve hasar onarım alımlarını 4734 SK acil alım usulüyle yönet; sigorta hasar tespiti başlat.'],
                    'yangin' => ['Yangın hasarı, cihaz kaybı ve acil onarım/kiralama maliyetlerini sigorta ve tazminat dosyası için belgele.'],
                    'sel' => ['Su tahliye hizmeti, temiz su tankeri, cihaz hasar onarımı ve yakıt alımlarını acil satınalma ile karşıla.'],
                    'kbrn' => ['Acil KKE, antidot ve tehlikeli atık bertaraf hizmeti tedarikini finanse et ve belgele.'],
                    'tahliye' => ['Sevk edilen hastaların faturalama/SGK kayıtları ve kiralık nakil aracı giderlerini takip et.'],
                    'is_surekliligi' => ['Acil yakıt, seyyar jeneratör/UPS kiralama ve teknik servis çağrı maliyetlerini yönet.'],
                    'pandemi' => ['Uzun süreli KKE, test kiti, ilaç alımları ve ek personel nöbet/mesai bütçesini planla.'],
                ],
            ],
        ];
    }

    /**
     * Seçili OYE üyesi ve senaryo için birleştirilmiş görev + form + SOP kartını üretir.
     *
     * @param  array<string, mixed>  $veri
     * @return array<string, mixed>
     */
    public static function gorevKartiHazirla(array $veri, string $oyeId, string $senaryoKodu = 'tumu'): array
    {
        $oyeList = (array) ($veri['oye_ekibi'] ?? []);
        $uye = null;
        foreach ($oyeList as $m) {
            if (($m['id'] ?? '') === $oyeId) {
                $uye = $m;
                break;
            }
        }
        if ($uye === null && $oyeList !== []) {
            $uye = $oyeList[0];
            $oyeId = (string) ($uye['id'] ?? 'OYE-01');
        }

        $profiller = self::oyeProfilleri();
        $profil = $profiller[$oyeId] ?? $profiller['OYE-01'];
        $senaryolar = self::senaryolar();
        if (! isset($senaryolar[$senaryoKodu])) {
            $senaryoKodu = 'tumu';
        }
        $senaryo = $senaryolar[$senaryoKodu];

        // Senaryo bazlı eylem blokları
        $olayBloklari = [];
        $senaryoAnahtarlari = $senaryoKodu === 'tumu'
            ? ['deprem', 'yangin', 'sel', 'kbrn', 'tahliye', 'is_surekliligi', 'pandemi']
            : [$senaryoKodu];

        $tumFormlar = [];
        foreach ($profil['temel_formlar'] as $f) {
            $tumFormlar[$f['kod']] = $f + ['kaynak' => 'Temel Görev (İşAT)'];
        }

        foreach ($senaryoAnahtarlari as $sk) {
            if (! isset($senaryolar[$sk])) {
                continue;
            }
            $s = $senaryolar[$sk];
            $adimlar = (array) ($profil['senaryo_gorevleri'][$sk] ?? []);
            $olayBloklari[] = [
                'kod' => $sk,
                'ad' => $s['ad'],
                'renk_kodu' => $s['renk_kodu'],
                'ozet' => $s['ozet'],
                'adimlar' => $adimlar,
                'soplar' => $s['ozel_soplar'],
                'formlar' => $s['ozel_formlar'],
                'hap_notlari' => (array) ($s['hap_notlari'] ?? []),
            ];
            if ($senaryoKodu !== 'tumu') {
                foreach ($s['ozel_formlar'] as $f) {
                    if (! isset($tumFormlar[$f['kod']])) {
                        $tumFormlar[$f['kod']] = $f + ['kaynak' => $s['ad']];
                    }
                }
            }
        }

        // Tam dosyada tüm kritik olay formlarını tekilleştirerek ekle
        if ($senaryoKodu === 'tumu') {
            foreach ($olayBloklari as $ob) {
                foreach ($ob['formlar'] as $f) {
                    if (! isset($tumFormlar[$f['kod']])) {
                        $tumFormlar[$f['kod']] = $f + ['kaynak' => $ob['ad']];
                    }
                }
            }
        }

        ksort($tumFormlar);

        return [
            'hastane_adi' => (string) ($veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi'),
            'plan_yili' => (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027'),
            'dokuman_kodu' => (string) ($veri['yillik_ayarlar']['dokuman_kodu'] ?? 'AD.PL.01'),
            'oym_ana' => (string) ($veri['yillik_ayarlar']['oym_ana_konumu'] ?? 'FTR Binası 2. Klinik Kat'),
            'oym_alternatif' => (string) ($veri['yillik_ayarlar']['oym_alternatif_konumu'] ?? 'Belirlenecek'),
            'afete_ozel_tel' => (string) ($veri['yillik_ayarlar']['afete_ozel_telefon'] ?? 'Belirlenecek'),
            'oye_id' => $oyeId,
            'uye' => $uye ?? [],
            'profil' => $profil,
            'senaryo_kodu' => $senaryoKodu,
            'senaryo' => $senaryo,
            'olay_bloklari' => $olayBloklari,
            'formlar' => array_values($tumFormlar),
            'teblig_tarihi' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
            'icerik_surumu' => self::icerikSurumu($oyeId),
        ];
    }

    /**
     * Yöneticinin tebliğ içeriğinin (görev, form, senaryo, SOP) kısa parmak izi.
     * İçerik değişince değişir; imzalı tebliğin yenilenmesi gerekip gerekmediğini gösterir.
     */
    public static function icerikSurumu(string $oyeId): string
    {
        $profil = self::oyeProfilleri()[$oyeId] ?? [];

        return substr(sha1(json_encode([$profil, self::senaryolar()], JSON_UNESCAPED_UNICODE) ?: ''), 0, 8);
    }

    /**
     * Bir asil/yedek tebliğ kaydının durumu: bekliyor, gönderildi, imzalı veya
     * imzalandıktan sonra içerik değiştiği için yeniden tebliğ gerekli.
     *
     * @param  array<string, mixed>  $kayit  oye_teblig_kayitlari[oyeId]
     */
    public static function yenidenTebligGerekli(array $kayit, string $rol, string $oyeId): bool
    {
        if (($kayit["{$rol}_durum"] ?? '') !== 'İmzalı Tebellüğ Alındı') {
            return false;
        }

        // Sürüm kaydı olmayan eski imzalar, içerik Word'e göre düzeltilmeden önce alındığı için yenilenmeli.
        return (string) ($kayit["{$rol}_surum"] ?? '') !== self::icerikSurumu($oyeId);
    }

    /**
     * Seçili OYE yöneticisi ve senaryo için resmi imzalı A4 PDF tebliğ föyü üretir.
     *
     * @param  array<string, mixed>  $veri
     * @return array{yol: string, indir_ad: string}
     */
    public static function tebligPdfUret(array $veri, string $oyeId, string $senaryoKodu = 'tumu'): array
    {
        $kart = self::gorevKartiHazirla($veri, $oyeId, $senaryoKodu);
        $pdf = Pdf::loadView('pdf.hap-oye-teblig', ['kart' => $kart])
            ->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_teblig_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        $py = $kart['plan_yili'];
        $gorevSlug = preg_replace('/[^A-Za-z0-9]+/', '_', self::asciiSlug((string) ($kart['uye']['gorev'] ?? $oyeId)));
        $senSlug = strtoupper($senaryoKodu);

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_Teblig_{$oyeId}_{$gorevSlug}_{$senSlug}.pdf",
        ];
    }

    /**
     * Tüm 10 OYE yöneticisi için tam tebliğ PDF'lerini tek ZIP paketinde üretir.
     *
     * @param  array<string, mixed>  $veri
     * @return array{yol: string, indir_ad: string, adet: int}
     */
    public static function topluTebligZipUret(array $veri, string $senaryoKodu = 'tumu'): array
    {
        @set_time_limit(180);
        $oyeList = (array) ($veri['oye_ekibi'] ?? []);
        if ($oyeList === []) {
            throw new RuntimeException('OYE listesi boş.');
        }

        $py = trim((string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027'));
        $zipYol = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_teblig_zip_'.uniqid('', true).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipYol, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Tebliğ ZIP arşivi oluşturulamadı.');
        }

        $geciciler = [];
        try {
            foreach ($oyeList as $m) {
                $id = (string) ($m['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $sonuc = self::tebligPdfUret($veri, $id, $senaryoKodu);
                $geciciler[] = $sonuc['yol'];
                $zip->addFile($sonuc['yol'], $sonuc['indir_ad']);
            }
            $zip->close();
        } finally {
            foreach ($geciciler as $g) {
                @unlink($g);
            }
        }

        $senSlug = strtoupper($senaryoKodu);

        return [
            'yol' => $zipYol,
            'indir_ad' => "HAP_{$py}_OYE_Teblig_Paketi_{$senSlug}.zip",
            'adet' => count($geciciler),
        ];
    }

    /**
     * Islak imzalı tebliğ föyünün taranmış halini Evrak Kasası'na koyar ve tebliğ kaydına bağlar:
     * durum "İmzalı Tebellüğ Alındı", tarih, senaryo ve içerik sürümü yazılır, değişiklik günlüğe düşer.
     *
     * @param  array<string, mixed>  $veri
     * @return array<string, mixed>
     */
    public static function imzaliFoyKaydet(array $veri, string $oyeId, string $rol, string $kaynakYol, string $uzanti, string $senaryo): array
    {
        if (! in_array($rol, ['asil', 'yedek'], true)) {
            throw new RuntimeException('Geçersiz rol.');
        }
        $uye = collect((array) ($veri['oye_ekibi'] ?? []))->firstWhere('id', $oyeId);
        if (! is_array($uye)) {
            throw new RuntimeException("OYE pozisyonu bulunamadı: {$oyeId}");
        }
        $uzanti = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $uzanti) ?: 'pdf');
        if (! in_array($uzanti, ['pdf', 'png', 'jpg', 'jpeg'], true)) {
            throw new RuntimeException('İmzalı föy PDF, PNG veya JPG olmalı.');
        }

        $klasor = HapRehberVeArsivServisi::evrakKlasoru();
        File::ensureDirectoryExists($klasor);
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $dosyaAdi = now()->format('Ymd_His')."_HAP_{$py}_Teblig_{$oyeId}_".strtoupper($rol).".{$uzanti}";
        $hedef = $klasor.DIRECTORY_SEPARATOR.$dosyaAdi;
        File::copy($kaynakYol, $hedef);

        $tarih = now()->timezone('Europe/Istanbul');
        $kisi = (string) ($uye["{$rol}_ad"] ?? '');
        $gorev = (string) ($uye['gorev'] ?? $oyeId);

        $liste = is_array($veri['evrak_kasasi'] ?? null) ? $veri['evrak_kasasi'] : [];
        array_unshift($liste, [
            'yil' => $py,
            'kategori' => 'OYE Görev Tebliği (Islak İmzalı)',
            'baslik' => "{$gorev} — ".strtoupper($rol)." {$kisi} tebliğ föyü",
            'dosya' => $dosyaAdi,
            'boyut_kb' => (int) ceil((int) File::size($hedef) / 1024),
            'tarih' => $tarih->format('d.m.Y H:i'),
        ]);
        $veri['evrak_kasasi'] = $liste;

        $veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_durum"] = 'İmzalı Tebellüğ Alındı';
        $veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_tarih"] = $tarih->format('d.m.Y');
        $veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_senaryo"] = $senaryo;
        $veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_surum"] = self::icerikSurumu($oyeId);
        $veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_dosya"] = $dosyaAdi;

        return HapYonetimServisi::veriKaydet($veri, 'İmzalı OYE Tebliğ Föyü Yüklendi', "{$oyeId} ({$rol}) {$kisi} — {$dosyaAdi}");
    }

    /** WhatsApp veya e-posta ile hızlı bildirim için sade Türkçe tebliğ özeti üretir. */
    public static function hizliBildirimMetni(array $kart): string
    {
        $uye = (array) $kart['uye'] + ['asil_ad' => '', 'yedek_ad' => '', 'gorev' => (string) ($kart['oye_id'] ?? '')];
        $profil = $kart['profil'];
        $formKodlari = implode(', ', array_map(fn ($f) => $f['kod'], array_slice($kart['formlar'], 0, 8)));

        $satirlar = [
            "Sayın {$uye['asil_ad']} (Yedek: {$uye['yedek_ad']}),",
            "{$kart['hastane_adi']} {$kart['plan_yili']} Yılı HAP kapsamında '{$uye['gorev']}' göreviniz ve '{$kart['senaryo']['ad']}' görev/form tebliğ özetiniz:",
            "• Görev Yeleği: {$profil['yelek']}",
            "• OYM Konumu: {$kart['oym_ana']} (Alternatif: {$kart['oym_alternatif']})",
            "• Zorunlu Formlar: {$formKodlari}",
            '• İlk Eylem: '.($profil['ilk_eylemler'][0] ?? ''),
        ];

        if ($kart['senaryo_kodu'] !== 'tumu' && ! empty($kart['olay_bloklari'][0]['adimlar'])) {
            $satirlar[] = '• Olaya Özel İlk Adım: '.$kart['olay_bloklari'][0]['adimlar'][0];
        }
        if ($kart['senaryo_kodu'] !== 'tumu' && ! empty($kart['olay_bloklari'][0]['hap_notlari'])) {
            $satirlar[] = '• HAP Notu: '.$kart['olay_bloklari'][0]['hap_notlari'][0];
        }

        $satirlar[] = 'Detaylı resmi tebliğ föyü imzanıza sunulacaktır. — HAP Ofisi';

        return implode("\n", $satirlar);
    }

    private static function asciiSlug(string $str): string
    {
        return strtr($str, [
            'Ç' => 'C', 'ç' => 'c', 'Ğ' => 'G', 'ğ' => 'g', 'İ' => 'I', 'ı' => 'i',
            'Ö' => 'O', 'ö' => 'o', 'Ş' => 'S', 'ş' => 's', 'Ü' => 'U', 'ü' => 'u',
        ]);
    }
}
