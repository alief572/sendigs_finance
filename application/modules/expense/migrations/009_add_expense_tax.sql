-- PPN & PPh pada Expense (ER-R-01..10). tr_expense.jumlah tetap DPP.
ALTER TABLE tr_expense
  ADD COLUMN nilai_ppn DECIMAL(15,2) NOT NULL DEFAULT 0,
  ADD COLUMN nilai_pph DECIMAL(15,2) NOT NULL DEFAULT 0,
  ADD COLUMN pph_jenis ENUM('21','23') NOT NULL DEFAULT '23',
  ADD COLUMN pph_mode ENUM('potong','tanggung') NOT NULL DEFAULT 'potong';
