# Büyük sayfaları bölme (M1) — kısa tasarım

**Tarih:** 13.12.2026 · **Onay:** kullanıcı ("tamam öyle yap, Yıllık Planlar'dan başla")

## Amaç ve neden
07.12 denetiminde ertelenen M1: en büyük üç sayfanın kodu (Yıllık Planlar ~2.270 satır + görünüm 1.330,
Risk Sihirbazı ~2.000 + 1.460, Eğitim Katılım ~1.720) tek dosyada. Amaç ileride değişikliği kolaylaştırmak
ve bir yeri düzeltirken başka yeri bozma ihtimalini azaltmak.

## Hedefler / hedef olmayanlar
- Hedef: her sayfanın kodu konusuna göre ayrı dosyalara (Concerns trait'leri, Blade parçaları) ayrılır.
- Hedef değil: ekran, düğme, çıktı, yetki, rota, davranış değişikliği. Kod satırları taşınır, yeniden yazılmaz.
- Anti-hedef: kullanıcının fark edeceği herhangi bir değişiklik; testlerde düzeltme gerektiren bir sonuç.

## Yaklaşımlar
1. **Seçilen — trait + Blade parçası:** projede zaten kullanılan yol (`Concerns\YillikPlanDegerlendirmeVeAi`,
   `RiskSihirbaziIceAktarim`, `EgitimKatilimCiktiVeKatilimci`). Livewire özellikleri ana sınıfta kalır,
   yöntemler konu trait'lerine taşınır; görünümdeki sekme blokları `@include` parçalarına ayrılır.
2. Livewire alt bileşenleri: gerçek ayrışma sağlar ama durum paylaşımı, olaylar ve testler değişir — davranış
   değişikliği riski yüksek; reddedildi.
3. Servis sınıflarına iş mantığı çıkarma: daha temiz ama kodu yeniden yazmak demek; M1 kapsamını aşar.

## Kısıtlar
- Her sayfa ayrı commit ve ayrı canlıya alma (sıra: Yıllık Planlar, Risk Sihirbazı, Eğitim Katılım).
- Doğrulama: sayfanın tüm testleri + `view:cache` + Windows 11 / Pano / Klasik ekran görüntüsü öncesi-sonrası.
- Canlıya alma ve push yalnız kullanıcı onayıyla.

## Yapımcıya kalanlar
Trait sınırları yöntem kümelerine göre (her trait tek konu); özellik bildirimleri ana sınıfta kalır.
