# Penutupan Audit Trail Fase 17: Jurnal (23 Desember 2026)

Status: **selesai 31/31 endpoint** secara lokal, belum di-commit.

## Koreksi penting untuk fase sebelumnya
Wrapper audit memeriksa `isset($this->module_audit_recorder)`. Di aplikasi asli (HMVC) library hanya terbaca lewat `__get`, sehingga `isset` bernilai **false** dan **68 controller tidak mencatat event audit sama sekali**, walaupun tesnya hijau (mock memasang recorder sebagai properti langsung). Controller yang memanggil recorder tanpa `isset` (request_payment, approval_request_payment, record_request_payment, pembayaran_material, request_mutasi, pengajuan_rutin, penghapusan_piutang, jurnal_all, jurnal_expense, report_jurnal_expense) tidak terdampak.

Perbaikan: `Base_Controller::__isset` khusus `module_audit_recorder`. Diverifikasi dengan boot framework asli lewat CLI (dua controller probe sementara, sudah dihapus) dan tes `audit_trail/tests/Base_controller_isset_test.php`. Penulisan baris ke tabel audit dari aplikasi asli **belum** diverifikasi.

## Fase 17
- `jurnal`: `add_jurnal`, `save_posting_jurnal`, `get_data_jurnal` dimatikan (sebelumnya tanpa izin, termasuk posting).
- 14 halaman lama yang sudah 404 kini mencatat percobaan akses.
- Posting/revisi aktif: sukses hanya bila respons `status`/`save` = 1.
- Dipanggil Jurnal All: satu event milik Jurnal All, ditambah `id` dan `source`.
- Logika, angka, izin posting, dan transaksi database posting tidak diubah.

Tes (PHP 8.5.12): baru 272 PASS. Tes jurnal tanpa database sama dengan baseline (42 PASS; `Challenger_stress_test` sudah gagal sebelum perubahan pada "Expense company 1 -> DBACC_STM"). `Debt_posting_test` disesuaikan (entri `Jurnal` tidak lagi meneruskan) dan **tidak dijalankan** karena butuh MySQL lokal port 3307; tes MySQL lain juga tidak dijalankan.

## Perlu diperhatikan setelah deploy
- Audit Trail akan mulai berisi event dari modul yang selama ini diam; pantau pertumbuhan tabel.
- Di endpoint yang dibungkus, log lama dari `history()` kini digabung ke event endpoint.
- Endpoint yang berhenti dengan `exit` akan tercatat "terhenti sebelum hasil akhir".
- Cara memastikan: buka salah satu halaman (mis. Master Barang Stok), lalu cek menu Audit Trail.

## Terbuka
- `upgrade/php-8.5` belum memuat perbaikan `__isset` maupun Fase 17.
- `revisi_jurnal` petty cash memanggil method model yang tidak ada (rusak sejak sebelumnya).
- Sebagian tabel jurnal MyISAM; kegagalan di tengah posting tidak bisa di-rollback.
