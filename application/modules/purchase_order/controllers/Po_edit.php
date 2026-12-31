<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';
require_once __DIR__ . '/../libraries/Po_v2.php';
require_once __DIR__ . '/../libraries/Po_post.php';
require_once __DIR__ . '/../libraries/Po_pr.php';

/**
 * Edit PO alur versi 2 (belum ada Receive Invoice DP maupun Incoming). Item tetap; qty, harga, jenis, TOP,
 * ongkir, rekening, dan lampiran bisa diubah. Semua total dihitung di server. Simpan = kembali Waiting Approval.
 */
class Po_edit extends Admin_Controller
{
    use Audit_endpoint;
    use Document_activity_hook;

    protected $managePermission = 'Purchase_Order.Manage';

    public function index($no_po = null)
    {
        return $this->endpointAudit('purchase_order', 'po_edit', 'Membuka form edit PO', 'runIndex', array($no_po));
    }

    public function save()
    {
        return $this->endpointAudit('purchase_order', 'po_edit_save', 'Menyimpan edit PO', 'runSave', array(), 'write');
    }

    /** Alasan PO tidak boleh diedit, atau null. */
    private function terkunci($po)
    {
        if (!$po || (int)$po['alur_versi'] !== 2) return 'PO tidak ditemukan.';
        if (!empty($po['close_po'])) return 'PO sudah Closed.';
        if ($this->db->where('no_po', $po['no_po'])->count_all_results('tr_po_invoice_detail')) return 'PO sudah punya Receive Invoice; tidak bisa diedit.';
        if ($this->db->where('no_po', $po['no_po'])->count_all_results('tr_po_incoming_po')) return 'PO sudah punya Incoming; tidak bisa diedit.';
        return null;
    }

