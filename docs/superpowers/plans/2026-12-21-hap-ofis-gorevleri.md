# HAP Ofis Görevlerim Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** HAP sayfasına HAP Ofisi personelinin görev takip sekmesini eklemek.

**Architecture:** Görev tanımları ve hesaplama yeni `App\Support\HapOfisGorevleriServisi` içinde (saf dizi giriş/çıkış);
sayfa (`HapYonetimi`) yalnız birkaç Livewire metodu ve computed ekler; görünüm yeni partial `hap-sekme-ofis.blade.php`.

**Tech Stack:** Laravel 12, Filament v5, Livewire, PHPUnit (sqlite :memory:).

**Spec:** `docs/superpowers/specs/2026-12-21-hap-ofis-gorevleri-design.md`

## Global Constraints

- Word şablonuna ve `HapYonetimServisi::degistirmeListesi` / `wordUret` akışına dokunulmaz.
- Yalnız HAP dosyaları değişir; depodaki diğer oturumun değişikliklerine dokunulmaz, commit yalnız yol belirtilerek.
- Yeni testler gerçek `storage/app/private/hap` dosyasına YAZMAZ (`useStoragePath` ile geçici klasör).
- Metinler Türkçe; tarih biçimi `d.m.Y`, saat dilimi Europe/Istanbul.

## Review Focus

- Tatbikat tarihi serbest metin ("2027 takvimi belirlenecek") → duyuru görevi tarihsiz (sürekli) olmalı, hata vermemeli.
- Eski veride `ofis_gorevleri` / `bekleyen_ekip_degisiklikleri` anahtarı yok → boş kabul edilmeli.
- Boş ad ile ekip değişikliği bildirimi → kayıt eklenmemeli, uyarı verilmeli.
- Yapıldı işaretini geri alma → takvim satırı da "Bekliyor"a dönmeli.
- Plan yılı geçersizse (boş/metin) → içinde bulunulan yıl kullanılmalı.

---

### Task 1: Görev servisi

**Files:** Create `app/Support/HapOfisGorevleriServisi.php`; Test `tests/Feature/HapOfisGorevleriTest.php`

**Interfaces (Produces):**
- `liste(array $veri, ?Carbon $bugun = null): array` → `['gruplar' => ['gecikmis'|'bu_ay'|'yaklasan'|'surekli'|'tamamlanan' => list<gorev>], 'sayac' => [grup => int]]`;
  gorev: `kod, baslik, aciklama, madde, son_tarih (?string d.m.Y), kalan_gun (?int), yapildi (bool), yapildi_tarih, not, hesaplanan (bool), eylemler (list{etiket, tip: 'metod'|'sekme', hedef, ikon})`
- `isaretle(array $veri, string $kod, string $not = '', string $isleyen = 'HAP Ofisi'): array` (geçiş: yapıldı ⇄ bekliyor; takvim satırı senkron)
- `ekipDegisikligiEkle(array $veri, array{kisi, eski_gorev, yeni_gorev, neden} $kayit): array` (boş kisi → RuntimeException)
- `ekipDegisiklikleriniIsle(array $veri, string $isleyen): array{veri: array, sayi: int}`
- `yeniYilaSifirla(array $veri): array`

Görevler (PY = plan yılı): `tatbikat_tarih_bildirimi` PY-01-07 Md.16(1) takvim#0; `hap_teslim` PY-01-15 Md.10(4),15(1) takvim#1;
`egitim_form44` PY-01-15 Kılavuz 7.1; `inceleme_takip` PY-02-15 Md.11(6),15(1) takvim#2; `basili_dagitim` tarihsiz Kılavuz 6.4;
`tatbikat_duyuru_masabasi` / `tatbikat_duyuru_saha` = tatbikat tarihi − 5 gün (çözümlenemezse tarihsiz) Kılavuz 7.2;
`tatbikat_rapor` tarihsiz Md.16(3); `komisyon_tutanak` tarihsiz Md.10(5); `olay_sonrasi` tarihsiz Md.15(2);
`ofis_envanter` PY-06-30 Md.10(2) (mehse önerisi); `ekip_toplu_temmuz` PY-07-31 Md.15(1) takvim#5; `egitim_form45` PY-12-31;
`ekip_toplu_ocak` (PY+1)-01-31 Md.15(1); hesaplananlar: `acik_eksikler`, `teblig_bekleyen`, `ekip_bekleyen` (sayı 0 → tamamlanan, yoksa sürekli).

- [ ] Testler: gruplama (bugün 21.12.2026, PY 2027 → hap_teslim bu_ay kalan 25; ekip_toplu_temmuz yaklasan; bugün 20.01.2027 → hap_teslim gecikmis),
  işaretle + geri al (takvim#1 Tamamlandı/Bekliyor, not ve tarih), tatbikat tarihi "15.03.2027" → 10.03.2027 ve "belirlenecek" → surekli,
  ekip değişikliği ekle/boş ad/işle (Tablo 2'ye satır, bekleyen boş), anahtarsız eski veri, yeniYilaSifirla.
- [ ] Çalıştır → FAIL; servisi yaz → PASS.

### Task 2: Sayfa + sekme

**Files:** Modify `app/Filament/Pages/HapYonetimi.php`, `resources/views/filament/pages/hap-yonetimi.blade.php`, `app/Support/HapYonetimServisi.php` (yeniYilaDevret çağrısı);
Create `resources/views/filament/pages/partials/hap-sekme-ofis.blade.php`.

- `SEKMELER` başına `'ofis' => '0. Ofis Görevlerim'`; varsayılan `aktifSekme = 'ofis'`, Url except 'ofis'.
- Computed `ofisGorevleri()`; metodlar `ofisGorevIsaretle(string $kod)`, `ofisEkipDegisikligiBildir()`, `ofisEkipDegisikligiSil(int $i)`, `ofisEkipDegisiklikleriniIsle()`;
  özellikler `array $ofisNotlar`, `ofisDegisimKisi`, `ofisDegisimEski`, `ofisDegisimYeni`, `ofisDegisimNeden`, `bool $ofisDegisimIdari`.
- Eylem butonları yalnız servis sabitindeki metod adlarını çağırır (whitelist).
- [ ] Livewire testi (geçici storage): sayfa varsayılan sekmede açılır, grup başlıkları görünür; `ofisGorevIsaretle('hap_teslim')` sonrası kaydedilen JSON'da durum yapıldı;
  ekip değişikliği bildir → işle akışı. Mevcut HapYonetimiTest geçmeye devam eder.
