# CLAUDE.md

## Proje: mehse İSG

Tek kişilik İş Güvenliği Uzmanı için İSG operasyon yönetim paneli. `isgpratik` ekran
görüntüleri referans (`C:\Users\mozde\Desktop\isgpratik\`), yol haritası: `MIMARI.md`.

- **Yığın:** Laravel 12 + Filament v5 (PHP 8.2, XAMPP)
- **DB:** MySQL `mehse` (root / şifresiz)
- **Erişim:** <http://localhost/mehse/> → `public/admin`
- **Panel:** tek panel `admin`, açık tema varsayılan (05.09.2026'da koyudan çevrildi,
  bkz. MIMARI.md), birincil renk mavi (`Color::Blue`), font IBM Plex Sans
- **Giriş:** yerel geliştirme hesabı bu dosyada TUTULMAZ (depo GitHub'da). Kullanıcıdan iste.

### Komutlar

```bash
"C:/xampp/php/php.exe" artisan <komut>
"C:/xampp/php/php.exe" "C:/xampp/php/composer.phar" <komut>

php artisan migrate        # yalnızca yeni migration'lar
php artisan db:seed --class=TehlikeKutuphanesiSeeder
php artisan test           # güncel sayı için MIMARI.md; testler sqlite :memory: ile çalışır, MySQL gerekmez
```

### Kurallar

- **`isgpratik`'in kodu / markası / metinleri birebir kopyalanmaz** — modül ve akış
  mantığı referans alınır.
- **Önceki projelerden (yeni-proje, katip-isg) kod alınmaz.** Sıfırdan.
- Model & tablo adları Türkçe (`Firma`, `firmalar`, `RiskDegerlendirmesi`).
- Filament v5: `Filament\Schemas\Schema`, `Filament\Actions\*`, `->recordActions()`,
  `->toolbarActions()`. `$guarded = ['id']`, enum sabitleri model içinde `const` dizi.
- Mevzuata bağlı sabitler `config/isg.php`.
- Her modül: kullanıcı ilgili `isgpratik` ekran görüntüsünü verince planlanıp yazılır.

### Diğer projeler (KARIŞTIRMA)

- `yeni-proje` — ayrı İSG/OSGB projesi
- `katip-isg` — ayrı tek-firma İSG projesi
