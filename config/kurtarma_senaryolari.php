<?php

/**
 * MEHSE — İSG Kurtarma Planı Modülü Kataloğu (kurtarma-plani).
 *
 * 8 kritik kurtarma senaryosu, 10 dinamik kurtarma ekibi rolü ve 6 kategoride
 * 28 kurtarma ekipmanı. Dayanak: 6331 s.K. m.11-12, İşyerlerinde Acil Durumlar
 * Hakkında Yönetmelik, Yapı İşlerinde İSG Yönetmeliği.
 */
return [
    'ekipman_kategorileri' => [
        'dusus_kurtarma' => 'Düşüş / Kurtarma',
        'kapali_alan' => 'Kapalı Alan',
        'kazi_yapisal' => 'Kazı / Yapısal',
        'elektrik_loto' => 'Elektrik / LOTO',
        'yangin_kimyasal' => 'Yangın / Kimyasal',
        'medikal_iletisim' => 'Medikal / İletişim',
    ],

    /** 10 Dinamik Ekip Rolü */
    'roller' => [
        'kurtarma_lideri' => [
            'ad' => 'Kurtarma Lideri',
            'aciklama' => 'Olay yerinde kurtarma operasyonunu komuta eder, güvenli giriş/müdahale kararını verir.',
            'onerilen_yetkinlik' => 'Acil Durum / Kurtarma Liderliği',
            'calisan_etiket' => 'kurtarma',
        ],
        'kurtarici' => [
            'ad' => 'Kurtarıcı',
            'aciklama' => 'Eğitimli ve donanımlı olarak kazazedeye ulaşır, tahliye veya indirme işlemini gerçekleştirir.',
            'onerilen_yetkinlik' => 'Yüksekte / Kapalı Alan Kurtarma',
            'calisan_etiket' => 'kurtarma',
        ],
        'yer_destegi' => [
            'ad' => 'Yer Desteği',
            'aciklama' => 'Çevre güvenliğini sağlar, ekipman ve halat desteğini yönetir, iniş alanını boşaltır.',
            'onerilen_yetkinlik' => 'Acil Durum Destek Elemanı',
            'calisan_etiket' => 'koruma',
        ],
        'gozcu' => [
            'ad' => 'Gözcü / Kapalı Alan Refakatçisi',
            'aciklama' => 'Giriş noktasında kesintisiz bekler, içerideki personel ile sürekli iletişim kurar; asla tek başına içeri girmez.',
            'onerilen_yetkinlik' => 'Kapalı Alan Gözcü Eğitimi',
            'calisan_etiket' => 'kurtarma',
        ],
        'giris_sorumlusu' => [
            'ad' => 'Giriş Sorumlusu',
            'aciklama' => 'Çalışma izni, atmosfer ölçümü ve ekipman uygunluğunu onaylamadan girişe izin vermez.',
            'onerilen_yetkinlik' => 'İş İzni / Giriş Sorumlusu',
            'calisan_etiket' => 'kurtarma',
        ],
        'yetkili_elektrikci' => [
            'ad' => 'Yetkili Elektrikçi',
            'aciklama' => 'Enerji kesme, gerilim yokluğu doğrulama ve izole kurtarma işlemlerini yürütür.',
            'onerilen_yetkinlik' => 'EKAT / Yetkili Elektrikçi',
            'calisan_etiket' => 'elektrik',
        ],
        'ilkyardimci' => [
            'ad' => 'Sertifikalı İlkyardımcı',
            'aciklama' => 'Kazazede güvenli alana alındığında ABC/CPR, OED ve travma ilk yardımını uygular.',
            'onerilen_yetkinlik' => 'Sağlık Bakanlığı Sertifikalı İlkyardımcı',
            'calisan_etiket' => 'ilkyardimci',
        ],
        'loto_sorumlusu' => [
            'ad' => 'Enerji İzolasyon / LOTO Sorumlusu',
            'aciklama' => 'Elektrik, hidrolik, pnömatik ve mekanik tüm enerji kaynaklarını kilitleyip etiketler.',
            'onerilen_yetkinlik' => 'EKED / LOTO Uygulama Yetkisi',
            'calisan_etiket' => 'elektrik',
        ],
        'gaz_olcum_sorumlusu' => [
            'ad' => 'Gaz Ölçüm Sorumlusu',
            'aciklama' => 'Kalibreli 4 gaz dedektörüyle O₂, LEL, CO ve H₂S ölçümlerini yapar ve kaydeder.',
            'onerilen_yetkinlik' => 'Gaz Ölçüm Cihazı Kullanım Yetkisi',
            'calisan_etiket' => 'kurtarma',
        ],
        'haberlesme_sorumlusu' => [
            'ad' => 'Acil Haberleşme / 112 Yönlendirme',
            'aciklama' => '112 / İtfaiye / AFAD ihbarını yapar, tesis kapısında ambulans ve itfaiyeyi karşılayıp olay yerine yönlendirir.',
            'onerilen_yetkinlik' => 'Acil Haberleşme Görevlisi',
            'calisan_etiket' => 'koruma',
        ],
    ],

    /** 28 Kurtarma Ekipmanı Kütüphanesi (6 kategori) */
    'ekipmanlar' => [
        // Düşüş / Kurtarma (7)
        'aski_travmasi_kayisi' => ['ad' => 'Askı travması basamak kayışı', 'kategori' => 'dusus_kurtarma'],
        'kurtarma_tripodu_vinc' => ['ad' => 'Kurtarma tripodu ve vinç sistemi', 'kategori' => 'dusus_kurtarma'],
        'desender_inis_cihazi' => ['ad' => 'Desender / kontrollü iniş cihazı', 'kategori' => 'dusus_kurtarma'],
        'kurtarma_sedyesi' => ['ad' => 'Kurtarma sedyesi (Sked / sepet)', 'kategori' => 'dusus_kurtarma'],
        'cift_kollu_statik_halat' => ['ad' => 'Çift kollu statik kurtarma halatı', 'kategori' => 'dusus_kurtarma'],
        'ankraj_sapani_karabina' => ['ad' => 'Ankraj sapanı ve kilitli karabinalar', 'kategori' => 'dusus_kurtarma'],
        'kenar_koruyucu_kilif' => ['ad' => 'Kenar koruyucu / halat kılıfı', 'kategori' => 'dusus_kurtarma'],

        // Kapalı Alan (5)
        'scba_solunum_cihazi' => ['ad' => 'SCBA (Bağımsız Solunum Cihazı)', 'kategori' => 'kapali_alan'],
        'yedek_hava_tupu' => ['ad' => 'Yedek basınçlı hava tüpü', 'kategori' => 'kapali_alan'],
        'dort_gaz_dedektoru' => ['ad' => '4 gaz dedektörü (O₂, LEL, CO, H₂S)', 'kategori' => 'kapali_alan'],
        'exproof_fener' => ['ad' => 'Ex-proof el feneri / kafa lambası', 'kategori' => 'kapali_alan'],
        'havalandirma_fani_kanal' => ['ad' => 'Mekanik havalandırma fanı & kanal', 'kategori' => 'kapali_alan'],

        // Kazı / Yapısal (3)
        'iksa_hidrolik_destek' => ['ad' => 'İksa / hidrolik destek sistemi', 'kategori' => 'kazi_yapisal'],
        'cokme_uyari_bariyeri' => ['ad' => 'Çökme güvenliği uyarı bariyeri', 'kategori' => 'kazi_yapisal'],
        'kurek_el_aleti_seti' => ['ad' => 'Kürek / el aleti kurtarma seti', 'kategori' => 'kazi_yapisal'],

        // Elektrik / LOTO (4)
        'loto_kilit_etiket_seti' => ['ad' => 'LOTO kilit ve etiket seti', 'kategori' => 'elektrik_loto'],
        'izole_kurtarma_istakasi' => ['ad' => 'İzole kurtarma ıstakası', 'kategori' => 'elektrik_loto'],
        'izole_eldiven_cizme' => ['ad' => 'İzole eldiven ve çizme', 'kategori' => 'elektrik_loto'],
        'gerilim_dedektoru' => ['ad' => 'Gerilim dedektörü (kalibre cihaz)', 'kategori' => 'elektrik_loto'],

        // Yangın / Kimyasal (4)
        'goz_vucut_dusu' => ['ad' => 'Göz ve vücut duşu (çalışır durumda)', 'kategori' => 'yangin_kimyasal'],
        'kimyasal_dokuntu_kiti' => ['ad' => 'Kimyasal döküntü müdahale kiti', 'kategori' => 'yangin_kimyasal'],
        'yangin_sondurme_tupu' => ['ad' => 'Uygun söndürme tüpü (ABC / CO₂)', 'kategori' => 'yangin_kimyasal'],
        'kimyasal_isi_eldiven_elbise' => ['ad' => 'Isıya/kimyasala dayanıklı eldiven ve elbise', 'kategori' => 'yangin_kimyasal'],

        // Medikal / İletişim (5)
        'oed_aed_cihazi' => ['ad' => 'OED / AED (Otomatik Eksternal Defibrilatör)', 'kategori' => 'medikal_iletisim'],
        'ilkyardim_cantasi' => ['ad' => 'İlkyardım çantası (tam donanımlı)', 'kategori' => 'medikal_iletisim'],
        'termal_battaniye' => ['ad' => 'Termal battaniye', 'kategori' => 'medikal_iletisim'],
        'iki_yonlu_telsiz' => ['ad' => 'İki yönlü telsiz (yedek bataryalı)', 'kategori' => 'medikal_iletisim'],
        'acil_duduk_megafon' => ['ad' => 'Acil durum düdüğü / megafon', 'kategori' => 'medikal_iletisim'],
    ],

    /** 8 Kritik Kurtarma Senaryosu */
    'senaryolar' => [
        'yuksekte_askida_kalma' => [
            'ad' => 'Yüksekte Askıda Kalma',
            'kisa_ad' => 'Yüksekte Askıda Kalma (15 dk)',
            'hedef_dakika' => 15,
            'risk_seviyesi' => 'kritik',
            'fizyolojik_esik' => 'Askı travması (orthostatic intolerance) riski ~15 dakika; hareketsiz askıda kalan kazazedede bacaklarda kan göllenmesi nedeniyle bilinç kaybı ve kalp durması gelişebilir.',
            'zorunlu_roller' => ['kurtarma_lideri', 'kurtarici', 'yer_destegi', 'ilkyardimci', 'haberlesme_sorumlusu'],
            'zorunlu_ekipmanlar' => [
                'aski_travmasi_kayisi',
                'desender_inis_cihazi',
                'cift_kollu_statik_halat',
                'ankraj_sapani_karabina',
                'kenar_koruyucu_kilif',
                'kurtarma_sedyesi',
                'ilkyardim_cantasi',
                'iki_yonlu_telsiz',
            ],
            'adimlar' => [
                '1. Çevreyi emniyete al, 112 ve Kurtarma Liderine haber ver, düşme altındaki bölgeyi boşalt.',
                '2. Kazazede ile sözlü temas kur; bilinci açıksa askı travması basamak kayışını açıp bacaklarını hareket ettirmesini sağla.',
                '3. Bağımsız sertifikalı ankraj noktasından desender / kurtarma sistemini kur (kenar koruyucu kullan).',
                '4. Kazazedeyi kontrollü biçimde zemine veya güvenli platforma indir (hedef ≤ 15 dakika).',
                '5. Zemine alınan kazazedeyi ASLA düz yatırma; yarı oturur (W) pozisyonda tutarak 112 ekibine teslim et.',
            ],
            'yapilmayacaklar' => [
                'İtfaiyeyi bekleriz bir plan değildir; 15 dakikadan önce kendi ekibinizle kurtarma başlatılmalıdır.',
                'Emniyet kemeri bıçakla kesilmez.',
                'Bilinci kapalı veya uzun süre askıda kalmış kazazede düz yatırılmaz; yarı oturur pozisyonda tutulur.',
            ],
            'mevzuat' => '6331 s.K. m.11-12 · Yapı İşlerinde İSG Yönetmeliği · İşyerlerinde Acil Durumlar Hakkında Yönetmelik',
        ],

        'kapali_alan' => [
            'ad' => 'Kapalı Alanda Mahsur Kalma',
            'kisa_ad' => 'Kapalı Alan Kurtarma (10 dk)',
            'hedef_dakika' => 10,
            'risk_seviyesi' => 'kritik',
            'fizyolojik_esik' => 'Dışarıdan müdahale esastır; oksijen <%19,5 veya H₂S/CO zehirlenmesi saniyeler içinde bilinç kaybı ve ikincil kurtarıcı ölümlerine yol açar.',
            'zorunlu_roller' => ['kurtarma_lideri', 'giris_sorumlusu', 'gozcu', 'gaz_olcum_sorumlusu', 'kurtarici', 'ilkyardimci', 'haberlesme_sorumlusu'],
            'zorunlu_ekipmanlar' => [
                'kurtarma_tripodu_vinc',
                'scba_solunum_cihazi',
                'yedek_hava_tupu',
                'dort_gaz_dedektoru',
                'exproof_fener',
                'havalandirma_fani_kanal',
                'kurtarma_sedyesi',
                'oed_aed_cihazi',
                'ilkyardim_cantasi',
                'iki_yonlu_telsiz',
            ],
            'adimlar' => [
                '1. Gözcü derhal alarm verir, 112 ve Kurtarma Liderini çağırır; giriş ağzından ayrılmaz ve içeri girmez.',
                '2. Öncelikle dışarıdan tripod & vinç sistemiyle emniyet halatına bağlı kazazedeyi çekerek tahliye et.',
                '3. Giriş zorunluysa kalibreli 4 gaz dedektörüyle O₂ / LEL / CO / H₂S ölç, cebri havalandırmayı tam kapasite çalıştır.',
                '4. Yalnız SCBA ve yaşam halatı takılı kurtarıcı kontrollü giriş yapar; dışarıda yedek kurtarıcı hazır bekler.',
                '5. Temiz havaya çıkarılan kazazedeye ABC/CPR ve gerekirse OED uygula.',
            ],
            'yapilmayacaklar' => [
                'Gözcü (refakatçi) tek başına içeri giremez.',
                '4 gaz ölçümü ve SCBA olmadan giriş yapılamaz.',
                'Filtreli toz/gaz maskesi oksijen yetersizliğinde (O₂ < %19,5) asla kullanılmaz.',
            ],
            'mevzuat' => '6331 s.K. m.11-12 · İşyerlerinde Acil Durumlar Yön. · Kapalı Alanlarda Güvenli Çalışma İlkeleri',
        ],

        'kazi_gocugu' => [
            'ad' => 'Kazı Göçüğü',
            'kisa_ad' => 'Kazı Göçüğü (10 dk)',
            'hedef_dakika' => 10,
            'risk_seviyesi' => 'kritik',
            'fizyolojik_esik' => 'İkincil göçük, göğüs basısına bağlı asfiksiasyon ve ezilme (crush) sendromu riski.',
            'zorunlu_roller' => ['kurtarma_lideri', 'kurtarici', 'yer_destegi', 'ilkyardimci', 'haberlesme_sorumlusu'],
            'zorunlu_ekipmanlar' => [
                'iksa_hidrolik_destek',
                'cokme_uyari_bariyeri',
                'kurek_el_aleti_seti',
                'kurtarma_sedyesi',
                'ilkyardim_cantasi',
                'termal_battaniye',
                'iki_yonlu_telsiz',
                'acil_duduk_megafon',
            ],
            'adimlar' => [
                '1. Kazı kenarındaki tüm iş makinelerini, titreşim kaynaklarını ve gereksiz personeli en az 5 m geri çek.',
                '2. 112 ve İtfaiye/AFAD kurtarma ekiplerine göçük derinliği ve gömülme derecesini bildir.',
                '3. Çukur çevresine çökme güvenlik bariyeri ve iksa/hidrolik destek kurmadan içeri personel indirme.',
                '4. İksa güvenliği sağlandıktan sonra kazazedenin baş ve göğüs bölgesini yalnızca el aletleriyle aç.',
                '5. Ezilme (crush) sendromu riski nedeniyle 112 ekibi gelene kadar kazazedeyi sıcak tut ve yaşamsal bulguları izle.',
            ],
            'yapilmayacaklar' => [
                'İksa/destekleme olmadan kazı çukuruna girilemez.',
                'İş makinesi ile kazazede çevresinde kazı yapılmaz.',
                'Kazı kenarına hafriyat, malzeme veya araç yaklaştırılmaz.',
            ],
            'mevzuat' => 'Yapı İşlerinde İSG Yönetmeliği EK-4 · 6331 s.K. m.11-12',
        ],

        'makineye_sikisma' => [
            'ad' => 'Makineye Sıkışma',
            'kisa_ad' => 'Makineye Sıkışma (5 dk)',
            'hedef_dakika' => 5,
            'risk_seviyesi' => 'kritik',
            'fizyolojik_esik' => 'Hızlı enerji izolasyonu, uzuv dolaşım kaybı ve şiddetli kanama kontrolü ilk 5 dakikada hayat kurtarır.',
            'zorunlu_roller' => ['kurtarma_lideri', 'loto_sorumlusu', 'kurtarici', 'ilkyardimci', 'haberlesme_sorumlusu'],
            'zorunlu_ekipmanlar' => [
                'loto_kilit_etiket_seti',
                'izole_eldiven_cizme',
                'kurtarma_sedyesi',
                'ilkyardim_cantasi',
                'termal_battaniye',
                'iki_yonlu_telsiz',
            ],
            'adimlar' => [
                '1. Acil durdurma (E-Stop) butonuna bas, ana şalteri kes ve LOTO kilidi/etiketi tak.',
                '2. Pnömatik, hidrolik ve yaylı artık enerjileri kontrollü biçimde boşalt, hareketli parçaları takozla sabitle.',
                '3. 112 ve Kurtarma Liderine haber ver; kanama varsa doğrudan baskı uygula.',
                '4. Makineyi tersine çalıştırmadan mekanik söküm / hidrolik ayırıcı ile sıkışmayı kontrollü aç.',
                '5. Uzuv kopması/ezilmesi varsa kopan parçayı nemli steril gazlı bez ve soğuk zincirle 112 ekibine teslim et.',
            ],
            'yapilmayacaklar' => [
                'Enerji izolasyonu (LOTO) tamamlanmadan uzva müdahale edilmez.',
                'Makine tersine çevrilerek sıkışma açılmaya çalışılmaz.',
                'Artık hidrolik/pnömatik basınç boşaltılmadan koruyucu kapaklar sökülmez.',
            ],
            'mevzuat' => 'İş Ekipmanlarının Kullanımında Sağlık ve Güvenlik Şartları Yön. · 6331 s.K. m.11',
        ],

        'elektrik_carpmasi' => [
            'ad' => 'Elektrik Çarpması',
            'kisa_ad' => 'Elektrik Çarpması (3 dk)',
            'hedef_dakika' => 3,
            'risk_seviyesi' => 'kritik',
            'fizyolojik_esik' => 'Kardiyak arrest (ventriküler fibrilasyon) riski; ilk 3-4 dakikada CPR ve OED (AED) uygulanması hayatta kalma şansını belirler.',
            'zorunlu_roller' => ['kurtarma_lideri', 'yetkili_elektrikci', 'loto_sorumlusu', 'ilkyardimci', 'haberlesme_sorumlusu'],
            'zorunlu_ekipmanlar' => [
                'izole_kurtarma_istakasi',
                'izole_eldiven_cizme',
                'gerilim_dedektoru',
                'loto_kilit_etiket_seti',
                'oed_aed_cihazi',
                'ilkyardim_cantasi',
                'yangin_sondurme_tupu',
                'iki_yonlu_telsiz',
            ],
            'adimlar' => [
                '1. Çıplak elle dokunmadan en yakın ana şalter / kesiciden enerjiyi kes ve LOTO uygula.',
                '2. Kalibre gerilim dedektörüyle enerjisizliği doğrula; kesilemiyorsa izole eldiven/çizme ve izole ıstaka ile kazazedeyi ayır.',
                '3. 112 acil çağrısı yap ve OED (AED) cihazını derhal olay yerine getir.',
                '4. Bilinç ve solunum yoksa hemen 30:2 kalp masajı (CPR) başlat ve OED elektrotlarını bağla.',
                '5. Elektrik giriş-çıkış yanıklarını steril örtüyle kapat, bilinci açılsa dahi mutlaka hastaneye sevk et.',
            ],
            'yapilmayacaklar' => [
                'Enerji kesilmeden veya izole ıstaka olmadan çıplak elle dokunulmaz.',
                'Yüksek gerilimde güvenli yaklaşım mesafesi ihlal edilmez.',
                'Elektrik yangınına su veya köpükle müdahale edilmez (yalnız CO₂ / uygun söndürücü).',
            ],
            'mevzuat' => 'Elektrik Kuvvetli Akım Tesisleri Yön. · Elektrik İç Tesisleri Yön. · 6331 s.K. m.11',
        ],

        'su_sivi_bogulma' => [
            'ad' => 'Su / Sıvı Boğulma',
            'kisa_ad' => 'Su / Sıvı Boğulma (4 dk)',
            'hedef_dakika' => 4,
            'risk_seviyesi' => 'kritik',
            'fizyolojik_esik' => '4 dakika anoksi (beyin oksijensizliği) eşiği; karadan uzatma/atma yöntemi önceliklidir.',
            'zorunlu_roller' => ['kurtarma_lideri', 'kurtarici', 'yer_destegi', 'ilkyardimci', 'haberlesme_sorumlusu'],
            'zorunlu_ekipmanlar' => [
                'cift_kollu_statik_halat',
                'ankraj_sapani_karabina',
                'kurtarma_sedyesi',
                'oed_aed_cihazi',
                'ilkyardim_cantasi',
                'termal_battaniye',
                'acil_duduk_megafon',
            ],
            'adimlar' => [
                '1. Düdük/megafonla alarm ver, 112 ve Kurtarma Liderini çağır.',
                '2. Önce "Uzan — At — Çek" kuralıyla karadan emniyet halatı/kurtarma halkası uzatarak kazazedeyi çek.',
                '3. Suya giriş zorunluysa yalnızca yüzme bilen, emniyet halatına bağlı ve kıyı destekli kurtarıcı girer.',
                '4. Sudaki havuz/kuyu endüstriyel sıvıysa kimyasal bulaşma ve gaz riskini dikkate al.',
                '5. Karaya çıkarılan kazazedede solunum yoksa derhal CPR başlat, ıslak giysileri çıkarıp termal battaniye ile ısıt.',
            ],
            'yapilmayacaklar' => [
                'Yüzme bilmeyen veya emniyet halatı olmayan kişi suya giremez.',
                'Kazazedenin akciğerlerinden su çıkarmaya çalışarak CPR geciktirilmez.',
            ],
            'mevzuat' => '6331 s.K. m.11-12 · İşyerlerinde Acil Durumlar Hakkında Yönetmelik',
        ],

        'yanginda_mahsur_kalma' => [
            'ad' => 'Yangında Mahsur Kalma',
            'kisa_ad' => 'Yangında Mahsur Kalma (5 dk)',
            'hedef_dakika' => 5,
            'risk_seviyesi' => 'kritik',
            'fizyolojik_esik' => 'Duman zehirlenmesi (CO/HCN) ve sıcak hava solunum yanığı dakikalar içinde bilinç kaybına yol açar.',
            'zorunlu_roller' => ['kurtarma_lideri', 'kurtarici', 'yer_destegi', 'ilkyardimci', 'haberlesme_sorumlusu'],
            'zorunlu_ekipmanlar' => [
                'scba_solunum_cihazi',
                'yangin_sondurme_tupu',
                'exproof_fener',
                'kimyasal_isi_eldiven_elbise',
                'kurtarma_sedyesi',
                'ilkyardim_cantasi',
                'termal_battaniye',
                'iki_yonlu_telsiz',
                'acil_duduk_megafon',
            ],
            'adimlar' => [
                '1. Yangın alarmını çalıştır, 112/110 İtfaiye çağrısı yap ve tüm çalışanları toplanma alanına tahliye et.',
                '2. Toplanma alanında yoklama alarak mahsur kalan kişi sayısını ve son görüldüğü konumu netleştir.',
                '3. Yalnız ısıya dayanıklı KKD ve SCBA donanımlı kurtarma ekibi, ikili çalışma kuralıyla güvenli kaçış koridoru açar.',
                '4. Dumanlı bölgede alçaktan ilerle; kapalı kapıları açmadan önce el tersiyle sıcaklık kontrolü yap.',
                '5. Duman soluyan her kazazedeyi açık alana alıp 112 sağlık ekibine teslim et.',
            ],
            'yapilmayacaklar' => [
                'Yangın sırasında asansör kullanılmaz.',
                'Dumanlı alana solunum koruması olmadan girilmez.',
                'Tahliye sonrası kişisel eşya almak için binaya geri dönülmez.',
            ],
            'mevzuat' => 'Binaların Yangından Korunması Hakkında Yönetmelik · İşyerlerinde Acil Durumlar Yön.',
        ],

        'kimyasal_bulasma' => [
            'ad' => 'Kimyasal Bulaşma / İnhalasyon',
            'kisa_ad' => 'Kimyasal Bulaşma (30 sn duş)',
            'hedef_dakika' => 1,
            'risk_seviyesi' => 'kritik',
            'fizyolojik_esik' => 'Korozif/toksik emilim ve göz hasarı; ilk 30 saniyede göz/vücut duşuna başlanmalı, en az 15 dakika kesintisiz yıkanmalıdır.',
            'zorunlu_roller' => ['kurtarma_lideri', 'kurtarici', 'gaz_olcum_sorumlusu', 'ilkyardimci', 'haberlesme_sorumlusu'],
            'zorunlu_ekipmanlar' => [
                'goz_vucut_dusu',
                'kimyasal_dokuntu_kiti',
                'kimyasal_isi_eldiven_elbise',
                'scba_solunum_cihazi',
                'dort_gaz_dedektoru',
                'ilkyardim_cantasi',
                'iki_yonlu_telsiz',
            ],
            'adimlar' => [
                '1. İlgili kimyasalın GBF (SDS) 4. ve 6. bölümlerini kontrol et; kurtarıcılar kimyasal koruyucu KKD giyer.',
                '2. Kazazedeyi maruziyet alanından rüzgâr üstü temiz havaya çıkar, 112 ve Ulusal Zehir Danışma Merkezini (114) ara.',
                '3. 30 saniye içinde acil göz ve vücut duşunu başlat; bulaşmış giysi, ayakkabı ve lensleri su altında çıkar.',
                '4. En az 15 dakika (baz/alkalilerde 30 dk) bol su ile kesintisiz yıka; döküntü kitiyle yayılımı sınırla.',
                '5. Kazazedeyi kimyasalın GBF (SDS) çıktısıyla birlikte 112 sağlık ekibine teslim et.',
            ],
            'yapilmayacaklar' => [
                'Kimyasal GBF (SDS) okunmadan nötralizasyon veya müdahale yapılmaz.',
                'Kirlenmiş giysiler çıkarılmadan duş süresini kısaltmayın.',
                'Kusturma veya bilinçsiz kazazedeye ağızdan sıvı verme işlemi yapılmaz.',
            ],
            'mevzuat' => 'Kimyasal Maddelerle Çalışmalarda İSG Yön. · 6331 s.K. m.11-12',
        ],
    ],

    'varsayilan_dis_yardim' => [
        ['kurum' => '112 Acil Sağlık', 'telefon' => '112', 'mesafe_km' => null, 'tahmini_dk' => null],
        ['kurum' => '110 İtfaiye', 'telefon' => '112 / 110', 'mesafe_km' => null, 'tahmini_dk' => null],
        ['kurum' => 'AFAD', 'telefon' => '112 / 122', 'mesafe_km' => null, 'tahmini_dk' => null],
        ['kurum' => 'En Yakın Hastane / Acil Servis', 'telefon' => null, 'mesafe_km' => null, 'tahmini_dk' => null],
    ],
];
