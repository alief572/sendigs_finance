# Fase 6 batch 3 — alokasi_kalibrasi (4) + alokasi_pengembalian_kasbon (2) + alokasi_mutasi (2) = 8 endpoint

Tanggal: 15 Desember 2026. Status: selesai lokal. Kumulatif Fase 6: 28/32 endpoint (`alokasi` 17/17, `alokasi_kalibrasi` 7/7, `alokasi_pengembalian_kasbon` 2/2, `alokasi_mutasi` 2/2). Sisa batch 4: `alokasi_transaksi_bank` dan `alokasi_pembayaran` (4 endpoint). Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.

| Modul | Endpoint |
| --- | --- |
| alokasi_kalibrasi | get_alokasi_detail, save_alokasi, get_jenis_bank, get_alokasi |
| alokasi_pengembalian_kasbon | index, get_alokasi |
| alokasi_mutasi | index, get_alokasi |

## Perubahan dan keputusan

- Pola Batch 1–2: `Module_audit_recorder` opt-in, satu event per request, metadata dibatasi (`id`, `row_count`, `selected_count`, `reason`, `outcome`); tanpa keterangan, nominal, nomor referensi/rekening, SQL. Recorder/logger bersama tidak diubah. Helper `beginAudit/completeAudit/auditRestrict` disalin per controller (tanpa library bersama baru).
- **`alokasi_kalibrasi` meniru perilaku `alokasi` Batch 1** (empat endpoint kembar): `get_alokasi_detail` memvalidasi `id` (kosong/non-scalar → `status 0`, `invalid_id`; dulu notice/query tanpa filter). `save_alokasi` kini butuh `Alokasi.Add` (konsisten dengan upload kalibrasi), memvalidasi `id`, tidak menulis bila tidak ada pilihan baru (`no_change`; dulu `update_batch([])` error CI), memakai `trans_begin` + `update_batch` + `trans_status` + `trans_commit()` yang diperiksa dengan rollback, dan memanggil `update_alokasi_header` hanya setelah commit berhasil (reason `begin_failed/write_failed/commit_failed`). `get_jenis_bank` untuk bank yang tidak ada mengembalikan `{"jenis_bank":null}` dan audit `not_found` (dulu error baca indeks null). `get_alokasi` mencatat `row_count`: `Alokasi_kalibrasi_model::get_alokasi()` kini mengembalikan jumlah baris halaman (output JSON tidak berubah). Opsi dropdown kalibrasi (status 1–6) tidak disentuh.
- **Penampung (kasbon, mutasi):** hanya baca, izin tetap `Alokasi_Pengembalian_Kasbon.View` / `Alokasi_Mutasi.View` (terdaftar oleh migrasi 005; tidak ada migrasi baru). `index`: gagal baca bank dicatat `query_failed` sebelum `show_error` (yang mengakhiri request); sukses dicatat setelah render. `get_alokasi`: `InvalidArgumentException` → `invalid_input` (HTTP 400 dipertahankan), `RuntimeException` → `query_failed` (HTTP 500 dipertahankan), sukses → `row_count` dari `data`. Respons JSON dan header tidak berubah.
- Tes lama `alokasi/tests/Penampung_test.php` diberi fungsi fixture `has_permission()` (mengikuti `auth->allowed`) karena controller kini memanggilnya; asersi tidak dilemahkan.

## Pengujian

PHP 8.5.12 XAMPP (`C:\xampp\php\php.exe`). Tanpa browser dan DB bisnis.

- `alokasi_kalibrasi/tests/Batch3_audit_test.php`: **RED** 0 event terhadap controller sebelum perubahan, **GREEN 37 skenario** (baca sukses/ditolak/query gagal/writer audit gagal-throw, `id` tidak valid, bank tidak ditemukan, `row_count`, save sukses dan urutan `begin→update_batch→commit→header`, izin `Alokasi.Add` wajib dan View tidak cukup/tidak perlu, tanpa pilihan tidak menulis, begin/update/status/commit gagal dengan rollback dan tanpa `update_alokasi_header`).
- `alokasi/tests/Penampung_audit_test.php` (data-driven, kasbon + mutasi): **RED** 0 event, **GREEN 22 skenario** (index sukses/ditolak/bank gagal dicatat sebelum `show_error`/writer gagal-throw; get_alokasi sukses, ditolak, 400, 500, writer gagal-throw; kode jenis 3/4 diteruskan; izin yang dipanggil sesuai modul).
- Regresi terarah PASS: `alokasi` Batch1 80, Batch2 98, Parser, Manual_insert, View_contract, Penampung 97 (setelah perbaikan fixture), `Penampung_client_test.js`; `alokasi_kalibrasi` Batch2 20; `audit_trail` Auth/Controller/Legacy/Logger/Menu/Query/Recorder; `penerimaan_uang` Batch1 36/Batch2 62; `penerimaan_pph_23` Batch3 17/Transaction 30. `php -l` delapan file dan `git diff --check` bersih (hanya peringatan LF/CRLF bawaan git).
- Tidak dijalankan: `audit_trail/Integration_test.php`, `Penampung_menu_test.php`, `Unlocated_process_test.php` (butuh MySQL lokal), browser, DB live, `get_alokasi` model kalibrasi dengan DB nyata.

## Risiko dan TODO

- `save_alokasi` kalibrasi kini butuh `Alokasi.Add`: migrasi `006_grant_alokasi_add_manage_delete.sql` belum dijalankan, jadi user non-admin tanpa izin itu ditolak sampai migrasi/grant dilakukan.
- Parser upload kalibrasi tetap tanpa validasi per baris (task terpisah).
- Dua modul penampung sisa (`alokasi_transaksi_bank`, `alokasi_pembayaran`) belum diinstrumentasi (batch 4).
