-- mehse canlı: "Görüş / Hata bildir" tablosu — 11.12.2026
-- Kod yüklenmeden ÖNCE phpMyAdmin'de çalıştırın. Tekrar çalıştırmak güvenlidir (IF NOT EXISTS / NOT EXISTS).

CREATE TABLE IF NOT EXISTS `geri_bildirimler` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `tur` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mesaj` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `sayfa_adresi` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tarayici` varchar(250) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ekran_goruntusu` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `durum` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'yeni',
  `yonetici_notu` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `geri_bildirimler_user_id_foreign` (`user_id`),
  KEY `geri_bildirimler_durum_created_at_index` (`durum`,`created_at`),
  CONSTRAINT `geri_bildirimler_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_11_120000_create_geri_bildirimler_table', COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_11_120000_create_geri_bildirimler_table');

SELECT 'geri_bildirimler tablosu hazir' AS sonuc, COUNT(*) AS kayit FROM `geri_bildirimler`;
