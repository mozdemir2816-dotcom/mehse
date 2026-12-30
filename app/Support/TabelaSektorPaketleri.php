<?php

namespace App\Support;

use App\Models\TabelaTasarimi;

/**
 * 6 tek tık İSG sektör levha seti ve RG 11.09.2013/28762 · ISO 3864-4 RAL renk uyum rehberi.
 *
 * Her set firmanın Baskı Listesi'ne tek tıkla eklenebilir, A4 çoklu dizim PDF (1/2/4/8/16)
 * veya A4/A3 vektör ZIP paketi olarak indirilebilir.
 */
class TabelaSektorPaketleri
{
    /**
     * @return array<string, array{ad: string, aciklama: string, ikon: string, levhalar: array<int, array{kod: string, baslik: string, adet: int, tasarim: array<string, mixed>}>}>
     */
    public static function paketler(): array
    {
        return [
            'santiye_girisi' => [
                'ad' => 'Şantiye Girişi Seti',
                'aciklama' => 'Şantiye ana kapısı, KKD zorunluluğu, yüksekte çalışma, vinç ve toplanma alanı',
                'ikon' => '🏗',
                'levhalar' => [
                    self::levha('MEHSE-M014', 'Şantiyede KKD Zorunludur', 'zorunlu', ['cmd_helmet', 'cmd_boots', 'cmd_vest'], 'KİŞİSEL KORUYUCU DONANIM ZORUNLUDUR', 'Şantiye sahasında baret, iş ayakkabısı ve yüksek görünürlüklü yelek zorunludur.', 'MANDATORY PPE ZONE', 'Safety helmet, boots and hi-vis vest required.'),
                    self::levha('MEHSE-P017', 'Yetkisiz Giremez', 'yasak', ['no_entry'], 'YETKİSİZ KİMSE GİREMEZ', 'Ziyaretçiler güvenlik ve İSG onayı olmadan şantiye sahasına giremez.', 'AUTHORIZED PERSONNEL ONLY', 'No unauthorized access to construction site.'),
                    self::levha('MEHSE-W014', 'Yüksekte Çalışma — Düşme Tehlikesi', 'tehlike', ['warn_falling', 'cmd_harness'], 'YÜKSEKTE ÇALIŞMA — DÜŞME TEHLİKESİ', 'Tam vücut emniyet kemeri ve yaşam hattı bağlantısı zorunludur.', 'FALL HAZARD — WORKING AT HEIGHT', 'Safety harness and lifeline mandatory.'),
                    self::levha('MEHSE-W015', 'Asılı Yük Tehlikesi', 'tehlike', ['warn_overhead_load', 'cmd_helmet'], 'ASILI YÜK TEHLİKESİ', 'Vinç ve kaldırma yüklerinin altından geçmek kesinlikle yasaktır.', 'OVERHEAD LOAD HAZARD', 'Keep clear of suspended loads.'),
                    self::levha('MEHSE-W014F', 'İş Makinesi Trafiği', 'uyari', ['warn_forklift', 'no_pedestrian'], 'İŞ MAKİNESİ TRAFİĞİ', 'Kör noktalara yaklaşmayınız, yaya yollarını kullanınız.', 'HEAVY EQUIPMENT TRAFFIC', 'Stay clear of blind spots; use walkways.'),
                    self::levha('MEHSE-E007', 'Acil Toplanma Alanı', 'acil', ['assembly_point'], 'ACİL TOPLANMA ALANI', 'Acil durum ve tahliyede bu alanda toplanıp yoklama veriniz.', 'EMERGENCY ASSEMBLY POINT', 'Gather here during evacuation.'),
                    self::levha('MEHSE-E003', 'İlk Yardım', 'acil', ['first_aid'], 'İLK YARDIM İSTASYONU', 'Acil sağlık durumunda 112 ve işyeri ilk yardım ekibini arayınız.', 'FIRST AID STATION', 'Call 112 and notify first aid team.'),
                    self::levha('MEHSE-F001', 'Yangın Söndürme Cihazı', 'yangin', ['fire_extinguisher'], 'YANGIN SÖNDÜRME CİHAZI', 'Cihaz önünü kapatmayınız. Kullanım sonrası derhal İSG birimine bildiriniz.', 'FIRE EXTINGUISHER', 'Keep clear at all times.'),
                ],
            ],
            'elektrik_odasi' => [
                'ad' => 'Elektrik Odası Seti',
                'aciklama' => 'Yüksek gerilim, LOTO kilitleme, suyla söndürme yasağı, CO₂ ve OED',
                'ikon' => '⚡',
                'levhalar' => [
                    self::levha('MEHSE-W012', 'Yüksek Gerilim — Elektrik Tehlikesi', 'tehlike', ['warn_electric'], 'YÜKSEK GERİLİM — ELEKTRİK TEHLİKESİ', 'Ölüm tehlikesi! Panolara ve elektrik hücrelerine dokunmayınız.', 'HIGH VOLTAGE — DANGER', 'Risk of electric shock. Authorized only.'),
                    self::levha('MEHSE-P010', 'Yetkisiz Müdahale Yasaktır', 'yasak', ['no_entry', 'no_touch'], 'YETKİSİZ MÜDAHALE YASAKTIR', 'Yalnızca yetkili elektrik teknisyeni müdahale edebilir.', 'AUTHORIZED ELECTRICIANS ONLY', 'Do not touch live panels.'),
                    self::levha('MEHSE-M021', 'LOTO — Bakımda Enerjiyi Kes', 'zorunlu', ['cmd_lockout'], 'BAKIM ÖNCESİ ENERJİYİ KES VE KİLİTLE', 'Kilitleme-Etiketleme (LOTO) uygulamadan ve 0 V doğrulamadan çalışmayınız.', 'LOCKOUT / TAGOUT REQUIRED', 'Isolate power and verify zero voltage.'),
                    self::levha('MEHSE-P011', 'Suyla Söndürmek Yasaktır', 'yasak', ['no_water'], 'SUYLA SÖNDÜRMEK YASAKTIR', 'Elektrik yangınında kesinlikle su kullanmayınız. CO₂ veya KKT kullanınız.', 'DO NOT EXTINGUISH WITH WATER', 'Use CO2 or dry powder only.'),
                    self::levha('MEHSE-F001E', 'Elektrik Yangını — CO₂ Tüp', 'yangin', ['fire_extinguisher'], 'YANGIN SÖNDÜRME CİHAZI (CO₂)', 'Elektrik panosu yangınlarına uygun karbondioksitli söndürücü.', 'CO2 FIRE EXTINGUISHER', 'Suitable for electrical fires.'),
                    self::levha('MEHSE-E010', 'Acil İlk Yardım / OED', 'acil', ['emerg_aed', 'first_aid'], 'İLK YARDIM VE OED (DEFİBRİLATÖR)', 'Elektrik çarpmasında önce enerjiyi kesin, 112 arayın.', 'FIRST AID & AED', 'Cut power first, call 112.'),
                ],
            ],
            'depo_forklift' => [
                'ad' => 'Depo & Forklift Seti',
                'aciklama' => 'Forklift yolları, yaya ayrımı, yüksek görünürlüklü yelek, istif ve acil çıkış',
                'ikon' => '🚜',
                'levhalar' => [
                    self::levha('MEHSE-W014D', 'Forklift Trafiği', 'uyari', ['warn_forklift'], 'DİKKAT — FORKLİFT TRAFİĞİ', 'Depo koridorlarında hız limitine uyun, kavşaklarda korna çalın.', 'FORKLIFT TRAFFIC AREA', 'Obey speed limits and sound horn.'),
                    self::levha('MEHSE-P004', 'Yaya Giremez', 'yasak', ['no_pedestrian'], 'ARAÇ YOLU — YAYA GİREMEZ', 'Yalnızca işaretli yaya yürüyüş yollarını ve geçitleri kullanınız.', 'NO PEDESTRIANS', 'Use marked pedestrian walkways only.'),
                    self::levha('MEHSE-M015', 'Yüksek Görünürlüklü Yelek', 'zorunlu', ['cmd_vest', 'cmd_boots'], 'YELEK VE İŞ AYAKKABISI ZORUNLUDUR', 'Depo ve yükleme alanında reflektörlü yelek ve çelik burunlu ayakkabı giyiniz.', 'HI-VIS VEST & SAFETY BOOTS', 'Mandatory in warehouse zones.'),
                    self::levha('MEHSE-W015D', 'Asılı Yük / Raf İstif', 'uyari', ['warn_overhead_load'], 'YÜK DÜŞME TEHLİKESİ', 'Raf kapasite sınırını aşmayınız, forklift çatalı altında durmayınız.', 'FALLING OBJECTS HAZARD', 'Do not exceed rack load limits.'),
                    self::levha('MEHSE-W020', 'Elle Kaldırma Kuralları', 'uyari', ['warn_manual_lifting'], 'ELLE KALDIRMA — ERGONOMİ', 'Dizlerinizi bükerek kaldırın, ağır yüklerde transpalet veya destek kullanın.', 'MANUAL HANDLING', 'Lift with legs; use lifting aids.'),
                    self::levha('MEHSE-P013', 'Cep Telefonu Yasaktır', 'yasak', ['no_mobile'], 'CEP TELEFONU KULLANMAK YASAKTIR', 'Forklift kullanırken ve yükleme alanında cep telefonu yasaktır.', 'NO MOBILE PHONES', 'Prohibited while operating equipment.'),
                    self::levha('MEHSE-E002', 'Acil Çıkış (Sağ)', 'acil', ['exit_right'], 'ACİL ÇIKIŞ', 'Kaçış yolları ve çıkış kapıları her zaman açık ve engelsiz tutulmalıdır.', 'EMERGENCY EXIT', 'Keep exit routes clear at all times.'),
                ],
            ],
            'kaynak_atolyesi' => [
                'ad' => 'Kaynak Atölyesi Seti',
                'aciklama' => 'Kaynak maskesi, sıcak yüzey, parlayıcı madde, gaz tüpü ve yangın battaniyesi',
                'ikon' => '🔥',
                'levhalar' => [
                    self::levha('MEHSE-M019', 'Kaynak Maskesi ve Eldiven', 'zorunlu', ['cmd_welding', 'cmd_gloves', 'cmd_clothing'], 'KAYNAK MASKESİ VE KKD ZORUNLUDUR', 'Kaynak arkına çıplak gözle bakmayınız. Deri eldiven ve önlük kullanınız.', 'WELDING MASK & PPE MANDATORY', 'Protect eyes from arc flash.'),
                    self::levha('MEHSE-W021', 'Parlayıcı / Sıcak İş Alanı', 'tehlike', ['warn_flammable'], 'SICAK İŞ VE KIVILCIM ALANI', 'Yanıcı maddeleri en az 11 m uzaklaştırın. İş izni olmadan kaynak yapmayın.', 'HOT WORK & SPARK HAZARD', 'Keep flammables clear; permit required.'),
                    self::levha('MEHSE-W017', 'Sıcak Yüzey', 'uyari', ['warn_hot_surface'], 'DİKKAT — SICAK YÜZEY', 'Yeni kaynak yapılmış parçalara koruyucu eldivensiz dokunmayınız.', 'HOT SURFACE', 'Allow parts to cool; wear heat gloves.'),
                    self::levha('MEHSE-W029', 'Basınçlı Gaz Tüpleri', 'uyari', ['warn_gas_cylinder'], 'BASINÇLI GAZ TÜPLERİ', 'Tüpleri dik konumda zincirle sabitleyiniz, kapaklarını takılı tutunuz.', 'PRESSURIZED GAS CYLINDERS', 'Secure upright with chains.'),
                    self::levha('MEHSE-P002', 'Sigara ve Açık Alev Yasaktır', 'yasak', ['no_smoking', 'no_flame'], 'SİGARA VE AÇIK ALEV YASAKTIR', 'Tüp depolama ve kaynak alanında sigara içmek kesinlikle yasaktır.', 'NO SMOKING OR OPEN FLAME', 'Strictly prohibited in cylinder zone.'),
                    self::levha('MEHSE-F016', 'Yangın Battaniyesi', 'yangin', ['fire_blanket'], 'YANGIN BATTANİYESİ', 'Küçük alev ve kıyafet tutuşmalarında derhal kullanınız.', 'FIRE BLANKET', 'Pull tabs to release blanket.'),
                    self::levha('MEHSE-F001K', 'Yangın Söndürme Cihazı', 'yangin', ['fire_extinguisher'], 'YANGIN SÖNDÜRME CİHAZI', 'Kaynak alanında her zaman dolu ve erişilebilir bulundurunuz.', 'FIRE EXTINGUISHER', 'Keep accessible during hot work.'),
                ],
            ],
            'yangin_cikis' => [
                'ad' => 'Yangın & Acil Çıkış Seti',
                'aciklama' => 'Kaçış yönleri, toplanma alanı, YSC, yangın dolabı, ihbar butonu ve asansör yasağı',
                'ikon' => '🧯',
                'levhalar' => [
                    self::levha('MEHSE-E002Y', 'Acil Çıkış (Sağ)', 'acil', ['exit_right'], 'ACİL ÇIKIŞ →', 'Acil durumda sakin şekilde işaretli kaçış yönünü izleyiniz.', 'EMERGENCY EXIT →', 'Follow marked escape route.'),
                    self::levha('MEHSE-E001Y', 'Acil Çıkış (Sol)', 'acil', ['exit_left'], '← ACİL ÇIKIŞ', 'Acil durumda sakin şekilde işaretli kaçış yönünü izleyiniz.', '← EMERGENCY EXIT', 'Follow marked escape route.'),
                    self::levha('MEHSE-E007Y', 'Acil Toplanma Alanı', 'acil', ['assembly_point'], 'ACİL TOPLANMA ALANI', 'Tahliye sonrası yoklama için bu noktada bekleyiniz.', 'ASSEMBLY POINT', 'Report here for headcount.'),
                    self::levha('MEHSE-F001Y', 'Yangın Söndürme Cihazı', 'yangin', ['fire_extinguisher'], 'YANGIN SÖNDÜRME CİHAZI', 'Pimi çek — Ateşin dibine tut — Sık — Süpür (PASS).', 'FIRE EXTINGUISHER', 'Pull — Aim — Squeeze — Sweep.'),
                    self::levha('MEHSE-F002Y', 'Yangın Dolabı / Hortum', 'yangin', ['fire_hose'], 'YANGIN DOLABI VE HORTUM', 'Dolap önünü kesinlikle malzeme ile kapatmayınız.', 'FIRE HOSE REEL', 'Do not obstruct fire cabinet.'),
                    self::levha('MEHSE-F005Y', 'Yangın İhbar Butonu', 'yangin', ['fire_alarm_call'], 'YANGIN İHBAR BUTONU', 'Yangın halinde cama basarak alarmı çalıştırın ve 112 arayın.', 'FIRE ALARM CALL POINT', 'Break glass / press to sound alarm.'),
                    self::levha('MEHSE-P020', 'Yangında Asansör Kullanılmaz', 'yasak', ['no_lift_fire'], 'YANGINDA ASANSÖR KULLANILMAZ', 'Yangın ve deprem anında yalnızca acil çıkış merdivenlerini kullanınız.', 'DO NOT USE LIFT IN CASE OF FIRE', 'Use emergency stairs only.'),
                    self::levha('MEHSE-F00H', 'Yangın Hidrantı', 'yangin', ['fire_hydrant'], 'YANGIN HİDRANTI', 'Hidrant çevresine araç park etmeyiniz ve engel koymayınız.', 'FIRE HYDRANT', 'Keep clear for fire brigade access.'),
                ],
            ],
            'kimyasal_alan' => [
                'ad' => 'Kimyasal & GHS Deposu Seti',
                'aciklama' => 'GHS02/05/06/07/08/09 etiketleri, göz/güvenlik duşu ve kimyasal KKD',
                'ikon' => '☣',
                'levhalar' => [
                    self::levha('MEHSE-GHS02', 'GHS02 — Alevlenir Kimyasal', 'tehlike', ['ghs_02_flammable'], 'ALEVLENİR KİMYASAL DEPOSU (GHS02)', 'Isı, kıvılcım ve açık alevden uzak tutunuz. Topraklama yapınız.', 'FLAMMABLE CHEMICALS (GHS02)', 'Keep away from heat and ignition sources.'),
                    self::levha('MEHSE-GHS05', 'GHS05 — Aşındırıcı Madde', 'tehlike', ['ghs_05_corrosive'], 'AŞINDIRICI / KOROZİF MADDE (GHS05)', 'Cilt ve göz yanığına yol açar. Kimyasal eldiven ve yüz siperi kullanınız.', 'CORROSIVE SUBSTANCE (GHS05)', 'Causes severe skin burns and eye damage.'),
                    self::levha('MEHSE-GHS06', 'GHS06 — Akut Toksisite', 'tehlike', ['ghs_06_toxic'], 'ZEHİRLİ / TOKSİK MADDE (GHS06)', 'Solunması, yutulması ve cilt teması ölümcüldür. GBF (SDS) okuyunuz.', 'ACUTE TOXICITY (GHS06)', 'Fatal if inhaled, swallowed or in contact.'),
                    self::levha('MEHSE-GHS07', 'GHS07 — Tahriş Edici / Dikkat', 'uyari', ['ghs_07_exclamation'], 'KİMYASAL TAHRİŞ RİSKİ (GHS07)', 'İyi havalandırılmış alanda çalışın, göz ve cilt temasından kaçının.', 'HARMFUL / IRRITANT (GHS07)', 'Use in well-ventilated area.'),
                    self::levha('MEHSE-GHS08', 'GHS08 — Ciddi Sağlık Tehlikesi', 'tehlike', ['ghs_08_health'], 'CİDDİ SAĞLIK TEHLİKESİ (GHS08)', 'Solunum koruyucu maske ve lokal egzoz havalandırma zorunludur.', 'SERIOUS HEALTH HAZARD (GHS08)', 'Respiratory protection mandatory.'),
                    self::levha('MEHSE-GHS09', 'GHS09 — Çevre Tehlikesi', 'uyari', ['ghs_09_environment'], 'ÇEVRE İÇİN TEHLİKELİ MADDE (GHS09)', 'Kanalizasyona ve toprağa dökülmesini önleyin. Döküntü kiti kullanın.', 'ENVIRONMENTAL HAZARD (GHS09)', 'Avoid release to environment.'),
                    self::levha('MEHSE-E011', 'Göz ve Güvenlik Duşu', 'acil', ['eye_wash', 'safety_shower'], 'ACİL GÖZ VE GÜVENLİK DUŞU', 'Kimyasal temasta en az 15 dakika bol su ile yıkayınız.', 'EMERGENCY EYE WASH & SHOWER', 'Flush continuously for 15 minutes.'),
                    self::levha('MEHSE-M004K', 'Kimyasal KKD Zorunludur', 'zorunlu', ['cmd_glasses', 'cmd_gloves', 'cmd_mask', 'cmd_clothing'], 'KİMYASAL KKD KULLANIMI ZORUNLUDUR', 'Bu alanda gözlük, kimyasal eldiven, maske ve önlük zorunludur.', 'CHEMICAL PPE MANDATORY', 'Wear goggles, gloves, respirator and apron.'),
                    self::levha('MEHSE-P002K', 'Sigara, Ateş ve Yiyecek Yasak', 'yasak', ['no_smoking', 'no_flame', 'no_food_drink'], 'SİGARA, ATEŞ VE YİYECEK YASAKTIR', 'Kimyasal depolama alanında yeme-içme ve açık alev kesinlikle yasaktır.', 'NO SMOKING, FLAME OR FOOD', 'Strictly prohibited in chemical area.'),
                ],
            ],
        ];
    }

