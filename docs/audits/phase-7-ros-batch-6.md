# Fase 7 batch 6 — purchase_request (2 endpoint tulis terakhir) + ros (8 endpoint baca)

Tanggal: 15 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 60/138 endpoint. **`purchase_request` selesai 52/52**; `ros` 8/14; `metode_pembelian` 0/72. Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.

| Modul | Endpoint | Izin |
| --- | --- | --- |
| purchase_request | saveEditInventorylama, saveEditInventoryOld | `List_Outstanding_PR.Add` (sudah) |
| ros | index | `ROS.View` (sudah) |
| ros | add | `ROS.Add` (sudah) |
| ros | edit, view | `ROS.Manage` (sudah, dipertahankan) |
| ros | data_side_ros, get_no_po_detail, hitung_custom_pib, refresh_list_pib | `ROS.View` (baru; sebelumnya tanpa izin) |

Tidak ada nama izin baru, jadi tidak ada migrasi pada batch ini. Keempat endpoint ROS yang baru dikunci dipanggil dari halaman ROS (`index.php` dan `add.php`), yang sudah mensyaratkan View/Add, jadi pemakai halaman itu tidak terkunci.

## Perubahan dan keputusan

- **purchase_request:** `saveEditInventorylama` dan `saveEditInventoryOld` sama dengan `saveEditInventory` (batch 5): memanggil `Pr_model::generate_id()` yang tidak ada di repo, sehingga selalu fatal sebelum menulis. Hanya dibungkus `auditedWrite` (izin Add, transaksi di-rollback bila Error, event `exception`); tidak dihidupkan. Dengan ini `purchase_request` selesai 52/52.
- **ros, pola:** helper audit per controller (`beginAudit`, `completeAudit`, `auditRestrict`, `auditedPage` dengan opsi izin/AJAX dan penutupan buffer), metadata `id`, `row_count`, `reason`, `outcome`. `edit` dan `view` mencatat `id` ROS. Recorder/logger bersama tidak diubah.
- **ros, `edit` dan `view`:** header ROS tidak ada kini 404 setelah event dicatat (dulu view dirender dengan header kosong dan memunculkan warning). Isi halaman tidak berubah.
- **ros, `data_side_ros` (DataTables) — celah SQL:** `Ros_model::get_query_ros` menyambung `order[0][dir]`, `start`, dan `length` dari `$_REQUEST` langsung ke `ORDER BY` dan `LIMIT`. Kini controller memvalidasi bentuk request DataTables (kolom 1-2 digit, arah `asc`/`desc`, `start`/`length`/`draw` angka, `length` 1..1000, pencarian maks. 200 karakter; selain itu 400 tanpa body), dan model memetakan kolom/arah lewat whitelist dan men-cast `LIMIT`. Kolom urut yang tidak dipetakan kini jatuh ke `a.id` (dulu SQL error), dan kolom 0 memetakan `a.created_date` (dulu kolom `nomor` yang tidak ada di `tr_ros`, sehingga mengurutkan kolom 0 selalu error). Sel tabel (nomor ROS, PO, supplier, nomor pengajuan PIB) dan id pada tombol di-escape (stored XSS). Model kini mengembalikan jumlah baris untuk dicatat; JSON tidak berubah.
- **ros, `get_no_po_detail`:** izin View; `no_po` harus scalar tidak kosong (maks. 2000 karakter) dan `kurs_pib` harus angka (view mengirim `parseFloat`; nilai non-angka melempar TypeError di PHP 8). Nama material, satuan, mata uang, dan ID di-escape; tidak ada baris detail = hasil kosong yang sah (bukan error). Rumus harga/kurs dan kontrak JSON `{list_detail_pr, ttl_price_detail}` tidak berubah.
- **ros, `hitung_custom_pib`, `refresh_list_pib`:** izin View; `no_ros` divalidasi (`new` = ID user seperti sebelumnya); nama item pembiayaan dan nilai di-escape. Kontrak JSON sama.
- **Tidak diubah:** enam endpoint tulis ROS (`add_custom_pembiayaan`, `del_custom_pib`, `save_ros`, `del_ros`, `req_payment_ros`) dan `get_po_by_supplier` (batch 7), `Ros_model::generate_no_ros` (MAX tanpa kunci), dan `edit`/`view` yang tetap butuh Manage (izin lama).

## Pengujian

PHP 8.5.12 XAMPP **dan PHP 7.4.33** (`scratch/runtime/php74`, `mbstring` dimuat eksplisit). Tanpa browser dan DB bisnis.

- `purchase_request/tests/Batch6_audit_test.php`: **RED** (0 event; kegagalan asli `generate_id` terlihat), **GREEN 8 skenario**: tiap endpoint tetap gagal dengan event `exception`, tanpa penulisan, dengan rollback; izin Add; writer audit gagal tidak mengubah kegagalan aslinya.
- `ros/tests/Batch6_audit_test.php`: **RED** (0 event), **GREEN 78 skenario**: empat halaman (sukses, izin yang tepat ditolak tanpa akses DB, query gagal, writer audit gagal, 404 untuk ROS yang tidak ada, ID dikirim sebagai nilai ke query builder); `data_side_ros` (sukses, `row_count`, izin, query gagal, 12 bentuk request tidak valid termasuk injeksi `dir`/`start`/`length`); `get_no_po_detail` (kontrak JSON, escape, konversi kurs 100 x 15000 = 1.500.000, filter `where_in` terikat, 7 input tidak valid, hasil kosong); `hitung_custom_pib` dan `refresh_list_pib` (`new` = ID user, input tidak valid, escape, total 5000); serta **tes `Ros_model` asli**: whitelist `ORDER BY`, cast `LIMIT`, fallback kolom, escape sel tabel, jumlah baris.
- Regresi PASS: `purchase_request` Batch1 58, Batch2 68, Batch3 98, Batch4 103, Batch5 142; `audit_trail` Recorder, Logger, Legacy, Auth, Controller, Menu, Query; `alokasi` Batch1 80; `alokasi_kalibrasi` Batch3 37; `Penampung_audit_test` 44. Semua tes batch Fase 7 PASS juga di PHP 7.4.33. `php -l` (8.5 dan 7.4) bersih. Drift manifest: `purchase_request` 52 dan `ros` 14 method rutable cocok (nama, baris, 52 + 8 wrapper audit, SHA-256).
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live. `Ros_model` hanya teruji dengan DB fixture; urutan dan filter DataTables belum dicoba di browser.

## Risiko dan TODO

- Kolom 0 daftar ROS kini mengurutkan `created_date`; sebelumnya SQL error. Urutan baru belum dilihat di browser.
- `length` DataTables di atas 1000 ditolak 400 (menu `aLengthMenu` ROS maksimum 150, jadi tidak terdampak).
- `edit`/`view` ROS memakai izin Manage (lama): user View-only tidak bisa membuka detail. Bila itu tidak disengaja, perlu keputusan terpisah; tidak diubah di sini.
- Enam endpoint ROS sisa (batch 7) menulis: `save_ros` (187 baris), `req_payment_ros` (122 baris, membuat pengajuan pembayaran), `del_ros`, dan dua endpoint pembiayaan PIB. Migrasi/kebijakan grant `ROS.*` dikonfirmasi sebelum batch 7 bila ada nama izin baru (`ROS.Delete` dipakai model).
- Di luar cakupan: sembilan endpoint `purchase_request` yang rusak sejak awal (`viewBentuk`, `get_compotition_old`, `get_dimensi_old`, tiga `saveEditInventory*`) dan tujuh/sepuluh endpoint tanpa pemanggil adalah kandidat penghapusan.
