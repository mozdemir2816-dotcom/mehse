# HAP Word Tablo Takibi Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Word şablonundaki tabloları takip edip düzenlemek ve Word üretiminde yalnız değişen hücreleri yerine yazmak.

**Architecture:** `App\Support\HapWordTabloServisi` (tarama, okuma, uygulama, metin sayma; saf string/dizi); `wordUret` document.xml'de önce `uygula` çağırır,
`degistirmeListesi` metin değişikliklerini ekler; sayfa yeni sekme `word` + partial; Ofis Görevlerim'e hesaplanan görev.

**Tech Stack:** Laravel 12, Filament v5, Livewire, ZipArchive, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-21-hap-word-tablo-takibi-design.md`

## Global Constraints
- Şablon dosyası yazılmaz; yalnız geçici kopya üzerinde çalışılır. Değişmeyen XML bayt bayt aynı kalır.
- Testler küçük, test içinde üretilen .docx ile çalışır; gerçek storage'a yazmaz.
- Kilitli hücre: `<w:drawing`, `<w:pict`, `<w:object`, iç içe `<w:tbl`, `<w:fldSimple`, `<w:instrText`, `<w:sdt` içeren hücre.

## Review Focus
- Hücre metninde `&`, `<`, `"` → XML kaçışlı yazılmalı, belge açılmalı.
- Şablon değişti (yeni dosya yüklendi), tablo sırası kaydı → parmak iziyle bulunmalı; bulunamazsa uyarı, çökme yok.
- Birleştirilmiş hücreli satır (gridSpan) → satırdaki hücre sayısı farklı; düzenleme o satırın kendi hücre sayısıyla çalışmalı.
- Boş hücreye (run yok) metin yazma → paragraf biçimiyle yeni run oluşmalı.
- Takipte tablo yokken Word üretimi eskisi gibi çalışmalı (rapor 0).

### Task 1: HapWordTabloServisi
**Files:** Create `app/Support/HapWordTabloServisi.php`; Test `tests/Feature/HapWordTabloTest.php`
**Produces:**
- `tara(string $documentXml): array` → list{sira:int, parmak_izi:string, baslik:string, ilk_satir:string, satir:int, sutun:int, metin_ozet:string}
- `dizin(string $sablonYolu): array` (önbellekli: `tara` + `metin` dosyası) ; `sablonMetni(string $sablonYolu): string`
- `tabloOku(string $documentXml, int $sira): array{orijinal: list<list<string>>, kilitli: list<list<bool>>, parmak_izi: string}`
- `takibeAl(array $veri, string $sablonYolu, int $sira, string $ad, int $periyotAy, string $sorumlu): array` (veri döner)
- `uygula(string $documentXml, array $takipTablolari): array{xml: string, rapor: array{tablo:int, hucre:int, satir_eklenen:int, satir_silinen:int, uyarilar: list<string>}}`
- `metinSay(string $metin, string $aranan): int`
- [ ] Testler: tara (2 tablo + iç içe tablo sayılmaz, başlık önceki paragraf), tabloOku (kilitli resimli hücre), uygula hücre (rPr korunur, & kaçışlı, diğer tablo bayt aynı),
  satır sil/ekle (paraId ve vMerge temizlenir), sıra kaydı → parmak iziyle bulunur, bulunamaz → uyarı, boş hücreye yazma, metinSay.

### Task 2: Word üretimi + metin değişiklikleri + sayfa sekmesi + ofis görevi
**Files:** Modify `HapYonetimServisi.php` (wordUret, degistirmeListesi), `HapYonetimi.php`, `hap-yonetimi.blade.php`, `HapOfisGorevleriServisi.php`; Create `partials/hap-sekme-word.blade.php`.
- `SEKMELER['word'] = '15. Word Tablo Takibi'`; metodlar: `wordSablonuTara`, `wordTabloTakibeAl(int $sira)`, `wordTabloDuzenle(string $id)`, `wordTabloKaydet`, `wordSatirEkle`, `wordSatirSilToggle(int $r)`, `wordTabloOrijinaleDon`, `wordTabloTakiptenCikar(string $id)`, `wordMetinSay`, `wordMetinEkle`, `wordMetinSil(int $i)`, `wordMetinAktifToggle(int $i)`.
- wordUret dönüşüne `tablo_rapor` eklenir; indirme bildirimleri rapor gösterir.
- Ofis: hesaplanan görev `word_tablolari` (periyodu dolan/hiç güncellenmemiş takip tablosu sayısı).
- [ ] Testler: fixture şablonla wordUret → çıktıda yeni hücre metni, şablon dosyası değişmedi; metin değişikliği uygulanır; Livewire sekme render + takibe al + kaydet (geçici storage).
