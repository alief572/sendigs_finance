# Penghapusan Piutang (to-be, PH-R-01..03)

Finance mengajukan penghapusan **seluruh sisa piutang** (`tr_invoicing.saldo_piutang`) dari satu atau beberapa invoice milik **1 company + 1 customer**, dibebankan ke 1 COA biaya. Approver menyetujui pengajuan atau mengembalikannya untuk direvisi. Saat disetujui, terbentuk jurnal **Dr COA biaya / Cr 1102-01-01 Piutang Usaha** yang masuk Jurnal All tab Invoicing, dan sisa piutang invoice menjadi 0.

Konsepnya diambil dari SISCAL (`specs/input/penghapusan piutang siscal/`), lalu disesuaikan dengan sendigs_finance sesuai keputusan user di [`../requests.md`](../requests.md) PH-R-01..03.

## Isi folder

| File | Isi |
|---|---|
| `index.html` | Mockup dengan tampilan sistem (CSS dari `../expense-report-pajak/index.html`). Halaman: Finance › Penghapusan Piutang (daftar, kartu status, filter, **Export Excel** Disetujui, aksi lewat **gear**), form pengajuan / revisi (stepper, pemilih invoice, preview jurnal), detail (timeline, riwayat), Approval › Approval Penghapusan Piutang, Penerimaan Piutang (contoh kunci invoice), Jurnal All / Report Jurnal All (tab Invoicing + filter Kategori Transaksi). Ganti peran di **Login sebagai**. Ringkasan dan keputusan ada di *Ringkasan perubahan* |
| `smoke-test.js` | Smoke test jsdom (64 cek). `node specs/docs/penghapusan-piutang/smoke-test.js` (set `JSDOM_PATH` bila jsdom tidak terpasang) |
| `test-case.md` | TC-01..18 (mockup dan sistem), TI-01..12 (khusus implementasi), regresi |
| `fr-nfr-penghapusan-piutang.md` | FR-01..15, NFR-01..09, usulan perubahan data, hal yang perlu dikonfirmasi |
| `erd-penghapusan-piutang.drawio` | ERD: tabel baru `tr_penghapusan_piutang` (+ `_detail`, `_file`, `_log`), dan relasinya ke `tr_invoicing`, `kons_tr_company`, `coa_master`, `tr_jurnal` |
| `flow-penghapusan-piutang.drawio` | Flow proses: Finance, Sistem, Approver, Accounting / Finance |
| `build_diagrams.py` | Generator kedua diagram (`py build_diagrams.py`). Memakai helper dari `../expense-report-pajak/build_diagrams.py` |

## Perbedaan dari SISCAL

| SISCAL | sendigs_finance |
|---|---|
| `account_receivables.saldo_akhir` | `tr_invoicing.saldo_piutang` |
| Akun piutang dari `receipt_invoice_mapping` / default `1030101` | `1102-01-01 Piutang Usaha` (sama dengan Invoicing / Penerimaan Piutang) |
| 1 customer | **1 company + 1 customer**; COA biaya dari COA company tersebut |
| Nomor `WO/yyyy/mm/nnnn`, jurnal `JUR-WO-…` | `NNNNN/WO/{bulan romawi}/{yy}`, jurnal `NNNNN-AJV-{romawi}-{yy}` |
| Jurnal langsung ke GL | `tr_jurnal` Pending → Jurnal All tab Invoicing (filter Kategori Transaksi) → Posting |
| Kunci di Penerimaan Uang | Kunci di Penerimaan Piutang, Alokasi Penerimaan, Bukti Potong PPh |
| — | Close invoice tetap manual di Follow Up Piutang |
| — | Export Excel pengajuan Disetujui sesuai filter; semua aksi lewat gear |

## Perlu dikonfirmasi (diisi user)

1. Daftar COA biaya yang boleh dipilih (di mockup masih contoh).
2. Aktor approver dan hak aksesnya.
3. Apakah user yang terakhir merevisi juga dilarang meng-approve?
4. Kunci customer di `tr_invoicing` (`nm_customer` atau id customer) — dicek saat implementasi.

Tanggal hari ini di mockup: 17-Dec-2026. Data invoice dan customer hanya contoh.
