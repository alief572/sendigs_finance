"""Generator ERD & flow Expense PPN/PPh (ER-R-01..12).

Style disalin dari diagram proyek yang sudah dirender benar:
pembayaran-periodik/erd-pembayaran-periodik.drawio dan flow-pengajuan-periodik.drawio.
Jalankan: py specs/docs/expense-report-pajak/build_diagrams.py
"""
from pathlib import Path
from xml.sax.saxutils import escape

HERE = Path(__file__).resolve().parent
q = lambda s: escape(s, {'"': "&quot;"})

# ---------- style (dari diagram yang ada) ----------
ENT = "swimlane;childLayout=stackLayout;horizontal=1;startSize=30;horizontalStack=0;resizeParent=1;resizeLast=0;collapsible=0;rounded=1;arcSize=4;fontStyle=1;fontSize=12;align=center;html=1;"
ENT_GREY = ENT + "fillColor=#F5F5F5;strokeColor=#999999;fontColor=#555555;"
ENT_BLUE = ENT + "fillColor=#DAE8FC;strokeColor=#6C8EBF;"
ENT_PURP = ENT + "fillColor=#E1D5E7;strokeColor=#9673A6;"
ROW = "text;html=1;align=left;verticalAlign=middle;spacingLeft=6;spacingRight=4;fontSize=11;fontFamily=Courier New;overflow=hidden;"
ROW_PK = ROW + "fontStyle=4;"
ROW_NEW = ROW + "fillColor=#FFE6CC;fontColor=#994C00;"
NOTE = "text;html=1;whiteSpace=wrap;align=left;verticalAlign=top;spacing=8;fontSize=11;rounded=1;fillColor=#FFF2CC;strokeColor=#D6B656;"
TITLE = "text;html=1;align=left;verticalAlign=top;fontSize=16;whiteSpace=wrap;"
REL = "edgeStyle=orthogonalEdgeStyle;rounded=1;html=1;fontSize=10;endFill=0;startFill=0;labelBackgroundColor=#FFFFFF;"

LANE = "swimlane;horizontal=0;startSize=34;html=1;fillColor={c};swimlaneFillColor={c}33;fontSize=12;fontStyle=1;strokeColor=#999999;"
PHASE = "text;html=1;whiteSpace=wrap;align=center;verticalAlign=middle;fontSize=14;fontStyle=1;fillColor=#333333;fontColor=#ffffff;"
TASK = "rounded=1;whiteSpace=wrap;html=1;fillColor={f};strokeColor={s};fontSize=11;"
T_USER = TASK.format(f="#dae8fc", s="#6c8ebf")
T_SYS = "rounded=1;whiteSpace=wrap;html=1;fillColor=#f5f5f5;strokeColor=#666666;fontSize=11;align=center;"
T_OK = TASK.format(f="#d5e8d4", s="#82b366")
T_FIN = TASK.format(f="#e1d5e7", s="#9673a6")
NEW = "dashed=1;strokeColor=#D79B00;strokeWidth=2;"
GW = "rhombus;whiteSpace=wrap;html=1;fillColor=#fff2cc;strokeColor=#d6b656;fontSize=10;"
EV_START = "ellipse;whiteSpace=wrap;html=1;fillColor=#60a917;strokeColor=#2D7600;fontColor=#ffffff;fontSize=10;"
EV_END = "ellipse;whiteSpace=wrap;html=1;fillColor=#a20025;strokeColor=#6F0000;fontColor=#ffffff;fontSize=10;"
EDGE = "edgeStyle=orthogonalEdgeStyle;rounded=0;html=1;endArrow=block;endFill=1;fontSize=10;labelBackgroundColor=#ffffff;"
NOTE_FLOW = "shape=note;whiteSpace=wrap;html=1;size=14;fillColor=#fffbe6;strokeColor=#d6b656;fontSize=10;align=left;spacingLeft=6;"


def cell(id_, value, style, x, y, w, h, parent="1"):
    return (f'<mxCell id="{id_}" value="{q(value)}" style="{style}" vertex="1" parent="{parent}">'
            f'<mxGeometry x="{x}" y="{y}" width="{w}" height="{h}" as="geometry"/></mxCell>')


