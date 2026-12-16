# Audit Trail Fase 8 batch 14 — `purchase_order_payment` pencarian dan pilihan incoming (16 Desember 2026)

## Cakupan (modul 15/16)
| Endpoint | Izin |
|---|---|
| `search_inc`, `search_dp`, `search_pro`, `search_ret`, `rec_invoice_btn` | `Purchase_Order.View` |
| `check_invoice`, `clear_checked_invoice` | `Purchase_Order.Manage` (mengikuti pola `add_checked_pr` batch 8) |

Tidak ada nama izin baru; tanpa migrasi.

## Perubahan perilaku
- Ketujuhnya sebelumnya tanpa pengecekan izin. **User Receive Invoice yang hanya punya View tidak bisa lagi mencentang incoming.**
- `rec_invoice_btn` menyambung `kode_trans` tersimpan ke SQL: nilai berkutip kini ditolak, dan `check_invoice` hanya menyimpan incoming yang ada.
- Pilihan kosong pada `rec_invoice_btn` 404; supplier tidak valid 400, tidak dikenal (`search_inc`) 404.
- HTML hasil pencarian meng-escape nilai database.
- Penulis bertransaksi terperiksa; `print_r`/`exit` dihapus; sukses dicatat setelah commit.

## Pengujian
- `Batch14_audit_test.php`: RED (0 event), lalu GREEN 69 skenario di PHP 8.5.12; batch 13 PASS. Lint dan diff-check bersih.
- DB, auth, template fixture. PHP 7.4.33, SQL asli, dan browser tidak diuji.

## Temuan lama (tidak diubah)
- **`group_top` tidak konsisten:** daftar awal (`checkbx`) memakai 75/76/98 untuk DP/PRO/RET, tombol Cari (`search_dp/pro/ret`) memakai 76/77/78.
- `search_pro` dan `search_ret` membuat tombol Request Payment dengan `data-tipe="dp"`.
- `search_inc` membaca kolom `no_ipp`/`kode_trans` dari `tr_invoice_po` untuk data yang tidak ditampilkan.
