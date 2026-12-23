<?php

namespace App\Filament\Isyeri\Pages;

use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\MuayeneFormu;
use App\Models\SaglikGozetimi;
use App\Support\MuayeneFormuUretici;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * İşveren (/isyeri) — Eğitim & Sağlık Takvimi (Salt Okunur).
 * Yalnızca süresi yaklaşan/geçen eğitim ve periyodik sağlık muayenelerini takip eder.
 * KVKK m.6 & 6331 m.15/5 gereği tıbbi tanı/tetkik detayları gösterilmez, yalnızca tarih ve durum sunulur.
 */
class IsyeriEgitimSaglik extends Page
{
    protected string $view = 'filament.isyeri.pages.isyeri-egitim-saglik';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|UnitEnum|null $navigationGroup = '4. Eğitim ve Sağlık';

    protected static ?string $navigationLabel = 'Eğitim & Sağlık Takvimi';

    protected static ?string $title = 'Eğitim & Sağlık Takvimi (Süre Takibi)';

    protected static ?string $slug = 'egitim-saglik';

    protected static ?int $navigationSort = 1;

    #[Computed]
    public function firma(): Firma
    {
        /** @var IsyeriHesabi $hesap */
        $hesap = Filament::auth()->user();

        return Firma::with(['igu', 'isyeriHekimi'])->findOrFail($hesap->firma_id);
    }

    /** @return Collection<int, array{baslik: string, belge_no: string, tarih: string, yenileme: string, kalan_gun: ?int, kisi_sayisi: int, durum: string}> */
    #[Computed]
    public function egitimTakvimi(): Collection
    {
        $bugun = now()->startOfDay();
        $egitimYil = match ($this->firma->tehlike_sinifi) {
            'cok_tehlikeli' => 1,
            'az_tehlikeli' => 3,
            default => 2,
        };

        return EgitimKatilim::query()
            ->where('firma_id', $this->firma->id)
            ->latest('belge_tarihi')
            ->latest('id')
            ->get()
            ->map(function (EgitimKatilim $e) use ($bugun, $egitimYil): array {
                $yenileme = $e->belge_tarihi ? $e->belge_tarihi->copy()->addYears($egitimYil)->startOfDay() : null;
                $kalan = $yenileme ? (int) $bugun->diffInDays($yenileme, false) : null;

                return [
                    'baslik' => $e->basliklarEtiketi(),
                    'belge_no' => (string) ($e->belge_no ?: '—'),
                    'tarih' => $e->belge_tarihi?->format('d.m.Y') ?? '—',
                    'yenileme' => $yenileme?->format('d.m.Y') ?? '—',
                    'kalan_gun' => $kalan,
                    'kisi_sayisi' => $e->katilimciSayisi(),
                    'durum' => $kalan === null ? 'belirsiz' : ($kalan < 0 ? 'gecmis' : ($kalan <= 30 ? 'yaklasan' : 'guncel')),
                ];
            })
            ->sortBy(fn (array $x) => $x['kalan_gun'] ?? 99999)
            ->values();
    }

    /**
     * KVKK uyumlu salt tarih/durum sağlık muayene takvimi (tıbbi tanı ve tetkik sonuçları kesinlikle dahil edilmez).
     *
     * @return Collection<int, array{ad_soyad: string, tur: string, son_tarih: string, sonraki_tarih: string, kalan_gun: ?int, durum: string}>
     */
    #[Computed]
    public function saglikTakvimi(): Collection
    {
        $bugun = now()->startOfDay();
        $satirlar = collect();

        // 1) EK-2 Muayene Formları — yalnızca kimlik adı + tarih + uygunluk durumu (tıbbi tanı/not alanları SEÇİLMEZ)
        $kanaatEtiket = [
            'uygun' => ['Çalışmaya Uygun', 'success'],
            'sartli_uygun' => ['Şartlı Uygun', 'warning'],
            'sartli' => ['Şartlı Uygun', 'warning'],
            'uygun_degil' => ['Uygun Değil', 'danger'],
        ];

        $gorulenAnahtar = [];
        $pasifler = \App\Support\PasifCalisanlar::icin($this->firma->id);

        MuayeneFormu::query()
            ->where('firma_id', $this->firma->id)
            ->latest('muayene_tarihi')
            ->latest('id')
            ->get(['id', 'calisan_id', 'calisan_ad_soyad', 'muayene_turu', 'muayene_tarihi', 'onerilen_kontrol_tarihi', 'sonuc_kanaati'])
            ->reject(fn (MuayeneFormu $m) => $pasifler->mi($this->firma->id, $m->calisan_id, $m->calisan_ad_soyad))
            ->each(function (MuayeneFormu $m) use ($bugun, $satirlar, $kanaatEtiket, &$gorulenAnahtar): void {
                $adAnahtar = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $m->calisan_ad_soyad)), 'UTF-8');
                $anahtar = $m->calisan_id ? 'id:'.$m->calisan_id : ($adAnahtar !== '' ? 'ad:'.$adAnahtar : 'm:'.$m->id);
                if (isset($gorulenAnahtar[$anahtar])) {
                    return;
                }
                $gorulenAnahtar[$anahtar] = true;
                if ($adAnahtar !== '') {
                    $gorulenAnahtar['ad:'.$adAnahtar] = true;
                }

