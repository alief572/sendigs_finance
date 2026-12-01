-- Membatalkan 003. DROP hanya bila tabel kosong; baris request_payment bertipe pengembalian_pph tidak dihapus di sini.
SET @n = (SELECT COUNT(*) FROM `tr_pph_pengembalian`);
SET @s = IF(@n = 0, 'DROP TABLE `tr_pph_pengembalian`', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
