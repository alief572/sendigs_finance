# Test case: Penghapusan Piutang (sendigs_finance)

Diadaptasi dari `specs/input/penghapusan piutang siscal/test-case.md`. Dijalankan di mockup [`index.html`](index.html).

Cara menjalankan:
- Klik **Reset data** dulu, lalu jalankan kasus **berurutan**, karena nomor dan saldo mengikuti urutan ini.
- Ganti peran lewat **Login sebagai**: Finance (pengaju) atau Approver (aktor belum ditentukan).
- Hari ini di mockup: **17-12-2026**. COA biaya di mockup hanya contoh.
- Versi otomatis: [`smoke-test.js`](smoke-test.js) (64 cek).
- TC-xx bisa diuji di mockup maupun di sistem. TI-xx hanya bisa diuji di sistem.

## Data awal (setelah Reset)

Sumber sisa piutang: `tr_invoicing.saldo_piutang`.

| Company | Customer | Invoice | Nilai | Sisa piutang | Keadaan |
|---|---|---|---|---|---|
| STM | PT Prima Karya Mandiri | 101/STM/2025, 145/STM/2025, 188/STM/2025, 212/STM/2025 | 5.550.000; 12.210.000; 3.330.000; 2.775.000 | 5.550.000; **2.210.000**; 3.330.000; 2.775.000 | bebas |
| VUCA | PT Prima Karya Mandiri | 021/VSB/2025 | 4.440.000 | 4.440.000 | bebas, tapi beda company |
| STM | PT Baja Nusantara | 077/STM/2025, 091/STM/2025 | 4.440.000; 2.775.000 | sama | terkunci 00002/WO/XII/26 |
| SUSTAIN | PT Cahaya Industri Mandiri | 012/SSC/2025, 015/SSC/2025 | 16.650.000; 1.110.000 | 150.000; 1.110.000 | terkunci 00001/WO/XI/26 |
| VUCA | PT Anugerah Metrologi | 033/VSB/2025 | 7.770.000 | **0** | sudah dihapus (00001/WO/X/26) |
| | | 036/VSB/2025 | 1.110.000 | 1.110.000 | bebas |

| Pengajuan | Company / Customer | COA Biaya | Total | Status |
|---|---|---|---|---|
| 00001/WO/X/26 | VUCA / PT Anugerah Metrologi | 6101-99-01 | 7.770.000 | Disetujui, jurnal 00140-AJV-X-26 (sudah diposting) |
| 00001/WO/XI/26 | SUSTAIN / PT Cahaya Industri Mandiri | 6101-99-01 | 1.260.000 | Perlu Revisi ("015/SSC/2025 masih bisa ditagih…") |
| 00002/WO/XII/26 | STM / PT Baja Nusantara | 6101-99-02 | 7.215.000 | Menunggu Approval, dibuat oleh `finance` |

## Kasus fungsional

