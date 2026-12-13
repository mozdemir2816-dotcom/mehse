# Windows 11 tema pilotu — Uygulama planı

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Steps use checkbox (`- [ ]`) syntax.

**Goal:** 11 ana ekrandaki gömülü renkleri `var(--mt-*, #eski)` biçimine çevirip değerleri yalnız Windows 11'de tanımlamak; Windows 11 bloğundaki gereksiz `!important`'ları kaldırmak.
**Architecture:** Değişkenler `html[data-mehse-tema="windows11"]` içinde; ekranlarda yedek değer eski renk → diğer temalar birebir aynı. Dönüşüm bir Python betiğiyle (eşleme tablosu) yapılır, `<script>` blokları atlanır.
**Tech Stack:** Laravel 12 + Filament v5, Vite (`npm run build`), Playwright (ekran görüntüsü), Python (dönüşüm + piksel karşılaştırma).
**Spec:** `docs/superpowers/specs/2026-12-13-windows11-tema-pilot-design.md`

## Global Constraints
- Diğer temalarda tek piksel fark = hata.
- Risk/durum renklerinin anlamı korunur; WCAG AA 4.5:1.
- PDF görünümleri, `<script>` içi, JS çizimleri hariç.
- Veritabanı değişikliği yok; canlıya yükleme kullanıcı onayıyla.

## Review Focus
- Blade içindeki `{{ $renk }}` gibi PHP'den gelen renkler: dönüştürülmez (betik yalnız düz hex yakalar).
- `<style>` blokları içindeki hex: dönüştürülür; `@media print` bloğu içi atlanır.
- `#fff`/`#FFFFFF` beyaz yazı (koyu zemin üzerinde) → `--mt-yuzey`'e eşlenmez; `color:` bağlamında beyaz olduğu gibi kalır.
- Alpine `:style` / `x-bind:style` ifadelerindeki hex: dönüştürülür (string içinde CSS); JS mantık karşılaştırmaları içermemeli — betik sonrası grep ile kontrol.
- SVG `fill=`/`stroke=` öznitelikleri: `var()` öznitelikte çalışmaz → atlanır.

---

### Task 1: Ekran görüntüsü düzeneği + "önce" görüntüleri
**Files:** Create: scratchpad `ekran.mjs`, `fark.py`
- [ ] Geçici yerel kullanıcı (tinker) + firma seçimi; 11 ekranı 3 temada (windows11, pano, klasik) 1440px tam sayfa çek → `once/`.
- [ ] Doğrulama: 33 PNG var, giriş sayfası değil.

### Task 2: Değişkenler + ekran dönüşümü
**Files:** Modify: `resources/css/filament/admin/temalar.css` (windows11 bloğu), 11 blade dosyası. Create: scratchpad `donustur.py`.
- [ ] `--mt-*` değerleri spec tablosundaki gibi windows11 bloğuna.
- [ ] `donustur.py`: eşleme tablosu, bağlam (color/background/border), `<script>`/SVG öznitelik/print atlanır; eşlenmeyen renkleri raporlar.
- [ ] `npm run build`, "sonra" görüntüleri; `fark.py` pano+klasik = 0 piksel fark.
- [ ] Commit.

### Task 3: `!important` temizliği (yalnız Windows 11)
**Files:** Modify: `temalar.css` 454–815, `tasarim.css` windows11 satırları.
- [ ] Her `!important` kaldır → build → windows11 görüntüsü Task 2 sonrasıyla aynıysa kalıcı; değilse geri koy.
- [ ] Pano+klasik yine 0 fark. Commit.

### Task 4: Denetim + test
- [ ] Kontrast hesabı (AA), `impeccable` gözüyle windows11 görüntüleri.
- [ ] `php artisan test` — bilinen eski hatalar dışında yeni hata yok.
- [ ] Kullanıcıya önce/sonra görüntüleri; canlı için onay iste.
