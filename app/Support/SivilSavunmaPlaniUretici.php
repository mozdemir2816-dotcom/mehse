<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\SivilSavunmaPlani;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 7126 sayılı Sivil Savunma Kanunu Sivil Savunma Planı varsayılan şablonları,
 * PDF ve düzenlenebilir Word (.docx) üreticisi.
 */
class SivilSavunmaPlaniUretici
{
    /**
     * 7126 s.K. & 6/3150 sayılı Tüzük kapsamındaki 7 temel sivil savunma servisi.
     * Firmanın mevcut Acil Durum Ekipleri varsa ilgili üyeleri otomatik önerir.
     *
     * @return array<int, array{kod: string, ad: string, amiri: string, personel: string, gorev: string}>
     */
    public static function varsayilanServisler(?Firma $firma = null): array
    {
        $acilEkipler = $firma ? AcilEkipDurumu::ekipler($firma) : collect();

        $uyelerBul = function (array $turler) use ($acilEkipler): array {
            $secili = $acilEkipler->whereIn('tur', $turler)->flatMap->uyeler;
            $lider = $secili->firstWhere('lider', true)?->ad_soyad ?: ($secili->first()?->ad_soyad ?: '');
            $diger = $secili->pluck('ad_soyad')->unique()->values()->implode(', ');

            return [$lider, $diger];
        };

        [$itfaiyeLider, $itfaiyePersonel] = $uyelerBul(['sondurme']);
        [$kurtarmaLider, $kurtarmaPersonel] = $uyelerBul(['kurtarma']);
        [$korumaLider, $korumaPersonel] = $uyelerBul(['koruma', 'tahliye']);
        [$ilkyardimLider, $ilkyardimPersonel] = $uyelerBul(['ilk_yardim']);
        [$haberlesmeLider, $haberlesmePersonel] = $uyelerBul(['haberlesme']);

        $amir = $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '');