| ID | Langkah | Hasil yang diharapkan |
|---|---|---|
| TC-01 | Login Finance, buka **Finance › Penghapusan Piutang**. | Ada 3 pengajuan. Filter Status: Menunggu Approval, Perlu Revisi, Disetujui. Badge Approval = 1, badge Penghapusan Piutang = 1. Kartu: 7.215.000 / 1.260.000 / 7.770.000. Menu Approval Penghapusan Piutang ada di grup **Approval**. |
| TC-02 | **Pengajuan Baru**. | Tanggal = 17-12-2026 (bisa diubah). Customer dan COA nonaktif sampai company dipilih. Tabel invoice: "Pilih company dan customer dulu". Stepper di langkah 1. Pilih STM: 2 customer bersisa, 3 COA biaya STM. |
| TC-03 | Customer PT Prima Karya Mandiri. Ketik `18` tanpa Enter, lalu klik **Cari**. Klik baris. Kosongkan pencarian, lalu tekan Enter. Klik × pada chip. | Muncul 4 invoice STM, sedangkan 021/VSB/2025 tidak muncul (validasi company). Tanpa Enter: daftar tidak berubah. Setelah Cari: hanya 188. Klik baris: 1 terpilih dan chip muncul. Setelah Enter: 4 invoice, yang tertua di atas. Sudah Dibayar 145 = 10.000.000. Setelah × chip: 0 terpilih. |
| TC-04 | Ganti ke Baja Nusantara (STM), lalu Cahaya (SUSTAIN), lalu Anugerah (VUCA). | Baja: 2 invoice abu-abu dengan keterangan "sudah diajukan di 00002/WO/XII/26". Cahaya: terkunci oleh 00001/WO/XI/26 (Perlu Revisi). Pilihan customer hanya dari company terpilih. Anugerah: hanya 036 (033 bersisa 0). |
| TC-05 | STM / Prima, centang 101 dan 145, tanpa COA. Lalu pilih COA 6101-99-01 dan tanggal 10-12-2026. | Tanpa COA: Ajukan nonaktif dengan pesan "Pilih COA biaya". Setelah dipilih: total **7.760.000**. Preview jurnal 10 Desember 2026: Dr 6101-99-01 7.760.000; Cr 1102-01-01 5.550.000 (101); Cr 1102-01-01 2.210.000 (145). Balance. |
| TC-06 | Tambah 2 lampiran, hapus 1, lalu **Ajukan**. | Nomor **00003/WO/XII/26**, status Menunggu Approval, belum ada jurnal, saldo 101 tetap. |
| TC-07 | Pengajuan Baru → STM / Prima. | 101 dan 145 terkunci oleh 00003/WO/XII/26. |
| TC-08 | Daftar → ⚙ 00003 → **Revisi**. Keluarkan 145 → **Simpan Revisi**. | Tanggal, company, dan customer terkunci. Status tetap Menunggu dengan 1 invoice. 145 bisa dipilih lagi. Tidak ada aksi Batal. |
| TC-09 | Masih Finance: Approval → ⚙ 00003 → Review. | Muncul peringatan "Pengaju tidak boleh meng-approve…". Approve dan Kembalikan nonaktif. |
| TC-10 | Login Approver → Review 00002 → Kembalikan tanpa alasan, lalu isi alasan. | Tanpa alasan: field merah dan status tetap. Dengan alasan: status **Perlu Revisi** dan pengajuan hilang dari antrean. Invoice Baja tetap terkunci. |
| TC-11 | Login Finance → ⚙ 00001/WO/XI/26 → Revisi & Ajukan Ulang. Keluarkan 015 → **Ajukan Ulang**. | Ada banner alasan approver. Hasilnya Menunggu Approval dengan 1 invoice 150.000. Riwayat: "Direvisi dan diajukan ulang". |
| TC-12 | Login Approver → Review 00003 → **Approve**. | Status Disetujui. Jurnal `NNNNN-AJV-XII-26` tanggal 10-12-2026: Dr 6101-99-01 / Cr 1102-01-01 5.550.000, Pending di Jurnal All. `saldo_piutang` 101 = 0, dan 101 tidak muncul lagi di pilihan. |
| TC-13 | ⚙ 00003 (Disetujui); buka `index.html#wo-edit/00003%2FWO%2FXII%2F26`. | Gear hanya berisi View. Alamat revisi langsung ditolak dengan pesan "tidak bisa direvisi". |
| TC-14 | View 00003. Filter Bulan Oktober, lalu Company SUSTAIN. | Detail berisi ringkasan, timeline, invoice, jurnal, riwayat, dan catatan "close manual di Follow Up Piutang". Filter Oktober: 1 baris (00001/WO/X/26). Filter SUSTAIN: 1 baris. |
| TC-15 | **Jurnal All**. Filter Kategori Transaksi = Penghapusan Piutang. Klik + Post → Posting. | Tab Invoicing punya kolom dan filter Kategori Transaksi. Filter hanya menampilkan 00003. Detail jurnal balance. Setelah diposting, jurnal pindah ke Report Jurnal All. |
| TC-16 | **Penerimaan Piutang**: STM / Baja, lalu STM / Prima. | Invoice Baja tidak bisa dipilih: "sedang diajukan penghapusan (00002/WO/XII/26)". Invoice Prima yang bebas bisa dipilih; 101 tidak muncul karena saldonya 0. |
| TC-17 | Daftar → **Export Excel**. Ulangi dengan filter Bulan Oktober, lalu Status Menunggu Approval. | Tanpa filter: 2 baris invoice dari pengajuan Disetujui (kolom No Pengajuan … Keterangan). Oktober: 1 baris (033/VSB/2025, 7.770.000). Menunggu Approval: tidak ada data. |
| TC-18 | Pengajuan Baru → STM / Prima, lalu centang **Pilih semua**. | Semua invoice bebas yang tampil ikut terpilih, dan stepper pindah ke langkah COA. Klik sekali lagi: semua batal dipilih. |

## Kasus khusus implementasi (hanya di sistem)

| ID | Skenario | Hasil yang diharapkan |
|---|---|---|
| TI-01 | Dua user mengajukan invoice yang sama hampir bersamaan. | Tepat 1 pengajuan tersimpan. Yang lain ditolak karena invoice terkunci. |
| TI-02 | Invoice sedang diajukan, lalu diproses di Penerimaan Piutang / Alokasi Penerimaan / Bukti Potong PPh (dari daftar, atau lewat preview yang dibuat sebelum invoice diajukan). | Invoice tidak bisa dipilih. Simpan ditolak "sedang diajukan penghapusan (…)" dan tidak ada data yang tersimpan. |
| TI-03 | `saldo_piutang` invoice berubah setelah diajukan, lalu di-Approve. | Approve ditolak dengan menyebut invoice-nya. Tidak ada jurnal, saldo, maupun status yang berubah. |
| TI-04 | Request simpan dikirim ulang dengan token yang sama (isi sama / isi beda). | Isi sama: tidak ada duplikat. Isi beda: ditolak. |
| TI-05 | Kegagalan di tengah Approve (COA tidak ada, update saldo 0 baris). | Seluruh transaksi di-rollback. |
| TI-06 | POST approve langsung memakai sesi pembuat pengajuan. | Ditolak 4xx. |
| TI-07 | User tanpa hak create / update / approve / export membuka endpoint terkait. POST tanpa CSRF. | 403, atau ditolak. |
| TI-08 | Request revisi yang mengubah tanggal, company, atau customer. | Nilai dari database tetap dipakai. |
| TI-09 | Revisi atau Approve pengajuan Disetujui. Kembalikan pengajuan Perlu Revisi. | Ditolak. |
| TI-10 | Lampiran dengan ekstensi selain PDF/JPG/PNG, atau lebih dari 5 MB. Unduh lampiran tanpa hak. | Unggah ditolak. Unduh 403. |
| TI-11 | Pilih invoice dari company lain lewat request langsung. | Ditolak: invoice bukan milik company/customer pengajuan. |
| TI-12 | Export Excel dengan filter; bandingkan dengan daftar. | Isi file sama dengan pengajuan Disetujui di daftar sesuai filter. |

## Regresi

- Penerimaan Piutang, Alokasi Penerimaan, dan Bukti Potong PPh untuk invoice yang tidak sedang diajukan tetap berjalan seperti biasa.
- Jurnal All tab Invoicing tanpa filter kategori tetap menampilkan jurnal Invoicing seperti sekarang.
