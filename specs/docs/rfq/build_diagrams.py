"""Generator ERD & flow RFQ (Metode Pembelian → RFQ → Perbandingan → Approval Pemilihan → Create PO), PO-R-48..78.

Helper dan style dipakai ulang dari ../expense-report-pajak/build_diagrams.py
(pola sama dengan ../pembatalan-invoice/build_diagrams.py). Jalankan: py specs/docs/rfq/build_diagrams.py
"""
import importlib.util
from pathlib import Path

HERE = Path(__file__).resolve().parent
_spec = importlib.util.spec_from_file_location("gen", HERE.parent / "expense-report-pajak" / "build_diagrams.py")
g = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(g)
cell, edge, doc, entity = g.cell, g.edge, g.doc, g.entity
NEWENT = g.ENT + "dashed=1;strokeColor=#D79B00;fillColor=#FFE6CC;fontColor=#994C00;"
rel = lambda a, b: g.REL + f"startArrow={a};endArrow={b};strokeColor=#555555;"


def build_erd():
    c = [cell("title", '<b>ERD RFQ &amp; Master Supplier (to-be, PO-R-48..78)</b><br><font style="font-size:11px">Tabel bergaris putus oranye = usulan baru / kolom baru (nama tabel usulan, ditentukan IT). '
              'Sistem sekarang: modul metode_pembelian (tran_pr_detail.checklist untuk RFQ, tran_rfq_header / tran_rfq_detail, perbandingan) dan new_supplier. RFQ tidak membentuk jurnal.</font>',
              g.TITLE, 40, 10, 1500, 50)]
    c += entity("pr", "PR header Dept / Stok / Asset  (ada)", g.ENT_GREY, 40, 100, 330, [
        ("pk", "id", "int"), ("", "no_pr", "PRN… / PR… / PRA…"), ("", "jenis PR", "Departemen · Stok · Asset"), ("", "qty / harga PR", ""),
        ("", "metode_pembelian", "1 PO·2 NON PO·3 Cash"), ("", "tracking", "tr_tracking_pembelian"), ("", "qty_po (done)", "qty sudah jadi PO")])
    c += entity("rq", "tr_rfq  (header)", NEWENT, 450, 100, 330, [
        ("pk", "id", "int"), ("uk", "no_rfq", "RFQ-YYMM-NNN"), ("", "tgl / keterangan", ""), ("", "jenis_pr", "1 RFQ = 1 jenis PR"),
        ("", "status", "6 status (prosedur C)"),
        ("", "closed / closed_at", "tutup"), ("", "alasan_pilih / pic_rfq", "wajib"), ("", "created_by", "Purchasing")])
    c += entity("ri", "tr_rfq_item", NEWENT, 450, 390, 330, [
        ("pk", "id", "int"), ("fk", "id_rfq", ""), ("fk", "id_pr_detail", "item PR (metode po)"), ("", "qty / unit / harga_pr", ""),
        ("", "spesifikasi_diminta", "default deskripsi PR"), ("fk", "id_supplier_pemenang", "per item")])
    c += entity("rs", "tr_rfq_supplier", NEWENT, 860, 100, 330, [
        ("pk", "id", "int"), ("fk", "id_rfq", ""), ("fk", "id_supplier", "new_supplier.id"), ("", "sub_no", "-001, -002 (Print / Email)"),
        ("", "status", "Menunggu · Dicatat · Tidak"), ("", "alasan_tidak_menawar", ""), ("", "top / lead_time / berlaku_sd", ""),
        ("", "file_penawaran", "pdf / jpg / png"), ("", "ongkir / link / screenshot", "e-commerce"), ("", "email_log", "riwayat kirim")])
    c += entity("rp", "tr_rfq_harga  (harga per item)", NEWENT, 860, 470, 330, [
        ("pk", "id", "int"), ("fk", "id_rfq_supplier", ""), ("fk", "id_rfq_item", ""), ("", "harga_satuan", "dicatat Purchasing"), ("", "spesifikasi_ditawarkan", "opsional")])
    c += entity("ra", "tr_rfq_approval_log", NEWENT, 450, 640, 330, [
        ("pk", "id", "int"), ("fk", "id_rfq", ""), ("", "aksi", "Ajukan · Setuju · Ubah · Tolak"),
        ("", "pemenang_awal", "usulan Purchasing"), ("", "alasan", "wajib untuk ubah / tolak"), ("", "user / at", "Management / Direktur")])
    c += entity("sp", "new_supplier  (ada + kolom baru)", g.ENT_BLUE, 1270, 100, 300, [
        ("pk", "id / kode", "SUP-NNN"), ("", "nama / alamat / email 1–3", ""), ("", "jenis", "BARU  vendor · ecom (1 E-COMMERCE)"),
        ("", "pkp / npwp", "BARU  PPN ikut PKP"), ("", "aktif", "BARU  hanya aktif di RFQ / PO"), ("", "telp / cp", "")])
    c += entity("sr", "supplier_rekening", NEWENT, 1270, 340, 300, [
        ("pk", "id", "int"), ("fk", "id_supplier", ""), ("", "bank / no_rek / atas_nama", ""), ("", "utama", "1 per supplier")])
    c += entity("sn", "supplier_penilaian", NEWENT, 1270, 500, 300, [
        ("pk", "id", "int"), ("fk", "id_supplier", ""), ("", "skor", "1–5"), ("", "catatan", "wajib"), ("fk", "no_po", "opsional"), ("", "user / at", "Purchasing")])
    c += entity("po", "tran_po_header  (ada)", g.ENT_GREY, 40, 400, 330, [
        ("pk", "no_po", ""), ("fk", "id_rfq", "BARU  sumber RFQ"), ("fk", "id_supplier", "pemenang"), ("", "alasan_tunjuk_langsung", "BARU")])
    c += [edge("e1", "pr", "ri", rel("ERmandOne", "ERzeroToMany") + "exitX=1;exitY=0.7;exitDx=0;exitDy=0;entryX=0;entryY=0.3;entryDx=0;entryDy=0;", "", [(395, 247), (395, 445)]),
          edge("e2", "rq", "ri", rel("ERmandOne", "ERoneToMany"), "id_rfq"),
          edge("e3", "rq", "rs", rel("ERmandOne", "ERoneToMany"), "id_rfq"),
          edge("e4", "rs", "rp", rel("ERmandOne", "ERzeroToMany"), ""),
          edge("e5", "ri", "rp", rel("ERmandOne", "ERzeroToMany"), "id_rfq_item"),
          edge("e6", "rq", "ra", rel("ERmandOne", "ERzeroToMany") + "exitX=0;exitY=1;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;", "", [(435, 380), (435, 700)]),
          edge("e7", "sp", "rs", rel("ERmandOne", "ERzeroToMany"), "id_supplier"),
          edge("e8", "sp", "sr", rel("ERmandOne", "ERoneToMany"), ""),
          edge("e9", "sp", "sn", rel("ERmandOne", "ERzeroToMany") + "exitX=1;exitY=0.8;exitDx=0;exitDy=0;entryX=1;entryY=0.5;entryDx=0;entryDy=0;", "", [(1600, 300), (1600, 560)]),
          edge("e10", "rq", "po", rel("ERzeroToOne", "ERzeroToMany") + "dashed=1;exitX=0;exitY=0.92;exitDx=0;exitDy=0;entryX=1;entryY=0.3;entryDx=0;entryDy=0;", "", [(415, 312), (415, 432)])]
    c.append(cell("note", "<b>Aturan utama</b><br>Hanya PR dengan metode PO (menu Metode Pembelian seperti sistem: PO / NON PO / Cash) yang bisa masuk RFQ / PO; metode tidak bisa diubah setelah disimpan.<br>"
                  "1 RFQ = 1 jenis PR, supplier dipilih sekali untuk semua item; pemenang per item; approver Management / Direktur.<br>"
                  "Harga dicatat Purchasing dari surat penawaran (supplier tidak login). Tanpa RFQ = penunjukan langsung dengan alasan wajib. 1 PO per supplier pemenang (tran_po_header.id_rfq).",
                  g.NOTE, 40, 600, 360, 170))
    (HERE / "erd-rfq.drawio").write_text(doc("erd-rfq", "ERD RFQ", c, 1640, 820), encoding="utf-8")


