# FR / NFR: Activity Log

Sumber: permintaan lisan dan keputusan user di [`../requests.md`](../requests.md) AL-R-01..03. Pembanding: Activity Log Labmania (repo terpisah `labmania`: `app/Http/Controllers/ActivityLogController.php`, `app/Support/Audit.php`, `specs/docs/fr-nfr-activity-log.md`). Baris bertanda **usulan** belum diputuskan user dan ikut ditampilkan di mockup supaya bisa dikoreksi.

## Functional Requirements

| ID | Kebutuhan | Rincian | Asal |
|---|---|---|---|
| FR-01 | Satu menu | Menu **Activity Log** di Settings menggantikan Audit Trail **di akhir Tahap 1**; sebelum itu dibuka lewat URL `activity_log`. **Usulan:** URL lama `audit_trail` diarahkan ke `activity_log`. | AL-R-01, AL-R-02 (1), AL-R-04 |
| FR-02 | Daftar | Terbaru di atas: No, Waktu (DD-MM-YYYY HH:mm), Pengguna, Modul, Aksi, Dokumen dan keterangan, Perubahan (2 perubahan pertama, lalu "+N perubahan lain"), Action lewat **gear** (Detail, Lihat Riwayat). | AL-R-01 |
| FR-03 | Filter | Modul, Aksi, Pengguna, Dari, Sampai langsung menyaring. Pencarian nomor dokumen, keterangan, dan pengguna jalan setelah Enter. Rentang awal: tanggal 1 bulan ini sampai hari ini. | AL-R-01 |
| FR-04 | Tersembunyi secara default | **Login / logout** (termasuk login gagal), **Aksi gagal**, dan **Log lama** baru tampil bila dicentang. | AL-R-02 (2); Log lama usulan |
| FR-05 | Detail | Waktu, pengguna, modul, aksi, keterangan, dokumen terkait, dan tabel **Field / Sebelum / Sesudah**. Perubahan baris detail dikelompokkan per baris. Tambah menampilkan isi baru, Hapus menampilkan isi terakhir. **Info teknis** (tertutup): status, endpoint, IP, perangkat, SQL. | AL-R-01, AL-R-02 (1) |
| FR-06 | Aksi yang dicatat | Tambah, Edit, Hapus, Ajukan, Setujui, Tolak, Bayar, Posting, Batalkan, Cetak, Export, dan aksi gagal. Nama aksi memakai bahasa user, bukan nama method. | AL-R-01; Cetak dan Export usulan |
| FR-07 | Aktivitas baca tidak dicatat | Buka halaman, muat tabel, filter, dan preview yang berhasil tidak menulis ke `logs`. Akses yang ditolak karena tidak punya hak tetap dicatat sebagai **Akses ditolak**. | AL-R-02 (2) |
| FR-08 | Lihat Riwayat | Gear di setiap baris daftar modul membuka Activity Log yang tersaring ke dokumen itu, tanpa batas tanggal, dengan tombol **Tampilkan semua**. | AL-R-02 (5) |
| FR-09 | Riwayat lintas dokumen | **Usulan:** satu aksi atas beberapa dokumen dicatat satu baris dengan semua dokumennya. Riwayat ER menampilkan juga PGJ dan BK yang memuat ER tersebut. | usulan |
| FR-10 | Simpan tanpa perubahan | **Usulan:** Edit yang tidak mengubah nilai apa pun tidak menambah catatan. Beda format angka (0 dan 0.00) dan kolom `modified_*` tidak dihitung sebagai perubahan. | usulan, pola Labmania |
| FR-11 | Hak akses | Permission `Activity_Log.View` untuk **Administrator** dan **Manajemen**. User lain tidak melihat menu dan Lihat Riwayat, dan ditolak di server. Group Manajemen ditentukan nanti; saat awal rilis hanya Administrator yang punya akses. | AL-R-02 (6), AL-R-03 (1) |
| FR-12 | Export CSV | **Usulan:** Export CSV dari Audit Trail dipertahankan, mengikuti filter. Export-nya sendiri dicatat. | usulan |
| FR-13 | Log lama | Baris `logs` sebelum fitur ini tidak diubah. Nilai sebelum dan sesudahnya tidak bisa dibuat ulang. | AL-R-01 (konsekuensi) |

