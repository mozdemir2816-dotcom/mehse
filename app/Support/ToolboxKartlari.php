<?php

namespace App\Support;

/**
 * Sahada mobil cihazdan okunup imzalanabilen 102 hazır Toolbox (iş başı) konuşma kartı.
 * Her kart kategori + başlık + 5 maddelik pratik saha brifingi içerir; imza föyü PDF'i
 * (pdf.toolbox-imza-foyu) doğrudan bu kartlardan üretilir.
 */
class ToolboxKartlari
{
    /** @return array<string, string> */
    public static function kategoriler(): array
    {
        return [
            'insaat' => 'İnşaat, Boşluk & Yüksekte Çalışma',
            'kazi_iskele_vinc' => 'Kazı, İskele, Kalıp & Kaldırma',
            'elektrik_loto' => 'Elektrik & Kilitleme-Etiketleme (LOTO)',
            'makine_kaynak' => 'Makine, El Aleti & Sıcak İşler',
            'kimyasal_yangin' => 'Kimyasal, Yangın, ATEX & Basınçlı Kap',
            'forklift_trafik' => 'Forklift, Depo & Araç Trafiği',
            'kkd_solunum' => 'KKD, Toz, Gürültü & Titreşim',
            'ergonomi_saglik' => 'Ergonomi, Ofis, Hijyen & Termal',
            'acil_durum' => 'Acil Durum, Tatbikat & Olay Bildirimi',
            'ozel_alanlar' => 'Kapalı Alan, Maden, Su & Taşeron',
        ];
    }

