<?php

namespace App\Support;

use App\Models\KaldirmaPlani;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Düzenlenebilir MS Word (.docx) Kaldırma Operasyonu Metot Beyanı + F01–F06 Paketi üreticisi.
 *
 * Ana yüklenici / müşteri onay süreçlerinde doğrudan düzenlenebilir kurumsal çıktı verir.
 */
class KaldirmaPlaniWordUretici
{
    public static function docxIcerik(KaldirmaPlani $plan): string
    {
        $plan->loadMissing(['firma.igu', 'ekipman']);
        $hesap = $plan->hesapOzeti();
        $ek = $plan->ekVeriler();
        $firma = $plan->firma;
        $yd = $ek['yuk_degerlendirme'];
        $akListe = $ek['aksesuar_sicili'];
        $vincKontrol = $ek['vinc_kontrol'];
        $ms = $ek['metot_beyani'];
        $sepet = $ek['personel_sepeti'];
        $kl = is_array($plan->kontrol_listesi) ? $plan->kontrol_listesi : [];
        $imz = array_merge([
            'operator_ad' => '',
            'operator_belge' => '',
            'isaretci_ad' => '',
            'sorumlu_ad' => '',
            'igu_ad' => '',
            'isveren_ad' => '',
        ], is_array($plan->imzalar) ? $plan->imzalar : []);
        $sapan = $hesap['sapan'] ?? [];

        Settings::setOutputEscapingEnabled(true);

        $word = new PhpWord;
        $word->setDefaultFontName('Calibri');
        $word->setDefaultFontSize(10);

        $lacivert = '0F294A';
        $acikGri = 'F1F5F9';
        $kenar = 'CBD5E1';

        $tabloStil = [
            'borderSize' => 6,
            'borderColor' => $kenar,
            'cellMarginTop' => 60,
            'cellMarginBottom' => 60,
            'cellMarginLeft' => 100,
            'cellMarginRight' => 100,
            'width' => 100 * 50,
            'unit' => 'pct',
        ];
        $word->addTableStyle('MehseTablo', $tabloStil);

        $baslikFont = ['bold' => true, 'size' => 14, 'color' => $lacivert];
        $bolumFont = ['bold' => true, 'size' => 11, 'color' => 'FFFFFF'];
        $thFont = ['bold' => true, 'size' => 9.5, 'color' => $lacivert];
        $etFont = ['bold' => true, 'size' => 9.5, 'color' => '334155'];
        $metinFont = ['size' => 9.5, 'color' => '1E293B'];
        $kucukFont = ['size' => 8.5, 'color' => '64748B'];

        $bolumEkle = function ($sec, string $baslik) use ($lacivert, $bolumFont): void {
            $sec->addTextBreak(0);
            $t = $sec->addTable(['width' => 100 * 50, 'unit' => 'pct', 'cellMarginTop' => 70, 'cellMarginBottom' => 70, 'cellMarginLeft' => 120]);
            $t->addRow();
            $t->addCell(9600, ['bgColor' => $lacivert])->addText($baslik, $bolumFont, ['spaceAfter' => 0]);
        };

        $vincTipiAd = KaldirmaPlani::VINC_TIPLERI[$plan->vinc_tipi] ?? $plan->vinc_tipi;
        $sapanTipiAd = KaldirmaPlani::SAPAN_TIPLERI[$sapan['tip'] ?? ''] ?? ($sapan['tip'] ?? '—');
        $durumAd = KaldirmaPlani::DURUMLAR[$plan->durum] ?? $plan->durum;
        $sinifAd = ($hesap['kaldirma_sinifi'] ?? 'standart') === 'kritik' ? 'KRİTİK KALDIRMA' : 'Standart Kaldırma';
        $iletisimAd = KaldirmaPlani::ILETISIM_YONTEMLERI[$ms['iletisim_yontemi'] ?? ''] ?? 'Telsiz + El İşaretleri';
        $yukSekliAd = KaldirmaPlani::YUK_SEKILLERI[$yd['yuk_sekli'] ?? 'kutu_dikdortgen'] ?? 'Standart Kutu';
        $cogAd = KaldirmaPlani::AGIRLIK_MERKEZI_SECENEKLERI[$yd['agirlik_merkezi'] ?? 'simetrik'] ?? 'Simetrik';
        $zeminAd = KaldirmaPlani::ZEMIN_TIPLERI[$yd['zemin_tipi'] ?? 'beton'] ?? 'Beton';

        // === BÖLÜM 1: METOT BEYANI ===
        $sec = $word->addSection(['marginTop' => 700, 'marginBottom' => 700, 'marginLeft' => 750, 'marginRight' => 750]);

        $sec->addText('KALDIRMA OPERASYONU METOT BEYANI VE PLAN PAKETİ', $baslikFont, ['alignment' => Jc::CENTER, 'spaceAfter' => 60]);
        $sec->addText(
            'Belge No: '.$plan->belgeNo().'  |  Tarih: '.($plan->plan_tarihi?->format('d.m.Y') ?? '—').'  |  Durum: '.$durumAd.'  |  Sınıf: '.$sinifAd,
            $kucukFont,
            ['alignment' => Jc::CENTER, 'spaceAfter' => 160]
        );

        $kunye = $sec->addTable('MehseTablo');
        $kunye->addRow();
        $kunye->addCell(2100, ['bgColor' => $acikGri])->addText('İşyeri / Firma', $etFont);
        $kunye->addCell(2700)->addText((string) ($firma?->unvan ?: '—'), $metinFont);
        $kunye->addCell(2100, ['bgColor' => $acikGri])->addText('Operasyon / Plan Adı', $etFont);
        $kunye->addCell(2700)->addText((string) $plan->plan_adi, ['bold' => true, 'size' => 9.5]);
        $kunye->addRow();
        $kunye->addCell(2100, ['bgColor' => $acikGri])->addText('Çalışma Alanı', $etFont);
        $kunye->addCell(2700)->addText((string) ($plan->calisma_alani ?: '—'), $metinFont);
        $kunye->addCell(2100, ['bgColor' => $acikGri])->addText('Vinç Tipi / Adı', $etFont);
        $kunye->addCell(2700)->addText($vincTipiAd.($plan->vinc_adi ? ' — '.$plan->vinc_adi : ''), $metinFont);
        $kunye->addRow();
        $kunye->addCell(2100, ['bgColor' => $acikGri])->addText('Atanmış Kişi (AP)', $etFont);
        $kunye->addCell(2700)->addText((string) ($ms['atanmis_kisi_ad'] ?: ($imz['sorumlu_ad'] ?: '—')), $metinFont);
        $kunye->addCell(2100, ['bgColor' => $acikGri])->addText('Doluluk Oranı & Risk', $etFont);
        $kunye->addCell(2700)->addText(
            '%'.number_format((float) $hesap['doluluk_orani'], 1, ',', '.').' — '.$hesap['risk_etiketi'],
            ['bold' => true, 'size' => 9.5, 'color' => $hesap['risk_seviyesi'] === 'kirmizi' ? 'B91C1C' : ($hesap['risk_seviyesi'] === 'sari' ? 'B45309' : '15803D')]
        );

        $bolumEkle($sec, '1.0 AMAÇ VE 2.0 KAPSAM');
        $sec->addText('1.0 Amaç: '.($ms['amac'] ?? ''), $metinFont, ['spaceBefore' => 80, 'spaceAfter' => 80]);
        $sec->addText('2.0 Kapsam: '.($ms['kapsam'] ?? ''), $metinFont, ['spaceAfter' => 80]);

        $bolumEkle($sec, '3.0 YASAL MEVZUAT VE TEKNİK REFERANSLAR');
        foreach (KaldirmaPlani::YASAL_REFERANSLAR as $ref) {
            $sec->addListItem($ref, 0, $metinFont, null, ['spaceAfter' => 30]);
        }

        $bolumEkle($sec, '4.0 GÖREV, YETKİ VE SORUMLULUKLAR');
        $roller = $sec->addTable('MehseTablo');
        $roller->addRow();
        $roller->addCell(2400, ['bgColor' => $acikGri])->addText('Görev / Rol', $thFont);
        $roller->addCell(2200, ['bgColor' => $acikGri])->addText('Atanan Personel', $thFont);
        $roller->addCell(5000, ['bgColor' => $acikGri])->addText('Emniyet Sorumlulukları', $thFont);
        $rolSatirlari = [
            ['Atanmış Kişi (Appointed Person)', $ms['atanmis_kisi_ad'] ?: ($imz['sorumlu_ad'] ?: '—'), 'Kaldırma planını hazırlar, vinç/sapan kapasitelerini ve zemin koşullarını doğrular; kritik kaldırma onayını verir.'],
            ['Kaldırma Sorumlusu (Lift Supervisor)', $imz['sorumlu_ad'] ?: '—', 'Sahadaki uygulamayı plana uygun yönetir, işbaşı konuşmasını yapar; güvensiz koşulda işi durdurur.'],
            ['Vinç Operatörü', ($imz['operator_ad'] ?: '—').(! empty($imz['operator_belge']) ? ' ('.$imz['operator_belge'].')' : ''), 'F02 mekanik/LMI kontrollerini yapar, yalnızca yetkili işaretçinin komutlarına uyar.'],
            ['İşaretçi / Sapan Bağlayıcı (Rigger)', $imz['isaretci_ad'] ?: '—', 'F03 sertifikalı aksesuarları seçer, yükü dengeli bağlar, kılavuz halatları ve iletişimi yönetir.'],
            ['İSG Uzmanı (İGU) & İşveren Vekili', ($imz['igu_ad'] ?: '—').' / '.($imz['isveren_ad'] ?: '—'), 'Mevzuat, periyodik vize ve saha bariyer kontrollerini denetler; iş izni onayını sağlar.'],
        ];
        foreach ($rolSatirlari as [$rAd, $pAd, $gorev]) {
            $roller->addRow();
            $roller->addCell(2400)->addText($rAd, $etFont);
            $roller->addCell(2200)->addText((string) $pAd, $metinFont);
            $roller->addCell(5000)->addText($gorev, $metinFont);
        }

        $bolumEkle($sec, '5.0 İLETİŞİM PROTOKOLÜ VE ADIM ADIM UYGULAMA PROSEDÜRÜ');
        $sec->addText('İletişim Yöntemi: '.$iletisimAd.(! empty($ms['telsiz_kanali']) ? ' · Telsiz Kanalı: '.$ms['telsiz_kanali'] : ''), $etFont, ['spaceBefore' => 80, 'spaceAfter' => 60]);
        foreach (preg_split('/\r?\n/', (string) ($ms['uygulama_adimlari'] ?? '')) ?: [] as $satir) {
            if (trim($satir) !== '') {
                $sec->addText(trim($satir), $metinFont, ['spaceAfter' => 40]);
            }
        }

        $bolumEkle($sec, '6.0 ACİL DURUM VE KURTARMA PROSEDÜRÜ');
        $sec->addText((string) ($ms['acil_durum_plani'] ?? ''), $metinFont, ['spaceBefore' => 80, 'spaceAfter' => 80]);

        // === BÖLÜM 2: F06 YÜK & KALDIRMA DEĞERLENDİRME FORMU ===
        $sec->addPageBreak();
        $bolumEkle($sec, 'EK F06 — YÜK & KALDIRMA DEĞERLENDİRME FORMU (LIFT EVALUATION)');
        $f06 = $sec->addTable('MehseTablo');
        $f06Satir = [
            ['Yük Tanımı & Şekli', ($plan->yuk_tanimi ?: '—').' · '.$yukSekliAd, 'Yük Boyutları (U×G×Y)', (filled($yd['uzunluk_m'] ?? null) ? number_format((float) $yd['uzunluk_m'], 1, ',', '.').' m' : '—').' × '.(filled($yd['genislik_m'] ?? null) ? number_format((float) $yd['genislik_m'], 1, ',', '.').' m' : '—').' × '.(filled($yd['yukseklik_m'] ?? null) ? number_format((float) $yd['yukseklik_m'], 1, ',', '.').' m' : '—')],
            ['Şekil / Özel Tarif', ($yd['yuk_tarifi'] ?? '') ?: '—', 'Keskin Kenar / Ped', ! empty($yd['keskin_kenar']) ? 'EVET — Sapan koruyucu / köşe pedi zorunludur' : 'Yok'],
            ['Net Yük / Dara', number_format($hesap['yuk_agirligi_kg'], 0, ',', '.').' kg + '.number_format($hesap['dara_agirligi_kg'], 0, ',', '.').' kg', 'Toplam Brüt Yük', number_format($hesap['toplam_yuk_kg'], 0, ',', '.').' kg'],
            ['Vinç Kapasitesi (Etkin R)', number_format($hesap['vinc_kapasitesi_kg'], 0, ',', '.').' kg', 'Doluluk Oranı', '%'.number_format($hesap['doluluk_orani'], 1, ',', '.').' (Maks. İzinli: %'.(int) $hesap['maks_izinli_doluluk'].')'],
            ['Alış / Bırakış / Etkin R', 'R1='.($yd['alis_yaricapi_m'] ?: $plan->calisma_yaricapi_m).' m · R2='.($yd['birakis_yaricapi_m'] ?: $plan->calisma_yaricapi_m).' m · Etkin R='.number_format((float) $hesap['etkin_yaricap_m'], 1, ',', '.').' m', 'Bom (L) / Yükseklik (H)', 'L='.number_format((float) $plan->bom_uzunlugu_m, 1, ',', '.').' m · H='.number_format((float) $plan->kaldirma_yuksekligi_m, 1, ',', '.').' m'.($hesap['bom_acisi_derece'] !== null ? ' · Açı='.number_format($hesap['bom_acisi_derece'], 1, ',', '.').'°' : '')],
            ['Ağırlık Merkezi (COG)', $cogAd.(! empty($yd['cog_notu']) ? ' — '.$yd['cog_notu'] : ''), 'Kaldırma Noktası', (int) ($yd['kaldirma_noktasi_adedi'] ?? 4).' adet'],
            ['Zemin Tipi', $zeminAd, 'Takoz / Dağıtıcı Plaka', $yd['takoz_plaka_ebat'] ?: 'Standart vinç takozu'],
            ['Ana Sapan Hesabı', $sapanTipiAd.' · '.($sapan['kol_sayisi'] ?? 2).' kol / '.($sapan['sapan_acisi_derece'] ?? 45).'° (M='.number_format((float) ($sapan['aci_katsayisi'] ?? 1), 1, ',', '.').')', 'Etkin Sapan WLL', number_format((float) ($sapan['etkin_kapasite_kg'] ?? 0), 0, ',', '.').' kg (%'.number_format((float) ($sapan['sapan_doluluk_orani'] ?? 0), 1, ',', '.').')'.(! empty($sapan['onerilen_wll_metin']) ? ' · Öneri: '.$sapan['onerilen_wll_metin'] : '')],
        ];
        foreach ($f06Satir as [$k1, $v1, $k2, $v2]) {
            $f06->addRow();
            $f06->addCell(2000, ['bgColor' => $acikGri])->addText($k1, $etFont);
            $f06->addCell(2800)->addText((string) $v1, $metinFont);
            $f06->addCell(2000, ['bgColor' => $acikGri])->addText($k2, $etFont);
            $f06->addCell(2800)->addText((string) $v2, $metinFont);
        }

        if (! empty($hesap['kritik_nedenler'])) {
            $sec->addText('Kritik Kaldırma Gerekçeleri: '.implode(' · ', $hesap['kritik_nedenler']), ['bold' => true, 'size' => 9.5, 'color' => 'B45309'], ['spaceBefore' => 80]);
        }
        foreach ($hesap['uyarilar'] as $u) {
            $sec->addText(
                ($u['seviye'] === 'kirmizi' ? 'UYARI / ENGEL: ' : 'DİKKAT: ').$u['mesaj'],
                ['bold' => true, 'size' => 9, 'color' => $u['seviye'] === 'kirmizi' ? 'B91C1C' : 'B45309'],
                ['spaceBefore' => 40]
            );
        }

        // Yük Diyagramı (Load Chart) tablosu
        $diyagram = is_array($ek['yuk_diyagrami'] ?? null) ? $ek['yuk_diyagrami'] : [];
        if (count($diyagram) > 0) {
            $sec->addText('Kaldırma Grafiği / Yük Diyagramı Değerleri ('.($plan->vinc_tipi === 'makasli_platform' ? 'Yükseklik H → Kapasite' : 'Yarıçap R → Kapasite').'):', $etFont, ['spaceBefore' => 90, 'spaceAfter' => 40]);
            $dgT = $sec->addTable('MehseTablo');
            $dgT->addRow();
            $dgT->addCell(2400, ['bgColor' => $acikGri])->addText($plan->vinc_tipi === 'makasli_platform' ? 'Yükseklik H (m)' : 'Yarıçap R (m)', $thFont);
            foreach ($diyagram as $n) {
                $dgT->addCell(1200, ['bgColor' => $acikGri])->addText(number_format((float) ($n['yaricap_m'] ?? 0), 1, ',', '.').' m', $thFont, ['alignment' => Jc::CENTER]);
            }
            $dgT->addRow();
            $dgT->addCell(2400, ['bgColor' => $acikGri])->addText('Kapasite (kg)', $thFont);
            foreach ($diyagram as $n) {
                $dgT->addCell(1200)->addText(number_format((float) ($n['kapasite_kg'] ?? 0), 0, ',', '.').' kg', $metinFont, ['alignment' => Jc::CENTER]);
            }
        }

        // === EK F01: VİNÇ MUAYENE ÖZETİ ===
        $bolumEkle($sec, 'EK F01 — VİNÇ VE PERİYODİK MUAYENE ÖZETİ');
        $f01 = $sec->addTable('MehseTablo');
        $f01->addRow();
        foreach (['Vinç Tipi', 'Marka / Model', 'Seri No / Plaka', 'Vize Bitiş Tarihi', 'Vize Durumu'] as $h) {
            $f01->addCell(1920, ['bgColor' => $acikGri])->addText($h, $thFont);
        }
        $f01->addRow();
        $f01->addCell(1920)->addText($vincTipiAd, $metinFont);
        $f01->addCell(1920)->addText((string) ($plan->vinc_adi ?: 'Belirtilmedi / Doldurulmadı'), $metinFont);
        $f01->addCell(1920)->addText((string) ($plan->vinc_seri_no ?: 'Belirtilmedi / Doldurulmadı'), $metinFont);
        $f01->addCell(1920)->addText($plan->vinc_vize_tarihi?->format('d.m.Y') ?? 'Belirtilmedi / Doldurulmadı', $metinFont);
        $f01->addCell(1920)->addText(in_array($plan->vinc_vize_durumu, ['dolmus', 'uygun_degil'], true) ? 'GEÇERSİZ / DOLMUŞ' : ($plan->vinc_vize_durumu === 'yaklasan' ? 'Yaklaşıyor' : ($plan->vinc_vize_tarihi ? 'Geçerli' : 'Doğrulanmadı')), $etFont);

        $fotoYol = $ek['ekipman_foto_yolu'] ?? null;
        if (is_string($fotoYol) && str_starts_with($fotoYol, 'kaldirma-plani-foto/') && Storage::disk('public')->exists($fotoYol)) {
            $tamYol = Storage::disk('public')->path($fotoYol);
            $ext = strtolower(pathinfo($tamYol, PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png'], true) && is_file($tamYol)) {
                $sec->addText('Saha / Ekipman Referans Fotoğrafı:', $etFont, ['spaceBefore' => 80, 'spaceAfter' => 40]);
                $sec->addImage($tamYol, ['width' => 230, 'alignment' => Jc::CENTER]);
            }
        }

        // === EK F02: VİNÇ KONTROL LİSTESİ ===
        $bolumEkle($sec, 'EK F02 — VİNÇ OPERASYON ÖNCESİ MEKANİK & EMNİYET KONTROL LİSTESİ');
        $f02 = $sec->addTable('MehseTablo');
        $f02->addRow();
        $f02->addCell(8000, ['bgColor' => $acikGri])->addText('Kontrol Maddesi', $thFont);
        $f02->addCell(1600, ['bgColor' => $acikGri])->addText('Durum', $thFont);
        foreach (KaldirmaPlani::VINC_KONTROL_MADDELERI as $k => $metin) {
            $d = $vincKontrol[$k] ?? 'uygun';
            $f02->addRow();
            $f02->addCell(8000)->addText($metin, $metinFont);
            $f02->addCell(1600)->addText($d === 'uygun' ? 'Uygun' : ($d === 'uygun_degil' ? 'UYGUN DEĞİL' : 'Muaf'), ['bold' => true, 'size' => 9, 'color' => $d === 'uygun' ? '15803D' : ($d === 'uygun_degil' ? 'B91C1C' : '64748B')]);
        }

        // === EK F03: AKSESUAR SİCİLİ ===
        $bolumEkle($sec, 'EK F03 — KALDIRMA AKSESUAR SİCİLİ (RIGGING REGISTER)');
        $f03 = $sec->addTable('MehseTablo');
        $f03->addRow();
        foreach (['Aksesuar Türü', 'Etiket / Seri No', 'WLL (kg)', 'Renk Kodu', 'Vize Tarihi', 'Durum'] as $h) {
            $f03->addCell(1600, ['bgColor' => $acikGri])->addText($h, $thFont);
        }
        $satirlar = count($akListe) > 0 ? $akListe : [[
            'tur' => 'bez_sapan',
            'etiket_no' => 'Ana Sapan ('.($sapan['kol_sayisi'] ?? 2).' kol / '.($sapan['sapan_acisi_derece'] ?? 45).'°)',
            'wll_kg' => $sapan['tek_kol_wll_kg'] ?? 0,
            'renk_kodu' => '—',
            'vize_tarihi' => null,
            'durum' => 'uygun',
        ]];
        foreach ($satirlar as $ak) {
            $f03->addRow();
            $f03->addCell(1600)->addText(KaldirmaPlani::AKSESUAR_TURLERI[$ak['tur'] ?? ''] ?? (string) ($ak['tur'] ?? '—'), $metinFont);
            $f03->addCell(1600)->addText((string) (($ak['etiket_no'] ?? '') ?: '—'), $metinFont);
            $f03->addCell(1600)->addText(! empty($ak['wll_kg']) ? number_format((float) $ak['wll_kg'], 0, ',', '.').' kg' : '—', $metinFont);
            $f03->addCell(1600)->addText((string) (($ak['renk_kodu'] ?? '') ?: '—'), $metinFont);
            $f03->addCell(1600)->addText(! empty($ak['vize_tarihi']) ? Carbon::parse((string) $ak['vize_tarihi'])->format('d.m.Y') : '—', $metinFont);
            $f03->addCell(1600)->addText(($ak['durum'] ?? 'uygun') === 'uygun' ? 'Uygun' : 'UYGUN DEĞİL', $etFont);
        }
        if (! empty($yd['keskin_kenar'])) {
            $sec->addText('F03 ZORUNLU AKSESUAR: Yük üzerinde keskin kenar bulunduğundan sapan koruyucu / köşe pedi zorunludur (TS EN 1492).', ['bold' => true, 'size' => 9, 'color' => 'B45309'], ['spaceBefore' => 60]);
        }

        // === SAHA ÖN KONTROL LİSTESİ ===
        $bolumEkle($sec, 'SAHA ÖN KONTROL LİSTESİ (Rüzgar: '.(filled($kl['ruzgar_hizi_ms'] ?? null) ? $kl['ruzgar_hizi_ms'].' m/s' : 'Ölçülmedi').')');
        $saha = $sec->addTable('MehseTablo');
        foreach (KaldirmaPlani::KONTROL_MADDELERI as $k => $metin) {
            $d = $kl[$k] ?? 'uygun';
            $saha->addRow();
            $saha->addCell(8000)->addText($metin, $metinFont);
            $saha->addCell(1600)->addText($d === 'uygun' ? 'Uygun' : ($d === 'uygun_degil' ? 'UYGUN DEĞİL' : 'Muaf'), ['bold' => true, 'size' => 9, 'color' => $d === 'uygun' ? '15803D' : ($d === 'uygun_degil' ? 'B91C1C' : '64748B')]);
        }

        // === OPSİYONEL F04 & F05 PERSONEL SEPETİ ===
        if (! empty($sepet['aktif'])) {
            $sec->addPageBreak();
            $bolumEkle($sec, 'EK F04 & F05 — PERSONEL SEPETİ (MAN BASKET) İZNİ VE KONTROL LİSTESİ');
            if ($hesap['kaldirma_yasak'] || ! empty($hesap['sepet_kapasite_engel'])) {
                $sec->addText(
                    'ONAYLANAMAZ — KALDIRMA YAPILAMAZ (ENGEL MEVCUT): Doluluk oranı %'.number_format($hesap['doluluk_orani'], 1, ',', '.').' (> %'.(int) $hesap['maks_izinli_doluluk'].'). F04 nihai onayı kilitlidir!',
                    ['bold' => true, 'size' => 10, 'color' => 'B91C1C'],
                    ['spaceBefore' => 80, 'spaceAfter' => 60]
                );
            }
            $sec->addText('Sepet Seri No: '.($sepet['sepet_seri_no'] ?: 'Belirtilmedi / Doldurulmadı').' · Sepet Ağırlığı: '.number_format((float) ($sepet['sepet_agirligi_kg'] ?? 0), 0, ',', '.').' kg · Maks. Kişi: '.(int) ($sepet['kisi_sayisi'] ?? 2), $etFont, ['spaceBefore' => 80]);
            $sec->addText('Kurtarma Planı: '.($sepet['kurtarma_plani'] ?: 'Belirtilmedi / Doldurulmadı'), $metinFont, ['spaceAfter' => 80]);
            $etkinSepet = ! empty($hesap['sepet_kontroller_etkin']) ? $hesap['sepet_kontroller_etkin'] : ($sepet['kontroller'] ?? []);
            $f05 = $sec->addTable('MehseTablo');
            foreach (KaldirmaPlani::SEPET_KONTROL_MADDELERI as $k => $metin) {
                $d = $etkinSepet[$k] ?? 'uygun';
                $engel = ($k === 'kapasite_elli' && ! empty($hesap['sepet_kapasite_engel'])) || ($k === 'ruzgar_yedi' && ! empty($hesap['sepet_ruzgar_engel']));
                $f05->addRow();
                $f05->addCell(7800)->addText($metin, $metinFont);
                $f05->addCell(1800)->addText($engel ? 'UYGUN DEĞİL / ENGEL' : ($d === 'uygun' ? 'Uygun' : 'UYGUN DEĞİL'), ['bold' => true, 'size' => 9, 'color' => $d === 'uygun' ? '15803D' : 'B91C1C']);
            }
        }

        // === İMZALAR ===
        $bolumEkle($sec, 'OPERASYON ONAY VE İMZALAR');
        $imzaT = $sec->addTable('MehseTablo');
        $imzaT->addRow();
        foreach (['Vinç Operatörü', 'İşaretçi / Sapan Bağlayıcı', 'Kaldırma Sorumlusu / AP', 'İSG Uzmanı (İGU)', 'İşveren / Şantiye Şefi'] as $r) {
            $imzaT->addCell(1920, ['bgColor' => $acikGri])->addText($r, $thFont, ['alignment' => Jc::CENTER]);
        }
        $imzaT->addRow(900);
        foreach ([
            ($imz['operator_ad'] ?: '..................').(! empty($imz['operator_belge']) ? "\nBelge: ".$imz['operator_belge'] : ''),
            $imz['isaretci_ad'] ?: '..................',
            $imz['sorumlu_ad'] ?: '..................',
            $imz['igu_ad'] ?: ($firma?->igu?->ad_soyad ?: '..................'),
            $imz['isveren_ad'] ?: ($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '..................')),
        ] as $ad) {
            $imzaT->addCell(1920)->addText((string) $ad."\n\nİmza: ____________", $metinFont, ['alignment' => Jc::CENTER]);
        }

        $sec->addText($plan->belgeNo().' · SHA-256: '.strtoupper($plan->belgeHash()), $kucukFont, ['alignment' => Jc::RIGHT, 'spaceBefore' => 120]);

        $tmp = tempnam(sys_get_temp_dir(), 'mehse_kld_');
        try {
            IOFactory::createWriter($word, 'Word2007')->save($tmp);

            return (string) file_get_contents($tmp);
        } finally {
            if (is_string($tmp) && is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    public static function docx(KaldirmaPlani $plan): StreamedResponse
    {
        $bytes = self::docxIcerik($plan);
        $ad = 'kaldirma-metot-beyani-'.Str::slug($plan->firma?->unvan ?: 'firma').'-'.Str::slug($plan->belgeNo()).'.docx';

        return response()->streamDownload(
            fn () => print ($bytes),
            $ad,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']
        );
    }
}
