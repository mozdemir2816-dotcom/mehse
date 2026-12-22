<?php

namespace App\Filament\Pages\Concerns;

use App\Models\EgitimKatilim;
use App\Support\EgitimFirmaIcerigi;
use App\Support\EgitimIcerikOlusturucu;
use App\Support\EgitimKonulari;
use App\Support\IseOzguEgitimKutuphanesi;
use App\Support\IseOzguSenkron;
use App\Support\IsKalemiKutuphanesi;
use App\Support\YillikEgitimPlanlayici;
use Filament\Notifications\Notification;
use Livewire\Attributes\Computed;

/**
 * Yıllık Eğitim Planı satırları: ekleme, filtre, analiz, yöntem (online / yüz yüze), düzenleme, periyot.
 * Yıllık Planlar sayfasından ayrıştırıldı (M1, 13.12.2026) — kod değişmeden taşındı.
 */
trait YillikEgitimPlaniIslemleri
{
    public function egitimEkle(): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();

        if (! $p || blank($this->yeniEgitimKonu)) {
            return;
        }

        $kategori = array_key_exists($this->yeniEgitimKategori, config('isg.yillik_plan.egitim_kategorileri'))
            ? $this->yeniEgitimKategori : 'genel';
        $yontem = array_key_exists($this->yeniEgitimYontem, YillikEgitimPlanlayici::YONTEMLER)
            ? $this->yeniEgitimYontem : 'yuz_yuze';

        if (YillikEgitimPlanlayici::zorunluYuzYuzeMi(['kategori' => $kategori], $this->firma)) {
            $yontem = 'yuz_yuze';
        }

        $sure = is_numeric($this->yeniEgitimSure) && (float) $this->yeniEgitimSure > 0
            ? round((float) $this->yeniEgitimSure, 2)
            : null;
        $onSaat = $sure !== null ? ($yontem === 'uzaktan' ? $sure : ($yontem === 'karma' ? round($sure / 2, 2) : 0.0)) : 0.0;
        $yySaat = $sure !== null ? round($sure - $onSaat, 2) : 0.0;

        $yer = filled($this->yeniEgitimYeri)
            ? trim($this->yeniEgitimYeri)
            : YillikEgitimPlanlayici::varsayilanEgitimYeri($yontem, $kategori);

        $egitimler = $p->egitimler ?? [];
        $egitimler[] = [
            'konu' => $this->yeniEgitimKonu,
            'kategori' => $kategori,
            'yontem' => $yontem,
            'egitim_yeri' => $yer,
            'plan_modu' => $this->egitimPlanModu,
            'hafta' => 2,
            'sure_saat' => $sure,
            'online_saat' => $onSaat,
            'yuz_yuze_saat' => $yySaat,
            'egitici' => $this->yeniEgitimEgitici,
            'hedef' => IsKalemiKutuphanesi::hedefOlustur((string) $this->yeniEgitimKonu),
            'hedef_kitle' => $this->yeniEgitimHedefKitle,
            'firma_ozel' => $kategori === 'ise_ozgu',
            'aylar' => array_fill(0, 12, 'bos'),
        ];

        // 4 temel bölümden birine konu eklendiğinde diğer satırların saatleri dengelenir; elle düzenlenen satırlar korunur.
        if ($kategori !== 'diger') {
            $egitimler = YillikEgitimPlanlayici::satirlaraUygula($egitimler, $this->firma, $this->egitimPlanModu, true);
        }

        $p->update(['egitimler' => $egitimler]);
        unset($this->plan, $this->egitimAnalizi);

