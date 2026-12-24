"""Generator ERD Jalur PO (Create PO → Incoming → Receive Invoice → Payment), PO-R-06..79.

Helper dan style dipakai ulang dari ../expense-report-pajak/build_diagrams.py
(pola sama dengan ../rfq/build_diagrams.py). Flow / alur PO ada di alur-po-ke-payment.html dan alur-proses-po.xlsx.
Jalankan: py specs/docs/po/build_diagrams.py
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
    c = [cell("title", '<b>ERD Jalur PO (to-be, PO-R-06..79)</b><br><font style="font-size:11px">Abu-abu = tabel sistem sekarang (modul purchase_order / approval_po / purchase_order_payment / incoming). '
              'Oranye putus = tabel / kolom usulan (nama ditentukan IT). RFQ, Master Supplier, rekening, penilaian: lihat ../rfq/erd-rfq.drawio.</font>',
              g.TITLE, 40, 10, 1500, 50)]
    c += entity("ph", "tran_po_header  (ada + kolom baru)", g.ENT_GREY, 420, 90, 340, [
        ("pk", "no_po", "PO-NNN/MP/MM/YYYY"), ("fk", "id_supplier", "new_supplier"), ("fk", "id_rfq", "BARU  sumber RFQ"), ("", "alasan_tunjuk_langsung", "BARU"),
        ("", "jenis_pr", "1 PO = 1 jenis PR"), ("", "mode_pr", "BARU  Penuh · Partial"), ("", "ppn", "ikut PKP supplier"), ("", "rekening_tujuan", "BARU"),
        ("", "status / status1 / status2", "Approval PO"), ("", "closed / close_reason", "tolak bila sisa DP")])
    c += entity("pd", "tran_po_detail  (ada)", g.ENT_GREY, 40, 90, 300, [
        ("pk", "id", ""), ("fk", "no_po", ""), ("fk", "id_pr_detail", "item PR"), ("", "qty / unit_price", "dari harga PR / RFQ"), ("", "jenis", "Barang · Jasa · ONGKIR")])
    c += entity("pf", "po_file  (BARU)", NEWENT, 40, 330, 300, [("pk", "id", ""), ("fk", "no_po", ""), ("", "file", "png / jpg / pdf, multi"), ("", "jenis", "lampiran PO · email log")])
    c += entity("tp", "tr_top_po  (ada)", g.ENT_GREY, 840, 90, 300, [
        ("pk", "id", ""), ("fk", "no_po", ""), ("", "group_top", "75 DP · 76 Progress"), ("", "persen / nilai", "total 100%")])
    c += entity("ih", "incoming  (ada: departemen / stok / asset)", g.ENT_GREY, 420, 420, 340, [
        ("pk", "kode_trans", "TRS…"), ("", "id_supplier", "1 supplier"), ("", "pic / dokumen", "Surat Jalan / BAST"), ("", "tgl", "")])
    c += entity("il", "incoming_po  (BARU · baris per PO)", NEWENT, 420, 600, 340, [
        ("pk", "id", ""), ("fk", "kode_trans", ""), ("fk", "no_po", "PO ber-DP: 1 Incoming 1 PO"), ("", "mode / ke", "Penuh · Partial ke-n"),
        ("", "nilai_diterima", "qty / % / Rp"), ("", "unbill", "sisa belum ditagih"), ("fk", "no_ri", "terisi saat ditagih")])
    c += entity("ri", "purchase_order_payment  (Receive Invoice)", g.ENT_GREY, 840, 300, 330, [
        ("pk", "no_ri", "BARU format RI-YYYY-MM-NNNNNN"), ("", "jenis", "DP · Umum"), ("fk", "id_top", "RI DP: 1 termin"), ("fk", "kode_trans", "RI Umum: tepat 1 Incoming"),
        ("", "no_invoice / faktur", "faktur wajib bila PKP"), ("", "rekening", "")])
    c += entity("rl", "ri_po  (BARU · baris per PO)", NEWENT, 840, 560, 330, [
        ("pk", "id", ""), ("fk", "no_ri", ""), ("fk", "no_po", ""), ("", "nilai / ppn", ""), ("", "mode_potong_dp", "Proporsional · Full"), ("", "potong_dp", "")])
    c += entity("rq", "Request Payment / Payment  (ada)", g.ENT_BLUE, 1250, 300, 300, [
        ("pk", "no_dok", "RI- → PGJ- → BK-"), ("", "kategori", "PO"), ("", "ppn", "terkunci dari RI"), ("", "pph23", "dicentang Finance"), ("", "bank / admin", "Prosedur Pembayaran")])
    c += entity("jr", "tr_jurnal  (Jurnal All)", g.ENT_PURP, 1250, 560, 300, [
        ("pk", "id", ""), ("fk", "no_transaksi", "RI- / TRS- / BK-"), ("fk", "no_po", "jurnal per PO"), ("", "coa / debit / kredit", "PO1–PO5"), ("", "sts", "belum posting · posted")])
    c += [edge("e1", "ph", "pd", rel("ERmandOne", "ERoneToMany"), "no_po"),
          edge("e2", "ph", "pf", rel("ERmandOne", "ERzeroToMany") + "exitX=0;exitY=0.8;exitDx=0;exitDy=0;entryX=1;entryY=0.5;entryDx=0;entryDy=0;", "", [(380, 318), (380, 385)]),
          edge("e3", "ph", "tp", rel("ERmandOne", "ERoneToMany"), "no_po"),
          edge("e4", "ih", "il", rel("ERmandOne", "ERoneToMany"), "kode_trans"),
          edge("e5", "ph", "il", rel("ERmandOne", "ERzeroToMany") + "exitX=0;exitY=0.95;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;", "", [(395, 365), (395, 690)]),
          edge("e6", "tp", "ri", rel("ERmandOne", "ERzeroToOne"), "RI DP"),
          edge("e7", "ih", "ri", rel("ERmandOne", "ERzeroToOne") + "exitX=1;exitY=0.3;exitDx=0;exitDy=0;entryX=0;entryY=0.6;entryDx=0;entryDy=0;", "RI Umum"),
          edge("e8", "ri", "rl", rel("ERmandOne", "ERoneToMany"), ""),
          edge("e9", "ri", "rq", rel("ERmandOne", "ERzeroToMany"), "otomatis"),
          edge("e10", "ri", "jr", rel("ERmandOne", "ERoneToMany") + "dashed=1;exitX=1;exitY=0.85;exitDx=0;exitDy=0;entryX=0;entryY=0.3;entryDx=0;entryDy=0;", "PO1 / PO4", [(1210, 450), (1210, 595)]),
          edge("e11", "il", "jr", rel("ERmandOne", "ERzeroToOne") + "dashed=1;exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0.5;entryY=1;entryDx=0;entryDy=0;", "PO3 per PO", [(590, 800), (1400, 800)])]
    c.append(cell("note", "<b>Aturan utama</b><br>TOP: DP dibayar sebelum Incoming (RI DP per termin), Progress setelah Incoming (RI Umum).<br>"
                  "Incoming: jurnal per PO sebesar nilai diterima (Dr Biaya / Persediaan / Aset, Cr Unbill); beberapa PO tanpa DP boleh 1 Incoming.<br>"
                  "RI Umum = tepat 1 Incoming, potong DP Proporsional / Full, tagihan terakhir Full. Close PO ditolak bila sisa Uang Muka &gt; 0.",
                  g.NOTE, 40, 520, 330, 170))
    (HERE / "erd-po.drawio").write_text(doc("erd-po", "ERD Jalur PO", c, 1600, 830), encoding="utf-8")


if __name__ == "__main__":
    build_erd()
    print("ok")