    /**
     * RG 11.09.2013/28762 Ek-1/Ek-2 ve TS EN ISO 3864-4 RAL güvenlik renkleri referansı.
     *
     * @return array<int, array{kategori: string, renk: string, hex: string, ral: string, sekil: string, kural: string}>
     */
    public static function ralRenkRehberi(): array
    {
        return [
            ['kategori' => 'Yasaklayıcı & Yangın', 'renk' => 'Güvenlik Kırmızısı', 'hex' => '#D02C2F', 'ral' => 'RAL 3001', 'sekil' => 'Daire (Yasak) / Kare (Yangın)', 'kural' => 'Yasakta kırmızı alan ≥ %35, yangında ≥ %50 olmalıdır (Ek-2).'],
            ['kategori' => 'Uyarı / Dikkat', 'renk' => 'Güvenlik Sarısı', 'hex' => '#FED402', 'ral' => 'RAL 1003', 'sekil' => 'Eşkenar Üçgen', 'kural' => 'Sarı zemin alanın en az %50\'sini kaplar, siyah piktogram ve kenar.'],
            ['kategori' => 'Emredici (KKD)', 'renk' => 'Güvenlik Mavisi', 'hex' => '#005AA9', 'ral' => 'RAL 5005', 'sekil' => 'Daire', 'kural' => 'Mavi zemin alanın en az %50\'sini kaplar, beyaz piktogram.'],
            ['kategori' => 'Acil Çıkış & İlk Yardım', 'renk' => 'Güvenlik Yeşili', 'hex' => '#008851', 'ral' => 'RAL 6032', 'sekil' => 'Kare / Dikdörtgen', 'kural' => 'Yeşil zemin alanın en az %50\'sini kaplar, beyaz piktogram.'],
            ['kategori' => 'ANSI Uyarı (Warning)', 'renk' => 'Güvenlik Turuncusu', 'hex' => '#F96302', 'ral' => 'PANTONE 151', 'sekil' => 'ANSI Başlık Bandı', 'kural' => 'ANSI Z535.1 orta-yüksek tehlike başlık şeridi.'],
        ];
    }