        $this->reset('yeniEgitimKonu', 'yeniEgitimSure', 'yeniEgitimEgitici', 'yeniEgitimHedefKitle', 'yeniEgitimYeri');
    }

    /** @return array<string, mixed> */
    #[Computed]
    public function egitimAnalizi(): array
    {
        $p = $this->plan();

        return $p ? $p->egitimAnalizi() : [
            'satir_sayisi' => 0, 'planlanan_toplam' => 0, 'vadesi_gelen' => 0, 'gerceklesen' => 0,
            'geciken' => 0, 'oran' => null, 'yillik_oran' => null, 'toplam_saat' => 0.0,
            'online_saat' => 0.0, 'yuz_yuze_saat' => 0.0, 'max_aylik' => 1,
            'aylik' => [], 'kategoriler' => [], 'yontemler' => [
                'uzaktan' => ['ad' => 'Online', 'satir' => 0, 'saat' => 0.0],
                'yuz_yuze' => ['ad' => 'Yüz Yüze', 'satir' => 0, 'saat' => 0.0],
                'karma' => ['ad' => 'Karma', 'satir' => 0, 'saat' => 0.0],
            ],
        ];
    }

    public function egitimAySec(?int $ay): void
    {
        $this->egitimSeciliAy = ($this->egitimSeciliAy === $ay) ? null : $ay;
    }

    public function egitimFiltreTemizle(): void
    {
        $this->egitimFiltre = 'hepsi';
        $this->egitimArama = '';
        $this->egitimKategoriFiltre = '';
        $this->egitimSeciliAy = null;
    }

    /** @return array<int, array<string, mixed>> */
    public function filtreliEgitimler(): array
    {
        $p = $this->plan();
        if (! $p) {
            return [];
        }

        $sinir = $p->gecikmeAyIndeksi();
        $buAy = (int) now()->format('n') - 1;
        $ara = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], trim($this->egitimArama)), 'UTF-8');
        $sonuc = [];

        foreach (($p->egitimler ?? []) as $i => $e) {
            $aylar = $e['aylar'] ?? array_fill(0, 12, 'bos');
            $yontem = (string) ($e['yontem'] ?? 'yuz_yuze');

            if ($this->egitimKategoriFiltre !== '' && (string) ($e['kategori'] ?? '') !== $this->egitimKategoriFiltre) {
                continue;
            }

            if ($this->egitimSeciliAy !== null && ($aylar[$this->egitimSeciliAy] ?? 'bos') === 'bos') {
                continue;
            }

            if ($this->egitimFiltre !== 'hepsi') {
                $gecikenVar = false;
                foreach ($aylar as $ai => $d) {
                    if ($d === 'planlandi' && $ai < $sinir) {
                        $gecikenVar = true;
                    }
                }
                $uygun = match ($this->egitimFiltre) {
                    'uzaktan' => $yontem === 'uzaktan',
                    'yuz_yuze' => $yontem === 'yuz_yuze',
                    'karma' => $yontem === 'karma',
                    'geciken' => $gecikenVar,
                    'bu_ay' => ($aylar[$buAy] ?? 'bos') !== 'bos',
                    default => true,
                };
                if (! $uygun) {
                    continue;
                }
            }

            if ($ara !== '') {
                $metin = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], implode(' ', [
                    $e['konu'] ?? '', $e['egitici'] ?? '', $e['egitim_yeri'] ?? '', $e['hedef_kitle'] ?? '', $e['hedef'] ?? '',
                ])), 'UTF-8');
                if (! str_contains($metin, $ara)) {
                    continue;
                }
            }

            $sonuc[$i] = $e;
        }

        return $sonuc;
    }

    /** İSGNET tarzı satır içi doğrudan yöntem seçimi (Online / Yüz Yüze / Karma — mevzuat kilidiyle). */
    public function egitimYontemSec(int $index, string $yontem): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $egitimler = $p?->egitimler ?? [];

        if (! $p || ! isset($egitimler[$index]) || ! array_key_exists($yontem, YillikEgitimPlanlayici::YONTEMLER)) {
            return;
        }

        $satir = $egitimler[$index];
        if ($yontem !== 'yuz_yuze' && YillikEgitimPlanlayici::zorunluYuzYuzeMi($satir, $this->firma)) {
            Notification::make()
                ->title('Bu konu yüz yüze zorunludur')
                ->body('RG 02.04.2026 (33212) Md.12/3 ve Md.7 gereği bu bölümdeki eğitimler online (uzaktan) verilemez.')
                ->warning()
                ->send();

            return;
        }

        $toplam = (float) ($satir['sure_saat'] ?? ((float) ($satir['online_saat'] ?? 0) + (float) ($satir['yuz_yuze_saat'] ?? 0)));
        if ($toplam <= 0) {
            $toplam = 0.5;
        }

        $egitimler[$index]['yontem'] = $yontem;
        $egitimler[$index]['elle'] = true;
        $egitimler[$index]['elle_yontem'] = true;
        $egitimler[$index]['sure_saat'] = round($toplam, 2);
        if ($yontem === 'uzaktan') {
            $egitimler[$index]['online_saat'] = round($toplam, 2);
            $egitimler[$index]['yuz_yuze_saat'] = 0.0;
        } elseif ($yontem === 'yuz_yuze') {
            $egitimler[$index]['online_saat'] = 0.0;
            $egitimler[$index]['yuz_yuze_saat'] = round($toplam, 2);
        } else {
            $on = round($toplam / 2, 2);
            $egitimler[$index]['online_saat'] = $on;
            $egitimler[$index]['yuz_yuze_saat'] = round($toplam - $on, 2);
        }

        // Eğitim yeri boş veya standart varsayılanlardan biriyse yeni yönteme göre otomatik güncelle.
        $mevcutYer = (string) ($satir['egitim_yeri'] ?? '');
        if ($mevcutYer === '' || array_key_exists($mevcutYer, YillikEgitimPlanlayici::EGITIM_YERLERI)) {
            $egitimler[$index]['egitim_yeri'] = YillikEgitimPlanlayici::varsayilanEgitimYeri($yontem, (string) ($satir['kategori'] ?? 'genel'));
        }

        $p->update(['egitimler' => $egitimler]);
        unset($this->plan, $this->egitimAnalizi);
    }

    /** İSGNET tarzı satır bazlı Eğitim Yeri güncellemesi. */
    public function egitimYeriGuncelle(int $index, string $yer): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $egitimler = $p?->egitimler ?? [];

        if (! $p || ! isset($egitimler[$index])) {
            return;
        }

        $egitimler[$index]['egitim_yeri'] = trim($yer);
        $egitimler[$index]['elle'] = true;
        $p->update(['egitimler' => $egitimler]);
        unset($this->plan, $this->egitimAnalizi);
    }

    /** Mevzuatça izin verilen tüm satırları tek tıkla Online / Yüz Yüze / Karma yapar. */
    public function egitimTopluYontemUygula(string $yontem): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        if (! $p || ! array_key_exists($yontem, YillikEgitimPlanlayici::YONTEMLER)) {
            return;
        }

        $egitimler = $p->egitimler ?? [];
        $degisen = 0;
        $kilitliSayisi = 0;

        foreach ($egitimler as $i => $satir) {
            if ($yontem !== 'yuz_yuze' && YillikEgitimPlanlayici::zorunluYuzYuzeMi($satir, $this->firma)) {
                $kilitliSayisi++;
                continue;
            }

            $toplam = (float) ($satir['sure_saat'] ?? ((float) ($satir['online_saat'] ?? 0) + (float) ($satir['yuz_yuze_saat'] ?? 0)));
            if ($toplam <= 0) {
                $toplam = 0.5;
            }

            $egitimler[$i]['yontem'] = $yontem;
            $egitimler[$i]['sure_saat'] = round($toplam, 2);
            if ($yontem === 'uzaktan') {
                $egitimler[$i]['online_saat'] = round($toplam, 2);
                $egitimler[$i]['yuz_yuze_saat'] = 0.0;
            } elseif ($yontem === 'yuz_yuze') {
                $egitimler[$i]['online_saat'] = 0.0;
                $egitimler[$i]['yuz_yuze_saat'] = round($toplam, 2);
            } else {
                $on = round($toplam / 2, 2);
                $egitimler[$i]['online_saat'] = $on;
                $egitimler[$i]['yuz_yuze_saat'] = round($toplam - $on, 2);
            }
            $egitimler[$i]['egitim_yeri'] = YillikEgitimPlanlayici::varsayilanEgitimYeri($yontem, (string) ($satir['kategori'] ?? 'genel'));
            $degisen++;
        }

        $p->update(['egitimler' => $egitimler]);
        unset($this->plan, $this->egitimAnalizi);

        Notification::make()
            ->title($degisen.' konu "'.YillikEgitimPlanlayici::YONTEMLER[$yontem].'" yapıldı')
            ->body($kilitliSayisi > 0 ? $kilitliSayisi.' zorunlu yüz yüze konu (RG 02.04.2026 Md.12/3 & Md.7) korundu.' : null)
            ->success()
            ->send();
    }

    /** İSGNET Yıllık Eğitim Planı standart satırları: İşe Başlama Eğitimi (2 Saat, yüz yüze) + RG 02.04.2026 Bağımlılık/Teknoloji. */
    public function iseBaslamaEgitimiEkle(): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        if (! $p) {
            return;
        }

        $egitimler = $p->egitimler ?? [];
        $eklenen = [];
        $kilit = $this->kilitAyIndeksi();

        $iseBaslamaVar = collect($egitimler)->contains(function (array $e): bool {
            $k = mb_strtolower((string) ($e['konu'] ?? ''), 'UTF-8');

            return str_contains($k, 'işe başlama') || str_contains($k, 'ise baslama');
        });

        if (! $iseBaslamaVar) {
            $aylar = array_fill(0, 12, 'bos');
            for ($a = max(0, $kilit); $a < 12; $a++) {
                $aylar[$a] = 'planlandi';
            }
            $egitimler[] = [
                'konu' => 'İşe Başlama Eğitimi (RG 02.04.2026 Md.7 — Yeni İşe Girenlere Fiilen Başlamadan Önce)',
                'kategori' => 'diger',
                'yontem' => 'yuz_yuze',
                'egitim_yeri' => 'Eğitim Salonu (Yüz Yüze)',
                'sure_saat' => 2.0,
                'online_saat' => 0.0,
                'yuz_yuze_saat' => 2.0,
                'egitici' => 'İşveren / İGU / İşyeri Hekimi',
                'hedef_kitle' => 'Yeni İşe Giren Çalışanlar',
                'hedef' => 'Çalışan fiilen işe başlamadan önce işyerine özgü temel kurallar, KKD ve acil çıkış bilgilerinin yüz yüze aktarılması (en az 2 ders saati).',
                'aylar' => $aylar,
            ];
            $eklenen[] = 'İşe Başlama Eğitimi (2 saat, zorunlu yüz yüze)';
        }

        $bagimlilikVar = collect($egitimler)->contains(function (array $e): bool {
            $k = mb_strtolower((string) ($e['konu'] ?? ''), 'UTF-8');

            return str_contains($k, 'teknoloji bağımlılı') || str_contains($k, 'bağımlılık yapıcı');
        });

        if (! $bagimlilikVar) {
            $aylar = array_fill(0, 12, 'bos');
            if ($kilit < 12) {
                $aylar[min(11, max($kilit, 2))] = 'planlandi';
            }
            $egitimler[] = [
                'konu' => 'Bağımlılık yapıcı maddelerin zararları ve teknoloji bağımlılığı (RG 02.04.2026)',
                'kategori' => 'saglik',
                'yontem' => 'uzaktan',
                'egitim_yeri' => 'Online (MEHSE LMS)',
                'sure_saat' => 0.5,
                'online_saat' => 0.5,
                'yuz_yuze_saat' => 0.0,
                'egitici' => 'İşyeri Hekimi',
                'hedef_kitle' => 'Tüm Çalışanlar',
                'hedef' => 'Tütün, alkol, bağımlılık yapıcı maddeler ve teknoloji/ekran bağımlılığının iş güvenliği ve sağlığa etkileri konusunda farkındalık.',
                'aylar' => $aylar,
            ];
            $eklenen[] = 'Bağımlılık ve Teknoloji Bağımlılığı (RG 02.04.2026)';
        }

        if ($eklenen === []) {
            Notification::make()->title('İşe Başlama ve RG 02.04.2026 Bağımlılık konuları planda zaten mevcut')->info()->send();

            return;
        }

        $p->update(['egitimler' => $egitimler]);
        unset($this->plan, $this->egitimAnalizi);

        Notification::make()
            ->title('Standart satırlar plana eklendi')
            ->body(implode(' · ', $eklenen))
            ->success()
            ->send();
    }

    public function egitimDuzenleAc(int $index): void
    {
        abort_if($this->hekimMi(), 403);

        $e = ($this->plan()?->egitimler ?? [])[$index] ?? null;
        if (! $e) {
            return;
        }

        $yontem = (string) ($e['yontem'] ?? 'yuz_yuze');
        $kat = (string) ($e['kategori'] ?? 'genel');

        $this->duzenlenenEgitimIndex = $index;
        $this->duzenleEgitimKonu = (string) ($e['konu'] ?? '');
        $this->duzenleEgitimKategori = $kat;
        $this->duzenleEgitimYontem = $yontem;
        $this->duzenleEgitimYeri = filled($e['egitim_yeri'] ?? null)
            ? (string) $e['egitim_yeri']
            : YillikEgitimPlanlayici::varsayilanEgitimYeri($yontem, $kat);
        $sureSaat = $e['sure_saat'] ?? null;
        $this->duzenleEgitimSure = $sureSaat !== null && $sureSaat !== '' ? (string) $sureSaat : '';
        $this->duzenleEgitimEgitici = (string) ($e['egitici'] ?? '');
        $this->duzenleEgitimHedefKitle = (string) ($e['hedef_kitle'] ?? '');
        $this->duzenleEgitimHedef = (string) ($e['hedef'] ?? '');
    }

    public function egitimDuzenleIptal(): void
    {
        $this->duzenlenenEgitimIndex = null;
    }

    public function egitimDuzenleKaydet(): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $idx = $this->duzenlenenEgitimIndex;
        $egitimler = $p?->egitimler ?? [];

        if (! $p || $idx === null || ! isset($egitimler[$idx]) || blank($this->duzenleEgitimKonu)) {
            return;
        }

        $kat = array_key_exists($this->duzenleEgitimKategori, config('isg.yillik_plan.egitim_kategorileri', []))
            ? $this->duzenleEgitimKategori : 'genel';
        $yontem = array_key_exists($this->duzenleEgitimYontem, YillikEgitimPlanlayici::YONTEMLER)
            ? $this->duzenleEgitimYontem : 'yuz_yuze';

        $aday = [...$egitimler[$idx], 'konu' => trim($this->duzenleEgitimKonu), 'kategori' => $kat];
        if (YillikEgitimPlanlayici::zorunluYuzYuzeMi($aday, $this->firma)) {
            $yontem = 'yuz_yuze';
        }

        $sure = trim($this->duzenleEgitimSure) === ''
            ? 0.0
            : (is_numeric($this->duzenleEgitimSure) && (float) $this->duzenleEgitimSure >= 0
                ? round((float) $this->duzenleEgitimSure, 2)
                : (float) ($egitimler[$idx]['sure_saat'] ?? 0));
        $onSaat = $yontem === 'uzaktan' ? $sure : ($yontem === 'karma' ? round($sure / 2, 2) : 0.0);
        $yySaat = max(0.0, round($sure - $onSaat, 2));

        $egitimler[$idx]['konu'] = trim($this->duzenleEgitimKonu);
        $egitimler[$idx]['kategori'] = $kat;
        $egitimler[$idx]['yontem'] = $yontem;
        $egitimler[$idx]['egitim_yeri'] = trim($this->duzenleEgitimYeri) ?: YillikEgitimPlanlayici::varsayilanEgitimYeri($yontem, $kat);
        $egitimler[$idx]['sure_saat'] = $sure > 0 ? $sure : null;
        $egitimler[$idx]['online_saat'] = $onSaat;
        $egitimler[$idx]['yuz_yuze_saat'] = $yySaat;
        $egitimler[$idx]['egitici'] = trim($this->duzenleEgitimEgitici);
        $egitimler[$idx]['hedef_kitle'] = trim($this->duzenleEgitimHedefKitle);
        $egitimler[$idx]['hedef'] = trim($this->duzenleEgitimHedef);
        $egitimler[$idx]['elle'] = true;
        $egitimler[$idx]['elle_yontem'] = true;
        $egitimler[$idx]['elle_sure'] = true;

        $p->update(['egitimler' => $egitimler]);
        $this->duzenlenenEgitimIndex = null;
        unset($this->plan, $this->egitimAnalizi);

        Notification::make()->title('Eğitim satırı güncellendi')->success()->send();
    }

    public function egitimTasi(int $index, int $yon): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $egitimler = $p?->egitimler ?? [];
        $hedef = $index + $yon;

        if (! $p || ! isset($egitimler[$index]) || ! isset($egitimler[$hedef])) {
            return;
        }

        [$egitimler[$index], $egitimler[$hedef]] = [$egitimler[$hedef], $egitimler[$index]];
        $p->update(['egitimler' => array_values($egitimler)]);
        unset($this->plan, $this->egitimAnalizi);
    }

    public function egitimPeriyotUygula(int $index, string $periyot): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $egitimler = $p?->egitimler ?? [];

        if (! $p || ! isset($egitimler[$index])) {
            return;
        }

        $kilit = $this->kilitAyIndeksi();
        $hedefAylar = match ($periyot) {
            'aylik' => range(0, 11),
            'uc_aylik' => [0, 3, 6, 9],
            'alti_aylik' => [0, 6],
            'yillik' => [max($kilit, 0) < 12 ? max($kilit, 0) : 0],
            'temizle' => [],
            default => [],
        };

        $mevcut = $egitimler[$index]['aylar'] ?? array_fill(0, 12, 'bos');
        $yeniAylar = array_fill(0, 12, 'bos');
        $elleAylar = is_array($egitimler[$index]['elle_aylar'] ?? null) ? $egitimler[$index]['elle_aylar'] : [];
        for ($a = 0; $a < 12; $a++) {
            if (($mevcut[$a] ?? 'bos') === 'tamamlandi') {
                $yeniAylar[$a] = 'tamamlandi';
            } elseif ($a >= $kilit && in_array($a, $hedefAylar, true)) {
                $yeniAylar[$a] = 'planlandi';
                $elleAylar[$a] = true;
            } elseif ($a >= $kilit && ($mevcut[$a] ?? 'bos') !== 'bos') {
                $elleAylar[$a] = true;
            }
        }

        $egitimler[$index]['aylar'] = $yeniAylar;
        $egitimler[$index]['elle_aylar'] = $elleAylar;
        $p->update(['egitimler' => $egitimler]);
        unset($this->plan, $this->egitimAnalizi);
    }

    public function egitimAyiTopluGerceklestir(int $ay): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        if (! $p || $ay < 0 || $ay > 11 || $ay < $this->kilitAyIndeksi()) {
            return;
        }

        $egitimler = $p->egitimler ?? [];
        $degisen = 0;
        foreach ($egitimler as $i => $e) {
            if (($e['aylar'][$ay] ?? 'bos') === 'planlandi') {
                $egitimler[$i]['aylar'][$ay] = 'tamamlandi';
                $egitimler[$i]['elle_aylar'][$ay] = true;
                $degisen++;
            }
        }

        if ($degisen > 0) {
            $p->update(['egitimler' => $egitimler]);
            unset($this->plan, $this->egitimAnalizi);
        }

        Notification::make()
            ->title($degisen ? self::AYLAR[$ay].' ayında '.$degisen.' eğitim Gerçekleşti (G) işaretlendi' : self::AYLAR[$ay].' ayında bekleyen P bulunamadı')
            ->color($degisen ? 'success' : 'info')
            ->send();
    }

    /** Seçili moda göre tüm satırların Online / Yüz Yüze yöntemini ve yasal saatlerini otomatik dağıtır. */
    public function egitimModuUygula(?string $mod = null): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        if (! $p) {
            return;
        }

        $hedefMod = $mod && array_key_exists($mod, YillikEgitimPlanlayici::MODLAR)
            ? $mod
            : $this->egitimPlanModu;
        $this->egitimPlanModu = $hedefMod;

        $yeni = YillikEgitimPlanlayici::satirlaraUygula($p->egitimler ?? [], $this->firma, $hedefMod);
        $p->update(['egitimler' => $yeni]);
        unset($this->plan);

        $ozet = YillikEgitimPlanlayici::ozet($yeni, $this->firma);

        Notification::make()
            ->title('Yıllık eğitim planı güncellendi')
            ->body(sprintf(
                '%s (%s): %s Online + %s Yüz Yüze = %s',
                $ozet['tehlike_etiketi'],
                YillikEgitimPlanlayici::MODLAR[$hedefMod],
                YillikEgitimPlanlayici::saatMetni($ozet['ilk_online']),
                YillikEgitimPlanlayici::saatMetni($ozet['ilk_yuz_yuze']),
                YillikEgitimPlanlayici::saatMetni($ozet['ilk_toplam']),
            ))
            ->success()
            ->send();
    }

    /** Tek bir eğitim satırının yöntemini Online ↔ Yüz Yüze ↔ Karma olarak değiştirir (mevzuat kilidiyle). */
    public function egitimYontemDegistir(int $index): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $egitimler = $p?->egitimler ?? [];

        if (! $p || ! isset($egitimler[$index])) {
            return;
        }

        $satir = $egitimler[$index];
        if (YillikEgitimPlanlayici::zorunluYuzYuzeMi($satir, $this->firma)) {
            Notification::make()
                ->title('Bu konu yüz yüze zorunludur')
                ->body('RG 02.04.2026 (33212) Md.12/3 ve Md.7 gereği bu bölümdeki eğitimler online (uzaktan) verilemez.')
                ->warning()
                ->send();

            return;
        }

        $sira = ['uzaktan', 'yuz_yuze', 'karma'];
        $mevcut = $satir['yontem'] ?? 'yuz_yuze';
        $yeniYontem = $sira[((int) array_search($mevcut, $sira, true) + 1) % count($sira)];

        $toplam = (float) ($satir['sure_saat'] ?? ((float) ($satir['online_saat'] ?? 0) + (float) ($satir['yuz_yuze_saat'] ?? 0)));
        if ($toplam <= 0) {
            $toplam = 0.5;
        }

        $egitimler[$index]['yontem'] = $yontem = $yeniYontem;
        $egitimler[$index]['elle'] = true;
        $egitimler[$index]['elle_yontem'] = true;
        $egitimler[$index]['sure_saat'] = round($toplam, 2);
        if ($yontem === 'uzaktan') {
            $egitimler[$index]['online_saat'] = round($toplam, 2);
            $egitimler[$index]['yuz_yuze_saat'] = 0.0;
        } elseif ($yontem === 'yuz_yuze') {
            $egitimler[$index]['online_saat'] = 0.0;
            $egitimler[$index]['yuz_yuze_saat'] = round($toplam, 2);
        } else {
            $on = round($toplam / 2, 2);
            $egitimler[$index]['online_saat'] = $on;
            $egitimler[$index]['yuz_yuze_saat'] = round($toplam - $on, 2);
        }

        $p->update(['egitimler' => $egitimler]);
        unset($this->plan, $this->egitimAnalizi);
    }

    public function egitimSil(int $index): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();
        $egitimler = $p?->egitimler ?? [];

        if (! $p || ! isset($egitimler[$index])) {
            return;
        }

        $silinenKat = $egitimler[$index]['kategori'] ?? 'diger';
        unset($egitimler[$index]);
        $egitimler = array_values($egitimler);

        if ($silinenKat !== 'diger') {
            $egitimler = YillikEgitimPlanlayici::satirlaraUygula($egitimler, $this->firma, $this->egitimPlanModu, true);
        }

        $p->update(['egitimler' => $egitimler]);
        unset($this->plan, $this->egitimAnalizi);
    }

    /**
     * Yıllık Eğitim Planı için Eğitim Katılım kaynak seçeneklerini döndürür:
     * Firmanın kayıtlı "İş Sağlığı ve Güvenliği" (genel, 4 bölümlü) Eğitim Katılım formları
     * + her zaman erişilebilen güncel firma/sektör 4 bölüm şablonu.
     *
     * @return array<string, string>
     */
    public function egitimKatilimKaynakSecenekleri(): array
    {
        $secenekler = [];

        if ($this->firma) {
            $kayitlar = EgitimKatilim::query()
                ->where('firma_id', $this->firma->id)
                ->where(fn ($q) => $q->whereNull('baslik_anahtari')->orWhere('baslik_anahtari', 'genel'))
                ->latest('belge_tarihi')
                ->latest('id')
                ->limit(30)
                ->get();

            foreach ($kayitlar as $k) {
                $secimler = (array) ($k->konu_secimleri ?? []);
                $g = $this->dahilMaddeSayisi($secimler['genel_konular'] ?? []);
                $s = $this->dahilMaddeSayisi($secimler['saglik_konulari'] ?? []);
                $t = $this->dahilMaddeSayisi($secimler['teknik_konular'] ?? []);
                $o = $this->dahilMaddeSayisi($secimler['isyerine_ozgu']['maddeler'] ?? []);
                $toplam = $g + $s + $t + $o;

                $tarih = $k->belge_tarihi ? $k->belge_tarihi->format('d.m.Y') : 'Tarihsiz';
                $tur = $k->egitim_turu === 'tekrar' ? 'Tekrar' : 'İlk Eğitim';
                $ekip = filled($k->is_kolu) ? ' · '.$k->is_kolu : '';
                $belgeNo = $k->belge_no ?: ('#'.$k->id);

                $secenekler['katilim:'.$k->id] = sprintf(
                    '%s · %s (%s)%s — %d konu (G:%d / S:%d / T:%d / Ö:%d)',
                    $belgeNo,
                    $tarih,
                    $tur,
                    $ekip,
                    $toplam,
                    $g,
                    $s,
                    $t,
                    $o,
                );
            }
        }

        $secenekler['varsayilan'] = 'Eğitim Katılım güncel 4 bölüm içeriği (Firma / Sektör Şablonu)';

        return $secenekler;
    }

    /**
     * Seçilen Eğitim Katılım kaynağından 4 bölümün dahil edilmiş konularını çözer.
     * Başka firmaya ait veya geçersiz kayıt ID'sinde null döndürür (IDOR koruması).
     *
     * @return array<string, array<int, array{konu: string, kod: ?string}>>|null
     */
    public function egitimKatilimdanKonulariCoz(string $kaynak): ?array
    {
        if (! $this->firma) {
            return null;
        }

        if (str_starts_with($kaynak, 'katilim:')) {
            $id = (int) substr($kaynak, 8);
            $katilim = EgitimKatilim::query()
                ->where('firma_id', $this->firma->id)
                ->where(fn ($q) => $q->whereNull('baslik_anahtari')->orWhere('baslik_anahtari', 'genel'))
                ->find($id);

            if (! $katilim) {
                return null;
            }

            $secimler = (array) ($katilim->konu_secimleri ?? []);
        } elseif ($kaynak === 'varsayilan') {
            $sektor = IseOzguSenkron::firmaGrubuOku($this->firma)
                ?: EgitimIcerikOlusturucu::naceSektoru($this->firma->nace_kodu);
            $secimler = EgitimFirmaIcerigi::bosForm($this->firma, 'genel', $sektor, 'ilk');

            if (empty($secimler['isyerine_ozgu']['maddeler'])) {
                $kutuphane = IseOzguEgitimKutuphanesi::firmaIcin($this->firma)
                    ->map(fn (array $k) => ['madde' => $k['ad'], 'dahil' => true])
                    ->values()
                    ->all();
                if ($kutuphane !== []) {
                    $secimler['isyerine_ozgu'] = ['maddeler' => $kutuphane];
                }
            }
        } else {
            return null;
        }

        $blokHaritasi = [
            'genel' => $secimler['genel_konular'] ?? [],
            'saglik' => $secimler['saglik_konulari'] ?? [],
            'teknik' => $secimler['teknik_konular'] ?? [],
            'ise_ozgu' => $secimler['isyerine_ozgu']['maddeler'] ?? [],
        ];

        $sonuc = [];
        foreach ($blokHaritasi as $kategori => $maddeler) {
            $sonuc[$kategori] = [];
            $gorulen = [];

            foreach ((array) $maddeler as $m) {
                if (! is_array($m)) {
                    $metin = trim((string) $m);
                    $dahil = true;
                    $kod = $kategori !== 'ise_ozgu' ? EgitimKonulari::kodBul($metin) : null;
                } else {
                    $dahil = ($m['dahil'] ?? true) !== false;
                    $metin = trim((string) ($m['madde'] ?? $m['konu'] ?? ''));
                    $kod = $kategori !== 'ise_ozgu' ? EgitimKonulari::maddeKodu($m) : null;
                }

                if (! $dahil || $metin === '') {
                    continue;
                }

                $anahtar = $kod ? 'kod:'.$kod : 'ad:'.EgitimKonulari::normalize($metin);
                if (isset($gorulen[$anahtar])) {
                    continue;
                }
                $gorulen[$anahtar] = true;

                $sonuc[$kategori][] = [
                    'konu' => $metin,
                    'kod' => $kod,
                ];
            }
        }

        return $sonuc;
    }

    /**
     * Eğitim Katılım'da kayıtlı 4 bölümden seçilenleri Yıllık Eğitim Planı'na aktarır/günceller.
     * Mevcut eşleşen satırların Planlandı (P) / Gerçekleşti (G) ayları, seçilmeyen bölümler
     * ve 5. Bölüm (Diğer Eğitimler) her zaman korunur.
     *
     * @param  array<int, string>  $bolumler
     * @return array{ok: bool, mesaj?: string, eklenen: int, korunan: int, guncellenen_bolumler: array<int, string>, bos_bolumler: array<int, string>, toplam: int}
     */
    public function egitimKatilimdan4BolumGuncelle(string $kaynak, array $bolumler, string $islem = 'guncelle'): array
    {
        abort_if($this->hekimMi(), 403);

        $plan = $this->plan();
        if (! $plan || ! $this->firma) {
            return ['ok' => false, 'mesaj' => 'Aktif firma veya yıllık plan bulunamadı.', 'eklenen' => 0, 'korunan' => 0, 'guncellenen_bolumler' => [], 'bos_bolumler' => [], 'toplam' => 0];
        }

        $gecerliBolumler = ['genel', 'saglik', 'teknik', 'ise_ozgu'];
        $seciliBolumler = array_values(array_intersect($gecerliBolumler, array_map('strval', $bolumler)));
        if ($seciliBolumler === []) {
            return ['ok' => false, 'mesaj' => 'En az bir bölüm seçmelisiniz.', 'eklenen' => 0, 'korunan' => 0, 'guncellenen_bolumler' => [], 'bos_bolumler' => [], 'toplam' => 0];
        }

        $kaynakKonulari = $this->egitimKatilimdanKonulariCoz($kaynak);
        if ($kaynakKonulari === null) {
            return ['ok' => false, 'mesaj' => 'Seçilen Eğitim Katılım kaydı bu firmaya ait değil veya bulunamadı.', 'eklenen' => 0, 'korunan' => 0, 'guncellenen_bolumler' => [], 'bos_bolumler' => [], 'toplam' => 0];
        }

        $islem = $islem === 'ekle' ? 'ekle' : 'guncelle';
        $mevcutEgitimler = array_values((array) ($plan->egitimler ?? []));

        // Mevcut satırları kategoriye göre grupla + eşleştirme indekslerini kur (P/G aylarını korumak için).
        $kategoriGruplari = ['genel' => [], 'saglik' => [], 'teknik' => [], 'ise_ozgu' => [], 'diger' => []];
        $bilinmeyenler = [];
        $kodIndeks = [];
        $adIndeks = [];

        foreach ($mevcutEgitimler as $satir) {
            $kat = (string) ($satir['kategori'] ?? 'diger');
            if (array_key_exists($kat, $kategoriGruplari)) {
                $kategoriGruplari[$kat][] = $satir;
            } else {
                $bilinmeyenler[] = $satir;
            }

            $kod = $satir['kod'] ?? ($kat !== 'ise_ozgu' && $kat !== 'diger' ? EgitimKonulari::kodBul($satir['konu'] ?? null) : null);
            if ($kod && ! isset($kodIndeks[$kat][$kod])) {
                $kodIndeks[$kat][$kod] = $satir;
            }

            $norm = EgitimKonulari::normalize($satir['konu'] ?? '');
            if ($norm !== '' && ! isset($adIndeks[$kat][$norm])) {
                $adIndeks[$kat][$norm] = $satir;
            }
        }

        $eklenen = 0;
        $korunan = 0;
        $guncellenenBolumler = [];
        $bosBolumler = [];

        foreach ($seciliBolumler as $kat) {
            $gelenler = $kaynakKonulari[$kat] ?? [];
            if ($gelenler === []) {
                $bosBolumler[] = $kat;
                continue;
            }

            $ornekSatir = $kategoriGruplari[$kat][0] ?? null;
            $varsayilanAylar = is_array($ornekSatir['aylar'] ?? null)
                ? array_map(fn ($d) => $d === 'tamamlandi' ? 'planlandi' : $d, array_pad($ornekSatir['aylar'], 12, 'bos'))
                : array_fill(0, 12, 'bos');

            $yeniBolum = $islem === 'ekle' ? $kategoriGruplari[$kat] : [];
            $ekliAnahtarlar = [];

            if ($islem === 'ekle') {
                foreach ($yeniBolum as $mevcut) {
                    $mKod = $mevcut['kod'] ?? ($kat !== 'ise_ozgu' ? EgitimKonulari::kodBul($mevcut['konu'] ?? null) : null);
                    if ($mKod) {
                        $ekliAnahtarlar['kod:'.$mKod] = true;
                    }
                    $mNorm = EgitimKonulari::normalize($mevcut['konu'] ?? '');
                    if ($mNorm !== '') {
                        $ekliAnahtarlar['ad:'.$mNorm] = true;
                    }
                    $korunan++;
                }
            }

            foreach ($gelenler as $madde) {
                $konu = $madde['konu'];
                $kod = $madde['kod'];
                $norm = EgitimKonulari::normalize($konu);

                if ($islem === 'ekle') {
                    if (($kod && isset($ekliAnahtarlar['kod:'.$kod])) || ($norm !== '' && isset($ekliAnahtarlar['ad:'.$norm]))) {
                        continue;
                    }
                }

                $eslesen = ($kod && isset($kodIndeks[$kat][$kod]))
                    ? $kodIndeks[$kat][$kod]
                    : ($norm !== '' && isset($adIndeks[$kat][$norm]) ? $adIndeks[$kat][$norm] : null);

                if ($eslesen !== null && $islem === 'guncelle') {
                    $satir = $eslesen;
                    $satir['konu'] = $konu;
                    $satir['kategori'] = $kat;
                    if ($kod) {
                        $satir['kod'] = $kod;
                    }
                    $yeniBolum[] = $satir;
                    $korunan++;
                } else {
                    $yontem = YillikEgitimPlanlayici::zorunluYuzYuzeMi(['kategori' => $kat, 'konu' => $konu], $this->firma)
                        ? 'yuz_yuze'
                        : 'uzaktan';

                    $satir = [
                        'konu' => $konu,
                        'kategori' => $kat,
                        'yontem' => $yontem,
                        'egitim_yeri' => YillikEgitimPlanlayici::varsayilanEgitimYeri($yontem, $kat),
                        'plan_modu' => $this->egitimPlanModu,
                        'hafta' => $ornekSatir['hafta'] ?? 2,
                        'sure_saat' => null,
                        'online_saat' => 0.0,
                        'yuz_yuze_saat' => 0.0,
                        'egitici' => $ornekSatir['egitici'] ?? ($kat === 'saglik' ? 'İŞYERİ HEKİMİ' : 'İŞ GÜVENLİĞİ UZMANI'),
                        'hedef' => IsKalemiKutuphanesi::hedefOlustur($konu),
                        'hedef_kitle' => $ornekSatir['hedef_kitle'] ?? 'Tüm Çalışanlar',
                        'firma_ozel' => $kat === 'ise_ozgu',
                        'aylar' => $varsayilanAylar,
                    ];
                    if ($kod) {
                        $satir['kod'] = $kod;
                    }

                    $yeniBolum[] = $satir;
                    $eklenen++;
                }

                if ($kod) {
                    $ekliAnahtarlar['kod:'.$kod] = true;
                }
                if ($norm !== '') {
                    $ekliAnahtarlar['ad:'.$norm] = true;
                }
            }

            $kategoriGruplari[$kat] = $yeniBolum;
            $guncellenenBolumler[] = $kat;
        }

        $yeniEgitimler = array_values([
            ...$kategoriGruplari['genel'],
            ...$kategoriGruplari['saglik'],
            ...$kategoriGruplari['teknik'],
            ...$kategoriGruplari['ise_ozgu'],
            ...$kategoriGruplari['diger'],
            ...$bilinmeyenler,
        ]);

        $yeniEgitimler = YillikEgitimPlanlayici::satirlaraUygula($yeniEgitimler, $this->firma, $this->egitimPlanModu, true);

        $plan->update(['egitimler' => $yeniEgitimler]);
        unset($this->plan, $this->egitimAnalizi);

        return [
            'ok' => true,
            'eklenen' => $eklenen,
            'korunan' => $korunan,
            'guncellenen_bolumler' => $guncellenenBolumler,
            'bos_bolumler' => $bosBolumler,
            'toplam' => count($yeniEgitimler),
        ];
    }

    /** @param  mixed  $maddeler */
    private function dahilMaddeSayisi(mixed $maddeler): int
    {
        if (! is_array($maddeler)) {
            return 0;
        }

        $sayi = 0;
        foreach ($maddeler as $m) {
            if (is_array($m)) {
                if (($m['dahil'] ?? true) !== false && filled(trim((string) ($m['madde'] ?? $m['konu'] ?? '')))) {
                    $sayi++;
                }
            } elseif (filled(trim((string) $m))) {
                $sayi++;
            }
        }

        return $sayi;
    }
}
