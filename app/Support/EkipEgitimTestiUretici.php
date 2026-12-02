<?php

namespace App\Support;

use App\Models\Firma;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 4 Yasal İSG Ekibi için 10 Soruluk Değerlendirme Sınavı ve Cevap Anahtarı (PDF).
 * Kapsam: Çalışan Temsilcisi, İSG Kurulu, Risk Değerlendirme Ekibi, Acil Durum Destek Ekipleri.
 */
class EkipEgitimTestiUretici
{
    public const TURLER = [
        'calisan_temsilcisi' => 'Çalışan Temsilcisi Eğitimi Sınavı (6331 m.20)',
        'isg_kurulu' => 'İSG Kurulu Üyeleri Eğitimi Sınavı (İSG Kurulları Yön.)',
        'rd_ekibi' => 'Risk Değerlendirme Ekibi Eğitimi Sınavı (RD Yön. m.6)',
        'destek_ekibi' => 'Acil Durum Destek Ekipleri Eğitimi Sınavı (AD Yön. m.11)',
    ];

    /**
     * @return array{baslik: string, dayanak: string, gecme_notu: int, sorular: array<int, array{soru: string, secenekler: array<string, string>, dogru: string, aciklama: string}>}
     */
    public static function veri(string $tur): array
    {
        return match ($tur) {
            'calisan_temsilcisi' => [
                'baslik' => 'ÇALIŞAN TEMSİLCİSİ EĞİTİMİ DEĞERLENDİRME SINAVI',
                'dayanak' => '6331 sayılı Kanun m.20 & Çalışan Temsilcisi Tebliği',
                'gecme_notu' => 70,
                'sorular' => [
                    [
                        'soru' => '6331 sayılı Kanun m.20 uyarınca 51 ile 100 arasında çalışanı bulunan bir işyerinde en az kaç çalışan temsilcisi görevlendirilmelidir?',
                        'secenekler' => ['A' => '1 çalışan temsilcisi', 'B' => '2 çalışan temsilcisi', 'C' => '3 çalışan temsilcisi', 'D' => '4 çalışan temsilcisi'],
                        'dogru' => 'B',
                        'aciklama' => '6331 m.20/1: 2–50 arası 1, 51–100 arası 2, 101–500 arası 3 çalışan temsilcisi.',
                    ],
                    [
                        'soru' => 'Seçilen veya atanan çalışan temsilcisinin görev süresi kural olarak kaç yıldır?',
                        'secenekler' => ['A' => '1 yıl', 'B' => '2 yıl', 'C' => '3 yıl', 'D' => '5 yıl'],
                        'dogru' => 'D',
                        'aciklama' => 'Çalışan Temsilcisi Tebliği m.8/3 uyarınca seçilen temsilcinin görev süresi 5 yıldır.',
                    ],
                    [
                        'soru' => 'Birden fazla çalışan temsilcisinin bulunduğu işyerlerinde "Baş Temsilci" nasıl belirlenir?',
                        'secenekler' => ['A' => 'İşyeri hekimi tarafından atanır', 'B' => 'Çalışan temsilcileri arasında yapılacak seçimle belirlenir', 'C' => 'En kıdemli yönetici olur', 'D' => 'İSG uzmanı tarafından atanır'],
                        'dogru' => 'B',
                        'aciklama' => '6331 m.20/2 gereği baş temsilci, çalışan temsilcileri arasında yapılacak seçimle belirlenir.',
                    ],
                    [
                        'soru' => 'Aşağıdakilerden hangisi çalışan temsilcisinin yetkilerinden biri DEĞİLDİR?',
                        'secenekler' => ['A' => 'İSG ile ilgili çalışmalara katılmak ve çalışmaları izlemek', 'B' => 'Tehlike kaynağının yok edilmesi için işverenden tedbir istemek', 'C' => 'Çalışanlara tek taraflı disiplin/işten çıkarma cezası vermek', 'D' => 'Risk değerlendirmesi ve İSG kurulu çalışmalarına katılmak'],
                        'dogru' => 'C',
                        'aciklama' => 'Çalışan temsilcisinin disiplin cezası verme yetkisi yoktur; temsil, izleme ve teklif yetkisi vardır.',
                    ],
                    [
                        'soru' => 'İşyerinde aday çıkmaması veya seçimle belirlenememesi halinde çalışan temsilcisi nasıl görevlendirilir?',
                        'secenekler' => ['A' => 'Temsilci görevlendirilmez', 'B' => 'İşveren tarafından nitelikleri haiz çalışanlar arasından atama yoluyla görevlendirilir', 'C' => 'Belediye tarafından atanır', 'D' => 'Sadece sendika atayabilir'],
                        'dogru' => 'B',
                        'aciklama' => '6331 m.20/1: Seçimle belirlenemediği durumda işveren tarafından atama yoluyla görevlendirilir.',
                    ],
                    [
                        'soru' => 'Çalışan temsilcisinin görevini yürütmesi nedeniyle hakları konusunda 6331 sayılı Kanun ne öngörür?',
                        'secenekler' => ['A' => 'Görevini yürütmesi nedeniyle hakları kısıtlanamaz ve işveren gerekli imkanları sağlar', 'B' => 'Sadece mesai dışında görev yapabilir', 'C' => 'Ücretinden kesinti yapılabilir', 'D' => 'Yalnızca tehlikeli sınıfta hakları korunur'],
                        'dogru' => 'A',
                        'aciklama' => '6331 m.20/3: Çalışan temsilcileri ve destek elemanlarının görevlerini yürütmeleri nedeniyle hakları kısıtlanamaz.',
                    ],
                    [
                        'soru' => '6331 m.13 uyarınca ciddi ve yakın tehlike ile karşı karşıya kalan çalışan nereye başvurarak çalışmaktan kaçınma hakkını kullanabilir?',
                        'secenekler' => ['A' => 'Yalnızca mahkemeye', 'B' => 'İSG Kuruluna, kurulun bulunmadığı işyerlerinde işverene', 'C' => 'Sadece işyeri hemşiresine', 'D' => 'İnsan kaynakları ilan panosuna'],
                        'dogru' => 'B',
                        'aciklama' => '6331 m.13/1: Kurula, kurulun bulunmadığı işyerlerinde işverene başvurarak durumun tespitini talep edebilir.',
                    ],
                    [
                        'soru' => 'Çalışan temsilcisinin aday olabilmesi için Tebliğ m.6 kapsamında aranan temel nitelikler hangisinde doğru verilmiştir?',
                        'secenekler' => ['A' => 'En az 3 yıllık iş deneyimi, işyerinin tam süreli daimi çalışanı ve en az ortaokul mezunu olmak', 'B' => 'Üniversite mezunu ve İGU belgesi sahibi olmak', 'C' => 'Yalnızca yönetici pozisyonunda çalışmak', 'D' => 'En az 10 yıl aynı işyerinde çalışmak'],
                        'dogru' => 'A',
                        'aciklama' => 'Tebliğ m.6: Tam süreli daimi çalışan, en az 3 yıl iş deneyimi, en az ortaokul öğrenimi.',
                    ],
                    [
                        'soru' => 'Çalışan temsilcisi görevi sırasında öğrendiği işyeri mesleki sırları ve çalışanlara ait özel bilgilerle ilgili ne yapmakla yükümlüdür?',
                        'secenekler' => ['A' => 'Sosyal medyada paylaşabilir', 'B' => 'Gizli tutmakla yükümlüdür', 'C' => 'Rakip firmalara bildirebilir', 'D' => 'Yalnızca 1 yıl gizli tutar'],
                        'dogru' => 'B',
                        'aciklama' => 'Tebliğ m.9 uyarınca çalışan temsilcisi mesleki sırları ve kişisel verileri gizli tutmakla yükümlüdür.',
                    ],
                    [
                        'soru' => 'Çalışan temsilcisi seçimlerinin geçerli sayılabilmesi için çalışanların en az ne kadarının oylamaya katılması gerekir?',
                        'secenekler' => ['A' => 'Yüzde 10', 'B' => 'Yüzde 25', 'C' => 'Yarıdan bir fazlası (salt çoğunluk)', 'D' => 'Tamamı (%100)'],
                        'dogru' => 'C',
                        'aciklama' => 'Tebliğ m.8/2: Seçimlerin geçerli olması için işyerindeki çalışanların en az yarıdan bir fazlasının katılımı şarttır.',
                    ],
                ],
            ],
            'isg_kurulu' => [
                'baslik' => 'İSG KURULU ÜYELERİ EĞİTİMİ DEĞERLENDİRME SINAVI',
                'dayanak' => '6331 sayılı Kanun m.22 & İSG Kurulları Yönetmeliği',
                'gecme_notu' => 70,
                'sorular' => [
                    [
                        'soru' => '6331 sayılı Kanun m.22 uyarınca hangi işyerlerinde İSG Kurulu oluşturulması zorunludur?',
                        'secenekler' => ['A' => '10 ve daha fazla çalışanı bulunan tüm işyerlerinde', 'B' => '50 ve daha fazla çalışanın bulunduğu ve 6 aydan fazla süren sürekli işlerin yapıldığı işyerlerinde', 'C' => 'Sadece çok tehlikeli sınıftaki işyerlerinde', 'D' => '100 ve daha fazla çalışanı bulunan işyerlerinde'],
                        'dogru' => 'B',
                        'aciklama' => '6331 m.22/1: 50+ çalışan ve 6 aydan fazla süren sürekli işler.',
                    ],
                    [
                        'soru' => 'İSG Kurulu olağan toplantı periyotları tehlike sınıflarına göre (Çok Tehlikeli / Tehlikeli / Az Tehlikeli) en fazla kaç ayda bir yapılır?',
                        'secenekler' => ['A' => '1 ay / 2 ay / 3 ay', 'B' => '3 ay / 6 ay / 12 ay', 'C' => 'Her hafta / Ayda bir / 6 ayda bir', 'D' => 'Tüm sınıflarda yılda bir'],
                        'dogru' => 'A',
                        'aciklama' => 'İSG Kurulları Yönetmeliği m.9/1-a: Çok tehlikeli en az ayda 1, tehlikeli en fazla 2 ayda 1, az tehlikeli en fazla 3 ayda 1.',
                    ],
                    [
                        'soru' => 'İSG Kurulunun başkanı ve doğal sekreteri sırasıyla kimlerdir?',
                        'secenekler' => ['A' => 'Başkan: İGU, Sekreter: İşveren', 'B' => 'Başkan: İşveren veya işveren vekili, Sekreter: İş güvenliği uzmanı', 'C' => 'Başkan: İşyeri hekimi, Sekreter: Formen', 'D' => 'Başkan: Çalışan temsilcisi, Sekreter: İK sorumlusu'],
                        'dogru' => 'B',
                        'aciklama' => 'Yönetmelik m.6/2: Kurul başkanı işveren/vekili, sekreteri İGU (tam zamanlı İGU yoksa İK/idari işler sorumlusu).',
                    ],
                    [
                        'soru' => 'İSG Kurulu olağan toplantısının gündemi, yeri, günü ve saati kurul üyelerine toplantıdan en az kaç saat önce bildirilir?',
                        'secenekler' => ['A' => '12 saat', 'B' => '24 saat', 'C' => '48 saat', 'D' => '7 gün'],
                        'dogru' => 'C',
                        'aciklama' => 'Yönetmelik m.9/1-b: En az 48 saat önce kurul üyelerine bildirilir.',
                    ],
                    [
                        'soru' => 'İSG Kurulu kararları nasıl alınır ve oyların eşitliği halinde nasıl hareket edilir?',
                        'secenekler' => ['A' => 'Oy birliği şarttır', 'B' => 'Katılanların salt çoğunluğu ile alınır; eşitlikte başkanın oyu kararı belirler', 'C' => 'Yalnızca işverenin oyu geçerlidir', 'D' => 'Çekimser oylar kabul oyu sayılır'],
                        'dogru' => 'B',
                        'aciklama' => 'Yönetmelik m.9/1-e: Salt çoğunlukla karar alınır, çekimser oy kullanılamaz, eşitlikte başkanın oyu belirleyicidir.',
                    ],
                    [
                        'soru' => 'Kurul toplantısında alınan bir karara katılmayan üye tutanakta ne yapabilir?',
                        'secenekler' => ['A' => 'Tutanağı yırtabilir', 'B' => 'Gerekçeli muhalefet şerhi yazarak imzalayabilir', 'C' => 'Toplantıyı iptal edebilir', 'D' => 'Hiçbir beyanda bulunamaz'],
                        'dogru' => 'B',
                        'aciklama' => 'Kurul kararlarına katılmayan üye gerekçesini belirterek muhalefet şerhi düşebilir.',
                    ],
                    [
                        'soru' => 'Aşağıdaki durumlardan hangisinde İSG Kurulunun olağanüstü toplanması gerekir?',
                        'secenekler' => ['A' => 'Ölümlü, uzuv kayıplı veya ağır iş kazası halleri ya da özel önlem gerektiren tehlike doğduğunda', 'B' => 'Yalnızca yılbaşı dönemlerinde', 'C' => 'Yeni çalışan işe alındığında', 'D' => 'Sadece mali denetim olduğunda'],
                        'dogru' => 'A',
                        'aciklama' => 'Yönetmelik m.9/1-c: Ölümlü, uzuv kayıplı, ağır iş kazası veya özel tedbir gerektiren hallerde kurul olağanüstü toplanır.',
                    ],
                    [
                        'soru' => '6331 sayılı Kanun m.22 uyarınca işverenin, İSG Kurulunun mevzuata uygun kararları karşısındaki yükümlülüğü nedir?',
                        'secenekler' => ['A' => 'Yalnızca tavsiye niteliğindedir', 'B' => 'İSG mevzuatına uygun kurul kararlarını uygulamakla yükümlüdür', 'C' => 'Sadece maliyetsiz kararları uygular', 'D' => 'Bir sonraki yıl değerlendirir'],
                        'dogru' => 'B',
                        'aciklama' => '6331 m.22/1: İşveren, İSG mevzuatına uygun kurul kararlarını uygular.',
                    ],
                    [
                        'soru' => 'İSG Kurulunun görevleri arasında aşağıdakilerden hangisi YER ALIR?',
                        'secenekler' => ['A' => 'İşyerine özgü İSG iç yönergesi taslağı hazırlamak ve uygulanmasını izlemek', 'B' => 'Çalışanların maaş zamlarını belirlemek', 'C' => 'Vergi beyannamesi düzenlemek', 'D' => 'Şirket hisse devrini onaylamak'],
                        'dogru' => 'A',
                        'aciklama' => 'Yönetmelik m.8/1-a: İşyerinin niteliğine uygun İSG iç yönerge taslağı hazırlamak kurulun görevidir.',
                    ],
                    [
                        'soru' => 'İSG Kurul toplantısında alınan kararların ilan edilmesi ve saklanması konusunda doğru ifade hangisidir?',
                        'secenekler' => ['A' => 'Gizli tutulur, çalışanlara duyurulmaz', 'B' => 'Tutanak üyelerce imzalanır, ilgililere duyurulur ve kurul dosyasında saklanır', 'C' => 'Sadece sözlü olarak aktarılır', 'D' => '1 ay sonra imha edilir'],
                        'dogru' => 'B',
                        'aciklama' => 'Yönetmelik m.9/1-f: İmzalanan tutanaklar dosyada saklanır ve kararlar ilgililere duyurulur.',
                    ],
                ],
            ],
            'rd_ekibi' => [
                'baslik' => 'RİSK DEĞERLENDİRME EKİBİ EĞİTİMİ DEĞERLENDİRME SINAVI',
                'dayanak' => '6331 sayılı Kanun m.10 & İSG Risk Değerlendirmesi Yönetmeliği',
                'gecme_notu' => 70,
                'sorular' => [
                    [
                        'soru' => 'İSG Risk Değerlendirmesi Yönetmeliği m.6 uyarınca Risk Değerlendirme Ekibinde aşağıdakilerden hangisinin bulunması ZORUNLUDUR?',
                        'secenekler' => ['A' => 'İşveren/vekili, İGU, işyeri hekimi, çalışan temsilcileri, destek elemanları ve tüm birimleri temsil eden yetkin çalışanlar', 'B' => 'Yalnızca iş güvenliği uzmanı', 'C' => 'Sadece muhasebe ve insan kaynakları', 'D' => 'Dış denetim firması temsilcisi'],
                        'dogru' => 'A',
                        'aciklama' => 'RD Yönetmeliği m.6 gereği ekip çok katılımlı olarak oluşturulur.',
                    ],
                    [
                        'soru' => 'Risk değerlendirmesi tehlike sınıflarına göre (Çok Tehlikeli / Tehlikeli / Az Tehlikeli) en geç kaç yılda bir yenilenmelidir?',
                        'secenekler' => ['A' => '1 / 2 / 3 yıl', 'B' => '2 / 4 / 6 yıl', 'C' => '3 / 5 / 10 yıl', 'D' => 'Her yıl tüm sınıflarda'],
                        'dogru' => 'B',
                        'aciklama' => 'RD Yönetmeliği m.12/1: Çok tehlikeli 2, tehlikeli 4, az tehlikeli 6 yılda bir yenilenir.',
                    ],
                    [
                        'soru' => '"Tehlike" ve "Risk" kavramları arasındaki temel fark nedir?',
                        'secenekler' => ['A' => 'İkisi aynı anlamdadır', 'B' => 'Tehlike zarar verme potansiyelidir; risk, tehlikeden kaynaklanacak kayıp/yaralanmanın meydana gelme ihtimali ile şiddetinin bileşimidir', 'C' => 'Risk sadece kimyasallar içindir', 'D' => 'Tehlike sadece kaza olduktan sonra ortaya çıkar'],
                        'dogru' => 'B',
                        'aciklama' => '6331 m.3 tanımları: Tehlike potansiyeldir, risk olasılık × şiddet (veya frekans) bileşimidir.',
                    ],
                    [
                        'soru' => 'Risk kontrol adımları (Kontrol Hiyerarşisi) en etkili olandan en son çareye doğru nasıl sıralanır?',
                        'secenekler' => ['A' => 'KKD → İdari Önlem → Bertaraf Etme', 'B' => 'Kaynakta Yok Etme (Bertaraf) → İkame → Mühendislik/Toplu Koruma → İdari Önlem → KKD', 'C' => 'Uyarı Levhası → KKD → İkame', 'D' => 'Sadece eğitim ve KKD yeterlidir'],
                        'dogru' => 'B',
                        'aciklama' => '6331 m.5 ve RD Yön. m.10: Önce bertaraf ve toplu koruma, en son kişisel koruyucu donanım (KKD).',
                    ],
                    [
                        'soru' => 'Fine-Kinney risk değerlendirme metodunda risk skoru hangi 3 parametrenin çarpımıyla hesaplanır?',
                        'secenekler' => ['A' => 'Olasılık × Frekans × Şiddet', 'B' => 'Maliyet × Süre × Çalışan Sayısı', 'C' => 'Olasılık + Şiddet', 'D' => 'Bina Yaşı × Kat Sayısı × Şiddet'],
                        'dogru' => 'A',
                        'aciklama' => 'Fine-Kinney formülü: Risk Skoru = Olasılık (O) × Frekans (F) × Şiddet (Ş).',
                    ],
                    [
                        'soru' => 'Aşağıdaki durumlardan hangisinde risk değerlendirmesinin süresi dolmadan kısmen veya tamamen yenilenmesi ZORUNLUDUR?',
                        'secenekler' => ['A' => 'İş kazası, meslek hastalığı veya ramak kala olay meydana gelmesi ya da üretim teknolojisinin/işyerinin değişmesi', 'B' => 'Çalışanların yemek menüsünün değişmesi', 'C' => 'Firma logosunun yenilenmesi', 'D' => 'Sadece mevsim değişiminde'],
                        'dogru' => 'A',
                        'aciklama' => 'RD Yönetmeliği m.12/2: Kaza, ramak kala, taşınma, yeni makine/kimyasal, mevzuat değişikliği vb. hallerde yenilenir.',
                    ],
                    [
                        'soru' => 'Risk değerlendirmesi dokümanında aşağıdakilerden hangisinin bulunması zorunludur?',
                        'secenekler' => ['A' => 'Gerçekleştiren kişilerin adları, unvanları, İGU/İYH belge bilgileri, tarih, geçerlilik tarihi ve imzaları', 'B' => 'Yalnızca şirket vergi levhası', 'C' => 'Sadece çalışanların ev adresleri', 'D' => 'Sadece makine faturaları'],
                        'dogru' => 'A',
                        'aciklama' => 'RD Yönetmeliği m.11: Sayfaları numaralandırılmış, ekip üyelerince paraflı ve son sayfası imzalı olmalıdır.',
                    ],
                    [
                        'soru' => 'Asıl işveren – alt işveren ilişkisi bulunan işyerlerinde risk değerlendirmesi nasıl yürütülür?',
                        'secenekler' => ['A' => 'Alt işverenler risk değerlendirmesi yapmaz', 'B' => 'Her alt işveren kendi işine ilişkin risk değerlendirmesini yapar, asıl işveren koordinasyon ve kontrolü sağlar', 'C' => 'Sadece asıl işveren yapar, alt işverene verilmez', 'D' => 'Sadece inşaat sektöründe geçerlidir'],
                        'dogru' => 'B',
                        'aciklama' => 'RD Yönetmeliği m.15: Alt işverenler kendi işleri için yapar, bir nüshasını asıl işverene verir; asıl işveren koordine eder.',
                    ],
                    [
                        'soru' => 'Risk değerlendirmesinde özel politika gerektiren gruplar (gebe/emziren, genç, yaşlı, engelli çalışanlar) nasıl ele alınır?',
                        'secenekler' => ['A' => 'Genel risklerin dışında ayrıca ve öncelikli olarak değerlendirilir', 'B' => 'Değerlendirme dışı bırakılır', 'C' => 'Yalnızca işyeri hekimi not alır', 'D' => 'Sadece ofis işlerinde değerlendirilir'],
                        'dogru' => 'A',
                        'aciklama' => '6331 m.10/1-a ve RD Yönetmeliği m.8 uyarınca özel politika gerektiren gruplar ayrıca değerlendirilir.',
                    ],
                    [
                        'soru' => 'Risk değerlendirmesi sürecinde çalışanların ve temsilcilerinin rolü nedir?',
                        'secenekler' => ['A' => 'Sürece dahil edilmezler', 'B' => 'Tehlikelerin belirlenmesi ve önlemlerin uygulanmasında görüşleri alınır ve bilgilendirilirler', 'C' => 'Yalnızca sonuç dosyasını arşivlerler', 'D' => 'Sadece imza atarlar'],
                        'dogru' => 'B',
                        'aciklama' => 'RD Yönetmeliği m.13: Çalışanlar ve çalışan temsilcileri süreç boyunca bilgilendirilir ve görüşleri alınır.',
                    ],
                ],
            ],
            default => [
                'baslik' => 'ACİL DURUM DESTEK EKİPLERİ EĞİTİMİ DEĞERLENDİRME SINAVI',
                'dayanak' => 'Acil Durumlar Yönetmeliği m.11 & İlkyardım Yönetmeliği m.19',
                'gecme_notu' => 70,
                'sorular' => [
                    [
                        'soru' => 'İşyerlerinde Acil Durumlar Hakkında Yönetmelik m.11 gereği Söndürme, Kurtarma ve Koruma ekiplerinin her biri için (Çok Tehlikeli / Tehlikeli / Az Tehlikeli) kaç çalışana kadar en az 1 destek elemanı görevlendirilir?',
                        'secenekler' => ['A' => '30 / 40 / 50 çalışana kadar 1 kişi', 'B' => '10 / 20 / 30 çalışana kadar 1 kişi', 'C' => '50 / 100 / 150 çalışana kadar 1 kişi', 'D' => 'Tüm sınıflarda 100 çalışana 1 kişi'],
                        'dogru' => 'A',
                        'aciklama' => 'Acil Durumlar Yönetmeliği m.11/1: Çok tehlikelide 30, tehlikelide 40, az tehlikelide 50 çalışana kadar 1 destek elemanı.',
                    ],
                    [
                        'soru' => 'İlkyardım Yönetmeliği m.19 uyarınca sertifikalı ilkyardımcı bulundurma oranı (Çok Tehlikeli / Tehlikeli / Az Tehlikeli) nedir?',
                        'secenekler' => ['A' => '50 / 100 / 150 çalışana 1 ilkyardımcı', 'B' => '10 / 15 / 20 çalışana 1 ilkyardımcı', 'C' => '30 / 40 / 50 çalışana 1 ilkyardımcı', 'D' => 'Sadece 50+ çalışanlı işyerlerinde 1 kişi'],
                        'dogru' => 'B',
                        'aciklama' => 'İlkyardım Yönetmeliği m.19: Çok tehlikeli 10, tehlikeli 15, az tehlikeli 20 çalışana kadar 1 sertifikalı ilkyardımcı.',
                    ],
                    [
                        'soru' => 'Elektrik panosu veya enerjili elektrik ekipmanı yangınında aşağıdakilerden hangisi KESİNLİKLE KULLANILMAZ?',
                        'secenekler' => ['A' => 'Karbondioksitli (CO2) söndürücü', 'B' => 'Kuru Kimyevi Tozlu (KKT) söndürücü', 'C' => 'Su veya köpüklü söndürücü', 'D' => 'Önce elektrik enerjisinin kesilmesi'],
                        'dogru' => 'C',
                        'aciklama' => 'Su ve köpük iletken olduğundan elektrik yangınlarında çarpılma tehlikesi oluşturur; enerji kesilip CO2/KKT kullanılır.',
                    ],
                    [
                        'soru' => 'Taşınabilir yangın söndürme cihazı kullanımında doğru uygulama tekniği nedir?',
                        'secenekler' => ['A' => 'Pimi çek, alevin dibine yönelt, tetiğe bas, süpürme hareketi yap (rüzgarı arkana al)', 'B' => 'Alevin en üst ucuna rüzgara karşı sık', 'C' => 'Cihazı ters çevirip salla', 'D' => 'Kapalı odada tek başına duman içine gir'],
                        'dogru' => 'A',
                        'aciklama' => 'PASS tekniği: Pimi çek, alevin kaynağına (dibine) yönelt, rüzgarı arkaya alarak süpürme hareketiyle söndür.',
                    ],
                    [
                        'soru' => 'Acil tahliye alarmı çaldığında çalışanlar ve tahliye ekibi nasıl hareket etmelidir?',
                        'secenekler' => ['A' => 'Asansörle hızlıca aşağı inmelidir', 'B' => 'Asansör kullanmadan acil çıkış yönlendirmelerini izleyip Toplanma Alanında yoklama yaptırmalıdır', 'C' => 'Önce kişisel eşyaları toplamalıdır', 'D' => 'Pencereleri sonuna kadar açık bırakmalıdır'],
                        'dogru' => 'B',
                        'aciklama' => 'Tahliyede asansör kesinlikle kullanılmaz, acil çıkışlardan toplanma alanına geçilir ve baş sayımı/yoklama yapılır.',
                    ],
                    [
                        'soru' => 'İşyerlerinde acil durum tatbikatı yasal olarak en az ne sıklıkla yapılmalı ve tutanak altına alınmalıdır?',
                        'secenekler' => ['A' => 'Yılda en az 1 defa (maden işyerlerinde 6 ayda bir)', 'B' => '3 yılda bir', 'C' => '5 yılda bir', 'D' => 'Sadece yangın çıkarsa'],
                        'dogru' => 'A',
                        'aciklama' => 'Acil Durumlar Yönetmeliği m.13: Yılda en az 1 defa tatbikat yapılır ve raporlanır.',
                    ],
                    [
                        'soru' => 'B sınıfı yangınlar hangi tür yanıcı maddeleri ifade eder?',
                        'secenekler' => ['A' => 'Katı maddeler (ahşap, kağıt, tekstil)', 'B' => 'Yanıcı sıvılar (benzin, tiner, yağ, boya)', 'C' => 'Yanıcı gazlar (LPG, doğalgaz)', 'D' => 'Hafif metaller (magnezyum, alüminyum)'],
                        'dogru' => 'B',
                        'aciklama' => 'A: Katı, B: Sıvı, C: Gaz, D: Metal, F: Pişirme yağları.',
                    ],
                    [
                        'soru' => 'İlkyardımın temel uygulamaları (KBK) doğru sırada hangisidir?',
                        'secenekler' => ['A' => 'Kurtarma – Bildirme – Koruma', 'B' => 'Koruma – Bildirme (112) – Kurtarma', 'C' => 'İlaç verme – Taşıma – Bildirme', 'D' => 'Sadece ambulans beklemek'],
                        'dogru' => 'B',
                        'aciklama' => 'Önce olay yeri güvenliği (Koruma), ardından 112 acil çağrı (Bildirme) ve eğitimli müdahale (Kurtarma).',
                    ],
                    [
                        'soru' => 'Kimyasal sızıntı veya zehirli gaz yayılımı durumunda tahliye hangi yöne doğru yapılmalıdır?',
                        'secenekler' => ['A' => 'Rüzgar yönünde (rüzgar altına)', 'B' => 'Rüzgara dik veya rüzgar üstü (rüzgarı yüze/yana alarak) güvenli alana', 'C' => 'Bodrum katlara inerek', 'D' => 'Sızıntı kaynağına yaklaşarak'],
                        'dogru' => 'B',
                        'aciklama' => 'Gaz bulutu rüzgarla taşındığından rüzgar üstü veya rüzgara dik yönde yüksek/açık alana tahliye edilir.',
                    ],
                    [
                        'soru' => 'Acil Durum Planı tehlike sınıflarına göre en geç kaç yılda bir yenilenmelidir?',
                        'secenekler' => ['A' => 'Çok Tehlikeli: 2 yıl, Tehlikeli: 4 yıl, Az Tehlikeli: 6 yıl', 'B' => 'Her 10 yılda bir', 'C' => 'Sadece bina değiştiğinde', 'D' => 'Yenileme zorunluluğu yoktur'],
                        'dogru' => 'A',
                        'aciklama' => 'Acil Durumlar Yönetmeliği m.14: Çok tehlikeli 2, tehlikeli 4, az tehlikeli 6 yılda bir yenilenir.',
                    ],
                ],
            ],
        };
    }

    public static function pdf(string $tur, ?Firma $firma = null): StreamedResponse
    {
        $veri = static::veri($tur);

        $pdf = Pdf::loadView('pdf.ekip-egitim-testi', [
            'tur' => $tur,
            'veri' => $veri,
            'firma' => $firma,
        ])->setPaper('a4');

        $ad = 'ekip-egitim-sinavi-'.Str::slug($tur).'-'.Str::slug($firma?->unvan ?: 'genel').'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }
}
