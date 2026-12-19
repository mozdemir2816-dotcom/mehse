<?php

namespace App\Filament\Portal\Pages;

use App\Models\EgitimAtamasi;
use App\Models\EgitimDersIlerlemesi;
use App\Models\EgitimGirisi;
use App\Models\EgitimOlayi;
use App\Models\EgitimPaketiSorusu;
use App\Models\EgitimSinavSonucu;
use App\Support\UzaktanEgitimBelgesiUretici;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Çalışanın bir eğitimi izlediği / sınava girdiği ekran. Modlar:
 * on_test | izle | sinav | sonuc.
 *
 * Çalışanların İSG Eğitimleri Yönetmeliği (RG 02.04.2026) uyumu:
 * - Md.12/4 oturum giriş / son etkinlik (çıkış) ve fiilen izlenen süre
 *   `EgitimGirisi`ne yazılır.
 * - Md.12/5 ileri sarma engeli: ilerleme videonun konumundan değil, fiilen
 *   oynatılan saniyeden hesaplanır; sunucu, iki rapor arasında geçen gerçek
 *   süreden fazlasını kabul etmez. Sekme gizlenince video durur (tarayıcı).
 * - Md.12/5-c aktif katılım: belirli aralıkla açılır pencere + kısa soru.
 * - Md.16/1 ön test, Md.16/3 en az 60 puan ve üç sınav hakkı.
 */
class EgitimIzle extends Page
{
    protected string $view = 'filament.portal.pages.egitim-izle';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'izle/{atama}';

    protected static ?string $title = 'Eğitim';

    #[Url]
    public int $atama = 0;

    #[Url]
    public ?int $ders = null;

    #[Locked]
    public string $mod = 'izle';

    public ?int $aktifDersId = null;

    /** @var array<int, ?int> soru id => seçilen şık index */
    public array $cevaplar = [];

    /** @var array<int, array<string, mixed>> doğru cevap İÇERMEZ (istemciye gider) */
    #[Locked]
    public array $sinavSorulari = [];

    public ?EgitimSinavSonucu $sonSonuc = null;

    public function mount()
    {
        if (Filament::auth()->user()?->kvkk_onay_at === null) {
            return redirect(KvkkOnay::getUrl());
        }

        $a = $this->atamaKaydi();

        abort_unless($a !== null, 404);

        session()->put($this->oturumAnahtari('oturum'), EgitimGirisi::kaydet($a->calisan_id, $a->id)->id);

        $dersler = $a->paket->dersler;
        $this->aktifDersId = $dersler->firstWhere('id', $this->ders)?->id ?? $dersler->first()?->id;
        if ($this->aktifDersId) {
            $acilisAnahtari = $this->oturumAnahtari('ders-acilis-'.$this->aktifDersId);
            if (! session()->has($acilisAnahtari)) {
                session()->put($acilisAnahtari, now()->getTimestamp());
            }
        }

        if ($a->basariliMi()) {
            $this->mod = 'sonuc';
            $this->sonSonuc = $a->sonSinav();
        } elseif ($a->onTestBekliyorMu()) {
            $this->soruHazirla($a, 'on_test');
            $this->mod = 'on_test';

            if (! $a->olaylar()->where('tur', 'on_test')->exists()) {
                EgitimOlayi::yaz($a->id, 'on_test', 'Ön test başladı', count($this->sinavSorulari).' soru.', $a->calisan_id);
            }
        }
    }

    #[Computed]
    public function atamaKaydi(): ?EgitimAtamasi
    {
        return EgitimAtamasi::query()
            ->where('calisan_id', Filament::auth()->id())
            ->with(['paket.dersler', 'paket.sorular', 'ilerlemeler', 'calisan.firma'])
            ->find($this->atama);
    }

    #[Computed]
    public function izlenenDersIdler(): array
    {
        return $this->atamaKaydi()?->ilerlemeler->where('izlendi', true)->pluck('egitim_dersi_id')->all() ?? [];
    }

