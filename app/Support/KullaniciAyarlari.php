<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use WeakMap;

/**
 * Kullanıcı ayarları (users.ayarlar JSON) — Ayarlar sayfasının tek kaynağı.
 *
 * Kayıtlı değer yoksa varsayılan döner; varsayılanlar bu özellik gelmeden önce
 * kodda/config'te sabit olan değerlerle birebir aynı, yani ayar kaydetmemiş
 * kullanıcı için hiçbir davranış değişmez.
 *
 * Eşikler "görüntüleyen kullanıcıya" göre çözülür (Auth), çünkü model
 * metotları (EgitimKaydi::durum() vb.) kullanıcı parametresi almıyor; Kontrol
 * Merkezi kriter muafiyeti ise verinin sahibine göre (PortfoyKarne $userId).
 */
class KullaniciAyarlari
{
    /**
     * Temalar (16.11.2026, kullanıcı kararı): "mehse" adlı iki tema (MEHSE, MEHSE Modern) kaldırıldı;
     * Klasik, Google Material, Windows 11, Saha, Açık alan, Kağıt kaldı, Pano varsayılan.
     * Kayıtlı eski "mehse"/"modern" seçimi tema() ile Pano'ya düşer.
     */
    public const VARSAYILAN_TEMA = 'pano';

    public const TEMALAR = [
        'pano' => 'Modern Kurumsal', // 11.12.2026: tema seçicideki adla aynı (eskiden "Pano")
        'klasik' => 'Klasik',
        'material' => 'Google Material',
        'windows11' => 'Windows 11',
        'saha' => 'Saha',
        'acik_alan' => 'Açık alan',
        'kagit' => 'Kağıt',
    ];

    public const YOGUNLUKLAR = [
        'rahat' => 'Rahat',
        'kompakt' => 'Kompakt',
    ];

    public const YAZI_BOYUTLARI = [
        'kucuk' => 'Küçük',
        'normal' => 'Normal',
        'buyuk' => 'Büyük',
    ];

    /** Telefon ana ekranı: standart Ana Sayfa (pano) ya da Saha Ekranı (kısayol kartları). */
    public const ANA_EKRANLAR = [
        'standart' => 'Ana Sayfa (pano)',
        'saha' => 'Saha Ekranı (hızlı işlemler)',
    ];

    /**
     * Saha Ekranı kısayolları: anahtar => [etiket, heroicon, rota adı, rota parametreleri].
     * Sıra burada tanımlanan sıradır. Hangilerinin görüneceği kullanıcı ayarında.
     */
    public const SAHA_KISAYOLLARI = [
        'ziyaret' => ['Bugün · Ziyaret', 'heroicon-o-map-pin', 'filament.admin.pages.ziyaret', []],
        'saha_gozlem' => ['Saha Gözlem', 'heroicon-o-document-magnifying-glass', 'filament.admin.pages.ai-saha-analizi', []],
        'bulgu' => ['Hızlı Bulgu', 'heroicon-o-camera', 'filament.admin.pages.hizli-saha-bulgusu', []],
        'ptw' => ['İş İzni Kapat', 'heroicon-o-shield-check', 'filament.admin.pages.ziyaret', ['islem' => 'ptw']],
        'ramak' => ['Ramak Kala', 'heroicon-o-exclamation-triangle', 'filament.admin.pages.ziyaret', ['islem' => 'ramak']],
        'olay' => ['Olay Kayıtları', 'heroicon-o-clipboard-document-list', 'filament.admin.pages.olay-kayitlari', []],
        'dof' => ['DÖF Defteri', 'heroicon-o-clipboard-document-check', 'filament.admin.pages.tespit-oneri-defteri', []],
        'arsiv' => ['Arşiv', 'heroicon-o-folder-open', 'filament.admin.pages.dokuman-yonetimi', []],
        'firmalar' => ['Firmalar', 'heroicon-o-building-office-2', 'filament.admin.resources.firmalar.index', []],
    ];

    /** Kayıt yoksa seçili kısayollar (DÖF Defteri varsayılan değil). */
    public const SAHA_VARSAYILAN_KISAYOLLAR = ['ziyaret', 'saha_gozlem', 'bulgu', 'ptw', 'ramak', 'olay', 'arsiv', 'firmalar'];

