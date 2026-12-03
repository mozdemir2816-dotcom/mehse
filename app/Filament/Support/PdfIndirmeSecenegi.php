<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Radio;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Eğitim sertifikası PDF çıktılarında paylaşılan "Toplu / Tek Tek (isimle ayrı PDF)" seçimi.
 * Tek Tek seçildiğinde çoklu katılımcıda her kişi kendi adıyla ayrı PDF olarak tek ZIP arşivinde,
 * tek katılımcıda doğrudan kişi adıyla PDF olarak indirilir.
 */
final class PdfIndirmeSecenegi
{
    public static function alan(): Radio
    {
        return Radio::make('pdf_dagitim')
            ->label('PDF indirme şekli')
            ->options([
                'toplu' => 'Toplu (Tek PDF — tüm katılımcılar)',
                'tek_tek' => 'Tek Tek (İsimle ayrı PDF dosyaları — ZIP)',
            ])
            ->default('toplu')
            ->inline()
            ->required();
    }

    /** Çıktı biçimi (Excel / PDF) sorulan formlarda yalnız PDF seçildiğinde görünür. */
    public static function pdfSeciliyseAlan(): Radio
    {
        return self::alan()
            ->visible(fn (Get $get): bool => ($get('bicim') ?? 'xlsx') === 'pdf');
    }

    public static function tekTekMi(array $data): bool
    {
        return ($data['pdf_dagitim'] ?? 'toplu') === 'tek_tek';
    }
}
