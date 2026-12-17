-- Menghapus nilai PPN/PPh yang sudah tersimpan. Backup dulu bila sudah dipakai.
ALTER TABLE tr_expense
  DROP COLUMN nilai_ppn,
  DROP COLUMN nilai_pph,
  DROP COLUMN pph_jenis,
  DROP COLUMN pph_mode;
