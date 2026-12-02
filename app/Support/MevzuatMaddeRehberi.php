<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Doğrulanmış Türk İSG Mevzuatı Madde Rehberi & Tehlike → Resmî Madde Eşleştirici.
 * Mevzuat sayfası, AI Mevzuat Danışmanı, Risk Değerlendirmesi, DÖF ve Onaylı Defter
 * kayıtları için kesin yönetmelik/kanun madde atıflarını tek merkezden sunar.
 */
class MevzuatMaddeRehberi
{
    /** @return array<string, string> */
    public static function mevzuatlar(): array
    {
        return [
            '6331' => '6331 Sayılı İSG Kanunu',
            '5510' => '5510 Sayılı SSGSS Kanunu',
            'YAPI' => 'Yapı İşlerinde İSG Yönetmeliği',
            'IEY' => 'İş Ekipmanları Kullanımında SG Şartları Yön.',
            'RDY' => 'İSG Risk Değerlendirmesi Yönetmeliği',
            'ACIL' => 'İşyerlerinde Acil Durumlar Yönetmeliği',
            'KURUL' => 'İSG Kurulları Hakkında Yönetmelik',
            'EGITIM' => 'Çalışanların İSG Eğitimleri Yön. (RG 02.04.2026)',
            'KKD' => 'KKD\'lerin İşyerlerinde Kullanılması Yön.',
            'KIMYASAL' => 'Kimyasal Maddelerle Çalışmalarda SG Yön.',
            'PKD' => 'Patlayıcı Ortamların Tehlikelerinden Korunma Yön.',
            'YANGIN' => 'Binaların Yangından Korunması Yönetmeliği',
            'ELEKTRIK' => 'Elektrik Kuvvetli Akım & Topraklamalar Yön.',
            'GURULTU' => 'Gürültü & Titreşim Yönetmelikleri',
            'ELLE' => 'Elle Taşıma İşleri & Ekranlı Araçlar Yön.',
            'BINA' => 'İşyeri Bina ve Eklentileri Yönetmeliği',
            'ISARET' => 'Sağlık ve Güvenlik İşaretleri Yönetmeliği',
            'ILKYARDIM' => 'İlkyardım Yönetmeliği',
            'MESLEKI' => 'Mesleki Eğitim & MYK Yönetmelikleri',
            'MADEN' => 'Maden İşyerlerinde İSG Yönetmeliği',
        ];
    }

