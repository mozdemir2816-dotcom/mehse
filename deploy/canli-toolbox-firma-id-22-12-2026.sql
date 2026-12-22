-- 22.12.2026 — ToolBox konuşmalarına işyeri bağlantısı (Yıllık Çalışma Planı satır 8 "G" otomasyonu).
-- Göç: database/migrations/2026_12_22_143000_add_firma_id_to_toolbox_konusmalari_table.php
-- phpMyAdmin'de bir kez çalıştırın. Sütun zaten varsa ikinci satır hata verir; o durumda yok sayın.

ALTER TABLE `toolbox_konusmalari`
    ADD COLUMN `firma_id` BIGINT UNSIGNED NULL AFTER `user_id`,
    ADD INDEX `toolbox_konusmalari_firma_id_index` (`firma_id`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_22_143000_add_firma_id_to_toolbox_konusmalari_table', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`;
