# Fase 6 batch 4 — alokasi_transaksi_bank (2) + alokasi_pembayaran (2) = 4 endpoint

Tanggal: 15 Desember 2026. Status: selesai lokal. Kumulatif Fase 6: **32/32 endpoint** (Fase 6 selesai; lihat [penutupan](phase-6-completion.md)). Rencana: `C:\Users\Febry\.claude\plans\ok-sekarang-buatkan-pla-transient-teapot-of-c4213335-4e9a-4ad4-850d-4ba6205245bb.md`.

| Modul | Endpoint | Izin view | Kode jenis |
| --- | --- | --- | --- |
| alokasi_transaksi_bank | index, get_alokasi | `Alokasi_Transaksi_Bank.View` | 5 |
| alokasi_pembayaran | index, get_alokasi | `Alokasi_Pembayaran.View` | 6 |

## Perubahan dan keputusan

- Pola penampung Batch 3 diterapkan identik (helper `beginAudit/completeAudit/auditRestrict` per controller, allowlist `row_count`, `reason`, `outcome`). `index`: gagal baca bank dicatat `query_failed` sebelum `show_error`, sukses dicatat setelah render. `get_alokasi`: `invalid_input` (HTTP 400), `query_failed` (HTTP 500), sukses mencatat `row_count`. Respons, izin, judul, dan kode jenis sama dengan controller sebelumnya (dibandingkan dengan `git show HEAD:`). Tidak ada migrasi, izin baru, atau perubahan recorder/logger.
- `alokasi/tests/Penampung_audit_test.php` kini selalu mencakup keempat modul penampung (tanpa gerbang batch).

## Pengujian

PHP 8.5.12 XAMPP. Tanpa browser dan DB bisnis.

- `Penampung_audit_test.php`: **RED** (event 0 pada `alokasi_transaksi_bank.index` sebelum implementasi), **GREEN 44 skenario** untuk empat modul. `Penampung_test.php` 97 PASS.
- Penutupan fase: seluruh suite Fase 6 PASS (lihat [penutupan](phase-6-completion.md)); suite audit Fase 4 (plan_tagih 41, actual_plan_tagih 66, approval_invoice_so 21, invoicing 169) PASS; `php -l` empat file bersih.

## Risiko dan TODO

- Menu penampung bergantung pada izin `.View` dari migrasi 005 yang dijalankan manual di tiap lingkungan; live belum diperiksa.
- Lihat daftar risiko Fase 6 di [penutupan](phase-6-completion.md).
