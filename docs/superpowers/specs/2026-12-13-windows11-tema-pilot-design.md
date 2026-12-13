# Windows 11 teması — renk/stil toparlama pilotu (13.12.2026)

## Amaç ve neden
Ekranlara gömülü sabit renkler (Klasik temanın lacivert/mavi tonları) Windows 11 temasının kendi
renk tanımlarını (temalar.css, `html[data-mehse-tema="windows11"]`) atlıyor; bu yüzden Windows 11'de bazı
kutu, başlık ve rozetler yabancı renkte görünüyor. Kullanıcı en çok Windows 11 temasını kullanıyor.
Amaç: Windows 11'de ana ekranların tutarlı görünmesi ve ileride diğer temalara aynı yöntemi kolayca
uygulayabilmek. Pilot beğenilirse yöntem diğer ekran/temalara yayılır veya diğer temalar kaldırılır
(kullanıcı kararı, sonra).

## Hedefler
- İlk tur ekranları: Ana sayfa widget'ları (hoş geldin, başlangıç listesi, bu ay ziyaretler, görev durumu),
  Yıllık Planlar, Hızlı Saha Bulgusu, Saha Denetimi, DÖF Oluştur, Risk Sihirbazı, Eğitim Katılım,
  Firma ana sayfası.
- Bu ekranlardaki gömülü renkler anlamlı renk değişkenlerine bağlanır; değerler yalnız Windows 11'de tanımlanır.
- Windows 11 tema bloğundaki gereksiz `!important` kuralları (75 adet) azaltılır.

## Hedef dışı
- Diğer 6 temanın görünümü değişmez (kullanıcı: "diğerlerine elleme").
- PDF/Excel/Word çıktıları, yazdırma görünümü, JavaScript ile çizilen renkler (fotoğraf çemberi, kroki,
  grafik), kullanıcının seçtiği renkler: dokunulmaz.
- Üç dev sayfanın bölünmesi (ayrı iş), koyu mod, işyeri/portal panelleri.

## Başarısızlık sayılacaklar (anti-hedef)
- Başka bir temada tek piksel fark.
- Risk seviyesi / durum renklerinin anlam değiştirmesi (kırmızı = tehlike, sarı = uyarı, yeşil = tamam kalmalı;
  yalnız ton Fluent tonuna döner).
- Windows 11'de yazı/zemin kontrastının düşmesi (WCAG AA: normal metin 4.5:1).

## Yaklaşımlar
- **A) Ekranlardaki renkleri "tema değişkeni, yoksa eski renk" yapmak** — kalıcı, diğer temaları değiştirmez; çok dosyaya dokunur.
- **B) Yalnız Windows 11 dosyasına ek ezme kuralları** — hızlı ama kural yığınını büyütür (bugünkü karmaşanın sebebi). Önerilmedi.
- **C) A yöntemi, önce ana ekranlarla** — **seçildi** (kullanıcı 13.12): kalıcı yöntem, küçük parçayla görüp karar verme imkânı.

## Yöntem
1. Yeni değişken ailesi `--mt-*` (mehse tema). **Genel `:root`'ta TANIMLANMAZ**, yalnız
   `html[data-mehse-tema="windows11"]` içinde tanımlanır. Mevcut `--primary`, `--text-heading` vb.
   kullanılmaz çünkü onlar her temada tanımlı (kullanılırsa diğer temalar da değişir).
2. Ekranlarda `style="color:#475569"` → `style="color:var(--mt-metin, #475569)"`. Eski renk yedek değer olarak
   kalır; Windows 11 dışında değişken tanımsız olduğu için tarayıcı birebir eski rengi kullanır.
   Aynı dönüşüm blade içindeki `<style>` bloklarına da uygulanır; `<script>` içleri ve PDF görünümleri hariç.