def edge(id_, src, dst, style, label="", pts=None):
    geo = '<mxGeometry relative="1" as="geometry"/>' if not pts else (
        '<mxGeometry relative="1" as="geometry"><Array as="points">' + "".join(f'<mxPoint x="{x}" y="{y}"/>' for x, y in pts) + '</Array></mxGeometry>')
    return f'<mxCell id="{id_}" value="{q(label)}" style="{style}" edge="1" parent="1" source="{src}" target="{dst}">{geo}</mxCell>'


def doc(diag_id, name, cells, pw, ph):
    return (f'<mxfile host="drawio"><diagram id="{diag_id}" name="{q(name)}"><mxGraphModel dx="1600" dy="1200" grid="1" gridSize="10" '
            f'guides="1" tooltips="1" connect="1" arrows="1" fold="1" page="1" pageScale="1" pageWidth="{pw}" pageHeight="{ph}" math="0" shadow="0">'
            f'<root><mxCell id="0"/><mxCell id="1" parent="0"/>{"".join(cells)}</root></mxGraphModel></diagram></mxfile>\n')


# ================= ERD =================
def entity(id_, title, style, x, y, w, rows):
    out = [cell(id_, title, style, x, y, w, 30 + 22 * len(rows))]
    for i, (kind, name, typ) in enumerate(rows):
        key = {"pk": "<b>PK</b> ", "fk": "<b>FK</b> ", "uk": "<b>UK</b> "}.get(kind if kind != "new" else "", "&nbsp;&nbsp;&nbsp; ")
        label = f'{key}{name} <font color="#777777">{typ}</font>' + (' <b>BARU</b>' if kind == "new" else "")
        st = ROW_PK if kind == "pk" else ROW_NEW if kind == "new" else ROW
        out.append(cell(f"{id_}_{i}", label, st, 0, 30 + 22 * i, w, 22, parent=id_))
    return out


