# Audit Trail Fase 8 batch 16 — `purchase_order/purchase_request` penulis (16 Desember 2026)

## Cakupan (10)
| Endpoint | Izin (tidak berubah) | Keadaan |
|---|---|---|
| `delDetail`, `Approved`, `deletePenawaran` | `PR.Delete` | berfungsi |
| `saveNewPenawaran`, `SaveEditHeader`, `saveEditPenawaran` | `PR.Add` | berfungsi |
| `SaveNew` | `PR.Add` | selalu fatal: `Pr_model::generate_code($tgl)` dipanggil tanpa argumen |
| `saveEditInventory`, `saveEditInventorylama`, `saveEditInventoryOld` | `PR.Add` | selalu fatal: `Pr_model::generate_id()` tidak ada |

Dicatat dengan modul `purchase_order/purchase_request` agar tidak tercampur dengan method bernama sama di `Purchase_order`.

## Perubahan perilaku
- Input kosong/berkutip 400 dan data tidak ada 404 (dulu dilaporkan sukses).
- Kurs nol/tidak ada atau harga bukan angka ditolak (dulu error fatal).
- `begin`/`commit` diperiksa; sukses dicatat setelah commit; empat method fatal dibiarkan fatal, tercatat `exception`.

## Pengujian
- `Batch16_audit_test.php`: RED (0 event), lalu GREEN 80 skenario di PHP 8.5.12.
- Enam endpoint yang berfungsi: operasi tulis dan respons identik dengan controller lama.
- DB dan model fixture. PHP 7.4.33, SQL asli, browser tidak diuji.

## Temuan lama (tidak diubah)
- Tidak ditemukan pemanggil dengan URL `purchase_order/purchase_request`; view memakai `purchase_request/...`. Kandidat penghapusan.
- Sekitar 28 method lain di controller ini (baca/cetak/lookup) di luar cakupan Fase 8 dan belum tercatat; sebagian belum berizin.
