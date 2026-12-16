# Fase 7 batch 4 — purchase_request (8 lookup inventori + 2 endpoint tulis)

Tanggal: 15 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 40/138 endpoint (`purchase_request` 40/52). Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.

| Jenis | Endpoint | Izin |
| --- | --- | --- |
| Lookup AJAX (GET) | cari_inven1, get_inven2, get_inven3, get_compotition_new, get_compotition, get_dimensi, get_compotition_old, get_dimensi_old | `List_Outstanding_PR.View` (baru; sebelumnya tanpa izin) |
| Tulis | request_approval | `List_Outstanding_PR.Add` (baru) |
| Tulis | update_dtpr | `List_Outstanding_PR.Manage` (baru) |

Kesepuluh endpoint tidak dipanggil view mana pun (`approval`, yang dipanggil `views/index.php` dan `index_approval.php`, termasuk batch 5). `get_inven2/3` dan `get_compotition*` hanya punya salinan di modul `estimasi`, `incoming`, dan `purchase_order`. Tidak ada nama izin baru, jadi tidak ada migrasi; karena tidak ada pemanggil, tidak ada alur pengguna yang terputus oleh izin baru.

## Perubahan dan keputusan

- Pola batch 2-3 untuk lookup (`auditedPage` ajax: 400 input tidak valid, 404 data tidak ada, tanpa body). Pola baru `auditedWrite` untuk endpoint tulis: izin, transaksi terperiksa di `run*`, respons dikirim, hasil dicatat satu kali (`id`, `row_count`, `skipped_count`, `reason`, `outcome`; `skipped_count` ditambahkan ke allowlist begin). Recorder/logger bersama tidak diubah. Bila exception terjadi di tengah, transaksi di-rollback sebelum diteruskan.
- **Bind di model:** `Pr_model::level_2`, `level_3`, `compotition`, dan `bentuk` menyambung input ke string `where("deleted='0' and ...='$x'")`; kini `where(array('deleted' => '0', kolom => $x))`, setara secara semantik tetapi di-bind. `Pr_model` dimuat juga oleh `incoming/Purchase_request` dan `purchase_order/Purchase_request`, jadi perbaikan berlaku untuk mereka; tidak ada tes lain di repo yang memakainya. `cari_inven1` di-bind di controller.
- **Output:** semua nilai DB di-escape. `get_inven2/3` tidak lagi mencetak teks mentah `set_select('inventory_2', ..., isset($data->...) ...)` ke dalam tag `<option>` (sisa kode CI lama yang juga memicu warning "property of array" di PHP 8). `get_dimensi_old` memakai `$cmp->id_dimensi` yang tidak ada; kini membaca `$ensi->id_dimensi`. Tag penutup `</select>` yang berlebih di akhir keluaran baris tabel dipertahankan (tidak diubah).
- **`get_compotition_old` dan `get_dimensi_old` gagal sejak awal:** `Pr_model` tidak punya `compotition_edit` maupun `bentuk_edit` (error "undefined method"), sama seperti `viewBentuk` di batch 2 (`Bentuk_model` tidak ada). Perilaku tidak diubah karena tidak ada pengganti yang jelas; kegagalan dicatat sebagai `exception`.
- **`request_approval`:** sebelumnya tanpa izin dan selalu melapor sukses (`status 1`) walau `so_number` tidak ada atau kosong. Kini `so_number` divalidasi dan harus ada di `material_planning_base_on_produksi` (`not_found` = `status 0`), lalu `trans_begin`, update, `trans_status`, `trans_commit()` yang diperiksa, rollback pada kegagalan. Kontrak JSON `{"status":1|0}` dipertahankan. Dipilih izin Add (pengaju, sama dengan penulis penawaran lain).
- **`update_dtpr`:** skrip perbaikan massal yang terpasang sebagai endpoint, tanpa izin dan tanpa transaksi. Kini Manage, atomik (satu transaksi), query di-bind, dan baris yang kategorinya tidak ditemukan **dilewati** (sebelumnya di PHP 7 `kode_barang` ditimpa kosong, di PHP 8 loop berhenti di tengah dengan `Error` sehingga sebagian baris saja yang terupdate). Respons tetap kosong saat sukses; bila gagal HTTP 500. Audit mencatat `row_count` (baris diproses) dan `skipped_count`.
- Tidak diubah: pilihan izin untuk `approval` (batch 5), `delDetail` dan penulis lain (batch 5-6).

## Pengujian

PHP 8.5.12 XAMPP. Tanpa browser dan DB bisnis.

- `purchase_request/tests/Batch4_audit_test.php`: **RED** (0 event) terhadap kode sebelum perubahan, **GREEN 103 skenario**: delapan lookup (sukses, izin View ditolak sebelum query, input tidak valid 400, query gagal diaudit dan diteruskan, `cari_inven1` 404 sedangkan daftar kosong tetap sukses, writer audit gagal/throw, bind, escape, keluaran `get_inven2/3` tanpa teks `set_select`, `get_dimensi_old` membaca id baris, dua endpoint `*_old` gagal dan tercatat `exception` tanpa model); `request_approval` (urutan select, begin, update, commit; izin Add; input tidak valid; PR tidak ada tanpa menulis; begin/update/status/commit gagal dengan rollback; writer audit gagal; query gagal); `update_dtpr` (urutan dan bind, izin Manage, kategori hilang dilewati, kegagalan dengan rollback dan HTTP 500, writer audit gagal); dan **empat tes `Pr_model` asli** yang membuktikan input masuk sebagai nilai bind.
- Regresi PASS: `purchase_request` Batch1 58, Batch2 68, Batch3 98; `audit_trail` Recorder, Logger, Legacy, Auth, Controller, Menu, Query; `alokasi` Batch1 80; `alokasi_kalibrasi` Batch3 37; `Penampung_audit_test` 44. `php -l` dan `git diff --check` bersih. Drift manifest: 52 method rutable cocok (nama, baris, 40 wrapper audit, SHA-256).
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live. Perubahan `Pr_model` hanya teruji dengan DB fixture; `incoming` dan `purchase_order` tidak punya tes yang memakainya.

## Risiko dan TODO

- `request_approval` dan `update_dtpr` kini ditolak untuk user tanpa `List_Outstanding_PR.Add`/`Manage`; karena belum ada pemanggil, belum ada dampak nyata. Bila nanti ada tombol yang memanggil `request_approval`, pastikan pemakainya punya Add.
- `update_dtpr` tetap endpoint web yang bisa dipicu berulang; sebaiknya dipindah ke skrip CLI atau dihapus pada task terpisah. Tujuh endpoint tanpa pemanggil dari batch 3 dan sepuluh dari batch 4 adalah kandidat penghapusan.
- `get_compotition_old`, `get_dimensi_old`, `viewBentuk` perlu keputusan terpisah (hapus atau perbaiki).
- 12 endpoint `purchase_request` sisa (batch 5-6) belum diinstrumentasi; batch 5 memuat penulis besar (`SaveNew`, `saveEditInventory`, dst.) dan `approval`, `Approved`, yang dipanggil view dan butuh keputusan izin (Manage vs Delete).
