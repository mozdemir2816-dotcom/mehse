# HAP Ofis Görevlerim — Kısa Tasarım (21.12.2026)

**Amaç:** HAP Ofisi personelinin (Bursa Şehir Hastanesi, Sağlık Memuru) Yönetmelik (RG 31072) ve Kılavuz v2'den doğan
işlerini tek ekranda görmesi (gecikmiş / bu ay / yaklaşan / sürekli / tamamlanan) ve işi oradan tek tuşla yapması.
Kullanıcı tasarımı 21.12.2026'da "evet böyle uygula" diye onayladı.

**Hedefler:** HAP sayfasında ilk sekme "0. Ofis Görevlerim"; her görevde son tarih, dayanak madde, durum, yapıldı tarihi,
not ve ilgili butonlar (mevcut PDF/sekme işlevlerine bağlanır); "Personel değişikliği bildir" Md. 15/1 ayrımıyla;
yeni yıla devirde görevler sıfırlanır (eski yıl arşiv JSON'unda kalır).

**Hedef dışı:** Word şablonu değişmez (kullanıcı kararı). Çok hastaneli yapı yok (HAP yalnız Bursa'ya özel).
Görev tanımı Word planında yazılı değil; görevler mevzuattan çıkarıldı. Ofis envanteri sayımı "6 ayda bir" mehse önerisidir, mevzuat değil.

**Yaklaşımlar:** (A) Yeni sekme + görev servisi, mevcut araçlara buton (SEÇİLDİ: araçlar zaten var, eksik olan takvim ve tek ekran);
(B) mevcut 6 satırlık mevzuat takvimini genişletmek (tarih/not yok, olay işlerini taşımaz);
(C) ayrı sayfa (veri ve araçlar HAP sayfasında, iki yerde gezinme).

**Kurallar:**
- Gruplar: tarihli ve yapılmamış → kalan < 0 gecikmiş, 0–30 bu ay, > 30 yaklaşan; tarihsiz ve yapılmamış → sürekli; yapılanlar tamamlanan.
- Hesaplanan görevler (açık eksikler, tebliğ bekleyen OYE, bekleyen ekip değişikliği) veriden durum alır, elle işaretlenmez.
- 15 Ocak, Ocak 1. hafta, 15 Şubat ve Temmuz görevleri işaretlenince mevzuat takvimindeki karşılık satırı da "Tamamlandı" olur.
- Personel değişikliği: idari (OYE/şema) → mevcut OYE Yönetici Değişikliği Sihirbazı'na yönlendirir (anında işlenir);
  ekip içi → bekleyen listeye; "Toplu işle" Tablo 2 değişiklik çizelgesine yazar.
- Durum renkle birlikte yazı ve simgeyle gösterilir; buton ≥ 44 px, yazı ≥ 12 px; mevcut hap-* / acil-pill stilleri.
- Veri aynı JSON'da: `ofis_gorevleri` (kod → durum/tarih/not/isleyen), `bekleyen_ekip_degisiklikleri`.
