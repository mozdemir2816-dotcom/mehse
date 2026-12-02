<?php

namespace App\Support;

/**
 * İşyeri Hekimi ve DSP için doğrulanmış ICD-10 İSG/Meslek Hastalığı Tanı Kataloğu
 * ve İSG Revir / Ecza İlaç & Malzeme Referans Kataloğu.
 */
final class TibbiKatalog
{
    /**
     * 90+ İSG, Meslek Hastalıkları, İş Kazası Travmaları ve Sık Revir ICD-10 Tanıları.
     *
     * @return array<int, array{kod: string, ad: string, grup: string}>
     */
    public static function icd10(): array
    {
        return [
            // Meslek Hastalıkları — Solunum & Pnömokonyozlar (J60-J70)
            ['kod' => 'J60', 'ad' => 'Kömür işçisi pnömokonyozu', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'J61', 'ad' => 'Asbest ve diğer mineral liflere bağlı pnömokonyoz (Asbestozis)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'J62.8', 'ad' => 'Silika içeren tozlara bağlı pnömokonyoz (Silikozis)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'J63.0', 'ad' => 'Alüminozis (akciğer)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'J63.4', 'ad' => 'Siderozis (demir tozu pnömokonyozu)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'J63.5', 'ad' => 'Stannozis (kalay tozu pnömokonyozu)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'J64', 'ad' => 'Pnömokonyoz, tanımlanmamış', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'J66.0', 'ad' => 'Bissinozis (pamuk/tekstil tozu hastalığı)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'J67.0', 'ad' => 'Çiftçi akciğeri (hipersensitivite pnömoniti)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'J68.0', 'ad' => 'Kimyasal, gaz, duman ve buharlara bağlı bronşit ve pnömonit', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'J68.1', 'ad' => 'Kimyasal, gaz ve buharlara bağlı akut akciğer ödemi', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'J45.0', 'ad' => 'Alerjik / Mesleki Astım', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'C45.0', 'ad' => 'Plevra mezotelyoması (asbest maruziyeti ilişkili)', 'grup' => 'Meslek Hastalığı'],

            // Meslek Hastalıkları — Fiziksel Etkenler (Gürültü, Titreşim, Ergonomi)
            ['kod' => 'H83.3', 'ad' => 'Gürültünün iç kulak üzerindeki etkileri (Gürültüye Bağlı İşitme Kaybı)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'H90.3', 'ad' => 'Sensorinöral işitme kaybı, bilateral', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'T75.2', 'ad' => 'Titreşimin etkileri (El-Kol / Tüm Vücut Vibrasyon Sendromu)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'G56.0', 'ad' => 'Karpal tünel sendromu (tekrarlayıcı el-bilek hareketi)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'G56.2', 'ad' => 'Ulnar sinir lezyonu (Kübital tünel sendromu)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'M77.0', 'ad' => 'Medial epikondilit (Golfçü dirseği)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'M77.1', 'ad' => 'Lateral epikondilit (Tenisçi dirseği)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'M65.4', 'ad' => 'Radyal stiloid tenosinovit (De Quervain)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'M75.1', 'ad' => 'Rotator kaf sendromu (omuz sıkışma)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'M51.1', 'ad' => 'Lomber disk hernisi (radikülopati ile bel fıtığı)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'M50.1', 'ad' => 'Servikal disk bozukluğu (boyun fıtığı)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'M54.5', 'ad' => 'Bel ağrısı (Lumbago / mekanik bel zorlanması)', 'grup' => 'Kas-İskelet'],
            ['kod' => 'M54.2', 'ad' => 'Servikalji (Boyun ağrısı)', 'grup' => 'Kas-İskelet'],
            ['kod' => 'M70.2', 'ad' => 'Olekranon bursiti (dirsek bası/travma)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'M70.4', 'ad' => 'Prepatellar bursit (diz çökerek çalışma)', 'grup' => 'Meslek Hastalığı'],

            // Meslek Hastalıkları — Cilt & Kimyasal Toksikoloji
            ['kod' => 'L23.5', 'ad' => 'Diğer kimyasal ürünlere bağlı alerjik kontakt dermatit (çimento/epoksi/krom)', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'L24.2', 'ad' => 'Solventlere bağlı irritan kontakt dermatit', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'L24.5', 'ad' => 'Diğer kimyasallara bağlı irritan kontakt dermatit', 'grup' => 'Meslek Hastalığı'],
            ['kod' => 'T52.1', 'ad' => 'Benzenin toksik etkisi', 'grup' => 'Kimyasal & Toksik'],
            ['kod' => 'T52.2', 'ad' => 'Benzen homologlarının (toluen, ksilen) toksik etkisi', 'grup' => 'Kimyasal & Toksik'],
            ['kod' => 'T56.0', 'ad' => 'Kurşun ve bileşiklerinin toksik etkisi', 'grup' => 'Kimyasal & Toksik'],
            ['kod' => 'T56.1', 'ad' => 'Cıva ve bileşiklerinin toksik etkisi', 'grup' => 'Kimyasal & Toksik'],
            ['kod' => 'T56.2', 'ad' => 'Krom ve bileşiklerinin toksik etkisi', 'grup' => 'Kimyasal & Toksik'],
            ['kod' => 'T56.3', 'ad' => 'Kadmiyum ve bileşiklerinin toksik etkisi', 'grup' => 'Kimyasal & Toksik'],
            ['kod' => 'T57.0', 'ad' => 'Arsenik ve bileşiklerinin toksik etkisi', 'grup' => 'Kimyasal & Toksik'],
            ['kod' => 'T58', 'ad' => 'Karbon monoksitin (CO) toksik etkisi', 'grup' => 'Kimyasal & Toksik'],
            ['kod' => 'T59.4', 'ad' => 'Klor gazının toksik etkisi', 'grup' => 'Kimyasal & Toksik'],
            ['kod' => 'T59.6', 'ad' => 'Hidrojen sülfürün (H2S) toksik etkisi', 'grup' => 'Kimyasal & Toksik'],
            ['kod' => 'T59.8', 'ad' => 'Diğer tanımlanmış gaz, duman ve buharların toksik etkisi (kaynak dumanı vb.)', 'grup' => 'Kimyasal & Toksik'],
            ['kod' => 'T60.0', 'ad' => 'Organofosfat ve karbamat insektisitlerin toksik etkisi', 'grup' => 'Kimyasal & Toksik'],
            ['kod' => 'A23.9', 'ad' => 'Bruselloz (hayvancılık / gıda sektörü meslek hastalığı)', 'grup' => 'Biyolojik Etken'],
            ['kod' => 'B18.1', 'ad' => 'Kronik viral hepatit B (sağlık çalışanı maruziyeti)', 'grup' => 'Biyolojik Etken'],
            ['kod' => 'A15.0', 'ad' => 'Akciğer tüberkülozu (sağlık / laboratuvar çalışanı)', 'grup' => 'Biyolojik Etken'],
            ['kod' => 'Z20.9', 'ad' => 'Bulaşıcı hastalığa temas ve maruziyet (kesici-delici alet yaralanması)', 'grup' => 'Biyolojik Etken'],

            // İş Kazası Travmaları & Acil Yaralanmalar (S00-T78)
            ['kod' => 'S00.9', 'ad' => 'Başın yüzeysel yaralanması', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S01.9', 'ad' => 'Başın açık yarası / kesisi', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S06.0', 'ad' => 'Beyin sarsıntısı (konküzyon)', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S13.4', 'ad' => 'Servikal omurga burkulma ve gerilmesi', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S20.2', 'ad' => 'Toraks (göğüs duvarı) kontüzyonu', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S42.0', 'ad' => 'Klavikula kırığı', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S52.5', 'ad' => 'Radius alt uç kırığı', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S60.0', 'ad' => 'Parmak(lar)ın tırnak hasarı olmayan kontüzyonu (ezilme)', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S61.0', 'ad' => 'Parmak(lar)ın açık yarası / kesisi', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S61.9', 'ad' => 'El bileği ve elin açık yarası', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S62.6', 'ad' => 'Diğer parmak kırığı', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S67.0', 'ad' => 'Başparmak ve diğer parmakların ezilme yaralanması', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S68.1', 'ad' => 'Tek parmağın travmatik amputasyonu', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S80.0', 'ad' => 'Diz kontüzyonu', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S93.4', 'ad' => 'Ayak bileği burkulma ve gerilmesi', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'S92.3', 'ad' => 'Metatarsal kemik kırığı (ayak ezilmesi)', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'T15.0', 'ad' => 'Korneada yabancı cisim (çapak / metal talaşı kaçması)', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'T15.1', 'ad' => 'Konjonktiva kesesinde yabancı cisim', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'H16.1', 'ad' => 'Fotokeratit (kaynak arkı göz alması / kaynak göz yanığı)', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'T20.2', 'ad' => 'Baş ve boyun ikinci derece termal yanığı', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'T23.1', 'ad' => 'El bileği ve el birinci derece yanığı', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'T23.2', 'ad' => 'El bileği ve el ikinci derece yanığı', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'T23.5', 'ad' => 'El bileği ve el kimyasal korozyonu', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'T26.6', 'ad' => 'Kornea ve konjonktiva kesesinin kimyasal korozyonu', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'T67.0', 'ad' => 'Sıcak çarpması ve güneş çarpması', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'T75.4', 'ad' => 'Elektrik akımının etkileri (Elektrik çarpması)', 'grup' => 'İş Kazası Travma'],
            ['kod' => 'T78.2', 'ad' => 'Anafilaktik şok', 'grup' => 'Acil Klinik'],

            // Sık İşyeri Revir / Poliklinik Tanıları
            ['kod' => 'I10', 'ad' => 'Esansiyel (primer) hipertansiyon', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'I95.9', 'ad' => 'Hipotansiyon', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'E11.9', 'ad' => 'Tip 2 diabetes mellitus (komplikasyonsuz)', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'E16.2', 'ad' => 'Hipoglisemi', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'J00', 'ad' => 'Akut nazofarenjit (soğuk algınlığı)', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'J02.9', 'ad' => 'Akut farenjit', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'J03.9', 'ad' => 'Akut tonsillit', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'J06.9', 'ad' => 'Akut üst solunum yolu enfeksiyonu (ÜSYE)', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'J20.9', 'ad' => 'Akut bronşit', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'K21.9', 'ad' => 'Gastroözofageal reflü hastalığı', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'K29.7', 'ad' => 'Gastrit / dispepsi', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'A09', 'ad' => 'Enfeksiyöz gastroenterit ve kolit (akut ishal)', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'R51', 'ad' => 'Baş ağrısı', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'G43.9', 'ad' => 'Migren', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'R42', 'ad' => 'Baş dönmesi ve sersemlik (vertigo)', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'R07.4', 'ad' => 'Göğüs ağrısı (acil kardiyak değerlendirme sevk)', 'grup' => 'Acil Klinik'],
            ['kod' => 'R55', 'ad' => 'Senkop ve kollaps (bayılma)', 'grup' => 'Acil Klinik'],
            ['kod' => 'H10.9', 'ad' => 'Konjonktivit', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'L50.9', 'ad' => 'Ürtiker (alerjik döküntü)', 'grup' => 'Revir / Poliklinik'],
            ['kod' => 'Z02.1', 'ad' => 'İşe giriş / periyodik sağlık muayenesi', 'grup' => 'Muayene'],
            ['kod' => 'Z57.0', 'ad' => 'Mesleki gürültü maruziyeti', 'grup' => 'Maruziyet'],
            ['kod' => 'Z57.2', 'ad' => 'Mesleki toz maruziyeti', 'grup' => 'Maruziyet'],
            ['kod' => 'Z57.5', 'ad' => 'Diğer toksik ajanlara mesleki maruziyet', 'grup' => 'Maruziyet'],
        ];
    }

    /**
     * @return array<int, array{kod: string, ad: string, grup: string}>
     */
    public static function icd10Ara(string $sorgu = '', ?string $grup = null, int $limit = 15): array
    {
        $q = mb_strtolower(trim($sorgu), 'UTF-8');
        $liste = static::icd10();

        if ($grup !== null && $grup !== '') {
            $liste = array_filter($liste, fn (array $r) => $r['grup'] === $grup);
        }

        if ($q !== '') {
            $liste = array_filter($liste, function (array $r) use ($q): bool {
                $hedef = mb_strtolower($r['kod'].' '.$r['ad'].' '.$r['grup'], 'UTF-8');

                return str_contains($hedef, $q);
            });
        }

        return array_slice(array_values($liste), 0, $limit);
    }

    /**
     * 55+ İSG Revir, Acil Müdahale & İşyeri Hekimi Sık Kullanılan İlaç ve Ecza Kataloğu.
     *
     * @return array<int, array{ad: string, etken: string, kategori: string, ecza_kategori: string, birim: string, kullanim: string}>
     */
    public static function ilaclar(): array
    {
        return [
            // Pansuman & Antiseptikler
            ['ad' => 'Povidon İyot %10 Solüsyon (Batikon)', 'etken' => 'Povidon İyot', 'kategori' => 'Antiseptik', 'ecza_kategori' => 'antiseptik', 'birim' => 'Şişe', 'kullanim' => 'Yara çevresi ve cilt antisepsisi'],
            ['ad' => 'Klorheksidin Glukonat Solüsyon', 'etken' => 'Klorheksidin', 'kategori' => 'Antiseptik', 'ecza_kategori' => 'antiseptik', 'birim' => 'Şişe', 'kullanim' => 'İyot alerjisinde cilt/yara antisepsisi'],
            ['ad' => 'İzotonik Sodyum Klorür %0,9 (Yıkama / SF 500 ml)', 'etken' => 'NaCl %0,9', 'kategori' => 'Solüsyon & Yıkama', 'ecza_kategori' => 'antiseptik', 'birim' => 'Adet', 'kullanim' => 'Yara ve göz yıkama, IV sıvı'],
            ['ad' => 'Steril Göz Yıkama Solüsyonu (500 ml)', 'etken' => 'Steril İzotonik / Tamponlu Sol.', 'kategori' => 'Göz Acil', 'ecza_kategori' => 'antiseptik', 'birim' => 'Şişe', 'kullanim' => 'Kimyasal sıçrama / toz-çapak ilk yıkama'],
            ['ad' => 'Steril Gazlı Bez (7,5x7,5 cm — 5\'li)', 'etken' => 'Pamuk Gaz Kompres', 'kategori' => 'Pansuman', 'ecza_kategori' => 'pansuman', 'birim' => 'Paket', 'kullanim' => 'Kanama durdurma ve steril pansuman'],
            ['ad' => 'Elastik Bandaj (8 cm / 10 cm)', 'etken' => 'Elastik Sargı', 'kategori' => 'Pansuman', 'ecza_kategori' => 'pansuman', 'birim' => 'Adet', 'kullanim' => 'Burkulma, incinme ve kompresyon'],
            ['ad' => 'Hipoalerjenik Flaster / İpek Flaster', 'etken' => 'Tıbbi Flaster', 'kategori' => 'Pansuman', 'ecza_kategori' => 'pansuman', 'birim' => 'Rulo', 'kullanim' => 'Pansuman sabitleme'],
            ['ad' => 'Üçgen Sargı Bezi', 'etken' => 'Pamuk Bez', 'kategori' => 'Pansuman', 'ecza_kategori' => 'pansuman', 'birim' => 'Adet', 'kullanim' => 'Kol askısı ve kırık sabitleme'],
            ['ad' => 'Steril Yanık Örtüsü / Hidrojel Yanık Pansumanı', 'etken' => 'Su Bazlı Hidrojel', 'kategori' => 'Yanık Acil', 'ecza_kategori' => 'pansuman', 'birim' => 'Adet', 'kullanim' => 'Termal yanıklarda soğutma ve steril kapama'],
            ['ad' => 'Bactigras / Paraffin Tül Gaz', 'etken' => 'Klorheksidinli Tül', 'kategori' => 'Yanık & Yara', 'ecza_kategori' => 'pansuman', 'birim' => 'Adet', 'kullanim' => 'Yanık ve sıyrık yapışmaz pansumanı'],
            ['ad' => 'Nitril Muayene Eldiveni (Pudrasız — 100\'lü)', 'etken' => 'Nitril', 'kategori' => 'Koruyucu Sarf', 'ecza_kategori' => 'pansuman', 'birim' => 'Kutu', 'kullanim' => 'Kan ve vücut sıvısı koruması'],
            ['ad' => 'Otomatik Turnike / Kanama Durdurucu Bandaj', 'etken' => 'Medikal Turnike', 'kategori' => 'Acil Travma', 'ecza_kategori' => 'acil', 'birim' => 'Adet', 'kullanim' => 'Şiddetli ekstremite kanaması kontrolü'],
            ['ad' => 'Ayarlanabilir Travma Boyunluğu (Servikal Collar)', 'etken' => 'Medikal Polimer', 'kategori' => 'Acil Travma', 'ecza_kategori' => 'acil', 'birim' => 'Adet', 'kullanim' => 'Düşme/çarpma sonrası boyun stabilizasyonu'],
            ['ad' => 'Alüminyum / Şişme Atel Seti', 'etken' => 'Ortopedik Atel', 'kategori' => 'Acil Travma', 'ecza_kategori' => 'acil', 'birim' => 'Set', 'kullanim' => 'Kırık/çıkık şüphesinde ekstremite tespiti'],
            ['ad' => 'Soğuk Kompres Paketi (Anlık Buz Aküsü)', 'etken' => 'Endotermik Jel', 'kategori' => 'Acil Travma', 'ecza_kategori' => 'acil', 'birim' => 'Adet', 'kullanim' => 'Burkulma, ezilme ve ödem kontrolü'],
            ['ad' => 'Ambu (Balon-Valf-Maske) ve Airway Seti', 'etken' => 'Silikon Resüsitatör', 'kategori' => 'Acil Resüsitasyon', 'ecza_kategori' => 'acil', 'birim' => 'Set', 'kullanim' => 'Solunum durmasında hekim/DSP ventilasyonu'],
            ['ad' => 'Otomatik Eksternal Defibrilatör (OED / AED) Pedi', 'etken' => 'Yetişkin Defibrilasyon Pedi', 'kategori' => 'Acil Resüsitasyon', 'ecza_kategori' => 'acil', 'birim' => 'Çift', 'kullanim' => 'Kardiyak arrest ilk müdahale (SKT takibi)'],
            ['ad' => 'Dijital Tansiyon Aleti & Stetoskop', 'etken' => 'Tıbbi Cihaz', 'kategori' => 'Muayene Cihazı', 'ecza_kategori' => 'cihaz', 'birim' => 'Adet', 'kullanim' => 'Kan basıncı ölçümü ve kalp/akciğer dinleme'],
            ['ad' => 'Parmak Tipi Pulse Oksimetre', 'etken' => 'SpO2 Sensörü', 'kategori' => 'Muayene Cihazı', 'ecza_kategori' => 'cihaz', 'birim' => 'Adet', 'kullanim' => 'Oksijen satürasyonu ve nabız takibi'],
            ['ad' => 'Kan Şekeri Ölçüm Cihazı & Strip (50\'li)', 'etken' => 'Glukometre', 'kategori' => 'Muayene Cihazı', 'ecza_kategori' => 'cihaz', 'birim' => 'Kutu', 'kullanim' => 'Hipoglisemi / hiperglisemi hızlı tespiti'],
            ['ad' => 'Temassız Kızılötesi Ateş Ölçer', 'etken' => 'IR Termometre', 'kategori' => 'Muayene Cihazı', 'ecza_kategori' => 'cihaz', 'birim' => 'Adet', 'kullanim' => 'Vücut ısısı kontrolü'],

            // Hekim Yetkisinde Acil & Poliklinik İlaç Referansı
            ['ad' => 'Parasetamol 500 mg Tablet', 'etken' => 'Parasetamol', 'kategori' => 'Analjezik / Antipiretik', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Hafif-orta ağrı ve ateş (hekim onayıyla)'],
            ['ad' => 'İbuprofen 400 mg Tablet', 'etken' => 'İbuprofen', 'kategori' => 'NSAİİ / Analjezik', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Kas-iskelet ağrısı ve inflamasyon'],
            ['ad' => 'Deksketoprofen 25 mg Tablet / 50 mg Ampul', 'etken' => 'Deksketoprofen', 'kategori' => 'NSAİİ / Analjezik', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Akut kas-iskelet / bel ağrısı (hekim)'],
            ['ad' => 'Diklofenak Sodyum 75 mg Ampul / Jel %1', 'etken' => 'Diklofenak', 'kategori' => 'NSAİİ / Topikal', 'ecza_kategori' => 'ilac', 'birim' => 'Adet', 'kullanim' => 'Lokal burkulma/ezilme ve akut ağrı'],
            ['ad' => 'Tiyokolşikosid 4 mg Kapsül / Merhem', 'etken' => 'Tiyokolşikosid', 'kategori' => 'Kas Gevşetici', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Ağrılı kas spazmları (iş makinesi uyarısı!)'],
            ['ad' => 'Asetilsalisilik Asit 300 mg Tablet (Acil)', 'etken' => 'ASA 300 mg', 'kategori' => 'Acil Kardiyoloji', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Akut koroner sendrom şüphesi (hekim/112)'],
            ['ad' => 'Adrenalin (Epinefrin) 0,5 mg / 1 mg Ampul', 'etken' => 'Epinefrin', 'kategori' => 'Acil Anafilaksi', 'ecza_kategori' => 'acil', 'birim' => 'Ampul', 'kullanim' => 'Anafilaksi ve kardiyak arrest (yalnız hekim)'],
            ['ad' => 'Fenilamin / Klorfeniramin (Avil) Ampul', 'etken' => 'Feniramin Maleat', 'kategori' => 'Antihistaminik', 'ecza_kategori' => 'ilac', 'birim' => 'Ampul', 'kullanim' => 'Akut alerjik reaksiyon / ürtiker (hekim)'],
            ['ad' => 'Setirizin 10 mg / Desloratadin 5 mg Tablet', 'etken' => 'Antihistaminik', 'kategori' => 'Antihistaminik', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Alerjik rinit / ürtiker (sedasyon kontrolü)'],
            ['ad' => 'Metilprednizolon 40 mg Ampul', 'etken' => 'Metilprednizolon', 'kategori' => 'Kortikosteroid (Acil)', 'ecza_kategori' => 'acil', 'birim' => 'Ampul', 'kullanim' => 'Ağır alerji, bronkospazm, anafilaksi (hekim)'],
            ['ad' => 'Salbutamol 100 mcg İnhaler / Nebül', 'etken' => 'Salbutamol', 'kategori' => 'Bronkodilatör', 'ecza_kategori' => 'acil', 'birim' => 'Adet', 'kullanim' => 'Akut astım atağı ve kimyasal bronkospazm'],
            ['ad' => 'Kaptopril 25 mg Tablet (Acil HT)', 'etken' => 'Kaptopril', 'kategori' => 'Antihipertansif', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Hipertansif acil/ivedi durum (yalnız hekim)'],
            ['ad' => 'İsosorbid Dinitrat 5 mg Sublingual', 'etken' => 'Nitrat', 'kategori' => 'Acil Kardiyoloji', 'ecza_kategori' => 'acil', 'birim' => 'Kutu', 'kullanim' => 'Angina pektoris acil müdahale (hekim)'],
            ['ad' => 'Dekstroz %20 / %30 Ampul & Oral Glukoz Jeli', 'etken' => 'Glukoz', 'kategori' => 'Acil Endokrin', 'ecza_kategori' => 'acil', 'birim' => 'Adet', 'kullanim' => 'Hipoglisemi acil müdahale'],
            ['ad' => 'Gümüş Sülfadiazin %1 Krem (Silverdin)', 'etken' => 'Gümüş Sülfadiazin', 'kategori' => 'Yanık Kremi', 'ecza_kategori' => 'ilac', 'birim' => 'Tüp', 'kullanim' => '1. ve 2. derece yanık topikal bakımı'],
            ['ad' => 'Dekspantenol %5 Krem / Köpük', 'etken' => 'Dekspantenol', 'kategori' => 'Cilt / Yanık', 'ecza_kategori' => 'ilac', 'birim' => 'Tüp', 'kullanim' => 'Yüzeysel yanık, sıyrık ve cilt tahrişi'],
            ['ad' => 'Nitrofurazon %0,2 Pomad (Furacin)', 'etken' => 'Nitrofurazon', 'kategori' => 'Topikal Antibakteriyel', 'ecza_kategori' => 'ilac', 'birim' => 'Tüp', 'kullanim' => 'Yüzeysel yara ve yanık enfeksiyon profilaksisi'],
            ['ad' => 'Fusidik Asit %2 Krem / Mupirosin %2', 'etken' => 'Fusidik Asit', 'kategori' => 'Topikal Antibakteriyel', 'ecza_kategori' => 'ilac', 'birim' => 'Tüp', 'kullanim' => 'Lokal cilt enfeksiyonu / küçük kesiler'],
            ['ad' => 'Suni Gözyaşı Steril Tek Doz Flakon', 'etken' => 'Karboksimetilselüloz', 'kategori' => 'Göz Bakımı', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Toz/ekran kuruluğu ve hafif göz irritasyonu'],
            ['ad' => 'Tobramisin / Siprofloksasin Göz Damlası', 'etken' => 'Topikal Antibiyotik', 'kategori' => 'Oftalmoloji', 'ecza_kategori' => 'ilac', 'birim' => 'Şişe', 'kullanim' => 'Çapak sonrası enfeksiyon profilaksisi (hekim)'],
            ['ad' => 'Pantoprazol 40 mg Tablet / Esomeprazol', 'etken' => 'PPI', 'kategori' => 'Gastrointestinal', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Gastrit / reflü / mide yanması'],
            ['ad' => 'Sodyum Aljinat + Bikarbonat Süspansiyon', 'etken' => 'Antasit', 'kategori' => 'Gastrointestinal', 'ecza_kategori' => 'ilac', 'birim' => 'Şişe', 'kullanim' => 'Akut mide ekşimesi ve reflü'],
            ['ad' => 'Metoklopramid 10 mg Tablet / Ampul', 'etken' => 'Metoklopramid', 'kategori' => 'Antiemetik', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Bulantı ve kusma (hekim onayıyla)'],
            ['ad' => 'Hiyosin-N-Butilbromür 10 mg (Buscopan)', 'etken' => 'Hiyosin', 'kategori' => 'Spazmolitik', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Karın ve gastrointestinal spazm'],
            ['ad' => 'Oral Rehidratasyon Tuzu (ORS Şase)', 'etken' => 'Elektrolit Karışımı', 'kategori' => 'Hidrasyon', 'ecza_kategori' => 'ilac', 'birim' => 'Paket', 'kullanim' => 'Sıcak çarpması ve akut ishalde sıvı-elektrolit'],
            ['ad' => 'Amoksisilin + Klavulanik Asit 1000 mg Tablet', 'etken' => 'Amoksisilin-Klavulanat', 'kategori' => 'Antibiyotik (Reçeteli)', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Bakteriyel enfeksiyonlar (yalnız hekim reçetesi)'],
            ['ad' => 'Asetilsistein 600 mg Efervesan Tablet', 'etken' => 'Asetilsistein', 'kategori' => 'Mukolitik', 'ecza_kategori' => 'ilac', 'birim' => 'Kutu', 'kullanim' => 'Yoğun balgamlı solunum yolu enfeksiyonları'],
            ['ad' => 'Klorheksidin + Benzidamin Boğaz Spreyi', 'etken' => 'Benzidamin / Klorheksidin', 'kategori' => 'KBB / Boğaz', 'ecza_kategori' => 'ilac', 'birim' => 'Şişe', 'kullanim' => 'Farenjit ve boğaz ağrısı semptomatik'],
            ['ad' => 'Tetanoz Toksoid Aşısı (Td — Soğuk Zincir)', 'etken' => 'Tetanoz / Difteri', 'kategori' => 'Aşı / Profilaksi', 'ecza_kategori' => 'acil', 'birim' => 'Doz', 'kullanim' => 'Kirli kesi/metal yaralanması profilaksisi'],
            ['ad' => 'Tıbbi Oksijen Tüpü (Manometreli + Maske/Kanül)', 'etken' => 'Medikal O2 %99,5', 'kategori' => 'Acil Solunum', 'ecza_kategori' => 'acil', 'birim' => 'Tüp', 'kullanim' => 'Duman/gaz maruziyeti ve hipoksi acil desteği'],
            ['ad' => 'Aktif Kömür Süspansiyonu (Acil Toksikoloji)', 'etken' => 'Aktif Kömür', 'kategori' => 'Toksikoloji', 'ecza_kategori' => 'acil', 'birim' => 'Şişe', 'kullanim' => 'Oral zehirlenmede 114 UZEM/hekim yönlendirmesiyle'],
            ['ad' => 'Kalsiyum Glukonat %2,5 Jel (HF Asit Antidotu)', 'etken' => 'Kalsiyum Glukonat', 'kategori' => 'Kimyasal Antidot', 'ecza_kategori' => 'acil', 'birim' => 'Tüp', 'kullanim' => 'Hidroflorik asit cilt yanıklarında özel antidot'],
            ['ad' => 'Atropin Sülfat 0,5 mg Ampul', 'etken' => 'Atropin', 'kategori' => 'Acil / Antidot', 'ecza_kategori' => 'acil', 'birim' => 'Ampul', 'kullanim' => 'Bradiaritmi & organofosfat zehirlenmesi (hekim)'],
            ['ad' => 'Tıbbi Atık Kutusu (Kesici-Delici Sarı Kutu)', 'etken' => 'Polipropilen Kutu', 'kategori' => 'Tıbbi Atık', 'ecza_kategori' => 'pansuman', 'birim' => 'Adet', 'kullanim' => 'Enjektör, bistüri ve enfekte atık bertarafı'],
        ];
    }

    /**
     * @return array<int, array{ad: string, etken: string, kategori: string, ecza_kategori: string, birim: string, kullanim: string}>
     */
    public static function ilacAra(string $sorgu = '', ?string $kategori = null, int $limit = 15): array
    {
        $q = mb_strtolower(trim($sorgu), 'UTF-8');
        $liste = static::ilaclar();

        if ($kategori !== null && $kategori !== '') {
            $liste = array_filter($liste, fn (array $r) => $r['ecza_kategori'] === $kategori || $r['kategori'] === $kategori);
        }

        if ($q !== '') {
            $liste = array_filter($liste, function (array $r) use ($q): bool {
                $hedef = mb_strtolower($r['ad'].' '.$r['etken'].' '.$r['kategori'].' '.$r['kullanim'], 'UTF-8');

                return str_contains($hedef, $q);
            });
        }

        return array_slice(array_values($liste), 0, $limit);
    }
}
