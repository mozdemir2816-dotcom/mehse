<?php

namespace App\Support;

use App\Models\AcilDurumPlani;
use Illuminate\Support\Carbon;

/**
 * Acil Durum Planı belgesinin (FOM MAKİNA ADEP düzeni) tüm değerleri —
 * PDF (`pdf/acil-durum-plani`) ve Word (`AcilDurumBelgeWord`) aynı diziyi
 * kullanır, böylece iki çıktı birbirinden sapmaz. Boş bırakılan işyerine
 * özgü bilgiler `null` döner; görünüm bunları noktalı satır olarak basar.
 */
class AcilDurumBelgeVerisi
{
    public static function hazirla(AcilDurumPlani $plan): array
    {
        $plan->loadMissing('firma.igu', 'firma.user');
        $firma = $plan->firma;
        $u = AcilDurumHazirlik::sablonlaTamamla(array_replace(AcilDurumHazirlik::varsayilan(), $plan->uygulama ?? []), $firma?->user);
        $dolu = fn ($x) => filled($x) ? trim((string) $x) : null;
        $tarih = fn ($t) => $t ? Carbon::parse($t)->format('d.m.Y') : null;

        // Hazırlayan (Md.12/1-b): firmaya atanmış İGU, yoksa hesap sahibi.
        $hesap = $firma?->user;
        $igu = $firma?->igu;
        $hazirlayan = [
            'ad' => $igu?->ad_soyad ?: $hesap?->name,
            'unvan' => $igu ? $igu->unvan : ($hesap?->unvan ? $hesap->unvanEtiketi() : null),
            'kase' => $igu?->kase_gorseli ?: $hesap?->kase_gorseli,
            'imza' => $igu?->imza_gorseli ?: $hesap?->imza_gorseli,
        ];

        $isveren = $dolu($firma?->isveren_ad);
        $isverenVekili = $dolu($firma?->isveren_vekili);

        // "Rev.01 — 01.01.2027" veya "Rev.01" gibi revizyon bilgisinden no + tarih ayrılır.
        $revizyon = $dolu($plan->revizyon_no);
        $revizyonTarihi = $revizyon && preg_match('/\d{2}\.\d{2}\.\d{4}/', $revizyon, $m) ? $m[0] : null;
        $revizyonNoHam = $revizyon ? (trim(preg_replace('/[\s—–-]*\d{2}\.\d{2}\.\d{4}[\s—–-]*/u', ' ', $revizyon)) ?: null) : null;
        $revizyonNo = $revizyonNoHam !== null
            ? (preg_match('/^\d+$/', $revizyonNoHam) ? 'Rev.'.str_pad($revizyonNoHam, 2, '0', STR_PAD_LEFT) : $revizyonNoHam)
            : null;
        if ($revizyonNo !== null && $revizyonTarihi === null) {
            $revizyonTarihi = ($plan->updated_at ?? now())->format('d.m.Y');
        }

        $ekipler = $plan->ekipDetaylari(array_keys(config('isg.acil_durum.belge_ekipleri')));

        // Plandaki alan boşsa Atama Yazıları'ndaki son koordinatör görevlendirmesi.
        $atananKoordinator = $firma?->atamaYazilari()->where('rol_anahtari', 'acil_durum_koordinatoru')
            ->latest('tarih')->latest('id')->first()?->uyeler[0]['ad_soyad'] ?? null;

        $koordinator = [
            'ad' => $dolu($u['koordinator_ad']) ?? $dolu($atananKoordinator) ?? $isverenVekili ?? $isveren,
            'tel' => $dolu($u['koordinator_tel']),
            'vekil' => $dolu($u['koordinator_vekil']),
            'vekil_tel' => $dolu($u['koordinator_vekil_tel']),
        ];

        // EK-2 ↔ EK-4 telefon senkronizasyonu: koordinatör, işveren, EK-2 iletişim listesi ve
        // diğer ekiplerde kayıtlı olan lider/üye telefonları, EK-4'teki boş telefon satırlarına otomatik çekilir.
        $normAd = static function (?string $ad): string {
            $temiz = preg_replace('/\([^)]*\)/u', '', (string) $ad) ?? '';

            return mb_strtolower(preg_replace('/\s+/u', ' ', trim($temiz)) ?? '', 'UTF-8');
        };
        $telHaritasi = [];
        $telEkle = static function (?string $ad, ?string $tel) use (&$telHaritasi, $normAd): void {
            $k = $normAd($ad);
            $t = trim((string) $tel);
            if ($k !== '' && $t !== '' && $t !== '112') {
                $telHaritasi[$k] ??= $t;
            }
        };
        $telEkle($isveren, $dolu($u['isveren_tel']) ?? $dolu($firma?->telefon));
        $telEkle($isverenVekili, $dolu($u['isveren_vekili_tel']));
        $telEkle($koordinator['ad'], $koordinator['tel']);
        $telEkle($koordinator['vekil'], $koordinator['vekil_tel']);
        foreach ((array) ($u['iletisim'] ?? []) as $irt) {
            if (is_array($irt)) {
                $telEkle($irt['ad'] ?? null, $irt['telefon'] ?? null);
            }
        }
        foreach ($ekipler as $uyeListesi) {
            foreach ($uyeListesi as $uye) {
                $telEkle($uye['ad'] ?? null, $uye['telefon'] ?? null);
            }
        }
        foreach ($ekipler as $ekipAnahtar => $uyeListesi) {
            foreach ($uyeListesi as $idx => $uye) {
                if (blank($uye['telefon'] ?? null)) {
                    $bulunan = $telHaritasi[$normAd($uye['ad'] ?? null)] ?? null;
                    if ($bulunan !== null) {
                        $ekipler[$ekipAnahtar][$idx]['telefon'] = $bulunan;
                    }
                }
            }
        }

        $sektor = AcilDurumSektor::profil($u, $firma);
        foreach ($sektor['onlemler_atif'] as $konu => $cumle) {
            if (in_array($konu, $plan->konular ?? [], true)) {
                $sektor['onlemler'] = trim($sektor['onlemler'].' '.$cumle);
            }
        }

        $uygulanmayan = array_values(array_unique(array_merge(
            (array) ($plan->uygulanmayan_senaryolar ?? []),
            (array) ($u['uygulanmayan_senaryolar'] ?? []),
        )));

        $gosterilecekKonular = array_values(array_unique(array_merge(
            (array) ($plan->konular ?? []),
            $uygulanmayan,
        )));

        $senaryolar = collect(config('isg.acil_durum.konular'))
            ->whereIn('anahtar', $gosterilecekKonular)
            ->map(function (array $k) use ($sektor, $uygulanmayan) {
                $uygulanabilir = ! in_array($k['anahtar'], $uygulanmayan, true);
                $s = config('acil_durum_senaryolari.'.$k['anahtar'], []);
                $s['aciklama'] = $sektor['senaryo_aciklama'][$k['anahtar']] ?? $s['aciklama'] ?? null;
                $akis = resource_path('belge/acil-durum-akis/'.$k['anahtar'].'.png');

                return [
                    'anahtar' => $k['anahtar'],
                    'ad' => $k['ad'],
                    'uygulanabilir' => $uygulanabilir,
                    'aciklama' => $uygulanabilir ? ($s['aciklama'] ?? null) : null,
                    'mudahale' => $uygulanabilir ? ($s['mudahale'] ?? []) : [],
                    'olay_sonrasi' => $uygulanabilir ? ($s['olay_sonrasi'] ?? []) : [],
                    'ek' => $uygulanabilir ? [...($sektor['senaryo_ek'][$k['anahtar']] ?? []), ...($s['ek'] ?? [])] : [],
                    'akis' => $uygulanabilir && is_file($akis) ? $akis : null,
                ];
            })->values()->all();

        // Yapay zekâ ile üretilip uzmanca onaylanan özel senaryolar EK-1'in sonuna, sıradaki numarayla (02.11.2026).
        foreach (AcilDurumHazirlik::temizle(['ozel_senaryolar' => $u['ozel_senaryolar'] ?? []])['ozel_senaryolar'] as $o) {
            $senaryolar[] = [
                'anahtar' => $o['anahtar'],
                'ad' => $o['ad'],
                'aciklama' => $o['aciklama'],
                'mudahale' => $o['mudahale'],
                'olay_sonrasi' => $o['olay_sonrasi'],
                'ek' => collect(['onleyici', 'kkd'])->filter(fn ($k) => $o[$k])
                    ->map(fn ($k) => ['baslik' => GeminiAcilSenaryoUretici::LISTELER[$k], 'maddeler' => $o[$k]])->values()->all(),
                'akis' => null,
                'ozel' => true,
            ];
        }

        // Seçili konular + açıkça "uygulanamaz" işaretlenen konuların risk satırları.
        $riskKonuEsleme = config('isg.acil_durum.risk_konusu', []);
        $riskler = collect(AcilDurumKonuSecici::riskSatirlari($gosterilecekKonular))->map(function ($ad, $anahtar) use ($u, $uygulanmayan, $riskKonuEsleme) {
            $konuAnahtari = $riskKonuEsleme[$anahtar] ?? $anahtar;
            $uygulanabilir = ! in_array($konuAnahtari, $uygulanmayan, true);
            $puan = collect(config('isg.acil_durum.risk_kolonlari'))->keys()
                ->mapWithKeys(fn ($k) => [$k => $uygulanabilir ? ($u['risk_puanlari'][$anahtar][$k] ?? null) : null])->all();
            $girilen = array_filter($puan);

            return [
                'anahtar' => $anahtar,
                'ad' => $ad,
                'uygulanabilir' => $uygulanabilir,
                'puan' => $puan,
                'toplam' => $uygulanabilir && $girilen ? array_sum($girilen) : null,
            ];
        })->values()->all();

        // EK-2 iç iletişim: işveren, vekil, koordinatör, ardından ekip görevlileri.
        $icIletisim = [
            ['rol' => 'İŞVEREN', 'ad' => $isveren, 'tel' => $dolu($u['isveren_tel']) ?? $dolu($firma?->telefon)],
            ['rol' => 'İŞVEREN VEKİLİ', 'ad' => $isverenVekili, 'tel' => $dolu($u['isveren_vekili_tel'])],
            ['rol' => 'KOORDİNATÖR', 'ad' => $koordinator['ad'].($koordinator['vekil'] ? ' / Vekili: '.$koordinator['vekil'] : ''),
                'tel' => implode(' / ', array_filter([$koordinator['tel'], $koordinator['vekil_tel']])) ?: null],
        ];
        foreach (config('isg.acil_durum.belge_ekipleri') as $anahtar => $ekip) {
            foreach ($ekipler[$anahtar] ?? [] as $uye) {
                $icIletisim[] = ['rol' => $ekip['ad'], 'ad' => $uye['ad'].($uye['yedek'] ? ' (yedek)' : ''), 'tel' => $dolu($uye['telefon'])];
            }
        }

        // En yakın hastane: plan ekranındaki alanlar, boşsa acil iletişim
        // listesinde adı "hastane" geçen ilk kayıt (o kayıt ayrıca tekrar edilmez).
        $listeHastane = collect($u['iletisim'] ?? [])->first(fn ($i) => str_contains(mb_strtolower((string) ($i['ad'] ?? ''), 'UTF-8'), 'hastane'));
        $hastaneAd = $dolu($u['hastane_ad']) ?? $dolu($listeHastane['ad'] ?? null);
        $hastaneTel = $dolu($u['hastane_tel']) ?? $dolu($listeHastane['telefon'] ?? null);

        $disIletisim = collect(config('isg.acil_durum.dis_iletisim'))
            ->map(fn ($tel, $birim) => ['birim' => $birim, 'tel' => $tel, 'aciklama' => null])->values()->all();
        array_splice($disIletisim, 9, 0, [[
            'birim' => 'EN YAKIN HASTANE', 'tel' => $hastaneTel, 'aciklama' => $hastaneAd, 'doldurulacak' => true,
        ]]);
        foreach ($u['iletisim'] ?? [] as $i) {
            $ayniHastane = ($hastaneAd && trim((string) ($i['ad'] ?? '')) === $hastaneAd) || ($hastaneTel && trim((string) ($i['telefon'] ?? '')) === $hastaneTel);
            if (trim((string) ($i['telefon'] ?? '')) !== '112' && filled($i['ad'] ?? null) && ! $ayniHastane) {
                $disIletisim[] = ['birim' => mb_strtoupper(str_replace('i', 'İ', $i['ad']), 'UTF-8'), 'tel' => $dolu($i['telefon'] ?? null), 'aciklama' => $dolu($i['aciklama'] ?? null)];
            }
        }

        $cevresel = collect(config('isg.acil_durum.cevresel_riskler'))->map(fn ($r, $i) => [
            ...$r,
            'durum' => $u['cevresel_riskler'][$i]['durum'] ?? '',
            'not' => $dolu($u['cevresel_riskler'][$i]['not'] ?? null),
        ]);
        // Sahada VAR / YOK işaretlendiyse yalnız doğrulanmış satırlar basılır; hiçbiri işaretlenmediyse
        // boş kontrol listesi (elle doldurulacak) olarak kalır (01.11.2026).
        $cevreselDogrulandi = $cevresel->contains(fn ($r) => in_array($r['durum'], ['var', 'yok'], true));
        if ($cevreselDogrulandi) {
            $cevresel = $cevresel->filter(fn ($r) => in_array($r['durum'], ['var', 'yok'], true));
        }
        $cevresel = $cevresel->values()->all();

        // EK-3 KKD: planda seçili faaliyetler, yoksa firmanın risk analizi / ekipman / kimyasal verisinden;
        // hiç veri yoksa tüm sütunlar. Seçili sütunlarda hiç "D" almayan KKD satırı basılmaz.
        $matris = config('isg.acil_durum.kkd_matrisi');
        $faaliyetler = $u['kkd_faaliyetler'] ?: ($firma ? AcilDurumKonuSecici::kkdFaaliyetleri($firma) : null) ?: $matris['faaliyetler'];
        $sutunlar = array_keys(array_intersect($matris['faaliyetler'], $faaliyetler));
        $kkd = [
            'faaliyetler' => array_values(array_intersect($matris['faaliyetler'], $faaliyetler)),
            'kkd' => collect($matris['kkd'])
                ->map(fn ($isaret) => implode('', array_map(fn ($i) => $isaret[$i] ?? '0', $sutunlar)))
                ->filter(fn ($isaret) => str_contains($isaret, '1'))->all(),
            'tum' => count($sutunlar) === count($matris['faaliyetler']),
        ];

        $makineler = $firma ? $firma->isEkipmanlari()->where('aktif', true)->pluck('ekipman_adi')
            ->countBy()->map(fn ($n, $ad) => $n > 1 ? "{$ad} ({$n})" : $ad)->values()->all() : [];
        $kimyasallar = $firma ? $firma->kimyasalUrunler()->pluck('urun_adi')->unique()->values()->all() : [];

        $durumYazi = fn (string $d, string $not) => match ($d) {
            'var' => $not !== '' ? $not : null,
            'uygulanamaz' => 'İşyerinde bulunmuyor / uygulanamaz.',
            default => null,
        };

        $dogalgazDurumu = ($plan->dogalgaz_durumu && $plan->dogalgaz_durumu !== 'mevcut')
            ? $plan->dogalgaz_durumu
            : ($u['dogalgaz_durumu'] ?? $plan->dogalgaz_durumu ?? 'mevcut');
        $gazVanasiHam = trim((string) ($u['gaz_vanasi'] ?? ''));
        $gazVanasiYok = $gazVanasiHam === '' || (bool) preg_match(
            '/^(yok|hayır|bulunmamaktadır|bulunmuyor|kullanılmamaktadır|mevcut\s*değil|doğalgaz\s*\/?\s*lpg\s*(hattı\s*)?(ve\s*vanası\s*)?(yok|bulunmamaktadır|kullanılmamaktadır))\.?$/iu',
            $gazVanasiHam
        );
        $dogalgazYok = $dogalgazDurumu !== 'mevcut' || $gazVanasiYok;
        $dogalgazNotu = match (true) {
            $dogalgazDurumu === 'insaat_ilk_asama_yok' => 'İnşaatın mevcut aşamasında doğalgaz/LPG hattı bulunmamaktadır; tesisat devreye alındığında plan ve EK-7 krokisi revize edilecektir.',
            $dogalgazDurumu === 'kullanilmamaktadir' => 'İşyerinde doğalgaz/LPG hattı bulunmamakta ve kullanılmamaktadır.',
            $gazVanasiHam !== '' && $gazVanasiYok => 'Doğalgaz/LPG hattı ve vanası bulunmamaktadır.',
            default => null,
        };

        // Çelişki önleme (kesin kural): gaz_vanasi boş/yok ise VEYA dogalgaz_durumu != 'mevcut' ise
        // Bölüm 5.1 genel şablonundaki "doğalgaz/LPG vanası işaretlidir" ve "gaz kesilir" cümleleri
        // otomatik uyarlanır (Bölüm 5.1 ↔ Bölüm 5.2 tutarlılığı).
        if ($dogalgazYok) {
            $yeniSatir = $dogalgazDurumu === 'insaat_ilk_asama_yok'
                ? 'Elektrik ana şalteri işaretlidir; yeri ve kapatılması ekip üyelerine gösterilmiştir. İnşaatın mevcut aşamasında doğalgaz/LPG hattı bulunmamaktadır.'
                : 'Elektrik ana şalteri işaretlidir; yeri ve kapatılması ekip üyelerine gösterilmiştir. Doğalgaz/LPG hattı ve vanası bulunmamaktadır.';

            if (filled($u['onleyici_tedbirler'] ?? null)) {
                $u['onleyici_tedbirler'] = str_replace(
                    'Elektrik ana şalteri ve doğalgaz/LPG vanası işaretlidir; yeri ve kapatılması ekip üyelerine gösterilmiştir.',
                    $yeniSatir,
                    (string) $u['onleyici_tedbirler']
                );
            }
            if (filled($u['mudahale_yontemi'] ?? null)) {
                $u['mudahale_yontemi'] = str_replace(
                    '; elektrik ve gaz kesilir.',
                    '; elektrik enerjisi güvenli noktadan kesilir.',
                    (string) $u['mudahale_yontemi']
                );
            }
        }

        $santiyePanoDinamik = (bool) ($u['santiye_pano_dinamik'] ?? false);
        $enerjiTipiNotu = $dolu($u['enerji_tipi_notu'] ?? null) ?? $dolu($plan->enerji_tipi_notu);
        if ($santiyePanoDinamik && blank($enerjiTipiNotu)) {
            $enerjiTipiNotu = AcilDurumHazirlik::ENERJI_SANTIYE_SABLONU;
        }
        $ziyaretciPolitikasi = $dolu($u['ziyaretci_politikasi'] ?? null) ?? $dolu($plan->ziyaretci_politikasi);
        $toplanmaFazNotu = $dolu($u['toplanma_faz_notu'] ?? null) ?? $dolu($plan->toplanma_faz_notu);
        $toplanmaRevizyonTarihi = $tarih($u['toplanma_revizyon_tarihi'] ?? $plan->toplanma_revizyon_tarihi);
        $ortakAlanKoordinasyonu = (bool) ($u['ortak_alan_koordinasyonu'] ?? $u['ortak_alan_var_mi'] ?? false) || (bool) ($plan->ortak_alan_koordinasyonu ?? false);
        $ortakAlanNotu = $dolu($u['ortak_alan_notu'] ?? null) ?? $dolu($plan->ortak_alan_notu);
        $oedZorunlu = TatbikatPeriyodu::oedZorunluMu($firma);
        $oedYururlukTarihi = TatbikatPeriyodu::oedYururlukTarihi($firma);
        $oedKademeNotu = TatbikatPeriyodu::oedKademeNotu($firma);
        $oedKonum = $dolu($u['oed_konum'] ?? null) ?? $dolu($plan->oed_konum);
        $oedBakimNotu = $dolu($u['oed_bakim_notu'] ?? null);
        $ek5HekimAd = $dolu($u['ek5_hekim_ad'] ?? null);

        // Sihirbazdaki şalter / vana yerleri, "Enerji kesme" notundan önce gelir (02.11.2026).
        // Doğalgaz yoksa vana metni bastırılır — "yok" ile "işaretlidir" çelişkisi engellenir.
        $kesmeNoktalari = implode(' ', array_filter([
            $dolu($u['elektrik_salteri'] ?? null) ? 'Elektrik ana şalteri: '.rtrim($dolu($u['elektrik_salteri']), '.').'.' : null,
            $enerjiTipiNotu ? rtrim($enerjiTipiNotu, '.').'.' : null,
            ! $dogalgazYok && $dolu($u['gaz_vanasi'] ?? null)
                ? 'Doğalgaz / LPG ana kesme vanası: '.rtrim($dolu($u['gaz_vanasi']), '.').'.'
                : $dogalgazNotu,
        ]));
        $enerjiKesme = $kesmeNoktalari !== ''
            ? trim($kesmeNoktalari.' '.($u['enerji_kesme'] === 'var' ? (string) $u['enerji_kesme_notu'] : ''))
            : $durumYazi($u['enerji_kesme'], (string) $u['enerji_kesme_notu']);

        $krokiKaydi = $firma ? \App\Models\AcilDurumKrokisi::query()->where('firma_id', $firma->id)->first() : null;
        $krokiCizili = $krokiKaydi && (count($krokiKaydi->semboller ?? []) > 0 || count($krokiKaydi->duvarlar ?? []) > 0 || $krokiKaydi->kroki3bVar());

        // Revizyon otomasyonu: Yayın tarihinden sonra yönetmelik (31.12.2026 ADHY), tatbikat,
        // toplanma alanı revizyonu veya EK-7 kroki güncellemesi varsa ve revizyon_no boşsa
        // kapak + üst bilgi + Değişme ve Düzeltmeler tablosuna Rev.01 satırı otomatik yansır.
        $revizyonKonu = $revizyon ? 'Revizyon: '.$revizyon : null;
        if ($revizyonNo === null && $plan->rapor_tarihi) {
            $yayinC = Carbon::parse($plan->rapor_tarihi)->startOfDay();
            $adayTarihler = [];
            $sebepler = [];

            $adhy2026 = Carbon::create(2026, 12, 31)->startOfDay();
            if ($yayinC->lt($adhy2026) && (($plan->updated_at && Carbon::parse($plan->updated_at)->startOfDay()->gte($adhy2026)) || Carbon::today()->gte($adhy2026))) {
                $adayTarihler[] = $adhy2026;
                $sebepler[] = '31.12.2026 ADHY mevzuat güncellemesi';
            }

            if (filled($u['son_tatbikat'] ?? null)) {
                try {
                    $tatC = Carbon::parse($u['son_tatbikat'])->startOfDay();
                    if ($tatC->gt($yayinC)) {
                        $adayTarihler[] = $tatC;
                        $sebepler[] = 'tatbikat güncellemesi';
                    }
                } catch (\Throwable) {
                }
            }

            if ($krokiKaydi && $krokiCizili && $krokiKaydi->hazirlanma_tarihi) {
                $krokiC = Carbon::parse($krokiKaydi->hazirlanma_tarihi)->startOfDay();
                if ($krokiC->gt($yayinC)) {
                    $adayTarihler[] = $krokiC;
                    $sebepler[] = 'EK-7 tahliye krokisi güncellemesi';
                }
            }

            $toplanmaRevHam = $u['toplanma_revizyon_tarihi'] ?? $plan->toplanma_revizyon_tarihi;
            if (filled($toplanmaRevHam)) {
                try {
                    $topC = Carbon::parse($toplanmaRevHam)->startOfDay();
                    if ($topC->gt($yayinC)) {
                        $adayTarihler[] = $topC;
                        $sebepler[] = 'toplanma alanı revizyonu';
                    }
                } catch (\Throwable) {
                }
            }

            if ($adayTarihler !== []) {
                usort($adayTarihler, fn (Carbon $a, Carbon $b) => $b->getTimestamp() <=> $a->getTimestamp());
                $revizyonNo = 'Rev.01';
                $revizyonTarihi = $adayTarihler[0]->format('d.m.Y');
                $revizyonKonu = 'Rev.01 — '.implode(', ', $sebepler);
            }
        }

        $degisiklikler = [[
            'no' => '01', 'konu' => 'İlk düzenleme', 'yapan' => $hazirlayan['ad'], 'tarih' => $tarih($plan->rapor_tarihi),
        ]];
        if ($revizyonNo !== null) {
            $degisiklikler[] = [
                'no' => '02',
                'konu' => $revizyonKonu ?: ('Revizyon: '.$revizyonNo),
                'yapan' => $hazirlayan['ad'],
                'tarih' => $revizyonTarihi,
            ];
        }

        $aktifKonular = array_values(array_diff((array) ($plan->konular ?? []), $uygulanmayan));
        $yuksektenDusmeAktif = in_array('yuksekten_dusme', $aktifKonular, true);
        $senaryoKurtarmaMalzemeleri = KurtarmaSenaryoMalzemeHaritasi::senaryolarIcin($aktifKonular);
        $senaryoKurtarmaEtiketleri = KurtarmaSenaryoMalzemeHaritasi::katkiliSenaryoEtiketleri($aktifKonular);

        return [
            'plan' => $plan,
            'firma' => $firma,
            'u' => $u,
            'sektor' => $sektor,
            'yuksekten_dusme_aktif' => $yuksektenDusmeAktif,
            'askida_kalma_malzemeleri' => $yuksektenDusmeAktif ? AcilEkipDurumu::askidaKalmaEkipmanlari() : [],
            'senaryo_kurtarma_malzemeleri' => $senaryoKurtarmaMalzemeleri,
            'senaryo_kurtarma_etiketleri' => $senaryoKurtarmaEtiketleri,
            'unvan' => $firma?->unvan,
            'sgk' => $dolu($firma?->sgk_sicil_no),
            'adres' => $dolu($firma?->adres),
            'telefon' => $dolu($u['isveren_tel']) ?? $dolu($firma?->telefon),
            'logo' => MarkaLogosu::firmaVeyaMehseYolu($firma),
            'nace' => $dolu(trim(($firma?->nace_kodu ?? '').' '.($firma?->nace_aciklama ?? ''))),
            'faaliyet' => $dolu($firma?->nace_aciklama),
            'tehlike' => $firma ? mb_strtoupper(str_replace('i', 'İ', $firma->tehlikeSinifiEtiketi()), 'UTF-8') : null,
            'calisan' => (int) ($firma?->calisan_sayisi ?? 0),
            'isveren' => $isveren,
            'isveren_vekili' => $isverenVekili,
            'hazirlayan' => $hazirlayan,
            'ek5_hekim_ad' => $ek5HekimAd,
            'dokuman_no' => $plan->dokuman_no,
            'yayin' => $tarih($plan->rapor_tarihi),
            'gecerlilik' => $tarih($plan->gecerlilik_tarihi),
            'revizyon_tarihi' => $revizyonTarihi,
            'revizyon_no' => $revizyonNo,
            'yenileme_yil' => config('isg.acil_durum.gecerlilik_yili.'.($firma?->tehlike_sinifi ?? 'az_tehlikeli'), 6),
            'tatbikat_yangin_etiket' => TatbikatPeriyodu::yanginEtiketi($firma),
            'tatbikat_diger_etiket' => TatbikatPeriyodu::digerEtiketi($firma),
            'tatbikat_diger_yil' => TatbikatPeriyodu::digerPeriyotYil($firma),
            'son_diger_tatbikat' => $tarih($u['son_diger_tatbikat'] ?? null),
            'sonraki_diger_tatbikat' => $tarih($u['sonraki_diger_tatbikat'] ?? null),
            'oed_zorunlu' => $oedZorunlu,
            'oed_yururluk_tarihi' => $oedYururlukTarihi,
            'oed_kademe_notu' => $oedKademeNotu,
            'oed_konum' => $oedKonum,
            'oed_bakim_notu' => $oedBakimNotu,
            'dogalgaz_durumu' => $dogalgazDurumu,
            'dogalgaz_yok' => $dogalgazYok,
            'dogalgaz_notu' => $dogalgazNotu,
            'santiye_pano_dinamik' => $santiyePanoDinamik,
            'enerji_tipi_notu' => $enerjiTipiNotu,
            'ziyaretci_politikasi' => $ziyaretciPolitikasi,
            'toplanma_faz_notu' => $toplanmaFazNotu,
            'toplanma_revizyon_tarihi' => $toplanmaRevizyonTarihi,
            'ortak_alan_koordinasyonu' => $ortakAlanKoordinasyonu,
            'ortak_alan_notu' => $ortakAlanNotu,
            'koordinator' => $koordinator,
            'ekipler' => $ekipler,
            'senaryolar' => $senaryolar,
            'riskler' => $riskler,
            'ic_iletisim' => $icIletisim,
            'dis_iletisim' => $disIletisim,
            'cevresel' => $cevresel,
            'cevresel_dogrulandi' => $cevreselDogrulandi,
            'kkd' => $kkd,
            'disaridan' => $dolu($plan->disaridan_etkileyebilecek_isyerleri),
            'makineler' => $makineler,
            'kimyasallar' => $kimyasallar,
            'toplanma' => $dolu($plan->toplanma_yeri),
            'ozel_risk' => $durumYazi($u['ozel_risk_alanlari'], (string) $u['ozel_risk_notu']),
            'enerji_kesme' => $enerjiKesme,
            'son_tatbikat' => $tarih($u['son_tatbikat']),
            'sonraki_tatbikat' => $tarih($u['sonraki_tatbikat']),
            'tahliye_gorsel' => $plan->tahliyeGorselYolu(),
            'kroki_cizili' => (bool) $krokiCizili,
            'kroki_sembol_sayisi' => $krokiKaydi ? count($krokiKaydi->semboller ?? []) : 0,
            'degisiklikler' => $degisiklikler,
        ];
    }
}
