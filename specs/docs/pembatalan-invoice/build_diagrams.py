"""Generator ERD & flow Pembatalan Invoice (PB-R-01..03).

Helper dan style dipakai ulang dari ../expense-report-pajak/build_diagrams.py
(pola sama dengan ../penghapusan-piutang/build_diagrams.py). Jalankan: py specs/docs/pembatalan-invoice/build_diagrams.py
"""
import importlib.util
from pathlib import Path

HERE = Path(__file__).resolve().parent
_spec = importlib.util.spec_from_file_location("gen", HERE.parent / "expense-report-pajak" / "build_diagrams.py")
g = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(g)
cell, edge, doc, entity = g.cell, g.edge, g.doc, g.entity
NEWENT = g.ENT + "dashed=1;strokeColor=#D79B00;fillColor=#FFE6CC;fontColor=#994C00;"


def build_erd():
    c = [cell("title", '<b>ERD Pembatalan Invoice (to-be, PB-R-01..03)</b><br><font style="font-size:11px">DB: DBERP (db_sendigs_ss); kons_tr_* di DB consultant. '
              'Tabel tr_pembatalan_invoice* = usulan baru. Kolom tabel lain dari kode origin/development (invoicing, actual_plan_tagih, jurnal_all). Invoice hanya Konsultasi / Non Konsultasi (tr_invoicing.non_kons).</font>',
              g.TITLE, 40, 10, 1460, 50)]
    c += entity("pb", "tr_pembatalan_invoice  (BARU · header)", NEWENT, 420, 90, 340, [
        ("pk", "id", "int"), ("uk", "no_doc", "varchar  PB-YYMM-NNN"), ("", "tgl_pengajuan", "date  = Tgl Diajukan (otomatis)"),
        ("", "non_kons", "0 Konsultasi · 1 Non Konsultasi"), ("fk", "id_invoice", "tr_invoicing.id"),
        ("", "no_invoice / nm_customer / id_company", "snapshot"), ("", "tipe_pajak", "PKP · WAPU · NON"),
        ("", "nilai_dpp / nilai_ppn / nilai_piutang", "decimal  batal penuh"), ("", "alasan", "text  wajib"),
        ("", "pindah_bulan", "YYYY-MM  (Konsultasi)"), ("", "tgl_plan_tagih_lama", "date  (diisi saat Approve)"),
        ("", "tgl_jurnal_retur", "date  = Tgl Dijurnal (dipilih, wajib)"), ("", "status", "PENDING · REJECTED · APPROVED"), ("", "reject_note", "text"),
        ("", "created_by/at · approved_by/at", "varchar / datetime"), ("", "no_jurnal", "varchar  NNNNN-AJV-…"), ("", "request_token", "varchar  (idempoten)")])
    c += entity("fl", "tr_pembatalan_invoice_file  (BARU)", NEWENT, 420, 640, 340, [
        ("pk", "id", "int"), ("fk", "id_header", "int"), ("", "jenis", "BUKTI_KOMUNIKASI · FAKTUR_PEMBATALAN"),
        ("", "file_name / file_path", "varchar  ≥ 1 per jenis, boleh banyak"), ("", "uploaded_by / uploaded_at", "varchar / datetime")])
    c += entity("lg", "tr_pembatalan_invoice_log  (BARU)", NEWENT, 420, 800, 340, [
        ("pk", "id", "int"), ("fk", "id_header", "int"), ("", "aksi", "Diajukan · Ditolak · Diajukan ulang · Disetujui"), ("", "catatan", "text"), ("", "user / created_at", "varchar / datetime")])
    c += entity("iv", "tr_invoicing  (ada)", g.ENT_BLUE, 850, 90, 310, [
        ("pk", "id", "varchar"), ("", "no_invoice / tanggal_invoice", ""), ("", "non_kons", "0 Konsultasi · 1 Non Konsultasi"),
        ("fk", "id_detail_plan_tagih", "→ plan tagih (Konsultasi)"), ("fk", "id_penawaran", "→ penawaran (Non Konsultasi)"),
        ("", "tax_treatment", "PKP · WAPU · UMKM"), ("", "total_akhir_jurnal", "nilai piutang awal"), ("", "saldo_piutang", "= awal → boleh batal; 0 saat Approve"),
        ("", "sts_batal / id_pembatalan", "BARU (usulan)")])
    c += entity("pt", "kons_tr_plan_tagih_detail  (ada)", g.ENT_GREY, 1240, 90, 300, [
        ("pk", "id", "int"), ("", "id_spk_penawaran / term", ""), ("", "tgl_aktual_plan_tagih", "→ tgl 1 bulan baru"), ("", "sts_invoice", "1 → belum"), ("", "status_terakhir", "")])
    c += entity("ap", "kons_tr_actual_plan_tagih  (ada)", g.ENT_GREY, 1240, 290, 300, [
        ("pk", "id", "varchar"), ("fk", "id_detail_plan_tagih", ""), ("", "tanggal_actual_plan_tagih", "riwayat pindah"), ("", "alasan_mundur", "'Pembatalan invoice PB-…'")])
    c += entity("pn", "kons_tr_penawaran_non_konsultasi  (ada)", g.ENT_GREY, 1240, 470, 300, [
        ("pk", "id_penawaran", "varchar"), ("", "keterangan_penawaran", ""), ("", "id_company", ""), ("", "sts_close", "1 → 0 dibuka lagi saat Approve (PB-R-05)")])
    c += entity("jr", "tr_jurnal  (staging Jurnal All)", g.ENT_PURP, 40, 90, 300, [
        ("pk", "id", "int"), ("", "no_jurnal", "NNNNN-AJV-…"), ("", "tgl_jurnal", "= Tgl Dijurnal"), ("fk", "coa", "Retur Penjualan · PPN · Piutang"),
        ("", "debit / kredit", "decimal"), ("", "sts", "0 Pending · posted"), ("fk", "no_transaksi", "= no_doc"), ("", "jenis_transaksi", "'Pembatalan Invoice' (tab Invoicing)")])
    rel = lambda a, b: g.REL + f"startArrow={a};endArrow={b};strokeColor=#555555;"
    c += [edge("r1", "iv", "pb", rel("ERmandOne", "ERzeroToMany"), "id_invoice"),
          edge("r2", "pb", "fl", rel("ERmandOne", "ERoneToMany"), "id_header"),
          edge("r3", "pb", "lg", rel("ERmandOne", "ERoneToMany") + "exitX=0;exitY=0.9;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;", "", [(395, 610), (395, 860)]),
          edge("r4", "pb", "jr", rel("ERmandOne", "ERzeroToOne") + "dashed=1;", "no_transaksi (saat Approve)"),
          edge("r5", "pt", "iv", rel("ERmandOne", "ERzeroToMany"), "id_detail_plan_tagih"),
          edge("r6", "pt", "ap", rel("ERmandOne", "ERzeroToMany"), "id_detail_plan_tagih"),
          edge("r7", "pn", "iv", rel("ERmandOne", "ERzeroToMany") + "exitX=0;exitY=0.5;exitDx=0;exitDy=0;entryX=0.5;entryY=1;entryDx=0;entryDy=0;", "id_penawaran", [(1005, 525)])]
    c.append(cell("note", "<b>Aturan utama</b><br>Boleh batal bila belum ada penerimaan (saldo_piutang = total_akhir_jurnal); dicek saat pilih dan saat Approve. Form: pilih customer dulu.<br>"
                  "1 invoice hanya punya 1 pengajuan terbuka (PENDING / REJECTED).<br>"
                  "Approve: tr_jurnal = jurnal invoice dibalik, penjualan → Retur Penjualan; invoice batal, saldo 0; Konsultasi: plan tagih pindah bulan + riwayat; Non Konsultasi: penawaran tetap bisa diinvoice.",
                  g.NOTE, 40, 640, 340, 150))
    (HERE / "erd-pembatalan-invoice.drawio").write_text(doc("erd-pembatalan-invoice", "ERD Pembatalan Invoice", c, 1580, 960), encoding="utf-8")


