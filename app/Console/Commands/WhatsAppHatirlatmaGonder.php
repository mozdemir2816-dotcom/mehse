<?php

namespace App\Console\Commands;

use App\Jobs\WhatsAppBildirimGonderJob;
use App\Models\EgitimKatilim;
use App\Models\EgitimKaydi;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\MuayeneFormu;
use App\Models\SahaBulgusu;
use App\Models\Teblig;
use App\Models\WhatsAppLogu;
use App\Services\WhatsAppServisi;
use App\Support\PasifCalisanlar;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Günlük WhatsApp Business Cloud API İSG Hatırlatma Tarayıcısı.
 *
 * Her gün 09:00 (Europe/Istanbul) çalışır; mevcut modüllerdeki:
 *  - 3 gün üzeri okunmamış/onaylanmamış İşveren Tebliğleri
 *  - Yaklaşan (3 gün) veya gecikmiş DÖF terminleri
 *  - 30 / 7 gün kalan Ekipman Periyodik Kontrolleri
 *  - 30 / 7 gün kalan İSG Eğitim Yenilemeleri
 *  - 30 / 7 gün kalan Genel Muayene Tarihleri (KVKK: sıfır tıbbi detay, yalnız kişi sayısı)
 * kayıtlarını tarayıp mükerrer gönderim koruması (dedup) ile kuyruğa (`WhatsAppBildirimGonderJob`) bırakır.
 */
class WhatsAppHatirlatmaGonder extends Command
{
    protected $signature = 'isg:whatsapp-hatirlatma-gonder {--tarih= : İsteğe bağlı referans tarih (YYYY-MM-DD)}';

    protected $description = 'Süresi yaklaşan İSG kayıtları, DÖF terminleri ve cevapsız tebliğler için WhatsApp Cloud API hatırlatmalarını kuyruğa alır.';

    /** @var array<int, int> */
    private const PERIYODIK_ESIKLER = [30, 7];

