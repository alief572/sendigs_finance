# Fase 7 batch 3 — purchase_request (10 lookup AJAX)

Tanggal: 15 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 30/138 endpoint (`purchase_request` 30/52). Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.

| Endpoint | Dipanggil view | Parameter GET |
| --- | --- | --- |
| CariSupplier | `approval_po`, `approval_non_po`, `incoming` | `idmaterial` (tidak dipakai), `id` (angka) |
| HitungTwight | `purchase_request` Add/Edit, `incoming`, `purchase_order` | `id`, `dt_qty`, `dt_weight` |
| CariKodeproduk | `purchase_request` Add/Edit | `idmaterial`, `id` |
| getemail, getsales, getpic | tidak ada | `id_customer` |
| cari_thickness, cari_density | tidak ada | `id_category3` |
| hitung_komisi | tidak ada | `bottom`, `komisi`, `profit` |
| carimsprofit | tidak ada | `inven1`, `forecast` |

Semua endpoint sebelumnya tanpa pengecekan izin; kini `List_Outstanding_PR.View`. Tidak ada nama izin baru, jadi tidak ada migrasi.

## Perubahan dan keputusan

- Pola batch 2: isi menjadi `private render*`, method publik memanggil `auditedPage()` dengan `ajax`; metadata hanya `row_count`, `reason`, `outcome`. Recorder/logger bersama tidak diubah. Helper baru `paramDigits`, `paramKey`, `paramNumber`, `esc` untuk validasi dan escape.
- **Respons AJAX:** input tidak valid = HTTP 400, data tidak ditemukan = HTTP 404, keduanya tanpa body (agar tidak ter-append ke form). Data kosong yang sah tetap sukses: `getpic` tanpa PIC mengembalikan `<select>` kosong, bukan error.
- **SQL:** tujuh endpoint menyambung nilai GET ke SQL dengan tanda kutip; semuanya kini di-bind (`getemail`, `getsales` dua query, `getpic`, `cari_thickness`, `cari_density`, `CariKodeproduk`, `carimsprofit` dua query). Hasil kosong tidak lagi membaca `$hasil[0]` (warning/Error); menjadi 404.
- **HTML:** nilai dari DB (email, nama sales, PIC, supplier, kode produk, dimensi, density, profit) di-escape; nilai `id` baris hanya angka (maks. 6 digit) sebelum masuk atribut. Markup keluaran tidak berubah.
- **`carimsprofit` selalu gagal di PHP 8:** berisi `$aaa = huhu;` / `$aaa = hihi;` (konstanta tak terdefinisi yang tidak pernah dipakai). Di PHP 7.4 hanya notice, di PHP 8 melempar `Error`. Dua baris mati itu dihapus; cabang profit tidak diubah. Parameter `density`, `thickness`, `width` yang dibaca tetapi tidak dipakai tidak lagi diwajibkan.
- **Angka kosong:** `HitungTwight` dan `hitung_komisi` menganggap string kosong = 0, sesuai perilaku PHP 7 saat user baru mengetik (PHP 8 melempar TypeError untuk string kosong). Nilai bukan angka ditolak 400. Rumus perkalian dan penjumlahan tidak diubah.
- Tidak diubah: `cari_inven1` dan lookup inventori (batch 4), `View`/`Approved` dan penulis (batch 5), isi tabel `master_supplier` dikirim penuh oleh `CariSupplier` (perilaku lama).

## Pengujian

PHP 8.5.12 XAMPP. Tanpa browser dan DB bisnis.

- `purchase_request/tests/Batch3_audit_test.php`: **RED** (0 event) terhadap controller sebelum perubahan, **GREEN 98 skenario**: sukses, izin View ditolak sebelum query, tiap bentuk input tidak valid (400, tanpa query), data tidak ada 404 tanpa body, query gagal diaudit dan diteruskan, writer audit gagal/throw tidak mengubah keluaran, bind input injeksi pada tujuh endpoint, keluaran ter-escape, perhitungan (`2 x 1.5 = 3`, qty kosong = 0, komisi 100/10/5 = 115), `getpic` kosong, `getsales` tanpa karyawan 404, dan dua cabang tingkat profit `carimsprofit`.
- Regresi PASS: `purchase_request` Batch1 58 dan Batch2 68; `audit_trail` Recorder, Logger, Legacy, Auth, Controller, Menu, Query; `alokasi` Batch1 80; `alokasi_kalibrasi` Batch3 37; `Penampung_audit_test` 44. `php -l` dan `git diff --check` bersih. Drift manifest: 52 method rutable cocok (nama, baris, 30 wrapper audit, SHA-256).
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live.

## Risiko dan TODO

- `HitungTwight` kini 400 untuk nilai yang bukan angka, mis. `1,000` dari input ber-format ribuan (view `Add/Edit/Addpr` memakai `type=number`, jadi tidak terjadi di jalur normal; periksa bila ada input ber-autoNumeric yang mengirim koma).
- User di halaman `approval_po`, `approval_non_po`, `purchase_order`, dan `incoming` yang memakai `CariSupplier`/`HitungTwight` kini butuh `List_Outstanding_PR.View` (lihat risiko batch 2).
- Tujuh endpoint tanpa pemanggil (`getemail`, `getsales`, `getpic`, `cari_thickness`, `cari_density`, `hitung_komisi`, `carimsprofit`) kemungkinan sisa modul penawaran lama; kandidat dihapus pada task terpisah.
- 22 endpoint `purchase_request` sisa (batch 4-6) belum diinstrumentasi.