    /** Video arasında sorulacak kısa sorular (doğru cevap gönderilmez). */
    #[Computed]
    public function yoklamaSorulari(): array
    {
        return $this->atamaKaydi()?->paket->sorular->shuffle()->take(10)
            ->map(fn (EgitimPaketiSorusu $s) => ['id' => $s->id, 'soru' => $s->soru, 'secenekler' => $s->secenekler])
            ->values()->all() ?? [];
    }

    public function dersSec(int $dersId): void
    {
        // Tam sayfa geçiş: yeni dersin oynatıcı betiği temiz başlar.
        $this->redirect(static::getUrl(['atama' => $this->atama]).'?ders='.$dersId);
    }

    /**
     * Tarayıcıdan ~15 sn'de bir: dersin oynatıcıdaki konumu, son rapordan beri
     * fiilen oynatılan saniye ve video süresi. Oynatma süresi sunucuda, son
     * rapordan beri geçen gerçek süreyle sınırlanır (ileri sarma / sahte artış
     * sayılmaz); konum yalnız oynatılan kadar ilerleyebilir.
     */
    public function dersIlerleme(int $dersId, int $konumSn, int $artisSn, int $sureSn = 0): void
    {
        $a = $this->atamaKaydi();
        $ders = $a?->paket->dersler->firstWhere('id', $dersId);

        if (! $a || ! $ders) {
            return;
        }

        $simdi = now()->getTimestamp();
        // Paralel sekme atlatmasını önlemek için zaman kilidi çalışan bazında tekildir (Md.12/5).
        $anahtar = 'uzaktan_egitim_calisan_son_'.$a->calisan_id;
        $son = session()->get($anahtar);
        $izinli = $son === null ? 20 : max(0, $simdi - $son + 3);
        session()->put($anahtar, $simdi);

        $artis = max(0, min($artisSn, $izinli, 120));

        // İstemciden gelen $sureSn asla ortak `egitim_dersleri.sure_sn` kaydını ezmez (süre zehirleme engeli).
        $ilerleme = EgitimDersIlerlemesi::firstOrNew(['egitim_atamasi_id' => $a->id, 'egitim_dersi_id' => $dersId]);
        if (! $ilerleme->exists) {
            EgitimOlayi::yaz($a->id, 'oturum', $ders->siraEtiketi().'. ders başladı: '.$ders->baslik, null, $a->calisan_id);
        }
        $ilerleme->izlenen_sn = (int) $ilerleme->izlenen_sn + $artis;
        // Videoda en fazla fiilen oynatılan toplam süre kadar ileri gidilebilir.
        $ilerleme->son_konum_sn = max((int) $ilerleme->son_konum_sn, min(max(0, $konumSn), $ilerleme->izlenen_sn + 10));

        $sure = (int) ($ders->sure_sn ?: max(60, $sureSn));
        $yuzde = $sure > 0 ? min(100, (int) floor($ilerleme->izlenen_sn / $sure * 100)) : 0;
        $ilerleme->izleme_yuzdesi = max((int) $ilerleme->izleme_yuzdesi, $yuzde);

        $this->isaretle($ilerleme, $a);
        $this->oturum()?->nabiz($artis);
    }

    /** "İzledim" — YouTube dışı videolar (izleme süresi ölçülemez) için elle onay. */
    public function dersTamamla(int $dersId): void
    {
        $a = $this->atamaKaydi();
        $ders = $a?->paket->dersler->firstWhere('id', $dersId);

        if (! $a || ! $ders || $ders->saglayici === 'youtube') {
            return;
        }

        // RG 02.04.2026 Md.12/5: YouTube dışı videolarda 0. saniyede atlama engeli
        $acilisAnahtari = $this->oturumAnahtari('ders-acilis-'.$dersId);
        $acilis = (int) session()->get($acilisAnahtari, 0);
        if ($acilis === 0) {
            $acilis = now()->getTimestamp();
            session()->put($acilisAnahtari, $acilis);
        }
        $hedefSure = (int) ($ders->sure_sn ?: 60);
        $asgariSn = max(30, min(180, (int) floor($hedefSure * 0.5)));
        $gecen = max(0, now()->getTimestamp() - $acilis);
        if ($gecen < $asgariSn) {
            $kalan = $asgariSn - $gecen;
            Notification::make()
                ->warning()
                ->title('Ders süresi henüz dolmadı')
                ->body("Bu dersi tamamlayabilmek için en az {$kalan} saniye daha izlemeniz gerekiyor (RG 02.04.2026 Md.12/5).")
                ->send();

            return;
        }

        $ilerleme = EgitimDersIlerlemesi::firstOrNew(['egitim_atamasi_id' => $a->id, 'egitim_dersi_id' => $dersId]);
        $ilerleme->izlenen_sn = max((int) $ilerleme->izlenen_sn, $gecen);
        $ilerleme->izleme_yuzdesi = 100;
        $this->isaretle($ilerleme, $a);
        $this->oturum()?->nabiz();

        Notification::make()->title('Ders izlendi olarak işaretlendi')->success()->send();
    }

