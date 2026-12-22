<?php

namespace App\Support;

use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\SahaBulgusu;
use App\Models\TespitOneriDefteri;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Firmaya Toplu Tespit, Öneri ve DÖF İletim Raporu (PDF) Üreticisi.
 *
 * Seçili firmaya ait:
 *  1) Tespit ve Öneri Defteri maddelerini,
 *  2) Tüm DÖF Raporlarındaki (açık / kapatılan) maddeleri,
 *  3) Henüz defter/DÖF'e bağlanmamış bağımsız Saha Gözlem Bulgularını (mükerrer olmadan)
 * tek bir kurumsal A4 yatay PDF raporunda (özet KPI'lar + fotoğraf kanıt ekleri + imza bloğu) birleştirir.
 */
class TopluTespitDofUretici
{
    /**
     * @param  array{durum?: 'tumu'|'acik'|'kapali', tespitleri_dahil_et?: bool, dofleri_dahil_et?: bool, bulgulari_dahil_et?: bool, fotograflari_dahil_et?: bool}  $secenekler
     * @return array{
     *     firma: Firma,
     *     rapor_no: string,
     *     rapor_tarihi: string,
     *     kapsam_etiketi: string,
     *     ozet: array<string, int>,
     *     tespitler: array<int, array<string, mixed>>,
     *     dofler: array<int, array<string, mixed>>,
     *     bagimsiz_bulgular: array<int, array<string, mixed>>,
     *     fotograflar: array<int, array<string, mixed>>,
     *     fotograflari_dahil_et: bool,
     * }
     */
    public static function veriHazirla(Firma $firma, array $secenekler = []): array
    {
        $firma->loadMissing(['igu', 'isyeriHekimi', 'user']);

        $durumHam = (string) ($secenekler['durum'] ?? 'tumu');
        $durumFiltre = in_array($durumHam, ['tumu', 'acik', 'kapali'], true)
            ? $durumHam
            : 'tumu';
        $tespitDahil = (bool) ($secenekler['tespitleri_dahil_et'] ?? true);
        $dofDahil = (bool) ($secenekler['dofleri_dahil_et'] ?? true);
        $bulguDahil = (bool) ($secenekler['bulgulari_dahil_et'] ?? true);
        $fotoDahil = (bool) ($secenekler['fotograflari_dahil_et'] ?? true);

        $bugun = now()->startOfDay();
        $bagliBulguIdleri = [];
        $tespitSatirlari = [];
        $dofSatirlari = [];
        $bulguSatirlari = [];
        $fotoListesi = [];

        $fotoCoz = static function (?string $yol): ?string {
            if (blank($yol)) {
                return null;
            }
            foreach (['public', 'local'] as $disk) {
                $tam = Storage::disk($disk)->path((string) $yol);
                if (is_file($tam)) {
                    return PdfMedyaOptimize::yol($tam);
                }
            }

            return null;
        };

        // 1. TESPİT VE ÖNERİ DEFTERİ MADDELERİ
        if ($tespitDahil) {
            $defter = TespitOneriDefteri::query()
                ->where('firma_id', $firma->id)
                ->first();

            foreach (array_values($defter?->maddeler ?? []) as $i => $m) {
                if (! is_array($m) || blank($m['tespit'] ?? null)) {
                    continue;
                }

                if (! empty($m['bulgu_id'])) {
                    $bagliBulguIdleri[] = (int) $m['bulgu_id'];
                }

                $durum = (string) ($m['durum'] ?? 'acik');
                $kapali = in_array($durum, ['tamamlandi', 'kapandi', 'CLOSED'], true);
                if ($durumFiltre === 'acik' && $kapali) {
                    continue;
                }
                if ($durumFiltre === 'kapali' && ! $kapali) {
                    continue;
                }

                $fotoYolu = $fotoDahil ? $fotoCoz($m['foto_yolu'] ?? null) : null;
                $oncelik = (string) ($m['oncelik'] ?? 'orta');

                $tespitSatirlari[] = [
                    'sira' => count($tespitSatirlari) + 1,
                    'tur' => ($m['tur'] ?? null) === 'bilgilendirme' ? 'Ön Bilgilendirme' : 'Tespit & Öneri',
                    'tarih' => ! empty($m['tarih']) ? self::trTarih((string) $m['tarih']) : ($defter?->updated_at?->format('d.m.Y') ?? now()->format('d.m.Y')),
                    'tespit' => trim((string) $m['tespit']),
                    'oneri' => trim((string) ($m['oneri'] ?? '')) ?: TespitOneriDefteri::VARSAYILAN_ONERI,
                    'dayanak' => trim((string) ($m['dayanak'] ?? '')),
                    'oncelik' => $oncelik,
                    'oncelik_etiketi' => DofRaporu::oncelikEtiketi($oncelik),
                    'foto' => $fotoYolu,
                ];

                if ($fotoYolu !== null) {
                    $fotoListesi[] = [
                        'no' => count($fotoListesi) + 1,
                        'kaynak' => 'Tespit #'.count($tespitSatirlari),
                        'tespit' => trim((string) $m['tespit']),
                        'oncelik' => $oncelik,
                        'yol' => $fotoYolu,
                    ];
                }
            }
        }

        // 2. DÖF RAPORLARI MADDELERİ
        $acikDof = 0;
        $kapaliDof = 0;
        $gecikenDof = 0;
        $kritikYuksek = 0;

        if ($dofDahil) {
            $dofRaporlari = DofRaporu::query()
                ->where('firma_id', $firma->id)
                ->latest('rapor_tarihi')
                ->latest('id')
                ->get();

            foreach ($dofRaporlari as $rapor) {
                foreach (array_values($rapor->maddeler ?? []) as $i => $m) {
                    if (! is_array($m) || blank($m['tespit'] ?? null)) {
                        continue;
                    }

                    if (! empty($m['bulgu_id'])) {
                        $bagliBulguIdleri[] = (int) $m['bulgu_id'];
                    }

                    $durum = (string) ($m['durum'] ?? 'acik');
                    $kapali = in_array($durum, ['tamamlandi', 'kapandi', 'CLOSED'], true);

                    if ($durumFiltre === 'acik' && $kapali) {
                        continue;
                    }
                    if ($durumFiltre === 'kapali' && ! $kapali) {
                        continue;
                    }

                    $oncelik = (string) ($m['oncelik'] ?? 'orta');
                    if (in_array($oncelik, ['kritik', 'yuksek'], true)) {
                        $kritikYuksek++;
                    }

                    $terminTarihi = filled($m['termin'] ?? null) ? Carbon::parse((string) $m['termin'])->startOfDay() : null;
                    $gecikti = ! $kapali && $terminTarihi && $terminTarihi->lt($bugun);

                    if ($kapali) {
                        $kapaliDof++;
                    } else {
                        $acikDof++;
                        if ($gecikti) {
                            $gecikenDof++;
                        }
                    }

                    $fotoYolu = $fotoDahil ? $fotoCoz($m['foto_yolu'] ?? null) : null;
                    $kapanisFotoYolu = ($fotoDahil && $kapali) ? $fotoCoz($m['kapatma_foto'] ?? null) : null;

                    $dofSatirlari[] = [
                        'sira' => count($dofSatirlari) + 1,
                        'belge_no' => (string) ($rapor->belge_no ?: 'DOF-'.$rapor->id),
                        'alan_bolge' => $rapor->alanBolgeMetni(),
                        'rapor_tarihi' => $rapor->rapor_tarihi?->format('d.m.Y') ?? '—',
                        'tespit' => trim((string) $m['tespit']),
                        'oneri' => trim((string) ($m['oneri'] ?? '')) ?: '—',
                        'kok_neden' => trim((string) ($m['kok_neden'] ?? '')),
                        'dayanak' => trim((string) ($m['dayanak'] ?? '')),
                        'oncelik' => $oncelik,
                        'oncelik_etiketi' => DofRaporu::oncelikEtiketi($oncelik),
                        'sorumlu' => DofRaporu::maddeSorumlusu($m),
                        'termin' => $rapor->maddeTermini($m),
                        'gecikti' => $gecikti,
                        'kapali' => $kapali,
                        'durum_etiketi' => $kapali ? 'Kapatıldı (Arşiv)' : DofRaporu::durumEtiketi($durum),
                        'kapanis_tarihi' => ! empty($m['closed_at'] ?? ($m['kapatma_tarihi'] ?? null))
                            ? self::trTarih((string) ($m['closed_at'] ?? $m['kapatma_tarihi']))
                            : null,
                        'foto' => $fotoYolu,
                        'kapanis_foto' => $kapanisFotoYolu,
                    ];

                    if ($fotoYolu !== null) {
                        $fotoListesi[] = [
                            'no' => count($fotoListesi) + 1,
                            'kaynak' => ($rapor->belge_no ?: 'DÖF').' · Madde '.($i + 1).' (Tespit)',
                            'tespit' => trim((string) $m['tespit']),
                            'oncelik' => $oncelik,
                            'yol' => $fotoYolu,
                        ];
                    }

                    if ($kapanisFotoYolu !== null) {
                        $fotoListesi[] = [
                            'no' => count($fotoListesi) + 1,
                            'kaynak' => ($rapor->belge_no ?: 'DÖF').' · Madde '.($i + 1).' (Kapanış Kanıtı)',
                            'tespit' => trim((string) ($m['kapatma_notu'] ?? $m['tespit'])),
                            'oncelik' => 'dusuk',
                            'yol' => $kapanisFotoYolu,
                        ];
                    }
                }
            }
        }

        // 3. BAĞIMSIZ SAHA BULGULARI (Defter veya DÖF'e henüz bağlanmamış olanlar — mükerrer önleme)
        if ($bulguDahil) {
            $bagliSet = array_values(array_unique($bagliBulguIdleri));

            $bulgular = SahaBulgusu::query()
                ->where('firma_id', $firma->id)
                ->when($bagliSet !== [], fn ($q) => $q->whereNotIn('id', $bagliSet))
                ->latest('id')
                ->get();

            foreach ($bulgular as $b) {
                $kapali = $b->kapaliMi();
                if ($durumFiltre === 'acik' && $kapali) {
                    continue;
                }
                if ($durumFiltre === 'kapali' && ! $kapali) {
                    continue;
                }

                $oncelik = (string) ($b->oncelik ?: 'orta');
                if (in_array($oncelik, ['kritik', 'yuksek'], true)) {
                    $kritikYuksek++;
                }

                $ilkFoto = is_array($b->fotograflar) ? ($b->fotograflar[0] ?? null) : null;
                $fotoYolu = $fotoDahil ? $fotoCoz($ilkFoto) : null;
                $kapanisHam = $b->kapanis_kaniti_dosya ?: $b->employer_proof_photo_path;
                $kapanisFotoYolu = ($fotoDahil && $kapali) ? $fotoCoz($kapanisHam) : null;
                $termin = $b->termin ? Carbon::parse($b->termin)->format('d.m.Y') : '—';

                $bulguSatirlari[] = [
                    'sira' => count($bulguSatirlari) + 1,
                    'bulgu_no' => (string) ($b->bulgu_no ?: 'SB-'.$b->id),
                    'bolum' => trim((string) ($b->bolum ?: $b->gozlem_konumu ?: 'Genel Saha')),
                    'tarih' => $b->created_at?->format('d.m.Y') ?? '—',
                    'uygunsuzluk' => trim((string) $b->uygunsuzluk),
                    'oneri' => trim((string) ($b->duzeltici_oneri ?: $b->aksiyon ?: '—')),
                    'oncelik' => $oncelik,
                    'oncelik_etiketi' => DofRaporu::oncelikEtiketi($oncelik),
                    'termin' => $termin,
                    'kapali' => $kapali,
                    'durum_etiketi' => $kapali ? 'Kapatıldı (Arşiv)' : 'Açık',
                    'kapanis_tarihi' => $b->closed_at?->format('d.m.Y H:i') ?? $b->kapanis_tarihi?->format('d.m.Y'),
                    'kapatan' => $b->closed_by_name ?? null,
                    'foto' => $fotoYolu,
                    'kapanis_foto' => $kapanisFotoYolu,
                ];

                if ($fotoYolu !== null) {
                    $fotoListesi[] = [
                        'no' => count($fotoListesi) + 1,
                        'kaynak' => ($b->bulgu_no ?: 'Saha Bulgusu').' · '.($b->bolum ?: 'Saha').($kapanisFotoYolu ? ' (Öncesi)' : ''),
                        'tespit' => trim((string) $b->uygunsuzluk),
                        'oncelik' => $oncelik,
                        'yol' => $fotoYolu,
                    ];
                }
                if ($kapanisFotoYolu !== null) {
                    $fotoListesi[] = [
                        'no' => count($fotoListesi) + 1,
                        'kaynak' => ($b->bulgu_no ?: 'Saha Bulgusu').' · '.($b->bolum ?: 'Saha').' (Sonrası / Kapanış Kanıtı)',
                        'tespit' => trim((string) ($b->kapanis_notu ?: $b->employer_note ?: $b->uygunsuzluk)),
                        'oncelik' => 'dusuk',
                        'yol' => $kapanisFotoYolu,
                    ];
                }
            }
        }

        // Tespitlerdeki kritik/yüksek kayıtları da kritik/yüksek sayacına ekle
        foreach ($tespitSatirlari as $t) {
            if (in_array($t['oncelik'], ['kritik', 'yuksek'], true)) {
                $kritikYuksek++;
            }
        }

        $toplamDof = $acikDof + $kapaliDof;
        $kapanmaOrani = $toplamDof > 0 ? (int) round(($kapaliDof / $toplamDof) * 100) : 0;

        $kapsamEtiketi = match ($durumFiltre) {
            'acik' => 'Yalnızca Açık / Devam Eden Kayıtlar',
            'kapali' => 'Yalnızca Kapatılan Kayıtlar (Arşiv)',
            default => 'Tüm Kayıtlar (Açık + Kapatılan Arşiv)',
        };

        return [
            'firma' => $firma,
            'rapor_no' => 'TTD-'.now()->format('Ymd').'-'.$firma->id,
            'rapor_tarihi' => now()->timezone('Europe/Istanbul')->format('d.m.Y H:i').' (TRT)',
            'kapsam_etiketi' => $kapsamEtiketi,
            'ozet' => [
                'toplam_tespit' => count($tespitSatirlari),
                'toplam_dof' => $toplamDof,
                'acik_dof' => $acikDof,
                'kapali_dof' => $kapaliDof,
                'geciken_dof' => $gecikenDof,
                'bagimsiz_bulgu' => count($bulguSatirlari),
                'kritik_yuksek' => $kritikYuksek,
                'kapanma_orani' => $kapanmaOrani,
                'toplam_kayit' => count($tespitSatirlari) + $toplamDof + count($bulguSatirlari),
            ],
            'tespitler' => $tespitSatirlari,
            'dofler' => $dofSatirlari,
            'bagimsiz_bulgular' => $bulguSatirlari,
            'fotograflar' => $fotoListesi,
            'fotograflari_dahil_et' => $fotoDahil,
        ];
    }

    /**
     * @param  array{durum?: 'tumu'|'acik'|'kapali', tespitleri_dahil_et?: bool, dofleri_dahil_et?: bool, bulgulari_dahil_et?: bool, fotograflari_dahil_et?: bool}  $secenekler
     */
    public static function pdfIcerigi(Firma $firma, array $secenekler = []): string
    {
        $veri = self::veriHazirla($firma, $secenekler);

        $pdf = Pdf::loadView('pdf.toplu-tespit-dof-raporu', $veri)
            ->setPaper('a4', 'landscape');

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $dompdf->getCanvas()->page_script(function (int $pageNumber, int $pageCount, $canvas, $fontMetrics) use ($veri): void {
            $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
            $y = $canvas->get_height() - 20;
            $canvas->text(26, $y, 'MEHSE İSG · '.$veri['rapor_no'].' · 6331 Sayılı İSG Kanunu Kapsamında Toplu İletim Raporu', $font, 7.2, [0.35, 0.4, 0.48]);
            $canvas->text($canvas->get_width() - 78, $y, "Sayfa {$pageNumber}/{$pageCount}", $font, 7.5, [0.25, 0.3, 0.38]);
        });

        return $dompdf->output();
    }

    /**
     * @param  array{durum?: 'tumu'|'acik'|'kapali', tespitleri_dahil_et?: bool, dofleri_dahil_et?: bool, bulgulari_dahil_et?: bool, fotograflari_dahil_et?: bool}  $secenekler
     */
    public static function pdf(Firma $firma, array $secenekler = []): StreamedResponse
    {
        $icerik = self::pdfIcerigi($firma, $secenekler);
        $dosyaAdi = 'toplu-tespit-ve-dof-'.Str::slug($firma->unvan ?: 'firma').'-'.now()->format('Y-m-d').'.pdf';

        return response()->streamDownload(static function () use ($icerik): void {
            echo $icerik;
        }, $dosyaAdi, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * DÖF, Tespit & Öneri Defteri ve Saha Bulguları sayfalarında tek tıkla
     * "Toplu Tespit & DÖF İletim PDF'i" indirmek için ortak Filament Header Action.
     *
     * @param  callable(): ?Firma  $firmaBulucu
     */
    public static function filamentAction(callable $firmaBulucu, string $ad = 'topluTespitDofPdf'): Action
    {
        return Action::make($ad)
            ->label('Toplu Tespit & DÖF PDF')
            ->icon('heroicon-o-document-arrow-down')
            ->color('primary')
            ->outlined()
            ->visible(static fn (): bool => $firmaBulucu() !== null)
            ->modalHeading('Firmaya Toplu Tespit & DÖF İletim Raporu (PDF)')
            ->modalDescription('Seçili işyeri için hazırlanmış tüm Tespit & Öneri Defteri maddeleri, DÖF kayıtları ve bağımsız saha bulguları tek bir kurumsal A4 PDF raporunda birleştirilir.')
            ->modalSubmitActionLabel('Toplu PDF İndir')
            ->schema([
                Select::make('durum')
                    ->label('Kayıt Kapsamı')
                    ->options([
                        'tumu' => 'Tüm Kayıtlar (Açık + Kapatılan Arşiv)',
                        'acik' => 'Yalnızca Açık / Devam Eden Kayıtlar',
                        'kapali' => 'Yalnızca Kapatılan Kayıtlar (Arşiv)',
                    ])
                    ->default('tumu')
                    ->required(),
                Checkbox::make('tespitleri_dahil_et')
                    ->label('Tespit ve Öneri Defteri kayıtlarını dahil et')
                    ->default(true),
                Checkbox::make('dofleri_dahil_et')
                    ->label('Tüm DÖF raporlarını dahil et')
                    ->default(true),
                Checkbox::make('bulgulari_dahil_et')
                    ->label('Defter/DÖF dışındaki bağımsız saha bulgularını dahil et')
                    ->default(true),
                Checkbox::make('fotograflari_dahil_et')
                    ->label('Fotoğraf kanıtlarını ve ek fotoğraf sayfalarını dahil et')
                    ->default(true),
            ])
            ->action(function (array $data) use ($firmaBulucu) {
                $firma = $firmaBulucu();
                if (! $firma instanceof Firma) {
                    Notification::make()->title('Önce bir firma seçin')->warning()->send();

                    return null;
                }

                return self::pdf($firma, [
                    'durum' => (string) ($data['durum'] ?? 'tumu'),
                    'tespitleri_dahil_et' => (bool) ($data['tespitleri_dahil_et'] ?? true),
                    'dofleri_dahil_et' => (bool) ($data['dofleri_dahil_et'] ?? true),
                    'bulgulari_dahil_et' => (bool) ($data['bulgulari_dahil_et'] ?? true),
                    'fotograflari_dahil_et' => (bool) ($data['fotograflari_dahil_et'] ?? true),
                ]);
            });
    }

    private static function trTarih(string $deger): string
    {
        try {
            return Carbon::parse($deger)->timezone('Europe/Istanbul')->format('d.m.Y');
        } catch (\Throwable) {
            return $deger;
        }
    }
}