        return [
            [
                'kod' => 'kontrol_merkezi',
                'ad' => 'Kontrol Merkezi ve Karargah Servisi',
                'amiri' => $amir,
                'personel' => $haberlesmePersonel ?: ($firma?->igu?->ad_soyad ?: ''),
                'gorev' => 'İkaz-alarm haberleşmesini yürütmek, servisler arası koordinasyonu sağlamak, AFAD ve mülki amirliklerle irtibat kurmak.',
            ],
            [
                'kod' => 'emniyet_kilavuz',
                'ad' => 'Emniyet ve Kılavuz Servisi',
                'amiri' => $korumaLider,
                'personel' => $korumaPersonel,
                'gorev' => 'Tesis giriş-çıkış kontrolü, sabotajlara karşı güvenlik, karartma kontrolü ve personelin sığınak/toplanma alanına yönlendirilmesi.',
            ],
            [
                'kod' => 'itfaiye',
                'ad' => 'İtfaiye (Yangın Söndürme) Servisi',
                'amiri' => $itfaiyeLider,
                'personel' => $itfaiyePersonel,
                'gorev' => 'Yangın başlangıcına ilk müdahale, yangın söndürme cihazı/hidrant kullanımı, itfaiye gelene kadar yangını kontrol altında tutmak.',
            ],
            [
                'kod' => 'kurtarma',
                'ad' => 'Kurtarma Servisi',
                'amiri' => $kurtarmaLider,
                'personel' => $kurtarmaPersonel,
                'gorev' => 'Enkaz/tehlikeli alandan personel, öncelikli evrak ve kritik malzeme kurtarma; yaralıları güvenli alana taşıma.',
            ],
            [
                'kod' => 'ilkyardim',
                'ad' => 'İlkyardım Servisi',
                'amiri' => $ilkyardimLider,
                'personel' => $ilkyardimPersonel,
                'gorev' => 'Yaralılara temel ilkyardım uygulaması, 112 Acil Sağlık koordinasyonu ve ambulans sevk takibi.',
            ],
            [
                'kod' => 'sosyal_yardim',
                'ad' => 'Sosyal Yardım Servisi',
                'amiri' => $haberlesmeLider,
                'personel' => $haberlesmePersonel,
                'gorev' => 'Tahliye edilen personelin barınma, su, iaşe, battaniye ve aile bilgilendirme ihtiyaçlarını koordine etmek.',
            ],
            [
                'kod' => 'teknik_onarim',
                'ad' => 'Teknik Onarım Servisi',
                'amiri' => '',
                'personel' => '',
                'gorev' => 'Elektrik, doğalgaz, su, basınçlı hava ve makine hatlarının acil kesilmesi, hasar tespiti ve güvenli yeniden devreye alma.',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function varsayilanBolumler(?Firma $firma = null): array
    {
        $unvan = $firma?->unvan ?: 'İşyeri';
        $adres = $firma?->adres ?: 'İşyeri adresi';

        return [
            'bolum_1_tesis_bilgileri' => "{$unvan}, {$adres} adresinde faaliyet göstermektedir. Bu Sivil Savunma Planı, 7126 sayılı Sivil Savunma Kanunu ile Sivil Savunma ile İlgili Şahsi Mükellefiyet, Tahliye ve Seyrekleştirme, Planlama ve Diğer Hizmetler Tüzüğü (6/3150) gereğince olağanüstü hal, seferberlik, savaş, afet, yangın ve sabotaj durumlarında can ve mal kaybını en aza indirmek amacıyla hazırlanmıştır.",
            'bolum_2_ikaz_alarm' => "1) Sarı İkaz (3 dakika düz siren): Saldırı/afet ihtimali — elektrik, doğalgaz, su vanaları kontrol edilir, kritik evrak hazırlanır.\n2) Kırmızı İkaz (3 dakika yükselip alçalan siren): Tehlike mevcut — tüm personel derhal sığınak veya güvenli toplanma alanına geçer.\n3) Radyoaktif Serpinti / KBRN İkazı (kesik siren): Kapı-pencereler kapatılır, havalandırma durdurulur, kapalı sığınağa girilir.\n4) Beyaz İkaz (anons/haberleşme): Tehlike geçti — kontrol merkezi onayıyla normal düzene dönülür.",
            'bolum_3_tahliye_siginak' => "Tahliye sırasında asansörler kesinlikle kullanılmaz. Emniyet ve Kılavuz Servisi yönlendirmesiyle acil çıkış kapılarından en kısa güzergah kullanılarak belirlenen Toplanma Alanı veya Sığınak bölgesine geçilir. Engelli, hamile, yaralı ve ziyaretçilerin tahliyesi önceden görevlendirilen refakatçilerce sağlanır; toplanma alanında vardiya bazlı yoklama alınır.",
            'bolum_4_koruma_guvenlik' => "Tesis çevre güvenliği ve giriş-çıkış kontrolü 24 saat esasına göre yürütülür. Ziyaretçi ve alt işveren personeli kayıt altına alınır. Olağanüstü durumlarda ana elektrik panosu, doğalgaz ana vanası, basınçlı kaplar ve tehlikeli kimyasal depoları Teknik Onarım Servisi tarafından güvenli konuma alınır.",
            'bolum_5_yangin_kurtarma' => "Yangın, deprem, sel, patlama veya sabotaj halinde İtfaiye Servisi ilk müdahaleyi yapar; Kurtarma Servisi mahsur kalan personel ile öncelikli evrak/ekipmanı tahliye eder; İlkyardım Servisi yaralılara müdahale ederek 112 Acil Sağlık ekiplerine teslim eder. KBRN şüphesinde rüzgar üstü güvenli alana tahliye uygulanır.",
            'bolum_6_egitim_tatbikat' => "Sivil savunma servislerinde görevli personele yılda en az 1 kez teorik ve uygulamalı eğitim verilir. İşyerinde tüm çalışanların katılımıyla yılda en az 1 defa (gerektiğinde AFAD/İtfaiye koordinasyonuyla) tahliye ve yangın tatbikatı yapılarak tutanak altına alınır. Plan yılda bir gözden geçirilir; personel veya tesis değişikliğinde revize edilir.",
        ];
    }

    /** @return array<int, array{ad: string, konum: string, oncelik: string, sorumlu: string}> */
    public static function varsayilanEvraklar(): array
    {
        return [
            ['ad' => 'Personel Özlük, İSG Dosyaları ve Resmi Defterler', 'konum' => 'İdari Ofis / İK Arşivi', 'oncelik' => '1. Öncelik (Çok Önemli)', 'sorumlu' => 'İdari İşler Sorumlusu'],
            ['ad' => 'Sunucu Yedekleri ve Muhasebe / Ticari Kayıtlar', 'konum' => 'Bilgi İşlem / Mali İşler', 'oncelik' => '1. Öncelik (Çok Önemli)', 'sorumlu' => 'Mali İşler / BT Sorumlusu'],
            ['ad' => 'Acil Durum & Sivil Savunma Planı, Tesis Projeleri ve Krokiler', 'konum' => 'Kontrol Merkezi / Güvenlik', 'oncelik' => '2. Öncelik (Önemli)', 'sorumlu' => 'Sivil Savunma Amiri'],
        ];
    }

    /** @return array<int, array{kurum: string, telefon: string, aciklama: string}> */
    public static function varsayilanTelefonlar(): array
    {
        return [
            ['kurum' => '112 Acil Çağrı Merkezi (AFAD / Ambulans / İtfaiye / Polis / Jandarma)', 'telefon' => '112', 'aciklama' => 'Tüm acil durumlarda tek ulusal hat'],
            ['kurum' => 'Doğalgaz Acil Arıza', 'telefon' => '187', 'aciklama' => 'Gaz kaçağı / ana vana kesme'],
            ['kurum' => 'Elektrik Arıza', 'telefon' => '186', 'aciklama' => 'Trafo / hat arızası ve enerji kesme'],
            ['kurum' => 'Su ve Kanalizasyon Arıza', 'telefon' => '185', 'aciklama' => 'Su baskını / ana hat arızası'],
            ['kurum' => 'Zehir Danışma Merkezi (UZEM)', 'telefon' => '114', 'aciklama' => 'Kimyasal maruziyet ve zehirlenmeler'],
        ];
    }

    public static function pdf(SivilSavunmaPlani $plan): StreamedResponse
    {
        $plan->loadMissing(['firma.igu', 'firma.isyeriHekimi']);

        $pdf = Pdf::loadView('pdf.sivil-savunma-plani', [
            'plan' => $plan,
            'firma' => $plan->firma,
        ])->setPaper('a4');

        $ad = 'sivil-savunma-plani-'.Str::slug($plan->firma?->unvan ?: 'firma').'-rev'.$plan->revizyon_no.'.pdf';

        return response()->streamDownload(fn () => print ($pdf->output()), $ad);
    }

    public static function word(SivilSavunmaPlani $plan): StreamedResponse
    {
        $plan->loadMissing(['firma.igu', 'firma.isyeriHekimi']);
        $firma = $plan->firma;

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection([
            'marginTop' => 850,
            'marginBottom' => 850,
            'marginLeft' => 950,
            'marginRight' => 950,
        ]);

        $baslik = ['bold' => true, 'size' => 14, 'color' => '1E3A8A'];
        $bolumBaslik = ['bold' => true, 'size' => 11, 'color' => '1E3A8A'];
        $kalin = ['bold' => true];
        $tabloStil = ['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 60];

        $section->addText('SİVİL SAVUNMA PLANI', $baslik, ['alignment' => Jc::CENTER, 'spaceAfter' => 40]);
        $section->addText('(7126 Sayılı Sivil Savunma Kanunu ve 6/3150 Sayılı Tüzük Uyarınca)', ['size' => 9.5, 'color' => '555555'], ['alignment' => Jc::CENTER, 'spaceAfter' => 160]);

        $kunye = $section->addTable($tabloStil);
        $kunyeSatirlari = [
            ['Belge No / Revizyon / Durum', "{$plan->belge_no} / Rev.{$plan->revizyon_no} / {$plan->durumEtiketi()}"],
            ['İşyeri / Tesis Adı', $plan->tesis_adi ?: ($firma?->unvan ?: '—')],
            ['SGK Sicil No / Tehlike Sınıfı', ($firma?->sgk_sicil_no ?: '—').' / '.($firma?->tehlikeSinifiEtiketi() ?: '—')],
            ['Adresi', $firma?->adres ?: '—'],
            ['Faaliyet Konusu', $plan->faaliyet_konusu ?: ($firma?->faaliyet_alani ?: '—')],
            ['Çalışan / Vardiya Sayısı', ($plan->calisan_sayisi ?: ($firma?->calisan_sayisi ?: '—')).' çalışan / '.$plan->vardiya_sayisi.' vardiya'],
            ['Hazırlama / Geçerlilik / Onay', ($plan->hazirlama_tarihi?->format('d.m.Y') ?? '—').' / '.($plan->gecerlilik_tarihi?->format('d.m.Y') ?? '—').' / '.($plan->onay_tarihi?->format('d.m.Y') ?? '—')],
            ['Sivil Savunma Amiri', $plan->sivil_savunma_amiri ?: '—'],
            ['Sivil Savunma Uzmanı / İGU', trim(($plan->sivil_savunma_uzmani ?: '—').' / '.($plan->igu_adi ?: '—'))],
            ['Sığınak Durumu & Toplanma Alanı', trim(($plan->siginak_durumu ?: '—').' | Toplanma: '.($plan->toplanma_alani ?: '—'))],
        ];
        foreach ($kunyeSatirlari as [$k, $v]) {
            $kunye->addRow();
            $kunye->addCell(3200, ['bgColor' => 'EFF6FF'])->addText($k, $kalin, ['spaceAfter' => 0]);
            $kunye->addCell(6400)->addText((string) $v, [], ['spaceAfter' => 0]);
        }

        $bolumler = [
            '1. BÖLÜM — TESİSİN GENEL DURUMU VE AMAÇ' => $plan->bolum_1_tesis_bilgileri,
            '2. BÖLÜM — İKAZ, ALARM İŞARETLERİ VE KARARTMA' => $plan->bolum_2_ikaz_alarm,
            '3. BÖLÜM — TAHLİYE, SEYRELTME VE SIĞINAK KULLANIMI' => $plan->bolum_3_tahliye_siginak,
            '4. BÖLÜM — KORUMA, GÜVENLİK VE ENERJİ KESME' => $plan->bolum_4_koruma_guvenlik,
            '5. BÖLÜM — YANGIN, KURTARMA, İLKYARDIM VE KBRN MÜDAHALESİ' => $plan->bolum_5_yangin_kurtarma,
            '6. BÖLÜM — EĞİTİM, TATBİKAT VE PLAN GÜNCELLEME' => $plan->bolum_6_egitim_tatbikat,
        ];

        foreach ($bolumler as $bBaslik => $icerik) {
            $section->addTextBreak(1);
            $section->addText($bBaslik, $bolumBaslik, ['spaceAfter' => 60]);
            foreach (preg_split("/\r?\n/", trim((string) $icerik)) ?: ['—'] as $satir) {
                if (trim($satir) !== '') {
                    $section->addText(trim($satir), [], ['alignment' => Jc::BOTH, 'spaceAfter' => 40]);
                }
            }
        }

        $section->addTextBreak(1);
        $section->addText('7. SİVİL SAVUNMA SERVİSLERİ VE PERSONEL GÖREVLENDİRME TABLOSU', $bolumBaslik, ['spaceAfter' => 60]);
        $sTablo = $section->addTable($tabloStil);
        $sTablo->addRow();
        foreach ([['Servis Adı', 2400], ['Servis Amiri', 1800], ['Görevli Personel', 2200], ['Görev ve Sorumluluklar', 3200]] as [$h, $w]) {
            $sTablo->addCell($w, ['bgColor' => '1E3A8A'])->addText($h, ['bold' => true, 'color' => 'FFFFFF', 'size' => 9], ['spaceAfter' => 0]);
        }
        foreach (($plan->servisler ?: []) as $srv) {
            $sTablo->addRow();
            $sTablo->addCell(2400)->addText((string) ($srv['ad'] ?? '—'), $kalin, ['spaceAfter' => 0]);
            $sTablo->addCell(1800)->addText((string) ($srv['amiri'] ?? '—'), [], ['spaceAfter' => 0]);
            $sTablo->addCell(2200)->addText((string) ($srv['personel'] ?? '—'), [], ['spaceAfter' => 0]);
            $sTablo->addCell(3200)->addText((string) ($srv['gorev'] ?? '—'), ['size' => 9], ['spaceAfter' => 0]);
        }

        if (! empty($plan->onemli_evraklar)) {
            $section->addTextBreak(1);
            $section->addText('8. ÖNCELİKLİ KURTARILACAK EVRAK VE MALZEMELER', $bolumBaslik, ['spaceAfter' => 60]);
            $eTablo = $section->addTable($tabloStil);
            $eTablo->addRow();
            foreach ([['Evrak / Malzeme', 3400], ['Bulunduğu Yer', 2200], ['Öncelik', 2000], ['Sorumlu', 2000]] as [$h, $w]) {
                $eTablo->addCell($w, ['bgColor' => 'F3F4F6'])->addText($h, $kalin, ['spaceAfter' => 0]);
            }
            foreach ($plan->onemli_evraklar as $ev) {
                $eTablo->addRow();
                $eTablo->addCell(3400)->addText((string) ($ev['ad'] ?? '—'), [], ['spaceAfter' => 0]);
                $eTablo->addCell(2200)->addText((string) ($ev['konum'] ?? '—'), [], ['spaceAfter' => 0]);
                $eTablo->addCell(2000)->addText((string) ($ev['oncelik'] ?? '—'), [], ['spaceAfter' => 0]);
                $eTablo->addCell(2000)->addText((string) ($ev['sorumlu'] ?? '—'), [], ['spaceAfter' => 0]);
            }
        }

        if (! empty($plan->acil_telefonlar)) {
            $section->addTextBreak(1);
            $section->addText('9. ACİL HABERLEŞME VE KURUM TELEFONLARI', $bolumBaslik, ['spaceAfter' => 60]);
            $tTablo = $section->addTable($tabloStil);
            $tTablo->addRow();
            foreach ([['Kurum / Birim', 4200], ['Telefon', 1800], ['Açıklama', 3600]] as [$h, $w]) {
                $tTablo->addCell($w, ['bgColor' => 'F3F4F6'])->addText($h, $kalin, ['spaceAfter' => 0]);
            }
            foreach ($plan->acil_telefonlar as $tel) {
                $tTablo->addRow();
                $tTablo->addCell(4200)->addText((string) ($tel['kurum'] ?? '—'), [], ['spaceAfter' => 0]);
                $tTablo->addCell(1800)->addText((string) ($tel['telefon'] ?? '—'), $kalin, ['spaceAfter' => 0]);
                $tTablo->addCell(3600)->addText((string) ($tel['aciklama'] ?? '—'), [], ['spaceAfter' => 0]);
            }
        }

        $section->addTextBreak(2);
        $imza = $section->addTable(['borderSize' => 0, 'cellMargin' => 60]);
        $imza->addRow();
        $imza->addCell(3200)->addText("HAZIRLAYAN (İGU / Sivil Savunma)\n".($plan->igu_adi ?: '........................')."\nİmza", ['size' => 9], ['alignment' => Jc::CENTER]);
        $imza->addCell(3200)->addText("SİVİL SAVUNMA AMİRİ\n".($plan->sivil_savunma_amiri ?: '........................')."\nİmza", ['size' => 9], ['alignment' => Jc::CENTER]);
        $imza->addCell(3200)->addText("ONAYLAYAN (İŞVEREN / VEKİLİ)\n".($plan->isveren_adi ?: '........................')."\nKaşe / İmza", ['size' => 9], ['alignment' => Jc::CENTER]);

        $gecici = tempnam(sys_get_temp_dir(), 'mehse-ssp').'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($gecici);

        $ad = 'sivil-savunma-plani-'.Str::slug($firma?->unvan ?: 'firma').'-rev'.$plan->revizyon_no.'.docx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }
}
