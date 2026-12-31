<?php
// Label Jenis PR di Pilih PR lama dan keterangan sumber PO. Tanpa database: php Po_sumber_label_test.php
define('BASEPATH', __DIR__);
define('DBCNL', 'x');
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);

class LabelDb
{
    public $row;
    function query() { return $this; }
    function get_where() { return $this; }
    function row() { return $this->row; }
    function result() { return array(); }
    function num_rows() { return 0; }
}
class LabelCi
{
    public $db, $auth, $uri;
    function __construct() { $this->db = new LabelDb; $this->auth = $this; $this->uri = $this; }
    function user_id() { return 1; }
    function segment() { return ''; }
    function render($file, array $data) { extract($data); ob_start(); include __DIR__ . '/../views/' . $file; return ob_get_clean(); }
}
$ci = new LabelCi;
function &get_instance() { return $GLOBALS['ci']; }
function has_permission() { return true; }
function base_url($p = '') { return $p; }
function site_url($p = '') { return $p; }
function html_escape($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$gagal = 0;
function cek($ok, $nama) { global $gagal; echo ($ok ? 'PASS ' : 'FAIL ') . $nama . "\n"; if (!$ok) $gagal++; }
function sumber($tipe, $id_rfq, $alasan)
{
    global $ci;
    $ci->db->row = (object)array('tipe' => $tipe, 'id_rfq' => $id_rfq, 'no_rfq' => 'RFQ-1', 'alasan_pilih' => 'murah', 'alasan_tanpa_rfq' => $alasan);
    return $ci->render('_info_sumber_rfq.php', array('no_po' => 'PO1'));
}

$h = sumber('project consultant', null, null);
cek(strpos($h, '<b>Project Consultant</b> (tidak melalui RFQ).') !== false && strpos($h, 'Alasan') === false, 'consultant tanpa alasan');
$h = sumber('project consultant', null, '<b>x');
cek(strpos($h, 'Project Consultant') !== false && strpos($h, '&lt;b&gt;x') !== false, 'consultant dengan alasan, di-escape');
cek(strpos(sumber(null, 5, null), 'RFQ-1') !== false, 'sumber RFQ tetap');
$ci->db->row = (object)array('tipe' => null, 'id_rfq' => 5, 'no_rfq' => 'RFQ-1', 'alasan_pilih' => 'murah', 'alasan_tanpa_rfq' => null, 'pemenang' => '<b>PT', 'item' => 1, 'total_item' => 2,
    'penawaran' => 3, 'top_json' => '[{"grp":"DP","pct":100,"ket":""}]', 'aksi' => 'ubah', 'alasan_approver' => 'lebih cepat', 'disetujui' => '2026-12-31 08:00:00');
$h = $ci->render('_info_sumber_rfq.php', array('no_po' => 'PO1'));
cek(strpos($h, '&lt;b&gt;PT') !== false && strpos($h, '1 dari 2 item') !== false && strpos($h, '3 penawaran') !== false && strpos($h, 'DP 100%') !== false, 'pemenang, item, penawaran, TOP');
cek(strpos($h, '31-Dec-2026') !== false && strpos($h, 'lebih cepat') !== false, 'tanggal disetujui dan pilihan approver');
cek(strpos(sumber(null, null, 'urgent'), 'Penunjukan langsung') !== false, 'penunjukan langsung tetap');
cek(strpos(sumber(null, null, null), 'callout') === false, 'PO lama tanpa sumber tetap kosong');

$rows = array();
foreach (array('pr material', 'pr depart', 'pr asset', 'project consultant') as $t) $rows[] = (object)array('so_number' => 's', 'no_pr' => 'n', 'tgl_so' => 't', 'nama_user' => 'u', 'tipe_pr' => $t);
// Asset dan consultant selalu punya qty 1; Stok dan Departemen butuh detail.
$ci->db = new class extends LabelDb {
    function result() { return array((object)array('id' => 1, 'qty' => 2, 'propose_purchase' => 2)); }
};
foreach (array(array(), array('filter_status' => '1')) as $filter) {
    $h = $ci->render('index_pr.php', array('results' => $rows) + $filter);
    $nama = $filter ? ' (filter status)' : '';
    foreach (array('STOK', 'DEPARTEMEN', 'ASSET', 'PROJECT CONSULTANT') as $l) cek(strpos($h, '<td class="text-center">' . $l . '</td>') !== false, 'label ' . $l . $nama);
    preg_match('/<thead>.*?<\/thead>/s', $h, $th);
    preg_match('/<tbody>.*?<\/tr>/s', $h, $td);
    cek(substr_count($th[0], '<th ') === 7 && substr_count($td[0], '<td ') === 7, 'jumlah kolom header = baris' . $nama);
}
// PR consultant yang sudah punya PO tidak boleh muncul lagi, dicek dengan ID PR itu sendiri.
$ci->db = new class extends LabelDb {
    public $n = 0;
    function get_where($tabel = null, $w = array()) { $this->n = $tabel === "dt_trans_po" && $w["idpr"] === "KB1" ? 1 : 0; return $this; }
    function num_rows() { return $this->n; }
};
$pr = array();
foreach (array("KB1", "KB2") as $id) $pr[] = (object)array("so_number" => $id, "no_pr" => $id, "tgl_so" => "t", "nama_user" => "u", "tipe_pr" => "project consultant");
$h = $ci->render("index_pr.php", array("results" => $pr));
cek(strpos($h, ">KB1<") === false && strpos($h, ">KB2<") !== false, "consultant yang sudah PO disembunyikan");
// Nama item PR consultant diambil dari rincian kasbon, maksimal 255 karakter.
$rinci = new class {
    public $nama = array();
    private $kena;
    function query($sql) { $this->kena = strpos($sql, "_project_lab ") !== false; return $this; }
    function result_array() { return $this->kena ? array_map(function ($n) { return array("nama" => $n); }, $this->nama) : array(); }
};
$pr = new Po_pr($rinci);
cek($pr->nama_consultant("KB1") === "", "tanpa rincian: kosong");
$rinci->nama = array("Udara ", "Air", "Air", "");
cek($pr->nama_consultant("KB1") === "Udara, Air", "nama digabung tanpa duplikat");
$rinci->nama = array();
for ($i = 1; $i <= 20; $i++) $rinci->nama[] = "Pengujian nomor " . $i;
$teks = $pr->nama_consultant("KB1");
cek(mb_strlen($teks) <= 255 && preg_match("/^(Pengujian nomor \d+(, )?)+ \+(\d+) item lainnya$/", $teks, $m) && substr_count($teks, "Pengujian") + $m[3] === 20, "nama panjang diringkas utuh");
echo $gagal ? "GAGAL $gagal\n" : "SEMUA PASS\n";
exit($gagal ? 1 : 0);
