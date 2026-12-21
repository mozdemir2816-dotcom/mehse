# HAP Word Tablo Takibi — Tasarım (21.12.2026)

**Amaç:** 1.443 sayfalık HAP Word planında güncellenmesi gereken tabloları (72 saat, ekipman, biyomedikal, KKD, telsiz …)
mehse'de takip edip düzenlemek; Word üretirken yalnız değişen hücreleri şablonu bozmadan yerine yazmak; tablo dışındaki
değişen metinleri kontrollü "eski → yeni" listesiyle güncellemek. Kullanıcı 21.12.2026'da "tamam öyle devam edelim" dedi.

**Neden:** Bugün Word çıktısı yalnız koda sabit ~40 bul-değiştir kalıbı yapıyor; tablolar hücre hücre güncellenemiyor,
sayı kalıpları belgede başka yerleri de değiştirebiliyor. Kullanıcı (HAP Ofisi personeli) her değişikliği 1.443 sayfada aramak zorunda.

**Hedefler:** şablon tarama (829 tablo; başlık, ilk satır, boyut, arama, önerilenler); takibe alma (ad, periyot 3/6/12 ay, sorumlu);
hücre düzenleme + satır ekleme/silme; değişen hücre işareti; periyodu dolan tablo Ofis Görevlerim'e düşer; Word üretiminde
"x tabloda y hücre" raporu ve bulunamayan tablo uyarısı; metin değişikliği listesi (belgede kaç yerde geçtiği gösterilir).

**Hedef dışı / anti-hedef:** Word şablon dosyası değişmez, yer tutucu eklenmez. Değişmeyen hücreye ve tablo dışına dokunulmaz.
Resim, iç içe tablo, alan kodu (sayfa no vb.) veya içerik denetimi olan hücre düzenlenemez (kilitli) — resim kaybı anti-hedeftir.
Çok hastaneli yapı yok.

**Kısıtlar:** document.xml ~139 MB → strpos ile akış taraması (regex ile bütün belge yok), tarama sonucu önbellek JSON'da
(şablon adı + boyut + değiştirilme zamanı anahtarlı). memory_limit 1024M zaten wordUret'te.

**Yaklaşımlar:** (A) Tabloyu sırası + parmak iziyle tanıyıp yalnız değişen hücre metnini yazmak — SEÇİLDİ (şablon bozulmaz);
(B) şablona yer tutucu/içerik denetimi eklemek — kullanıcı şablona dokunulmasını istemiyor; (C) mevcut bul-değiştiri genişletmek — hücre konumu yok, yanlış yer riski.

**Kurallar (benim kararlarım, kullanıcıya bildirildi):**
- Tablo kimliği: üst düzey tablo sırası + parmak izi (ilk iki satırın metni, md5). Sıra tutmazsa parmak iziyle aranır; o da yoksa tablo atlanır ve raporda uyarı.
- Değişen hücre: ilk paragrafın paragraf ve ilk çalıştırma (run) biçimi korunur, metin oraya yazılır; hücredeki diğer paragraflar/çalıştırmalar kaldırılır (hücre içi karışık kalın/italik tek biçime iner). Satır sonu → `<w:br/>`.
- Satır silme: `<w:tr>` çıkarılır. Satır ekleme: tablonun son satırı kopyalanır; kopyada w14:paraId/textId ve dikey birleştirme (vMerge) temizlenir; tablonun sonuna eklenir.
- Tablo güncellemesi bul-değiştirden ÖNCE uygulanır.
- "Önerilen tablolar": tarama sonucunda 72 saat / ekipman / jeneratör / malzeme / cihaz / telsiz / stok anahtar kelimeleri — tek tuşla takibe alınır (veriye kendiliğinden yazılmaz).
- Veri (uygulamada değişti): master JSON yerine ayrı `storage/app/private/hap/word_takip.json` — 195 satırlık tablolar Livewire durumunu ve her kayıtta yazılan master dosyayı şişirmesin. Anahtarlar: `tablolar` (id → ad, sira, parmak_izi, baslik, sablon, periyot_ay, sorumlu, alinma_tarihi, son_guncelleme, orijinal[[metin]], kilitli[[bool]], satirlar[{durum: orijinal|silindi|yeni, kaynak, hucreler[]}]) ve `metin_degisiklikleri` [{eski, yeni, adet, aktif, tarih, isleyen}]. Önbellek: `hap/onbellek/tablo_dizini_<md5>.json` + `sablon_metni_<md5>.txt`.
- Gerçek şablonda ölçüm (21.12.2026): 577 üst düzey tablo (829 sayısı iç içe tabloları da sayıyordu), tarama 1,2 sn, ~260 MB bellek; düzenlenen tablo dışı bayt bayt aynı, XML hatasız.