def build_erd():
    c = [cell("title", '<b>ERD Expense: PPN &amp; PPh (to-be, ER-R-01..12)</b><br><font style="font-size:11px">Menu Pengeluaran Non Pembelian → Expense. DB: DBERP (db_sendigs_ss), coa_master di DB accounting company. '
              'Kolom dari kode origin/development: expense/controllers/Expense.php (save, approve, _post_jurnal_expense_report, verifikasi_pengembalian_approve) dan fixture tr_jurnal. Kolom bertanda BARU = usulan.</font>',
              TITLE, 40, 10, 1460, 50)]
    c += entity("kb", "tr_kasbon", ENT_GREY, 40, 90, 240, [
        ("pk", "no_doc", "varchar"), ("", "nama", "varchar"), ("", "departement", "varchar"), ("", "keperluan", "text"),
        ("", "jumlah_kasbon", "decimal"), ("", "project", "varchar"), ("", "bank_id / accnumber / accname", "varchar")])
    c += entity("ex", "tr_expense  (header Expense / Expense Report)", ENT_BLUE, 360, 90, 330, [
        ("pk", "id", "int"), ("uk", "no_doc", "varchar  ER-YYYY-NNNNN"), ("", "tgl_doc", "date"), ("", "nama", "varchar"),
        ("", "departement", "varchar"), ("", "informasi", "text"), ("fk", "id_kasbon", "varchar  (kosong = Expense Langsung)"),
        ("", "bank_id / accnumber / accname", "varchar"), ("", "jumlah", "decimal"), ("", "total_kasbon", "decimal"),
        ("", "kurang_bayar", "decimal"), ("", "keterangan_kurang_bayar", "text"),
        ("", "status", "0 Fin · 1 Dir · 2 OK · 3 Kembali · 4 Verif · 9 Tolak"), ("", "sts_finance", "char"),
        ("", "approved_by / approved_on", "varchar / datetime"), ("", "tgl_approval_direktur", "datetime"),
        ("", "transfer_tanggal / transfer_jumlah", "date / decimal"), ("", "transfer_coa_bank", "varchar"),
        ("", "bukti_pengembalian", "varchar"), ("", "verified_by / verified_on", "varchar / datetime"),
        ("new", "nilai_ppn", "decimal(15,2) default 0"), ("new", "nilai_pph", "decimal(15,2) default 0"), ("new", "pph_jenis", "21 / 23  (1 jenis per laporan)")])
    c += entity("dt", "tr_expense_detail  (Rincian per item)", ENT_BLUE, 780, 90, 300, [
        ("pk", "id", "int"), ("fk", "no_doc", "varchar"), ("", "id_kasbon", "varchar"), ("fk", "coa", "varchar"),
        ("", "deskripsi", "text  Barang / Jasa"), ("", "keterangan", "text  Spesifikasi"), ("", "tanggal", "date"),
        ("", "kasbon", "decimal  total kasbon awal"), ("", "qty", "decimal"), ("", "harga", "decimal"),
        ("", "expense", "decimal  realisasi = dibayar ke vendor"), ("", "status", "int"),
        ("new", "kena_pph", "tinyint default 0"), ("new", "nilai_pph", "decimal  alokasi PPh; biaya = expense + nilai_pph")])
    c += entity("df", "tr_expense_detail_file  (Bon / Bukti)", ENT_GREY, 780, 440, 300, [
        ("pk", "id", "int"), ("", "no_doc", "varchar"), ("fk", "id_detail", "int"), ("", "doc_file", "varchar")])
    c += entity("jr", "tr_jurnal  (staging Jurnal All)", ENT_PURP, 780, 560, 320, [
        ("pk", "id", "int"), ("", "no_jurnal", "varchar  NNNNN-AJV / BUM-{bln}-{th}"), ("", "tgl_jurnal", "date"),
        ("fk", "coa", "varchar"), ("", "id_company / nm_company", "int / varchar"), ("", "nm_coa", "varchar"),
        ("", "debit", "decimal"), ("", "kredit", "decimal"), ("", "keterangan", "text"), ("", "sts", "0 Pending · posted"),
        ("fk", "no_transaksi", "varchar  = tr_expense.no_doc"), ("", "jenis_transaksi", "Expense Report / Pengembalian Kasbon"),
        ("", "id_divisi / nm_divisi", "varchar"), ("", "created_by / created_date", "int / datetime")])
    c += entity("coa", "coa_master  (DB accounting)", ENT_GREY, 1180, 90, 280, [
        ("pk", "no_perkiraan", "varchar"), ("", "nama", "varchar")])
    c += entity("rp", "Request Payment → Payment  (lanjutan, tidak berubah)", ENT_GREY, 40, 400, 240, [
        ("fk", "no_doc", "= tr_expense.no_doc"), ("", "jurnal: Dr 9999-99-99 / Cr Bank", "")])
    rel = lambda a, b: REL + f"startArrow={a};endArrow={b};strokeColor=#555555;"
    c += [edge("r1", "kb", "ex", rel("ERmandOne", "ERzeroToOne"), "id_kasbon"),
          edge("r2", "ex", "dt", rel("ERmandOne", "ERoneToMany"), "no_doc"),
          edge("r3", "dt", "df", rel("ERmandOne", "ERzeroToMany"), "id_detail"),
          edge("r4", "ex", "jr", rel("ERmandOne", "ERzeroToMany") + "dashed=1;", "no_transaksi"),
          edge("r5", "coa", "jr", rel("ERmandOne", "ERzeroToMany") + "exitX=0;exitY=0.8;exitDx=0;exitDy=0;entryX=1;entryY=0.3;entryDx=0;entryDy=0;", "coa", [(1140, 165), (1140, 660)]),
          edge("r6", "coa", "dt", rel("ERmandOne", "ERzeroToMany") + "exitX=0;exitY=0.35;exitDx=0;exitDy=0;entryX=1;entryY=0.4;entryDx=0;entryDy=0;", "coa"),
          edge("r7", "ex", "rp", rel("ERmandOne", "ERzeroToOne") + "dashed=1;", "lebih expense")]
    c.append(cell("note", "<b>Baris jurnal Expense Report (to-be)</b><br>"
                  "Dr COA item = realisasi + PPh (item kena_pph) <b>BARU</b><br>"
                  "Dr 1106-01-06 PPN DN Disetor = nilai_ppn <b>BARU</b><br>"
                  "Hutang PPh 21 / 23 sesuai pph_jenis, sebesar nilai_pph <b>BARU</b><br>"
                  "Cr 2104-01-02 / 2104-01-03 Hutang PPh 21 / 23, disetor perusahaan manual <b>BARU</b><br>"
                  "Dr 1103-01-15 Piutang Kelebihan Kasbon (hanya lebih kasbon sungguhan)<br>"
                  "Cr 1103-01-14 Piutang Lain-lain Konsultan = kasbon − lebih kasbon dari PPh <b>BARU</b><br>"
                  "Cr 9999-99-99 Hutang Expense (bila lebih expense; Expense Langsung = dibayar ke vendor)<br><br>"
                  "<b>Lebih kasbon</b> = Kasbon − Dibayar; bagian dari PPh jurnalnya ke Hutang PPh, bukan 1103-01-15 (ER-R-11). Jurnal 2 (seperti sistem, migrasi 007): Dr Bank / Cr 1103-01-14. "
                  "Tidak ada kolom baru di tr_jurnal.", NOTE, 1180, 200, 320, 300))
    (HERE / "erd-expense-pajak.drawio").write_text(doc("erd-expense-pajak", "ERD Expense PPN & PPh", c, 1540, 920), encoding="utf-8")


