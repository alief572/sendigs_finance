<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__, 3) . '/libraries/Audit_endpoint.php';
require_once dirname(__DIR__, 3) . '/libraries/Document_activity_hook.php';
require_once dirname(__DIR__, 2) . '/purchase_order/libraries/Po_post.php';
require_once dirname(__DIR__, 2) . '/purchase_order/libraries/Po_pr.php';
require_once dirname(__DIR__, 2) . '/incoming_stok/libraries/Stok_masuk.php';

/** Purchase > Incoming PO (alur versi 2, FR-PO-14/15/17): 1 nomor Incoming, 1 jurnal per PO. */
class Incoming_po extends Admin_Controller
{
    use Audit_endpoint;
    use Document_activity_hook;

    protected $viewPermission = 'Incoming_Po.View';
    protected $addPermission = 'Incoming_Po.Add';

    const UPLOAD_DIR = 'uploads/incoming_po/'; // di bawah application/
    const JENIS_TIPE = array('' => 'stok', 'pr depart' => 'departemen', 'pr asset' => 'asset');

    private $po_post;

    public function __construct()
    {
        parent::__construct();
        $this->po_post = new Po_post();
        $this->template->title('Incoming PO');
        $this->template->page_icon('fa fa-truck');
        date_default_timezone_set('Asia/Bangkok');
    }

    public function index()
    {
        return $this->endpointAudit('incoming_po', 'index', 'Membuka daftar Incoming PO', 'runIndex');
    }

