# Fase 7 batch 5 — purchase_request (10 endpoint tulis)

Tanggal: 15 Desember 2026. Status: selesai lokal. Kumulatif Fase 7: 50/138 endpoint (`purchase_request` 50/52). Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.

| Endpoint | Fungsi | Izin | Dipanggil view |
| --- | --- | --- | --- |
| approval | approve PR (`sts_req_app=1`, `app_req=1`) | `List_Outstanding_PR.View` (baru, sementara) | `index.php`, `index_approval.php` |
| SaveNew | simpan PR baru + detail | Add (sudah) | Add, Addpr, View, `approval_po`, `approval_non_po`, `incoming`, `purchase_order` |
| SaveEdit | edit PR (ganti seluruh detail) | Add (sudah) | `Edit.php` |
| Approved | status PR = 2 | Delete (sudah, dipertahankan) | tidak ada |
| delDetail | soft delete `ms_dimensi` | Delete (sudah) | tidak ada |
| deletePenawaran | hapus `child_penawaran` | Delete (sudah) | tidak ada |
| saveNewPenawaran, saveEditPenawaran, SaveEditHeader | penawaran | Add (sudah) | tidak ada |
| saveEditInventory | master inventori | Add (sudah) | tidak ada (selalu fatal) |

Tidak ada nama izin baru, jadi tidak ada migrasi.

## Perubahan dan keputusan

- Pola batch 4: `auditedWrite` + `run*` dengan transaksi terperiksa (`trans_begin`, penulisan dicek, `trans_status`, `trans_commit()`), rollback pada kegagalan, event dicatat setelah respons. `auditedWrite` kini memakai `response` dari `run*` agar **kontrak JSON lama tiap endpoint dipertahankan** (`{pesan, [code], status}`, pesan sukses/gagal sama, termasuk typo "invenThanks"). Recorder/logger bersama tidak diubah.
- **`approval` (keputusan izin):** sebelumnya tanpa izin; dipasang `List_Outstanding_PR.View` sebagai batas minimum agar user di luar modul PR tidak bisa meng-approve, tanpa berisiko mengunci alur approval yang berjalan (izin Manage belum tentu sudah diberikan ke approver). **Keputusan terbuka:** ketatkan ke Manage setelah grant approver dipastikan. `Approved` tetap `Delete` (izin lama; kemungkinan salah pasang tetapi tidak ada pemanggil, tidak diubah).
- **Validasi dan not-found:** semua endpoint memvalidasi input sebelum membuka transaksi (`invalid_input`, respons `status 0`). Endpoint ubah/hapus memeriksa record ada dulu (`not_found` = `status 0`, tanpa menulis); sebelumnya `UPDATE`/`DELETE` untuk ID yang tidak ada dilaporkan sukses.
- **PHP 8:** `SaveNew`, `SaveEdit`, dan `saveEditInventory` memakai kunci tanpa tanda kutip (`$used[idmaterial]`) yang di PHP 8 melempar `Error` (konstanta tak terdefinisi) dan di PHP 7 hanya notice. `SaveNew`/`SaveEdit` kini memakai kunci bertanda kutip dan `?? null` untuk kolom opsional (`idameter`, `bentuk`, dst.), sehingga berjalan sama di PHP 7.4 dan 8. `saveNewPenawaran`/`saveEditPenawaran`: variabel salah ketik `$noinal = '1'` (sehingga `$nominal` tidak terdefinisi dan pembagian menghasilkan false/DivisionByZeroError) dibetulkan menjadi kurs 1; kurs tidak tersedia atau nol ditolak, bukan dibagi nol; `saveEditPenawaran` mengembalikan `code` = ID (sebelumnya variabel `$id_bentuk` tidak ada).
- **SQL:** kueri kurs, material, dan keberadaan record di-bind. `SaveNew` mencari material di `ms_inventory_category3` memakai kode `new_inventory_4` (kemungkinan tidak ketemu sehingga `nama_material` null); **perilaku lama dipertahankan** (tidak ditolak) dan dicatat sebagai temuan. `SaveEdit` memakai `new_inventory_4` dan kini menolak material tidak dikenal **sebelum** menghapus detail lama (sebelumnya detail terhapus lalu diisi nama kosong).
- **`SaveEdit`/`SaveNew`:** `tanggal` harus tanggal valid (`Y-m-d`, akhiran jam diterima), `requestor` tidak kosong, `dt` array tidak kosong dengan `idmaterial` di tiap baris. Penulisan `UPDATE`/`DELETE` dibatasi ke `no_pr` yang dikirim.
- **`saveEditInventory`:** memanggil `Pr_model::generate_id()` yang tidak ada di model maupun kelas dasar mana pun, sehingga selalu fatal sebelum menulis. Hanya dibungkus (izin Add, kegagalan dicatat `exception`, rollback); tidak dihidupkan karena akan mengaktifkan penulisan master inventori yang selama ini tidak pernah berjalan. Dua saudaranya (`saveEditInventorylama`, `saveEditInventoryOld`) di batch 6 memiliki pola yang sama.
- Tidak diubah: penomoran `generate_code`/`BuatNomor` (MAX tanpa kunci; dua simpan bersamaan bisa menghasilkan nomor sama) dan `created_by`/`created_on` yang ditimpa pada `SaveEdit`.

