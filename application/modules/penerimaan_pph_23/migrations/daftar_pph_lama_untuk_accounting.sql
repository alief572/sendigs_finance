-- Hanya SELECT. Penerimaan LAMA "potong PPh" yang belum dicatat di menu Penerimaan PPH 23.
-- Menu Bukti Potong PPh tidak membuat jurnal, jadi piutang PPh baris ini tidak tertutup otomatis:
-- accounting perlu memeriksa dan menyesuaikannya. Penerimaan versi baru (consulting_version 3) tidak termasuk
-- karena PPh-nya sudah dijurnal saat penerimaan.
SELECT h.no_surat AS no_penerimaan, DATE(h.created_date) AS tanggal_penerimaan, i.no_invoice,
       COALESCE(NULLIF(d.nm_customer, ''), i.nm_customer) AS customer, d.pph23 AS pph_di_penerimaan, i.pph_jurnal AS pph_di_invoice
FROM tr_penerimaan_piutang_detail d
JOIN tr_penerimaan_piutang h ON h.no_surat = d.id_header
JOIN tr_invoicing i ON i.id = d.id_inv
WHERE h.pph23_dipotong = 'Y'
  AND COALESCE(d.consulting_version, 0) <> 3
  AND COALESCE(d.sts_pph_23, 0) <> 1
  AND NOT EXISTS (SELECT 1 FROM tr_penerimaan_pph_23 p WHERE p.id_detail_penerimaan = d.id)
ORDER BY h.created_date, h.no_surat;
