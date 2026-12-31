<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/Rfq_rules.php';

/**
 * RFQ to-be (tr_rfq*). Kesalahan yang boleh ditampilkan ke user dilempar sebagai InvalidArgumentException.
 * Semua penulisan lewat write(): satu kunci bernama (nomor urut dan cek item ganda) dan satu transaksi.
 */
class Rfq_model extends CI_Model
{
    const JENIS = array('stok' => 'Stok', 'departemen' => 'Departemen', 'asset' => 'Asset');
    const E_COMMERCE_TOP = array(array('grp' => 'DP', 'pct' => 100, 'ket' => 'Bayar di muka (e-commerce)'));

    private function rows($sql, $bind = array())
    {
        $query = $this->db->query($sql, $bind);
        if ($query === false) {
            throw new RuntimeException('Query RFQ gagal.');
        }
        return $query->result_array();
    }

    private function exec($ok)
    {
        if ($ok === false) {
            throw new RuntimeException('Gagal menyimpan data RFQ.');
        }
    }

    private function write($callback)
    {
        $lock = $this->rows("SELECT GET_LOCK('tr_rfq_write', 10) AS ok");
        if ((int)$lock[0]['ok'] !== 1) {
            throw new InvalidArgumentException('Sistem sedang memproses RFQ lain, coba lagi.');
        }
        try {
            $this->exec($this->db->trans_begin());
            try {
                $result = $callback();
                if ($this->db->trans_status() === false || $this->db->trans_commit() === false) {
                    throw new RuntimeException('Transaksi RFQ gagal.');
                }
                return $result;
            } catch (Throwable $e) {
                $this->db->trans_rollback();
                throw $e;
            }
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('tr_rfq_write')");
        }
    }

    public function user_names(array $ids)
    {
        $ids = array_values(array_filter(array_unique($ids), 'strlen'));
        if (!$ids) return array();
        $out = array();
        foreach ($this->db->select('id_user, nm_lengkap')->where_in('id_user', $ids)->get('users')->result_array() as $u) {
            $out[$u['id_user']] = $u['nm_lengkap'];
        }
        return $out;
    }

    private function department_names()
    {
        $hris = $this->load->database('hris', true);
        $out = array();
        foreach ($hris->select('id, name')->get('departments')->result_array() as $d) {
            $out[$d['id']] = $d['name'];
        }
        return $out;
    }

    /**
     * Item PR yang bisa dibuatkan RFQ: metode pembelian PO, sudah disetujui, PR belum ditutup,
     * belum ada di RFQ mana pun, dan masih ada sisa qty yang belum di-PO. Kunci: "jenis:id_detail".
     */
    public function pr_items()
    {
        $sql = "
            SELECT 'stok' AS jenis, d.id AS id_detail, h.so_number, h.no_pr, '' AS id_dept, h.created_by,
                   COALESCE(NULLIF(c.code,''), a.id_stock, '') AS kode, COALESCE(NULLIF(c.nama,''), a.stock_name, d.id_material) AS nm_item,
                   d.note AS spec, d.propose_purchase AS qty, COALESCE(u1.code, u2.code, '') AS unit, d.price_ref AS harga
              FROM material_planning_base_on_produksi_detail d
              JOIN material_planning_base_on_produksi h ON h.so_number = d.so_number
              LEFT JOIN new_inventory_4 c ON c.code_lv4 = d.id_material
              LEFT JOIN accessories a ON a.id = d.id_material
              LEFT JOIN ms_satuan u1 ON u1.id = c.id_unit
              LEFT JOIN ms_satuan u2 ON u2.id = a.id_unit
             WHERE h.metode_pembelian = '1' AND h.close_pr IS NULL AND d.status_app = 'Y'
            UNION ALL
            SELECT 'departemen', d.id, h.no_pengajuan, h.no_pr, h.id_dept, h.created_by,
                   '', d.nm_barang, d.spec, d.qty, COALESCE(u.code, ''), d.harga
              FROM rutin_non_planning_detail d
              JOIN rutin_non_planning_header h ON h.no_pengajuan = d.no_pengajuan
              LEFT JOIN ms_satuan u ON u.id = d.satuan
             WHERE h.metode_pembelian = '1' AND h.close_pr IS NULL AND h.sts_app = 'Y'
            UNION ALL
            SELECT 'asset', d.id, h.id, h.no_pr, '', h.created_by,
                   d.id_barang, d.nm_barang, d.spec, d.qty, COALESCE(u.code, d.satuan, ''), d.nilai_pr
              FROM tran_pr_detail d
              JOIN tran_pr_header h ON h.no_pr = d.no_pr
              LEFT JOIN ms_satuan u ON u.id = d.satuan
             WHERE h.metode_pembelian = '1' AND h.close_pr IS NULL AND h.app_status_3 = 'Y'";

        $taken = array();
        foreach ($this->rows('SELECT i.id_pr_detail, r.jenis_pr FROM tr_rfq_item i JOIN tr_rfq r ON r.id = i.id_rfq') as $row) {
            $taken[$row['jenis_pr'] . ':' . $row['id_pr_detail']] = true;
        }
        $ordered = array();
        foreach ($this->rows("SELECT COALESCE(tipe,'') AS tipe, idpr, SUM(qty) AS qty FROM dt_trans_po GROUP BY COALESCE(tipe,''), idpr") as $row) {
            $jenis = $row['tipe'] === 'pr depart' ? 'departemen' : ($row['tipe'] === 'pr asset' ? 'asset' : ($row['tipe'] === '' ? 'stok' : null));
            if ($jenis !== null) $ordered[$jenis . ':' . $row['idpr']] = (float)$row['qty'];
        }

        $dept = $this->department_names();
        $rows = $this->rows($sql);
        $users = $this->user_names(array_column($rows, 'created_by'));
        $out = array();
        foreach ($rows as $row) {
            $key = $row['jenis'] . ':' . $row['id_detail'];
            $qty = (float)$row['qty'] - (isset($ordered[$key]) ? $ordered[$key] : 0);
            if (isset($taken[$key]) || isset($out[$key]) || $qty <= 0) continue;
            $row['qty'] = $qty;
            $row['harga'] = (float)$row['harga'];
            $row['dept'] = isset($dept[$row['id_dept']]) ? $dept[$row['id_dept']] : '';
            $row['requestor'] = isset($users[$row['created_by']]) ? $users[$row['created_by']] : '';
            $out[$key] = $row;
        }
        return $out;
    }

