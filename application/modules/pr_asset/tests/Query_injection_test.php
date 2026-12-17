<?php
// Parameter tabel daftar asset tidak boleh masuk mentah ke SQL. Model asli; DB fixture.
define('BASEPATH', dirname(__DIR__, 4) . '/system/');
set_error_handler(function ($s, $m, $f, $l) { throw new ErrorException($m, 0, $s, $f, $l); });
function check($ok, $message) { $GLOBALS['cases'] = ($GLOBALS['cases'] ?? 0) + 1; if (!$ok) throw new RuntimeException($message); }
function getAcccesmenu($c) { return array('update' => '0', 'delete' => '0'); }
class Result { function num_rows() { return 0; } function result_array() { return array(); } }
class Uri { function segment($i) { return 'pr_asset'; } }
class Db
{
    public $sql = array();
    function escape_like_str($v) { return addslashes((string)$v); }
    function query($sql) { $this->sql[] = $sql; return new Result; }
}
class BF_model { public $db, $uri; }
require dirname(__DIR__) . '/models/Pr_asset_model.php';

function run($request)
{
    $model = (new ReflectionClass('Pr_asset_model'))->newInstanceWithoutConstructor();
    $model->db = new Db; $model->uri = new Uri;
    $_REQUEST = array_replace(array('kategori' => '0', 'draw' => '1', 'start' => '0', 'length' => '10',
        'search' => array('value' => ''), 'order' => array(array('column' => '1', 'dir' => 'asc'))), $request);
    ob_start();
    $model->getDataJSON();
    check(is_array(json_decode(ob_get_clean(), true)), 'keluaran JSON');
    return trim(preg_replace('/\s+/', ' ', implode(' ; ', $model->db->sql)));
}
$tail = 'ORDER BY kd_asset asc LIMIT 0 ,10';
check(substr(run(array()), -strlen($tail)) === $tail, 'input normal tidak berubah');
check(strpos(run(array('kategori' => '3')), "a.category = '3'") !== false, 'filter kategori tetap');
$evil = "1' OR SLEEP(5) -- ";
foreach (array(
    array('kategori' => $evil), array('kategori' => array('x')), array('start' => $evil), array('length' => $evil), array('start' => '-5'),
    array('order' => array(array('column' => $evil, 'dir' => $evil))), array('order' => 'x'),
) as $bad) {
    $sql = run($bad);
    check(!preg_match('/SLEEP|-5/', $sql), 'injeksi lolos: ' . $sql);
    check((bool)preg_match('/ORDER BY \S+ (asc|desc) LIMIT \d+ ,\d+$/', $sql), 'bentuk SQL: ' . $sql);
}
check(strpos(run(array('length' => '-1')), 'LIMIT') === false, 'tampilkan semua tanpa LIMIT');
echo "PASS pr_asset query: {$GLOBALS['cases']} pemeriksaan\n";
