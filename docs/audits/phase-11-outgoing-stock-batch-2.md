# Audit Trail Fase 11 batch 2 — adjustment_stock (18 Desember 2026)

7 endpoint: `index`, `data_side_adjustment`, `add` (form dan simpan), `get_stock`, `list_gudang_ke`, `list_material`, `list_material_stock`. Fase 11: 17/29.

## Perubahan
- Satu event per request lewat recorder opt-in; sukses hanya dicatat setelah hasil akhir diketahui. Penolakan izin, input tidak sah, penolakan bisnis (JSON `status` bukan 1), dan exception tercatat dengan alasan. Metadata hanya kode transaksi (`TRAyymmNNNN`), jenis (`plus`/`minus`/`mutasi`), id gudang, dan jumlah baris; tanpa qty, PIC, No BA, atau keterangan.
- **`add` kini wajib `Adjustment_Stock.Add`.** Sebelumnya tidak ada pengecekan izin sama sekali, sehingga pengguna login mana pun bisa menambah atau mengurangi stok dan memindahkan stok antar gudang. Endpoint lain: `index` dan `data_side_adjustment` wajib View (index sudah, daftar belum); `get_stock` dan tiga `list_*` menerima View atau Add (sebelumnya terbuka).
- **Perpindahan stok masuk transaksi.** `move_warehouse_stok_adjustment` sebelumnya berjalan setelah commit header/detail dan di luar transaksi: bila gagal, header adjustment sudah tersimpan tanpa stok bergerak tetapi pengguna tetap menerima "success". Kini header, detail, dan perpindahan stok satu transaksi; commit gagal atau exception memicu rollback, jawaban `status 0`, tanpa riwayat, dan event audit gagal. Nomor `TRA` diambil di dalam transaksi.
- **SQL injection ditutup:** `get_stock` (segmen URL `material` disisipkan ke SQL), `list_gudang_ke` (`gudang` dari POST), dan model daftar (`type`, `code_lv4`, arah urut, `LIMIT`). Kini validasi ketat dan binding; input tidak sah dijawab 400 (JSON `status 0` untuk `add`).
- **Validasi `add`** (sebelumnya tanpa validasi server): jenis hanya plus/minus/mutasi; barang dan gudang harus ada, aktif, dan termasuk daftar yang ditampilkan form; qty angka > 0 (maks. 4 desimal, koma ribuan dibuang); No BA wajib; mutasi tidak boleh gudang asal = tujuan; tipe data array dan teks panjang ditolak.
- **XSS tersimpan ditutup:** `no_ba`, `note`, `pic`, nama barang, dan nama gudang kini di-escape pada daftar dan opsi dropdown; nilai-nilai ini berasal dari input form.
- Model daftar: `start`, `length`, `draw`, kolom dan arah urut dinormalkan (nilai non-angka atau indeks kolom di luar rentang sebelumnya memicu error PHP 8).
- Tanpa migrasi; nama izin sudah ada.

## Pengujian (PHP 8.5.12)
- `adjustment_stock/tests/Batch2_audit_test.php`: RED terhadap kode HEAD (0 event pada `index`), GREEN 448 pemeriksaan: izin per endpoint (tanpa izin / tiap izin yang cukup), writer audit gagal/exception tanpa mengubah hasil simpan, exception bisnis, urutan transaksi `begin → insert → pindah stok → commit → riwayat → audit`, kegagalan commit/status/insert/exception tengah transaksi (rollback, tanpa sukses), 30+ input tidak sah, SQL injection pada tiap endpoint, binding SQL, escape HTML, order/limit daftar, metadata tanpa nominal.
- Regresi: `stok_gudang_barang/tests/Batch1_audit_test.php` 350 PASS; `incoming_asset/tests/Batch3_audit_test.php` 558 PASS.
- Tidak dijalankan: DB asli, browser, `move_warehouse_stok_adjustment` asli (dimock; kontrak urutan dan hasilnya diuji, isi helper tidak diubah).

## Terbuka
- Stok yang kurang tidak dicek: adjustment `minus` dan `mutasi` boleh membuat stok gudang negatif (perilaku lama, helper tidak diubah). Perlu keputusan bisnis.
- Nomor `TRA` memakai `MAX()+1` tanpa kunci; dua simpan bersamaan bisa mendapat nomor sama bila tabel tidak InnoDB atau tidak ada unique key. Belum diverifikasi di DB.
- `views/index.php` memanggil `/detail` dan `/hapus` yang tidak ada di controller (JS lama, tidak terjangkau dari UI). Tidak diubah.
- `get_stock` tidak dipakai oleh view saat ini; tetap diinstrumentasi karena rutable.

## Sebelum deploy
Cek pemegang `Adjustment_Stock.Add`: pengguna tanpa izin itu kini ditolak di form dan simpan, dan tanpa View/Add ditolak di daftar dropdown.