    /**
     * @param  array<int, string>  $slots
     * @return array{kod: string, baslik: string, adet: int, tasarim: array<string, mixed>}
     */
    private static function levha(
        string $kod,
        string $ad,
        string $tur,
        array $slots,
        string $baslik,
        string $aciklama,
        string $enBaslik = '',
        string $enAciklama = '',
    ): array {
        [$tr, $en, $bg, $yazi, $ucgen] = match ($tur) {
            'zorunlu' => ['ZORUNLU', 'MANDATORY', '#005596', '#ffffff', false],
            'yasak' => ['YASAK', 'PROHIBITED', '#D02C2F', '#ffffff', false],
            'acil' => ['ACİL DURUM', 'EMERGENCY', '#008851', '#ffffff', false],
            'yangin' => ['YANGIN', 'FIRE SAFETY', '#D02C2F', '#ffffff', false],
            'uyari' => ['UYARI', 'WARNING', '#FFC82E', '#000000', true],
            default => ['TEHLİKE', 'DANGER', '#D02C2F', '#ffffff', true],
        };

        $slotlar = array_slice($slots, 0, 4);

        return [
            'kod' => $kod,
            'baslik' => $ad,
            'adet' => 1,
            'tasarim' => [
                'signalTr' => $tr,
                'signalEn' => $en,
                'headerBg' => $bg,
                'headerTextCol' => $yazi,
                'hasTriangle' => $ucgen,
                'picCount' => count($slotlar),
                'slots' => array_pad($slotlar, 4, null),
                'picPosition' => 'top',
                'picWrapper' => 'none',
                'mainTitle' => $baslik,
                'descText' => $aciklama,
                'showEn' => $enBaslik !== '',
                'enTitle' => $enBaslik,
                'enDesc' => $enAciklama,
                'signCode' => $kod,
                'specNote' => 'RG 11.09.2013/28762 Ek-2 · TS EN ISO 7010',
            ] + TabelaTasarimi::varsayilanTasarim(),
        ];
    }
}