    /**
     * Uyarı eşikleri: anahtar => [etiket, açıklama, varsayılan gün].
     * Varsayılan null ise config'ten okunur (mevcut config anahtarı korunur).
     */
    public const ESIKLER = [
        'egitim' => ['Eğitim geçerliliği', 'Çalışan eğitiminin geçerliliği bitmeden kaç gün önce "yakında" sayılsın', 60],
        'ekipman' => ['Periyodik kontrol (ekipman)', 'İş ekipmanının sonraki kontrol tarihine kaç gün kala "yaklaşan" sayılsın', null],
        'onayli_defter' => ['Onaylı defter nüshası', 'Onaylı defter nüshasının yenileme tarihine kaç gün kala uyarı çıksın', null],
        'kkd' => ['KKD yenileme / SKT', 'Zimmetli KKD\'nin veya stok kartının yenileme / son kullanma tarihine kaç gün kala "yaklaşan" sayılsın', 30],
        'kimyasal' => ['Kimyasal / GBF gözden geçirme', 'Kimyasal ürünün gözden geçirme tarihine kaç gün kala "yaklaşan" sayılsın', 60],
        'kontrol_vade' => ['Kontrol Merkezi vadeleri', 'Firma checklist maddesinin vade tarihine kaç gün kala "yakın" gösterilsin', 30],
    ];

    private const ESIK_CONFIG = [
        'ekipman' => ['isg.periyodik_kontrol.vize_yaklasan_gun', 30],
        'onayli_defter' => ['isg.onayli_defter.yaklasan_gun', 15],
    ];

    /** @var WeakMap<User, array<string, mixed>>|null model nesnesi başına önbellek (id'ye bağlı değil — testlerde id'ler yeniden kullanılıyor) */
    private static ?WeakMap $onbellek = null;

    /** @return array<string, mixed> */
    public static function varsayilanlar(): array
    {
        $esikler = [];
        foreach (array_keys(self::ESIKLER) as $anahtar) {
            $esikler[$anahtar] = self::varsayilanEsik($anahtar);
        }

        return [
            'tema' => self::VARSAYILAN_TEMA,
            'yogunluk' => 'rahat',
            'yazi_boyutu' => 'normal',
            'esikler' => $esikler,
            'kontrol_haric' => [],
            // Yalnız takip edilen (eksik sayılmayan) kriterler — null: config'teki
            // 'takip' => true varsayılanı. Ayarlar > Kontrol Merkezi'nden değişir.
            'kontrol_yalniz_takip' => null,
            // Arşiv hatırlatma ayarları (Arşiv > Hatırlatma Ayarları).
            'arsiv' => ['yaklasan_gun' => (int) config('arsiv.yaklasan_gun', 30)],
            // OSGB yönetim politikaları (F5): ıslak/canlı imza zorunluluğu + merkezi ziyaret takvimi kilidi.
            'politika' => [
                'islak_imza_zorunlu' => false,
                'merkezi_ziyaret_programi' => false,
            ],
            'ana_ekran' => 'standart',
            // Anahtar => açık mı. Map olduğu için kaydedilen değer varsayılanı ezer, liste gibi kaymaz.
            'saha_kisayollar' => array_map(
                fn (string $anahtar) => in_array($anahtar, self::SAHA_VARSAYILAN_KISAYOLLAR, true),
                array_combine(array_keys(self::SAHA_KISAYOLLARI), array_keys(self::SAHA_KISAYOLLARI)),
            ),
        ];
    }

    /** Kullanıcının telefon ana ekranı Saha Ekranı mı? */
    public static function sahaAnaEkrani(?User $user = null): bool
    {
        return self::hepsi($user)['ana_ekran'] === 'saha';
    }

    /** OSGB politikası: ıslak / canlı imza taraması zorunlu mu? (F5) */
    public static function islakImzaZorunluMu(?User $user = null): bool
    {
        return self::osgbPolitikaAktifMi('islak_imza_zorunlu', $user);
    }

    /** OSGB politikası: ziyaret programı merkezi olarak mı yönetiliyor? (F5) */
    public static function merkeziZiyaretProgramiMi(?User $user = null): bool
    {
        return self::osgbPolitikaAktifMi('merkezi_ziyaret_programi', $user);
    }

