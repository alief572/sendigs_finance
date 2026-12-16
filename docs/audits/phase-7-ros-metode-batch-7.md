# Fase 7 batch 7 — ros (6 endpoint, 5 menulis) + metode_pembelian (4 endpoint baca)

Tanggal: 15 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 70/138 endpoint. **`purchase_request` 52/52 dan `ros` 14/14 selesai**; `metode_pembelian` 4/72. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.

| Modul | Endpoint | Jenis | Izin |
| --- | --- | --- | --- |
| ros | get_po_by_supplier | baca (HTML) | `ROS.View` (baru) |
| ros | add_custom_pembiayaan, del_custom_pib | tulis (biaya PIB) | `ROS.Add` atau `ROS.Manage` (baru) |
| ros | save_ros | tulis | ROS baru = `ROS.Add`; ubah = `ROS.Manage` (baru) |
| ros | del_ros | tulis | `ROS.Delete` (baru) |
| ros | req_payment_ros | tulis (membuat pengeluaran) | `ROS.Manage` (baru) |
| metode_pembelian | pr | halaman | `Metode_Pembelian.View` (sudah ada) |
| metode_pembelian | server_side_progress_pr, modal_detail_pr, rfq | DataTables/modal/halaman | `Metode_Pembelian.View` (baru) |

Tidak ada nama izin baru, jadi tidak ada migrasi. Kelima endpoint tulis ROS sebelumnya tanpa izin sama sekali; semuanya dipanggil dari halaman `add.php`/`index.php`, yang sudah mensyaratkan Add/Manage/View.

## Perubahan dan keputusan

- Pola batch 5-6 (`auditedWrite`, `run*`, transaksi terperiksa, respons lama dipertahankan). `auditedWrite` ROS mendukung respons mentah (`del_custom_pib` menjawab `1`/`0` seperti dulu). `auditRestrict` ROS menerima daftar izin (salah satu cukup) untuk dua endpoint biaya PIB, yang dipakai dari form baru (Add) maupun edit (Manage). Recorder/logger bersama tidak diubah.
- **Keputusan izin yang saya ambil (terbuka untuk ditinjau):** `req_payment_ros` memakai `ROS.Manage` karena membuat pengajuan pembayaran (`tr_expense`) di jalur uang; user hanya-View yang melihat tombol "Request Payment" kini ditolak. Ini lebih ketat daripada `approval` PR di batch 5 (View). Bila finance yang mengajukan pembayaran hanya punya View, berikan `ROS.Manage` atau turunkan ke View (satu baris di wrapper).
- **Status draf ditegakkan di server:** UI menyembunyikan ubah/hapus/ajukan untuk ROS dengan `sts != '0'`, tetapi endpoint tidak memeriksa. Kini `del_ros`, `save_ros` (ubah), `req_payment_ros`, `add_custom_pembiayaan` (ROS yang sudah ada), dan `del_custom_pib` menolak ROS non-draf (`locked`). Efek utama: tombol "Request Payment" yang diklik dua kali tidak lagi membuat pengeluaran ganda, dan ROS yang sudah diajukan tidak bisa dihapus atau diedit lewat permintaan langsung.
- **`req_payment_ros`:** jalur gagal sebelumnya `print_r($this->db->error(...))` lalu `exit` dengan transaksi tergantung dan membocorkan error DB; kini rollback, jawaban `{"status":0}` bersih, dan event `write_failed`. Pengguna yang tidak ditemukan ditolak sebelum transaksi.
- **`save_ros`:** semua masukan divalidasi sebelum transaksi (kode ROS dan supplier, daftar PO, angka biaya/kurs setelah koma dihapus, jumlah packing list); supplier harus ada (sebelumnya `nm_supplier` null bila tidak ketemu); ubah ROS harus ada dan masih draf. Jumlah packing list melebihi sisa PO tetap ditolak dengan pesan lama dan rollback (kini langsung berhenti). Setiap `insert/update/delete` diperiksa. Kontrak `{status, msg}` dipertahankan. `generate_no_ros` (MAX tanpa kunci) tidak diubah.
- **Risiko tinggi yang TIDAK diubah:** unggah file di `save_ros` memakai `allowed_types = '*'` dengan `encrypt_name` (ekstensi asli dipertahankan) ke `./uploads/ros`, sehingga file `.php` bisa diunggah ke folder web. Menolak tipe file adalah keputusan bisnis (tipe dokumen PIB belum diketahui) dan gagal unggah tidak dilaporkan (perilaku lama), jadi tidak diubah di batch ini. Rekomendasi: whitelist `pdf|jpg|jpeg|png|xls|xlsx|doc|docx|zip` dan blokir eksekusi PHP di `uploads/` lewat konfigurasi web server.
- **`get_po_by_supplier`:** `supplier` divalidasi; nomor PO di-escape. **`del_custom_pib`/`add_custom_pembiayaan`:** ID/nama/nilai divalidasi (`cost_biaya` numerik, view mengirimnya dari `parseFloat`).
- **`metode_pembelian`:** `pr`, `server_side_progress_pr`, `modal_detail_pr`, `rfq` dibungkus `auditedPage`. `server_side_progress_pr` memvalidasi request DataTables dan kategori dropdown (`0`, `material`, `stok`, `departemen`); `Metode_pembelian_model::query_data_json_progress_pr_new` tidak lagi menyambung `order`/`dir`/`start`/`length` mentah ke SQL (whitelist dan cast, kolom 0 dan kolom tak terpetakan jatuh ke `tgl_pr` alih-alih SQL error); sel tabel dan atribut `data-*` di-escape; model mengembalikan jumlah baris. `modal_detail_pr` memvalidasi `no_pr_group` dan `tipe_pr`; PR tanpa baris detail = modal kosong yang sah.
- **Helper menu lama:** `index_rfq` (dan banyak method model lain) memanggil `getAcccesmenu()`, yang tidak saya temukan di `application/` maupun `system/`. Bila helper itu tidak ada di lingkungan, halaman RFQ fatal; kegagalannya kini tercatat `exception`. Klaim awal "hanya `pr` yang punya izin" di `metode_pembelian` perlu dibaca bersama pengecekan menu lama ini; endpoint halaman yang memanggil `getAcccesmenu` sudah punya pengecekan tambahan di luar `auth->restrict`.

