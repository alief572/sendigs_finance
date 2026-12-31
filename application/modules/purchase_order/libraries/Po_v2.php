<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once __DIR__ . '/Po_journal.php';

/**
 * Tambahan Create PO alur versi 2 (FR-PO-03..09). Controller lama memanggil validate() sebelum menulis,
 * dan after_insert() di dalam transaksi yang sama setelah item dan TOP tersimpan.
 */
class Po_v2
{
    const UPLOAD_DIR = 'uploads/po_lampiran/'; // di bawah application/
    private $ci;

    public function __construct()
    {
        $this->ci = &get_instance();
    }

    public static function active()
    {
        $ci = &get_instance();
        if (!isset($ci->config) || !method_exists($ci->config, 'load')) return false;
        $ci->config->load('po', false, true);
        return (bool)$ci->config->item('po_alur_v2');
    }

    private static function angka($v)
    {
        return (float)str_replace(',', '', (string)$v);
    }

    /** Baris TOP yang dikirim form (group_top_N, progress_N). */
    public static function top_rows(array $post)
    {
        $rows = array();
        for ($i = 1, $n = (int)(isset($post['num_top']) ? $post['num_top'] : 0); $i <= min($n, 50); $i++) {
            if (!isset($post['group_top_' . $i])) continue;
            $rows[$i] = array('group_top' => $post['group_top_' . $i], 'progress' => self::angka(isset($post['progress_' . $i]) ? $post['progress_' . $i] : 0));
        }
        return $rows;
    }

    /** Pesan untuk user, atau null bila lolos. */
    public function validate(array $post)
    {
        $error = Po_journal::check_top(array_values(self::top_rows($post)));
        if ($error) return $error;

        $mode = isset($post['mode_pr']) ? $post['mode_pr'] : '';
        if (!in_array($mode, array('penuh', 'partial'), true)) return 'Pilih Pengambilan PR (Penuh / Partial).';
        $semua = true;
        foreach ((array)$post['dt'] as $row) {
            if (!isset($row['checked_point']) || self::angka($row['qty']) < self::angka(isset($row['pr']) ? $row['pr'] : 0)) $semua = false;
        }
        if ($mode === 'penuh' && !$semua) return 'Pengambilan Penuh: semua item PR harus dicentang dengan qty penuh.';
        if ($mode === 'partial' && $semua) return 'Semua sisa PR diambil; pilih Pengambilan Penuh.';

        $ongkir = isset($post['ongkir_v2']) ? self::angka($post['ongkir_v2']) : 0;
        if ($ongkir < 0) return 'Ongkos kirim tidak boleh minus.';

        return $this->check_files();
    }