    private function isaretle(EgitimDersIlerlemesi $ilerleme, EgitimAtamasi $a): void
    {
        if (! $ilerleme->izlendi && $ilerleme->izleme_yuzdesi >= $a->paket->video_zorunlu_yuzde) {
            $ilerleme->izlendi = true;
            $ilerleme->izlendi_at = now();
            $dersAdi = $a->paket->dersler->firstWhere('id', $ilerleme->egitim_dersi_id);
            EgitimOlayi::yaz($a->id, 'oturum', ($dersAdi ? $dersAdi->siraEtiketi().'. ders tamamlandı: '.$dersAdi->baslik : 'Ders tamamlandı'),
                'İzlenen süre: '.floor(((int) $ilerleme->izlenen_sn) / 60).' dk '.((int) $ilerleme->izlenen_sn % 60).' sn', $a->calisan_id);
        }

        $ilerleme->save();

        unset($this->atamaKaydi, $this->izlenenDersIdler);
        $a->durumuTazele();
    }

    /**
     * Tarayıcıdan: çalışan eğitim ekranından ayrıldı (başka sekme / pencere). Video
     * zaten durur; burada yalnız uyarı olarak kayda geçer (Md.12/4). Aynı ayrılışta
     * iki olay (sekme + pencere) birlikte gelirse tek kayıt tutulur.
     */
    public function ekrandanAyrildi(string $neden = 'sekme', ?int $dersId = null): void
    {
        $a = $this->atamaKaydi();
        if (! $a) {
            return;
        }

        $anahtar = $this->oturumAnahtari('ayrilma');
        $simdi = now()->getTimestamp();
        if ($simdi - (int) session()->get($anahtar, 0) < 4) {
            return;
        }
        session()->put($anahtar, $simdi);

        $ders = $dersId ? $a->paket->dersler->firstWhere('id', $dersId) : null;
        $yer = $ders ? $ders->siraEtiketi().'. ders — '.$ders->baslik : 'eğitim ekranı';
        $sayi = $a->olaylar()->where('baslik', 'Eğitim ekranından ayrıldı')->count() + 1;

        EgitimOlayi::yaz($a->id, 'uyari', 'Eğitim ekranından ayrıldı',
            $yer.': '.($neden === 'pencere' ? 'başka pencereye ya da uygulamaya geçti' : 'başka sekmeye geçti').' ('.$sayi.' kez). Bu sırada video durdu ve süre sayılmadı.', $a->calisan_id);
    }

    /** Ön test sonuç ekranından derslere geçiş. */
    public function derslereGec(): void
    {
        if ($this->mod === 'on_test_sonuc') {
            $this->mod = 'izle';
        }
    }

    /** Sayfa açıkken dakikada bir — oturumun son etkinliği (çıkış saati). */
    public function nabiz(): void
    {
        $this->oturum()?->nabiz();
    }

    /** Aktif katılım penceresine verilen cevap (Md.12/5-c). */
    public function yoklamaCevap(int $soruId, int $secenek): void
    {
        $this->oturum()?->nabiz(0, true);
    }

