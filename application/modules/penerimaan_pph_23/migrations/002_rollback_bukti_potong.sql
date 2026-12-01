-- Membatalkan 001. DROP hanya bila kedua tabel kosong; bila sudah berisi, backup dulu dan hapus manual.
UPDATE `menus` SET `title` = 'Penerimaan PPH 23' WHERE `link` = 'penerimaan_pph_23';
SET @n = (SELECT COUNT(*) FROM `tr_pph_bukti_potong`) + (SELECT COUNT(*) FROM `tr_pph_tindak`);
SET @s = IF(@n = 0, 'DROP TABLE `tr_pph_bukti_potong`, `tr_pph_tindak`', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