## Non-Functional Requirements

| ID | Kategori | Kebutuhan |
|---|---|---|
| NFR-01 | Ketepatan | Nilai lama dibaca dari database **sebelum** update dan di dalam transaksi yang sama, bukan dari isian browser. Catatan sukses ditulis hanya setelah commit berhasil. |
| NFR-02 | Ketahanan | **Usulan:** gagal menulis log tidak membatalkan transaksi keuangan. Kegagalannya masuk log error aplikasi tanpa isi data. Risikonya ada transaksi tanpa catatan. |
| NFR-03 | Data sensitif | Nomor rekening disamarkan **sebelum disimpan**, hanya 4 digit terakhir. Perbandingan dilakukan sebelum disamarkan, supaya perubahan ke rekening dengan 4 digit akhir sama tetap tercatat. Nama dan alamat utuh. Password, token, OTP, dan secret tidak pernah disimpan. Nilai di SQL tetap diganti `?`. |
| NFR-04 | Daftar field | Setiap modul mendaftarkan field yang boleh dicatat beserta label user. Field di luar daftar tidak ikut, supaya kolom baru tidak bocor tanpa sengaja. |
| NFR-05 | Hanya tambah | Tidak ada endpoint ubah atau hapus log. |
| NFR-06 | Masa simpan | Log tetap disimpan, juga setelah 1 tahun. Tidak ada penghapusan otomatis (AL-R-02 (6), AL-R-03 (2)). Ukuran tabel `logs` dipantau, dan kebijakan ditinjau lagi bila perlu. |
| NFR-07 | Kinerja | Filter dan paging di server. Kolom besar (`changes`, `sql`) hanya dibaca untuk baris yang tampil atau Detail. Indeks ada di bagian Perubahan data. |
| NFR-08 | Masa peralihan | Modul yang belum dikerjakan tetap mencatat seperti sekarang dengan `action` kosong, jadi tidak ada aksi tulis yang hilang. Pencatatan baca dimatikan per method yang sudah dipastikan hanya membaca. |
| NFR-09 | Ukuran | Perubahan yang melebihi batas dipotong per baris detail dengan keterangan jumlah yang tidak ditampilkan. Aksinya tetap tercatat. |

## Perubahan data (usulan)

Lihat [`erd-activity-log.drawio`](erd-activity-log.drawio).

| Tabel | Perubahan |
|---|---|
| `logs` (ada) | Kolom baru, semuanya boleh kosong: `action` varchar(30), `ref_no` varchar(100) (dokumen utama), `changes` mediumtext (JSON `old`, `new`, `detail_changes`). Indeks baru: (`action`, `created_at`), (`created_by`, `created_at`). Kolom lama tetap |
| `log_refs` (baru) | `log_id`, `ref_table`, `ref_id`, `ref_no`: semua dokumen yang terkena satu aksi, termasuk dokumen utama. Primary key (`log_id`, `ref_table`, `ref_id`), indeks (`ref_no`). Dipakai Lihat Riwayat |
| `menus`, `permissions` (ada) | Menu Settings › Activity Log dan `Activity_Log.View`, menggantikan `Audit_Trail.View` |

`logs` memakai utf8mb3, jadi `log_refs` dan `changes` memakai charset yang sama supaya relasi `log_id` tetap cocok.

## Pemetaan aksi tahap 1

Diambil dari method yang ada di kode `development` pada 25-12-2026. Ini titik awal: setiap cabang method wajib diperiksa lagi saat implementasi.

