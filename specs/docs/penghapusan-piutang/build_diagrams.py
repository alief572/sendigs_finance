"""Generator ERD & flow Penghapusan Piutang (PH-R-01..03).

Helper dan style dipakai ulang dari ../expense-report-pajak/build_diagrams.py
(style asal: pembayaran-periodik/*.drawio). Jalankan: py specs/docs/penghapusan-piutang/build_diagrams.py
"""
import importlib.util
from pathlib import Path

HERE = Path(__file__).resolve().parent
_spec = importlib.util.spec_from_file_location("gen", HERE.parent / "expense-report-pajak" / "build_diagrams.py")
g = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(g)
cell, edge, doc, entity = g.cell, g.edge, g.doc, g.entity


def build_erd():
    c = [cell("title", '<b>ERD Penghapusan Piutang (to-be, PH-R-01..03)</b><br><font style="font-size:11px">DB: DBERP (db_sendigs_ss); kons_tr_company di DB consultant; coa_master di DB accounting company. '
              'Tabel tr_penghapusan_piutang_* = usulan baru (nama mengikuti gaya tr_*). Kolom tr_invoicing / tr_jurnal dari kode origin/development (invoicing, jurnal_all).</font>',
              g.TITLE, 40, 10, 1460, 50)]
    c += entity("wo", "tr_penghapusan_piutang  (BARU · header)", g.ENT + "dashed=1;strokeColor=#D79B00;fillColor=#FFE6CC;fontColor=#994C00;", 420, 90, 330, [
        ("pk", "id", "int"), ("uk", "no_doc", "varchar  NNNNN/WO/{romawi}/{yy}"), ("", "tgl_pengajuan", "date"),
        ("fk", "id_company", "int  1 pengajuan = 1 company"), ("", "nm_customer", "varchar"), ("fk", "coa_biaya", "varchar"),
        ("", "keterangan", "text  (opsional)"), ("", "total", "decimal(15,2)"), ("", "status", "PENDING · REVISI · APPROVED"),
        ("", "revision_note", "text"), ("", "created_by / created_at", "varchar / datetime"),
        ("", "approved_by / approved_at", "varchar / datetime"), ("", "no_jurnal", "varchar  NNNNN-AJV-{romawi}-{yy}"),
        ("", "request_token / payload_hash", "varchar  (idempoten)")])
    c += entity("wd", "tr_penghapusan_piutang_detail  (BARU)", g.ENT + "dashed=1;strokeColor=#D79B00;fillColor=#FFE6CC;fontColor=#994C00;", 840, 90, 300, [
        ("pk", "id", "int"), ("fk", "id_header", "int"), ("fk", "id_invoice", "= tr_invoicing.id"), ("", "no_invoice", "varchar"),
        ("", "saldo_before", "decimal  saldo_piutang saat diajukan")])
    c += entity("wf", "tr_penghapusan_piutang_file  (BARU)", g.ENT + "dashed=1;strokeColor=#D79B00;fillColor=#FFE6CC;fontColor=#994C00;", 420, 470, 330, [
        ("pk", "id", "int"), ("fk", "id_header", "int"), ("", "file_name / file_path", "varchar  PDF/JPG/PNG ≤ 5 MB"), ("", "uploaded_by / uploaded_at", "varchar / datetime")])
    c += entity("wl", "tr_penghapusan_piutang_log  (BARU)", g.ENT + "dashed=1;strokeColor=#D79B00;fillColor=#FFE6CC;fontColor=#994C00;", 420, 610, 330, [
        ("pk", "id", "int"), ("fk", "id_header", "int"), ("", "aksi", "Diajukan · Direvisi · Dikembalikan · Disetujui"), ("", "catatan", "text"), ("", "user / created_at", "varchar / datetime")])
    c += entity("iv", "tr_invoicing  (ada)", g.ENT_BLUE, 840, 290, 300, [
        ("pk", "id", "varchar"), ("", "no_invoice", "varchar"), ("", "tanggal_invoice", "date"), ("", "nm_customer", "varchar"),
        ("", "consulting_company_id / id_penawaran", "→ company"), ("", "total_akhir_jurnal", "decimal  nilai invoice"),
        ("", "saldo_piutang", "decimal  → 0 saat Approve"), ("", "sts_close", "close manual (Follow Up)")])
    c += entity("co", "kons_tr_company  (DB consultant)", g.ENT_GREY, 40, 90, 280, [("pk", "id", "int  7 STM · 4 VUCA · 3 SUSTAIN"), ("", "nm_company", "varchar")])
    c += entity("coa", "coa_master  (DB accounting company)", g.ENT_GREY, 40, 230, 280, [("pk", "no_perkiraan", "varchar  COA biaya, 1102-01-01"), ("", "nama", "varchar")])
    c += entity("jr", "tr_jurnal  (staging Jurnal All)", g.ENT_PURP, 1220, 90, 300, [
        ("pk", "id", "int"), ("", "no_jurnal", "varchar  NNNNN-AJV-…"), ("", "tgl_jurnal", "date = tgl_pengajuan"), ("fk", "coa", "varchar"),
        ("", "id_company / nm_company", "int / varchar"), ("", "debit / kredit", "decimal"), ("", "keterangan", "text"), ("", "sts", "0 Pending · posted"),
        ("fk", "no_transaksi", "= tr_penghapusan_piutang.no_doc"), ("", "jenis_transaksi", "'Penghapusan Piutang'  (tab Invoicing)")])
    rel = lambda a, b: g.REL + f"startArrow={a};endArrow={b};strokeColor=#555555;"
    c += [edge("r1", "wo", "wd", rel("ERmandOne", "ERoneToMany"), "id_header"),
          edge("r2", "iv", "wd", rel("ERmandOne", "ERzeroToMany"), "id_invoice"),
          edge("r3", "wo", "wf", rel("ERmandOne", "ERzeroToMany"), "id_header"),
          edge("r4", "co", "wo", rel("ERmandOne", "ERzeroToMany"), "id_company"),
          edge("r5", "coa", "wo", rel("ERmandOne", "ERzeroToMany"), "coa_biaya"),
          edge("r6", "wo", "jr", rel("ERmandOne", "ERzeroToOne") + "dashed=1;exitX=0.5;exitY=0;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;", "no_transaksi (saat Approve)", [(585, 74), (1370, 74)]),
          edge("r7", "wo", "wl", rel("ERmandOne", "ERoneToMany") + "exitX=0;exitY=0.9;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;", "id_header", [(390, 460), (390, 708)])]
    c.append(cell("note", "<b>Aturan utama</b><br>Nilai dihapus per invoice = saldo_piutang (saldo_before), tanpa bank / PPN / PPh.<br>"
                  "Invoice terkunci bila ada di detail pengajuan berstatus ≠ APPROVED (cek di Penerimaan Piutang, Alokasi, Bukti Potong PPh).<br>"
                  "Approve: cek saldo_piutang = saldo_before, lalu tr_jurnal Dr COA biaya / Cr 1102-01-01 per invoice, saldo_piutang = 0. sts_close tidak diubah.<br>"
                  "Jurnal_all_model::SOURCES['INV'] + 'Penghapusan Piutang'; filter Kategori Transaksi di tab Invoicing.", g.NOTE, 840, 560, 680, 120))
    (HERE / "erd-penghapusan-piutang.drawio").write_text(doc("erd-penghapusan-piutang", "ERD Penghapusan Piutang", c, 1560, 800), encoding="utf-8")


