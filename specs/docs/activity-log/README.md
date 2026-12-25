# Activity Log (to-be, AL-R-01..03)

Activity Log menampilkan siapa mengubah data apa, kapan, dan nilainya **sebelum → sesudah**. Modul ini **menggantikan Audit Trail** (`application/modules/audit_trail`). Contohnya Activity Log Labmania; permintaan dan keputusan user ada di [`../requests.md`](../requests.md) AL-R-01..03.

## Kenapa bukan ganti tampilan saja

Diperiksa di database lokal pada 25-12-2026 (3.993 baris `logs`; data uji, bukan production):

| Temuan | Akibat |
|---|---|
| Tidak ada baris yang menyimpan nilai sebelum dan sesudah | Isi utama Activity Log Labmania belum tersedia. Titik simpan harus dilengkapi |
| Minimal 84% baris hanya buka halaman atau muat data | Aksi penting tertutup. Aktivitas baca tidak dicatat lagi |
| Nomor dokumen hanya kadang ada, di pesan atau JSON | Perlu kolom nomor dokumen agar riwayat satu dokumen bisa dicari |
| Aksi berupa nama method (`get_data_jurnal`) | Perlu nama aksi yang dipahami user |

Titik pencatatan yang sudah ada (`Module_audit_recorder`, `Audit_endpoint`, `audit_log()`) dipakai lagi.

## Isi folder

| File | Isi |
|---|---|
| `index.html` | Mockup dengan tampilan sistem: Settings › **Activity Log** (filter, daftar, Detail, Export CSV), **Lihat Riwayat** dari Expense / Request Payment / Invoicing, dan *Ringkasan perubahan*. Data yang diubah di menu Finance langsung tercatat. Ganti peran di **Login sebagai** |
| `fr-nfr-activity-log.md` | FR-01..13, NFR-01..09, perubahan data, pemetaan aksi tahap 1, tahapan |
| `test-case.md` | TC-01..12 (mockup dan sistem), TI-01..12 (khusus implementasi) |
| `smoke-test.js` | Smoke test jsdom (39 cek). `node specs/docs/activity-log/smoke-test.js` (set `JSDOM_PATH` bila jsdom tidak terpasang) |
| `erd-activity-log.drawio` | ERD: `logs` (kolom baru), `log_refs` (baru), dan dokumen modul yang dirujuk |
| `flow-activity-log.drawio` | Flow: aksi pengguna sampai tercatat, lalu dibaca di Activity Log |
| `build_diagrams.py` | Generator kedua diagram (`py build_diagrams.py`). Memakai helper dari `../expense-report-pajak/build_diagrams.py` |

## Beda dengan Labmania

| Hal | Labmania | Di sini | Alasan |
|---|---|---|---|
| Login dan aksi gagal | Tidak dicatat | Dicatat, disembunyikan secara default | AL-R-02 (2) |
| Masa simpan | 60 hari | Tetap disimpan, tanpa penghapusan otomatis | AL-R-02 (6), AL-R-03 (2), data keuangan |
| Nomor rekening | Tidak diatur | Hanya 4 digit terakhir | AL-R-02 (4) |
| Satu aksi banyak dokumen | Satu nomor per catatan | Satu catatan, banyak dokumen terkait | Usulan. Satu pengajuan berisi beberapa dokumen |
| Log gagal ditulis | Simpan data ikut batal | Transaksi tetap tersimpan | Usulan. Perilaku pencatat yang ada sekarang |
| Kolom Dibuat / Diubah | Ada di spesifikasi | Belum dibuat | AL-R-02 (5) |

## Peralihan menu (AL-R-04)

**Sudah diganti di development lokal (AL-R-05):** menu Activity Log menggantikan Audit Trail dan `/audit_trail` diarahkan ke `/activity_log`.

Menu Audit Trail baru diganti setelah 5 modul tahap 1 selesai. Sebelum itu Activity Log dibuka lewat URL `/activity_log`, dan catatan modul yang belum dikerjakan ada di pilihan **Log lama**.

## Ditunda (AL-R-03)

**Group Manajemen** ditentukan nanti. Sampai itu diputuskan, hanya Administrator yang bisa membuka Activity Log. Group lain tinggal diberi `Activity_Log.View` di Settings › Permissions, tanpa ubah kode.