    public function check_files()
    {
        foreach ($this->files() as $f) {
            if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 10485760) return 'Lampiran "' . $f['name'] . '" gagal diunggah atau lebih dari 10 MB.';
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 8);
            $sah = ($ext === 'pdf' && strpos($head, '%PDF') === 0) || ($ext === 'png' && strpos($head, "\x89PNG") === 0)
                || (in_array($ext, array('jpg', 'jpeg'), true) && strpos($head, "\xFF\xD8\xFF") === 0);
            if (!$sah) return 'Lampiran PO hanya png, jpg, atau pdf.';
        }
        return null;
    }

    /**
     * Total PO dihitung di server (dipakai Edit PO). $items = [id => ['qty','harga','diskon']].
     * Diskon rupiah per baris; PPN per baris dibulatkan seperti Create PO.
     */
    public static function hitung(array $items, $ongkir, $pkp)
    {
        $out = array('items' => array(), 'gross' => 0.0, 'diskon' => 0.0, 'ppn' => 0.0, 'total' => 0.0, 'ongkir' => (float)$ongkir);
        foreach ($items as $id => $it) {
            $gross = round((float)$it['qty'] * (float)$it['harga'], 2);
            if ($it['qty'] <= 0 || $it['harga'] <= 0) throw new InvalidArgumentException('Qty dan harga harus lebih dari 0.');
            if ($it['diskon'] < 0 || $it['diskon'] > $gross) throw new InvalidArgumentException('Diskon tidak boleh minus atau melebihi nilai barang.');
            $dpp = $gross - (float)$it['diskon'];
            $ppn = Po_journal::ppn($dpp, $pkp);
            $out['items'][$id] = array('gross' => $gross, 'diskon' => (float)$it['diskon'], 'ppn' => $ppn, 'total' => $dpp + $ppn);
            $out['gross'] += $gross;
            $out['diskon'] += (float)$it['diskon'];
            $out['ppn'] += $ppn;
        }
        if ($ongkir < 0) throw new InvalidArgumentException('Ongkos kirim tidak boleh minus.');
        if ($ongkir > 0) {
            $ppn = Po_journal::ppn($ongkir, $pkp);
            $out['ongkir_ppn'] = $ppn;
            $out['gross'] += (float)$ongkir;
            $out['ppn'] += $ppn;
        }
        $out['total'] = $out['gross'] - $out['diskon'] + $out['ppn'];
        return $out;
    }

    private function files()
    {
        $out = array();
        if (empty($_FILES['po_lampiran']['name']) || !is_array($_FILES['po_lampiran']['name'])) return $out;
        $src = $_FILES['po_lampiran'];
        foreach ($src['name'] as $i => $name) {
            if ((string)$name === '') continue;
            $out[] = array('name' => mb_substr(basename((string)$name), 0, 200), 'tmp_name' => $src['tmp_name'][$i], 'error' => $src['error'][$i], 'size' => $src['size'][$i]);
        }
        return $out;
    }

    private function must($ok)
    {
        if ($ok === false) throw new RuntimeException('Gagal menyimpan data PO.');
    }

    /** Ongkir jadi item PO, header dan nilai TOP dihitung ulang, rekening dan lampiran disimpan. */
    public function after_insert($no_po, array $post, $user)
    {
        $db = $this->ci->db;
        $po = $db->get_where('tr_purchase_order', array('no_po' => $no_po))->row_array();
        // PR Asset (registrasi aset masih di Incoming Asset) dan project consultant tetap alur lama.
        if (in_array((string)$po['tipe'], array('pr asset', 'project consultant'), true)) return;
        $sub = (float)$po['hargatotal'];
        $ppn = (float)$po['total_ppn'];
        $total = (float)$po['subtotal'];

        $ongkir = isset($post['ongkir_v2']) ? self::angka($post['ongkir_v2']) : 0;
        if ($ongkir > 0) {
            $ppn_ongkir = Po_journal::ppn($ongkir, $ppn > 0);
            $this->must($db->insert('dt_trans_po', array('no_po' => $no_po, 'id_dt_po' => $no_po . '-ONGKIR', 'idpr' => 0, 'tipe' => 'ongkir',
                'idmaterial' => '', 'namamaterial' => 'Ongkos kirim', 'description' => 'Ongkos kirim', 'qty' => 1, 'hargasatuan' => $ongkir,
                'jumlahharga' => $ongkir, 'ppn' => $ppn_ongkir, 'harga_total' => $ongkir + $ppn_ongkir)));
            $sub += $ongkir;
            $ppn += $ppn_ongkir;
            $total += $ongkir + $ppn_ongkir;
        }

        $rek = isset($post['rek_v2']) ? (int)$post['rek_v2'] : 0;
        $rekening = $rek ? $db->query('SELECT r.bank, r.nomor, r.atas_nama FROM supplier_rekening r JOIN new_supplier s ON s.id = r.id_supplier WHERE r.id = ? AND s.kode_supplier = ?',
            array($rek, $po['id_suplier']))->row_array() : null;

        $this->must($db->update('tr_purchase_order', array('alur_versi' => 2, 'mode_pr' => $post['mode_pr'], 'ongkir' => $ongkir,
            'hargatotal' => $sub, 'total_barang' => $sub, 'total_ppn' => $ppn, 'subtotal' => $total,
            'rek_bank' => $rekening ? $rekening['bank'] : null, 'rek_nomor' => $rekening ? $rekening['nomor'] : null,
            'rek_nama' => $rekening ? $rekening['atas_nama'] : null), array('no_po' => $no_po)));

        foreach ($db->get_where('tr_top_po', array('no_po' => $no_po))->result_array() as $top) {
            $this->must($db->update('tr_top_po', array('nilai' => round($total * $top['progress'] / 100, 2)), array('id' => $top['id'])));
        }

        $this->store_files($no_po, $user);
    }

    /** Teks penilaian supplier: [kode_supplier => "★ 4.5 (2 penilaian)"]. E-commerce tidak dinilai. */
    public static function penilaian($db)
    {
        $out = array();
        foreach ($db->query("SELECT s.kode_supplier, ROUND(AVG(p.skor),1) AS rata, COUNT(*) AS n FROM supplier_penilaian p JOIN new_supplier s ON s.id = p.id_supplier
             WHERE s.jenis <> 'ecom' GROUP BY s.kode_supplier")->result_array() as $r) {
            $out[$r['kode_supplier']] = '★ ' . number_format($r['rata'], 1) . ' (' . (int)$r['n'] . ' penilaian)';
        }
        return $out;
    }

    /** Salin file penawaran RFQ jadi lampiran PO, supaya lampiran tetap ada walau file RFQ berubah. $file = [path relatif $app, nama]. */
    public function copy_rfq_file($no_po, array $file, $user, $app = APPPATH)
    {
        $asal = realpath($app . 'uploads/rfq');
        $path = realpath($app . $file[0]);
        $ext = strtolower(pathinfo($file[0], PATHINFO_EXTENSION));
        if (!$asal || !$path || strpos($path, $asal . DIRECTORY_SEPARATOR) !== 0 || !in_array($ext, array('png', 'jpg', 'jpeg', 'pdf'), true)) {
            throw new InvalidArgumentException('File penawaran RFQ tidak ditemukan. Lepas centang lampiran dari RFQ, lalu unggah manual.');
        }
        $dir = $app . self::UPLOAD_DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) throw new RuntimeException('Folder lampiran tidak dapat dibuat.');
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!copy($path, $dir . $name)) throw new RuntimeException('Lampiran RFQ gagal disalin.');
        try {
            $this->must($this->ci->db->insert('tr_po_lampiran', array('no_po' => $no_po, 'path' => self::UPLOAD_DIR . $name, 'nama' => mb_substr((string)$file[1], 0, 200),
                'created_by' => $user, 'created_at' => date('Y-m-d H:i:s'))));
        } catch (Throwable $e) {
            @unlink($dir . $name);
            throw $e;
        }
    }

    public function store_files($no_po, $user)
    {
        $db = $this->ci->db;
        $dir = APPPATH . self::UPLOAD_DIR;
        foreach ($this->files() as $f) {
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) throw new RuntimeException('Folder lampiran tidak dapat dibuat.');
            $name = bin2hex(random_bytes(16)) . '.' . strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if (!move_uploaded_file($f['tmp_name'], $dir . $name)) throw new RuntimeException('Lampiran gagal disimpan.');
            $this->must($db->insert('tr_po_lampiran', array('no_po' => $no_po, 'path' => self::UPLOAD_DIR . $name, 'nama' => $f['name'],
                'created_by' => $user, 'created_at' => date('Y-m-d H:i:s'))));
        }
    }
}