def build_flow():
    W = 2600
    lanes = [("ln_f", "Finance (pengaju)", "#dae8fc"), ("ln_s", "Sistem", "#f5f5f5"), ("ln_a", "Approver (belum ditentukan)", "#d5e8d4"), ("ln_c", "Accounting / Finance (lanjutan)", "#e1d5e7")]
    H = 190
    Y = {k: 40 + i * H for i, (k, _, _) in enumerate(lanes)}
    c = [cell(k, n, g.LANE.format(c=col), 0, Y[k], W, H) for k, n, col in lanes]
    c += [cell("ph1", "1. Pengajuan", g.PHASE, 40, 2, 1020, 30), cell("ph2", "2. Approval", g.PHASE, 1080, 2, 780, 30), cell("ph3", "3. Jurnal & lanjutan", g.PHASE, 1880, 2, 700, 30)]
    NEW = g.NEW
    def box(i, t, st, lane, x, row=0, w=170, h=64):
        return cell(i, t, st, x, Y[lane] + (24 if row == 0 else 106), w, h)
    F, S, A, C = "ln_f", "ln_s", "ln_a", "ln_c"
    c += [cell("st", "Mulai", g.EV_START, 60, Y[F] + 40, 40, 40),
          box("f1", "<b>Pengajuan Baru</b>: tanggal, <b>company</b>, customer (bersisa di company itu)", g.T_USER + NEW, F, 130),
          box("f2", "Pilih invoice (cari / pilih semua). Nilai = seluruh <b>saldo_piutang</b>", g.T_USER, F, 340),
          box("f3", "Pilih 1 COA biaya; keterangan & lampiran opsional; cek preview jurnal", g.T_USER, F, 550),
          box("f4", "Ajukan / Simpan Revisi / Ajukan Ulang", g.T_USER, F, 760, 0, 150),
          box("s1", "Validasi: company &amp; customer sama, saldo &gt; 0, invoice tidak terkunci. Nomor <b>NNNNN/WO/…</b>; status <b>Menunggu Approval</b>; invoice dikunci (Penerimaan, Alokasi, Bukti Potong)", g.T_SYS + NEW, S, 900, 0, 260, 84),
          cell("ga", "Review", g.GW, 1220, Y[A] + 30, 100, 80),
          box("a2", "<b>Kembalikan untuk Revisi</b> (alasan wajib)", g.T_OK, A, 1380, 1, 170, 56),
          box("s2", "Status <b>Perlu Revisi</b>; invoice tetap dikunci", g.T_SYS, S, 1380, 1, 170, 56),
          box("f5", "<b>Revisi</b>: invoice / COA / keterangan / lampiran (tanggal, company, customer terkunci)", g.T_USER, F, 1380, 1, 190, 64),
          cell("gs", "saldo_piutang = saldo_before?", g.GW, 1600, Y[S] + 30, 130, 90),
          box("s3", "Jurnal ke <b>tr_jurnal</b> (Pending, AJV, jenis Penghapusan Piutang): Dr COA biaya / Cr 1102-01-01 per invoice; <b>saldo_piutang = 0</b>; status Disetujui", g.T_SYS + NEW, S, 1900, 0, 250, 84),
          box("sx", "Approve ditolak (sebut invoice yang saldonya berubah)", g.T_SYS, S, 1745, 1, 140, 64),
          box("c1", "<b>Posting</b> di Jurnal All tab Invoicing (filter Kategori Transaksi = Penghapusan Piutang)", g.T_FIN + NEW, C, 1900, 0, 220),
          box("c2", "<b>Close</b> invoice manual di Follow Up Piutang", g.T_FIN, C, 2170, 0, 170),
          box("c3", "<b>Export Excel</b> pengajuan Disetujui (sesuai filter)", g.T_FIN + NEW, C, 2170, 1, 170, 56),
          cell("en", "Selesai", g.EV_END, 2420, Y[C] + 34, 44, 44),
          cell("nt", "<b>Legenda</b>: kotak bergaris putus oranye = baru / berbeda dari SISCAL. Tidak ada pembatalan. Pengaju tidak boleh me-review pengajuannya sendiri. Semua aksi daftar lewat gear (⚙).",
               g.NOTE_FLOW, 40, Y[C] + 110, 900, 60)]
    E = lambda i, a, b, lab="", extra="", pts=None: edge(i, a, b, g.EDGE + extra, lab, pts)
    c += [E("e1", "st", "f1"), E("e2", "f1", "f2"), E("e3", "f2", "f3"), E("e4", "f3", "f4"), E("e5", "f4", "s1"), E("e6", "s1", "ga"),
          E("e7", "ga", "a2", "Kembalikan"), E("e8", "a2", "s2"), E("e9", "s2", "f5"),
          E("e10", "f5", "f4", "Ajukan Ulang", "exitX=0.5;exitY=0;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;", [(1475, Y[F] + 12), (835, Y[F] + 12)]),
          E("e11", "ga", "gs", "Approve", "exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0.5;entryY=1;entryDx=0;entryDy=0;", [(1665, Y[A] + 70)]),
          E("e12", "gs", "s3", "Ya"), E("e13", "gs", "sx", "Tidak", "exitX=0.75;exitY=0.75;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;"),
          E("e14", "s3", "c1"), E("e15", "c1", "c2"), E("e16", "c2", "en"), E("e17", "c3", "en")]
    (HERE / "flow-penghapusan-piutang.drawio").write_text(doc("flow-penghapusan-piutang", "Flow Penghapusan Piutang", c, W + 40, Y[C] + H + 20), encoding="utf-8")


if __name__ == "__main__":
    build_erd()
    build_flow()
    print("ok")
