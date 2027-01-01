<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Item PR beserta sisa qty, dipakai Pilih PR dan Create PO alur versi 2.
 * Sisa = qty PR dikurangi qty yang sudah di-PO pada tipe yang sama.
 */
class Po_pr
{
    /** tipe di dt_trans_po => label jenis PR */
    const TIPE = array('' => 'Stok', 'pr depart' => 'Departemen', 'pr asset' => 'Asset', 'project consultant' => 'Project Consultant');
    const JENIS_ITEM = array('Barang', 'Jasa');

    /** Satuan item PO; alias dt_trans_po harus d. */
    const SQL_SATUAN = "(CASE WHEN d.tipe = 'pr depart' THEN (SELECT s.code FROM rutin_non_planning_detail n JOIN ms_satuan s ON s.id = n.satuan WHERE n.id = d.idpr)
        WHEN COALESCE(d.tipe, '') = '' THEN COALESCE((SELECT s.code FROM new_inventory_4 c JOIN ms_satuan s ON s.id = c.id_unit WHERE c.code_lv4 = d.idmaterial LIMIT 1),
            (SELECT s.code FROM accessories a JOIN ms_satuan s ON s.id = a.id_unit WHERE a.id = d.idmaterial LIMIT 1)) END)";

    /** Tabel rincian kasbon project (kons_tr_kasbon_project_*) => kolom nama itemnya. */
    const RINCIAN_CONSULTANT = array('akomodasi' => 'nm_item', 'lab' => 'nm_item', 'others' => 'nm_item', 'subcont' => 'nm_aktifitas',
        'subcont_perusahaan' => 'nm_item', 'subcont_tenaga_ahli' => 'nm_item');

    private $db;

    /** Barang yang masuk stok gudang (qty bulat); material (M...) dan item tanpa id tidak. */
    public static function is_stok(array $r)
    {
        return (string)$r['tipe'] === '' && (string)$r['idmaterial'] !== '' && strpos((string)$r['idmaterial'], 'M') !== 0;
    }

    /** "10 pcs" untuk barang, "50% (1 paket)" untuk jasa. $it: qty, qty_po, satuan, jenis_item, tipe, idmaterial. */
    public static function teks_terima(array $it)
    {
        $qty = trim((float)$it['qty'] . ' ' . $it['satuan']);
        if (self::is_stok($it) || $it['jenis_item'] === 'Barang') return $qty;
        return ($it['qty_po'] > 0 ? round($it['qty'] / $it['qty_po'] * 100, 2) : 0) . '%' . ($it['qty_po'] > 1 ? ' (' . $qty . ')' : '');
    }

    /** Nomor PR per PO: [no_po => [no_pr, ...]]. */
    public static function nomor($db, array $no_po)
    {
        $out = array();
        if (!$no_po) return $out;
        foreach ($db->query("
            SELECT p.no_po, b.no_pr FROM dt_trans_po p JOIN material_planning_base_on_produksi_detail a ON a.id = p.idpr JOIN material_planning_base_on_produksi b ON b.so_number = a.so_number
             WHERE p.no_po IN ? AND (p.tipe IS NULL OR p.tipe = '')
            UNION SELECT p.no_po, b.no_pr FROM dt_trans_po p JOIN rutin_non_planning_detail a ON a.id = p.idpr JOIN rutin_non_planning_header b ON b.no_pengajuan = a.no_pengajuan
             WHERE p.no_po IN ? AND p.tipe = 'pr depart'
            UNION SELECT p.no_po, a.no_pr FROM dt_trans_po p JOIN asset_planning a ON a.id = p.idpr WHERE p.no_po IN ? AND p.tipe = 'pr asset'
            UNION SELECT p.no_po, p.idpr FROM dt_trans_po p WHERE p.no_po IN ? AND p.tipe = 'project consultant'", array_fill(0, 4, $no_po))->result_array() as $r) {
            $out[$r['no_po']][] = $r['no_pr'];
        }
        return $out;
    }

    public function __construct($db = null)
    {
        $this->db = $db ?: get_instance()->db;
    }

    /**
     * Baris item PR untuk daftar so_number / no_pengajuan / code_plan. $lock mengunci baris detail PR
     * sampai transaksi selesai (dipakai saat simpan).
     */
    public function items(array $so, $lock = false)
    {
        if (!$so) return array();
        $akhir = $lock ? ' FOR UPDATE' : '';
        $rows = array_merge(
            $this->rows("SELECT d.id, d.so_number AS so, p.no_pr, '' AS tipe, d.id_material AS idmaterial,
                    COALESCE(NULLIF(c.nama,''), a.stock_name, '') AS nama, COALESCE(NULLIF(c.code,''), a.id_stock, '') AS kode,
                    '' AS spec, COALESCE(u.code, v.code, '') AS unit, d.propose_purchase AS qty_pr, d.price_ref AS harga_pr, NULL AS id_dept, NULL AS coa
                FROM material_planning_base_on_produksi_detail d
                LEFT JOIN material_planning_base_on_produksi p ON p.so_number = d.so_number
                LEFT JOIN new_inventory_4 c ON c.code_lv4 = d.id_material
                LEFT JOIN accessories a ON a.id = d.id_material
                LEFT JOIN ms_satuan u ON u.id = c.id_unit
                LEFT JOIN ms_satuan v ON v.id = a.id_unit
                WHERE d.so_number IN ? AND d.status_app = 'Y' ORDER BY d.so_number, d.id" . $akhir, array($so)),
            $this->rows("SELECT d.id, d.no_pengajuan AS so, h.no_pr, 'pr depart' AS tipe, '' AS idmaterial, d.nm_barang AS nama, d.nm_barang AS kode,
                    d.spec, COALESCE(u.code, '') AS unit, d.qty AS qty_pr, d.harga AS harga_pr, h.id_dept, d.coa
                FROM rutin_non_planning_detail d
                JOIN rutin_non_planning_header h ON h.no_pengajuan = d.no_pengajuan
                LEFT JOIN ms_satuan u ON u.id = d.satuan
                WHERE d.no_pengajuan IN ? ORDER BY d.no_pengajuan, d.id" . $akhir, array($so))
        );
        $sudah = $this->sudah_po(array_column($rows, 'id'));
        foreach ($rows as &$r) {
            $kunci = $r['tipe'] . '|' . $r['id'];
            $r['ordered'] = isset($sudah[$kunci]) ? $sudah[$kunci] : 0.0;
            $r['sisa'] = max(0.0, round((float)$r['qty_pr'] - $r['ordered'], 2));
            $r['qty_pr'] = (float)$r['qty_pr'];
            $r['harga_pr'] = (float)$r['harga_pr'];
        }
        unset($r);
        return $rows;
    }

    /**
     * Nama item PR consultant dari rincian kasbon (header tidak punya nama item). Maksimal 255 karakter,
     * sepanjang dt_trans_po.namamaterial; sisanya diringkas "+N item lainnya".
     */
    public function nama_consultant($id)
    {
        $nama = array();
        foreach (self::RINCIAN_CONSULTANT as $t => $kolom) {
            foreach ($this->rows('SELECT ' . $kolom . ' AS nama FROM ' . DBCNL . '.kons_tr_kasbon_project_' . $t . ' WHERE id_header = ? AND deleted_at IS NULL ORDER BY id', array($id)) as $r) {
                $nama[] = trim((string)$r['nama']);
            }
        }
        $nama = array_values(array_unique(array_filter($nama, 'strlen')));
        $teks = implode(', ', $nama);
        for ($n = count($nama) - 1; $n > 0 && mb_strlen($teks) > 255; $n--) {
            $teks = implode(', ', array_slice($nama, 0, $n)) . ' +' . (count($nama) - $n) . ' item lainnya';
        }
        return mb_substr($teks, 0, 255);
    }

    /** Item dan qty PR consultant dari rincian kasbon: [id => [[nama, sisa, unit], ...]]. Rinciannya tidak punya satuan, jadi ditampilkan pcs. */
    private function rincian_consultant(array $ids)
    {
        $out = array();
        if (!$ids) return $out;
        foreach (self::RINCIAN_CONSULTANT as $t => $kolom) {
            foreach ($this->rows('SELECT id_header, ' . $kolom . ' AS nama, qty_pengajuan AS qty FROM ' . DBCNL . '.kons_tr_kasbon_project_' . $t . ' WHERE id_header IN ? AND deleted_at IS NULL ORDER BY id', array($ids)) as $r) {
                $out[$r['id_header']][] = array('nama' => trim((string)$r['nama']), 'sisa' => (float)$r['qty'], 'unit' => 'pcs');
            }
        }
        return $out;
    }

    private function sudah_po(array $ids)
    {
        if (!$ids) return array();
        $out = array();
        foreach ($this->rows("SELECT idpr, COALESCE(tipe,'') AS tipe, SUM(qty) AS q FROM dt_trans_po WHERE idpr IN ? GROUP BY idpr, COALESCE(tipe,'')", array(array_map('strval', $ids))) as $r) {
            $out[$r['tipe'] . '|' . $r['idpr']] = (float)$r['q'];
        }
        return $out;
    }

    /**
     * Daftar untuk halaman Pilih PR. $headers = hasil Pr_model::cariPurchaserequest().
     * PR Stok / Departemen tanpa sisa disembunyikan; Asset dan consultant mengikuti aturan halaman lama.
     */
    public function daftar(array $headers)
    {
        $tipe = array('pr material' => '', 'pr depart' => 'pr depart', 'pr asset' => 'pr asset', 'project consultant' => 'project consultant');
        $so = array();
        foreach ($headers as $h) {
            if ($h->tipe_pr === 'pr material' || $h->tipe_pr === 'pr depart') $so[] = $h->so_number;
        }
        $items = array();
        foreach ($this->items($so) as $r) $items[$r['tipe'] . '|' . $r['so']][] = $r;

        $consultant = array();
        foreach ($headers as $h) if ($h->tipe_pr === 'project consultant') $consultant[] = (string)$h->so_number;
        $rincian = $this->rincian_consultant($consultant);

        $out = array();
        foreach ($headers as $h) {
            if (!isset($tipe[$h->tipe_pr])) continue;
            $t = $tipe[$h->tipe_pr];
            $row = array('so' => (string)$h->so_number, 'no_pr' => $h->no_pr, 'tgl' => $h->tgl_so, 'requestor' => $h->nama_user,
                'tipe' => $t, 'param' => (string)$h->so_number, 'items' => array(), 'partial' => false, 'dept' => '');
            if ($t === '' || $t === 'pr depart') {
                $semua = isset($items[$t . '|' . $h->so_number]) ? $items[$t . '|' . $h->so_number] : array();
                foreach ($semua as $it) {
                    if ($it['ordered'] > 0) $row['partial'] = true;
                    if ($it['sisa'] > 0) $row['items'][] = $it;
                }
                if (!$row['items']) continue;
                $row['dept'] = (string)$row['items'][0]['id_dept'];
            } elseif ($t === 'pr asset') {
                $plan = $this->rows('SELECT id, code_plan, nama_asset, rev_qty FROM asset_planning WHERE no_pr = ?', array($h->no_pr));
                $sudah = $this->sudah_po(array_column($plan, 'id'));
                $total = 0;
                $ordered = 0;
                foreach ($plan as $p) {
                    $q = isset($sudah['pr asset|' . $p['id']]) ? $sudah['pr asset|' . $p['id']] : 0;
                    $total += (float)$p['rev_qty'];
                    $ordered += $q;
                    if ((float)$p['rev_qty'] > $q) $row['items'][] = array('nama' => $p['nama_asset'], 'sisa' => (float)$p['rev_qty'] - $q, 'unit' => 'Pcs');
                }
                if ($plan && $ordered >= $total) continue;
                if ($plan) $row['param'] = (string)$plan[0]['code_plan'];
                $row['partial'] = $ordered > 0;
            } else {
                if ($this->sudah_po(array($h->so_number))) {
                    $sudah = $this->sudah_po(array($h->so_number));
                    if (isset($sudah['project consultant|' . $h->so_number])) continue;
                }
                $row['items'] = isset($rincian[$h->so_number]) ? $rincian[$h->so_number] : array(array('nama' => 'Project consultant', 'sisa' => 1, 'unit' => 'Item'));
            }
            $out[] = $row;
        }
        return $out;
    }

    /** RFQ yang masih berjalan per item PR: "tipe|id" => [id, no_rfq, status]. */
    public function rfq_aktif()
    {
        $tipe = array('stok' => '', 'departemen' => 'pr depart', 'asset' => 'pr asset');
        $out = array();
        foreach ($this->rows("SELECT i.id_pr_detail, r.jenis_pr, r.id, r.no_rfq, r.status FROM tr_rfq_item i JOIN tr_rfq r ON r.id = i.id_rfq WHERE r.status <> 'po'") as $r) {
            $out[$tipe[$r['jenis_pr']] . '|' . $r['id_pr_detail']] = array('id' => (int)$r['id'], 'no_rfq' => $r['no_rfq'], 'status' => $r['status']);
        }
        return $out;
    }

    /**
     * Cocokkan baris form dengan sisa PR. $input[id] = [on, qty, harga, jenis]. Mengembalikan item yang diambil.
     * Melempar InvalidArgumentException dengan pesan untuk user.
     */
    public static function pilih(array $items, array $input, $mode)
    {
        if (!in_array($mode, array('penuh', 'partial'), true)) throw new InvalidArgumentException('Pilih Pengambilan PR (Penuh / Partial).');
        $ambil = array();
        $semua = true;
        foreach ($items as $it) {
            if ($it['sisa'] <= 0) continue;
            $in = isset($input[$it['id']]) && is_array($input[$it['id']]) ? $input[$it['id']] : array();
            if (empty($in['on'])) {
                $semua = false;
                continue;
            }
            $qty = (float)str_replace(',', '', (string)(isset($in['qty']) ? $in['qty'] : ''));
            $harga = (float)str_replace(',', '', (string)(isset($in['harga']) ? $in['harga'] : ''));
            $jenis = isset($in['jenis']) ? (string)$in['jenis'] : '';
            if ($qty <= 0 || $qty > $it['sisa'] + 0.00001) throw new InvalidArgumentException('PO Qty "' . $it['nama'] . '" harus lebih dari 0 dan tidak melebihi sisa (' . $it['sisa'] . ').');
            if ($harga <= 0) throw new InvalidArgumentException('Unit Price "' . $it['nama'] . '" wajib diisi.');
            if (!in_array($jenis, self::JENIS_ITEM, true)) throw new InvalidArgumentException('Pilih Jenis (Barang / Jasa) untuk "' . $it['nama'] . '".');
            if ($qty < $it['sisa'] - 0.00001) $semua = false;
            $ambil[] = $it + array('qty' => $qty, 'harga' => $harga, 'jenis' => $jenis);
        }
        if (!$ambil) throw new InvalidArgumentException('Centang minimal satu item.');
        if ($mode === 'penuh' && !$semua) throw new InvalidArgumentException('Pengambilan Penuh: semua item PR harus dicentang dengan qty penuh.');
        if ($mode === 'partial' && $semua) throw new InvalidArgumentException('Semua sisa PR diambil; pilih Pengambilan Penuh.');
        return $ambil;
    }

    private function rows($sql, $bind = array())
    {
        $q = $this->db->query($sql, $bind);
        if ($q === false) throw new RuntimeException('Query PR gagal.');
        return $q->result_array();
    }
}
