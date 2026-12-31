<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';
require_once __DIR__ . '/../libraries/Po_v2.php';
require_once __DIR__ . '/../libraries/Po_post.php';
require_once __DIR__ . '/../libraries/Po_pr.php';
require_once dirname(__DIR__, 2) . '/supplier/libraries/Supplier_rules.php';

/**
 * Create PO alur versi 2 untuk PR Stok dan Departemen (mockup specs/docs/po, rPoForm).
 * Semua total dihitung di server. PR Asset dan project consultant tetap memakai form lama.
 */
class Po_create extends Admin_Controller
{
    use Audit_endpoint;
    use Document_activity_hook;

    protected $addPermission = 'Purchase_Order.Add';

    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('purchase_order/Pr_model', 'metode_pembelian/Rfq_model'));
    }

    public function index()
    {
        return $this->endpointAudit('purchase_order', 'po_create', 'Membuka form Create PO', 'runIndex', array());
    }

    public function save()
    {
        return $this->endpointAudit('purchase_order', 'po_create_save', 'Membuat purchase order', 'runSave', array(), 'write');
    }

    /** Daftar so_number dari param "a;b;c"; null bila bentuknya tidak sah. */
    private function param($value)
    {
        if (!is_string($value) || preg_match('/^[^\'"\\\\]+$/', $value) !== 1) return null;
        return array_values(array_unique(explode(';', $value)));
    }

    private function suppliers()
    {
        $out = array();
        $nilai = Po_v2::penilaian($this->db);
        $where = array('s.deleted_by' => null);
        foreach (Supplier_rules::where_aktif($this->db) as $k => $v) $where['s.' . $k] = $v;
        $rows = $this->db->select('s.kode_supplier, s.nama, s.pkp, r.id, r.bank, r.nomor, r.atas_nama')->from('new_supplier s')
            ->join('supplier_rekening r', 'r.id_supplier = s.id', 'left')->where($where)
            ->order_by('s.nama')->order_by('r.utama', 'desc')->order_by('r.id')->get()->result_array();
        foreach ($rows as $r) {
            $k = $r['kode_supplier'];
            if (!isset($out[$k])) $out[$k] = array('nama' => $r['nama'], 'pkp' => $r['pkp'] === null || (int)$r['pkp'] === 1, 'nilai' => $nilai[$k] ?? '', 'rek' => array());
            if ($r['id']) $out[$k]['rek'][] = array('id' => (int)$r['id'], 'bank' => $r['bank'], 'nomor' => $r['nomor'], 'nama' => $r['atas_nama']);
        }
        return $out;
    }

    private function departments()
    {
        $out = array();
        foreach ($this->load->database('hris', true)->query('SELECT a.id, a.name, b.name AS company FROM departments a LEFT JOIN companies b ON b.id = a.company_id ORDER BY a.name')->result_array() as $d) {
            $out[$d['id']] = trim($d['name'] . ' · ' . $d['company'], ' ·');
        }
        return $out;
    }

    /** Item yang bisa di-PO (sisa > 0), satu jenis PR; dari RFQ hanya item pemenang itu. */
    private function items(array $so, $rfq, $lock = false)
    {
        $items = array_values(array_filter((new Po_pr())->items($so, $lock), function ($it) use ($rfq) {
            if ($it['sisa'] <= 0) return false;
            if (!$rfq) return true;
            return $it['tipe'] === ($rfq['jenis'] === 'departemen' ? 'pr depart' : '') && isset($rfq['items'][$it['id']]);
        }));
        if (!$items) throw new InvalidArgumentException('Tidak ada sisa item pada PR ini.');
        if (count(array_unique(array_column($items, 'tipe'))) > 1) throw new InvalidArgumentException('PR yang dipilih beda jenis; pilih PR dengan jenis yang sama.');
        return $items;
    }

    protected function runIndex()
    {
        $this->endpointRestrict($this->addPermission);
        $so = $this->param($this->input->get('param'));
        try {
            if (!Po_v2::active() || !$so) throw new InvalidArgumentException('Alamat tidak sah.');
            $rfq = $this->input->get('rfq') ? $this->Rfq_model->po_context((int)$this->input->get('rfq'), (int)$this->input->get('sup')) : null;
            $items = $this->items($so, $rfq);
        } catch (InvalidArgumentException $e) {
            $this->endpointReject('invalid_input');
            show_error($e->getMessage(), 400);
        }
        $this->template->set(array(
            'param' => implode(';', $so), 'rfq' => $rfq, 'items' => $items, 'tipe' => $items[0]['tipe'],
            'supplier' => $this->suppliers(), 'departments' => $this->departments(),
            'dept_pr' => array_values(array_unique(array_filter(array_column($items, 'id_dept')))),
            'no_surat' => $this->Pr_model->BuatNomor(date('Y-m-d')),
        ));
        $this->template->title('Purchase Order');
        $this->template->render('po_create');
    }

    protected function runSave()
    {
        $reply = function ($status, $msg, $code = 200) {
            return $this->output->set_status_header($code)->set_content_type('application/json')->set_output(json_encode(array('status' => $status, 'msg' => $msg)));
        };
        if ($this->input->method() !== 'post' || !$this->input->is_ajax_request() || !has_permission($this->addPermission)) {
            return $reply(0, 'Anda tidak memiliki akses untuk aksi ini.', 403);
        }
        $lib = new Po_post();
        $v2 = new Po_v2();
        try {
            if (!Po_v2::active()) throw new InvalidArgumentException('Alur PO versi 2 tidak aktif.');
            $error = $v2->check_files();
            if ($error) throw new InvalidArgumentException($error);
            list($no_po, $no_surat) = $lib->write(function () use ($lib, $v2) {
                return $this->simpan($lib, $v2);
            });
        } catch (InvalidArgumentException $e) {
            return $reply(0, $e->getMessage(), 422);
        } catch (Throwable $e) {
            log_message('error', 'Create PO: ' . $e->getMessage());
            return $reply(0, 'Proses gagal; tidak ada data yang tersimpan.', 500);
        }
        $this->endpointNote('id', $no_po);
        return $reply(1, 'PO ' . $no_surat . ' tersimpan, menunggu Approval PO.');
    }

    private function simpan(Po_post $lib, Po_v2 $v2)
    {
        $post = $this->input->post();
        $teks = function ($key, $max) use ($post) {
            return mb_substr(trim((string)($post[$key] ?? '')), 0, $max);
        };
        $so = $this->param($post['param'] ?? null);
        if (!$so) throw new InvalidArgumentException('Data PR tidak sah, muat ulang halaman.');
        $tanggal = $teks('tanggal', 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) throw new InvalidArgumentException('Tanggal PO wajib diisi.');

        $suppliers = $this->suppliers();
        $kode = (string)($post['supplier'] ?? '');
        if (!isset($suppliers[$kode])) throw new InvalidArgumentException('Pilih supplier aktif dari Master Supplier.');
        $pkp = (string)($post['ppn'] ?? '') === '11';
        if ($pkp && !$suppliers[$kode]['pkp']) throw new InvalidArgumentException('Supplier non-PKP tidak boleh memakai PPN.');

        $id_rfq = (int)($post['id_rfq'] ?? 0);
        $sid = (int)($post['id_rfq_sup'] ?? 0);
        $alasan = $id_rfq ? '' : $teks('alasan_tanpa_rfq', 1000);
        $rfq = $id_rfq ? $this->Rfq_model->po_context($id_rfq, $sid) : null;

        // Baris PR dikunci, lalu sisa dihitung ulang: klik ganda atau PO bersamaan ditolak di sini.
        $items = $this->items($so, $rfq, true);
        $mode = (string)($post['mode_pr'] ?? '');
        $ambil = Po_pr::pilih($items, (array)($post['item'] ?? array()), $mode);

        // Diperiksa di sini karena PR tidak bisa diedit lagi setelah jadi PO; COA ini didebit saat Incoming.
        $dept_items = array_filter($ambil, function ($it) { return $it['tipe'] === 'pr depart'; });
        $nama_coa = $lib->nama_coa(array_values(array_unique(array_filter(array_map('strval', array_column($dept_items, 'coa')), 'strlen'))));
        foreach ($dept_items as $it) {
            if (!isset($nama_coa[(string)$it['coa']])) throw new InvalidArgumentException('COA item "' . $it['nama'] . '" di PR belum diisi atau tidak terdaftar. Lengkapi di PR Departemen dulu.');
        }

        $dt = array();
        foreach ($ambil as $it) $dt[] = array('checked_point' => 1, 'tipe_pr' => $it['tipe'], 'idpr' => $it['id']);
        $error = $this->Rfq_model->po_check($dt, $kode, $id_rfq, $sid, $alasan);
        if ($error !== null) throw new InvalidArgumentException($error);

        $tipe = $ambil[0]['tipe'];
        $dept = $tipe === 'pr depart' ? implode(',', array_unique(array_filter(array_column($ambil, 'id_dept')))) : $teks('dept', 50);
        if ($dept === '' || ($tipe !== 'pr depart' && !array_key_exists($dept, $this->departments()))) throw new InvalidArgumentException('Pilih Department.');

        $ongkir = (float)str_replace(',', '', (string)($post['ongkir_v2'] ?? 0));
        $baris = array();
        foreach ($ambil as $it) $baris[$it['id']] = array('qty' => $it['qty'], 'harga' => $it['harga'], 'diskon' => 0);
        $hasil = Po_v2::hitung($baris, $ongkir, $pkp);

        $top = array();
        foreach ((array)($post['top'] ?? array()) as $t) {
            if (!is_array($t)) continue;
            $top[] = array('group_top' => (int)($t['group'] ?? 0), 'progress' => (float)str_replace(',', '', (string)($t['progress'] ?? 0)),
                'keterangan' => mb_substr(trim((string)($t['keterangan'] ?? '')), 0, 500));
        }
        $error = Po_journal::check_top($top);
        if ($error) throw new InvalidArgumentException($error);

        $rek = array('bank' => null, 'nomor' => null, 'nama' => null);
        foreach ($suppliers[$kode]['rek'] as $r) {
            if ($r['id'] === (int)($post['rek_v2'] ?? 0)) $rek = $r;
        }

        $user = (string)$this->auth->user_id();
        $no_po = $this->Pr_model->generate_code($tanggal);
        $no_surat = $this->Pr_model->BuatNomor($tanggal);
        $lib->must($this->db->insert('tr_purchase_order', array(
            'no_po' => $no_po, 'no_surat' => $no_surat, 'id_suplier' => $kode, 'loi' => 'Lokal', 'nominal_kurs' => 1,
            'tanggal' => $tanggal, 'expect_tanggal' => $tanggal, 'term' => '', 'note' => $teks('note', 1000), 'no_pr' => '0', 'matauang' => 'IDR',
            'hargatotal' => $hasil['gross'], 'total_barang' => $hasil['gross'], 'diskontotal' => 0, 'nilai_disc' => 0, 'persen_disc' => 0,
            'taxtotal' => 0, 'total_ppn' => $hasil['ppn'], 'total_ppn_persen' => $pkp ? Po_journal::PPN * 100 : 0, 'subtotal' => $hasil['total'],
            'status' => '1', 'revisi' => 0, 'id_dept' => $dept, 'tipe' => $tipe === '' ? null : $tipe,
            'id_rfq' => $id_rfq ?: null, 'alasan_tanpa_rfq' => $alasan !== '' ? $alasan : null,
            'alur_versi' => 2, 'mode_pr' => $mode, 'ongkir' => $ongkir,
            'rek_bank' => $rek['bank'], 'rek_nomor' => $rek['nomor'], 'rek_nama' => $rek['nama'],
            'created_by' => $user, 'created_on' => date('Y-m-d H:i:s'),
        )));

        $kosong = array('qty_in' => 0, 'persen_disc' => 0, 'nilai_disc' => 0);
        foreach ($ambil as $i => $it) {
            $h = $hasil['items'][$it['id']];
            $lib->must($this->db->insert('dt_trans_po', $kosong + array(
                'no_po' => $no_po, 'id_dt_po' => $no_po . '-' . ($i + 1), 'idpr' => $it['id'], 'tipe' => $it['tipe'],
                'idmaterial' => $it['idmaterial'], 'namamaterial' => $it['nama'], 'kode_barang' => mb_substr($it['kode'], 0, 50),
                'description' => mb_substr((string)($rfq ? $rfq['items'][$it['id']]['deskripsi'] : $it['spec']), 0, 255), 'jenis_item' => $it['jenis'],
                'qty' => $it['qty'], 'hargasatuan' => $it['harga'], 'jumlahharga' => $h['gross'],
                'ppn' => $h['ppn'], 'ppn_persen' => $pkp ? Po_journal::PPN * 100 : 0, 'harga_total' => $h['total'],
            )));
        }
        if ($ongkir > 0) {
            $lib->must($this->db->insert('dt_trans_po', $kosong + array('no_po' => $no_po, 'id_dt_po' => $no_po . '-ONGKIR', 'idpr' => 0, 'tipe' => 'ongkir',
                'idmaterial' => '', 'namamaterial' => 'Ongkos kirim', 'description' => 'Ongkos kirim', 'qty' => 1, 'hargasatuan' => $ongkir,
                'jumlahharga' => $ongkir, 'ppn' => $hasil['ongkir_ppn'], 'harga_total' => $ongkir + $hasil['ongkir_ppn'])));
        }
        foreach ($top as $t) {
            $lib->must($this->db->insert('tr_top_po', $t + array('no_po' => $no_po, 'nilai' => round($hasil['total'] * $t['progress'] / 100, 2),
                'created_by' => $user, 'created_on' => date('Y-m-d H:i:s'))));
        }

        $nomor = array_values(array_unique(array_column($ambil, 'so')));
        list($tabel, $kolom) = $tipe === 'pr depart' ? array('rutin_non_planning_header', 'no_pengajuan') : array('material_planning_base_on_produksi', 'so_number');
        $lib->must($this->db->where_in($kolom, $nomor)->update($tabel, array('po_number' => $no_po, 'po_date' => date('Y-m-d'))));

        if ($id_rfq) $this->Rfq_model->po_link($id_rfq, $sid, $no_po, $user);
        $v2->store_files($no_po, $user);
        $file = $id_rfq && !empty($post['lampiran_rfq']) ? $this->Rfq_model->quote_file($id_rfq, $sid) : null;
        if ($file) $v2->copy_rfq_file($no_po, $file, $user);
        return array($no_po, $no_surat);
    }
}