    /**
     * Kurumsal OSGB politikası: kullanıcının kendi ayarında açıksa veya sahip hesabın
     * politikasında açıksa uzman hesapları için de etkin sayılır.
     */
    private static function osgbPolitikaAktifMi(string $anahtar, ?User $user = null): bool
    {
        $user ??= self::aktifKullanici();

        if ((bool) (self::hepsi($user)['politika'][$anahtar] ?? false)) {
            return true;
        }

        if (! $user || $user->sahipMi()) {
            return false;
        }

        foreach (User::query()->where('rol', 'sahip')->get() as $sahip) {
            if ((bool) (self::hepsi($sahip)['politika'][$anahtar] ?? false)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Saha Ekranı'nda görünecek kısayollar (katalog sırasıyla).
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: array<string, string>}>
     */
    public static function sahaKisayollari(?User $user = null): array
    {
        $secili = self::hepsi($user)['saha_kisayollar'];

        return array_filter(
            self::SAHA_KISAYOLLARI,
            fn (string $anahtar) => ! empty($secili[$anahtar]),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /** @return array<string, mixed> kayıtlı değerler varsayılanlarla birleştirilmiş */
    public static function hepsi(?User $user = null): array
    {
        $user ??= self::aktifKullanici();

        if (! $user) {
            return self::varsayilanlar();
        }

        self::$onbellek ??= new WeakMap;

        return self::$onbellek[$user] ??= array_replace_recursive(
            self::varsayilanlar(),
            array_filter((array) ($user->ayarlar ?? []), fn ($v) => $v !== null),
        );
    }

    public static function tema(?User $user = null): string
    {
        $tema = (string) self::hepsi($user)['tema'];

        return array_key_exists($tema, self::TEMALAR) ? $tema : self::VARSAYILAN_TEMA;
    }

    public static function esik(string $anahtar, ?User $user = null): int
    {
        $gun = (int) (self::hepsi($user)['esikler'][$anahtar] ?? self::varsayilanEsik($anahtar));

        return max(1, min(365, $gun));
    }

    /** @return array<int, string> Kontrol Merkezi'nde takip dışı bırakılan kriter anahtarları */
    public static function kontrolHaric(?int $userId): array
    {
        if (! $userId) {
            return [];
        }

        $aktif = self::aktifKullanici();
        $user = $aktif?->id === $userId ? $aktif : User::query()->find($userId);

        return $user ? array_values((array) self::hepsi($user)['kontrol_haric']) : [];
    }

    /**
     * Eksik sayılmayan, yalnız takip edilen kriter anahtarları (iş kazası,
     * meslek hastalığı gibi her işyerinde olması gerekmeyen kayıtlar).
     * Kullanıcı Ayarlar'da hiç seçim yapmadıysa config varsayılanı döner.
     *
     * @return array<int, string>
     */
    public static function kontrolYalnizTakip(?int $userId): array
    {
        $kayitli = null;

        if ($userId) {
            $aktif = self::aktifKullanici();
            $user = $aktif?->id === $userId ? $aktif : User::query()->find($userId);
            $kayitli = $user ? self::hepsi($user)['kontrol_yalniz_takip'] : null;
        }

        if (is_array($kayitli)) {
            return array_values($kayitli);
        }

        return array_values(array_column(array_filter(
            config('isg.kontrol_merkezi.kriterler', []),
            fn (array $k): bool => (bool) ($k['takip'] ?? false),
        ), 'anahtar'));
    }

    /** Arşivde belgenin "yaklaşıyor" sayılacağı gün (Arşiv > Hatırlatma Ayarları). */
    public static function arsivYaklasanGun(?User $user = null): int
    {
        return max(1, min(365, (int) (self::hepsi($user)['arsiv']['yaklasan_gun'] ?? 30)));
    }

    /**
     * Arşivde takip dışı bırakılan kategori anahtarları. Kayıtlı değer yoksa
     * varsayılan: "takip grubu" (OSGB arşiv evrakları) dışındaki kural
     * kategorileri. Liste olduğu için hepsi()'nin özyinelemeli birleştirmesinden
     * değil doğrudan kayıttan okunur (array_replace_recursive listeleri indeksle karıştırır).
     *
     * @return array<int, string>
     */
    public static function arsivHaric(?User $user = null): array
    {
        $user ??= self::aktifKullanici();
        $kayitli = $user ? (((array) ($user->ayarlar ?? []))['arsiv']['haric'] ?? null) : null;

        if (is_array($kayitli)) {
            return array_values($kayitli);
        }

        $grup = config('arsiv.takip_grubu');

        return collect(config('arsiv.kategoriler'))
            ->filter(fn ($k) => $k['kural'] !== 'kayit' && $grup && $k['grup'] !== $grup)
            ->keys()
            ->values()
            ->all();
    }

    /** @param  array<string, mixed>  $degerler */
    public static function kaydet(User $user, array $degerler): void
    {
        $user->forceFill([
            'ayarlar' => array_replace((array) ($user->ayarlar ?? []), $degerler),
        ])->save();

        self::$onbellek?->offsetUnset($user);
    }

    public static function onbellegiTemizle(): void
    {
        self::$onbellek = null;
    }

    private static function varsayilanEsik(string $anahtar): int
    {
        if (isset(self::ESIK_CONFIG[$anahtar])) {
            [$config, $yedek] = self::ESIK_CONFIG[$anahtar];

            return (int) config($config, $yedek);
        }

        return (int) (self::ESIKLER[$anahtar][2] ?? 30);
    }

    private static function aktifKullanici(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }
}