def build_flow():
    W = 2440
    lanes = [("ln_p", "Purchasing", "#dae8fc"), ("ln_x", "Supplier (di luar sistem)", "#fff2cc"), ("ln_s", "Sistem", "#f5f5f5"), ("ln_a", "Management / Direktur", "#d5e8d4")]
    H = 180
    Y = {k: 40 + i * H for i, (k, _, _) in enumerate(lanes)}
    c = [cell(k, n, g.LANE.format(c=col), 0, Y[k], W, H) for k, n, col in lanes]
    c += [cell("ph1", "0. Metode pembelian", g.PHASE, 40, 2, 420, 30), cell("ph2", "1. RFQ (minta & catat harga)", g.PHASE, 480, 2, 900, 30),
          cell("ph3", "2. Perbandingan & approval", g.PHASE, 1400, 2, 680, 30), cell("ph4", "3. Ke PO", g.PHASE, 2100, 2, 320, 30)]
    NEW = g.NEW

    def box(i, t, st, lane, x, row=0, w=170, h=64):
        return cell(i, t, st, x, Y[lane] + (22 if row == 0 else 100), w, h)
    P, X, S, A = "ln_p", "ln_x", "ln_s", "ln_a"
    c += [cell("st", "PR disetujui", g.EV_START, 50, Y[P] + 40, 56, 56),
          box("p0", "<b>Metode Pembelian</b> → Add: PO / NON PO / Cash + Category, centang PR (seperti sistem)", g.T_USER, P, 130, 0, 160),
          cell("gm", "Metode?", g.GW, 320, Y[P] + 30, 90, 80),
          box("s0", "NON PO (Kasbon) / Cash (Direct Payment): proses di menunya, <b>tanpa RFQ</b>", g.T_SYS, S, 280, 0, 170),
          box("p1", "<b>Buat RFQ</b>: pop-up pilih item PR (metode PO, 1 jenis) → supplier dipilih sekali → 1 RFQ", g.T_USER, P, 480, 0, 190, 72),
          box("s1", "Nomor <b>RFQ-YYMM-NNN</b>, sub nomor per supplier; status Menunggu Penawaran", g.T_SYS + NEW, S, 480, 0, 190),
          box("p2", "<b>Print / Email RFQ</b> ke tiap supplier", g.T_USER, P, 700, 0, 150),
          box("x1", "Supplier membalas <b>surat penawaran</b> (email / WA) atau tidak membalas", g.T_USER.replace("#dae8fc", "#fff2cc").replace("#6c8ebf", "#d6b656"), X, 860, 0, 180),
          box("p3", "<b>Catat harga dari supplier</b> (harga, TOP, lead time, file) / <b>Tidak menawar</b>", g.T_USER, P, 910, 0, 190, 72),
          box("p4", "<b>Tutup penawaran</b> (semua supplier berstatus)", g.T_USER, P, 1130, 0, 160),
          box("s2", "Harga terkunci; RFQ pindah ke menu Perbandingan Penawaran", g.T_SYS, S, 1130, 0, 180),
          box("p5", "<b>Bandingkan</b>, pilih pemenang <b>per item</b>, alasan + PIC → Ajukan", g.T_USER, P, 1400, 0, 190, 72),
          cell("ga", "Keputusan", g.GW, 1640, Y[A] + 40, 100, 80),
          box("a1", "<b>Reject</b> (alasan) → kembali ke Perbandingan", g.T_OK, A, 1780, 1, 160, 56),
          box("a2", "<b>Pilih supplier lain</b> per item (alasan); usulan Purchasing tercatat", g.T_OK + NEW, A, 1780, 0, 170, 64),
          box("s3", "Status <b>Disetujui</b>", g.T_SYS, S, 1960, 0, 120, 56),
          box("p6", "<b>Create PO per supplier pemenang</b> (harga, TOP, spesifikasi terisi) → Prosedur PO", g.T_USER, P, 2120, 0, 200, 72),
          box("pd", "Tanpa RFQ: <b>penunjukan langsung</b> di Create PO, alasan wajib", g.T_USER, P, 2120, 1, 200, 64),
          cell("en", "PO dibuat", g.EV_END, 2360, Y[S] + 40, 56, 56),
          cell("nt", "<b>Legenda</b>: garis putus oranye = baru (PO-R-78). Supplier tidak login; Purchasing mencatat harga dari surat penawaran. RFQ tidak membentuk jurnal. Master Supplier &amp; penilaian dikelola Purchasing.",
               g.NOTE_FLOW, 40, Y[A] + 100, 900, 60)]
    E = lambda i, a, b, lab="", extra="", pts=None: edge(i, a, b, g.EDGE + extra, lab, pts)
    c += [E("f1", "st", "p0"), E("f2", "p0", "gm"), E("f3", "gm", "s0", "NON PO / Cash", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;"), E("f4", "gm", "p1", "PO"),
          E("f5", "p1", "s1", "", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;"), E("f6", "s1", "p2", "", "exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;", [(688, Y[S] + 54), (688, Y[P] + 54)]),
          E("f7", "p2", "x1", "", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;", [(775, Y[X] + 54)]), E("f8", "x1", "p3", "", "exitX=0.8;exitY=0;exitDx=0;exitDy=0;entryX=0.5;entryY=1;entryDx=0;entryDy=0;"),
          E("f9", "p3", "p4"), E("f10", "p4", "s2", "", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;"),
          E("f11", "s2", "p5", "", "exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0.5;entryY=1;entryDx=0;entryDy=0;", [(1495, Y[S] + 54)]),
          E("f12", "p5", "ga", "", "exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;", [(1690, Y[P] + 58)]),
          E("f13", "ga", "a1", "Reject", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;"), E("f14", "ga", "a2", "Pilih lain"),
          E("f15", "ga", "s3", "Approve", "exitX=1;exitY=0;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;", [(1760, Y[S] + 50)]),
          E("f16", "a2", "s3", "", "exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0.5;entryY=1;entryDx=0;entryDy=0;", [(2020, Y[A] + 54)]),
          E("f17", "a1", "p5", "", "exitX=0;exitY=0.5;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;", [(1380, Y[A] + 128), (1380, Y[P] + 58)]),
          E("f18", "s3", "p6", "", "exitX=0.5;exitY=0;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;", [(2020, Y[P] + 58)]),
          E("f19", "p6", "en", "", "exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;", [(2388, Y[P] + 58)]),
          E("f20", "pd", "en", "", "exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;", [(2340, Y[P] + 132), (2340, Y[S] + 68)])]
    (HERE / "flow-rfq.drawio").write_text(doc("flow-rfq", "Flow RFQ", c, W + 40, Y[A] + H + 20), encoding="utf-8")


if __name__ == "__main__":
    build_erd()
    build_flow()
    print("ok")