    /**
     * Doğrulanmış çekirdek İSG mevzuat madde ve fıkra rehberi.
     *
     * @return array<int, array{kod: string, mevzuat: string, madde: string, baslik: string, ozet: string, anahtarlar: array<int, string>}>
     */
    public static function maddeler(): array
    {
        return [
            // 6331 SAYILI İSG KANUNU
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.4', 'baslik' => 'İşverenin Genel Yükümlülüğü', 'ozet' => 'İşveren, çalışanların işle ilgili sağlık ve güvenliğini sağlamakla; mesleki risklerin önlenmesi, eğitim, bilgi verilmesi, araç-gereç temini ve tedbirlere uyulup uyulmadığını denetlemekle yükümlüdür.', 'anahtarlar' => ['işveren', 'genel yükümlülük', 'denetim', 'tedbir', 'koruma']],
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.5', 'baslik' => 'Risklerden Korunma İlkeleri', 'ozet' => 'Risklerden kaçınmak, kaçınılması mümkün olmayanları analiz etmek, kaynakta mücadele etmek ve toplu korunma tedbirlerine kişisel korunma tedbirlerine göre öncelik vermek esastır.', 'anahtarlar' => ['toplu koruma', 'risk', 'kaynakta mücadele', 'hiyerarşi']],
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.8', 'baslik' => 'İGU/İYH ve Onaylı Defter Bildirimi', 'ozet' => 'İGU ve işyeri hekimi tespit ve tavsiyelerini onaylı deftere yazar; onaylı deftere yazılan tespitler işverene tebliğ edilmiş sayılır. Hayati tehlike giderilmezse Bakanlığa bildirilir.', 'anahtarlar' => ['onaylı defter', 'tespit', 'tebliğ', 'hayati tehlike', 'igu']],
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.10', 'baslik' => 'Risk Değerlendirmesi ve Kontrol', 'ozet' => 'İşveren, iş sağlığı ve güvenliği yönünden risk değerlendirmesi yapmak veya yaptırmakla, belirlenen kontrol tedbirlerini ve koruyucu donanımları uygulamakla yükümlüdür.', 'anahtarlar' => ['risk değerlendirmesi', 'tehlike', 'kontrol tedbiri']],
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.11–12', 'baslik' => 'Acil Durum Planları, Yangın ve Tahliye', 'ozet' => 'İşveren acil durumları önceden değerlendirir, önleme/koruma/tahliye/yangın/ilkyardım için yeterli eğitimli personel görevlendirir ve düzenli tatbikat yapar.', 'anahtarlar' => ['acil durum', 'tahliye', 'tatbikat', 'yangın', 'toplanma']],
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.13', 'baslik' => 'Çalışmaktan Kaçınma Hakkı', 'ozet' => 'Ciddi ve yakın tehlike ile karşı karşıya kalan çalışanlar kurula veya işverene başvurarak gerekli tedbirler alınıncaya kadar çalışmaktan kaçınabilir.', 'anahtarlar' => ['çalışmaktan kaçınma', 'ciddi tehlike', 'yakın tehlike']],
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.14', 'baslik' => 'İş Kazası ve Meslek Hastalıklarının Kayıt ve Bildirimi', 'ozet' => 'İşveren bütün iş kazalarının ve meslek hastalıklarının kaydını tutar, inceleme yapar, ramak kala olayları değerlendirir ve iş kazası/meslek hastalığını 3 iş günü içinde SGK\'ya bildirir.', 'anahtarlar' => ['iş kazası', 'meslek hastalığı', 'ramak kala', 'sgk bildirim', '3 iş günü']],
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.15', 'baslik' => 'Sağlık Gözetimi (İşe Giriş / Periyodik Muayene)', 'ozet' => 'İşe girişte, iş değişikliğinde, iş kazası/meslek hastalığı veya sağlık nedeniyle tekrarlanan işten uzaklaşmalar sonrası işe dönüşte ve tehlike sınıfına göre periyodik sağlık muayenesi zorunludur.', 'anahtarlar' => ['muayene', 'sağlık raporu', 'ek-2', 'işe dönüş', 'periyodik muayene']],
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.17', 'baslik' => 'Çalışanların İSG Eğitimleri', 'ozet' => 'İşe başlamadan önce, çalışma yeri/iş değişikliğinde, iş ekipmanı değiştiğinde veya yeni teknoloji uygulandığında çalışanlara İSG eğitimi verilir; mesleki eğitim belgesi olmadan tehlikeli/çok tehlikeli işte çalıştırılamaz.', 'anahtarlar' => ['eğitim', 'işbaşı', 'oryantasyon', 'temel isg', 'mesleki eğitim']],
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.19', 'baslik' => 'Çalışanların Yükümlülükleri', 'ozet' => 'Çalışanlar makine, ekipman, koruyucu donanım ve güvenlik araçlarını doğru kullanmak, keyfi olarak çıkarmamak/değiştirmemek ve tehlikeli durumları derhal bildirmekle yükümlüdür.', 'anahtarlar' => ['çalışan yükümlülüğü', 'koruyucu sökme', 'talimat', 'kkd kullanmama']],
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.20', 'baslik' => 'Çalışan Temsilcisi Seçimi ve Ataması', 'ozet' => '2–50: 1, 51–100: 2, 101–500: 3, 501–1000: 4, 1001–2000: 5, 2001+: 6 çalışan temsilcisi seçimle, seçimle belirlenemediği durumda işverence atama ile görevlendirilir.', 'anahtarlar' => ['çalışan temsilcisi', 'seçim', 'atama', 'seçimsiz']],
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.22', 'baslik' => 'İş Sağlığı ve Güvenliği Kurulu', 'ozet' => '50 ve daha fazla çalışanın bulunduğu ve 6 aydan fazla süren sürekli işlerin yapıldığı işyerlerinde İSG Kurulu oluşturulur; kurul kararları işveren tarafından uygulanır.', 'anahtarlar' => ['kurul', '50 çalışan', 'toplantı', 'alt işveren kurul']],
            ['kod' => '6331', 'mevzuat' => '6331 s.K.', 'madde' => 'm.26', 'baslik' => 'İdari Para Cezaları (İPC)', 'ozet' => '6331 sayılı Kanun yükümlülüklerine aykırılık halinde çalışan sayısı (1–9, 10–49, 50+) ve tehlike sınıfına göre artırımlı idari para cezası uygulanır.', 'anahtarlar' => ['ceza', 'ipc', 'idari para cezası', 'teftiş']],

            // 5510
            ['kod' => '5510', 'mevzuat' => '5510 s.K.', 'madde' => 'm.13–14', 'baslik' => 'İş Kazası ve Meslek Hastalığı SGK Bildirimi', 'ozet' => 'İş kazası kazadan sonraki 3 iş günü, meslek hastalığı öğrenildiği tarihten itibaren 3 iş günü içinde SGK\'ya bildirilir.', 'anahtarlar' => ['sgk', 'iş kazası', 'bildirim', '3 iş günü', '5510']],

            // YAPI İŞLERİ YÖNETMELİĞİ
            ['kod' => 'YAPI', 'mevzuat' => 'Yapı İşleri İSG Yön.', 'madde' => 'm.5–8 & Ek-3', 'baslik' => 'Sağlık ve Güvenlik Planı (SGP) ve Ek-3 Bildirimi', 'ozet' => 'Yapı işine başlamadan önce SGP hazırlanır. 30 iş gününden fazla sürecek ve devamlı >20 çalışan veya >500 yevmiye işlerde Ek-3 bildirimi yapılır.', 'anahtarlar' => ['sgp', 'sağlık güvenlik planı', 'ek-3', 'koordinatör', 'şantiye', 'yapı işi']],
            ['kod' => 'YAPI', 'mevzuat' => 'Yapı İşleri İSG Yön.', 'madde' => 'Ek-4/A m.2–5', 'baslik' => 'Yüksekte Çalışma, Boşluklar, Kat Kenarları ve Toplu Koruma', 'ozet' => 'Döşeme, merdiven ve asansör boşlukları ile açık kat kenarlarında öncelikle korkuluk (üst, ara, eteklik), kapak, platform ve güvenlik ağı gibi toplu koruma tedbirleri uygulanır.', 'anahtarlar' => ['boşluk', 'asansör boşluğu', 'merdiven boşluğu', 'kat kenarı', 'korkuluk', 'yüksekte', 'çatı', 'güvenlik ağı', 'düşme']],
            ['kod' => 'YAPI', 'mevzuat' => 'Yapı İşleri İSG Yön.', 'madde' => 'Ek-4/A m.6–12', 'baslik' => 'İskele, Kalıp, Kazı, İksa ve Düşen Cisimler', 'ozet' => 'Cephe iskeleleri standartlara uygun kurulur ve kontrol edilir; 1,5 m üzeri kazılarda şev/iksa yapılır; düşen malzeme riskine karşı koruyucu önlemler alınır.', 'anahtarlar' => ['iskele', 'kalıp', 'kazı', 'hafriyat', 'iksa', 'şev', 'göçük', 'düşen nesne', 'moloz', 'demir', 'filiz']],

            // İŞ EKİPMANLARI YÖNETMELİĞİ
            ['kod' => 'IEY', 'mevzuat' => 'İş Ekipmanları Yön.', 'madde' => 'm.7 & Ek-III', 'baslik' => 'İş Ekipmanlarının Periyodik Kontrolü', 'ozet' => 'Basınçlı kaplar, kaldırma-iletme araçları (vinç, forklift, caraskal, manlift), tesisatlar ve tezgâhlar standartta belirtilmedikçe yılda en az 1 kez yetkili kişilerce kontrol edilir.', 'anahtarlar' => ['periyodik kontrol', 'vinç', 'forklift', 'kompresör', 'kazan', 'manlift', 'caraskal', 'ekipman', 'muayene']],
            ['kod' => 'IEY', 'mevzuat' => 'İş Ekipmanları Yön.', 'madde' => 'Ek-I m.2.8', 'baslik' => 'Makine Koruyucuları ve Acil Durdurma', 'ozet' => 'İş ekipmanının hareketli parçaları mekanik temas riskini önleyecek sabit veya kilitlemeli koruyucularla kapatılır; acil durdurma tertibatı kolay erişilebilir olur.', 'anahtarlar' => ['makine', 'koruyucu', 'siperlik', 'testere', 'spiral', 'taşlama', 'pres', 'abkant', 'cnc', 'torna', 'acil durdurma']],
            ['kod' => 'IEY', 'mevzuat' => 'İş Ekipmanları Yön.', 'madde' => 'Ek-II m.4', 'baslik' => 'Yüksekte Yapılan Geçici İşlerde Merdiven ve İskele', 'ozet' => 'El merdivenleri yalnız kısa süreli ve düşük riskli erişimde kullanılır; iskeleler yetkin kişi gözetiminde kurulur, sökülür ve periyodik kontrol edilir.', 'anahtarlar' => ['merdiven', 'iskele', 'platform', 'mobil iskele', 'gondol']],

            // RİSK DEĞERLENDİRMESİ YÖNETMELİĞİ
            ['kod' => 'RDY', 'mevzuat' => 'Risk Değerlendirmesi Yön.', 'madde' => 'm.6 & m.12', 'baslik' => 'RD Ekibi ve Yenileme Periyotları', 'ozet' => 'RD ekibi işveren/vekili, İGU, İYH, çalışan temsilcisi ve destek elemanından oluşur. Yenileme: Çok Tehlikeli 2, Tehlikeli 4, Az Tehlikeli 6 yılda bir.', 'anahtarlar' => ['risk ekibi', 'yenileme', '2 yıl', '4 yıl', '6 yıl']],

            // ACİL DURUMLAR YÖNETMELİĞİ
            ['kod' => 'ACIL', 'mevzuat' => 'Acil Durumlar Yön.', 'madde' => 'm.11–14', 'baslik' => 'Destek Elemanları, Tatbikat ve ADEP Yenileme', 'ozet' => 'Söndürme, kurtarma ve koruma ekiplerinin her biri için Çok Tehlikeli 30, Tehlikeli 40, Az Tehlikeli 50 çalışana 1 destek elemanı; yılda en az 1 tatbikat; yenileme 2/4/6 yıl.', 'anahtarlar' => ['destek elemanı', 'söndürme', 'kurtarma', 'koruma', 'tatbikat', 'adep', 'kroki']],

            // İSG KURULLARI YÖNETMELİĞİ
            ['kod' => 'KURUL', 'mevzuat' => 'İSG Kurulları Yön.', 'madde' => 'm.6, m.8, m.9', 'baslik' => 'Kurul Üyeleri, Toplantı Periyodu ve Muhalefet Şerhi', 'ozet' => 'Kurul Çok Tehlikeli ayda 1, Tehlikeli 2 ayda 1, Az Tehlikeli 3 ayda 1 toplanır; kararlar salt çoğunlukla alınır, muhalif üyeler tutanağa muhalefet şerhi işleyebilir (m.9/5).', 'anahtarlar' => ['kurul', 'şerh', 'muhalefet', 'toplantı', 'yeter sayı']],

            // EĞİTİM YÖNETMELİĞİ (RG 02.04.2026)
            ['kod' => 'EGITIM', 'mevzuat' => 'İSG Eğitimleri Yön. (RG 02.04.2026)', 'madde' => 'm.6, m.7, m.11, m.12', 'baslik' => 'Temel/Tekrar Eğitim Süreleri, İşbaşı ve Uzaktan Eğitim', 'ozet' => 'İlk defa 8/12/16 saat (tekrar 3/2/1 yıl); işe başlamadan en az 2 saat yüz yüze işbaşı eğitimi; iş kazası/6 ay ara sonrası dönüş eğitimi; Tehlikeli/Çok Tehlikeli sınıfta 4. Bölüm yüz yüze zorunludur.', 'anahtarlar' => ['eğitim', 'online', 'uzaktan', 'karma', 'yüz yüze', 'işbaşı', 'dönüş eğitimi', '8 saat', '12 saat', '16 saat']],

            // KKD YÖNETMELİĞİ
            ['kod' => 'KKD', 'mevzuat' => 'KKD Yönetmeliği', 'madde' => 'm.6–8', 'baslik' => 'KKD Temini, CE Standardı ve Kullanım Eğitimi', 'ozet' => 'KKD çalışanlara ücretsiz verilir, CE/EN standartlarına uygun seçilir, kullanım ve bakım eğitimi verilerek zimmetle teslim edilir.', 'anahtarlar' => ['kkd', 'baret', 'eldiven', 'gözlük', 'ayakkabı', 'emniyet kemeri', 'maske', 'zimmet']],

            // KİMYASAL & PKD
            ['kod' => 'KIMYASAL', 'mevzuat' => 'Kimyasal Maddeler Yön.', 'madde' => 'm.6–9', 'baslik' => 'Kimyasal Risk Değerlendirmesi ve GBF (SDS)', 'ozet' => 'Tüm kimyasalların Türkçe Güvenlik Bilgi Formu (SDS) bulundurulur, ortam ölçümü/havalandırma yapılır, uyuşmayan maddeler ayrı depolanır.', 'anahtarlar' => ['kimyasal', 'sds', 'gbf', 'boya', 'tiner', 'solvent', 'asit', 'buhar', 'toz', 'silika']],
            ['kod' => 'PKD', 'mevzuat' => 'Patlayıcı Ortamlar Yön.', 'madde' => 'm.6 & m.10', 'baslik' => 'Patlamadan Korunma Dokümanı (PKD) ve ATEX', 'ozet' => 'Patlayıcı gaz/buhar/toz ihtimali bulunan işyerlerinde PKD hazırlanır, tehlikeli bölgeler (Zone 0/1/2, 20/21/22) belirlenir ve Ex-proof ekipman kullanılır.', 'anahtarlar' => ['pkd', 'atex', 'patlama', 'ex-proof', 'toz boya', 'lpg', 'doğalgaz', 'akü şarj']],

            // YANGIN YÖNETMELİĞİ
            ['kod' => 'YANGIN', 'mevzuat' => 'Binaların Yangından Korunması Yön.', 'madde' => 'm.99, m.124–130', 'baslik' => 'Yangın Söndürücüler, Kaçış Yolları ve Periyodik Kontrol', 'ozet' => 'Yangın tüpleri 6 ayda bir kontrol, yılda bir bakım görür; düşük tehlikede her 500 m², orta ve yüksek tehlikede her 250 m² için uygun tip söndürücü bulunur; acil çıkış kapıları kilitlenmez ve kaçış yolları açık tutulur.', 'anahtarlar' => ['yangın', 'tüp', 'söndürücü', 'acil çıkış', 'kaçış yolu', 'sprinkler', 'alarm', 'kaynak']],

            // ELEKTRİK
            ['kod' => 'ELEKTRIK', 'mevzuat' => 'Elektrik Topraklamalar & EKAT Yön.', 'madde' => 'Topraklama m.10 / EKAT m.5–18', 'baslik' => 'Topraklama, Kaçak Akım Rölesi, Pano Güvenliği ve EKED', 'ozet' => 'Metal gövdeli ekipman ve panolar topraklanır, 30 mA kaçak akım rölesi kullanılır, pano önü izole paspas ve kilitli kapak sağlanır; enerji kesilmeden bakım yapılmaz.', 'anahtarlar' => ['elektrik', 'pano', 'topraklama', 'kaçak akım', 'kablo', 'priz', 'loto', 'eked', 'jeneratör', 'ark']],

            // GÜRÜLTÜ & TİTREŞİM
            ['kod' => 'GURULTU', 'mevzuat' => 'Gürültü & Titreşim Yön.', 'madde' => 'Gürültü m.5–8 / Titreşim m.5', 'baslik' => 'Maruziyet Eylem/Sınır Değerleri ve Ortam Ölçümü', 'ozet' => 'Gürültüde 80 dB(A) kulak koruyucu hazır, 85 dB(A) zorunlu kullanım, 87 dB(A) sınır değerdir; akredite iş hijyeni ölçümü yapılır.', 'anahtarlar' => ['gürültü', 'desibel', 'kulaklık', 'titreşim', 'kırıcı', 'hilti', 'kompaktör', 'ortam ölçümü']],

            // ELLE TAŞIMA & EKRANLI ARAÇ
            ['kod' => 'ELLE', 'mevzuat' => 'Elle Taşıma & Ekranlı Araçlar Yön.', 'madde' => 'm.5–7', 'baslik' => 'Ergonomi, Mekanik Taşıma Önceliği ve Ofis Çalışması', 'ozet' => 'Elle taşımadan kaçınmak için transpalet/araba gibi mekanik araçlar kullanılır; ekranlı araçlarda ergonomik oturma, aydınlatma ve göz muayenesi sağlanır.', 'anahtarlar' => ['ergonomi', 'elle taşıma', 'bel', 'sırt', 'ofis', 'ekranlı araç', 'bilgisayar', 'transpalet']],

            // BİNA, İŞARET, İLKYARDIM, MESLEKİ, MADEN
            ['kod' => 'BINA', 'mevzuat' => 'İşyeri Bina ve Eklentileri Yön.', 'madde' => 'Ek-1', 'baslik' => 'Aydınlatma, Havalandırma, Zemin, Termal Konfor ve Trafik', 'ozet' => 'İşyeri zemini kaymaz ve engelsiz, aydınlatma ve havalandırma yeterli, araç-yaya yolları ayrı ve termal konfor uygun tutulur.', 'anahtarlar' => ['aydınlatma', 'havalandırma', 'zemin', 'kayma', 'takılma', 'termal', 'sıcak', 'soğuk', 'yaya yolu', 'trafik']],
            ['kod' => 'ISARET', 'mevzuat' => 'Sağlık ve Güvenlik İşaretleri Yön.', 'madde' => 'm.5 & Ek-I–VIII', 'baslik' => 'Uyarı, Yasaklayıcı, Emredici Levhalar ve El İşaretleri', 'ozet' => 'Toplu korumayla tamamen giderilemeyen riskler görünür güvenlik levhalarıyla işaretlenir; vinç/manevra işlerinde standart el işaretleri kullanılır.', 'anahtarlar' => ['levha', 'tabela', 'işaret', 'uyarı', 'işaretçi', 'sapancı', 'barikat']],
            ['kod' => 'ILKYARDIM', 'mevzuat' => 'İlkyardım Yönetmeliği', 'madde' => 'm.19', 'baslik' => 'Sertifikalı İlkyardımcı Kontenjanı', 'ozet' => 'Çok Tehlikeli sınıfta her 10, Tehlikeli sınıfta her 15, Az Tehlikeli sınıfta her 20 çalışana 1 sertifikalı ilkyardımcı bulundurulur (belge geçerliliği 3 yıl).', 'anahtarlar' => ['ilkyardım', 'ilkyardımcı', 'ecza dolabı', 'kontenjan']],
            ['kod' => 'MESLEKI', 'mevzuat' => 'Mesleki Eğitim Yön. & 5544 s.K.', 'madde' => 'm.5–6', 'baslik' => 'MYK Mesleki Yeterlilik ve Operatör Belgesi', 'ozet' => 'Tehlikeli ve çok tehlikeli işlerde (kalıpçı, demirci, sıvacı, kaynakçı, vinç/forklift/ekskavatör operatörü vb.) MYK/ustalık/operatör belgesi olmadan çalıştırma yapılamaz.', 'anahtarlar' => ['myk', 'mesleki yeterlilik', 'operatör belgesi', 'ehliyet', 'src', 'ateşçi']],
            ['kod' => 'MADEN', 'mevzuat' => 'Maden İşyerlerinde İSG Yön.', 'madde' => 'm.5, Ek-1–3', 'baslik' => 'Sağlık ve Güvenlik Dokümanı (SGD), Tahkimat, Havalandırma ve ÖFK', 'ozet' => 'Madenlerde SGD ve zorunlu yönergeler (havalandırma, tahkimat, nakliyat, patlayıcı) hazırlanır; yeraltında gaz ölçümü ve ferdi kurtarıcı (ÖFK) zorunludur.', 'anahtarlar' => ['maden', 'ocak', 'şev', 'tahkimat', 'öfk', 'ferdi kurtarıcı', 'patlatma', 'sgd']],
        ];
    }

    /**
     * Mevzuat sayfasında anlık arama / filtreleme.
     *
     * @return array<int, array{kod: string, mevzuat: string, madde: string, baslik: string, ozet: string, anahtarlar: array<int, string>}>
     */
    public static function ara(string $sorgu = '', string $mevzuatKod = 'tumu'): array
    {
        $terim = Str::lower(trim($sorgu));

        return collect(static::maddeler())
            ->filter(fn (array $m) => $mevzuatKod === 'tumu' || $m['kod'] === $mevzuatKod)
            ->filter(function (array $m) use ($terim): bool {
                if ($terim === '') {
                    return true;
                }
                $metin = Str::lower($m['mevzuat'].' '.$m['madde'].' '.$m['baslik'].' '.$m['ozet'].' '.implode(' ', $m['anahtarlar']));

                return Str::contains($metin, $terim);
            })
            ->values()
            ->all();
    }

    /**
     * Verilen tehlike / bulgu / DÖF / onaylı defter metni için en ilgili doğrulanmış mevzuat maddelerini önerir.
     *
     * @return array<int, array{kod: string, mevzuat: string, madde: string, baslik: string, ozet: string, skor: int}>
     */
    public static function tehlikeIcinOner(string $metin, int $limit = 3): array
    {
        $kucuk = Str::lower(trim($metin));
        if ($kucuk === '') {
            return [];
        }

        $sonuclar = [];
        foreach (static::maddeler() as $m) {
            $skor = 0;
            foreach ($m['anahtarlar'] as $kw) {
                if (Str::contains($kucuk, Str::lower($kw))) {
                    $skor += str_contains($kw, ' ') ? 4 : 2;
                }
            }
            if (Str::contains($kucuk, Str::lower($m['baslik']))) {
                $skor += 3;
            }
            if ($skor > 0) {
                $sonuclar[] = [
                    'kod' => $m['kod'],
                    'mevzuat' => $m['mevzuat'],
                    'madde' => $m['madde'],
                    'baslik' => $m['baslik'],
                    'ozet' => $m['ozet'],
                    'skor' => $skor,
                ];
            }
        }

        usort($sonuclar, fn (array $a, array $b) => $b['skor'] <=> $a['skor']);

        return array_slice($sonuclar, 0, $limit);
    }

    /** Verilen tehlike/bulgu metni için tek satırlık resmî mevzuat dayanak atfı üretir. */
    public static function dayanakMetni(string $metin, int $limit = 2): ?string
    {
        $oneriler = static::tehlikeIcinOner($metin, $limit);
        if ($oneriler === []) {
            return null;
        }

        return collect($oneriler)
            ->map(fn (array $o) => $o['mevzuat'].' '.$o['madde'].' ('.$o['baslik'].')')
            ->implode('; ');
    }
}