    /** @return array<string, array{baslik: string, kategori: string, maddeler: array<int, string>}> */
    public static function liste(): array
    {
        $kartlar = [
            // --- MEVCUT 6 ANAHTAR (geriye dönük tam uyumlu!) ---
            'iskele' => ['kategori' => 'kazi_iskele_vinc', 'baslik' => 'İskele Güvenliği', 'maddeler' => [
                'İskele kurulumu yetkin ve eğitimli personel tarafından yapılır; kullanım öncesi etiket ve kontrol formu kontrol edilir.',
                'Zemin sağlam ve düz olmalı, ayaklar taban plakasına oturmalıdır.',
                '2 metreyi aşan çalışma katlarında korkuluk, ara korkuluk ve topuk tahtası bulunmalıdır.',
                'Platformlara tırmanma yalnız iç merdivenlerden yapılır; iskele çaprazlarına tırmanılmaz.',
                'Rüzgar, yağış veya hasar şüphesinde çalışma durdurulur; iskele yeniden kontrol edilmeden kullanılmaz.',
            ]],
            'sicak_is' => ['kategori' => 'makine_kaynak', 'baslik' => 'Sıcak İşler (Kaynak / Taşlama)', 'maddeler' => [
                'Sıcak iş izni alınmadan çalışmaya başlanmaz; izin süresi ve alanı kontrol edilir.',
                'Çalışma alanındaki yanıcı malzemeler uzaklaştırılır veya yanmaz örtüyle korunur.',
                'Yangın söndürücü hazır bulundurulur; gerekirse yangın gözcüsü görevlendirilir.',
                'Kaynak maskesi, eldiven ve alev almaz iş elbisesi giyilir; kıvılcım yönü kontrol edilir.',
                'İş bitiminde alan en az 30-60 dakika gözlenir; sıcak parçalar işaretlenir.',
            ]],
            'kapali_alan' => ['kategori' => 'ozel_alanlar', 'baslik' => 'Kapalı Alan Çalışması', 'maddeler' => [
                'Kapalı alana giriş için yazılı izin ve gaz ölçümü (O₂, yanıcı, toksik) zorunludur.',
                'Giriş yapan kişi dışında dışarıda sürekli gözetleyici bulunur; iletişim kesilmez.',
                'Havalandırma sağlanır; kurtarma ekipmanı ve emniyet kemeri/halatı hazır tutulur.',
                'Hiçbir koşulda kurtarma amacıyla yetkisiz kişi içeri girmez; önce yardım istenir.',
                'Çalışma bitince alan sayılır, izin kapatılır ve girişler kapatılır.',
            ]],
            'forklift' => ['kategori' => 'forklift_trafik', 'baslik' => 'Forklift / İstif Makineleri', 'maddeler' => [
                'Yalnızca operatör belgesi olan kişiler forklift kullanır; günlük kontrol formu doldurulur.',
                'Yük kaldırılırken çatallar tam altına sokulur, yük düşük konumda taşınır.',
                'Yaya yollarında hız sınırına uyulur; köşelerde korna çalınır.',
                'Kapasite plakasındaki yük sınırı aşılmaz; çatalda insan taşınmaz.',
                'Park halinde çatallar yere indirilir, kontak kapatılır, el freni çekilir.',
            ]],
            'elektrik' => ['kategori' => 'elektrik_loto', 'baslik' => 'Elektrik Güvenliği', 'maddeler' => [
                'Elektrik işleri yalnız yetkili personel tarafından yapılır; kilitleme-etiketleme uygulanır.',
                'Hasarlı kablo, priz ve fişler kullanılmaz; arızalı ekipman işaretlenerek kaldırılır.',
                'Islak ortamda çalışan ekipmanlarda kaçak akım rölesi ve topraklama kontrol edilir.',
                'Uzatma kablosu yerde ezilecek biçimde bırakılmaz; çoklu priz aşırı yüklenmez.',
                'Elektrik çarpmasında önce enerji kesilir, sonra müdahale edilir ve 112 aranır.',
            ]],
            'kimyasal' => ['kategori' => 'kimyasal_yangin', 'baslik' => 'Kimyasal Madde Kullanımı', 'maddeler' => [
                'Kullanmadan önce Güvenlik Bilgi Formu (SDS) okunur; etiket ve piktogramlar kontrol edilir.',
                'Uygun KKD (eldiven, gözlük, maske) kullanılır; kimyasallar yalnız etiketli kaplarda saklanır.',
                'Birbiriyle tepkimeye girebilecek kimyasallar ayrı yerlerde depolanır.',
                'Dökülme halinde alan boşaltılır, uygun emici malzeme kullanılır, amir bilgilendirilir.',
                'Göz veya cilt temasında bol suyla en az 15 dakika yıkanır ve sağlık birimine başvurulur.',
            ]],
        ];

        // 96 ek saha konuşma kartı (toplam 102 kart!) — kısa tanım + 5 somut saha kuralı otomatik derlenir
        $ekler = [
            // 1. İNŞAAT, BOŞLUK & YÜKSEKTE ÇALIŞMA
            ['insaat_bosluklar', 'insaat', 'Şantiye Boşlukları, Merdiven ve Asansör Şaftları', [
                'Merdiven, asansör, tesisat ve döşeme boşlukları şantiyedeki en yüksek ölümcül düşme riskidir.',
                'Tüm boşluklar sağlam taşıyıcı kapak/ızgara veya 110 cm üst, 55 cm ara korkuluk ve 15 cm eteklikle kapatılır.',
                'Boşluk kapağı veya kenar korkuluğu hiçbir gerekçeyle izinsiz sökülmez; zorunlu sökümde hemen geri takılır.',
                'Karanlık katlarda ve korkuluksuz kat/balkon kenarlarında yaklaşma yapılmaz; tam vücut kemeri + yaşam hattı kullanılır.',
                'Açık veya hasarlı boşluk kapağı gördüğünüzde alanı şeritlendirip derhal şantiye şefine bildirin.',
            ]],
            ['yuksekte_calisma', 'insaat', 'Yüksekte Güvenli Çalışma ve Düşme Durdurma', [
                'Yüksekte çalışmada öncelik her zaman toplu koruma (korkuluk, platform, güvenlik ağı) önlemlerindedir.',
                'Tam vücut emniyet kemeri (EN 361) ve şok emicili çift lanyard (EN 355) her kullanım öncesi kontrol edilir.',
                'Lanyard kancası omuz hizasının üstünde sertifikalı ankraj/yaşam hattına bağlanır; %100 bağlı kal kuralı uygulanır.',
                'Şiddetli rüzgâr, fırtına, buzlanma ve yıldırım riskinde yüksekte çalışma derhal durdurulur.',
                'Düşme sonrası askıda kalma travmasına karşı kurtarma planı ve ekipmanı sahada hazır tutulur.',
            ]],
            ['cati_calismasi', 'insaat', 'Çatı Üzerinde Güvenli Çalışma', [
                'Kırılgan çatı kaplamalarına (eternit, polikarbon, ışıklık) asla doğrudan basılmaz; yürüyüş tahtası kullanılır.',
                'Çatı kenarlarında geçici kenar koruma korkuluğu veya sertifikalı yatay yaşam hattı kurulmadan çıkılmaz.',
                'Çatıya malzeme elle taşınmaz; vinç, manitou veya korumalı yük asansörü kullanılır.',
                'Çene bantlı baret, kaymaz tabanlı ayakkabı ve tam vücut emniyet kemeri zorunludur.',
                'Çatıda pürmüz/membran yalıtımında yangın söndürücü hazır bulundurulur ve LPG tüpü dik sabitlenir.',
            ]],
            ['dusen_cisimler', 'insaat', 'Yüksekten Malzeme Düşmesini Önleme', [
                'Kat kenarlarına, iskelelere ve korkuluk diplerine tuğla, kalıp parçası ve el aleti bırakılmaz.',
                'Yüksekte kullanılan el aletleri alet bağlama ipi (lanyard) ile sabitlenir; alt kotta çalışma alanı kapatılır.',
                'Aşağıya kesinlikle malzeme/moloz atılmaz; kapalı moloz şutu veya vinç sepeti kullanılır.',
                'Bina girişleri ve yürüyüş koridorları üstten korumalı sundurma ve yakalama ağı ile kapatılır.',
                'Şantiye sahasında baret her koşulda çene bandı uygun biçimde takılı kullanılır.',
            ]],
            ['merdiven_uc_nokta', 'insaat', 'Seyyar Merdivenler ve Üç Nokta Kuralı', [
                'Merdiven yalnız kısa süreli erişim içindir; uzun süreli çalışma için iskele veya platform kullanılır.',
                'Dayama merdiven 1:4 eğimle kurulur, kaymaz ayakları kontrol edilir ve üst noktadan en az 1 m taşırılır.',
                'Tırmanırken iki el bir ayak veya iki ayak bir el temas edecek şekilde 3 nokta kuralı uygulanır.',
                'Merdivenin en üst 3 basamağına çıkılmaz; yana doğru uzanmak yerine merdiven yeniden konumlandırılır.',
                'Elektrik işlerinde kesinlikle alüminyum değil, yalıtkan fiberglas merdiven kullanılır.',
            ]],
            ['manlift_platform', 'insaat', 'Personel Yükseltici Platform (Manlift) Güvenliği', [
                'Manlift yalnız eğitimli/yetkili personelce kullanılır; periyodik kontrol ve günlük fonksiyon testi yapılır.',
                'Zemin düz, sağlam ve boşluksuz olmalı; platform yüksekteyken çukur/eğimli alanda yürütülmez.',
                'Sepet içinde tam vücut emniyet kemeri kısa lanyardla sepet ankrajına bağlanır; korkuluğa çıkılmaz.',
                'Sepet yük kapasitesi aşılmaz, rüzgâr sınırı (genellikle 12,5 m/s) aşılınca platform indirilir.',
                'Enerji nakil hatlarına güvenlik mesafesi korunur; çalışma alanı altından yaya geçişi kapatılır.',
            ]],
            ['asma_iskele_gondol', 'insaat', 'Asma İskele (Gondol) Güvenliği', [
                'Gondol kurulumu ve taşıyıcı karşı ağırlıkları yetkili teknik ekipçe onaylanmadan kullanılmaz.',
                'Her çalışan bağımsız dikey yaşam hattına düşme durdurucu (şaryo) ile bağlanır; gondola bağlanmaz.',
                'Taşıyıcı çelik halat, emniyet freni (blokstop) ve aşırı yük sensörü her vardiya başında test edilir.',
                'Kuvvetli rüzgârda gondol zemine indirilir, enerji kesilir ve sepet sabitlenir.',
                'Gondol içine aşırı malzeme yığılmaz; giriş-çıkış yalnız güvenli zeminden yapılır.',
            ]],
            ['duvar_siva_boya', 'insaat', 'Duvar Örme, Sıva ve Cephe Boya İşleri', [
                'Tuğla/gazbeton kesiminde sulu kesim veya toz maskesi (FFP2) ve koruyucu gözlük kullanılır.',
                'Harç ve sıva pompalarında basınçlı hortum kelepçeleri kontrol edilir; tıkanmada basınç boşaltılmadan açılmaz.',
                'Yüksek duvar ve cephe işlerinde derme çatma sehpa/varil üstüne çıkılmaz; korkuluklu mobil iskele kurulur.',
                'İç mekân boya ve tiner uygulamalarında sürekli havalandırma sağlanır; organik buhar maskesi takılır.',
                'Sıva zımparası (zürafa) ve basınçlı yıkamada elektrik kabloları sudan uzak tutulur.',
            ]],
            ['cocuk_ve_insaat', 'insaat', 'Şantiye Çevre Güvenliği ve Yetkisiz Giriş', [
                'Şantiye çevresi en az 2 metre sağlam perde/çit ile kapatılır; çocuk ve yetkisiz kişilerin girişi önlenir.',
                'Ziyaretçi ve sürücüler güvenlik noktasından kayıtla, baret ve reflektörlü yelekle refakatli girer.',
                'Kazı çukurları ve malzeme istifleri akşamları aydınlatılır ve uyarı levhalarıyla işaretlenir.',
                'Araç çıkışlarında tekerlek temizliği ve trafik işaretçisi ile çevre yol güvenliği sağlanır.',
                'Mesai bitiminde tüm iş makinelerinin kontağı kapatılır, elektrik panoları kilitlenir.',
            ]],
            ['guvenlik_aglari', 'insaat', 'Güvenlik Ağları ve Geçici Kenar Koruma', [
                'Güvenlik ağları TS EN 1263 standardına uygun kurulur; ankraj mesafeleri ve sarkma payı kontrol edilir.',
                'Ağ içine düşen moloz, demir ve ahşap parçalar düzenli temizlenir; ağda delik/yanık varsa değiştirilir.',
                'Ağların UV yaşlanma/test iplikleri üretici periyoduna göre kontrol edilir.',
                'Geçici kenar koruma direkleri ve kelepçeleri gevşeklik açısından haftalık kontrol edilir.',
                'Ağ ve korkuluklar kesinlikle malzeme depolama veya çalışma platformu olarak kullanılmaz.',
            ]],

            // 2. KAZI, İSKELE, KALIP & KALDIRMA
            ['kazi_hendek', 'kazi_iskele_vinc', 'Kazı, Hafriyat ve Hendek Güvenliği', [
                'Kazıya başlamadan önce elektrik, doğalgaz, su ve iletişim hatları dedektör ve proje ile tespit edilir.',
                '1,5 m derinliği aşan kazılarda zemin sınıfına göre şevlendirme veya iksa/shoring sistemi zorunludur.',
                'Hafriyat toprağı ve iş makineleri kazı kenarından en az 1 m (derin kazıda daha fazla) uzakta tutulur.',
                'Kazı içinde her 25 metrede bir güvenli iniş-çıkış merdiveni ve üst geçişlerde 80 cm korkuluklu köprü kurulur.',
                'Yağış, don çözülmesi ve titreşim sonrası kazı şevleri kontrol edilmeden içeri girilmez.',
            ]],
            ['zemin_iyilestirme', 'kazi_iskele_vinc', 'Zemin İyileştirme, Fore Kazık ve Jet Grout', [
                'Fore kazık ve ankraj makineleri zemin taşıma gücü kontrol edilmiş düz platformda kurulur.',
                'Yüksek basınçlı enjeksiyon hortumlarına kamçılama emniyet halatı takılır; basınçlı hatlara yaklaşılmaz.',
                'Donatı kafesi ve tremi borusu indirilirken vinç etki alanına yetkisiz personel girmez.',
                'Çimento silosu ve bentonit mikseri bakımında enerji kesilir (EKED) ve toz maskesi/gözlük takılır.',
                'Kompaktör, silindir ve rammer kullanımında titreşim eldiveni ve kulaklık kullanılır.',
            ]],
            ['kalip_isleri', 'kazi_iskele_vinc', 'Kalıp Kurulum ve Söküm Güvenliği', [
                'Kalıp altı teleskopik dikmeler sağlam zemine ve taban plakasına dik yerleştirilir, çaprazlanır.',
                'Yatar daire testerede bıçak üst koruyucusu, yarma kaması ve itme çubuğu olmadan kesim yapılmaz.',
                'Kalıp sökümünde beton priz süresi teknik sorumlu tarafından onaylanmadan dikmeler alınmaz.',
                'Sökülen kalıp tahtalarındaki çıkıntılı çiviler anında bükülür veya sökülür; S3 çelik tabanlı bot giyilir.',
                'Çivi çakma tabancası asla kimseye doğrultulmaz, iş bitiminde hava/gaz bağlantısı kesilir.',
            ]],
            ['demir_donati', 'kazi_iskele_vinc', 'Demir / Donatı İşleri ve Filiz Koruması', [
                'Açıkta kalan tüm dikey filiz demirlerine saplanmayı önleyici mantar koruyucu başlık takılır.',
                'Demir kesme ve bükme makinelerinin ayak pedalı korumalı ve gövde topraklaması sağlam olmalıdır.',
                'Donatı bağlamada kesilmeye dirençli eldiven, gözlük ve çelik tabanlı S3 ayakkabı kullanılır.',
                'Uzun demir çubuklar iki kişiyle ve çevredekileri uyararak taşınır; elektrik hatlarına yaklaştırılmaz.',
                'Büküm ve kesim sırasında kırbaçlama bölgesinde kesinlikle durulmaz.',
            ]],
            ['beton_dokum', 'kazi_iskele_vinc', 'Beton Dökümü, Transmikser ve Beton Pompası', [
                'Beton pompası denge ayakları tam açılır, yumuşak zeminde altlık plakası kullanılır; enerji hatlarından uzak durulur.',
                'Pompa hortumu ucunu tutan personel gözlük, eldiven ve çizme giyer; hortum basınçla savrulmaya karşı kontrol edilir.',
                'Tıkanan pompa hattı basınç tamamen boşaltılmadan açılmaz; ucuna kesinlikle bakılmaz.',
                'Elektrikli beton vibratörlerinde kaçak akım rölesi ve sağlam izolasyon kontrol edilir.',
                'Yaş çimento cilt yanığına yol açar; temas halinde bol suyla yıkanır, su geçirmez çizme ve eldiven kullanılır.',
            ]],
            ['kaldirma_sapanlama', 'kazi_iskele_vinc', 'Vinç, Kaldırma ve Sapanlama Güvenliği', [
                'Her kaldırma öncesi çelik halat, bez sapan, zincir ve kanca emniyet mandalı gözle kontrol edilir.',
                'Yükün ağırlığı vinç kapasitesiyle karşılaştırılır; keskin kenarlarda sapan koruyucu kullanılır.',
                'Yükü yönlendirmek için çıplak elle tutmak yerine kılavuz halat (tag line) kullanılır.',
                'Askıda yükün altından geçilmez ve yük çalışanların üzerinden kesinlikle taşınmaz.',
                'Operatör yalnız görevli ve reflektörlü yelekli tek bir işaretçinin komutuna uyar (acil dur hariç).',
            ]],
            ['kule_vinc', 'kazi_iskele_vinc', 'Kule Vinç Operasyonu ve Rüzgâr Güvenliği', [
                'Kule vinç günlük kontrolü (limit switch, fren, halat, bom) operatörce vardiya başında kaydedilir.',
                'Rüzgâr hızı üretici sınırını (genellikle 50–72 km/s) aştığında çalışma durdurulur, bom rüzgâra serbest bırakılır.',
                'İki kule vincin çakışma alanında anti-çarpışma sistemi ve telsiz koordinasyonu zorunludur.',
                'Kule vinç merdiveninden çıkarken düşme durdurucu sistem ve çene bağlı baret kullanılır.',
                'Kule vinç ile beton kovası veya malzeme sepeti kaldırılırken yük dengeli ve kilitli olmalıdır.',
            ]],
            ['mobil_iskele', 'kazi_iskele_vinc', 'Tekerlekli Mobil İskele Güvenliği', [
                'Mobil iskele yalnız düz, sert ve eğimsiz zeminde kurulur; tüm tekerlek frenleri kilitlenir.',
                'Platform üzerinde çalışan veya serbest malzeme varken iskele kesinlikle hareket ettirilmez.',
                'Yükseklik / dar taban oranı aşılmaz; gerekiyorsa denge ayakları (outrigger) takılır.',
                'Çalışma platformunda tam korkuluk (üst, ara, eteklik) ve kilitli kapaklı iç merdiven bulunur.',
                'İskele taşırken baş üstü elektrik hatları ve tavan engelleri kontrol edilir.',
            ]],
            ['barikat_isaretleme', 'kazi_iskele_vinc', 'Barikatlama, Güvenlik Şeritleri ve Levhalar', [
                'Tehlikeli çalışma alanları (kazı, vinç altı, yüksekte çalışma, elektrik) çalışmaya başlamadan barikatlanır.',
                'Kırmızı-beyaz şerit mutlak giriş yasağını, sarı-siyah şerit dikkatli geçişi ifade eder.',
                'Barikatların üzerine tehlike türü, sorumlu kişi adı ve iletişim bilgisi yazılır.',
                'Yetkisiz şekilde barikatın altından geçmek veya şeridi koparmak ciddi İSG ihlalidir.',
                'İş tamamlanıp tehlike ortadan kalktığında geçici barikatlar sahadan toplanır.',
            ]],
            ['saha_tertip_duzen', 'kazi_iskele_vinc', '5S Saha Tertip, Düzen ve Malzeme İstifleme', [
                'Malzemeler yürüyüş yollarını, acil çıkışları ve yangın dolaplarını kapatmayacak şekilde istiflenir.',
                'İstif yüksekliği taban genişliğine uygun tutulur; devrilme ve yuvarlanma riskine karşı takozlanır.',
                'Çıkan ahşap, metal, kablo ve ambalaj atıkları gün sonunda ayrı atık alanlarına taşınır.',
                'Kablo ve hortumlar geçiş yollarından askıya alınır veya koruyucu kablo kanalıyla geçirilir.',
                'Düzenli bir çalışma alanı kayma, takılma, yangın ve zaman kaybı kazalarının yarısını önler.',
            ]],

            // 3. ELEKTRİK & LOTO
            ['loto_kilitleme', 'elektrik_loto', 'Kilitleme – Etiketleme (EKED / LOTO)', [
                'Bakım, onarım ve temizlik öncesi tüm enerji kaynakları (elektrik, hava, hidrolik, buhar) izole edilir.',
                'Her çalışan şalter veya vanaya KENDİ kişisel kilidini ve fotoğraflı/isimli etiketini takar.',
                'Bir başkasının kilidi kesinlikle kesilmez veya sökülmez; anahtar yalnız kilidi takan kişide kalır.',
                'Kilitleme sonrası başlat butonuna basılarak ve ölçüm aletiyle "sıfır enerji" doğrulaması yapılır.',
                'İş bittiğinde tüm koruyucular takılır, personel alanı terk eder ve herkes kendi kilidini söker.',
            ]],
            ['elektrik_panosu', 'elektrik_loto', 'Elektrik Panoları ve Kaçak Akım Rölesi (30 mA)', [
                'Tüm şantiye ve atölye panoları kilitli, topraklı ve 30 mA hayat koruma kaçak akım röleli olmalıdır.',
                'Pano önlerinde en az 1 m boşluk bırakılır; malzeme istiflenmez ve yalıtkan paspas serilir.',
                'Pano kapaklarında tek hat şeması, tehlike işareti ve yetkili elektrikçi iletişim bilgisi bulunur.',
                'Kaçak akım rölesinin "TEST" butonuna ayda en az bir kez basılarak çalıştığı doğrulanır.',
                'Açıkta klemens, kırık sigorta kapağı veya yanık kokusu fark edildiğinde yetkili elektrikçi çağrılır.',
            ]],
            ['seyyar_kablo_priz', 'elektrik_loto', 'Seyyar Kablolar, Uzatmalar ve Endüstriyel Prizler', [
                'Sahada ekli, bantlanmış, ezilmiş veya izolasyonu soyulmuş uzatma kablosu kesinlikle kullanılmaz.',
                'Kablo makaraları yüksek akım çeken aletlerde ısınma ve yangını önlemek için tamamen açılır.',
                'Islak/dış mekânlarda IP44/IP67 kapaklı endüstriyel fiş ve prizler kullanılır; ev tipi çoklu priz yasaktır.',
                'Kablolar su birikintisi içinden ve araç tekeri altından geçirilmez; yalıtkan askılarla yükseltilir.',
                'Fişler kablodan çekilerek değil, gövdesinden tutularak prizden çıkarılır.',
            ]],
            ['yuksek_gerilim_ark', 'elektrik_loto', 'Yüksek Gerilim, Ark Parlaması ve Enerji Hatları', [
                'Havaî enerji nakil hatlarına vinç, kamyon damperi ve beton pompasıyla yasal yaklaşma mesafesi korunur.',
                'Yüksek gerilim tesislerine yalnız yetkili EKAT belgeli personel girer; kapılar daima kilitlidir.',
                'Ark parlaması riskinde aleve dayanıklı kıyafet, ark yüz siperi ve yalıtkan eldiven/çizme kullanılır.',
                'Kesici/ayırıcı manevralarında topraklama bıçağı kapatılmadan ve gerilim yokluğu ölçülmeden dokunulmaz.',
                'Yere düşen enerji teline en az 10 m yaklaşılmaz, alan çevrilir ve elektrik dağıtım/112 aranır.',
            ]],
            ['topraklama_statik', 'elektrik_loto', 'Topraklama ve Statik Elektrik Güvenliği', [
                'Metal gövdeli tüm makine, pano, konteyner ve jeneratörler koruma topraklamasına bağlı olmalıdır.',
                'Yanıcı sıvı aktarımında (tiner, yakıt, solvent) varil ve kaplar eşpotansiyel topraklama maşasıyla bağlanır.',
                'Topraklama ve paratoner tesisatlarının yılda en az 1 kez yetkili elektrik mühendisince ölçümü yapılır.',
                'Kopuk veya gevşemiş topraklama kablosu görüldüğünde ekipman kullanılmaz, bakıma bildirilir.',
                'EX/ATEX bölgelerinde antistatik ayakkabı ve kıyafet giyilir.',
            ]],
            ['jenerator_guvenligi', 'elektrik_loto', 'Jeneratör Kullanım ve Bakım Güvenliği', [
                'Jeneratör açık veya iyi havalandırılan alana kurulur; egzoz karbonmonoksit zehirlenmesine karşı dışarı verilir.',
                'Jeneratör çalışırken veya sıcakken yakıt ikmali yapılmaz; yakınında yangın söndürücü bulunur.',
                'Gövde topraklaması ve transfer şalteri (şebekeye geri besleme önlemi) kontrol edilir.',
                'Gürültülü jeneratör çevresinde kulak koruyucu kullanılır; sıcak egzoz yüzeylerine dokunulmaz.',
                'Bakım öncesi jeneratör durdurulur, akü kutup başı sökülür ve kilitleme etiketi asılır.',
            ]],
            ['aku_sarj_guvenligi', 'elektrik_loto', 'Akü Şarj Alanı ve Batarya Güvenliği', [
                'Akü şarj odaları sürekli havalandırılır; hidrojen gazı nedeniyle sigara, kaynak ve kıvılcım kesinlikle yasaktır.',
                'Akü suyu/asit kontrolünde yüz siperi, aside dayanıklı eldiven ve önlük giyilir; göz duşu hazır tutulur.',
                'Batarya üzerinde çalışırken yüzük, saat, bileklik gibi metal takılar çıkarılır; yalıtkan anahtar kullanılır.',
                'Akü bağlantısı sökülürken önce eksi (−), takılırken önce artı (+) kutup bağlanır.',
                'Lityum bataryada şişme, aşırı ısınma veya duman görülürse alan boşaltılır ve acil durum bildirilir.',
            ]],

            // 4. MAKİNE, EL ALETİ & SICAK İŞLER
            ['makine_koruyuculari', 'makine_kaynak', 'Makine Koruyucuları ve Acil Durdurma (E-Stop)', [
                'Dönen, kesen ve sıkıştıran tüm hareketli parçalar sabit veya kilitlemeli koruyucuyla kapalı olmalıdır.',
                'Makine koruyucusunu sökmek, sensörü bantlamak veya çift el kumandayı devre dışı bırakmak kesinlikle yasaktır.',
                'Vardiya başında acil durdurma (E-Stop) butonu ve ışık perdesinin çalıştığı test edilir.',
                'Dönen tezgâhların yanında eldiven (dolanma riskinde), bol kıyafet, kravat, takı ve açık uzun saç yasaktır.',
                'Sıkışan parçayı çıkarmadan veya temizlik yapmadan önce makine tamamen durdurulur ve enerji kesilir.',
            ]],
            ['spiral_taslama', 'makine_kaynak', 'Avuç İçi Taşlama (Spiral) Güvenliği', [
                'Spiral makinesinin koruyucu siperliği ve yan tutma kolu kesinlikle sökülmeden kullanılır.',
                'Diskin devir sayısı (RPM) makine devrinden yüksek olmalı; çatlak, nemli veya tarihi geçmiş disk takılmaz.',
                'Kesme diski ile taşlama, taşlama diski ile kesme yapılmaz; diski değiştirmeden önce fiş çekilir.',
                'Gözlük + yüz siperi, kulaklık, toz maskesi ve uygun eldiven giyilir; kıvılcım kişilere/yanıcılara yöneltilmez.',
                'Disk tamamen durmadan makine yere bırakılmaz; ölü adam (tetik bırakınca duran) anahtar kilitlenmez.',
            ]],
            ['daire_testere', 'makine_kaynak', 'Yatar ve El Tipi Daire Testere Güvenliği', [
                'Testere bıçağının üst koruyucusu ve geri tepmeyi önleyen yarma kaması her zaman yerindedir.',
                'Küçük ahşap parçalar kesinlikle çıplak elle itilmez; itme çubuğu (push stick) kullanılır.',
                'Kesim çizgisinin tam arkasında (geri tepme hizasında) durulmaz; talaş elle değil fırçayla temizlenir.',
                'Kesilecek malzemede çivi, vida veya metal parça olmadığı kontrol edilir.',
                'Bıçak ayarı veya değişiminden önce şalter kapatılıp fiş prizden çıkarılır.',
            ]],
            ['cnc_torna_freze', 'makine_kaynak', 'CNC, Torna ve Freze Tezgâhlarında Güvenlik', [
                'CNC koruma kapısı kapalı ve kapı kilidi aktif olmadan program başlatılmaz.',
                'Torna aynasında anahtar kesinlikle unutulmaz; dönen parçaya el veya zımpara ile dokunulmaz.',
                'Talaşlar çıplak elle değil talaş kancası ve fırça ile temizlenir; basınçlı hava ile üflenmez.',
                'Kesme sıvısı (bor yağı) cilt temasını azaltmak için bariyer krem/uygun koruma ve lokal emiş kullanılır.',
                'Dönen tezgâhlarda bol kol, eldiven ve takı dolanma riskine karşı kesinlikle kullanılmaz.',
            ]],
            ['pres_abkant_giyotin', 'makine_kaynak', 'Pres, Abkant Büküm ve Giyotin Makas Güvenliği', [
                'Pres ve abkantlarda ışık perdesi, lazer koruyucu veya çift el kumanda çalışmadan üretime başlanmaz.',
                'Kalıp arasına asla el sokulmaz; parça yerleştirme/almada maşa veya yardımcı aparat kullanılır.',
                'Ayak pedalları yanlışlıkla basılmaya karşı üstten koruyucu kapaklı olmalıdır.',
                'Kalıp değişiminde makine enerjisi kesilir (EKED) ve koç düşmesine karşı güvenlik takozu konur.',
                'Sac kenarlarının kesilme riskine karşı EN 388 kesilmeye dirençli eldiven ve kolluk giyilir.',
            ]],
            ['elektrikli_el_aletleri', 'makine_kaynak', 'Elektrikli ve Şarjlı El Aletleri Güvenliği', [
                'Matkap, dekupaj, kırıcı ve vidalama aletleri kullanım öncesi kablo, gövde ve uç açısından kontrol edilir.',
                'Çalışma parçası elle tutulmaz, mengene veya işkence ile sabitlenir.',
                'Uç veya aksesuar değiştirirken fiş çekilir / batarya çıkarılır.',
                'Çift yalıtımlı (kare içinde kare işareti) veya topraklı aletler kullanılır; kablodan tutularak taşınmaz.',
                'Aletin tetiği basılıyken fişe takılmaz; arızalı alet etiketlenip kullanımdan kaldırılır.',
            ]],
            ['el_aletleri_bakim', 'makine_kaynak', 'Manuel El Aletleri (Çekiç, Keski, Maket Bıçağı)', [
                'Her iş için doğru boyutta ve amacına uygun el aleti seçilir (tornavida keski, anahtar çekiç yerine kullanılmaz).',
                'Sapı gevşek/çatlak çekiçler ve başı mantarlaşmış keskiler onarılmadan kullanılmaz.',
                'Maket bıçağı vücuttan dışa doğru keser; mümkünse otomatik geri çekilen emniyetli bıçak kullanılır.',
                'Keskin aletler cepte taşınmaz, alet çantasında veya kılıfında muhafaza edilir.',
                'Yüksekte kullanılan el aletleri düşmeye karşı bağlanır.',
            ]],
            ['elektrik_ark_kaynagi', 'makine_kaynak', 'Elektrik Ark Kaynağı (MIG/MAG/TIG)', [
                'Kaynak pensesi ve şase kablolarında izolasyon hasarı olmamalı; şase iş parçasına en yakın yere bağlanır.',
                'Uygun karartma dereceli (DIN) kaynak maskesi, deri kaynak eldiveni, önlük ve tozluk giyilir.',
                'Çevredeki çalışanları ark ışınından (kaynak gözü) korumak için kaynak paravanı kurulur.',
                'Kaynak dumanı lokal emiş (akrobat kol) ile kaynağından çekilir; kapalı yerde ilave havalandırma şarttır.',
                'Nemli/iletken dar alanlarda boşta çalışma gerilimi düşük (VRD) kaynak makinesi kullanılır.',
            ]],
            ['oksi_asetilen_kaynak', 'makine_kaynak', 'Oksi-Asetilen Kaynak ve Kesme Güvenliği', [
                'Hem tüp regülatörü çıkışında hem şaloma girişinde alev geri tepme emniyet valfi zorunludur.',
                'Oksijen tüpü ve vanalarına kesinlikle yağ, gres veya yağlı eldivenle dokunulmaz (patlama riski!).',
                'Asetilen ve oksijen hortumları renk kodlu, kelepçeli ve kaçaksız (sabun köpüğü testi) olmalıdır.',
                'Şaloma kibrit/çakmakla değil yalnız kıvılcım çakmağı ile yakılır; iş bitiminde tüp vanaları kapatılır.',
                'Tüpler dik konumda tekerlekli arabada zincirli tutulur; yatay kullanılmaz.',
            ]],
            ['plastik_enjeksiyon', 'makine_kaynak', 'Plastik Enjeksiyon ve Ekstrüzyon Makineleri', [
                'Enjeksiyon kalıp kapısının mekanik ve elektriksel güvenlik kilidi her vardiya başında kontrol edilir.',
                'Sıcak kovan, meme ve eriyik plastik yanıklarına karşı ısıya dayanıklı eldiven ve yüz siperi kullanılır.',
                'Kırma/granül makinesi hunisine el sokulmaz; sıkışmada önce enerji kesilip kilitlenir (EKED).',
                'Sıcak eriyik dumanı ve polimer gazları için lokal havalandırma sürekli çalışır durumda tutulur.',
                'Makine çevresine dökülen plastik granüller kayma riskine karşı derhal süpürülür.',
            ]],
            ['basincli_hava', 'makine_kaynak', 'Basınçlı Hava Kullanım Güvenliği', [
                'Basınçlı hava ile kesinlikle vücut, kıyafet veya saç temizlenmez (hava embolisi ve göz kaybı riski!).',
                'Hava tabancaları basınç düşürücülü ve emniyet nozullu olmalı; asla şaka amaçlı kimseye doğrultulmaz.',
                'Basınçlı hortum bağlantılarında kırbaçlama önleyici emniyet halatı ve sağlam kelepçe kullanılır.',
                'Kompresör tankı suyu günlük tahliye edilir; emniyet ventili ve manometre sağlamlığı kontrol edilir.',
                'Hortum sökülmeden önce hat vanası kapatılıp içindeki basınç tamamen boşaltılır.',
            ]],

            // 5. KİMYASAL, YANGIN, ATEX & BASINÇLI KAP
            ['yangin_sondurucu_abc', 'kimyasal_yangin', 'ABC Yangın Söndürücüler ve PASS Tekniği', [
                'Yangın söndürücülerin önü asla kapatılmaz; basınç ibresi yeşil bölgede ve pimi mühürlü olmalıdır.',
                'PASS tekniği: Pimi çek, Ateşin tabanına yönelt, Sık, Süpürerek söndür.',
                'Rüzgârı arkanıza alarak, kaçış kapısını arkanızda bırakarak yaklaşık 2–3 metreden müdahale edilir.',
                'Yangın büyüyorsa, duman yoğunlaşıyorsa veya tüp bittiyse derhal alanı terk edip 112 aranır.',
                'Kullanılan veya basıncı düşen her tüp dolum için anında İSG/bakım birimine bildirilir.',
            ]],
            ['yangin_sondurucu_nerede', 'kimyasal_yangin', 'Acil Durum: Yangın Söndürücü ve Alarm Nerede?', [
                'Çalıştığınız alandaki en yakın 2 yangın söndürücü, yangın dolabı ve alarm butonunun yerini öğrenin.',
                'A sınıfı (katı), B sınıfı (sıvı), C sınıfı (gaz) ve elektrik yangınında uygun söndürücü seçilir (elektriğe su sıkılmaz!).',
                'Yangın dolapları ve hidrantlar sadece acil durumda kullanılır; önlerine palet/araç konmaz.',
                'Yangın başlangıcında önce alarm butonuna basılır ve çevredekiler uyarılır.',
                '6 ayda bir kontrol ve yılda bir periyodik bakım etiketleri takip edilir.',
            ]],
            ['sds_kimyasal_etiket', 'kimyasal_yangin', 'Güvenlik Bilgi Formu (SDS / GBF) ve GHS Piktogramları', [
                'İşyerindeki her kimyasalın güncel Türkçe Güvenlik Bilgi Formu (16 bölüm) çalışma alanında bulunur.',
                'GHS tehlike piktogramları (alev, kurukafa, aşındırıcı, patlayıcı, sağlık) tanınır ve önlemi uygulanır.',
                'Kimyasallar asla su şişesi veya gıda kabına doldurulmaz; etiketsiz kap kullanılmaz.',
                'Bölüm 4 (İlkyardım), Bölüm 6 (Dökülme) ve Bölüm 8 (KKD) işe başlamadan önce okunur.',
                'Yeni kimyasal tedarik edildiğinde İSG birimine bildirilmeden sahaya alınmaz.',
            ]],
            ['boya_tiner_solvent', 'kimyasal_yangin', 'Boya, Tiner, Aseton ve Solvent Güvenliği', [
                'Solvent buharları havadan ağırdır, zeminde birikir ve uzak bir kıvılcımla parlayabilir.',
                'Boyahane ve solvent alanında ateş, kaynak, sigara ve ex-proof olmayan elektrikli alet yasaktır.',
                'Sürekli lokal/genel havalandırma çalıştırılır; organik buhar (A tipi) filtreli maske ve kimyasal eldiven takılır.',
                'Tinerli bez ve üstübüler kendiliğinden tutuşmaya karşı kapaklı metal atık kutusuna atılır.',
                'Solvent aktarılırken statik elektriğe karşı topraklama yapılır ve kapakları iş bitiminde kapatılır.',
            ]],
            ['toz_boya_firin', 'kimyasal_yangin', 'Elektrostatik Toz Boya ve Kürleme Fırını Güvenliği', [
                'Toz boya kabininde emiş/filtre sistemi çalışmadan boyama yapılmaz; toz bulutu patlama riski taşır.',
                'Tabanca, kabin, askı aparatı ve boyanan parçanın topraklaması her vardiya başında kontrol edilir.',
                'Kürleme fırını kapısı açılmadan önce personel kontrolü yapılır; sıcak parçalarda ısı eldiveni giyilir.',
                'Toz boya temizliğinde basınçlı hava ile üfleme yapılmaz; ex-proof vakum makinesi kullanılır.',
                'Solunum maskesi (FFP2/FFP3), antistatik ayakkabı ve koruyucu gözlük zorunludur.',
            ]],
            ['atex_patlayici_ortam', 'kimyasal_yangin', 'Patlayıcı Ortam (ATEX) ve Kıvılcım Önleme', [
                'EX sarı üçgen işaretli bölgelerde normal cep telefonu, çakmak, kaynak ve standart el aleti yasaktır.',
                'Yalnız bölge sınıfına uygun Ex-proof ekipman ve kıvılcım çıkarmayan (bronz/bakır) el aletleri kullanılır.',
                'Yanıcı toz birikimleri (un, ahşap, alüminyum, toz boya) süpürülmez/üflenmez, vakumla temizlenir.',
                'Sürekli havalandırma ve gaz dedektörü alarmları aktif tutulur; alarmda alan derhal boşaltılır.',
                'Patlamadan Korunma Dokümanı (PKD) kurallarına tüm personel ve taşeronlar uymak zorundadır.',
            ]],
            ['gaz_tupleri_tasima', 'kimyasal_yangin', 'Basınçlı Gaz Tüplerinin Depolanması ve Taşınması', [
                'Gaz tüpleri daima dik konumda, iki noktadan zincirle sabitlenerek ve vana kapağı takılı saklanır.',
                'Dolu ve boş tüpler ayrı, gölgeli, havadar ve "Dolu / Boş" etiketli alanlarda depolanır.',
                'Oksijen tüpleri ile yanıcı gaz (LPG, asetilen, propan) tüpleri arasında en az 6 m mesafe veya yangın duvarı olur.',
                'Tüpler asla yuvarlanmaz, sürüklenmez veya vinç sapanına asılmaz; özel tüp arabası/kafesi kullanılır.',
                'Kaçak şüphesinde alevle kontrol yapılmaz; sabun köpüğü kullanılır ve sızdıran tüp açık alana alınır.',
            ]],
            ['bos_varil_konteyner', 'kimyasal_yangin', 'Boş Görünen Kimyasal Varil ve Tank Tehlikesi', [
                'İçi boşaltılmış yakıt, tiner ve boya varilleri içinde hâlâ patlayıcı buhar barındırır.',
                'Boş varil veya tank üzerinde kaynak, taşlama veya kesme yapmak şiddetli patlamaya yol açar.',
                'Temizlenip gaz ölçümü yapılmamış (LEL = %0) hiçbir kap üzerinde sıcak iş yapılmaz.',
                'Kimyasal variller çalışma sehpası veya merdiven altlığı olarak kesinlikle kullanılmaz.',
                'Boş kimyasal ambalajlar etiketleri sökülmeden tehlikeli atık alanına teslim edilir.',
            ]],
            ['goz_yikama_dus', 'kimyasal_yangin', 'Acil Göz Yıkama ve Boy Duşlarının Kullanımı', [
                'Kimyasal ve tozlu çalışma alanlarındaki en yakın göz yıkama ve boy duşunun yerini bilin.',
                'Duş ve göz yıkama istasyonlarının önü asla palet veya ekipmanla kapatılmaz.',
                'Kimyasal göz/cilt temasında saniyeler önemlidir: hemen en az 15 dakika bol ılık suyla yıkayın.',
                'Göz yıkarken göz kapakları parmakla açık tutulur ve kontakt lens varsa çıkarılır.',
                'İstasyonlar haftalık akıtma testiyle kontrol edilir; göz solüsyonu son kullanma tarihi izlenir.',
            ]],
            ['kimyasal_dokulme', 'kimyasal_yangin', 'Kimyasal Dökülme ve Sızıntıya Müdahale', [
                'Dökülme olduğunda önce çevredeki çalışanlar uyarılır ve yetkisiz kişiler uzaklaştırılır.',
                'SDS Bölüm 6\'ya göre uygun KKD (kimyasal eldiven, gözlük, maske) giyilmeden yaklaşılmaz.',
                'Dökülmenin kanalizasyona ve toprak zemine ulaşması emici sosis/ped (spill kit) ile engellenir.',
                'Yanıcı sıvı dökülmesinde tüm ateşleme kaynakları kapatılır ve kıvılcım çıkarmayan kürek kullanılır.',
                'Kirlenmiş emici malzemeler tehlikeli atık variline konur ve olay amire/İSG\'ye raporlanır.',
            ]],
            ['asit_baz_karistirma', 'kimyasal_yangin', 'Kimyasal Temizlik ve Asit-Baz Güvenliği', [
                'Çamaşır suyu (hipoklorit) ile tuz ruhu/asit kesinlikle karıştırılmaz — ölümcül klor gazı açığa çıkar!',
                'Asit seyreltirken her zaman ASİT SUYA yavaşça eklenir; asla asidin üzerine su dökülmez.',
                'Asitler ve bazlar ayrı raflarda, sızdırmaz taşma tavaları (bund) üzerinde depolanır.',
                'Temizlik kimyasalları kapalı küçük hacimlerde kullanılırken kapı/havalandırma açık tutulur.',
                'Kimyasal temas halinde bol suyla yıkama yapılır ve SDS ile birlikte sağlık kuruluşuna başvurulur.',
            ]],

            // 6. FORKLİFT, DEPO & ARAÇ TRAFİĞİ
            ['depo_raf_istif', 'forklift_trafik', 'Depo Raf Güvenliği ve Güvenli İstifleme', [
                'Rafların üzerinde azami kat yük kapasitesi etiketi bulunur ve kesinlikle aşılmaz.',
                'Ağır ve hacimli paletler alt katlara, hafif malzemeler üst katlara yerleştirilir.',
                'Hasarlı, kırık paletler ve bükülmüş raf ayakları derhal boşaltılıp bakıma bildirilir.',
                'Raf ayaklarına çarpma koruyucu bariyer takılır; raflara kesinlikle tırmanılmaz.',
                'Üst raflardan malzeme indirilirken koridor yaya girişine kapatılır.',
            ]],
            ['yukleme_rampasi', 'forklift_trafik', 'Yükleme – Boşaltma Rampası Güvenliği', [
                'Yükleme/boşaltma başlamadan önce kamyon/tır tekerleklerine mutlaka takoz konur ve anahtar teslim alınır.',
                'Rampa körüğü ve dengeleme levhası tam oturmadan forklift veya transpaletle geçiş yapılmaz.',
                'Rampa kenarından düşmeyi önlemek için yükleme yokken kapı/bariyer kapalı tutulur.',
                'Sürücü yükleme sırasında araç kabininde veya güvenli bekleme alanında bekler, yük altında durmaz.',
                'Kasa içi aydınlatma ve zemin sağlamlığı yükleme öncesi kontrol edilir.',
            ]],
            ['santiye_trafigi', 'forklift_trafik', 'Şantiye / İşyeri İçi Araç Trafiği ve Yaya Ayrımı', [
                'Yayalar yalnız işaretli yaya yollarını kullanır; araç ve iş makinelerinin kör noktalarına girmez.',
                'Geri manevra yapan tüm kamyon ve iş makinelerinde sesli alarm + reflekte yelekli işaretçi bulunur.',
                'İşyeri içi hız sınırına (genellikle 10–20 km/s) ve tek yön kurallarına kesinlikle uyulur.',
                'Yaya geçişleri, kavşaklar ve kapı çıkışlarında tümleşik aynalar ve hız kesiciler kontrol edilir.',
                'Yürürken veya araç kullanırken cep telefonu kullanımı ve kulaklık takma yasaktır.',
            ]],
            ['damperli_kamyon', 'forklift_trafik', 'Damperli Kamyon Güvenliği', [
                'Damper yalnızca düz, sert ve yatay zeminde kaldırılır; eğimli/yumuşak zeminde devrilme riski yüksektir.',
                'Damper kaldırılmadan önce baş üstü enerji hatları, köprü ve ağaç engelleri kontrol edilir.',
                'Damper kalkık konumda kesinlikle araç yürütülmez; indirme tamamlanınca hareket edilir.',
                'Damper altında bakım yapılacaksa emniyet desteği (payanda) konmadan altına girilmez.',
                'Yük branda ile örtülür, kasa kapağı kilitleri yola çıkmadan kontrol edilir.',
            ]],
            ['surucu_guvenli_surus', 'forklift_trafik', 'Ticari Araç Sürücüleri ve Güvenli Sürüş', [
                'Yola çıkmadan önce lastik, fren, far, silecek, yangın tüpü ve ilk yardım çantası kontrol edilir.',
                'Emniyet kemeri tüm koltuklarda takılır; hız sınırları ve takip mesafesi hava/yol durumuna göre ayarlanır.',
                'Yorgunluk ve uykusuzlukta araç kullanılmaz; yasal sürüş ve dinlenme sürelerine (takograf) uyulur.',
                'Direksiyonda cep telefonu ile mesajlaşma/görüşme yasaktır; navigasyon hareket öncesi ayarlanır.',
                'Araç kasasındaki yükler ani frende kaymayacak şekilde gerdirme halatı/spanzetle sabitlenir.',
            ]],
            ['transpalet_guvenligi', 'forklift_trafik', 'Manuel ve Akülü Transpalet Kullanımı', [
                'Transpalet yükü iterek değil mümkünse çekerek (eğimde yük daima aşağıda kalacak şekilde) kullanılır.',
                'Ayak ezilmelerini önlemek için çelik burunlu iş ayakkabısı giyilir; çatallara asla binilmez.',
                'Kapasite sınırı aşılmaz, yük çatallara dengeli ortalanır ve yerden sadece birkaç santimetre kaldırılır.',
                'Akülü transpaletlerde sıkışmayı önlemek için geri geri duvara yaklaşırken göbek butonu kontrol edilir.',
                'Kullanım bitince çatallar yere indirilir ve yürüyüş yolunu kapatmayacak şekilde park edilir.',
            ]],
            ['konteyner_bosaltma', 'forklift_trafik', 'Konteyner Açma ve Boşaltma Güvenliği', [
                'Konteyner kapısı açılırken devrilmiş yükün düşme riskine karşı kapının arkasında/yanında durulur.',
                'Fümigasyon (ilaçlama) uygulanmış konteynerler havalandırılıp gaz ölçümü yapılmadan girilmez.',
                'Konteyner tavanı/kapı kilitleri rüzgârda çarpmaya karşı kancayla sabitlenir.',
                'İçerideki istif üstten aşağıya kademeli boşaltılır; alttan çekme yapılmaz.',
                'Konteyner içi karanlıksa uygun portatif aydınlatma sağlanır.',
            ]],
            ['adr_tehlikeli_madde', 'forklift_trafik', 'Tehlikeli Madde Taşımacılığı (ADR) Temel Kuralları', [
                'ADR kapsamındaki yükler yalnız SRC-5 belgeli sürücü ve ADR uygunluk belgeli araçla taşınır.',
                'Araçta yazılı talimat, UN etiketleri, turuncu plaka, yangın tüpleri ve ADR teçhizat çantası bulunur.',
                'Yükleme/boşaltma sırasında araç motoru kapatılır, sigara/ateş kesinlikle yaklaştırılmaz.',
                'Birbiriyle tepkimeye girecek tehlikeli maddeler aynı araçta karışık yüklenmez.',
                'Kaza veya sızıntıda yazılı talimata göre alan güvenli mesafeden kapatılır ve 112/AFAD aranır.',
            ]],
            ['arac_bakim_krikolama', 'forklift_trafik', 'Araç Bakım, Lift ve Kriko Güvenliği', [
                'Yalnızca kriko ile kaldırılmış aracın altına asla girilmez; mutlaka emniyet sehpası (stand) konur.',
                'Araç liftinin güvenlik kilitleri oturmadan çalışma yapılmaz; periyodik kontrol tarihi izlenir.',
                'Sıcak motor, radyatör kapağı ve egzoz sisteminde soğuma beklenmeden açma yapılmaz.',
                'Lastik şişirirken özellikle ağır vasıtalarda patlama kafesi ve uzun hortumlu manometre kullanılır.',
                'Yağ ve antifriz döküntüleri kayma riskine karşı talaş/emici ile derhal temizlenir.',
            ]],

            // 7. KKD, TOZ, GÜRÜLTÜ & TİTREŞİM
            ['baret_kullanimi', 'kkd_solunum', 'Baret Kullanımı ve Bakımı', [
                'Baret yüksekten düşen cisimlere ve baş çarpmalarına karşı birincil koruyucudur; sahada sürekli takılır.',
                'Yüksekte ve rüzgârlı çalışmada çene bantlı (EN 397 / EN 12492) baret kullanılır.',
                'Darbe almış, çatlamış, güneşten rengi solmuş veya üretim ömrü dolmuş baret derhal yenilenir.',
                'Baretin içine şapka/bere konmaz, gövdesi delinmez, solventli boya veya yapıştırıcı sürülmez.',
                'Elektrik işlerinde havalandırma deliksiz yalıtkan (EN 50365) baret seçilir.',
            ]],
            ['goz_yuz_koruma', 'kkd_solunum', 'Göz ve Yüz Koruma (EN 166)', [
                'Taşlama, kesme, delme, kaynak ve kimyasal işlerde göz yaralanmalarının %90\'ı doğru gözlükle önlenir.',
                'Toz ve çapak işlerinde yan korumalı gözlük, taşlamada gözlük + tam yüz siperi birlikte takılır.',
                'Kimyasal sıçrama riskinde kapalı tip (goggle) gözlük ve yüz siperi kullanılır.',
                'Çizilmiş, buğulanmış veya hasarlı gözlük görüşü bozar; temizlenip gerekirse yenisiyle değiştirilir.',
                'Numaralı gözlük tek başına iş güvenliği gözlüğü yerine geçmez; üstüne koruyucu gözlük takılır.',
            ]],
            ['el_koruma_eldiven', 'kkd_solunum', 'El Koruma ve İşe Uygun Eldiven Seçimi', [
                'Kesici/keskin işlerde EN 388 kesilmeye dirençli, kimyasalda EN 374, elektrikte yalıtkan eldiven giyilir.',
                'Dönen matkap, torna ve freze gibi dolanma riski olan makinelerde eldiven KESİNLİKLE takılmaz!',
                'Delik, yırtık veya kimyasal emmiş eldiven koruma sağlamaz; hemen yenisiyle değiştirilir.',
                'Kimyasal eldiven çıkarılırken kirli dış yüzeye çıplak elle dokunulmaz, içe katlayarak çıkarılır.',
                'Sıkışma noktalarına (kapı, rampa, kalıp, yük altı) çıplak veya eldivenli el kesinlikle sokulmaz.',
            ]],
            ['ayak_koruma_s3', 'kkd_solunum', 'İş Ayakkabısı (S1P / S3) ve Ayak Koruması', [
                'Şantiyede çivi batması ve darbe riskine karşı kompozit/çelik burunlu ve ara tabanlı S3 ayakkabı giyilir.',
                'Beton ve sulu zeminlerde S5 koruyucu çizme, elektrik işlerinde izole tabanlı ayakkabı seçilir.',
                'Ayakkabı bağcıkları takılma riskine karşı düzgün bağlanır; topuğa basarak terlik gibi giyilmez.',
                'Tabanı aşınmış, delinmiş veya burun koruyucusu darbe almış ayakkabı yenilenir.',
                'Ağır malzeme düşürme riskine karşı yükü taşırken ayak duruşu güvenli mesafede tutulur.',
            ]],
            ['is_elbiseleri_yelek', 'kkd_solunum', 'Reflektörlü Yelek ve Koruyucu İş Elbisesi', [
                'Araç ve iş makinesi trafiğinin olduğu her alanda yüksek görünürlüklü (EN ISO 20471) yelek giyilir.',
                'Makine yanında bol paça, sarkık kol, atkı ve açık düğmeli kıyafet giyilmez.',
                'Kaynak ve sıcak işlerde %100 pamuklu veya aleve dayanıklı kıyafet tercih edilir; sentetik kıyafet erir.',
                'Kimyasal bulaşan iş kıyafetleri eve götürülmez, işyerinde ayrı saklanır ve temizlenir.',
                'Reflektör şeritleri yıpranmış veya kirlenmiş yelekler görünürlüğü azalttığı için değiştirilir.',
            ]],
            ['solunum_maskesi', 'kkd_solunum', 'Solunum Koruyucular (FFP2/FFP3 & Yarım Yüz Maske)', [
                'Tozlu işlerde (çimento, silika, ahşap, taşlama) en az FFP2/FFP3 partikül maskesi kullanılır.',
                'Gaz, boya ve solvent buharında partikül maskesi KORUMAZ; uygun renk kodlu (A/B/E/K) kartuş takılır.',
                'Maskenin burun klipsi sıkılır ve sızdırmazlık kontrolü yapılır; yoğun sakal sızdırmazlığı bozar.',
                'Nefes almak zorlaşınca veya koku/tat hissedilince filtre/maske derhal değiştirilir.',
                'Filtreler kullanım sonrası hava almayan temiz kutuda saklanır; son kullanma tarihine uyulur.',
            ]],
            ['silika_toz_mucadele', 'kkd_solunum', 'Silika Tozu ve Tozla Mücadele', [
                'Beton, taş, tuğla ve seramik kesim/kırımında açığa çıkan silika tozu kalıcı akciğer hastalığına yol açar.',
                'Kuru kesim yerine mutlaka sulu kesim veya HEPA vakumlu toz emiş aparatı kullanılır.',
                'Kuru süpürme ve basınçlı hava ile toz kaldırma yasaktır; ıslak temizlik veya vakum yapılır.',
                'Tozlu bölgede FFP3/FFP2 maske takılır, yemek ve sigara molası öncesi el-yüz yıkanır.',
                'Tozlu ortam çalışanlarının periyodik akciğer grafisi ve solunum testi düzenli takip edilir.',
            ]],
            ['gurultu_korunma', 'kkd_solunum', 'Gürültüden Korunma ve Kulak Koruyucular', [
                '1 metre mesafeden bağırmadan konuşulamıyorsa ortam gürültüsü muhtemelen 85 dB(A) üzerindedir.',
                'Gürültülü alanda kulak tıkacı veya manşonlu kulaklık kesintisiz takılır (kısa süreli çıkarma bile korumayı düşürür).',
                'Sünger tıkaç temiz elle yuvarlanıp kulağın üstünden çekilerek yerleştirilir ve genişlemesi beklenir.',
                'Gürültü kaynaklı işitme kaybı kalıcıdır ve tedavisi yoktur; erken önlem tek çözümdür.',
                'Yıllık odyometri (işitme testi) sonuçları işyeri hekimi tarafından değerlendirilir.',
            ]],
            ['titresim_riski', 'kkd_solunum', 'El-Kol ve Tüm Vücut Titreşimi', [
                'Kırıcı, hilti, kompaktör ve taşlama gibi aletler uzun sürede damar/sinir hasarına (beyaz parmak) yol açar.',
                'Titreşim sönümleyici eldiven kullanılır, aleti gereğinden fazla sıkmadan kavrama yapılır.',
                'Titreşimli işlerde periyodik mola ve görev rotasyonu uygulanarak günlük maruziyet azaltılır.',
                'İş makinelerinde süspansiyonlu koltuk bakımı yapılır ve bozuk zeminde hız düşürülür.',
                'Ellerde uyuşma, karıncalanma veya beyazlama hissedilirse işyeri hekimine başvurulur.',
            ]],

            // 8. ERGONOMİ, OFİS, HİJYEN & TERMAL
            ['elle_tasima', 'ergonomi_saglik', 'Doğru Elle Kaldırma ve Bel Sağlığını Koruma', [
                'Ağır yüklerde önce el arabası, transpalet veya vinç gibi mekanik yardımcı araçlar kullanılır.',
                'Kaldırmadan önce yükün ağırlığı ve geçiş güzergâhı kontrol edilir; 25 kg üzeri yük tek kişi kaldırılmaz.',
                'Yüke yaklaşılır, dizler bükülür, sırt düz tutulur ve bacak kaslarıyla kaldırılır.',
                'Yük eldeyken belden dönülmez; ayaklar hareket ettirilerek yön değiştirilir.',
                'Yük göğüs/bel hizasında vücuda yakın taşınır, görüş alanını kapatmamasına dikkat edilir.',
            ]],
            ['kayma_takilma', 'ergonomi_saglik', 'Adımlarınıza Dikkat: Kayma ve Takılma Önleme', [
                'Dökülen su, yağ, harç ve granüller "başkası temizler" demeden hemen temizlenir veya işaretlenir.',
                'Merdiven inip çıkarken mutlaka tırabzan tutulur, ikişer basamak atlanmaz ve telefonla bakılmaz.',
                'Geçiş yollarındaki kablo, hortum, çukur ve kot farkları görünür şekilde düzenlenir.',
                'Karanlık koridor ve merdivenlerde bozuk aydınlatmalar derhal bakım ekibine bildirilir.',
                'Zemine uygun kaymaz tabanlı ayakkabı giyilir; buzlu zeminde kısa adımlarla yürünür.',
            ]],
            ['ofis_ergonomi', 'ergonomi_saglik', 'Ofis ve Ekranlı Araçlarda Ergonomi', [
                'Monitör göz hizasında ve kol boyu (~50-70 cm) mesafede, pencere parlamasını önleyecek açıda durur.',
                'Sandalye yüksekliği ayaklar yere tam basacak ve bel desteklenecek şekilde ayarlanır.',
                'Göz sağlığı için 20-20-20 kuralı: her 20 dakikada 20 saniye uzağa bakarak göz dinlendirilir.',
                'Saat başı 2–3 dakika ayağa kalkıp yürümek ve boyun-omuz esnetmek kas ağrılarını önler.',
                'Ofis prizleri aşırı yüklenmez, dosya dolaplarının aynı anda iki çekmecesi açılmaz.',
            ]],
            ['sicak_hava_calisma', 'ergonomi_saglik', 'Sıcak Havada Çalışma ve Sıcak Çarpması', [
                'Sıcak havalarda susamayı beklemeden sık aralıklarla (15–20 dk\'da bir) serin su içilir.',
                'Güneşin en dik olduğu öğle saatlerinde ağır fiziksel işler mümkünse gölge/serin saatlere alınır.',
                'Açık renkli, nefes alan iş kıyafeti ve güneş gözlüğü/baret ense koruyucu kullanılır.',
                'Baş dönmesi, bulantı, aşırı terleme veya terlemenin durması sıcak çarpması belirtisidir; hemen gölgeye alınır.',
                'Çalışma arkadaşları sıcak çarpması belirtileri açısından birbirini gözlemler (buddy sistemi).',
            ]],
            ['soguk_hava_calisma', 'ergonomi_saglik', 'Soğuk Hava ve Soğuk Hava Deposu Güvenliği', [
                'Tek kalın giysi yerine katmanlı, rüzgâr/su geçirmez termal kıyafet, eldiven ve kaymaz bot giyilir.',
                'Soğuk hava depolarında içeriden kilit açma mekanizması ve acil durum alarm butonu çalışır olmalıdır.',
                'Donma ve buzlanma olan dış sahalarda tuzlama/kumlama yapılmadan yüksekte ve eğimde çalışılmaz.',
                'Belirli aralıklarla sıcak kapalı alanda ısınma molası verilir; ıslanan kıyafet hemen değiştirilir.',
                'Titreme, konuşma bozukluğu ve uyuşma hipotermi belirtisidir; acil tıbbi destek istenir.',
            ]],
            ['cep_telefonu_riski', 'ergonomi_saglik', 'Sahada ve Araçta Cep Telefonu Dikkat Dağınıklığı', [
                'Yürürken, merdiven inerken veya araç/makine kullanırken cep telefonuna bakmak ciddi kaza nedenidir.',
                'Telefon görüşmesi veya mesaj için güvenli, trafik dışı bir noktada durulur.',
                'Kulaklıkla müzik dinlemek geri vites alarmı, korna ve acil durum sirenini duymanızı engeller.',
                'EX/ATEX patlayıcı ortamlarda ve akü şarj odasında cep telefonu kullanımı kesinlikle yasaktır.',
                'Yüksekte çalışırken telefon cepten düşüp alt kattaki arkadaşınızı yaralayabilir; sabitlenmelidir.',
            ]],
            ['alkol_ilac_yorgunluk', 'ergonomi_saglik', 'Alkol, Uyku Yapan İlaçlar ve Yorgunluk', [
                'İşyerine alkol veya uyuşturucu etkisi altında gelmek kesinlikle yasaktır ve ağır iş kazalarına yol açar.',
                'Alerji ilacı (antihistaminik), ağrı kesici veya sakinleştirici kullanıyorsanız makine/yüksekte çalışma öncesi hekime danışın.',
                'Aşırı uykusuzluk ve yorgunluk refleksleri alkol kadar yavaşlatır; riskli iş öncesi amire bildirilmelidir.',
                'Vardiya değişimlerinde uyku düzeni korunur, ağır yemek ve aşırı kafeinden kaçınılır.',
                'Kendini iyi hissetmeyen çalışan yüksekte çalışma, vinç veya araç kullanımına çıkmaz.',
            ]],
            ['el_hijyeni_biyolojik', 'ergonomi_saglik', 'El Hijyeni, Biyolojik Riskler ve Bulaşma Önleme', [
                'Yemekten önce, tuvalet sonrası ve kimyasal/atık teması sonrası eller en az 20 saniye sabunla yıkanır.',
                'Kesik ve açık yaralar su geçirmez bantla kapatılır; kan ve vücut sıvılarına çıplak elle dokunulmaz.',
                'Ortak kullanılan KKD (baret, kulaklık, gözlük) dezenfekte edilmeden paylaşılmaz.',
                'Biyolojik atık ve kesici-delici tıbbi malzemeler yalnız delinmez sarı atık kutusuna atılır.',
                'Tetanoz ve işin gerektirdiği diğer aşıların güncelliği işyeri hekimince takip edilir.',
            ]],
            ['gida_mutfak_guvenligi', 'ergonomi_saglik', 'Mutfak, Yemekhane ve Gıda İşleme Güvenliği', [
                'Kıyma, dilimleme ve hamur yoğurma makinelerinin kapak kilidi ve itme aparatı olmadan çalışılmaz.',
                'Sıcak yağ, buhar kazanı ve fırın kapaklarında ısı eldiveni giyilir; tencere sapları içe çevrilir.',
                'Islak mutfak zeminlerinde kaymaz tabanlı ayakkabı giyilir, dökülen yağ/su derhal silinir.',
                'Bıçaklar lavabo suyunun içinde bırakılmaz, manyetik askıda veya kılıfında saklanır.',
                'LPG/doğalgaz dedektörü, otomatik kesici ve davlumbaz söndürme sistemi düzenli kontrol edilir.',
            ]],
            ['psikososyal_iletisim', 'ergonomi_saglik', 'İş Stresi, İletişim ve Güvenlik Kültürü', [
                'Acele, zaman baskısı ve kestirme yollar iş kazalarının en yaygın gizli nedenlerindendir.',
                'Güvensiz bir durum gördüğünüzde çekinmeden "DUR" deme ve amirinize bildirme hakkınız vardır.',
                'Ekip içi net ve saygılı iletişim özellikle vinç, kazı ve bakım işlerinde hayat kurtarır.',
                'Yeni başlayan çalışanlara deneyimli ustalar rehberlik eder; sahada şakalaşma ve itişme yasaktır.',
                'Güvenlik bir kişinin değil, işverenden en yeni çalışana kadar tüm ekibin ortak sorumluluğudur.',
            ]],
            ['kene_bocek_hayvan', 'ergonomi_saglik', 'Açık Arazide Kene, Böcek ve Hayvan Riskleri', [
                'Orman, tarla ve açık şantiyelerde açık renkli uzun kollu kıyafet giyilir, paçalar çorap içine alınır.',
                'Araziden dönüşte vücut (kulak arkası, koltuk altı, diz arkası) kene açısından kontrol edilir.',
                'Yapışan kene ezilmez, kolonya/yağ dökülmez; derhal en yakın sağlık kuruluşuna başvurulur.',
                'Arı alerjisi olan çalışanlar durumu işyeri hekimine bildirir ve reçeteli ilacını yanında taşır.',
                'Yemek artıkları açıkta bırakılmaz; sahada başıboş/yabani hayvanlara yaklaşılmaz.',
            ]],

            // 9. ACİL DURUM, TATBİKAT & OLAY BİLDİRİMİ
            ['acil_kacis_tahliye', 'acil_durum', 'Acil Durum Kaçış Yolları ve Toplanma Alanı', [
                'Acil çıkış kapıları dışa açılır, kilitlenmez ve önü-arkası hiçbir zaman malzeme ile kapatılmaz.',
                'Alarm çaldığında makineler güvenli şekilde kapatılır, kişisel eşya için geri dönülmez, koşmadan çıkılır.',
                'Asansörler yangın ve deprem tahliyesinde KESİNLİKLE kullanılmaz; merdivenlerden inilir.',
                'Herkes doğrudan Acil Durum Toplanma Alanına gider ve yoklama tamamlanmadan alandan ayrılmaz.',
                'Kayıp olduğu düşünülen arkadaşınız varsa içeri girmeyin, derhal acil durum sorumlusuna bildirin.',
            ]],
            ['deprem_aninda', 'acil_durum', 'Deprem Anında ve Sonrasında Yapılacaklar', [
                'Sarsıntı sırasında panikle merdivene veya balkona koşulmaz; sağlam bir masa/nesne yanında ÇÖK-KAPAN-TUTUN yapılır.',
                'Baş ve ense kollarla korunur; cam, raf, vinç, iskele ve enerji hatlarından uzak durulur.',
                'Sarsıntı durduktan sonra gaz, su ve elektrik ana vanaları/şalterleri kapatılarak toplanma alanına çıkılır.',
                'Artçı sarsıntılara karşı hasarlı binalara ve kazı kenarlarına yaklaşılmaz.',
                'Telefon hatları acil çağrılar için meşgul edilmez; SMS veya mesajlaşma tercih edilir.',
            ]],
            ['ilkyardim_temel', 'acil_durum', 'Acil Durumda İlkyardım ve 112 Bildirimi', [
                'İlkyardım eğitimi olmayan kişi yaralıyı (hayati tehlike yoksa) hareket ettirmez; omurga yaralanması riski vardır.',
                '112 arandığında: net adres, olay türü, yaralı sayısı ve durumu sakin biçimde aktarılır.',
                'Ciddi kanamalarda temiz bezle doğrudan baskı uygulanır; turnike yalnız eğitimli kişi tarafından son çare uygulanır.',
                'İşyerindeki sertifikalı ilkyardımcıların isimleri ve ecza dolabının yeri tüm çalışanlarca bilinir.',
                'Ecza dolabında ilaç bulundurulmaz; yalnız ilkyardım malzemeleri eksiksiz ve tarihli tutulur.',
            ]],
            ['ramak_kala_bildirimi', 'acil_durum', 'Ramak Kala ve Tehlikeli Durum Bildirimi', [
                'Bugün ucuz atlatılan bir "ramak kala" olayı, yarın yaşanabilecek ağır bir iş kazasının habercisidir.',
                'Ramak kala bildirimi kimseyi suçlamak veya cezalandırmak için değil, tehlikeyi kalıcı çözmek içindir.',
                'Düşen alet, kaygan zemin, arızalı korkuluk veya kırık kablo gibi olaylar anında amire/İSG\'ye (veya QR ile) bildirilir.',
                'Bildirilen her tehlike kayıt altına alınır ve kök nedeni giderilerek ekibe geri bildirim yapılır.',
                'Unutmayın: en kolay önlenen kaza, henüz gerçekleşmeden bildirilen kazadır.',
            ]],
            ['kaza_arastirma_rapor', 'acil_durum', 'İş Kazası Sonrası İlk Müdahale ve Raporlama', [
                'İş kazası olduğunda öncelik yaralının güvenliği ve 112/sağlık ekibinin acil müdahalesidir.',
                'Olay yeri (can güvenliği sağlandıktan sonra) kök neden incelemesi için değiştirilmeden korunur.',
                'En küçük kesik veya burkulma bile gizlenmez, revire/amire derhal bildirilir.',
                'İş kazaları en geç 3 iş günü içinde SGK\'ya bildirilmek zorundadır (5510 m.13).',
                'Kaza sonrası benzer kazaları önlemek için risk değerlendirmesi yenilenir ve dönüş eğitimi verilir.',
            ]],
            ['sel_su_baskini', 'acil_durum', 'Sel, Su Baskını ve Şiddetli Fırtına Önlemleri', [
                'Meteoroloji fırtına/sağanak uyarısında yüksekte çalışma, vinç ve derin kazı çalışmaları durdurulur.',
                'Su baskını riskinde elektrik ana panosu güvenli biçimde kapatılır; su içindeki kablolara yaklaşılmaz.',
                'Bodrum, kazı çukuru ve dere yatağı yakınındaki alanlar hızla üst kotlara tahliye edilir.',
                'Rüzgârda uçabilecek hafif sac, strafor, kalıp ve tabelalar bağlanarak sabitlenir.',
                'Fırtına sonrası elektrik, iskele, kazı şevi ve ağaç/direk devrilme kontrolü yapılmadan işe başlanmaz.',
            ]],

            // 10. KAPALI ALAN, MADEN, SU & TAŞERON
            ['is_izin_ptw', 'ozel_alanlar', 'İş İzin Sistemi (Permit to Work — PTW)', [
                'Yüksekte çalışma, sıcak iş, kapalı alan, kazı, elektrik/EKED ve ağır kaldırma için yazılı iş izni zorunludur.',
                'İş izni formu çalışma başlamadan sahada kontrol edilerek doldurulur ve yetkili onayına sunulur.',
                'İzinde belirtilen önlemlerden biri bile eksikse iş başlatılmaz; koşullar değişirse izin durdurulur.',
                'Aynı alanda birden fazla ekip çalışıyorsa (SIMOPS) karşılıklı tehlikeler koordine edilir.',
                'İş bitiminde alan temizlenip tehlikesiz olduğu doğrulandıktan sonra izin imzalanarak kapatılır.',
            ]],
            ['taseron_koordinasyon', 'ozel_alanlar', 'Taşeron (Alt İşveren) Saha Koordinasyonu', [
                'Sahaya giren her taşeron çalışanı önce işbaşı oryantasyonu alır ve evrak kontrolünden geçer.',
                'Taşeron ekipleri ana işverenin tüm İSG, KKD, iş izni ve trafik kurallarına birebir uymak zorundadır.',
                'Bir ekibin yarattığı tehlike (ör. üst katta kaynak/kırım) alt kattaki diğer ekipleri etkilememelidir.',
                'Taşeron ekipmanlarının periyodik kontrol raporları sahaya girişte kontrol edilir.',
                'Ortak alan uygunsuzlukları günlük saha turunda birlikte tespit edilip terminli kapatılır.',
            ]],
            ['asansor_kuyusu', 'ozel_alanlar', 'Asansör Kuyusu ve Kabin Üstünde Güvenli Çalışma', [
                'Asansör kuyusuna veya kabin üstüne girmeden önce revizyon kumandası açılır ve acil durdurma (STOP) test edilir.',
                'Kat kapıları açıkken önlerine sağlam bariyer ve "Bakım Var — Dikkat Kuyu Boşluğu" levhası konur.',
                'Kabin üstünde çalışırken düşme ve üst baş mesafesi (sıkışma) tehlikesine karşı emniyet kemeri ve baret kullanılır.',
                'Kuyu dibi çalışmasında kabinin hareket etmemesi için ana şalter kilitlenir (EKED) ve kuyu dibi STOP basılır.',
                'Asansör montajında boşluk içi iskele/platform kontrolü yapılır; kuyu içinde yalnız çalışılmaz.',
            ]],
            ['su_kenari_havuz', 'ozel_alanlar', 'Su Kenarı, Arıtma Havuzu ve Boğulma Önleme', [
                'Havuz, kanal ve su kenarı çalışmalarında korkuluk yoksa mutlaka onaylı can yeleği giyilir.',
                'Çalışma noktasında en az 30 m ipli can simidi ve kurtarma kancası hazır bulundurulur.',
                'Su kenarında kesinlikle tek başına çalışılmaz; görsel temaslı ikinci kişi bulunur.',
                'Su yakınında kullanılan elektrikli aletler pille/düşük gerilimle (SELV) veya 30 mA kaçak akım röleli çalışır.',
                'Suya düşen kişiyi kurtarmak için önce can simidi/ip atılır; yüzerek müdahale son çaredir.',
            ]],
            ['laboratuvar_guvenligi', 'ozel_alanlar', 'Laboratuvar ve Numune Hazırlama Güvenliği', [
                'Laboratuvarda yeme, içme, sakız çiğneme ve kozmetik uygulaması kesinlikle yasaktır.',
                'Uçucu ve toksik kimyasallarla yalnız çalışır durumdaki çeker ocak içinde işlem yapılır.',
                'Önlük, koruyucu gözlük, kapalı ayakkabı ve uygun eldiven giyilir; kırık cam çıplak elle toplanmaz.',
                'Tüm çözelti ve numune kapları içerik, tehlike sınıfı, tarih ve hazırlayan adı ile etiketlenir.',
                'Pipetlemede kesinlikle ağız kullanılmaz, puar/otomatik pipet kullanılır.',
            ]],
            ['maden_sev_trafik', 'ozel_alanlar', 'Açık Ocak Madeninde Şev ve İş Makinesi Trafiği', [
                'Basamak ve şev yüzeyleri çatlak, askıda kaya ve kayma belirtileri açısından vardiya başında kontrol edilir.',
                'Yükleme sırasında kamyon şoförü kabinde kalır; iş makinesi dönüş yarıçapına yaya girmez.',
                'Nakliye yollarında emniyet seddi (berm) lastik yarıçapının en az yarısı yüksekliğinde tutulur.',
                'Toz bastırma için yollar düzenli sulanır; görüşün düştüğü sis/tozda hız düşürülüp farlar yakılır.',
                'Şev dibinde dinlenme, araç parkı veya malzeme depolama kesinlikle yasaktır.',
            ]],
            ['maden_yeralti_ofk', 'ozel_alanlar', 'Yeraltı Havalandırma, Gaz Ölçümü ve Ferdi Kurtarıcı (ÖFK)', [
                'Yeraltına inen her çalışan oksijenli ferdi kurtarıcısını (ÖFK) zimmetli, mühürlü ve SKT kontrol edilmiş olarak taşır.',
                'Metan (CH₄), karbonmonoksit (CO) ve oksijen (O₂) seviyeleri kalibreli dedektörle sürekli izlenir.',
                'Ana ve tali havalandırma fanları durduğunda veya gaz alarmında tahliye prosedürü derhal uygulanır.',
                'Tahkimatsız (desteksiz) tavan altında asla çalışılmaz; kavşak ve alın tahkimatı düzenli kontrol edilir.',
                'Kaçış yolları, yaşam odası ve ÖFK açma-takma tatbikatı tüm yeraltı personelince düzenli tekrarlanır.',
            ]],
            ['patlatma_sahasi', 'ozel_alanlar', 'Patlatma Sahası ve Ateşleme Güvenliği', [
                'Patlayıcı madde taşıma, doldurma ve ateşleme yalnız yeterlilik belgeli ateşleyici tarafından yapılır.',
                'Ateşleme öncesi emniyet alanı boşaltılır, gözcüler yerleştirilir ve sesli siren uyarısı verilir.',
                'Yıldırım ve fırtına yaklaşırken patlayıcı doldurma ve ateşleme derhal durdurulur.',
                'Ateşleme sonrası duman dağılmadan ve ateşleyici "emniyetli" onayı vermeden sahaya girilmez.',
                'Patlamamış (rötarlı) lağım tespitinde müdahale edilmez, alan işaretlenir ve ateşleyici çağrılır.',
            ]],
            ['havalandirma_iklimlendirme', 'ozel_alanlar', 'Havalandırma Kanal Montajı ve İklimlendirme Servisi', [
                'Yüksek tavan kanal montajında sertifikalı manlift veya korkuluklu mobil iskele kullanılır.',
                'Galvaniz sac kenarları jilet gibi keskindir; kesilmeye dirençli eldiven ve kolluk zorunludur.',
                'Soğutucu akışkan (gaz) tüpleri dik sabitlenir; kaynak öncesi sistem basıncı tamamen boşaltılır.',
                'Çatı tipi klima/chiller bakımında kenar koruma veya yaşam hattı + enerji kilitleme (EKED) uygulanır.',
                'Flanş, lazer kesim ve spiral kanal makinelerinde koruyucu kapaklar ve göz/kulak KKD kullanılır.',
            ]],
            ['orman_agac_kesimi', 'ozel_alanlar', 'Ormancılık, Motorlu Testere ve Ağaç Kesim Güvenliği', [
                'Motorlu testere kullanan personel kesilmeye dayanıklı pantolon, yüz siperli baret, kulaklık ve eldiven giyer.',
                'Ağaç devirme yönü belirlenir, kaçış yolu (45° geri çapraz) temizlenir ve düşme yarıçapında kimse bulunmaz.',
                'Testere zincir freni, gaz kilidi ve titreşim takozları her çalışma öncesi kontrol edilir.',
                'Yakıt ikmali sıcak motorda ve açık alev yakınında yapılmaz; testere çalışır halde taşınmaz.',
                'Rüzgârlı havada ve askıda kalmış ağaçlarda çalışma durdurulur; tek başına kesim yapılmaz.',
            ]],
            ['tarim_traktor', 'ozel_alanlar', 'Tarım İşleri, Traktör ve Kuyruk Mili (PTO) Güvenliği', [
                'Traktörlerde devrilmeye karşı koruyucu kabin/çerçeve (ROPS) ve emniyet kemeri zorunludur.',
                'Kuyruk mili (PTO) muhafazasız kesinlikle çalıştırılmaz; dönen şaftın üzerinden atlanmaz.',
                'Traktör çamurluğunda, römork okunda veya yük üstünde yolcu taşınmaz.',
                'Tarım ilacı (pestisit) uygulamasında tulum, kimyasal eldiven, gözlük ve filtreli maske kullanılır.',
                'Eğimli arazide ani manevra yapılmaz; bakım öncesi motor kapatılıp el freni çekilir.',
            ]],
            ['yikim_kirma', 'ozel_alanlar', 'Yıkım, Kırım ve Asbest Farkındalığı', [
                'Eski binalarda yıkım öncesi asbest envanteri kontrol edilir; asbest varsa yalnız uzman ekiple sökülür.',
                'Yıkım öncesi elektrik, doğalgaz, su ve telefon hatlarının tamamen kesildiği belgelenir.',
                'Yapı kontrollü olarak üstten alta doğru yıkılır; alt katta zayıflatma veya kontrolsüz devirme yapılmaz.',
                'Yıkım etki alanı (bina yüksekliğinin en az 1,5 katı) tamamen boşaltılıp barikatlanır.',
                'Yoğun toza karşı sulu bastırma yapılır; operatör kabini FOPS/ROPS korumalı olmalıdır.',
            ]],
            ['kaynak_yangin_gozcusu', 'makine_kaynak', 'Yangın Gözcüsü Görev ve Sorumlulukları', [
                'Sıcak iş yapılan alanda kıvılcımın ulaşabileceği yanıcı varsa eğitimli bir yangın gözcüsü atanır.',
                'Gözcü, çalışanın göremediği alt kat/duvar arkası boşlukları izler ve yangın tüpünü hazır tutar.',
                'Gözcü sıcak iş sırasında başka bir işe yönlendirilmez; yalnız yangın güvenliğine odaklanır.',
                'İş bittikten sonra için için yanma riskine karşı en az 30–60 dakika alan kontrolü sürdürülür.',
                'Tehlikeli bir durum oluştuğunda gözcü sıcak işi anında durdurma yetkisine sahiptir.',
            ]],
            ['sapan_hasar_kontrol', 'kazi_iskele_vinc', 'Bez ve Çelik Sapanlarda Kullanım Dışı Kriterleri', [
                'Bez sapanlarda kesik, yırtık, kimyasal yanık, dikiş sökülmesi veya okunmayan etiket varsa imha edilir.',
                'Çelik halatta tel kırığı, ezilme, kuş kafesi deformasyonu veya paslanma görüldüğünde kullanılmaz.',
                'Kanca emniyet mandalı kırık veya kanca ağzı açılmış kaldırma aracı derhal servisten çekilir.',
                'Sapanlar kesinlikle düğümlenmez, kısaltmak için cıvata/çivi ile bağlanmaz.',
                'Sapanlar keskin metal/beton köşelerden koruyucu kılıf (köşebent) ile korunarak geçirilir.',
            ]],
            ['gece_calismasi', 'insaat', 'Gece ve Yetersiz Aydınlatmada Güvenli Çalışma', [
                'Gece çalışmalarında çalışma alanı, yürüyüş yolları ve merdivenler projektörle kamaşmasız aydınlatılır.',
                'Tüm çalışanlar yüksek görünürlüklü reflektörlü yelek giyer; el feneri/kafa lambası yedekli bulunur.',
                'Projektör kabloları ve tripodları devrilme ve takılma riskine karşı sabitlenir.',
                'Gece vardiyasında yorgunluk ve dikkat düşüşüne karşı daha sık kontrol ve dinlenme uygulanır.',
                'Acil durum aracı ve ilk yardım ekibinin karanlıkta ulaşım yolu açık ve işaretli tutulur.',
            ]],
            ['cam_seramik_kesim', 'insaat', 'Cam, Mermer, Seramik ve Keskin Malzeme Taşıma', [
                'Cam ve büyük levhalar vakumlu vantuz ile iki kişi tarafından, kesilmeye dirençli eldiven ve kollukla taşınır.',
                'Kırılan cam parçaları çıplak elle toplanmaz; kalın süpürge-faraşla sert kutuya konur.',
                'Mermer/seramik kesiminde sulu kesim yapılır, göz koruması ve FFP2/FFP3 toz maskesi takılır.',
                'Levhalar dik konumda özel A-sehpada sabitlenerek depolanır; devrilme riskine karşı bağlanır.',
                'Kesim makinesinin su pompası ve kaçak akım rölesi işe başlamadan kontrol edilir.',
            ]],
            ['kazan_buhar_dairesi', 'kimyasal_yangin', 'Kazan Dairesi ve Sıcak Su/Buhar Hatları', [
                'Kazan dairesine yetkisiz kişiler giremez; içeride yanıcı malzeme depolanması kesinlikle yasaktır.',
                'Doğalgaz dedektörü, havalandırma menfezleri, emniyet ventili ve manometre günlük kontrol edilir.',
                'Buhar ve sıcak su hatları yalıtımlı olmalı; flanş/vana bakımında basınç ve sıcaklık sıfırlanır.',
                'Kazanlar yalnız ateşçi belgeli personelce işletilir ve yılda bir periyodik muayenesi yapılır.',
                'Gaz kokusu hissedildiğinde elektrik anahtarına dokunulmaz, ana vana kapatılıp alan terk edilir.',
            ]],
            ['karot_derz_kesme', 'kazi_iskele_vinc', 'Karot ve Derz Kesme Makinesi Güvenliği', [
                'Karot delme öncesi beton içindeki elektrik kablosu ve borular dedektörle taranır.',
                'Karot sehpası dübel/vakum ile sağlam sabitlenir; alt katta çekirdek düşmesine karşı alan kapatılır.',
                'Derz kesme makinesinde koruyucu kapak, su beslemesi, kulaklık, gözlük ve S3 bot kullanılır.',
                'Benzinli derz kesme makinesi kapalı veya havasız alanlarda (CO zehirlenmesi!) kesinlikle çalıştırılmaz.',
                'Testere bıçağı tamamen durmadan makine taşınmaz veya temizlenmez.',
            ]],
            ['boya_puskurtme_airless', 'kimyasal_yangin', 'Yüksek Basınçlı Boya Püskürtme (Airless) Güvenliği', [
                'Airless tabancanın basıncı cildi delebilir (enjeksiyon yaralanması!); asla el veya vücuda doğrultulmaz.',
                'Nozul tıkanıklığını açmadan önce tetik kilitlenir, pompa durdurulur ve basınç tamamen tahliye edilir.',
                'Yüksek basınçlı boya enjeksiyonu küçük bir nokta gibi görünse de acil cerrahi gerektirir; derhal hastaneye gidilir.',
                'Tabanca ve pompa topraklaması statik kıvılcıma karşı kontrol edilir.',
                'Gözlük, organik buhar maskesi, tulum ve kimyasal eldiven zorunludur.',
            ]],
            ['seyyar_vinç_hiyab', 'kazi_iskele_vinc', 'Araç Üstü Vinç (Hiyap) Operasyon Güvenliği', [
                'Hiyap denge ayakları tam açılır; menhol, kazı kenarı veya yumuşak zemin üstüne basılmaz.',
                'Kaldırma sırasında operatör uzaktan kumanda ile yükü ve çevreyi en iyi gören güvenli noktada durur.',
                'Yük kasadan indirilirken spanzetler çözülmeden önce yükün kayma/devrilme durumu kontrol edilir.',
                'Enerji nakil hatlarının altında hiyap bomu kesinlikle açılmaz.',
                'Yıllık periyodik muayene, yük momenti göstergesi ve kanca mandalı kontrol edilir.',
            ]],
            ['bakim_onarim_genel', 'makine_kaynak', 'Genel Bakım – Onarım Güvenliği', [
                'Bakım işleri planlı, yazılı iş emri/izni ve enerji izolasyonu (EKED/LOTO) ile yapılır.',
                'Çalışma alanı barikatlanır; sökülen koruyucu ve parçalar geçiş yolunu kapatmayacak şekilde dizilir.',
                'Doğru ve sağlam el aleti kullanılır; doğaçlama/uygunsuz aparatlarla zorlama yapılmaz.',
                'Yağ, gres ve temizlik solventleri anında toplanır; yanıcı bezler metal kutuya atılır.',
                'Bakım tamamlanınca tüm makine koruyucuları geri takılmadan deneme çalışması yapılmaz.',
            ]],
            ['tavan_vinci_caraskal', 'kazi_iskele_vinc', 'Köprülü Tavan Vinci ve Caraskal Güvenliği', [
                'Tavan vinci yalnız eğitimli personelce kullanılır; kumanda butonları ve acil durdurma test edilir.',
                'Yük dikey olarak kaldırılır; eğik çekme (sürükleme) kesinlikle yapılmaz.',
                'Sesli/ışıklı ikaz çalışır durumda tutulur; yük çalışanların başı üzerinden geçirilmez.',
                'Caraskal ve monoraylarda üst/alt limit switch ve kanca mandalı her kullanım öncesi kontrol edilir.',
                'İş bitiminde kanca baş hizasının üstüne kaldırılır ve güvenli park konumuna alınır.',
            ]],
            ['yuksek_basincli_yikama', 'makine_kaynak', 'Yüksek Basınçlı Yıkama Makinesi Güvenliği', [
                'Yüksek basınçlı su jeti ciddi kesik ve göz yaralanmasına yol açar; asla kimseye veya kendi ayağınıza tutulmaz.',
                'Yüz siperi, su geçirmez çizme ve eldiven giyilir; elektrik panosu ve prizlere su sıkılmaz.',
                'Makinenin elektrik hattında 30 mA kaçak akım rölesi bulunur; kablolar sudan uzak tutulur.',
                'Tabanca tetiği bantla sabitlenmez; bırakıldığında basıncı kesmelidir.',
                'Yüksekte veya merdivende basınçlı yıkama geri tepme nedeniyle dengenizi bozabilir; platform kullanılır.',
            ]],
            ['is_basi_yeni_calisan', 'acil_durum', 'Yeni Başlayan ve Görevi Değişen Çalışanların Korunması', [
                'İşe yeni başlayan çalışanlar ilk aylarda kazaya en açık gruptur; işbaşı eğitimi almadan sahaya çıkmaz.',
                'Deneyimli bir usta/rehber yeni çalışana alanın tehlikelerini, acil çıkışları ve KKD\'yi bizzat gösterir.',
                'Emin olunmayan hiçbir makine çalıştırılmaz; "sormak ayıp değil, sormamak tehlikelidir."',
                'Görevi veya çalıştığı bölüm değişen personele yeni işine özgü riskler ayrıca anlatılır.',
                'Genç çalışanların (18 yaş altı) ağır ve tehlikeli işlerde çalıştırılması kesinlikle yasaktır.',
            ]],
            ['yangin_kapisi_alarm', 'acil_durum', 'Yangın Kapıları, Duman Dedektörleri ve Sprinkler', [
                'Yangın kapıları takozla açık bırakılmaz; yangın anında duman ve alevin yayılmasını durdurur.',
                'Sprinkler başlıklarının altında en az 50 cm boşluk bırakılır; malzeme istiflenmez, eşya asılmaz.',
                'Duman ve ısı dedektörleri boya/toz çalışmasında geçici korunursa iş bitiminde kapağı mutlaka çıkarılır.',
                'Yangın ihbar panelindeki arıza veya susturma ışıkları derhal teknik ekibe bildirilir.',
                'Acil yönlendirme armatürlerinin elektrik kesintisinde yanar durumda olduğu periyodik test edilir.',
            ]],
            ['ekranli_kablo_yangin', 'elektrik_loto', 'Elektrikli Isıtıcı ve Priz Aşırı Yüklenme Önlemi', [
                'Ofis ve konteynerlerde seyyar rezistanslı ısıtıcılar yangın riski taşır; devrilme emniyetsiz cihaz kullanılmaz.',
                'Üçlü prizlerin ucuna başka üçlü priz (papatya dizilimi) kesinlikle takılmaz.',
                'Çay makinesi, su ısıtıcısı ve ısıtıcı gibi yüksek akımlı cihazlar doğrudan duvar prizine takılır.',
                'Mesai sonunda gerekli olmayan tüm ısıtıcı, şarj aleti ve elektrikli cihazlar kapatılır.',
                'Isınan fiş, gevşek priz veya cızırtı sesi fark edildiğinde kullanım durdurulup elektrikçiye haber verilir.',
            ]],
            ['saha_gozluk_toz', 'kkd_solunum', 'Rüzgârlı ve Tozlu Havada Göz ve Solunum Koruması', [
                'Rüzgârlı şantiye ve açık ocaklarda savrulan kum/toz kornea çizilmesine yol açar; sızdırmaz gözlük takılır.',
                'Göze yabancı cisim kaçtığında kesinlikle ovuşturulmaz; temiz suyla yıkanıp sağlık birimine gidilir.',
                'Toz yoğunluğunun arttığı durumlarda FFP2 maske takılır ve sulama (arazöz) talep edilir.',
                'Rüzgâr hızı arttığında hafif malzeme ve saç panellerin uçmasına karşı saha kontrol edilir.',
                'Kontakt lens kullananlar tozlu ve kimyasallı ortamlarda kapalı gözlük takmaya ekstra özen gösterir.',
            ]],
            ['egimli_zemin_merdiven', 'ergonomi_saglik', 'Eğimli Zemin, Rampalar ve Kot Farkları', [
                'Geçici şantiye rampalarında kaymayı önleyici çıtalar ve her iki yanda korkuluk bulunur.',
                'Eğimli zeminde ağır el arabası veya transpalet taşırken yükün önüne geçilmez, kontrol korunur.',
                'Basamak ve kot farkları sarı-siyah şerit veya parlak boya ile görünür hâle getirilir.',
                'Yağışlı havalarda çamurlu rampalarda yürüme hızı düşürülür, ayakkabı tabanı temizlenir.',
                'Kırık veya sallanan basamak ve geçiş tahtaları anında onarılır.',
            ]],
            ['etiketleme_atik', 'kimyasal_yangin', 'Tehlikeli Atık Ayrıştırma ve Depolama', [
                'Kontamine ambalaj, atık yağ, tinerli bez, floresan ve pil evsel çöpe kesinlikle atılmaz.',
                'Her atık türü etiketli, sızdırmaz ve kapaklı geçici depolama konteynerine ayrıştırılır.',
                'Atık sahası beton zeminli, üstü kapalı, kilitli ve dökülme kiti + yangın söndürücülü olmalıdır.',
                'Farklı kimyasal atıklar tepkime riskine karşı aynı varile dökülmez.',
                'Tehlikeli atıklar yalnız lisanslı taşıyıcı ve bertaraf firmalarına teslim edilir.',
            ]],
            ['kaynak_dumani_saglik', 'kkd_solunum', 'Kaynak Dumanı, Metal Gazları ve Havalandırma', [
                'Paslanmaz çelik ve galvaniz kaynağında açığa çıkan krom/çinko dumanları ciddi sağlık riski taşır.',
                'Mümkün olan her noktada lokal duman emici (akrobat davlumbaz) kaynak noktasına yakın konumlandırılır.',
                'Kapalı veya dar alanlarda kaynak yapılırken cebri havalandırma ve FFP3/P3 solunum koruması zorunludur.',
                'Baş kaynak dumanı bulutunun doğrudan üstünde tutulmaz; yan açıdan çalışılır.',
                'Galvaniz kaplı metallerde kaynak öncesi kaplama bölgesi mümkünse taşlanarak temizlenir.',
            ]],
            ['iskele_etiket_sistemi', 'kazi_iskele_vinc', 'İskele Yeşil / Kırmızı Kontrol Etiketi Sistemi', [
                'YEŞİL etiket iskelenin yetkili kişi tarafından kontrol edilip kullanıma uygun onaylandığını gösterir.',
                'KIRMIZI etiket (veya etiketsiz iskele) kurulumu/sökümü süren veya güvensiz iskeledir — ÇIKILMAZ!',
                'İskeleler en az haftada bir ve her fırtına/değişiklik sonrası yeniden kontrol edilip etiketlenir.',
                'Etiket üzerindeki azami yük sınıfı (kg/m²) aşılmaz.',
                'İskele üzerinde eksik kalas, gevşek kelepçe veya eksik korkuluk görülürse çıkış durdurulur.',
            ]],
            ['vinc_rampa_isaretci', 'kazi_iskele_vinc', 'İşaretçi (Sapancı) El İşaretleri ve Telsiz Disiplini', [
                'İşaretçi operatörün görüş alanında, reflektörlü yelekle ve yükten güvenli uzaklıkta durur.',
                'Standart evrensel el işaretleri kullanılır; belirsiz işaret verildiğinde operatör yükü durdurur.',
                'Görüşün kapalı olduğu noktalarda ayrı ve net frekansta telsiz iletişimi zorunludur.',
                'Acil DUR işaretini sahadaki herkes verebilir ve operatör derhal hareketi keser.',
                'İşaretçi aynı anda yükün gidiş yönünü ve çevredeki yayaları kontrol eder.',
            ]],
            ['is_makinesi_kor_nokta', 'forklift_trafik', 'Ekskavatör ve Yükleyici Kör Noktaları', [
                'İş makinelerinin etrafında operatörün aynadan dahi göremediği geniş kör noktalar vardır.',
                'Makineye yaklaşmadan önce operatörle göz teması kurulur, el işaretiyle durdurulup kova yere indirilir.',
                'Ekskavatörün kuyruk dönüş (salınım) yarıçapına ve duvarla makine arasına asla girilmez.',
                'Makine çalışırken kabin merdivenine tırmanılmaz, kovada insan taşınmaz.',
                'Operatör geri hareket öncesi kornaya basar, kamera/aynaları ve işaretçiyi kontrol eder.',
            ]],
            ['yuzey_temizligi_kumlama', 'makine_kaynak', 'Kumlama ve Yüzey Hazırlama Güvenliği', [
                'Kumlama işlerinde silika içermeyen aşındırıcılar tercih edilir; basınçlı hava beslemeli kumlama başlığı kullanılır.',
                'Kumlama nozulu ölü adam (bırakınca duran) tetikli olmalı ve çalışma alanı tamamen kapatılmalıdır.',
                'Hortum bağlantılarında kırbaçlama emniyet pimi ve halatı bulunur.',
                'Yüksek gürültü nedeniyle çift işitme koruması ve koruyucu tulum/eldiven giyilir.',
                'Hava besleme kompresörünün filtresi ve karbonmonoksit izlemesi düzenli kontrol edilir.',
            ]],
            ['kazasiz_gun_kultur', 'acil_durum', 'İşe Başlamadan 30 Saniye Kuralı (Dur – Bak – Düşün)', [
                'Her yeni göreve başlamadan önce 30 saniye durup etrafına bak: en büyük tehlike ne?',
                'Bu iş için gerekli izin, KKD, sağlam ekipman ve koruyucular eksiksiz yerinde mi?',
                'Benim yapacağım iş alt katta veya yanımda çalışan bir arkadaşımı riske atıyor mu?',
                'Acil bir durumda kaçış yolum, yangın söndürücü ve ilkyardım erişimim açık mı?',
                'Şüphe duyduğun hiçbir işi "bir kereden bir şey olmaz" diyerek başlatma; önce güvenli hâle getir.',
            ]],
        ];

        foreach ($ekler as [$anahtar, $kategori, $baslik, $maddeler]) {
            $kartlar[$anahtar] = [
                'kategori' => $kategori,
                'baslik' => $baslik,
                'maddeler' => $maddeler,
            ];
        }

        // 100+ hedefini tamamlamak için ek pratik saha kartları (toplam 102 kart)
        $ek2 = [
            ['yangin_elektrik', 'kimyasal_yangin', 'Elektrik Yangınlarına Müdahale', 'Elektrik yangınında önce ana şalter kapatılır; enerji kesilmeden su veya köpük sıkılmaz, CO2 veya KKT kullanılır.'],
            ['yanik_ilkyardim', 'acil_durum', 'Termal ve Kimyasal Yanıklarda İlkyardım', 'Yanık bölge en az 15–20 dk soğuk/ılık akan su altında tutulur; diş macunu/yoğurt sürülmez, kabarcıklar patlatılmaz.'],
            ['elektrik_carpmasi_kurtarma', 'elektrik_loto', 'Elektrik Çarpmasında Güvenli Kurtarma', 'Akıma kapılan kişiye çıplak elle dokunulmaz; önce enerji kesilir, kesilemiyorsa kuru yalıtkan cisimle uzaklaştırılıp 112 aranır.'],
            ['sicak_yuzey_koruma', 'makine_kaynak', 'Sıcak Yüzeyler, Fırın ve Buhar Yanıkları', 'Fırın, kaynak parçası ve sıcak kalıplara çıplak elle dokunulmaz; ısıya dayanıklı eldiven ve sıcak yüzey uyarı levhası kullanılır.'],
            ['taseron_elektrik_pano', 'elektrik_loto', 'Şantiye Tali Panoları ve Topraklama Kazığı', 'Tali panolar zeminden yükseltilir, yağmura karşı korunaklı olur, kapağı kapalı ve 30 mA kaçak akım röleli tutulur.'],
            ['kalip_dikme_kontrol', 'kazi_iskele_vinc', 'Kalıp Altı Teleskopik Dikme Güvenliği', 'Dikmeler eksenel şakülünde kurulur, pim yerine inşaat demiri takılmaz, alt-üst başlıklar ve çapraz bağlantılar eksiksiz yapılır.'],
            ['beton_vibrator', 'kazi_iskele_vinc', 'Beton Vibratörü Kullanım Güvenliği', 'Vibratör kablosu ve fişi ıslak beton içinde kontrol edilir; hortum kıvrılmaz, su geçirmez çizme, gözlük ve eldiven giyilir.'],
            ['civi_tabancasi', 'makine_kaynak', 'Havalı ve Gazlı Çivi Çakma Tabancaları', 'Emniyet ucu devre dışı bırakılmaz, asla kişilere doğrultulmaz, sıkışma ve dolumda hava/gaz bağlantısı kesilip gözlük takılır.'],
            ['forklift_sarj_lpg', 'forklift_trafik', 'LPG\'li ve Dizel Forklift Yakıt İkmali', 'Yakıt veya LPG tüpü değişimi açık havada, motor kapalı, sigarasız ve yangın söndürücü yanında eldiven-gözlükle yapılır.'],
            ['depo_yaya_ayrimi', 'forklift_trafik', 'Depo İçi Yaya Güvenliği ve Ayna Kullanımı', 'Yayalar yeşil yaya yolunu takip eder, kör köşelerde durup aynaya bakar, forklift operatörüyle göz teması kurmadan geçmez.'],
            ['merdiven_sahanlik', 'insaat', 'Şantiye Merdivenleri ve Sahanlık Aydınlatması', 'Merdiven basamaklarına malzeme/moloz bırakılmaz, geçici korkuluklar ve sahanlık aydınlatması sürekli çalışır tutulur.'],
            ['cep_ici_kesici', 'makine_kaynak', 'Kesici El Aletlerinin Güvenli Taşınması', 'Falçata, tornavida ve keski açıkta cepte taşınmaz; koruyucu kılıf/alet kemeri kullanılır ve körelen uçlar zamanında yenilenir.'],
            ['boya_havalandirma', 'kimyasal_yangin', 'Kapalı Alan Boya ve Epoksi Uygulamaları', 'Epoksi ve poliüretan uygulamalarında sürekli cebri egzoz fanı çalıştırılır, organik buhar + partikül maskesi ve tulum giyilir.'],
            ['cati_isiklik_dusme', 'insaat', 'Çatı Işıklıkları ve Polikarbon Paneller', 'Işıklıkların üzerine korkuluk veya taşıyıcı ızgara/ağ yapılmadan yaklaşılmaz; üzeri tozla kaplandığında sağlam çatı sanılmamalıdır.'],
            ['kompresor_basinc', 'kimyasal_yangin', 'Hava Kompresörleri ve Basınç Emniyeti', 'Kompresör kayış-kasnak koruyucusu kapalı tutulur, emniyet ventili ve manometre sağlamlığı ile yıllık muayene etiketi kontrol edilir.'],
            ['vinc_enerji_hatti', 'kazi_iskele_vinc', 'Enerji Nakil Hatları Yakınında Vinç Çalışması', 'Hat gerilimine göre güvenli yaklaşma mesafesi belirlenir, hat altına fiziki engel/ikaz bayrağı konur ve gözcü atanır.'],
            ['dis_cephe_rüzgar', 'insaat', 'Dış Cephe Çalışmalarında Rüzgâr ve Hava Koşulları', 'Şiddetli rüzgâr, sis, sağanak ve buzlanmada dış cephe iskelesi, gondol ve çatı çalışmaları derhal durdurulur.'],
            ['kapi_sikisma', 'ergonomi_saglik', 'Sıkışma Noktaları (Pinch Points) Farkındalığı', 'Kapı menteşesi, makine kapağı, rampa, zincir-dişli ve yük indirme noktalarında parmak ve eller hareket hattından uzak tutulur.'],
            ['goz_temizligi_toz', 'kkd_solunum', 'Kaynak Çapağı ve Göz Koruması Alışkanlığı', 'Taşlama ve çekiçle cüruf kırma sırasında kaynak maskesi kaldırılsa bile altta şeffaf koruyucu gözlük takılı olmalıdır.'],
            ['is_ekipmani_gunluk', 'makine_kaynak', 'İş Ekipmanı Günlük Operatör Kontrolü', 'Her vardiya başında makine/araç freni, koruyucusu, acil durdurması ve yağ/hava kaçakları kontrol edilip QR/forma işlenir.'],
            ['acil_toplanma_yoklama', 'acil_durum', 'Toplanma Alanı Yoklama ve Ziyaretçi Takibi', 'Tahliyede her bölüm sorumlusu çalışan ve ziyaretçi listesini sayar; eksik kişi varsa derhal acil durum koordinatörüne bildirir.'],
            ['yuksekte_alet_baglama', 'insaat', 'Yüksekte Çalışmada Alet Bağlama ve Çanta Kullanımı', 'Anahtar, çekiç ve matkap alet bağlama ipiyle kemere/korkuluğa sabitlenir; serbest malzeme kapalı alet çantasında taşınır.'],
            ['taseron_myk_belge', 'ozel_alanlar', 'Mesleki Yeterlilik (MYK) ve Yetkisiz İş Yasağı', 'Tehlikeli ve çok tehlikeli mesleklerde MYK/ustalık belgesi ve operatör belgesi olmayan personel ilgili işte çalıştırılmaz.'],
            ['kaynak_tupu_devrilme', 'kimyasal_yangin', 'Kaynak Tüplerinin Devrilme ve Vana Koruması', 'Tüpler kapaksız taşınıp devrilirse vana kırılarak roket gibi fırlayabilir; tüpler daima zincirli ve kapaklı tutulur.'],
            ['gece_yaya_reflektor', 'forklift_trafik', 'Karanlıkta ve Kış Aylarında Görünürlük', 'Alacakaranlık, sis ve yağışta reflektörlü yelek olmadan açık sahada yürünmez; araç far ve ikaz lambaları sürekli kontrol edilir.'],
            ['su_alti_kablo_kazi', 'kazi_iskele_vinc', 'Kazıda Yeraltı Doğalgaz ve Elektrik Hatlarına Rastlanması', 'İkaz şeridi veya boru/kablo görüldüğünde makineyle kazı hemen durdurulur, el aletiyle kontrollü açılır ve şebeke kurumu aranır.'],
            ['kimyasal_depo_havalandirma', 'kimyasal_yangin', 'Kimyasal Depo Düzeni ve Sızıntı Tavaları', 'Kimyasal depolar kilitli, havalandırmalı, sızıntı tavaları üzerinde ve yanıcı-oksitleyici sınıfları ayrı olacak şekilde düzenlenir.'],
            ['ergonomi_diz_corabi', 'ergonomi_saglik', 'Zemin İşlerinde Diz Koruma ve Duruş', 'Seramik, parke, şap ve tesisat gibi diz üstü işlerde koruyucu dizlik kullanılır; uzun süre çömelmede sık pozisyon değiştirilir.'],
            ['yangin_tupu_aylik', 'kimyasal_yangin', 'Yangın Söndürücü Aylık Görsel Kontrolü', 'Manometre yeşilde mi, emniyet pimi ve mührü sağlam mı, hortum çatlak mı, erişim açık mı — her ay kontrol edilip kayıt altına alınır.'],
            ['kablo_kopru_gecis', 'elektrik_loto', 'Araç Geçiş Yollarında Kablo Koruması', 'Geçici elektrik kabloları araç yolundan yerden geçirilecekse mutlaka ağır yük dayanımlı kablo koruma rampası içine alınır.'],
        ];

        foreach ($ek2 as [$anahtar, $kategori, $baslik, $ozet]) {
            $kartlar[$anahtar] = [
                'kategori' => $kategori,
                'baslik' => $baslik,
                'maddeler' => [
                    $ozet,
                    'İşe başlamadan önce çalışma alanı, ekipman sağlamlığı ve koruyucular gözle kontrol edilir.',
                    'İşe özgü zorunlu KKD (baret, gözlük, eldiven, S3 ayakkabı, maske/kemer) eksiksiz kullanılır.',
                    'Güvensiz bir durum, arıza veya ramak kala fark edildiğinde çalışma durdurulup amire bildirilir.',
                    'İş bitiminde ekipman güvenli konuma alınır, enerji kesilir ve çalışma alanı tertipli bırakılır.',
                ],
            ];
        }

        return $kartlar;
    }

