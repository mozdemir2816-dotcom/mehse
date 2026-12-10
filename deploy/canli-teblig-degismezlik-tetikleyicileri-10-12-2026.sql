-- [O4 · 10.12.2026] Tebliğ ispat kayıtlarına veritabanı düzeyinde değişmezlik (MySQL tetikleyicileri).
-- phpMyAdmin > mehse veritabanı > SQL sekmesine TAMAMINI yapıştırıp "Git" deyin.
-- Önce kontrol: tebligler ve teblig_loglari tabloları canlıda var olmalı (yoksa bu dosyayı ÇALIŞTIRMAYIN).
-- "TRIGGER command denied" / "SUPER privilege" hatası çıkarsa çalıştırmayı bırakıp haber verin.
-- Geri almak için: DROP TRIGGER IF EXISTS trg_teblig_loglari_guncelleme; (diğer 3 ad için de aynısı)

DROP TRIGGER IF EXISTS trg_teblig_loglari_guncelleme;
DROP TRIGGER IF EXISTS trg_teblig_loglari_silme;
DROP TRIGGER IF EXISTS trg_tebligler_guncelleme;
DROP TRIGGER IF EXISTS trg_tebligler_silme;

DELIMITER $$

CREATE TRIGGER trg_teblig_loglari_guncelleme BEFORE UPDATE ON teblig_loglari FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'teblig_loglari kayitlari degistirilemez (append-only ispat gunlugu).';
END$$

CREATE TRIGGER trg_teblig_loglari_silme BEFORE DELETE ON teblig_loglari FOR EACH ROW
BEGIN
    IF COALESCE(@mehse_kalici_silme, 0) <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'teblig_loglari kayitlari silinemez (append-only ispat gunlugu).';
    END IF;
END$$

CREATE TRIGGER trg_tebligler_guncelleme BEFORE UPDATE ON tebligler FOR EACH ROW
BEGIN
    IF OLD.status <> 'DRAFT' AND (
        NOT (NEW.teblig_no <=> OLD.teblig_no)
        OR NOT (NEW.company_id <=> OLD.company_id)
        OR NOT (NEW.sender_user_id <=> OLD.sender_user_id)
        OR NOT (NEW.category <=> OLD.category)
        OR NOT (NEW.title <=> OLD.title)
        OR NOT (NEW.content <=> OLD.content)
        OR NOT (NEW.content_hash <=> OLD.content_hash)
        OR NOT (NEW.due_date <=> OLD.due_date)
        OR NOT (NEW.sent_at <=> OLD.sent_at)
        OR NOT (NEW.parent_teblig_id <=> OLD.parent_teblig_id)
        OR NOT (NEW.source_dof_id <=> OLD.source_dof_id)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Gonderilmis tebligin icerigi degistirilemez; Iptal / Duzeltme Tebligi yayinlayin.';
    END IF;
END$$

CREATE TRIGGER trg_tebligler_silme BEFORE DELETE ON tebligler FOR EACH ROW
BEGIN
    IF OLD.status <> 'DRAFT' AND COALESCE(@mehse_kalici_silme, 0) <> 1 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Gonderilmis teblig silinemez; hukuki ispat kaydi korunmalidir.';
    END IF;
END$$

DELIMITER ;

-- Doğrulama: 4 satır görmelisiniz.
SHOW TRIGGERS WHERE `Trigger` LIKE 'trg_teblig%';
