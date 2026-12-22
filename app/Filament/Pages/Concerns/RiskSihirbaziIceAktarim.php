<?php

namespace App\Filament\Pages\Concerns;

use App\Filament\Concerns\SinirliErisim;
use App\Filament\Resources\RiskDegerlendirmesis\RiskDegerlendirmesiResource;
use App\Models\Firma;
use App\Models\FirmaJsa;
use App\Models\IsgProfesyoneli;
use App\Models\JsaSablonu;
use App\Models\RiskDegerlendirmesi;
use App\Models\RiskMaddesi;
use App\Models\RiskSablonu;
use App\Models\Tehlike;
use App\Models\TehlikeKategorisi;
use App\Support\EkipmanRiskKutuphanesi;
use App\Support\FirmaRiskBildirimQrUretici;
use App\Support\GeminiRiskPdfOkuyucu;
use App\Support\GeminiRiskPuanTamamlayici;
use App\Support\KutuphaneEksikleri;
use App\Support\NaceGrubu;
use App\Support\RiskDegerlendirmesiExcelOkuyucu;
use App\Support\RiskDegerlendirmesiOlusturucu;
use App\Support\RiskKutuphanesi;
use App\Support\RiskMaddeMukerrer;
use App\Support\RiskSkorlama;
use App\Support\RiskUretici;
use App\Support\SaglikGuvenlikPlaniUretici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use UnitEnum;

/**
 * [M5] RiskSihirbazi: Sektör şablonları, Excel/PDF içe aktarım ve AI puan tamamlama akışları.
 */