# ================= FLOW =================
def build_flow():
    W = 3080
    lanes = [("ln_p", "Pelapor (karyawan)", "#dae8fc"), ("ln_s", "Sistem", "#f5f5f5"),
             ("ln_h", "Dept Head Finance", "#d5e8d4"), ("ln_d", "Direktur", "#fff2cc"), ("ln_f", "Finance / Accounting", "#e1d5e7")]
    H = 190
    Y = {k: 40 + i * H for i, (k, _, _) in enumerate(lanes)}
    c = [cell(k, n, LANE.format(c=col), 0, Y[k], W, H) for k, n, col in lanes]
    c += [cell("ph1", "1. Pengisian Expense Report / Expense Langsung", PHASE, 40, 2, 1060, 30),
          cell("ph2", "2. Approval → Jurnal ke Jurnal All", PHASE, 1120, 2, 820, 30),
          cell("ph3", "3. Lanjutan selisih & posting", PHASE, 1960, 2, 1100, 30)]
    bw, bh = 170, 64
    def at(lane, x, row=0):  # row 0 = atas, 1 = bawah dalam lane
        return x, Y[lane] + (24 if row == 0 else 106)
    def box(id_, text, style, lane, x, row=0, w=bw, h=bh):
        bx, by = at(lane, x, row)
        return cell(id_, text, style, bx, by, w, h)
    P, S, Hh, D, F = "ln_p", "ln_s", "ln_h", "ln_d", "ln_f"
    c += [cell("st", "Mulai", EV_START, 60, Y[P] + 40, 40, 40),
          box("p1", "<b>Tambah Expense Report</b>: pilih kasbon di modal, <i>Proses Report</i>", T_USER, P, 130),
          box("p1b", "<b>Tambah Expense</b> (Expense Langsung, tanpa kasbon): isi baris pengeluaran", T_USER, P, 130, 1),
          box("p2", "Isi Realisasi = uang <b>dibayar ke vendor</b>; centang <b>Kena PPh</b> per item", T_USER + NEW, P, 340),
          box("p3", "Isi <b>PPN</b>; baris <b>PPh</b>: jenis (PPh 21 / 23) + nominal. Tanpa upload", T_USER + NEW, P, 550, 0, 170, 76),
          box("s1", "Hitung: Biaya = Realisasi + PPh; Dibayar = Realisasi + PPN; lebih kasbon (termasuk dari PPh) / lebih expense; pratinjau jurnal", T_SYS + NEW, S, 640, 0, 210, 78),
          box("p4", "Simpan", T_USER, P, 890, 0, 120),
          box("s2", "Status: Menunggu Approval Finance", T_SYS, S, 1050, 0, 150),
          cell("g1", "Setujui?<br><font style=\"font-size:9px\">Approval By Finance</font>", GW, 1230, Y[Hh] + 30, 90, 80),
          cell("g2", "Setujui?<br><font style=\"font-size:9px\">Approval By Management</font>", GW, 1400, Y[D] + 30, 90, 80),
          cell("xr", "Ditolak", EV_END, 1253, Y[Hh] + 135, 44, 44),
          cell("xr2", "Ditolak", EV_END, 1423, Y[D] + 135, 44, 44),
          box("s3", "Simpan jurnal ke <b>tr_jurnal</b> (Pending, nomor AJV) → tampil di <b>Jurnal All</b>, termasuk Dr PPN, Cr Hutang PPh", T_SYS + NEW, S, 1530, 0, 230, 78),
          cell("g3", "Selisih?", GW, 1800, Y[S] + 50, 90, 80),
          box("s4", "Status: Menunggu Pengembalian (lebih kasbon)", T_SYS, S, 1980, 0, 180, 56),
          box("s6", "Status: Disetujui (selisih 0, tidak ada lanjutan)", T_OK, S, 1980, 1, 180, 56),
          box("p5", "Transfer & <b>Upload Bukti</b>: form Pengembalian Kasbon (bank, tanggal, nominal, bukti) + <b>Daftar Jurnal draft</b>", T_USER + NEW, P, 2220, 0, 190, 70),
          box("h1", "Menu Approval → <b>Verifikasi Pengembalian Kasbon</b> (3 checklist, Preview Jurnal 2)", T_OK + NEW, Hh, 2220, 0, 190, 70),
          box("s5", "Verifikasi Pengembalian Kasbon (menu Approval, 3 checklist) → Jurnal 2: Dr Bank / Cr 1103-01-14 (nomor BUM) → Jurnal All; status Selesai", T_SYS + NEW, S, 2440, 0, 190, 70),
          box("f1", "Lebih expense: ajukan dari tab Lebih Expense → <b>Request Payment</b> → approval", T_FIN, F, 1760),
          box("f2", "<b>Payment</b>: Dr 9999-99-99 / Cr Bank (field PPN/PPh dikosongkan)", T_FIN + NEW, F, 2000),
          box("f3", "<b>Posting</b> jurnal di Jurnal All (tab Expense Report) → Report Jurnal All", T_FIN, F, 2700, 0, 190),
          cell("en", "Selesai", EV_END, 2960, Y[F] + 34, 44, 44),
          cell("nt", "<b>Legenda</b>: kotak bergaris putus oranye = berubah (BARU).<br>ER-R-11: sisa uang sebesar PPh tetap lebih kasbon, jurnalnya ke Hutang PPh (Cr 1103-01-14, bukan 1103-01-15); PPh dibayar perusahaan manual.<br>"
                     "PPN/PPh dicatat sekali di jurnal Expense Report; lanjutan (Pengembalian / Payment) tanpa PPN/PPh.<br>Expense Langsung: kredit 9999-99-99 sebesar dibayar ke vendor.",
               NOTE_FLOW, 40, Y[F] + 100, 900, 80)]
    E = lambda i, a, b, lab="", extra="": edge(i, a, b, EDGE + extra, lab)
    c += [E("e1", "st", "p1"), E("e2", "p1", "p2"), E("e2b", "p1b", "p2"), E("e3", "p2", "p3"), E("e4", "p3", "s1"),
          E("e5", "s1", "p4"), E("e6", "p4", "s2"), E("e7", "s2", "g1"),
          E("e8", "g1", "g2", "Ya"), E("e9", "g1", "xr", "Tidak"), E("e10", "g2", "xr2", "Tidak"),
          E("e11", "g2", "s3", "Ya"), E("e12", "s3", "g3"),
          E("e13", "g3", "s4", "&gt; 0"), E("e14", "g3", "s6", "= 0"), E("e15", "g3", "f1", "&lt; 0", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;"),
          E("e16", "s4", "p5"), E("e17", "p5", "h1"), E("e18", "h1", "s5"),
          E("e19", "f1", "f2"),
          edge("e20", "s3", "f3", EDGE + "dashed=1;exitX=0.8;exitY=1;exitDx=0;exitDy=0;entryX=0.5;entryY=1;entryDx=0;entryDy=0;", "jurnal Pending", [(1714, Y[F] + 170), (2795, Y[F] + 170)]),
          edge("e21", "s5", "f3", EDGE + "dashed=1;exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;", "", [(2535, Y[F] + 10), (2795, Y[F] + 10)]),
          E("e22", "f3", "en"), E("e23", "f2", "en", "", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0.5;entryY=1;entryDx=0;entryDy=0;"), E("e24", "s6", "en")]
    (HERE / "flow-expense-pajak.drawio").write_text(doc("flow-expense-pajak", "Flow Expense PPN & PPh", c, W + 40, Y[F] + H + 20), encoding="utf-8")


if __name__ == "__main__":
    build_erd()
    build_flow()
    print("ok")