    public function handle(): int
    {
        if (! Schema::hasTable('whatsapp_loglari')) {
            $this->warn('whatsapp_loglari tablosu henüz oluşturulmamış; tarama atlandı.');

            return self::SUCCESS;
        }

        $tarihSecenek = $this->option('tarih');
        $bugun = is_string($tarihSecenek) && trim($tarihSecenek) !== ''
            ? Carbon::parse($tarihSecenek, 'Europe/Istanbul')->startOfDay()
            : now('Europe/Istanbul')->startOfDay();
        $tarihIso = $bugun->toDateString();

        $firmalar = Firma::query()
            ->withoutGlobalScope('gorunurluk')
            ->where('aktif', true)
            ->with(['isyeriHesaplari' => fn ($q) => $q->where('aktif', true)])
            ->get()
            ->keyBy('id');

        if ($firmalar->isEmpty()) {
            $this->info('Aktif firma bulunamadı.');

            return self::SUCCESS;
        }

        $firmaIdleri = $firmalar->keys()->all();
        $kuyrugaAlinan = 0;
        $atlanan = 0;
        /** @var array<string, bool> */
        $buCalismaDedup = [];

        $kuyrugaBirak = function (
            Firma $firma,
            string $tur,
            string $sablonAdi,
            array $parametreler,
            string $dedupBilesen,
            ?string $ozelTelefon = null,
        ) use ($bugun, $tarihIso, &$kuyrugaAlinan, &$atlanan, &$buCalismaDedup): void {
            $telefonlar = $this->firmaTelefonlari($firma, $ozelTelefon);
            foreach ($telefonlar as $tel) {
                $dedupAnahtari = "{$tur}:{$dedupBilesen}:{$tel}:{$tarihIso}";
                if (isset($buCalismaDedup[$dedupAnahtari]) || WhatsAppLogu::bugunIslendiMi($dedupAnahtari, $bugun)) {
                    $atlanan++;

                    continue;
                }

                $buCalismaDedup[$dedupAnahtari] = true;
                WhatsAppBildirimGonderJob::dispatch(
                    telefon: $tel,
                    sablonAdi: $sablonAdi,
                    parametreler: $parametreler,
                    tur: $tur,
                    firmaId: (int) $firma->id,
                    dedupAnahtari: $dedupAnahtari,
                );
                $kuyrugaAlinan++;
            }
        };

        // 1. Okunmamış / onaylanmamış İşveren Tebliğleri (3 gün üzeri)
        if (Schema::hasTable('tebligler')) {
            $sinir = $bugun->copy()->subDays(3)->endOfDay()->utc();
            Teblig::query()
                ->whereIn('company_id', $firmaIdleri)
                ->whereIn('status', ['SENT', 'VIEWED'])
                ->whereNotNull('sent_at')
                ->where('sent_at', '<=', $sinir)
                ->get(['id', 'company_id', 'teblig_no', 'receiver_phone', 'sent_at'])
                ->each(function (Teblig $teblig) use ($firmalar, $bugun, $kuyrugaBirak): void {
                    $firma = $firmalar->get($teblig->company_id);
                    if (! $firma || ! $teblig->sent_at) {
                        return;
                    }
                    $beklemeGun = max(3, (int) $teblig->sent_at->copy()->timezone('Europe/Istanbul')->startOfDay()->diffInDays($bugun));
                    $ozelTebligSablonu = filled(config('services.whatsapp.templates.teblig'));
                    $tebligParametreleri = $ozelTebligSablonu
                        ? [
                            (string) $firma->unvan,
                            (string) $teblig->teblig_no,
                            "{$beklemeGun} gündür onay bekliyor",
                            url('/isyeri/tebligler'),
                        ]
                        : [
                            (string) $firma->unvan,
                            "{$teblig->teblig_no} no'lu tebliğ {$beklemeGun} gündür onay bekliyor",
                            url('/isyeri/tebligler'),
                        ];
                    $kuyrugaBirak(
                        firma: $firma,
                        tur: 'teblig',
                        sablonAdi: $this->sablonCoz('teblig'),
                        parametreler: $tebligParametreleri,
                        dedupBilesen: 't'.$teblig->id,
                        ozelTelefon: $teblig->receiver_phone,
                    );
                });
        }

        // 2. Yaklaşan (termin -3 gün) veya gecikmiş DÖF terminleri
        if (Schema::hasTable('saha_bulgulari')) {
            $ucGunSonra = $bugun->copy()->addDays(3)->toDateString();
            $acikDoflar = SahaBulgusu::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->whereNotIn('durum', ['kapandi', 'CLOSED', 'tamamlandi'])
                ->whereNotNull('termin')
                ->where(function ($q) use ($tarihIso, $ucGunSonra): void {
                    $q->whereDate('termin', '<=', $tarihIso)
                        ->orWhereDate('termin', '=', $ucGunSonra);
                })
                ->get(['id', 'firma_id', 'termin']);

            $acikDoflar->groupBy('firma_id')->each(function (Collection $kayitlar, $firmaId) use ($firmalar, $bugun, $ucGunSonra, $kuyrugaBirak): void {
                $firma = $firmalar->get((int) $firmaId);
                if (! $firma) {
                    return;
                }

                $yaklasanSayi = $kayitlar->filter(fn (SahaBulgusu $b) => $b->termin?->toDateString() === $ucGunSonra)->count();
                $gecikenSayi = $kayitlar->filter(fn (SahaBulgusu $b) => $b->termin && $b->termin->copy()->startOfDay()->lte($bugun))->count();

                if ($yaklasanSayi > 0) {
                    $kuyrugaBirak(
                        firma: $firma,
                        tur: 'dof',
                        sablonAdi: $this->sablonCoz('dof'),
                        parametreler: [
                            (string) $firma->unvan,
                            "{$yaklasanSayi} açık DÖF kaydının termini 3 gün içinde doluyor",
                            url('/isyeri'),
                        ],
                        dedupBilesen: "f{$firma->id}:yaklasan_3g",
                    );
                }

                if ($gecikenSayi > 0) {
                    $kuyrugaBirak(
                        firma: $firma,
                        tur: 'dof',
                        sablonAdi: $this->sablonCoz('dof'),
                        parametreler: [
                            (string) $firma->unvan,
                            "{$gecikenSayi} açık DÖF kaydının termin süresi dolmuş/gecikmiştir",
                            url('/isyeri'),
                        ],
                        dedupBilesen: "f{$firma->id}:gecikmis",
                    );
                }
            });
        }

        $hedefTarihler = collect(self::PERIYODIK_ESIKLER)
            ->mapWithKeys(fn (int $gun): array => [$bugun->copy()->addDays($gun)->toDateString() => $gun])
            ->all();

        // 3. Yaklaşan Ekipman Periyodik Kontrolü (30 / 7 gün)
        if (Schema::hasTable('is_ekipmanlari')) {
            $ekipmanlar = IsEkipmani::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->where('aktif', true)
                ->whereIn(DB::raw('DATE(sonraki_vize_tarihi)'), array_keys($hedefTarihler))
                ->get(['id', 'firma_id', 'sonraki_vize_tarihi']);

            $this->esikGruplaVeGonder(
                kayitlar: $ekipmanlar,
                tarihCoz: fn (IsEkipmani $e): ?string => $e->sonraki_vize_tarihi?->toDateString(),
                firmaIdCoz: fn (IsEkipmani $e): int => (int) $e->firma_id,
                hedefTarihler: $hedefTarihler,
                firmalar: $firmalar,
                tur: 'periyodik',
                sablonAdi: $this->sablonCoz('periyodik'),
                mesajUret: fn (int $adet, int $gun): string => "{$adet} iş ekipmanının periyodik kontrol süresi {$gun} gün içinde doluyor",
                link: url('/isyeri/teknik-takip'),
                kuyrugaBirak: $kuyrugaBirak,
            );
        }

        // 4. Yaklaşan Eğitim Yenileme (30 / 7 gün)
        $egitimSayac = [];
        if (Schema::hasTable('egitim_katilimlari')) {
            EgitimKatilim::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->whereNotNull('belge_tarihi')
                ->get(['id', 'firma_id', 'belge_tarihi'])
                ->each(function (EgitimKatilim $ek) use ($firmalar, $hedefTarihler, &$egitimSayac): void {
                    $firma = $firmalar->get($ek->firma_id);
                    if (! $firma || ! $ek->belge_tarihi) {
                        return;
                    }
                    $yil = match ($firma->tehlike_sinifi) {
                        'cok_tehlikeli' => 1,
                        'az_tehlikeli' => 3,
                        default => 2,
                    };
                    $bitisIso = $ek->belge_tarihi->copy()->addYears($yil)->toDateString();
                    if (isset($hedefTarihler[$bitisIso])) {
                        $gun = $hedefTarihler[$bitisIso];
                        $egitimSayac[$firma->id][$gun] = ($egitimSayac[$firma->id][$gun] ?? 0) + 1;
                    }
                });
        }

        if (Schema::hasTable('egitim_kayitlari')) {
            EgitimKaydi::query()
                ->with(['calisan' => fn ($q) => $q->whereIn('firma_id', $firmaIdleri)->where('aktif', true)])
                ->whereHas('calisan', fn ($q) => $q->whereIn('firma_id', $firmaIdleri)->where('aktif', true))
                ->whereNotNull('tarih')
                ->get()
                ->each(function (EgitimKaydi $kayit) use ($hedefTarihler, &$egitimSayac): void {
                    $calisan = $kayit->calisan;
                    $bitis = $kayit->gecerlilikTarihi();
                    if (! $calisan || ! $bitis) {
                        return;
                    }
                    $bitisIso = $bitis->toDateString();
                    if (isset($hedefTarihler[$bitisIso])) {
                        $gun = $hedefTarihler[$bitisIso];
                        $egitimSayac[$calisan->firma_id][$gun] = ($egitimSayac[$calisan->firma_id][$gun] ?? 0) + 1;
                    }
                });
        }

        foreach ($egitimSayac as $firmaId => $esikler) {
            $firma = $firmalar->get((int) $firmaId);
            if (! $firma) {
                continue;
            }
            foreach ($esikler as $gun => $adet) {
                $kuyrugaBirak(
                    firma: $firma,
                    tur: 'egitim',
                    sablonAdi: $this->sablonCoz('egitim'),
                    parametreler: [
                        (string) $firma->unvan,
                        "{$adet} İSG eğitim kaydının yenileme tarihine {$gun} gün kaldı",
                        url('/isyeri/egitim-saglik'),
                    ],
                    dedupBilesen: "f{$firma->id}:g{$gun}",
                );
            }
        }

        // 5. Yaklaşan Genel Muayene Tarihi (30 / 7 gün)
        // KVKK m.6: Sadece kişi sayısı ve genel tarih bilgisi; tanı, tetkik sonucu, EK-2 içeriği ve T.C. KESİNLİKLE okunmaz/gönderilmez!
        if (Schema::hasTable('muayene_formlari')) {
            $pasifler = PasifCalisanlar::icin($firmaIdleri);
            $muayeneler = MuayeneFormu::query()
                ->whereIn('firma_id', $firmaIdleri)
                ->whereIn(DB::raw('DATE(onerilen_kontrol_tarihi)'), array_keys($hedefTarihler))
                ->get(['id', 'firma_id', 'calisan_id', 'calisan_ad_soyad', 'onerilen_kontrol_tarihi'])
                ->reject(fn (MuayeneFormu $m): bool => $pasifler->mi($m->firma_id, $m->calisan_id, $m->calisan_ad_soyad));

            $this->esikGruplaVeGonder(
                kayitlar: $muayeneler,
                tarihCoz: fn (MuayeneFormu $m): ?string => $m->onerilen_kontrol_tarihi?->toDateString(),
                firmaIdCoz: fn (MuayeneFormu $m): int => (int) $m->firma_id,
                hedefTarihler: $hedefTarihler,
                firmalar: $firmalar,
                tur: 'muayene',
                sablonAdi: $this->sablonCoz('muayene'),
                mesajUret: fn (int $adet, int $gun): string => "{$adet} çalışan için periyodik muayene tarihi {$gun} gün içinde yaklaşıyor",
                link: url('/isyeri/egitim-saglik'),
                kuyrugaBirak: $kuyrugaBirak,
            );
        }

        $this->info("WhatsApp İSG hatırlatma taraması tamamlandı ({$tarihIso}): {$kuyrugaAlinan} kuyruğa alındı, {$atlanan} mükerrer atlandı.");

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, mixed>  $kayitlar
     * @param  array<string, int>  $hedefTarihler
     * @param  Collection<int, Firma>  $firmalar
     */
    private function esikGruplaVeGonder(
        Collection $kayitlar,
        callable $tarihCoz,
        callable $firmaIdCoz,
        array $hedefTarihler,
        Collection $firmalar,
        string $tur,
        string $sablonAdi,
        callable $mesajUret,
        string $link,
        callable $kuyrugaBirak,
    ): void {
        $sayac = [];
        foreach ($kayitlar as $kayit) {
            $tarihIso = $tarihCoz($kayit);
            if (! is_string($tarihIso) || ! isset($hedefTarihler[$tarihIso])) {
                continue;
            }
            $firmaId = (int) $firmaIdCoz($kayit);
            $gun = $hedefTarihler[$tarihIso];
            $sayac[$firmaId][$gun] = ($sayac[$firmaId][$gun] ?? 0) + 1;
        }

        foreach ($sayac as $firmaId => $esikler) {
            $firma = $firmalar->get((int) $firmaId);
            if (! $firma) {
                continue;
            }
            foreach ($esikler as $gun => $adet) {
                $kuyrugaBirak(
                    firma: $firma,
                    tur: $tur,
                    sablonAdi: $sablonAdi,
                    parametreler: [
                        (string) $firma->unvan,
                        (string) $mesajUret($adet, $gun),
                        $link,
                    ],
                    dedupBilesen: "f{$firma->id}:g{$gun}",
                );
            }
        }
    }

    /** @return array<int, string> */
    private function firmaTelefonlari(Firma $firma, ?string $ozelTelefon = null): array
    {
        $adaylar = [];

        if (filled($ozelTelefon)) {
            $adaylar[] = (string) $ozelTelefon;
        }

        foreach ($firma->isyeriHesaplari ?? [] as $hesap) {
            if (filled($hesap->telefon)) {
                $adaylar[] = (string) $hesap->telefon;
            }
        }

        if ($adaylar === [] && filled($firma->telefon)) {
            $adaylar[] = (string) $firma->telefon;
        }

        $benzersiz = [];
        foreach ($adaylar as $ham) {
            $norm = WhatsAppServisi::telefonNormalize($ham);
            if ($norm !== null) {
                $benzersiz[$norm] = $norm;
            }
        }

        return array_values($benzersiz);
    }

    /**
     * Tür bazlı Meta şablon adını çözer; türe özel şablon tanımlı değilse
     * genel onaylı varsayılan şablona (`WHATSAPP_TEMPLATE_NAME` / `isg_teblig_bildirimi`) düşer.
     */
    private function sablonCoz(string $tur): string
    {
        $ozel = trim((string) config("services.whatsapp.templates.{$tur}", ''));
        if ($ozel !== '') {
            return $ozel;
        }

        $genel = trim((string) config('services.whatsapp.template_name', ''));
        if ($genel !== '') {
            return $genel;
        }

        return 'isg_teblig_bildirimi';
    }
}