trait RiskSihirbaziIceAktarim
{
    /** AI'da seçilen sektör için kayıtlı şablonlar (kısayol). */
    public function aiSektorSablonlari()
    {
        if (! $this->aiSektor) {
            return collect();
        }

        return RiskSablonu::query()
            ->gorunur(Filament::auth()->id())
            ->where('sektor', $this->aiSektor)
            ->latest()
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Adım 3 — "Şablonlar & Paylaşılanlar" (sektör bazlı)
    |--------------------------------------------------------------------------
    */

    /** @return Collection<string, Collection> sektör etiketi => şablonlar (seçili puanlama yöntemine göre) */
    public function sablonlar()
    {
        return RiskSablonu::query()
            ->gorunur(Filament::auth()->id())
            ->where('yontem', $this->yontem)
            ->orderByDesc('kullanim_sayisi')
            ->latest()
            ->get()
            ->groupBy(fn (RiskSablonu $s) => $s->sektorEtiketi());
    }

    /**
     * Bu sayıdan çok maddeli şablonlar (ör. 1.671 maddelik sektörel "master" analiz)
     * etkileşimli sihirbaz adımına yüklenmez — binlerce Livewire form input'u tarayıcıyı
     * kilitler, her istek payload sınırını aşar. Onun yerine doğrudan Risk Değerlendirmesi
     * oluşturulup sayfalı düzenleme tablosuna yönlendirilir.
     */
    private const SABLON_DOGRUDAN_ESIGI = 250;

    public function sablonUygula(int $id)
    {
        $sablon = RiskSablonu::gorunur(Filament::auth()->id())->find($id);

        if (! $sablon) {
            return null;
        }

        $maddeler = $sablon->maddeleriKopyala();

        if (count($maddeler) > self::SABLON_DOGRUDAN_ESIGI) {
            return $this->buyukSablonuDogrudanUygula($sablon, $maddeler);
        }

        abort_if(Filament::auth()->user()?->hekimMi(), 403);

        $eklenen = 0;
        $atlanan = 0;
        foreach ($maddeler as $madde) {
            if (RiskMaddeMukerrer::mevcutMu($this->secilenler, $madde)) {
                $atlanan++;

                continue;
            }

            $this->secilenler[] = $madde;
            $eklenen++;
        }

        $this->yontem = $sablon->yontem;
        $sablon->kullanildi();

        $ozet = $eklenen.' madde eklendi · toplam '.count($this->secilenler).' madde';
        if ($atlanan > 0) {
            $ozet .= " ({$atlanan} mükerrer atlandı)";
        }

        Notification::make()
            ->title($sablon->ad.' uygulandı')
            ->body($ozet)
            ->success()->send();

        if (count($this->secilenler) > 0) {
            $this->adim = 4;
        }

        return null;
    }

    /**
     * Çok maddeli şablonu doğrudan yeni bir Risk Değerlendirmesine yazar (sihirbaza
     * yüklemeden) ve düzenleme sayfasına yönlendirir. Puan/düzey satır bazında
     * `RiskSkorlama` ile hesaplanıp toplu insert edilir (model `saving` hook'u
     * tek tek çalışmasın diye).
     */
    private function buyukSablonuDogrudanUygula(RiskSablonu $sablon, array $maddeler)
    {
        abort_if(Filament::auth()->user()?->hekimMi(), 403);

        if (! $this->firmaId) {
            Notification::make()
                ->title('Önce 1. adımdan bir firma seçin')
                ->body(count($maddeler).' maddelik şablon, seçilen firmaya doğrudan bir risk değerlendirmesi olarak uygulanacak.')
                ->warning()->send();
            $this->adim = 1;

            return null;
        }

        $firma = Firma::query()->calismaPortfoyu()->find($this->firmaId);

        if (! $firma) {
            return null;
        }

        $rd = RiskDegerlendirmesiOlusturucu::maddelerdenOlustur(
            $firma, $sablon->yontem, $maddeler,
            $this->raporTarihi, $this->gecerlilikTarihi,
            $this->etkilenenDiger, $this->varsayilanTermin,
            iguId: $this->iguId,
        );

        $sablon->kullanildi();

        Notification::make()
            ->title($sablon->ad.' uygulandı')
            ->body($rd->maddeler()->count().' madde ile yeni risk değerlendirmesi oluşturuldu.')
            ->success()->send();

        return $this->redirect(RiskDegerlendirmesiResource::getUrl('edit', ['record' => $rd]));
    }

    /*
    |--------------------------------------------------------------------------
    | Adım 3 — "Risk Değerlendirmenizden Yükleyin" alt akışı
    |--------------------------------------------------------------------------
    */

    public function excelIceAktar(): void
    {
        $this->validate(['excelDosya' => 'required|file|mimes:xlsx,xls,csv']);

        $yol = $this->excelDosya->getRealPath();

        // Yöntem adım 1'de seçilir ve Excel yüklemesi onu değiştirmez; dosya seçilen
        // yöntemin şablonuna uymuyorsa içe aktarma yapılmaz.
        $hazopDosyasi = EkipmanRiskKutuphanesi::hazopMi($yol);

        if ($hazopDosyasi !== ($this->yontem === 'hazop')) {
            Notification::make()->title('Yöntem uyuşmuyor')
                ->body($hazopDosyasi
                    ? 'Bu dosya HAZOP şablonu; seçili yöntem "'.config('isg.risk_yontemleri.'.$this->yontem).'". Yöntemi HAZOP yapmak için adım 1\'e dönün.'
                    : 'Bu dosya HAZOP şablonu değil; seçili yöntem HAZOP. Yöntemi değiştirmek için adım 1\'e dönün.')
                ->danger()->send();

            return;
        }

        if ($hazopDosyasi) {
            try {
                $adaylar = EkipmanRiskKutuphanesi::hazopAdaylari($yol, $this->excelDosya->getClientOriginalName());
            } catch (\Throwable $e) {
                Notification::make()->title('Dosya okunamadı')->body($e->getMessage())->danger()->send();

                return;
            }

            $this->excelAdaylar = $adaylar;
            $this->excelHatalar = [];

            Notification::make()->title('HAZOP dosyası okundu')
                ->body('Maddeler puansız eklenecek.')
                ->success()->send();
        } else {
            try {
                $sonuc = RiskDegerlendirmesiExcelOkuyucu::oku($yol);
            } catch (\Throwable $e) {
                Notification::make()->title('Dosya okunamadı')->body($e->getMessage())->danger()->send();

                return;
            }

            $this->excelAdaylar = $sonuc['adaylar'];
            $this->excelHatalar = $sonuc['hatalar'];
        }

        // Kullanıcının kendi belgesindeki maddeler zaten kendi onayından geçmiş
        // kabul edilir (kütüphane/AI önerilerinin aksine) — hepsi seçili gelir.
        $this->excelSecilenAdaylar = collect($this->excelAdaylar)->pluck('anahtar')->all();
        $this->excelTekrarBirlestir = false;
        $this->excelTekrarSayisi = count($this->excelAdaylar) - collect($this->excelAdaylar)
            ->map(fn ($a) => static::maddeKimligi($a))
            ->unique()
            ->count();
        $this->excelDosya = null;

        if (! $this->excelAdaylar) {
            Notification::make()->title('Madde bulunamadı')
                ->body($this->excelHatalar[0] ?? 'Dosyada tanınabilir bir risk tablosu bulunamadı.')
                ->danger()->send();
        }
    }

    /**
     * "PDF Yükleyin" — Gemini ile okunan maddeler AYNI excelAdaylar/excelSecilenAdaylar
     * durumuna yazılır; inceleme, seçim ve toplu ekleme akışının tamamı Excel ile
     * paylaşılır (bkz. GeminiRiskPdfOkuyucu::oku, "aday" şekli birebir aynı).
     */
    public function pdfIceAktar(): void
    {
        $this->validate(['pdfDosya' => 'required|file|mimes:pdf|max:15360']);

        $sonuc = GeminiRiskPdfOkuyucu::oku($this->pdfDosya->getRealPath());

        $this->excelAdaylar = $sonuc['adaylar'];
        $this->excelHatalar = $sonuc['hatalar'];
        $this->excelSecilenAdaylar = collect($this->excelAdaylar)->pluck('anahtar')->all();
        $this->excelTekrarBirlestir = false;
        $this->excelTekrarSayisi = count($this->excelAdaylar) - collect($this->excelAdaylar)
            ->map(fn ($a) => static::maddeKimligi($a))
            ->unique()
            ->count();
        $this->pdfDosya = null;

        if (! $this->excelAdaylar) {
            Notification::make()->title('Madde bulunamadı')
                ->body($this->excelHatalar[0] ?? 'PDF içinde tanınabilir bir risk tablosu bulunamadı.')
                ->danger()->send();
        }
    }

    public function excelAdayToggle(string $anahtar): void
    {
        $this->excelSecilenAdaylar = in_array($anahtar, $this->excelSecilenAdaylar, true)
            ? array_values(array_diff($this->excelSecilenAdaylar, [$anahtar]))
            : [...$this->excelSecilenAdaylar, $anahtar];
    }

    public function excelTumAdaylar(bool $sec): void
    {
        $this->excelSecilenAdaylar = $sec ? collect($this->excelAdaylar)->pluck('anahtar')->all() : [];
    }

    public function excelSecilenleriEkle()
    {
        // Büyük dosya + AI tamamlama toplamı 120 sn'yi aşabilir; sayfa çökmesin.
        @set_time_limit(app()->runningInConsole() ? 0 : 300);

        $secilenAdaylar = collect($this->excelAdaylar)
            ->filter(fn ($a) => in_array($a['anahtar'], $this->excelSecilenAdaylar, true));

        // Kullanıcı "tekrarları birleştir" dediyse aynı bölüm+faaliyet+tehlike+risk
        // olan satırları tek maddeye indir. Varsayılan: hepsini ekle.
        if ($this->excelTekrarBirlestir) {
            $secilenAdaylar = $secilenAdaylar->unique(fn ($a) => static::maddeKimligi($a));
        }

        $secilenAdaylar = $secilenAdaylar->values()->all();

        // 400+ madde → sihirbaza yükleme, doğrudan risk değerlendirmesi oluştur.
        if (count($secilenAdaylar) > self::EXCEL_DOGRUDAN_ESIGI) {
            return $this->excelDosyayiDogrudanUygula($secilenAdaylar);
        }

        // Kullanıcının kendi belgesindeki her satır eklenir — "aynı tehlike"
        // farklı bölüm/faaliyet/önlemle tekrar edebilir; birebir tekrarları da
        // kullanıcı bilinçli tutmuş olabilir (isterse "birleştir" ile indirir).
        $eklenen = 0;
        $eklenenler = [];
        $eklenenIndeksler = [];

        foreach ($secilenAdaylar as $aday) {
            $this->secilenler[] = $aday;
            $eklenenIndeksler[] = array_key_last($this->secilenler);
            $eklenenler[] = $aday;
            $eklenen++;
        }

        $this->excelAdaylar = [];
        $this->excelSecilenAdaylar = [];
        $this->excelTekrarSayisi = 0;
        $this->excelTekrarBirlestir = false;

        // Excel'deki O/Ş(/F) puanları, ekrandaki açılır listede yalnızca SEÇİLİ
        // puanlama yönteminin ölçek noktalarıyla (örn. 5x5 için 1-5) eşleşirse
        // görünür. Kullanıcının dosyası Fine-Kinney ölçeğinde (0.2/0.5/…/40 gibi
        // veya Frekans sütunu dolu) geldiyse yöntemi otomatik ona çevirmezsek
        // puanlar "kayboldu" gibi görünür — kullanıcı elle girmek zorunda kalır.
        // NOT: bu kontrol AI tamamlamadan ÖNCE yapılır — aksi halde AI, henüz
        // eski (yanlış) yönteme göre puan üretip ölçek dışı kalabilir.
        // Yöntem otomatik değişmez; puanlar seçilen yönteme uymuyorsa yalnız uyarılır.
        if ($eklenenler && $this->yontem === 'matris_5x5' && RiskSkorlama::fineKinneyeUyuyorMu($eklenenler)) {
            Notification::make()
                ->title('Puanlar Fine-Kinney ölçeğinde')
                ->body('Excel\'deki olasılık/şiddet değerleri 5x5 Matris ölçeğine uymuyor. Yöntem değişmedi; gerekirse adım 1\'den Fine-Kinney seçin.')
                ->warning()->send();
        }

        [$aiPuan, $aiOnlem] = $this->excelEksikleriAiIleTamamla($eklenenIndeksler);

        $mesaj = $eklenen.' risk maddesi eklendi';

        if ($aiPuan || $aiOnlem) {
            $ekler = collect([
                $aiPuan ? "{$aiPuan} puan" : null,
                $aiOnlem ? "{$aiOnlem} önlem" : null,
            ])->filter()->implode(' + ');
            $mesaj .= " ({$ekler} AI ile tamamlandı)";
        }

        Notification::make()->title($mesaj)->success()->send();

        if (count($this->secilenler) > 0) {
            $this->adim = 4;
        }

        return null;
    }

    /** Bir maddenin kimliği — tekrar tespitinde kullanılır (bölüm+faaliyet+tehlike+risk). */
    private static function maddeKimligi(array $m): string
    {
        return Str::lower(trim(
            ($m['bolum'] ?? '').'|'.($m['faaliyet'] ?? '').'|'.($m['tehlike'] ?? '').'|'.($m['risk'] ?? '')
        ));
    }

    /**
     * 400+ maddeli Excel dosyasını doğrudan yeni bir Risk Değerlendirmesine yazar
     * (sihirbaza yüklemeden) ve düzenleme sayfasına yönlendirir. İyileştirme
     * sonrası puanlar Excel'de doluysa alınır, boşsa model varsayımı (son_olasilik=1)
     * devreye girer.
     *
     * @param  array<int, array<string, mixed>>  $maddeler
     */
    private function excelDosyayiDogrudanUygula(array $maddeler)
    {
        if (! $this->firmaId) {
            Notification::make()
                ->title('Önce 1. adımdan bir firma seçin')
                ->body(count($maddeler).' maddelik dosya, seçilen firmaya doğrudan bir risk değerlendirmesi olarak uygulanacak.')
                ->warning()->send();
            $this->adim = 1;

            return null;
        }

        $firma = Firma::query()->calismaPortfoyu()->find($this->firmaId);

        if (! $firma) {
            return null;
        }

        $rd = RiskDegerlendirmesiOlusturucu::maddelerdenOlustur(
            $firma, $this->yontem, $maddeler,
            $this->raporTarihi, $this->gecerlilikTarihi,
            $this->etkilenenDiger, $this->varsayilanTermin,
            iguId: $this->iguId,
        );

        Notification::make()
            ->title($rd->maddeler()->count().' madde ile risk değerlendirmesi oluşturuldu')
            ->body('Dosya '.self::EXCEL_DOGRUDAN_ESIGI.' maddeyi aştığı için sihirbaza yüklenmeden doğrudan uygulandı; düzenleme sayfasına yönlendiriliyorsunuz.')
            ->success()->send();

        return $this->redirect(RiskDegerlendirmesiResource::getUrl('edit', ['record' => $rd]));
    }

    /**
     * Excel'den eklenen maddelerden Olasılık/Şiddet(/Frekans) veya Mevcut
     * Önlem metni boş kalanları AI ile tamamlar — kullanıcı isteği: "risk
     * değerlendirmesine yükleyeceğim tablolarda puanlama ve önlemler bölümü
     * boşsa yapay zeka doldursun". AI kapalıysa (API anahtarı yok) dokunmadan
     * bırakır, eski davranış (elle giriş) aynen sürer.
     *
     * @param  array<int, int>  $indeksler  $this->secilenler içindeki ilgili öğelerin indeksleri
     * @return array{0: int, 1: int} [AI ile puanlanan sayısı, AI ile önlem verilen sayısı]
     */
    private function excelEksikleriAiIleTamamla(array $indeksler): array
    {
        // HAZOP puansızdır; AI'nin puan üretmesi istenmez.
        if ($this->yontem === 'hazop') {
            return [0, 0];
        }

        if (! GeminiRiskPuanTamamlayici::aktifMi()) {
            return [0, 0];
        }

        GeminiRiskPuanTamamlayici::devreyiSifirla();

        $puanlanan = 0;
        $onlemli = 0;
        $fk = $this->fineKinney();
        $islenen = 0;

        foreach ($indeksler as $i) {
            // Gemini kota/hız sınırına takıldıysa ya da tek seferde çok fazla madde
            // varsa döngüyü kes — 120 sn'yi aşıp sayfa çökmemeli.
            if ($islenen >= self::AI_TOPLU_LIMIT || GeminiRiskPuanTamamlayici::devreKesikMi()) {
                break;
            }

            $m = $this->secilenler[$i];

            $puanEksik = blank($m['olasilik'] ?? null) || blank($m['siddet'] ?? null) || ($fk && blank($m['frekans'] ?? null));

            // "Mevcut önlem" AI'ya YALNIZCA hem mevcut önlem hem de öneri/alınacak
            // tedbir sütunu boşsa sorulur. Kullanıcının kendi tablosunda genelde
            // "Alınması Gereken Önlem" (oneri) dolu, "Mevcut Önlem" sütunu yoktur —
            // bu satırlar zaten kontrollü sayılır, AI ile 40 istek atıp sayfayı
            // kilitlemenin (ve kullanıcının belgesini "düzenlemenin") anlamı yok.
            $onlemEksik = blank($this->secilenler[$i]['mevcut_onlem'] ?? null) && blank($m['oneri'] ?? null);

            if ($puanEksik || $onlemEksik) {
                $islenen++;
            }

            if ($puanEksik) {
                $oneri = GeminiRiskPuanTamamlayici::oner(
                    $m['tehlike'] ?? '', $m['risk'] ?? null, $m['bolum'] ?? null, $m['faaliyet'] ?? null, $this->yontem,
                );

                if ($oneri) {
                    $this->secilenler[$i]['olasilik'] = $oneri['olasilik'];
                    $this->secilenler[$i]['siddet'] = $oneri['siddet'];

                    if ($fk) {
                        $this->secilenler[$i]['frekans'] = $oneri['frekans'];
                    }

                    $puanlanan++;
                }
            }

            if ($onlemEksik) {
                $onlem = GeminiRiskPuanTamamlayici::onlemOner(
                    $m['tehlike'] ?? '', $m['risk'] ?? null, $m['bolum'] ?? null, $m['faaliyet'] ?? null,
                );

                if ($onlem) {
                    $this->secilenler[$i]['mevcut_onlem'] = $onlem;
                    $onlemli++;
                }
            }
        }

        return [$puanlanan, $onlemli];
    }

    /** AI akışında "bu sektörün şablonunu direkt kullan". */
    public function aiSablonKullan(int $id)
    {
        return $this->sablonUygula($id);
    }

    public function sablonlaKaydet(): void
    {
        if (count($this->secilenler) === 0) {
            Notification::make()->title('Kaydedilecek madde yok')->danger()->send();

            return;
        }

        $sektor = $this->sablonSektor ?: $this->aiSektor;
        $sektorGecerli = $sektor && array_key_exists($sektor, config('isg.risk_ai.sektorler', []));

        RiskSablonu::olustur(
            Filament::auth()->user(),
            $this->sablonAd ?: (($this->firma?->unvan ?? 'Şablon').' — '.now()->format('d.m.Y')),
            $sektorGecerli ? $sektor : null,
            $sektorGecerli ? null : $sektor,
            $this->yontem,
            $this->secilenler,
        );

        $this->reset('sablonAd', 'sablonSektor');

        Notification::make()
            ->title('Sektör şablonu kaydedildi')
            ->body('Aynı sektörden yeni firmada "Şablonlar" yönteminden uygulayabilirsiniz.')
            ->success()->send();
    }

}
