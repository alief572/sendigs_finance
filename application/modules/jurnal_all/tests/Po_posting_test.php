<?php
// php application/modules/jurnal_all/tests/Po_posting_test.php  (DB tiruan: sukses, COA kurang, gagal tulis, company kosong)
define('BASEPATH', __DIR__);
define('DBACC_VUCA', 'gl_vuca'); define('DBACC_SUST', 'gl_sust'); define('DBACC_STM', 'gl_stm');
function log_message($l, $m) {}
require __DIR__ . '/../libraries/Po_posting.php';

$pass = 0; $fail = 0;
function check($label, $ok) { global $pass, $fail; if ($ok) { $pass++; return; } $fail++; echo "FAIL $label\n"; }

class Res
{
    private $rows;
    function __construct($rows) { $this->rows = array_map(function ($r) { return (object)$r; }, $rows); }
    function row() { return $this->rows ? $this->rows[0] : null; }
    function result() { return $this->rows; }
    function num_rows() { return count($this->rows); }
}
class Db
{
    public $log = array(); public $coa = array('1104-01-01', '2101-01-02'); public $failInsert = ''; public $company = '4'; public $sts = '';
    private $where = array(); private $affected = 0;
    function lines() {
        return array(
            array('id' => 1, 'jenis_transaksi' => 'Incoming PO', 'no_transaksi' => 'TRS1#P1', 'id_company' => $this->company, 'coa' => '1104-01-01', 'debit' => 500, 'kredit' => 0, 'keterangan' => 'Persediaan - PO-9/MP/12/2026 - TRS1', 'tgl_jurnal' => '2026-12-24', 'sts' => $this->sts),
            array('id' => 2, 'jenis_transaksi' => 'Incoming PO', 'no_transaksi' => 'TRS1#P1', 'id_company' => $this->company, 'coa' => '2101-01-02', 'debit' => 0, 'kredit' => 500, 'keterangan' => 'a', 'tgl_jurnal' => '2026-12-24', 'sts' => $this->sts),
        );
    }
    function get_where($t, $w) {
        if ($t === 'tr_jurnal') return new Res(array($this->lines()[0]));
        if (substr($t, -11) === '.coa_master') return new Res(in_array($w['no_perkiraan'], $this->coa, true) ? array($w) : array());
        if (strpos($t, '.pastibisa_tb_cabang') !== false) return new Res(array(array('nomorJC' => 7)));
        return new Res(array());
    }
    function query($sql, $bind = array()) {
        if (strpos($sql, 'GET_LOCK') !== false) return new Res(array(array('acquired' => 1)));
        if (strpos($sql, 'RELEASE_LOCK') !== false) return new Res(array());
        return new Res($this->sts === '1' ? array() : $this->lines());
    }
    function trans_begin() { $this->log[] = 'begin'; return true; }
    function trans_commit() { $this->log[] = 'commit'; return true; }
    function trans_rollback() { $this->log[] = 'rollback'; return true; }
    function trans_status() { return true; }
    function insert($t, $d) { $this->log[] = "insert:$t"; return $this->failInsert !== $t; }
    function insert_batch($t, $d) { $this->log[] = "batch:$t:" . count($d) . ':' . $d[0]['no_reff']; return $this->failInsert !== $t; }
    function where($w) { return $this; }
    function where_in($f, $v) { $this->affected = count($v); return $this; }
    function update($t, $d) { $this->log[] = "update:$t"; if ($t !== 'tr_jurnal') $this->affected = 1; return true; }
    function delete($t, $w) { $this->log[] = "delete:$t"; return true; }
    function affected_rows() { return $this->affected; }
}
class Nomor { function get_Nomor_Jurnal_Sales() { return 'JV-1'; } }
class Load { function model($m) {} }
function run($db) {
    $ci = new stdClass(); $ci->db = $db; $ci->load = new Load(); $ci->Jurnal_payment_nomor_model = new Nomor();
    return (new Po_posting($ci))->post(1, '7');
}

$db = new Db(); $r = run($db);
check('sukses', $r['save'] === 1 && $r['accounting_numbers'][0]['number'] === 'JV-1');
check('header lalu detail lalu status', in_array('insert:gl_vuca.javh', $db->log, true) && in_array('batch:gl_vuca.jurnal:2:PO-9/MP/12/2026', $db->log, true) && in_array('update:tr_jurnal', $db->log, true) && in_array('commit', $db->log, true));

$db = new Db(); $db->coa = array('1104-01-01'); $r = run($db);
check('COA kurang ditolak sebelum menulis', $r['save'] === 0 && strpos($r['msg'], '2101-01-02') !== false && !preg_grep('/^(insert|batch|update)/', $db->log));

$db = new Db(); $db->company = ''; $r = run($db);
check('company kosong ditolak', $r['save'] === 0 && !preg_grep('/^(insert|batch)/', $db->log));

$db = new Db(); $db->sts = '1'; $r = run($db);
check('sudah diposting ditolak', $r['save'] === 0 && !preg_grep('/^insert/', $db->log));

$db = new Db(); $db->failInsert = 'gl_vuca.jurnal'; $r = run($db);
check('gagal detail: rollback dan JV baru dihapus', $r['save'] === 0 && in_array('rollback', $db->log, true) && in_array('delete:gl_vuca.javh', $db->log, true) && in_array('delete:gl_vuca.jurnal', $db->log, true) && !in_array('commit', $db->log, true));

// No. Reff tidak boleh sama dengan nomor RI, supaya Payment RI itu masih bisa diposting.
check('no_reff Receive Invoice = nomor PO', Po_posting::no_reff('Hutang Dagang Usaha - PO-002/MP/12/2026 - RI-2026-12-000001', 'RI-2026-12-000001') === 'PO-002/MP/12/2026');
check('keterangan tak dikenal tetap bukan nomor dokumen', Po_posting::no_reff('a', 'RI-1') === 'PO RI-1');

echo "$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
