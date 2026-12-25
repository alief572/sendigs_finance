"""Generator ERD & flow Activity Log (AL-R-01, AL-R-02).

Helper dan style dipakai ulang dari ../expense-report-pajak/build_diagrams.py
Jalankan: py specs/docs/activity-log/build_diagrams.py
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
    c = [cell("title", '<b>ERD Activity Log (to-be, AL-R-01, AL-R-02)</b><br><font style="font-size:11px">DB: db_sendigs_ss. Kolom yang ada dibaca dari skema lokal 25-12-2026. Oranye = baru (usulan).</font>', g.TITLE, 40, 10, 1200, 50)]
    c += entity("us", "users  (ada)", g.ENT_GREY, 40, 90, 280, [("pk", "id_user", "int"), ("", "username", "varchar"), ("", "nm_lengkap", "varchar")])
    c += entity("pm", "permissions  (ada)", g.ENT_GREY, 40, 290, 280, [("pk", "id_permission", "int"), ("", "nm_permission", "+ 'Activity_Log.View'"), ("fk", "id_menu", "int")])
    c += entity("mn", "menus  (ada)", g.ENT_GREY, 40, 490, 280, [("pk", "id", "int"), ("", "title / link", "+ Activity Log"), ("fk", "permission_id", "int")])
    c += entity("lg", "logs  (ada · ditambah kolom)", g.ENT_BLUE, 470, 90, 360, [
        ("pk", "id", "varchar(50)"), ("", "created_at", "datetime"), ("fk", "created_by", "int"), ("", "username", "varbinary(30)"),
        ("", "module / methode", "varchar(50)"), ("new", "action", "varchar(30)  kosong = log lama"), ("new", "ref_no", "varchar(100)  dokumen utama"),
        ("", "message", "text  keterangan"), ("new", "changes", "mediumtext  old / new / detail"), ("", "status", "1 sukses, 0 gagal"),
        ("", "data / sql", "text"), ("", "ip_address / agent / platform", "")])
    c += entity("rf", "log_refs  (BARU)", NEWENT, 970, 90, 330, [("pk", "log_id", "varchar(50)  FK logs.id"), ("pk", "ref_table", "varchar(64)"), ("pk", "ref_id", "varchar(100)"), ("", "ref_no", "varchar(100)  indeks")])
    c += entity("dk", "Dokumen modul tahap 1  (ada)", g.ENT_PURP, 970, 330, 330, [
        ("", "tr_expense", ".no_doc"), ("", "tr_rp_pengajuan_h", ".no_pengajuan"), ("", "payment_approve", ".id_payment"),
        ("", "tr_invoicing", ".no_invoice"), ("", "tr_penerimaan_piutang", ".no_surat"), ("", "tr_unlocated_penerimaan", ".no_unlocated")])
    rel = lambda a, b: g.REL + f"startArrow={a};endArrow={b};strokeColor=#555555;"
    c += [edge("r1", "us", "lg", rel("ERzeroToOne", "ERzeroToMany") + "exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0;entryY=0.16;entryDx=0;entryDy=0;", "created_by"),
          edge("r2", "lg", "rf", rel("ERmandOne", "ERzeroToMany") + "exitX=1;exitY=0.2;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;", "log_id"),
          edge("r3", "rf", "dk", rel("ERzeroToMany", "ERzeroToOne") + "dashed=1;", "ref_table + ref_id (tanpa FK)"),
          edge("r4", "mn", "pm", rel("ERmandOne", "ERzeroToMany"), "id_menu")]
    c.append(cell("note", "<b>Aturan utama</b><br>1 aksi = 1 baris logs. Semua dokumen yang terkena masuk log_refs, termasuk dokumen utama.<br>"
                  "Lihat Riwayat mencari lewat log_refs.ref_no.<br>No. rekening disamarkan sebelum disimpan. Log tidak bisa diubah atau dihapus dari aplikasi.", g.NOTE, 470, 470, 360, 110))
    (HERE / "erd-activity-log.drawio").write_text(doc("erd-activity-log", "ERD Activity Log", c, 1360, 660), encoding="utf-8")


def build_flow():
    lanes = [("ln_u", "Pengguna", "#dae8fc"), ("ln_s", "Sistem (modul)", "#f5f5f5"), ("ln_l", "Pencatat log", "#ffe6cc"), ("ln_m", "Administrator / Manajemen", "#d5e8d4")]
    W, H = 1960, 190
    Y = {k: 40 + i * H for i, (k, _, _) in enumerate(lanes)}
    c = [cell(k, n, g.LANE.format(c=col), 0, Y[k], W, H) for k, n, col in lanes]
    c += [cell("ph1", "1. Aksi dan pencatatan", g.PHASE, 40, 2, 1290, 30), cell("ph2", "2. Penelusuran", g.PHASE, 1350, 2, 600, 30)]
    N = g.NEW

    def box(i, t, st, lane, x, w=170, h=70, dy=60):
        return cell(i, t, st, x, Y[lane] + dy, w, h)
    Uu, Ss, L, M = "ln_u", "ln_s", "ln_l", "ln_m"
    c += [cell("st", "Mulai", g.EV_START, 60, Y[Uu] + 75, 40, 40), box("u1", "Buka halaman atau jalankan aksi", g.T_USER, Uu, 130),
          cell("g1", "Mengubah data, cetak, atau export?", g.GW, 135, Y[Ss] + 45, 160, 100),
          box("s0", "Tampilkan data. <b>Tidak dicatat</b> (akses ditolak tetap dicatat)", g.T_SYS + N, Ss, 330, 160, 70, 110),
          box("s1", "Baca <b>nilai lama</b> dari database, lalu simpan", g.T_SYS + N, Ss, 530),
          cell("g2", "Commit berhasil?", g.GW, 750, Y[Ss] + 50, 120, 90),
          box("l1", "Catat <b>gagal</b>", g.T_SYS, L, 750, 120, 60, 65),
          box("l2", "Bandingkan nilai lama dan baru, lalu <b>samarkan rekening</b>", g.T_SYS + N, L, 910),
          box("l3", "Tulis <b>logs</b> dan <b>log_refs</b>. Gagal menulis tidak membatalkan transaksi", g.T_SYS + N, L, 1130, 190, 70),
          box("m1", "Buka <b>Activity Log</b>, saring modul, aksi, pengguna, tanggal", g.T_OK + N, M, 1360, 170),
          box("u2", "<b>Lihat Riwayat</b> dari gear dokumen (bila punya hak)", g.T_USER + N, Uu, 1360, 170),
          box("m2", "Buka <b>Detail</b>: sebelum dan sesudah, dokumen terkait, info teknis", g.T_OK + N, M, 1590, 180),
          cell("en", "Selesai", g.EV_END, 1850, Y[M] + 73, 44, 44),
          cell("en0", "Selesai", g.EV_END, 530, Y[Ss] + 138, 44, 44), cell("st2", "Mulai", g.EV_START, 1590, Y[Uu] + 75, 40, 40),
          cell("nt", "<b>Legenda</b>: garis putus oranye = baru. Login dan logout juga dicatat, tetapi tersembunyi secara default.", g.NOTE_FLOW, 60, Y[M] + 60, 420, 60)]
    E = lambda i, a, b, lab="", extra="", pts=None: edge(i, a, b, g.EDGE + extra, lab, pts)
    down = "exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;"
    c += [E("e1", "st", "u1"), E("e2", "u1", "g1", "", down), E("e3", "g1", "s1", "Ya", "exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;"),
          E("e4", "g1", "s0", "Tidak", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0;entryY=0.7;entryDx=0;entryDy=0;", [(215, Y[Ss] + 159)]),
          E("e5", "s1", "g2"), E("e6", "g2", "l1", "Tidak", down), E("e7", "g2", "l2", "Ya", "exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0.5;entryY=0;entryDx=0;entryDy=0;"),
          E("e8", "l2", "l3"), E("e8b", "l1", "l3", "", "exitX=0.5;exitY=1;exitDx=0;exitDy=0;entryX=0.5;entryY=1;entryDx=0;entryDy=0;", [(810, Y[L] + 160), (1225, Y[L] + 160)]),
          E("e9", "l3", "m1", "", "exitX=1;exitY=0.5;exitDx=0;exitDy=0;entryX=0.3;entryY=0;entryDx=0;entryDy=0;"),
          E("e10", "u2", "m1", "tersaring ke dokumen", "exitX=0.7;exitY=1;exitDx=0;exitDy=0;entryX=0.7;entryY=0;entryDx=0;entryDy=0;"),
          E("e13", "s0", "en0", "", "exitX=1;exitY=0.7143;exitDx=0;exitDy=0;entryX=0;entryY=0.5;entryDx=0;entryDy=0;"), E("e14", "st2", "u2"), E("e11", "m1", "m2"), E("e12", "m2", "en")]
    (HERE / "flow-activity-log.drawio").write_text(doc("flow-activity-log", "Flow Activity Log", c, W + 40, Y[M] + H + 20), encoding="utf-8")


if __name__ == "__main__":
    build_erd()
    build_flow()
    print("ok")
