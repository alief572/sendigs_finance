# Fase 7 batch 15 — metode_pembelian (8 endpoint: approval PO, repeat PO, tracking PR) — penutup Fase 7

Tanggal: 16 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: **138/138** endpoint (`purchase_request` 52/52, `ros` 14/14, `metode_pembelian` 72/72). Laporan penutupan fase: [phase-7-completion.md](phase-7-completion.md).

| Endpoint | Jenis | Izin |
| --- | --- | --- |
| approval_po | halaman daftar approval PO per tahap | `Metode_Pembelian.View` (baru) |
| server_side_purchase_order_approve | DataTables | `Metode_Pembelian.View` (baru) |
| modal_approval_po | GET = modal; POST = setujui/tolak PO | View / `Manage` (baru) |
| repeat_po | halaman daftar repeat PO | `Metode_Pembelian.View` (baru) |
| server_side_repeat_po | DataTables | `Metode_Pembelian.View` (baru) |
| query_data_json_repeat_po | rute pembantu (dulu method publik) | `Metode_Pembelian.View` (baru) |
| repeat_po_process | tulis: buat PO baru dari PO repeat | `Metode_Pembelian.Add` (baru) |
| view_tracking_pr | JSON riwayat tracking satu PR | `Metode_Pembelian.View` (baru) |

Tidak ada nama izin baru, jadi tidak ada migrasi. Pemanggil: `approval_po.php`, `modal_approval_po.php`, `purchase_order.php`, `repeat_po.php`, `pr.php`.

## Perubahan dan keputusan

- **`query_data_json_repeat_po` adalah method publik berparameter di controller** (`$like_value, $column_order, $column_dir, $limit_start, $limit_length`), sehingga CodeIgniter memetakan segmen URL ke argumen dan nilai `$column_dir`, `$limit_start`, `$limit_length` dulu disambung mentah ke SQL (injeksi lewat URL). Tidak ada view atau modul lain yang memanggilnya (hanya `server_side_repeat_po`). Kini method itu hanya rute yang menolak dengan 404 dan mencatatnya tanpa menjalankan SQL; logika daftar dipindah ke `repeatPoQuery()` privat dengan urutan di-whitelist, `LIMIT` di-cast, dan pencarian di-escape.
- **`modal_approval_po` (POST, Manage):** `id` hanya `1`/`2`, `status` hanya `Y`/`N`, penolakan wajib beralasan (UI sudah mewajibkan), alasan maks. 1000 karakter. PO harus ada, belum dihapus, dan menunggu approval pada tahap itu (`status1`/`status2` = `N`); untuk tahap 2 PO harus di atas ambang yang menentukan daftar tahap 2 (`total_price × 14000 > 50.000.000`). Perilaku lama dipertahankan: satu keputusan mengisi tahap 1 dan tahap 2 sekaligus (blok per-tahap sudah dikomentari di kode lama). Kegagalan JSON kini `status: 0` (dulu `2`, tidak ditangani JavaScript yang hanya memeriksa 1 dan 0). Transaksi terperiksa, history sesudah commit.
- **`repeat_po_process` (Add):** PO sumber harus ada, bukan `DELETED`, bukan hasil repeat (`repeat_po` kosong), dan `valid_date` belum lewat (kondisi tombol Repeat PO di daftar). **Hanya item yang belum dihapus yang disalin**; kode lama menyalin semua baris termasuk yang sudah dihapus sehingga item terhapus muncul lagi di PO baru (mohon ditinjau). PO tanpa item hidup ditolak (dulu mengembalikan sukses tanpa menulis apa pun). Nomor PO tetap dibuat dengan `MAX` tanpa lock (perilaku lama). Dua penulisan (header, item) dicek dalam satu transaksi.
- **Halaman:** `approval_po` hanya menerima tahap kosong, `1`, atau `2` (nilai lain 400); tahap kosong tetap menghasilkan daftar kosong seperti dulu. `approval_po` dan `repeat_po` yang ditolak akses menunya dicatat `denied` lalu dialihkan ke dashboard (pola batch 10).
- **Celah SQL:** daftar approval PO menyambung `id` (nama kolom `status{id}`), `order[0][dir]`, `start`, `length` mentah; kini `id` hanya `1`/`2` (selain itu daftar kosong), urutan di-whitelist (kolom 0 dulu `nomor` yang tidak ada di SELECT, kini `no_po`), `LIMIT` di-cast, sub-kueri memakai bind. Daftar repeat PO sama.
- **XSS:** sel kedua daftar (nomor PO, supplier, material, pembuat, status, atribut `data-*`) di-escape; tautan cetak memakai `rawurlencode`. `view_tracking_pr` meng-escape tipe dokumen, aksi, pembuat, nomor dokumen dan keterangan.
- **`view_tracking_pr`:** kontrak lama dipertahankan: `no_pr` kosong atau tidak valid dijawab JSON `status: 0` dengan HTTP 200. `auditedPage` mendapat opsi `handled` agar penolakan yang sudah dijawab render dicatat tanpa menimpa respons dengan header 400.
- **Keputusan izin yang saya ambil (terbuka untuk ditinjau):** approve/tolak PO = Manage; repeat PO = Add.

## Pengujian

PHP 8.5.12 XAMPP **dan PHP 7.4.33** (`mbstring` dimuat eksplisit). Tanpa browser dan DB bisnis.

- `metode_pembelian/tests/Batch15_audit_test.php`: **RED** (0 event pada kode lama), **GREEN 144 skenario**. Termasuk wrapper daftar approval (tahap valid/tidak valid, kategori tidak diperlukan, 7 bentuk request DataTables tidak valid), halaman (tahap, akses menu ditolak), modal GET, `modal_approval_po` POST (13 input tidak valid, tidak ada, tiga status terkunci, ambang tahap 2, penolakan beralasan, rollback), daftar repeat PO (escape, bind, whitelist urutan), rute `query_data_json_repeat_po`, `repeat_po_process` (lima status terkunci, hanya item hidup, rollback), `view_tracking_pr` (escape, jawaban JSON lama), dan model asli daftar approval PO (tahap, urutan, escape, PO `DELETED`).
- Dua kekeliruan tes saya sendiri diperbaiki (kunci array angka ter-cast menjadi integer pada pemeriksaan tahap), bukan bug produksi; model kini juga menerima `id` bukan-string dengan aman.
- Seluruh suite Fase 7 dan regresi lintas fase dijalankan untuk penutupan: lihat [phase-7-completion.md](phase-7-completion.md).

## Risiko dan TODO

- User dengan `View` saja tidak bisa lagi menyetujui PO atau membuat repeat PO (butuh `Manage`/`Add`).
- PO yang sudah diputuskan pada tahap itu, atau di bawah ambang pada tahap 2, tidak lagi bisa disetujui lewat permintaan langsung.
- Repeat PO tidak lagi menghidupkan item yang sudah dihapus pada PO sumber.
- Ambang `14000 × 50.000.000` (kurs tetap 14.000) tetap hard-coded seperti kode lama.
- View `Metode_pembelian/approval_po` dan `repeat_po` ada, tetapi `getAcccesmenu()` tetap tidak ditemukan di repo (lihat laporan penutupan).