    protected function runIndex()
    {
        $this->endpointRestrict($this->viewPermission);
        $rows = $this->db->query("
            SELECT h.id, h.no_incoming, h.tanggal, h.pic, h.dokumen_path, s.nama AS supplier, p.no_po, p.no_surat, d.mode, d.ke, d.nilai, d.potong_dp,
                   (SELECT MAX(i.id) FROM tr_invoice_po i WHERE i.id_incoming = h.id) AS ditagih
              FROM tr_po_incoming h
              JOIN tr_po_incoming_po d ON d.id_incoming = h.id
              JOIN tr_purchase_order p ON p.no_po = d.no_po
              LEFT JOIN new_supplier s ON s.kode_supplier = h.kode_supplier
             ORDER BY h.id DESC, d.id LIMIT 1000")->result_array();
        $data = array();
        foreach ($rows as $r) {
            if (!isset($data[$r['id']])) $data[$r['id']] = $r + array('po' => array());
            $data[$r['id']]['po'][] = $r;
        }
        $items = array();
        $jurnal = array();
        if ($data) {
            foreach ($this->db->query('SELECT ip.id_incoming, d.namamaterial, i.qty, d.qty AS qty_po, d.jenis_item, d.idmaterial, d.tipe, ' . Po_pr::SQL_SATUAN . ' AS satuan FROM tr_po_incoming_item i
                    JOIN tr_po_incoming_po ip ON ip.id = i.id_incoming_po JOIN dt_trans_po d ON d.id = i.id_dt_po
                    WHERE ip.id_incoming IN ? ORDER BY i.id', array(array_keys($data)))->result_array() as $r) {
                $r['is_stok'] = self::is_stok($r);
                $items[$r['id_incoming']][] = $r;
            }
            foreach ($data as $id => $h) {
                foreach ($this->db->select('no_transaksi, tgl_jurnal, coa, nm_coa, keterangan, debit, kredit')->where('jenis_transaksi', 'Incoming PO')
                        ->like('no_transaksi', $h['no_incoming'] . '#', 'after')->order_by('no_transaksi, id')->get('tr_jurnal')->result_array() as $j) {
                    $jurnal[$id][] = $j;
                }
            }
        }
        $this->template->set(array('rows' => $data, 'items' => $items, 'jurnal' => $jurnal, 'can_add' => has_permission($this->addPermission)));
        $this->template->render('index');
    }

    /** PO versi 2 Approved yang masih ada sisa penerimaan, beserta status termin DP-nya. */
    private function open_po($kode_supplier = null)
    {
        $bind = array();
        $where = '';
        if ($kode_supplier !== null) {
            $where = ' AND p.id_suplier = ?';
            $bind[] = $kode_supplier;
        }
        $rows = $this->db->query("
            SELECT GROUP_CONCAT(d.namamaterial ORDER BY d.id SEPARATOR ', ') AS item, p.no_po, p.no_surat, p.id_suplier, p.tanggal, p.subtotal, p.total_ppn, p.id_dept, s.nama AS supplier,
                   (SELECT COALESCE(SUM(x.nilai),0) FROM tr_po_incoming_po x WHERE x.no_po = p.no_po) AS nilai_masuk
              FROM tr_purchase_order p
              JOIN dt_trans_po d ON d.no_po = p.no_po
              LEFT JOIN new_supplier s ON s.kode_supplier = p.id_suplier
             WHERE p.alur_versi = 2 AND p.status = '2' AND COALESCE(p.close_po,'') = ''$where
             GROUP BY p.no_po HAVING SUM(COALESCE(d.qty_in,0)) < SUM(d.qty)
             ORDER BY p.no_surat", $bind)->result_array();
        $no_pr = Po_pr::nomor($this->db, array_column($rows, 'no_po'));
        foreach ($rows as &$r) {
            $dp = $this->db->query("SELECT COUNT(*) AS n, COALESCE(SUM(t.progress),0) AS persen,
                        SUM(CASE WHEN i.id IS NULL THEN 1 ELSE 0 END) AS belum, SUM(CASE WHEN i.id IS NOT NULL AND " . Po_post::SQL_PAYMENT . " IS NULL THEN 1 ELSE 0 END) AS belum_bayar,
                        GROUP_CONCAT(CASE WHEN i.id IS NOT NULL AND " . Po_post::SQL_PAYMENT . " IS NULL THEN CONCAT(i.id, ' · DP ', t.progress + 0e0, '%') END ORDER BY t.id SEPARATOR ', ') AS tagihan
                   FROM tr_top_po t LEFT JOIN tr_invoice_po i ON i.id_top = t.id AND i.jenis = 'dp'
                  WHERE t.no_po = ? AND t.group_top = ?", array($r['no_po'], Po_journal::GRUP_DP))->row_array();
            $r['dp_persen'] = (float)$dp['persen'];
            $r['dp_belum_ri'] = (int)$dp['belum'];
            $r['dp_belum_bayar'] = (int)$dp['belum_bayar'];
            $r['dp_tagihan'] = (string)$dp['tagihan'];
            $r['no_pr'] = implode(', ', isset($no_pr[$r['no_po']]) ? $no_pr[$r['no_po']] : array());
        }
        unset($r);
        return $rows;
    }

    private static function is_stok(array $r)
    {
        return (string)$r['tipe'] === '' && (string)$r['idmaterial'] !== '' && strpos((string)$r['idmaterial'], 'M') !== 0;
    }

    /** Item PO dengan sisa qty, harga bersih per satuan (tanpa PPN), dan sisa nilai. */
    private function items($no_po)
    {
        $rows = $this->db->query("SELECT d.*, (SELECT COALESCE(SUM(x.nilai),0) FROM tr_po_incoming_item x WHERE x.id_dt_po = d.id) AS nilai_masuk, r.coa AS coa_pr, " . Po_pr::SQL_SATUAN . " AS satuan
              FROM dt_trans_po d LEFT JOIN rutin_non_planning_detail r ON r.id = d.idpr AND d.tipe = 'pr depart' WHERE d.no_po = ? ORDER BY d.id", array($no_po))->result_array();
        foreach ($rows as &$r) {
            $dpp = (float)$r['harga_total'] > 0 ? (float)$r['harga_total'] - (float)$r['ppn'] : (float)$r['hargasatuan'] * (float)$r['qty'];
            $r['dpp'] = round($dpp);
            $r['unit_price'] = (float)$r['qty'] > 0 ? $dpp / (float)$r['qty'] : 0;
            $r['sisa'] = (float)$r['qty'] - (float)$r['qty_in'];
            $r['sisa_nilai'] = $r['dpp'] - (float)$r['nilai_masuk'];
            $r['is_stok'] = self::is_stok($r);
        }
        unset($r);
        return $rows;
    }

    /**
     * COA debit per item: PR Departemen dari item PR, jenis lain dari Setting COA PO. Ongkir mengikuti COA item (bobot DPP seluruh PO).
     * Mengembalikan [items + 'coa', bobot [coa => DPP], nama akun, pesan kesalahan atau null].
     */
    private function debit(array $items)
    {
        $setting = array_column($this->db->get('tr_po_coa_setting')->result_array(), 'coa', 'jenis_pr');
        foreach ($items as &$it) {
            $jenis = isset(self::JENIS_TIPE[(string)$it['tipe']]) ? self::JENIS_TIPE[(string)$it['tipe']] : '';
            $it['coa'] = $jenis === 'departemen' ? trim((string)$it['coa_pr']) : (isset($setting[$jenis]) ? (string)$setting[$jenis] : '');
        }
        unset($it);
        $nama = $this->po_post->nama_coa(array_values(array_unique(array_filter(array_column($items, 'coa'), 'strlen'))));
        $bobot = array();
        $error = null;
        foreach ($items as &$it) {
            if ($it['tipe'] === 'ongkir') continue;
            if ($it['tipe'] === 'pr depart' && !isset($nama[$it['coa']])) {
                $it['coa'] = '';
                $error = $error ?: 'COA item "' . $it['namamaterial'] . '" di PR belum diisi atau tidak terdaftar.';
            } elseif ($it['coa'] === '') {
                $error = $error ?: 'COA debit Incoming untuk PR ' . ucfirst(isset(self::JENIS_TIPE[(string)$it['tipe']]) ? self::JENIS_TIPE[(string)$it['tipe']] : (string)$it['tipe']) . ' belum diisi di Setting COA PO.';
            }
            $bobot[$it['coa']] = (isset($bobot[$it['coa']]) ? $bobot[$it['coa']] : 0) + $it['dpp'];
        }
        unset($it);
        return array($items, $bobot, $nama, $error);
    }

    public function add()
    {
        return $this->endpointAudit('incoming_po', 'add', 'Membuka form Incoming PO', 'runAdd');
    }

    protected function runAdd()
    {
        $this->endpointRestrict($this->addPermission);
        $all = $this->open_po();
        $suppliers = array_column($all, 'supplier', 'id_suplier');
        $supplier = (string)$this->input->get('supplier');
        $list = array_values(array_filter($all, function ($r) use ($supplier) {
            return $r['id_suplier'] === $supplier;
        }));
        $pilih = (array)$this->input->get('po');
        $blok = array();
        foreach ($list as $r) {
            if (!in_array($r['no_po'], $pilih, true) || $r['dp_belum_ri']) continue;
            list($items, $bobot, $nama, $error) = $this->debit($this->items($r['no_po']));
            $po = $this->db->get_where('tr_purchase_order', array('no_po' => $r['no_po']))->row_array();
            $blok[] = $r + array('items' => $items, 'sisa_dp' => max(0, $this->po_post->sisa_dp($po)), 'bobot' => $bobot, 'nama_coa' => $nama, 'coa_error' => $error,
                'ke' => $this->db->where('no_po', $r['no_po'])->count_all_results('tr_po_incoming_po') + 1);
        }
        // PO terpilih naik ke atas daftar.
        $terpilih = array_column($blok, 'no_po');
        usort($list, function ($a, $b) use ($terpilih) {
            return array((int)!in_array($a['no_po'], $terpilih, true), $a['no_surat']) <=> array((int)!in_array($b['no_po'], $terpilih, true), $b['no_surat']);
        });
        if (count($blok) > 1 && array_sum(array_column($blok, 'dp_persen')) > 0) $blok = array();
        $this->template->set(array('suppliers' => $suppliers, 'supplier' => $supplier, 'list' => $list, 'blok' => $blok,
            'nama_akun' => $this->po_post->nama_coa(array(Po_journal::COA_UANG_MUKA, Po_journal::COA_UNBILL)) + Po_journal::NAMA,
            'gudang' => $this->db->get_where('warehouse', array('desc' => 'stok'))->result_array(), 'token' => bin2hex(random_bytes(16))));
        $this->template->render('form');
    }

    public function file($id = 0)
    {
        return $this->endpointAudit('incoming_po', 'file', 'Mengunduh dokumen Incoming PO', 'runFile', array($id));
    }

    protected function runFile($id)
    {
        $this->endpointRestrict($this->viewPermission);
        $row = $this->db->get_where('tr_po_incoming', array('id' => (int)$id))->row_array();
        $path = $row && $row['dokumen_path'] ? APPPATH . $row['dokumen_path'] : '';
        if ($path === '' || !is_file($path)) {
            $this->endpointReject('not_found');
            show_404();
        }
        header('Content-Type: ' . mime_content_type($path));
        header('Content-Disposition: inline; filename="' . basename($path) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        $this->endpointDone();
        exit;
    }

    private function json($data, $status = 200)
    {
        return $this->output->set_status_header($status)->set_content_type('application/json')->set_output(json_encode($data));
    }

    public function save()
    {
        return $this->endpointAudit('incoming_po', 'save', 'Menyimpan Incoming PO', 'runSave', array(), 'write');
    }

    protected function runSave()
    {
        if ($this->input->method() !== 'post' || !$this->input->is_ajax_request() || !has_permission($this->addPermission)) {
            return $this->json(array('status' => 0, 'msg' => 'Anda tidak memiliki akses untuk aksi ini.'), 403);
        }
        $file = null;
        try {
            $file = $this->upload();
            if (!$file) throw new InvalidArgumentException('Dokumen penerimaan (Surat Jalan / BAST) wajib diunggah.');
            $hasil = $this->simpan($file);
            // Stok fisik digerakkan setelah commit, sama dengan Incoming Stok.
            if ($hasil['stok']) move_warehouse_stok($hasil['stok'], null, $hasil['gudang'], $hasil['no'], null);
            return $this->json(array('status' => 1, 'msg' => 'Incoming ' . $hasil['no'] . ' tersimpan. Jurnal masuk Jurnal All · PO (belum posting).' . (empty($hasil['unbill']) ? '' : ' Lanjut Receive Invoice PO → Invoice Umum.'), 'url' => site_url('incoming_po')));
        } catch (InvalidArgumentException $e) {
            if ($file) @unlink(APPPATH . $file[0]);
            return $this->json(array('status' => 0, 'msg' => $e->getMessage()), 422);
        } catch (Throwable $e) {
            if ($file) @unlink(APPPATH . $file[0]);
            log_message('error', 'Incoming PO: ' . $e->getMessage());
            return $this->json(array('status' => 0, 'msg' => 'Proses gagal; tidak ada data yang berubah.'), 500);
        }
    }

    private function upload()
    {
        if (empty($_FILES['dokumen']['name'])) return null;
        $dir = APPPATH . self::UPLOAD_DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) throw new RuntimeException('Folder dokumen tidak dapat dibuat.');
        $this->load->library('upload');
        $this->upload->initialize(array('upload_path' => $dir, 'allowed_types' => 'pdf|jpg|jpeg|png', 'max_size' => 10240, 'encrypt_name' => true));
        if (!$this->upload->do_upload('dokumen')) throw new InvalidArgumentException('Dokumen hanya pdf, jpg, atau png, maksimal 10 MB.');
        return array(self::UPLOAD_DIR . $this->upload->data('file_name'), mb_substr(basename((string)$_FILES['dokumen']['name']), 0, 255));
    }

    private function teks($key, $max = 150)
    {
        $v = $this->input->post($key);
        return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
    }

    private function simpan($file)
    {
        $user = (string)$this->auth->user_id();
        $lib = $this->po_post;
        return $lib->write(function () use ($lib, $file, $user) {
            $token = $this->teks('token', 64);
            if (!preg_match('/^[a-f0-9]{32}$/', $token)) throw new InvalidArgumentException('Form kedaluwarsa, muat ulang halaman.');
            $dup = $this->db->get_where('tr_po_incoming', array('request_token' => $token))->row_array();
            if ($dup) return array('no' => $dup['no_incoming'], 'stok' => array(), 'gudang' => 0);

            $tanggal = $this->teks('tanggal', 10);
            $pic = $this->teks('pic');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || $pic === '') throw new InvalidArgumentException('Isi tanggal dan PIC penerima.');
            $input = $this->input->post('po');
            if (!is_array($input) || !$input) throw new InvalidArgumentException('Pilih PO yang diterima.');
            $gudang = (int)$this->input->post('id_gudang');
            $nm_gudang = '';
            if ($gudang) {
                $g = $this->db->get_where('warehouse', array('id' => $gudang, 'desc' => 'stok'))->row_array();
                if (!$g) throw new InvalidArgumentException('Gudang tidak dikenal.');
                $nm_gudang = $g['nm_gudang'];
            }

            // TRS juga dipakai transaksi gudang (warehouse_adjustment), sedangkan Incoming jasa tidak menulis ke sana: lihat keduanya.
            $prefix = 'TRS' . date('ym');
            $akhir = max((string)$this->db->query('SELECT MAX(no_incoming) AS no FROM tr_po_incoming WHERE no_incoming LIKE ?', array($prefix . '%'))->row()->no,
                (string)$this->db->query('SELECT MAX(kode_trans) AS no FROM warehouse_adjustment WHERE kode_trans LIKE ?', array($prefix . '%'))->row()->no);
            $no = $prefix . sprintf('%04d', (int)substr((string)$akhir, strlen($prefix)) + 1);
            $kode_supplier = null;
            $blok = array();
            foreach ($input as $no_po => $data) {
                $po = $lib->po($no_po);
                if ($kode_supplier !== null && $po['id_suplier'] !== $kode_supplier) throw new InvalidArgumentException('Satu Incoming hanya untuk satu supplier.');
                $kode_supplier = $po['id_suplier'];
                $top = $lib->top($po);
                $dp_persen = Po_journal::dp_persen($top);
                if (count($input) > 1 && $dp_persen > 0) throw new InvalidArgumentException('PO ber-DP hanya boleh 1 Incoming 1 PO.');
                foreach ($top as $t) {
                    if ((int)$t['group_top'] === Po_journal::GRUP_DP && !$this->db->get_where('tr_invoice_po', array('id_top' => $t['id'], 'jenis' => 'dp'))->num_rows()) {
                        throw new InvalidArgumentException($po['no_surat'] . ': semua termin DP harus di-Receive Invoice dulu.');
                    }
                }

                $items = array();
                $penuh = true;
                list($semua, $bobot, , $error) = $this->debit($this->items($po['no_po']));
                if ($error) throw new InvalidArgumentException($po['no_surat'] . ': ' . $error);
                foreach ($semua as $it) {
                    $qty = isset($data['qty'][$it['id']]) && $data['qty'][$it['id']] !== '' ? str_replace(',', '', (string)$data['qty'][$it['id']]) : '0';
                    if (!is_numeric($qty) || $qty < 0 || $qty > $it['sisa'] + 0.00001) throw new InvalidArgumentException($po['no_surat'] . ': qty diterima tidak valid atau melebihi sisa.');
                    $qty = (float)$qty;
                    if ($qty < $it['sisa'] - 0.00001) $penuh = false;
                    if ($qty <= 0) continue;
                    if ($it['is_stok']) {
                        if (fmod($qty, 1) != 0) throw new InvalidArgumentException('Qty barang stok harus bilangan bulat.');
                        if (!$gudang) throw new InvalidArgumentException('Pilih gudang untuk barang stok.');
                    }
                    // Penerimaan terakhir memakai sisa nilai supaya pembulatan tidak menyisakan selisih.
                    $it['terima'] = $qty;
                    $it['nilai'] = abs($qty - $it['sisa']) < 0.00001 ? $it['sisa_nilai'] : min($it['sisa_nilai'], round($it['unit_price'] * $qty));
                    $items[] = $it;
                }
                if (!$items) throw new InvalidArgumentException($po['no_surat'] . ': isi minimal satu jumlah penerimaan.');
                $mode = isset($data['mode']) ? $data['mode'] : '';
                if ($mode !== ($penuh ? 'penuh' : 'partial')) {
                    throw new InvalidArgumentException($po['no_surat'] . ': Jenis Penerimaan ' . ($penuh ? 'harus Penuh (semua sisa diterima).' : 'harus Partial (masih ada sisa).'));
                }
                $debit = array();
                foreach ($items as &$it) {
                    $bagian = $it['tipe'] === 'ongkir' ? Po_journal::bagi_ongkir($it['nilai'], $bobot) : array($it['coa'] => $it['nilai']);
                    $it['coa'] = count($bagian) === 1 ? (string)key($bagian) : null; // ongkir ber-COA campuran: rinciannya di jurnal
                    foreach ($bagian as $c => $n) $debit[$c] = (isset($debit[$c]) ? $debit[$c] : 0) + $n;
                }
                unset($it);
                $nilai = array_sum($debit);
                $blok[] = array('po' => $po, 'items' => $items, 'mode' => $mode, 'coa' => count($debit) === 1 ? (string)key($debit) : '', 'nilai' => $nilai,
                    'hitung' => Po_journal::incoming($debit, $dp_persen, $lib->sisa_dp($po)));
            }

            $now = date('Y-m-d H:i:s');
            $lib->must($this->db->insert('tr_po_incoming', array('no_incoming' => $no, 'tanggal' => $tanggal, 'kode_supplier' => $kode_supplier, 'pic' => $pic,
                'dokumen_path' => $file ? $file[0] : null, 'dokumen_nama' => $file ? $file[1] : null, 'catatan' => $this->teks('catatan', 2000),
                'created_by' => $user, 'created_at' => $now, 'request_token' => $token)));
            $id = $this->db->insert_id();
            $this->endpointNote('id', $id);
            $this->endpointNote('no', $no);

            $stok = array();
            $stok_masuk = new Stok_masuk($this->db, $user);
            foreach ($blok as $b) {
                $po = $b['po'];
                $lib->must($this->db->insert('tr_po_incoming_po', array('id_incoming' => $id, 'no_po' => $po['no_po'], 'mode' => $b['mode'],
                    'ke' => $this->db->where('no_po', $po['no_po'])->count_all_results('tr_po_incoming_po') + 1, 'nilai' => $b['nilai'],
                    'potong_dp' => $b['hitung']['potong_dp'], 'coa_debit' => $b['coa'])));
                $id_po = $this->db->insert_id();
                foreach ($b['items'] as $it) {
                    $lib->must($this->db->insert('tr_po_incoming_item', array('id_incoming_po' => $id_po, 'id_dt_po' => $it['id'], 'qty' => $it['terima'], 'nilai' => $it['nilai'], 'coa' => $it['coa'])));
                    $lib->must($this->db->query('UPDATE dt_trans_po SET qty_in = COALESCE(qty_in,0) + ? WHERE id = ?', array($it['terima'], $it['id'])));
                    if (!$it['is_stok']) continue;
                    $acc = $this->db->get_where('accessories', array('id' => $it['idmaterial']))->row_array();
                    $konversi = $acc && $acc['konversi'] > 0 ? $acc['konversi'] : 1;
                    if (!$stok_masuk->catat($it['idmaterial'], $gudang, $nm_gudang, $it['terima'], $it['unit_price'], $konversi, $no)) {
                        throw new RuntimeException('Gagal mencatat persediaan.');
                    }
                    $stok[] = array('id' => $it['idmaterial'], 'qty' => $it['terima'], 'detail' => $it);
                }
                $lib->jurnal($po, $b['hitung']['jurnal'], $no . '#' . $po['no_po'], 'Incoming PO', $tanggal, $user);
            }

            if ($stok) {
                $lib->must($this->db->insert('warehouse_adjustment', array('kode_trans' => $no, 'tanggal' => $tanggal,
                    'no_ipp' => implode(',', array_keys($input)), 'category' => 'incoming stok', 'jumlah_mat' => array_sum(array_column($stok, 'qty')),
                    'pic' => $pic, 'note' => $this->teks('catatan', 2000), 'kd_gudang_dari' => 'PURCHASE', 'id_gudang_ke' => $gudang,
                    'kd_gudang_ke' => strtoupper(get_name('warehouse', 'kd_gudang', 'id', $gudang)), 'created_by' => $user, 'created_date' => $now)));
                foreach ($stok as $s) {
                    $it = $s['detail'];
                    $lib->must($this->db->insert('warehouse_adjustment_detail', array('kode_trans' => $no, 'no_ipp' => $it['id'], 'id_material' => $it['idmaterial'],
                        'nm_material' => $it['namamaterial'], 'qty_order' => $it['qty'], 'qty_oke' => $it['terima'], 'update_by' => $user, 'update_date' => $now)));
                }
            }
            $unbill = array_sum(array_column($blok, 'nilai')) - array_sum(array_column(array_column($blok, 'hitung'), 'potong_dp'));
            return array('no' => $no, 'gudang' => $gudang, 'unbill' => $unbill > 0.005, 'stok' => array_map(function ($s) {
                return array('id' => $s['id'], 'qty' => $s['qty']);
            }, $stok));
        });
    }
}