    public function onTestiGonder(): void
    {
        $a = $this->atamaKaydi();
        $sunucuSorular = session()->get($this->oturumAnahtari('sorular_on_test'), []);

        if (! $a || $this->mod !== 'on_test' || ! $sunucuSorular) {
            return;
        }

        ['puan' => $puan, 'detay' => $detay] = $this->puanla('on_test');
        session()->forget([$this->oturumAnahtari('cevap_on_test'), $this->oturumAnahtari('sorular_on_test')]);
        $a->forceFill(['on_test_puani' => $puan, 'on_test_cevaplar' => $detay, 'on_test_at' => now()])->save();

        $dogru = collect($detay)->filter(fn ($c) => (int) $c['verilen_index'] === (int) $c['dogru_index'])->count();
        EgitimOlayi::yaz($a->id, 'on_test', 'Ön test bitti',
            $puan.' puan ('.count($detay).' sorudan '.$dogru.' doğru) · Seviye: '.EgitimAtamasi::seviyeEtiketi($puan).'.', $a->calisan_id);

        $this->sinavSorulari = [];
        $this->cevaplar = [];
        $this->mod = 'on_test_sonuc';
        unset($this->atamaKaydi);

        Notification::make()->title('Seviye tespit testi kaydedildi')->body('Şimdi derslere başlayabilirsiniz.')->success()->send();
    }

    public function sinavaBasla(): void
    {
        $a = $this->atamaKaydi();

        if (! $a || ! $a->tumDerslerIzlendiMi()) {
            Notification::make()->title('Önce tüm dersleri izlemelisiniz')->warning()->send();

            return;
        }

        if ($a->kalanSinavHakki() < 1) {
            return;
        }

        $this->soruHazirla($a, 'final');
        $this->mod = 'sinav';
        EgitimOlayi::yaz($a->id, 'sinav', 'Final sınavı başladı', ($a->sonrakiDeneme()).'. deneme · '.count($this->sinavSorulari).' soru.', $a->calisan_id);
    }

    public function sinaviGonder(): void
    {
        $a = $this->atamaKaydi();
        $sunucuSorular = session()->get($this->oturumAnahtari('sorular_final'), []);

        if (! $a || $this->mod !== 'sinav' || ! $sunucuSorular) {
            return;
        }

        // Video izleme ve sınav hakkı şartlarını gönderim anında da doğrula (Md.12/5 & Md.16/3).
        if (! $a->tumDerslerIzlendiMi() || $a->kalanSinavHakki() < 1) {
            Notification::make()->title('Sınav koşulları sağlanmıyor')->danger()->send();

            return;
        }

        $cevaplanan = collect($sunucuSorular)
            ->filter(fn (array $s) => isset($this->cevaplar[$s['id']]) && $this->cevaplar[$s['id']] !== null && $this->cevaplar[$s['id']] !== '')
            ->count();

        if ($cevaplanan < count($sunucuSorular)) {
            Notification::make()->title('Tüm soruları cevaplayın')->warning()->send();

            return;
        }

        $kilit = Cache::lock('uzaktan_egitim_sinav_'.$a->id, 10);
        if (! $kilit->get()) {
            return;
        }

        try {
            ['puan' => $puan, 'detay' => $cevapDetay] = $this->puanla('final');
            session()->forget([$this->oturumAnahtari('cevap_final'), $this->oturumAnahtari('sorular_final')]);
            $gecti = $puan >= $a->gecmePuani();

            $sonuc = $a->sinavSonuclari()->create([
                'deneme_no' => $a->sonrakiDeneme(),
                'puan' => $puan,
                'gecti' => $gecti,
                'cevaplar' => $cevapDetay,
                'tamamlandi_at' => now(),
            ]);

            $a->durumuTazele();
            $this->oturum()?->nabiz();

            EgitimOlayi::yaz($a->id, 'sinav', 'Final sınavı bitti',
                $sonuc->deneme_no.'. deneme · '.$puan.' puan · '.($gecti ? 'GEÇTİ' : 'KALDI').' (geçme: '.$a->gecmePuani().').', $a->calisan_id);
            if ($gecti) {
                EgitimOlayi::yaz($a->id, 'tamamlama', 'Eğitim tamamlandı', 'Final sınavı başarıyla geçildi; onay ve belge adımları başlar.', $a->calisan_id);
            }

            $this->sonSonuc = $sonuc;
            $this->mod = 'sonuc';
            $this->sinavSorulari = [];
            unset($this->atamaKaydi);

            if (! $gecti && $a->kalanSinavHakki() < 1) {
                // Md.16/3: üç sınavda da başarısız → temel eğitime yeniden katılır.
                $a->yenidenBaslat();
                unset($this->atamaKaydi, $this->izlenenDersIdler);

                Notification::make()
                    ->title("Sınav puanınız: %{$puan}. Sınav hakkınız doldu.")
                    ->body('Yönetmelik gereği eğitime baştan başlamanız gerekiyor; dersler sıfırlandı.')
                    ->danger()->persistent()->send();

                return;
            }

            Notification::make()
                ->title($gecti ? "Tebrikler! Sınavı %{$puan} ile geçtiniz." : "Sınav puanınız: %{$puan} (geçme: %{$a->gecmePuani()})")
                ->{$gecti ? 'success' : 'danger'}()
                ->send();
        } finally {
            $kilit->release();
        }
    }

