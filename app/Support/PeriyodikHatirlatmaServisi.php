<?php

namespace App\Support;

use App\Models\AcilDurumPlani;
use App\Models\EgitimKatilim;
use App\Models\EgitimKaydi;
use App\Models\Firma;
use App\Models\HatirlatmaLogu;
use App\Models\IsEkipmani;
use App\Models\IsKazasiRaporu;
use App\Models\IsyeriHesabi;
use App\Models\KimyasalUrun;
use App\Models\KkdZimmet;
use App\Models\MeslekHastaligiBildirimi;
use App\Models\MuayeneFormu;
use App\Models\OlayKaydi;
use App\Models\OnayliDefterNushasi;
use App\Models\OrtamOlcumu;
use App\Models\RiskDegerlendirmesi;
use App\Models\Taseron;
use App\Models\TaseronBelgesi;
use App\Models\User;
use App\Notifications\Channels\WhatsAppCloudChannel;
use App\Notifications\PeriyodikSureHatirlatmaBildirimi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 6331 Periyodik Süre Uyarı Motoru (`isg:send-expiry-reminders`).
 *
 * 5 ana modülde (Risk Değerlendirmesi, ADEP, Ekipman Periyodik Kontrolü, İSG Eğitimleri,
 * Sağlık Muayeneleri) bitiş tarihine tam 30, 15, 7 gün kalan veya bugün dolan (0) kayıtları
 * tarar; `hatirlatma_loglari` ile mükerrer gönderimi engeller ve 3 kanallı kuyruklu bildirim atar.
 */