| Modul | Method | Aksi |
|---|---|---|
| Request Payment | `submit_for_approval` | Ajukan |
| Approval Request Payment | `save_decision` | Setujui / Tolak per dokumen |
| Pembayaran | `save_payment`, `save_payment_new`, `save_payment_new_nonmaterial`, `save_transfer_payment` | Bayar |
| Expense | `save` | Tambah / Edit |
| Expense | `approve`, `reject`, `reject_manage`, `delete` | Setujui, Tolak, Tolak, Hapus |
| Expense | `save_pengembalian_dana` | Tambah (pengembalian dana) |
| Invoicing | `save_invoice`, `save_invoice_vuca`, `save_invoice_non_konsultasi` | Tambah |
| Invoicing | `update_invoice`, `update_invoice_vuca`, `update_invoice_non_konsultasi` | Edit |
| Invoicing | `print_*`, `download_*` | Cetak, Export |
| Penerimaan | `save_penerimaan_piutang`, `save_kwitansi_deposit` | Tambah |
| Penerimaan (alokasi) | `save_alokasi`, `save_split_alokasi`, `approve_data`, `update_pending_data`, `delete_pending_data` | Tambah, Tambah, Setujui, Edit, Hapus |
| Penerimaan (unlocated) | `proses_save` | Tambah |

Method approval lama di `request_payment` (`save_approval*`, `reject_req_payment`, dan sejenisnya) dipetakan setelah dipastikan masih dipakai.

## Tahapan

| Tahap | Isi | Selesai bila |
|---|---|---|
| 0 | Kolom dan tabel baru, penulis log, halaman Activity Log (lewat URL), permission | Log lama terbaca dan modul lama tetap mencatat |
| 1 | Request Payment, Pembayaran, Expense, Invoicing, Penerimaan, termasuk Lihat Riwayat; menu menggantikan Audit Trail | TC dan TI lulus untuk kelima modul |
| 2 | Modul lain bertahap | Per modul, pola sama |

Server memakai branch `upgrade/php-8.5`, yang belum punya halaman Audit Trail. Sebagian modul di sana juga belum punya titik pencatatan (`docs/audits/phase-20-verification.md`), jadi selisih itu dicek ulang sebelum deploy.

## Tahap 2 per batch

Cakupan (AL-R-06): modul finance, pembelian, dan master yang ada di menu. Modul ERP lama tidak termasuk. Pemetaan method per modul ditambahkan di sini saat batch-nya dikerjakan.

| Batch | Modul |
|---|---|
| 0 | Fondasi: `Document_activity`, peta per modul, tes klasifikasi |
| 1 | Jurnal All dan jurnal expense, invoicing, payment, payment petty cash, penerimaan |
| 2 | Penerimaan PPh 23, alokasi kalibrasi, kwitansi deposit, penghapusan piutang, follow up dan monitoring piutang, deposit customer, approval invoice, penerimaan |
| 3 | Petty cash, pengajuan rutin, pembayaran rutin, mutasi bank |
| 4 | Plan tagih dan actual plan tagih |
| 5 | PR departemen, stok, asset, rutin, closed PR |
| 6 | PO, approval PO, receive invoice, closed PO, purchase request, ROS, metode pembelian |
| 7 | Incoming, outgoing, adjustment stok, asset, asset planning |
| 8 | Budget dan perubahan budget |
| 9 | Master data, users, permissions, menus |
| 10 | Regresi dan penutupan |

### Batch 1: Jurnal All

| Method | Aksi | Rincian |
|---|---|---|
| `save_posting_jurnal`, `po_post` | Posting | Status per baris jurnal, nomor jurnal accounting |
| `revisi_jurnal` | Revisi | Status per baris, alasan revisi |
| `export_excel` | Export | - |
| `index`, `get_data_jurnal`, `get_filters`, `get_summary`, `preview`, `legacy` | Baca | Tidak dicatat bila sukses |

### Batch 10: penutupan

- **Harga barang stok** (`price_sup_barang_stok`, `price_ref_barang_stok`): Tambah, Edit, Hapus, Setujui, Tolak, dengan rincian harga per barang dan perubahan harga di master barang.
- **Laporan dan halaman baca** (`costbook_stock`, `stok_gudang_barang`, `report_actual_plan_tagih`, `report_petty_cash`, `report_piutang_per_invoice`): hanya unduhan yang dicatat (Export).
- **PR Departemen** tertaut ke PO lewat item PO.

## Ditunda

Group mana saja yang termasuk Manajemen (FR-11) ditentukan nanti (AL-R-03 (1)). Ini tidak menahan implementasi, karena akses diberikan lewat Settings › Permissions.
