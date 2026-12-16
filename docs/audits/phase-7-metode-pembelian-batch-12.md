# Fase 7 batch 12 — metode_pembelian (6 endpoint: hapus PO dan TOP PO)

Tanggal: 16 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 116/138 endpoint (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 50/72).

**Perubahan rencana:** batch 12 semula 10 endpoint. Empat endpoint penerimaan invoice (`invoice_receive`, `receive_invoice_save`, `invoice_receive_top`, `receive_invoice_top_save`) berisi dua penulis ±180 baris yang memposting jurnal dan mengubah `warehouse_adjustment`, sehingga dipindah ke batch 13 sendiri. Sisa fase kini batch 13-15 (22 endpoint): 13 = penerimaan invoice (4), 14 = request payment/close PO/non-PO (10), 15 = approval PO/repeat PO (8, penutup fase).

| Endpoint | Jenis | Izin |
| --- | --- | --- |
| delete_sebagian_po | tulis (item dicentang kembali sebagai PR + RFQ baru) | `Metode_Pembelian.Delete` (baru) |
| delete_sebagian_po_new | tulis (satu item kembali sebagai PR baru) | `Metode_Pembelian.Delete` (baru) |
| delete_sebagian_po_new_repeat | tulis (item PO repeat ditandai deleted) | `Metode_Pembelian.Delete` (baru) |
| delete_semua_po | tulis (PO jadi DELETED, semua item kembali sebagai PR) | `Metode_Pembelian.Delete` (baru) |
| save_po_top | tulis (ganti TOP PO) | `Metode_Pembelian.Manage` (baru) |
| po_top | halaman/modal baca | `Metode_Pembelian.View` (baru) |

Tidak ada nama izin baru, jadi tidak ada migrasi. Pemanggil: `purchase_order.php`, `repeat_po.php`, `edit_po_qty.php`, `form_top.php`.

## Perubahan dan keputusan

- Tiga penghapus di model yang hampir identik (±150 baris masing-masing) disatukan menjadi satu helper privat `_delete_po_items($mode)` (`rfq` = sebagian dengan PR + RFQ baru, `pr` = satu item, `all` = seluruh PO). Isi baris PR/RFQ/header yang dibuat sama dengan kode lama per mode; hanya duplikasi dan komentar kode mati yang hilang. Ketiganya tetap method publik dengan nama lama.
- **PO harus ada dan WAITING IN yang belum disetujui (status1 N dan status2 N)** untuk keempat penghapus, sama dengan kondisi tombol Delete/Edit PO di daftar. Dulu PO yang sudah disetujui, selesai, atau sudah DELETED tetap bisa dihapus lewat permintaan langsung (PR baru ikut terbentuk berulang).
- **Id harus milik PO itu dan masih hidup.** Hapus sebagian/satu item menolak (`invalid_input`) bila ada id yang bukan item hidup PO tersebut; sebelumnya id lain disaring diam-diam sehingga permintaan kosong tetap membuat header RFQ/PR kosong. Versi repeat menolak item yang tidak ada dengan `not_found`.
- **Transaksi terperiksa:** tiap penulisan (header, item, PR detail/header, RFQ detail/header) dicek, `trans_status` dan `trans_commit()` dicek, rollback bila gagal. History dan tracking hanya sesudah commit. Pesan JSON lama dipertahankan (`status` 0/1; versi repeat tetap membawa `no_po`).
- **`save_po_top`:** `no_po` berpola kode; baris TOP harus bernilai angka (koma dihapus), teks maks. 500 karakter; PO harus ada dan bukan DELETED. Tetap hanya menghapus baris TOP yang belum ditagih (`proses_inv = 0` dan `invoice_total = 0`) lalu menyisipkan baris baru, dan mengarsipkan seluruh TOP lama ke `hist_billing_top` (perilaku lama). Tiga penulisan dalam satu transaksi dengan cek tiap langkah.
- **`po_top`:** nomor PO divalidasi dan PO harus ada (dulu `$result[0]` fatal bila tidak ada); semua kueri memakai bind. Parameter `$id_po` dibuat opsional (tidak dipakai; CodeIgniter tetap mengisinya dari URL).
- **Keputusan izin yang saya ambil (terbuka untuk ditinjau):** penghapusan = Delete; simpan TOP = Manage.
- Nomor PR/PR group/RFQ tetap dibuat dengan `MAX` tanpa lock (perilaku lama; risiko nomor ganda saat dua penghapusan bersamaan).

## Pengujian

PHP 8.5.12 XAMPP **dan PHP 7.4.33** (`mbstring` dimuat eksplisit). Tanpa browser dan DB bisnis.

- `metode_pembelian/tests/Batch12_audit_test.php`: **RED** (0 event pada kode lama), **GREEN 155 skenario**. Bagian 1a: lima wrapper model (sukses, izin, ditolak, kegagalan, `Error`, writer audit gagal, alasan penolakan, 400/404). Bagian 1b: `delete_sebagian_po_new_repeat` dengan DB fixture (urutan transaksi, izin Delete, tujuh input tidak valid, PO tidak ada, empat status terkunci, begin/status/commit gagal dengan rollback, item bukan milik PO). Bagian 2: model asli untuk tiga penghapus (urutan transaksi, isi baris PR/RFQ, nomor PR/RFQ, tracking setelah commit, input tidak valid, PO tidak ada, empat status terkunci, kegagalan tiap penulisan dengan rollback, id bukan milik PO, PO tanpa item), `po_top` dan `save_po_top` (bind, baris TOP belum ditagih, arsip, input tidak valid, PO DELETED, kegagalan).
- Regresi PASS: `metode_pembelian` Batch7-11, `ros` Batch6/7, `purchase_request` Batch1-6; semua juga PASS di PHP 7.4.33. `php -l` (8.5 dan 7.4) bersih. Fondasi recorder tidak berubah, jadi suite `audit_trail`/`alokasi` tidak diulang.
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live. Kolom `status`/`status1`/`status2`/`deleted`/`proses_inv`/`invoice_total` diasumsikan sesuai kode yang ada.

## Risiko dan TODO

- View `Pembelian/form_top` tidak ada di repo (sama seperti batch sebelumnya); konfirmasi ke produksi.
- User dengan `View`/`Manage` saja tidak bisa lagi menghapus PO (butuh `Delete`); PO yang sudah disetujui tidak bisa lagi dihapus lewat permintaan langsung.
- Nomor PR/RFQ tanpa lock.
- Penghapusan tidak mengembalikan `qty_po` pada baris RFQ asal (perilaku lama).
- 22 endpoint `metode_pembelian` sisa (batch 13-15), termasuk penerimaan invoice dan request payment yang terbesar.
