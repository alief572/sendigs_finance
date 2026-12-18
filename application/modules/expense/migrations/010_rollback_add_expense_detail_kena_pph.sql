-- Menghapus flag Kena PPh dan alokasi PPh per item. Backup dulu bila sudah dipakai.
ALTER TABLE tr_expense_detail
  DROP COLUMN kena_pph,
  DROP COLUMN nilai_pph;
