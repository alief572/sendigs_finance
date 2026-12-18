-- Kena PPh per item Expense (ER-R-11). Biaya item = expense + nilai_pph; item lama dianggap tidak kena PPh.
-- tr_expense.pph_mode (migration 009) tidak dipakai lagi dan sengaja tidak dihapus.
ALTER TABLE tr_expense_detail
  ADD COLUMN kena_pph TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN nilai_pph DECIMAL(15,2) NOT NULL DEFAULT 0;
