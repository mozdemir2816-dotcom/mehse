<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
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
    /** @return array<string, array{ad: string, renk_kodu: string, ozet: string, ozel_soplar: array<int, string>, ozel_formlar: array<int, array{kod: string, ad: string, zaman: string}>}> */
    public static function senaryolar(): array
    {
        return [
            'tumu' => [
                'ad' => 'Tam Tebliğ Dosyası (Tüm Senaryolar)',
                'renk_kodu' => 'Tüm Renk Kodları / AMP Seviye 1–4',
                'ozet' => 'Genel AMP aktivasyonu ile birlikte Deprem, Yangın, Sel/Su Baskını, KBRN, Tahliye, İş Sürekliliği ve Pandemi senaryolarının tamamını tek tebliğ dosyasında içerir.',
                'ozel_soplar' => ['SOP-1', 'SOP-2', 'SOP-3', 'SOP-9', 'SOP-10', 'SOP-15', 'SOP-18'],
                'ozel_formlar' => [],
            ],
            'deprem' => [
                'ad' => 'Deprem & Kitlesel Yaralanma',
                'renk_kodu' => 'Mor Kod (HAP Aktivasyonu) · Seviye 3–4',
                'ozet' => 'Yapısal hasar tespiti, artçı sarsıntı güvenliği, hastane afet triyaj alanının açılması, toplu yaralı kabulü ve gerekirse kısmi/tam tahliye yönetimi.',
                'ozel_soplar' => ['SOP-1 (Kapasite Değerlendirme)', 'SOP-2 (AMP Aktivasyon)', 'SOP-3 (OYM Kurulumu)', 'SOP-4 & SOP-5 (Afet Triyajı)', 'SOP-17 (Ölü/Kayıp)', 'SOP-18 (Kritik Altyapı)'],
                'ozel_formlar' => [
                    ['kod' => 'Form-03', 'ad' => 'Olay Bildirim Formu (112/SAKOM/KKM)', 'zaman' => 'İlk 15 dk'],
                    ['kod' => 'Form-05', 'ad' => 'Tesis Sistemleri Durum Formu (Hasar Tespiti)', 'zaman' => 'İlk 30 dk'],
                    ['kod' => 'Form-11', 'ad' => 'Hastane Olay İstatistik Formu', 'zaman' => 'Saatlik'],
                    ['kod' => 'Form-14', 'ad' => 'Durum Raporu (Yataklı Servisler)', 'zaman' => 'İlk 1 saat & 6 saatte bir'],
                ],
            ],
            'yangin' => [
                'ad' => 'Hastane İçi Yangın',
                'renk_kodu' => 'Kırmızı Kod · Seviye 2–4',
                'ozet' => 'Kırmızı Kod aktivasyonu, yangın söndürme/kurtarma müdahalesi, duman izolasyonu, medikal gaz/elektrik kesme kararı, yatay/dikey tahliye ve İtfaiye (112) koordinasyonu.',
                'ozel_soplar' => ['SOP-2 (AMP Aktivasyon)', 'SOP-3 (OYM Kurulumu)', 'SOP-15 (Güvenlik & Trafik)', 'SOP-18 (Elektrik/Medikal Gaz Kesimi)', 'Yangın OÖP'],
                'ozel_formlar' => [
                    ['kod' => 'Form-03', 'ad' => 'Olay Bildirim Formu (112 İtfaiye / SAKOM)', 'zaman' => 'Derhal'],
                    ['kod' => 'Form-05', 'ad' => 'Tesis Sistemleri Durum Formu (Yangın/Gaz/Elektrik)', 'zaman' => 'İlk 30 dk'],
                    ['kod' => 'Form-14', 'ad' => 'Yataklı Servis Tahliye & Durum Raporu', 'zaman' => 'Tahliye anında'],
                    ['kod' => 'Form-19', 'ad' => 'Olay Eylem Planı İş Güvenliği Analizi Formu', 'zaman' => 'İlk 1 saat'],
                ],
            ],
            'sel' => [
                'ad' => 'Sel / Su Baskını & Su Deposu Kirlenmesi',
                'renk_kodu' => 'AMP Seviye 2–3 · Su/Altyapı Acil Durumu',
                'ozet' => 'Bodrum/zemin kat kritik alanların (trafo, jeneratör, arşiv, eczane, laboratuvar, görüntüleme) korunması, elektrik çarpılma önlemi, su deposu izolasyonu ve temiz su tedariki.',
                'ozel_soplar' => ['SOP-16 (Temizlik/Atık)', 'SOP-18 (Teknik Bakım & Enerji)', 'SOP-23 (İş Sürekliliği Kesintisi)', 'SOP-27 (Su Kesintisi ve Su Deposu Kirlenmesi)'],
                'ozel_formlar' => [
                    ['kod' => 'Form-03', 'ad' => 'Olay Bildirim Formu (SAKOM / AFAD / BUSKİ)', 'zaman' => 'Derhal'],
                    ['kod' => 'Form-05', 'ad' => 'Tesis Sistemleri Durum Formu (Su, Kanalizasyon, Elektrik)', 'zaman' => 'İlk 30 dk'],
                    ['kod' => 'Form-22', 'ad' => 'İlaç, Tıbbi Sarf, Temiz Su & Ekipman Talep Formu', 'zaman' => 'İhtiyaç anında'],
                    ['kod' => 'Form-24', 'ad' => 'Özel Alanlar Formu (Alternatif Hizmet Alanları)', 'zaman' => 'Alan değişiminde'],
                ],
            ],
            'kbrn' => [
                'ad' => 'Kimyasal / Biyolojik / Radyolojik / Nükleer (KBRN)',
                'renk_kodu' => 'Turuncu Kod (KBRN) · Seviye 2–4',
                'ozet' => 'Hastane giriş izolasyonu, KBRN Dekontaminasyon Ünitesi aktivasyonu, KKE kullanımı, kontamine hasta/atık yönetimi ve AFAD KBRN / UMKE koordinasyonu.',
                'ozel_soplar' => ['SOP-4 & SOP-5 (KBRN Triyajı)', 'SOP-15 (Giriş İzolasyonu)', 'SOP-16 (Kontamine Atık)', 'Kimyasal Olaylar OÖP'],
                'ozel_formlar' => [
                    ['kod' => 'Form-03', 'ad' => 'Olay Bildirim Formu (SAKOM / AFAD KBRN)', 'zaman' => 'Derhal'],
                    ['kod' => 'Form-08', 'ad' => 'Hastane Giriş Kayıt Formu (İzole Giriş)', 'zaman' => 'Sürekli'],
                    ['kod' => 'Form-15', 'ad' => 'Hasta Eşyası Teslim Formu (Kontamine Eşya)', 'zaman' => 'Dekontaminasyonda'],
                    ['kod' => 'Form-19', 'ad' => 'İş Güvenliği Analizi Formu (KKE / Maruziyet)', 'zaman' => 'İlk 30 dk'],
                ],
            ],
            'tahliye' => [
                'ad' => 'Kısmi veya Tam Hastane Tahliyesi',
                'renk_kodu' => 'Mor / Kırmızı Kod · Seviye 3–4',
                'ozet' => 'Yatay/dikey tahliye sırası (önce yürüyebilirler/risk altındakiler → YBÜ/ameliyathane yaşam destekli hastalar), hasta takip kayıtları ve 112 KKM ile sevk koordinasyonu.',
                'ozel_soplar' => ['SOP-6 (Hasta Transfer/Yönlendirme)', 'SOP-15 (Güvenlik/Trafik)', 'SOP-22 (Ameliyathane)', 'Tahliye OÖP'],
                'ozel_formlar' => [
                    ['kod' => 'Form-10', 'ad' => 'Hasta Takip Listesi Formu', 'zaman' => 'Tahliye boyunca'],
                    ['kod' => 'Form-12', 'ad' => 'Hasta Son Durum Listesi Formu (Sevk/Taburcu)', 'zaman' => 'Sevk anında'],
                    ['kod' => 'Form-14', 'ad' => 'Yataklı Servis Durum Raporu', 'zaman' => 'Tahliye öncesi/sonrası'],
                    ['kod' => 'Form-20', 'ad' => 'Alanda Personel Görevlendirme Takip Formu', 'zaman' => 'Tahliye süresince'],
                ],
            ],
            'is_surekliligi' => [
                'ad' => 'İş Sürekliliği Kesintisi (Elektrik / Su / O₂ / HBYS)',
                'renk_kodu' => 'AMP Seviye 2–3 · Kritik Sistem Kesintisi',
                'ozet' => 'Jeneratör/UPS geçişi (72 saat yakıt), medikal gaz/O₂ tüp desteği, HBYS kesintisinde manuel kağıt kayıt düzeni ve ertelenebilir işlemlerin durdurulması.',
                'ozel_soplar' => ['SOP-9 (Manuel Bilgi Yönetimi)', 'SOP-18 (Kritik Ekipman/Bakım)', 'SOP-23 (İş Sürekliliği)', 'SOP-27 (Su Kesintisi)'],
                'ozel_formlar' => [
                    ['kod' => 'Form-05', 'ad' => 'Tesis Sistemleri Durum Formu (Elektrik/Su/O₂/HBYS)', 'zaman' => 'İlk 15 dk & 2 saatte bir'],
                    ['kod' => 'Form-13', 'ad' => 'İdari Birimler Durum Rapor Formu', 'zaman' => '2 saatte bir'],
                    ['kod' => 'Form-22', 'ad' => 'Acil Ekipman/Yakıt/Tüp Talep Formu', 'zaman' => 'Derhal'],
                    ['kod' => 'Form-34', 'ad' => 'Diyaliz Bilgi Formu (Su/Elektrik Kesintisi)', 'zaman' => 'İlk 30 dk'],
                ],
            ],
            'pandemi' => [
                'ad' => 'Pandemi / Bulaşıcı Hastalık Salgını',
                'renk_kodu' => 'Salgın Yönetimi · AMP Seviye 2–4',
                'ozet' => 'İzolasyon odaları ve kohort alanlarının açılması, KKE stoğu, enfeksiyon sürveyansı, elektif vakaların ertelenmesi ve çalışan sağlığı/psikososyal destek.',
                'ozel_soplar' => ['SOP-5 (Triyaj)', 'SOP-11 (Eczane/Antiviral)', 'SOP-12 (Laboratuvar)', 'SOP-13 (Psikososyal)', 'Pandemi OÖP & EK 2-D'],
                'ozel_formlar' => [
                    ['kod' => 'Form-11', 'ad' => 'Hastane Olay İstatistik Formu (Günlük Vaka/YBÜ)', 'zaman' => 'Günlük'],
                    ['kod' => 'Form-24', 'ad' => 'Özel Alanlar Formu (Kohort/İzolasyon Servisleri)', 'zaman' => 'Alan açılışında'],
                    ['kod' => 'Form-30', 'ad' => 'Sağlık Yetkilileriyle Bilgi Paylaşımı Formu', 'zaman' => 'Günlük'],
                    ['kod' => 'Form-31', 'ad' => 'Psikososyal Risk Analizi Formu', 'zaman' => 'Haftalık'],
                ],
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
                    'Olay bildirimini değerlendirerek AMP aktivasyon seviyesini (Seviye 1–4) ilan et ve OYM\'nin açılması talimatını ver.',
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
                'temel_formlar' => [
                    ['kod' => 'Form-01', 'ad' => 'HAP Organizasyon Görevlendirme Formu', 'zaman' => 'OYM açılışında (Onay)'],
                    ['kod' => 'Form-02', 'ad' => 'Brifing Formu', 'zaman' => 'Her operasyonel dönem başı'],
                    ['kod' => 'Form-04', 'ad' => 'Operasyon Kayıt Formu', 'zaman' => 'Tüm stratejik kararlarda'],
                    ['kod' => 'Form-06', 'ad' => 'Olay Eylem Planı Standart Formu (OEP)', 'zaman' => 'Dönemlik Onay'],
                    ['kod' => 'Form-32', 'ad' => 'Afet ve Acil Durum Sonlandırma Formu', 'zaman' => 'Olay bitiminde'],
                    ['kod' => 'Form-33', 'ad' => 'HAP Müdahale Planı Rapor Formu', 'zaman' => 'Olay sonrası'],
                ],
                'senaryo_gorevleri' => [
                    'deprem' => [
                        'Hızlı hasar tespit raporu (Form-05) gelmeden hasarlı bloklara hasta alınmasını yasakla; gerekirse Alternatif OYM\'yi aktive et.',
                        'Hastane Afet Triyaj Alanı ve 6 Hastane Afet Timinin (UMKE) devreye alınması talimatını ver.',
                        'Yatak kapasitesini %5 (+72 afet yatağı) artır ve erken taburcu / elektif vaka iptali kararını duyur.',
                    ],
                    'yangin' => [
                        'Kırmızı Kod aktivasyonunu doğrula, 112 İtfaiye çağrısını ve Kırmızı Kod/Söndürme ekibinin müdahalesini teyit et.',
                        'İtfaiye amiri ve İSG/Altyapı Sorumlusunun görüşüyle etkilenen katta yatay veya dikey tahliye kararını ver.',
                        'Gerekli görülmesi halinde ilgili blokta elektrik ve medikal gaz vanalarının kesilmesi onayını ver.',
                    ],
                    'sel' => [
                        'Bodrum ve zemin katlardaki kritik sistemlerin (trafo, jeneratör, eczane, arşiv, MR/BT) su baskınından korunması ve gerekirse tahliyesi emrini ver.',
                        'Su deposu kirlenme şüphesinde şebeke suyunun kesilmesi ve SOP-27 kapsamında alternatif temiz su/diyaliz planının uygulanmasını onayla.',
                        'Elektrik çarpılma riskine karşı su basan alanlarda enerjinin kesilmesi talimatını ver; AFAD/BUSKİ/İl SAKOM ile koordinasyonu sağla.',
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
                        'Kohort/izolasyon servisleri ve negatif basınçlı odaların (53 oda) açılması kararını onayla (Form-24).',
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
                'temel_formlar' => [
                    ['kod' => 'Form-02', 'ad' => 'Brifing Formu', 'zaman' => 'Her duyuru öncesi'],
                    ['kod' => 'Form-04', 'ad' => 'Operasyon Kayıt Formu', 'zaman' => 'Sürekli'],
                    ['kod' => 'Form-28', 'ad' => 'Bilgi Yönetimi Genel Takip Formu', 'zaman' => 'Sürekli'],
                    ['kod' => 'Form-29', 'ad' => 'Hastane İçinde Bilgi Paylaşımı Takip Formu', 'zaman' => 'Her iç duyuruda'],
                ],
                'senaryo_gorevleri' => [
                    'deprem' => ['Hasta yakınlarına güvenli toplanma alanında bilgi ver; teyitsiz ölü/yaralı sayısı paylaşımını engelle.'],
                    'yangin' => ['Panik önleyici anons metinlerini HAP Başkanı onayıyla yayınla; basın mensuplarını güvenli mesafede tut.'],
                    'sel' => ['Etkilenen poliklinik/giriş yönlendirmelerini ve su kullanım uyarılarını personel ile hasta yakınlarına duyur.'],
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
                'temel_formlar' => [
                    ['kod' => 'Form-04', 'ad' => 'Operasyon Kayıt Formu', 'zaman' => 'Sürekli'],
                    ['kod' => 'Form-05', 'ad' => 'Tesis Sistemleri Durum Formu (Güvenlik Gözüyle)', 'zaman' => 'İlk 30 dk'],
                    ['kod' => 'Form-19', 'ad' => 'Olay Eylem Planı İş Güvenliği Analizi Formu', 'zaman' => 'Her OEP döneminde'],
                ],
                'senaryo_gorevleri' => [
                    'deprem' => ['Artçı sarsıntı ve yapısal olmayan devrilme risklerini denetle; güvenli toplanma alanlarının güvenliğini onayla.'],
                    'yangin' => ['Duman zehirlenmesi riskini izle; eğitimsiz personelin alev içine girmesini engelle; kaçış yollarını açık tut.'],
                    'sel' => ['Su basan bodrum/zemin katlarda elektrik çarpılma, kayma ve kanalizasyon biyolojik maruziyet riskine karşı giriş yasağı koy.'],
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
                'temel_formlar' => [
                    ['kod' => 'Form-02', 'ad' => 'Brifing Formu (Tıbbi-Teknik Görüş)', 'zaman' => 'Dönem başlarında'],
                    ['kod' => 'Form-04', 'ad' => 'Operasyon Kayıt Formu', 'zaman' => 'Karar/önerilerde'],
                    ['kod' => 'Form-33', 'ad' => 'HAP Müdahale Planı Rapor Formu (Klinik Değerlendirme)', 'zaman' => 'Olay sonrası'],
                ],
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
                'temel_formlar' => [
                    ['kod' => 'Form-03', 'ad' => 'Olay Bildirim Formu', 'zaman' => 'Derhal'],
                    ['kod' => 'Form-04', 'ad' => 'Operasyon Kayıt Formu', 'zaman' => 'Sürekli'],
                    ['kod' => 'Form-30', 'ad' => 'Sağlık Yetkilileriyle Bilgi Paylaşımı Takip Formu', 'zaman' => 'Her dış bildirimde'],
                    ['kod' => 'Form-47', 'ad' => 'Afet ve Acil Durum Kurum Rehberi', 'zaman' => 'Referans'],
                ],
                'senaryo_gorevleri' => [
                    'deprem' => ['İl SAKOM, AFAD ve UMKE ile hasta dağılımı ve saha desteği koordinasyonunu kesintisiz yürüt.'],
                    'yangin' => ['112 İtfaiye, Emniyet (trafik/çevre) ve 112 KKM (ambulans sevk) ile anlık temas kur.'],
                    'sel' => ['AFAD, BUSKİ/Belediye (su tahliye/vidanjör/temiz su tankeri) ve UEDAŞ (enerji) ile koordinasyon sağla.'],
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
                'temel_formlar' => [
                    ['kod' => 'Form-01', 'ad' => 'HAP Organizasyon Görevlendirme Formu', 'zaman' => 'İlk 15 dk'],
                    ['kod' => 'Form-02', 'ad' => 'Brifing Formu', 'zaman' => 'Her brifingde'],
                    ['kod' => 'Form-04', 'ad' => 'Operasyon Kayıt Formu', 'zaman' => 'Sürekli'],
                    ['kod' => 'Form-28', 'ad' => 'Bilgi Yönetimi Genel Takip Formu', 'zaman' => 'Sürekli'],
                    ['kod' => 'Form-42', 'ad' => 'HAP Organizasyon İletişim Formu', 'zaman' => 'Çağrı anında'],
                ],
                'senaryo_gorevleri' => [
                    'deprem' => ['Ana OYM hasarlıysa Alternatif OYM\'yi ve yedek USB/basılı HAP klasörünü derhal devreye al.'],
                    'yangin' => ['Kırmızı Kod anons saatini, kat/blok bilgisini ve tahliye karar saatlerini dakika dakika kaydet.'],
                    'sel' => ['Etkilenen birimlerin durum raporlarını toplayıp OYM panosunda canlı takip et.'],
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
                'temel_formlar' => [
                    ['kod' => 'Form-04', 'ad' => 'Operasyon Kayıt Formu', 'zaman' => 'Sürekli'],
                    ['kod' => 'Form-05', 'ad' => 'Tesis Sistemleri Durum Formu', 'zaman' => 'İlk 30 dk & periyodik'],
                    ['kod' => 'Form-10', 'ad' => 'Hasta Takip Listesi Formu', 'zaman' => 'Sürekli'],
                    ['kod' => 'Form-11', 'ad' => 'Hastane Olay İstatistik Formu', 'zaman' => 'Saatlik'],
                    ['kod' => 'Form-14', 'ad' => 'Durum Raporu (Yataklı Servis)', 'zaman' => 'Periyodik'],
                ],
                'senaryo_gorevleri' => [
                    'deprem' => ['Afet Triyaj Alanını aç, 6 Hastane Afet Timini (UMKE) konuşlandır, travma ameliyathanelerini önceliklendir.'],
                    'yangin' => ['Kırmızı Kod söndürme/kurtarma müdahalesini, duman kapılarının kapatılmasını ve yatay/dikey tahliyeyi saha düzeyinde yönet.'],
                    'sel' => ['Altyapı Sorumlusuyla su baskını tahliyesini, elektrik/su kesimini ve bodrumdaki tıbbi cihazların güvenli katlara taşınmasını yönet.'],
                    'kbrn' => ['KBRN Sorumlusu ile dekontaminasyon ünitesini ve Güvenlik Sorumlusu ile hastane giriş izolasyonunu anında devreye al.'],
                    'tahliye' => ['Tahliye öncelik sırasına göre servis boşaltmayı, geçici toplanma alanlarında hasta bakımının sürdürülmesini yönet.'],
                    'is_surekliligi' => ['Kritik birimlerde (YBÜ, Ameliyathane, Diyaliz, Kan Bankası) yedek enerji/O₂/manuel işleyişi sahada sağla.'],
                    'pandemi' => ['Triyajda solunum yolu enfeksiyonu ayrımını, 53 izolasyon odası ve kohort servislerinin açılışını yönet.'],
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
                'temel_formlar' => [
                    ['kod' => 'Form-06', 'ad' => 'Olay Eylem Planı Standart Formu (OEP)', 'zaman' => 'Her dönem başı'],
                    ['kod' => 'Form-07', 'ad' => 'Olay Eylem Planı Takip Kayıt Formu', 'zaman' => 'Dönem içi'],
                    ['kod' => 'Form-11', 'ad' => 'Hastane Olay İstatistik Formu', 'zaman' => 'Periyodik'],
                    ['kod' => 'Form-12', 'ad' => 'Hasta Son Durum Listesi Formu', 'zaman' => 'Periyodik'],
                    ['kod' => 'Form-32', 'ad' => 'Afet ve Acil Durum Sonlandırma Formu', 'zaman' => 'Kapanışta'],
                    ['kod' => 'Form-33', 'ad' => 'HAP Müdahale Planı Rapor Formu', 'zaman' => 'Olay sonrası'],
                ],
                'senaryo_gorevleri' => [
                    'deprem' => ['24 ve 48 saatlik yatak/personel/cerrahi kapasite projeksiyonu yap; artçı riskine karşı alternatif bakım alanlarını planla (Form-24).'],
                    'yangin' => ['Etkilenen servislerin yatak kaybını hesapla ve hastaların aktarılacağı güvenli servis dağılım planını çıkar.'],
                    'sel' => ['Su kesintisi/kirlenmesi senaryosunda 72 saatlik hizmet devamlılık ve alternatif alan (Form-24) planını hazırla.'],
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
                'temel_formlar' => [
                    ['kod' => 'Form-16', 'ad' => 'Mevcut Personel Kayıt Formu', 'zaman' => 'İlk 30 dk'],
                    ['kod' => 'Form-18', 'ad' => 'Personel Mesai Tablosu Formu', 'zaman' => 'Vardiya bazlı'],
                    ['kod' => 'Form-20', 'ad' => 'Alanda Personel Görevlendirme Takip Formu', 'zaman' => 'Sürekli'],
                    ['kod' => 'Form-21', 'ad' => 'Alana Malzeme Gönderme Takip Formu', 'zaman' => 'Her sevkte'],
                    ['kod' => 'Form-22', 'ad' => 'İlaç, Tıbbi Sarf, Demirbaş Talep Formu', 'zaman' => 'Talep anında'],
                    ['kod' => 'Form-26', 'ad' => 'Lojistik Yönetimi Kayıt Formu', 'zaman' => 'Sürekli'],
                ],
                'senaryo_gorevleri' => [
                    'deprem' => ['Personel geri çağırma zincirini başlat; afet deposu, portatif yatak, sedye (400 tekerlekli sandalye), telsiz (88) ve kan/serum tedarikini yönet.'],
                    'yangin' => ['Tahliye için sedye/tekerlekli sandalye, portatif O₂ tüpü (300 adet), battaniye ve taşıma personelini hızla yönlendir.'],
                    'sel' => ['Temiz içme/kullanma suyu, dalgıç pompa/temizlik ekipmanı, yedek yakıt ve su baskınından etkilenen ilaç/malzemelerin güvenli depoya naklini sağla.'],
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
                'temel_formlar' => [
                    ['kod' => 'Form-04', 'ad' => 'Operasyon Kayıt Formu', 'zaman' => 'Sürekli'],
                    ['kod' => 'Form-18', 'ad' => 'Personel Mesai Tablosu Formu (Tahakkuk)', 'zaman' => 'Olay sonu'],
                    ['kod' => 'Form-22', 'ad' => 'Acil Satınalma / Talep Formu', 'zaman' => 'Her alımda'],
                    ['kod' => 'Form-25', 'ad' => 'Finans Yönetimi Kayıt Formu', 'zaman' => 'Sürekli'],
                ],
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
        ];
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

    /** WhatsApp veya e-posta ile hızlı bildirim için sade Türkçe tebliğ özeti üretir. */
    public static function hizliBildirimMetni(array $kart): string
    {
        $uye = $kart['uye'];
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