    /** Item PO (tanpa ongkir) beserta sisa qty PR di luar PO ini. */
    private function items($no_po)
    {
        return $this->db->query("
            SELECT d.*,
                   (CASE WHEN d.tipe = 'pr depart' THEN (SELECT r.no_pengajuan FROM rutin_non_planning_detail r WHERE r.id = d.idpr)
                         ELSE (SELECT m.so_number FROM material_planning_base_on_produksi_detail m WHERE m.id = d.idpr) END) AS so,
                   (CASE WHEN d.tipe = 'pr depart' THEN (SELECT r.qty FROM rutin_non_planning_detail r WHERE r.id = d.idpr)
                         ELSE (SELECT m.propose_purchase FROM material_planning_base_on_produksi_detail m WHERE m.id = d.idpr) END)
                   - COALESCE((SELECT SUM(o.qty) FROM dt_trans_po o WHERE o.idpr = d.idpr AND COALESCE(o.tipe,'') = COALESCE(d.tipe,'') AND o.no_po <> d.no_po), 0) AS sisa_pr
              FROM dt_trans_po d WHERE d.no_po = ? AND COALESCE(d.tipe,'') <> 'ongkir' ORDER BY d.id", array($no_po))->result_array();
    }

    /** Item PO dalam bentuk yang dipakai form Create (views/po_create.php). */
    private function item_form($no_po)
    {
        $rows = $this->items($no_po);
        $pr = array();
        foreach ((new Po_pr($this->db))->items(array_values(array_unique(array_filter(array_column($rows, 'so'))))) as $p) $pr[$p['tipe'] . '|' . $p['id']] = $p;
        $out = array();
        foreach ($rows as $d) {
            $k = (string)$d['tipe'] . '|' . $d['idpr'];
            $p = isset($pr[$k]) ? $pr[$k] : array('no_pr' => '', 'unit' => '', 'harga_pr' => 0);
            $out[] = array('id' => $d['id'], 'so' => $d['so'], 'no_pr' => $p['no_pr'], 'nama' => $d['namamaterial'], 'kode' => $d['kode_barang'], 'spec' => $d['description'],
                'unit' => $p['unit'], 'harga_pr' => (float)$p['harga_pr'], 'sisa' => (float)($d['sisa_pr'] === null ? $d['qty'] : $d['sisa_pr']),
                'qty' => (float)$d['qty'], 'harga' => (float)$d['hargasatuan'], 'diskon' => (float)$d['nilai_disc'], 'jenis' => (string)$d['jenis_item']);
        }
        return $out;
    }

    private function departments()
    {
        $out = array();
        foreach ($this->load->database('hris', true)->query('SELECT a.id, a.name, b.name AS company FROM departments a LEFT JOIN companies b ON b.id = a.company_id')->result_array() as $d) $out[$d['id']] = trim($d['name'] . ' · ' . $d['company'], ' ·');
        return $out;
    }

    private function suppliers()
    {
        $out = array();
        $nilai = Po_v2::penilaian($this->db);
        $rows = $this->db->query('SELECT s.kode_supplier, s.nama, s.pkp, r.id, r.bank, r.nomor, r.atas_nama FROM new_supplier s
              LEFT JOIN supplier_rekening r ON r.id_supplier = s.id WHERE s.deleted_by IS NULL ORDER BY s.nama, r.utama DESC, r.id')->result_array();
        foreach ($rows as $r) {
            $k = $r['kode_supplier'];
            if (!isset($out[$k])) $out[$k] = array('nama' => $r['nama'], 'pkp' => $r['pkp'] === null || (int)$r['pkp'] === 1, 'nilai' => $nilai[$k] ?? '', 'rek' => array());
            if ($r['id']) $out[$k]['rek'][] = array('id' => (int)$r['id'], 'bank' => $r['bank'], 'nomor' => $r['nomor'], 'nama' => $r['atas_nama']);
        }
        return $out;
    }

    protected function runIndex($no_po)
    {
        $this->endpointRestrict($this->managePermission);
        $po = $this->db->get_where('tr_purchase_order', array('no_po' => (string)$no_po))->row_array();
        $alasan = $this->terkunci($po);
        if ($alasan !== null) {
            $this->endpointReject('locked');
            show_error($alasan, 403);
        }
        $top = array();
        foreach ($this->db->order_by('id')->get_where('tr_top_po', array('no_po' => $po['no_po']))->result_array() as $t) {
            $top[] = array('grp' => (int)$t['group_top'] === Po_journal::GRUP_DP ? 'DP' : 'PROGRESS', 'pct' => (float)$t['progress'], 'ket' => $t['keterangan']);
        }
        $items = $this->item_form($po['no_po']);
        $this->template->set(array(
            'edit' => array('po' => $po, 'top' => $top, 'lampiran' => $this->db->get_where('tr_po_lampiran', array('no_po' => $po['no_po']))->result_array()),
            'param' => '', 'rfq' => null, 'items' => $items, 'tipe' => (string)$po['tipe'], 'supplier' => $this->suppliers(),
            'departments' => $this->departments(), 'dept_pr' => array_filter(explode(',', (string)$po['id_dept'])), 'no_surat' => $po['no_surat'],
        ));
        $this->template->title('Edit Purchase Order');
        $this->template->render('po_create');
    }

    protected function runSave()
    {
        $reply = function ($status, $msg, $code = 200) {
            return $this->output->set_status_header($code)->set_content_type('application/json')->set_output(json_encode(array('status' => $status, 'msg' => $msg)));
        };
        if ($this->input->method() !== 'post' || !$this->input->is_ajax_request() || !has_permission($this->managePermission)) {
            return $reply(0, 'Anda tidak memiliki akses untuk aksi ini.', 403);
        }
        $lib = new Po_post();
        $v2 = new Po_v2();
        try {
            $error = $v2->check_files();
            if ($error) throw new InvalidArgumentException($error);
            $lib->write(function () use ($lib, $v2) {
                $this->simpan($lib, $v2);
            });
        } catch (InvalidArgumentException $e) {
            return $reply(0, $e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', 'Edit PO: ' . $e->getMessage());
            return $reply(0, 'Proses gagal; tidak ada data yang berubah.', 500);
        }
        return $reply(1, 'PO tersimpan dan kembali menunggu Approval PO.');
    }

    private function simpan(Po_post $lib, Po_v2 $v2)
    {
        $post = $this->input->post();
        $angka = function ($v) {
            return (float)str_replace(',', '', (string)$v);
        };
        $po = $this->db->query('SELECT * FROM tr_purchase_order WHERE no_po = ? FOR UPDATE', array((string)($post['no_po'] ?? '')))->row_array();
        $alasan = $this->terkunci($po);
        if ($alasan !== null) throw new InvalidArgumentException($alasan);

        $tanggal = (string)($post['tanggal'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) throw new InvalidArgumentException('Tanggal PO wajib diisi.');
        $suppliers = $this->suppliers();
        $kode = !empty($po['id_rfq']) ? $po['id_suplier'] : (string)($post['supplier'] ?? '');
        if (!isset($suppliers[$kode])) throw new InvalidArgumentException('Supplier tidak ditemukan.');
        $pkp = (string)($post['ppn'] ?? '') === '11';
        if ($pkp && !$suppliers[$kode]['pkp']) throw new InvalidArgumentException('Supplier non-PKP tidak boleh memakai PPN.');

        $mode = (string)($post['mode_pr'] ?? '');
        if (!in_array($mode, array('penuh', 'partial'), true)) throw new InvalidArgumentException('Pilih Pengambilan PR (Penuh / Partial).');

        $lama = $this->items($po['no_po']);
        $input = array();
        foreach ($lama as $d) {
            $row = $post['item'][$d['id']] ?? null;
            if (!is_array($row)) throw new InvalidArgumentException('Data item tidak lengkap, muat ulang halaman.');
            $qty = $angka($row['qty'] ?? 0);
            if ($d['sisa_pr'] !== null && $qty > (float)$d['sisa_pr'] + 0.00001) throw new InvalidArgumentException('PO Qty "' . $d['namamaterial'] . '" melebihi sisa Qty PR (' . (float)$d['sisa_pr'] . ').');
            if ($mode === 'penuh' && $d['sisa_pr'] !== null && $qty < (float)$d['sisa_pr'] - 0.00001) throw new InvalidArgumentException('Pengambilan Penuh: "' . $d['namamaterial'] . '" harus diambil seluruh sisanya.');
            $jenis = (string)($row['jenis'] ?? '');
            if (!in_array($jenis, Po_pr::JENIS_ITEM, true)) throw new InvalidArgumentException('Pilih Jenis (Barang / Jasa) untuk "' . $d['namamaterial'] . '".');
            // Form tidak punya diskon; diskon PO lama dipertahankan.
            $input[$d['id']] = array('qty' => $qty, 'harga' => $angka($row['harga'] ?? 0), 'diskon' => (float)$d['nilai_disc'], 'jenis' => $jenis);
        }
        $ongkir = $angka($post['ongkir_v2'] ?? 0);
        $hasil = Po_v2::hitung($input, $ongkir, $pkp);

        $top = array();
        foreach ((array)($post['top'] ?? array()) as $t) {
            if (!is_array($t)) continue;
            $top[] = array('group_top' => (int)($t['group'] ?? 0), 'progress' => $angka($t['progress'] ?? 0), 'keterangan' => mb_substr(trim((string)($t['keterangan'] ?? '')), 0, 500));
        }
        $error = Po_journal::check_top($top);
        if ($error) throw new InvalidArgumentException($error);

        foreach ($input as $id => $it) {
            $h = $hasil['items'][$id];
            $lib->must($this->db->update('dt_trans_po', array('qty' => $it['qty'], 'hargasatuan' => $it['harga'], 'jenis_item' => $it['jenis'],
                'jumlahharga' => $h['gross'], 'nilai_disc' => $h['diskon'], 'persen_disc' => $h['gross'] > 0 ? round($h['diskon'] / $h['gross'] * 100, 2) : 0,
                'ppn' => $h['ppn'], 'ppn_persen' => $pkp ? Po_journal::PPN * 100 : 0, 'harga_total' => $h['total']), array('id' => $id, 'no_po' => $po['no_po'])));
        }
        $lib->must($this->db->delete('dt_trans_po', array('no_po' => $po['no_po'], 'tipe' => 'ongkir')));
        if ($ongkir > 0) {
            $lib->must($this->db->insert('dt_trans_po', array('no_po' => $po['no_po'], 'id_dt_po' => $po['no_po'] . '-ONGKIR', 'idpr' => 0, 'tipe' => 'ongkir',
                'idmaterial' => '', 'namamaterial' => 'Ongkos kirim', 'description' => 'Ongkos kirim', 'qty' => 1, 'hargasatuan' => $ongkir,
                'jumlahharga' => $ongkir, 'ppn' => $hasil['ongkir_ppn'], 'harga_total' => $ongkir + $hasil['ongkir_ppn'])));
        }

        $rek = array('bank' => null, 'nomor' => null, 'nama' => null);
        foreach ($suppliers[$kode]['rek'] as $r) {
            if ($r['id'] === (int)($post['rek_v2'] ?? 0)) $rek = $r;
        }
        $lib->must($this->db->update('tr_purchase_order', array(
            'id_suplier' => $kode, 'tanggal' => $tanggal, 'expect_tanggal' => $tanggal, 'note' => mb_substr(trim((string)($post['note'] ?? '')), 0, 1000),
            'mode_pr' => $mode, 'ongkir' => $ongkir, 'hargatotal' => $hasil['gross'], 'total_barang' => $hasil['gross'],
            'nilai_disc' => $hasil['diskon'], 'diskontotal' => $hasil['diskon'],
            'persen_disc' => $hasil['gross'] > 0 ? round($hasil['diskon'] / $hasil['gross'] * 100, 2) : 0,
            'taxtotal' => 0, 'total_ppn' => $hasil['ppn'], 'total_ppn_persen' => $pkp ? Po_journal::PPN * 100 : 0, 'subtotal' => $hasil['total'],
            'rek_bank' => $rek['bank'], 'rek_nomor' => $rek['nomor'], 'rek_nama' => $rek['nama'],
            'status' => '1', 'reject_reason' => '', 'revisi' => (int)$po['revisi'] + 1), array('no_po' => $po['no_po'])));

        $user = (string)$this->auth->user_id();
        $lib->must($this->db->delete('tr_top_po', array('no_po' => $po['no_po'])));
        foreach ($top as $t) {
            $lib->must($this->db->insert('tr_top_po', $t + array('no_po' => $po['no_po'], 'nilai' => round($hasil['total'] * $t['progress'] / 100, 2),
                'created_by' => $user, 'created_on' => date('Y-m-d H:i:s'))));
        }

        foreach ((array)($post['hapus_lampiran'] ?? array()) as $id) {
            $lib->must($this->db->delete('tr_po_lampiran', array('id' => (int)$id, 'no_po' => $po['no_po'])));
        }
        $v2->store_files($po['no_po'], $user);
    }
}