## Pengujian

PHP 8.5.12 XAMPP **dan PHP 7.4.33** (`scratch/runtime/php74`, `mbstring` dimuat eksplisit karena runtime itu tidak memuatnya otomatis). Tanpa browser dan DB bisnis.

- `purchase_request/tests/Batch5_audit_test.php`: **RED** (0 event) terhadap controller sebelum perubahan, **GREEN 142 skenario**: tiap dari sembilan endpoint aktif: sukses (urutan select/begin/tulis/commit dan kontrak JSON), izin yang tepat ditolak tanpa menulis, writer audit gagal/throw, tiap bentuk input tidak valid tanpa transaksi, record tidak ada tanpa menulis, begin/status/commit gagal dengan rollback, query gagal diaudit dan diteruskan; isi tulisan (header dan detail `SaveNew`, nomor PR dikembalikan, koma dihapus dari angka, kolom opsional null, material di-bind; `SaveEdit` ter-scope ke PR, material dibaca dari `new_inventory_4`, tolak material tidak dikenal, rollback saat hapus detail gagal; kurs 10/30/spot, kurs nol ditolak, jenis kurs lain = 1; `Approved`, `delDetail`, `approval` hanya mengubah record itu); `saveEditInventory` tetap gagal dan tercatat.
- Batch 1-4 tetap PASS di kedua versi PHP. Regresi PHP 8.5 PASS: `audit_trail` Recorder, Logger, Legacy, Auth, Controller, Menu, Query; `alokasi` Batch1 80; `alokasi_kalibrasi` Batch3 37; `Penampung_audit_test` 44. `php -l` (8.5 dan 7.4) bersih. Drift manifest: 52 method rutable cocok (nama, baris, 50 wrapper audit, SHA-256).
- Tidak dijalankan: `audit_trail/Integration_test.php` (butuh MySQL), browser, DB live. Alur simpan PR end-to-end di browser belum dicoba; kontrak JSON dan nama field form dicocokkan dengan view `Add`, `Edit`, `Addpr`.

## Risiko dan TODO

- `approval` hanya View; ketatkan ke Manage setelah grant approver dipastikan (keputusan terbuka).
- `SaveNew` memanggil `generate_code` sebelum transaksi: dua simpan bersamaan dapat menghasilkan `no_pr` yang sama (sudah ada sebelumnya).
- `SaveNew` bisa menyimpan `nama_material` kosong bila `ms_inventory_category3` tidak memuat kode material baru; perlu dikonfirmasi dengan data nyata dan diputuskan apakah lookup dipindah ke `new_inventory_4`.
- Tujuh dari sepuluh endpoint tidak punya pemanggil (kandidat hapus, di luar cakupan).
- 2 endpoint `purchase_request` sisa (`saveEditInventorylama`, `saveEditInventoryOld`) masuk batch 6 bersama 8 endpoint `ros` baca.