                $sonraki = $m->onerilen_kontrol_tarihi ? Carbon::parse($m->onerilen_kontrol_tarihi)->startOfDay() : null;
                $kalan = $sonraki ? (int) $bugun->diffInDays($sonraki, false) : null;
                [$uygunlukEtiket, $uygunlukRenk] = $kanaatEtiket[(string) $m->sonuc_kanaati] ?? ['Belirtilmemiş', 'gray'];

                $satirlar->push([
                    'muayene_id' => filled($m->sonuc_kanaati) ? $m->id : null,
                    'ad_soyad' => (string) ($m->calisan_ad_soyad ?: 'Çalışan'),
                    'tur' => $m->muayene_turu === 'ise_giris' ? 'İşe Giriş Muayenesi' : 'Periyodik Muayene',
                    'son_tarih' => $m->muayene_tarihi?->format('d.m.Y') ?? '—',
                    'sonraki_tarih' => $sonraki?->format('d.m.Y') ?? '—',
                    'kalan_gun' => $kalan,
                    'durum' => $kalan === null ? 'belirsiz' : ($kalan < 0 ? 'gecmis' : ($kalan <= 30 ? 'yaklasan' : 'guncel')),
                    'uygunluk' => $uygunlukEtiket,
                    'uygunluk_renk' => $uygunlukRenk,
                ]);
            });

        // 2) Sağlık Gözetimi satırları — yalnızca ad, tür, tarih ve uygunluk (tıbbi not/değer gizli, EK-2 ile çiftlenmez)
        $gozetim = SaglikGozetimi::query()->where('firma_id', $this->firma->id)->first();
        foreach ($pasifler->suz($gozetim?->satirlar ?? [], $this->firma->id) as $s) {
            if (! is_array($s) || empty($s['sonraki_tarih'])) {
                continue;
            }
            $adAnahtar = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) ($s['calisan_adi'] ?? ''))), 'UTF-8');
            if ($adAnahtar !== '' && isset($gorulenAnahtar['ad:'.$adAnahtar])) {
                continue;
            }
            $sonraki = Carbon::parse((string) $s['sonraki_tarih'])->startOfDay();
            $kalan = (int) $bugun->diffInDays($sonraki, false);
            [$uygunlukEtiket, $uygunlukRenk] = $kanaatEtiket[(string) ($s['sonuc'] ?? '')] ?? ['Bekliyor', 'gray'];

            $satirlar->push([
                'muayene_id' => null,
                'ad_soyad' => (string) ($s['calisan_adi'] ?: 'Çalışan'),
                'tur' => 'Periyodik Sağlık Gözetimi',
                'son_tarih' => ! empty($s['tarih']) ? Carbon::parse((string) $s['tarih'])->format('d.m.Y') : '—',
                'sonraki_tarih' => $sonraki->format('d.m.Y'),
                'kalan_gun' => $kalan,
                'durum' => $kalan < 0 ? 'gecmis' : ($kalan <= 30 ? 'yaklasan' : 'guncel'),
                'uygunluk' => $uygunlukEtiket,
                'uygunluk_renk' => $uygunlukRenk,
            ]);
        }

        return $satirlar->sortBy(fn (array $x) => $x['kalan_gun'] ?? 99999)->values();
    }

    /** KVKK m.6 & 6331 m.15/5 uyumlu İşveren Hekim Kanaat Belgesi PDF indir (tıbbi detay içermez). */
    public function kanaatPdfIndir(int $muayeneId): ?StreamedResponse
    {
        $m = MuayeneFormu::query()
            ->where('firma_id', $this->firma->id)
            ->find($muayeneId);

        if (! $m) {
            Notification::make()->title('Hekim kanaat belgesi bulunamadı')->danger()->send();

            return null;
        }

        return MuayeneFormuUretici::kanaatPdf($m);
    }
}
