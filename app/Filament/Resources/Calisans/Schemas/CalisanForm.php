<?php

namespace App\Filament\Resources\Calisans\Schemas;

use App\Models\Calisan;
use App\Models\Firma;
use App\Support\KimlikNoDogrulayici;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class CalisanForm
{
    /**
     * @param  bool  $firmaSecimi  Standalone kaynakta true; relation manager'da false
     *                             (firma ilişkiden gelir, $firmaId ile verilir).
     */
    public static function configure(Schema $schema, bool $firmaSecimi = true, ?int $firmaId = null): Schema
    {
        return $schema->components([
            // 3 sütun + yardım metinleri kısa: form tek ekrana sığsın (06.10.2026)
            Section::make()
                ->columns(['default' => 1, 'sm' => 2, 'lg' => 3])
                ->columnSpanFull()
                ->schema([
                    ...($firmaSecimi ? [
                        Select::make('firma_id')->label('Firma')
                            ->options(fn () => Firma::calismaPortfoyu()
                                ->orderBy('unvan')->secenekler())
                            ->searchable()->preload()->required()->live(),
                    ] : []),
                    TextInput::make('ad_soyad')->label('Ad soyad')->required()->maxLength(255),
                    TextInput::make('tc')->label('T.C. Kimlik No')->maxLength(11)->rule('digits:11')->nullable()
                        ->rule(fn (Get $get, ?\Illuminate\Database\Eloquent\Model $record) => function (string $attribute, $value, \Closure $fail) use ($get, $firmaId, $record): void {
                            $tc = trim((string) $value);
                            if ($tc === '') {
                                return;
                            }
                            $eskiDegismedi = $record && trim((string) $record->tc) === $tc;
                            if (! $eskiDegismedi && ! KimlikNoDogrulayici::tcGecerli($tc)) {
                                $fail('Geçersiz T.C. Kimlik No — kontrol hanesi (10. ve 11. hane) doğrulanamadı.');

                                return;
                            }
                            $hedefFirmaId = $firmaId ?? ($get('firma_id') ? (int) $get('firma_id') : ($record?->firma_id ?? null));
                            if ($hedefFirmaId) {
                                $mukerrer = Calisan::query()
                                    ->where('firma_id', $hedefFirmaId)
                                    ->where('tc', $tc)
                                    ->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))
                                    ->exists();
                                if ($mukerrer) {
                                    $fail('Bu T.C. Kimlik No aynı işyerinde başka bir çalışanda zaten kayıtlı.');
                                }
                            }
                        }),
                    TextInput::make('gorev')->label('Görevi')->maxLength(255),
                    TextInput::make('departman')->label('Departman')->maxLength(255),
                    TextInput::make('sube')->label('Şube')->maxLength(255)
                        ->placeholder('Şube / şantiye / lokasyon')
                        ->datalist(fn (Get $get) => static::firmaSubeleri($firmaId ?? $get('firma_id'))),
                    Select::make('cinsiyet')->label('Cinsiyet')->options(Calisan::CINSIYETLER)->placeholder('Belirtilmedi'),
                    DatePicker::make('ise_giris')->label('İşe giriş')->native(false)->displayFormat('d.m.Y'),
                    DatePicker::make('isten_cikis')->label('İşten çıkış')->native(false)->displayFormat('d.m.Y')
                        ->afterOrEqual('ise_giris')
                        ->live()
                        ->afterStateUpdated(fn ($state, Set $set) => filled($state) ? $set('aktif', false) : null)
                        ->hintIcon('heroicon-o-information-circle', 'Çıkış tarihi girilince personel pasife alınır'),
                    TextInput::make('ozel_durum')->label('Özel durum (engelli / hükümlü vb.)')->maxLength(255)
                        ->datalist(Calisan::OZEL_DURUM_ONERILERI),
                    DatePicker::make('dogum_tarihi')->label('Doğum tarihi')->native(false)->displayFormat('d.m.Y')
                        ->live()
                        ->rule(fn (Get $get, ?\Illuminate\Database\Eloquent\Model $record) => function (string $attribute, $value, \Closure $fail) use ($get, $firmaId, $record): void {
                            if (blank($value)) {
                                return;
                            }
                            $yas = \Illuminate\Support\Carbon::parse($value)->age;
                            if ($yas < 15) {
                                $fail('4857 sayılı İş Kanunu m.71 gereği 15 yaşını doldurmamış çocuk işçi çalıştırılamaz.');

                                return;
                            }
                            if ($yas < 18) {
                                $hedefFirmaId = $firmaId ?? ($get('firma_id') ? (int) $get('firma_id') : ($record?->firma_id ?? null));
                                $sinif = $hedefFirmaId ? Firma::query()->whereKey($hedefFirmaId)->value('tehlike_sinifi') : null;
                                if ($sinif === 'cok_tehlikeli') {
                                    $fail('4857 m.85 ve 6331 sayılı Kanun gereği 18 yaşını doldurmamış çalışanlar Çok Tehlikeli sınıftaki işyerlerinde çalıştırılamaz.');
                                }
                            }
                        })
                        ->helperText(function (Get $get, ?\Illuminate\Database\Eloquent\Model $record) use ($firmaId): string {
                            $dogum = $get('dogum_tarihi');
                            if (filled($dogum)) {
                                $yas = \Illuminate\Support\Carbon::parse($dogum)->age;
                                if ($yas < 18) {
                                    $hedefFirmaId = $firmaId ?? ($get('firma_id') ? (int) $get('firma_id') : ($record?->firma_id ?? null));
                                    $sinif = $hedefFirmaId ? Firma::query()->whereKey($hedefFirmaId)->value('tehlike_sinifi') : null;
                                    if ($sinif === 'cok_tehlikeli') {
                                        return "⚠ YASAK ({$yas} yaş): Çok Tehlikeli sınıfta 18 yaş altı çalıştırılamaz (4857 m.85).";
                                    }
                                    if ($sinif === 'tehlikeli') {
                                        return "⚠ GENÇ İŞÇİ ({$yas} yaş): Tehlikeli sınıfta yalnız mesleki eğitim / çıraklık kapsamında çalıştırılabilir ve 6 ayda bir EK-2 muayenesi zorunludur.";
                                    }

                                    return "⚠ GENÇ İŞÇİ ({$yas} yaş): 6331 m.15 gereği 6 ayda bir periyodik muayeneye tabidir.";
                                }
                            }

                            return '18 yaş altı çalışanlar 6331 m.15 gereği 6 aylık periyodik muayeneye tabidir; çok tehlikeli işlerde çalıştırılamaz (4857 m.85).';
                        }),
                    Select::make('kan_grubu')->label('Kan grubu')
                        ->options(collect(['0 Rh+', '0 Rh-', 'A Rh+', 'A Rh-', 'B Rh+', 'B Rh-', 'AB Rh+', 'AB Rh-'])
                            ->mapWithKeys(fn ($v) => [$v => $v])),
                    TextInput::make('telefon')->label('Telefon')->tel()->maxLength(30),
                    TextInput::make('eposta')->label('E-posta')->email()->maxLength(255),
                    Toggle::make('agir_tehlikeli_iste')->label('Mesleki eğitim gerektiren işte çalışıyor (6331 m.17/3)'),
                    Toggle::make('aktif')->label('Aktif')->default(true),
                    Select::make('rol_etiketleri')
                        ->label('İSG Rol & Yetkinlik Rozetleri')
                        ->options(Calisan::ROL_ETIKETLERI)
                        ->multiple()
                        ->searchable()
                        ->columnSpanFull(),
                    TextInput::make('myk_belge_no')->label('MYK Belge No')->maxLength(80),
                    DatePicker::make('myk_gecerlilik')->label('MYK Geçerlilik')->native(false)->displayFormat('d.m.Y'),
                    DatePicker::make('src_gecerlilik')->label('SRC Geçerlilik')->native(false)->displayFormat('d.m.Y'),
                    DatePicker::make('psikoteknik_gecerlilik')->label('Psikoteknik Geçerlilik')->native(false)->displayFormat('d.m.Y'),
                    DatePicker::make('operatorluk_gecerlilik')->label('Operatörlük / G Sınıfı Geçerlilik')->native(false)->displayFormat('d.m.Y'),
                    Textarea::make('notlar')->label('Notlar')->rows(1)->columnSpanFull(),
                ]),
        ]);
    }

    /** Firmada daha önce girilmiş şube adları — yazım birliği için öneri (kiracı izole). */
    public static function firmaSubeleri(mixed $firmaId): array
    {
        if (blank($firmaId) || ! Firma::query()->whereKey((int) $firmaId)->exists()) {
            return [];
        }

        return Calisan::query()->where('firma_id', (int) $firmaId)->whereNotNull('sube')
            ->distinct()->orderBy('sube')->pluck('sube')->all();
    }
}
