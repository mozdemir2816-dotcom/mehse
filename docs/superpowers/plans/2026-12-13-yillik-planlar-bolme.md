# Yıllık Planlar Bölme (M1, 1. sayfa) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `YillikPlanlar.php` (~2.270 satır) ve `yillik-planlar.blade.php` (1.330 satır) konu dosyalarına bölünür; davranış birebir aynı kalır.

**Architecture:** Yöntemler satır satır (yeniden yazılmadan) `App\Filament\Pages\Concerns` altındaki trait'lere taşınır; Livewire özellikleri, `mount`, `firma/plan`, `updated*`, `planiKaydet` ana sınıfta kalır. Görünümdeki üç sekme bloğu `@include` parçalarına taşınır (Blade @include üst kapsamın değişkenlerini geçirir).

**Tech Stack:** Laravel 12, Filament v5, Livewire 3, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-13-buyuk-sayfa-bolme-design.md`

## Global Constraints
- Kod satırları kopyalanarak taşınır; içerik, ad, imza, öznitelik (`#[Computed]` vb.) ve docblock değişmez.
- Trait'te yalnız kullandığı `use` içe aktarmaları bulunur; ana sınıftan kullanılmayanlar çıkarılır.
- Başlık eylemlerinin sırası aynı kalır.
- Canlıya alma ve push yalnız kullanıcı onayıyla.

## Review Focus
1. `#[Computed]` yöntemi taşınırken özniteliği geride kalırsa `unset($this->plan)` / `$this->egitimAnalizi` önbelleği bozulur → taşıma bloğu özniteliği ve docblock'u içermeli.
2. Trait'te `self::AYLAR` / `static::$planTuru` kullanan Ana sınıf sabitleri — trait'te `self` kullanan sınıfı gösterir; çalışmalı, testler kapsar.
3. Bir içe aktarma (ör. `Carbon`, `Str`) trait'te eksik kalırsa yalnız o yol çalışınca hata verir → her trait için kısa ad taraması + `php -l` + tüm Yıllık testleri.
4. Blade parçasında `@php` ile üst görünümde tanımlanan değişkenler (`$p`, `$kilit`) kullanılır → @include onları geçirir; ekran görüntüsü karşılaştırması kapsar.
5. Başlık eylemleri üç yönteme bölünürken bir eylem düşerse düğme kaybolur → test: eylem adları listesi öncesi/sonrası aynı.

---

### Task 1: Taban ölçümü

- [ ] Yıllık testlerini çalıştır, sayıyı kaydet: `php artisan test --filter=Yillik` → hepsi PASS.
- [ ] Taban ekran görüntüleri + stil dökümü: Çalışma / Eğitim / Değerlendirme sayfaları, windows11 + pano + klasik (`ekran.mjs`, `STIL=1`).
- [ ] Başlık eylem adlarını kaydet (tinker: her alt sınıf için `getHeaderActions()` düzleştirilmiş `getName()` listesi).

### Task 2: PHP sınıfını trait'lere böl

**Files:**
- Create: `app/Filament/Pages/Concerns/YillikPlanIsKalemleri.php` — iş kalemi / iş grubu / firmaya özel (anaIsKalemiGrubu … firmaOzelDurumuDegistir)
- Create: `app/Filament/Pages/Concerns/YillikCalismaPlaniIslemleri.php` — kilit, ay hücreleri, çalışma filtre/analiz, faaliyet düzenle/taşı/periyot/ekle/sil
- Create: `app/Filament/Pages/Concerns/YillikEgitimPlaniIslemleri.php` — egitimEkle … egitimSil
- Create: `app/Filament/Pages/Concerns/YillikPlanEylemleri.php` — tarih yardımcıları, uyarlanabilirFirmalar, insaatFirmaIdleri, getHeaderActions (planIslemEylemleri / ciktiEylemleri / aktarimEylemleri), dosyaAlani, exceliIsle
- Modify: `app/Filament/Pages/YillikPlanlar.php`

- [ ] Betikle yöntem bloklarını (öznitelik + docblock dahil) taşı; `getHeaderActions(): array { return [...$this->planIslemEylemleri(), ...$this->ciktiEylemleri(), ...$this->aktarimEylemleri()]; }`
- [ ] `php -l` dört dosya + ana sınıf; kısa ad taraması ile `use` listeleri.
- [ ] `php artisan test --filter=Yillik` → Task 1 sayısıyla aynı, hepsi PASS. Eylem adları listesi Task 1 ile aynı.

### Task 3: Görünümü parçalara böl

**Files:**
- Create: `resources/views/filament/pages/yillik-planlar/calisma.blade.php` (blok 92–520 içi), `egitim.blade.php` (522–1114), `degerlendirme.blade.php` (1116–1326)
- Modify: `resources/views/filament/pages/yillik-planlar.blade.php` — her `@if ($sekme === …)` içi `@include('filament.pages.yillik-planlar.<ad>')`

- [ ] Taşı; `php artisan view:cache` → derlendi.
- [ ] Yıllık testleri PASS; ekran görüntüsü + stil dökümü Task 1 ile karşılaştır (yalnız alt piksel gürültüsü).
- [ ] Commit: `git add` yalnız bu dosyalar + plan/spec; mesaj "M1: Yillik Planlar sayfasi konu dosyalarina bolundu (davranis ayni)".
