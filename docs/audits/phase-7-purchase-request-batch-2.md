# Fase 7 batch 2 — purchase_request (10 endpoint cetak, penawaran, lookup)

Tanggal: 15 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 20/138 endpoint (`purchase_request` 20/52). Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.

| Jenis | Endpoint | Izin |
| --- | --- | --- |
| Cetak | PrintHeader1, PrintHeader (PDF) | `List_Outstanding_PR.Manage` (sudah ada) |
| Cetak | PrintH2 (PDF) | `List_Outstanding_PR.View` (baru; sebelumnya tanpa izin) |
| Halaman | viewPenawaran, addPenawaran, index_approval, viewBentuk | `List_Outstanding_PR.View` |
| Lookup AJAX (GET) | AddMaterial, CariBentuk, CariIdBentuk | `List_Outstanding_PR.View` (baru; sebelumnya tanpa izin) |

## Perubahan dan keputusan

- Pola batch 1: method asli menjadi `private render*` dengan isi sama; method publik memanggil `auditedPage()`. Metadata hanya `id`, `row_count`, `reason`, `outcome`. Recorder/logger bersama tidak diubah. `auditedPage` kini menerima opsi `permission` (cetak penawaran memakai Manage) dan `ajax`.
- **Izin:** `PrintH2` sebelumnya tanpa izin (baris `restrict` Manage di-comment); dipasang View sesuai keputusan "baca = View". `AddMaterial`, `CariBentuk`, `CariIdBentuk` kini butuh View. Tidak ada nama izin baru, jadi tidak ada migrasi. Catatan dampak: ketiganya dipanggil juga dari view modul lain (`approval_po`, `approval_non_po`, `purchase_order`, `incoming`); user di halaman itu kini butuh `List_Outstanding_PR.View` untuk baris material dan lookup bentuk.
- **Lookup AJAX:** input divalidasi (`jumlah` dan `id` hanya angka, maks. 6 digit; `idmaterial` scalar tidak kosong, maks. 64 karakter). Input tidak valid menghasilkan HTTP 400 dan kategori/bentuk tidak ditemukan HTTP 404, **tanpa body**, supaya halaman error tidak ter-append ke tabel oleh `$.append(html)`. Sebelumnya `jumlah` non-angka menyebabkan TypeError PHP 8 dan kategori yang tidak ada menyebabkan error indeks array. `idmaterial` di-bind pada `CariBentuk`/`CariIdBentuk` (sebelumnya digabung ke SQL). Nama material, kode, supplier, dan bentuk di-escape dengan `htmlspecialchars`; markup keluaran tidak berubah.
- **Cetak:** header kosong pada `PrintHeader1`, `PrintHeader`, dan `PrintH2` kini 404 setelah event dicatat (sebelumnya PDF/halaman kosong atau error). `PrintH2` mem-bind ID di dua query. Buffer output yang dibuka `PrintHeader`/`PrintH2` ditutup bila terjadi exception (sebelumnya tertinggal terbuka); dilakukan generik di `auditedPage` dengan menutup hanya buffer yang dibuka render.
- **`viewBentuk` rusak sejak awal:** memakai `$this->Bentuk_model` yang tidak dimuat dan tidak ada di repo mana pun (hanya salinan `incoming` yang memanggilnya), jadi selalu fatal. Tidak dipanggil view mana pun. Perilaku tidak diubah; kegagalan kini tercatat sebagai event gagal (`exception`) lalu diteruskan.
- Alasan kegagalan: `Error` PHP (mis. pemanggilan method pada null) dicatat `exception`, kegagalan lain (DB) `query_failed`; berlaku juga untuk endpoint batch 1.
- Tidak diubah: pemanggilan `ob_clean()` di awal `PrintHeader`/`PrintH2`, `CariSupplier` (batch 3), tipe `Output('I')` PDF.

## Pengujian

PHP 8.5.12 XAMPP. Tanpa browser dan DB bisnis. `HTML2PDF` dipalsukan lewat direktori sementara (`./assets/html2pdf/...` relatif terhadap cwd).

- `purchase_request/tests/Batch2_audit_test.php`: **RED** (0 event) terhadap controller sebelum perubahan, **GREEN 68 skenario**: keenam halaman/cetak sukses, izin ditolak sebelum query (izin yang tepat per endpoint), query gagal diaudit dan diteruskan, writer audit gagal/throw tidak mengubah keluaran, `row_count`, 404 data tidak ada tanpa PDF, bind ID `PrintH2` pada dua query, `viewBentuk` dengan dan tanpa model, tiga lookup AJAX (sukses, izin, query gagal, input tidak valid 400 tanpa query, tidak ditemukan 404 tanpa body, bind `idmaterial`, keluaran di-escape, nomor baris `tr_3`), keseimbangan output buffer, tanpa kebocoran data pribadi atau SQL.
- Regresi PASS: `purchase_request` Batch1 58; `audit_trail` Recorder, Logger, Legacy, Auth, Controller, Menu, Query; `alokasi` Batch1 80; `alokasi_kalibrasi` Batch3 37; `Penampung_audit_test` 44. `php -l` dan `git diff --check` bersih. Drift manifest: 52 method rutable cocok (nama, baris, 20 wrapper audit, SHA-256).
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live, pembuatan PDF nyata.

## Risiko dan TODO

- User di halaman `approval_po`, `approval_non_po`, `purchase_order`, dan `incoming` yang menambah baris material tanpa `List_Outstanding_PR.View` kini mendapat 403/redirect pada panggilan AJAX. Periksa grup yang memakai halaman itu sebelum rilis, atau tentukan grant tambahan.
- 32 endpoint `purchase_request` sisa belum diinstrumentasi (termasuk `CariSupplier`, `HitungTwight`, dan lookup lain tanpa izin yang kemungkinan punya pola SQL/HTML yang sama).
- `Bentuk_model` tidak ada, sehingga `viewBentuk` tetap gagal sampai keputusan terpisah (hapus atau perbaiki).