class PeriyodikHatirlatmaServisi
{
    /** @return array{gonderilen: int, atlanan: int, detay: array<string, int>} */
    public static function calistir(?Carbon $referansGun = null): array
    {
        if (! Schema::hasTable('hatirlatma_loglari')) {
            return ['gonderilen' => 0, 'atlanan' => 0, 'detay' => []];
        }

        $bugun = ($referansGun ? $referansGun->copy() : now('Europe/Istanbul'))->startOfDay();
        $hedefTarihler = collect(HatirlatmaLogu::ESIKLER)
            ->mapWithKeys(fn (int $gun) => [$bugun->copy()->addDays($gun)->toDateString() => $gun])
            ->all();

        $firmalar = Firma::query()
            ->withoutGlobalScope('gorunurluk')
            ->where('aktif', true)
            ->with(['user', 'isyeriHesaplari' => fn ($q) => $q->where('aktif', true)])
            ->get()
            ->keyBy('id');

        if ($firmalar->isEmpty()) {
            return ['gonderilen' => 0, 'atlanan' => 0, 'detay' => []];
        }

        $firmaIdleri = $firmalar->keys()->all();

        // Firma bazlı atanmış kullanıcılar (İSG Uzmanları & İşyeri Hekimleri) tek toplu sorguda yüklenir.
        $atananHarita = static::atananKullanicilarHaritasi($firmaIdleri);

        $gonderilen = 0;
        $atlanan = 0;
        $detay = [
            'risk' => 0,
            'adep' => 0,
            'ekipman' => 0,
            'egitim' => 0,
            'muayene' => 0,
            'ortam_olcum' => 0,
            'kkd' => 0,
            'sgk_3_is_gunu' => 0,
            'taseron' => 0,
            'kimyasal_gbf' => 0,
            'onayli_defter' => 0,
        ];

        $isle = function (
            string $grup,
            Firma $firma,
            string $remindableType,
            int $remindableId,
            string $modulEtiketi,
            string $kayitBasligi,
            Carbon $bitis,
            string $hedefUrl,
            bool $hekimDahil = false,
            ?array $izinliEsikler = null,
        ) use ($bugun, $atananHarita, &$gonderilen, &$atlanan, &$detay): void {
            $kalanGunHam = (int) $bugun->diffInDays($bitis->copy()->startOfDay(), false);
            $izinli = $izinliEsikler ?? HatirlatmaLogu::ESIKLER;
            // unsignedSmallInteger güvenliği: gecikmiş (< 0) SGK uyarıları milestone_days = 999 ile loglanır
            $esikAnahtar = $kalanGunHam < 0 ? 999 : $kalanGunHam;
            if (! in_array($esikAnahtar, $izinli, true)) {
                return;
            }

            $bitisIso = $bitis->toDateString();
            if (HatirlatmaLogu::gonderildiMi($remindableType, $remindableId, $esikAnahtar, $bitisIso)) {
                $atlanan++;

                return;
            }

            $alicilar = static::alicilariTopla($firma, $atananHarita[$firma->id] ?? collect(), $hekimDahil);
            if ($alicilar['notifiables']->isEmpty() && $alicilar['anonim'] === null) {
                return;
            }

            $isyeriUrl = match ($grup) {
                'risk', 'adep' => url('/isyeri/zorunlu-planlar'),
                'ekipman', 'ortam', 'kkd', 'taseron', 'kimyasal' => url('/isyeri/teknik-takip'),
                'egitim', 'muayene' => url('/isyeri/egitim-saglik'),
                'kaza', 'meslek', 'olay', 'defter' => url('/isyeri/denetim-klasoru'),
                default => url('/isyeri'),
            };

            $bildirimAdmin = new PeriyodikSureHatirlatmaBildirimi(
                firmaId: (int) $firma->id,
                firmaUnvan: (string) $firma->unvan,
                modulEtiketi: $modulEtiketi,
                kayitBasligi: $kayitBasligi,
                bitisTarihi: $bitis->format('d.m.Y'),
                kalanGun: max(0, $kalanGunHam),
                hedefUrl: $hedefUrl,
                remindableType: $remindableType,
                remindableId: $remindableId,
                yedekEposta: $firma->eposta,
                yedekTelefon: $firma->telefon,
            );

            $bildirimIsyeri = new PeriyodikSureHatirlatmaBildirimi(
                firmaId: (int) $firma->id,
                firmaUnvan: (string) $firma->unvan,
                modulEtiketi: $modulEtiketi,
                kayitBasligi: $kayitBasligi,
                bitisTarihi: $bitis->format('d.m.Y'),
                kalanGun: max(0, $kalanGunHam),
                hedefUrl: $isyeriUrl,
                remindableType: $remindableType,
                remindableId: $remindableId,
                yedekEposta: $firma->eposta,
                yedekTelefon: $firma->telefon,
            );

            $kanallar = [];
            $aliciSayisi = 0;

            foreach ($alicilar['notifiables'] as $alici) {
                try {
                    $bildirim = $alici instanceof IsyeriHesabi ? $bildirimIsyeri : $bildirimAdmin;
                    $via = $bildirim->via($alici);
                    if ($via === []) {
                        continue;
                    }
                    $alici->notify($bildirim);
                    $aliciSayisi++;
                    foreach ($via as $k) {
                        $kanallar[$k === WhatsAppCloudChannel::class ? 'whatsapp' : $k] = true;
                    }
                } catch (Throwable) {
                    // Tek alıcıdaki gönderim hatası diğer alıcıları durdurmaz
                }
            }

            if ($alicilar['anonim'] !== null) {
                try {
                    $anon = $alicilar['anonim'];
                    $via = $bildirimIsyeri->via($anon);
                    if ($via !== []) {
                        $anon->notify($bildirimIsyeri);
                        $aliciSayisi++;
                        foreach ($via as $k) {
                            $kanallar[$k === WhatsAppCloudChannel::class ? 'whatsapp' : $k] = true;
                        }
                    }
                } catch (Throwable) {
                    // Sessiz düşüş
                }
            }

            if ($aliciSayisi === 0) {
                return;
            }

            try {
                HatirlatmaLogu::create([
                    'firma_id' => $firma->id,
                    'remindable_type' => $remindableType,
                    'remindable_id' => $remindableId,
                    'milestone_days' => $esikAnahtar,
                    'expiry_date' => $bitisIso,
                    'channels' => array_keys($kanallar),
                    'recipient_count' => $aliciSayisi,
                    'sent_at' => now(),
                ]);
                $gonderilen++;
                $detay[$grup]++;
            } catch (Throwable) {
                // Eşzamanlı unique index çakışması hâlinde mükerrer log önlenir
                $atlanan++;
            }
        };

        // 1. Risk Değerlendirmesi (risk_degerlendirmeleri.gecerlilik_tarihi)
        if (Schema::hasTable('risk_degerlendirmeleri')) {
            RiskDegerlendirmesi::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('durum', '!=', 'arsiv')
                ->whereIn(DB::raw('DATE(gecerlilik_tarihi)'), array_keys($hedefTarihler))
                ->get(['id', 'firma_id', 'belge_no', 'proje_adi', 'gecerlilik_tarihi'])
                ->each(function (RiskDegerlendirmesi $rd) use ($firmalar, $isle): void {
                    $firma = $firmalar->get($rd->firma_id);
                    if (! $firma || ! $rd->gecerlilik_tarihi) {
                        return;
                    }
                    $baslik = trim((string) ($rd->belge_no ?: $rd->proje_adi)) ?: 'Risk Değerlendirmesi';
                    $isle('risk', $firma, RiskDegerlendirmesi::class, (int) $rd->id, 'Risk Değerlendirmesi', $baslik, $rd->gecerlilik_tarihi, url('/admin/risk-degerlendirme?firma='.$firma->id), false);
                });
        }

        // 2. ADEP — Acil Durum Planı (acil_durum_planlari.gecerlilik_tarihi)
        if (Schema::hasTable('acil_durum_planlari')) {
            AcilDurumPlani::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->whereIn(DB::raw('DATE(gecerlilik_tarihi)'), array_keys($hedefTarihler))
                ->get(['id', 'firma_id', 'dokuman_no', 'gecerlilik_tarihi'])
                ->each(function (AcilDurumPlani $adep) use ($firmalar, $isle): void {
                    $firma = $firmalar->get($adep->firma_id);
                    if (! $firma || ! $adep->gecerlilik_tarihi) {
                        return;
                    }
                    $baslik = trim((string) $adep->dokuman_no) ?: 'Acil Durum Planı (ADEP)';
                    $isle('adep', $firma, AcilDurumPlani::class, (int) $adep->id, 'Acil Durum Planı (ADEP)', $baslik, $adep->gecerlilik_tarihi, url('/admin/acil-durum-plani?firma='.$firma->id), false);
                });
        }

        // 3. Ekipman Periyodik Kontrolü (is_ekipmanlari.sonraki_vize_tarihi)
        if (Schema::hasTable('is_ekipmanlari')) {
            IsEkipmani::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('aktif', true)
                ->whereIn(DB::raw('DATE(sonraki_vize_tarihi)'), array_keys($hedefTarihler))
                ->get(['id', 'firma_id', 'ekipman_adi', 'seri_no', 'sonraki_vize_tarihi'])
                ->each(function (IsEkipmani $ek) use ($firmalar, $isle): void {
                    $firma = $firmalar->get($ek->firma_id);
                    if (! $firma || ! $ek->sonraki_vize_tarihi) {
                        return;
                    }
                    $baslik = trim((string) $ek->ekipman_adi.($ek->seri_no ? ' ('.$ek->seri_no.')' : '')) ?: 'İş Ekipmanı';
                    $isle('ekipman', $firma, IsEkipmani::class, (int) $ek->id, 'Ekipman Periyodik Kontrolü', $baslik, Carbon::parse($ek->sonraki_vize_tarihi), url('/admin/periyodik-kontrol?firma='.$firma->id), false);
                });
        }

        // 4. İSG Eğitimleri (egitim_katilimlari + egitim_kayitlari)
        if (Schema::hasTable('egitim_katilimlari')) {
            EgitimKatilim::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->whereNotNull('belge_tarihi')
                ->get(['id', 'firma_id', 'belge_no', 'belge_tarihi'])
                ->each(function (EgitimKatilim $ek) use ($firmalar, $hedefTarihler, $isle): void {
                    $firma = $firmalar->get($ek->firma_id);
                    if (! $firma || ! $ek->belge_tarihi) {
                        return;
                    }
                    $yil = match ($firma->tehlike_sinifi) {
                        'cok_tehlikeli' => 1,
                        'az_tehlikeli' => 3,
                        default => 2,
                    };
                    $bitis = $ek->belge_tarihi->copy()->addYears($yil);
                    if (! array_key_exists($bitis->toDateString(), $hedefTarihler)) {
                        return;
                    }
                    $baslik = trim((string) $ek->belge_no) ?: 'İSG Eğitim Yenilemesi';
                    $isle('egitim', $firma, EgitimKatilim::class, (int) $ek->id, 'İSG Eğitimi', $baslik, $bitis, url('/admin/egitim-takibi?firma='.$firma->id), false);
                });
        }

        if (Schema::hasTable('egitim_kayitlari')) {
            EgitimKaydi::query()
                ->with(['calisan' => fn ($q) => $q->whereIn('firma_id', $firmaIdleri)->where('aktif', true)])
                ->whereHas('calisan', fn ($q) => $q->whereIn('firma_id', $firmaIdleri)->where('aktif', true))
                ->whereNotNull('tarih')
                ->get()
                ->each(function (EgitimKaydi $kayit) use ($firmalar, $hedefTarihler, $isle): void {
                    $calisan = $kayit->calisan;
                    $firma = $calisan ? $firmalar->get($calisan->firma_id) : null;
                    if (! $firma || ! $calisan) {
                        return;
                    }
                    $bitis = $kayit->gecerlilikTarihi();
                    if (! $bitis || ! array_key_exists($bitis->toDateString(), $hedefTarihler)) {
                        return;
                    }
                    $baslik = $calisan->ad_soyad.' — İSG Eğitimi';
                    $isle('egitim', $firma, EgitimKaydi::class, (int) $kayit->id, 'İSG Eğitimi', $baslik, $bitis, url('/admin/egitim-takibi?firma='.$firma->id), false);
                });
        }

        // 5. Sağlık Muayeneleri (muayene_formlari.onerilen_kontrol_tarihi)
        // KVKK m.6: Sadece çalışan adı, muayene türü ve kontrol tarihi — tıbbi tanı/not KESİNLİKLE seçilmez!
        // Alıcılar: İşveren + İSG Uzmanı + Atanan İşyeri Hekimi.
        if (Schema::hasTable('muayene_formlari')) {
            $pasifler = \App\Support\PasifCalisanlar::icin(collect($firmaIdleri)->all());

            MuayeneFormu::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->whereIn(DB::raw('DATE(onerilen_kontrol_tarihi)'), array_keys($hedefTarihler))
                ->get(['id', 'firma_id', 'calisan_id', 'calisan_ad_soyad', 'muayene_turu', 'onerilen_kontrol_tarihi'])
                ->reject(fn (MuayeneFormu $m) => $pasifler->mi($m->firma_id, $m->calisan_id, $m->calisan_ad_soyad))
                ->each(function (MuayeneFormu $m) use ($firmalar, $isle): void {
                    $firma = $firmalar->get($m->firma_id);
                    if (! $firma || ! $m->onerilen_kontrol_tarihi) {
                        return;
                    }
                    $tur = $m->muayene_turu === 'ise_giris' ? 'İşe Giriş Muayenesi' : 'Periyodik Sağlık Muayenesi';
                    $baslik = trim((string) ($m->calisan_ad_soyad ?: 'Çalışan')).' — '.$tur;
                    $isle('muayene', $firma, MuayeneFormu::class, (int) $m->id, 'Sağlık Muayenesi', $baslik, Carbon::parse($m->onerilen_kontrol_tarihi), url('/admin/saglik-gozetimi?firma='.$firma->id), true);
                });
        }

        // 6. Ortam Ölçümleri (ortam_olcumleri.olcumler JSON içindeki sonraki_olcum_tarihi)
        if (Schema::hasTable('ortam_olcumleri')) {
            OrtamOlcumu::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->get(['id', 'firma_id', 'olcumler'])
                ->each(function (OrtamOlcumu $oo) use ($firmalar, $hedefTarihler, $isle): void {
                    $firma = $firmalar->get($oo->firma_id);
                    if (! $firma) {
                        return;
                    }
                    foreach ((array) ($oo->olcumler ?? []) as $sira => $satir) {
                        $sonraki = $satir['sonraki_olcum_tarihi'] ?? null;
                        if (! is_string($sonraki) || ! array_key_exists($sonraki, $hedefTarihler)) {
                            continue;
                        }
                        $parametre = trim((string) ($satir['parametre'] ?? 'Ortam Ölçümü'));
                        $bolge = trim((string) ($satir['bolge'] ?? ''));
                        $baslik = $bolge !== '' ? "{$parametre} ({$bolge})" : $parametre;
                        $isle(
                            'ortam_olcum',
                            $firma,
                            OrtamOlcumu::class.'#'.$sira,
                            (int) $oo->id,
                            'Ortam Ölçümü',
                            $baslik,
                            Carbon::parse($sonraki),
                            url('/admin/ortam-olcumleri?firma='.$firma->id),
                            false,
                        );
                    }
                });
        }

        // 7. KKD Zimmet Yenileme / SKT (kkd_zimmetleri — teslim_edildi durumunda vade tarihi)
        if (Schema::hasTable('kkd_zimmetleri')) {
            KkdZimmet::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('durum', 'teslim_edildi')
                ->where(function ($q): void {
                    $q->whereNotNull('yenileme_tarihi')->orWhereNotNull('son_kullanma');
                })
                ->with('calisan:id,ad_soyad')
                ->get(['id', 'firma_id', 'calisan_id', 'tur', 'marka', 'model', 'yenileme_tarihi', 'son_kullanma'])
                ->each(function (KkdZimmet $z) use ($firmalar, $hedefTarihler, $isle): void {
                    $firma = $firmalar->get($z->firma_id);
                    $vade = $z->vade();
                    if (! $firma || ! $vade || ! array_key_exists($vade->toDateString(), $hedefTarihler)) {
                        return;
                    }
                    $kisi = trim((string) ($z->calisan?->ad_soyad ?? ''));
                    $kkdAd = trim((string) ($z->tur ?: ($z->markaModel() ?: 'KKD')));
                    $baslik = $kkdAd.($kisi !== '' ? " — {$kisi}" : '');
                    $isle(
                        'kkd',
                        $firma,
                        KkdZimmet::class,
                        (int) $z->id,
                        'KKD Zimmet Yenileme',
                        $baslik,
                        $vade,
                        url('/admin/kkd-takip?firma='.$firma->id),
                        false,
                    );
                });
        }

        // 8. SGK 3 İş Günü Yasal Bildirim Alarmı (6331 m.14 — 1., 2., 3. gün + gecikme · İş Kazası, Meslek Hastalığı & Olay Kaydı)
        $sgkEsikler = [2, 1, 0, 999];
        $sgkBaslik = function (int $kalan, string $ad): string {
            return match (true) {
                $kalan < 0 => 'GECİKMİŞ SGK 3 İş Günü Bildirimi ('.abs($kalan).' gün geçti): '.$ad,
                $kalan === 0 => 'ACİL SGK 3 İş Günü SON GÜNÜ: '.$ad,
                default => "SGK 3 İş Günü Bildirimi ({$kalan} gün kaldı): ".$ad,
            };
        };

        if (Schema::hasTable('is_kazasi_raporlari')) {
            IsKazasiRaporu::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('sgk_bildirimi_yapildi', false)
                ->whereNotNull('kaza_tarihi')
                ->get(['id', 'firma_id', 'belge_no', 'kaza_tarihi', 'kazazede_ad_soyad'])
                ->each(function (IsKazasiRaporu $k) use ($firmalar, $bugun, $isle, $sgkEsikler, $sgkBaslik): void {
                    $firma = $firmalar->get($k->firma_id);
                    if (! $firma || ! $k->kaza_tarihi) {
                        return;
                    }
                    $sonGun = SgkBildirimSayaci::isGunuEkle(Carbon::parse($k->kaza_tarihi), SgkBildirimSayaci::IS_GUNU)->startOfDay();
                    $kalan = (int) $bugun->diffInDays($sonGun, false);
                    if ($kalan > 2 || $kalan < -30) {
                        return;
                    }
                    $ad = (string) ($k->belge_no ?: 'İş Kazası #'.$k->id);
                    $isle(
                        'sgk_3_is_gunu',
                        $firma,
                        IsKazasiRaporu::class,
                        (int) $k->id,
                        'SGK 3 İş Günü Bildirimi (İş Kazası)',
                        $sgkBaslik($kalan, $ad),
                        $sonGun,
                        url('/admin/is-kazasi-raporu?firma='.$firma->id),
                        true,
                        $sgkEsikler,
                    );
                });
        }

        if (Schema::hasTable('meslek_hastaligi_bildirimleri')) {
            MeslekHastaligiBildirimi::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('sgk_bildirimi_yapildi', false)
                ->whereNotNull('bildirim_son_tarihi')
                ->get(['id', 'firma_id', 'belge_no', 'bildirim_son_tarihi'])
                ->each(function (MeslekHastaligiBildirimi $mh) use ($firmalar, $bugun, $isle, $sgkEsikler, $sgkBaslik): void {
                    $firma = $firmalar->get($mh->firma_id);
                    if (! $firma || ! $mh->bildirim_son_tarihi) {
                        return;
                    }
                    $sonGun = Carbon::parse($mh->bildirim_son_tarihi)->startOfDay();
                    $kalan = (int) $bugun->diffInDays($sonGun, false);
                    if ($kalan > 2 || $kalan < -30) {
                        return;
                    }
                    $ad = (string) ($mh->belge_no ?: 'Meslek Hastalığı #'.$mh->id);
                    $isle(
                        'sgk_3_is_gunu',
                        $firma,
                        MeslekHastaligiBildirimi::class,
                        (int) $mh->id,
                        'SGK 3 İş Günü Bildirimi (Meslek Hastalığı)',
                        $sgkBaslik($kalan, $ad),
                        $sonGun,
                        url('/admin/meslek-hastaligi-bildirimi?firma='.$firma->id),
                        true,
                        $sgkEsikler,
                    );
                });
        }

        if (Schema::hasTable('olay_kayitlari')) {
            OlayKaydi::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->whereIn('olay_tipi', ['is_kazasi', 'meslek_hastaligi'])
                ->where('sgk_bildirimi_yapildi', false)
                ->whereNotNull('olay_tarihi')
                ->get(['id', 'firma_id', 'belge_no', 'olay_tipi', 'olay_tarihi'])
                ->each(function (OlayKaydi $o) use ($firmalar, $bugun, $isle, $sgkEsikler, $sgkBaslik): void {
                    $firma = $firmalar->get($o->firma_id);
                    if (! $firma || ! $o->olay_tarihi) {
                        return;
                    }
                    $sonGun = SgkBildirimSayaci::isGunuEkle(Carbon::parse($o->olay_tarihi), SgkBildirimSayaci::IS_GUNU)->startOfDay();
                    $kalan = (int) $bugun->diffInDays($sonGun, false);
                    if ($kalan > 2 || $kalan < -30) {
                        return;
                    }
                    $ad = (string) ($o->belge_no ?: 'Olay Kaydı #'.$o->id);
                    $isle(
                        'sgk_3_is_gunu',
                        $firma,
                        OlayKaydi::class,
                        (int) $o->id,
                        'SGK 3 İş Günü Bildirimi (Olay Kaydı)',
                        $sgkBaslik($kalan, $ad),
                        $sonGun,
                        url('/admin/olay-kayitlari?firma='.$firma->id),
                        true,
                        $sgkEsikler,
                    );
                });
        }

        // 9. Taşeron / Alt İşveren Sözleşme ve Belge Vadeleri
        if (Schema::hasTable('taseronlar')) {
            Taseron::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('aktif', true)
                ->whereIn(DB::raw('DATE(sozlesme_bitis)'), array_keys($hedefTarihler))
                ->get(['id', 'firma_id', 'unvan', 'sozlesme_bitis'])
                ->each(function (Taseron $t) use ($firmalar, $isle): void {
                    $firma = $firmalar->get($t->firma_id);
                    if (! $firma || ! $t->sozlesme_bitis) {
                        return;
                    }
                    $isle(
                        'taseron',
                        $firma,
                        Taseron::class,
                        (int) $t->id,
                        'Taşeron Sözleşme Vadesi',
                        (string) ($t->unvan ?: 'Taşeron #'.$t->id),
                        Carbon::parse($t->sozlesme_bitis),
                        url('/admin/taseron-yonetimi?firma='.$firma->id),
                        false,
                    );
                });
        }

        if (Schema::hasTable('taseron_belgeleri') && Schema::hasTable('taseronlar')) {
            TaseronBelgesi::query()
                ->with('taseron:id,firma_id,unvan,aktif')
                ->whereHas('taseron', fn ($q) => $q->whereIn('firma_id', $firmaIdleri)->where('aktif', true))
                ->whereIn(DB::raw('DATE(gecerlilik_sonu)'), array_keys($hedefTarihler))
                ->get(['id', 'taseron_id', 'tur', 'gecerlilik_sonu'])
                ->each(function (TaseronBelgesi $b) use ($firmalar, $isle): void {
                    $firma = $b->taseron ? $firmalar->get($b->taseron->firma_id) : null;
                    if (! $firma || ! $b->gecerlilik_sonu) {
                        return;
                    }
                    $belgeAd = config('isg.taseron.belge_turleri.'.$b->tur.'.ad', $b->tur ?: 'Taşeron Belgesi');
                    $baslik = ($b->taseron?->unvan ?: 'Taşeron').' — '.$belgeAd;
                    $isle(
                        'taseron',
                        $firma,
                        TaseronBelgesi::class,
                        (int) $b->id,
                        'Taşeron Belge Vadesi',
                        $baslik,
                        Carbon::parse($b->gecerlilik_sonu),
                        url('/admin/taseron-yonetimi?firma='.$firma->id),
                        false,
                    );
                });
        }

        // 10. Kimyasal GBF (SDS) Gözden Geçirme Vadeleri (KKDİK m.27)
        if (Schema::hasTable('kimyasal_urunler')) {
            KimyasalUrun::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('aktif', true)
                ->whereIn(DB::raw('DATE(sonraki_gozden_gecirme)'), array_keys($hedefTarihler))
                ->get(['id', 'firma_id', 'urun_adi', 'sonraki_gozden_gecirme'])
                ->each(function (KimyasalUrun $k) use ($firmalar, $isle): void {
                    $firma = $firmalar->get($k->firma_id);
                    if (! $firma || ! $k->sonraki_gozden_gecirme) {
                        return;
                    }
                    $isle(
                        'kimyasal_gbf',
                        $firma,
                        KimyasalUrun::class,
                        (int) $k->id,
                        'Kimyasal GBF (SDS) Gözden Geçirme',
                        (string) ($k->urun_adi ?: 'Kimyasal Ürün #'.$k->id),
                        Carbon::parse($k->sonraki_gozden_gecirme),
                        url('/admin/kimyasal-sicili?firma='.$firma->id),
                        false,
                    );
                });
        }

        // 11. Onaylı Defter Periyodik Yükleme Vadeleri
        if (Schema::hasTable('onayli_defter_nushalari')) {
            $defterFirmaIdleri = OnayliDefterNushasi::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->distinct()
                ->pluck('firma_id')
                ->all();

            foreach ($defterFirmaIdleri as $fid) {
                $firma = $firmalar->get($fid);
                if (! $firma) {
                    continue;
                }
                $vade = OnayliDefterNushasi::vadeTarihi((int) $fid);
                if (! $vade || ! array_key_exists($vade->toDateString(), $hedefTarihler)) {
                    continue;
                }
                $isle(
                    'onayli_defter',
                    $firma,
                    OnayliDefterNushasi::class,
                    (int) $fid,
                    'Onaylı Defter Nüsha Yükleme Vadesi',
                    'Tespit ve Öneri Defteri Periyodik Nüsha Yüklemesi',
                    $vade,
                    url('/admin/onayli-defter-nushalari?firma='.$firma->id),
                    false,
                );
            }
        }

        return [
            'gonderilen' => $gonderilen,
            'atlanan' => $atlanan,
            'detay' => $detay,
        ];
    }