def build_flow():
    W = 2400
    lanes = [("ln_f", "Finance (pengaju)", "#dae8fc"), ("ln_s", "Sistem", "#f5f5f5"), ("ln_a", "Direktur (approver)", "#d5e8d4"), ("ln_c", "Accounting / Invoicing (lanjutan)", "#e1d5e7")]
    H = 190
    Y = {k: 40 + i * H for i, (k, _, _) in enumerate(lanes)}
    c = [cell(k, n, g.LANE.format(c=col), 0, Y[k], W, H) for k, n, col in lanes]
    c += [cell("ph1", "1. Pengajuan", g.PHASE, 40, 2, 1000, 30), cell("ph2", "2. Approval", g.PHASE, 1060, 2, 700, 30), cell("ph3", "3. Jurnal & tagih ulang", g.PHASE, 1780, 2, 600, 30)]
    NEW = g.NEW

    def box(i, t, st, lane, x, row=0, w=170, h=64):
        return cell(i, t, st, x, Y[lane] + (24 if row == 0 else 106), w, h)
    F, S, A, C = "ln_f", "ln_s", "ln_a", "ln_c"
    c += [cell("st", "Mulai", g.EV_START, 60, Y[F] + 40, 40, 40),
          box("f1", "<b>Pilih customer</b>, lalu 1 invoice (Konsultasi / Non Konsultasi) yang belum ada penerimaan", g.T_USER + NEW, F, 130),
          box("f2", "Alasan + <b>bukti komunikasi client</b> + <b>faktur pajak pembatalan</b> (wajib, boleh banyak file)", g.T_USER + NEW, F, 340),
          box("f3", "<b>Pindah ke bulan</b> (Konsultasi) + <b>Tanggal dijurnal</b> (kapan jurnal retur dicatat); cek preview jurnal asal vs retur", g.T_USER + NEW, F, 550),
          box("f4", "Ajukan / Ajukan Ulang", g.T_USER, F, 760, 0, 140),
          box("s1", "Validasi isian &amp; belum dibayar, invoice tanpa pengajuan terbuka. Nomor <b>PB-YYMM-NNN</b>; status <b>Menunggu Approval</b>", g.T_SYS + NEW, S, 880, 0, 240, 84),
          cell("ga", "Review", g.GW, 1180, Y[A] + 30, 100, 80),
          box("a2", "<b>Tolak</b> (alasan wajib)", g.T_OK, A, 1330, 1, 150, 56),
          box("s2", "Status <b>Ditolak</b>", g.T_SYS, S, 1330, 1, 150, 56),
          box("f5", "Perbaiki lalu <b>Ajukan Ulang</b> (invoice tetap, nomor tetap)", g.T_USER + NEW, F, 1330, 1, 180, 64),
          cell("gs", "Masih belum ada penerimaan?", g.GW, 1530, Y[S] + 30, 130, 90),
          box("sx", "Approve ditolak", g.T_SYS, S, 1680, 1, 120, 56),
          box("s3", "Jurnal retur ke <b>tr_jurnal</b> (Pending): jurnal invoice dibalik, penjualan → <b>Retur Penjualan</b>; invoice <b>Dibatalkan</b>, saldo 0; status Disetujui", g.T_SYS + NEW, S, 1820, 0, 250, 84),
          box("s4", "Konsultasi: Actual Plan Tagih → bulan baru, TOP Uninvoiced. Non Konsultasi: penawaran bisa dibuatkan invoice lagi", g.T_SYS + NEW, S, 2100, 0, 230, 84),
          box("c1", "<b>Posting</b> di Jurnal All tab Invoicing (Kategori Pembatalan Invoice)", g.T_FIN + NEW, C, 1820, 0, 220),
          box("c2", "Invoice dibuat ulang di Invoicing (Konsultasi / Non Konsultasi)", g.T_FIN, C, 2100, 0, 200),
          cell("en", "Selesai", g.EV_END, 2330, Y[C] + 120, 44, 44),
          cell("nt", "<b>Legenda</b>: kotak bergaris putus oranye = baru. 1 pengajuan = 1 invoice, batal penuh. Semua aksi daftar lewat gear (⚙). COA Retur Penjualan menyusul.",
               g.NOTE_FLOW, 40, Y[C] + 110, 900, 60)]
    E = lambda i, a, b, lab="", extra="", pts=None: edge(i, a, b, g.EDGE + extra, lab, pts)
    c += [E("e1", "st", "f1"), E("e2", "f1", "f2"), E("e3", "f2", "f3"), E("e4", "f3", "f4"), E("e5", "f4", "s1"), E("e6", "s1", "ga"),
          E("e7", "ga", "a2", "Tolak"), E("e8", "a2", "s2"), E("e9", "s2", "f5"),
          E("e10", "f5", "f4", "Ajukan Ulang", "exitX=0.5;exitY=0;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;", [(1420, Y[F] + 12), (830, Y[F] + 12)]),
          E("e11", "ga", "gs", "Approve", "exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0.5;entryY=1;entryDx=0;entryDy=0;", [(1595, Y[A] + 70)]),
          E("e12", "gs", "s3", "Ya"), E("e13", "gs", "sx", "Tidak", "exitX=0.75;exitY=0.75;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;"),
          E("e14", "s3", "s4"), E("e15", "s3", "c1", "", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;", [(1945, Y[A] + 95)]),
          E("e16", "s4", "c2", "", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;"),
          E("e17", "c2", "en", "", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;", [(2200, Y[C] + 142)]),
          E("e18", "c1", "en", "", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0.5;entryY=1;entryDx=0;entryDy=0;", [(1930, Y[C] + 178), (2352, Y[C] + 178)])]
    (HERE / "flow-pembatalan-invoice.drawio").write_text(doc("flow-pembatalan-invoice", "Flow Pembatalan Invoice", c, W + 40, Y[C] + H + 20), encoding="utf-8")


if __name__ == "__main__":
    build_erd()
    build_flow()
    print("ok")
