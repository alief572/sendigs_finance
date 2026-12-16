# Fase 7 batch 1 — purchase_request (10 endpoint halaman baca)

Tanggal: 15 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 10/138 endpoint (`purchase_request` 10/52). Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.

| Modul | Endpoint |
| --- | --- |
| purchase_request | index, add, edit, add_pr, EditHeader, detail, editPenawaran, View, view_asset, View_depart |

## Perubahan dan keputusan

- Pola Fase 6: `Module_audit_recorder` opt-in, satu event per request, metadata dibatasi (`id`, `row_count`, `reason`, `outcome`); tanpa SQL, nama pelanggan, atau data PR lain. Recorder/logger bersama tidak diubah.
- **Struktur:** method asli diubah menjadi `private render*` dengan isi yang sama; method publik baru hanya memanggil `auditedPage()` (begin, izin View, render dalam `try/catch Throwable`, complete). Isi halaman, view, dan data yang dikirim ke template tidak berubah. `index` mencatat `row_count`; method yang menerima ID mencatat `id`.
- **Izin:** `View_depart` sebelumnya tanpa pengecekan izin; kini butuh `List_Outstanding_PR.View` (izin yang sama dengan halaman daftar yang memanggilnya, `views/index.php`). Sembilan endpoint lain sudah memakai View. **Tidak ada nama izin baru, jadi tidak ada migrasi** pada batch ini (rencana awal mengantisipasi migrasi `List_Outstanding_PR.*`; dibatalkan karena Manage/Delete/Add sudah dipakai controller dan hanya dibutuhkan di batch tulis).
- **SQL:** `edit`, `View`, `view_asset`, dan `View_depart` sebelumnya menggabungkan ID dari URL ke string SQL; kini di-bind.
- **Data tidak ditemukan:** `View` dan `view_asset` membaca `$header[0]` tanpa cek; PR yang tidak ada kini menghasilkan event `not_found` lalu HTTP 404 (`show_error`), bukan warning PHP.
- Tidak diubah: komentar kode lama di `index`, typo lama `get_data('mata_uang', 'deleted' . $deleted)` di `add_pr` (filter `deleted` tidak berlaku, perilaku lama dipertahankan), `Bentuk_model` yang tidak dimuat di `viewBentuk` (batch 2).
- Pembagian batch `purchase_request` di manifest diselaraskan ke rencana Fase 7 (batch 1–5 = 50 endpoint, batch 6 = 2 endpoint tulis terakhir); versi manifest lama memuat `PrintHeader` di batch 1 dan tidak memuat `View_depart`.

## Pengujian

PHP 8.5.12 XAMPP (`C:\xampp\php\php.exe`). Tanpa browser dan DB bisnis.

- `purchase_request/tests/Batch1_audit_test.php`: **RED** (0 event) terhadap controller sebelum perubahan, **GREEN 58 skenario**: tiap endpoint sukses (view yang dirender benar), izin ditolak (tanpa akses DB, izin `List_Outstanding_PR.View`), query gagal (event `query_failed`, exception diteruskan, tanpa output), writer audit gagal/throw tidak mengubah halaman; `row_count` index; `not_found` + 404 pada `View`/`view_asset`; bind ID pada empat endpoint; ID tercatat; tanpa kebocoran data pribadi/SQL.
- Regresi PASS: `audit_trail` Recorder, Logger, Legacy, Auth, Controller, Menu, Query; `alokasi` Batch1 80; `alokasi_kalibrasi` Batch3 37; `Penampung_audit_test` 44. `php -l` dan `git diff --check` bersih. Drift manifest: 52 method rutable cocok (nama, baris, 10 wrapper audit, SHA-256).
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live.

## Risiko dan TODO

- `View_depart` kini ditolak untuk user tanpa `List_Outstanding_PR.View`; secara praktis hanya user yang tidak bisa membuka halaman daftar yang terdampak.
- 42 endpoint `purchase_request` lain (termasuk 24 bantu/lookup tanpa izin) belum diinstrumentasi; migrasi izin baru baru diperlukan bila batch berikutnya memperkenalkan nama izin yang belum ada.
- Halaman yang mem-bind ID kini mengembalikan 404 untuk PR yang tidak ada; belum dicoba di browser.
