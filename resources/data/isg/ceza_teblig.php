<?php

// [M4] config/isg.php monolitinden ayrıştırılan tembel yüklenen katalog (App\Support\IsgVerisi).
return [
    'ihlal_kategorileri' => [
        'Kişisel Koruyucu Donanım' => [
            ['madde' => 'KKD kullanmama', 'dayanak' => '6331 s.K. m.19/2-b; KKD Yönetmeliği m.10'],
            ['madde' => 'Emniyet kemeri takmama (yüksekte çalışma)', 'dayanak' => '6331 s.K. m.19/2-b; Yapı İşlerinde İSG Yönetmeliği'],
            ['madde' => "KKD'yi amacına uygun kullanmama / koruma", 'dayanak' => '6331 s.K. m.19/2-b; 4857 s.K. m.25-II/(ı)'],
        ],
        'Makine ve Ekipman' => [
            ['madde' => 'Güvenlik tertibatını devre dışı bırakma', 'dayanak' => '6331 s.K. m.19/2-a,c; 4857 s.K. m.25-II/(ı)'],
            ['madde' => 'Yetkisiz makine/ekipman kullanımı', 'dayanak' => '6331 s.K. m.19/2-ç; İş Ekipmanları Yönetmeliği'],
            ['madde' => 'Arızalı ekipmanla çalışmaya devam etme', 'dayanak' => '6331 s.K. m.19/2-e'],
            ['madde' => 'Ekipmanı talimata aykırı kullanma', 'dayanak' => '6331 s.K. m.19/2-ç'],
        ],
    ],
    'yaptirimlar' => [
        'sozlu_uyari' => ['ad' => 'Sözlü Uyarı', 'aciklama' => 'İlk/hafif ihlalde sözlü ikaz; tutanakla kayıt altına alınır.'],
        'yazili_ihtar' => ['ad' => 'Yazılı İhtar', 'aciklama' => 'Tekrarında fesih sürecine dayanak olacak yazılı uyarı.'],
        'ucret_kesme' => ['ad' => 'Ücret Kesme Cezası', 'aciklama' => '4857 md.38 — ayda en fazla iki gündelik kesilebilir.'],
        'yazili_savunma' => ['ad' => 'Yazılı Savunma Talebi', 'aciklama' => 'Çalışandan süre verilerek yazılı savunma istenir.'],
    ],

    // İşverene İPC (İdari Para Cezası) Tebliği — 6331 s.K. m.26 kapsamındaki
    // ihlal başlıkları. Ceza tutarları her yıl yeniden değerleme oranıyla
    // güncellendiğinden burada SABİT TL tutarı YOK — resmi tebligattaki
    // tutar kullanıcı tarafından girilir.
    'ipc_maddeleri' => [
        // Temel 10 madde (geriye dönük test ve kayıt uyumu için başlıklar korunmuştur)
        ['baslik' => 'Risk Değerlendirmesi Yaptırmama', 'madde' => '6331 m.26/1-ç (m.10/1)', 'kategori' => 'Risk & Ölçüm', 'aciklama' => '6331 s.K. m.10 uyarınca risk değerlendirmesinin yapılmaması veya yaptırılmaması (devam eden her ay için ayrıca uygulanır).'],
        ['baslik' => 'İSG Hizmeti Sağlamama', 'madde' => '6331 m.26/1-b (m.6/1-a)', 'kategori' => 'İSG Organizasyonu', 'aciklama' => '6331 s.K. m.6, m.8 uyarınca İGU / işyeri hekimi / DSP görevlendirilmemesi veya OSGB hizmeti alınmaması (her ay için).'],
        ['baslik' => 'Acil Durum Planı Eksikliği', 'madde' => '6331 m.26/1-d (m.11, m.12)', 'kategori' => 'Acil Durum', 'aciklama' => '6331 s.K. m.11, m.12 uyarınca acil durum planının hazırlanmaması, destek elemanı görevlendirilmemesi veya tatbikat yapılmaması.'],
        ['baslik' => 'İş Kazası/Meslek Hastalığı Bildirim İhlali', 'madde' => '6331 m.26/1-e (m.14/2)', 'kategori' => 'Kaza & Bildirim', 'aciklama' => '6331 s.K. m.14 uyarınca iş kazası/meslek hastalığının 3 iş günü içinde SGK\'ya bildirilmemesi.'],
        ['baslik' => 'Sağlık Gözetimi Yaptırmama', 'madde' => '6331 m.26/1-f (m.15/1-2)', 'kategori' => 'Sağlık Gözetimi', 'aciklama' => '6331 s.K. m.15 uyarınca işe giriş/periyodik sağlık muayenelerinin yaptırılmaması veya sağlık raporu alınmaması (çalışan başına).'],
        ['baslik' => 'Eğitim / Bilgilendirme Eksikliği', 'madde' => '6331 m.26/1-ğ (m.17)', 'kategori' => 'Eğitim & Bilgilendirme', 'aciklama' => '6331 s.K. m.16, m.17 uyarınca çalışanlara İSG eğitimi verilmemesi/bilgilendirme yapılmaması (çalışan başına).'],
        ['baslik' => 'Çalışan Temsilcisi / Kurul Eksikliği', 'madde' => '6331 m.26/1-ı,i (m.20, m.22)', 'kategori' => 'İSG Organizasyonu', 'aciklama' => '6331 s.K. m.20, m.22 uyarınca çalışan temsilcisi görevlendirilmemesi veya İSG kurulu oluşturulmaması / kurul kararlarının uygulanmaması.'],
        ['baslik' => 'Koruyucu / Önleyici Tedbir Eksikliği', 'madde' => '6331 m.26/1-a (m.4/1-a,b)', 'kategori' => 'Genel Yükümlülük', 'aciklama' => '6331 s.K. m.4, m.5 uyarınca mesleki risklerin önlenmesi, organizasyon ve gözetim yükümlülüğünün yerine getirilmemesi.'],
        ['baslik' => 'Durdurma Kararına Uymama', 'madde' => '6331 m.26/1-l (m.25)', 'kategori' => 'İşin Durdurulması', 'aciklama' => '6331 s.K. m.25 uyarınca işin durdurulması kararına rağmen mühür fekki/izinsiz çalışma yapılması (ayrıca hapis cezası yaptırımı).'],

        // 6331 m.26 Tam Katalog (Ek 28 Fıkra — Toplam 37 İPC Maddesi)
        ['baslik' => 'İşyeri İSG Tedbirlerini İzlememe ve Denetlememe', 'madde' => '6331 m.26/1-a (m.4/1-b)', 'kategori' => 'Genel Yükümlülük', 'aciklama' => 'İşyerinde alınan İSG tedbirlerine uyulup uyulmadığını izlememe, denetlememe ve uygunsuzlukları gidermeme.'],
        ['baslik' => 'İSG Profesyoneline Araç-Gereç, Mekan ve Zaman Sağlamama', 'madde' => '6331 m.26/1-b (m.6/1-b,c)', 'kategori' => 'İSG Organizasyonu', 'aciklama' => 'Görevlendirilen İGU ve işyeri hekiminin görevlerini yerine getirmesi için gerekli araç, gereç, mekan ve koordinasyonu sağlamama.'],
        ['baslik' => 'İSG Profesyonelinin Yazılı Tedbir Önerilerini Yerine Getirmeme', 'madde' => '6331 m.26/1-b (m.6/1-ç)', 'kategori' => 'İSG Organizasyonu', 'aciklama' => 'Onaylı defter / yazılı bildirimle işverene iletilen İSG mevzuatına uygun tedbirleri yerine getirmeme.'],
        ['baslik' => 'Hayati Tehlikeyi Bakanlığa Bildirmeme / Çalışanı Bilgilendirmeme', 'madde' => '6331 m.26/1-c (m.8/1-6)', 'kategori' => 'İSG Organizasyonu', 'aciklama' => 'İGU/hekim görevlendirmesinin bağımsızlığını kısıtlama veya hayati tehlike halinde yasal prosedüre uymama.'],
        ['baslik' => 'Kontrol, Ölçüm, İnceleme ve Araştırma Yaptırmama', 'madde' => '6331 m.26/1-ç (m.10/4)', 'kategori' => 'Risk & Ölçüm', 'aciklama' => 'Çalışma ortamı maruziyet (gürültü, toz, aydınlatma, termal konfor, kimyasal vb.) ölçümlerini ve araştırmalarını yaptırmama.'],
        ['baslik' => 'Ciddi ve Yakın Tehlikede Tahliye Düzenlemesi Yapmama', 'madde' => '6331 m.26/1-d (m.12)', 'kategori' => 'Acil Durum', 'aciklama' => 'Ciddi, yakın ve önlenemeyen tehlike durumunda çalışanların işi bırakıp güvenli yere gitmesi için talimat ve düzenleme yapmama.'],
        ['baslik' => 'İş Kazası ve Ramak Kala Olay Kaydı Tutmama', 'madde' => '6331 m.26/1-e (m.14/1)', 'kategori' => 'Kaza & Bildirim', 'aciklama' => 'Bütün iş kazalarının, meslek hastalıklarının ve ramak kala olayların kaydını tutmama, inceleyip rapor düzenlememe.'],
        ['baslik' => 'Sağlık Hizmet Sunucularının İş Kazası / Meslek Hastalığı Bildirim İhlali', 'madde' => '6331 m.26/1-e (m.14/4)', 'kategori' => 'Kaza & Bildirim', 'aciklama' => 'Sağlık hizmeti sunucuları veya işyeri hekimlerinin iş kazası/meslek hastalığını 10 gün içinde SGK\'ya bildirmemesi.'],
        ['baslik' => 'Tehlikeli / Çok Tehlikeli Sınıfta Sağlık Raporu Olmadan Çalıştırma', 'madde' => '6331 m.26/1-f (m.15/2)', 'kategori' => 'Sağlık Gözetimi', 'aciklama' => 'Tehlikeli ve çok tehlikeli sınıftaki işlerde çalışacakların, yapacağı işe uygun olduğunu belirten sağlık raporu olmadan işe başlatılması.'],
        ['baslik' => 'Çalışanların Bilgilendirilmesi Yükümlülüğü İhlali', 'madde' => '6331 m.26/1-g (m.16)', 'kategori' => 'Eğitim & Bilgilendirme', 'aciklama' => 'Çalışanların sağlık ve güvenlik riskleri, koruyucu/önleyici tedbirler, yasal haklar ve acil durum görevlileri hakkında bilgilendirilmemesi.'],
        ['baslik' => 'Mesleki Eğitim Belgesi Olmadan Çalıştırma (Tehlikeli/Çok Tehlikeli)', 'madde' => '6331 m.26/1-ğ (m.17/3)', 'kategori' => 'Eğitim & Bilgilendirme', 'aciklama' => 'Mesleki eğitim alma zorunluluğu bulunan tehlikeli ve çok tehlikeli işlerde, yapacağı işle ilgili mesleki eğitimi belgeleyemeyen kişiyi çalıştırma.'],
        ['baslik' => 'İş Kazası Sonrası İşe Dönüş / Yenileme Eğitimi Vermeme', 'madde' => '6331 m.26/1-ğ (m.17/4-5)', 'kategori' => 'Eğitim & Bilgilendirme', 'aciklama' => 'İş kazası veya meslek hastalığı sonrası işe başlamadan önce ilave eğitim veya 6 aydan uzun ara sonrası bilgi yenileme eğitimi vermeme.'],
        ['baslik' => 'Çalışanların Görüşlerinin Alınmaması ve Katılımının Sağlanmaması', 'madde' => '6331 m.26/1-h (m.18)', 'kategori' => 'İSG Organizasyonu', 'aciklama' => 'Yeni teknoloji, ekipman seçimi ve İSG konularında çalışanların/temsilcilerin görüşünün alınmaması ve katılımın engellenmesi.'],
        ['baslik' => 'Çalışan Temsilcisinin Haklarını Kısıtlama / İmkan Sağlamama', 'madde' => '6331 m.26/1-ı (m.20/3-4)', 'kategori' => 'İSG Organizasyonu', 'aciklama' => 'Çalışan temsilcisinin görevini yürütmesi için gerekli imkanları sağlamama veya görevinden dolayı haklarını kısıtlama.'],
        ['baslik' => 'İSG Kurulu Kararlarını Uygulamama', 'madde' => '6331 m.26/1-i (m.22/1)', 'kategori' => 'İSG Organizasyonu', 'aciklama' => 'İSG mevzuatına uygun olarak alınan İSG Kurulu kararlarının işveren tarafından uygulanmaması.'],
        ['baslik' => 'Aynı Çalışma Alanında Birden Fazla İşveren Koordinasyon İhlali', 'madde' => '6331 m.26/1-j (m.23/2)', 'kategori' => 'Alt İşveren & Koordinasyon', 'aciklama' => 'Aynı çalışma alanını paylaşan birden fazla işverenin İSG önlemleri ve mesleki riskler konusunda iş birliği ve koordinasyon sağlamaması.'],
        ['baslik' => 'Teftiş ve İncelemeyi Engelleme', 'madde' => '6331 m.26/1-k (m.24/2)', 'kategori' => 'Teftiş & Yaptırım', 'aciklama' => 'İş müfettişlerinin ölçüm, inceleme, araştırma, numune alma ve teftiş görevlerini yerine getirmesini engelleme.'],
        ['baslik' => 'İşin Durdurulması Süresince Çalışanlara Ücret Ödememe', 'madde' => '6331 m.26/1-l (m.25/6)', 'kategori' => 'İşin Durdurulması', 'aciklama' => 'İşin durdurulması sebebiyle işsiz kalan çalışanlara ücretlerini ödememe veya uygun başka iş vermeme (çalışan başına / her ay).'],
        ['baslik' => 'Büyük Endüstriyel Kaza Önleme Politikası (BKÖP) / Güvenlik Raporu Eksikliği', 'madde' => '6331 m.26/1-m (m.29)', 'kategori' => 'Büyük Endüstriyel Kaza', 'aciklama' => 'Büyük endüstriyel kaza oluşabilecek işyerlerinde BKÖP veya Güvenlik Raporu hazırlamadan işletmeye açma / faaliyete devam etme.'],
        ['baslik' => 'İş Ekipmanlarının Periyodik Kontrolünü Yaptırmama', 'madde' => '6331 m.26/1-n (m.30 — İş Ekipmanları Yön.)', 'kategori' => 'Yönetmelik İhlalleri', 'aciklama' => 'Basınçlı kaplar, kaldırma-iletme araçları, elektrik tesisatı, topraklama, tezgah vb. ekipmanların periyodik kontrollerini yaptırmama.'],
        ['baslik' => 'Kişisel Koruyucu Donanım (KKD) Sağlamama / CE Standart İhlali', 'madde' => '6331 m.26/1-n (m.30 — KKD Yön.)', 'kategori' => 'Yönetmelik İhlalleri', 'aciklama' => 'İşe ve standartlara (CE/EN) uygun KKD temin etmeme, ücretsiz vermeme, zimmetlememe veya kullanımını denetlememe.'],
        ['baslik' => 'Yapı İşleri Sağlık ve Güvenlik Planı (SGP) / Bildirim (Ek-3) Eksikliği', 'madde' => '6331 m.26/1-n (m.30 — Yapı İşleri Yön.)', 'kategori' => 'Yönetmelik İhlalleri', 'aciklama' => 'Yapı işlerinde SGP hazırlamama, sağlık ve güvenlik koordinatörü atamama, yüksekte toplu koruma (korkuluk/ağ) almama.'],
        ['baslik' => 'Patlamadan Korunma Dokümanı (PKD) Hazırlamama', 'madde' => '6331 m.26/1-n (m.30 — Patlayıcı Ortamlar Yön.)', 'kategori' => 'Yönetmelik İhlalleri', 'aciklama' => 'Yanıcı/parlayıcı gaz, buhar, sis veya tozların patlayıcı ortam oluşturabileceği işyerlerinde PKD hazırlamama ve ATEX önlemi almama.'],
        ['baslik' => 'Kimyasal Maddeler & SDS / Maruziyet Sınır Değer İhlali', 'madde' => '6331 m.26/1-n (m.30 — Kimyasal Maddeler Yön.)', 'kategori' => 'Yönetmelik İhlalleri', 'aciklama' => 'Güvenlik Bilgi Formlarını (SDS/GBF) bulundurmama, kimyasal depolama ve havalandırma önlemlerini almama.'],
        ['baslik' => 'Sağlık ve Güvenlik İşaretleri / Yangın Önlemleri Eksikliği', 'madde' => '6331 m.26/1-n (m.30 — İşaretler & Yangın Yön.)', 'kategori' => 'Yönetmelik İhlalleri', 'aciklama' => 'Gerekli uyarı/yasak/emredici güvenlik levhalarını asmamak, acil çıkış yollarını kapalı tutmak veya yangın söndürme sistemini eksik bırakmak.'],
        ['baslik' => 'Gebe / Emziren veya Çocuk / Genç Çalışan Koruma Hükümleri İhlali', 'madde' => '6331 m.26/1-n (m.30 — Özel Politika Yön.)', 'kategori' => 'Yönetmelik İhlalleri', 'aciklama' => 'Gebe/emziren kadın çalışanlar ile çocuk ve genç işçilerin çalışma şartları, gece çalışması ve yasak işler hükümlerine aykırılık.'],
        ['baslik' => 'Maden İşyerlerinde Sağlık ve Güvenlik Dokümanı (SGD) / Hayat Hattı / Sığınma Odası İhlali', 'madde' => '6331 m.26/1-n,o (m.30 — Maden Yön.)', 'kategori' => 'Maden & Özel Sektör', 'aciklama' => 'Maden işyerlerinde SGD hazırlamama, yeraltı takip sistemi, oksijenli ferdi kurtarıcı, hayat hattı veya sığınma odası bulundurmama.'],
        ['baslik' => 'Diğer', 'madde' => '6331 m.26 (Diğer)', 'kategori' => 'Diğer', 'aciklama' => 'Yukarıdaki kategorilere girmeyen, resmi tebligatta belirtilen diğer 6331 s.K. veya ilgili yönetmelik ihlali.'],
    ],
];