    /**
     * @param  array<int, int>  $firmaIdleri
     * @return array<int, Collection<int, User>>
     */
    private static function atananKullanicilarHaritasi(array $firmaIdleri): array
    {
        if ($firmaIdleri === [] || ! Schema::hasTable('kullanici_firmalar')) {
            return [];
        }

        $pivotlar = DB::table('kullanici_firmalar')
            ->whereIn('firma_id', $firmaIdleri)
            ->get(['firma_id', 'user_id']);

        if ($pivotlar->isEmpty()) {
            return [];
        }

        $kullanicilar = User::query()
            ->whereIn('id', $pivotlar->pluck('user_id')->unique()->all())
            ->where('aktif', true)
            ->get()
            ->keyBy('id');

        $harita = [];
        foreach ($pivotlar as $p) {
            if ($u = $kullanicilar->get($p->user_id)) {
                $harita[(int) $p->firma_id] ??= collect();
                $harita[(int) $p->firma_id]->push($u);
            }
        }

        return $harita;
    }

    /**
     * @param  Collection<int, User>  $atananKullanicilar
     * @return array{notifiables: Collection<int, User|IsyeriHesabi>, anonim: ?\Illuminate\Notifications\AnonymousNotifiable}
     */
    private static function alicilariTopla(Firma $firma, Collection $atananKullanicilar, bool $hekimDahil): array
    {
        $notifiables = collect();
        $eklenenUserIdler = [];

        // 1. Firmanın sorumlu İSG Uzmanı / sahibi
        if ($firma->user instanceof User && $firma->user->aktif) {
            if (! $firma->user->hekimMi() || $hekimDahil) {
                $notifiables->push($firma->user);
                $eklenenUserIdler[$firma->user->id] = true;
            }
        }

        // 2. Firmaya atanmış İSG Uzmanları (ve sağlık muayenesinde ayrıca İşyeri Hekimleri)
        foreach ($atananKullanicilar as $u) {
            if (isset($eklenenUserIdler[$u->id])) {
                continue;
            }
            if ($u->hekimMi() && ! $hekimDahil) {
                continue;
            }
            $notifiables->push($u);
            $eklenenUserIdler[$u->id] = true;
        }

        // 3. Firmanın aktif İşveren hesapları
        $isverenHesaplari = $firma->isyeriHesaplari->where('aktif', true);
        foreach ($isverenHesaplari as $hesap) {
            $notifiables->push($hesap);
        }

        // Aktif IsyeriHesabi yoksa firma e-posta/telefonu için AnonymousNotifiable
        $anonim = null;
        if ($isverenHesaplari->isEmpty() && (filled($firma->eposta) || filled($firma->telefon))) {
            $anon = Notification::route('mail', $firma->eposta ?: null);
            if (filled($firma->telefon)) {
                $anon->route('whatsApp', $firma->telefon);
            }
            $anonim = $anon;
        }

        return [
            'notifiables' => $notifiables,
            'anonim' => $anonim,
        ];
    }
}