    public function tekrarDene(): void
    {
        $this->mod = 'izle';
        $this->sonSonuc = null;
    }

    public function belgeIndir()
    {
        $a = $this->atamaKaydi();

        if (! $a || ! $a->belgeAcikMi()) {
            return null;
        }

        return UzaktanEgitimBelgesiUretici::pdf($a);
    }

    /** Soruları hazırlar; tam soru seti ve doğru cevaplar tür bazında yalnız sunucu oturumunda tutulur. */
    private function soruHazirla(EgitimAtamasi $a, string $tur): void
    {
        // Final denemelerinde önceki denemelerde sorulan sorular (havuz yetiyorsa) tekrar gelmez.
        $haric = $tur === 'final'
            ? $a->donemSinavlari()->get()->flatMap(fn ($s) => collect($s->cevaplar ?? [])->pluck('id'))->filter()->all()
            : [];
        $sorular = $a->paket->sinavSorulari($tur, $haric);
        $gorunumSorulari = collect($sorular)->map(fn (array $s) => collect($s)->except('dogru_index')->all())->values()->all();

        session()->put($this->oturumAnahtari('cevap_'.$tur), collect($sorular)->pluck('dogru_index', 'id')->all());
        session()->put($this->oturumAnahtari('sorular_'.$tur), $gorunumSorulari);

        $this->sinavSorulari = $gorunumSorulari;
        $this->cevaplar = [];
    }

    /** @return array{puan: int, detay: array<int, array<string, mixed>>} */
    private function puanla(string $tur): array
    {
        $dogrular = session()->get($this->oturumAnahtari('cevap_'.$tur), []);
        $sorular = session()->get($this->oturumAnahtari('sorular_'.$tur), []);
        $dogru = 0;
        $detay = [];

        foreach ($sorular as $s) {
            $verilen = (int) ($this->cevaplar[$s['id']] ?? -1);
            $dogruIndex = (int) ($dogrular[$s['id']] ?? -2);
            $dogru += $verilen === $dogruIndex ? 1 : 0;

            $detay[] = [
                'id' => $s['id'],
                'soru' => $s['soru'],
                'secenekler' => $s['secenekler'],
                'dogru_index' => $dogruIndex,
                'verilen_index' => $verilen,
            ];
        }

        return ['puan' => (int) round($dogru / max(1, count($sorular)) * 100), 'detay' => $detay];
    }

    private function oturumAnahtari(string $tur): string
    {
        return 'uzaktan_egitim_'.$tur.'_'.$this->atama;
    }

    private function oturum(): ?EgitimGirisi
    {
        $a = $this->atamaKaydi();
        $id = session()->get($this->oturumAnahtari('oturum'));

        $giris = $id ? EgitimGirisi::query()->where('egitim_atamasi_id', $a?->id)->find($id) : null;

        // Uzun aradan (sayfa açık bırakılıp) dönülmüşse yeni oturum açılır.
        if ($giris && ($giris->cikis_at ?? $giris->giris_at)->lt(now()->subMinutes(EgitimGirisi::TEKRAR_DK))) {
            $giris = null;
        }

        if (! $giris && $a) {
            $giris = EgitimGirisi::kaydet($a->calisan_id, $a->id);
            session()->put($this->oturumAnahtari('oturum'), $giris->id);
        }

        return $giris;
    }
}
