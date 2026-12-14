 ALTER TABLE firmalar ADD COLUMN arsiv_klasoru VARCHAR(100) NULL AFTER kisa_ad;
 INSERT INTO migrations (migration, batch) SELECT '2026_12_14_100000_add_arsiv_klasoru_to_firmalar_table', MAX(batch) + 1 FROM migrations;
 SHOW COLUMNS FROM firmalar LIKE 'arsiv_klasoru';