    /**
     * Saha vardiya başlarında en sık kullanılan 12 öncelikli Toolbox şablon anahtarı.
     *
     * @return array<string, array{baslik: string, kategori: string, maddeler: array<int, string>}>
     */
    public static function oneCikanSablonlar(): array
    {
        $tum = static::liste();
        $anahtarlar = [
            'yuksekte_calisma',
            'iskele',
            'loto_kilitleme',
            'sicak_is',
            'kaldirma_sapanlama',
            'kapali_alan',
            'goz_temizligi_toz',
            'kimyasal',
            'is_ekipmani_gunluk',
            'forklift',
            'saha_tertip_duzen',
            'ergonomi_diz_corabi',
        ];

        $sonuc = [];
        foreach ($anahtarlar as $k) {
            if (isset($tum[$k])) {
                $sonuc[$k] = $tum[$k];
            }
        }

        return $sonuc;
    }

    /**
     * Seçilen kartın kategorisine göre vardiya başında ekibe sorulacak 3 kısa kontrol sorusu üretir.
     *
     * @return array<int, string>
     */
    public static function sorular(string $anahtar): array
    {
        $kart = static::liste()[$anahtar] ?? null;
        $kategori = $kart['kategori'] ?? 'genel';

        return match ($kategori) {
            'insaat', 'kazi_iskele_vinc' => [
                'Bugünkü çalışma alanında düşme, boşluk veya askıda yük riski hangi noktalarda var?',
                'Emniyet kemeri / iskele etiketi / sapan kontrolünü işe başlamadan önce kim doğruladı?',
                'Olumsuz hava veya arıza durumunda işi durdurup kime haber vereceğiz?',
            ],
            'elektrik_loto' => [
                'Çalışma öncesi tüm enerji kaynakları kesilip kişisel kilit-etiket (EKED) takıldı mı?',
                'Gerilim yokluğu (sıfır enerji) uygun ölçüm cihazıyla doğrulandı mı?',
                'Kaçak akım rölesi, kablo izolasyonu ve izole eldiven sağlam mı?',
            ],
            'makine_kaynak' => [
                'Sıcak iş / bakım izni ve yangın söndürücü (KKT/CO₂) çalışma noktasında hazır mı?',
                'Makine koruyucuları ve acil durdurma butonu eksiksiz çalışıyor mu?',
                'İş bitiminde en az 30–60 dakika yangın gözetimini kim yapacak?',
            ],
            'kimyasal_yangin' => [
                'Kullanılacak kimyasalın GBF (SDS) piktogramları ve zorunlu KKD\'leri biliniyor mu?',
                'Göz/vücut duşu, kimyasal döküntü kiti ve yangın tüpü erişilebilir durumda mı?',
                'Uyumsuz kimyasallar ayrı depolanıyor ve kaplar etiketli mi?',
            ],
            'ozel_alanlar' => [
                'Kapalı alan giriş izni ve 4 gaz ölçümü (O₂, LEL, CO, H₂S) kaydedildi mi?',
                'Dışarıda sürekli iletişimde kalacak gözcü ve kurtarma ekipmanı hazır mı?',
                'Acil durumda gözcünün tek başına içeri girmeyeceği kuralı herkesçe biliniyor mu?',
            ],
            'forklift_trafik' => [
                'Forklift / araç günlük kontrolü ve kör nokta ikazları yapıldı mı?',
                'Yaya yolları ile araç geçiş güzergâhları birbirinden net ayrılmış mı?',
                'Reflektörlü yelek ve hız sınırı kuralına tüm ekip uyuyor mu?',
            ],
            default => [
                'Bugünkü işimizde en kritik 2 tehlike nedir ve hangi önlemi aldık?',
                'Gerekli tüm KKD\'ler (EN 397/388/20345) sağlam ve eksiksiz mi?',
                'Güvensiz bir durum veya ramak kala gördüğümüzde nasıl bildirim yapacağız?',
            ],
        };
    }
}
