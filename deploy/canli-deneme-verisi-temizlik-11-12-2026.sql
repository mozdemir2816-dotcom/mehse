-- 11.12.2026 site denetimi 22.11 madde 12: deneme verilerinin temizliği (kullanıcı kararı).
-- Kayıtlar numarayla değil içerikle bulunur; başka kayda dokunmaz. phpMyAdmin > mehse veritabanı > SQL.

-- 1) Önce kontrol: silinecek / boşaltılacak satırlar (her biri en çok 1 satır olmalı)
SELECT id, bulgu_no, durum, LEFT(uygunsuzluk, 40) AS uygunsuzluk FROM saha_bulgulari
 WHERE uygunsuzluk LIKE 'hgjgjghjjhghjghjgjgjgjg%' AND tehlike = 'hgjghjg';
SELECT id, fatura_unvan, fatura_adresi FROM users WHERE fatura_unvan = 'sdsdsdsd';

-- 2) Deneme saha bulgusu (açık durumda, fotoğrafsız)
DELETE FROM saha_bulgulari
 WHERE uygunsuzluk LIKE 'hgjgjghjjhghjghjgjgjgjg%' AND tehlike = 'hgjghjg' AND durum <> 'kapandi';

-- 3) Deneme fatura bilgileri (kullanıcı Fatura & Profil'den yeniden girer)
UPDATE users SET fatura_tipi = NULL, fatura_unvan = NULL, vergi_dairesi = NULL, vergi_no = NULL,
                 fatura_adresi = NULL, fatura_il = NULL, fatura_ilce = NULL
 WHERE fatura_unvan = 'sdsdsdsd';