## Pengujian

PHP 8.5.12 XAMPP **dan PHP 7.4.33** (`mbstring` dimuat eksplisit). Tanpa browser dan DB bisnis.

- `ros/tests/Batch7_audit_test.php`: **RED** (0 event), **GREEN 103 skenario**. Untuk tiap endpoint tulis: urutan select/begin/tulis/commit, izin yang tepat ditolak tanpa menulis, writer audit gagal/throw, tiap bentuk input tidak valid tanpa transaksi, record tidak ada, ROS non-draf ditolak, begin/status/commit gagal dengan rollback, query gagal diaudit. Plus isi tulisan: header/detail/pemindahan biaya draf pada `save_ros` baru, file unggahan, ubah ROS ter-scope, jumlah melebihi sisa PO, `del_ros` tiga delete ter-scope, `req_payment_ros` (jumlah 1000+100+10+500 = 1610, empat baris detail, status 1), semua jalur gagal `req_payment_ros` tanpa `print_r`/`exit` dan tanpa membocorkan error DB, dan izin gabungan Add/Manage.
- `metode_pembelian/tests/Batch7_audit_test.php`: **RED** (0 event), **GREEN 53 skenario**: empat endpoint (sukses, izin, kegagalan model, writer audit gagal, kegagalan `Error` helper menu tercatat `exception`), 14 bentuk request DataTables tidak valid, kategori yang diterima, validasi modal, bind `no_pr_group`, serta **tes `Metode_pembelian_model` asli** (whitelist `ORDER BY`, cast `LIMIT`, fallback kolom, escape sel, jumlah baris).
- Regresi PASS: `purchase_request` Batch1-6, `ros` Batch6 (78), `audit_trail` 7 suite, `alokasi` Batch1 80, `alokasi_kalibrasi` Batch3 37, `Penampung_audit_test` 44. Semua tes batch Fase 7 PASS juga di PHP 7.4.33. `php -l` (8.5 dan 7.4) bersih. Drift manifest: `purchase_request` 52, `ros` 14, `metode_pembelian` 72 method rutable cocok (nama, baris, wrapper audit, SHA-256).
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live. Alur unggah file, penomoran ROS, dan pembuatan pengeluaran belum dicoba end-to-end; `Ros_model` dan `Metode_pembelian_model` hanya teruji dengan DB fixture.

## Risiko dan TODO

- **Unggah file ROS tanpa batasan tipe (tinggi):** lihat di atas; butuh keputusan tipe dokumen dan konfigurasi web server.
- `req_payment_ros` kini butuh `ROS.Manage`; periksa grup finance sebelum rilis.
- ROS yang berstatus bukan draf tidak lagi bisa diubah/dihapus/diajukan lewat endpoint (sesuai UI); bila ada alur internal yang memanfaatkan celah itu, itu akan berhenti.
- `generate_no_ros` tanpa kunci: dua simpan bersamaan bisa menghasilkan nomor sama (sudah ada sebelumnya).
- Berkas yang sudah terunggah tertinggal bila transaksi di-rollback (perilaku lama).
- Batch 8-14 `metode_pembelian` (68 endpoint, termasuk penulis besar PO/invoice/request payment) belum diinstrumentasi; batch 8 dimulai dari RFQ. Perlu keputusan kebijakan grant `Metode_Pembelian.Add/Manage/Delete` sebelum batch tulis pertama (batch 8).