3. Renk grupları (68 farklı renk → ~20 değişken):
   | Değişken | Karşıladığı eski renkler (örnek) | Windows 11 değeri |
   |---|---|---|
   | `--mt-metin-koyu` | #0F172A #1E293B #334155 | #1A1A1A |
   | `--mt-metin` | #475569 | #3B3B3B |
   | `--mt-metin-soluk` | #64748B #94A3B8 | #5D5D5D / #8A8A8A |
   | `--mt-kenar` | #E2E8F0 #CBD5E1 | rgb(0 0 0 / .0803) |
   | `--mt-yuzey`, `--mt-yuzey-2` | #FFFFFF #F8FAFC | #FFFFFF / #F9F9F9 |
   | `--mt-vurgu`, `--mt-vurgu-koyu`, `--mt-vurgu-zemin` | #2563EB #1D4ED8 #0369A1 / #1E3A8A / #EFF6FF #EEF2FF | #005FB8 / #003E92 / #EBF3FB |
   | `--mt-basari`, `-zemin`, `-kenar` | #15803D #16A34A #166534 #047857 #10B981 / #DCFCE7 / #86EFAC | #0F7B0F / #DFF6DD / #C3EBC0 |
   | `--mt-uyari`, `-zemin`, `-kenar` | #B45309 #D97706 #92400E #F59E0B #EA580C / #FEF3C7 #FFFBEB #FFF7ED / #FDBA74 | #9D5D00 / #FFF4CE / #F9E2A6 |
   | `--mt-tehlike`, `-zemin`, `-kenar` | #DC2626 #B91C1C #991B1B #EF4444 #E11D48 / #FEE2E2 / #FECACA #FCA5A5 | #C42B1C / #FDE7E9 / #F4BFBF |
   | `--mt-mor`, `--mt-turkuaz` | #6D28D9 / #0F766E | #8764B8 / #00747A |
   Koyu/açık ayrımı korunur: eski renk koyu ton ise koyu değişkene, açık zemin ise zemin değişkenine eşlenir.
   Tabloda olmayan tekil renkler en yakın gruba eşlenir; anlamı belirsizse olduğu gibi bırakılır ve listelenir.
4. `!important` temizliği yalnız Windows 11 bloğunda (temalar.css ~454–815 ve tasarim.css'teki windows11
   satırları): her biri kaldırılır, ekran görüntüsünde fark çıkarsa geri konur.

## Doğrulama
- Yerelde (XAMPP) Playwright ile 11 ekranın ekran görüntüsü: **önce/sonra**, Windows 11 + Modern Kurumsal (pano) + Klasik.
- Pano ve Klasik görüntüleri piksel karşılaştırmasıyla birebir aynı olmalı (fark = hata, geri al).
- Windows 11 farkları gözle incelenir; kontrast oranları seçilen değerler için hesaplanır.
- Tam test paketi çalışır (bilinen eski hatalar dışında yeni hata olmamalı).
- Canlıya yükleme kullanıcı onayıyla (deploy.mjs); veritabanı değişikliği yok. Sonra kullanıcı canlıda bakar.

## Uygulayıcıya bırakılanlar
- Değişken adlarının son hali, tekil renklerin hangi gruba girdiği, `npm run build` ve commit bölünmesi.
- Windows 11 değerleri Fluent paletinden seçildi; kontrast hesabında AA'yı tutmayan çıkarsa koyulaştırılır.

## Uygulama sırasında çıkanlar (13.12.2026)
- **Bulgu:** tema-pano.css'teki `html[data-mehse-tema],` seçicisi (dadb54f6, 07.12) pano değişkenlerini TÜM temalara
  uyguluyordu; dosya temalar.css'ten sonra yüklendiği için Windows 11'in ana mavi/zemin/yazı değişkenleri eziliyordu.
  Yalnız Windows 11 hariç tutuldu: `html[data-mehse-tema]:not(:where([data-mehse-tema="windows11"]))`
  (`:where` ile seçicilik aynı kalır). Diğer temalar için davranış değişmedi.
- Windows 11'e Filament success/danger/warning ölçekleri (Fluent tonları) eklendi; parlak yeşil düğmeler Windows yeşiline döndü.
- `!important`: 69 adayın 67'si gerekli çıktı (Filament çekirdeği ve theme.css de `!important` kullanıyor);
  yalnız 2'si kaldırıldı. Kalanı azaltmak theme.css'in yeniden düzenlenmesini gerektirir (ayrı iş).
- Doğrulama: pano + klasik, 8 ekran, her öğenin hesaplanmış stili eski kodla aynı (yalnız 3 öğede içerik ölçümüne bağlı
  kesirli piksel konum oynaması). Windows 11 `!important` temizliği sonrası hesaplanmış stiller birebir aynı.
- Kontrast: `--mt-metin-silik` #767676'ya koyulaştırıldı (AA). Değişen ekranlara ait 66 test dosyası / 652 test geçti;
  tam paket bellek yetersizliğinden yarıda kesildi.
- Sonraki tur: sağ alt mevzuat düğmesi, portföy şeridi kırmızısı, kalan ekranlar.