    /** Supplier aktif, urut penilaian tertinggi lalu nama. */
    public function suppliers()
    {
        return $this->rows("
            SELECT s.id, s.kode_supplier, s.nama, s.email, s.pkp, s.jenis, p.rata, COALESCE(p.jumlah,0) AS jumlah
              FROM new_supplier s
              LEFT JOIN (SELECT id_supplier, ROUND(AVG(skor),1) AS rata, COUNT(*) AS jumlah FROM supplier_penilaian GROUP BY id_supplier) p ON p.id_supplier = s.id
             WHERE s.deleted_by IS NULL AND s.aktif = 1
             ORDER BY p.rata IS NULL, p.rata DESC, s.nama");
    }

    private function active_supplier($id)
    {
        foreach ($this->suppliers() as $s) {
            if ((string)$s['id'] === (string)$id) return $s;
        }
        throw new InvalidArgumentException('Supplier tidak ditemukan atau sudah nonaktif.');
    }

    /** RFQ lengkap (item, supplier, harga, total) atau null. */
    public function get($id)
    {
        $head = $this->rows('SELECT * FROM tr_rfq WHERE id = ?', array((int)$id));
        if (!$head) return null;
        $rfq = $head[0];
        $rfq['items'] = $this->rows('SELECT * FROM tr_rfq_item WHERE id_rfq = ? ORDER BY id', array($rfq['id']));
        $rfq['suppliers'] = array();
        $ecom = 0;
        foreach ($this->rows("
            SELECT rs.*, s.nama, s.email, s.address, s.pkp, s.jenis, p.rata, COALESCE(p.jumlah,0) AS jumlah,
                   po.no_surat AS po_surat, po.status AS po_status, po.reject_reason AS po_reject
              FROM tr_rfq_supplier rs
              JOIN new_supplier s ON s.id = rs.id_supplier
              LEFT JOIN (SELECT id_supplier, ROUND(AVG(skor),1) AS rata, COUNT(*) AS jumlah FROM supplier_penilaian GROUP BY id_supplier) p ON p.id_supplier = s.id
              LEFT JOIN tr_purchase_order po ON po.no_po = CONVERT(rs.po_no USING latin1)
             WHERE rs.id_rfq = ? ORDER BY rs.sub_no", array($rfq['id'])) as $s) {
            $s['is_ecom'] = $s['jenis'] === 'ecom';
            if ($s['is_ecom']) {
                $ecom++;
                $s['nama'] = 'E-commerce' . ($ecom > 1 ? ' #' . $ecom : '');
            }
            $s['top'] = $s['top_json'] ? json_decode($s['top_json'], true) : array();
            $s['harga'] = array();
            $rfq['suppliers'][$s['id']] = $s;
        }
        foreach ($this->rows('SELECT h.* FROM tr_rfq_harga h JOIN tr_rfq_supplier rs ON rs.id = h.id_rfq_supplier WHERE rs.id_rfq = ?', array($rfq['id'])) as $h) {
            $rfq['suppliers'][$h['id_rfq_supplier']]['harga'][$h['id_rfq_item']] = $h;
        }
        foreach ($rfq['suppliers'] as &$s) {
            $sub = 0;
            foreach ($rfq['items'] as $it) {
                if (isset($s['harga'][$it['id']])) $sub += $s['harga'][$it['id']]['harga'] * $it['qty'];
            }
            $s['total'] = $s['status'] === 'dicatat' ? Rfq_rules::totals($sub, $s['ongkir'], $s['pkp']) : null;
        }
        unset($s);
        return $rfq;
    }

    /** [id_supplier_rfq][id_item] = harga, hanya supplier yang harganya dicatat. */
    public static function price_matrix(array $rfq)
    {
        $out = array();
        foreach ($rfq['suppliers'] as $id => $s) {
            if ($s['status'] !== 'dicatat') continue;
            foreach ($s['harga'] as $item => $h) {
                $out[$id][$item] = (float)$h['harga'];
            }
        }
        return $out;
    }

    /** Ringkasan pemenang per supplier: PO hanya berisi item yang dimenangkannya. */
    public static function winners(array $rfq, array $picks)
    {
        $out = array();
        foreach ($rfq['items'] as $it) {
            $sid = isset($picks[$it['id']]) ? $picks[$it['id']] : null;
            if (!$sid || !isset($rfq['suppliers'][$sid]['harga'][$it['id']])) continue;
            if (!isset($out[$sid])) $out[$sid] = array('supplier' => $rfq['suppliers'][$sid], 'items' => array(), 'sub' => 0);
            $out[$sid]['items'][] = $it;
            $out[$sid]['sub'] += $rfq['suppliers'][$sid]['harga'][$it['id']]['harga'] * $it['qty'];
        }
        foreach ($out as &$g) {
            $g['total'] = Rfq_rules::totals($g['sub'], $g['supplier']['ongkir'], $g['supplier']['pkp']);
        }
        unset($g);
        return $out;
    }

    public static function picks(array $rfq, $kolom)
    {
        $out = array();
        foreach ($rfq['items'] as $it) {
            if (!empty($it[$kolom])) $out[$it['id']] = $it[$kolom];
        }
        return $out;
    }

    public function listing(array $statuses = array())
    {
        if ($statuses) $this->db->where_in('status', $statuses);
        $out = array();
        foreach ($this->db->select('id')->order_by('no_rfq', 'desc')->limit(500)->get('tr_rfq')->result_array() as $row) {
            $out[] = $this->get($row['id']);
        }
        return $out;
    }

    public function count_status(array $statuses)
    {
        return $this->db->where_in('status', $statuses)->count_all_results('tr_rfq');
    }

    /** [id_rfq => alasan penolakan terakhir] */
    public function reject_reasons(array $ids)
    {
        if (!$ids) return array();
        return array_column($this->rows("SELECT id_rfq, alasan FROM tr_rfq_approval_log WHERE aksi = 'tolak' AND id_rfq IN ? ORDER BY id", array($ids)), 'alasan', 'id_rfq');
    }

    public function logs($id)
    {
        $logs = $this->rows('SELECT * FROM tr_rfq_approval_log WHERE id_rfq = ? ORDER BY id', array((int)$id));
        $names = $this->user_names(array_column($logs, 'created_by'));
        foreach ($logs as &$l) {
            $l['nama'] = isset($names[$l['created_by']]) ? $names[$l['created_by']] : $l['created_by'];
        }
        unset($l);
        return $logs;
    }

    private function log($id, $aksi, $user, $alasan = null, $detail = null)
    {
        $this->exec($this->db->insert('tr_rfq_approval_log', array('id_rfq' => $id, 'aksi' => $aksi, 'alasan' => $alasan,
            'detail' => $detail, 'created_by' => $user, 'created_at' => date('Y-m-d H:i:s'))));
    }

    private function touch($id, array $data, $user)
    {
        $this->exec($this->db->update('tr_rfq', $data + array('updated_by' => $user, 'updated_at' => date('Y-m-d H:i:s')), array('id' => $id)));
    }

    /** RFQ terkunci di dalam write(); ditolak bila statusnya tidak sesuai. */
    private function locked($id, array $statuses)
    {
        $row = $this->rows('SELECT id FROM tr_rfq WHERE id = ? FOR UPDATE', array((int)$id));
        $rfq = $row ? $this->get($row[0]['id']) : null;
        if (!$rfq) throw new InvalidArgumentException('RFQ tidak ditemukan.');
        if (!in_array($rfq['status'], $statuses, true)) {
            throw new InvalidArgumentException('Tidak bisa diproses: status RFQ ' . Rfq_rules::status_label($rfq['status']) . '.');
        }
        return $rfq;
    }

    private function supplier_of(array $rfq, $sid)
    {
        if (!isset($rfq['suppliers'][(int)$sid])) throw new InvalidArgumentException('Supplier RFQ tidak ditemukan.');
        return $rfq['suppliers'][(int)$sid];
    }

    /** Jenis PR RFQ dari tipe_pr baris Create PO; project consultant tidak lewat RFQ. */
    private static function jenis_dari_tipe($tipe)
    {
        $map = array('' => 'stok', 'pr depart' => 'departemen', 'pr asset' => 'asset');
        return isset($map[(string)$tipe]) ? $map[(string)$tipe] : null;
    }

    /**
     * Data untuk mengisi Create PO dari RFQ yang disetujui: hanya item yang dimenangkan supplier itu.
     * $sid = tr_rfq_supplier.id. Melempar InvalidArgumentException bila tidak boleh dibuatkan PO.
     */
    public function po_context($id, $sid)
    {
        $rfq = $this->get((int)$id);
        if (!$rfq || $rfq['status'] !== 'disetujui') throw new InvalidArgumentException('RFQ belum disetujui atau semua PO-nya sudah dibuat.');
        $winners = self::winners($rfq, self::picks($rfq, 'id_menang'));
        if (!isset($winners[(int)$sid])) throw new InvalidArgumentException('Supplier ini bukan pemenang RFQ.');
        $supplier = $winners[(int)$sid]['supplier'];
        if ($supplier['po_no']) throw new InvalidArgumentException('PO untuk supplier ini sudah dibuat.');
        $row = $this->rows('SELECT kode_supplier FROM new_supplier WHERE id = ?', array($supplier['id_supplier']));
        $items = array();
        foreach ($winners[(int)$sid]['items'] as $it) {
            $h = $supplier['harga'][$it['id']];
            $items[$it['id_pr_detail']] = array('so_number' => $it['so_number'], 'harga' => (float)$h['harga'],
                'deskripsi' => (string)($h['spec_ditawarkan'] ?: $it['spec_diminta']), 'qty' => (float)$it['qty']);
        }
        $putusan = $this->rows("SELECT aksi, alasan, created_at FROM tr_rfq_approval_log WHERE id_rfq = ? AND aksi IN ('setuju','ubah') ORDER BY id DESC LIMIT 1", array($rfq['id']));
        $info = array('id_rfq' => (int)$rfq['id'], 'no_rfq' => $rfq['no_rfq'], 'pemenang' => $supplier['nama'], 'item' => count($items), 'total_item' => count($rfq['items']),
            'penawaran' => count(self::price_matrix($rfq)), 'top' => $supplier['top'], 'alasan' => $rfq['alasan_pilih'],
            'disetujui' => $putusan ? $putusan[0]['created_at'] : null, 'ubah' => $putusan && $putusan[0]['aksi'] === 'ubah' ? $putusan[0]['alasan'] : '');
        return array('info' => $info, 'keterangan' => (string)$rfq['keterangan'], 'file_nama' => $supplier['file_path'] ? (string)$supplier['file_nama'] : '',
            'id' => (int)$rfq['id'], 'sid' => (int)$sid, 'no_rfq' => $rfq['no_rfq'], 'jenis' => $rfq['jenis_pr'],
            'kode_supplier' => $row[0]['kode_supplier'], 'nama_supplier' => $supplier['nama'],
            'pkp' => $supplier['pkp'] === null || (int)$supplier['pkp'] === 1, 'ongkir' => (float)$supplier['ongkir'],
            'top' => $supplier['top'], 'items' => $items);
    }

    /** File penawaran supplier: [path relatif application/, nama asli] atau null. */
    public function quote_file($id, $sid)
    {
        $row = $this->rows('SELECT file_path, file_nama FROM tr_rfq_supplier WHERE id = ? AND id_rfq = ?', array((int)$sid, (int)$id));
        return $row && $row[0]['file_path'] ? array($row[0]['file_path'], $row[0]['file_nama']) : null;
    }

    /**
     * Gerbang simpan PO, dipanggil di dalam transaksi PO. $dt = baris item yang dicentang.
     * Tanpa RFQ: item yang sedang di RFQ ditolak, item lain wajib alasan penunjukan langsung.
     */
    public function po_check(array $dt, $kode_supplier, $id_rfq, $sid, $alasan)
    {
        $checked = array();
        foreach ($dt as $row) {
            if (!isset($row['checked_point'])) continue;
            $jenis = self::jenis_dari_tipe(isset($row['tipe_pr']) ? $row['tipe_pr'] : '');
            if ($jenis !== null) $checked[] = $jenis . ':' . $row['idpr'];
        }
        if ($id_rfq) {
            $this->rows('SELECT id FROM tr_rfq WHERE id = ? FOR UPDATE', array((int)$id_rfq));
            $ctx = $this->po_context($id_rfq, $sid);
            if ((string)$kode_supplier !== (string)$ctx['kode_supplier']) return 'Supplier PO harus pemenang RFQ: ' . $ctx['nama_supplier'] . '.';
            $wajib = array();
            foreach (array_keys($ctx['items']) as $detail) $wajib[] = $ctx['jenis'] . ':' . $detail;
            sort($wajib);
            sort($checked);
            return $wajib === $checked ? null : 'PO dari RFQ harus berisi persis item yang dimenangkan supplier ini.';
        }
        if (!$checked) return null;
        $aktif = array();
        foreach ($this->rows("SELECT i.id_pr_detail, r.jenis_pr, r.no_rfq FROM tr_rfq_item i JOIN tr_rfq r ON r.id = i.id_rfq WHERE r.status <> 'po'") as $row) {
            $aktif[$row['jenis_pr'] . ':' . $row['id_pr_detail']] = $row['no_rfq'];
        }
        foreach ($checked as $key) {
            if (isset($aktif[$key])) return 'Ada item yang sedang / sudah di ' . $aktif[$key] . '. Buat PO dari menu Perbandingan Penawaran.';
        }
        return trim((string)$alasan) === '' ? 'Item ini belum lewat RFQ. Isi alasan penunjukan langsung.' : null;
    }

    /** Dipanggil di dalam transaksi PO setelah PO tersimpan. */
    public function po_link($id_rfq, $sid, $no_po, $user)
    {
        $this->exec($this->db->update('tr_rfq_supplier', array('po_no' => $no_po), array('id' => (int)$sid, 'id_rfq' => (int)$id_rfq)));
        $rfq = $this->get((int)$id_rfq);
        foreach (array_keys(self::winners($rfq, self::picks($rfq, 'id_menang'))) as $winner) {
            if (!$rfq['suppliers'][$winner]['po_no']) return;
        }
        $this->touch($rfq['id'], array('status' => 'po'), $user);
    }

    public function create(array $keys, array $supplier_ids, $keterangan, $token, $user)
    {
        if (!preg_match('/^[a-f0-9]{32}$/', (string)$token)) throw new InvalidArgumentException('Form kedaluwarsa, muat ulang halaman.');
        return $this->write(function () use ($keys, $supplier_ids, $keterangan, $token, $user) {
            $dup = $this->rows('SELECT id, no_rfq FROM tr_rfq WHERE request_token = ?', array($token));
            if ($dup) return $dup[0];

            $available = $this->pr_items();
            $items = array();
            foreach (array_unique($keys) as $key) {
                if (!isset($available[$key])) throw new InvalidArgumentException('Ada item PR yang sudah tidak bisa dibuatkan RFQ. Pilih ulang item.');
                $items[] = $available[$key];
            }
            $error = Rfq_rules::check_items($items);
            if ($error) throw new InvalidArgumentException($error);

            $supplier_ids = array_values(array_unique(array_map('intval', $supplier_ids)));
            if (!$supplier_ids) throw new InvalidArgumentException('Supplier belum dipilih. Pilih minimal satu supplier.');
            $active = array_column($this->suppliers(), null, 'id');
            foreach ($supplier_ids as $sid) {
                if (!isset($active[$sid])) throw new InvalidArgumentException('Supplier tidak ditemukan atau sudah nonaktif.');
            }

            $now = date('Y-m-d H:i:s');
            $last = $this->rows('SELECT MAX(no_rfq) AS no FROM tr_rfq WHERE no_rfq LIKE ?', array('RFQ-' . date('ym') . '-%'));
            $no = Rfq_rules::next_number($last[0]['no'], date('Y-m-d'));
            $this->exec($this->db->insert('tr_rfq', array('no_rfq' => $no, 'tanggal' => date('Y-m-d'), 'jenis_pr' => $items[0]['jenis'],
                'keterangan' => $keterangan, 'status' => 'penawaran', 'created_by' => $user, 'created_at' => $now, 'request_token' => $token)));
            $id = $this->db->insert_id();
            foreach ($items as $it) {
                $this->exec($this->db->insert('tr_rfq_item', array('id_rfq' => $id, 'id_pr_detail' => $it['id_detail'], 'so_number' => $it['so_number'],
                    'no_pr' => $it['no_pr'], 'kode' => (string)$it['kode'], 'nm_item' => (string)$it['nm_item'], 'dept' => $it['dept'],
                    'spec_diminta' => $it['spec'], 'qty' => $it['qty'], 'unit' => (string)$it['unit'], 'harga_pr' => $it['harga'])));
            }
            foreach ($supplier_ids as $i => $sid) {
                $this->exec($this->db->insert('tr_rfq_supplier', array('id_rfq' => $id, 'id_supplier' => $sid, 'sub_no' => $i + 1)));
            }
            return array('id' => $id, 'no_rfq' => $no);
        });
    }

    public function save_spec($id, array $spec, $user)
    {
        return $this->write(function () use ($id, $spec, $user) {
            $rfq = $this->locked($id, array('penawaran'));
            foreach ($rfq['items'] as $it) {
                if (!isset($spec[$it['id']]) || !is_string($spec[$it['id']])) continue;
                $this->exec($this->db->update('tr_rfq_item', array('spec_diminta' => trim($spec[$it['id']])), array('id' => $it['id'])));
            }
            $this->touch($rfq['id'], array(), $user);
            return $rfq;
        });
    }

    /** Tambah supplier selagi penawaran terbuka. E-commerce boleh lebih dari satu baris harga. */
    public function add_supplier($id, $supplier_id, $user)
    {
        return $this->write(function () use ($id, $supplier_id, $user) {
            $rfq = $this->locked($id, array('penawaran'));
            $supplier = $this->active_supplier($supplier_id);
            $next = 1;
            foreach ($rfq['suppliers'] as $s) {
                if ((int)$s['id_supplier'] === (int)$supplier['id'] && $supplier['jenis'] !== 'ecom') {
                    throw new InvalidArgumentException('Supplier sudah diundang.');
                }
                $next = max($next, $s['sub_no'] + 1);
            }
            $this->exec($this->db->insert('tr_rfq_supplier', array('id_rfq' => $rfq['id'], 'id_supplier' => $supplier['id'], 'sub_no' => $next)));
            $this->touch($rfq['id'], array(), $user);
            return $rfq;
        });
    }

    /**
     * Catat harga dari supplier. $data: harga[id_item], spec[id_item], top (baris), lead_time, berlaku_sd,
     * catatan, ongkir, link, tgl_cek. $file = [path, nama] atau null (file lama dipertahankan).
     */
    public function save_quote($id, $sid, array $data, $file, $user)
    {
        return $this->write(function () use ($id, $sid, $data, $file, $user) {
            $rfq = $this->locked($id, array('penawaran'));
            $s = $this->supplier_of($rfq, $sid);
            if ($s['status'] === 'tidak') throw new InvalidArgumentException('Supplier ditandai tidak menawar. Batalkan dulu tandanya.');

            $harga = array();
            foreach ($rfq['items'] as $it) {
                $value = isset($data['harga'][$it['id']]) ? $data['harga'][$it['id']] : '';
                if (!is_numeric($value) || $value <= 0) throw new InvalidArgumentException('Isi harga semua item.');
                $spec = isset($data['spec'][$it['id']]) && is_string($data['spec'][$it['id']]) ? trim($data['spec'][$it['id']]) : '';
                $harga[] = array('id_rfq_supplier' => $s['id'], 'id_rfq_item' => $it['id'], 'harga' => $value, 'spec_ditawarkan' => $spec ?: null);
            }

            $text = function ($key, $max) use ($data) {
                return isset($data[$key]) && is_string($data[$key]) && trim($data[$key]) !== '' ? mb_substr(trim($data[$key]), 0, $max) : null;
            };
            $date = function ($key) use ($text) {
                $value = $text($key, 10);
                if ($value !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) throw new InvalidArgumentException('Format tanggal tidak valid.');
                return $value;
            };
            $update = array('status' => 'dicatat', 'dicatat_at' => date('Y-m-d H:i:s'), 'lead_time' => $text('lead_time', 100), 'catatan' => $text('catatan', 2000));
            if ($s['is_ecom']) {
                $ongkir = isset($data['ongkir']) && $data['ongkir'] !== '' ? $data['ongkir'] : 0;
                if (!is_numeric($ongkir) || $ongkir < 0) throw new InvalidArgumentException('Ongkos kirim tidak boleh minus.');
                $update += array('ongkir' => $ongkir, 'link' => $text('link', 1000), 'tgl_cek' => $date('tgl_cek'),
                    'top_json' => json_encode(self::E_COMMERCE_TOP));
                if (!$update['link']) throw new InvalidArgumentException('Link produk wajib diisi.');
                if (!$update['tgl_cek']) throw new InvalidArgumentException('Isi tanggal cek harga.');
                if (!$file && !$s['file_path']) throw new InvalidArgumentException('Screenshot halaman produk wajib.');
            } else {
                $top = array();
                foreach (isset($data['top']) && is_array($data['top']) ? $data['top'] : array() as $row) {
                    $top[] = array('grp' => isset($row['grp']) ? $row['grp'] : '', 'pct' => isset($row['pct']) ? $row['pct'] : 0,
                        'ket' => isset($row['ket']) && is_string($row['ket']) ? trim($row['ket']) : '');
                }
                $error = Rfq_rules::check_top($top);
                if ($error) throw new InvalidArgumentException($error);
                $update += array('top_json' => json_encode($top), 'berlaku_sd' => $date('berlaku_sd'));
            }
            if ($file) $update += array('file_path' => $file[0], 'file_nama' => $file[1]);

            $this->exec($this->db->update('tr_rfq_supplier', $update, array('id' => $s['id'])));
            $this->exec($this->db->delete('tr_rfq_harga', array('id_rfq_supplier' => $s['id'])));
            $this->exec($this->db->insert_batch('tr_rfq_harga', $harga));
            $this->touch($rfq['id'], array(), $user);
            return $rfq;
        });
    }

    /** $alasan string = tidak menawar; null = batalkan tandanya. */
    public function no_quote($id, $sid, $alasan, $user)
    {
        return $this->write(function () use ($id, $sid, $alasan, $user) {
            $rfq = $this->locked($id, array('penawaran'));
            $s = $this->supplier_of($rfq, $sid);
            if ($alasan !== null) {
                if (trim($alasan) === '') throw new InvalidArgumentException('Pilih alasan.');
                if ($s['status'] !== 'menunggu') throw new InvalidArgumentException('Harga supplier ini sudah dicatat.');
                $update = array('status' => 'tidak', 'alasan_tidak' => mb_substr(trim($alasan), 0, 500));
            } else {
                if ($s['status'] !== 'tidak') throw new InvalidArgumentException('Supplier ini tidak ditandai tidak menawar.');
                $update = array('status' => 'menunggu', 'alasan_tidak' => null);
            }
            $this->exec($this->db->update('tr_rfq_supplier', $update, array('id' => $s['id'])));
            $this->touch($rfq['id'], array(), $user);
            return $rfq;
        });
    }

    public function close($id, $user)
    {
        return $this->write(function () use ($id, $user) {
            $rfq = $this->locked($id, array('penawaran'));
            $error = Rfq_rules::check_close($rfq['suppliers']);
            if ($error) throw new InvalidArgumentException($error);
            $this->touch($rfq['id'], array('status' => 'perbandingan', 'closed_by' => $user, 'closed_at' => date('Y-m-d H:i:s')), $user);
            $this->log($rfq['id'], 'tutup', $user);
            return $rfq;
        });
    }

    /** Buka kembali selama belum diajukan (atau setelah ditolak); pemilihan direset. */
    public function reopen($id, $user)
    {
        return $this->write(function () use ($id, $user) {
            $rfq = $this->locked($id, array('perbandingan', 'ditolak'));
            $this->exec($this->db->update('tr_rfq_item', array('id_usul' => null, 'id_menang' => null), array('id_rfq' => $rfq['id'])));
            $this->touch($rfq['id'], array('status' => 'penawaran', 'closed_by' => null, 'closed_at' => null, 'alasan_pilih' => null, 'pic_rfq' => null), $user);
            $this->log($rfq['id'], 'buka', $user);
            return $rfq;
        });
    }

    private function pick_text(array $rfq, array $picks)
    {
        $out = array();
        foreach ($rfq['items'] as $it) {
            $out[] = $it['nm_item'] . ': ' . $rfq['suppliers'][$picks[$it['id']]]['nama'];
        }
        return implode('; ', $out);
    }

    public function submit($id, array $picks, $alasan, $pic, $user)
    {
        return $this->write(function () use ($id, $picks, $alasan, $pic, $user) {
            $rfq = $this->locked($id, array('perbandingan', 'ditolak'));
            $error = Rfq_rules::check_winners(array_column($rfq['items'], 'id'), $picks, self::price_matrix($rfq));
            if ($error) throw new InvalidArgumentException($error);
            $alasan = trim((string)$alasan);
            $pic = trim((string)$pic);
            if ($alasan === '') throw new InvalidArgumentException('Isi alasan pemilihan.');
            if ($pic === '') throw new InvalidArgumentException('Isi PIC RFQ dan tabel perbandingan.');
            foreach ($rfq['items'] as $it) {
                $this->exec($this->db->update('tr_rfq_item', array('id_usul' => (int)$picks[$it['id']], 'id_menang' => null), array('id' => $it['id'])));
            }
            $this->touch($rfq['id'], array('status' => 'approval', 'alasan_pilih' => $alasan, 'pic_rfq' => mb_substr($pic, 0, 255),
                'diajukan_by' => $user, 'diajukan_at' => date('Y-m-d H:i:s'), 'diputus_by' => null, 'diputus_at' => null), $user);
            $this->log($rfq['id'], 'ajukan', $user, $alasan, $this->pick_text($rfq, $picks));
            return $rfq;
        });
    }

    /** $aksi: setuju | ubah (pemenang lain, alasan wajib) | tolak (alasan wajib). */
    public function decide($id, $aksi, array $picks, $alasan, $user)
    {
        return $this->write(function () use ($id, $aksi, $picks, $alasan, $user) {
            $rfq = $this->locked($id, array('approval'));
            $error = Rfq_rules::check_approver($rfq['diajukan_by'], $user);
            if ($error) throw new InvalidArgumentException($error);
            $alasan = trim((string)$alasan);
            $usul = self::picks($rfq, 'id_usul');
            $now = array('diputus_by' => $user, 'diputus_at' => date('Y-m-d H:i:s'));

            if ($aksi === 'tolak') {
                if ($alasan === '') throw new InvalidArgumentException('Isi alasan penolakan.');
                $this->touch($rfq['id'], array('status' => 'ditolak') + $now, $user);
                $this->log($rfq['id'], 'tolak', $user, $alasan);
                return $rfq;
            }
            if ($aksi === 'setuju') {
                $picks = $usul;
                $detail = $this->pick_text($rfq, $picks);
                $alasan = null;
            } elseif ($aksi === 'ubah') {
                $error = Rfq_rules::check_winners(array_column($rfq['items'], 'id'), $picks, self::price_matrix($rfq));
                if ($error) throw new InvalidArgumentException($error);
                $changed = Rfq_rules::changed($usul, $picks);
                if (!$changed) throw new InvalidArgumentException('Pemenang masih sama dengan usulan; pakai Approve.');
                if ($alasan === '') throw new InvalidArgumentException('Isi alasan memilih supplier lain.');
                $names = array_column($rfq['items'], 'nm_item', 'id');
                $lines = array();
                foreach ($changed as $item => $pair) {
                    $lines[] = $names[$item] . ': ' . $rfq['suppliers'][$pair[0]]['nama'] . ' → ' . $rfq['suppliers'][$pair[1]]['nama'];
                }
                $detail = implode('; ', $lines);
            } else {
                throw new InvalidArgumentException('Aksi tidak dikenal.');
            }
            foreach ($rfq['items'] as $it) {
                $this->exec($this->db->update('tr_rfq_item', array('id_menang' => (int)$picks[$it['id']]), array('id' => $it['id'])));
            }
            $this->touch($rfq['id'], array('status' => 'disetujui') + $now, $user);
            $this->log($rfq['id'], $aksi, $user, $alasan, $detail);
            return $rfq;
        });
    }
}
